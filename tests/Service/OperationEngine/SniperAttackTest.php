<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\OperationEngine;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation\SniperAttackOperation;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationInterface;

class SniperAttackTest extends OperationTestCase
{
    public function testUndetectedSnipersKillAllTypesOfTroopsOnFoot(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 1000);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SNIPER, 100);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::MINE_SWEEPER, 50);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::TANK, 10);

        $this->createAttack(50)->processSuccess();

        // 150 kills on 1150 troops on foot: 13% of every type
        self::assertSame(
            ['SOLDIER' => 870, 'SNIPER' => 87, 'MINE_SWEEPER' => 43, 'TANK' => 10],
            $this->getUnits($this->target)
        );
        self::assertSame(['SNIPER' => 50], $this->getUnits($this->source));
        self::assertStringContainsString('130 Soldiers, 13 Snipers, 7 Mine', $this->report);
        self::assertStringNotContainsString('Attacker', $this->report);
    }

    public function testSnipersKillAtMost30PercentOfTheTroops(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 1000);

        $this->createAttack(5000)->processSuccess();

        self::assertSame(['SOLDIER' => 700], $this->getUnits($this->target));
    }

    public function testDetectedSnipersKillHalfAndAreHuntedDown(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 1000);

        $this->createAttack(100)->processFailed();

        self::assertSame(['SOLDIER' => 850], $this->getUnits($this->target));
        // 1000 Soldiers against 100 Snipers worth 300: 23.1% of the Snipers
        self::assertSame(['SNIPER' => 77], $this->getUnits($this->source));
        self::assertStringContainsString('Attacker', $this->report);
    }

    public function testEnemySnipersAreBetterHunters(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 100);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SNIPER, 100);

        $this->createAttack(100)->processFailed();

        // 100 Soldiers and 100 Snipers are worth 400 against 300: 17.1%
        self::assertSame(['SNIPER' => 83], $this->getUnits($this->source));
    }

    public function testBunkerProtectsShelteredTroops(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 1000);
        $this->addBuilding(GameUnitEnum::BUNKER, 5);

        $this->createAttack(100)->processSuccess();

        // Half of the troops is sheltered and takes half the losses: 225 instead of 300 kills
        self::assertSame(['SOLDIER' => 775], $this->getUnits($this->target));
    }

    public function testLastSoldierCanBeKilledAndIsRemoved(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 1);

        $this->createAttack(1)->processSuccess();

        self::assertSame([], $this->getUnits($this->target));
    }

    public function testAttackWithoutTroopsOnFootIsRefused(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::TANK, 10);

        $this->expectExceptionMessage('There are no troops in this region snipers can attack!');

        $this->createAttack(10)->execute();
    }

    private function createAttack(int $snipers): OperationInterface
    {
        return $this->createOperation(new SniperAttackOperation(), $snipers);
    }
}
