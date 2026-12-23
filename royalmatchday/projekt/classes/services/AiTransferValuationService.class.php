<?php
/**
 * Zentrale wirtschaftliche KI-Spielerbewertung.
 * Marktwert, erwarteter Transferwert und kaeuferbezogenes Pain Limit bleiben getrennt.
 */
class AiTransferValuationService {
	public static function valuate(DbConnection $db, array $player, array $context = array()) {
		$mv = max(1000, (int) ($player['marktwert'] ?? $player['marketvalue'] ?? 0));
		$strength = max(1, (int) ($player['w_staerke'] ?? $player['strength'] ?? 50));
		$age = max(16, (int) ($player['age'] ?? 25));
		$potential = (int) ($player['potenzial'] ?? 0);
		if ($potential < $strength) $potential = $strength;
		$development = (int) ($player['development_rate'] ?? 100);
		$position = strtoupper(trim((string) ($player['position_main'] ?? '')));
		$contract = (int) ($player['vertrag_spiele'] ?? 3);

		$factors = array();
		$factors['age'] = self::_ageFactor($position, $age);
		$factors['potential'] = self::_potentialFactor($age, $strength, $potential);
		$factors['development'] = self::_developmentFactor($development);
		$factors['position'] = self::_positionFactor($position);
		$factors['contract'] = self::_contractFactor($contract);
		$factors['listed'] = !empty($context['transfer_list']) || (string) ($player['transfermarkt'] ?? '0') === '1' ? -0.12 : 0.0;
		$demand = max(1, (int) ($context['demand_count'] ?? 1));
		$factors['demand'] = $demand >= 4 ? 0.12 : ($demand === 3 ? 0.08 : ($demand === 2 ? 0.04 : 0.0));
		$factors['seller'] = self::_sellerFactor($db, (int) ($context['seller_club_id'] ?? $player['verein_id'] ?? 0));

		// Additive, gedeckelte Korrektur verhindert explodierende Multiplikatoren.
		$adjustment = array_sum($factors);
		$adjustment = max(-0.38, min(0.95, $adjustment));
		$mid = (int) round($mv * (1.0 + $adjustment));
		$seed = (string) ($player['id'] ?? 0) . '|' . (string) ($context['buyer_club_id'] ?? 0) . '|' . date('Ym', getNowAsTimestamp());
		$spread = 0.07 + ((int) (sprintf('%u', crc32($seed)) % 5) / 100);
		// KI-zu-KI-Verkäufe dürfen nie unter 50 % des öffentlichen Marktwerts
		// bewertet werden. Das ist die absolute Untergrenze, nicht das Zielgebot.
		$absoluteFloor = (int) ceil($mv * 0.50);
		$low = max($absoluteFloor, (int) round($mid * (1.0 - $spread)));
		$high = (int) round($mid * (1.0 + $spread));

		$needScore = max(0, min(100, (int) ($context['need_score'] ?? 0)));
		$painFactor = 1.02 + ($needScore >= 85 ? 0.14 : ($needScore >= 70 ? 0.08 : 0.03));
		$risk = (string) ($context['risk_level'] ?? 'balanced');
		if ($risk === 'aggressive') $painFactor += 0.08;
		if ($risk === 'cautious') $painFactor -= 0.07;
		$philosophy = (string) ($context['philosophy'] ?? 'balanced');
		if (($philosophy === 'talent' || (string) ($context['personality'] ?? '') === 'talent_scout') && $age <= 23 && $potential - $strength >= 8) $painFactor += 0.08;
		if ($philosophy === 'stars' && $strength >= 78) $painFactor += 0.06;
		$pain = (int) round($high * max(0.88, min(1.35, $painFactor)));
		// Letzte Sicherung gegen Bieter-/Legacy-Pfade, die einen wirtschaftlich
		// nicht mehr erklärbaren Preis erzeugen könnten.
		$hardMultiple = $age >= 29 ? 1.80 : ($age >= 27 ? 2.10 : 2.75);
		$hardCap = (int) round($mv * $hardMultiple);
		$mid = min($mid, $hardCap);
		$low = min($low, $hardCap);
		$high = min($high, $hardCap);
		$pain = min($pain, $hardCap);

		$factors['absolute_minimum_50pct'] = $absoluteFloor;
		$factors['age_years'] = $age;
		$factors['strength'] = $strength;
		$factors['potential'] = $potential;
		$factors['potential_gap'] = max(0, $potential - $strength);
		$factors['development_rate'] = $development;
		$factors['contract_years'] = $contract;
		$factors['position_code'] = $position;
		$factors['total_adjustment_pct'] = (int) round($adjustment * 100);
		$factors['hard_cap_multiple'] = $hardMultiple;
		$factors['hard_cap_amount'] = $hardCap;
		return array('market_value' => $mv, 'expected_low' => max(1000, $low), 'expected_mid' => max(1000, $mid),
			'expected_high' => max(1000, $high), 'pain_limit' => max(1000, $pain), 'demand_count' => $demand, 'factors' => $factors);
	}

