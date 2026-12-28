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
            cost: 5000,
            description: "Send submarines to torpedo enemy ships: up to 30% of every type of ship in the region."
                . " Submarines in the region need 30 minutes to rearm afterwards."
                . " If they are detected, they deal half the damage, and the enemy ships fire back and sink up to"
                . " 30% of your submarines."
                . " The enemy always receives a report; your name is hidden if you stay undetected.",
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
    public function getSuccessChanceLabel(): string
    {
        return 'Chance to stay undetected';
    }

    #[\Override]
    public function hasCooldown(): bool
    {
        return true;
    }
}
