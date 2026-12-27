<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitCategory;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\GameUnit\Bunker;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;
use RuntimeException;

/**
 * Kills troops on foot; the success chance is the chance to stay undetected. Detected snipers kill fewer troops and
 * are hunted down by the enemy Soldiers and Snipers. Troops sheltered in a Bunker are harder to hit.
 */
final class SniperAttack extends OperationProcessor
{
    private const array TARGETS = [GameUnitEnum::SOLDIER, GameUnitEnum::SNIPER, GameUnitEnum::MINE_SWEEPER];

    /**
     * The kills of one sniper; also the number of Soldiers a Sniper is worth when snipers are hunted down
     */
    private const int KILLS_PER_SNIPER = 3;
    private const float MAX_KILLED_RATIO = 0.3;
    private const float DETECTED_KILLS_RATIO = 0.5;
    private const float MAX_SNIPERS_LOST_RATIO = 0.3;

    #[\Override]
    public function processPreOperation(): void
    {
        // The exception rolls back the request, so the attacker doesn't pay for the operation
        if ($this->getTargets() === []) {
            throw new RuntimeException('There are no troops in this region snipers can attack!');
        }
    }

    #[\Override]
    public function processSuccess(): void
    {
        $killed = $this->killTroops(1.0);

        $this->addToOperationLog("Our snipers stayed undetected and killed {$killed}!");
        $this->reportCreator->createReport(
            $this->getTargetRegionPlayer(),
            time(),
            "Somebody launched a Sniper attack against region {$this->region->getX()}, {$this->region->getY()}"
                . " and killed {$killed}."
        );
    }

    #[\Override]
    public function processFailed(): void
    {
        // All troops hunt the snipers, also those that are killed in the attack
        $snipersLost = $this->getSnipersLost();
        $killed = $this->killTroops(self::DETECTED_KILLS_RATIO);
        $this->removeLaunchedUnits($snipersLost);

        $this->addToOperationLog("Our snipers were detected! They killed {$killed}.");
        $this->addToOperationLog("The enemy troops hunted down {$snipersLost} of our Snipers.");
        $this->reportCreator->createReport(
            $this->getTargetRegionPlayer(),
            time(),
            "{$this->getPlayerRegionPlayer()->getName()} launched a Sniper attack"
                . " against region {$this->region->getX()}, {$this->region->getY()} and killed {$killed}."
                . " Our troops detected the attack and killed {$snipersLost} Snipers."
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
    private function getTargets(): array
    {
        $targets = [];
        foreach ($this->region->getWorldRegionStackableUnits() as $unit) {
            if (in_array($unit->getGameUnit(), self::TARGETS, true) && $unit->getAmount() > 0) {
                $targets[] = $unit;
            }
        }

        return $targets;
    }

    /**
     * Splits the kills over the troops by amount, so every type of troops loses the same share
     *
     * @return string The troops killed, for the reports
     */
    private function killTroops(float $killRatio): string
    {
        $targets = $this->getTargets();
        $troops = 0;
        $largest = 0;
        foreach ($targets as $index => $target) {
            $troops += $target->getAmount();
            if ($target->getAmount() > $targets[$largest]->getAmount()) {
                $largest = $index;
            }
        }

        $killedRatio = min(self::MAX_KILLED_RATIO, $this->amount * self::KILLS_PER_SNIPER / $troops)
            * $killRatio
            * (1 - $this->getBunkerProtection());

        $losses = [];
        foreach ($targets as $index => $target) {
            $losses[$index] = (int) round($target->getAmount() * $killedRatio);
        }

        // A few troops are not safe because their losses round to 0
        if (array_sum($losses) === 0) {
            $losses[$largest] = 1;
        }

        $killed = [];
        foreach ($targets as $index => $target) {
            if ($losses[$index] === 0) {
                continue;
            }

            $gameUnit = $this->gameUnitRegistry->find($target->getGameUnit());
            $name = $losses[$index] === 1 ? $gameUnit->getName() : $gameUnit->getNameMulti();
            $killed[] = "{$losses[$index]} {$name}";
            $this->removeUnits($target, $losses[$index]);
        }

        return implode(', ', $killed);
    }

    /**
     * The share of kills prevented by the Bunker, which shelters all kinds of troops like it does in battle
     */
    private function getBunkerProtection(): float
    {
        $bunker = $this->region->getLeveledUnit(GameUnitEnum::BUNKER);
        if ($bunker === null) {
            return 0.0;
        }

        $troops = 0;
        foreach ($this->region->getWorldRegionStackableUnits() as $unit) {
            $category = $this->gameUnitRegistry->find($unit->getGameUnit())->getGameUnitCategory();
            if ($category === GameUnitCategory::TROOPS) {
                $troops += $unit->getAmount();
            }
        }

        $sheltered = min((new Bunker())->getCapacity($bunker->getLevel(), $bunker->getHealth()), $troops);

        return Bunker::DAMAGE_REDUCTION * $sheltered / $troops;
    }

    /**
     * The share of snipers lost depends on the relative strength of both sides: it nears the maximum against many
     * more Soldiers and Snipers, and more snipers lose a smaller share
     */
    private function getSnipersLost(): int
    {
        $hunters = 0;
        foreach ($this->getTargets() as $target) {
            $hunters += match ($target->getGameUnit()) {
                GameUnitEnum::SOLDIER => $target->getAmount(),
                GameUnitEnum::SNIPER => $target->getAmount() * self::KILLS_PER_SNIPER,
                default => 0,
            };
        }

        $lostRatio = self::MAX_SNIPERS_LOST_RATIO * $hunters / ($hunters + $this->amount * self::KILLS_PER_SNIPER);

        return (int) round($this->amount * $lostRatio);
    }
}
