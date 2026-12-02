<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity\overworld;

use BeeAZ\AZVanillaMobs\entity\DefensiveAnimal;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;

class Rabbit extends DefensiveAnimal
{
    protected const MOB_NAME = 'rabbit';
    protected const MAX_HEALTH = 12;
    protected const ATTACK_DAMAGE = 3.0;
    protected const MOVEMENT_SPEED = 0.30;
    protected const HEIGHT = 0.5;
    protected const WIDTH = 0.4;

    public static function getNetworkTypeId(): string
    {
        return 'minecraft:rabbit';
    }

    public function isBreedingItem(Item $item): bool
    {
        if ($item->equals(VanillaItems::CARROT(), false, false)) {
            return true;
        }
        foreach (['golden_carrot', 'dandelion'] as $name) {
            $food = StringToItemParser::getInstance()->parse($name);
            if ($food !== null && $item->equals($food, false, false)) {
                return true;
            }
        }
        return false;
    }
}
