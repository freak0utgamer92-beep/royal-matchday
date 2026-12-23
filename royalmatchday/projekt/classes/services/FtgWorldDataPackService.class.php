<?php

/**
 * Installs the supplied FTG competition master data and connects packaged assets.
 *
 * Important: this service never writes to `verein`. Promotion/relegation values
 * configure future season processing only; running clubs stay in their leagues.
 */
class FtgWorldDataPackService {
	public static function synchronize(DbConnection $db) {
		self::synchronizeLeagues($db);
		self::synchronizeFederations($db);
		self::synchronizeCompetitionLogos($db);
		self::synchronizeCupLogos($db);
		self::synchronizeHallOfFameAwards($db);
	}

	private static function leagues() {
		return array(
			array('Bundesliga','BL','Deutschland',1,'active',94,91,96,93,88,18,42,180,null,0,'2. Bundesliga',3,1,'ftg_bundesliga.png',array('1. Bundesliga')),
			array('2. Bundesliga','2BL','Deutschland',2,'active',87,83,90,86,75,15,32,130,'Bundesliga',3,'3. Liga',3,1,'ftg_2_bundesliga.webp',array()),
			array('3. Liga','3L','Deutschland',3,'background',76,70,80,74,58,12,25,90,'2. Bundesliga',3,null,0,0,'',array()),
			array('Premier League','PL','England',1,'active',95,96,96,97,94,28,58,250,null,0,'Championship',3,1,'ftg_premier_league.png',array()),
			array('Championship','EFLCH','England',2,'background',82,80,85,83,68,20,40,160,'Premier League',3,null,0,0,'',array('EFL Championship')),
			array('La Liga','LAL','Spanien',1,'active',88,86,91,89,86,22,48,210,null,0,'Segunda División',3,1,'ftg_la_liga.png',array('Primera División')),
			array('Segunda División','SEG','Spanien',2,'background',72,69,76,73,58,15,31,120,'La Liga',3,null,0,0,'',array('LaLiga 2','Segunda Division')),
			array('Ligue 1','L1','Frankreich',1,'active',85,82,88,85,80,19,39,175,null,0,'Ligue 2',3,1,'ftg_ligue_1.png',array()),
			array('Ligue 2','L2','Frankreich',2,'background',68,65,72,69,52,13,27,105,'Ligue 1',3,null,0,0,'',array()),
			array('Serie A','SA','Italien',1,'active',87,84,90,87,83,21,44,190,null,0,'Serie B',3,1,'ftg_serie_a.png',array()),
			array('Serie B','SB','Italien',2,'background',70,67,74,71,55,14,29,115,'Serie A',3,null,0,0,'',array()),
			array('Süper Lig','SL','Türkei',1,'background',84,80,87,83,74,14,30,125,null,0,'1. Lig',3,0,'ftg_super_lig.png',array('Super Lig')),
			array('1. Lig','T1L','Türkei',2,'background',64,60,68,64,45,9,20,80,'Süper Lig',3,null,0,0,'',array()),
			array('Eredivisie','ERE','Niederlande',1,'active',90,88,92,90,79,17,35,150,null,0,null,0,1,'',array()),
			array('Liga Portugal','LP','Portugal',1,'background',77,73,81,77,68,15,32,140,null,0,null,0,0,'ftg_liga_portugal.png',array('Liga Portugal Betclic','Primeira Liga'))
		);
	}

