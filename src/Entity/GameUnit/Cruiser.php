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
use FrankProjects\UltimateWarfare\Entity\BattleStats\AirBattleStats;
use FrankProjects\UltimateWarfare\Entity\BattleStats\GroundBattleStats;
use FrankProjects\UltimateWarfare\Entity\BattleStats\SeaBattleStats;
use FrankProjects\UltimateWarfare\Service\GameUnit\Behavior\NavalUnitBehavior;

final class Cruiser extends GameUnit
{
    public function __construct()
    {
        parent::__construct(
            name: 'Cruiser',
            nameMulti: 'Cruisers',
            rowName: 'cruiser',
            image: 'gu_cruiser.jpg',
            netWorth: 600,
            timestamp: 72000,
            description: 'In port, cruisers join the ground defence of their region, but they are easy targets: '
                . 'ground fire does double damage to them.',
            gameUnitCategory: GameUnitCategory::NAVAL_UNITS,
            behaviorClass: NavalUnitBehavior::class,
            cost: new Cost(cash: 80000, food: 12000, wood: 2000, steel: 3000),
            income: new Income(cash: 0, food: 0, wood: 0, steel: 0),
            upkeep: new Upkeep(cash: 800, food: 200, wood: 0, steel: 0),
            battleStats: new BattleStats(
                health: 2170,
                armor: 14,
                travelSpeed: 100,
                airBattleStats: new AirBattleStats(defence: 1500, defenceSpeed: 120),
                seaBattleStats: new SeaBattleStats(attack: 17000, attackSpeed: 160, defence: 19000, defenceSpeed: 160),
                groundBattleStats: new GroundBattleStats(
                    attack: 3000,
                    attackSpeed: 50,
                    defence: 3750,
                    defenceSpeed: 50,
                ),
                maxTravelDistance: 2,
            ),
            population: 80,
        );
    }

    #[\Override]
    public function getGameUnitEnum(): GameUnitEnum
    {
        return GameUnitEnum::CRUISER;
    }
}
