<?php

namespace Modules\Procurement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Procurement\Models\PurchaseRequest;
use Modules\Procurement\Models\PurchaseRequestLine;

/**
 * One line on a purchase request. Amount stays at zero because the service
 * derives it from qty × price_unit.
 *
 * @extends Factory<PurchaseRequestLine>
 */
class PurchaseRequestLineFactory extends Factory
{
    protected $model = PurchaseRequestLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_request_id' => PurchaseRequest::factory(),
            'position' => 0,
            'code' => null,
            'description' => fake()->words(4, true),
            'currency' => 'USD',
            'qty' => 1,
            'price_unit' => 0,
            'amount' => 0,
        ];
    }
}
