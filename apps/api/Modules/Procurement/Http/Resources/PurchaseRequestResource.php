<?php

namespace Modules\Procurement\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Collection;
use Modules\Procurement\Models\PurchaseRequest;

/**
 * @mixin PurchaseRequest
 */
class PurchaseRequestResource extends JsonResource
{
    /**
     * Index rows omit `lines` (lean list at scale); show/store/update load them.
     *
     * @return array{
     *     id: string,
     *     code: string,
     *     status: string,
     *     prDate: string|null,
     *     vendorType: string,
     *     projectName: string|null,
     *     deliveryDate: string|null,
     *     deliveryPlace: string|null,
     *     department: string,
     *     includingVat: bool,
     *     totalAmount: float,
     *     remark: string|null,
     *     requestorName: string|null,
     *     lines: MissingValue|Collection,
     *     updatedAt: string|null,
     *     createdBy: string|null,
     *     createdById: int|null,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status,
            'prDate' => $this->pr_date?->format('Y-m-d'),
            'vendorType' => $this->vendor_type,
            'projectName' => $this->project_name,
            'deliveryDate' => $this->delivery_date?->format('Y-m-d'),
            'deliveryPlace' => $this->delivery_place,
            'department' => $this->department,
            'includingVat' => (bool) $this->including_vat,
            'totalAmount' => (float) $this->total_amount,
            'remark' => $this->remark,
            'requestorName' => $this->whenLoaded('requester', fn () => $this->requester?->name),
            'lines' => $this->relationLoaded('lines')
                ? PurchaseRequestLineResource::collection($this->lines)
                : new MissingValue,
            'updatedAt' => $this->updated_at?->format('Y-m-d H:i'),
            'createdBy' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'createdById' => $this->created_by,
        ];
    }
}
