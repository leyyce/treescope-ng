<?php

namespace App\Models;

use App\Notifications\QueuedPasswordReset;
use App\Notifications\QueuedVerifyEmail;
use App\Traits\HasRolesWithTimestampUpdate;
use Clickbar\Magellan\Data\Geometries\Point;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\DatabaseNotificationCollection;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $username
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string $trust_level_id
 * @property Point|null $home_location
 * @property int $step_length
 * @property int $xp
 * @property string|null $remember_token
 * @property string|null $last_activity
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int $trust_level
 * @property-read Collection<int, UserActivity> $activities
 * @property-read int|null $activities_count
 * @property-read DatabaseNotificationCollection<int, DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read Collection<int, Permission> $permissions
 * @property-read int|null $permissions_count
 * @property-read Collection<int, Role> $roles
 * @property-read int|null $roles_count
 * @property-read Collection<int, TreeMeasurement> $treeMeasurements
 * @property-read int|null $tree_measurements_count
 * @property-read Collection<int, TreePhoto> $treePhotos
 * @property-read int|null $tree_photos_count
 * @property-read Collection<int, Tree> $trees
 * @property-read int|null $trees_count
 * @property-read TrustLevel $trustLevel
 *
 * @method static \Database\Factories\UserFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User permission($permissions, $without = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User role($roles, $guard = null, $without = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereEmailVerifiedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereFirstName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereHomeLocation($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereLastActivity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereLastName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereStepLength($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereTrustLevel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereTrustLevelId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUsername($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereXp($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withoutPermission($permissions)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withoutRole($roles, $guard = null)
 *
 * @mixin \Eloquent
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRolesWithTimestampUpdate, HasUuids, Notifiable;

    protected $attributes = [
        'trust_level' => 0,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'first_name',
        'last_name',
        'email',
        'password',
        'home_location',
        'step_length',
        'last_activity',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'home_location' => Point::class,
            'trust_level' => 'integer',
        ];
    }

    public function trustLevel(): BelongsTo
    {
        return $this->belongsTo(TrustLevel::class);
    }

    /**
     * Resolve the TrustLevel display model matching the user's current numeric trust_level.
     */
    public function resolveTrustLevelForScore(): ?TrustLevel
    {
        return TrustLevel::forScore($this->trust_level);
    }

    /**
     * Synchronize trust_level_id with the display tier matching the current numeric trust_level.
     *
     * Returns true if a matching TrustLevel record was found and assigned.
     */
    public function syncTrustLevelFromScore(): bool
    {
        $trustLevelId = TrustLevel::idForScore($this->trust_level);

        if ($trustLevelId === null) {
            return false;
        }

        $this->trust_level_id = $trustLevelId;

        return true;
    }

    public function trees(): HasMany
    {
        return $this->hasMany(Tree::class);
    }

    public function treeMeasurements(): HasMany
    {
        return $this->hasMany(TreeMeasurement::class);
    }

    public function treePhotos(): HasMany
    {
        return $this->hasMany(TreePhoto::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(UserActivity::class);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new QueuedPasswordReset($token));
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }
}
