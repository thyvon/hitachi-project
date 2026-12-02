<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Selected approvers for a document, persisted by "Save" before the
 * approval request exists. Throwaway preparation data: hard-deleted on
 * submit (no soft deletes — the unique index must stay reusable).
 */
#[Fillable([
    'subject_type',
    'subject_id',
    'assignees',
    'created_by',
    'updated_by',
])]
class ApprovalDraft extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'assignees' => 'array',
        ];
    }
}
