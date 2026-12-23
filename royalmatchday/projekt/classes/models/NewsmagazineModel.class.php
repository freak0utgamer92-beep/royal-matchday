<?php

class NewsmagazineModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return true;
	}

	public function getTemplateParameters() {
		NewsmagazineService::ensureSchema($this->_db);
		NewsmagazineService::publishDueDrafts($this->_db);

		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$ligaId = 0;
		if ($clubId > 0) {
			$r = $this->_db->querySelect('liga_id', 'verein', 'id = %d', $clubId, 1);
			$row = $r ? $r->fetch_array() : null;
			if ($r) { $r->free(); }
			$ligaId = $row ? (int) $row['liga_id'] : 0;
		}
		$issueId = (int) $this->_websoccer->getRequestParameter('issue');
		$pageNo = (int) $this->_websoccer->getRequestParameter('p');
		if ($pageNo < 1 || $pageNo > 5) { $pageNo = 1; }
		$list = array();
		$issue = null;
		$league = null;
		$issueView = null;
		if ($ligaId > 0) {
			// Fallback without cron, scoped to the selected league to keep page loads predictable.
			NewsmagazineService::processAutoGeneration($this->_websoccer, $this->_db, $ligaId);
			if (class_exists('NewsmagazineService')) {
				NewsmagazineService::ensureSpecialIssuesForLeague($this->_websoccer, $this->_db, $ligaId, array());
			}
			$this->ensureLatestIssuePublishedForLeague($ligaId);
			$list = $this->enrichArchiveIssues(NewsmagazineService::getIssuesForLeague($this->_db, $ligaId, 25));
			if ($issueId > 0) {
				$tmp = NewsmagazineService::getIssueById($this->_db, $issueId, false);
				if ($tmp && (int) $tmp['liga_id'] === $ligaId) {
					$issue = $tmp;
				}
			}
			if (!$issue && count($list) > 0) {
				// Default: always show newest published issue.
				$issue = NewsmagazineService::getIssueById($this->_db, (int) $list[0]['id'], false);
			}
			if ($issue) {
				$title = (string) ($issue['title'] ?? '');
				$isSeasonSpecial = (stripos($title, 'Saisonvorschau') !== false || stripos($title, 'Saisonrückblick') !== false);
				if ($isSeasonSpecial) {
					$issue = $this->mergeSeasonSpecialArticlesIfMissing($issue, $ligaId);
				}
				$issueView = $this->buildIssueView($issue, $pageNo);
			}
			if (class_exists('LeagueDataService')) {
				$league = LeagueDataService::getLeagueById($this->_websoccer, $this->_db, $ligaId);
			} else {
				$r = $this->_db->querySelect('id,name,kurz,land,logo', 'liga', 'id = %d', (int) $ligaId, 1);
				$l = $r ? $r->fetch_array() : null;
				if ($r) { $r->free(); }
				if ($l) {
					$league = array(
						'league_id' => (int) $l['id'],
						'league_name' => (string) $l['name'],
						'league_logo' => isset($l['logo']) ? (string) $l['logo'] : ''
					);
				}
			}
		}

		return array(
			'nm_liga_id' => $ligaId,
			'nm_issues' => $list,
			'nm_issue' => $issue,
			'nm_league' => $league,
			'nm_issue_view' => $issueView,
			'nm_page' => $pageNo,
			'nm_page_names' => array(1 => 'Titelstory', 2 => 'Spieltag', 3 => 'Inside', 4 => 'Elf des Tages', 5 => 'Liga & Ausblick')
		);
	}

	private function mergeSeasonSpecialArticlesIfMissing(array $issue, $ligaId) {
		$ligaId = (int) $ligaId;
		$seasonId = isset($issue['saison_id']) ? (int) $issue['saison_id'] : 0;
		if ($ligaId < 1 || $seasonId < 1) {
			return $issue;
		}
		$existing = array();
		$articles = isset($issue['articles']) && is_array($issue['articles']) ? $issue['articles'] : array();
		foreach ($articles as $a) {
			$key = isset($a['category_key']) ? (string) $a['category_key'] : '';
			if ($key !== '') {
				$existing[$key] = true;
			}
		}
		$needed = array('season_preview', 'season_storylines', 'season_mega');
		$missing = array();
		foreach ($needed as $k) {
			if (!isset($existing[$k])) {
				$missing[$k] = true;
			}
		}
		if (!count($missing)) {
			return $issue;
		}

		$sql = "SELECT A.id, A.category_key, A.title, A.body, A.sort_order
			FROM " . NewsmagazineService::TABLE_ARTICLE . " A
			INNER JOIN " . NewsmagazineService::TABLE_ISSUE . " I ON I.id = A.issue_id
			WHERE I.liga_id = " . $ligaId . "
				AND I.saison_id = " . $seasonId . "
				AND I.status = 'published'
				AND A.category_key IN ('season_preview','season_storylines','season_mega')
			ORDER BY I.id DESC, A.sort_order ASC, A.id ASC";
		$res = @$this->_db->connection->query($sql);
		if (!$res) {
			return $issue;
		}
		while ($row = $res->fetch_assoc()) {
			$cat = isset($row['category_key']) ? (string) $row['category_key'] : '';
			if ($cat === '' || !isset($missing[$cat])) {
				continue;
			}
			$articles[] = array(
				'id' => (int) ($row['id'] ?? 0),
				'category_key' => $cat,
				'title' => (string) ($row['title'] ?? ''),
				'body' => (string) ($row['body'] ?? ''),
				'sort_order' => (int) ($row['sort_order'] ?? 0),
			);
			unset($missing[$cat]);
			if (!count($missing)) {
				break;
			}
		}
		$res->free();
		$issue['articles'] = $articles;
		return $issue;
	}

	private function ensureLatestIssuePublishedForLeague($ligaId) {
		$ligaId = (int) $ligaId;
		if ($ligaId < 1) {
			return;
		}
		$sql = "SELECT id, status FROM " . NewsmagazineService::TABLE_ISSUE . "
			WHERE liga_id = " . $ligaId . "
			ORDER BY created_at DESC, id DESC
			LIMIT 1";
		$res = @$this->_db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		if ($row && isset($row['status']) && (string) $row['status'] === 'draft') {
			NewsmagazineService::publishIssue($this->_db, (int) $row['id']);
		}
	}

	private function buildIssueView(array $issue, $pageNo) {
		$ligaId = isset($issue['liga_id']) ? (int) $issue['liga_id'] : 0;
		$seasonId = isset($issue['saison_id']) ? (int) $issue['saison_id'] : 0;
		$matchday = isset($issue['spieltag']) ? (int) $issue['spieltag'] : 0;
		if ($ligaId < 1 || $seasonId < 1 || $matchday < 1) {
			return array();
		}

		$pageNo = max(1, min(5, (int) $pageNo));
		$articles = isset($issue['articles']) && is_array($issue['articles']) ? $issue['articles'] : array();
		$issueType = $this->getIssueType($issue);
		$matches = ($issueType === 'matchday' && ($pageNo === 1 || $pageNo === 2)) ? $this->getMatchdayMatches($seasonId, $ligaId, $matchday) : array();
		$topMatch = $pageNo === 1 ? $this->pickTopMatch($matches, $seasonId, $ligaId, $matchday) : null;
		$scorers = array();
		$scorersHome = array();
		$scorersGuest = array();
		$stadiumImage = '';
		$articlePlayerImages = array();
		$articleLogos = array();
		$heroTeaser = '';
		$heroHeadline = '';
		$issueId = isset($issue['id']) ? (int) $issue['id'] : 0;
		$nextTopMatch = $pageNo === 1 ? $this->getNextTopMatch($seasonId, $ligaId, $matchday + 1) : null;
		if ($topMatch) {
			$scorers = $this->getMatchScorers((int) $topMatch['id']);
			$scSplit = $this->splitScorersByTeam($scorers, (int) $topMatch['home_id'], (int) $topMatch['guest_id']);
			$scorersHome = $scSplit['home'];
			$scorersGuest = $scSplit['guest'];
			$stadiumImage = $this->getStadiumImageForClub((int) $topMatch['home_id']);
			$articlePlayerImages = $this->getArticlePlayerImages($issue, $scorers);
			$heroTeaser = $this->buildHeroTeaser($issue, $topMatch, array(), 99, 99, $issueId);
		}
		if ($pageNo === 3) {
			$articlePlayerImages = $this->getArticlePlayerImages($issue, array());
		}
		$goalTimeline = $topMatch ? $this->getGoalTimeline((int) $topMatch['id']) : array('home' => array(), 'guest' => array());
		if ($pageNo === 1) {
			$articleLogos = $this->getArticleLogos($issue, $matches, $nextTopMatch, $ligaId);
		}
		if ($topMatch) {
			$table = $this->getLeagueTableRanks($ligaId);
			$homeRank = isset($table[(int) $topMatch['home_id']]) ? (int) $table[(int) $topMatch['home_id']] : 99;
			$guestRank = isset($table[(int) $topMatch['guest_id']]) ? (int) $table[(int) $topMatch['guest_id']] : 99;
			$heroTeaser = $this->buildHeroTeaser($issue, $topMatch, $goalTimeline, $homeRank, $guestRank, $issueId);
			$heroHeadline = $this->resolveHeroHeadline($issue, $topMatch, $goalTimeline, $homeRank, $guestRank, $issueId);
		}
		$totw = $pageNo === 4 ? $this->computeTeamOfTheDay($seasonId, $ligaId, $matchday) : array();
		$playerOfMatchday = $pageNo === 4 ? $this->getPlayerOfMatchday($seasonId, $ligaId, $matchday) : null;
		$articlesByCategory = $this->groupArticlesByCategory($articles);
		$insideStories = $pageNo === 3 ? $this->buildInsideStories($articles) : array();
		$standings = $pageNo === 5 ? $this->getStandingsAtMatchday($seasonId, $ligaId, $matchday) : array();
		$previousStandings = ($pageNo === 5 && $matchday > 1) ? $this->getStandingsAtMatchday($seasonId, $ligaId, $matchday - 1) : array();
		return array(
			'matches' => $matches,
			'topMatch' => $topMatch,
			'scorers' => $scorers,
			'scorers_home' => $scorersHome,
			'scorers_guest' => $scorersGuest,
			'stadiumImage' => $stadiumImage,
			'hero_teaser' => $heroTeaser,
			'hero_headline' => $heroHeadline,
			'goal_timeline' => $goalTimeline,
			'next_top_match' => $nextTopMatch,
			'article_logos' => $articleLogos,
			'article_player_images' => $articlePlayerImages,
			'totw' => $totw,
			'player_of_matchday' => $playerOfMatchday,
			'articles' => $articles,
			'articles_by_category' => $articlesByCategory,
			'editorial_teasers' => $pageNo === 1 ? $this->buildEditorialTeasers($articles, $articlePlayerImages, $articleLogos) : array(),
			'transfer_radar' => $pageNo === 3 ? $this->getTransferRadar($articles) : array(),
			'inside_stories' => $insideStories,
			'inside_layout' => $pageNo === 3 ? NewsmagazineEditorialService::layoutForStories($insideStories) : array('mode' => 'grid'),
			'matchday_stats' => $pageNo === 2 ? $this->buildMatchdayStats($matches) : array('games' => 0, 'goals' => 0, 'home_wins' => 0, 'draws' => 0, 'away_wins' => 0),
			'standings' => $standings,
			'table_trends' => $pageNo === 5 ? $this->buildTableTrends($standings, $previousStandings) : array('winner' => null, 'loser' => null),
			'series' => $pageNo === 5 ? $this->buildLeagueSeries($seasonId, $ligaId, $matchday) : array(),
			'next_matches' => $pageNo === 5 ? $this->getNextMatches($seasonId, $ligaId, $matchday + 1, 3) : array(),
			'issue_type' => $issueType,
			'season_name' => $this->getSeasonName($seasonId)
		);
	}

	private function getNextTopMatch($seasonId, $ligaId, $nextMatchday) {
		$from = 'spiel AS M INNER JOIN verein AS H ON H.id = M.home_verein INNER JOIN verein AS G ON G.id = M.gast_verein';
		$cols = array(
			'M.id' => 'id',
			'M.home_verein' => 'home_id',
			'M.gast_verein' => 'guest_id',
			'H.name' => 'home_name',
			'G.name' => 'guest_name',
			'H.bild' => 'home_logo',
			'G.bild' => 'guest_logo'
		);
		$r = $this->_db->querySelect($cols, $from,
			"M.saison_id = %d AND M.liga_id = %d AND M.spieltag = %d AND M.spieltyp = 'Ligaspiel' ORDER BY M.id ASC",
			array((int) $seasonId, (int) $ligaId, (int) $nextMatchday), 60);
		$list = array();
		while ($row = $r->fetch_array()) { $list[] = $row; }
		$r->free();
		if (!count($list)) { return null; }
		if (class_exists('NewsmagazineService')) {
			$pick = NewsmagazineService::pickStoryPreviewMatchForMagazine($this->_db, (int) $seasonId, (int) $ligaId, (int) $nextMatchday, $list);
			if ($pick !== null) {
				return $pick;
			}
		}
		$table = $this->getLeagueTableRanks($ligaId);
		$best = null;
		$bestScore = -999999;
		foreach ($list as $m) {
			$h = isset($table[(int) $m['home_id']]) ? (int) $table[(int) $m['home_id']] : 99;
			$g = isset($table[(int) $m['guest_id']]) ? (int) $table[(int) $m['guest_id']] : 99;
			$dist = abs($h - $g);
			$titleFight = ($h <= 4 && $g <= 4) ? 6 : 0;
			$relegFight = ($h >= 15 && $g >= 15) ? 4 : 0;
			$score = (10 - min(10, $dist)) + $titleFight + $relegFight;
			if ($score > $bestScore) {
				$bestScore = $score;
				$best = $m;
			}
		}
		return $best ? $best : $list[0];
	}

	private function getLeagueTableRanks($ligaId) {
		$r = $this->_db->querySelect('id, sa_punkte, sa_tore, sa_gegentore, sa_siege', 'verein', 'liga_id = %d AND nationalteam = 0', (int) $ligaId, 60);
		$rows = array();
		while ($row = $r->fetch_array()) { $rows[] = $row; }
		$r->free();
		usort($rows, function($a, $b) {
			$pa = isset($a['sa_punkte']) ? (int) $a['sa_punkte'] : 0;
			$pb = isset($b['sa_punkte']) ? (int) $b['sa_punkte'] : 0;
			if ($pa !== $pb) { return ($pa > $pb) ? -1 : 1; }
			$da = (isset($a['sa_tore']) ? (int) $a['sa_tore'] : 0) - (isset($a['sa_gegentore']) ? (int) $a['sa_gegentore'] : 0);
			$db = (isset($b['sa_tore']) ? (int) $b['sa_tore'] : 0) - (isset($b['sa_gegentore']) ? (int) $b['sa_gegentore'] : 0);
			if ($da !== $db) { return ($da > $db) ? -1 : 1; }
			$sa = isset($a['sa_siege']) ? (int) $a['sa_siege'] : 0;
			$sb = isset($b['sa_siege']) ? (int) $b['sa_siege'] : 0;
			if ($sa !== $sb) { return ($sa > $sb) ? -1 : 1; }
			return 0;
		});
		$out = array();
		$rank = 1;
		foreach ($rows as $row) {
			$out[(int) $row['id']] = $rank;
			$rank++;
		}
		return $out;
	}

	private function getMatchdayMatches($seasonId, $ligaId, $matchday) {
		$from = 'spiel AS M INNER JOIN verein AS H ON H.id = M.home_verein INNER JOIN verein AS G ON G.id = M.gast_verein';
		$cols = array(
			'M.id' => 'id',
			'M.home_verein' => 'home_id',
			'M.gast_verein' => 'guest_id',
			'H.name' => 'home_name',
			'G.name' => 'guest_name',
			'H.bild' => 'home_logo',
			'G.bild' => 'guest_logo',
			'M.home_tore' => 'home_goals',
			'M.gast_tore' => 'guest_goals'
		);
		$r = $this->_db->querySelect($cols, $from,
			"M.saison_id = %d AND M.liga_id = %d AND M.spieltag = %d AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1' ORDER BY M.id ASC",
			array((int) $seasonId, (int) $ligaId, (int) $matchday), 60);
		$out = array();
		while ($row = $r->fetch_array()) { $out[] = $row; }
		$r->free();
		return $out;
	}

	private function pickTopMatch(array $matches, $seasonId, $ligaId, $matchday) {
		if (count($matches) < 1) {
			return null;
		}
		if (class_exists('NewsmagazineService')) {
			$pick = NewsmagazineService::pickStoryMatchForMagazine($this->_db, (int) $seasonId, (int) $ligaId, (int) $matchday, $matches);
			if ($pick !== null) {
				return $pick;
			}
		}
		usort($matches, function($a, $b) {
			$ga = (isset($a['home_goals']) ? (int) $a['home_goals'] : 0) + (isset($a['guest_goals']) ? (int) $a['guest_goals'] : 0);
			$gb = (isset($b['home_goals']) ? (int) $b['home_goals'] : 0) + (isset($b['guest_goals']) ? (int) $b['guest_goals'] : 0);
			if ($ga === $gb) { return 0; }
			return ($ga > $gb) ? -1 : 1;
		});
		return $matches[0];
	}

	private function getMatchScorers($matchId) {
		$sql = "SELECT P.id AS player_id, P.vorname, P.nachname, P.picture AS player_img, B.team_id, SUM(COALESCE(B.tore,0)) AS g
			FROM spiel_berechnung B
			INNER JOIN spieler P ON P.id = B.spieler_id
			WHERE B.spiel_id = " . (int) $matchId . " AND COALESCE(B.tore,0) > 0
			GROUP BY B.spieler_id, B.team_id
			ORDER BY g DESC, P.nachname ASC";
		$res = @$this->_db->connection->query($sql);
		$out = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$fn = isset($row['vorname']) ? (string) $row['vorname'] : '';
				$ln = isset($row['nachname']) ? (string) $row['nachname'] : '';
				$name = trim($fn . ' ' . $ln);
				$out[] = array(
					'player_id' => isset($row['player_id']) ? (int) $row['player_id'] : 0,
					'name' => $name,
					'img' => isset($row['player_img']) ? (string) $row['player_img'] : '',
					'team_id' => isset($row['team_id']) ? (int) $row['team_id'] : 0,
					'goals' => isset($row['g']) ? (int) $row['g'] : 1
				);
			}
			$res->free();
		}
		return $out;
	}

	private function splitScorersByTeam(array $scorers, $homeId, $guestId) {
		$home = array();
		$guest = array();
		foreach ($scorers as $s) {
			$tid = isset($s['team_id']) ? (int) $s['team_id'] : 0;
			if ($tid === (int) $homeId) {
				$home[] = $s;
			} elseif ($tid === (int) $guestId) {
				$guest[] = $s;
			}
		}
		return array('home' => $home, 'guest' => $guest);
	}

	private function getArticlePlayerImages(array $issue, array $scorers) {
		$map = array();
		$articles = isset($issue['articles']) && is_array($issue['articles']) ? $issue['articles'] : array();
		foreach ($articles as $a) {
			$aid = isset($a['id']) ? (int) $a['id'] : 0;
			if ($aid < 1) { continue; }
			$cat = isset($a['category_key']) ? (string) $a['category_key'] : '';
			// Für Vorschau/Expertenmeinung nutzen wir Logos statt Spielerbilder.
			if ($cat === 'preview' || $cat === 'column' || $cat === 'transfer_radar' || ((isset($a['source_kind']) && (string) $a['source_kind'] === 'transfer') && $cat !== 'transfer_feature')) { continue; }
			$title = isset($a['title']) ? (string) $a['title'] : '';
			$name = '';
			$row = null;
			$subjectPlayerId = (int) ($a['subject_player_id'] ?? 0);
			if ($subjectPlayerId > 0) {
				$r0 = $this->_db->querySelect('picture', 'spieler', "id = %d AND status = '1' AND picture <> ''", $subjectPlayerId, 1);
				if ($r0) { $row = $r0->fetch_array(); $r0->free(); }
			}
			if (preg_match('/-\s*(.+)$/u', $title, $m)) {
				$name = trim((string) $m[1]);
			}
			if (!$row && strlen($name)) {
				$parts = preg_split('/\s+/', $name);
				if (is_array($parts) && count($parts) >= 2) {
					$first = trim((string) $parts[0]);
					$last = trim((string) implode(' ', array_slice($parts, 1)));
					if (strlen($first) && strlen($last)) {
						$r1 = $this->_db->querySelect('picture', 'spieler', "status = '1' AND picture <> '' AND vorname = '%s' AND nachname = '%s' ORDER BY id DESC", array($first, $last), 1);
						if ($r1) {
							$row = $r1->fetch_array();
							$r1->free();
						}
					}
				}
				if (!$row) {
					$r2 = $this->_db->querySelect('picture', 'spieler', "status = '1' AND picture <> '' AND kunstname = '%s' ORDER BY id DESC", $name, 1);
					if ($r2) {
						$row = $r2->fetch_array();
						$r2->free();
					}
				}
			}
			if ($row && isset($row['picture']) && strlen((string) $row['picture'])) {
				$map[$aid] = (string) $row['picture'];
			}
		}
		return $map;
	}

	private function getArticleLogos(array $issue, array $matches, $nextTopMatch, $ligaId) {
		$clubByName = array();
		foreach ($matches as $m) {
			$hn = $this->lower(trim((string) $m['home_name']));
			$gn = $this->lower(trim((string) $m['guest_name']));
			if (strlen($hn)) { $clubByName[$hn] = isset($m['home_logo']) ? (string) $m['home_logo'] : ''; }
			if (strlen($gn)) { $clubByName[$gn] = isset($m['guest_logo']) ? (string) $m['guest_logo'] : ''; }
		}
		if ($nextTopMatch) {
			$hn = $this->lower(trim((string) $nextTopMatch['home_name']));
			$gn = $this->lower(trim((string) $nextTopMatch['guest_name']));
			if (strlen($hn)) { $clubByName[$hn] = isset($nextTopMatch['home_logo']) ? (string) $nextTopMatch['home_logo'] : ''; }
			if (strlen($gn)) { $clubByName[$gn] = isset($nextTopMatch['guest_logo']) ? (string) $nextTopMatch['guest_logo'] : ''; }
		}
		$leagueLogo = '';
		$lr = $this->_db->querySelect('logo', 'liga', 'id = %d', (int) $ligaId, 1);
		$lrow = $lr ? $lr->fetch_array() : null;
		if ($lr) { $lr->free(); }
		if ($lrow && isset($lrow['logo'])) { $leagueLogo = (string) $lrow['logo']; }

		$out = array();
		$articles = isset($issue['articles']) && is_array($issue['articles']) ? $issue['articles'] : array();
		foreach ($articles as $a) {
			$aid = isset($a['id']) ? (int) $a['id'] : 0;
			if ($aid < 1) { continue; }
			$text = $this->lower(((string) (isset($a['title']) ? $a['title'] : '')) . ' ' . ((string) (isset($a['body']) ? $a['body'] : '')));
			$logos = array();
			foreach ($clubByName as $name => $logo) {
				if (!strlen($logo)) { continue; }
				if ($this->contains($text, $name)) {
					$logos[] = $logo;
					if (count($logos) >= 2) { break; }
				}
			}
			if (!count($logos) && isset($a['category_key']) && (string) $a['category_key'] === 'preview' && $nextTopMatch) {
				if (strlen((string) $nextTopMatch['home_logo'])) { $logos[] = (string) $nextTopMatch['home_logo']; }
				if (strlen((string) $nextTopMatch['guest_logo'])) { $logos[] = (string) $nextTopMatch['guest_logo']; }
			}
			if (!count($logos) && isset($a['category_key']) && (string) $a['category_key'] === 'column' && strlen($leagueLogo)) {
				$out[$aid] = array('league' => $leagueLogo, 'clubs' => array());
			} else {
				$out[$aid] = array('league' => '', 'clubs' => $logos);
			}
		}
		return $out;
	}

	private function lower($s) {
		$s = (string) $s;
		return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
	}

	private function contains($haystack, $needle) {
		$haystack = (string) $haystack;
		$needle = (string) $needle;
		if ($needle === '') { return false; }
		if (function_exists('mb_strpos')) {
			return mb_strpos($haystack, $needle, 0, 'UTF-8') !== false;
		}
		return strpos($haystack, $needle) !== false;
	}

	private function getGoalTimeline($matchId) {
		$sql = "SELECT R.id, R.minute, R.playernames, R.goals, T.aktion AS msgtype, T.nachricht AS message_template
			FROM matchreport R
			INNER JOIN spiel_text T ON T.id = R.message_id
			WHERE R.match_id = " . (int) $matchId . "
			ORDER BY R.minute ASC, R.id ASC";
		$res = @$this->_db->connection->query($sql);
		$rows = array();
		if ($res) {
			while ($r = $res->fetch_assoc()) { $rows[] = $r; }
			$res->free();
		}
		if (!count($rows)) { return array('home' => array(), 'guest' => array()); }
		$events = array();
		$prevHome = 0;
		$prevGuest = 0;
		foreach ($rows as $m) {
			$score = isset($m['goals']) ? (string) $m['goals'] : '';
			if (!preg_match('/^\s*(\d+)\s*:\s*(\d+)\s*$/', $score, $gm)) { continue; }
			$h = (int) $gm[1];
			$g = (int) $gm[2];
			$dH = $h - $prevHome;
			$dG = $g - $prevGuest;
			if ($dH !== 1 && $dG !== 1) {
				$prevHome = $h;
				$prevGuest = $g;
				continue;
			}
			$players = isset($m['playernames']) ? explode(';', (string) $m['playernames']) : array();
			$scorer = '';
			if (class_exists('MatchTickerViewHelper')) {
				$scorer = trim(MatchTickerViewHelper::extractScorerPlayerName(
					(string) ($m['msgtype'] ?? ''),
					(string) ($m['playernames'] ?? ''),
					(string) ($m['message_template'] ?? '')
				));
			}
			if ($scorer === '') {
				$scorer = count($players) ? trim((string) $players[0]) : '';
			}
			$minute = isset($m['minute']) ? (int) $m['minute'] : 0;
			$events[] = array(
				'team' => ($dH === 1) ? 'home' : 'guest',
				'scorer' => $scorer,
				'minute' => $minute,
				'score' => $h . ':' . $g
			);
			$prevHome = $h;
			$prevGuest = $g;
		}
		$out = array('home' => array(), 'guest' => array());
		foreach ($events as $e) {
			$t = ($e['team'] === 'home') ? 'home' : 'guest';
			$out[$t][] = array(
				'label' => $e['score'] . " " . $e['minute'] . "'",
				'scorer' => $e['scorer'],
				'minute' => (int) $e['minute'],
				'team' => (string) $e['team']
			);
		}
		return $out;
	}

	private function resolveHeroHeadline(array $issue, array $topMatch, array $goalTimeline, $homeRank, $guestRank, $issueId) {
		$articles = isset($issue['articles']) && is_array($issue['articles']) ? $issue['articles'] : array();
		foreach ($articles as $a) {
			$cat = isset($a['category_key']) ? (string) $a['category_key'] : '';
			if ($cat !== 'matchreport') {
				continue;
			}
			$t = trim(isset($a['title']) ? (string) $a['title'] : '');
			if (strlen($t) < 12) {
				continue;
			}
			if (strpos($t, 'Spielberichte -') === 0) {
				continue;
			}
			return $t;
		}
		return $this->buildHeroHeadline($topMatch, $goalTimeline, $homeRank, $guestRank, $issueId);
	}

	private function buildHeroTeaser(array $issue, array $topMatch, array $goalTimeline, $homeRank, $guestRank, $issueId) {
		$articles = isset($issue['articles']) && is_array($issue['articles']) ? $issue['articles'] : array();
		$body = '';
		foreach ($articles as $a) {
			$cat = isset($a['category_key']) ? (string) $a['category_key'] : '';
			if ($cat === 'matchreport' || $cat === 'column') {
				$body = isset($a['body']) ? trim((string) $a['body']) : '';
				if (strlen($body)) { break; }
			}
		}
		if (!strlen($body) && count($articles)) {
			$body = isset($articles[0]['body']) ? trim((string) $articles[0]['body']) : '';
		}
		$home = (string) $topMatch['home_name'];
		$guest = (string) $topMatch['guest_name'];
		$hg = isset($topMatch['home_goals']) ? (int) $topMatch['home_goals'] : 0;
		$gg = isset($topMatch['guest_goals']) ? (int) $topMatch['guest_goals'] : 0;
		$draw = ($hg === $gg);
		$total = $hg + $gg;
		$diff = abs($hg - $gg);
		$winner = $draw ? '' : (($hg > $gg) ? $home : $guest);
		$loser = $draw ? '' : (($hg > $gg) ? $guest : $home);
		$winnerRank = ($hg > $gg) ? (int) $homeRank : (int) $guestRank;
		$loserRank = ($hg > $gg) ? (int) $guestRank : (int) $homeRank;
		$surprise = (!$draw && $winnerRank - $loserRank >= 6);
		$lastMinute = 0;
		$comeback = false;
		$isDerby = false;
		$all = array_merge(
			isset($goalTimeline['home']) && is_array($goalTimeline['home']) ? $goalTimeline['home'] : array(),
			isset($goalTimeline['guest']) && is_array($goalTimeline['guest']) ? $goalTimeline['guest'] : array()
		);
		if (count($all)) {
			usort($all, function($a, $b) {
				$ma = isset($a['minute']) ? (int) $a['minute'] : 0;
				$mb = isset($b['minute']) ? (int) $b['minute'] : 0;
				if ($ma === $mb) { return 0; }
				return ($ma < $mb) ? -1 : 1;
			});
			$h = 0; $g = 0;
			foreach ($all as $e) {
				$team = isset($e['team']) ? (string) $e['team'] : '';
				if ($team === 'home') { $h++; } else { $g++; }
				$minute = isset($e['minute']) ? (int) $e['minute'] : 0;
				if ($minute > $lastMinute) { $lastMinute = $minute; }
				if (!$draw) {
					if ($winner === $home && $h < $g) { $comeback = true; }
					if ($winner === $guest && $g < $h) { $comeback = true; }
				}
			}
		}
		$lateDrama = (!$draw && $lastMinute >= 88);
		$hLower = function_exists('mb_strtolower') ? mb_strtolower($home, 'UTF-8') : strtolower($home);
		$gLower = function_exists('mb_strtolower') ? mb_strtolower($guest, 'UTF-8') : strtolower($guest);
		$tokens = array('united','city','real','atletico','atleti','barcelona','bayern','dortmund','madrid','inter','milan','juventus','roma','lazio','porto','benfica');
		foreach ($tokens as $t) {
			if (strpos($hLower, $t) !== false && strpos($gLower, $t) !== false) { $isDerby = true; break; }
		}

		$sp1 = '';
		$scorers = $this->getMatchScorers((int) $topMatch['id']);
		if (count($scorers)) {
			$sp1 = (string) $scorers[0]['name'];
		}
		if (!strlen($sp1)) {
			$sp1 = $winner ? $winner : $home;
		}

		$templates = array();
		if ($draw && $total === 0) {
			$templates = array(
				"Die Partie zwischen {ma1} und {ma2} blieb über weite Strecken ereignisarm. Beide Teams agierten vorsichtig und vermieden Risiken, sodass klare Torchancen Mangelware blieben.",
				"Ein Spiel ohne große Höhepunkte endete zwischen {ma1} und {ma2} ohne klaren Sieger. Defensiv standen beide Teams sicher, offensiv fehlten jedoch die entscheidenden Ideen."
			);
		} elseif ($isDerby) {
			$templates = array(
				"Das Derby zwischen {ma1} und {ma2} hielt, was es versprach. Emotionen, intensive Zweikämpfe und eine aufgeheizte Atmosphäre bestimmten das Spielgeschehen. Am Ende setzte sich {win} knapp durch.",
				"In einem leidenschaftlich geführten Derby behielt {win} die Oberhand. Beide Teams schenkten sich nichts, doch in den entscheidenden Momenten war {win} einen Schritt konsequenter."
			);
		} elseif ($comeback) {
			$templates = array(
				"{win} bewies große Moral und drehte ein bereits verloren geglaubtes Spiel gegen {lose}. Nach einem Rückstand kämpfte sich das Team zurück und nutzte die sich bietenden Chancen konsequent.",
				"Was lange nach einem Sieg für {lose} aussah, entwickelte sich am Ende zu einem Comeback von {win}. Mit zunehmender Spieldauer übernahm das Team die Kontrolle und belohnte sich für den hohen Aufwand."
			);
		} elseif ($lateDrama) {
			$templates = array(
				"Die Entscheidung fiel erst in den Schlussminuten: {win} sicherte sich mit einem späten Treffer den Sieg gegen {lose}. Zuvor war die Partie völlig offen und hätte in beide Richtungen kippen können.",
				"Ein dramatisches Ende bescherte {win} den Sieg. In einer lange ausgeglichenen Partie gelang in den letzten Minuten der entscheidende Treffer – sehr zum Jubel der Fans."
			);
		} elseif ($surprise) {
			$templates = array(
				"Für eine Überraschung sorgte {win}, das sich gegen {lose} durchsetzen konnte. Trotz klarer Rollenverteilung vor dem Spiel zeigte {win} eine mutige und disziplinierte Leistung und nutzte seine Chancen konsequent.",
				"Mit einer starken Vorstellung gelang {win} ein unerwarteter Erfolg gegen {lose}. Während der Favorit nie richtig ins Spiel fand, überzeugte {win} mit Einsatz, Effizienz und einer geschlossenen Mannschaftsleistung."
			);
		} elseif (!$draw && $diff >= 4) {
			$templates = array(
				"{win} dominierte die Partie gegen {lose} über die gesamte Spielzeit und ließ keinen Zweifel am Sieger aufkommen. Bereits früh setzte das Team die entscheidenden Akzente und kontrollierte das Spielgeschehen nach Belieben.",
				"Ein einseitiges Spiel fand einen klaren Sieger: {win}. Von Beginn an zeigte das Team eine konzentrierte und dominante Leistung, während {lose} kaum Zugriff auf das Spiel bekam. {sp1} ragte dabei besonders heraus."
			);
		} elseif ($total >= 6) {
			$templates = array(
				"Was für ein Spiel! {ma1} und {ma2} lieferten sich ein echtes Torfestival, das die Fans begeisterte. Offensiv ging es hin und her, während beide Defensivreihen immer wieder Probleme offenbarten. {sp1} war dabei einer der auffälligsten Akteure und trug maßgeblich zum offenen Schlagabtausch bei.",
				"In einer wilden Partie setzte sich {win} am Ende gegen {lose} durch. Das Spiel war geprägt von schnellen Umschaltmomenten, vielen Torchancen und einer hohen Intensität. Für die Zuschauer war es ein echtes Highlight – für die Trainer dagegen eher ein Spiel mit viel Gesprächsbedarf."
			);
		} elseif ($draw || $diff <= 1) {
			$templates = array(
				"Ein intensives und lange ausgeglichenes Spiel endete schließlich mit einem Sieg für {win}. Beide Teams lieferten sich über weite Strecken ein Duell auf Augenhöhe, in dem kleine Details den Unterschied machten. Besonders {sp1} setzte immer wieder Akzente und war entscheidend am Spielverlauf beteiligt.",
				"{win} konnte sich in einer umkämpften Partie gegen {lose} durchsetzen. Die Begegnung war geprägt von vielen Zweikämpfen und taktischer Disziplin auf beiden Seiten. Am Ende war es die bessere Chancenverwertung, die den Ausschlag zugunsten von {win} gab."
			);
		} else {
			$templates = array(
				"{win} setzte sich in einer intensiven Partie gegen {lose} durch. Während die erste Halbzeit noch ausgeglichen verlief, übernahm {win} nach der Pause zunehmend die Kontrolle. Besonders {sp1} sorgte mit mehreren Aktionen für Gefahr und war ein entscheidender Faktor im Spiel."
			);
		}

		$t = $this->pickDeterministicTemplate($templates, 'teaser:' . (int) $issueId . ':' . (int) ($topMatch['id'] ?? 0));
		$repl = array(
			'{ma1}' => $home,
			'{ma2}' => $guest,
			'{win}' => $winner ? $winner : $home,
			'{lose}' => $loser ? $loser : $guest,
			'{sp1}' => $sp1
		);
		$generated = strtr($t, $repl);

		// Falls GPT/Editor bereits einen guten Intro-Text geliefert hat, nicht überschreiben.
		if (strlen($body) >= 70) {
			$normalized = preg_replace('/\s+/', ' ', $body);
			if (preg_match('/^(.{60,320}?[\.!\?])(\s|$)/u', (string) $normalized, $m)) {
				return trim((string) $m[1]);
			}
		}
		return $generated;
	}

	private function buildHeroHeadline(array $m, array $goalTimeline, $homeRank, $guestRank, $issueId) {
		$home = (string) $m['home_name'];
		$guest = (string) $m['guest_name'];
		$hg = isset($m['home_goals']) ? (int) $m['home_goals'] : 0;
		$gg = isset($m['guest_goals']) ? (int) $m['guest_goals'] : 0;
		$total = $hg + $gg;
		$diff = abs($hg - $gg);
		$draw = ($hg === $gg);
		$winner = $draw ? '' : (($hg > $gg) ? $home : $guest);
		$loser = $draw ? '' : (($hg > $gg) ? $guest : $home);
		$winnerRank = ($hg > $gg) ? (int) $homeRank : (int) $guestRank;
		$loserRank = ($hg > $gg) ? (int) $guestRank : (int) $homeRank;

		$all = array_merge(
			isset($goalTimeline['home']) && is_array($goalTimeline['home']) ? $goalTimeline['home'] : array(),
			isset($goalTimeline['guest']) && is_array($goalTimeline['guest']) ? $goalTimeline['guest'] : array()
		);
		$lastMinute = 0;
		$comeback = false;
		if (count($all)) {
			usort($all, function($a, $b) {
				$ma = isset($a['minute']) ? (int) $a['minute'] : 0;
				$mb = isset($b['minute']) ? (int) $b['minute'] : 0;
				if ($ma === $mb) { return 0; }
				return ($ma < $mb) ? -1 : 1;
			});
			$h = 0; $g = 0;
			foreach ($all as $e) {
				$team = isset($e['team']) ? (string) $e['team'] : '';
				if ($team === 'home') { $h++; } else { $g++; }
				$minute = isset($e['minute']) ? (int) $e['minute'] : 0;
				if ($minute > $lastMinute) { $lastMinute = $minute; }
				if (!$draw) {
					if ($winner === $home && $h < $g) { $comeback = true; }
					if ($winner === $guest && $g < $h) { $comeback = true; }
				}
			}
		}
		$lateDrama = (!$draw && $lastMinute >= 88);
		$surprise = (!$draw && $winnerRank - $loserRank >= 6);

		$templates = array();
		if ($draw && $total === 0) {
			$templates = array(
				"Keine Tore: {ma1} und {ma2} trennen sich remis",
				"Torloses Remis zwischen {ma1} und {ma2}",
				"Wenig Highlights im Spiel zwischen {ma1} und {ma2}"
			);
		} elseif ($comeback) {
			$templates = array(
				"{ma1} dreht Spiel gegen {ma2}",
				"Comeback! {ma1} bezwingt {ma2} nach Rückstand",
				"Starke Moral: {ma1} kämpft sich gegen {ma2} zurück"
			);
		} elseif ($lateDrama) {
			$templates = array(
				"Spätes Drama: {ma1} schlägt {ma2}",
				"Last-Minute-Sieg für {ma1} gegen {ma2}",
				"{ma2} kassiert späten K.o. gegen {ma1}"
			);
		} elseif ($surprise) {
			$templates = array(
				"Überraschung! {ma2} schlägt {ma1}",
				"Sensation gegen Favorit: {ma2} bezwingt {ma1}",
				"Favoritensturz: {ma2} besiegt {ma1}"
			);
		} elseif (!$draw && $diff >= 4) {
			$templates = array(
				"{ma1} dominiert {ma2} nach Belieben",
				"Klare Sache: {ma1} lässt {ma2} keine Chance",
				"Machtdemonstration von {ma1} gegen {ma2}"
			);
		} elseif ($total >= 6) {
			$templates = array(
				"{ma2} verliert Spektakel gegen {ma1}",
				"Torfestival! {ma1} bezwingt {ma2}",
				"Tore satt! {ma1} setzt sich gegen {ma2} durch"
			);
		} elseif ($draw) {
			$templates = array(
				"{ma1} und {ma2} teilen die Punkte",
				"Remis zwischen {ma1} und {ma2}",
				"Keine Entscheidung im Duell {ma1} gegen {ma2}"
			);
		} else {
			$templates = array(
				"{ma1} setzt sich gegen {ma2} durch",
				"{ma1} gewinnt Duell gegen {ma2}",
				"{ma2} unterliegt {ma1} in umkämpfter Partie"
			);
		}

		$t = $this->pickDeterministicTemplate($templates, 'headline:' . (int) $issueId . ':' . (int) ($m['id'] ?? 0));
		// Replace placeholders from winner perspective.
		if ($draw) {
			$out = str_replace(array('{ma1}','{ma2}'), array($home, $guest), $t);
		} else {
			$out = str_replace(array('{ma1}','{ma2}'), array($winner, $loser), $t);
		}
		return $out;
	}

	private function pickDeterministicTemplate(array $templates, $seedKey) {
		if (!count($templates)) { return ''; }
		$key = (string) $seedKey;
		$hash = function_exists('crc32') ? (int) crc32($key) : 0;
		$idx = abs($hash) % count($templates);
		return (string) $templates[$idx];
	}

	private function groupArticlesByCategory(array $articles) {
		$out = array();
		foreach ($articles as $article) {
			$key = isset($article['category_key']) ? (string) $article['category_key'] : 'other';
			if (!isset($out[$key])) { $out[$key] = array(); }
			$out[$key][] = $article;
		}
		return $out;
	}

	private function buildInsideStories(array $articles) {
		$allowed = array('rumor', 'locker_room', 'hierarchy', 'interview', 'voices', 'column', 'transfer_feature');
		$priority = array('rumor' => 18, 'transfer_feature' => 17, 'locker_room' => 14, 'hierarchy' => 13, 'interview' => 11, 'voices' => 10, 'column' => 8);
		$out = array();
		foreach ($articles as $article) {
			$category = (string) ($article['category_key'] ?? '');
			if (!in_array($category, $allowed, true)) continue;
			if ($category === 'rumor' && (string) ($article['source_kind'] ?? '') === 'transfer') continue;
			$body = trim((string) ($article['body'] ?? ''));
			$score = (int) ($article['news_score'] ?? 0);
			if ($score < 1) $score = min(79, (int) ($priority[$category] ?? 5) + (int) floor(strlen($body) / 18));
			$article['news_score'] = $score;
			$article['score'] = $score;
			$article['story_depth'] = (string) ($article['story_depth'] ?? '') !== '' ? (string) $article['story_depth'] : NewsmagazineEditorialService::depthForScore($score);
			$article['label'] = $this->articleCategoryLabel($category);
			$out[] = $article;
		}
		usort($out, function($a, $b) { return ((int) $b['news_score'] <=> (int) $a['news_score']) ?: ((int) ($a['sort_order'] ?? 0) <=> (int) ($b['sort_order'] ?? 0)); });
		return array_slice($out, 0, 5);
	}

	private function buildEditorialTeasers(array $articles, array $pictures, array $logos) {
		$priority = array('preview' => 10, 'rumor' => 20, 'transfer_feature' => 25, 'locker_room' => 28, 'hierarchy' => 29, 'interview' => 30, 'voices' => 40, 'column' => 50);
		$items = array();
		foreach ($articles as $article) {
			$cat = isset($article['category_key']) ? (string) $article['category_key'] : '';
			if ($cat === 'rumor' && isset($article['source_kind']) && (string) $article['source_kind'] === 'transfer') { continue; }
			if (!isset($priority[$cat])) { continue; }
			$id = (int) (isset($article['id']) ? $article['id'] : 0);
			$body = trim(preg_replace('/\s+/', ' ', strip_tags((string) (isset($article['body']) ? $article['body'] : ''))));
			$items[] = array(
				'id' => $id,
				'category' => $cat,
				'label' => $this->articleCategoryLabel($cat),
				'title' => (string) (isset($article['title']) ? $article['title'] : ''),
				'teaser' => function_exists('mb_substr') ? mb_substr($body, 0, 145, 'UTF-8') : substr($body, 0, 145),
				'picture' => isset($pictures[$id]) ? (string) $pictures[$id] : '',
				'logos' => isset($logos[$id]['clubs']) ? array_slice((array) $logos[$id]['clubs'], 0, 2) : array(),
				'priority' => $priority[$cat]
			);
		}
		usort($items, function($a, $b) { return $a['priority'] <=> $b['priority']; });
		return array_slice($items, 0, 4);
	}

	private function articleCategoryLabel($category) {
		$labels = array(
			'preview' => 'Topspiel-Vorschau',
			'rumor' => 'Gerüchteküche',
			'transfer_feature' => 'Bestätigt',
			'locker_room' => 'Kabinenreport',
			'hierarchy' => 'Teamhierarchie',
			'interview' => 'Interview',
			'voices' => 'Stimme des Tages',
			'column' => 'Meinung'
		);
		return isset($labels[$category]) ? $labels[$category] : 'Im Magazin';
	}

	private function getTransferRadar(array $articles) {
		$items = array();
		foreach ($articles as $article) {
			$cat = isset($article['category_key']) ? (string) $article['category_key'] : '';
			if ($cat === 'transfer_radar') {
				$decoded = json_decode((string) (isset($article['body']) ? $article['body'] : ''), true);
				if (is_array($decoded)) { $items = $decoded; }
				continue;
			}
			if ($cat === 'rumor' && isset($article['source_kind']) && (string) $article['source_kind'] === 'transfer') {
				$title = trim((string) (isset($article['title']) ? $article['title'] : ''));
				$body = trim((string) (isset($article['body']) ? $article['body'] : ''));
				$playerName = preg_replace('/^(Transfer|Leihe)\s*:\s*/u', '', $title);
				$parts = preg_split('/\s+(?:→|-)\s+/u', $playerName);
				$amount = 0;
				if (preg_match('/Ablöse:\s*([0-9 .]+)/u', $body, $feeMatch)) { $amount = (int) preg_replace('/\D+/', '', $feeMatch[1]); }
				$items[] = array('player' => is_array($parts) ? trim((string) $parts[0]) : $title, 'from' => '', 'to' => '', 'from_logo' => '', 'to_logo' => '', 'amount' => $amount, 'is_loan' => stripos($title, 'Leihe:') === 0 ? 1 : 0, 'score' => 50, 'tier' => 'brief', 'created_at' => 0);
			}
		}
		usort($items, function($a, $b) {
			$sa = (int) (isset($a['score']) ? $a['score'] : 0);
			$sb = (int) (isset($b['score']) ? $b['score'] : 0);
			return $sa === $sb ? 0 : ($sa > $sb ? -1 : 1);
		});
		return array_slice($items, 0, 7);
	}

	private function buildMatchdayStats(array $matches) {
		$out = array('games' => count($matches), 'goals' => 0, 'home_wins' => 0, 'draws' => 0, 'away_wins' => 0);
		foreach ($matches as $match) {
			$home = (int) (isset($match['home_goals']) ? $match['home_goals'] : 0);
			$away = (int) (isset($match['guest_goals']) ? $match['guest_goals'] : 0);
			$out['goals'] += $home + $away;
			if ($home > $away) { $out['home_wins']++; }
			elseif ($home < $away) { $out['away_wins']++; }
			else { $out['draws']++; }
		}
		return $out;
	}

	private function getStandingsAtMatchday($seasonId, $ligaId, $matchday) {
		$teams = array();
		$sql = "SELECT M.spieltag,M.berechnet,M.home_verein,M.gast_verein,M.home_tore,M.gast_tore,H.name AS home_name,H.bild AS home_logo,G.name AS guest_name,G.bild AS guest_logo
			FROM spiel M
			INNER JOIN verein H ON H.id=M.home_verein
			INNER JOIN verein G ON G.id=M.gast_verein
			WHERE M.saison_id=" . (int) $seasonId . " AND M.liga_id=" . (int) $ligaId . " AND M.spieltyp='Ligaspiel'
			ORDER BY M.spieltag ASC,M.id ASC";
		$res = @$this->_db->connection->query($sql);
		if ($res) {
			while ($m = $res->fetch_assoc()) {
				$h = (int) $m['home_verein']; $g = (int) $m['gast_verein'];
				if (!isset($teams[$h])) { $teams[$h] = array('id' => $h, 'name' => (string) $m['home_name'], 'logo' => (string) $m['home_logo'], 'played' => 0, 'points' => 0, 'goals_for' => 0, 'goals_against' => 0, 'wins' => 0); }
				if (!isset($teams[$g])) { $teams[$g] = array('id' => $g, 'name' => (string) $m['guest_name'], 'logo' => (string) $m['guest_logo'], 'played' => 0, 'points' => 0, 'goals_for' => 0, 'goals_against' => 0, 'wins' => 0); }
				if ((int) $m['berechnet'] !== 1 || (int) $m['spieltag'] > (int) $matchday) { continue; }
				$hg = (int) $m['home_tore']; $gg = (int) $m['gast_tore'];
				$teams[$h]['played']++; $teams[$g]['played']++;
				$teams[$h]['goals_for'] += $hg; $teams[$h]['goals_against'] += $gg;
				$teams[$g]['goals_for'] += $gg; $teams[$g]['goals_against'] += $hg;
				if ($hg > $gg) { $teams[$h]['points'] += 3; $teams[$h]['wins']++; }
				elseif ($hg < $gg) { $teams[$g]['points'] += 3; $teams[$g]['wins']++; }
				else { $teams[$h]['points']++; $teams[$g]['points']++; }
			}
			$res->free();
		}
		$rows = array_values($teams);
		foreach ($rows as &$row) { $row['goal_difference'] = $row['goals_for'] - $row['goals_against']; }
		unset($row);
		usort($rows, function($a, $b) {
			if ($a['points'] !== $b['points']) { return $b['points'] <=> $a['points']; }
			if ($a['goal_difference'] !== $b['goal_difference']) { return $b['goal_difference'] <=> $a['goal_difference']; }
			if ($a['goals_for'] !== $b['goals_for']) { return $b['goals_for'] <=> $a['goals_for']; }
			return strcmp($a['name'], $b['name']);
		});
		$rank = 1;
		foreach ($rows as &$row) { $row['rank'] = $rank++; }
		unset($row);
		return $rows;
	}

	private function buildTableTrends(array $current, array $previous) {
		$prevRanks = array();
		foreach ($previous as $row) { $prevRanks[(int) $row['id']] = (int) $row['rank']; }
		$winner = null; $loser = null;
		foreach ($current as $row) {
			$old = isset($prevRanks[(int) $row['id']]) ? $prevRanks[(int) $row['id']] : (int) $row['rank'];
			$row['movement'] = $old - (int) $row['rank'];
			if ($winner === null || $row['movement'] > $winner['movement']) { $winner = $row; }
			if ($loser === null || $row['movement'] < $loser['movement']) { $loser = $row; }
		}
		return array('winner' => $winner, 'loser' => $loser);
	}

	private function buildLeagueSeries($seasonId, $ligaId, $matchday) {
		$sql = "SELECT M.spieltag,M.home_verein,M.gast_verein,M.home_tore,M.gast_tore AS guest_tore,H.name AS home_name,H.bild AS home_logo,G.name AS guest_name,G.bild AS guest_logo FROM spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein WHERE M.saison_id=" . (int) $seasonId . " AND M.liga_id=" . (int) $ligaId . " AND M.spieltyp='Ligaspiel' AND M.berechnet='1' AND M.spieltag <= " . (int) $matchday . " ORDER BY M.spieltag DESC,M.id DESC";
		$res = @$this->_db->connection->query($sql);
		$profiles = array();
		if ($res) {
			while ($m = $res->fetch_assoc()) {
				$hg = (int) $m['home_tore']; $gg = (int) $m['guest_tore'];
				$pairs = array(
					array((int) $m['home_verein'], (string) $m['home_name'], (string) $m['home_logo'], $hg > $gg ? 'W' : ($hg === $gg ? 'D' : 'L'), $gg === 0),
					array((int) $m['gast_verein'], (string) $m['guest_name'], (string) $m['guest_logo'], $gg > $hg ? 'W' : ($hg === $gg ? 'D' : 'L'), $hg === 0)
				);
				foreach ($pairs as $p) {
					if (!isset($profiles[$p[0]])) { $profiles[$p[0]] = array('name' => $p[1], 'logo' => $p[2], 'results' => array(), 'clean' => array()); }
					if (count($profiles[$p[0]]['results']) < 8) { $profiles[$p[0]]['results'][] = $p[3]; $profiles[$p[0]]['clean'][] = $p[4]; }
				}
			}
			$res->free();
		}
		$series = array();
		foreach ($profiles as $profile) {
			$wins = 0; $unbeaten = 0; $losses = 0; $clean = 0;
			foreach ($profile['results'] as $result) { if ($result === 'W') { $wins++; } else { break; } }
			foreach ($profile['results'] as $result) { if ($result !== 'L') { $unbeaten++; } else { break; } }
			foreach ($profile['results'] as $result) { if ($result === 'L') { $losses++; } else { break; } }
			foreach ($profile['clean'] as $isClean) { if ($isClean) { $clean++; } else { break; } }
			$candidates = array();
			if ($wins >= 2) { $candidates[] = array('value' => $wins, 'text' => $profile['name'] . ': ' . $wins . ' Siege in Folge', 'logo' => $profile['logo']); }
			elseif ($unbeaten >= 3) { $candidates[] = array('value' => $unbeaten, 'text' => $profile['name'] . ': ' . $unbeaten . ' Spiele ungeschlagen', 'logo' => $profile['logo']); }
			if ($losses >= 2) { $candidates[] = array('value' => $losses, 'text' => $profile['name'] . ': ' . $losses . ' Niederlagen in Folge', 'logo' => $profile['logo']); }
			if ($clean >= 2) { $candidates[] = array('value' => $clean, 'text' => $profile['name'] . ': ' . $clean . ' Spiele ohne Gegentor', 'logo' => $profile['logo']); }
			$series = array_merge($series, $candidates);
		}
		usort($series, function($a, $b) { return $b['value'] <=> $a['value']; });
		return array_slice($series, 0, 4);
	}

	private function getNextMatches($seasonId, $ligaId, $matchday, $limit) {
		$sql = "SELECT M.id,M.datum,H.name AS home_name,H.bild AS home_logo,G.name AS guest_name,G.bild AS guest_logo FROM spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein WHERE M.saison_id=" . (int) $seasonId . " AND M.liga_id=" . (int) $ligaId . " AND M.spieltyp='Ligaspiel' AND M.spieltag=" . (int) $matchday . " ORDER BY M.datum ASC,M.id ASC LIMIT " . max(1, (int) $limit);
		$res = @$this->_db->connection->query($sql);
		$out = array();
		if ($res) { while ($row = $res->fetch_assoc()) { $out[] = $row; } $res->free(); }
		return $out;
	}

	private function getIssueType(array $issue) {
		$title = strtolower((string) (isset($issue['title']) ? $issue['title'] : ''));
		if (strpos($title, 'saisonvorschau') !== false) { return 'preview'; }
		if (strpos($title, 'saisonr') !== false) { return 'review'; }
		return 'matchday';
	}

	private function getSeasonName($seasonId) {
		$r = $this->_db->querySelect('name', 'saison', 'id = %d', (int) $seasonId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		return $row && !empty($row['name']) ? (string) $row['name'] : ('Saison ' . (int) $seasonId);
	}

	private function enrichArchiveIssues(array $issues) {
		$seasonNames = array();
		foreach ($issues as $issue) {
			$sid = (int) (isset($issue['saison_id']) ? $issue['saison_id'] : 0);
			if ($sid > 0 && !isset($seasonNames[$sid])) { $seasonNames[$sid] = $this->getSeasonName($sid); }
		}
		foreach ($issues as &$issue) {
			$sid = (int) (isset($issue['saison_id']) ? $issue['saison_id'] : 0);
			$type = $this->getIssueType($issue);
			$issue['season_name'] = isset($seasonNames[$sid]) ? $seasonNames[$sid] : '';
			$issue['issue_type'] = $type;
			$issue['type_label'] = $type === 'preview' ? 'Saisonvorschau' : ($type === 'review' ? 'Saisonrückblick' : 'Spieltag');
			$issue['display_date'] = !empty($issue['published_at']) ? date('d.m.Y', (int) $issue['published_at']) : '';
		}
		unset($issue);
		return $issues;
	}

	private function getStadiumImageForClub($clubId) {
		$from = 'stadion S INNER JOIN verein V ON V.stadion_id = S.id';
		$r = $this->_db->querySelect('S.picture', $from, 'V.id = %d', (int) $clubId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		$pic = ($row && isset($row['picture'])) ? trim((string) $row['picture']) : '';
		return $pic;
	}

	private function computeTeamOfTheDay($seasonId, $ligaId, $matchday) {
		$sql = "SELECT B.spieler_id, B.note, B.position_main, B.position, P.vorname, P.nachname, P.picture, V.name AS club_name, V.bild AS club_logo
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			LEFT JOIN verein V ON V.id = B.team_id
			WHERE M.saison_id = " . (int) $seasonId . " AND M.liga_id = " . (int) $ligaId . " AND M.spieltag = " . (int) $matchday . "
				AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1' AND COALESCE(B.minuten_gespielt,0) > 0 AND COALESCE(B.note,0) > 0
			ORDER BY B.note ASC, B.minuten_gespielt DESC, B.spieler_id ASC";
		$res = @$this->_db->connection->query($sql);
		$rows = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) { $rows[] = $row; }
			$res->free();
		}
		$used = array();
		$pick = function(array $allowed) use (&$rows, &$used) {
			foreach ($rows as $r) {
				$pid = isset($r['spieler_id']) ? (int) $r['spieler_id'] : 0;
				if ($pid < 1 || isset($used[$pid])) { continue; }
				$pm = isset($r['position_main']) ? (string) $r['position_main'] : '';
				if (!in_array($pm, $allowed, true)) { continue; }
				$used[$pid] = true;
				return $r;
			}
			return null;
		};

		$slots = array(
			'GK' => array('T'),
			'LB' => array('LV'),
			'CB1' => array('IV'),
			'CB2' => array('IV'),
			'RB' => array('RV'),
			'CM1' => array('ZM','DM','OM'),
			'CM2' => array('ZM','DM','OM'),
			'CM3' => array('ZM','DM','OM'),
			'LW' => array('LS','LM'),
			'ST' => array('MS','LS','RS'),
			'RW' => array('RS','RM')
		);
		$out = array();
		foreach ($slots as $slot => $allowed) {
			$out[$slot] = $pick($allowed);
		}

		// IMPORTANT: Für die Spieler-Karrierestatistik wird in `PlayerProfileStatsService`
		// `teamoftheday` direkt gejoint. Da Newsmagazin TOTW aktuell nur berechnet (und nicht persistent)
		// war, blieb die Karriere-Tabelle leer.
		// Wir persistieren deshalb die deterministisch ausgewählten TOTW-Spieler pro
		// Saison + Spieltag 1x (idempotent durch vorheriges Löschen).
		try {
			$seasonIdInt = (int) $seasonId;
			$matchdayInt = (int) $matchday;
			if ($seasonIdInt > 0 && $matchdayInt > 0) {
				$existing = @$this->_db->connection->query("SELECT COUNT(*) AS c FROM teamoftheday WHERE season_id = " . $seasonIdInt . " AND matchday = " . $matchdayInt);
				$existingRow = $existing ? $existing->fetch_assoc() : null;
				if ($existing) { $existing->free(); }
				if ($existingRow && (int) $existingRow['c'] > 0) { return $out; }
				foreach ($out as $slot => $r) {
					if (!$r || !isset($r['spieler_id'])) {
						continue;
					}
					$pid = (int) ($r['spieler_id'] ?? 0);
					if ($pid < 1) continue;
					$posMain = (string) ($r['position_main'] ?? '');
					$posMainEsc = $this->_db->connection->real_escape_string($posMain);

					@$this->_db->connection->query(
						"INSERT INTO teamoftheday (season_id, matchday, statistic_id, player_id, position_main)
						 VALUES (" . $seasonIdInt . ", " . $matchdayInt . ", 1, " . $pid . ", '" . $posMainEsc . "')"
					);
				}
			}
		} catch (\Throwable $ignored) {
			// Best effort: Stats sollen nicht die Magazin-Ansicht blockieren.
		}

		return $out;
	}

	private function getPlayerOfMatchday($seasonId, $ligaId, $matchday) {
		$sql = "SELECT B.spieler_id, B.note, B.tore, B.assists, B.minuten_gespielt, P.vorname, P.nachname, P.picture, V.name AS club_name, V.bild AS club_logo
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			LEFT JOIN verein V ON V.id = B.team_id
			WHERE M.saison_id = " . (int) $seasonId . " AND M.liga_id = " . (int) $ligaId . " AND M.spieltag = " . (int) $matchday . "
				AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1' AND COALESCE(B.minuten_gespielt,0) > 0 AND COALESCE(B.note,0) > 0
			ORDER BY B.note ASC, COALESCE(B.tore,0) DESC, COALESCE(B.assists,0) DESC, COALESCE(B.minuten_gespielt,0) DESC, B.spieler_id ASC
			LIMIT 1";
		$res = @$this->_db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		if (!$row) { return null; }
		$name = trim(((string) (isset($row['vorname']) ? $row['vorname'] : '')) . ' ' . ((string) (isset($row['nachname']) ? $row['nachname'] : '')));
		$goals = isset($row['tore']) ? (int) $row['tore'] : 0;
		$assists = isset($row['assists']) ? (int) $row['assists'] : 0;
		$mins = isset($row['minuten_gespielt']) ? (int) $row['minuten_gespielt'] : 0;
		$parts = array();
		if ($goals > 0) { $parts[] = $goals . ' Tor' . ($goals > 1 ? 'e' : ''); }
		if ($assists > 0) { $parts[] = $assists . ' Assist' . ($assists > 1 ? 's' : ''); }
		if ($mins > 0) { $parts[] = $mins . " Minuten"; }
		$reason = "Stärkste Leistung des Spieltags";
		if (count($parts)) {
			$reason .= " mit " . implode(", ", $parts);
		}
		$note = isset($row['note']) ? (float) $row['note'] : 0.0;
		return array(
			'player_id' => (int) (isset($row['spieler_id']) ? $row['spieler_id'] : 0),
			'name' => $name,
			'club_name' => isset($row['club_name']) ? (string) $row['club_name'] : '',
			'club_logo' => isset($row['club_logo']) ? (string) $row['club_logo'] : '',
			'note' => $note,
			'picture' => isset($row['picture']) ? (string) $row['picture'] : '',
			'reason' => $reason,
			'goals' => $goals,
			'assists' => $assists,
			'minutes' => $mins
		);
	}
}

?>
