<?php

namespace Modules\Procurement\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Procurement\Http\Requests\Concerns\ValidatesSupplierEvaluationPayload;

class UpdateSupplierEvaluationRequest extends FormRequest
{
    use ValidatesSupplierEvaluationPayload;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->supplierEvaluationRules();
    }
}
