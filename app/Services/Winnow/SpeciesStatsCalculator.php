<?php

namespace App\Services\Winnow;

use App\Enums\ValidationStatus;
use App\Models\TreeMeasurement;
use App\Models\TreeSpecies;
use App\Services\Winnow\DTOs\SpeciesStats;

class SpeciesStatsCalculator
{
    /**
     * Collective species names for which cross-species statistical pooling is meaningless.
     *
     * @var list<string>
     */
    public const COLLECTIVE_SPECIES_NAMES = [
        'Unbekannt',
        'Andere',
    ];

    public const MIN_APPROVED_SAMPLES = 2;

    /**
     * Calculate live μ / σ statistics for height, inclination, and trunk_diameter
     * from all approved TreeMeasurements belonging to the same tree species.
     *
     * Falls back to the current measurement's values with std = 0.0 when fewer than
     * 2 approved measurements exist or the species is a collective bucket (Unbekannt / Andere).
     */
    public function calculate(TreeMeasurement $measurement): SpeciesStats
    {
        $measurement->loadMissing('tree.treeSpecies');

        $species = $measurement->tree?->treeSpecies;

        if ($species === null || $this->isCollectiveSpecies($species)) {
            return $this->fallbackFor($measurement);
        }

        $stats = TreeMeasurement::query()
            ->join('trees', 'trees.id', '=', 'tree_measurements.tree_id')
            ->where('trees.tree_species_id', $species->id)
            ->where('tree_measurements.validation_status', ValidationStatus::Approved->value)
            ->selectRaw('COUNT(*) as sample_count')
            ->selectRaw('AVG(tree_measurements.height) as mean_height')
            ->selectRaw('STDDEV_SAMP(tree_measurements.height) as std_height')
            ->selectRaw('AVG(tree_measurements.inclination) as mean_inclination')
            ->selectRaw('STDDEV_SAMP(tree_measurements.inclination) as std_inclination')
            ->selectRaw('AVG(tree_measurements.trunk_diameter) as mean_trunk_diameter')
            ->selectRaw('STDDEV_SAMP(tree_measurements.trunk_diameter) as std_trunk_diameter')
            ->first();

        if ($stats === null || (int) $stats->sample_count < self::MIN_APPROVED_SAMPLES) {
            return $this->fallbackFor($measurement);
        }

        return new SpeciesStats(
            meanHeight: (float) $stats->mean_height,
            stdHeight: max(0.0, (float) ($stats->std_height ?? 0.0)),
            meanInclination: (float) $stats->mean_inclination,
            stdInclination: max(0.0, (float) ($stats->std_inclination ?? 0.0)),
            meanTrunkDiameter: (float) $stats->mean_trunk_diameter,
            stdTrunkDiameter: max(0.0, (float) ($stats->std_trunk_diameter ?? 0.0)),
        );
    }

    public function isCollectiveSpecies(TreeSpecies $species): bool
    {
        $normalized = mb_strtolower(trim($species->name));

        foreach (self::COLLECTIVE_SPECIES_NAMES as $collectiveName) {
            if ($normalized === mb_strtolower($collectiveName)) {
                return true;
            }
        }

        return false;
    }

    private function fallbackFor(TreeMeasurement $measurement): SpeciesStats
    {
        return new SpeciesStats(
            meanHeight: (float) $measurement->height,
            stdHeight: 0.0,
            meanInclination: (float) $measurement->inclination,
            stdInclination: 0.0,
            meanTrunkDiameter: (float) $measurement->trunk_diameter,
            stdTrunkDiameter: 0.0,
        );
    }
}
