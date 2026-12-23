<?php
require_once __DIR__.'/MatchEventContextCodec.class.php';

/**
 * Liveticker-Anzeige: Icon-Klasse und Flags für Templates (match-details, youth_match).
 * Mappt erweiterte spiel_text.aktion-Schlüssel auf dieselben Websoccer-Icons wie die Basistypen.
 */
class MatchTickerViewHelper {
	/** Read-only public projection. Full scene/audit graphs remain in the DB and
	 * are still read by simulation resume; they are not needed by the live UI. */
	public static function presentationContext($raw) {
        try {$context = MatchEventContextCodec::decode($raw);}catch(Throwable $e){return array();}
		if (!is_array($context)) return array();
		unset($context['blueprint_scene'], $context['scene_context']);
		unset($context['decision_checkpoint']);
		unset($context['control_checkpoint'],$context['control_interval'],$context['completed_action_receipts'],$context['physical_action_checkpoint']);
		unset($context['editorial_checkpoint'],$context['spatial_scene'],$context['ball_transitions'],$context['ball_transition_audit'],$context['flags']['match_editorial_context'],$context['flags']['match_editorial']);
		if (!empty($context['ticker_v2']) && is_array($context['ticker_v2'])) {
			$v = $context['ticker_v2'];
			unset($v['scene_context']['flags']['match_editorial_context'],$v['scene_context']['flags']['match_editorial']);
			$context['ticker_v2'] = array(
				'event_type' => $v['event_type'] ?? '',
				'event_subtype' => $v['event_subtype'] ?? '',
				'commentary_source' => $v['commentary_source'] ?? '',
				'commentary_contract' => $v['commentary_contract'] ?? '',
				'scene_context' => array('flags' => $v['scene_context']['flags'] ?? array())
			);
		}
		return $context;
	}

	private static $_customIconMap = null;

	public static function isPenaltyShootoutType($messageType) {
		return preg_match('/^Elfmeterschiessen_(Treffer|Verschossen)$/u', trim((string) $messageType)) === 1;
	}

	/**
	 * Liveticker-Zeilen, die kein eigenständiges Tor sind (Flavor, Schüsse, verpasste Standards).
	 *
	 * @param string $messageType
	 * @return bool
	 */
	public static function isNonGoalTickerType($messageType) {
		$t = trim((string) $messageType);
		if ($t === '') {
			return true;
		}
		if (self::isPenaltyShootoutType($t)) {
			return true;
		}
		if (preg_match('/^Torschuss_/', $t)) {
			return true;
		}
		if (preg_match('/^Torwart bei /', $t)) {
			return true;
		}
		$denyExact = array(
			'Schlusspfiff nach Entscheidungstor',
			'Torwart bei Standard vorne',
		);
		foreach ($denyExact as $deny) {
			if ($t === $deny) {
				return true;
			}
		}
		if (stripos($t, 'Schlusspfiff nach Entscheidungstor') !== false) {
			return true;
		}
		if (preg_match('/(kein_Tor|kein_Treffer|verschossen|daneben)/iu', $t)) {
			return true;
		}
		return false;
	}

