<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service;

use Doctrine\ORM\EntityManagerInterface;
use FrankProjects\UltimateWarfare\Repository\ConstructionRepository;
use FrankProjects\UltimateWarfare\Repository\EntityLockRepository;
use FrankProjects\UltimateWarfare\Repository\FederationRepository;
use FrankProjects\UltimateWarfare\Repository\FleetUnitRepository;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Repository\ReportRepository;
use FrankProjects\UltimateWarfare\Repository\ResearchPlayerRepository;
use FrankProjects\UltimateWarfare\Repository\ResearchRegistry;
use FrankProjects\UltimateWarfare\Repository\WorldRegionLeveledUnitRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionStackableUnitRepository;
use FrankProjects\UltimateWarfare\Service\PlayerStateUpdaterService;
use FrankProjects\UltimateWarfare\Service\IncomeUpdaterService;
use FrankProjects\UltimateWarfare\Service\NetWorthUpdaterService;
use FrankProjects\UltimateWarfare\Service\PlayerState\ConstructionCompleter;
use FrankProjects\UltimateWarfare\Service\PlayerState\ResearchCompleter;
use FrankProjects\UltimateWarfare\Service\PopulationUpdaterService;
use FrankProjects\UltimateWarfare\Service\StarvationUpdaterService;
use FrankProjects\UltimateWarfare\Util\IncomeCalculator;
use FrankProjects\UltimateWarfare\Util\NetWorthCalculator;
use FrankProjects\UltimateWarfare\Util\ResourceAccrualCalculator;
use FrankProjects\UltimateWarfare\Util\UpkeepCalculator;
use PHPUnit\Framework\TestCase;

/**
 * PlayerStateUpdaterService and its collaborators are final; build real instances on top of mocked repositories.
 * The mocked EntityManager makes transactions and row locks no-ops.
 *
 * @mixin TestCase
 */
trait CreatesPlayerStateUpdaterService
{
    protected function createPlayerStateUpdaterService(
        ?ConstructionRepository $constructionRepository = null,
        ?WorldRegionStackableUnitRepository $worldRegionStackableUnitRepository = null,
        ?EntityManagerInterface $entityManager = null,
        ?ResearchPlayerRepository $researchPlayerRepository = null,
        ?WorldRegionRepository $worldRegionRepository = null,
        ?PlayerRepository $playerRepository = null
    ): PlayerStateUpdaterService {

        $gameUnitRegistry = new GameUnitRegistry();
        $constructionRepository ??= self::createStub(ConstructionRepository::class);
        $worldRegionStackableUnitRepository ??= self::createStub(WorldRegionStackableUnitRepository::class);
        $netWorthUpdaterService = $this->createNetWorthUpdaterService();
        $worldRegionRepository ??= self::createStub(WorldRegionRepository::class);
        $playerRepository ??= self::createStub(PlayerRepository::class);
        $populationUpdaterService = new PopulationUpdaterService($worldRegionRepository, $playerRepository);

        return new PlayerStateUpdaterService(
            new ConstructionCompleter(
                $constructionRepository,
                self::createStub(ReportRepository::class),
                $worldRegionStackableUnitRepository,
                self::createStub(WorldRegionLeveledUnitRepository::class),
                $netWorthUpdaterService,
                $gameUnitRegistry
            ),
            new ResearchCompleter(
                self::createStub(ResearchPlayerRepository::class),
                self::createStub(ReportRepository::class),
                $netWorthUpdaterService,
                new ResearchRegistry()
            ),
            $constructionRepository,
            $researchPlayerRepository ?? self::createStub(ResearchPlayerRepository::class),
            $playerRepository,
            $this->createIncomeUpdaterService($worldRegionStackableUnitRepository, $worldRegionRepository),
            $populationUpdaterService,
            new StarvationUpdaterService($worldRegionRepository, $playerRepository, $populationUpdaterService),
            new ResourceAccrualCalculator(),
            $entityManager ?? self::createStub(EntityManagerInterface::class),
            0,
            0
        );
    }

    protected function createIncomeUpdaterService(
        ?WorldRegionStackableUnitRepository $worldRegionStackableUnitRepository = null,
        ?WorldRegionRepository $worldRegionRepository = null
    ): IncomeUpdaterService {
        $gameUnitRegistry = new GameUnitRegistry();
        $worldRegionStackableUnitRepository ??= self::createStub(WorldRegionStackableUnitRepository::class);
        $worldRegionLeveledUnitRepository = self::createStub(WorldRegionLeveledUnitRepository::class);
        $fleetUnitRepository = self::createStub(FleetUnitRepository::class);

        return new IncomeUpdaterService(
            self::createStub(PlayerRepository::class),
            new IncomeCalculator(
                $gameUnitRegistry,
                $worldRegionStackableUnitRepository,
                $worldRegionLeveledUnitRepository,
                $fleetUnitRepository,
                $worldRegionRepository ?? self::createStub(WorldRegionRepository::class)
            ),
            new UpkeepCalculator(
                $gameUnitRegistry,
                $worldRegionStackableUnitRepository,
                $worldRegionLeveledUnitRepository,
                $fleetUnitRepository
            )
        );
    }

    /**
     * Every locked row still exists, unless $exists says otherwise
     */
    protected function createEntityLockRepository(bool $exists = true): EntityLockRepository
    {
        $entityLockRepository = self::createStub(EntityLockRepository::class);
        $entityLockRepository->method('lockForUpdate')->willReturn($exists);

        return $entityLockRepository;
    }

    protected function createNetWorthUpdaterService(): NetWorthUpdaterService
    {
        return new NetWorthUpdaterService(
            self::createStub(FederationRepository::class),
            self::createStub(PlayerRepository::class),
            new NetWorthCalculator(
                self::createStub(WorldRegionStackableUnitRepository::class),
                self::createStub(WorldRegionLeveledUnitRepository::class),
                self::createStub(FleetUnitRepository::class),
                new GameUnitRegistry()
            )
        );
    }
}
