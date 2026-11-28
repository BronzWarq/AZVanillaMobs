<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity;

use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\Living;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\entity\Location;
use pocketmine\player\Player;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;

abstract class BaseMob extends Living
{
    protected int $tickOffset = 0;
    protected ?Vector3 $targetPosition = null;
    protected ?\pocketmine\entity\Living $targetEntity = null;
    private bool $naturallySpawned = false;
    private bool $persistenceRequired = false;
    private bool $rareEncounter = false;
    private float $rareDamageMultiplier = 1.0;
    private string $rareArchetype = 'legacy';
    /** @var list<string> */
    private array $rareAbilities = [];
    private int $rareAbilityCooldownTicks = 0;
    /** @var array{item: string, amount: int, chance: float}|null */
    private ?array $rareBonusDrop = null;

    public function __construct(Location $location, ?CompoundTag $nbt = null)
    {
        $this->tickOffset = mt_rand(0, 20);
        parent::__construct($location, $nbt);
        if ($this->isFlying()) {
            $this->gravity = 0.0;
        }
    }

    protected function initEntity(CompoundTag $nbt): void
    {
        $this->setMaxHealth($this->getDefaultMaxHealth());
        parent::initEntity($nbt);

        $this->naturallySpawned = $nbt->getByte("AZNaturalSpawn", 0) !== 0;
        $this->persistenceRequired = $nbt->getByte("AZPersistenceRequired", 0) !== 0;
        $this->rareEncounter = $nbt->getByte("AZRareEncounter", 0) !== 0;
        $this->rareDamageMultiplier = max(1.0, min(3.0, $nbt->getFloat("AZRareDamageMultiplier", 1.0)));
        $archetype = strtolower($nbt->getString("AZRareArchetype", "legacy"));
        $this->rareArchetype = preg_match('/^[a-z0-9_-]{1,32}$/', $archetype) === 1 ? $archetype : 'legacy';
        $abilities = json_decode($nbt->getString("AZRareAbilities", "[]"), true);
        if (is_array($abilities)) {
            $this->rareAbilities = self::filterRareAbilities($abilities);
        }
        $rareItem = $nbt->getString("AZRareBonusItem", "");
        if ($rareItem !== "") {
            $this->rareBonusDrop = [
                'item' => $rareItem,
                'amount' => max(1, min(64, $nbt->getInt("AZRareBonusAmount", 1))),
                'chance' => max(0.0, min(1.0, $nbt->getFloat("AZRareBonusChance", 0.0))),
            ];
        }

        if ($nbt->getTag("MaxHealth") !== null) {
            $this->setMaxHealth($nbt->getInt("MaxHealth"));
        }

        $healthTag = $nbt->getTag("Health");
        if ($healthTag !== null) {
            $this->setHealth(min($healthTag->getValue(), $this->getMaxHealth()));
        } else {
            $this->setHealth($this->getMaxHealth());
        }

        $fenceLeashTag = $nbt->getCompoundTag("FenceLeash");
        if ($fenceLeashTag !== null) {
            $this->setPersistenceRequired(true);
            $x = $fenceLeashTag->getInt("X");
            $y = $fenceLeashTag->getInt("Y");
            $z = $fenceLeashTag->getInt("Z");
            $worldName = $fenceLeashTag->getString("World");
            \BeeAZ\AZVanillaMobs\listener\LeashListener::registerFenceLeash($this, new Vector3($x, $y, $z), $worldName);
        }
    }

