<?php

use App\Models\ApprovalFlow;
use App\Models\ApprovalRequest;
use App\Models\ApprovalSetting;
use App\Models\ApprovalStep;
use App\Models\User;
use Database\Seeders\ApprovalsSeeder;
use Illuminate\Testing\TestResponse;
use Modules\Procurement\Models\SupplierEvaluation;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['admin', 'staff'] as $role) {
        Role::findOrCreate($role, 'sanctum');
    }

    $this->permissions = [
        'purchase-requests.view',
        'purchase-requests.manage',
        'supplier-evaluations.view',
        'supplier-evaluations.manage',
        'approvals.view',
        'approvals.manage',
    ];

    foreach ($this->permissions as $permission) {
        Permission::findOrCreate($permission, 'sanctum');
    }

    $this->admin = User::factory()->create([
        'name' => 'Sreynich',
        'email' => 'admin@hitachi.local',
        'is_active' => true,
    ]);
    $this->admin->assignRole('admin');
    $this->admin->givePermissionTo($this->permissions);

    // Deterministic name: printed verbatim once this signer has signed.
    $this->approver = User::factory()->create([
        'name' => 'Dara',
        'email' => 'approver@hitachi.local',
        'is_active' => true,
    ]);
    $this->approver->givePermissionTo(['approvals.view', 'approvals.manage']);

    $this->seed(ApprovalsSeeder::class);

    $this->evaluation = SupplierEvaluation::factory()->create([
        'subject' => 'All Side',
        'created_by' => $this->admin->getKey(),
    ]);

    // The four boxes of F-PM06-03-05 as an approval flow: one record step
    // (Prepare) then Check / Certify / Approve, all defaulting to the admin
    // responder the submitter may override.
    $setting = ApprovalSetting::query()->firstOrCreate(
        ['subject_type' => 'supplier_evaluation'],
        [
            'name' => 'Supplier Evaluation Approval',
            'is_active' => true,
            'created_by' => $this->admin->getKey(),
            'updated_by' => $this->admin->getKey(),
        ],
    );

    $flow = ApprovalFlow::query()->firstOrCreate(
        ['code' => 'se-standard'],
        [
            'approval_setting_id' => $setting->getKey(),
            'name' => 'Standard',
            'is_active' => true,
            'created_by' => $this->admin->getKey(),
            'updated_by' => $this->admin->getKey(),
        ],
    );

    if (! $flow->steps()->exists()) {
        $definitions = [
            ['prepare', 'Prepare by', ApprovalStep::MODE_RECORD],
            ['check', 'Check by', ApprovalStep::MODE_DECIDE],
            ['certify', 'Certify by', ApprovalStep::MODE_DECIDE],
            ['approve', 'Approve by', ApprovalStep::MODE_DECIDE],
        ];

        foreach ($definitions as $index => [$key, $label, $mode]) {
            ApprovalStep::query()->create([
                'approval_flow_id' => $flow->getKey(),
                'position' => $index + 1,
                'key' => $key,
                'label' => $label,
                'label_kh' => null,
                'action_mode' => $mode,
                'allowed_actions' => $mode === ApprovalStep::MODE_DECIDE
                    ? ['approve', 'reject', 'return']
                    : null,
                'show_on_print' => true,
                'default_user_id' => $mode === ApprovalStep::MODE_DECIDE ? $this->admin->getKey() : null,
                'created_by' => $this->admin->getKey(),
                'updated_by' => $this->admin->getKey(),
            ]);
        }
    }

    $this->submit = function (): TestResponse {
        return $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/approvals/requests', [
            'subject_type' => 'supplier_evaluation',
            'subject_id' => (string) $this->evaluation->getKey(),
            'assignees' => ['2' => [$this->approver->getKey()]],
        ]);
    };
});

it('moves a submitted evaluation into review', function () {
    ($this->submit)()->assertStatus(201);

    expect(SupplierEvaluation::query()->find($this->evaluation->getKey())->status)
        ->toBe(SupplierEvaluation::STATUS_IN_REVIEW);
});

it('approves the evaluation once every decide step has signed', function () {
    ($this->submit)()->assertStatus(201);

    $approvalId = ApprovalRequest::query()->firstOrFail()->getKey();

    // Step 2 is the overridden Check box (Dara); 3 and 4 default to admin.
    $this->actingAs($this->approver, 'sanctum')
        ->postJson("/api/v1/approvals/requests/{$approvalId}/actions", ['action' => 'approve'])
        ->assertOk();

    expect(SupplierEvaluation::query()->find($this->evaluation->getKey())->status)
        ->toBe(SupplierEvaluation::STATUS_IN_REVIEW);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/v1/approvals/requests/{$approvalId}/actions", ['action' => 'approve'])
        ->assertOk();

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/v1/approvals/requests/{$approvalId}/actions", ['action' => 'approve'])
        ->assertOk();

    expect(SupplierEvaluation::query()->find($this->evaluation->getKey())->status)
        ->toBe(SupplierEvaluation::STATUS_APPROVED);
});

it('rejects an evaluation the approver sent back as rejected', function () {
    ($this->submit)()->assertStatus(201);

    $approvalId = ApprovalRequest::query()->firstOrFail()->getKey();

    $this->actingAs($this->approver, 'sanctum')
        ->postJson("/api/v1/approvals/requests/{$approvalId}/actions", [
            'action' => 'reject',
            'comment' => 'Wrong supplier recommended.',
        ])
        ->assertOk();

    expect(SupplierEvaluation::query()->find($this->evaluation->getKey())->status)
        ->toBe(SupplierEvaluation::STATUS_REJECTED);
});

it('refuses to submit an evaluation that is no longer a draft', function () {
    $this->evaluation->update(['status' => SupplierEvaluation::STATUS_IN_REVIEW]);

    ($this->submit)()->assertStatus(422)
        ->assertJsonPath('statusCode', 422)
        ->assertJsonStructure(['statusCode', 'message', 'error', 'correlationId']);
});

it('refuses to submit a second round while one is still pending', function () {
    ($this->submit)()->assertStatus(201);

    ($this->submit)()->assertStatus(422)
        ->assertJsonPath('statusCode', 422);
});
