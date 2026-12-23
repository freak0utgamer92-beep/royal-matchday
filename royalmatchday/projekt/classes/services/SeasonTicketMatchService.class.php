<?php

final class SeasonTicketMatchService {
    public static function context(DbConnection $db,int $club,array $fixture,array $input,?array $stored=null): array {
        $context=$input['factors']['context'];
        if (!SeasonTicketsService::ready($db) || !in_array($context,['league','cup','international'],true)) return [];
        $season=(int)$fixture['saison_id'];
        if (!$season && $context!=='league' && (int)($fixture['datum'] ?? 0)>0) {
            $date=(int)$fixture['datum'];
            $r=$db->querySelect('P.season_id','ticketing_season_pass P JOIN saison S ON S.id=P.season_id',
                "P.club_id=%d AND P.phase='closed' AND P.booked_at<=%d AND S.beendet='0'
                ORDER BY P.kickoff DESC,P.season_id DESC",[$club,$date],1);
            $season=(int)($r->fetch_assoc()['season_id'] ?? 0);
            $r->free();
        }
        if (!$season) return [];
        if ($context!=='league') {
            $league=(int)($input['home']['league_id'] ?? 0);
            if (!$league) {
                $r=$db->querySelect('liga_id','verein','id=%d',[$club],1);
                $league=(int)($r->fetch_assoc()['liga_id'] ?? 0);
                $r->free();
            }
            $season=SeasonCycleService::seasonForLeague($db,$season,$league);
        }
        $pass=$stored ?? SeasonTicketsService::read($db,$club,$season);
        if (($pass['phase'] ?? '')!=='closed' || empty($pass['sales']['current'])) return [];
        $same=empty($fixture['neutral_venue']) && (int)$pass['stadium_id']>0 &&
            (int)($input['home']['stadium_id'] ?? 0)===(int)$pass['stadium_id'];
        if ($context!=='league' && (!$same || empty($pass['options'][$context]))) return [];
        return ['season'=>$season,'groups'=>$pass['sales']['current'],'matches'=>(int)$pass['home_games'],
            'same'=>$same,'context'=>$context,'exchange'=>!empty($pass['options']['exchange']) &&
                SeasonTicketsService::config('exchange',1,0,1),
            'parking'=>(int)($pass['sales']['parking'] ?? 0),'parking_price'=>(int)($pass['options']['parking_price'] ?? 0),
            'parking_pools'=>$context==='league' && $same && !empty($pass['sales']['parking'])
                ? SeasonTicketsService::facilities($db,$club)['parking_pools'] : [],
            'seed'=>(int)($fixture['id'] ?? 0)];
    }

    public static function apply(array $input,array $quote,float $variation): array {
        $pass=$input['season_pass'] ?? [];
        if (!$pass) return $quote;
        $groups=$pass['groups'];
        $blocks=$quote['blocks'] ?? [];
        if (!$blocks) foreach ($quote['sectors'] as $key=>$sector) if ($sector['capacity']) {
            $blocks[$key]=['name'=>TicketingService::SECTORS[$key][1],'capacity'=>$sector['capacity'],
                'sold'=>$sector['sold'],'revenue'=>$sector['revenue'],'types'=>[$key=>$sector]];
        }
        $league=$pass['context']==='league';
        $stats=array_fill_keys(['contracts','present','prepaid_sold','day_sold','released','resold','exchange_gross','rebate','refund',
            'priority','parking','parking_present','parking_refund'],0);
        $stats['contracts']=array_sum(array_column($groups,'sold'));
        if ($stats['contracts']<1) return $quote;
        $occupied=$revenue=$day=[];
        $remaining=$groups;
        $baseAttendance=SeasonTicketsService::config('attendance',91,50,100)/100;
        $releaseRate=SeasonTicketsService::config('release',65)/100;
        $rebateRate=SeasonTicketsService::config('rebate',80)/100;
        $seed=(int)$pass['seed'];
        $homePriority=$league ? 0 : (int)floor($stats['contracts']*SeasonTicketsService::config('priority',42)/100);
        foreach ($blocks as $id=>&$block) {
            $block['sold']=$block['revenue']=0;
            foreach ($block['types'] as $pool=>&$type) {
                $sector=str_starts_with($pool,'guest_') ? 'guest' : $pool;
                $key=$id.':'.$pool;
                $group=$groups[$key] ?? [];
                $before=(int)$type['sold'];
                $capacity=(int)$type['capacity'];
                $price=(int)round($type['price']);
                $local=!str_starts_with($pool,'guest');
                $active=$league && $pass['same'] && $local;
                $reserved=$active ? min($capacity,(int)($group['sold'] ?? 0)) : 0;
                unset($remaining[$key]);
                if ($league) self::refund($group,$reserved,$pass,$stats);
                if (!$league && $local) {
                    $priority=min($before,$homePriority,(int)($group['sold'] ?? 0));
                    $homePriority-=$priority;
                    $stats['priority']+=$priority;
                }
                $sample=$seed ? (crc32($seed.'|'.$key)%1001)/1000-0.5 : 0.0;
                $pop=(float)($input['factors']['demand'] ?? 1);
                $attend=max(0.48,min(0.985,$baseAttendance+0.065*($pop-1)+($sample*0.10)+0.25*($variation-1)));
                $present=(int)round($reserved*$attend);
                $released=$pass['exchange'] ? (int)floor(($reserved-$present)*$releaseRate) : 0;
                $overlap=(int)round($present*(0.55+0.45*$before/max(1,$capacity)));
                $demand=max(0,$before-$overlap);
                $daySold=min($capacity-$reserved,$demand);
                $resold=min($released,max(0,$demand-$daySold));
                $points=$present+$daySold+$resold;
                $ordinary=$daySold*$price;
                $exchange=$resold*$price;
                $stats['prepaid_sold']+=$reserved;
                $stats['present']+=$present;
                $stats['day_sold']+=$daySold;
                $stats['released']+=$released;
                $stats['resold']+=$resold;
                $stats['exchange_gross']+=$exchange;
                $stats['rebate']+=(int)round($exchange*$rebateRate);
                $occupied[$sector]=($occupied[$sector] ?? 0)+$points;
                $revenue[$sector]=($revenue[$sector] ?? 0)+$ordinary;
                $day[$sector]=($day[$sector] ?? 0)+$daySold;
                $block['sold']+=$points;
                $block['revenue']+=$ordinary;
                $type=array_replace($type,['sold'=>$points,'day_sold'=>$daySold,'revenue'=>$ordinary,
                    'pass_reserved'=>$reserved,'pass_present'=>$present,'exchange_sold'=>$resold]);
            }
            unset($type);
        }
        unset($block);
        if ($league) {
            foreach ($remaining as $group) self::refund($group,0,$pass,$stats);
            $parking=min($pass['parking'],array_sum($pass['parking_pools']));
            $parkingPresent=min($parking,(int)round($parking*$stats['present']/max(1,$stats['contracts'])));
            $stats['parking']=$parking;
            $stats['parking_present']=$parkingPresent;
            $stats['parking_refund']=(int)round(($pass['parking']-$parking)*$pass['parking_price']/max(1,$pass['matches']));
            $stats['parking_pools']=[];
            foreach ($pass['parking_pools'] as $type=>$cap) {
                $reserved=min($cap,$parking);
                $present=min($reserved,$parkingPresent);
                $stats['parking_pools'][$type]=compact('reserved','present');
                $parking-=$reserved;
                $parkingPresent-=$present;
            }
        }
        $stats['with_seat']=$stats['prepaid_sold']+$stats['day_sold'];
        $stats['net']=$stats['exchange_gross']-$stats['rebate']-$stats['refund']-$stats['parking_refund'];
        $stats['season']=$pass['season'];
        foreach ($quote['sectors'] as $key=>&$sector) {
            $sector['sold']=$occupied[$key] ?? 0;
            $sector['day_sold']=$day[$key] ?? 0;
            $sector['revenue']=$revenue[$key] ?? 0;
        }
        unset($sector);
        $quote['by_sector']=array_column($quote['sectors'],'sold');
        $quote['by_sector']=array_combine(array_keys($quote['sectors']),$quote['by_sector']);
        $quote['audience']=array_sum($occupied);
        $quote['revenue']=array_sum($revenue);
        $quote['cash_revenue']=$quote['revenue']+$stats['net'];
        $quote['occupancy_pct']=$quote['capacity'] ? round(100*$quote['audience']/$quote['capacity'],1) : null;
        $quote['blocks']=$blocks;
        $quote['passes']=$stats;
        return $quote;
    }

    private static function refund(array $group,int $available,array $pass,array &$stats): void {
        $missing=(int)($group['sold'] ?? 0)-$available;
        if ($missing>0) $stats['refund']+=(int)round($missing*$group['price']/max(1,$pass['matches']));
    }

    public static function book(WebSoccer $env,DbConnection $db,int $club,int $match,array $stats): void {
        $lines=[
            ['exchange_gross',1,'seasontickets_exchange_subject','Dauerkartenbörse'],
            ['rebate',-1,'seasontickets_rebate_subject','Rückvergütung'],
            ['refund',-1,'seasontickets_refund_subject','Ersatz bei Kapazitätsausfall'],
            ['parking_refund',-1,'seasontickets_refund_subject','Ersatz für Parkplatz'],
        ];
        foreach ($lines as [$field,$sign,$subject,$label]) if ($stats[$field]) {
            SeasonTicketsService::book($env,$db,$club,(int)$stats['season'],$sign*$stats[$field],$subject,
                "pass:match:$match:$field",$match,$label);
        }
    }
}

