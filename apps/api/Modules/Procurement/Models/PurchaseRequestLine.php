<?php

namespace Modules\Procurement\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Procurement\Database\Factories\PurchaseRequestLineFactory;

/**
 * One line on the HEC Purchase Requisition grid.
 *
 * @property string $id
 * @property string $purchase_request_id
 * @property string|null $uom
 */
#[Fillable([
    'purchase_request_id',
    'position',
    'code',
    'description',
    'uom',
    'currency',
    'qty',
    'price_unit',
    'amount',
])]
class PurchaseRequestLine extends Model
{
    /** @use HasFactory<PurchaseRequestLineFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    protected static function newFactory(): PurchaseRequestLineFactory
    {
        return PurchaseRequestLineFactory::new();
    }

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'price_unit' => 'decimal:2',
            'amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<PurchaseRequest, $this>
     */
    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }
}
