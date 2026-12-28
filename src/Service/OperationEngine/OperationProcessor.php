<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service\OperationEngine;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitCategory;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\GameUnit;
use FrankProjects\UltimateWarfare\Entity\GameUnit\Bunker;
use FrankProjects\UltimateWarfare\Entity\Operation;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Repository\ConstructionRepository;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Repository\PlayerRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionLeveledUnitRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionRepository;
use FrankProjects\UltimateWarfare\Repository\WorldRegionStackableUnitRepository;
use FrankProjects\UltimateWarfare\Util\ReportCreator;
use RuntimeException;

abstract class OperationProcessor implements OperationInterface
{
    protected WorldRegion $region;
    protected Operation $operation;
    protected WorldRegion $playerRegion;
    protected int $amount;
    protected ReportCreator $reportCreator;
    protected PlayerRepository $playerRepository;
    protected WorldRegionStackableUnitRepository $worldRegionStackableUnitRepository;
    protected WorldRegionLeveledUnitRepository $worldRegionLeveledUnitRepository;
    protected WorldRegionRepository $worldRegionRepository;
    protected ConstructionRepository $constructionRepository;
    protected GameUnitRegistry $gameUnitRegistry;
    /**
     * @var array<int, array<string, mixed>>
     */
    protected array $operationLog = [];

    private function __construct(
        WorldRegion $region,
        Operation $operation,
        WorldRegion $playerRegion,
        int $amount,
        ReportCreator $reportCreator,
        PlayerRepository $playerRepository,
        WorldRegionStackableUnitRepository $worldRegionStackableUnitRepository,
        WorldRegionLeveledUnitRepository $worldRegionLeveledUnitRepository,
        WorldRegionRepository $worldRegionRepository,
        ConstructionRepository $constructionRepository,
        GameUnitRegistry $gameUnitRegistry
    ) {
        $this->region = $region;
        $this->operation = $operation;
        $this->playerRegion = $playerRegion;
        $this->amount = $amount;
        $this->reportCreator = $reportCreator;
        $this->playerRepository = $playerRepository;
        $this->worldRegionStackableUnitRepository = $worldRegionStackableUnitRepository;
        $this->worldRegionLeveledUnitRepository = $worldRegionLeveledUnitRepository;
        $this->worldRegionRepository = $worldRegionRepository;
        $this->constructionRepository = $constructionRepository;
        $this->gameUnitRegistry = $gameUnitRegistry;
    }

