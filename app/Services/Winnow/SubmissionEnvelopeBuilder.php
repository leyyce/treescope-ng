<?php

namespace App\Services\Winnow;

use App\Models\TreeMeasurement;
use App\Models\TreePhoto;
use App\Services\Winnow\DTOs\SubmissionEnvelope;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SubmissionEnvelopeBuilder
{
    public const ENTITY_TYPE = 'tree';

    public function __construct(
        private readonly WinnowRoleMapper $roleMapper,
        private readonly SpeciesStatsCalculator $speciesStatsCalculator,
    ) {}

    public function build(
        TreeMeasurement $measurement,
        ?string $submissionId = null,
        ?DateTimeInterface $submittedAt = null,
        ?string $projectSlug = null,
        ?string $clientVersion = null,
    ): SubmissionEnvelope {
        $measurement->loadMissing(['tree.treeSpecies', 'user.roles', 'treePhotos']);

        $tree = $measurement->tree;
        $user = $measurement->user;

        if ($tree === null) {
            throw new InvalidArgumentException('Cannot build Winnow submission envelope without an associated Tree.');
        }

        if ($user === null) {
            throw new InvalidArgumentException('Cannot build Winnow submission envelope without an associated User.');
        }

        $resolvedSubmissionId = $submissionId
            ?? $measurement->winnow_submission_id
            ?? (string) Str::uuid();

        $resolvedSubmittedAt = $submittedAt !== null
            ? CarbonImmutable::instance($submittedAt)
            : CarbonImmutable::now();

        $accountCreatedAt = $user->created_at !== null
            ? CarbonImmutable::instance($user->created_at)
            : $resolvedSubmittedAt;

        $accountUpdatedAt = $user->updated_at !== null
            ? CarbonImmutable::instance($user->updated_at)->toIso8601String()
            : null;

        $photos = $measurement->treePhotos
            ->filter(static fn (TreePhoto $photo): bool => trim((string) $photo->path) !== '')
            ->unique('path')
            ->values()
            ->map(static fn (TreePhoto $photo): array => [
                'path' => (string) $photo->path,
                'note' => $photo->note !== null ? (string) $photo->note : null,
            ])
            ->all();

        $speciesStats = $this->speciesStatsCalculator->calculate($measurement);

        $resolvedClientVersion = $clientVersion ?? config('winnow.client_version');

        return new SubmissionEnvelope(
            metadata: [
                'project_slug' => $projectSlug ?? (string) config('winnow.project_slug', 'tree-app'),
                'submission_id' => $resolvedSubmissionId,
                'entity_type' => self::ENTITY_TYPE,
                'entity_id' => (string) $measurement->tree_id,
                'measurement_id' => (string) $measurement->id,
                'submitted_at' => $resolvedSubmittedAt->toIso8601String(),
                'client_version' => $resolvedClientVersion !== null ? (string) $resolvedClientVersion : null,
            ],
            userContext: [
                'user_id' => (string) $user->id,
                'username' => (string) $user->username,
                'role' => $this->roleMapper->mapToString($user),
                'trust_level' => max(0, (int) $user->trust_level),
                'account_created_at' => $accountCreatedAt->toIso8601String(),
                'account_updated_at' => $accountUpdatedAt,
                'custom_data' => null,
            ],
            payload: [
                'species_id' => (string) $tree->tree_species_id,
                'measurement' => [
                    'height' => (float) $measurement->height,
                    'inclination' => (int) $measurement->inclination,
                    'trunk_diameter' => (int) $measurement->trunk_diameter,
                    'note' => $measurement->note !== null ? (string) $measurement->note : null,
                ],
                'photos' => $photos,
                'step_length_measured' => (bool) $measurement->step_length_measured,
                'species_stats' => $speciesStats->toArray(),
            ],
        );
    }
}
