<?php
/******************************************************
 * Jugendspieler per Transfermarkt-Link anlegen (ähnlich Auktionsspieler).
 ******************************************************/

$mainTitle = getMessage('youthplayer-tm-create_navlabel');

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
		PlayerGlobalAttributeService::ensureYouthplayerSchema($db);
	} catch (Exception $e) {
		// fail open
	}
}
if (class_exists('YouthPlayersDataService')) {
	YouthPlayersDataService::ensureSchema($db);
}

$youthTmCreateHideForm = false;

if (!function_exists('youthTmCreateTxt')) {
	function youthTmCreateTxt($key, $fallback) {
		$txt = getMessage($key);
		if (!is_string($txt) || $txt === '' || strpos($txt, '???') === 0) {
			return (string) $fallback;
		}
		return $txt;
	}
}

if (!function_exists('youthTmCreateAgeFromBirthdayDe')) {
	function youthTmCreateAgeFromBirthdayDe($birthdayDdMmYyyy) {
		$bd = trim((string) $birthdayDdMmYyyy);
		if ($bd === '') {
			return 16;
		}
		$gd = DateTime::createFromFormat('d.m.Y', $bd);
		if (!$gd) {
			return 16;
		}
		$now = new DateTime('today');
		return max(14, min(21, (int) $gd->diff($now)->y));
	}
}

