<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Repository;

use FrankProjects\UltimateWarfare\Entity\AttackCooldown;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;

interface AttackCooldownRepository
{
    /**
     * The cooldown may have expired: there is one per source and target region, which the next lost battle reuses
     */
    public function findByWorldRegions(WorldRegion $worldRegion, WorldRegion $targetWorldRegion): ?AttackCooldown;

    /**
     * @return array<int, int> Timestamps until which the player's fleets can't attack, keyed by fleet id
     */
    public function findActiveTimestampsByPlayer(Player $player): array;

    public function save(AttackCooldown $attackCooldown): void;

    public function removeForWorld(World $world): void;
}
