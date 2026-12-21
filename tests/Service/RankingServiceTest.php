<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service;

use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Service\RankingService;
use PHPUnit\Framework\TestCase;

class RankingServiceTest extends TestCase
{
    public function testSortsByRegionsDescendingByDefault(): void
    {
        $rankings = $this->createService()->getRankings(new World(), 'unknown', false);

        self::assertSame(['b', 'c', 'a'], array_column($rankings, 'name'));
        self::assertSame([3, 2, 1], array_column($rankings, 'regions'));
    }

    public function testSortsByNetWorthAscending(): void
    {
        $rankings = $this->createService()->getRankings(new World(), 'netWorth', true);

        self::assertSame(['c', 'a', 'b'], array_column($rankings, 'name'));
    }

    public function testOnlyKnownColumnsCanBeSortedBy(): void
    {
        $service = $this->createService();

        self::assertSame('netWorth', $service->resolveSortColumn('netWorth'));
        self::assertSame('regions', $service->resolveSortColumn('name'));
        self::assertSame('regions', $service->resolveSortColumn(''));
    }

    private function createService(): RankingService
    {
        $playerRepository = self::createStub(PlayerRepository::class);
        $playerRepository->method('findByWorldAndRegions')->willReturn([
            $this->createPlayer('a', 1, 500),
            $this->createPlayer('b', 3, 900),
            $this->createPlayer('c', 2, 100),
        ]);

        return new RankingService($playerRepository);
    }

    private function createPlayer(string $name, int $regions, int $netWorth): Player
    {
        $player = new Player();
        $player->setName($name);
        $player->setNetWorth($netWorth);
        for ($i = 0; $i < $regions; $i++) {
            $player->getWorldRegions()->add(new WorldRegion());
        }

        return $player;
    }
}
