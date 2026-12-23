<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/
define('POINTS_WIN', 3);
define('POINTS_DRAW', 1);
define('POINTS_LOSS', 0);

/**
 * Updates data base after a match has completed.
 *
 * @author Ingo Hofmann
 */
class DataUpdateSimulatorObserver implements ISimulatorObserver {

        private $_websoccer;
        private $_db;

        private $_teamsWithSoonEndingContracts;

        private static function medicalContextFromSimulationPlayer(SimulationPlayer $player) {
                return array(
                        'mechanism' => (string) ($player->injuryMechanism ?? ''),
                        'body_zone' => (string) ($player->injuryBodyZone ?? ''),
                        'contact_type' => (string) ($player->injuryContactType ?? ''),
                        'impact_severity' => (int) ($player->injuryImpactSeverity ?? 0),
                        'treatment_cause' => (string) ($player->injuryTreatmentCause ?? ''),
                );
        }

        /**
         *
         * @param WebSoccer $websoccer application context
         * @param DbConnection $db DB connection
         */
        function __construct(WebSoccer $websoccer, DbConnection $db) {
                $this->_websoccer = $websoccer;
                $this->_db = $db;
                $this->_teamsWithSoonEndingContracts = array();
        }

        /**
         * @see ISimulatorObserver::onBeforeMatchStarts()
         */
        public function onBeforeMatchStarts(SimulationMatch $match) {
                // Zuschauer immer berechnen (Anzeige/Statistik); Einnahmen nur wenn konfiguriert (Freundschaftsspiele).
                $friendlyIncome = getConfig('sim_income_trough_friendly');
                $creditAndClubStats = (!$this->isFriendlyMatchType($match->type) || $friendlyIncome);
                SimulationAudienceCalculator::computeAndSaveAudience($this->_websoccer, $this->_db, $match, array(
                        'credit_revenue' => $creditAndClubStats,
                        'update_club_ticket_stats' => $creditAndClubStats,
                ));

                // update user ids
                $clubTable = 'verein';
                $updateColumns = array('home_user_id' => null, 'gast_user_id' => null);

                $result = $this->_db->querySelect('user_id', $clubTable, 'id = %d AND user_id > 0', $match->homeTeam->id);
                $homeUser = $result->fetch_array();
                $result->free();
                if ($homeUser) {
                        $updateColumns['home_user_id'] = $homeUser['user_id'];
                }

                $result = $this->_db->querySelect('user_id', $clubTable, 'id = %d AND user_id > 0', $match->guestTeam->id);
                $guestUser = $result->fetch_array();
                $result->free();
                if ($guestUser) {
                        $updateColumns['gast_user_id'] = $guestUser['user_id'];
                }

                if (count($updateColumns)) {
                        $this->_db->queryUpdate($updateColumns,'spiel',
                                        "id = %d AND berechnet = '0'", $match->id);
                }
        }

        /**
         * @see ISimulatorObserver::onMatchCompleted()
         */
        public function onMatchCompleted(SimulationMatch $match) {

                // players
                $isFriendlyMatch = $this->isFriendlyMatchType($match->type);

                if ($isFriendlyMatch) {
                        $this->updatePlayersOfFriendlymatch($match, $match->homeTeam);
                        $this->updatePlayersOfFriendlymatch($match, $match->guestTeam);
                        // Bug #5 fix: Mirror sim_income_trough_friendly for sponsor payments.
                        // onBeforeMatchStarts() already credits audience revenue for friendlies when this flag is set;
                        // sponsor payments were silently skipped for friendlies regardless of the flag,
                        // creating an inconsistency.  When friendly income is enabled both income streams apply.
                        $friendlyIncome = getConfig('sim_income_trough_friendly');
                        if ($friendlyIncome) {
                                if (!$match->homeTeam->isNationalTeam) {
                                        $this->creditSponsorPayments($match, $match->homeTeam, TRUE, $match->homeTeam->getGoals() > $match->guestTeam->getGoals());
                                }
                                if (!$match->guestTeam->isNationalTeam) {
                                        $this->creditSponsorPayments($match, $match->guestTeam, FALSE, $match->homeTeam->getGoals() < $match->guestTeam->getGoals());
                                }
                        }
                } else {
                        $this->synchronizeMatchScorersFromEventLedger($match);

                        // player statistics and salary
                        $isTie = $match->homeTeam->getGoals() == $match->guestTeam->getGoals();
                        $this->updatePlayers($match, $match->homeTeam, $match->homeTeam->getGoals() > $match->guestTeam->getGoals(), $isTie);
                        $this->updatePlayers($match, $match->guestTeam, $match->homeTeam->getGoals() < $match->guestTeam->getGoals(), $isTie);

                        $this->applyBenchConfidenceBonuses($match->homeTeam);
                        $this->applyBenchConfidenceBonuses($match->guestTeam);

                        // sponsor
                        if (!$match->homeTeam->isNationalTeam) {
                                $this->creditSponsorPayments($match, $match->homeTeam, TRUE, $match->homeTeam->getGoals() > $match->guestTeam->getGoals());
                        }
                        if (!$match->guestTeam->isNationalTeam) {
                                $this->creditSponsorPayments($match, $match->guestTeam, FALSE, $match->homeTeam->getGoals() < $match->guestTeam->getGoals());
                        }

                        // points and statistics
                        if ($match->type == 'Ligaspiel') {
                                $this->updateTeams($match);

                                // Vorstand / Vertrauenskurve: direkt nach Ligaspielen auswerten,
                                // damit es auch ohne aktivierte Cron-Jobs (admin/config/jobs.xml) funktioniert.
                                if (class_exists('BoardManagementService')) {
                                        try {
                                                BoardManagementService::evaluateClubByTeamId($this->_websoccer, $this->_db, (int) $match->homeTeam->id);
                                                BoardManagementService::evaluateClubByTeamId($this->_websoccer, $this->_db, (int) $match->guestTeam->id);
                                        } catch (Throwable $ignored) {
                                                // best effort
                                        }
                                }

                                // Liga-Zentrale: System-News pro Spieltag nur 1x generieren (idempotent),
                                // sobald der komplette Spieltag für diese Liga fertig berechnet wurde.
                                if (class_exists('LeagueCentralNewsService')) {
                                        try {
                                                LeagueCentralNewsService::maybeGenerateForMatchCompletion($this->_websoccer, $this->_db, $match->id);
                                        } catch (Throwable $ignored) {
                                                // Simulation nicht abbrechen: News-Generierung ist "best effort".
                                        }
                                }

                                if (class_exists('PlayerConfidenceService')) {
                                        PlayerConfidenceService::maybeAwardTeamOfDayAfterLeagueMatch($this->_db, (int) $match->id);
                                }
                                if (class_exists('MatchAwardsService')) {
                                        MatchAwardsService::assignMotmForMatch($this->_db, (int) $match->id);
                                }
                        } else if (strlen($match->cupRoundGroup)) {
                                $this->updateTeamsOfCupGroupMatch($match);
                                SimulationCupMatchHelper::checkIfMatchIsLastMatchOfGroupRoundAndCreateFollowingMatches($this->_websoccer, $this->_db, $match);
                        }

                        // highscore and fan popularity
                        $this->updateUsers($match);

                        if (class_exists('ManagerMissionService')) {
                                try {
                                        ManagerMissionService::onMatchCompleted($this->_websoccer, $this->_db, $match);
                                } catch (Throwable $ignored) {
                                }
                        }

                }

                // Fanshop processing is relevant for all home matches (league + friendlies).
                if (class_exists('FanshopDataService')) {
                        try {
                                FanshopDataService::processAfterMatchIfEnabled($this->_websoccer, $this->_db, $match);
                        } catch (Exception $e) {
                                if (defined('WS_JOB_DEBUG') && WS_JOB_DEBUG) {
                                        throw $e;
                                }
                                // Fanshop-Tabellen fehlen oder Konfiguration unvollständig: Simulation nicht abbrechen
                                try {
                                        error_log('[fanshop-error] match_id=' . (int) $match->id . ' ' . $e->getMessage());
                                } catch (\Throwable $ignored) {}
                        }
                }

                // Nur die beiden Teilnehmer dieses Pflichtspiels aktualisieren.
                if (class_exists('FormationInactivityService') && !$isFriendlyMatch) {
                        try {
                                FormationInactivityService::processMatch($this->_websoccer, $this->_db, (int) ($match->id ?? 0));
                        } catch (Throwable $ignored) {
                                // best effort, Simulation nie abbrechen
                        }
                }

                // delete formations
                $this->_db->queryDelete('aufstellung', 'match_id = %d', $match->id);
        }

