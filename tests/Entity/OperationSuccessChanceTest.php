<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use FrankProjects\UltimateWarfare\Entity\Operation;
use FrankProjects\UltimateWarfare\Entity\Operation\AdvancedSpyOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\ArtilleryBombardmentOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\BomberAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\MissileAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\NavalBombardmentOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\NuclearMissileAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\SniperAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\SpyOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\StrategicBomberAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Operation\SubmarineAttackOperation;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\ResearchPlayer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OperationSuccessChanceTest extends TestCase
{
    /**
     * @return array<string, array{Operation, array<string, int>, array<string, int>, float}>
     */
    public static function chanceProvider(): array
    {
        $tier1 = ['research-tier' => 1];

        return [
            'spy' => [new SpyOperation(), ['spy-technology' => 1], [], 0.70],
            'advanced spy' => [new AdvancedSpyOperation(), ['spy-technology' => 2], [], 0.60],
            'spy against counter espionage' => [
                new SpyOperation(), ['spy-technology' => 3], ['counter-espionage' => 3], 0.60,
            ],
            'spy ignores defensive network' => [
                new SpyOperation(), ['spy-technology' => 1], ['defensive-network' => 5], 0.70,
            ],
            'sniper' => [new SniperAttackOperation(), $tier1, [], 0.78],
            'bomber' => [new BomberAttackOperation(), $tier1, [], 0.70],
            'strategic bomber' => [new StrategicBomberAttackOperation(), $tier1, [], 0.62],
            'submarine' => [new SubmarineAttackOperation(), $tier1, [], 0.70],
            'missile' => [new MissileAttackOperation(), $tier1, [], 0.62],
            'nuclear missile' => [new NuclearMissileAttackOperation(), $tier1, [], 0.40],
            'strike with research on both sides' => [
                new MissileAttackOperation(), ['research-tier' => 3], ['defensive-network' => 5], 0.42,
            ],
            'never certain' => [new SpyOperation(), ['spy-technology' => 10], [], 0.95],
            'never impossible' => [
                new AdvancedSpyOperation(), ['spy-technology' => 2], ['counter-espionage' => 10], 0.05,
            ],
            'artillery bombardment always succeeds' => [
                new ArtilleryBombardmentOperation(), [], ['defensive-network' => 5], 1.0,
            ],
            'naval bombardment always succeeds' => [
                new NavalBombardmentOperation(), [], ['defensive-network' => 5], 1.0,
            ],
        ];
    }

    /**
     * @param array<string, int> $attackerResearch
     * @param array<string, int> $targetResearch
     */
    #[DataProvider('chanceProvider')]
    public function testGetChance(
        Operation $operation,
        array $attackerResearch,
        array $targetResearch,
        float $expected
    ): void {
        $chance = $operation->calculateSuccessChance(
            $this->createPlayer($attackerResearch),
            $this->createPlayer($targetResearch)
        );

        self::assertEqualsWithDelta($expected, $chance, 0.0001);
    }

    public function testResearchInProgressDoesNotCount(): void
    {
        $attacker = $this->createPlayer(['spy-technology' => 1]);
        $attacker->getPlayerResearch()->add($this->createResearch('spy-technology', 2, false));

        self::assertEqualsWithDelta(
            0.70,
            (new SpyOperation())->calculateSuccessChance($attacker, null),
            0.0001
        );
    }

    /**
     * @param array<string, int> $levels
     */
    private function createPlayer(array $levels): Player
    {
        $research = [];
        foreach ($levels as $slug => $level) {
            $research[] = $this->createResearch($slug, $level, true);
        }

        $player = new Player();
        $player->setPlayerResearches(new ArrayCollection($research));

        return $player;
    }

    private function createResearch(string $slug, int $level, bool $active): ResearchPlayer
    {
        $research = new ResearchPlayer();
        $research->setResearchSlug($slug);
        $research->setLevel($level);
        $research->setActive($active);

        return $research;
    }
}
