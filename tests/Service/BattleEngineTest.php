<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Service;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use FrankProjects\UltimateWarfare\Entity\AttackCooldown;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Fleet;
use FrankProjects\UltimateWarfare\Entity\FleetUnit;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\ResearchPlayer;
use FrankProjects\UltimateWarfare\Entity\User;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Repository\AttackCooldownRepository;
use FrankProjects\UltimateWarfare\Repository\BattleSummaryRepository;
use FrankProjects\UltimateWarfare\Repository\ConstructionRepository;
use FrankProjects\UltimateWarfare\Repository\FederationNewsRepository;
use FrankProjects\UltimateWarfare\Repository\FleetRepository;
use FrankProjects\UltimateWarfare\Repository\FleetUnitRepository;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Repository\ReportRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionLeveledUnitRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionStackableUnitRepository;
use FrankProjects\UltimateWarfare\Service\BattleEngine;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattleReinforcementService;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattleReportCreator;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattleUpdaterService;
use FrankProjects\UltimateWarfare\Service\MoraleUpdaterService;
use FrankProjects\UltimateWarfare\Service\WaterRegionUpdaterService;
use PHPUnit\Framework\TestCase;

class BattleEngineTest extends TestCase
{
    use CreatesPlayerStateUpdaterService;

    private World $world;
    private Player $attacker;
    private Player $defender;
    private WorldRegion $source;
    private WorldRegion $sea;
    private WorldRegion $land;

    #[\Override]
    protected function setUp(): void
    {
        $this->world = new World();
        $this->attacker = $this->createPlayer(1, 'Attacker');
        $this->defender = $this->createPlayer(2, 'Defender');
        $this->source = $this->createRegion(WorldRegion::TYPE_GRASSLAND, 0, $this->attacker);
        $this->land = $this->createRegion(WorldRegion::TYPE_GRASSLAND, 9, $this->defender);
        $this->sea = $this->createRegion(WorldRegion::TYPE_WATER, 2, $this->defender);
    }

    public function testAircraftSinkAllShipsAndLeaveOpenSea(): void
    {
        WorldRegionStackableUnit::create($this->sea, GameUnitEnum::SUBMARINE, 2);

        $battleResult = $this->createBattleEngine()->battle($this->createFleet(GameUnitEnum::BOMBER, 24));

        self::assertTrue($battleResult->hasWon());
        self::assertNull($this->sea->getPlayer());
        self::assertSame(24, $this->source->getWorldRegionStackableUnits()->toArray()[0]->getAmount());
        self::assertContains(
            'The attacker has no ships to occupy the region: it is open sea again',
            $battleResult->getBattleLog()
        );
    }

    public function testAircraftDoNotWinWhileShipsSurvive(): void
    {
        $submarines = WorldRegionStackableUnit::create($this->sea, GameUnitEnum::SUBMARINE, 5);

        $battleResult = $this->createBattleEngine()->battle($this->createFleet(GameUnitEnum::BOMBER, 24));

        // 24 x 1500 = 36000 power against 17600 per Submarine
        self::assertFalse($battleResult->hasWon());
        self::assertSame(3, $submarines->getAmount());
        self::assertSame($this->defender, $this->sea->getPlayer());
    }

    public function testRegionCanNotBeAttackedAgainFromTheSameRegionRightAfterALostBattle(): void
    {
        WorldRegionStackableUnit::create($this->sea, GameUnitEnum::SUBMARINE, 5);
        /** @var ArrayCollection<int, AttackCooldown> $cooldowns */
        $cooldowns = new ArrayCollection();
        $attackCooldownRepository = self::createStub(AttackCooldownRepository::class);
        $attackCooldownRepository->method('findByWorldRegions')->willReturnCallback(
            fn (WorldRegion $worldRegion, WorldRegion $targetWorldRegion): ?AttackCooldown => $cooldowns->findFirst(
                fn (int $key, AttackCooldown $cooldown): bool => $cooldown->getWorldRegion() === $worldRegion
                    && $cooldown->getTargetWorldRegion() === $targetWorldRegion
            )
        );
        $attackCooldownRepository->method('save')->willReturnCallback(
            function (AttackCooldown $cooldown) use ($cooldowns): void {
                $cooldowns->add($cooldown);
            }
        );
        $battleEngine = $this->createBattleEngine($attackCooldownRepository);

        self::assertFalse($battleEngine->battle($this->createFleet(GameUnitEnum::BOMBER, 24))->hasWon());
        self::assertCount(1, $cooldowns);
        $cooldown = $cooldowns->first();
        self::assertInstanceOf(AttackCooldown::class, $cooldown);
        self::assertEqualsWithDelta(time() + 600, $cooldown->getCooldownUntil(), 5);

        // A fleet from another region can still attack
        $otherFleet = $this->createFleet(GameUnitEnum::BOMBER, 1);
        $otherFleet->setWorldRegion($this->createRegion(WorldRegion::TYPE_GRASSLAND, 4, $this->attacker));
        self::assertFalse($battleEngine->battle($otherFleet)->hasWon());

        // Another fleet from the same region can't
        $this->expectExceptionMessage('Fleet is regrouping after a lost battle');
        $battleEngine->battle($this->createFleet(GameUnitEnum::BOMBER, 100));
    }

