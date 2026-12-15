<?php

namespace Modules\Procurement\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Procurement\Models\SupplierEvaluation;
use Modules\Procurement\Models\SupplierEvaluationLine;
use Modules\Procurement\Models\SupplierEvaluationPrice;
use Modules\Procurement\Models\SupplierEvaluationQuotation;

/**
 * Owns every write on a supplier evaluation: the server-generated `SE-HEC###`
 * code, the matrix of supplier blocks × item lines, every derived number, and
 * the draft lifecycle. Client-supplied codes, statuses, line totals and block
 * totals are never trusted — they are recomputed here so the printed sheet and
 * the approval amount always reconcile.
 */
class SupplierEvaluationService
{
    /**
     * @param  array<string, mixed>  $data  from supplierEvaluationData()
     */
    public function create(array $data, User $user): SupplierEvaluation
    {
        return $this->withCodeRetry(function () use ($data, $user): SupplierEvaluation {
            return DB::transaction(function () use ($data, $user): SupplierEvaluation {
                $supplierEvaluation = SupplierEvaluation::create([
                    'code' => SupplierEvaluation::nextCode(),
                    'status' => SupplierEvaluation::STATUS_DRAFT,
                    'subject' => $data['subject'],
                    'evaluation_date' => $data['evaluation_date'],
                    'note' => $data['note'] ?? null,
                    'recommended_quotation_id' => null,
                    'awarded_total' => 0,
                    'created_by' => $user->getKey(),
                    'updated_by' => $user->getKey(),
                ]);

                $this->syncMatrix($supplierEvaluation, $data, $user);

                return $supplierEvaluation->refresh();
            });
        });
    }

    /**
     * @param  array<string, mixed>  $data  from supplierEvaluationData()
     */
    public function update(SupplierEvaluation $supplierEvaluation, array $data, User $user): SupplierEvaluation
    {
        $this->ensureEditable($supplierEvaluation);

        return DB::transaction(function () use ($supplierEvaluation, $data, $user): SupplierEvaluation {
            $supplierEvaluation->update([
                'subject' => $data['subject'],
                'evaluation_date' => $data['evaluation_date'],
                'note' => $data['note'] ?? null,
                'updated_by' => $user->getKey(),
            ]);

            // Wholesale replace: forceDelete so re-entered cells never collide
            // with soft-deleted rows on the unique (quotation, line) index.
            $supplierEvaluation->prices()->forceDelete();
            $supplierEvaluation->quotations()->forceDelete();
            $supplierEvaluation->lines()->forceDelete();

            $this->syncMatrix($supplierEvaluation, $data, $user);

            return $supplierEvaluation->refresh();
        });
    }

