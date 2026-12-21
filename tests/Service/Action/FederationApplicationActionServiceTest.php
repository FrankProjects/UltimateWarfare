<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\Action;

use FrankProjects\UltimateWarfare\Entity\Federation;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Repository\FederationApplicationRepository;
use FrankProjects\UltimateWarfare\Repository\FederationNewsRepository;
use FrankProjects\UltimateWarfare\Repository\FederationRepository;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Repository\ReportRepository;
use FrankProjects\UltimateWarfare\Service\Action\FederationApplicationActionService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class FederationApplicationActionServiceTest extends TestCase
{
    /**
     * @return array<string, array{int}>
     */
    public static function rankBelowGeneralProvider(): array
    {
        return [
            'recruit' => [Player::FEDERATION_HIERARCHY_RECRUIT],
            'captain' => [Player::FEDERATION_HIERARCHY_CAPTAIN],
            'staff general' => [Player::FEDERATION_HIERARCHY_STAFF_GENERAL],
        ];
    }

    #[DataProvider('rankBelowGeneralProvider')]
    public function testOnlyGeneralCanAcceptApplications(int $hierarchy): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("You don't have permission to manage applications!");

        $this->createService()->acceptFederationApplication($this->createMember($hierarchy), 1);
    }

    #[DataProvider('rankBelowGeneralProvider')]
    public function testOnlyGeneralCanRejectApplications(int $hierarchy): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("You don't have permission to manage applications!");

        $this->createService()->rejectFederationApplication($this->createMember($hierarchy), 1);
    }

    public function testGeneralCanManageApplications(): void
    {
        $this->createService()->ensureCanManageApplications(
            $this->createMember(Player::FEDERATION_HIERARCHY_GENERAL)
        );

        $this->expectNotToPerformAssertions();
    }

    private function createMember(int $hierarchy): Player
    {
        $world = new World();
        $world->setFederation(true);

        $player = new Player();
        $player->setWorld($world);
        $player->setFederation(new Federation());
        $player->setFederationHierarchy($hierarchy);

        return $player;
    }

    private function createService(): FederationApplicationActionService
    {
        return new FederationApplicationActionService(
            self::createStub(FederationRepository::class),
            self::createStub(FederationApplicationRepository::class),
            self::createStub(FederationNewsRepository::class),
            self::createStub(PlayerRepository::class),
            self::createStub(ReportRepository::class)
        );
    }
}
