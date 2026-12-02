<?php

namespace Modules\Procurement\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Procurement\Database\Factories\SupplierEvaluationQuotationFactory;

/**
 * One supplier column block on the comparison matrix: who quoted, their
 * payment terms, and the server-computed block total.
 *
 * @property string $id
 * @property string $supplier_evaluation_id
 */
#[Fillable([
    'supplier_evaluation_id',
    'supplier_name',
    'payment_terms',
    'total_amount',
    'position',
])]
class SupplierEvaluationQuotation extends Model
{
    /** @use HasFactory<SupplierEvaluationQuotationFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    protected static function newFactory(): SupplierEvaluationQuotationFactory
    {
        return SupplierEvaluationQuotationFactory::new();
    }

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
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
