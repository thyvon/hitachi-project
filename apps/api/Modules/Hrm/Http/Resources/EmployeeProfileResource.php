<?php

namespace Modules\Hrm\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Hrm\Models\EmployeeProfile;

/**
 * @mixin EmployeeProfile
 */
class EmployeeProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'userId' => $this->user_id,
            'userName' => $this->whenLoaded('user', fn () => $this->user?->name),
            'userEmail' => $this->whenLoaded('user', fn () => $this->user?->email),
            'employeeNo' => $this->employee_no,
            'position' => $this->position,
            'department' => $this->department,
            'phone' => $this->phone,
            'gender' => $this->gender,
            'dateOfBirth' => $this->date_of_birth?->format('Y-m-d'),
            'hireDate' => $this->hire_date?->format('Y-m-d'),
            'address' => $this->address,
            'effectiveFrom' => $this->effective_from?->format('Y-m-d'),
            'effectiveTo' => $this->effective_to?->format('Y-m-d'),
            'isCurrent' => $this->is_current,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
