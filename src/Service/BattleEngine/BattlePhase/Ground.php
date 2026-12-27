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
 * Before the speed tiers, attacking Mine Sweepers clear mines, attacking Artillery bombard the Bunker (the
 * power they spend on it is not fired again) and the Mine Field detonates on the attacking troops. During
 * the speed tiers the Bunker shelters defending troops, and the ground power of aircraft, and the share of
 * the fire they take, is scaled by their side's share of the air power.
 * Fighters and ships in port also fight, but are easy targets for ground fire.
 * The Bunker has no defence of its own: it can't hold a region without troops and only Artillery damage it.
 */
final class Ground extends BattlePhase
{
    private const int MINES_CLEARED_PER_SWEEPER = 25;
    private const int BUNKER_CAPACITY_PER_LEVEL = 100;
    private const float BUNKER_DAMAGE_REDUCTION = 0.5;

    /**
     * Ships and Fighters have far more health for their price, or for the ground power they add, than troops;
     * without this, stationing them would be the best way to soak up fire and hold a region
     */
    private const int EASY_TARGET_DAMAGE_FACTOR = 2;

    private bool $bunkerShelterLogged = false;

    /**
     * Share of the remaining air power held by the defender, fixed at the start of this phase
     */
    private ?float $airSuperiority = null;

    /**
     * Attack power of attacking Artillery groups spent on bombarding the Bunker, keyed by object id
     *
     * @var array<int, int>
     */
    private array $bombardmentPowerSpent = [];

    #[\Override]
    protected function beforeSpeedTiers(): void
    {
        $this->logAirSupport();
        $this->sweepMines(GameUnitEnum::MINE_FIELD, GameUnitEnum::MINE_SWEEPER, self::MINES_CLEARED_PER_SWEEPER);
        // Artillery fire from range, so they bombard the Bunker before the troops advance into the Mine Field
        $this->bombardBunker();
        $this->detonateMines(GameUnitEnum::MINE_FIELD, GameUnitCategory::TROOPS);
    }

    /**
     * Aircraft only take part in the ground fight as far as their side holds the skies, so they are
     * exposed to that share of the fire
     */
    #[\Override]
    protected function getHealthPool(
        FleetUnit|WorldRegionStackableUnit|WorldRegionLeveledUnit $gameUnit,
        bool $armorPiercing = false
    ): int {
        $healthPool = parent::getHealthPool($gameUnit, $armorPiercing);
        if ($gameUnit instanceof FleetUnit) {
            return $this->isAttackingAircraft($gameUnit)
                ? (int) floor($healthPool * $this->getAttackerAirSuperiority())
                : $healthPool;
        }

        return $this->isDefendingAircraft($gameUnit)
            ? (int) floor($healthPool * $this->getAirSuperiority())
            : $healthPool;
    }

    /**
     * Easy targets take more damage, so they draw a smaller share of the fire: they lose the same share of
     * their health as the other units
     */
    #[\Override]
    protected function getVolleyHealthPool(
        FleetUnit|WorldRegionStackableUnit|WorldRegionLeveledUnit $gameUnit,
        bool $armorPiercing = false
    ): int {
        $healthPool = parent::getVolleyHealthPool($gameUnit, $armorPiercing);

        return $this->isEasyTarget($gameUnit)
            ? intdiv($healthPool, self::EASY_TARGET_DAMAGE_FACTOR)
            : $healthPool;
    }

    /**
     * Attacking aircraft only support the ground attack as far as they hold the skies
     */
    #[\Override]
    protected function getUnitAttackPower(FleetUnit $fleetUnit): int
    {
        $power = parent::getUnitAttackPower($fleetUnit);

        return $this->isAttackingAircraft($fleetUnit)
            ? (int) floor($power * $this->getAttackerAirSuperiority())
            : $power;
    }

    /**
     * Defending aircraft only support the ground fight as far as they hold the skies
     */
    #[\Override]
    protected function getUnitDefensePower(WorldRegionStackableUnit|WorldRegionLeveledUnit $defenderGameUnit): int
    {
        $power = parent::getUnitDefensePower($defenderGameUnit);

        return $this->isDefendingAircraft($defenderGameUnit)
            ? (int) floor($power * $this->getAirSuperiority())
            : $power;
    }

    /**
     * Artillery fire only the power they did not spend on bombarding the Bunker
     */
    #[\Override]
    protected function getVolleyAttackPower(FleetUnit $fleetUnit): int
    {
        $spent = $this->bombardmentPowerSpent[spl_object_id($fleetUnit)] ?? 0;

        return max(0, parent::getVolleyAttackPower($fleetUnit) - $spent);
    }