    public static function factory(
        WorldRegion $region,
        Operation $operation,
        WorldRegion $playerRegion,
        int $amount,
        ReportCreator $reportCreator,
        PlayerRepository $playerRepository,
        WorldRegionStackableUnitRepository $worldRegionStackableUnitRepository,
        WorldRegionLeveledUnitRepository $worldRegionLeveledUnitRepository,
        WorldRegionRepository $worldRegionRepository,
        ConstructionRepository $constructionRepository,
        GameUnitRegistry $gameUnitRegistry
    ): OperationInterface {
        $className = $operation->getProcessorClass();
        if (!class_exists($className) || is_subclass_of($className, OperationInterface::class) === false) {
            throw new RuntimeException("Unknown Operation processor {$className}");
        }

        return new $className(
            $region,
            $operation,
            $playerRegion,
            $amount,
            $reportCreator,
            $playerRepository,
            $worldRegionStackableUnitRepository,
            $worldRegionLeveledUnitRepository,
            $worldRegionRepository,
            $constructionRepository,
            $gameUnitRegistry
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    #[\Override]
    public function execute(): array
    {
        $this->addToOperationLog("Launching operation {$this->operation->getName()}!");
        $this->processPreOperation();
        $formula = $this->getFormula();

        if ($formula <= 0) {
            $this->processFailed();
        } else {
            $this->processSuccess();
        }

        $this->processPostOperation();

        return $this->getOperationLog();
    }

    /**
     * The success chance minus a random number below 1: the operation succeeds if the result is above 0
     */
    #[\Override]
    public function getFormula(): float
    {
        return $this->getSuccessChance() - mt_rand(0, 999) / 1000.0;
    }

    protected function getSuccessChance(): float
    {
        return $this->operation->calculateSuccessChance(
            $this->getPlayerRegionPlayer(),
            $this->region->getPlayer()
        );
    }

    protected function getRandomChance(): float
    {
        $random = mt_rand(0, 2);
        return ($random - 1) / 10;
    }

    protected function hasResearched(string $researchSlug): bool
    {
        foreach ($this->getPlayerRegionPlayer()->getPlayerResearch() as $playerResearch) {
            if ($playerResearch->getActive() === false) {
                continue;
            }

            if ($playerResearch->getResearchSlug() === $researchSlug) {
                return true;
            }
        }

        return false;
    }

    protected function removeUnits(WorldRegionStackableUnit $unit, int $amount): void
    {
        $unit->setAmount(max(0, $unit->getAmount() - $amount));
        if ($unit->getAmount() === 0) {
            $this->worldRegionStackableUnitRepository->remove($unit);
        } else {
            $this->worldRegionStackableUnitRepository->save($unit);
        }
    }

    /**
     * Removes units of the operation that were lost from the region they were launched from
     */
    protected function removeLaunchedUnits(int $amount): void
    {
        foreach ($this->playerRegion->getWorldRegionStackableUnits() as $unit) {
            if ($unit->getGameUnit() === $this->operation->getGameUnit()) {
                $this->removeUnits($unit, $amount);
                return;
            }
        }
    }

    /**
     * Removes the same share of every type of unit
     *
     * @param list<WorldRegionStackableUnit> $units
     * @param float $power If all losses round to 0, the toughest unit this power can destroy is lost, so a few units
     *                     are not safe
     * @return string The units lost, for the reports; empty if there are none
     */
    protected function removeShare(array $units, float $share, float $power): string
    {
        $losses = [];
        foreach ($units as $index => $unit) {
            $losses[$index] = (int) round($unit->getAmount() * $share);
        }

        if (array_sum($losses) === 0) {
            $toughest = $this->findToughestUnit($units, $power);
            if ($toughest === null) {
                return '';
            }
            $losses[$toughest] = 1;
        }

        return $this->removeLosses($units, $losses);
    }

    /**
     * @param list<WorldRegionStackableUnit> $units
     * @param array<int, int> $losses The amount lost of every unit, by the same index
     * @return string The units lost, for the reports
     */
    protected function removeLosses(array $units, array $losses): string
    {
        $lost = [];
        foreach ($units as $index => $unit) {
            if ($losses[$index] === 0) {
                continue;
            }

            $gameUnit = $this->gameUnitRegistry->find($unit->getGameUnit());
            $name = $losses[$index] === 1 ? $gameUnit->getName() : $gameUnit->getNameMulti();
            $lost[] = "{$losses[$index]} {$name}";
            $this->removeUnits($unit, $losses[$index]);
        }

        return implode(', ', $lost);
    }

    /**
     * @param list<WorldRegionStackableUnit> $units
     */
    private function findToughestUnit(array $units, float $power): ?int
    {
        $toughest = null;
        $toughestHealth = -1;
        foreach ($units as $index => $unit) {
            $health = $this->getHealth($unit->getGameUnit());
            if ($health <= $power && $health > $toughestHealth) {
                $toughest = $index;
                $toughestHealth = $health;
            }
        }

        return $toughest;
    }

    /**
     * The share of losses prevented by the Bunker, which shelters all kinds of troops
     */
    protected function getBunkerProtection(): float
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

    protected function getOperationUnit(): GameUnit
    {
        $gameUnitEnum = $this->operation->getGameUnit();
        if ($gameUnitEnum === null) {
            throw new RuntimeException("Operation {$this->operation->getName()} has no unit");
        }

        return $this->gameUnitRegistry->find($gameUnitEnum);
    }

    protected function getGroundAttack(): int
    {
        return $this->getOperationUnit()->getBattleStats()->getGroundBattleStats()->getAttack();
    }

    /**
     * The power needed to destroy one unit, or one level of a building
     */
    protected function getHealth(GameUnitEnum $gameUnitEnum): int
    {
        $battleStats = $this->gameUnitRegistry->find($gameUnitEnum)->getBattleStats();

        return $battleStats->getHealth() * $battleStats->getArmor();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getOperationLog(): array
    {
        return $this->operationLog;
    }

    protected function addToOperationLog(string $log): void
    {
        $this->operationLog[] = ['type' => 'line', 'text' => $log];
    }

    protected function addSection(string $title): void
    {
        $this->operationLog[] = ['type' => 'section', 'title' => $title];
    }

    protected function addRow(string $label, string $value): void
    {
        $this->operationLog[] = ['type' => 'row', 'label' => $label, 'value' => $value];
    }

    protected function addEmpty(string $text): void
    {
        $this->operationLog[] = ['type' => 'empty', 'text' => $text];
    }

    protected function addReportEntry(int $timestamp, string $text): void
    {
        $this->operationLog[] = ['type' => 'report', 'timestamp' => $timestamp, 'text' => $text];
    }

    protected function addFailure(string $text): void
    {
        $this->operationLog[] = ['type' => 'failure', 'text' => $text];
    }

    protected function getTargetRegionPlayer(): Player
    {
        return $this->getWorldRegionPlayer($this->region);
    }

    protected function getPlayerRegionPlayer(): Player
    {
        return $this->getWorldRegionPlayer($this->playerRegion);
    }

    private function getWorldRegionPlayer(WorldRegion $worldRegion): Player
    {
        $player = $worldRegion->getPlayer();
        if ($player === null) {
            throw new RuntimeException("Region has no owner");
        }

        return $player;
    }
}
