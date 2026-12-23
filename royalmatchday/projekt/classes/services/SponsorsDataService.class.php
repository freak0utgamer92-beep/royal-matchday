<?php

class SponsorsDataService {
	const T_SPONSOR = 'sponsor';
	const T_CONTRACT = 'club_sponsor_contract';
	const T_OFFER = 'club_sponsor_offer';
	const T_NEGOTIATION = 'club_sponsor_negotiation';
	const T_NEGOTIATION_ROUND = 'club_sponsor_negotiation_round';
	const T_INCOME = 'club_sponsor_income';
	const T_NOTIFY = 'club_sponsor_notify_state';

	private static $slotTypes = array('main', 'chest', 'outfitter', 'premium', 'side');
	private static $moneyFields = array(
		'base_amount', 'b_spiel', 'b_heimzuschlag', 'b_sieg', 'b_meisterschaft',
		'bonus_draw', 'bonus_loss', 'bonus_goal', 'bonus_clean_sheet', 'bonus_top5',
		'bonus_international', 'bonus_cl', 'bonus_el', 'bonus_cup'
	);

	public static function ensureSchema(DbConnection $db) {
		return true;
	}

	public static function canClubChooseSponsors(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return false;
		$seasonId = self::currentSeasonIdForClub($db, $teamId);
		if (!$seasonId) return false;
		if (ClubManagementService::ready($db)) {
			return (bool)ClubManagementService::query($db,"SELECT id FROM verein WHERE id=? AND user_id>0 AND status=1 AND nationalteam='0' AND is_reserve=0",[$teamId]);
		}
		if (SponsorCenterService::isPreseason($db, $teamId, $seasonId)) return true;
		$result = $db->querySelect("MAX(CASE WHEN spieltyp='Ligaspiel' THEN spieltag ELSE 0 END) AS league_day,
			SUM(CASE WHEN spieltyp='Pokalspiel' THEN 1 ELSE 0 END) AS cup_matches", 'spiel',
			"saison_id=%d AND berechnet='1' AND (home_verein=%d OR gast_verein=%d)", [$seasonId, $teamId, $teamId], 1);
		$row = $result->fetch_array();
		$result->free();
		return (int) $row['league_day'] >= max(1, (int) getConfig('sponsor_earliest_matchday', 3))
			|| (int) $row['cup_matches'] >= max(1, (int) getConfig('sponsor_earliest_cup_matches', 1));
	}

	public static function getSlotConfig() {
		return array(
			'main' => max(0, min(3, (int) getConfig('sponsor_slot_main', 1))),
			'chest' => max(0, min(3, (int) getConfig('sponsor_slot_chest', 1))),
			'outfitter' => max(0, min(3, (int) getConfig('sponsor_slot_outfitter', 1))),
			'premium' => max(0, min(12, (int) getConfig('sponsor_slot_premium', 4))),
			'side' => max(0, min(20, (int) getConfig('sponsor_slot_side', 8)))
		);
	}

