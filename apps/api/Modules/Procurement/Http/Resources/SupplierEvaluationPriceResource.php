<?php

namespace Modules\Procurement\Http\Resources;

use App\Support\PrintFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Procurement\Models\SupplierEvaluationPrice;

/**
 * @mixin SupplierEvaluationPrice
 */
class SupplierEvaluationPriceResource extends JsonResource
{
    /**
     * `lineId` is the cell's row key — the web reassembles the matrix by
     * zipping each block's cells against the document's lines. `expression`
     * is the sheet's wide cell: whatever the user typed, or — when it was
     * left blank — the formula derived from the same stored numbers, so an
     * empty field can never print an empty cell. `isWinner` is the per-item
     * choice the sheet marks: at most one cell per line carries true.
     *
     * @return array{
     *     id: string,
     *     lineId: string,
     *     unitPrice: float,
     *     lineTotal: float,
     *     expression: string|null,
     *     isWinner: bool,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lineId' => $this->supplier_evaluation_line_id,
            'unitPrice' => (float) $this->unit_price,
            'lineTotal' => (float) $this->line_total,
            'expression' => $this->typedExpression()
                ?? ($this->relationLoaded('line') && $this->line !== null
                    ? PrintFormatter::priceExpression(
                        $this->line->qty,
                        $this->unit_price,
                        $this->line_total,
                    )
                    : null),
            'isWinner' => (bool) $this->is_winner,
        ];
    }

    /** The wide cell exactly as the user typed it, or null when blank. */
    private function typedExpression(): ?string
    {
        $expression = is_string($this->expression) ? trim($this->expression) : '';

        return $expression === '' ? null : $expression;
    }
}
