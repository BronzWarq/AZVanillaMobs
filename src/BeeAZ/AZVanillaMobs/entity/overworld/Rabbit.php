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

    protected function canRetaliateAgainst(\pocketmine\player\Player $attacker): bool
    {
        return false;
    }

    protected function calculateAI(): void
    {
        $nearestThreat = null;
        $nearestDistance = 64.0;
        foreach ($this->getWorld()->getPlayers() as $player) {
            if ($this->isBreedingItem($player->getInventory()->getItemInHand())) {
                continue;
            }
            $distance = $this->getPosition()->distanceSquared($player->getPosition());
            if ($distance < $nearestDistance) {
                $nearestDistance = $distance;
                $nearestThreat = $player;
            }
        }

        if ($nearestThreat !== null) {
            $dx = $this->location->x - $nearestThreat->getLocation()->x;
            $dz = $this->location->z - $nearestThreat->getLocation()->z;
            $length = sqrt($dx * $dx + $dz * $dz);
            if ($length < 0.001) {
                $angle = mt_rand(0, 35999) / 100;
                $dx = cos(deg2rad($angle));
                $dz = sin(deg2rad($angle));
            } else {
                $dx /= $length;
                $dz /= $length;
            }
            $this->targetPosition = clone $this->location->add($dx * 10, 0, $dz * 10);
            if ($this->isOnGround() && mt_rand(1, 100) <= 65) {
                $this->motion->y = max($this->motion->y, $this->getJumpVelocity());
            }
            return;
        }

        if ($this->isOnGround() && mt_rand(1, 100) <= 10) {
            $this->motion->y = max($this->motion->y, $this->getJumpVelocity());
        }
        parent::calculateAI();
    }
}
