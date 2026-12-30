<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Entity;

use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\User;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WorldTest extends TestCase
{
    public function testGeneratedPublicWorldIsJoinable(): void
    {
        self::assertTrue($this->createJoinableWorld()->isJoinableForUser(new User()));
    }

    public function testNonPublicWorldIsNotJoinable(): void
    {
        $world = $this->createJoinableWorld();
        $world->setPublic(false);

        self::assertFalse($world->isJoinableForUser(new User()));
    }

    public function testFullWorldIsNotJoinable(): void
    {
        $world = $this->createJoinableWorld();
        $world->setMaxPlayers(1);
        $world->getPlayers()->add(new Player());

        self::assertFalse($world->isJoinableForUser(new User()));
    }

    public function testFinishedWorldIsNotJoinable(): void
    {
        $world = $this->createJoinableWorld();
        $world->setEndTimestamp(time() - 60);

        self::assertFalse($world->isJoinableForUser(new User()));
    }

    public function testNotYetStartedWorldIsJoinable(): void
    {
        $world = $this->createJoinableWorld();
        $world->setStartTimestamp(time() + 60);

        self::assertTrue($world->isJoinableForUser(new User()));
    }

    public function testWorldWithDefaultsIsRunningAndHasLimitsAndStartingResources(): void
    {
        $world = World::createWithDefaults();

        self::assertTrue($world->isRunning());
        self::assertSame(100, $world->getMaxPlayers());
        self::assertSame(10, $world->getFederationLimit());
        self::assertSame(25000, $world->getResources()->getCash());
        self::assertSame(1000, $world->getResources()->getFood());
        self::assertSame(200, $world->getResources()->getSteel());
        self::assertSame(500, $world->getResources()->getWood());
    }

    /**
     * @return array<string, array{int, int, int}>
     */
    public static function statusProvider(): array
    {
        return [
            'starts later' => [3600, 7200, World::STATUS_CREATED],
            'started, ends later' => [-3600, 3600, World::STATUS_RUNNING],
            'ended' => [-7200, -3600, World::STATUS_FINISHED],
        ];
    }

    #[DataProvider('statusProvider')]
    public function testStatusFollowsFromStartAndEndTime(int $startOffset, int $endOffset, int $status): void
    {
        $world = new World();
        $world->setStartTimestamp(time() + $startOffset);
        $world->setEndTimestamp(time() + $endOffset);

        self::assertSame($status, $world->getStatus());
    }

    private function createJoinableWorld(): World
    {
        $world = new World();
        $world->setPublic(true);
        $world->setMaxPlayers(10);
        $world->setStartTimestamp(time() - 3600);
        $world->setEndTimestamp(time() + 3600);
        for ($i = 0; $i < 625; $i++) {
            $world->getWorldRegions()->add(new WorldRegion());
        }

        return $world;
    }
}
