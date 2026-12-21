<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\Action;

use Doctrine\ORM\EntityManagerInterface;
use FrankProjects\UltimateWarfare\Entity\Federation;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Repository\FederationNewsRepository;
use FrankProjects\UltimateWarfare\Repository\FederationRepository;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Repository\ReportRepository;
use FrankProjects\UltimateWarfare\Service\Action\FederationActionService;
use FrankProjects\UltimateWarfare\Tests\Service\CreatesPlayerStateUpdaterService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class FederationActionServiceTest extends TestCase
{
    use CreatesPlayerStateUpdaterService;

    public function testAidToPlayerOutsideTheFederationIsRefusedWithoutSettlingOrLockingThem(): void
    {
        $world = new World();
        $world->setFederation(true);

        $ownFederation = new Federation();
        $ownFederation->setId(1);
        $player = new Player();
        $player->setId(1);
        $player->setWorld($world);
        $player->setFederation($ownFederation);

        $otherFederation = new Federation();
        $otherFederation->setId(2);
        $outsider = new Player();
        $outsider->setId(2);
        $outsider->setWorld($world);
        $outsider->setFederation($otherFederation);

        $playerRepository = self::createStub(PlayerRepository::class);
        $playerRepository->method('find')->willReturn($outsider);

        // Settling a player starts a transaction that locks their row
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('beginTransaction');

        $service = new FederationActionService(
            self::createStub(FederationRepository::class),
            self::createStub(FederationNewsRepository::class),
            $playerRepository,
            self::createStub(ReportRepository::class),
            $this->createPlayerStateUpdaterService(entityManager: $entityManager)
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Player is not in your Federation!');

        $service->sendAid($player, 2, ['cash' => '100']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidFederationNameProvider(): array
    {
        $message = 'Federation name must be 3 to 25 characters: letters, digits, "_" and "-"';

        return [
            'empty' => ['', $message],
            'only spaces' => ['   ', $message],
            'too long' => [str_repeat('a', 26), $message],
            'html' => ['<b>x</b>', $message],
        ];
    }

    #[DataProvider('invalidFederationNameProvider')]
    public function testCreateFederationRejectsInvalidName(string $name, string $message): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);

        $this->createNameService()->createFederation($this->createPlayerInFederationWorld(null), $name);
    }

    #[DataProvider('invalidFederationNameProvider')]
    public function testChangeFederationNameRejectsInvalidName(string $name, string $message): void
    {
        $player = $this->createPlayerInFederationWorld(new Federation());
        $player->setFederationHierarchy(Player::FEDERATION_HIERARCHY_GENERAL);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);

        $this->createNameService()->changeFederationName($player, $name);
    }

    public function testFederationNameIsSavedWithoutSurroundingSpaces(): void
    {
        $federation = new Federation();
        $player = $this->createPlayerInFederationWorld($federation);
        $player->setFederationHierarchy(Player::FEDERATION_HIERARCHY_GENERAL);

        $this->createNameService()->changeFederationName($player, '  ' . str_repeat('a', 25) . '  ');

        self::assertSame(str_repeat('a', 25), $federation->getName());
    }

    public function testLeadershipMessageLongerThanTheLimitIsRefused(): void
    {
        $federation = new Federation();
        $player = $this->createPlayerInFederationWorld($federation);
        $player->setFederationHierarchy(Player::FEDERATION_HIERARCHY_GENERAL);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The leadership message can have at most 2000 characters');

        $this->createNameService()->updateLeadershipMessage(
            $player,
            str_repeat('a', Federation::LEADER_MESSAGE_MAX_LENGTH + 1)
        );
    }

    private function createPlayerInFederationWorld(?Federation $federation): Player
    {
        $world = new World();
        $world->setFederation(true);

        $player = new Player();
        $player->setWorld($world);
        $player->setFederation($federation);

        return $player;
    }

    private function createNameService(): FederationActionService
    {
        return new FederationActionService(
            self::createStub(FederationRepository::class),
            self::createStub(FederationNewsRepository::class),
            self::createStub(PlayerRepository::class),
            self::createStub(ReportRepository::class),
            $this->createPlayerStateUpdaterService()
        );
    }
}
