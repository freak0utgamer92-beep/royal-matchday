<?php
/******************************************************
 * Liveticker für Jugendspiele: gleiche Logik wie MatchReportSimulationObserver,
 * Speicherung in youth_matchreport (spiel_text / Varianten wie bei Profis).
 ******************************************************/

/**
 * Observer: Spielbericht-Texte für Jugend (ISimulationObserver → SimulationStrategy).
 */
class YouthMatchReportSimulationObserver implements ISimulationObserver {
	/** @var array<string, array<int, array<string,mixed>>> */
	private $_textRowsByAction;
	/** @var array<string, array<int,int>> */
	private $_recentMessageIdsByAction;
	private $_recentTextFingerprintsByAction;
	private $_recentTextOpeningsByAction;
	private $_messageFingerprints;
	private $_messageOpenings;

	private $_websoccer;
	private $_db;

	function __construct(WebSoccer $websoccer, DbConnection $db) {
		$this->_textRowsByAction = array();
		$this->_recentMessageIdsByAction = array();
		$this->_recentTextFingerprintsByAction = array();
		$this->_recentTextOpeningsByAction = array();
		$this->_messageFingerprints = array();
		$this->_messageOpenings = array();
		$this->_websoccer = $websoccer;
		$this->_db = $db;
		// Intentionally no auto-seeding of bundled texts here.
		// Deleted entries in admin must stay deleted.

		if (class_exists('CompetitionContextService')) {
			CompetitionContextService::ensureSpielTextContextColumns($db);
		}
		if (class_exists('LivetickerBundledTextSeeder')) {
			LivetickerBundledTextSeeder::ensureActiveColumn($db);
		}

		$fromTable = 'spiel_text';
		$columns = 'id, aktion AS actiontype, nachricht, competition_type, competition_phase';
		if (class_exists('LivetickerTextContextService')
				&& LivetickerTextContextService::schemaAvailable($db)) {
			$columns .= ', context_hard, context_soft, variant_group, length_type, intensity, selection_weight, context_version';
		}
		$result = $db->querySelect($columns, $fromTable, '`active`=1');
		while ($text = $result->fetch_array()) {
			$key = isset($text['actiontype']) ? trim((string) $text['actiontype']) : '';
			if (!strlen($key)) {
				continue;
			}
			if (!isset($this->_textRowsByAction[$key])) {
				$this->_textRowsByAction[$key] = array();
			}
			$this->_textRowsByAction[$key][] = $text;
			$id = (int) ($text['id'] ?? 0);
			if ($id > 0 && class_exists('LivetickerTextContextService')) {
				$this->_messageFingerprints[$id] = LivetickerTextContextService::textFingerprint($text['nachricht'] ?? '');
				$this->_messageOpenings[$id] = LivetickerTextContextService::textOpeningFingerprint($text['nachricht'] ?? '');
			}
		}
		$result->free();
	}

	private function _countIdsForMatch($messageType, SimulationMatch $match) {
		if (!isset($this->_textRowsByAction[$messageType])) {
			return 0;
		}
		if (!class_exists('CompetitionContextService')) {
			return count($this->_textRowsByAction[$messageType]);
		}
		$ctx = CompetitionContextService::contextFromSimulationMatch($match);
		$ids = CompetitionContextService::selectMessageIdsWithFallback(
			$this->_textRowsByAction[$messageType],
			$ctx['competition_type'],
			$ctx['phase']
		);
		return count($ids);
	}

	private function _actionTextCandidates($type) {
		$candidates = array(trim((string) $type));
		if (class_exists('MatchTickerVariantService')) {
			foreach (MatchTickerVariantService::fallbackActionTypes($type) as $fallback) {
				$candidates[] = $fallback;
			}
		}
		$seen = array();
		$out = array();
		foreach ($candidates as $candidate) {
			$candidate = trim((string) $candidate);
			if ($candidate === '' || isset($seen[$candidate])) {
				continue;
			}
			$seen[$candidate] = true;
			$out[] = $candidate;
		}
		return $out;
	}

	private function _firstCandidateWithTexts(SimulationMatch $match, $type) {
		foreach ($this->_actionTextCandidates($type) as $candidate) {
			if ($this->_countIdsForMatch($candidate, $match) > 0) {
				return $candidate;
			}
		}
		return '';
	}

	private function _pickWeightedMessageType(SimulationMatch $match, array $weights, $fallbackType) {
		$filtered = array();
		$videoReviewOnly = count($weights) > 0;
		foreach ($weights as $type => $wv) {
			$type = trim((string) $type);
			if (!strlen($type)) {
				continue;
			}
			$isVideoType = class_exists('MatchTickerVariantService')
				? MatchTickerVariantService::isVideoAssistantReviewKey($type)
				: (stripos($type, 'VAR') !== false || stripos($type, 'Torlinientechnik') !== false);
			if (!$isVideoType) {
				$videoReviewOnly = false;
			}
			$resolvedType = $this->_firstCandidateWithTexts($match, $type);
			if ($resolvedType !== '') {
				$filtered[$resolvedType] = (isset($filtered[$resolvedType]) ? $filtered[$resolvedType] : 0) + max(1, (int) $wv);
			}
		}
		$resolvedFallbackType = $this->_firstCandidateWithTexts($match, $fallbackType);
		if ($resolvedFallbackType !== '' && !$videoReviewOnly) {
			if (!isset($filtered[$resolvedFallbackType])) {
				$filtered[$resolvedFallbackType] = 40;
			}
		}
		if (!count($filtered)) {
			return $fallbackType;
		}
		$sum = array_sum($filtered);
		$norm = array();
		foreach ($filtered as $k => $v) {
			$norm[$k] = max(1, (int) round(100 * $v / $sum));
		}
		return SimulationHelper::selectItemFromProbabilities($norm);
	}

	private function _typeSoftCap($type) {
		$t = (string) $type;
		if (strpos($t, 'Zweikampf_') === 0) {
			return 16;
		}
		if (strpos($t, 'Pass_daneben') === 0) {
			return 12;
		}
		if ($t === 'Seitenwechsel') {
			return 8;
		}
		if (strpos($t, 'Ecke_kein_Tor') === 0) {
			return 10;
		}
		if (strpos($t, 'Torschuss_daneben') === 0) {
			return 14;
		}
		return 9999;
	}

	private function _currentTypeCount(SimulationMatch $match, $type) {
		$t = (string) $type;
		if (!isset($match->tickerActionTypeCounts) || !is_array($match->tickerActionTypeCounts)) {
			return 0;
		}
		return isset($match->tickerActionTypeCounts[$t]) ? (int) $match->tickerActionTypeCounts[$t] : 0;
	}

	private function _wouldExceedTypeMixCap(SimulationMatch $match, $type) {
		return ($this->_currentTypeCount($match, $type) >= $this->_typeSoftCap($type));
	}

	private function _isImmediateTypeRepeat(SimulationMatch $match, $type) {
		$t = (string) $type;
		$recent = (isset($match->tickerRecentActionTypes) && is_array($match->tickerRecentActionTypes))
			? $match->tickerRecentActionTypes : array();
		$n = count($recent);
		if ($n < 2) {
			return false;
		}
		return ((string) $recent[$n - 1] === $t && (string) $recent[$n - 2] === $t);
	}

	private function _rememberActionType(SimulationMatch $match, $type) {
		$t = (string) $type;
		if (!isset($match->tickerRecentActionTypes) || !is_array($match->tickerRecentActionTypes)) {
			$match->tickerRecentActionTypes = array();
		}
		$match->tickerRecentActionTypes[] = $t;
		if (count($match->tickerRecentActionTypes) > 6) {
			$match->tickerRecentActionTypes = array_slice($match->tickerRecentActionTypes, -6);
		}
	}

