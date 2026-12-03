<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity\overworld;

use BeeAZ\AZVanillaMobs\entity\DefensiveAnimal;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;

class PolarBear extends DefensiveAnimal
{
    protected const PROTECTS_YOUNG = true;
    protected const MOB_NAME = 'polar_bear';
    protected const MAX_HEALTH = 36;
    protected const ATTACK_DAMAGE = 5.0;
    protected const MOVEMENT_SPEED = 0.25;
    protected const HEIGHT = 1.4;
    protected const WIDTH = 1.3;

    public static function getNetworkTypeId(): string
    {
        return 'minecraft:polar_bear';
    }

    public function isBreedingItem(Item $item): bool
    {
        return $item->equals(VanillaItems::RAW_FISH(), false, false)
            || $item->equals(VanillaItems::RAW_SALMON(), false, false)
            || $item->equals(VanillaItems::CLOWNFISH(), false, false)
            || $item->equals(VanillaItems::PUFFERFISH(), false, false);
    }
}
