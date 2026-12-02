<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity\overworld;

use BeeAZ\AZVanillaMobs\entity\DefensiveAnimal;
use pocketmine\item\Item;

class Parrot extends DefensiveAnimal
{
    protected const MOB_NAME = 'parrot';
    protected const MAX_HEALTH = 10;
    protected const ATTACK_DAMAGE = 3.5;
    protected const MOVEMENT_SPEED = 0.25;
    protected const HEIGHT = 0.9;
    protected const WIDTH = 0.5;
    protected const FLYING = true;

    public static function getNetworkTypeId(): string
    {
        return 'minecraft:parrot';
    }

    public function isBreedingItem(Item $item): bool
    {
        return false;
    }
}
