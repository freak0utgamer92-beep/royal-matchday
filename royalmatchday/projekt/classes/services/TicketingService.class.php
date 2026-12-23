<?php

/** Prices, ticket settlement and the read-only alternatives used by the ticketing centre. */
final class TicketingService {
	public const SECTORS = [
		'stands'=>['stehen','Stehplätze'], 'seats'=>['sitz','Sitzplätze'], 'guest'=>['gast','Gästesektor'],
		'stands_grand'=>['haupt_stehen','Stehplätze Haupttribüne'], 'seats_grand'=>['haupt_sitze','Sitzplätze Haupttribüne'],
		'vip'=>['vip','VIP-Plätze'],
	];
	public const CONTEXTS = ['league'=>'Liga','cup'=>'Pokal','international'=>'International','friendly'=>'Freundschaft'];
	public const STRATEGIES = ['fans'=>'Fanfreundlich','balanced'=>'Ausgewogen','revenue'=>'Gewinnorientiert','manual'=>'Individuell'];
	private const DEFAULTS = [
		'league'=>[10,20,10,12,24,100], 'cup'=>[11,22,11,13,26,110],
		'international'=>[14,30,14,18,36,150], 'friendly'=>[8,16,8,10,20,80],
	];

	public static function defaultClubColumns(): array {
		[$min,$max] = self::bounds();
		$columns = [];
		foreach (self::DEFAULTS as $context => $defaults) {
			$values = explode(',',(string) getConfig('tickets_defaults_' . $context,''));
			$prefix = TicketPricingService::prefixByContext($context);
			foreach (array_values(self::SECTORS) as $i => [$suffix]) {
				$value = trim($values[$i] ?? '');
				$price = min($max,max($min,ctype_digit($value) ? (int) $value : $defaults[$i]));
				$columns[$prefix . $suffix] = $price;
				if ($context === 'league' && $suffix !== 'gast') $columns['preis_' . $suffix] = $price;
			}
		}
		return $columns;
	}

	public static function bounds(): array {
		$min = max(1, min(100000, (int) getConfig('tickets_price_min', 1)));
		return [$min, max($min, min(100000, (int) getConfig('tickets_price_max', 1000)))];
	}

