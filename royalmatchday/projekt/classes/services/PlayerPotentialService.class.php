<?php
/******************************************************
 * Potenzial-Architektur (dynamischer Marktwert + Entwicklung):
 * - Stärke (current): PA / Legacy w_*
 * - potenzial_band_min / max: sichtbare Spanne (orientiert an Stärke +2–5 / +4–10)
 * - potenzial: hidden_potential (60 % Mitte, 25 % oben, 15 % unten im Intervall)
 * - talent_factor (0,85–1,15), form_rating (-1…1), development_rate (%, Standard 100)
 * - Pro Spiel: base_growth × performance(Note) × age × talent × Soft-Cap vs. Hidden
 * - Saisonende: Score + Ereignis-Wahrscheinlichkeiten, Shift begrenzt, ggf. Wunderkind-Moment
 ******************************************************/

class PlayerPotentialService {

    public const INITIAL_RATING_VERSION='1.1';

    /** The external career ceiling is evidence for headroom, not the RMD ceiling. */
    public static function initialRating(float $basis,array $inputs,array $rating): array {
        $basis=PlayerRatingService::clamp($basis,1,100);
        $age=(int)($rating['age']??0);
        $roomScale=match (true) {
            $age<=0=>3.0, $age<=17=>30.0, $age<=19=>25.0, $age<=21=>18.0, $age<=23=>12.0,
            $age<=25=>8.0, $age<=27=>5.0, $age<=29=>3.0, $age<=32=>2.0, $age<=35=>1.0, default=>0.4,
        };
        $position=match (PlayerRatingService::group($inputs['position_main']??'')) {
            'T'=>1.25,'IV'=>1.15,'DM','ZM'=>1.10,'FL'=>0.9,default=>1.0,
        };
        $fm=$rating['fm_original']??null;
        $raw=$rating['potential']??null;
        $rawRoom=$raw!==null && $fm!==null?max(0,$raw-$fm):null;
        $usedRoom=$rawRoom===null?null:0.6*max(0,$basis-$fm);
        $scale=$roomScale*$position;
        $tail=$age>0 && $age<=25?.15:.04;
        $identity=$inputs['identity_key']??$inputs['fm_id']??$inputs['id']??trim(($inputs['firstname']??$inputs['vorname']??'').' '.($inputs['lastname']??$inputs['nachname']??''));
        $seed=hash('sha256','potential:'.$identity.':'.($inputs['birthday']??$inputs['geburtstag']??''));
        $rank=hexdec(substr($seed,0,4))/65535;
        $fallbackFactor=match(true) {$rank<.15=>.25,$rank<.55=>.52,$rank<.85=>.78,$rank<.98=>1.15,default=>1.8};
        $variation=.85+.3*hexdec(substr($seed,4,4))/65535;
        $room=static function(?float $external)use($scale,$fm,$usedRoom,$age,$tail,$fallbackFactor,$variation):float {
            if ($external===null || $fm===null) return $age>0?$scale*($age<=21?$fallbackFactor*$variation:.22):0.0;
            $remaining=max(0,$external-$fm-$usedRoom);
            return (1-$tail)*$scale*tanh($remaining/$scale)+$tail*$remaining;
        };
        $source=$inputs['fm_source']??null;
        $low=$raw===null?null:(float)($source['potential_min']??$raw);
        $high=$raw===null?null:(float)($source['potential_max']??$raw);
        $potential=PlayerRatingService::precise(min(100,$basis+$room($raw)));
        return ['version'=>self::INITIAL_RATING_VERSION,'fm_potential'=>$raw,'fm_room'=>$rawRoom,'age'=>$age,
            'age_scale'=>$roomScale,'position_factor'=>$position,'consumed_room'=>$usedRoom,
            'potential'=>$potential,'minimum'=>PlayerRatingService::precise(min($potential,$basis+$room($low))),
            'maximum'=>PlayerRatingService::precise(min(100,max($potential,$basis+$room($high)))),
            'room'=>PlayerRatingService::precise($potential-$basis),
            'quality'=>$rawRoom===null?($age?'Alters- und Positionsschätzung':'Altersdaten und FMInside-Potenzial fehlen'):
                (!empty($inputs['birthday'])?'FMInside-Referenz und Geburtsdatum':($age?'FMInside-Referenz mit Altersangabe aus dem Bestand':'FMInside-Referenz ohne belegtes Alter'))];
    }

