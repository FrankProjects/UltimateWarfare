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
 * on the attacking ships. The ships fight first; the defending ships still afloat then fire their anti-air at the
 * attacking aircraft, strengthened by a Radar Station, before the aircraft left attack them.
 */
final class Sea extends BattlePhase
{
    private const int MINES_CLEARED_PER_COUNTERMEASURES_SHIP = 25;

    /**
     * Anti-air is fired between the ships and the slower aircraft
     */
    private const int ANTI_AIR_SPEED = 100;

    private bool $antiAirFired = false;

    private bool $resolvingAntiAir = false;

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
     * Aircraft attack ships, but can only be hit by anti-air, not by naval guns, torpedoes and mines
     */
    #[\Override]
    protected function takesPartInPhase(FleetUnit|WorldRegionStackableUnit|WorldRegionLeveledUnit $gameUnit): bool
    {
        if ($this->hasGameUnitCategory($gameUnit, GameUnitCategory::AIR_UNITS)) {
            return $this->resolvingAntiAir;
        }

        return parent::takesPartInPhase($gameUnit);
    }

    #[\Override]
    protected function beforeSpeedTier(int $speed): void
    {
        if (!$this->antiAirFired && $speed <= self::ANTI_AIR_SPEED) {
            $this->antiAirFired = true;
            $this->fireAntiAir();
        }
    }

    /**
     * The defending ships fire their air defence at the attacking aircraft; Fighters escort the bombers
     */
    private function fireAntiAir(): void
    {
        $aircraft = array_filter(
            $this->attackerGameUnits,
            fn (FleetUnit $fleetUnit): bool => $this->hasGameUnitCategory($fleetUnit, GameUnitCategory::AIR_UNITS)
        );
        if ($aircraft === []) {
            return;
        }

        $power = 0;
        $names = [];
        foreach ($this->defenderGameUnits as $defenderGameUnit) {
            $shipPower = $this->getAntiAirPower($defenderGameUnit);
            if ($shipPower > 0) {
                $power += $shipPower;
                $names[] = $this->getUnitName($defenderGameUnit);
                $this->removeDefenderWithoutTargets($this->getUnitName($defenderGameUnit));
            }
        }
        if ($power <= 0) {
            return;
        }

        $this->logRadarBonus();
        $power = (int) round($power * (1 + $this->getRadarBonus()));
        $this->addToBattleLog('Defending ' . implode(', ', $names) . " fire anti-air with {$power} power");

        $this->resolvingAntiAir = true;
        $this->escortShare = $this->getEscortShare('attacking');
        $survivors = $this->processBattlePhase($power, $aircraft, 'attacking');
        $this->escortShare = 0.0;
        $this->resolvingAntiAir = false;

        foreach (array_keys(array_diff_key($aircraft, $survivors)) as $index) {
            unset($this->attackerGameUnits[$index]);
        }
    }

    private function getAntiAirPower(WorldRegionStackableUnit|WorldRegionLeveledUnit $defenderGameUnit): int
    {
        if (
            $defenderGameUnit instanceof WorldRegionLeveledUnit
            || !$this->hasGameUnitCategory($defenderGameUnit, GameUnitCategory::NAVAL_UNITS)
        ) {
            return 0;
        }

        $airDefence = $this->getGameUnit($defenderGameUnit)->getBattleStats()->getAirBattleStats()->getDefence();

        return $this->applyStrengthMultiplier($defenderGameUnit, $airDefence * $defenderGameUnit->getAmount());
    }
}
