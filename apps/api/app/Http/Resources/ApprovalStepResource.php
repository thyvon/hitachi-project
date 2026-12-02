<?php

namespace App\Http\Resources;

use App\Models\ApprovalStep;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ApprovalStep
 */
class ApprovalStepResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'position' => $this->position,
            'key' => $this->key,
            'label' => $this->label,
            'labelKh' => $this->label_kh,
            'actionMode' => $this->action_mode,
            'allowedActions' => $this->allowed_actions,
            'showOnPrint' => $this->show_on_print,
            'defaultAssigneeId' => $this->default_user_id,
        ];
    }
}
