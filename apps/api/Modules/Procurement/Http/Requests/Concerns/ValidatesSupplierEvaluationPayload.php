<?php

namespace Modules\Procurement\Http\Requests\Concerns;

use Illuminate\Validation\Validator;

/**
 * Shared supplier evaluation payload rules for Store/Update. The matrix is
 * always submitted whole (full-replace semantics): every supplier block
 * carries exactly one unit price per item line, in line order, so the service
 * can derive cell totals, block totals and the awarded amount without any of
 * them arriving from the client.
 *
 * `code`, `status`, `line_total`, `total_amount`, `awarded_total`,
 * `recommended_quotation_id` and every `position` are server-owned. The
 * cell's `expression` is the opposite: free text typed the way the paper
 * form is filled in, so it is validated only for shape and length.
 */
trait ValidatesSupplierEvaluationPayload
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function supplierEvaluationRules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:255'],
            'evaluation_date' => ['required', 'date'],
            'note' => ['sometimes', 'nullable', 'string'],
            'recommended_index' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.remark' => ['sometimes', 'nullable', 'string'],
            'quotations' => ['required', 'array', 'min:2'],
            'quotations.*.supplier_name' => ['required', 'string', 'max:255'],
            'quotations.*.payment_terms' => ['sometimes', 'nullable', 'string', 'max:255'],
            'quotations.*.prices' => ['required', 'array'],
            'quotations.*.prices.*.unit_price' => ['required', 'numeric', 'min:0'],
            'quotations.*.prices.*.expression' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * A matrix is only complete when every supplier quoted on every line —
     * a missing cell would silently read as "no quote" and understate a
     * block total, so reject it here rather than at print time.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $data = $validator->getData();

            if (! isset($data['lines'], $data['quotations']) || ! is_array($data['lines']) || ! is_array($data['quotations'])) {
                return;
            }

            $lineCount = count($data['lines']);

            foreach (array_values($data['quotations']) as $index => $quotation) {
                $prices = isset($quotation['prices']) && is_array($quotation['prices']) ? $quotation['prices'] : [];

                if (count($prices) !== $lineCount) {
                    $validator->errors()->add(
                        "quotations.{$index}.prices",
                        "Each supplier must carry exactly {$lineCount} price cells, one per line.",
                    );
                }
            }

            $recommended = $data['recommended_index'] ?? null;

            if ($recommended !== null && $recommended !== ''
                && (int) $recommended >= count($data['quotations'])) {
                $validator->errors()->add('recommended_index', 'The recommended supplier does not exist.');
            }
        });
    }

    /**
     * Column-bound payload for the service (children re-indexed, so the
     * service can zip them positionally).
     *
     * @return array<string, mixed>
     */
    public function supplierEvaluationData(): array
    {
        $quotations = array_map(
            fn (array $quotation): array => [
                'supplier_name' => $quotation['supplier_name'],
                'payment_terms' => $quotation['payment_terms'] ?? null,
                'prices' => array_map(
                    fn (array $price): array => [
                        'unit_price' => $price['unit_price'],
                        'expression' => $price['expression'] ?? null,
                    ],
                    array_values($quotation['prices'] ?? []),
                ),
            ],
            array_values($this->validated('quotations', [])),
        );

        return [
            'subject' => $this->validated('subject'),
            'evaluation_date' => $this->validated('evaluation_date'),
            'note' => $this->validated('note'),
            'recommended_index' => $this->validated('recommended_index'),
            'lines' => array_values($this->validated('lines', [])),
            'quotations' => $quotations,
        ];
    }
}