    public function saveNBT(): CompoundTag
    {
        $nbt = parent::saveNBT();
        $nbt->setInt("MaxHealth", $this->getMaxHealth());
        $nbt->setByte("AZNaturalSpawn", $this->naturallySpawned ? 1 : 0);
        $nbt->setByte("AZPersistenceRequired", $this->persistenceRequired ? 1 : 0);
        $nbt->setByte("AZRareEncounter", $this->rareEncounter ? 1 : 0);
        $nbt->setFloat("AZRareDamageMultiplier", $this->rareDamageMultiplier);
        $nbt->setString("AZRareArchetype", $this->rareArchetype);
        $nbt->setString("AZRareAbilities", json_encode($this->rareAbilities, JSON_UNESCAPED_SLASHES) ?: '[]');
        if ($this->rareBonusDrop !== null) {
            $nbt->setString("AZRareBonusItem", $this->rareBonusDrop['item']);
            $nbt->setInt("AZRareBonusAmount", $this->rareBonusDrop['amount']);
            $nbt->setFloat("AZRareBonusChance", $this->rareBonusDrop['chance']);
        }

        if (isset(\BeeAZ\AZVanillaMobs\listener\LeashListener::$fenceLeashedEntities[$this->getId()])) {
            $fenceData = \BeeAZ\AZVanillaMobs\listener\LeashListener::$fenceLeashedEntities[$this->getId()];
            $leashNBT = CompoundTag::create()
                ->setInt("X", (int)$fenceData['pos']->x)
                ->setInt("Y", (int)$fenceData['pos']->y)
                ->setInt("Z", (int)$fenceData['pos']->z)
                ->setString("World", $fenceData['world']);
            $nbt->setTag("FenceLeash", $leashNBT);
        }
        return $nbt;
    }

    public function getDefaultMaxHealth(): int
    {
        $className = static::class;
        $parts = explode('\\', $className);
        $name = strtolower(array_pop($parts));

        $healthMap = [
            'cow' => 10,
            'pig' => 10,
            'sheep' => 8,
            'chicken' => 4,
            'wolf' => 20,
            'cat' => 10,
            'ocelot' => 10,
            'horse' => 20,
            'donkey' => 20,
            'mule' => 20,
            'llama' => 20,
            'traderllama' => 20,
            'fox' => 10,
            'panda' => 20,
            'turtle' => 30,
            'dolphin' => 10,
            'squid' => 10,
            'glowsquid' => 10,
            'bat' => 6,
            'villager' => 20,
            'wanderingtrader' => 20,
            'irongolem' => 100,
            'snowgolem' => 4,
            'warden' => 500,
            'axolotl' => 14,
            'goat' => 20,
            'frog' => 10,
            'tadpole' => 6,
            'camel' => 32,
            'sniffer' => 14,
            'allay' => 20,
            'bee' => 10,
            'cod' => 3,
            'salmon' => 3,
            'pufferfish' => 3,
            'tropicalfish' => 3,
            'skeleton' => 20,
            'zombie' => 20,
            'zombievillager' => 20,
            'husk' => 20,
            'drowned' => 20,
            'stray' => 20,
            'creeper' => 20,
            'spider' => 16,
            'cavespider' => 12,
            'slime' => 16,
            'silverfish' => 8,
            'witch' => 26,
            'phantom' => 20,
            'vindicator' => 24,
            'evoker' => 24,
            'pillager' => 24,
            'ravager' => 100,
            'vex' => 14,
            'guardian' => 30,
            'elderguardian' => 80,
            'zombifiedpiglin' => 20,
            'piglin' => 16,
            'piglinbrute' => 50,
            'hoglin' => 40,
            'zoglin' => 40,
            'ghast' => 10,
            'blaze' => 20,
            'magmacube' => 16,
            'witherskeleton' => 20,
            'strider' => 20,
            'enderman' => 40,
            'endermite' => 8,
            'shulker' => 30,
            'enderdragon' => 200,
        ];

        return $healthMap[$name] ?? 20;
    }

    public function getAttackDamage(): float
    {
        $className = static::class;
        $parts = explode('\\', $className);
        $name = strtolower(array_pop($parts));

        $damageMap = [
            'zombie' => 3.0,
            'zombievillager' => 3.0,
            'husk' => 3.0,
            'drowned' => 3.0,
            'skeleton' => 2.0,
            'stray' => 2.0,
            'creeper' => 3.0,
            'spider' => 2.0,
            'cavespider' => 2.0,
            'silverfish' => 1.0,
            'witch' => 2.0,
            'phantom' => 6.0,
            'vindicator' => 8.0,
            'evoker' => 6.0,
            'pillager' => 4.0,
            'ravager' => 12.0,
            'vex' => 3.0,
            'guardian' => 6.0,
            'elderguardian' => 8.0,
            'zombifiedpiglin' => 5.0,
            'piglin' => 5.0,
            'piglinbrute' => 12.0,
            'hoglin' => 7.0,
            'zoglin' => 7.0,
            'ghast' => 6.0,
            'blaze' => 6.0,
            'magmacube' => 4.0,
            'witherskeleton' => 8.0,
            'strider' => 2.0,
            'enderman' => 7.0,
            'endermite' => 2.0,
            'shulker' => 4.0,
            'enderdragon' => 10.0,
            'irongolem' => 15.0,
            'wolf' => 4.0,
            'warden' => 30.0,
        ];

        return $this->configuredAttackDamage($name, $damageMap[$name] ?? 3.0);
    }

