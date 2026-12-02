<?php

namespace App\Services;

use App\Support\Currency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Maps a subject_type (the "module" being approved) to the metadata the
 * generic approval engine needs: which model backs it, where its amount and
 * code live, and which permission guards submission.
 *
 * Inversion: core never imports a module (`deptrac` `App: []`), so subject
 * modules call `register()` from their service provider with their own model
 * and snapshot closure. Adding a module to approvals = one registration.
 */
class ApprovalSubjectRegistry
{
    /**
     * `currency_column`/`exchange_rate_column` mark subjects recorded in a
     * non-USD currency; their amount converts to USD at the registry
     * boundary because flow bands are USD-scale. Subjects without those
     * columns keep their raw amount.
     *
     * `submittable_statuses` freezes a subject once it has been decided:
     * only these statuses may enter (or re-enter) the approval flow, so an
     * approved or rejected document can never open a new round.
     *
     * `type_value` discriminates subjects that share one model across several
     * subject types: a document whose `type` differs is rejected instead of
     * being routed through another subject type's flow.
     *
     * @var array<string, array{model: class-string<Model>, amount_column: string, code_column: string, permission: string, snapshot: callable(Model): array, label?: string, currency_column?: string, exchange_rate_column?: string, submittable_statuses?: array<int, string>, type_value?: string}>
     */
    private static array $subjects = [];

    /**
     * @param  array{model: class-string<Model>, amount_column: string, code_column: string, permission: string, snapshot: callable(Model): array, label?: string, currency_column?: string, exchange_rate_column?: string, submittable_statuses?: array<int, string>, type_value?: string}  $definition
     */
    public static function register(string $subjectType, array $definition): void
    {
        self::$subjects[$subjectType] = $definition;
    }

    /**
     * @return array{model: class-string<Model>, amount_column: string, code_column: string, permission: string, snapshot: callable(Model): array, label?: string, currency_column?: string, exchange_rate_column?: string, submittable_statuses?: array<int, string>, type_value?: string}
     */
    public function definition(string $subjectType): array
    {
        $definition = self::$subjects[$subjectType] ?? null;

        if ($definition === null) {
            throw ValidationException::withMessages([
                'subjectType' => "Unknown approval subject type '{$subjectType}'.",
            ]);
        }

        return $definition;
    }

    public function find(string $subjectType, string $subjectId): Model
    {
        $definition = $this->definition($subjectType);

        $subject = $definition['model']::query()->find($subjectId);

        if ($subject === null) {
            throw ValidationException::withMessages([
                'subjectId' => 'Record not found.',
            ]);
        }

        $typeValue = $definition['type_value'] ?? null;

        if ($typeValue !== null && (string) $subject->getAttribute('type') !== $typeValue) {
            throw ValidationException::withMessages([
                'subjectType' => 'The document does not match this approval subject type.',
            ]);
        }

        return $subject;
    }

    /**
     * A subject may only enter the approval flow from an editable status —
     * decided documents (approved/rejected) are frozen so a finished round
     * can never be reopened.
     */
    public function ensureSubmittable(string $subjectType, Model $subject): void
    {
        $statuses = $this->definition($subjectType)['submittable_statuses'] ?? null;

        if ($statuses === null) {
            return;
        }

        $status = (string) $subject->getAttribute('status');

        if (! in_array($status, $statuses, true)) {
            throw ValidationException::withMessages([
                'status' => "A document with status '{$status}' cannot be submitted for approval.",
            ]);
        }
    }

    public function amount(string $subjectType, Model $subject): float
    {
        $definition = $this->definition($subjectType);

        $amount = (float) $subject->getAttribute($definition['amount_column']);

        $currencyColumn = $definition['currency_column'] ?? null;
        if ($currencyColumn === null) {
            return $amount;
        }

        return Currency::toUsd(
            $amount,
            (string) $subject->getAttribute($currencyColumn),
            (float) $subject->getAttribute($definition['exchange_rate_column']),
        );
    }

    public function code(string $subjectType, Model $subject): ?string
    {
        $definition = $this->definition($subjectType);

        $code = $subject->getAttribute($definition['code_column']);

        return $code === null ? null : (string) $code;
    }

    /**
     * The document fields a round freezes at submit time. Every later round
     * snapshots its own copy, so approvers can see exactly what the owner
     * changed after a return instead of re-reading the whole document.
     *
     * @return array<string, mixed>
     */
    public function documentSnapshot(string $subjectType, Model $subject): array
    {
        return ($this->definition($subjectType)['snapshot'])($subject);
    }

    public static function permission(string $subjectType): ?string
    {
        return self::$subjects[$subjectType]['permission'] ?? null;
    }

    /**
     * Human label for a subject type in alert/UI copy. Unknown types fall
     * back to the raw value so a message never renders blank.
     */
    public static function label(string $subjectType): string
    {
        return self::$subjects[$subjectType]['label'] ?? $subjectType;
    }

    /**
     * Subject types the approval engine understands — the vocabulary the
     * configuration screens offer (settings, flows).
     *
     * @return array<int, string>
     */
    public static function types(): array
    {
        return array_keys(self::$subjects);
    }
}
