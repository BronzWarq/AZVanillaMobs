<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity\overworld;

use BeeAZ\AZVanillaMobs\entity\DefensiveAnimal;
use pocketmine\item\Item;

class PolarBear extends DefensiveAnimal
{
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
        return false;
    }
}
