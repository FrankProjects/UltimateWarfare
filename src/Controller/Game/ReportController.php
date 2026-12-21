<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Game;

use FrankProjects\UltimateWarfare\Entity\Report;
use FrankProjects\UltimateWarfare\Repository\ReportRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ReportController extends BaseGameController
{
    private const int REPORTS_PER_PAGE = 25;

    private ReportRepository $reportRepository;

    public function __construct(
        ReportRepository $reportRepository
    ) {
        $this->reportRepository = $reportRepository;
    }

    /**
     * The reports panel (templates/v2/game/world/reports/): one page of one category, a page past the last shows the
     * last page
     */
    public function reportsApi(Request $request): Response
    {
        $player = $this->getPlayer();
        $categories = [
            'all' => 'All Reports',
            Report::TYPE_ATTACKED => 'Battle Reports',
            Report::TYPE_GENERAL => 'General Reports',
            Report::TYPE_MARKET => 'Market Reports',
            Report::TYPE_AID => 'Aid Reports',
        ];

        $typeParam = $request->query->getString('type', 'all');
        $type = ctype_digit($typeParam) && array_key_exists((int) $typeParam, $categories) ? (int) $typeParam : null;

        $totalReports = $this->reportRepository->countReports($player, $type);
        $totalPages = max(1, (int) ceil($totalReports / self::REPORTS_PER_PAGE));
        $page = min(max(1, $request->query->getInt('page', 1)), $totalPages);
        $reports = $this->reportRepository->findReportsPaginated(
            $player,
            $type,
            self::REPORTS_PER_PAGE,
            ($page - 1) * self::REPORTS_PER_PAGE
        );

        return $this->render('v2/game/world/reports/panel.html.twig', [
            'categories' => $categories,
            'type' => $type ?? 'all',
            'reports' => $reports,
            'pagination' => [
                'currentPage' => $page,
                'totalPages' => $totalPages,
                'totalReports' => $totalReports,
            ],
        ]);
    }
}
