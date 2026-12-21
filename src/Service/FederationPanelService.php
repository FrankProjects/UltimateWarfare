<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service;

use FrankProjects\UltimateWarfare\Entity\Player;

/**
 * Decides which tabs of the federation panel a player sees; only those are rendered
 */
final class FederationPanelService
{
    private const array TABS_WITHOUT_FEDERATION = [
        'federations' => 'Federations',
        'create' => 'Create',
    ];

    private const array MEMBER_TABS = [
        'overview' => 'Overview',
        'news' => 'News',
        'bank' => 'Bank',
        'aid' => 'Send Aid',
    ];

    private const array GENERAL_TABS = [
        'settings' => 'Settings',
        'applications' => 'Applications',
    ];

    /**
     * @return array<string, string> Tab id => label, in display order; empty when federations are disabled
     */
    public function getTabs(Player $player): array
    {
        if (!$player->getWorld()->getFederation()) {
            return [];
        }

        if ($player->getFederation() === null) {
            return self::TABS_WITHOUT_FEDERATION;
        }

        if ($player->getFederationHierarchy() >= Player::FEDERATION_HIERARCHY_GENERAL) {
            return self::MEMBER_TABS + self::GENERAL_TABS;
        }

        return self::MEMBER_TABS;
    }

    /**
     * The requested tab when the player may see it, otherwise their first tab (null when federations are disabled)
     */
    public function resolveTab(Player $player, string $tab): ?string
    {
        $tabs = $this->getTabs($player);
        if (isset($tabs[$tab])) {
            return $tab;
        }

        return array_key_first($tabs);
    }
}
