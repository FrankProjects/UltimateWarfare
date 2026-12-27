<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitCategory;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\GameUnit;
use FrankProjects\UltimateWarfare\Entity\GameUnit\AntiAircraftGun;
use FrankProjects\UltimateWarfare\Entity\GameUnit\RadarStation;
use FrankProjects\UltimateWarfare\Entity\WorldRegionLeveledUnit;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;
use RuntimeException;

/**
 * Bombs special buildings with the aircraft of the operation (Bomber Attack and Strategic Bomber Attack). The success
 * chance is the chance to avoid interception: intercepted bombers deal less damage and lose more aircraft. The air
 * defence of the region always fires.
 */
final class BomberAttack extends OperationProcessor
{
    private const float BOMB_POWER_RATIO = 0.5;
    private const float MAX_LEVELS_DESTROYED_RATIO = 0.2;
    private const float INTERCEPTED_DAMAGE_RATIO = 0.5;
    private const float MAX_AIRCRAFT_LOST_RATIO = 0.3;
    private const float NOT_INTERCEPTED_LOSS_RATIO = 0.5;

    #[\Override]
    public function processPreOperation(): void
    {
        // The exception rolls back the request, so the attacker doesn't pay for the operation
        if ($this->getSpecialBuildings() === []) {
            throw new RuntimeException('There are no special buildings in this region to attack!');
        }
    }

    #[\Override]
    public function processSuccess(): void
    {
        // The air defence fires before the bombs fall, so with the Radar Station as it was
        $aircraftLost = $this->getAircraftLost(self::NOT_INTERCEPTED_LOSS_RATIO);
        $result = $this->bombBuildings($this->getBombPower());
        $this->removeLaunchedUnits($aircraftLost);

        $this->addToOperationLog("Our bombers got through and {$result}!");
        $this->logAircraftLost($aircraftLost);
        $this->createTargetReport('Somebody', $result, $aircraftLost);
    }

    #[\Override]
    public function processFailed(): void
    {
        $aircraftLost = $this->getAircraftLost(1.0);
        $result = $this->bombBuildings($this->getBombPower() * self::INTERCEPTED_DAMAGE_RATIO);
        $this->removeLaunchedUnits($aircraftLost);

        $this->addToOperationLog("Our bombers were intercepted! They {$result}.");
        $this->logAircraftLost($aircraftLost);
        $this->createTargetReport($this->getPlayerRegionPlayer()->getName(), $result, $aircraftLost);
    }

    #[\Override]
    public function processPostOperation(): void
    {
        $player = $this->getTargetRegionPlayer();
        $player->getNotifications()->setAttacked(true);
        $this->playerRepository->save($player);
    }

    /**
     * Damages the toughest buildings first; bombs left after a building took its maximum go to the next one
     *
     * @return string What the bombs did, for the reports
     */
    private function bombBuildings(float $power): string
    {
        $results = [];
        foreach ($this->getSpecialBuildings() as $building) {
            $battleStats = $this->gameUnitRegistry->find($building->getGameUnit())->getBattleStats();
            $maxLevels = max(1, (int) round($building->getLevel() * self::MAX_LEVELS_DESTROYED_RATIO));
            $damage = min(
                $maxLevels * $battleStats->getHealth(),
                $building->getHealth(),
                (int) floor($power / $battleStats->getArmor())
            );
            if ($damage <= 0) {
                break;
            }

            $power -= $damage * $battleStats->getArmor();
            $results[] = $this->damageBuilding($building, $damage);
        }

        return implode(', ', $results);
    }

    /**
     * A building loses a level for every level of health it is short, so damage that isn't repaired makes the next
     * attack more effective
     */
    private function damageBuilding(WorldRegionLeveledUnit $building, int $damage): string
    {
        $gameUnit = $this->gameUnitRegistry->find($building->getGameUnit());
        $healthPerLevel = $gameUnit->getBattleStats()->getHealth();
        $health = $building->getHealth() - $damage;
        if ($health <= 0) {
            $this->worldRegionLeveledUnitRepository->remove($building);
            return "destroyed the {$gameUnit->getName()}";
        }

        $level = min($building->getLevel(), (int) ceil($health / $healthPerLevel));
        $levelsDestroyed = $building->getLevel() - $level;
        $building->setLevel($level);
        $building->setHealth($health);
        $this->worldRegionLeveledUnitRepository->save($building);

        if ($levelsDestroyed === 0) {
            return "damaged the {$gameUnit->getName()}";
        }

        $levels = $levelsDestroyed === 1 ? '1 level' : "{$levelsDestroyed} levels";

        return "destroyed {$levels} of the {$gameUnit->getName()}";
    }

