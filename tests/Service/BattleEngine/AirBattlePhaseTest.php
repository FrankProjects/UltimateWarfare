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

class AirBattlePhaseTest extends TestCase
{
    public function testFlakIgnoresBomberArmorAndHalfHurtsFightersWhoCannotHitTheGun(): void
    {
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 10);
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 10);
        $attackingDestroyers = $this->createFleetUnit(GameUnitEnum::DESTROYER, 2);
        $antiAircraftGun = $this->createLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN, 2, 4000);

        $battlePhase = $this->startAirPhase(
            [$attackingBombers, $attackingFighters, $attackingDestroyers],
            [$antiAircraftGun]
        );

        // 9000 flak (3600 × 2 × 5 / 4) is split by health pool (5200 bombers ignoring armor, 12500 fighters): 2644
        // kills 5 escorted bombers of 520 health, half of 6355 downs 2 fighters (1250) through their armor. The
        // aircraft can't hit the gun.
        self::assertSame(5, $attackingBombers->getAmount());
        self::assertSame(8, $attackingFighters->getAmount());
        self::assertSame(2, $attackingDestroyers->getAmount());
        self::assertSame(4000, $antiAircraftGun->getHealth());
        self::assertSame(
            [
                'Starting air Battle Phase',
                'Defending Anti Aircraft Gun (level 2) fires flak with 9000 power',
                '5 attacking Bombers died in the fight',
                '2 attacking Fighters died in the fight',
                'No targets for attacking Fighters, Bombers',
            ],
            $battlePhase->getBattleLog()
        );
    }

    public function testAntiAircraftGunDoesNotFireInSpeedTiersButCountsAsDefense(): void
    {
        $antiAircraftGun = $this->createLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN, 10, 15000);

        $battlePhase = $this->startAirPhase([], [$antiAircraftGun]);

        // Every level adds more guns than the last: 3600 × 10 × 13 / 4
        self::assertSame(117000, $battlePhase->getDefensePower());
        self::assertSame(
            ['Starting air Battle Phase', 'No resistance in this battle phase...'],
            $battlePhase->getBattleLog()
        );
    }

    public function testFullyEscortedBombersDrawQuarterOfTheFireAndEscortsTakeTheRest(): void
    {
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 10);
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 10);
        $defendingFighters = $this->createStackableUnit(GameUnitEnum::FIGHTER, 26);

        $battlePhase = $this->startAirPhase([$attackingFighters, $attackingBombers], [$defendingFighters]);

        // 16900 defense power is split by health pool, a quarter of it for the escorted bombers (12500 fighters,
        // 5200 bombers): 11935 shoots down 9 escorts (1250), who still protect the bombers in that volley. The
        // bombers' 4964 kills 2 of 2080 health.
        self::assertSame(8, $attackingBombers->getAmount());
        self::assertSame(1, $attackingFighters->getAmount());
        self::assertContains('Attacking Fighters escort 10 of 10 bombers', $battlePhase->getBattleLog());
    }

    public function testPartiallyEscortedBombersTakeReducedDamage(): void
    {
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 5);
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 10);
        $defendingFighters = $this->createStackableUnit(GameUnitEnum::FIGHTER, 26);

        $this->startAirPhase([$attackingFighters, $attackingBombers], [$defendingFighters]);

        // Half of the bombers are escorted, so they count for 62.5% of their health pool (13000, against 6250
        // for the fighters): their 11412 share of 16900 kills 5
        self::assertSame(5, $attackingBombers->getAmount());
    }

    public function testDefendingFightersEscortDefendingBombers(): void
    {
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 58);
        $defendingFighters = $this->createStackableUnit(GameUnitEnum::FIGHTER, 10);
        $defendingBombers = $this->createStackableUnit(GameUnitEnum::BOMBER, 10);

        $battlePhase = $this->startAirPhase([$attackingFighters], [$defendingFighters, $defendingBombers]);

        // Both fighter groups fire at speed 310. The escorted bombers count for a quarter of their health pool:
        // their 10223 share of 34800 attack power kills 4 of 2080 health, the other 24576 downs all 10 escorts
        self::assertSame(6, $defendingBombers->getAmount());
        self::assertNotContains($defendingFighters, $battlePhase->getDefenderGameUnits());
        self::assertContains('Defending Fighters escort 10 of 10 bombers', $battlePhase->getBattleLog());
    }

    public function testRadarStrengthensFlak(): void
    {
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 20);
        $antiAircraftGun = $this->createLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN, 1, 2000);
        $radar = $this->createLeveledUnit(GameUnitEnum::RADAR_STATION, 5, 30000);

        $battlePhase = $this->startAirPhase([$attackingBombers], [$antiAircraftGun, $radar]);

        // 3600 flak becomes 5400, which kills 10 bombers of 520 health
        self::assertSame(10, $attackingBombers->getAmount());
        self::assertContains(
            'Defending Radar Station (level 5) guides the air defence: +50% defense power',
            $battlePhase->getBattleLog()
        );
        self::assertContains(
            'Defending Anti Aircraft Gun (level 1) fires flak with 5400 power',
            $battlePhase->getBattleLog()
        );
    }

    public function testRadarStrengthensDefendingFighters(): void
    {
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 10);
        $defendingFighters = $this->createStackableUnit(GameUnitEnum::FIGHTER, 4);
        $radar = $this->createLeveledUnit(GameUnitEnum::RADAR_STATION, 5, 30000);

        $this->startAirPhase([$attackingFighters], [$defendingFighters, $radar]);

        // 2600 defense power becomes 3900, killing 3 fighters of 1250 instead of 2
        self::assertSame(7, $attackingFighters->getAmount());
    }

    public function testDamagedRadarGivesSmallerBonus(): void
    {
        $antiAircraftGun = $this->createLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN, 10, 15000);
        $radar = $this->createLeveledUnit(GameUnitEnum::RADAR_STATION, 5, 15000);

        $battlePhase = $this->startAirPhase([], [$antiAircraftGun, $radar]);

        // A Radar Station at half health adds +25% to the gun's 117000
        self::assertSame(146250, $battlePhase->getDefensePower());
    }

    public function testAircraftDoNotStrikeGroundTroops(): void
    {
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 100);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 100);

        $battlePhase = $this->startAirPhase([$attackingFighters], [$defendingSoldiers]);

        // Soldiers do not fight in the air, so the fighters' air attack does not reach them
        self::assertSame(100, $defendingSoldiers->getAmount());
        self::assertSame([$defendingSoldiers], array_values($battlePhase->getDefenderGameUnits()));
    }

    public function testShipsTakeNoPartInTheAirPhase(): void
    {
        $attackingDestroyers = $this->createFleetUnit(GameUnitEnum::DESTROYER, 10);
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 100);
        $defendingDestroyers = $this->createStackableUnit(GameUnitEnum::DESTROYER, 10);

        $battlePhase = $this->startAirPhase([$attackingDestroyers, $attackingFighters], [$defendingDestroyers]);

        self::assertSame(10, $attackingDestroyers->getAmount());
        self::assertSame(100, $attackingFighters->getAmount());
        self::assertSame(10, $defendingDestroyers->getAmount());
        self::assertSame(
            ['Starting air Battle Phase', 'No targets for attacking Fighters'],
            $battlePhase->getBattleLog()
        );
    }

    public function testDefendingAircraftWithoutAttackingAircraftHaveNoTargets(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 50);
        $defendingFighters = $this->createStackableUnit(GameUnitEnum::FIGHTER, 259);
        $defendingBombers = $this->createStackableUnit(GameUnitEnum::BOMBER, 96);

        $battlePhase = $this->startAirPhase([$attackingTanks], [$defendingFighters, $defendingBombers]);

        self::assertSame(
            ['Starting air Battle Phase', 'No targets for defending Fighters, Bombers'],
            $battlePhase->getBattleLog()
        );
        self::assertSame(50, $attackingTanks->getAmount());
    }

    /**
     * @param FleetUnit[] $attackerGameUnits
     * @param array<WorldRegionStackableUnit|WorldRegionLeveledUnit> $defenderGameUnits
     */
    private function startAirPhase(array $attackerGameUnits, array $defenderGameUnits): BattlePhase
    {
        $battlePhase = BattlePhase::factory(
            BattlePhase::AIR_PHASE,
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
