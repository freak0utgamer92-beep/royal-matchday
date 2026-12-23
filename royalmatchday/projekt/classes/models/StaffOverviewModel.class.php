<?php

/**
 * Provides data for the "Mitarbeiter" (staff) page.
 */
class StaffOverviewModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		if (!class_exists('StaffsDataService')) {
			return array();
		}

		try {
			$teamId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
			if ($teamId < 1) {
				return array('activeStaff' => array(), 'marketStaff' => array());
			}

			if (StaffsDataService::getConfigOrDefaultInt('staff_enabled',1) && StaffCenterService::installed($this->_db)) {
				$center = new StaffCenterService($this->_db, $this->_websoccer);
				if (!empty($center->settings()['enabled'])) {
					return ['staffCenter' => $center->dashboard($teamId, (int)$this->_websoccer->getUser()->id, $_GET), 'suppress_global_sidebar' => true];
				}
			}
			StaffsDataService::ensureSchema($this->_db);
			// Ensure the market has at least some data for UI testing.
			StaffsDataService::refreshMarketIfNeeded($this->_websoccer, $this->_db);

			$positions = array(
				StaffsDataService::POS_CO_TRAINER => StaffsDataService::POS_CO_TRAINER,
				StaffsDataService::POS_GOALKEEPER_TRAINER => StaffsDataService::POS_GOALKEEPER_TRAINER,
				StaffsDataService::POS_FITNESS_TRAINER => StaffsDataService::POS_FITNESS_TRAINER,
				StaffsDataService::POS_DOCTOR => StaffsDataService::POS_DOCTOR,
				StaffsDataService::POS_PHYSIO => StaffsDataService::POS_PHYSIO,
				StaffsDataService::POS_SCOUT => StaffsDataService::POS_SCOUT,
				StaffsDataService::POS_ANALYST => StaffsDataService::POS_ANALYST,
				StaffsDataService::POS_RESERVE_TRAINER => StaffsDataService::POS_RESERVE_TRAINER,
				StaffsDataService::POS_YOUTH_TRAINER => StaffsDataService::POS_YOUTH_TRAINER,
				StaffsDataService::POS_YOUTH_DIRECTOR => StaffsDataService::POS_YOUTH_DIRECTOR,
				StaffsDataService::POS_PLAYER_ANALYST => StaffsDataService::POS_PLAYER_ANALYST,
				StaffsDataService::POS_PERFORMANCE_ANALYST => StaffsDataService::POS_PERFORMANCE_ANALYST,
				StaffsDataService::POS_TRANSLATOR => StaffsDataService::POS_TRANSLATOR,
				StaffsDataService::POS_FAN_OFFICER => StaffsDataService::POS_FAN_OFFICER,
				StaffsDataService::POS_STADIUM_ANNOUNCER => StaffsDataService::POS_STADIUM_ANNOUNCER,
				StaffsDataService::POS_FANSHOP_MANAGER => StaffsDataService::POS_FANSHOP_MANAGER,
			);
			$staffCategoryOrder = array('coaching', 'medical', 'analysis', 'development', 'commerce', 'culture');
			$staffCategoryLabels = array(
				'coaching' => 'Coaching',
				'medical' => 'Medizin & Belastung',
				'analysis' => 'Analyse',
				'development' => 'Entwicklung',
				'commerce' => 'Fanshop / Merchandising',
				'culture' => 'Team & Umfeld',
			);
			$positionLabels = array();
			foreach ($positions as $posKey => $pos) {
				$positionLabels[$posKey] = StaffsDataService::getPositionLabelDe($posKey);
			}

			// Per-season dismissal limit: 1 dismissal per position per season.
			$seasonId = StaffsDataService::getCurrentSeasonIdForTeam($this->_db, $teamId);
			$dismissedThisSeasonByPosition = array();
			foreach ($positions as $posKey => $pos) {
				$dismissedThisSeasonByPosition[$posKey] = StaffsDataService::hasDismissedPositionThisSeason($this->_db, $teamId, $posKey, $seasonId);
			}

			// global cooldown after dismissal
			$cooldownUntilTs = StaffsDataService::getHireCooldownUntilTs($this->_db, $teamId);
			$now = getNowAsTimestamp();
			$hireCooldownActive = ($cooldownUntilTs > $now);
			$hireCooldownRemainingHours = $hireCooldownActive ? (int) ceil(($cooldownUntilTs - $now) / 3600.0) : 0;

			$activeByPosition = StaffsDataService::getActiveStaffByPositionForTeam($this->_db, $teamId);
			$occupiedPositions = array();
			$activeStaff = array();
			$activeStaffByCategory = array();
			foreach ($staffCategoryOrder as $catKey) {
				$activeStaffByCategory[$catKey] = array();
			}
			$hasAnyActive = FALSE;
			foreach ($positions as $posKey => $pos) {
				if (isset($activeByPosition[$posKey])) {
					$row = $activeByPosition[$posKey];
					$row['position'] = $posKey;
					$row['positionLabel'] = StaffsDataService::getPositionLabelDe($posKey);
					$row['salary_season'] = (int) StaffsDataService::getFinalSeasonSalary($this->_websoccer, $this->_db, $row);
					$row['contract_seasons_remaining'] = (int) $row['contract_seasons_remaining'];
					$row['dismiss_compensation'] = (int) StaffsDataService::calculateDismissCompensation($this->_websoccer, $this->_db, $row);
					$row['dismissal_used_this_season'] = !empty($dismissedThisSeasonByPosition[$posKey]);
					$row['category'] = $this->getStaffCategoryByPosition($posKey);
					$row = array_merge($row, $this->buildStaffProfileMeta($posKey, $row));
					$row = array_merge($row, $this->buildMarketPresentation($posKey, $row));
					$row['effects'] = $this->buildStaffEffects($teamId, $posKey, $row);
					$activeStaff[$posKey] = $row;
					$activeStaffByCategory[$row['category']][] = $row;
					$occupiedPositions[$posKey] = true;
					$hasAnyActive = TRUE;
				} else {
					$activeStaff[$posKey] = NULL;
				}
			}

			$activeStaffList = array();
			$activeStaffGroupCounts = array('all' => 0, 'trainer' => 0, 'scouts' => 0, 'medical' => 0, 'analysts' => 0, 'other' => 0);
			$activeStaffNationalities = array();
			$activeStaffSpecializations = array();
			$activeSalaryTotal = 0;
			$activeStrengthTotal = 0;
			$activeExperienceTotal = 0;
			foreach ($activeStaffByCategory as $categoryRows) {
				foreach ($categoryRows as $staffRow) {
					$activeStaffList[] = $staffRow;
					$activeStaffGroupCounts['all']++;
					$group = (string) ($staffRow['marketGroup'] ?? 'other');
					if (isset($activeStaffGroupCounts[$group])) {
						$activeStaffGroupCounts[$group]++;
					}
					$activeSalaryTotal += (int) ($staffRow['salary_season'] ?? 0);
					$activeStrengthTotal += (int) ($staffRow['strength'] ?? 0);
					$activeExperienceTotal += (int) ($staffRow['experience'] ?? 0);
					$nationality = (string) ($staffRow['nationality'] ?? '');
					if ($nationality !== '' && !in_array($nationality, $activeStaffNationalities, true)) {
						$activeStaffNationalities[] = $nationality;
					}
					$specialization = (string) ($staffRow['specializationLabel'] ?? '');
					if ($specialization !== '' && !in_array($specialization, $activeStaffSpecializations, true)) {
						$activeStaffSpecializations[] = $specialization;
					}
				}
			}
			sort($activeStaffNationalities);
			sort($activeStaffSpecializations);
			$activeCount = count($activeStaffList);
			$activeStaffSummary = array(
				'occupied' => $activeCount,
				'totalSlots' => count($positions),
				'salarySeason' => $activeSalaryTotal,
				'averageStrength' => $activeCount > 0 ? (int) round($activeStrengthTotal / $activeCount) : 0,
				'averageExperience' => $activeCount > 0 ? (int) round($activeExperienceTotal / $activeCount) : 0,
			);
			$slotPositionKeys = array(
				StaffsDataService::POS_CO_TRAINER,
				StaffsDataService::POS_GOALKEEPER_TRAINER,
				StaffsDataService::POS_YOUTH_TRAINER,
				StaffsDataService::POS_ANALYST,
				StaffsDataService::POS_DOCTOR,
			);
			$staffSlotOverview = array();
			foreach ($slotPositionKeys as $slotPosition) {
				$staffSlotOverview[] = array(
					'position' => $slotPosition,
					'label' => StaffsDataService::getPositionLabelDe($slotPosition),
					'occupied' => !empty($occupiedPositions[$slotPosition]),
					'current' => !empty($occupiedPositions[$slotPosition]) ? 1 : 0,
					'maximum' => 1,
				);
			}

			// market list (simple, MVP)
			$filterPosition = (string) ($this->_websoccer->getRequestParameter('market_position') ?? '');
			$filterNationality = (string) ($this->_websoccer->getRequestParameter('market_nationality') ?? '');
			$marketTabRequested = ((string) ($this->_websoccer->getRequestParameter('market_tab') ?? '') === '1');
			$filterPosition = trim($filterPosition);
			$filterNationality = trim($filterNationality);

			$marketLimit = 100;

			$whereParts = array("status = 'market'");
			$params = array();
			if (strlen($filterPosition)) {
				$whereParts[] = "position = '%s'";
				$params[] = $filterPosition;
			}
			if (strlen($filterNationality)) {
				$whereParts[] = "nationality = '%s'";
				$params[] = $filterNationality;
			}
			$where = implode(' AND ', $whereParts) . " ORDER BY position ASC, strength DESC LIMIT " . (int) $marketLimit;
			$result = $this->_db->querySelect('*', 'staff_member', $where, $params);

			$marketStaff = array();
			$marketNationalities = array();
			while ($r = $result->fetch_array()) {
				$r['position'] = (string) $r['position'];
				$r['positionLabel'] = StaffsDataService::getPositionLabelDe((string) $r['position']);
				$r['category'] = $this->getStaffCategoryByPosition($r['position']);
				$r = array_merge($r, $this->buildStaffProfileMeta($r['position'], $r));
				$r = array_merge($r, $this->buildMarketPresentation($r['position'], $r));
				$r['salary_season'] = (int) StaffsDataService::getFinalSeasonSalary($this->_websoccer, $this->_db, $r);
				$r['contract_seasons_remaining'] = (int) $r['contract_seasons_remaining'];
				$r['hireBlocked'] = false;
				$r['hireBlockedReason'] = '';
				if (!empty($occupiedPositions[$r['position']])) {
					$r['hireBlocked'] = true;
					$r['hireBlockedReason'] = $this->_i18n->hasMessage('mitarbeiter_market_blocked_position_occupied')
						? $this->_i18n->getMessage('mitarbeiter_market_blocked_position_occupied')
						: 'Position im eigenen Stab bereits besetzt.';
				} elseif ($hireCooldownActive) {
					$r['hireBlocked'] = true;
					$r['hireBlockedReason'] = $this->_i18n->hasMessage('mitarbeiter_market_blocked_cooldown')
						? $this->_i18n->getMessage('mitarbeiter_market_blocked_cooldown', $hireCooldownRemainingHours)
						: ('Hiring locked: ' . (int) $hireCooldownRemainingHours . ' hours remaining.');
				}
					$r['effects'] = $this->buildStaffEffects($teamId, $r['position'], $r);
				$marketStaff[] = $r;
				$n = (string) ($r['nationality'] ?? '');
				if (strlen($n) && !in_array($n, $marketNationalities, true)) {
					$marketNationalities[] = $n;
				}
			}
			$result->free();
			usort($marketStaff, function($a, $b) use ($staffCategoryOrder) {
				$ca = array_search((string) ($a['category'] ?? ''), $staffCategoryOrder, true);
				$cb = array_search((string) ($b['category'] ?? ''), $staffCategoryOrder, true);
				$ca = ($ca === false) ? 99 : (int) $ca;
				$cb = ($cb === false) ? 99 : (int) $cb;
				if ($ca !== $cb) {
					return $ca <=> $cb;
				}
				$la = (string) ($a['positionLabel'] ?? '');
				$lb = (string) ($b['positionLabel'] ?? '');
				if ($la === $lb) {
					return ((int) ($b['strength'] ?? 0)) <=> ((int) ($a['strength'] ?? 0));
				}
				return strcmp($la, $lb);
			});
			$marketGroupCounts = array('all' => count($marketStaff), 'trainer' => 0, 'scouts' => 0, 'medical' => 0, 'analysts' => 0, 'other' => 0);
			$marketRegions = array();
			$marketSpecializations = array();
			foreach ($marketStaff as $index => &$marketRow) {
				$marketRow['marketRank'] = $index + 1;
				$group = (string) ($marketRow['marketGroup'] ?? 'other');
				if (isset($marketGroupCounts[$group])) {
					$marketGroupCounts[$group]++;
				}
				$region = (string) ($marketRow['regionLabel'] ?? '');
				if ($region !== '' && !in_array($region, $marketRegions, true)) {
					$marketRegions[] = $region;
				}
				$specialization = (string) ($marketRow['specializationLabel'] ?? '');
				if ($specialization !== '' && !in_array($specialization, $marketSpecializations, true)) {
					$marketSpecializations[] = $specialization;
				}
			}
			unset($marketRow);
			sort($marketRegions);
			sort($marketSpecializations);
			$marketStaffByCategory = array();
			foreach ($staffCategoryOrder as $catKey) {
				$marketStaffByCategory[$catKey] = array();
			}
			foreach ($marketStaff as $marketRow) {
				$cat = isset($marketRow['category']) ? (string) $marketRow['category'] : 'coaching';
				if (!isset($marketStaffByCategory[$cat])) {
					$marketStaffByCategory[$cat] = array();
				}
				$marketStaffByCategory[$cat][] = $marketRow;
			}
			sort($marketNationalities);
			$marketTopStaff = $marketStaff;
			usort($marketTopStaff, function($a, $b) {
				$strengthCompare = ((int) ($b['strength'] ?? 0)) <=> ((int) ($a['strength'] ?? 0));
				if ($strengthCompare !== 0) {
					return $strengthCompare;
				}
				return ((int) ($b['experience'] ?? 0)) <=> ((int) ($a['experience'] ?? 0));
			});
			$marketTopStaff = array_slice($marketTopStaff, 0, 5);

			$refreshDays = 2;
			$userId = (int) ($this->_websoccer->getUser()->id ?? 0);
			$boardDashboard = class_exists('BoardManagementService')
				? BoardManagementService::getBoardDashboard($this->_websoccer, $this->_db, $teamId, $userId)
				: array('available' => false, 'enabled' => false);

			return array(
				'teamId' => $teamId,
				'positionLabels' => $positionLabels,
				'positions' => $positions,
				'staffCategoryOrder' => $staffCategoryOrder,
				'staffCategoryLabels' => $staffCategoryLabels,
				'activeStaff' => $activeStaff,
				'activeStaffByCategory' => $activeStaffByCategory,
				'activeStaffList' => $activeStaffList,
				'activeStaffSummary' => $activeStaffSummary,
				'activeStaffGroupCounts' => $activeStaffGroupCounts,
				'activeStaffNationalities' => $activeStaffNationalities,
				'activeStaffSpecializations' => $activeStaffSpecializations,
				'staffSlotOverview' => $staffSlotOverview,
				'hasAnyActive' => $hasAnyActive,
				'hireCooldownActive' => $hireCooldownActive,
				'hireCooldownUntilTs' => $cooldownUntilTs,
				'hireCooldownRemainingHours' => $hireCooldownRemainingHours,
				'marketStaff' => $marketStaff,
				'marketStaffByCategory' => $marketStaffByCategory,
				'marketFilterPosition' => $filterPosition,
				'marketFilterNationality' => $filterNationality,
				'openMarketTab' => ($marketTabRequested || strlen($filterPosition) > 0 || strlen($filterNationality) > 0),
				'marketNationalities' => $marketNationalities,
				'marketRegions' => $marketRegions,
				'marketSpecializations' => $marketSpecializations,
				'marketGroupCounts' => $marketGroupCounts,
				'marketTopStaff' => $marketTopStaff,
				'selectedMarketStaff' => count($marketStaff) ? $marketStaff[0] : null,
				'refreshDays' => $refreshDays,
				'boardDashboard' => $boardDashboard,
				'suppress_global_sidebar' => true,
			);
		} catch (Throwable $e) {
			$trace = $e->getTrace();
			$firstFile = '';
			$firstLine = '';
			if (is_array($trace)) {
				foreach ($trace as $frame) {
					if (isset($frame['file']) && $frame['file']) {
						$firstFile = (string) $frame['file'];
						$firstLine = isset($frame['line']) ? (string) $frame['line'] : '';
						break;
					}
				}
			}
			// Fail safe: never block page rendering due to staff market issues.
			return array(
				'activeStaff' => array(),
				'marketStaff' => array(),
				'hasAnyActive' => FALSE,
				'hireCooldownActive' => FALSE,
				'hireCooldownUntilTs' => 0,
				'hireCooldownRemainingHours' => 0,
				'positionLabels' => array(),
				'teamId' => 0,
				'refreshDays' => 0,
				'loadError' => $e->getMessage(),
				'loadErrorType' => get_class($e),
				'loadErrorFile' => $firstFile,
				'loadErrorLine' => $firstLine,
				'suppress_global_sidebar' => true,
			);
		}
	}

	private function buildStaffEffects($teamId, $position, array $staff) {
		$effects = array();
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return $effects;
		}

		switch ($position) {
			case StaffsDataService::POS_ANALYST:
				$bonus = StaffsDataService::getAnalystBonusPct($this->_websoccer, $this->_db, $teamId);
				if ($bonus > 0) {
					$effects[] = 'Matchbonus +' . $this->formatPercentage($bonus) . '%';
				}
				break;
			case StaffsDataService::POS_FITNESS_TRAINER:
				$fatigue = StaffsDataService::getFitnessFatigueReductionPct($this->_websoccer, $this->_db, $teamId);
				if ($fatigue > 0) {
					$effects[] = 'Müdigkeitsreduktion -' . $this->formatPercentage($fatigue) . '%';
				}
				$recovery = StaffsDataService::getFitnessRecoveryBonusPct($this->_websoccer, $this->_db, $teamId);
				if ($recovery > 0) {
					$effects[] = 'Erholungsbonus +' . $this->formatPercentage($recovery) . '%';
				}
				$prevention = StaffsDataService::getFitnessInjuryPreventionPct($this->_websoccer, $this->_db, $teamId);
				if ($prevention > 0) {
					$effects[] = 'Verletzungsprävention +' . $this->formatPercentage($prevention) . '%';
				}
				break;
			case StaffsDataService::POS_PHYSIO:
				$prevention = StaffsDataService::getPhysioInjuryPreventionPct($this->_websoccer, $this->_db, $teamId);
				if ($prevention > 0) {
					$effects[] = 'Verletzungsprävention +' . $this->formatPercentage($prevention) . '%';
				}
				$duration = StaffsDataService::getPhysioDurationReductionPct($this->_websoccer, $this->_db, $teamId);
				if ($duration > 0) {
					$effects[] = 'Kürzere Ausfallzeiten -' . $this->formatPercentage($duration) . '%';
				}
				$returnForm = StaffsDataService::getPhysioReturnFormBonusPct($this->_websoccer, $this->_db, $teamId);
				if ($returnForm > 0) {
					$effects[] = 'Formbonus +' . $this->formatPercentage($returnForm) . '%';
				}
				break;
			case StaffsDataService::POS_YOUTH_DIRECTOR:
				$boost = StaffsDataService::getYouthDirectorBoostPct($this->_websoccer, $this->_db, $teamId);
				if ($boost > 0) {
					$effects[] = 'Jugendscouting, Jugendcamp und Nachwuchsentwicklung +' . $this->formatPercentage($boost) . '%';
					$effects[] = 'Positive Marktwertentwicklung von Nachwuchsspielern wird entsprechend verstärkt.';
				}
				break;
			case StaffsDataService::POS_FAN_OFFICER:
				$audience = StaffsDataService::getFanOfficerAudiencePopularityShift($this->_websoccer, $this->_db, $teamId);
				if ($audience > 0) {
					$effects[] = 'Zuschauer +' . $this->formatPercentage($audience) . '%';
				}
				$mitigation = StaffsDataService::getFanOfficerMatchPopularityMitigationPct($this->_websoccer, $this->_db, $teamId);
				if ($mitigation > 0) {
					$effects[] = 'Beliebtheitsschwankungen abmildern +' . $this->formatPercentage($mitigation) . '%';
				}
				break;
			case StaffsDataService::POS_STADIUM_ANNOUNCER:
				$homeBonus = StaffsDataService::getStadiumAnnouncerHomeBonusPct($this->_websoccer, $this->_db, $teamId);
				if ($homeBonus > 0) {
					$effects[] = 'Heimbonus +' . $this->formatPercentage($homeBonus) . '%';
				}
				break;
			case StaffsDataService::POS_FANSHOP_MANAGER:
				$revenueScore = ((int) ($staff['sales'] ?? 50) * 0.45) + ((int) ($staff['marketing'] ?? 50) * 0.35) + ((int) ($staff['trend'] ?? 50) * 0.20);
				$costScore = ((int) ($staff['efficiency'] ?? 50) * 0.72) + ((int) ($staff['organization'] ?? 50) * 0.28);
				$collectionScore = ((int) ($staff['marketing'] ?? 50) * 0.55) + ((int) ($staff['trend'] ?? 50) * 0.45);
				$revenue = min(12, max(0, (($revenueScore - 50) / 50) * 10));
				$cost = min(8, max(0, (($costScore - 50) / 50) * 6));
				$collection = min(12, max(0, (($collectionScore - 50) / 50) * 10));
				$effects[] = 'Automatische Produktion und Preisoptimierung aktiv.';
				if ($revenue > 0) {
					$effects[] = 'Fanshop-Umsatz +' . $this->formatPercentage($revenue) . '%';
				}
				if ($cost > 0) {
					$effects[] = 'Produktionskosten -' . $this->formatPercentage($cost) . '%';
				}
				if ($collection > 0) {
					$effects[] = 'Kollektionseffekt +' . $this->formatPercentage($collection) . '%';
				}
				break;
			case StaffsDataService::POS_CO_TRAINER:
				$effects[] = 'Trainingseffekte werden positiv verstärkt und negative Trainingseffekte abgeschwächt.';
				$effects[] = 'Unterstützt zudem Taktik-/Aufstellungs-Empfehlungen (Confidence-Hinweise).';
				break;
			case StaffsDataService::POS_GOALKEEPER_TRAINER:
				$effects[] = 'Aktuell ohne eigenen Gameplay-Hook; vorbereitet als spezialisierte Torwart-Rolle.';
				break;
			case StaffsDataService::POS_DOCTOR:
				$effects[] = 'Senkt Verletzungsrisiko und reduziert Ausfallzeit verletzter Spieler.';
				break;
			case StaffsDataService::POS_SCOUT:
				$effects[] = 'Schaltet Gegneranalyse frei (zusammen mit Taktikanalyst).';
				break;
			case StaffsDataService::POS_PLAYER_ANALYST:
				$effects[] = 'Aktuell ohne eigenen Gameplay-Hook; vorgesehen für individuelle Spieleranalyse.';
				break;
			case StaffsDataService::POS_PERFORMANCE_ANALYST:
				$effects[] = 'Aktuell ohne eigenen Gameplay-Hook; vorgesehen für Leistungsdaten-Auswertung.';
				break;
			case StaffsDataService::POS_TRANSLATOR:
				$effects[] = 'Reduziert Sprachmismatch im Match und beschleunigt Sprachkurse.';
				break;
			case StaffsDataService::POS_RESERVE_TRAINER:
				$effects[] = 'Aktiviert Trainer-Automatik für Reserve-Aufstellung und Taktik.';
				break;
			case StaffsDataService::POS_YOUTH_TRAINER:
				$effects[] = 'Aktiviert Trainer-Automatik für Jugend-Aufstellung und Taktik.';
				break;
			default:
				if (isset($staff['strength'])) {
					$effects[] = 'Stärke: ' . (int) $staff['strength'];
				}
				break;
		}

		return array_values(array_filter($effects, function($value) {
			return is_string($value) && strlen(trim($value)) > 0;
		}));
	}

	private function buildStaffProfileMeta($position, array $staff) {
		$strength = max(0, min(100, (int) ($staff['strength'] ?? 0)));
		if ($strength >= 90) {
			$quality = 'Elite';
		} elseif ($strength >= 80) {
			$quality = 'Sehr gut';
		} elseif ($strength >= 70) {
			$quality = 'Gut';
		} elseif ($strength >= 60) {
			$quality = 'Solide';
		} else {
			$quality = 'Entwicklung';
		}

		$specializations = array(
			StaffsDataService::POS_CO_TRAINER => 'Training & Taktik',
			StaffsDataService::POS_GOALKEEPER_TRAINER => 'Torwartentwicklung',
			StaffsDataService::POS_FITNESS_TRAINER => 'Fitness & Belastungssteuerung',
			StaffsDataService::POS_DOCTOR => 'Diagnose & Verletzungsbehandlung',
			StaffsDataService::POS_PHYSIO => 'Prävention & Rehabilitation',
			StaffsDataService::POS_SCOUT => 'Spieler- und Gegnerbeobachtung',
			StaffsDataService::POS_ANALYST => 'Taktik- und Gegneranalyse',
			StaffsDataService::POS_RESERVE_TRAINER => 'Reserveentwicklung',
			StaffsDataService::POS_YOUTH_TRAINER => 'Jugendtraining',
			StaffsDataService::POS_YOUTH_DIRECTOR => 'Nachwuchs & Talentförderung',
			StaffsDataService::POS_PLAYER_ANALYST => 'Individuelle Spieleranalyse',
			StaffsDataService::POS_PERFORMANCE_ANALYST => 'Leistungsdaten',
			StaffsDataService::POS_TRANSLATOR => 'Sprache & Integration',
			StaffsDataService::POS_FAN_OFFICER => 'Fanbindung',
			StaffsDataService::POS_STADIUM_ANNOUNCER => 'Stadionatmosphäre',
			StaffsDataService::POS_FANSHOP_MANAGER => 'Verkauf & Merchandising',
		);

		return array(
			'qualityLabel' => $quality,
			'specializationLabel' => $specializations[(string) $position] ?? 'Vereinsorganisation',
		);
	}

	private function buildMarketPresentation($position, array $staff) {
		$id = max(1, (int) ($staff['id'] ?? 1));
		$strength = $this->clampStaffValue($staff['strength'] ?? 50);
		$tactics = $this->clampStaffValue($staff['tactics'] ?? 50);
		$experience = $this->clampStaffValue($staff['experience'] ?? 50);
		$organization = $this->clampStaffValue($staff['organization'] ?? 50);
		$marketing = $this->clampStaffValue($staff['marketing'] ?? 50);
		$sales = $this->clampStaffValue($staff['sales'] ?? 50);
		$trend = $this->clampStaffValue($staff['trend'] ?? 50);
		$efficiency = $this->clampStaffValue($staff['efficiency'] ?? 50);
		$mix = function($a, $b, $offset) use ($id) {
			$value = ((float) $a * 0.62) + ((float) $b * 0.38) + ((($id * 7 + $offset) % 9) - 4);
			return max(1, min(99, (int) round($value)));
		};

		$attributes = array();
		switch ((string) $position) {
			case StaffsDataService::POS_CO_TRAINER:
			case StaffsDataService::POS_RESERVE_TRAINER:
				$attributes = array(array('Training', $strength), array('Taktik', $tactics), array('Motivation', $mix($strength, $experience, 1)), array('Führung', $experience));
				break;
			case StaffsDataService::POS_GOALKEEPER_TRAINER:
				$attributes = array(array('Torwarttraining', $strength), array('Reaktionen', $tactics), array('Stellungsspiel', $mix($tactics, $experience, 2)), array('Spielerentwicklung', $experience));
				break;
			case StaffsDataService::POS_YOUTH_TRAINER:
			case StaffsDataService::POS_YOUTH_DIRECTOR:
				$attributes = array(array('Jugendtraining', $strength), array('Talententwicklung', $mix($strength, $experience, 3)), array('Technikentwicklung', $tactics), array('Motivation', $experience));
				break;
			case StaffsDataService::POS_FITNESS_TRAINER:
				$attributes = array(array('Fitness', $strength), array('Kondition', $tactics), array('Regeneration', $efficiency), array('Belastungssteuerung', $experience));
				break;
			case StaffsDataService::POS_DOCTOR:
				$attributes = array(array('Diagnose', $strength), array('Behandlung', $tactics), array('Verletzungsprävention', $experience), array('Rehabilitation', $efficiency));
				break;
			case StaffsDataService::POS_PHYSIO:
				$attributes = array(array('Behandlung', $strength), array('Rehabilitation', $tactics), array('Verletzungsprävention', $experience), array('Regeneration', $efficiency));
				break;
			case StaffsDataService::POS_SCOUT:
				$attributes = array(array('Spielerbeobachtung', $strength), array('Potenzialbewertung', $tactics), array('Netzwerk', $organization), array('Positionskenntnis', $experience));
				break;
			case StaffsDataService::POS_ANALYST:
			case StaffsDataService::POS_PLAYER_ANALYST:
			case StaffsDataService::POS_PERFORMANCE_ANALYST:
				$attributes = array(array('Datenanalyse', $strength), array('Spielanalyse', $tactics), array('Gegneranalyse', $mix($tactics, $experience, 4)), array('Berichtqualität', $organization));
				break;
			case StaffsDataService::POS_FANSHOP_MANAGER:
				$attributes = array(array('Organisation', $organization), array('Marketing', $marketing), array('Verkauf', $sales), array('Trendgespür', $trend));
				break;
			default:
				$attributes = array(array('Organisation', $organization), array('Kommunikation', $strength), array('Zuverlässigkeit', $efficiency), array('Erfahrung', $experience));
				break;
		}
		$attributeRows = array();
		foreach ($attributes as $attribute) {
			$attributeRows[] = array('label' => $attribute[0], 'value' => $this->clampStaffValue($attribute[1]));
		}

		$personalities = array('Motivator', 'Analytiker', 'Teamplayer', 'Perfektionist', 'Stratege', 'Mentor');
		$isFemale = StaffsDataService::isFemaleStaffName((string) ($staff['name'] ?? ''));
		$portraitPool = $isFemale ? array(2, 7) : array(0, 1, 3, 4, 5, 6);
		$nationality = (string) ($staff['nationality'] ?? '');
		$flagKeys = array(
			'DE' => 'Deutschland', 'Deutschland' => 'Deutschland', 'EN' => 'England', 'England' => 'England',
			'FR' => 'Frankreich', 'Frankreich' => 'Frankreich', 'ES' => 'Spanien', 'Spanien' => 'Spanien',
			'IT' => 'Italien', 'Italien' => 'Italien', 'AT' => 'Oesterreich', 'Österreich' => 'Oesterreich', 'Oesterreich' => 'Oesterreich',
			'BR' => 'Brasilien', 'Brasilien' => 'Brasilien'
		);

		return array(
			'marketAttributes' => $attributeRows,
			'marketGroup' => $this->getMarketGroupByPosition($position),
			'personalityLabel' => $personalities[$id % count($personalities)],
			'regionLabel' => $this->getRegionForNationality($nationality),
			'flagKey' => isset($flagKeys[$nationality]) ? $flagKeys[$nationality] : '',
			'portraitIndex' => $portraitPool[$id % count($portraitPool)],
			'qualityStars' => max(1, min(5, (int) ceil($strength / 20))),
			'languageCodes' => array_values(array_unique(array($this->getLanguageCode($nationality), 'EN'))),
		);
	}

	private function clampStaffValue($value) {
		return max(1, min(99, (int) round((float) $value)));
	}

	private function getMarketGroupByPosition($position) {
		switch ((string) $position) {
			case StaffsDataService::POS_CO_TRAINER:
			case StaffsDataService::POS_GOALKEEPER_TRAINER:
			case StaffsDataService::POS_FITNESS_TRAINER:
			case StaffsDataService::POS_RESERVE_TRAINER:
			case StaffsDataService::POS_YOUTH_TRAINER:
				return 'trainer';
			case StaffsDataService::POS_SCOUT:
			case StaffsDataService::POS_YOUTH_DIRECTOR:
				return 'scouts';
			case StaffsDataService::POS_DOCTOR:
			case StaffsDataService::POS_PHYSIO:
				return 'medical';
			case StaffsDataService::POS_ANALYST:
			case StaffsDataService::POS_PLAYER_ANALYST:
			case StaffsDataService::POS_PERFORMANCE_ANALYST:
				return 'analysts';
			default:
				return 'other';
		}
	}

	private function getRegionForNationality($nationality) {
		$nationality = strtolower(trim((string) $nationality));
		if (in_array($nationality, array('br', 'brasilien', 'argentinien', 'uruguay', 'chile', 'kolumbien'), true)) return 'Südamerika';
		if (in_array($nationality, array('us', 'usa', 'kanada', 'mexiko'), true)) return 'Nordamerika';
		if (in_array($nationality, array('japan', 'china', 'südkorea', 'saudi-arabien', 'saudi arabien'), true)) return 'Asien';
		if (in_array($nationality, array('australien', 'neuseeland'), true)) return 'Ozeanien';
		if (in_array($nationality, array('nigeria', 'ghana', 'senegal', 'marokko', 'südafrika'), true)) return 'Afrika';
		return 'Europa';
	}

	private function getLanguageCode($nationality) {
		$nationality = strtolower(trim((string) $nationality));
		$map = array('de' => 'DE', 'deutschland' => 'DE', 'at' => 'DE', 'österreich' => 'DE', 'oesterreich' => 'DE', 'fr' => 'FR', 'frankreich' => 'FR', 'es' => 'ES', 'spanien' => 'ES', 'it' => 'IT', 'italien' => 'IT', 'br' => 'PT', 'brasilien' => 'PT', 'portugal' => 'PT');
		return isset($map[$nationality]) ? $map[$nationality] : 'EN';
	}

	private function formatPercentage($value) {
		$value = round((float) $value, 1);
		if ($value === floor($value)) {
			return (string) ((int) $value);
		}
		return str_replace('.', ',', (string) $value);
	}

	private function getStaffCategoryByPosition($position) {
		$position = (string) $position;
		switch ($position) {
			case StaffsDataService::POS_CO_TRAINER:
			case StaffsDataService::POS_GOALKEEPER_TRAINER:
			case StaffsDataService::POS_RESERVE_TRAINER:
			case StaffsDataService::POS_YOUTH_TRAINER:
				return 'coaching';
			case StaffsDataService::POS_DOCTOR:
			case StaffsDataService::POS_PHYSIO:
			case StaffsDataService::POS_FITNESS_TRAINER:
				return 'medical';
			case StaffsDataService::POS_SCOUT:
			case StaffsDataService::POS_ANALYST:
			case StaffsDataService::POS_PLAYER_ANALYST:
			case StaffsDataService::POS_PERFORMANCE_ANALYST:
				return 'analysis';
			case StaffsDataService::POS_YOUTH_DIRECTOR:
				return 'development';
			case StaffsDataService::POS_FANSHOP_MANAGER:
				return 'commerce';
			case StaffsDataService::POS_TRANSLATOR:
			case StaffsDataService::POS_FAN_OFFICER:
			case StaffsDataService::POS_STADIUM_ANNOUNCER:
				return 'culture';
			default:
				return 'coaching';
		}
	}
}

?>