	private static function synchronizeLeagues(DbConnection $db) {
		if (class_exists('LeagueDataService')) LeagueDataService::ensureLeagueStructureColumns($db, 'liga');
		$ids = array();
		foreach (self::leagues() as $l) {
			$id = self::findLeagueId($db, $l[0], $l[1], $l[2], $l[19]);
			$logoSql = $l[18] !== '' ? ",`logo`='" . self::esc($db, $l[18]) . "'" : '';
			$values = "`name`='" . self::esc($db, $l[0]) . "',`kurz`='" . self::esc($db, $l[1]) . "',`land`='" . self::esc($db, $l[2]) . "',"
				. "`founded_year`=2026,`visibility_mode`='" . self::esc($db, $l[4]) . "',`league_level`=" . (int) $l[3] . ",`simulation_depth`='full',"
				. "`p_steh`=" . (int) $l[5] . ",`p_sitz`=" . (int) $l[6] . ",`p_haupt_steh`=" . (int) $l[7] . ",`p_haupt_sitz`=" . (int) $l[8] . ",`p_vip`=" . (int) $l[9] . ","
				. "`preis_steh`=" . (int) $l[10] . ",`preis_sitz`=" . (int) $l[11] . ",`preis_vip`=" . (int) $l[12] . ",`league_leader_user_id`=NULL,"
				. "`national_cup_eligible`=1,`international_eligible`=1,`public_transfer_access`=" . (int) $l[17] . $logoSql;
			if ($id > 0) {
				if (!$db->connection->query("UPDATE `liga` SET " . $values . " WHERE `id`=" . $id)) self::fail($db, 'Liga konnte nicht aktualisiert werden');
			} else {
				if (!$db->connection->query("INSERT INTO `liga` SET " . $values)) self::fail($db, 'Liga konnte nicht angelegt werden');
				$id = (int) $db->connection->insert_id;
			}
			$ids[self::key($l[0])] = $id;
		}
		foreach (self::leagues() as $l) {
			$id = $ids[self::key($l[0])];
			$promote = $l[13] !== null && isset($ids[self::key($l[13])]) ? (int) $ids[self::key($l[13])] : 0;
			$relegate = $l[15] !== null && isset($ids[self::key($l[15])]) ? (int) $ids[self::key($l[15])] : 0;
			$sql = "UPDATE `liga` SET `promote_target_league_id`=" . ($promote ? $promote : 'NULL') . ",`promote_count`=" . (int) $l[14]
				. ",`relegate_target_league_id`=" . ($relegate ? $relegate : 'NULL') . ",`relegate_count`=" . (int) $l[16] . " WHERE `id`=" . $id;
			if (!$db->connection->query($sql)) self::fail($db, 'Liga-Verknüpfungen konnten nicht gespeichert werden');
		}
	}

	private static function findLeagueId(DbConnection $db, $name, $short, $country, array $aliases) {
		$names = array_merge(array($name), $aliases);
		$quoted = array();
		foreach ($names as $value) $quoted[] = "'" . self::esc($db, self::key($value)) . "'";
		$sql = "SELECT `id` FROM `liga` WHERE LOWER(TRIM(`kurz`))='" . self::esc($db, self::key($short)) . "' OR "
			. "(LOWER(TRIM(`land`))='" . self::esc($db, self::key($country)) . "' AND LOWER(TRIM(`name`)) IN (" . implode(',', $quoted) . ")) ORDER BY `id` ASC LIMIT 1";
		$r = $db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return $row ? (int) $row['id'] : 0;
	}

