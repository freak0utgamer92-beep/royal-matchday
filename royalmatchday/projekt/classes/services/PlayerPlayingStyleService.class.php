<?php
/******************************************************
 * Spielerstile: Zuweisung, Validierung, Simulationsmodifikatoren.
 ******************************************************/

class PlayerPlayingStyleService {

	public static function isEnabled() {
		return (int) getConfig('playstyle_enabled') === 1;
	}

	/** Kontext-Tags für Relevanz-Score (0–3+) */
	private static $CONTEXT_TAG_WEIGHT = array(
		'pass_fail' => array('pass' => 1, 'buildup' => 1, 'distribute' => 1, 'safe_pass' => 2, 'technique' => 1),
		'shoot_goal' => array('finishing' => 2, 'close_range' => 1, 'placement' => 1, 'power' => 1, 'header_forward' => 1),
		'shoot_miss' => array('finishing' => 2, 'placement' => 1, 'power' => 1, 'header_forward' => 1),
		'tackle_win' => array('tackle' => 1, 'intercept' => 1, 'destroy' => 1, 'marking' => 1, 'block_attempt' => 1),
		'tackle_lose' => array('tackle' => 1, 'intercept' => 1, 'destroy' => 1, 'marking' => 1, 'position_hold' => 1),
		'fk' => array('fk' => 2, 'standard' => 2, 'cross' => 1, 'placement' => 1),
		'penalty_shoot' => array('penalty' => 2, 'finishing' => 1, 'close_range' => 1),
		'penalty_save' => array('penalty_save' => 3, 'reflex' => 1, 'line' => 1),
		'keeper_save' => array('reflex' => 2, 'line' => 1, 'close_range' => 1, 'one_on_one' => 1),
		'keeper_one_on_one' => array('one_on_one' => 3, 'angle_close' => 2, 'reflex' => 1),
		'corner_delivery' => array('cross' => 2, 'standard' => 2, 'placement' => 1, 'cross_variety' => 1),
		'corner_finish' => array('aerial' => 2, 'header_forward' => 2, 'positioning' => 1),
	);

	/** Styles beeinflussen hier die Wahl einer Aktion, nicht deren Erfolg. */
	private static $BEHAVIOR_TAG_WEIGHT = array(
		'attempt_dribble' => array('dribble' => 2, 'carry' => 2, 'creative' => 1),
		'attempt_take_on' => array('take_on' => 3, 'acceleration' => 1, 'dribble' => 1),
		'attempt_cross' => array('cross' => 2, 'attempt_cross' => 2, 'wing' => 1),
		'attempt_cutback' => array('cutback' => 4, 'byline' => 2),
		'attempt_through_ball' => array('through_ball' => 3, 'creative' => 1),
		'attempt_long_ball' => array('long_ball' => 3, 'distribute' => 1, 'progressive_distribution' => 1),
		'attempt_long_shot' => array('long_shot' => 4, 'power' => 1),
		'deep_run' => array('deep_run' => 3, 'box2box' => 1, 'positioning' => 1),
		'counter_run' => array('counter' => 3, 'speed' => 1, 'carry' => 1),
		'press_attempt' => array('press' => 3, 'duel_seek' => 1),
		'interception_attempt' => array('intercept' => 3, 'space_control' => 2),
		'block_attempt' => array('block_attempt' => 4, 'line_clearance' => 2),
		'sweep_attempt' => array('sweep_attempt' => 4, 'risk_sweep' => 1),
		'claim_cross' => array('claim_cross' => 4, 'cross_claim' => 3, 'command' => 1),
		'safe_pass' => array('safe_pass' => 4, 'balance' => 1, 'buildup' => 1),
		'progressive_pass' => array('through_ball' => 2, 'long_ball' => 2, 'distribute' => 1, 'progressive_distribution' => 2),
		'duel_attempt' => array('duel_seek' => 3, 'tackle' => 1, 'press' => 1),
	);

	private static $RISK_TAG_WEIGHT = array(
		'foul' => array('foul_risk' => 4, 'duel_seek' => 2, 'destroy' => 1),
		'card' => array('foul_risk' => 4, 'duel_seek' => 1),
		'pass_turnover' => array('risk_keeper' => 4, 'creative' => 1, 'carry' => 1),
		'fatigue' => array('press' => 2, 'box2box' => 2, 'wing' => 1),
	);

