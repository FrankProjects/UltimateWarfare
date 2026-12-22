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
        // Tanks attack at speed 135, defending soldiers fire at speed 110
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 10);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 10);

        $battlePhase = $this->startGroundPhase([$attackingTanks], [$defendingSoldiers]);

        self::assertSame([], $battlePhase->getDefenderGameUnits());
        self::assertSame(0, $battlePhase->getDefensePower());
        self::assertSame(10, $attackingTanks->getAmount());
        self::assertNotContains(
            'Defending Soldiers fire with 140 defense power',
            $battlePhase->getBattleLog()
        );
    }

    public function testFasterDefenderFiresBeforeSlowerAttacker(): void
    {
        // Defending tanks fire at speed 135 and kill 11 attackers before they fire at speed 110
        $attackingSoldiers = $this->createFleetUnit(GameUnitEnum::SOLDIER, 100);
        $defendingTanks = $this->createStackableUnit(GameUnitEnum::TANK, 1);

        $battlePhase = $this->startGroundPhase([$attackingSoldiers], [$defendingTanks]);

        self::assertSame(89, $attackingSoldiers->getAmount());
        self::assertSame([], $battlePhase->getDefenderGameUnits());
        self::assertSame(
            [
                'Starting ground Battle Phase',
                'Defending Tanks fire with 475 defense power',
                '11 attacking Soldiers died in the fight',
                'Attacking Soldiers fire with 3204 attack power',
                'All defending Tanks died in the fight',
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
        // 2070 power from 46 soldiers at speed 110 is just short of a bomber's 2080 health pool; the
        // fighter's 18 close air support at speed 100 adds the kill before the bomber fires at speed 60
        $attackingBomber = $this->createFleetUnit(GameUnitEnum::BOMBER, 1);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 46);
        $defendingFighter = $this->createStackableUnit(GameUnitEnum::FIGHTER, 1);

        $battlePhase = $this->startGroundPhase([$attackingBomber], [$defendingSoldiers, $defendingFighter]);

        self::assertSame([], $battlePhase->getAttackerGameUnits());
        self::assertContains('Defending Soldiers fire with 2070 defense power', $battlePhase->getBattleLog());
        self::assertContains('Defending Fighters fire with 18 defense power', $battlePhase->getBattleLog());
        self::assertSame(46, $defendingSoldiers->getAmount());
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
        self::assertContains('Attacking Tanks fire with 1900 attack power', $battlePhase->getBattleLog());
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