	public static function validPrices(array $values): array {
		[$min,$max] = self::bounds();
		$prices = [];
		foreach (self::SECTORS as $key => $label) {
			$value = $values[$key] ?? null;
			if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]{1,6}$/D', (string) $value)
				|| (int) $value < $min || (int) $value > $max) {
				throw new InvalidArgumentException($label[1] . ' · Erlaubt sind ganze Beträge von ' . $min . ' bis ' . $max . '.');
			}
			$prices[$key] = (int) $value;
		}
		return $prices;
	}

	public static function context(string $type, string $cup = ''): string {
		if ($type === 'Ligaspiel') return 'league';
		if (str_starts_with(strtolower($type), 'freund')) return 'friendly';
		$international = [
			getConfig('intcomp_cl_name', 'Champions League'), getConfig('intcomp_el_name', 'Europa League'),
			getConfig('intcomp_ecl_name', 'Conference League'), getConfig('intcomp_supercup_name', 'Super Cup')
		];
		foreach ($international as $name) {
			if ($cup !== '' && strcasecmp(trim($cup), trim((string) $name)) === 0) return 'international';
		}
		return 'cup';
	}

	public static function capacities(array $home): array {
		return self::withGuestCapacity([
			'stands'=>(int) ($home['places_stands'] ?? 0), 'seats'=>(int) ($home['places_seats'] ?? 0),
			'stands_grand'=>(int) ($home['places_stands_grand'] ?? 0), 'seats_grand'=>(int) ($home['places_seats_grand'] ?? 0),
			'vip'=>(int) ($home['places_vip'] ?? 0),
		]);
	}

	public static function withGuestCapacity(array $capacity): array {
		foreach (self::SECTORS as $key => $unused) $capacity[$key] = max(0, (int) ($capacity[$key] ?? 0));
		if ($capacity['guest'] > 0) return $capacity;
		$ordinary = $capacity['stands'] + $capacity['seats'];
		$guest = min($ordinary, max(0, (int) getConfig('stadium_guest_cap_max', 5000)),
			(int) round($ordinary * max(0.0, min(0.5, (float) getConfig('tickets_guest_share', 0.15)))));
		$fromStanding = min($capacity['stands'], $guest);
		$capacity['stands'] -= $fromStanding;
		$capacity['seats'] -= $guest - $fromStanding;
		$capacity['guest'] = $guest;
		return $capacity;
	}

	public static function result(array $capacity, array $sold, array $prices): array {
		$total = $audience = 0;
		$sectors = [];
		foreach (self::SECTORS as $key => $label) {
			$count = min($capacity[$key], max(0, (int) round($sold[$key] ?? 0)));
			$sold[$key] = $count;
			$audience += $count;
			$revenue = $count * $prices[$key];
			$total += $revenue;
			$sectors[$key] = ['capacity'=>$capacity[$key],'sold'=>$count,'price'=>$prices[$key],'revenue'=>$revenue];
		}
		$cap = array_sum($capacity);
		return ['capacity'=>$cap,'audience'=>$audience,'revenue'=>$total,'occupancy_pct'=>$cap > 0 ? round(100 * $audience / $cap, 1) : null,
			'by_sector'=>$sold,'prices_used'=>$prices,'sectors'=>$sectors];
	}

	public static function strategy(array $input, array $base, string $mode, int $target = 85, int $limit = 35, bool $keepGuest = false): array {
		$evaluate = static fn(array $prices) => SimulationAudienceCalculator::ticketEstimate($input, $prices);
		$best = $evaluate($base);
		if ($mode === 'manual' || !$best['capacity'] || !empty($input['free'])) return $best;
		[$min,$max] = self::bounds();
		$score = static function (array $quote) use ($mode, $target): array {
			$occ = $quote['occupancy_pct'] ?? 0;
			if ($mode === 'fans') return [$occ, -array_sum($quote['prices_used'])];
			return [$occ >= $target ? 1 : 0, $occ >= $target ? ($quote['cash_revenue'] ?? $quote['revenue']) : $occ, $quote['cash_revenue'] ?? $quote['revenue']];
		};
		$bestScore = $score($best);
		foreach (self::SECTORS as $key => $unused) {
			if (!$input['capacities'][$key] || ($keepGuest && $key === 'guest')) continue;
			$low = max($min, (int) ceil($base[$key] * (100 - $limit) / 100));
			$high = min($max, (int) floor($base[$key] * (100 + $limit) / 100));
			if ($mode === 'fans') $high = min($high, $base[$key]);
			if ($high < $low) continue;
			$candidates = [];
			for ($i = 0; $i <= 8; $i++) $candidates[] = (int) round($low + ($high - $low) * $i / 8);
			foreach (array_unique($candidates) as $price) {
				$trial = $best['prices_used'];
				$trial[$key] = $price;
				$quote = $evaluate($trial);
				$rank = $score($quote);
				if ($rank > $bestScore) {
					$best = $quote;
					$bestScore = $rank;
				}
			}
		}
		return $best;
	}

	public static function preferences(DbConnection $db, int $club): array {
		$r = $db->querySelect('*', 'ticketing_preference', 'club_id=%d', [$club], 1);
		$row = $r->fetch_assoc() ?: [];
		$r->free();
		return $row + ['mode'=>'balanced','automatic'=>0,'target'=>90,'change_limit'=>10,'keep_guest'=>1,'derby'=>0];
	}

	public static function priceForMatch(DbConnection $db, array $input, int $matchId, int $club, ?array $preferences = null): array {
		$prices = $input['prices'];
        if ($input['free']) return [$prices,'standard'];
		if ($matchId > 0 && getConfig('tickets_individual_enabled', 1)) {
			$r = $db->querySelect('prices', 'ticketing_match_price', 'match_id=%d AND club_id=%d', [$matchId,$club], 1);
			$row = $r->fetch_assoc();
			$r->free();
			if ($row) return [self::storedPrices($row['prices'], $prices),'individual'];
		}
		if (getConfig('tickets_auto_enabled', 0)) {
			$p = $preferences ?? self::preferences($db, $club);
			$staffId=class_exists('StaffCenterService') ? StaffCenterService::ticketManager($db,$club) : 0;
			if (($p['automatic'] || $staffId) && $p['mode'] !== 'manual' && (empty($input['factors']['derby']) || $p['derby'])) {
				$quote = self::strategy($input, $prices, $p['mode'], (int) $p['target'], (int) $p['change_limit'], (bool) $p['keep_guest']);
				if ($quote['prices_used'] === $prices) return [$prices,'standard'];
				return $staffId ? [$quote['prices_used'],'automatic',$staffId] : [$quote['prices_used'],'automatic'];
			}
		}
		return [$prices,'standard'];
	}

	public static function storedPrices(string $json, array $base): array {
		$data = json_decode($json, true);
		[$min,$max] = self::bounds();
		foreach (self::SECTORS as $key => $unused) {
			if (is_int($data[$key] ?? null)) $base[$key] = max($min, min($max, $data[$key]));
		}
		return $base;
	}

	public static function settled(DbConnection $db, int $id): ?array {
		$r = $db->querySelect('payload', 'ticketing_match_sale', 'match_id=%d', [$id], 1);
		$row = $r->fetch_assoc();
		$r->free();
		return $row ? json_decode($row['payload'], true, 32, JSON_THROW_ON_ERROR) : null;
	}

	public static function storeSale(WebSoccer $env, DbConnection $db, array $match, int $club, array $sale, bool $charge): void {
		$sale['booked'] = null;
		if ($charge && $sale['revenue'] > 0) {
			$booked = BankAccountDataService::bookCredit($env, $db, $club, $sale['revenue'], 'match_ticketrevenue_subject', 'match_ticketrevenue_sender',
				['source_system'=>'match','reference_type'=>'match','reference_id'=>(int) $match['id'],
					'season_id'=>(int) $match['saison_id'],'force'=>!empty($sale['passes']),'idempotency_key'=>'ticket:match:' . (int) $match['id']], true);
			if ($booked) $sale['booked'] = $sale['revenue'];
		}
		if ($charge && !empty($sale['passes'])) SeasonTicketMatchService::book($env,$db,$club,(int)$match['id'],$sale['passes']);
        $db->queryInsert(['match_id'=>(int) $match['id'],'club_id'=>$club,'season_id'=>(int) $match['saison_id'],
			'created_at'=>$env->getNowAsTimestamp(),'payload'=>json_encode($sale, JSON_THROW_ON_ERROR)], 'ticketing_match_sale');
	}
}

