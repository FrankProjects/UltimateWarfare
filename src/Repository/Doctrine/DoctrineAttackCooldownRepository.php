<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Repository\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use FrankProjects\UltimateWarfare\Entity\AttackCooldown;
use FrankProjects\UltimateWarfare\Entity\Fleet;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Repository\AttackCooldownRepository;

final class DoctrineAttackCooldownRepository implements AttackCooldownRepository
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    #[\Override]
    public function findByWorldRegions(WorldRegion $worldRegion, WorldRegion $targetWorldRegion): ?AttackCooldown
    {
        return $this->entityManager->getRepository(AttackCooldown::class)->findOneBy([
            'worldRegion' => $worldRegion,
            'targetWorldRegion' => $targetWorldRegion,
        ]);
    }

    /**
     * @return array<int, int>
     */
    #[\Override]
    public function findActiveTimestampsByPlayer(Player $player): array
    {
        /** @var list<array{fleetId: int, cooldownUntil: int}> $cooldowns */
        $cooldowns = $this->entityManager->createQuery(
            'SELECT f.id AS fleetId, ac.cooldownUntil FROM ' . Fleet::class . ' f
             JOIN ' . AttackCooldown::class . ' ac
             WITH ac.worldRegion = f.worldRegion AND ac.targetWorldRegion = f.targetWorldRegion
             WHERE f.player = :player AND ac.cooldownUntil > :now'
        )
            ->setParameter('player', $player)
            ->setParameter('now', time())
            ->getResult();

        $timestamps = [];
        foreach ($cooldowns as $cooldown) {
            $timestamps[$cooldown['fleetId']] = $cooldown['cooldownUntil'];
        }

        return $timestamps;
    }

    #[\Override]
    public function save(AttackCooldown $attackCooldown): void
    {
        $this->entityManager->persist($attackCooldown);
        $this->entityManager->flush();
    }

    #[\Override]
    public function removeForWorld(World $world): void
    {
        $this->entityManager->createQuery(
            'DELETE FROM ' . AttackCooldown::class . ' ac WHERE ac.world = :world'
        )
            ->setParameter('world', $world)
            ->execute();
    }
}
