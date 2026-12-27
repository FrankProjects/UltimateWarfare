<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\OperationEngine;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation;
use FrankProjects\UltimateWarfare\Entity\Operation\BomberAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\StrategicBomberAttackOperation;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationInterface;

class BomberAttackTest extends OperationTestCase
{
    public function testBombersDestroyTheToughestBuildingsFirst(): void
    {
        $this->addBase(10);

        $this->createAttack(100)->processSuccess();

        // 100 x 900 x 50% = 45000 power: 2 levels (20%) of 20000, and 5000 damage the Harbor
        self::assertSame(8, $this->target->getUnitLevel(GameUnitEnum::MISSILE_FACTORY));
        self::assertSame(80000, $this->target->getLeveledUnit(GameUnitEnum::MISSILE_FACTORY)?->getHealth());
        self::assertSame(10, $this->target->getUnitLevel(GameUnitEnum::HARBOR));
        self::assertSame(67500, $this->target->getLeveledUnit(GameUnitEnum::HARBOR)?->getHealth());
        self::assertSame(100, $this->getAircraftLeft());
        self::assertStringContainsString(
            'destroyed 2 levels of the Missile Factory, damaged the Harbor.',
            $this->report
        );
        self::assertStringNotContainsString('Attacker', $this->report);
    }

    public function testBombsLeftGoToTheNextBuilding(): void
    {
        $this->addBase(5);

        $this->createAttack(100)->processSuccess();

        self::assertSame(4, $this->target->getUnitLevel(GameUnitEnum::MISSILE_FACTORY));
        self::assertSame(4, $this->target->getUnitLevel(GameUnitEnum::HARBOR));
    }

    public function testInterceptedBombersDealHalfDamageAndLoseTwiceAsMany(): void
    {
        $this->addBase(10);
        $this->addAirDefence();

        $this->createAttack(100)->processFailed();

        // 149500 air defence against 208000 health: 12.5% of the Bombers
        self::assertSame(87, $this->getAircraftLeft());
        self::assertSame(9, $this->target->getUnitLevel(GameUnitEnum::MISSILE_FACTORY));
        self::assertStringContainsString('Attacker', $this->report);
    }

    public function testAirDefenceFiresAtBombersThatAreNotIntercepted(): void
    {
        $this->addBase(10);
        $this->addAirDefence();

        $this->createAttack(100)->processSuccess();

        self::assertSame(94, $this->getAircraftLeft());
    }

    public function testRadarStationStrengthensTheAirDefence(): void
    {
        $this->addBase(10);
        $this->addAirDefence();
        $this->addBuilding(GameUnitEnum::RADAR_STATION, 10);

        $this->createAttack(100)->processFailed();

        // Level 10 doubles the air defence: 299000 against 208000 health is 17.7%
        self::assertSame(82, $this->getAircraftLeft());
    }

    public function testStrategicBombersUseTheirOwnStats(): void
    {
        $this->addBase(10);
        $this->addAirDefence();

        $this->createAttack(20, new StrategicBomberAttackOperation())->processFailed();

        self::assertSame(18, $this->getAircraftLeft());
        self::assertSame(9, $this->target->getUnitLevel(GameUnitEnum::MISSILE_FACTORY));
        self::assertStringContainsString('launched a Strategic Bomber Attack', $this->report);
    }

    public function testLastLevelRemovesTheBuilding(): void
    {
        $this->addBuilding(GameUnitEnum::BARRACK, 1);

        $this->createAttack(27)->processSuccess();

        self::assertNull($this->target->getLeveledUnit(GameUnitEnum::BARRACK));
    }

    public function testDamageOfSmallAttacksAddsUp(): void
    {
        $this->addBuilding(GameUnitEnum::BARRACK, 5);

        // 20 x 900 x 50% = 9000 power, less than the 12000 of a level
        $this->createAttack(20)->processSuccess();

        self::assertSame(5, $this->target->getUnitLevel(GameUnitEnum::BARRACK));
        self::assertSame(25500, $this->target->getLeveledUnit(GameUnitEnum::BARRACK)?->getHealth());
        self::assertStringContainsString('and damaged the Barrack.', $this->report);

        $this->createAttack(20)->processSuccess();

        self::assertSame(4, $this->target->getUnitLevel(GameUnitEnum::BARRACK));
        self::assertSame(21000, $this->target->getLeveledUnit(GameUnitEnum::BARRACK)?->getHealth());
    }

    public function testSingleInterceptedBomberStillDamagesABuilding(): void
    {
        $this->addBuilding(GameUnitEnum::BARRACK, 1);

        $this->createAttack(1)->processFailed();

        self::assertSame(5888, $this->target->getLeveledUnit(GameUnitEnum::BARRACK)?->getHealth());
    }

    public function testAttackWithoutSpecialBuildingsIsRefused(): void
    {
        $this->addBuilding(GameUnitEnum::ANTI_AIRCRAFT_GUN, 10);

        $this->expectExceptionMessage('There are no special buildings in this region to attack!');

        $this->createAttack(100)->execute();
    }

    private function addBase(int $level): void
    {
        $this->addBuilding(GameUnitEnum::HARBOR, $level);
        $this->addBuilding(GameUnitEnum::MISSILE_FACTORY, $level);
    }

    private function addAirDefence(): void
    {
        $this->addBuilding(GameUnitEnum::ANTI_AIRCRAFT_GUN, 10);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::FIGHTER, 50);
    }

    private function getAircraftLeft(): int
    {
        $aircraft = 0;
        foreach ($this->source->getWorldRegionStackableUnits() as $unit) {
            $aircraft += $unit->getAmount();
        }

        return $aircraft;
    }

    private function createAttack(
        int $aircraft,
        Operation $operation = new BomberAttackOperation()
    ): OperationInterface {
        return $this->createOperation($operation, $aircraft);
    }
}
