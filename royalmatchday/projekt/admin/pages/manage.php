<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

$entity = strtolower(trim($_REQUEST["entity"]));
// Backwards-compatible alias used by older cached navigation entries.
if ($entity === 'manager-stock-listing' && isset($adminpage['manager-stock-listings'])) {
	$entity = 'manager-stock-listings';
}
$registeredId=$adminpage[$entity]??null;
if ($registeredId===null) {
 $registeredId=$adminpage[$acPage['id']??'']??null;
}
$page=is_string($registeredId)?json_decode($registeredId,true):null;
if (!is_array($page) || ($page['entity']??'')!==$entity || !preg_match('/^[a-z0-9_-]+$/i',(string)$page['id'])) {
 throw new Exception("Illegal call - unknown entity");
}

// check permission
if (!$admin["r_admin"] && !$admin["r_demo"] && empty($admin[$page["permissionrole"]])) {
  throw new Exception(getMessage("error_access_denied"));
}

// get module config
$configfile = FOLDER_MODULES ."/". $page["module"] ."/". MODULE_CONFIG_FILENAME;
if (!file_exists($configfile)) {
	throw new Exception("File does not exist: " . $configfile);
}
$xml = simplexml_load_file($configfile);
$entityConfig = $xml->xpath("//adminpage[@id = '". $page["id"] . "']/entity[1]");
if (!$entityConfig) {
	throw new Exception("No entity config found.");
}
$overviewConfig = $entityConfig[0]->xpath("overview[1]");
if (!$overviewConfig) {
	throw new Exception("No overview config found.");
}

// shall delete and edit be logged?
$loggingEnabled = (boolean) $overviewConfig[0]->attributes()->logging;
if ($loggingEnabled) {
	$loggingColumns = (string) $overviewConfig[0]->attributes()->loggingcolumns;
	if (!strlen($loggingColumns)) {
		throw new Exception(getMessage("entitylogging_nologgingcolumns"));
	}
}

if (in_array($action,array('save','delete'),true)
    && ($_SERVER['REQUEST_METHOD']!=='POST' || !hash_equals($acCsrf,(string)($_POST['admincenter_csrf']??'')))) {
 http_response_code(403);
 echo createErrorMessage('Aktion konnte nicht bestätigt werden','Öffne die Verwaltung und bestätige die Aktion im Formular.',true);
 return;
}
if ($entity==='youth_league_membership' && in_array($action,['save','delete'],true)
    && RmdYouthCompetitionPlan::integrityReady($db)) {
    echo createErrorMessage('Jugendliga-Zuordnung','Verwende die automatische Zuordnung oder die Korrekturfunktion in der Jugendliga-Zentrale.',true);
    echo '<p><a href="?site=manage&amp;entity=youth_league">Jugendliga-Zentrale öffnen</a></p>';
    return;
}
if (isset($_REQUEST['id'])) $id = (int) $_REQUEST['id'];
if ($action==='save' && $show==='edit' && in_array($entity,['match','youthmatch'],true)
    && !empty($id) && AdminMatchOperations::resultProtected($db,$entity==='youthmatch',$id)) {
    echo createErrorMessage('Spielstand ist geschützt','Begonnene und abgeschlossene Begegnungen können nicht über das Stammdatenformular geändert werden.',true);
    return;
}

if ($show==='add') echo "<h1>". getMessage("entity_". $entity) ."</h1>";

// remove alias
$mainTable = (string) $entityConfig[0]->attributes()->dbtable;
$spaceTablePos = strrpos($mainTable, " ");
$mainTableAlias = ($spaceTablePos) ? substr($mainTable, $spaceTablePos) . "." : "";
$dbTableWithoutPrefix = ModuleConfigHelper::removeAliasFromDbTableName($entityConfig[0]->attributes()->dbtable);
if (!isset($tablePrefix)) {
	$tablePrefix = '';
}
$dbTable = $tablePrefix . $dbTableWithoutPrefix;

