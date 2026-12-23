<?php

final class StadiumCenterDataService {
    public const FACILITIES = ['pitch'=>'Spielfeld & Rasen','videowall'=>'Videowände',
        'seatsquality'=>'Sitz- und Stehplätze','vipquality'=>'VIP-Logen'];

    public function __construct(private DbConnection $db, private WebSoccer $env, private I18n $i18n) {}

    public static function maintenanceCost(WebSoccer $env, array $stadium, string $type): int {
        if (!isset($stadium['places_seats'])) {
            $stadium += ['places_stands'=>$stadium['p_steh'],'places_seats'=>$stadium['p_sitz'],
                'places_stands_grand'=>$stadium['p_haupt_steh'],'places_seats_grand'=>$stadium['p_haupt_sitz'],'places_vip'=>$stadium['p_vip']];
        }
        if ((int)$stadium['level_'.$type] < 1) return 0;
        $stadium['level_'.$type] = min(4,(int)$stadium['level_'.$type]);
        return max(0,(int) round(StadiumsDataService::computeUpgradeCosts($env,$type,$stadium) *
            max(0.05,min(1,(float) getConfig('stadium_center_maintenance_factor',0.25)))));
    }

    public static function applyClassicCapacityBlock(DbConnection $db,int $club,array $home): array {
        $ratio = max(0,min(0.75,(float)getConfig('stadium_center_classic_block_share',0.20)));
        try {
            $result = $db->connection->query("SELECT tribune_code,p_steh,p_sitz,p_haupt_steh,p_haupt_sitz,p_vip FROM stadium_construction WHERE team_id=$club ORDER BY id LIMIT 1");
        } catch (mysqli_sql_exception $error) {
            if ((int)$error->getCode() === 1146) return $home;
            throw $error;
        }
        if (!$result) return $home;
        $project = $result->fetch_assoc();
        $result->free();
        $affected = match($project['tribune_code'] ?? '') {
            'main_grand'=>['places_stands_grand'=>1,'places_seats_grand'=>1],
            'vip'=>['places_vip'=>1],'opposite'=>['places_stands'=>1],
            'north','south'=>['places_seats'=>0.5],default=>[],
        };
        foreach (['places_stands'=>'p_steh','places_seats'=>'p_sitz','places_stands_grand'=>'p_haupt_steh',
            'places_seats_grand'=>'p_haupt_sitz','places_vip'=>'p_vip'] as $key=>$column) {
            $blocked = max((int)floor($home[$key]*$ratio*($affected[$key] ?? 0)),-(int)($project[$column] ?? 0));
            $home[$key] = max(0,(int)$home[$key]-$blocked);
        }
        return $home;
    }

