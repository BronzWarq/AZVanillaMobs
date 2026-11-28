<?php
declare(strict_types=1);

namespace BeeAZ\AZVanillaMobsSmoke;

use BeeAZ\AZVanillaMobs\Main as AZVanillaMobsMain;
use BeeAZ\AZVanillaMobs\spawner\SpawnProfile;
use BeeAZ\AZVanillaMobs\utils\SurvivalDataStore;
use BeeAZ\AZVanillaMobs\entity\nether\MagmaCube;
use BeeAZ\AZVanillaMobs\entity\overworld\{Cod, Creeper, Drowned, Phantom, Slime, SnowGolem, Villager, Zombie};
use BeeAZ\AZVanillaMobs\item\FishBucket;
use BeeAZ\AZVanillaMobs\libs\pmforms\MenuForm;
use BeeAZ\AZVanillaMobs\libs\pmforms\MenuOption;
use pocketmine\block\VanillaBlocks;
use pocketmine\entity\Location;
use pocketmine\entity\projectile\Snowball;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\item\ItemUseResult;
use pocketmine\event\player\PlayerBucketEmptyEvent;
use pocketmine\event\EventPriority;
use pocketmine\inventory\PlayerInventory;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\World;

final class SmokePlayer extends Player {
    private PlayerInventory $testInventory;
    public function __construct(private World $testWorld) {
        $this->testInventory = new PlayerInventory($this);
    }
    public function getName(): string { return 'AZVanillaMobsSmoke'; }
    public function getInventory(): PlayerInventory { return $this->testInventory; }
    public function getWorld(): World { return $this->testWorld; }
    public function isCreative(bool $literal = false): bool { return false; }
    public function __destruct() {}
}

final class Smoke extends PluginBase {
    private bool $cancelNextBucket = false;

