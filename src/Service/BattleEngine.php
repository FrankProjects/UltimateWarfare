<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Service;

use FrankProjects\UltimateWarfare\Entity\AttackCooldown;
use FrankProjects\UltimateWarfare\Entity\BattleSummary;
use FrankProjects\UltimateWarfare\Entity\Enum\GameUnitCategory;
use FrankProjects\UltimateWarfare\Entity\Fleet;
use FrankProjects\UltimateWarfare\Entity\FleetUnit;
use FrankProjects\UltimateWarfare\Entity\Player;
use FrankProjects\UltimateWarfare\Entity\WorldRegion;
use FrankProjects\UltimateWarfare\Entity\WorldRegionLeveledUnit;
use FrankProjects\UltimateWarfare\Entity\WorldRegionStackableUnit;
use FrankProjects\UltimateWarfare\Repository\AttackCooldownRepository;
use FrankProjects\UltimateWarfare\Repository\BattleSummaryRepository;
use FrankProjects\UltimateWarfare\Repository\EntityLockRepository;
use FrankProjects\UltimateWarfare\Repository\GameUnitRegistry;
use FrankProjects\UltimateWarfare\Service\BattleEngine\AircraftRetreat;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattleLossCalculator;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattlePhase;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattleReinforcementService;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattleReportCreator;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattleResult;
use FrankProjects\UltimateWarfare\Service\BattleEngine\BattleUpdaterService;
use FrankProjects\UltimateWarfare\Service\BattleEngine\Reinforcement;
use RuntimeException;

final class BattleEngine
{
    private const int ATTACK_COOLDOWN_SECONDS = 600;

    private BattleUpdaterService $battleUpdaterService;
    private BattleReportCreator $battleReportCreator;
    private NetWorthUpdaterService $netWorthUpdaterService;
    private IncomeUpdaterService $incomeUpdaterService;
    private GameUnitRegistry $gameUnitRegistry;
    private BattleSummaryRepository $battleSummaryRepository;
    private PlayerStateUpdaterService $playerStateUpdaterService;
    private EntityLockRepository $entityLockRepository;
    private BattleReinforcementService $battleReinforcementService;
    private MoraleUpdaterService $moraleUpdaterService;
    private AttackCooldownRepository $attackCooldownRepository;

    public function __construct(
        BattleUpdaterService $battleUpdaterService,
        BattleReportCreator $battleReportCreator,
        NetWorthUpdaterService $netWorthUpdaterService,
        IncomeUpdaterService $incomeUpdaterService,
        GameUnitRegistry $gameUnitRegistry,
        BattleSummaryRepository $battleSummaryRepository,
        PlayerStateUpdaterService $playerStateUpdaterService,
        EntityLockRepository $entityLockRepository,
        BattleReinforcementService $battleReinforcementService,
        MoraleUpdaterService $moraleUpdaterService,
        AttackCooldownRepository $attackCooldownRepository
    ) {
        $this->battleUpdaterService = $battleUpdaterService;
        $this->battleReportCreator = $battleReportCreator;
        $this->netWorthUpdaterService = $netWorthUpdaterService;
        $this->incomeUpdaterService = $incomeUpdaterService;
        $this->gameUnitRegistry = $gameUnitRegistry;
        $this->battleSummaryRepository = $battleSummaryRepository;
        $this->playerStateUpdaterService = $playerStateUpdaterService;
        $this->entityLockRepository = $entityLockRepository;
        $this->battleReinforcementService = $battleReinforcementService;
        $this->moraleUpdaterService = $moraleUpdaterService;
        $this->attackCooldownRepository = $attackCooldownRepository;
    }

