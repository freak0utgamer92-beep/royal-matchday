<?php
/******************************************************
 * Managersituation / Vorstand-Kontext für die Spielvorschau
 * (heuristisch aus Form, Tabelle, Finanzen, Fanbeliebtheit im User-Datensatz).
 * Hinweis: „Vorstandsvertrauen“ in der UI kommt separat aus BoardManagementService;
 * bei hohem Vorstandsvertrauen wird reine „Druck“-Narration unterdrückt, damit es nicht
 * kollidiert (Fanquote kann niedriger sein).
 ******************************************************/

class MatchPreviewManagerSituationService {

	const POP_DISMISSAL = 28;
	const POP_PRESSURE = 42;
	const POP_POSITIVE = 74;

	/**
	 * @param array|null $clubCtx getClubManagerPreviewContext
	 * @return string|null new_coach|dismissal|pressure|positive
	 */
	public static function classify(array $match, array $hist, $teamId, $rank, $leagueTeamCount, $clubCtx) {
		if (!$clubCtx || empty($clubCtx['user_id'])) {
			return NULL;
		}
		$teamId = (int) $teamId;
		if (!empty($clubCtx['interim'])) {
			return 'new_coach';
		}
		$lossStreak = MatchPreviewDataService::countLossStreak($hist, $teamId);
		$winless = MatchPreviewDataService::countWinlessStreak($hist, $teamId);
		$pop = (int) $clubCtx['popularity'];
		$budget = (int) $clubCtx['budget'];
		$inRel = self::_inRelegationZone((int) $rank, (int) $leagueTeamCount);

		if ($pop <= 24 && ($lossStreak >= 3 || $winless >= 5)) {
			return 'dismissal';
		}
		if ($lossStreak >= 4) {
			return 'dismissal';
		}
		if ($budget < 0 && $pop <= 32 && $winless >= 4) {
			return 'dismissal';
		}
		if ($pop <= 22 && $inRel) {
			return 'dismissal';
		}

		$signals = 0;
		if ($pop <= self::POP_PRESSURE) {
			$signals++;
		}
		if ($lossStreak >= 2) {
			$signals++;
		}
		if ($winless >= MatchPreviewDataService::STREAK_MIN_GAMES) {
			$signals++;
		}
		if ($budget < 0) {
			$signals++;
		}
		if ($inRel) {
			$signals++;
		}
		if ($signals >= 2) {
			return 'pressure';
		}

		$form = MatchPreviewDataService::countResultsInLastN($hist, $teamId, MatchPreviewDataService::FORM_MATCHES);
		$topCut = max(2, (int) ceil($leagueTeamCount * 0.35));
		if ($leagueTeamCount > 0 && $rank > 0 && $rank <= $topCut && $pop >= self::POP_POSITIVE
				&& $form['played'] >= 3 && $form['w'] >= 4 && $form['l'] === 0) {
			return 'positive';
		}

		return NULL;
	}

	/**
	 * @param WebSoccer|null $websoccer optional: für Abgleich mit Vorstandsvertrauen (BoardManagementService)
	 * @return array|null icon, title, text, kind, team_name
	 */
	public static function evaluateForDisplay(DbConnection $db, I18n $i18n, array $match, $teamId, $teamName, array $hist, $rank, $leagueTeamCount, $websoccer = null) {
		$clubCtx = MatchPreviewDataService::getClubManagerPreviewContext($db, $teamId);
		if (!$clubCtx) {
			return NULL;
		}
		$kind = self::classify($match, $hist, $teamId, $rank, $leagueTeamCount, $clubCtx);
		if (!$kind) {
			return NULL;
		}

		// Wenn das Vorstandsvertrauen hoch ist, keine „massiver Druck“-Storyline erzeugen
		// (die Heuristik nutzt Fanbeliebtheit, nicht den Board-Stress-Index aus der Profilbox).
		if ($kind === 'pressure' && $websoccer && class_exists('BoardManagementService') && BoardManagementService::isEnabled()) {
			$uid = (int) ($clubCtx['user_id'] ?? 0);
			$tid = (int) $teamId;
			if ($uid > 0 && $tid > 0) {
				$boardTrust = BoardManagementService::getBoardTrustPercent($websoccer, $db, $tid, $uid);
				if ($boardTrust !== null && $boardTrust >= 68) {
					return NULL;
				}
			}
		}
		$icons = array(
			'dismissal' => '🚨',
			'pressure' => '⚠️',
			'new_coach' => '🆕',
			'positive' => '🔥',
		);
		$catMap = array(
			'dismissal' => MatchPreviewTextService::CAT_MSIT_DISMISSAL,
			'pressure' => MatchPreviewTextService::CAT_MSIT_PRESSURE,
			'new_coach' => MatchPreviewTextService::CAT_MSIT_NEW_COACH,
			'positive' => MatchPreviewTextService::CAT_MSIT_POSITIVE,
		);
		if (!isset($catMap[$kind])) {
			return NULL;
		}
		MatchPreviewTextService::ensureExtendedPreviewSnippets($db);
		$ctx = class_exists('CompetitionContextService') ? CompetitionContextService::contextFromMatchRecord($match) : array('competition_type' => 'league', 'phase' => 'none');
		$mid = (int) ($match['match_id'] ?? 0);
		if ($mid > 0) {
			$seed = (int) (abs(crc32('mpv|' . (string) $mid)) % 2147483647);
			if ($seed < 1) {
				$seed = $mid;
			}
		} else {
			$seed = (int) (abs(crc32((string) ($teamId ?? 0) . '|' . (string) ($teamName ?? ''))) % 2147483647);
			if ($seed < 1) {
				$seed = 1;
			}
		}
		$row = MatchPreviewTextService::pickRowDeterministic($db, $catMap[$kind], $ctx, $seed);
		$homeId = isset($match['match_home_id']) ? (int) $match['match_home_id'] : 0;
		$hn = isset($match['match_home_name']) ? $match['match_home_name'] : '';
		$gn = isset($match['match_guest_name']) ? $match['match_guest_name'] : '';
		$oppName = ((int) $teamId === $homeId) ? $gn : $hn;
		$text = '';
		if ($row && isset($row['message_text'])) {
			$text = trim(MatchPreviewTextService::applyPreviewPlaceholders($row['message_text'], array(
				'club' => $teamName,
				'opp' => $oppName,
				'ma1' => $teamName,
				'ma2' => $oppName,
			)));
		}
		if (!strlen($text) && $i18n->hasMessage('matchpreview_msit_fallback_' . $kind)) {
			$text = $i18n->getMessage('matchpreview_msit_fallback_' . $kind);
		}
		if (!strlen($text)) {
			return NULL;
		}
		return array(
			'kind' => $kind,
			'icon' => $icons[$kind],
			'title' => $i18n->getMessage('matchpreview_msit_block_title'),
			'text' => $text,
			'team_name' => $teamName,
		);
	}

	private static function _inRelegationZone($rank, $teamCount) {
		if ($rank < 1 || $teamCount < 6) {
			return FALSE;
		}
		$spots = ($teamCount >= 16) ? 3 : 2;
		return $rank > ($teamCount - $spots);
	}
}