	private static function synchronizeFederations(DbConnection $db) {
		if (!self::tableExists($db, 'federation')) return;
		$data = array(
			array('FIFA','FIFA','global',null,null,null,'ftg_fifa.png'),
			array('UEFA','UEFA','continental','FIFA',null,null,'ftg_uefa.png'),
			array('Deutscher Fußball-Bund','DFB','national','UEFA','DE','Deutschland','ftg_dfb.webp'),
			array('The Football Association','FA','national','UEFA','EN','England','ftg_fa.png'),
			array('Fédération Française de Football','FFF','national','UEFA','FR','Frankreich','ftg_fff.webp'),
			array('Federazione Italiana Giuoco Calcio','FIGC','national','UEFA','IT','Italien','ftg_figc.png'),
			array('Federação Portuguesa de Futebol','FPF','national','UEFA','PT','Portugal','ftg_fpf.png'),
			array('Koninklijke Nederlandse Voetbalbond','KNVB','national','UEFA','NL','Niederlande','ftg_knvb.png'),
			array('Real Federación Española de Fútbol','RFEF','national','UEFA','ES','Spanien','ftg_rfef.jpg'),
			array('Türkiye Futbol Federasyonu','TFF','national','UEFA','TR','Türkei','ftg_tff.png')
		);
		$ids = array();
		foreach ($data as $f) {
			$code = self::esc($db, $f[1]);
			$r = $db->connection->query("SELECT `id` FROM `federation` WHERE `code`='" . $code . "' LIMIT 1");
			$row = $r ? $r->fetch_assoc() : null; if ($r) $r->free();
			$parentId = $f[3] !== null && isset($ids[$f[3]]) ? $ids[$f[3]] : 0;
			$set = "`name`='" . self::esc($db, $f[0]) . "',`federation_type`='" . self::esc($db, $f[2]) . "',`parent_id`=" . ($parentId ? (int) $parentId : 'NULL')
				. ",`country_code`=" . ($f[4] ? "'" . self::esc($db, $f[4]) . "'" : 'NULL') . ",`country_name`=" . ($f[5] ? "'" . self::esc($db, $f[5]) . "'" : 'NULL')
				. ",`logo`='" . self::esc($db, $f[6]) . "',`updated_at`=" . time();
			if ($row) {
				$id = (int) $row['id'];
				if (!$db->connection->query("UPDATE `federation` SET " . $set . " WHERE `id`=" . $id)) self::fail($db, 'Verband konnte nicht aktualisiert werden');
			} else {
				if (!$db->connection->query("INSERT INTO `federation` SET `code`='" . $code . "',`created_at`=" . time() . "," . $set)) self::fail($db, 'Verband konnte nicht angelegt werden');
				$id = (int) $db->connection->insert_id;
			}
			$ids[$f[1]] = $id;
		}
		$leagueFederations = array(
			'Deutschland'=>array('DE','DFB'), 'England'=>array('EN','FA'), 'Frankreich'=>array('FR','FFF'),
			'Italien'=>array('IT','FIGC'), 'Portugal'=>array('PT','FPF'), 'Niederlande'=>array('NL','KNVB'),
			'Spanien'=>array('ES','RFEF'), 'Türkei'=>array('TR','TFF')
		);
		foreach ($leagueFederations as $country => $binding) {
			if (!isset($ids[$binding[1]])) continue;
			$db->connection->query("UPDATE `liga` SET `country_code`='" . self::esc($db, $binding[0]) . "',`federation_id`=" . (int) $ids[$binding[1]]
				. " WHERE LOWER(TRIM(`land`))='" . self::esc($db, self::key($country)) . "'");
			if (self::tableExists($db, 'federation_country')) {
				$sql = "INSERT INTO `federation_country` (`name`,`country_code`,`continental_federation_id`,`national_federation_id`) VALUES ('"
					. self::esc($db, $country) . "','" . self::esc($db, $binding[0]) . "'," . (int) $ids['UEFA'] . "," . (int) $ids[$binding[1]] . ") "
					. "ON DUPLICATE KEY UPDATE `name`=VALUES(`name`),`continental_federation_id`=VALUES(`continental_federation_id`),`national_federation_id`=VALUES(`national_federation_id`)";
				$db->connection->query($sql);
			}
		}
	}

	private static function synchronizeCompetitionLogos(DbConnection $db) {
		if (!self::tableExists($db, 'competition_logo')) return;
		$rows = array(
			'cl' => array('Champions League','ftg_champions_league.png'), 'el' => array('Europa League','ftg_europa_league.png'),
			'sc' => array('Super Cup','ftg_super_cup.png'), 'wm' => array('Weltmeisterschaft','ftg_weltmeisterschaft.png'),
			'em' => array('Europameisterschaft','ftg_europameisterschaft.png')
		);
		foreach ($rows as $type => $row) {
			$sql = "INSERT INTO `competition_logo` (`match_type`,`name`,`logo`) VALUES ('" . self::esc($db, $type) . "','" . self::esc($db, $row[0]) . "','" . self::esc($db, $row[1]) . "') "
				. "ON DUPLICATE KEY UPDATE `name`=VALUES(`name`),`logo`=VALUES(`logo`)";
			if (!$db->connection->query($sql)) self::fail($db, 'Wettbewerbslogo konnte nicht gespeichert werden');
		}
	}

	private static function synchronizeCupLogos(DbConnection $db) {
		if (!self::tableExists($db, 'cup')) return;
		$logos = array(
			array(array('DFB-Pokal','DFB Pokal'),'ftg_dfb_pokal.png'), array(array('FA Cup'),'ftg_fa_cup.png'),
			array(array('Coupe de France'),'ftg_coupe_de_france.png'), array(array('Coppa Italia'),'ftg_coppa_italia.png'),
			array(array('KNVB Beker'),'ftg_knvb_beker.png'), array(array('Taça de Portugal','Taca de Portugal'),'ftg_taca_de_portugal.png'),
			array(array('Copa del Rey'),'ftg_copa_del_rey.png'), array(array('Türkiye Kupası','Türkiye Kupasi'),'ftg_turkiye_kupasi.png')
		);
		foreach ($logos as $item) {
			$parts = array();
			foreach ($item[0] as $n) {
				$key = self::esc($db, self::key($n));
				$parts[] = "LOWER(TRIM(`name`))='" . $key . "'";
				$parts[] = "LOWER(TRIM(`name`)) LIKE '" . $key . " %'";
			}
			if (!$db->connection->query("UPDATE `cup` SET `logo`='" . self::esc($db, $item[1]) . "' WHERE " . implode(' OR ', $parts))) {
				self::fail($db, 'Pokallogo konnte nicht gespeichert werden');
			}
		}
	}

