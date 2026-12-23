<?php

/**
 * Turns player attributes into visible commentary hints.
 *
 * The match engine already uses attributes for probabilities. This layer makes
 * the same qualities readable without exposing raw numbers to the user.
 */
class MatchAttributeCommentaryService {

	public static function buildAttributeText(SimulationMatch $match, $actionType, $focusPlayer = null) {
		if (!$focusPlayer || !isset($focusPlayer->id)) {
			return '';
		}
		$actionType = (string) $actionType;
		$profile = self::_profileForAction($match, $actionType, $focusPlayer);
		if (!$profile || empty($profile['key'])) {
			return '';
		}

		$key = (string) $profile['key'];
		$value = (int) $profile['value'];
		$positive = !empty($profile['positive']);
		$importance = self::_importance($match, $actionType);

		if ($value >= 76 && !$positive && $importance < 50 && SimulationHelper::getMagicNumber(1, 100) > 35) {
			return '';
		}
		if ($value > 38 && $value < 76 && $importance < 60 && SimulationHelper::getMagicNumber(1, 100) > 12) {
			return '';
		}
		if ($value <= 38 && $positive && $importance < 50 && SimulationHelper::getMagicNumber(1, 100) > 35) {
			return '';
		}

		if ($value >= 78) {
			return self::_highText($key, $match, $focusPlayer);
		}
		if ($value <= 38) {
			return self::_lowText($key, $match, $focusPlayer);
		}
		if ((int) $match->minute >= 72) {
			$stamina = self::_attr($focusPlayer, array('ausdauer', 'laufstaerke'), (int) $focusPlayer->strengthStamina);
			if ($stamina >= 78) {
				return 'Auch in dieser Phase hat {sp1} noch genug Körner, um weiter nachzusetzen.';
			}
			if ($stamina <= 38) {
				return '{sp1} wirkt jetzt sichtbar müde, die Beine werden schwer.';
			}
		}
		return '';
	}

	private static function _profileForAction(SimulationMatch $match, $actionType, SimulationPlayer $player) {
		$type = (string) $actionType;
		$positive = self::_isPositiveAction($type);

		if (self::_isGoalkeeperAction($type, $player)) {
			if (strpos($type, 'Parade') !== false || strpos($type, 'Torschuss') !== false) {
				return array('key' => 'reflexe', 'value' => self::_attr($player, array('reflexe'), (int) $player->strength), 'positive' => true);
			}
			return array('key' => 'fangtechnik', 'value' => self::_attr($player, array('fangtechnik', 'strafraumbeherrschung'), (int) $player->strength), 'positive' => true);
		}

		if (strpos($type, 'Pass') !== false || strpos($type, 'Seitenwechsel') !== false || strpos($type, 'implied_pass') !== false) {
			$pass = self::_attr($player, array('passspiel', 'passspiel_kurz', 'passspiel_lang', 'passspiel_sicher', 'steilpaesse'), (int) $player->strengthTech);
			$vision = self::_attr($player, array('uebersicht', 'spielintelligenz', 'kreativitaet'), (int) $player->strengthTech);
			if ($vision >= $pass + 6 || (!$positive && $vision <= $pass - 6)) {
				return array('key' => 'uebersicht', 'value' => $vision, 'positive' => $positive);
			}
			return array('key' => 'passspiel', 'value' => $pass, 'positive' => $positive);
		}

		if (strpos($type, 'Dribbling') !== false || strpos($type, 'dribble') !== false) {
			$dribbling = self::_attr($player, array('dribbling'), (int) $player->strengthTech);
			$technik = self::_attr($player, array('technik', 'ballkontrolle', 'beweglichkeit'), (int) $player->strengthTech);
			if ($technik >= $dribbling + 6) {
				return array('key' => 'technik', 'value' => $technik, 'positive' => $positive);
			}
			return array('key' => 'dribbling', 'value' => $dribbling, 'positive' => $positive);
		}

		if (strpos($type, 'Tor') !== false || strpos($type, 'Torschuss') !== false || strpos($type, 'Abschluss') !== false) {
			$headingContext = !empty($match->tickerCornerGoal) || strpos($type, 'Kopf') !== false || strpos($type, 'Ecke') !== false;
			if ($headingContext) {
				$head = self::_headingStrength($player);
				return array('key' => 'kopfball', 'value' => $head, 'positive' => $positive);
			}
			$finish = self::_attr($player, array('abschluss', 'abschluss_distanz', 'kaltschnaeuzigkeit', 'positionierung'), (int) $player->strengthTech);
			$power = self::_attr($player, array('schusskraft', 'flanken_schuss_distanz'), (int) $player->strength);
			if ($power >= $finish + 8) {
				return array('key' => 'schusskraft', 'value' => $power, 'positive' => $positive);
			}
			return array('key' => 'abschluss', 'value' => $finish, 'positive' => $positive);
		}

		if (strpos($type, 'Zweikampf') !== false || strpos($type, 'Duell') !== false || strpos($type, 'pressing_interception') !== false || strpos($type, 'turnover_error') !== false) {
			$duel = self::_attr($player, array('zweikampf', 'balleroberung', 'tackling'), (int) $player->strength);
			$anticipation = self::_attr($player, array('antizipation', 'stellungsspiel'), (int) $player->strengthTech);
			if ($anticipation >= $duel + 8) {
				return array('key' => 'antizipation', 'value' => $anticipation, 'positive' => $positive);
			}
			return array('key' => 'zweikampf', 'value' => $duel, 'positive' => $positive);
		}

		if ((int) $match->minute >= 72) {
			return array('key' => 'ausdauer', 'value' => self::_attr($player, array('ausdauer', 'laufstaerke'), (int) $player->strengthStamina), 'positive' => true);
		}

		return null;
	}

