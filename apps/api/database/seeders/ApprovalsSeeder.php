<?php

namespace Database\Seeders;

use App\Models\ApprovalFlow;
use App\Models\ApprovalSetting;
use App\Models\ApprovalStep;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Baseline approval configuration: one workflow per approval-bound subject
 * type, each decide step defaulting to the admin responder (the submitter
 * may override). Runtime rows are created by the API, never here.
 */
class ApprovalsSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@hitachi.local')->first();
        $adminId = $admin?->getKey();

        $this->seedWorkflow(
            subjectType: 'purchase_request',
            settingName: 'Purchase Request Approval',
            flowCode: 'pr-standard',
            adminId: $adminId,
        );

        $this->seedWorkflow(
            subjectType: 'supplier_evaluation',
            settingName: 'Supplier Evaluation Approval',
            flowCode: 'se-standard',
            adminId: $adminId,
        );
    }

    /**
     * One subject type's baseline: an active setting, its active flow, and
     * the standard four-step chain (requestor → department leader →
     * procurement → approval) every procurement document travels.
     */
    private function seedWorkflow(
        string $subjectType,
        string $settingName,
        string $flowCode,
        ?int $adminId,
    ): void {
        $setting = ApprovalSetting::query()->firstOrCreate(
            ['subject_type' => $subjectType],
            [
                'name' => $settingName,
                'is_active' => true,
                'created_by' => $adminId,
                'updated_by' => $adminId,
            ],
        );

        $flow = ApprovalFlow::query()->firstOrCreate(
            ['code' => $flowCode],
            [
                'approval_setting_id' => $setting->getKey(),
                'name' => 'Standard',
                'is_active' => true,
                'created_by' => $adminId,
                'updated_by' => $adminId,
            ],
        );

        if (! $flow->steps()->exists()) {
            $definitions = [
                ['requestor', 'Requestor', 'អ្នកសុំ', ApprovalStep::MODE_RECORD],
                ['department_leader', 'Department Leader', 'ប្រធានផ្នែក', ApprovalStep::MODE_DECIDE],
                ['procurement', 'Procurement Dept.', 'នាយកដ្ឋានផ្គត់ផ្គង់', ApprovalStep::MODE_DECIDE],
                ['approval', 'Approval', 'យល់ព្រម', ApprovalStep::MODE_DECIDE],
            ];

            foreach ($definitions as $index => [$key, $label, $labelKh, $mode]) {
                ApprovalStep::query()->create([
                    'approval_flow_id' => $flow->getKey(),
                    'position' => $index + 1,
                    'key' => $key,
                    'label' => $label,
                    'label_kh' => $labelKh,
                    'action_mode' => $mode,
                    'allowed_actions' => $mode === ApprovalStep::MODE_DECIDE
                        ? ['approve', 'reject', 'return']
                        : null,
                    'show_on_print' => true,
                    // Admin responds by default; the submitter may override.
                    'default_user_id' => $mode === ApprovalStep::MODE_DECIDE ? $adminId : null,
                    'created_by' => $adminId,
                    'updated_by' => $adminId,
                ]);
            }
        }
    }
}