    public function dashboard(int $club, array $stadium, ?array $construction, ?array $modular, ?array $plan): array {
        $r = $this->db->querySelect('V.name,V.bild,V.liga_id,V.finanz_budget,S.stadt,S.land,S.picture,
            S.p_steh,S.p_sitz,S.p_haupt_steh,S.p_haupt_sitz,S.p_vip,
            S.maintenance_pitch,S.maintenance_videowall,S.maintenance_seatsquality,S.maintenance_vipquality',
            'verein V JOIN stadion S ON S.id=V.stadion_id','V.id=%d',[$club],1);
        $identity = $r->fetch_assoc();
        $r->free();
        $id = (int) $stadium['stadium_id'];
        $layout = StadiumCenterLayout::decodeForView(StadiumCenterLayout::load($this->db,$id));
        $pools = StadiumCenterLayout::baseline($identity,$layout);
        $dashboard = new TicketingDashboardService($this->db,$this->env,$this->i18n);
        $seasonService = new FinanceSeasonViewService($this->db,$this->env,$this->i18n);
        $periods = $seasonService->seasons($club,(int)$identity['liga_id']);
        $active = $period = [];
        $want = $this->env->getRequestParameter('stadium_season');
        foreach ($periods as $item) {
            if (!$active && $item['current']) $active = $item;
            if ((string)$item['id'] === $want) $period = $item;
        }
        $period = $period ?: ($active ?: ($periods[0] ?? []));
        $isCurrent = $active && $active['id'] === $period['id'];
        $fixtures = $dashboard->fixtures($club,$period);
        $stats = $dashboard->season($club,$period,$fixtures);
        $input = $dashboard->input($club,'league');
        $blocks = StadiumCenterLayout::allocate($pools,$layout);
        $operatingBlocks = StadiumCenterLayout::allocate(StadiumCenterLayout::pools($input['capacities'],$input['home']),$layout);
        $bookedBlocks = [];
        foreach ($stats['done'] as $match) foreach ($match['sale']['blocks'] ?? [] as $blockId=>$block) {
            $values = $bookedBlocks[$blockId] ?? ['name'=>$block['name'],'capacity'=>0,'sold'=>0,'revenue'=>0];
            $values['capacity'] += $block['capacity'];
            $values['sold'] += $block['sold'];
            if ($match['booked'] !== null && $match['sale']['revenue'] === $match['booked']) $values['revenue'] += $block['revenue'];
            $bookedBlocks[$blockId] = $values;
        }
        $now = $this->env->getNowAsTimestamp();
        $remaining = $isCurrent ? array_values(array_filter($stats['open'],static fn($r)=>(int)$r['datum']>$now)) : [];
        $passes=SeasonTicketsService::readModel($this->env,$this->db,$club,(int)($period['id'] ?? 0),$input);
        $forecast = $isCurrent ? $dashboard->forecast($club,$remaining,$stats['totalCash'],TicketingService::preferences($this->db,$club),$passes) : null;
        $buildQuote = null;
        if ($plan && $plan['days_min'] > 0 && $plan['cost_max'] > 0) {
            $firstUsable = strtotime('+' . $plan['days_min'] . ' days',$now);
            $delta = $matchCount = 0;
            $prefs = TicketingService::preferences($this->db,$club);
            foreach ($remaining as $fixture) {
                if ((int)$fixture['datum'] < $firstUsable || ((int)$fixture['stadion_id'] > 0 && (int)$fixture['stadion_id'] !== $id)) continue;
                $before = $forecast['quotes'][$fixture['id']];
                if (!$before['capacity']) continue;
                $future = $dashboard->input($club,$fixture['context'],$fixture);
                if ($plan['tribune'] === 'main_grand') $future['home']['places_seats_grand'] += $plan['seats'];
                elseif ($plan['tribune'] === 'vip') $future['home']['places_vip'] += $plan['seats'];
                else {
                    $future['home']['places_seats'] += $plan['seats'];
                    $future['home']['places_stands'] += $plan['standing'];
                }
                $future['capacities'] = StadiumCenterLayout::ticketCapacity($future['home'],$layout);
                $future['blocks'] = StadiumCenterLayout::allocate(StadiumCenterLayout::pools($future['capacities'],$future['home']),$layout);
                [$prices,$origin] = TicketingService::priceForMatch($this->db,$future,$fixture['id'],$club,$prefs);
                $future['ignore_block_prices'] = $origin === 'individual';
                $new=SimulationAudienceCalculator::ticketEstimate($future,$prices);
                $delta += ($new['cash_revenue'] ?? $new['revenue'])-($before['cash_revenue'] ?? $before['revenue']);
                $matchCount++;
            }
            $buildQuote = ['games'=>$matchCount,'delta'=>$delta,'earliest'=>$firstUsable,
                'budgetMin'=>(int)$identity['finanz_budget']-$plan['cost_max'],'budgetMax'=>(int)$identity['finanz_budget']-$plan['cost_min']];
        }
        $next = $remaining[0] ?? null;
        $quote = $next ? $forecast['quotes'][$next['id']] : null;
        $installed = array_sum($pools);
        $available = array_sum($input['capacities']);
        $facility = [];
        $campusVideo=CampusFacilityOperations::ready($this->db)
            ? (CampusCenterEffects::operatingCards($this->db,$club)['videowall'] ?? []) : null;
        foreach (self::FACILITIES as $key=>$label) {
            if ($key==='videowall' && $campusVideo!==null) {
                $facility[$key]=['label'=>$label,'level'=>$campusVideo['current'] ?? 0,'condition'=>$campusVideo['condition'] ?? null,
                    'maintenance'=>0,'campus'=>true];
                continue;
            }
            $level = (int)$stadium['level_'.$key];
            $interval = max(1,(int)getConfig('stadium_maintenanceinterval_'.$key,1));
            $remainingLife = min($interval,max(0,(int)$identity['maintenance_'.$key]));
            $facility[$key] = ['label'=>$label,'level'=>$level,'condition'=>$level > 0 ? (int)round(100*$remainingLife/$interval) : null,
                'maintenance'=>$remainingLife < $interval ? self::maintenanceCost($this->env,$stadium,$key) : 0];
        }
        $conditions = array_values(array_filter(array_column($facility,'condition'),static fn($n)=>$n !== null));
        $condition = $conditions ? (int)round(array_sum($conditions)/count($conditions)) : null;
        $infra = array_sum(array_column($facility,'level'))*125;
        $infraMax = count($facility)*5*125;
        $level = (int)ceil($installed/10000)+(int)$stadium['level_vipquality']+(int)$facility['videowall']['level'];

        $project = null;
        if ($construction) {
            $deadline = (int)$construction['deadline'];
            $started = (int)$construction['started'];
            $project = ['builder'=>$construction['builder_name'],'started'=>$started,'deadline'=>$deadline,'cost'=>(int)$construction['agreed_cost'],
                'additional'=>array_sum(array_map(static fn($k)=>(int)($construction[$k] ?? 0),['p_steh','p_sitz','p_haupt_steh','p_haupt_sitz','p_vip'])),
                'progress'=>max(0,min(99,round(100*($now-$started)/max(1,$deadline-$started))))];
        } elseif ($modular) {
            $total = max(1,(int)$modular['construction_seasons_total']);
            $project = ['builder'=>$modular['builder_name'],'started'=>(int)$modular['created_at'],'deadline'=>null,
                'cost'=>(int)$modular['cost_total'],'additional'=>(int)$modular['capacity_add'],
                'progress'=>max(0,min(100,round(100*($total-(int)$modular['construction_seasons_remaining'])/$total)))];
        }
        $financial = $this->financial($period ? $seasonService->scope($period,[$club]) : '1=0');
        $context = (string)$this->env->getRequestParameter('stadium_context');
        if (!isset(TicketingService::CONTEXTS[$context])) $context='league';
        $basePrices = $dashboard->input($club,$context)['prices'];
        $tab = (string)$this->env->getRequestParameter('stadium_tab');
        if (!in_array($tab,['home','blocks','build','maintenance','sponsoring','finals','economy','history'],true)) {
            $action = (string)$this->env->getRequestParameter('action');
            $tab = match(true) {
                $plan !== null || str_contains($action,'stadium-construction') || str_contains($action,'expand') || str_contains($action,'extend-stadium')=>'build',
                str_contains($action,'sponsor') || str_contains($action,'naming-rights') || str_contains($action,'pitchside-ad')=>'sponsoring',
                str_contains($action,'final-bid')=>'finals', str_contains($action,'upgrade-stadium')=>'maintenance',default=>'home',
            };
        }
        $selected = (string)$this->env->getRequestParameter('stadium_block');
        $year = $layout['opened_year'];
        $image = $layout['image'] ?: $identity['picture'];
        $imagePath = $image ? rawurlencode(basename((string)$image)) : '';
        [$minPrice,$maxPrice] = TicketingService::bounds();
        $token = SaveStadiumCenterController::token();
        $projectBlockTarget = (string)$this->env->getRequestParameter('center_block_target');
        $projectBlockName = mb_substr(trim((string)$this->env->getRequestParameter('center_block_name')),0,65);
        return compact('identity','layout','pools','blocks','operatingBlocks','bookedBlocks','stats','period','periods','forecast',
            'next','quote','installed','available','passes','facility','condition','infra','infraMax','level','project','financial',
            'tab','selected','context','basePrices','minPrice','maxPrice','token','imagePath','year','projectBlockName','projectBlockTarget','buildQuote')
            + ['fields'=>StadiumCenterLayout::FIELDS,'contexts'=>TicketingService::CONTEXTS];
    }

