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

/**
 * Helps considering whether a cup match needs to be extended
 * and helps generating matches.
 *
 * @author Ingo Hofmann
 */
class SimulationCupMatchHelper {

	/**
	 * Lädt cup_round + cup-Prämien für Weiterleitung nach Spielende (tolerant gegenüber TRIM/Name-Drift).
	 *
	 * @return array<string,mixed>|null
	 */
	private static function _fetchCupRoundRowForProgression(DbConnection $db, $cupName, $cupRound) {
		$cupName = trim((string) $cupName);
		$cupRound = trim((string) $cupRound);
		if ($cupName === '' || $cupRound === '') {
			return null;
		}
		$columns = array();
		$columns['C.id'] = 'cup_id';
		$columns['C.winner_award'] = 'cup_winner_award';
		$columns['C.second_award'] = 'cup_second_award';
		$columns['C.perround_award'] = 'cup_perround_award';
		$columns['R.id'] = 'round_id';
		$columns['R.finalround'] = 'is_finalround';
		$columns['R.name'] = 'round_name';
		$fromTable = 'cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id';

		$result = $db->querySelect($columns, $fromTable,
			"TRIM(C.name) = '%s' AND TRIM(R.name) = '%s'", array($cupName, $cupRound), 1);
		$round = $result->fetch_array();
		$result->free();
		if ($round) {
			return $round;
		}
		$cupId = 0;
		$r1 = $db->querySelect('id', 'cup', "name = '%s'", $cupName, 1);
		$row1 = $r1->fetch_array();
		$r1->free();
		if ($row1) {
			$cupId = (int) ($row1['id'] ?? 0);
		}
		if ($cupId < 1) {
			$r2 = $db->querySelect('id', 'cup', "TRIM(name) = '%s'", $cupName, 1);
			$row2 = $r2->fetch_array();
			$r2->free();
			if ($row2) {
				$cupId = (int) ($row2['id'] ?? 0);
			}
		}
		if ($cupId < 1) {
			$r3 = $db->querySelect(
				'C.id AS cid',
				'cup AS C INNER JOIN spiel AS S ON TRIM(C.name) = TRIM(S.pokalname)',
				"S.spieltyp = 'Pokalspiel' AND TRIM(S.pokalname) = '%s' GROUP BY C.id ORDER BY COUNT(*) DESC",
				array($cupName),
				1
			);
			$row3 = $r3->fetch_array();
			$r3->free();
			$cupId = (int) ($row3['cid'] ?? 0);
		}
		if ($cupId < 1) {
			return null;
		}
		$result = $db->querySelect($columns, $fromTable,
			'C.id = %d AND TRIM(R.name) = \'%s\'', array($cupId, $cupRound), 1);
		$round = $result->fetch_array();
		$result->free();
		return $round ? $round : null;
	}

	/**
	 * Kaputte K.-o.-Zeilen ohne echten Gegner (Heim oder Gast 0/NULL): würden sonst „already_fixtured“ / Quali-Rettung blockieren.
	 */
	private static function _purgeIncompleteKnockoutSpielForTeamInRound(DbConnection $db, $cupName, $seasonId, $roundName, $teamId) {
		$cupName = trim((string) $cupName);
		$roundName = trim((string) $roundName);
		$seasonId = (int) $seasonId;
		$teamId = (int) $teamId;
		if ($cupName === '' || $roundName === '' || $seasonId < 1 || $teamId < 1) {
			return;
		}
		$seasonFlex = ' AND (saison_id = %d OR saison_id IS NULL OR saison_id = \'\' OR saison_id = \'0\' OR saison_id = 0)';
		$db->queryDelete(
			'spiel',
			"spieltyp = 'Pokalspiel' AND TRIM(pokalname) = TRIM('%s') AND TRIM(pokalrunde) = TRIM('%s')"
				. ' AND (home_verein = %d OR gast_verein = %d)'
				. ' AND (IFNULL(home_verein,0) < 1 OR IFNULL(gast_verein,0) < 1)'
				. $seasonFlex,
			array($cupName, $roundName, $teamId, $teamId, $seasonId)
		);
	}

	/**
	 * Echte Pokal-Gruppenphase (Remis erlaubt, kein Verlängerungszwang): gesetzte Gruppe + Rundenname deutet auf Vorrunde/Gruppe.
	 * Legacy: Config <code>pokal_group_phase_legacy_nonempty_pokalgruppe = 1</code> → wie früher jedes nicht-leere pokalgruppe = Gruppe.
	 *
	 * @param SimulationMatch $match
	 * @return bool
	 */
	public static function allowsDrawWithoutDecider(SimulationMatch $match) {
		$rn = trim((string) $match->cupRoundName);
		$l = function_exists('mb_strtolower') ? mb_strtolower($rn, 'UTF-8') : strtolower($rn);
		$keywords = array('grupp', 'poule', 'group', 'liga phase', 'ligaphase', 'vorrunde');
		foreach ($keywords as $kw) {
			if (strpos($l, $kw) !== false) {
				return true;
			}
		}
		// Alte Gruppenrunden ohne aussagekräftigen Rundennamen bleiben nur dann
		// remisfähig, wenn tatsächlich eine Gruppe gespeichert ist.
		if (strlen(trim((string) $match->cupRoundGroup)) > 0
			&& (int) getConfig('pokal_group_phase_legacy_nonempty_pokalgruppe', 0) === 1) {
			return true;
		}
		return false;
	}

	/**
	 * Checks if the specified cup match requires after-time or penalty shooting, due to a draw. Also considering the result of
	 * a frst round if match is second-round match (will be detected automatically).
	 * It also automatically creates matches for a next round in case there is already a winner.
	 *
	 * @param WebSoccer $websoccer application context.
	 * @param DbConnection $db DB Connection.
	 * @param SimulationMatch $match match to check for.
	 * @return boolean TRUE if match has no winner, but needs one. FALSE is match can be completed.
	 */
	public static function checkIfExtensionIsRequired(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match) {

		// Gruppenphase (Tabellenmodus): Unentschieden möglich, keine Verlängerung.
		// K.-o.-Runden: bei Unentschieden immer Verlängerung, danach Elfmeterschießen (Simulator).
		// Wenn fälschlich `pokalgruppe` bei K.O. gesetzt ist, greift nur noch die echte Gruppen-Erkennung (Rundenname),
		// nicht mehr „jedes nicht-leere pokalgruppe = Gruppe“ (sonst fehlten Verlängerung/Elfer).
		if (self::allowsDrawWithoutDecider($match)) {
			return FALSE;
		}

		// check if there was a first round
		$columns['home_tore'] = 'home_goals';
		$columns['gast_tore'] = 'guest_goals';
		$columns['berechnet'] = 'is_simulated';

		$whereCondition = 'home_verein = %d AND gast_verein = %d AND TRIM(pokalname) = TRIM(\'%s\') AND TRIM(pokalrunde) = TRIM(\'%s\')';
		$result = $db->querySelect($columns,'spiel', $whereCondition,
				array($match->guestTeam->id, $match->homeTeam->id, trim((string) $match->cupName), trim((string) $match->cupRoundName)), 1);
		$otherRound = $result->fetch_array();
		$result->free();

		// case: this is the first round (of two). So no need to play extension time
		if (isset($otherRound['is_simulated']) && !$otherRound['is_simulated']) {
			return FALSE;
		}

		// case: there is no second match. So we need a winner here.
		if (!$otherRound) {

			// no winner
			if ($match->homeTeam->getGoals() == $match->guestTeam->getGoals()) {
				return TRUE;

				// home team won
			} elseif ($match->homeTeam->getGoals() > $match->guestTeam->getGoals()) {
				self::createNextRoundMatchAndPayAwards($websoccer, $db,
						$match->homeTeam->id, $match->guestTeam->id, $match->cupName, $match->cupRoundName, false, (int)$match->id);
				return FALSE;

				// guest team won
			} else {
				self::createNextRoundMatchAndPayAwards($websoccer, $db,
						$match->guestTeam->id, $match->homeTeam->id, $match->cupName, $match->cupRoundName, false, (int)$match->id);
				return FALSE;
			}
		}

		// get total result
		$totalHomeGoals = $match->homeTeam->getGoals();
		$totalGuestGoals = $match->guestTeam->getGoals();

		$totalHomeGoals += $otherRound['guest_goals'];
		$totalGuestGoals += $otherRound['home_goals'];

		$winnerTeam = null;
		$loserTeam = null;

		// home team won?
		if ($totalHomeGoals > $totalGuestGoals) {
			$winnerTeam =  $match->homeTeam;
			$loserTeam =  $match->guestTeam;
		// guest team
		} elseif ($totalHomeGoals < $totalGuestGoals) {
			$winnerTeam =  $match->guestTeam;
			$loserTeam =  $match->homeTeam;
		// same amount of goals, so check guest goals ('Auswärtstorregelung')
		} else {

			if ($otherRound['guest_goals'] > $match->guestTeam->getGoals()) {
				$winnerTeam =  $match->homeTeam;
				$loserTeam =  $match->guestTeam;
			} elseif ($otherRound['guest_goals'] < $match->guestTeam->getGoals()) {
				$winnerTeam =  $match->guestTeam;
				$loserTeam =  $match->homeTeam;

				// no winner
			} else {
				return TRUE;
			}

		}

		// we have a winner
		self::createNextRoundMatchAndPayAwards($websoccer, $db,
				$winnerTeam->id, $loserTeam->id, $match->cupName, $match->cupRoundName, false, (int)$match->id);
		return FALSE;
	}

