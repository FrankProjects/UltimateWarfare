<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Entity\Operation;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation;
use FrankProjects\UltimateWarfare\Entity\Research\BallisticMissileTechnologyResearch;
use FrankProjects\UltimateWarfare\Entity\Research\DefensiveNetworkResearch;
use FrankProjects\UltimateWarfare\Entity\Research\ResearchTierResearch;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor\MissileAttack;

final readonly class MissileAttackOperation extends Operation
{
    public function __construct()
    {
        parent::__construct(
            name: 'Missile Attack',
            image: 'op_missile_attack.jpg',
            cost: 50,
            description: "Launch ballistic missiles at an enemy region. Every missile that isn't intercepted destroys"
                . " 1 building (regular buildings only, not special ones), up to 25% of the buildings in the region."
                . " People who lose their House are gone."
                . " The region needs 30 minutes to prepare the next launch."
                . " The enemy always receives a report and sees your name.",
            enabled: true,
            difficulty: 0.38,
            successResearchClass: ResearchTierResearch::class,
            successBonusPerLevel: 0.05,
            counterResearchClass: DefensiveNetworkResearch::class,
            counterPenaltyPerLevel: 0.06,
            researchClass: BallisticMissileTechnologyResearch::class,
            gameUnit: GameUnitEnum::ROCKET,
        );
    }

    #[\Override]
    public function getSlug(): string
    {
        return 'missile-attack';
    }

    #[\Override]
    public function getProcessorClass(): string
    {
        return MissileAttack::class;
    }

    #[\Override]
    public function getSuccessChanceLabel(): string
    {
        return 'Missiles that get through';
    }

    #[\Override]
    public function hasCooldown(): bool
    {
        return true;
    }
}
