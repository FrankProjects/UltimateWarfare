<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\Action;

use FrankProjects\UltimateWarfare\Entity\User;
use FrankProjects\UltimateWarfare\Repository\UserRepository;
use FrankProjects\UltimateWarfare\Service\Action\RegisterActionService;
use FrankProjects\UltimateWarfare\Service\MailService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class RegisterActionServiceTest extends TestCase
{
    public function testExistingEmailGetsAMailInsteadOfAnErrorOrAnAccount(): void
    {
        $existingUser = $this->createUser('existing@example.com', 'existing');
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findByEmail')->willReturn($existingUser);
        $userRepository->method('findByUsername')->willReturn(null);
        $userRepository->expects(self::never())->method('save');

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->with(self::callback(
            static function (Email $email): bool {
                return $email->getTo()[0]->getAddress() === 'existing@example.com'
                    && str_contains((string) $email->getTextBody(), 'already have an account');
            }
        ));

        $this->createService($userRepository, $mailer)->register(
            $this->createUser('existing@example.com', 'newname'),
            'password123'
        );
    }

    public function testFailingAttemptMailIsNotReported(): void
    {
        $userRepository = self::createStub(UserRepository::class);
        $userRepository->method('findByEmail')->willReturn($this->createUser('existing@example.com', 'existing'));
        $userRepository->method('findByUsername')->willReturn(null);

        $mailer = self::createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('SMTP down'));

        $this->createService($userRepository, $mailer)->register(
            $this->createUser('existing@example.com', 'newname'),
            'password123'
        );

        $this->expectNotToPerformAssertions();
    }

    public function testTakenUsernameIsReported(): void
    {
        $userRepository = self::createStub(UserRepository::class);
        $userRepository->method('findByUsername')->willReturn($this->createUser('other@example.com', 'taken'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('User with this username already exist!');

        $this->createService($userRepository, self::createStub(MailerInterface::class))->register(
            $this->createUser('new@example.com', 'taken'),
            'password123'
        );
    }

    public function testNewUserIsSavedAndGetsTheVerificationMail(): void
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findByEmail')->willReturn(null);
        $userRepository->method('findByUsername')->willReturn(null);
        $userRepository->expects(self::once())->method('save');

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send');

        $this->createService($userRepository, $mailer)->register(
            $this->createUser('new@example.com', 'newname'),
            'password123'
        );
    }

    private function createService(UserRepository $userRepository, MailerInterface $mailer): RegisterActionService
    {
        $twig = new Environment(new FilesystemLoader(__DIR__ . '/../../../templates'), ['strict_variables' => true]);
        $twig->addFunction(new TwigFunction('url', static fn (string $name): string => 'https://example.com/' . $name));

        $passwordHasher = self::createStub(UserPasswordHasherInterface::class);
        $passwordHasher->method('hashPassword')->willReturn('hash');

        return new RegisterActionService(
            new MailService(new NullLogger(), $twig, $mailer),
            $passwordHasher,
            $userRepository
        );
    }

    private function createUser(string $email, string $username): User
    {
        $user = new User();
        $user->setId(1);
        $user->setEmail($email);
        $user->setUsername($username);

        return $user;
    }
}
