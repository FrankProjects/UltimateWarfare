<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\Action;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\Player\Resources as PlayerResources;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Entity\WorldRegionLeveledUnit;
use FrankProjects\UltimateWarfare\Repository\FederationRepository;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionRepository;
use FrankProjects\UltimateWarfare\Service\Action\RegionActionService;
use FrankProjects\UltimateWarfare\Util\DistanceCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class RegionActionServiceTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function waterTypeProvider(): array
    {
        return array_combine(WorldRegion::WATER_TYPES, array_map(
            static fn (string $type): array => [$type],
            WorldRegion::WATER_TYPES
        ));
    }

    #[DataProvider('waterTypeProvider')]
    public function testBuyWorldRegionRejectsWater(string $type): void
    {
        $player = $this->createPlayer();
        $region = WorldRegion::createForWorld($player->getWorld(), 1, 1, 0, $type, 0);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Water regions cannot be bought!');

        try {
            $this->createService($region)->buyWorldRegion(1, $player);
        } finally {
            self::assertNull($region->getPlayer());
            self::assertSame(1000000, $player->getResources()->getCash());
        }
    }

    public function testBuyWorldRegionBuysLand(): void
    {
        $player = $this->createPlayer();
        $region = WorldRegion::createForWorld($player->getWorld(), 1, 1, 0, WorldRegion::TYPE_SAND, 500);

        $this->createService($region)->buyWorldRegion(1, $player);

        self::assertSame($player, $region->getPlayer());
    }

    public function testBuyWorldRegionRejectsContaminatedRegion(): void
    {
        $player = $this->createPlayer();
        $region = WorldRegion::createForWorld($player->getWorld(), 1, 1, 0, WorldRegion::TYPE_SAND, 500);
        $region->setFalloutUntil(time() + 3 * 86400);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('This region is contaminated by nuclear fallout for another 3d 0h!');

        $this->createService($region)->buyWorldRegion(1, $player);
    }

    public function testBuyWorldRegionBuysLandWhenTheFalloutIsGone(): void
    {
        $player = $this->createPlayer();
        $region = WorldRegion::createForWorld($player->getWorld(), 1, 1, 0, WorldRegion::TYPE_SAND, 500);
        $region->setFalloutUntil(time() - 1);

        $this->createService($region)->buyWorldRegion(1, $player);

        self::assertSame($player, $region->getPlayer());
    }

    public function testEnemyUnitPresenceCoversRadarRange(): void
    {
        $player = $this->createPlayer();
        $player->setId(1);
        $enemy = $this->createPlayer();
        $enemy->setId(2);

        $region = WorldRegion::createForWorld($player->getWorld(), 10, 10, 0, WorldRegion::TYPE_SAND, 500);
        $enemyRegion = WorldRegion::createForWorld($player->getWorld(), 12, 10, 0, WorldRegion::TYPE_SAND, 500);
        $enemyRegion->setId(7);
        $enemyRegion->setPlayer($enemy);

        $worldRegionRepository = self::createStub(WorldRegionRepository::class);
        $worldRegionRepository->method('findByWorldXY')->willReturnCallback(
            static fn (World $world, int $x, int $y): ?WorldRegion => [$x, $y] === [12, 10] ? $enemyRegion : null
        );
        $service = $this->createServiceWithRepository($worldRegionRepository);

        self::assertSame([], $service->getNeighborEnemyUnitPresence($region, $player));

        WorldRegionLeveledUnit::create($region, GameUnitEnum::RADAR_STATION, 2, 6000);

        self::assertSame([7], array_keys($service->getNeighborEnemyUnitPresence($region, $player)));
    }

    private function createPlayer(): Player
    {
        $world = new World();
        $world->setId(1);

        $resources = new PlayerResources();
        $resources->setCash(1000000);

        $player = new Player();
        $player->setWorld($world);
        $player->setResources($resources);

        return $player;
    }

    private function createService(WorldRegion $region): RegionActionService
    {
        $worldRegionRepository = self::createStub(WorldRegionRepository::class);
        $worldRegionRepository->method('find')->willReturn($region);

        return $this->createServiceWithRepository($worldRegionRepository);
    }

    private function createServiceWithRepository(WorldRegionRepository $worldRegionRepository): RegionActionService
    {
        return new RegionActionService(
            $worldRegionRepository,
            self::createStub(PlayerRepository::class),
            self::createStub(FederationRepository::class),
            new DistanceCalculator(0),
            new GameUnitRegistry()
        );
    }
}
