<?php
/******************************************************
 * Spieler neu anlegen und direkt eine Auktion dafür erstellen (ein Formular).
 ******************************************************/

$mainTitle = getMessage('player-auction-create_navlabel');

$page = array();
if (isset($adminpage) && isset($adminpage[$site])) {
	$page = json_decode($adminpage[$site], true);
}
if (!is_array($page)) {
	$page = array();
}
$permRole = isset($page['permissionrole']) ? $page['permissionrole'] : 'r_daten';
if (!$admin['r_admin'] && !$admin['r_demo'] && (!strlen($permRole) || empty($admin[$permRole]))) {
	throw new Exception(getMessage('error_access_denied'));
}
if (class_exists('PlayerGlobalAttributeService')) {
	try {
		PlayerGlobalAttributeService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}

if (!function_exists('playerAuctionCreateTxt')) {
	function playerAuctionCreateTxt($key, $fallback) {
		$txt = getMessage($key);
		if (!is_string($txt) || $txt === '' || strpos($txt, '???') === 0) {
			return (string) $fallback;
		}
		return $txt;
	}
}

if (!function_exists('playerAuctionCreateSalaryFromMarktwert')) {
	function playerAuctionCreateSalaryFromMarktwert($marktwert, $strength) {
		$mv = max(0, (int) $marktwert);
		$str = max(1, (int) $strength);
		if (class_exists('TransfermarktImportService')) {
			return TransfermarktImportService::computeImportedPlayerSalary('first', $str, $mv, 10000);
		}
		return max(2000, (int) round($mv * 0.0035));
	}
}

if (!function_exists('playerAuctionCreateExtractTmData')) {
	/**
	 * @return array<string,mixed>
	 */
	function playerAuctionCreateExtractTmData($tmUrl) {
		$tmUrl = trim((string) $tmUrl);
		if ($tmUrl === '') {
			throw new Exception('Transfermarkt-Link fehlt.');
		}
		if (!class_exists('TransfermarktImportService')) {
			throw new Exception('TransfermarktImportService nicht verfügbar.');
		}
		$fetch = TransfermarktImportService::fetchUrl($tmUrl);
		$html = (string) ($fetch['html'] ?? '');
		if ($html === '') {
			throw new Exception('Transfermarkt-Seite konnte nicht geladen werden.');
		}

		$tm = TransfermarktImportService::parsePlayerProfileBundleFromHtml($html);
		$vorname = trim((string) ($tm['vorname'] ?? ''));
		$nachname = trim((string) ($tm['nachname'] ?? ''));
		if ($vorname === '' && $nachname === '') {
			throw new Exception('Spielername auf Transfermarkt nicht gefunden.');
		}
		if ($nachname === '' || $nachname === '-') {
			$nachname = $vorname;
			$vorname = '-';
		}

		$position = (string) ($tm['position'] ?? 'Mittelfeld');
		$positionMain = (string) ($tm['position_main'] ?? 'ZM');
		$positionSecond = trim((string) ($tm['position_second'] ?? ''));
		$positionThird = trim((string) ($tm['position_third'] ?? ''));
		$marktwert = max(0, (int) ($tm['marktwert'] ?? 0));
		$nation = trim((string) ($tm['nation'] ?? ''));
		$nations = isset($tm['nations']) && is_array($tm['nations']) ? $tm['nations'] : array();
		$birthday = (string) ($tm['geburtstag'] ?? '');
		$height = (int) ($tm['groesse'] ?? 0);
		$portraitUrl = trim((string) ($tm['tm_picture_url'] ?? ''));
		$starkerFuss = trim((string) ($tm['starker_fuss'] ?? ''));

		$strengthPack = TransfermarktImportService::strengthsFromMarktwert((int) $marktwert);
		$baseStrength = (int) ($strengthPack['w_staerke'] ?? 55);
		$contractSalary = playerAuctionCreateSalaryFromMarktwert($marktwert, $baseStrength);
		$corridor = MarketValueStrengthSystemService::getStrengthCorridorForMv((int) $marktwert, false);
		$pa = PlayerAttributeDefinitionService::generateSlotsInCorridor($positionMain, $corridor[0], $corridor[1]);
		$gaCols = array();
		if (class_exists('PlayerGlobalAttributeService')) {
			$gaCols = PlayerGlobalAttributeService::buildColumnsFromInput(array(
				'base_strength' => (int) ($strengthPack['w_staerke'] ?? 50)
			), $positionMain, (int) $marktwert);
		}

		$languageMother = '';
		$languageForeign1 = '';
		$languageForeign1Level = 0;
		if (class_exists('LanguagesDataService')) {
			$languageMother = LanguagesDataService::normalizeNationToLanguageCode($nation !== '' ? $nation : 'Deutschland');
			for ($ni = 0; $ni < count($nations); $ni++) {
				$candidate = LanguagesDataService::normalizeNationToLanguageCode((string) $nations[$ni]);
				if ($candidate !== '' && $candidate !== $languageMother) {
					$languageForeign1 = $candidate;
					$languageForeign1Level = 3;
					break;
				}
			}
		}

		$out = array(
			'vorname' => $vorname,
			'nachname' => $nachname,
			'nation' => $nation !== '' ? $nation : 'Deutschland',
			'marktwert' => max(0, (int) $marktwert),
			'geburtstag' => $birthday,
			'position' => $position,
			'position_main' => $positionMain,
			'position_second' => $positionSecond,
			'position_third' => $positionThird,
			'groesse' => ($height >= 140 && $height <= 220) ? $height : '',
			'starker_fuss' => $starkerFuss,
			'tm_picture_url' => $portraitUrl,
			'w_frische' => isset($strengthPack['w_frische']) ? (int) $strengthPack['w_frische'] : 90,
			'w_zufriedenheit' => isset($strengthPack['w_zufriedenheit']) ? (int) $strengthPack['w_zufriedenheit'] : 80,
			'w_selbstvertrauen' => max(30, min(95, (int) (isset($strengthPack['w_staerke']) ? $strengthPack['w_staerke'] : 55))),
			'vertrag_spiele' => 3,
			'vertrag_gehalt' => $contractSalary,
			'vertrag_torpraemie' => 0,
			'vertrag_einsatzpraemie' => 0,
			'vertrag_vorlagenpraemie' => 0,
			'vertrag_titelpraemie' => 0,
			'vertrag_zu_null_praemie' => 0,
			'vertrag_ausstiegsklausel' => 0,
			'contract_matches' => 3,
			'contract_salary' => $contractSalary,
			'contract_goalbonus' => 0,
			'contract_appearance_bonus' => 0,
			'contract_assist_bonus' => 0,
			'contract_title_bonus' => 0,
			'contract_clean_sheet_bonus' => 0,
			'contract_release_clause' => 0,
			'language_mother' => $languageMother,
			'language_foreign1' => $languageForeign1,
			'language_foreign1_level' => $languageForeign1Level,
		);
		for ($i = 1; $i <= 8; $i++) {
			$key = 'pa_' . $i;
			$out[$key] = isset($pa[$key]) ? (int) $pa[$key] : '';
		}
		if (is_array($gaCols) && count($gaCols)) {
			foreach ($gaCols as $k => $v) {
				$out[$k] = (int) $v;
			}
		}
		return $out;
	}
}

if (!function_exists('playerAuctionCreateApplyMarketvalueRecalc')) {
	function playerAuctionCreateApplyMarketvalueRecalc(array &$targetPost) {
		$mv = isset($targetPost['marktwert']) ? max(0, (int) $targetPost['marktwert']) : 0;
		$positionMain = isset($targetPost['position_main']) ? trim((string) $targetPost['position_main']) : '';
		if ($positionMain === '') {
			$positionGroup = isset($targetPost['position']) ? trim((string) $targetPost['position']) : 'Mittelfeld';
			$positionMain = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($positionGroup);
			$targetPost['position_main'] = $positionMain;
		}
		$strengthPack = TransfermarktImportService::strengthsFromMarktwert($mv);
		$corridor = MarketValueStrengthSystemService::getStrengthCorridorForMv($mv, false);
		$pa = PlayerAttributeDefinitionService::generateSlotsInCorridor($positionMain, $corridor[0], $corridor[1]);
		for ($i = 1; $i <= 8; $i++) {
			$key = 'pa_' . $i;
			$targetPost[$key] = isset($pa[$key]) ? (int) $pa[$key] : '';
		}
		$targetPost['w_frische'] = isset($strengthPack['w_frische']) ? (int) $strengthPack['w_frische'] : 90;
		$targetPost['w_zufriedenheit'] = isset($strengthPack['w_zufriedenheit']) ? (int) $strengthPack['w_zufriedenheit'] : 80;
		$targetPost['w_selbstvertrauen'] = max(30, min(95, (int) (isset($strengthPack['w_staerke']) ? $strengthPack['w_staerke'] : 55)));
		$baseSalary = playerAuctionCreateSalaryFromMarktwert($mv, (int) (isset($strengthPack['w_staerke']) ? $strengthPack['w_staerke'] : 55));
		$targetPost['vertrag_gehalt'] = $baseSalary;
		$targetPost['contract_salary'] = $baseSalary;
		if (class_exists('PlayerGlobalAttributeService')) {
			$gaCols = PlayerGlobalAttributeService::buildColumnsFromInput(array(
				'base_strength' => (int) (isset($strengthPack['w_staerke']) ? $strengthPack['w_staerke'] : 55)
			), $positionMain, $mv);
			if (is_array($gaCols)) {
				foreach ($gaCols as $k => $v) {
					$targetPost[$k] = (int) $v;
				}
			}
		}
	}
}

if (!function_exists('playerAuctionCreateExtractFmInsideData')) {
}

$auctionTemplates = array();
$templateTableResult = @$db->connection->query("SHOW TABLES LIKE 'player_auction_template'");
$hasAuctionTemplateTable = $templateTableResult && (int) $templateTableResult->num_rows > 0;
if ($templateTableResult) {
	$templateTableResult->free();
}
if ($hasAuctionTemplateTable) {
	$templateResult = $db->querySelect('*', 'player_auction_template', 'active = 1 ORDER BY name ASC');
	while ($templateRow = $templateResult->fetch_array()) {
		$auctionTemplates[] = $templateRow;
	}
	$templateResult->free();
}

if ($action === 'load_tm_player' && isset($_POST['player_auction_tm_prefill_token'])) {
	try {
		$tmUrl = isset($_POST['tm_player_url']) ? trim((string) $_POST['tm_player_url']) : '';
		$prefill = playerAuctionCreateExtractTmData($tmUrl);
		foreach ($prefill as $k => $v) {
			$_POST[$k] = $v;
		}
		$_POST['tm_player_url'] = $tmUrl;
		echo createSuccessMessage(getMessage('alert_save_success'), playerAuctionCreateTxt('player_auction_create_tm_loaded', 'Transfermarkt-Daten wurden geladen und in das Formular übernommen.'), true);
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), $e->getMessage(), true);
	}
}