	private function _emitReport(SimulationMatch $match, array $weights, $fallbackType, $playerNames = null, $isHomeActive = TRUE, $focusPlayer = null) {
		$type = $this->_pickWeightedMessageType($match, $weights, $fallbackType);
		if ($this->_countIdsForMatch($type, $match) < 1) {
			$type = $this->_firstCandidateWithTexts($match, $fallbackType);
		}
		$needsDiversification = $this->_wouldExceedTypeMixCap($match, $type)
			|| $this->_isImmediateTypeRepeat($match, $type);
		if ($needsDiversification) {
			$alts = array();
			foreach ($weights as $candidateType => $wv) {
				$candidateType = trim((string) $candidateType);
				if ($candidateType === '' || $candidateType === $type) {
					continue;
				}
				$candidateType = $this->_firstCandidateWithTexts($match, $candidateType);
				if ($candidateType === '' || $candidateType === $type) {
					continue;
				}
				if ($this->_wouldExceedTypeMixCap($match, $candidateType)) {
					continue;
				}
				if ($this->_isImmediateTypeRepeat($match, $candidateType)) {
					continue;
				}
				$alts[$candidateType] = max(1, (int) $wv);
			}
			if (count($alts)) {
				$type = SimulationHelper::selectItemFromProbabilities($alts);
			}
		}
		if ($this->_countIdsForMatch($type, $match) < 1) {
			$type = $this->_resolveTickerTypeWithTexts($match, $type, $fallbackType);
		}
		if ($type === '' || $this->_countIdsForMatch($type, $match) < 1) {
			return;
		}
		if (class_exists('StandardMatchEventService')
				&& StandardMatchEventService::categoryRequiresExactContext($type)
				&& !StandardMatchEventService::contextMatchesCategory(
					StandardMatchEventService::currentContext($match), $type)) {
			$type = $this->_firstCandidateWithTexts($match, $fallbackType);
		}
		$this->_createMessage($match, $type, $playerNames, $isHomeActive, $focusPlayer);
	}

	private function _resolveTickerTypeWithTexts(SimulationMatch $match, $type, $fallbackType) {
		$candidates = array_merge(
			$this->_actionTextCandidates($type),
			$this->_actionTextCandidates($fallbackType)
		);
		if (strpos((string) $fallbackType, 'Tor_mit_vorlage') === 0) {
			$candidates[] = 'Tor';
		}
		if (strpos((string) $type, 'Tor_mit_vorlage') === 0) {
			$candidates[] = 'Tor';
		}
		if (strpos((string) $fallbackType, 'Ecke') === 0) {
			$candidates[] = 'Ecke_kein_Tor';
		}
		$seen = array();
		foreach ($candidates as $candidate) {
			$candidate = trim((string) $candidate);
			if ($candidate === '' || isset($seen[$candidate])) {
				continue;
			}
			$seen[$candidate] = true;
			if ($this->_countIdsForMatch($candidate, $match) > 0) {
				return $candidate;
			}
		}
		return '';
	}

	private function _forcedCardActionFromFlavor(SimulationMatch $match, $flavor, $isRed) {
		$flavor = (string) $flavor;
		if ($flavor === '') {
			return '';
		}
		$map = array(
			'meckern' => $isRed ? 'Karte_gelb_rot_Meckern' : 'Karte_gelb_Meckern',
			'taktikfoul' => 'Karte_gelb_Taktikfoul',
			'ballwegschieben' => 'Karte_gelb_Ballwegschieben',
			'rudelbildung' => $isRed ? 'Karte_gelb_rot_Rudelbildung' : 'Karte_gelb_Rudelbildung',
			'taetlichkeit' => 'Karte_rot_Taetlichkeit',
			'beleidigung' => 'Karte_rot_Beleidigung',
			'schwere_taetlichkeit' => 'Karte_rot_schwere_Taetlichkeit',
			'var' => 'Karte_rot_VAR',
			'taetlichkeit_extrem' => 'Rot_nach_Tätlichkeit_extrem',
		);
		if (!isset($map[$flavor])) {
			return '';
		}
		$action = $map[$flavor];
		return ($this->_countIdsForMatch($action, $match) > 0) ? $action : '';
	}

	private function _cardWeightsForMatch(SimulationMatch $match, $isYellowRed) {
		$w = class_exists('MatchTickerVariantService')
			? ($isYellowRed ? MatchTickerVariantService::weightsForYellowRed() : MatchTickerVariantService::weightsForYellowFirst())
			: array();
		$forced = $this->_forcedCardActionFromFlavor($match, (string) ($match->tickerCardFlavor ?? ''), $isYellowRed);
		if ($forced !== '') {
			return array($forced => 100);
		}
		return $w;
	}

	private function _penaltyWeightsForMatch(SimulationMatch $match, $successful) {
		$w = class_exists('MatchTickerVariantService')
			? ($successful ? MatchTickerVariantService::weightsForPenaltyHit() : MatchTickerVariantService::weightsForPenaltyMiss())
			: array();
		$flavor = (string) ($match->tickerPenaltyFlavor ?? '');
		$forcedMap = array(
			'nach_vorteil' => $successful ? 'Elfmeter_erfolg_nach_Vorteil' : 'Elfmeter_kein_Tor_nach_Vorteil',
			'var' => $successful ? 'Elfmeter_erfolg_VAR' : 'Elfmeter_VAR_kein_Tor',
			'var_miss' => 'Elfmeter_VAR_kein_Tor',
			'var_hand' => 'Elfmeter_erfolg_VAR_Hand',
			'var_hand_miss' => 'Elfmeter_kein_Tor_VAR_Hand',
			'anlauf_erfolg' => 'Elfmeter_erfolg_spezielles_Anlauf',
			'anlauf_miss' => 'Elfmeter_verschossen_Anlauf',
			'tw_haelt' => 'Elfmeter_TW_haelt',
			'aluminium' => 'Elfmeter_Aluminium',
			'wide' => 'Elfmeter_daneben',
		);
		if ($flavor !== '' && isset($forcedMap[$flavor]) && $this->_countIdsForMatch($forcedMap[$flavor], $match) > 0) {
			$w = array($forcedMap[$flavor] => 100);
		}
		if (class_exists('LivetickerVarReviewHelper')) {
			$w = LivetickerVarReviewHelper::maybeNarrowPenaltyToVideoReview($this->_db, $match, $w);
		}
		return $w;
	}

	private function _clearPreShotDuelContext(SimulationMatch $match) {
		$match->tickerPreShotDuel = FALSE;
		$match->tickerPreShotDuelWon = FALSE;
		$match->tickerPreShotDuelOpponent = '';
	}

