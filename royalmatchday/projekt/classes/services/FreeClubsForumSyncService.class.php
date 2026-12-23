<?php
/**
 * Maintains the live free-clubs topic and publishes a separate official reply
 * for every club that changes from unassigned to manager-led.
 */
class FreeClubsForumSyncService {
	const BOARD_ID = 34;
	const TABLE = 'free_clubs_forum_sync';
	const OWNERSHIP_TABLE = 'free_clubs_forum_ownership';
	const VACANCY_TABLE = 'free_clubs_forum_vacancy';

	public static function sync(DbConnection $db, $force = false, $detectChanges = true) {
		if (!class_exists('WoltLabForumBridgeService') || !WoltLabForumBridgeService::isConfigured()) return false;
		self::schema($db);
		if (!self::ready($db)) return false;

		// This detects raw changes made in the admin interface as well. The first
		// run after migration only establishes the baseline and remains silent.
		if ($detectChanges) self::detectManualTakeovers($db);

		$clubs = self::clubs($db);
		$title = 'Freie Vereine (' . count($clubs) . ')';
		$message = self::html($clubs);
		$hash = hash('sha256', $title . "\n" . $message);
		$q = $db->connection->query("SELECT thread_id,payload_hash FROM `" . self::TABLE . "` WHERE sync_key='main'");
		$state = $q ? $q->fetch_assoc() : null;
		if ($q) $q->free();
		if (!$force && $state && (string) $state['payload_hash'] === $hash) return true;
		$r = WoltLabForumBridgeService::publishSquadThread(array(
			'boardId' => self::BOARD_ID,
			'threadId' => (int) ($state['thread_id'] ?? 0),
			'overwrite' => (int) ($state['thread_id'] ?? 0) > 0,
			'title' => $title,
			'message' => $message,
		));
		if (empty($r['ok'])) return false;
		$id = (int) ($r['threadId'] ?? ($state['thread_id'] ?? 0));
		if ($id < 1) return false;
		$db->connection->query("REPLACE INTO `" . self::TABLE . "` (sync_key,thread_id,payload_hash,updated_at) VALUES ('main'," . $id . ",'" . $db->connection->real_escape_string($hash) . "'," . time() . ")");
		return true;
	}

	/** Called by the domain event after a manager has successfully taken a club. */
	public static function notifyTakeover(DbConnection $db, $clubId, $userId, $source = '') {
		if (!class_exists('WoltLabForumBridgeService') || !WoltLabForumBridgeService::isConfigured()) return false;
		$clubId = (int) $clubId;
		$userId = (int) $userId;
		if ($clubId < 1 || $userId < 1) return false;
		self::schema($db);
		if (!self::ready($db)) return false;
		$old = self::ownerRow($db, $clubId);
		// A replayed outbox event must never create a second forum post.
		if ($old && (int) $old['manager_user_id'] === $userId) return true;
		$context = self::takeoverContext($db, $clubId, $userId);
		if (!$context) return false;
		$published = self::publishTakeover($db, $context, self::sourceLabel($source));
		if ($published) self::saveOwner($db, $clubId, $userId);
		return $published;
	}

	/**
	 * Announces a newly vacant club as a reply below the permanent overview.
	 * The former manager id is part of the deduplication key, so a later
	 * departure from the same club is announced again, but retries are silent.
	 */
	public static function notifyVacancy(DbConnection $db, $clubId, $formerUserId, $reason = 'dismissal') {
		if (!class_exists('WoltLabForumBridgeService') || !WoltLabForumBridgeService::isConfigured()) return false;
		$clubId = (int) $clubId;
		$formerUserId = (int) $formerUserId;
		if ($clubId < 1) return false;
		self::schema($db);
		if (!self::ready($db) || !self::tableExists($db, self::VACANCY_TABLE)) return false;
		$old = self::vacancyRow($db, $clubId);
		if ($old && (int) $old['former_user_id'] === $formerUserId) return true;
		// The overview must exist before a reply can be added to it.
		if (!self::sync($db, false, false)) return false;
		$context = self::vacancyContext($db, $clubId);
		if (!$context) return false;
		$q = $db->connection->query("SELECT thread_id FROM `" . self::TABLE . "` WHERE sync_key='main'");
		$state = $q ? $q->fetch_assoc() : null;
		if ($q) $q->free();
		$threadId = (int) ($state['thread_id'] ?? 0);
		if ($threadId < 1) return false;
		$result = WoltLabForumBridgeService::replyToThread($threadId, self::vacancyCard($context, $reason));
		if (empty($result['ok'])) {
			error_log('Free clubs forum vacancy post failed for club #' . $clubId . ': ' . (string) ($result['error'] ?? 'unknown bridge error'));
			return false;
		}
		$db->connection->query('REPLACE INTO `' . self::VACANCY_TABLE . '` (club_id,former_user_id,published_at) VALUES (' . $clubId . ',' . $formerUserId . ',' . getNowAsTimestamp() . ')');
		return true;
	}

