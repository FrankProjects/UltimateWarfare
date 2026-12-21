<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Game;

use FrankProjects\UltimateWarfare\Entity\MarketItem;
use FrankProjects\UltimateWarfare\Repository\MarketItemRepository;
use FrankProjects\UltimateWarfare\Service\Action\MarketActionService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class MarketController extends BaseGameController
{
    private const array TABS = ['buy' => 'Buy', 'sell' => 'Sell', 'orders' => 'My Orders', 'place' => 'Place Order'];

    private MarketItemRepository $marketItemRepository;
    private MarketActionService $marketActionService;

    public function __construct(
        MarketItemRepository $marketItemRepository,
        MarketActionService $marketActionService
    ) {
        $this->marketItemRepository = $marketItemRepository;
        $this->marketActionService = $marketActionService;
    }

    /**
     * The market panel (templates/v2/game/world/market/): the Buy tab lists sell orders, the Sell tab buy orders
     */
    public function panelApi(string $tab): Response
    {
        $player = $this->getPlayer();
        if (!$player->getWorld()->getMarket()) {
            return new JsonResponse(
                ['success' => false, 'message' => 'Market not enabled'],
                Response::HTTP_BAD_REQUEST
            );
        }

        $tab = array_key_exists($tab, self::TABS) ? $tab : 'buy';
        $items = match ($tab) {
            'buy' => $this->marketItemRepository->findByWorldMarketItemType($player->getWorld(), MarketItem::TYPE_SELL),
            'sell' => $this->marketItemRepository->findByWorldMarketItemType($player->getWorld(), MarketItem::TYPE_BUY),
            'orders' => $player->getMarketItems(),
            default => [],
        };

        return $this->render('v2/game/world/market/panel.html.twig', [
            'player' => $player,
            'tabs' => self::TABS,
            'tab' => $tab,
            'items' => $items,
        ]);
    }

    public function marketActionApi(string $action, int $marketItemId): JsonResponse
    {
        try {
            $player = $this->getPlayer();
            match ($action) {
                'buy' => $this->marketActionService->buyOrder($player, $marketItemId),
                'sell' => $this->marketActionService->sellOrder($player, $marketItemId),
                'cancel' => $this->marketActionService->cancelOrder($player, $marketItemId),
            };

            return new JsonResponse(['success' => true, 'message' => 'Order processed successfully']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    public function marketCreateOrderApi(Request $request): JsonResponse
    {
        try {
            $player = $this->getPlayer();
            $data = json_decode($request->getContent(), true);
            if (!is_array($data)) {
                throw new \RuntimeException('Invalid request data');
            }
            $resource = isset($data['resource']) && is_string($data['resource']) ? $data['resource'] : '';
            $price = isset($data['price']) && is_int($data['price']) ? $data['price'] : 0;
            $amount = isset($data['amount']) && is_int($data['amount']) ? $data['amount'] : 0;
            $type = isset($data['type']) && is_string($data['type']) ? $data['type'] : '';
            $this->marketActionService->createOrder($player, $resource, $price, $amount, $type);

            return new JsonResponse(['success' => true, 'message' => 'Order created successfully']);
        } catch (Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => $this->getErrorMessage($e)],
                Response::HTTP_BAD_REQUEST
            );
        }
    }
}