	public function onGoal(SimulationMatch $match, SimulationPlayer $scorer, SimulationPlayer $goaly) {
		$this->_clearPreShotDuelContext($match);

		$cornerWithoutAssist = !empty($match->tickerCornerGoal) && empty($match->tickerCornerAssistGoal);
		$previousPlayer = $match->getPreviousPlayerWithBall();
		$keeperAssistAllowed = !($previousPlayer instanceof SimulationPlayer)
			|| ((string) $previousPlayer->position !== (string) PLAYER_POSITION_GOALY
				&& (string) $previousPlayer->mainPosition !== 'T')
			|| (string) ($match->tickerAssistType ?? '') === 'goalkeeper_long_ball';
		$assistPlayerName = !$cornerWithoutAssist && $keeperAssistAllowed
			&& ($previousPlayer instanceof SimulationPlayer && $previousPlayer->team->id == $scorer->team->id)
			? $previousPlayer->name : '';

		$hasAssist = strlen($assistPlayerName) > 0;
		$w = class_exists('MatchTickerVariantService')
			? MatchTickerVariantService::weightsForGoal($match, $hasAssist, $scorer->team)
			: array();
		$flavorWeights = class_exists('MatchTickerVariantService')
			? MatchTickerVariantService::weightsForGoalFlavor((string) ($match->tickerGoalFlavor ?? ''), $hasAssist)
			: array();
		if (count($flavorWeights)) {
			$w = $flavorWeights;
		}
		$fb = $hasAssist ? 'Tor_mit_vorlage' : 'Tor';
		$defendingTeam = SimulationHelper::getOpponentTeam($scorer, $match);
		$directDefender = SimulationHelper::selectPlayer($defendingTeam, PLAYER_POSITION_DEFENCE);
		$directDefenderName = $directDefender instanceof SimulationPlayer ? (string) $directDefender->name : '';
		$sequenceContext = class_exists('StandardMatchEventService')
			? StandardMatchEventService::currentContext($match) : array();
		$originEventType = (string) ($sequenceContext['flags']['origin_event_type'] ?? '');
		if (!empty($match->tickerGoalyRushPendingGoal)
				&& ($scorer->position == PLAYER_POSITION_GOALY || (string) $scorer->mainPosition === 'T')) {
			$w = array('Torwarttor bei Standard vorne' => 100);
			$fb = 'Torwarttor bei Standard vorne';
			$match->tickerGoalyRushPendingGoal = FALSE;
		} elseif (!empty($match->tickerGoalyRushConcededGoal)) {
			$w = array('Gegentor bei Torwartstandard vorne' => 100);
			$fb = 'Gegentor bei Torwartstandard vorne';
		} elseif (!empty($match->tickerLateDeciderGoal)) {
			$w = array('Spätes Entscheidungstor' => 100);
			$fb = 'Spätes Entscheidungstor';
		} elseif ($originEventType === StandardMatchEventType::CORNER && !empty($match->tickerCornerAssistGoal)
				&& $hasAssist && $this->_countIdsForMatch('Tor_mit_vorlage_Ecke', $match) > 0) {
			$w = array('Tor_mit_vorlage_Ecke' => 100);
			$fb = 'Tor_mit_vorlage_Ecke';
		} elseif ($originEventType === StandardMatchEventType::CORNER
				&& $this->_countIdsForMatch('Ecke_Tor', $match) > 0) {
			$w = array('Ecke_Tor' => 100);
			$fb = 'Ecke_Tor';
		} elseif ($originEventType === StandardMatchEventType::FREE_KICK && $hasAssist
				&& $this->_countIdsForMatch('Tor_mit_vorlage_Indirekter_FK', $match) > 0) {
			$w = array('Tor_mit_vorlage_Indirekter_FK' => 100);
			$fb = 'Tor_mit_vorlage_Indirekter_FK';
		} elseif ($originEventType === StandardMatchEventType::THROW_IN
				&& $this->_countIdsForMatch('Tor_Einwurf', $match) > 0) {
			$w = array('Tor_Einwurf' => 100);
			$fb = 'Tor_Einwurf';
		} elseif ($hasAssist
				&& (string) ($sequenceContext['flags']['assist_type'] ?? '') === 'cross'
				&& $this->_countIdsForMatch('Tor_mit_vorlage_Flanke', $match) > 0) {
			$w = array('Tor_mit_vorlage_Flanke' => 100);
			$fb = 'Tor_mit_vorlage_Flanke';
		}
		if (class_exists('LivetickerVarReviewHelper')) {
			$w = LivetickerVarReviewHelper::maybeNarrowToVideoReviewWeights($this->_db, $match, $w, $hasAssist);
		}
		$names = $hasAssist
			? array($scorer->name, $assistPlayerName, $goaly->name, $directDefenderName)
			: array($scorer->name, '', $goaly->name, $directDefenderName);

		$this->_emitReport($match, $w, $fb, $names, ($scorer->team->id == $match->homeTeam->id), $scorer);

	}

	public function onShootFailure(SimulationMatch $match, SimulationPlayer $scorer, SimulationPlayer $goaly) {
		$this->_clearPreShotDuelContext($match);
		$match->tickerGoalyRushPendingGoal = FALSE;

		if (!empty($match->tickerBlockedShotCounter)) {
			$wb = class_exists('MatchTickerVariantService') ? MatchTickerVariantService::weightsForBlockedShotCounter() : array();
			$this->_emitReport($match, $wb, 'Torschuss_geblockt_Konter', array($scorer->name, $goaly->name), ($scorer->team->id == $match->homeTeam->id), $scorer);
		}
		$onTargetBranch = !empty($match->tickerShotOnTarget);
		$w = class_exists('MatchTickerVariantService')
			? MatchTickerVariantService::weightsForShootMiss($match, $onTargetBranch, $scorer->team)
			: array();
		$physicalWeights = class_exists('MatchTickerVariantService')
			? MatchTickerVariantService::weightsForShootOutcome((string) ($match->tickerShotOutcome ?? ''))
			: array();
		if (count($physicalWeights)) {
			$w = $physicalWeights;
		}
		if (class_exists('LivetickerVarReviewHelper')) {
			$w = LivetickerVarReviewHelper::maybeNarrowShootMissToVideoReview($this->_db, $match, $w);
		}
		$fb = $onTargetBranch ? 'Torschuss_auf_Tor' : 'Torschuss_daneben';
		$support = $this->_pickShotSupportPlayers($match, $scorer);
		$this->_emitReport(
			$match,
			$w,
			$fb,
			array($scorer->name, $goaly->name, $support[0], $support[1]),
			($scorer->team->id == $match->homeTeam->id),
			$scorer
		);
	}

	/**
	 * @return array{0:string,1:string}
	 */
	private function _pickShotSupportPlayers(SimulationMatch $match, SimulationPlayer $scorer) {
		$names = array();
		$prev = $match->getPreviousPlayerWithBall();
		if ($prev instanceof SimulationPlayer
			&& $prev->team->id == $scorer->team->id
			&& $prev->position != PLAYER_POSITION_GOALY
			&& $prev->id != $scorer->id) {
			$names[] = (string) $prev->name;
		}
		$cands = array(
			SimulationHelper::selectPlayer($scorer->team, PLAYER_POSITION_STRIKER, $scorer),
			SimulationHelper::selectPlayer($scorer->team, PLAYER_POSITION_MIDFIELD, $scorer),
			SimulationHelper::selectPlayer($scorer->team, PLAYER_POSITION_DEFENCE, $scorer),
		);
		foreach ($cands as $cand) {
			if (!($cand instanceof SimulationPlayer)) {
				continue;
			}
			if ($cand->position == PLAYER_POSITION_GOALY || $cand->id == $scorer->id) {
				continue;
			}
			$n = (string) $cand->name;
			if ($n === '' || in_array($n, $names, true)) {
				continue;
			}
			$names[] = $n;
			if (count($names) >= 2) {
				break;
			}
		}
		while (count($names) < 2) {
			$names[] = '';
		}
		return array($names[0], $names[1]);
	}

	public function onAfterTackle(SimulationMatch $match, SimulationPlayer $winner, SimulationPlayer $looser) {
		if ($winner->id < 1 || $looser->id < 1
				|| $winner->id == $looser->id
				|| $winner->team->id == $looser->team->id
				|| trim((string) $winner->name) === trim((string) $looser->name)) {
			return;
		}

		// Avoid duel-message spam: tackle stats still update in DefaultSimulationObserver,
		// but ticker gets only a representative subset.
		if (SimulationHelper::getMagicNumber(1, 100) > 42) {
			return;
		}
		if (SimulationHelper::getMagicNumber(0, 1)) {
			$w = class_exists('MatchTickerVariantService') ? MatchTickerVariantService::weightsForTackleWin() : array();
			$this->_emitReport($match, $w, 'Zweikampf_gewonnen', array($winner->name, $looser->name), ($winner->team->id == $match->homeTeam->id), $winner);
		} else {
			$w = class_exists('MatchTickerVariantService') ? MatchTickerVariantService::weightsForTackleLose() : array();
			$this->_emitReport($match, $w, 'Zweikampf_verloren', array($looser->name, $winner->name), ($looser->team->id == $match->homeTeam->id), $looser);
		}

	}

	public function onBallPassSuccess(SimulationMatch $match, SimulationPlayer $player) {
		if (!empty($match->tickerZoneSwitch)) {
			if (SimulationHelper::getMagicNumber(1, 100) > 45) {
				return;
			}
			$w = class_exists('MatchTickerVariantService') ? MatchTickerVariantService::weightsForZoneSwitch($player->team) : array();
			$this->_emitReport($match, $w, 'Seitenwechsel', array($player->name), ($player->team->id == $match->homeTeam->id), $player);
		}
	}

