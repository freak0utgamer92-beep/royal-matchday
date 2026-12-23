<?php
require_once __DIR__.'/MediaNewsroomService.class.php';
/** Editorial publishing and public article queries for Royal Media. */
class MediaCenterDataService {
	private static function articleIsPublic(DbConnection $db, array $row) {
		if (isset($row['status']) && ($row['status'] !== 'published' || (int)$row['published_at'] > time())) return false;
		$data = json_decode((string)($row['event_data_json'] ?? ''), true) ?: array();
		$category = ($row['category'] ?? '');
		// Legacy transfer stories can contain exact figures from pending negotiations.
		if ($category === 'transfer' && ($row['article_type'] ?? '') === 'rumor'
			&& (!empty($data['amount']) || !empty($data['loan_fee']) || !empty($data['loan_buy_option_price'])
				|| !empty($data['loan_salary_share_pct']))) return false;
				if ($category !== 'matches' || empty($data['score'])) return true;
		if (!empty($data['match_id'])) {
			$match=self::rows($db->connection->query('SELECT spieltyp FROM spiel WHERE id='.(int)$data['match_id']));
			if (!$match || !in_array($match[0]['spieltyp'],['Ligaspiel','Pokalspiel'],true)) return false;
		}
		return !empty($data['match_id']) && self::isPublicMatchFinished($db, (int)$data['match_id']);
	}

	public static function isPublicMatchFinished(DbConnection $db, $matchId) {
		$live = class_exists('LiveMatchPresentationService') && LiveMatchPresentationService::isEnabled()
			&& LiveMatchPresentationService::schemaAvailable($db);
		$columns = $live ? 'berechnet,live_presentation_finished' : 'berechnet';
		$r = $db->connection->query('SELECT '.$columns.' FROM spiel WHERE id='.(int)$matchId.' LIMIT 1');
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return $row && (int)$row['berechnet'] === 1 && (!$live || (int)$row['live_presentation_finished'] === 1);
	}
	const T_NEWSROOM = 'media_newsroom';
	const T_JOURNALIST = 'media_journalist';
	const T_ARTICLE = 'media_article';
	const T_TICKER = 'media_ticker';
	const T_META = 'media_meta';
	private static $visualPlayerCache = array();
	private static $visualClubCache = array();

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$sql = array(
			'CREATE TABLE IF NOT EXISTS `' . self::T_NEWSROOM . '` (`id` int NOT NULL AUTO_INCREMENT,`name` varchar(100) NOT NULL,`short_code` varchar(5) NOT NULL,`description` varchar(500) NOT NULL DEFAULT \'\',`founded_year` smallint NOT NULL DEFAULT 2000,`credibility` tinyint NOT NULL DEFAULT 70,`awareness` tinyint NOT NULL DEFAULT 50,`style` varchar(24) NOT NULL DEFAULT \'neutral\',`specialization` varchar(80) NOT NULL DEFAULT \'Fußball\',`color` varchar(12) NOT NULL DEFAULT \'#1767c9\',`logo` varchar(255) NOT NULL DEFAULT \'\',`subscribers` int NOT NULL DEFAULT 0,`rumor_frequency` tinyint NOT NULL DEFAULT 50,`exclusive_rate` tinyint NOT NULL DEFAULT 15,`error_rate` tinyint NOT NULL DEFAULT 5,`enabled` tinyint NOT NULL DEFAULT 1,PRIMARY KEY (`id`),UNIQUE KEY `uq_media_newsroom_name` (`name`),KEY `idx_media_newsroom_enabled` (`enabled`,`credibility`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
			'CREATE TABLE IF NOT EXISTS `' . self::T_JOURNALIST . '` (`id` int NOT NULL AUTO_INCREMENT,`newsroom_id` int NOT NULL,`name` varchar(100) NOT NULL,`age` tinyint NOT NULL DEFAULT 35,`picture` varchar(255) NOT NULL DEFAULT \'\',`experience` tinyint NOT NULL DEFAULT 50,`credibility` tinyint NOT NULL DEFAULT 65,`awareness` tinyint NOT NULL DEFAULT 50,`specialization` varchar(80) NOT NULL DEFAULT \'Allgemein\',`writing_style` varchar(24) NOT NULL DEFAULT \'neutral\',`is_columnist` tinyint NOT NULL DEFAULT 0,`data_focus` tinyint NOT NULL DEFAULT 50,`speculation_tendency` tinyint NOT NULL DEFAULT 35,`articles_total` int NOT NULL DEFAULT 0,`rumors_correct` int NOT NULL DEFAULT 0,`rumors_total` int NOT NULL DEFAULT 0,`enabled` tinyint NOT NULL DEFAULT 1,PRIMARY KEY (`id`),KEY `idx_media_journalist_room` (`newsroom_id`,`enabled`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
			'CREATE TABLE IF NOT EXISTS `' . self::T_ARTICLE . '` (`id` int NOT NULL AUTO_INCREMENT,`newsroom_id` int NOT NULL,`journalist_id` int NOT NULL,`verein_id` int NOT NULL DEFAULT 0,`category` varchar(32) NOT NULL DEFAULT \'general\',`article_type` varchar(24) NOT NULL DEFAULT \'article\',`truth_status` varchar(16) NOT NULL DEFAULT \'confirmed\',`probability` tinyint NOT NULL DEFAULT 100,`title` varchar(220) NOT NULL,`subtitle` varchar(500) NOT NULL DEFAULT \'\',`body` mediumtext NOT NULL,`event_data_json` mediumtext NULL,`image` varchar(255) NOT NULL DEFAULT \'\',`read_minutes` tinyint NOT NULL DEFAULT 2,`published_at` int NOT NULL,`scheduled_at` int NOT NULL DEFAULT 0,`views` int NOT NULL DEFAULT 0,`exclusive` tinyint NOT NULL DEFAULT 0,`story_key` varchar(100) NOT NULL DEFAULT \'\',`story_phase` tinyint NOT NULL DEFAULT 1,`news_score` tinyint unsigned NOT NULL DEFAULT 0,`story_depth` varchar(16) NOT NULL DEFAULT \'standard\',`perspective` varchar(32) NOT NULL DEFAULT \'\',`scenario` varchar(48) NOT NULL DEFAULT \'\',`source_type` varchar(24) NOT NULL DEFAULT \'editorial\',`source_status` varchar(32) NOT NULL DEFAULT \'\',`subject_player_id` int unsigned NOT NULL DEFAULT 0,`subject_club_id` int unsigned NOT NULL DEFAULT 0,`template_variant` varchar(64) NOT NULL DEFAULT \'\',`variant_hash` varchar(64) NOT NULL,`status` varchar(16) NOT NULL DEFAULT \'published\',PRIMARY KEY (`id`),UNIQUE KEY `uq_media_variant` (`variant_hash`),KEY `idx_media_article_pub` (`status`,`published_at`),KEY `idx_media_article_type` (`article_type`,`category`),KEY `idx_media_article_story` (`story_key`,`story_phase`),KEY `idx_media_article_subject` (`subject_player_id`,`subject_club_id`,`published_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
			'CREATE TABLE IF NOT EXISTS `' . self::T_TICKER . '` (`id` int NOT NULL AUTO_INCREMENT,`article_id` int NOT NULL DEFAULT 0,`event_time` int NOT NULL,`text` varchar(300) NOT NULL,`importance` tinyint NOT NULL DEFAULT 1,`status` varchar(16) NOT NULL DEFAULT \'live\',PRIMARY KEY (`id`),KEY `idx_media_ticker_time` (`event_time`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
			'CREATE TABLE IF NOT EXISTS `' . self::T_META . '` (`meta_key` varchar(64) NOT NULL,`meta_value` varchar(255) NOT NULL DEFAULT \'\',PRIMARY KEY (`meta_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		foreach ($sql as $statement) @$db->connection->query($statement);
		$column=@$db->connection->query("SHOW COLUMNS FROM `".self::T_ARTICLE."` LIKE 'event_data_json'");
		if(!$column||$column->num_rows===0)@$db->connection->query("ALTER TABLE `".self::T_ARTICLE."` ADD COLUMN `event_data_json` MEDIUMTEXT NULL AFTER `body`");
		if($column)$column->free();
		$extraColumns = array(
			array(self::T_NEWSROOM, 'rumor_frequency', "tinyint NOT NULL DEFAULT 50"),
			array(self::T_NEWSROOM, 'exclusive_rate', "tinyint NOT NULL DEFAULT 15"),
			array(self::T_NEWSROOM, 'error_rate', "tinyint NOT NULL DEFAULT 5"),
			array(self::T_JOURNALIST, 'is_columnist', "tinyint NOT NULL DEFAULT 0"),
			array(self::T_JOURNALIST, 'data_focus', "tinyint NOT NULL DEFAULT 50"),
			array(self::T_JOURNALIST, 'speculation_tendency', "tinyint NOT NULL DEFAULT 35")
		);
		foreach ($extraColumns as $extra) if (!self::columnExists($db, $extra[0], $extra[1])) @$db->connection->query("ALTER TABLE `".$extra[0]."` ADD COLUMN `".$extra[1]."` ".$extra[2]);
		self::seedNewsrooms($db);
		self::archiveLegacyPlaceholders($db);

	}