        /**
         * only update freshness, stamina and injury on friendly matches
         */
        private function updatePlayersOfFriendlymatch(SimulationMatch $match, SimulationTeam $team) {
                $updateCondition = (int) getConfig('sim_tiredness_through_friendly') === 1
                        || (int) getConfig('sim_injured_after_friendly') === 1;
                $players = $team->removedPlayers ?: [];
                foreach ($team->positionsAndPlayers as $lineup) {
                        foreach ($lineup as $player) $players[] = $player;
                }
                foreach ($players as $player) {
                        if ($updateCondition) $this->updatePlayerOfFriendlyMatch($player);
                        if (!$team->isNationalTeam) $this->recordDevelopment($match, $player, (int) $team->id);
                }
        }

        private function updatePlayerOfFriendlyMatch(SimulationPlayer $player) {
                $columns = array();
                $fitnessRecoveryPct = $this->getFitnessRecoveryBonusPct((int) $player->team->id);
                $friendlyTirednessEnabled = ((int) getConfig('sim_tiredness_through_friendly') === 1);
                $friendlyInjuriesEnabled = ((int) getConfig('sim_injured_after_friendly') === 1);

                // freshness and stamina
                if ($friendlyTirednessEnabled) {
                        $fresh = (int) $player->strengthFreshness;
                        if ($fitnessRecoveryPct > 0) {
                                $fresh += (int) round((100 - $fresh) * ($fitnessRecoveryPct / 100.0));
                        }
                        $columns['w_frische'] = min(100, max(1, $fresh));

                        $minMinutes = (int)getConfig('sim_played_min_minutes');
                        $staminaChange = (int)getConfig('sim_strengthchange_stamina');

                        if ($player->getMinutesPlayed() >= $minMinutes) {
                                $columns['w_kondition'] = min(100, $player->strengthStamina + $staminaChange);
                        }
                }

                // injury
                if ($player->injured > 0 && $friendlyInjuriesEnabled) {
                        $columns['verletzt'] = $player->injured;
                }

                // Convert simulation injury to typed injury with history + notification (also for friendly matches).
                // Otherwise the UI only shows remaining matches without diagnosis/history.
                if ($friendlyInjuriesEnabled && !$player->team->isNationalTeam && (int) $player->injured > 0 && class_exists('InjuriesDataService')) {
                        try {
                                $r = $this->_db->querySelect('verletzt', 'spieler', 'id = %d', (int) $player->id, 1);
                                $pRow = $r->fetch_array();
                                $r->free();
                                $wasInjuredBefore = (int) ($pRow['verletzt'] ?? 0) > 0;
                                if (!$wasInjuredBefore) {
                                        InjuriesDataService::assignInjuryToPlayer(
                                                $this->_websoccer,
                                                $this->_db,
                                                (int) $player->id,
                                                (int) $player->team->id,
                                                'match',
                                                (int) $player->injured,
                                                self::medicalContextFromSimulationPlayer($player)
                                        );
                                        unset($columns['verletzt']);
                                }
                        } catch (Exception $e) {
                                // Keep simulation fallback value. In debug runs, bubble up for diagnosis.
                                if (defined('WS_JOB_DEBUG') && WS_JOB_DEBUG) {
                                        throw $e;
                                }
                                try {
                                        error_log('[injury-error] player_id=' . (int) $player->id . ' ' . $e->getMessage());
                                } catch (\Throwable $ignored) {}
                        }
                }

                // update if any changes
                if (count($columns)) {
                        $fromTable = 'spieler';
                        $this->_db->queryUpdate($columns, $fromTable, 'id = %d', $player->id);
                }
        }

        /**
         * Friendly detection tolerant to localized/legacy/import values.
         *
         * Covers: 'Freundschaft', 'friendly', 'Freundschaftsspiel', 'freundschaftsspiel', etc.
         * The original strict equality check missed variants like 'Freundschaftsspiel' that can
         * arrive via DB imports or alternative enum values, causing those matches to be treated as
         * competitive matches (awarding points, sponsor payments, league-table writes).
         *
         * @param mixed $type
         * @return bool
         */
        private function isFriendlyMatchType($type) {
                $t = strtolower(trim((string) $type));
                return (strpos($t, 'freundschaft') !== false || strpos($t, 'friendly') !== false);
        }

        /**
         * Matchbericht, Match-Hub und Spielerprofil müssen dieselben Spieler-IDs verwenden.
         *
         * Die Live-Simulation führt Spielerwerte im Speicher; parallel schreibt der moderne
         * Match-Hub ein Eventledger mit Rollen-IDs (scorer/assist/goalkeeper). Falls ein
         * späterer Renderpfad oder ein Fortsetzungs-Cron die Werte auseinanderlaufen lässt,
         * gleicht diese Methode vor dem finalen Spieler-/Saisonupdate die im Speicher
         * gehaltenen Tore und Vorlagen gegen das ID-basierte Ereignisjournal ab.
         */
        private function synchronizeMatchScorersFromEventLedger(SimulationMatch $match) {
                $events = $this->loadMatchEventsForStatSync($match);
                if (!count($events)) {
                        return;
                }

                $goalsByPlayer = array();
                $assistsByPlayer = array();
                foreach ($events as $event) {
                        $type = (string) (isset($event['event_type']) ? $event['event_type'] : '');
                        $outcome = (string) (isset($event['outcome']) ? $event['outcome'] : '');
                        if ($type !== 'goal' && $outcome !== 'goal') {
                                continue;
                        }

                        $roles = (isset($event['roles']) && is_array($event['roles'])) ? $event['roles'] : array();
                        $scorerId = $this->extractRolePlayerId($roles, array('scorer', 'actor', 'shooter'));
                        if ($scorerId > 0) {
                                if (!isset($goalsByPlayer[$scorerId])) {
                                        $goalsByPlayer[$scorerId] = 0;
                                }
                                $goalsByPlayer[$scorerId]++;
                        }

                        $flags = (isset($event['flags']) && is_array($event['flags'])) ? $event['flags'] : array();
                        $assistId = $this->extractRolePlayerId($roles, array('assist', 'creator'));
                        if ($assistId > 0 && $assistId !== $scorerId
                                        && (!array_key_exists('assists_goal', $flags) || !empty($flags['assists_goal']))) {
                                if (!isset($assistsByPlayer[$assistId])) {
                                        $assistsByPlayer[$assistId] = 0;
                                }
                                $assistsByPlayer[$assistId]++;
                        }
                }

                if (!count($goalsByPlayer) && !count($assistsByPlayer)) {
                        return;
                }

                foreach (array($match->homeTeam, $match->guestTeam) as $team) {
                        if (!$team) {
                                continue;
                        }
                        $this->applyEventStatsToTeamPlayers($team, $goalsByPlayer, $assistsByPlayer);
                }
        }

