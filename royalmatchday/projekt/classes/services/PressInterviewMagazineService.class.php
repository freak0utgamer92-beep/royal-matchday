<?php

/**
 * Presse-Stimmen fürs Newsmagazin (Kategorie „voices“): situative Zitate, Platzhalter, leichte Spielwelt-Effekte.
 * Ergänzt die Kabinen-Interviews der Team-Hierarchie um klassische Presseformate (Derby, Niederlage, Titelkampf …).
 */
class PressInterviewMagazineService {
	/** @var bool|null */
	private static $_vereinHasFanPopularity = null;

	/**
	 * @param array<int,array<string,mixed>> $nextMatches
	 * @param array<int,array<string,mixed>> $lastMatches
	 * @return array{}|array{category:string,title:string,body:string}
	 */
	public static function buildVoicesArticle(WebSoccer $websoccer, DbConnection $db, $ligaId, array $nextMatches, array $lastMatches) {
		$ligaId = (int) $ligaId;
		if ($ligaId < 1) {
			return array();
		}
		if (!class_exists('TeamsDataService') || !class_exists('PlayersDataService')) {
			return array();
		}

		$teamIds = self::fetchLeagueFirstTeamIds($db, $ligaId);
		if (!count($teamIds)) {
			return array();
		}

		$weights = array();
		$ctx = array();

		$derbyNext = self::resolveDerbyNextContext($websoccer, $db, $teamIds, $nextMatches);
		if ($derbyNext !== null) {
			$weights['derby_next_mgr'] = 34;
			$ctx['derby_next_mgr'] = $derbyNext;
		}

		$heavyLoss = self::resolveHeavyLossContexts($lastMatches);
		if (count($heavyLoss)) {
			$weights['heavy_loss_mgr'] = 28;
			$ctx['heavy_loss_mgr'] = $heavyLoss[array_rand($heavyLoss)];
		}

		$derbyWin = self::resolveMatchWinnerContexts($websoccer, $db, $teamIds, $lastMatches, 'derby_win');
		if (count($derbyWin)) {
			$weights['derby_win_player'] = 22;
			$ctx['derby_win_player'] = $derbyWin[array_rand($derbyWin)];
		}

		$bigWin = self::resolveMatchWinnerContexts($websoccer, $db, $teamIds, $lastMatches, 'big_win');
		if (count($bigWin)) {
			$weights['big_win_player'] = 18;
			$ctx['big_win_player'] = $bigWin[array_rand($bigWin)];
		}

		$spectacle = self::resolveSpectacleContexts($websoccer, $db, $teamIds, $lastMatches);
		if (count($spectacle)) {
			$weights['spectacle_player'] = 14;
			$ctx['spectacle_player'] = $spectacle[array_rand($spectacle)];
		}

		$topIds = self::fetchTopTableTeamIds($db, $ligaId, 4);
		$titleClash = self::resolveTitleClashContexts($websoccer, $db, $teamIds, $lastMatches, $topIds);
		if (count($titleClash)) {
			$weights['title_player'] = 12;
			$ctx['title_player'] = $titleClash[array_rand($titleClash)];
		}

		$loyalty = self::resolveLoyaltyContexts($websoccer, $db, $teamIds);
		if (count($loyalty)) {
			$weights['loyalty_player'] = 10;
			$ctx['loyalty_player'] = $loyalty[array_rand($loyalty)];
		}

		if (!count($weights)) {
			return array();
		}

		$scenario = self::pickWeightedKey($weights);
		$data = $ctx[$scenario];

		switch ($scenario) {
			case 'derby_next_mgr':
				return self::buildDerbyNextManager($db, $data);
			case 'heavy_loss_mgr':
				return self::buildHeavyLossManager($db, $data);
			case 'derby_win_player':
				return self::buildDerbyWinPlayer($websoccer, $db, $data);
			case 'big_win_player':
				return self::buildBigWinPlayer($websoccer, $db, $data);
			case 'spectacle_player':
				return self::buildSpectaclePlayer($websoccer, $db, $data);
			case 'title_player':
				return self::buildTitleRacePlayer($websoccer, $db, $data);
			case 'loyalty_player':
				return self::buildLoyaltyPlayer($websoccer, $db, $data);
			default:
				return array();
		}
	}

