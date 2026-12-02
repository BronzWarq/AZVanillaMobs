<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity\overworld;

use BeeAZ\AZVanillaMobs\entity\DefensiveAnimal;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;

class Armadillo extends DefensiveAnimal
{
    protected const MOB_NAME = 'armadillo';
    protected const MAX_HEALTH = 18;
    protected const ATTACK_DAMAGE = 3.5;
    protected const MOVEMENT_SPEED = 0.20;
    protected const HEIGHT = 0.6;
    protected const WIDTH = 0.6;

    public static function getNetworkTypeId(): string
    {
        return 'minecraft:armadillo';
    }

    public function isBreedingItem(Item $item): bool
    {
        $spiderEye = StringToItemParser::getInstance()->parse('spider_eye');
        return $spiderEye !== null && $item->equals($spiderEye, false, false);
    }
}