	/**
	 * Pays configured cup round awards (such as per round or winner/second of final round)
	 * and creates actual matches for next cup round, if available.
	 *
	 * @param WebSoccer $websoccer application context.
	 * @param DbConnection $db DB Connection-
	 * @param int $winnerTeamId ID of winner team.
	 * @param int $loserTeamId ID of loser team.
	 * @param string $cupName matche's cup name.
	 * @param string $cupRound matche's cup round name.
	 * @param bool $routingOnly Nur K.-o.-Weiterleitung (Pending/Spiel anlegen), keine Prämien/Erfolge/Achievements.
	 */
	public static function createNextRoundMatchAndPayAwards(WebSoccer $websoccer, DbConnection $db,
			$winnerTeamId, $loserTeamId, $cupName, $cupRound, $routingOnly = false, int $matchId = 0) {

		$round = self::_fetchCupRoundRowForProgression($db, $cupName, $cupRound);

		// do nothing if no round is configured
		if (!$round) {
			return;
		}

		if ($routingOnly) {
			if (!empty($round['is_finalround'])) {
				return;
			}
			self::_routeCupWinnersToNextFixtures($websoccer, $db, $winnerTeamId, $loserTeamId, $cupName, $round);
			return;
		}

		require_once __DIR__.'/services/NationalCupSeasonAwards.class.php';
        $internationalCode=RmdCompetitionRewards::ready($db)?InternationalCompetitionService::competitionCodeFromCupName($cupName):'';
        $internationalSeason=$internationalCode?(int)(RmdSpotlightService::query($db,'SELECT saison_id FROM spiel WHERE id=?',[$matchId])[0]['saison_id']??0):0;
		$legacyAwards = !NationalCupSeasonAwards::manages($db,$matchId)
            && (!$internationalCode || !RmdCompetitionRewards::snapshot($db,$internationalSeason,'international',$internationalCode));
		// credit per round award
		if ($legacyAwards && $round['cup_perround_award']) {
			BankAccountDataService::creditAmount($websoccer, $db, $winnerTeamId, $round['cup_perround_award'],
				'cup_cuproundaward_perround_subject', $cupName);
			BankAccountDataService::creditAmount($websoccer, $db, $loserTeamId, $round['cup_perround_award'],
				'cup_cuproundaward_perround_subject', $cupName);
		}

		// Bonus: upset win against clearly stronger opponent (national cup immersion).
		// Uses club strength as a simple proxy; can be tuned via config.
		$upsetBonus = (int) getConfig('national_cup_upset_bonus', 50000);
		$upsetDiff = (int) getConfig('national_cup_upset_strength_diff', 8);
		if ($legacyAwards && $upsetBonus > 0 && $upsetDiff > 0) {
			try {
				$rw = $db->querySelect('strength', 'verein', 'id = %d', $winnerTeamId, 1);
				$wrow = $rw->fetch_array();
				$rw->free();
				$rl = $db->querySelect('strength', 'verein', 'id = %d', $loserTeamId, 1);
				$lrow = $rl->fetch_array();
				$rl->free();
				$sw = (int) ($wrow['strength'] ?? 0);
				$sl = (int) ($lrow['strength'] ?? 0);
				if (($sl - $sw) >= $upsetDiff) {
					BankAccountDataService::creditAmount($websoccer, $db, $winnerTeamId, $upsetBonus,
						'national_cup_upset_bonus_subject', $cupName);
				}
			} catch (\Throwable $e) {
				// ignore
			}
		}

		$result = $db->querySelect('user_id', 'verein', 'id = %d', $winnerTeamId);
		$winnerclub = $result->fetch_array();
		$result->free();

		$result = $db->querySelect('user_id', 'verein', 'id = %d', $loserTeamId);
		$loserclub = $result->fetch_array();
		$result->free();

		// create achievement log
		$now = getNowAsTimestamp();
		if ($winnerclub['user_id']) {
			$db->queryInsert(array(
					'user_id' => $winnerclub['user_id'],
					'team_id' => $winnerTeamId,
					'cup_round_id' => $round['round_id'],
					'date_recorded' => $now
			),'achievement');
		}

		if ($loserclub['user_id']) {
			$db->queryInsert(array(
					'user_id' => $loserclub['user_id'],
					'team_id' => $loserTeamId,
					'cup_round_id' => $round['round_id'],
					'date_recorded' => $now
			),'achievement');
		}


		// was final round?
		if ($round['is_finalround']) {

			// credit awards
			if ($legacyAwards && $round['cup_winner_award']) {
				BankAccountDataService::creditAmount($websoccer, $db, $winnerTeamId, $round['cup_winner_award'],
					'cup_cuproundaward_winner_subject', $cupName);
			}
			if ($legacyAwards && $round['cup_second_award']) {
				BankAccountDataService::creditAmount($websoccer, $db, $loserTeamId, $round['cup_second_award'],
					'cup_cuproundaward_second_subject', $cupName);
			}

			// Final participation bonus (both finalists).
			$finalBonus = (int) getConfig('national_cup_final_participation_bonus', 500000);
			if ($legacyAwards && $finalBonus > 0) {
				BankAccountDataService::creditAmount($websoccer, $db, $winnerTeamId, $finalBonus,
					'national_cup_final_bonus_subject', $cupName);
				BankAccountDataService::creditAmount($websoccer, $db, $loserTeamId, $finalBonus,
					'national_cup_final_bonus_subject', $cupName);
			}

			// update 'winner flag' of cup
			$db->queryUpdate(array('winner_id' => $winnerTeamId),'cup',
					'id = %d', $round['cup_id']);
			if (class_exists('FanEcosystemService')) {
				FanEcosystemService::recordTitle(
					$db,
					$winnerTeamId,
					'national_cup',
					'national-cup:' . (int) $round['cup_id'] . ($legacyAwards ? '' : ':match:'.$matchId),
					array('cup_id' => (int) $round['cup_id'], 'cup_name' => $cupName)
				);
			}

			// award badge
			if ($winnerclub['user_id']) {
				BadgesDataService::awardBadgeIfApplicable($websoccer, $db, $winnerclub['user_id'], 'cupwinner');
			}

			if (class_exists('PlayerConfidenceService')) {
				PlayerConfidenceService::ensureSchema($db);
				$titleStr = (int) getConfig('sim_confidence_evt_title');
				$flGames = max(1, (int) getConfig('sim_confidence_evt_final_loss_games'));
				$flStr = (int) getConfig('sim_confidence_evt_final_loss');
				$rWin = $db->querySelect('id', 'spieler', 'verein_id = %d AND status = 1', $winnerTeamId);
				while ($rw = $rWin->fetch_array()) {
					PlayerConfidenceService::addEffect($db, (int) $rw['id'], 'cup_title', $titleStr, 0, TRUE);
				}
				$rWin->free();
				$rLos = $db->querySelect('id', 'spieler', 'verein_id = %d AND status = 1', $loserTeamId);
				while ($rl = $rLos->fetch_array()) {
					PlayerConfidenceService::addEffect($db, (int) $rl['id'], 'cup_final_loss', $flStr, $flGames, FALSE);
				}
				$rLos->free();
			}


		// create matches for next round
		} else {
			// Semifinal bonus (reaching the semifinal; paid when the match is played).
			// Detect by round name containing "Halbfinale".
			$semiBonus = (int) getConfig('national_cup_semifinal_bonus', 250000);
			if ($legacyAwards && $semiBonus > 0 && isset($round['round_name']) && stripos((string) $round['round_name'], 'halb') !== false) {
				BankAccountDataService::creditAmount($websoccer, $db, $winnerTeamId, $semiBonus,
					'national_cup_semifinal_bonus_subject', $cupName);
				BankAccountDataService::creditAmount($websoccer, $db, $loserTeamId, $semiBonus,
					'national_cup_semifinal_bonus_subject', $cupName);
			}

			self::_routeCupWinnersToNextFixtures($websoccer, $db, $winnerTeamId, $loserTeamId, $cupName, $round);
		}
	}

