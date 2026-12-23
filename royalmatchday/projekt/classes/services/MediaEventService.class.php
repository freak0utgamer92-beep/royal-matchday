<?php

/**
 * Connects real game events and editorial simulations with Media Center 3.0.
 */
class MediaEventService {
	const TABLE_EVENT = 'media_event';

	private static function e(DbConnection $db, $value) {
		return $db->connection->real_escape_string((string) $value);
	}

	private static function tableExists(DbConnection $db, $table) {
		$r = @$db->connection->query("SHOW TABLES LIKE '" . self::e($db, $table) . "'");
		$exists = $r && $r->num_rows > 0;
		if ($r) $r->free();
		return $exists;
	}

	private static function rows($result) {
		$rows = array();
		if ($result) {
			while ($row = $result->fetch_assoc()) $rows[] = $row;
			$result->free();
		}
		return $rows;
	}

	private static function playerAge($birthdate) {
		$birth = strtotime((string) $birthdate);
		if ($birth < 1) return 0;
		$now = (int) date('Ymd');
		$born = (int) date('Ymd', $birth);
		return max(0, (int) floor(($now - $born) / 10000));
	}

	private static function loadPlayerContext(DbConnection $db, $playerId) {
		$sql = "SELECT P.id,P.vorname,P.nachname,P.kunstname,P.geburtstag,P.verein_id,P.position_main,P.nation,P.w_staerke,P.marktwert,P.potenzial,P.vertrag_spiele,P.st_spiele,P.st_tore,P.st_assists,P.note_schnitt,V.name source_club,V.liga_id source_league_id,V.strength source_strength,V.finanz_budget source_budget FROM spieler P LEFT JOIN verein V ON V.id=P.verein_id WHERE P.id=" . (int) $playerId . " LIMIT 1";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		if (!$row) return null;
		$row['player'] = trim((string) ($row['kunstname'] ?: ($row['vorname'] . ' ' . $row['nachname'])));
		$row['age'] = self::playerAge($row['geburtstag']);
		$row['player_strength'] = (int) $row['w_staerke'];
		$row['marketvalue'] = (int) $row['marktwert'];
		$row['contract_matches'] = (int) $row['vertrag_spiele'];
		$row['season_matches'] = (int) $row['st_spiele'];
		$row['season_goals'] = (int) $row['st_tore'];
		$row['season_assists'] = (int) $row['st_assists'];
		$row['rating'] = (float) $row['note_schnitt'];
		$row['potential'] = (int) $row['potenzial'];
		$row['position'] = (string) $row['position_main'];
		$row['player_id'] = (int) $row['id'];
		$row['source_club_id'] = (int) $row['verein_id'];
		return $row;
	}

	/** Uses the transfer record as the authoritative source club after a completed move. */
	private static function addSourceContext(DbConnection $db, array $context, $sourceClubId) {
		$sourceClubId = (int) $sourceClubId;
		if ($sourceClubId < 1) return $context;
		$r = @$db->connection->query("SELECT id,name,liga_id,strength,finanz_budget FROM verein WHERE id=" . $sourceClubId . " LIMIT 1");
		$source = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		if (!$source) return $context;
		$context['source_club_id'] = $sourceClubId;
		$context['source_club'] = (string) $source['name'];
		$context['source_league_id'] = (int) $source['liga_id'];
		$context['source_strength'] = (int) $source['strength'];
		$context['source_budget'] = (int) $source['finanz_budget'];
		$position = self::e($db, (string) ($context['position'] ?? ''));
		$playerId = (int) ($context['player_id'] ?? 0);
		$pos = @$db->connection->query("SELECT COUNT(*) player_count FROM spieler WHERE verein_id=" . $sourceClubId . " AND position_main='" . $position . "' AND team_type='first' AND id<>" . $playerId);
		$row = $pos ? $pos->fetch_assoc() : null;
		if ($pos) $pos->free();
		$context['source_position_count'] = (int) ($row['player_count'] ?? 0);
		return $context;
	}

