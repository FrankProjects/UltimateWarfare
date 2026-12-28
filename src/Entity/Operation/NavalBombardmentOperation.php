<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Entity\Operation;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation;
use FrankProjects\UltimateWarfare\Entity\Research\NavalBombardmentResearch;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor\Bombardment;

final readonly class NavalBombardmentOperation extends Operation
{
    public function __construct()
    {
        parent::__construct(
            name: 'Naval Bombardment',
            image: 'op_naval_bombardment.jpg',
            cost: 3000,
            description: "Bombard a coastal enemy region with cruisers. Always hits and destroys up to 20%"
                . " of the ground troops; a quarter of the firepower damages the Bunker, Anti Aircraft Gun and"
                . " Mine Field."
                . " A Bunker protects the troops it shelters. Enemy Artillery fires back and destroys up to 30%"
                . " of your cruisers. The cruisers in the region need 30 minutes to reload afterwards."
                . " The enemy always receives a report with your name.",
            enabled: true,
            difficulty: 0,
            researchClass: NavalBombardmentResearch::class,
            gameUnit: GameUnitEnum::CRUISER,
        );
    }

    #[\Override]
    public function getSlug(): string
    {
        return 'naval-bombardment';
    }

    #[\Override]
    public function getProcessorClass(): string
    {
        return Bombardment::class;
    }

    #[\Override]
    public function hasCooldown(): bool
    {
        return true;
    }
}
