<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Game;

use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class ProfileController extends BaseGameController
{
    /**
     * Another player's profile (templates/v2/game/world/player_profile.html.twig), for players of the same world
     */
    public function playerProfileApi(string $playerName, PlayerRepository $playerRepository): Response
    {
        $player = $this->getPlayer();
        $profilePlayer = $playerRepository->findByNameAndWorld($playerName, $player->getWorld());

        if ($profilePlayer === null) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Player not found',
            ], Response::HTTP_NOT_FOUND);
        }

        return $this->render('v2/game/world/player_profile.html.twig', [
            'profilePlayer' => $profilePlayer,
        ]);
    }
}