	public function onBallPassFailure(SimulationMatch $match, SimulationPlayer $player) {
		if ($player->position != PLAYER_POSITION_GOALY) {
			$context = class_exists('StandardMatchEventService')
				? StandardMatchEventService::currentContext($match) : array();
			$isCross = in_array((string) ($match->tickerAssistType ?? ''), array(
				'cross', 'cross_high', 'cross_low', 'cutback', 'half_space_cross',
				'counter_cross', 'overlap_cross'
			), true);
			if ($isCross) {
				$targetName = (string) ($context['roles']['receiver']['name'] ?? '');
				$keeperName = (string) ($context['roles']['goalkeeper']['name'] ?? '');
				$defenderName = (string) ($context['roles']['interceptor']['name']
					?? ($context['roles']['opponent']['name'] ?? ''));
				$outcome = (string) ($context['outcome'] ?? 'intercepted');
				$actor = $match->getPlayerWithBall();
				if (($context['event_type'] ?? '') === StandardMatchEventType::GOALKEEPER_SWEEP) {
					$category = $outcome === 'caught' ? 'Flanke_Gefangen'
						: ($outcome === 'punched' ? 'Flanke_Herausgefaustet' : 'Flanke_Geklaert');
					if ($keeperName === '' && $actor instanceof SimulationPlayer) {
						$keeperName = (string) $actor->name;
					}
					if ($category === 'Flanke_Geklaert' && $keeperName !== '') {
						$defenderName = $keeperName;
					}
				} else {
					$category = 'Flanke_Abgefangen';
				}
				$this->_emitReport(
					$match,
					array($category => 100),
					$category,
					array($player->name, $targetName, $defenderName, $keeperName),
					$actor instanceof SimulationPlayer
						? ((int) $actor->team->id === (int) $match->homeTeam->id)
						: ($player->team->id == $match->homeTeam->id),
					$actor instanceof SimulationPlayer ? $actor : $player
				);
				return;
			}

			$targetPlayer = SimulationHelper::selectPlayer($player->team, $player->position, $player);

			$w = class_exists('MatchTickerVariantService') ? MatchTickerVariantService::weightsForPassFail($match, $player->team) : array();
			$this->_emitReport($match, $w, 'Pass_daneben', array($player->name, $targetPlayer->name), ($player->team->id == $match->homeTeam->id), $player);
		}
	}

	public function onInjury(SimulationMatch $match, SimulationPlayer $player, $numberOfMatches) {
		$category = (string) ($match->tickerTreatmentCategory ?? '');
		if ($category === '' || (strpos($category, 'Verletzung') !== 0
				&& strpos($category, 'Torwart_Verletzung') !== 0)) {
			$category = 'Verletzung';
		}
		$w = $category === 'Verletzung'
			? (class_exists('MatchTickerVariantService') ? MatchTickerVariantService::weightsForInjury() : array())
			: array($category => 100);
		$this->_emitReport($match, $w, $category, array($player->name), ($player->team->id == $match->homeTeam->id), $player);
	}

	public function onTreatmentPause(SimulationMatch $match, SimulationPlayer $player, $cause,
			?SimulationPlayer $opponent = null) {
		$category = (string) ($match->tickerTreatmentCategory ?? '');
		if ($category === '' || !$this->_isMedicalTickerCategory($category)) {
			$category = 'Behandlungspause';
		}
		$this->_emitReport($match, array($category => 100), $category,
			array($player->name, $opponent instanceof SimulationPlayer ? $opponent->name : ''),
			(int) $player->team->id === (int) $match->homeTeam->id, $player);
	}

	private function _isMedicalTickerCategory($category) {
		$category = (string) $category;
		return $category === 'Behandlungspause'
			|| strpos($category, 'Behandlung_') === 0
			|| strpos($category, 'Torwart_Verletzung') === 0
			|| strpos($category, 'Torwart_Zusammenprall_') === 0
			|| strpos($category, 'Torwart_Kollision_') === 0
			|| strpos($category, 'Torwart_ohne_Kontakt_') === 0
			|| in_array($category, array(
				'Sprintduell_Muskelproblem',
				'Sprintduell_Umgeknickt',
				'Sprintduell_nach_Kontakt',
				'Sprintduell_Sturz',
				'Sprintduell_Beschwerden_Entwarnung',
			), true);
	}

	public function onSprintDuel(SimulationMatch $match, SimulationPlayer $attacker,
			SimulationPlayer $defender, $category) {
		$category = (string) $category;
		if ($category === '' || strpos($category, 'Sprintduell') !== 0) {
			$category = 'Sprintduell';
		}
		$this->_emitReport($match, array($category => 100), $category,
			array($attacker->name, $defender->name),
			(int) $attacker->team->id === (int) $match->homeTeam->id, $attacker);
	}

	public function onYellowCard(SimulationMatch $match, SimulationPlayer $player) {
		if ($player->yellowCards > 1) {
			$w = $this->_cardWeightsForMatch($match, true);
			$this->_emitReport($match, $w, 'Karte_gelb_rot', array($player->name), ($player->team->id == $match->homeTeam->id), $player);
		} else {
			$w = $this->_cardWeightsForMatch($match, false);
			$this->_emitReport($match, $w, 'Karte_gelb', array($player->name), ($player->team->id == $match->homeTeam->id), $player);
		}
	}

	public function onRedCard(SimulationMatch $match, SimulationPlayer $player, $matchesBlocked) {
		$w = class_exists('MatchTickerVariantService') ? MatchTickerVariantService::weightsForRed() : array();
		$flavor = (string) ($match->tickerCardFlavor ?? '');
		$forced = $this->_forcedCardActionFromFlavor($match, $flavor, true);
		if ($forced !== '') {
			$w = array($forced => 100);
		}
		$this->_emitReport($match, $w, 'Karte_rot', array($player->name), ($player->team->id == $match->homeTeam->id), $player);
	}

	public function onFoul(SimulationMatch $match, SimulationPlayer $offender, SimulationPlayer $fouled) {
		if (SimulationHelper::getMagicNumber(1, 100) <= 26) {
			$this->_emitReport($match, array('Foul_ohne_Karte' => 100), 'Foul_ohne_Karte',
				array($offender->name, $fouled->name),
				($offender->team->id == $match->homeTeam->id), $offender);
		}
	}

	public function onOffside(SimulationMatch $match, SimulationPlayer $passer,
			SimulationPlayer $target, SimulationPlayer $defender, $context) {
		$map = array(
			'through_ball' => 'Abseits_Steilpass', 'cross' => 'Abseits_Flanke',
			'free_kick' => 'Abseits_Freistoss', 'after_corner' => 'Abseits_nach_Ecke',
			'combination' => 'Abseits_Kombination', 'counter' => 'Abseits_Konter',
			'interfering' => 'Abseits_Behinderung', 'rebound' => 'Abseits_Abpraller',
			'second_ball' => 'Abseits_Zweiter_Ball', 'goal_disallowed' => 'Abseits_Tor_nicht_gegeben',
		);
		$category = isset($map[$context]) ? $map[$context] : 'Abseits';
		$goalkeeper = SimulationHelper::selectPlayer($defender->team, PLAYER_POSITION_GOALY, null);
		$this->_emitReport($match, array($category => 100), $category,
			array($target->name, $passer->name, $defender->name,
				$goalkeeper instanceof SimulationPlayer ? $goalkeeper->name : ''),
			($target->team->id == $match->homeTeam->id), $target);
	}

