<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;

use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;
use RuntimeException;

/**
 * Destroys everything in the region, which nobody can own until the fallout is gone. Every missile is intercepted
 * separately at the success chance, and one hit is enough.
 */
final class NuclearMissileAttack extends OperationProcessor
{
    private const int FALLOUT_SECONDS = 7 * 86400;
    private const int NEW_PLAYER_PROTECTION_SECONDS = 172800;

    #[\Override]
    public function getFormula(): float
    {
        $hitChance = 1 - (1 - $this->getSuccessChance()) ** $this->amount;

        return $hitChance - mt_rand(0, 999) / 1000.0;
    }

    #[\Override]
    public function processPreOperation(): void
    {
        // The same protection as in battle; the exceptions roll back the request, so the attacker doesn't pay
        $player = $this->getTargetRegionPlayer();
        if ($player->isLastRegionProtected()) {
            throw new RuntimeException('Target player has only 1 region left and played in the last 7 days');
        }

        if ($player->getTimestampJoined() + self::NEW_PLAYER_PROTECTION_SECONDS > time()) {
            throw new RuntimeException('You can not attack this player in the first 48 hours');
        }

        $this->removeLaunchedUnits($this->amount);
    }

    #[\Override]
    public function processSuccess(): void
    {
        // The region has no owner after the strike
        $player = $this->getTargetRegionPlayer();
        $this->notifyPlayer(
            $player,
            "{$this->getPlayerRegionPlayer()->getName()} launched a nuclear missile attack"
                . " against region {$this->region->getX()}, {$this->region->getY()} and destroyed everything."
                . ' The region is lost, and uninhabitable for 7 days.'
        );
        $this->destroyRegion($player);

        $this->addToOperationLog(
            'The region is fully destroyed. Nuclear fallout makes it uninhabitable for 7 days!'
        );
    }

    #[\Override]
    public function processFailed(): void
    {
        $this->notifyPlayer(
            $this->getTargetRegionPlayer(),
            "{$this->getPlayerRegionPlayer()->getName()} tried to launch a nuclear missile attack"
                . " on region {$this->region->getX()}, {$this->region->getY()} but failed."
        );

        $this->addToOperationLog(
            'Our nuclear missile attack failed - all missiles were intercepted before reaching the target'
        );
    }

    #[\Override]
    public function processPostOperation(): void
    {
        // The target is notified before the region loses its owner
    }

    private function destroyRegion(Player $player): void
    {
        foreach ($this->region->getWorldRegionStackableUnits()->toArray() as $unit) {
            $this->worldRegionStackableUnitRepository->remove($unit);
        }

        foreach ($this->region->getWorldRegionLeveledUnits()->toArray() as $building) {
            $this->worldRegionLeveledUnitRepository->remove($building);
        }

        foreach ($this->region->getConstructions()->toArray() as $construction) {
            $this->constructionRepository->remove($construction);
        }

        $this->region->setPopulation(0);
        $this->region->setMorale(100);
        $this->region->setMoraleTimestamp(0);
        $this->region->setFalloutUntil(time() + self::FALLOUT_SECONDS);
        $this->region->setPlayer(null);
        // Keep both sides in sync, the net worth counts the player's regions
        $player->getWorldRegions()->removeElement($this->region);
        $this->worldRegionRepository->save($this->region);
    }

    private function notifyPlayer(Player $player, string $reportText): void
    {
        $this->reportCreator->createReport($player, time(), $reportText);
        $player->getNotifications()->setAttacked(true);
        $this->playerRepository->save($player);
    }
}
