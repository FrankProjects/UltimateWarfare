<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service\BattleEngine;

use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;

/**
 * Defending aircraft that survived the loss of their region and fly to a neighbouring region of the defender
 */
final class AircraftRetreat
{
    private WorldRegion $worldRegion;

    /**
     * @var WorldRegionStackableUnit[]
     */
    private array $gameUnits;

    private int $morale;

    /**
     * @param WorldRegionStackableUnit[] $gameUnits
     */
    public function __construct(WorldRegion $worldRegion, array $gameUnits, int $morale)
    {
        $this->worldRegion = $worldRegion;
        $this->gameUnits = $gameUnits;
        $this->morale = $morale;
    }

    /**
     * The region the aircraft retreat to
     */
    public function getWorldRegion(): WorldRegion
    {
        return $this->worldRegion;
    }

    /**
     * @return WorldRegionStackableUnit[] The surviving aircraft groups of the lost region
     */
    public function getGameUnits(): array
    {
        return $this->gameUnits;
    }

    /**
     * The morale the aircraft take into the region they retreat to
     */
    public function getMorale(): int
    {
        return $this->morale;
    }
}