	/**
	 * Goal-like action keys beyond the classic Tor_/Tor_mit_vorlage_*.
	 * Important: do NOT treat Torschuss_* as goal events.
	 */
	private static function isGoalLikeType($messageType) {
		$t = trim((string) $messageType);
		if ($t === '' || self::isNonGoalTickerType($t)) {
			return false;
		}
		if ($t === 'Tor_Eigentor') {
			return true;
		}
		if ($t === 'Ecke_Tor') {
			return true;
		}
		// Diese Kategorien werden nur dann erzeugt, wenn der Simulator den
		// Spielstand wirklich erhöht. Sie sind keine nachträglichen Kommentare.
		if ($t === 'Spätes Entscheidungstor' || $t === 'Gegentor bei Torwartstandard vorne') {
			return true;
		}
		if (preg_match('/^Tor_mit_vorlage(?:_|$)/', $t)) {
			return true;
		}
		if (preg_match('/^Tor(?:_|$)/', $t)) {
			return true;
		}
		// Neue DB-Kategorien mit Leerzeichen (z. B. „Tor Hammerhart“, „Tor nach Ecke“).
		if (preg_match('/^Tor[\s_]/u', $t)) {
			return true;
		}
		if (preg_match('/^Torwarttor\b/u', $t)) {
			return true;
		}
		if (preg_match('/^Tor nach\b/u', $t)) {
			return true;
		}
		if (preg_match('/^Angriff_Tor_/', $t)) {
			return true;
		}
		if (preg_match('/^Elfmeter[\s_]/u', $t) && !preg_match('/(verschossen|kein|daneben)/iu', $t)) {
			return true;
		}
		if (preg_match('/^Freistoss[\s_]/u', $t) && preg_match('/(treffer|tor)/iu', $t)) {
			return true;
		}
		return false;
	}

	/**
	 * Breitere Erkennung für fehlende Torschützen in der Übersicht (nur Fallback).
	 *
	 * @param string $messageType
	 * @return bool
	 */
	public static function isGoalEventTypeRelaxed($messageType) {
		$t = trim((string) $messageType);
		if ($t === '' || self::isNonGoalTickerType($t)) {
			return false;
		}
		if (self::isGoalEventType($t)) {
			return false;
		}
		if (preg_match('/^(?:tor(?:$|[\s_-])|elfmeter(?:$|[\s_-])|freistoss(?:$|[\s_-])|torwarttor\b)/iu', $t)
			&& !preg_match('/(daneben|verschossen|kein|torschuss)/iu', $t)) {
			return true;
		}
		return false;
	}

	/**
	 * True if this spiel_text / matchreport action is an actual goal (scorer list, running score).
	 * Matches goal icons from getIconCssClass, including legacy keys like "Tor nach Vorlage Freistoß".
	 *
	 * @param string $messageType
	 * @return bool
	 */
	public static function isGoalEventType($messageType) {
		$t = trim((string) $messageType);
		if ($t === '' || self::isPenaltyShootoutType($t) || self::isNonGoalTickerType($t)) {
			return false;
		}
		if ($t === 'ymreport_goal' || $t === 'ymreport_penalty_success') {
			return true;
		}
		if (preg_match('/^Elfmeter_erfolg/', $t)) {
			return true;
		}
		if (preg_match('/^Freistoss_treffer/', $t)) {
			return true;
		}
		return self::isGoalLikeType($t);
	}

