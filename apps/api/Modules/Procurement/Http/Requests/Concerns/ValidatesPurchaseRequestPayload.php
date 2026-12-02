<?php

namespace Modules\Procurement\Http\Requests\Concerns;

use Illuminate\Validation\Rule;
use Modules\Procurement\Models\PurchaseRequest;

/**
 * Shared purchase request payload rules for Store/Update. The line list is
 * always submitted whole (full-replace semantics). `code`, `status`,
 * `total_amount`, and line `amount`/`position` are server-owned and never
 * accepted from the client.
 */
trait ValidatesPurchaseRequestPayload
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function purchaseRequestRules(): array
    {
        return [
            'pr_date' => ['required', 'date'],
            'vendor_type' => ['required', 'string', Rule::in(PurchaseRequest::VENDOR_TYPES)],
            'project_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'delivery_date' => ['sometimes', 'nullable', 'date'],
            'delivery_place' => ['sometimes', 'nullable', 'string', 'max:255'],
            'department' => ['required', 'string', Rule::in(PurchaseRequest::DEPARTMENTS)],
            'including_vat' => ['sometimes', 'boolean'],
            'remark' => ['sometimes', 'nullable', 'string'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.uom' => ['sometimes', 'nullable', 'string', 'max:32'],
            'lines.*.currency' => ['sometimes', 'string', 'size:3'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.price_unit' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * Column-bound payload for the service (lines array intact, re-indexed).
     *
     * @return array<string, mixed>
     */
    public function purchaseRequestData(): array
    {
        return [
            'pr_date' => $this->validated('pr_date'),
            'vendor_type' => $this->validated('vendor_type'),
            'project_name' => $this->validated('project_name'),
            'delivery_date' => $this->validated('delivery_date'),
            'delivery_place' => $this->validated('delivery_place'),
            'department' => $this->validated('department'),
            'including_vat' => (bool) $this->validated('including_vat', false),
            'remark' => $this->validated('remark'),
            'lines' => array_values($this->validated('lines', [])),
        ];
    }
}
