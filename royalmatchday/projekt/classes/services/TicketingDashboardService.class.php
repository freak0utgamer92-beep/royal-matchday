<?php

final class TicketingDashboardService {
	public function __construct(private DbConnection $db, private WebSoccer $env, private I18n $i18n) {}

	public function input(int $club, string $context, ?array $fixture = null): array {
		if ($fixture) {
            $input=SimulationAudienceCalculator::ticketInput($this->env,$this->db,$club,(int)$fixture['opponent_id'],
                $fixture['spieltyp'],(string)$fixture['pokalname'],(int)$fixture['stadion_id'],(string)$fixture['pokalrunde'],
                (int)($fixture['datum']??0),(bool)($fixture['neutral_venue']??false));
            $input['season_pass']=SeasonTicketMatchService::context($this->db,$club,$fixture,$input);
            return $input;
        }
		$type = ['league'=>'Ligaspiel','cup'=>'Pokalspiel','international'=>'Pokalspiel','friendly'=>'Freundschaft'][$context];
		return SimulationAudienceCalculator::ticketInput($this->env,$this->db,$club,0,$type,$context === 'international' ? (string) getConfig('intcomp_cl_name','Champions League') : '');
	}

	public function fixtures(int $club, array $season): array {
		if (!$season) return [];
		$ids = implode(',', SeasonCycleService::seasonIds($this->db,$season['id']));
		$scope = "M.saison_id IN ($ids)";
		if ($season['start'] && $season['end'] > $season['start']) {
			$scope .= ' OR (COALESCE(M.saison_id,0)=0 AND M.datum>=' . (int) $season['start'] . ' AND M.datum<' . (int) $season['end'] . ')';
		}
		$r = $this->db->querySelect(
			'M.id,M.datum,M.stadion_id,M.spieltag,M.spieltyp,M.pokalname,M.pokalrunde,M.saison_id,M.berechnet,M.minutes,M.zuschauer,M.neutral_venue,
			H.name AS opponent,H.id AS opponent_id,H.bild AS crest,L.name AS league,S.name AS stadium,X.payload',
			'spiel M INNER JOIN verein H ON H.id=M.gast_verein LEFT JOIN liga L ON L.id=M.liga_id
			LEFT JOIN stadion S ON S.id=M.stadion_id LEFT JOIN ticketing_match_sale X ON X.match_id=M.id',
			"M.home_verein=%d AND ($scope) ORDER BY M.datum,M.id",[$club]);
		$fixtures = [];
		foreach ($r as $row) {
			if ((int) $row['berechnet'] !== 1 && (int) $row['datum'] <= 0) continue;
			$row['id'] = (int) $row['id'];
			$row['context'] = TicketingService::context($row['spieltyp'],(string) $row['pokalname']);
			$row['competition'] = $row['pokalname'] ?: ($row['context'] === 'league' ? ($row['league'] ?: 'Liga') : TicketingService::CONTEXTS[$row['context']]);
			$row['crest'] = rawurlencode(basename((string) $row['crest']));
			$row['sale'] = $row['payload'] ? json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR) : null;
			$row['booked'] = null;
			unset($row['payload']);
			$fixtures[] = $row;
		}
		$r->free();
		return $fixtures;
	}

	public function season(int $club, array $period, array $fixtures, ?int $limit = null): array {
		$done = array_values(array_filter($fixtures, static fn($r) => (int) $r['berechnet'] === 1));
		if ($limit !== null) $done = array_slice($done,0,$limit);
		$open = array_values(array_filter($fixtures, static fn($r) => !(int) $r['berechnet'] && !$r['sale'] && !(int) $r['minutes'] && $r['zuschauer'] === null));
		$service = new FinanceSeasonViewService($this->db,$this->env,$this->i18n);
		$scope = $period ? $service->scope($period,[$club]) : "1=0";
		$r = $this->db->querySelect('finance_reference_type,finance_reference_id,SUM(betrag) AS amount','konto',
			$scope . " AND LEFT(verwendung,14)<>'seasontickets_' AND betrag>0
                AND (finance_category='ticket_sales' OR verwendung='match_ticketrevenue_subject') GROUP BY finance_reference_type,finance_reference_id");
		$bookings = [];
		$ledger = 0;
		foreach ($r as $row) {
			$amount = (int) $row['amount'];
			if ($limit === null) $ledger += $amount;
			if ($row['finance_reference_type'] === 'match') $bookings[(int) $row['finance_reference_id']] = $amount;
		}
		$r->free();
        $passLedger=['advance'=>0,'exchange'=>0,'rebates'=>0,'refunds'=>0,'hospitality'=>0];
        if ($period && SeasonTicketsService::ready($this->db)) {
            $passRows=$this->db->querySelect('verwendung,finance_reference_id,SUM(betrag) amount','konto',
                $scope." AND verwendung IN ('seasontickets_sale_subject','seasontickets_vip_subject','seasontickets_parking_subject',
                    'seasontickets_exchange_subject','seasontickets_rebate_subject','seasontickets_refund_subject','seasontickets_hospitality_subject')
                    GROUP BY verwendung,finance_reference_id");
            $doneIds=array_fill_keys(array_column($done,'id'),true);
            foreach ($passRows as $line) {
                $key=match($line['verwendung']) {
                    'seasontickets_exchange_subject'=>'exchange','seasontickets_rebate_subject'=>'rebates',
                    'seasontickets_refund_subject'=>'refunds','seasontickets_hospitality_subject'=>'hospitality',
                    default=>'advance',
                };
                if ($limit!==null && in_array($key,['exchange','rebates','refunds'],true) && !isset($doneIds[$line['finance_reference_id']])) continue;
                $passLedger[$key]+=(int)$line['amount'];
            }
            $passRows->free();
        }
		$audiences = [];
		$pairedSales = $pairedCap = $soldOut = $paidTickets = $paidIncome = $unallocated = 0;
		$streak = $longest = 0;
		$sectors = [];
		foreach (TicketingService::SECTORS as $key => $label) $sectors[$key] = ['capacity'=>0,'sold'=>0,'revenue'=>0,'samples'=>0];
		$topIncome = null;
		$withBookings = $linkedIncome = $measured = 0;
		foreach ($done as &$row) {
			$row['booked'] = $bookings[$row['id']] ?? null;
			if ($limit !== null) $ledger += $row['booked'] ?? 0;
			$sale = $row['sale'];
			if ($row['zuschauer'] !== null) $audiences[] = (int) $row['zuschauer'];
			if ($row['booked'] !== null) {
				$withBookings++;
				$linkedIncome += $row['booked'];
				$topIncome = max($topIncome ?? 0,$row['booked']);
			}
			$cap = (int) ($sale['capacity'] ?? 0);
			if ($cap > 0 && $row['zuschauer'] !== null) {
				$measured++;
				$pairedSales += (int) $row['zuschauer'];
				$pairedCap += $cap;
			}
			$full = $cap > 0 && (int) $row['zuschauer'] >= $cap;
			$streak = $full ? $streak + 1 : 0;
			$soldOut += (int) $full;
			$longest = max($longest,$streak);
			if (!$sale) continue;
			$verified = $row['booked'] !== null && $row['booked'] === (int) $sale['revenue'];
			foreach ($sale['sectors'] as $key => $sector) {
				if (!isset($sectors[$key])) continue;
				$sectors[$key]['samples']++;
				$sectors[$key]['capacity'] += $sector['capacity'];
				$sectors[$key]['sold'] += $sector['sold'];
				if (!$verified) continue;
				$sectors[$key]['revenue'] += $sector['revenue'];
				if ($sector['price'] > 0) $paidTickets += $sector['day_sold'] ?? $sector['sold'];
			}
			if ($verified) $paidIncome += $row['booked'];
		}
		unset($row);
		$unallocated = max(0,$ledger-$paidIncome);
		$attendance = array_sum($audiences);
		$avg = $audiences ? $attendance / count($audiences) : null;
		$occupancy = $pairedCap ? 100*$pairedSales/$pairedCap : null;
		$averagePrice = $paidTickets ? $paidIncome / $paidTickets : null;
		$low = $audiences ? min($audiences) : null;
		$high = $audiences ? max($audiences) : null;
		$observed = count($audiences);
		$audience = compact('attendance','avg','occupancy','averagePrice','low','high','observed','soldOut','longest','topIncome','unallocated','withBookings','linkedIncome','measured');
		return $audience + compact('done','open','ledger','sectors','passLedger')+['totalCash'=>$ledger+array_sum($passLedger)];
	}

	public function forecast(int $club, array $open, int $booked, array $preferences,array $passes=[]): array {
		$cases = ['low'=>0,'middle'=>0,'high'=>0];
		$quotes = [];
        $missing = 0;
        $passProjection=SeasonTicketsService::projection($passes);
        $expectedPrepay=$passProjection ? array_sum(array_column($passProjection['sales']['current'],'amount'))+$passProjection['sales']['parking_amount'] : 0;
        $expectedHospitality=$passProjection['sales']['hospitality'] ?? 0;
		$spread = max(0.0,min(0.25,(float) getConfig('tickets_audience_variance_pct',8)/100));
		foreach ($open as $fixture) {
			$inputs = $this->input($club,$fixture['context'],$fixture);
			if ($passProjection && empty($inputs['season_pass'])
                && (int)$fixture['saison_id']===(int)$passProjection['season_id']) {
                $inputs['season_pass']=SeasonTicketMatchService::context($this->db,$club,$fixture,$inputs,$passProjection);
            }
			[$prices,$origin] = TicketingService::priceForMatch($this->db,$inputs,$fixture['id'],$club,$preferences);
			$inputs['ignore_block_prices'] = $origin === 'individual';
			$quote = SimulationAudienceCalculator::ticketEstimate($inputs,$prices);
			if (!$quote['capacity']) $missing++;
            $low=SimulationAudienceCalculator::ticketEstimate($inputs,$prices,1-$spread);
            $high=SimulationAudienceCalculator::ticketEstimate($inputs,$prices,1+$spread);
            $cases['low']+=min($low['cash_revenue'] ?? $low['revenue'],$high['cash_revenue'] ?? $high['revenue'],$quote['cash_revenue'] ?? $quote['revenue']);
            $cases['middle']+=$quote['cash_revenue'] ?? $quote['revenue'];
            $cases['high']+=max($low['cash_revenue'] ?? $low['revenue'],$high['cash_revenue'] ?? $high['revenue'],$quote['cash_revenue'] ?? $quote['revenue']);
			$quotes[$fixture['id']] = $quote + ['origin'=>$origin];
		}
		return ['missing'=>$missing,'quotes'=>$quotes,'remaining'=>$cases,'expectedPrepay'=>$expectedPrepay,'expectedHospitality'=>$expectedHospitality,'end'=>array_map(static fn($n)=>$booked+$expectedPrepay-$expectedHospitality+$n,$cases)];
	}
}

