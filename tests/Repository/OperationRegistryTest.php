<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Repository;

use Doctrine\Common\Collections\ArrayCollection;
use FrankProjects\UltimateWarfare\Entity\Operation\AdvancedSpyOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\BomberAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\StrategicBomberAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\SpyOperation;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\ResearchPlayer;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Repository\OperationRegistry;
use PHPUnit\Framework\TestCase;

class OperationRegistryTest extends TestCase
{
    private OperationRegistry $registry;

    #[\Override]
    protected function setUp(): void
    {
        $this->registry = new OperationRegistry(new GameUnitRegistry());
    }

    public function testFindReturnsOperationBySlug(): void
    {
        $operation = $this->registry->find('spy');
        self::assertNotNull($operation);
        self::assertInstanceOf(SpyOperation::class, $operation);
    }

    public function testEveryOperationHasARange(): void
    {
        foreach ($this->registry->findAll() as $operation) {
            self::assertGreaterThan(0, $this->registry->getMaxDistance($operation), $operation->getSlug());
        }
    }

    public function testOperationsOfAUnitReachAsFarAsTheUnitsMaxTravelDistance(): void
    {
        self::assertSame(2, $this->registry->getMaxDistance(new BomberAttackOperation()));
        self::assertSame(5, $this->registry->getMaxDistance(new StrategicBomberAttackOperation()));
    }

    public function testOperationsWithoutAUnitHaveTheirOwnRange(): void
    {
        self::assertSame(2, $this->registry->getMaxDistance(new SpyOperation()));
        self::assertSame(3, $this->registry->getMaxDistance(new AdvancedSpyOperation()));
    }

    public function testFindReturnsNullForUnknownSlug(): void
    {
        self::assertNull($this->registry->find('nonexistent'));
    }

    public function testFindAllReturnsAllOperations(): void
    {
        $operations = $this->registry->findAll();
        self::assertCount(10, $operations);
    }

    public function testFindEnabledReturnsOnlyEnabledOperations(): void
    {
        $operations = $this->registry->findEnabled();

        foreach ($operations as $operation) {
            self::assertTrue($operation->isEnabled());
        }
    }

    public function testFindAvailableForPlayerReturnsBaseOpsAtLowestLevel(): void
    {
        $player = $this->createPlayerWithResearch('spy-technology', 1);

        $operations = $this->registry->findAvailableForPlayer($player);
        $slugs = array_map(static fn ($o) => $o->getSlug(), $operations);

        self::assertContains('spy', $slugs);
        self::assertNotContains('advanced-spy', $slugs);
    }

    public function testFindAvailableForPlayerUnlocksAdvancedOpAtHigherLevel(): void
    {
        $player = $this->createPlayerWithResearch('spy-technology', 2);

        $operations = $this->registry->findAvailableForPlayer($player);
        $slugs = array_map(static fn ($o) => $o->getSlug(), $operations);

        self::assertContains('spy', $slugs);
        self::assertContains('advanced-spy', $slugs);

        // Sanity check the advanced op is wired to the consolidated research
        self::assertSame('spy-technology', (new AdvancedSpyOperation())->getResearchSlug());
    }

    public function testFindAvailableForPlayerReturnsEmptyWhenNoResearch(): void
    {
        $player = self::createStub(Player::class);
        $player->method('getPlayerResearch')->willReturn(new ArrayCollection());

        $operations = $this->registry->findAvailableForPlayer($player);

        self::assertEmpty($operations);
    }

    public function testFindAvailableForPlayerExcludesInProgressResearch(): void
    {
        $researchPlayer = self::createStub(ResearchPlayer::class);
        $researchPlayer->method('getActive')->willReturn(false);
        $researchPlayer->method('getResearchSlug')->willReturn('spy-technology');
        $researchPlayer->method('getLevel')->willReturn(1);

        $player = self::createStub(Player::class);
        $player->method('getPlayerResearch')->willReturn(new ArrayCollection([$researchPlayer]));

        $operations = $this->registry->findAvailableForPlayer($player);

        self::assertEmpty($operations);
    }

    private function createPlayerWithResearch(string $slug, int $maxLevel): Player
    {
        $rows = [];
        for ($level = 1; $level <= $maxLevel; $level++) {
            $rp = self::createStub(ResearchPlayer::class);
            $rp->method('getActive')->willReturn(true);
            $rp->method('getResearchSlug')->willReturn($slug);
            $rp->method('getLevel')->willReturn($level);
            $rows[] = $rp;
        }

        $player = self::createStub(Player::class);
        $player->method('getPlayerResearch')->willReturn(new ArrayCollection($rows));

        return $player;
    }
}
