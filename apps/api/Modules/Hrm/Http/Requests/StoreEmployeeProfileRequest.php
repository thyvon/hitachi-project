<?php

namespace Modules\Hrm\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Modules\Hrm\Models\EmployeeProfile;

class StoreEmployeeProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['employee_no', 'position', 'department', 'phone', 'gender', 'date_of_birth', 'hire_date', 'address', 'effective_from'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', $this->userExists()],
            'employee_no' => [
                'sometimes',
                'nullable',
                'string',
                'max:32',
                Rule::unique('employee_profiles', 'employee_no')
                    ->where('is_current', true)
                    ->whereNull('deleted_at')
                    ->ignore($this->currentProfileId()),
            ],
            'position' => ['sometimes', 'nullable', 'string', 'max:255'],
            'department' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'gender' => ['sometimes', 'nullable', Rule::in(EmployeeProfile::GENDERS)],
            'date_of_birth' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'hire_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'effective_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * Only the supplied keys are returned: omitted fields are inherited from
     * the current profile by the service rather than cleared.
     *
     * @return array<string, mixed>
     */
    public function profileData(): array
    {
        $data = [];

        foreach (['employee_no', 'position', 'department', 'phone', 'gender', 'date_of_birth', 'hire_date', 'address', 'effective_from'] as $key) {
            if ($this->exists($key)) {
                $data[$key] = $this->input($key);
            }
        }

        return $data;
    }

    private function userExists(): Exists
    {
        return Rule::exists('users', 'id')->whereNull('deleted_at');
    }

    /**
     * The target user's current version — the unique employee_no rule must
     * ignore it so re-posting an unchanged profile is a service-level no-op
     * rather than a duplicate-key 422.
     */
    private function currentProfileId(): ?string
    {
        $userId = (int) $this->integer('user_id');

        if ($userId <= 0) {
            return null;
        }

        $id = EmployeeProfile::query()
            ->where('user_id', $userId)
            ->where('is_current', true)
            ->whereNull('deleted_at')
            ->value('id');

        return is_string($id) ? $id : null;
    }
}
