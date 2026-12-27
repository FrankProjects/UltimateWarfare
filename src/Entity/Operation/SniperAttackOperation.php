<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Entity\Operation;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation;
use FrankProjects\UltimateWarfare\Entity\Research\AdvancedOpticsResearch;
use FrankProjects\UltimateWarfare\Entity\Research\DefensiveNetworkResearch;
use FrankProjects\UltimateWarfare\Entity\Research\ResearchTierResearch;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor\SniperAttack;

final readonly class SniperAttackOperation extends Operation
{
    public function __construct()
    {
        parent::__construct(
            name: 'Sniper Team',
            image: 'op_sniper_attack.jpg',
            cost: 500,
            description: "Deploy snipers behind enemy lines. Each sniper kills up to 3 enemy Soldiers, Snipers or"
                . " Mine Sweepers, up to 30% of those in the region; a Bunker protects the troops it shelters."
                . " Snipers in the region need 30 minutes to regroup afterwards."
                . " If they are detected, they kill half as many, and enemy Soldiers and Snipers hunt down up to"
                . " 30% of your snipers."
                . " The enemy always receives a report; your name is hidden if you stay undetected.",
            enabled: true,
            difficulty: 0.22,
            successResearchClass: ResearchTierResearch::class,
            successBonusPerLevel: 0.05,
            counterResearchClass: DefensiveNetworkResearch::class,
            counterPenaltyPerLevel: 0.06,
            researchClass: AdvancedOpticsResearch::class,
            gameUnit: GameUnitEnum::SNIPER,
        );
    }

    #[\Override]
    public function getSlug(): string
    {
        return 'sniper-attack';
    }

    #[\Override]
    public function getProcessorClass(): string
    {
        return SniperAttack::class;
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
