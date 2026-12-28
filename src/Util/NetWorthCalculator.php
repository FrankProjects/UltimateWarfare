<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Util;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\ResearchPlayer;
use FrankProjects\UltimateWarfare\Repository\FleetUnitRepository;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Repository\WorldRegionLeveledUnitRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionStackableUnitRepository;

final class NetWorthCalculator
{
    public const int NET_WORTH_CALCULATOR_REGION = 1000;

    private WorldRegionStackableUnitRepository $worldRegionStackableUnitRepository;
    private WorldRegionLeveledUnitRepository $worldRegionLeveledUnitRepository;
    private FleetUnitRepository $fleetUnitRepository;
    private GameUnitRegistry $gameUnitRegistry;

    public function __construct(
        WorldRegionStackableUnitRepository $worldRegionStackableUnitRepository,
        WorldRegionLeveledUnitRepository $worldRegionLeveledUnitRepository,
        FleetUnitRepository $fleetUnitRepository,
        GameUnitRegistry $gameUnitRegistry
    ) {
        $this->worldRegionStackableUnitRepository = $worldRegionStackableUnitRepository;
        $this->worldRegionLeveledUnitRepository = $worldRegionLeveledUnitRepository;
        $this->fleetUnitRepository = $fleetUnitRepository;
        $this->gameUnitRegistry = $gameUnitRegistry;
    }

    public function calculateNetWorthForPlayer(Player $player): int
    {
        $netWorth = 0;
        $netWorth += count($player->getWorldRegions()) * NetWorthCalculator::NET_WORTH_CALCULATOR_REGION;
        $netWorth += $this->getNetWorthFromWorldRegionStackableUnits($player);
        $netWorth += $this->getNetWorthFromFleetUnits($player);
        $netWorth += $this->getNetWorthFromWorldRegionLeveledUnits($player);
        $netWorth += $this->getNetWorthFromResearch($player);

        return $netWorth;
    }

    private function getNetWorthFromWorldRegionStackableUnits(Player $player): int
    {
        $netWorth = 0;
        foreach ($this->worldRegionStackableUnitRepository->findAmountAndNetWorthByPlayer($player) as $data) {
            $netWorth += $data['netWorth'] * $data['amount'];
        }


        return $netWorth;
    }

    /**
     * Units keep their net worth while they are under way, so moving an army doesn't change it
     */
    private function getNetWorthFromFleetUnits(Player $player): int
    {
        $netWorth = 0;
        foreach ($this->fleetUnitRepository->getAmountSumByPlayer($player) as $gameUnitId => $amount) {
            $netWorth += $this->gameUnitRegistry->find(GameUnitEnum::from($gameUnitId))->getNetWorth() * $amount;
        }

        return $netWorth;
    }

    private function getNetWorthFromWorldRegionLeveledUnits(Player $player): int
    {
        $netWorth = 0;
        foreach ($this->worldRegionLeveledUnitRepository->findLevelAndNetWorthByPlayer($player) as $data) {
            $netWorth += $data['netWorth'] * $data['level'];
        }

        return $netWorth;
    }

    private function getNetWorthFromResearch(Player $player): int
    {
        $netWorth = 0;

        /** @var ResearchPlayer $playerResearch */
        foreach ($player->getPlayerResearch() as $playerResearch) {
            if (!$playerResearch->getActive()) {
                continue;
            }

            $netWorth += 1250;
        }

        return $netWorth;
    }
}
