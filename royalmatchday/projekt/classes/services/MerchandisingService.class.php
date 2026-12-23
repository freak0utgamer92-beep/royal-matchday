<?php

final class MerchandisingService {
    public const MIGRATION = '202611260009';
    public const CHANNELS = ['match'=>'Spieltag', 'store'=>'Vereinsshop', 'online'=>'Online-Fanshop','intl'=>'Internationaler Fanshop'];
    public const TASKS = [
        'planning'=>'Produktionsplanung', 'restock'=>'Nachproduktion', 'prices'=>'Verkaufspreise',
        'collections'=>'Kollektionen', 'editions'=>'Sondereditionen', 'presentations'=>'Spielerpräsentationen',
        'clearance'=>'Abverkauf', 'assortment'=>'Sortiment',
    ];

    public static function ready(DbConnection $db): bool {
        static $checked;
        $checked ??= new WeakMap();
        return $checked[$db->connection] ??= DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION);
    }

    public static function token(): string {
        return $_SESSION['merchandising_token'] ??= bin2hex(random_bytes(32));
    }

    public static function validate(DbConnection $db): void {
        if (!FanshopDataService::cfg('fanshop_enabled', '1') || !self::ready($db)) {
            throw new BusinessRuleException('Der Fanshop ist momentan nicht verfügbar.');
        }
        $token = $_POST['merchandising_token'] ?? null;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token)
            || !isset($_SESSION['merchandising_token']) || !hash_equals($_SESSION['merchandising_token'],$token)) {
            throw new BusinessRuleException('Bitte lade den Fanshop neu und sende das Formular erneut.');
        }
    }

    public static function rows(DbConnection $db, string $sql): array {
        $result = $db->connection->query($sql);
        try {
            return $result->fetch_all(MYSQLI_ASSOC);
        } finally {
            $result->free();
        }
    }

    public static function activeSeason(DbConnection $db, int $club): int {
        return (int)(self::rows($db, "SELECT S.id FROM saison S JOIN verein V ON S.liga_id=V.liga_id
            WHERE V.id=$club AND S.beendet='0' ORDER BY S.id DESC LIMIT 1")[0]['id'] ?? 0);
    }

    public static function registerSale(DbConnection $db, int $club, string $channel, int $event, int $season, int $time): bool {
        $db->connection->query("INSERT IGNORE INTO fanshop_sale_event VALUES ($club,'$channel',$event,$season,$time)");
        return $db->connection->affected_rows === 1;
    }

    public static function elasticity(float $price, float $reference): float {
        $ratio = max(.1, $price / max(1, $reference));
        return max(.12, min(1.5, $ratio ** -1.55));
    }

    public static function charge(WebSoccer $env, DbConnection $db, int $club, int $amount, string $subject, string $kind, int $id,int $budget=0): void {
        if ($amount < 1) return;
        $balance = (int)(self::rows($db, "SELECT finanz_budget FROM verein WHERE id=$club")[0]['finanz_budget'] ?? 0);
        if ($balance < $amount) throw new BusinessRuleException('Das Vereinsbudget reicht für diesen Auftrag nicht aus.');
        $season=self::activeSeason($db,$club);
        if ($budget>0) {
            $spent=(int)(self::rows($db,"SELECT COALESCE(SUM(-betrag),0) spent FROM konto WHERE verein_id=$club
                AND finance_source_system='fanshop' AND finance_reference_type IN ('auto_production','auto_collection','auto_edition','auto_presentation')
                AND finance_season_id=$season")[0]['spent']??0);
            if (!$season || $spent+$amount>$budget) throw new BusinessRuleException('Das saisonale Fanshop-Ausgabenlimit ist erreicht.');
            $kind='auto_'.$kind;
        }
        BankAccountDataService::bookDebit($env,$db,$club,$amount,$subject,'Fanshop',[
            'source_system'=>'fanshop','season_id'=>$season,'reference_type'=>$kind,'reference_id'=>$id,
            'idempotency_key'=>"fanshop/$kind/$club/$id",
        ],true);
    }

    public static function sale(WebSoccer $env, DbConnection $db, int $club, string $channel, int $event, int $season, int $time,
        int $potential, int $limit, float $factor, array $context, string $strategy='balanced', string $sortiment='general'): array {
        $total = 0;
        $count = 0;
        $lines = [];
        $prior=[];
        if (ClubManagementService::ready($db)) {
            ClubShopSales::snapshotPriorStock($db,$club,self::activeSeason($db,$club));
            $prior=ClubShopSales::priorStock($db,$club);
        }
        $stock = array_column(self::rows($db,"SELECT product_id,quantity,value_cents FROM fanshop_inventory WHERE verein_id=$club AND quantity>0"),null,'product_id');
        if (!self::registerSale($db,$club,$channel,$event,$season,$time) || !$stock || $potential < 1 || $limit < 1) return [$total,$count,$lines];
        $products = FanshopDataService::getActiveProducts($db,FanshopDataService::getClubFanshopLevel($db,$club),$club,true);
        $products = FanshopDataService::applyClubProductState($db,$club,$products);
        $staff = StaffsDataService::getFanshopRevenueBonusPct($env,$db,$club);
        $campaigns = self::rows($db,"SELECT C.affected_category_id,A.sales_bonus_percent FROM club_fanshop_collections A
            JOIN fanshop_collections C ON C.id=A.collection_id WHERE A.club_id=$club AND A.is_active=1 AND A.starts_at<=$time AND A.ends_at>$time");
        require_once __DIR__.'/RmdAwardPrestige.class.php';
        $awardDemand=RmdAwardPrestige::bonus($db,'demand_pct',$club,$time);
        $editions=array_column(self::rows($db,"SELECT product_name,MAX(demand_bonus_percent) AS bonus FROM club_fanshop_special_editions
            WHERE club_id=$club AND is_active=1 AND starts_at<=$time AND ends_at>$time GROUP BY product_name"),'bonus','product_name');
        $players = self::players($db,$club);
        $popularityByPlayer=array_column($players,'popularity','id');
        $personalStock=[];
        foreach (ClubShopSales::playerStocks($db,$club) as $lot) {
            $id=$lot['product_id'];
            $lot['demand']=(int)($popularityByPlayer[$lot['player_id']]??max(5,round($lot['popularity']*.45)));
            if ($lot['demand']>($personalStock[$id]['demand']??0)) $personalStock[$id]=$lot;
        }
        $outfitter=ClubShopSales::outfitter($db,$club);
        $kitRevenue=0;
        foreach ($products as $product) {
            $id = (int)$product['id'];
            if (empty($stock[$id]) || $count >= $limit || (isset($product['listed']) && !$product['listed'])) continue;
            $totalStock=(int)$stock[$id]['quantity'];
            $oldQuantity=min($totalStock,(int)($prior[$id]['quantity']??0));
            $regularStock=$totalStock-$oldQuantity;
            $oldPrice=isset($prior[$id]) && ((int)$prior[$id]['discount']>0 || $regularStock===0);
            $available=$oldPrice?$oldQuantity:$regularStock;
            $personal=!empty($product['is_player_product']) && ClubManagementService::ready($db);
            $lot=$personal?($personalStock[$id]??[]):[];
            if ($personal) $available=min($available,(int)($lot['quantity']??0));
            if (!$available) continue;
            $price = (int)round(FanshopDataService::getPrice($db,$club,$id,$product)*match($strategy){'friendly'=>.83,'premium'=>1.25,default=>1});
            $price = max((int)ceil($product['min_price']??1), min((int)floor($product['max_price']??120),$price));
            if ($oldPrice) $price=max(1,(int)round($product['default_price']*(1-(int)$prior[$id]['discount']/100)));
            $category = (int)$product['category'];
            $shirt = $product['category_name']==='Trikots';
            $scopedBonus = 0;
            foreach ($campaigns as $campaign) {
                if (!$campaign['affected_category_id'] || (int)$campaign['affected_category_id']===(int)$product['category_id']) $scopedBonus=max($scopedBonus,(float)$campaign['sales_bonus_percent']);
            }
            $editionBonus=min(25,(float)($editions[$product['name']]??0));
            $modifier = min(1.55,max(.45,$factor*(float)$context['total_factor']*(1+($staff+min(25,$scopedBonus)+$editionBonus
                +($shirt ? min(15,(float)$context['player_jersey_bonus_pct']+$awardDemand) : 0))/100)));
            $categoryScale = match($category){2=>.75,3=>.78,default=>.89} * FanshopDataService::categoryDemandMultiplier($category);
            if ($sortiment!=='general') $categoryScale *= $category===($sortiment==='local'?2:1) ? 1.15 : .9;
            $variance = .90 + (abs(crc32("$club/$channel/$event/$id"))%21)/100;
            $demand = $potential*$modifier*$categoryScale*max(.05,($lot['demand']??$product['popularity'])/100)*self::elasticity($price,(float)($product['default_price']??$price))*$variance;
            $units = min($available,$limit-$count,(int)floor($demand/max(10,((float)($product['default_price']??$price))/2)));
            if ($units < 1) continue;
            $count += $units;
            $revenue = $units*$price;
            $total += $revenue;
            if ($outfitter && ClubShopSales::isKit($product)) $kitRevenue+=$revenue;
            $basis = (int)$stock[$id]['value_cents'];
            $oldValue=min($basis,(int)($prior[$id]['value_cents']??0));
            $lotValue=$oldPrice?$oldValue:$basis-$oldValue;
            if ($lot) $lotValue=min($lotValue,(int)$lot['value_cents']);
            $cost = $units===$available ? $lotValue : (int)round($lotValue*$units/$available);
            $remaining = $totalStock-$units;
            if ($oldPrice) ClubManagementService::query($db,'UPDATE club_shop_prior_stock SET quantity=?,value_cents=? WHERE club_id=? AND product_id=?',
                [$oldQuantity-$units,$oldValue-$cost,$club,$id]);
            if ($lot) ClubManagementService::query($db,'UPDATE club_shop_player_stock SET quantity=quantity-?,value_cents=value_cents-?
                WHERE club_id=? AND product_id=? AND player_id=?',[$units,$cost,$club,$id,(int)$lot['player_id']]);
            $db->queryUpdate(['quantity'=>$remaining,'value_cents'=>$basis-$cost],'fanshop_inventory','verein_id=%d AND product_id=%d',[$club,$id]);
            $db->connection->query("UPDATE club_fanshop_products SET stock=$remaining,sold_total=sold_total+$units,
                revenue_total=revenue_total+$revenue WHERE club_id=$club AND product_id=$id");
            $assigned = 0;
            $allocated = 0;
            if (!$lot && !$oldPrice && $shirt && $players) {
                $playerUnits = (int)floor($units*.55);
                $weight = array_sum(array_column($players,'popularity'));
                foreach ($players as $player) {
                    $share = (int)floor($playerUnits*$player['popularity']/max(1,$weight));
                    if ($share < 1) continue;
                    $part=(int)floor($cost*$share/$units);
                    self::saleLine($db,$club,$channel,$event,$id,(int)$player['id'],$share,$share*$price,$part);
                    $assigned += $share;
                    $allocated += $part;
                }
            }
            self::saleLine($db,$club,$channel,$event,$id,(int)($lot['player_id']??0),$units-$assigned,($units-$assigned)*$price,$cost-$allocated);
            $lines[] = ['name'=>$product['name'],'units'=>$units,'price'=>$price,'revenue'=>$revenue,'remaining'=>$remaining];
        }
        if ($total > 0) BankAccountDataService::bookCredit($env,$db,$club,$total,'fanshop_revenue_subject','Fanshop',[
            'source_system'=>'fanshop','season_id'=>$season,'reference_type'=>'fanshop_'.$channel,'reference_id'=>$event,
            'idempotency_key'=>"fanshop/sale/$club/$channel/$event",
        ],true);
        ClubShopSales::bookOutfitterShare($env,$db,$club,$season,$outfitter,$kitRevenue,$channel,$event);
        $shipping=(int)round($total*match($channel){'online'=>.07,'store'=>.02,'intl'=>.14,default=>0});
        if ($shipping>0) BankAccountDataService::bookDebit($env,$db,$club,$shipping,'fanshop_logistics_subject','Fanshop',[
            'source_system'=>'fanshop','season_id'=>$season,'reference_type'=>'logistics','reference_id'=>$event,
            'idempotency_key'=>"fanshop/logistics/$club/$channel/$event",
        ],true);
        return [$total,$count,$lines];
    }

    private static function saleLine(DbConnection $db,int $club,string $channel,int $event,int $product,int $player,int $quantity,int $revenue,int $cost): void {
        $db->connection->query("INSERT INTO fanshop_sale_line VALUES ($club,'$channel',$event,$product,$player,$quantity,$revenue,$cost)");
    }

    public static function players(DbConnection $db,int $club): array {
        $now = getNowAsTimestamp();
        $historyJoin = ClubMuseumService::ready($db) ? "LEFT JOIN (
            SELECT player_id,COUNT(*) appearances,SUM(goals) goals,SUM(assists) assists
            FROM club_museum_player_matches WHERE club_id=$club GROUP BY player_id
        ) H ON H.player_id=P.id" : '';
        $historyFields = $historyJoin ? 'H.appearances,H.goals,H.assists' : '0 appearances,0 goals,0 assists';
        $rows = self::rows($db,"SELECT P.id,COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname))) name,
            P.picture,COALESCE(NULLIF(P.age,0),TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE()),0) AS age,
            P.st_spiele,P.st_tore,P.st_assists,P.note_schnitt,P.last_team_change_date,$historyFields,
            COALESCE((SELECT MAX(A.popularity_bonus) FROM fanshop_player_presentations A
                WHERE A.club_id=$club AND A.player_id=P.id AND A.is_active=1 AND A.ends_at>$now),0) presentation
            FROM spieler P $historyJoin WHERE P.verein_id=$club AND P.status='1' AND P.team_type='first'");
        $fanActionBonuses=FanCenterService::playerBonus($db,$club);
        foreach ($rows as &$player) {
            $years = $player['last_team_change_date'] ? max(0,($now-$player['last_team_change_date'])/31536000) : 0;
            // Museum records can already include the current season.
            $matches = max($player['st_spiele'], (int)$player['appearances']);
            $goals = max($player['st_tore'], (int)$player['goals']);
            $assists = max($player['st_assists'], (int)$player['assists']);
            $factors = [
                'Grundwert' => 25,
                'Erfahrung (nach Alter geschätzt)' => min(18,max(0,$player['age']-16)),
                'Spieleinsätze' => (int)round(min(22,2.4*sqrt(max(0,$matches)))),
                'Tore und Vorlagen' => (int)round(min(22,3*sqrt(max(0,$goals+0.7*$assists)))),
                'Vereinszugehörigkeit' => (int)round(min(16,$years*4)),
                'Form' => $player['note_schnitt']>0 ? (int)round(max(0,min(14,(6-$player['note_schnitt'])*3.5))) : 0,
                'Spielerpräsentation' => (int)$player['presentation'],
                'Autogrammstunde' => (int)($fanActionBonuses[$player['id']]??0),
            ];
            $player['popularity_factors'] = array_filter($factors);
            $player['popularity'] = max(1,min(100,array_sum($factors)));
            $player['newcomer'] = $player['last_team_change_date']>0 && $player['last_team_change_date']<=$now && $player['last_team_change_date']>$now-45*86400;
        }
        unset($player);
        usort($rows,static fn($a,$b)=>$b['popularity']<=>$a['popularity'] ?: $a['id']<=>$b['id']);
        return $rows;
    }

    public static function staffReview(DbConnection $db,int $club,int $staff,array $policy,array $products): void {
        $review=array_keys(array_filter($policy['modes'],static fn($mode)=>$mode==='review'));
        if (!$review || !StaffCenterService::installed($db)) return;
        $date=getNowAsTimestamp();
        $week=date('o-W',$date);
        $key='fanshop/review/'.$week;
        $stmt=$db->connection->prepare('SELECT id FROM staff_center_log WHERE team_id=? AND event_key=?');
        $stmt->execute([$club,$key]);
        $existing=$stmt->get_result()->fetch_row();
        $stmt->close();
        if ($existing) return;
        $actions=[];
        if (array_intersect($review,['planning','restock','clearance','assortment'])) {
            $low=FanshopDataService::getLowStockProducts($db,$club,$products,5);
            $actions[]=$low?'Nachproduktion prüfen: '.implode(', ',array_column(array_slice($low,0,4),'name')):'Aktuell keine Artikel mit sehr niedrigem Bestand';
        }
        if (array_intersect($review,['collections','editions'])) {
            $campaigns=self::campaigns($db,$club);
            foreach (['collections'=>'collection','editions'=>'edition'] as $task=>$kind) {
                if (!in_array($task,$review,true)) continue;
                $available=array_column(array_filter($campaigns[$kind],static fn($item)=>$item['available']),'name');
                if ($available) $actions[]=self::TASKS[$task].' zur Freigabe: '.implode(', ',array_slice($available,0,3));
            }
        }
        if (in_array('presentations',$review,true)) {
            $new=array_column(array_filter(self::players($db,$club),static fn($player)=>$player['newcomer']),'name');
            if ($new) $actions[]='Präsentation prüfen: '.implode(', ',array_slice($new,0,3));
        }
        if (in_array('prices',$review,true)) $actions[]='Preise und erwarteten Absatz im Sortiment prüfen';
        if (!$actions) return;
        $stmt=$db->connection->prepare("INSERT IGNORE INTO staff_center_log(team_id,staff_id,event,detail,event_at,event_key)
            VALUES (?,?,'Empfehlung',?,?,?)");
        $stmt->execute([$club,$staff,mb_substr(implode(' · ',$actions),0,500),$date,$key]);
        $stmt->close();
    }

    public static function policy(DbConnection $db,int $club): array {
        $defaults=array_fill_keys(array_keys(self::TASKS),'self');
        $row=self::rows($db,"SELECT season_budget,modes FROM fanshop_club_policy WHERE club_id=$club")[0]??[];
        return ['budget'=>(int)($row['season_budget']??0),'modes'=>array_replace($defaults,json_decode($row['modes']??'{}',true)?:[])];
    }

    public static function updatePolicy(WebSoccer $env,DbConnection $db,int $club,array $input): void {
        $manager=StaffsDataService::getActiveFanshopManager($env,$db,$club);
        if (!$manager) throw new BusinessRuleException('Besetze zuerst die Stelle des Fanshop-Managers.');
        $modes=[];
        foreach (self::TASKS as $key=>$label) {
            $value=$input['modes'][$key]??'self';
            $allowed=in_array($key,['restock','prices','collections','editions','presentations'],true)?['self','review','auto']:['self','review'];
            $modes[$key]=in_array($value,$allowed,true)?$value:'self';
        }
        $budget=max(0,min(100000000,(int)($input['season_budget']??0)));
        $stmt=$db->connection->prepare('INSERT INTO fanshop_club_policy VALUES (?,?,?) ON DUPLICATE KEY UPDATE season_budget=?,modes=?');
        $json=json_encode($modes,JSON_THROW_ON_ERROR);
        $stmt->execute([$club,$budget,$json,$budget,$json]);
        $stmt->close();
        ClubShopApprovals::saveLimits($db,$club,$input);
        $input['is_active']=1;
        FanshopDataService::saveAutomationSettings($db,$club,$input);
    }

    public static function metrics(DbConnection $db,int $club,int $season,array $filters=[]): array {
        $where="E.club_id=$club";
        if ($season) $where.=" AND E.season_id=$season";
        foreach (['product'=>'L.product_id','player'=>'L.player_id','category'=>'P.category_id'] as $key=>$column) {
            $id=(int)($filters[$key]??0);
            if ($id>0) $where.=" AND $column=$id";
        }
        $channel=$filters['channel']??'';
        if (isset(self::CHANNELS[$channel])) $where.=" AND E.channel='$channel'";
        $joined="FROM fanshop_sale_line L JOIN fanshop_sale_event E USING(club_id,channel,event_id)
            LEFT JOIN fanshop_products P ON P.id=L.product_id WHERE $where";
        $aggregation="SUM(L.revenue) revenue,SUM(L.quantity) quantity,SUM(L.cost_cents)/100 cost";
        $totals=self::rows($db,"SELECT $aggregation $joined")[0];
        $cash=self::rows($db,"SELECT COALESCE(SUM(CASE WHEN betrag<0 THEN -betrag ELSE 0 END),0) expenses,
            COALESCE(SUM(CASE WHEN betrag<0 AND finance_reference_type IN ('collection','edition','presentation','auto_collection','auto_edition','auto_presentation') THEN -betrag ELSE 0 END),0) marketing,
            COALESCE(SUM(CASE WHEN betrag<0 AND finance_reference_type='logistics' THEN -betrag ELSE 0 END),0) logistics
            FROM konto WHERE verein_id=$club AND finance_source_system='fanshop' AND finance_season_id=$season")[0];
        $cash['staff']=(int)(self::rows($db,"SELECT COALESCE(SUM(-K.betrag),0) wages FROM konto K JOIN staff_member M ON M.id=K.finance_reference_id
            WHERE K.verein_id=$club AND K.finance_season_id=$season AND K.finance_source_system='staff'
            AND K.finance_reference_type='staff_salary' AND M.position='fanshop_manager'")[0]['wages']??0);
        $stock=self::rows($db,"SELECT COALESCE(SUM(quantity),0) quantity,COALESCE(SUM(value_cents),0)/100 value
            FROM fanshop_inventory WHERE verein_id=$club")[0];
        return [
            'totals'=>$totals,'cash'=>$cash,'stock'=>$stock,
            'products'=>self::rows($db,"SELECT L.product_id id,COALESCE(P.name,CONCAT('Artikel ',L.product_id)) name,$aggregation $joined
                GROUP BY L.product_id,P.name ORDER BY quantity DESC,L.product_id"),
            'players'=>array_column(self::rows($db,"SELECT L.player_id id,$aggregation $joined AND L.player_id>0 GROUP BY L.player_id ORDER BY quantity DESC"),'quantity','id'),
            'channels'=>self::rows($db,"SELECT E.channel,$aggregation $joined GROUP BY E.channel ORDER BY revenue DESC"),
            'months'=>self::rows($db,"SELECT DATE_FORMAT(FROM_UNIXTIME(E.booked_at),'%Y-%m') label,$aggregation $joined GROUP BY label ORDER BY label"),
            'seasons'=>self::rows($db,"SELECT E.season_id,COALESCE(S.name,'Ohne Saison') name,$aggregation
                FROM fanshop_sale_line L JOIN fanshop_sale_event E USING(club_id,channel,event_id)
                LEFT JOIN saison S ON S.id=E.season_id WHERE E.club_id=$club
                GROUP BY E.season_id,S.name ORDER BY E.season_id DESC"),
        ];
    }

    public static function records(DbConnection $db,int $club): array {
        $sales=self::rows($db,"SELECT P.id,P.name,SUM(L.quantity) quantity FROM fanshop_sale_line L
            JOIN fanshop_products P ON P.id=L.product_id WHERE L.club_id=$club GROUP BY P.id,P.name ORDER BY quantity DESC,P.id LIMIT 1");
        $players=self::rows($db,"SELECT P.id,COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname))) name,P.picture,
            SUM(L.quantity) quantity FROM fanshop_sale_line L JOIN spieler P ON P.id=L.player_id WHERE L.club_id=$club AND L.player_id>0
            GROUP BY P.id,P.kunstname,P.vorname,P.nachname,P.picture ORDER BY quantity DESC,P.id LIMIT 1");
        $seasons=self::rows($db,"SELECT S.name,SUM(L.revenue) revenue FROM fanshop_sale_line L JOIN fanshop_sale_event E USING(club_id,channel,event_id)
            JOIN saison S ON S.id=E.season_id WHERE E.club_id=$club GROUP BY S.id,S.name ORDER BY revenue DESC,S.id LIMIT 1");
        return ['product'=>$sales[0]??null,'player'=>$players[0]??null,'season'=>$seasons[0]??null];
    }

    public static function lastMatch(DbConnection $db,int $club,int $season): array {
        $fixture=self::rows($db,"SELECT M.id,M.spieltag,M.spieltyp,M.pokalname,M.home_tore,M.gast_tore,M.zuschauer,G.name opponent,G.bild crest
            FROM spiel M JOIN verein G ON G.id=M.gast_verein WHERE M.home_verein=$club AND M.saison_id=$season AND M.berechnet='1'
            AND M.spieltyp IN ('Ligaspiel','Pokalspiel') ORDER BY M.datum DESC,M.id DESC LIMIT 1");
        if (!$fixture) return [];
        $match=$fixture[0];
        $id=(int)$match['id'];
        $rows=self::rows($db,"SELECT P.name,SUM(L.quantity) units,SUM(L.revenue) revenue,SUM(L.cost_cents)/100 cost
            FROM fanshop_sale_line L LEFT JOIN fanshop_products P ON P.id=L.product_id
            WHERE L.club_id=$club AND L.channel='match' AND L.event_id=$id GROUP BY L.product_id,P.name ORDER BY units DESC");
        return $match+['units'=>array_sum(array_column($rows,'units')),'revenue'=>array_sum(array_column($rows,'revenue')),
            'cost'=>array_sum(array_column($rows,'cost')),'top'=>$rows[0]['name']??''];
    }

    private static function campaignCost(DbConnection $db,int $club,float $base): int {
        $level=FanshopDataService::getClubFanshopLevel($db,$club);
        $fans=(int)(self::rows($db,"SELECT COALESCE(U.fanbeliebtheit,50) fans FROM verein V LEFT JOIN user U ON U.id=V.user_id WHERE V.id=$club")[0]['fans']??50);
        return (int)round($base*min(1.05,.12+$level*.032+$fans*.003));
    }

    public static function campaigns(DbConnection $db,int $club): array {
        $level=FanshopDataService::getClubFanshopLevel($db,$club);
        $season=self::activeSeason($db,$club);
        $now=getNowAsTimestamp();
        $result=[];
        foreach (['collection'=>'fanshop_collections','edition'=>'fanshop_special_editions'] as $kind=>$table) {
            $result[$kind]=[];
            foreach (self::rows($db,"SELECT * FROM $table WHERE is_active=1 ORDER BY unlock_fanshop_level,id") as $row) {
                $event=$kind==='edition' ? self::qualifyingEvent($db,$club,(int)$row['id'],$row['name'])
                    : self::collectionEvent($db,$club,$season,$row['name'],$now);
                $id=(int)$row['id'];
                $used=$event && self::rows($db,"SELECT 1 FROM fanshop_marketing_event WHERE club_id=$club AND kind='$kind' AND subject_id=$id AND event_id=$event");
                $row['event']=$event;
                $flag=$kind==='collection'?'fanshop_collections_enabled':'fanshop_editions_enabled';
                $row['available']=FanshopDataService::cfg($flag,'1') && $event && !$used && $level>=(int)$row['unlock_fanshop_level'] && (float)$row['cost']>0;
                $row['used']=(bool)$used;
                $row['quote']=self::campaignCost($db,$club,(float)$row['cost']);
                $result[$kind][]=$row;
            }
        }
        $result['active']=FanshopDataService::getCollectionState($db,$club);
        return $result;
    }

    private static function collectionEvent(DbConnection $db,int $club,int $season,string $name,int $now): int {
        if (!$season || !ClubManagementService::ready($db)) return $season;
        if ($name==='Weihnachtsaktion') return date('m',$now)==='12' && (int)date('j',$now)<=25?$season:0;
        if ($name==='Derby-Aktion') return self::qualifyingEvent($db,$club,0,'Derby-Shirt');
        if ($name==='Vereinsjubiläum') {
            $edition=(int)(self::rows($db,"SELECT id FROM fanshop_special_editions WHERE name='Jubiläumsedition' LIMIT 1")[0]['id']??0);
            return self::qualifyingEvent($db,$club,$edition,'Jubiläumsedition');
        }
        if ($name==='Saisoneröffnung' || $name==='Saisonabschluss') {
            $startEnd=ClubManagementService::query($db,"SELECT MIN(datum) first_at,MAX(datum) last_at FROM spiel
                WHERE saison_id=? AND spieltyp='Ligaspiel' AND (home_verein=? OR gast_verein=?)",[$season,$club,$club])[0];
            $date=(int)$startEnd[$name==='Saisoneröffnung'?'first_at':'last_at'];
            return $date && abs($date-$now)<=7*86400?$season:0;
        }
        return $season;
    }

    private static function qualifyingEvent(DbConnection $db,int $club,int $edition,string $name): int {
        $now=getNowAsTimestamp();
        $recent=$now-45*86400;
        if ($name==='Ausrüster-Sonderedition') {
            return !empty(ClubShopSales::outfitter($db,$club)['exclusive_edition'])?self::activeSeason($db,$club):0;
        }
        if ($name==='Derby-Shirt') {
            $end=$now+14*86400;
            foreach (self::rows($db,"SELECT id,gast_verein FROM spiel WHERE home_verein=$club AND spieltyp='Ligaspiel'
                AND berechnet='0' AND datum BETWEEN $now AND $end ORDER BY datum") as $fixture) {
                if (ClubRelationsService::isAcceptedDerbyBetween($db,$club,(int)$fixture['gast_verein'])) return (int)$fixture['id'];
            }
        }
        if ($name==='Meistershirt') {
            $id=(int)(self::rows($db,"SELECT S.id FROM saison S JOIN spiel M ON M.saison_id=S.id AND M.spieltyp='Ligaspiel'
                WHERE S.beendet='1' AND S.platz_1_id=$club GROUP BY S.id
                HAVING MAX(M.datum) BETWEEN $recent AND $now ORDER BY S.id DESC LIMIT 1")[0]['id']??0);
            if ($id) return $id;
        }
        if ($name==='Abschiedsedition') {
            $id=(int)(self::rows($db,"SELECT id FROM transfer WHERE seller_club_id=$club AND buyer_club_id<>$club
                AND datum BETWEEN $recent AND $now ORDER BY datum DESC,id DESC LIMIT 1")[0]['id']??0);
            if ($id) return $id;
        }
        $type=match($name) {
            'Meistershirt'=>"event_key LIKE 'league:%' AND type='trophy'",
            'Pokalsieger-Shirt'=>"event_key LIKE 'cup:%' AND type='trophy' AND competition_id NOT LIKE '%league%'",
            'Europapokal-Shirt'=>"event_key LIKE 'cup:%' AND type='trophy' AND (title LIKE '%League%' OR title LIKE '%Europa%')",
            'Vereinslegende'=>"type='legend'",
            'Aufstiegsshirt'=>"type='milestone' AND (title LIKE '%Aufstieg%' OR subtype='promotion')",
            'Stadioneröffnung'=>"type='milestone' AND subtype='stadium_opening'",
            'Abschiedsedition'=>"type='milestone' AND subtype='player_farewell'",
            'Jubiläumsedition'=>"type='milestone' AND subtype='anniversary'",
            default=>null,
        };
        if ($type && self::rows($db,"SHOW TABLES LIKE 'club_museum_exhibits'")) {
            $id=(int)(self::rows($db,"SELECT id FROM club_museum_exhibits WHERE club_id=$club AND ($type)
                AND event_date BETWEEN $recent AND $now ORDER BY event_date DESC,id DESC LIMIT 1")[0]['id']??0);
            if ($id) return $id;
        }
        return -(int)(self::rows($db,"SELECT id FROM fanshop_verified_event WHERE club_id=$club AND edition_id=$edition
            AND occurred_at BETWEEN $recent AND $now ORDER BY occurred_at DESC,id DESC LIMIT 1")[0]['id']??0);
    }

    public static function market(WebSoccer $env,DbConnection $db,int $club,string $kind,array $input,int $budget=0): void {
        $db->connection->begin_transaction();
        try {
            CampusCenterService::lockClub($db,$club);
            if ($kind==='settings') {
                self::updatePolicy($env,$db,$club,$input);
            } elseif ($kind==='presentation') {
                self::presentation($env,$db,$club,(int)($input['player_id']??0),$budget);
            } elseif ($kind==='assortment') {
                $id=(int)($input['product_id']??0);
                $eligible=FanshopDataService::getActiveProducts($db,FanshopDataService::getClubFanshopLevel($db,$club),$club,true);
                if (!in_array($id,array_map('intval',array_column($eligible,'id')),true)) throw new BusinessRuleException('Dieser Artikel ist noch nicht freigeschaltet.');
                FanshopDataService::ensureClubRows($env,$db,$club,$eligible);
                $db->queryUpdate(['is_active'=>(int)!empty($input['listed'])],'club_fanshop_products','club_id=%d AND product_id=%d',[$club,$id]);
            } elseif ($kind==='clearance') {
                $id=(int)($input['product_id']??0);
                $pct=max(5,min(35,(int)($input['discount']??0)));
                if (ClubManagementService::ready($db)) {
                    ClubShopSales::snapshotPriorStock($db,$club,self::activeSeason($db,$club));
                    $prior=ClubShopSales::priorStock($db,$club);
                    if (isset($prior[$id])) {
                        $discount=max(0,min(80,(int)($input['discount']??0)));
                        ClubManagementService::query($db,'UPDATE club_shop_prior_stock SET discount=? WHERE club_id=? AND product_id=?',[$discount,$club,$id]);
                        $db->connection->commit();
                        return;
                    }
                }
                foreach (FanshopDataService::getActiveProducts($db,FanshopDataService::getClubFanshopLevel($db,$club),$club,true) as $product) {
                    if ((int)$product['id']!==$id) continue;
                    $price=(int)round($product['default_price']*(1-$pct/100));
                    FanshopDataService::saveClubPrices($db,$club,[$id=>$price]);
                    break;
                }
            } elseif (in_array($kind,['collection','edition'],true)) {
                self::activateCampaign($env,$db,$club,$kind,(int)($input['template_id']??0),(int)($input['category_id']??0),$budget);
            } else {
                throw new BusinessRuleException('Unbekannte Fanshop-Aktion.');
            }
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    private static function activateCampaign(WebSoccer $env,DbConnection $db,int $club,string $kind,int $templateId,int $category,int $budget): void {
        $flag=$kind==='collection'?'fanshop_collections_enabled':'fanshop_editions_enabled';
        if (!FanshopDataService::cfg($flag,'1')) throw new BusinessRuleException('Kampagnen dieser Art sind deaktiviert.');
        $row=array_column(self::campaigns($db,$club)[$kind],null,'id')[$templateId]??null;
        if (!$row || !$row['available']) throw new BusinessRuleException('Diese Kampagne ist derzeit nicht verfügbar oder bereits verwendet.');
        $event=(int)$row['event'];
        $now=getNowAsTimestamp();
        $snapshot=['club_id'=>$club,'name'=>$row['name'],'cost'=>$row['quote'],'starts_at'=>$now,
            'ends_at'=>$now+max(1,(int)$row['duration_days']?:90)*86400,'created_at'=>$now,'is_active'=>1];
        if ($kind==='collection') {
            if ($row['popularity_reset']) {
                $categories=array_map('intval',array_column(FanshopDataService::getActiveProducts($db,FanshopDataService::getClubFanshopLevel($db,$club)),'category_id'));
                if (!in_array($category,$categories,true)) throw new BusinessRuleException('Wähle eine verfügbare Produktgruppe aus.');
                $db->connection->query("UPDATE club_fanshop_products C JOIN fanshop_products P ON P.id=C.product_id
                    SET C.popularity=P.base_popularity,C.popularity_since=$now WHERE C.club_id=$club AND P.category_id=$category");
            }
            $db->queryInsert($snapshot+['collection_id'=>$templateId,'sales_bonus_percent'=>$row['sales_bonus_percent'],
                'popularity_reset'=>$row['popularity_reset']],'club_fanshop_collections');
        } else {
            $db->queryInsert($snapshot+['special_edition_id'=>$templateId,'product_name'=>$row['product_name'],
                'demand_bonus_percent'=>$row['demand_bonus_percent']],'club_fanshop_special_editions');
        }
        $id=(int)$db->getLastInsertedId();
        $db->connection->query("INSERT INTO fanshop_marketing_event VALUES ($club,'$kind',$templateId,$event)");
        self::charge($env,$db,$club,$row['quote'],'fanshop_'.$kind.'_subject',$kind,$id,$budget);
    }

    public static function presentationTemplate(DbConnection $db,int $club,int $level): ?array {
        if (!FanshopDataService::cfg('fanshop_presentations_enabled','1')) return null;
        $row=self::rows($db,"SELECT * FROM fanshop_player_presentation_templates WHERE is_active=1 AND unlock_fanshop_level<=$level
            ORDER BY unlock_fanshop_level,cost LIMIT 1")[0]??null;
        if ($row) $row['quote']=self::campaignCost($db,$club,(float)$row['cost']);
        return $row;
    }

    private static function presentation(WebSoccer $env,DbConnection $db,int $club,int $id,int $budget): void {
        if (!FanshopDataService::cfg('fanshop_presentations_enabled','1')) throw new BusinessRuleException('Spielerpräsentationen sind deaktiviert.');
        $player=array_column(self::players($db,$club),null,'id')[$id]??null;
        if (!$player || !$player['newcomer']) throw new BusinessRuleException('Spielerpräsentationen sind für aktuelle Neuzugänge verfügbar.');
        $level=FanshopDataService::getClubFanshopLevel($db,$club);
        $template=self::presentationTemplate($db,$club,$level);
        $event=(int)$player['last_team_change_date'];
        if (!$template || self::rows($db,"SELECT 1 FROM fanshop_marketing_event WHERE club_id=$club AND kind='presentation' AND subject_id=$id AND event_id=$event")
            || self::rows($db,"SELECT 1 FROM fanshop_player_presentations WHERE club_id=$club AND player_id=$id AND starts_at>=$event LIMIT 1")) {
            throw new BusinessRuleException('Dieser Neuzugang wurde bereits präsentiert oder die Gebäudestufe reicht noch nicht aus.');
        }
        $now=getNowAsTimestamp();
        $cost=(int)$template['quote'];
        $db->queryInsert(['club_id'=>$club,'player_id'=>$id,'player_name'=>$player['name'],'cost'=>$cost,
            'popularity_bonus'=>min(10,(float)$template['popularity_bonus']),'jersey_sales_bonus_percent'=>min(15,(float)$template['jersey_sales_bonus_percent']),
            'starts_at'=>$now,'ends_at'=>$now+min(30,max(1,(int)$template['duration_days']))*86400,'created_at'=>$now,'is_active'=>1],
            'fanshop_player_presentations');
        $promotion=(int)$db->getLastInsertedId();
        $db->connection->query("INSERT INTO fanshop_marketing_event VALUES ($club,'presentation',$id,$event)");
        self::charge($env,$db,$club,$cost,'fanshop_player_presentation_subject','presentation',$promotion,$budget);
    }

    public static function runMarketing(WebSoccer $env,DbConnection $db,int $club,array $policy,array $products,int $threshold): void {
        $budget=$policy['budget'];
        if (!$budget) return;
        $modes=$policy['modes'];
        $choices=[];
        if ($modes['collections']==='auto' || $modes['editions']==='auto') {
            $campaigns=self::campaigns($db,$club);
            if ($modes['collections']==='auto') {
                $categories=[];
                foreach ($products as $product) $categories[$product['category_id']][]=(int)$product['popularity'];
                $averages=array_map(static fn($values)=>array_sum($values)/count($values),$categories);
                asort($averages);
                $category=array_key_first($averages);
                if ($category && $averages[$category]<$threshold) foreach ($campaigns['collection'] as $item) {
                    if ($item['available'] && $item['popularity_reset']) {
                        $choices[]=['collection',['template_id'=>$item['id'],'category_id'=>$category]];
                        break;
                    }
                }
            }
            if ($modes['editions']==='auto') foreach ($campaigns['edition'] as $item) {
                if ($item['available']) {
                    $choices[]=['edition',['template_id'=>$item['id']]];
                    break;
                }
            }
        }
        if ($modes['presentations']==='auto') foreach (self::players($db,$club) as $player) {
            if ($player['newcomer']) $choices[]=['presentation',['player_id'=>$player['id']]];
        }
        foreach ($choices as [$kind,$input]) {
            try {
                self::market($env,$db,$club,$kind,$input,$budget);
                return;
            } catch (BusinessRuleException $error) {
                continue;
            }
        }
    }

    public static function recurringSales(WebSoccer $env,DbConnection $db): void {
        if (!self::ready($db) || !FanshopDataService::cfg('fanshop_enabled','1')) return;
        $channels = ['store'=>[5,'fanshop_store_enabled',.035],'online'=>[10,'fanshop_online_enabled',.05],
            'intl'=>[ClubShopSales::INTERNATIONAL_LEVEL,'fanshop_online_enabled',.09]];
        $now=getNowAsTimestamp();
        $day=intdiv($now,86400);
        $clubs=self::rows($db,"SELECT DISTINCT V.id,COALESCE(U.fanbeliebtheit,50) fans FROM verein V
            JOIN fanshop_inventory I ON I.verein_id=V.id AND I.quantity>0 LEFT JOIN user U ON U.id=V.user_id
            WHERE V.status=1 AND V.nationalteam='0' AND V.is_reserve=0");
        foreach ($clubs as $row) {
            $club=(int)$row['id'];
            $level=FanshopDataService::getClubFanshopLevel($db,$club);
            if ($level<5) continue;
            $season=self::activeSeason($db,$club);
            if (!$season) continue;
            $db->connection->begin_transaction();
            try {
                CampusCenterService::lockClub($db,$club);
                $facility=CampusCenterEffects::operatingCards($db,$club)['fanshop']??[];
                if (!$facility || $facility['operating']) {
                    $capacity=(int)(self::rows($db,"SELECT COALESCE(p_steh,0)+COALESCE(p_sitz,0)+COALESCE(p_haupt_sitz,0)+COALESCE(p_haupt_steh,0)+COALESCE(p_vip,0) seats FROM stadion S JOIN verein V ON V.stadion_id=S.id WHERE V.id=$club LIMIT 1")[0]['seats']??0);
                    $context=FanshopDataService::getCommercialDemandContext($env,$db,$club);
                    foreach ($channels as $channel=>[$tier,$setting,$weight]) {
                        if ($level<$tier || !FanshopDataService::cfg($setting,'1')) continue;
                        if ($channel==='intl') {
                            if (!ClubManagementService::ready($db) || !ClubShopSales::paySeason($env,$db,$club,$season)) continue;
                            $reach=(int)(ClubManagementService::query($db,'SELECT reach FROM fan_center_club WHERE club_id=?',[$club])[0]['reach']??0);
                            $weight*=.25+.75*$reach/100;
                        }
                        $demand=(int)round(max(80,min(1500, sqrt(max(1,$capacity))*4)) * $weight * (1+$row['fans']/100));
                        self::sale($env,$db,$club,$channel,$day,$season,$now,$demand,max(1,(int)round($demand*.8)),1,$context);
                    }
                }
                $db->connection->commit();
            } catch (Throwable $error) {
                $db->connection->rollback();
                error_log('Fanshop-Vertrieb für Verein '.$club.': '.$error->getMessage());
            }
        }
    }
}

