<?php

use App\Models\ApprovalRequest;
use App\Models\User;
use Database\Seeders\ApprovalsSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Hrm\Models\EmployeeProfile;
use Modules\Procurement\Models\PurchaseRequest;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['admin', 'staff'] as $role) {
        Role::findOrCreate($role, 'sanctum');
    }

    $this->permissions = [
        'purchase-requests.view',
        'purchase-requests.manage',
        'approvals.view',
        'approvals.manage',
    ];

    foreach ($this->permissions as $permission) {
        Permission::findOrCreate($permission, 'sanctum');
    }

    $this->admin = User::factory()->create([
        'email' => 'admin@hitachi.local',
        'is_active' => true,
    ]);
    $this->admin->assignRole('admin');
    $this->admin->givePermissionTo($this->permissions);

    // Deterministic name: the print sheet escapes it verbatim, so a faker
    // name with HTML-escapable characters would make contains() flaky.
    $this->approver = User::factory()->create([
        'name' => 'Dara',
        'email' => 'approver@hitachi.local',
        'is_active' => true,
    ]);

    $this->seed(ApprovalsSeeder::class);

    $this->pr = PurchaseRequest::factory()->create([
        'created_by' => $this->admin->getKey(),
        'requested_by' => $this->admin->getKey(),
    ]);

    $this->submitApproval = function (): TestResponse {
        return $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/approvals/requests', [
            'subject_type' => 'purchase_request',
            'subject_id' => (string) $this->pr->getKey(),
            'assignees' => ['2' => [$this->approver->getKey()]],
        ]);
    };
});

it('freezes signer and submitter titles from the employee profile at submit', function () {
    EmployeeProfile::factory()->create([
        'user_id' => $this->approver->getKey(),
        'position' => 'Head of Department',
        'department' => 'Procurement',
    ]);
    EmployeeProfile::factory()->create([
        'user_id' => $this->admin->getKey(),
        'position' => 'Administrator',
        'department' => 'Management',
    ]);

    ($this->submitApproval)()->assertStatus(201);

    $steps = ApprovalRequest::query()->firstOrFail()->snapshot['steps'];
    $decide = collect($steps)->firstWhere('position', 2);
    $record = collect($steps)->firstWhere('position', 1);

    expect($decide['assignees'][0]['position'])->toBe('Head of Department')
        ->and($decide['assignees'][0]['department'])->toBe('Procurement')
        ->and($decide['assigneePosition'])->toBe('Head of Department')
        ->and($decide['assigneeDepartment'])->toBe('Procurement')
        ->and($record['assigneePosition'])->toBe('Administrator')
        ->and($record['assigneeDepartment'])->toBe('Management');
});

it('exposes frozen titles on the approval request resource', function () {
    EmployeeProfile::factory()->create([
        'user_id' => $this->approver->getKey(),
        'position' => 'Head of Department',
        'department' => 'Procurement',
    ]);

    $id = ($this->submitApproval)()->assertStatus(201)->json('data.id');

    $steps = $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/v1/approvals/requests/{$id}")
        ->assertOk()
        ->json('data.steps');

    $decide = collect($steps)->firstWhere('position', 2);

    expect($decide['signers'][0]['position'])->toBe('Head of Department')
        ->and($decide['signers'][0]['department'])->toBe('Procurement');
});

it('carries current titles on preview candidates and nulls without a profile', function () {
    EmployeeProfile::factory()->create([
        'user_id' => $this->approver->getKey(),
        'position' => 'Head of Department',
        'department' => 'Procurement',
    ]);

    $steps = $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/approvals/preview?subject_type=purchase_request')
        ->assertOk()
        ->json('data.steps');

    $candidates = collect($steps)
        ->flatMap(fn (array $step): array => $step['candidates'] ?? [])
        ->unique('id');

    expect($candidates->firstWhere('id', $this->approver->getKey())['position'])->toBe('Head of Department')
        ->and($candidates->firstWhere('id', $this->approver->getKey())['department'])->toBe('Procurement')
        ->and($candidates->firstWhere('id', $this->admin->getKey())['position'])->toBeNull()
        ->and($candidates->firstWhere('id', $this->admin->getKey())['department'])->toBeNull();
});

it('prints the frozen signer position on the official sheet', function () {
    EmployeeProfile::factory()->create([
        'user_id' => $this->approver->getKey(),
        'position' => 'Head of Department',
        'department' => 'Procurement',
    ]);

    ($this->submitApproval)()->assertStatus(201);

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/purchase-requests/{$this->pr->getKey()}/print")
        ->assertOk();

    // The sheet carries the frozen position under the signer's name;
    // department stays API-side (print shows position only).
    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf): bool {
        $html = $pdf->getHtml();

        return str_contains($html, $this->approver->name)
            && str_contains($html, 'Head of Department');
    });
});

it('freezes signer and submitter signature paths at submit', function () {
    Storage::fake('public');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    Storage::disk('public')->put('signatures/approver.png', $png);
    Storage::disk('public')->put('signatures/admin.png', $png);
    $this->approver->update(['signature_path' => 'signatures/approver.png']);
    $this->admin->update(['signature_path' => 'signatures/admin.png']);

    ($this->submitApproval)()->assertStatus(201);

    $steps = ApprovalRequest::query()->firstOrFail()->snapshot['steps'];
    $decide = collect($steps)->firstWhere('position', 2);
    $record = collect($steps)->firstWhere('position', 1);

    expect($decide['assignees'][0]['signature'])->toBe('signatures/approver.png')
        ->and($decide['assigneeSignature'])->toBe('signatures/approver.png')
        ->and($record['assigneeSignature'])->toBe('signatures/admin.png');
});

it('prints the frozen signer signature on the official sheet once decided', function () {
    Storage::fake('public');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    Storage::disk('public')->put('signatures/dara.png', $png);
    $this->approver->update(['signature_path' => 'signatures/dara.png']);

    ($this->submitApproval)()->assertStatus(201);

    $this->approver->givePermissionTo('approvals.view');
    $approvalId = ApprovalRequest::query()->firstOrFail()->getKey();

    $this->actingAs($this->approver, 'sanctum')
        ->postJson("/api/v1/approvals/requests/{$approvalId}/actions", ['action' => 'approve'])
        ->assertOk();

    Pdf::fake();

    $this->actingAs($this->admin, 'sanctum')
        ->get("/api/v1/procurement/purchase-requests/{$this->pr->getKey()}/print")
        ->assertOk();

    // The signature block inlines the frozen path as a data-URI once the
    // signer has decided — a pending sheet must not carry it yet.
    Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf): bool {
        return str_contains($pdf->getHtml(), 'data:image/png;base64,');
    });
});