	private static function _highText($key, SimulationMatch $match, SimulationPlayer $player) {
		switch ((string) $key) {
			case 'passspiel':
				return '{sp1} spielt den Ball mit beeindruckender Präzision in den Lauf des Mitspielers.';
			case 'uebersicht':
				return '{sp1} hebt den Kopf und erkennt den freien Raum einen Moment früher als alle anderen.';
			case 'technik':
				return 'Der erste Kontakt von {sp1} ist technisch stark und bringt ihn sofort in Vorteil.';
			case 'dribbling':
				return '{sp1} nimmt den Ball eng am Fuß mit und zwingt den Gegenspieler zum Rückwärtsgang.';
			case 'abschluss':
				return '{sp1} wirkt in Abschlussnähe eiskalt und trifft die Entscheidung ohne Hektik.';
			case 'schusskraft':
				return '{sp1} bekommt enormen Druck hinter den Ball, der Abschluss hat richtig Wucht.';
			case 'kopfball':
				return '{sp1} steigt höher als die Gegenspieler und bekommt echten Druck hinter den Kopfball.';
			case 'zweikampf':
				return '{sp1} setzt den Körper clever ein und wirkt in diesem direkten Duell sehr stabil.';
			case 'antizipation':
				return '{sp1} ahnt die Situation früh und ist genau im richtigen Moment dazwischen.';
			case 'reflexe':
				return '{sp1} reagiert blitzschnell und macht die Szene dadurch überhaupt erst lösbar.';
			case 'fangtechnik':
				return '{sp1} packt sicher zu und nimmt sofort Tempo aus der Szene.';
			case 'ausdauer':
				return 'Auch in der Schlussphase marschiert {sp1} noch, als hätte das Spiel gerade erst begonnen.';
		}
		return '';
	}

	private static function _lowText($key, SimulationMatch $match, SimulationPlayer $player) {
		switch ((string) $key) {
			case 'passspiel':
				return 'Der Pass von {sp1} ist technisch zu ungenau, dadurch wird die Szene unnötig schwer.';
			case 'uebersicht':
				return '{sp1} sieht die bessere Option zu spät und nimmt seinem Team damit Tempo aus dem Angriff.';
			case 'technik':
				return 'Die Annahme von {sp1} ist unsauber, der Ball springt einen Tick zu weit weg.';
			case 'dribbling':
				return '{sp1} versucht das Dribbling, bleibt aber hängen und verliert den Vorteil.';
			case 'abschluss':
				return 'Da war deutlich mehr drin, {sp1} bekommt den Abschluss nicht sauber genug gesetzt.';
			case 'schusskraft':
				return 'Dem Abschluss von {sp1} fehlt der letzte Druck, der Ball ist zu leicht zu verteidigen.';
			case 'kopfball':
				return '{sp1} kommt zwar an den Ball, bekommt aber kaum Druck hinter den Kopfball.';
			case 'zweikampf':
				return '{sp1} verliert das direkte Duell zu leicht und öffnet damit Raum für den Gegner.';
			case 'antizipation':
				return '{sp1} reagiert einen Tick zu spät und läuft der Szene hinterher.';
			case 'reflexe':
				return '{sp1} sieht den Ball spät und kann nur noch reagieren statt kontrollieren.';
			case 'fangtechnik':
				return 'Der Ball ist nicht sauber festgehalten, die Szene bleibt dadurch heiß.';
			case 'ausdauer':
				return '{sp1} wirkt müde, beim ersten Schritt fehlt inzwischen sichtbar die Frische.';
		}
		return '';
	}

