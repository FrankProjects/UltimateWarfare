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
 * Before the speed tiers, the Anti Aircraft Gun fires flak at the attacking aircraft; aircraft can't hit it, it
 * can only be destroyed in the ground phase. During the speed tiers Fighters escort the Bombers of their side. A
 * Radar Station strengthens all defending air power. Ships don't take part.
 */
final class Air extends BattlePhase
{
    private const float FIGHTER_FLAK_DAMAGE = 0.5;

    private bool $resolvingFlak = false;

    #[\Override]
    protected function beforeSpeedTiers(): void
    {
        if ($this->getDefensePower() > 0) {
            $this->logRadarBonus();
        }

        $this->fireFlak();
    }

    /**
     * Anti Aircraft Guns only strike once, when they fire flak before the speed tiers
     */
    #[\Override]
    protected function firesInSpeedTiers(WorldRegionStackableUnit|WorldRegionLeveledUnit $defenderGameUnit): bool
    {
        return $defenderGameUnit->getGameUnit() !== GameUnitEnum::ANTI_AIRCRAFT_GUN;
    }

    /**
     * Aircraft dogfight and don't knock out the Anti Aircraft Gun. Ships wait for the sea phase, where they
     * fire their anti-air at the aircraft that attack them
     */
    #[\Override]
    protected function takesPartInPhase(FleetUnit|WorldRegionStackableUnit|WorldRegionLeveledUnit $gameUnit): bool
    {
        if ($this->hasGameUnitCategory($gameUnit, GameUnitCategory::NAVAL_UNITS)) {
            return false;
        }

        return $gameUnit->getGameUnit() !== GameUnitEnum::ANTI_AIRCRAFT_GUN && parent::takesPartInPhase($gameUnit);
    }

    /**
     * @param array<FleetUnit|WorldRegionStackableUnit|WorldRegionLeveledUnit> $gameUnits
     *
     * @return ($action is 'defending' ? array<WorldRegionStackableUnit|WorldRegionLeveledUnit> : FleetUnit[])
     */
    #[\Override]
    protected function processBattlePhase(
        int $volleyPower,
        array $gameUnits,
        string $action,
        bool $armorPiercing = false
    ): array {
        // Escorts are determined before the volley, so escorting fighters shot down by it still protect the bombers
        $this->escortShare = $this->resolvingFlak ? 0.0 : $this->getEscortShare($action);

        return parent::processBattlePhase($volleyPower, $gameUnits, $action, $armorPiercing);
    }

    /**
     * The Radar Station strengthens defending air power, scaled by its remaining health
     */
    #[\Override]
    protected function getUnitDefensePower(WorldRegionStackableUnit|WorldRegionLeveledUnit $defenderGameUnit): int
    {
        if ($this->hasGameUnitCategory($defenderGameUnit, GameUnitCategory::NAVAL_UNITS)) {
            return 0;
        }

        $power = $defenderGameUnit instanceof WorldRegionLeveledUnit
            && $defenderGameUnit->getGameUnit() === GameUnitEnum::ANTI_AIRCRAFT_GUN
            ? $this->getAntiAircraftAirPower($defenderGameUnit)
            : parent::getUnitDefensePower($defenderGameUnit);
        $radarBonus = $this->getRadarBonus();

        return $radarBonus > 0 ? (int) round($power * (1 + $radarBonus)) : $power;
    }

    /**
     * Flak ignores the armor of bombers, while agile fighters take only part of it
     */
    private function fireFlak(): void
    {
        $antiAircraftGun = $this->findDefenderLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN);
        if ($antiAircraftGun === null) {
            return;
        }

        $flakPower = $this->getUnitDefensePower($antiAircraftGun);
        $aircraft = array_filter(
            $this->attackerGameUnits,
            fn (FleetUnit $fleetUnit): bool => $this->hasGameUnitCategory($fleetUnit, GameUnitCategory::AIR_UNITS)
        );
        if ($flakPower <= 0 || $aircraft === []) {
            return;
        }

        $healthPools = array_map(
            fn (FleetUnit $fleetUnit): int => $this->getHealthPool($fleetUnit, $this->isBomber($fleetUnit)),
            $aircraft
        );
        $totalHealthPool = array_sum($healthPools);
        if ($totalHealthPool <= 0) {
            return;
        }

        $this->addToBattleLog("Defending {$this->getUnitName($antiAircraftGun)} fires flak with {$flakPower} power");

        // The flak is split between the aircraft groups by their health pool, like any volley
        $this->resolvingFlak = true;
        foreach ($aircraft as $index => $fleetUnit) {
            $isBomber = $this->isBomber($fleetUnit);
            $share = intdiv($flakPower * $healthPools[$index], $totalHealthPool);
            $power = $isBomber ? $share : (int) ($share * self::FIGHTER_FLAK_DAMAGE);

            if ($this->processBattlePhase($power, [$index => $fleetUnit], 'attacking', $isBomber) === []) {
                unset($this->attackerGameUnits[$index]);
            }
        }
        $this->resolvingFlak = false;
    }
}
