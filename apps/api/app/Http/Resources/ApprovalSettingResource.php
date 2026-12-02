<?php

namespace App\Http\Resources;

use App\Models\ApprovalSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ApprovalSetting
 */
class ApprovalSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'subjectType' => $this->subject_type,
            'name' => $this->name,
            'isActive' => $this->is_active,
        ];
    }
}