if (!function_exists('youthTmCreateExtractFromUrl')) {
	/**
	 * @return array<string,mixed>
	 */
	function youthTmCreateExtractFromUrl($tmUrl) {
		$tmUrl = trim((string) $tmUrl);
		if ($tmUrl === '') {
			throw new Exception(youthTmCreateTxt('youthplayer_tm_create_err_no_url', 'Transfermarkt-Link fehlt.'));
		}
		if (!class_exists('TransfermarktImportService')) {
			throw new Exception(youthTmCreateTxt('youthplayer_tm_create_err_no_service', 'TransfermarktImportService nicht verfügbar.'));
		}
		$fetch = TransfermarktImportService::fetchUrl($tmUrl);
		$html = (string) ($fetch['html'] ?? '');
		if ($html === '') {
			throw new Exception(youthTmCreateTxt('youthplayer_tm_create_err_fetch', 'Transfermarkt-Seite konnte nicht geladen werden.'));
		}

		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		$xp = new DOMXPath($doc);
		$getText = function($query) use ($xp) {
			$n = $xp->query($query);
			if (!$n || !$n->length) {
				return '';
			}
			return trim(preg_replace('/\s+/', ' ', (string) $n->item(0)->textContent));
		};
		$name = $getText("//h1[contains(@class,'data-header__headline')]");
		if ($name === '') {
			throw new Exception(youthTmCreateTxt('youthplayer_tm_create_err_name', 'Spielername auf Transfermarkt nicht gefunden.'));
		}
		$name = preg_replace('/\s+/', ' ', trim((string) $name));
		$parts = preg_split('/\s+/', $name);
		$vorname = isset($parts[0]) ? (string) $parts[0] : '';
		$nachname = count($parts) > 1 ? trim((string) substr($name, strlen($vorname))) : '';

		$positionText = $getText("//li[contains(@class,'data-header__label')][contains(.,'Position')]/span[contains(@class,'data-header__content')]");
		if ($positionText === '') {
			$positionText = $getText("//span[contains(@class,'data-header__content') and contains(.,'Mittelfeld') or contains(.,'Sturm') or contains(.,'Abwehr') or contains(.,'Torwart')]");
		}
		if ($positionText === '' && preg_match('/Position[^:]*:\s*([^<\n]+)/iu', $html, $pmPos)) {
			$positionText = trim((string) $pmPos[1]);
		}
		$posLower = function_exists('mb_strtolower') ? mb_strtolower($positionText, 'UTF-8') : strtolower($positionText);
		$position = 'Mittelfeld';
		$positionMain = 'ZM';
		if (strpos($posLower, 'tor') !== false || strpos($posLower, 'goalkeeper') !== false) {
			$position = 'Torwart';
			$positionMain = 'T';
		} elseif (strpos($posLower, 'verteid') !== false || strpos($posLower, 'defender') !== false || strpos($posLower, 'abwehr') !== false || strpos($posLower, 'libero') !== false) {
			$position = 'Abwehr';
			if (strpos($posLower, 'links') !== false || strpos($posLower, 'left') !== false) {
				$positionMain = 'LV';
			} elseif (strpos($posLower, 'rechts') !== false || strpos($posLower, 'right') !== false) {
				$positionMain = 'RV';
			} else {
				$positionMain = 'IV';
			}
		} elseif (strpos($posLower, 'sturm') !== false || strpos($posLower, 'angriff') !== false || strpos($posLower, 'forward') !== false || strpos($posLower, 'striker') !== false) {
			$position = 'Sturm';
			$positionMain = 'MS';
		} else {
			$position = 'Mittelfeld';
			if (strpos($posLower, 'offensiv') !== false || strpos($posLower, 'zentral offensiv') !== false) {
				$positionMain = 'OM';
			} elseif (strpos($posLower, 'defensiv') !== false) {
				$positionMain = 'DM';
			} elseif (strpos($posLower, 'links') !== false || strpos($posLower, 'left') !== false) {
				$positionMain = 'LM';
			} elseif (strpos($posLower, 'rechts') !== false || strpos($posLower, 'right') !== false) {
				$positionMain = 'RM';
			} else {
				$positionMain = 'ZM';
			}
		}

		$mwText = $getText("//a[contains(@href,'marktwertverlauf')]");
		$marktwert = TransfermarktImportService::parseMarketValueDe($mwText);
		$marktwert = max(0, (int) $marktwert);

		$nation = $getText("(//img[contains(@class,'flaggenrahmen') or contains(@src,'flaggen') or contains(@src,'flags')])[1]/@title");
		if ($nation === '') {
			$nation = $getText("(//img[contains(@class,'flaggenrahmen') or contains(@src,'flaggen') or contains(@src,'flags')])[1]/@alt");
		}
		if ($nation === '') {
			$nation = 'Deutschland';
		}

        $profile=TransfermarktImportService::parsePlayerProfileBundleFromHtml($html);
        $birthday=(string)($profile['geburtstag']??'');
		$age = youthTmCreateAgeFromBirthdayDe($birthday);

		$height = 0;
		$heightText = $getText("//li[contains(@class,'data-header__label')][contains(.,'Größe') or contains(.,'Height')]/span[contains(@class,'data-header__content')]");
		if (preg_match('/(\d{1,2})[,\.](\d{2})\s*m/u', $heightText, $m)) {
			$height = (int) round((((int) $m[1]) * 100) + (int) $m[2]);
		} elseif (preg_match('/(\d{2,3})\s*cm/u', $heightText, $m)) {
			$height = (int) $m[1];
		}

		$starkerFuss = '';
		$footText = $getText("//li[contains(@class,'data-header__label')][contains(.,'Fuß') or contains(.,'Foot')]/span[contains(@class,'data-header__content')]");
		if ($footText === '' && preg_match('/(Fuß|Foot)[^:]*:\s*([^<\n]+)/iu', $html, $fm)) {
			$footText = trim((string) $fm[2]);
		}
		$footLower = function_exists('mb_strtolower') ? mb_strtolower($footText, 'UTF-8') : strtolower($footText);
		if (strpos($footLower, 'rechts') !== false || strpos($footLower, 'right') !== false) {
			$starkerFuss = 'rechts';
		} elseif (strpos($footLower, 'links') !== false || strpos($footLower, 'left') !== false) {
			$starkerFuss = 'links';
		} elseif (strpos($footLower, 'beid') !== false || strpos($footLower, 'both') !== false) {
			$starkerFuss = 'beidfuessig';
		}

		$allowedMain = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
		$positionSecond = '';
		$positionThird = '';
		$secondary = TransfermarktImportService::extractSecondaryMainPositionsFromPlayerProfileHtml($html, 3);
		if (is_array($secondary)) {
			foreach ($secondary as $p) {
				$p = trim((string) $p);
				if ($p === '' || !in_array($p, $allowedMain, true) || $p === $positionMain) {
					continue;
				}
				if ($positionSecond === '') {
					$positionSecond = $p;
				} elseif ($positionThird === '' && $p !== $positionSecond) {
					$positionThird = $p;
					break;
				}
			}
		}

		if (class_exists('TransfermarktImportService')) {
			$bundle = TransfermarktImportService::parseYouthTmProfileBundleFromHtml($html);
			if (strlen(trim((string) ($bundle['position_main'] ?? '')))) {
				$positionMain = trim((string) $bundle['position_main']);
			}
			if (strlen(trim((string) ($bundle['position'] ?? '')))) {
				$position = trim((string) $bundle['position']);
			}
			if (strlen(trim((string) ($bundle['position_second'] ?? '')))) {
				$positionSecond = trim((string) $bundle['position_second']);
			}
			if (strlen(trim((string) ($bundle['position_third'] ?? '')))) {
				$positionThird = trim((string) $bundle['position_third']);
			}
			if (strlen(trim((string) ($bundle['nation'] ?? '')))) {
				$nation = trim((string) $bundle['nation']);
			}
			if (strlen(trim((string) ($bundle['starker_fuss'] ?? '')))) {
				$starkerFuss = trim((string) $bundle['starker_fuss']);
			}
		}

		$strength = 50;
		if (class_exists('YouthPlayersDataService')) {
			$strength = YouthPlayersDataService::estimateStrengthFromMarketValue($marktwert, $age, md5($tmUrl . '|' . $vorname . '|' . $nachname));
		}

		$geburtstagDisp = '';
		if ($birthday !== '') {
			$gdb = DateTime::createFromFormat('d.m.Y', $birthday);
			if ($gdb) {
				try {
					$geburtstagDisp = $gdb->format(getConfig('date_format'));
				} catch (Throwable $e) {
					$geburtstagDisp = $birthday;
				}
			}
		}

		return array(
			'firstname' => $vorname,
			'lastname' => $nachname,
			'age' => $age,
			'geburtstag' => $geburtstagDisp,
			'position' => $position,
			'position_main' => $positionMain,
			'position_second' => $positionSecond,
			'position_third' => $positionThird,
			'nation' => $nation,
			'groesse' => ($height >= 140 && $height <= 220) ? $height : '',
			'starker_fuss' => $starkerFuss,
			'marktwert' => $marktwert,
			'strength' => $strength,
			'tm_birthday_de' => $birthday,
		);
	}
}

