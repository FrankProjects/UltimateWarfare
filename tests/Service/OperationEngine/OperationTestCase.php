<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\OperationEngine;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation;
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

abstract class OperationTestCase extends TestCase
{
    private World $world;
    protected WorldRegion $source;
    protected WorldRegion $target;
    protected string $report = '';

    /**
     * @var list<WorldRegion>
     */
    protected array $adjacentRegions = [];

    #[\Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->source = $this->createRegion(0, 'Attacker');
        $this->target = $this->createRegion(1, 'Defender');
    }

    protected function addBuilding(GameUnitEnum $gameUnit, int $level): void
    {
        $health = (new GameUnitRegistry())->find($gameUnit)->getBattleStats()->getHealth() * $level;
        WorldRegionLeveledUnit::create($this->target, $gameUnit, $level, $health);
    }

    /**
     * @return array<string, int>
     */
    protected function getUnits(WorldRegion $region): array
    {
        $units = [];
        foreach ($region->getWorldRegionStackableUnits() as $unit) {
            $units[$unit->getGameUnit()->name] = $unit->getAmount();
        }

        return $units;
    }

    private function createRegion(int $x, string $playerName): WorldRegion
    {
        $player = new Player();
        $player->setName($playerName);
        $region = WorldRegion::createForWorld($this->world, $x, 0, 0, WorldRegion::TYPE_GRASSLAND, 0);
        $region->setPlayer($player);

        return $region;
    }

    /**
     * Creates the operation from the source to the target region, with new units in the source region
     */
    protected function createOperation(Operation $operation, int $amount): OperationInterface
    {
        self::assertNotNull($operation->getGameUnit());
        WorldRegionStackableUnit::create($this->source, $operation->getGameUnit(), $amount);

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

        $regionRepository = self::createStub(WorldRegionRepository::class);
        $regionRepository->method('findAdjacentRegions')->willReturn($this->adjacentRegions);

        return OperationProcessor::factory(
            $this->target,
            $operation,
            $this->source,
            $amount,
            new ReportCreator($reportRepository),
            self::createStub(PlayerRepository::class),
            $unitRepository,
            $buildingRepository,
            $regionRepository,
            self::createStub(ConstructionRepository::class),
            new GameUnitRegistry()
        );
    }
}
