<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use FrankProjects\UltimateWarfare\Entity\World\MapConfiguration;
use FrankProjects\UltimateWarfare\Entity\World\Resources;

class World
{
    public const int STATUS_CREATED = 0;
    public const int STATUS_RUNNING = 1;
    public const int STATUS_FINISHED = 2;

    private const int DEFAULT_DURATION_SECONDS = 3600 * 24 * 365;

    private int $id;
    private string $name = '';
    /** @var resource|string|null */
    private mixed $imageData = null;
    private string $description = '';
    private bool $public = false;
    private int $maxPlayers = 0;
    private int $startTimestamp = 0;
    private int $endTimestamp = 0;
    private bool $market = true;
    private bool $federation = true;
    private int $federationLimit = 0;

    /** @var Collection<int, WorldRegion> */
    private Collection $worldRegions;

    /** @var Collection<int, Player> */
    private Collection $players;

    /** @var Collection<int, MarketItem> */
    private Collection $marketItems;

    /** @var Collection<int, Message> */
    private Collection $messages;

    /** @var Collection<int, Federation> */
    private Collection $federations;
    private Resources $resources;
    private MapConfiguration $mapConfiguration;

    public function __construct()
    {
        $this->worldRegions = new ArrayCollection();
        $this->players = new ArrayCollection();
        $this->marketItems = new ArrayCollection();
        $this->messages = new ArrayCollection();
        $this->federations = new ArrayCollection();
        $this->resources = new Resources();
        $this->mapConfiguration = new MapConfiguration();
    }

    /**
     * A world that starts now, runs for a year and has the standard limits and starting resources
     */
    public static function createWithDefaults(): self
    {
        $world = new self();
        $world->startTimestamp = time();
        $world->endTimestamp = $world->startTimestamp + self::DEFAULT_DURATION_SECONDS;
        $world->maxPlayers = 100;
        $world->federationLimit = 10;
        $world->resources->setCash(25000);
        $world->resources->setFood(1000);
        $world->resources->setSteel(200);
        $world->resources->setWood(500);

        return $world;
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

    public function setImageData(?string $imageData): void
    {
        $this->imageData = $imageData;
    }

    public function getImageData(): ?string
    {
        if (is_resource($this->imageData)) {
            $contents = stream_get_contents($this->imageData);
            $this->imageData = $contents !== false ? $contents : null;
        }

        if (!is_string($this->imageData)) {
            return null;
        }

        return $this->imageData;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    /**
     * The status follows from the start and end time, so it is always up to date
     */
    public function getStatus(): int
    {
        $now = time();
        if ($this->startTimestamp > $now) {
            return self::STATUS_CREATED;
        }

        return $this->endTimestamp > $now ? self::STATUS_RUNNING : self::STATUS_FINISHED;
    }

    public function isRunning(): bool
    {
        return $this->getStatus() === self::STATUS_RUNNING;
    }

    public function isFinished(): bool
    {
        return $this->getStatus() === self::STATUS_FINISHED;
    }

    public function setPublic(bool $public): void
    {
        $this->public = $public;
    }

    public function getPublic(): bool
    {
        return $this->public;
    }

    public function setMaxPlayers(int $maxPlayers): void
    {
        $this->maxPlayers = $maxPlayers;
    }

    public function getMaxPlayers(): int
    {
        return $this->maxPlayers;
    }

    public function setStartTimestamp(int $startTimestamp): void
    {
        $this->startTimestamp = $startTimestamp;
    }

    public function getStartTimestamp(): int
    {
        return $this->startTimestamp;
    }

    public function setEndTimestamp(int $endTimestamp): void
    {
        $this->endTimestamp = $endTimestamp;
    }

    public function getEndTimestamp(): int
    {
        return $this->endTimestamp;
    }

    public function setMarket(bool $market): void
    {
        $this->market = $market;
    }

    public function getMarket(): bool
    {
        return $this->market;
    }

    public function setFederation(bool $federation): void
    {
        $this->federation = $federation;
    }

    public function getFederation(): bool
    {
        return $this->federation;
    }

    public function getFederationLimit(): int
    {
        return $this->federationLimit;
    }

    public function setFederationLimit(int $federationLimit): void
    {
        $this->federationLimit = $federationLimit;
    }

    /**
     * @return Collection<int, WorldRegion>
     */
    public function getWorldRegions(): Collection
    {
        return $this->worldRegions;
    }

    /**
     * @param Collection<int, WorldRegion> $worldRegions
     */
    public function setWorldRegions(Collection $worldRegions): void
    {
        $this->worldRegions = $worldRegions;
    }

    /**
     * @return Collection<int, Player>
     */
    public function getPlayers(): Collection
    {
        return $this->players;
    }

    /**
     * @param Collection<int, Player> $players
     */
    public function setPlayers(Collection $players): void
    {
        $this->players = $players;
    }

    /**
     * @return Collection<int, MarketItem>
     */
    public function getMarketItems(): Collection
    {
        return $this->marketItems;
    }

    /**
     * @param Collection<int, MarketItem> $marketItems
     */
    public function setMarketItems(Collection $marketItems): void
    {
        $this->marketItems = $marketItems;
    }

    /**
     * @return Collection<int, Message>
     */
    public function getMessages(): Collection
    {
        return $this->messages;
    }

    /**
     * @param Collection<int, Message> $messages
     */
    public function setMessages(Collection $messages): void
    {
        $this->messages = $messages;
    }

    /**
     * @return Collection<int, Federation>
     */
    public function getFederations(): Collection
    {
        return $this->federations;
    }

    /**
     * @param Collection<int, Federation> $federations
     */
    public function setFederations(Collection $federations): void
    {
        $this->federations = $federations;
    }

    public function getResources(): Resources
    {
        return $this->resources;
    }

    public function setResources(Resources $resources): void
    {
        $this->resources = $resources;
    }

    public function getMapConfiguration(): MapConfiguration
    {
        return $this->mapConfiguration;
    }

    public function setMapConfiguration(MapConfiguration $mapConfiguration): void
    {
        $this->mapConfiguration = $mapConfiguration;
    }

    public function isJoinableForUser(User $user): bool
    {
        if (!$this->getPublic()) {
            return false;
        }

        if (count($this->getPlayers()) >= $this->getMaxPlayers()) {
            return false;
        }

        if ($this->isFinished()) {
            return false;
        }

        foreach ($this->getPlayers() as $worldPlayer) {
            foreach ($user->getPlayers() as $player) {
                if ($player->getId() === $worldPlayer->getId()) {
                    return false;
                }
            }
        }

        if (count($this->getWorldRegions()) !== 625) {
            return false;
        }

        return true;
    }
}
