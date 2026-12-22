<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service\BattleEngine;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitCategory;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Fleet;
use FrankProjects\UltimateWarfare\Entity\FleetUnit;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Entity\WorldRegionLeveledUnit;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Repository\ConstructionRepository;
use FrankProjects\UltimateWarfare\Repository\FleetRepository;
use FrankProjects\UltimateWarfare\Repository\FleetUnitRepository;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionLeveledUnitRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionStackableUnitRepository;
use FrankProjects\UltimateWarfare\Service\MoraleUpdaterService;
use FrankProjects\UltimateWarfare\Service\WaterRegionUpdaterService;
use FrankProjects\UltimateWarfare\Util\HexGrid;
use RuntimeException;

final class BattleUpdaterService
{
    /**
     * Morale retreating aircraft lose, like an attacking fleet on defeat
     */
    private const int RETREAT_MORALE_COST = 10;

    private FleetRepository $fleetRepository;
    private FleetUnitRepository $fleetUnitRepository;
    private WorldRegionRepository $worldRegionRepository;
    private WorldRegionStackableUnitRepository $worldRegionStackableUnitRepository;
    private WorldRegionLeveledUnitRepository $worldRegionLeveledUnitRepository;
    private ConstructionRepository $constructionRepository;
    private PlayerRepository $playerRepository;
    private WaterRegionUpdaterService $waterRegionUpdaterService;
    private GameUnitRegistry $gameUnitRegistry;
    private MoraleUpdaterService $moraleUpdaterService;

    public function __construct(
        FleetRepository $fleetRepository,
        FleetUnitRepository $fleetUnitRepository,
        WorldRegionRepository $worldRegionRepository,
        WorldRegionStackableUnitRepository $worldRegionStackableUnitRepository,
        WorldRegionLeveledUnitRepository $worldRegionLeveledUnitRepository,
        ConstructionRepository $constructionRepository,
        PlayerRepository $playerRepository,
        WaterRegionUpdaterService $waterRegionUpdaterService,
        GameUnitRegistry $gameUnitRegistry,
        MoraleUpdaterService $moraleUpdaterService
    ) {
        $this->fleetRepository = $fleetRepository;
        $this->fleetUnitRepository = $fleetUnitRepository;
        $this->worldRegionRepository = $worldRegionRepository;
        $this->worldRegionStackableUnitRepository = $worldRegionStackableUnitRepository;
        $this->worldRegionLeveledUnitRepository = $worldRegionLeveledUnitRepository;
        $this->constructionRepository = $constructionRepository;
        $this->playerRepository = $playerRepository;
        $this->waterRegionUpdaterService = $waterRegionUpdaterService;
        $this->gameUnitRegistry = $gameUnitRegistry;
        $this->moraleUpdaterService = $moraleUpdaterService;
    }

    /**
     * Each surviving aircraft group of a lost region retreats to the nearest land region of the defender with an
     * Airfield within its max travel distance; between regions at the same distance, to the highest Airfield
     * level. Without one in range it lands in a neighbouring land region of the defender, or else is lost.
     *
     * @param array<WorldRegionStackableUnit|WorldRegionLeveledUnit> $survivingRegionDefenders Without reinforcements
     *
     * @return AircraftRetreat[] One per region the aircraft retreat to
     */
    public function findAircraftRetreats(
        WorldRegion $lostWorldRegion,
        array $survivingRegionDefenders,
        int $at
    ): array {
        $defender = $lostWorldRegion->getPlayer();
        if ($defender === null) {
            return [];
        }

        $candidates = [];
        foreach ($defender->getWorldRegions() as $worldRegion) {
            if ($worldRegion === $lostWorldRegion || $worldRegion->isWater()) {
                continue;
            }

            $candidates[] = [
                $worldRegion,
                HexGrid::distance(
                    $lostWorldRegion->getX(),
                    $lostWorldRegion->getY(),
                    $worldRegion->getX(),
                    $worldRegion->getY()
                ),
                $this->getBuildingLevel($worldRegion, GameUnitEnum::AIRFIELD),
            ];
        }

        $groupsByRegion = [];
        foreach ($survivingRegionDefenders as $stackableUnit) {
            if (!$stackableUnit instanceof WorldRegionStackableUnit || $stackableUnit->getAmount() <= 0) {
                continue;
            }

            $gameUnit = $this->gameUnitRegistry->find($stackableUnit->getGameUnit());
            if ($gameUnit->getGameUnitCategory() !== GameUnitCategory::AIR_UNITS) {
                continue;
            }

            $retreatRegion = $this->findRetreatRegion($candidates, $gameUnit->getBattleStats()->getMaxTravelDistance());
            if ($retreatRegion !== null) {
                $groupsByRegion[spl_object_id($retreatRegion)][0] = $retreatRegion;
                $groupsByRegion[spl_object_id($retreatRegion)][1][] = $stackableUnit;
            }
        }

        $morale = max(0, $this->moraleUpdaterService->project($lostWorldRegion, $at) - self::RETREAT_MORALE_COST);

        return array_values(array_map(
            fn (array $group): AircraftRetreat => new AircraftRetreat($group[0], $group[1], $morale),
            $groupsByRegion
        ));
    }

