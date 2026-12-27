<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Entity\Operation;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation;
use FrankProjects\UltimateWarfare\Entity\Research\DefensiveNetworkResearch;
use FrankProjects\UltimateWarfare\Entity\Research\ResearchTierResearch;
use FrankProjects\UltimateWarfare\Entity\Research\SubmarineTechnologyResearch;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor\SubmarineAttack;

final readonly class SubmarineAttackOperation extends Operation
{
    public function __construct()
    {
        parent::__construct(
            name: 'Submarine Attack',
            image: 'op_submarine_attack.jpg',
            cost: 25000,
            description: "Send submarines to sink enemy destroyers. Each submarine sinks 1 destroyer."
                . " Submarines in the region need 30 minutes to rearm afterwards."
                . " On failure, you lose 5% of the deployed submarines."
                . " The enemy always receives a report; your name is hidden on success.",
            enabled: true,
            difficulty: 0.3,
            successResearchClass: ResearchTierResearch::class,
            successBonusPerLevel: 0.05,
            counterResearchClass: DefensiveNetworkResearch::class,
            counterPenaltyPerLevel: 0.06,
            researchClass: SubmarineTechnologyResearch::class,
            gameUnit: GameUnitEnum::SUBMARINE,
        );
    }

    #[\Override]
    public function getSlug(): string
    {
        return 'submarine-attack';
    }

    #[\Override]
    public function getProcessorClass(): string
    {
        return SubmarineAttack::class;
    }

    #[\Override]
    public function hasCooldown(): bool
    {
        return true;
    }
}
