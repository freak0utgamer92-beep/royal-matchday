<?php

class PlayerGlobalAttributeService {

	private static $CATEGORY_ORDER = array('tempo', 'dribbling', 'offensive', 'defensive', 'passen', 'physis');

	private static $CATEGORY_LABELS_DE = array(
		'tempo' => 'Tempo',
		'dribbling' => 'Dribbling',
		'offensive' => 'Offensive',
		'defensive' => 'Defensive',
		'passen' => 'Passen',
		'physis' => 'Physis',
	);

	private static $CATEGORY_ATTRS = array(
		'tempo' => array('antritt', 'schnelligkeit', 'beschleunigung', 'reaktionsgeschwindigkeit', 'tempowechsel'),
		'dribbling' => array('dribbling', 'technik', 'ballkontrolle', 'ballannahme', 'beweglichkeit', 'eins_gegen_eins_offensiv', 'pressingresistenz'),
		'offensive' => array('abschluss', 'schusskraft', 'kopfballspiel', 'positionierung', 'kaltschnaeuzigkeit', 'abschluss_distanz', 'abschluss_unter_druck', 'chancenverwertung', 'offensivlaufwege', 'elfmeter'),
		'defensive' => array('zweikampf', 'tackling', 'stellungsspiel', 'antizipation', 'defensivverhalten', 'konzentration', 'balleroberung', 'abfangverhalten', 'defensives_stellungsspiel', 'defensivlaufwege', 'strafraumbeherrschung', 'elfmeter_halten'),
		'passen' => array('passspiel_kurz', 'passspiel_lang', 'passgenauigkeit', 'uebersicht', 'steilpaesse', 'kreativitaet', 'spielintelligenz', 'entscheidungsverhalten', 'ballverteilung', 'flankenpraezision', 'kommunikation', 'abschlaege'),
		'physis' => array('ausdauer', 'robustheit', 'sprungkraft', 'koerperbalance', 'belastbarkeit'),
	);

	private static $ATTR_LABELS_DE = array(
		'antritt' => 'Antritt',
		'schnelligkeit' => 'Schnelligkeit',
		'beschleunigung' => 'Beschleunigung',
		'reaktionsgeschwindigkeit' => 'Reaktionsgeschwindigkeit',
		'tempowechsel' => 'Tempowechsel',
		'dribbling' => 'Dribbling',
		'technik' => 'Technik',
		'ballkontrolle' => 'Ballkontrolle',
		'ballannahme' => 'Ballannahme',
		'beweglichkeit' => 'Beweglichkeit',
		'eins_gegen_eins_offensiv' => '1vs1 Offensiv',
		'abschluss' => 'Abschluss',
		'schusskraft' => 'Schusskraft',
		'kopfballspiel' => 'Kopfballstärke',
		'positionierung' => 'Positionierung',
		'kaltschnaeuzigkeit' => 'Kaltschnäuzigkeit',
		'abschluss_distanz' => 'Abschluss Distanz',
		'abschluss_unter_druck' => 'Abschluss unter Druck',
		'chancenverwertung' => 'Chancenverwertung',
		'offensivlaufwege' => 'Offensivlaufwege',
		'elfmeter' => 'Elfmeter (Schütze)',
		'zweikampf' => 'Zweikampf',
		'tackling' => 'Tackling',
		'stellungsspiel' => 'Stellungsspiel',
		'antizipation' => 'Antizipation',
		'defensivverhalten' => 'Defensivverhalten',
		'konzentration' => 'Konzentration',
		'balleroberung' => 'Balleroberung',
		'abfangverhalten' => 'Abfangverhalten',
		'defensives_stellungsspiel' => 'Defensives Stellungsspiel',
		'pressingresistenz' => 'Pressingresistenz',
		'defensivlaufwege' => 'Defensivlaufwege',
		'strafraumbeherrschung' => 'Strafraumbeherrschung',
		'elfmeter_halten' => 'Elfmeter halten (TW)',
		'passspiel_kurz' => 'Passspiel kurz',
		'passspiel_lang' => 'Passspiel lang',
		'passgenauigkeit' => 'Passgenauigkeit',
		'uebersicht' => 'Übersicht',
		'steilpaesse' => 'Steilpässe',
		'kreativitaet' => 'Kreativität',
		'spielintelligenz' => 'Spielintelligenz',
		'entscheidungsverhalten' => 'Entscheidungsverhalten',
		'ballverteilung' => 'Ballverteilung',
		'flankenpraezision' => 'Flankenpräzision',
		'kommunikation' => 'Kommunikation',
		'abschlaege' => 'Abschläge',
		'ausdauer' => 'Ausdauerfähigkeit',
		'robustheit' => 'Robustheit',
		'sprungkraft' => 'Sprungkraft',
		'koerperbalance' => 'Körperbalance',
		'belastbarkeit' => 'Belastbarkeit',
	);

	public static function getCategoryOrder() {
		return self::$CATEGORY_ORDER;
	}

	public static function getCategoryLabelDe($category) {
		return isset(self::$CATEGORY_LABELS_DE[$category]) ? self::$CATEGORY_LABELS_DE[$category] : ucfirst((string) $category);
	}

	public static function getCategoryAttributes($category) {
		return isset(self::$CATEGORY_ATTRS[$category]) ? self::$CATEGORY_ATTRS[$category] : array();
	}

	public static function getAllAttributeKeys() {
		$out = array();
		foreach (self::$CATEGORY_ORDER as $category) {
			foreach (self::$CATEGORY_ATTRS[$category] as $key) {
				if (!in_array($key, $out, true)) {
					$out[] = $key;
				}
			}
		}
		return $out;
	}

	public static function getAttributeLabelDe($key) {
		return isset(self::$ATTR_LABELS_DE[$key]) ? self::$ATTR_LABELS_DE[$key] : ucfirst(str_replace('_', ' ', (string) $key));
	}

	public static function getDbColumnForKey($key) {
		return 'ga_' . (string) $key;
	}

	public static function isExternallyManagedAttribute($key) {
		return in_array((string) $key, array(
			'kopfballspiel',
			'sprungkraft',
			'elfmeter',
			'elfmeter_halten'
		), true);
	}

	private static function isGoalkeeperOnlyAttribute($key) {
		return in_array((string) $key, array(
			'strafraumbeherrschung',
			'elfmeter_halten',
			'abschlaege',
			'kommunikation'
		), true);
	}

	private static function isOutfieldOnlyAttribute($key) {
		return in_array((string) $key, array(
			// offensive/outfield finishing set
			'abschluss',
			'schusskraft',
			'positionierung',
			'kaltschnaeuzigkeit',
			'abschluss_distanz',
			'abschluss_unter_druck',
			'chancenverwertung',
			'offensivlaufwege',
			// outfield defensive duels set
			'zweikampf',
			'tackling',
			'antizipation',
			'defensivverhalten',
			'balleroberung',
			'abfangverhalten',
			'defensives_stellungsspiel',
			'pressingresistenz',
			'defensivlaufwege'
		), true);
	}

	public static function shouldSkipAttributeForMainPosition($key, $positionMain) {
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		if ($p !== 'T' && self::isGoalkeeperOnlyAttribute($key)) {
			return true;
		}
		if ($p === 'T' && self::isOutfieldOnlyAttribute($key)) {
			return true;
		}
		return false;
	}

	/**
	 * Enforces position-specific values submitted through AdminCenter forms.
	 * Field players must never retain a goalkeeper penalty rating.
	 */
	public static function applyAdminPositionRules(array $columns, array $input, $positionMain) {
		$positionMain = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$penaltySaveColumn = self::getDbColumnForKey('elfmeter_halten');
		if ($positionMain !== 'T') {
			$columns[$penaltySaveColumn] = '1';
		} elseif (isset($input[$penaltySaveColumn]) && strlen(trim((string) $input[$penaltySaveColumn]))) {
			$columns[$penaltySaveColumn] = (string) self::normalizeValue($input[$penaltySaveColumn]);
		}
		return $columns;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		foreach (self::getAllAttributeKeys() as $key) {
			$column = self::getDbColumnForKey($key);
			if (!self::hasColumn($db, 'spieler', $column)) {
				$sql = "ALTER TABLE `spieler` ADD COLUMN `" . $column . "` tinyint(3) NOT NULL DEFAULT 50";
				@$db->connection->query($sql);
			}
		}
		if (!self::hasColumn($db, 'spieler', 'archetype_id')) {
			@$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `archetype_id` varchar(64) DEFAULT NULL");
		}
		if (!self::hasColumn($db, 'spieler', 'style_modifier_id')) {
			@$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `style_modifier_id` varchar(64) DEFAULT NULL");
		}
	}

	/**
	 * Gleiche ga_*-Spalten wie bei Profis (youthplayer) für Simulation und Profil-Parität.
	 */
	public static function ensureYouthplayerSchema(DbConnection $db) {
		foreach (self::getAllAttributeKeys() as $key) {
			$column = self::getDbColumnForKey($key);
			if (!self::hasColumn($db, 'youthplayer', $column)) {
				$sql = "ALTER TABLE `youthplayer` ADD COLUMN `" . $column . "` tinyint(3) NOT NULL DEFAULT 50";
				@$db->connection->query($sql);
			}
		}
		if (!self::hasColumn($db, 'youthplayer', 'archetype_id')) {
			@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `archetype_id` varchar(64) DEFAULT NULL");
		}
		if (!self::hasColumn($db, 'youthplayer', 'style_modifier_id')) {
			@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `style_modifier_id` varchar(64) DEFAULT NULL");
		}
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		$table = (string) $table;
		$column = (string) $column;
		if (!strlen($table) || !strlen($column)) {
			return false;
		}
		try {
			$sql = "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS " .
				"WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $db->connection->real_escape_string($table) . "' " .
				"AND COLUMN_NAME = '" . $db->connection->real_escape_string($column) . "'";
			$res = @$db->connection->query($sql);
			if (!$res) {
				return false;
			}
			$row = $res->fetch_array();
			$res->free();
			return ((int) ($row['cnt'] ?? 0)) > 0;
		} catch (\Throwable $e) {
			return false;
		}
	}

	public static function normalizeValue($value, $default = 50) {
		$v = (int) $value;
		if ($v < 1) {
			$v = (int) $default;
		}
		return max(1, min(100, $v));
	}

	public static function buildColumnsFromInput($input, $positionMain, $marketValue, bool $sportingProfile = false) {
		$positionMain = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$positionSecond = isset($input['position_second']) ? (string) $input['position_second'] : '';
		$positionThird = isset($input['position_third']) ? (string) $input['position_third'] : '';
		$isYouth = !empty($input['is_youth']) || (isset($input['player_type']) && (string) $input['player_type'] === 'youth');
		$youthStrengthHint = null;
		if ($sportingProfile) {
			$marketValue = 0;
			$anchor = (int) ($input['base_strength'] ?? $input['strength'] ?? $input['w_staerke'] ?? 50);
			$anchor = $anchor > 0 ? min(99, $anchor) : 50;
			$minAttr = max(1, $anchor - 12);
			$maxAttr = min(100, $anchor + 12);
		} elseif ($isYouth) {
			$youthStrengthHint = self::resolveYouthGlobalAnchorStrength($input, $marketValue);
		}
		if (!$sportingProfile && $isYouth && $youthStrengthHint > 0) {
			$span = 16;
			$minAttr = max(1, (int) $youthStrengthHint - $span);
			$maxAttr = min(100, (int) $youthStrengthHint + $span + 4);
			if ($maxAttr <= $minAttr + 2) {
				$maxAttr = min(100, $minAttr + 6);
			}
		} elseif (!$sportingProfile) {
			$generationBounds = self::getGenerationBounds($isYouth);
			$minAttr = (int) $generationBounds[0];
			$maxAttr = (int) $generationBounds[1];
		}
		$profile = self::getPositionProfile($positionMain);
		$splitCategory = self::getValidatedSplitCategoryPct();
		$splitAttribute = self::getValidatedSplitAttributePct();
		$spread = self::getValidatedSpread();
		if ($maxAttr >= 90) $spread += 12;
		else if ($maxAttr >= 80) $spread += 8;
		else if ($maxAttr >= 70) $spread += 4;
		$spread = max(0, min(50, $spread));
		$mix = self::getBlendedWeightsForPositions($positionMain, $positionSecond, $positionThird);
		$combinedWeights = self::getCombinedAttributeWeights($mix, $splitCategory, $splitAttribute);
		$meanWeight = self::getMeanWeight($combinedWeights);
		$weightMin = null;
		$weightMax = null;
		foreach ($combinedWeights as $wv) {
			$wv = (float) $wv;
			if ($weightMin === null || $wv < $weightMin) $weightMin = $wv;
			if ($weightMax === null || $wv > $weightMax) $weightMax = $wv;
		}
		if ($weightMin === null) $weightMin = 0.0;
		if ($weightMax === null) $weightMax = 1.0;
		$baseRating = $sportingProfile ? $anchor : mt_rand($minAttr, $maxAttr);

		$columns = array();
		foreach (self::getAllAttributeKeys() as $key) {
			if (self::isExternallyManagedAttribute($key)) {
				continue;
			}
			if (self::shouldSkipAttributeForMainPosition($key, $positionMain)) {
				continue;
			}
			$dbCol = self::getDbColumnForKey($key);
			$raw = isset($input[$dbCol]) ? trim((string) $input[$dbCol]) : '';
			if (strlen($raw)) {
				$columns[$dbCol] = (string) self::normalizeValue($raw);
				continue;
			}
			$w = isset($combinedWeights[$key]) ? (float) $combinedWeights[$key] : 0.0;
			$norm = ($weightMax > $weightMin) ? (($w - $weightMin) / ($weightMax - $weightMin)) : 0.5;
			$range = self::buildAttributeGenerationRange(
				$key,
				$positionMain,
				$minAttr,
				$maxAttr,
				$norm,
				in_array($key, $profile, true),
				$isYouth
			);
			$randLow = $isYouth ? -8 : -5;
			$randHigh = $isYouth ? 8 : 5;
			$rand = $sportingProfile ? (int) round(($range[0]+$range[1])/2)
                : mt_rand((int) $range[0], (int) $range[1]) + mt_rand($randLow, $randHigh);
			$rand += (int) round(($w - $meanWeight) * ($spread * 0.35));
			$columns[$dbCol] = (string) self::normalizeValue((int) round($rand), 50);
		}
		$columns = self::rebalanceColumnsForRole($columns, $positionMain, $minAttr, $maxAttr, !$sportingProfile);
        if ($sportingProfile) {
            return $columns+['archetype_id'=>'balanced','style_modifier_id'=>'balanced'];
        }

		// Archetype + style modifier layer (scales to large player pools).
		$archetypeEnabled = self::getConfigOrDefaultInt('player_archetype_enabled', 1) === 1;
		$archetypeId = isset($input['archetype_id']) ? trim((string) $input['archetype_id']) : '';
		$styleId = isset($input['style_modifier_id']) ? trim((string) $input['style_modifier_id']) : '';
		if ($archetypeEnabled) {
			if ($archetypeId === '') {
				$archetypeId = self::pickArchetypeIdForPosition($positionMain);
			}
			$archetypeOffsets = self::getArchetypeOffsets($positionMain, $archetypeId);
			if (count($archetypeOffsets)) {
				$columns = self::applyCategoryOffsetToColumns($columns, $archetypeOffsets, $minAttr, $maxAttr);
			}

			if ($styleId === '') {
				$styleId = self::pickStyleModifierId();
			}
			$styleOffsets = self::getStyleModifierOffsets($styleId);
			if (count($styleOffsets)) {
				$columns = self::applyCategoryOffsetToColumns($columns, $styleOffsets, $minAttr, $maxAttr);
			}
		} else {
			// Keep report fields populated even with disabled archetype effects.
			if ($archetypeId === '') {
				$archetypeId = self::pickArchetypeIdForPosition($positionMain);
			}
			if ($styleId === '') {
				$styleId = 'balanced';
			}
		}

		$columns = self::applySignatureBoostWeakness($columns, $combinedWeights, $minAttr, $maxAttr, $isYouth);
		$columns = self::applyFinalMicroVariance($columns, $marketValue, $minAttr, $maxAttr, $isYouth);
		$columns = self::enforceCategoryUniqueness($columns, $marketValue, $baseRating, $minAttr, $maxAttr, 22, $isYouth);
		$columns = self::stabilizeAroundBaseRating($columns, $baseRating, $minAttr, $maxAttr, 22);
		if (!$sportingProfile) {
			$columns = self::applyMarketValueRoleBanding($columns, $positionMain, $marketValue, $isYouth, $youthStrengthHint);
			$columns = self::applyPositionSpecificQualityBands($columns, $positionMain, $marketValue, $isYouth);
		}
		$columns = self::breakUpFlatAttributeClusters($columns, $minAttr, $maxAttr, $isYouth);
		if (!$sportingProfile) {
			$columns = self::applyEliteAttackerQualityFloor($columns, $positionMain, $marketValue, $isYouth);
			$columns = self::applyEliteTierNormalization($columns, $positionMain, $marketValue, $isYouth);
			$columns = self::applyShowcaseQualityLock($columns, $positionMain, $marketValue, $input, $isYouth);
			$columns = self::applyQualityTierRoleTemplate($columns, $positionMain, $marketValue, $input, $isYouth);
			$columns = self::applyTopStarWowBoost($columns, $positionMain, $marketValue, $input, $isYouth);
			$columns = self::applyStrengthRealityCaps($columns, $positionMain, $marketValue, $input, $isYouth);
		}
		$columns['archetype_id'] = (string) $archetypeId;
		$columns['style_modifier_id'] = (string) $styleId;
		return $columns;
	}

