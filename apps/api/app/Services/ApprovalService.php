<?php

namespace App\Services;

use App\Events\ApprovalActed;
use App\Events\ApprovalStatusChanged;
use App\Models\ApprovalAction;
use App\Models\ApprovalDraft;
use App\Models\ApprovalFlow;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRequestStepAssignee;
use App\Models\ApprovalSetting;
use App\Models\ApprovalStep;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApprovalService
{
    public function __construct(
        private readonly ApprovalSubjectRegistry $subjects,
        private readonly UserTitleRegistry $titles,
    ) {}

    /**
     * Resolves the flow a document would use and returns everything the
     * submit dialog needs: ordered steps with their default responders plus
     * the candidate users (all active users) to pick from. There are no
     * amount bands — the subject type's active flow is the workflow.
     *
     * `$subjectId` may be null for a document that has not been created yet;
     * the flow still resolves from the subject type alone. `$amount` is only
     * informational (the dialog's amount line) and comes from the subject
     * when it exists.
     *
     * @return array<string, mixed>
     */
    public function preview(string $subjectType, ?string $subjectId): array
    {
        $subject = $subjectId !== null ? $this->subjects->find($subjectType, $subjectId) : null;
        $amount = $subject !== null ? $this->subjects->amount($subjectType, $subject) : null;

        [$setting, $flow] = $this->resolveFlow($subjectType);

        $steps = $flow->steps()->get();

        // Authority is the assignment itself: every active user is pickable.
        $candidates = $this->candidates();

        return [
            'subjectType' => $subjectType,
            'subjectId' => $subject !== null ? (string) $subject->getKey() : null,
            'documentCode' => $subject !== null ? $this->subjects->code($subjectType, $subject) : null,
            'amount' => $amount === null ? null : number_format($amount, 2, '.', ''),
            'flow' => $this->flowPayload($flow),
            'assignees' => $subject !== null ? $this->draftAssignees($subjectType, $subject) : null,
            'steps' => $steps->map(fn (ApprovalStep $step): array => [
                'position' => $step->position,
                'key' => $step->key,
                'label' => $step->label,
                'labelKh' => $step->label_kh,
                'actionMode' => $step->action_mode,
                'allowedActions' => $step->isDecide() ? ($step->allowed_actions ?? []) : [],
                'showOnPrint' => $step->show_on_print,
                'defaultAssigneeId' => $step->isDecide() ? $step->default_user_id : null,
                'candidates' => $step->isDecide() ? $candidates : null,
            ])->values()->all(),
        ];
    }

    /**
     * Persists the approver selection a user made in the submit panel without
     * creating the approval request — "Save" stores it, "Submit" consumes it.
     * Each position may hold several users (co-signed steps).
     *
     * @param  array<int|string, mixed>  $assignees  step position => user id or list of user ids
     * @return array<string, mixed>
     */
    public function saveDraft(string $subjectType, string $subjectId, array $assignees, User $user): array
    {
        $subject = $this->subjects->find($subjectType, $subjectId);

        $normalized = $this->normalizeAssignees($assignees);

        $this->storeDraft($subjectType, (string) $subject->getKey(), $normalized, $user);

        return [
            'subjectType' => $subjectType,
            'subjectId' => (string) $subject->getKey(),
            'assignees' => $normalized,
        ];
    }

    public function submit(string $subjectType, string $subjectId, array $assignees, User $user): ApprovalRequest
    {
        return DB::transaction(function () use ($subjectType, $subjectId, $assignees, $user): ApprovalRequest {
            $subject = $this->subjects->find($subjectType, $subjectId);
            $amount = $this->subjects->amount($subjectType, $subject);

            $pendingExists = ApprovalRequest::query()
                ->where('subject_type', $subjectType)
                ->where('subject_id', (string) $subject->getKey())
                ->where('status', ApprovalRequest::STATUS_PENDING)
                ->exists();

            if ($pendingExists) {
                throw ValidationException::withMessages([
                    'subjectId' => 'A pending approval request already exists for this document.',
                ]);
            }

            $this->subjects->ensureSubmittable($subjectType, $subject);

            [$setting, $flow] = $this->resolveFlow($subjectType);

            $steps = $flow->steps()->get();
            $assigneesByPosition = $this->normalizeAssignees($assignees);
            $snapshotSteps = [];
            $errors = [];
            $stepAssigneeIds = [];

            foreach ($steps as $step) {
                $ids = $step->isDecide()
                    ? ($assigneesByPosition[$step->position] ?? $assigneesByPosition[(string) $step->position] ?? [])
                    : [];

                // The step's default responder applies whenever the submitter
                // did not override it.
                if ($step->isDecide() && $ids === [] && $step->default_user_id !== null) {
                    $ids = [(int) $step->default_user_id];
                }

                $stepAssigneeIds[$step->position] = $ids;

                if ($step->isDecide() && $ids === []) {
                    $errors["assignees.{$step->position}"] = "A responsible user is required for the {$step->label} step.";
                }

                $snapshotSteps[] = [
                    'position' => $step->position,
                    'key' => $step->key,
                    'label' => $step->label,
                    'labelKh' => $step->label_kh,
                    'actionMode' => $step->action_mode,
                    'allowedActions' => $step->isDecide() ? ($step->allowed_actions ?? []) : [],
                    'showOnPrint' => $step->show_on_print,
                    'assigneeId' => $ids[0] ?? null,
                    'assignees' => [],
                    'assigneeName' => null,
                    'assigneePosition' => null,
                    'assigneeDepartment' => null,
                    'assigneeSignature' => null,
                ];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $assigneeIds = collect($stepAssigneeIds)->flatten()->unique()->values()->all();

            $assignees = $assigneeIds === []
                ? collect()
                : User::query()
                    ->whereIn('id', $assigneeIds)
                    ->get(['id', 'name', 'signature_path'])
                    ->keyBy('id');

            // The acting user instance may carry a partial attribute set (strict
            // mode); read the submitter's frozen identity from a fresh row.
            $submitter = User::query()
                ->select(['id', 'name', 'signature_path'])
                ->findOrFail($user->getKey());

            // One lookup freezes every signer's (and the record-step
            // submitter's) position/department from the HRM profile.
            $titles = $this->titles->forUsers([
                ...array_map(fn ($id): int => (int) $id, $assigneeIds),
                (int) $submitter->getKey(),
            ]);

            foreach ($snapshotSteps as $index => $step) {
                $ids = $stepAssigneeIds[$step['position']] ?? [];

                if ($ids !== []) {
                    $signers = collect($ids)
                        ->map(fn (int $assigneeId): ?User => $assignees->get($assigneeId))
                        ->filter()
                        ->map(fn (User $assignee): array => [
                            'id' => $assignee->getKey(),
                            'name' => $assignee->name,
                            'position' => $titles[(int) $assignee->getKey()]['position'] ?? null,
                            'department' => $titles[(int) $assignee->getKey()]['department'] ?? null,
                            'signature' => $assignee->signature_path,
                        ])
                        ->values()
                        ->all();

                    $snapshotSteps[$index]['assignees'] = $signers;

                    $firstSigner = $signers[0] ?? null;
                    $snapshotSteps[$index]['assigneeName'] = $firstSigner['name'] ?? null;
                    $snapshotSteps[$index]['assigneePosition'] = $firstSigner['position'] ?? null;
                    $snapshotSteps[$index]['assigneeDepartment'] = $firstSigner['department'] ?? null;
                    $snapshotSteps[$index]['assigneeSignature'] = $firstSigner['signature'] ?? null;
                } elseif ($step['actionMode'] === ApprovalStep::MODE_RECORD) {
                    $snapshotSteps[$index]['assigneeName'] = $submitter->name;
                    $snapshotSteps[$index]['assigneePosition'] = $titles[(int) $submitter->getKey()]['position'] ?? null;
                    $snapshotSteps[$index]['assigneeDepartment'] = $titles[(int) $submitter->getKey()]['department'] ?? null;
                    $snapshotSteps[$index]['assigneeSignature'] = $submitter->signature_path;
                }
            }

            $request = ApprovalRequest::create([
                'subject_type' => $subjectType,
                'subject_id' => (string) $subject->getKey(),
                'approval_setting_id' => $setting->getKey(),
                'approval_flow_id' => $flow->getKey(),
                'amount_snapshot' => $amount,
                'status' => ApprovalRequest::STATUS_PENDING,
                'snapshot' => [
                    'documentCode' => $this->subjects->code($subjectType, $subject),
                    'document' => $this->subjects->documentSnapshot($subjectType, $subject),
                    'flow' => $this->flowPayload($flow),
                    'steps' => $snapshotSteps,
                ],
                'created_by' => $user->getKey(),
                'updated_by' => $user->getKey(),
            ]);

            // The saved draft has served its purpose once the request exists.
            ApprovalDraft::query()
                ->where('subject_type', $subjectType)
                ->where('subject_id', (string) $subject->getKey())
                ->delete();

            foreach ($stepAssigneeIds as $position => $ids) {
                foreach ($ids as $assigneeId) {
                    ApprovalRequestStepAssignee::query()->create([
                        'approval_request_id' => $request->getKey(),
                        'step_position' => (int) $position,
                        'user_id' => $assigneeId,
                    ]);
                }
            }

            $this->parkOnNextStep($request, $snapshotSteps, -1, $user);
            $request->refresh();

            if ($request->status === ApprovalRequest::STATUS_PENDING) {
                $this->dispatchStatusChanged($request, (int) $user->getKey());
            }

            return $request;
        });
    }

    /**
     * The submitter pulls their own request back before anyone decides it.
     * The subject returns to draft so it can be corrected and submitted again;
     * the cancelled row stays as the audit trail of the withdrawn round.
     */
    public function cancel(ApprovalRequest $approval, User $user): ApprovalRequest
    {
        return DB::transaction(function () use ($approval, $user): ApprovalRequest {
            $request = ApprovalRequest::query()
                ->whereKey($approval->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $request->isPending()) {
                throw ValidationException::withMessages([
                    'status' => "Only a pending approval request can be cancelled, this one is '{$request->status}'.",
                ]);
            }

            if ((int) $request->created_by !== (int) $user->getKey()) {
                abort(403, 'Only the submitter can cancel this approval request.');
            }

            $current = collect($request->snapshot['steps'])
                ->firstWhere('position', $request->current_position);

            $this->recordAction($request, [
                'position' => (int) ($current['position'] ?? $request->current_position ?? 0),
                'key' => $current['key'] ?? 'cancel',
                'label' => $current['label'] ?? 'Cancelled',
            ], 'cancel', $user);

            // Before any downstream handler so same-transaction result rows are
            // never mistaken for stale action-required alerts to edit.
            event(new ApprovalActed(
                requestId: (string) $request->getKey(),
                action: 'cancel',
                actorId: (int) $user->getKey(),
            ));

            // The withdraw releases every co-signer who never acted.
            ApprovalRequestStepAssignee::query()
                ->where('approval_request_id', $request->getKey())
                ->whereNull('acted_at')
                ->update(['acted_at' => now()]);

            $request->update([
                'status' => ApprovalRequest::STATUS_CANCELLED,
                'current_position' => null,
                'current_assignee_id' => null,
                'decided_at' => null,
                'updated_by' => $user->getKey(),
            ]);

            // Freed back to draft — keep the withdrawn round's approvers as
            // the selection for the next submission.
            $this->restoreDraft($request, $user);

            $this->dispatchStatusChanged($request, (int) $user->getKey());

            return $request->refresh();
        });
    }

    public function act(ApprovalRequest $approval, string $action, ?string $comment, User $user): ApprovalRequest
    {
        return DB::transaction(function () use ($approval, $action, $comment, $user): ApprovalRequest {
            $request = ApprovalRequest::query()
                ->whereKey($approval->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $request->isPending()) {
                throw ValidationException::withMessages([
                    'action' => 'This approval request is no longer pending.',
                ]);
            }

            $assigneeRow = ApprovalRequestStepAssignee::query()
                ->where('approval_request_id', $request->getKey())
                ->where('step_position', $request->current_position)
                ->where('user_id', $user->getKey())
                ->whereNull('acted_at')
                ->first();

            // Co-signed steps authorize any responsible user who still owes the
            // decision; rounds opened before co-signing existed fall back to the
            // single frozen assignee. Authority is the assignment itself.
            if ($assigneeRow === null && (int) $request->current_assignee_id !== (int) $user->getKey()) {
                abort(403, 'You are not the responsible user for the current step.');
            }

            $current = collect($request->snapshot['steps'])
                ->firstWhere('position', $request->current_position);

            $allowed = $current['allowedActions'] ?? [];

            if (! in_array($action, $allowed, true)) {
                throw ValidationException::withMessages([
                    'action' => "The {$action} action is not allowed at the {$current['label']} step.",
                ]);
            }

            $this->recordAction($request, $current, $action, $user, $comment);

            // Before any downstream handler so same-transaction result rows are
            // never mistaken for stale action-required alerts to edit; jobs run
            // afterCommit and re-read the committed decision.
            event(new ApprovalActed(
                requestId: (string) $request->getKey(),
                action: $action,
                actorId: (int) $user->getKey(),
                comment: $comment,
                stepLabel: is_string($current['label'] ?? null) ? $current['label'] : null,
            ));

            if ($action === 'approve') {
                $assigneeRow?->update(['acted_at' => now()]);

                $remaining = $this->pendingAssigneeIds($request, $current);

                if ($remaining !== []) {
                    // Every co-signer must approve — the round stays on this
                    // step, parked on the next one who still owes a decision.
                    $request->update([
                        'current_assignee_id' => $remaining[0],
                        'updated_by' => $user->getKey(),
                    ]);

                    return $request->refresh();
                }

                $this->parkOnNextStep(
                    $request,
                    $request->snapshot['steps'],
                    (int) $request->current_position,
                    $user,
                );

                return $request->refresh();
            }

            // A single reject/return closes the round for everyone — release
            // every co-signer who never acted, on this and any later step.
            ApprovalRequestStepAssignee::query()
                ->where('approval_request_id', $request->getKey())
                ->whereNull('acted_at')
                ->update(['acted_at' => now()]);

            $status = $action === 'reject' ? ApprovalRequest::STATUS_REJECTED : ApprovalRequest::STATUS_RETURNED;

            $request->update([
                'status' => $status,
                'current_position' => null,
                'current_assignee_id' => null,
                'decided_at' => now(),
                'updated_by' => $user->getKey(),
            ]);

            // A returned document is editable again — hand the owner back the
            // approver selection the round actually ran with.
            if ($action === 'return') {
                $this->restoreDraft($request, $user);
            }

            $this->dispatchStatusChanged($request, (int) $user->getKey());

            return $request->refresh();
        });
    }

    /**
     * The approver selection saved by "Save" for this document, if any —
     * string-keyed step position => list of user ids.
     *
     * @return array<string, array<int, int>>|null
     */
    private function draftAssignees(string $subjectType, Model $subject): ?array
    {
        $draft = ApprovalDraft::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', (string) $subject->getKey())
            ->first();

        if ($draft === null) {
            return null;
        }

        $assignees = [];
        foreach ((array) $draft->assignees as $position => $value) {
            $ids = array_values(array_unique(array_filter(array_map('intval', is_array($value) ? $value : [$value]))));

            if ($ids !== []) {
                $assignees[(string) $position] = $ids;
            }
        }

        return $assignees;
    }

    /**
     * Every active user is a pickable responder — authority is the
     * assignment itself, not a role matrix.
     *
     * @return array<int, array{id: int|string, name: string}>
     */
    private function candidates(): array
    {
        $users = User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $titles = $this->titles->forUsers(
            $users->map(fn (User $user): int => (int) $user->getKey())->all(),
        );

        return $users
            ->map(fn (User $user): array => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'position' => $titles[(int) $user->getKey()]['position'] ?? null,
                'department' => $titles[(int) $user->getKey()]['department'] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * One shared row write for every draft path (Save button, round unwind) —
     * firstOrNew keeps a repeat write per document a replace, never a second
     * draft.
     *
     * @param  array<string, array<int, int>>  $normalized
     */
    private function storeDraft(string $subjectType, string $subjectId, array $normalized, User $user): void
    {
        $draft = ApprovalDraft::query()->firstOrNew([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
        ]);
        $draft->assignees = $normalized;
        $draft->updated_by = $user->getKey();
        if (! $draft->exists) {
            $draft->created_by = $user->getKey();
        }
        $draft->save();
    }

    /**
     * Re-seeds the approver selection from the frozen snapshot once the
     * document is editable again (returned or cancelled round). submit()
     * consumed the saved draft, so without this the owner would reopen an
     * empty submit panel and lose the users the round actually ran with.
     */
    private function restoreDraft(ApprovalRequest $request, User $actor): void
    {
        $byPosition = [];

        foreach ((array) $request->snapshot['steps'] as $step) {
            if (! isset($step['position'])) {
                continue;
            }

            $ids = array_column((array) ($step['assignees'] ?? []), 'id');

            if ($ids !== []) {
                $byPosition[(int) $step['position']] = $ids;
            }
        }

        if ($byPosition === []) {
            return;
        }

        $this->storeDraft(
            $request->subject_type,
            $request->subject_id,
            $this->normalizeAssignees($byPosition),
            $actor,
        );
    }

    /**
     * Stamps any record steps at or before $afterPosition, then parks the
     * request on the next decide step — or completes the request when no
     * decide step remains.
     *
     * @param  array<int, array<string, mixed>>  $steps
     */
    private function parkOnNextStep(ApprovalRequest $request, array $steps, int $afterPosition, User $actor): void
    {
        foreach ($steps as $step) {
            if ($step['position'] <= $afterPosition) {
                continue;
            }

            if ($step['actionMode'] === ApprovalStep::MODE_RECORD) {
                $this->recordAction($request, $step, 'record', $request->creator ?? $actor);

                continue;
            }

            $assigneeIds = $this->pendingAssigneeIds($request, $step);

            if ($assigneeIds === []) {
                $hasRows = ApprovalRequestStepAssignee::query()
                    ->where('approval_request_id', $request->getKey())
                    ->where('step_position', $step['position'])
                    ->exists();

                if ($hasRows) {
                    // Every co-signer of this step already acted — move on.
                    continue;
                }

                // Rounds opened before co-signing existed carry no rows —
                // park on the frozen snapshot assignees.
                $assigneeIds = $this->snapshotAssigneeIds($step);
            }

            if ($assigneeIds === []) {
                continue;
            }

            $request->update([
                'current_position' => $step['position'],
                'current_assignee_id' => $assigneeIds[0],
                'updated_by' => $actor->getKey(),
            ]);

            return;
        }

        $request->update([
            'status' => ApprovalRequest::STATUS_APPROVED,
            'current_position' => null,
            'current_assignee_id' => null,
            'decided_at' => now(),
            'updated_by' => $actor->getKey(),
        ]);

        $this->dispatchStatusChanged($request, (int) $actor->getKey());
    }

    /**
     * Users at the snapshot step who still owe a decision. Co-signed rounds
     * track this in the pivot; rounds predating it have no rows, so callers
     * fall back to the frozen snapshot.
     *
     * @param  array<string, mixed>  $step
     * @return array<int, int>
     */
    private function pendingAssigneeIds(ApprovalRequest $request, array $step): array
    {
        return ApprovalRequestStepAssignee::query()
            ->where('approval_request_id', $request->getKey())
            ->where('step_position', (int) $step['position'])
            ->whereNotNull('user_id')
            ->whereNull('acted_at')
            ->pluck('user_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * The frozen assignee ids of a round opened before co-signing existed.
     *
     * @param  array<string, mixed>  $step
     * @return array<int, int>
     */
    private function snapshotAssigneeIds(array $step): array
    {
        $ids = collect($step['assignees'] ?? [])
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->values()
            ->all();

        if ($ids === []) {
            $legacy = (int) ($step['assigneeId'] ?? 0);

            return $legacy > 0 ? [$legacy] : [];
        }

        return $ids;
    }

    /**
     * One position => list of user ids; scalars and empty/negative ids are
     * normalized away (a position with no valid pick simply drops out).
     *
     * @param  array<int|string, mixed>  $assignees
     * @return array<string, array<int, int>>
     */
    private function normalizeAssignees(array $assignees): array
    {
        $normalized = [];

        foreach ($assignees as $position => $value) {
            $ids = array_map('intval', is_array($value) ? array_values($value) : [$value]);
            $ids = array_values(array_unique(array_filter($ids, fn (int $id): bool => $id > 0)));

            if ($ids !== []) {
                $normalized[(string) $position] = $ids;
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $step
     */
    private function recordAction(ApprovalRequest $request, array $step, string $action, User $actor, ?string $comment = null): ApprovalAction
    {
        return ApprovalAction::create([
            'approval_request_id' => $request->getKey(),
            'step_position' => $step['position'],
            'step_key' => $step['key'],
            'action' => $action,
            'comment' => $comment,
            'acted_by' => $actor->getKey(),
            'acted_at' => now(),
        ]);
    }

    private function dispatchStatusChanged(ApprovalRequest $request, ?int $actedBy = null): void
    {
        event(new ApprovalStatusChanged(
            $request->subject_type,
            $request->subject_id,
            $request->status,
            $request->getKey(),
            $actedBy,
        ));
    }

    /**
     * The subject type's active flow — there is no amount-based selection,
     * and the flow service keeps at most one sibling active.
     *
     * @return array{0: ApprovalSetting, 1: ApprovalFlow}
     */
    private function resolveFlow(string $subjectType): array
    {
        $setting = ApprovalSetting::query()
            ->where('subject_type', $subjectType)
            ->where('is_active', true)
            ->first();

        if ($setting === null) {
            throw ValidationException::withMessages([
                'subjectType' => 'No approval workflow is configured for this document type.',
            ]);
        }

        $flow = $setting->flows()
            ->where('is_active', true)
            ->orderBy('created_at')
            ->first();

        if ($flow === null) {
            throw ValidationException::withMessages([
                'subjectType' => 'No active approval flow is configured for this document type.',
            ]);
        }

        return [$setting, $flow];
    }

    /**
     * @return array<string, mixed>
     */
    private function flowPayload(ApprovalFlow $flow): array
    {
        return [
            'id' => $flow->getKey(),
            'code' => $flow->code,
            'name' => $flow->name,
        ];
    }
}
