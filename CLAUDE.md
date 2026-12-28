# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Ultimate Warfare is a browser-based multiplayer strategy game built with **Symfony 8.0** and **PHP 8.5**. Players compete through resource management, construction, research, fleet operations, and battles.

## Common Commands

```bash
# Dependencies
composer install

# Cache
bin/console cache:clear

# Queue worker: keeps completing due construction/research (production: systemd unit
# in config/systemd/ultimatewarfare-worker.service); --once for a single pass
bin/console game:queue:work
bin/console game:queue:work --once

# Privacy cleanup: deletes personal data past its retention period (run daily from cron)
bin/console game:privacy:cleanup

# Tests
vendor/bin/phpunit
vendor/bin/phpunit tests/Util/DistanceCalculatorTest.php  # Single test file

# Code quality (run before committing)
vendor/bin/phpcs                          # PSR-12 style check
vendor/bin/phpstan analyse               # Static analysis (level 10)
```

## Architecture

### Layers

- **Controllers** (`src/Controller/`) — HTTP handlers split into `Admin/`, `Game/`, `Forum/`, `Site/`
- **Services** (`src/Service/`) — All business logic lives here
- **Entities** (`src/Entity/`) — Doctrine ORM entities; mappings are in XML (`config/doctrine/`)
- **Repositories** (`src/Repository/`) — Data access with custom query methods
- **Commands** (`src/Command/`) — CLI commands for the queue worker and maintenance

### Key Services

- **PlayerStateUpdaterService** — Brings a player's stored state up to a moment (`updateStateForPlayer()`): completes queued construction and research at their completion time, grows the population (or starves the player) at every population tick and accrues income/upkeep per interval; run by the queue worker for all players with due items, growing population or starvation, and at the start of every state-changing request for the current player
- **BattleEngine** — Multi-phase combat simulation, casualty calculation, battle report generation
- **FleetActionService / RegionActionService** — High-level fleet operations (send, recall, attack, pillage)
- **OperationService** — Covert ops (spying, sabotage, conversion) with success probability
- **WorldGeneratorService** — Procedural world/region creation

### Game Systems

