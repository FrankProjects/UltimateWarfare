<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service;

use FrankProjects\UltimateWarfare\Entity\Federation;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Service\FederationPanelService;
use PHPUnit\Framework\TestCase;

class FederationPanelServiceTest extends TestCase
{
    private FederationPanelService $service;

    #[\Override]
    protected function setUp(): void
    {
        $this->service = new FederationPanelService();
    }

    public function testNoTabsWhenFederationsAreDisabled(): void
    {
        $player = $this->createPlayer(federationsEnabled: false);

        self::assertSame([], $this->service->getTabs($player));
        self::assertNull($this->service->resolveTab($player, 'overview'));
    }

    public function testPlayerWithoutFederationSeesListAndCreate(): void
    {
        $player = $this->createPlayer();

        self::assertSame(['federations', 'create'], array_keys($this->service->getTabs($player)));
        self::assertSame('federations', $this->service->resolveTab($player, ''));
        self::assertSame('create', $this->service->resolveTab($player, 'create'));
    }

    public function testMemberSeesMemberTabsOnly(): void
    {
        $player = $this->createPlayer(new Federation(), Player::FEDERATION_HIERARCHY_STAFF_GENERAL);

        self::assertSame(['overview', 'news', 'bank', 'aid'], array_keys($this->service->getTabs($player)));
    }

    public function testMemberAskingForGeneralTabGetsOverview(): void
    {
        $player = $this->createPlayer(new Federation(), Player::FEDERATION_HIERARCHY_RECRUIT);

        self::assertSame('overview', $this->service->resolveTab($player, 'settings'));
        self::assertSame('overview', $this->service->resolveTab($player, 'applications'));
        self::assertSame('overview', $this->service->resolveTab($player, 'create'));
    }

    public function testGeneralSeesSettingsAndApplications(): void
    {
        $player = $this->createPlayer(new Federation(), Player::FEDERATION_HIERARCHY_GENERAL);

        self::assertSame(
            ['overview', 'news', 'bank', 'aid', 'settings', 'applications'],
            array_keys($this->service->getTabs($player))
        );
        self::assertSame('applications', $this->service->resolveTab($player, 'applications'));
    }

    private function createPlayer(
        ?Federation $federation = null,
        int $hierarchy = 0,
        bool $federationsEnabled = true
    ): Player {
        $world = new World();
        $world->setFederation($federationsEnabled);

        $player = new Player();
        $player->setWorld($world);
        $player->setFederation($federation);
        $player->setFederationHierarchy($hierarchy);

        return $player;
    }
}
