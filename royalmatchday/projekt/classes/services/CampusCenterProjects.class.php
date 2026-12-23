<?php

final class CampusCenterProjects {
    public static function change(WebSoccer $env,DbConnection $db,int $club,int $manager,string $operation,int $id): void {
        $db->connection->begin_transaction();
        $user = $env->getUser();
        $oldPremium = $user->premiumBalance;
        try {
            $team = CampusCenterService::lockClub($db,$club,$manager);
            $now = getNowAsTimestamp();
            $catalog = CampusCenterService::catalog($db,$club,$now);
            $season = CampusCenterService::seasonId($db,(int)$team['liga_id']);
            $definitions = array_column(CampusCenterService::definitions($db,$club),null,'id');
            $project = $definitions[$id] ?? null;
            if (!$project) throw new RuntimeException('Dieses Gebäude ist nicht verfügbar.');
            $type = self::findType($catalog,$definitions,$id);
            if ($operation === 'build') {
                self::order($env,$db,$club,$manager,$team,$season,$catalog,$definitions,$id,$now);
            } elseif ($operation === 'cancel') {
                self::cancel($env,$db,$club,$season,$type,$project,$now);
            } elseif ($operation === 'maintain') {
                self::maintain($env,$db,$club,$team,$season,$type,$project,$catalog,$now);
            } elseif ($operation === 'demolish') {
                self::demolish($env,$db,$club,$season,$type,$project,$catalog,$now);
            }
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            $user->premiumBalance = $oldPremium;
            throw $error;
        }
    }

    private static function findType(array $catalog,array $definitions,int $id): string {
        $checked = [];
        $row = $definitions[$id];
        while (empty($row['infra_area']) && isset($definitions[$row['required_building_id']]) && !isset($checked[$row['id']])) {
            $checked[$row['id']]=true;
            $row = $definitions[$row['required_building_id']];
        }
        $type = CampusCenterService::code($row);
        return isset($catalog['cards'][$type]) ? $type : '';
    }

    private static function order(WebSoccer $env,DbConnection $db,int $club,int $manager,array $team,int $season,array $catalog,
        array $definitions,int $target,int $now): void {
        $type = self::findType($catalog,$definitions,$target);
        $card = $catalog['cards'][$type] ?? [];
        $choices = array_column($card['choices'] ?? [],null,'id');
        if (!isset($choices[$target])) throw new RuntimeException('Dieses Ausbauziel ist derzeit nicht verfügbar.');
        $active = array_unique(array_column($catalog['projects'],'code'));
        if (count($active) >= $catalog['slots']) throw new RuntimeException('Alle Bauplätze sind belegt.');
        $selected = $choices[$target];
        if ((int)$team['finanz_budget'] < $selected['cost']) throw new RuntimeException('Das Vereinsbudget reicht für dieses Ausbauziel nicht aus.');
        if ($selected['premium'] > 0) {
            $payer = CampusCenterService::rows($db,"SELECT premium_balance FROM user WHERE status=1 AND id=$manager FOR UPDATE")[0] ?? [];
            if ((int)($payer['premium_balance'] ?? 0) < $selected['premium']) throw new RuntimeException('Das verfügbare Premiumguthaben reicht nicht aus.');
            PremiumDataService::debitAmount($env,$db,$manager,$selected['premium'],'order-building');
        }
        $batch = bin2hex(random_bytes(12));
        $start = $now;
        foreach ($choices as $id=>$quote) {
            $stage = $definitions[$id];
            $deadline = $start + max(0,(int)($stage['rule_days'] ?? $stage['construction_time_days']))*86400;
            $cost = max(0,(int)($stage['rule_cost'] ?? $stage['costs']));
            if ($cost > 0 && !BankAccountDataService::bookDebit($env,$db,$club,$cost,'building_construction_fee_subject',
                $card['label'],['season_id'=>$season,'source_system'=>'campus','reference_type'=>'campus_building',
                    'reference_id'=>$id,'idempotency_key'=>"campus:build:$club:$id:$batch"],true)) {
                throw new RuntimeException('Baukosten konnten nicht verbucht werden.');
            }
            $db->queryInsert(['team_id'=>$club,'building_id'=>$id,'construction_started'=>$start,
                'construction_deadline'=>$deadline,'completion_notified'=>0],'buildings_of_team');
            $db->queryInsert(['club_id'=>$club,'building_id'=>$id,'cost'=>$cost,'batch'=>$batch],'campus_v3_order');
            CampusCenterService::record($db,$club,$season,$type,'ordered',$quote['level'],$cost,$now,$catalog['points']);
            $start = $deadline;
            if ((int)$id === $target) break;
        }
    }