    /**
     * Mine Fields only strike once, when they detonate before the speed tiers
     */
    #[\Override]
    protected function firesInSpeedTiers(WorldRegionStackableUnit|WorldRegionLeveledUnit $defenderGameUnit): bool
    {
        return $defenderGameUnit->getGameUnit() !== GameUnitEnum::MINE_FIELD;
    }

    /**
     * Defending troops sheltered in the Bunker take reduced damage, up to the Bunker's capacity, while easy
     * targets take more
     */
    #[\Override]
    protected function getIncomingPower(
        FleetUnit|WorldRegionStackableUnit|WorldRegionLeveledUnit $gameUnit,
        int $power,
        string $action
    ): int {
        if ($this->isEasyTarget($gameUnit)) {
            return $power * self::EASY_TARGET_DAMAGE_FACTOR;
        }

        if ($action !== 'defending' || !$this->hasGameUnitCategory($gameUnit, GameUnitCategory::TROOPS)) {
            return $power;
        }

        $bunker = $this->findDefenderLeveledUnit(GameUnitEnum::BUNKER);
        if ($bunker === null) {
            return $power;
        }

        $troops = 0;
        foreach ($this->defenderGameUnits as $defenderGameUnit) {
            if (
                $defenderGameUnit instanceof WorldRegionStackableUnit
                && $this->hasGameUnitCategory($defenderGameUnit, GameUnitCategory::TROOPS)
            ) {
                $troops += $defenderGameUnit->getAmount();
            }
        }

        $sheltered = min($this->getBunkerCapacity($bunker), $troops);
        if ($sheltered <= 0) {
            return $power;
        }

        if (!$this->bunkerShelterLogged) {
            $this->bunkerShelterLogged = true;
            $this->addToBattleLog("Defending {$this->getUnitName($bunker)} shelters {$sheltered} of {$troops} troops");
        }

        return (int) round($power * (1 - self::BUNKER_DAMAGE_REDUCTION * $sheltered / $troops));
    }

    /**
     * Attacking Artillery bombard the Bunker before the battle, ignoring its armor. Only the power needed to
     * destroy it is spent; the rest is fired in the speed tiers.
     */
    private function bombardBunker(): void
    {
        $bunker = $this->findDefenderLeveledUnit(GameUnitEnum::BUNKER);
        if ($bunker === null || $this->defenderDamageMultiplier <= 0) {
            return;
        }

        $artilleryGroups = array_filter(
            $this->attackerGameUnits,
            fn (FleetUnit $fleetUnit): bool => $fleetUnit->getGameUnit() === GameUnitEnum::ARTILLERY
        );

        $rawPower = 0;
        foreach ($artilleryGroups as $fleetUnit) {
            $rawPower += $this->getUnitAttackPower($fleetUnit);
        }

        $neededRawPower = (int) ceil($bunker->getHealth() / $this->defenderDamageMultiplier);
        $spentRawPower = min($rawPower, $neededRawPower);
        $damage = min($bunker->getHealth(), (int) ($spentRawPower * $this->defenderDamageMultiplier));
        if ($damage <= 0) {
            return;
        }

        $remainingToSpend = $spentRawPower;
        foreach ($artilleryGroups as $fleetUnit) {
            $spent = min($this->getUnitAttackPower($fleetUnit), $remainingToSpend);
            $this->bombardmentPowerSpent[spl_object_id($fleetUnit)] = $spent;
            $remainingToSpend -= $spent;
        }

        $this->addToBattleLog(
            "Attacking Artillery bombard the defending {$this->getUnitName($bunker)} for {$damage} damage"
        );

        $remainingHealth = $bunker->getHealth() - $damage;
        if ($remainingHealth <= 0) {
            $this->removeDefenderGameUnit($bunker);
            $this->addToBattleLog("Defending {$this->getUnitName($bunker)} was destroyed");
            return;
        }

        $bunker->setHealth($remainingHealth);
    }

