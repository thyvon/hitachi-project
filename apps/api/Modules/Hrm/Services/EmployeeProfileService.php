<?php

namespace Modules\Hrm\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Hrm\Models\EmployeeProfile;
use Modules\Hrm\Repositories\EmployeeProfileRepositoryInterface;

/**
 * Owns employee-profile history: every change closes the current row and
 * inserts a new current version, so employee detail stays auditable.
 */
class EmployeeProfileService
{
    public function __construct(private readonly EmployeeProfileRepositoryInterface $profiles) {}

    /**
     * Record a profile version for the user. Supplied keys change; omitted
     * keys inherit from the current row. A no-op returns the current row
     * without inserting a duplicate version.
     *
     * @param  array<string, mixed>  $data  only the keys the caller supplied
     */
    public function record(User $user, array $data, User $actor): EmployeeProfile
    {
        return DB::transaction(function () use ($user, $data, $actor): EmployeeProfile {
            $current = $this->profiles->currentFor($user);

            $attributes = $this->merge($data, $current);
            $effectiveFrom = $this->effectiveFrom($data, $current);

            if ($current !== null && $this->matches($current, $attributes)) {
                return $current;
            }

            if ($current !== null) {
                $this->profiles->update($current, [
                    'is_current' => false,
                    'effective_to' => $effectiveFrom,
                    'updated_by' => $actor->getKey(),
                ]);
            }

            $profile = $this->profiles->create([
                'user_id' => $user->getKey(),
                ...$attributes,
                'effective_from' => $effectiveFrom,
                'effective_to' => null,
                'is_current' => true,
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);

            return $profile->load('user:id,name,email');
        });
    }

    /**
     * Supplied keys win; everything else inherits from the current version
     * (or stays null on the first record). Empty strings normalize to null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function merge(array $data, ?EmployeeProfile $current): array
    {
        $keys = [
            'employee_no',
            'position',
            'department',
            'phone',
            'gender',
            'date_of_birth',
            'hire_date',
            'address',
        ];

        $attributes = [];

        foreach ($keys as $key) {
            $value = array_key_exists($key, $data)
                ? $data[$key]
                : $current?->getAttribute($key);

            $attributes[$key] = $value === '' ? null : $value;
        }

        return $attributes;
    }

    private function effectiveFrom(array $data, ?EmployeeProfile $current): string
    {
        $value = $data['effective_from'] ?? null;

        if (is_string($value) && $value !== '') {
            return $value;
        }

        // A same-day correction keeps the original version's start date.
        return $current?->effective_from?->toDateString() ?? now()->toDateString();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function matches(EmployeeProfile $profile, array $attributes): bool
    {
        foreach ($attributes as $key => $value) {
            // Inherited date attributes are Carbon instances; compare as
            // plain values so "1992-03-10" matches the stored date.
            if ($this->normalize($value) !== $this->normalize($profile->getAttribute($key))) {
                return false;
            }
        }

        return true;
    }

    private function normalize(mixed $value): ?string
    {
        if ($value instanceof Carbon) {
            return $value->toDateString();
        }

        return $value === null ? null : (string) $value;
    }
}
