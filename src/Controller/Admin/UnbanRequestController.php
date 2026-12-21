<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Admin;

use FrankProjects\UltimateWarfare\Repository\UnbanRequestRepository;
use FrankProjects\UltimateWarfare\Service\Action\UserActionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class UnbanRequestController extends AbstractController
{
    private UnbanRequestRepository $unbanRequestRepository;
    private UserActionService $userActionService;

    public function __construct(
        UnbanRequestRepository $unbanRequestRepository,
        UserActionService $userActionService
    ) {
        $this->unbanRequestRepository = $unbanRequestRepository;
        $this->userActionService = $userActionService;
    }

    public function list(): Response
    {
        return $this->render(
            'admin/unbanrequest/list.html.twig',
            [
                'unbanRequests' => $this->unbanRequestRepository->findAll()
            ]
        );
    }

    public function remove(Request $request, int $unbanRequestId): RedirectResponse
    {
        $token = (string) $request->request->get('_token');
        if (!$this->isCsrfTokenValid('admin_unban_request_remove_' . $unbanRequestId, $token)) {
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('Admin/UnbanRequest/List', [], 302);
        }

        $unbanRequest = $this->unbanRequestRepository->find($unbanRequestId);
        if ($unbanRequest === null) {
            $this->addFlash('error', 'UnbanRequest does not exist');
            return $this->redirectToRoute('Admin/UnbanRequest/List', [], 302);
        }

        $this->unbanRequestRepository->remove($unbanRequest);
        $this->addFlash('success', 'UnbanRequest removed!');
        return $this->redirectToRoute('Admin/UnbanRequest/List', [], 302);
    }

    public function unban(Request $request, int $unbanRequestId): RedirectResponse
    {
        $token = (string) $request->request->get('_token');
        if (!$this->isCsrfTokenValid('admin_unban_request_unban_' . $unbanRequestId, $token)) {
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('Admin/UnbanRequest/List', [], 302);
        }

        $unbanRequest = $this->unbanRequestRepository->find($unbanRequestId);
        if ($unbanRequest === null) {
            $this->addFlash('error', 'UnbanRequest does not exist');
            return $this->redirectToRoute('Admin/UnbanRequest/List', [], 302);
        }

        $this->userActionService->unban($unbanRequest->getUser());
        $this->addFlash('success', 'User unbanned!!');
        return $this->redirectToRoute('Admin/UnbanRequest/List', [], 302);
    }
}
