<?php

namespace Modules\Procurement\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Procurement\Models\PurchaseRequest;

class UpdatePurchaseRequestStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `cancelled` is the only manual move this phase — the approval engine
     * owns every other transition once it lands.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in([PurchaseRequest::STATUS_CANCELLED])],
        ];
    }
}
