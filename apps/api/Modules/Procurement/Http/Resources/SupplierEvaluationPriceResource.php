<?php

namespace Modules\Procurement\Http\Resources;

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
     * zipping each block's cells against the document's lines.
     *
     * @return array{
     *     id: string,
     *     lineId: string,
     *     unitPrice: float,
     *     lineTotal: float,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lineId' => $this->supplier_evaluation_line_id,
            'unitPrice' => (float) $this->unit_price,
            'lineTotal' => (float) $this->line_total,
        ];
    }
}