	/**
	 * CSS-Klasse für websoccericon-* (ohne Präfix), leer = kein Icon.
	 *
	 * @param string $messageType Wert aus spiel_text.aktion / matchreport
	 * @return string z. B. "websoccericon-goal"
	 */
	public static function getIconCssClass($messageType) {
		$t = (string) $messageType;

		if ($t === 'Elfmeterschiessen_Treffer') {
			return 'websoccericon-goal';
		}
		if ($t === 'Elfmeterschiessen_Verschossen') {
			return 'websoccericon-attempt';
		}
		if ($t === 'ymreport_goal' || $t === 'ymreport_penalty_success') {
			return 'websoccericon-goal';
		}
		if ($t === 'ymreport_card_yellow') {
			return 'websoccericon-yellowcard';
		}
		if ($t === 'ymreport_card_yellowred' || $t === 'ymreport_card_red') {
			return 'websoccericon-redcard';
		}
		if ($t === 'ymreport_substitution') {
			return 'websoccericon-substitution';
		}
		if ($t === 'ymreport_injury') {
			return 'websoccericon-injury';
		}

		if ($t === 'Ecke_Tor') {
			return 'websoccericon-goal';
		}
		if (preg_match('/^Ecke(?:_|$)/', $t)) {
			return 'websoccericon-corner';
		}

		if ($t === 'Tor_Eigentor') {
			return 'websoccericon-owngoal';
		}

		if ($t === 'Karte_rot' || strpos($t, 'Karte_rot') === 0 || strpos($t, 'Karte_gelb_rot') === 0) {
			return 'websoccericon-redcard';
		}
		if (strpos($t, 'Karte_gelb') === 0) {
			return 'websoccericon-yellowcard';
		}

		if (self::isGoalEventType($t)) {
			return 'websoccericon-goal';
		}

		if (preg_match('/^Elfmeter_/', $t)) {
			return 'websoccericon-penalty';
		}

		if (class_exists('MatchTickerVariantService') && MatchTickerVariantService::isVideoAssistantReviewKey($t)) {
			return 'websoccericon-attempt';
		}

		if ($t === 'Auswechslung') {
			return 'websoccericon-substitution';
		}
		if (strpos($t, 'Verletzung') === 0) {
			return 'websoccericon-injury';
		}
		if ($t === 'Behandlungspause' || strpos($t, 'Behandlung_') === 0) {
			return 'websoccericon-injury';
		}
		if (strpos($t, 'Torwart_Verletzung') === 0
				|| strpos($t, 'Torwart_Zusammenprall_') === 0
				|| strpos($t, 'Torwart_Kollision_') === 0
				|| strpos($t, 'Torwart_ohne_Kontakt_') === 0
				|| in_array($t, array(
					'Sprintduell_Muskelproblem',
					'Sprintduell_Umgeknickt',
					'Sprintduell_nach_Kontakt',
					'Sprintduell_Sturz',
					'Sprintduell_Beschwerden_Entwarnung',
				), true)) {
			return 'websoccericon-injury';
		}
		if ($t === 'Taktikaenderung') {
			return 'websoccericon-tacticschange';
		}
		if (strpos($t, 'Abseits') === 0 || $t === 'Foul_ohne_Karte') {
			return '';
		}

		if (preg_match('/^Elfmeter_verschossen/', $t)) {
			return 'websoccericon-penalty';
		}
		if (preg_match('/^Freistoss_daneben/', $t)) {
			return 'websoccericon-penalty';
		}
		if (strpos($t, 'Freistoss_') === 0) {
			return 'websoccericon-penalty';
		}

		if (preg_match('/^Torschuss_daneben/', $t)) {
			return 'websoccericon-shoot';
		}
		if (preg_match('/^Torschuss_auf_Tor/', $t)) {
			return 'websoccericon-attempt';
		}
		if (strpos($t, 'Torschuss_') === 0) {
			return 'websoccericon-shoot';
		}

		if (strpos($t, 'Pass_daneben') === 0 || strpos($t, 'Pass_') === 0 || strpos($t, 'Seitenwechsel') === 0) {
			return '';
		}
		if (strpos($t, 'Zweikampf') === 0 || strpos($t, 'Duell_vor') === 0 || $t === 'pressing_interception') {
			return '';
		}

		return '';
	}

	private static function _firstPlayerNameFromRow(array $row) {
		$pn = '';
		if (isset($row['playerNames'])) {
			$pn = (string) $row['playerNames'];
		} elseif (isset($row['playernames'])) {
			$pn = (string) $row['playernames'];
		}
		if ($pn === '') {
			return '';
		}
		$parts = explode(';', $pn);
		foreach ($parts as $part) {
			$part = trim(strip_tags((string) $part));
			if ($part !== '') {
				return $part;
			}
		}
		return '';
	}

	private static function _secondPlayerNameFromRow(array $row) {
		$pn = '';
		if (isset($row['playerNames'])) {
			$pn = (string) $row['playerNames'];
		} elseif (isset($row['playernames'])) {
			$pn = (string) $row['playernames'];
		}
		if ($pn === '') {
			return '';
		}
		$parts = explode(';', $pn);
		$seen = 0;
		foreach ($parts as $part) {
			$part = trim(strip_tags((string) $part));
			if ($part === '') {
				continue;
			}
			$seen++;
			if ($seen === 2) {
				return $part;
			}
		}
		return '';
	}