    private function logAirSupport(): void
    {
        $hasDefendingAircraft = false;
        foreach ($this->defenderGameUnits as $defenderGameUnit) {
            if (
                $this->isDefendingAircraft($defenderGameUnit)
                && $this->takesPartInPhase($defenderGameUnit)
                && $defenderGameUnit->getAmount() > 0
            ) {
                $hasDefendingAircraft = true;
                break;
            }
        }

        $hasAttackingAircraft = false;
        foreach ($this->attackerGameUnits as $fleetUnit) {
            if (
                $this->isAttackingAircraft($fleetUnit)
                && $this->takesPartInPhase($fleetUnit)
                && $fleetUnit->getAmount() > 0
            ) {
                $hasAttackingAircraft = true;
                break;
            }
        }

        if ($hasDefendingAircraft) {
            $percentage = (int) round($this->getAirSuperiority() * 100);
            $this->addToBattleLog(
                $percentage > 0
                    ? "Defending aircraft provide close air support at {$percentage}% air superiority"
                    : 'Attacking aircraft hold the skies: defending aircraft cannot provide close air support'
            );
        }

        if ($hasAttackingAircraft) {
            $percentage = (int) round($this->getAttackerAirSuperiority() * 100);
            $this->addToBattleLog(
                $percentage > 0
                    ? "Attacking aircraft support the ground attack at {$percentage}% air superiority"
                    : 'Defending aircraft hold the skies: attacking aircraft cannot support the ground attack'
            );
        }
    }

    /**
     * The attacker's share of the air power: 1 when the defender has no aircraft left
     */
    private function getAttackerAirSuperiority(): float
    {
        return 1.0 - $this->getAirSuperiority();
    }

    private function isAttackingAircraft(FleetUnit $fleetUnit): bool
    {
        return $this->hasGameUnitCategory($fleetUnit, GameUnitCategory::AIR_UNITS);
    }

    /**
     * The defender's share of the air power: air defence of the defending aircraft and Anti Aircraft Gun
     * against the air attack of the attacking aircraft that survived the air phase; 1 when the attacker has no
     * aircraft left, 0 when the defender has neither aircraft nor an Anti Aircraft Gun
     */
    private function getAirSuperiority(): float
    {
        if ($this->airSuperiority !== null) {
            return $this->airSuperiority;
        }

        $antiAircraftGun = $this->findDefenderLeveledUnit(GameUnitEnum::ANTI_AIRCRAFT_GUN);
        $defenderAirPower = $antiAircraftGun !== null ? $this->getAntiAircraftAirPower($antiAircraftGun) : 0;
        foreach ($this->defenderGameUnits as $defenderGameUnit) {
            if ($this->isDefendingAircraft($defenderGameUnit)) {
                $defenderAirPower += $this->getGameUnit($defenderGameUnit)->getBattleStats()->getAirBattleStats()
                    ->getDefence() * $defenderGameUnit->getAmount();
            }
        }

        $attackerAirPower = 0;
        foreach ($this->attackerGameUnits as $fleetUnit) {
            if ($this->hasGameUnitCategory($fleetUnit, GameUnitCategory::AIR_UNITS)) {
                $attackerAirPower += $this->getGameUnit($fleetUnit)->getBattleStats()->getAirBattleStats()
                    ->getAttack() * $fleetUnit->getAmount();
            }
        }

        $totalAirPower = $defenderAirPower + $attackerAirPower;
        $this->airSuperiority = $totalAirPower > 0 ? $defenderAirPower / $totalAirPower : 0.0;

        return $this->airSuperiority;
    }

    /**
     * @phpstan-assert-if-true WorldRegionStackableUnit $defenderGameUnit
     */
    private function isDefendingAircraft(WorldRegionStackableUnit|WorldRegionLeveledUnit $defenderGameUnit): bool
    {
        return $defenderGameUnit instanceof WorldRegionStackableUnit
            && $this->hasGameUnitCategory($defenderGameUnit, GameUnitCategory::AIR_UNITS);
    }

    /**
     * Fighters of both sides and the ships in port of the defender
     */
    private function isEasyTarget(FleetUnit|WorldRegionStackableUnit|WorldRegionLeveledUnit $gameUnit): bool
    {
        if ($gameUnit->getGameUnit() === GameUnitEnum::FIGHTER) {
            return true;
        }

        return $gameUnit instanceof WorldRegionStackableUnit
            && $this->hasGameUnitCategory($gameUnit, GameUnitCategory::NAVAL_UNITS);
    }

    private function getBunkerCapacity(WorldRegionLeveledUnit $bunker): int
    {
        $maxHealth = $this->getMaxHealth($bunker);
        if ($maxHealth <= 0) {
            return 0;
        }

        return intdiv(self::BUNKER_CAPACITY_PER_LEVEL * $bunker->getLevel() * $bunker->getHealth(), $maxHealth);
    }
}
