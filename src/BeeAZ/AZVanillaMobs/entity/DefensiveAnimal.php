<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\entity;

use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\projectile\Projectile;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;
use pocketmine\network\mcpe\protocol\AnimatePacket;

/** Neutral wildlife that fights back only after a player attacks it. */
abstract class DefensiveAnimal extends Animal
{
    protected const PROTECTS_YOUNG = false;
    protected const MOB_NAME = '';
    protected const MAX_HEALTH = 20;
    protected const ATTACK_DAMAGE = 3.5;
    protected const MOVEMENT_SPEED = 0.23;
    protected const HEIGHT = 1.0;
    protected const WIDTH = 0.6;
    protected const FLYING = false;

    private int $retaliationTicks = 0;
    private int $retaliationAttackCooldownTicks = 0;

    public function getDefaultMaxHealth(): int
    {
        return static::MAX_HEALTH;
    }

    public function getAttackDamage(): float
    {
        return $this->configuredAttackDamage(static::MOB_NAME, static::ATTACK_DAMAGE);
    }

    public function getMovementSpeed(): float
    {
        return static::MOVEMENT_SPEED;
    }

    public function isFlying(): bool
    {
        return static::FLYING;
    }

    protected function getInitialSizeInfo(): EntitySizeInfo
    {
        return new EntitySizeInfo(static::HEIGHT, static::WIDTH);
    }

    protected function canRetaliateAgainst(Player $attacker): bool
    {
        return $this->age >= 0 && !$attacker->isCreative() && !$attacker->isSpectator();
    }

    /** Adults defend nearby young of their own species from approaching players. */
    protected function findThreatToYoung(): ?Player
    {
        if (!static::PROTECTS_YOUNG || $this->age < 0) {
            return null;
        }
        foreach ($this->getWorld()->getNearbyEntities($this->getBoundingBox()->expandedCopy(16, 8, 16)) as $entity) {
            if ($entity === $this || !($entity instanceof self) || get_class($entity) !== static::class || $entity->age >= 0) {
                continue;
            }
            foreach ($this->getWorld()->getPlayers() as $player) {
                if ($this->canRetaliateAgainst($player) && $entity->getPosition()->distanceSquared($player->getPosition()) <= 49) {
                    return $player;
                }
            }
        }
        return null;
    }

    public function attack(EntityDamageEvent $source): void
    {
        parent::attack($source);
        if ($source->isCancelled() || !$this->isAlive() || !($source instanceof EntityDamageByEntityEvent)) {
            return;
        }

        $damager = $source->getDamager();
        if ($damager instanceof Projectile) {
            $damager = $damager->getOwningEntity();
        }
        if (!($damager instanceof Player) || !$this->canRetaliateAgainst($damager)) {
            return;
        }

        $this->targetEntity = $damager;
        $this->targetPosition = clone $damager->getLocation();
        $this->retaliationTicks = 200;
    }

    protected function calculateAI(): void
    {
        $youngThreat = $this->findThreatToYoung();
        if ($youngThreat !== null) {
            $this->targetEntity = $youngThreat;
            $this->retaliationTicks = max($this->retaliationTicks, 160);
        }

        $target = $this->targetEntity;
        if ($target instanceof Player && (!$target->isOnline() || !$target->isAlive() || $target->isClosed() || $target->getWorld() !== $this->getWorld())) {
            $this->targetEntity = null;
            $this->retaliationTicks = 0;
        }

        $this->retaliationAttackCooldownTicks = max(0, $this->retaliationAttackCooldownTicks - $this->getAIUpdateInterval());

        $target = $this->targetEntity;
        if ($this->retaliationTicks > 0 && $target instanceof Player && $target->isAlive() && !$target->isClosed()
            && $this->canRetaliateAgainst($target)) {
            $this->retaliationTicks = max(0, $this->retaliationTicks - $this->getAIUpdateInterval());
            $this->targetPosition = clone $target->getLocation();

            if ($this->location->distanceSquared($target->getLocation()) < 2.5 && $this->retaliationAttackCooldownTicks === 0) {
                $event = new EntityDamageByEntityEvent($this, $target, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $this->getAttackDamage());
                $target->attack($event);
                $this->applyRareAbilitiesAfterMeleeHit($target, $event);

                $packet = new AnimatePacket();
                $packet->action = AnimatePacket::ACTION_SWING_ARM;
                $packet->actorRuntimeId = $this->getId();
                $this->getWorld()->broadcastPacketToViewers($this->getLocation(), $packet);

                $this->retaliationAttackCooldownTicks = 20;
            }
            return;
        }

        $this->retaliationTicks = 0;
        $this->targetEntity = null;
        parent::calculateAI();
    }
}
