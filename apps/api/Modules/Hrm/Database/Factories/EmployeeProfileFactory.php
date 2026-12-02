<?php

namespace Modules\Hrm\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Hrm\Models\EmployeeProfile;

/**
 * @extends Factory<EmployeeProfile>
 */
class EmployeeProfileFactory extends Factory
{
    protected $model = EmployeeProfile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'employee_no' => null,
            'position' => fake()->jobTitle(),
            'department' => null,
            'phone' => null,
            'gender' => null,
            'date_of_birth' => null,
            'hire_date' => null,
            'address' => null,
            'effective_from' => now()->toDateString(),
            'effective_to' => null,
            'is_current' => true,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function superseded(): static
    {
        return $this->state(fn (): array => [
            'is_current' => false,
            'effective_to' => now()->subDay()->toDateString(),
        ]);
    }
}
