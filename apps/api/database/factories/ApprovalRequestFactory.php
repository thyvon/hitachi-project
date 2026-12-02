<?php

namespace Database\Factories;

use App\Models\ApprovalFlow;
use App\Models\ApprovalRequest;
use App\Models\ApprovalSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Builds a pending request against a minimal factory workflow. Full
 * end-to-end setups (steps, TOCA, amounts) go through the API in tests.
 *
 * @extends Factory<ApprovalRequest>
 */
class ApprovalRequestFactory extends Factory
{
    protected $model = ApprovalRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $setting = ApprovalSetting::query()->firstOrCreate(
            ['subject_type' => 'purchase_request'],
            ['name' => 'Purchase Request Approval', 'is_active' => true],
        );

        $flow = ApprovalFlow::query()->firstOrCreate(
            ['code' => 'factory-flow'],
            [
                'approval_setting_id' => $setting->getKey(),
                'name' => 'Factory flow',
                'is_active' => false,
            ],
        );

        return [
            'subject_type' => 'purchase_request',
            'subject_id' => (string) Str::ulid(),
            'approval_setting_id' => $setting->getKey(),
            'approval_flow_id' => $flow->getKey(),
            'amount_snapshot' => 100,
            'status' => ApprovalRequest::STATUS_PENDING,
            'current_position' => 2,
            'snapshot' => [
                'documentCode' => 'PR-HEC001',
                'flow' => [
                    'id' => $flow->getKey(),
                    'code' => $flow->code,
                    'name' => $flow->name,
                ],
                'steps' => [
                    [
                        'position' => 1,
                        'key' => 'requestor',
                        'label' => 'Requestor',
                        'labelKh' => 'អ្នកសុំ',
                        'actionMode' => 'record',
                        'allowedActions' => [],
                        'showOnPrint' => true,
                        'assigneeId' => null,
                        'assigneeName' => null,
                        'assigneePosition' => null,
                        'assigneeSignature' => null,
                    ],
                    [
                        'position' => 2,
                        'key' => 'department_leader',
                        'label' => 'Department Leader',
                        'labelKh' => 'ប្រធានផ្នែក',
                        'actionMode' => 'decide',
                        'allowedActions' => ['approve', 'reject', 'return'],
                        'showOnPrint' => true,
                        'assigneeId' => null,
                        'assigneeName' => null,
                        'assigneePosition' => null,
                        'assigneeSignature' => null,
                    ],
                ],
            ],
        ];
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'current_assignee_id' => $user->getKey(),
        ]);
    }
}
