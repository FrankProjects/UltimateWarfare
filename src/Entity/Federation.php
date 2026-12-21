<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use FrankProjects\UltimateWarfare\Entity\Federation\Resources;
use FrankProjects\UltimateWarfare\Util\NameValidator;

class Federation
{
    public const int LEADER_MESSAGE_MAX_LENGTH = 2000;

    public const int NAME_MIN_LENGTH = 3;
    public const int NAME_MAX_LENGTH = 25;

    private int $id;
    private string $name = '';
    private string $leaderMessage = '';
    private int $regions = 0;
    private int $netWorth = 0;
    private World $world;

    /** @var Collection<int, Player> */
    private Collection $players;

    /** @var Collection<int, FederationApplication> */
    private Collection $federationApplications;

    /** @var Collection<int, FederationNews> */
    private Collection $federationNews;
    private Resources $resources;

    public static function isValidName(string $name): bool
    {
        return NameValidator::isValid($name, self::NAME_MIN_LENGTH, self::NAME_MAX_LENGTH);
    }

    public function __construct()
    {
        $this->players = new ArrayCollection();
        $this->federationApplications = new ArrayCollection();
        $this->federationNews = new ArrayCollection();
        $this->resources = new Resources();
    }

    public function setId(int $id): void
    {
        $this->id = $id;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setLeaderMessage(string $leaderMessage): void
    {
        $this->leaderMessage = $leaderMessage;
    }

    public function getLeaderMessage(): string
    {
        return $this->leaderMessage;
    }

    public function setRegions(int $regions): void
    {
        $this->regions = $regions;
    }

    public function getRegions(): int
    {
        return $this->regions;
    }

    public function setNetWorth(int $netWorth): void
    {
        $this->netWorth = $netWorth;
    }

    public function getNetWorth(): int
    {
        return $this->netWorth;
    }

    public function getWorld(): World
    {
        return $this->world;
    }

    public function setWorld(World $world): void
    {
        $this->world = $world;
    }

    /**
     * @return Collection<int, FederationApplication>
     */
    public function getFederationApplications(): Collection
    {
        return $this->federationApplications;
    }

    /**
     * @return Collection<int, Player>
     */
    public function getPlayers(): Collection
    {
        return $this->players;
    }

    /**
     * @return Collection<int, FederationNews>
     */
    public function getFederationNews(): Collection
    {
        return $this->federationNews;
    }

    public function getResources(): Resources
    {
        return $this->resources;
    }

    public function setResources(Resources $resources): void
    {
        $this->resources = $resources;
    }

    public function getGeneral(): ?Player
    {
        foreach ($this->players as $player) {
            if ($player->getFederationHierarchy() === Player::FEDERATION_HIERARCHY_GENERAL) {
                return $player;
            }
        }

        return null;
    }

    public static function createForPlayer(Player $player, string $name): Federation
    {
        $federation = new Federation();
        $federation->setName($name);
        $federation->setWorld($player->getWorld());
        $federation->setRegions(count($player->getWorldRegions()));
        $federation->setNetWorth($player->getNetWorth());

        return $federation;
    }
}