if (!function_exists('youthTmMergeSkillPreviewIntoPost')) {
	function youthTmMergeSkillPreviewIntoPost($db) {
		if (!class_exists('YouthPlayersDataService')) {
			return;
		}
		$row = array(
			'id' => 0,
			'position' => isset($_POST['position']) ? trim((string) $_POST['position']) : 'Mittelfeld',
			'position_main' => isset($_POST['position_main']) ? trim((string) $_POST['position_main']) : '',
			'position_second' => isset($_POST['position_second']) ? trim((string) $_POST['position_second']) : '',
			'position_third' => isset($_POST['position_third']) ? trim((string) $_POST['position_third']) : '',
			'strength' => isset($_POST['strength']) ? max(1, min(99, (int) $_POST['strength'])) : 50,
			'age' => isset($_POST['age']) ? max(14, min(21, (int) $_POST['age'])) : 16,
			'marktwert' => isset($_POST['marktwert']) ? max(0, (int) $_POST['marktwert']) : 0,
			'potenzial' => isset($_POST['potenzial']) ? max(0, min(99, (int) $_POST['potenzial'])) : 0,
		);
		foreach (YouthPlayersDataService::computeYouthDerivedSkillsPreview($db, $row) as $qk => $qv) {
			$_POST[$qk] = $qv;
		}
	}
}

if (!function_exists('youthTmCreateExtractFmInsideData')) {
}

if ($action === 'load_tm_youth') {
	try {
		$tmUrl = isset($_POST['tm_player_url']) ? trim((string) $_POST['tm_player_url']) : '';
		$prefill = youthTmCreateExtractFromUrl($tmUrl);
		foreach ($prefill as $k => $v) {
			$_POST[$k] = $v;
		}
		$_POST['tm_player_url'] = $tmUrl;
		youthTmMergeSkillPreviewIntoPost($db);
		echo createSuccessMessage(getMessage('alert_save_success'), youthTmCreateTxt('youthplayer_tm_create_tm_loaded', 'Transfermarkt-Daten wurden übernommen. Speichern erzeugt Attribute, globale Werte und Spielerstile automatisch.'), true);
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), $e->getMessage(), true);
	}
}

if ($action === 'recalc_youth_marktwert') {
	try {
		$mv = isset($_POST['marktwert']) ? max(0, (int) $_POST['marktwert']) : 0;
		$age = isset($_POST['age']) ? max(14, min(21, (int) $_POST['age'])) : 16;
		if (class_exists('YouthPlayersDataService')) {
			$_POST['strength'] = YouthPlayersDataService::estimateStrengthFromMarketValue($mv, $age, 'recalc');
		}
		youthTmMergeSkillPreviewIntoPost($db);
		echo createSuccessMessage(getMessage('alert_save_success'), youthTmCreateTxt('youthplayer_tm_create_recalc_ok', 'Stärke wurde aus Marktwert und Alter neu geschätzt.'), true);
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), $e->getMessage(), true);
	}
}