if (($entity === 'injurytype' || $entity === 'injury_type') && class_exists('InjuriesDataService')) {
	try {
		InjuriesDataService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if ($entity === 'youthcamp' && class_exists('YouthCampDataService')) {
	try {
		YouthCampDataService::ensureSchema($db);
		if (class_exists('YouthAcademyDataService')) YouthAcademyDataService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if (($entity === 'youth_league' || $entity === 'youth_league_membership' || $entity === 'youthmatch') && class_exists('YouthLeagueDataService')) {
	try {
		YouthLeagueDataService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if ($entity === 'player' && class_exists('PlayerGlobalAttributeService')) {
	try {
		PlayerGlobalAttributeService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if ($entity === 'friendlymatchblock' && class_exists('FriendlyMatchRequestService')) {
	try {
		FriendlyMatchRequestService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if ($entity === 'matchpreviewtext' && class_exists('MatchPreviewTextService')) {
	try {
		MatchPreviewTextService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if (($entity === 'referee' || $entity === 'refereeliga' || $entity === 'match') && class_exists('RefereeDataService')) {
	try {
		RefereeDataService::ensureSchema($db);
	} catch (Exception $e) {
	}
}
if ($entity === 'league' && class_exists('LeagueDataService')) {
	try {
		LeagueDataService::ensureLeagueLogoColumn($db, $dbTable);
		LeagueDataService::ensureLeagueStructureColumns($db, $dbTable);
	} catch (Exception $e) {
	}
}
if ($entity === 'league_prize_money' && class_exists('LeaguePrizeMoneyService')) {
	try {
		LeaguePrizeMoneyService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if ($entity === 'competitionlogo' && class_exists('CompetitionLogoService')) {
	try {
		CompetitionLogoService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if (($entity === 'rumorjournalist' || $entity === 'rumortemplate') && class_exists('SocialFeedDataService')) {
	try {
		SocialFeedDataService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if ($entity === 'sponsor' && class_exists('SponsorsDataService')) {
	try {
		SponsorsDataService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if ($entity === 'sportcourtjudgmenttemplate' && class_exists('SportCourtDataService')) {
	try {
		SportCourtDataService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if (($entity === 'stadiuminfrasanctionlog' || $entity === 'stadiumbuilding') && class_exists('StadiumInfrastructureSanctionsService')) {
	try {
		StadiumInfrastructureSanctionsService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if ($entity === 'trainingcamp' && class_exists('TrainingcampsDataService')) {
	try {
		TrainingcampsDataService::ensureSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if ((strpos($entity, 'fanshop_') === 0 || $entity === 'fanshop_product') && class_exists('FanshopDataService')) {
	try {
		FanshopDataService::ensureMasterDataSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}

// show overview by default
$showOverview = TRUE;

// process add/edit form action
if ($show == "add" || $show == "edit") {
	$showOverview = FALSE;
	$enableFileUpload = FALSE;

	// field config
	$fields = $entityConfig[0]->xpath("editform/field");
	$formFields = array();
	foreach($fields as $field) {
		$attrs = $field->attributes();

		if ($show == "add" && (boolean) $attrs["editonly"]) {
			continue;
		}

		// check permission
		$roles = (string) $attrs["roles"];
		if (strlen($roles) && (!isset($admin["r_admin"]) || !$admin["r_admin"])) {
			$rolesArr = explode(",", $roles);
			$hasRole = FALSE;
			foreach ($rolesArr as $requiredRole) {
				if (isset($admin[$requiredRole]) && $admin[$requiredRole]) {
					$hasRole = TRUE;
					break;
				}
			}

			if ($hasRole === FALSE) {
				continue;
			}
		}

		$fieldId = (string) $attrs["id"];
		$fieldInfo = array();
		$fieldInfo["type"] = (string) $attrs["type"];
		$fieldInfo["required"] = ($attrs["required"] == "true" && !($show == "edit" && $fieldInfo["type"] == "password"));
		$fieldInfo["readonly"] = (boolean) $attrs["readonly"];
		$fieldInfo["jointable"] = (string) $attrs["jointable"];
		$fieldInfo["entity"] = (string) $attrs["entity"];
		$fieldInfo["labelcolumns"] = (string) $attrs["labelcolumns"];
		$fieldInfo["selection"] = (string) $attrs["selection"];
		$fieldInfo["converter"] = (string) $attrs["converter"];
		$fieldInfo["validator"] = (string) $attrs["validator"];
		$fieldInfo["default"] = (string) $attrs["default"];
		if (isset($attrs["youthdisplay"])) {
			$fieldInfo["youthdisplay"] = (string) $attrs["youthdisplay"];
		}

		if ($fieldInfo["type"] == "file") {
			$enableFileUpload = TRUE;
		}

		$formFields[$fieldId] = $fieldInfo;
	}
    if ($entity === 'league' && !empty($admin['r_admin']) && RmdCalendarContractService::installed($db)) {
        $formFields['target_clubs']=array_replace($formFields['league_level'],['required'=>false,'default'=>'']);
        if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['target_clubs']) && $_POST['target_clubs']!==''
            && filter_var($_POST['target_clubs'],FILTER_VALIDATE_INT,['options'=>['min_range'=>2,'max_range'=>64]])===false) {
            throw new DomainException('Die Staffelgröße muss zwischen 2 und 64 liegen.');
        }
    }
	if ($entity === 'sponsor' && isset($formFields['liga_id']) && ($formFields['liga_id']['type'] ?? '') === 'foreign_key') {
		$formFields['liga_id']['placeholder'] = 'Alle Ligen';
	}
	if ($entity === 'competitionlogo' && isset($formFields['match_type']) && ($formFields['match_type']['type'] ?? '') === 'select') {
		// Eigene Labels — vermeidet Kollision mit option_el (Sprache „Griechisch“) und option_national (Verband).
		$formFields['match_type']['selectOptionKeyPrefix'] = 'option_competitionlogo_match_type_';
	}
	if ($entity === 'matchtext' && isset($formFields['aktion'])) {
		// Bestehende Installationen ohne Neuinstallation selbstheilend
		// aktualisieren, sobald die Spielberichtsmeldungen geöffnet werden.
		if (!class_exists('LivetickerBundledTextSeeder', false)) {
			$matchTextSeederFile = dirname(dirname(__DIR__))
				. '/classes/services/LivetickerBundledTextSeeder.class.php';
			if (is_file($matchTextSeederFile)) {
				require_once $matchTextSeederFile;
			}
		}
		if (class_exists('LivetickerBundledTextSeeder', false)) {
			try {
				LivetickerBundledTextSeeder::ensureBundledTexts($db);
			} catch (Throwable $e) {
				// Das Formular bleibt auch bei einem DB-Problem bedienbar.
			}
		}

		$matchTextCodes = array();
		if (class_exists('MatchTickerVariantService')) {
			try {
				foreach (MatchTickerVariantService::getAllActionCodesForAdmin() as $matchTextCode) {
					$matchTextCode = trim((string) $matchTextCode);
					if ($matchTextCode !== '') {
						$matchTextCodes[$matchTextCode] = true;
					}
				}
			} catch (Throwable $e) {
				// Paket- und Datenbankkategorien dienen unten als Fallback.
			}
		}
		$matchTextResult = @$db->connection->query(
			"SELECT DISTINCT `aktion` FROM `spiel_text` WHERE `active`=1 AND `aktion` IS NOT NULL AND `aktion` <> ''"
		);
		if ($matchTextResult) {
			while ($matchTextRow = $matchTextResult->fetch_array()) {
				$matchTextCode = trim((string) ($matchTextRow['aktion'] ?? ''));
				if ($matchTextCode !== '') {
					$matchTextCodes[$matchTextCode] = true;
				}
			}
			$matchTextResult->free();
		}
		$matchTextCodes = array_keys($matchTextCodes);
		sort($matchTextCodes, SORT_STRING);
		if (count($matchTextCodes)) {
			$formFields['aktion']['type'] = 'select';
			$formFields['aktion']['selection'] = implode(',', $matchTextCodes);
		}
	}
	$labelPrefix = "entity_". $entity ."_";

	// save
	if ($action == "save") {
		try {
			if ($admin['r_demo']) {
				throw new Exception(getMessage("validationerror_no_changes_as_demo"));
			}

			// Ensure language schema exists before saving player edits/creates.
			if ($entity === 'player' && class_exists('LanguagesDataService')) {
				try {
					LanguagesDataService::ensureSchema($db);
				} catch (Exception $e) {
					// fail open
				}
			}
			if (($entity === 'injurytype' || $entity === 'injury_type') && class_exists('InjuriesDataService')) {
				try {
					InjuriesDataService::ensureSchema($db);
				} catch (Exception $e) {
					// fail open
				}
			}
			if ($entity === 'youthcamp' && class_exists('YouthCampDataService')) {
				try {
					YouthCampDataService::ensureSchema($db);
				} catch (Exception $e) {
					// fail open
				}
			}
			if ($entity === 'youthplayer' && class_exists('YouthPlayersDataService')) {
				try {
					YouthPlayersDataService::ensureSchema($db);
				} catch (Throwable $e) {
					// fail open
				}
			}
			if ($entity === 'player' && $show === 'add' && class_exists('PlayerGlobalAttributeService')) {
				try {
					PlayerGlobalAttributeService::ensureSchema($db);
				} catch (Exception $e) {
					// fail open
				}
			}
			if ($entity === 'friendlymatchblock' && class_exists('FriendlyMatchRequestService')) {
				try {
					FriendlyMatchRequestService::ensureSchema($db);
				} catch (Exception $e) {
					// fail open
				}
			}
			if ($entity === 'matchpreviewtext' && class_exists('MatchPreviewTextService')) {
				try {
					MatchPreviewTextService::ensureSchema($db);
				} catch (Exception $e) {
					// fail open
				}
			}
			if ($entity === 'sponsor' && class_exists('SponsorsDataService')) {
				try {
					SponsorsDataService::ensureSchema($db);
				} catch (Exception $e) {
					// fail open
				}
			}
			if ($entity === 'sportcourtjudgmenttemplate' && class_exists('SportCourtDataService')) {
				try {
					SportCourtDataService::ensureSchema($db);
				} catch (Exception $e) {
					// fail open
				}
			}

			$transfersOldRow = null;
			$playerOldRow = null;
			if (in_array($entity,['player','youthplayer'],true) && $show === 'edit') {
				$playerSnap = $db->querySelect('*', $dbTable, 'id = %d', $id, 1);
				if ($playerSnap) {
					$playerOldRow = $playerSnap->fetch_array(MYSQLI_ASSOC);
					$playerSnap->free();
				}
			}
			if ($entity === 'transfers') {
				if (class_exists('AdvancedTransferDataService')) {
					try {
						AdvancedTransferDataService::ensureTransferInstallmentLogSchema($db);
					} catch (Throwable $e) {
						// fail open
					}
				}
				if (class_exists('YouthSolidarityDataService')) {
					try {
						YouthSolidarityDataService::ensureTransferSchema($db);
					} catch (Throwable $e) {
						// fail open
					}
				}
				if ($show === 'edit') {
					$tSnap = $db->querySelect('*', $dbTable, 'id = %d', $id, 1);
					if ($tSnap) {
						$transfersOldRow = $tSnap->fetch_array(MYSQLI_ASSOC);
						$tSnap->free();
					}
				}
			}

			// validate
			$dbcolumns = array();
			foreach ($formFields as $fieldId => $fieldInfo) {

				if ($fieldInfo["readonly"]) {
					continue;
				}

				if ($fieldInfo["type"] == "timestamp") {
					$dateObj = DateTime::createFromFormat(getConfig("date_format") .", H:i",
							$_POST[$fieldId ."_date"] .", ". $_POST[$fieldId ."_time"]);
					$fieldValue = ($dateObj) ? $dateObj->getTimestamp() : 0;
				} elseif ($fieldInfo["type"] == "boolean") {
					$fieldValue = (isset($_POST[$fieldId])) ? "1" : "0";
				} else {
					$fieldValue = (isset($_POST[$fieldId])) ? $_POST[$fieldId] : "";
				}

				FormBuilder::validateField($i18n, $fieldId, $fieldInfo, $fieldValue, $labelPrefix);

				// apply converter
				if (strlen($fieldInfo["converter"])) {
					$converter = new $fieldInfo["converter"]($i18n, $website);
					$fieldValue = $converter->toDbValue($fieldValue);
				}

				// convert date
				if (strlen($fieldValue) && $fieldInfo["type"] == "date") {
					$dateObj = DateTime::createFromFormat(getConfig("date_format"), $fieldValue);
					$fieldValue = $dateObj->format("Y-m-d");
				} else if ($fieldInfo["type"] == "timestamp" && $fieldInfo["readonly"] && $show == "add") {
					$fieldValue = getNowAsTimestamp();
				} else if ($fieldInfo["type"] == "file") {
					if (isset($_FILES[$fieldId]) && isset($_FILES[$fieldId]["tmp_name"]) && strlen($_FILES[$fieldId]["tmp_name"])) {
						$fieldValue = md5($entity . "-". getNowAsTimestamp());
						$fieldValue .= "." . FileUploadHelper::uploadImageFile($i18n, $fieldId, $fieldValue, $entity);
					} else {
						continue;
					}

				}

				// do not store read-only, except generated timestamp on adding
				if (!$fieldInfo["readonly"] or $fieldInfo["readonly"] && $fieldInfo["type"] == "timestamp"  && $show == "add") {
					$dbcolumns[$fieldId] = $fieldValue;
				}

			}

			if ($entity === 'matchtext' && class_exists('LivetickerTextContextService')) {
				$dbcolumns['context_hard'] = LivetickerTextContextService::normalizeContextJson(
					isset($dbcolumns['context_hard']) ? $dbcolumns['context_hard'] : ''
				);
				$dbcolumns['context_soft'] = LivetickerTextContextService::normalizeContextJson(
					isset($dbcolumns['context_soft']) ? $dbcolumns['context_soft'] : ''
				);
				$dbcolumns['variant_group'] = substr(
					preg_replace('/[^a-z0-9_\-]/i', '', (string) ($dbcolumns['variant_group'] ?? '')),
					0,
					80
				);
				$dbcolumns['length_type'] = in_array(($dbcolumns['length_type'] ?? ''), array('short', 'medium', 'long'), true)
					? (string) $dbcolumns['length_type'] : 'medium';
				$dbcolumns['intensity'] = in_array(($dbcolumns['intensity'] ?? ''), array('normal', 'important', 'dramatic', 'exceptional'), true)
					? (string) $dbcolumns['intensity'] : 'normal';
				$dbcolumns['selection_weight'] = (string) max(1, min(1000, (int) ($dbcolumns['selection_weight'] ?? 100)));
				$dbcolumns['context_version'] = '1';
			}

			if ($entity === 'player' && class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
				$pm = isset($dbcolumns['position_main']) ? trim((string) $dbcolumns['position_main']) : '';
				$pg = isset($dbcolumns['position']) ? (string) $dbcolumns['position'] : 'Mittelfeld';
				if (!strlen($pm) && class_exists('PlayerAttributeDefinitionService')) {
					$pm = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($pg);
				}
				$rawPs = array(
					isset($_POST['ps_1']) ? trim((string) $_POST['ps_1']) : '',
					isset($_POST['ps_2']) ? trim((string) $_POST['ps_2']) : '',
					isset($_POST['ps_3']) ? trim((string) $_POST['ps_3']) : '',
				);
				$cleanPs = PlayerPlayingStyleService::sanitizeAssignments($pm, $rawPs);
				if (!count($cleanPs) && $show === 'add') {
					$str = isset($dbcolumns['w_staerke']) ? (int) $dbcolumns['w_staerke'] : 50;
					if ($str < 1) {
						$str = 50;
					}
					$cleanPs = PlayerPlayingStyleService::generateRandomAssignments($pm, $str);
				}
				foreach (PlayerPlayingStyleService::toDbColumns($cleanPs) as $psk => $psv) {
					$dbcolumns[$psk] = $psv;
				}
			}
			if ($entity === 'youthplayer' && class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
				$pm = isset($dbcolumns['position_main']) ? trim((string) $dbcolumns['position_main']) : '';
				$pg = isset($dbcolumns['position']) ? (string) $dbcolumns['position'] : 'Mittelfeld';
				if (!strlen($pm) && class_exists('PlayerAttributeDefinitionService')) {
					$pm = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($pg);
				}
				$rawPs = array(
					isset($_POST['ps_1']) ? trim((string) $_POST['ps_1']) : '',
					isset($_POST['ps_2']) ? trim((string) $_POST['ps_2']) : '',
					isset($_POST['ps_3']) ? trim((string) $_POST['ps_3']) : '',
				);
				$cleanPs = PlayerPlayingStyleService::sanitizeAssignments($pm, $rawPs);
				if (!count($cleanPs) && $show === 'add') {
					$str = isset($dbcolumns['strength']) ? (int) $dbcolumns['strength'] : 50;
					$ageY = isset($dbcolumns['age']) ? (int) $dbcolumns['age'] : 16;
					$ytStyles = PlayerPlayingStyleService::generateYouthInitialPlaystyles($pm, max(1, min(99, $str)), max(14, min(21, $ageY)));
					$cleanPs = PlayerPlayingStyleService::sanitizeAssignments($pm, $ytStyles);
				}
				foreach (PlayerPlayingStyleService::toDbColumns($cleanPs) as $psk => $psv) {
					$dbcolumns[$psk] = $psv;
				}
			}
			if ($entity === 'youthplayer' && class_exists('PlayerGlobalAttributeService')) {
				PlayerGlobalAttributeService::ensureYouthplayerSchema($db);
				foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gk) {
					$col = PlayerGlobalAttributeService::getDbColumnForKey($gk);
					if (isset($_POST[$col]) && strlen(trim((string) $_POST[$col]))) {
						$dbcolumns[$col] = (string) max(1, min(99, (int) $_POST[$col]));
					}
				}
			}
			if ($entity === 'sponsor') {
				if (!isset($dbcolumns['liga_id']) || !strlen(trim((string) $dbcolumns['liga_id']))) {
					$dbcolumns['liga_id'] = '0';
				}
				if (!isset($dbcolumns['sponsor_type']) || !strlen(trim((string) $dbcolumns['sponsor_type']))) {
					$dbcolumns['sponsor_type'] = 'side';
				}
				// Same sponsor name => reuse existing logo automatically.
				$sponsorName = isset($dbcolumns['name']) ? trim((string) $dbcolumns['name']) : '';
				$logoMissing = (!isset($dbcolumns['bild']) || trim((string) $dbcolumns['bild']) === '');
				if ($logoMissing && $sponsorName !== '') {
					$excludeId = ($show === 'edit') ? (int) $id : 0;
					$where = "name = '%s' AND COALESCE(TRIM(bild), '') <> ''";
					$params = array($sponsorName);
					if ($excludeId > 0) {
						$where .= ' AND id <> %d';
						$params[] = $excludeId;
					}
					$logoRes = $db->querySelect('bild', 'sponsor', $where . ' ORDER BY id DESC', $params, 1);
					$logoRow = $logoRes ? $logoRes->fetch_array() : null;
					if ($logoRes) { $logoRes->free(); }
					if ($logoRow && isset($logoRow['bild']) && trim((string) $logoRow['bild']) !== '') {
						$dbcolumns['bild'] = trim((string) $logoRow['bild']);
					}
				}
			}
			if ($entity === 'youthplayer' && class_exists('YouthPlayersDataService')) {
				$ytid = isset($dbcolumns['team_id']) ? (int) $dbcolumns['team_id'] : 0;
				if ($ytid > 0 && !YouthPlayersDataService::vereinIsU19TeamForYouthPlayer($db, $ytid)) {
					throw new Exception(getMessage('youthplayer_save_err_team_not_u19'));
				}
			}
			if ($entity === 'youth_league_membership') {
				if (!isset($dbcolumns['saison_id']) || (int) $dbcolumns['saison_id'] < 1) {
					$autoSeasonId = 0;
					if (class_exists('YouthLeagueDataService')) {
						// Prefer open season for the youth league's country (otherwise multi-country setups may default to the wrong season).
						if (isset($dbcolumns['youth_league_id']) && (int) $dbcolumns['youth_league_id'] > 0) {
							$yl = YouthLeagueDataService::getLeagueById($db, (int) $dbcolumns['youth_league_id']);
							$land = $yl ? trim((string) ($yl['land'] ?? '')) : '';
							if ($land !== '') {
								$autoSeasonId = (int) YouthLeagueDataService::getOpenSeasonIdForLand($db, $land);
							}
						}
						if ($autoSeasonId < 1) {
							$autoSeasonId = (int) YouthLeagueDataService::getCurrentSeasonId($db);
						}
						if ($autoSeasonId < 1 && isset($dbcolumns['youth_league_id'])) {
							$autoSeasonId = (int) YouthLeagueDataService::getLatestMembershipSeasonIdForLeague($db, (int) $dbcolumns['youth_league_id']);
						}
						if ($autoSeasonId < 1) {
							$autoSeasonId = (int) YouthLeagueDataService::getLatestSeasonId($db);
						}
					}
					if ($autoSeasonId < 1) {
						$sRes = $db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
						$sRow = $sRes ? $sRes->fetch_array() : null;
						if ($sRes) { $sRes->free(); }
						$autoSeasonId = (int) ($sRow['id'] ?? 0);
					}
					if ($autoSeasonId < 1) {
						// Keep manual membership editing possible before first season/schedule exists.
						$autoSeasonId = 1;
					}
					$dbcolumns['saison_id'] = (string) $autoSeasonId;
				}
			}
			if ($entity === 'player' && class_exists('PlayerGlobalAttributeService')) {
				$posMain = isset($dbcolumns['position_main']) ? trim((string) $dbcolumns['position_main']) : '';
				$posGroup = isset($dbcolumns['position']) ? (string) $dbcolumns['position'] : 'Mittelfeld';
				if (!strlen($posMain) && class_exists('PlayerAttributeDefinitionService')) {
					$posMain = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($posGroup);
				}
				$gaInput = array_replace($_POST, ['base_strength' => (int) ($dbcolumns['w_staerke'] ?? 50) ?: 50]);
				$gaCols = PlayerGlobalAttributeService::buildColumnsFromInput($gaInput, $posMain, 0, true);
				foreach ($gaCols as $gk => $gv) {
					$dbcolumns[$gk] = $gv;
				}
			}
			if (($entity === 'player' || $entity === 'youthplayer') && class_exists('PlayerGlobalAttributeService')) {
				$adminPositionMain = isset($dbcolumns['position_main']) ? trim((string) $dbcolumns['position_main']) : '';
				$adminPositionGroup = isset($dbcolumns['position']) ? (string) $dbcolumns['position'] : 'Mittelfeld';
				if (!strlen($adminPositionMain) && class_exists('PlayerAttributeDefinitionService')) {
					$adminPositionMain = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($adminPositionGroup);
				}
				$dbcolumns = PlayerGlobalAttributeService::applyAdminPositionRules($dbcolumns, $_POST, $adminPositionMain);
			}

			if ($entity === 'transfers') {
				$numericKeys = array(
					'bid_id', 'directtransfer_amount', 'installment_seasons', 'installment_amount_per_season', 'installment_residual_amount',
					'directtransfer_loan_fee', 'directtransfer_loan_buy_option_price', 'directtransfer_loan_buy_obligation_price',
					'transfer_youth_solidarity_amount',
				);
				foreach ($numericKeys as $nk) {
					if (!isset($dbcolumns[$nk]) || $dbcolumns[$nk] === '' || $dbcolumns[$nk] === null) {
						$dbcolumns[$nk] = '0';
					}
				}
				if (!isset($dbcolumns['installment_seasons']) || (int) $dbcolumns['installment_seasons'] < 1) {
					$dbcolumns['installment_seasons'] = '1';
				}
				foreach (array('seller_user_id', 'buyer_user_id', 'seller_club_id', 'buyer_club_id', 'directtransfer_player1', 'directtransfer_player2') as $fkEmpty) {
					if (isset($dbcolumns[$fkEmpty]) && $dbcolumns[$fkEmpty] === '') {
						unset($dbcolumns[$fkEmpty]);
					}
				}
			}
			if ($entity === 'referee') {
				$internationalCategory = strtolower(trim((string) ($dbcolumns['international_category'] ?? 'none')));
				if (!in_array($internationalCategory, array('none', 'international', 'first', 'elite'), true)) {
					$internationalCategory = 'none';
				}
				$internationalLicense = !empty($dbcolumns['international_allowed']);
				if (!$internationalLicense) {
					$internationalCategory = 'none';
				} elseif ($internationalCategory === 'none') {
					$internationalCategory = 'international';
				}
				$dbcolumns['international_category'] = $internationalCategory;
				$dbcolumns['international_allowed'] = $internationalCategory === 'none' ? '0' : '1';
			}

			$savedId = 0;
			if ($show == "add") {
				if ($entity === 'club') {
					$ticketDefaults = TicketingService::defaultClubColumns();
					foreach (TicketingService::SECTORS as [$suffix]) {
						$legacy = 'preis_' . $suffix;
						if ($suffix !== 'gast' && !empty($dbcolumns[$legacy])) {
							[$minPrice,$maxPrice] = TicketingService::bounds();
							$price = max($minPrice,min($maxPrice,(int) $dbcolumns[$legacy]));
							$ticketDefaults[$legacy] = $ticketDefaults['preis_liga_' . $suffix] = $price;
						}
					}
					$dbcolumns = RmdClubInitialization::newClub($ticketDefaults + $dbcolumns);
				}
				if ($entity === 'club') {
					$savedId = ClubHistoryService::saveAdminClub($db, $dbTable, $dbcolumns, 0);
				} else {
					$db->queryInsert($dbcolumns, $dbTable);
					$savedId = (int) $db->getLastInsertedId();
				}
			} else {
				$whereCondition = "id = %d";
				$parameter = $id;
				if ($playerOldRow && ($state=AttributeGenerationService::recordManualChanges($playerOldRow,$dbcolumns))!==null) {
					$dbcolumns[GamePlayerDevelopmentService::STATE]=$state;
				}
				if ($entity === 'club') {
					$savedId = ClubHistoryService::saveAdminClub($db, $dbTable, $dbcolumns, (int) $id);
				} else {
					$db->queryUpdate($dbcolumns, $dbTable, $whereCondition, $parameter);
					$savedId = (int) $id;
				}

				// log action
				if ($loggingEnabled) {
					$result = $db->querySelect($loggingColumns, $dbTable, $whereCondition, $parameter);
					$item = $result->fetch_array(MYSQLI_ASSOC);
					$result->free();

					logAdminAction($website, LOG_TYPE_EDIT, $admin["name"], $entity, json_encode($item));
				}
			}
            if ($entity==='youthplayer' && $savedId>0 && !empty($dbcolumns['team_id'])) {
                RmdYouthCompetitionPlan::noticeSquad($db,(int)$dbcolumns['team_id'],RmdTestSeasonCenter::seasonTimestamp($db));
            }
			if ($entity === 'league' && $show === 'add' && $savedId > 0 && StadiumEconomyService::ready($db)) {
				StadiumEconomyService::initialize($db, $savedId);
			}

			if ($entity === 'sponsor' && $savedId > 0 && isset($dbcolumns['name']) && isset($dbcolumns['bild']) && trim((string) $dbcolumns['bild']) !== '') {
				// Keep logos in sync for sponsors with the same name.
				$db->queryUpdate(
					array('bild' => trim((string) $dbcolumns['bild'])),
					'sponsor',
					"name = '%s' AND id <> %d",
					array(trim((string) $dbcolumns['name']), $savedId)
				);
			}

			if ($entity === 'transfers' && $savedId > 0 && class_exists('TransferAdminReconcileService')) {
				try {
					TransferAdminReconcileService::reconcileAfterSave($db, $savedId, $dbcolumns, $transfersOldRow);
				} catch (Throwable $e) {
					// fail open: Transfer-Zeile ist gespeichert
				}
			}

			// A referee owns exactly one domestic league. Keep the legacy pool table in sync.
			if ($entity === 'referee' && class_exists('RefereeDataService')) {
				try {
					$rid = ($show == 'add') ? (int) $db->getLastInsertedId() : (int) $id;
					$lid = isset($dbcolumns['liga_id']) ? (int) $dbcolumns['liga_id'] : 0;
					if ($rid > 0) {
						RefereeDataService::ensureSchema($db);
						RefereeDataService::syncDomesticLeaguePool($db, $rid, $lid);
					}
				} catch (Throwable $e) {
					// fail open: the referee record itself has already been saved.
				}
			}

			if ($entity === 'youthplayer' && $savedId > 0 && class_exists('PlayerPotentialService')) {
				try {
					PlayerPotentialService::ensureSchema($db);
					$yPres = $db->querySelect('*', 'youthplayer', 'id = %d', $savedId, 1);
					$yRowPot = $yPres ? $yPres->fetch_array() : null;
					if ($yPres) {
						$yPres->free();
					}
					if ($yRowPot && (int) ($yRowPot['potenzial'] ?? 0) < 1) {
						PlayerPotentialService::ensureYouthPotenzialInDb($db, $yRowPot);
					}
				} catch (Throwable $e) {
					// ignore
				}
			}

			if ($entity === 'player' && class_exists('KopfballStaerkeService')) {
				$kopPid = ($show == 'add') ? (int) $db->getLastInsertedId() : (int) $id;
				if ($kopPid > 0) {
					KopfballStaerkeService::applyToPlayerId($db, $kopPid);
				}
			}

			if ($entity === "player" && class_exists("PlayerMarketValueHistoryService") && isset($dbcolumns['marktwert'])) {
				PlayerMarketValueHistoryService::ensureSchema($db);
				$mvPid = ($show == "add") ? (int) $db->getLastInsertedId() : (int) $id;
				if ($mvPid > 0) {
					$mvVid = isset($dbcolumns['verein_id']) ? (int) $dbcolumns['verein_id'] : 0;
					PlayerMarketValueHistoryService::recordSeniorChange($db, $mvPid, (int) $dbcolumns['marktwert'], $mvVid);
				}
			}

			if ($entity === "player" && class_exists("PlayerAttributeDefinitionService")) {
				$playerSyncId = ($show == "add") ? (int) $db->getLastInsertedId() : (int) $id;

				$playerPaAnyMeaningful = FALSE;
				$playerPaFilled = 0;
				for ($pai = 1; $pai <= 8; $pai++) {
					$pk = "pa_" . $pai;
					if (!isset($dbcolumns[$pk])) {
						continue;
					}
					$raw = trim((string) $dbcolumns[$pk]);
					if (!strlen($raw)) {
						continue;
					}
					$n = filter_var($raw, FILTER_VALIDATE_INT);
					if ($n === FALSE || $n < 1 || $n > 99) {
						continue;
					}
					$playerPaAnyMeaningful = TRUE;
					$playerPaFilled++;
				}
				$playerPaAllEight = ($playerPaFilled === 8);
				// The edit form always posts all pa_* fields. Only derive strength from
				// attributes when an attribute was actually changed, otherwise a manual
				// w_staerke value would be overwritten immediately after saving.
				$playerPaChanged = ($show == 'add');
				if (!$playerPaChanged && is_array($playerOldRow)) {
					for ($pai = 1; $pai <= 8; $pai++) {
						$pk = "pa_" . $pai;
						if (isset($dbcolumns[$pk])
								&& (int) $dbcolumns[$pk] !== (int) ($playerOldRow[$pk] ?? 0)) {
							$playerPaChanged = TRUE;
							break;
						}
					}
				}

				$playerGeneratedSlots = FALSE;
				if ($show == "add" && $playerSyncId > 0 && class_exists("PlayerAttributeDefinitionService")
						&& !$playerPaAllEight) {
					$paRes = $db->querySelect("*", $dbTable, "id = %d", $playerSyncId, 1);
					$paRow = $paRes->fetch_array();
					$paRes->free();
					if ($paRow) {
						$anchor = max(1, min(99, (int) ($paRow['w_staerke'] ?? 50) ?: 50));
						$posG = isset($paRow["position"]) ? $paRow["position"] : "Mittelfeld";
						$pm = (isset($paRow["position_main"]) && strlen((string) $paRow["position_main"]))
							? $paRow["position_main"]
							: PlayerAttributeDefinitionService::defaultMainPositionFromGroup($posG);
						$gen = PlayerAttributeDefinitionService::generateSlotsInCorridor($pm, $anchor - 6, $anchor + 6);
						for ($pai = 1; $pai <= 8; $pai++) {
							$pk = "pa_" . $pai;
							if (!isset($dbcolumns[$pk])) {
								continue;
							}
							$raw = trim((string) $dbcolumns[$pk]);
							if (!strlen($raw)) {
								continue;
							}
							$n = filter_var($raw, FILTER_VALIDATE_INT);
							if ($n !== FALSE && $n >= 1 && $n <= 99) {
								$gen[$pk] = (string) $n;
							}
						}
						$drow = array_merge($paRow, $gen, array("position_main" => $pm));
						$leg = PlayerAttributeDefinitionService::deriveLegacyStrengthsFromPaRow($drow);
						$upd = $gen;
						$upd["w_staerke"] = (string) $leg["w_staerke"];
						$upd["w_technik"] = (string) $leg["w_technik"];
						$upd["w_kondition"] = (string) $leg["w_kondition"];
						$db->queryUpdate($upd, $dbTable, "id = %d", $playerSyncId);
						$playerGeneratedSlots = TRUE;
					}
				}

				if (!$playerGeneratedSlots && $playerPaAnyMeaningful && $playerPaChanged && $playerSyncId > 0) {
					$paRes = $db->querySelect("*", $dbTable, "id = %d", $playerSyncId, 1);
					$paRow = $paRes->fetch_array();
					$paRes->free();
					if ($paRow) {
						PlayerAttributeDefinitionService::syncLegacyColumnsInDb($db, $paRow);
					}
				}
			}

			// Keep reserve/child team colors in sync with parent club colors.
			if ($entity === 'club' && class_exists('ReserveTeamsDataService')) {
				try {
					$clubSyncId = ($show == 'add') ? (int) $db->getLastInsertedId() : (int) $id;
					if ($clubSyncId > 0) {
						if (method_exists('ReserveTeamsDataService', 'syncChildTeamColorsByParent')) {
							ReserveTeamsDataService::syncChildTeamColorsByParent($db, $clubSyncId);
						} else if (method_exists('ReserveTeamsDataService', 'syncAllChildTeamColors')) {
							// Backward-safe fallback if an older class version is loaded at runtime.
							ReserveTeamsDataService::syncAllChildTeamColors($db);
						}
					}
				} catch (Throwable $e) {
					// fail open
				}
			}

			echo createSuccessMessage(getMessage("alert_save_success"), "", true);

			$showOverview = TRUE;
		} catch (Exception $e) {
			echo createErrorMessage(getMessage("subpage_error_alertbox_title"), $e->getMessage(), true);
		}
	}
}

if ($show == "add") {
	include(__DIR__ . "/manage-add.inc.php");
} else if($show == "edit") {
	include(__DIR__ . "/manage-edit.inc.php");
	if (!$showOverview && !empty($admin['r_admin']) && empty($admin['r_demo'])
		&& in_array($entity, ['league','stadium'], true) && StadiumEconomyService::ready($db)) {
		require __DIR__ . '/../includes/stadium-economy-' . ($entity === 'league' ? 'league' : 'vip') . '.php';
	}
}

if ($showOverview) {
    if ($entity==='youth_league') require __DIR__.'/rmd-youth-competition-overview.inc.php';
	if (in_array($entity,['match','youthmatch'],true)) require __DIR__.'/manage-match-overview.inc.php';
	else include(__DIR__ . "/manage-overview.inc.php");
}

?>
