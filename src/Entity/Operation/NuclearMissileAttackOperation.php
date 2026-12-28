<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Entity\Operation;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation;
use FrankProjects\UltimateWarfare\Entity\Research\DefensiveNetworkResearch;
use FrankProjects\UltimateWarfare\Entity\Research\NuclearTechnologyResearch;
use FrankProjects\UltimateWarfare\Entity\Research\ResearchTierResearch;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor\NuclearMissileAttack;

final readonly class NuclearMissileAttackOperation extends Operation
{
    public function __construct()
    {
        parent::__construct(
            name: 'Nuclear Missile Attack',
            image: 'op_nuclear_missile_attack.jpg',
            cost: 2500000,
            description: "Annihilate an enemy region with a nuclear strike. Every missile can be intercepted, but one"
                . " hit destroys every unit and building. The enemy loses the region, and nobody can own it for 7"
                . " days. You can't strike the last region of a player who played in the last 7 days,"
                . " or a player in their first 48 hours."
                . " Your name is always shown to the target.",
            enabled: true,
            difficulty: 0.6,
            successResearchClass: ResearchTierResearch::class,
            successBonusPerLevel: 0.05,
            counterResearchClass: DefensiveNetworkResearch::class,
            counterPenaltyPerLevel: 0.06,
            researchClass: NuclearTechnologyResearch::class,
            gameUnit: GameUnitEnum::NUCLEAR_MISSILE,
        );
    }

    #[\Override]
    public function getSlug(): string
    {
        return 'nuclear-missile-attack';
    }

    #[\Override]
    public function getProcessorClass(): string
    {
        return NuclearMissileAttack::class;
    }

    #[\Override]
    public function getSuccessChanceLabel(): string
    {
        return 'Chance to get through, per missile';
    }
}