	/**
	 * Basisgewicht für Kern- und Nebenstile je Slot.
	 * Index 0 = Kernstil, 1 = Nebenstil 1, 2 = Nebenstil 2.
	 *
	 * @var float[]
	 */
	private static $BASE_SLOT_WEIGHTS = array(1.0, 0.6, 0.3);

	/**
	 * Liefert ein Gewicht 0.0–1.0 für einen Stil-Slot (0..2).
	 * Gesamtstärke verändert nicht die Identität eines Stils. Nur sehr junge
	 * Spieler setzen ihre Nebenstile noch etwas seltener ein.
	 *
	 * @param SimulationPlayer $player
	 * @param int $slotIdx 0..2
	 * @return float
	 */
	private static function _styleWeightForPlayer(SimulationPlayer $player, $slotIdx) {
		$slotIdx = (int) $slotIdx;
		if (!isset(self::$BASE_SLOT_WEIGHTS[$slotIdx])) {
			return 0.0;
		}
		$base = (float) self::$BASE_SLOT_WEIGHTS[$slotIdx];

		$age = isset($player->age) ? (int) $player->age : 25;
		// Altersfaktor: unter 18 wirken Nebenstile noch nicht vollständig stabil.
		if ($age < 18) {
			$ageFactor = ($slotIdx === 0) ? 1.0 : 0.65;
		} elseif ($age <= 22) {
			$ageFactor = ($slotIdx === 0) ? 1.0 : 0.9;
		} else {
			$ageFactor = 1.0;
		}

		return max(0.0, min(1.0, $base * $ageFactor));
	}

	/**
	 * Wahrscheinlichkeits-Anpassung in Prozentpunkten (−malus … +bonus) für p(TRUE)*100.
	 */
	public static function probabilityAdjustPercent(SimulationPlayer $player, $context) {
		if (!self::isEnabled() || !is_array($player->playstyleIds) || !count($player->playstyleIds)) {
			return 0;
		}
		// In the attribute model, skills resolve success. Styles still influence actions and risks.
		$keys=PlayerRatingService::weights($player->mainPosition);
		$known=0;
		foreach ($keys as $key=>$_) if (($player->globalAttributes['ga_'.$key]??0)>0) $known++;
		if ($known>=ceil(count($keys)*.75)) return 0;
		$ctx = (string) $context;
		if (!isset(self::$CONTEXT_TAG_WEIGHT[$ctx])) {
			return 0;
		}
		$map = self::$CONTEXT_TAG_WEIGHT[$ctx];

		// Score: gewichtete Relevanz über alle Stile (0..4), Kernstil > Nebenstile.
		$best = 0.0;
		foreach (array_values($player->playstyleIds) as $idx => $sid) {
			if (!strlen((string) $sid)) {
				continue;
			}
			$tags = PlayerPlaystyleCatalog::getTags($sid);
			$sc = 0.0;
			foreach ($tags as $t) {
				if (isset($map[$t])) {
					$sc += $map[$t];
				}
			}
			if ($sc <= 0) {
				continue;
			}
			$weight = self::_styleWeightForPlayer($player, $idx);
			if ($weight <= 0.0) {
				continue;
			}
			$scWeighted = $sc * $weight;
			$best = max($best, min(4.0, $scWeighted));
		}

		$bonusCap = (int) getConfig('playstyle_sim_bonus_cap_pct');
		$malusCap = (int) getConfig('playstyle_sim_malus_cap_pct');
		if ($bonusCap < 1) {
			$bonusCap = 10;
		}
		if ($malusCap < 1) {
			$malusCap = 5;
		}
		if ($best < 1) {
			return 0;
		}
		return (int) round($bonusCap * min(1.0, $best / 3.0));
	}

	/** Prozentpunkte für die Häufigkeit eines passenden Verhaltensversuchs. */
	public static function behaviorAdjustPercent(SimulationPlayer $player, $behavior) {
		if (!self::isEnabled() || !isset(self::$BEHAVIOR_TAG_WEIGHT[(string) $behavior])) {
			return 0;
		}
		$score = self::_weightedStyleScore($player, self::$BEHAVIOR_TAG_WEIGHT[(string) $behavior]);
		if ($score <= 0.0) {
			return 0;
		}
		$cap = (int) getConfig('playstyle_behavior_attempt_cap_pct', '14');
		$cap = $cap > 0 ? min(30, $cap) : 14;
		return (int) round($cap * min(1.0, $score / 4.0));
	}

