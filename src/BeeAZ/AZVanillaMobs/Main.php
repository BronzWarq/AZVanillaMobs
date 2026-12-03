<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs;

use pocketmine\plugin\PluginBase;
use pocketmine\world\World;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\entity\EntityFactory;
use pocketmine\entity\EntityDataHelper;
use pocketmine\item\StringToItemParser;

class Main extends PluginBase {
    private ?\BeeAZ\AZVanillaMobs\utils\SleepTracker $sleepTracker = null;
    private ?\BeeAZ\AZVanillaMobs\spawner\SpawnerTask $spawnerTask = null;
    private ?\BeeAZ\AZVanillaMobs\utils\SurvivalDataStore $survivalDataStore = null;
    private int $configurationWarningCount = 0;

    protected function onEnable(): void {
        $this->saveDefaultConfig();
        $this->validateConfiguration();
        $this->sleepTracker = new \BeeAZ\AZVanillaMobs\utils\SleepTracker($this);
        $this->survivalDataStore = new \BeeAZ\AZVanillaMobs\utils\SurvivalDataStore($this);
        $this->getServer()->getPluginManager()->registerEvents($this->sleepTracker, $this);
        $this->getServer()->getPluginManager()->registerEvents(new \BeeAZ\AZVanillaMobs\loot\LootManager($this), $this);
        $this->getServer()->getPluginManager()->registerEvents(new \BeeAZ\AZVanillaMobs\listener\EventListener($this), $this);
        $this->getServer()->getPluginManager()->registerEvents(new \BeeAZ\AZVanillaMobs\listener\TradeListener($this), $this);
        $this->getServer()->getPluginManager()->registerEvents(new \BeeAZ\AZVanillaMobs\listener\LeashListener($this), $this);
        $this->getServer()->getPluginManager()->registerEvents(new \BeeAZ\AZVanillaMobs\listener\RidingListener($this), $this);

        $map = $this->getServer()->getCommandMap();
        $map->register("AZVanillaMobs", new \BeeAZ\AZVanillaMobs\command\SummonCommand($this));
        $map->register("AZVanillaMobs", new \BeeAZ\AZVanillaMobs\command\KillCommand($this));
        $map->register("AZVanillaMobs", new \BeeAZ\AZVanillaMobs\command\AZVanillaMobsCommand($this));
        $map->register("AZVanillaMobs", new \BeeAZ\AZVanillaMobs\command\BestiaryCommand($this));

        $this->registerEntities();
        $this->spawnerTask = new \BeeAZ\AZVanillaMobs\spawner\SpawnerTask($this);
        $this->getScheduler()->scheduleRepeatingTask($this->spawnerTask, 20);
    }

    protected function onDisable(): void {
        $this->spawnerTask?->flushMetrics();
        $this->survivalDataStore?->close();
    }

    public function getSleepTracker(): \BeeAZ\AZVanillaMobs\utils\SleepTracker {
        if ($this->sleepTracker === null) {
            throw new \LogicException('Sleep tracking is not initialized.');
        }
        return $this->sleepTracker;
    }

    /** @return array<string, mixed> */
    public function getSpawnerStatus(): array {
        return $this->spawnerTask?->getStatusSnapshot() ?? [];
    }

    /** Keeps offspring within the same profile and global species caps as natural spawns. */
    public function canBreedMobInWorld(World $world, string $mobId): bool {
        $mobId = strtolower(str_replace('minecraft:', '', $mobId));
        $config = $this->getConfig()->getAll();
        $worlds = is_array($config['worlds'] ?? null) ? $config['worlds'] : [];
        $worldEntry = $worlds[$world->getFolderName()] ?? 'overworld';
        if (!is_string($worldEntry) && !is_array($worldEntry)) {
            $worldEntry = 'overworld';
        }
        $profile = \BeeAZ\AZVanillaMobs\spawner\SpawnProfile::resolve($config, $world->getFolderName(), $worldEntry);
        $profileLimit = $profile->mobLimit($mobId);
        $typeLimits = $config['entity-type-limits'] ?? [];
        $globalLimit = is_array($typeLimits) ? \BeeAZ\AZVanillaMobs\spawner\SpawnProfile::mobSetting($typeLimits, $mobId) : null;
        if ($profileLimit === 0 || (is_numeric($globalLimit) && (int)$globalLimit <= 0)) {
            return false;
        }
        $needsGlobalCount = is_numeric($globalLimit);
        if ($profileLimit === null && !$needsGlobalCount) {
            return true;
        }

        $worldSpeciesCount = 0;
        $globalCount = 0;
        $worldsToScan = $needsGlobalCount ? $this->getServer()->getWorldManager()->getWorlds() : [$world];
        foreach ($worldsToScan as $loadedWorld) {
            $isCurrentWorld = $loadedWorld === $world;
            foreach ($loadedWorld->getEntities() as $entity) {
                if (!$entity instanceof \BeeAZ\AZVanillaMobs\entity\BaseMob || $entity->isFlaggedForDespawn()) {
                    continue;
                }
                $parts = explode('\\', $entity::class);
                if (strtolower((string)end($parts)) !== $mobId) {
                    continue;
                }
                if ($isCurrentWorld) {
                    ++$worldSpeciesCount;
                }
                if ($needsGlobalCount) {
                    ++$globalCount;
                }
            }
        }
        return ($profileLimit === null || $worldSpeciesCount < $profileLimit)
            && (!$needsGlobalCount || $globalCount < max(0, (int)$globalLimit));
    }

    public function getSurvivalDataStore(): ?\BeeAZ\AZVanillaMobs\utils\SurvivalDataStore {
        return $this->survivalDataStore;
    }

