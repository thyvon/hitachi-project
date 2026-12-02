<?php

namespace Modules\Procurement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Procurement\Models\SupplierEvaluation;
use Modules\Procurement\Models\SupplierEvaluationLine;
use Modules\Procurement\Models\SupplierEvaluationPrice;
use Modules\Procurement\Models\SupplierEvaluationQuotation;

/**
 * One item × supplier cell. line_total stays at zero because the service
 * derives it from qty × unit_price.
 *
 * @extends Factory<SupplierEvaluationPrice>
 */
class SupplierEvaluationPriceFactory extends Factory
{
    protected $model = SupplierEvaluationPrice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_evaluation_id' => SupplierEvaluation::factory(),
            'supplier_evaluation_quotation_id' => SupplierEvaluationQuotation::factory(),
            'supplier_evaluation_line_id' => SupplierEvaluationLine::factory(),
            'unit_price' => 0,
            'line_total' => 0,
        ];
    }
}
