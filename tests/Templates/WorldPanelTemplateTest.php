<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Templates;

use DateTimeImmutable;
use FrankProjects\UltimateWarfare\Entity\BattleSummary;
use FrankProjects\UltimateWarfare\Entity\Federation;
use FrankProjects\UltimateWarfare\Entity\MarketItem;
use FrankProjects\UltimateWarfare\Entity\Message;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\Report;
use FrankProjects\UltimateWarfare\Entity\User;
use FrankProjects\UltimateWarfare\Entity\World;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * Renders the panels of the world map (messages, market, reports, battle report, profiles, rankings, worlds,
 * statistics) with names and texts that try to inject HTML: Twig must escape them
 */
class WorldPanelTemplateTest extends TestCase
{
    private const string INJECTION = '<script>alert(1)</script>" onmouseover="alert(2)';
    private const string ESCAPED = '&lt;script&gt;alert(1)&lt;/script&gt;&quot; onmouseover=&quot;alert(2)';

    private Player $player;
    private Player $otherPlayer;

    #[\Override]
    protected function setUp(): void
    {
        $world = new World();
        $world->setId(1);
        $world->setName(self::INJECTION);
        $world->setDescription(self::INJECTION);
        $world->setMaxPlayers(10);

        $federation = new Federation();
        $federation->setName(self::INJECTION);

        $this->player = $this->createPlayer(1, $world, null);
        $this->otherPlayer = $this->createPlayer(2, $world, $federation);
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function panelProvider(): array
    {
        return [
            'inbox' => ['v2/game/world/messages/list.html.twig', ['tab' => 'inbox']],
            'outbox' => ['v2/game/world/messages/list.html.twig', ['tab' => 'outbox']],
            'read inbox message' => ['v2/game/world/messages/read.html.twig', ['tab' => 'inbox']],
            'read outbox message' => ['v2/game/world/messages/read.html.twig', ['tab' => 'outbox']],
            'market buy' => ['v2/game/world/market/panel.html.twig', ['tab' => 'buy']],
            'market sell' => ['v2/game/world/market/panel.html.twig', ['tab' => 'sell']],
            'market orders' => ['v2/game/world/market/panel.html.twig', ['tab' => 'orders']],
            'reports' => ['v2/game/world/reports/panel.html.twig', []],
            'battle summary' => ['v2/game/world/battle/summary.html.twig', []],
            'player profile' => ['v2/game/world/player_profile.html.twig', []],
            'rankings' => ['v2/game/world/rankings.html.twig', []],
            'my worlds' => ['v2/game/world/worlds.html.twig', ['tab' => 'mine']],
            'join world' => ['v2/game/world/worlds.html.twig', ['tab' => 'join']],
            'profile info' => ['v2/game/world/profile/panel.html.twig', ['tab' => 'info']],
            'statistics army' => ['v2/game/world/statistics.html.twig', ['tab' => 'army']],
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    #[DataProvider('panelProvider')]
    public function testUserTextIsEscaped(string $template, array $context): void
    {
        $html = $this->render($template, $context);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('onmouseover="alert', $html);
        self::assertStringContainsString(self::ESCAPED, $html);
    }

    public function testMessageBodyKeepsLineBreaksButNoHtml(): void
    {
        $html = $this->render('v2/game/world/messages/read.html.twig', ['tab' => 'inbox']);

        // .multiline-text shows the line breaks, so a <br> or whitespace around the text would add empty lines
        self::assertStringContainsString(
            'multiline-text">' . self::ESCAPED . "\nsecond line</div>",
            $html
        );
    }

    public function testReplySubjectFitsTheSubjectLimit(): void
    {
        $html = $this->render('v2/game/world/messages/read.html.twig', ['tab' => 'inbox']);

        // "Re: " and the first 28 characters of the subject: 32 characters, escaped
        self::assertStringContainsString('data-subject="Re: &lt;script&gt;alert(1)&lt;/script&gt;&quot; o"', $html);
    }

    public function testOwnMarketOrderCannotBeTakenByThePlayer(): void
    {
        $html = $this->render('v2/game/world/market/panel.html.twig', [
            'tab' => 'buy',
            'items' => [$this->createMarketItem($this->player)],
        ]);

        self::assertStringContainsString('Your order', $html);
        self::assertStringNotContainsString('data-action="order"', $html);
    }

    public function testOtherPlayersMarketOrderCanBeBought(): void
    {
        $html = $this->render('v2/game/world/market/panel.html.twig', ['tab' => 'buy']);

        self::assertStringContainsString('data-action="order" data-order-action="buy" data-id="1"', $html);
    }

    public function testCurrentWorldHasNoPlayButton(): void
    {
        $currentWorld = $this->render('v2/game/world/worlds.html.twig', [
            'tab' => 'mine',
            'players' => [$this->player],
        ]);
        $otherWorld = $this->render('v2/game/world/worlds.html.twig', ['tab' => 'mine']);

        self::assertStringContainsString('Currently playing', $currentWorld);
        self::assertStringNotContainsString('Game/Login/Player', $currentWorld);
        self::assertStringNotContainsString('Currently playing', $otherWorld);
        self::assertStringContainsString('Game/Login/Player', $otherWorld);
    }

    public function testPaginationIsOnlyShownForMoreThanOnePage(): void
    {
        $onePage = $this->render('v2/game/world/reports/panel.html.twig', [
            'pagination' => ['currentPage' => 1, 'totalPages' => 1, 'totalReports' => 1],
        ]);
        $secondPage = $this->render('v2/game/world/reports/panel.html.twig', [
            'pagination' => ['currentPage' => 2, 'totalPages' => 3, 'totalReports' => 60],
        ]);

        self::assertStringNotContainsString('data-action="page"', $onePage);
        self::assertStringContainsString('data-page="1"', $secondPage);
        self::assertStringContainsString('data-page="3"', $secondPage);
        self::assertStringContainsString('Page 2 of 3 (60 reports)', $secondPage);
    }

    public function testSortedRankingsColumnTogglesItsOrder(): void
    {
        $html = $this->render('v2/game/world/rankings.html.twig', ['sortColumn' => 'netWorth', 'ascending' => false]);

        self::assertStringContainsString('data-sort="netWorth" data-order="asc"', $html);
        self::assertStringContainsString('data-sort="regions" data-order="desc"', $html);
    }

    public function testBattleReportShowsLossesOfBothSides(): void
    {
        $html = $this->render('v2/game/world/battle/_report.html.twig', [
            'hasWon' => false,
            'summary' => 'Defeat! You lost the battle.',
            'attackerWon' => true,
            'lostUnits' => [
                'attacker' => [],
                'defender' => [['name' => 'Fighters', 'amount' => 259]],
                'defenderBuildings' => [['name' => 'Bunker', 'level' => 2]],
            ],
            'battleLog' => ['Starting air Battle Phase'],
            'fullLog' => false,
        ]);

        self::assertStringContainsString('<li class="text-muted-uw">No losses</li>', $html);
        self::assertStringContainsString('<li>259 Fighters</li>', $html);
        self::assertStringContainsString('<li>Bunker (level 2) destroyed</li>', $html);
        self::assertStringContainsString('attacker won', $html);
        self::assertStringNotContainsString('battle-log-full', $html);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context): string
    {
        $message = new Message();
        $message->setId(1);
        $message->setFromPlayer($this->otherPlayer);
        $message->setToPlayer($this->otherPlayer);
        $message->setSubject(self::INJECTION);
        $message->setMessage(self::INJECTION . "\nsecond line");
        $message->setTimestamp(1_800_000_000);
        $message->setStatus(Message::MESSAGE_STATUS_NEW);
        $message->setAdminMessage(false);

        $report = new Report();
        $report->setTimestamp(1_800_000_000);
        $report->setReport(self::INJECTION);
        $report->setBattleSummary(null);

        $battleSummary = new BattleSummary();
        $battleSummary->setId(1);
        $battleSummary->setAttacker($this->otherPlayer);
        $battleSummary->setDefender($this->player);
        $battleSummary->setBattleLog(self::INJECTION);
        $battleSummary->setTimestamp(1_800_000_000);

        $user = new User();
        $user->setUsername(self::INJECTION);
        $user->setEmail(self::INJECTION);
        $user->setSignedUpAt(new DateTimeImmutable('@1800000000'));

        $twig = new Environment(new FilesystemLoader(__DIR__ . '/../../templates'), ['strict_variables' => true]);
        // The routing extension isn't loaded here; the route name is enough to see that a link is rendered
        $twig->addFunction(new TwigFunction('path', static fn (string $name): string => '/' . $name));

        return $twig->render($template, $context + [
            'tab' => '',
            'player' => $this->player,
            'players' => [$this->otherPlayer],
            'currentPlayer' => $this->player,
            'messages' => [$message],
            'message' => $message,
            'unreadMessages' => 0,
            'pagination' => ['currentPage' => 1, 'totalPages' => 1, 'totalMessages' => 1, 'totalReports' => 1],
            'tabs' => ['info' => 'Account Info', 'army' => 'Army'],
            'items' => [$this->createMarketItem($this->otherPlayer)],
            'categories' => ['all' => 'All Reports'],
            'type' => 'all',
            'reports' => [$report],
            'battleSummary' => $battleSummary,
            'attackerWon' => false,
            'hasWon' => true,
            'lostUnits' => null,
            'profilePlayer' => $this->otherPlayer,
            'rankings' => [
                ['name' => self::INJECTION, 'federation' => self::INJECTION, 'regions' => 3, 'netWorth' => 1000],
            ],
            'sortColumn' => 'regions',
            'ascending' => false,
            'joinableWorlds' => [$this->otherPlayer->getWorld()],
            'user' => $user,
            'accountType' => 'Player',
            'canSurrender' => true,
            'isWorldFinished' => false,
            'isFederationGeneral' => false,
            'data' => [
                'army' => [['category' => 'Troops', 'units' => [['name' => self::INJECTION, 'amount' => 5]]]],
            ],
        ]);
    }

    private function createPlayer(int $id, World $world, ?Federation $federation): Player
    {
        $player = new Player();
        $player->setId($id);
        $player->setName(self::INJECTION);
        $player->setWorld($world);
        $player->setTimestampJoined(1_800_000_000);
        $player->setNetWorth(1000);
        $player->setFederation($federation);

        return $player;
    }

    private function createMarketItem(Player $owner): MarketItem
    {
        $item = new MarketItem();
        $item->setId(1);
        $item->setPlayer($owner);
        $item->setGameResource(self::INJECTION);
        $item->setType(MarketItem::TYPE_SELL);
        $item->setAmount(1000);
        $item->setPrice(250);

        return $item;
    }
}
