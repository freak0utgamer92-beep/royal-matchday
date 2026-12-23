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

/**
 * Provides data for starting a new souting execution and also determines whether execution is possible at all.
 */
class YouthScoutingModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return getConfig("youth_enabled") && getConfig("youth_scouting_enabled");
	}

	public function getTemplateParameters() {

		$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		YouthScoutingMissionService::ensureSchema($this->_db);
		YouthScoutingMissionService::finalizeDueMissions($this->_websoccer, $this->_db, $clubId);

		$lastExecutionTimestamp = YouthPlayersDataService::getLastScoutingExecutionTime($this->_websoccer, $this->_db, $clubId);
		$nextPossibleExecutionTimestamp = $lastExecutionTimestamp + getConfig("youth_scouting_break_hours") * 3600;
		$now = getNowAsTimestamp();

		$scouts = array();
		$countries = array();
		$confederations = array();
		$selectedConf = '';
		$countryPoints = array();
		$countriesExtra = array();
		$activeMissions = YouthScoutingMissionService::getActiveMissions($this->_db, $clubId);
		$activeMission = count($activeMissions) ? $activeMissions[0] : null;
		$readyReport = YouthScoutingMissionService::getReadyReport($this->_db, $clubId);
		$reportCandidates = array();
		$activeReportCandidate = null;
		$previousReportCandidate = null;
		$nextReportCandidate = null;
		$reportMeta = array(
			'scout_quote' => '',
			'region_insights' => array(),
			'talent_distribution' => array()
		);
		if ($readyReport) {
			$reportCandidates = YouthScoutingMissionService::getReportCandidates($this->_db, (int) $readyReport["id"]);
			$reportCandidates = $this->decorateReportCandidates($reportCandidates, $readyReport);
			$requestedCandidateId = (int) $this->_websoccer->getRequestParameter('candidate');
			$openCandidates = array_values(array_filter($reportCandidates, function($candidate) { return (string) ($candidate['decision'] ?? '') === 'open'; }));
			$activeIndex = 0;
			foreach ($openCandidates as $index => $candidate) if ((int) ($candidate['id'] ?? 0) === $requestedCandidateId) { $activeIndex = $index; break; }
			if (count($openCandidates)) {
				$activeReportCandidate = $openCandidates[$activeIndex];
				if ($activeIndex > 0) $previousReportCandidate = $openCandidates[$activeIndex - 1];
				if ($activeIndex + 1 < count($openCandidates)) $nextReportCandidate = $openCandidates[$activeIndex + 1];
			}
			$reportMeta = $this->buildReportMeta($reportCandidates, $readyReport);
		}
		$scoutDuration = YouthScoutingMissionService::normalizeDuration($this->_websoccer->getRequestParameter("duration"));
		$scoutPositionGroup = YouthScoutingMissionService::normalizePositionGroup($this->_websoccer->getRequestParameter('position_group'));
		$scoutSearchFocus = YouthScoutingMissionService::normalizeSearchFocus($this->_websoccer->getRequestParameter('search_focus'));
		$durationProfiles = YouthScoutingMissionService::durationProfiles();
		$allScoutRows=YouthPlayersDataService::getScouts($this->_websoccer,$this->_db);$activeScoutCount=count($allScoutRows);$selectedScout=null;$requestedScoutId=(int)$this->_websoccer->getRequestParameter('scoutid');if($requestedScoutId>0){try{$selectedScout=YouthPlayersDataService::getScoutById($this->_websoccer,$this->_db,$this->_i18n,$requestedScoutId);}catch(Exception $e){$selectedScout=null;}}
		foreach($activeMissions as &$mission){$span=max(1,(int)$mission['due_at']-(int)$mission['started_at']);$mission['progress_pct']=max(0,min(99,(int)round(($now-(int)$mission['started_at'])*100/$span)));$mission['remaining_days']=max(0,(int)ceil(((int)$mission['due_at']-$now)/86400));}unset($mission);
		$activeMission=count($activeMissions)?$activeMissions[0]:null;
		$recentDiscoveries=array();$rr=$this->_db->querySelect('C.*','youth_scout_candidate C INNER JOIN youth_scout_mission M ON M.id=C.mission_id','M.team_id = %d ORDER BY C.id DESC',array((int)$clubId),3);while($rx=$rr->fetch_array())$recentDiscoveries[]=$rx;$rr->free();$teamSummary=TeamsDataService::getTeamSummaryById($this->_websoccer,$this->_db,$clubId);
		$scoutingStats=array('missions'=>0,'talents'=>0,'signings'=>0,'market_value'=>0,'academy_level'=>1,'academy_capacity'=>14,'academy_players'=>0);
		$sr=$this->_db->querySelect("COUNT(DISTINCT M.id) missions,COUNT(C.id) talents,SUM(CASE WHEN C.decision IN ('signed','academy') THEN 1 ELSE 0 END) signings,COALESCE(SUM(C.market_value_est),0) market_value",YouthScoutingMissionService::TABLE_MISSION." M LEFT JOIN ".YouthScoutingMissionService::TABLE_CANDIDATE." C ON C.mission_id=M.id",'M.team_id = %d',array((int)$clubId),1);$sx=$sr->fetch_array();$sr->free();if($sx)$scoutingStats=array_merge($scoutingStats,$sx);
		if(class_exists('YouthAcademyDataService')){$academy=YouthAcademyDataService::getAcademy($this->_db,$clubId);$players=YouthAcademyDataService::getPlayers($this->_db,$clubId);$scoutingStats['academy_level']=(int)$academy['level'];$scoutingStats['academy_capacity']=(int)$academy['capacity'];$scoutingStats['academy_players']=count($players);}

		$maxActiveScouts=max(1,(int)getConfig('youth_academy_scout_max_orders',3));
		$scoutingPossible = count($activeMissions) < $maxActiveScouts;
		if ($scoutingPossible && !$readyReport) {

			$scoutId = (int) $this->_websoccer->getRequestParameter("scoutid");
			if ($scoutId > 0) {
				$confederations = YouthPlayersDataService::getScoutingConfederations();
				$selectedConf = trim((string) $this->_websoccer->getRequestParameter("conf"));
				if (!strlen($selectedConf) || !isset($confederations[strtoupper($selectedConf)])) {
					$keys = array_keys($confederations);
					$selectedConf = count($keys) ? (string) $keys[0] : 'UEFA';
				}
				$selectedConf = strtoupper($selectedConf);
				$countries = YouthPlayersDataService::getScoutingCountriesForConfederation($selectedConf);
				$countryPoints = YouthPlayersDataService::filterMapPointsForCountries($countries);
				// countries without a map point fallback to list below map
				foreach ($countries as $c) {
					if (!isset($countryPoints[(string) $c])) {
						$countriesExtra[] = (string) $c;
					}
				}
			} else {
				$scouts = YouthScoutingMissionService::getOrCreateScoutPool($this->_websoccer, $this->_db, $clubId);
				$scouts = $this->decorateScoutsForSelection($scouts);
			}

		}

		return array("lastExecutionTimestamp" => $lastExecutionTimestamp,
				"nextPossibleExecutionTimestamp" => $nextPossibleExecutionTimestamp,
				"scoutingPossible" => $scoutingPossible,
				"hasBreakViolation" => ($nextPossibleExecutionTimestamp > $now),
				"scouts" => $scouts,
				"countries" => $countries,
				"confederations" => $confederations,
				"selectedConf" => $selectedConf,
				"countryPoints" => $countryPoints,
				"countriesExtra" => $countriesExtra,
				"activeMission" => $activeMission,
				"activeMissions" => $activeMissions,
				"readyReport" => $readyReport,
				"reportCandidates" => $reportCandidates,
				"activeReportCandidate" => $activeReportCandidate,
				"previousReportCandidate" => $previousReportCandidate,
				"nextReportCandidate" => $nextReportCandidate,
				"reportMeta" => $reportMeta,
				"scoutDuration" => $scoutDuration,
				"scoutPositionGroup" => $scoutPositionGroup,
				"scoutSearchFocus" => $scoutSearchFocus,
				"scoutingStats" => $scoutingStats,
				"selectedScout"=>$selectedScout,"activeScoutCount"=>$activeScoutCount,"maxActiveScouts"=>$maxActiveScouts,"recentDiscoveries"=>$recentDiscoveries,"scoutingBudget"=>(int)($teamSummary['team_budget']??0),
				"durationProfiles" => $durationProfiles);
	}

	private function decorateScoutsForSelection(array $scouts) {
		$out = array();
		foreach ($scouts as $scout) {
			$expertise = max(0, min(100, (int) ($scout['expertise'] ?? 0)));
			$network = max(0, min(100, (int) ($scout['network'] ?? 50)));
			$experience = max(0, min(100, (int) ($scout['experience'] ?? 50)));
			$potentialChance = max(1, min(95, (int) round(($expertise * 0.52) + ($network * 0.32) + ($experience * 0.16))));
			$eliteChance = max(1, min(80, (int) round(($expertise * 0.38) + ($network * 0.44) + ($experience * 0.18) - 25)));
			$starPotential = max(1, min(5, (int) round(($potentialChance / 100) * 4.2) + 1));
			$scout['expertise_color'] = $this->metricColorClass($expertise);
			$scout['network_color'] = $this->metricColorClass($network);
			$scout['potential_color'] = $this->metricColorClass($potentialChance);
			$scout['potential_chance'] = $potentialChance;
			$scout['elite_chance'] = $eliteChance;
			$scout['star_potential'] = $starPotential;
			$scout['experience_stars'] = max(1, min(5, (int) round($experience / 20)));
			$scout['personality_title'] = $this->personalityTitle((string) ($scout['personality'] ?? 'balanced'));
			$scout['personality_hint'] = $this->personalityHint((string) ($scout['personality'] ?? 'balanced'));
			$scout['speciality_icon'] = $this->specialityIcon((string) ($scout['speciality'] ?? ''));
			$scout['speciality_label'] = $this->specialityLabel((string) ($scout['speciality'] ?? ''));
			$scout['last_find_label'] = $this->loadLastFindLabel((int) ($scout['id'] ?? 0));
			$out[] = $scout;
		}
		return $out;
	}

	private function metricColorClass($value) {
		$v = (int) $value;
		if ($v <= 40) return 'is-low';
		if ($v <= 70) return 'is-mid';
		return 'is-high';
	}

	private function personalityTitle($personality) {
		$p = strtolower(trim((string) $personality));
		if ($p === 'risikofreudig') return 'Risiko-Scout';
		if ($p === 'konservativ') return 'Sicherer Scout';
		return 'Ausgewogener Scout';
	}

	private function personalityHint($personality) {
		$p = strtolower(trim((string) $personality));
		if ($p === 'risikofreudig') return 'Mehr Ausreißer: schwache Flops, aber Top-Talente möglich.';
		if ($p === 'konservativ') return 'Konstant solide Profile, selten extreme Talente.';
		return 'Gute Balance zwischen Sicherheit und Upside.';
	}

	private function specialityIcon($speciality) {
		$s = strtolower(trim((string) $speciality));
		if ($s === 'torwart') return 'TW';
		if ($s === 'abwehr') return 'DEF';
		if ($s === 'mittelfeld') return 'MID';
		if ($s === 'sturm') return 'ATT';
		return 'ALL';
	}

	private function specialityLabel($speciality) {
		$s = trim((string) $speciality);
		if ($s === '') return 'Allround';
		return $this->_i18n->hasMessage('option_' . $s) ? $this->_i18n->getMessage('option_' . $s) : $s;
	}

	private function loadLastFindLabel($scoutId) {
		$scoutId = (int) $scoutId;
		if ($scoutId < 1) {
			return 'Noch kein dokumentierter Fund';
		}
		$fromTable = YouthScoutingMissionService::TABLE_MISSION . ' AS M INNER JOIN ' . YouthScoutingMissionService::TABLE_CANDIDATE . ' AS C ON C.mission_id = M.id';
		$whereCondition = 'M.scout_id = %d AND C.decision = \'sign\' ORDER BY M.resolved_at DESC, C.id DESC';
		$result = $this->_db->querySelect('C.position, C.age_true, C.potential_true', $fromTable, $whereCondition, array($scoutId), 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		if (!$row) {
			return 'Noch kein dokumentierter Fund';
		}
		$position = (string) ($row['position'] ?? '');
		$positionLabel = $position !== '' && $this->_i18n->hasMessage('option_' . $position) ? $this->_i18n->getMessage('option_' . $position) : $position;
		$age = (int) ($row['age_true'] ?? 16);
		$potential = (int) ($row['potential_true'] ?? 0);
		return 'Letzter Fund: ' . $positionLabel . ', ' . $age . ' Jahre, Talent ' . $potential . '%';
	}

	private function decorateReportCandidates(array $candidates, array $readyReport) {
		$decorated = array();
		$forceRefreshPortraits = ((int) $this->_websoccer->getRequestParameter('scout_refresh_images') === 1);
		foreach ($candidates as $candidate) {
			$strengthMin = (int) ($candidate['strength_est_min'] ?? 1);
			$strengthMax = (int) ($candidate['strength_est_max'] ?? 1);
			$strengthAvg = (int) round(($strengthMin + $strengthMax) / 2);
			$potentialStars = (int) ($candidate['potential_stars'] ?? 1);
			$candidateSeed = (string) ($candidate['id'] ?? (crc32((string) ($candidate['firstname'] ?? '') . '|' . (string) ($candidate['lastname'] ?? ''))));
			$potScoutMin = (int) ($candidate['potential_scout_min'] ?? 0);
			$potScoutMax = (int) ($candidate['potential_scout_max'] ?? 0);
			if ($potScoutMax > 0 && $potScoutMax >= $potScoutMin) {
				$potentialScore = (int) round(($potScoutMin + $potScoutMax) / 2);
			} else {
				$potentialScore = max(20, min(99, 45 + ($potentialStars * 10) + $this->seededInt($candidateSeed, -6, 6, 'pot')));
			}
			$position = (string) ($candidate['position'] ?? 'Mittelfeld');
			$skills = $this->buildSkillBars($position, $strengthAvg, $potentialScore, (string) ($candidate['archetype'] ?? 'rohdiamant'), $candidateSeed);
			$storedGroups=json_decode((string)($candidate['attributes_json']??''),true);if(is_array($storedGroups)&&count($storedGroups)){$skills=array();foreach($storedGroups as $label=>$value)$skills[]=array('label'=>(string)$label,'value'=>max(1,min(99,(int)$value)));}
			$roleData = $this->buildMainRoleForPosition($position, $candidateSeed);
			$candidate['main_role_code'] = $roleData['code'];
			$candidate['main_role_label'] = $roleData['label'];
			$mainPosition = trim((string) ($candidate['tm_position_main'] ?? ''));
			if (!strlen($mainPosition)) $mainPosition = (string) $roleData['code'];
			if (class_exists('PlayerAttributeDefinitionService')) $mainPosition = PlayerAttributeDefinitionService::normalizeMainPosition($mainPosition);
			$roleLabels = array('T'=>'Torwart','LV'=>'Linksverteidiger','IV'=>'Innenverteidiger','RV'=>'Rechtsverteidiger','LM'=>'Linkes Mittelfeld','DM'=>'Defensives Mittelfeld','ZM'=>'Zentrales Mittelfeld','OM'=>'Offensives Mittelfeld','RM'=>'Rechtes Mittelfeld','LS'=>'Linker Flügel','MS'=>'Mittelstürmer','RS'=>'Rechter Flügel');
			$candidate['main_role_code'] = ($mainPosition === 'T') ? 'TW' : $mainPosition;
			$candidate['main_role_label'] = $roleLabels[$mainPosition] ?? $roleData['label'];
			$secondPosition = trim((string) ($candidate['tm_position_second'] ?? ''));
			$thirdPosition = trim((string) ($candidate['tm_position_third'] ?? ''));
			if (!strlen($secondPosition)) {
				$suggested = YouthScoutingMissionService::suggestSecondaryPositions($mainPosition, $candidateSeed);
				$secondPosition = (string) ($suggested[0] ?? ''); $thirdPosition = (string) ($suggested[1] ?? '');
				if (strlen($secondPosition) && (int) ($candidate['id'] ?? 0) > 0) $this->_db->queryUpdate(array('tm_position_second'=>$secondPosition,'tm_position_third'=>$thirdPosition),YouthScoutingMissionService::TABLE_CANDIDATE,'id = %d',array((int)$candidate['id']));
			}
			$candidate['position_second_label'] = strlen($secondPosition) ? (($secondPosition === 'T' ? 'TW' : $secondPosition) . ' – ' . ($roleLabels[$secondPosition] ?? $secondPosition)) : '';
			$candidate['position_third_label'] = strlen($thirdPosition) ? (($thirdPosition === 'T' ? 'TW' : $thirdPosition) . ' – ' . ($roleLabels[$thirdPosition] ?? $thirdPosition)) : '';
			$paAttributes = json_decode((string) ($candidate['pa_attributes_json'] ?? ''), true);
			if (!is_array($paAttributes) || !count($paAttributes)) {
				if (class_exists('PlayerAttributeDefinitionService')) {
					$paAttributes = PlayerAttributeDefinitionService::generateSlotsInCorridor($mainPosition, max(1, (int) ($candidate['strength_true'] ?? $strengthAvg) - 8), min(99, (int) ($candidate['strength_true'] ?? $strengthAvg) + 8));
				} else {
					$paAttributes = array(); for ($paIndex = 1; $paIndex <= 8; $paIndex++) $paAttributes['pa_' . $paIndex] = (string) max(1, min(99, $strengthAvg + $this->seededInt($candidateSeed, -7, 7, 'pa' . $paIndex)));
				}
				if ((int) ($candidate['id'] ?? 0) > 0) $this->_db->queryUpdate(array('pa_attributes_json'=>json_encode($paAttributes, JSON_UNESCAPED_UNICODE),'tm_position_main'=>$mainPosition),YouthScoutingMissionService::TABLE_CANDIDATE,'id = %d',array((int)$candidate['id']));
			}
			$candidate['strength_avg'] = $strengthAvg;
			$candidate['birthdate_label'] = trim((string) ($candidate['tm_birthdate'] ?? ''));
			$candidate['potential_score'] = $potentialScore;
			$candidate['skills'] = $skills;
			$candidate['trait_tags'] = $this->buildTraitTags($skills, (string) ($candidate['archetype'] ?? 'rohdiamant'));
			$seed = $candidateSeed;
			$candidate['height_est_cm'] = (int)($candidate['tm_height_cm']??0)>0?(int)$candidate['tm_height_cm']:$this->estimateHeightCm($position, $seed);
			$candidate['strong_foot_label'] = (string)($candidate['strong_foot']??'')!==''?(string)$candidate['strong_foot']:$this->estimateStrongFoot($seed);
			$candidate['main_position'] = $mainPosition;
			$candidate['attribute_sections'] = $this->buildScoutAttributeSections($mainPosition, $paAttributes, $readyReport, $candidateSeed);
			$candidate = $this->decorateScoutReportSummary($candidate, $readyReport, $paAttributes, $mainPosition, $candidateSeed);
			$candidate['initials'] = $this->buildInitials((string) ($candidate['firstname'] ?? ''), (string) ($candidate['lastname'] ?? ''));
			$portraitUrl = trim((string) ($candidate['portrait_url'] ?? ''));
			$country = (string) ($readyReport['country'] ?? $candidate['country'] ?? '');
			$candidateId = (int) ($candidate['id'] ?? 0);
			$needsPortraitRefresh = (
				$forceRefreshPortraits
				|| !strlen($portraitUrl)
				|| strpos($portraitUrl, '_fallback.svg') !== false
				|| (
					strpos($portraitUrl, '/generated/youth_scout_portraits/') !== 0
					&& stripos($portraitUrl, 'transfermarkt.') === false
				)
			);
			if ($candidateId > 0 && $needsPortraitRefresh) {
				$portraitUrl = YouthScoutingMissionService::ensureLocalPortraitForCandidate($candidate, $candidateId, $country, $portraitUrl);
				$this->_db->queryUpdate(
					array('portrait_url' => $portraitUrl),
					YouthScoutingMissionService::TABLE_CANDIDATE,
					'id = %d',
					array($candidateId)
				);
			}
			$candidate['portrait_url'] = $portraitUrl;
			$candidate['portrait_url_retry'] = ($candidateId > 0)
				? YouthScoutingMissionService::buildPortraitUrlForCandidate($candidate, $candidateId, $country, 7919, 1)
				: '';
			$candidate['portrait_url_retry2'] = ($candidateId > 0)
				? YouthScoutingMissionService::buildPortraitUrlForCandidate($candidate, $candidateId, $country, 15485863, 2)
				: '';
			$candidate['portrait_url_retry3'] = ($candidateId > 0)
				? YouthScoutingMissionService::buildPortraitUrlForCandidate($candidate, $candidateId, $country, 32452843, 3)
				: '';
			$jersey = $this->countryJerseyColors((string) ($readyReport['country'] ?? $candidate['country'] ?? ''));
			$candidate['jersey_primary'] = $jersey['primary'];
			$candidate['jersey_secondary'] = $jersey['secondary'];
			$candidate['jersey_accent'] = $jersey['accent'];
			$candidate['scout_card_insight'] = trim((string) ($candidate['scout_mini_insight'] ?? ''));
			$decorated[] = $candidate;
		}
		return $decorated;
	}

	private function buildScoutAttributeSections($mainPosition, array $paAttributes, array $readyReport, $seed) {
		$precision = (int) round(((int) ($readyReport['expertise'] ?? 50) * .35) + ((int) ($readyReport['position_knowledge'] ?? 50) * .45) + ((int) ($readyReport['experience'] ?? 50) * .20));
		$halfRange = ($precision >= 88) ? 0 : (($precision >= 70) ? 1 : (($precision >= 48) ? 2 : 3));
		$sections = array();
		$sectionOrder = ($mainPosition === 'T') ? array('Torwart','Spielaufbau','Athletik','Weitere Eigenschaften') : array('Defensive','Spielaufbau','Athletik','Weitere Eigenschaften');
		foreach ($sectionOrder as $sectionLabel) $sections[$sectionLabel] = array();
		$defs = class_exists('PlayerAttributeDefinitionService') ? PlayerAttributeDefinitionService::getSlotDefinitions($mainPosition) : array();
		for ($i = 0; $i < 8; $i++) {
			$key = isset($defs[$i]['key']) ? (string) $defs[$i]['key'] : 'Attribut ' . ($i + 1);
			$cat = isset($defs[$i]['cat']) ? (string) $defs[$i]['cat'] : 'men';
			$label = class_exists('PlayerAttributeDefinitionService') ? PlayerAttributeDefinitionService::getAttributeLabelDe($key) : ucfirst(str_replace('_',' ',$key));
			$trueValue = max(1, min(100, (int) ($paAttributes['pa_' . ($i + 1)] ?? 50)));
			$onTen = max(1, min(10, (int) round($trueValue / 10)));
			$extra = ($halfRange > 0) ? $this->seededInt((string)$seed, 0, 1, 'range'.$i) : 0;
			$low = max(1, $onTen - $halfRange - $extra);
			$high = min(10, $onTen + $halfRange);
			if ($cat === 'gk') $section = 'Torwart';
			elseif ($cat === 'def') $section = 'Defensive';
			elseif ($cat === 'phy' || $cat === 'stam') $section = 'Athletik';
			elseif ($cat === 'tech' || $cat === 'off') $section = 'Spielaufbau';
			else $section = 'Weitere Eigenschaften';
			if (!isset($sections[$section])) $sections[$section] = array();
			$sections[$section][] = array('label'=>$label,'low'=>$low,'high'=>$high,'true_value'=>$trueValue,'dots'=>max(1,min(5,(int)round((($low+$high)/2)/2))));
		}
		$out = array(); foreach ($sections as $label=>$rows) if (count($rows)) $out[] = array('label'=>$label,'rows'=>$rows);
		return $out;
	}

	private function decorateScoutReportSummary(array $candidate, array $readyReport, array $paAttributes, $mainPosition, $seed) {
		$accuracy=max(1,min(99,(int)($candidate['market_value_accuracy']??50)));$estimate=max(0,(int)($candidate['market_value_est']??0));$spread=max(6,100-$accuracy);
		$candidate['market_value_low']=(int)(round(max(0,$estimate*(1-$spread/100))/5000)*5000);$candidate['market_value_high']=(int)(round($estimate*(1+$spread/100)/5000)*5000);
		$candidate['quality_stars']=max(1,min(5,(int)round((int)($candidate['strength_avg']??40)/20)));$candidate['potential_display_stars']=max(1,min(5,(int)($candidate['talent_level']??$candidate['potential_stars']??1)));
		$gap=max(0,(int)($candidate['potential_true']??60)-(int)($candidate['strength_true']??40));$stability=(int)($candidate['development_stability']??60);
		$candidate['development_arrows']=($gap>=28&&$stability>=60)?3:(($gap>=15)?2:1);$candidate['development_label']=$candidate['development_arrows']>=3?'Sehr hoch':($candidate['development_arrows']==2?'Hoch':'Solide');
		$talent=(int)($candidate['talent_level']??1);$candidate['wonderkid_label']=$talent>=5?'Hohe Chance':($talent>=4?'Mittlere Chance':'Geringe Chance');
		$candidate['recommendation']=$talent>=4?'Dringend verpflichten':($talent>=3?'Verpflichtung empfohlen':'Weiter beobachten');
		$candidate['negotiation_label']=((int)($readyReport['negotiation']??50)>=70)?'Leicht':(((int)($readyReport['negotiation']??50)>=45)?'Mittel':'Anspruchsvoll');
		$candidate['decision_time']=$talent>=4?'Kurzfristig':'Normal';$candidate['source_club']=strlen(trim((string)($candidate['source_club']??'')))?(string)$candidate['source_club']:'Nachwuchsverein in '.(string)($candidate['country']??$readyReport['country']??'der Region');
		$observedStyle=PlayerPlaystyleCatalog::getLabel((string)($paAttributes['ps_1']??''));
		$candidate['player_type']=$observedStyle !== '' ? $observedStyle : 'Kein ausgeprägter Spielstil';
		$comparables=array('T'=>array('Manuel Neuer','Marc-André ter Stegen','Mike Maignan'),'IV'=>array('Matthijs de Ligt','Antonio Rüdiger','Jules Koundé'),'LV'=>array('Alphonso Davies','Theo Hernández','Alejandro Balde'),'RV'=>array('Achraf Hakimi','Dani Carvajal','Jeremie Frimpong'),'DM'=>array('Rodri','Declan Rice','Joshua Kimmich'),'ZM'=>array('Toni Kroos','Federico Valverde','Frenkie de Jong'),'OM'=>array('Jamal Musiala','Florian Wirtz','Martin Ødegaard'),'LM'=>array('Vinícius Júnior','Rafael Leão','Khvicha Kvaratskhelia'),'RM'=>array('Bukayo Saka','Mohamed Salah','Leroy Sané'),'LS'=>array('Vinícius Júnior','Rafael Leão','Luis Díaz'),'RS'=>array('Bukayo Saka','Mohamed Salah','Lamine Yamal'),'MS'=>array('Harry Kane','Erling Haaland','Lautaro Martínez'));$candidate['comparable_players']=$comparables[$mainPosition]??$comparables['ZM'];
		$all=array();foreach(($candidate['attribute_sections']??array()) as $section)foreach($section['rows'] as $row)$all[]=$row;usort($all,function($a,$b){return (int)$b['true_value']-(int)$a['true_value'];});$top1=$all[0]['label']??'seine Anlagen';$top2=$all[1]['label']??'seine Spielintelligenz';
		$candidate['detailed_scout_comment']=(string)($candidate['firstname']??'Der Spieler').' überzeugt besonders durch '.$top1.' und '.$top2.'. Für sein Alter zeigt er ein klar erkennbares Profil. '.($gap>=20?'Sein Entwicklungsspielraum ist beträchtlich. ':'Die weitere Entwicklung sollte eng begleitet werden.').' Empfehlung: '.$candidate['recommendation'].'.';
		$candidate['injury_risk']=$this->seededInt((string)$seed,1,100,'injury')<=70?'Niedrig':'Mittel';$candidate['consistency_low']=max(1,min(10,(int)round($stability/10)-1));$candidate['consistency_high']=max($candidate['consistency_low'],min(10,$candidate['consistency_low']+2));
		return $candidate;
	}

	private function buildReportMeta(array $reportCandidates, array $readyReport) {
		$country = (string) ($readyReport['country'] ?? '');
		$scoutName = (string) ($readyReport['scout_name'] ?? 'Scout');
		$topCandidate = null;
		foreach ($reportCandidates as $candidate) {
			if (!$topCandidate || (int) ($candidate['potential_score'] ?? 0) > (int) ($topCandidate['potential_score'] ?? 0)) {
				$topCandidate = $candidate;
			}
		}
		$quote = $scoutName . ': ';
		if ($topCandidate) {
			$quote .= $topCandidate['firstname'] . ' ' . $topCandidate['lastname'] . ' ist mein Top-Tipp aus diesem Jahrgang. ';
			$quote .= 'Das Potenzial ist hoch, aber die Details im Training entscheiden.';
		} else {
			$quote .= 'Ich sehe in dieser Region interessante Ansätze, aber wir müssen weiter beobachten.';
		}

		$distribution = $this->buildTalentDistribution($reportCandidates, $country, (string) ($readyReport['id'] ?? 0));
		$insights = $this->buildRegionInsights($reportCandidates, $country, $distribution);
		return array(
			'scout_quote' => $quote,
			'region_insights' => $insights,
			'talent_distribution' => $distribution
		);
	}

	private function buildRegionInsights(array $reportCandidates, $country, array $distribution = array()) {
		$positions = array();
		$sumPotential = 0;
		foreach ($reportCandidates as $c) {
			$pos = (string) ($c['position'] ?? 'Mittelfeld');
			if (!isset($positions[$pos])) {
				$positions[$pos] = 0;
			}
			$positions[$pos]++;
			$sumPotential += (int) ($c['potential_score'] ?? 0);
		}
		arsort($positions);
		$topPos = 'Mittelfeld';
		foreach ($positions as $posKey => $dummy) {
			$topPos = (string) $posKey;
			break;
		}
		$avgPot = count($reportCandidates) ? (int) round($sumPotential / count($reportCandidates)) : 55;
		$insights = array();
		$insights[] = 'Viele Talente mit Fokus auf ' . $topPos . '.';
		$insights[] = 'Jahrgang wirkt ' . (($avgPot >= 75) ? 'ueberdurchschnittlich' : (($avgPot >= 63) ? 'solide' : 'durchschnittlich')) . '.';
		$insights[] = 'Region ' . $country . ' liefert interessante Entwicklungsprofile.';
		$trend = (string) ($distribution['trend_text'] ?? '');
		if ($trend !== '') {
			$insights[] = $trend;
		}
		return $insights;
	}

	private function buildTalentDistribution(array $reportCandidates, $country, $seed = '0') {
		$country = strtolower(trim((string) $country));
		$profile = $this->countryWaveProfile($country);
		$nowMonth = (int) date('n');
		$year = (int) date('Y');
		$monthBucket = ($year * 12) + $nowMonth;
		$labels = $this->rollingMonthLabels($nowMonth, 6);
		$count = max(1, count($reportCandidates));
		$qualityBoost = min(8, $count * 2);
		$event = $this->countryMonthlyEvent($country, $monthBucket, $seed);
		$base = array();
		for ($i = 0; $i < 6; $i++) {
			$monthNum = (($nowMonth - 1 + $i) % 12) + 1;
			$t = ($monthBucket + $i + ((int) $profile['phase'])) / 12.0;
			$wave = sin(2 * M_PI * $t * (float) $profile['frequency']);
			$noise = $this->seededInt((string) $seed . '|' . $country, -4, 4, 'distnoise' . $i);
			$seasonBias = ($monthNum >= 5 && $monthNum <= 8) ? 3 : 0;
			$value = (float) $profile['base']
				+ ($wave * (float) $profile['amplitude'])
				+ $qualityBoost
				+ $seasonBias
				+ (int) ($event['delta'] ?? 0)
				+ $noise;
			$base[] = (int) max(30, min(98, round($value)));
		}
		$result = array(
			'labels' => $labels,
			'top' => $base,
			'good' => array_map(function($v) { return max(25, min(94, (int) $v - 12)); }, $base),
			'avg' => array_map(function($v) { return max(18, min(90, (int) $v - 22)); }, $base),
			'trend_text' => (string) ($event['text'] ?? ''),
		);
		$result['top_points'] = $this->lineChartPoints($result['top']);
		$result['good_points'] = $this->lineChartPoints($result['good']);
		$result['avg_points'] = $this->lineChartPoints($result['avg']);
		return $result;
	}

	private function rollingMonthLabels($startMonth, $count) {
		$monthNames = array('Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez');
		$labels = array();
		$startMonth = max(1, min(12, (int) $startMonth));
		$count = max(1, min(12, (int) $count));
		for ($i = 0; $i < $count; $i++) {
			$idx = (($startMonth - 1 + $i) % 12);
			$labels[] = $monthNames[$idx];
		}
		return $labels;
	}

	private function countryWaveProfile($country) {
		// Country specific curves: frequency/amplitude differ to avoid static exploitable patterns.
		if (strpos($country, 'brasil') !== false || strpos($country, 'brazil') !== false) {
			return array('base' => 62, 'amplitude' => 14, 'frequency' => 2.0, 'phase' => 1);
		}
		if (strpos($country, 'deutsch') !== false || strpos($country, 'germany') !== false) {
			return array('base' => 58, 'amplitude' => 8, 'frequency' => 1.0, 'phase' => 0);
		}
		if (strpos($country, 'nigeria') !== false || strpos($country, 'ghana') !== false || strpos($country, 'senegal') !== false) {
			return array('base' => 57, 'amplitude' => 16, 'frequency' => 0.8, 'phase' => 2);
		}
		return array('base' => 56, 'amplitude' => 10, 'frequency' => 1.2, 'phase' => 0);
	}

	private function countryMonthlyEvent($country, $monthBucket, $seed) {
		$roll = $this->seededInt((string) $seed . '|' . $country . '|' . (string) $monthBucket, 1, 100, 'event');
		if ($roll <= 8) {
			return array('delta' => 12, 'text' => 'Scout-Insight: Eine starke Talentphase baut sich in der Region auf.');
		}
		if ($roll >= 93) {
			return array('delta' => -10, 'text' => 'Scout-Insight: Aktuell wirkt der Jahrgang in der Region eher schwach.');
		}
		return array('delta' => 0, 'text' => 'Scout-Insight: Der Markt wirkt aktuell stabil, ohne klaren Ausreisser.');
	}

	private function buildSkillBars($position, $strengthAvg, $potentialScore, $archetype, $seed) {
		$strengthAvg = max(1, min(99, (int) $strengthAvg));
		$potentialScore = max(1, min(99, (int) $potentialScore));
		$base = max(25, min(92, (int) round(($strengthAvg * 0.55) + ($potentialScore * 0.45))));
		$map = array(
			'Torwart' => array('Reflexe', 'Strafraum', 'Eroeffnung', '1-gegen-1'),
			'Abwehr' => array('Zweikampf', 'Kopfball', 'Tempo', 'Spielaufbau'),
			'Mittelfeld' => array('Passspiel', 'Übersicht', 'Laufarbeit', 'Zweikampf'),
			'Sturm' => array('Abschluss', 'Tempo', 'Dribbling', 'Pressing')
		);
		$labels = isset($map[$position]) ? $map[$position] : $map['Mittelfeld'];
		$skills = array();
		foreach ($labels as $idx => $label) {
			$delta = $this->seededInt((string) $seed, -10, 11, 'skill' . $idx);
			if ($archetype === 'fehleinschaetzung' && $idx >= 2) {
				$delta -= $this->seededInt((string) $seed, 4, 9, 'skillrisk' . $idx);
			}
			if ($archetype === 'wundertalent' && $idx <= 1) {
				$delta += $this->seededInt((string) $seed, 5, 10, 'skilltop' . $idx);
			}
			$skills[] = array(
				'label' => $label,
				'value' => max(25, min(95, $base + $delta))
			);
		}
		return $skills;
	}

	private function buildTraitTags(array $skills, $archetype) {
		$tags = array();
		$best = null;
		$worst = null;
		foreach ($skills as $s) {
			if ($best === null || $s['value'] > $best['value']) $best = $s;
			if ($worst === null || $s['value'] < $worst['value']) $worst = $s;
		}
		if ($best) $tags[] = 'Stärke: ' . $best['label'];
		if ($worst) $tags[] = 'Risiko: ' . $worst['label'];
		if ($archetype === 'wundertalent') $tags[] = 'Top-Potenzial';
		if ($archetype === 'fehleinschaetzung') $tags[] = 'Unsicheres Profil';
		return array_slice($tags, 0, 3);
	}

	private function buildMainRoleForPosition($position, $seed = '0') {
		$roles = array(
			'Torwart' => array('code' => 'TW', 'label' => 'Torwart'),
			'Abwehr' => array(
				array('code' => 'IV', 'label' => 'Innenverteidiger'),
				array('code' => 'RV', 'label' => 'Rechtsverteidiger'),
				array('code' => 'LV', 'label' => 'Linksverteidiger')
			),
			'Mittelfeld' => array(
				array('code' => 'ZM', 'label' => 'Zentrales Mittelfeld'),
				array('code' => 'OM', 'label' => 'Offensives Mittelfeld'),
				array('code' => 'DM', 'label' => 'Defensives Mittelfeld')
			),
			'Sturm' => array(
				array('code' => 'ST', 'label' => 'Mittelstuermer'),
				array('code' => 'RF', 'label' => 'Rechter Fluegel'),
				array('code' => 'LF', 'label' => 'Linker Fluegel')
			)
		);
		if ($position === 'Torwart') return $roles['Torwart'];
		$list = isset($roles[$position]) ? $roles[$position] : $roles['Mittelfeld'];
		$idx = $this->seededInt((string) $seed, 0, count($list) - 1, 'role');
		return $list[$idx];
	}

	private function estimateHeightCm($position, $seed) {
		if ($position === 'Torwart') return $this->seededInt($seed, 186, 201, 'h');
		if ($position === 'Abwehr') return $this->seededInt($seed, 180, 197, 'h');
		if ($position === 'Sturm') return $this->seededInt($seed, 172, 193, 'h');
		return $this->seededInt($seed, 170, 190, 'h');
	}

	private function estimateStrongFoot($seed) {
		$r = $this->seededInt($seed, 1, 100, 'f');
		if ($r <= 30) return 'links';
		if ($r <= 94) return 'rechts';
		return 'beidfüßig';
	}

	private function buildInitials($firstname, $lastname) {
		$f = trim((string) $firstname);
		$l = trim((string) $lastname);
		$fi = $f !== '' ? mb_strtoupper(mb_substr($f, 0, 1, 'UTF-8'), 'UTF-8') : 'X';
		$li = $l !== '' ? mb_strtoupper(mb_substr($l, 0, 1, 'UTF-8'), 'UTF-8') : 'X';
		return $fi . $li;
	}

	private function countryJerseyColors($country) {
		$c = strtolower((string) $country);
		if (strpos($c, 'brasil') !== false) return array('primary' => '#f0d93f', 'secondary' => '#1f7a3c', 'accent' => '#1c4ea1');
		if (strpos($c, 'span') !== false) return array('primary' => '#a91f2f', 'secondary' => '#f2c84b', 'accent' => '#2a2a2a');
		if (strpos($c, 'deutsch') !== false) return array('primary' => '#efefef', 'secondary' => '#1f1f1f', 'accent' => '#d2b14f');
		if (strpos($c, 'england') !== false) return array('primary' => '#f3f3f3', 'secondary' => '#9a1f2f', 'accent' => '#2f4f9a');
		if (strpos($c, 'ital') !== false) return array('primary' => '#2f7fca', 'secondary' => '#ffffff', 'accent' => '#1f3f75');
		return array('primary' => '#6b4a2d', 'secondary' => '#c89c62', 'accent' => '#2a2a2a');
	}

	private function seededInt($seed, $min, $max, $salt) {
		$key = (string) $seed . '|' . (string) $salt;
		$hash = abs((int) crc32($key));
		$range = max(1, ((int) $max - (int) $min + 1));
		return (int) $min + ($hash % $range);
	}

	private function lineChartPoints(array $series) {
		$points = array();
		$step = 38;
		$baseX = 12;
		foreach ($series as $i => $value) {
			$x = $baseX + ($i * $step);
			$y = 86 - (int) round(max(0, min(100, (int) $value)) * 0.62);
			$points[] = $x . ',' . $y;
		}
		return implode(' ', $points);
	}
}

?>