	/**
	 * Fehlende Weiterleitung eines Qualifikationssiegers (idempotent, ohne Prämien).
	 * Bestehende Ergebnisse und bereits angelegte nächste Runde bleiben unverändert.
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param int $seasonId
	 * @param array $matchRow Zeile spiel (home_verein, gast_verein, home_tore, gast_tore, pokalname, pokalrunde, berechnet)
	 * @return array{status:string,reason:string}
	 */
	public static function routeQualificationWinnerIfMissing(WebSoccer $websoccer, DbConnection $db, $seasonId, array $matchRow) {
		$rn = trim((string) ($matchRow['pokalrunde'] ?? ''));
		$aliases = class_exists('NationalCupService') ? NationalCupService::qualificationRoundNamesForMatching() : array('Qualifikation');
		foreach ($aliases as $a) {
			if (strcasecmp($rn, trim((string) $a)) === 0) {
				return self::routeKnockoutRoundWinnerIfMissing($websoccer, $db, $seasonId, $matchRow, $rn);
			}
		}
		return array('status' => 'skip', 'reason' => 'not_quali');
	}

	/**
	 * Fehlende Weiterleitung eines K.-o.-Siegers aus einer beliebigen Runde (idempotent, ohne Prämien).
	 *
	 * @param string|null $onlyRoundName Wenn gesetzt (z. B. „Qualifikation“), nur diese Runde; sonst Runde aus <code>$matchRow</code>.
	 * @return array{status:string,reason:string}
	 */
	public static function routeKnockoutRoundWinnerIfMissing(WebSoccer $websoccer, DbConnection $db, $seasonId, array $matchRow, $onlyRoundName = null) {
		$seasonId = (int) $seasonId;
		$cupName = trim((string) ($matchRow['pokalname'] ?? ''));
		$rname = trim((string) ($matchRow['pokalrunde'] ?? ''));
		if ($cupName === '' || $rname === '') {
			return array('status' => 'skip', 'reason' => 'no_cup_or_round');
		}
		if ($onlyRoundName !== null && strcasecmp($rname, trim((string) $onlyRoundName)) !== 0) {
			return array('status' => 'skip', 'reason' => 'not_quali');
		}
		if ((string) ($matchRow['berechnet'] ?? '0') !== '1') {
			return array('status' => 'skip', 'reason' => 'not_played');
		}
		$h = (int) ($matchRow['home_tore'] ?? 0);
		$g = (int) ($matchRow['gast_tore'] ?? 0);
		$winner = (int) ($matchRow['winner_team_id'] ?? 0);
		if ($winner < 1 && $h === $g) {
			return array('status' => 'skip', 'reason' => 'draw');
		}
		if ($winner < 1) {
			$winner = ($h > $g) ? (int) ($matchRow['home_verein'] ?? 0) : (int) ($matchRow['gast_verein'] ?? 0);
		}
		$loser = ($winner === (int) ($matchRow['home_verein'] ?? 0))
			? (int) ($matchRow['gast_verein'] ?? 0)
			: (int) ($matchRow['home_verein'] ?? 0);
		if ($winner < 1 || $loser < 1) {
			return array('status' => 'skip', 'reason' => 'bad_team');
		}
		$round = self::_fetchCupRoundRowForProgression($db, $cupName, $rname);
		if (!$round || !empty($round['is_finalround'])) {
			return array('status' => 'skip', 'reason' => 'no_round');
		}
		$columns = 'id,firstround_date,secondround_date,name';
		$result = $db->querySelect($columns, 'cup_round', 'from_winners_round_id = %d', $round['round_id'], 1);
		$winnerRound = $result->fetch_array();
		$result->free();
		if (!isset($winnerRound['id'])) {
			return array('status' => 'skip', 'reason' => 'no_next_round');
		}
		$nextRoundId = (int) $winnerRound['id'];
		$nextRoundName = trim((string) ($winnerRound['name'] ?? ''));
		if ($nextRoundName === '') {
			return array('status' => 'skip', 'reason' => 'no_next_round_name');
		}
		self::_purgeIncompleteKnockoutSpielForTeamInRound($db, $cupName, $seasonId, $nextRoundName, $winner);
		// Zuerst echte Ansetzung prüfen — sonst bleibt ggf. ein alter Pending-Eintrag, und flushCupRoundPendingPairings
		// legt ein **zweites** offenes Spiel für denselben Verein an (Punkt-8-Explosion).
		$ex = $db->querySelect('id', 'spiel',
			"spieltyp = 'Pokalspiel' AND TRIM(pokalname) = TRIM('%s') AND TRIM(pokalrunde) = TRIM('%s') AND (home_verein = %d OR gast_verein = %d)"
				. ' AND home_verein > 0 AND gast_verein > 0'
				. " AND (saison_id = %d OR saison_id IS NULL OR saison_id = '' OR saison_id = '0' OR saison_id = 0)",
			array($cupName, $nextRoundName, $winner, $winner, $seasonId), 1);
		$mrow = $ex->fetch_array();
		$ex->free();
		if ($mrow) {
			$db->queryDelete('cup_round_pending', 'cup_round_id = %d AND team_id = %d', array($nextRoundId, $winner));
			return array('status' => 'ok', 'reason' => 'already_fixtured');
		}
		$pend = $db->querySelect('team_id', 'cup_round_pending', 'cup_round_id = %d AND team_id = %d',
			array($nextRoundId, $winner), 1);
		$prow = $pend->fetch_array();
		$pend->free();
		if ($prow) {
			return array('status' => 'ok', 'reason' => 'already_pending');
		}
		self::createNextRoundMatchAndPayAwards($websoccer, $db, $winner, $loser, $cupName, $rname, true);
		return array('status' => 'routed', 'reason' => 'inserted');
	}