    public function testRegionCanBeAttackedAgainAfterTheCooldown(): void
    {
        WorldRegionStackableUnit::create($this->sea, GameUnitEnum::SUBMARINE, 2);
        $attackCooldownRepository = $this->createMock(AttackCooldownRepository::class);
        $attackCooldownRepository->method('findByWorldRegions')
            ->willReturn(AttackCooldown::create($this->source, $this->sea, time()));
        $attackCooldownRepository->expects(self::never())->method('save');

        $battleResult = $this->createBattleEngine($attackCooldownRepository)
            ->battle($this->createFleet(GameUnitEnum::BOMBER, 24));

        self::assertTrue($battleResult->hasWon());
    }

    public function testSubmarinesWinAtSeaAndOccupyTheRegion(): void
    {
        WorldRegionStackableUnit::create($this->sea, GameUnitEnum::PATROL_BOAT, 5);

        $battleResult = $this->createBattleEngine()->battle($this->createFleet(GameUnitEnum::SUBMARINE, 5));

        self::assertTrue($battleResult->hasWon());
        self::assertSame($this->attacker, $this->sea->getPlayer());
        self::assertNotContains('Starting ground Battle Phase', $battleResult->getBattleLog());
    }

    public function testShipsDoNotWinWhileEnemyShipsSurvive(): void
    {
        $destroyers = WorldRegionStackableUnit::create($this->sea, GameUnitEnum::DESTROYER, 10);

        $battleResult = $this->createBattleEngine()->battle($this->createFleet(GameUnitEnum::DESTROYER, 10));

        // Air defence doesn't hit the attacking ships, so 10 x 5200 = 52000 power against 8400 per Destroyer
        self::assertFalse($battleResult->hasWon());
        self::assertSame(4, $destroyers->getAmount());
        self::assertSame($this->defender, $this->sea->getPlayer());
    }

    public function testDefensiveNetworkReducesDamageInTheGroundPhase(): void
    {
        $this->researchDefensiveNetwork(5);
        $soldiers = WorldRegionStackableUnit::create($this->land, GameUnitEnum::SOLDIER, 100);
        $fleet = $this->createFleet(GameUnitEnum::TANK, 10);
        $fleet->setTargetWorldRegion($this->land);

        $battleResult = $this->createBattleEngine()->battle($fleet);

        // 0.9 ^ 5 of 3800 attack power is 2243, which kills 56 soldiers instead of 95
        self::assertSame(44, $soldiers->getAmount());
        self::assertContains(
            "Defender's defensive network reduces incoming damage from 3800 to 2243",
            $battleResult->getBattleLog()
        );
    }

    public function testDefensiveNetworkDoesNotReduceDamageAtSea(): void
    {
        $this->researchDefensiveNetwork(5);
        $submarines = WorldRegionStackableUnit::create($this->sea, GameUnitEnum::SUBMARINE, 5);

        $this->createBattleEngine()->battle($this->createFleet(GameUnitEnum::BOMBER, 24));

        // The full 36000 power sinks 2 Submarines of 17600; reduced to 59% it would sink only 1
        self::assertSame(3, $submarines->getAmount());
    }

    public function testAircraftDoNotAttackAtSeaWithoutRegionToFlyBackTo(): void
    {
        WorldRegionStackableUnit::create($this->sea, GameUnitEnum::SUBMARINE, 2);
        $fleet = $this->createFleet(GameUnitEnum::BOMBER, 10);
        $this->source->setPlayer($this->defender);

        $this->expectExceptionMessage('they lost the region they have to fly back to');

        $this->createBattleEngine()->battle($fleet);
    }

