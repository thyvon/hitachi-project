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
use Modules\Procurement\Database\Factories\PurchaseRequestFactory;

/**
 * Purchase request header (HEC Purchase Requisition Form).
 *
 * @property string $id
 * @property string $code
 * @property string $status
 */
#[Fillable([
    'code',
    'status',
    'pr_date',
    'vendor_type',
    'project_name',
    'delivery_date',
    'delivery_place',
    'department',
    'including_vat',
    'total_amount',
    'remark',
    'requested_by',
    'created_by',
    'updated_by',
])]
class PurchaseRequest extends Model
{
    /** @use HasFactory<PurchaseRequestFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    public const VENDOR_SUB_CON = 'sub_con';

    public const VENDOR_GENERAL = 'general';

    /**
     * @var array<int, string>
     */
    public const VENDOR_TYPES = [
        self::VENDOR_SUB_CON,
        self::VENDOR_GENERAL,
    ];

    public const DEPARTMENT_MANAGE = 'manage';

    public const DEPARTMENT_SERVICE = 'service';

    public const DEPARTMENT_INSTALL = 'install';

    public const DEPARTMENT_SALE = 'sale';

    /**
     * @var array<int, string>
     */
    public const DEPARTMENTS = [
        self::DEPARTMENT_MANAGE,
        self::DEPARTMENT_SERVICE,
        self::DEPARTMENT_INSTALL,
        self::DEPARTMENT_SALE,
    ];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * Full vocabulary reserved for the approval engine; only draft/cancelled
     * are reachable this phase.
     *
     * @var array<int, string>
     */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_IN_REVIEW,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_RETURNED,
        self::STATUS_CANCELLED,
    ];

    protected static function newFactory(): PurchaseRequestFactory
    {
        return PurchaseRequestFactory::new();
    }

    protected function casts(): array
    {
        return [
            'pr_date' => 'date',
            'delivery_date' => 'date',
            'including_vat' => 'boolean',
            'total_amount' => 'decimal:2',
        ];
    }

    /**
     * @return HasMany<PurchaseRequestLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseRequestLine::class)->orderBy('position');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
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
                ->orWhere('project_name', 'like', $like)
                ->orWhere('delivery_place', 'like', $like)
                ->orWhere('remark', 'like', $like);
        });
    }

    /**
     * Server-owned code: PR-HEC + zero-padded sequence (form shows PR-HEC044).
     */
    public static function nextCode(): string
    {
        $prefix = 'PR-HEC';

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
