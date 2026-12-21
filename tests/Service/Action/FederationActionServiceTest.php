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
}