	private static function e(DbConnection $db, $value) { return $db->connection->real_escape_string((string) $value); }
	private static function rows($result) { $rows = array(); if ($result) { while ($row = $result->fetch_assoc()) $rows[] = $row; $result->free(); } return $rows; }
	private static function one($items) { return $items[array_rand($items)]; }
	private static function money($value){return number_format(max(0,(int)$value),0,',','.').' €';}
	private static function tableExists(DbConnection $db,$table){$r=@$db->connection->query("SHOW TABLES LIKE '".self::e($db,$table)."'");$ok=$r&&$r->num_rows>0;if($r)$r->free();return $ok;}
	private static function columnExists(DbConnection $db,$table,$column){$r=@$db->connection->query("SHOW COLUMNS FROM `".self::e($db,$table)."` LIKE '".self::e($db,$column)."'");$ok=$r&&$r->num_rows>0;if($r)$r->free();return $ok;}

	private static function seedNewsrooms(DbConnection $db) {
		$rooms = array(
			array(1,'Football Insider','FI','Sachlicher Transferjournalismus mit gutem Netzwerk.',1998,88,86,'serious','Transfers','#245fc2',128400),
			array(2,'Transfer News','TN','Schnelle Nachrichten aus dem internationalen Transfermarkt.',2004,78,90,'short','Transfers & Verträge','#d92336',167300),
			array(3,'Young Talents','YT','Scouting, Akademien und die Stars von morgen.',2012,84,73,'analysis','Jugend & Scouting','#e7b719',86200),
			array(4,'SportNet','SN','Spielberichte, Statistiken und taktische Analysen.',1993,81,82,'statistics','Spiele & Taktik','#139451',113700),
			array(5,'Liga Aktuell','LA','Aktuelle Meldungen aus Ligen, Vereinen und Verbänden.',1987,92,88,'neutral','Liga & Vereine','#7857c7',146900),
			array(6,'TransferWatch','TW','Meinungen, Insiderhinweise und bewusst gewagte Prognosen.',2015,54,76,'speculative','Gerüchte','#eeeeee',94800)
		);
		foreach ($rooms as $r) @$db->connection->query("INSERT IGNORE INTO `" . self::T_NEWSROOM . "` (`id`,`name`,`short_code`,`description`,`founded_year`,`credibility`,`awareness`,`style`,`specialization`,`color`,`subscribers`,`enabled`) VALUES (".(int)$r[0].",'".self::e($db,$r[1])."','".self::e($db,$r[2])."','".self::e($db,$r[3])."',".(int)$r[4].",".(int)$r[5].",".(int)$r[6].",'".self::e($db,$r[7])."','".self::e($db,$r[8])."','".self::e($db,$r[9])."',".(int)$r[10].",1)");
		$journalists = array(
			array(1,1,'Max Berger',42,92,91,'Transferexperte','serious'), array(2,1,'Ben Hoffmann',35,78,84,'Verträge','neutral'),
			array(3,2,'Sophie Adler',31,73,78,'Transfermarkt','short'), array(4,3,'Lukas Weber',29,82,86,'Jugend & Akademien','analysis'),
			array(5,3,'Mara König',37,87,88,'Internationales Scouting','analysis'), array(6,4,'Tobias Klein',44,89,87,'Spielanalyse','statistics'),
			array(7,4,'Thomas Ernst',48,91,90,'Taktik','statistics'), array(8,5,'Nina Hartmann',39,94,93,'Liga & Vereine','neutral'),
			array(9,6,'Ben Hofmann',33,55,72,'Insidergerüchte','speculative'), array(10,6,'Jan Weiß',28,49,68,'Meinung & Kolumnen','emotional')
		);
		foreach ($journalists as $j) @$db->connection->query("INSERT IGNORE INTO `" . self::T_JOURNALIST . "` (`id`,`newsroom_id`,`name`,`age`,`experience`,`credibility`,`specialization`,`writing_style`,`enabled`) VALUES (".(int)$j[0].",".(int)$j[1].",'".self::e($db,$j[2])."',".(int)$j[3].",".(int)$j[4].",".(int)$j[5].",'".self::e($db,$j[6])."','".self::e($db,$j[7])."',1)");
		if (self::columnExists($db, self::T_JOURNALIST, 'is_columnist')) {
			@$db->connection->query("UPDATE `".self::T_JOURNALIST."` SET is_columnist=IF(specialization LIKE '%Kolumn%',1,is_columnist),data_focus=CASE WHEN writing_style IN ('statistics','analysis') THEN GREATEST(data_focus,80) ELSE data_focus END,speculation_tendency=CASE WHEN writing_style='speculative' THEN GREATEST(speculation_tendency,80) ELSE speculation_tendency END");
		}
	}

	private static function archiveLegacyPlaceholders(DbConnection $db){
		$r=@$db->connection->query("SELECT meta_value FROM `".self::T_META."` WHERE meta_key='event_generator_v2'");$done=$r?$r->fetch_assoc():null;if($r)$r->free();if($done)return;
		$titles=array('Interesse an einem Topspieler sorgt für Bewegung','Neues Juwel in einer Akademie entdeckt','Knappes Spitzenspiel liefert reichlich Gesprächsstoff','Wie zufrieden ist der Vorstand mit der Kaderplanung?');
		$quoted=array();foreach($titles as $title)$quoted[]="'".self::e($db,$title)."'";
		@$db->connection->query("UPDATE `".self::T_ARTICLE."` SET status='archived' WHERE title IN (".implode(',',$quoted).")");
		@$db->connection->query("DELETE T FROM `".self::T_TICKER."` T INNER JOIN `".self::T_ARTICLE."` A ON A.id=T.article_id WHERE A.status='archived'");
		@$db->connection->query("INSERT INTO `".self::T_META."` (`meta_key`,`meta_value`) VALUES ('event_generator_v2','1') ON DUPLICATE KEY UPDATE meta_value='1'");
	}