	private static function _forceNoGenericIcon($type) {
		$t = (string) $type;
		return (strpos($t, 'Pass_daneben') === 0
			|| strpos($t, 'Pass_') === 0
			|| strpos($t, 'Seitenwechsel') === 0
			|| strpos($t, 'Zweikampf') === 0
			|| strpos($t, 'Duell_vor') === 0
			|| $t === 'pressing_interception');
	}

	private static function _usesBuiltInIcon($type) {
		return self::getIconCssClass($type) !== '';
	}

	private static function _normalizeLegacyRawMessage($message, $type, array $row) {
		$msg = trim((string) $message);
		if ($msg === '') {
			return $msg;
		}

		$msg = preg_replace_callback('/Duell vor dem Abschluss:\s*([^\.]+)\./u', function($m) use ($type, $row) {
			$names = preg_split('/\s+und\s+/u', trim($m[1]));
			$sp1 = isset($names[0]) ? trim($names[0]) : self::_firstPlayerNameFromRow($row);
			$sp2 = isset($names[1]) ? trim($names[1]) : self::_secondPlayerNameFromRow($row);
			if ($sp1 === '') {
				$sp1 = self::_firstPlayerNameFromRow($row);
			}
			if ($sp2 === '') {
				$sp2 = self::_secondPlayerNameFromRow($row);
			}
			if (stripos((string) $type, 'verloren') !== false && $sp2 !== '') {
				return $sp2 . ' stellt ' . $sp1 . ' kurz vor dem Abschluss.';
			}
			if ($sp2 !== '') {
				return $sp1 . ' setzt sich kurz vor dem Abschluss gegen ' . $sp2 . ' durch.';
			}
			return $sp1 . ' kommt kurz vor dem Abschluss in die entscheidende Szene.';
		}, $msg);

		$msg = preg_replace_callback('/Seitenwechsel durch\s+([^\.]+)\./u', function($m) {
			$name = trim($m[1]);
			return $name . ' verlagert das Spiel auf die andere Seite.';
		}, $msg);

		$msg = preg_replace('/\bDuell vor dem Abschluss:\s*/u', '', $msg);
		$msg = preg_replace('/\bSeitenwechsel durch\s+/u', 'Spielverlagerung durch ', $msg);

		$msg = preg_replace_callback('/Torschuss von\s+([^,\.]+),\s*([^\.]+)\s+involviert\./u', function($m) {
			$sp1 = trim($m[1]);
			$sp2 = trim($m[2]);
			if ($sp2 !== '') {
				return $sp1 . ' kommt zum Abschluss, ' . $sp2 . ' ist in der Szene noch entscheidend beteiligt.';
			}
			return $sp1 . ' kommt zum Abschluss.';
		}, $msg);

		$msg = preg_replace('/\s{2,}/u', ' ', $msg);
		$msg = trim($msg);

		if ($msg === '' && strpos((string) $type, 'Duell_vor') === 0) {
			$sp1 = self::_firstPlayerNameFromRow($row);
			$sp2 = self::_secondPlayerNameFromRow($row);
			if ($sp1 !== '' && $sp2 !== '') {
				return $sp1 . ' und ' . $sp2 . ' prallen kurz vor dem Abschluss aufeinander.';
			}
		}

		return $msg;
	}

	public static function getCustomIconUrl($messageType, $db = null) {
		$key = trim((string) $messageType);
		if ($key === '' || !class_exists('MatchTickerIconService') || !$db) {
			return '';
		}
		if (self::$_customIconMap === null) {
			self::$_customIconMap = MatchTickerIconService::getOverridesMap($db);
		}
		if (!isset(self::$_customIconMap[$key])) {
			return '';
		}
		$file = trim((string) self::$_customIconMap[$key]);
		if ($file === '__none__') {
			return '__none__';
		}
		return MatchTickerIconService::getPublicIconUrl($file);
	}

	public static function isGoalBold($messageType) {
		return self::isGoalEventType((string) $messageType);
	}

