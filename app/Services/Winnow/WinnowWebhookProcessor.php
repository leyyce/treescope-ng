<?php

namespace App\Services\Winnow;

use App\Enums\ValidationStatus;
use App\Models\TreeMeasurement;
use App\Models\TrustLevel;
use App\Services\Winnow\DTOs\WebhookPayload;
use App\Services\Winnow\DTOs\WebhookProcessingResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WinnowWebhookProcessor
{
    /**
     * Event types indicating that an older submission was replaced by a newer submission.
     *
     * @var list<string>
     */
    private const SUPERSEDE_EVENT_TYPES = [
        'submission.superseded',
        'submission.reclassified',
    ];

    /**
     * Process an inbound Winnow StatusLedger webhook atomically within a single DB transaction.
     *
     * Enforces:
     * 1. Race-safe event_id deduplication via PostgreSQL INSERT ... ON CONFLICT DO NOTHING
     * 2. Atomic clamped trust_level update + trust_level_id tier sync (once per unique event_id)
     * 3. Supersede protection & occurred_at out-of-order protection on tree_measurements
     * 4. Graceful handling of hard-deleted local measurements or users (no 500 retry loops)
     */
    public function process(
        WebhookPayload $payload,
        ?string $deliveryId = null,
        ?string $eventHeader = null,
    ): WebhookProcessingResult {
        $logContext = [
            'event_id' => $payload->eventId,
            'event_type' => $payload->eventType,
            'delivery_id' => $deliveryId,
            'event_header' => $eventHeader,
            'submission_id' => $payload->submissionId,
            'measurement_id' => $payload->measurementId,
            'user_id' => $payload->userId,
            'new_status' => $payload->newStatus->value,
            'trust_delta' => $payload->trustDelta,
        ];

        return DB::transaction(function () use ($payload, $logContext): WebhookProcessingResult {
            // 1. Race-safe idempotency: insert event_id first using ON CONFLICT DO NOTHING
            //    (avoids aborting the PostgreSQL transaction on duplicate delivery).
            $inserted = DB::table('processed_winnow_events')->insertOrIgnore([
                'event_id' => $payload->eventId,
                'event_type' => $payload->eventType,
                'submission_id' => $payload->submissionId,
                'processed_at' => CarbonImmutable::now(),
            ]);

            if ($inserted === 0) {
                Log::info('Duplicate Winnow webhook event ignored.', $logContext);

                return WebhookProcessingResult::duplicate();
            }

            // 2. Atomic trust_delta application (clamped to [0, 100]) + display tier sync.
            //    Applied once per unique event_id regardless of measurement status ordering.
            [$userFound, $newTrustLevel] = $this->applyTrustDelta($payload, $logContext);

            // 3. Measurement status synchronization with supersede & out-of-order protection.
            [$measurementFound, $measurementUpdated, $statusSkipReason] = $this->syncMeasurementStatus(
                $payload,
                $logContext,
            );

            Log::info('Processed Winnow webhook event.', [
                ...$logContext,
                'user_found' => $userFound,
                'new_trust_level' => $newTrustLevel,
                'measurement_found' => $measurementFound,
                'measurement_updated' => $measurementUpdated,
                'status_skip_reason' => $statusSkipReason,
            ]);

            return new WebhookProcessingResult(
                duplicate: false,
                measurementFound: $measurementFound,
                measurementUpdated: $measurementUpdated,
                userFound: $userFound,
                newTrustLevel: $newTrustLevel,
                statusSkipReason: $statusSkipReason,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $logContext
     * @return array{0: bool, 1: int|null}
     */
    private function applyTrustDelta(WebhookPayload $payload, array $logContext): array
    {
        if ($payload->trustDelta === 0) {
            return [true, null];
        }

        $updatedRow = DB::selectOne(
            'UPDATE users
             SET trust_level = GREATEST(?, LEAST(?, trust_level + ?)),
                 updated_at = ?
             WHERE id = ?
             RETURNING trust_level',
            [
                TrustLevel::MIN_SCORE,
                TrustLevel::MAX_SCORE,
                $payload->trustDelta,
                CarbonImmutable::now(),
                $payload->userId,
            ],
        );

        if ($updatedRow === null) {
            Log::warning('Winnow webhook target user not found (possibly hard-deleted); skipping trust_delta.', $logContext);

            return [false, null];
        }

        $newTrustLevel = (int) $updatedRow->trust_level;
        $newTrustLevelId = TrustLevel::idForScore($newTrustLevel);

        if ($newTrustLevelId !== null) {
            DB::table('users')
                ->where('id', $payload->userId)
                ->where('trust_level_id', '!=', $newTrustLevelId)
                ->update(['trust_level_id' => $newTrustLevelId]);
        }

        return [true, $newTrustLevel];
    }

    /**
     * @param  array<string, mixed>  $logContext
     * @return array{0: bool, 1: bool, 2: string|null}
     */
    private function syncMeasurementStatus(WebhookPayload $payload, array $logContext): array
    {
        $measurement = TreeMeasurement::query()
            ->whereKey($payload->measurementId)
            ->lockForUpdate()
            ->first();

        if ($measurement === null) {
            Log::warning('Winnow webhook target measurement not found (possibly hard-deleted).', $logContext);

            return [false, false, 'measurement_not_found'];
        }

        // Supersede protection: never overwrite a newer active submission with a voided/superseded event
        // originating from an older replaced submission_id.
        if (
            $measurement->winnow_submission_id !== null
            && $measurement->winnow_submission_id !== $payload->submissionId
            && (
                in_array($payload->eventType, self::SUPERSEDE_EVENT_TYPES, true)
                || $payload->newStatus === ValidationStatus::Voided
            )
        ) {
            Log::info('Ignoring stale superseded/voided Winnow event for already-replaced submission.', [
                ...$logContext,
                'active_submission_id' => $measurement->winnow_submission_id,
            ]);

            return [true, false, 'stale_superseded_submission'];
        }

        // Out-of-order protection: apply status update only if winnow_status_updated_at is NULL
        // or occurred_at >= winnow_status_updated_at.
        $currentUpdatedAt = $measurement->winnow_status_updated_at !== null
            ? CarbonImmutable::instance($measurement->winnow_status_updated_at)
            : null;

        if ($currentUpdatedAt !== null && $payload->occurredAt->lt($currentUpdatedAt)) {
            Log::info('Ignoring out-of-order Winnow status update.', [
                ...$logContext,
                'current_status_updated_at' => $currentUpdatedAt->toIso8601String(),
                'incoming_occurred_at' => $payload->occurredAt->toIso8601String(),
            ]);

            return [true, false, 'out_of_order'];
        }

        $measurement->forceFill([
            'winnow_submission_id' => $payload->submissionId,
            'validation_status' => $payload->newStatus,
            'confidence_score' => $payload->confidenceScore,
            'winnow_status_updated_at' => $payload->occurredAt,
        ])->save();

        return [true, true, null];
    }
}
