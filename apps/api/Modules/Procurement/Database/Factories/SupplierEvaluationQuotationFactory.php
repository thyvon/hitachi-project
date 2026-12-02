<?php

namespace Modules\Procurement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Procurement\Models\SupplierEvaluation;
use Modules\Procurement\Models\SupplierEvaluationQuotation;

/**
 * One supplier column block. total_amount stays at zero because the service
 * derives it from the cell line totals.
 *
 * @extends Factory<SupplierEvaluationQuotation>
 */
class SupplierEvaluationQuotationFactory extends Factory
{
    protected $model = SupplierEvaluationQuotation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_evaluation_id' => SupplierEvaluation::factory(),
            'supplier_name' => fake()->company(),
            'payment_terms' => 'By cash',
            'total_amount' => 0,
            'position' => 0,
        ];
    }
}