	/**
	 * Anker-Stärke für Jugend-ga_*: explizite Stärke aus $input, sonst Mitte des MW-Korridors (Jugend-Tiers).
	 *
	 * @param array $input
	 * @param int $marketValue
	 * @return int 1–99
	 */
	private static function resolveYouthGlobalAnchorStrength(array $input, $marketValue) {
		foreach (array('base_strength', 'strength', 'w_staerke') as $k) {
			if (isset($input[$k]) && (int) $input[$k] > 0) {
				return max(1, min(99, (int) $input[$k]));
			}
		}
		if (class_exists('MarketValueStrengthSystemService')) {
			$cor = MarketValueStrengthSystemService::getStrengthCorridorForMv(max(0, (int) $marketValue), true);
			$lo = (int) $cor[0];
			$hi = (int) $cor[1];
			return max(1, min(99, (int) round(($lo + $hi) / 2.0)));
		}
		return 50;
	}

	private static function getGenerationBounds($isYouth = false) {
		if ($isYouth) {
			return array(34, 82);
		}
		return array(40, 86);
	}

	private static function computeMarketValueFactor($marketValue, $minAttr, $maxAttr, $isYouth) {
		$marketValue = max(0, (int) $marketValue);
		$minAttr = (int) $minAttr;
		$maxAttr = (int) $maxAttr;
		$span = max(1, $maxAttr - $minAttr);
		$corridorMid = $minAttr + ($span / 2.0);
		$corridorBased = ($corridorMid - $minAttr) / $span;
		$corridorBased = max(0.0, min(1.0, $corridorBased));
		$mvCap = $isYouth ? 60000000.0 : 250000000.0;
		$mvNorm = min(1.0, $marketValue / $mvCap);
		$exp = $isYouth ? 1.25 : 1.50;
		$mvCurve = pow($mvNorm, $exp);
		$mix = (0.40 * $corridorBased) + (0.60 * $mvCurve);
		return max(0.0, min(1.0, $mix));
	}

	private static function buildAttributeGenerationRange($attrKey, $positionMain, $minAttr, $maxAttr, $weightNorm, $isProfileAttr, $isYouth) {
		$minAttr = (int) $minAttr;
		$maxAttr = (int) $maxAttr;
		$weightNorm = max(0.0, min(1.0, (float) $weightNorm));
		$baseSpan = max(8, $maxAttr - $minAttr);
		$cat = self::getCategoryForAttribute($attrKey);
		$bias = self::getRoleCategoryBias($positionMain);
		$catBias = isset($bias[$cat]) ? (int) $bias[$cat] : 0;
		$center = $minAttr + (int) round($baseSpan * (0.15 + (0.70 * $weightNorm)));
		$center += (int) round($catBias * 0.8);
		if ($isProfileAttr) {
			$center += 3;
		}
		$rangeHalf = (int) round($isYouth ? 7 : 5);
		$localMin = $center - $rangeHalf - (int) round((1.0 - $weightNorm) * 2.0);
		$localMax = $center + $rangeHalf + (int) round($weightNorm * 2.0);
		$hardMin = max(1, $minAttr - 12);
		$hardMax = min(100, $maxAttr + 12);
		$localMin = max($hardMin, min($hardMax - 2, $localMin));
		$localMax = max($localMin + 2, min($hardMax, $localMax));
		return array((int) $localMin, (int) $localMax);
	}

	public static function getCategoryRowsForPlayer(array $row, array $positionAttributeRows = array()) {
		$positionMain = '';
		if (isset($row['player_position_main'])) {
			$positionMain = (string) $row['player_position_main'];
		} elseif (isset($row['position_main'])) {
			$positionMain = (string) $row['position_main'];
		}
		$isGoalkeeper = (PlayerAttributeDefinitionService::normalizeMainPosition($positionMain) === 'T');
		$mental=['konzentration','antizipation','spielintelligenz','entscheidungsverhalten','kommunikation'];
		$keeper=['reaktionsgeschwindigkeit','fangtechnik','eins_gegen_eins','strafraumbeherrschung','stellungsspiel',
			'kommunikation','abschlaege','elfmeter_halten'];
		$categories=$isGoalkeeper?array_merge(['torwart'],self::$CATEGORY_ORDER,['mental']):array_merge(self::$CATEGORY_ORDER,['mental']);
		$out=[];
		$shown=[];
		foreach ($categories as $category) {
			$out[$category]=['id'=>$category,'label'=>match($category) {
				'torwart'=>'Torwart','mental'=>'Mental',default=>self::getCategoryLabelDe($category)
			},'items'=>[]];
		}
		foreach (self::$CATEGORY_ORDER as $category) {
			$attrs = self::getCategoryAttributes($category);
			foreach ($attrs as $key) {
				if ($isGoalkeeper && self::skipGoalkeeperGlobalKey($category, $key)) {
					continue;
				}
				if (!$isGoalkeeper && self::isGoalkeeperOnlyAttribute($key)) {
					continue;
				}
				$raw=$row[self::getDbColumnForKey($key)]??null;
				if (!is_numeric($raw) || $raw<1) continue;
				$section=$isGoalkeeper && in_array($key,$keeper,true)?'torwart':(in_array($key,$mental,true)?'mental':$category);
				$out[$section]['items'][]=['key'=>$key,'label'=>$isGoalkeeper && $key==='reaktionsgeschwindigkeit'?'Reflexe':self::getAttributeLabelDe($key),
					'value'=>self::normalizeValue($raw)];
				$shown[$key]=true;
			}
		}

		foreach ($positionAttributeRows as $pa) {
			$pKey = isset($pa['key']) ? (string) $pa['key'] : '';
			$canonical=AttributeGenerationService::slotAttributeKey($pKey);
			if (isset($shown[$canonical])) continue;
			$pLabel = isset($pa['label']) ? (string) $pa['label'] : $pKey;
			$pValue = self::normalizeValue(isset($pa['value']) ? $pa['value'] : 50, 50);
			$category = $isGoalkeeper && in_array($canonical,$keeper,true)?'torwart':self::mapPositionAttributeToCategory($pKey);
			if (!$category || !isset($out[$category])) {
				$category = 'offensive';
			}
			if ($isGoalkeeper && self::skipGoalkeeperGlobalKey($category, $pKey)) {
				continue;
			}
			if (!$isGoalkeeper && self::isGoalkeeperOnlyAttribute($pKey)) {
				continue;
			}
			$out[$category]['items'][]=['key'=>'pos_'.$pKey,'label'=>$pLabel,'value'=>$pValue];
			$shown[$canonical]=true;
		}

		$final = array();
		foreach ($categories as $category) {
			if (!$out[$category]['items']) continue;
			$sum = 0;
			$count = 0;
			foreach ($out[$category]['items'] as $item) {
				$key = isset($item['key']) ? (string) $item['key'] : '';
				$isPosItem = (strpos($key, 'pos_') === 0);
				if (!$isPosItem && self::isExternallyManagedAttribute($key)) {
					continue;
				}
				$sum += (int) $item['value'];
				$count++;
			}
			$out[$category]['average'] = $count ? (int) round($sum / $count) : 0;
			$final[] = $out[$category];
		}
		return $final;
	}

	public static function rebalanceColumnsForRole(array $columns, $positionMain, $minAttr, $maxAttr, $withVariance = false) {
		$positionMain = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$minAttr = (int) $minAttr;
		$maxAttr = (int) $maxAttr;
		$bias = self::getRoleCategoryBias($positionMain);
		foreach (self::$CATEGORY_ORDER as $category) {
			$offset = isset($bias[$category]) ? (int) $bias[$category] : 0;
			if ($offset === 0) {
				continue;
			}
			foreach (self::getCategoryAttributes($category) as $key) {
				if (self::isExternallyManagedAttribute($key)) {
					continue;
				}
				$dbCol = self::getDbColumnForKey($key);
				if (!isset($columns[$dbCol])) {
					continue;
				}
				$val = (int) $columns[$dbCol];
				$val = $val + $offset;
				if ($withVariance) {
					$vMin = self::getValidatedVarianceMin();
					$vMax = self::getValidatedVarianceMax();
					if ($vMin > $vMax) {
						$tmp = $vMin;
						$vMin = $vMax;
						$vMax = $tmp;
					}
					$val += mt_rand($vMin, $vMax);
				}
				$val = max($minAttr, min($maxAttr, $val));
				$columns[$dbCol] = (string) max(1, min(100, $val));
			}
		}
		return $columns;
	}

	private static function skipGoalkeeperGlobalKey($category, $key) {
		if (self::isOutfieldOnlyAttribute($key)) {
			return true;
		}
		if ($category === 'dribbling' && $key === 'eins_gegen_eins_offensiv') {
			return true;
		}
		if ($category === 'offensive' && in_array($key, array(
			'abschluss',
			'abschluss_distanz',
			'abschluss_unter_druck',
			'chancenverwertung',
			'offensivlaufwege'
		), true)) {
			return true;
		}
		return false;
	}

	public static function ensureInitializedForPlayerRow(DbConnection $db, array $row) {
        if (GamePlayerDevelopmentService::installed($db)) return [];
		return self::rebuildForPlayerRow($db, $row, false);
	}

	public static function rebuildForPlayerRow(DbConnection $db, array $row, $force = false) {
		self::ensureSchema($db);
		if (!isset($row['id']) || (int) $row['id'] < 1) {
			return array();
		}
		$playerId = (int) $row['id'];
		$metaMissing = false;
		if (array_key_exists('archetype_id', $row) && trim((string) $row['archetype_id']) === '') {
			$metaMissing = true;
		}
		if (array_key_exists('style_modifier_id', $row) && trim((string) $row['style_modifier_id']) === '') {
			$metaMissing = true;
		}
		if (!$force && !self::isLikelyUninitialized($row) && !$metaMissing) {
			return array();
		}

		$positionMain = '';
		if (isset($row['position_main']) && strlen((string) $row['position_main'])) {
			$positionMain = (string) $row['position_main'];
		} else {
			$positionMain = PlayerAttributeDefinitionService::defaultMainPositionFromGroup(isset($row['position']) ? $row['position'] : 'Mittelfeld');
		}
		$positionSecond = isset($row['position_second']) ? (string) $row['position_second'] : '';
		$positionThird = isset($row['position_third']) ? (string) $row['position_third'] : '';
		$marketValue = isset($row['marktwert']) ? (int) $row['marktwert'] : 0;
		$baseStrength = 0;
		if (isset($row['pa_1']) && strlen((string) $row['pa_1']) && class_exists('PlayerAttributeDefinitionService')) {
			$baseStrength = (int) round((float) PlayerAttributeDefinitionService::computeOverallStrength($row));
		} elseif (isset($row['w_staerke'])) {
			$baseStrength = (int) $row['w_staerke'];
		}
		$columns = self::buildColumnsFromInput(array(
			'position_second' => $positionSecond,
			'position_third' => $positionThird,
			'base_strength' => $baseStrength
		), $positionMain, $marketValue);

		if (!$force) {
		// Use positions attributes as strong anchor where possible.
		$slotRows = PlayerAttributeDefinitionService::getAttributeSlotDisplayRows($row);
		foreach ($slotRows as $slotRow) {
			$pKey = isset($slotRow['key']) ? (string) $slotRow['key'] : '';
			$pVal = isset($slotRow['value']) ? (int) $slotRow['value'] : 50;
			$gaKey = self::positionKeyToGlobalKey($pKey);
			if (!strlen($gaKey)) {
				continue;
			}
			$dbCol = self::getDbColumnForKey($gaKey);
			if (isset($columns[$dbCol])) {
				$columns[$dbCol] = (string) self::normalizeValue($pVal, $pVal);
			}
		}

		// Legacy strength anchors.
		if (isset($row['w_technik'])) {
			$columns[self::getDbColumnForKey('technik')] = (string) self::normalizeValue($row['w_technik'], 50);
			$columns[self::getDbColumnForKey('passgenauigkeit')] = (string) self::normalizeValue($row['w_technik'], 50);
		}
		if (isset($row['w_kondition'])) {
			$columns[self::getDbColumnForKey('ausdauer')] = (string) self::normalizeValue($row['w_kondition'], 50);
			$columns[self::getDbColumnForKey('belastbarkeit')] = (string) self::normalizeValue($row['w_kondition'], 50);
		}
		if (isset($row['w_zufriedenheit'])) {
			$columns[self::getDbColumnForKey('kaltschnaeuzigkeit')] = (string) self::normalizeValue($row['w_zufriedenheit'], 50);
			$columns[self::getDbColumnForKey('entscheidungsverhalten')] = (string) self::normalizeValue($row['w_zufriedenheit'], 50);
			}
		}

		$generationBounds = self::getGenerationBounds(false);
		$columns = self::applyPositionMixInfluence($columns, $positionMain, $positionSecond, $positionThird, (int) $generationBounds[0], (int) $generationBounds[1]);
		$columns = self::rebalanceColumnsForRole($columns, $positionMain, (int) $generationBounds[0], (int) $generationBounds[1], true);
		if (PlayerAttributeDefinitionService::normalizeMainPosition($positionMain) === 'T') {
			foreach (self::getAllAttributeKeys() as $key) {
				if (!self::isOutfieldOnlyAttribute($key)) {
					continue;
				}
				$dbCol = self::getDbColumnForKey($key);
				if (isset($columns[$dbCol])) {
					$columns[$dbCol] = '50';
				}
			}
		}
		// Ensure top-star floors survive rebuild post-processing.
		$columns = self::applyTopStarWowBoost($columns, $positionMain, $marketValue, array(
			'base_strength' => $baseStrength,
			'position_second' => $positionSecond,
			'position_third' => $positionThird
		), false);
		$columns = self::applyStrengthRealityCaps($columns, $positionMain, $marketValue, array(
			'base_strength' => $baseStrength,
			'position_second' => $positionSecond,
			'position_third' => $positionThird
		), false);

		$db->queryUpdate($columns, 'spieler', 'id = %d', $playerId);
		if (class_exists('KopfballStaerkeService')) {
			$fresh = $db->querySelect('id, groesse, position_main, position', 'spieler', 'id = %d', $playerId, 1);
			$frow = $fresh->fetch_array();
			$fresh->free();
			if ($frow) {
				KopfballStaerkeService::applyToPlayerRow($db, $frow);
			}
		}
		return $columns;
	}

