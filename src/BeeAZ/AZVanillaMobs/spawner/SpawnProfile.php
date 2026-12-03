<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\spawner;

/** Backwards-compatible, validated view of a world's spawn profile. */
final class SpawnProfile
{
    private const DEFAULTS = [
        'interval-seconds' => 5,
        'attempts-per-player' => 1,
        'max-attempts-per-cycle' => 40,
        'min-player-distance' => 24,
        'max-player-distance' => 48,
        'per-world-mob-cap' => null,
        'natural-hostile-despawn-distance' => 128,
        'categories' => ['hostile', 'passive', 'aquatic'],
        'disabled-mobs' => [],
        'mob-weights' => [
            'polar_bear' => 1.5,
            'armadillo' => 2.0,
            'rabbit' => 2.0,
            'mooshroom' => 0.5,
            'parrot' => 1.0,
            // These mobs need a structure, raid, or special vanilla trigger.
            'warden' => 0,
            'cavespider' => 0,
            'silverfish' => 0,
            'elderguardian' => 0,
            'guardian' => 0,
            'enderdragon' => 0,
            'evoker' => 0,
            'vindicator' => 0,
            'pillager' => 0,
            'ravager' => 0,
            'vex' => 0,
            'villager' => 0,
            'irongolem' => 0,
            'snowgolem' => 0,
            'wanderingtrader' => 0,
            'allay' => 0,
            'sniffer' => 0,
            'piglinbrute' => 0,
            'zoglin' => 0,
            'endermite' => 0,
            'shulker' => 0,
        ],
        'mob-limits' => [
            'cow' => 20,
            'pig' => 20,
            'sheep' => 24,
            'chicken' => 32,
            'horse' => 12,
            'donkey' => 10,
            'mule' => 10,
            'llama' => 12,
            'traderllama' => 8,
            'wolf' => 16,
            'cat' => 12,
            'ocelot' => 8,
            'panda' => 8,
            'fox' => 12,
            'goat' => 12,
            'camel' => 10,
            'sniffer' => 6,
            'bee' => 20,
            'turtle' => 12,
            'axolotl' => 12,
            'frog' => 12,
            'polar_bear' => 8,
            'armadillo' => 12,
            'rabbit' => 24,
            'mooshroom' => 8,
            'parrot' => 16,
        ],
        'group-sizes' => [
            'cow' => [2, 4],
            'pig' => [2, 4],
            'sheep' => [2, 4],
            'chicken' => [3, 5],
            'horse' => [2, 4],
            'donkey' => [2, 3],
            'llama' => [2, 4],
            'traderllama' => [1, 2],
            'wolf' => [2, 4],
            'cat' => [1, 2],
            'ocelot' => [1, 2],
            'panda' => [2, 3],
            'fox' => [2, 3],
            'goat' => [2, 3],
            'camel' => [2, 3],
            'sniffer' => [1, 2],
            'polar_bear' => [2, 3],
            'armadillo' => [2, 3],
            'rabbit' => [2, 4],
            'mooshroom' => [2, 3],
            'parrot' => [2, 3],
        ],
        'baby-chances' => [
            'cow' => 0.15,
            'pig' => 0.15,
            'sheep' => 0.15,
            'chicken' => 0.2,
            'horse' => 0.1,
            'donkey' => 0.1,
            'llama' => 0.1,
            'traderllama' => 0.1,
            'wolf' => 0.1,
            'cat' => 0.1,
            'ocelot' => 0.1,
            'panda' => 0.15,
            'fox' => 0.15,
            'goat' => 0.15,
            'camel' => 0.1,
            'sniffer' => 0.1,
            'polar_bear' => 0.15,
            'armadillo' => 0.15,
            'rabbit' => 0.2,
            'mooshroom' => 0.15,
            'parrot' => 0.15,
        ],
        'mob-biomes' => [
            'husk' => ['desert', 'badlands*'],
            'stray' => ['snowy_*', 'frozen_*', 'ice_spikes', 'grove', 'jagged_peaks'],
            'camel' => ['desert'],
            'horse' => ['plains', 'savanna*'],
            'donkey' => ['plains', 'savanna*'],
            'ocelot' => ['jungle', 'bamboo_jungle', 'sparse_jungle'],
            'panda' => ['jungle', 'bamboo_jungle'],
            'polar_bear' => ['snowy_*', 'frozen_ocean', 'deep_frozen_ocean'],
            'armadillo' => ['desert', 'savanna*', 'badlands*'],
            'rabbit' => ['plains', 'desert', 'snowy_*', 'taiga', '*taiga', 'grove'],
            'mooshroom' => ['mushroom_fields'],
            'parrot' => ['jungle', 'bamboo_jungle', 'sparse_jungle'],
            'fox' => ['taiga', '*taiga', 'grove', 'snowy_plains'],
            'goat' => ['stony_peaks', 'snowy_slopes', 'frozen_peaks', 'jagged_peaks'],
            'frog' => ['swamp', 'mangrove_swamp'],
            'slime' => ['swamp', 'mangrove_swamp'],
            'phantom' => ['*'],
        ],
        'mob-conditions' => [],
        'rare-encounters' => [
            'enabled' => false,
            'chance' => 0.01,
            'max-per-world' => 2,
            'health-multiplier' => 1.5,
            'damage-multiplier' => 1.15,
            'visible-name' => true,
            'bonus-drop' => [
                'item' => 'diamond',
                'amount' => 1,
                'chance' => 0.1,
            ],
        ],
    ];

