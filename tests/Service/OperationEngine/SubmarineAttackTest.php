<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\OperationEngine;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation\SubmarineAttackOperation;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationInterface;

class SubmarineAttackTest extends OperationTestCase
{
    public function testUndetectedSubmarinesDamageAllShipsWithoutLosses(): void
    {
        $this->addFleet();

        $this->createAttack(20)->processSuccess();

        // 20 x 11500 x 50% = 115000 power against 836300 health: 13.8% of every type of ship
        self::assertSame(
            ['DESTROYER' => 43, 'CRUISER' => 9, 'PATROL_BOAT' => 17, 'SUBMARINE' => 4, 'SOLDIER' => 100],
            $this->getUnits($this->target)
        );
        self::assertSame(['SUBMARINE' => 20], $this->getUnits($this->source));
        self::assertStringContainsString('7 Destroyers, 1 Cruiser, 3 Patrol boats, 1 Submarine', $this->report);
        self::assertStringNotContainsString('Attacker', $this->report);
    }

    public function testDetectedSubmarinesDealHalfDamageAndAreFiredAt(): void
    {
        $this->addFleet();

        $this->createAttack(50)->processFailed();

        self::assertSame(
            ['DESTROYER' => 42, 'CRUISER' => 8, 'PATROL_BOAT' => 17, 'SUBMARINE' => 4, 'SOLDIER' => 100],
            $this->getUnits($this->target)
        );
        // 563000 defence against 575000 attack: 14.8% of the Submarines
        self::assertSame(['SUBMARINE' => 43], $this->getUnits($this->source));
        self::assertStringContainsString('Attacker', $this->report);
    }

    public function testOverkillSinksAtMost30PercentOfTheShips(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::DESTROYER, 50);

        $this->createAttack(1000)->processSuccess();

        self::assertSame(['DESTROYER' => 35], $this->getUnits($this->target));
    }

    public function testDetectionSinksAtMost30PercentOfTheSubmarines(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::CRUISER, 500);

        $this->createAttack(10)->processFailed();

        self::assertSame(['SUBMARINE' => 7], $this->getUnits($this->source));
    }

    public function testLastShipCanBeSunkAndIsRemoved(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::DESTROYER, 1);

        $this->createAttack(2)->processSuccess();

        self::assertSame([], $this->getUnits($this->target));
    }

    public function testTooFewSubmarinesSinkNothing(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::CRUISER, 1);

        $this->createAttack(1)->processSuccess();

        self::assertSame(['CRUISER' => 1], $this->getUnits($this->target));
        self::assertStringContainsString('no ships', $this->report);
    }

    public function testAttackWithoutShipsIsRefused(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 100);

        $this->expectExceptionMessage('There are no ships in this region to attack!');

        $this->createAttack(10)->execute();
    }

    private function addFleet(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::DESTROYER, 50);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::CRUISER, 10);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::PATROL_BOAT, 20);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SUBMARINE, 5);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 100);
    }

    private function createAttack(int $submarines): OperationInterface
    {
        return $this->createOperation(new SubmarineAttackOperation(), $submarines);
    }
}
