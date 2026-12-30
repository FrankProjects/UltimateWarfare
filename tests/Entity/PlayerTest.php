<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Entity;

use FrankProjects\UltimateWarfare\Entity\Federation;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\World;
use PHPUnit\Framework\TestCase;

/**
 * The characters are tested in NameValidatorTest; these check each name's own length limits
 */
class PlayerTest extends TestCase
{
    public function testPlayerNameLength(): void
    {
        self::assertFalse(Player::isValidName('ab'));
        self::assertTrue(Player::isValidName('abc'));
        self::assertTrue(Player::isValidName(str_repeat('a', 20)));
        self::assertFalse(Player::isValidName(str_repeat('a', 21)));
    }

    public function testPlayerNameUsesTheSharedRule(): void
    {
        self::assertFalse(Player::isValidName('the great'));
        self::assertFalse(Player::isValidName('<b>frank</b>'));
    }

    public function testFederationNameLength(): void
    {
        self::assertFalse(Federation::isValidName('ab'));
        self::assertTrue(Federation::isValidName('abc'));
        self::assertTrue(Federation::isValidName(str_repeat('a', 25)));
        self::assertFalse(Federation::isValidName(str_repeat('a', 26)));
    }

    public function testFederationNameUsesTheSharedRule(): void
    {
        self::assertFalse(Federation::isValidName('The Alliance'));
        self::assertFalse(Federation::isValidName('x" autofocus onfocus="alert(1)'));
    }

    public function testNewPlayerProtectionStartsWhenTheWorldStarts(): void
    {
        $world = new World();
        $player = new Player();
        $player->setWorld($world);

        $player->setTimestampJoined(time() - 3600);
        self::assertTrue($player->isNewPlayerProtected());

        // Joined 10 days ago, the world started yesterday
        $player->setTimestampJoined(time() - 10 * 86400);
        $world->setStartTimestamp(time() - 86400);
        self::assertTrue($player->isNewPlayerProtected());

        $world->setStartTimestamp(time() - 3 * 86400);
        self::assertFalse($player->isNewPlayerProtected());
    }

    public function testCanOnlySurrenderAfter48HoursAndBeforeTheWorldFinished(): void
    {
        $world = World::createWithDefaults();
        $player = new Player();
        $player->setWorld($world);

        $player->setTimestampJoined(time() - 3600);
        self::assertFalse($player->canSurrender());

        $player->setTimestampJoined(time() - 3 * 86400);
        self::assertTrue($player->canSurrender());

        $world->setEndTimestamp(time() - 60);
        self::assertFalse($player->canSurrender());
    }
}
