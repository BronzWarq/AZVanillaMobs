<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity;

use pocketmine\player\Player;
use pocketmine\math\Vector3;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\world\particle\HeartParticle;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataCollection;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;

abstract class Animal extends BaseMob
{
    public int $inLoveTicks = 0;
    public int $age = 0;
    public int $panicTicks = 0;

    public function __construct(\pocketmine\entity\Location $location, ?\pocketmine\nbt\tag\CompoundTag $nbt = null)
    {
        parent::__construct($location, $nbt);
        if ($nbt !== null) {
            $this->inLoveTicks = $nbt->getInt("InLove", 0);
            $this->age = $nbt->getInt("Age", 0);
        } else {
            $this->inLoveTicks = 0;
            $this->age = 0;
        }
        $this->panicTicks = 0;
        $this->setAge($this->age);
    }

    public function saveNBT(): CompoundTag
    {
        return parent::saveNBT()
            ->setInt('Age', $this->age)
            ->setInt('InLove', $this->inLoveTicks);
    }

    /** Updates the saved animal age and the client-side baby state. */
    public function setAge(int $age): void
    {
        $this->age = max(-24000, min(6000, $age));
        $isBaby = $this->age < 0;
        $this->setScale($isBaby ? 0.5 : 1.0);
        $this->getNetworkProperties()->setGenericFlag(EntityMetadataFlags::BABY, $isBaby);
        $this->getNetworkProperties()->setShort(EntityMetadataProperties::ENTITY_AGE, $this->age);
    }

    protected function syncNetworkData(EntityMetadataCollection $properties): void
    {
        parent::syncNetworkData($properties);
        $properties->setGenericFlag(EntityMetadataFlags::BABY, $this->age < 0);
        $properties->setShort(EntityMetadataProperties::ENTITY_AGE, $this->age);
    }

    protected function getBreedingItem(): Item
    {
        return VanillaItems::WHEAT();
    }

    public function isBreedingItem(Item $item): bool
    {
        return false;
    }

    public function onUpdate(int $currentTick): bool
    {
        if ($this->inLoveTicks > 0) $this->inLoveTicks--;
        if ($this->panicTicks > 0) $this->panicTicks--;
        if ($this->age < 0) {
            $this->age++;
            if ($this->age >= 0) {
                $this->setAge(0);
            }
        } elseif ($this->age > 0) {
            $this->age--;
        }
        return parent::onUpdate($currentTick);
    }

    protected function getAIUpdateInterval(): int {
        $tps = \pocketmine\Server::getInstance()->getTicksPerSecond();
        
        if ($tps < 12) {
            return 30;
        } elseif ($tps < 15) {
            return 20;
        }
        
        return 10;
    }

    public function attack(\pocketmine\event\entity\EntityDamageEvent $source): void
    {
        parent::attack($source);
        if (!$source->isCancelled()) {
            $this->panicTicks = 100;
            if ($this->isFlying()) {
                $this->targetPosition = clone $this->location->add(mt_rand(-10, 10), mt_rand(-2, 4), mt_rand(-10, 10));
            } else {
                $this->targetPosition = clone $this->location->add(mt_rand(-8, 8), 0, mt_rand(-8, 8));
            }
        }
    }

    public function onInteract(Player $player, Vector3 $clickPos): bool
    {
        $this->setPersistenceRequired(true);
        $item = $player->getInventory()->getItemInHand();

        $bucketId = match (static::class) {
            \BeeAZ\AZVanillaMobs\entity\overworld\Cod::class => 'cod_bucket',
            \BeeAZ\AZVanillaMobs\entity\overworld\Salmon::class => 'salmon_bucket',
            \BeeAZ\AZVanillaMobs\entity\overworld\Pufferfish::class => 'pufferfish_bucket',
            \BeeAZ\AZVanillaMobs\entity\overworld\TropicalFish::class => 'tropical_fish_bucket',
            \BeeAZ\AZVanillaMobs\entity\overworld\Axolotl::class => 'axolotl_bucket',
            \BeeAZ\AZVanillaMobs\entity\overworld\Tadpole::class => 'tadpole_bucket',
            default => null,
        };
        if ($bucketId !== null && $item->equals(\pocketmine\item\VanillaItems::WATER_BUCKET())) {
            $filledBucket = \pocketmine\item\StringToItemParser::getInstance()->parse($bucketId);
            if ($filledBucket !== null) {
                if (!$player->isCreative()) {
                    $item->pop();
                    $player->getInventory()->setItemInHand($item);
                    foreach ($player->getInventory()->addItem($filledBucket) as $leftover) {
                        $this->getWorld()->dropItem($this->getLocation(), $leftover);
                    }
                }
                $this->close();
                return true;
            }
        }

        if ($this->age === 0 && $this->inLoveTicks <= 0 && $this->isBreedingItem($item)) {
            $this->inLoveTicks = 600;
            if (!$player->isCreative()) {
                $item->pop();
                $player->getInventory()->setItemInHand($item);
            }
            $this->getWorld()->addParticle($this->getLocation()->add(0, $this->getEyeHeight() + 0.5, 0), new HeartParticle(2));
            return true;
        }

        if ($this->age < 0 && $this->isBreedingItem($item)) {

            $this->setAge(min(0, $this->age + max(1, (int)abs($this->age * 0.1))));

            if (!$player->isCreative()) {
                $item->pop();
                $player->getInventory()->setItemInHand($item);
            }

            $this->getWorld()->addParticle($this->getLocation()->add(0, $this->getEyeHeight() + 0.5, 0), new HeartParticle(2));
            return true;
        }

        return parent::onInteract($player, $clickPos);
    }

