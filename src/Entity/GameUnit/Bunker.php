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
    /**
     * How much less damage sheltered troops take
     */
    public const float DAMAGE_REDUCTION = 0.5;

    private const int CAPACITY_PER_LEVEL = 100;

    public function __construct()
    {
        parent::__construct(
            name: 'Bunker',
            nameMulti: 'Bunkers',
            rowName: 'bunker',
            image: 'gu_bunker.jpg',
            netWorth: 0,
            timestamp: 900,
            description: 'Bunkers shelter 100 defending troops per level, halving the damage they take. '
                . 'A damaged bunker shelters fewer troops. Attacking Artillery bombard bunkers before '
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
     * The number of troops the bunker shelters, scaled by the remaining health
     */
    public function getCapacity(int $level, int $health): int
    {
        $maxHealth = $this->getBattleStats()->getHealth() * $level;

        return $maxHealth <= 0 ? 0 : intdiv(self::CAPACITY_PER_LEVEL * $level * $health, $maxHealth);
    }

    #[\Override]
    public function getGameUnitEnum(): GameUnitEnum
    {
        return GameUnitEnum::BUNKER;
    }
}
