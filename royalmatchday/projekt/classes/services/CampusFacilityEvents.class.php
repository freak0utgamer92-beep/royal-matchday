<?php

final class CampusFacilityEvents {
    public const TYPES=['conference','events'];

    public static function schedule(DbConnection $db,int $club,array $input,int $now): void {
        $type=CampusCenterMedia::line($input['building_type'] ?? '',32,true);
        $raw=CampusCenterMedia::line($input['event_on'] ?? '',10,true);
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$raw);
        if (!$date || $date->format('Y-m-d')!==$raw || $date->getTimestamp()<strtotime('tomorrow',$now)
            || $date->getTimestamp()>strtotime('+90 days',$now)) {
            throw new RuntimeException('Der Veranstaltungstermin muss innerhalb der nächsten 90 Tage liegen.');
        }
        $cards=CampusCenterEffects::operatingCards($db,$club);
        if (!in_array($type,self::TYPES,true) || empty($cards[$type]['operating'])) {
            throw new RuntimeException('Diese Einrichtung steht für Veranstaltungen derzeit nicht zur Verfügung.');
        }
        $day=$date->getTimestamp();
        if (self::homeMatch($db,$club,$day,$date->modify('+1 day')->getTimestamp())) {
            throw new RuntimeException('An diesem Tag ist bereits ein Heimspiel angesetzt.');
        }
        $start=$date->modify('-6 days')->format('Y-m-d');
        $end=$date->modify('+6 days')->format('Y-m-d');
        $c=$db->connection;
        $existing=CampusCenterService::rows($db,"SELECT id FROM campus_facility_event WHERE club_id=$club
            AND status<>'cancelled' AND (event_on='$raw' OR (type='$type' AND event_on BETWEEN '$start' AND '$end'))");
        if ($existing) throw new RuntimeException('An diesem Tag oder in derselben Woche ist bereits eine Veranstaltung geplant.');
        $due=$date->setTime(18,0)->getTimestamp();
        $stmt=$c->prepare("INSERT INTO campus_facility_event (club_id,type,event_on,due_at) VALUES(?,?,?,?)
            ON DUPLICATE KEY UPDATE type=VALUES(type),due_at=VALUES(due_at),status='planned'");
        $stmt->bind_param('issi',$club,$type,$raw,$due);
        $stmt->execute();
    }

    public static function cancel(DbConnection $db,int $club,array $input,int $now): void {
        $id=CampusCenterMedia::integer($input['event_id'] ?? '',1,PHP_INT_MAX,'Veranstaltung');
        $db->connection->query("UPDATE campus_facility_event SET status='cancelled'
            WHERE club_id=$club AND id=$id AND status='planned' AND due_at>$now");
        if (!$db->connection->affected_rows) throw new RuntimeException('Diese Veranstaltung ist nicht mehr stornierbar.');
    }

    public static function run(WebSoccer $env,DbConnection $db,int $now): void {
        $c=$db->connection;
        $due=CampusCenterService::rows($db,"SELECT E.id,E.club_id FROM campus_facility_event E JOIN verein V ON V.id=E.club_id
            WHERE E.status='planned' AND E.due_at<=$now AND V.status=1 ORDER BY E.due_at,E.id LIMIT 100");
        foreach ($due as $item) {
            $club=(int)$item['club_id'];
            $id=(int)$item['id'];
            $c->begin_transaction();
            try {
                $team=CampusCenterService::lockClub($db,$club);
                $event=CampusCenterService::rows($db,"SELECT * FROM campus_facility_event WHERE id=$id AND status='planned' FOR UPDATE")[0] ?? [];
                if ($event) self::settle($env,$db,$club,$team,$event);
                $c->commit();
            } catch (Throwable $error) {
                $c->rollback();
                throw $error;
            }
        }
    }

    public static function projectedUse(array $facility,int $fans,float $attendance): array {
        $stage=CampusFacilityOperations::stage($facility['completed']);
        $demand=min($fans,$attendance*3)*$stage['demand']/10000;
        $used=(int)floor(min(CampusFacilityOperations::facilityCapacity($facility),$demand));
        $revenue=$used*$stage['price'];
        $costs=(int)round($revenue*$stage['variable']/10000);
        return compact('used','revenue','costs');
    }

    private static function settle(WebSoccer $env,DbConnection $db,int $club,array $team,array $event): void {
        $id=(int)$event['id'];
        $when=(int)$event['due_at'];
        $date=new DateTimeImmutable($event['event_on']);
        $catalog=CampusCenterService::catalog($db,$club,$when);
        $cards=$catalog['cards'];
        $type=$event['type'];
        $facility=$cards[$type] ?? [];
        $c=$db->connection;
        if (empty($facility['operating']) || self::homeMatch($db,$club,$date->getTimestamp(),$date->modify('+1 day')->getTimestamp())) {
            $c->query("UPDATE campus_facility_event SET status='cancelled' WHERE id=$id");
            return;
        }
        $history=CampusCenterService::rows($db,"SELECT zuschauer FROM spiel
            WHERE home_verein=$club AND berechnet='1' AND spieltyp='Ligaspiel' AND datum<$when AND zuschauer>0
            ORDER BY datum DESC,id DESC LIMIT 5");
        $attendance=$history ? array_sum(array_column($history,'zuschauer'))/count($history) : 0;
        ['used'=>$used,'revenue'=>$revenue,'costs'=>$costs]=self::projectedUse($facility,CampusCenterEconomy::fans($db,$club),$attendance);
        $season=CampusCenterService::seasonAt($db,$club,(int)$team['liga_id'],$when);
        $metadata=['season_id'=>$season,'source_system'=>'campus','reference_type'=>'campus_building','reference_id'=>(int)$facility['completed']['id']];
        if ($revenue) BankAccountDataService::bookCredit($env,$db,$club,$revenue,'stadiumenvironment_matchincome_subject',$facility['label'],
            $metadata+['idempotency_key'=>"campus:event:$id:income"],true);
        if ($costs) BankAccountDataService::bookDebit($env,$db,$club,$costs,'stadiumenvironment_costs_per_match_subject',$facility['label'],
            $metadata+['idempotency_key'=>"campus:event:$id:costs"],true);
        $hotelRooms=0;
        if ($used>0 && !empty($cards['hotel']['operating'])) {
            $hotel=CampusFacilityOperations::matchEconomy(['hotel'=>$cards['hotel'],$type=>$facility],CampusFacilityOperations::synergies($db),
                ['attendance'=>$used,'guest'=>(int)round($used*0.35),'fans'=>0,'price_pressure'=>1.0,'event'=>true])['hotel'] ?? [];
            if ($hotel) {
                $hotelRooms=$hotel['used'];
                $hotelMeta=array_replace($metadata,['reference_id'=>(int)$cards['hotel']['completed']['id']]);
                if ($hotel['revenue']) BankAccountDataService::bookCredit($env,$db,$club,$hotel['revenue'],
                    'stadiumenvironment_matchincome_subject',$cards['hotel']['label'],
                    $hotelMeta+['idempotency_key'=>"campus:event:$id:hotel-income"],true);
                if ($hotel['cost']) BankAccountDataService::bookDebit($env,$db,$club,$hotel['cost'],
                    'stadiumenvironment_costs_per_match_subject',$cards['hotel']['label'],
                    $hotelMeta+['idempotency_key'=>"campus:event:$id:hotel-costs"],true);
            }
        }
        if ($season) {
            $charge=$c->prepare('INSERT IGNORE INTO campus_v3_charge VALUES(?,?,?)');
            $links=CampusFacilityOperations::synergies($db);
            foreach ($hotelRooms ? [$type,'hotel'] : [$type] as $building) {
                $charge->bind_param('iis',$club,$season,$building);
                $charge->execute();
                if ($charge->affected_rows!==1) continue;
                $fixed=CampusFacilityOperations::operatingCost($cards,$links,$building);
                $key=substr(hash('sha256',$building),0,12);
                $meta=array_replace($metadata,['reference_id'=>(int)$cards[$building]['completed']['id']]);
                if ($fixed) BankAccountDataService::bookDebit($env,$db,$club,$fixed,'campus_v3_upkeep_subject',$cards[$building]['label'],
                    $meta+['idempotency_key'=>"campus:upkeep:$season:$club:$key"],true);
            }
        }
        $c->query("UPDATE campus_facility_event SET status='completed',used=$used,revenue=$revenue,costs=$costs,hotel_rooms=$hotelRooms WHERE id=$id");
    }

    private static function homeMatch(DbConnection $db,int $club,int $from,int $to): bool {
        return (bool)CampusCenterService::rows($db,"SELECT id FROM spiel WHERE home_verein=$club
            AND datum>=$from AND datum<$to AND COALESCE(neutral_venue,0)=0 LIMIT 1");
    }
}

