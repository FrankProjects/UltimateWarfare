<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Game;

use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\UnbanRequest;
use FrankProjects\UltimateWarfare\Entity\User;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Repository\UnbanRequestRepository;
use FrankProjects\UltimateWarfare\Repository\UserRepository;
use FrankProjects\UltimateWarfare\Service\Action\UserActionService;
use FrankProjects\UltimateWarfare\Service\UserDataExportService;
use RuntimeException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class UserController extends BaseGameController
{
    private const array PROFILE_TABS = [
        'info' => 'Account Info',
        'password' => 'Password',
        'data' => 'Your Data',
        'surrender' => 'Surrender',
    ];

    private UserRepository $userRepository;
    private UnbanRequestRepository $unbanRequestRepository;
    private UserActionService $userActionService;

    public function __construct(
        UserRepository $userRepository,
        UnbanRequestRepository $unbanRequestRepository,
        UserActionService $userActionService
    ) {
        $this->userRepository = $userRepository;
        $this->unbanRequestRepository = $unbanRequestRepository;
        $this->userActionService = $userActionService;
    }

    public function deleteAccount(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        Security $security
    ): Response {
        $user = $this->getGameUser();
        $error = null;

        if ($request->isMethod(Request::METHOD_POST)) {
            $error = $this->getDeleteAccountError($request, $passwordHasher, $user);

            if ($error === null) {
                try {
                    $this->userActionService->deleteUser($user);
                } catch (RuntimeException $e) {
                    $error = $this->getErrorMessage($e);
                }
            }

            if ($error === null) {
                $security->logout(false);
                $this->addFlash('success', 'Your account has been deleted.');
                return $this->redirectToRoute('Site/Homepage');
            }
        }

        // An error status rolls back the request transaction (PlayerRequestSubscriber)
        return $this->render(
            'game/deleteAccount.html.twig',
            [
                'user' => $user,
                'error' => $error,
            ],
            new Response(null, $error === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY)
        );
    }

    private function getDeleteAccountError(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        User $user
    ): ?string {
        if (!$this->isCsrfTokenValid('delete_account', (string) $request->request->get('_token'))) {
            return 'Invalid CSRF token, please try again.';
        }

        if (!$passwordHasher->isPasswordValid($user, (string) $request->request->get('password'))) {
            return 'Wrong password!';
        }

        return null;
    }

    public function banned(Request $request): Response
    {
        $user = $this->getGameUser(allowBanned: true);
        if (!$user->isBanned()) {
            $this->addFlash('error', 'You are not banned!');
            return $this->redirectToRoute('Game/WorldMap');
        }

        $unbanRequest = $this->unbanRequestRepository->findByUser($user);

        if ($unbanRequest === null) {
            $unbanRequest = new UnbanRequest();
        }

        if ($request->isMethod(Request::METHOD_POST)) {
            $unbanReason = trim((string) $request->request->get('post'));

            $unbanRequest->setPost($unbanReason);
            $unbanRequest->setUser($user);
            $this->unbanRequestRepository->save($unbanRequest);

            $this->addFlash('success', 'We have received your request, we will try to read your request ASAP...');
        }

        return $this->render(
            'game/banned.html.twig',
            [
                'user' => $user,
                'unbanRequest' => $unbanRequest
            ]
        );
    }

    /**
     * The profile panel (templates/v2/game/world/profile/): ?tab=info|password|data|surrender
     */
    public function profileApi(Request $request): Response
    {
        $user = $this->getGameUser();
        $player = $this->getPlayer();
        $tab = $request->query->getString('tab', 'info');

        return $this->render('v2/game/world/profile/panel.html.twig', [
            'tabs' => self::PROFILE_TABS,
            'tab' => array_key_exists($tab, self::PROFILE_TABS) ? $tab : 'info',
            'user' => $user,
            'accountType' => $this->getAccountType(),
            'canSurrender' => $player->canSurrender(),
            'isWorldFinished' => $player->getWorld()->isFinished(),
            'isFederationGeneral' => $player->getFederation() !== null
                && $player->getFederationHierarchy() === Player::FEDERATION_HIERARCHY_GENERAL,
        ]);
    }

    /**
     * "Download my data" (GDPR right of access); not available to banned users (UserSubscriber blocks the API).
     */
    public function exportDataApi(UserDataExportService $userDataExportService): JsonResponse
    {
        $user = $this->getGameUser();

        $response = new JsonResponse(
            $userDataExportService->export($user),
            Response::HTTP_OK,
            ['Content-Disposition' => 'attachment; filename="ultimate-warfare-data.json"']
        );
        $response->setEncodingOptions(JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $response;
    }

    public function surrenderApi(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        PlayerRepository $playerRepository
    ): JsonResponse {
        $player = $this->getPlayer();
        $user = $this->getGameUser();

        try {
            /** @var array{password?: string} $data */
            $data = json_decode($request->getContent(), true);
            $password = $data['password'] ?? '';

            if ($password === '') {
                return new JsonResponse(
                    ['success' => false, 'message' => 'Password is required.'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            if (!$passwordHasher->isPasswordValid($user, $password)) {
                return new JsonResponse(
                    ['success' => false, 'message' => 'Wrong password!'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            if ($player->getWorld()->isFinished()) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'You cannot surrender in a finished world!',
                ], Response::HTTP_BAD_REQUEST);
            }

            if (!$player->canSurrender()) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'You cannot surrender for the first 48 hours!',
                ], Response::HTTP_BAD_REQUEST);
            }

            if (
                $player->getFederation() !== null
                && $player->getFederationHierarchy() === Player::FEDERATION_HIERARCHY_GENERAL
            ) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'You cannot surrender while you are a Federation General. '
                        . 'Please hand over or disband your Federation first.',
                ], Response::HTTP_BAD_REQUEST);
            }

            $playerRepository->remove($player);

            return new JsonResponse([
                'success' => true,
                'message' => 'You have surrendered your empire...',
                'redirect' => '/game/world/select',
            ]);
        } catch (\Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => 'An error occurred.'],
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    /**
     * Checking the current password is limited to password_change.limit attempts per interval
     * (config/packages/framework.yaml), so a stolen session can't be used to guess it
     */
    public function changePasswordApi(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        RateLimiterFactoryInterface $passwordChangeLimiter
    ): JsonResponse {
        $user = $this->getGameUser();

        try {
            /** @var array{oldPassword?: string, newPassword?: string, newPasswordRepeat?: string} $data */
            $data = json_decode($request->getContent(), true);
            $oldPassword = $data['oldPassword'] ?? '';
            $newPassword = $data['newPassword'] ?? '';
            $newPasswordRepeat = $data['newPasswordRepeat'] ?? '';

            if ($oldPassword === '' || $newPassword === '') {
                return new JsonResponse(
                    ['success' => false, 'message' => 'All fields are required.'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            // The same rule as the registration (RegistrationType); the maximum keeps hashing cheap
            if (strlen($newPassword) < 8 || strlen($newPassword) > 4096) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'New password must be at least 8 characters.',
                ], Response::HTTP_BAD_REQUEST);
            }

            if ($newPassword !== $newPasswordRepeat) {
                return new JsonResponse(
                    ['success' => false, 'message' => 'New passwords do not match.'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            $limiter = $passwordChangeLimiter->create('user_' . $user->getId());
            if (!$limiter->consume()->isAccepted()) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Too many attempts, please try again in 15 minutes.',
                ], Response::HTTP_TOO_MANY_REQUESTS);
            }

            if (!$passwordHasher->isPasswordValid($user, $oldPassword)) {
                return new JsonResponse(
                    ['success' => false, 'message' => 'Old password is invalid.'],
                    Response::HTTP_BAD_REQUEST
                );
            }
            $limiter->reset();

            $newEncodedPassword = $passwordHasher->hashPassword($user, $newPassword);
            $user->setPassword($newEncodedPassword);
            $this->userRepository->save($user);

            return new JsonResponse(['success' => true, 'message' => 'Password changed successfully!']);
        } catch (\Throwable $e) {
            return new JsonResponse(
                ['success' => false, 'message' => 'An error occurred.'],
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    private function getAccountType(): string
    {
        $user = $this->getGameUser();
        $roles = $user->getRoles();

        if (in_array('ROLE_PLAYER', $roles, true)) {
            return 'Player';
        }

        if (in_array('ROLE_ADMIN', $roles, true)) {
            return 'Admin';
        }

        return 'Guest';
    }
}
