<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitCategory;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;
use RuntimeException;

/**
 * Always damages the ships in the region; the success chance is the chance to stay undetected. Detected submarines
 * deal less damage and the ships fire back.
 */
final class SubmarineAttack extends OperationProcessor
{
    private const float TORPEDO_POWER_RATIO = 0.5;
    private const float MAX_SUNK_RATIO = 0.3;
    private const float DETECTED_DAMAGE_RATIO = 0.5;
    private const float MAX_SUBMARINES_LOST_RATIO = 0.3;

    #[\Override]
    public function processPreOperation(): void
    {
        // The exception rolls back the request, so the attacker doesn't pay for the operation
        if ($this->getShips() === []) {
            throw new RuntimeException('There are no ships in this region to attack!');
        }
    }

    #[\Override]
    public function processSuccess(): void
    {
        $sunk = $this->sinkShips(1.0);

        $this->addToOperationLog("Our submarines stayed undetected and sunk {$sunk}!");
        $this->reportCreator->createReport(
            $this->getTargetRegionPlayer(),
            time(),
            "Somebody launched a Submarine attack against region {$this->region->getX()}, {$this->region->getY()}"
                . " and sunk {$sunk}."
        );
    }

    #[\Override]
    public function processFailed(): void
    {
        // All ships fire back, also those that are sunk in the attack
        $submarinesLost = $this->getSubmarinesLost();
        $sunk = $this->sinkShips(self::DETECTED_DAMAGE_RATIO);
        $this->removeSubmarines($submarinesLost);

        $this->addToOperationLog("Our submarines were detected! They sunk {$sunk}.");
        $this->addToOperationLog("The enemy ships fired back and sunk {$submarinesLost} of our Submarines.");
        $this->reportCreator->createReport(
            $this->getTargetRegionPlayer(),
            time(),
            "{$this->getPlayerRegionPlayer()->getName()} launched a Submarine attack"
                . " against region {$this->region->getX()}, {$this->region->getY()} and sunk {$sunk}."
                . " Our ships detected the attack and sunk {$submarinesLost} Submarines."
        );
    }

    #[\Override]
    public function processPostOperation(): void
    {
        $player = $this->getTargetRegionPlayer();
        $player->getNotifications()->setAttacked(true);
        $this->playerRepository->save($player);
    }

    /**
     * @return list<WorldRegionStackableUnit>
     */
    private function getShips(): array
    {
        $ships = [];
        foreach ($this->region->getWorldRegionStackableUnits() as $unit) {
            $category = $this->gameUnitRegistry->find($unit->getGameUnit())->getGameUnitCategory();
            if ($category === GameUnitCategory::NAVAL_UNITS && $unit->getAmount() > 0) {
                $ships[] = $unit;
            }
        }

        return $ships;
    }

    /**
     * Splits the torpedo power over the ships by health, so every type of ship loses the same share
     *
     * @return string The ships sunk, for the reports
     */
    private function sinkShips(float $damageRatio): string
    {
        $ships = $this->getShips();
        $healthPool = 0;
        foreach ($ships as $ship) {
            $healthPool += $ship->getAmount() * $this->getHealth($ship->getGameUnit());
        }

        $power = $this->amount * $this->getSeaAttack() * self::TORPEDO_POWER_RATIO;
        $sunkRatio = min(self::MAX_SUNK_RATIO, $power / $healthPool) * $damageRatio;

        $losses = [];
        foreach ($ships as $index => $ship) {
            $losses[$index] = (int) round($ship->getAmount() * $sunkRatio);
        }

        if (array_sum($losses) === 0) {
            $index = $this->findToughestShip($ships, $power * $damageRatio);
            if ($index === null) {
                return 'no ships';
            }
            $losses[$index] = 1;
        }

        $sunk = [];
        foreach ($ships as $index => $ship) {
            if ($losses[$index] === 0) {
                continue;
            }

            $gameUnit = $this->gameUnitRegistry->find($ship->getGameUnit());
            $name = $losses[$index] === 1 ? $gameUnit->getName() : $gameUnit->getNameMulti();
            $sunk[] = "{$losses[$index]} {$name}";
            $this->removeUnits($ship, $losses[$index]);
        }

        return implode(', ', $sunk);
    }

    /**
     * The toughest ship the power can sink, so a few ships are not safe because their losses round to 0
     *
     * @param list<WorldRegionStackableUnit> $ships
     */
    private function findToughestShip(array $ships, float $power): ?int
    {
        $toughest = null;
        $toughestHealth = 0;
        foreach ($ships as $index => $ship) {
            $health = $this->getHealth($ship->getGameUnit());
            if ($health <= $power && $health > $toughestHealth) {
                $toughest = $index;
                $toughestHealth = $health;
            }
        }

        return $toughest;
    }

    /**
     * The share of submarines lost depends on the relative strength of both fleets: it nears the maximum against a
     * much stronger enemy, and more submarines lose a smaller share
     */
    private function getSubmarinesLost(): int
    {
        $defence = 0;
        foreach ($this->getShips() as $ship) {
            $battleStats = $this->gameUnitRegistry->find($ship->getGameUnit())->getBattleStats();
            $defence += $ship->getAmount() * $battleStats->getSeaBattleStats()->getDefence();
        }

        $attack = $this->amount * $this->getSeaAttack();
        $lostRatio = self::MAX_SUBMARINES_LOST_RATIO * $defence / ($defence + $attack);

        return (int) round($this->amount * $lostRatio);
    }

    private function removeSubmarines(int $amount): void
    {
        foreach ($this->playerRegion->getWorldRegionStackableUnits() as $unit) {
            if ($unit->getGameUnit() === GameUnitEnum::SUBMARINE) {
                $this->removeUnits($unit, $amount);
                return;
            }
        }
    }

    private function removeUnits(WorldRegionStackableUnit $unit, int $amount): void
    {
        $unit->setAmount(max(0, $unit->getAmount() - $amount));
        if ($unit->getAmount() === 0) {
            $this->worldRegionStackableUnitRepository->remove($unit);
        } else {
            $this->worldRegionStackableUnitRepository->save($unit);
        }
    }

    private function getHealth(GameUnitEnum $gameUnitEnum): int
    {
        $battleStats = $this->gameUnitRegistry->find($gameUnitEnum)->getBattleStats();

        return $battleStats->getHealth() * $battleStats->getArmor();
    }

    private function getSeaAttack(): int
    {
        $battleStats = $this->gameUnitRegistry->find(GameUnitEnum::SUBMARINE)->getBattleStats();

        return $battleStats->getSeaBattleStats()->getAttack();
    }
}