    /**
     * Neighbouring regions of the defender send reinforcements through their Train Station, Airfield and Harbor.
     * The battle result includes the units each side lost.
     *
     * @param Fleet $fleet
     * @return BattleResult
     */
    public function battle(Fleet $fleet): BattleResult
    {
        // The attacker is locked for the whole request; settle and lock the defender as well
        $defendingPlayer = $fleet->getTargetWorldRegion()->getPlayer();
        if ($defendingPlayer !== null) {
            $this->playerStateUpdaterService->updateStateForPlayer($defendingPlayer, time());
        }

        // A concurrent request may have used this fleet, or taken the region after we locked its owner
        if (!$this->entityLockRepository->lockForUpdate($fleet)) {
            throw new RuntimeException('Fleet does not exist!');
        }
        $targetWorldRegion = $fleet->getTargetWorldRegion();
        if (
            !$this->entityLockRepository->lockForUpdate($targetWorldRegion)
            || $targetWorldRegion->getPlayer() !== $defendingPlayer
        ) {
            throw new RuntimeException('The target region changed owner, please try again.');
        }

        $this->ensureCanAttack($fleet);

        $now = time();
        $attackerGameUnits = $fleet->getFleetUnits()->toArray();
        $regionDefenderGameUnits = $targetWorldRegion->getWorldRegionStackableUnits()->toArray();
        // Defenders are both stackable units and leveled buildings present in the region.
        $defenderGameUnits = array_merge(
            $regionDefenderGameUnits,
            $targetWorldRegion->getWorldRegionLeveledUnits()->toArray()
        );
        $defenderDamageMultiplier = $this->getDefenderDamageMultiplier(
            $fleet->getTargetWorldRegion()->getPlayer()
        );

        $reinforcements = $defendingPlayer !== null
            ? $this->battleReinforcementService->gatherReinforcements($targetWorldRegion, $defendingPlayer)
            : [];
        $reinforcementGameUnits = array_map(
            fn (Reinforcement $reinforcement): WorldRegionStackableUnit => $reinforcement->getBattleUnit(),
            $reinforcements
        );
        $defenderGameUnits = [...$defenderGameUnits, ...$reinforcementGameUnits];

        $battleLossCalculator = new BattleLossCalculator(
            $attackerGameUnits,
            $defenderGameUnits,
            $reinforcementGameUnits
        );

        // Battle phases change the amounts in place, so count the crews before they start
        $attackerStartCrew = $this->moraleUpdaterService->getCrew($attackerGameUnits);
        $regionDefenderStartCrew = $this->moraleUpdaterService->getCrew($regionDefenderGameUnits);
        $strengthMultipliers = $this->getStrengthMultipliers(
            $fleet,
            $attackerGameUnits,
            $regionDefenderGameUnits,
            $reinforcements,
            $now
        );

        $battlePhaseResults = [];
        foreach ($this->getBattlePhases($targetWorldRegion) as $battlePhaseName) {
            $battlePhase = BattlePhase::factory(
                $battlePhaseName,
                $attackerGameUnits,
                $defenderGameUnits,
                $this->gameUnitRegistry,
                $battlePhaseName === BattlePhase::GROUND_PHASE ? $defenderDamageMultiplier : 1.0,
                $strengthMultipliers
            );
            $battlePhase->startBattlePhase();

            $attackerGameUnits = $battlePhase->getAttackerGameUnits();
            $defenderGameUnits = $battlePhase->getDefenderGameUnits();

            $battlePhaseResults[] = $battlePhase;
        }

        $battleResults = new BattleResult(
            $battlePhaseResults,
            [
                ...$this->getMoraleBattleLog($fleet, $regionDefenderGameUnits, $now),
                ...$this->battleReinforcementService->getBattleLog($reinforcements),
                ...$this->getReinforcementMoraleBattleLog($reinforcements, $now),
            ]
        );
        $survivingRegionDefenders = array_filter(
            $regionDefenderGameUnits,
            fn (WorldRegionStackableUnit $stackableUnit): bool => in_array($stackableUnit, $defenderGameUnits, true)
        );

        // Surviving aircraft of a captured region retreat before the region changes owner
        $aircraftRetreats = [];
        if ($battleResults->hasWon()) {
            $aircraftRetreats = $this->battleUpdaterService->findAircraftRetreats(
                $targetWorldRegion,
                $survivingRegionDefenders,
                $now
            );
            $battleResults->addAftermathLog(
                $this->getAircraftRetreatBattleLog($survivingRegionDefenders, $aircraftRetreats)
            );
            if (!$this->battleUpdaterService->canOccupy($targetWorldRegion, $attackerGameUnits)) {
                $battleResults->addAftermathLog(
                    ['The attacker has no ships to occupy the region: it is open sea again']
                );
            }
        } else {
            $battleResults->addAftermathLog($this->getDefeatBattleLog($battleResults));
            $this->startAttackCooldown($fleet, $now + self::ATTACK_COOLDOWN_SECONDS);
        }
        $retreatedGameUnits = array_merge(
            [],
            ...array_map(fn (AircraftRetreat $retreat): array => $retreat->getGameUnits(), $aircraftRetreats)
        );

        $battleResults->setLostUnits(
            $battleLossCalculator->calculate(
                $attackerGameUnits,
                $defenderGameUnits,
                $battleResults->hasWon(),
                $retreatedGameUnits
            )
        );

        // Before processing the results, as the surviving attackers take their morale into the region they join
        $this->moraleUpdaterService->applyAttackerLoss(
            $fleet,
            $attackerStartCrew,
            $attackerStartCrew - $this->moraleUpdaterService->getCrew($attackerGameUnits),
            $battleResults->hasWon()
        );
        if (!$battleResults->hasWon()) {
            $this->moraleUpdaterService->applyDefenderLoss(
                $targetWorldRegion,
                $regionDefenderStartCrew,
                $regionDefenderStartCrew - $this->moraleUpdaterService->getCrew($survivingRegionDefenders),
                $now
            );
        }
        $this->applyReinforcementMoraleLoss($reinforcements, $defenderGameUnits, $now);

        $this->processResults(
            $battleResults,
            $fleet,
            $attackerGameUnits,
            $defenderGameUnits,
            $reinforcements,
            $aircraftRetreats
        );

        return $battleResults;
    }