    protected function onEnable(): void {
        $this->getServer()->getPluginManager()->registerEvent(PlayerBucketEmptyEvent::class, function(PlayerBucketEmptyEvent $event): void {
            if ($this->cancelNextBucket) $event->cancel();
        }, EventPriority::NORMAL, $this);
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(fn() => $this->check()), 40);
    }

    private function check(): void {
        $checks = [];
        try {
            $server = $this->getServer();
            $plugin = $server->getPluginManager()->getPlugin('AZVanillaMobs');
            if ($plugin === null || !$plugin->isEnabled()) throw new \RuntimeException('AZVanillaMobs did not enable');
            if (!$plugin instanceof AZVanillaMobsMain) throw new \RuntimeException('AZVanillaMobs loaded with an unexpected main class');
            $commandMap = $server->getCommandMap();
            foreach (['azsummon', 'azm', 'azkill', 'azbestiary', 'azhunt'] as $command) {
                if ($commandMap->getCommand($command) === null) throw new \RuntimeException("Missing command: $command");
            }
            if ($commandMap->getCommand('azm')->getPermissions() !== ['azvanillamobs.command.admin'] ||
                $commandMap->getCommand('azbestiary')->getPermissions() !== ['azvanillamobs.command.bestiary']) {
                throw new \RuntimeException('Admin or bestiary command permissions are incorrect');
            }
            if ($commandMap->getCommand('summon') instanceof \BeeAZ\AZVanillaMobs\command\SummonCommand) {
                throw new \RuntimeException('AZVanillaMobs registered its summon command under the shared /summon name');
            }
            $form = new MenuForm('Smoke', 'Menu serialization', [new MenuOption('Check')], static function(Player $player, int $selected): void {});
            $serializedForm = json_decode(json_encode($form, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
            if (($serializedForm['type'] ?? null) !== 'form' || ($serializedForm['title'] ?? null) !== 'Smoke' || count($serializedForm['buttons'] ?? []) !== 1) {
                throw new \RuntimeException('Bundled PocketMine form menu did not serialize correctly');
            }
            $checks[] = 'plugin command names, permissions, and form serialization';

            $originalConfig = $plugin->getConfig()->getAll();
            $invalidConfig = $originalConfig;
            $invalidConfig['bestiary']['goals']['bad/id'] = [
                'target' => 1,
                'period' => 'daily',
                'reward' => ['items' => [['item' => 'not_a_real_item', 'amount' => 1]]],
            ];
            $plugin->getConfig()->setAll($invalidConfig);
            $plugin->validateConfiguration();
            if ($plugin->getDiagnosticsSnapshot()['configuration_valid'] ?? true) {
                throw new \RuntimeException('Configuration diagnostics failed to flag an invalid goal ID and item reward');
            }
            $plugin->getConfig()->setAll($originalConfig);
            $plugin->validateConfiguration();
            if (!($plugin->getDiagnosticsSnapshot()['configuration_valid'] ?? false)) {
                throw new \RuntimeException('Valid default configuration was reported as invalid');
            }
            $checks[] = 'configuration diagnostics validate goal IDs and reward items';
            $plugin->getSleepTracker();
            $profileConfig = $plugin->getConfig()->getAll();
            $survivalProfile = SpawnProfile::resolve($profileConfig, 'world', $profileConfig['worlds']['world']);
            if ($survivalProfile->get('interval-seconds') !== 5 || $survivalProfile->weight('warden') !== 0.0 ||
                !$survivalProfile->allowsBiome('camel', 'minecraft:desert') || $survivalProfile->allowsBiome('camel', 'plains')) {
                throw new \RuntimeException('Natural spawn profile defaults or biome rules are incorrect');
            }
            $malformedProfileConfig = $profileConfig;
            $malformedProfileConfig['spawn-profiles']['smoke-invalid'] = ['disabled-mobs' => ['zombie', 1, []]];
            $malformedProfile = SpawnProfile::resolve($malformedProfileConfig, 'world', ['dimension' => 'overworld', 'profile' => 'smoke-invalid']);
            if ($malformedProfile->weight('zombie') !== 0.0 || $malformedProfile->weight('creeper') <= 0.0) {
                throw new \RuntimeException('Malformed disabled-mobs entries were not safely ignored');
            }
            $conditionsConfig = $profileConfig;
            $conditionsConfig['spawn-profiles']['smoke-conditions'] = [
                'mob-conditions' => [
                    'zombie' => [
                        'time' => ['night'],
                        'min-light' => 2,
                        'max-light' => 7,
                        'min-y' => 50,
                        'max-y' => 100,
                        'weather' => ['clear', 'rain'],
                        'ground-blocks' => ['stone', 'deepslate*'],
                    ],
                ],
            ];
            $conditionsProfile = SpawnProfile::resolve($conditionsConfig, 'world', ['dimension' => 'overworld', 'profile' => 'smoke-conditions']);
            if (!$conditionsProfile->allowsSpawnConditions('zombie', ['time' => 'night', 'light' => 4, 'y' => 70, 'weather' => 'clear', 'ground' => 'Stone']) ||
                $conditionsProfile->allowsSpawnConditions('zombie', ['time' => 'day', 'light' => 4, 'y' => 70, 'weather' => 'clear', 'ground' => 'stone']) ||
                $conditionsProfile->allowsSpawnConditions('zombie', ['time' => 'night', 'light' => 12, 'y' => 70, 'weather' => 'clear', 'ground' => 'stone']) ||
                $conditionsProfile->allowsSpawnConditions('zombie', ['time' => 'night', 'light' => 4, 'y' => 70, 'weather' => 'clear', 'ground' => 'sand'])) {
                throw new \RuntimeException('Per-mob time, light, height, weather, or ground conditions are incorrect');
            }
            $checks[] = 'spawn profiles, biome rules, spawn conditions, and sleep service registration';
            $world = $server->getWorldManager()->getDefaultWorld();
            if ($world === null) throw new \RuntimeException('No default world');
            $spawn = $world->getSpawnLocation();
            $x = ($spawn->getFloorX() >> 4) * 16 + 8;
            $z = ($spawn->getFloorZ() >> 4) * 16 + 8;
            for ($cx = ($x >> 4) - 2; $cx <= ($x >> 4) + 2; $cx++) {
                for ($cz = ($z >> 4) - 2; $cz <= ($z >> 4) + 2; $cz++) $world->loadChunk($cx, $cz);
            }
            $loc = fn(float $dx = 0, float $dz = 0) => new Location($x + $dx, 90, $z + $dz, $world, 0, 0);
            $plugin->getConfig()->set('combat-damage', ['zombie' => 9, 'phantom' => 8, 'slime' => 6, 'magmacube' => 7]);
            foreach ([Zombie::class => 9, Phantom::class => 8, Slime::class => 6, MagmaCube::class => 7] as $class => $expected) {
                $mob = new $class($loc());
                if ($mob->getAttackDamage() !== (float) $expected) throw new \RuntimeException("Damage override failed for $class");
                $mob->close();
            }
            $checks[] = 'configurable melee damage';

            $rareMob = new Zombie($loc());
            $rareMob->setNaturallySpawned(true);
            $rareMob->setPersistenceRequired(true);
            $rareMob->setRareEncounter(true, 2.0);
            $rareMob->setRareArchetype('brute');
            $rareMob->setRareAbilities(['wither', 'heavy_strike', 'unknown']);
            $rareMob->setRareBonusDrop(['item' => 'emerald', 'amount' => 2, 'chance' => 0.5]);
            $rareMob->setMaxHealth(40);
            $rareMob->setHealth(35);
            $restoredRareMob = new Zombie($loc(), $rareMob->saveNBT());
            if (!$restoredRareMob->isNaturallySpawned() || !$restoredRareMob->isPersistenceRequired() || !$restoredRareMob->isRareEncounter() ||
                $restoredRareMob->getMaxHealth() !== 40 || $restoredRareMob->getHealth() !== 35.0 || $restoredRareMob->getAttackDamage() !== 18.0 ||
                $restoredRareMob->getRareArchetype() !== 'brute' ||
                $restoredRareMob->getRareAbilities() !== ['wither', 'heavy_strike'] ||
                $restoredRareMob->getRareBonusDrop() !== ['item' => 'emerald', 'amount' => 2, 'chance' => 0.5]) {
                throw new \RuntimeException('Natural, persistent, rare archetype, ability, or drop state did not round-trip');
            }
            $restoredRareMob->close();
            $rareMob->close();
            $checks[] = 'rare encounter modifiers and entity NBT persistence';

            $abilityAttacker = new Zombie($loc());
            $abilityTarget = new Zombie($loc(1));
            $abilityAttacker->setRareEncounter(true);
            $abilityAttacker->setRareAbilities(['heavy_strike', 'life_drain']);
            $abilityAttacker->setHealth(5);
            $abilityEvent = new \pocketmine\event\entity\EntityDamageByEntityEvent(
                $abilityAttacker,
                $abilityTarget,
                \pocketmine\event\entity\EntityDamageEvent::CAUSE_ENTITY_ATTACK,
                3.0
            );
            $abilityAttacker->applyRareAbilitiesAfterMeleeHit($abilityTarget, $abilityEvent);
            $firstAbilityHealth = $abilityAttacker->getHealth();
            $firstAbilityMotion = $abilityTarget->getMotion();
            $abilityAttacker->applyRareAbilitiesAfterMeleeHit($abilityTarget, new \pocketmine\event\entity\EntityDamageByEntityEvent(
                $abilityAttacker,
                $abilityTarget,
                \pocketmine\event\entity\EntityDamageEvent::CAUSE_ENTITY_ATTACK,
                3.0
            ));
            if ($firstAbilityHealth <= 5.0 || $abilityAttacker->getHealth() !== $firstAbilityHealth || $firstAbilityMotion->x <= 0.0 ||
                $abilityTarget->getMotion()->x !== $firstAbilityMotion->x) {
                throw new \RuntimeException('Rare melee abilities or their cooldown did not apply correctly');
            }
            $abilityTarget->close();
            $abilityAttacker->close();
            $checks[] = 'rare melee effects and tick-based cooldown';

            $dataStore = $plugin->getSurvivalDataStore();
            if ($dataStore === null || !$dataStore->isAvailable()) throw new \RuntimeException('Persistent survival SQLite store is unavailable');
            $smokeUuid = '550e8400-e29b-41d4-a716-' . bin2hex(random_bytes(6));
            $dataStore->recordMobKill($smokeUuid, 'SmokePlayer', 'minecraft:zombie', 'minecraft:plains', 'overworld', false);
            $dataStore->recordMobKill($smokeUuid, 'SmokePlayer', 'minecraft:zombie', 'minecraft:plains', 'overworld', true);
            $allKills = $dataStore->getKillCount($smokeUuid, 'zombie');
            $rareKills = $dataStore->getKillCount($smokeUuid, '*', true);
            $biomeKills = $dataStore->getKillCount($smokeUuid, 'zombie', false, 'plains');
            $firstClaim = $dataStore->claimGoal($smokeUuid, 'smoke_goal');
            $secondClaim = $dataStore->claimGoal($smokeUuid, 'smoke_goal');
            if ($allKills !== 2 || $rareKills !== 1 || $biomeKills !== 2 || !$firstClaim || $secondClaim) {
                throw new \RuntimeException('UUID bestiary and goal assertion failed: ' . json_encode([$allKills, $rareKills, $biomeKills, $firstClaim, $secondClaim]));
            }

            $yearBoundary = gmmktime(12, 0, 0, 12, 30, 2024);
            if (SurvivalDataStore::periodId('weekly', $yearBoundary) !== '2025-01' ||
                SurvivalDataStore::periodId('daily', gmmktime(23, 59, 0, 12, 31, 2024)) !== '2024-12-31' ||
                SurvivalDataStore::periodId('daily', gmmktime(0, 0, 0, 1, 1, 2025)) !== '2025-01-01') {
                throw new \RuntimeException('UTC daily or ISO weekly period boundaries are incorrect');
            }
            $periodGoals = [
                'smoke_daily_zombie' => ['period' => 'daily', 'mob' => 'zombie', 'biome' => 'plains'],
                'smoke_weekly_rare' => ['period' => 'weekly', 'mob' => '*', 'rare' => true],
                'smoke_daily_desert' => ['period' => 'daily', 'mob' => 'zombie', 'biome' => 'desert'],
                'smoke_daily_skeleton' => ['period' => 'daily', 'mob' => 'skeleton', 'biome' => 'plains'],
            ];
            $periodTimestamp = gmmktime(12, 0, 0, 12, 30, 2024);
            $dataStore->recordPeriodicHuntKill($smokeUuid, 'minecraft:zombie', 'Minecraft:Plains', false, $periodGoals, $periodTimestamp);
            $dataStore->recordPeriodicHuntKill($smokeUuid, 'zombie', 'plains', true, $periodGoals, $periodTimestamp);
            if ($dataStore->getPeriodicGoalProgress($smokeUuid, 'smoke_daily_zombie', 'daily', $periodTimestamp) !== 2 ||
                $dataStore->getPeriodicGoalProgress($smokeUuid, 'smoke_weekly_rare', 'weekly', $periodTimestamp) !== 1 ||
                $dataStore->getPeriodicGoalProgress($smokeUuid, 'smoke_daily_desert', 'daily', $periodTimestamp) !== 0 ||
                $dataStore->getPeriodicGoalProgress($smokeUuid, 'smoke_daily_skeleton', 'daily', $periodTimestamp) !== 0) {
                throw new \RuntimeException('Periodic hunt progress species, biome, or rare filters failed');
            }

            $rewardPeriod = '2026-11-29';
            $rewardJson = '{"money":0,"items":[{"id":"emerald","count":1}]}';
            if (!$dataStore->reserveHuntReward($smokeUuid, 'smoke_daily_reward', $rewardPeriod, $rewardJson) ||
                $dataStore->reserveHuntReward($smokeUuid, 'smoke_daily_reward', $rewardPeriod, $rewardJson) ||
                $dataStore->getHuntRewardState($smokeUuid, 'smoke_daily_reward', $rewardPeriod) !== 'reserved' ||
                !$dataStore->setHuntRewardState($smokeUuid, 'smoke_daily_reward', $rewardPeriod, 'reserved', 'paying') ||
                !$dataStore->setHuntRewardState($smokeUuid, 'smoke_daily_reward', $rewardPeriod, 'paying', 'uncertain') ||
                $dataStore->getHuntRewardState($smokeUuid, 'smoke_daily_reward', $rewardPeriod) !== 'uncertain' ||
                !$dataStore->setHuntRewardState($smokeUuid, 'smoke_daily_reward', $rewardPeriod, 'uncertain', 'paid') ||
                $dataStore->setHuntRewardState($smokeUuid, 'smoke_daily_reward', $rewardPeriod, 'paid', 'paying') ||
                $dataStore->reserveHuntReward($smokeUuid, 'smoke_daily_reward', $rewardPeriod, $rewardJson)) {
                throw new \RuntimeException('Hunt reward claim was not unique or allowed an invalid status transition');
            }
            if (!$dataStore->reserveHuntReward($smokeUuid, 'smoke_weekly_reward', '2025-01', $rewardJson) ||
                !$dataStore->setHuntRewardState($smokeUuid, 'smoke_weekly_reward', '2025-01', 'reserved', 'paying') ||
                !$dataStore->setHuntRewardState($smokeUuid, 'smoke_weekly_reward', '2025-01', 'paying', 'failed')) {
                throw new \RuntimeException('Failed hunt reward claims were not recorded');
            }
            $pendingReward = array_filter($dataStore->getUnresolvedHuntRewards(100), static fn(array $row): bool =>
                $row['player_uuid'] === strtolower($smokeUuid) && $row['goal_id'] === 'smoke_weekly_reward' && $row['status'] === 'failed'
            );
            if ($pendingReward === [] || !$dataStore->setHuntRewardState($smokeUuid, 'smoke_weekly_reward', '2025-01', 'failed', 'dismissed')) {
                throw new \RuntimeException('Unresolved reward listing or manual dismissal failed');
            }

            $dataStore->recordSpawnCycle('smoke-world', 4, 1, 0, ['smoke-rejection' => 3], 1.5, 'smoke-profile', ['minecraft:zombie' => 2]);
            $telemetry = $dataStore->getSpawnTelemetrySummary('smoke-world');
            if ($telemetry['attempts'] < 4 || $telemetry['spawned'] < 1 || ($telemetry['rejections']['smoke-rejection'] ?? 0) < 3 ||
                ($telemetry['spawn_types']['minecraft:zombie'] ?? 0) < 2 ||
                ($telemetry['spawn_types_by_profile']['smoke-profile']['minecraft:zombie'] ?? 0) < 2) {
                throw new \RuntimeException('Persistent per-world and per-profile spawn telemetry aggregation failed');
            }
            $checks[] = 'SQLite migrations, UUID bestiary, UTC period filters, idempotent reward claims, manual reconciliation, and spawn species telemetry';

            $creeper = new Creeper($loc());
            $creeper->onUpdate($server->getTick() + 1);
            $creeper->close();
            $checks[] = 'creeper construction and update';

            $villager = new Villager($loc());
            for ($profession = 1; $profession <= 13; $profession++) {
                $villager->setProfession($profession);
                if ($villager->getTradeRecipes() === []) throw new \RuntimeException("No villager recipes for profession $profession");
            }
            $villager->close();
            $checks[] = 'villager profession and recipes';

            foreach (['cod_bucket', 'salmon_bucket', 'pufferfish_bucket', 'tropical_fish_bucket', 'axolotl_bucket', 'tadpole_bucket'] as $id) {
                if (!(StringToItemParser::getInstance()->parse($id) instanceof FishBucket)) throw new \RuntimeException("Missing fish bucket: $id");
            }
            $fish = new Cod($loc());
            $fish->onUpdate($server->getTick() + 1);
            $player = new SmokePlayer($world);
            $player->getInventory()->setItemInHand(VanillaItems::WATER_BUCKET());
            if (!$fish->onInteract($player, new Vector3(0, 0, 0)) || !$fish->isClosed()) {
                throw new \RuntimeException('Fish capture did not close fish');
            }
            $codBucket = null;
            foreach ($player->getInventory()->getContents() as $item) {
                if ($item instanceof FishBucket) $codBucket = $item;
            }
            if ($codBucket === null) throw new \RuntimeException('Fish capture did not deliver bucket');
            $world->setBlock($world->getBlockAt($x, 90, $z + 6)->getPosition(), VanillaBlocks::AIR());
            $replace = $world->getBlockAt($x, 90, $z + 6);
            $returned = [];
            $this->cancelNextBucket = true;
            $cancelResult = $codBucket->onInteractBlock($player, $replace, $replace, 1, new Vector3(0, 0, 0), $returned);
            $this->cancelNextBucket = false;
            if ($cancelResult !== ItemUseResult::FAIL || $returned !== [] ||
                !($world->getBlockAt($x, 90, $z + 6) instanceof \pocketmine\block\Air)) {
                throw new \RuntimeException('Cancelled fish bucket changed the world');
            }
            $result = $codBucket->onInteractBlock($player, $replace, $replace, 1, new Vector3(0, 0, 0), $returned);
            if ($result !== ItemUseResult::SUCCESS || count($returned) !== 1 ||
                $returned[0]->getTypeId() !== VanillaItems::BUCKET()->getTypeId() ||
                !($world->getBlockAt($x, 90, $z + 6) instanceof \pocketmine\block\Water)) {
                throw new \RuntimeException('Fish bucket release failed');
            }
            $checks[] = 'fish bucket variants, capture, and release';

            $golem = new SnowGolem($loc());
            $far = new Zombie($loc(20));
            $ai = new \ReflectionMethod($golem, 'calculateAI');
            $before = count(array_filter($world->getEntities(), fn($entity) => $entity instanceof Snowball));
            $ai->invoke($golem);
            $after = count(array_filter($world->getEntities(), fn($entity) => $entity instanceof Snowball));
            if ($after !== $before) throw new \RuntimeException('Snow golem attacked beyond 12 blocks');
            $far->close();
            $near = new Zombie($loc(3));
            $ai->invoke($golem);
            $after = count(array_filter($world->getEntities(), fn($entity) => $entity instanceof Snowball));
            if ($after <= $before) throw new \RuntimeException('Snow golem did not fire at near hostile mob');
            $near->close();
            $golem->close();
            $checks[] = 'snow golem targeting and projectile';

            $water = $loc(0, 3);
            $world->setBlock($water, VanillaBlocks::WATER());
            $world->setBlock($water->add(0, 1, 0), VanillaBlocks::WATER());
            $zombie = new Zombie($water);
            $zombie->setNaturallySpawned(true);
            $zombie->setPersistenceRequired(true);
            $zombie->setRareEncounter(true, 1.5);
            $zombie->setRareArchetype('smoke_brute');
            $zombie->setRareAbilities(['poison', 'life_drain']);
            $zombie->setRareBonusDrop(['item' => 'emerald', 'amount' => 2, 'chance' => 0.5]);
            $zombie->setMaxHealth(30);
            $zombie->setHealth(25);
            (new \ReflectionProperty($zombie, 'conversionTicks'))->setValue($zombie, 599);
            $zombie->onUpdate($server->getTick() + 1);
            $drowned = array_values(array_filter($world->getEntities(), fn($entity) => $entity instanceof Drowned && !$entity->isClosed()));
            if (count($drowned) !== 1 || $drowned[0]->getMaxHealth() !== 30 || $drowned[0]->getHealth() !== 25.0 ||
                !$drowned[0]->isNaturallySpawned() || !$drowned[0]->isPersistenceRequired() || !$drowned[0]->isRareEncounter() ||
                $drowned[0]->getRareDamageMultiplier() !== 1.5 || $drowned[0]->getRareArchetype() !== 'smoke_brute' ||
                $drowned[0]->getRareAbilities() !== ['poison', 'life_drain'] ||
                $drowned[0]->getRareBonusDrop() !== ['item' => 'emerald', 'amount' => 2, 'chance' => 0.5]) {
                throw new \RuntimeException('Zombie conversion lost health or rare encounter state');
            }
            $drowned[0]->close();
            $world->setBlock($water, VanillaBlocks::AIR());
            $world->setBlock($water->add(0, 1, 0), VanillaBlocks::AIR());
            $checks[] = 'zombie to drowned conversion';

            file_put_contents($this->getDataFolder() . 'smoke-result.json', json_encode(['ok' => true, 'checks' => $checks], JSON_THROW_ON_ERROR));
            $this->getLogger()->info('PASS ' . implode(', ', $checks));
        } catch (\Throwable $error) {
            file_put_contents($this->getDataFolder() . 'smoke-result.json', json_encode(['ok' => false, 'checks' => $checks, 'error' => $error->getMessage()], JSON_THROW_ON_ERROR));
            $this->getLogger()->logException($error);
        }
        $this->getServer()->shutdown();
    }
}