	private static function addTargetContext(DbConnection $db, array $context, $targetClubId) {
		$targetClubId = (int) $targetClubId;
		$r = @$db->connection->query("SELECT id,name,liga_id,strength,finanz_budget FROM verein WHERE id=" . $targetClubId . " LIMIT 1");
		$target = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		if (!$target) return null;
		$context['target_club_id'] = $targetClubId;
		$context['target_club'] = (string) $target['name'];
		$context['target_league_id'] = (int) $target['liga_id'];
		$context['target_strength'] = (int) $target['strength'];
		$context['target_budget'] = (int) $target['finanz_budget'];
		$context['same_club'] = (int) $context['source_club_id'] === $targetClubId;
		$context['same_league'] = (int) ($context['source_league_id'] ?? 0) > 0 && (int) $context['source_league_id'] === (int) $target['liga_id'];

		$position = self::e($db, (string) ($context['position'] ?? ''));
		$playerId = (int) ($context['player_id'] ?? 0);
		$pos = @$db->connection->query("SELECT MAX(w_staerke) best_strength,COUNT(*) player_count FROM spieler WHERE verein_id=" . $targetClubId . " AND position_main='" . $position . "' AND team_type='first' AND id<>" . $playerId);
		$positionRow = $pos ? $pos->fetch_assoc() : null;
		if ($pos) $pos->free();
		$context['target_position_best'] = (int) ($positionRow['best_strength'] ?? 0);
		$context['target_position_count'] = (int) ($positionRow['player_count'] ?? 0);
		$context['position_need'] = $context['target_position_count'] < 2 || (int) $context['player_strength'] >= (int) $context['target_position_best'];
		$competitors = array();
		$names = @$db->connection->query("SELECT kunstname,vorname,nachname FROM spieler WHERE verein_id=" . $targetClubId . " AND position_main='" . $position . "' AND team_type='first' AND id<>" . $playerId . " ORDER BY w_staerke DESC,id ASC LIMIT 3");
		if ($names) {
			while ($row = $names->fetch_assoc()) {
				$name = trim((string) ($row['kunstname'] ?: ($row['vorname'] . ' ' . $row['nachname'])));
				if ($name !== '') $competitors[] = $name;
			}
			$names->free();
		}
		$context['target_competitors'] = implode(', ', $competitors);
		return $context;
	}

	private static function latestStoryPhase(DbConnection $db, $storyKey) {
		$r = @$db->connection->query("SELECT MAX(story_phase) phase FROM media_article WHERE story_key='" . self::e($db, $storyKey) . "'");
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return (int) ($row['phase'] ?? -1);
	}

	private static function perspective(DbConnection $db, $storyKey, $phase) {
		$candidates = $phase >= MediaEditorialDecisionService::STATUS_COMPLETED
			? array('interested_club', 'selling_club', 'squad_role')
			: array('interested_club', 'player', 'selling_club', 'squad_fit', 'finance');
		$used = array();
		$r = @$db->connection->query("SELECT perspective FROM media_article WHERE story_key='" . self::e($db, $storyKey) . "' ORDER BY published_at DESC LIMIT 8");
		if ($r) {
			while ($row = $r->fetch_assoc()) $used[] = (string) $row['perspective'];
			$r->free();
		}
		foreach ($candidates as $candidate) if (!in_array($candidate, $used, true)) return $candidate;
		return $candidates[abs((int) crc32($storyKey . '|' . $phase)) % count($candidates)];
	}

