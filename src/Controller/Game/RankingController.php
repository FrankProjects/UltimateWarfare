<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Game;

use FrankProjects\UltimateWarfare\Service\RankingService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class RankingController extends BaseGameController
{
    /**
     * The rankings panel (templates/v2/game/world/rankings.html.twig): ?sort=regions|netWorth&order=asc|desc
     */
    public function rankingApi(Request $request, RankingService $rankingService): Response
    {
        $player = $this->getPlayer();
        $sortColumn = $rankingService->resolveSortColumn($request->query->getString('sort'));
        $ascending = $request->query->getString('order') === 'asc';

        return $this->render('v2/game/world/rankings.html.twig', [
            'rankings' => $rankingService->getRankings($player->getWorld(), $sortColumn, $ascending),
            'sortColumn' => $sortColumn,
            'ascending' => $ascending,
        ]);
    }
}
