<?php
/** Existing youth camps are the international scouting locations of Youth Academy 2.0. */
class YouthCampLegacyModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return getConfig('youth_enabled') && getConfig('youth_camp_enabled');
	}

	public function getTemplateParameters() {
		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) throw new Exception(getMessage('feature_requires_team'));

		YouthCampDataService::ensureSchema($this->_db);
		YouthAcademyDataService::ensureSchema($this->_db);
		YouthCampDataService::processAutomation($this->_websoccer, $this->_db);

		$definitions = YouthCampDataService::getCampDefinitions($this->_db, true);
		$teamCamps = YouthCampDataService::getTeamCamps($this->_db, $teamId);
		$offers = YouthCampDataService::getOpenOffersByTeam($this->_db, $teamId);
		$academy = YouthAcademyDataService::getAcademy($this->_db, $teamId);
		$academyPlayers = YouthAcademyDataService::getPlayers($this->_db, $teamId);
		$academyMatches = YouthAcademyDataService::getMatches($this->_db, $teamId, 3);

		$now = getNowAsTimestamp();
		$generateSeconds = max(1, YouthCampDataService::getConfigOrDefaultInt('youth_camp_generate_days', 7)) * 86400;
		$activeLocations = 0;
		$dailyLocationCost = 0;
		$nextScoutTs = 0;
		$foundTotal = 0;
		foreach ($teamCamps as &$camp) {
			$last = (int) ($camp['last_generation_ts'] ?? 0);
			$camp['next_generation_ts'] = ($camp['status'] ?? '') === 'active' ? ($last > 0 ? $last + $generateSeconds : $now + $generateSeconds) : 0;
			$camp = array_merge($camp, $this->locationPresentation($camp));
			if (($camp['status'] ?? '') === 'active') {
				$activeLocations++;
				$dailyLocationCost += (int) ($camp['daily_cost'] ?? 0);
				if ($camp['next_generation_ts'] > 0 && ($nextScoutTs === 0 || $camp['next_generation_ts'] < $nextScoutTs)) $nextScoutTs = $camp['next_generation_ts'];
			}
			$foundTotal += (int) ($camp['generated_players_total'] ?? 0);
		}
		unset($camp);
		foreach ($definitions as &$definition) $definition = array_merge($definition, $this->locationPresentation($definition));
		unset($definition);

		$teamCampByCamp = array();
		foreach ($teamCamps as $camp) $teamCampByCamp[(int) $camp['camp_id']] = $camp;
		foreach ($offers as &$offer) {
			$offer['nation_flagfile'] = PlayersDataService::getFlagFilename((string) ($offer['nation'] ?? ''));
			$offer['remaining_days'] = max(0, (int) ceil(((int) $offer['expires_ts'] - $now) / 86400));
			$confidence = (int) ($offer['scouting_confidence'] ?? 20);
			$offer['talent_visible'] = $confidence >= 30 ? (int) ($offer['talent'] ?? 0) : 0;
			$offer['potential_label'] = $confidence < 35 ? 'Noch unsicher' : (((int) ($offer['estimated_potential_max'] ?? 0) >= 85) ? 'Hoch' : 'Solide');
		}
		unset($offer);

		$configuredMax = max(1, (int) getConfig('youth_academy_max_locations', 5));
		$limits = array(1 => min(1, $configuredMax), 2 => min(3, $configuredMax), 3 => $configuredMax);
		$level = max(1, min(3, (int) $academy['level']));
		$maxCamps = $limits[$level];
		$staff = array();
		if (class_exists('StaffsDataService')) $staff = StaffsDataService::getActiveStaffByPositionForTeam($this->_db, $teamId);
		$club = array();
		$clubResult = $this->_db->querySelect('name, finanz_budget, bild AS team_logo', 'verein', 'id = %d', $teamId, 1);
		if ($clubResult) {
			$club = $clubResult->fetch_array();
			$clubResult->free();
		}

		$readyPlayer = null;
		$readinessLimit = max(0, (int) getConfig('youth_academy_readiness_youth', 60));
		foreach ($academyPlayers as $player) {
			if ((int) ($player['youth_readiness'] ?? 0) >= $readinessLimit) { $readyPlayer = $player; break; }
		}

		return array(
			'campDefinitions' => $definitions,
			'teamCamps' => $teamCamps,
			'teamCampByCamp' => $teamCampByCamp,
			'offers' => $offers,
			'maxCamps' => $maxCamps,
			'academy' => $academy,
			'academyPlayerCount' => count($academyPlayers),
			'academyPlayers' => $academyPlayers,
			'academyMatches' => $academyMatches,
			'readyPlayer' => $readyPlayer,
			'staff' => $staff,
			'club' => $club,
			'activeLocations' => $activeLocations,
			'dailyLocationCost' => $dailyLocationCost,
			'nextScoutTs' => $nextScoutTs,
			'nextScoutDays' => $nextScoutTs > 0 ? max(0, (int) ceil(($nextScoutTs - $now) / 86400)) : 0,
			'foundTotal' => $foundTotal
		);
	}

	private function locationPresentation(array $camp) {
		$country = strtolower((string) ($camp['camp_country'] ?? $camp['country'] ?? ''));
		$name = (string) ($camp['camp_name'] ?? $camp['name'] ?? 'Standort');
		$image = 'munich.webp';
		$flag = '🌍';
		if (strpos($country, 'brasil') !== false) { $image = 'saopaulo.webp'; $flag = '🇧🇷'; }
		elseif (strpos($country, 'span') !== false) { $image = 'barcelona.webp'; $flag = '🇪🇸'; }
		elseif (strpos($country, 'ital') !== false) { $image = 'coverciano.webp'; $flag = '🇮🇹'; }
		elseif (strpos($country, 'eng') !== false) { $image = 'london.webp'; $flag = '🏴'; }
		elseif (strpos($country, 'nieder') !== false) { $image = 'amsterdam.webp'; $flag = '🇳🇱'; }
		elseif (strpos($country, 'portug') !== false) { $image = 'lisbon.webp'; $flag = '🇵🇹'; }
		elseif (strpos($country, 'argentin') !== false) { $image = 'saopaulo.webp'; $flag = '🇦🇷'; }
		elseif (strpos($country, 'frank') !== false) { $image = 'lisbon.webp'; $flag = '🇫🇷'; }
		elseif (strpos($country, 'deutsch') !== false) { $image = 'munich.webp'; $flag = '🇩🇪'; }

		$storedImage = trim((string) ($camp['camp_image'] ?? $camp['image'] ?? ''));
		$bundledImage = YouthCampDataService::getBundledCampImage($name, $storedImage);
		if ($bundledImage !== '') {
			$visualPath = 'uploads/youthcamp/' . $bundledImage;
		} elseif ($storedImage !== '') {
			$visualPath = strpos($storedImage, '://') !== false ? $storedImage : 'uploads/youthcamp/' . $storedImage;
		} else {
			$visualPath = 'img/trainingcamp/' . $image;
		}
		$specialization = trim((string) ($camp['specialization'] ?? ''));
		if ($specialization === '' || $specialization === 'Vielseitige Talente') {
			if (strpos($country, 'brasil') !== false || strpos($country, 'argentin') !== false) $specialization = 'Kreative Offensivtalente';
			elseif (strpos($country, 'ital') !== false) $specialization = 'Defensive Talente';
			elseif (strpos($country, 'span') !== false) $specialization = 'Technische Talente';
			elseif (strpos($country, 'deutsch') !== false) $specialization = 'Athletik & Taktik';
			else $specialization = 'Vielseitige Talente';
		}
		return array(
			'display_name' => strtoupper($name),
			'visual_path' => $visualPath,
			'visual_external' => strpos($visualPath, '://') !== false,
			'flag' => $flag,
			'specialization' => $specialization,
			'rating' => max(1, min(5, (int) round(((int) ($camp['quality'] ?? 70)) / 20)))
		);
	}
}
?>