	/** Prozentpunkte für den echten Preis risikoreicher Spielweisen. */
	public static function riskAdjustPercent(SimulationPlayer $player, $risk) {
		if (!self::isEnabled() || !isset(self::$RISK_TAG_WEIGHT[(string) $risk])) {
			return 0;
		}
		$score = self::_weightedStyleScore($player, self::$RISK_TAG_WEIGHT[(string) $risk]);
		if ($score <= 0.0) {
			return 0;
		}
		$cap = (int) getConfig('playstyle_risk_cap_pct', '8');
		$cap = $cap > 0 ? min(20, $cap) : 8;
		return (int) round($cap * min(1.0, $score / 4.0));
	}

	public static function hasTag(SimulationPlayer $player, $tag) {
		return self::_weightedStyleScore($player, array((string) $tag => 1)) > 0.0;
	}

	private static function _weightedStyleScore(SimulationPlayer $player, array $tagWeights) {
		if (!is_array($player->playstyleIds) || !count($player->playstyleIds)) {
			return 0.0;
		}
		$score = 0.0;
		foreach (array_values($player->playstyleIds) as $idx => $styleId) {
			$local = 0.0;
			foreach (PlayerPlaystyleCatalog::getTags($styleId) as $tag) {
				if (isset($tagWeights[$tag])) {
					$local += (float) $tagWeights[$tag];
				}
			}
			$score += $local * self::_styleWeightForPlayer($player, $idx);
		}
		return min(6.0, $score);
	}

	/**
	 * @param string $positionMain T, IV, …
	 * @param array $ids bis zu 3
	 * @return array bereinigte eindeutige IDs
	 */
	public static function sanitizeAssignments($positionMain, array $ids) {
		$out = array();
		$main = class_exists('PlayerAttributeDefinitionService')
			? PlayerAttributeDefinitionService::normalizeMainPosition($positionMain)
			: (string) $positionMain;
		foreach ($ids as $id) {
			$id = trim((string) $id);
			if (!strlen($id)) {
				continue;
			}
			if (!PlayerPlaystyleCatalog::isValidForPosition($id, $main)) {
				continue;
			}
			if (!in_array($id, $out, true)) {
				$out[] = $id;
			}
			if (count($out) >= 3) {
				break;
			}
		}
		return $out;
	}

	/**
	 * @return array ps_1..3 als string keys für DB (leer = Spalte leer)
	 */
	public static function toDbColumns(array $ids) {
		$ids = array_values(array_slice($ids, 0, 3));
		return array(
			'ps_1' => isset($ids[0]) ? $ids[0] : '',
			'ps_2' => isset($ids[1]) ? $ids[1] : '',
			'ps_3' => isset($ids[2]) ? $ids[2] : '',
		);
	}

	public static function fromDbRow(array $row) {
		$out = array();
		for ($i = 1; $i <= 3; $i++) {
			$k = 'ps_' . $i;
			if (!empty($row[$k])) {
				$out[] = (string) $row[$k];
			}
		}
		return self::sanitizeAssignments(isset($row['position_main']) ? $row['position_main'] : 'ZM', $out);
	}

	/**
	 * 1–3 Stile. Die Anzahl orientiert sich weiter an Entwicklung/Stärke, die
	 * Auswahl aber an den tatsächlichen Positionsattributen des Spielers.
	 */

	public static function generateRandomAssignments($positionMain, $overallStrength, array $profile = array()) {
		return self::profileAssignments($positionMain,$profile,(int)$overallStrength,25,bin2hex(random_bytes(12)));
	}

