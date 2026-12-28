<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Entity\Operation;

use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitEnum;
use FrankProjects\UltimateWarfare\Entity\Operation;
use FrankProjects\UltimateWarfare\Entity\Research\ArtilleryBombardmentResearch;
use FrankProjects\UltimateWarfare\Service\OperationEngine\OperationProcessor\Bombardment;

final readonly class ArtilleryBombardmentOperation extends Operation
{
    public function __construct()
    {
        parent::__construct(
            name: 'Artillery Bombardment',
            image: 'op_artillery_bombardment.jpg',
            cost: 300,
            description: "Bombard an adjacent enemy region. Always hits and destroys up to 20% of the ground"
                . " troops; a quarter of the firepower damages the Bunker, Anti Aircraft Gun and Mine Field."
                . " A Bunker protects the troops it shelters. Enemy Artillery fires back and destroys up to 30%"
                . " of your Artillery. The artillery in the region needs 30 minutes to reload afterwards."
                . " The enemy always receives a report with your name.",
            enabled: true,
            difficulty: 0,
            researchClass: ArtilleryBombardmentResearch::class,
            gameUnit: GameUnitEnum::ARTILLERY,
            researchMinLevel: 1,
        );
    }

    #[\Override]
    public function getSlug(): string
    {
        return 'artillery-bombardment';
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
