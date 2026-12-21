<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service;

use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;

/**
 * The rankings of a world: the players with the most regions, sortable by regions or net worth
 */
final readonly class RankingService
{
    public const array SORT_COLUMNS = ['regions', 'netWorth'];
    public const string DEFAULT_SORT_COLUMN = 'regions';

    public function __construct(
        private PlayerRepository $playerRepository
    ) {
    }

    /**
     * A sort column that isn't in SORT_COLUMNS sorts by DEFAULT_SORT_COLUMN
     *
     * @return array<int, array{name: string, federation: ?string, regions: int, netWorth: int}>
     */
    public function getRankings(World $world, string $sortColumn, bool $ascending): array
    {
        $rankings = [];
        foreach ($this->playerRepository->findByWorldAndRegions($world) as $player) {
            $rankings[] = [
                'name' => $player->getName(),
                'federation' => $player->getFederation()?->getName(),
                'regions' => count($player->getWorldRegions()),
                'netWorth' => $player->getNetWorth(),
            ];
        }

        $sortColumn = $this->resolveSortColumn($sortColumn);
        // usort is stable, so players with the same value keep the order of the repository
        usort($rankings, static function (array $a, array $b) use ($sortColumn, $ascending): int {
            return $ascending ? $a[$sortColumn] <=> $b[$sortColumn] : $b[$sortColumn] <=> $a[$sortColumn];
        });

        return $rankings;
    }

    public function resolveSortColumn(string $sortColumn): string
    {
        return in_array($sortColumn, self::SORT_COLUMNS, true) ? $sortColumn : self::DEFAULT_SORT_COLUMN;
    }
}
