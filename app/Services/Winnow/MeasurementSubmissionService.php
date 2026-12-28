<?php

namespace App\Services\Winnow;

use App\Models\TreeMeasurement;
use App\Services\Winnow\DTOs\ScoringResult;
use App\Services\Winnow\Exceptions\WinnowValidationException;
use Illuminate\Support\Str;

class MeasurementSubmissionService
{
    public function __construct(
        private readonly WinnowClient $client,
        private readonly SubmissionEnvelopeBuilder $envelopeBuilder,
    ) {}

    /**
     * Submit a persisted TreeMeasurement to Winnow and sync the synchronous scoring response.
     *
     * Intentionally leaves `winnow_status_updated_at` untouched (null) so that subsequent
     * asynchronous webhook events are not rejected due to clock drift.
     */
    public function submit(TreeMeasurement $measurement, ?string $submissionId = null): ScoringResult
    {
        $resolvedSubmissionId = $submissionId
            ?? $measurement->winnow_submission_id
            ?? (string) Str::uuid();

        if ($measurement->winnow_submission_id !== $resolvedSubmissionId) {
            $measurement->forceFill([
                'winnow_submission_id' => $resolvedSubmissionId,
            ])->save();
        }

        $envelope = $this->envelopeBuilder->build(
            measurement: $measurement,
            submissionId: $resolvedSubmissionId,
        );

        $result = $this->client->submitMeasurement($envelope);

        $measurement->forceFill([
            'winnow_submission_id' => $result->submissionId,
            'validation_status' => $result->status,
            'confidence_score' => $result->confidenceScore,
        ])->save();

        return $result;
    }

    /**
     * Map RFC 9457 field errors from a Winnow 422 validation failure to Laravel form field keys.
     *
     * @return array<string, list<string>>
     */
    public function mapValidationErrors(WinnowValidationException $exception): array
    {
        $mapped = [];

        foreach ($exception->fieldErrors() as $error) {
            $key = $this->normalizeFieldKey($error->field);
            $mapped[$key][] = $error->message;
        }

        if ($mapped === []) {
            $mapped['winnow'] = [$exception->getMessage()];
        }

        return $mapped;
    }

    /**
     * Build a concise, human-readable summary message from a Winnow 422 validation exception.
     */
    public function formatValidationSummary(WinnowValidationException $exception): string
    {
        $fieldErrors = $exception->fieldErrors();

        if ($fieldErrors === []) {
            return 'Measurement saved locally, but validation failed: '.$exception->getMessage();
        }

        $parts = array_map(
            fn ($error): string => $this->humanizeFieldName($error->field).': '.$error->message,
            $fieldErrors,
        );

        return 'Measurement saved locally, but validation failed: '.implode('; ', $parts);
    }

    private function normalizeFieldKey(string $field): string
    {
        $normalized = preg_replace('/^payload\./', '', $field) ?? $field;
        $normalized = preg_replace('/^measurement\./', '', $normalized) ?? $normalized;

        return $normalized !== '' ? $normalized : 'winnow';
    }

    private function humanizeFieldName(string $field): string
    {
        $key = $this->normalizeFieldKey($field);

        return match ($key) {
            'height' => 'Height',
            'inclination' => 'Inclination',
            'trunk_diameter' => 'Trunk diameter',
            'step_length_measured' => 'Step length measured',
            'photos' => 'Photos',
            'species_id' => 'Tree species',
            default => str_replace(['_', '.'], ' ', ucfirst($key)),
        };
    }
}