    public function ensureEditable(SupplierEvaluation $supplierEvaluation): void
    {
        if ($supplierEvaluation->status !== SupplierEvaluation::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => "A supplier evaluation with status '{$supplierEvaluation->status}' cannot be modified.",
            ]);
        }
    }

    public function ensureDeletable(SupplierEvaluation $supplierEvaluation): void
    {
        if ($supplierEvaluation->status !== SupplierEvaluation::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => "Only a draft supplier evaluation can be deleted, this one is '{$supplierEvaluation->status}'.",
            ]);
        }
    }

    /**
     * Write lines, supplier blocks and every cell in one pass, then stamp the
     * derived numbers: cell line_total = qty × unit_price, block total_amount
     * = Σ line_total, awarded_total = Σ of every winning cell's line total,
     * recommended_quotation_id = the supplier that won the most items.
     *
     * The winner flags arrive per cell (one per line, enforced by the
     * FormRequest), so a split award is representable — and the approval
     * amount is the whole awarded sum, not one block's total.
     *
     * Children are bulk-inserted (one statement each) so a wide matrix stays
     * cheap regardless of how many suppliers or items it carries.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncMatrix(SupplierEvaluation $supplierEvaluation, array $data, User $user): void
    {
        $now = now();

        $lineRows = [];
        $lineIds = [];
        $qtys = [];

        foreach (array_values($data['lines']) as $position => $line) {
            $id = (string) Str::ulid();
            $lineIds[] = $id;
            $qtys[] = (float) $line['qty'];

            $lineRows[] = [
                'id' => $id,
                'supplier_evaluation_id' => $supplierEvaluation->getKey(),
                'position' => $position,
                'description' => $line['description'],
                'qty' => $line['qty'],
                'remark' => $line['remark'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        SupplierEvaluationLine::insert($lineRows);

        $quotationRows = [];
        $quotationIds = [];

        foreach (array_values($data['quotations']) as $position => $quotation) {
            $id = (string) Str::ulid();
            $quotationIds[] = $id;

            $quotationRows[] = [
                'id' => $id,
                'supplier_evaluation_id' => $supplierEvaluation->getKey(),
                'supplier_name' => $quotation['supplier_name'],
                'payment_terms' => $quotation['payment_terms'] ?? null,
                'total_amount' => 0,
                'position' => $position,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        SupplierEvaluationQuotation::insert($quotationRows);

        $priceRows = [];
        $totals = array_fill(0, count($quotationIds), 0.0);
        // Winning cells by quotation (for recommended) and by line (for the
        // awarded sum) — both derived here so no client number is trusted.
        $winnerCounts = array_fill(0, count($quotationIds), 0);
        $awardedTotal = 0.0;

        foreach ($quotationRows as $quotationIndex => $quotation) {
            // FormRequest guarantees one cell per line, in line order.
            foreach (array_values($data['quotations'][$quotationIndex]['prices']) as $lineIndex => $price) {
                $lineTotal = round($qtys[$lineIndex] * (float) $price['unit_price'], 2);
                $totals[$quotationIndex] += $lineTotal;

                $isWinner = (bool) ($price['is_winner'] ?? false);

                if ($isWinner) {
                    $winnerCounts[$quotationIndex]++;
                    $awardedTotal += $lineTotal;
                }

                // The wide cell is typed by the user; blank stays null so the
                // resource can derive it instead of storing a stale formula.
                $expression = isset($price['expression']) ? trim((string) $price['expression']) : '';

                $priceRows[] = [
                    'id' => (string) Str::ulid(),
                    'supplier_evaluation_id' => $supplierEvaluation->getKey(),
                    'supplier_evaluation_quotation_id' => $quotation['id'],
                    'supplier_evaluation_line_id' => $lineIds[$lineIndex],
                    'unit_price' => $price['unit_price'],
                    'line_total' => $lineTotal,
                    'expression' => $expression === '' ? null : $expression,
                    'is_winner' => $isWinner,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        SupplierEvaluationPrice::insert($priceRows);

        foreach ($quotationRows as $quotationIndex => $quotation) {
            SupplierEvaluationQuotation::query()
                ->whereKey($quotation['id'])
                ->update([
                    'total_amount' => round($totals[$quotationIndex], 2),
                    'updated_at' => $now,
                ]);
        }

        // The recommended supplier is the one that won the most items; a tie
        // keeps the earlier block, and no winner at all means no
        // recommendation (the approval amount stays 0).
        $recommendedIndex = null;

        foreach ($winnerCounts as $index => $count) {
            if ($count > 0 && ($recommendedIndex === null || $count > $winnerCounts[$recommendedIndex])) {
                $recommendedIndex = $index;
            }
        }

        $supplierEvaluation->update([
            'recommended_quotation_id' => $recommendedIndex === null ? null : $quotationIds[$recommendedIndex],
            'awarded_total' => round($awardedTotal, 2),
            'updated_by' => $user->getKey(),
        ]);
    }

    /**
     * Concurrent creates can race on `nextCode()`; unique `code` is the
     * authority — retry a few times with a fresh sequence before failing.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function withCodeRetry(callable $callback): mixed
    {
        $attempts = 0;

        while (true) {
            try {
                return $callback();
            } catch (UniqueConstraintViolationException $exception) {
                $attempts++;

                if ($attempts >= 3 || ! str_contains($exception->getMessage(), 'code')) {
                    throw $exception;
                }
            }
        }
    }
}