    private function __construct(
        public readonly string $name,
        private readonly array $values
    ) {
    }

    /** @param string|array<string, mixed> $worldEntry */
    public static function resolve(array $config, string $worldName, string|array $worldEntry): self
    {
        $worldProfiles = $config['world-profiles'] ?? [];
        $profileNameValue = is_array($worldEntry)
            ? ($worldEntry['profile'] ?? $worldEntry['spawn-profile'] ?? (is_array($worldProfiles) ? ($worldProfiles[$worldName] ?? 'default') : 'default'))
            : (is_array($worldProfiles) ? ($worldProfiles[$worldName] ?? 'default') : 'default');
        $profileName = is_string($profileNameValue) && trim($profileNameValue) !== '' ? trim($profileNameValue) : 'default';

        $configuredProfiles = $config['spawn-profiles'] ?? [];
        $profileOverrides = is_array($configuredProfiles) && is_array($configuredProfiles[$profileName] ?? null)
            ? $configuredProfiles[$profileName]
            : [];
        if ($profileName !== 'default' && $profileOverrides === []) {
            $profileName = 'default';
        }

        $values = self::mergeValues(self::DEFAULTS, $profileOverrides);

        // Keep the old top-level cap effective for existing installations.
        if (!array_key_exists('per-world-mob-cap', $profileOverrides)) {
            $values['per-world-mob-cap'] = $config['per-world-mob-cap'] ?? 70;
        }

        $values['interval-seconds'] = self::boundedInt($values['interval-seconds'] ?? 5, 5, 1, 3600);
        $values['attempts-per-player'] = self::boundedInt($values['attempts-per-player'] ?? 1, 1, 1, 20);
        $values['max-attempts-per-cycle'] = self::boundedInt($values['max-attempts-per-cycle'] ?? 40, 40, 1, 1000);
        $values['min-player-distance'] = self::boundedInt($values['min-player-distance'] ?? 24, 24, 0, 256);
        $values['max-player-distance'] = self::boundedInt($values['max-player-distance'] ?? 48, 48, 1, 512);
        if ($values['max-player-distance'] < $values['min-player-distance']) {
            $values['max-player-distance'] = $values['min-player-distance'];
        }
        $values['natural-hostile-despawn-distance'] = self::boundedInt($values['natural-hostile-despawn-distance'] ?? 128, 128, 0, 512);
        $values['per-world-mob-cap'] = self::boundedInt($values['per-world-mob-cap'] ?? 70, 70, 1, 10000);
        $values['categories'] = is_array($values['categories'] ?? null) ? $values['categories'] : ['hostile', 'passive', 'aquatic'];
        $disabledMobs = is_array($values['disabled-mobs'] ?? null) ? $values['disabled-mobs'] : [];
        $values['disabled-mobs'] = array_values(array_map(
            'strtolower',
            array_filter($disabledMobs, static fn(mixed $mob): bool => is_string($mob))
        ));
        $values['mob-weights'] = is_array($values['mob-weights'] ?? null) ? $values['mob-weights'] : [];
        $values['mob-limits'] = is_array($values['mob-limits'] ?? null) ? $values['mob-limits'] : [];
        $values['group-sizes'] = is_array($values['group-sizes'] ?? null) ? $values['group-sizes'] : [];
        $values['baby-chances'] = is_array($values['baby-chances'] ?? null) ? $values['baby-chances'] : [];
        $values['mob-biomes'] = is_array($values['mob-biomes'] ?? null) ? $values['mob-biomes'] : [];
        $values['mob-conditions'] = is_array($values['mob-conditions'] ?? null) ? $values['mob-conditions'] : [];
        $values['rare-encounters'] = is_array($values['rare-encounters'] ?? null)
            ? self::mergeValues(self::DEFAULTS['rare-encounters'], $values['rare-encounters'])
            : self::DEFAULTS['rare-encounters'];

        return new self($profileName, $values);
    }

