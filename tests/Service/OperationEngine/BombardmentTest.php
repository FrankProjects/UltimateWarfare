<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\OperationEngine;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation;
use FrankProjects\UltimateWarfare\Entity\Operation\ArtilleryBombardmentOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\NavalBombardmentOperation;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;

class BombardmentTest extends OperationTestCase
{
    public function testTroopsShareTheDamageAndArtilleryFiresBack(): void
    {
        $this->addArmy();

        $this->bombard(100);

        // 100 x 210 x 50% = 10500 power against 96400 health: 10.9% of every type
        self::assertSame(['SOLDIER' => 891, 'TANK' => 89, 'ARTILLERY' => 45], $this->getUnits($this->target));
        // 13100 artillery defence against 21000 attack: 11.5% of the guns
        self::assertSame(['ARTILLERY' => 88], $this->getUnits($this->source));
        self::assertStringContainsString('Attacker bombarded', $this->report);
        self::assertStringContainsString('destroyed 109 Soldiers, 11 Tanks, 5 Artillery', $this->report);
    }

    public function testBunkerTakesFirepowerAndProtectsTroops(): void
    {
        $this->addArmy();
        $this->addBuilding(GameUnitEnum::BUNKER, 5);

        $this->bombard(100);

        // A level 5 bunker prevents 37% of the troop losses
        self::assertSame(['SOLDIER' => 946, 'TANK' => 95, 'ARTILLERY' => 47], $this->getUnits($this->target));
        self::assertSame(27375, $this->target->getLeveledUnit(GameUnitEnum::BUNKER)?->getHealth());
        self::assertStringContainsString('damaged the Bunker', $this->report);
    }

    public function testDestroysAtMost20PercentAndLosesNoGunsWithoutEnemyArtillery(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 1000);

        $this->bombard(1000);

        self::assertSame(['SOLDIER' => 800], $this->getUnits($this->target));
        self::assertSame(['ARTILLERY' => 1000], $this->getUnits($this->source));
    }

    public function testShipsAndAircraftAreNotHit(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 10);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::FIGHTER, 10);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::PATROL_BOAT, 10);

        $this->bombard(100);

        self::assertSame(['SOLDIER' => 8, 'FIGHTER' => 10, 'PATROL_BOAT' => 10], $this->getUnits($this->target));
    }

    public function testAllFirepowerHitsDefensesWithoutTroops(): void
    {
        $this->addBuilding(GameUnitEnum::BUNKER, 1);
        $this->addBuilding(GameUnitEnum::ANTI_AIRCRAFT_GUN, 5);

        $this->bombard(100);

        self::assertNull($this->target->getLeveledUnit(GameUnitEnum::BUNKER));
        self::assertSame(5500, $this->target->getLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN)?->getHealth());
    }

    public function testSnipersAreAsToughAsSoldiers(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SNIPER, 100);

        $this->bombard(1);

        // 105 power against 100 x 40 health: 2.6%
        self::assertSame(['SNIPER' => 97], $this->getUnits($this->target));
    }

    public function testCruisersBombardCoastalRegions(): void
    {
        $this->addArmy();
        $this->adjacentRegions = [
            WorldRegion::createForWorld(new World(), 2, 0, 0, WorldRegion::TYPE_WATER, 0),
        ];

        $this->bombard(10, new NavalBombardmentOperation());

        self::assertSame(['SOLDIER' => 844, 'TANK' => 84, 'ARTILLERY' => 42], $this->getUnits($this->target));
        self::assertSame(['CRUISER' => 9], $this->getUnits($this->source));
    }

    public function testCruisersCanNotBombardInlandRegions(): void
    {
        $this->addArmy();

        $this->expectExceptionMessage('Ships can only bombard coastal land regions!');

        $this->bombard(10, new NavalBombardmentOperation());
    }

    public function testBombardmentWithoutTargetsIsRefused(): void
    {
        $this->addBuilding(GameUnitEnum::HARBOR, 5);

        $this->expectExceptionMessage('There are no ground troops or defenses in this region to bombard!');

        $this->bombard(10);
    }

    private function addArmy(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 1000);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::TANK, 100);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::ARTILLERY, 50);
    }

    private function bombard(int $guns, Operation $operation = new ArtilleryBombardmentOperation()): void
    {
        $this->createOperation($operation, $guns)->execute();
    }
}
