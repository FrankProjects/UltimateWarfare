<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\OperationEngine;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation;
use FrankProjects\UltimateWarfare\Entity\Operation\BomberAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\StrategicBomberAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\Report;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Entity\WorldRegionLeveledUnit;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Repository\ConstructionRepository;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Repository\ReportRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionLeveledUnitRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionStackableUnitRepository;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationInterface;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;
use FrankProjects\UltimateWarfare\Util\ReportCreator;
use PHPUnit\Framework\TestCase;

class BomberAttackTest extends TestCase
{
    private World $world;
    private WorldRegion $source;
    private WorldRegion $target;
    private string $report = '';

    #[\Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->source = $this->createRegion(0, 'Attacker');
        $this->target = $this->createRegion(1, 'Defender');
    }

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

    private function addBuilding(GameUnitEnum $gameUnit, int $level): void
    {
        $health = (new GameUnitRegistry())->find($gameUnit)->getBattleStats()->getHealth() * $level;
        WorldRegionLeveledUnit::create($this->target, $gameUnit, $level, $health);
    }

    private function getAircraftLeft(): int
    {
        $aircraft = 0;
        foreach ($this->source->getWorldRegionStackableUnits() as $unit) {
            $aircraft += $unit->getAmount();
        }

        return $aircraft;
    }

    private function createRegion(int $x, string $playerName): WorldRegion
    {
        $player = new Player();
        $player->setName($playerName);
        $region = WorldRegion::createForWorld($this->world, $x, 0, 0, WorldRegion::TYPE_GRASSLAND, 0);
        $region->setPlayer($player);

        return $region;
    }

    private function createAttack(
        int $aircraft,
        Operation $operation = new BomberAttackOperation()
    ): OperationInterface {
        self::assertNotNull($operation->getGameUnit());
        WorldRegionStackableUnit::create($this->source, $operation->getGameUnit(), $aircraft);

        $unitRepository = self::createStub(WorldRegionStackableUnitRepository::class);
        $unitRepository->method('remove')->willReturnCallback(
            static function (WorldRegionStackableUnit $unit): void {
                $unit->getWorldRegion()->removeWorldRegionStackableUnit($unit);
            }
        );
        $buildingRepository = self::createStub(WorldRegionLeveledUnitRepository::class);
        $buildingRepository->method('remove')->willReturnCallback(
            static function (WorldRegionLeveledUnit $building): void {
                $building->getWorldRegion()->removeWorldRegionLeveledUnit($building);
            }
        );
        $reportRepository = self::createStub(ReportRepository::class);
        $reportRepository->method('save')->willReturnCallback(function (Report $report): void {
            $this->report = $report->getReport();
        });

        return OperationProcessor::factory(
            $this->target,
            $operation,
            $this->source,
            $aircraft,
            new ReportCreator($reportRepository),
            self::createStub(PlayerRepository::class),
            $unitRepository,
            $buildingRepository,
            self::createStub(WorldRegionRepository::class),
            self::createStub(ConstructionRepository::class),
            new GameUnitRegistry()
        );
    }
}