	public function onPenaltyShoot(SimulationMatch $match, SimulationPlayer $player, SimulationPlayer $goaly, $successful) {
		if (!empty($match->isPenaltyShootout)) {
			$category = $successful ? 'Elfmeterschiessen_Treffer' : 'Elfmeterschiessen_Verschossen';
			$this->_emitReport(
				$match,
				array($category => 100),
				$category,
				array($player->name, $goaly->name),
				($player->team->id == $match->homeTeam->id),
				$player
			);
			return;
		}
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::PENALTY,
				$player->team,
				array(
					'actor' => $player,
					'shooter' => $player,
					'scorer' => $player,
					'goalkeeper' => $goaly,
					'goalie' => $goaly,
				),
				$successful ? 'goal' : 'missed',
				array(
					'chance_quality' => 76,
					'big_chance' => true,
					'penalty_flavor' => (string) ($match->tickerPenaltyFlavor ?? ''),
					'frame_part' => (string) ($match->tickerFramePart ?? ''),
					'var_reason' => strpos((string) ($match->tickerPenaltyFlavor ?? ''), 'var_hand') === 0
						? 'handball' : (strpos((string) ($match->tickerPenaltyFlavor ?? ''), 'var') === 0 ? 'foul' : ''),
					'var_result' => strpos((string) ($match->tickerPenaltyFlavor ?? ''), 'var') === 0 ? 'changed' : '',
					'creates_chance' => true,
					'is_key_event' => true,
				),
				true,
				true
			);
		}
		$penaltyFlavor = (string) ($match->tickerPenaltyFlavor ?? '');
		if (strpos($penaltyFlavor, 'var') !== 0) {
			$this->_emitReport(
				$match,
				array('Elfmeter_Entscheidung' => 100),
				'Elfmeter_Entscheidung',
				array($player->name, $goaly->name),
				($player->team->id == $match->homeTeam->id),
				$player
			);
		}

		if ($successful) {
			$w = $this->_penaltyWeightsForMatch($match, true);
			$this->_emitReport($match, $w, 'Elfmeter_erfolg', array($player->name, $goaly->name), ($player->team->id == $match->homeTeam->id), $player);
		} else {
			$w = $this->_penaltyWeightsForMatch($match, false);
			$this->_emitReport($match, $w, 'Elfmeter_verschossen', array($player->name, $goaly->name), ($player->team->id == $match->homeTeam->id), $player);
		}
	}

	public function onCorner(SimulationMatch $match, SimulationPlayer $concededByPlayer, SimulationPlayer $targetPlayer) {
		$attackTeam = $concededByPlayer->team;
		$defendTeam = SimulationHelper::getOpponentTeam($concededByPlayer, $match);
		if (!empty($match->tickerGoalyRushSetPiece) && strlen((string) $match->tickerGoalyRushName)) {
			$this->_emitReport($match, array('Torwart bei Standard vorne' => 100), 'Torwart bei Standard vorne',
				array($match->tickerGoalyRushName), ($concededByPlayer->team->id == $match->homeTeam->id), $targetPlayer);
			$match->tickerGoalyRushPendingGoal = TRUE;
		}
		$outcome = (string) ($match->tickerCornerOutcome ?? 'wide');
		if ($outcome === 'goal_delivery') {
			return;
		}
		$cornerGoaly = $match->tickerCornerGoalkeeper instanceof SimulationPlayer
			? $match->tickerCornerGoalkeeper
			: SimulationHelper::selectPlayer($defendTeam, PLAYER_POSITION_GOALY);
		$cornerDefender = $match->tickerCornerDefender instanceof SimulationPlayer
			? $match->tickerCornerDefender
			: SimulationHelper::selectPlayer($defendTeam, PLAYER_POSITION_DEFENCE);
		$cornerGoalyName = $cornerGoaly instanceof SimulationPlayer ? (string) $cornerGoaly->name : '';
		$cornerDefenderName = $cornerDefender instanceof SimulationPlayer ? (string) $cornerDefender->name : '';
		$categoryMap = array(
			'cleared' => 'Ecke_Geklaert',
			'caught' => 'Ecke_Gefangen',
			'punched' => 'Ecke_Herausgefaustet',
			'intercepted' => 'Ecke_Abgefangen',
			'wide' => 'Ecke_Abschluss_Daneben',
		);
		$category = isset($categoryMap[$outcome]) ? $categoryMap[$outcome] : 'Ecke_kein_Tor';
		$actor = in_array($outcome, array('caught', 'punched'), true) ? $cornerGoaly : $cornerDefender;
		$this->_emitReport(
			$match,
			array($category => 100),
			$category,
			array($concededByPlayer->name, $targetPlayer->name, $cornerDefenderName, $cornerGoalyName),
			($concededByPlayer->team->id == $match->homeTeam->id),
			$actor instanceof SimulationPlayer ? $actor : $targetPlayer
		);
	}

	public function onQuickFreeKick(SimulationMatch $match, SimulationPlayer $player, SimulationPlayer $target) {
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::FREE_KICK,
				$player->team,
				array(
					'actor' => $player,
					'passer' => $player,
					'receiver' => $target,
					'target' => $target,
				),
				'quick_restart',
				array(
					'indirect' => true,
					'restart_style' => 'quick',
					'assist_type' => 'short_pass',
					'creates_chance' => false,
					'is_key_event' => false,
				),
				true,
				false
			);
		}
		$this->_emitReport(
			$match,
			array('Freistoss_Schnell_Ausgefuehrt' => 100),
			'Freistoss_Schnell_Ausgefuehrt',
			array($player->name, $target->name),
			($player->team->id == $match->homeTeam->id),
			$player
		);
	}

	public function onFreeKick(SimulationMatch $match, SimulationPlayer $player, SimulationPlayer $goaly, $successful) {
		$flavor = (string) ($match->tickerFreeKickFlavor ?? '');
		if (strpos($flavor, 'delivery_') === 0) {
			$outcome = substr($flavor, strlen('delivery_'));
			$target = $match->tickerFreeKickTarget instanceof SimulationPlayer
				? $match->tickerFreeKickTarget : null;
			$defender = $match->tickerFreeKickDefender instanceof SimulationPlayer
				? $match->tickerFreeKickDefender : null;
			if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
				StandardMatchEventService::recordSpecialEvent(
					$match,
					$outcome === 'offside' ? StandardMatchEventType::OFFSIDE : StandardMatchEventType::FREE_KICK,
					$player->team,
					array(
						'actor' => $outcome === 'offside' ? $target : $player,
						'passer' => $player,
						'receiver' => $target,
						'target' => $target,
						'defender' => $defender,
						'opponent' => $defender,
						'goalkeeper' => $goaly,
						'goalie' => $goaly,
					),
					$outcome,
					array(
						'free_kick_flavor' => $flavor,
						'indirect' => true,
						'assist_type' => 'indirect_free_kick',
						'shot_outcome' => $outcome,
						'offside_context' => $outcome === 'offside' ? 'free_kick' : '',
						'is_key_event' => true,
					),
					true,
					$outcome === 'offside' || empty($match->tickerSecondBallPending)
				);
			}
			$categoryMap = array(
				'cleared' => 'Freistoss_Hereingabe_Geklaert',
				'caught' => 'Freistoss_Hereingabe_Gefangen',
				'punched' => 'Freistoss_Hereingabe_Herausgefaustet',
				'intercepted' => 'Freistoss_Hereingabe_Abgefangen',
				'offside' => 'Abseits_Freistoss',
			);
			$category = isset($categoryMap[$outcome]) ? $categoryMap[$outcome] : 'Freistoss_daneben';
			$actor = $outcome === 'offside' ? $target
				: (in_array($outcome, array('caught', 'punched'), true) ? $goaly : $defender);
			$this->_emitReport(
				$match,
				array($category => 100),
				$category,
				array(
					$outcome === 'offside' && $target instanceof SimulationPlayer ? $target->name : $player->name,
					$outcome === 'offside' ? $player->name : ($target instanceof SimulationPlayer ? $target->name : ''),
					$defender instanceof SimulationPlayer ? $defender->name : '',
					$goaly->name,
				),
				($player->team->id == $match->homeTeam->id),
				$actor instanceof SimulationPlayer ? $actor : $player
			);
			return;
		}
		$isAssistFkGoal = (!empty($match->tickerFreeKickAssistGoal) && !empty($match->tickerFreeKickAssistScorer)
			&& $match->tickerFreeKickAssistScorer instanceof SimulationPlayer);
		$scorer = $isAssistFkGoal ? $match->tickerFreeKickAssistScorer : $player;
		$isGoalyScorer = ($scorer instanceof SimulationPlayer) && ($scorer->position == PLAYER_POSITION_GOALY || $scorer->mainPosition === 'T');
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::FREE_KICK,
				$player->team,
				array(
					'actor' => $player,
					'passer' => $isAssistFkGoal ? $player : null,
					'assist' => $isAssistFkGoal ? $player : null,
					'shooter' => $scorer,
					'scorer' => $scorer,
					'goalkeeper' => $goaly,
					'goalie' => $goaly,
				),
				$successful ? 'goal' : 'missed',
				array(
					'chance_quality' => $successful ? 58 : 34,
					'big_chance' => (bool) $successful,
					'inside_box' => (bool) $isAssistFkGoal,
					'free_kick_flavor' => (string) ($match->tickerFreeKickFlavor ?? ''),
					'frame_part' => (string) ($match->tickerFramePart ?? ''),
					'indirect' => (bool) $isAssistFkGoal,
					'assists_goal' => (bool) ($successful && $isAssistFkGoal),
					'assist_type' => $isAssistFkGoal ? 'indirect_free_kick' : '',
					'shot_outcome' => $successful ? 'goal' : (string) ($match->tickerFreeKickFlavor ?? 'missed'),
					'creates_chance' => true,
					'is_key_event' => true,
				),
				true,
				true
			);
		}

		if ($successful) {
			if ($isAssistFkGoal) {
				$this->_emitReport($match, array('Tor_mit_vorlage_Indirekter_FK' => 100), 'Tor_mit_vorlage_Indirekter_FK',
					array($scorer->name, $player->name), ($player->team->id == $match->homeTeam->id), $scorer);
			} elseif ($isGoalyScorer) {
				$this->_emitReport($match, array('Torwarttor bei Standard vorne' => 100), 'Torwarttor bei Standard vorne',
					array($scorer->name, $goaly->name), ($player->team->id == $match->homeTeam->id), $scorer);
			} else {
				$w = class_exists('MatchTickerVariantService')
					? MatchTickerVariantService::weightsForFreeKickGoal(
						(string) ($match->tickerFreeKickFlavor ?? '') === 'mauer_um' ? 'wall_bypass' : 'direct')
					: array();
				$this->_emitReport($match, $w, 'Freistoss_Tor_per_Direkt', array($player->name, $goaly->name), ($player->team->id == $match->homeTeam->id), $player);
			}
		} else {
			$w = class_exists('MatchTickerVariantService')
				? MatchTickerVariantService::weightsForFreeKickMiss((string) ($match->tickerFreeKickFlavor ?? ''))
				: array();
			$this->_emitReport($match, $w, 'Freistoss_daneben', array($player->name, $goaly->name), ($player->team->id == $match->homeTeam->id), $player);
		}
	}

	private function _createMessage($match, $messageType, $playerNames = null, $isHomeActive = TRUE, $focusPlayer = null) {

		if (!isset($this->_textRowsByAction[$messageType])) {
			return;
		}

		if (class_exists('CompetitionContextService')) {
			$ctx = CompetitionContextService::contextFromSimulationMatch($match);
			$candidateIds = CompetitionContextService::selectMessageIdsWithFallback(
				$this->_textRowsByAction[$messageType],
				$ctx['competition_type'],
				$ctx['phase']
			);
		} else {
			$candidateIds = array();
			foreach ($this->_textRowsByAction[$messageType] as $row) {
				$candidateIds[] = (int) $row['id'];
			}
		}
		if (!count($candidateIds)) {
			return;
		}
		if (class_exists('StandardMatchEventService')) {
			$playerNames = StandardMatchEventService::namesForCategory(
				$match,
				$messageType,
				is_array($playerNames) ? $playerNames : array()
			);
		}
		$candidateWeights = array();
		if (class_exists('LivetickerTextContextService')) {
			$selection = LivetickerTextContextService::selectCandidates(
				$match,
				$messageType,
				$this->_textRowsByAction[$messageType],
				$candidateIds,
				$isHomeActive,
				is_array($playerNames) ? $playerNames : array()
			);
			if (!empty($selection['ids'])) {
				$candidateIds = $selection['ids'];
				$candidateWeights = isset($selection['weights']) ? $selection['weights'] : array();
			} else {
				return;
			}
		}
		$recent = isset($this->_recentMessageIdsByAction[$messageType]) ? $this->_recentMessageIdsByAction[$messageType] : array();
		$recentFingerprints = $this->_recentTextFingerprintsByAction[$messageType] ?? array();
		$recentOpenings = $this->_recentTextOpeningsByAction[$messageType] ?? array();
		$pool = array();
		foreach ($candidateIds as $cid) {
			$id = (int) $cid;
			$fingerprint = (string) ($this->_messageFingerprints[$id] ?? '');
			$opening = (string) ($this->_messageOpenings[$id] ?? '');
			if (!in_array($id, $recent, true)
					&& ($fingerprint === '' || !in_array($fingerprint, $recentFingerprints, true))
					&& ($opening === '' || !in_array($opening, $recentOpenings, true))) {
				$pool[] = $id;
			}
		}
		if (!count($pool)) {
			foreach ($candidateIds as $cid) {
				$id = (int) $cid;
				if (!in_array($id, $recent, true)) {
					$pool[] = $id;
				}
			}
		}
		if (!count($pool)) {
			$pool = array_map('intval', $candidateIds);
			$recent = array();
			$recentFingerprints = array();
			$recentOpenings = array();
		}
		$poolWeights = array();
		foreach ($pool as $poolId) {
			$poolWeights[(int) $poolId] = max(1, (int) ($candidateWeights[(int) $poolId] ?? 1));
		}
		$messageId = count($poolWeights)
			? (int) SimulationHelper::selectItemFromProbabilities($poolWeights)
			: (int) $pool[SimulationHelper::getMagicNumber(0, count($pool) - 1)];
		$recent[] = $messageId;
		$fingerprint = (string) ($this->_messageFingerprints[$messageId] ?? '');
		$opening = (string) ($this->_messageOpenings[$messageId] ?? '');
		if ($fingerprint !== '') $recentFingerprints[] = $fingerprint;
		if ($opening !== '') $recentOpenings[] = $opening;
		$maxRecent = max(6, min(40, (int) floor(count($candidateIds) * 0.35)));
		if (count($recent) > $maxRecent) {
			$recent = array_slice($recent, count($recent) - $maxRecent);
		}
		$this->_recentMessageIdsByAction[$messageType] = $recent;
		$this->_recentTextFingerprintsByAction[$messageType] = array_slice($recentFingerprints, -$maxRecent);
		$this->_recentTextOpeningsByAction[$messageType] = array_slice($recentOpenings, -$maxRecent);

		$players = '';
		if ($playerNames != null) {
			$players = implode(';', $playerNames);
		}

		$customText = null;
		// Disable style-generated freestyle texts: admin deletes must stay effective and ticker stays clean.

		$columns['match_id'] = $match->id;
		$columns['minute'] = $match->minute;
		$columns['message_id'] = $messageId;
		$columns['playernames'] = $players;
		$columns['goals'] = $match->homeTeam->getGoals() . ':' . $match->guestTeam->getGoals();
		$columns['active_home'] = $isHomeActive;
		if ($customText !== null && strlen($customText)) {
			$columns['custom_text'] = $customText;
		}

		$this->_db->queryInsert($columns, 'youth_matchreport');
		if (!isset($match->tickerActionTypeCounts) || !is_array($match->tickerActionTypeCounts)) {
			$match->tickerActionTypeCounts = array();
		}
		if (!isset($match->tickerActionTypeCounts[$messageType])) {
			$match->tickerActionTypeCounts[$messageType] = 0;
		}
		$match->tickerActionTypeCounts[$messageType] = (int) $match->tickerActionTypeCounts[$messageType] + 1;
		$this->_rememberActionType($match, $messageType);
	}

	public function onVarPenaltyWithdrawn(SimulationMatch $match, SimulationPlayer $fouled, SimulationPlayer $offender, $reason = 'foul') {
		if ($this->onVarPenaltyDecision($match, $fouled, $offender, $reason, 'penalty_withdrawn', 'none')) {
			return;
		}
		$this->_emitReport(
			$match,
			array('VAR_Elfmeter_zurueckgenommen' => 100),
			'VAR_Elfmeter_zurueckgenommen',
			array($fouled->name, $offender->name),
			($fouled->team->id == $match->homeTeam->id),
			$fouled
		);
	}

	public function onVarPenaltyReview(SimulationMatch $match, SimulationPlayer $fouled, SimulationPlayer $offender, $reason = 'foul') {
		$category = ((string) $reason === 'handball')
			? 'VAR_Handspiel_Pruefung'
			: 'VAR_Foul_Pruefung_Elfmeter';
		if ($this->_countIdsForMatch($category, $match) < 1) {
			return false;
		}
		if (class_exists('StandardMatchEventService')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				class_exists('StandardMatchEventType') ? StandardMatchEventType::VAR_REVIEW : 'var_review',
				$fouled->team,
				array('actor' => $fouled, 'fouled' => $fouled, 'offender' => $offender, 'opponent' => $offender),
				'checking',
				array('var_reason' => (string) $reason, 'var_stage' => 'review', 'is_key_event' => true),
				false,
				false
			);
		}
		$this->_emitReport(
			$match,
			array($category => 100),
			$category,
			array($offender->name, $fouled->name),
			($fouled->team->id == $match->homeTeam->id),
			$fouled
		);
		return true;
	}

	public function onVarPenaltyDecision(SimulationMatch $match, SimulationPlayer $fouled, SimulationPlayer $offender,
			$reason = 'foul', $decision = 'penalty', $cardOutcome = 'none') {
		$reason = (string) $reason === 'handball' ? 'handball' : 'foul';
		$decision = (string) $decision;
		$cardOutcome = (string) $cardOutcome;
		$prefix = $reason === 'handball' ? 'VAR_Handspiel' : 'VAR_Foul';
		if ($decision === 'penalty_withdrawn') {
			$category = $prefix . '_Elfmeter_Zurueckgenommen';
		} elseif ($decision === 'no_penalty') {
			$category = $prefix . '_Kein_Elfmeter';
		} else {
			$suffixMap = array('none' => 'Keine_Karte', 'yellow' => 'Gelb', 'second_yellow' => 'GelbRot', 'red' => 'Rot');
			$category = $prefix . '_Elfmeter_' . (isset($suffixMap[$cardOutcome]) ? $suffixMap[$cardOutcome] : 'Keine_Karte');
		}
		if ($this->_countIdsForMatch($category, $match) < 1) {
			return false;
		}
		if (class_exists('StandardMatchEventService')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				class_exists('StandardMatchEventType') ? StandardMatchEventType::VAR_REVIEW : 'var_review',
				$fouled->team,
				array('actor' => $fouled, 'fouled' => $fouled, 'offender' => $offender, 'opponent' => $offender),
				$decision,
				array('var_reason' => $reason, 'var_decision' => $decision, 'card_outcome' => $cardOutcome, 'is_key_event' => true),
				false,
				false
			);
		}
		$this->_emitReport(
			$match,
			array($category => 100),
			$category,
			array($offender->name, $fouled->name),
			($fouled->team->id == $match->homeTeam->id),
			$fouled
		);
		return true;
	}

	private function _emitSetPieceGoalkeeperRushMessage(SimulationMatch $match, SimulationPlayer $actor, $goalyName) {
		if (!$this->_countIdsForMatch('Ecke', $match)) {
			return;
		}
		$texts = array(
			sprintf('Der Torwart %s läuft bei der Ecke mit nach vorne!', $goalyName),
			sprintf('%s verlässt seinen Kasten und ist bei der Ecke mit im Strafraum!', $goalyName),
		);
		$txt = $texts[SimulationHelper::getMagicNumber(0, count($texts) - 1)];
		if (class_exists('CompetitionContextService')) {
			$ctx = CompetitionContextService::contextFromSimulationMatch($match);
			$candidateIds = CompetitionContextService::selectMessageIdsWithFallback(
				$this->_textRowsByAction['Ecke'],
				$ctx['competition_type'],
				$ctx['phase']
			);
		} else {
			$candidateIds = array();
			foreach ($this->_textRowsByAction['Ecke'] as $row) {
				$candidateIds[] = (int) $row['id'];
			}
		}
		if (!count($candidateIds)) {
			return;
		}
		$messageId = $candidateIds[SimulationHelper::getMagicNumber(0, count($candidateIds) - 1)];
		$columns = array();
		$columns['match_id'] = $match->id;
		$columns['minute'] = $match->minute;
		$columns['message_id'] = $messageId;
		$columns['playernames'] = implode(';', array($actor->name, $goalyName));
		$columns['goals'] = $match->homeTeam->getGoals() . ':' . $match->guestTeam->getGoals();
		$columns['active_home'] = ($actor->team->id == $match->homeTeam->id);
		$columns['custom_text'] = $txt;
		$this->_db->queryInsert($columns, 'youth_matchreport');
	}

	private function _emitAssistFreeKickGoalMessage(SimulationMatch $match, SimulationPlayer $assist, SimulationPlayer $scorer, SimulationPlayer $goaly, $goalySpecial = FALSE) {
		if (!$this->_countIdsForMatch('Freistoss_treffer', $match)) {
			return;
		}
		$texts = $goalySpecial
			? array(
				sprintf('Unglaublich! %s trifft nach Standard aus dem Gewühl, vorbereitet von %s.', $scorer->name, $assist->name),
				sprintf('%s bleibt vorne und trifft nach Freistoß-Vorlage von %s!', $scorer->name, $assist->name),
			)
			: array(
				sprintf('Tor nach Vorlage Freistoß: %s verwertet die Hereingabe von %s.', $scorer->name, $assist->name),
				sprintf('%s legt den Freistoß auf, %s trifft!', $assist->name, $scorer->name),
			);
		$txt = $texts[SimulationHelper::getMagicNumber(0, count($texts) - 1)];
		if (class_exists('CompetitionContextService')) {
			$ctx = CompetitionContextService::contextFromSimulationMatch($match);
			$candidateIds = CompetitionContextService::selectMessageIdsWithFallback(
				$this->_textRowsByAction['Freistoss_treffer'],
				$ctx['competition_type'],
				$ctx['phase']
			);
		} else {
			$candidateIds = array();
			foreach ($this->_textRowsByAction['Freistoss_treffer'] as $row) {
				$candidateIds[] = (int) $row['id'];
			}
		}
		if (!count($candidateIds)) {
			return;
		}
		$messageId = $candidateIds[SimulationHelper::getMagicNumber(0, count($candidateIds) - 1)];
		$columns = array();
		$columns['match_id'] = $match->id;
		$columns['minute'] = $match->minute;
		$columns['message_id'] = $messageId;
		$columns['playernames'] = implode(';', array($scorer->name, $assist->name, $goaly->name));
		$columns['goals'] = $match->homeTeam->getGoals() . ':' . $match->guestTeam->getGoals();
		$columns['active_home'] = ($assist->team->id == $match->homeTeam->id);
		$columns['custom_text'] = $txt;
		$this->_db->queryInsert($columns, 'youth_matchreport');
	}

	private function _emitGoalyRushConcededMessage(SimulationMatch $match, SimulationPlayer $scorer, SimulationPlayer $goaly, $distanceM) {
		if (!$this->_countIdsForMatch('Tor', $match)) {
			return;
		}
		$dist = max(25, (int) $distanceM);
		$texts = array(
			sprintf('Leeres Tor! %s schaltet sofort um und trifft aus rund %d Metern.', $scorer->name, $dist),
			sprintf('Bitter: Weil %s beim Standard vorne war, schiebt %s aus der Distanz ins leere Tor ein.', $goaly->name, $scorer->name),
		);
		$txt = $texts[SimulationHelper::getMagicNumber(0, count($texts) - 1)];
		if (class_exists('CompetitionContextService')) {
			$ctx = CompetitionContextService::contextFromSimulationMatch($match);
			$candidateIds = CompetitionContextService::selectMessageIdsWithFallback(
				$this->_textRowsByAction['Tor'],
				$ctx['competition_type'],
				$ctx['phase']
			);
		} else {
			$candidateIds = array();
			foreach ($this->_textRowsByAction['Tor'] as $row) {
				$candidateIds[] = (int) $row['id'];
			}
		}
		if (!count($candidateIds)) {
			return;
		}
		$messageId = $candidateIds[SimulationHelper::getMagicNumber(0, count($candidateIds) - 1)];
		$columns = array();
		$columns['match_id'] = $match->id;
		$columns['minute'] = $match->minute;
		$columns['message_id'] = $messageId;
		$columns['playernames'] = implode(';', array($scorer->name, $goaly->name));
		$columns['goals'] = $match->homeTeam->getGoals() . ':' . $match->guestTeam->getGoals();
		$columns['active_home'] = ($scorer->team->id == $match->homeTeam->id);
		$columns['custom_text'] = $txt;
		$this->_db->queryInsert($columns, 'youth_matchreport');
	}

	private function _emitLateDeciderGoalMessage(SimulationMatch $match, SimulationPlayer $scorer, SimulationPlayer $goaly) {
		if (!$this->_countIdsForMatch('Tor', $match)) {
			return;
		}
		$texts = array(
			sprintf('Das ist womöglich die Entscheidung: %s trifft in der späten Phase und setzt den Gegner maximal unter Druck.', $scorer->name),
			sprintf('Spätes Tor von %s! In diesem Wettbewerb kann genau dieser Treffer jetzt alles entscheiden.', $scorer->name),
		);
		$txt = $texts[SimulationHelper::getMagicNumber(0, count($texts) - 1)];
		if (class_exists('CompetitionContextService')) {
			$ctx = CompetitionContextService::contextFromSimulationMatch($match);
			$candidateIds = CompetitionContextService::selectMessageIdsWithFallback(
				$this->_textRowsByAction['Tor'],
				$ctx['competition_type'],
				$ctx['phase']
			);
		} else {
			$candidateIds = array();
			foreach ($this->_textRowsByAction['Tor'] as $row) {
				$candidateIds[] = (int) $row['id'];
			}
		}
		if (!count($candidateIds)) {
			return;
		}
		$messageId = $candidateIds[SimulationHelper::getMagicNumber(0, count($candidateIds) - 1)];
		$columns = array();
		$columns['match_id'] = $match->id;
		$columns['minute'] = $match->minute;
		$columns['message_id'] = $messageId;
		$columns['playernames'] = implode(';', array($scorer->name, $goaly->name));
		$columns['goals'] = $match->homeTeam->getGoals() . ':' . $match->guestTeam->getGoals();
		$columns['active_home'] = ($scorer->team->id == $match->homeTeam->id);
		$columns['custom_text'] = $txt;
		$this->_db->queryInsert($columns, 'youth_matchreport');
	}

	/**
	 * Explains an actually quiet match phase without inventing a football action.
	 */
	public function onQuietPhase(SimulationMatch $match, SimulationTeam $team, $reason) {
		$this->onMatchPhase($match, $team, 'Spielphase_ruhig', 'quiet', $reason);
	}

	/**
	 * Explains a measured match-flow phase without inventing a football action.
	 */
	public function onMatchPhase(SimulationMatch $match, SimulationTeam $team, $category, $phase, $reason) {
		$category = trim((string) $category);
		if ($category === '') {
			return;
		}
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::MATCH_PHASE,
				$team,
				array('actor' => null),
				(string) $phase,
				array('flow_phase' => (string) $phase, 'quiet_reason' => (string) $reason),
				false,
				false
			);
		}
		$this->_emitReport(
			$match,
			array($category => 100),
			$category,
			array('', '', '', ''),
			(int) $team->id === (int) $match->homeTeam->id,
			null
		);
	}

	/**
	 * @see ISimulationObserver::onAmbientMinuteChurn()
	 */
	public function onAmbientMinuteChurn(SimulationMatch $match, $eventCode, array $ctx = array()) {
		if ((string) $eventCode === 'tactical_observation') {
			$category = trim((string) ($ctx['category'] ?? ''));
			$team = isset($ctx['team']) && $ctx['team'] instanceof SimulationTeam ? $ctx['team'] : null;
			if ($category === '' || !($team instanceof SimulationTeam)) return;
			$this->_emitReport(
				$match,
				array($category => 100),
				$category,
				array('', '', '', ''),
				(int) $team->id === (int) $match->homeTeam->id,
				null
			);
			return;
		}
		if ((string) $eventCode === 'scene_event') {
			$category = trim((string) ($ctx['category'] ?? ''));
			$actor = isset($ctx['actor']) && $ctx['actor'] instanceof SimulationPlayer ? $ctx['actor'] : null;
			$receiver = isset($ctx['receiver']) && $ctx['receiver'] instanceof SimulationPlayer ? $ctx['receiver'] : null;
			$opponent = isset($ctx['opponent']) && $ctx['opponent'] instanceof SimulationPlayer ? $ctx['opponent'] : null;
			if ($category === '' || !($actor instanceof SimulationPlayer)) return;
			$visibility = 6;
			if (strpos($category, 'Spielaufbau_') === 0) $visibility = 24;
			elseif (strpos($category, 'Ballbesitz_') === 0) $visibility = 18;
			elseif (strpos($category, 'Dribbling_1gegen1_') === 0) $visibility = 12;
			elseif (strpos($category, 'Torwart_1gegen1_') === 0) $visibility = 100;
			elseif (strpos($category, 'ZweiterBall_') === 0) $visibility = 30;
			elseif (strpos($category, 'Pressing_') === 0 || strpos($category, 'Defensive_') === 0) $visibility = 10;
			elseif (strpos($category, 'Angriff_') === 0 || strpos($category, 'Konter_') === 0) $visibility = 14;
			elseif (in_array($category, array(
				'Parade_zur_Ecke', 'Schussblock_zur_Ecke', 'Flankenblock_zur_Ecke',
				'Sprintduell_Notklaerung_Ecke', 'Freistoss_Mauer_Ecke', 'Abfaelschung_zur_Ecke',
			), true)) $visibility = 100;
			elseif ($category === 'Vorteil_weitergespielt') $visibility = 100;
			$lastMinute = (int) ($match->tickerAmbientLastMinute[$category] ?? -20);
			if ((int) $match->minute - $lastMinute < 5
					|| SimulationHelper::getMagicNumber(1, 100) > $visibility) return;
			$match->tickerAmbientLastMinute[$category] = (int) $match->minute;
			$this->_emitReport($match, array($category => 100), $category,
				array($actor->name, $receiver instanceof SimulationPlayer ? $receiver->name : '',
					$opponent instanceof SimulationPlayer ? $opponent->name : ''),
				(int) $actor->team->id === (int) $match->homeTeam->id, $actor);
			return;
		}
		if ((string) $eventCode !== 'pressing_interception') {
			return;
		}
		$winner = isset($ctx['player']) && $ctx['player'] instanceof SimulationPlayer ? $ctx['player'] : null;
		$loser = isset($ctx['loser']) && $ctx['loser'] instanceof SimulationPlayer ? $ctx['loser'] : null;
		if (!($winner instanceof SimulationPlayer) || !($loser instanceof SimulationPlayer)) {
			return;
		}
		$this->_emitReport(
			$match,
			array('pressing_interception' => 100),
			'pressing_interception',
			array($winner->name, $loser->name),
			$winner->team->id == $match->homeTeam->id,
			$winner
		);
		$this->_emitReport(
			$match,
			array('Angriff_Ballgewinn_Eingeleitet' => 100),
			'Angriff_Ballgewinn_Eingeleitet',
			array($winner->name, $loser->name),
			$winner->team->id == $match->homeTeam->id,
			$winner
		);
	}

	/**
	 * @see ISimulationObserver::onTacticalChange()
	 */
	public function onTacticalChange(SimulationMatch $match, SimulationTeam $team) {
		if (!$this->_countIdsForMatch('Taktikaenderung', $match)) {
			return;
		}
		$this->_emitReport($match, array('Taktikaenderung' => 100), 'Taktikaenderung',
			array(), ($team->id == $match->homeTeam->id), null);
	}

}
