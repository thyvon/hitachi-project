<?php

namespace Modules\Procurement\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Procurement\Models\PurchaseRequestLine;

/**
 * @mixin PurchaseRequestLine
 */
class PurchaseRequestLineResource extends JsonResource
{
    /**
     * @return array{
     *     id: string,
     *     code: string|null,
     *     description: string,
     *     uom: string|null,
     *     currency: string,
     *     qty: float,
     *     priceUnit: float,
     *     amount: float,
     *     position: int,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'description' => $this->description,
            'uom' => $this->uom,
            'currency' => $this->currency,
            'qty' => (float) $this->qty,
            'priceUnit' => (float) $this->price_unit,
            'amount' => (float) $this->amount,
            'position' => (int) $this->position,
        ];
    }
}
