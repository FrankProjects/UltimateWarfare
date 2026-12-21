<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Entity;

use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\User;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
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
        $world->setStatus(2);

        self::assertFalse($world->isJoinableForUser(new User()));
    }

    private function createJoinableWorld(): World
    {
        $world = new World();
        $world->setPublic(true);
        $world->setMaxPlayers(10);
        $world->setStatus(1);
        for ($i = 0; $i < 625; $i++) {
            $world->getWorldRegions()->add(new WorldRegion());
        }

        return $world;
    }
}
