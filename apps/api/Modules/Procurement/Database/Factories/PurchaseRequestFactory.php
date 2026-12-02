<?php

namespace Modules\Procurement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Procurement\Models\PurchaseRequest;

/**
 * Purchase request header. Totals stay at zero because the service computes
 * them from the lines.
 *
 * @extends Factory<PurchaseRequest>
 */
class PurchaseRequestFactory extends Factory
{
    protected $model = PurchaseRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => PurchaseRequest::nextCode(),
            'status' => PurchaseRequest::STATUS_DRAFT,
            'pr_date' => now()->toDateString(),
            'vendor_type' => PurchaseRequest::VENDOR_GENERAL,
            'project_name' => fake()->optional()->words(4, true),
            'delivery_date' => null,
            'delivery_place' => 'Phnom Penh',
            'department' => PurchaseRequest::DEPARTMENT_SALE,
            'including_vat' => false,
            'total_amount' => 0,
            'remark' => null,
            'requested_by' => null,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => PurchaseRequest::STATUS_CANCELLED,
        ]);
    }
}