	private static function synchronizeHallOfFameAwards(DbConnection $db) {
		if (!class_exists('HallOfFameService') || !self::tableExists($db, HallOfFameService::T_ICON)) return;
		$global = array('manager_des_jahres','ballon_dor','the_best','goldener_schuh','puskas','kopa','yashin','globe_soccer','europa_spieler','gerd_mueller','cruyff','klub_des_jahres');
		foreach ($global as $code) self::upsertAwardIcon($db, $code, 'global', '', 'ftg_global_' . $code . '.png');

		$leagueKinds = array('spieler_der_saison'=>'spieler_turnier','beste_offensive'=>'offensive','beste_defensive'=>'defensive','torschuetzenkoenig'=>'torschuetze','bester_vorlagengeber'=>'vorlage','bester_torwart'=>'torwart','bester_vertreidiger'=>'verteidiger','bester_mittelfeldspieler'=>'mittelfeld','fairplay'=>'fairplay','neuzugang'=>'neuzugang');
		$trophies = array(
			'Bundesliga'=>'ftg_liga_bundesliga_meister.png', '2. Bundesliga'=>'ftg_liga_2_bundesliga_meister.png',
			'Premier League'=>'ftg_liga_premier_league_meister.png', 'La Liga'=>'ftg_liga_la_liga_meister.png',
			'Ligue 1'=>'ftg_liga_ligue_1_meister.png', 'Serie A'=>'ftg_liga_serie_a_meister.png',
			'Süper Lig'=>'ftg_liga_super_lig_meister.png', 'Eredivisie'=>'ftg_liga_eredivisie_meister.png',
			'Liga Portugal'=>'ftg_liga_liga_portugal_meister.png'
		);
		$r = $db->connection->query("SELECT `id`,`name` FROM `liga` ORDER BY `id`");
		if ($r) {
			while ($league = $r->fetch_assoc()) {
				$ref = (string) ((int) $league['id']);
				foreach ($leagueKinds as $codeSuffix => $fileSuffix) self::upsertAwardIcon($db, 'liga_' . $codeSuffix, 'league', $ref, 'ftg_liga_' . $fileSuffix . '.png');
				if (isset($trophies[$league['name']])) self::upsertAwardIcon($db, 'liga_meister', 'league', $ref, $trophies[$league['name']]);
			}
			$r->free();
		}

		$intlKinds = array('spieler_turnier','offensive','defensive','torschuetze','vorlage','torwart','verteidiger','mittelfeld','fairplay','neuzugang');
		foreach (array('cl','el','wm','em') as $comp) {
			self::upsertAwardIcon($db, 'int_' . $comp . '_sieger', 'intl', $comp, 'ftg_int_' . $comp . '_sieger.png');
			foreach ($intlKinds as $kind) self::upsertAwardIcon($db, 'int_' . $comp . '_' . $kind, 'intl', $comp, 'ftg_int_' . $comp . '_' . $kind . '.png');
		}
	}

	private static function upsertAwardIcon(DbConnection $db, $code, $type, $ref, $file) {
		$sql = "INSERT INTO `" . HallOfFameService::T_ICON . "` (`award_code`,`context_type`,`context_ref`,`image_file`) VALUES ('"
			. self::esc($db, $code) . "','" . self::esc($db, $type) . "','" . self::esc($db, $ref) . "','" . self::esc($db, $file) . "') "
			. "ON DUPLICATE KEY UPDATE `image_file`=VALUES(`image_file`)";
		if (!$db->connection->query($sql)) self::fail($db, 'Awardbild konnte nicht gespeichert werden');
	}

	private static function tableExists(DbConnection $db, $table) {
		$r = @$db->connection->query("SHOW TABLES LIKE '" . self::esc($db, $table) . "'");
		$exists = $r && $r->num_rows > 0; if ($r) $r->free(); return $exists;
	}
	private static function key($value) { return function_exists('mb_strtolower') ? mb_strtolower(trim((string) $value), 'UTF-8') : strtolower(trim((string) $value)); }
	private static function esc(DbConnection $db, $value) { return $db->connection->real_escape_string((string) $value); }
	private static function fail(DbConnection $db, $message) { throw new RuntimeException($message . ': ' . $db->connection->error); }
}

?>