	/**
	 * @return array<int,int>
	 */
	private static function fetchLeagueFirstTeamIds(DbConnection $db, $ligaId) {
		$out = array();
		$sql = "SELECT id FROM verein WHERE liga_id = " . (int) $ligaId . " AND status = 1
			AND COALESCE(team_type, 'first') = 'first' AND COALESCE(is_reserve, 0) = 0";
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$out[] = (int) $row['id'];
			}
			$res->free();
		}
		return $out;
	}

	/**
	 * @return array<int,int>
	 */
	private static function fetchTopTableTeamIds(DbConnection $db, $ligaId, $limit) {
		$limit = max(3, min(8, (int) $limit));
		$sql = "SELECT id FROM verein WHERE liga_id = " . (int) $ligaId . " AND nationalteam = 0
			ORDER BY sa_punkte DESC, (sa_tore - sa_gegentore) DESC, sa_siege DESC, id ASC LIMIT " . $limit;
		$res = @$db->connection->query($sql);
		$out = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$out[] = (int) $row['id'];
			}
			$res->free();
		}
		return $out;
	}

	/**
	 * @param array<int,int> $teamIds
	 * @return array<string,mixed>|null
	 */
	private static function resolveDerbyNextContext(WebSoccer $websoccer, DbConnection $db, array $teamIds, array $nextMatches) {
		if (!count($nextMatches) || !class_exists('TeamHierarchyMagazineService')) {
			return null;
		}
		$shuffled = $teamIds;
		shuffle($shuffled);
		foreach ($shuffled as $tid) {
			if (!TeamHierarchyMagazineService::teamHasLikelyDerbyNext($websoccer, $db, $tid, $nextMatches)) {
				continue;
			}
			$sum = TeamsDataService::getTeamSummaryById($websoccer, $db, $tid);
			$club = isset($sum['team_name']) ? trim((string) $sum['team_name']) : '';
			if ($club === '') {
				continue;
			}
			foreach ($nextMatches as $m) {
				$h = isset($m['home_name']) ? trim((string) $m['home_name']) : '';
				$g = isset($m['guest_name']) ? trim((string) $m['guest_name']) : '';
				if ($h === '' || $g === '') {
					continue;
				}
				if (!TeamHierarchyMagazineService::isLikelyLocalDerby($h, $g)) {
					continue;
				}
				if ($h !== $club && $g !== $club) {
					continue;
				}
				$opp = ($h === $club) ? $g : $h;
				return array(
					'team_id' => (int) $tid,
					'club1' => $club,
					'club2' => $opp,
				);
			}
		}
		return null;
	}

	/**
	 * @param array<int,array<string,mixed>> $lastMatches
	 * @return array<int,array<string,mixed>>
	 */
	private static function resolveHeavyLossContexts(array $lastMatches) {
		$out = array();
		foreach ($lastMatches as $m) {
			$hg = (int) (isset($m['home_goals']) ? $m['home_goals'] : 0);
			$gg = (int) (isset($m['guest_goals']) ? $m['guest_goals'] : 0);
			if (abs($hg - $gg) < 3) {
				continue;
			}
			if ($hg < $gg) {
				$out[] = array(
					'team_id' => (int) (isset($m['home_id']) ? $m['home_id'] : 0),
					'club1' => isset($m['home_name']) ? (string) $m['home_name'] : '',
					'club2' => isset($m['guest_name']) ? (string) $m['guest_name'] : '',
				);
			} elseif ($gg < $hg) {
				$out[] = array(
					'team_id' => (int) (isset($m['guest_id']) ? $m['guest_id'] : 0),
					'club1' => isset($m['guest_name']) ? (string) $m['guest_name'] : '',
					'club2' => isset($m['home_name']) ? (string) $m['home_name'] : '',
				);
			}
		}
		return $out;
	}

	/**
	 * @param array<int,int> $teamIds
	 * @param array<int,array<string,mixed>> $lastMatches
	 * @param string $mode derby_win|big_win
	 * @return array<int,array<string,mixed>>
	 */
	private static function resolveMatchWinnerContexts(WebSoccer $websoccer, DbConnection $db, array $teamIds, array $lastMatches, $mode) {
		if (!class_exists('TeamHierarchyMagazineService')) {
			return array();
		}
		$out = array();
		foreach ($lastMatches as $m) {
			$h = isset($m['home_name']) ? trim((string) $m['home_name']) : '';
			$g = isset($m['guest_name']) ? trim((string) $m['guest_name']) : '';
			$hg = (int) (isset($m['home_goals']) ? $m['home_goals'] : 0);
			$gg = (int) (isset($m['guest_goals']) ? $m['guest_goals'] : 0);
			if ($hg === $gg) {
				continue;
			}
			$isDerby = TeamHierarchyMagazineService::isLikelyLocalDerby($h, $g);
			$diff = abs($hg - $gg);
			if ($mode === 'derby_win') {
				if (!$isDerby) {
					continue;
				}
			} elseif ($mode === 'big_win') {
				if ($diff < 2) {
					continue;
				}
			}
			if ($hg > $gg) {
				$tid = (int) (isset($m['home_id']) ? $m['home_id'] : 0);
				$club = $h;
				$opp = $g;
			} else {
				$tid = (int) (isset($m['guest_id']) ? $m['guest_id'] : 0);
				$club = $g;
				$opp = $h;
			}
			if ($tid < 1 || !in_array($tid, $teamIds, true)) {
				continue;
			}
			$out[] = array('team_id' => $tid, 'club1' => $club, 'club2' => $opp, 'home_goals' => $hg, 'guest_goals' => $gg);
		}
		return $out;
	}

	/**
	 * @param array<int,int> $teamIds
	 * @return array<int,array<string,mixed>>
	 */
	private static function resolveSpectacleContexts(WebSoccer $websoccer, DbConnection $db, array $teamIds, array $lastMatches) {
		$out = array();
		foreach ($lastMatches as $m) {
			$hg = (int) (isset($m['home_goals']) ? $m['home_goals'] : 0);
			$gg = (int) (isset($m['guest_goals']) ? $m['guest_goals'] : 0);
			if ($hg + $gg < 5) {
				continue;
			}
			$pickHome = (mt_rand(0, 1) === 1);
			$tid = $pickHome ? (int) (isset($m['home_id']) ? $m['home_id'] : 0) : (int) (isset($m['guest_id']) ? $m['guest_id'] : 0);
			$club = $pickHome ? (string) (isset($m['home_name']) ? $m['home_name'] : '') : (string) (isset($m['guest_name']) ? $m['guest_name'] : '');
			if ($tid < 1 || !in_array($tid, $teamIds, true)) {
				continue;
			}
			$out[] = array(
				'team_id' => $tid,
				'club1' => $club,
				'score_line' => $hg . ':' . $gg,
			);
		}
		return $out;
	}

	/**
	 * @param array<int,int> $topTeamIds
	 * @return array<int,array<string,mixed>>
	 */
	private static function resolveTitleClashContexts(WebSoccer $websoccer, DbConnection $db, array $teamIds, array $lastMatches, array $topTeamIds) {
		if (count($topTeamIds) < 2) {
			return array();
		}
		$topMap = array();
		foreach ($topTeamIds as $id) {
			$topMap[(int) $id] = true;
		}
		$out = array();
		foreach ($lastMatches as $m) {
			$hid = (int) (isset($m['home_id']) ? $m['home_id'] : 0);
			$gid = (int) (isset($m['guest_id']) ? $m['guest_id'] : 0);
			if (!isset($topMap[$hid]) || !isset($topMap[$gid])) {
				continue;
			}
			$hg = (int) (isset($m['home_goals']) ? $m['home_goals'] : 0);
			$gg = (int) (isset($m['guest_goals']) ? $m['guest_goals'] : 0);
			$pickHome = ($hg >= $gg) ? (mt_rand(0, 1) === 0) : ($hg > $gg);
			$tid = $pickHome ? $hid : $gid;
			$club = $pickHome ? (string) (isset($m['home_name']) ? $m['home_name'] : '') : (string) (isset($m['guest_name']) ? $m['guest_name'] : '');
			if ($tid < 1 || !in_array($tid, $teamIds, true)) {
				continue;
			}
			$out[] = array('team_id' => $tid, 'club1' => $club);
		}
		return $out;
	}

	/**
	 * @param array<int,int> $teamIds
	 * @return array<int,array<string,mixed>>
	 */
	private static function resolveLoyaltyContexts(WebSoccer $websoccer, DbConnection $db, array $teamIds) {
		$out = array();
		$shuffled = $teamIds;
		shuffle($shuffled);
		foreach ($shuffled as $tid) {
			$players = PlayersDataService::getPlayersOfTeamById($websoccer, $db, $tid);
			$candidates = array();
			foreach ($players as $p) {
				$sat = (int) (isset($p['strength_satisfaction']) ? $p['strength_satisfaction'] : 0);
				if ($sat >= 68) {
					$candidates[] = $p;
				}
			}
			if (!count($candidates)) {
				continue;
			}
			$row = $candidates[array_rand($candidates)];
			$sum = TeamsDataService::getTeamSummaryById($websoccer, $db, $tid);
			$club = isset($sum['team_name']) ? (string) $sum['team_name'] : '';
			$out[] = array('team_id' => $tid, 'club1' => $club, 'player_row' => $row);
			if (count($out) >= 4) {
				break;
			}
		}
		return $out;
	}

	/**
	 * @param array<string,int> $weights
	 */
	private static function pickWeightedKey(array $weights) {
		$sum = 0;
		foreach ($weights as $w) {
			$sum += (int) $w;
		}
		if ($sum < 1) {
			return array_key_first($weights);
		}
		$r = mt_rand(1, $sum);
		$acc = 0;
		foreach ($weights as $k => $w) {
			$acc += (int) $w;
			if ($r <= $acc) {
				return (string) $k;
			}
		}
		return (string) array_key_first($weights);
	}

	private static function getTrainerLabel(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 'Der Trainer';
		}
		$sql = 'SELECT U.nick, U.name FROM verein V LEFT JOIN user U ON V.user_id = U.id WHERE V.id = ' . $teamId . ' LIMIT 1';
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) {
			$res->free();
		}
		if (!$row) {
			return 'Der Trainer';
		}
		$name = trim((string) (isset($row['name']) ? $row['name'] : ''));
		$nick = trim((string) (isset($row['nick']) ? $row['nick'] : ''));
		if ($name !== '') {
			return $name;
		}
		if ($nick !== '') {
			return $nick;
		}
		return 'Der Trainer';
	}

	/**
	 * @param array<string,mixed> $row Spieler-Zeile (Hierarchie oder PlayersDataService)
	 */
	private static function formatPlayerName(array $row) {
		$pseudo = trim((string) (isset($row['pseudonym']) ? $row['pseudonym'] : ''));
		$first = (string) (isset($row['firstname']) ? $row['firstname'] : '');
		$last = (string) (isset($row['lastname']) ? $row['lastname'] : '');
		$full = trim($first . ' ' . $last);
		if ($pseudo !== '') {
			return $pseudo;
		}
		return $full !== '' ? $full : 'Ein Spieler';
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function pickAnySquadPlayer(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$players = PlayersDataService::getPlayersOfTeamById($websoccer, $db, (int) $teamId);
		if (!count($players)) {
			return null;
		}
		return $players[array_rand($players)];
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function pickHierarchySpeaker(WebSoccer $websoccer, DbConnection $db, $teamId, $preferCaptain = true) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return null;
		}
		if (!class_exists('TeamHierarchyService')) {
			return self::pickAnySquadPlayer($websoccer, $db, $teamId);
		}
		$players = PlayersDataService::getPlayersOfTeamById($websoccer, $db, $teamId);
		if (count($players) < 3) {
			return null;
		}
		if (count($players) < 5) {
			return self::pickAnySquadPlayer($websoccer, $db, $teamId);
		}
		$captainId = TeamsDataService::getTeamCaptainIdOfTeam($websoccer, $db, $teamId);
		$h = TeamHierarchyService::buildHierarchy($websoccer, $db, $players, $captainId, '', '');
		foreach (array('hierarchy_tier_leadership', 'hierarchy_tier_very', 'hierarchy_tier_influential') as $key) {
			if (empty($h[$key]) || !is_array($h[$key])) {
				continue;
			}
			$tier = $h[$key];
			if ($preferCaptain) {
				foreach ($tier as $p) {
					if (!empty($p['h_is_captain'])) {
						return $p;
					}
				}
			}
			return $tier[array_rand($tier)];
		}
		return self::pickAnySquadPlayer($websoccer, $db, $teamId);
	}

	private static function formatBody($quoteBlock, $effectLine) {
		// Keep public magazine text clean: no simulation/debug effect lines in user-facing output.
		return $quoteBlock;
	}

	private static function applyVoiceEffects(DbConnection $db, $teamId, $speakerId, array $gameEffects, $fanDelta = 0) {
		if (class_exists('TeamHierarchyMagazineService')) {
			TeamHierarchyMagazineService::applyInterviewEffects($db, (int) $teamId, (int) $speakerId, $gameEffects);
		}
		self::applyFanDelta($db, (int) $teamId, (int) $fanDelta);
	}

	private static function applyFanDelta(DbConnection $db, $teamId, $delta) {
		$teamId = (int) $teamId;
		$delta = (int) $delta;
		if ($teamId < 1 || $delta === 0) {
			return;
		}
		if (!self::hasVereinFanPopularityColumn($db)) {
			return;
		}
		$sql = 'UPDATE verein SET fanbeliebtheit = GREATEST(1, LEAST(99, fanbeliebtheit + (' . $delta . '))) WHERE id = ' . $teamId;
		@$db->connection->query($sql);
	}

	private static function hasVereinFanPopularityColumn(DbConnection $db) {
		if (self::$_vereinHasFanPopularity !== null) {
			return self::$_vereinHasFanPopularity ? true : false;
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'fanbeliebtheit'");
		$exists = false;
		if ($res) {
			$exists = ($res->num_rows > 0);
			$res->free();
		}
		self::$_vereinHasFanPopularity = $exists ? true : false;
		return self::$_vereinHasFanPopularity ? true : false;
	}

	/**
	 * @param array<string,mixed> $data
	 * @return array{category:string,title:string,body:string}
	 */
	private static function buildDerbyNextManager(DbConnection $db, array $data) {
		$tid = (int) (isset($data['team_id']) ? $data['team_id'] : 0);
		$club1 = (string) (isset($data['club1']) ? $data['club1'] : '');
		$club2 = (string) (isset($data['club2']) ? $data['club2'] : '');
		$ma1 = self::getTrainerLabel($db, $tid);
		$title = '🎤 ' . $ma1 . ': ‚Das wird kein normales Spiel‘';
		$quote = '„In einem Derby geht es um mehr als nur Punkte“, betonte ' . $ma1 . '. „Die Fans erwarten Leidenschaft – und genau die werden wir zeigen.“';
		$ctx = 'Vor dem Aufeinandertreffen mit ' . $club2 . ' (' . $club1 . ') machte ' . $ma1 . ' deutlich, wie wichtig die Partie für die Region ist.';
		$effects = array('morale_squad_pct' => 1.5);
		$effectLine = 'Wirkung (Simulation): Kader-Moral leicht +; Fanstimmung +2.';
		self::applyVoiceEffects($db, $tid, 0, $effects, 2);
		return array(
			'category' => 'voices',
			'title' => $title,
			'body' => self::formatBody($quote . "\n\n" . $ctx, $effectLine),
		);
	}

	/**
	 * @param array<string,mixed> $data
	 * @return array{category:string,title:string,body:string}
	 */
	private static function buildHeavyLossManager(DbConnection $db, array $data) {
		$tid = (int) (isset($data['team_id']) ? $data['team_id'] : 0);
		$club2 = (string) (isset($data['club2']) ? $data['club2'] : '');
		$ma1 = self::getTrainerLabel($db, $tid);
		$title = '🎤 ' . $ma1 . ' unter Druck';
		$quote = '„Wir müssen uns hinterfragen“, sagte ' . $ma1 . ' nach der Niederlage gegen ' . $club2 . '. „So dürfen wir nicht auftreten.“';
		$ctx = 'Die Stimmung bei den Anhängern von ' . (isset($data['club1']) ? $data['club1'] : '') . ' ist angespannt – die nächsten Tage werden zeigen, ob das Team eine Antwort findet.';
		$effects = array('morale_squad_pct' => -2.5, 'chem_squad_pts' => -2);
		$effectLine = 'Wirkung (Simulation): Kader-Moral −; Teamchemie leicht −; Fanbeliebtheit −2.';
		self::applyVoiceEffects($db, $tid, 0, $effects, -2);
		return array(
			'category' => 'voices',
			'title' => $title,
			'body' => self::formatBody($quote . "\n\n" . $ctx, $effectLine),
		);
	}

	/**
	 * @param array<string,mixed> $data
	 * @return array{category:string,title:string,body:string}|array{}
	 */
	private static function buildDerbyWinPlayer(WebSoccer $websoccer, DbConnection $db, array $data) {
		$tid = (int) (isset($data['team_id']) ? $data['team_id'] : 0);
		$speaker = self::pickHierarchySpeaker($websoccer, $db, $tid, true);
		if ($speaker === null) {
			$speaker = self::pickAnySquadPlayer($websoccer, $db, $tid);
		}
		if ($speaker === null) {
			return array();
		}
		$sp1 = self::formatPlayerName($speaker);
		$pid = (int) (isset($speaker['id']) ? $speaker['id'] : 0);
		$club1 = (string) (isset($data['club1']) ? $data['club1'] : '');
		$tpl = array(
			'„Ein Derby zu gewinnen ist immer etwas Besonderes.“',
			'„Die Atmosphäre war unglaublich – das pusht dich als Spieler.“',
			'„In solchen Spielen geht es nicht nur um Punkte, sondern um Stolz.“',
			'„Wir wussten, wie wichtig das für die Fans ist.“',
		);
		$quote = $tpl[array_rand($tpl)];
		$ctx = $sp1 . ' (' . $club1 . ') ordnete den Derbysieg ein – für die Fans sei es mehr als drei Punkte gewesen.';
		$effects = array('morale_squad_pct' => 4.0, 'chem_squad_pts' => 3, 'morale_speaker_pct' => 3.0);
		$effectLine = 'Wirkung (Simulation): Moral/Chemie im Kader +; Fanbeliebtheit +3.';
		self::applyVoiceEffects($db, $tid, $pid, $effects, 3);
		return array(
			'category' => 'voices',
			'title' => '🎤 Stimmen zum Derby - ' . $sp1,
			'body' => self::formatBody($quote . "\n\n" . $ctx, $effectLine),
		);
	}

	/**
	 * @param array<string,mixed> $data
	 * @return array{category:string,title:string,body:string}|array{}
	 */
	private static function buildBigWinPlayer(WebSoccer $websoccer, DbConnection $db, array $data) {
		$tid = (int) (isset($data['team_id']) ? $data['team_id'] : 0);
		$speaker = self::pickHierarchySpeaker($websoccer, $db, $tid, false);
		if ($speaker === null) {
			$speaker = self::pickAnySquadPlayer($websoccer, $db, $tid);
		}
		if ($speaker === null) {
			return array();
		}
		$sp1 = self::formatPlayerName($speaker);
		$pid = (int) (isset($speaker['id']) ? $speaker['id'] : 0);
		$club1 = (string) (isset($data['club1']) ? $data['club1'] : '');
		$tpl = array(
			'„Das war heute eine starke Teamleistung. Wir haben genau das umgesetzt, was wir uns vorgenommen hatten.“',
			'„Wir haben verdient gewonnen. Jeder hat für den anderen gekämpft.“',
			'„So müssen wir weitermachen – das war ein wichtiger Schritt.“',
		);
		$quote = $tpl[array_rand($tpl)];
		$ctx = $sp1 . ' lobte die Mannschaft nach dem klaren Erfolg für ' . $club1 . '.';
		$effects = array('morale_squad_pct' => 2.5, 'chem_squad_pts' => 2);
		$effectLine = 'Wirkung (Simulation): Teamchemie +; Moral im Kader leicht +; Fanbeliebtheit +1.';
		self::applyVoiceEffects($db, $tid, $pid, $effects, 1);
		return array(
			'category' => 'voices',
			'title' => '🎤 Stimmen zum Spiel - ' . $sp1,
			'body' => self::formatBody($quote . "\n\n" . $ctx, $effectLine),
		);
	}

	/**
	 * @param array<string,mixed> $data
	 * @return array{category:string,title:string,body:string}|array{}
	 */
	private static function buildSpectaclePlayer(WebSoccer $websoccer, DbConnection $db, array $data) {
		$tid = (int) (isset($data['team_id']) ? $data['team_id'] : 0);
		$speaker = self::pickHierarchySpeaker($websoccer, $db, $tid, false);
		if ($speaker === null) {
			$speaker = self::pickAnySquadPlayer($websoccer, $db, $tid);
		}
		if ($speaker === null) {
			return array();
		}
		$sp1 = self::formatPlayerName($speaker);
		$pid = (int) (isset($speaker['id']) ? $speaker['id'] : 0);
		$score = (string) (isset($data['score_line']) ? $data['score_line'] : '');
		$tpl = array(
			'„Die Fans haben heute ein unglaubliches Spiel gesehen. Genau dafür spielt man Fußball.“',
			'„So ein Spiel erlebt man nicht oft – es war ein echtes Highlight.“',
		);
		$quote = $tpl[array_rand($tpl)];
		$ctx = 'Nach dem torreichen Spiel (' . $score . ') zeigte sich ' . $sp1 . ' begeistert von der Unterhaltung auf dem Platz.';
		$effects = array('morale_speaker_pct' => 2.0, 'fresh_speaker_pts' => 1);
		$effectLine = 'Wirkung (Simulation): Medien-Aufmerksamkeit; eigene Form leicht +.';
		self::applyVoiceEffects($db, $tid, $pid, $effects, 1);
		return array(
			'category' => 'voices',
			'title' => '🎤 Stimmen zum Spektakel - ' . $sp1,
			'body' => self::formatBody($quote . "\n\n" . $ctx, $effectLine),
		);
	}

	/**
	 * @param array<string,mixed> $data
	 * @return array{category:string,title:string,body:string}|array{}
	 */
	private static function buildTitleRacePlayer(WebSoccer $websoccer, DbConnection $db, array $data) {
		$tid = (int) (isset($data['team_id']) ? $data['team_id'] : 0);
		$speaker = self::pickHierarchySpeaker($websoccer, $db, $tid, true);
		if ($speaker === null) {
			$speaker = self::pickAnySquadPlayer($websoccer, $db, $tid);
		}
		if ($speaker === null) {
			return array();
		}
		$sp1 = self::formatPlayerName($speaker);
		$pid = (int) (isset($speaker['id']) ? $speaker['id'] : 0);
		$club1 = (string) (isset($data['club1']) ? $data['club1'] : '');
		$tpl = array(
			'„Wir haben die Qualität, ganz oben mitzuspielen – jetzt müssen wir es konstant zeigen.“',
			'„Das ist der Lohn für harte Arbeit“, so ' . $sp1 . '. „Wir haben als Team alles gegeben.“',
		);
		$quote = $tpl[array_rand($tpl)];
		$ctx = 'Im Spitzenduell der Liga äußerte sich ' . $sp1 . ' von ' . $club1 . ' zu den Ambitionen in der Schlussphase der Saison.';
		$effects = array('morale_squad_pct' => 2.0, 'morale_speaker_pct' => 3.0);
		$effectLine = 'Wirkung (Simulation): Motivation +; Erwartungsdruck steigt leicht.';
		self::applyVoiceEffects($db, $tid, $pid, $effects, 1);
		return array(
			'category' => 'voices',
			'title' => '🎤 Stimmen zum Titelrennen - ' . $sp1,
			'body' => self::formatBody($quote . "\n\n" . $ctx, $effectLine),
		);
	}

	/**
	 * @param array<string,mixed> $data
	 * @return array{category:string,title:string,body:string}|array{}
	 */
	private static function buildLoyaltyPlayer(WebSoccer $websoccer, DbConnection $db, array $data) {
		$tid = (int) (isset($data['team_id']) ? $data['team_id'] : 0);
		$row = isset($data['player_row']) && is_array($data['player_row']) ? $data['player_row'] : null;
		if ($row === null) {
			return array();
		}
		$sp1 = self::formatPlayerName($row);
		$pid = (int) (isset($row['id']) ? $row['id'] : 0);
		$club1 = (string) (isset($data['club1']) ? $data['club1'] : '');
		$tpl = array(
			'„Ich fühle mich hier einfach wohl“, erklärte ' . $sp1 . '. „Der Verein hat große Ziele, und ich möchte Teil dieser Entwicklung sein.“',
			'„Der Verein hat Vertrauen in mich gezeigt – das wollte ich zurückgeben“, sagte ' . $sp1 . '.',
			'„Wir haben hier noch viel vor. Ich glaube an das Projekt“, betonte ' . $sp1 . ' im Gespräch über ' . $club1 . '.',
		);
		$quote = $tpl[array_rand($tpl)];
		$ctx = $sp1 . ' spricht über die Zukunft bei ' . $club1 . ' – die Fans interpretieren die Worte als klares Bekenntnis.';
		$effects = array('morale_speaker_pct' => 2.0, 'chem_squad_pts' => 2);
		$effectLine = 'Wirkung (Simulation): Fanbeliebtheit +2; Teamchemie leicht +.';
		self::applyVoiceEffects($db, $tid, $pid, $effects, 2);
		return array(
			'category' => 'voices',
			'title' => '🎤 Stimmen: Bekenntnis zu ' . $club1 . ' - ' . $sp1,
			'body' => self::formatBody($quote . "\n\n" . $ctx, $effectLine),
		);
	}
}
