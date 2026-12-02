<?php

namespace Modules\Procurement\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Procurement\Database\Factories\SupplierEvaluationFactory;

/**
 * Supplier selection / price comparison header (form F-PM06-03-05).
 *
 * @property string $id
 * @property string $code
 * @property string $status
 */
#[Fillable([
    'code',
    'status',
    'subject',
    'evaluation_date',
    'note',
    'recommended_quotation_id',
    'awarded_total',
    'created_by',
    'updated_by',
])]
class SupplierEvaluation extends Model
{
    /** @use HasFactory<SupplierEvaluationFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_RETURNED = 'returned';

    /**
     * Driven entirely by the approval engine via
     * SyncSupplierEvaluationApprovalStatus — no manual status endpoint.
     *
     * @var array<int, string>
     */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_IN_REVIEW,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_RETURNED,
    ];

    protected static function newFactory(): SupplierEvaluationFactory
    {
        return SupplierEvaluationFactory::new();
    }

    protected function casts(): array
    {
        return [
            'evaluation_date' => 'date',
            'awarded_total' => 'decimal:2',
        ];
    }

    /**
     * @return HasMany<SupplierEvaluationQuotation, $this>
     */
    public function quotations(): HasMany
    {
        return $this->hasMany(SupplierEvaluationQuotation::class)->orderBy('position');
    }

    /**
     * @return HasMany<SupplierEvaluationLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SupplierEvaluationLine::class)->orderBy('position');
    }

    /**
     * @return HasMany<SupplierEvaluationPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(SupplierEvaluationPrice::class);
    }

    /**
     * @return BelongsTo<SupplierEvaluationQuotation, $this>
     */
    public function recommendedQuotation(): BelongsTo
    {
        return $this->belongsTo(SupplierEvaluationQuotation::class, 'recommended_quotation_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return Builder<static>
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        $like = '%'.$search.'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->where('code', 'like', $like)
                ->orWhere('subject', 'like', $like)
                ->orWhere('note', 'like', $like)
                ->orWhereHas('quotations', fn (Builder $quotations) => $quotations->where('supplier_name', 'like', $like));
        });
    }

    /**
     * Server-owned code: SE-HEC + zero-padded sequence.
     */
    public static function nextCode(): string
    {
        $prefix = 'SE-HEC';

        $last = static::withTrashed()
            ->where('code', 'like', $prefix.'%')
            ->orderByDesc('code')
            ->value('code');

        $sequence = $last !== null
            ? ((int) substr($last, strlen($prefix))) + 1
            : 1;

        return $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }
}
