<?php

namespace App\Models;

use App\Enums\ValidationStatus;
use Database\Factories\TreeMeasurementFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tree_id
 * @property string $user_id
 * @property float $height
 * @property int $inclination
 * @property int $trunk_diameter
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property bool $step_length_measured
 * @property string|null $winnow_submission_id
 * @property ValidationStatus $validation_status
 * @property float|null $confidence_score
 * @property Carbon|null $winnow_status_updated_at
 * @property-read Tree $tree
 * @property-read Collection<int, TreePhoto> $treePhotos
 * @property-read int|null $tree_photos_count
 * @property-read User $user
 *
 * @method static \Database\Factories\TreeMeasurementFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereConfidenceScore($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereHeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereInclination($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereNote($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereStepLengthMeasured($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereTreeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereTrunkDiameter($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereValidationStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereWinnowStatusUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TreeMeasurement whereWinnowSubmissionId($value)
 *
 * @mixin \Eloquent
 */
class TreeMeasurement extends Model
{
    /** @use HasFactory<TreeMeasurementFactory> */
    use HasFactory, HasUuids;

    protected $attributes = [
        'step_length_measured' => false,
        'validation_status' => ValidationStatus::Unsubmitted->value,
    ];

    protected $fillable = [
        'tree_id',
        'user_id',
        'height',
        'inclination',
        'trunk_diameter',
        'note',
        'step_length_measured',
        'winnow_submission_id',
        'validation_status',
        'confidence_score',
        'winnow_status_updated_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'height' => 'float',
            'inclination' => 'integer',
            'trunk_diameter' => 'integer',
            'step_length_measured' => 'boolean',
            'validation_status' => ValidationStatus::class,
            'confidence_score' => 'float',
            'winnow_status_updated_at' => 'datetime',
        ];
    }

    public function tree(): BelongsTo
    {
        return $this->belongsTo(Tree::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function treePhotos(): HasMany
    {
        return $this->hasMany(TreePhoto::class);
    }
}