	public static function showGoalSubtitle($messageType) {
		$t = (string) $messageType;
		if (self::isElfmeterActionType($t)) {
			return false;
		}
		return self::isGoalEventType($t);
	}

	public static function showPenaltySubtitle($messageType) {
		return (bool) preg_match('/^Elfmeter_/', (string) $messageType);
	}

	public static function showScoreRow($messageType) {
		return self::isGoalEventType((string) $messageType);
	}

	public static function isElfmeterActionType($messageType) {
		return (bool) preg_match('/^Elfmeter_/', (string) $messageType);
	}

	/**
	 * Scorer name from raw matchreport.playernames + spiel_text.aktion semantics.
	 *
	 * Most legacy goal rows store playernames as scorer;assist/goalie;...
	 * New combination goal rows intentionally store originator;creator;scorer;goalkeeper
	 * so text templates can mention the complete move. Display/stat consumers must not
	 * treat the first name as scorer for these rows.
	 *
	 * @param string $messageType
	 * @param string $playerNamesRaw semicolon-separated from DB
	 * @return string
	 */
	public static function extractScorerPlayerName($messageType, $playerNamesRaw, $messageText = '') {
		$type = trim((string) $messageType);
		$raw = trim((string) $playerNamesRaw);
		if ($raw === '') {
			return '';
		}
		$parts = array_map('trim', explode(';', $raw));

		if (strpos($type, 'Tor_Eigentor') === 0) {
			return (string) ($parts[0] ?? '');
		}

		if (strpos($type, 'Angriff_Tor_Kombination') === 0) {
			return (string) ($parts[2] ?? $parts[0] ?? '');
		}
		return (string) ($parts[0] ?? '');
	}

	private static function inferScorerFromTickerText($messageText, array $players) {
		$text = trim(strip_tags((string) $messageText));
		if ($text === '') {
			return '';
		}
		$scores = array();
		foreach ($players as $idx => $name) {
			$name = trim((string) $name);
			if ($name === '') {
				continue;
			}
			$scores[$idx] = self::scoreScorerCandidateInText($text, $name, $idx);
		}
		if (!count($scores)) {
			return '';
		}
		arsort($scores);
		$bestIdx = (int) key($scores);
		$best = (int) current($scores);
		$second = 0;
		foreach ($scores as $idx => $score) {
			if ((int) $idx !== $bestIdx) {
				$second = (int) $score;
				break;
			}
		}
		return ($best >= 8 && $best >= $second + 3 && isset($players[$bestIdx]))
			? trim((string) $players[$bestIdx])
			: '';
	}

