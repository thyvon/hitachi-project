<?php

namespace Modules\Procurement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Procurement\Models\SupplierEvaluation;
use Modules\Procurement\Models\SupplierEvaluationLine;

/**
 * One item row on the comparison matrix — shared across every supplier.
 *
 * @extends Factory<SupplierEvaluationLine>
 */
class SupplierEvaluationLineFactory extends Factory
{
    protected $model = SupplierEvaluationLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_evaluation_id' => SupplierEvaluation::factory(),
            'position' => 0,
            'description' => fake()->words(4, true),
            'qty' => 1,
            'remark' => null,
        ];
    }
}
