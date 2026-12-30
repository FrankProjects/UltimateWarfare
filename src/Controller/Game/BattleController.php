<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Game;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Repository\AttackCooldownRepository;
use FrankProjects\UltimateWarfare\Repository\BattleSummaryRepository;
use FrankProjects\UltimateWarfare\Repository\FleetRepository;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Service\Action\RegionActionService;
use FrankProjects\UltimateWarfare\Service\BattleEngine;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class BattleController extends BaseGameController
{
    private AttackCooldownRepository $attackCooldownRepository;
    private BattleEngine $battleEngine;
    private FleetRepository $fleetRepository;
    private BattleSummaryRepository $battleSummaryRepository;
    private GameUnitRegistry $gameUnitRegistry;
    private RegionActionService $regionActionService;

    public function __construct(
        AttackCooldownRepository $attackCooldownRepository,
        BattleEngine $battleEngine,
        FleetRepository $fleetRepository,
        BattleSummaryRepository $battleSummaryRepository,
        GameUnitRegistry $gameUnitRegistry,
        RegionActionService $regionActionService
    ) {
        $this->attackCooldownRepository = $attackCooldownRepository;
        $this->battleEngine = $battleEngine;
        $this->fleetRepository = $fleetRepository;
        $this->battleSummaryRepository = $battleSummaryRepository;
        $this->gameUnitRegistry = $gameUnitRegistry;
        $this->regionActionService = $regionActionService;
    }

    public function battleApi(int $fleetId): JsonResponse
    {
        $player = $this->getPlayer();
        $fleet = $this->fleetRepository->findByIdAndPlayer($fleetId, $player);

        if ($fleet === null) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Fleet does not exist'
            ], Response::HTTP_NOT_FOUND);
        }

        try {
            $targetRegion = $fleet->getTargetWorldRegion();
            $sourceRegion = $fleet->getWorldRegion();
            $battleResults = $this->battleEngine->battle($fleet);
            $hasWon = $battleResults->hasWon();

            // Region and fleet data for updating the world map without a reload, like after buying a region
            $fleetUnits = [];
            if ($hasWon) {
                $regionUnits = $this->gameUnitRegistry->getRegionUnitSummary($targetRegion);
                $newlyVisibleEnemyUnits = $this->regionActionService->getNeighborEnemyUnitPresence(
                    $targetRegion,
                    $player
                );
            } else {
                $regionUnits = $this->gameUnitRegistry->getMaskedRegionUnitSummary($targetRegion, $player);
                $newlyVisibleEnemyUnits = [];

                // Survivors of a lost battle stay in the fleet at the target; without survivors the fleet is gone
                foreach ($fleet->getFleetUnits() as $fleetUnit) {
                    $fleetUnits[] = [
                        'name' => $this->gameUnitRegistry->find($fleetUnit->getGameUnit())->getName(),
                        'amount' => $fleetUnit->getAmount(),
                    ];
                }
            }

            $message = $hasWon ? 'Victory! You won the battle!' : 'Defeat! You lost the battle.';

            return new JsonResponse([
                'success' => true,
                'hasWon' => $hasWon,
                'message' => $message,
                // Rendered by Twig, which escapes every value; fleet-manager.js shows it in the battle report modal
                'reportHtml' => $this->renderView('v2/game/world/battle/_report.html.twig', [
                    'hasWon' => $hasWon,
                    'summary' => $message,
                    'attackerWon' => $hasWon,
                    'lostUnits' => $this->formatLostUnits($battleResults->getLostUnits()),
                    'battleLog' => $battleResults->getBattleLog(),
                    'fullLog' => false,
                ]),
                'regionId' => $targetRegion->getId(),
                'regionUnits' => $regionUnits,
                'newlyVisibleEnemyUnits' => $newlyVisibleEnemyUnits,
                // A water region is released when a lost battle leaves it without defenders, or when aircraft
                // win without ships to occupy it
                'regionHasOwner' => $targetRegion->getPlayer() !== null,
                'fleetUnits' => $fleetUnits,
                'attackCooldownUntil' => $this->attackCooldownRepository
                    ->findByWorldRegions($sourceRegion, $targetRegion)?->getCooldownUntil() ?? 0,
                // Aircraft of a won battle fly back to the source region
                'sourceRegionId' => $sourceRegion->getId(),
                'sourceRegionUnits' => $sourceRegion->getPlayer()?->getId() === $player->getId()
                    ? $this->gameUnitRegistry->getRegionUnitSummary($sourceRegion)
                    : null,
            ]);
        } catch (Throwable $e) {
            return new JsonResponse([
                'success' => false,
                'message' => $this->getErrorMessage($e)
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * The battle summary of a report (templates/v2/game/world/battle/), for the attacker and the defender only
     */
    public function battleSummaryApi(int $battleSummaryId): Response
    {
        $player = $this->getPlayer();
        $battleSummary = $this->battleSummaryRepository->find($battleSummaryId);

        if (
            $battleSummary === null ||
            $battleSummary->getWorld()->getId() !== $player->getWorld()->getId() ||
            !$battleSummary->isParticipant($player)
        ) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Battle summary does not exist'
            ], Response::HTTP_NOT_FOUND);
        }

        $isAttacker = $battleSummary->getAttacker()->getId() === $player->getId();

        return $this->render('v2/game/world/battle/summary.html.twig', [
            'battleSummary' => $battleSummary,
            'attackerWon' => $battleSummary->hasAttackerWon(),
            'hasWon' => $isAttacker === $battleSummary->hasAttackerWon(),
            'lostUnits' => $this->formatLostUnits($battleSummary->getLostUnits()),
        ]);
    }

    /**
     * Battles from before losses were recorded have no lost units
     *
     * @param array<string, array<int, int>>|null $lostUnits
     *
     * @return array<string, array<int, array{name: string, amount?: int, level?: int}>>|null
     */
    private function formatLostUnits(?array $lostUnits): ?array
    {
        if ($lostUnits === null) {
            return null;
        }

        $formatted = [];
        foreach (['attacker', 'defender'] as $side) {
            $formatted[$side] = [];
            foreach ($lostUnits[$side] ?? [] as $gameUnitValue => $amount) {
                $gameUnitEnum = GameUnitEnum::tryFrom($gameUnitValue);
                if ($gameUnitEnum === null) {
                    continue;
                }

                $gameUnit = $this->gameUnitRegistry->find($gameUnitEnum);
                $formatted[$side][] = [
                    'name' => $amount === 1 ? $gameUnit->getName() : $gameUnit->getNameMulti(),
                    'amount' => $amount,
                ];
            }
        }

        $formatted['defenderBuildings'] = [];
        foreach ($lostUnits['defenderBuildings'] ?? [] as $gameUnitValue => $level) {
            $gameUnitEnum = GameUnitEnum::tryFrom($gameUnitValue);
            if ($gameUnitEnum !== null) {
                $formatted['defenderBuildings'][] = [
                    'name' => $this->gameUnitRegistry->find($gameUnitEnum)->getName(),
                    'level' => $level,
                ];
            }
        }

        return $formatted;
    }
}