if ($action === 'save_youth_tm' && isset($_POST['youth_tm_save_token'])) {

	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {

		try {

			$firstname = isset($_POST['firstname']) ? trim((string) $_POST['firstname']) : '';
			$lastname = isset($_POST['lastname']) ? trim((string) $_POST['lastname']) : '';
			if (!strlen($firstname) || !strlen($lastname)) {
				throw new Exception(getMessage('validationerror_required'));
			}

			$teamIdRaw = isset($_POST['team_id']) ? trim((string) $_POST['team_id']) : '';
			$teamId = strlen($teamIdRaw) ? max(0, (int) $teamIdRaw) : 0;
			if ($teamId > 0 && class_exists('YouthPlayersDataService') && !YouthPlayersDataService::vereinIsU19TeamForYouthPlayer($db, $teamId)) {
				throw new Exception(getMessage('youthplayer_save_err_team_not_u19'));
			}

			$age = isset($_POST['age']) ? max(14, min(21, (int) $_POST['age'])) : 16;

			$position = isset($_POST['position']) ? trim((string) $_POST['position']) : 'Mittelfeld';
			$allowedGroup = array('Torwart', 'Abwehr', 'Mittelfeld', 'Sturm');
			if (!in_array($position, $allowedGroup, true)) {
				$position = 'Mittelfeld';
			}

			$allowedMain = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
			$positionMain = isset($_POST['position_main']) ? trim((string) $_POST['position_main']) : '';
			if (strlen($positionMain) && !in_array($positionMain, $allowedMain, true)) {
				$positionMain = '';
			}
			if ($positionMain === '' && class_exists('PlayerAttributeDefinitionService')) {
				$positionMain = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($position);
			} elseif ($positionMain === '') {
				$positionMain = 'ZM';
			}

			$positionSecond = isset($_POST['position_second']) ? trim((string) $_POST['position_second']) : '';
			if (strlen($positionSecond) && !in_array($positionSecond, $allowedMain, true)) {
				$positionSecond = '';
			}
			if ($positionSecond === $positionMain) {
				$positionSecond = '';
			}

			$positionThird = isset($_POST['position_third']) ? trim((string) $_POST['position_third']) : '';
			if (strlen($positionThird) && !in_array($positionThird, $allowedMain, true)) {
				$positionThird = '';
			}
			if ($positionThird === $positionMain || $positionThird === $positionSecond) {
				$positionThird = '';
			}

			$nation = isset($_POST['nation']) ? trim((string) $_POST['nation']) : 'Deutschland';
			if (!strlen($nation)) {
				throw new Exception(sprintf(getMessage('validationerror_required'), getMessage('entity_youthplayer_nation')));
			}

			$groesse = isset($_POST['groesse']) && (int) $_POST['groesse'] > 0 ? (int) $_POST['groesse'] : 0;
			if ($groesse > 0 && ($groesse < 140 || $groesse > 220)) {
				$groesse = 0;
			}

			$starkerFuss = isset($_POST['starker_fuss']) ? trim((string) $_POST['starker_fuss']) : '';
			$allowedFuss = array('links', 'rechts', 'beidfuessig');
			if (!strlen($starkerFuss) || !in_array($starkerFuss, $allowedFuss, true)) {
				$starkerFuss = (mt_rand(1, 100) <= 5 ? 'beidfuessig' : (mt_rand(1, 100) <= 35 ? 'links' : 'rechts'));
			}

			$marktwert = isset($_POST['marktwert']) ? max(0, (int) $_POST['marktwert']) : 0;
			$strength = 50;
			if (isset($_POST['strength']) && strlen(trim((string) $_POST['strength']))) {
				$strength = max(1, min(99, (int) $_POST['strength']));
			} elseif (class_exists('YouthPlayersDataService')) {
				$strength = YouthPlayersDataService::estimateStrengthFromMarketValue($marktwert, $age, 'save|' . $firstname . '|' . $lastname);
			}

			$potenzial = isset($_POST['potenzial']) ? max(0, min(99, (int) $_POST['potenzial'])) : 0;

			$geburtstagDb = '';
			if (isset($_POST['geburtstag']) && strlen(trim((string) $_POST['geburtstag']))) {
                $entered=trim((string)$_POST['geburtstag']);
                $format=(string)getConfig('date_format');
                $parsed=DateTimeImmutable::createFromFormat('!'.$format,$entered);
                if ($parsed && $parsed->format($format)===$entered) $entered=$parsed->format('Y-m-d');
                $geburtstagDb=TransfermarktImportService::normalizeImportedBirthday($entered)??'';
                if ($geburtstagDb==='') throw new DomainException('Bitte ein gültiges Geburtsdatum angeben oder das Feld leer lassen.');
                $age=(int)GamePlayerDevelopmentService::age(['geburtstag'=>$geburtstagDb],(int)getNowAsTimestamp());
			}

			$cols = array(
				'team_id' => $teamId > 0 ? (string) $teamId : '',
				'firstname' => $firstname,
				'lastname' => $lastname,
				'age' => (string) $age,
				'position' => $position,
				'position_main' => $positionMain,
				'position_second' => $positionSecond,
				'position_third' => $positionThird,
				'nation' => $nation,
				'groesse' => $groesse > 0 ? (string) $groesse : '',
				'starker_fuss' => $starkerFuss,
				'strength' => (string) $strength,
				'strength_last_change' => '0',
				'st_goals' => '0',
				'st_matches' => '0',
				'st_assists' => '0',
				'st_cards_yellow' => '0',
				'st_cards_yellow_red' => '0',
				'st_cards_red' => '0',
				'transfer_fee' => '0',
				'marktwert' => (string) $marktwert,
				'potenzial' => (string) $potenzial,
				'professional_to_youth_ts' => '0',
			);
			if ($geburtstagDb !== '') {
				$cols['geburtstag'] = $geburtstagDb;
			}

			$previewRow = array(
				'id' => 0,
				'position' => $position,
				'position_main' => $positionMain,
				'position_second' => $positionSecond,
				'position_third' => $positionThird,
				'strength' => $strength,
				'age' => $age,
				'marktwert' => $marktwert,
				'potenzial' => $potenzial,
			);
			if (class_exists('YouthPlayersDataService')) {
				foreach (YouthPlayersDataService::computeYouthDerivedSkillsPreview($db, $previewRow) as $dk => $dv) {
					$cols[$dk] = (string) $dv;
				}
			}
			for ($pai = 1; $pai <= 8; $pai++) {
				$pk = 'pa_' . $pai;
				if (isset($_POST[$pk]) && strlen(trim((string) $_POST[$pk]))) {
					$cols[$pk] = (string) max(1, min(99, (int) $_POST[$pk]));
				}
			}
			for ($psi = 1; $psi <= 3; $psi++) {
				$psk = 'ps_' . $psi;
				if (array_key_exists($psk, $_POST)) {
					$cols[$psk] = trim((string) $_POST[$psk]);
				}
			}
			if (class_exists('PlayerGlobalAttributeService')) {
				foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gk) {
					$gc = PlayerGlobalAttributeService::getDbColumnForKey($gk);
					if (isset($_POST[$gc]) && strlen(trim((string) $_POST[$gc]))) {
						$cols[$gc] = (string) max(1, min(99, (int) $_POST[$gc]));
					}
				}
			}

			$tmId=ExternalPlayerIdentityService::transfermarktIdFromUrl(trim((string)($_POST['tm_player_url']??'')));
			$identity=ExternalPlayerIdentityService::transfermarktImport($db,$tmId,$firstname.' '.$lastname,$geburtstagDb,'youthplayer',
				static function() use($db,$cols) {
					$db->queryInsert($cols,'youthplayer');
					return (int)$db->getLastInsertedId();
				});
			if ($identity['status']!=='created') throw new Exception('Der Spieler ist bereits vorhanden oder seine Identität muss geprüft werden.');
			$newId=$identity['id'];
			if ($newId < 1) {
				throw new Exception(youthTmCreateTxt('youthplayer_tm_create_err_insert', 'Speichern fehlgeschlagen.'));
			}
			RmdYouthCompetitionPlan::noticeSquad($db,(int)$teamId,RmdTestSeasonCenter::seasonTimestamp($db));
			if (class_exists('PlayerPotentialService')) {
				try {
					PlayerPotentialService::ensureSchema($db);
					$pr = $db->querySelect('*', 'youthplayer', 'id = %d', $newId, 1);
					$yIns = $pr ? $pr->fetch_array() : null;
					if ($pr) {
						$pr->free();
					}
					if ($yIns && (int) ($yIns['potenzial'] ?? 0) < 1) {
						PlayerPotentialService::ensureYouthPotenzialInDb($db, $yIns);
					}
				} catch (Throwable $e) {
					// ignore
				}
			}

			$editUrl = '?site=manage&amp;entity=youthplayer&amp;show=edit&amp;id=' . $newId;
			echo createSuccessMessage(getMessage('alert_save_success'),
				getMessage('youthplayer_tm_create_success') . ' ID ' . $newId . '.', true);
			echo '<p><a class="btn btn-primary" href="' . $editUrl . '">' . youthTmCreateTxt('youthplayer_tm_create_link_edit', 'Eintrag bearbeiten') . '</a> ';
			echo '<a class="btn btn-secondary" href="?site=' . escapeOutput($site) . '">' . youthTmCreateTxt('youthplayer_tm_create_another', 'Weiteren anlegen') . '</a></p>';
			$youthTmCreateHideForm = true;

		} catch (Exception $e) {
			echo createErrorMessage(getMessage('subpage_error_alertbox_title'), $e->getMessage(), true);
		}
	}
}