	/**
	 * Nach Training o.ä.: w_technik, w_kondition, w_zufriedenheit → passende ga_*,
	 * damit Simulation/Aufstellung dieselben Werte nutzen wie die Trainings-Updates.
	 */
	public static function syncWellbeingLegacyToGlobal(DbConnection $db, $playerId) {
		self::ensureSchema($db);
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return;
		}
		$result = $db->querySelect('w_technik,w_kondition,w_zufriedenheit', 'spieler', 'id = %d', $playerId, 1);
		$dbRow = $result->fetch_array();
		$result->free();
		if (!$dbRow) {
			return;
		}
		$cols = array();
		if (isset($dbRow['w_technik'])) {
			$t = self::normalizeValue($dbRow['w_technik'], 50);
			$cols[self::getDbColumnForKey('technik')] = (string) $t;
			$cols[self::getDbColumnForKey('passgenauigkeit')] = (string) $t;
		}
		if (isset($dbRow['w_kondition'])) {
			$k = self::normalizeValue($dbRow['w_kondition'], 50);
			$cols[self::getDbColumnForKey('ausdauer')] = (string) $k;
			$cols[self::getDbColumnForKey('belastbarkeit')] = (string) $k;
		}
		if (isset($dbRow['w_zufriedenheit'])) {
			$z = self::normalizeValue($dbRow['w_zufriedenheit'], 50);
			$cols[self::getDbColumnForKey('kaltschnaeuzigkeit')] = (string) $z;
			$cols[self::getDbColumnForKey('entscheidungsverhalten')] = (string) $z;
		}
		if (count($cols)) {
			$db->queryUpdate($cols, 'spieler', 'id = %d', $playerId);
		}
	}

	private static function isLikelyUninitialized(array $row) {
		$gaCols = self::getAllAttributeKeys();
		$count = 0;
		$atDefault = 0;
		$values = array();
		foreach ($gaCols as $gaKey) {
			$dbCol = self::getDbColumnForKey($gaKey);
			if (!array_key_exists($dbCol, $row)) {
				continue;
			}
			$count++;
			$v = (int) $row[$dbCol];
			if ($v > 0) {
				$values[] = $v;
			}
			if ($v === 50 || $v <= 0) {
				$atDefault++;
			}
		}
		if ($count > 0 && $atDefault === $count) {
			return true;
		}
		// Flat profile guard, but only for near-default data.
		// Important: high-level players can legitimately have tight ranges
		// (e.g. many attributes around 80+), which must NOT be treated as uninitialized.
		if (count($values) >= 8) {
			$minV = min($values);
			$maxV = max($values);
			$avgV = (int) round(array_sum($values) / max(1, count($values)));
			$defaultRatio = ($count > 0) ? ((float) $atDefault / (float) $count) : 0.0;
			if (($maxV - $minV) <= 3 && $avgV <= 55 && $defaultRatio >= 0.70) {
				return true;
			}
		}
		return false;
	}

	private static function positionKeyToGlobalKey($positionKey) {
		$map = array(
			'eins_gegen_eins' => 'eins_gegen_eins_offensiv',
			'passspiel' => 'passspiel_kurz',
			'passspiel_sicher' => 'passspiel_kurz',
			'entscheidungsfreude' => 'entscheidungsverhalten',
			'laufstaerke' => 'ausdauer',
			'rueckwaertsarbeit' => 'defensivverhalten',
			'spielwitz' => 'kreativitaet',
			'flanken_hineinziehen' => 'offensivlaufwege',
			'flanken_schuss_distanz' => 'abschluss_distanz',
		);
		$k = (string) $positionKey;
		if (isset($map[$k])) {
			return $map[$k];
		}
		// same-name keys can be mapped directly
		if (in_array($k, self::getAllAttributeKeys(), true)) {
			return $k;
		}
		return '';
	}

	private static function getRoleCategoryBias($positionMain) {
		$def = array(
			'tempo' => 0,
			'dribbling' => -2,
			'offensive' => -6,
			'defensive' => 6,
			'passen' => 1,
			'physis' => 3
		);
		$off = array(
			'tempo' => 2,
			'dribbling' => 4,
			'offensive' => 6,
			'defensive' => -6,
			'passen' => 1,
			'physis' => -2
		);
		$balanced = array(
			'tempo' => 1,
			'dribbling' => 1,
			'offensive' => 1,
			'defensive' => 1,
			'passen' => 2,
			'physis' => 1
		);
		$scale = self::getConfigOrDefaultInt('player_global_role_bias_scale', 100);
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		if (in_array($p, array('T', 'IV', 'LV', 'RV', 'DM'), true)) {
			return self::scaleBias($def, $scale);
		}
		if (in_array($p, array('OM', 'LM', 'RM', 'LS', 'RS', 'MS'), true)) {
			return self::scaleBias($off, $scale);
		}
		return self::scaleBias($balanced, $scale);
	}

	private static function scaleBias(array $bias, $scalePercent) {
		$scale = (float) $scalePercent / 100.0;
		$out = array();
		foreach ($bias as $k => $v) {
			$out[$k] = (int) round($v * $scale);
		}
		return $out;
	}

	private static function getConfigOrDefaultInt($key, $default) {
		try {
			$v = getConfig($key);
			if ($v === null || $v === '') {
				return (int) $default;
			}
			return (int) $v;
		} catch (Exception $e) {
			return (int) $default;
		}
	}

	private static function mapPositionAttributeToCategory($positionKey) {
		$k = (string) $positionKey;
		$map = array(
			'tempo' => 'tempo',
			'antritt' => 'tempo',
			'schnelligkeit' => 'tempo',
			'reaktionsgeschwindigkeit' => 'tempo',
			'dribbling' => 'dribbling',
			'technik' => 'dribbling',
			'ballkontrolle' => 'dribbling',
			'ballannahme' => 'dribbling',
			'beweglichkeit' => 'dribbling',
			'eins_gegen_eins' => 'dribbling',
			'abschluss' => 'offensive',
			'kopfballspiel' => 'offensive',
			'positionierung' => 'offensive',
			'kaltschnaeuzigkeit' => 'offensive',
			'abschluss_distanz' => 'offensive',
			'freistoesse' => 'offensive',
			'schusskraft' => 'offensive',
			'spielwitz' => 'offensive',
			'flanken' => 'offensive',
			'flanken_hineinziehen' => 'offensive',
			'flanken_schuss_distanz' => 'offensive',
			'zweikampf' => 'defensive',
			'tackling' => 'defensive',
			'stellungsspiel' => 'defensive',
			'antizipation' => 'defensive',
			'defensivverhalten' => 'defensive',
			'konzentration' => 'defensive',
			'balleroberung' => 'defensive',
			'rueckwaertsarbeit' => 'defensive',
			'strafraumbeherrschung' => 'defensive',
			'passspiel' => 'passen',
			'passspiel_kurz' => 'passen',
			'passspiel_lang' => 'passen',
			'passspiel_sicher' => 'passen',
			'uebersicht' => 'passen',
			'steilpaesse' => 'passen',
			'kreativitaet' => 'passen',
			'spielintelligenz' => 'passen',
			'entscheidungsfreude' => 'passen',
			'ausdauer' => 'physis',
			'robustheit' => 'physis',
			'sprungkraft' => 'physis',
			'laufstaerke' => 'physis',
			'tempowechsel' => 'tempo',
			'flankenpraezision' => 'passen',
			'pressingresistenz' => 'dribbling',
			'ballverteilung' => 'passen',
			'defensivlaufwege' => 'defensive',
			'elfmeter' => 'offensive',
			'elfmeter_halten' => 'defensive',
		);
		return isset($map[$k]) ? $map[$k] : '';
	}

	public static function getPositionProfile($positionMain) {
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$profiles = array(
			'T' => array('reaktionsgeschwindigkeit', 'stellungsspiel', 'sprungkraft', 'konzentration', 'strafraumbeherrschung', 'elfmeter_halten', 'kommunikation', 'abschlaege'),
			'IV' => array('zweikampf', 'tackling', 'stellungsspiel', 'kopfballspiel', 'abfangverhalten', 'robustheit', 'koerperbalance', 'konzentration'),
			'LV' => array('antritt', 'schnelligkeit', 'ausdauer', 'tackling', 'zweikampf', 'stellungsspiel', 'passspiel_kurz', 'flankenpraezision', 'defensivlaufwege'),
			'RV' => array('antritt', 'schnelligkeit', 'ausdauer', 'tackling', 'zweikampf', 'stellungsspiel', 'passspiel_kurz', 'flankenpraezision', 'defensivlaufwege'),
			'DM' => array('balleroberung', 'stellungsspiel', 'passspiel_kurz', 'antizipation', 'ausdauer', 'uebersicht', 'zweikampf', 'spielintelligenz', 'pressingresistenz'),
			'ZM' => array('passspiel_lang', 'uebersicht', 'technik', 'stellungsspiel', 'ausdauer', 'entscheidungsverhalten', 'defensivverhalten', 'schusskraft', 'ballverteilung'),
			'OM' => array('kreativitaet', 'steilpaesse', 'dribbling', 'technik', 'abschluss_distanz', 'uebersicht', 'spielintelligenz', 'abschluss_unter_druck'),
			'LM' => array('schnelligkeit', 'dribbling', 'ausdauer', 'passspiel_kurz', 'technik', 'uebersicht', 'tempowechsel'),
			'RM' => array('schnelligkeit', 'dribbling', 'ausdauer', 'passspiel_kurz', 'technik', 'uebersicht', 'tempowechsel'),
			'LS' => array('schnelligkeit', 'dribbling', 'abschluss', 'technik', 'uebersicht', 'ballkontrolle', 'eins_gegen_eins_offensiv', 'abschluss_unter_druck'),
			'RS' => array('schnelligkeit', 'dribbling', 'abschluss', 'technik', 'uebersicht', 'ballkontrolle', 'eins_gegen_eins_offensiv', 'abschluss_unter_druck'),
			'MS' => array('abschluss', 'kopfballspiel', 'positionierung', 'technik', 'antritt', 'ballannahme', 'kaltschnaeuzigkeit', 'beweglichkeit', 'chancenverwertung', 'offensivlaufwege'),
		);
		return isset($profiles[$p]) ? $profiles[$p] : $profiles['ZM'];
	}

	public static function getPositionCompositeWeight($positionMain, $positionSecond, $positionThird, $category, $attributeKey = '') {
		$mix = self::getBlendedWeightsForPositions($positionMain, $positionSecond, $positionThird);
		$cw = isset($mix['categories'][$category]) ? (float) $mix['categories'][$category] : 0.0;
		$aw = ($attributeKey && isset($mix['attributes'][$attributeKey])) ? (float) $mix['attributes'][$attributeKey] : 0.0;
		$splitCategory = self::getValidatedSplitCategoryPct() / 100.0;
		$splitAttribute = self::getValidatedSplitAttributePct() / 100.0;
		$sum = max(0.0001, $splitCategory + $splitAttribute);
		$splitCategory = $splitCategory / $sum;
		$splitAttribute = $splitAttribute / $sum;
		return ($cw * $splitCategory) + ($aw * $splitAttribute);
	}

	private static function applyPositionMixInfluence(array $columns, $positionMain, $positionSecond, $positionThird, $minAttr, $maxAttr) {
		$splitCategory = self::getValidatedSplitCategoryPct();
		$splitAttribute = self::getValidatedSplitAttributePct();
		$spread = self::getValidatedSpread();
		$mix = self::getBlendedWeightsForPositions($positionMain, $positionSecond, $positionThird);
		$combinedWeights = self::getCombinedAttributeWeights($mix, $splitCategory, $splitAttribute);
		$meanWeight = self::getMeanWeight($combinedWeights);

		foreach (self::getAllAttributeKeys() as $key) {
			if (self::isExternallyManagedAttribute($key)) {
				continue;
			}
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) {
				continue;
			}
			$w = isset($combinedWeights[$key]) ? (float) $combinedWeights[$key] : 0.0;
			$val = (int) $columns[$dbCol];
			$val += (int) round(($w - $meanWeight) * $spread);
			$val = max((int) $minAttr, min((int) $maxAttr, $val));
			$columns[$dbCol] = (string) max(1, min(100, $val));
		}
		return $columns;
	}

	private static function getBlendedWeightsForPositions($main, $second, $third) {
		$wm = self::getValidatedPosWeight('player_global_pos_weight_main', 70);
		$ws = self::getValidatedPosWeight('player_global_pos_weight_second', 20);
		$wt = self::getValidatedPosWeight('player_global_pos_weight_third', 10);
		$sum = max(1, $wm + $ws + $wt);
		$wm = $wm / $sum;
		$ws = $ws / $sum;
		$wt = $wt / $sum;

		$pMain = self::getPositionWeightProfile($main);
		$pSecond = self::getPositionWeightProfile($second);
		$pThird = self::getPositionWeightProfile($third);

		$out = array('categories' => array(), 'attributes' => array());
		foreach (self::$CATEGORY_ORDER as $cat) {
			$out['categories'][$cat] = ($pMain['categories'][$cat] * $wm) + ($pSecond['categories'][$cat] * $ws) + ($pThird['categories'][$cat] * $wt);
		}
		foreach (self::getAllAttributeKeys() as $key) {
			$aMain = isset($pMain['attributes'][$key]) ? $pMain['attributes'][$key] : 0.0;
			$aSecond = isset($pSecond['attributes'][$key]) ? $pSecond['attributes'][$key] : 0.0;
			$aThird = isset($pThird['attributes'][$key]) ? $pThird['attributes'][$key] : 0.0;
			$out['attributes'][$key] = ($aMain * $wm) + ($aSecond * $ws) + ($aThird * $wt);
		}
		return $out;
	}

	private static function getCombinedAttributeWeights(array $mix, $splitCategoryPct, $splitAttributePct) {
		$catFactor = ((float) $splitCategoryPct) / 100.0;
		$attrFactor = ((float) $splitAttributePct) / 100.0;
		$sumFactors = max(0.0001, $catFactor + $attrFactor);
		$catFactor = $catFactor / $sumFactors;
		$attrFactor = $attrFactor / $sumFactors;
		$out = array();
		foreach (self::getAllAttributeKeys() as $key) {
			$category = self::getCategoryForAttribute($key);
			$cw = ($category && isset($mix['categories'][$category])) ? (float) $mix['categories'][$category] : 0.0;
			$aw = isset($mix['attributes'][$key]) ? (float) $mix['attributes'][$key] : 0.0;
			$out[$key] = ($cw * $catFactor) + ($aw * $attrFactor);
		}
		return $out;
	}

	private static function getMeanWeight(array $weights) {
		if (!count($weights)) {
			return 0.0;
		}
		$sum = 0.0;
		foreach ($weights as $w) {
			$sum += (float) $w;
		}
		return $sum / count($weights);
	}

	private static function getCategoryForAttribute($attrKey) {
		foreach (self::$CATEGORY_ORDER as $category) {
			if (in_array($attrKey, self::getCategoryAttributes($category), true)) {
				return $category;
			}
		}
		return '';
	}

	private static function getValidatedSplitCategoryPct() {
		return max(40, min(60, self::getConfigOrDefaultInt('player_global_split_category_pct', 50)));
	}

	private static function getValidatedSplitAttributePct() {
		return max(40, min(60, self::getConfigOrDefaultInt('player_global_split_attribute_pct', 50)));
	}

	private static function getValidatedSpread() {
		return max(0, min(50, self::getConfigOrDefaultInt('player_global_profile_spread', 26)));
	}

	private static function getValidatedPosWeight($key, $default) {
		return max(0, min(100, self::getConfigOrDefaultInt($key, $default)));
	}

	private static function getValidatedVarianceMin() {
		return max(-20, min(0, self::getConfigOrDefaultInt('player_global_variance_min', -8)));
	}

	private static function getValidatedVarianceMax() {
		return max(0, min(20, self::getConfigOrDefaultInt('player_global_variance_max', 8)));
	}

	private static function getPositionWeightProfile($positionMain) {
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$cat = array('tempo' => 0.0, 'dribbling' => 0.0, 'offensive' => 0.0, 'defensive' => 0.0, 'passen' => 0.0, 'physis' => 0.0);
		$attrs = array_fill_keys(self::getAllAttributeKeys(), 0.0);
		$profiles = array(
			'T' => array('categories' => array('defensive' => 0.15, 'physis' => 0.10, 'passen' => 0.05), 'attributes' => array('reaktionsgeschwindigkeit' => 0.22, 'stellungsspiel' => 0.18, 'eins_gegen_eins_offensiv' => 0.12, 'strafraumbeherrschung' => 0.10, 'elfmeter_halten' => 0.10, 'kommunikation' => 0.05, 'abschlaege' => 0.05, 'sprungkraft' => 0.05)),
			'IV' => array('categories' => array('defensive' => 0.15, 'physis' => 0.10, 'passen' => 0.05), 'attributes' => array('zweikampf' => 0.20, 'stellungsspiel' => 0.15, 'tackling' => 0.15, 'kopfballspiel' => 0.10, 'antizipation' => 0.10, 'abfangverhalten' => 0.10, 'robustheit' => 0.10, 'konzentration' => 0.10)),
			'LV' => array('categories' => array('tempo' => 0.15, 'defensive' => 0.10, 'passen' => 0.05), 'attributes' => array('schnelligkeit' => 0.15, 'antritt' => 0.10, 'tackling' => 0.15, 'zweikampf' => 0.10, 'flankenpraezision' => 0.10, 'stellungsspiel' => 0.10, 'ausdauer' => 0.10, 'defensivlaufwege' => 0.10)),
			'RV' => array('categories' => array('tempo' => 0.15, 'defensive' => 0.10, 'passen' => 0.05), 'attributes' => array('schnelligkeit' => 0.15, 'antritt' => 0.10, 'tackling' => 0.15, 'zweikampf' => 0.10, 'flankenpraezision' => 0.10, 'stellungsspiel' => 0.10, 'ausdauer' => 0.10, 'defensivlaufwege' => 0.10)),
			'DM' => array('categories' => array('defensive' => 0.15, 'passen' => 0.10, 'physis' => 0.05), 'attributes' => array('balleroberung' => 0.15, 'zweikampf' => 0.15, 'stellungsspiel' => 0.10, 'antizipation' => 0.10, 'passspiel_kurz' => 0.10, 'uebersicht' => 0.10, 'spielintelligenz' => 0.10, 'pressingresistenz' => 0.10, 'ausdauer' => 0.10)),
			'ZM' => array('categories' => array('passen' => 0.15, 'dribbling' => 0.10, 'defensive' => 0.05), 'attributes' => array('passspiel_lang' => 0.14, 'uebersicht' => 0.14, 'technik' => 0.10, 'ballverteilung' => 0.10, 'entscheidungsverhalten' => 0.10, 'defensivverhalten' => 0.10, 'stellungsspiel' => 0.10, 'ausdauer' => 0.10, 'schusskraft' => 0.10, 'elfmeter' => 0.02)),
			'OM' => array('categories' => array('offensive' => 0.15, 'passen' => 0.10, 'dribbling' => 0.05), 'attributes' => array('kreativitaet' => 0.14, 'steilpaesse' => 0.14, 'dribbling' => 0.10, 'technik' => 0.10, 'uebersicht' => 0.10, 'spielintelligenz' => 0.10, 'abschluss_distanz' => 0.10, 'abschluss_unter_druck' => 0.10, 'entscheidungsverhalten' => 0.10, 'elfmeter' => 0.02)),
			'LM' => array('categories' => array('tempo' => 0.15, 'dribbling' => 0.10, 'passen' => 0.05), 'attributes' => array('schnelligkeit' => 0.15, 'dribbling' => 0.15, 'flankenpraezision' => 0.10, 'passspiel_kurz' => 0.10, 'technik' => 0.10, 'ausdauer' => 0.10, 'defensivverhalten' => 0.10, 'uebersicht' => 0.10, 'tempowechsel' => 0.10)),
			'RM' => array('categories' => array('tempo' => 0.15, 'dribbling' => 0.10, 'passen' => 0.05), 'attributes' => array('schnelligkeit' => 0.15, 'dribbling' => 0.15, 'flankenpraezision' => 0.10, 'passspiel_kurz' => 0.10, 'technik' => 0.10, 'ausdauer' => 0.10, 'defensivverhalten' => 0.10, 'uebersicht' => 0.10, 'tempowechsel' => 0.10)),
			'LS' => array('categories' => array('offensive' => 0.15, 'tempo' => 0.10, 'dribbling' => 0.05), 'attributes' => array('schnelligkeit' => 0.14, 'dribbling' => 0.14, 'abschluss' => 0.14, 'technik' => 0.10, 'ballkontrolle' => 0.10, 'eins_gegen_eins_offensiv' => 0.10, 'abschluss_unter_druck' => 0.10, 'offensivlaufwege' => 0.10, 'uebersicht' => 0.05, 'elfmeter' => 0.03)),
			'RS' => array('categories' => array('offensive' => 0.15, 'tempo' => 0.10, 'dribbling' => 0.05), 'attributes' => array('schnelligkeit' => 0.14, 'dribbling' => 0.14, 'abschluss' => 0.14, 'technik' => 0.10, 'ballkontrolle' => 0.10, 'eins_gegen_eins_offensiv' => 0.10, 'abschluss_unter_druck' => 0.10, 'offensivlaufwege' => 0.10, 'uebersicht' => 0.05, 'elfmeter' => 0.03)),
			'MS' => array('categories' => array('offensive' => 0.15, 'tempo' => 0.10, 'physis' => 0.05), 'attributes' => array('abschluss' => 0.18, 'chancenverwertung' => 0.18, 'positionierung' => 0.14, 'abschluss_unter_druck' => 0.10, 'kopfballspiel' => 0.10, 'ballannahme' => 0.10, 'beweglichkeit' => 0.05, 'antritt' => 0.05, 'offensivlaufwege' => 0.05, 'elfmeter' => 0.05))
		);
		if (isset($profiles[$p])) {
			foreach ($profiles[$p]['categories'] as $k => $v) {
				$cat[$k] = (float) $v;
			}
			foreach ($profiles[$p]['attributes'] as $k => $v) {
				if (isset($attrs[$k])) {
					$attrs[$k] = (float) $v;
				}
			}
		}
		return array('categories' => $cat, 'attributes' => $attrs);
	}

	private static function applyCategoryOffsetToColumns(array $columns, array $categoryOffsets, $minAttr, $maxAttr) {
		foreach (self::$CATEGORY_ORDER as $category) {
			$off = isset($categoryOffsets[$category]) ? (int) $categoryOffsets[$category] : 0;
			if ($off === 0) {
				continue;
			}
			foreach (self::getCategoryAttributes($category) as $key) {
				if (self::isExternallyManagedAttribute($key)) {
					continue;
				}
				$dbCol = self::getDbColumnForKey($key);
				if (!isset($columns[$dbCol])) {
					continue;
				}
				$v = (int) $columns[$dbCol];
				$v = max((int) $minAttr, min((int) $maxAttr, $v + $off));
				$columns[$dbCol] = (string) max(1, min(100, $v));
			}
		}
		return $columns;
	}

	private static function applySignatureBoostWeakness(array $columns, array $combinedWeights, $minAttr, $maxAttr, $isYouth = false) {
		$candidates = array();
		foreach (self::getAllAttributeKeys() as $key) {
			if (self::isExternallyManagedAttribute($key)) continue;
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) continue;
			$candidates[] = array(
				'key' => $key,
				'col' => $dbCol,
				'w' => isset($combinedWeights[$key]) ? (float) $combinedWeights[$key] : 0.0
			);
		}
		if (count($candidates) < 4) return $columns;

		usort($candidates, function($a, $b) {
			if ($a['w'] === $b['w']) return 0;
			return ($a['w'] < $b['w']) ? 1 : -1;
		});

		$topCount = 2;
		$topBoostMin = $isYouth ? 12 : 10;
		$topBoostMax = $isYouth ? 17 : 15;
		for ($i = 0; $i < $topCount && $i < count($candidates); $i++) {
			$col = (string) $candidates[$i]['col'];
			$v = (int) $columns[$col] + mt_rand($topBoostMin, $topBoostMax);
			$columns[$col] = (string) max(1, min(100, $v));
		}

		$weakIdx = count($candidates) - 1;
		$weakPenaltyMin = $isYouth ? 8 : 6;
		$weakPenaltyMax = $isYouth ? 14 : 12;
		if ($weakIdx >= 0) {
			$weakCol = (string) $candidates[$weakIdx]['col'];
			$v = (int) $columns[$weakCol] - mt_rand($weakPenaltyMin, $weakPenaltyMax);
			$columns[$weakCol] = (string) max(1, min(100, $v));
		}

		foreach ($columns as $col => $val) {
			if (strpos((string) $col, 'ga_') !== 0) continue;
			$v = (int) $val;
			$v = max((int) $minAttr - 12, min((int) $maxAttr + 15, $v));
			$columns[$col] = (string) max(1, min(100, $v));
		}

		return $columns;
	}

	private static function applyFinalMicroVariance(array $columns, $marketValue, $minAttr, $maxAttr, $isYouth = false) {
		$band = self::getDnaBandProfile($marketValue, $maxAttr, $isYouth);
		$amp = max(1, (int) ($band['micro_amp'] ?? 2));
		$softMin = max(1, (int) $minAttr - ($isYouth ? 15 : 12));
		$softMax = min(100, (int) $maxAttr + ($isYouth ? 18 : 15));
		if ($softMin > $softMax) {
			$tmp = $softMin;
			$softMin = $softMax;
			$softMax = $tmp;
		}
		foreach (self::getAllAttributeKeys() as $key) {
			if (self::isExternallyManagedAttribute($key)) {
				continue;
			}
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) {
				continue;
			}
			$v = (int) $columns[$dbCol] + mt_rand(0 - $amp, $amp);
			$v = max($softMin, min($softMax, $v));
			$columns[$dbCol] = (string) max(1, min(100, $v));
		}
		return $columns;
	}

	private static function enforceCategoryUniqueness(array $columns, $marketValue, $baseRating, $minAttr, $maxAttr, $window = 15, $isYouth = false) {
		$baseRating = (int) $baseRating;
		$window = max(1, (int) $window);
		$localMin = max((int) $minAttr, $baseRating - $window);
		$localMax = min((int) $maxAttr, $baseRating + $window);
		if ($localMin > $localMax) {
			$tmp = $localMin;
			$localMin = $localMax;
			$localMax = $tmp;
		}
		$band = self::getDnaBandProfile($marketValue, $maxAttr, $isYouth);
		$targetSpread = max(8, (int) ($band['target_spread'] ?? 13));
		$categorySpreadFloor = array(
			'tempo' => $isYouth ? 14 : 12,
			'dribbling' => $isYouth ? 15 : 13,
			'offensive' => $isYouth ? 20 : 18,
			'defensive' => $isYouth ? 18 : 16,
			'passen' => $isYouth ? 17 : 15,
			'physis' => $isYouth ? 14 : 12,
		);

		foreach (self::getCategoryOrder() as $category) {
			$catTargetSpread = isset($categorySpreadFloor[$category])
				? max($targetSpread, (int) $categorySpreadFloor[$category])
				: $targetSpread;
			$entries = array();
			foreach (self::getCategoryAttributes($category) as $key) {
				if (self::isExternallyManagedAttribute($key)) {
					continue;
				}
				$dbCol = self::getDbColumnForKey($key);
				if (!isset($columns[$dbCol])) {
					continue;
				}
				$entries[] = array('col' => $dbCol, 'val' => (int) $columns[$dbCol]);
			}
			$n = count($entries);
			if ($n < 2) {
				continue;
			}
			$vals = array();
			foreach ($entries as $e) {
				$vals[] = (int) $e['val'];
			}
			$spread = max($vals) - min($vals);
			if ($spread >= $catTargetSpread) {
				continue;
			}
			usort($entries, function($a, $b) {
				return ((int) $a['val']) <=> ((int) $b['val']);
			});
			$need = $catTargetSpread - $spread;
			$amp = max(2, $need + mt_rand(1, 3));
			$center = ($n - 1) / 2.0;
			for ($i = 0; $i < $n; $i++) {
				$rank = $i - $center;
				$factor = ($center > 0.0) ? ($rank / $center) : 0.0;
				$delta = (int) round($factor * $amp) + mt_rand(-2, 2);
				$v = (int) $entries[$i]['val'] + $delta;
				$v = max($localMin, min($localMax, $v));
				$columns[$entries[$i]['col']] = (string) $v;
			}
		}
		return $columns;
	}

	private static function breakUpFlatAttributeClusters(array $columns, $minAttr, $maxAttr, $isYouth = false) {
		$softMin = max(1, (int) $minAttr - ($isYouth ? 16 : 13));
		$softMax = min(100, (int) $maxAttr + ($isYouth ? 20 : 16));
		$duplicateJitter = $isYouth ? 3 : 2;
		$neighborGap = $isYouth ? 2 : 1;

		foreach (self::getCategoryOrder() as $category) {
			$entries = array();
			foreach (self::getCategoryAttributes($category) as $key) {
				if (self::isExternallyManagedAttribute($key)) {
					continue;
				}
				$dbCol = self::getDbColumnForKey($key);
				if (!isset($columns[$dbCol])) {
					continue;
				}
				$entries[] = array('col' => $dbCol, 'val' => (int) $columns[$dbCol]);
			}
			if (count($entries) < 2) {
				continue;
			}

			usort($entries, function($a, $b) {
				return ((int) $a['val']) <=> ((int) $b['val']);
			});

			// 1) Break exact duplicates with directed jitter.
			$seen = array();
			for ($i = 0; $i < count($entries); $i++) {
				$v = (int) $entries[$i]['val'];
				$sameCount = isset($seen[$v]) ? (int) $seen[$v] : 0;
				if ($sameCount > 0) {
					$direction = ($i % 2 === 0) ? 1 : -1;
					$v += ($sameCount * $direction) + mt_rand(-$duplicateJitter, $duplicateJitter);
				}
				$v = max($softMin, min($softMax, $v));
				$entries[$i]['val'] = (int) $v;
				$seen[(int) $entries[$i]['val']] = isset($seen[(int) $entries[$i]['val']]) ? ((int) $seen[(int) $entries[$i]['val']] + 1) : 1;
			}

			// 2) Ensure neighbors are not effectively identical.
			usort($entries, function($a, $b) {
				return ((int) $a['val']) <=> ((int) $b['val']);
			});
			for ($i = 1; $i < count($entries); $i++) {
				$prev = (int) $entries[$i - 1]['val'];
				$cur = (int) $entries[$i]['val'];
				if (($cur - $prev) < $neighborGap) {
					$cur = $prev + $neighborGap + mt_rand(0, 1);
					$cur = min($softMax, $cur);
					$entries[$i]['val'] = (int) $cur;
				}
			}

			foreach ($entries as $entry) {
				$columns[$entry['col']] = (string) max(1, min(100, (int) $entry['val']));
			}
		}

		return $columns;
	}

	private static function applyMarketValueRoleBanding(array $columns, $positionMain, $marketValue, $isYouth = false, $youthStrengthHint = null) {
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$mv = max(0, (int) $marketValue);
		$baseFloor = self::getMarketValueBaseFloor($mv, $isYouth, $youthStrengthHint);
		$globalMin = max(1, $baseFloor - ($isYouth ? 10 : 16));

		foreach (self::getAllAttributeKeys() as $key) {
			if (self::isExternallyManagedAttribute($key) || self::shouldSkipAttributeForMainPosition($key, $p)) {
				continue;
			}
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) {
				continue;
			}
			$v = (int) $columns[$dbCol];
			if ($v < $globalMin) {
				$columns[$dbCol] = (string) min(100, $globalMin + mt_rand(0, 3));
			}
		}

		$role = self::getRoleGroupForPosition($p);
		$primaryFloors = array();
		$oppositeCaps = array();
		if ($role === 'attacker') {
			$primaryFloors = array(
				'abschluss' => $baseFloor + 8,
				'positionierung' => $baseFloor + 7,
				'kaltschnaeuzigkeit' => $baseFloor + 7,
				'chancenverwertung' => $baseFloor + 8,
				'abschluss_unter_druck' => $baseFloor + 6
			);
			$oppositeCaps = array('defensive' => $baseFloor + 4);
		} elseif ($role === 'defender') {
			$primaryFloors = array(
				'zweikampf' => $baseFloor + 8,
				'tackling' => $baseFloor + 8,
				'stellungsspiel' => $baseFloor + 8,
				'antizipation' => $baseFloor + 7,
				'defensivverhalten' => $baseFloor + 7,
				'balleroberung' => $baseFloor + 7,
				'abfangverhalten' => $baseFloor + 7
			);
			$oppositeCaps = array('offensive' => $baseFloor + 4);
		} elseif ($role === 'midfield') {
			$primaryFloors = array(
				'passspiel_kurz' => $baseFloor + 6,
				'passspiel_lang' => $baseFloor + 6,
				'passgenauigkeit' => $baseFloor + 7,
				'uebersicht' => $baseFloor + 6,
				'spielintelligenz' => $baseFloor + 6,
				'entscheidungsverhalten' => $baseFloor + 5,
				'technik' => $baseFloor + 5
			);
		}

		foreach ($primaryFloors as $key => $floor) {
			if (self::isExternallyManagedAttribute($key) || self::shouldSkipAttributeForMainPosition($key, $p)) {
				continue;
			}
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) {
				continue;
			}
			$v = (int) $columns[$dbCol];
			if ($v < $floor) {
				$columns[$dbCol] = (string) min(100, $floor + mt_rand(0, 2));
			}
		}

		foreach ($oppositeCaps as $category => $cap) {
			foreach (self::getCategoryAttributes($category) as $key) {
				if (self::isExternallyManagedAttribute($key) || self::shouldSkipAttributeForMainPosition($key, $p)) {
					continue;
				}
				$dbCol = self::getDbColumnForKey($key);
				if (!isset($columns[$dbCol])) {
					continue;
				}
				$v = (int) $columns[$dbCol];
				if ($v > $cap) {
					$columns[$dbCol] = (string) max(1, $cap - mt_rand(0, 2));
				}
			}
		}

		// Ensure IV does not end up unrealistically slow at high market value.
		if ($p === 'IV' && !$isYouth && $mv >= 50000000) {
			$ivTempoFloor = 64;
			$ivReactionFloor = 60;
			if ($mv >= 140000000) {
				$ivTempoFloor = 76;
				$ivReactionFloor = 72;
			} elseif ($mv >= 120000000) {
				$ivTempoFloor = 73;
				$ivReactionFloor = 69;
			} elseif ($mv >= 90000000) {
				$ivTempoFloor = 70;
				$ivReactionFloor = 66;
			} elseif ($mv >= 70000000) {
				$ivTempoFloor = 67;
				$ivReactionFloor = 63;
			}
			$ivTempoKeys = array('antritt', 'schnelligkeit', 'beschleunigung', 'tempowechsel');
			foreach ($ivTempoKeys as $key) {
				$dbCol = self::getDbColumnForKey($key);
				if (!isset($columns[$dbCol])) {
					continue;
				}
				$v = (int) $columns[$dbCol];
				if ($v < $ivTempoFloor) {
					$columns[$dbCol] = (string) min(100, $ivTempoFloor + mt_rand(0, 3));
				}
			}
			$reactionCol = self::getDbColumnForKey('reaktionsgeschwindigkeit');
			if (isset($columns[$reactionCol]) && (int) $columns[$reactionCol] < $ivReactionFloor) {
				$columns[$reactionCol] = (string) min(100, $ivReactionFloor + mt_rand(0, 2));
			}
		}

		// Ensure top midfielders have a healthy all-around category mix.
		if ($role === 'midfield' && !$isYouth && $mv >= 50000000) {
			$midMixFloor = 60;
			if ($mv >= 120000000) {
				$midMixFloor = 74;
			} elseif ($mv >= 90000000) {
				$midMixFloor = 69;
			} elseif ($mv >= 70000000) {
				$midMixFloor = 65;
			}
			$targetCategories = array('tempo', 'dribbling', 'offensive', 'defensive', 'physis');
			foreach ($targetCategories as $category) {
				$columns = self::ensureCategoryAverageFloor($columns, $category, $midMixFloor, $p);
			}
		}

		// Elite attackers/wingers need explosive tempo profile.
		if (in_array($p, array('LS', 'RS', 'MS', 'LM', 'RM'), true) && !$isYouth && $mv >= 50000000) {
			$attTempoFloor = 64;
			if ($mv >= 140000000) {
				$attTempoFloor = 74;
			} elseif ($mv >= 100000000) {
				$attTempoFloor = 70;
			} elseif ($mv >= 70000000) {
				$attTempoFloor = 67;
			}
			$tempoKeys = array('antritt', 'schnelligkeit', 'beschleunigung', 'reaktionsgeschwindigkeit', 'tempowechsel');
			foreach ($tempoKeys as $key) {
				$dbCol = self::getDbColumnForKey($key);
				if (!isset($columns[$dbCol])) {
					continue;
				}
				$v = (int) $columns[$dbCol];
				if ($v < $attTempoFloor) {
					$columns[$dbCol] = (string) min(100, $attTempoFloor + mt_rand(0, 3));
				}
			}
		}

		return $columns;
	}

	private static function ensureCategoryAverageFloor(array $columns, $category, $floor, $positionMain = '') {
		$keys = self::getCategoryAttributes($category);
		if (!count($keys)) {
			return $columns;
		}

		$sum = 0;
		$count = 0;
		$active = array();
		foreach ($keys as $key) {
			if (self::isExternallyManagedAttribute($key) || self::shouldSkipAttributeForMainPosition($key, $positionMain)) {
				continue;
			}
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) {
				continue;
			}
			$val = (int) $columns[$dbCol];
			$sum += $val;
			$count++;
			$active[] = array('col' => $dbCol, 'val' => $val);
		}
		if ($count < 1) {
			return $columns;
		}

		for ($pass = 0; $pass < 3; $pass++) {
			$sum = 0;
			foreach ($active as $entry) {
				$sum += (int) $columns[$entry['col']];
			}
			$avg = (int) round($sum / $count);
			$need = (int) $floor - $avg;
			if ($need <= 0) {
				break;
			}
			foreach ($active as $entry) {
				$cur = (int) $columns[$entry['col']];
				$boost = (int) ceil($need * 0.9) + mt_rand(0, 2);
				$columns[$entry['col']] = (string) min(100, $cur + $boost);
			}
		}

		return $columns;
	}

	private static function getMarketValueBaseFloor($marketValue, $isYouth = false, $youthStrengthHint = null) {
		$mv = max(0, (int) $marketValue);
		if ($isYouth) {
			$mvBased = 42;
			if ($mv >= 25000000) {
				$mvBased = 60;
			} elseif ($mv >= 10000000) {
				$mvBased = 54;
			} elseif ($mv >= 3000000) {
				$mvBased = 48;
			}
			if ($youthStrengthHint !== null && (int) $youthStrengthHint > 0) {
				$s = max(1, min(99, (int) $youthStrengthHint));
				$fromStrength = max(1, min(76, (int) round($s * 0.62 + 4)));
				return min($mvBased, $fromStrength);
			}
			return $mvBased;
		}
		if ($mv < 5000000) return 42;
		if ($mv < 20000000) return 50;
		if ($mv < 50000000) return 58;
		if ($mv < 80000000) return 66;
		if ($mv < 120000000) return 72;
		return 78;
	}

	private static function getRoleGroupForPosition($positionMain) {
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		if (in_array($p, array('LS', 'RS', 'MS', 'OM'), true)) {
			return 'attacker';
		}
		if (in_array($p, array('IV', 'LV', 'RV', 'DM'), true)) {
			return 'defender';
		}
		if (in_array($p, array('ZM', 'LM', 'RM'), true)) {
			return 'midfield';
		}
		return 'other';
	}

	private static function applyPositionSpecificQualityBands(array $columns, $positionMain, $marketValue, $isYouth = false) {
		if ($isYouth) {
			return $columns;
		}

		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$mv = max(0, (int) $marketValue);
		if ($mv < 20000000) {
			return $columns;
		}

		$profileFloor = 62;
		$categoryFloor = 58;
		if ($mv >= 140000000) {
			$profileFloor = 88;
			$categoryFloor = 80;
		} elseif ($mv >= 100000000) {
			$profileFloor = 82;
			$categoryFloor = 74;
		} elseif ($mv >= 70000000) {
			$profileFloor = 76;
			$categoryFloor = 68;
		} elseif ($mv >= 50000000) {
			$profileFloor = 71;
			$categoryFloor = 63;
		}

		$coreByPosition = array(
			'T' => array('reaktionsgeschwindigkeit', 'stellungsspiel', 'strafraumbeherrschung'),
			'IV' => array('zweikampf', 'tackling', 'stellungsspiel', 'antizipation'),
			'LV' => array('schnelligkeit', 'antritt', 'tackling', 'stellungsspiel'),
			'RV' => array('schnelligkeit', 'antritt', 'tackling', 'stellungsspiel'),
			'DM' => array('balleroberung', 'zweikampf', 'stellungsspiel', 'passspiel_kurz'),
			'ZM' => array('passspiel_lang', 'passgenauigkeit', 'uebersicht', 'spielintelligenz'),
			'OM' => array('kreativitaet', 'steilpaesse', 'dribbling', 'abschluss_unter_druck'),
			'LM' => array('schnelligkeit', 'dribbling', 'flankenpraezision', 'ausdauer'),
			'RM' => array('schnelligkeit', 'dribbling', 'flankenpraezision', 'ausdauer'),
			'LS' => array('abschluss', 'abschluss_unter_druck', 'dribbling', 'schnelligkeit'),
			'RS' => array('abschluss', 'abschluss_unter_druck', 'dribbling', 'schnelligkeit'),
			'MS' => array('abschluss', 'chancenverwertung', 'positionierung', 'kaltschnaeuzigkeit'),
		);
		$categoryMixByPosition = array(
			'T' => array('defensive', 'physis', 'passen'),
			'IV' => array('defensive', 'physis', 'tempo'),
			'LV' => array('tempo', 'defensive', 'passen'),
			'RV' => array('tempo', 'defensive', 'passen'),
			'DM' => array('defensive', 'passen', 'physis'),
			'ZM' => array('passen', 'dribbling', 'defensive', 'tempo', 'physis'),
			'OM' => array('offensive', 'passen', 'dribbling', 'tempo'),
			'LM' => array('tempo', 'dribbling', 'passen', 'offensive'),
			'RM' => array('tempo', 'dribbling', 'passen', 'offensive'),
			'LS' => array('offensive', 'tempo', 'dribbling'),
			'RS' => array('offensive', 'tempo', 'dribbling'),
			'MS' => array('offensive', 'tempo', 'physis'),
		);

		$profileKeys = self::getPositionProfile($p);
		$coreKeys = isset($coreByPosition[$p]) ? $coreByPosition[$p] : array();
		foreach ($profileKeys as $key) {
			if (self::isExternallyManagedAttribute($key) || self::shouldSkipAttributeForMainPosition($key, $p)) {
				continue;
			}
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) {
				continue;
			}
			$floor = in_array($key, $coreKeys, true) ? ($profileFloor + 2) : $profileFloor;
			$v = (int) $columns[$dbCol];
			if ($v < $floor) {
				$columns[$dbCol] = (string) min(100, $floor + mt_rand(0, 2));
			}
		}

		$targetCats = isset($categoryMixByPosition[$p]) ? $categoryMixByPosition[$p] : array();
		foreach ($targetCats as $cat) {
			$columns = self::ensureCategoryAverageFloor($columns, $cat, $categoryFloor, $p);
		}

		return $columns;
	}

	private static function applyEliteAttackerQualityFloor(array $columns, $positionMain, $marketValue, $isYouth = false) {
		if ($isYouth) {
			return $columns;
		}

		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$isAttackerRole = in_array($p, array('MS', 'LS', 'RS', 'OM'), true);
		if (!$isAttackerRole) {
			return $columns;
		}

		$mv = max(0, (int) $marketValue);
		if ($mv < 35000000) {
			return $columns;
		}

		$baseFloor = 64;
		if ($mv >= 140000000) {
			$baseFloor = 78;
		} elseif ($mv >= 100000000) {
			$baseFloor = 74;
		} elseif ($mv >= 70000000) {
			$baseFloor = 70;
		} elseif ($mv >= 50000000) {
			$baseFloor = 67;
		}

		$primary = array(
			'abschluss' => $baseFloor + 2,
			'positionierung' => $baseFloor + 1,
			'kaltschnaeuzigkeit' => $baseFloor + 1,
			'chancenverwertung' => $baseFloor + 2,
			'abschluss_unter_druck' => $baseFloor
		);
		$secondary = array(
			'offensivlaufwege' => $baseFloor,
			'abschluss_distanz' => $baseFloor - 1,
			'schusskraft' => $baseFloor - 2
		);

		foreach ($primary as $key => $floor) {
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) {
				continue;
			}
			$current = (int) $columns[$dbCol];
			if ($current < $floor) {
				$columns[$dbCol] = (string) min(100, $floor + mt_rand(0, 2));
			}
		}
		foreach ($secondary as $key => $floor) {
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) {
				continue;
			}
			$current = (int) $columns[$dbCol];
			if ($current < $floor) {
				$columns[$dbCol] = (string) min(100, $floor + mt_rand(0, 3));
			}
		}

		return $columns;
	}

	private static function applyEliteTierNormalization(array $columns, $positionMain, $marketValue, $isYouth = false) {
		if ($isYouth) {
			return $columns;
		}

		$mv = max(0, (int) $marketValue);
		if ($mv < 80000000) {
			return $columns;
		}

		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$profile = self::getPositionWeightProfile($p);
		$attrWeights = isset($profile['attributes']) ? (array) $profile['attributes'] : array();

		$globalFloor = 64;
		$midFloor = 72;
		$topFloor = 78;
		$catFloor = 68;
		if ($mv >= 160000000) {
			$globalFloor = 76;
			$midFloor = 84;
			$topFloor = 90;
			$catFloor = 80;
		} elseif ($mv >= 140000000) {
			$globalFloor = 72;
			$midFloor = 80;
			$topFloor = 86;
			$catFloor = 76;
		} elseif ($mv >= 120000000) {
			$globalFloor = 69;
			$midFloor = 77;
			$topFloor = 83;
			$catFloor = 73;
		} elseif ($mv >= 100000000) {
			$globalFloor = 66;
			$midFloor = 74;
			$topFloor = 80;
			$catFloor = 70;
		}

		$weighted = array();
		foreach (self::getAllAttributeKeys() as $key) {
			if (self::isExternallyManagedAttribute($key) || self::shouldSkipAttributeForMainPosition($key, $p)) {
				continue;
			}
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) {
				continue;
			}
			$w = isset($attrWeights[$key]) ? (float) $attrWeights[$key] : 0.0;
			$weighted[] = array(
				'key' => $key,
				'col' => $dbCol,
				'w' => $w
			);
			if ((int) $columns[$dbCol] < $globalFloor) {
				$columns[$dbCol] = (string) min(100, $globalFloor + mt_rand(0, 2));
			}
		}
		if (!count($weighted)) {
			return $columns;
		}

		usort($weighted, function($a, $b) {
			if ((float) $a['w'] === (float) $b['w']) return 0;
			return ((float) $a['w'] < (float) $b['w']) ? 1 : -1;
		});

		$topCount = min(9, count($weighted));
		$midCount = min(18, count($weighted));
		for ($i = 0; $i < $midCount; $i++) {
			$col = (string) $weighted[$i]['col'];
			$target = ($i < $topCount) ? $topFloor : $midFloor;
			$cur = (int) $columns[$col];
			if ($cur < $target) {
				$columns[$col] = (string) min(100, $target + mt_rand(0, 2));
			}
		}

		foreach (self::$CATEGORY_ORDER as $category) {
			$cw = isset($profile['categories'][$category]) ? (float) $profile['categories'][$category] : 0.0;
			if ($cw >= 0.05) {
				$columns = self::ensureCategoryAverageFloor($columns, $category, $catFloor, $p);
			}
		}
		$extraEliteCategoriesByPosition = array(
			'LS' => array('passen'),
			'RS' => array('passen'),
			'LM' => array('passen'),
			'RM' => array('passen'),
			'OM' => array('tempo'),
			'ZM' => array('tempo', 'offensive'),
			'DM' => array('tempo'),
			'IV' => array('tempo')
		);
		if (isset($extraEliteCategoriesByPosition[$p])) {
			foreach ($extraEliteCategoriesByPosition[$p] as $extraCat) {
				$columns = self::ensureCategoryAverageFloor($columns, $extraCat, $catFloor, $p);
			}
		}

		return $columns;
	}

	private static function applyShowcaseQualityLock(array $columns, $positionMain, $marketValue, array $input = array(), $isYouth = false) {
		if ($isYouth) {
			return $columns;
		}
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$mv = max(0, (int) $marketValue);
		$baseStrength = self::resolveInputBaseStrength($input, $mv, $isYouth);
		$quality = max($baseStrength, self::getMarketValueBaseFloor($mv, $isYouth) + 8);
		if ($mv < 60000000 && $quality < 72) {
			return $columns;
		}

		$globalFloor = 62;
		$coreFloor = 72;
		$catFloor = 66;
		if ($mv >= 140000000 || $quality >= 82) {
			$globalFloor = 72;
			$coreFloor = 84;
			$catFloor = 76;
		} elseif ($mv >= 100000000 || $quality >= 77) {
			$globalFloor = 68;
			$coreFloor = 80;
			$catFloor = 72;
		}

		foreach (self::getAllAttributeKeys() as $key) {
			if (self::isExternallyManagedAttribute($key) || self::shouldSkipAttributeForMainPosition($key, $p)) {
				continue;
			}
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) {
				continue;
			}
			if ((int) $columns[$dbCol] < $globalFloor) {
				$columns[$dbCol] = (string) min(100, $globalFloor + mt_rand(0, 2));
			}
		}

		$coreByPosition = array(
			'T' => array('reaktionsgeschwindigkeit', 'stellungsspiel', 'strafraumbeherrschung'),
			'IV' => array('zweikampf', 'tackling', 'stellungsspiel', 'antizipation', 'schnelligkeit', 'beschleunigung'),
			'LV' => array('schnelligkeit', 'antritt', 'tackling', 'zweikampf', 'defensivlaufwege'),
			'RV' => array('schnelligkeit', 'antritt', 'tackling', 'zweikampf', 'defensivlaufwege'),
			'DM' => array('balleroberung', 'zweikampf', 'stellungsspiel', 'passgenauigkeit', 'pressingresistenz'),
			'ZM' => array('passspiel_kurz', 'passspiel_lang', 'passgenauigkeit', 'uebersicht', 'spielintelligenz'),
			'OM' => array('dribbling', 'technik', 'kreativitaet', 'uebersicht', 'abschluss_unter_druck'),
			'LM' => array('schnelligkeit', 'antritt', 'dribbling', 'technik', 'flankenpraezision', 'passgenauigkeit'),
			'RM' => array('schnelligkeit', 'antritt', 'dribbling', 'technik', 'flankenpraezision', 'passgenauigkeit'),
			'LS' => array('abschluss', 'dribbling', 'schnelligkeit', 'antritt', 'chancenverwertung', 'offensivlaufwege'),
			'RS' => array('abschluss', 'dribbling', 'schnelligkeit', 'antritt', 'chancenverwertung', 'offensivlaufwege'),
			'MS' => array('abschluss', 'positionierung', 'kaltschnaeuzigkeit', 'chancenverwertung', 'abschluss_unter_druck'),
		);
		if (isset($coreByPosition[$p])) {
			foreach ($coreByPosition[$p] as $key) {
				$columns = self::setAttributeFloor($columns, $key, $coreFloor);
			}
		}

		$catByRole = array(
			'attacker' => array('offensive', 'tempo', 'dribbling', 'passen'),
			'defender' => array('defensive', 'physis', 'tempo', 'passen'),
			'midfield' => array('passen', 'dribbling', 'tempo', 'defensive', 'offensive'),
			'other' => array('tempo', 'dribbling', 'passen'),
		);
		$role = self::getRoleGroupForPosition($p);
		$cats = isset($catByRole[$role]) ? $catByRole[$role] : $catByRole['other'];
		foreach ($cats as $cat) {
			$columns = self::ensureCategoryAverageFloor($columns, $cat, $catFloor, $p);
		}

		if ($role === 'attacker') {
			$columns = self::capCategoryAverage($columns, 'defensive', max(58, $catFloor - 8), $p);
		} elseif ($role === 'defender') {
			$columns = self::capCategoryAverage($columns, 'offensive', max(58, $catFloor - 8), $p);
		}

		return $columns;
	}

	private static function setAttributeFloor(array $columns, $key, $floor) {
		if (self::isExternallyManagedAttribute($key)) {
			return $columns;
		}
		$dbCol = self::getDbColumnForKey($key);
		if (!isset($columns[$dbCol])) {
			return $columns;
		}
		$v = (int) $columns[$dbCol];
		if ($v < (int) $floor) {
			$columns[$dbCol] = (string) min(100, (int) $floor + mt_rand(0, 2));
		}
		return $columns;
	}

	private static function capAttributeCeiling(array $columns, $key, $ceiling) {
		if (self::isExternallyManagedAttribute($key)) {
			return $columns;
		}
		$dbCol = self::getDbColumnForKey($key);
		if (!isset($columns[$dbCol])) {
			return $columns;
		}
		$v = (int) $columns[$dbCol];
		if ($v > (int) $ceiling) {
			$columns[$dbCol] = (string) max(1, min(100, (int) $ceiling));
		}
		return $columns;
	}

	private static function applyStrengthRealityCaps(array $columns, $positionMain, $marketValue, array $input = array(), $isYouth = false) {
		$mv = max(0, (int) $marketValue);
		$strength = (int) self::resolveInputBaseStrength($input, $mv, $isYouth);
		if ($strength < 1) {
			return $columns;
		}
		$mvBonus = 0;
		if ($isYouth) {
			if ($mv >= 25000000) {
				$mvBonus = 2;
			} elseif ($mv >= 8000000) {
				$mvBonus = 1;
			}
		} else {
			if ($mv >= 140000000) {
				$mvBonus = 4;
			} elseif ($mv >= 100000000) {
				$mvBonus = 3;
			} elseif ($mv >= 70000000) {
				$mvBonus = 2;
			} elseif ($mv >= 35000000) {
				$mvBonus = 1;
			}
		}
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$role = self::getRoleGroupForPosition($p);
		if ($role === 'defender') {
			$defCap = min(93, $strength + 11 + $mvBonus);
			$passCap = min(92, $strength + 13 + $mvBonus);
			$tempoCap = min(92, $strength + 14 + $mvBonus);
			$physCap = min(93, $strength + 14 + $mvBonus);
			$offCap = min(84, $strength + 7 + $mvBonus);
			$columns = self::capCategoryAverage($columns, 'defensive', $defCap, $p);
			$columns = self::capCategoryAverage($columns, 'passen', $passCap, $p);
			$columns = self::capCategoryAverage($columns, 'tempo', $tempoCap, $p);
			$columns = self::capCategoryAverage($columns, 'physis', $physCap, $p);
			$columns = self::capCategoryAverage($columns, 'offensive', $offCap, $p);
			foreach (array('zweikampf', 'tackling', 'stellungsspiel', 'antizipation', 'abfangverhalten', 'defensivverhalten', 'defensivlaufwege') as $k) {
				$columns = self::capAttributeCeiling($columns, $k, min(96, $strength + 16 + $mvBonus));
			}
		} elseif ($role === 'midfield') {
			$passCap = min(94, $strength + 14 + $mvBonus);
			$dribCap = min(93, $strength + 13 + $mvBonus);
			$tempoCap = min(92, $strength + 12 + $mvBonus);
			$defCap = min(90, $strength + 11 + $mvBonus);
			$offCap = min(91, $strength + 12 + $mvBonus);
			$columns = self::capCategoryAverage($columns, 'passen', $passCap, $p);
			$columns = self::capCategoryAverage($columns, 'dribbling', $dribCap, $p);
			$columns = self::capCategoryAverage($columns, 'tempo', $tempoCap, $p);
			$columns = self::capCategoryAverage($columns, 'defensive', $defCap, $p);
			$columns = self::capCategoryAverage($columns, 'offensive', $offCap, $p);
			foreach (array('passspiel_kurz', 'passspiel_lang', 'passgenauigkeit', 'uebersicht', 'spielintelligenz', 'entscheidungsverhalten') as $k) {
				$columns = self::capAttributeCeiling($columns, $k, min(96, $strength + 17 + $mvBonus));
			}
		} elseif ($role === 'attacker') {
			// Keep attackers strong in offense, but still anchored to real base strength.
			$offCap = min(95, $strength + 15 + $mvBonus);
			$tempoCap = min(94, $strength + 14 + $mvBonus);
			$dribCap = min(95, $strength + 15 + $mvBonus);
			$passCap = min(91, $strength + 11 + $mvBonus);
			$defCap = min(80, $strength + 5 + $mvBonus);
			$physCap = min(90, $strength + 10 + $mvBonus);
			$columns = self::capCategoryAverage($columns, 'offensive', $offCap, $p);
			$columns = self::capCategoryAverage($columns, 'tempo', $tempoCap, $p);
			$columns = self::capCategoryAverage($columns, 'dribbling', $dribCap, $p);
			$columns = self::capCategoryAverage($columns, 'passen', $passCap, $p);
			$columns = self::capCategoryAverage($columns, 'defensive', $defCap, $p);
			$columns = self::capCategoryAverage($columns, 'physis', $physCap, $p);
			foreach (array('abschluss', 'schusskraft', 'positionierung', 'kaltschnaeuzigkeit', 'chancenverwertung', 'abschluss_distanz', 'abschluss_unter_druck', 'offensivlaufwege') as $k) {
				$columns = self::capAttributeCeiling($columns, $k, min(97, $strength + 19 + $mvBonus));
			}
		} elseif ($p === 'T') {
			// Goalkeepers should not look like elite outfielders at low base strength.
			$defCap = min(92, $strength + 13 + $mvBonus);
			$passCap = min(88, $strength + 9 + $mvBonus);
			$tempoCap = min(84, $strength + 7 + $mvBonus);
			$offCap = min(72, $strength + 3 + $mvBonus);
			$physCap = min(89, $strength + 10 + $mvBonus);
			$columns = self::capCategoryAverage($columns, 'defensive', $defCap, $p);
			$columns = self::capCategoryAverage($columns, 'passen', $passCap, $p);
			$columns = self::capCategoryAverage($columns, 'tempo', $tempoCap, $p);
			$columns = self::capCategoryAverage($columns, 'offensive', $offCap, $p);
			$columns = self::capCategoryAverage($columns, 'physis', $physCap, $p);
			foreach (array('stellungsspiel', 'reaktionsgeschwindigkeit', 'strafraumbeherrschung', 'konzentration', 'abschlaege', 'kommunikation') as $k) {
				$columns = self::capAttributeCeiling($columns, $k, min(95, $strength + 16 + $mvBonus));
			}
		}
		return $columns;
	}

	private static function capCategoryAverage(array $columns, $category, $maxAvg, $positionMain = '') {
		$keys = self::getCategoryAttributes($category);
		$active = array();
		$sum = 0;
		foreach ($keys as $key) {
			if (self::isExternallyManagedAttribute($key) || self::shouldSkipAttributeForMainPosition($key, $positionMain)) {
				continue;
			}
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) {
				continue;
			}
			$active[] = $dbCol;
			$sum += (int) $columns[$dbCol];
		}
		$count = count($active);
		if ($count < 1) {
			return $columns;
		}
		$avg = $sum / $count;
		if ($avg <= (float) $maxAvg) {
			return $columns;
		}
		$delta = (int) ceil($avg - (float) $maxAvg);
		foreach ($active as $col) {
			$columns[$col] = (string) max(1, (int) $columns[$col] - $delta - mt_rand(0, 1));
		}
		return $columns;
	}

	private static function resolveInputBaseStrength(array $input, $marketValue, $isYouth = false) {
		if (isset($input['base_strength']) && (int) $input['base_strength'] > 0) {
			return (int) $input['base_strength'];
		}
		if (isset($input['strength']) && (int) $input['strength'] > 0) {
			return (int) $input['strength'];
		}
		if (isset($input['w_staerke']) && (int) $input['w_staerke'] > 0) {
			return (int) $input['w_staerke'];
		}
		$youthHint = ($isYouth ? self::resolveYouthGlobalAnchorStrength($input, $marketValue) : null);
		$floor = self::getMarketValueBaseFloor((int) $marketValue, $isYouth, $youthHint);
		return max(1, $floor + 4);
	}

	private static function applyQualityTierRoleTemplate(array $columns, $positionMain, $marketValue, array $input = array(), $isYouth = false) {
		if ($isYouth) {
			return $columns;
		}
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$mv = max(0, (int) $marketValue);
		$quality = max(
			self::resolveInputBaseStrength($input, $mv, false),
			self::getMarketValueBaseFloor($mv, false) + 4
		);
		if ($quality < 68 && $mv < 35000000) {
			return $columns;
		}

		$tier = 'good';
		if ($quality >= 86 || $mv >= 160000000) $tier = 'worldclass';
		else if ($quality >= 81 || $mv >= 120000000) $tier = 'elite';
		else if ($quality >= 75 || $mv >= 70000000) $tier = 'top';

		$role = self::getRoleGroupForPosition($p);
		$isWingBack = in_array($p, array('LV', 'RV'), true);
		$isWide = in_array($p, array('LM', 'RM', 'LS', 'RS'), true);

		$targetByTier = array(
			'good' => array('tempo' => 64, 'dribbling' => 63, 'offensive' => 62, 'defensive' => 62, 'passen' => 64, 'physis' => 63),
			'top' => array('tempo' => 70, 'dribbling' => 69, 'offensive' => 69, 'defensive' => 69, 'passen' => 71, 'physis' => 69),
			'elite' => array('tempo' => 76, 'dribbling' => 74, 'offensive' => 75, 'defensive' => 75, 'passen' => 77, 'physis' => 74),
			'worldclass' => array('tempo' => 82, 'dribbling' => 80, 'offensive' => 82, 'defensive' => 81, 'passen' => 83, 'physis' => 80),
		);
		$targets = $targetByTier[$tier];

		if ($role === 'attacker') {
			$targets['offensive'] += 4;
			$targets['tempo'] += 2;
			$targets['dribbling'] += 2;
			$targets['defensive'] -= 10;
		} elseif ($role === 'defender') {
			$targets['defensive'] += 5;
			$targets['physis'] += 2;
			$targets['offensive'] -= 10;
		} elseif ($role === 'midfield') {
			$targets['passen'] += 4;
			$targets['dribbling'] += 1;
			$targets['tempo'] += 1;
		}
		if ($isWingBack) {
			$targets['tempo'] += 3;
			$targets['passen'] += 2;
		}
		if ($isWide) {
			$targets['tempo'] += 2;
			$targets['dribbling'] += 2;
		}

		foreach ($targets as $cat => $floor) {
			$columns = self::ensureCategoryAverageFloor($columns, $cat, (int) $floor, $p);
		}

		$coreFloor = ($tier === 'worldclass') ? 86 : (($tier === 'elite') ? 81 : (($tier === 'top') ? 75 : 70));
		$coreByPosition = array(
			'T' => array('reaktionsgeschwindigkeit', 'stellungsspiel', 'strafraumbeherrschung'),
			'IV' => array('zweikampf', 'tackling', 'stellungsspiel', 'antizipation', 'schnelligkeit'),
			'LV' => array('schnelligkeit', 'antritt', 'tackling', 'zweikampf', 'defensivlaufwege'),
			'RV' => array('schnelligkeit', 'antritt', 'tackling', 'zweikampf', 'defensivlaufwege'),
			'DM' => array('balleroberung', 'zweikampf', 'stellungsspiel', 'passgenauigkeit', 'pressingresistenz'),
			'ZM' => array('passspiel_kurz', 'passspiel_lang', 'passgenauigkeit', 'uebersicht', 'spielintelligenz'),
			'OM' => array('dribbling', 'technik', 'kreativitaet', 'uebersicht', 'abschluss_unter_druck'),
			'LM' => array('schnelligkeit', 'antritt', 'dribbling', 'technik', 'flankenpraezision'),
			'RM' => array('schnelligkeit', 'antritt', 'dribbling', 'technik', 'flankenpraezision'),
			'LS' => array('abschluss', 'dribbling', 'schnelligkeit', 'antritt', 'chancenverwertung'),
			'RS' => array('abschluss', 'dribbling', 'schnelligkeit', 'antritt', 'chancenverwertung'),
			'MS' => array('abschluss', 'positionierung', 'kaltschnaeuzigkeit', 'chancenverwertung', 'abschluss_unter_druck')
		);
		if (isset($coreByPosition[$p])) {
			foreach ($coreByPosition[$p] as $key) {
				$columns = self::setAttributeFloor($columns, $key, $coreFloor);
			}
		}

		// Keep cross-role realism despite high quality.
		if ($role === 'attacker') {
			$columns = self::capCategoryAverage($columns, 'defensive', ($tier === 'worldclass' ? 64 : 60), $p);
		} elseif ($role === 'defender') {
			$columns = self::capCategoryAverage($columns, 'offensive', ($tier === 'worldclass' ? 64 : 60), $p);
		}

		// Final anchor: tighter coupling to market value / strength groups with variance.
		$columns = self::applyMarketValueStrengthAnchor($columns, $p, $quality, $mv, $isYouth);

		return $columns;
	}

	private static function applyMarketValueStrengthAnchor(array $columns, $positionMain, $quality, $marketValue, $isYouth = false) {
		if ($isYouth) {
			return $columns;
		}
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$role = self::getRoleGroupForPosition($p);
		$quality = max(1, (int) $quality);
		$mv = max(0, (int) $marketValue);

		$band = 'solid';
		if ($quality >= 90 || $mv >= 180000000) $band = 'worldclass_plus';
		else if ($quality >= 84 || $mv >= 120000000) $band = 'worldclass';
		else if ($quality >= 76 || $mv >= 70000000) $band = 'top';
		else if ($quality >= 68 || $mv >= 30000000) $band = 'good';

		$targetsByBand = array(
			'solid' => array('tempo' => 66, 'dribbling' => 65, 'offensive' => 65, 'defensive' => 65, 'passen' => 66, 'physis' => 66),
			'good' => array('tempo' => 71, 'dribbling' => 70, 'offensive' => 70, 'defensive' => 70, 'passen' => 72, 'physis' => 70),
			'top' => array('tempo' => 77, 'dribbling' => 76, 'offensive' => 76, 'defensive' => 76, 'passen' => 78, 'physis' => 75),
			'worldclass' => array('tempo' => 82, 'dribbling' => 81, 'offensive' => 82, 'defensive' => 82, 'passen' => 83, 'physis' => 80),
			'worldclass_plus' => array('tempo' => 85, 'dribbling' => 84, 'offensive' => 86, 'defensive' => 85, 'passen' => 86, 'physis' => 83),
		);
		$targets = $targetsByBand[$band];

		if ($role === 'attacker') {
			$targets['offensive'] += 4;
			$targets['tempo'] += 2;
			$targets['dribbling'] += 2;
			$targets['passen'] += 1;
			$targets['defensive'] -= 12;
		} elseif ($role === 'defender') {
			$targets['defensive'] += 5;
			$targets['physis'] += 3;
			$targets['offensive'] -= 12;
		} elseif ($role === 'midfield') {
			$targets['passen'] += 5;
			$targets['dribbling'] += 2;
			$targets['tempo'] += 1;
		}

		// Small random per-category variance so same tier doesn't create clones.
		foreach ($targets as $cat => $floor) {
			$targets[$cat] = (int) max(1, min(97, ((int) $floor) + mt_rand(-2, 2)));
			$columns = self::ensureCategoryAverageFloor($columns, $cat, $targets[$cat], $p);
		}

		// Preserve role separation even in elite bands.
		if ($role === 'attacker') {
			$columns = self::capCategoryAverage($columns, 'defensive', ($band === 'worldclass_plus' ? 58 : 56), $p);
		} elseif ($role === 'defender') {
			$columns = self::capCategoryAverage($columns, 'offensive', ($band === 'worldclass_plus' ? 58 : 56), $p);
		}

		return $columns;
	}

	private static function applyTopStarWowBoost(array $columns, $positionMain, $marketValue, array $input = array(), $isYouth = false) {
		if ($isYouth) {
			return $columns;
		}
		$mv = max(0, (int) $marketValue);
		$quality = (int) self::resolveInputBaseStrength($input, $mv, false);
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$role = self::getRoleGroupForPosition($p);

		// Only for true topstars.
		if ($quality < 84 && $mv < 120000000) {
			return $columns;
		}

		$tier = 'elite';
		if ($quality >= 92 || $mv >= 220000000) $tier = 'goat';
		else if ($quality >= 88 || $mv >= 170000000) $tier = 'worldclass_plus';
		else if ($quality >= 84 || $mv >= 120000000) $tier = 'worldclass';

		$categoryFloors = array(
			'elite' => array('tempo' => 80, 'dribbling' => 79, 'offensive' => 81, 'defensive' => 81, 'passen' => 81, 'physis' => 79),
			'worldclass' => array('tempo' => 84, 'dribbling' => 83, 'offensive' => 85, 'defensive' => 85, 'passen' => 85, 'physis' => 83),
			'worldclass_plus' => array('tempo' => 87, 'dribbling' => 86, 'offensive' => 88, 'defensive' => 88, 'passen' => 88, 'physis' => 86),
			'goat' => array('tempo' => 89, 'dribbling' => 88, 'offensive' => 90, 'defensive' => 90, 'passen' => 90, 'physis' => 88),
		);
		$floors = $categoryFloors[$tier];

		if ($role === 'attacker') {
			$floors['offensive'] += 4;
			$floors['tempo'] += 2;
			$floors['dribbling'] += 2;
			$floors['passen'] += 1;
			$floors['defensive'] -= 16;
			if ($tier === 'worldclass_plus' || $tier === 'goat') {
				$floors['offensive'] += 2;
				$floors['tempo'] += 1;
				$floors['dribbling'] += 1;
			}
		} elseif ($role === 'defender') {
			$floors['defensive'] += 5;
			$floors['physis'] += 3;
			$floors['offensive'] -= 16;
		} elseif ($role === 'midfield') {
			$floors['passen'] += 5;
			$floors['dribbling'] += 2;
			$floors['tempo'] += 1;
		}

		// Secondary positions add a small, realistic hybrid profile.
		$sec = isset($input['position_second']) ? PlayerAttributeDefinitionService::normalizeMainPosition((string) $input['position_second']) : '';
		$third = isset($input['position_third']) ? PlayerAttributeDefinitionService::normalizeMainPosition((string) $input['position_third']) : '';
		$hybridMap = array(
			'LV' => array('tempo' => 1, 'defensive' => 1),
			'RV' => array('tempo' => 1, 'defensive' => 1),
			'LM' => array('tempo' => 1, 'dribbling' => 1, 'passen' => 1),
			'RM' => array('tempo' => 1, 'dribbling' => 1, 'passen' => 1),
			'OM' => array('offensive' => 1, 'passen' => 1, 'dribbling' => 1),
			'DM' => array('defensive' => 1, 'passen' => 1, 'physis' => 1),
			'ZM' => array('passen' => 1, 'dribbling' => 1),
			'LS' => array('offensive' => 1, 'tempo' => 1),
			'RS' => array('offensive' => 1, 'tempo' => 1),
			'MS' => array('offensive' => 1, 'physis' => 1)
		);
		if ($sec !== '' && isset($hybridMap[$sec])) {
			foreach ($hybridMap[$sec] as $cat => $delta) {
				$floors[$cat] += $delta;
			}
		}
		if ($third !== '' && isset($hybridMap[$third])) {
			foreach ($hybridMap[$third] as $cat => $delta) {
				$floors[$cat] += (int) max(0, $delta - 1);
			}
		}

		foreach ($floors as $cat => $floor) {
			$columns = self::ensureCategoryAverageFloor($columns, $cat, (int) max(1, min(98, $floor + mt_rand(-2, 2))), $p);
		}

		$coreByPosition = array(
			'T' => array('reaktionsgeschwindigkeit', 'stellungsspiel', 'strafraumbeherrschung', 'konzentration'),
			'IV' => array('zweikampf', 'tackling', 'stellungsspiel', 'antizipation', 'defensivverhalten', 'abfangverhalten'),
			'LV' => array('schnelligkeit', 'antritt', 'tackling', 'zweikampf', 'defensivlaufwege', 'pressingresistenz'),
			'RV' => array('schnelligkeit', 'antritt', 'tackling', 'zweikampf', 'defensivlaufwege', 'pressingresistenz'),
			'DM' => array('balleroberung', 'zweikampf', 'stellungsspiel', 'passgenauigkeit', 'pressingresistenz', 'spielintelligenz'),
			'ZM' => array('passspiel_kurz', 'passspiel_lang', 'passgenauigkeit', 'uebersicht', 'spielintelligenz', 'entscheidungsverhalten'),
			'OM' => array('dribbling', 'technik', 'kreativitaet', 'uebersicht', 'abschluss_unter_druck', 'chancenverwertung'),
			'LM' => array('schnelligkeit', 'antritt', 'dribbling', 'technik', 'flankenpraezision', 'ballkontrolle'),
			'RM' => array('schnelligkeit', 'antritt', 'dribbling', 'technik', 'flankenpraezision', 'ballkontrolle'),
			'LS' => array('abschluss', 'dribbling', 'schnelligkeit', 'antritt', 'chancenverwertung', 'kaltschnaeuzigkeit'),
			'RS' => array('abschluss', 'dribbling', 'schnelligkeit', 'antritt', 'chancenverwertung', 'kaltschnaeuzigkeit'),
			'MS' => array('abschluss', 'positionierung', 'kaltschnaeuzigkeit', 'chancenverwertung', 'abschluss_unter_druck', 'offensivlaufwege')
		);
		$coreFloorByTier = array('elite' => 85, 'worldclass' => 89, 'worldclass_plus' => 92, 'goat' => 94);
		$coreFloor = $coreFloorByTier[$tier];
		if (isset($coreByPosition[$p])) {
			foreach ($coreByPosition[$p] as $key) {
				// Intentionally skip attributes that use separate systems.
				if ($key === 'kopfballstaerke' || $key === 'sprungkraft' || $key === 'elfmeter_schuetze') {
					continue;
				}
				$columns = self::setAttributeFloor($columns, $key, $coreFloor + mt_rand(-1, 1));
			}
		}

		// Role-wide WOW layer for top tiers (not only attackers).
		$roleWowFloorByTier = array('elite' => 84, 'worldclass' => 87, 'worldclass_plus' => 90, 'goat' => 92);
		$roleWowFloor = (int) $roleWowFloorByTier[$tier];
		$roleWowKeys = array(
			'attacker' => array('abschluss', 'chancenverwertung', 'positionierung', 'dribbling', 'schnelligkeit', 'antritt'),
			'midfield' => array('passspiel_kurz', 'passspiel_lang', 'passgenauigkeit', 'uebersicht', 'spielintelligenz', 'entscheidungsverhalten'),
			'defender' => array('zweikampf', 'tackling', 'stellungsspiel', 'antizipation', 'abfangverhalten', 'defensivverhalten'),
			'goalkeeper' => array('reaktionsgeschwindigkeit', 'stellungsspiel', 'strafraumbeherrschung', 'konzentration', 'eins_gegen_eins_offensiv')
		);
		if (isset($roleWowKeys[$role])) {
			foreach ($roleWowKeys[$role] as $wowKey) {
				$columns = self::setAttributeFloor($columns, $wowKey, $roleWowFloor + mt_rand(-1, 1));
			}
		}

		// Extra position polish for absolute superstars.
		if ($tier === 'worldclass_plus' || $tier === 'goat') {
			$positionWowKeys = array(
				'T' => array('reaktionsgeschwindigkeit', 'stellungsspiel', 'strafraumbeherrschung', 'konzentration', 'kommunikation'),
				'IV' => array('zweikampf', 'tackling', 'stellungsspiel', 'antizipation', 'defensivverhalten', 'abfangverhalten'),
				'LV' => array('schnelligkeit', 'antritt', 'tackling', 'zweikampf', 'defensivlaufwege', 'pressingresistenz'),
				'RV' => array('schnelligkeit', 'antritt', 'tackling', 'zweikampf', 'defensivlaufwege', 'pressingresistenz'),
				'DM' => array('balleroberung', 'zweikampf', 'stellungsspiel', 'passgenauigkeit', 'spielintelligenz', 'pressingresistenz'),
				'ZM' => array('passspiel_kurz', 'passspiel_lang', 'passgenauigkeit', 'uebersicht', 'spielintelligenz', 'entscheidungsverhalten'),
				'OM' => array('dribbling', 'technik', 'kreativitaet', 'uebersicht', 'abschluss_unter_druck', 'chancenverwertung'),
				'LM' => array('schnelligkeit', 'antritt', 'dribbling', 'technik', 'flankenpraezision', 'ballkontrolle'),
				'RM' => array('schnelligkeit', 'antritt', 'dribbling', 'technik', 'flankenpraezision', 'ballkontrolle'),
				'LS' => array('abschluss', 'dribbling', 'schnelligkeit', 'antritt', 'chancenverwertung', 'kaltschnaeuzigkeit'),
				'RS' => array('abschluss', 'dribbling', 'schnelligkeit', 'antritt', 'chancenverwertung', 'kaltschnaeuzigkeit'),
				'MS' => array('abschluss', 'positionierung', 'kaltschnaeuzigkeit', 'chancenverwertung', 'abschluss_unter_druck', 'offensivlaufwege')
			);
			if (isset($positionWowKeys[$p])) {
				$bonusFloor = ($tier === 'goat') ? 93 : 91;
				foreach ($positionWowKeys[$p] as $wowKey) {
					if ($wowKey === 'kopfballstaerke' || $wowKey === 'sprungkraft' || $wowKey === 'elfmeter_schuetze') {
						continue;
					}
					$columns = self::setAttributeFloor($columns, $wowKey, $bonusFloor + mt_rand(-1, 1));
				}
			}
		}

		// Ultra-elite polish for very expensive players: role-aware +2 details.
		if ($mv >= 180000000 || $quality >= 91) {
			$eliteRolePolish = array(
				'attacker' => array('passgenauigkeit', 'ballverteilung'),
				'midfield' => array('kreativitaet', 'spielintelligenz'),
				'defender' => array('passgenauigkeit', 'pressingresistenz'),
				'goalkeeper' => array('kommunikation', 'abschlaege')
			);
			if (isset($eliteRolePolish[$role])) {
				foreach ($eliteRolePolish[$role] as $k) {
					$columns = self::setAttributeFloor($columns, $k, 82 + mt_rand(0, 2));
				}
			}

			// Keep your winger/OM idea as an extra attacker polish.
			$isCreativeSideRole = ($sec === 'LM' || $sec === 'RM' || $sec === 'OM' || $third === 'LM' || $third === 'RM' || $third === 'OM');
			if ($role === 'attacker' && $isCreativeSideRole) {
				$columns = self::setAttributeFloor($columns, 'passgenauigkeit', 84 + mt_rand(0, 2));
				$columns = self::setAttributeFloor($columns, 'ballverteilung', 83 + mt_rand(0, 2));
				$columns = self::setAttributeFloor($columns, 'kreativitaet', 84 + mt_rand(0, 2));
			}
		}

		// Small polish for elite playmakers and top-level physical baseline.
		$ballDistributionFloorByTier = array('elite' => 76, 'worldclass' => 80, 'worldclass_plus' => 83, 'goat' => 85);
		$ballFloor = (int) $ballDistributionFloorByTier[$tier];
		if ($role === 'midfield') {
			$ballFloor += 2;
		} elseif ($role === 'attacker') {
			$ballFloor += 1;
		}
		$columns = self::setAttributeFloor($columns, 'ballverteilung', $ballFloor + mt_rand(-1, 1));

		$physFloorByTier = array('elite' => 74, 'worldclass' => 78, 'worldclass_plus' => 81, 'goat' => 83);
		$physFloor = (int) $physFloorByTier[$tier];
		$columns = self::setAttributeFloor($columns, 'ausdauer', $physFloor + mt_rand(-1, 1));
		$columns = self::setAttributeFloor($columns, 'belastbarkeit', $physFloor + mt_rand(-1, 1));
		$columns = self::setAttributeFloor($columns, 'koerperbalance', $physFloor + mt_rand(-1, 1));
		if ($role === 'defender') {
			$columns = self::setAttributeFloor($columns, 'robustheit', $physFloor + 1 + mt_rand(-1, 1));
		} else {
			$columns = self::setAttributeFloor($columns, 'robustheit', $physFloor + mt_rand(-1, 1));
		}

		if ($role === 'attacker') {
			$columns = self::capCategoryAverage($columns, 'defensive', 58, $p);
		} elseif ($role === 'defender') {
			$columns = self::capCategoryAverage($columns, 'offensive', 58, $p);
		}

		return $columns;
	}

	private static function getDnaBandProfile($marketValue, $maxAttr, $isYouth = false) {
		$maxAttr = (int) $maxAttr;
		if ($isYouth) {
			return array('target_spread' => 18, 'micro_amp' => 6);
		}
		if ($maxAttr >= 90) {
			return array('target_spread' => 16, 'micro_amp' => 4);
		}
		if ($maxAttr >= 80) {
			return array('target_spread' => 14, 'micro_amp' => 4);
		}
		return array('target_spread' => 13, 'micro_amp' => 4);
	}

	private static function stabilizeAroundBaseRating(array $columns, $baseRating, $minAttr, $maxAttr, $window = 15) {
		$baseRating = (int) $baseRating;
		$window = max(1, (int) $window);
		$softMin = $baseRating - $window;
		$softMax = $baseRating + $window;

		$attrCols = array();
		$sum = 0;
		foreach (self::getAllAttributeKeys() as $key) {
			if (self::isExternallyManagedAttribute($key)) {
				continue;
			}
			$dbCol = self::getDbColumnForKey($key);
			if (!isset($columns[$dbCol])) {
				continue;
			}
			$v = (int) $columns[$dbCol];
			if ($v < $softMin) $v = (int) round(($v + $softMin) / 2.0);
			if ($v > $softMax) $v = (int) round(($v + $softMax) / 2.0);
			$v = max((int) $minAttr - 12, min((int) $maxAttr + 15, $v));
			$columns[$dbCol] = (string) $v;
			$attrCols[] = $dbCol;
			$sum += $v;
		}

		$count = count($attrCols);
		if ($count < 1) {
			return $columns;
		}

		$avg = (float) $sum / $count;
		$shift = (int) round($baseRating - $avg);
		if ($shift !== 0) {
			foreach ($attrCols as $dbCol) {
				$v = (int) $columns[$dbCol] + $shift;
				$v = max((int) $minAttr - 12, min((int) $maxAttr + 15, $v));
				$columns[$dbCol] = (string) $v;
			}
		}
		return $columns;
	}

	private static function pickWeightedKey(array $weightMap, $fallbackKey) {
		$total = 0;
		foreach ($weightMap as $w) {
			$total += max(0, (int) $w);
		}
		if ($total < 1) {
			return (string) $fallbackKey;
		}
		$r = mt_rand(1, $total);
		$sum = 0;
		foreach ($weightMap as $k => $w) {
			$sum += max(0, (int) $w);
			if ($r <= $sum) {
				return (string) $k;
			}
		}
		return (string) $fallbackKey;
	}

	private static function pickArchetypeIdForPosition($positionMain) {
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$lib = self::getArchetypeLibrary();
		$list = isset($lib[$p]) ? $lib[$p] : (isset($lib['ZM']) ? $lib['ZM'] : array());
		$weights = array();
		foreach ($list as $id => $def) {
			$weights[$id] = isset($def['weight']) ? (int) $def['weight'] : 1;
		}
		$first = 'balanced';
		if (count($list)) {
			$keys = array_keys($list);
			$first = (string) $keys[0];
		}
		return self::pickWeightedKey($weights, $first);
	}

	private static function getArchetypeOffsets($positionMain, $archetypeId) {
		$p = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$lib = self::getArchetypeLibrary();
		$list = isset($lib[$p]) ? $lib[$p] : array();
		if (!isset($list[$archetypeId])) {
			$keys = array_keys($list);
			if (!count($keys)) {
				return array();
			}
			$archetypeId = (string) $keys[0];
		}
		$offsets = isset($list[$archetypeId]['offsets']) ? (array) $list[$archetypeId]['offsets'] : array();
		$scalePct = max(0, min(250, self::getConfigOrDefaultInt('player_archetype_strength_pct', 100)));
		if ($scalePct === 100) {
			return $offsets;
		}
		$factor = $scalePct / 100.0;
		$out = array();
		foreach ($offsets as $k => $v) {
			$out[$k] = (int) round(((int) $v) * $factor);
		}
		return $out;
	}

	private static function pickStyleModifierId() {
		$lib = self::getStyleModifierLibrary();
		$weights = array();
		foreach ($lib as $id => $def) {
			$weights[$id] = isset($def['weight']) ? (int) $def['weight'] : 1;
		}
		return self::pickWeightedKey($weights, 'balanced');
	}

	private static function getStyleModifierOffsets($styleId) {
		$lib = self::getStyleModifierLibrary();
		if (!isset($lib[$styleId])) {
			$styleId = 'balanced';
		}
		$offsets = isset($lib[$styleId]['offsets']) ? (array) $lib[$styleId]['offsets'] : array();
		$scalePct = max(0, min(250, self::getConfigOrDefaultInt('player_style_modifier_strength_pct', 100)));
		if ($scalePct === 100) {
			return $offsets;
		}
		$factor = $scalePct / 100.0;
		$out = array();
		foreach ($offsets as $k => $v) {
			$out[$k] = (int) round(((int) $v) * $factor);
		}
		return $out;
	}

	private static function getStyleModifierLibrary() {
		return array(
			'balanced' => array('weight' => 38, 'offsets' => array()),
			'tempo' => array('weight' => 13, 'offsets' => array('tempo' => 4, 'physis' => -1)),
			'technik' => array('weight' => 12, 'offsets' => array('dribbling' => 4, 'offensive' => 1)),
			'playmaker' => array('weight' => 10, 'offsets' => array('passen' => 4, 'defensive' => -1)),
			'pressing' => array('weight' => 9, 'offsets' => array('defensive' => 3, 'physis' => 2, 'offensive' => -1)),
			'physisch' => array('weight' => 8, 'offsets' => array('physis' => 4, 'tempo' => -1)),
			'finisher' => array('weight' => 6, 'offsets' => array('offensive' => 4, 'passen' => -1)),
			'defensiv' => array('weight' => 4, 'offsets' => array('defensive' => 4, 'offensive' => -2)),
		);
	}

	private static function getArchetypeLibrary() {
		return array(
			'T' => array(
				'linienkeeper' => array('weight' => 40, 'offsets' => array('tempo' => 1, 'defensive' => 4, 'passen' => -2, 'physis' => 2)),
				'mitspielender_keeper' => array('weight' => 35, 'offsets' => array('tempo' => 2, 'defensive' => 1, 'passen' => 5, 'physis' => -1)),
				'strafraumkeeper' => array('weight' => 25, 'offsets' => array('tempo' => -1, 'defensive' => 4, 'passen' => -1, 'physis' => 4)),
			),
			'IV' => array(
				'abraeumer' => array('weight' => 35, 'offsets' => array('tempo' => -1, 'dribbling' => -2, 'offensive' => -3, 'defensive' => 6, 'passen' => -1, 'physis' => 4)),
				'ballspielender_iv' => array('weight' => 35, 'offsets' => array('tempo' => 1, 'dribbling' => 2, 'offensive' => -2, 'defensive' => 3, 'passen' => 5, 'physis' => 1)),
				'luftzweikampf_iv' => array('weight' => 30, 'offsets' => array('tempo' => -2, 'dribbling' => -3, 'offensive' => 1, 'defensive' => 4, 'passen' => -2, 'physis' => 6)),
			),
			'LV' => array(
				'defensiver_av' => array('weight' => 35, 'offsets' => array('tempo' => 1, 'dribbling' => -1, 'offensive' => -2, 'defensive' => 5, 'passen' => 1, 'physis' => 2)),
				'schienenspieler' => array('weight' => 35, 'offsets' => array('tempo' => 5, 'dribbling' => 3, 'offensive' => 2, 'defensive' => 1, 'passen' => 2, 'physis' => 1)),
				'flankengeber_av' => array('weight' => 30, 'offsets' => array('tempo' => 3, 'dribbling' => 1, 'offensive' => 1, 'defensive' => 1, 'passen' => 5, 'physis' => -1)),
			),
			'RV' => array(
				'defensiver_av' => array('weight' => 35, 'offsets' => array('tempo' => 1, 'dribbling' => -1, 'offensive' => -2, 'defensive' => 5, 'passen' => 1, 'physis' => 2)),
				'schienenspieler' => array('weight' => 35, 'offsets' => array('tempo' => 5, 'dribbling' => 3, 'offensive' => 2, 'defensive' => 1, 'passen' => 2, 'physis' => 1)),
				'flankengeber_av' => array('weight' => 30, 'offsets' => array('tempo' => 3, 'dribbling' => 1, 'offensive' => 1, 'defensive' => 1, 'passen' => 5, 'physis' => -1)),
			),
			'DM' => array(
				'zerstoerer' => array('weight' => 35, 'offsets' => array('tempo' => -1, 'dribbling' => -2, 'offensive' => -4, 'defensive' => 6, 'passen' => 1, 'physis' => 4)),
				'tiefer_spielmacher' => array('weight' => 35, 'offsets' => array('tempo' => 0, 'dribbling' => 1, 'offensive' => -1, 'defensive' => 2, 'passen' => 6, 'physis' => 1)),
				'box_to_box_6' => array('weight' => 30, 'offsets' => array('tempo' => 2, 'dribbling' => 1, 'offensive' => 1, 'defensive' => 3, 'passen' => 2, 'physis' => 4)),
			),
			'ZM' => array(
				'taktgeber' => array('weight' => 35, 'offsets' => array('tempo' => 0, 'dribbling' => 2, 'offensive' => 1, 'defensive' => 1, 'passen' => 6, 'physis' => 0)),
				'box_to_box_8' => array('weight' => 35, 'offsets' => array('tempo' => 2, 'dribbling' => 1, 'offensive' => 2, 'defensive' => 2, 'passen' => 3, 'physis' => 3)),
				'pressing_8' => array('weight' => 30, 'offsets' => array('tempo' => 2, 'dribbling' => 0, 'offensive' => 0, 'defensive' => 4, 'passen' => 2, 'physis' => 3)),
			),
			'OM' => array(
				'kreativer_zehner' => array('weight' => 40, 'offsets' => array('tempo' => 1, 'dribbling' => 4, 'offensive' => 2, 'defensive' => -3, 'passen' => 6, 'physis' => -1)),
				'abschluss_zehner' => array('weight' => 30, 'offsets' => array('tempo' => 1, 'dribbling' => 2, 'offensive' => 6, 'defensive' => -3, 'passen' => 3, 'physis' => 0)),
				'raumfinder_zehner' => array('weight' => 30, 'offsets' => array('tempo' => 3, 'dribbling' => 2, 'offensive' => 3, 'defensive' => -2, 'passen' => 4, 'physis' => 0)),
			),
			'LM' => array(
				'fluegel_dribbler' => array('weight' => 38, 'offsets' => array('tempo' => 5, 'dribbling' => 6, 'offensive' => 2, 'defensive' => -3, 'passen' => 1, 'physis' => -1)),
				'flankenlaeufer' => array('weight' => 32, 'offsets' => array('tempo' => 4, 'dribbling' => 2, 'offensive' => 1, 'defensive' => 0, 'passen' => 5, 'physis' => 1)),
				'invertierter_fluegel' => array('weight' => 30, 'offsets' => array('tempo' => 3, 'dribbling' => 5, 'offensive' => 4, 'defensive' => -3, 'passen' => 2, 'physis' => -1)),
			),
			'RM' => array(
				'fluegel_dribbler' => array('weight' => 38, 'offsets' => array('tempo' => 5, 'dribbling' => 6, 'offensive' => 2, 'defensive' => -3, 'passen' => 1, 'physis' => -1)),
				'flankenlaeufer' => array('weight' => 32, 'offsets' => array('tempo' => 4, 'dribbling' => 2, 'offensive' => 1, 'defensive' => 0, 'passen' => 5, 'physis' => 1)),
				'invertierter_fluegel' => array('weight' => 30, 'offsets' => array('tempo' => 3, 'dribbling' => 5, 'offensive' => 4, 'defensive' => -3, 'passen' => 2, 'physis' => -1)),
			),
			'LS' => array(
				'inside_forward' => array('weight' => 38, 'offsets' => array('tempo' => 4, 'dribbling' => 5, 'offensive' => 5, 'defensive' => -4, 'passen' => 1, 'physis' => -1)),
				'tempojaeger' => array('weight' => 32, 'offsets' => array('tempo' => 7, 'dribbling' => 2, 'offensive' => 3, 'defensive' => -4, 'passen' => 0, 'physis' => -1)),
				'unterstuetzender_stuermer' => array('weight' => 30, 'offsets' => array('tempo' => 2, 'dribbling' => 2, 'offensive' => 2, 'defensive' => -2, 'passen' => 4, 'physis' => 1)),
			),
			'RS' => array(
				'inside_forward' => array('weight' => 38, 'offsets' => array('tempo' => 4, 'dribbling' => 5, 'offensive' => 5, 'defensive' => -4, 'passen' => 1, 'physis' => -1)),
				'tempojaeger' => array('weight' => 32, 'offsets' => array('tempo' => 7, 'dribbling' => 2, 'offensive' => 3, 'defensive' => -4, 'passen' => 0, 'physis' => -1)),
				'unterstuetzender_stuermer' => array('weight' => 30, 'offsets' => array('tempo' => 2, 'dribbling' => 2, 'offensive' => 2, 'defensive' => -2, 'passen' => 4, 'physis' => 1)),
			),
			'MS' => array(
				'knipser' => array('weight' => 40, 'offsets' => array('tempo' => 1, 'dribbling' => 1, 'offensive' => 7, 'defensive' => -5, 'passen' => 0, 'physis' => 1)),
				'zielstuermer' => array('weight' => 30, 'offsets' => array('tempo' => -1, 'dribbling' => -1, 'offensive' => 5, 'defensive' => -4, 'passen' => -1, 'physis' => 6)),
				'kompletter_stuermer' => array('weight' => 30, 'offsets' => array('tempo' => 3, 'dribbling' => 2, 'offensive' => 4, 'defensive' => -4, 'passen' => 2, 'physis' => 3)),
			),
		);
	}
}

?>