    protected function configuredAttackDamage(string $name, float $default): float
    {
        $plugin = \pocketmine\Server::getInstance()->getPluginManager()->getPlugin('AZVanillaMobs');
        $overrides = $plugin?->getConfig()->get('combat-damage', []);
        $value = is_array($overrides) ? ($overrides[$name] ?? null) : null;
        if (!is_numeric($value)) {
            return $default * $this->rareDamageMultiplier;
        }
        $damage = (float) $value;
        if (!is_finite($damage) || $damage < 0.0 || $damage > 1000.0) {
            $damage = $default;
        }
        return $damage * $this->rareDamageMultiplier;
    }

    public function setNaturallySpawned(bool $value): void
    {
        $this->naturallySpawned = $value;
    }

    public function isNaturallySpawned(): bool
    {
        return $this->naturallySpawned;
    }

    public function setPersistenceRequired(bool $value): void
    {
        $this->persistenceRequired = $value;
    }

    public function isPersistenceRequired(): bool
    {
        return $this->persistenceRequired || $this->getNameTag() !== "";
    }

    public function setRareEncounter(bool $value, float $damageMultiplier = 1.0): void
    {
        $this->rareEncounter = $value;
        $this->rareDamageMultiplier = $value ? max(1.0, min(3.0, $damageMultiplier)) : 1.0;
        if ($value) {
            $this->persistenceRequired = true;
        }
    }

    public function isRareEncounter(): bool
    {
        return $this->rareEncounter;
    }

    public function setRareArchetype(string $archetype): void
    {
        $archetype = strtolower(trim($archetype));
        $this->rareArchetype = preg_match('/^[a-z0-9_-]{1,32}$/', $archetype) === 1 ? $archetype : 'legacy';
    }

    public function getRareArchetype(): string
    {
        return $this->rareArchetype;
    }

    public function getRareDamageMultiplier(): float
    {
        return $this->rareDamageMultiplier;
    }

    /** @param list<string> $abilities */
    public function setRareAbilities(array $abilities): void
    {
        $this->rareAbilities = self::filterRareAbilities($abilities);
    }

    /** @return list<string> */
    public function getRareAbilities(): array
    {
        return $this->rareAbilities;
    }

    public function applyRareAbilitiesAfterMeleeHit(Living $target, EntityDamageByEntityEvent $event): void
    {
        if (!$this->rareEncounter || $this->rareAbilities === [] || $this->rareAbilityCooldownTicks > 0 ||
            $event->getDamager() !== $this || $event->getEntity() !== $target ||
            $event->getCause() !== EntityDamageEvent::CAUSE_ENTITY_ATTACK || $event->isCancelled()) {
            return;
        }
        $this->rareAbilityCooldownTicks = 60;
        foreach ($this->rareAbilities as $ability) {
            if ($ability === 'poison' && $target instanceof Player) {
                $target->getEffects()->add(new \pocketmine\entity\effect\EffectInstance(\pocketmine\entity\effect\VanillaEffects::POISON(), 80, 0));
            } elseif ($ability === 'wither' && $target instanceof Player) {
                $target->getEffects()->add(new \pocketmine\entity\effect\EffectInstance(\pocketmine\entity\effect\VanillaEffects::WITHER(), 80, 0));
            } elseif ($ability === 'heavy_strike') {
                $dx = $target->getLocation()->x - $this->getLocation()->x;
                $dz = $target->getLocation()->z - $this->getLocation()->z;
                $length = sqrt($dx * $dx + $dz * $dz);
                if ($length > 0.0) {
                    $target->addMotion($dx / $length * 0.45, 0.2, $dz / $length * 0.45);
                }
            } elseif ($ability === 'life_drain') {
                $healing = max(1.0, min(6.0, $this->getMaxHealth() * 0.08));
                $this->setHealth(min($this->getMaxHealth(), $this->getHealth() + $healing));
            }
        }
    }