    /** @return array<string, mixed> */
    public function getDiagnosticsSnapshot(): array {
        $config = $this->getConfig()->getAll();
        $configuredWorlds = is_array($config['worlds'] ?? null) ? array_keys($config['worlds']) : [];
        $loadedWorlds = [];
        foreach ($this->getServer()->getWorldManager()->getWorlds() as $world) {
            $loadedWorlds[] = $world->getFolderName();
        }
        $missingWorlds = array_values(array_diff(array_map('strval', $configuredWorlds), $loadedWorlds));
        $profiles = is_array($config['spawn-profiles'] ?? null) ? $config['spawn-profiles'] : [];
        $enabledRareProfiles = 0;
        foreach ($profiles as $profile) {
            if (is_array($profile) && is_array($profile['rare-encounters'] ?? null) && ($profile['rare-encounters']['enabled'] ?? false) === true) {
                ++$enabledRareProfiles;
            }
        }
        $economy = $this->getServer()->getPluginManager()->getPlugin('EconomyAPI');
        $rpgMoney = $this->getServer()->getPluginManager()->getPlugin('RPGMoneyBedrock');
        $store = $this->survivalDataStore;
        $pendingRewards = $store?->getUnresolvedHuntRewards(100) ?? [];
        $configurationValid = $this->configurationWarningCount === 0
            && is_array($config['worlds'] ?? null)
            && is_array($config['spawn-profiles'] ?? [])
            && is_numeric($config['global-mob-cap'] ?? null) && (int)$config['global-mob-cap'] > 0
            && is_numeric($config['per-world-mob-cap'] ?? null) && (int)$config['per-world-mob-cap'] > 0;

        return [
            'configuration_valid' => $configurationValid,
            'configuration_warnings' => $this->configurationWarningCount,
            'configured_worlds' => count($configuredWorlds),
            'loaded_configured_worlds' => count($configuredWorlds) - count($missingWorlds),
            'missing_worlds' => $missingWorlds,
            'spawn_profiles' => count($profiles),
            'rare_profiles' => $enabledRareProfiles,
            'global_cap' => is_numeric($config['global-mob-cap'] ?? null) ? (int)$config['global-mob-cap'] : 0,
            'database_available' => $store?->isAvailable() ?? false,
            'economy_api' => is_object($economy) && method_exists($economy, 'isEnabled') && $economy->isEnabled(),
            'rpgmoney' => is_object($rpgMoney) && method_exists($rpgMoney, 'isEnabled') && $rpgMoney->isEnabled(),
            'pending_rewards' => $store?->countUnresolvedHuntRewards() ?? 0,
            'pending_reward_rows' => $pendingRewards,
            'spawner' => $this->getSpawnerStatus(),
        ];
    }

