<?php

namespace App\Models;

use Database\Factories\TrustLevelFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property string $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, User> $users
 * @property-read int|null $users_count
 *
 * @method static \Database\Factories\TrustLevelFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TrustLevel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TrustLevel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TrustLevel query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TrustLevel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TrustLevel whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TrustLevel whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TrustLevel whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TrustLevel whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
class TrustLevel extends Model
{
    /** @use HasFactory<TrustLevelFactory> */
    use HasFactory, HasUuids;

    public const NAME_UNTRUSTED = 'Untrusted';

    public const NAME_PARTIALLY_TRUSTED = 'Partially Trusted';

    public const NAME_TRUSTED = 'Trusted';

    public const MIN_SCORE = 0;

    public const MAX_SCORE = 100;

    public const PARTIALLY_TRUSTED_MIN_SCORE = 30;

    public const TRUSTED_MIN_SCORE = 75;

    protected $fillable = [
        'name',
        'description',
    ];

    /**
     * Resolve the display tier name for a numeric Winnow trust level (0-100 scale).
     *
     * Ranges:
     * - 0-29   => Untrusted
     * - 30-74  => Partially Trusted
     * - 75-100 => Trusted
     */
    public static function nameForScore(int $trustLevel): string
    {
        $clamped = max(self::MIN_SCORE, $trustLevel);

        if ($clamped >= self::TRUSTED_MIN_SCORE) {
            return self::NAME_TRUSTED;
        }

        if ($clamped >= self::PARTIALLY_TRUSTED_MIN_SCORE) {
            return self::NAME_PARTIALLY_TRUSTED;
        }

        return self::NAME_UNTRUSTED;
    }

    /**
     * Find the matching TrustLevel display record for a numeric trust level.
     */
    public static function forScore(int $trustLevel): ?self
    {
        return self::query()
            ->where('name', self::nameForScore($trustLevel))
            ->first();
    }

    /**
     * Find the matching TrustLevel UUID for a numeric trust level.
     */
    public static function idForScore(int $trustLevel): ?string
    {
        return self::query()
            ->where('name', self::nameForScore($trustLevel))
            ->value('id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