    /**
     * E.g. "Defending aircraft retreat to region 12, 7: 222 Fighters, 75 Bombers" and
     * "Defending aircraft have nowhere to retreat within range and are lost: 4 Strategic Bombers"
     *
     * @param WorldRegionStackableUnit[] $survivingRegionDefenders
     * @param AircraftRetreat[] $aircraftRetreats
     *
     * @return array<string>
     */
    private function getAircraftRetreatBattleLog(array $survivingRegionDefenders, array $aircraftRetreats): array
    {
        $battleLog = [];
        $retreated = [];
        foreach ($aircraftRetreats as $aircraftRetreat) {
            $units = [];
            foreach ($aircraftRetreat->getGameUnits() as $stackableUnit) {
                $units[] = $this->getUnitsName($stackableUnit);
                $retreated[] = $stackableUnit;
            }

            $regionName = $aircraftRetreat->getWorldRegion()->getRegionName();
            $battleLog[] = "Defending aircraft retreat to region {$regionName}: " . implode(', ', $units);
        }

        $lost = [];
        foreach ($survivingRegionDefenders as $stackableUnit) {
            $gameUnit = $this->gameUnitRegistry->find($stackableUnit->getGameUnit());
            if (
                $gameUnit->getGameUnitCategory() === GameUnitCategory::AIR_UNITS
                && $stackableUnit->getAmount() > 0
                && !in_array($stackableUnit, $retreated, true)
            ) {
                $lost[] = $this->getUnitsName($stackableUnit);
            }
        }
        if ($lost !== []) {
            $battleLog[] = 'Defending aircraft have nowhere to retreat within range and are lost: '
                . implode(', ', $lost);
        }

        return $battleLog;
    }

    private function getUnitsName(WorldRegionStackableUnit $stackableUnit): string
    {
        $gameUnit = $this->gameUnitRegistry->find($stackableUnit->getGameUnit());
        $amount = $stackableUnit->getAmount();

        return $amount . ' ' . ($amount === 1 ? $gameUnit->getName() : $gameUnit->getNameMulti());
    }

