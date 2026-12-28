<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Entity\GameUnit;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitCategory;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\GameUnit;
use FrankProjects\UltimateWarfare\Entity\BattleStats;
use FrankProjects\UltimateWarfare\Entity\GameResources\Cost;
use FrankProjects\UltimateWarfare\Entity\GameResources\Income;
use FrankProjects\UltimateWarfare\Entity\GameResources\Upkeep;

final class Bunker extends GameUnit
{
    private const float BASE_PROTECTION = 0.25;
    private const float PROTECTION_PER_EXTRA_LEVEL = 0.03;

    public function __construct()
    {
        parent::__construct(
            name: 'Bunker',
            nameMulti: 'Bunkers',
            rowName: 'bunker',
            image: 'gu_bunker.jpg',
            netWorth: 0,
            timestamp: 900,
            description: 'A bunker reduces the damage defending troops take by 25%, plus 3% for every extra '
                . 'level (52% at level 10). A damaged bunker protects less. Attacking Artillery bombard bunkers before '
                . 'the battle, ignoring their armor, and fire less in the fight for it. Bunkers have no defence '
                . 'of their own, so they can\'t hold a region without troops.',
            gameUnitCategory: GameUnitCategory::DEFENSE_BUILDINGS,
            behaviorClass: null,
            cost: new Cost(cash: 8500, food: 50, wood: 150, steel: 150),
            income: new Income(cash: 0, food: 0, wood: 0, steel: 0),
            upkeep: new Upkeep(cash: 0, food: 0, wood: 0, steel: 0),
            battleStats: new BattleStats(
                health: 6000,
                armor: 10,
            ),
        );
    }

    /**
     * The share of the damage to defending troops the bunker prevents, scaled by its remaining health
     */
    public function getProtection(int $level, int $health): float
    {
        $maxHealth = $this->getBattleStats()->getHealth() * $level;
        if ($maxHealth <= 0) {
            return 0.0;
        }

        $protection = self::BASE_PROTECTION + self::PROTECTION_PER_EXTRA_LEVEL * ($level - 1);

        return $protection * max(0, min($health, $maxHealth)) / $maxHealth;
    }

    #[\Override]
    public function getGameUnitEnum(): GameUnitEnum
    {
        return GameUnitEnum::BUNKER;
    }
}