if (!$youthTmCreateHideForm) {

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p class="text-muted">' . youthTmCreateTxt('youthplayer_tm_create_intro',
	'Transfermarkt-Profil-Link einfügen, Daten übernehmen, Verein wählen und speichern. Attribute (pa_*), globale Attribute (ga_*) und Spielerstile werden aus Marktwert-Korridor und Position automatisch gesetzt (Spielerstile mit Jugend-Logik).') . '</p>';
echo '<p><a class="btn btn-sm btn-outline-secondary" href="?site=manage&amp;entity=youthplayer&amp;show=add">' . youthTmCreateTxt('youthplayer_tm_create_link_classic', 'Klassisches Anlege-Formular') . '</a></p>';

$clubs = array();
if (class_exists('YouthPlayersDataService')) {
	$vw = YouthPlayersDataService::vereinWhereSqlForYouthTeamAdmin($db) . ' ORDER BY name ASC';
	$res = $db->querySelect('id, name', 'verein', $vw, array(), 2000);
	while ($r = $res->fetch_array()) {
		$clubs[] = $r;
	}
	$res->free();
}

if (!count($clubs)) {
	echo '<div class="alert alert-warning">' . getMessage('youthplayer_tm_create_warn_no_u19_clubs') . '</div>';
}

$mainOpts = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
$posOpts = array('Torwart', 'Abwehr', 'Mittelfeld', 'Sturm');