	/**
	 * K.-o.-Sieger aus jeder Runde, die in der Folgerunde weder als vollständiges <code>spiel</code> noch in <code>cup_round_pending</code>
	 * vorkommen, nachträglich in die Warteschlange der Folgerunde setzen (Reparatur nach kaputter Auslosung / Routing).
	 * Deckt u. a. Qualifikation → Hauptrunde und „Runde 1“ → „Achtelfinale“ ab.
	 *
	 * @return int Anzahl neu eingefügter Pending-Zeilen
	 */
	private static function rescueMissingQualificationWinnersToPending(DbConnection $db, $seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = trim((string) $cupName);
		if ($seasonId < 1 || $cupName === '') {
			return 0;
		}
		$cupId = 0;
		$r1 = $db->querySelect('id', 'cup', "name = '%s'", $cupName, 1);
		$row1 = $r1->fetch_array();
		$r1->free();
		if ($row1) {
			$cupId = (int) ($row1['id'] ?? 0);
		}
		if ($cupId < 1) {
			$r2 = $db->querySelect('id', 'cup', "TRIM(name) = '%s'", $cupName, 1);
			$row2 = $r2->fetch_array();
			$r2->free();
			if ($row2) {
				$cupId = (int) ($row2['id'] ?? 0);
			}
		}
		if ($cupId < 1) {
			return 0;
		}
		$r = $db->querySelect('id,name', 'cup_round', 'cup_id = %d ORDER BY id ASC', $cupId);
		$rounds = array();
		while ($row = $r->fetch_array()) {
			$rounds[] = $row;
		}
		$r->free();
		$n = count($rounds);
		if ($n < 2) {
			return 0;
		}
		$inserted = 0;
		$seasonFlex = ' AND (saison_id = %d OR saison_id IS NULL OR saison_id = \'\' OR saison_id = \'0\' OR saison_id = 0)';
		for ($i = 0; $i < $n - 1; $i++) {
			$prevRoundName = trim((string) ($rounds[$i]['name'] ?? ''));
			$nextRoundId = (int) ($rounds[$i + 1]['id'] ?? 0);
			$nextRoundName = trim((string) ($rounds[$i + 1]['name'] ?? ''));
			if ($prevRoundName === '' || $nextRoundId < 1 || $nextRoundName === '') {
				continue;
			}
			if (class_exists('MatchesDataService', false)
					&& MatchesDataService::pokalRoundUsesNonEmptyGroups($db, $cupName, $seasonId, $prevRoundName)) {
				continue;
			}
			$res = $db->querySelect(
				'id,home_verein,gast_verein,home_tore,gast_tore,winner_team_id',
				'spiel',
				"spieltyp = 'Pokalspiel' AND TRIM(pokalname) = TRIM('%s') AND TRIM(pokalrunde) = TRIM('%s') AND berechnet = '1'"
					. $seasonFlex . ' ORDER BY id ASC',
				array($cupName, $prevRoundName, $seasonId)
			);
			while ($row = $res->fetch_array()) {
				$h = (int) ($row['home_tore'] ?? 0);
				$g = (int) ($row['gast_tore'] ?? 0);
				$winner = (int) ($row['winner_team_id'] ?? 0);
				if ($winner < 1 && $h === $g) {
					continue;
				}
				if ($winner < 1) {
					$winner = ($h > $g) ? (int) ($row['home_verein'] ?? 0) : (int) ($row['gast_verein'] ?? 0);
				}
				if ($winner < 1) {
					continue;
				}
				self::_purgeIncompleteKnockoutSpielForTeamInRound($db, $cupName, $seasonId, $nextRoundName, $winner);
				$ex = $db->querySelect(
					'id',
					'spiel',
					"spieltyp = 'Pokalspiel' AND TRIM(pokalname) = TRIM('%s') AND TRIM(pokalrunde) = TRIM('%s') AND (home_verein = %d OR gast_verein = %d)"
						. ' AND home_verein > 0 AND gast_verein > 0'
						. $seasonFlex,
					array($cupName, $nextRoundName, $winner, $winner, $seasonId),
					1
				);
				$m = $ex ? $ex->fetch_array() : null;
				if ($ex) {
					$ex->free();
				}
				if ($m) {
					continue;
				}
				$pend = $db->querySelect('team_id', 'cup_round_pending', 'cup_round_id = %d AND team_id = %d', array($nextRoundId, $winner), 1);
				$pr = $pend ? $pend->fetch_array() : null;
				if ($pend) {
					$pend->free();
				}
				if ($pr) {
					continue;
				}
				$db->queryInsert(array(
					'team_id' => (string) $winner,
					'cup_round_id' => (string) $nextRoundId
				), 'cup_round_pending');
				$inserted++;
			}
			$res->free();
		}
		return $inserted;
	}

	/**
	 * Alle gewerteten K.-o.-Spiele eines Pokals durchgehen (Reihenfolge <code>cup_round.id</code>) und fehlendes Routing nachziehen.
	 * Anschließend: noch in <code>cup_round_pending</code> wartende Paare ohne erneutes Sieger-Routing zusammenführen.
	 *
	 * @return array{routed:int,already:int,skipped:int,paired_pending:int,byes_reseeded:int,rescued_quali_pending:int} rescued_quali_pending = fehlende Sieger über alle benachbarten Runden (Schlüssel aus Kompatibilität)
	 */
	public static function rerouteAllCupKnockoutWinnersIfMissing(WebSoccer $websoccer, DbConnection $db, $seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = trim((string) $cupName);
		$out = array('routed' => 0, 'already' => 0, 'skipped' => 0, 'paired_pending' => 0, 'byes_reseeded' => 0, 'rescued_quali_pending' => 0);
		if ($seasonId < 1 || $cupName === '') {
			return $out;
		}
		$cupId = 0;
		$r1 = $db->querySelect('id', 'cup', "name = '%s'", $cupName, 1);
		$row1 = $r1->fetch_array();
		$r1->free();
		if ($row1) {
			$cupId = (int) ($row1['id'] ?? 0);
		}
		if ($cupId < 1) {
			$r2 = $db->querySelect('id', 'cup', "TRIM(name) = '%s'", $cupName, 1);
			$row2 = $r2->fetch_array();
			$r2->free();
			if ($row2) {
				$cupId = (int) ($row2['id'] ?? 0);
			}
		}
		if ($cupId < 1) {
			return $out;
		}
		$rr = $db->querySelect('name', 'cup_round', 'cup_id = %d ORDER BY id ASC', $cupId);
		$roundNames = array();
		while ($rw = $rr->fetch_array()) {
			$nm = trim((string) ($rw['name'] ?? ''));
			if ($nm !== '') {
				$roundNames[] = $nm;
			}
		}
		$rr->free();

		// Kein zweites Argument false: sonst lädt der Autoloader NationalCupService nicht
		// (fix-cup-matches lädt nur SimulationCupMatchHelper) → Freilos bliebe immer 0.
		if (class_exists('NationalCupService')) {
			$out['byes_reseeded'] = NationalCupService::resyncByeTeamsIntoMainRoundPendingForCupAndSeason($db, $seasonId, $cupId);
		}
		$out['rescued_quali_pending'] = self::rescueMissingQualificationWinnersToPending($db, $seasonId, $cupName);
		self::_purgeCupRoundPendingAgainstOpenFixturesAllRounds($db, $cupName, $seasonId, $cupId);

		$seasonFlexReroute = ' AND (saison_id = %d OR saison_id IS NULL OR saison_id = \'\' OR saison_id = \'0\' OR saison_id = 0)';
		foreach ($roundNames as $rn) {
			$res = $db->querySelect(
				'id,home_verein,gast_verein,home_tore,gast_tore,winner_team_id,pokalname,pokalrunde,berechnet',
				'spiel',
				"spieltyp = 'Pokalspiel' AND TRIM(pokalname) = TRIM('%s') AND TRIM(pokalrunde) = '%s' AND berechnet = '1'"
					. $seasonFlexReroute . ' ORDER BY id ASC',
				array($cupName, $rn, $seasonId)
			);
			while ($row = $res->fetch_array()) {
				$one = self::routeKnockoutRoundWinnerIfMissing($websoccer, $db, $seasonId, $row, null);
				if ($one['status'] === 'routed') {
					$out['routed']++;
				} elseif ($one['status'] === 'ok') {
					$out['already']++;
				} else {
					$out['skipped']++;
				}
			}
			$res->free();
		}
		$rd = $db->querySelect('id,name,firstround_date,secondround_date', 'cup_round', 'cup_id = %d ORDER BY id ASC', $cupId);
		while ($rrow = $rd->fetch_array()) {
			$rid = (int) ($rrow['id'] ?? 0);
			$rnm = trim((string) ($rrow['name'] ?? ''));
			if ($rid < 1 || $rnm === '') {
				continue;
			}
			$fd = (int) ($rrow['firstround_date'] ?? 0);
			if ($fd < 1) {
				$fd = getNowAsTimestamp();
			}
			$sd = trim((string) ($rrow['secondround_date'] ?? ''));
			$out['paired_pending'] += self::flushCupRoundPendingPairings($websoccer, $db, $cupName, $seasonId, $rid, $rnm, $fd, $sd);
		}
		$rd->free();
		return $out;
	}