    public function validateConfiguration(): void {
        $this->configurationWarningCount = 0;
        $config = $this->getConfig()->getAll();
        $worlds = array_key_exists('worlds', $config) ? $config['worlds'] : [];
        $profiles = array_key_exists('spawn-profiles', $config) ? $config['spawn-profiles'] : [];
        if (array_key_exists('world-profiles', $config) && !is_array($config['world-profiles'])) {
            $this->warnConfiguration('Config setting "world-profiles" must be a mapping of world names to profile names.');
        } elseif (is_array($config['world-profiles'] ?? null)) {
            foreach ($config['world-profiles'] as $worldName => $profileName) {
                if (!is_string($profileName) || trim($profileName) === '') {
                    $this->warnConfiguration('World profile for "' . (string)$worldName . '" must be a non-empty profile name.');
                }
            }
        }
        if (!is_array($worlds)) {
            $this->warnConfiguration('Config setting "worlds" must be a mapping; natural spawning is disabled for all worlds.');
            return;
        }
        foreach ($worlds as $worldName => $entry) {
            if (!is_string($entry) && !is_array($entry)) {
                $this->warnConfiguration('Invalid world entry for "' . (string)$worldName . '"; expected a dimension or dimension/profile mapping.');
                continue;
            }
            if (\BeeAZ\AZVanillaMobs\spawner\SpawnProfile::dimension($entry) === null) {
                $this->warnConfiguration('Invalid dimension for world "' . (string)$worldName . '"; use overworld, nether, or the_end.');
            }
            $worldProfiles = $config['world-profiles'] ?? [];
            $profileReference = is_array($entry)
                ? ($entry['profile'] ?? $entry['spawn-profile'] ?? (is_array($worldProfiles) ? ($worldProfiles[$worldName] ?? 'default') : 'default'))
                : (is_array($worldProfiles) ? ($worldProfiles[$worldName] ?? 'default') : 'default');
            if (!is_string($profileReference)) {
                $this->warnConfiguration('World "' . (string)$worldName . '" has an invalid profile name; default settings will be used.');
                $profileName = 'default';
            } else {
                $profileName = trim($profileReference) !== '' ? trim($profileReference) : 'default';
            }
            if ($profileName !== 'default' && (!is_array($profiles) || !isset($profiles[$profileName]) || !is_array($profiles[$profileName]))) {
                $this->warnConfiguration('World "' . (string)$worldName . '" refers to missing spawn profile "' . $profileName . '"; default settings will be used.');
            }
        }
        foreach (['global-mob-cap', 'per-world-mob-cap'] as $setting) {
            $value = $config[$setting] ?? null;
            if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 1 || floor((float)$value) !== (float)$value) {
                $this->warnConfiguration('Config setting "' . $setting . '" must be a positive integer.');
            }
        }
        $typeLimits = $config['entity-type-limits'] ?? [];
        if (is_array($typeLimits)) {
            foreach ($typeLimits as $mob => $limit) {
                if (!is_numeric($limit) || !is_finite((float)$limit) || (int)$limit < 0) {
                    $this->warnConfiguration('Config setting "entity-type-limits.' . (string)$mob . '" must be a non-negative number.');
                }
            }
        } elseif (isset($config['entity-type-limits'])) {
            $this->warnConfiguration('Config setting "entity-type-limits" must be a mapping.');
        }
        if (!is_array($profiles)) {
            $this->warnConfiguration('Config setting "spawn-profiles" must be a mapping.');
        } else {
            foreach ($profiles as $name => $profile) {
                if (!is_array($profile)) {
                    $this->warnConfiguration('Spawn profile "' . (string)$name . '" must be a mapping.');
                    continue;
                }
                $ranges = [
                    'interval-seconds' => [1, 3600],
                    'attempts-per-player' => [1, 20],
                    'max-attempts-per-cycle' => [1, 1000],
                    'min-player-distance' => [0, 256],
                    'max-player-distance' => [1, 512],
                    'per-world-mob-cap' => [1, 10000],
                    'natural-hostile-despawn-distance' => [0, 512],
                ];
                foreach ($ranges as $setting => [$minimum, $maximum]) {
                    if (isset($profile[$setting]) && (!is_numeric($profile[$setting]) || !is_finite((float)$profile[$setting]) || (float)$profile[$setting] < $minimum || (float)$profile[$setting] > $maximum)) {
                        $this->warnConfiguration('Spawn profile "' . (string)$name . '" has an out-of-range "' . $setting . '" value; allowed range is ' . $minimum . '..' . $maximum . '.');
                    }
                }
                if (isset($profile['categories'])) {
                    $categories = $profile['categories'];
                    $hasInvalidCategory = !is_array($categories);
                    if (is_array($categories)) {
                        foreach ($categories as $category) {
                            if (!is_string($category) || !in_array($category, ['hostile', 'passive', 'aquatic'], true)) {
                                $hasInvalidCategory = true;
                                break;
                            }
                        }
                    }
                    if ($hasInvalidCategory) {
                        $this->warnConfiguration('Spawn profile "' . (string)$name . '" contains an unknown category. Allowed: hostile, passive, aquatic.');
                    }
                }
                if (is_array($profile['mob-weights'] ?? null)) {
                    foreach ($profile['mob-weights'] as $mob => $weight) {
                        if (!is_numeric($weight) || !is_finite((float)$weight) || (float)$weight < 0.0 || (float)$weight > 1000.0) {
                            $this->warnConfiguration('Spawn profile "' . (string)$name . '" has an invalid weight for "' . (string)$mob . '".');
                        }
                    }
                } elseif (array_key_exists('mob-weights', $profile)) {
                    $this->warnConfiguration('Spawn profile "' . (string)$name . '" setting "mob-weights" must be a mapping.');
                }
                if (array_key_exists('mob-limits', $profile)) {
                    if (!is_array($profile['mob-limits'])) {
                        $this->warnConfiguration('Spawn profile "' . (string)$name . '" setting "mob-limits" must be a mapping.');
                    } else {
                        foreach ($profile['mob-limits'] as $mob => $limit) {
                            if (!is_numeric($limit) || !is_finite((float)$limit) || (float)$limit < 0 || (float)$limit > 10000 || floor((float)$limit) !== (float)$limit) {
                                $this->warnConfiguration('Spawn profile "' . (string)$name . '" has an invalid mob-limits.' . (string)$mob . ' value; use an integer from 0 to 10000.');
                            }
                        }
                    }
                }
                if (array_key_exists('group-sizes', $profile)) {
                    if (!is_array($profile['group-sizes'])) {
                        $this->warnConfiguration('Spawn profile "' . (string)$name . '" setting "group-sizes" must be a mapping.');
                    } else {
                        foreach ($profile['group-sizes'] as $mob => $size) {
                            if (is_array($size)) {
                                $minimum = array_is_list($size) ? ($size[0] ?? null) : ($size['min'] ?? null);
                                $maximum = array_is_list($size) ? ($size[1] ?? $minimum) : ($size['max'] ?? $minimum);
                            } else {
                                $minimum = $maximum = $size;
                            }
                            if (!is_numeric($minimum) || !is_numeric($maximum) || !is_finite((float)$minimum) || !is_finite((float)$maximum)
                                || (float)$minimum < 1 || (float)$maximum > 8 || floor((float)$minimum) !== (float)$minimum
                                || floor((float)$maximum) !== (float)$maximum || (int)$maximum < (int)$minimum) {
                                $this->warnConfiguration('Spawn profile "' . (string)$name . '" has an invalid group-sizes.' . (string)$mob . ' value; use a size or min/max range from 1 to 8.');
                            }
                        }
                    }
                }
                if (array_key_exists('baby-chances', $profile)) {
                    if (!is_array($profile['baby-chances'])) {
                        $this->warnConfiguration('Spawn profile "' . (string)$name . '" setting "baby-chances" must be a mapping.');
                    } else {
                        foreach ($profile['baby-chances'] as $mob => $chance) {
                            if (!is_numeric($chance) || !is_finite((float)$chance) || (float)$chance < 0 || (float)$chance > 1) {
                                $this->warnConfiguration('Spawn profile "' . (string)$name . '" has an invalid baby-chances.' . (string)$mob . ' value; use a number from 0 to 1.');
                            }
                        }
                    }
                }
                if (array_key_exists('mob-biomes', $profile)) {
                    if (!is_array($profile['mob-biomes'])) {
                        $this->warnConfiguration('Spawn profile "' . (string)$name . '" setting "mob-biomes" must be a mapping.');
                    } else {
                        foreach ($profile['mob-biomes'] as $mob => $biomes) {
                            if (!is_array($biomes) || $biomes === []) {
                                $this->warnConfiguration('Spawn profile "' . (string)$name . '" has invalid biome rules for mob "' . (string)$mob . '".');
                                continue;
                            }
                            foreach ($biomes as $biome) {
                                if (!is_string($biome) || trim($biome) === '') {
                                    $this->warnConfiguration('Spawn profile "' . (string)$name . '" has an invalid biome pattern for mob "' . (string)$mob . '".');
                                    break;
                                }
                            }
                        }
                    }
                }
                if (array_key_exists('disabled-mobs', $profile)) {
                    if (!is_array($profile['disabled-mobs'])) {
                        $this->warnConfiguration('Spawn profile "' . (string)$name . '" setting "disabled-mobs" must be a list.');
                    } else {
                        foreach ($profile['disabled-mobs'] as $mob) {
                            if (!is_string($mob) || trim($mob) === '') {
                                $this->warnConfiguration('Spawn profile "' . (string)$name . '" has an invalid disabled-mobs entry.');
                                break;
                            }
                        }
                    }
                }
                if (is_array($profile['mob-conditions'] ?? null)) {
                    foreach ($profile['mob-conditions'] as $mob => $condition) {
                        if (!is_array($condition)) {
                            $this->warnConfiguration('Spawn profile "' . (string)$name . '" has invalid mob-conditions.' . (string)$mob . '; expected a mapping.');
                            continue;
                        }
                        foreach (['min-light' => [0, 15], 'max-light' => [0, 15], 'min-y' => [-64, 320], 'max-y' => [-64, 320]] as $setting => [$minimum, $maximum]) {
                            if (isset($condition[$setting]) && (!is_numeric($condition[$setting]) || !is_finite((float)$condition[$setting]) || (float)$condition[$setting] < $minimum || (float)$condition[$setting] > $maximum)) {
                                $this->warnConfiguration('Spawn profile "' . (string)$name . '" has an invalid mob-conditions.' . (string)$mob . '.' . $setting . ' value; allowed range is ' . $minimum . '..' . $maximum . '.');
                            }
                        }
                        if (isset($condition['min-light'], $condition['max-light']) && is_numeric($condition['min-light']) && is_numeric($condition['max-light']) && (int)$condition['min-light'] > (int)$condition['max-light']) {
                            $this->warnConfiguration('Spawn profile "' . (string)$name . '" has min-light greater than max-light for mob "' . (string)$mob . '".');
                        }
                        if (isset($condition['min-y'], $condition['max-y']) && is_numeric($condition['min-y']) && is_numeric($condition['max-y']) && (int)$condition['min-y'] > (int)$condition['max-y']) {
                            $this->warnConfiguration('Spawn profile "' . (string)$name . '" has min-y greater than max-y for mob "' . (string)$mob . '".');
                        }
                        $times = $condition['time'] ?? [];
                        foreach (is_array($times) ? $times : [$times] as $time) {
                            if (!is_string($time) || !in_array(strtolower($time), ['day', 'dawn', 'dusk', 'night'], true)) {
                                $this->warnConfiguration('Spawn profile "' . (string)$name . '" has an unknown time condition for mob "' . (string)$mob . '".');
                                break;
                            }
                        }
                        $weatherValues = $condition['weather'] ?? [];
                        foreach (is_array($weatherValues) ? $weatherValues : [$weatherValues] as $weather) {
                            if (!is_string($weather) || !in_array(strtolower($weather), ['clear', 'rain', 'thunder'], true)) {
                                $this->warnConfiguration('Spawn profile "' . (string)$name . '" has an unknown weather condition for mob "' . (string)$mob . '".');
                                break;
                            }
                        }
                        $groundBlocks = $condition['ground-blocks'] ?? [];
                        foreach (is_array($groundBlocks) ? $groundBlocks : [$groundBlocks] as $block) {
                            if (!is_string($block) || trim($block) === '') {
                                $this->warnConfiguration('Spawn profile "' . (string)$name . '" has an invalid ground-blocks entry for mob "' . (string)$mob . '".');
                                break;
                            }
                        }
                    }
                } elseif (isset($profile['mob-conditions'])) {
                    $this->warnConfiguration('Spawn profile "' . (string)$name . '" setting "mob-conditions" must be a mapping.');
                }
                $rare = array_key_exists('rare-encounters', $profile) ? $profile['rare-encounters'] : null;
                if (array_key_exists('rare-encounters', $profile) && !is_array($rare)) {
                    $this->warnConfiguration('Spawn profile "' . (string)$name . '" setting "rare-encounters" must be a mapping.');
                }
                if (is_array($rare)) {
                    if (isset($rare['enabled']) && !is_bool($rare['enabled'])) {
                        $this->warnConfiguration('Spawn profile "' . (string)$name . '" setting "rare-encounters.enabled" must be true or false.');
                    }
                    $rareRanges = ['chance' => [0.0, 1.0], 'max-per-world' => [0, 100], 'health-multiplier' => [1.0, 5.0], 'damage-multiplier' => [1.0, 3.0]];
                    foreach ($rareRanges as $setting => [$minimum, $maximum]) {
                        if (isset($rare[$setting]) && (!is_numeric($rare[$setting]) || !is_finite((float)$rare[$setting]) || (float)$rare[$setting] < $minimum || (float)$rare[$setting] > $maximum)) {
                            $this->warnConfiguration('Spawn profile "' . (string)$name . '" has an out-of-range rare-encounters.' . $setting . ' value; allowed range is ' . $minimum . '..' . $maximum . '.');
                        }
                    }
                    if (isset($rare['archetypes']) && !is_array($rare['archetypes'])) {
                        $this->warnConfiguration('Spawn profile "' . (string)$name . '" setting "rare-encounters.archetypes" must be a mapping.');
                    } elseif (is_array($rare['archetypes'] ?? null)) {
                        foreach ($rare['archetypes'] as $archetype => $definition) {
                            if (!is_array($definition)) {
                                $this->warnConfiguration('Rare archetype "' . (string)$archetype . '" in profile "' . (string)$name . '" must be a mapping.');
                                continue;
                            }
                            if (preg_match('/^[a-z0-9_-]{1,32}$/i', (string)$archetype) !== 1) {
                                $this->warnConfiguration('Rare archetype IDs must contain 1–32 letters, digits, underscores, or hyphens.');
                            }
                            if (isset($definition['weight']) && (!is_numeric($definition['weight']) || !is_finite((float)$definition['weight']) || (float)$definition['weight'] < 0.0 || (float)$definition['weight'] > 1000.0)) {
                                $this->warnConfiguration('Rare archetype "' . (string)$archetype . '" in profile "' . (string)$name . '" has an invalid weight.');
                            }
                            foreach (['health-multiplier' => [1.0, 5.0], 'damage-multiplier' => [1.0, 3.0]] as $setting => [$minimum, $maximum]) {
                                if (isset($definition[$setting]) && (!is_numeric($definition[$setting]) || !is_finite((float)$definition[$setting]) || (float)$definition[$setting] < $minimum || (float)$definition[$setting] > $maximum)) {
                                    $this->warnConfiguration('Rare archetype "' . (string)$archetype . '" in profile "' . (string)$name . '" has an out-of-range "' . $setting . '" value.');
                                }
                            }
                            $abilities = $definition['abilities'] ?? [];
                            if (!is_array($abilities) || !array_is_list($abilities)) {
                                $this->warnConfiguration('Rare archetype "' . (string)$archetype . '" in profile "' . (string)$name . '" must define abilities as a list.');
                            } else {
                                foreach ($abilities as $ability) {
                                    if (!is_string($ability) || !in_array($ability, ['poison', 'wither', 'heavy_strike', 'life_drain'], true)) {
                                        $this->warnConfiguration('Rare archetype "' . (string)$archetype . '" in profile "' . (string)$name . '" has an unknown ability.');
                                        break;
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
        $bestiary = array_key_exists('bestiary', $config) ? $config['bestiary'] : [];
        if (!is_array($bestiary)) {
            $this->warnConfiguration('Config setting "bestiary" must be a mapping.');
        } else {
            foreach (['enabled', 'only-natural-kills'] as $setting) {
                if (array_key_exists($setting, $bestiary) && !is_bool($bestiary[$setting])) {
                    $this->warnConfiguration('Config setting "bestiary.' . $setting . '" must be true or false.');
                }
            }
            if (array_key_exists('goals', $bestiary) && !is_array($bestiary['goals'])) {
                $this->warnConfiguration('Config setting "bestiary.goals" must be a mapping.');
            } elseif (is_array($bestiary['goals'] ?? null)) {
                foreach ($bestiary['goals'] as $goal => $definition) {
                    if (!is_string($goal) || preg_match('/^[a-z0-9_-]{1,48}$/i', $goal) !== 1) {
                        $this->warnConfiguration('Bestiary goal IDs must contain 1–48 letters, digits, underscores, or hyphens.');
                    }
                    if (!is_array($definition)) {
                        $this->warnConfiguration('Bestiary goal "' . (string)$goal . '" must be a mapping.');
                        continue;
                    }
                    $target = $definition['target'] ?? null;
                    if (!is_numeric($target) || !is_finite((float)$target) || (float)$target < 1 || (float)$target > 1000000000 || floor((float)$target) !== (float)$target) {
                        $this->warnConfiguration('Bestiary goal "' . (string)$goal . '" target must be an integer from 1 to 1000000000.');
                    }
                    if (!in_array(strtolower((string)($definition['period'] ?? 'lifetime')), ['lifetime', 'daily', 'weekly'], true)) {
                        $this->warnConfiguration('Bestiary goal "' . (string)$goal . '" has an unknown period; use lifetime, daily, or weekly.');
                    }
                    if (array_key_exists('mob', $definition) && (!is_string($definition['mob']) || trim($definition['mob']) === '')) {
                        $this->warnConfiguration('Bestiary goal "' . (string)$goal . '" mob must be a non-empty entity ID or "*".');
                    }
                    if (array_key_exists('biome', $definition) && (!is_string($definition['biome']) || trim($definition['biome']) === '')) {
                        $this->warnConfiguration('Bestiary goal "' . (string)$goal . '" biome must be a non-empty biome ID.');
                    }
                    if (array_key_exists('rare', $definition) && !is_bool($definition['rare'])) {
                        $this->warnConfiguration('Bestiary goal "' . (string)$goal . '" rare must be true or false.');
                    }
                    $reward = array_key_exists('reward', $definition) ? $definition['reward'] : [];
                    if ($reward !== [] && !is_array($reward)) {
                        $this->warnConfiguration('Bestiary goal "' . (string)$goal . '" reward must be a mapping.');
                    } elseif (is_array($reward)) {
                        if (array_key_exists('money', $reward)) {
                            $money = $reward['money'];
                            if (!is_numeric($money) || !is_finite((float)$money) || (float)$money < 0.0 || (float)$money > 1000000000.0 || ((float)$money > 0.0 && round((float)$money, 2) <= 0.0)) {
                                $this->warnConfiguration('Bestiary goal "' . (string)$goal . '" has an invalid reward.money value.');
                            }
                        }
                        if (array_key_exists('items', $reward)) {
                            $items = $reward['items'];
                            if (!is_array($items) || !array_is_list($items)) {
                                $this->warnConfiguration('Bestiary goal "' . (string)$goal . '" reward.items must be a list.');
                            } else {
                                foreach ($items as $itemReward) {
                                    if (!is_array($itemReward) || !is_string($itemReward['item'] ?? null) || trim($itemReward['item']) === '' || !is_numeric($itemReward['amount'] ?? null)) {
                                        $this->warnConfiguration('Bestiary goal "' . (string)$goal . '" contains an invalid item reward entry.');
                                        break;
                                    }
                                    $amount = (float)$itemReward['amount'];
                                    if (!is_finite($amount) || $amount < 1 || $amount > 2304 || floor($amount) !== $amount || StringToItemParser::getInstance()->parse($itemReward['item']) === null) {
                                        $this->warnConfiguration('Bestiary goal "' . (string)$goal . '" contains an unknown item or invalid item amount.');
                                        break;
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
        $phantomSleep = $config['phantom-sleep'] ?? [];
        if (is_array($phantomSleep) && isset($phantomSleep['nights-without-sleep']) && (!is_numeric($phantomSleep['nights-without-sleep']) || (int)$phantomSleep['nights-without-sleep'] < 1 || (int)$phantomSleep['nights-without-sleep'] > 14)) {
            $this->warnConfiguration('Config setting "phantom-sleep.nights-without-sleep" must be an integer from 1 to 14.');
        }
    }

    private function warnConfiguration(string $message): void {
        ++$this->configurationWarningCount;
        $this->getLogger()->warning($message);
    }

    public array $spawnerLists = [
        'nether' => [],
        'the_end' => [],
        'overworld_hostile' => [],
        'overworld_passive' => []
    ];

    private function registerEntities(): void {
        $creativeInventory = \pocketmine\inventory\CreativeInventory::getInstance();

        EntityFactory::getInstance()->register(\BeeAZ\AZVanillaMobs\entity\projectile\GhastFireball::class, function(World $world, CompoundTag $nbt) : \pocketmine\entity\Entity {
            return new \BeeAZ\AZVanillaMobs\entity\projectile\GhastFireball(EntityDataHelper::parseLocation($nbt, $world), null, $nbt);
        }, ['GhastFireball', 'minecraft:fireball']);

        EntityFactory::getInstance()->register(\BeeAZ\AZVanillaMobs\entity\projectile\BlazeFireball::class, function(World $world, CompoundTag $nbt) : \pocketmine\entity\Entity {
            return new \BeeAZ\AZVanillaMobs\entity\projectile\BlazeFireball(EntityDataHelper::parseLocation($nbt, $world), null, $nbt);
        }, ['BlazeFireball', 'minecraft:small_fireball']);

        EntityFactory::getInstance()->register(\BeeAZ\AZVanillaMobs\entity\projectile\WitchPotion::class, function(World $world, CompoundTag $nbt) : \pocketmine\entity\Entity {
            return new \BeeAZ\AZVanillaMobs\entity\projectile\WitchPotion(EntityDataHelper::parseLocation($nbt, $world), null, $nbt);
        }, ['WitchPotion', 'minecraft:splash_potion']);

        $register = function(string $class, string $name, string $id, string $category) use ($creativeInventory) {
            EntityFactory::getInstance()->register($class, function(World $world, CompoundTag $nbt) use ($class) : \pocketmine\entity\Entity {
                return new $class(EntityDataHelper::parseLocation($nbt, $world), $nbt);
            }, [$name, $id]);
            $this->spawnerLists[$category][] = $class;

            $eggMapping = [
                'minecraft:skeleton' => 'skeleton_spawn_egg',
                'minecraft:zombie' => 'zombie_spawn_egg',
                'minecraft:creeper' => 'creeper_spawn_egg',
                'minecraft:spider' => 'spider_spawn_egg',
                'minecraft:cave_spider' => 'cave_spider_spawn_egg',
                'minecraft:slime' => 'slime_spawn_egg',
                'minecraft:silverfish' => 'silverfish_spawn_egg',
                'minecraft:witch' => 'witch_spawn_egg',
                'minecraft:zombie_villager' => 'zombie_villager_spawn_egg',
                'minecraft:drowned' => 'drowned_spawn_egg',
                'minecraft:husk' => 'husk_spawn_egg',
                'minecraft:stray' => 'stray_spawn_egg',
                'minecraft:phantom' => 'phantom_spawn_egg',
                'minecraft:vindicator' => 'vindicator_spawn_egg',
                'minecraft:evoker' => 'evoker_spawn_egg',
                'minecraft:pillager' => 'pillager_spawn_egg',
                'minecraft:ravager' => 'ravager_spawn_egg',
                'minecraft:vex' => 'vex_spawn_egg',
                'minecraft:guardian' => 'guardian_spawn_egg',
                'minecraft:elder_guardian' => 'elder_guardian_spawn_egg',
                'minecraft:cow' => 'cow_spawn_egg',
                'minecraft:pig' => 'pig_spawn_egg',
                'minecraft:sheep' => 'sheep_spawn_egg',
                'minecraft:chicken' => 'chicken_spawn_egg',
                'minecraft:wolf' => 'wolf_spawn_egg',
                'minecraft:ocelot' => 'ocelot_spawn_egg',
                'minecraft:cat' => 'cat_spawn_egg',
                'minecraft:horse' => 'horse_spawn_egg',
                'minecraft:donkey' => 'donkey_spawn_egg',
                'minecraft:mule' => 'mule_spawn_egg',
                'minecraft:llama' => 'llama_spawn_egg',
                'minecraft:trader_llama' => 'trader_llama_spawn_egg',
                'minecraft:polar_bear' => 'polar_bear_spawn_egg',
                'minecraft:armadillo' => 'armadillo_spawn_egg',
                'minecraft:rabbit' => 'rabbit_spawn_egg',
                'minecraft:mooshroom' => 'mooshroom_spawn_egg',
                'minecraft:parrot' => 'parrot_spawn_egg',
                'minecraft:fox' => 'fox_spawn_egg',
                'minecraft:panda' => 'panda_spawn_egg',
                'minecraft:turtle' => 'turtle_spawn_egg',
                'minecraft:dolphin' => 'dolphin_spawn_egg',
                'minecraft:squid' => 'squid_spawn_egg',
                'minecraft:glow_squid' => 'glow_squid_spawn_egg',
                'minecraft:bat' => 'bat_spawn_egg',
                'minecraft:villager_v2' => 'villager_spawn_egg',
                'minecraft:wandering_trader' => 'wandering_trader_spawn_egg',
                'minecraft:axolotl' => 'axolotl_spawn_egg',
                'minecraft:goat' => 'goat_spawn_egg',
                'minecraft:frog' => 'frog_spawn_egg',
                'minecraft:tadpole' => 'tadpole_spawn_egg',
                'minecraft:cod' => 'cod_spawn_egg',
                'minecraft:salmon' => 'salmon_spawn_egg',
                'minecraft:pufferfish' => 'pufferfish_spawn_egg',
                'minecraft:tropicalfish' => 'tropical_fish_spawn_egg',
                'minecraft:camel' => 'camel_spawn_egg',
                'minecraft:sniffer' => 'sniffer_spawn_egg',
                'minecraft:allay' => 'allay_spawn_egg',
                'minecraft:bee' => 'bee_spawn_egg',
                'minecraft:zombie_pigman' => 'zombie_pigman_spawn_egg',
                'minecraft:piglin' => 'piglin_spawn_egg',
                'minecraft:piglin_brute' => 'piglin_brute_spawn_egg',
                'minecraft:hoglin' => 'hoglin_spawn_egg',
                'minecraft:zoglin' => 'zoglin_spawn_egg',
                'minecraft:ghast' => 'ghast_spawn_egg',
                'minecraft:blaze' => 'blaze_spawn_egg',
                'minecraft:magma_cube' => 'magma_cube_spawn_egg',
                'minecraft:wither_skeleton' => 'wither_skeleton_spawn_egg',
                'minecraft:strider' => 'strider_spawn_egg',
                'minecraft:enderman' => 'enderman_spawn_egg',
                'minecraft:endermite' => 'endermite_spawn_egg',
                'minecraft:shulker' => 'shulker_spawn_egg',
                'minecraft:warden' => 'warden_spawn_egg',
            ];

            if (!isset($eggMapping[$id])) {
                return;
            }

            $parseId = $eggMapping[$id];

            try {
                $oldEgg = \pocketmine\item\StringToItemParser::getInstance()->parse($parseId);
                if ($oldEgg !== null) {
                    \pocketmine\inventory\CreativeInventory::getInstance()->remove($oldEgg);
                }
            } catch (\Exception $e) {}

            $typeId = \pocketmine\item\ItemTypeIds::newId();
            $identifier = new \pocketmine\item\ItemIdentifier($typeId);

            $eggItem = new class($identifier, "§r§e" . $name . " Spawn Egg") extends \pocketmine\item\SpawnEgg {
                public string $entityClass;
                protected function createEntity(\pocketmine\world\World $world, \pocketmine\math\Vector3 $pos, float $yaw, float $pitch) : \pocketmine\entity\Entity {
                    $c = $this->entityClass;
                    return new $c(\pocketmine\entity\Location::fromObject($pos, $world, $yaw, $pitch));
                }
            };
            $eggItem->entityClass = $class;

            try {

                \pocketmine\world\format\io\GlobalItemDataHandlers::getSerializer()->map($eggItem, fn() => new \pocketmine\data\bedrock\item\SavedItemData("minecraft:" . $parseId));
            } catch (\Exception $e) {}

            try {

                \pocketmine\world\format\io\GlobalItemDataHandlers::getDeserializer()->map("minecraft:" . $parseId, fn() => clone $eggItem);
            } catch (\Exception $e) {}

            try {
                \pocketmine\inventory\CreativeInventory::getInstance()->add($eggItem, \pocketmine\inventory\CreativeCategory::NATURE);
            } catch (\Exception $e) {}

            try {

                if (method_exists(\pocketmine\item\StringToItemParser::getInstance(), 'override')) {
                    \pocketmine\item\StringToItemParser::getInstance()->override($parseId, fn() => clone $eggItem);
                } else {
                    \pocketmine\item\StringToItemParser::getInstance()->register($parseId, fn() => clone $eggItem);
                }
            } catch (\Exception $e) {}
        };

        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Skeleton::class, 'Skeleton', 'minecraft:skeleton', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Zombie::class, 'Zombie', 'minecraft:zombie', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Creeper::class, 'Creeper', 'minecraft:creeper', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Spider::class, 'Spider', 'minecraft:spider', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\CaveSpider::class, 'CaveSpider', 'minecraft:cave_spider', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Slime::class, 'Slime', 'minecraft:slime', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Silverfish::class, 'Silverfish', 'minecraft:silverfish', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Witch::class, 'Witch', 'minecraft:witch', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\ZombieVillager::class, 'ZombieVillager', 'minecraft:zombie_villager', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Drowned::class, 'Drowned', 'minecraft:drowned', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Husk::class, 'Husk', 'minecraft:husk', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Stray::class, 'Stray', 'minecraft:stray', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Phantom::class, 'Phantom', 'minecraft:phantom', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Vindicator::class, 'Vindicator', 'minecraft:vindicator', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Evoker::class, 'Evoker', 'minecraft:evoker', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Pillager::class, 'Pillager', 'minecraft:pillager', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Ravager::class, 'Ravager', 'minecraft:ravager', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Vex::class, 'Vex', 'minecraft:vex', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Guardian::class, 'Guardian', 'minecraft:guardian', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\ElderGuardian::class, 'ElderGuardian', 'minecraft:elder_guardian', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Warden::class, 'Warden', 'minecraft:warden', 'overworld_hostile');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Cow::class, 'Cow', 'minecraft:cow', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Pig::class, 'Pig', 'minecraft:pig', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Sheep::class, 'Sheep', 'minecraft:sheep', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Chicken::class, 'Chicken', 'minecraft:chicken', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Wolf::class, 'Wolf', 'minecraft:wolf', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Ocelot::class, 'Ocelot', 'minecraft:ocelot', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Cat::class, 'Cat', 'minecraft:cat', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Horse::class, 'Horse', 'minecraft:horse', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Donkey::class, 'Donkey', 'minecraft:donkey', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Mule::class, 'Mule', 'minecraft:mule', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Llama::class, 'Llama', 'minecraft:llama', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\TraderLlama::class, 'TraderLlama', 'minecraft:trader_llama', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Fox::class, 'Fox', 'minecraft:fox', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Panda::class, 'Panda', 'minecraft:panda', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Turtle::class, 'Turtle', 'minecraft:turtle', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Dolphin::class, 'Dolphin', 'minecraft:dolphin', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Squid::class, 'Squid', 'minecraft:squid', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\GlowSquid::class, 'GlowSquid', 'minecraft:glow_squid', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Bat::class, 'Bat', 'minecraft:bat', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Villager::class, 'Villager', 'minecraft:villager_v2', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\WanderingTrader::class, 'WanderingTrader', 'minecraft:wandering_trader', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\IronGolem::class, 'IronGolem', 'minecraft:iron_golem', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\SnowGolem::class, 'SnowGolem', 'minecraft:snow_golem', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Axolotl::class, 'Axolotl', 'minecraft:axolotl', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Goat::class, 'Goat', 'minecraft:goat', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Frog::class, 'Frog', 'minecraft:frog', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Tadpole::class, 'Tadpole', 'minecraft:tadpole', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Cod::class, 'Cod', 'minecraft:cod', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Salmon::class, 'Salmon', 'minecraft:salmon', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Pufferfish::class, 'Pufferfish', 'minecraft:pufferfish', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\TropicalFish::class, 'TropicalFish', 'minecraft:tropicalfish', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Camel::class, 'Camel', 'minecraft:camel', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Sniffer::class, 'Sniffer', 'minecraft:sniffer', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Allay::class, 'Allay', 'minecraft:allay', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Bee::class, 'Bee', 'minecraft:bee', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\PolarBear::class, 'PolarBear', 'minecraft:polar_bear', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Armadillo::class, 'Armadillo', 'minecraft:armadillo', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Rabbit::class, 'Rabbit', 'minecraft:rabbit', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Mooshroom::class, 'Mooshroom', 'minecraft:mooshroom', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\overworld\Parrot::class, 'Parrot', 'minecraft:parrot', 'overworld_passive');
        $register(\BeeAZ\AZVanillaMobs\entity\nether\ZombifiedPiglin::class, 'ZombifiedPiglin', 'minecraft:zombie_pigman', 'nether');
        $register(\BeeAZ\AZVanillaMobs\entity\nether\Piglin::class, 'Piglin', 'minecraft:piglin', 'nether');
        $register(\BeeAZ\AZVanillaMobs\entity\nether\PiglinBrute::class, 'PiglinBrute', 'minecraft:piglin_brute', 'nether');
        $register(\BeeAZ\AZVanillaMobs\entity\nether\Hoglin::class, 'Hoglin', 'minecraft:hoglin', 'nether');
        $register(\BeeAZ\AZVanillaMobs\entity\nether\Zoglin::class, 'Zoglin', 'minecraft:zoglin', 'nether');
        $register(\BeeAZ\AZVanillaMobs\entity\nether\Ghast::class, 'Ghast', 'minecraft:ghast', 'nether');
        $register(\BeeAZ\AZVanillaMobs\entity\nether\Blaze::class, 'Blaze', 'minecraft:blaze', 'nether');
        $register(\BeeAZ\AZVanillaMobs\entity\nether\MagmaCube::class, 'MagmaCube', 'minecraft:magma_cube', 'nether');
        $register(\BeeAZ\AZVanillaMobs\entity\nether\WitherSkeleton::class, 'WitherSkeleton', 'minecraft:wither_skeleton', 'nether');
        $register(\BeeAZ\AZVanillaMobs\entity\nether\Strider::class, 'Strider', 'minecraft:strider', 'nether');
        $register(\BeeAZ\AZVanillaMobs\entity\the_end\Enderman::class, 'Enderman', 'minecraft:enderman', 'the_end');
        $this->spawnerLists['overworld_hostile'][] = \BeeAZ\AZVanillaMobs\entity\the_end\Enderman::class;
        $register(\BeeAZ\AZVanillaMobs\entity\the_end\Endermite::class, 'Endermite', 'minecraft:endermite', 'the_end');
        $register(\BeeAZ\AZVanillaMobs\entity\the_end\Shulker::class, 'Shulker', 'minecraft:shulker', 'the_end');
        EntityFactory::getInstance()->register(\BeeAZ\AZVanillaMobs\entity\the_end\EnderDragon::class, function(World $world, CompoundTag $nbt) : \pocketmine\entity\Entity {
            return new \BeeAZ\AZVanillaMobs\entity\the_end\EnderDragon(EntityDataHelper::parseLocation($nbt, $world), $nbt);
        }, ['EnderDragon', 'minecraft:ender_dragon']);

        try {
            $saddleId = \pocketmine\item\ItemTypeIds::newId();
            $saddleIdentifier = new \pocketmine\item\ItemIdentifier($saddleId);
            $saddleItem = new \pocketmine\item\Item($saddleIdentifier, "Saddle");

            \pocketmine\world\format\io\GlobalItemDataHandlers::getSerializer()->map($saddleItem, fn() => new \pocketmine\data\bedrock\item\SavedItemData("minecraft:saddle"));
            \pocketmine\world\format\io\GlobalItemDataHandlers::getDeserializer()->map("minecraft:saddle", fn() => clone $saddleItem);

            \pocketmine\inventory\CreativeInventory::getInstance()->add($saddleItem, \pocketmine\inventory\CreativeCategory::EQUIPMENT);

            if (method_exists(\pocketmine\item\StringToItemParser::getInstance(), 'override')) {
                \pocketmine\item\StringToItemParser::getInstance()->override("saddle", fn() => clone $saddleItem);
            } else {
                \pocketmine\item\StringToItemParser::getInstance()->register("saddle", fn() => clone $saddleItem);
            }
        } catch (\Exception $e) {}

        try {
            $leadId = \pocketmine\item\ItemTypeIds::newId();
            $leadIdentifier = new \pocketmine\item\ItemIdentifier($leadId);
            $leadItem = new \BeeAZ\AZVanillaMobs\item\Lead($leadIdentifier, "Lead");

            \pocketmine\world\format\io\GlobalItemDataHandlers::getSerializer()->map($leadItem, fn() => new \pocketmine\data\bedrock\item\SavedItemData("minecraft:lead"));
            \pocketmine\world\format\io\GlobalItemDataHandlers::getDeserializer()->map("minecraft:lead", fn() => clone $leadItem);

            \pocketmine\inventory\CreativeInventory::getInstance()->add($leadItem);

            if (method_exists(\pocketmine\item\StringToItemParser::getInstance(), 'override')) {
                \pocketmine\item\StringToItemParser::getInstance()->override("lead", fn() => clone $leadItem);
            } else {
                \pocketmine\item\StringToItemParser::getInstance()->register("lead", fn() => clone $leadItem);
            }
        } catch (\Exception $e) {}

        try {
            $registerBucket = function(string $class, string $name, string $id, string $parseId) {
                try {
                    $bucketId = \pocketmine\item\ItemTypeIds::newId();
                    $bucketIdentifier = new \pocketmine\item\ItemIdentifier($bucketId);
                    $bucketItem = new \BeeAZ\AZVanillaMobs\item\FishBucket($bucketIdentifier, $name, $class);

                    \pocketmine\world\format\io\GlobalItemDataHandlers::getSerializer()->map($bucketItem, fn() => new \pocketmine\data\bedrock\item\SavedItemData("minecraft:" . $id));
                    \pocketmine\world\format\io\GlobalItemDataHandlers::getDeserializer()->map("minecraft:" . $id, fn() => clone $bucketItem);

                    \pocketmine\inventory\CreativeInventory::getInstance()->add($bucketItem, \pocketmine\inventory\CreativeCategory::NATURE);

                    if (method_exists(\pocketmine\item\StringToItemParser::getInstance(), 'override')) {
                        \pocketmine\item\StringToItemParser::getInstance()->override($parseId, fn() => clone $bucketItem);
                    } else {
                        \pocketmine\item\StringToItemParser::getInstance()->register($parseId, fn() => clone $bucketItem);
                    }
                } catch (\Exception $e) {}
            };

            $registerBucket(\BeeAZ\AZVanillaMobs\entity\overworld\Cod::class, "Cod Bucket", "cod_bucket", "cod_bucket");
            $registerBucket(\BeeAZ\AZVanillaMobs\entity\overworld\Salmon::class, "Salmon Bucket", "salmon_bucket", "salmon_bucket");
            $registerBucket(\BeeAZ\AZVanillaMobs\entity\overworld\Pufferfish::class, "Pufferfish Bucket", "pufferfish_bucket", "pufferfish_bucket");
            $registerBucket(\BeeAZ\AZVanillaMobs\entity\overworld\TropicalFish::class, "Tropical Fish Bucket", "tropical_fish_bucket", "tropical_fish_bucket");
            $registerBucket(\BeeAZ\AZVanillaMobs\entity\overworld\Axolotl::class, "Axolotl Bucket", "axolotl_bucket", "axolotl_bucket");
            $registerBucket(\BeeAZ\AZVanillaMobs\entity\overworld\Tadpole::class, "Tadpole Bucket", "tadpole_bucket", "tadpole_bucket");
        } catch (\Exception $e) {}
    }
}
