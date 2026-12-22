<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service\BattleEngine\BattlePhase;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitCategory;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\FleetUnit;
use FrankProjects\UltimateWarfare\Entity\WorldRegionLeveledUnit;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattlePhase;

/**
 * Before the speed tiers, attacking Mine Countermeasures Ships clear mines and the Sea Mines detonate
 * on the attacking ships. Attacking aircraft bomb the ships, which only fire back at them in the air phase.
 */
final class Sea extends BattlePhase
{
    private const int MINES_CLEARED_PER_COUNTERMEASURES_SHIP = 25;

    #[\Override]
    protected function beforeSpeedTiers(): void
    {
        $this->sweepMines(
            GameUnitEnum::SEA_MINE,
            GameUnitEnum::MINE_COUNTERMEASURES_SHIP,
            self::MINES_CLEARED_PER_COUNTERMEASURES_SHIP
        );
        $this->detonateMines(GameUnitEnum::SEA_MINE, GameUnitCategory::NAVAL_UNITS);
    }

    /**
     * Sea Mines only strike once, when they detonate before the speed tiers
     */
    #[\Override]
    protected function firesInSpeedTiers(WorldRegionStackableUnit|WorldRegionLeveledUnit $defenderGameUnit): bool
    {
        return $defenderGameUnit->getGameUnit() !== GameUnitEnum::SEA_MINE;
    }

    /**
     * Aircraft bomb ships, but can't be hit by naval guns, torpedoes and mines
     */
    #[\Override]
    protected function takesPartInPhase(FleetUnit|WorldRegionStackableUnit|WorldRegionLeveledUnit $gameUnit): bool
    {
        return !$this->hasGameUnitCategory($gameUnit, GameUnitCategory::AIR_UNITS)
            && parent::takesPartInPhase($gameUnit);
    }
}