	/**
	 * Entfernt Pending-Zeilen, für die es in derselben Pokalrunde schon ein **offenes** Zweier-Spiel gibt.
	 * Verhindert Doppel-Ansetzungen, wenn Rettung/Routing und Warteschlange auseinanderlaufen.
	 */
	private static function _purgeCupRoundPendingForTeamsAlreadyFixtured(DbConnection $db, $cupName, $seasonId, $roundId, $roundName) {
		$pendingTable = 'cup_round_pending';
		$roundId = (int) $roundId;
		$seasonId = (int) $seasonId;
		$cupName = trim((string) $cupName);
		$roundName = trim((string) $roundName);
		if ($roundId < 1 || $cupName === '' || $roundName === '') {
			return;
		}
		$workSid = $seasonId > 0 ? $seasonId : (int) self::_dominantPokalSeasonIdForCupName($db, $cupName);
		if ($workSid < 1) {
			return;
		}
		$seasonFlex = ' AND (saison_id = %d OR saison_id IS NULL OR saison_id = \'\' OR saison_id = \'0\' OR saison_id = 0)';
		$pr = $db->querySelect('team_id', $pendingTable, 'cup_round_id = %d', array($roundId), 500);
		while ($row = $pr->fetch_array()) {
			$tid = (int) ($row['team_id'] ?? 0);
			if ($tid < 1) {
				continue;
			}
			$ex = $db->querySelect(
				'id',
				'spiel',
				"spieltyp = 'Pokalspiel' AND TRIM(pokalname) = TRIM('%s') AND TRIM(pokalrunde) = TRIM('%s')"
					. " AND (berechnet IS NULL OR berechnet = '' OR berechnet = '0')"
					. ' AND home_verein > 0 AND gast_verein > 0'
					. ' AND (home_verein = %d OR gast_verein = %d)'
					. $seasonFlex,
				array($cupName, $roundName, $tid, $tid, $workSid),
				1
			);
			$hit = $ex ? $ex->fetch_array() : null;
			if ($ex) {
				$ex->free();
			}
			if ($hit) {
				$db->queryDelete($pendingTable, 'cup_round_id = %d AND team_id = %d', array($roundId, $tid));
			}
		}
		$pr->free();
	}

	private static function _purgeCupRoundPendingAgainstOpenFixturesAllRounds(DbConnection $db, $cupName, $seasonId, $cupId) {
		$cupId = (int) $cupId;
		if ($cupId < 1) {
			return;
		}
		$rd = $db->querySelect('id,name', 'cup_round', 'cup_id = %d ORDER BY id ASC', $cupId);
		while ($rrow = $rd->fetch_array()) {
			$rid = (int) ($rrow['id'] ?? 0);
			$rnm = trim((string) ($rrow['name'] ?? ''));
			if ($rid < 1 || $rnm === '') {
				continue;
			}
			self::_purgeCupRoundPendingForTeamsAlreadyFixtured($db, $cupName, $seasonId, $rid, $rnm);
		}
		$rd->free();
	}

	/**
	 * Verbleibende Einträge in <code>cup_round_pending</code> paarweise zu <code>spiel</code>-Zeilen verarbeiten (Reparatur).
	 *
	 * @return int Anzahl neu angelegter Erstspiele (bei Zwei-Runden-Setup ohne Rückrunden-Zählung)
	 */
	public static function flushCupRoundPendingPairings(WebSoccer $websoccer, DbConnection $db, $cupName, $seasonId,
			$roundId, $roundName, $firstRoundDate, $secondRoundDate) {
		$roundId = (int) $roundId;
		$cupName = trim((string) $cupName);
		$roundName = trim((string) $roundName);
		$seasonId = (int) $seasonId;
		if ($roundId < 1 || $cupName === '' || $roundName === '' || $seasonId < 1) {
			return 0;
		}
		self::_purgeCupRoundPendingForTeamsAlreadyFixtured($db, $cupName, $seasonId, $roundId, $roundName);
		$created = 0;
		$guard = 0;
		while ($guard < 256) {
			$guard++;
			$cntRes = $db->querySelect('COUNT(*) AS c', 'cup_round_pending', 'cup_round_id = %d', array($roundId), 1);
			$crow = $cntRes ? $cntRes->fetch_array() : null;
			if ($cntRes) {
				$cntRes->free();
			}
			$cnt = $crow ? (int) ($crow['c'] ?? 0) : 0;
			if ($cnt < 2) {
				break;
			}
			$tRes = $db->querySelect('team_id', 'cup_round_pending', 'cup_round_id = %d ORDER BY team_id ASC', array($roundId), 1);
			$trow = $tRes ? $tRes->fetch_array() : null;
			if ($tRes) {
				$tRes->free();
			}
			$tid = $trow ? (int) ($trow['team_id'] ?? 0) : 0;
			if ($tid < 1) {
				break;
			}
			self::createMatchForTeamAndRound($websoccer, $db, $tid, $roundId, $firstRoundDate, $secondRoundDate, $cupName, $roundName);
			$created++;
		}
		return $created;
	}

	/**
	 * @param array<string,mixed> $round Zeile von _fetchCupRoundRowForProgression
	 */
	private static function _routeCupWinnersToNextFixtures(WebSoccer $websoccer, DbConnection $db,
			$winnerTeamId, $loserTeamId, $cupName, array $round) {

		$columns = 'id,firstround_date,secondround_date,name';
		$fromTable = 'cup_round';

		$result = $db->querySelect($columns, $fromTable, 'from_winners_round_id = %d', $round['round_id'], 1);
		$winnerRound = $result->fetch_array();
		$result->free();

		if (isset($winnerRound['id'])) {
			self::createMatchForTeamAndRound($websoccer, $db, $winnerTeamId, $winnerRound['id'],
					$winnerRound['firstround_date'], $winnerRound['secondround_date'], $cupName, $winnerRound['name']);
		}

		$result = $db->querySelect($columns, $fromTable, 'from_loosers_round_id = %d', $round['round_id'], 1);
		$loserRound = $result->fetch_array();
		$result->free();

		if (isset($loserRound['id'])) {
			$winnerNextId = isset($winnerRound['id']) ? (int) $winnerRound['id'] : 0;
			$loserNextId = (int) $loserRound['id'];
			if ($loserNextId > 0 && $loserNextId !== $winnerNextId) {
				self::createMatchForTeamAndRound($websoccer, $db, $loserTeamId, $loserRound['id'],
						$loserRound['firstround_date'], $loserRound['secondround_date'], $cupName, $loserRound['name']);
			}
		}
	}

	public static function checkIfMatchIsLastMatchOfGroupRoundAndCreateFollowingMatches(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match) {

		if (!strlen($match->cupRoundGroup)) {
			return;
		}

		// check if there are any open matches in this round
		$result = $db->querySelect('COUNT(*) AS hits','spiel',
				'berechnet = \'0\' AND pokalname = \'%s\' AND pokalrunde = \'%s\' AND id != %d',
				array($match->cupName, $match->cupRoundName, $match->id));
		$openMatches = $result->fetch_array();
		$result->free();

		// there are still matches to simulate, so wait until all potential opponents are available
		if (isset($openMatches['hits']) && $openMatches['hits']) {
			return;
		}

		// get configurations for next round
		$columns = array();
		$columns['N.cup_round_id'] = 'round_id';
		$columns['N.groupname'] = 'groupname';
		$columns['N.rank'] = 'rank';
		$columns['N.target_cup_round_id'] = 'target_cup_round_id';

		$fromTable = 'cup_round_group_next AS N';
		$fromTable .= ' INNER JOIN cup_round AS R ON N.cup_round_id = R.id';
		$fromTable .= ' INNER JOIN cup AS C ON R.cup_id = C.id';
		$result = $db->querySelect($columns, $fromTable, 'C.name = \'%s\' AND R.name = \'%s\'',
				array($match->cupName, $match->cupRoundName));

		$nextConfigs = array();
		while ($nextConfig = $result->fetch_array()) {
			$nextConfigs[$nextConfig['groupname']]['' . $nextConfig['rank']] = $nextConfig['target_cup_round_id'];
			$roundId = $nextConfig['round_id'];
		}
		$result->free();

		// get teams of each group for next rounds
		$nextRoundTeams = array();
		foreach ($nextConfigs as $groupName => $rankings) {
			$teamsInGroup = CupsDataService::getTeamsOfCupGroupInRankingOrder($websoccer, $db, $roundId, $groupName);

			for ($teamRank = 1; $teamRank <= count($teamsInGroup); $teamRank++) {

				$configIndex = '' . $teamRank;
				if (isset($rankings[$configIndex])) {
					$team = $teamsInGroup[$teamRank - 1];
					$targetRound = $rankings[$configIndex];

					$nextRoundTeams[$targetRound][] = $team['id'];
				}
			}
		}

		// create matches
		$type = 'Pokalspiel';

		foreach ($nextRoundTeams as $nextRoundId => $teamIds) {

			// get round info
			$result = $db->querySelect('name,firstround_date,secondround_date','cup_round',
					'id = %d', $nextRoundId);
			$roundInfo = $result->fetch_array();
			$result->free();
			if (!$roundInfo) {
				continue;
			}

			$matchSeason=(int)(FmtvService::rows($db,'SELECT saison_id FROM spiel WHERE id=?',[(int)$match->id])[0]['saison_id']??0);
			$broadcast=FmtvService::reserve($db,$matchSeason,(string)$match->cupName,(string)$roundInfo['name'],
				(int)$roundInfo['firstround_date'],intdiv(count($teamIds),2));
			$plan=[];
			$teams = $teamIds;
			shuffle($teams);
			while (count($teams) > 1) {
				$homeTeam = array_pop($teams);
				$guestTeam = array_pop($teams);

				// create first round
				$plan[]=array(
						'spieltyp' => $type,
						'pokalname' => $match->cupName,
						'pokalrunde' => $roundInfo['name'],
						'home_verein' => $homeTeam,
						'gast_verein' => $guestTeam,
						'datum' => $roundInfo['firstround_date'],
						'saison_id'=>$matchSeason?:null,
				);

				// create second round
				if ($roundInfo['secondround_date']) {
					$plan[]=array(
							'_return'=>1,'spieltyp' => $type,
							'pokalname' => $match->cupName,
							'pokalrunde' => $roundInfo['name'],
							'home_verein' => $guestTeam,
							'gast_verein' => $homeTeam,
							'datum' => $roundInfo['secondround_date'],
							'saison_id'=>$matchSeason?:null,
					);
				}
			}
			if ($broadcast) {
				FmtvService::locked($db,$broadcast,static function () use ($db,$broadcast,$plan) {
					if (!FmtvService::nativeCount($db,$broadcast)) FmtvService::stage($db,$broadcast,$plan);
				});
			} else {
				RmdForumDraw::saveNativeFixtures($db,$matchSeason,(string)$match->cupName,(string)$roundInfo['name'],$plan);
			}
		}
	}

