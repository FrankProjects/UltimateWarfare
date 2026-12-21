<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Admin;

use DateTimeImmutable;
use FrankProjects\UltimateWarfare\Entity\User;
use FrankProjects\UltimateWarfare\Repository\UserIpLogRepository;
use FrankProjects\UltimateWarfare\Repository\UserRepository;
use FrankProjects\UltimateWarfare\Service\Action\UserActionService;
use RuntimeException;
use FrankProjects\UltimateWarfare\Controller\BaseController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class UserController extends BaseController
{
    private const int USERS_PER_PAGE = 50;
    private const int IP_LOGS_SHOWN = 50;

    private UserRepository $userRepository;
    private UserIpLogRepository $userIpLogRepository;
    private UserActionService $userActionService;

    public function __construct(
        UserRepository $userRepository,
        UserIpLogRepository $userIpLogRepository,
        UserActionService $userActionService
    ) {
        $this->userRepository = $userRepository;
        $this->userIpLogRepository = $userIpLogRepository;
        $this->userActionService = $userActionService;
    }

    public function ban(Request $request, int $userId): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('admin_user_ban_' . $userId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
        }

        $user = $this->getUserObject($userId);
        if ($user->isBanned()) {
            $this->addFlash('error', 'User is already banned');
        } else {
            $user->setBanned(true);
            $this->userRepository->save($user);
            $this->addFlash('success', 'User banned!');
        }

        return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
    }

    public function unban(Request $request, int $userId): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('admin_user_unban_' . $userId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
        }

        $user = $this->getUserObject($userId);
        if (!$user->isBanned()) {
            $this->addFlash('error', 'User is not banned');
        } else {
            $this->userActionService->unban($user);
            $this->addFlash('success', 'User unbanned!');
        }

        return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
    }

    public function verifyEmail(Request $request, int $userId): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('admin_user_verify_email_' . $userId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
        }

        $user = $this->getUserObject($userId);
        if ($user->isEmailVerified()) {
            $this->addFlash('error', 'User email address is already verified');
        } else {
            $user->setEmailVerified(true);
            $user->setEmailVerificationToken(null);
            $this->userRepository->save($user);
            $this->addFlash('success', 'User email address marked as verified!');
        }

        return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
    }

    public function forumBan(Request $request, int $userId): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('admin_user_forum_ban_' . $userId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
        }

        $user = $this->getUserObject($userId);
        if ($user->isForumBanned()) {
            $this->addFlash('error', 'User is already forum banned');
        } else {
            $user->setForumBanned(true);
            $this->userRepository->save($user);
            $this->addFlash('success', 'User forum banned!');
        }

        return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
    }

    public function forumUnban(Request $request, int $userId): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('admin_user_forum_unban_' . $userId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
        }

        $user = $this->getUserObject($userId);
        if (!$user->isForumBanned()) {
            $this->addFlash('error', 'User is not forum banned');
        } else {
            $user->setForumBanned(false);
            $this->userRepository->save($user);
            $this->addFlash('success', 'User forum unbanned!');
        }

        return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
    }

    public function list(Request $request): Response
    {
        $filter = $request->attributes->getString('filter');
        $sort = $request->query->getString('sort') === 'lastSeen' ? 'lastSeen' : 'signup';
        $direction = $request->query->getString('direction') === 'asc' ? 'asc' : 'desc';

        $totalUsers = $this->userRepository->countForAdminList($filter);
        $totalPages = max(1, (int) ceil($totalUsers / self::USERS_PER_PAGE));
        $page = min(max(1, $request->query->getInt('page', 1)), $totalPages);

        $users = $this->userRepository->findForAdminList(
            $filter,
            $sort,
            $direction,
            self::USERS_PER_PAGE,
            ($page - 1) * self::USERS_PER_PAGE
        );

        return $this->render(
            'admin/user/list.html.twig',
            [
                'users' => $users,
                'filter' => $filter,
                'sort' => $sort,
                'direction' => $direction,
                'pagination' => [
                    'currentPage' => $page,
                    'totalPages' => $totalPages,
                    'totalUsers' => $totalUsers,
                ],
            ]
        );
    }

    public function makeAdmin(Request $request, int $userId): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('admin_user_make_admin_' . $userId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
        }

        try {
            $user = $this->getUserObject($userId);
            $this->userActionService->addRoleToUser($user, User::ROLE_ADMIN);
            $this->addFlash('success', 'Add admin role to user!');
        } catch (Throwable $e) {
            $this->addFlash('error', $this->getErrorMessage($e));
        }

        return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
    }

    public function removeAdmin(Request $request, int $userId): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('admin_user_remove_admin_' . $userId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
        }

        try {
            $user = $this->getUserObject($userId);
            $this->userActionService->removeRoleFromUser($user, User::ROLE_ADMIN);
            $this->addFlash('success', 'Removed admin role from user!');
        } catch (Throwable $e) {
            $this->addFlash('error', $this->getErrorMessage($e));
        }

        return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
    }

    /**
     * For account deletion requests that reach us by email or the contact form.
     */
    public function delete(Request $request, int $userId): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('admin_user_delete_' . $userId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
        }

        try {
            $user = $this->getUserObject($userId);
            if ($user->hasRole(User::ROLE_ADMIN)) {
                throw new RuntimeException('Remove the admin role before deleting this user');
            }

            if ((string) $request->request->get('confirmUsername') !== $user->getUsername()) {
                throw new RuntimeException('Type the username to confirm the deletion');
            }

            $username = $user->getUsername();
            $this->userActionService->deleteUser($user);
            $this->addFlash('success', "User {$username} deleted!");
        } catch (Throwable $e) {
            $this->addFlash('error', $this->getErrorMessage($e));
            return $this->redirectToRoute('Admin/User/Read', ['userId' => $userId]);
        }

        return $this->redirectToRoute('Admin/User/List');
    }

    public function read(int $userId): Response
    {
        $user = $this->getUserObject($userId);

        return $this->render(
            'admin/user/read.html.twig',
            [
                'user' => $user,
                'ipLogs' => $this->userIpLogRepository->findByUser($user, self::IP_LOGS_SHOWN),
                'sameIpUsers' => $this->getSameIpUsers($user),
            ]
        );
    }

    /**
     * Other users that used an IP address of this user, with the shared addresses and when they last used one.
     *
     * @return array<int, array{user: User, ips: array<int, string>, lastSeenAt: DateTimeImmutable}>
     */
    private function getSameIpUsers(User $user): array
    {
        $sameIpUsers = [];
        foreach ($this->userIpLogRepository->findOfOtherUsersSharingIpWith($user) as $userIpLog) {
            $otherUser = $userIpLog->getUser();
            $otherUserId = $otherUser->getId();

            if (!isset($sameIpUsers[$otherUserId])) {
                // Rows are ordered by lastSeenAt descending, so the first row is the most recent one
                $sameIpUsers[$otherUserId] = [
                    'user' => $otherUser,
                    'ips' => [],
                    'lastSeenAt' => $userIpLog->getLastSeenAt(),
                ];
            }

            if (!in_array($userIpLog->getIp(), $sameIpUsers[$otherUserId]['ips'], true)) {
                $sameIpUsers[$otherUserId]['ips'][] = $userIpLog->getIp();
            }
        }

        return array_values($sameIpUsers);
    }

    private function getUserObject(int $userId): User
    {
        $user = $this->userRepository->find($userId);
        if ($user === null) {
            throw new RuntimeException('User does not exist');
        }

        return $user;
    }
}