    /** @param array<mixed> $abilities @return list<string> */
    private static function filterRareAbilities(array $abilities): array
    {
        $allowed = ['poison', 'wither', 'heavy_strike', 'life_drain'];
        $filtered = [];
        foreach ($abilities as $ability) {
            if (is_string($ability) && in_array($ability, $allowed, true) && !in_array($ability, $filtered, true)) {
                $filtered[] = $ability;
            }
        }
        return $filtered;
    }

    /** @param array{item: string, amount: int, chance: float}|null $drop */
    public function setRareBonusDrop(?array $drop): void
    {
        if ($drop === null || !isset($drop['item']) || trim($drop['item']) === '') {
            $this->rareBonusDrop = null;
            return;
        }
        $this->rareBonusDrop = [
            'item' => trim($drop['item']),
            'amount' => max(1, min(64, (int)($drop['amount'] ?? 1))),
            'chance' => max(0.0, min(1.0, (float)($drop['chance'] ?? 0.0))),
        ];
    }

    /** @return array{item: string, amount: int, chance: float}|null */
    public function getRareBonusDrop(): ?array
    {
        return $this->rareBonusDrop;
    }

    public function onInteract(Player $player, Vector3 $clickPos): bool
    {
        $this->setPersistenceRequired(true);
        return parent::onInteract($player, $clickPos);
    }

    public function isFlying(): bool
    {
        return false;
    }
    public function isAquatic(): bool
    {
        return false;
    }

    public function isInsideOfWater(): bool
    {
        $block = $this->getWorld()->getBlock($this->location);
        if ($block instanceof \pocketmine\block\Water) return true;
        $eyeBlock = $this->getWorld()->getBlock($this->location->add(0, $this->getEyeHeight(), 0));
        return $eyeBlock instanceof \pocketmine\block\Water;
    }

    public function canBreathe(): bool
    {
        if ($this->isAquatic()) {
            return $this->isInsideOfWater() || $this->isUnderwater();
        }
        return parent::canBreathe();
    }

    public function isSwimming(): bool
    {
        return $this->isAquatic() && $this->isInsideOfWater();
    }

    public function getInitialGravity(): float
    {
        return $this->isFlying() ? 0.0 : parent::getInitialGravity();
    }

    protected function getInitialSizeInfo(): EntitySizeInfo
    {
        return new EntitySizeInfo(1.8, 0.6);
    }

    public function isUndead(): bool
    {
        return false;
    }

    public function getName(): string
    {
        $path = explode('\\', static::class);
        return array_pop($path);
    }

    public function isSafePosition(Vector3 $pos): bool {
        if ($this->isFlying() || $this->isSwimming()) {
            return !$this->getWorld()->getBlock($pos)->isSolid();
        }
        
        $checkPos = $pos->add(0, 0.5, 0);
        $blockAt = $this->getWorld()->getBlock($checkPos);
        if ($blockAt->isSolid()) {
            return false;
        }

        for ($i = 1; $i <= 3; $i++) {
            if ($this->getWorld()->getBlock($checkPos->subtract(0, $i, 0))->isSolid()) {
                return true;
            }
        }
        return false;
    }

    private bool $hasPlayerNearby = true;

