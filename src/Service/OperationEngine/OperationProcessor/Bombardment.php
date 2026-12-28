<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitCategory;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;
use RuntimeException;

/**
 * Shells ground troops and defenses with the unit of the operation (Artillery Bombardment and Naval Bombardment). It
 * always hits and the target always knows the attacker; the risk is the return fire of enemy Artillery.
 */
final class Bombardment extends OperationProcessor
{
    /**
     * In the order they are shelled
     */
    private const array DEFENSES = [GameUnitEnum::BUNKER, GameUnitEnum::ANTI_AIRCRAFT_GUN, GameUnitEnum::MINE_FIELD];

    private const float FIREPOWER_RATIO = 0.5;
    private const float DEFENSES_POWER_RATIO = 0.25;
    private const float MAX_TROOPS_LOST_RATIO = 0.2;
    private const float MAX_GUNS_LOST_RATIO = 0.3;

    #[\Override]
    public function processPreOperation(): void
    {
        // The exceptions roll back the request, so the attacker doesn't pay for the operation
        if ($this->getOperationUnit()->getGameUnitCategory() === GameUnitCategory::NAVAL_UNITS) {
            $this->ensureCoastalTarget();
        }

        if ($this->getTroops() === [] && !$this->hasDefenses()) {
            throw new RuntimeException('There are no ground troops or defenses in this region to bombard!');
        }
    }

    #[\Override]
    public function processSuccess(): void
    {
        // The enemy Artillery fires back before it takes losses
        $gunsLost = $this->getGunsLost();
        $result = $this->bombard();
        $this->removeLaunchedUnits($gunsLost);

        $unitName = $this->getOperationUnit()->getNameMulti();
        $this->addToOperationLog("Our bombardment {$result}!");
        $reportText = "{$this->getPlayerRegionPlayer()->getName()} bombarded region"
            . " {$this->region->getX()}, {$this->region->getY()} with {$unitName} and {$result}.";
        if ($gunsLost > 0) {
            $this->addToOperationLog("The enemy Artillery fired back and destroyed {$gunsLost} of our {$unitName}.");
            $reportText .= " Our Artillery fired back and destroyed {$gunsLost} {$unitName}.";
        }

        $this->reportCreator->createReport($this->getTargetRegionPlayer(), time(), $reportText);
    }

    #[\Override]
    public function processFailed(): void
    {
        // A bombardment always succeeds, so this is never reached
    }

    #[\Override]
    public function processPostOperation(): void
    {
        $player = $this->getTargetRegionPlayer();
        $player->getNotifications()->setAttacked(true);
        $this->playerRepository->save($player);
    }

    private function ensureCoastalTarget(): void
    {
        $adjacentRegions = $this->worldRegionRepository->findAdjacentRegions(
            $this->region->getX(),
            $this->region->getY(),
            $this->region->getWorld()
        );
        if ($this->region->isWater() || !$this->region->isCoastal($adjacentRegions)) {
            throw new RuntimeException('Ships can only bombard coastal land regions!');
        }
    }

    /**
     * @return string What the bombardment did, for the reports
     */
    private function bombard(): string
    {
        $power = $this->amount * $this->getGroundAttack() * self::FIREPOWER_RATIO;
        $troops = $this->getTroops();

        // Power the defenses don't need hits the troops, and without troops all power hits the defenses
        $defensesPower = (int) ($troops === [] ? $power : $power * self::DEFENSES_POWER_RATIO);
        $results = [];
        foreach (self::DEFENSES as $defense) {
            $damage = min($defensesPower, $this->region->getLeveledUnit($defense)?->getHealth() ?? 0);
            if ($damage > 0) {
                $results[] = $this->damageDefense($defense, $damage);
                $defensesPower -= $damage;
                $power -= $damage;
            }
        }

        $killed = $this->shellTroops($troops, $power);
        if ($killed !== '') {
            array_unshift($results, "destroyed {$killed}");
        }

        return $results === [] ? 'did no damage' : implode(', ', $results);
    }

    /**
     * Shells ignore the armor of defenses, as in battle
     */
    private function damageDefense(GameUnitEnum $defense, int $damage): string
    {
        $name = $this->gameUnitRegistry->find($defense)->getName();
        $building = $this->region->getLeveledUnit($defense);
        if ($building === null) {
            throw new RuntimeException("Region has no {$name}");
        }

        if ($damage >= $building->getHealth()) {
            $this->worldRegionLeveledUnitRepository->remove($building);
            return "destroyed the {$name}";
        }

        $building->setHealth($building->getHealth() - $damage);
        $this->worldRegionLeveledUnitRepository->save($building);

        return "damaged the {$name}";
    }

    /**
     * Splits the power over the troops by health, so every type of troops loses the same share
     *
     * @param list<WorldRegionStackableUnit> $troops
     * @return string The troops killed, for the reports
     */
    private function shellTroops(array $troops, float $power): string
    {
        if ($troops === []) {
            return '';
        }

        // Snipers have no health of their own, so they count as Soldiers
        $soldierHealth = $this->getHealth(GameUnitEnum::SOLDIER);
        $healthPool = 0;
        foreach ($troops as $unit) {
            $healthPool += $unit->getAmount() * max($soldierHealth, $this->getHealth($unit->getGameUnit()));
        }

        $share = min(self::MAX_TROOPS_LOST_RATIO, $power / $healthPool);

        return $this->removeShare($troops, $share * (1 - $this->getBunkerProtection()), $power);
    }

    /**
     * The share of guns lost depends on the enemy Artillery relative to the firepower of the bombardment
     */
    private function getGunsLost(): int
    {
        $artilleryDefence = $this->gameUnitRegistry->find(GameUnitEnum::ARTILLERY)
            ->getBattleStats()->getGroundBattleStats()->getDefence();
        $defence = 0;
        foreach ($this->getTroops() as $unit) {
            if ($unit->getGameUnit() === GameUnitEnum::ARTILLERY) {
                $defence += $unit->getAmount() * $artilleryDefence;
            }
        }

        $lostRatio = self::MAX_GUNS_LOST_RATIO * $defence / ($defence + $this->amount * $this->getGroundAttack());

        return (int) round($this->amount * $lostRatio);
    }

    /**
     * @return list<WorldRegionStackableUnit>
     */
    private function getTroops(): array
    {
        $troops = [];
        foreach ($this->region->getWorldRegionStackableUnits() as $unit) {
            $category = $this->gameUnitRegistry->find($unit->getGameUnit())->getGameUnitCategory();
            if ($category === GameUnitCategory::TROOPS && $unit->getAmount() > 0) {
                $troops[] = $unit;
            }
        }

        return $troops;
    }

    private function hasDefenses(): bool
    {
        foreach (self::DEFENSES as $defense) {
            if ($this->region->getLeveledUnit($defense) !== null) {
                return true;
            }
        }

        return false;
    }
}