    protected function calculateAI(): void
    {

        if ($this->isSwimming()) {
            if ($this->targetPosition === null || mt_rand(1, 100) <= 15) {
                $foundWater = [];
                for ($x = -6; $x <= 6; $x++) {
                    for ($y = -3; $y <= 3; $y++) {
                        for ($z = -6; $z <= 6; $z++) {
                            $pos = $this->location->add($x, $y, $z);
                            if ($this->getWorld()->getBlock($pos) instanceof \pocketmine\block\Water) {
                                $foundWater[] = $pos;
                            }
                        }
                    }
                }
                if (!empty($foundWater)) {
                    $this->targetPosition = $foundWater[array_rand($foundWater)];
                }
            }
            return;
        }

        if ($this->isAquatic() && !$this->isSwimming()) {
            if ($this->targetPosition === null || mt_rand(1, 100) <= 20) {
                $foundWater = null;
                for ($x = -5; $x <= 5; $x++) {
                    for ($y = -2; $y <= 2; $y++) {
                        for ($z = -5; $z <= 5; $z++) {
                            $pos = $this->location->add($x, $y, $z);
                            if ($this->getWorld()->getBlock($pos) instanceof \pocketmine\block\Water) {
                                $foundWater = $pos;
                                break 3;
                            }
                        }
                    }
                }
                if ($foundWater !== null) {
                    $this->targetPosition = $foundWater;
                } else {
                    $this->targetPosition = clone $this->location->add(mt_rand(-2, 2), 0, mt_rand(-2, 2));
                }
            }
            return;
        }

        if ($this->panicTicks > 0 || $this->isOnFire()) {
            if (mt_rand(1, 10) <= 3 || $this->targetPosition === null) {
                if ($this->isFlying()) {
                    $this->targetPosition = clone $this->location->add(mt_rand(-12, 12), mt_rand(-3, 5), mt_rand(-12, 12));
                } else {
                    $this->targetPosition = clone $this->location->add(mt_rand(-10, 10), 0, mt_rand(-10, 10));
                }
            }
            return;
        }

        if ($this->inLoveTicks > 0 && $this->age === 0) {

            foreach ($this->getWorld()->getNearbyEntities($this->getBoundingBox()->expandedCopy(8, 4, 8)) as $entity) {
                if ($entity !== $this && $entity instanceof self && get_class($entity) === static::class) {

                    if ($entity->inLoveTicks > 0 && $entity->age === 0) {
                        $this->targetPosition = $entity->getPosition();

                        if ($this->location->distanceSquared($entity->getLocation()) < 4) {
                            $classParts = explode('\\', static::class);
                            $mobId = strtolower((string)end($classParts));
                            $plugin = \pocketmine\Server::getInstance()->getPluginManager()->getPlugin('AZVanillaMobs');
                            if ($plugin instanceof \BeeAZ\AZVanillaMobs\Main && !$plugin->canBreedMobInWorld($this->getWorld(), $mobId)) {
                                return;
                            }

                            $this->inLoveTicks = 0;
                            $entity->inLoveTicks = 0;

                            $this->setAge(6000);
                            $entity->setAge(6000);

                            $class = static::class;

                            $baby = new $class(\pocketmine\entity\Location::fromObject($this->getPosition(), $this->getWorld()));
                            $baby->setAge(-24000);
                            $baby->spawnToAll();

                            $this->getWorld()->addParticle($this->getLocation()->add(0, 1, 0), new HeartParticle(2));
                        }
                        return;
                    }
                }
            }
        }

        $nearestDist = 100;
        $targetPlayer = null;

        foreach ($this->getWorld()->getPlayers() as $player) {
            $dist = $this->location->distanceSquared($player->getLocation());
            if ($dist < $nearestDist && $this->isBreedingItem($player->getInventory()->getItemInHand())) {
                $nearestDist = $dist;
                $targetPlayer = $player;
            }
        }

        if ($targetPlayer !== null) {
            $this->targetPosition = clone $targetPlayer->getLocation();
            return;
        }

        if ($this->targetPosition === null || mt_rand(1, 100) <= 20) {
            if (mt_rand(1, 100) <= 40) {
                if ($this->isFlying() || $this->isSwimming()) {
                    $randX = mt_rand(-8, 8);
                    $randZ = mt_rand(-8, 8);
                    $randY = mt_rand(-3, 3);
                    $newPos = $this->location->add($randX, $randY, $randZ);
                    if ($this->isSwimming()) {
                        if ($this->getWorld()->getBlock($newPos) instanceof \pocketmine\block\Water) {
                            $this->targetPosition = $newPos;
                        }
                    } else {
                        $chunkX = (int)floor($newPos->x) >> 4;
                        $chunkZ = (int)floor($newPos->z) >> 4;
                        if ($this->getWorld()->isChunkGenerated($chunkX, $chunkZ)) {
                            $highestBlockY = $this->getWorld()->getHighestBlockAt((int)floor($newPos->x), (int)floor($newPos->z));
                            if ($highestBlockY !== null) {
                                $targetY = max($highestBlockY + 1.5, min($highestBlockY + 8, $newPos->y));
                                $newPos->y = $targetY;
                            }
                            if (!$this->getWorld()->getBlock($newPos)->isSolid()) {
                                $this->targetPosition = $newPos;
                            }
                        }
                    }
                } else {
                    $this->targetPosition = clone $this->location->add(mt_rand(-6, 6), 0, mt_rand(-6, 6));
                }
            } else {
                $this->targetPosition = null;
            }
        }
    }

    public function getXpDropAmount(): int
    {
        return $this->age < 0 ? 0 : mt_rand(1, 3);
    }
}