    public function testLastRegionOfAnActivePlayerCanNotBeAttacked(): void
    {
        $this->leaveLastRegion('-6 days');

        $this->expectExceptionMessage('Target player has only 1 region left and played in the last 7 days');

        $this->createBattleEngine()->battle($this->createFleet(GameUnitEnum::SUBMARINE, 5));
    }

    public function testLastRegionOfAnInactivePlayerCanBeConquered(): void
    {
        $this->leaveLastRegion('-8 days');

        $battleResult = $this->createBattleEngine()->battle($this->createFleet(GameUnitEnum::SUBMARINE, 5));

        self::assertTrue($battleResult->hasWon());
        self::assertSame($this->attacker, $this->sea->getPlayer());
    }

    private function leaveLastRegion(string $lastSeenAt): void
    {
        $user = new User();
        $user->setLastSeenAt(new DateTimeImmutable($lastSeenAt));
        $this->defender->setUser($user);
        $this->defender->getWorldRegions()->clear();
        $this->defender->getWorldRegions()->add($this->sea);
    }

    private function researchDefensiveNetwork(int $level): void
    {
        $research = new ResearchPlayer();
        $research->setPlayer($this->defender);
        $research->setResearchSlug('defensive-network');
        $research->setLevel($level);
        $research->setActive(true);
        $this->defender->getPlayerResearch()->add($research);
    }

    private function createPlayer(int $id, string $name): Player
    {
        $player = new Player();
        $player->setId($id);
        $player->setName($name);
        $player->setWorld($this->world);
        $player->setTimestampUpdate(time());
        $player->setTimestampJoined(0);

        return $player;
    }

    private function createRegion(string $type, int $x, Player $player): WorldRegion
    {
        $region = WorldRegion::createForWorld($this->world, $x, 0, 0, $type, 0);
        $region->setPlayer($player);
        $player->getWorldRegions()->add($region);

        return $region;
    }

    private function createFleet(GameUnitEnum $gameUnit, int $amount): Fleet
    {
        $fleet = new Fleet();
        $fleet->setPlayer($this->attacker);
        $fleet->setWorldRegion($this->source);
        $fleet->setTargetWorldRegion($this->sea);
        $fleet->setTimestampArrive(time() - 1);
        $fleet->setMorale(100);
        $fleet->getFleetUnits()->add(FleetUnit::createForFleet($fleet, $gameUnit, $amount));

        return $fleet;
    }

    private function createBattleEngine(?AttackCooldownRepository $attackCooldownRepository = null): BattleEngine
    {
        $gameUnitRegistry = new GameUnitRegistry();
        $moraleUpdaterService = new MoraleUpdaterService($gameUnitRegistry);
        $worldRegionRepository = self::createStub(WorldRegionRepository::class);
        $stackableUnitRepository = self::createStub(WorldRegionStackableUnitRepository::class);

        return new BattleEngine(
            new BattleUpdaterService(
                self::createStub(FleetRepository::class),
                self::createStub(FleetUnitRepository::class),
                $worldRegionRepository,
                $stackableUnitRepository,
                self::createStub(WorldRegionLeveledUnitRepository::class),
                self::createStub(ConstructionRepository::class),
                self::createStub(PlayerRepository::class),
                new WaterRegionUpdaterService(
                    $worldRegionRepository,
                    $this->createNetWorthUpdaterService(),
                    $this->createEntityLockRepository(),
                    self::createStub(EntityManagerInterface::class)
                ),
                $gameUnitRegistry,
                $moraleUpdaterService
            ),
            new BattleReportCreator(
                self::createStub(ReportRepository::class),
                self::createStub(FederationNewsRepository::class)
            ),
            $this->createNetWorthUpdaterService(),
            $this->createIncomeUpdaterService(),
            $gameUnitRegistry,
            self::createStub(BattleSummaryRepository::class),
            $this->createPlayerStateUpdaterService(),
            $this->createEntityLockRepository(),
            new BattleReinforcementService($worldRegionRepository, $stackableUnitRepository, $gameUnitRegistry),
            $moraleUpdaterService,
            $attackCooldownRepository ?? self::createStub(AttackCooldownRepository::class)
        );
    }
}
