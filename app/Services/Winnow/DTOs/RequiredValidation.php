<?php

namespace App\Services\Winnow\DTOs;

final readonly class RequiredValidation
{
    /**
     * @param  array<string, RoleConfig>  $roleConfigs
     * @param  list<string>  $blockedRoles
     */
    public function __construct(
        public int $thresholdScore,
        public array $roleConfigs,
        public ?RoleConfig $defaultConfig,
        public array $blockedRoles,
        public string $reviewTier,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $roleConfigs = [];
        foreach (($data['role_configs'] ?? []) as $role => $config) {
            if (is_array($config)) {
                $roleConfigs[(string) $role] = RoleConfig::fromArray($config);
            }
        }

        return new self(
            thresholdScore: (int) $data['threshold_score'],
            roleConfigs: $roleConfigs,
            defaultConfig: is_array($data['default_config'] ?? null)
                ? RoleConfig::fromArray($data['default_config'])
                : null,
            blockedRoles: array_values(array_map('strval', $data['blocked_roles'] ?? [])),
            reviewTier: (string) $data['review_tier'],
        );
    }
}
