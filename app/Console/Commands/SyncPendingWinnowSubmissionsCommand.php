<?php

namespace App\Console\Commands;

use App\Enums\ValidationStatus;
use App\Models\TreeMeasurement;
use App\Services\Winnow\Exceptions\WinnowException;
use App\Services\Winnow\MeasurementSubmissionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class SyncPendingWinnowSubmissionsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'winnow:sync-pending
        {--limit= : Maximum number of unsubmitted measurements to process}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Submit unsubmitted tree measurements to Winnow in deterministic chronological order';

    public function handle(MeasurementSubmissionService $submissionService): int
    {
        $limitOption = $this->option('limit');
        $limit = null;

        if ($limitOption !== null) {
            if (! is_numeric($limitOption) || (int) $limitOption < 1) {
                $this->error('The --limit option must be a positive integer.');

                return self::INVALID;
            }

            $limit = (int) $limitOption;
        }

        $query = TreeMeasurement::query()
            ->where('validation_status', ValidationStatus::Unsubmitted->value)
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc');

        if ($limit !== null) {
            $query->limit($limit);
        }

        $measurements = $query->get();

        if ($measurements->isEmpty()) {
            $this->info('No unsubmitted measurements found.');

            return self::SUCCESS;
        }

        $this->info("Syncing {$measurements->count()} unsubmitted measurement(s) to Winnow...");

        $submitted = 0;
        $failed = 0;
        $statusCounts = [
            ValidationStatus::Approved->value => 0,
            ValidationStatus::PendingReview->value => 0,
            ValidationStatus::Rejected->value => 0,
            ValidationStatus::Voided->value => 0,
        ];

        foreach ($measurements as $measurement) {
            try {
                // Reload relations freshly per item so species_stats reflects just-approved earlier items
                $result = $submissionService->submit($measurement);

                $submitted++;
                $statusKey = $result->status->value;
                if (array_key_exists($statusKey, $statusCounts)) {
                    $statusCounts[$statusKey]++;
                }

                $score = number_format($result->confidenceScore, 1);
                $this->line("  [OK] {$measurement->id} -> {$statusKey} (score: {$score}%, submission: {$result->submissionId})");
            } catch (WinnowException|InvalidArgumentException $exception) {
                $failed++;

                Log::warning('Failed to sync measurement to Winnow during winnow:sync-pending.', [
                    'measurement_id' => $measurement->id,
                    'submission_id' => $measurement->winnow_submission_id,
                    'error' => $exception->getMessage(),
                ]);

                $this->warn("  [FAILED] {$measurement->id}: {$exception->getMessage()}");
            }
        }

        $this->newLine();
        $this->info(sprintf(
            'Sync complete — submitted: %d | approved: %d | pending_review: %d | rejected: %d | failed: %d',
            $submitted,
            $statusCounts[ValidationStatus::Approved->value],
            $statusCounts[ValidationStatus::PendingReview->value],
            $statusCounts[ValidationStatus::Rejected->value],
            $failed,
        ));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
