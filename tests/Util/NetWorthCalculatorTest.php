<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Util;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Repository\FleetUnitRepository;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Repository\WorldRegionLeveledUnitRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionStackableUnitRepository;
use FrankProjects\UltimateWarfare\Util\NetWorthCalculator;
use PHPUnit\Framework\TestCase;

class NetWorthCalculatorTest extends TestCase
{
    public function testSendingUnitsDoesNotChangeNetWorth(): void
    {
        $soldierNetWorth = (new GameUnitRegistry())->find(GameUnitEnum::SOLDIER)->getNetWorth();
        self::assertGreaterThan(0, $soldierNetWorth);

        self::assertSame(100 * $soldierNetWorth, $this->calculateNetWorth(100, 0));
        self::assertSame(100 * $soldierNetWorth, $this->calculateNetWorth(40, 60));
        self::assertSame(100 * $soldierNetWorth, $this->calculateNetWorth(0, 100));
    }

    private function calculateNetWorth(int $soldiersInRegions, int $soldiersInFleets): int
    {
        $gameUnitRegistry = new GameUnitRegistry();

        $stackableUnitRepository = self::createStub(WorldRegionStackableUnitRepository::class);
        $stackableUnitRepository->method('findAmountAndNetWorthByPlayer')->willReturn([
            [
                'amount' => $soldiersInRegions,
                'netWorth' => $gameUnitRegistry->find(GameUnitEnum::SOLDIER)->getNetWorth(),
            ],
        ]);

        $fleetUnitRepository = self::createStub(FleetUnitRepository::class);
        $fleetUnitRepository->method('getAmountSumByPlayer')->willReturn(
            $soldiersInFleets > 0 ? [GameUnitEnum::SOLDIER->value => $soldiersInFleets] : []
        );

        $netWorthCalculator = new NetWorthCalculator(
            $stackableUnitRepository,
            self::createStub(WorldRegionLeveledUnitRepository::class),
            $fleetUnitRepository,
            $gameUnitRegistry
        );

        return $netWorthCalculator->calculateNetWorthForPlayer(new Player());
    }
}
