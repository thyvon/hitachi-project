<?php

namespace App\Http\Resources;

use App\Models\ApprovalFlow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ApprovalFlow
 */
class ApprovalFlowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'code' => $this->code,
            'name' => $this->name,
            'isActive' => $this->is_active,
            'setting' => new ApprovalSettingResource($this->whenLoaded('setting')),
            'steps' => ApprovalStepResource::collection($this->whenLoaded('steps')),
        ];
    }
}