	const DEFAULT_POTENTIAL_AGE_MAX = 23;

	const REALISTIC_STRENGTH_CAP = 95;
	const ABS_STRENGTH_CAP = 99;

	const TRAIT_LATE_BLOOMER = 'late_bloomer';
	const TRAIT_WUNDERKIND = 'wunderkind';
	const TRAIT_TRAININGSFAUL = 'trainingsfaul';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!self::_hasColumn($db, 'spieler', 'potenzial')) {
			@$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `potenzial` tinyint(3) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'hidden potential' AFTER `marktwert`");
		}
		if (!self::_hasColumn($db, 'youthplayer', 'potenzial')) {
			@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `potenzial` tinyint(3) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'hidden potential' AFTER `marktwert`");
		}
		foreach (array('spieler', 'youthplayer') as $tbl) {
			if (!self::_hasColumn($db, $tbl, 'potenzial_band_min')) {
				@$db->connection->query("ALTER TABLE `" . $tbl . "` ADD COLUMN `potenzial_band_min` tinyint(3) UNSIGNED NOT NULL DEFAULT 0 AFTER `potenzial`");
			}
			if (!self::_hasColumn($db, $tbl, 'potenzial_band_max')) {
				@$db->connection->query("ALTER TABLE `" . $tbl . "` ADD COLUMN `potenzial_band_max` tinyint(3) UNSIGNED NOT NULL DEFAULT 0 AFTER `potenzial_band_min`");
			}
			if (!self::_hasColumn($db, $tbl, 'potenzial_trend')) {
				@$db->connection->query("ALTER TABLE `" . $tbl . "` ADD COLUMN `potenzial_trend` tinyint(4) NOT NULL DEFAULT 0 AFTER `potenzial_band_max`");
			}
			if (!self::_hasColumn($db, $tbl, 'potenzial_trait')) {
				@$db->connection->query("ALTER TABLE `" . $tbl . "` ADD COLUMN `potenzial_trait` varchar(24) NOT NULL DEFAULT '' AFTER `potenzial_trend`");
			}
			if (!self::_hasColumn($db, $tbl, 'talent_factor')) {
				@$db->connection->query("ALTER TABLE `" . $tbl . "` ADD COLUMN `talent_factor` decimal(5,4) NOT NULL DEFAULT 1.0000 AFTER `potenzial_trait`");
			}
			if (!self::_hasColumn($db, $tbl, 'form_rating')) {
				@$db->connection->query("ALTER TABLE `" . $tbl . "` ADD COLUMN `form_rating` decimal(5,4) NOT NULL DEFAULT 0.0000 AFTER `talent_factor`");
			}
			if (!self::_hasColumn($db, $tbl, 'development_rate')) {
				@$db->connection->query("ALTER TABLE `" . $tbl . "` ADD COLUMN `development_rate` tinyint(3) UNSIGNED NOT NULL DEFAULT 100 AFTER `form_rating`");
			}
			if (!self::_hasColumn($db, $tbl, 'talent')) {
				@$db->connection->query("ALTER TABLE `" . $tbl . "` ADD COLUMN `talent` tinyint(3) UNSIGNED NOT NULL DEFAULT 50 AFTER `development_rate`");
			}
			if (!self::_hasColumn($db, $tbl, 'pro_readiness')) {
				@$db->connection->query("ALTER TABLE `" . $tbl . "` ADD COLUMN `pro_readiness` tinyint(3) UNSIGNED NOT NULL DEFAULT 50 AFTER `talent`");
			}
			if (!self::_hasColumn($db, $tbl, 'development_points')) {
				@$db->connection->query("ALTER TABLE `" . $tbl . "` ADD COLUMN `development_points` decimal(8,4) NOT NULL DEFAULT 0.0000 AFTER `pro_readiness`");
			}
			if (!self::_hasColumn($db, $tbl, 'development_attr_points')) {
				@$db->connection->query("ALTER TABLE `" . $tbl . "` ADD COLUMN `development_attr_points` text NULL AFTER `development_points`");
			}
			if (!self::_hasColumn($db, $tbl, 'last_performance_score')) {
				@$db->connection->query("ALTER TABLE `" . $tbl . "` ADD COLUMN `last_performance_score` tinyint(3) UNSIGNED NOT NULL DEFAULT 0 AFTER `development_points`");
			}
		}
	}

	public static function effectiveForMwDelta(DbConnection $db, array &$row, $age, $isYouth) {
        return GamePlayerDevelopmentService::potential($row,(int)getNowAsTimestamp());
    }

	public static function derivedSenior(array $row, $age) {
		$age = (int) $age;
		$avg = self::_avgStrengthSenior($row);
		$bonus = max(0, 28 - $age) * 0.6;
		return (int) min(self::ABS_STRENGTH_CAP, max(1, round($avg + $bonus)));
	}

	public static function derivedYouth($age, $strength) {
		$age = (int) $age;
		$strength = (int) $strength;
		$bonus = max(0, 19 - $age) * 2.5;
		return (int) min(self::ABS_STRENGTH_CAP, max(1, round($strength + $bonus)));
	}

	public static function generateInitialYouthPotenzial($age, $strength) {
		$base = self::derivedYouth($age, $strength);
		$base += mt_rand(-6, 6);
		return (int) min(self::ABS_STRENGTH_CAP, max(1, $base));
	}

	public static function generateInitialSeniorPotenzial(array $row, $age) {
		$base = self::derivedSenior($row, $age);
		$base += mt_rand(-4, 4);
		return (int) min(self::ABS_STRENGTH_CAP, max(1, $base));
	}

	public static function rollTalentFactor() {
		$r = mt_rand(1, 100);
		if ($r <= 70) {
			return round(mt_rand(950, 1050) / 1000.0, 4);
		}
		if ($r <= 90) {
			return round(mt_rand(1050, 1150) / 1000.0, 4);
		}
		return round(mt_rand(850, 950) / 1000.0, 4);
	}

	public static function getSeniorPotentialAgeMax() {
		try {
			$m = (int) getConfig('marketvalue_dynamic_potential_age_max');
		} catch (Throwable $e) {
			$m = 0;
		}
		if ($m < 16 || $m > 35) {
			return self::DEFAULT_POTENTIAL_AGE_MAX;
		}
		return $m;
	}

	public static function ensureSeniorPotenzialInDb(DbConnection $db, array &$row) {
		self::ensureSchema($db);
		self::ensureTalentAndMeta($db, $row, false);
		$v = (float)($row['potenzial']??0);
		$state=json_decode($row['development_phase1']??'{}',true)??[];
		if ($v>=1 && $v<=100 && (isset($state['fm_reference']) || isset($state['initial_potential']))) return $v;
		if ($v < 1 || $v > 99) {
			list($lo, $hi, $hid) = self::buildBandAndHiddenFromCurrentStrength($row, false);
			$row['potenzial'] = (string) $hid;
			$row['potenzial_band_min'] = (string) $lo;
			$row['potenzial_band_max'] = (string) $hi;
			if (isset($row['id']) && (int) $row['id'] > 0) {
				$upd = array(
					'potenzial' => (string) $hid,
					'potenzial_band_min' => (string) $lo,
					'potenzial_band_max' => (string) $hi,
				);
				self::mergeRandomTraitIntoUpdates($row, false, $upd);
				$db->queryUpdate($upd, 'spieler', 'id = %d', (int) $row['id']);
			}
			return $hid;
		}
		self::ensureBandsInitialized($db, $row, false);
		return $v;
	}

	/**
	 * Profil / Anzeige: bis 23 dynamisches Band wie bisher, ab 24 schmales „fixiertes“ Erreichbarkeitsfenster (lesbar für alle Altersklassen).
	 */
	public static function syncSeniorPotentialForProfile(DbConnection $db, array &$row, $age) {
        return GamePlayerDevelopmentService::potential($row,(int)getNowAsTimestamp());
    }





	/**
	 * Saison-Trend für Profis (5 Stufen): −2 … +2 aus Saison-Score.
	 */
	public static function trendTier5FromSeasonScore($seasonScore) {
		$s = (float) $seasonScore;
		if ($s >= 0.35) {
			return 2;
		}
		if ($s >= 0.12) {
			return 1;
		}
		if ($s <= -0.35) {
			return -2;
		}
		if ($s <= -0.12) {
			return -1;
		}
		return 0;
	}

	private static function trendTier5FromBandMidShift($oldMid, $newMid) {
		$d = (float) $newMid - (float) $oldMid;
		if ($d > 1.15) {
			return 2;
		}
		if ($d > 0.42) {
			return 1;
		}
		if ($d < -1.15) {
			return -2;
		}
		if ($d < -0.42) {
			return -1;
		}
		return 0;
	}

	public static function ensureYouthPotenzialInDb(DbConnection $db, array &$row) {
		self::ensureSchema($db);
		self::ensureTalentAndMeta($db, $row, true);
		$v = (float)($row['potenzial']??0);
		$state=json_decode($row['development_phase1']??'{}',true)??[];
		if ($v>=1 && $v<=100 && (isset($state['fm_reference']) || isset($state['initial_potential']))) return $v;
		if ($v < 1 || $v > 99) {
			list($lo, $hi, $hid) = self::buildBandAndHiddenFromCurrentStrength($row, true);
			$row['potenzial'] = (string) $hid;
			$row['potenzial_band_min'] = (string) $lo;
			$row['potenzial_band_max'] = (string) $hi;
			if (isset($row['id']) && (int) $row['id'] > 0) {
				$upd = array(
					'potenzial' => (string) $hid,
					'potenzial_band_min' => (string) $lo,
					'potenzial_band_max' => (string) $hi,
				);
				self::mergeRandomTraitIntoUpdates($row, true, $upd);
				$db->queryUpdate($upd, 'youthplayer', 'id = %d', (int) $row['id']);
			}
			return $hid;
		}
		self::ensureBandsInitialized($db, $row, true);
		return $v;
	}



	/**
	 * Nach Ligaspiel: kurzfristige Form und langfristigen Entwicklungsfortschritt
	 * anwenden. Die zentrale Pipeline bewertet den Marktwert erst danach.
	 */
	public static function ensureBandsInitialized(DbConnection $db, array &$row, $isYouth) {
		$state=json_decode($row['development_phase1']??'{}',true)??[];
		if (isset($state['fm_reference']) || isset($state['initial_potential'])) return;
		self::ensureSchema($db);
		$hid = (int) ($row['potenzial'] ?? 0);
		if ($hid < 1 || $hid > 99) {
			return;
		}
		$lo = (int) ($row['potenzial_band_min'] ?? 0);
		$hi = (int) ($row['potenzial_band_max'] ?? 0);
		$cur = $isYouth
			? max(1, min(99, (int) ($row['strength'] ?? 50)))
			: max(1, min(99, (int) round(self::_avgStrengthSenior($row))));
		// Sichtbares Band = erreichbare Stärke oberhalb der aktuellen Leistung; alte/kaputte Zeilen reparieren.
		if ($lo >= 1 && $hi >= 1 && $hi >= $lo && $lo >= $cur && $hi >= min(99, $cur + 2)) {
			return;
		}
		list($lo, $hi, $hidNew) = self::buildBandAndHiddenFromCurrentStrength($row, $isYouth, $hid);
		$id = (int) ($row['id'] ?? 0);
		$updates = array(
			'potenzial' => (string) $hidNew,
			'potenzial_band_min' => (string) $lo,
			'potenzial_band_max' => (string) $hi,
		);
		self::mergeRandomTraitIntoUpdates($row, $isYouth, $updates);
		if ($id > 0) {
			$db->queryUpdate($updates, $isYouth ? 'youthplayer' : 'spieler', 'id = %d', $id);
		}
		$row['potenzial'] = (string) $hidNew;
		$row['potenzial_band_min'] = (string) $lo;
		$row['potenzial_band_max'] = (string) $hi;
	}

	private static function normalizeBandAgainstCurrentStrength(array $row, $isYouth, $lo, $hi, $hid) {
		$cur = $isYouth
			? max(1, min(99, (int) ($row['strength'] ?? 50)))
			: max(1, min(99, (int) round(self::_avgStrengthSenior($row))));
		$lo = (int) $lo;
		$hi = (int) $hi;
		$hid = (int) $hid;
		if ($lo < $cur || $hi < $cur || $hi < $lo) {
			$lo = $cur;
			$hi = min(self::ABS_STRENGTH_CAP, max($cur + 4, $cur + ($isYouth ? 8 : 6)));
		}
		if ($hi <= $lo) {
			$hi = min(self::ABS_STRENGTH_CAP, $lo + 1);
		}
		if ($hid < $lo || $hid > $hi) {
			$hid = self::_weightedHiddenBetween($lo, $hi);
		}
		return array($lo, $hi, $hid);
	}

	public static function computeYouthPotentialBandAndHidden($strength, $fixedHidden = null) {
		$row = array('strength' => max(1, min(99, (int) $strength)));
		return self::buildBandAndHiddenFromCurrentStrength($row, true, $fixedHidden);
	}

	/**
	 * Verborgenes Potenzial neu würfeln, wenn nur die Bandgrenzen feststehen (z. B. nach Scout-Anpassung).
	 */
	public static function rollYouthHiddenBetween($bandMin, $bandMax) {
		return self::_weightedHiddenBetween((int) $bandMin, (int) $bandMax);
	}

	// --- intern: Band + Hidden aus Stärke ---

	private static function buildBandAndHiddenFromCurrentStrength(array $row, $isYouth, $fixedHidden = null) {
		$cur = $isYouth
			? max(1, min(99, (int) ($row['strength'] ?? 50)))
			: max(1, min(99, (int) round(self::_avgStrengthSenior($row))));
		$lo = min(self::REALISTIC_STRENGTH_CAP - 2, $cur + mt_rand(2, 5));
		$hi = min(self::REALISTIC_STRENGTH_CAP, $lo + mt_rand(4, 10));
		if ($hi < $lo + 4) {
			$hi = min(self::REALISTIC_STRENGTH_CAP, $lo + 4);
		}
		if ($fixedHidden !== null && $fixedHidden >= 1 && $fixedHidden <= 99) {
			$hid = (int) $fixedHidden;
			if ($hid < $lo || $hid > $hi) {
				$hid = self::_weightedHiddenBetween($lo, $hi);
			}
		} else {
			$hid = self::_weightedHiddenBetween($lo, $hi);
		}
		return array($lo, $hi, $hid);
	}

	private static function _weightedHiddenBetween($lo, $hi) {
		$lo = (int) $lo;
		$hi = (int) $hi;
		if ($hi <= $lo) {
			$hi = min(self::ABS_STRENGTH_CAP, $lo + 1);
		}
		$span = $hi - $lo;
		$t1 = (int) max(1, floor($span / 3));
		$r = mt_rand(1, 100);
		if ($r <= 60) {
			$x = $lo + $t1 + mt_rand(0, max(0, $t1));
		} elseif ($r <= 85) {
			$x = $lo + 2 * $t1 + mt_rand(0, max(0, $span - 2 * $t1));
		} else {
			$x = $lo + mt_rand(0, max(0, $t1));
		}
		return (int) max($lo, min($hi, $x));
	}

	private static function ensureTalentAndMeta(DbConnection $db, array &$row, $isYouth) {
		self::ensureSchema($db);
		$id = (int) ($row['id'] ?? 0);
		if ($id < 1) {
			return;
		}
		$table = $isYouth ? 'youthplayer' : 'spieler';
		$up = array();
		$tf = isset($row['talent_factor']) ? (float) $row['talent_factor'] : 0.0;
		if ($tf < 0.01) {
			$up['talent_factor'] = sprintf('%.4f', self::rollTalentFactor());
		}
		$dr = isset($row['development_rate']) ? (int) $row['development_rate'] : 0;
		if ($dr < 1) {
			$up['development_rate'] = '100';
		}
		if (count($up)) {
			$db->queryUpdate($up, $table, 'id = %d', $id);
			$row = array_merge($row, $up);
		}
	}

	private static function mergeRandomTraitIntoUpdates(array &$row, $isYouth, array &$updates) {
		$trait = strtolower(trim((string) ($row['potenzial_trait'] ?? '')));
		if ($trait !== '') {
			return;
		}
		$age = $isYouth ? (int) ($row['age'] ?? 0) : self::ageFromRow($row);
		if ($age < 16 || $age > 23 || mt_rand(1, 100) > 6) {
			return;
		}
		$opts = array(self::TRAIT_LATE_BLOOMER, self::TRAIT_WUNDERKIND, self::TRAIT_TRAININGSFAUL);
		$trait = $opts[array_rand($opts)];
		$row['potenzial_trait'] = $trait;
		$updates['potenzial_trait'] = $trait;
	}

	private static function _avgSeasonNoteApprox(DbConnection $db, $playerId, $seasonId) {
		$playerId = (int) $playerId;
		$seasonId = (int) $seasonId;
		if ($playerId < 1 || $seasonId < 1 || !self::_hasColumn($db, 'spiel_berechnung', 'note')) {
			return 0.0;
		}
		$sid = $seasonId;
		$sql = 'SELECT AVG(S.note) AS av FROM spiel_berechnung AS S INNER JOIN spiel AS M ON M.id = S.spiel_id'
			. ' WHERE S.spieler_id = ' . $playerId . ' AND M.saison_id = ' . $sid
			. " AND M.berechnet = '1' AND S.minuten_gespielt > 0 AND S.note > 0"
			. " AND LOWER(COALESCE(M.spieltyp,'')) NOT LIKE '%freund%'";
		$r = @$db->connection->query($sql);
		if (!$r) {
			return 0.0;
		}
		$line = $r->fetch_array();
		$r->free();
		if (!$line || !isset($line['av']) || $line['av'] === null) {
			return 0.0;
		}
		return (float) $line['av'];
	}

	public static function ageFromRow(array $row) {
		if (isset($row['age']) && strlen((string) $row['age']) && (int) $row['age'] > 0) {
			return (int) $row['age'];
		}
		if (!empty($row['geburtstag'])) {
			$ts = strtotime($row['geburtstag']);
			if ($ts) {
				return max(1, (int) ((getNowAsTimestamp() - $ts) / (365.25 * 24 * 3600)));
			}
		}
		return 25;
	}

	private static function _avgStrengthSenior(array $row) {
		if (isset($row['pa_1']) && strlen((string) $row['pa_1'])) {
			return (float) PlayerAttributeDefinitionService::computeOverallStrength($row);
		}
		$s = (int) $row['w_staerke'] + (int) $row['w_technik'] + (int) $row['w_kondition'] + (int) $row['w_frische'] + (int) $row['w_zufriedenheit'];
		return $s / 5.0;
	}

	private static function _hasColumn(DbConnection $db, $table, $column) {
		$table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
		$column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
		if (!strlen($table) || !strlen($column)) {
			return false;
		}
		$q = "SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'";
		$r = @$db->connection->query($q);
		if (!$r) {
			return false;
		}
		$ok = $r->num_rows > 0;
		$r->free();
		return $ok;
	}
}