	public static function log(DbConnection $db, array $valuation, array $player, array $context, $eventType) {
		if (!self::_tableExists($db, 'ai_transfer_valuation_log')) return;
		$db->queryInsert(array(
			'player_id' => (string) (int) ($player['id'] ?? 0), 'buyer_club_id' => (string) (int) ($context['buyer_club_id'] ?? 0),
			'seller_club_id' => (string) (int) ($context['seller_club_id'] ?? $player['verein_id'] ?? 0), 'event_type' => substr((string) $eventType, 0, 32),
			'market_value' => (string) (int) $valuation['market_value'], 'expected_low' => (string) (int) $valuation['expected_low'],
			'expected_mid' => (string) (int) $valuation['expected_mid'], 'expected_high' => (string) (int) $valuation['expected_high'],
			'pain_limit' => (string) (int) $valuation['pain_limit'], 'factors_json' => json_encode($valuation['factors']),
			'context_json' => json_encode($context), 'created_at' => (string) getNowAsTimestamp()
		), 'ai_transfer_valuation_log');
	}

	private static function _potentialFactor($age, $strength, $potential) {
		$gap = max(0, $potential - $strength);
		if ($age <= 20) $raw = $gap <= 4 ? 0 : ($gap <= 9 ? .08 : ($gap <= 14 ? .18 : ($gap <= 19 ? .32 : .45)));
		elseif ($age <= 23) $raw = $gap <= 4 ? 0 : ($gap <= 9 ? .06 : ($gap <= 14 ? .14 : ($gap <= 19 ? .24 : .34)));
		elseif ($age <= 26) $raw = $gap <= 4 ? 0 : ($gap <= 9 ? .03 : ($gap <= 14 ? .08 : .15));
		else $raw = 0;
		$readiness = max(.20, min(1.0, ($strength - 42) / 32));
		return $raw * $readiness;
	}
	private static function _developmentFactor($rate) {
		if ($rate < 80) return -.05; if ($rate < 95) return -.02; if ($rate <= 105) return 0;
		if ($rate <= 120) return .03; if ($rate <= 140) return .06; return .08;
	}
	private static function _contractFactor($years) {
		if ($years <= 0) return -.28; if ($years === 1) return -.22; if ($years === 2) return -.10;
		if ($years === 3) return 0; if ($years === 4) return .06; return .10;
	}
	private static function _positionFactor($pos) {
		if ($pos === 'T' || $pos === 'TW') return -.03;
		if (in_array($pos, array('OM','LA','RA','LS','RS'), true)) return .05;
		if (in_array($pos, array('MS','ST'), true)) return .07;
		if (in_array($pos, array('IV','LV','RV','DM','ZM'), true)) return .02;
		return 0;
	}
	private static function _ageFactor($pos, $age) {
		$keeper = in_array($pos, array('T','TW'), true);
		$wing = in_array($pos, array('LA','RA','LS','RS'), true);
		if ($age <= 20) return .07;
		if ($age <= 23) return .05;
		if ($keeper && $age <= 30) return .02;
		if (!$keeper && $age <= 28) return 0;
		$decline = $keeper ? 34 : ($wing ? 29 : 31);
		if ($age < $decline) return -.04;
		return max(-.24, -.08 - (($age - $decline) * .04));
	}
	private static function _sellerFactor(DbConnection $db, $clubId) {
		if ($clubId < 1) return 0;
		$r = $db->querySelect('finanz_budget', 'verein', 'id = %d', $clubId, 1); $row = $r ? $r->fetch_array() : null; if ($r) $r->free();
		$budget = (int) ($row['finanz_budget'] ?? 0);
		if ($budget >= 50000000) return .07; if ($budget >= 15000000) return .03; if ($budget < 0) return -.08; return 0;
	}
	private static function _tableExists(DbConnection $db, $table) {
		$name = $db->connection->real_escape_string($table); $r = @$db->connection->query("SHOW TABLES LIKE '" . $name . "'");
		$ok = $r && $r->num_rows > 0; if ($r) $r->free(); return $ok;
	}
}
