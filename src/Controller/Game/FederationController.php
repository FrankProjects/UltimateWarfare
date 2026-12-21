<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Game;

use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Repository\FederationNewsRepository;
use FrankProjects\UltimateWarfare\Repository\FederationRepository;
use FrankProjects\UltimateWarfare\Service\Action\FederationActionService;
use FrankProjects\UltimateWarfare\Service\Action\FederationApplicationActionService;
use FrankProjects\UltimateWarfare\Service\FederationPanelService;
use FrankProjects\UltimateWarfare\Util\ResourceAccrualCalculator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class FederationController extends BaseGameController
{
    private FederationRepository $federationRepository;
    private FederationNewsRepository $federationNewsRepository;
    private FederationActionService $federationActionService;
    private FederationApplicationActionService $federationApplicationActionService;
    private FederationPanelService $federationPanelService;
    private ResourceAccrualCalculator $resourceAccrualCalculator;

    public function __construct(
        FederationRepository $federationRepository,
        FederationNewsRepository $federationNewsRepository,
        FederationActionService $federationActionService,
        FederationApplicationActionService $federationApplicationActionService,
        FederationPanelService $federationPanelService,
        ResourceAccrualCalculator $resourceAccrualCalculator
    ) {
        $this->federationRepository = $federationRepository;
        $this->federationNewsRepository = $federationNewsRepository;
        $this->federationActionService = $federationActionService;
        $this->federationApplicationActionService = $federationApplicationActionService;
        $this->federationPanelService = $federationPanelService;
        $this->resourceAccrualCalculator = $resourceAccrualCalculator;
    }

    /**
     * The federation panel of the world map: tab bar and the content of one tab, rendered by Twig
     */
    public function panelApi(string $tab): Response
    {
        $player = $this->getPlayer();
        $resolvedTab = $this->federationPanelService->resolveTab($player, $tab);
        if ($resolvedTab === null) {
            return $this->renderPanel($player, null, 'disabled');
        }

        return $this->renderPanel($player, $resolvedTab, $resolvedTab, $this->getTabData($player, $resolvedTab));
    }

    /**
     * Another federation of this world, opened from the federation list
     */
    public function panelShowApi(int $federationId): Response
    {
        $player = $this->getPlayer();
        $tab = $this->federationPanelService->resolveTab($player, 'federations');
        if ($tab === null) {
            return $this->renderPanel($player, null, 'disabled');
        }

        $federation = $this->federationRepository->findByIdAndWorld($federationId, $player->getWorld());
        if ($federation === null) {
            return $this->renderPanel(
                $player,
                $tab,
                'error',
                ['message' => 'Federation not found'],
                Response::HTTP_NOT_FOUND
            );
        }

        return $this->renderPanel($player, $tab, 'show', ['shownFederation' => $federation]);
    }

    /**
     * @return array<string, mixed>
     */
    private function getTabData(Player $player, string $tab): array
    {
        $federation = $player->getFederation();

        return match ($tab) {
            'federations' => ['federations' => $this->federationRepository->findByWorldSortedByRegion(
                $player->getWorld()
            )],
            'news' => ['news' => $federation !== null
                ? $this->federationNewsRepository->findByFederationSortedByTimestamp($federation)
                : []],
            'bank', 'aid' => ['resources' => $this->resourceAccrualCalculator->project($player, time())],
            'applications' => $this->getApplicationsTabData($player),
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function getApplicationsTabData(Player $player): array
    {
        // Only Generals get this tab; checked again in case the tabs change
        $this->federationApplicationActionService->ensureCanManageApplications($player);

        return ['applications' => $player->getFederation()?->getFederationApplications() ?? []];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderPanel(
        Player $player,
        ?string $tab,
        string $view,
        array $data = [],
        int $status = Response::HTTP_OK
    ): Response {
        $federation = $player->getFederation();
        $isGeneral = $player->getFederationHierarchy() >= Player::FEDERATION_HIERARCHY_GENERAL;

        return $this->render(
            'v2/game/world/federation/panel.html.twig',
            [
                'player' => $player,
                'federation' => $federation,
                'isGeneral' => $federation !== null && $isGeneral,
                'tabs' => $this->federationPanelService->getTabs($player),
                'tab' => $tab,
                'view' => $view,
                'applicationCount' => $federation !== null && $isGeneral
                    ? $federation->getFederationApplications()->count()
                    : 0,
                'rankNames' => Player::FEDERATION_HIERARCHY_NAMES,
            ] + $data,
            new Response('', $status)
        );
    }

    public function createApi(Request $request): JsonResponse
    {
        try {
            /** @var array{name?: string} $data */
            $data = json_decode($request->getContent(), true);
            $name = trim($data['name'] ?? '');
            $this->federationActionService->createFederation($this->getPlayer(), $name);

            return new JsonResponse(['success' => true, 'message' => 'Federation created successfully']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    public function sendAidApi(Request $request): JsonResponse
    {
        try {
            /** @var array{playerId?: int, resources?: array<string, string>} $data */
            $data = json_decode($request->getContent(), true);
            $playerId = $data['playerId'] ?? 0;
            /** @var array<string, string> $resources */
            $resources = $data['resources'] ?? [];
            $this->federationActionService->sendAid($this->getPlayer(), $playerId, $resources);

            return new JsonResponse(['success' => true, 'message' => 'Aid sent successfully']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    public function removeApi(): JsonResponse
    {
        try {
            $this->federationActionService->removeFederation($this->getPlayer());

            return new JsonResponse(['success' => true, 'message' => 'Federation removed']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    public function changeNameApi(Request $request): JsonResponse
    {
        try {
            /** @var array{name?: string} $data */
            $data = json_decode($request->getContent(), true);
            $name = trim($data['name'] ?? '');
            $this->federationActionService->changeFederationName($this->getPlayer(), $name);

            return new JsonResponse(['success' => true, 'message' => 'Federation name changed']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    public function leaveApi(): JsonResponse
    {
        try {
            $this->federationActionService->leaveFederation($this->getPlayer());

            return new JsonResponse(['success' => true, 'message' => 'You have left the federation']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    public function kickPlayerApi(int $playerId): JsonResponse
    {
        try {
            $this->federationActionService->kickPlayer($this->getPlayer(), $playerId);

            return new JsonResponse(['success' => true, 'message' => 'Player kicked']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    public function updateMessageApi(Request $request): JsonResponse
    {
        try {
            /** @var array{message?: string} $data */
            $data = json_decode($request->getContent(), true);
            $message = $data['message'] ?? '';
            $this->federationActionService->updateLeadershipMessage($this->getPlayer(), $message);

            return new JsonResponse(['success' => true, 'message' => 'Leadership message updated']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    public function changeRoleApi(Request $request): JsonResponse
    {
        try {
            /** @var array{playerId?: int, role?: int} $data */
            $data = json_decode($request->getContent(), true);
            $playerId = $data['playerId'] ?? 0;
            $role = $data['role'] ?? 0;
            $this->federationActionService->changePlayerHierarchy($this->getPlayer(), $playerId, $role);

            return new JsonResponse(['success' => true, 'message' => 'Player rank updated']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }
}