    /**
     * Each unit group fights with the morale of the fleet or region it belongs to; reinforcements with that of
     * the region they come from
     *
     * @param FleetUnit[] $attackerGameUnits
     * @param WorldRegionStackableUnit[] $regionDefenderGameUnits
     * @param Reinforcement[] $reinforcements
     *
     * @return array<int, float> Keyed by object id
     */
    private function getStrengthMultipliers(
        Fleet $fleet,
        array $attackerGameUnits,
        array $regionDefenderGameUnits,
        array $reinforcements,
        int $now
    ): array {
        $strengthMultipliers = [];
        $attackerMultiplier = $this->moraleUpdaterService->getStrengthMultiplier($fleet->getMorale());
        foreach ($attackerGameUnits as $fleetUnit) {
            $strengthMultipliers[spl_object_id($fleetUnit)] = $attackerMultiplier;
        }

        $defenderMultiplier = $this->moraleUpdaterService->getStrengthMultiplier(
            $this->moraleUpdaterService->project($fleet->getTargetWorldRegion(), $now)
        );
        foreach ($regionDefenderGameUnits as $stackableUnit) {
            $strengthMultipliers[spl_object_id($stackableUnit)] = $defenderMultiplier;
        }

        foreach ($reinforcements as $reinforcement) {
            $strengthMultipliers[spl_object_id($reinforcement->getBattleUnit())] =
                $this->moraleUpdaterService->getStrengthMultiplier(
                    $this->moraleUpdaterService->project($reinforcement->getSourceUnit()->getWorldRegion(), $now)
                );
        }

        return $strengthMultipliers;
    }

    /**
     * E.g. "Attacking units fight at 72% morale (86% strength)"
     *
     * @param WorldRegionStackableUnit[] $regionDefenderGameUnits
     *
     * @return array<string>
     */
    private function getMoraleBattleLog(Fleet $fleet, array $regionDefenderGameUnits, int $now): array
    {
        $battleLog = [$this->getMoraleLogLine('Attacking units', $fleet->getMorale())];
        if ($regionDefenderGameUnits !== []) {
            $battleLog[] = $this->getMoraleLogLine(
                'Defending units',
                $this->moraleUpdaterService->project($fleet->getTargetWorldRegion(), $now)
            );
        }

        return $battleLog;
    }

    /**
     * One line per region that sent reinforcements
     *
     * @param Reinforcement[] $reinforcements
     *
     * @return array<string>
     */
    private function getReinforcementMoraleBattleLog(array $reinforcements, int $now): array
    {
        $battleLog = [];
        foreach ($reinforcements as $reinforcement) {
            $worldRegion = $reinforcement->getSourceUnit()->getWorldRegion();
            $battleLog[spl_object_id($worldRegion)] = $this->getMoraleLogLine(
                "Reinforcements from region {$worldRegion->getRegionName()}",
                $this->moraleUpdaterService->project($worldRegion, $now)
            );
        }

        return array_values($battleLog);
    }

    private function getMoraleLogLine(string $units, int $morale): string
    {
        $strength = (int) round($this->moraleUpdaterService->getStrengthMultiplier($morale) * 100);

        return "{$units} fight at {$morale}% morale ({$strength}% strength)";
    }