	private static function buildEvent(DbConnection $db,$type){
		if($type==='transfer'){
			return null;
		}
		if ($type === 'match') return self::buildMatchEvent($db);
		if($type==='column'){
			return class_exists('MediaEventService')?MediaEventService::buildColumnEvent($db):null;
		}
		if($type==='analysis'){
			return class_exists('MediaEventService')?MediaEventService::buildAnalysisEvent($db):null;
		}
		return null;
	}

	public static function previewMatchReport(DbConnection $db): ?array {
		return self::buildMatchEvent($db);
	}

	private static function buildMatchEvent(DbConnection $db): ?array {
		$now = (int)getNowAsTimestamp();
		$since = $now - 7 * 86400;
		$rows = self::rows($db->connection->query("SELECT M.id,M.home_verein,M.gast_verein,M.liga_id,M.spieltag,M.datum,
			M.spieltyp,M.pokalname,M.pokalrunde,M.home_tore,M.gast_tore,H.name home_name,G.name guest_name,L.name league_name
			FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
			LEFT JOIN liga L ON L.id=M.liga_id
			WHERE M.berechnet='1' AND M.home_tore IS NOT NULL AND M.gast_tore IS NOT NULL
			AND M.datum BETWEEN $since AND $now
			AND (ABS(M.home_tore-M.gast_tore)>=3 AND M.spieltyp='Ligaspiel'
				OR M.spieltyp='Pokalspiel' AND LOWER(M.pokalrunde) IN ('finale','final','endspiel'))
			AND NOT EXISTS (SELECT 1 FROM " . self::T_ARTICLE . " A WHERE A.story_key=CONCAT('match-report-',M.id) OR (A.category='matches' AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(A.event_data_json), A.event_data_json, '{}'),'$.match_id'))=CAST(M.id AS CHAR)))
			ORDER BY (M.spieltyp='Pokalspiel') DESC, ABS(M.home_tore-M.gast_tore) DESC,M.datum DESC,M.id DESC LIMIT 20"));
		foreach ($rows as $match) {
			$id = (int)$match['id'];
			if (!self::isPublicMatchFinished($db, $id)) continue;
			if (!empty($match['liga_id']) && self::columnExists($db, 'liga', 'visibility_mode')
				&& LeagueVisibilityService::isHiddenLeague($db, $match['liga_id'])) continue;
			$homeGoals = (int)$match['home_tore'];
			$awayGoals = (int)$match['gast_tore'];
			$score = "$homeGoals:$awayGoals";
			$home = $match['home_name'];
			$away = $match['guest_name'];
			$venue = $match['pokalname'] ?: $match['league_name'];
			$isFinal = (bool)$match['pokalname'];
			$winner = $homeGoals > $awayGoals ? $home : $away;
						if ($homeGoals < 0 || $awayGoals < 0 || $home === '' || $away === '') continue;
			if ($homeGoals === $awayGoals) {
				$title = $homeGoals === 0 ? "$home und $away bleiben ohne Tor" : "$home und $away trennen sich $score";
				$lead = "Das Finale zwischen $home und $away endet mit dem Spielstand $score.";
			} elseif ($isFinal) {
				$title = $home . ' und ' . $away . ' im Finale: ' . $score;
				$lead = 'Im Finale' . ($venue ? ' (' . $venue . ')' : '') . ' setzt sich ' . $winner . ' durch. Der Endstand lautet ' . $score . '.';
			} else {
				$opponent = $winner === $home ? $away : $home;
				$title = $winner . ' bezwingt ' . $opponent . ' mit ' . max($homeGoals,$awayGoals) . ':' . min($homeGoals,$awayGoals);
				$lead = $home . ' gegen ' . $away . ' endete ' . $score . ($venue ? ' in der ' . $venue : '') . '.';
			}
			$data = array(
				'match_id'=>$id,'home_club_id'=>(int)$match['home_verein'],'guest_club_id'=>(int)$match['gast_verein'],
				'league_id'=>(int)$match['liga_id'],'competition'=>$venue,'matchday'=>(int)$match['spieltag'],
				'home'=>$home,'guest'=>$away,'score'=>$score
			);
			$paragraphs = array();
			if (self::tableExists($db, 'spiel_berechnung')) {
				$players = self::rows($db->connection->query("SELECT B.spieler_id,B.team_id,B.tore,B.shoots,B.note,
					COALESCE(NULLIF(B.name,''),NULLIF(P.kunstname,''),CONCAT_WS(' ',P.vorname,P.nachname)) player_name
					FROM spiel_berechnung B LEFT JOIN spieler P ON P.id=B.spieler_id
					WHERE B.spiel_id=$id AND B.minuten_gespielt>0 ORDER BY B.tore DESC,B.id"));
				$data['scorers'] = array_values(array_filter($players, static function ($player) {
					return (int)$player['tore'] > 0 && !empty($player['player_name']);
				}));
				$shots = array();
				$best = null;
				foreach ($players as $player) {
					$team = (int)$player['team_id'];
					if ($player['shoots'] !== null) $shots[$team] = ($shots[$team] ?? 0) + (int)$player['shoots'];
					if ((float)$player['note'] > 0 && $player['player_name'] && (!$best || $player['note'] < $best['note'])) $best = $player;
				}
				if (isset($shots[$data['home_club_id']], $shots[$data['guest_club_id']])) {
					$data['shots'] = array($shots[$data['home_club_id']], $shots[$data['guest_club_id']]);
					$paragraphs[] = 'Die Spielstatistik weist ' . $data['shots'][0] . ' Abschlüsse für ' . $home
						. ' und ' . $data['shots'][1] . ' für ' . $away . ' aus.';
				}
				if ($best) $data['best_player'] = array_intersect_key($best, array_flip(array('player_name','spieler_id','note')));
			}
						$scorersByTeam = [];
			foreach ($data['scorers'] ?? [] as $scorer) {
				$team=(int)$scorer['team_id'];
				if (!in_array($team,[$data['home_club_id'],$data['guest_club_id']],true)) continue;
				$scorersByTeam[$team][]=$scorer;
			}
			foreach ([$data['home_club_id']=>$homeGoals,$data['guest_club_id']=>$awayGoals] as $team=>$goals) {
				$list=$scorersByTeam[$team]??[];
				if (!$list) continue; if (array_sum(array_column($list,'tore'))>$goals) continue 2;
				foreach ($list as $scorer) {
					$club=$team===$data['home_club_id']?$home:$away;
					$count=(int)$scorer['tore'];
					$paragraphs[]=$scorer['player_name'].($count===1?' traf für ':' erzielte '.$count.' Treffer für ').$club.'.';
				}
			}
			if (!empty($data['best_player']['player_name'])) $paragraphs[]='Die beste Spielnote erhielt '.$data['best_player']['player_name'].'.';
			if (!$paragraphs) {
				$paragraphs[]=$homeGoals===$awayGoals ? 'Nach dem ausgeglichenen Spielstand bleibt die Entscheidung offen.' : $winner.' gewann mit einem Vorsprung von '.abs($homeGoals-$awayGoals).' Toren.';
			}
			if (class_exists('MediaTextLibraryService') && !$isFinal) {
				MediaTextLibraryService::useDatabase($db);
				$variables=['home'=>$home,'away'=>$away,'score'=>$score,'winner'=>$winner,'loser'=>$winner===$home?$away:$home];
				if ($homeGoals !== $awayGoals) $variables['score']=max($homeGoals,$awayGoals).':'.min($homeGoals,$awayGoals);
				$eventName=$homeGoals===$awayGoals?'match_draw':'match_win';
				$title=MediaTextLibraryService::renderBlock($eventName,'headline',$variables,'match-'.$id)??$title;
			}
			return array(
				'category'=>'matches','type'=>'article','club_id'=>(int)$match['home_verein'],
				'title'=>$title,'subtitle'=>$lead,'body'=>implode("\n\n",$paragraphs),
				'story_key'=>'match-report-'.$id,'news_score'=>$isFinal ? 90 : 65,
				'source_type'=>'game_event','source_status'=>'verified_data','data'=>$data
			);
		}
		return null;
	}

	private static function publishEvent(DbConnection $db,array $event,$publishedAt){
		$now=(int)getNowAsTimestamp();
		if (!MediaNewsroomService::ready($db)) {
			return MediaNewsroomService::articleAllowed($db,$now) ? self::publishEventNow($db,$event,$publishedAt) : 0;
		}
		$lock="CONCAT(LEFT(DATABASE(),40),':royal-media-publish')";
		$got=$db->queryRows("SELECT GET_LOCK($lock,2) acquired");
		if ((int)($got[0]['acquired']??0)!==1) { MediaNewsroomService::queue($db,$event,$now); return 0; }
		try {
			if (!empty($event['story_key'])) {
				$story=self::e($db,$event['story_key']);$phase=(int)($event['phase']??1);
				if ($db->queryRows("SELECT id FROM media_article WHERE story_key='$story' AND story_phase >= $phase LIMIT 1")) return 0;
			}
			if (!MediaNewsroomService::articleAllowed($db,$now)) { MediaNewsroomService::queue($db,$event,$now); return 0; }
			return self::publishEventNow($db,$event,$now);
		} finally { $db->queryRows("SELECT RELEASE_LOCK($lock)"); }
	}
	private static function publishEventNow(DbConnection $db,array $event,$publishedAt){
		if (!empty($event['story_key']) && MediaNewsroomService::ready($db)) {
			$story=self::e($db,$event['story_key']);$phase=(int)($event['phase']??1);
			if ($db->queryRows("SELECT id FROM media_article WHERE story_key='$story' AND story_phase >= $phase LIMIT 1")) return 0;
		}
		$type=$event['type'];$category=$event['category'];$filter=$type==='column'?'N.id IN (4,6)':($category==='youth'?'N.id=3':($type==='rumor'?'N.id IN (1,2,6)':($type==='transfer'?'N.id IN (1,2,5)':'N.id IN (4,5)')));
        if ($category==='world') $filter.=' AND N.enabled=1';
		if ($type==='column' && self::columnExists($db,self::T_JOURNALIST,'is_columnist')) $filter.=' AND J.is_columnist=1';
		$orderPersonality='';
		if ($type==='analysis' && self::columnExists($db,self::T_JOURNALIST,'data_focus')) $orderPersonality='J.data_focus DESC,';
		elseif ($type==='rumor' && self::columnExists($db,self::T_JOURNALIST,'speculation_tendency')) $orderPersonality='J.speculation_tendency DESC,';
		$seed=abs((int)crc32((string)($event['story_key']??'').'|'.(string)($event['phase']??1).'|'.(string)($event['perspective']??'')));$r=@$db->connection->query("SELECT J.id,J.newsroom_id,J.writing_style,J.specialization FROM `".self::T_JOURNALIST."` J INNER JOIN `".self::T_NEWSROOM."` N ON N.id=J.newsroom_id WHERE J.enabled=1 AND N.enabled=1 AND ".$filter." ORDER BY ".$orderPersonality."MOD(J.id+".$seed.",97),J.credibility DESC LIMIT 1");$author=$r?$r->fetch_assoc():null;if($r)$r->free();if(!$author && !MediaNewsroomService::ready($db))return 0;
		if (MediaNewsroomService::ready($db)) {
			$author=MediaNewsroomService::choose($db,$event,(int)$publishedAt);
			if (!$author) return 0;
			$event=MediaNewsroomService::style($event,$author);
		}
		$prob=(int)($event['probability']??100);$truth=$type==='rumor'?($prob>=80?'likely':($prob>=55?'unclear':'unlikely')):'confirmed';$story=(string)($event['story_key']??'');$json=json_encode($event['data']??array(),JSON_UNESCAPED_UNICODE);
		// Deterministischer Ereignisschlüssel: ein erneuter Joblauf erzeugt nicht
		// denselben Artikel ein zweites Mal. Fortsetzungen bleiben über die Phase getrennt.
		$eventIdentity=$story!==''?('story|'.$story.'|'.(int)($event['phase']??1)):('event|'.$category.'|'.$type.'|'.(int)($event['club_id']??0).'|'.$event['title'].'|'.date('Y-m-d',$publishedAt));
		$context = $event['data'] ?? array();
				if ($category === 'matches' && !empty($context['match_id']) && !empty($context['score'])) {
			$matchRows=self::rows($db->connection->query('SELECT spieltyp,home_tore,gast_tore FROM spiel WHERE id='.(int)$context['match_id']));
			$verified=$matchRows[0]??null;
			if (!$verified || !in_array($verified['spieltyp'],['Ligaspiel','Pokalspiel'],true) || $verified['home_tore']===null || $verified['gast_tore']===null || $context['score']!==((int)$verified['home_tore'].':'.(int)$verified['gast_tore'])) return 0;
			$matchId = (int)$context['match_id'];
			if (!self::isPublicMatchFinished($db, $matchId)) return 0;
		}
		$hash=hash('sha256',$eventIdentity);
		$existing=@$db->connection->query("SELECT id FROM `".self::T_ARTICLE."` WHERE variant_hash='".$hash."' LIMIT 1");
		if($existing){$row=$existing->fetch_assoc();$existing->free();if($row)return 0;}
		$readMinutes=MediaEditorialDecisionService::readMinutesForText($event);
		if(self::columnExists($db,self::T_ARTICLE,'news_score')){
			$sql="INSERT IGNORE INTO `".self::T_ARTICLE."` (`newsroom_id`,`journalist_id`,`verein_id`,`category`,`article_type`,`truth_status`,`probability`,`title`,`subtitle`,`body`,`event_data_json`,`read_minutes`,`published_at`,`exclusive`,`story_key`,`story_phase`,`news_score`,`story_depth`,`perspective`,`scenario`,`source_type`,`source_status`,`subject_player_id`,`subject_club_id`,`template_variant`,`variant_hash`,`status`) VALUES (".(int)$author['newsroom_id'].",".(int)$author['id'].",".(int)($event['club_id']??0).",'".self::e($db,$category)."','".self::e($db,$type)."','".$truth."',".$prob.",'".self::e($db,$event['title'])."','".self::e($db,$event['subtitle'])."','".self::e($db,$event['body'])."','".self::e($db,$json)."',".$readMinutes.",".(int)$publishedAt.",".(!empty($event['exclusive'])?1:0).",'".self::e($db,$story)."',".(int)($event['phase']??1).",".(int)($event['news_score']??0).",'".self::e($db,$event['story_depth']??'standard')."','".self::e($db,$event['perspective']??'')."','".self::e($db,$event['scenario']??'')."','".self::e($db,$event['source_type']??'editorial')."','".self::e($db,$event['source_status']??'')."',".(int)($event['subject_player_id']??0).",".(int)($event['subject_club_id']??0).",'".self::e($db,$event['template_variant']??'')."','".$hash."','published')";
		}else{
			$sql="INSERT IGNORE INTO `".self::T_ARTICLE."` (`newsroom_id`,`journalist_id`,`verein_id`,`category`,`article_type`,`truth_status`,`probability`,`title`,`subtitle`,`body`,`event_data_json`,`read_minutes`,`published_at`,`exclusive`,`story_key`,`story_phase`,`variant_hash`,`status`) VALUES (".(int)$author['newsroom_id'].",".(int)$author['id'].",".(int)($event['club_id']??0).",'".self::e($db,$category)."','".self::e($db,$type)."','".$truth."',".$prob.",'".self::e($db,$event['title'])."','".self::e($db,$event['subtitle'])."','".self::e($db,$event['body'])."','".self::e($db,$json)."',".$readMinutes.",".(int)$publishedAt.",".(!empty($event['exclusive'])?1:0).",'".self::e($db,$story)."',".(int)($event['phase']??1).",'".$hash."','published')";
		}
		try{$ok=$db->connection->query($sql);}catch(Throwable $e){return 0;}if(!$ok)return 0;$id=(int)$db->connection->insert_id;if($id<1)return 0; if(MediaNewsroomService::ready($db)) MediaNewsroomService::recordSelection($db,$id,$author,$event,(int)$publishedAt); @$db->connection->query("UPDATE `".self::T_JOURNALIST."` SET articles_total=articles_total+1 WHERE id=".(int)$author['id']);
		if(!empty($event['ticker']))@$db->connection->query("INSERT INTO `".self::T_TICKER."` (`article_id`,`event_time`,`text`,`importance`,`status`) VALUES (".$id.",".(int)$publishedAt.",'".self::e($db,$event['ticker'])."',1,'live')");return $id;
	}

	public static function publishEditorialEvent(DbConnection $db,array $event,$publishedAt=0,bool $ensureSchema=true){if($ensureSchema)self::ensureSchema($db);return self::publishEvent($db,$event,$publishedAt>0?(int)$publishedAt:(int)getNowAsTimestamp());}

	public static function publishYouthScoutingDiscovery(DbConnection $db,$clubId,array $candidate){
		self::ensureSchema($db);$clubId=(int)$clubId;$candidateId=(int)($candidate['id']??0);$story='youth-scout-find-'.$candidateId;if($candidateId<1)return 0;$q=@$db->connection->query("SELECT id FROM `".self::T_ARTICLE."` WHERE story_key='".self::e($db,$story)."' LIMIT 1");if($q&&$q->num_rows){$x=$q->fetch_assoc();$q->free();return (int)$x['id'];}if($q)$q->free();
		$r=@$db->connection->query('SELECT name FROM verein WHERE id='.$clubId.' LIMIT 1');$club=$r?$r->fetch_assoc():null;if($r)$r->free();$clubName=(string)($club['name']??'Ein Verein');$name=trim((string)($candidate['firstname']??'').' '.(string)($candidate['lastname']??''));$age=(int)($candidate['age_true']??16);$position=(string)($candidate['position']??'Spieler');$talent=(int)($candidate['talent_level']??5);
		$event=array('category'=>'youth','type'=>'article','club_id'=>$clubId,'probability'=>100,'title'=>$clubName.' verpflichtet außergewöhnliches Talent','subtitle'=>$age.'-jähriger '.$position.' '.$name.' stößt zur Nachwuchsabteilung.','body'=>$clubName.' hat die Verpflichtung von '.$name.' bestätigt. Der '.$age.'-jährige '.$position.' wurde im Rahmen eines gezielten Scoutauftrags entdeckt.' . "\n\n" . 'Der Scoutbericht bewertet das Talent mit '.$talent.' von 5 Sternen. Die Einschätzung ist keine Garantie: Entwicklung, Potential, Akademietraining und Einsatzzeit entscheiden über den weiteren Weg.' . "\n\n" . 'Zunächst wird der Spieler im Nachwuchssystem des Vereins weiter beobachtet und individuell entwickelt.','story_key'=>$story,'data'=>array('scout_candidate_id'=>$candidateId,'player'=>$name,'age'=>$age,'position'=>$position,'club'=>$clubName,'talent'=>$talent));return self::publishEvent($db,$event,getNowAsTimestamp());
	}

	public static function processAutomation(WebSoccer $websoccer, DbConnection $db) {
		self::ensureSchema($db);
		$lockName = "CONCAT(LEFT(DATABASE(),40),':royal-media-generator')";
		$lock = self::rows($db->connection->query("SELECT GET_LOCK($lockName,0) acquired"));
		if ((int)($lock[0]['acquired'] ?? 0) !== 1) return;
		try {
			if (class_exists('MediaInterviewService')) MediaInterviewService::expireAndRemind($websoccer, $db);
			$now = (int)$websoccer->getNowAsTimestamp();
			if (MediaNewsroomService::ready($db)) {
				$pubLock="CONCAT(LEFT(DATABASE(),40),':royal-media-publish')";
				$got=$db->queryRows("SELECT GET_LOCK($pubLock,2) acquired");
				if ((int)($got[0]['acquired']??0)!==1) return;
				try {
					if (!MediaNewsroomService::articleAllowed($db,$now)) return;
					$db->connection->query("UPDATE media_editorial_queue SET status='discarded',reason='Ereignis nicht mehr aktuell' WHERE status='pending' AND created_at<".($now-3*86400));
					$pending=$db->queryRows("SELECT event_key,payload FROM media_editorial_queue WHERE status='pending' AND created_at<=$now ORDER BY news_score DESC,created_at,event_key LIMIT 1");
					if ($pending) {
						$event=json_decode($pending[0]['payload'],true);
						$id=is_array($event)?self::publishEventNow($db,$event,$now):0;
						$key=$pending[0]['event_key'];
						$status=$id>0?'published':'discarded';
						$reason=$id>0?'':'Duplikat, veraltete Fakten oder kein geeigneter Journalist';
						$db->connection->query("UPDATE media_editorial_queue SET status='$status',article_id=".(int)$id.",reason='".self::e($db,$reason)."' WHERE event_key='".self::e($db,$key)."'");
						if ($id>0 && ($event['type']??'')==='rumor' && class_exists('MediaEventService') && !empty($event['ticker'])) MediaEventService::publishReporterUpdate($db,$event['data']??[],$event,$id);
						return;
					}
					$db->connection->query("UPDATE media_article SET status='published',published_at=$now WHERE status='scheduled' AND scheduled_at>0 AND scheduled_at<=$now ORDER BY scheduled_at,id LIMIT 1");
					if ($db->connection->affected_rows>0) return;
				} finally { $db->queryRows("SELECT RELEASE_LOCK($pubLock)"); }
			} else {
				if (!MediaNewsroomService::articleAllowed($db,$now)) return;
				$db->connection->query("UPDATE media_article SET status='published',published_at=$now WHERE status='scheduled' AND scheduled_at>0 AND scheduled_at<=$now ORDER BY scheduled_at,id LIMIT 1");
				if ($db->connection->affected_rows > 0) return;
			}
			$rule=self::rows($db->connection->query("SELECT meta_value FROM ".self::T_META." WHERE meta_key='editorial_daily_budget'"));
			$budget=MediaNewsroomService::ready($db)?MediaNewsroomService::dailyLimits($db,$now)['articles']:max(0,min(30,(int)($rule[0]['meta_value']??8)));
			$dayStart=(int)(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Europe/Berlin'))->setTime(0,0)->getTimestamp();
			$published=self::rows($db->connection->query("SELECT COUNT(*) AS total FROM ".self::T_ARTICLE." WHERE status='published' AND published_at >= $dayStart AND published_at <= $now AND (story_key LIKE 'match-report-%' OR story_key LIKE 'column-%' OR story_key LIKE 'analysis-%' OR (category='transfer' AND source_type='editorial'))"));
			if ((int)($published[0]['total']??0)>=$budget) return;
			$interval = max(15, (int)getConfig('media_center_generation_interval_minutes',120)) * 60;
			$state = self::rows($db->connection->query("SELECT meta_value FROM " . self::T_META . " WHERE meta_key='last_generation'"));
			if ($state && $now - (int)$state[0]['meta_value'] < $interval) return;
			$types = array('match');
			foreach (array('transfer'=>'rumors','analysis'=>'analyses','column'=>'columns') as $type => $setting) {
				if ((bool)getConfig('media_center_' . $setting . '_enabled',1)) $types[] = $type;
			}
			$offset = abs((int)crc32(date('Y-m-d-H', $now))) % count($types);
			// Relevant completed matches take priority over speculative content.
			$matchEvent=self::buildMatchEvent($db);
			$matchPublished=$matchEvent && self::publishEvent($db,$matchEvent,$now)>0;
			for ($i = 0; $i < count($types); $i++) {
				if ($matchPublished) break;
				$type = $types[($offset + $i) % count($types)];
				if ($type==='match') continue;
				if ($type === 'transfer') {
					$rumor = MediaEventService::buildSimulatedTransferRumor($db);
					if ($rumor && MediaEventService::publishTransferAction($db, $rumor) > 0) break;
				} else {
					$event = self::buildEvent($db, $type);
					if ($event && self::publishEvent($db, $event, $now) > 0) break;
				}
			}
			$db->connection->query("INSERT INTO " . self::T_META . " (meta_key,meta_value) VALUES ('last_generation','$now')
				ON DUPLICATE KEY UPDATE meta_value='$now'");
		} finally {
			self::rows($db->connection->query("SELECT RELEASE_LOCK($lockName)"));
		}
	}

	public static function getNewsrooms(DbConnection $db, $limit=50) { return self::rows(@$db->connection->query('SELECT N.*,(SELECT COUNT(*) FROM `'.self::T_JOURNALIST.'` J WHERE J.newsroom_id=N.id) AS journalist_count,(SELECT COUNT(*) FROM `'.self::T_ARTICLE.'` A WHERE A.newsroom_id=N.id) AS article_count FROM `'.self::T_NEWSROOM.'` N WHERE N.enabled=1 ORDER BY N.credibility DESC,N.awareness DESC LIMIT '.max(1,(int)$limit))); }
	public static function getJournalists(DbConnection $db, $limit=100, $newsroomId=0) { $where=$newsroomId>0?' AND J.newsroom_id='.(int)$newsroomId:'';return self::rows(@$db->connection->query('SELECT J.*,N.name AS newsroom_name,N.short_code,N.color FROM `'.self::T_JOURNALIST.'` J INNER JOIN `'.self::T_NEWSROOM.'` N ON N.id=J.newsroom_id WHERE J.enabled=1'.$where.' ORDER BY J.credibility DESC,J.articles_total DESC LIMIT '.max(1,(int)$limit))); }
	public static function getArticles(DbConnection $db, $limit=30, $type='', $category='', $newsroomId=0, $journalistId=0, array $subject=[]) {
		$where = ["A.status='published'", 'A.published_at<='.time()];
		if ($type !== '') $where[] = "A.article_type='".self::e($db,$type)."'";
		if ($category !== '') $where[] = "A.category='".self::e($db,$category)."'";
		if ($newsroomId > 0) $where[] = 'A.newsroom_id='.(int)$newsroomId;
		if ($journalistId > 0) $where[] = 'A.journalist_id='.(int)$journalistId;
		$validJson = "CASE WHEN JSON_VALID(A.event_data_json) THEN A.event_data_json ELSE '{}' END";
		if (!empty($subject['player'])) {
			$id = (int)$subject['player'];
			$where[] = "(A.subject_player_id=$id OR JSON_UNQUOTE(JSON_EXTRACT($validJson,'$.player_id'))='$id')";
		}
		if (!empty($subject['match'])) {
			$id = (int)$subject['match'];
			$where[] = "A.category='matches' AND JSON_UNQUOTE(JSON_EXTRACT($validJson,'$.match_id'))='$id'";
		}
		if (isset($subject['since']) && (int)$subject['since'] > 0) $where[] = 'A.published_at>='.(int)$subject['since'];
		$sql = 'SELECT A.*,N.name AS newsroom_name,N.short_code,N.color,N.credibility AS newsroom_credibility,J.name AS journalist_name,J.picture AS journalist_picture'
			.' FROM '.self::T_ARTICLE.' A INNER JOIN '.self::T_NEWSROOM.' N ON N.id=A.newsroom_id'
			.' INNER JOIN '.self::T_JOURNALIST.' J ON J.id=A.journalist_id WHERE '.implode(' AND ', $where)
			.' ORDER BY A.published_at DESC,A.id DESC'.($limit > 0 ? ' LIMIT '.(int)$limit : '');
		$rows = self::rows(@$db->connection->query($sql));
		foreach ($rows as &$row) self::normalizeSeasonWording($row);
		unset($row);
		return array_values(array_filter($rows, function ($row) use ($db) { return self::articleIsPublic($db,$row); }));
	}

	public static function getProfileArticles(DbConnection $db, string $kind, int $id): array {
		if ($id < 1 || !in_array($kind, ['match','player'], true) || !(bool)getConfig('media_center_enabled',1)) return [];
		return array_slice(self::getArticles($db, 12, '', '', 0, 0, [$kind=>$id]), 0, 5);
	}
	private static function normalizeSeasonWording(array &$row) {
		$isSeasonArticle=(string)($row['category']??'')==='analysis'||(string)($row['article_type']??'')==='column';
		$isTransferArticle=(string)($row['category']??'')==='transfer'||in_array((string)($row['article_type']??''),array('transfer','rumor'),true);
		foreach(array('title','subtitle','body') as $field){
			if(!isset($row[$field]))continue;
			$text=(string)$row[$field];
			if($isSeasonArticle)$text=preg_replace_callback('/\b(\d+)\s+Ligaspiele\b/ui',function($m){$n=(int)$m[1];return $m[1].' '.($n===1?'Saison':'Saisons');},$text);
			if($isTransferArticle)$text=preg_replace_callback('/\bnoch\s+(\d+)\s+Pflichtspiele\b/ui',function($m){$n=(int)$m[1];return 'noch '.$m[1].' '.($n===1?'Saison':'Saisons');},$text);
			$row[$field]=$text;
		}
	}
	public static function enrichArticleVisuals(WebSoccer $websoccer, DbConnection $db, array $row) {
		$data = isset($row['event_data']) && is_array($row['event_data']) ? $row['event_data'] : (json_decode((string)($row['event_data_json'] ?? ''), true) ?: array());
		$row['event_data'] = $data;
		$category = strtolower((string)($row['category'] ?? 'general'));
		$type = strtolower((string)($row['article_type'] ?? 'article'));
		$scenario = strtolower((string)($row['scenario'] ?? ''));
		$sourceStatus = strtolower((string)($row['source_status'] ?? ''));
		$truthStatus = strtolower((string)($row['truth_status'] ?? ''));
		$haystack = implode(' ', array($category, $type, $scenario, $sourceStatus, $truthStatus, strtolower((string)($row['title'] ?? ''))));

		if ($category === 'transfer' || $type === 'rumor' || $type === 'transfer') {
			if (preg_match('/failed|rejected|cancel|abbruch|gescheitert|geplatzt|abgelehnt|dementiert/', $haystack)) $visual = 'transfer-failed';
			elseif ($type === 'transfer' || in_array($sourceStatus, array('official','completed','transfer_completed'), true)) $visual = 'transfer-confirmed';
			else $visual = 'transfer-rumor';
		} elseif ($type === 'column' || $category === 'column' || $category === 'columns') $visual = 'column';
		elseif ($type === 'analysis' || in_array($category, array('analysis','tactics','finance'), true)) $visual = 'analysis';
		elseif ($type === 'interview' || $category === 'interview') $visual = 'interview';
		elseif ($category === 'youth') $visual = 'youth';
		elseif ($category === 'matches') $visual = 'match-report';
		elseif (preg_match('/injur|verletz|comeback|rueckkehr|rückkehr/', $haystack)) $visual = 'injury';
		elseif ($category === 'trainer' || preg_match('/coach|trainer/', $haystack)) $visual = 'coach';
		elseif (preg_match('/champions|europa|conference|liga|pokal|competition|wettbewerb/', $haystack)) $visual = 'competition';
		elseif (in_array($category, array('club','clubs','verein','news'), true)) $visual = 'club-news';
		else $visual = 'highlights';

		$contextRoot = rtrim((string)$websoccer->getConfig('context_root'), '/');
		$visualSeed = abs((int)crc32((string)($row['id'] ?? 0).'|'.(string)($row['story_key'] ?? '').'|'.$visual));
		$exactCounts = array('transfer-rumor'=>18, 'transfer-confirmed'=>9, 'transfer-failed'=>9, 'column'=>20, 'analysis'=>32);
		$exactCount = (int)($exactCounts[$visual] ?? 0);
		$row['visual_category'] = $visual;
		if ($exactCount > 0) {
			$assetChoice = 1 + ($visualSeed % $exactCount);
			$row['visual_asset_source'] = 'exact';
			$row['visual_background_url'] = $contextRoot . '/img/media-library/exact/' . $visual . '/' . str_pad((string)$assetChoice, 2, '0', STR_PAD_LEFT) . '.webp';
			$row['visual_fallback_url'] = $contextRoot . '/img/media-library/exact/' . $visual . '/01.webp';
		} else {
			$assetChoice = 0;
			$row['visual_asset_source'] = 'none';
			$row['visual_background_url'] = '';
			$row['visual_fallback_url'] = '';
		}
		$customImage = trim((string)($row['image'] ?? ''));
		if ($customImage !== '') {
			if (preg_match('#^https?://#i', $customImage) || strpos($customImage, '//') === 0) $customImageUrl = $customImage;
			elseif (strpos($customImage, '/') === 0) $customImageUrl = $customImage;
			else $customImageUrl = $contextRoot . '/' . ltrim(str_replace('\\', '/', $customImage), '/');
			$row['visual_asset_source'] = 'custom';
			$row['visual_background_url'] = $customImageUrl;
			$row['visual_fallback_url'] = '';
		}
		$row['visual_asset_variant'] = $assetChoice;
		$row['visual_variant'] = ($assetChoice > 0 && $assetChoice % 2 === 0) ? 3 : 1;
		$dashboardBackground = 'analysis';
		if (strpos($visual, 'transfer-') === 0) $dashboardBackground = 'transfer';
		elseif ($visual === 'match-report') $dashboardBackground = 'match';
		elseif ($visual === 'interview' || $visual === 'column') $dashboardBackground = 'interview';
		$dashboardAsset = '/img/media-library/dashboard/' . $dashboardBackground . '.jpg';
		$fallbacks = array(
			'analysis'=>'/img/campus-center/training-2.webp',
			'interview'=>'/img/forum-stadium-bg.webp',
			'match'=>'/img/assets/stadium/asset_stadium_default_large_night.webp',
			'transfer'=>'/img/stadium-bg.webp'
		);
		$row['dashboard_background_url'] = $contextRoot . (is_file(dirname(__DIR__, 2) . $dashboardAsset) ? $dashboardAsset : $fallbacks[$dashboardBackground]);
		if ($row['visual_asset_source'] === 'exact' && !is_file(dirname(__DIR__, 2) . substr($row['visual_background_url'], strlen($contextRoot)))) {
			$row['visual_asset_source'] = 'none';
			$row['visual_background_url'] = '';
			$row['visual_fallback_url'] = '';
		}
		$row['visual_player'] = null;
		$row['visual_clubs'] = array();

		$playerId = (int)($row['subject_player_id'] ?? 0);
		if ($playerId < 1) $playerId = self::firstPositiveId($data, array('player_id','spieler_id','subject_player_id'));
		// Older/editorially created transfer articles sometimes only contain the
		// player's name in event_data. Resolve it as a fallback so their real
		// player portrait is available on the dashboard as well.
		if ($playerId < 1 && trim((string)($data['player'] ?? '')) !== '') {
			$playerName = self::e($db, trim((string)$data['player']));
			$lookup = @$db->connection->query("SELECT id FROM spieler WHERE (CONCAT(TRIM(vorname),' ',TRIM(nachname))='".$playerName."' OR kunstname='".$playerName."') ORDER BY (picture <> '') DESC,id DESC LIMIT 1");
			$lookupRow = $lookup ? $lookup->fetch_assoc() : null;
			if ($lookup) $lookup->free();
			$playerId = (int)($lookupRow['id'] ?? 0);
		}
		if ($playerId > 0) {
			if (!array_key_exists($playerId, self::$visualPlayerCache)) {
				$pr = @$db->connection->query("SELECT P.id,P.vorname,P.nachname,P.picture,P.verein_id FROM spieler P WHERE P.id=".$playerId." LIMIT 1");
				self::$visualPlayerCache[$playerId] = $pr ? $pr->fetch_assoc() : null;
				if ($pr) $pr->free();
			}
			$player = self::$visualPlayerCache[$playerId];
			if ($player) {
				$player['name'] = trim((string)$player['vorname'].' '.(string)$player['nachname']);
				$player['picture_url'] = trim((string)$player['picture']) !== '' ? $contextRoot.'/uploads/player/'.rawurlencode(basename((string)$player['picture'])) : '';
				$row['visual_player'] = $player;
			}
		}

		$clubIds = array();
		$sourceClub = self::firstPositiveId($data, array('source_club_id','seller_club_id','from_club_id','home_club_id','club_id'));
		$targetClub = self::firstPositiveId($data, array('target_club_id','buyer_club_id','to_club_id','guest_club_id'));
		$subjectClub = (int)($row['subject_club_id'] ?? 0);
		$articleClub = (int)($row['verein_id'] ?? 0);
		foreach (array($sourceClub, $targetClub, $subjectClub, $articleClub, (int)($row['visual_player']['verein_id'] ?? 0)) as $clubId) if ($clubId > 0 && !in_array($clubId, $clubIds, true)) $clubIds[] = $clubId;
		foreach (array_slice($clubIds, 0, 2) as $clubId) {
			if (!array_key_exists($clubId, self::$visualClubCache)) {
				$cr = @$db->connection->query("SELECT id,name,kurz,bild FROM verein WHERE id=".(int)$clubId." LIMIT 1");
				self::$visualClubCache[$clubId] = $cr ? $cr->fetch_assoc() : null;
				if ($cr) $cr->free();
			}
			$club = self::$visualClubCache[$clubId];
			if (!$club) continue;
			$club['logo_url'] = class_exists('LeagueNewsDataService') ? LeagueNewsDataService::getClubPictureUrl($websoccer, $club['bild'] ?? '') : '';
			$row['visual_clubs'][] = $club;
		}
		$row['visual_has_assets'] = !empty($row['visual_player']['picture_url']) || !empty($row['visual_clubs']);
		return $row;
	}

	private static function firstPositiveId(array $data, array $keys) {
		foreach ($keys as $key) if (isset($data[$key]) && (int)$data[$key] > 0) return (int)$data[$key];
		return 0;
	}
    public static function getPublicArticleSummary(DbConnection $db,int $id): ?array {
        $row = $db->queryRows('SELECT id,title,subtitle,published_at,category,article_type,event_data_json FROM '.self::T_ARTICLE.
            " WHERE id=".$id." AND status='published' AND published_at<=".time().' LIMIT 1')[0]??null;
        if (!$row || !self::articleIsPublic($db,$row)) return null;
        self::normalizeSeasonWording($row);
        return $row;
    }

	public static function getArticle(DbConnection $db,$id) {
		$r=@$db->connection->query('SELECT A.*,N.name AS newsroom_name,N.short_code,N.color,N.description AS newsroom_description,N.credibility AS newsroom_credibility,J.name AS journalist_name,J.picture AS journalist_picture,J.specialization AS journalist_specialization,J.experience AS journalist_experience,J.articles_total AS journalist_articles FROM `'.self::T_ARTICLE.'` A INNER JOIN `'.self::T_NEWSROOM.'` N ON N.id=A.newsroom_id INNER JOIN `'.self::T_JOURNALIST.'` J ON J.id=A.journalist_id WHERE A.id='.(int)$id.' LIMIT 1');$row=$r?$r->fetch_assoc():null;if($r)$r->free();if(!$row || !self::articleIsPublic($db, $row))return null;
		$row['event_data']=json_decode((string)($row['event_data_json']??''),true)?:array();$row['context_type']='';$row['context']=array();self::normalizeSeasonWording($row);
		if($row['category']==='transfer'&&!empty($row['event_data']['player'])){$pid=(int)($row['event_data']['player_id']??0);$where=$pid>0?'P.id='.$pid:"CONCAT(TRIM(P.vorname),' ',TRIM(P.nachname))='".self::e($db,$row['event_data']['player'])."'";$pr=@$db->connection->query("SELECT P.id,P.vorname,P.nachname,P.geburtstag,P.position_main,P.position_second,P.nation,P.picture,P.marktwert,P.vertrag_spiele,P.verein_id,V.name club_name,V.bild club_picture FROM spieler P LEFT JOIN verein V ON V.id=P.verein_id WHERE ".$where." ORDER BY P.id DESC LIMIT 1");$p=$pr?$pr->fetch_assoc():null;if($pr)$pr->free();if($p){$p['age']=0;$birthTs=strtotime((string)$p['geburtstag']);if($birthTs>0)$p['age']=max(0,(int)date('Y')-(int)date('Y',$birthTs)-((int)date('md')<(int)date('md',$birthTs)?1:0));$row['context_type']='player';$row['context']=$p;}}
		elseif($row['category']==='youth'&&!empty($row['event_data'])){$row['context_type']='academy';$row['context']=$row['event_data'];}
		elseif($row['category']==='matches'&&!empty($row['event_data'])){$row['context_type']='match';$row['context']=$row['event_data'];}
		elseif(!empty($row['verein_id'])){$cr=@$db->connection->query("SELECT id,name,bild AS picture FROM verein WHERE id=".(int)$row['verein_id']." LIMIT 1");$c=$cr?$cr->fetch_assoc():null;if($cr)$cr->free();if($c){$row['context_type']='club';$row['context']=$c;}}
		@$db->connection->query('UPDATE `'.self::T_ARTICLE.'` SET views=views+1 WHERE id='.(int)$id);return $row;
	}
	public static function getRelatedArticles(DbConnection $db,array $article,$limit=5){$category=self::e($db,$article['category']??'');$story=self::e($db,$article['story_key']??'');$sql="SELECT A.*,N.name newsroom_name,N.short_code,N.color,J.name journalist_name FROM `".self::T_ARTICLE."` A INNER JOIN `".self::T_NEWSROOM."` N ON N.id=A.newsroom_id INNER JOIN `".self::T_JOURNALIST."` J ON J.id=A.journalist_id WHERE A.status='published' AND A.published_at<=".time()." AND A.id<>".(int)$article['id']." ORDER BY (A.story_key<>'' AND A.story_key='".$story."') DESC,(A.category='".$category."') DESC,(A.journalist_id=".(int)$article['journalist_id'].") DESC,(A.newsroom_id=".(int)$article['newsroom_id'].") DESC,A.published_at DESC LIMIT ".max(1,(int)$limit);return array_values(array_filter(self::rows(@$db->connection->query($sql)), function($row) use ($db) { return self::articleIsPublic($db, $row); }));}
	public static function getNewsroom(DbConnection $db,$id) { $r=@$db->connection->query('SELECT * FROM `'.self::T_NEWSROOM.'` WHERE id='.(int)$id.' LIMIT 1');$row=$r?$r->fetch_assoc():null;if($r)$r->free();return $row; }
	public static function getJournalist(DbConnection $db,$id) { $r=@$db->connection->query('SELECT J.*,N.name AS newsroom_name,N.short_code,N.color FROM `'.self::T_JOURNALIST.'` J INNER JOIN `'.self::T_NEWSROOM.'` N ON N.id=J.newsroom_id WHERE J.id='.(int)$id.' LIMIT 1');$row=$r?$r->fetch_assoc():null;if($r)$r->free();return $row; }
	public static function getTicker(DbConnection $db, $limit = 20) {
		$now = time();
		$rows = self::rows($db->connection->query("SELECT T.id,T.article_id,T.event_time,T.text,T.importance,A.truth_status,A.probability,A.verein_id,A.category,A.event_data_json,A.article_type
			FROM " . self::T_TICKER . " T JOIN " . self::T_ARTICLE . " A ON A.id=T.article_id
			WHERE A.status='published' AND A.published_at<=$now AND T.event_time<=$now
			AND A.category='transfer' AND T.status='live'
			ORDER BY T.event_time DESC,T.id DESC LIMIT " . max(1, (int)$limit)));
		return self::filterPublic($db, $rows);
	}
	public static function getTopTopics(DbConnection $db, $limit = 5) {
		$now = time();
		$rows = self::rows($db->connection->query("SELECT id,title,views,verein_id,category,article_type,event_data_json
			FROM " . self::T_ARTICLE . " WHERE status='published' AND published_at<=$now AND views>0
			ORDER BY views DESC,published_at DESC,id DESC LIMIT " . max(1, (int)$limit)));
		return self::filterPublic($db, $rows);
	}

	public static function getPublishedStory(DbConnection $db, string $key): array {
		if ($key === '') return array();
		$key = self::e($db, $key);
		$now = time();
		$rows = self::rows($db->connection->query("SELECT id,title,story_phase,published_at,category,article_type,event_data_json FROM " . self::T_ARTICLE . "
			WHERE story_key='$key' AND category='transfer' AND status='published' AND published_at<=$now
			ORDER BY published_at DESC,id DESC LIMIT 25"));
		return self::filterPublic($db, $rows);
	}

	private static function filterPublic(DbConnection $db, array $rows): array {
		return array_values(array_filter($rows, static function ($row) use ($db) {
			return self::articleIsPublic($db, $row);
		}));
	}

	public static function rankHeadlines(array $articles): array {
		// The latest published state represents each continuing story.
		usort($articles, static function ($a, $b) {
			return ((int)$b['published_at'] <=> (int)$a['published_at']) ?: ((int)$b['id'] <=> (int)$a['id']);
		});
		$stories = array();
		$articles = array_values(array_filter($articles, static function ($article) use (&$stories) {
			$key = (string)($article['story_key'] ?? '');
			if ($key === '') return true;
			if (isset($stories[$key])) return false;
			$stories[$key] = true;
			return true;
		}));
		usort($articles, static function ($a, $b) {
			return (intdiv((int)$b['published_at'],86400) <=> intdiv((int)$a['published_at'],86400))
				?: ((int)($b['news_score'] ?? 0) <=> (int)($a['news_score'] ?? 0))
				?: ((int)$b['published_at'] <=> (int)$a['published_at'])
				?: ((int)$b['id'] <=> (int)$a['id']);
		});
		return $articles;
	}
}
?>
