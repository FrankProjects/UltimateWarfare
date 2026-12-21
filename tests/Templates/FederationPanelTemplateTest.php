<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Templates;

use FrankProjects\UltimateWarfare\Entity\Federation;
use FrankProjects\UltimateWarfare\Entity\FederationApplication;
use FrankProjects\UltimateWarfare\Entity\FederationNews;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\Player\Resources;
use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Twig\NameValidatorExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Renders every view of the federation panel with names and texts that try to inject HTML: Twig must escape them
 */
class FederationPanelTemplateTest extends TestCase
{
    private const string INJECTION = '<script>alert(1)</script>" onmouseover="alert(2)';

    /**
     * @return array<string, array{string}>
     */
    public static function viewProvider(): array
    {
        return [
            'federations' => ['federations'],
            'show' => ['show'],
            'create' => ['create'],
            'overview' => ['overview'],
            'news' => ['news'],
            'bank' => ['bank'],
            'aid' => ['aid'],
            'settings' => ['settings'],
            'applications' => ['applications'],
            'error' => ['error'],
            'disabled' => ['disabled'],
        ];
    }

    #[DataProvider('viewProvider')]
    public function testUserTextIsEscaped(string $view): void
    {
        $html = $this->render($view);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('" onmouseover="', $html);
        self::assertStringNotContainsString('onmouseover="alert', $html);
    }

    public function testUserTextIsShown(): void
    {
        $html = $this->render('applications');

        self::assertStringContainsString(
            '&lt;script&gt;alert(1)&lt;/script&gt;&quot; onmouseover=&quot;alert(2)',
            $html
        );
    }

    public function testGeneralCanKickOthersButNotThemselves(): void
    {
        $html = $this->render('overview');

        self::assertSame(1, substr_count($html, 'data-action="kick"'));
        self::assertStringContainsString('data-action="kick" data-id="2"', $html);
        self::assertStringNotContainsString('data-action="leave"', $html);
    }

    public function testRecruitCanLeaveButNotKickOrWithdraw(): void
    {
        $html = $this->render('overview', Player::FEDERATION_HIERARCHY_RECRUIT, isGeneral: false);
        self::assertStringContainsString('data-action="leave"', $html);
        self::assertStringNotContainsString('data-action="kick"', $html);

        $bank = $this->render('bank', Player::FEDERATION_HIERARCHY_RECRUIT, isGeneral: false);
        self::assertStringNotContainsString('data-mode="withdraw"', $bank);
    }

    public function testCaptainCanWithdraw(): void
    {
        $html = $this->render('bank', Player::FEDERATION_HIERARCHY_CAPTAIN, isGeneral: false);

        self::assertStringContainsString('data-mode="withdraw"', $html);
    }

    public function testApplicationBadgeIsShownOnTheApplicationsTab(): void
    {
        $html = $this->render('overview');

        self::assertMatchesRegularExpression(
            '#data-tab="applications">Applications<span class="build-tab-badge">1</span>#',
            $html
        );
    }

    private function render(
        string $view,
        int $hierarchy = Player::FEDERATION_HIERARCHY_GENERAL,
        bool $isGeneral = true
    ): string {
        $world = new World();
        $world->setFederation(true);

        $federation = new Federation();
        $federation->setId(1);
        $federation->setName(self::INJECTION);
        $federation->setLeaderMessage(self::INJECTION);
        $federation->setWorld($world);

        $player = $this->createMember(1, $federation, $hierarchy);
        $otherMember = $this->createMember(2, $federation, Player::FEDERATION_HIERARCHY_RECRUIT);

        $news = new FederationNews();
        $news->setId(1);
        $news->setTimestamp(1_800_000_000);
        $news->setNews(self::INJECTION);

        $application = new FederationApplication();
        $application->setId(1);
        $application->setPlayer($otherMember);
        $application->setFederation($federation);
        $application->setApplication(self::INJECTION);
        $federation->getFederationApplications()->add($application);

        $twig = new Environment(new FilesystemLoader(__DIR__ . '/../../templates'), ['strict_variables' => true]);
        $twig->addExtension(new NameValidatorExtension());

        return $twig->render('v2/game/world/federation/panel.html.twig', [
            'player' => $player,
            // The federations list and the create tab are for players without a federation
            'federation' => in_array($view, ['federations', 'create'], true) ? null : $federation,
            'isGeneral' => $isGeneral,
            'tabs' => ['overview' => 'Overview', 'applications' => 'Applications'],
            'tab' => 'overview',
            'view' => $view,
            'applicationCount' => 1,
            'rankNames' => Player::FEDERATION_HIERARCHY_NAMES,
            'federations' => [$federation],
            'shownFederation' => $federation,
            'news' => [$news],
            'resources' => new Resources(),
            'applications' => $federation->getFederationApplications(),
            'message' => self::INJECTION,
        ]);
    }

    private function createMember(int $id, Federation $federation, int $hierarchy): Player
    {
        $member = new Player();
        $member->setId($id);
        $member->setName(self::INJECTION);
        $member->setFederation($federation);
        $member->setFederationHierarchy($hierarchy);
        $federation->getPlayers()->add($member);

        return $member;
    }
}