    /**
     * Regions that sent reinforcements lose morale for the share of the units they sent that died
     *
     * @param Reinforcement[] $reinforcements
     * @param array<WorldRegionStackableUnit|WorldRegionLeveledUnit> $survivingDefenderGameUnits
     */
    private function applyReinforcementMoraleLoss(
        array $reinforcements,
        array $survivingDefenderGameUnits,
        int $now
    ): void {
        $crews = [];
        foreach ($reinforcements as $reinforcement) {
            $battleUnit = $reinforcement->getBattleUnit();
            $worldRegion = $reinforcement->getSourceUnit()->getWorldRegion();
            $surviving = in_array($battleUnit, $survivingDefenderGameUnits, true) ? $battleUnit->getAmount() : 0;

            $key = spl_object_id($worldRegion);
            $crews[$key]['region'] = $worldRegion;
            $crews[$key]['start'] = ($crews[$key]['start'] ?? 0)
                + $this->moraleUpdaterService->getUnitCrew($battleUnit->getGameUnit(), $reinforcement->getAmount());
            $crews[$key]['lost'] = ($crews[$key]['lost'] ?? 0)
                + $this->moraleUpdaterService->getUnitCrew(
                    $battleUnit->getGameUnit(),
                    $reinforcement->getAmount() - $surviving
                );
        }

        foreach ($crews as $crew) {
            $this->moraleUpdaterService->applyDefenderLoss($crew['region'], $crew['start'], $crew['lost'], $now);
        }
    }

    /**
     * A water region has no ground to fight on: the battle is decided by the sea phase
     *
     * @return array<int, string>
     */
    private function getBattlePhases(WorldRegion $targetWorldRegion): array
    {
        if ($targetWorldRegion->isWater()) {
            return [
                BattlePhase::AIR_PHASE,
                BattlePhase::SEA_PHASE
            ];
        }

        return [
            BattlePhase::AIR_PHASE,
            BattlePhase::SEA_PHASE,
            BattlePhase::GROUND_PHASE
        ];
    }

    /**
     * Why the attacker did not take the region
     *
     * @return array<string>
     */
    private function getDefeatBattleLog(BattleResult $battleResult): array
    {
        $battlePhase = array_last($battleResult->getBattlePhases());
        if ($battlePhase instanceof BattlePhase === false) {
            return [];
        }

        if ($battlePhase->getAttackPower() === 0) {
            return ['The attacker has no attack power left to take the region'];
        }

        return [
            "The defender holds the region with {$battlePhase->getDefensePower()} defense power left: "
            . implode(', ', $battlePhase->getDefendersWithPower()),
        ];
    }

    /**
     * The Defensive Network research of the defender only reduces damage in the ground phase
     */
    private function getDefenderDamageMultiplier(?Player $defender): float
    {
        if ($defender === null) {
            return 1.0;
        }

        $level = 0;
        foreach ($defender->getPlayerResearch() as $playerResearch) {
            if ($playerResearch->getActive() !== true) {
                continue;
            }
            if ($playerResearch->getResearchSlug() !== 'defensive-network') {
                continue;
            }
            if ($playerResearch->getLevel() > $level) {
                $level = $playerResearch->getLevel();
            }
        }

        return $level === 0 ? 1.0 : pow(0.9, $level);
    }

    private function ensureCanAttack(Fleet $fleet): void
    {
        if ($fleet->getTimestampArrive() > time()) {
            throw new RuntimeException("Fleet not arrived yet");
        }

        $targetPlayer = $fleet->getTargetWorldRegion()->getPlayer();
        if ($targetPlayer === null) {
            throw new RuntimeException("Target region has no owner");
        }

        if ($fleet->getPlayer()->getId() === $targetPlayer->getId()) {
            throw new RuntimeException("You can not attack yourself");
        }

        $this->ensureNoAttackCooldown($fleet);

        if ($targetPlayer->isLastRegionProtected()) {
            throw new RuntimeException("Target player has only 1 region left and played in the last 7 days");
        }

        if ($targetPlayer->getTimestampJoined() + 172800 > time()) {
            throw new RuntimeException("You can not attack this player in the first 48 hours");
        }

        if (
            $fleet->getTargetWorldRegion()->isWater()
            && $fleet->getWorldRegion()->getPlayer() !== $fleet->getPlayer()
            && $this->hasAircraft($fleet)
        ) {
            throw new RuntimeException(
                "Your aircraft can't attack at sea: they lost the region they have to fly back to"
            );
        }
    }

