<?php

namespace Modules\Procurement\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Collection;
use Modules\Procurement\Models\SupplierEvaluation;

/**
 * @mixin SupplierEvaluation
 */
class SupplierEvaluationResource extends JsonResource
{
    /**
     * Index rows omit `lines`/`quotations` (lean list at scale);
     * show/store/update load them.
     *
     * @return array{
     *     id: string,
     *     code: string,
     *     status: string,
     *     subject: string,
     *     evaluationDate: string|null,
     *     note: string|null,
     *     recommendedQuotationId: string|null,
     *     awardedTotal: float,
     *     lines: MissingValue|Collection,
     *     quotations: MissingValue|Collection,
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
            'subject' => $this->subject,
            'evaluationDate' => $this->evaluation_date?->format('Y-m-d'),
            'note' => $this->note,
            'recommendedQuotationId' => $this->recommended_quotation_id,
            'awardedTotal' => (float) $this->awarded_total,
            'lines' => $this->relationLoaded('lines')
                ? SupplierEvaluationLineResource::collection($this->lines)
                : new MissingValue,
            'quotations' => $this->relationLoaded('quotations')
                ? SupplierEvaluationQuotationResource::collection($this->quotations)
                : new MissingValue,
            'updatedAt' => $this->updated_at?->format('Y-m-d H:i'),
            'createdBy' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'createdById' => $this->created_by,
        ];
    }
}
