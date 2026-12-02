<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity\overworld;

use BeeAZ\AZVanillaMobs\entity\DefensiveAnimal;

class Mooshroom extends DefensiveAnimal
{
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
}