	/** Publishes the real takeover layout as a marked test reply without changing any club data. */
	public static function publishTest(DbConnection $db) {
		if (!class_exists('WoltLabForumBridgeService') || !WoltLabForumBridgeService::isConfigured()) return false;
		self::schema($db);
		if (!self::ready($db)) return false;
		// Ensure that the permanent overview topic exists before adding its test reply.
		self::sync($db, true);
		$sql = "SELECT V.id,V.user_id FROM verein V INNER JOIN user U ON U.id=V.user_id INNER JOIN liga L ON L.id=V.liga_id WHERE V.status=1 AND V.nationalteam!='1' AND COALESCE(V.is_reserve,0)!=1 AND V.interimmanager!='1' AND V.user_id>0 AND " . LeagueVisibilityService::publicLeagueWhere('L') . ' ORDER BY V.id LIMIT 1';
		$q = @$db->connection->query($sql);
		$row = $q ? $q->fetch_assoc() : null;
		if ($q) $q->free();
		if (!$row) return false;
		$context = self::takeoverContext($db, (int) $row['id'], (int) $row['user_id']);
		return $context ? self::publishTakeover($db, $context, 'TEST – keine Vereinszuordnung verändert', true) : false;
	}

	public static function schema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return;
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (sync_key varchar(32) NOT NULL,thread_id int NOT NULL DEFAULT 0,payload_hash char(64) NOT NULL DEFAULT '',updated_at int NOT NULL DEFAULT 0,PRIMARY KEY(sync_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::OWNERSHIP_TABLE . "` (club_id int unsigned NOT NULL,manager_user_id int unsigned NOT NULL DEFAULT 0,updated_at int unsigned NOT NULL DEFAULT 0,PRIMARY KEY(club_id),KEY idx_manager_user(manager_user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::VACANCY_TABLE . "` (club_id int unsigned NOT NULL,former_user_id int unsigned NOT NULL DEFAULT 0,published_at int unsigned NOT NULL DEFAULT 0,PRIMARY KEY(club_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8");
	}

	private static function ready(DbConnection $db) {
		return self::tableExists($db, self::TABLE) && self::tableExists($db, self::OWNERSHIP_TABLE);
	}

	private static function detectManualTakeovers(DbConnection $db) {
		$current = self::managedClubs($db);
		$q = $db->connection->query('SELECT club_id,manager_user_id FROM `' . self::OWNERSHIP_TABLE . '`');
		$old = array();
		if ($q) { while ($r = $q->fetch_assoc()) $old[(int) $r['club_id']] = (int) $r['manager_user_id']; $q->free(); }
		if (!count($old)) { foreach ($current as $clubId => $userId) self::saveOwner($db, $clubId, $userId); return; }
		foreach ($current as $clubId => $userId) {
			if (!array_key_exists($clubId, $old)) { self::saveOwner($db, $clubId, $userId); continue; }
			if ($old[$clubId] > 0 && $userId < 1) {
				// Covers legacy/admin SQL paths which released a club without
				// emitting the dedicated vacancy event.
				if (self::notifyVacancy($db, $clubId, $old[$clubId], 'dismissal')) self::saveOwner($db, $clubId, 0);
				continue;
			}
			if ($old[$clubId] < 1 && $userId > 0) {
				$context = self::takeoverContext($db, $clubId, $userId);
				if ($context && self::publishTakeover($db, $context, 'Vom Vorstand zugeteilt')) self::saveOwner($db, $clubId, $userId);
				continue;
			}
			if ($old[$clubId] !== $userId) self::saveOwner($db, $clubId, $userId);
		}
	}

	private static function managedClubs(DbConnection $db) {
		LeagueVisibilityService::ensureSchema($db);
		$sql = "SELECT V.id,CASE WHEN V.interimmanager='1' OR V.user_id IS NULL THEN 0 ELSE V.user_id END AS manager_user_id FROM verein V INNER JOIN liga L ON L.id=V.liga_id WHERE V.status=1 AND V.nationalteam!='1' AND COALESCE(V.is_reserve,0)!=1 AND " . LeagueVisibilityService::publicLeagueWhere('L');
		$q = @$db->connection->query($sql); $out = array();
		if ($q) { while ($r = $q->fetch_assoc()) $out[(int) $r['id']] = (int) $r['manager_user_id']; $q->free(); }
		return $out;
	}

	private static function ownerRow(DbConnection $db, $clubId) {
		$q = $db->connection->query('SELECT club_id,manager_user_id FROM `' . self::OWNERSHIP_TABLE . '` WHERE club_id=' . (int) $clubId);
		$row = $q ? $q->fetch_assoc() : null; if ($q) $q->free(); return $row;
	}
	private static function vacancyRow(DbConnection $db, $clubId) {
		$q = $db->connection->query('SELECT club_id,former_user_id FROM `' . self::VACANCY_TABLE . '` WHERE club_id=' . (int) $clubId);
		$row = $q ? $q->fetch_assoc() : null; if ($q) $q->free(); return $row;
	}
	private static function saveOwner(DbConnection $db, $clubId, $userId) {
		$db->connection->query('REPLACE INTO `' . self::OWNERSHIP_TABLE . '` (club_id,manager_user_id,updated_at) VALUES (' . (int) $clubId . ',' . (int) $userId . ',' . getNowAsTimestamp() . ')');
	}

	private static function sourceLabel($source) {
		$source = (string) $source;
		if ($source === 'application_accepted') return 'Bewerbung angenommen';
		if ($source === 'direct_primary_takeover' || $source === 'direct_takeover') return 'Verein selbst übernommen';
		return 'Vom Vorstand zugeteilt';
	}

	private static function takeoverContext(DbConnection $db, $clubId, $userId) {
		$sql = 'SELECT V.id AS club_id,V.name AS club_name,V.bild AS club_logo,V.liga_id,V.sa_spiele,V.sa_punkte,V.sa_tore,V.sa_gegentore,V.sa_siege,L.name AS league_name,L.land AS country,U.id AS manager_user_id,U.nick AS manager_name,COALESCE(SUM(CASE WHEN P.status=1 THEN P.marktwert ELSE 0 END),0) AS squad_marketvalue FROM verein V INNER JOIN user U ON U.id=' . (int) $userId . ' LEFT JOIN liga L ON L.id=V.liga_id LEFT JOIN spieler P ON P.verein_id=V.id WHERE V.id=' . (int) $clubId . " AND V.status=1 AND V.nationalteam!='1' GROUP BY V.id,V.name,V.bild,V.liga_id,V.sa_spiele,V.sa_punkte,V.sa_tore,V.sa_gegentore,V.sa_siege,L.name,L.land,U.id,U.nick";
		$q = @$db->connection->query($sql); $row = $q ? $q->fetch_assoc() : null; if ($q) $q->free();
		if (!$row) return null;
		$row['rank'] = self::rank($db, $row); return $row;
	}

	private static function vacancyContext(DbConnection $db, $clubId) {
		$sql = 'SELECT V.id AS club_id,V.name AS club_name,V.bild AS club_logo,V.liga_id,V.sa_spiele,V.sa_punkte,V.sa_tore,V.sa_gegentore,V.sa_siege,L.name AS league_name,L.land AS country,COALESCE(SUM(CASE WHEN P.status=1 THEN P.marktwert ELSE 0 END),0) AS squad_marketvalue FROM verein V LEFT JOIN liga L ON L.id=V.liga_id LEFT JOIN spieler P ON P.verein_id=V.id WHERE V.id=' . (int) $clubId . " AND V.status=1 AND V.nationalteam!='1' GROUP BY V.id,V.name,V.bild,V.liga_id,V.sa_spiele,V.sa_punkte,V.sa_tore,V.sa_gegentore,V.sa_siege,L.name,L.land";
		$q = @$db->connection->query($sql); $row = $q ? $q->fetch_assoc() : null; if ($q) $q->free();
		if (!$row) return null;
		$row['rank'] = self::rank($db, $row); return $row;
	}

	private static function publishTakeover(DbConnection $db, array $context, $sourceLabel, $isTest = false) {
		$q = $db->connection->query("SELECT thread_id FROM `" . self::TABLE . "` WHERE sync_key='main'");
		$state = $q ? $q->fetch_assoc() : null; if ($q) $q->free();
		$threadId = (int) ($state['thread_id'] ?? 0);
		if ($threadId < 1) return false;
		$result = WoltLabForumBridgeService::replyToThread($threadId, self::takeoverCard($context, $sourceLabel, $isTest));
		return !empty($result['ok']);
	}

	private static function takeoverCard(array $c, $sourceLabel, $isTest = false) {
		$logo = self::img('club', $c['club_logo'] ?? '', 86);
		if ($logo === '') $logo = '<span style="display:inline-block;width:86px;height:86px;line-height:86px;text-align:center;border:1px solid #cda93e;border-radius:50%;font-size:34px">⚽</span>';
		$clubUrl = 'https://websoccer.football-to-glory.de/?page=team&id=' . (int) $c['club_id'];
		$managerUrl = 'https://websoccer.football-to-glory.de/?page=user&id=' . (int) ($c['manager_user_id'] ?? 0);
		return '<div style="max-width:820px;margin:10px auto;font-family:Segoe UI,Roboto,Arial,sans-serif;background:#fff;border:2px solid #d3af3f;border-radius:8px;overflow:hidden;color:#17243a">'
			. '<div style="background:#d4af37;padding:16px 24px;font-size:21px;font-weight:800;letter-spacing:.8px">👥 ' . ($isTest ? 'TEST – ' : '') . 'VEREINSÜBERNAHME</div>'
			. '<div style="padding:20px 26px">'
			. '<div style="display:flex;align-items:center;gap:18px">' . $logo . '<div style="flex:1"><div style="font-size:23px;font-weight:800">' . self::e($c['club_name']) . '</div><div style="margin-top:6px">' . self::e($c['league_name'] ?: '—') . ($c['country'] !== '' ? ' · ' . self::e($c['country']) : '') . '</div><div style="margin-top:10px;font-size:16px">Herzlich willkommen im Verein und viel Erfolg bei der neuen Aufgabe!</div></div></div>'
			. '<div style="border-top:2px solid #547fb2;margin:18px 0 14px"></div>'
			. '<div style="display:flex;gap:16px;flex-wrap:wrap"><div style="flex:1;min-width:250px;border:1px solid #d8e0ea;border-radius:6px;background:#f8fafc"><div style="padding:10px 14px;font-weight:800;border-bottom:1px solid #d8e0ea">🏛️ VEREINSDATEN</div><div style="padding:12px 14px;line-height:1.9">Liga: <strong>' . self::e($c['league_name'] ?: '—') . '</strong><br>Tabellenplatz bei Übernahme: <strong>' . self::e($c['rank']) . '</strong><br>Kader-Marktwert: <strong>' . self::money($c['squad_marketvalue']) . '</strong></div></div>'
			. '<div style="flex:1;min-width:250px;border:1px solid #d8e0ea;border-radius:6px;background:#f8fafc"><div style="padding:10px 14px;font-weight:800;border-bottom:1px solid #d8e0ea">👤 MANAGER</div><div style="padding:12px 14px;line-height:1.9"><strong style="font-size:18px">' . self::e($c['manager_name'] ?: 'Manager') . '</strong><br><a href="' . self::e($managerUrl) . '">Managerprofil ansehen →</a><br>Art der Übernahme: <strong>' . self::e($sourceLabel) . '</strong><br>Übernommen am: <strong>' . date('d.m.Y · H:i') . ' Uhr</strong></div></div></div>'
			. '<div style="margin-top:16px"><a href="' . self::e($clubUrl) . '">Vereinsprofil ansehen →</a></div>' . ($isTest ? '<div style="margin-top:12px;font-size:12px;color:#526579">TEST mit vorhandenen WebSoccer-Daten – es wurde kein Verein übernommen oder verändert.</div>' : '') . '</div></div>';
	}

	private static function vacancyCard(array $c, $reason) {
		$logo = self::img('club', $c['club_logo'] ?? '', 86);
		if ($logo === '') $logo = '<span style="display:inline-block;width:86px;height:86px;line-height:86px;text-align:center;border:1px solid #cda93e;border-radius:50%;font-size:34px">⚽</span>';
		$clubUrl = 'https://websoccer.football-to-glory.de/?page=team&id=' . (int) $c['club_id'];
		$freeUrl = 'https://websoccer.football-to-glory.de/?page=freeclubs';
		$reasonText = $reason === 'resignation' ? 'Der bisherige Manager ist zurückgetreten.' : 'Der bisherige Manager wurde von seinen Aufgaben entbunden.';
		return '<div style="max-width:820px;margin:10px auto;font-family:Segoe UI,Roboto,Arial,sans-serif;background:#fff;border:2px solid #d3af3f;border-radius:8px;overflow:hidden;color:#17243a">'
			. '<div style="background:#d4af37;padding:16px 24px;font-size:21px;font-weight:800;letter-spacing:.8px">🟢 VEREIN WIEDER FREI</div>'
			. '<div style="padding:20px 26px"><div style="display:flex;align-items:center;gap:18px">' . $logo . '<div style="flex:1"><div style="font-size:23px;font-weight:800">' . self::e($c['club_name']) . '</div><div style="margin-top:6px">' . self::e($c['league_name'] ?: '—') . ($c['country'] !== '' ? ' · ' . self::e($c['country']) : '') . '</div><div style="margin-top:10px;font-size:16px">Dieser Verein ist ab sofort wieder für eine Übernahme verfügbar.</div></div></div>'
			. '<div style="border-top:2px solid #547fb2;margin:18px 0 14px"></div><div style="line-height:1.8">' . self::e($reasonText) . '<br>Tabellenplatz: <strong>' . self::e($c['rank']) . '</strong> · Kader-Marktwert: <strong>' . self::money($c['squad_marketvalue']) . '</strong></div>'
			. '<div style="margin-top:16px"><a href="' . self::e($clubUrl) . '">Vereinsprofil ansehen →</a> · <a href="' . self::e($freeUrl) . '">Zu den freien Vereinen →</a></div></div></div>';
	}

	private static function clubs(DbConnection $db) {
		LeagueVisibilityService::ensureSchema($db); ClubTakeoverApplicationService::ensureSchema($db);
		$sql = "SELECT V.id team_id,V.name team_name,V.bild club_picture,V.liga_id league_id,V.sa_spiele,V.sa_punkte,V.sa_tore,V.sa_gegentore,V.sa_siege,L.name league_name,L.land league_country,L.logo league_logo,COALESCE(SUM(CASE WHEN P.status=1 THEN P.marktwert ELSE 0 END),0) squad_marketvalue FROM verein V INNER JOIN liga L ON L.id=V.liga_id LEFT JOIN spieler P ON P.verein_id=V.id WHERE V.status=1 AND V.nationalteam!='1' AND COALESCE(V.is_reserve,0)!=1 AND (V.user_id=0 OR V.user_id IS NULL OR V.interimmanager='1') AND " . LeagueVisibilityService::publicLeagueWhere('L') . " GROUP BY V.id,V.name,V.bild,V.liga_id,V.sa_spiele,V.sa_punkte,V.sa_tore,V.sa_gegentore,V.sa_siege,L.name,L.land,L.logo ORDER BY L.land,L.name,V.name";
		$r = $db->connection->query($sql); $out = array();
		while ($r && ($c = $r->fetch_assoc())) { $a = ClubTakeoverApplicationService::getAvailability($db, $c, (int) $c['squad_marketvalue'], 0); if (!empty($a['is_locked'])) continue; $c['availability'] = $a; $c['rank'] = self::rank($db, $c); $out[] = $c; }
		if ($r) $r->free(); return $out;
	}
	private static function rank(DbConnection $db, $c) { if ((int) $c['sa_spiele'] < 1) return '–'; $l=(int)$c['liga_id'];$id=(int)($c['team_id']??$c['club_id']);$p=(int)$c['sa_punkte'];$d=(int)$c['sa_tore']-(int)$c['sa_gegentore'];$w=(int)$c['sa_siege'];$g=(int)$c['sa_tore'];$where="liga_id=$l AND status=1 AND nationalteam!='1' AND (sa_punkte>$p OR (sa_punkte=$p AND (sa_tore-sa_gegentore)>$d) OR (sa_punkte=$p AND (sa_tore-sa_gegentore)=$d AND sa_siege>$w) OR (sa_punkte=$p AND (sa_tore-sa_gegentore)=$d AND sa_siege=$w AND sa_tore>$g) OR (sa_punkte=$p AND (sa_tore-sa_gegentore)=$d AND sa_siege=$w AND sa_tore=$g AND id<$id))";$r=$db->connection->query("SELECT COUNT(*) c FROM verein WHERE $where");$x=$r?$r->fetch_assoc():array('c'=>0);if($r)$r->free();return ((int)$x['c']+1).'. Platz'; }
	private static function html($clubs) { $o='<div style="max-width:980px;margin:12px auto;font-family:Arial,sans-serif;color:#17243a"><div style="background:#d4b447;padding:16px 20px;border:2px solid #b79322;border-radius:8px 8px 0 0"><strong style="font-size:22px">⚽ FREIE VEREINE</strong><br>Aktuell verfügbare Vereine aus aktiven Ligen. Die Übersicht wird automatisch mit WebSoccer synchronisiert.</div>';if(!$clubs)$o.='<div style="padding:22px;border:1px solid #9bb0c8;background:#fff;text-align:center">Derzeit sind keine Vereine aus aktiven Ligen verfügbar.</div>';$groups=array();foreach($clubs as $c)$groups[$c['league_country'].'|'.$c['league_name']][]=$c;foreach($groups as $items){$f=$items[0];$o.='<div style="margin-top:16px;border:2px solid #cba733;border-radius:8px;overflow:hidden;background:#fff"><div style="padding:10px 14px;background:#d4b447;color:#17243a"><strong>'.self::img('league',$f['league_logo'],34).' '.self::e($f['league_name']).'</strong><span style="float:right">'.count($items).' Verein(e) verfügbar</span></div>';foreach($items as $c)$o.=self::card($c);$o.='</div>';}$o.='<div style="margin-top:14px;font-size:12px;color:#526579">Letzte Aktualisierung: '.date('d.m.Y – H:i').' Uhr · Automatisch mit Football-To-Glory WebSoccer synchronisiert.</div></div>';return $o; }
	private static function card($c) { $direct=!empty($c['availability']['is_direct']);$s=$direct?'🟢 FREIER VEREIN':'🟡 BEWERBUNG';$n=$direct?'Direkte Übernahme möglich':'Bewerbung erforderlich';$profile='https://websoccer.football-to-glory.de/?page=team&id='.(int)$c['team_id'];return '<div style="padding:13px 16px;border-top:1px solid #cbd5e1;background:#fff;overflow:hidden">'.self::img('club',$c['club_picture'],54).'<div style="display:inline-block;vertical-align:top;margin-left:12px;min-width:290px"><strong style="font-size:18px">'.self::e($c['team_name']).'</strong><br>Tabellenplatz: <strong>'.self::e($c['rank']).'</strong> · Kader-Marktwert: <strong>'.self::money($c['squad_marketvalue']).'</strong></div><div style="float:right;text-align:right"><strong>'.$s.'</strong><br>'.$n.'<br><a href="'.$profile.'">Vereinsprofil ansehen →</a>'.(!$direct?' · <a href="https://websoccer.football-to-glory.de/?page=freeclubs">Jetzt bewerben →</a>':'').'</div></div>'; }
	private static function img($t,$f,$s) { $u=WoltLabForumBridgeService::getForumMediaUrl($t,$f);return $u?'<img src="'.self::e($u).'" alt="" width="'.$s.'" height="'.$s.'" style="width:'.$s.'px;height:'.$s.'px;object-fit:contain;vertical-align:middle">':''; }
	private static function e($v) { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
	private static function money($v) { $v=(int)$v;return $v?number_format($v,0,',','.').' €':'derzeit nicht verfügbar'; }
	private static function tableExists(DbConnection $db, $table) { $table=preg_replace('/[^a-zA-Z0-9_]/','',(string)$table);$q=@$db->connection->query("SHOW TABLES LIKE '".$db->connection->real_escape_string($table)."'");$ok=$q&&$q->num_rows>0;if($q)$q->free();return $ok; }
}
?>