    /**
     * @param array<array{WorldRegion, int, int}> $candidates Regions with their distance and Airfield level
     */
    private function findRetreatRegion(array $candidates, int $maxTravelDistance): ?WorldRegion
    {
        $airfieldRegion = null;
        $airfieldDistance = PHP_INT_MAX;
        $airfieldLevel = 0;
        $neighbourRegion = null;
        foreach ($candidates as [$worldRegion, $distance, $level]) {
            if ($level === 0) {
                if ($distance === 1 && $neighbourRegion === null) {
                    $neighbourRegion = $worldRegion;
                }
                continue;
            }

            if ($distance > $maxTravelDistance) {
                continue;
            }

            if ($distance < $airfieldDistance || ($distance === $airfieldDistance && $level > $airfieldLevel)) {
                $airfieldRegion = $worldRegion;
                $airfieldDistance = $distance;
                $airfieldLevel = $level;
            }
        }

        return $airfieldRegion ?? $neighbourRegion;
    }

    /**
     * Only ships can hold a water region: a fleet without ships doesn't occupy it, but leaves open sea behind
     *
     * @param array<FleetUnit> $attackerGameUnits
     */
    public function canOccupy(WorldRegion $worldRegion, array $attackerGameUnits): bool
    {
        return !$worldRegion->isWater() || array_any(
            $attackerGameUnits,
            fn (FleetUnit $fleetUnit): bool => $this->gameUnitRegistry->find($fleetUnit->getGameUnit())
                ->getGameUnitCategory() === GameUnitCategory::NAVAL_UNITS
        );
    }

    /**
     * @param Fleet $fleet
     * @param array<FleetUnit> $attackerGameUnits
     * @param AircraftRetreat[] $aircraftRetreats
     */
    public function updateBattleWon(
        Fleet $fleet,
        array $attackerGameUnits,
        array $aircraftRetreats = []
    ): void {
        $targetWorldRegion = $fleet->getTargetWorldRegion();
        // Notify before the region changes owner, so the defender is still known
        $defender = $this->getDefender($targetWorldRegion);
        $this->notifyDefender($defender);

        $now = time();
        foreach ($aircraftRetreats as $aircraftRetreat) {
            $this->retreatAircraft($aircraftRetreat, $now);
        }

        $isOccupied = $this->canOccupy($targetWorldRegion, $attackerGameUnits);
        if ($isOccupied) {
            $targetWorldRegion->setPlayer($fleet->getPlayer());
            $this->worldRegionRepository->save($targetWorldRegion);
        }

        // All defenders are lost, as is the construction queue of the previous owner
        $this->removeDeadDefenders($targetWorldRegion, []);
        foreach ($targetWorldRegion->getConstructions()->toArray() as $construction) {
            $this->constructionRepository->remove($construction);
        }

        if ($isOccupied) {
            // The conquered region only holds the attacking units now, so it takes over their morale
            $this->moraleUpdaterService->setRegionMorale($targetWorldRegion, $fleet->getMorale(), $now);
        } else {
            $this->waterRegionUpdaterService->release($targetWorldRegion, $defender);
        }

        // Aircraft never stay on the conquered region, they fly back to the source region when it is still yours
        $sourceWorldRegion = $fleet->getWorldRegion();
        $canReturnToSource = $sourceWorldRegion->getPlayer() === $fleet->getPlayer();
        $returningGameUnits = [];
        foreach ($attackerGameUnits as $fleetUnit) {
            $category = $this->gameUnitRegistry->find($fleetUnit->getGameUnit())->getGameUnitCategory();
            if ($canReturnToSource && $category === GameUnitCategory::AIR_UNITS) {
                $returningGameUnits[] = $fleetUnit;
            } else {
                $this->addUnitsToWorldRegion($targetWorldRegion, $fleetUnit->getGameUnit(), $fleetUnit->getAmount());
            }
        }

        if ($returningGameUnits !== []) {
            $this->moraleUpdaterService->mergeIntoRegion(
                $sourceWorldRegion,
                $fleet->getMorale(),
                $this->moraleUpdaterService->getCrew($returningGameUnits),
                $now
            );
            foreach ($returningGameUnits as $fleetUnit) {
                $this->addUnitsToWorldRegion($sourceWorldRegion, $fleetUnit->getGameUnit(), $fleetUnit->getAmount());
            }
        }
        $this->fleetRepository->remove($fleet);
    }

    /**
     * Adds the retreating aircraft to the region they retreat to; they are removed from the lost region with
     * the other defenders
     */
    private function retreatAircraft(AircraftRetreat $aircraftRetreat, int $now): void
    {
        $worldRegion = $aircraftRetreat->getWorldRegion();
        $this->moraleUpdaterService->mergeIntoRegion(
            $worldRegion,
            $aircraftRetreat->getMorale(),
            $this->moraleUpdaterService->getCrew($aircraftRetreat->getGameUnits()),
            $now
        );

        foreach ($aircraftRetreat->getGameUnits() as $stackableUnit) {
            $this->addUnitsToWorldRegion($worldRegion, $stackableUnit->getGameUnit(), $stackableUnit->getAmount());
        }
    }