	/** Existing playstyle tags resolve to canonical skills for both generation and suitability. */
	public static function profileForStyle(string $position, string $style): array {
		$keeper=$position==='T';
		$weights=[];
		foreach (PlayerPlaystyleCatalog::getTags($style) as $tag) {
			$skills=match($tag) {
				'acceleration'=>['antritt','beschleunigung','tempowechsel'],
				'aerial'=>$keeper?['strafraumbeherrschung','sprungkraft','fangtechnik']:['kopfballspiel','sprungkraft','robustheit'],
				'angle_close','one_on_one'=>['eins_gegen_eins','stellungsspiel','reaktionsgeschwindigkeit'],
				'attempt_cross','cross','cross_variety'=>['flankenpraezision','passgenauigkeit','uebersicht'],
				'balance'=>['stellungsspiel','spielintelligenz','konzentration'],
				'block_attempt','clear','line_clearance','cross_clearance'=>['abfangverhalten','defensives_stellungsspiel','kopfballspiel'],
				'box2box'=>['ausdauer','belastbarkeit','defensivlaufwege','offensivlaufwege'],
				'buildup','progressive_distribution'=>$keeper?['abschlaege','ballverteilung','passspiel_lang','entscheidungsverhalten']:['passspiel_kurz','passspiel_lang','uebersicht'],
				'byline','cutback'=>['flankenpraezision','dribbling','antritt','uebersicht'],
				'carry','take_on'=>['dribbling','eins_gegen_eins_offensiv','ballkontrolle','antritt'],
				'claim_cross','cross_claim','command'=>['strafraumbeherrschung','fangtechnik','kommunikation','sprungkraft'],
				'close_range'=>$keeper?['reaktionsgeschwindigkeit','fangtechnik','eins_gegen_eins']:['abschluss','chancenverwertung','kaltschnaeuzigkeit'],
				'combo'=>['passspiel_kurz','ballannahme','passgenauigkeit','entscheidungsverhalten'],
				'counter','deep_run'=>['schnelligkeit','antritt','offensivlaufwege','antizipation'],
				'creative'=>['kreativitaet','uebersicht','technik'],
				'curled','fk','standard'=>['flankenpraezision','abschluss_distanz','technik'],
				'destroy','tackle','duel_seek'=>['tackling','zweikampf','balleroberung','robustheit'],
				'distribute','long_ball'=>$keeper?['abschlaege','ballverteilung','passspiel_lang']:['passspiel_lang','passgenauigkeit','uebersicht'],
				'dribble'=>['dribbling','technik','ballkontrolle','ballannahme'],
				'finishing','shoot'=>['abschluss','chancenverwertung','abschluss_unter_druck','kaltschnaeuzigkeit'],
				'foul_risk','risk_keeper','risk_sweep'=>[], // Risk preferences are not evidence of ability.
				'header_forward'=>['kopfballspiel','sprungkraft','positionierung'],
				'intercept','space_control'=>['abfangverhalten','antizipation','defensives_stellungsspiel'],
				'invert'=>['ballkontrolle','passspiel_kurz','spielintelligenz','entscheidungsverhalten'],
				'line','position_hold','marking'=>$keeper?['stellungsspiel','fangtechnik','konzentration']:['defensives_stellungsspiel','stellungsspiel','konzentration'],
				'long_shot','power'=>['abschluss_distanz','schusskraft','technik','abschluss_unter_druck'],
				'organisation'=>['stellungsspiel','spielintelligenz','entscheidungsverhalten'],
				'pass','safe_pass'=>$keeper?['passspiel_kurz','ballverteilung','passgenauigkeit']:['passspiel_kurz','passgenauigkeit','ballannahme'],
				'penalty_save'=>['elfmeter_halten','reaktionsgeschwindigkeit','konzentration'],
				'physis'=>['robustheit','koerperbalance','belastbarkeit'],
				'placement'=>['passgenauigkeit','flankenpraezision','abschluss_unter_druck'],
				'positioning'=>['positionierung','offensivlaufwege','spielintelligenz'],
				'press'=>['ausdauer','belastbarkeit','antritt','antizipation','balleroberung'],
				'reaction','reflex'=>['reaktionsgeschwindigkeit','fangtechnik','konzentration'],
				'speed'=>['schnelligkeit','antritt','beschleunigung','tempowechsel'],
				'stamina'=>['ausdauer','belastbarkeit','defensivlaufwege'],
				'sweep_attempt'=>['eins_gegen_eins','antizipation','stellungsspiel','entscheidungsverhalten'],
				'through_ball'=>['steilpaesse','uebersicht','spielintelligenz'],
				'wall'=>['robustheit','koerperbalance','ballannahme','ballkontrolle','passspiel_kurz'],
				'wing'=>['flankenpraezision','offensivlaufwege','ausdauer'],
				default=>[],
			};
			foreach ($skills as $index=>$key) {
				if (!$keeper && in_array($key,['fangtechnik','eins_gegen_eins'],true)) continue;
				if (PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($key,$position)) continue;
				$weights[$key]=max($weights[$key]??0,$index<2?3:2);
			}
		}
		// Lower-weight support or weaknesses of the individual style do not change its positional rating weights.
		$adjustments=match($style) {
			'ms_knipser'=>['abschluss'=>5,'chancenverwertung'=>5,'positionierung'=>4,'offensivlaufwege'=>3,'tackling'=>-2,'balleroberung'=>-2],
			'ms_ziel'=>['kopfballspiel'=>5,'sprungkraft'=>5,'robustheit'=>5,'schnelligkeit'=>-3,'beweglichkeit'=>-2],
			'ms_pressing'=>['ausdauer'=>5,'belastbarkeit'=>5,'offensivlaufwege'=>4,'tackling'=>1,'balleroberung'=>2],
			'ms_falsche9'=>['technik'=>5,'uebersicht'=>5,'ballkontrolle'=>5,'kreativitaet'=>5,'kopfballspiel'=>-3,'robustheit'=>-3],
			'zm_techniker'=>['technik'=>5,'ballkontrolle'=>5,'ballannahme'=>4,'kreativitaet'=>4,'beweglichkeit'=>3,'tackling'=>-2,'defensivverhalten'=>-2],
			'zm_kombi'=>['passspiel_kurz'=>5,'ballannahme'=>5,'uebersicht'=>4,'passspiel_lang'=>-1],
			'rs_pressing_fluegel'=>['tackling'=>1,'balleroberung'=>2,'antritt'=>3],
			'tw_mitspielend'=>['abschlaege'=>5,'ballverteilung'=>5,'uebersicht'=>4,'strafraumbeherrschung'=>1],
			'tw_strafraumchef'=>['strafraumbeherrschung'=>5,'kommunikation'=>5,'sprungkraft'=>4,'stellungsspiel'=>3],
			default=>[],
		};
		return array_replace($weights,$adjustments);
	}

