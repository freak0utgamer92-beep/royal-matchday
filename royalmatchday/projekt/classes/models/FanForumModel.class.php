<?php
class FanForumModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		if (!class_exists('FanForumService')) {
			return array();
		}
		FanForumService::ensureSchema($this->_db);

		$user = $this->_websoccer->getUser();
		$managedTeamId = (int) $user->getClubId($this->_websoccer, $this->_db);

		// Browse selection (Country -> League -> Club).
		$reqCountry = trim((string) $this->_websoccer->getRequestParameter('country'));
		$reqLeagueId = (int) $this->_websoccer->getRequestParameter('leagueid');
		$reqClubId = (int) $this->_websoccer->getRequestParameter('clubid');

		// Default: open managed club forum if available.
		$forumTeamId = ($reqClubId > 0) ? $reqClubId : $managedTeamId;
		if ($forumTeamId < 1) {
			$forumTeamId = 0;
		}
		if ($reqClubId < 1 && $forumTeamId > 0) {
			// Keep browse/filter state aligned with the actually opened forum team.
			$reqClubId = (int) $forumTeamId;
		}

		// Evolve existing threads (time-delayed replies + opinion changes) on page view.
		if ($forumTeamId > 0) {
			try {
				FanForumService::tickEvolveThreads($this->_websoccer, $this->_db, $forumTeamId);
				FanForumService::ensureOfftopicThread($this->_websoccer, $this->_db, $forumTeamId);
			} catch (Throwable $e) {
				// never break page
			}
		}

		$countries = FanForumService::getBrowseCountries($this->_db);
		$leagues = array();
		$clubs = array();
		if ($reqCountry === '' && $forumTeamId > 0) {
			// infer country from club's league
			$r = $this->_db->querySelect('L.land AS land', 'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id', 'V.id = %d', $forumTeamId, 1);
			$row = $r ? $r->fetch_array() : null;
			if ($r) { $r->free(); }
			$reqCountry = $row ? (string) ($row['land'] ?? '') : '';
		}
		if ($reqCountry !== '') {
			$leagues = FanForumService::getBrowseLeagues($this->_db, $reqCountry);
		}
		if ($reqLeagueId < 1 && $forumTeamId > 0) {
			$r = $this->_db->querySelect('liga_id', 'verein', 'id = %d', $forumTeamId, 1);
			$row = $r ? $r->fetch_array() : null;
			if ($r) { $r->free(); }
			$reqLeagueId = $row ? (int) ($row['liga_id'] ?? 0) : 0;
		}
		if ($reqLeagueId > 0) {
			$clubs = FanForumService::getBrowseClubs($this->_db, $reqLeagueId);
		}

		// Global categories + team-specific special categories.
		$categories = FanForumService::getCategories($this->_db);
		if (count($categories) < 1) {
			FanForumService::repairDefaultGlobalFanforumCategories($this->_db);
			$categories = FanForumService::getCategories($this->_db);
		}
		if (count($categories) < 1 && $forumTeamId > 0) {
			$categories = FanForumService::getCategoriesFromThreads($this->_db, $forumTeamId);
		}
		$special = array();
		if ($forumTeamId > 0) {
			$r = $this->_db->querySelect('*', FanForumService::T_CAT, 'team_id = %d AND enabled = 1 ORDER BY sort_order ASC', array($forumTeamId));
			while ($row = $r->fetch_array()) { $special[] = $row; }
			$r->free();
		}
		$categories = array_merge($categories, $special);
		$catId = (int) $this->_websoccer->getRequestParameter('catid');
		if ($catId < 1 && $this->_websoccer->getRequestParameter('catid') === null && count($categories) > 0) {
			$catId = (int) ($categories[0]['id'] ?? 0);
		}

		$threadId = (int) $this->_websoccer->getRequestParameter('threadid');
		$thread = null;
		$posts = array();
		$threads = array();
		$categoryStats = array(); // catId => ['topics'=>, 'posts'=>, 'posts_10m'=>]
		$livePosts = array();
		$liveFansCount = 0;
		$trend = null;
		$now = (int) $this->_websoccer->getNowAsTimestamp();
		$forumClub = ($forumTeamId > 0) ? $this->getForumClubInfo($forumTeamId) : array();
		$nextMatch = ($forumTeamId > 0) ? $this->getNextMatchInfo($forumTeamId, $now) : null;

		if ($forumTeamId > 0 && $threadId > 0) {
			$thread = FanForumService::getThread($this->_db, $forumTeamId, $threadId);
			if ($thread) {
				$posts = FanForumService::getPosts($this->_db, $threadId, 200);
				$catId = (int) ($thread['category_id'] ?? $catId);
			}
		}
		if ($forumTeamId > 0 && !$thread) {
			$threads = ($catId > 0) ? FanForumService::getThreadsByCategory($this->_db, $forumTeamId, $catId, 40) : FanForumService::getThreadsByTeam($this->_db, $forumTeamId, 40);
			// If the selected/default category has no topics, switch to first category that has threads.
			if (!count($threads) && count($categories) > 0) {
				foreach ($categories as $c) {
					$cidTry = (int) ($c['id'] ?? 0);
					if ($cidTry < 1) continue;
					$tryThreads = FanForumService::getThreadsByCategory($this->_db, $forumTeamId, $cidTry, 40);
					if (count($tryThreads) > 0) {
						$catId = $cidTry;
						$threads = $tryThreads;
						break;
					}
				}
			}
			// Hard fallback: if still empty, force-create/load off-topic thread.
			if (!count($threads)) {
				try {
					FanForumService::ensureOfftopicThread($this->_websoccer, $this->_db, $forumTeamId);
					$offtopicId = 0;
					foreach ($categories as $c) {
						if ((string) ($c['cat_key'] ?? '') === 'offtopic') {
							$offtopicId = (int) ($c['id'] ?? 0);
							break;
						}
					}
					if ($offtopicId > 0) {
						$catId = $offtopicId;
						$threads = FanForumService::getThreadsByCategory($this->_db, $forumTeamId, $catId, 40);
					}
				} catch (Throwable $e) {
					// keep page functional
				}
			}
			if (!count($threads) && $forumTeamId > 0) {
				$threads = FanForumService::getThreadsByTeam($this->_db, $forumTeamId, 40);
			}
		}

		// --- Category stats (topics/posts + recent activity) ---
		if ($forumTeamId > 0 && count($categories) > 0) {
			$catIds = array();
			foreach ($categories as $c) {
				$cid = (int) ($c['id'] ?? 0);
				if ($cid > 0) $catIds[] = $cid;
			}
			$catIds = array_values(array_unique($catIds));
			if (count($catIds) > 0) {
				$in = implode(',', array_map('intval', $catIds));
				// topics per category
				$q1 = @$this->_db->connection->query(
					"SELECT category_id, COUNT(*) AS topics FROM " . FanForumService::T_THREAD
					. " WHERE team_id=" . (int) $forumTeamId . " AND category_id IN (" . $in . ") GROUP BY category_id"
				);
				if ($q1) {
					while ($row = $q1->fetch_array()) {
						$cid = (int) ($row['category_id'] ?? 0);
						$categoryStats[$cid] = array('topics' => (int) ($row['topics'] ?? 0), 'posts' => 0, 'posts_10m' => 0);
					}
					$q1->free();
				}
				// posts per category + last 10 minutes
				$cut10 = $now - 600;
				$q2 = @$this->_db->connection->query(
					"SELECT T.category_id AS category_id, COUNT(P.id) AS posts, SUM(CASE WHEN P.created_at >= " . (int) $cut10 . " THEN 1 ELSE 0 END) AS posts_10m"
					. " FROM " . FanForumService::T_THREAD . " AS T"
					. " INNER JOIN " . FanForumService::T_POST . " AS P ON P.thread_id = T.id"
					. " WHERE T.team_id=" . (int) $forumTeamId . " AND T.category_id IN (" . $in . ")"
					. " GROUP BY T.category_id"
				);
				if ($q2) {
					while ($row = $q2->fetch_array()) {
						$cid = (int) ($row['category_id'] ?? 0);
						if (!isset($categoryStats[$cid])) $categoryStats[$cid] = array('topics' => 0, 'posts' => 0, 'posts_10m' => 0);
						$categoryStats[$cid]['posts'] = (int) ($row['posts'] ?? 0);
						$categoryStats[$cid]['posts_10m'] = (int) ($row['posts_10m'] ?? 0);
					}
					$q2->free();
				}
			}
		}

		// --- Thread meta for list ---
		if (count($threads) > 0) {
			$tids = array();
			foreach ($threads as $t) {
				$id = (int) ($t['id'] ?? 0);
				if ($id > 0) $tids[] = $id;
			}
			$tids = array_values(array_unique($tids));
			if (count($tids) > 0) {
				$in = implode(',', array_map('intval', $tids));
				$q = @$this->_db->connection->query(
					"SELECT thread_id,"
					. " COUNT(*) AS posts_cnt,"
					. " SUM(votes_up) AS up_sum,"
					. " SUM(votes_down) AS down_sum,"
					. " MIN(created_at) AS first_ts,"
					. " MAX(created_at) AS last_ts"
					. " FROM " . FanForumService::T_POST
					. " WHERE thread_id IN (" . $in . ")"
					. " GROUP BY thread_id"
				);
				$stats = array();
				if ($q) {
					while ($row = $q->fetch_array()) {
						$tid = (int) ($row['thread_id'] ?? 0);
						$stats[$tid] = $row;
					}
					$q->free();
				}
				// author name for first post
				$q2 = @$this->_db->connection->query(
					"SELECT P.thread_id, P.author_name"
					. " FROM " . FanForumService::T_POST . " AS P"
					. " INNER JOIN (SELECT thread_id, MIN(created_at) AS ts FROM " . FanForumService::T_POST . " WHERE thread_id IN (" . $in . ") GROUP BY thread_id) AS X"
					. " ON X.thread_id = P.thread_id AND X.ts = P.created_at"
				);
				$authors = array();
				if ($q2) {
					while ($row = $q2->fetch_array()) {
						$authors[(int) ($row['thread_id'] ?? 0)] = (string) ($row['author_name'] ?? '');
					}
					$q2->free();
				}

				$cutNew = $now - 900;
				$cutHot = $now - 600;
				// posts in last 10 min per thread
				$q3 = @$this->_db->connection->query(
					"SELECT thread_id, COUNT(*) AS c FROM " . FanForumService::T_POST
					. " WHERE thread_id IN (" . $in . ") AND created_at >= " . (int) $cutHot
					. " GROUP BY thread_id"
				);
				$hot = array();
				if ($q3) {
					while ($row = $q3->fetch_array()) { $hot[(int) ($row['thread_id'] ?? 0)] = (int) ($row['c'] ?? 0); }
					$q3->free();
				}

				foreach ($threads as &$t) {
					$tid = (int) ($t['id'] ?? 0);
					$s = isset($stats[$tid]) ? $stats[$tid] : null;
					$t['meta_author'] = isset($authors[$tid]) ? $authors[$tid] : '';
					$postCnt = $s ? (int) ($s['posts_cnt'] ?? 0) : 0;
					$t['meta_replies'] = max(0, $postCnt - 1);
					$t['meta_likes'] = $s ? (int) ($s['up_sum'] ?? 0) : 0;
					$t['meta_dislikes'] = $s ? (int) ($s['down_sum'] ?? 0) : 0;
					$t['meta_views'] = max(12, (int) ($t['meta_replies'] * 5 + $t['meta_likes'] + $t['meta_dislikes'] + 40));
					$t['meta_is_new'] = ((int) ($t['last_activity_at'] ?? 0) >= $cutNew) ? 1 : 0;
					$hotCnt = isset($hot[$tid]) ? (int) $hot[$tid] : 0;
					$t['meta_hot_cnt'] = $hotCnt;
					$t['meta_activity_level'] = ($hotCnt >= 6) ? 'red' : (($hotCnt >= 3) ? 'yellow' : (($hotCnt >= 1) ? 'green' : 'none'));
				}
				unset($t);
			}
		}

		$categoryById = array();
		foreach ($categories as $c) {
			$cid = (int) ($c['id'] ?? 0);
			if ($cid > 0) {
				$categoryById[$cid] = $c;
			}
		}
		if (count($threads) > 0) {
			foreach ($threads as &$t) {
				$tcid = (int) ($t['category_id'] ?? 0);
				$cat = isset($categoryById[$tcid]) ? $categoryById[$tcid] : null;
				$t['meta_category_title'] = $cat ? (string) ($cat['title'] ?? '') : '';
				$t['meta_category_key'] = $cat ? (string) ($cat['cat_key'] ?? '') : '';
			}
			unset($t);
		}

		$forumTotals = array('topics' => 0, 'posts' => 0);
		foreach ($categoryStats as $st) {
			$forumTotals['topics'] += (int) ($st['topics'] ?? 0);
			$forumTotals['posts'] += (int) ($st['posts'] ?? 0);
		}

		// --- Live discussion (right side) ---
		if ($forumTeamId > 0) {
			$cut10 = $now - 600;
			$q = @$this->_db->connection->query(
				"SELECT P.author_name, P.content, P.created_at, P.votes_up, P.votes_down"
				. " FROM " . FanForumService::T_POST . " AS P"
				. " INNER JOIN " . FanForumService::T_THREAD . " AS T ON T.id = P.thread_id"
				. " WHERE T.team_id=" . (int) $forumTeamId
				. " ORDER BY P.created_at DESC LIMIT 6"
			);
			if ($q) {
				while ($row = $q->fetch_array()) { $livePosts[] = $row; }
				$q->free();
			}
			$q2 = @$this->_db->connection->query(
				"SELECT COUNT(DISTINCT author_name) AS c"
				. " FROM " . FanForumService::T_POST . " AS P"
				. " INNER JOIN " . FanForumService::T_THREAD . " AS T ON T.id = P.thread_id"
				. " WHERE T.team_id=" . (int) $forumTeamId . " AND P.created_at >= " . (int) $cut10
			);
			if ($q2) {
				$row = $q2->fetch_array();
				$liveFansCount = $row ? (int) ($row['c'] ?? 0) : 0;
				$q2->free();
			}
			// Trend banner: most posts in last 10 minutes
			$q3 = @$this->_db->connection->query(
				"SELECT T.id AS thread_id, T.title AS title, COUNT(P.id) AS posts_10m"
				. " FROM " . FanForumService::T_THREAD . " AS T"
				. " INNER JOIN " . FanForumService::T_POST . " AS P ON P.thread_id = T.id"
				. " WHERE T.team_id=" . (int) $forumTeamId . " AND P.created_at >= " . (int) $cut10
				. " GROUP BY T.id ORDER BY posts_10m DESC LIMIT 1"
			);
			if ($q3) {
				$row = $q3->fetch_array();
				if ($row && (int) ($row['posts_10m'] ?? 0) >= 4) {
					$trend = array('title' => (string) ($row['title'] ?? ''), 'posts_10m' => (int) ($row['posts_10m'] ?? 0));
				}
				$q3->free();
			}
		}

		return array(
			'teamId' => $managedTeamId,
			'forumTeamId' => $forumTeamId,
			'categories' => $categories,
			'activeCatId' => $catId,
			'threads' => $threads,
			'thread' => $thread,
			'posts' => $posts,
			'categoryStats' => $categoryStats,
			'livePosts' => $livePosts,
			'liveFansCount' => $liveFansCount,
			'trend' => $trend,
			'forumClub' => $forumClub,
			'forumTotals' => $forumTotals,
			'nextMatch' => $nextMatch,
			'browseCountries' => $countries,
			'browseCountry' => $reqCountry,
			'browseLeagues' => $leagues,
			'browseLeagueId' => $reqLeagueId,
			'browseClubs' => $clubs,
			'browseClubId' => $reqClubId,
		);
	}

	private function getForumClubInfo($clubId) {
		$club = array(
			'id' => (int) $clubId,
			'name' => '',
			'logo' => '',
			'budget' => 0,
			'squad_marketvalue' => 0,
			'club_value' => 0,
			'fans_total' => 0,
			'fan_mood' => 76,
			'board_trust' => 82,
			'team_chemistry' => 88,
		);

		try {
			$q = @$this->_db->connection->query(
				"SELECT V.id, V.name, V.bild, V.finanz_budget, V.st_spiele, V.strength,"
				. " COALESCE(SUM(P.marktwert),0) AS squad_marketvalue"
				. " FROM verein AS V"
				. " LEFT JOIN spieler AS P ON P.verein_id = V.id AND P.status = 1"
				. " WHERE V.id = " . (int) $clubId
				. " GROUP BY V.id LIMIT 1"
			);
			if ($q) {
				$row = $q->fetch_array();
				if ($row) {
					$club['name'] = (string) ($row['name'] ?? '');
					$club['logo'] = (string) ($row['bild'] ?? '');
					$club['budget'] = (int) ($row['finanz_budget'] ?? 0);
					$club['squad_marketvalue'] = (int) ($row['squad_marketvalue'] ?? 0);
					$club['club_value'] = $club['budget'] + $club['squad_marketvalue'];
					$club['fans_total'] = max(0, ((int) ($row['st_spiele'] ?? 0) * 850) + ((int) ($row['strength'] ?? 0) * 120));
				}
				$q->free();
			}

			$q2 = @$this->_db->connection->query(
				"SELECT fans_total, fan_mood FROM club_fan_profile WHERE club_id = " . (int) $clubId . " LIMIT 1"
			);
			if ($q2) {
				$row = $q2->fetch_array();
				if ($row) {
					$club['fans_total'] = max((int) $club['fans_total'], (int) ($row['fans_total'] ?? 0));
					$club['fan_mood'] = max(0, min(100, (int) ($row['fan_mood'] ?? $club['fan_mood'])));
				}
				$q2->free();
			}
		} catch (Throwable $e) {
			// The forum should stay visible even if optional fan profile data is missing.
		}

		$club['board_trust'] = max(35, min(100, (int) $club['fan_mood'] + 12));
		$club['team_chemistry'] = max(45, min(100, (int) $club['fan_mood'] + 4));
		if ($club['club_value'] < 1) {
			$club['club_value'] = (int) $club['budget'] + (int) $club['squad_marketvalue'];
		}

		return $club;
	}

	private function getNextMatchInfo($clubId, $now) {
		try {
			$q = @$this->_db->connection->query(
				"SELECT M.id, M.datum, M.spieltyp, M.pokalname, M.home_verein, M.gast_verein,"
				. " H.name AS home_name, H.bild AS home_picture,"
				. " G.name AS guest_name, G.bild AS guest_picture"
				. " FROM spiel AS M"
				. " INNER JOIN verein AS H ON H.id = M.home_verein"
				. " INNER JOIN verein AS G ON G.id = M.gast_verein"
				. " WHERE M.berechnet <> '1'"
				. " AND M.datum >= " . (int) $now
				. " AND (M.home_verein = " . (int) $clubId . " OR M.gast_verein = " . (int) $clubId . ")"
				. " ORDER BY M.datum ASC LIMIT 1"
			);
			if ($q) {
				$row = $q->fetch_array();
				$q->free();
				if ($row) {
					return array(
						'id' => (int) ($row['id'] ?? 0),
						'date' => (int) ($row['datum'] ?? 0),
						'type' => (string) (($row['pokalname'] ?? '') !== '' ? $row['pokalname'] : ($row['spieltyp'] ?? '')),
						'home_id' => (int) ($row['home_verein'] ?? 0),
						'guest_id' => (int) ($row['gast_verein'] ?? 0),
						'home_name' => (string) ($row['home_name'] ?? ''),
						'guest_name' => (string) ($row['guest_name'] ?? ''),
						'home_logo' => (string) ($row['home_picture'] ?? ''),
						'guest_logo' => (string) ($row['guest_picture'] ?? ''),
					);
				}
			}
		} catch (Throwable $e) {
			// Optional sidebar data.
		}

		return null;
	}
}

?>