    private function addUnitsToWorldRegion(WorldRegion $worldRegion, GameUnitEnum $gameUnit, int $amount): void
    {
        foreach ($worldRegion->getWorldRegionStackableUnits() as $worldRegionStackableUnit) {
            if ($worldRegionStackableUnit->getGameUnit() === $gameUnit) {
                $worldRegionStackableUnit->setAmount($worldRegionStackableUnit->getAmount() + $amount);
                $this->worldRegionStackableUnitRepository->save($worldRegionStackableUnit);
                return;
            }
        }

        $worldRegionStackableUnit = WorldRegionStackableUnit::create($worldRegion, $gameUnit, $amount);
        $this->worldRegionStackableUnitRepository->save($worldRegionStackableUnit);
    }

    private function getBuildingLevel(WorldRegion $worldRegion, GameUnitEnum $building): int
    {
        foreach ($worldRegion->getWorldRegionLeveledUnits() as $leveledUnit) {
            if ($leveledUnit->getGameUnit() === $building) {
                return $leveledUnit->getLevel();
            }
        }

        return 0;
    }

    /**
     * @param Fleet $fleet
     * @param array<FleetUnit> $attackerGameUnits
     * @param array<WorldRegionStackableUnit|WorldRegionLeveledUnit> $defenderGameUnits
     */
    public function updateBattleLost(Fleet $fleet, array $attackerGameUnits, array $defenderGameUnits): void
    {
        $targetWorldRegion = $fleet->getTargetWorldRegion();
        $this->notifyDefender($this->getDefender($targetWorldRegion));

        $this->removeDeadDefenders($targetWorldRegion, $defenderGameUnits);
        $this->saveSurvivingDefenders($defenderGameUnits);
        $this->updateAttackingFleet($fleet, $attackerGameUnits);

        // A water region whose defenders all died is no longer held by the defender
        $this->waterRegionUpdaterService->releaseIfUnoccupied($targetWorldRegion);
    }

    /**
     * Defenders missing from $survivingDefenderGameUnits died in battle
     *
     * @param array<WorldRegionStackableUnit|WorldRegionLeveledUnit> $survivingDefenderGameUnits
     */
    private function removeDeadDefenders(WorldRegion $worldRegion, array $survivingDefenderGameUnits): void
    {
        foreach ($worldRegion->getWorldRegionStackableUnits()->toArray() as $stackableUnit) {
            if (!in_array($stackableUnit, $survivingDefenderGameUnits, true)) {
                $this->worldRegionStackableUnitRepository->remove($stackableUnit);
            }
        }
        foreach ($worldRegion->getWorldRegionLeveledUnits()->toArray() as $leveledUnit) {
            if (!in_array($leveledUnit, $survivingDefenderGameUnits, true)) {
                $this->worldRegionLeveledUnitRepository->remove($leveledUnit);
            }
        }
    }

    /**
     * @param array<WorldRegionStackableUnit|WorldRegionLeveledUnit> $survivingDefenderGameUnits
     */
    private function saveSurvivingDefenders(array $survivingDefenderGameUnits): void
    {
        foreach ($survivingDefenderGameUnits as $defenderGameUnit) {
            if ($defenderGameUnit instanceof WorldRegionLeveledUnit) {
                $this->worldRegionLeveledUnitRepository->save($defenderGameUnit);
            } else {
                $this->worldRegionStackableUnitRepository->save($defenderGameUnit);
            }
        }
    }

    /**
     * Attackers missing from $survivingAttackerGameUnits died in battle; survivors stay in the fleet at the target
     *
     * @param array<FleetUnit> $survivingAttackerGameUnits
     */
    private function updateAttackingFleet(Fleet $fleet, array $survivingAttackerGameUnits): void
    {
        foreach ($fleet->getFleetUnits()->toArray() as $fleetUnit) {
            if (!in_array($fleetUnit, $survivingAttackerGameUnits, true)) {
                $fleet->getFleetUnits()->removeElement($fleetUnit);
                $this->fleetUnitRepository->remove($fleetUnit);
            }
        }

        if ($fleet->getFleetUnits()->isEmpty()) {
            // The whole fleet was destroyed
            $this->fleetRepository->remove($fleet);
            return;
        }

        foreach ($survivingAttackerGameUnits as $fleetUnit) {
            $this->fleetUnitRepository->save($fleetUnit);
        }
    }

    private function getDefender(WorldRegion $worldRegion): Player
    {
        $defender = $worldRegion->getPlayer();
        if ($defender === null) {
            throw new RuntimeException("Target region has no owner");
        }

        return $defender;
    }

    private function notifyDefender(Player $defender): void
    {
        $defender->getNotifications()->setAttacked(true);
        $this->playerRepository->save($defender);
    }
}
