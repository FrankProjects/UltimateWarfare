<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Entity;

/**
 * After a lost battle, fleets from the same source region can't attack the target region again for a while
 */
class AttackCooldown
{
    private int $id;
    private World $world;
    private WorldRegion $worldRegion;
    private WorldRegion $targetWorldRegion;
    private int $cooldownUntil;

    public static function create(
        WorldRegion $worldRegion,
        WorldRegion $targetWorldRegion,
        int $cooldownUntil
    ): self {
        $cooldown = new self();
        $cooldown->world = $worldRegion->getWorld();
        $cooldown->worldRegion = $worldRegion;
        $cooldown->targetWorldRegion = $targetWorldRegion;
        $cooldown->cooldownUntil = $cooldownUntil;

        return $cooldown;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getWorld(): World
    {
        return $this->world;
    }

    public function getWorldRegion(): WorldRegion
    {
        return $this->worldRegion;
    }

    public function getTargetWorldRegion(): WorldRegion
    {
        return $this->targetWorldRegion;
    }

    public function getCooldownUntil(): int
    {
        return $this->cooldownUntil;
    }

    public function setCooldownUntil(int $cooldownUntil): void
    {
        $this->cooldownUntil = $cooldownUntil;
    }
}
