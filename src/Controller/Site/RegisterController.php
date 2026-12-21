<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Site;

use FrankProjects\UltimateWarfare\Form\RegistrationType;
use FrankProjects\UltimateWarfare\Entity\User;
use FrankProjects\UltimateWarfare\Service\Action\RegisterActionService;
use FrankProjects\UltimateWarfare\Controller\BaseController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class RegisterController extends BaseController
{
    private RegisterActionService $registerActionService;

    public function __construct(
        RegisterActionService $registerActionService
    ) {
        $this->registerActionService = $registerActionService;
    }

    public function register(Request $request): Response
    {
        $user = new User();
        $form = $this->createForm(RegistrationType::class, $user);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $plainPassword */
            $plainPassword = $form->get('plainPassword')->getData();

            try {
                $this->registerActionService->register($user, $plainPassword);
                $this->addFlash(
                    'success',
                    "You successfully created an account!"
                    . " An e-mail has been sent to {$user->getEmail()} with your email verification link..."
                );
            } catch (Throwable $e) {
                $this->addFlash('error', $this->getErrorMessage($e));
            }
        }

        return $this->render(
            'site/register.html.twig',
            [
                'form' => $form->createView(),
            ]
        );
    }

    public function verifyEmail(string $token): Response
    {
        try {
            $this->registerActionService->verifyEmail($token);
            $this->addFlash('success', 'You successfully verified your email address!');
        } catch (Throwable $e) {
            $this->addFlash('error', $this->getErrorMessage($e));
        }

        return $this->redirectToRoute('Site/Login');
    }
}
