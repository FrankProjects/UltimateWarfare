<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Controller\Site;

use DateTimeImmutable;
use FrankProjects\UltimateWarfare\Entity\User;
use FrankProjects\UltimateWarfare\Form\ResetPasswordType;
use FrankProjects\UltimateWarfare\Repository\UserRepository;
use FrankProjects\UltimateWarfare\Service\MailService;
use FrankProjects\UltimateWarfare\Util\TokenGenerator;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Throwable;

final class ResetPasswordController extends AbstractController
{
    /** A reset link is valid this long; a new one can only be requested after the previous one expired */
    private const int PASSWORD_RESET_TOKEN_LIFETIME_SECONDS = 60 * 60;

    private MailService $mailService;
    private UserPasswordHasherInterface $passwordHasher;
    private UserRepository $userRepository;
    private LoggerInterface $logger;

    public function __construct(
        MailService $mailService,
        UserPasswordHasherInterface $passwordHasher,
        UserRepository $userRepository,
        LoggerInterface $logger
    ) {
        $this->mailService = $mailService;
        $this->passwordHasher = $passwordHasher;
        $this->userRepository = $userRepository;
        $this->logger = $logger;
    }

    public function requestPasswordReset(Request $request): Response
    {
        $email = (string) $request->request->get('email');
        if ($email !== '') {
            $user = $this->userRepository->findByEmail($email);

            // Only verified accounts without an active reset link get a mail
            if ($user !== null && $user->isEmailVerified() && !$this->isPasswordResetTokenActive($user)) {
                $generator = new TokenGenerator();
                $token = $generator->generateToken(40);

                $user->setPasswordResetRequestedAt(new DateTimeImmutable());
                $user->setPasswordResetToken($token);
                $this->userRepository->save($user);

                try {
                    $this->mailService->sendPasswordResetMail($user, (string) $request->getClientIp());
                } catch (Throwable $e) {
                    $this->logger->error(
                        "Could not send a password reset email to user {$user->getId()}: {$e->getMessage()}"
                    );
                }
            }

            // The same answer whether or not the account exists, so the form can't be used to find accounts
            $this->addFlash(
                'success',
                'If an account with a verified email address exists for this address, we have sent it a password'
                . ' reset link. It is valid for one hour; check your spam folder if you do not see it.'
            );
        }

        return $this->render('site/requestPasswordReset.html.twig');
    }

    public function resetPassword(Request $request, string $token): Response
    {
        $user = $this->userRepository->findByPasswordResetToken($token);

        if ($user !== null && $this->isPasswordResetTokenActive($user)) {
            $form = $this->createForm(ResetPasswordType::class);

            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                /** @var string $plainPassword */
                $plainPassword = $form->get('plainPassword')->getData();
                $password = $this->passwordHasher->hashPassword($user, $plainPassword);
                $user->setPassword($password);
                $user->setPasswordResetToken(null);
                $this->userRepository->save($user);

                $this->addFlash('success', 'You successfully changed your password!');
                return $this->redirectToRoute('Site/Login');
            }

            return $this->render(
                'site/resetPassword.html.twig',
                [
                    'form' => $form->createView(),
                    'token' => $token
                ]
            );
        }

        $this->addFlash('error', 'Invalid or expired password reset link!');
        return $this->redirectToRoute('Site/Login');
    }

    private function isPasswordResetTokenActive(User $user): bool
    {
        $requestedAt = $user->getPasswordResetRequestedAt();

        return $user->getPasswordResetToken() !== null
            && $requestedAt !== null
            && $requestedAt->getTimestamp() + self::PASSWORD_RESET_TOKEN_LIFETIME_SECONDS >= time();
    }
}
