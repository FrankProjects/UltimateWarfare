<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service\OperationEngine;

use DateTimeImmutable;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation\NuclearMissileAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\User;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;

class NuclearMissileAttackTest extends OperationTestCase
{
    private Player $defender;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $defender = $this->target->getPlayer();
        self::assertNotNull($defender);
        $this->defender = $defender;
        $this->defender->setWorld(new World());
        $this->defender->setTimestampJoined(0);
        $this->defender->getWorldRegions()->add($this->target);
        $this->defender->getWorldRegions()->add(new WorldRegion());
    }

    public function testHitDestroysEverythingAndContaminatesTheRegion(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 100);
        $this->addBuilding(GameUnitEnum::BUNKER, 10);
        $this->addBuilding(GameUnitEnum::HARBOR, 10);
        $this->target->setPopulation(1000);

        $this->createOperation(new NuclearMissileAttackOperation(), 1)->processSuccess();

        self::assertSame([], $this->getUnits($this->target));
        self::assertTrue($this->target->getWorldRegionLeveledUnits()->isEmpty());
        self::assertSame(0, $this->target->getPopulation());
        self::assertNull($this->target->getPlayer());
        self::assertFalse($this->defender->getWorldRegions()->contains($this->target));
        self::assertTrue($this->target->isContaminated());
        self::assertEqualsWithDelta(time() + 7 * 86400, $this->target->getFalloutUntil(), 2);
        self::assertTrue($this->defender->getNotifications()->getAttacked());
        self::assertStringContainsString('Attacker', $this->report);
    }

    public function testManyMissilesAlwaysHitAndAreUsedUp(): void
    {
        $this->createOperation(new NuclearMissileAttackOperation(), 50)->execute();

        self::assertNull($this->target->getPlayer());
        self::assertSame([], $this->getUnits($this->source));
    }

    public function testInterceptedMissilesDoNothing(): void
    {
        WorldRegionStackableUnit::create($this->target, GameUnitEnum::SOLDIER, 100);

        $this->createOperation(new NuclearMissileAttackOperation(), 1)->processFailed();

        self::assertSame(['SOLDIER' => 100], $this->getUnits($this->target));
        self::assertSame($this->defender, $this->target->getPlayer());
        self::assertFalse($this->target->isContaminated());
    }

    public function testLastRegionOfAnActivePlayerIsProtected(): void
    {
        $this->leaveLastRegion('-6 days');

        $this->expectExceptionMessage('Target player has only 1 region left');

        $this->createOperation(new NuclearMissileAttackOperation(), 50)->execute();
    }

    public function testLastRegionOfAnInactivePlayerIsNotProtected(): void
    {
        $this->leaveLastRegion('-8 days');

        $this->createOperation(new NuclearMissileAttackOperation(), 50)->execute();

        self::assertNull($this->target->getPlayer());
        self::assertTrue($this->defender->getWorldRegions()->isEmpty());
    }

    public function testNewPlayersAreProtected(): void
    {
        $this->defender->setTimestampJoined(time());

        $this->expectExceptionMessage('You can not attack this player in the first 48 hours');

        $this->createOperation(new NuclearMissileAttackOperation(), 50)->execute();
    }

    private function leaveLastRegion(string $lastSeenAt): void
    {
        $user = new User();
        $user->setLastSeenAt(new DateTimeImmutable($lastSeenAt));
        $this->defender->setUser($user);
        $this->defender->getWorldRegions()->clear();
        $this->defender->getWorldRegions()->add($this->target);
    }
}
