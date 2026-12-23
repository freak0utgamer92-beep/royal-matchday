<?php

final class CampusCenterEconomy {
    public static function fans(DbConnection $db,int $club): int {
        try {
            $rows=CampusCenterService::rows($db,"SELECT fans_total FROM club_fan_profile WHERE club_id=$club LIMIT 1");
            return max(0,(int)($rows[0]['fans_total'] ?? 0));
        } catch (mysqli_sql_exception $error) {
            if ((int)$error->getCode() === 1146) return 0;
            throw $error;
        }
    }

    public static function run(MatchCompletedEvent $event): void {
        $match = $event->match;
        if (!empty($match->homeTeam->isNationalTeam) || !empty($match->homeTeam->isYouthTeam)) return;
        self::settle($event->websoccer,$event->db,(int)$match->homeTeam->id,(int)$match->id,$event->withinSimulationTransaction);
    }

    public static function settle(WebSoccer $env,DbConnection $db,int $club,int $match,bool $inside=false): void {
        if ($club<1 || $match<1) return;
        if (CampusFacilityOperations::ready($db)) {
            self::settleFacilities($env,$db,$club,$match,$inside);
            return;
        }
        $fixture = CampusCenterService::rows($db,"SELECT M.saison_id,M.datum,M.zuschauer,M.neutral_venue,M.stadion_id,M.spieltyp,
            V.liga_id,V.stadion_id AS home_stadium,V.is_reserve,V.nationalteam
            FROM spiel M JOIN verein V ON V.id=M.home_verein WHERE M.id=$match AND V.id=$club")[0] ?? null;
        if (!$fixture || !$fixture['saison_id'] || (int)$fixture['is_reserve'] || (int)$fixture['nationalteam']
            || (int)$fixture['neutral_venue'] || ((int)$fixture['stadion_id'] && $fixture['stadion_id']!=$fixture['home_stadium'])
            || in_array($fixture['spieltyp'],['Freundschaft','Freundschaftsspiel','Jugendspiel'],true)) return;
        $season = SeasonCycleService::seasonForLeague($db,(int)$fixture['saison_id'],(int)$fixture['liga_id']);
        $when = min(getNowAsTimestamp(),(int)$fixture['datum'] ?: getNowAsTimestamp());
        $c = $db->connection;
        if ($inside) $c->query('SAVEPOINT campus_economy'); else $c->begin_transaction();
        try {
            CampusCenterService::lockClub($db,$club);
            $catalog=CampusCenterService::catalog($db,$club,$when);
            $fans=self::fans($db,$club);
            $audience=max(0,(int)$fixture['zuschauer']);
            $solar=min(0.20,(int)($catalog['cards']['solar']['current'] ?? 0)*0.02);
            foreach ($catalog['cards'] as $type=>$card) {
                $level=$card['current'];
                if (!$level) continue;
                $name=$card['label'];
                $metadata=['season_id'=>$season,'source_system'=>'campus','reference_type'=>'campus_building',
                    'reference_id'=>(int)$card['completed']['id']];
                // Older venues keep their defined match income. Campus commercial types use actual demand.
                $legacy=(int)$card['completed']['effect_income'];
                $matchIncome=match($type) {
                    'catering'=>(int)round(min($audience,3500*$level)*0.26*5),
                    'hotel'=>(int)round(min(25*$level,max(0,$audience)*0.0012)*70),
                    'fanshop','museum'=>0,
                    default=>max(0,$legacy),
                };
                $key=substr(hash('sha256',$type),0,12);
                if ($matchIncome>0) BankAccountDataService::bookCredit($env,$db,$club,$matchIncome,'stadiumenvironment_matchincome_subject',
                    $name,$metadata+['idempotency_key'=>"campus:match:$match:$club:$key"],true);
                if ($legacy<0 && !in_array($type,['catering','hotel','fanshop','museum'],true)) {
                    BankAccountDataService::bookDebit($env,$db,$club,-$legacy,'stadiumenvironment_costs_per_match_subject',
                        $name,$metadata+['idempotency_key'=>"campus:legacy:$match:$club:$key"],true);
                }
                if (!$card['upkeep'] && !in_array($type,['fanshop','museum'],true)) continue;
                $escaped=$c->real_escape_string($type);
                $c->query("INSERT IGNORE INTO campus_v3_charge (club_id,season_id,building_type) VALUES ($club,$season,'$escaped')");
                if ($c->affected_rows!==1) continue;
                $running=(int)round($card['upkeep']*(1-$solar));
                if ($running) BankAccountDataService::bookDebit($env,$db,$club,$running,'campus_v3_upkeep_subject',$name,
                    $metadata+['idempotency_key'=>"campus:upkeep:$season:$club:$key"],true);
                $revenue=match($type) {
                    'fanshop'=>(int)round(min(18000*$level,$fans)*min(0.31,0.12+$level*0.015)*35),
                    'museum'=>(int)round(min(4500*$level,$fans*0.09)*9),
                    default=>0,
                };
                if ($revenue) BankAccountDataService::bookCredit($env,$db,$club,$revenue,'stadiumenvironment_matchincome_subject',$name,
                    $metadata+['idempotency_key'=>"campus:season:$season:$club:$key"],true);
                $retail=$type==='fanshop' ? (int)round($revenue*0.55) : 0;
                if ($retail) BankAccountDataService::bookDebit($env,$db,$club,$retail,'campus_v3_upkeep_subject',$name,
                    $metadata+['idempotency_key'=>"campus:retail:$season:$club:$key"],true);
            }
            if ($inside) $c->query('RELEASE SAVEPOINT campus_economy'); else $c->commit();
        } catch (Throwable $error) {
            if ($inside) {
                $c->query('ROLLBACK TO SAVEPOINT campus_economy');
                $c->query('RELEASE SAVEPOINT campus_economy');
            } else $c->rollback();
            throw $error;
        }
    }

    private static function settleFacilities(WebSoccer $env,DbConnection $db,int $club,int $match,bool $inside): void {
        $fixture=CampusCenterService::rows($db,"SELECT M.saison_id,M.datum,M.zuschauer,M.pokalname,M.spieltyp,V.liga_id
            FROM spiel M JOIN verein V ON V.id=M.home_verein WHERE M.id=$match AND V.id=$club AND M.saison_id>0
            AND M.zuschauer IS NOT NULL AND COALESCE(V.is_reserve,0)=0 AND V.nationalteam='0' AND COALESCE(M.neutral_venue,0)=0
            AND (COALESCE(M.stadion_id,0)=0 OR M.stadion_id=V.stadion_id)
            AND M.spieltyp NOT IN ('Freundschaft','Freundschaftsspiel','Jugendspiel')")[0] ?? [];
        if (!$fixture) return;
        $when=min(getNowAsTimestamp(),(int)$fixture['datum'] ?: getNowAsTimestamp());
        $season=SeasonCycleService::seasonForLeague($db,(int)$fixture['saison_id'],(int)$fixture['liga_id']);
        $c=$db->connection;
        if ($inside) $c->query('SAVEPOINT campus_economy'); else $c->begin_transaction();
        try {
            CampusCenterService::lockClub($db,$club);
            $c->query("INSERT IGNORE INTO campus_facility_settled VALUES ($club,$match)");
            if ($c->affected_rows===1) {
                $catalog=CampusCenterService::catalog($db,$club,$when);
                self::postFacilities($env,$db,$club,$match,$season,$fixture,$catalog);
            }
            if ($inside) $c->query('RELEASE SAVEPOINT campus_economy'); else $c->commit();
        } catch (Throwable $error) {
            if ($inside) {
                $c->query('ROLLBACK TO SAVEPOINT campus_economy');
                $c->query('RELEASE SAVEPOINT campus_economy');
            } else $c->rollback();
            throw $error;
        }
    }

    private static function postFacilities(WebSoccer $env,DbConnection $db,int $club,int $match,int $season,array $fixture,array $catalog): void {
        $sale=DatabaseMigrationService::isMigrationApplied($db,'202611250002') ? TicketingService::settled($db,$match) : null;
        $pressure=CampusFacilityOperations::ticketPressure($sale);
        $links=CampusFacilityOperations::synergies($db);
        $cards=$catalog['cards'];
        $business=CampusFacilityOperations::matchEconomy($cards,$links,[
            'attendance'=>(int)$fixture['zuschauer'],'guest'=>(int)($sale['by_sector']['guest'] ?? 0),
            'fans'=>self::fans($db,$club),'price_pressure'=>$pressure,
            'international'=>TicketingService::context($fixture['spieltyp'],(string)$fixture['pokalname'])==='international',
            'parking_pools'=>$sale['passes']['parking_pools'] ?? [],
        ]);
        $prefs=CampusFacilityOperations::preferences($db,$club);
        $youth=isset($cards['boarding']) && $cards['boarding']['current'] ? CampusFacilityOperations::boardingCount($db,$club,$cards['boarding']) : 0;
        $usage=$db->connection->prepare('INSERT INTO campus_facility_usage VALUES(?,?,?,?,?,?)');
        $charge=$db->connection->prepare('INSERT IGNORE INTO campus_v3_charge VALUES(?,?,?)');
        foreach ($cards as $type=>$card) {
            if (!$card['current']) continue;
            $key=substr(hash('sha256',$type),0,12);
            $name=$card['label'];
            $meta=['season_id'=>$season,'source_system'=>'campus','reference_type'=>'campus_building',
                'reference_id'=>(int)$card['completed']['id']];
            $data=$type==='fanshop' ? null : ($business[$type] ?? null);
            if ($type==='boarding') {
                $capacity=CampusFacilityOperations::facilityCapacity($card);
                $data=['used'=>min($capacity,$youth),'capacity'=>$capacity,'revenue'=>0,'cost'=>0];
            }
            if (!$card['managed']) {
                $legacy=(int)$card['completed']['effect_income'];
                $data=['used'=>0,'capacity'=>0,'revenue'=>max(0,$legacy),'cost'=>max(0,-$legacy)];
            }
            if ($data) {
                if ($data['revenue']) BankAccountDataService::bookCredit($env,$db,$club,$data['revenue'],
                    'stadiumenvironment_matchincome_subject',$name,$meta+['idempotency_key'=>"campus:match:$match:$club:$key"],true);
                if ($data['cost']) BankAccountDataService::bookDebit($env,$db,$club,$data['cost'],
                    'stadiumenvironment_costs_per_match_subject',$name,$meta+['idempotency_key'=>"campus:variable:$match:$club:$key"],true);
                if ($data['capacity']) {
                    $usage->bind_param('iisiii',$club,$match,$type,$season,$data['used'],$data['capacity']);
                    $usage->execute();
                }
            }
            $charge->bind_param('iis',$club,$season,$type);
            $charge->execute();
            if ($charge->affected_rows===1) {
                $fixed=CampusFacilityOperations::operatingCost($cards,$links,$type,$youth);
                if ($fixed) BankAccountDataService::bookDebit($env,$db,$club,$fixed,'campus_v3_upkeep_subject',$name,
                    $meta+['idempotency_key'=>"campus:upkeep:$season:$club:$key"],true);
            }
            if ($card['maintenance'] && $card['active'] && empty($card['preferences']['closed']) && !empty($prefs['_club']['auto_maintenance'])) {
                CampusCenterProjects::autoMaintain($env,$db,$club,$season,$card,$catalog['points'],getNowAsTimestamp());
            }
        }
    }

    public static function report(DbConnection $db,string $scope): array {
        $retailSubjects=['fanshop_revenue_subject','fanshop_production_subject',
            BankAccountDataService::resolveStatementSubject('fanshop_revenue_subject'),
            BankAccountDataService::resolveStatementSubject('fanshop_production_subject')];
        $retail=implode(',',array_map(static fn($subject)=>"'".$db->connection->real_escape_string($subject)."'",$retailSubjects));
        $allowed="$retail,'stadiumenvironment_matchincome_subject','stadiumenvironment_costs_per_match_subject','building_construction_fee_subject','campus_construction_refund_subject','campus_v3_upkeep_subject','campus_v3_maintenance_subject'";
        $items=CampusCenterService::rows($db,"SELECT verwendung,absender,SUM(betrag) AS amount FROM konto
            WHERE ($scope) AND verwendung IN ($allowed) GROUP BY verwendung,absender");
        $income=$costs=$investment=0;
        $sources=$facilities=[];
        foreach ($items as $row) {
            $amount=(int)$row['amount'];
            if (in_array($row['verwendung'],['building_construction_fee_subject','campus_construction_refund_subject'],true)) $investment-=$amount;
            else {
                $name=in_array($row['verwendung'],$retailSubjects,true) ? 'Fanshop' : CampusCenterService::label($row['absender']);
                $facilities[$name]=($facilities[$name] ?? 0)+$amount;
                if ($amount<=0) {
                    $costs-=$amount;
                    continue;
                }
                $income+=$amount;
                $name=CampusCenterService::label($row['absender']);
                $sources[$name]=($sources[$name] ?? 0)+$amount;
            }
        }
        arsort($sources,SORT_NUMERIC);
        arsort($facilities,SORT_NUMERIC);
        return compact('income','costs','investment','sources','facilities')+['operating'=>$income-$costs,'total'=>$income-$costs-$investment];
    }
}

