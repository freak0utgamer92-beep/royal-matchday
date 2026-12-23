<?php
/**
 * User view model for youth camps.
 */
class YouthCampModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return getConfig("youth_enabled") && getConfig("youth_academy_enabled", 1);
	}

	public function getTemplateParameters() {
		$user = $this->_websoccer->getUser();
		$teamId = $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		YouthCampDataService::ensureSchema($this->_db);
		YouthAcademyDataService::ensureSchema($this->_db);
		// Creates the free initial local site once for existing and new academies,
		// before the camps are read for this response.
		$academy = YouthAcademyDataService::getAcademy($this->_db, $teamId);
		YouthCampDataService::processAutomation($this->_websoccer, $this->_db);
		YouthAcademyDataService::processConfiguredAutomation($this->_websoccer, $this->_db, $teamId);

		$definitions = YouthCampDataService::getCampDefinitions($this->_db, true);
		$teamCamps = YouthCampDataService::getTeamCamps($this->_db, $teamId);
		$offers = YouthCampDataService::getOpenOffersByTeam($this->_db, $teamId);
		$academyPlayers = YouthAcademyDataService::getPlayers($this->_db, $teamId);
		$academyMatches = YouthAcademyDataService::getMatches($this->_db, $teamId, 10);
		$academyHistory = YouthAcademyDataService::getHistory($this->_db, $teamId, 20);

		$teamCampByCamp = array();
		foreach ($teamCamps as $tc) {
			$teamCampByCamp[(int) $tc['camp_id']] = $tc;
		}

		$now = getNowAsTimestamp();
		$generateDays = max(1, YouthCampDataService::getConfigOrDefaultInt('youth_camp_generate_days', 7));
		$generateSecs = max(1, $generateDays) * 24 * 3600;
		foreach ($teamCamps as &$tcRef) {
			$tcRef['next_generation_ts'] = 0;
			if (($tcRef['status'] ?? '') === 'active') {
				$lastGen = (int) ($tcRef['last_generation_ts'] ?? 0);
				$tcRef['next_generation_ts'] = ($lastGen > 0) ? ($lastGen + $generateSecs) : ($now + $generateSecs);
			}
		}
		unset($tcRef);

		foreach ($offers as &$offer) {
			$offer['nation_flagfile'] = PlayersDataService::getFlagFilename((string) ($offer['nation'] ?? ''));
			$offer['remaining_seconds'] = max(0, (int) (($offer['expires_ts'] ?? 0) - $now));
			$offer['remaining_days'] = (int) ceil($offer['remaining_seconds'] / (24 * 3600));
			$confidence=(int)($offer['scouting_confidence']??20);$offer['talent_visible']=$confidence>=30?(int)($offer['talent']??0):0;
			$offer['potential_label']=$confidence<35?'Noch unsicher':(((int)($offer['estimated_potential_max']??0)>=85)?'Hoch':(((int)($offer['estimated_potential_max']??0)>=72)?'Solide':'Begrenzt'));
		}
		unset($offer);
		$pathway = YouthPathwayService::getClubPathway($this->_db, $teamId);
		$offers = YouthPathwayService::decorateCampOffers($offers);
		$academyYouthReadiness = max(0, (int) getConfig('youth_academy_readiness_youth', 60));
		$academyReserveReadiness = max(0, (int) getConfig('youth_academy_readiness_reserve', 80));
		$academyMinYouthAge = max(14, (int) getConfig('youth_academy_min_age_youth', 15));
		$academyPlayers = YouthPathwayService::decorateAcademyPlayers(
			$academyPlayers,
			$pathway,
			$academyYouthReadiness,
			$academyReserveReadiness,
			$academyMinYouthAge
		);
		$observingCount = 0;
		foreach ($offers as $offerRow) if (($offerRow['observation_status'] ?? '') === 'observing') $observingCount++;

		$configuredMax = max(1, (int) getConfig('youth_academy_max_locations', 5));
		$levelLimits = array(1 => min(1, $configuredMax), 2 => min(3, $configuredMax), 3 => $configuredMax);
		$maxCamps = $levelLimits[(int) $academy['level']];
		$staff=array();if(class_exists('StaffsDataService')){$staff=StaffsDataService::getActiveStaffByPositionForTeam($this->_db,$teamId);}
		$club=array();$cr=$this->_db->querySelect('name,finanz_budget,bild AS team_logo','verein','id = %d',$teamId,1);$club=$cr->fetch_array();$cr->free();
		$activeLocations=0;$dailyCost=0;$nextScout=0;$found=0;foreach($teamCamps as &$tc){$tc=array_merge($tc,$this->locationPresentation($tc));if($tc['status']==='active'){$activeLocations++;$dailyCost+=(int)$tc['daily_cost'];if((int)$tc['next_generation_ts']>0&&($nextScout===0||(int)$tc['next_generation_ts']<$nextScout))$nextScout=(int)$tc['next_generation_ts'];}$found+=(int)($tc['generated_players_total']??0);}unset($tc);
		foreach($definitions as &$def)$def=array_merge($def,$this->locationPresentation($def));unset($def);
		$nextMatch=(int)$academy['last_match_ts']+7*86400;

		$academyNextCost = (int) $academy['level'] === 1
			? YouthCampDataService::getConfigOrDefaultInt('youth_academy_level2_cost', 3000000)
			: YouthCampDataService::getConfigOrDefaultInt('youth_academy_level3_cost', 8000000);
		return array(
			'campDefinitions' => $definitions,
			'teamCamps' => $teamCamps,
			'teamCampByCamp' => $teamCampByCamp,
			'offers' => $offers,
			'youthDevelopmentPolicy' => YouthPathwayService::getDevelopmentPolicy(),
			'youthTransferPolicy' => YouthTransferPolicyService::getSummary($this->_websoccer),
			'maxCamps' => $maxCamps,'academy'=>$academy,'academyPlayers'=>$academyPlayers,'academyMatches'=>$academyMatches,'academyHistory'=>$academyHistory,'academyPlayerCount'=>count($academyPlayers),'academyFree'=>max(0,(int)$academy['capacity']-count($academyPlayers)),'academyObservationFree'=>max(0,(int)$academy['observation_slots']-$observingCount),'academyNextCost'=>$academyNextCost,'academyMaxLevel'=>max(1,(int)getConfig('youth_academy_max_level',3)),'academyYouthReadiness'=>$academyYouthReadiness,'academyReserveReadiness'=>$academyReserveReadiness,'academyMinYouthAge'=>$academyMinYouthAge,'academyPlayerDailyCost'=>YouthCampDataService::getConfigOrDefaultInt('youth_academy_player_daily_cost',1500),'staff'=>$staff,'club'=>$club,'activeLocations'=>$activeLocations,'dailyLocationCost'=>$dailyCost,'nextScoutTs'=>$nextScout,'foundTotal'=>$found,'nextAcademyMatchTs'=>$nextMatch,'youthPathway'=>$pathway,'hasReserve'=>$pathway['has_reserve']
		);
	}
	private function locationPresentation(array $camp) {
		$country = strtolower((string) ($camp['camp_country'] ?? $camp['country'] ?? ''));
		$name = (string) ($camp['camp_name'] ?? $camp['name'] ?? 'Standort');
		$image = 'munich.webp';
		$flag = '🌍';
		if (strpos($country, 'brasil') !== false) {
			$image = 'saopaulo.webp'; $flag = '🇧🇷';
		} elseif (strpos($country, 'span') !== false) {
			$image = 'barcelona.webp'; $flag = '🇪🇸';
		} elseif (strpos($country, 'ital') !== false) {
			$image = 'coverciano.webp'; $flag = '🇮🇹';
		} elseif (strpos($country, 'eng') !== false) {
			$image = 'london.webp'; $flag = '🏴';
		} elseif (strpos($country, 'argentin') !== false) {
			$image = 'saopaulo.webp'; $flag = '🇦🇷';
		} elseif (strpos($country, 'frank') !== false) {
			$image = 'lisbon.webp'; $flag = '🇫🇷';
		} elseif (strpos($country, 'deutsch') !== false) {
			$image = 'munich.webp'; $flag = '🇩🇪';
		}
		$specialization = (string) ($camp['specialization'] ?? '');
		if ($specialization === '' || $specialization === 'Vielseitige Talente') {
			if (strpos($country, 'brasil') !== false || strpos($country, 'argentin') !== false) $specialization = 'Kreative Offensivtalente';
			elseif (strpos($country, 'ital') !== false) $specialization = 'Defensive & taktische Talente';
			elseif (strpos($country, 'span') !== false) $specialization = 'Technische Talente';
			elseif (strpos($country, 'deutsch') !== false) $specialization = 'Athletik & Pressing';
			else $specialization = 'Vielseitige Talente';
		}
		$storedImage = trim((string) ($camp['camp_image'] ?? $camp['image'] ?? ''));
		$bundledImage = YouthCampDataService::getBundledCampImage($name, $storedImage);
		$visualPath = $bundledImage !== ''
			? 'uploads/youthcamp/' . $bundledImage
			: ($storedImage !== '' ? (strpos($storedImage, '://') !== false ? $storedImage : 'uploads/youthcamp/' . $storedImage) : 'img/trainingcamp/' . $image);
		return array(
			'display_name' => strtoupper($name),
			'visual_path' => $visualPath,
			'visual_external' => strpos($visualPath, '://') !== false,
			'flag' => $flag,
			'specialization' => $specialization,
			'rating' => max(3, min(5, round(((int) ($camp['quality'] ?? 70)) / 20)))
		);
	}
}

?>