    /**
     * The share of aircraft lost depends on the air defence of the region relative to the health of the aircraft
     */
    private function getAircraftLost(float $lossRatio): int
    {
        $airDefence = $this->getAirDefence();
        $healthPool = $this->amount * $this->getHealth($this->getAircraft()->getGameUnitEnum());
        $lostRatio = self::MAX_AIRCRAFT_LOST_RATIO * $airDefence / ($airDefence + $healthPool);

        return (int) round($this->amount * $lostRatio * $lossRatio);
    }

    /**
     * The Anti Aircraft Gun and Fighters of the region, strengthened by its Radar Station
     */
    private function getAirDefence(): float
    {
        $gunLevel = $this->region->getUnitLevel(GameUnitEnum::ANTI_AIRCRAFT_GUN);
        $airDefence = (new AntiAircraftGun())->getAirPower($gunLevel);

        $fighterDefence = $this->gameUnitRegistry->find(GameUnitEnum::FIGHTER)
            ->getBattleStats()->getAirBattleStats()->getDefence();
        foreach ($this->region->getWorldRegionStackableUnits() as $unit) {
            if ($unit->getGameUnit() === GameUnitEnum::FIGHTER) {
                $airDefence += $unit->getAmount() * $fighterDefence;
            }
        }

        $radar = $this->region->getLeveledUnit(GameUnitEnum::RADAR_STATION);
        if ($radar === null) {
            return $airDefence;
        }

        return $airDefence * (1 + (new RadarStation())->getAirDefenceBonus($radar->getLevel(), $radar->getHealth()));
    }

    /**
     * @return list<WorldRegionLeveledUnit> The toughest first, and the most expensive of equally tough buildings
     */
    private function getSpecialBuildings(): array
    {
        $buildings = [];
        foreach ($this->region->getWorldRegionLeveledUnits() as $building) {
            $category = $this->gameUnitRegistry->find($building->getGameUnit())->getGameUnitCategory();
            if ($category === GameUnitCategory::SPECIAL_BUILDINGS) {
                $buildings[] = $building;
            }
        }

        usort($buildings, fn (WorldRegionLeveledUnit $a, WorldRegionLeveledUnit $b): int =>
            [$this->getHealth($b->getGameUnit()), $this->getCash($b->getGameUnit())]
            <=> [$this->getHealth($a->getGameUnit()), $this->getCash($a->getGameUnit())]);

        return $buildings;
    }

    private function getCash(GameUnitEnum $gameUnitEnum): int
    {
        return $this->gameUnitRegistry->find($gameUnitEnum)->getCost()->getCash();
    }

    private function getBombPower(): float
    {
        return $this->amount * $this->getGroundAttack() * self::BOMB_POWER_RATIO;
    }

    private function getGroundAttack(): int
    {
        return $this->getAircraft()->getBattleStats()->getGroundBattleStats()->getAttack();
    }

    private function getAircraft(): GameUnit
    {
        $gameUnitEnum = $this->operation->getGameUnit();
        if ($gameUnitEnum === null) {
            throw new RuntimeException("Operation {$this->operation->getName()} has no aircraft");
        }

        return $this->gameUnitRegistry->find($gameUnitEnum);
    }

    private function logAircraftLost(int $aircraftLost): void
    {
        if ($aircraftLost > 0) {
            $this->addToOperationLog(
                "The enemy air defence shot down {$aircraftLost} of our {$this->getAircraft()->getNameMulti()}."
            );
        }
    }

    private function createTargetReport(string $attacker, string $result, int $aircraftLost): void
    {
        $reportText = "{$attacker} launched a {$this->operation->getName()}"
            . " against region {$this->region->getX()}, {$this->region->getY()} and {$result}.";
        if ($aircraftLost > 0) {
            $reportText .= " Our air defence shot down {$aircraftLost} {$this->getAircraft()->getNameMulti()}.";
        }

        $this->reportCreator->createReport($this->getTargetRegionPlayer(), time(), $reportText);
    }
}