	private static function _attr(SimulationPlayer $player, array $keys, $fallback = 50) {
		foreach ($keys as $key) {
			$key = self::_normalizeKey($key);
			if (isset($player->globalAttributes[$key])) {
				return self::_clamp((int) $player->globalAttributes[$key]);
			}
			$ga = 'ga_' . $key;
			if (isset($player->globalAttributes[$ga])) {
				return self::_clamp((int) $player->globalAttributes[$ga]);
			}
		}
		if (class_exists('PlayerAttributeDefinitionService') && is_array($player->paSlots) && count($player->paSlots)) {
			$defs = PlayerAttributeDefinitionService::getSlotDefinitions($player->mainPosition);
			$normalizedKeys = array();
			foreach ($keys as $candidateKey) {
				$normalizedKeys[] = self::_normalizeKey($candidateKey);
			}
			foreach ($defs as $idx => $def) {
				$key = isset($def['key']) ? self::_normalizeKey($def['key']) : '';
				if (in_array($key, $normalizedKeys, true)) {
					$slotIdx = (int) $idx;
					if (isset($player->paSlots[$slotIdx])) {
						return self::_clamp((int) $player->paSlots[$slotIdx]);
					}
					if (isset($player->paSlots[$slotIdx + 1])) {
						return self::_clamp((int) $player->paSlots[$slotIdx + 1]);
					}
				}
			}
		}
		return self::_clamp((int) $fallback);
	}

	private static function _headingStrength(SimulationPlayer $player) {
		$base = self::_attr($player, array('kopfballspiel'), (int) $player->strength);
		$height = isset($player->heightCm) ? (int) $player->heightCm : 0;
		if ($height >= 185) {
			$base += 8;
		} elseif ($height > 0 && $height < 175) {
			$base -= 6;
		}
		return self::_clamp($base);
	}

	private static function _isGoalkeeperAction($actionType, SimulationPlayer $player) {
		$goalyPosition = defined('PLAYER_POSITION_GOALY') ? PLAYER_POSITION_GOALY : 'T';
		return (isset($player->mainPosition) && (string) $player->mainPosition === 'T')
			|| (isset($player->position) && (string) $player->position === (string) $goalyPosition)
			|| strpos((string) $actionType, 'Torwart') !== false
			|| strpos((string) $actionType, 'Parade') !== false;
	}

	private static function _isPositiveAction($actionType) {
		$type = (string) $actionType;
		if (strpos($type, 'daneben') !== false || strpos($type, 'verloren') !== false || strpos($type, 'Fehler') !== false) {
			return false;
		}
		return true;
	}

	private static function _importance(SimulationMatch $match, $actionType) {
		$type = (string) $actionType;
		$importance = 10;
		if (strpos($type, 'Tor') !== false) $importance += 70;
		if (strpos($type, 'Torschuss') !== false) $importance += 35;
		if (strpos($type, 'Ecke') !== false || strpos($type, 'Freistoss') !== false) $importance += 20;
		if (!empty($match->tickerBigChance)) $importance += 25;
		if ((int) $match->minute >= 75) $importance += 10;
		return max(0, min(100, $importance));
	}

	private static function _normalizeKey($key) {
		$key = strtolower(trim((string) $key));
		$key = str_replace(array('ä','ö','ü','ß','-',' '), array('ae','oe','ue','ss','_','_'), $key);
		return $key;
	}

	private static function _clamp($value) {
		return max(1, min(99, (int) $value));
	}
}

?>