    public function onUpdate(int $currentTick): bool
    {
        if ($this->rareAbilityCooldownTicks > 0) {
            --$this->rareAbilityCooldownTicks;
        }
        if ($this->isSwimming()) {
            $this->gravity = 0.0;
        } else {
            $this->gravity = $this->isFlying() ? 0.0 : $this->getInitialGravity();
        }

        $hasUpdate = parent::onUpdate($currentTick);

        if (!$this->isAlive() || $this->isClosed()) {
            return $hasUpdate;
        }

        if (($currentTick + $this->tickOffset) % $this->getAIUpdateInterval() === 0) {
            $this->hasPlayerNearby = false;
            foreach ($this->getWorld()->getPlayers() as $player) {
                if ($this->location->distanceSquared($player->getLocation()) <= 2304) {
                    $this->hasPlayerNearby = true;
                    break;
                }
            }

            $isLeashed = \BeeAZ\AZVanillaMobs\listener\LeashListener::getLeashHolder($this) !== null;

            if ($this->hasPlayerNearby && !$isLeashed) {
                $this->calculateAI();
                if ($this->targetPosition !== null && !$this->isSafePosition($this->targetPosition)) {
                    $this->targetPosition = null;
                }
            } elseif (!$isLeashed) {
                $this->targetPosition = null;
                $this->motion->x = 0;
                $this->motion->z = 0;
            }
            $hasUpdate = true;

            if ($this->hasPlayerNearby && $this->isUndead() && $this->getWorld()->getTimeOfDay() < \pocketmine\world\World::TIME_NIGHT) {
                if (!\BeeAZ\AZVanillaMobs\listener\EventListener::isWorldRaining($this->getWorld())) {
                    $x = $this->location->getFloorX();
                    $z = $this->location->getFloorZ();
                    if ($this->getWorld()->isChunkGenerated($x >> 4, $z >> 4) && $this->getWorld()->getHighestBlockAt($x, $z) <= $this->location->getFloorY()) {
                        $helmet = $this->getArmorInventory() !== null ? $this->getArmorInventory()->getHelmet() : null;
                        if ($helmet === null || $helmet->isNull()) {
                            $this->setOnFire(8);
                        }
                    }
                }
            }
        }

        if ($this->hasPlayerNearby) {
            if ($this->targetEntity !== null && $this->targetEntity->isAlive() && !$this->targetEntity->isClosed()) {
                if ($this->targetPosition !== null) {
                    if (!$this->isFlying() && !$this->isSwimming()) {
                        $this->targetPosition = clone $this->targetEntity->getLocation();
                    }
                }
            }

            if ($this->targetPosition !== null) {
                $this->moveTowardsTarget();
                $hasUpdate = true;
            }
        }

        $holderPos = \BeeAZ\AZVanillaMobs\listener\LeashListener::getLeashHolder($this);
        if ($holderPos !== null) {
            $this->targetPosition = null;
            $dist = $this->location->distance($holderPos);
            if ($dist > 5.0) {
                $dir = $holderPos->subtractVector($this->location);
                $motionY = $this->motion->y;
                if ($dir->y > 0) {
                    $motionY = $dir->y / max($dist, 1.0) * 0.4;
                }
                $dir->y = 0;
                if ($dir->lengthSquared() > 0) {
                    $dir = $dir->normalize();
                }
                $speed = min(0.45, $dist * 0.06);
                $this->setMotion(new Vector3($dir->x * $speed, $motionY, $dir->z * $speed));
                if ($this->isCollidedHorizontally) {
                    $this->motion->y = max($this->motion->y, 0.42);
                }
                $yaw = rad2deg(atan2($dir->z, $dir->x)) - 90;
                $this->setRotation($yaw, 0);
                $hasUpdate = true;
            } elseif ($dist > 2.0) {
                $dir = $holderPos->subtractVector($this->location);
                $dir->y = 0;
                if ($dir->lengthSquared() > 0) {
                    $dir = $dir->normalize();
                }
                $speed = $this->getMovementSpeed();
                $this->setMotion(new Vector3($dir->x * $speed, $this->motion->y, $dir->z * $speed));
                if ($this->isCollidedHorizontally && $this->onGround) {
                    $this->motion->y = $this->getJumpVelocity();
                }
                $yaw = rad2deg(atan2($dir->z, $dir->x)) - 90;
                $this->setRotation($yaw, 0);
                $hasUpdate = true;
            }
        }

        return $hasUpdate;
    }

    protected function calculateAI(): void {}

    protected function getAIUpdateInterval(): int
    {
        return 10;
    }