    private static function cancel(WebSoccer $env,DbConnection $db,int $club,int $season,string $type,array $project,int $now): void {
        if ((int)$project['construction_deadline'] <= $now) throw new RuntimeException('Das Bauprojekt ist nicht mehr aktiv.');
        $id = (int)$project['id'];
        $batch = CampusCenterService::rows($db,"SELECT batch FROM campus_v3_order WHERE club_id=$club AND building_id=$id")[0]['batch'] ?? '';
        $where = $batch ? "O.batch='$batch'" : "T.building_id=$id";
        $rows = CampusCenterService::rows($db,"SELECT T.building_id,B.infra_level,B.name,COALESCE(O.cost,B.costs) AS costs
            FROM buildings_of_team T JOIN stadiumbuilding B ON B.id=T.building_id
            LEFT JOIN campus_v3_order O ON O.club_id=T.team_id AND O.building_id=T.building_id
            WHERE T.team_id=$club AND T.construction_deadline>$now AND $where FOR UPDATE");
        foreach ($rows as $row) {
            $building = (int)$row['building_id'];
            $refund = CampusConstructionService::calculateCancelRefund($row);
            $db->queryDelete('buildings_of_team','team_id=%d AND building_id=%d',[$club,$building]);
            $db->queryDelete('campus_v3_order','club_id=%d AND building_id=%d',[$club,$building]);
            if ($refund > 0) BankAccountDataService::bookCredit($env,$db,$club,$refund,'campus_construction_refund_subject',
                CampusCenterService::label($row['name']),['season_id'=>$season,'source_system'=>'campus','reference_type'=>'campus_building','reference_id'=>$building],true);
            CampusCenterService::record($db,$club,$season,$type,'cancelled',(int)$row['infra_level'],-$refund,$now);
        }
    }

    private static function maintain(WebSoccer $env,DbConnection $db,int $club,array $team,int $season,string $type,
        array $building,array $catalog,int $now): void {
        $card=$catalog['cards'][$type] ?? [];
        $id=(int)$building['id'];
        $cost=(int)($card['maintenance'] ?? 0);
        if ((int)($card['completed']['id'] ?? 0)!==$id || !$cost) throw new RuntimeException('Für dieses Gebäude steht derzeit keine Wartung an.');
        if ((int)$team['finanz_budget']<$cost) throw new RuntimeException('Das Budget reicht für die Wartung nicht aus.');
        self::autoMaintain($env,$db,$club,$season,$card,$catalog['points'],$now);
    }

    public static function autoMaintain(WebSoccer $env,DbConnection $db,int $club,int $season,array $card,int $points,int $now): void {
        $team=CampusCenterService::lockClub($db,$club);
        $cost=(int)$card['maintenance'];
        if (!$cost || (int)$team['finanz_budget']<$cost) return;
        $id=(int)$card['completed']['id'];
        $type=$card['code'];
        if (!BankAccountDataService::bookDebit($env,$db,$club,$cost,'campus_v3_maintenance_subject',$card['label'],
            ['season_id'=>$season,'source_system'=>'campus','reference_type'=>'campus_building','reference_id'=>$id],true)) return;
        $stmt=$db->connection->prepare('INSERT INTO campus_v3_condition (club_id,type,last_service) VALUES(?,?,?) ON DUPLICATE KEY UPDATE last_service=VALUES(last_service)');
        $stmt->bind_param('isi',$club,$type,$now);
        $stmt->execute();
        $stmt->close();
        CampusCenterService::record($db,$club,$season,$type,'maintained',$card['current'],$cost,$now,$points);
    }

    private static function demolish(WebSoccer $env,DbConnection $db,int $club,int $season,string $type,array $project,array $catalog,int $now): void {
        $card = $catalog['cards'][$type] ?? [];
        $id = (int)$project['id'];
        if ((int)($card['completed']['id'] ?? 0) !== $id ||
            !(int)$project['completion_notified'] && (int)$project['construction_started']>0 ||
            in_array($type,array_column($catalog['projects'],'code'),true)) {
            throw new RuntimeException('Rückbau ist nur für die höchste abgeschlossene Stufe ohne laufende Arbeiten möglich.');
        }
        $dependent = CampusCenterService::rows($db,"SELECT B.id FROM stadiumbuilding B
            JOIN buildings_of_team T ON T.building_id=B.id AND T.team_id=$club WHERE B.required_building_id=$id LIMIT 1");
        if ($dependent) throw new RuntimeException('Ein vorhandenes Gebäude setzt diese Stufe voraus.');
        $db->queryDelete('buildings_of_team','team_id=%d AND building_id=%d',[$club,$id]);
        $db->queryDelete('campus_v3_order','club_id=%d AND building_id=%d',[$club,$id]);
        $left = CampusCenterService::catalog($db,$club,$now);
        CampusCenterService::record($db,$club,$season,$type,'demolished',$card['current'],0,$now,$left['points']);
    }
}

