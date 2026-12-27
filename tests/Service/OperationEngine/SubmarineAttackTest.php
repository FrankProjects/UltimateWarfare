<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\OperationEngine;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation\SubmarineAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\Report;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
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

class SubmarineAttackTest extends TestCase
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

    private function createRegion(int $x, string $playerName): WorldRegion
    {
        $player = new Player();
        $player->setName($playerName);
        $region = WorldRegion::createForWorld($this->world, $x, 0, 0, WorldRegion::TYPE_WATER, 0);
        $region->setPlayer($player);

        return $region;
    }

    /**
     * @return array<string, int>
     */
    private function getUnits(WorldRegion $region): array
    {
        $units = [];
        foreach ($region->getWorldRegionStackableUnits() as $unit) {
            $units[$unit->getGameUnit()->name] = $unit->getAmount();
        }

        return $units;
    }

    private function createAttack(int $submarines): OperationInterface
    {
        WorldRegionStackableUnit::create($this->source, GameUnitEnum::SUBMARINE, $submarines);

        $unitRepository = self::createStub(WorldRegionStackableUnitRepository::class);
        $unitRepository->method('remove')->willReturnCallback(
            static function (WorldRegionStackableUnit $unit): void {
                $unit->getWorldRegion()->removeWorldRegionStackableUnit($unit);
            }
        );
        $reportRepository = self::createStub(ReportRepository::class);
        $reportRepository->method('save')->willReturnCallback(function (Report $report): void {
            $this->report = $report->getReport();
        });

        return OperationProcessor::factory(
            $this->target,
            new SubmarineAttackOperation(),
            $this->source,
            $submarines,
            new ReportCreator($reportRepository),
            self::createStub(PlayerRepository::class),
            $unitRepository,
            self::createStub(WorldRegionLeveledUnitRepository::class),
            self::createStub(WorldRegionRepository::class),
            self::createStub(ConstructionRepository::class),
            new GameUnitRegistry()
        );
    }
}