	/**
	 * Dominante saison_id für Pokalnamen (wie MatchesDataService, ohne harte Abhängigkeit).
	 *
	 * @return int
	 */
	private static function _dominantPokalSeasonIdForCupName(DbConnection $db, $cupName) {
		$cupName = trim((string) $cupName);
		if ($cupName === '') {
			return 0;
		}
		if (class_exists('MatchesDataService', false)) {
			try {
				$n = (int) MatchesDataService::resolveDominantPokalSeasonIdForCup($db, $cupName);
				if ($n > 0) {
					return $n;
				}
			} catch (\Throwable $e) {
				// ignore
			}
		}
		$cn = $db->connection->real_escape_string($cupName);
		$sql = "SELECT saison_id FROM spiel WHERE spieltyp = 'Pokalspiel' AND TRIM(COALESCE(pokalname,'')) = '{$cn}'"
			. " GROUP BY saison_id ORDER BY COUNT(*) DESC, MIN(id) ASC LIMIT 1";
		$q = @$db->connection->query($sql);
		if ($q && ($row = $q->fetch_array())) {
			$q->free();
			return (int) ($row['saison_id'] ?? 0);
		}
		if ($q) {
			$q->free();
		}
		return 0;
	}

	/**
	 * Verlierer eindeutig entschiedener, bereits gewerteter Pokal-Einzelspiele (kein Unentschieden).
	 *
	 * @return array<int,int> team_id => 1
	 */
	private static function _cupDefeatedTeamIdsSingleLeg(DbConnection $db, $seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = trim((string) $cupName);
		$out = array();
		if ($seasonId < 1 || $cupName === '') {
			return $out;
		}
		$result = $db->querySelect(
			'home_verein,gast_verein,home_tore,gast_tore',
			'spiel',
			"spieltyp = 'Pokalspiel' AND saison_id = %d AND pokalname = '%s' AND berechnet = '1'",
			array($seasonId, $cupName),
			2000
		);
		while ($row = $result->fetch_array()) {
			$h = (int) ($row['home_verein'] ?? 0);
			$g = (int) ($row['gast_verein'] ?? 0);
			$ht = (int) ($row['home_tore'] ?? 0);
			$gt = (int) ($row['gast_tore'] ?? 0);
			if ($h < 1 || $g < 1) {
				continue;
			}
			if ($ht === $gt) {
				continue;
			}
			if ($ht > $gt) {
				$out[$g] = 1;
			} else {
				$out[$h] = 1;
			}
		}
		$result->free();
		return $out;
	}

	/**
	 * Bereits gewertete Gegner desselben Pokals / Saison (Rematch-Vermeidung in Pending-Auslosung).
	 *
	 * @return array<int,int> opponent_id => 1
	 */
	private static function _cupPriorOpponentIds(DbConnection $db, $seasonId, $cupName, $teamId) {
		$seasonId = (int) $seasonId;
		$teamId = (int) $teamId;
		$cupName = trim((string) $cupName);
		$out = array();
		if ($seasonId < 1 || $teamId < 1 || $cupName === '') {
			return $out;
		}
		$result = $db->querySelect(
			'home_verein,gast_verein',
			'spiel',
			"spieltyp = 'Pokalspiel' AND saison_id = %d AND pokalname = '%s' AND berechnet = '1' AND (home_verein = %d OR gast_verein = %d)",
			array($seasonId, $cupName, $teamId, $teamId),
			2000
		);
		while ($row = $result->fetch_array()) {
			$h = (int) ($row['home_verein'] ?? 0);
			$g = (int) ($row['gast_verein'] ?? 0);
			if ($h === $teamId && $g > 0) {
				$out[$g] = 1;
			} elseif ($g === $teamId && $h > 0) {
				$out[$h] = 1;
			}
		}
		$result->free();
		return $out;
	}

	/**
	 * @param array<int,int> $forbidden team_id => 1
	 * @return string SQL-Fragment AND … oder leer
	 */
	private static function _sqlPendingTeamNotIn(array $forbidden) {
		$ids = array();
		foreach ($forbidden as $tid => $_) {
			$tid = (int) $tid;
			if ($tid > 0) {
				$ids[$tid] = true;
			}
		}
		$ids = array_keys($ids);
		if (!count($ids)) {
			return '';
		}
		$esc = array();
		foreach ($ids as $id) {
			$esc[] = (int) $id;
		}
		return ' AND P.team_id NOT IN (' . implode(',', $esc) . ')';
	}

	/**
	 * @param array<int,int> $forbidden
	 * @return array<string,mixed>|null
	 */
	private static function _pickPendingOpponentForRound(DbConnection $db, $roundId, $teamId, $teamLeagueId, $derbyChance, array $forbidden) {
		$roundId = (int) $roundId;
		$teamId = (int) $teamId;
		$teamLeagueId = (int) $teamLeagueId;
		$derbyChance = max(0, min(40, (int) $derbyChance));
		$notIn = self::_sqlPendingTeamNotIn($forbidden);
		$pendingTable = 'cup_round_pending';

		$tryDerby = ($derbyChance > 0 && $teamLeagueId > 0
			&& SimulationHelper::selectItemFromProbabilities(array(1 => $derbyChance, 0 => (100 - $derbyChance))));
		if ($tryDerby) {
			$res = $db->querySelect(
				'P.team_id AS team_id',
				$pendingTable . ' AS P INNER JOIN verein AS V ON V.id = P.team_id',
				'P.cup_round_id = %d AND P.team_id <> %d AND V.liga_id = %d' . $notIn . ' ORDER BY RAND()',
				array($roundId, $teamId, $teamLeagueId),
				1
			);
			$opponent = $res->fetch_array();
			$res->free();
			if ($opponent) {
				return $opponent;
			}
		}
		$res = $db->querySelect(
			'P.team_id AS team_id',
			$pendingTable . ' AS P',
			'P.cup_round_id = %d AND P.team_id <> %d' . $notIn . ' ORDER BY RAND()',
			array($roundId, $teamId),
			1
		);
		$opponent = $res->fetch_array();
		$res->free();
		return $opponent ? $opponent : null;
	}

	private static function createMatchForTeamAndRound(WebSoccer $websoccer, DbConnection $db,
			$teamId, $roundId, $firstRoundDate, $secondRoundDate, $cupName, $cupRound) {
		$show=FmtvService::nationalRound($db,(string)$cupName,(string)$cupRound,(int)$firstRoundDate);
		$create=static fn()=>self::pairPendingRound($websoccer,$db,$teamId,$roundId,$firstRoundDate,$secondRoundDate,$cupName,$cupRound,$show);
		if ($show) FmtvService::locked($db,$show,$create);
		else $create();
	}

