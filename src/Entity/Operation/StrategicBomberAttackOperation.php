<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Entity\Operation;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation;
use FrankProjects\UltimateWarfare\Entity\Research\DefensiveNetworkResearch;
use FrankProjects\UltimateWarfare\Entity\Research\ResearchTierResearch;
use FrankProjects\UltimateWarfare\Entity\Research\StrategicBomberAttackResearch;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor\BomberAttack;

final readonly class StrategicBomberAttackOperation extends Operation
{
    public function __construct()
    {
        parent::__construct(
            name: 'Strategic Bomber Attack',
            image: 'op_strategic_bomber_attack.jpg',
            cost: 12000,
            description: "Send strategic bombers on a long-range strike. They damage special buildings"
                . " (such as airfields, harbors and missile factories), the toughest first, and destroy up to 20%"
                . " of their levels. Damage that isn't repaired adds up over attacks."
                . " Anti Aircraft Guns and Fighters, guided by a Radar Station, shoot down up to 30% of"
                . " your bombers; interception doubles your losses and halves the damage."
                . " Bombers in the region need 30 minutes to rearm afterwards."
                . " The enemy always receives a report; your name is hidden unless you are intercepted.",
            enabled: true,
            difficulty: 0.38,
            successResearchClass: ResearchTierResearch::class,
            successBonusPerLevel: 0.05,
            counterResearchClass: DefensiveNetworkResearch::class,
            counterPenaltyPerLevel: 0.06,
            researchClass: StrategicBomberAttackResearch::class,
            gameUnit: GameUnitEnum::STRATEGIC_BOMBER,
            researchMinLevel: 1,
        );
    }

    #[\Override]
    public function getSlug(): string
    {
        return 'strategic-bomber-attack';
    }

    #[\Override]
    public function getProcessorClass(): string
    {
        return BomberAttack::class;
    }

    #[\Override]
    public function getSuccessChanceLabel(): string
    {
        return 'Chance to avoid interception';
    }

    #[\Override]
    public function hasCooldown(): bool
    {
        return true;
    }
}
