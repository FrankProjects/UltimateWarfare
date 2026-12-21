<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Game;

use FrankProjects\UltimateWarfare\Entity\Message;
use FrankProjects\UltimateWarfare\Repository\MessageRepository;
use FrankProjects\UltimateWarfare\Service\Action\MessageActionService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Throwable;

final class MessageController extends BaseGameController
{
    private const int MESSAGES_PER_PAGE = 10;

    private MessageRepository $messageRepository;
    private MessageActionService $messageActionService;

    public function __construct(
        MessageRepository $messageRepository,
        MessageActionService $messageActionService
    ) {
        $this->messageRepository = $messageRepository;
        $this->messageActionService = $messageActionService;
    }

    /**
     * A player can send message_send.limit messages per interval (config/packages/framework.yaml), against spam
     */
    public function sendMessageApi(Request $request, RateLimiterFactoryInterface $messageSendLimiter): JsonResponse
    {
        try {
            $player = $this->getPlayer();

            if (!$messageSendLimiter->create('player_' . $player->getId())->consume()->isAccepted()) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'You are sending messages too quickly, please wait a minute',
                ], Response::HTTP_TOO_MANY_REQUESTS);
            }

            /** @var array{toPlayerName?: string, subject?: string, message?: string} $data */
            $data = json_decode($request->getContent(), true) ?? [];

            $this->messageActionService->sendMessage(
                $player,
                $data['subject'] ?? '',
                $data['message'] ?? '',
                $data['toPlayerName'] ?? '',
                false
            );

            return new JsonResponse([
                'success' => true,
                'message' => 'Message sent!'
            ]);
        } catch (Throwable $e) {
            return new JsonResponse([
                'success' => false,
                'message' => $this->getErrorMessage($e)
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * The inbox panel (templates/v2/game/world/messages/), a page past the last shows the last page
     */
    public function inboxApi(Request $request): Response
    {
        $player = $this->getPlayer();
        $totalMessages = $this->messageRepository->countNonDeletedMessagesToPlayer($player);
        $pagination = $this->getPagination($request, $totalMessages);
        $messages = $this->messageRepository->findNonDeletedMessagesToPlayer(
            $player,
            self::MESSAGES_PER_PAGE,
            ($pagination['currentPage'] - 1) * self::MESSAGES_PER_PAGE
        );

        return $this->render('v2/game/world/messages/list.html.twig', [
            'tab' => 'inbox',
            'messages' => $messages,
            'pagination' => $pagination,
        ]);
    }

    public function outboxApi(Request $request): Response
    {
        $player = $this->getPlayer();
        $totalMessages = $this->messageRepository->countNonDeletedMessagesFromPlayer($player);
        $pagination = $this->getPagination($request, $totalMessages);
        $messages = $this->messageRepository->findNonDeletedMessagesFromPlayer(
            $player,
            self::MESSAGES_PER_PAGE,
            ($pagination['currentPage'] - 1) * self::MESSAGES_PER_PAGE
        );

        return $this->render('v2/game/world/messages/list.html.twig', [
            'tab' => 'outbox',
            'messages' => $messages,
            'pagination' => $pagination,
        ]);
    }

    /**
     * @return array{currentPage: int, totalPages: int, totalMessages: int}
     */
    private function getPagination(Request $request, int $totalMessages): array
    {
        $totalPages = max(1, (int) ceil($totalMessages / self::MESSAGES_PER_PAGE));

        return [
            'currentPage' => min(max(1, $request->query->getInt('page', 1)), $totalPages),
            'totalPages' => $totalPages,
            'totalMessages' => $totalMessages,
        ];
    }

    /**
     * Reading a new message marks it as read; the panel passes the new unread count to the badge
     */
    public function readMessageApi(int $messageId): Response
    {
        try {
            $player = $this->getPlayer();
            $message = $this->messageActionService->getMessageByIdAndToPlayer($messageId, $player);

            if ($message->getStatus() === Message::MESSAGE_STATUS_NEW) {
                $message->setStatus(Message::MESSAGE_STATUS_READ);
                $this->messageRepository->save($message);
            }

            return $this->render('v2/game/world/messages/read.html.twig', [
                'tab' => 'inbox',
                'message' => $message,
                'unreadMessages' => $this->messageRepository->countUnreadMessagesToPlayer($player),
            ]);
        } catch (Throwable $e) {
            return new JsonResponse([
                'success' => false,
                'message' => $this->getErrorMessage($e)
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    public function readOutboxMessageApi(int $messageId): Response
    {
        try {
            $message = $this->messageActionService->getMessageByIdAndFromPlayer($messageId, $this->getPlayer());

            return $this->render('v2/game/world/messages/read.html.twig', [
                'tab' => 'outbox',
                'message' => $message,
                'unreadMessages' => null,
            ]);
        } catch (Throwable $e) {
            return new JsonResponse([
                'success' => false,
                'message' => $this->getErrorMessage($e)
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    public function deleteInboxMessageApi(int $messageId): JsonResponse
    {
        try {
            $player = $this->getPlayer();
            $this->messageActionService->deleteMessageFromInbox($player, $messageId);

            return new JsonResponse([
                'success' => true,
                'message' => 'Message deleted!',
                'unreadMessages' => $this->messageRepository->countUnreadMessagesToPlayer($player),
            ]);
        } catch (Throwable $e) {
            return new JsonResponse([
                'success' => false,
                'message' => $this->getErrorMessage($e)
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    public function deleteOutboxMessageApi(int $messageId): JsonResponse
    {
        try {
            $this->messageActionService->deleteMessageFromOutbox($this->getPlayer(), $messageId);

            return new JsonResponse([
                'success' => true,
                'message' => 'Message deleted!'
            ]);
        } catch (Throwable $e) {
            return new JsonResponse([
                'success' => false,
                'message' => $this->getErrorMessage($e)
            ], Response::HTTP_BAD_REQUEST);
        }
    }
}
