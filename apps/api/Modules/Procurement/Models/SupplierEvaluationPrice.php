<?php

namespace Modules\Procurement\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Procurement\Database\Factories\SupplierEvaluationPriceFactory;

/**
 * The item × supplier cell. `unit_price` is the only number a user enters;
 * `line_total` is qty × unit_price, stamped by SupplierEvaluationService so
 * the block totals can never drift. `expression` is the sheet's wide cell,
 * typed by hand like the paper form — null means derive it at read time.
 * `is_winner` marks the chosen supplier for that item: at most one cell per
 * line, and the service derives the awarded amount from it.
 *
 * @property string $id
 * @property string $supplier_evaluation_quotation_id
 * @property string $supplier_evaluation_line_id
 * @property string|null $expression
 * @property bool $is_winner
 */
#[Fillable([
    'supplier_evaluation_id',
    'supplier_evaluation_quotation_id',
    'supplier_evaluation_line_id',
    'unit_price',
    'line_total',
    'expression',
    'is_winner',
])]
class SupplierEvaluationPrice extends Model
{
    /** @use HasFactory<SupplierEvaluationPriceFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    protected static function newFactory(): SupplierEvaluationPriceFactory
    {
        return SupplierEvaluationPriceFactory::new();
    }

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:4',
            'line_total' => 'decimal:2',
            'is_winner' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<SupplierEvaluationQuotation, $this>
     */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(SupplierEvaluationQuotation::class, 'supplier_evaluation_quotation_id');
    }

    /**
     * @return BelongsTo<SupplierEvaluationLine, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(SupplierEvaluationLine::class, 'supplier_evaluation_line_id');
    }
}
