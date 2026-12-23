<?php

final class CampusCenterEffects {
    public static function bonus(DbConnection $db,int $club,string $effect): float {
        if ($club>0 && CampusFacilityOperations::ready($db)) {
            $mapped=['effect_training'=>'training','effect_youthscouting'=>'youth','effect_tickets'=>'ticket'];
            if (!isset($mapped[$effect])) return 0;
            $value=self::rated($db,$club,$mapped[$effect])*100;
            foreach (self::active($db,$club) as $type=>$row) {
                if (!isset($row['rule_cost'])) $value+=max(0,(int)$row[$effect]);
            }
            return min(['ticket'=>12,'training'=>5,'youth'=>8][$mapped[$effect]],$value);
        }
        $caps=['effect_training'=>['training',5],'effect_youthscouting'=>['youth',3],
            'effect_tickets'=>['ticket',8],'effect_injury'=>['injury',2]];
        if (!isset($caps[$effect]) || $club < 1) return 0;
        [$key,$default]=$caps[$effect];
        $limit=max(0,min(20,(int)getConfig('campus_v3_'.$key.'_cap',$default)));
        $sum=0;
        foreach (self::active($db,$club) as $building) $sum+=max(0,(int)$building[$effect]);
        return min($limit,$sum);
    }

    public static function active(DbConnection $db,int $club,?int $now=null): array {
        $now ??= getNowAsTimestamp();
        if (CampusFacilityOperations::ready($db)) {
            $active=[];
            foreach (self::operatingCards($db,$club,$now) as $type=>$card) {
                if ($card['operating']) $active[$type]=$card['completed'];
            }
            return $active;
        }
        $rows=CampusCenterService::rows($db,"SELECT B.*,T.construction_deadline,X.points AS stage_points FROM stadiumbuilding B
            JOIN buildings_of_team T ON T.building_id=B.id AND T.team_id=$club
            LEFT JOIN campus_v3_stage X ON X.building_id=B.id
            WHERE T.construction_deadline<=$now ORDER BY B.infra_level DESC,B.id DESC");
        $active=[];
        foreach ($rows as $building) $active[CampusCenterService::typeOf($db,$building)] ??= $building;
        return $active;
    }

    public static function operatingCards(DbConnection $db,int $club,?int $now=null): array {
        if ($club<1) return [];
        $now ??= getNowAsTimestamp();
        $rows=CampusCenterService::rows($db,"SELECT B.*,T.construction_deadline,X.points AS stage_points,R.title AS rule_title,
            R.cost AS rule_cost,R.days AS rule_days,R.capacity,R.demand,R.variable_cost,R.price,R.effects,
            X.upkeep AS stage_upkeep,COALESCE(C.active,1) AS active,G.last_service,P.settings
            FROM buildings_of_team T JOIN stadiumbuilding B ON B.id=T.building_id
            LEFT JOIN campus_v3_stage X ON X.building_id=B.id LEFT JOIN campus_facility_rule R ON R.building_id=B.id
            LEFT JOIN campus_v3_type C ON C.code=B.infra_area
            LEFT JOIN campus_v3_condition G ON G.type=B.infra_area AND G.club_id=T.team_id
            LEFT JOIN campus_facility_preferences P ON P.type=B.infra_area AND P.club_id=T.team_id
            WHERE T.team_id=$club AND T.construction_deadline<=$now ORDER BY B.infra_level DESC,B.id DESC");
        $cards=[];
        foreach ($rows as $row) {
            $type=CampusCenterService::typeOf($db,$row);
            if (isset($cards[$type])) continue;
            $prefs=json_decode($row['settings'] ?? '{}',true,512,JSON_THROW_ON_ERROR);
            $condition=CampusFacilityOperations::condition(max((int)$row['construction_deadline'],(int)$row['last_service']),$now);
            $managed=isset($row['rule_cost']);
            $cards[$type]=['current'=>max(1,(int)$row['infra_level']),'completed'=>$row,'condition'=>$condition,
                'operating'=>!$managed || ($row['active'] && empty($prefs['closed']) && $condition>=25),
                'managed'=>$managed,'preferences'=>$prefs];
        }
        return $cards;
    }

    public static function rated(DbConnection $db,int $club,string $effect,float $cap=1.0): float {
        if (!CampusFacilityOperations::ready($db) || $club<1) return 0.0;
        return min($cap,CampusFacilityOperations::effect(self::operatingCards($db,$club),$effect,CampusFacilityOperations::synergies($db)));
    }

    public static function audience(DbConnection $db,int $club,int $capacity): array {
        $cards=self::operatingCards($db,$club);
        $synergies=CampusFacilityOperations::synergies($db);
        $venue=CampusFacilityOperations::venue($db,$club);
        if (!isset($cards['stadium']) && $venue['id']) {
            $cards['stadium']=['operating'=>true,'managed'=>false,'current'=>5,'condition'=>100];
        }
        if ($venue['vip']) {
            $cards['vip']=['operating'=>true,'managed'=>false,'current'=>max(1,$venue['vip_level']),'condition'=>100]+($cards['vip'] ?? []);
        }
        $bonus=CampusFacilityOperations::effect($cards,'ticket',$synergies);
        foreach ($cards as $card) if (!$card['managed'] && $card['operating']) {
            $bonus+=max(0,(int)($card['completed']['effect_tickets'] ?? 0))/100;
        }
        $travel=0;
        foreach (['parking','garage','shuttle','bicycle','transit','bus'] as $type) {
            $card=$cards[$type] ?? [];
            if (empty($card['operating'])) continue;
            $travel+=CampusFacilityOperations::facilityCapacity($card)*($type==='bus' ? 42 : 2);
            if ($type==='transit') $travel+=1200*$card['current'];
        }
        $sanitary=!empty($cards['sanitary']['operating']) ? CampusFacilityOperations::facilityCapacity($cards['sanitary']) : 0;
        $penalty=$capacity>5000 ? 0.045*max(0,1-$travel/($capacity*0.35))
            +0.035*max(0,1-$sanitary/($capacity*0.65)) : 0.0;
        $premium=!empty($cards['catering']['operating']) && ($cards['catering']['preferences']['strategy'] ?? '')==='premium';
        return ['factor'=>max(-0.15,min(0.12,$bonus-$penalty)), 'premium'=>$premium,
            'vip'=>min(0.08,CampusFacilityOperations::effect($cards,'vip',$synergies)),
            'video_level'=>!empty($cards['videowall']['operating']) ? (int)round(CampusFacilityOperations::availability($cards['videowall']['condition'])*min(5,$cards['videowall']['current'])) : 0];
    }

    public static function licensing(DbConnection $db,int $club): array {
        $mapping=['media'=>['media'],'floodlight'=>['floodlight'],'security'=>['security'],
            'ambience'=>['ambience','sanitary','accessibility','family'],
            'parking'=>['parking','garage'],'transport'=>['transport','transit','shuttle','bus']];
        $cards=self::operatingCards($db,$club);
        $levels=array_fill_keys(array_keys($mapping),0);
        foreach ($mapping as $area=>$types) foreach ($types as $type) {
            if (empty($cards[$type]['operating'])) continue;
            $levels[$area]=max($levels[$area],$cards[$type]['current']);
        }
        return $levels;
    }

    public static function sponsorBonus(DbConnection $db,int $club): float {
        if (CampusFacilityOperations::ready($db)) return self::rated($db,$club,'sponsor',0.10);
        $active=self::active($db,$club);
        $level=0;
        foreach (['sponsor'=>1,'media'=>0.45,'hall'=>0.35,'museum'=>0.25] as $type=>$weight) {
            $level+=max(0,(int)($active[$type]['infra_level'] ?? 0))*$weight;
        }
        return min(0.08,$level*0.006);
    }

    public static function fanFactor(DbConnection $db,int $club): float {
        if (CampusFacilityOperations::ready($db)) return self::rated($db,$club,'fan',0.06);
        $active=self::active($db,$club);
        $level=(int)($active['fanpark']['infra_level'] ?? 0)+(int)($active['esports']['infra_level'] ?? 0)
            +0.5*(int)($active['museum']['infra_level'] ?? 0);
        return min(0.06,max(0,$level)*0.003);
    }

    public static function recordCompletion(DbConnection $db,int $club,int $building,int $when): void {
        $data=CampusCenterService::rows($db,"SELECT B.*,V.liga_id,COALESCE(O.cost,B.costs) AS paid
            FROM stadiumbuilding B JOIN verein V ON V.id=$club
            LEFT JOIN campus_v3_order O ON O.club_id=V.id AND O.building_id=B.id WHERE B.id=$building")[0] ?? null;
        if (!$data) return;
        $season=CampusCenterService::seasonAt($db,$club,(int)$data['liga_id'],$when);
        $code=CampusCenterService::typeOf($db,$data);
        $types=CampusCenterService::typeSettings($db);
        $totals=[];
        foreach ([$when-1,$when] as $at) {
            if (CampusFacilityOperations::ready($db)) {
                $totals[]=CampusCenterService::catalog($db,$club,$at)['points'];
                continue;
            }
            $points=0;
            foreach (self::active($db,$club,$at) as $type=>$facility) {
                if (in_array($type,CampusCenterService::STADIUM_TYPES,true) || ($types[$type]['category'] ?? '')==='stadium') continue;
                $points+=(int)($facility['stage_points'] ?? max(1,(int)$facility['infra_level'])*(int)($types[$type]['infrastructure'] ?? 25));
            }
            $totals[]=$points;
        }
        [$before,$after]=$totals;
        $level=CampusCenterService::level($after)['level'];
        CampusCenterService::record($db,$club,$season,$code,'completed',max(1,(int)$data['infra_level']),(int)$data['paid'],$when,$after);
        if ($level>CampusCenterService::level($before)['level']) {
            $seen=CampusCenterService::rows($db,"SELECT id FROM campus_v3_history WHERE club_id=$club AND event='level' AND happened=$when LIMIT 1");
            if (!$seen) CampusCenterService::record($db,$club,$season,'','level',$level,0,$when,$after);
        }
    }
}