	public static function assignmentWeightsForProfile($positionMain, array $profile, $overallStrength = 50): array {
		$main=PlayerRatingService::position($positionMain);
		$attributes=self::namedProfileAttributes($main,$profile);
		if (!$attributes) return [];
		$level=PlayerRatingService::attributeMeanForStrength(max(1,min(100,(int)$overallStrength)));
		$weights=[];
		foreach (PlayerPlaystyleCatalog::getAllowedIds($main) as $id) {
			$skills=array_filter(self::profileForStyle($main,$id),static fn($weight)=>$weight>0);
			$proven=array_intersect_key($skills,$attributes);
			$total=array_sum($proven);
			if (!$total || count($proven)<3 || $total<array_sum($skills)*.6) continue;
			$mean=0.0;$core=0.0;$coreWeight=0;
			foreach ($proven as $skill=>$weight) {
				$value=$attributes[$skill];
				if ($weight>=3) {$core+=$value*$weight;$coreWeight+=$weight;}
				$mean+=$value*$weight;
			}
			$mean/=$total;
			$core=$coreWeight?$core/$coreWeight:$mean;
			// Compare absolute skills with the player's level, keeping isolated strengths visible at low levels.
			if ($core<max(2,$level*.72-3) || $mean<max(2,$level*.67-2)) continue;
			$weights[$id]=(int)round($core*.60+$mean*.40+($core-$level)*.22);
		}
		$best=$weights?max($weights):0;
		return array_filter($weights,static fn($score)=>$score>=max(1,$best-max(5,$best*.14)));
	}

	public static function profileAssignments(string $position,array $profile,int $strength,int $age,string $seed,array $existing=[]): array {
		$roll=static fn(string $key):int=>hexdec(substr(hash('sha256',$seed.':'.$key),0,6))%100;
		$chance=$roll('style-count');
		$limit=match(true) {
			$age>0 && $age<18=>$chance<50?0:1,
			$strength>=75=>$chance<15?1:($chance<45?2:3),
			$strength>=50=>$chance<30?1:($chance<65?2:3),
			default=>$chance<45?1:($chance<80?2:3),
		};
		if ($existing) $limit=max($limit,count($existing));
		$weights=self::assignmentWeightsForProfile($position,$profile,$strength);
		$rank=[];
		foreach ($weights as $style=>$score) $rank[$style]=$score+$roll($style)*.035;
		arsort($rank,SORT_NUMERIC);
		$chosen=$existing;
		foreach (array_keys($rank) as $style) {
			if (count($chosen)>=$limit) break;
			if (in_array($style,$chosen,true)) continue;
			$skills=array_filter(self::profileForStyle($position,$style),static fn($v)=>$v>=3);
			foreach ($chosen as $other) {
				$otherSkills=array_filter(self::profileForStyle($position,$other),static fn($v)=>$v>=3);
				if (count(array_intersect_key($skills,$otherSkills))>=.8*count($skills+$otherSkills)) continue 2;
			}
			$chosen[]=$style;
		}
		return $chosen;
	}

