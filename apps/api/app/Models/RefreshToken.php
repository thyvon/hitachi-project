<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read Carbon $expires_at
 * @property-read Carbon|null $rotated_at
 * @property-read Carbon|null $revoked_at
 * @property-read string $rotated_to
 * @property-read User $user
 * @property-read string $family_id
 * @property-read string $token_hash
 */
class RefreshToken extends Model
{
    use HasUlids;

    protected $fillable = [
        'user_id',
        'token_hash',
        'family_id',
        'expires_at',
        'rotated_at',
        'rotated_to',
        'revoked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'rotated_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