        private function loadMatchEventsForStatSync(SimulationMatch $match) {
                $events = array();
                $ledgerPath = dirname(__FILE__) . '/services/StandardMatchEventLedgerService.class.php';
                if (!class_exists('StandardMatchEventLedgerService', false) && is_file($ledgerPath)) {
                        require_once $ledgerPath;
                }
                if (class_exists('StandardMatchEventLedgerService', false)) {
                        try {
                                $loaded = StandardMatchEventLedgerService::loadEvents($this->_db, (int) $match->id, 10000);
                                if (is_array($loaded) && count($loaded)) {
                                        $events = $loaded;
                                }
                        } catch (Throwable $ignored) {
                        }
                }
                if (!count($events) && isset($match->standardEventHistory) && is_array($match->standardEventHistory)) {
                        $events = $match->standardEventHistory;
                }
                return is_array($events) ? $events : array();
        }

        private function extractRolePlayerId(array $roles, array $keys) {
                foreach ($keys as $key) {
                        if (isset($roles[$key]) && is_array($roles[$key]) && isset($roles[$key]['id'])) {
                                $id = (int) $roles[$key]['id'];
                                if ($id > 0) {
                                        return $id;
                                }
                        }
                }
                return 0;
        }

        private function applyEventStatsToTeamPlayers(SimulationTeam $team, array $goalsByPlayer, array $assistsByPlayer) {
                $players = array();
                if (is_array($team->positionsAndPlayers)) {
                        foreach ($team->positionsAndPlayers as $positionPlayers) {
                                foreach ($positionPlayers as $player) {
                                        if ($player instanceof SimulationPlayer) {
                                                $players[(int) $player->id] = $player;
                                        }
                                }
                        }
                }
                if (is_array($team->removedPlayers)) {
                        foreach ($team->removedPlayers as $player) {
                                if ($player instanceof SimulationPlayer) {
                                        $players[(int) $player->id] = $player;
                                }
                        }
                }
                if (!count($players)) {
                        return;
                }

                foreach ($players as $playerId => $player) {
                        $player->setGoals(isset($goalsByPlayer[$playerId]) ? (int) $goalsByPlayer[$playerId] : 0);
                        $player->setAssists(isset($assistsByPlayer[$playerId]) ? (int) $assistsByPlayer[$playerId] : 0);
                }
        }

