<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity\overworld;

use BeeAZ\AZVanillaMobs\entity\DefensiveAnimal;
use pocketmine\entity\Location;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataCollection;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\player\Player;
use pocketmine\world\particle\HeartParticle;
use pocketmine\world\particle\SmokeParticle;

class Parrot extends DefensiveAnimal
{
    protected const MOB_NAME = 'parrot';
    protected const MAX_HEALTH = 10;
    protected const ATTACK_DAMAGE = 3.5;
    protected const MOVEMENT_SPEED = 0.25;
    protected const HEIGHT = 0.9;
    protected const WIDTH = 0.5;
    protected const FLYING = true;

    private bool $isTamed = false;
    private bool $isSitting = false;
    private bool $isPerched = false;
    private string $ownerUuid = '';
    private int $variant = 0;

    public static function getNetworkTypeId(): string
    {
        return 'minecraft:parrot';
    }

    protected function initEntity(CompoundTag $nbt): void
    {
        parent::initEntity($nbt);
        $this->isTamed = $nbt->getByte('AZTamed', 0) === 1;
        $this->isSitting = $nbt->getByte('AZSitting', 0) === 1;
        $this->isPerched = $nbt->getByte('AZPerched', 0) === 1;
        $this->ownerUuid = $nbt->getString('AZOwnerUUID', '');
        $this->variant = max(0, min(4, $nbt->getInt('AZParrotVariant', mt_rand(0, 4))));
        if ($this->isTamed) {
            $this->setPersistenceRequired(true);
        }
        $this->syncParrotProperties();
    }

    public function saveNBT(): CompoundTag
    {
        return parent::saveNBT()
            ->setByte('AZTamed', $this->isTamed ? 1 : 0)
            ->setByte('AZSitting', $this->isSitting ? 1 : 0)
            ->setByte('AZPerched', $this->isPerched ? 1 : 0)
            ->setString('AZOwnerUUID', $this->ownerUuid)
            ->setInt('AZParrotVariant', $this->variant);
    }

    protected function syncNetworkData(EntityMetadataCollection $properties): void
    {
        parent::syncNetworkData($properties);
        $properties->setGenericFlag(EntityMetadataFlags::TAMED, $this->isTamed);
        $properties->setGenericFlag(EntityMetadataFlags::SITTING, $this->isSitting);
        $properties->setInt(EntityMetadataProperties::VARIANT, $this->variant);
        $owner = $this->getOwner();
        $properties->setLong(EntityMetadataProperties::OWNER_EID, $owner?->getId() ?? -1);
    }

    public function isBreedingItem(Item $item): bool
    {
        return $item->equals(VanillaItems::WHEAT_SEEDS(), false, false)
            || $item->equals(VanillaItems::PUMPKIN_SEEDS(), false, false)
            || $item->equals(VanillaItems::MELON_SEEDS(), false, false)
            || $item->equals(VanillaItems::BEETROOT_SEEDS(), false, false);
    }

    public function isTamed(): bool
    {
        return $this->isTamed;
    }

    public function setTamed(bool $tamed, ?Player $owner = null): void
    {
        $this->isTamed = $tamed;
        $this->ownerUuid = $tamed && $owner !== null ? $owner->getUniqueId()->toString() : '';
        if ($tamed) {
            $this->setPersistenceRequired(true);
        }
        $this->syncParrotProperties();
    }

    public function onInteract(Player $player, Vector3 $clickPos): bool
    {
        $this->setPersistenceRequired(true);
        $item = $player->getInventory()->getItemInHand();
        if (!$this->isTamed && $this->isBreedingItem($item)) {
            if (!$player->isCreative()) {
                $item->pop();
                $player->getInventory()->setItemInHand($item);
            }
            if (mt_rand(1, 3) === 1) {
                $this->setTamed(true, $player);
                $this->setSitting(false);
                $this->getWorld()->addParticle($this->getLocation()->add(0, 1, 0), new HeartParticle(2));
            } else {
                $this->getWorld()->addParticle($this->getLocation()->add(0, 1, 0), new SmokeParticle());
            }
            return true;
        }

        if ($this->isTamed && $this->isOwner($player) && $item->getTypeId() === VanillaItems::AIR()->getTypeId()) {
            $shouldSit = !$this->isSitting;
            $this->setPerched(false);
            $this->setSitting($shouldSit);
            return true;
        }
        return parent::onInteract($player, $clickPos);
    }

    public function setSitting(bool $sitting): void
    {
        $this->isSitting = $sitting;
        $this->isPerched = false;
        $this->getNetworkProperties()->setGenericFlag(EntityMetadataFlags::SITTING, $sitting);
        if ($sitting) {
            $this->targetPosition = null;
            $this->motion->x = 0.0;
            $this->motion->y = 0.0;
            $this->motion->z = 0.0;
        }
    }