    private function financial(string $scope): array {
        $r = $this->db->querySelect('verwendung,finance_category,SUM(betrag) AS amount','konto',
            $scope . " AND (finance_category='ticket_sales' OR verwendung LIKE 'stadium%' OR verwendung='match_ticketrevenue_subject') GROUP BY verwendung,finance_category");
        $totals = ['tickets'=>0,'ads'=>0,'naming'=>0,'finals'=>0,'maintenance'=>0,'expansion'=>0,'operations'=>0];
        foreach ($r as $row) {
            $key = match(true) {
                $row['finance_category']==='ticket_sales' || $row['verwendung']==='match_ticketrevenue_subject'=>'tickets',
                $row['verwendung']==='stadium_pitchside_ads_subject'=>'ads',
                $row['verwendung']==='stadium_naming_rights_subject'=>'naming',
                str_starts_with($row['verwendung'],'stadium_final')=>'finals',
                str_contains($row['verwendung'],'maintenance') || str_contains($row['verwendung'],'upgrade')=>'maintenance',
                str_contains($row['verwendung'],'loan')=>null,
                str_contains($row['verwendung'],'extend') || str_contains($row['verwendung'],'construction')=>'expansion',
                default=>'operations',
            };
            if ($key !== null) $totals[$key] += (int)$row['amount'];
        }
        $r->free();
        return $totals + ['net'=>array_sum($totals)];
    }
}