	private static function namedProfileAttributes(string $main,array $profile): array {
		$out=[];
		foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $key) {
			$value=$profile['ga_'.$key]??null;
			if (is_numeric($value) && $value>=1 && $value<=100) $out[$key]=(int)$value;
		}
		foreach (PlayerAttributeDefinitionService::getSlotDefinitions($main) as $index=>$definition) {
			$attribute=AttributeGenerationService::slotAttributeKey($definition['key']);
			if (!in_array($attribute,['fangtechnik','eins_gegen_eins','freistoesse'],true)) continue;
			$value=$profile['pa_'.($index+1)]??null;
			if (is_numeric($value) && $value>=1 && $value<=100) $out[$attribute]=(int)$value;
		}
		return $out;
	}

	public static function labelsForIds(array $ids) {
		$out = array();
		foreach ($ids as $id) {
			if (strlen((string) $id)) {
				$out[] = PlayerPlaystyleCatalog::getLabel($id);
			}
		}
		return $out;
	}

	/**
	 * Relevanz für Liveticker (0–4).
	 */
	public static function tickerRelevanceScore($styleId, $tickerContext) {
		$ctx = (string) $tickerContext;
		if (!isset(self::$CONTEXT_TAG_WEIGHT[$ctx])) {
			return 0;
		}
		$map = self::$CONTEXT_TAG_WEIGHT[$ctx];
		$tags = PlayerPlaystyleCatalog::getTags($styleId);
		$sc = 0;
		foreach ($tags as $t) {
			if (isset($map[$t])) {
				$sc += $map[$t];
			}
		}
		return min(4, $sc);
	}

	/**
	 * Jugend: unter 18 Jahren 0–1 Stile; als „Erwachsener“ neu angelegt (≥18) oder nach Freischaltung bis zu 3 wie Profis.
	 *
	 * @param string $positionMain T, ZM, …
	 * @param int $overallStrength 1–99
	 * @param int $age
	 * @return array Liste von Stil-IDs (0–3 Einträge)
	 */
	public static function generateYouthInitialPlaystyles($positionMain, $overallStrength, $age, array $profile = array()) {
		return self::profileAssignments($positionMain,$profile,(int)$overallStrength,(int)$age,bin2hex(random_bytes(12)));
	}

	/**
	 * Beim Überschreiten von 17 → 18: zusätzlich 1–2 Stile, Ziel bis zu 3 (wie Profis).
	 *
	 * @param array $row youthplayer-Zeile (ps_1..ps_3, position_main)
	 * @param string $positionMain Hauptposition
	 * @return array ps_1..ps_3 für queryUpdate
	 */
	public static function unlockYouthPlaystylesAtEighteenthBirthday(array $row, $positionMain) {
		if (!self::isEnabled()) {
			return array('ps_1' => '', 'ps_2' => '', 'ps_3' => '');
		}
		$main = class_exists('PlayerAttributeDefinitionService')
			? PlayerAttributeDefinitionService::normalizeMainPosition($positionMain)
			: (string) $positionMain;
		$existing = self::fromDbRow(array_merge($row, array('position_main' => $main)));
		$n = count($existing);
		if ($n >= 3) {
			return self::toDbColumns($existing);
		}
		$strength=(int)($row['strength']??$row['w_staerke']??1);
		return self::toDbColumns(self::profileAssignments($main,$row,$strength,18,'youth-age-18:'.($row['id']??0),$existing));
	}

	/**
	 * @deprecated Stub-Kompatibilität
	 */
	public static function getModifiersForPlayer(SimulationPlayer $player) {
		return array(
			'total_strength_pct' => 0,
			'duel_pct' => self::probabilityAdjustPercent($player, 'tackle_win'),
		);
	}
}

?>
