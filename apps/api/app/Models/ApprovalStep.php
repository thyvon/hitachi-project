<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'approval_flow_id',
    'position',
    'key',
    'label',
    'label_kh',
    'action_mode',
    'allowed_actions',
    'show_on_print',
    'default_user_id',
    'created_by',
    'updated_by',
])]
class ApprovalStep extends Model
{
    use HasUlids, SoftDeletes;

    public const MODE_RECORD = 'record';

    public const MODE_DECIDE = 'decide';

    protected function casts(): array
    {
        return [
            'allowed_actions' => 'array',
            'show_on_print' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ApprovalFlow, $this>
     */
    public function flow(): BelongsTo
    {
        return $this->belongsTo(ApprovalFlow::class, 'approval_flow_id');
    }

    /**
     * Default responder pre-filled into the submit panel; the submitter may
     * override it. Authority is the assignment itself — no amount bands.
     *
     * @return BelongsTo<User, $this>
     */
    public function defaultUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_user_id');
    }

    public function isDecide(): bool
    {
        return $this->action_mode === self::MODE_DECIDE;
    }
}
