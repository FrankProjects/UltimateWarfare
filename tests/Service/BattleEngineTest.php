<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service;

use Doctrine\ORM\EntityManagerInterface;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Fleet;
use FrankProjects\UltimateWarfare\Entity\FleetUnit;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Repository\BattleSummaryRepository;
use FrankProjects\UltimateWarfare\Repository\ConstructionRepository;
use FrankProjects\UltimateWarfare\Repository\FederationNewsRepository;
use FrankProjects\UltimateWarfare\Repository\FleetRepository;
use FrankProjects\UltimateWarfare\Repository\FleetUnitRepository;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Repository\ReportRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionLeveledUnitRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionStackableUnitRepository;
use FrankProjects\UltimateWarfare\Service\BattleEngine;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattleReinforcementService;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattleReportCreator;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattleUpdaterService;
use FrankProjects\UltimateWarfare\Service\MoraleUpdaterService;
use FrankProjects\UltimateWarfare\Service\WaterRegionUpdaterService;
use PHPUnit\Framework\TestCase;

class BattleEngineTest extends TestCase
{
    use CreatesPlayerStateUpdaterService;

    private World $world;
    private Player $attacker;
    private Player $defender;
    private WorldRegion $source;
    private WorldRegion $sea;

    #[\Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->attacker = $this->createPlayer(1, 'Attacker');
        $this->defender = $this->createPlayer(2, 'Defender');
        $this->source = $this->createRegion(WorldRegion::TYPE_GRASSLAND, 0, $this->attacker);
        $this->createRegion(WorldRegion::TYPE_GRASSLAND, 9, $this->defender);
        $this->sea = $this->createRegion(WorldRegion::TYPE_WATER, 2, $this->defender);
    }

    public function testAircraftSinkAllShipsAndLeaveOpenSea(): void
    {
        WorldRegionStackableUnit::create($this->sea, GameUnitEnum::SUBMARINE, 2);

        $battleResult = $this->createBattleEngine()->battle($this->createFleet(GameUnitEnum::BOMBER, 10));

        self::assertTrue($battleResult->hasWon());
        self::assertNull($this->sea->getPlayer());
        self::assertSame(10, $this->source->getWorldRegionStackableUnits()->toArray()[0]->getAmount());
        self::assertContains(
            'The attacker has no ships to occupy the region: it is open sea again',
            $battleResult->getBattleLog()
        );
    }

    public function testAircraftDoNotWinWhileShipsSurvive(): void
    {
        $submarines = WorldRegionStackableUnit::create($this->sea, GameUnitEnum::SUBMARINE, 5);

        $battleResult = $this->createBattleEngine()->battle($this->createFleet(GameUnitEnum::BOMBER, 10));

        // 10 x 1500 = 15000 power against 5520 per Submarine
        self::assertFalse($battleResult->hasWon());
        self::assertSame(3, $submarines->getAmount());
        self::assertSame($this->defender, $this->sea->getPlayer());
    }

    public function testSubmarinesWinAtSeaAndOccupyTheRegion(): void
    {
        WorldRegionStackableUnit::create($this->sea, GameUnitEnum::PATROL_BOAT, 5);

        $battleResult = $this->createBattleEngine()->battle($this->createFleet(GameUnitEnum::SUBMARINE, 5));

        self::assertTrue($battleResult->hasWon());
        self::assertSame($this->attacker, $this->sea->getPlayer());
        self::assertNotContains('Starting ground Battle Phase', $battleResult->getBattleLog());
    }

    public function testShipsDoNotWinWhileEnemyShipsSurvive(): void
    {
        $destroyers = WorldRegionStackableUnit::create($this->sea, GameUnitEnum::DESTROYER, 10);

        $battleResult = $this->createBattleEngine()->battle($this->createFleet(GameUnitEnum::DESTROYER, 10));

        // One attacker dies to air defence, then 9 x 5000 = 45000 power against 8000 per Destroyer
        self::assertFalse($battleResult->hasWon());
        self::assertSame(5, $destroyers->getAmount());
        self::assertSame($this->defender, $this->sea->getPlayer());
    }

    public function testAircraftDoNotAttackAtSeaWithoutRegionToFlyBackTo(): void
    {
        WorldRegionStackableUnit::create($this->sea, GameUnitEnum::SUBMARINE, 2);
        $fleet = $this->createFleet(GameUnitEnum::BOMBER, 10);
        $this->source->setPlayer($this->defender);

        $this->expectExceptionMessage('they lost the region they have to fly back to');

        $this->createBattleEngine()->battle($fleet);
    }

    private function createPlayer(int $id, string $name): Player
    {
        $player = new Player();
        $player->setId($id);
        $player->setName($name);
        $player->setWorld($this->world);
        $player->setTimestampUpdate(time());
        $player->setTimestampJoined(0);

        return $player;
    }

    private function createRegion(string $type, int $x, Player $player): WorldRegion
    {
        $region = WorldRegion::createForWorld($this->world, $x, 0, 0, $type, 0);
        $region->setPlayer($player);
        $player->getWorldRegions()->add($region);

        return $region;
    }

    private function createFleet(GameUnitEnum $gameUnit, int $amount): Fleet
    {
        $fleet = new Fleet();
        $fleet->setPlayer($this->attacker);
        $fleet->setWorldRegion($this->source);
        $fleet->setTargetWorldRegion($this->sea);
        $fleet->setTimestampArrive(time() - 1);
        $fleet->setMorale(100);
        $fleet->getFleetUnits()->add(FleetUnit::createForFleet($fleet, $gameUnit, $amount));

        return $fleet;
    }

    private function createBattleEngine(): BattleEngine
    {
        $gameUnitRegistry = new GameUnitRegistry();
        $moraleUpdaterService = new MoraleUpdaterService($gameUnitRegistry);
        $worldRegionRepository = self::createStub(WorldRegionRepository::class);
        $stackableUnitRepository = self::createStub(WorldRegionStackableUnitRepository::class);

        return new BattleEngine(
            new BattleUpdaterService(
                self::createStub(FleetRepository::class),
                self::createStub(FleetUnitRepository::class),
                $worldRegionRepository,
                $stackableUnitRepository,
                self::createStub(WorldRegionLeveledUnitRepository::class),
                self::createStub(ConstructionRepository::class),
                self::createStub(PlayerRepository::class),
                new WaterRegionUpdaterService(
                    $worldRegionRepository,
                    $this->createNetWorthUpdaterService(),
                    $this->createEntityLockRepository(),
                    self::createStub(EntityManagerInterface::class)
                ),
                $gameUnitRegistry,
                $moraleUpdaterService
            ),
            new BattleReportCreator(
                self::createStub(ReportRepository::class),
                self::createStub(FederationNewsRepository::class)
            ),
            $this->createNetWorthUpdaterService(),
            $this->createIncomeUpdaterService(),
            $gameUnitRegistry,
            self::createStub(BattleSummaryRepository::class),
            $this->createPlayerStateUpdaterService(),
            $this->createEntityLockRepository(),
            new BattleReinforcementService($worldRegionRepository, $stackableUnitRepository, $gameUnitRegistry),
            $moraleUpdaterService
        );
    }
}
