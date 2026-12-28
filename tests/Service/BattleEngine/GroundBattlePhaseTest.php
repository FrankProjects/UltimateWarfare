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
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattleResult;
use PHPUnit\Framework\TestCase;

class GroundBattlePhaseTest extends TestCase
{
    public function testMinesDetonateOnTroopsWithArmorPiercingPower(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 100);
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 5);
        $mineField = $this->createLeveledUnit(GameUnitEnum::MINE_FIELD, 10, 2500);

        $battlePhase = $this->startGroundPhase([$attackingTanks, $attackingFighters], [$mineField]);

        // 10000 power ignores tank armor: 153 damage per tank. Fighters are not troops and are unharmed.
        self::assertSame(35, $attackingTanks->getAmount());
        self::assertSame(5, $attackingFighters->getAmount());
        self::assertSame(
            [
                'Starting ground Battle Phase',
                'Attacking aircraft support the ground attack at 100% air superiority',
                'Defending Mine Field (level 10) detonates with 10000 armor-piercing power',
                '65 attacking Tanks died in the fight',
                'Defending Mine Field (level 10) has 1250 mine health left',
                'Attacking Tanks, Fighters fire with 13800 attack power',
                'defending Mine Field (level 10) was destroyed',
            ],
            $battlePhase->getBattleLog()
        );
    }

    public function testDamagedMineFieldDetonatesWeakerAndIsSpent(): void
    {
        $attackingSoldiers = $this->createFleetUnit(GameUnitEnum::SOLDIER, 200);
        $mineField = $this->createLeveledUnit(GameUnitEnum::MINE_FIELD, 10, 1250);

        $battlePhase = $this->startGroundPhase([$attackingSoldiers], [$mineField]);

        // Half health detonates with 5000 power and spends the remaining mines
        self::assertSame(75, $attackingSoldiers->getAmount());
        self::assertSame([], $battlePhase->getDefenderGameUnits());
        self::assertContains('Defending Mine Field (level 10) has no mines left', $battlePhase->getBattleLog());
    }

    public function testMineSweepersClearMinesBeforeDetonation(): void
    {
        $attackingSweepers = $this->createFleetUnit(GameUnitEnum::MINE_SWEEPER, 80);
        $mineField = $this->createLeveledUnit(GameUnitEnum::MINE_FIELD, 10, 2500);

        $battlePhase = $this->startGroundPhase([$attackingSweepers], [$mineField]);

        // 2000 mines cleared leaves 20% of the field: 2000 power kills 37 sweepers of 53 health
        self::assertSame(43, $attackingSweepers->getAmount());
        self::assertContains('Attacking Mine Sweepers clear 2000 mines', $battlePhase->getBattleLog());
        self::assertContains(
            'Defending Mine Field (level 10) detonates with 2000 armor-piercing power',
            $battlePhase->getBattleLog()
        );
    }

    public function testEnoughMineSweepersClearTheMineField(): void
    {
        $attackingSweepers = $this->createFleetUnit(GameUnitEnum::MINE_SWEEPER, 100);
        $mineField = $this->createLeveledUnit(GameUnitEnum::MINE_FIELD, 10, 2500);

        $battlePhase = $this->startGroundPhase([$attackingSweepers], [$mineField]);

        self::assertSame(100, $attackingSweepers->getAmount());
        self::assertSame([], $battlePhase->getDefenderGameUnits());
        self::assertSame(
            [
                'Starting ground Battle Phase',
                'Attacking Mine Sweepers clear 2500 mines',
                'Defending Mine Field (level 10) was cleared',
                'No targets for attacking Mine Sweepers',
            ],
            $battlePhase->getBattleLog()
        );
    }

    public function testMineFieldDoesNotFireInSpeedTiersButCountsAsDefense(): void
    {
        $mineField = $this->createLeveledUnit(GameUnitEnum::MINE_FIELD, 10, 2500);

        $battlePhase = $this->startGroundPhase([], [$mineField]);

        self::assertSame(10000, $battlePhase->getDefensePower());
        self::assertSame(2500, $mineField->getHealth());
        self::assertSame(
            ['Starting ground Battle Phase', 'No resistance in this battle phase...'],
            $battlePhase->getBattleLog()
        );
    }

    public function testBunkerReducesDamageToTroops(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 2);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 50);
        $bunker = $this->createLeveledUnit(GameUnitEnum::BUNKER, 1, 6000);

        $battlePhase = $this->startGroundPhase([$attackingTanks], [$defendingSoldiers, $bunker]);

        // The soldiers take 75% of 760 attack power: 14 die instead of 19
        self::assertSame(36, $defendingSoldiers->getAmount());
        self::assertContains(
            'Defending Bunker (level 1) reduces the damage to defending troops by 25%',
            $battlePhase->getBattleLog()
        );
    }

    public function testBunkerProtectionScalesWithTheSizeOfTheArmy(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 200);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 5000);
        $bunker = $this->createLeveledUnit(GameUnitEnum::BUNKER, 10, 60000);

        $this->startGroundPhase([$attackingTanks], [$defendingSoldiers, $bunker]);

        // The soldiers take 48% of 76000 attack power
        self::assertSame(4088, $defendingSoldiers->getAmount());
    }

    public function testDamagedBunkerProtectsLess(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 4);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 200);
        $bunker = $this->createLeveledUnit(GameUnitEnum::BUNKER, 2, 6000);

        $battlePhase = $this->startGroundPhase([$attackingTanks], [$defendingSoldiers, $bunker]);

        // A level 2 bunker at half health prevents 14% instead of 28% of 1520 attack power
        self::assertSame(168, $defendingSoldiers->getAmount());
        self::assertContains(
            'Defending Bunker (level 2) reduces the damage to defending troops by 14%',
            $battlePhase->getBattleLog()
        );
    }

    public function testArtilleryBombardsBunkerIgnoringArmor(): void
    {
        $attackingArtillery = $this->createFleetUnit(GameUnitEnum::ARTILLERY, 2);
        $attackingTank = $this->createFleetUnit(GameUnitEnum::TANK, 1);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 100);
        $bunker = $this->createLeveledUnit(GameUnitEnum::BUNKER, 1, 6000);

        $battlePhase = $this->startGroundPhase([$attackingArtillery, $attackingTank], [$defendingSoldiers, $bunker]);

        // The barrage takes 420 of the bunker's 6000 health before the fight, so it prevents 23.25%
        // instead of 25% of the tank's 380 attack power; the bunker has no defence, so it is not fired at.
        self::assertSame(93, $defendingSoldiers->getAmount());
        self::assertSame(5580, $bunker->getHealth());
        self::assertContains(
            'Attacking Artillery bombard the defending Bunker (level 1) for 420 damage',
            $battlePhase->getBattleLog()
        );
        self::assertContains(
            'Defending Bunker (level 1) reduces the damage to defending troops by 23%',
            $battlePhase->getBattleLog()
        );
    }

    public function testVolleyIsSplitBetweenUnitGroupsByHealthPool(): void
    {
        $attackingSoldiers = $this->createFleetUnit(GameUnitEnum::SOLDIER, 94);
        $attackingArtillery = $this->createFleetUnit(GameUnitEnum::ARTILLERY, 39);
        $defendingTanks = $this->createStackableUnit(GameUnitEnum::TANK, 26);

        $battlePhase = $this->startGroundPhase([$attackingSoldiers, $attackingArtillery], [$defendingTanks]);

        // The artillery strike first (speed 140) with 8190 attack power: 17 tanks of 459 die. The 9 left fire
        // 4275 defense power, split by health pool (3760 soldiers, 8190 artillery): 1345 kills 33 soldiers of
        // 40 and 2929 kills 13 artillery of 210, instead of each group taking 4275. The soldiers leave 1 tank.
        self::assertSame(61, $attackingSoldiers->getAmount());
        self::assertSame(26, $attackingArtillery->getAmount());
        self::assertSame(1, $defendingTanks->getAmount());
        self::assertSame([$defendingTanks], array_values($battlePhase->getDefenderGameUnits()));
    }

    public function testDefendingArtilleryFireBeforeAttackingTanks(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 10);
        $defendingArtillery = $this->createStackableUnit(GameUnitEnum::ARTILLERY, 10);

        $battlePhase = $this->startGroundPhase([$attackingTanks], [$defendingArtillery]);

        // The artillery fire 2620 defense power at speed 140, killing 5 tanks of 459 before they fire 1900
        // attack power at speed 110, killing 9 artillery of 210
        self::assertSame(5, $attackingTanks->getAmount());
        self::assertSame(1, $defendingArtillery->getAmount());
        self::assertSame(
            [
                'Starting ground Battle Phase',
                'Defending Artillery fire with 2620 defense power',
                '5 attacking Tanks died in the fight',
                'Attacking Tanks fire with 1900 attack power',
                '9 defending Artillery died in the fight',
            ],
            $battlePhase->getBattleLog()
        );
    }

    public function testArtilleryBombardBunkerBeforeMineFieldDetonates(): void
    {
        $attackingArtillery = $this->createFleetUnit(GameUnitEnum::ARTILLERY, 10);
        $attackingSoldiers = $this->createFleetUnit(GameUnitEnum::SOLDIER, 100);
        $bunker = $this->createLeveledUnit(GameUnitEnum::BUNKER, 1, 6000);
        $mineField = $this->createLeveledUnit(GameUnitEnum::MINE_FIELD, 1, 250);

        $battlePhase = $this->startGroundPhase([$attackingArtillery, $attackingSoldiers], [$bunker, $mineField]);

        $battleLog = $battlePhase->getBattleLog();
        $bombardment = array_search(
            'Attacking Artillery bombard the defending Bunker (level 1) for 2100 damage',
            $battleLog,
            true
        );
        $detonation = array_search(
            'Defending Mine Field (level 1) detonates with 1000 armor-piercing power',
            $battleLog,
            true
        );
        self::assertIsInt($bombardment);
        self::assertIsInt($detonation);
        self::assertLessThan($detonation, $bombardment);
        self::assertSame(3900, $bunker->getHealth());
    }

    public function testBunkerWithoutTroopsDoesNotHoldTheRegion(): void
    {
        $attackingSoldiers = $this->createFleetUnit(GameUnitEnum::SOLDIER, 10);
        $bunker = $this->createLeveledUnit(GameUnitEnum::BUNKER, 3, 18000);

        $battlePhase = $this->startGroundPhase([$attackingSoldiers], [$bunker]);

        self::assertSame(0, $battlePhase->getDefensePower());
        self::assertSame(10, $attackingSoldiers->getAmount());
        self::assertSame([], $battlePhase->getDefendersWithPower());
    }

    public function testSeaMinesDoNotHoldACoastalRegionAgainstTroops(): void
    {
        $attackerGameUnits = [$this->createFleetUnit(GameUnitEnum::SOLDIER, 10)];
        $defenderGameUnits = [$this->createLeveledUnit(GameUnitEnum::SEA_MINE, 5, 125)];

        $battlePhases = [];
        foreach ([BattlePhase::AIR_PHASE, BattlePhase::SEA_PHASE, BattlePhase::GROUND_PHASE] as $name) {
            $battlePhase = BattlePhase::factory($name, $attackerGameUnits, $defenderGameUnits, new GameUnitRegistry());
            $battlePhase->startBattlePhase();
            $attackerGameUnits = $battlePhase->getAttackerGameUnits();
            $defenderGameUnits = $battlePhase->getDefenderGameUnits();
            $battlePhases[] = $battlePhase;
        }

        // Sea Mines only defend in the sea phase: they are no ground target and have no ground defence
        self::assertTrue((new BattleResult($battlePhases))->hasWon());
        self::assertSame(10, $attackerGameUnits[0]->getAmount());
    }

    public function testDefendersWithPowerListsWhatHoldsTheRegion(): void
    {
        $attackingSoldiers = $this->createFleetUnit(GameUnitEnum::SOLDIER, 1);
        $antiAircraftGun = $this->createLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN, 3, 4500);
        $bunker = $this->createLeveledUnit(GameUnitEnum::BUNKER, 3, 18000);

        $battlePhase = $this->startGroundPhase([$attackingSoldiers], [$antiAircraftGun, $bunker]);

        self::assertSame(['Anti Aircraft Gun (level 3)'], $battlePhase->getDefendersWithPower());
    }

    public function testDamagedMineFieldHasLessDefensePower(): void
    {
        $fullMineField = $this->createLeveledUnit(GameUnitEnum::MINE_FIELD, 2, 500);
        $halfMineField = $this->createLeveledUnit(GameUnitEnum::MINE_FIELD, 2, 250);

        $full = BattlePhase::factory(BattlePhase::GROUND_PHASE, [], [$fullMineField], new GameUnitRegistry());
        $half = BattlePhase::factory(BattlePhase::GROUND_PHASE, [], [$halfMineField], new GameUnitRegistry());

        self::assertSame(2000, $full->getDefensePower());
        self::assertSame(1000, $half->getDefensePower());
    }

    public function testArtilleryCanDestroyBunker(): void
    {
        $attackingArtillery = $this->createFleetUnit(GameUnitEnum::ARTILLERY, 30);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 100);
        $bunker = $this->createLeveledUnit(GameUnitEnum::BUNKER, 1, 6000);

        $battlePhase = $this->startGroundPhase([$attackingArtillery], [$defendingSoldiers, $bunker]);

        self::assertSame([$defendingSoldiers], array_values($battlePhase->getDefenderGameUnits()));
        self::assertContains('Defending Bunker (level 1) was destroyed', $battlePhase->getBattleLog());
    }

    public function testArtilleryOnlySpendThePowerNeededToDestroyTheBunker(): void
    {
        $attackingArtillery = $this->createFleetUnit(GameUnitEnum::ARTILLERY, 5);
        $bunker = $this->createLeveledUnit(GameUnitEnum::BUNKER, 1, 1000);

        $battlePhase = $this->startGroundPhase([$attackingArtillery], [$bunker]);

        self::assertSame(
            [
                'Starting ground Battle Phase',
                'Attacking Artillery bombard the defending Bunker (level 1) for 1000 damage',
                'Defending Bunker (level 1) was destroyed',
                'No targets for attacking Artillery',
            ],
            $battlePhase->getBattleLog()
        );
        // The bombardment does not lower the attack power that decides the battle
        self::assertSame(1050, $battlePhase->getAttackPower());
    }

    public function testDefendingAircraftProvideCloseAirSupportWhenTheyHoldTheSkies(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 30);
        $defendingBombers = $this->createStackableUnit(GameUnitEnum::BOMBER, 10);

        $battlePhase = $this->startGroundPhase([$attackingTanks], [$defendingBombers]);

        // The bombers strike first, at speed 140, with their 750 ground defence: 7500 power kills 16 tanks of 459
        // health. The 14 left fire 5320 attack power, which shoots down 2 bombers of 2080 health.
        self::assertSame(8, $defendingBombers->getAmount());
        self::assertSame(14, $attackingTanks->getAmount());
        self::assertSame(
            [
                'Starting ground Battle Phase',
                'Defending aircraft provide close air support at 100% air superiority',
                'Defending Bombers fire with 7500 defense power',
                '16 attacking Tanks died in the fight',
                'Attacking Tanks fire with 5320 attack power',
                '2 defending Bombers died in the fight',
            ],
            $battlePhase->getBattleLog()
        );
        self::assertSame(6000, $battlePhase->getDefensePower());
    }

    public function testAirSupportIsScaledByAirSuperiority(): void
    {
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 10);
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 10);
        $defendingFighters = $this->createStackableUnit(GameUnitEnum::FIGHTER, 10);

        $defendingBombers = $this->createStackableUnit(GameUnitEnum::BOMBER, 10);

        $battlePhase = $this->startGroundPhase(
            [$attackingFighters, $attackingBombers],
            [$defendingFighters, $defendingBombers]
        );

        // 7250 air defence against 6500 air attack: the defender's bombers fire 53% of 7500 ground defence, the
        // attacker's 47% of 9000 ground attack
        self::assertContains(
            'Defending aircraft provide close air support at 53% air superiority',
            $battlePhase->getBattleLog()
        );
        self::assertContains(
            'Attacking aircraft support the ground attack at 47% air superiority',
            $battlePhase->getBattleLog()
        );
        self::assertContains(
            'Defending Bombers fire with 3954 defense power, attacking Bombers fire with 4254 attack power',
            $battlePhase->getBattleLog()
        );
    }

    public function testDefendingAircraftTakeFireAsFarAsTheyHoldTheSkies(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 10);
        $attackingFighters = $this->createFleetUnit(GameUnitEnum::FIGHTER, 30);
        $defendingBombers = $this->createStackableUnit(GameUnitEnum::BOMBER, 10);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 200);

        $battlePhase = $this->startGroundPhase(
            [$attackingTanks, $attackingFighters],
            [$defendingBombers, $defendingSoldiers]
        );

        // 750 air defence against 18000 air attack: 4% air superiority, so the bombers' 20800 health pool
        // counts as 832 against the soldiers' 8000. Of the 6680 of the tanks and fighters (96% of 3000) the
        // soldiers take 6050: 151 die.
        self::assertContains(
            'Defending aircraft provide close air support at 4% air superiority',
            $battlePhase->getBattleLog()
        );
        self::assertContains('151 defending Soldiers died in the fight', $battlePhase->getBattleLog());
    }

    public function testFightersFightOnTheGroundButTakeDoubleDamage(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 10);
        $defendingFighters = $this->createStackableUnit(GameUnitEnum::FIGHTER, 10);

        $battlePhase = $this->startGroundPhase([$attackingTanks], [$defendingFighters]);

        // Both fire at speed 110. 800 defense power kills 1 tank of 459 health, while the tanks' 3800 is doubled and
        // shoots down 6 fighters of 1250 health
        self::assertSame(9, $attackingTanks->getAmount());
        self::assertSame(4, $defendingFighters->getAmount());
        self::assertSame(['Fighters'], $battlePhase->getDefendersWithPower());
    }

    public function testDockedShipsDefendTheRegionButTakeDoubleDamage(): void
    {
        $attackingTanks = $this->createFleetUnit(GameUnitEnum::TANK, 20);
        $defendingSoldiers = $this->createStackableUnit(GameUnitEnum::SOLDIER, 100);
        $dockedDestroyers = $this->createStackableUnit(GameUnitEnum::DESTROYER, 2);

        $battlePhase = $this->startGroundPhase([$attackingTanks], [$defendingSoldiers, $dockedDestroyers]);

        // The destroyers count for half of their 16800 health pool, against 4000 for the soldiers. Of the tanks'
        // 7600 the soldiers take 2451: 61 die. The destroyers' 5148 is doubled, which sinks 1 of 8400 health.
        self::assertSame(39, $defendingSoldiers->getAmount());
        self::assertSame(1, $dockedDestroyers->getAmount());
        self::assertContains('Defending Destroyers fire with 750 defense power', $battlePhase->getBattleLog());
        self::assertSame(['Soldiers', 'Destroyers'], $battlePhase->getDefendersWithPower());
    }

    public function testAntiAircraftGunContestsTheSkies(): void
    {
        $attackingBombers = $this->createFleetUnit(GameUnitEnum::BOMBER, 10);
        $antiAircraftGun = $this->createLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN, 1, 1500);

        $battlePhase = $this->startGroundPhase([$attackingBombers], [$antiAircraftGun]);

        // 3600 air defence against the bombers' 500 air attack: the bombers bomb at 500 / 4100 of 9000
        self::assertContains(
            'Attacking aircraft support the ground attack at 12% air superiority',
            $battlePhase->getBattleLog()
        );
        self::assertContains('Attacking Bombers fire with 1097 attack power', $battlePhase->getBattleLog());
    }

    public function testCloseAirSupportFollowsDefenderMorale(): void
    {
        $defendingBombers = $this->createStackableUnit(GameUnitEnum::BOMBER, 10);

        $battlePhase = BattlePhase::factory(
            BattlePhase::GROUND_PHASE,
            [],
            [$defendingBombers],
            new GameUnitRegistry(),
            1.0,
            [spl_object_id($defendingBombers) => 0.5]
        );

        self::assertSame(3750, $battlePhase->getDefensePower());
    }

    /**
     * Battle report of a region defended by aircraft only, which was captured without any attacker losses
     */
    public function testAircraftDefendRegionAgainstGroundAttack(): void
    {
        $attackerGameUnits = [
            $this->createFleetUnit(GameUnitEnum::TANK, 50),
            $this->createFleetUnit(GameUnitEnum::ARTILLERY, 100),
            $this->createFleetUnit(GameUnitEnum::SOLDIER, 110),
            $this->createFleetUnit(GameUnitEnum::MINE_SWEEPER, 26),
        ];
        $fighters = $this->createStackableUnit(GameUnitEnum::FIGHTER, 259);
        $bombers = $this->createStackableUnit(GameUnitEnum::BOMBER, 96);
        $defenderGameUnits = [
            $fighters,
            $bombers,
            $this->createLeveledUnit(GameUnitEnum::BUNKER, 2, 12000),
            $this->createLeveledUnit(GameUnitEnum::MINE_FIELD, 2, 500),
            $this->createLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN, 2, 3000),
        ];

        $battlePhases = [];
        foreach ([BattlePhase::AIR_PHASE, BattlePhase::SEA_PHASE, BattlePhase::GROUND_PHASE] as $name) {
            $battlePhase = BattlePhase::factory($name, $attackerGameUnits, $defenderGameUnits, new GameUnitRegistry());
            $battlePhase->startBattlePhase();
            $attackerGameUnits = $battlePhase->getAttackerGameUnits();
            $defenderGameUnits = $battlePhase->getDefenderGameUnits();
            $battlePhases[] = $battlePhase;
        }

        self::assertFalse((new BattleResult($battlePhases))->hasWon());
        self::assertSame([], $attackerGameUnits);
        self::assertGreaterThan(0, $fighters->getAmount());
        self::assertGreaterThan(0, $bombers->getAmount());
    }

    /**
     * @param FleetUnit[] $attackerGameUnits
     * @param array<WorldRegionStackableUnit|WorldRegionLeveledUnit> $defenderGameUnits
     */
    private function startGroundPhase(array $attackerGameUnits, array $defenderGameUnits): BattlePhase
    {
        $battlePhase = BattlePhase::factory(
            BattlePhase::GROUND_PHASE,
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