if ($action === 'recalc_from_marktwert' && isset($_POST['player_auction_marketvalue_recalc_token'])) {
	try {
		playerAuctionCreateApplyMarketvalueRecalc($_POST);
		echo createSuccessMessage(getMessage('alert_save_success'), 'Werte wurden aus Marktwert und Position neu berechnet.', true);
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), $e->getMessage(), true);
	}
}

if ($action === 'save_auction_player' && isset($_POST['player_auction_create_token'])) {

	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {

		try {

			$vorname = isset($_POST['vorname']) ? trim($_POST['vorname']) : '';
			$nachname = isset($_POST['nachname']) ? trim($_POST['nachname']) : '';
			if (!strlen($vorname) || !strlen($nachname)) {
				throw new Exception(getMessage('player_auction_create_err_names'));
			}

			$position = isset($_POST['position']) ? trim($_POST['position']) : 'Mittelfeld';
			$nation = isset($_POST['nation']) ? trim($_POST['nation']) : 'Deutschland';
			if (!strlen($nation)) {
				throw new Exception(sprintf(getMessage('validationerror_required'), getMessage('entity_player_nation')));
			}

			$wFrische = isset($_POST['w_frische']) ? (int) $_POST['w_frische'] : 80;
			$wZuf = isset($_POST['w_zufriedenheit']) ? (int) $_POST['w_zufriedenheit'] : 80;
			$wSelbst = isset($_POST['w_selbstvertrauen']) ? (int) $_POST['w_selbstvertrauen'] : 50;
			$wSelbst = max(1, min(100, $wSelbst));

			$marktwertRaw = isset($_POST['marktwert']) ? trim((string) $_POST['marktwert']) : '';
			$marktwert = strlen($marktwertRaw) ? (int) $marktwertRaw : 0;
			$vereinId = isset($_POST['verein_id']) ? trim($_POST['verein_id']) : '';
			$kunstname = isset($_POST['kunstname']) ? trim($_POST['kunstname']) : '';

			$geburtstagDb = '';
			if (isset($_POST['geburtstag']) && strlen(trim($_POST['geburtstag']))) {
				$gd = DateTime::createFromFormat(getConfig('date_format'), trim($_POST['geburtstag']));
				if (!$gd) {
					throw new Exception(getMessage('player_auction_create_err_birthday'));
				}
				$geburtstagDb = $gd->format('Y-m-d');
			}

			$positionMain = isset($_POST['position_main']) ? trim($_POST['position_main']) : '';
			$allowedMain = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
			if (strlen($positionMain) && !in_array($positionMain, $allowedMain, true)) {
				$positionMain = '';
			}

			$positionSecond = isset($_POST['position_second']) ? trim((string) $_POST['position_second']) : '';
			if (strlen($positionSecond) && !in_array($positionSecond, $allowedMain, true)) {
				$positionSecond = '';
			}

			$positionThird = isset($_POST['position_third']) ? trim((string) $_POST['position_third']) : '';
			if (strlen($positionThird) && !in_array($positionThird, $allowedMain, true)) {
				$positionThird = '';
			}

			$groesse = isset($_POST['groesse']) && (int) $_POST['groesse'] > 0 ? (int) $_POST['groesse'] : mt_rand(165, 198);
			$starkerFuss = isset($_POST['starker_fuss']) ? trim($_POST['starker_fuss']) : '';
			$allowedFuss = array('links', 'rechts', 'beidfuessig');
			if (!strlen($starkerFuss) || !in_array($starkerFuss, $allowedFuss, true)) {
				$starkerFuss = (mt_rand(1, 100) <= 5 ? 'beidfuessig' : (mt_rand(1, 100) <= 35 ? 'links' : 'rechts'));
			}

			$vertragSpiele = isset($_POST['vertrag_spiele']) ? (int) $_POST['vertrag_spiele'] : 3;
			$vertragSpiele = max(1, min(5, $vertragSpiele));
			$vertragGehalt = isset($_POST['vertrag_gehalt']) ? (int) $_POST['vertrag_gehalt'] : 10000;
			$vertragTor = isset($_POST['vertrag_torpraemie']) ? (int) $_POST['vertrag_torpraemie'] : 0;
			$vertragEinsatz = isset($_POST['vertrag_einsatzpraemie']) ? (int) $_POST['vertrag_einsatzpraemie'] : 0;
			$vertragVorlage = isset($_POST['vertrag_vorlagenpraemie']) ? (int) $_POST['vertrag_vorlagenpraemie'] : 0;
			$vertragTitel = isset($_POST['vertrag_titelpraemie']) ? (int) $_POST['vertrag_titelpraemie'] : 0;
			$vertragZuNull = isset($_POST['vertrag_zu_null_praemie']) ? (int) $_POST['vertrag_zu_null_praemie'] : 0;
			$vertragKlausel = isset($_POST['vertrag_ausstiegsklausel']) ? (int) $_POST['vertrag_ausstiegsklausel'] : 0;

			$dateObjStart = DateTime::createFromFormat(getConfig('date_format') . ', H:i',
				$_POST['start_ts_date'] . ', ' . $_POST['start_ts_time']);
			$dateObjEnd = DateTime::createFromFormat(getConfig('date_format') . ', H:i',
				$_POST['end_ts_date'] . ', ' . $_POST['end_ts_time']);
			if (!$dateObjStart || !$dateObjEnd) {
				throw new Exception(getMessage('player_auction_create_err_datetime'));
			}
			$startTs = $dateObjStart->getTimestamp();
			$endTs = $dateObjEnd->getTimestamp();
			if ($endTs <= $startTs) {
				throw new Exception(getMessage('player_auction_create_err_end_before_start'));
			}

			$minBid = isset($_POST['min_bid']) ? (int) $_POST['min_bid'] : 0;
			$maxBid = isset($_POST['max_bid']) ? (int) $_POST['max_bid'] : 0;
			$cMatches = isset($_POST['contract_matches']) ? (int) $_POST['contract_matches'] : $vertragSpiele;
			$cMatches = max(1, min(5, $cMatches));
			$cSalary = isset($_POST['contract_salary']) ? (int) $_POST['contract_salary'] : $vertragGehalt;
			$cGoal = isset($_POST['contract_goalbonus']) ? (int) $_POST['contract_goalbonus'] : $vertragTor;
			$cAppearance = isset($_POST['contract_appearance_bonus']) ? (int) $_POST['contract_appearance_bonus'] : $vertragEinsatz;
			$cAssist = isset($_POST['contract_assist_bonus']) ? (int) $_POST['contract_assist_bonus'] : $vertragVorlage;
			$cTitle = isset($_POST['contract_title_bonus']) ? (int) $_POST['contract_title_bonus'] : $vertragTitel;
			$cCleanSheet = isset($_POST['contract_clean_sheet_bonus']) ? (int) $_POST['contract_clean_sheet_bonus'] : $vertragZuNull;
			$cReleaseClause = isset($_POST['contract_release_clause']) ? (int) $_POST['contract_release_clause'] : $vertragKlausel;
			$auctionStatus = isset($_POST['auction_status']) ? trim($_POST['auction_status']) : 'scheduled';
			$auctionType = isset($_POST['auction_type']) ? trim((string) $_POST['auction_type']) : 'standard';
			if (!in_array($auctionType, array('standard', 'deadline', 'hold24', 'undercover'), true)) {
				$auctionType = 'standard';
			}
			$isHighlight = !empty($_POST['is_highlight']) ? 1 : 0;
			$showInStudio = !empty($_POST['show_in_studio']) ? 1 : 0;
			$holdHours = max(1, min(72, isset($_POST['hold_hours']) ? (int) $_POST['hold_hours'] : 24));
			$revealNationHours = max(0, min(168, isset($_POST['reveal_nation_hours']) ? (int) $_POST['reveal_nation_hours'] : 48));
			$revealClubHours = max(0, min(168, isset($_POST['reveal_club_hours']) ? (int) $_POST['reveal_club_hours'] : 24));
			$revealStrengthHours = max(0, min(168, isset($_POST['reveal_strength_hours']) ? (int) $_POST['reveal_strength_hours'] : 12));
			$revealPlayerHours = max(0, min(168, isset($_POST['reveal_player_hours']) ? (int) $_POST['reveal_player_hours'] : 6));

			$pictureValue = '';
			$tmPictureUrl = isset($_POST['tm_picture_url']) ? trim((string) $_POST['tm_picture_url']) : '';
			if (isset($_FILES['picture']) && isset($_FILES['picture']['tmp_name']) && strlen($_FILES['picture']['tmp_name'])) {
				$pictureValue = md5('player-' . getNowAsTimestamp());
				$pictureValue .= '.' . FileUploadHelper::uploadImageFile($i18n, 'picture', $pictureValue, 'player');
			} elseif ($tmPictureUrl !== '') {
				$tmpPic = TransfermarktImportService::downloadBinaryFile($tmPictureUrl, BASE_FOLDER . '/uploads/player', 'tm_auc_' . md5($tmPictureUrl . '|' . getNowAsTimestamp()));
				if (is_string($tmpPic) && strlen($tmpPic)) {
					$pictureValue = $tmpPic;
				}
			}

			$positionMainEff = strlen($positionMain) ? $positionMain : PlayerAttributeDefinitionService::defaultMainPositionFromGroup($position);
			$paCols = array();
			for ($pai = 1; $pai <= 8; $pai++) {
				$pv = isset($_POST['pa_' . $pai]) ? trim((string) $_POST['pa_' . $pai]) : '';
				if (strlen($pv) > 0) {
					$paCols['pa_' . $pai] = (string) max(1, min(99, (int) $pv));
				}
			}
			if (count($paCols) < 8) {
				$anchor = $paCols ? (int) round(array_sum($paCols) / count($paCols)) : 50;
				$gen = PlayerAttributeDefinitionService::generateSlotsInCorridor($positionMainEff, $anchor - 6, $anchor + 6);
				foreach ($gen as $gk => $gv) {
					if (!isset($paCols[$gk])) {
						$paCols[$gk] = $gv;
					}
				}
			}
			$drow = array_merge($paCols, array('position_main' => $positionMainEff));
			$leg = PlayerAttributeDefinitionService::deriveLegacyStrengthsFromPaRow($drow);
			$globalAttrCols = array();
			if (class_exists('PlayerGlobalAttributeService')) {
				$gaInput = array_replace($_POST, ['base_strength' => (int) $leg['w_staerke']]);
				$globalAttrCols = PlayerGlobalAttributeService::buildColumnsFromInput($gaInput, $positionMainEff, 0, true);
				$globalAttrCols = PlayerGlobalAttributeService::applyAdminPositionRules($globalAttrCols, $_POST, $positionMainEff);
			}

			$spielerCols = array(
				'vorname' => $vorname,
				'nachname' => $nachname,
				'kunstname' => $kunstname,
				'position' => $position,
				'nation' => $nation,
				'groesse' => (string) $groesse,
				'starker_fuss' => $starkerFuss,
				'picture' => $pictureValue,
				'marktwert' => (string) $marktwert,
				'w_staerke' => (string) $leg['w_staerke'],
				'w_technik' => (string) $leg['w_technik'],
				'w_kondition' => (string) $leg['w_kondition'],
				'w_frische' => (string) $wFrische,
				'w_zufriedenheit' => (string) $wZuf,
				'vertrag_spiele' => (string) $vertragSpiele,
				'vertrag_gehalt' => (string) $vertragGehalt,
				'vertrag_torpraemie' => (string) $vertragTor,
				'vertrag_einsatzpraemie' => (string) max(0, $vertragEinsatz),
				'vertrag_vorlagenpraemie' => (string) max(0, $vertragVorlage),
				'vertrag_titelpraemie' => (string) max(0, $vertragTitel),
				'vertrag_zu_null_praemie' => (string) max(0, $vertragZuNull),
				'vertrag_ausstiegsklausel' => (string) max(0, $vertragKlausel),
				'transfermarkt' => '0',
				'transfer_start' => '0',
				'transfer_ende' => '0',
				'status' => '1',
			);
			$spielerCols = array_merge($spielerCols, $paCols);
			$spielerCols = array_merge($spielerCols, $globalAttrCols);
			// Language skills (optional manual input).
			if (class_exists('LanguagesDataService')) {
				try {
					LanguagesDataService::ensureSchema($db);
				} catch (Exception $e) {
					// ignore
				}
				$spielerCols['language_mother'] = isset($_POST['language_mother']) ? trim((string) $_POST['language_mother']) : '';
				for ($li = 1; $li <= 5; $li++) {
					$spielerCols['language_foreign' . $li] = isset($_POST['language_foreign' . $li]) ? trim((string) $_POST['language_foreign' . $li]) : '';
					$lvlRaw = isset($_POST['language_foreign' . $li . '_level']) ? (int) $_POST['language_foreign' . $li . '_level'] : 0;
					$spielerCols['language_foreign' . $li . '_level'] = (string) max(0, min(3, $lvlRaw));
				}
			}

			if (strlen($geburtstagDb)) {
				$spielerCols['geburtstag'] = $geburtstagDb;
				$birth = DateTime::createFromFormat('Y-m-d', $geburtstagDb);
				if ($birth) {
					$today = new DateTime('today');
					$spielerCols['age'] = (string) (int) $birth->diff($today)->y;
				}
			}
			if (strlen($positionMain)) {
				$spielerCols['position_main'] = $positionMain;
			}
			if (strlen($positionSecond)) {
				$spielerCols['position_second'] = $positionSecond;
			}
			if (strlen($positionThird)) {
				$spielerCols['position_third'] = $positionThird;
			}

			if (strlen($vereinId) && (int) $vereinId > 0) {
				$spielerCols['verein_id'] = (string) ((int) $vereinId);
			}

			if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
				$rawPs = array(
					isset($_POST['ps_1']) ? trim((string) $_POST['ps_1']) : '',
					isset($_POST['ps_2']) ? trim((string) $_POST['ps_2']) : '',
					isset($_POST['ps_3']) ? trim((string) $_POST['ps_3']) : '',
				);
				$cleanPs = PlayerPlayingStyleService::sanitizeAssignments($positionMainEff, $rawPs);
				if (!count($cleanPs)) {
					$cleanPs = PlayerPlayingStyleService::generateRandomAssignments($positionMainEff, (int) $leg['w_staerke']);
				}
				$spielerCols = array_merge($spielerCols, PlayerPlayingStyleService::toDbColumns($cleanPs));
			}

			if (class_exists('PlayerConfidenceService')) {
				PlayerConfidenceService::ensureSchema($db);
			}

			$tmId=ExternalPlayerIdentityService::transfermarktIdFromUrl(trim((string)($_POST['tm_player_url']??'')));
			$identity=ExternalPlayerIdentityService::transfermarktImport($db,$tmId,$vorname.' '.$nachname,$geburtstagDb,'player',
				static function() use($db,$spielerCols) {
					$db->queryInsert($spielerCols,'spieler');
					return (int)$db->getLastInsertedId();
				});
			if ($identity['status']!=='created') throw new Exception('Der Spieler ist bereits vorhanden oder seine Identität muss geprüft werden.');
			$playerId=$identity['id'];
			if ((int) $playerId > 0 && class_exists('PlayerReputationService') && PlayerReputationService::isEnabled()) {
				try {
					PlayerReputationService::ensureSchema($db);
					$tmPlayerId = '';
					$tmUrlForId = isset($_POST['tm_player_url']) ? trim((string) $_POST['tm_player_url']) : '';
					if ($tmUrlForId !== '' && preg_match('#/spieler/(\d+)#', $tmUrlForId, $tmM)) {
						$tmPlayerId = (string) $tmM[1];
					}
					PlayerReputationService::refreshForPlayer($db, (int) $playerId, strlen($tmPlayerId) ? $tmPlayerId : null);
				} catch (Throwable $e) {
					// fail open
				}
			}
			if (empty($identity['fm_initialized']) && class_exists('KopfballStaerkeService') && (int) $playerId > 0) {
				KopfballStaerkeService::applyToPlayerId($db, (int) $playerId);
			}
			if (class_exists('PlayerMarketValueHistoryService') && (int) $playerId > 0 && isset($spielerCols['marktwert'])) {
				PlayerMarketValueHistoryService::recordSeniorChange($db, (int) $playerId, (int) $spielerCols['marktwert'],
					isset($spielerCols['verein_id']) ? (int) $spielerCols['verein_id'] : 0);
			}

			$auctionCols = array(
				'player_id' => (string) $playerId,
				'auction_type' => $auctionType,
				'is_highlight' => (string) $isHighlight,
				'show_in_studio' => (string) $showInStudio,
				'hold_hours' => (string) $holdHours,
				'hold_started_ts' => '0',
				'reveal_nation_hours' => (string) $revealNationHours,
				'reveal_club_hours' => (string) $revealClubHours,
				'reveal_strength_hours' => (string) $revealStrengthHours,
				'reveal_player_hours' => (string) $revealPlayerHours,
				'start_ts' => (string) $startTs,
				'end_ts' => (string) $endTs,
				'min_bid' => (string) $minBid,
				'max_bid' => (string) $maxBid,
				'contract_matches' => (string) $cMatches,
				'contract_salary' => (string) $cSalary,
				'contract_goalbonus' => (string) $cGoal,
				'contract_appearance_bonus' => (string) max(0, $cAppearance),
				'contract_assist_bonus' => (string) max(0, $cAssist),
				'contract_title_bonus' => (string) max(0, $cTitle),
				'contract_clean_sheet_bonus' => (string) max(0, $cCleanSheet),
				'contract_release_clause' => (string) max(0, $cReleaseClause),
				'status' => $auctionStatus,
				'processed_ts' => '0',
			);
			$db->queryInsert($auctionCols, 'player_auction');
			$auctionId = $db->getLastInsertedId();
			if (class_exists('PlayerAuctionDataService')) {
				PlayerAuctionDataService::removeFromTransferMarket($db, (int) $playerId);
			}

			echo createSuccessMessage(getMessage('alert_save_success'), getMessage('player_auction_create_success', array((string) $playerId, (string) $auctionId)), true);
			echo '<p><a class="btn btn-primary" href="?site=manage&amp;entity=player_auction">' . getMessage('player_auction_create_link_list') . '</a> ';
			echo '<a class="btn btn-secondary" href="?site=' . escapeOutput($site) . '">' . getMessage('player_auction_create_another') . '</a></p>';

		} catch (Exception $e) {
			echo createErrorMessage(getMessage('subpage_error_alertbox_title'), $e->getMessage(), true);
		}
	}
}

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p class="text-muted">' . getMessage('player_auction_create_intro') . '</p>';

