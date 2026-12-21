<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Game;

use FrankProjects\UltimateWarfare\Repository\FederationRepository;
use FrankProjects\UltimateWarfare\Service\Action\FederationApplicationActionService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class FederationApplicationController extends BaseGameController
{
    private FederationRepository $federationRepository;
    private FederationApplicationActionService $federationApplicationActionService;

    public function __construct(
        FederationRepository $federationRepository,
        FederationApplicationActionService $federationApplicationActionService
    ) {
        $this->federationRepository = $federationRepository;
        $this->federationApplicationActionService = $federationApplicationActionService;
    }

    public function acceptApi(int $federationApplicationId): JsonResponse
    {
        try {
            $this->federationApplicationActionService->acceptFederationApplication(
                $this->getPlayer(),
                $federationApplicationId
            );

            return new JsonResponse(['success' => true, 'message' => 'Application accepted']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    public function rejectApi(int $federationApplicationId): JsonResponse
    {
        try {
            $this->federationApplicationActionService->rejectFederationApplication(
                $this->getPlayer(),
                $federationApplicationId
            );

            return new JsonResponse(['success' => true, 'message' => 'Application rejected']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    public function sendApplicationApi(Request $request, int $federationId): JsonResponse
    {
        try {
            $player = $this->getPlayer();
            $federation = $this->federationRepository->findByIdAndWorld($federationId, $player->getWorld());
            if ($federation === null) {
                return new JsonResponse(
                    ['success' => false, 'message' => 'Federation not found'],
                    Response::HTTP_NOT_FOUND
                );
            }

            /** @var array{application?: string} $data */
            $data = json_decode($request->getContent(), true);
            $application = trim($data['application'] ?? '');
            if ($application === '') {
                return new JsonResponse(
                    ['success' => false, 'message' => 'Application text is required'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            $this->federationApplicationActionService->sendFederationApplication(
                $player,
                $federation,
                $application
            );

            return new JsonResponse(['success' => true, 'message' => 'Application sent successfully']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }
}
