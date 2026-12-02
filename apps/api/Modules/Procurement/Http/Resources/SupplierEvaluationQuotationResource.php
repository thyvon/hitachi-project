<?php

namespace Modules\Procurement\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Collection;
use Modules\Procurement\Models\SupplierEvaluationQuotation;

/**
 * @mixin SupplierEvaluationQuotation
 */
class SupplierEvaluationQuotationResource extends JsonResource
{
    /**
     * @return array{
     *     id: string,
     *     supplierName: string,
     *     paymentTerms: string|null,
     *     totalAmount: float,
     *     position: int,
     *     prices: MissingValue|Collection,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'supplierName' => $this->supplier_name,
            'paymentTerms' => $this->payment_terms,
            'totalAmount' => (float) $this->total_amount,
            'position' => (int) $this->position,
            'prices' => $this->relationLoaded('prices')
                ? SupplierEvaluationPriceResource::collection($this->prices)
                : new MissingValue,
        ];
    }
}
