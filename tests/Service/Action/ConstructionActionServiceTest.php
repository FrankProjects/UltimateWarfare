<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\Action;

use Doctrine\Common\Collections\ArrayCollection;
use FrankProjects\UltimateWarfare\Entity\Construction;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitCategory;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\Player\Resources as PlayerResources;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Entity\WorldRegionLeveledUnit;
use FrankProjects\UltimateWarfare\Repository\ConstructionRepository;
use FrankProjects\UltimateWarfare\Repository\FleetUnitRepository;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Repository\FederationRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionLeveledUnitRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionStackableUnitRepository;
use FrankProjects\UltimateWarfare\Service\Action\ConstructionActionService;
use FrankProjects\UltimateWarfare\Service\GameUnit\GameUnitBehaviorFactory;
use FrankProjects\UltimateWarfare\Service\GameUnit\GameUnitBehaviorInterface;
use FrankProjects\UltimateWarfare\Service\NetWorthUpdaterService;
use FrankProjects\UltimateWarfare\Tests\Service\CreatesPlayerStateUpdaterService;
use FrankProjects\UltimateWarfare\Util\NetWorthCalculator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

// The repository mocks from setUp() are only verified by the tests that need them
#[AllowMockObjectsWithoutExpectations]
class ConstructionActionServiceTest extends TestCase
{
    use CreatesPlayerStateUpdaterService;

    private ConstructionActionService $service;
    private ConstructionRepository&MockObject $constructionRepository;

    #[\Override]
    protected function setUp(): void
    {
        // NetWorthUpdaterService and NetWorthCalculator are final; build real instances
        // from mocked repositories. They are not reached by the leveled-category guard.
        $netWorthCalculator = new NetWorthCalculator(
            self::createStub(WorldRegionStackableUnitRepository::class),
            self::createStub(WorldRegionLeveledUnitRepository::class),
            self::createStub(FleetUnitRepository::class),
            new GameUnitRegistry()
        );
        $netWorthUpdaterService = new NetWorthUpdaterService(
            self::createStub(FederationRepository::class),
            self::createStub(PlayerRepository::class),
            $netWorthCalculator
        );

        $behavior = self::createStub(GameUnitBehaviorInterface::class);
        $behavior->method('canBuild')->willReturn(true);
        $behaviorFactory = self::createStub(GameUnitBehaviorFactory::class);
        $behaviorFactory->method('create')->willReturn($behavior);

        $this->constructionRepository = $this->createMock(ConstructionRepository::class);

        $this->service = new ConstructionActionService(
            $this->constructionRepository,
            new GameUnitRegistry(),
            self::createStub(PlayerRepository::class),
            self::createStub(WorldRegionStackableUnitRepository::class),
            $netWorthUpdaterService,
            $behaviorFactory,
            $this->createIncomeUpdaterService(),
            self::createStub(WorldRegionRepository::class)
        );
    }

    public function testConstructRejectsLeveledCategory(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('dedicated building endpoints');

        $this->service->constructGameUnits(
            self::createStub(WorldRegion::class),
            self::createStub(Player::class),
            GameUnitCategory::DEFENSE_BUILDINGS,
            [GameUnitCategory::DEFENSE_BUILDINGS->value => '1']
        );
    }

    public function testRemoveRejectsLeveledCategory(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('cannot be destroyed');

        $this->service->removeGameUnits(
            self::createStub(WorldRegion::class),
            self::createStub(Player::class),
            GameUnitCategory::SPECIAL_BUILDINGS,
            [GameUnitCategory::SPECIAL_BUILDINGS->value => '1']
        );
    }

    public function testConstructAddsConstructionsToRegion(): void
    {
        $region = $this->createRegion(10);

        $this->constructionRepository->expects(self::once())->method('save')
            ->with(self::isInstanceOf(Construction::class));

        $this->service->constructGameUnits(
            $region,
            $this->createPlayer(),
            GameUnitCategory::BUILDINGS,
            [GameUnitEnum::FARM->value => '5']
        );

        $constructions = $region->getConstructions()->toArray();
        self::assertCount(1, $constructions);
        self::assertSame(GameUnitEnum::FARM, $constructions[0]->getGameUnit());
        self::assertSame(5, $constructions[0]->getNumber());
    }

