<?php

namespace App\Services;

use App\Models\ApprovalFlow;
use App\Models\ApprovalRequest;
use App\Models\ApprovalSetting;
use App\Models\ApprovalStep;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Writes for the approval configuration (flows, ordered steps). There are no
 * amount bands: each document type has exactly one active flow, and
 * activating a flow deactivates its siblings — `ApprovalService::resolveFlow`
 * simply picks the active one, so the pick can never be ambiguous.
 *
 * Steps are replaced wholesale on every edit (positions come from the
 * payload order); `approval_requests.snapshot` freezes the definition at
 * submit time, so editing a flow never corrupts in-flight requests.
 */
class ApprovalFlowService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $user): ApprovalFlow
    {
        $setting = $this->settingOrFail($data['subject_type']);

        $active = (bool) ($data['is_active'] ?? true);
        $steps = $this->normalizeSteps($data['steps']);

        return DB::transaction(function () use ($setting, $data, $active, $steps, $user): ApprovalFlow {
            $flow = ApprovalFlow::query()->create([
                'approval_setting_id' => $setting->getKey(),
                'code' => $this->nextCode($data['name']),
                'name' => $data['name'],
                'is_active' => $active,
                'created_by' => $user->getKey(),
                'updated_by' => $user->getKey(),
            ]);

            $this->replaceSteps($flow, $steps, $user);
            $this->enforceSingleActive($setting, $active ? $flow : null);

            return $flow->load(['steps', 'setting']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ApprovalFlow $flow, array $data, User $user): ApprovalFlow
    {
        $setting = $flow->setting;

        if ($setting === null) {
            throw ValidationException::withMessages([
                'subject_type' => 'No approval workflow is configured for this document type.',
            ]);
        }

        $active = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : (bool) $flow->is_active;
        $steps = array_key_exists('steps', $data) ? $this->normalizeSteps($data['steps']) : null;

        return DB::transaction(function () use ($flow, $setting, $data, $active, $steps, $user): ApprovalFlow {
            $flow->fill([
                'name' => $data['name'] ?? $flow->name,
                'is_active' => $active,
                'updated_by' => $user->getKey(),
            ])->save();

            if ($steps !== null) {
                $this->replaceSteps($flow, $steps, $user);
            }

            $this->enforceSingleActive($setting, $active ? $flow : null);

            return $flow->load(['steps', 'setting']);
        });
    }

    public function destroy(ApprovalFlow $flow): void
    {
        $pending = ApprovalRequest::query()
            ->where('approval_flow_id', $flow->getKey())
            ->where('status', ApprovalRequest::STATUS_PENDING)
            ->exists();

        if ($pending) {
            throw ValidationException::withMessages([
                'code' => 'This flow cannot be deleted while a pending approval request still uses it.',
            ]);
        }

        $flow->delete();
    }

    /**
     * Exactly one active flow per document type: `$activeFlow` wins and every
     * sibling goes inactive (no-op when the flow stays inactive).
     */
    private function enforceSingleActive(ApprovalSetting $setting, ?ApprovalFlow $activeFlow): void
    {
        if ($activeFlow === null) {
            return;
        }

        $setting->flows()
            ->whereKeyNot($activeFlow->getKey())
            ->where('is_active', true)
            ->update(['is_active' => false]);
    }

    private function settingOrFail(string $subjectType): ApprovalSetting
    {
        $setting = ApprovalSetting::query()
            ->where('subject_type', $subjectType)
            ->where('is_active', true)
            ->first();

        if ($setting === null) {
            throw ValidationException::withMessages([
                'subject_type' => 'No approval workflow is configured for this document type.',
            ]);
        }

        return $setting;
    }

    /**
     * The flow `code` is a server-side slug of the name (unique globally),
     * mirroring how other codes are generated server-side only.
     */
    private function nextCode(string $name): string
    {
        $base = Str::limit(Str::slug($name), 58, '');
        $base = $base === '' ? 'flow' : $base;

        $code = $base;
        $suffix = 2;

        while (ApprovalFlow::query()->where('code', $code)->exists()) {
            $code = $base.'-'.$suffix;
            $suffix++;
        }

        return $code;
    }

    /**
     * Payload order is authoritative for positions. Record steps always store
     * no actions; decision steps need at least one, and a flow needs at least
     * one decision step. Decision steps may carry a default responder —
     * the user pre-filled into the submit panel and applied when the
     * submitter does not override it.
     *
     * @param  array<int, array<string, mixed>>  $steps
     * @return array<int, array{position: int, key: string, label: string, label_kh: ?string, action_mode: string, allowed_actions: array<int, string>|null, show_on_print: bool, default_user_id: int|null}>
     */
    private function normalizeSteps(array $steps): array
    {
        $steps = array_values($steps);
        $keys = array_column($steps, 'key');

        if (count($keys) !== count(array_unique($keys))) {
            throw ValidationException::withMessages([
                'steps' => 'Step keys must be unique within a flow.',
            ]);
        }

        $normalized = [];
        $decisions = 0;

        foreach ($steps as $index => $step) {
            $mode = (string) $step['action_mode'];
            $actions = null;
            $defaultUserId = null;

            if ($mode === ApprovalStep::MODE_DECIDE) {
                $actions = array_values($step['allowed_actions'] ?? []);

                if ($actions === []) {
                    throw ValidationException::withMessages([
                        'steps' => 'Every decision step needs at least one allowed action.',
                    ]);
                }

                $defaultUserId = $this->defaultUserOrFail($step['default_user_id'] ?? null, $index);
                $decisions++;
            }

            $normalized[] = [
                'position' => $index + 1,
                'key' => (string) $step['key'],
                'label' => (string) $step['label'],
                'label_kh' => ($step['label_kh'] ?? null) !== null && (string) $step['label_kh'] !== ''
                    ? (string) $step['label_kh']
                    : null,
                'action_mode' => $mode,
                'allowed_actions' => $actions,
                'show_on_print' => (bool) ($step['show_on_print'] ?? true),
                'default_user_id' => $defaultUserId,
            ];
        }

        if ($decisions === 0) {
            throw ValidationException::withMessages([
                'steps' => 'A flow needs at least one decision step.',
            ]);
        }

        return $normalized;
    }

    /**
     * The default responder must be a real, active user (or unset).
     */
    private function defaultUserOrFail(mixed $value, int $index): ?int
    {
        if ($value === null || $value === '' || (int) $value === 0) {
            return null;
        }

        $userId = (int) $value;

        $exists = User::query()->whereKey($userId)->where('is_active', true)->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'steps' => 'The default user for step '.($index + 1).' must be an active user.',
            ]);
        }

        return $userId;
    }

    /**
     * @param  array<int, array{position: int, key: string, label: string, label_kh: ?string, action_mode: string, allowed_actions: array<int, string>|null, show_on_print: bool, default_user_id: int|null}>  $steps
     */
    private function replaceSteps(ApprovalFlow $flow, array $steps, User $user): void
    {
        $flow->steps()->forceDelete();

        foreach ($steps as $attributes) {
            ApprovalStep::query()->create([
                ...$attributes,
                'approval_flow_id' => $flow->getKey(),
                'created_by' => $user->getKey(),
                'updated_by' => $user->getKey(),
            ]);
        }
    }
}
