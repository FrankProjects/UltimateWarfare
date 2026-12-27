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

final class Destroyer extends GameUnit
{
    public function __construct()
    {
        parent::__construct(
            name: 'Destroyer',
            nameMulti: 'Destroyers',
            rowName: 'destroyer',
            image: 'gu_destroyer.jpg',
            netWorth: 300,
            timestamp: 36000,
            description: 'In port, destroyers join the ground defence of their region, but they are easy targets: '
                . 'ground fire does double damage to them.',
            gameUnitCategory: GameUnitCategory::NAVAL_UNITS,
            behaviorClass: NavalUnitBehavior::class,
            cost: new Cost(cash: 25000, food: 5000, wood: 1000, steel: 1500),
            income: new Income(cash: 0, food: 0, wood: 0, steel: 0),
            upkeep: new Upkeep(cash: 300, food: 80, wood: 0, steel: 0),
            battleStats: new BattleStats(
                health: 840,
                armor: 10,
                travelSpeed: 100,
                airBattleStats: new AirBattleStats(defence: 1500, defenceSpeed: 150),
                seaBattleStats: new SeaBattleStats(attack: 5200, attackSpeed: 160, defence: 5850, defenceSpeed: 160),
                groundBattleStats: new GroundBattleStats(attack: 600, attackSpeed: 40, defence: 750, defenceSpeed: 40),
            ),
            population: 40,
        );
    }

    #[\Override]
    public function getGameUnitEnum(): GameUnitEnum
    {
        return GameUnitEnum::DESTROYER;
    }
}
