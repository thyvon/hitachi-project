<?php

namespace Modules\Procurement\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Procurement\Models\SupplierEvaluationLine;

/**
 * @mixin SupplierEvaluationLine
 */
class SupplierEvaluationLineResource extends JsonResource
{
    /**
     * @return array{
     *     id: string,
     *     description: string,
     *     qty: float,
     *     remark: string|null,
     *     position: int,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'description' => $this->description,
            'qty' => (float) $this->qty,
            'remark' => $this->remark,
            'position' => (int) $this->position,
        ];
    }
}
