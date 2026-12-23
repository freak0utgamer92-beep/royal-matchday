<?php

/**
 * Übersicht (Torjäger, Parallelspiele, Tabelle) für Jugend-Matchcenter.
 */
class YouthMatchOverviewDataService {

	public static function build(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $match, array $goalEvents, array $liveMatches, array $liveTable) {
		$ctx = self::competitionContext($i18n, $match);
		return array(
			'competition' => $ctx,
			'goals' => self::buildGoalCards($db, $match, $goalEvents),
			'matches' => self::buildLiveMatchCards($match, $liveMatches, $ctx),
			'table' => MatchOverviewDataService::buildLiveTableRows($liveTable),
		);
	}

	private static function competitionContext(I18n $i18n, array $match) {
		$label = $i18n->getMessage('entity_youthmatch');
		$leagueName = trim((string) ($match['youth_league_name'] ?? ''));
		if ($leagueName !== '') {
			$label .= ' · ' . $leagueName;
		}
		$md = (int) ($match['match_matchday'] ?? 0);
		if ($md > 0) {
			$label .= ' · ' . $i18n->getMessage('match_details_matchday', $md);
		}
		$leagueId = (int) ($match['match_league_id'] ?? 0);
		$key = $leagueId > 0 ? ('youth_league_' . $leagueId) : 'youth';
		return array(
			'label' => $label,
			'key' => $key,
			'filter_options' => array(array('key' => $key, 'label' => $label)),
		);
	}

	public static function buildGoalCards(DbConnection $db, array $match, array $goalEvents) {
		$homeId = (int) ($match['match_home_id'] ?? 0);
		$guestId = (int) ($match['match_guest_id'] ?? 0);
		$homeName = (string) ($match['match_home_name'] ?? '');
		$guestName = (string) ($match['match_guest_name'] ?? '');
		$homePic = (string) ($match['match_home_picture'] ?? '');
		$guestPic = (string) ($match['match_guest_picture'] ?? '');
		$uploadsPlayer = 'youthplayer';

		$cards = array();
		foreach ($goalEvents as $g) {
			$isHome = !empty($g['is_home']);
			$teamId = $isHome ? $homeId : $guestId;
			$clubName = $isHome ? $homeName : $guestName;
			$scorer = trim((string) ($g['scorer'] ?? ''));
			$picture = '';
			if ($scorer !== '' && $teamId > 0) {
				$picture = self::resolveYouthPlayerPicture($db, $teamId, $scorer);
			}
			$cards[] = array(
				'minute' => (int) ($g['minute'] ?? 0),
				'scorer' => $scorer,
				'assist' => trim((string) ($g['assist'] ?? '')),
				'score' => (string) ($g['score'] ?? ''),
				'is_home' => $isHome,
				'club_name' => $clubName,
				'player_picture' => $picture,
				'player_uploads' => $uploadsPlayer,
				'scorer_club_picture' => $isHome ? $homePic : $guestPic,
				'opponent_club_picture' => $isHome ? $guestPic : $homePic,
				'home_picture' => $homePic,
				'guest_picture' => $guestPic,
				'home_name' => $homeName,
				'guest_name' => $guestName,
			);
		}
		usort($cards, function ($a, $b) {
			return (int) $b['minute'] - (int) $a['minute'];
		});
		return $cards;
	}

	public static function buildLiveMatchCards(array $match, array $liveMatches, array $competition) {
		$currentId = (int) ($match['match_id'] ?? 0);
		$compKey = (string) ($competition['key'] ?? 'all');
		$out = array();
		$hasCurrent = false;
		foreach ($liveMatches as $m) {
			$minutes = (int) ($m['minutes'] ?? 0);
			$simulated = !empty($m['simulated']) && (string) $m['simulated'] !== '0';
			$isLive = !$simulated && $minutes > 0;
			if ((int) ($m['id'] ?? 0) === $currentId) {
				$hasCurrent = true;
			}
			$out[] = array(
				'is_simulated' => $simulated,
				'id' => (int) ($m['id'] ?? 0),
				'home_team' => (string) ($m['home_team'] ?? ''),
				'guest_team' => (string) ($m['guest_team'] ?? ''),
				'home_goals' => (int) ($m['home_goals'] ?? 0),
				'guest_goals' => (int) ($m['guest_goals'] ?? 0),
				'home_team_picture' => (string) ($m['home_team_picture'] ?? ''),
				'guest_team_picture' => (string) ($m['guest_team_picture'] ?? ''),
				'minutes' => $minutes,
				'is_live' => $isLive,
				'is_current' => ((int) ($m['id'] ?? 0) === $currentId),
				'competition_key' => $compKey,
				'competition_label' => (string) ($competition['label'] ?? ''),
			);
		}
		if (!$hasCurrent && $currentId > 0) {
			$minutes = (int) ($match['match_minutes'] ?? 0);
			$simulated = !empty($match['match_simulated']);
			array_unshift($out, array(
				'is_simulated' => $simulated,
				'id' => $currentId,
				'home_team' => (string) ($match['match_home_name'] ?? ''),
				'guest_team' => (string) ($match['match_guest_name'] ?? ''),
				'home_goals' => (int) ($match['match_goals_home'] ?? 0),
				'guest_goals' => (int) ($match['match_goals_guest'] ?? 0),
				'home_team_picture' => (string) ($match['match_home_picture'] ?? ''),
				'guest_team_picture' => (string) ($match['match_guest_picture'] ?? ''),
				'minutes' => $minutes,
				'is_live' => !$simulated && $minutes > 0,
				'is_current' => true,
				'competition_key' => $compKey,
				'competition_label' => (string) ($competition['label'] ?? ''),
			));
		}
		return $out;
	}

	private static function resolveYouthPlayerPicture(DbConnection $db, $teamId, $playerName) {
		return '';
	}
}

?>
