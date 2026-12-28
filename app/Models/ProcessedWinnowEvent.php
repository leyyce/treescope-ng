<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $event_id
 * @property string $event_type
 * @property string $submission_id
 * @property Carbon $processed_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProcessedWinnowEvent newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProcessedWinnowEvent newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProcessedWinnowEvent query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProcessedWinnowEvent whereEventId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProcessedWinnowEvent whereEventType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProcessedWinnowEvent whereProcessedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProcessedWinnowEvent whereSubmissionId($value)
 *
 * @mixin \Eloquent
 */
class ProcessedWinnowEvent extends Model
{
    protected $table = 'processed_winnow_events';

    protected $primaryKey = 'event_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'event_id',
        'event_type',
        'submission_id',
        'processed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'processed_at' => 'datetime',
        ];
    }
}