    protected function moveTowardsTarget(): void
    {
        if ($this->targetPosition === null) return;

        $x = $this->targetPosition->x - $this->location->x;
        $y = $this->targetPosition->y - $this->location->y;
        $z = $this->targetPosition->z - $this->location->z;

        if ($this->isFlying() || $this->isSwimming()) {
            if ($this->isCollidedHorizontally) {
                $this->targetPosition = null;
                $this->motion->x = 0;
                $this->motion->z = 0;
                return;
            }
            $distanceSq = $x * $x + $y * $y + $z * $z;
            if ($distanceSq < 1.5) {
                $this->targetPosition = null;
                $this->motion->x = 0;
                $this->motion->y = 0;
                $this->motion->z = 0;
                return;
            }

            $speed = $this->getMovementSpeed();
            $distance = sqrt($distanceSq);
            $this->motion->x = ($x / $distance) * $speed;
            $this->motion->y = ($y / $distance) * $speed;
            $this->motion->z = ($z / $distance) * $speed;

            $yaw = rad2deg(atan2($z, $x)) - 90;
            $pitch = -rad2deg(atan2($y, sqrt($x * $x + $z * $z)));
            $this->setRotation($yaw, $pitch);
            return;
        }

        $distanceSq = $x * $x + $z * $z;
        if ($distanceSq < 1.0 || $distanceSq > 2500) {
            $this->targetPosition = null;
            $this->motion->x = 0;
            $this->motion->z = 0;
            return;
        }

        $angle = atan2($z, $x);
        $speed = $this->getMovementSpeed();

        $this->motion->x = cos($angle) * $speed;
        $this->motion->z = sin($angle) * $speed;

        $this->setRotation(rad2deg($angle) - 90, 0);

        if ($this->isCollidedHorizontally && $this->onGround) {
            $direction = $this->getDirectionVector();
            $horizontalDir = new Vector3($direction->x, 0, $direction->z);
            if ($horizontalDir->lengthSquared() > 0) {
                $horizontalDir = $horizontalDir->normalize();
            }
            $width = $this->size !== null ? $this->size->getWidth() : 0.6;
            $offsetDist = ($width / 2.0) + 0.35;
            $frontPos = new Vector3($this->location->x + $horizontalDir->x * $offsetDist, $this->location->y + 0.5, $this->location->z + $horizontalDir->z * $offsetDist);
            $frontBlock = $this->getWorld()->getBlock($frontPos);
            $frontBlockUpper = $this->getWorld()->getBlock($frontPos->add(0, 1, 0));
            if ($frontBlock->isSolid() || $frontBlockUpper->isSolid()) {
                $this->motion->y = $this->getJumpVelocity();
                $this->motion->x *= 1.5; 
                $this->motion->z *= 1.5;
            }
        }
    }

    public function getJumpVelocity(): float
    {
        return 0.52;
    }

    public function getMovementSpeed(): float {
        return 0.23;
    }

    public function getXpDropAmount(): int
    {
        return 0;
    }

    protected function syncNetworkData(\pocketmine\network\mcpe\protocol\types\entity\EntityMetadataCollection $properties) : void
    {
        parent::syncNetworkData($properties);

        $holderId = -1;
        $entityId = $this->getId();
        if (isset(\BeeAZ\AZVanillaMobs\listener\LeashListener::$leashedEntities[$entityId])) {
            $holderId = \BeeAZ\AZVanillaMobs\listener\LeashListener::$leashedEntities[$entityId];
        } elseif (isset(\BeeAZ\AZVanillaMobs\listener\LeashListener::$fenceLeashedEntities[$entityId])) {
            $holderId = \BeeAZ\AZVanillaMobs\listener\LeashListener::$fenceLeashedEntities[$entityId]['knotId'];
        } elseif (isset(\BeeAZ\AZVanillaMobs\listener\LeashListener::$entityLeashedEntities[$entityId])) {
            $holderId = \BeeAZ\AZVanillaMobs\listener\LeashListener::$entityLeashedEntities[$entityId];
        }

        if ($holderId !== -1) {
            $properties->setGenericFlag(\pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags::LEASHED, true);
            $properties->setLong(\pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties::LEAD_HOLDER_EID, $holderId);
        } else {
            $properties->setGenericFlag(\pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags::LEASHED, false);
            $properties->setLong(\pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties::LEAD_HOLDER_EID, -1);
        }
    }
}

