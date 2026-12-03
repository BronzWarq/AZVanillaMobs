<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity\overworld;

use BeeAZ\AZVanillaMobs\entity\DefensiveAnimal;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataCollection;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\world\sound\PopSound;

class Mooshroom extends DefensiveAnimal
{
    private bool $isSheared = false;
    private int $variant = 0;

    protected const MOB_NAME = 'mooshroom';
    protected const MAX_HEALTH = 24;
    protected const ATTACK_DAMAGE = 4.0;
    protected const MOVEMENT_SPEED = 0.22;
    protected const HEIGHT = 1.4;
    protected const WIDTH = 0.9;

    public static function getNetworkTypeId(): string
    {
        return 'minecraft:mooshroom';
    }

    public function isBreedingItem(Item $item): bool
    {
        return $item->equals(VanillaItems::WHEAT(), false, false);
    }

    protected function initEntity(CompoundTag $nbt): void
    {
        parent::initEntity($nbt);
        $this->isSheared = $nbt->getByte('AZSheared', 0) === 1;
        $this->variant = max(0, min(1, $nbt->getInt('AZMooshroomVariant', mt_rand(0, 1))));
        $this->syncMooshroomProperties();
    }

    public function saveNBT(): CompoundTag
    {
        return parent::saveNBT()
            ->setByte('AZSheared', $this->isSheared ? 1 : 0)
            ->setInt('AZMooshroomVariant', $this->variant);
    }

    protected function syncNetworkData(EntityMetadataCollection $properties): void
    {
        parent::syncNetworkData($properties);
        $properties->setGenericFlag(EntityMetadataFlags::SHEARED, $this->isSheared);
        $properties->setInt(EntityMetadataProperties::VARIANT, $this->variant);
    }

    public function onInteract(Player $player, Vector3 $clickPos): bool
    {
        $this->setPersistenceRequired(true);
        $item = $player->getInventory()->getItemInHand();
        if ($this->age >= 0 && $item->equals(VanillaItems::SHEARS(), false, false) && !$this->isSheared) {
            $this->isSheared = true;
            $this->syncMooshroomProperties();
            $mushrooms = ($this->variant === 1 ? VanillaBlocks::BROWN_MUSHROOM() : VanillaBlocks::RED_MUSHROOM())->asItem();
            $mushrooms->setCount(mt_rand(4, 5));
            $this->getWorld()->dropItem($this->getLocation(), $mushrooms);
            $this->damageTool($player, $item);
            $this->getWorld()->addSound($this->getLocation(), new PopSound());
            return true;
        }

        if ($this->age >= 0 && !$this->isSheared && $item->equals(VanillaItems::BUCKET(), false, false)) {
            $this->consumeAndGive($player, $item, VanillaItems::MILK_BUCKET());
            return true;
        }

        if ($this->age >= 0 && !$this->isSheared && $item->equals(VanillaItems::BOWL(), false, false)) {
            $this->consumeAndGive($player, $item, VanillaItems::MUSHROOM_STEW());
            return true;
        }

        return parent::onInteract($player, $clickPos);
    }

    private function syncMooshroomProperties(): void
    {
        $properties = $this->getNetworkProperties();
        $properties->setGenericFlag(EntityMetadataFlags::SHEARED, $this->isSheared);
        $properties->setInt(EntityMetadataProperties::VARIANT, $this->variant);
    }

    private function consumeAndGive(Player $player, Item $heldItem, Item $result): void
    {
        if (!$player->isCreative()) {
            $heldItem->pop();
            $player->getInventory()->setItemInHand($heldItem);
        }
        foreach ($player->getInventory()->addItem($result) as $leftover) {
            $this->getWorld()->dropItem($this->getLocation(), $leftover);
        }
    }

    private function damageTool(Player $player, Item $tool): void
    {
        if ($player->isCreative()) {
            return;
        }
        $tool->setDamage($tool->getDamage() + 1);
        $player->getInventory()->setItemInHand($tool->getDamage() >= $tool->getMaxDamage() ? VanillaItems::AIR() : $tool);
    }
}
