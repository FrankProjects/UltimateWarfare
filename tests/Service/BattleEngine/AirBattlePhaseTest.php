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
        $antiAircraftGun = $this->createLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN, 4, 6000);

        $battlePhase = $this->startAirPhase(
            [$attackingBombers, $attackingFighters, $attackingDestroyers],
            [$antiAircraftGun]
        );

        // 8400 flak (1200 × 4 × 7 / 4) is split by health pool (5200 bombers ignoring armor, 6250 fighters): 3814
        // kills 7 escorted bombers of 520 health, half of 4585 downs 3 fighters (625) through their armor. The
        // aircraft can't hit the gun.
        self::assertSame(3, $attackingBombers->getAmount());
        self::assertSame(7, $attackingFighters->getAmount());
        self::assertSame(2, $attackingDestroyers->getAmount());
        self::assertSame(6000, $antiAircraftGun->getHealth());
        self::assertSame(
            [
                'Starting air Battle Phase',
                'Defending Anti Aircraft Gun (level 4) fires flak with 8400 power',
                '7 attacking Bombers died in the fight',
                '3 attacking Fighters died in the fight',
                'No targets for attacking Fighters, Bombers',
            ],
            $battlePhase->getBattleLog()
        );
    }

    public function testAntiAircraftGunDoesNotFireInSpeedTiersButCountsAsDefense(): void
    {
        $antiAircraftGun = $this->createLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN, 10, 15000);

        $battlePhase = $this->startAirPhase([], [$antiAircraftGun]);

        // Every level adds more guns than the last: 1200 × 10 × 13 / 4
        self::assertSame(39000, $battlePhase->getDefensePower());
        self::assertSame(
            ['Starting air Battle Phase', 'No resistance in this battle phase...'],
            $battlePhase->getBattleLog()
        );
    }

    public function testFullyEscortedBombersTakeQuarterDamage(): void
    {
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 10);
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 10);
        $defendingFighters = $this->createStackableUnit(GameUnitEnum::FIGHTER, 13);

        $battlePhase = $this->startAirPhase([$attackingFighters, $attackingBombers], [$defendingFighters]);

        // 16900 defense power is split by health pool: 3904 shoots down 6 escorts (625), who still protect the
        // bombers in that volley. The bombers' 12995 is reduced to 3249, which kills 1 of 2080 health.
        self::assertSame(9, $attackingBombers->getAmount());
        self::assertSame(4, $attackingFighters->getAmount());
        self::assertContains('Attacking Fighters escort 10 of 10 bombers', $battlePhase->getBattleLog());
    }

    public function testPartiallyEscortedBombersTakeReducedDamage(): void
    {
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 5);
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 10);
        $defendingFighters = $this->createStackableUnit(GameUnitEnum::FIGHTER, 13);

        $this->startAirPhase([$attackingFighters, $attackingBombers], [$defendingFighters]);

        // Half of the bombers are escorted, so they take 62.5% of their 14692 share of 16900: 4 die
        self::assertSame(6, $attackingBombers->getAmount());
    }

    public function testDefendingFightersEscortDefendingBombers(): void
    {
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 29);
        $defendingFighters = $this->createStackableUnit(GameUnitEnum::FIGHTER, 10);
        $defendingBombers = $this->createStackableUnit(GameUnitEnum::BOMBER, 10);

        $battlePhase = $this->startAirPhase([$attackingFighters], [$defendingFighters, $defendingBombers]);

        // Both fighter groups fire at speed 310. The bombers' 26759 share of 34800 attack power reaches the
        // escorted bombers as 6690: 3 of 2080 health die, while the fighters' 8040 share downs all 10 escorts
        self::assertSame(7, $defendingBombers->getAmount());
        self::assertNotContains($defendingFighters, $battlePhase->getDefenderGameUnits());
        self::assertContains('Defending Fighters escort 10 of 10 bombers', $battlePhase->getBattleLog());
    }

    public function testRadarStrengthensFlak(): void
    {
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 10);
        $antiAircraftGun = $this->createLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN, 2, 3000);
        $radar = $this->createLeveledUnit(GameUnitEnum::RADAR_STATION, 5, 30000);

        $battlePhase = $this->startAirPhase([$attackingBombers], [$antiAircraftGun, $radar]);

        // 3000 flak (1200 × 2 × 5 / 4) becomes 4500, which kills 8 bombers of 520 health
        self::assertSame(2, $attackingBombers->getAmount());
        self::assertContains(
            'Defending Radar Station (level 5) guides the air defence: +50% defense power',
            $battlePhase->getBattleLog()
        );
        self::assertContains(
            'Defending Anti Aircraft Gun (level 2) fires flak with 4500 power',
            $battlePhase->getBattleLog()
        );
    }

    public function testRadarStrengthensDefendingFighters(): void
    {
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 10);
        $defendingFighters = $this->createStackableUnit(GameUnitEnum::FIGHTER, 1);
        $radar = $this->createLeveledUnit(GameUnitEnum::RADAR_STATION, 5, 30000);

        $this->startAirPhase([$attackingFighters], [$defendingFighters, $radar]);

        // 1300 defense power becomes 1950, killing 3 fighters of 625 instead of 2
        self::assertSame(7, $attackingFighters->getAmount());
    }

    public function testDamagedRadarGivesSmallerBonus(): void
    {
        $antiAircraftGun = $this->createLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN, 10, 15000);
        $radar = $this->createLeveledUnit(GameUnitEnum::RADAR_STATION, 5, 15000);

        $battlePhase = $this->startAirPhase([], [$antiAircraftGun, $radar]);

        // A Radar Station at half health adds +25% to the gun's 39000
        self::assertSame(48750, $battlePhase->getDefensePower());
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
