<?php

namespace App\Services\Winnow\DTOs;

final readonly class SpeciesStats
{
    public function __construct(
        public float $meanHeight,
        public float $stdHeight,
        public float $meanInclination,
        public float $stdInclination,
        public float $meanTrunkDiameter,
        public float $stdTrunkDiameter,
    ) {}

    /**
     * @return array{
     *     mean_height: float,
     *     std_height: float,
     *     mean_inclination: float,
     *     std_inclination: float,
     *     mean_trunk_diameter: float,
     *     std_trunk_diameter: float
     * }
     */
    public function toArray(): array
    {
        return [
            'mean_height' => $this->meanHeight,
            'std_height' => $this->stdHeight,
            'mean_inclination' => $this->meanInclination,
            'std_inclination' => $this->stdInclination,
            'mean_trunk_diameter' => $this->meanTrunkDiameter,
            'std_trunk_diameter' => $this->stdTrunkDiameter,
        ];
    }
}