	private static function scoreScorerCandidateInText($text, $name, $idx) {
		$score = 0;
		$candidates = array((string) $name, '{sp' . ((int) $idx + 1) . '}');
		$quotedName = preg_quote((string) $name, '/');
		$parts = preg_split('/\s+/u', trim((string) $name));
		if (is_array($parts) && count($parts) > 1) {
			$last = trim((string) end($parts));
			if ($last !== '') {
				$candidates[] = $last;
			}
		}
		foreach (array_unique($candidates) as $needle) {
			$needle = trim((string) $needle);
			if ($needle === '') {
				continue;
			}
			$pattern = ($needle === '{sp' . ((int) $idx + 1) . '}')
				? '/' . preg_quote($needle, '/') . '/u'
				: '/(?<![\p{L}\p{N}])' . preg_quote($needle, '/') . '(?![\p{L}\p{N}])/iu';
			if (!preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
				continue;
			}
			foreach ($matches[0] as $m) {
				$pos = (int) $m[1];
				$before = substr($text, max(0, $pos - 90), 90);
				$after = substr($text, $pos + strlen((string) $m[0]), 120);
				$window = $before . (string) $m[0] . $after;
				if (preg_match('/\b(trifft|erzielt|vollendet|schlie(?:ß|ss)t|schiebt|netzt|markiert|macht|köpft|koepft|hämmert|haemmert|versenkt|bezwingt|überwindet|ueberwindet|verwertet|drückt|drueckt)\b/iu', $after)) {
					$score += 12;
				}
				if (preg_match('/\b(Abschluss|Tor|Treffer)\b/iu', $after) && !preg_match('/\b(Vorlage|Pass|Zuspiel|Flanke|Hereingabe)\b/iu', $after)) {
					$score += 6;
				}
				if (preg_match('/\b(Pass|Zuspiel|Flanke|Hereingabe)\s+(?:auf|zu)\s*$/iu', $before)) {
					$score += 8;
				}
				if (preg_match('/\b(Vorlage|Assist)\s*:\s*$/iu', $before)) {
					$score -= 20;
				}
				if (preg_match('/\b(spielt|leitet|beginnt|übernimmt|uebernimmt|bereitet|flankt|passt|bedient)\b/iu', $after)
						&& preg_match('/\b(Pass|Zuspiel|Vorbereitung|Vorlage|Flanke|Hereingabe)\b/iu', $after)) {
					$score -= 8;
				}
				if (preg_match('/\b(dank|nach|auf)\b/iu', $before) && preg_match('/\b(Pass|Zuspiel|Vorlage|Flanke|Hereingabe)\b/iu', $before)) {
					$score -= 4;
				}
				if (preg_match('/\b(Tor|Treffer)\b/iu', $window)) {
					$score += 2;
				}
			}
		}
		return $score;
	}

	/**
	 * Assist name from raw matchreport.playernames + spiel_text.aktion semantics.
	 * (Tor_mit_vorlage* = scorer;assist;TW — Freistoss_treffer with 3 slots = scorer;assist;TW —
	 * Tor nach Vorlage … = scorer;Vorbereiter.)
	 *
	 * @param string $messageType
	 * @param string $playerNamesRaw semicolon-separated from DB
	 * @return string
	 */
	public static function extractAssistPlayerName($messageType, $playerNamesRaw) {
		$type = trim((string) $messageType);
		$raw = trim((string) $playerNamesRaw);
		if ($type === '' || $raw === '') {
			return '';
		}
		// Bei Elfmetern ist Slot 2 immer der gegnerische Torwart, niemals ein
		// Vorlagengeber. Gleiches gilt für Eigentore und direkte Standards.
		if (self::isElfmeterActionType($type)
				|| self::isPenaltyShootoutType($type)
				|| $type === 'Tor_Eigentor'
				|| (strpos($type, 'Freistoss_') === 0 && strpos($type, 'Vorlage') === false)) {
			return '';
		}
		$parts = array_map('trim', explode(';', $raw));
		$n = count($parts);
		$scorer = self::extractScorerPlayerName($type, $raw);

		if (strpos($type, 'Angriff_Tor_Kombination') === 0) {
			if ($n >= 3 && isset($parts[1]) && $parts[1] !== '' && $parts[1] !== $scorer) {
				return (string) $parts[1];
			}
			return '';
		}

		if (preg_match('/^Tor_mit_vorlage(?:_|$)/', $type)) {
			if ($n >= 2 && isset($parts[1]) && $parts[1] !== '' && $parts[1] !== $scorer) {
				return (string) $parts[1];
			}
			return '';
		}

		if (preg_match('/^Tor(?:_|$)/', $type) || preg_match('/^Tor[\s_]/u', $type)) {
			if ($n >= 3 && isset($parts[1], $parts[2]) && $parts[1] !== '' && $parts[1] !== $scorer && $parts[1] !== $parts[2]) {
				return (string) $parts[1];
			}
			// With only two stored names the second slot is the goalkeeper, not
			// an assist. Real assists either have an explicit role in event_context
			// or the legacy scorer;assist;goalkeeper layout above.
			return '';
		}

		// Weitere Tor-Varianten (z. B. Tor_Kopfball) mit gespeichertem scorer;assist;goalie
		if (self::isGoalEventType($type) && $n >= 3 && isset($parts[1], $parts[2])
			&& $parts[1] !== '' && $parts[1] !== $scorer && $parts[1] !== $parts[2]) {
			return (string) $parts[1];
		}

		if (strpos($type, 'Freistoss_treffer') === 0) {
			if ($n >= 3 && isset($parts[1]) && $parts[1] !== '' && $parts[1] !== $scorer) {
				return (string) $parts[1];
			}
			return '';
		}

		if (strpos($type, 'Tor nach') === 0 && strpos($type, 'Vorlage') !== false) {
			if ($n >= 2 && isset($parts[1]) && $parts[1] !== '' && $parts[1] !== $scorer) {
				return (string) $parts[1];
			}
			return '';
		}

		return '';
	}