?>
<form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="save_youth_tm" />
	<input type="hidden" name="youth_tm_save_token" value="1" />
	<input type="hidden" name="tm_birthday_de" value="<?php echo isset($_POST['tm_birthday_de']) ? escapeOutput((string) $_POST['tm_birthday_de']) : ''; ?>" />

	<fieldset class="mb-3">
		<legend><?php echo youthTmCreateTxt('youthplayer_tm_create_legend_tm', 'Transfermarkt'); ?></legend>
		<div class="mb-2" style="padding:10px;border:1px solid #ddd;background:#fafafa;">
			<label class="form-label" for="tm_player_url"><strong><?php echo youthTmCreateTxt('youthplayer_tm_create_tm_url_label', 'Transfermarkt-Spielerlink'); ?></strong></label>
			<input type="url" class="form-control" name="tm_player_url" id="tm_player_url"
				placeholder="https://www.transfermarkt.de/.../profil/spieler/..."
				value="<?php echo isset($_POST['tm_player_url']) ? escapeOutput($_POST['tm_player_url']) : ''; ?>" />
			<div class="form-text small text-muted"><?php echo youthTmCreateTxt('youthplayer_tm_create_tm_url_hint', 'Profil-URL einfügen und „Aus TM übernehmen“ wählen.'); ?></div>
			<div style="margin-top:8px;">
				<button type="submit" formnovalidate class="btn btn-secondary" name="action" value="load_tm_youth"><?php echo youthTmCreateTxt('youthplayer_tm_create_tm_import_button', 'Aus TM übernehmen'); ?></button>
			</div>
		</div>
		<p><a href="?site=player-data-engine&amp;view=source">FMInside-Ausgangswerte im Import Center vormerken</a></p>
		<?php if (!empty($_POST['tm_birthday_de'])) { ?>
			<p class="small text-muted"><?php echo youthTmCreateTxt('youthplayer_tm_create_birthday_label', 'Geburtsdatum (TM)'); ?>: <?php echo escapeOutput((string) $_POST['tm_birthday_de']); ?></p>
		<?php } ?>
	</fieldset>

	<fieldset class="mb-3">
		<legend><?php echo youthTmCreateTxt('youthplayer_tm_create_legend_player', 'Spieler'); ?></legend>

		<div class="mb-2">
			<label class="form-label" for="team_id"><?php echo getMessage('entity_youthplayer_team_id'); ?></label>
			<select class="form-select" name="team_id" id="team_id">
				<option value=""><?php echo youthTmCreateTxt('youthplayer_tm_create_team_none', '— kein Verein —'); ?></option>
				<?php foreach ($clubs as $c) {
					$lab = class_exists('YouthPlayersDataService') ? YouthPlayersDataService::appendYouthTeamLabel((string) $c['name']) : (string) $c['name'];
				?>
				<option value="<?php echo (int) $c['id']; ?>"<?php if (isset($_POST['team_id']) && (string) $_POST['team_id'] === (string) $c['id']) echo ' selected'; ?>><?php echo escapeOutput($lab); ?></option>
				<?php } ?>
			</select>
		</div>

		<div class="mb-2">
			<label class="form-label" for="firstname"><strong><?php echo getMessage('entity_youthplayer_firstname'); ?></strong></label>
			<input type="text" class="form-control" name="firstname" id="firstname" required
				value="<?php echo isset($_POST['firstname']) ? escapeOutput($_POST['firstname']) : ''; ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="lastname"><strong><?php echo getMessage('entity_youthplayer_lastname'); ?></strong></label>
			<input type="text" class="form-control" name="lastname" id="lastname" required
				value="<?php echo isset($_POST['lastname']) ? escapeOutput($_POST['lastname']) : ''; ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="age"><strong><?php echo getMessage('entity_youthplayer_age'); ?></strong></label>
			<input type="number" class="form-control" name="age" id="age" required min="14" max="21" step="1"
				value="<?php echo isset($_POST['age']) ? (int) $_POST['age'] : ''; ?>" />
		</div>
		<div class="mb-2">
			<label class="form-label" for="geburtstag"><?php echo getMessage('entity_youthplayer_geburtstag'); ?></label>
			<input type="text" class="form-control" name="geburtstag" id="geburtstag" autocomplete="off"
				placeholder="<?php echo escapeOutput(getConfig('date_format')); ?>"
				value="<?php echo isset($_POST['geburtstag']) ? escapeOutput((string) $_POST['geburtstag']) : ''; ?>" />
			<div class="form-text small text-muted"><?php echo getMessage('entity_youthplayer_geburtstag_help'); ?></div>
		</div>

		<div class="mb-2">
			<label class="form-label" for="position"><?php echo getMessage('entity_youthplayer_position'); ?></label>
			<select class="form-select" name="position" id="position" required>
				<?php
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
				<option value=""><?php echo youthTmCreateTxt('youthplayer_tm_create_position_main_empty', '— automatisch —'); ?></option>
				<?php
				$pms = isset($_POST['position_main']) ? $_POST['position_main'] : '';
				foreach ($mainOpts as $m) {
					$lab = hasMessage('option_' . $m) ? getMessage('option_' . $m) : $m;
					echo '<option value="' . escapeOutput($m) . '"' . ($pms === $m ? ' selected' : '') . '>' . escapeOutput($lab) . '</option>';
				}
				?>
			</select>
		</div>
		<div class="row">
			<div class="col-md-6 mb-2">
				<label class="form-label" for="position_second"><?php echo getMessage('entity_player_position_second'); ?></label>
				<select class="form-select" name="position_second" id="position_second">
					<option value=""><?php echo youthTmCreateTxt('youthplayer_tm_create_optional', 'optional'); ?></option>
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
					<option value=""><?php echo youthTmCreateTxt('youthplayer_tm_create_optional', 'optional'); ?></option>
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
			<label class="form-label" for="nation"><?php echo getMessage('entity_youthplayer_nation'); ?></label>
			<input type="text" class="form-control" name="nation" id="nation" required
				value="<?php echo isset($_POST['nation']) ? escapeOutput($_POST['nation']) : 'Deutschland'; ?>" />
		</div>
		<div class="row">
			<div class="col-md-6 mb-2">
				<label class="form-label" for="groesse"><?php echo getMessage('entity_youthplayer_groesse'); ?></label>
				<input type="number" class="form-control" name="groesse" id="groesse" min="140" max="220" step="1"
					value="<?php echo isset($_POST['groesse']) && (int) $_POST['groesse'] > 0 ? (int) $_POST['groesse'] : ''; ?>" />
			</div>
			<div class="col-md-6 mb-2">
				<label class="form-label" for="starker_fuss"><?php echo getMessage('entity_youthplayer_starker_fuss'); ?></label>
				<select class="form-select" name="starker_fuss" id="starker_fuss">
					<option value=""><?php echo youthTmCreateTxt('youthplayer_tm_create_optional', 'optional'); ?></option>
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

		<div class="mb-2">
			<label class="form-label" for="marktwert"><strong><?php echo getMessage('entity_youthplayer_marktwert'); ?></strong></label>
			<input type="number" class="form-control" name="marktwert" id="marktwert" min="0" step="1"
				value="<?php echo (isset($_POST['marktwert']) && (string) $_POST['marktwert'] !== '') ? (int) $_POST['marktwert'] : ''; ?>" />
			<div style="margin-top:6px;">
				<button type="submit" formnovalidate class="btn btn-secondary btn-sm" name="action" value="recalc_youth_marktwert"><?php echo youthTmCreateTxt('youthplayer_tm_create_recalc_button', 'Stärke aus Marktwert schätzen'); ?></button>
			</div>
		</div>
		<div class="mb-2">
			<label class="form-label" for="strength"><strong><?php echo getMessage('entity_youthplayer_strength'); ?></strong></label>
			<input type="number" class="form-control" name="strength" id="strength" min="1" max="99" step="1"
				value="<?php echo isset($_POST['strength']) ? (int) $_POST['strength'] : ''; ?>" />
			<div class="form-text small text-muted"><?php echo youthTmCreateTxt('youthplayer_tm_create_strength_hint', 'Wird aus TM-Marktwert vorbelegt; Attribut-Korridor nutzt dieselbe MW-Logik wie Profis.'); ?></div>
		</div>
		<div class="mb-2">
			<label class="form-label" for="potenzial"><?php echo getMessage('entity_youthplayer_potenzial'); ?></label>
			<input type="number" class="form-control" name="potenzial" id="potenzial" min="0" max="99" step="1"
				value="<?php echo isset($_POST['potenzial']) ? (int) $_POST['potenzial'] : 0; ?>" />
		</div>
	</fieldset>

	<fieldset class="mb-3">
		<legend><?php echo getMessage('youthplayer_tm_create_legend_skills'); ?></legend>
		<p class="text-muted small"><?php echo getMessage('youthplayer_tm_create_skills_hint'); ?></p>
		<?php
		$fpg = isset($_POST['position']) ? $_POST['position'] : 'Mittelfeld';
		$fpm = isset($_POST['position_main']) ? trim((string) $_POST['position_main']) : '';
		if (!strlen($fpm) && class_exists('PlayerAttributeDefinitionService')) {
			$fpm = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($fpg);
		}
		$tmPaLabels = class_exists('PlayerAttributeDefinitionService')
			? PlayerAttributeDefinitionService::getAdminFormLabelsForMain($fpm, $fpg)
			: array();
		?>
		<div class="row">
		<?php
		for ($pai = 1; $pai <= 8; $pai++) {
			$lid = 'pa_' . $pai;
			$pv = isset($_POST[$lid]) ? (int) $_POST[$lid] : '';
			$paLab = isset($tmPaLabels[$pai - 1]) ? $tmPaLabels[$pai - 1] : getMessage('entity_youthplayer_pa_' . $pai);
			echo '<div class="col-md-3 col-6 mb-2">';
			echo '<label class="form-label" for="' . escapeOutput($lid) . '">' . escapeOutput($paLab) . '</label>';
			echo '<input type="number" class="form-control" name="' . escapeOutput($lid) . '" id="' . escapeOutput($lid) . '" min="1" max="99" value="' . ($pv > 0 ? (int) $pv : '') . '" />';
			echo '</div>';
		}
		?>
		</div>
		<?php
		$entity = 'youthplayer';
		include __DIR__ . '/manage-player-playstyles-fields.inc.php';
		include __DIR__ . '/manage-youthplayer-global-attrs.inc.php';
		?>
	</fieldset>

	<div class="form-actions">
		<input type="submit" class="btn btn-primary" value="<?php echo getMessage('button_save'); ?>" />
		<a class="btn btn-secondary" href="?site=manage&amp;entity=youthplayer"><?php echo getMessage('button_cancel'); ?></a>
	</div>
