<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity\overworld;

use BeeAZ\AZVanillaMobs\entity\Animal;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;

class Sniffer extends Animal {
    public static function getNetworkTypeId(): string {
        return "minecraft:sniffer";
    }

    public function isBreedingItem(Item $item): bool {
        $seeds = StringToItemParser::getInstance()->parse('torchflower_seeds');
        return $seeds !== null && $item->equals($seeds, false, false);
    }
}
