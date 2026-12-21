<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\Action;

use FrankProjects\UltimateWarfare\Entity\Message;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Repository\MessageRepository;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Service\Action\MessageActionService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class MessageActionServiceTest extends TestCase
{
    public function testSubjectLongerThanTheLimitIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The subject can have at most 32 characters');

        $this->createService()->sendMessage(
            $this->createPlayer(),
            str_repeat('a', Message::SUBJECT_MAX_LENGTH + 1),
            'Hello',
            'other',
            false
        );
    }

    public function testMessageLongerThanTheLimitIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('A message can have at most 1000 characters');

        $this->createService()->sendMessage(
            $this->createPlayer(),
            'Hello',
            str_repeat('a', Message::MESSAGE_MAX_LENGTH + 1),
            'other',
            false
        );
    }

    public function testLimitsCountCharactersNotBytes(): void
    {
        $playerRepository = self::createStub(PlayerRepository::class);
        $playerRepository->method('findByNameAndWorld')->willReturn(null);

        // Within the limit in characters, over it in bytes: the next check (the recipient) is reached
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No such player');

        (new MessageActionService($playerRepository, self::createStub(MessageRepository::class)))->sendMessage(
            $this->createPlayer(),
            str_repeat('é', Message::SUBJECT_MAX_LENGTH),
            'Hello',
            'other',
            false
        );
    }

    private function createService(): MessageActionService
    {
        return new MessageActionService(
            self::createStub(PlayerRepository::class),
            self::createStub(MessageRepository::class)
        );
    }

    private function createPlayer(): Player
    {
        $player = new Player();
        $player->setWorld(new World());

        return $player;
    }
}