</form>

<?php
if (class_exists('PlayerAttributeDefinitionService')) {
$paMapJson = json_encode(PlayerAttributeDefinitionService::getAdminFormLabelsMapForJson(), JSON_UNESCAPED_UNICODE);
$paDefJson = PlayerAttributeDefinitionService::getDefaultMainPositionJsonForAdmin();
?>
<script>
(function(){
	var MAP = <?php echo $paMapJson; ?>;
	var DEF = <?php echo $paDefJson; ?>;
	var GROUP_ALLOWED = {
		'Torwart': ['T'],
		'Abwehr': ['LV', 'IV', 'RV'],
		'Mittelfeld': ['LM', 'RM', 'DM', 'OM', 'ZM'],
		'Sturm': ['LS', 'RS', 'MS']
	};
	function effectiveMain() {
		var form = document.querySelector('form.form-horizontal');
		var pmEl = form ? form.querySelector('select[name="position_main"]') : null;
		var pgEl = form ? form.querySelector('select[name="position"]') : null;
		var m = (pmEl && pmEl.value) ? String(pmEl.value).replace(/^\s+|\s+$/g, '') : '';
		var g = (pgEl && pgEl.value) ? String(pgEl.value).replace(/^\s+|\s+$/g, '') : '';
		if (m && g && GROUP_ALLOWED[g] && GROUP_ALLOWED[g].indexOf(m) < 0) {
			m = '';
		}
		if (!m && g && DEF && typeof DEF === 'object' && DEF[g]) {
			m = DEF[g];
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
		if (typeof window._owsAdminRefillPlaystyles === 'function') {
			window._owsAdminRefillPlaystyles();
		}
	}
	document.addEventListener('DOMContentLoaded', function() {
		var form = document.querySelector('form.form-horizontal');
		if (!form) return;
		var pmEl = form.querySelector('select[name="position_main"]');
		var pgEl = form.querySelector('select[name="position"]');
		if (pmEl) pmEl.addEventListener('change', applyPaLabels);
		if (pgEl) pgEl.addEventListener('change', applyPaLabels);
		applyPaLabels();
	});
})();
</script>

<?php
}
} // !$youthTmCreateHideForm
