<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\BattleEngine;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Fleet;
use FrankProjects\UltimateWarfare\Entity\FleetUnit;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Entity\WorldRegionLeveledUnit;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattlePhase;
use PHPUnit\Framework\TestCase;

class SeaBattlePhaseTest extends TestCase
{
    public function testSeaMinesDetonateOnShipsWithArmorPiercingPower(): void
    {
        $attackingCruisers = $this->createFleetUnit(GameUnitEnum::CRUISER, 4);
        $attackingPatrolBoats = $this->createFleetUnit(GameUnitEnum::PATROL_BOAT, 10);
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 5);
        $seaMines = $this->createLeveledUnit(GameUnitEnum::SEA_MINE, 10, 250);

        $battlePhase = $this->startSeaPhase(
            [$attackingCruisers, $attackingPatrolBoats, $attackingFighters],
            [$seaMines]
        );

        // 7500 power ignores ship armor and is split by health pool (8680 cruisers, 2450 patrol boats):
        // 5849 kills 2 cruisers of 2170 health, 1650 kills 6 patrol boats of 245. Fighters are not naval
        // units and are unharmed.
        self::assertSame(2, $attackingCruisers->getAmount());
        self::assertSame(4, $attackingPatrolBoats->getAmount());
        self::assertSame(5, $attackingFighters->getAmount());
        self::assertSame(
            [
                'Starting sea Battle Phase',
                'Defending Sea Mine (level 10) detonates with 7500 armor-piercing power',
                '2 attacking Cruisers died in the fight',
                '6 attacking Patrol boats died in the fight',
                'Defending Sea Mine (level 10) has 125 mine health left',
                'Attacking Cruisers, Patrol boats fire with 37200 attack power',
                'defending Sea Mine (level 10) was destroyed',
                'No targets for attacking Fighters',
            ],
            $battlePhase->getBattleLog()
        );
    }

    public function testMineCountermeasuresShipsWeakenSeaMines(): void
    {
        $attackingCountermeasuresShips = $this->createFleetUnit(GameUnitEnum::MINE_COUNTERMEASURES_SHIP, 5);
        $attackingDestroyers = $this->createFleetUnit(GameUnitEnum::DESTROYER, 6);
        $seaMines = $this->createLeveledUnit(GameUnitEnum::SEA_MINE, 10, 250);

        $battlePhase = $this->startSeaPhase([$attackingCountermeasuresShips, $attackingDestroyers], [$seaMines]);

        // 125 mines cleared halves the detonation, which then spends the remaining mines. The destroyers'
        // 2506 share of the 3750 power (by health pool) kills 2 of 840 health.
        self::assertSame(4, $attackingDestroyers->getAmount());
        self::assertSame([], $battlePhase->getDefenderGameUnits());
        self::assertContains('Attacking Mine Countermeasures Ships clear 125 mines', $battlePhase->getBattleLog());
        self::assertContains(
            'Defending Sea Mine (level 10) detonates with 3750 armor-piercing power',
            $battlePhase->getBattleLog()
        );
        self::assertContains('Defending Sea Mine (level 10) has no mines left', $battlePhase->getBattleLog());
    }

    public function testEnoughMineCountermeasuresShipsClearTheSeaMines(): void
    {
        $attackingCountermeasuresShips = $this->createFleetUnit(GameUnitEnum::MINE_COUNTERMEASURES_SHIP, 10);
        $attackingCruisers = $this->createFleetUnit(GameUnitEnum::CRUISER, 1);
        $seaMines = $this->createLeveledUnit(GameUnitEnum::SEA_MINE, 10, 250);

        $battlePhase = $this->startSeaPhase([$attackingCountermeasuresShips, $attackingCruisers], [$seaMines]);

        self::assertSame(10, $attackingCountermeasuresShips->getAmount());
        self::assertSame(1, $attackingCruisers->getAmount());
        self::assertSame([], $battlePhase->getDefenderGameUnits());
        self::assertContains('Defending Sea Mine (level 10) was cleared', $battlePhase->getBattleLog());
    }

    public function testSeaMinesDoNotFireInSpeedTiersButCountAsDefense(): void
    {
        $seaMines = $this->createLeveledUnit(GameUnitEnum::SEA_MINE, 10, 250);

        $battlePhase = $this->startSeaPhase([], [$seaMines]);

        self::assertSame(7500, $battlePhase->getDefensePower());
        self::assertSame(250, $seaMines->getHealth());
        self::assertSame(
            ['Starting sea Battle Phase', 'No resistance in this battle phase...'],
            $battlePhase->getBattleLog()
        );
    }

    public function testShipsDoNotStrikeGroundTroops(): void
    {
        $attackingPatrolBoats = $this->createFleetUnit(GameUnitEnum::PATROL_BOAT, 100);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 100);

        $battlePhase = $this->startSeaPhase([$attackingPatrolBoats], [$defendingSoldiers]);

        // Soldiers do not fight at sea, so the patrol boats' sea attack does not reach them
        self::assertSame(100, $defendingSoldiers->getAmount());
        self::assertSame([$defendingSoldiers], array_values($battlePhase->getDefenderGameUnits()));
    }

    public function testShipsFireAntiAirBeforeTheAircraftAttack(): void
    {
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 16);
        $defendingDestroyers = $this->createStackableUnit(GameUnitEnum::DESTROYER, 5);

        $battlePhase = $this->startSeaPhase([$attackingBombers], [$defendingDestroyers]);

        // 5 x 1125 = 5625 anti-air kills 2 bombers of 2080 health; the 14 left deal 21000 against 8400 per Destroyer
        self::assertSame(14, $attackingBombers->getAmount());
        self::assertSame(3, $defendingDestroyers->getAmount());
        self::assertSame(
            [
                'Starting sea Battle Phase',
                'Defending Destroyers fire anti-air with 5625 power',
                '2 attacking Bombers died in the fight',
                'Attacking Bombers fire with 21000 attack power',
                '2 defending Destroyers died in the fight',
            ],
            $battlePhase->getBattleLog()
        );
    }

    public function testFightersEscortBombersAgainstAntiAir(): void
    {
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 10);
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 10);
        $defendingDestroyers = $this->createStackableUnit(GameUnitEnum::DESTROYER, 10);

        $battlePhase = $this->startSeaPhase([$attackingFighters, $attackingBombers], [$defendingDestroyers]);

        // 11250 anti-air is split by health pool, a quarter of it for the escorted bombers (12500 fighters, 5200
        // bombers): 7944 kills 6 fighters of 1250 health and 3305 kills 1 bomber of 2080
        self::assertSame(4, $attackingFighters->getAmount());
        self::assertSame(9, $attackingBombers->getAmount());
        // 9 x 1500 + 4 x 100 = 13900 power against 8400 per Destroyer
        self::assertSame(9, $defendingDestroyers->getAmount());
        self::assertContains('Attacking Fighters escort 10 of 10 bombers', $battlePhase->getBattleLog());
    }

    public function testShipsSunkByTheAttackingFleetDoNotFireAntiAir(): void
    {
        $attackingDestroyers = $this->createFleetUnit(GameUnitEnum::DESTROYER, 20);
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 10);
        $defendingDestroyers = $this->createStackableUnit(GameUnitEnum::DESTROYER, 10);

        $battlePhase = $this->startSeaPhase([$attackingDestroyers, $attackingBombers], [$defendingDestroyers]);

        // 58500 defense power sinks 6 Destroyers of 8400, while their 104000 attack power sinks all 10 defenders
        self::assertSame(14, $attackingDestroyers->getAmount());
        self::assertSame(10, $attackingBombers->getAmount());
        self::assertSame([], $battlePhase->getDefenderGameUnits());
    }

    public function testRadarStrengthensAntiAir(): void
    {
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 16);
        $defendingDestroyers = $this->createStackableUnit(GameUnitEnum::DESTROYER, 5);
        $radar = $this->createLeveledUnit(GameUnitEnum::RADAR_STATION, 5, 30000);

        $battlePhase = $this->startSeaPhase([$attackingBombers], [$defendingDestroyers, $radar]);

        // 5625 anti-air becomes 8438, which kills 4 bombers of 2080 health instead of 2
        self::assertSame(12, $attackingBombers->getAmount());
        self::assertContains(
            'Defending Radar Station (level 5) guides the air defence: +50% defense power',
            $battlePhase->getBattleLog()
        );
        self::assertContains('Defending Destroyers fire anti-air with 8438 power', $battlePhase->getBattleLog());
    }

    public function testMoraleWeakensAntiAir(): void
    {
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 16);
        $defendingDestroyers = $this->createStackableUnit(GameUnitEnum::DESTROYER, 5);
        $battlePhase = BattlePhase::factory(
            BattlePhase::SEA_PHASE,
            [$attackingBombers],
            [$defendingDestroyers],
            new GameUnitRegistry(),
            1.0,
            [spl_object_id($defendingDestroyers) => 0.5]
        );
        $battlePhase->startBattlePhase();

        self::assertContains('Defending Destroyers fire anti-air with 2812 power', $battlePhase->getBattleLog());
        self::assertSame(15, $attackingBombers->getAmount());
    }

    /**
     * @param FleetUnit[] $attackerGameUnits
     * @param array<WorldRegionStackableUnit|WorldRegionLeveledUnit> $defenderGameUnits
     */
    private function startSeaPhase(array $attackerGameUnits, array $defenderGameUnits): BattlePhase
    {
        $battlePhase = BattlePhase::factory(
            BattlePhase::SEA_PHASE,
            $attackerGameUnits,
            $defenderGameUnits,
            new GameUnitRegistry()
        );
        $battlePhase->startBattlePhase();

        return $battlePhase;
    }

    private function createFleetUnit(GameUnitEnum $gameUnit, int $amount): FleetUnit
    {
        return FleetUnit::createForFleet(new Fleet(), $gameUnit, $amount);
    }

    private function createStackableUnit(GameUnitEnum $gameUnit, int $amount): WorldRegionStackableUnit
    {
        return WorldRegionStackableUnit::create(new WorldRegion(), $gameUnit, $amount);
    }

    private function createLeveledUnit(GameUnitEnum $gameUnit, int $level, int $health): WorldRegionLeveledUnit
    {
        return WorldRegionLeveledUnit::create(new WorldRegion(), $gameUnit, $level, $health);
    }
}
