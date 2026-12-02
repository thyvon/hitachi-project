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
     * is the print sheet's wide cell, built from the same stored numbers, so
     * what the screen shows cannot drift from what the PDF prints.
     *
     * @return array{
     *     id: string,
     *     lineId: string,
     *     unitPrice: float,
     *     lineTotal: float,
     *     expression: string|null,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lineId' => $this->supplier_evaluation_line_id,
            'unitPrice' => (float) $this->unit_price,
            'lineTotal' => (float) $this->line_total,
            'expression' => $this->relationLoaded('line') && $this->line !== null
                ? PrintFormatter::priceExpression(
                    $this->line->qty,
                    $this->unit_price,
                    $this->line_total,
                )
                : null,
        ];
    }
}