$df = getConfig('date_format');
$nowTs = getNowAsTimestamp();
$defaultDate = date($df, $nowTs);
$defaultTime = date('H:i', $nowTs);
$endPlus1 = $nowTs + 86400;
$defaultEndDate = date($df, $endPlus1);
$defaultEndTime = date('H:i', $endPlus1);

$clubs = array();
$res = $db->querySelect('id, name', 'verein', 'status = \'1\' ORDER BY name ASC', array(), 2000);
while ($r = $res->fetch_array()) {
	$clubs[] = $r;
}
$res->free();

?>
<form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post" class="form-horizontal" data-admin-tabbed-form="auction_player_create" enctype="multipart/form-data">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="save_auction_player" />
	<input type="hidden" name="player_auction_create_token" value="1" />

	<fieldset class="mb-3">
		<legend><?php echo getMessage('player_auction_create_legend_player'); ?></legend>
		<div class="mb-2" style="padding:10px;border:1px solid #ddd;background:#fafafa;">
			<label class="form-label" for="tm_player_url"><strong><?php echo playerAuctionCreateTxt('player_auction_create_tm_url_label', 'Transfermarkt-Spielerlink'); ?></strong></label>
			<input type="url" class="form-control" name="tm_player_url" id="tm_player_url"
				placeholder="https://www.transfermarkt.de/.../profil/spieler/..."
				value="<?php echo isset($_POST['tm_player_url']) ? escapeOutput($_POST['tm_player_url']) : ''; ?>" />
			<input type="hidden" name="tm_picture_url" value="<?php echo isset($_POST['tm_picture_url']) ? escapeOutput($_POST['tm_picture_url']) : ''; ?>" />
			<div class="form-text small text-muted"><?php echo playerAuctionCreateTxt('player_auction_create_tm_url_hint', 'Link einfügen und auf „Aus TM übernehmen“ klicken. Werte werden vorbefüllt und können danach manuell angepasst werden.'); ?></div>
			<div style="margin-top:8px;">
				<button type="submit" formnovalidate class="btn btn-secondary" name="action" value="load_tm_player"><?php echo playerAuctionCreateTxt('player_auction_create_tm_import_button', 'Aus TM übernehmen'); ?></button>
				<input type="hidden" name="player_auction_tm_prefill_token" value="1" />
			</div>
		</div>
		<p><a href="?site=player-data-engine&amp;view=source">FMInside-Ausgangswerte im Import Center vormerken</a></p>

		<div class="mb-2">
			<label class="form-label" for="vorname"><strong><?php echo getMessage('entity_player_vorname'); ?></strong></label>
			<input type="text" class="form-control" name="vorname" id="vorname" required value="<?php echo isset($_POST['vorname']) ? escapeOutput($_POST['vorname']) : ''; ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="nachname"><strong><?php echo getMessage('entity_player_nachname'); ?></strong></label>
			<input type="text" class="form-control" name="nachname" id="nachname" required value="<?php echo isset($_POST['nachname']) ? escapeOutput($_POST['nachname']) : ''; ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="kunstname"><?php echo getMessage('entity_player_kunstname'); ?></label>
			<input type="text" class="form-control" name="kunstname" id="kunstname" value="<?php echo isset($_POST['kunstname']) ? escapeOutput($_POST['kunstname']) : ''; ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="geburtstag"><?php echo getMessage('entity_player_geburtstag'); ?></label>
			<div class="input-append date datepicker" style="max-width:220px">
				<input type="text" class="form-control" name="geburtstag" id="geburtstag" autocomplete="off"
					placeholder="<?php echo escapeOutput(getConfig('date_format')); ?>"
					value="<?php echo isset($_POST['geburtstag']) ? escapeOutput($_POST['geburtstag']) : ''; ?>" />
				<span class="add-on"><i class="icon-calendar"></i></span>
			</div>
			<?php if (hasMessage('entity_player_geburtstag_help')) { ?>
				<div class="form-text small text-muted"><?php echo getMessage('entity_player_geburtstag_help'); ?></div>
			<?php } ?>
		</div>
		<div class="mb-2">
			<label class="form-label" for="marktwert"><strong><?php echo getMessage('entity_player_marktwert'); ?></strong></label>
			<input type="number" class="form-control" name="marktwert" id="marktwert" min="0" step="1"
				placeholder="<?php echo escapeOutput(getMessage('player_auction_create_marktwert_placeholder')); ?>"
				value="<?php echo (isset($_POST['marktwert']) && (string) $_POST['marktwert'] !== '') ? (int) $_POST['marktwert'] : ''; ?>" />
			<div class="form-text small text-muted"><?php echo getMessage('player_auction_create_marktwert_hint'); ?></div>
			<div style="margin-top:6px;">
				<button type="submit" formnovalidate class="btn btn-secondary btn-small" name="action" value="recalc_from_marktwert">Werte aus Marktwert neu berechnen</button>
				<input type="hidden" name="player_auction_marketvalue_recalc_token" value="1" />
			</div>
		</div>
		<div class="mb-2">
			<label class="form-label" for="picture"><?php echo getMessage('entity_player_picture'); ?></label>
			<input type="file" class="form-control" name="picture" id="picture" accept="image/*" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="verein_id"><?php echo getMessage('entity_player_verein_id'); ?> <small>(<?php echo getMessage('player_auction_create_optional'); ?>)</small></label>
			<select class="form-select" name="verein_id" id="verein_id">
				<option value=""><?php echo getMessage('player_auction_create_free_agent'); ?></option>
				<?php foreach ($clubs as $c) { ?>
				<option value="<?php echo (int) $c['id']; ?>"<?php if (isset($_POST['verein_id']) && (string) $_POST['verein_id'] === (string) $c['id']) echo ' selected'; ?>><?php echo escapeOutput($c['name']); ?></option>
				<?php } ?>
			</select>
		</div>
		<div class="mb-2">
			<label class="form-label" for="position"><?php echo getMessage('entity_player_position'); ?></label>
			<select class="form-select" name="position" id="position" required>
				<?php
				$posOpts = array('Torwart', 'Abwehr', 'Mittelfeld', 'Sturm');
				$pv = isset($_POST['position']) ? $_POST['position'] : 'Mittelfeld';
				foreach ($posOpts as $p) {
					echo '<option value="' . escapeOutput($p) . '"' . ($pv === $p ? ' selected' : '') . '>' . getMessage('option_' . $p) . '</option>';
				}
				?>
			</select>
		</div>
		<div class="mb-2">
			<label class="form-label" for="position_main"><strong><?php echo getMessage('entity_player_position_main'); ?></strong></label>
			<select class="form-select" name="position_main" id="position_main">
				<option value=""><?php echo getMessage('player_auction_create_position_main_empty'); ?></option>
				<?php
				$mainOpts = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
				$pms = isset($_POST['position_main']) ? $_POST['position_main'] : '';
				foreach ($mainOpts as $m) {
					$lab = hasMessage('option_' . $m) ? getMessage('option_' . $m) : $m;
					echo '<option value="' . escapeOutput($m) . '"' . ($pms === $m ? ' selected' : '') . '>' . escapeOutput($lab) . '</option>';
				}
				?>
			</select>
			<?php if (hasMessage('entity_player_position_main_help')) { ?>
				<div class="form-text small text-muted"><?php echo getMessage('entity_player_position_main_help'); ?></div>
			<?php } ?>
		</div>

		<div class="row">
			<div class="col-md-6 mb-2">
				<label class="form-label" for="position_second"><?php echo getMessage('entity_player_position_second'); ?></label>
				<select class="form-select" name="position_second" id="position_second">
					<option value=""><?php echo getMessage('player_auction_create_optional'); ?></option>
					<?php
					$secSel = isset($_POST['position_second']) ? $_POST['position_second'] : '';
					foreach ($mainOpts as $m) {
						$lab = hasMessage('option_' . $m) ? getMessage('option_' . $m) : $m;
						echo '<option value="' . escapeOutput($m) . '"' . ($secSel === $m ? ' selected' : '') . '>' . escapeOutput($lab) . '</option>';
					}
					?>
				</select>
			</div>
			<div class="col-md-6 mb-2">
				<label class="form-label" for="position_third"><?php echo getMessage('entity_player_position_third'); ?></label>
				<select class="form-select" name="position_third" id="position_third">
					<option value=""><?php echo getMessage('player_auction_create_optional'); ?></option>
					<?php
					$thirdSel = isset($_POST['position_third']) ? $_POST['position_third'] : '';
					foreach ($mainOpts as $m) {
						$lab = hasMessage('option_' . $m) ? getMessage('option_' . $m) : $m;
						echo '<option value="' . escapeOutput($m) . '"' . ($thirdSel === $m ? ' selected' : '') . '>' . escapeOutput($lab) . '</option>';
					}
					?>
				</select>
			</div>
		</div>
		<div class="mb-2">
			<label class="form-label" for="nation"><?php echo getMessage('entity_player_nation'); ?></label>
			<input type="text" class="form-control" name="nation" id="nation" required value="<?php echo isset($_POST['nation']) ? escapeOutput($_POST['nation']) : 'Deutschland'; ?>" />
		</div>

		<?php
			$langCodes = array('de','en','fr','es','it','pt','nl','tr','ja','ar','ru','pl','sv','da','no','fi','cs','sk','hu','ro','bg','sr','hr','sl','el','uk','zh','ko','sq','ca','bs','et','lv','lt','lb','mt','mk','is','cnr','am','rn','ti','ss','sw','swb','st','mg','rw','crs','so','zu','prs','hy','az','bn','dz','ms','ka','hi','id','fa','he','km','kk','ky','lo','dv','mn','my','ne','ur','fil','si','tg','th','tet','tk','uz','vi','ht','na','tpi','sm','to','bi');
			function _langOptLabel($code) {
				static $map = array(
					'de'=>'Deutsch','en'=>'Englisch','fr'=>'Französisch','es'=>'Spanisch','it'=>'Italienisch','pt'=>'Portugiesisch','nl'=>'Niederländisch','tr'=>'Türkisch','ja'=>'Japanisch',
					'ar'=>'Arabisch','ru'=>'Russisch','pl'=>'Polnisch','sv'=>'Schwedisch','da'=>'Dänisch','no'=>'Norwegisch','fi'=>'Finnisch','cs'=>'Tschechisch','sk'=>'Slowakisch','hu'=>'Ungarisch',
					'ro'=>'Rumänisch','bg'=>'Bulgarisch','sr'=>'Serbisch','hr'=>'Kroatisch','sl'=>'Slowenisch','el'=>'Griechisch','uk'=>'Ukrainisch','zh'=>'Chinesisch','ko'=>'Koreanisch',
					'sq'=>'Albanisch','ca'=>'Katalanisch','bs'=>'Bosnisch','et'=>'Estnisch','lv'=>'Lettisch','lt'=>'Litauisch','lb'=>'Luxemburgisch','mt'=>'Maltesisch','mk'=>'Mazedonisch','is'=>'Isländisch',
					'cnr'=>'Montenegrinisch','am'=>'Amharisch','rn'=>'Kirundi','ti'=>'Tigrinya','ss'=>'Swazi','sw'=>'Swahili','swb'=>'Komorisch','st'=>'Sesotho','mg'=>'Malagasy','rw'=>'Kinyarwanda',
					'crs'=>'Seychellenkreol','so'=>'Somali','zu'=>'Zulu','prs'=>'Dari','hy'=>'Armenisch','az'=>'Aserbaidschanisch','bn'=>'Bengalisch','dz'=>'Dzongkha','ms'=>'Malaiisch','ka'=>'Georgisch',
					'hi'=>'Hindi','id'=>'Indonesisch','fa'=>'Persisch','he'=>'Hebräisch','km'=>'Khmer','kk'=>'Kasachisch','ky'=>'Kirgisisch','lo'=>'Laotisch','dv'=>'Dhivehi','mn'=>'Mongolisch',
					'my'=>'Birmanisch','ne'=>'Nepali','ur'=>'Urdu','fil'=>'Filipino','si'=>'Singhalesisch','tg'=>'Tadschikisch','th'=>'Thai','tet'=>'Tetum','tk'=>'Turkmenisch','uz'=>'Usbekisch',
					'vi'=>'Vietnamesisch','ht'=>'Haitianisch','na'=>'Nauruisch','tpi'=>'Tok Pisin','sm'=>'Samoanisch','to'=>'Tongaisch','bi'=>'Bislama'
				);
				if (isset($map[$code])) {
					return $map[$code];
				}
				$key = 'option_' . $code;
				if (function_exists('hasMessage') && hasMessage($key)) {
					return getMessage($key);
				}
				return $code;
			}
		?>
		<div class="mb-2">
			<label class="form-label" for="language_mother">Muttersprache</label>
			<select class="form-select" name="language_mother" id="language_mother">
				<option value=""></option>
				<?php $selMother = isset($_POST['language_mother']) ? trim((string) $_POST['language_mother']) : ''; ?>
				<?php foreach ($langCodes as $c): ?>
					<option value="<?php echo escapeOutput($c); ?>"<?php if ($selMother === $c) echo ' selected'; ?>>
						<?php echo escapeOutput(_langOptLabel($c)); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<div class="form-text small text-muted">Optional. Leer lassen = wird später automatisch gesetzt.</div>
		</div>
		<div class="row">
		<?php for ($li = 1; $li <= 5; $li++): ?>
			<div class="col-md-6 mb-2">
				<label class="form-label" for="language_foreign<?php echo $li; ?>">Fremdsprache <?php echo $li; ?></label>
				<div class="input-group">
					<?php $selCode = isset($_POST['language_foreign' . $li]) ? trim((string) $_POST['language_foreign' . $li]) : ''; ?>
					<select class="form-select" name="language_foreign<?php echo $li; ?>" id="language_foreign<?php echo $li; ?>">
						<option value=""></option>
						<?php foreach ($langCodes as $c): ?>
							<option value="<?php echo escapeOutput($c); ?>"<?php if ($selCode === $c) echo ' selected'; ?>>
								<?php echo escapeOutput(_langOptLabel($c)); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<select class="form-select" name="language_foreign<?php echo $li; ?>_level" style="max-width: 120px;">
						<?php $sel = isset($_POST['language_foreign' . $li . '_level']) ? (int) $_POST['language_foreign' . $li . '_level'] : 0; ?>
						<option value="0" <?php if ($sel === 0) echo 'selected'; ?>>0</option>
						<option value="1" <?php if ($sel === 1) echo 'selected'; ?>>1</option>
						<option value="2" <?php if ($sel === 2) echo 'selected'; ?>>2</option>
						<option value="3" <?php if ($sel === 3) echo 'selected'; ?>>3</option>
					</select>
				</div>
			</div>
		<?php endfor; ?>
		</div>
		<div class="row">
			<div class="col-md-4 mb-2">
				<label class="form-label" for="groesse"><?php echo getMessage('entity_player_groesse'); ?></label>
				<input type="number" class="form-control" name="groesse" id="groesse" min="140" max="220" placeholder="165–198"
					value="<?php echo isset($_POST['groesse']) && (int) $_POST['groesse'] > 0 ? (int) $_POST['groesse'] : ''; ?>" />
			</div>
			<div class="col-md-4 mb-2">
				<label class="form-label" for="starker_fuss"><?php echo getMessage('entity_player_starker_fuss'); ?></label>
				<select class="form-select" name="starker_fuss" id="starker_fuss">
					<option value=""><?php echo getMessage('player_auction_create_optional'); ?></option>
					<?php
					$fussOpts = array('links' => 'option_links', 'rechts' => 'option_rechts', 'beidfuessig' => 'option_beidfuessig');
					$fv = isset($_POST['starker_fuss']) ? $_POST['starker_fuss'] : '';
					foreach ($fussOpts as $fk => $flab) {
						echo '<option value="' . escapeOutput($fk) . '"' . ($fv === $fk ? ' selected' : '') . '>' . getMessage($flab) . '</option>';
					}
					?>
				</select>
			</div>
		</div>
		<p class="small text-muted"><?php echo getMessage('player_auction_create_pa_intro'); ?></p>
		<div class="row">
			<?php
			$auctPg = isset($_POST['position']) ? $_POST['position'] : 'Mittelfeld';
			$auctPm = isset($_POST['position_main']) ? $_POST['position_main'] : '';
			$auctionPaLabels = class_exists('PlayerAttributeDefinitionService')
				? PlayerAttributeDefinitionService::getAdminFormLabelsForMain($auctPm, $auctPg)
				: array();
			for ($pai = 1; $pai <= 8; $pai++) {
				$lid = 'pa_' . $pai;
				$pv = isset($_POST[$lid]) ? (int) $_POST[$lid] : '';
				$paLab = isset($auctionPaLabels[$pai - 1]) ? $auctionPaLabels[$pai - 1] : getMessage('entity_player_pa_' . $pai);
				echo '<div class="col-md-3 col-6 mb-2">';
				echo '<label class="form-label" for="' . escapeOutput($lid) . '">' . escapeOutput($paLab) . '</label>';
				echo '<input type="number" class="form-control" name="' . escapeOutput($lid) . '" id="' . escapeOutput($lid) . '" min="1" max="99" placeholder="1–99" value="' . ($pv !== '' && $pv !== 0 ? (int) $pv : '') . '" />';
				echo '</div>';
			}
			?>
		</div>
		<?php if (class_exists('PlayerGlobalAttributeService')) { ?>
		<hr>
		<p class="small text-muted">Globale Attribute (werden in Profil und Simulation genutzt).</p>
		<?php foreach (PlayerGlobalAttributeService::getCategoryOrder() as $gaCategory) { ?>
			<h5><?php echo escapeOutput(PlayerGlobalAttributeService::getCategoryLabelDe($gaCategory)); ?></h5>
			<div class="row">
				<?php foreach (PlayerGlobalAttributeService::getCategoryAttributes($gaCategory) as $gaKey) {
					$gaDbCol = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
					$gaVal = isset($_POST[$gaDbCol]) ? (int) $_POST[$gaDbCol] : '';
				?>
					<div class="col-md-3 col-6 mb-2">
						<label class="form-label" for="<?php echo escapeOutput($gaDbCol); ?>"><?php echo escapeOutput(PlayerGlobalAttributeService::getAttributeLabelDe($gaKey)); ?></label>
						<input type="number" class="form-control" name="<?php echo escapeOutput($gaDbCol); ?>" id="<?php echo escapeOutput($gaDbCol); ?>" min="1" max="99" placeholder="1–99" value="<?php echo ($gaVal !== '' && $gaVal !== 0) ? (int) $gaVal : ''; ?>" />
					</div>
				<?php } ?>
			</div>
		<?php } ?>
		<?php } ?>
		<?php
		$playerPlaystylesAuctionInclude = true;
		include __DIR__ . '/manage-player-playstyles-fields.inc.php';
		unset($playerPlaystylesAuctionInclude);
		?>
		<div class="row">
			<div class="col-md-4 mb-2">
				<label class="form-label" for="w_frische"><?php echo getMessage('entity_player_w_frische'); ?></label>
				<input type="number" class="form-control" name="w_frische" id="w_frische" min="0" max="100" value="<?php echo isset($_POST['w_frische']) ? (int) $_POST['w_frische'] : '80'; ?>" />
			</div>
			<div class="col-md-4 mb-2">
				<label class="form-label" for="w_zufriedenheit"><?php echo getMessage('entity_player_w_zufriedenheit'); ?></label>
				<input type="number" class="form-control" name="w_zufriedenheit" id="w_zufriedenheit" min="0" max="100" value="<?php echo isset($_POST['w_zufriedenheit']) ? (int) $_POST['w_zufriedenheit'] : '80'; ?>" />
			</div>
			<div class="col-md-4 mb-2">
				<label class="form-label" for="w_selbstvertrauen"><?php echo getMessage('entity_player_w_selbstvertrauen'); ?></label>
				<input type="number" class="form-control" name="w_selbstvertrauen" id="w_selbstvertrauen" min="1" max="100" value="<?php echo isset($_POST['w_selbstvertrauen']) ? (int) $_POST['w_selbstvertrauen'] : '50'; ?>" />
			</div>
		</div>
		<div class="row">
			<div class="col-md-4 mb-2">
				<label class="form-label" for="vertrag_spiele"><?php echo getMessage('entity_player_vertrag_spiele'); ?> (<?php echo getMessage('player_auction_create_player_contract'); ?>)</label>
				<input type="number" class="form-control" name="vertrag_spiele" id="vertrag_spiele" min="1" max="5" value="<?php echo isset($_POST['vertrag_spiele']) ? (int) $_POST['vertrag_spiele'] : '3'; ?>" />
			</div>
			<div class="col-md-4 mb-2">
				<label class="form-label" for="vertrag_gehalt"><?php echo getMessage('entity_player_vertrag_gehalt'); ?></label>
				<input type="number" class="form-control" name="vertrag_gehalt" id="vertrag_gehalt" min="0" value="<?php echo isset($_POST['vertrag_gehalt']) ? (int) $_POST['vertrag_gehalt'] : '10000'; ?>" />
			</div>
			<div class="col-md-4 mb-2">
				<label class="form-label" for="vertrag_torpraemie"><?php echo getMessage('entity_player_vertrag_torpraemie'); ?></label>
				<input type="number" class="form-control" name="vertrag_torpraemie" id="vertrag_torpraemie" min="0" value="<?php echo isset($_POST['vertrag_torpraemie']) ? (int) $_POST['vertrag_torpraemie'] : '0'; ?>" />
			</div>
		</div>
		<div class="row">
			<div class="col-md-4 mb-2">
				<label class="form-label" for="vertrag_einsatzpraemie"><?php echo getMessage('entity_player_vertrag_einsatzpraemie'); ?></label>
				<input type="number" class="form-control" name="vertrag_einsatzpraemie" id="vertrag_einsatzpraemie" min="0" value="<?php echo isset($_POST['vertrag_einsatzpraemie']) ? (int) $_POST['vertrag_einsatzpraemie'] : '0'; ?>" />
			</div>
			<div class="col-md-4 mb-2">
				<label class="form-label" for="vertrag_vorlagenpraemie"><?php echo getMessage('entity_player_vertrag_vorlagenpraemie'); ?></label>
				<input type="number" class="form-control" name="vertrag_vorlagenpraemie" id="vertrag_vorlagenpraemie" min="0" value="<?php echo isset($_POST['vertrag_vorlagenpraemie']) ? (int) $_POST['vertrag_vorlagenpraemie'] : '0'; ?>" />
			</div>
			<div class="col-md-4 mb-2">
				<label class="form-label" for="vertrag_titelpraemie"><?php echo getMessage('entity_player_vertrag_titelpraemie'); ?></label>
				<input type="number" class="form-control" name="vertrag_titelpraemie" id="vertrag_titelpraemie" min="0" value="<?php echo isset($_POST['vertrag_titelpraemie']) ? (int) $_POST['vertrag_titelpraemie'] : '0'; ?>" />
			</div>
		</div>
		<div class="row">
			<div class="col-md-6 mb-2">
				<label class="form-label" for="vertrag_zu_null_praemie"><?php echo getMessage('entity_player_vertrag_zu_null_praemie'); ?></label>
				<input type="number" class="form-control" name="vertrag_zu_null_praemie" id="vertrag_zu_null_praemie" min="0" value="<?php echo isset($_POST['vertrag_zu_null_praemie']) ? (int) $_POST['vertrag_zu_null_praemie'] : '0'; ?>" />
			</div>
			<div class="col-md-6 mb-2">
				<label class="form-label" for="vertrag_ausstiegsklausel"><?php echo getMessage('entity_player_vertrag_ausstiegsklausel'); ?></label>
				<input type="number" class="form-control" name="vertrag_ausstiegsklausel" id="vertrag_ausstiegsklausel" min="0" value="<?php echo isset($_POST['vertrag_ausstiegsklausel']) ? (int) $_POST['vertrag_ausstiegsklausel'] : '0'; ?>" />
			</div>
		</div>
	</fieldset>

	<fieldset class="mb-3">
		<legend><?php echo getMessage('player_auction_create_legend_auction'); ?></legend>
		<div class="alert alert-info">Neue Auktionsarten benötigen die AdminCenter-Migration <strong>Auktionshaus-Spielmodi installieren</strong>.</div>
		<?php if (count($auctionTemplates)) { ?>
		<div class="mb-2">
			<label class="form-label" for="auction_template"><strong>Auktionsvorlage</strong></label>
			<select class="form-select" id="auction_template">
				<option value="">– Vorlage auswählen –</option>
				<?php foreach ($auctionTemplates as $auctionTemplate) {
					$templatePayload = array(
						'auction_type' => (string) $auctionTemplate['auction_type'],
						'duration_hours' => (int) $auctionTemplate['duration_hours'],
						'min_bid' => (int) $auctionTemplate['min_bid'],
						'max_bid' => (int) $auctionTemplate['max_bid'],
						'hold_hours' => (int) $auctionTemplate['hold_hours'],
						'reveal_nation_hours' => (int) $auctionTemplate['reveal_nation_hours'],
						'reveal_club_hours' => (int) $auctionTemplate['reveal_club_hours'],
						'reveal_strength_hours' => (int) $auctionTemplate['reveal_strength_hours'],
						'reveal_player_hours' => (int) $auctionTemplate['reveal_player_hours'],
						'is_highlight' => (int) $auctionTemplate['is_highlight'],
						'show_in_studio' => (int) $auctionTemplate['show_in_studio']
					);
				?>
				<option value="<?php echo (int) $auctionTemplate['id']; ?>" data-auction-template="<?php echo escapeOutput(json_encode($templatePayload)); ?>"><?php echo escapeOutput($auctionTemplate['name']); ?></option>
				<?php } ?>
			</select>
			<small class="form-text text-muted">Übernimmt Typ, Laufzeit, Gebotsschritte und Präsentationseinstellungen.</small>
		</div>
		<?php } ?>
		<div class="mb-2">
			<label class="form-label" for="auction_type"><strong><?php echo getMessage('entity_player_auction_auction_type'); ?></strong></label>
			<select class="form-select" name="auction_type" id="auction_type">
				<?php
				$selectedAuctionType = isset($_POST['auction_type']) ? (string) $_POST['auction_type'] : 'standard';
				foreach (array('standard', 'deadline', 'hold24', 'undercover') as $typeValue) {
					$typeLabel = hasMessage('option_' . $typeValue) ? getMessage('option_' . $typeValue) : $typeValue;
					echo '<option value="' . escapeOutput($typeValue) . '"' . ($selectedAuctionType === $typeValue ? ' selected' : '') . '>' . escapeOutput($typeLabel) . '</option>';
				}
				?>
			</select>
		</div>
		<div class="mb-2">
			<input type="hidden" name="is_highlight" value="0" />
			<label class="checkbox"><input type="checkbox" name="is_highlight" value="1"<?php echo !empty($_POST['is_highlight']) ? ' checked' : ''; ?> /> <?php echo getMessage('entity_player_auction_is_highlight'); ?></label>
		</div>
		<div class="mb-2">
			<input type="hidden" name="show_in_studio" value="0" />
			<label class="checkbox"><input type="checkbox" name="show_in_studio" value="1"<?php echo !isset($_POST['show_in_studio']) || !empty($_POST['show_in_studio']) ? ' checked' : ''; ?> /> <?php echo getMessage('entity_player_auction_show_in_studio'); ?></label>
		</div>
		<div class="mb-2" data-auction-config="hold24">
			<label class="form-label" for="hold_hours"><?php echo getMessage('entity_player_auction_hold_hours'); ?></label>
			<input type="number" class="form-control" name="hold_hours" id="hold_hours" min="1" max="72" value="<?php echo isset($_POST['hold_hours']) ? (int) $_POST['hold_hours'] : 24; ?>" />
		</div>
		<div data-auction-config="undercover">
			<div class="mb-2"><label class="form-label" for="reveal_nation_hours"><?php echo getMessage('entity_player_auction_reveal_nation_hours'); ?></label><input type="number" class="form-control" name="reveal_nation_hours" id="reveal_nation_hours" min="0" max="168" value="<?php echo isset($_POST['reveal_nation_hours']) ? (int) $_POST['reveal_nation_hours'] : 48; ?>" /></div>
			<div class="mb-2"><label class="form-label" for="reveal_club_hours"><?php echo getMessage('entity_player_auction_reveal_club_hours'); ?></label><input type="number" class="form-control" name="reveal_club_hours" id="reveal_club_hours" min="0" max="168" value="<?php echo isset($_POST['reveal_club_hours']) ? (int) $_POST['reveal_club_hours'] : 24; ?>" /></div>
			<div class="mb-2"><label class="form-label" for="reveal_strength_hours"><?php echo getMessage('entity_player_auction_reveal_strength_hours'); ?></label><input type="number" class="form-control" name="reveal_strength_hours" id="reveal_strength_hours" min="0" max="168" value="<?php echo isset($_POST['reveal_strength_hours']) ? (int) $_POST['reveal_strength_hours'] : 12; ?>" /></div>
			<div class="mb-2"><label class="form-label" for="reveal_player_hours"><?php echo getMessage('entity_player_auction_reveal_player_hours'); ?></label><input type="number" class="form-control" name="reveal_player_hours" id="reveal_player_hours" min="0" max="168" value="<?php echo isset($_POST['reveal_player_hours']) ? (int) $_POST['reveal_player_hours'] : 6; ?>" /></div>
		</div>

		<div class="mb-2">
			<label class="form-label"><?php echo getMessage('entity_player_auction_start_ts'); ?></label>
			<div class="input-append date datepicker d-inline-block">
				<input type="text" name="start_ts_date" class="input-small form-control d-inline-block" style="width:140px" value="<?php echo isset($_POST['start_ts_date']) ? escapeOutput($_POST['start_ts_date']) : $defaultDate; ?>" />
			</div>
			<div class="bootstrap-timepicker d-inline-block ms-2">
				<input type="text" name="start_ts_time" class="timepicker input-small form-control d-inline-block" style="width:90px" value="<?php echo isset($_POST['start_ts_time']) ? escapeOutput($_POST['start_ts_time']) : $defaultTime; ?>" />
			</div>
		</div>
		<div class="mb-2">
			<label class="form-label"><?php echo getMessage('entity_player_auction_end_ts'); ?></label>
			<div class="input-append date datepicker d-inline-block">
				<input type="text" name="end_ts_date" class="input-small form-control d-inline-block" style="width:140px" value="<?php echo isset($_POST['end_ts_date']) ? escapeOutput($_POST['end_ts_date']) : $defaultEndDate; ?>" />
			</div>
			<div class="bootstrap-timepicker d-inline-block ms-2">
				<input type="text" name="end_ts_time" class="timepicker input-small form-control d-inline-block" style="width:90px" value="<?php echo isset($_POST['end_ts_time']) ? escapeOutput($_POST['end_ts_time']) : $defaultEndTime; ?>" />
			</div>
		</div>
		<div class="mb-2">
			<label class="form-label" for="min_bid"><?php echo getMessage('entity_player_auction_min_bid'); ?></label>
			<input type="number" class="form-control" name="min_bid" id="min_bid" min="0" value="<?php echo isset($_POST['min_bid']) ? (int) $_POST['min_bid'] : '0'; ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="max_bid"><?php echo getMessage('entity_player_auction_max_bid'); ?></label>
			<input type="number" class="form-control" name="max_bid" id="max_bid" min="0" value="<?php echo isset($_POST['max_bid']) ? (int) $_POST['max_bid'] : '0'; ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="contract_matches"><?php echo getMessage('entity_player_auction_contract_matches'); ?> (<?php echo getMessage('player_auction_create_auction_contract_hint'); ?>)</label>
			<input type="number" class="form-control" name="contract_matches" id="contract_matches" min="1" max="5" value="<?php echo isset($_POST['contract_matches']) ? (int) $_POST['contract_matches'] : '3'; ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="contract_salary"><?php echo getMessage('entity_player_auction_contract_salary'); ?></label>
			<input type="number" class="form-control" name="contract_salary" id="contract_salary" min="0" value="<?php echo isset($_POST['contract_salary']) ? (int) $_POST['contract_salary'] : '10000'; ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="contract_goalbonus"><?php echo getMessage('entity_player_auction_contract_goalbonus'); ?></label>
			<input type="number" class="form-control" name="contract_goalbonus" id="contract_goalbonus" min="0" value="<?php echo isset($_POST['contract_goalbonus']) ? (int) $_POST['contract_goalbonus'] : '0'; ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="contract_appearance_bonus"><?php echo getMessage('entity_player_auction_contract_appearance_bonus'); ?></label>
			<input type="number" class="form-control" name="contract_appearance_bonus" id="contract_appearance_bonus" min="0" value="<?php echo isset($_POST['contract_appearance_bonus']) ? (int) $_POST['contract_appearance_bonus'] : (isset($_POST['vertrag_einsatzpraemie']) ? (int) $_POST['vertrag_einsatzpraemie'] : 0); ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="contract_assist_bonus"><?php echo getMessage('entity_player_auction_contract_assist_bonus'); ?></label>
			<input type="number" class="form-control" name="contract_assist_bonus" id="contract_assist_bonus" min="0" value="<?php echo isset($_POST['contract_assist_bonus']) ? (int) $_POST['contract_assist_bonus'] : (isset($_POST['vertrag_vorlagenpraemie']) ? (int) $_POST['vertrag_vorlagenpraemie'] : 0); ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="contract_title_bonus"><?php echo getMessage('entity_player_auction_contract_title_bonus'); ?></label>
			<input type="number" class="form-control" name="contract_title_bonus" id="contract_title_bonus" min="0" value="<?php echo isset($_POST['contract_title_bonus']) ? (int) $_POST['contract_title_bonus'] : (isset($_POST['vertrag_titelpraemie']) ? (int) $_POST['vertrag_titelpraemie'] : 0); ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="contract_clean_sheet_bonus"><?php echo getMessage('entity_player_auction_contract_clean_sheet_bonus'); ?></label>
			<input type="number" class="form-control" name="contract_clean_sheet_bonus" id="contract_clean_sheet_bonus" min="0" value="<?php echo isset($_POST['contract_clean_sheet_bonus']) ? (int) $_POST['contract_clean_sheet_bonus'] : (isset($_POST['vertrag_zu_null_praemie']) ? (int) $_POST['vertrag_zu_null_praemie'] : 0); ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="contract_release_clause"><?php echo getMessage('entity_player_auction_contract_release_clause'); ?></label>
			<input type="number" class="form-control" name="contract_release_clause" id="contract_release_clause" min="0" value="<?php echo isset($_POST['contract_release_clause']) ? (int) $_POST['contract_release_clause'] : (isset($_POST['vertrag_ausstiegsklausel']) ? (int) $_POST['vertrag_ausstiegsklausel'] : 0); ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="auction_status"><?php echo getMessage('entity_player_auction_status'); ?></label>
			<select class="form-select" name="auction_status" id="auction_status">
				<?php
				$st = isset($_POST['auction_status']) ? $_POST['auction_status'] : 'scheduled';
				$statuses = array('scheduled', 'active', 'paused');
				foreach ($statuses as $stv) {
					$lab = hasMessage('option_' . $stv) ? getMessage('option_' . $stv) : $stv;
					echo '<option value="' . escapeOutput($stv) . '"' . ($st === $stv ? ' selected' : '') . '>' . escapeOutput($lab) . '</option>';
				}
				?>
			</select>
		</div>
	</fieldset>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary"><?php echo getMessage('button_save'); ?></button>
	</div>