    private function setPerched(bool $perched): void
    {
        if ($this->isPerched === $perched && $this->isSitting === $perched) {
            return;
        }
        $this->isPerched = $perched;
        $this->isSitting = $perched;
        $this->getNetworkProperties()->setGenericFlag(EntityMetadataFlags::SITTING, $this->isSitting);
        if ($perched) {
            $this->targetPosition = null;
            $this->motion->x = 0.0;
            $this->motion->y = 0.0;
            $this->motion->z = 0.0;
        }
    }

    protected function canRetaliateAgainst(Player $attacker): bool
    {
        return !($this->isTamed && $this->isOwner($attacker)) && parent::canRetaliateAgainst($attacker);
    }

    protected function calculateAI(): void
    {
        if ($this->isTamed) {
            $owner = $this->getOwner();
            if ($owner === null || $owner->getWorld() !== $this->getWorld() || $this->isSitting || $this->isPerched) {
                $this->targetPosition = null;
                $this->motion->x = 0.0;
                $this->motion->z = 0.0;
                return;
            }
            if ($this->getPosition()->distanceSquared($owner->getPosition()) > 4.0) {
                $this->targetPosition = clone $owner->getLocation();
            } else {
                $this->targetPosition = null;
            }
            return;
        }
        parent::calculateAI();
    }

    public function onUpdate(int $currentTick): bool
    {
        $updated = parent::onUpdate($currentTick);
        if (!$this->isAlive() || $this->isClosed() || !$this->isTamed) {
            return $updated;
        }

        $owner = $this->getOwner();
        if ($owner === null || $owner->getWorld() !== $this->getWorld()) {
            if ($this->isPerched) {
                $this->setPerched(false);
                $this->setSitting(true);
            }
            if ($currentTick % 40 === 0) {
                $this->syncOwnerNetworkProperties();
            }
            return $updated;
        }

        $distanceSquared = $this->getPosition()->distanceSquared($owner->getPosition());
        if ($owner->isSneaking() && $distanceSquared <= 6.25) {
            $this->setPerched(true);
        } elseif ($this->isPerched) {
            $this->setPerched(false);
        }

        if ($this->isPerched) {
            $ownerLocation = $owner->getLocation();
            $yaw = deg2rad($ownerLocation->yaw);
            $side = ($this->getId() % 2 === 0) ? 1.0 : -1.0;
            $offsetX = -sin($yaw) * 0.32 + cos($yaw) * 0.28 * $side;
            $offsetZ = cos($yaw) * 0.32 + sin($yaw) * 0.28 * $side;
            $shoulderPosition = new Vector3(
                $ownerLocation->x + $offsetX,
                $ownerLocation->y + 1.45,
                $ownerLocation->z + $offsetZ
            );
            $yawDelta = abs(fmod(($ownerLocation->yaw - $this->getLocation()->yaw + 540.0), 360.0) - 180.0);
            if ($this->getPosition()->distanceSquared($shoulderPosition) > 0.04 || $yawDelta > 8.0) {
                $this->teleport(new Location(
                    $shoulderPosition->x,
                    $shoulderPosition->y,
                    $shoulderPosition->z,
                    $this->getWorld(),
                    $ownerLocation->yaw,
                    $ownerLocation->pitch
                ));
            }
            $this->motion->x = 0.0;
            $this->motion->y = 0.0;
            $this->motion->z = 0.0;
        }
        if ($currentTick % 40 === 0) {
            $this->syncOwnerNetworkProperties();
        }
        return $updated;
    }

    public function getOwner(): ?Player
    {
        if ($this->ownerUuid === '') {
            return null;
        }
        try {
            return $this->getWorld()->getServer()->getPlayerByUUID(\ramsey\uuid\Uuid::fromString($this->ownerUuid));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private function isOwner(Player $player): bool
    {
        return $this->ownerUuid !== '' && $player->getUniqueId()->toString() === $this->ownerUuid;
    }

    private function syncParrotProperties(): void
    {
        $properties = $this->getNetworkProperties();
        $properties->setGenericFlag(EntityMetadataFlags::TAMED, $this->isTamed);
        $properties->setGenericFlag(EntityMetadataFlags::SITTING, $this->isSitting);
        $properties->setInt(EntityMetadataProperties::VARIANT, $this->variant);
        $this->syncOwnerNetworkProperties();
    }

    private function syncOwnerNetworkProperties(): void
    {
        $owner = $this->getOwner();
        $this->getNetworkProperties()->setLong(EntityMetadataProperties::OWNER_EID, $owner?->getId() ?? -1);
    }
}
