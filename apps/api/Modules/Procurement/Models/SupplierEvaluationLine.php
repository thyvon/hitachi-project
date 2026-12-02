<?php

namespace Modules\Procurement\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Procurement\Database\Factories\SupplierEvaluationLineFactory;

/**
 * One item row on the matrix — shared by every supplier block, which is why
 * the Remark column lives here and not on the quotation.
 *
 * @property string $id
 * @property string $supplier_evaluation_id
 */
#[Fillable([
    'supplier_evaluation_id',
    'position',
    'description',
    'qty',
    'remark',
])]
class SupplierEvaluationLine extends Model
{
    /** @use HasFactory<SupplierEvaluationLineFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    protected static function newFactory(): SupplierEvaluationLineFactory
    {
        return SupplierEvaluationLineFactory::new();
    }

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
        ];
    }

    /**
     * @return BelongsTo<SupplierEvaluation, $this>
     */
    public function supplierEvaluation(): BelongsTo
    {
        return $this->belongsTo(SupplierEvaluation::class);
    }

    /**
     * @return HasMany<SupplierEvaluationPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(SupplierEvaluationPrice::class);
    }
}