<?php if (class_exists('PlayerAttributeDefinitionService')) {
	$paMapJson = json_encode(PlayerAttributeDefinitionService::getAdminFormLabelsMapForJson(), JSON_UNESCAPED_UNICODE);
	$paDefJson = PlayerAttributeDefinitionService::getDefaultMainPositionJsonForAdmin();
?>
<script>
(function(){
	var MAP = <?php echo $paMapJson; ?>;
	var DEF = <?php echo $paDefJson; ?>;
	function effectiveMain() {
		var pmEl = document.querySelector('select[name="position_main"]');
		var pgEl = document.querySelector('select#position');
		var m = (pmEl && pmEl.value) ? pmEl.value : '';
		if (!m && pgEl && pgEl.value && DEF[pgEl.value]) {
			m = DEF[pgEl.value];
		}
		return (m && MAP[m]) ? m : 'ZM';
	}
	function applyPaLabels() {
		var m = effectiveMain();
		var labels = MAP[m] || MAP['ZM'];
		for (var i = 1; i <= 8; i++) {
			var lb = document.querySelector('label[for="pa_' + i + '"]');
			if (lb && labels[i - 1]) {
				lb.textContent = labels[i - 1];
			}
		}
	}
	document.addEventListener('DOMContentLoaded', function() {
		var pmEl = document.querySelector('select[name="position_main"]');
		var pgEl = document.querySelector('select#position');
		if (pmEl) {
			pmEl.addEventListener('change', applyPaLabels);
		}
		if (pgEl) {
			pgEl.addEventListener('change', applyPaLabels);
		}
		applyPaLabels();
	});
})();
</script>
<?php } ?>
<script>
(function(){
	function setAuctionCheckbox(name, checked) {
		var input = document.querySelector('input[type="checkbox"][name="' + name + '"]');
		if (input) { input.checked = !!checked; }
	}
	function applyTemplateDuration(hours) {
		var startDate = document.querySelector('input[name="start_ts_date"]');
		var startTime = document.querySelector('input[name="start_ts_time"]');
		var endDate = document.querySelector('input[name="end_ts_date"]');
		var endTime = document.querySelector('input[name="end_ts_time"]');
		if (!startDate || !startTime || !endDate || !endTime) { return; }
		var dateParts = startDate.value.match(/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/);
		var timeParts = startTime.value.match(/^(\d{1,2}):(\d{2})$/);
		if (!dateParts || !timeParts) { return; }
		var end = new Date(Number(dateParts[3]), Number(dateParts[2]) - 1, Number(dateParts[1]), Number(timeParts[1]), Number(timeParts[2]));
		end.setHours(end.getHours() + Math.max(1, Number(hours) || 1));
		var pad = function(value) { return String(value).padStart(2, '0'); };
		endDate.value = pad(end.getDate()) + '.' + pad(end.getMonth() + 1) + '.' + end.getFullYear();
		endTime.value = pad(end.getHours()) + ':' + pad(end.getMinutes());
	}
	function applyAuctionTemplate() {
		var selector = document.getElementById('auction_template');
		if (!selector || !selector.value) { return; }
		var raw = selector.options[selector.selectedIndex].getAttribute('data-auction-template');
		if (!raw) { return; }
		var values;
		try { values = JSON.parse(raw); } catch (e) { return; }
		['auction_type','min_bid','max_bid','hold_hours','reveal_nation_hours','reveal_club_hours','reveal_strength_hours','reveal_player_hours'].forEach(function(name) {
			var field = document.getElementById(name);
			if (field && values[name] !== undefined) { field.value = values[name]; }
		});
		setAuctionCheckbox('is_highlight', Number(values.is_highlight) === 1);
		setAuctionCheckbox('show_in_studio', Number(values.show_in_studio) === 1);
		applyTemplateDuration(values.duration_hours);
		toggleAuctionFields();
	}
	function toggleAuctionFields() {
		var type = document.getElementById('auction_type');
		if (!type) { return; }
		var blocks = document.querySelectorAll('[data-auction-config]');
		for (var i = 0; i < blocks.length; i++) {
			blocks[i].style.display = blocks[i].getAttribute('data-auction-config') === type.value ? '' : 'none';
		}
	}
	document.addEventListener('DOMContentLoaded', function(){
		var type = document.getElementById('auction_type');
		var template = document.getElementById('auction_template');
		if (type) { type.addEventListener('change', toggleAuctionFields); }
		if (template) { template.addEventListener('change', applyAuctionTemplate); }
		toggleAuctionFields();
	});
})();
</script>
</form>
