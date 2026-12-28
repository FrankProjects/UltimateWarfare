<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitCategory;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor;
use FrankProjects\UltimateWarfare\Service\PopulationUpdaterService;
use RuntimeException;

/**
 * Destroys buildings, one for every rocket that gets through. The success chance is the share of rockets that is not
 * intercepted, so the operation itself always succeeds.
 */
final class MissileAttack extends OperationProcessor
{
    private const float MAX_DESTROYED_RATIO = 0.25;

    #[\Override]
    public function getFormula(): float
    {
        return 1.0;
    }

    #[\Override]
    public function processPreOperation(): void
    {
        // The exception rolls back the request, so the attacker doesn't pay for the operation
        if ($this->getBuildings() === []) {
            throw new RuntimeException('There are no buildings in this region to attack!');
        }

        $this->removeLaunchedUnits($this->amount);
    }

    #[\Override]
    public function processSuccess(): void
    {
        // The random fraction is rounded away on average, so a single rocket gets through at the success chance
        $hits = (int) floor($this->amount * $this->getSuccessChance() + mt_rand(0, 999) / 1000.0);
        $intercepted = $this->amount - $hits;
        $destroyed = $hits > 0 ? $this->destroyBuildings($hits) : 'nothing';
        $peopleLost = $this->removeHomelessPopulation();

        $rocketName = $this->getOperationUnit()->getNameMulti();
        $result = "{$hits} of {$this->amount} {$rocketName} got through and destroyed {$destroyed}.";
        if ($peopleLost > 0) {
            $result .= " {$peopleLost} people lost their homes and are gone.";
        }

        $this->addToOperationLog("The enemy intercepted {$intercepted} {$rocketName}.");
        $this->addToOperationLog($result);
        $this->reportCreator->createReport(
            $this->getTargetRegionPlayer(),
            time(),
            "{$this->getPlayerRegionPlayer()->getName()} launched a missile attack"
                . " against region {$this->region->getX()}, {$this->region->getY()}: {$result}"
        );
    }

    #[\Override]
    public function processFailed(): void
    {
        // Rockets are intercepted one by one, so the operation as a whole never fails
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
    private function getBuildings(): array
    {
        $buildings = [];
        foreach ($this->region->getWorldRegionStackableUnits() as $unit) {
            $category = $this->gameUnitRegistry->find($unit->getGameUnit())->getGameUnitCategory();
            if ($category === GameUnitCategory::BUILDINGS && $unit->getAmount() > 0) {
                $buildings[] = $unit;
            }
        }

        return $buildings;
    }

    /**
     * @return string The buildings destroyed, for the reports
     */
    private function destroyBuildings(int $hits): string
    {
        $buildings = $this->getBuildings();
        $buildingsLeft = 0;
        foreach ($buildings as $building) {
            $buildingsLeft += $building->getAmount();
        }

        // Every type gets its share of the hits that are left, so the losses add up to the number of hits
        $hitsLeft = min($hits, max(1, (int) round($buildingsLeft * self::MAX_DESTROYED_RATIO)));
        $losses = [];
        foreach ($buildings as $index => $building) {
            $losses[$index] = (int) round($hitsLeft * $building->getAmount() / $buildingsLeft);
            $hitsLeft -= $losses[$index];
            $buildingsLeft -= $building->getAmount();
        }

        return $this->removeLosses($buildings, $losses);
    }

    /**
     * The population that no longer fits in the Houses left is lost
     */
    private function removeHomelessPopulation(): int
    {
        $houses = 0;
        foreach ($this->getBuildings() as $building) {
            if ($building->getGameUnit() === GameUnitEnum::HOUSE) {
                $houses += $building->getAmount();
            }
        }

        $peopleLost = $this->region->getPopulation() - $houses * PopulationUpdaterService::POPULATION_PER_HOUSE;
        if ($peopleLost <= 0) {
            return 0;
        }

        $this->region->setPopulation($this->region->getPopulation() - $peopleLost);
        $this->worldRegionRepository->save($this->region);

        return $peopleLost;
    }
}
