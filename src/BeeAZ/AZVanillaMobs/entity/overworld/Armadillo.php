<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity\overworld;

use BeeAZ\AZVanillaMobs\entity\DefensiveAnimal;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataCollection;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

class Armadillo extends DefensiveAnimal
{
    private int $curlTicks = 0;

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

    protected function initEntity(CompoundTag $nbt): void
    {
        parent::initEntity($nbt);
        $this->curlTicks = max(0, $nbt->getInt('AZCurlTicks', 0));
        $this->syncCurlFlags($this->curlTicks > 0);
    }

    public function saveNBT(): CompoundTag
    {
        return parent::saveNBT()->setInt('AZCurlTicks', $this->curlTicks);
    }

    protected function syncNetworkData(EntityMetadataCollection $properties): void
    {
        parent::syncNetworkData($properties);
        $properties->setGenericFlag(EntityMetadataFlags::ROLLING, $this->curlTicks > 0);
        $properties->setGenericFlag(EntityMetadataFlags::SCARED, $this->curlTicks > 0);
    }

    public function attack(EntityDamageEvent $source): void
    {
        if (!$source->isCancelled() && $source instanceof EntityDamageByEntityEvent) {
            $source->setBaseDamage(max(0.0, $source->getBaseDamage() * 0.3));
            $this->startCurling(100);
        }
        parent::attack($source);
    }

    public function onUpdate(int $currentTick): bool
    {
        if ($this->curlTicks > 0) {
            --$this->curlTicks;
            if ($this->curlTicks === 0) {
                $this->syncCurlFlags(false);
            }
        }
        return parent::onUpdate($currentTick);
    }

    protected function canRetaliateAgainst(\pocketmine\player\Player $attacker): bool
    {
        return $this->curlTicks <= 0 && parent::canRetaliateAgainst($attacker);
    }

    protected function calculateAI(): void
    {
        if ($this->curlTicks > 0) {
            $this->targetEntity = null;
            $this->targetPosition = null;
            $this->motion->x = 0.0;
            $this->motion->z = 0.0;
            return;
        }

        foreach ($this->getWorld()->getPlayers() as $player) {
            if ($this->canRetaliateAgainst($player) && $this->getPosition()->distanceSquared($player->getPosition()) <= 12.25) {
                $this->startCurling(60);
                $this->targetEntity = null;
                $this->targetPosition = null;
                $this->motion->x = 0.0;
                $this->motion->z = 0.0;
                return;
            }
        }
        parent::calculateAI();
    }

    private function startCurling(int $ticks): void
    {
        $this->curlTicks = max($this->curlTicks, $ticks);
        $this->syncCurlFlags(true);
    }

    private function syncCurlFlags(bool $curling): void
    {
        $this->getNetworkProperties()->setGenericFlag(EntityMetadataFlags::ROLLING, $curling);
        $this->getNetworkProperties()->setGenericFlag(EntityMetadataFlags::SCARED, $curling);
    }

    public function isBreedingItem(Item $item): bool
    {
        $spiderEye = StringToItemParser::getInstance()->parse('spider_eye');
        return $spiderEye !== null && $item->equals($spiderEye, false, false);
    }
}