    public function testFailedConstructDoesNotAddConstructionsToRegion(): void
    {
        $region = $this->createRegion(10);

        $this->constructionRepository->expects(self::never())->method('save');

        try {
            $this->service->constructGameUnits(
                $region,
                $this->createPlayer(),
                GameUnitCategory::BUILDINGS,
                [GameUnitEnum::FARM->value => '50']
            );
            self::fail('Expected building space to be exceeded');
        } catch (RuntimeException $e) {
            self::assertSame('You do not have that much building space.', $e->getMessage());
        }

        self::assertTrue($region->getConstructions()->isEmpty());
    }

    public function testTrainingTakesPopulationFromRegion(): void
    {
        $region = $this->createRegion(10);
        WorldRegionLeveledUnit::create($region, GameUnitEnum::BARRACK, 1, 100);
        $region->setPopulation(100);

        $this->service->constructGameUnits(
            $region,
            $this->createPlayer(),
            GameUnitCategory::TROOPS,
            [GameUnitEnum::SOLDIER->value => '30']
        );

        self::assertSame(70, $region->getPopulation());
        self::assertCount(1, $region->getConstructions());
    }

    public function testTrainingMoreThanPopulationFails(): void
    {
        $region = $this->createRegion(10);
        WorldRegionLeveledUnit::create($region, GameUnitEnum::BARRACK, 1, 100);
        $region->setPopulation(20);
        $player = $this->createPlayer();

        $this->constructionRepository->expects(self::never())->method('save');

        try {
            $this->service->constructGameUnits(
                $region,
                $player,
                GameUnitCategory::TROOPS,
                [GameUnitEnum::SOLDIER->value => '21']
            );
            self::fail('Expected the population to be exceeded');
        } catch (RuntimeException $e) {
            self::assertSame("You don't have enough people in this region to train that.", $e->getMessage());
        }

        self::assertSame(20, $region->getPopulation());
        self::assertSame(1000000, $player->getResources()->getCash());
        self::assertTrue($region->getConstructions()->isEmpty());
    }

    public function testMissilesNeedNoPopulation(): void
    {
        $region = $this->createRegion(10);
        WorldRegionLeveledUnit::create($region, GameUnitEnum::MISSILE_FACTORY, 1, 100);

        $this->service->constructGameUnits(
            $region,
            $this->createPlayer(),
            GameUnitCategory::MISSILES,
            [GameUnitEnum::ROCKET->value => '5']
        );

        self::assertSame(0, $region->getPopulation());
        self::assertCount(1, $region->getConstructions());
    }

    private function createRegion(int $space): WorldRegion
    {
        $region = new WorldRegion();
        $region->setType(WorldRegion::TYPE_GRASSLAND);
        $region->setSpace($space);

        return $region;
    }

    private function createPlayer(): Player
    {
        $resources = new PlayerResources();
        $resources->setCash(1000000);
        $resources->setWood(1000000);
        $resources->setSteel(1000000);

        $player = self::createStub(Player::class);
        $player->method('getResources')->willReturn($resources);
        $player->method('getPlayerResearch')->willReturn(new ArrayCollection([]));

        return $player;
    }

    public function testConstructRejectsBuildingsOnWater(): void
    {
        $region = $this->createRegion(10);
        $region->setType(WorldRegion::TYPE_WATER);

        $this->constructionRepository->expects(self::never())->method('save');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('only Sea Mines can be built on water');

        $this->service->constructGameUnits(
            $region,
            $this->createPlayer(),
            GameUnitCategory::BUILDINGS,
            [GameUnitEnum::FARM->value => '1']
        );
    }
}