	public static function normalizeCountryCodeForSponsor($land) {
		$land = trim((string) $land);
		if ($land === '') return '';
		if (strlen($land) <= 3) {
			$code = strtoupper($land);
			return in_array($code, array('EN','ENG','UK'), true) ? 'GB' : $code;
		}
		$map = array(
			'deutschland' => 'DE', 'germany' => 'DE', 'england' => 'GB', 'great britain' => 'GB',
			'spanien' => 'ES', 'spain' => 'ES', 'italien' => 'IT', 'italy' => 'IT',
			'frankreich' => 'FR', 'france' => 'FR', 'portugal' => 'PT',
			'niederlande' => 'NL', 'netherlands' => 'NL', 'belgien' => 'BE', 'belgium' => 'BE',
			'oesterreich' => 'AT', 'österreich' => 'AT', 'austria' => 'AT',
			'schweiz' => 'CH', 'switzerland' => 'CH', 'polen' => 'PL', 'poland' => 'PL',
			'tuerkei' => 'TR', 'türkei' => 'TR', 'turkey' => 'TR'
		);
		$key = strtolower($land);
		if (isset($map[$key])) return $map[$key];
		return strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $land), 0, 2));
	}

	public static function normalizeSponsorOfferData(DbConnection $db) {
		@$db->connection->query("UPDATE `sponsor` SET `sponsor_type`='main' WHERE `sponsor_type`='' OR `sponsor_type` IS NULL");
		@$db->connection->query("UPDATE `sponsor` SET `is_global`=1 WHERE `is_global`=0 AND COALESCE(`country_code`,'')=''");
		@$db->connection->query("UPDATE `sponsor` SET `min_contract_seasons`=GREATEST(1,LEAST(10,`min_contract_seasons`)),`max_contract_seasons`=GREATEST(`min_contract_seasons`,LEAST(10,`max_contract_seasons`)),`target_placement`=GREATEST(1,`target_placement`),`negotiation_profile`='normal' WHERE `negotiation_profile` NOT IN ('conservative','normal','generous')");
	}

	public static function replaceWithCanonicalSponsorPool(DbConnection $db, $resetRelatedData = true) {
		$records = self::loadCanonicalSponsorRecords();
		if (count($records) !== 1050) throw new RuntimeException('Der feste Sponsorenbestand muss genau 1.050 Einträge enthalten.');
		$connection = $db->connection;
		$transactionStarted = method_exists($connection, 'begin_transaction') ? $connection->begin_transaction() : false;
		try {
			if ($resetRelatedData) {
				foreach (array(self::T_INCOME, self::T_NEGOTIATION_ROUND, self::T_NEGOTIATION, self::T_OFFER, self::T_NOTIFY, self::T_CONTRACT) as $table) {
					if (self::tableExists($db, $table) && !$connection->query("DELETE FROM `" . $table . "`")) throw new RuntimeException('Alte Sponsoring-Daten konnten nicht aus ' . $table . ' entfernt werden.');
				}
				if (!$connection->query("UPDATE `verein` SET `sponsor_id`=NULL,`sponsor_spiele`=0")) throw new RuntimeException('Alte Vereins-Sponsorenzuordnungen konnten nicht entfernt werden.');
			}
			if (!$connection->query("DELETE FROM `" . self::T_SPONSOR . "`")) throw new RuntimeException('Der bisherige Sponsorenbestand konnte nicht entfernt werden.');
			$columns = array('name','bild','liga_id','league_level','source_type','sponsor_type','country_code','is_global','base_amount','b_spiel','b_heimzuschlag','b_sieg','b_meisterschaft','bonus_draw','bonus_loss','bonus_goal','bonus_clean_sheet','bonus_top5','bonus_international','bonus_cl','bonus_el','bonus_cup','max_teams','min_platz','max_platz','target_placement','min_contract_seasons','max_contract_seasons','negotiation_profile');
			foreach (array_chunk($records, 100) as $chunk) {
				$values = array();
				foreach ($chunk as $record) {
					$row = array();
					foreach ($columns as $column) $row[] = "'" . $connection->real_escape_string((string) ($record[$column] ?? '')) . "'";
					$values[] = '(' . implode(',', $row) . ')';
				}
				$sql = "INSERT INTO `" . self::T_SPONSOR . "` (`" . implode('`,`', $columns) . "`) VALUES " . implode(',', $values);
				if (!$connection->query($sql)) throw new RuntimeException('Der neue Sponsorenbestand konnte nicht importiert werden: ' . $connection->error);
			}
			if ($transactionStarted) $connection->commit();
		} catch (Exception $exception) {
			if ($transactionStarted) $connection->rollback();
			throw $exception;
		}
		return count($records);
	}

	public static function ensureCanonicalSponsorPool(DbConnection $db) {
		if (!self::columnExists($db, self::T_SPONSOR, 'source_type')) return 0;
		$countResult = $db->querySelect('COUNT(*) AS c', self::T_SPONSOR, "source_type IN ('real','fictional')");
		$countRow = $countResult->fetch_array();
		$countResult->free();
		if ((int) ($countRow['c'] ?? 0) >= 1050) return 0;
		$totalResult = $db->querySelect('COUNT(*) AS c', self::T_SPONSOR);
		$totalRow = $totalResult->fetch_array();
		$totalResult->free();
		$total = (int) ($totalRow['c'] ?? 0);
		return self::replaceWithCanonicalSponsorPool($db, $total > 0);
	}

	private static function loadCanonicalSponsorRecords() {
		$dataFile = __DIR__ . '/SponsorCanonicalPoolData.php';
		$encoded = is_file($dataFile) ? require $dataFile : false;
		if ($encoded === false || trim($encoded) === '') {
			$legacyPath = dirname(dirname(__DIR__)) . '/install/data/sponsors_1050.txt.gz.b64';
			$encoded = @file_get_contents($legacyPath);
		}
		if ($encoded === false || trim($encoded) === '') throw new RuntimeException('Die Installationsdaten für die 1.050 Sponsoren fehlen.');
		$compressed = base64_decode(preg_replace('/\s+/', '', $encoded), true);
		$text = $compressed !== false && function_exists('gzdecode') ? @gzdecode($compressed) : false;
		if ($text === false) throw new RuntimeException('Die Installationsdaten für die 1.050 Sponsoren sind beschädigt.');
		$blocks = preg_split('/\R#{20,}\R/u', trim($text));
		$records = array();
		foreach ($blocks as $block) {
			$source = array();
			foreach (preg_split('/\R/u', trim($block)) as $line) {
				$parts = explode(':', $line, 2);
				if (count($parts) === 2) $source[trim($parts[0])] = trim($parts[1]);
			}
			if (!isset($source['Name'])) continue;
			$categoryMap = array('Hauptsponsor'=>'main','Brustsponsor'=>'chest','Ausrüster'=>'outfitter','Premiumsponsor'=>'premium','Nebensponsor'=>'side');
			$profileMap = array('konservativ'=>'conservative','normal'=>'normal','großzügig'=>'generous','grosszügig'=>'generous','grosszuegig'=>'generous');
			$category = $categoryMap[$source['Kategorie'] ?? ''] ?? '';
			if ($category === '') throw new RuntimeException('Unbekannte Sponsoren-Kategorie bei ' . $source['Name'] . '.');
			$leagueLevel = max(1, min(3, (int) preg_replace('/\D+/', '', (string) ($source['Ziel-Spielklasse'] ?? '1'))));
			$minimumPlacement = max(0, self::parseCanonicalNumber($source['Mindestplatzierung'] ?? '0'));
			$maximumPlacement = max(0, self::parseCanonicalNumber($source['Maximalplatzierung'] ?? '0'));
			$records[] = array(
				'name'=>substr((string)$source['Name'],0,100),'bild'=>'','liga_id'=>'0','league_level'=>(string)$leagueLevel,
				'source_type'=>strtoupper((string)($source['Typ'] ?? 'FIKTIV')) === 'REAL' ? 'real' : 'fictional','sponsor_type'=>$category,
				'country_code'=>strtoupper((string)($source['Landcode'] ?? '')),'is_global'=>self::canonicalYes($source['Global verfügbar'] ?? 'Nein') ? '1' : '0',
				'base_amount'=>(string)self::parseCanonicalNumber($source['Grundbetrag pro Saison'] ?? '0'),'b_spiel'=>(string)self::parseCanonicalNumber($source['Prämie pro Spiel'] ?? '0'),
				'b_heimzuschlag'=>(string)self::parseCanonicalNumber($source['Zuschlag bei Heimspielen'] ?? '0'),'b_sieg'=>(string)self::parseCanonicalNumber($source['Zuschlag bei Sieg'] ?? '0'),
				'b_meisterschaft'=>(string)self::parseCanonicalNumber($source['Bonus Meisterschaft'] ?? '0'),'bonus_draw'=>(string)self::parseCanonicalNumber($source['Bonus bei Unentschieden'] ?? '0'),
				'bonus_loss'=>(string)self::parseCanonicalNumber($source['Bonus bei Niederlage'] ?? '0'),'bonus_goal'=>(string)self::parseCanonicalNumber($source['Bonus pro Tor'] ?? '0'),
				'bonus_clean_sheet'=>(string)self::parseCanonicalNumber($source['Bonus Zu-Null'] ?? '0'),'bonus_top5'=>(string)self::parseCanonicalNumber($source['Bonus Top-5 Tabellenplatz'] ?? '0'),
				'bonus_international'=>(string)self::parseCanonicalNumber($source['Bonus International'] ?? '0'),'bonus_cl'=>(string)self::parseCanonicalNumber($source['Bonus Champions League'] ?? '0'),
				'bonus_el'=>(string)self::parseCanonicalNumber($source['Bonus Europa League'] ?? '0'),'bonus_cup'=>(string)self::parseCanonicalNumber($source['Bonus Pokal'] ?? '0'),
				'max_teams'=>(string)max(0,self::parseCanonicalNumber($source['Höchstanzahl an Teams gleichzeitig'] ?? '0')),'min_platz'=>(string)$minimumPlacement,'max_platz'=>(string)$maximumPlacement,
				'target_placement'=>(string)max(1,$maximumPlacement > 0 ? $maximumPlacement : 5),'min_contract_seasons'=>(string)max(1,min(10,self::parseCanonicalNumber($source['Mindestlaufzeit'] ?? '1'))),
				'max_contract_seasons'=>(string)max(1,min(10,self::parseCanonicalNumber($source['Maximallaufzeit'] ?? '10'))),'negotiation_profile'=>$profileMap[strtolower((string)($source['Verhandlungsprofil'] ?? 'normal'))] ?? 'normal'
			);
		}
		return $records;
	}

	private static function parseCanonicalNumber($value) {
		$digits = preg_replace('/\D+/', '', (string) $value);
		return $digits === '' ? 0 : (int) $digits;
	}

	private static function canonicalYes($value) {
		return in_array(strtolower(trim((string) $value)), array('ja','yes','1','true'), true);
	}

	private static function tableExists(DbConnection $db, $table) {
		$result = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string((string) $table) . "'");
		$exists = $result && $result->num_rows > 0;
		if ($result) $result->free();
		return $exists;
	}

	private static function columnExists(DbConnection $db, $table, $column) {
		$result = @$db->connection->query("SHOW COLUMNS FROM `" . $db->connection->real_escape_string((string) $table) . "` LIKE '" . $db->connection->real_escape_string((string) $column) . "'");
		$exists = $result && $result->num_rows > 0;
		if ($result) $result->free();
		return $exists;
	}

	public static function getClubDynamicScore(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$context = self::getClubExpectationContext($websoccer, $db, $teamId);
		return (int) $context['score'];
	}

	public static function getClubExpectationContext(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return array('score' => 40, 'rank' => 0, 'league_size' => 18, 'league_level' => 1, 'squad_value' => 0, 'club_value' => 0, 'international_participant' => false);
		$res = $db->querySelect('V.liga_id,V.user_id,V.finanz_budget,V.strength,U.fanbeliebtheit,L.league_level', 'verein AS V LEFT JOIN user AS U ON U.id=V.user_id LEFT JOIN liga AS L ON L.id=V.liga_id', 'V.id=%d', $teamId, 1);
		$team = $res->fetch_array();
		$res->free();
		if (!$team) return array('score' => 40, 'rank' => 0, 'league_size' => 18, 'league_level' => 1, 'squad_value' => 0, 'club_value' => 0, 'international_participant' => false);
		$rank = max(0, (int) TeamsDataService::getTableRankOfTeam($websoccer, $db, $teamId));
		$leagueSizeRes = $db->querySelect('COUNT(*) AS c', 'verein', 'liga_id=%d AND status=1 AND COALESCE(is_reserve,0)=0', (int) $team['liga_id'], 1);
		$leagueSizeRow = $leagueSizeRes->fetch_array();
		$leagueSizeRes->free();
		$leagueSize = max(2, (int) ($leagueSizeRow['c'] ?? 18));
		$marketValueRes = $db->querySelect('COALESCE(SUM(marktwert),0) AS value_sum', 'spieler', "verein_id=%d AND status='1'", $teamId, 1);
		$marketValueRow = $marketValueRes->fetch_array();
		$marketValueRes->free();
		$squadValue = max(0, (int) ($marketValueRow['value_sum'] ?? 0));
		$clubValue = max(0, (int) ($team['finanz_budget'] ?? 0) + $squadValue + max(0, (int) ($team['strength'] ?? 0)) * 1000000);
		$seasonId = self::currentSeasonIdForClub($db, $teamId);
		$clName = $db->connection->real_escape_string((string) getConfig('intcomp_cl_name', 'Champions League'));
		$elName = $db->connection->real_escape_string((string) getConfig('intcomp_el_name', 'Europa League'));
		$eclName = $db->connection->real_escape_string((string) getConfig('intcomp_ecl_name', 'Conference League'));
		$intlWhere = "(home_verein=%d OR gast_verein=%d) AND spieltyp='Pokalspiel' AND pokalname IN ('" . $clName . "','" . $elName . "','" . $eclName . "','Champions League','Europa League','Conference League')";
		$params = array($teamId, $teamId);
		if ($seasonId > 0) {
			$intlWhere .= ' AND saison_id=%d';
			$params[] = $seasonId;
		}
		$intl = $db->querySelect('COUNT(*) AS c', 'spiel', $intlWhere, $params, 1);
		$intlRow = $intl->fetch_array();
		$intl->free();
		$playedResult = $db->querySelect('COUNT(*) AS total', 'spiel',
			"saison_id=%d AND spieltyp='Ligaspiel' AND berechnet='1' AND (home_verein=%d OR gast_verein=%d)",
			[$seasonId, $teamId, $teamId], 1);
		$played = (int) $playedResult->fetch_array()['total'];
		$playedResult->free();
		$campusBonus = CampusCenterService::ready($db) ? CampusCenterEffects::sponsorBonus($db, (int) $teamId) : 0.0;
		$fanCenterBonus = FanCenterService::marketBonus($db,(int)$teamId,'sponsor');
		$rankScore = $rank > 0 && $played > 0 ? max(2, min(30, (int) round((($leagueSize - $rank + 1) / $leagueSize) * 30))) : 12;
		$leagueLevel = max(1, (int) ($team['league_level'] ?? 1));
		$leagueScore = $leagueLevel === 1 ? 15 : ($leagueLevel === 2 ? 10 : 6);
		$fanScore = max(0, min(15, (int) round(max(0, (int) ($team['fanbeliebtheit'] ?? 0)) * 0.15)));
		$valueScore = $clubValue >= 1000000000 ? 15 : ($clubValue >= 500000000 ? 13 : ($clubValue >= 250000000 ? 11 : ($clubValue >= 100000000 ? 8 : ($clubValue >= 40000000 ? 5 : 2))));
		$squadValueScore = $squadValue >= 750000000 ? 18 : ($squadValue >= 400000000 ? 15 : ($squadValue >= 200000000 ? 12 : ($squadValue >= 80000000 ? 9 : ($squadValue >= 30000000 ? 6 : 3))));
		$strengthScore = max(0, min(12, (int) round(max(0, (int) ($team['strength'] ?? 0)) * 0.12)));
		$internationalParticipant = (int) ($intlRow['c'] ?? 0) > 0;
		$factors = [
			'Tabellenentwicklung' => [$rankScore, 30],
			'Liga' => [$leagueScore, 15],
			'Fanbeliebtheit' => [$fanScore, 15],
			'Vereinswert' => [$valueScore, 15],
			'Kaderwert' => [$squadValueScore, 18],
			'Mannschaftsstärke' => [$strengthScore, 12],
			'Internationale Präsenz' => [$internationalParticipant ? 8 : 0, 8],
			'Sponsoringzentrum' => [(int) round(100 * $campusBonus), 10],
			'Internationales Fanclub-Netzwerk' => [(int)round(100*$fanCenterBonus),8],
		];
		$titleImpact=ClubManagementService::peak($db,(int)$teamId,'sponsor');
		if ($titleImpact) $factors['Jüngster Vereinserfolg']=[$titleImpact,9];
		$score = max(5, min(100, array_sum(array_column($factors, 0))));
		return array(
			'score' => $score,
			'rank' => $rank,
			'league_size' => $leagueSize,
			'league_level' => $leagueLevel,
			'played' => $played,
			'fans' => (int) ($team['fanbeliebtheit'] ?? 50),
			'campus_bonus' => $campusBonus,
			'fan_center_bonus' => $fanCenterBonus,
			'title_impact' => $titleImpact,
			'factors' => $factors,
			'squad_value' => $squadValue,
			'club_value' => $clubValue,
			'international_participant' => $internationalParticipant
		);
	}

	public static function getSponsorinfoByTeamId(WebSoccer $websoccer, DbConnection $db, $clubId) {
		$active = self::getActiveContractsByClubId($websoccer, $db, $clubId);
		if (isset($active[0])) return $active[0];
		$res = $db->querySelect('S.id AS sponsor_id,S.name,S.b_spiel AS amount_match,S.b_heimzuschlag AS amount_home_bonus,S.b_sieg AS amount_win,S.b_meisterschaft AS amount_championship,S.bild AS picture,V.sponsor_spiele AS matchdays', 'sponsor AS S INNER JOIN verein AS V ON V.sponsor_id=S.id', 'V.id=%d AND V.sponsor_spiele>0', (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row;
	}

	public static function getSponsorOffers(WebSoccer $websoccer, DbConnection $db, $teamId) {
		return self::getSponsorOffersForSlot($websoccer, $db, $teamId, 'main');
	}

	public static function getActiveContractsByClubId(WebSoccer $websoccer, DbConnection $db, $clubId) {
		return self::loadContracts($db, (int) $clubId, true);
	}

	public static function getContractHistoryByClubId(WebSoccer $websoccer, DbConnection $db, $clubId) {
		return self::loadContracts($db, (int) $clubId, false);
	}

	public static function getContractChronicleByClubId(WebSoccer $websoccer, DbConnection $db, $clubId) {
		$rows = array();
		$res = $db->querySelect('C.*,S.name,S.bild AS picture,S.sponsor_type,SE.name AS start_season_name', self::T_CONTRACT . ' AS C INNER JOIN ' . self::T_SPONSOR . ' AS S ON S.id=C.sponsor_id LEFT JOIN saison AS SE ON SE.id=C.start_season_id', 'C.club_id=%d ORDER BY C.active DESC,C.created_at DESC,C.id DESC', (int) $clubId);
		while ($row = $res->fetch_array()) $rows[] = $row;
		$res->free();
		return $rows;
	}

	private static function loadContracts(DbConnection $db, $clubId, $active) {
		$rows = array();
		$res = $db->querySelect('C.*,S.name,S.bild AS picture,S.sponsor_type,SE.name AS start_season_name', self::T_CONTRACT . ' AS C INNER JOIN ' . self::T_SPONSOR . ' AS S ON S.id=C.sponsor_id LEFT JOIN saison AS SE ON SE.id=C.start_season_id', 'C.club_id=%d AND C.active=%d ORDER BY C.slot_type,C.slot_index,C.id DESC', array((int) $clubId, $active ? 1 : 0));
		while ($row = $res->fetch_array()) $rows[] = $row;
		$res->free();
		return $rows;
	}

	public static function getOpenSlotsByClubId(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		$open = array();
		foreach (self::getSlotConfig() as $type => $maximum) {
			$used = array();
			$res = $db->querySelect('slot_index', self::T_CONTRACT, "club_id=%d AND slot_type='%s' AND active IN (1,2)", array($clubId, $type));
			while ($row = $res->fetch_array()) $used[(int) $row['slot_index']] = true;
			$res->free();
			$open[$type] = array();
			for ($index = 1; $index <= $maximum; $index++) if (!isset($used[$index])) $open[$type][] = $index;
		}
		return $open;
	}

	public static function getSponsorOffersForSlot(WebSoccer $websoccer, DbConnection $db, $teamId, $slotType) {
		$teamId = (int) $teamId;
		$slotType = self::normalizeSlotType($slotType);
		if ($teamId < 1 || $slotType === '' || !self::canClubChooseSponsors($websoccer, $db, $teamId)) return array();
		$open = self::getOpenSlotsByClubId($db, $teamId);
		if (empty($open[$slotType])) return array();
		self::expireOffers($db, $teamId);
		self::createOffersForSlot($websoccer, $db, $teamId, $slotType, (int) $open[$slotType][0]);
		$score = self::getClubDynamicScore($websoccer, $db, $teamId);
		$rows = array();
		$targetUpdates = array();
		$res = $db->querySelect('O.*,O.id AS offer_id,S.name,S.bild AS picture,S.sponsor_type,S.country_code,S.is_global,S.max_teams', self::T_OFFER . ' AS O INNER JOIN ' . self::T_SPONSOR . ' AS S ON S.id=O.sponsor_id', "O.club_id=%d AND O.slot_type='%s' AND O.status IN ('open','negotiating') AND S.profile_disabled=0 AND O.expires_at>%d ORDER BY O.deal_score DESC,O.base_amount DESC,O.id ASC", array($teamId, $slotType, getNowAsTimestamp()), max(1, min(10, (int) getConfig('sponsor_offers_per_category', 5))));
		while ($row = $res->fetch_array()) {
			$targetPlacement = self::expectationTargetPlacement($score, (string) ($row['offer_style'] ?? 'secure'), $slotType);
			if ((int) ($row['target_placement'] ?? 0) !== $targetPlacement) $targetUpdates[(int) $row['offer_id']] = $targetPlacement;
			$row['target_placement'] = $targetPlacement;
			$row['effective_base_amount'] = (int) $row['base_amount'];
			$row['id'] = (int) $row['offer_id'];
			$row['negotiation_temperament'] = self::negotiationTemperamentForSponsor((int) $row['sponsor_id']);
			$rows[] = $row;
		}
		$res->free();
		foreach ($targetUpdates as $offerId => $targetPlacement) $db->queryUpdate(array('target_placement' => (string) $targetPlacement, 'updated_at' => (string) getNowAsTimestamp()), self::T_OFFER, 'id=%d', (int) $offerId);
		return $rows;
	}

	private static function createOffersForSlot(WebSoccer $websoccer, DbConnection $db, $clubId, $slotType, $slotIndex) {
		$countRes = $db->querySelect('COUNT(*) AS c', self::T_OFFER . ' AS O JOIN sponsor AS S ON S.id=O.sponsor_id', "O.club_id=%d AND O.slot_type='%s' AND O.status IN ('open','negotiating') AND S.profile_disabled=0 AND O.expires_at>%d", array($clubId, $slotType, getNowAsTimestamp()), 1);
		$countRow = $countRes->fetch_array();
		$countRes->free();
		$missing = max(0, max(1, min(10, (int) getConfig('sponsor_offers_per_category', 5))) - (int) ($countRow['c'] ?? 0));
		if ($missing < 1) return;
		$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $clubId);
		if (!$team) return;
		$leagueId = (int) ($team['team_league_id'] ?? 0);
		$rank = max(1, (int) TeamsDataService::getTableRankOfTeam($websoccer, $db, $clubId));
		$leagueRes = $db->querySelect('land,country_code,league_level', 'liga', 'id=%d', $leagueId, 1);
		$league = $leagueRes->fetch_array();
		$leagueRes->free();
		$land = (string) ($league['land'] ?? '');
		$country = trim((string) ($league['country_code'] ?? '')) !== '' ? strtoupper((string) $league['country_code']) : self::normalizeCountryCodeForSponsor($land);
		$leagueLevel = max(1, (int) ($league['league_level'] ?? 1));
		$typeSql = $slotType === 'main' ? "(S.sponsor_type='main' OR S.sponsor_type='' OR S.sponsor_type IS NULL)" : "S.sponsor_type='" . $slotType . "'";
		$marketTable=self::T_SPONSOR.' AS S';
		$legacyMarket="(COALESCE(S.liga_id,0)=0 OR S.liga_id=%d)
			AND (S.is_global=1 OR S.liga_id=%d OR ((S.country_code='' OR S.country_code='%s' OR S.country_code='%s')
			AND (COALESCE(S.league_level,0)=0 OR S.league_level=%d)))";
		$marketParams=[$leagueId,$leagueId,$country,$land,$leagueLevel];
		$market=$legacyMarket;
		if (ClubManagementService::ready($db)) {
			$marketTable.=' LEFT JOIN sponsor_market_scope G ON G.sponsor_id=S.id';
			$market="((G.sponsor_id IS NULL AND $legacyMarket) OR G.scope='global'
				OR (G.scope='local' AND JSON_CONTAINS(G.targets,CAST(%d AS JSON)))
				OR (G.scope='regional' AND JSON_CONTAINS(G.targets,CAST(%d AS JSON)))
				OR (G.scope IN ('national','international') AND JSON_CONTAINS(G.targets,JSON_QUOTE('%s'))))";
			$marketParams=array_merge($marketParams,[$clubId,$leagueId,$country]);
		}
		$where = $typeSql . " AND S.profile_disabled=0 AND S.profile_min_score<=%d AND ($market)"
			. " AND (COALESCE(S.min_platz,0)<=0 OR S.min_platz<=%d) AND (COALESCE(S.max_platz,0)<=0 OR S.max_platz>=%d)"
			. " AND NOT EXISTS (SELECT 1 FROM " . self::T_CONTRACT . " C WHERE C.club_id=%d AND C.sponsor_id=S.id AND C.active=1)"
			. " AND NOT EXISTS (SELECT 1 FROM " . self::T_OFFER . " O WHERE O.club_id=%d AND O.sponsor_id=S.id AND O.status IN ('open','negotiating') AND O.expires_at>%d)"
			. " AND NOT EXISTS (SELECT 1 FROM " . self::T_OFFER . " D WHERE D.club_id=%d AND D.sponsor_id=S.id AND D.status='declined' AND D.cooldown_until>%d)"
			. " AND (COALESCE(S.max_teams,0)<=0 OR S.max_teams>(SELECT COUNT(*) FROM " . self::T_CONTRACT . " AC WHERE AC.sponsor_id=S.id AND AC.active=1))"
			. " ORDER BY S.base_amount DESC,S.id ASC";
		$score = self::getClubDynamicScore($websoccer, $db, $clubId);
		$params = array_merge([$score],$marketParams,[$rank,$rank,$clubId,$clubId,getNowAsTimestamp(),$clubId,getNowAsTimestamp()]);
		$res = $db->querySelect('S.*', $marketTable, $where, $params, max(20, $missing * 5));
		$duration = max(1, (int) getConfig('sponsor_offer_duration_days', 7)) * 86400;
		$now = getNowAsTimestamp();
		$created = 0;
		while ($sponsor = $res->fetch_array()) {
			if ($created >= $missing) break;
			$offer = self::buildOfferSnapshot($sponsor, $score, $clubId);
			$offer += array('club_id' => (string) $clubId, 'sponsor_id' => (string) (int) $sponsor['id'], 'slot_type' => $slotType, 'slot_index' => (string) $slotIndex, 'source' => 'market', 'contract_id' => '0', 'status' => 'open', 'available_at' => (string) $now, 'expires_at' => (string) ($now + $duration), 'cooldown_until' => '0', 'created_at' => (string) $now, 'updated_at' => (string) $now);
			$db->queryInsert($offer, self::T_OFFER);
			$created++;
		}
		$res->free();
	}

	private static function buildOfferSnapshot(array $sponsor, $score, $clubId) {
		$factor = (0.78 + (max(5, min(100, (int) $score)) / 210.0)) * (1 + (abs(crc32('sponsor-phase|' . $clubId . '|' . (int) $sponsor['id'])) % 3) * 0.04);
		$row = array();
		foreach (self::$moneyFields as $field) {
			$value = max(0, (int) ($sponsor[$field] ?? 0));
			if ($field === 'base_amount' && $value < 1) $value = max(50000, (int) ($sponsor['b_spiel'] ?? 0) * 20);
			$row[$field] = (string) self::roundMoney($value * $factor);
		}
		$row['min_contract_seasons'] = (string) max(1, min(10, (int) ($sponsor['min_contract_seasons'] ?? 1)));
		$row['max_contract_seasons'] = (string) max((int) $row['min_contract_seasons'], min(10, (int) ($sponsor['max_contract_seasons'] ?? 10)));
		$span = (int) $row['max_contract_seasons'] - (int) $row['min_contract_seasons'];
		$row['offered_seasons'] = (string) ((int) $row['min_contract_seasons'] + ($span > 0 ? abs(crc32('sponsor-seasons|' . $clubId . '|' . (int) $sponsor['id'])) % ($span + 1) : 0));
		$profile = self::calculateOfferProfile($row);
		$row['target_placement'] = (string) self::expectationTargetPlacement($score, $profile['style'], (string) ($sponsor['sponsor_type'] ?? 'side'));
		$row['offer_style'] = $profile['style'];
		$row['negotiation_profile'] = self::normalizeNegotiationProfile($sponsor['negotiation_profile'] ?? 'normal');
		$row['risk_score'] = (string) $profile['risk_score'];
		$row['realistic_amount'] = (string) $profile['realistic_amount'];
		$row['maximum_amount'] = (string) $profile['maximum_amount'];
		$row['deal_score'] = (string) max(0, min(32767, (int) round(($profile['realistic_amount'] / max(1, $profile['base_amount'])) * 1000 - $profile['risk_score'] * 4 + $score * 2)));
		return $row;
	}

	private static function expectationTargetPlacement($score, $style, $slotType) {
		$score = max(5, min(100, (int) $score));
		$target = $score >= 95 ? 1 : ($score >= 88 ? 2 : ($score >= 80 ? 4 : ($score >= 70 ? 6 : ($score >= 58 ? 8 : ($score >= 45 ? 10 : 14)))));
		if ($style === 'ambitious') $target = max(1, $target - ($target > 4 ? 2 : 1));
		if ($style === 'secure') $target++;
		if ($slotType === 'side') $target += $target <= 3 ? 1 : 2;
		if ($slotType === 'main' || $slotType === 'chest') $target = max(1, $target - ($target > 6 ? 1 : 0));
		return max(1, min(18, $target));
	}

	private static function calculateOfferProfile(array $row) {
		$base = max(1, (int) ($row['base_amount'] ?? 0));
		$realistic = (int) ($row['b_spiel'] ?? 0) * 34 + (int) ($row['b_heimzuschlag'] ?? 0) * 17 + (int) ($row['b_sieg'] ?? 0) * 14 + (int) ($row['bonus_draw'] ?? 0) * 8 + (int) ($row['bonus_goal'] ?? 0) * 48 + (int) ($row['bonus_clean_sheet'] ?? 0) * 10 + (int) ($row['bonus_top5'] ?? 0) + (int) ($row['bonus_cup'] ?? 0) + (int) ($row['bonus_international'] ?? 0);
		$maximum = (int) ($row['b_spiel'] ?? 0) * 50 + (int) ($row['b_heimzuschlag'] ?? 0) * 25 + (int) ($row['b_sieg'] ?? 0) * 34 + (int) ($row['bonus_goal'] ?? 0) * 100 + (int) ($row['bonus_clean_sheet'] ?? 0) * 24 + (int) ($row['bonus_top5'] ?? 0) + (int) ($row['b_meisterschaft'] ?? 0) + (int) ($row['bonus_cup'] ?? 0) + (int) ($row['bonus_international'] ?? 0) + max((int) ($row['bonus_cl'] ?? 0), (int) ($row['bonus_el'] ?? 0));
		$ratio = $realistic / $base;
		$style = $ratio < 0.18 ? 'secure' : ($ratio < 0.42 ? 'performance' : ($base >= 10000000 ? 'ambitious' : 'risk'));
		return array('style' => $style, 'risk_score' => max(5, min(95, (int) round($ratio * 85))), 'base_amount' => $base, 'realistic_amount' => $base + $realistic, 'maximum_amount' => $base + $maximum);
	}

	private static function roundMoney($amount) {
		$amount = max(0, (float) $amount);
		$step = $amount >= 10000000 ? 100000 : ($amount >= 1000000 ? 10000 : ($amount >= 100000 ? 1000 : 100));
		return (int) (round($amount / $step) * $step);
	}

	private static function expireOffers(DbConnection $db, $clubId) {
		$now = getNowAsTimestamp();
		$db->connection->query("UPDATE `" . self::T_OFFER . "` SET status='expired',updated_at=" . $now . " WHERE club_id=" . (int) $clubId . " AND status IN ('open','negotiating') AND expires_at>0 AND expires_at<=" . $now);
		$db->connection->query("UPDATE `" . self::T_NEGOTIATION . "` N INNER JOIN `" . self::T_OFFER . "` O ON O.id=N.offer_id SET N.status='expired',N.updated_at=" . $now . " WHERE N.club_id=" . (int) $clubId . " AND N.status IN ('active','countered','final') AND O.status='expired'");
	}

	public static function getOfferById(DbConnection $db, $clubId, $offerId) {
		$res = $db->querySelect('O.*,O.id AS offer_id,S.name,S.bild AS picture,S.sponsor_type', self::T_OFFER . ' AS O INNER JOIN ' . self::T_SPONSOR . ' AS S ON S.id=O.sponsor_id', 'O.id=%d AND O.club_id=%d', array((int) $offerId, (int) $clubId), 1);
		$row = $res->fetch_array();
		$res->free();
		return $row;
	}

	public static function declineOffer(DbConnection $db, $clubId, $offerId) {
		$offer = self::getOfferById($db, $clubId, $offerId);
		if (!$offer || !in_array((string) $offer['status'], array('open', 'negotiating'), true)) throw new Exception(getMessage('sponsor_choose_novalidsponsor'));
		$cooldown = max(1, (int) getConfig('sponsor_decline_cooldown_days', 14)) * 86400;
		$db->queryUpdate(array('status' => 'declined', 'cooldown_until' => (string) (getNowAsTimestamp() + $cooldown), 'updated_at' => (string) getNowAsTimestamp()), self::T_OFFER, "id=%d AND status IN ('open','negotiating')", (int) $offerId);
		$db->queryUpdate(array('status' => 'cancelled', 'updated_at' => (string) getNowAsTimestamp()), self::T_NEGOTIATION, "offer_id=%d AND status IN ('active','countered','final')", (int) $offerId);
	}

	public static function chooseSponsorForSlot(WebSoccer $websoccer, DbConnection $db, $clubId, $offerId, $slotType = '', $slotIndex = 0, array $unused = array()) {
		$offer = self::getOfferById($db, $clubId, $offerId);
		if (!$offer || (string) $offer['status'] !== 'open' || (int) $offer['expires_at'] <= getNowAsTimestamp()) throw new Exception(getMessage('sponsor_choose_novalidsponsor'));
		return self::signOffer($websoccer, $db, (int) $clubId, (int) $offerId);
	}

	private static function signOffer(WebSoccer $websoccer, DbConnection $db, int $clubId, int $offerId, int $negotiationId = 0): int {
		$db->connection->begin_transaction();
		try {
			$db->connection->query("SELECT id FROM verein WHERE id=$clubId FOR UPDATE")->free();
			$db->connection->query("SELECT id FROM club_sponsor_offer WHERE id=$offerId AND club_id=$clubId FOR UPDATE")->free();
			$offer = self::getOfferById($db, $clubId, $offerId);
			$status = $negotiationId ? 'negotiating' : 'open';
			if (!$offer || $offer['status'] !== $status || (int) $offer['expires_at'] <= getNowAsTimestamp()) {
				throw new BusinessRuleException(getMessage('sponsor_choose_novalidsponsor'));
			}
			$sponsorId = (int) $offer['sponsor_id'];
			$sponsor = $db->connection->query("SELECT profile_disabled,max_teams FROM sponsor WHERE id=$sponsorId FOR UPDATE")->fetch_assoc();
			if (!$sponsor || (int) $sponsor['profile_disabled']) throw new BusinessRuleException('Dieser Sponsor ist derzeit nicht verfügbar.');
			$profile = SponsorCenterService::profiles($db, [$sponsorId])[$sponsorId];
			$oldId = (int) $offer['contract_id'];
			if (ClubManagementService::ready($db) && (!self::canClubChooseSponsors($websoccer,$db,$clubId)
				|| (!$oldId && !SponsorCenterService::allowsMarket($db,$sponsorId,$clubId)))) {
				throw new BusinessRuleException('Der Sponsor kann diesem Verein derzeit keinen Vertrag anbieten.');
			}
			$active = $db->connection->query("SELECT DISTINCT club_id FROM club_sponsor_contract WHERE sponsor_id=$sponsorId AND active IN (1,2) FOR UPDATE");
			$activeCount = $active->num_rows;
			$active->free();
			$partners = $db->connection->query("SELECT C.id,C.club_id,C.slot_type,C.sponsor_id,C.industry_exclusive,
				COALESCE(NULLIF(C.industry_snapshot,''),S.profile_industry) AS industry
				FROM club_sponsor_contract C JOIN sponsor S ON S.id=C.sponsor_id
				WHERE C.active IN (1,2) AND C.club_id=$clubId");
			while ($partner = $partners->fetch_assoc()) {
				if ((int) $partner['sponsor_id'] === $sponsorId && (int) $partner['id'] !== $oldId) {
					throw new BusinessRuleException('Mit diesem Sponsor besteht bereits eine Partnerschaft.');
				}
				if ((int) $partner['id'] === $oldId
					|| $profile['industry'] === '' || strcasecmp($partner['industry'], $profile['industry']) !== 0) continue;
				$sameCategory = $partner['slot_type'] === $offer['slot_type'];
				$scopes = [$partner['industry_exclusive'], $profile['exclusivity']];
				if (in_array('industry', $scopes, true) || ($sameCategory && in_array('category', $scopes, true))) {
					throw new BusinessRuleException('Eine bestehende Partnerschaft kollidiert mit der Branchenexklusivität.');
				}
			}
			$partners->free();
			if (!$oldId && (int) $sponsor['max_teams'] > 0 && $activeCount >= (int) $sponsor['max_teams']) {
				throw new BusinessRuleException('Der Sponsor hat die maximale Zahl seiner Vereinspartnerschaften erreicht.');
			}
			$terms = [];
			if ($negotiationId) {
				$n = self::getNegotiationById($db, $clubId, $negotiationId);
				if (!$n || (int) $n['offer_id'] !== $offerId || !in_array($n['status'], ['active', 'countered', 'final'], true)) {
					throw new BusinessRuleException(getMessage('sponsor_negotiation_not_found'));
				}
				$terms = $n + ['offered_seasons' => (int) $n['contract_seasons']];
			}
			if ($profile['exclusivity'] !== 'none' && $profile['industry'] === '') {
				throw new BusinessRuleException('Für eine Branchenexklusivität muss der Sponsor einer Branche zugeordnet sein.');
			}
			$offer['industry_snapshot'] = $profile['industry'];
			$offer['industry_exclusive'] = $profile['exclusivity'];
			$id = self::activateOfferAsContract($websoccer, $db, $offer, $terms);
			$db->connection->commit();
			return $id;
		} catch (Throwable $error) {
			$db->connection->rollback();
			throw $error;
		}
	}

	private static function hasPendingRenewal(DbConnection $db, int $contractId): bool {
		$result = $db->querySelect('id', self::T_CONTRACT, 'renewed_contract_id=%d AND active=2', $contractId, 1);
		$pending = (bool) $result->fetch_array();
		$result->free();
		return $pending;
	}

	private static function activateOfferAsContract(WebSoccer $websoccer, DbConnection $db, array $offer, array $terms = array()) {
		$clubId = (int) $offer['club_id'];
		$slotType = self::normalizeSlotType($offer['slot_type']);
		$slotIndex = (int) $offer['slot_index'];
		$occupied = $db->querySelect('id', self::T_CONTRACT, "club_id=%d AND slot_type='%s' AND slot_index=%d AND active IN (1,2) ORDER BY active DESC", array($clubId, $slotType, $slotIndex), 1);
		$occupiedRow = $occupied->fetch_array();
		$occupied->free();
		if ($occupiedRow && (int) ($offer['contract_id'] ?? 0) !== (int) $occupiedRow['id']) throw new BusinessRuleException(getMessage('sponsor_choose_stillcontract'));
		$snapshot = $offer;
		foreach (array('base_amount', 'b_sieg', 'bonus_top5', 'bonus_international', 'bonus_cup', 'offered_seasons') as $field) if (isset($terms[$field])) $snapshot[$field] = (int) $terms[$field];
		$seasons = max(1, min(10, (int) ($snapshot['offered_seasons'] ?? 1)));
		$seasonId = self::currentSeasonIdForClub($db, $clubId);
		if (!$seasonId) throw new BusinessRuleException('Für den Verein muss eine Spielweltsaison eingerichtet sein.');
		$renewalId = (string) ($offer['source'] ?? 'market') === 'renewal' ? (int) $offer['contract_id'] : 0;
		if ($renewalId && (!$occupiedRow || self::hasPendingRenewal($db, $renewalId))) {
			throw new BusinessRuleException('Der ursprüngliche Vertrag ist beendet oder bereits zur Verlängerung vorgemerkt.');
		}
		$columns = array('club_id' => (string) $clubId, 'sponsor_id' => (string) (int) $offer['sponsor_id'], 'slot_type' => $slotType, 'slot_index' => (string) $slotIndex, 'start_season_id' => (string) $seasonId, 'remaining_seasons' => (string) $seasons, 'agreed_seasons' => (string) $seasons, 'cancel_penalty' => (string) floor(max(0, (int) $snapshot['base_amount']) * 0.35), 'target_placement' => (string) max(1, (int) ($snapshot['target_placement'] ?? 5)), 'offer_style' => (string) ($snapshot['offer_style'] ?? 'secure'), 'negotiation_profile' => self::normalizeNegotiationProfile($snapshot['negotiation_profile'] ?? 'normal'), 'satisfaction' => '70', 'guaranteed_income_paid' => '0', 'bonus_income_paid' => '0', 'total_income_paid' => '0', 'active' => '1', 'created_at' => (string) getNowAsTimestamp(), 'ended_at' => '0');
		$columns['industry_exclusive'] = $offer['industry_exclusive'];
		$columns['industry_snapshot'] = $offer['industry_snapshot'];
		$columns['renewed_contract_id'] = (string) $renewalId;
		if ($renewalId) {
			$columns['active'] = '2';
			$columns['start_season_id'] = '0';
		}
		foreach (self::$moneyFields as $field) $columns[$field] = (string) max(0, (int) ($snapshot[$field] ?? 0));
		$db->queryInsert($columns, self::T_CONTRACT);
		$contractId = (int) $db->getLastInsertedId();
		$clubColumns = array('sponsor_spiele' => '0');
		if ($slotType === 'main') $clubColumns['sponsor_id'] = (string) (int) $offer['sponsor_id'];
		if (!$renewalId) $db->queryUpdate($clubColumns, 'verein', 'id=%d', $clubId);
		$db->queryUpdate(array('status' => 'accepted', 'updated_at' => (string) getNowAsTimestamp()), self::T_OFFER, 'id=%d', (int) $offer['offer_id']);
		$db->queryUpdate(array('status' => 'accepted', 'updated_at' => (string) getNowAsTimestamp()), self::T_NEGOTIATION, "offer_id=%d AND status IN ('active','countered','final')", (int) $offer['offer_id']);
		if (!$renewalId) {
			self::creditIncome($websoccer, $db, $columns + ['id' => $contractId, 'name' => $offer['name']],
				$seasonId, 0, 'base', 'base:' . $contractId . ':' . $seasonId, (int) $columns['base_amount'], true);
		}
		return $contractId;
	}

	public static function startNegotiation(DbConnection $db, $clubId, $offerId) {
		$db->connection->begin_transaction();
		try {
			$db->connection->query('SELECT id FROM club_sponsor_offer WHERE id=' . (int) $offerId . ' AND club_id=' . (int) $clubId . ' FOR UPDATE')->free();
			$id = self::openNegotiation($db, (int) $clubId, (int) $offerId);
			$db->connection->commit();
			return $id;
		} catch (Throwable $error) {
			$db->connection->rollback();
			throw $error;
		}
	}

	private static function openNegotiation(DbConnection $db, int $clubId, int $offerId): int {
		$offer = self::getOfferById($db, $clubId, $offerId);
		if (!$offer || !in_array((string) $offer['status'], array('open', 'negotiating'), true) || (int) $offer['expires_at'] <= getNowAsTimestamp()) throw new Exception(getMessage('sponsor_choose_novalidsponsor'));
		$existing = $db->querySelect('*', self::T_NEGOTIATION, "offer_id=%d AND club_id=%d AND status IN ('active','countered','final')", array((int) $offerId, (int) $clubId), 1);
		$row = $existing->fetch_array();
		$existing->free();
		if ($row) return (int) $row['id'];
		$db->queryInsert(array('offer_id' => (string) $offerId, 'club_id' => (string) (int) $clubId, 'sponsor_id' => (string) (int) $offer['sponsor_id'], 'contract_id' => (string) (int) ($offer['contract_id'] ?? 0), 'kind' => (string) (($offer['source'] ?? 'market') === 'renewal' ? 'renewal' : 'new'), 'round_no' => '0', 'max_rounds' => (string) max(1, min(5, (int) getConfig('sponsor_negotiation_max_rounds', 3))), 'status' => 'active', 'chance_score' => '75', 'chance_label' => 'good', 'reaction' => 'open', 'base_amount' => (string) (int) $offer['base_amount'], 'b_sieg' => (string) (int) $offer['b_sieg'], 'bonus_top5' => (string) (int) $offer['bonus_top5'], 'bonus_international' => (string) (int) $offer['bonus_international'], 'bonus_cup' => (string) (int) $offer['bonus_cup'], 'contract_seasons' => (string) (int) $offer['offered_seasons'], 'created_at' => (string) getNowAsTimestamp(), 'updated_at' => (string) getNowAsTimestamp()), self::T_NEGOTIATION);
		$id = (int) $db->getLastInsertedId();
		$db->queryUpdate(array('status' => 'negotiating', 'updated_at' => (string) getNowAsTimestamp()), self::T_OFFER, 'id=%d', (int) $offerId);
		return $id;
	}

	public static function submitNegotiationCounter(DbConnection $db, $clubId, $negotiationId, array $request) {
		$n = self::getNegotiationById($db, $clubId, $negotiationId);
		if (!$n || (int) $n['expires_at'] <= getNowAsTimestamp() || !in_array((string) $n['status'], array('active', 'countered'), true)) throw new Exception(getMessage('sponsor_negotiation_not_found'));
		$round = (int) $n['round_no'] + 1;
		$profile = self::normalizeNegotiationProfile($n['negotiation_profile'] ?? 'normal');
		$company = SponsorCenterService::profiles($db, [(int) $n['sponsor_id']])[(int) $n['sponsor_id']] ?? [];
		$flexibility = (int) ($company['attributes']['Verhandlungsbereitschaft'] ?? 55) - 55;
		$campusAdvantage = CampusCenterService::ready($db) ? min(5, (int) round(50 * CampusCenterEffects::sponsorBonus($db, (int) $clubId))) : 0;
		$limits = array('conservative' => 4, 'normal' => 8, 'generous' => 12);
		$movement = array('conservative' => 0.35, 'normal' => 0.55, 'generous' => 0.75);
		$manager = array();
		$counter = array();
		$map = array('base_amount' => 'n_base', 'b_sieg' => 'n_win', 'bonus_top5' => 'n_table', 'bonus_international' => 'n_intl', 'bonus_cup' => 'n_cup');
		$demand = 0;
		foreach ($map as $field => $parameter) {
			$current = max(0, (int) $n[$field]);
			$percent = max(-20, min(20, (int) ($request[$parameter] ?? 0)));
			$manager[$field] = self::roundMoney($current * (1 + $percent / 100));
			$demand += max(0, $percent);
			$maximum = self::roundMoney((int) $n['offer_' . $field] * (1 + $limits[$profile] / 100));
			$counter[$field] = min($maximum, max(0, self::roundMoney($current + (($manager[$field] - $current) * $movement[$profile]))));
		}
		$minimumSeasons = max(1, (int) $n['min_contract_seasons']);
		$maximumSeasons = max($minimumSeasons, (int) $n['max_contract_seasons']);
		$managerSeasons = max($minimumSeasons, min($maximumSeasons, (int) ($request['n_seasons'] ?? $n['contract_seasons'])));
		$counterSeasons = max($minimumSeasons, min($maximumSeasons, (int) round(((int) $n['contract_seasons'] + $managerSeasons) / 2)));
		$chance = max(5, min(95, 90 - (int) round($demand / 2.5) + (int) round($flexibility / 3) + $campusAdvantage));
		$label = $chance >= 80 ? 'very_good' : ($chance >= 65 ? 'good' : ($chance >= 45 ? 'balanced' : ($chance >= 25 ? 'risky' : 'very_risky')));
		$final = $round >= max(1, (int) $n['max_rounds']);
		$reaction = $final ? 'final_offer' : ($chance >= 65 ? 'cooperative' : ($chance >= 40 ? 'counter' : 'firm_counter'));
		$db->queryInsert(array('negotiation_id' => (string) $negotiationId, 'round_no' => (string) $round, 'manager_base_amount' => (string) $manager['base_amount'], 'manager_b_sieg' => (string) $manager['b_sieg'], 'manager_bonus_top5' => (string) $manager['bonus_top5'], 'manager_bonus_international' => (string) $manager['bonus_international'], 'manager_bonus_cup' => (string) $manager['bonus_cup'], 'manager_contract_seasons' => (string) $managerSeasons, 'sponsor_base_amount' => (string) $counter['base_amount'], 'sponsor_b_sieg' => (string) $counter['b_sieg'], 'sponsor_bonus_top5' => (string) $counter['bonus_top5'], 'sponsor_bonus_international' => (string) $counter['bonus_international'], 'sponsor_bonus_cup' => (string) $counter['bonus_cup'], 'sponsor_contract_seasons' => (string) $counterSeasons, 'chance_score' => (string) $chance, 'reaction' => $reaction, 'created_at' => (string) getNowAsTimestamp()), self::T_NEGOTIATION_ROUND);
		$db->queryUpdate(array('round_no' => (string) $round, 'status' => $final ? 'final' : 'countered', 'chance_score' => (string) $chance, 'chance_label' => $label, 'reaction' => $reaction, 'base_amount' => (string) $counter['base_amount'], 'b_sieg' => (string) $counter['b_sieg'], 'bonus_top5' => (string) $counter['bonus_top5'], 'bonus_international' => (string) $counter['bonus_international'], 'bonus_cup' => (string) $counter['bonus_cup'], 'contract_seasons' => (string) $counterSeasons, 'updated_at' => (string) getNowAsTimestamp()), self::T_NEGOTIATION, 'id=%d', (int) $negotiationId);
		return self::getNegotiationById($db, $clubId, $negotiationId);
	}

	public static function getNegotiationById(DbConnection $db, $clubId, $negotiationId) {
		$res = $db->querySelect('N.*,O.base_amount AS offer_base_amount,O.b_sieg AS offer_b_sieg,O.bonus_top5 AS offer_bonus_top5,O.bonus_international AS offer_bonus_international,O.bonus_cup AS offer_bonus_cup,O.min_contract_seasons,O.max_contract_seasons,O.slot_type,O.slot_index,O.expires_at,O.source,O.offer_style,O.negotiation_profile,S.name,S.bild AS picture', self::T_NEGOTIATION . ' AS N INNER JOIN ' . self::T_OFFER . ' AS O ON O.id=N.offer_id INNER JOIN ' . self::T_SPONSOR . ' AS S ON S.id=N.sponsor_id', 'N.id=%d AND N.club_id=%d', array((int) $negotiationId, (int) $clubId), 1);
		$row = $res->fetch_array();
		$res->free();
		return $row;
	}

	public static function getNegotiationsByClubId(DbConnection $db, $clubId) {
		self::expireOffers($db, $clubId);
		$rows = array();
		$res = $db->querySelect('N.id', self::T_NEGOTIATION . ' AS N', "N.club_id=%d AND N.status IN ('active','countered','final') ORDER BY N.updated_at DESC", (int) $clubId);
		while ($row = $res->fetch_array()) {
			$item = self::getNegotiationById($db, $clubId, (int) $row['id']);
			if ($item) $rows[] = $item;
		}
		$res->free();
		return $rows;
	}

	public static function acceptNegotiation(WebSoccer $websoccer, DbConnection $db, $clubId, $negotiationId) {
		$n = self::getNegotiationById($db, $clubId, $negotiationId);
		if (!$n || !in_array((string) $n['status'], array('active', 'countered', 'final'), true)) throw new Exception(getMessage('sponsor_negotiation_not_found'));
		return self::signOffer($websoccer, $db, (int) $clubId, (int) $n['offer_id'], (int) $negotiationId);
	}

	public static function cancelNegotiation(DbConnection $db, $clubId, $negotiationId) {
		$now = getNowAsTimestamp();
		$db->connection->query("UPDATE club_sponsor_offer O JOIN club_sponsor_negotiation N ON N.offer_id=O.id
			SET N.status='cancelled',N.updated_at=$now,O.status=IF(O.expires_at>$now,'open','expired'),O.updated_at=$now
			WHERE O.status='negotiating' AND N.status IN ('active','countered','final') AND N.club_id=" . (int) $clubId . ' AND N.id=' . (int) $negotiationId);
	}

	public static function extendContract(WebSoccer $websoccer, DbConnection $db, $clubId, $contractId) {
		$res = $db->querySelect('C.*,S.name', self::T_CONTRACT . ' AS C INNER JOIN ' . self::T_SPONSOR . ' AS S ON S.id=C.sponsor_id', 'C.id=%d AND C.club_id=%d AND C.active=1', array((int) $contractId, (int) $clubId), 1);
		$contract = $res->fetch_array();
		$res->free();
		if (!$contract) throw new Exception(getMessage('sponsor_contract_not_found'));
		if ((int) $contract['remaining_seasons'] > 1) throw new BusinessRuleException('Verlängerungen können in der letzten Vertragssaison vereinbart werden.');
		if (self::hasPendingRenewal($db, (int) $contractId)) throw new BusinessRuleException('Für diesen Vertrag ist bereits eine Verlängerung vorgemerkt.');
		$existing = $db->querySelect('id', self::T_OFFER, "contract_id=%d AND source='renewal' AND status IN ('open','negotiating') AND expires_at>%d", array((int) $contractId, getNowAsTimestamp()), 1);
		$row = $existing->fetch_array();
		$existing->free();
		if ($row) return self::startNegotiation($db, $clubId, (int) $row['id']);
		$offer = array();
		$profile = SponsorCenterService::profiles($db, [(int) $contract['sponsor_id']]);
		$context = self::getClubExpectationContext($websoccer, $db, $clubId);
		$satisfaction = SponsorCenterService::satisfaction($contract, $context, $profile[(int) $contract['sponsor_id']] ?? [])['score'];
		$renewalFactor = max(0.88, min(1.12, 0.92 + ($satisfaction / 500)));
		foreach (self::$moneyFields as $field) $offer[$field] = (string) self::roundMoney(max(0, (int) ($contract[$field] ?? 0)) * $renewalFactor);
		$calculated = self::calculateOfferProfile($offer);
		$offer += array('club_id' => (string) (int) $clubId, 'sponsor_id' => (string) (int) $contract['sponsor_id'], 'slot_type' => (string) $contract['slot_type'], 'slot_index' => (string) (int) $contract['slot_index'], 'source' => 'renewal', 'contract_id' => (string) (int) $contractId, 'status' => 'open', 'target_placement' => (string) max(1, (int) ($contract['target_placement'] ?? 5)), 'min_contract_seasons' => '1', 'max_contract_seasons' => '10', 'offered_seasons' => (string) max(1, min(10, (int) ($contract['agreed_seasons'] ?? 3))), 'offer_style' => (string) $calculated['style'], 'negotiation_profile' => self::normalizeNegotiationProfile($contract['negotiation_profile'] ?? 'normal'), 'risk_score' => (string) $calculated['risk_score'], 'realistic_amount' => (string) $calculated['realistic_amount'], 'maximum_amount' => (string) $calculated['maximum_amount'], 'deal_score' => (string) max(0, min(32767, (int) round(($calculated['realistic_amount'] / max(1, $calculated['base_amount'])) * 1000 - $calculated['risk_score'] * 4 + $satisfaction * 2))), 'available_at' => (string) getNowAsTimestamp(), 'expires_at' => (string) (getNowAsTimestamp() + max(7, (int) getConfig('sponsor_offer_duration_days', 7)) * 86400), 'cooldown_until' => '0', 'created_at' => (string) getNowAsTimestamp(), 'updated_at' => (string) getNowAsTimestamp());
		$db->queryInsert($offer, self::T_OFFER);
		return self::startNegotiation($db, $clubId, (int) $db->getLastInsertedId());
	}

	public static function cancelContract(WebSoccer $websoccer, DbConnection $db, $clubId, $contractId) {
		$clubId = (int) $clubId;
		$db->connection->begin_transaction();
		try {
			$db->connection->query("SELECT id FROM verein WHERE id=$clubId FOR UPDATE")->free();
			self::endContract($websoccer, $db, $clubId, (int) $contractId);
			$db->connection->commit();
		} catch (Throwable $error) {
			$db->connection->rollback();
			throw $error;
		}
	}

	private static function endContract(WebSoccer $websoccer, DbConnection $db, int $clubId, int $contractId): void {
		$res = $db->querySelect('*', self::T_CONTRACT, 'id=%d AND club_id=%d AND active=1', array((int) $contractId, (int) $clubId), 1);
		$contract = $res->fetch_array();
		$res->free();
		if (!$contract) throw new Exception(getMessage('sponsor_contract_not_found'));
		if (self::hasPendingRenewal($db, (int) $contractId)) throw new BusinessRuleException('Für diese Partnerschaft ist bereits eine Verlängerung vereinbart.');
		$penalty = max(0, (int) $contract['cancel_penalty']);
		if ($penalty > 0) {
			BankAccountDataService::bookDebit($websoccer, $db, $clubId, $penalty, 'sponsor_cancel_penalty_subject',
				(string) getConfig('projectname', 'Konzept FM'), [
					'source_system' => 'sponsoring', 'reference_type' => 'sponsor_contract', 'reference_id' => $contractId,
					'season_id' => self::currentSeasonIdForClub($db, $clubId), 'idempotency_key' => 'sponsor-center/cancel/' . $contractId,
				], true);
		}
		$db->queryUpdate(array('active' => '0', 'remaining_seasons' => '0', 'ended_at' => (string) getNowAsTimestamp()), self::T_CONTRACT, 'id=%d', (int) $contractId);
		if ((string) $contract['slot_type'] === 'main') $db->connection->query("UPDATE `verein` SET `sponsor_id`=NULL,`sponsor_spiele`=0 WHERE `id`=" . (int) $clubId . " AND `sponsor_id`=" . (int) $contract['sponsor_id']);
	}

	public static function creditSeasonBaseForLeagueSeason(WebSoccer $websoccer, DbConnection $db, $seasonId, $leagueId) {
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		$db->connection->query("UPDATE club_sponsor_contract C JOIN club_sponsor_contract P ON P.id=C.renewed_contract_id
			JOIN verein V ON V.id=C.club_id JOIN saison S ON S.id=$seasonId AND S.liga_id=V.liga_id AND S.beendet='0'
			SET C.active=1,C.start_season_id=$seasonId,V.sponsor_id=IF(C.slot_type='main',C.sponsor_id,V.sponsor_id)
			WHERE C.active=2 AND P.active=0 AND P.remaining_seasons=0 AND S.id>P.start_season_id AND V.liga_id=$leagueId");
		$res = $db->querySelect('C.*,S.name', self::T_CONTRACT . ' AS C INNER JOIN verein AS V ON V.id=C.club_id INNER JOIN ' . self::T_SPONSOR . ' AS S ON S.id=C.sponsor_id', 'C.active=1 AND V.liga_id=%d AND C.start_season_id<=%d', [$leagueId, $seasonId]);
		$paid = 0;
		while ($contract = $res->fetch_array()) {
			$base=SponsorCenterService::baseForSeason($db,$contract,$leagueId);
			if (self::creditIncome($websoccer,$db,$contract,$seasonId,0,'base','base:'.$contract['id'].':'.$seasonId,$base)) $paid++;
		}
		$res->free();
		return $paid;
	}

	public static function creditMatchSponsorPayouts(WebSoccer $websoccer, DbConnection $db, $teamId, $isHomeTeam, $isWinner, $isDraw, $goalsFor, $goalsAgainst, $matchType, $matchId = 0) {
		$contracts = self::getActiveContractsByClubId($websoccer, $db, $teamId);
		if (!count($contracts)) return false;
		$type = strtolower(trim((string) $matchType));
		if (strpos($type, 'freund') !== false || strpos($type, 'friendly') !== false) return true;
		$official = $type === 'ligaspiel' || $type === 'league' || strpos($type, 'pokal') !== false || strpos($type, 'cup') !== false || strpos($type, 'champions') !== false || strpos($type, 'europa') !== false || strpos($type, 'international') !== false;
		if (!$official) return true;
		$seasonId = self::currentSeasonIdForClub($db, $teamId);
		$matchId = (int) $matchId;
		$matchDate = 0;
		if ($matchId > 0) {
			$fixture = $db->querySelect('M.datum,M.saison_id,(S.liga_id=V.liga_id) AS own_league',
				'spiel M LEFT JOIN saison S ON S.id=M.saison_id JOIN verein V ON V.id=' . (int) $teamId,
				'M.id=%d', $matchId, 1);
			$match = $fixture->fetch_array();
			$fixture->free();
			if (!empty($match['own_league'])) $seasonId = (int) $match['saison_id'];
			$matchDate = (int) ($match['datum'] ?? 0);
		} else {
			$matchId = abs(crc32($teamId . '|' . $type . '|' . $goalsFor . '|' . $goalsAgainst . '|' . getNowAsTimestamp())) % 2147483647;
		}
		foreach ($contracts as $contract) {
			if (($seasonId && (int) $contract['start_season_id'] > $seasonId)
				|| ($matchDate && $matchDate < (int) $contract['created_at'])) continue;
			$amount = max(0, (int) $contract['b_spiel']) + ($isHomeTeam ? max(0, (int) $contract['b_heimzuschlag']) : 0);
			$amount += $isDraw ? max(0, (int) $contract['bonus_draw']) : ($isWinner ? max(0, (int) $contract['b_sieg']) : max(0, (int) $contract['bonus_loss']));
			$amount += max(0, (int) $contract['bonus_goal']) * max(0, (int) $goalsFor);
			if ((int) $goalsAgainst === 0) $amount += max(0, (int) $contract['bonus_clean_sheet']);
			self::creditIncome($websoccer, $db, $contract, $seasonId, $matchId, 'match', 'match:' . (int) $contract['id'] . ':' . $matchId, $amount);
			if (strpos($type, 'champions') !== false) {
				self::creditIncome($websoccer, $db, $contract, $seasonId, $matchId, 'international', 'international:' . (int) $contract['id'] . ':' . $seasonId, (int) $contract['bonus_international']);
				self::creditIncome($websoccer, $db, $contract, $seasonId, $matchId, 'champions_league', 'cl:' . (int) $contract['id'] . ':' . $seasonId, (int) $contract['bonus_cl']);
			} elseif (strpos($type, 'europa') !== false) {
				self::creditIncome($websoccer, $db, $contract, $seasonId, $matchId, 'international', 'international:' . (int) $contract['id'] . ':' . $seasonId, (int) $contract['bonus_international']);
				self::creditIncome($websoccer, $db, $contract, $seasonId, $matchId, 'europa_league', 'el:' . (int) $contract['id'] . ':' . $seasonId, (int) $contract['bonus_el']);
			} elseif ((strpos($type, 'pokal') !== false || strpos($type, 'cup') !== false) && $isWinner) self::creditIncome($websoccer, $db, $contract, $seasonId, $matchId, 'cup', 'cup:' . (int) $contract['id'] . ':' . $seasonId, (int) $contract['bonus_cup']);
		}
		return true;
	}

	public static function settleSeasonBonusesForLeague(WebSoccer $websoccer, DbConnection $db, $seasonId, $leagueId, bool $withinTransaction = false) {
		$res = $db->querySelect('C.*,S.name,V.id AS club_id', self::T_CONTRACT . ' AS C INNER JOIN verein AS V ON V.id=C.club_id INNER JOIN ' . self::T_SPONSOR . ' AS S ON S.id=C.sponsor_id', 'C.active=1 AND V.liga_id=%d', (int) $leagueId);
		$paid = 0;
		while ($contract = $res->fetch_array()) {
			$rank = (int) TeamsDataService::getTableRankOfTeam($websoccer, $db, (int) $contract['club_id']);
			if ($rank === 1 && self::creditIncome($websoccer, $db, $contract, $seasonId, 0, 'championship', 'champion:' . (int) $contract['id'] . ':' . (int) $seasonId, (int) $contract['b_meisterschaft'], $withinTransaction)) $paid++;
			if ($rank > 0 && $rank <= max(1, (int) $contract['target_placement']) && self::creditIncome($websoccer, $db, $contract, $seasonId, 0, 'table_target', 'table:' . (int) $contract['id'] . ':' . (int) $seasonId, (int) $contract['bonus_top5'], $withinTransaction)) $paid++;
			$delta = $rank > 0 && $rank <= max(1, (int) $contract['target_placement']) ? 8 : -6;
			$db->connection->query("UPDATE `" . self::T_CONTRACT . "` SET satisfaction=GREATEST(0,LEAST(100,satisfaction+" . (int) $delta . ")) WHERE id=" . (int) $contract['id']);
		}
		$res->free();
		return $paid;
	}

	private static function creditIncome(WebSoccer $websoccer, DbConnection $db, array $contract, $seasonId, $matchId, $incomeType, $eventKey, $amount, bool $withinTransaction = false) {
		$amount = max(0, (int) $amount);
		if ($amount < 1) return false;
		$sql = "INSERT IGNORE INTO `" . self::T_INCOME . "` (`contract_id`,`club_id`,`season_id`,`match_id`,`income_type`,`amount`,`event_key`,`created_at`) VALUES (" . (int) $contract['id'] . ',' . (int) $contract['club_id'] . ',' . (int) $seasonId . ',' . (int) $matchId . ",'" . $db->connection->real_escape_string((string) $incomeType) . "'," . $amount . ",'" . $db->connection->real_escape_string(substr((string) $eventKey, 0, 96)) . "'," . getNowAsTimestamp() . ')';
		if (!$withinTransaction) $db->connection->begin_transaction();
		try {
			$clubId = (int) $contract['club_id'];
			$db->connection->query("SELECT id FROM verein WHERE id=$clubId FOR UPDATE")->free();
			$db->connection->query($sql);
			if ($db->connection->affected_rows < 1) {
				if (!$withinTransaction) $db->connection->commit();
				return false;
			}
			BankAccountDataService::bookCredit($websoccer, $db, $clubId, $amount,
				$incomeType === 'base' ? 'sponsor_base_season_subject' : 'match_sponsorpayment_subject',
				(string) ($contract['name'] ?? 'Sponsor'), [
					'source_system' => 'sponsoring', 'reference_type' => 'sponsor_contract',
					'reference_id' => (int) $contract['id'], 'season_id' => (int) $seasonId,
					'idempotency_key' => 'sponsor-center/' . $eventKey,
				], true);
			$guaranteed = $incomeType === 'base' ? $amount : 0;
			$bonus = $incomeType === 'base' ? 0 : $amount;
			$db->connection->query("UPDATE club_sponsor_contract SET guaranteed_income_paid=guaranteed_income_paid+$guaranteed,
				bonus_income_paid=bonus_income_paid+$bonus,total_income_paid=total_income_paid+$amount WHERE id=" . (int) $contract['id']);
			if (!$withinTransaction) $db->connection->commit();
			return true;
		} catch (Throwable $error) {
			if (!$withinTransaction) $db->connection->rollback();
			throw $error;
		}
	}

	public static function decreaseContractSeasonsForLeague(DbConnection $db, $leagueId, int $seasonId) {
		if (!$seasonId) return 0;
		$res = $db->querySelect('C.id,C.club_id,C.sponsor_id,C.slot_type,C.remaining_seasons', self::T_CONTRACT . ' AS C INNER JOIN verein AS V ON V.id=C.club_id',
			'C.active=1 AND V.liga_id=%d AND C.start_season_id<=%d AND C.last_elapsed_season_id<%d', [(int) $leagueId, $seasonId, $seasonId]);
		$count = 0;
		while ($row = $res->fetch_array()) {
			$remaining = max(0, (int) $row['remaining_seasons'] - 1);
			$contractId = (int) $row['id'];
			$ended = $remaining ? '' : ', active=0, ended_at=' . getNowAsTimestamp();
			$db->connection->query("UPDATE club_sponsor_contract SET remaining_seasons=$remaining,last_elapsed_season_id=$seasonId$ended
				WHERE id=$contractId AND active=1 AND last_elapsed_season_id<$seasonId");
			if ($db->connection->affected_rows < 1) continue;
			if ($remaining < 1 && (string) $row['slot_type'] === 'main') $db->connection->query("UPDATE `verein` SET `sponsor_id`=NULL,`sponsor_spiele`=0 WHERE `id`=" . (int) $row['club_id'] . " AND `sponsor_id`=" . (int) $row['sponsor_id']);
			$count++;
		}
		$res->free();
		return $count;
	}

	public static function generateSponsorPoolForLeague(DbConnection $db, $leagueId) {
		return (int) $leagueId > 0 ? self::ensureCanonicalSponsorPool($db) : 0;
	}

	public static function negotiationTemperamentForSponsor($sponsorId) {
		return (abs(crc32('sponsor_negotemp|' . (int) $sponsorId)) % 25) - 12;
	}

	private static function normalizeSlotType($slotType) {
		$slotType = strtolower(trim((string) $slotType));
		return in_array($slotType, self::$slotTypes, true) ? $slotType : '';
	}

	private static function normalizeNegotiationProfile($profile) {
		$profile = strtolower(trim((string) $profile));
		return in_array($profile, array('conservative', 'normal', 'generous'), true) ? $profile : 'normal';
	}

	private static function currentSeasonIdForClub(DbConnection $db, $clubId) {
		$res = $db->querySelect('S.id', 'saison AS S INNER JOIN verein AS V ON V.liga_id=S.liga_id', "V.id=%d AND S.beendet='0' ORDER BY S.id DESC", (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['id'] ?? 0);
	}

	public static function notifyClubsAboutNewSponsorOffers(WebSoccer $websoccer, DbConnection $db) {
		if (!class_exists('NotificationsDataService')) return;
		$res = $db->querySelect('id,user_id', 'verein', "status='1' AND nationalteam='0' AND user_id>0");
		while ($club = $res->fetch_array()) {
			$clubId = (int) $club['id'];
			if (!self::canClubChooseSponsors($websoccer, $db, $clubId)) continue;
			$count = 0;
			$offerCards = [];
			$activeContracts = [];
			foreach (self::getActiveContractsByClubId($websoccer,$db,$clubId) as $contract) {
				$activeContracts[$contract['slot_type']][(int)$contract['slot_index']] = $contract;
			}
			$open = self::getOpenSlotsByClubId($db, $clubId);
			foreach (self::$slotTypes as $type) {
				if (empty($open[$type])) continue;
				$offers = self::getSponsorOffersForSlot($websoccer, $db, $clubId, $type);
				$count += count($offers);
				foreach ($offers as $offer) {
					$previous = $activeContracts[$type][(int)$offer['slot_index']] ?? [];
					$offerCards[] = [
						'id'=>(int)$offer['id'], 'name'=>(string)$offer['name'], 'logo'=>basename((string)$offer['picture']),
						'slot'=>$type, 'seasons'=>(int)$offer['offered_seasons'], 'guaranteed'=>(int)$offer['base_amount'],
						'deadline'=>(int)$offer['expires_at'],
						'comparison'=>$previous ? ['name'=>$previous['name'],'base'=>(int)$previous['base_amount']] : null,
						'bonuses'=>array_filter(['Siegprämie'=>(int)$offer['b_sieg'],'Platzierungsprämie'=>(int)$offer['bonus_top5'],
							'Internationale Prämie'=>(int)$offer['bonus_international'],'Pokalprämie'=>(int)$offer['bonus_cup']]),
					];
				}
			}
			$stateRes = $db->querySelect('*', self::T_NOTIFY, 'club_id=%d', $clubId, 1);
			$state = $stateRes->fetch_array();
			$stateRes->free();
			$previous = (int) ($state['last_offer_count'] ?? 0);
			$now = getNowAsTimestamp();
			if ($state) $db->queryUpdate(array('last_offer_count' => (string) $count), self::T_NOTIFY, 'club_id=%d', $clubId);
			else $db->queryInsert(array('club_id' => (string) $clubId, 'last_offer_count' => (string) $count, 'last_notified_at' => '0'), self::T_NOTIFY);
			if ($count > $previous && ($now - (int) ($state['last_notified_at'] ?? 0)) >= 3600) {
				NotificationsDataService::createNotification($websoccer, $db, (int) $club['user_id'], 'sponsor_notification_new_offers', array('count' => (string) $count, 'mail_offers' => $offerCards), 'sponsor', 'sponsor', null, $clubId);
				$db->queryUpdate(array('last_notified_at' => (string) $now), self::T_NOTIFY, 'club_id=%d', $clubId);
			}
		}
		$res->free();
	}
}

?>
