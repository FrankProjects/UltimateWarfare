<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Repository;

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

final class OperationRegistry
{
    /** @var array<string, Operation> */
    private array $operations;

    private GameUnitRegistry $gameUnitRegistry;

    public function __construct(GameUnitRegistry $gameUnitRegistry)
    {
        $this->gameUnitRegistry = $gameUnitRegistry;

        $operationList = [
            new ArtilleryBombardmentOperation(),
            new MissileAttackOperation(),
            new BomberAttackOperation(),
            new StrategicBomberAttackOperation(),
            new SpyOperation(),
            new SniperAttackOperation(),
            new NuclearMissileAttackOperation(),
            new SubmarineAttackOperation(),
            new AdvancedSpyOperation(),
            new NavalBombardmentOperation(),
        ];

        $this->operations = [];
        foreach ($operationList as $operation) {
            $this->operations[$operation->getSlug()] = $operation;
        }
    }

    /**
     * How far, in regions, an operation reaches: the max travel distance of its unit, or its own range when it
     * has no unit
     */
    public function getMaxDistance(Operation $operation): int
    {
        $gameUnit = $operation->getGameUnit();
        if ($gameUnit === null) {
            return $operation->getMaxDistance() ?? 0;
        }

        return $this->gameUnitRegistry->find($gameUnit)->getBattleStats()->getMaxTravelDistance();
    }

    public function find(string $slug): ?Operation
    {
        return $this->operations[$slug] ?? null;
    }

    /**
     * @return Operation[]
     */
    public function findAll(): array
    {
        return array_values($this->operations);
    }

    /**
     * @return Operation[]
     */
    public function findEnabled(): array
    {
        return array_values(
            array_filter($this->operations, static fn (Operation $o): bool => $o->isEnabled())
        );
    }

    /**
     * @return Operation[]
     */
    public function findAvailableForPlayer(Player $player): array
    {
        $completedLevels = [];
        foreach ($player->getPlayerResearch() as $playerResearch) {
            if ($playerResearch->getActive() !== true) {
                continue;
            }

            $slug = $playerResearch->getResearchSlug();
            $level = $playerResearch->getLevel();
            if (!isset($completedLevels[$slug]) || $level > $completedLevels[$slug]) {
                $completedLevels[$slug] = $level;
            }
        }

        return array_values(
            array_filter(
                $this->operations,
                static function (Operation $o) use ($completedLevels): bool {
                    if (!$o->isEnabled()) {
                        return false;
                    }
                    $playerLevel = $completedLevels[$o->getResearchSlug()] ?? 0;
                    return $playerLevel >= $o->getResearchMinLevel();
                }
            )
        );
    }
}