        private function updatePlayers(SimulationMatch $match, SimulationTeam $team, $isTeamWinner, $isTie) {
                $playersOnPitch = array();
                $loanSalaryShareByLender = array();

                foreach ($team->positionsAndPlayers as $position => $players) {
                        foreach ($players as $player) {
                                $playersOnPitch[$player->id] = $player;
                        }
                }

                if (is_array($team->removedPlayers) && count($team->removedPlayers)) {
                        foreach ($team->removedPlayers as $player) {
                                $playersOnPitch[$player->id] = $player;
                        }
                }

                // compute salary payment.
                $totalSalary = 0;
                $minMinutes = (int)getConfig('sim_played_min_minutes');
                $goalsConceded = 0;
                if ($match->homeTeam && $match->guestTeam) {
                        if ((int) $team->id === (int) $match->homeTeam->id) {
                                $goalsConceded = (int) $match->guestTeam->getGoals();
                        } else if ((int) $team->id === (int) $match->guestTeam->id) {
                                $goalsConceded = (int) $match->homeTeam->getGoals();
                        }
                }

                $pcolumns = 'id,vorname,nachname,kunstname,verein_id,vertrag_spiele,vertrag_gehalt,vertrag_torpraemie,vertrag_einsatzpraemie,vertrag_vorlagenpraemie,vertrag_zu_null_praemie,w_zufriedenheit,w_frische,verletzt,gesperrt,gesperrt_cups,gesperrt_nationalteam,lending_fee,lending_matches,lending_owner_id';
                $fromTable = 'spieler';

                if ($team->isNationalTeam) {
                        $fromTable .= ' INNER JOIN nationalplayer AS NP ON NP.player_id = id';
                        $whereCondition = 'NP.team_id = %d AND status = 1';
                } else {
                        $whereCondition = 'verein_id = %d AND status = 1';
                }

                $parameters = $team->id;

                $result = $this->_db->querySelect($pcolumns, $fromTable, $whereCondition, $parameters);
                while ($playerinfo = $result->fetch_array()) {
                        $activeLoan = (!$team->isNationalTeam) ? $this->getActiveLoanContractByPlayerAndBorrower((int) $playerinfo['id'], (int) $team->id) : null;

                        $totalSalary += $playerinfo['vertrag_gehalt'];
                        if ($activeLoan) {
                                $sharePct = isset($activeLoan['salary_share_lender_pct']) ? (int) $activeLoan['salary_share_lender_pct'] : 0;
                                if ($sharePct > 0) {
                                        $shareAmount = (int) round(((int) $playerinfo['vertrag_gehalt']) * $sharePct / 100);
                                        $totalSalary -= $shareAmount;
                                        if ($shareAmount > 0) {
                                                $lenderId = (int) $activeLoan['lender_team_id'];
                                                if (!isset($loanSalaryShareByLender[$lenderId])) {
                                                        $loanSalaryShareByLender[$lenderId] = 0;
                                                }
                                                $loanSalaryShareByLender[$lenderId] += $shareAmount;
                                        }
                                }
                        }

                        $hasPlayedEnough = false;
                        // add goal bonus
                        if (isset($playersOnPitch[$playerinfo['id']])) {
                                $player = $playersOnPitch[$playerinfo['id']];
                                if ($player->getGoals()) {
                                        $totalSalary += $player->getGoals() * $playerinfo['vertrag_torpraemie'];
                                }
                                if ($player->getAssists()) {
                                        $totalSalary += $player->getAssists() * (int) $playerinfo['vertrag_vorlagenpraemie'];
                                }
                                if ($player->getMinutesPlayed() >= $minMinutes) {
                                        $hasPlayedEnough = true;
                                        $totalSalary += (int) $playerinfo['vertrag_einsatzpraemie'];
                                        if ($goalsConceded === 0) {
                                                $totalSalary += (int) $playerinfo['vertrag_zu_null_praemie'];
                                        }
                                }

                                // update player who did not play at all
                        } else {
                                $this->updatePlayerWhoDidNotPlay($match, $team->isNationalTeam, $playerinfo);
                        }
                        if ($activeLoan) {
                                $updateLoanCols = array(
                                        'match_count_total' => (string) (((int) $activeLoan['match_count_total']) + 1)
                                );
                                if ($hasPlayedEnough) {
                                        $updateLoanCols['match_count_played'] = (string) (((int) $activeLoan['match_count_played']) + 1);
                                }
                                $this->_db->queryUpdate($updateLoanCols, 'player_loan_contract', 'id = %d', $activeLoan['id']);
                        }

                }
                $result->free();

                if (!$team->isNationalTeam) {
                        $sheltered=LeagueVisibilityService::clubUnderProtection($this->_db,(int)$team->id);
                        if (!class_exists('SeasonEndSalaryPaymentsService') || !SeasonEndSalaryPaymentsService::isSeasonEndSalaryMode()) {
                                if ($sheltered && $totalSalary>0) {
                                    ClubProtectionService::suspend($this->_db,(int)$team->id,(int)$totalSalary,'match_salarypayment_subject',
                                        ['idempotency_key'=>'match-payroll:'.$match->id.':'.$team->id]);
                                } else $this->deductSalary($team, $totalSalary);
                                foreach ($sheltered?[]:$loanSalaryShareByLender as $lenderTeamId => $shareAmount) {
                                        if ($shareAmount <= 0) {
                                                continue;
                                        }
                                        $lenderTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, (int) $lenderTeamId);
                                        $borrowerTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, (int) $team->id);
                                        $lenderPaid=BankAccountDataService::debitAmount($this->_websoccer, $this->_db, (int) $lenderTeamId, $shareAmount,
                                                'transfer_loan_salary_share_subject', isset($borrowerTeam['team_name']) ? $borrowerTeam['team_name'] : getConfig('projectname'));
                                        if (!$lenderPaid) continue;
                                        BankAccountDataService::creditAmount($this->_websoccer, $this->_db, (int) $team->id, $shareAmount,
                                                'transfer_loan_salary_share_subject', isset($lenderTeam['team_name']) ? $lenderTeam['team_name'] : getConfig('projectname'));
                                }
                        }
                }

                // update players who actually played
                foreach ($playersOnPitch as $player) {
                        $this->updatePlayer($match, $player, $isTeamWinner, $isTie);
                }
        }

        private function getActiveLoanContractByPlayerAndBorrower($playerId, $borrowerTeamId) {
                $result = $this->_db->querySelect('*', 'player_loan_contract',
                        'player_id = %d AND borrower_team_id = %d AND status = \'active\'',
                        array($playerId, $borrowerTeamId), 1);
                $row = $result->fetch_array();
                $result->free();
                return $row;
        }

        /**
         * Kondition nach Pflichtspielen: stufenweise statt vollem Klipp-Klapp beim Minuten-Schwellenwert.
         *
         * @param int $currentStamina aktuelle simulierte Kondition (1–100)
         * @param int $minutesPlayed gespielte Minuten
         * @param int $minMinutes Schwellenwert aus sim_played_min_minutes
         * @param int $baseChange Basis aus sim_strengthchange_stamina
         * @param int $fatigueReductionPct Fitness-Gebäude: sim-Fatigue-Reduktion in %
         * @return int neue Kondition 1–100
         */
        private function computeGradualMatchStamina($currentStamina, $minutesPlayed, $minMinutes, $baseChange, $fatigueReductionPct) {
                $currentStamina = max(1, min(100, (int) $currentStamina));
                $mp = max(0, (int) $minutesPlayed);
                $minMinutes = max(1, (int) $minMinutes);
                $baseChange = max(0, (int) $baseChange);
                $maxDeltaRaw = getConfig('sim_stamina_max_delta_per_match');
                $maxDelta = strlen(trim((string) $maxDeltaRaw)) ? max(0, (int) $maxDeltaRaw) : 4;
                $fatigueReductionPct = max(0, min(100, (int) $fatigueReductionPct));

                if ($mp < 1) {
                        return $currentStamina;
                }

                if ($mp >= $minMinutes) {
                        return min(100, $currentStamina + $baseChange);
                }

                $ratio = ($minMinutes - $mp) / $minMinutes;
                $staminaLoss = (int) round($baseChange * $ratio);
                if ($staminaLoss > 0 && $fatigueReductionPct > 0) {
                        $staminaLoss = (int) round($staminaLoss * (1.0 - ($fatigueReductionPct / 100.0)));
                }
                if ($staminaLoss > 0 && $maxDelta > 0) {
                        $staminaLoss = min($maxDelta, $staminaLoss);
                }

                return max(1, $currentStamina - $staminaLoss);
        }

        private function updatePlayer(SimulationMatch $match, SimulationPlayer $player, $isTeamWinner, $isTie) {
                $fromTable = 'spieler';
                $whereCondition = 'id = %d';
                $parameters = $player->id;

                $minMinutes = (int)getConfig('sim_played_min_minutes');
                $blockYellowCards = (int)getConfig('sim_block_player_after_yellowcards');
                $staminaChange = (int)getConfig('sim_strengthchange_stamina');
                $satisfactionChange = (int)getConfig('sim_strengthchange_satisfaction');
                $fitnessRecoveryPct = $this->getFitnessRecoveryBonusPct((int) $player->team->id);
                $fitnessFatigueReductionPct = $this->getFitnessFatigueReductionPct((int) $player->team->id);

                // get previous player statistics and lending info
                $pcolumns = 'id,vorname,nachname,kunstname,verein_id,verletzt,gesperrt,gesperrt_cups,gesperrt_nationalteam,vertrag_spiele,st_tore,st_assists,st_spiele,st_karten_gelb,st_karten_gelb_rot,st_karten_rot,sa_tore,sa_assists,sa_spiele,sa_karten_gelb,sa_karten_gelb_rot,sa_karten_rot,note_last,note_schnitt,lending_fee,lending_owner_id,lending_matches,w_selbstvertrauen,selbstvertrauen_effects,selbstvertrauen_bad_streak,w_staerke';
                $result = $this->_db->querySelect($pcolumns, $fromTable, $whereCondition, $parameters);
                $playerinfo = $result->fetch_array();
                $result->free();

                // update statistic
                $columns['st_tore'] = $playerinfo['st_tore'] + $player->getGoals();
                $columns['sa_tore'] = $playerinfo['sa_tore'] + $player->getGoals();

                $columns['st_assists'] = $playerinfo['st_assists'] + $player->getAssists();
                $columns['sa_assists'] = $playerinfo['sa_assists'] + $player->getAssists();

                $columns['st_spiele'] = $playerinfo['st_spiele'] + 1;
                $columns['sa_spiele'] = $playerinfo['sa_spiele'] + 1;

                $matchMark = max(1.0, min(6.0, round((float) $player->getMark(), 2)));
                $oldAverage = (float) (isset($playerinfo['note_schnitt']) ? $playerinfo['note_schnitt'] : 0);
                $oldRatedMatches = max(0, (int) (isset($playerinfo['st_spiele']) ? $playerinfo['st_spiele'] : 0));
                $columns['note_last'] = $matchMark;
                if ($oldRatedMatches > 0 && $oldAverage > 0) {
                        $columns['note_schnitt'] = round((($oldAverage * $oldRatedMatches) + $matchMark) / ($oldRatedMatches + 1), 2);
                } else {
                        $columns['note_schnitt'] = $matchMark;
                }

                if ($player->redCard) {
                        $columns['st_karten_rot'] = $playerinfo['st_karten_rot'] + 1;
                        $columns['sa_karten_rot'] = $playerinfo['sa_karten_rot'] + 1;
                } else if ($player->yellowCards) {

                        if ($player->yellowCards == 2) {
                                $columns['st_karten_gelb_rot'] = $playerinfo['st_karten_gelb_rot'] + 1;
                                $columns['sa_karten_gelb_rot'] = $playerinfo['sa_karten_gelb_rot'] + 1;

                                if ($player->team->isNationalTeam) {
                                        $columns['gesperrt_nationalteam'] = '1';
                                } elseif ($match->type == 'Pokalspiel') {
                                        $columns['gesperrt_cups'] = '1';
                                } else {
                                        $columns['gesperrt'] = '1';
                                }
                        } elseif (!$player->team->isNationalTeam) {
                                $columns['st_karten_gelb'] = $playerinfo['st_karten_gelb'] + 1;
                                $columns['sa_karten_gelb'] = $playerinfo['sa_karten_gelb'] + 1;

                                // block after certain number of matches ('Gelbsperre') — nur im jeweiligen Wettbewerb
                                if ($blockYellowCards > 0 && $columns['sa_karten_gelb'] % $blockYellowCards == 0) {
                                        if ($match->type == 'Pokalspiel') {
                                                $columns['gesperrt_cups'] = 1;
                                        } elseif ($match->type == 'Ligaspiel') {
                                                $columns['gesperrt'] = 1;
                                        }
                                }
                        }
                }

                if ((int) $player->blocked > 0) {
                        if ($player->team->isNationalTeam) {
                                $columns['gesperrt_nationalteam'] = (int) $player->blocked;
                        } elseif ($match->type == 'Pokalspiel') {
                                $columns['gesperrt_cups'] = (int) $player->blocked;
                        } elseif ($match->type != 'Freundschaft') {
                                $columns['gesperrt'] = (int) $player->blocked;
                        }
                }

                // Contract runtime is season-based and handled at season completion.

                // update other fields
                if (!$player->team->isNationalTeam || getConfig('sim_playerupdate_through_nationalteam')) {
                        $fresh = (int) $player->strengthFreshness;
                        if ($fitnessRecoveryPct > 0) {
                                $fresh += (int) round((100 - $fresh) * ($fitnessRecoveryPct / 100.0));
                        }
                        $columns['w_frische'] = min(100, max(1, $fresh));
                        $columns['verletzt'] = $player->injured;

                        $columns['w_kondition'] = $this->computeGradualMatchStamina(
                                (int) $player->strengthStamina,
                                (int) $player->getMinutesPlayed(),
                                $minMinutes,
                                $staminaChange,
                                $fitnessFatigueReductionPct
                        );

                        if ($player->getMinutesPlayed() >= $minMinutes) {
                                $columns['w_zufriedenheit'] = min(100, $player->strengthSatisfaction + $satisfactionChange);
                        } else {
                                $columns['w_zufriedenheit'] = max(1, $player->strengthSatisfaction - $satisfactionChange);
                        }

                        // result dependent satisfaction change
                        if (!$isTie) {
                                if ($isTeamWinner) {
                                        $columns['w_zufriedenheit'] = min(100, $columns['w_zufriedenheit'] + $satisfactionChange);
                                } else {
                                        $columns['w_zufriedenheit'] = max(1, $columns['w_zufriedenheit'] - $satisfactionChange);
                                }
                        }

                }

                // Simple loan duration is season-based (both leagues); see PlayersDataService::processSeasonEndLendingAfterLeagueSeasonCompleted.

                // Convert simulation injury to typed injury with history + notification.
                $wasInjuredBefore = (int) ($playerinfo['verletzt'] ?? 0) > 0;
                if (!$player->team->isNationalTeam && !$wasInjuredBefore && (int) $player->injured > 0 && class_exists('InjuriesDataService')) {
                        try {
                                InjuriesDataService::assignInjuryToPlayer(
                                        $this->_websoccer,
                                        $this->_db,
                                        (int) $player->id,
                                        (int) $player->team->id,
                                        'match',
                                        (int) $player->injured,
                                        self::medicalContextFromSimulationPlayer($player)
                                );
                                // Injury assignment writes final `verletzt` itself.
                                unset($columns['verletzt']);
                        } catch (Exception $e) {
                                // keep simulation fallback value
                        }
                }

                $tid = !$player->team->isNationalTeam ? (int) $player->team->id : 0;
                if (class_exists('PlayerConfidenceService')) {
                        PlayerConfidenceService::ensureSchema($this->_db);
                        $confCols = PlayerConfidenceService::computeAfterMatchColumns($this->_db, $player, $isTeamWinner, $isTie, $playerinfo, $tid);
                        if ($confCols && count($confCols)) {
                                $columns = array_merge($columns, $confCols);
                        }
                }

                $this->notifyPlayerSuspensionIfNew($match, $playerinfo, $columns);

                $this->_db->queryUpdate($columns, $fromTable, $whereCondition, $parameters);
                ReserveTeamsDataService::markPlayerMatchDay($this->_db, $player->id, getNowAsTimestamp());

                $this->recordDevelopment($match, $player, $tid, (int) ($columns['verletzt'] ?? 0));
        }

        private function recordDevelopment(SimulationMatch $match, SimulationPlayer $player, int $team, int $injury = 0): void {
                $minutes = $player->getMinutesPlayed();
                if ($minutes < 1) return;
                $performance = PlayerPerformanceScoreService::computeForSimulationPlayer($player, $match);
                PlayerDevelopmentPipelineService::processSeniorMatch(
                        $this->_websoccer, $this->_db, $match->id, $player->id, $performance, $minutes,
                        $player->getMark(), $injury, (string) $match->type, (string) $player->mainPosition,
                        $team, PlayerPerformanceScoreService::developmentSkills($player)
                );
        }

        /**
         * In-App-Benachrichtigung bei neuer Sperre (nur Wettbewerb, in dem die Karte fiel).
         *
         * @param SimulationMatch $match
         * @param array $playerinfo
         * @param array $columns
         */
        private function notifyPlayerSuspensionIfNew(SimulationMatch $match, array $playerinfo, array $columns) {
                if (!class_exists('NotificationsDataService')) {
                        return;
                }
                $teamId = (int) ($playerinfo['verein_id'] ?? 0);
                if ($teamId < 1) {
                        return;
                }
                $col = '';
                $old = 0;
                if (isset($columns['gesperrt_nationalteam'])) {
                        $col = 'gesperrt_nationalteam';
                        $old = (int) ($playerinfo['gesperrt_nationalteam'] ?? 0);
                } elseif (isset($columns['gesperrt_cups'])) {
                        $col = 'gesperrt_cups';
                        $old = (int) ($playerinfo['gesperrt_cups'] ?? 0);
                } elseif (isset($columns['gesperrt'])) {
                        $col = 'gesperrt';
                        $old = (int) ($playerinfo['gesperrt'] ?? 0);
                }
                if ($col === '') {
                        return;
                }
                $new = (int) $columns[$col];
                if ($new < 1 || $new <= $old) {
                        return;
                }
                $ur = $this->_db->querySelect('user_id,name', 'verein', 'id = %d', $teamId, 1);
                $teamRow = $ur->fetch_array();
                $ur->free();
                $userId = isset($teamRow['user_id']) ? (int) $teamRow['user_id'] : 0;
                if ($userId < 1) {
                        return;
                }
                $name = (strlen((string) ($playerinfo['kunstname'] ?? '')) > 0)
                        ? (string) $playerinfo['kunstname']
                        : trim((string) ($playerinfo['vorname'] ?? '') . ' ' . (string) ($playerinfo['nachname'] ?? ''));
                $compMsgKey = 'match_notification_suspension_comp_league';
                if ($match->type == 'Pokalspiel') {
                        $compMsgKey = 'match_notification_suspension_comp_cup';
                }
                $compLabel = function_exists('getMessage') ? getMessage($compMsgKey) : $compMsgKey;
                NotificationsDataService::createNotification(
                        $this->_websoccer,
                        $this->_db,
                        $userId,
                        'match_notification_player_suspended',
                        array(
                                'playername' => $name,
                                'matches' => (string) $new,
                                'competition' => $compLabel,
                        ),
                        'suspension',
                        'player',
                        'id=' . (int) $playerinfo['id'],
                        $teamId
                );
        }

        private function updatePlayerWhoDidNotPlay(SimulationMatch $match, $isNationalTeam, $playerinfo) {
                $fromTable = 'spieler';
                $whereCondition = 'id = %d';
                $parameters = $playerinfo['id'];
                $satisfactionChange = (int)getConfig('sim_strengthchange_satisfaction');

                if ($isNationalTeam) {
                        $columns['gesperrt_nationalteam'] = max(0, (int) $playerinfo['gesperrt_nationalteam'] - 1);
                } elseif ($match->type == 'Pokalspiel') {
                        $columns['gesperrt_cups'] = max(0, (int) $playerinfo['gesperrt_cups'] - 1);
                } elseif ($match->type == 'Ligaspiel') {
                        $columns['gesperrt'] = max(0, (int) $playerinfo['gesperrt'] - 1);
                }

                $oldInjured = (int) $playerinfo['verletzt'];
                $newInjured = max(0, $oldInjured - 1);
                $columns['verletzt'] = $newInjured;
                // Contract runtime is season-based and handled at season completion.

                if (!$isNationalTeam || getConfig('sim_playerupdate_through_nationalteam')) {
                        $columns['w_zufriedenheit'] = max(1, $playerinfo['w_zufriedenheit'] - $satisfactionChange);
                        $columns['w_frische'] = min(100, $playerinfo['w_frische'] + getConfig('sim_strengthchange_freshness_notplayed'));
                }

                // Physio return-form bonus: when injury just ended, reduce form drop and boost freshness/stamina slightly.
                if (!$isNationalTeam && $oldInjured > 0 && $newInjured === 0) {
                        if (class_exists('PlayerConfidenceService')) {
                                PlayerConfidenceService::applyInjuryReturnDip($this->_db, (int) $playerinfo['id'], $oldInjured, $newInjured);
                        }
                        $teamId = isset($playerinfo['verein_id']) ? (int) $playerinfo['verein_id'] : 0;
                        $returnFormPct = $this->getPhysioReturnFormBonusPct($teamId);
                        if ($returnFormPct > 0) {
                                $bonusFresh = (int) round((100 - (int) $columns['w_frische']) * ($returnFormPct / 100.0));
                                $columns['w_frische'] = min(100, (int) $columns['w_frische'] + $bonusFresh);
                                if (isset($columns['w_kondition'])) {
                                        $bonusSta = (int) round((100 - (int) $columns['w_kondition']) * ($returnFormPct / 100.0));
                                        $columns['w_kondition'] = min(100, (int) $columns['w_kondition'] + $bonusSta);
                                } elseif (isset($playerinfo['w_kondition'])) {
                                        $bonusSta = (int) round((100 - (int) $playerinfo['w_kondition']) * ($returnFormPct / 100.0));
                                        $columns['w_kondition'] = min(100, (int) $playerinfo['w_kondition'] + $bonusSta);
                                }
                                $reducedSatisfactionDrop = (int) round($satisfactionChange * (1.0 - ($returnFormPct / 100.0)));
                                $columns['w_zufriedenheit'] = max(1, (int) $playerinfo['w_zufriedenheit'] - $reducedSatisfactionDrop);
                        }
                }

                $this->_db->queryUpdate($columns, $fromTable, $whereCondition, $parameters);
                if (!$isNationalTeam && $oldInjured > 0 && $newInjured === 0 && MailboxOperations::ready($this->_db)) {
                        $playerId = (int)$playerinfo['id'];
                        $teamId = (int)($playerinfo['verein_id'] ?? 0);
                        $uid = (int)($this->_db->queryRows("SELECT user_id FROM verein WHERE id=$teamId")[0]['user_id'] ?? 0);
                        $name = trim((string)($playerinfo['kunstname'] ?? '')) ?: trim(($playerinfo['vorname'] ?? '').' '.($playerinfo['nachname'] ?? ''));
                        if ($uid > 0) {
                                NotificationsDataService::createNotification($this->_websoccer,$this->_db,$uid,
                                        '{playername} steht nach seiner Verletzung wieder zur Verfügung.',
                                        ['playername'=>$name,'availability'=>'Wieder verfügbar'],'injury_return','player','id='.$playerId,$teamId);
                        }
                }
        }

        private function deductSalary(SimulationTeam $team, $salary) {

                BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $team->id,
                        $salary,
                        'match_salarypayment_subject',
                        'match_salarypayment_sender');

        }

        private function applyBenchConfidenceBonuses(SimulationTeam $team) {
                if ($team->isNationalTeam || !class_exists('PlayerConfidenceService') || !PlayerConfidenceService::isEnabled()) {
                        return;
                }
                PlayerConfidenceService::ensureSchema($this->_db);
                $min = (int) getConfig('sim_played_min_minutes');
                if (!isset($team->playersOnBench) || !is_array($team->playersOnBench)) {
                        return;
                }
                foreach ($team->playersOnBench as $bp) {
                        if ($bp->getMinutesPlayed() < $min) {
                                PlayerConfidenceService::applyBenchBonus($this->_db, (int) $bp->id);
                        }
                }
        }

        private function updateTeams(SimulationMatch $match) {
                $fromTable = 'verein';
                $whereCondition = 'id = %d';

                $tcolumns = 'st_tore,st_gegentore,st_spiele,st_siege,st_niederlagen,st_unentschieden,st_punkte,sa_tore,sa_gegentore,sa_spiele,sa_siege,sa_niederlagen,sa_unentschieden,sa_punkte';

                $result = $this->_db->querySelect($tcolumns, $fromTable, $whereCondition, $match->homeTeam->id);
                $home = $result->fetch_array();
                $result->free();

                $result = $this->_db->querySelect($tcolumns, $fromTable, $whereCondition, $match->guestTeam->id);
                $guest = $result->fetch_array();
                $result->free();

                // update statistic
                $homeColumns['sa_spiele'] = $home['sa_spiele'] + 1;
                $homeColumns['st_spiele'] = $home['st_spiele'] + 1;

                $homeColumns['sa_tore'] = $home['sa_tore'] + $match->homeTeam->getGoals();
                $homeColumns['st_tore'] = $home['st_tore'] + $match->homeTeam->getGoals();

                $homeColumns['sa_gegentore'] = $home['sa_gegentore'] + $match->guestTeam->getGoals();
                $homeColumns['st_gegentore'] = $home['st_gegentore'] + $match->guestTeam->getGoals();

                $guestColumns['sa_spiele'] = $guest['sa_spiele'] + 1;
                $guestColumns['st_spiele'] = $guest['st_spiele'] + 1;

                $guestColumns['sa_tore'] = $guest['sa_tore'] + $match->guestTeam->getGoals();
                $guestColumns['st_tore'] = $guest['st_tore'] + $match->guestTeam->getGoals();

                $guestColumns['sa_gegentore'] = $guest['sa_gegentore'] + $match->homeTeam->getGoals();
                $guestColumns['st_gegentore'] = $guest['st_gegentore'] + $match->homeTeam->getGoals();

                // assign points
                if ($match->homeTeam->getGoals() > $match->guestTeam->getGoals()) {
                        $homeColumns['sa_siege'] = $home['sa_siege'] + 1;
                        $homeColumns['st_siege'] = $home['st_siege'] + 1;

                        $homeColumns['sa_punkte'] = $home['sa_punkte'] + POINTS_WIN;
                        $homeColumns['st_punkte'] = $home['st_punkte'] + POINTS_WIN;

                        $guestColumns['sa_niederlagen'] = $guest['sa_niederlagen'] + 1;
                        $guestColumns['st_niederlagen'] = $guest['st_niederlagen'] + 1;

                        $guestColumns['sa_punkte'] = $guest['sa_punkte'] + POINTS_LOSS;
                        $guestColumns['st_punkte'] = $guest['st_punkte'] + POINTS_LOSS;
                } else if ($match->homeTeam->getGoals() == $match->guestTeam->getGoals()) {
                        $homeColumns['sa_unentschieden'] = $home['sa_unentschieden'] + 1;
                        $homeColumns['st_unentschieden'] = $home['st_unentschieden'] + 1;

                        $homeColumns['sa_punkte'] = $home['sa_punkte'] + POINTS_DRAW;
                        $homeColumns['st_punkte'] = $home['st_punkte'] + POINTS_DRAW;

                        $guestColumns['sa_unentschieden'] = $guest['sa_unentschieden'] + 1;
                        $guestColumns['st_unentschieden'] = $guest['st_unentschieden'] + 1;

                        $guestColumns['sa_punkte'] = $guest['sa_punkte'] + POINTS_DRAW;
                        $guestColumns['st_punkte'] = $guest['st_punkte'] + POINTS_DRAW;
                } else {
                        $homeColumns['sa_niederlagen'] = $home['sa_niederlagen'] + 1;
                        $homeColumns['st_niederlagen'] = $home['st_niederlagen'] + 1;

                        $homeColumns['sa_punkte'] = $home['sa_punkte'] + POINTS_LOSS;
                        $homeColumns['st_punkte'] = $home['st_punkte'] + POINTS_LOSS;

                        $guestColumns['sa_siege'] = $guest['sa_siege'] + 1;
                        $guestColumns['st_siege'] = $guest['st_siege'] + 1;

                        $guestColumns['sa_punkte'] = $guest['sa_punkte'] + POINTS_WIN;
                        $guestColumns['st_punkte'] = $guest['st_punkte'] + POINTS_WIN;
                }

                $this->_db->queryUpdate($homeColumns, $fromTable, $whereCondition, $match->homeTeam->id);
                $this->_db->queryUpdate($guestColumns, $fromTable, $whereCondition, $match->guestTeam->id);
        }

        private function updateTeamsOfCupGroupMatch(SimulationMatch $match) {
                $fromTable = 'cup_round_group AS G';
                $fromTable .= ' INNER JOIN cup_round AS R ON R.id = G.cup_round_id';
                $fromTable .= ' INNER JOIN cup AS C ON C.id = R.cup_id';

                $whereCondition = 'C.name = \'%s\' AND R.name = \'%s\' AND G.name = \'%s\' AND G.team_id = %d';

                $tcolumns = array(
                                'G.tab_points' => 'tab_points',
                                'G.tab_goals' => 'tab_goals',
                                'G.tab_goalsreceived' => 'tab_goalsreceived',
                                'G.tab_wins' => 'tab_wins',
                                'G.tab_draws' => 'tab_draws',
                                'G.tab_losses' => 'tab_losses'
                                );

                $homeParameters = array($match->cupName, $match->cupRoundName, $match->cupRoundGroup, $match->homeTeam->id);
                $result = $this->_db->querySelect($tcolumns, $fromTable, $whereCondition, $homeParameters, 1);
                $home = $result->fetch_array();
                $result->free();

                $guestParameters = array($match->cupName, $match->cupRoundName, $match->cupRoundGroup, $match->guestTeam->id);
                $result = $this->_db->querySelect($tcolumns, $fromTable, $whereCondition, $guestParameters, 1);
                $guest = $result->fetch_array();
                $result->free();

                // update statistic
                $homeColumns['tab_goals'] = $home['tab_goals'] + $match->homeTeam->getGoals();
                $homeColumns['tab_goalsreceived'] = $home['tab_goalsreceived'] + $match->guestTeam->getGoals();

                $guestColumns['tab_goals'] = $guest['tab_goals'] + $match->guestTeam->getGoals();
                $guestColumns['tab_goalsreceived'] = $guest['tab_goalsreceived'] + $match->homeTeam->getGoals();

                // assign points
                if ($match->homeTeam->getGoals() > $match->guestTeam->getGoals()) {
                        $homeColumns['tab_wins'] = $home['tab_wins'] + 1;

                        $homeColumns['tab_points'] = $home['tab_points'] + POINTS_WIN;

                        $guestColumns['tab_losses'] = $guest['tab_losses'] + 1;

                        $guestColumns['tab_points'] = $guest['tab_points'] + POINTS_LOSS;
                } else if ($match->homeTeam->getGoals() == $match->guestTeam->getGoals()) {
                        $homeColumns['tab_draws'] = $home['tab_draws'] + 1;

                        $homeColumns['tab_points'] = $home['tab_points'] + POINTS_DRAW;

                        $guestColumns['tab_draws'] = $guest['tab_draws'] + 1;

                        $guestColumns['tab_points'] = $guest['tab_points'] + POINTS_DRAW;
                } else {
                        $homeColumns['tab_losses'] = $home['tab_losses'] + 1;

                        $homeColumns['tab_points'] = $home['tab_points'] + POINTS_LOSS;

                        $guestColumns['tab_wins'] = $guest['tab_wins'] + 1;

                        $guestColumns['tab_points'] = $guest['tab_points'] + POINTS_WIN;
                }

                $this->_db->queryUpdate($homeColumns, $fromTable, $whereCondition, $homeParameters);
                $this->_db->queryUpdate($guestColumns, $fromTable, $whereCondition, $guestParameters);
        }

        private function creditSponsorPayments(SimulationMatch $match, SimulationTeam $team, $isHomeTeam, $teamIsWinner) {
                $isDraw = FALSE;
                $goalsFor = 0;
                $goalsAgainst = 0;
                $matchType = '';
                $isDraw = ($match->homeTeam->getGoals() === $match->guestTeam->getGoals());
                $isHome = ((int) $match->homeTeam->id === (int) $team->id);
                $goalsFor = $isHome ? (int) $match->homeTeam->getGoals() : (int) $match->guestTeam->getGoals();
                $goalsAgainst = $isHome ? (int) $match->guestTeam->getGoals() : (int) $match->homeTeam->getGoals();
                $matchType = trim((string) $match->type . ' ' . (string) $match->cupName);
                if (class_exists('SponsorsDataService')) {
                        $hasNew = SponsorsDataService::creditMatchSponsorPayouts(
                                $this->_websoccer,
                                $this->_db,
                                (int) $team->id,
                                (bool) $isHomeTeam,
                                (bool) $teamIsWinner,
                                (bool) $isDraw,
                                (int) $goalsFor,
                                (int) $goalsAgainst,
                                $matchType,
                                (int) $match->id
                        );
                        if ($hasNew) {
                                return;
                        }
                }

                $columns = 'S.name AS sponsor_name, b_spiel,b_heimzuschlag,b_sieg,T.sponsor_spiele AS sponsor_matches';
                $fromTable = 'verein AS T';
                $fromTable .= ' INNER JOIN sponsor AS S ON S.id = T.sponsor_id';
                $whereCondition = 'T.id = %d AND T.sponsor_spiele > 0';
                $result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $team->id);
                $sponsor = $result->fetch_array();
                $result->free();

                if (isset($sponsor['sponsor_matches'])) {
                        $amount = $sponsor['b_spiel'];

                        if ($isHomeTeam) {
                                $amount += $sponsor['b_heimzuschlag'];
                        }

                        if ($teamIsWinner) {
                                $amount += $sponsor['b_sieg'];
                        }

                        BankAccountDataService::creditAmount($this->_websoccer, $this->_db, $team->id,
                                $amount,
                                'match_sponsorpayment_subject',
                                $sponsor['sponsor_name']);

                        // update sponsor contract
                        $updatecolums['sponsor_spiele'] = max(0, $sponsor['sponsor_matches'] - 1);
                        if ($updatecolums['sponsor_spiele'] == 0) {
                                $updatecolums['sponsor_id'] = '';
                        }
                        $whereCondition = 'id = %d';
                        $fromTable = 'verein';
                        $this->_db->queryUpdate($updatecolums, $fromTable, $whereCondition, $team->id);
                }

        }

        private function updateUsers(SimulationMatch $match) {
                $highscoreWin = getConfig('highscore_win');
                $highscoreLoss = getConfig('highscore_loss');
                $highscoreDraw = getConfig('highscore_draw');

                $columns = 'U.id AS u_id, U.highscore AS highscore, U.fanbeliebtheit AS popularity';
                $fromTable = 'verein AS T';
                $fromTable .= ' INNER JOIN user AS U ON U.id = T.user_id';
                $whereCondition = 'T.id = %d';

                $result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $match->homeTeam->id);
                $homeUser = $result->fetch_array();
                $result->free();

                $updateTable = 'user';
                $updateCondition = 'id = %d';

                // make popularity dependent on strength
                $homeStrength = $match->homeTeam->computeTotalStrength($this->_websoccer, $match);
                $guestStrength = $match->guestTeam->computeTotalStrength($this->_websoccer, $match);

                // the strength difference between home and guest team in per cent. Positive value means, home team is stronger.
                if ($homeStrength) {
                        $homeGuestStrengthDiff = round(($homeStrength - $guestStrength) / $homeStrength * 100);
                } else {
                        $homeGuestStrengthDiff = 0;
                }

                // update user of home team
                if (!empty($homeUser['u_id']) && !$match->homeTeam->noFormationSet) {
                        if ($match->homeTeam->getGoals() > $match->guestTeam->getGoals()) {
                                $homeColumns['highscore'] = max(0, $homeUser['highscore'] + $highscoreWin);

                                // fans only get excited if team was not much stronger
                                $popFactor = 1.1;
                                if ($homeGuestStrengthDiff >= 20) {
                                        $popFactor = 1.05;
                                }

                                if (class_exists('StaffsDataService')) {
                                        $popFactor = StaffsDataService::adjustPopularityFactorForFanOfficer($this->_websoccer, $this->_db, $match->homeTeam->id, $popFactor);
                                }
                                $homeColumns['fanbeliebtheit'] = min(100, round($homeUser['popularity'] * $popFactor));

                                // badge applicable?
                                $goalsDiff = $match->homeTeam->getGoals() - $match->guestTeam->getGoals();
                                BadgesDataService::awardBadgeIfApplicable($this->_websoccer, $this->_db, $homeUser['u_id'], 'win_with_x_goals_difference', $goalsDiff);
                        } else if ($match->homeTeam->getGoals() == $match->guestTeam->getGoals()) {
                                $homeColumns['highscore'] = max(0, $homeUser['highscore'] + $highscoreDraw);

                                // fans react on strength difference.
                                $popFactor = 1.0;
                                if ($homeGuestStrengthDiff >= 20) {
                                        // if much stronger, they dislike it
                                        $popFactor = 0.95;
                                } else if ($homeGuestStrengthDiff <= -20) {
                                        // if much weaker, they like it! it is an achievement
                                        $popFactor = 1.05;
                                }

                                if (class_exists('StaffsDataService')) {
                                        $popFactor = StaffsDataService::adjustPopularityFactorForFanOfficer($this->_websoccer, $this->_db, $match->homeTeam->id, $popFactor);
                                }
                                $homeColumns['fanbeliebtheit'] = min(100, round($homeUser['popularity'] * $popFactor));
                        } else {
                                $homeColumns['highscore'] = max(0, $homeUser['highscore'] + $highscoreLoss);

                                // fans react on strength difference.
                                $popFactor = 0.95;
                                if ($homeGuestStrengthDiff >= 20) {
                                        // if much stronger, they dislike it even more
                                        $popFactor = 0.90;
                                } else if ($homeGuestStrengthDiff <= -20) {
                                        // if much weaker, it is ok for them
                                        $popFactor = 1.00;
                                }
                                if (class_exists('StaffsDataService')) {
                                        $popFactor = StaffsDataService::adjustPopularityFactorForFanOfficer($this->_websoccer, $this->_db, $match->homeTeam->id, $popFactor);
                                }
                                $homeColumns['fanbeliebtheit'] = max(1, round($homeUser['popularity'] * $popFactor));
                        }

                        if (!$match->homeTeam->isManagedByInterimManager) {
                                $this->_db->queryUpdate($homeColumns, $updateTable, $updateCondition, $homeUser['u_id']);
                        }

                        // send notification about soon ending contracts
                        if (isset($this->_teamsWithSoonEndingContracts[$match->homeTeam->id])) {
                                $this->notifyAboutSoonEndingContracts($homeUser['u_id'], $match->homeTeam->id);
                        }
                }

                $result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $match->guestTeam->id);
                $guestUser = $result->fetch_array();
                $result->free();

                if (!empty($guestUser['u_id']) && !$match->guestTeam->noFormationSet) {
                        if ($match->guestTeam->getGoals() > $match->homeTeam->getGoals()) {
                                // fans only get excited if team was not much stronger
                                $popFactor = 1.1;
                                if ($homeGuestStrengthDiff <= -20) {
                                        $popFactor = 1.05;
                                }

                                $guestColumns['highscore'] = max(0, $guestUser['highscore'] + $highscoreWin);
                                if (class_exists('StaffsDataService')) {
                                        $popFactor = StaffsDataService::adjustPopularityFactorForFanOfficer($this->_websoccer, $this->_db, $match->guestTeam->id, $popFactor);
                                }
                                $guestColumns['fanbeliebtheit'] = min(100, round($guestUser['popularity'] * $popFactor));

                                // badge applicable?
                                $goalsDiff = $match->guestTeam->getGoals() - $match->homeTeam->getGoals();
                                BadgesDataService::awardBadgeIfApplicable($this->_websoccer, $this->_db, $guestUser['u_id'], 'win_with_x_goals_difference', $goalsDiff);
                        } else if ($match->guestTeam->getGoals() == $match->homeTeam->getGoals()) {
                                // fans react on strength difference.
                                $popFactor = 1.0;
                                if ($homeGuestStrengthDiff <= -20) {
                                        // if much stronger, they dislike it
                                        $popFactor = 0.95;
                                } else if ($homeGuestStrengthDiff >= 20) {
                                        // if much weaker, they like it! it is an achievement
                                        $popFactor = 1.05;
                                }

                                $guestColumns['highscore'] = max(0, $guestUser['highscore'] + $highscoreDraw);
                                if (class_exists('StaffsDataService')) {
                                        $popFactor = StaffsDataService::adjustPopularityFactorForFanOfficer($this->_websoccer, $this->_db, $match->guestTeam->id, $popFactor);
                                }
                                $guestColumns['fanbeliebtheit'] = min(100, round($guestUser['popularity'] * $popFactor));
                        } else {
                                $guestColumns['highscore'] = max(0, $guestUser['highscore'] + $highscoreLoss);

                                // fans react on strength difference.
                                $popFactor = 0.95;
                                if ($homeGuestStrengthDiff <= -20) {
                                        // if much stronger, they dislike it even more
                                        $popFactor = 0.90;
                                } else if ($homeGuestStrengthDiff >= 20) {
                                        // if much weaker, it is ok for them
                                        $popFactor = 1.00;
                                }
                                if (class_exists('StaffsDataService')) {
                                        $popFactor = StaffsDataService::adjustPopularityFactorForFanOfficer($this->_websoccer, $this->_db, $match->guestTeam->id, $popFactor);
                                }
                                $guestColumns['fanbeliebtheit'] = max(1, round($guestUser['popularity'] * $popFactor));
                        }

                        if (!$match->guestTeam->isManagedByInterimManager) {
                                $this->_db->queryUpdate($guestColumns, $updateTable, $updateCondition, $guestUser['u_id']);
                        }

                        // send notification about soon ending contracts
                        if (isset($this->_teamsWithSoonEndingContracts[$match->guestTeam->id])) {
                                $this->notifyAboutSoonEndingContracts($guestUser['u_id'], $match->guestTeam->id);
                        }
                }
        }

        private function notifyAboutSoonEndingContracts($userId, $teamId) {

                NotificationsDataService::createNotification($this->_websoccer, $this->_db, $userId, 'notification_soon_ending_playercontracts',
                        '', 'soon_ending_playercontracts', 'myteam', null, $teamId);

                unset($this->_teamsWithSoonEndingContracts[$teamId]);
        }

        private function getFitnessFatigueReductionPct($teamId) {
                if (!class_exists('StaffsDataService') || !StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
                        return 0.0;
                }
                return (float) StaffsDataService::getFitnessFatigueReductionPct($this->_websoccer, $this->_db, (int) $teamId);
        }

        private function getFitnessRecoveryBonusPct($teamId) {
                if (!class_exists('StaffsDataService') || !StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
                        return 0.0;
                }
                return (float) StaffsDataService::getFitnessRecoveryBonusPct($this->_websoccer, $this->_db, (int) $teamId);
        }

        private function getPhysioReturnFormBonusPct($teamId) {
                if (!class_exists('StaffsDataService') || !StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
                        return 0.0;
                }
                return (float) StaffsDataService::getPhysioReturnFormBonusPct($this->_websoccer, $this->_db, (int) $teamId);
        }

        /**
         * Empty implementation since there are no data to update.
         *
         * @see ISimulatorObserver::onSubstitution()
         */
        public function onSubstitution(SimulationMatch $match, SimulationSubstitution $substitution) {
                // nothing to do here, just be compliant with API...
        }

}
?>