    public static function dimension(string|array $worldEntry): ?string
    {
        $dimension = is_array($worldEntry) ? ($worldEntry['dimension'] ?? null) : $worldEntry;
        if (!is_string($dimension)) {
            return null;
        }
        $dimension = strtolower($dimension);
        return in_array($dimension, ['overworld', 'nether', 'the_end'], true) ? $dimension : null;
    }

    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    public function categoryEnabled(string $category): bool
    {
        return in_array($category, $this->values['categories'], true);
    }

    public function weight(string $mobName): float
    {
        $key = strtolower($mobName);
        $normalizedKey = self::normalizeMobKey($key);
        foreach ($this->values['disabled-mobs'] as $disabled) {
            if (self::normalizeMobKey($disabled) === $normalizedKey) {
                return 0.0;
            }
        }
        $value = self::mobSetting($this->values['mob-weights'], $key) ?? 1;
        if (!is_numeric($value)) {
            return 0.0;
        }
        $weight = (float)$value;
        return is_finite($weight) ? max(0.0, min(1000.0, $weight)) : 0.0;
    }

    public function mobLimit(string $mobName): ?int
    {
        $value = self::mobSetting($this->values['mob-limits'], $mobName);
        if (!is_numeric($value) || !is_finite((float)$value)) {
            return null;
        }
        return max(0, min(10000, (int)$value));
    }

    public function groupSize(string $mobName): int
    {
        $value = self::mobSetting($this->values['group-sizes'], $mobName) ?? [1, 1];
        if (is_numeric($value)) {
            $minimum = $maximum = (int)$value;
        } elseif (is_array($value)) {
            if (array_is_list($value)) {
                $minimum = is_numeric($value[0] ?? null) ? (int)$value[0] : 1;
                $maximum = is_numeric($value[1] ?? null) ? (int)$value[1] : $minimum;
            } else {
                $minimum = is_numeric($value['min'] ?? null) ? (int)$value['min'] : 1;
                $maximum = is_numeric($value['max'] ?? null) ? (int)$value['max'] : $minimum;
            }
        } else {
            return 1;
        }
        $minimum = max(1, min(8, $minimum));
        $maximum = max($minimum, min(8, $maximum));
        return mt_rand($minimum, $maximum);
    }

    public function babyChance(string $mobName): float
    {
        $value = self::mobSetting($this->values['baby-chances'], $mobName) ?? 0.0;
        if (!is_numeric($value) || !is_finite((float)$value)) {
            return 0.0;
        }
        return max(0.0, min(1.0, (float)$value));
    }

    public function allowsBiome(string $mobName, string $biomeName): bool
    {
        $patterns = self::mobSetting($this->values['mob-biomes'], $mobName);
        if ($patterns === null) {
            return true;
        }
        if (!is_array($patterns) || $patterns === []) {
            return false;
        }
        $biome = self::normalizeBiome($biomeName);
        foreach ($patterns as $pattern) {
            if (is_string($pattern) && fnmatch(self::normalizeBiome($pattern), $biome)) {
                return true;
            }
        }
        return false;
    }