- **Construction queue**: Buildings/research have (indexed) completion timestamps; the `game:queue:work` worker resolves them within seconds. GET requests never update player state; the client reloads data a few seconds after a completion (`ResourceTicker.completionDelaySeconds`)
- **Population**: each House holds 500 people in its region; population grows by 1 per House every 6-minute tick (`PopulationUpdaterService`, ticks on the Unix epoch) and every 15 people add 1 cash/hour to income. Troops, aircraft and ships are crewed by people: training one takes `GameUnit::getPopulation()` people from the region it is trained in when it is queued (not returned on cancel), so army growth is limited by Houses. On the same tick a player at 0 food with a food deficit starves instead (`StarvationUpdaterService`): regions lose 3.5% population per tick (30% per hour); units are not affected. Ticking keeps the income rate constant between ticks, so accrual stays exact. Regions start at 0 population and are reset to 0 when they lose their owner
- **Morale**: the units of a region share one morale (0-100), as do the units of a `Fleet` (`MoraleUpdaterService`). Units fight at `0.5 + 0.5 × morale/100` of their attack/defense power; leveled buildings have no morale. An attacking fleet loses 10 per battle, up to 40 for its share of crew lost and 10 more on defeat; defending regions (and regions that sent reinforcements) only lose up to 30 for their share of crew lost. A region's morale is a checkpoint (`moraleTimestamp`) that recovers 4 per hour; read it with `project()`. A fleet takes its region's morale and doesn't recover; joining a region averages both by crew (`GameUnit::getPopulation()`), a conquered region takes the fleet's morale
- **Battles**: `BattleEngine` runs the air, sea and ground `BattlePhase`s; unit groups fire in speed tiers (every unit attacks and defends at the same speed, so neither side fires first in a mirror match; in the ground phase the long range units, Artillery and bombers, fire first, at speed 140, with less power per cash to make up for it; the other troops and Fighters share speed 110 and surface ships speed 160, because firing first decides most fights: balance pricier units with a small advantage in power and health per cash instead) each phase is a single round, and the attacker wins when the defender has no defence power left after the last phase: the ground phase, or on water the sea phase (a lost battle's report names what still held). A volley (also flak and mine detonations) is split between the target groups by health pool (`BattlePhase::getHealthPool()`), so every group loses the same share, except that in the air phase and against the anti-air of ships escorted bombers count for only a quarter of their health pool, so the fire they avoid hits the escorts instead (`BattlePhase::getVolleyHealthPool()`); only units and buildings with attack or defence in the phase are targets, so buildings without defence (and the Bunker, which has none and can't hold a region on its own) are never fired at. The defence power of Mine Fields and Sea Mines (their detonation and their share in holding a region) scales with their remaining health. Ground units defend at about 1.25× their attack, so attacking takes superiority. In the ground phase the ground power of aircraft, and their health pool when a volley is split, is scaled by their side's air superiority: the defender's share is the air defence of the defending aircraft and Anti Aircraft Gun against the air attack of the attacking aircraft that survived the air phase, the attacker has the rest. The Anti Aircraft Gun fires flak before the air phase's speed tiers with `AntiAircraftGun::getAirPower()` (air defence × level × (level + 3) / 4; it beats the same cash in Fighters against Bombers, but not against Fighters); aircraft can't hit it, only the ground phase can destroy it. Ships take no part in the air phase: in the sea phase ships fight first, then the defending ships still afloat fire their air defence, with the Radar Station bonus, at the attacking aircraft (`Sea::fireAntiAir()`), and then the aircraft left attack. Fighters (light power) and the defender's Patrol Boats, Destroyers and Cruisers in port also fight in the ground phase, but take double damage there (`Ground::EASY_TARGET_DAMAGE_FACTOR`), so they can't be used to soak up fire. The Defensive Network research reduces damage in the ground phase only. Artillery bombard the Bunker first, before the Mine Field detonates, and fire only the power they did not spend on it. When a region is captured, each surviving aircraft group retreats to the defender's nearest land region with an Airfield within its `BattleStats::getMaxTravelDistance()` (highest level on a tie), or without one to a neighbouring land region (`BattleUpdaterService::findAircraftRetreats()`); fleets themselves have no range limit
- **Operations**: range is in hex steps (`HexGrid::distance()`); resolve it with `OperationRegistry::getMaxDistance()`: the max travel distance of the operation's unit, or the operation's own `maxDistance` for operations without a unit (Spy, Advanced Spy). `OperationService` enforces it when an operation is executed, at the region's morale minus 10
- **Operation success chance**: `Operation::calculateSuccessChance()`; every operation configures its own `difficulty` (the chance to fail at level 1 of its success research), the attacker's research that raises the chance and the target's research that lowers it; the operation dialog shows it without the target's Counter Espionage or Defensive Network, so their level isn't revealed. The target of a spy operation is only notified of a failed attempt
- **Submarine Attack**: always damages every ship type in the region (up to 30%); its success chance is the chance to stay undetected. Detected submarines deal half damage and lose up to 30%, depending on the relative strength of both fleets (`SubmarineAttack`)
- **Bomber Attack / Strategic Bomber Attack** (both `BomberAttack`): damage the health of special buildings, the toughest first, up to 20% of the levels of each; a building loses a level for every level of health it is short, so damage adds up until it is repaired. The success chance is the chance to avoid interception (half damage, double losses); the Anti Aircraft Gun and Fighters, with the Radar Station bonus, always shoot down up to 30% of the aircraft
- **Sniper Team** (`SniperAttack`): kills up to 30% of the Soldiers, Snipers and Mine Sweepers, less for troops sheltered in the Bunker. The success chance is the chance to stay undetected; detected snipers kill half as many and lose up to 30%, depending on the enemy Soldiers and Snipers (a Sniper counts as 3)
- **Artillery Bombardment / Naval Bombardment** (both `Bombardment`): always hit and never hidden. Destroy up to 20% of the ground troops (less if sheltered in the Bunker); a quarter of the firepower damages the Bunker, Anti Aircraft Gun and Mine Field, in that order. Enemy Artillery fires back: up to 30% of the guns are lost. Ships can only bombard coastal land regions
- **Fleet travel**: Fleets are entities in transit. `FleetRouteService` finds the route (BFS over `HexGrid`): ground troops march through the player's own connected land regions and only attack a region next to them, ships sail through own water and open sea (a land region is only entered or left over water), aircraft fly in a straight line. The route is stored as `Fleet::path`; travel time is 200 seconds per step at base speed
- **Water regions**: can't be bought. Naval-only fleets sail to open sea next to an owned region and claim it on arrival ("Occupy" = `FleetActionService::reinforce()`); a recall claims a released origin again. `WaterRegionUpdaterService` releases a water region once it has no units, Sea Mine or Sea Mine construction left: right away when units leave or a defence is lost, otherwise (e.g. operations) via a sweep in every `game:queue:work` pass. Only Sea Mines can be built on water. Coastal regions are land regions sharing a border with a water region (`WorldRegion::isCoastal()`); Harbors need one, Sea Mines need a coastal or water region, ships attack from and to water or coastal regions. Aircraft can attack a water region of another player (`SeaBattleStats` attack; only the anti-air of ships hits them in the sea phase). Battles on water have no ground phase: the attacker only wins by destroying all ships and Sea Mines by the end of the sea phase. A win without surviving ships releases the region instead of occupying it (`BattleUpdaterService::canOccupy()`)
- **Radar**: a Radar Station reveals every region within a radius equal to its level (`RadarService::getCoverage()`) and detects enemy fleets (other players, not federation members) whose route crosses that area; the map draws them as red dotted lines with an ETA, without units or owner
- **World map v2**: Interactive map in `public/js/world/` and `templates/v2/`; active development area. Panels that display server data (federation, messages, market, reports and battle reports, profiles, rankings, worlds, statistics) are rendered by Twig (`templates/v2/game/world/`) and loaded with `createPanel()` from `public/js/world/panel.js`: a fragment fills the modal's slots (`<div data-slot="tabs">`, `content`, ...) and buttons are handled by their `data-action`; prefer this over building HTML in JS. POST actions stay JSON; the attack result returns its battle report rendered by the same Twig partial as `reportHtml`
- **Request transaction**: `PlayerRequestSubscriber` runs every state-changing (non-GET) player request in one DB transaction holding a row lock on the current player; it commits for responses < 400 and rolls back otherwise. Game actions must therefore be POST routes and report failures with a 4xx status (a failed action that returns 200 or a redirect commits whatever it changed before failing). Check permissions before binding a Symfony form to a stored entity (e.g. `PostActionService::ensureCanEdit()`): binding changes the entity, and a redirect commits it. An action that also changes another player must call `PlayerStateUpdaterService::updateStateForPlayer()` on them first; shared rows (market orders, fleets, regions, federations) are locked with `EntityLockRepository::lockForUpdate()`
- **Security**: `SecuritySubscriber` adds the security headers (no framing, nosniff, Referrer-Policy) and rejects state-changing `/game/api` requests without `X-Requested-With: XMLHttpRequest` (CSRF protection); the `fetch()` wrapper in `public/js/world/api-fetch.js` adds it, so call the API with `fetch()` on pages that load that file. HTML form POSTs check a per-action CSRF token instead (`csrf_token('admin_user_ban_' ~ user.id)` + `isCsrfTokenValid()`). Logins are throttled (`login_throttling` in `security.yaml`); other limits (message sending, password change attempts) are `framework.rate_limiter` limiters, injected as `RateLimiterFactoryInterface $<name>Limiter`. Logout links use `logout_path('main')`, which adds the CSRF token. Show an exception to the user only through `BaseController::getErrorMessage()`: it passes on the message of a plain `RuntimeException`/`InvalidArgumentException` (game rules) and logs anything else behind a generic message, so never return `$e->getMessage()` directly. The registration form must not reveal whether an email address has an account (an existing address gets a mail, `MailService::sendRegistrationAttemptMail()`). In JS, build HTML only with the ``html`...` `` tagged template from `public/js/html.js` (escapes every `${value}`; load the file first on every page), never by concatenating strings, or set `textContent`. Player and federation names follow one rule, `NameValidator` (letters a-z/A-Z, digits, `_` and `-`; the server check, and through the `name_pattern()`/`name_rule()` Twig functions the inputs' `pattern` and help text): change it only there
- **IP log / privacy**: `UserActivityUpdaterService` (called from `UserSubscriber`) records each user's IP timeline in `UserIpLog` (one row per continuous stretch on one IP; new row on IP change or after 30 minutes idle) and throttles `User::lastSeenAt` writes; the admin user page lists accounts that shared an IP, and `MultiAccountDetectionService` (admin "Multi accounts" page) lists user pairs with overlapping or adjacent (within 30 minutes) sessions on the same IP; admins review, nothing is banned automatically. `game:privacy:cleanup` deletes IP log rows after 3 months and unverified accounts after 30 days. Keep retention periods in sync with the privacy policy. Account deletion (`UserActionService::deleteUser()`, `/game/account/delete`, linked from the profile Your Data tab, and from the admin user page; not for banned users, whose data is kept for multi-account detection) removes all players like a surrender, the unban request, IP log and user; forum topics/posts are kept with a null author ("[deleted user]"). "Download my data" in the profile Your Data tab (`/game/api/profile/export-data`, not for banned users) returns `UserDataExportService::export()` as JSON (account and IP log); add new personal data about the user there
- **Income accrual**: Resources are stored as a checkpoint (`timestampUpdate`) plus the income/upkeep rate; `ResourceAccrualCalculator` accrues exactly. Recalculate the rate with `IncomeUpdaterService` after any change to units, regions or research; read current values for display with `project()` / the `player_resources()` Twig function

### Database

Doctrine ORM with XML mapping files in `config/doctrine/`. All entity relationships are defined there, not via PHP annotations.

### Code Standards

All PHP files use `declare(strict_types=1)`. PHPStan runs at level 10 with Symfony and Doctrine extensions. Methods and properties that override a parent or implement an interface must carry `#[\Override]` (enforced by PHPStan's `checkMissingOverrideMethodAttribute`). HTTP status codes are written as `Response::HTTP_*` constants (`Response::HTTP_BAD_REQUEST`), never as numbers. New code must pass both `phpcs` (PSR-12) and `phpstan` before merging.

Tests run on PHPUnit 13 (`phpunit/phpunit`, config in `phpunit.dist.xml`): use `self::createStub()` for test doubles without expectations and `createMock()` only when the test calls `expects()` on it; PHPUnit reports mocks without expectations as notices.

### Environment

Key `.env` variables: `DATABASE_URL`, `MAILER_DSN`, `RECAPTCHA_PUBLIC_KEY`/`RECAPTCHA_PRIVATE_KEY`, and game override flags (`GAME_OVERRIDE_CONSTRUCTION_SECONDS=1` for instant builds in development).
