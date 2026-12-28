<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\OperationEngine;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation\MissileAttackOperation;
use FrankProjects\UltimateWarfare\Entity\ResearchPlayer;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;

class MissileAttackTest extends OperationTestCase
{
    public function testEveryRocketThatGetsThroughDestroysABuilding(): void
    {
        $this->addBuildings();

        $this->launch(100);

        // 62% of 100 rockets, spread over 1000 buildings
        self::assertEqualsWithDelta(938, array_sum($this->getUnits($this->target)), 1);
        self::assertEqualsWithDelta(563, $this->getUnits($this->target)['ECONOMIC_CENTER'], 1);
        self::assertSame([], $this->getUnits($this->source));
        self::assertStringContainsString('Attacker', $this->report);
    }

    public function testDestroysAtMost25PercentOfTheBuildings(): void
    {
        $this->addBuildings();

        $this->launch(10000);

        self::assertSame(['ECONOMIC_CENTER' => 450, 'HOUSE' => 300], $this->getUnits($this->target));
    }

    public function testPopulationWithoutHousesIsLost(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::HOUSE, 100);
        $this->target->setPopulation(50000);

        $this->launch(10000);

        self::assertSame(['HOUSE' => 75], $this->getUnits($this->target));
        self::assertSame(37500, $this->target->getPopulation());
        self::assertStringContainsString('12500 people', $this->report);
    }

    public function testDefensiveNetworkInterceptsMoreRockets(): void
    {
        $this->addBuildings();
        $research = new ResearchPlayer();
        $research->setResearchSlug('defensive-network');
        $research->setLevel(5);
        $research->setActive(true);
        $this->target->getPlayer()?->getPlayerResearch()->add($research);

        $this->launch(100);

        self::assertEqualsWithDelta(968, array_sum($this->getUnits($this->target)), 1);
    }

    public function testAttackWithoutBuildingsIsRefused(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::TANK, 10);

        $this->expectExceptionMessage('There are no buildings in this region to attack!');

        $this->launch(10);
    }

    private function addBuildings(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::ECONOMIC_CENTER, 600);
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::HOUSE, 400);
    }

    private function launch(int $rockets): void
    {
        $this->createOperation(new MissileAttackOperation(), $rockets)->execute();
    }
}