	private static function record(DbConnection $db, array $event) {
		if (!self::tableExists($db, self::TABLE_EVENT)) return 0;
		$key = (string) ($event['event_key'] ?? '');
		if ($key === '') return 0;
		$payload = json_encode($event['data'] ?? array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$sql = "INSERT IGNORE INTO `" . self::TABLE_EVENT . "` (`event_key`,`event_type`,`story_key`,`story_phase`,`source_type`,`source_status`,`news_score`,`payload_json`,`occurred_at`,`processed_at`,`status`) VALUES ('" . self::e($db, $key) . "','" . self::e($db, $event['event_type'] ?? '') . "','" . self::e($db, $event['story_key'] ?? '') . "'," . (int) ($event['phase'] ?? 0) . ",'" . self::e($db, $event['source_type'] ?? 'game_event') . "','" . self::e($db, $event['source_status'] ?? '') . "'," . (int) ($event['news_score'] ?? 0) . ",'" . self::e($db, $payload) . "'," . (int) ($event['occurred_at'] ?? getNowAsTimestamp()) . ",0,'pending')";
		if (!@$db->connection->query($sql)) return 0;
		if ((int) $db->connection->insert_id > 0) return (int) $db->connection->insert_id;
		$r = @$db->connection->query("SELECT id FROM `" . self::TABLE_EVENT . "` WHERE event_key='" . self::e($db, $key) . "' LIMIT 1");
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return (int) ($row['id'] ?? 0);
	}

	private static function markProcessed(DbConnection $db, $eventId, $articleId) {
		if ($eventId < 1 || !self::tableExists($db, self::TABLE_EVENT)) return;
		@$db->connection->query("UPDATE `" . self::TABLE_EVENT . "` SET status='published',processed_at=" . (int) getNowAsTimestamp() . ",article_id=" . (int) $articleId . ",last_error='' WHERE id=" . (int) $eventId);
	}

	/** Publishes one short reporter update only for a newly created editorial rumor. */
	public static function publishReporterUpdate(DbConnection $db, array $context, array $event, $articleId) {
		if ($articleId < 1 || !class_exists('SocialFeedDataService')) return;
		$originClubId = (int) ($context['source_club_id'] ?? 0);
		$targetClubId = (int) ($context['target_club_id'] ?? 0);
		$playerId = (int) ($context['player_id'] ?? 0);
		if ($originClubId < 1 || $targetClubId < 1 || $playerId < 1) return;
		$journalist = class_exists('MediaNewsroomService') && MediaNewsroomService::ready($db)
			? $db->connection->query("SELECT S.id,J.writing_style FROM social_feed_journalist S JOIN media_article A ON A.journalist_id=S.media_journalist_id JOIN media_journalist J ON J.id=A.journalist_id WHERE S.enabled=1 AND J.enabled=1 AND A.id=".(int)$articleId)
			: @$db->connection->query("SELECT id FROM `social_feed_journalist` WHERE enabled=1 ORDER BY activity DESC,credibility DESC,id ASC LIMIT 1");
		$row = $journalist ? $journalist->fetch_assoc() : null;
		if ($journalist) $journalist->free();
		if (!$row) return;
		$text = trim((string) ($event['ticker'] ?? ''));
		if (isset($row['writing_style']) && ($event['phase']??0)<MediaEditorialDecisionService::STATUS_CONTACT) $text=MediaNewsroomService::socialText($context,$row['writing_style']);
		if ($text === '') return;
		$postId = SocialFeedDataService::createRumorPost($db, $originClubId, (int) $row['id'], 'transfer', $playerId, $targetClubId, $text, (int) ($event['probability'] ?? 0), (int) ($event['occurred_at'] ?? getNowAsTimestamp()), 'normal');
		if ($postId > 0) {
			@$db->connection->query("UPDATE `social_feed_post` SET link_url='?page=media-center&article=" . (int) $articleId . "',link_label='Vollständigen Bericht lesen' WHERE id=" . (int) $postId);
		}
	}

	public static function publishTransferAction(DbConnection $db, array $input) {
		if (!class_exists('MediaCenterDataService') || !class_exists('MediaEditorialDecisionService') || !class_exists('MediaArticleBuilder')) return 0;
		$playerId = (int) ($input['player_id'] ?? 0);
		$targetClubId = (int) ($input['target_club_id'] ?? $input['buyer_club_id'] ?? 0);
		if ($playerId < 1 || $targetClubId < 1) return 0;
		$context = self::loadPlayerContext($db, $playerId);
		if (!$context) return 0;
		$sourceClubId = (int) ($input['seller_club_id'] ?? $input['source_club_id'] ?? 0);
		if ($sourceClubId > 0) $context = self::addSourceContext($db, $context, $sourceClubId);
		$context = self::addTargetContext($db, $context, $targetClubId);
		if (!$context) return 0;

		$action = (string) ($input['action'] ?? 'interest');
		$phase = MediaEditorialDecisionService::phaseForAction($action);
		// Preliminary transfer actions require express public release.
		if ($phase < MediaEditorialDecisionService::STATUS_COMPLETED && empty($input['public_release'])
			&& !($action === 'observation' && !empty($input['editorial_speculation']))) return 0;
		if ($phase < MediaEditorialDecisionService::STATUS_COMPLETED && $context['same_club']) return 0;
		if (class_exists('MediaTextLibraryService')) MediaTextLibraryService::useDatabase($db);
		$storyKey = MediaEditorialDecisionService::transferStoryKey($playerId, $targetClubId);
		if (self::latestStoryPhase($db, $storyKey) > $phase) return 0;

		foreach (array('amount','is_loan','loan_fee','loan_buy_option_price','loan_buy_obligation','loan_seasons','loan_salary_share_pct') as $key) {
			if (array_key_exists($key, $input)) $context[$key] = $input[$key];
		}
		if (!empty($input['player_name'])) $context['player'] = (string) $input['player_name'];
		if (!empty($input['seller_team_name'])) $context['source_club'] = (string) $input['seller_team_name'];
		if (!empty($input['buyer_team_name'])) $context['target_club'] = (string) $input['buyer_team_name'];
		$context['story_key'] = $storyKey;
		$context['event_action'] = $action;

		$fit = MediaEditorialDecisionService::calculateTransferFit($context);
		$probability = MediaEditorialDecisionService::probability($context, $phase, $fit);
		$newsScore = MediaEditorialDecisionService::newsScore($context, $phase, $fit);
		$depth = MediaEditorialDecisionService::storyDepth($newsScore);
		$perspective = self::perspective($db, $storyKey, $phase);
		$context['fit_score'] = $fit;
		$context['editorial_probability'] = $probability;
		$context['information_status'] = $phase;
		$context['source_status'] = MediaEditorialDecisionService::sourceStatusForPhase($phase);
		$context['news_score'] = $newsScore;
		$context['story_depth'] = $depth;
		// Budget figures guide the plausibility score and stay out of public copy and metadata.
		unset($context['source_budget'], $context['target_budget'], $context['loan_salary_share_pct']);
		if ($phase < MediaEditorialDecisionService::STATUS_COMPLETED) {
			unset($context['amount'], $context['loan_fee'], $context['loan_buy_option_price'],
				$context['loan_buy_obligation'], $context['loan_seasons']);
		}
		$copy = MediaArticleBuilder::buildTransferArticle($context, $phase, $perspective);
		$sourceType = $phase >= MediaEditorialDecisionService::STATUS_CONTACT ? 'game_event' : 'editorial';
		$sourceStatus = MediaEditorialDecisionService::sourceStatusForPhase($phase);
		$sourceId = (int) ($input['transfer_id'] ?? $input['offer_id'] ?? $input['source_id'] ?? 0);
		$eventKey = 'media-transfer-' . $playerId . '-' . $targetClubId . '-' . $phase . '-' . max(0, $sourceId);
		$context['source_status'] = $sourceStatus;

		$event = array(
			'event_key' => $eventKey, 'event_type' => 'TRANSFER_' . strtoupper($action),
			'category' => 'transfer', 'type' => $phase >= MediaEditorialDecisionService::STATUS_COMPLETED ? 'transfer' : 'rumor',
			'club_id' => $targetClubId, 'subject_club_id' => $targetClubId, 'subject_player_id' => $playerId,
			'probability' => $probability, 'title' => $copy['title'], 'subtitle' => $copy['subtitle'], 'body' => $copy['body'],
			'ticker' => $copy['ticker'] ?? '', 'story_key' => $storyKey, 'phase' => $phase,
			'news_score' => $newsScore, 'story_depth' => $depth, 'perspective' => $perspective,
			'scenario' => $action, 'source_type' => $sourceType, 'source_status' => $sourceStatus,
			'template_variant' => (string) ($copy['template_variant'] ?? substr(hash('sha256', $storyKey . '|' . $phase . '|' . $perspective), 0, 24)),
			'read_minutes' => MediaEditorialDecisionService::readMinutesForDepth($depth),
			'data' => $context, 'occurred_at' => (int) ($input['occurred_at'] ?? getNowAsTimestamp())
		);
		$eventId = self::record($db, $event);
		$articleId = MediaCenterDataService::publishEditorialEvent($db, $event, $event['occurred_at']);
		if ($articleId > 0) self::markProcessed($db, $eventId, $articleId);
		if (!empty($input['publish_reporter_update']) && $phase <= MediaEditorialDecisionService::STATUS_MEDIA_INTEREST) self::publishReporterUpdate($db, $context, $event, $articleId);
		return $articleId;
	}

	public static function findTransferArticleId(DbConnection $db, $playerId, $targetClubId) {
		$storyKey = MediaEditorialDecisionService::transferStoryKey((int) $playerId, (int) $targetClubId);
		$r = @$db->connection->query("SELECT id FROM media_article WHERE story_key='" . self::e($db, $storyKey) . "' AND status='published' ORDER BY story_phase DESC,published_at DESC LIMIT 1");
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return (int) ($row['id'] ?? 0);
	}

	public static function buildSimulatedTransferRumor(DbConnection $db) {
		$maxStories = max(1, (int) getConfig('media_center_max_parallel_transfer_stories', 24));
		$count = @$db->connection->query("SELECT COUNT(DISTINCT story_key) amount FROM media_article WHERE article_type='rumor' AND status='published' AND published_at>" . (int) (getNowAsTimestamp() - 14 * 86400));
		$countRow = $count ? $count->fetch_assoc() : null;
		if ($count) $count->free();
		if ((int) ($countRow['amount'] ?? 0) >= $maxStories) return null;
		$players = self::rows(@$db->connection->query("SELECT P.id FROM spieler P INNER JOIN verein V ON V.id=P.verein_id LEFT JOIN liga L ON L.id=V.liga_id WHERE P.verein_id>0 AND P.team_type='first' AND COALESCE(L.visibility_mode,'active')='active' ORDER BY CRC32(CONCAT(P.id,'-',FLOOR(UNIX_TIMESTAMP()/7200))) LIMIT 80"));
		$clubs = self::rows(@$db->connection->query("SELECT V.id FROM verein V LEFT JOIN liga L ON L.id=V.liga_id WHERE V.nationalteam='0' AND V.team_type='first' AND COALESCE(L.visibility_mode,'active')='active' ORDER BY CRC32(CONCAT(V.id,'-',FLOOR(UNIX_TIMESTAMP()/7200))) LIMIT 60"));
		if (!count($players) || !count($clubs)) return null;
		$seed = (int) floor(getNowAsTimestamp() / 7200);
		$playerStart = abs((int) crc32('player|' . $seed)) % count($players);
		$clubStart = abs((int) crc32('club|' . $seed)) % count($clubs);
		$best = null;
		for ($pi = 0; $pi < min(12, count($players)); $pi++) {
			$playerId = (int) $players[($playerStart + $pi) % count($players)]['id'];
			$base = self::loadPlayerContext($db, $playerId);
			if (!$base) continue;
			for ($ci = 0; $ci < min(18, count($clubs)); $ci++) {
				$targetId = (int) $clubs[($clubStart + $ci) % count($clubs)]['id'];
				if ($targetId === (int) $base['source_club_id']) continue;
				$context = self::addTargetContext($db, $base, $targetId);
				if (!$context) continue;
				$fit = MediaEditorialDecisionService::calculateTransferFit($context);
				$storyKey = MediaEditorialDecisionService::transferStoryKey($playerId, $targetId);
				$r = @$db->connection->query("SELECT published_at FROM media_article WHERE story_key='" . self::e($db, $storyKey) . "' ORDER BY published_at DESC LIMIT 1");
				$recent = $r ? $r->fetch_assoc() : null;
				if ($r) $r->free();
				if ($recent) continue;
				$minimumFit = max(20, min(95, (int) getConfig('media_center_transfer_fit_min', 52)));
				if (!empty($context['position_need']) && (int)$context['target_budget'] > 0 && (int)$context['marketvalue'] > 0 && (int)$context['target_budget'] >= (int)$context['marketvalue'] * 0.6 && $fit >= $minimumFit && (!$best || $fit > $best['fit'])) $best = array('fit' => $fit, 'player_id' => $playerId, 'target_id' => $targetId);
			}
		}
		if (!$best) return null;
		return array('player_id' => $best['player_id'], 'target_club_id' => $best['target_id'], 'action' => 'observation', 'editorial_speculation'=>true, 'publish_reporter_update' => true, 'occurred_at' => getNowAsTimestamp());
	}

	public static function buildColumnEvent(DbConnection $db) {
		if (class_exists('MediaTextLibraryService')) MediaTextLibraryService::useDatabase($db);
		$clubs = self::rows(@$db->connection->query("SELECT id,name,st_spiele,st_siege,st_niederlagen,st_unentschieden,st_punkte,st_tore,st_gegentore FROM verein V WHERE nationalteam='0' AND team_type='first' AND st_spiele>=3 AND EXISTS (SELECT 1 FROM spiel M WHERE (M.home_verein=V.id OR M.gast_verein=V.id) AND M.berechnet='1' AND M.spieltyp IN ('Ligaspiel','Pokalspiel') AND M.datum >= " . (int)(getNowAsTimestamp()-3*86400) . ") ORDER BY st_spiele DESC,id ASC LIMIT 80"));
		if (!count($clubs)) return null;
		$ranked = array();
		foreach ($clubs as $club) {
			$games = max(1, (int) $club['st_spiele']);
			$lossRate = (int) $club['st_niederlagen'] / $games;
			$winRate = (int) $club['st_siege'] / $games;
			$scenario = $lossRate >= 0.55 ? 'crisis' : ($winRate >= 0.6 ? 'momentum' : 'form');
			$relevance = $scenario === 'form' ? abs($winRate - $lossRate) * 30 : max($lossRate, $winRate) * 100;
			$club['scenario'] = $scenario;
			$club['relevance'] = $relevance;
			$ranked[] = $club;
		}
		usort($ranked, function($a, $b) { return $b['relevance'] <=> $a['relevance']; });
		foreach ($ranked as $club) {
			$storyKey = 'column-' . (int) $club['id'] . '-' . $club['scenario'] . '-' . (int) $club['st_spiele'];
			if (self::latestStoryPhase($db, $storyKey) >= 1) continue;
			$context = array('club_id' => (int) $club['id'], 'club' => $club['name'], 'scenario' => $club['scenario'], 'games' => (int) $club['st_spiele'], 'wins' => (int) $club['st_siege'], 'losses' => (int) $club['st_niederlagen'], 'draws' => (int) $club['st_unentschieden'], 'points' => (int) $club['st_punkte'], 'goals' => (int) $club['st_tore'], 'against' => (int) $club['st_gegentore']);
			$copy = MediaArticleBuilder::buildColumn($context);
			return array('category' => 'analysis', 'type' => 'column', 'club_id' => (int) $club['id'], 'probability' => 100, 'title' => $copy['title'], 'subtitle' => $copy['subtitle'], 'body' => $copy['body'], 'story_key' => $storyKey, 'phase' => 1, 'news_score' => min(90, 45 + (int) round($club['relevance'] / 2)), 'story_depth' => 'top', 'perspective' => 'columnist', 'scenario' => $club['scenario'], 'source_type' => 'analysis', 'source_status' => 'verified_data', 'template_variant' => (string) ($copy['template_variant'] ?? substr(hash('sha256', $storyKey), 0, 24)), 'read_minutes' => 4, 'data' => $context);
		}
		return null;
	}

	public static function buildAnalysisEvent(DbConnection $db) {
		if (class_exists('MediaTextLibraryService')) MediaTextLibraryService::useDatabase($db);
		$clubs = self::rows(@$db->connection->query("SELECT id,name,st_spiele,st_siege,st_niederlagen,st_unentschieden,st_punkte,st_tore,st_gegentore FROM verein V WHERE nationalteam='0' AND team_type='first' AND st_spiele>=3 AND EXISTS (SELECT 1 FROM spiel M WHERE (M.home_verein=V.id OR M.gast_verein=V.id) AND M.berechnet='1' AND M.spieltyp IN ('Ligaspiel','Pokalspiel') AND M.datum >= " . (int)(getNowAsTimestamp()-3*86400) . ") ORDER BY st_spiele DESC,st_punkte DESC,id ASC LIMIT 80"));
		foreach ($clubs as $club) {
			$games = max(1, (int) $club['st_spiele']);
			$goalsPerGame = (int) $club['st_tore'] / $games;
			$againstPerGame = (int) $club['st_gegentore'] / $games;
			$scenario = $goalsPerGame >= 2.0 ? 'attack' : ($againstPerGame <= 0.8 ? 'defence' : 'balance');
			$storyKey = 'analysis-' . (int) $club['id'] . '-' . $scenario . '-' . $games;
			if (self::latestStoryPhase($db, $storyKey) >= 1) continue;
			$context = array('club_id' => (int) $club['id'], 'club' => $club['name'], 'scenario' => $scenario, 'games' => $games, 'wins' => (int) $club['st_siege'], 'losses' => (int) $club['st_niederlagen'], 'draws' => (int) $club['st_unentschieden'], 'points' => (int) $club['st_punkte'], 'goals' => (int) $club['st_tore'], 'against' => (int) $club['st_gegentore']);
			$copy = MediaArticleBuilder::buildAnalysis($context);
			return array('category' => 'analysis', 'type' => 'analysis', 'club_id' => (int) $club['id'], 'probability' => 100, 'title' => $copy['title'], 'subtitle' => $copy['subtitle'], 'body' => $copy['body'], 'story_key' => $storyKey, 'phase' => 1, 'news_score' => 55, 'story_depth' => 'standard', 'perspective' => 'data', 'scenario' => $scenario, 'source_type' => 'analysis', 'source_status' => 'verified_data', 'template_variant' => (string) ($copy['template_variant'] ?? substr(hash('sha256', $storyKey), 0, 24)), 'read_minutes' => 3, 'data' => $context);
		}
		return null;
	}
}

?>
