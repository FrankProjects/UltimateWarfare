<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Entity;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;

abstract readonly class Operation
{
    public const string COST_FLAT = 'flat';
    public const string COST_PER_UNIT = 'per_unit';
    public const string COST_PER_TARGET_REGION = 'per_target_region';

    private const float MIN_SUCCESS_CHANCE = 0.05;
    private const float MAX_SUCCESS_CHANCE = 0.95;

    /**
     * @param float $difficulty The chance to fail at level 1 of the success research; 0 always succeeds
     * @param class-string<Research> $researchClass The research that unlocks the operation
     * @param class-string<Research>|null $successResearchClass The attacker's research that raises the success chance
     * @param class-string<Research>|null $counterResearchClass The target's research that lowers the success chance
     */
    public function __construct(
        private string $name,
        private string $image,
        private int $cost,
        private string $description,
        private bool $enabled,
        private float $difficulty,
        private string $researchClass,
        private ?GameUnitEnum $gameUnit,
        private int $researchMinLevel = 1,
        private ?int $maxDistance = null,
        private ?string $successResearchClass = null,
        private float $successBonusPerLevel = 0.0,
        private ?string $counterResearchClass = null,
        private float $counterPenaltyPerLevel = 0.0,
    ) {
    }

    abstract public function getSlug(): string;

    abstract public function getProcessorClass(): string;

    public function getName(): string
    {
        return $this->name;
    }

    public function getImage(): string
    {
        return $this->image;
    }

    public function getCost(): int
    {
        return $this->cost;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getDifficulty(): float
    {
        return $this->difficulty;
    }

    /**
     * The range of an operation without a unit; operations of a unit reach as far as the unit's max travel
     * distance (see OperationRegistry::getMaxDistance())
     */
    public function getMaxDistance(): ?int
    {
        return $this->maxDistance;
    }

    /**
     * @return class-string<Research>
     */
    public function getResearchClass(): string
    {
        return $this->researchClass;
    }

    public function getResearchSlug(): string
    {
        return (new $this->researchClass())->getSlug();
    }

    public function getResearchName(): string
    {
        return (new $this->researchClass())->getName();
    }

    public function getGameUnit(): ?GameUnitEnum
    {
        return $this->gameUnit;
    }

    public function getResearchMinLevel(): int
    {
        return $this->researchMinLevel;
    }

    public function hasCooldown(): bool
    {
        return false;
    }

    public function getCostType(): string
    {
        return $this->gameUnit === null ? self::COST_FLAT : self::COST_PER_UNIT;
    }

    public function calculateCost(WorldRegion $targetRegion, int $amount): int
    {
        return $this->cost * max(1, $amount);
    }

    /**
     * Without a target the chance is that against a target without the counter research
     */
    public function calculateSuccessChance(Player $attacker, ?Player $target): float
    {
        if ($this->difficulty <= 0.0) {
            return 1.0;
        }

        $successLevel = $this->getLevelOf($this->successResearchClass, $attacker);
        $counterLevel = $this->getLevelOf($this->counterResearchClass, $target);

        $chance = 1 - $this->difficulty
            + $this->successBonusPerLevel * max(0, $successLevel - 1)
            - $this->counterPenaltyPerLevel * $counterLevel;

        return max(self::MIN_SUCCESS_CHANCE, min(self::MAX_SUCCESS_CHANCE, $chance));
    }

    public function getSuccessChanceLabel(): string
    {
        return 'Success chance';
    }

    public function getCounterResearchName(): ?string
    {
        return $this->counterResearchClass === null ? null : (new $this->counterResearchClass())->getName();
    }

    /**
     * @param class-string<Research>|null $researchClass
     */
    private function getLevelOf(?string $researchClass, ?Player $player): int
    {
        if ($researchClass === null || $player === null) {
            return 0;
        }

        return $player->getResearchLevel((new $researchClass())->getSlug());
    }
}
