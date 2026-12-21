<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service\Action;

use DateTimeImmutable;
use Exception;
use FrankProjects\UltimateWarfare\Entity\User;
use FrankProjects\UltimateWarfare\Repository\UserRepository;
use FrankProjects\UltimateWarfare\Service\MailService;
use FrankProjects\UltimateWarfare\Util\TokenGenerator;
use RuntimeException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class RegisterActionService
{
    private MailService $mailService;
    private UserPasswordHasherInterface $passwordHasher;
    private UserRepository $userRepository;

    public function __construct(
        MailService $mailService,
        UserPasswordHasherInterface $passwordHasher,
        UserRepository $userRepository
    ) {
        $this->mailService = $mailService;
        $this->passwordHasher = $passwordHasher;
        $this->userRepository = $userRepository;
    }

    public function verifyEmail(string $token): void
    {
        $user = $this->userRepository->findByEmailVerificationToken($token);

        if ($user === null) {
            throw new RuntimeException("User with this token does not exist");
        }

        $user->setEmailVerificationToken(null);
        $user->setEmailVerified(true);
        $this->userRepository->save($user);
    }

    /**
     * An email address that already has an account gets a mail about the attempt and no new account, but the caller
     * sees no difference: the registration form must not reveal which addresses have an account. Usernames are
     * public, so a taken username is reported.
     *
     * @param User $user
     * @param string $plainPassword
     * @throws Exception
     */
    public function register(User $user, string $plainPassword): void
    {
        $password = $this->passwordHasher->hashPassword($user, $plainPassword);
        $user->setPassword($password);

        try {
            $generator = new TokenGenerator();
            $token = $generator->generateToken(40);
        } catch (Exception $exception) {
            throw new RuntimeException('TokenGenerator failed!');
        }

        $user->setSignedUpAt(new DateTimeImmutable());
        $user->setEmailVerificationToken($token);

        if ($this->userRepository->findByUsername($user->getUsername()) !== null) {
            throw new RuntimeException('User with this username already exist!');
        }

        $existingUser = $this->userRepository->findByEmail($user->getEmail());
        if ($existingUser !== null) {
            try {
                $this->mailService->sendRegistrationAttemptMail($existingUser);
            } catch (RuntimeException) {
                // Logged by MailService; reporting it would reveal that the address has an account
            }
            return;
        }

        $this->userRepository->save($user);
        $this->mailService->sendRegistrationMail($user);
    }
}