    /**
     * The cooldown belongs to the source and target region, so recalling and sending the units again doesn't
     * avoid it; fleets from other regions can still attack
     */
    private function ensureNoAttackCooldown(Fleet $fleet): void
    {
        $cooldown = $this->attackCooldownRepository->findByWorldRegions(
            $fleet->getWorldRegion(),
            $fleet->getTargetWorldRegion()
        );
        $remaining = ($cooldown?->getCooldownUntil() ?? 0) - time();
        if ($remaining > 0) {
            $minutes = intdiv($remaining, 60);
            $seconds = $remaining % 60;
            throw new RuntimeException("Fleet is regrouping after a lost battle. Ready in {$minutes}m {$seconds}s");
        }
    }

    private function startAttackCooldown(Fleet $fleet, int $cooldownUntil): void
    {
        $worldRegion = $fleet->getWorldRegion();
        $targetWorldRegion = $fleet->getTargetWorldRegion();
        $cooldown = $this->attackCooldownRepository->findByWorldRegions($worldRegion, $targetWorldRegion)
            ?? AttackCooldown::create($worldRegion, $targetWorldRegion, $cooldownUntil);
        $cooldown->setCooldownUntil($cooldownUntil);
        $this->attackCooldownRepository->save($cooldown);
    }

    private function hasAircraft(Fleet $fleet): bool
    {
        foreach ($fleet->getFleetUnits() as $fleetUnit) {
            $category = $this->gameUnitRegistry->find($fleetUnit->getGameUnit())->getGameUnitCategory();
            if ($category === GameUnitCategory::AIR_UNITS) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<FleetUnit> $attackerGameUnits
     * @param array<WorldRegionStackableUnit|WorldRegionLeveledUnit> $defenderGameUnits Including reinforcements
     * @param Reinforcement[] $reinforcements
     * @param AircraftRetreat[] $aircraftRetreats
     */
    private function processResults(
        BattleResult $battleResults,
        Fleet $fleet,
        array $attackerGameUnits,
        array $defenderGameUnits,
        array $reinforcements,
        array $aircraftRetreats
    ): void {
        $defendingPlayer = $fleet->getTargetWorldRegion()->getPlayer();
        if ($defendingPlayer === null) {
            throw new RuntimeException("Target region has no owner");
        }

        // Created before updating the battle outcome, as a won battle transfers the region to the attacker
        $battleSummary = BattleSummary::create(
            $fleet->getPlayer()->getWorld(),
            $fleet->getPlayer(),
            $defendingPlayer,
            $battleResults->getBattleLog(),
            $battleResults->hasWon(),
            time(),
            $battleResults->getLostUnits() ?? []
        );
        $this->battleSummaryRepository->save($battleSummary);

        if ($battleResults->hasWon()) {
            $this->battleUpdaterService->updateBattleWon($fleet, $attackerGameUnits, $aircraftRetreats);
            $this->battleReportCreator->createBattleWonReports($fleet, $battleSummary);
        } else {
            // Reinforcements only fought here; they must not be saved into the target region
            $reinforcementGameUnits = array_map(
                fn (Reinforcement $reinforcement): WorldRegionStackableUnit => $reinforcement->getBattleUnit(),
                $reinforcements
            );
            $regionDefenderGameUnits = array_filter(
                $defenderGameUnits,
                fn (WorldRegionStackableUnit|WorldRegionLeveledUnit $defenderGameUnit): bool
                    => !in_array($defenderGameUnit, $reinforcementGameUnits, true)
            );
            $this->battleUpdaterService->updateBattleLost($fleet, $attackerGameUnits, $regionDefenderGameUnits);
            $this->battleReportCreator->createBattleLostReports($fleet, $battleSummary);
        }

        $this->battleReinforcementService->applyLosses($reinforcements, $defenderGameUnits);

        $this->netWorthUpdaterService->updateNetWorthForPlayer($fleet->getPlayer());
        $this->netWorthUpdaterService->updateNetWorthForPlayer($defendingPlayer);

        $this->incomeUpdaterService->updateIncomeForPlayer($fleet->getPlayer());
        $this->incomeUpdaterService->updateIncomeForPlayer($defendingPlayer);
    }
}
