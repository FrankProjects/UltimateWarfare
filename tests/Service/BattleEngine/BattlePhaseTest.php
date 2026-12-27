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

class BattlePhaseTest extends TestCase
{
    public function testFasterAttackerDestroysDefendersBeforeTheyFire(): void
    {
        // Artillery attack at speed 140, defending soldiers fire at speed 110
        $attackingArtillery = $this->createFleetUnit(GameUnitEnum::ARTILLERY, 10);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 10);

        $battlePhase = $this->startGroundPhase([$attackingArtillery], [$defendingSoldiers]);

        self::assertSame([], $battlePhase->getDefenderGameUnits());
        self::assertSame(0, $battlePhase->getDefensePower());
        self::assertSame(10, $attackingArtillery->getAmount());
        self::assertNotContains(
            'Defending Soldiers fire with 450 defense power',
            $battlePhase->getBattleLog()
        );
    }

    public function testFasterDefenderFiresBeforeSlowerAttacker(): void
    {
        // Defending artillery fire at speed 140 and kill 6 attackers before they fire at speed 110
        $attackingSoldiers = $this->createFleetUnit(GameUnitEnum::SOLDIER, 100);
        $defendingArtillery = $this->createStackableUnit(GameUnitEnum::ARTILLERY, 1);

        $battlePhase = $this->startGroundPhase([$attackingSoldiers], [$defendingArtillery]);

        self::assertSame(94, $attackingSoldiers->getAmount());
        self::assertSame([], $battlePhase->getDefenderGameUnits());
        self::assertSame(
            [
                'Starting ground Battle Phase',
                'Defending Artillery fire with 262 defense power',
                '6 attacking Soldiers died in the fight',
                'Attacking Soldiers fire with 3384 attack power',
                'All defending Artillery died in the fight',
            ],
            $battlePhase->getBattleLog()
        );
    }

    public function testUnitsWithEqualSpeedFireSimultaneously(): void
    {
        // A mirror match: soldiers attack and defend both at speed 110
        $attackingSoldiers = $this->createFleetUnit(GameUnitEnum::SOLDIER, 20);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 10);

        $battlePhase = $this->startGroundPhase([$attackingSoldiers], [$defendingSoldiers]);

        // 450 defense power kills 11 soldiers (40 health), while the full 720 attack power kills all 10 defenders
        self::assertSame(9, $attackingSoldiers->getAmount());
        self::assertSame([], $battlePhase->getDefenderGameUnits());
    }

    public function testPowerBelowOneKillCarriesOverToNextSpeedTier(): void
    {
        // 1215 power from 27 soldiers at speed 110 is just short of a patrol boat's 1225 health pool; the
        // mine sweeper's 10 at speed 100 adds the kill before the patrol boat fires at speed 40
        $attackingPatrolBoat = $this->createFleetUnit(GameUnitEnum::PATROL_BOAT, 1);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 27);
        $defendingMineSweeper = $this->createStackableUnit(GameUnitEnum::MINE_SWEEPER, 1);

        $battlePhase = $this->startGroundPhase([$attackingPatrolBoat], [$defendingSoldiers, $defendingMineSweeper]);

        self::assertSame([], $battlePhase->getAttackerGameUnits());
        self::assertContains('Defending Soldiers fire with 1215 defense power', $battlePhase->getBattleLog());
        self::assertContains('Defending Mine Sweepers fire with 10 defense power', $battlePhase->getBattleLog());
        self::assertSame(27, $defendingSoldiers->getAmount());
    }

    public function testDefenderDamageMultiplierReducesAttackPower(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 10);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 100);

        $battlePhase = $this->startGroundPhase([$attackingTanks], [$defendingSoldiers], 0.5);

        self::assertContains('47 defending Soldiers died in the fight', $battlePhase->getBattleLog());
        self::assertContains(
            "Defender's defensive network reduces incoming damage from 3800 to 1900",
            $battlePhase->getBattleLog()
        );
    }

    public function testLowMoraleWeakensAttackers(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 10);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 100);

        $battlePhase = $this->startGroundPhase(
            [$attackingTanks],
            [$defendingSoldiers],
            strengthMultipliers: [spl_object_id($attackingTanks) => 0.5]
        );

        // Half of the 3800 attack power, as with a defensive network halving the damage
        self::assertContains('47 defending Soldiers died in the fight', $battlePhase->getBattleLog());
        self::assertContains(
            'Defending Soldiers fire with 4500 defense power, attacking Tanks fire with 1900 attack power',
            $battlePhase->getBattleLog()
        );
    }

    public function testLowMoraleWeakensDefendingUnitsButNotBuildings(): void
    {
        $soldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 100);
        $antiAircraftGun = WorldRegionLeveledUnit::create(new WorldRegion(), GameUnitEnum::ANTI_AIRCRAFT_GUN, 1, 1500);
        $antiAircraftGunOnly = BattlePhase::factory(
            BattlePhase::GROUND_PHASE,
            [],
            [$antiAircraftGun],
            new GameUnitRegistry()
        );
        $soldiersOnly = BattlePhase::factory(BattlePhase::GROUND_PHASE, [], [$soldiers], new GameUnitRegistry());

        $battlePhase = BattlePhase::factory(
            BattlePhase::GROUND_PHASE,
            [],
            [$soldiers, $antiAircraftGun],
            new GameUnitRegistry(),
            1.0,
            [spl_object_id($soldiers) => 0.5, spl_object_id($antiAircraftGun) => 0.5]
        );

        self::assertGreaterThan(0, $antiAircraftGunOnly->getDefensePower());
        self::assertSame(
            intdiv($soldiersOnly->getDefensePower(), 2) + $antiAircraftGunOnly->getDefensePower(),
            $battlePhase->getDefensePower()
        );
    }

    public function testLeveledBuildingWithoutPowerIsNotFiredAt(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 10);
        $barrack = WorldRegionLeveledUnit::create(new WorldRegion(), GameUnitEnum::BARRACK, 1, 6000);

        $battlePhase = $this->startGroundPhase([$attackingTanks], [$barrack]);

        self::assertSame(6000, $barrack->getHealth());
        self::assertSame(0, $battlePhase->getDefensePower());
        self::assertContains('No targets for attacking Tanks', $battlePhase->getBattleLog());
    }

    public function testPhaseWithoutPowerHasNoResistance(): void
    {
        $battlePhase = $this->startGroundPhase([], []);

        self::assertSame(
            ['Starting ground Battle Phase', 'No resistance in this battle phase...'],
            $battlePhase->getBattleLog()
        );
    }

    /**
     * @param FleetUnit[] $attackerGameUnits
     * @param array<WorldRegionStackableUnit|WorldRegionLeveledUnit> $defenderGameUnits
     * @param array<int, float> $strengthMultipliers
     */
    private function startGroundPhase(
        array $attackerGameUnits,
        array $defenderGameUnits,
        float $defenderDamageMultiplier = 1.0,
        array $strengthMultipliers = []
    ): BattlePhase {
        $battlePhase = BattlePhase::factory(
            BattlePhase::GROUND_PHASE,
            $attackerGameUnits,
            $defenderGameUnits,
            new GameUnitRegistry(),
            $defenderDamageMultiplier,
            $strengthMultipliers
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
}
