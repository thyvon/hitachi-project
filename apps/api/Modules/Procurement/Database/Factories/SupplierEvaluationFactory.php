<?php

namespace Modules\Procurement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Procurement\Models\SupplierEvaluation;

/**
 * Supplier evaluation header. Totals stay at zero because the service
 * computes them from the cell unit prices.
 *
 * @extends Factory<SupplierEvaluation>
 */
class SupplierEvaluationFactory extends Factory
{
    protected $model = SupplierEvaluation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => SupplierEvaluation::nextCode(),
            'status' => SupplierEvaluation::STATUS_DRAFT,
            'subject' => 'All Side',
            'evaluation_date' => now()->toDateString(),
            'note' => null,
            'recommended_quotation_id' => null,
            'awarded_total' => 0,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function inReview(): static
    {
        return $this->state(fn (): array => [
            'status' => SupplierEvaluation::STATUS_IN_REVIEW,
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn (): array => [
            'status' => SupplierEvaluation::STATUS_APPROVED,
        ]);
    }
}