	/**
	 * Ergänzt eine Report-Zeile um ticker_* Keys für Twig.
	 *
	 * @param array $row
	 */
	public static function applyViewMetadata(array &$row, $db = null) {
		$type = isset($row['type']) ? (string) $row['type'] : '';
		$structured=json_decode((string)($row['event_context']??''),true);
		$isV2=!empty($structured['ticker_v2']);
		if($isV2){$type=LiveMatchPresentationService::presentationType(array('event_context'=>$row['event_context']));$row['type']=$type;}
		if (isset($row['message']) && !$isV2) {
			$row['message'] = self::_normalizeLegacyRawMessage($row['message'], $type, $row);
		}
		$builtInIcon = self::getIconCssClass($type);
		$customIconUrl = (self::_forceNoGenericIcon($type) || self::_usesBuiltInIcon($type)) ? '' : self::getCustomIconUrl($type, $db);
		$row['ticker_icon_url'] = $customIconUrl;
		$row['ticker_icon'] = ($customIconUrl === '__none__') ? '' : $builtInIcon;
		if ($row['ticker_icon_url'] === '__none__') {
			$row['ticker_icon_url'] = '';
		}
		$row['ticker_bold_message'] = self::isGoalBold($type);
		$row['ticker_show_goal_subtitle'] = self::showGoalSubtitle($type);
		$row['ticker_show_penalty_subtitle'] = self::showPenaltySubtitle($type);
		$row['ticker_show_score_row'] = self::showScoreRow($type);
		$row['ticker_is_elfmeter_type'] = self::isElfmeterActionType($type);
		$row['ticker_is_shootout_type'] = self::isPenaltyShootoutType($type);
		$pn = '';
		if (isset($row['playerNames'])) {
			$pn = (string) $row['playerNames'];
		} elseif (isset($row['playernames'])) {
			$pn = (string) $row['playernames'];
		}
		$row['ticker_assist_name'] = '';
		$isOwnGoal=!empty($structured['flags']['own_goal']) || ($structured['flags']['goal_flavor']??'')==='own_goal' || ($structured['flags']['finish_type']??'')==='own_goal';
		if (self::isGoalEventType($type) && strpos($type, 'Tor_Eigentor') !== 0 && !$isOwnGoal) {
			// Structured match events are authoritative for player roles. The
			// second legacy player slot is often the opposing goalkeeper; treating
			// every two-name goal row as scorer+assist credited goalkeepers with
			// assists for goals they had conceded.
			$context = json_decode((string) ($row['event_context'] ?? ''), true);
			if (is_array($context) && isset($context['roles']) && is_array($context['roles'])) {
				$assist = $context['roles']['assist'] ?? $context['roles']['creator'] ?? null;
				$scorer=$context['roles']['scorer']??$context['roles']['shooter']??array();
				if (is_array($assist) && !empty($assist['id']) && (int)$assist['id']!==(int)($scorer['id']??0)
					&& (int)($assist['team_id']??0)===(int)($context['team_id']??0)) {
					$row['ticker_assist_name'] = trim((string) ($assist['name'] ?? ''));
				}
			} else {
				$row['ticker_assist_name'] = self::extractAssistPlayerName($type, $pn);
			}
		}
	}
}
