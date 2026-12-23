<?php

final class SeasonTicketsService {
    public const MIGRATION = '202611260002';
    public const MODELS = ['standing'=>'Stehplatz','seat'=>'Sitzplatz','premium'=>'Premium','vip'=>'VIP',
        'family'=>'Familie','youth'=>'Jugend','business'=>'Business'];
    public const PHASES = ['planning'=>'Planung','renewal'=>'Verlängerung','sale'=>'Freier Verkauf','closed'=>'Verkaufsabschluss',
        'running'=>'Laufende Saison','ended'=>'Saisonende','missed'=>'Verkaufsfenster verpasst'];

    private static ?WeakMap $readOnlySchema=null;

    public static function schemaIsReadOnly(DbConnection $db): bool {
        return !empty(self::$readOnlySchema[$db]);
    }

    public static function withReadOnlySchema(DbConnection $db,callable $operation): mixed {
        self::$readOnlySchema ??= new WeakMap();
        self::$readOnlySchema[$db]=(self::$readOnlySchema[$db] ?? 0)+1;
        try {
            return $operation();
        } finally {
            if (--self::$readOnlySchema[$db]===0) unset(self::$readOnlySchema[$db]);
        }
    }

    public static function ready(DbConnection $db): bool {
        static $ready;
        $ready ??= new WeakMap();
        if (isset($ready[$db])) return true;
        if (!DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION)) return false;
        return $ready[$db]=true;
    }

    public static function enabled(): bool {
        return (bool)getConfig('seasontickets_enabled',1);
    }

    public static function config(string $key,int $default,int $min=0,int $max=100): int {
        return max($min,min($max,(int)getConfig('seasontickets_'.$key,$default)));
    }

    public static function priceBounds(): array {
        $min=self::config('min_price',5,1,10000);
        return [$min,self::config('max_price',3000,$min,10000)];
    }

    public static function calendar(DbConnection $db,int $club,int $season): array {
        $row=self::row($db,"SELECT S.id,S.name,S.beendet,V.stadion_id,V.user_id,V.liga_id,S.liga_id AS season_league,
            (SELECT MIN(M.datum) FROM spiel M WHERE M.saison_id=S.id AND M.spieltyp='Ligaspiel' AND M.datum>0) AS kickoff,
            (SELECT COUNT(*) FROM spiel M WHERE M.saison_id=S.id AND M.spieltyp='Ligaspiel' AND M.home_verein=V.id) AS home_games,
            (SELECT COUNT(*) FROM spiel M WHERE M.saison_id=S.id AND M.spieltyp='Ligaspiel'
                AND (M.home_verein=V.id OR M.gast_verein=V.id) AND (M.berechnet='1' OR M.minutes>0)) AS started
            , (SELECT COUNT(*) FROM spiel H LEFT JOIN ticketing_match_sale X ON X.match_id=H.id
                WHERE H.saison_id=S.id AND H.home_verein=V.id AND H.spieltyp='Ligaspiel'
                AND (H.berechnet='1' OR H.minutes>0 OR X.match_id IS NOT NULL)) AS started_home
            FROM saison S JOIN verein V ON V.id=$club AND V.status=1
            WHERE S.id=$season AND V.nationalteam='0' AND COALESCE(V.is_reserve,0)=0");
        if (!$row) return [];
        $row['kickoff']=(int)$row['kickoff'];
        $row['home_games']=(int)$row['home_games'];
        return $row;
    }

    public static function deadlines(int $kickoff): array {
        $sale=self::config('sale_days',7,1,59);
        $renewal=self::config('renewal_days',14,$sale+1,60);
        $closing=self::config('close_hours',2,0,24);
        return ['renewal'=>$kickoff-$renewal*86400,'sale'=>$kickoff-$sale*86400,'closed'=>$kickoff-$closing*3600,'running'=>$kickoff];
    }

    public static function phase(array $calendar,int $now): string {
        if (!empty($calendar['beendet'])) return 'ended';
        if (empty($calendar['kickoff'])) return 'planning';
        $phase='planning';
        foreach (self::deadlines((int)$calendar['kickoff']) as $key=>$time) if ($now>=$time) $phase=$key;
        return $phase;
    }

    public static function read(DbConnection $db,int $club,int $season,bool $lock=false): array {
        $row=self::row($db,"SELECT * FROM ticketing_season_pass WHERE club_id=$club AND season_id=$season".($lock ? ' FOR UPDATE' : ''));
        if (!$row) return [];
        foreach (['options','offers','sales'] as $key) $row[$key]=$row[$key] ? json_decode($row[$key],true,32,JSON_THROW_ON_ERROR) : [];
        return $row;
    }

    private static function write(DbConnection $db,int $club,int $season,array $calendar,array $options,array $offers): void {
        $stmt=$db->connection->prepare("INSERT INTO ticketing_season_pass
            (club_id,season_id,stadium_id,kickoff,home_games,options,offers) VALUES(?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE stadium_id=VALUES(stadium_id),kickoff=VALUES(kickoff),home_games=VALUES(home_games),
            options=VALUES(options),offers=VALUES(offers)");
        $stadium=(int)$calendar['stadion_id'];
        $optionsJson=json_encode((object)$options,JSON_THROW_ON_ERROR);
        $offersJson=json_encode((object)$offers,JSON_THROW_ON_ERROR);
        $stmt->bind_param('iiiiiss',$club,$season,$stadium,$calendar['kickoff'],$calendar['home_games'],$optionsJson,$offersJson);
        $stmt->execute();
    }

    public static function blocks(array $input): array {
        if (!empty($input['blocks'])) return $input['blocks'];
        $blocks=[];
        foreach (TicketingService::SECTORS as $pool=>[$unused,$label]) {
            $count=(int)($input['capacities'][$pool] ?? 0);
            $blocks[$pool]=['name'=>$label,'counts'=>[$pool=>$count],'prices'=>[],'total'=>$count];
        }
        return $blocks;
    }

    public static function supply(array $input,int $homeGames): array {
        $rows=[];
        [$min,$max]=self::priceBounds();
        $enabled=explode(',',(string)getConfig('seasontickets_models',implode(',',array_keys(self::MODELS))));
        foreach (self::blocks($input) as $block=>$data) foreach ($data['counts'] as $pool=>$capacity) {
            if ($capacity<1 || str_starts_with($pool,'guest')) continue;
            $allowed=match($pool) {
                'vip'=>['vip','business'],
                'seats_grand'=>['premium','seat','family','youth','business'],
                'seats'=>['seat','family','youth'],
                default=>['standing','youth'],
            };
            $daily=(int)($data['prices']['league'][$pool] ?? $input['prices'][$pool]);
            $base=$daily*$homeGames;
            $models=array_intersect_key(self::MODELS,array_flip(array_intersect($allowed,$enabled)));
            if (!$models) continue;
            $key=$block.':'.$pool;
            $recommended=max($min,min($max,(int)round($base*(100-self::config('discount',15,0,45))/100)));
            $rows[$key]=['block'=>$block,'name'=>$data['name'],'pool'=>$pool,'capacity'=>$capacity,
                'max'=>(int)floor($capacity*self::config('quota',90,0,95)/100),
                'base'=>$base,'daily'=>$daily,'recommended'=>$recommended,'models'=>$models];
        }
        return $rows;
    }

    private static function whole(mixed $value,int $min,int $max,string $label): int {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]{1,9}$/D',(string)$value) || $value<$min || $value>$max) {
            throw new InvalidArgumentException($label.' liegt außerhalb des erlaubten Bereichs.');
        }
        return (int)$value;
    }

    public static function save(WebSoccer $env,DbConnection $db,int $club,int $manager,array $data): void {
        if (!self::ready($db) || !self::enabled()) throw new RuntimeException('Der Dauerkartenverkauf ist derzeit deaktiviert.');
        self::withReadOnlySchema($db,static fn()=>self::saveOffer($env,$db,$club,$manager,$data));
    }

    private static function saveOffer(WebSoccer $env,DbConnection $db,int $club,int $manager,array $data): void {
        $season=self::whole($data['pass_season'] ?? '',1,999999999,'Saison');
        $c=$db->connection;
        $c->begin_transaction();
        try {
            $owner=self::lock($db,$club);
            if ($manager<1 || (int)$owner['user_id']!==$manager) throw new RuntimeException('Das Angebot gehört zu einem anderen Verein.');
            $calendar=self::calendar($db,$club,$season);
            $existing=self::read($db,$club,$season,true);
            if (!$calendar || !$calendar['home_games'] || $calendar['started'] || (int)$calendar['liga_id']!==(int)$calendar['season_league']
                || self::phase($calendar,$env->getNowAsTimestamp())!=='planning' || ($existing && $existing['phase']!=='planning')) {
                throw new RuntimeException('Die Angebotsplanung ist für diese Saison bereits geschlossen oder der Spielplan fehlt.');
            }
            $input=SimulationAudienceCalculator::ticketInput($env,$db,$club,0,'Ligaspiel');
            $supply=self::supply($input,$calendar['home_games']);
            $posted=$data['pass_offer'] ?? [];
            if (!is_array($posted) || array_diff_key($posted,$supply)) throw new RuntimeException('Die Stadionaufteilung hat sich geändert. Bitte lade die Seite neu.');
            [$min,$max]=self::priceBounds();
            $offers=[];
            foreach ($posted as $key=>$item) {
                if (!is_array($item)) throw new InvalidArgumentException('Ungültiges Dauerkartenangebot.');
                $row=$supply[$key];
                $quota=self::whole($item['quota'] ?? '',0,$row['max'],'Kontingent');
                if (!$quota) continue;
                $model=$item['model'] ?? '';
                if (!is_string($model) || !isset($row['models'][$model])) throw new InvalidArgumentException('Kartenmodell ist für diesen Bereich nicht verfügbar.');
                $price=self::whole($item['price'] ?? '',$min,$max,'Saisonpreis');
                $offers[$key]=array_intersect_key($row,array_flip(['block','pool','name','base','capacity']))+compact('quota','price','model');
            }
            $features=self::facilities($db,$club);
            $options=['exchange'=>isset($data['pass_exchange']),'cup'=>isset($data['pass_cup']),
                'international'=>isset($data['pass_international']),'hospitality'=>isset($data['pass_hospitality'])];
            if ($options['hospitality'] && !$features['hospitality']) throw new RuntimeException('Für Hospitality muss der Hospitality-Bereich in Betrieb sein.');
            $parkingMaximum=min($features['parking'],array_sum(array_column($offers,'quota')));
            $options['parking_quota']=self::whole($data['pass_parking_quota'] ?? 0,0,$parkingMaximum,'Parkkontingent');
            $options['parking_price']=$options['parking_quota'] ? self::whole($data['pass_parking_price'] ?? '',$min,$max,'Parkplatz-Saisonpreis') : 0;
            self::write($db,$club,$season,$calendar,$options,$offers);
            $c->commit();
        } catch (Throwable $error) {
            $c->rollback();
            throw $error;
        }
    }

    public static function facilities(DbConnection $db,int $club): array {
        $metrics=['parking'=>0,'reachable'=>0.0,'comfort'=>0.0,'experience'=>0.0,'hospitality'=>0.0,'parking_pools'=>[]];
        if (!class_exists('CampusFacilityOperations') || !CampusFacilityOperations::ready($db)) return $metrics;
        $cards=CampusCenterEffects::operatingCards($db,$club);
        foreach (['parking','garage'] as $type) if (!empty($cards[$type]['operating'])) {
            $metrics['parking_pools'][$type]=CampusFacilityOperations::facilityCapacity($cards[$type]);
        }
        $metrics['parking']=array_sum($metrics['parking_pools']);
        $groups=['reachable'=>['parking','garage','transit','shuttle','bicycle','bus'],'comfort'=>['sanitary','security','accessibility'],
            'experience'=>['fanshop','catering','fanpark','museum'],'hospitality'=>['hospitality']];
        foreach ($groups as $metric=>$types) {
            foreach ($types as $type) if (!empty($cards[$type]['operating'])) {
                $metrics[$metric]+=min(5,$cards[$type]['current'])*CampusFacilityOperations::availability($cards[$type]['condition']);
            }
            $metrics[$metric]/=5*count($types);
        }
        return $metrics;
    }

    private static function demandInput(DbConnection $db,int $club,int $season,array $ticket): array {
        $facts=self::row($db,"SELECT COUNT(*) n,COALESCE(AVG(zuschauer),0) audience,
            COALESCE(AVG(CASE WHEN home_verein=$club THEN SIGN(home_tore-gast_tore) ELSE SIGN(gast_tore-home_tore) END),0) form
            FROM (SELECT home_verein,gast_verein,home_tore,gast_tore,zuschauer FROM spiel
                WHERE saison_id<$season AND spieltyp='Ligaspiel' AND berechnet='1' AND (home_verein=$club OR gast_verein=$club)
                ORDER BY datum DESC,id DESC LIMIT 34) M");
        $home=$ticket['home'];
        $fans=0;
        try { $fans=(int)(self::row($db,"SELECT fans_total FROM club_fan_profile WHERE club_id=$club")['fans_total'] ?? 0); }
        catch (mysqli_sql_exception $error) { if ((int)$error->getCode()!==1146) throw $error; }
        $capacity=array_sum($ticket['capacities']);
        $pop=max(0,min(100,(int)($ticket['factors']['popularity'] ?? 50)));
        $facilities=self::facilities($db,$club);
        $comfort=max(0,min(1,((int)($home['level_seatsquality'] ?? 3)+(int)($home['level_vipquality'] ?? 3))/12+$facilities['comfort']*0.16));
        $sport=$facts['n'] ? max(0,min(1,0.5+(float)$facts['form']*0.5)) : 0.5;
        $market=$fans ?: (int)round(max(0.12*$capacity,1.1*(float)$facts['audience'])*(0.65+$pop/100));
        $tierRow=self::row($db,"SELECT AVG(COALESCE(T.p_sitz,0)+COALESCE(T.p_steh,0)+COALESCE(T.p_haupt_sitz,0)+COALESCE(T.p_haupt_steh,0)+COALESCE(T.p_vip,0)) AS size
            FROM verein V JOIN stadion T ON T.id=V.stadion_id WHERE V.liga_id=(SELECT liga_id FROM saison WHERE id=$season)
            AND V.status=1 AND V.nationalteam='0' AND COALESCE(V.is_reserve,0)=0");
        return compact('market','capacity','pop','comfort','sport','facilities')+['tier'=>min(1,sqrt((float)($tierRow['size'] ?? $capacity)/40000))];
    }

    public static function estimate(array $offers,array $prior,array $input,int $sample=0): array {
        $out=[];
        $market=$input['market'];
        $totalCap=max(1,$input['capacity']);
        $effect=self::config('facility_cap',12,0,25)/100;
        $reach=$input['facilities']['reachable'];
        $experience=$input['facilities']['experience'];
        $weights=['pop'=>self::config('weight_popularity',45)/100,'sport'=>self::config('weight_sport',18)/100,
            'comfort'=>self::config('weight_comfort',12)/100,'tier'=>self::config('weight_league',15)/100];
        $discountWeight=self::config('weight_price',85,0,100)/100;
        foreach ($offers as $key=>$offer) {
            $ratio=$offer['price']/max(1,$offer['base']);
            $priceFactor=max(0.07,min(1.65,1+$discountWeight*(1-$ratio)*3.1));
            $facility=min($effect,$effect*(0.5*$reach+0.5*$experience+
                (in_array($offer['model'],['vip','business'],true) ? 0.5*$input['facilities']['hospitality'] : 0)));
            $model=match($offer['model']) {'standing'=>1.14,'premium'=>0.90,'vip','business'=>0.72,'family','youth'=>0.88,default=>1.0};
            $old=$prior[$key] ?? [];
            $loyalty=(int)($old['sold'] ?? 0);
            $increase=$old ? $offer['price']/max(1,$old['price'])-1 : 0;
            $retention=max(0.12,min(0.98,self::config('renew',78)/100+0.13*($input['sport']-0.5)+
                0.12*($input['comfort']-0.5)-0.95*max(0,$increase)+0.3*$facility));
            $renewed=min($offer['quota'],(int)floor($loyalty*$retention));
            $quality=0.27+$weights['pop']*$input['pop']/100+$weights['sport']*$input['sport']+
                $weights['comfort']*$input['comfort']+$weights['tier']*$input['tier'];
            $marketShare=($offer['capacity'] ?? $offer['quota'])/$totalCap;
            $pool=min($market*self::config('weight_fans',27)/100,$totalCap*1.45)*$marketShare*$quality*$priceFactor*$model*(1+$facility);
            $noise=$sample ? 0.91+0.18*((crc32($sample.'|'.$key)%1000)/1000) : 1.0;
            $fresh=max(0,(int)round(($pool-0.60*$loyalty)*$noise));
            $demand=$renewed+$fresh;
            $sold=min($offer['quota'],$demand);
            $out[$key]=$offer+['sold'=>$sold,'renewed'=>$renewed,'waiting'=>max(0,$demand-$offer['quota']),'demand'=>$demand,
                'previous'=>$loyalty,'amount'=>$sold*$offer['price']];
        }
        return $out;
    }

    private static function lock(DbConnection $db,int $club): array {
        return self::row($db,"SELECT user_id FROM verein WHERE id=$club AND status=1 FOR UPDATE");
    }

    public static function run(WebSoccer $env,DbConnection $db): void {
        if (!self::ready($db) || !self::enabled()) return;
        $now=$env->getNowAsTimestamp();
        $ai=self::config('ai',1,0,1);
        if ($ai) {
            $from=$now-10*86400;
            $until=$now+60*86400;
            $candidates=self::rows($db,"SELECT V.id AS club_id,S.id AS season_id
                FROM saison S JOIN verein V ON V.liga_id=S.liga_id AND V.status=1 AND V.nationalteam='0'
                AND COALESCE(V.is_reserve,0)=0 AND COALESCE(V.user_id,0)=0
                JOIN (SELECT saison_id,MIN(datum) kickoff FROM spiel WHERE spieltyp='Ligaspiel' AND datum>0 GROUP BY saison_id) M ON M.saison_id=S.id
                LEFT JOIN ticketing_season_pass P ON P.club_id=V.id AND P.season_id=S.id
                WHERE S.beendet='0' AND P.club_id IS NULL AND V.stadion_id>0 AND M.kickoff BETWEEN $from AND $until
                AND EXISTS (SELECT 1 FROM spiel H WHERE H.saison_id=S.id AND H.home_verein=V.id AND H.spieltyp='Ligaspiel')
                ORDER BY M.kickoff,V.id LIMIT 100");
        } else $candidates=[];
        $renewBy=$now+self::config('renewal_days',14,2,60)*86400;
        $due=self::rows($db,"SELECT P.club_id,P.season_id FROM ticketing_season_pass P
            JOIN saison S ON S.id=P.season_id JOIN verein V ON V.id=P.club_id AND V.status=1
            WHERE P.phase NOT IN ('closed','missed') AND S.beendet='0' AND (P.phase<>'planning' OR P.kickoff<=$renewBy)
            ORDER BY P.kickoff,P.club_id LIMIT 500");
        foreach ([...$candidates,...$due] as $row) {
            $db->connection->begin_transaction();
            try {
                self::advance($env,$db,(int)$row['club_id'],(int)$row['season_id'],$now);
                $db->connection->commit();
            } catch (Throwable $error) {
                $db->connection->rollback();
                error_log('Dauerkarten '.$row['club_id'].'/'.$row['season_id'].': '.$error->getMessage());
            }
        }
    }

    // Called within the job transaction or the transaction that settles the first home match.
    public static function advance(WebSoccer $env,DbConnection $db,int $club,int $season,int $now): array {
        return self::withReadOnlySchema($db,static fn()=>self::advanceLocked($env,$db,$club,$season,$now));
    }

    private static function advanceLocked(WebSoccer $env,DbConnection $db,int $club,int $season,int $now): array {
        $pass=self::read($db,$club,$season);
        if (in_array($pass['phase'] ?? '',['closed','missed'],true) || !self::enabled()) return $pass;
        $owner=self::lock($db,$club);
        if (!$owner) return [];
        $pass=self::read($db,$club,$season,true);
        if (in_array($pass['phase'] ?? '',['closed','missed'],true)) return $pass;
        $calendar=self::calendar($db,$club,$season);
        if (!$calendar || !$calendar['home_games'] || !$calendar['kickoff'] || $calendar['beendet']) return $pass;
        $phase=self::phase($calendar,$now);
        if ($pass && $calendar['started_home']) {
            $db->connection->query("UPDATE ticketing_season_pass SET phase='missed' WHERE club_id=$club AND season_id=$season");
            return [];
        }
        if (!$pass && (!(int)$owner['user_id'] && self::config('ai',1,0,1) && !$calendar['started'])) {
            $ticket=SimulationAudienceCalculator::ticketInput($env,$db,$club,0,'Ligaspiel');
            $offers=[];
            foreach (self::supply($ticket,$calendar['home_games']) as $key=>$group) {
                $quota=min($group['max'],(int)floor($group['capacity']*0.42));
                if (!$quota) continue;
                $offers[$key]=array_intersect_key($group,array_flip(['block','pool','name','base','capacity']))+
                    ['quota'=>$quota,'price'=>$group['recommended'],'model'=>array_key_first($group['models'])];
            }
            self::write($db,$club,$season,$calendar,['exchange'=>true,'cup'=>true,'international'=>true],$offers);
            $pass=self::read($db,$club,$season);
        }
        if (!$pass || $phase==='planning' || ($pass['phase']==='sale' && $phase==='renewal')) return $pass;
        $prior=self::previous($db,$club,$season);
        $sales=$pass['sales'];
        $frozen=$sales['final'] ?? [];
        if (!$frozen && $pass['phase']==='planning') {
            $ticket=SimulationAudienceCalculator::ticketInput($env,$db,$club,0,'Ligaspiel');
            $supply=self::supply($ticket,(int)$pass['home_games']);
            $offers=$pass['offers'];
            foreach ($offers as $key=>&$offer) {
                $offer['quota']=min($offer['quota'],$supply[$key]['max'] ?? 0);
            }
            unset($offer);
            $frozen=self::estimate($offers,$prior,self::demandInput($db,$club,$season,$ticket),$season*1009+$club);
        }
        $nowPhase=$phase;
        if (in_array($phase,['closed','running'],true)) $nowPhase='closed';
        $deadlines=self::deadlines($calendar['kickoff']);
        $fraction=$nowPhase==='closed' ? 1.0 : ($nowPhase==='sale' ?
            max(0,min(1,($now-$deadlines['sale'])/max(1,$deadlines['closed']-$deadlines['sale']))) : 0.0);
        $current=$frozen;
        foreach ($current as $key=>&$group) {
            $group['sold']=max($sales['current'][$key]['sold'] ?? 0,$group['renewed']+(int)floor(($group['sold']-$group['renewed'])*$fraction));
            $group['amount']=$group['sold']*$group['price'];
            if ($nowPhase!=='closed') $group['waiting']=0;
        }
        unset($group);
        $sales=['current'=>$current,'final'=>$frozen,'prior'=>array_sum(array_column($prior,'sold')),'parking'=>0,'parking_amount'=>0,'hospitality'=>0];
        $booked=0;
        if ($nowPhase==='closed') {
            $options=$pass['options'];
            $sold=array_sum(array_column($current,'sold'));
            $features=self::facilities($db,$club);
            $sales=array_replace($sales,self::extras($options,$current,$features,(int)$pass['home_games']));
            $grouped=[];
            foreach ($current as $group) $grouped[$group['model']]=($grouped[$group['model']] ?? 0)+$group['amount'];
            foreach ($grouped as $model=>$amount) if ($amount) {
                $subject=in_array($model,['vip','business'],true) ? 'seasontickets_vip_subject' : 'seasontickets_sale_subject';
                self::book($env,$db,$club,$season,$amount,$subject,"pass:$club:$season:$model",null,self::MODELS[$model]);
            }
            if ($sales['parking_amount']) self::book($env,$db,$club,$season,$sales['parking_amount'],'seasontickets_parking_subject',
                "pass:$club:$season:parking",null,'Parkplatz-Dauerkarten');
            if ($sales['hospitality']) self::book($env,$db,$club,$season,-$sales['hospitality'],'seasontickets_hospitality_subject',
                "pass:$club:$season:hospitality",null,'Hospitality');
            $booked=$now;
            if ($sold>0 && (int)$owner['user_id'] && class_exists('FanEcosystemService') && DatabaseMigrationService::isMigrationApplied($db,'202609020004')) {
                $priceRatio=0;
                foreach ($current as $group) $priceRatio+=$group['sold']*$group['price']/max(1,$group['base']);
                $priceRatio/=$sold;
                FanEcosystemService::recordEvent($db,$club,$priceRatio>1.10 ? 'season_pass_price' : 'season_pass_binding',
                    $priceRatio>1.10 ? -0.10 : 0.06,$priceRatio>1.10 ? -2 : 1,"pass:$club:$season");
            }
        }
        $json=json_encode($sales,JSON_THROW_ON_ERROR);
        $stmt=$db->connection->prepare('UPDATE ticketing_season_pass SET phase=?,sales=?,booked_at=?,kickoff=? WHERE club_id=? AND season_id=?');
        $stmt->bind_param('ssiiii',$nowPhase,$json,$booked,$calendar['kickoff'],$club,$season);
        $stmt->execute();
        return self::read($db,$club,$season,true);
    }

    public static function previous(DbConnection $db,int $club,int $season): array {
        $row=self::row($db,"SELECT sales FROM ticketing_season_pass WHERE club_id=$club AND phase='closed'
            AND season_id=(SELECT M.saison_id FROM spiel M WHERE M.saison_id<$season AND M.spieltyp='Ligaspiel'
                AND (M.home_verein=$club OR M.gast_verein=$club) ORDER BY M.saison_id DESC LIMIT 1)");
        return $row ? (json_decode($row['sales'],true,32,JSON_THROW_ON_ERROR)['current'] ?? []) : [];
    }

    public static function book(WebSoccer $env,DbConnection $db,int $club,int $season,int $amount,string $subject,string $key,?int $match,string $label): void {
        if (!$amount) return;
        $meta=['source_system'=>'tickets','season_id'=>$season,'reference_type'=>$match ? 'match' : 'season_pass',
            'reference_id'=>$match ?? $season,'idempotency_key'=>$key,'force'=>true];
        if ($amount>0) BankAccountDataService::bookCredit($env,$db,$club,$amount,$subject,$label,$meta,true);
        else BankAccountDataService::bookDebit($env,$db,$club,-$amount,$subject,$label,$meta,true);
    }

    private static function extras(array $options,array $groups,array $facilities,int $games): array {
        $sold=array_sum(array_column($groups,'sold'));
        $price=(int)($options['parking_price'] ?? 0);
        $max=min($facilities['parking'],(int)($options['parking_quota'] ?? 0),$sold);
        $takeup=max(0.02,min(0.32,0.32-$price/max(1,250*$games)));
        $parking=min($max,(int)floor($sold*$takeup));
        $parkingAmount=$parking*$price;
        $hospitality=0;
        if (!empty($options['hospitality']) && $facilities['hospitality']) {
            $vip=0;
            foreach ($groups as $group) if ($group['pool']==='vip' && in_array($group['model'],['vip','business'],true)) {
                $vip+=$group['sold'];
            }
            $hospitality=$vip*$games*self::config('hospitality_cost',12,0,1000);
        }
        return ['parking'=>$parking,'parking_amount'=>$parkingAmount,'hospitality'=>$hospitality];
    }

    public static function projection(array $view): array {
        $pass=$view['pass'] ?? [];
        if (!$pass || !self::enabled() || in_array($pass['phase'],['closed','missed'],true) || $view['phase']==='ended') return [];
        $sales=$pass['sales']['final'] ?? $view['forecast'];
        if (!$sales) return [];
        $extras=self::extras($pass['options'],$sales,$view,(int)$pass['home_games']);
        return array_replace($pass,['phase'=>'closed','sales'=>['current'=>$sales]+$extras]);
    }

    public static function readModel(WebSoccer $env,DbConnection $db,int $club,int $season,array $ticket): array {
        if (!self::ready($db) || !$season) return [];
        $calendar=self::calendar($db,$club,$season);
        if (!$calendar) return [];
        $pass=self::read($db,$club,$season);
        $phase=$pass && $pass['phase']==='missed' ? 'missed' : self::phase($calendar,$env->getNowAsTimestamp());
        if (in_array($pass['phase'] ?? '',['renewal','sale'],true) && $phase==='planning') $phase=$pass['phase'];
        $supply=self::supply($ticket,$calendar['home_games']);
        $offers=$pass['offers'] ?? [];
        $prior=self::previous($db,$club,$season);
        $input=self::demandInput($db,$club,$season,$ticket);
        $forecast=self::estimate($offers,$prior,$input);
        $sales=($pass['phase'] ?? '')==='missed' ? [] : ($pass['sales']['current'] ?? []);
        $attractiveness=$offers ? (int)round(array_sum(array_map(static fn($offer)=>100*max(0,min(1,(1.25-$offer['price']/max(1,$offer['base']))/0.55)),$offers))/count($offers)) : null;
        $history=self::rows($db,"SELECT P.season_id,P.sales,S.name FROM ticketing_season_pass P JOIN saison S ON S.id=P.season_id
            WHERE P.club_id=$club AND P.phase='closed' ORDER BY P.kickoff DESC,P.season_id DESC LIMIT 8");
        foreach ($history as &$row) {
            $details=json_decode($row['sales'],true,32,JSON_THROW_ON_ERROR);
            $row['sold']=array_sum(array_column($details['current'] ?? [],'sold'));
            unset($row['sales']);
        }
        unset($row);
        $totals=[];
        foreach (['sold','renewed','waiting','amount','quota'] as $field) $totals[$field]=array_sum(array_column($sales,$field));
        $projected=[];
        foreach (['demand','quota','amount'] as $field) $projected[$field]=array_sum(array_column($forecast,$field));
        $canEdit=self::enabled() && $phase==='planning' && !$calendar['started'] && $calendar['home_games']>0 &&
            (int)$calendar['liga_id']===(int)$calendar['season_league'] && (!$pass || $pass['phase']==='planning');
        $factors=['Fanpotenzial'=>min(100,(int)round(100*$input['market']/max(1,$input['capacity'])*0.55)),
            'Fanbeliebtheit'=>$input['pop'],'Ligaumfeld'=>round($input['tier']*100),'Sportliche Entwicklung'=>round($input['sport']*100),'Stadionkomfort'=>round($input['comfort']*100),
            'Verkehrsanbindung'=>round($input['facilities']['reachable']*100),'Fanangebote'=>round($input['facilities']['experience']*100)];
        if ($attractiveness!==null) $factors['Preisattraktivität']=$attractiveness;
        return compact('calendar','pass','phase','supply','offers','prior','forecast','sales','history','totals','projected','canEdit','factors')
            +['phaseLabel'=>self::PHASES[$phase],'phases'=>self::deadlines($calendar['kickoff']),'bounds'=>self::priceBounds(),
                'parking'=>$input['facilities']['parking'],'hospitality'=>$input['facilities']['hospitality'],'quotaLimit'=>self::config('quota',90,0,95),
                'modelNames'=>self::MODELS,'discount'=>self::config('discount',15,0,45)];
    }

    private static function row(DbConnection $db,string $sql): array {
        return self::rows($db,$sql)[0] ?? [];
    }

    private static function rows(DbConnection $db,string $sql): array {
        $result=$db->connection->query($sql);
        $rows=$result->fetch_all(MYSQLI_ASSOC);
        $result->free();
        return $rows;
    }
}