    /** @param array{time?:string,light?:int,y?:int,weather?:string,ground?:string} $context */
    public function allowsSpawnConditions(string $mobName, array $context): bool
    {
        $condition = self::mobSetting($this->values['mob-conditions'], $mobName);
        if ($condition === null) {
            return true;
        }
        if (!is_array($condition)) {
            return false;
        }

        if (isset($condition['time'])) {
            $allowedTimes = is_array($condition['time']) ? $condition['time'] : [$condition['time']];
            $currentTime = strtolower((string)($context['time'] ?? ''));
            $allowedTimes = array_map(static fn(mixed $value): string => is_string($value) ? strtolower(trim($value)) : '', $allowedTimes);
            if (!in_array($currentTime, $allowedTimes, true)) {
                return false;
            }
        }

        $light = $context['light'] ?? null;
        foreach (['min-light' => true, 'max-light' => false] as $setting => $isMinimum) {
            if (isset($condition[$setting])) {
                if (!is_numeric($condition[$setting]) || !is_numeric($light)) {
                    return false;
                }
                if ($isMinimum ? $light < (int)$condition[$setting] : $light > (int)$condition[$setting]) {
                    return false;
                }
            }
        }

        $y = $context['y'] ?? null;
        foreach (['min-y' => true, 'max-y' => false] as $setting => $isMinimum) {
            if (isset($condition[$setting])) {
                if (!is_numeric($condition[$setting]) || !is_numeric($y)) {
                    return false;
                }
                if ($isMinimum ? $y < (int)$condition[$setting] : $y > (int)$condition[$setting]) {
                    return false;
                }
            }
        }

        if (isset($condition['weather'])) {
            $allowedWeather = is_array($condition['weather']) ? $condition['weather'] : [$condition['weather']];
            $allowedWeather = array_map(static fn(mixed $value): string => is_string($value) ? strtolower(trim($value)) : '', $allowedWeather);
            $weather = strtolower((string)($context['weather'] ?? 'clear'));
            if (!in_array($weather, $allowedWeather, true) && !($weather === 'thunder' && in_array('rain', $allowedWeather, true))) {
                return false;
            }
        }

        if (isset($condition['ground-blocks'])) {
            $allowedGround = is_array($condition['ground-blocks']) ? $condition['ground-blocks'] : [$condition['ground-blocks']];
            $ground = self::normalizeBiome((string)($context['ground'] ?? ''));
            $matched = false;
            foreach ($allowedGround as $block) {
                if (is_string($block) && fnmatch(self::normalizeBiome($block), $ground)) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                return false;
            }
        }

        return true;
    }

    public static function normalizeBiome(string $name): string
    {
        $normalized = strtolower(trim($name));
        $normalized = preg_replace('/^minecraft[:_]/', '', $normalized) ?? $normalized;
        $normalized = preg_replace('/[^a-z0-9*?]+/', '_', $normalized) ?? '';
        return trim($normalized, '_');
    }

    /** Reads profile keys whether the mob name uses Bedrock underscores or a compact PHP class name. */
    public static function mobSetting(array $settings, string $mobName): mixed
    {
        $key = strtolower($mobName);
        if (array_key_exists($key, $settings)) {
            return $settings[$key];
        }
        $normalizedKey = self::normalizeMobKey($key);
        foreach ($settings as $candidate => $value) {
            if (is_string($candidate) && self::normalizeMobKey($candidate) === $normalizedKey) {
                return $value;
            }
        }
        return null;
    }

    private static function normalizeMobKey(string $mobName): string
    {
        return strtolower(str_replace(['_', '-'], '', $mobName));
    }

    private static function boundedInt(mixed $value, int $default, int $min, int $max): int
    {
        if (!is_numeric($value) || !is_finite((float)$value)) {
            return $default;
        }
        return max($min, min($max, (int)$value));
    }

    private static function mergeValues(array $base, array $overrides): array
    {
        if ($overrides === []) {
            return $base;
        }
        if (array_is_list($base) || array_is_list($overrides)) {
            return $overrides;
        }
        foreach ($overrides as $key => $value) {
            if (is_array($value) && is_array($base[$key] ?? null)) {
                $base[$key] = self::mergeValues($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }
        return $base;
    }
}
