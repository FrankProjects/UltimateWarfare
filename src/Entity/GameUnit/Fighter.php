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
use FrankProjects\UltimateWarfare\Service\GameUnit\Behavior\AirUnitBehavior;

final class Fighter extends GameUnit
{
    public function __construct()
    {
        parent::__construct(
            name: 'Fighter',
            nameMulti: 'Fighters',
            rowName: 'fighter',
            image: 'gu_fighter.jpg',
            netWorth: 75,
            timestamp: 7200,
            description: 'Fast and agile, fighters fight for control of the air. Each fighter escorts '
                . 'one bomber, reducing the damage it takes from enemy aircraft and ships. Flak only half hurts '
                . 'fighters. They give light support in the sea and ground fight, but ground fire does '
                . 'double damage to them. '
                . 'Defending aircraft support the ground fight while they hold the skies, and retreat to the '
                . 'nearest Airfield in range when theirs is captured.',
            gameUnitCategory: GameUnitCategory::AIR_UNITS,
            behaviorClass: AirUnitBehavior::class,
            cost: new Cost(cash: 8000, food: 1000, wood: 100, steel: 250),
            income: new Income(cash: 0, food: 0, wood: 0, steel: 0),
            upkeep: new Upkeep(cash: 40, food: 10, wood: 0, steel: 0),
            battleStats: new BattleStats(
                health: 250,
                armor: 5,
                travelSpeed: 500,
                airBattleStats: new AirBattleStats(attack: 600, attackSpeed: 310, defence: 650, defenceSpeed: 310),
                seaBattleStats: new SeaBattleStats(attack: 100, attackSpeed: 60),
                groundBattleStats: new GroundBattleStats(attack: 100, attackSpeed: 110, defence: 80, defenceSpeed: 110),
                maxTravelDistance: 2,
            ),
            population: 1,
        );
    }

    #[\Override]
    public function getGameUnitEnum(): GameUnitEnum
    {
        return GameUnitEnum::FIGHTER;
    }
}