	private static function pairPendingRound(WebSoccer $websoccer, DbConnection $db,
			$teamId, $roundId, $firstRoundDate, $secondRoundDate, $cupName, $cupRound,array $show) {

		$pendingTable = 'cup_round_pending';
		$seasonId = $show?(int)$show['season_id']:self::_dominantPokalSeasonIdForCupName($db, $cupName);
		if ($show) {
			FmtvService::rows($db,"DELETE R FROM cup_round_pending R JOIN fmtv_participant P ON P.team_id=R.team_id
				WHERE R.cup_round_id=? AND P.show_id=?",[(int)$roundId,(int)$show['id']]);
			if (FmtvService::hasParticipant($db,$show,(int)$teamId)) return;
		}
		$singleLegRound = (strlen(trim((string) $secondRoundDate)) < 1);
		$forbidRematch = ((int) getConfig('national_cup_pending_avoid_prior_opponents', 1)) === 1;

		if ($seasonId > 0 && $cupName !== '' && $cupRound !== '') {
			$seasonFlexBusy = ' AND (saison_id = %d OR saison_id IS NULL OR saison_id = \'\' OR saison_id = \'0\' OR saison_id = 0)';
			$busy = $db->querySelect(
				'id',
				'spiel',
				"spieltyp = 'Pokalspiel' AND TRIM(pokalname) = TRIM('%s') AND TRIM(pokalrunde) = TRIM('%s')"
					. " AND (berechnet IS NULL OR berechnet = '' OR berechnet = '0')"
					. ' AND home_verein > 0 AND gast_verein > 0'
					. ' AND (home_verein = %d OR gast_verein = %d)'
					. $seasonFlexBusy,
				array($cupName, $cupRound, (int) $teamId, (int) $teamId, (int) $seasonId),
				1
			);
			$brow = $busy ? $busy->fetch_array() : null;
			if ($busy) {
				$busy->free();
			}
			if ($brow) {
				$db->queryDelete($pendingTable, 'team_id = %d AND cup_round_id = %d', array((int) $teamId, (int) $roundId));
				return;
			}
		}

		// Verlierer früherer Runden dürfen nicht in der Warteschlange dieser Runde hängen (from_loosers o. ä.).
		// Nicht „alle Pokal-Verlierer der Saison“ verwenden: sobald spätere Runden schon gewertete Spiele haben,
		// würde das sonst fälschlich noch wartende Sieger/Freilos-Teams aus cup_round_pending löschen (unvollständige Runde 1).
		if ($singleLegRound && $seasonId > 0 && class_exists('MatchesDataService', false)) {
			$elimBefore = MatchesDataService::pokalEliminatedTeamIdsBeforeRound($db, $cupName, $seasonId, $cupRound);
			if (count($elimBefore)) {
				$idList = implode(',', array_map('intval', array_keys($elimBefore)));
				if ($idList !== '') {
					$db->queryDelete(
						$pendingTable,
						'cup_round_id = %d AND team_id IN (' . $idList . ')',
						array((int) $roundId)
					);
				}
			}
		}

		$rematchBlock = array();
		if ($forbidRematch && $singleLegRound && $seasonId > 0) {
			$rematchBlock = self::_cupPriorOpponentIds($db, $seasonId, $cupName, (int) $teamId);
		}

		// Randomize opponent selection to avoid deterministic brackets when many teams are inserted at once.
		// Optional derby chance: prefer same league opponent sometimes (cup immersion).
		$opponent = null;
		$derbyChance = (int) getConfig('national_cup_derby_chance_pct', 12);
		$derbyChance = max(0, min(40, $derbyChance));
		$teamLeagueId = 0;
		if ($derbyChance > 0) {
			try {
				$lr = $db->querySelect('liga_id', 'verein', 'id = %d', (int) $teamId, 1);
				$lrow = $lr->fetch_array();
				$lr->free();
				$teamLeagueId = (int) ($lrow['liga_id'] ?? 0);
			} catch (\Throwable $e) {
				$teamLeagueId = 0;
			}
		}
		$opponent = self::_pickPendingOpponentForRound($db, (int) $roundId, (int) $teamId, $teamLeagueId, $derbyChance, $rematchBlock);
		if (!$opponent && count($rematchBlock)) {
			$opponent = self::_pickPendingOpponentForRound($db, (int) $roundId, (int) $teamId, $teamLeagueId, $derbyChance, array());
		}

		// no opponent -> ensure single pending row (Aufrufer z. B. flushCupRoundPendingPairings: Verein ist oft schon pending)
		if (!$opponent) {
			$chk = $db->querySelect('team_id', $pendingTable, 'cup_round_id = %d AND team_id = %d', array((int) $roundId, (int) $teamId), 1);
			$exists = $chk ? $chk->fetch_array() : null;
			if ($chk) {
				$chk->free();
			}
			if (!$exists) {
				$db->queryInsert(array('team_id' => $teamId, 'cup_round_id' => $roundId), $pendingTable);
			}
		} else {

			$matchTable = 'spiel';
			$type = 'Pokalspiel';

			// Determine home team:
			// - default random 50/50
			// - optional "underdog home" bias for national cups
			$homeTeam = $teamId;
			$guestTeam = (int) ($opponent['team_id'] ?? 0);
			$bias = (int) getConfig('national_cup_underdog_home_bias_pct', 0);
			if (class_exists('CompetitionConfigurationService')) {
				$bias = CompetitionConfigurationService::getUnderdogHomeBiasForTeam(
					$db,
					(int) $teamId,
					(string) $cupName,
					(string) $cupRound
				);
			}
			if ($bias <= 0) {
				$bias = 50;
			}
			$bias = max(50, min(100, $bias));
			$sa = 0;
			$sb = 0;
			try {
				$ar = $db->querySelect('strength', 'verein', 'id = %d', (int) $teamId, 1);
				$a = $ar->fetch_array();
				$ar->free();
				$br = $db->querySelect('strength', 'verein', 'id = %d', (int) $guestTeam, 1);
				$b = $br->fetch_array();
				$br->free();
				$sa = (int) ($a['strength'] ?? 0);
				$sb = (int) ($b['strength'] ?? 0);
			} catch (\Throwable $e) {
				$sa = 0; $sb = 0;
			}
			$underdog = ($sa <= $sb) ? (int) $teamId : (int) $guestTeam;
			$fav = ($underdog === (int) $teamId) ? (int) $guestTeam : (int) $teamId;
			if (SimulationHelper::selectItemFromProbabilities(array(1 => $bias, 0 => (100 - $bias)))) {
				$homeTeam = $underdog;
				$guestTeam = $fav;
			} else {
				$homeTeam = $fav;
				$guestTeam = $underdog;
			}

			$dupSeasonFlex = ' AND (saison_id = %d OR saison_id IS NULL OR saison_id = \'\' OR saison_id = \'0\' OR saison_id = 0)';
			$exSame = $db->querySelect(
				'id',
				'spiel',
				"spieltyp = 'Pokalspiel' AND TRIM(pokalname) = TRIM('%s') AND TRIM(pokalrunde) = TRIM('%s')"
					. " AND (berechnet IS NULL OR berechnet = '' OR berechnet = '0')"
					. ' AND home_verein > 0 AND gast_verein > 0'
					. ' AND ((home_verein = %d AND gast_verein = %d) OR (home_verein = %d AND gast_verein = %d))'
					. $dupSeasonFlex,
				array($cupName, $cupRound, $homeTeam, $guestTeam, $guestTeam, $homeTeam, (int) $seasonId),
				1
			);
			$haveSame = $exSame ? $exSame->fetch_array() : null;
			if ($exSame) {
				$exSame->free();
			}
			if ($haveSame) {
				$db->queryDelete($pendingTable, 'team_id = %d AND cup_round_id = %d', array((int) $teamId, (int) $roundId));
				$db->queryDelete($pendingTable, 'team_id = %d AND cup_round_id = %d', array((int) ($opponent['team_id'] ?? 0), (int) $roundId));
			} else {

			// create first round
			$insertFirst = array(
					'spieltyp' => $type,
					'pokalname' => $cupName,
					'pokalrunde' => $cupRound,
					'home_verein' => $homeTeam,
					'gast_verein' => $guestTeam,
					'datum' => $firstRoundDate
				);
			if ($seasonId > 0) {
				$insertFirst['saison_id'] = (string) $seasonId;
			}
			if (
				preg_match('/^(?:finale?|endspiel)$/iD', trim((string) $cupRound))
				&& class_exists('CompetitionConfigurationService')
			) {
				$finalStadiumId = CompetitionConfigurationService::resolveNationalFinalStadium(
					$db,
					(int) $homeTeam,
					(int) $guestTeam,
					(int) $seasonId
				);
				if ($finalStadiumId > 0) {
					$insertFirst['stadion_id'] = (string) $finalStadiumId;
					$insertFirst['neutral_venue'] = '1';
				}
			}
			$plan=[$insertFirst];

			// create second round
			if ($secondRoundDate) {
				$insertSecond = array(
						'spieltyp' => $type,
						'pokalname' => $cupName,
						'pokalrunde' => $cupRound,
						'home_verein' => $guestTeam,
						'gast_verein' => $homeTeam,
						'datum' => $secondRoundDate
				);
				if ($seasonId > 0) {
					$insertSecond['saison_id'] = (string) $seasonId;
				}
				$insertSecond['_return']=1;
				$plan[]=$insertSecond;
			}
			if ($show) FmtvService::stage($db,$show,$plan);
			else foreach ($plan as $fixture) {
				unset($fixture['_return']);
				$db->queryInsert($fixture,$matchTable);
			}

			// Beide Teilnehmer aus der Warteschlange (der einreihende Verein kann selbst noch pending sein — sonst bleibt ein „Geist“-Eintrag).
			$db->queryDelete($pendingTable, 'team_id = %d AND cup_round_id = %d', array((int) $teamId, (int) $roundId));
			$db->queryDelete($pendingTable, 'team_id = %d AND cup_round_id = %d', array((int) ($opponent['team_id'] ?? 0), (int) $roundId));
			if (!$show) RmdForumDraw::completeNationalRound($db,(int)$seasonId,(string)$cupName,(string)$cupRound,(int)$roundId,(bool)$secondRoundDate);

			}

		}

	}

	/**
	 * Reparatur: Verlierer (bereits aus früheren K.-o.-Runden ausgeschieden) aus <code>cup_round_pending</code> entfernen,
	 * je Zielrunde nur die Menge „vor dieser Runde eliminiert“ — nicht alle Pokal-Verlierer der Saison (sonst leeren spätere
	 * gewertete Runden fälschlich die Warteschlange der Hauptrunde).
	 *
	 * @return int Summe betroffener Zeilen (Schätzung über mehrere DELETEs)
	 */
	public static function purgeDefeatedFromCupPendingAllRounds(DbConnection $db, $seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = trim((string) $cupName);
		if ($seasonId < 1 || $cupName === '' || !class_exists('MatchesDataService', false)) {
			return 0;
		}
		$cupId = 0;
		$r1 = $db->querySelect('id', 'cup', "name = '%s'", $cupName, 1);
		$row1 = $r1->fetch_array();
		$r1->free();
		if ($row1) {
			$cupId = (int) ($row1['id'] ?? 0);
		}
		if ($cupId < 1) {
			$r2 = $db->querySelect('id', 'cup', "TRIM(name) = '%s'", $cupName, 1);
			$row2 = $r2->fetch_array();
			$r2->free();
			if ($row2) {
				$cupId = (int) ($row2['id'] ?? 0);
			}
		}
		if ($cupId < 1) {
			return 0;
		}
		$total = 0;
		$rr = $db->querySelect('id, name', 'cup_round', 'cup_id = %d ORDER BY id ASC', $cupId);
		while ($rw = $rr->fetch_array()) {
			$rid = (int) ($rw['id'] ?? 0);
			$rname = trim((string) ($rw['name'] ?? ''));
			if ($rid < 1 || $rname === '') {
				continue;
			}
			$elim = MatchesDataService::pokalEliminatedTeamIdsBeforeRound($db, $cupName, $seasonId, $rname);
			if (!count($elim)) {
				continue;
			}
			$idList = implode(',', array_map('intval', array_keys($elim)));
			if ($idList === '') {
				continue;
			}
			$db->queryDelete(
				'cup_round_pending',
				'cup_round_id = %d AND team_id IN (' . $idList . ')',
				array($rid)
			);
			if (method_exists($db->connection, 'affected_rows')) {
				$total += (int) $db->connection->affected_rows;
			}
		}
		$rr->free();
		return $total;
	}

	/**
	 * Setzt fehlende <code>saison_id</code> bei Pokalspielen dieses Namens (Folgerunden aus Routing ohne Saison).
	 *
	 * @return int affected rows
	 */
	public static function backfillNullPokalSaisonForCup(DbConnection $db, $cupName, $seasonId) {
		$cupName = trim((string) $cupName);
		$seasonId = (int) $seasonId;
		if ($cupName === '' || $seasonId < 1) {
			return 0;
		}
		$db->queryUpdate(
			array('saison_id' => (string) $seasonId),
			'spiel',
			"spieltyp = 'Pokalspiel' AND pokalname = '%s' AND (saison_id IS NULL OR saison_id = '' OR saison_id = '0' OR saison_id = 0)",
			array($cupName)
		);
		if (method_exists($db->connection, 'affected_rows')) {
			return (int) $db->connection->affected_rows;
		}
		return 0;
	}

	/**
	 * Löscht unberechnete Pokalspiele, in denen ein Team für **diese** Pokalrunde schon vorher ausgeschieden ist
	 * (gleiche Logik wie <code>MatchesDataService::pokalEliminatedTeamIdsBeforeRound</code>).
	 * Die frühere SQL-Variante war zu grob (jede beliebige Niederlage im Pokal, auch aus späteren Runden / falscher Zuordnung)
	 * und hat z. B. gültige „Runde 1“-Ansetzungen nach Siegen in der Qualifikation gelöscht.
	 *
	 * @return int gelöschte Zeilen
	 */
	public static function deleteUnplayedPokalWhereTeamAlreadyEliminated(DbConnection $db, $seasonId, $cupName) {
		$seasonId = (int) $seasonId;
		$cupName = trim((string) $cupName);
		if ($seasonId < 1 || $cupName === '' || !class_exists('MatchesDataService', false)) {
			return 0;
		}
		$seasonFlex = ' AND (saison_id = %d OR saison_id IS NULL OR saison_id = \'\' OR saison_id = \'0\' OR saison_id = 0)';
		$res = $db->querySelect(
			'id,home_verein,gast_verein,pokalrunde,saison_id',
			'spiel',
			"spieltyp = 'Pokalspiel' AND TRIM(pokalname) = TRIM('%s')"
				. " AND (berechnet IS NULL OR berechnet = '' OR berechnet = '0')"
				. ' AND home_verein > 0 AND gast_verein > 0'
				. $seasonFlex,
			array($cupName, $seasonId),
			20000
		);
		$deleted = 0;
		$domSid = MatchesDataService::resolveDominantPokalSeasonIdForCup($db, $cupName);
		while ($row = $res->fetch_array()) {
			$mid = (int) ($row['id'] ?? 0);
			$h = (int) ($row['home_verein'] ?? 0);
			$g = (int) ($row['gast_verein'] ?? 0);
			$rname = trim((string) ($row['pokalrunde'] ?? ''));
			if ($mid < 1 || $h < 1 || $g < 1 || $rname === '') {
				continue;
			}
			$rowSid = (int) ($row['saison_id'] ?? 0);
			$workSid = $rowSid > 0 ? $rowSid : $seasonId;
			if ($workSid < 1 && $domSid > 0) {
				$workSid = $domSid;
			}
			if ($workSid < 1) {
				continue;
			}
			$elim = MatchesDataService::pokalEliminatedTeamIdsBeforeRound($db, $cupName, $workSid, $rname);
			if (!count($elim)) {
				continue;
			}
			if (($h > 0 && !empty($elim[$h])) || ($g > 0 && !empty($elim[$g]))) {
				$db->queryDelete('spiel', 'id = %d', $mid);
				$deleted++;
			}
		}
		$res->free();
		return $deleted;
	}

}

?>
