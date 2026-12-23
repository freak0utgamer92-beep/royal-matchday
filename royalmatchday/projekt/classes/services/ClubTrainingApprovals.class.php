<?php

final class ClubTrainingApprovals {
    public static function submit(DbConnection $db,int $club,int $staff,string $kind,DateTimeImmutable $week,array $plan): void {
        if (!ClubManagementService::ready($db)) return;
        $now=getNowAsTimestamp();
        $period=(int)$week->format('oW');
        ClubManagementService::query($db,"UPDATE club_management_proposal SET status='expired'
            WHERE club_id=? AND kind=? AND status='pending' AND expires_at<=?",[$club,$kind,$now]);
        $statement=$db->connection->prepare("INSERT IGNORE INTO club_management_proposal
            (club_id,manager_id,staff_id,kind,subject_id,quantity,cost,created_at,expires_at)
            SELECT id,user_id,?,?,?,?,0,?,? FROM verein WHERE id=? AND user_id>0 AND status=1");
        try {
            $statement->execute([$staff,$kind,$period,count($plan),$now,$week->modify('+7 days')->getTimestamp(),$club]);
            $id=(int)$statement->insert_id;
        } finally {
            $statement->close();
        }
        if (!$id) return;
        ClubManagementService::query($db,'INSERT INTO club_management_training_plan VALUES (?,?)',[$id,json_encode($plan,JSON_THROW_ON_ERROR)]);
    }

    public static function pending(DbConnection $db,int $club,int $manager): array {
        if (!ClubManagementService::ready($db) || !TrainingCenterService::installed($db)) return [];
        $rows=ClubManagementService::query($db,"SELECT P.*,M.name employee,D.plan FROM club_management_proposal P
            JOIN club_management_training_plan D ON D.proposal_id=P.id JOIN staff_member M ON M.id=P.staff_id
            WHERE P.club_id=? AND P.manager_id=? AND P.status='pending' AND P.expires_at>?
            AND P.kind IN ('training','recovery') ORDER BY P.created_at DESC",[$club,$manager,getNowAsTimestamp()]);
        foreach ($rows as &$row) {
            $row['label']=$row['kind']==='training'?'Trainingsplanung':'Regenerationsplanung';
            $row['units']=array_map(static function (array $slot): array {
                $slot['label']=TrainingCenterService::TYPES[$slot['kind']][0];
                return $slot;
            },json_decode($row['plan'],true,32,JSON_THROW_ON_ERROR));
        }
        unset($row);
        return $rows;
    }

    public static function decide(WebSoccer $env,DbConnection $db,int $club,int $manager,int $id,bool $approve): void {
        if (!ClubManagementService::ready($db) || !TrainingCenterService::installed($db)) {
            throw new BusinessRuleException('Trainingsfreigaben stehen derzeit nicht zur Verfügung.');
        }
        FanCenterService::atomic($db,static function () use ($env,$db,$club,$manager,$id,$approve) {
            CampusCenterService::lockClub($db,$club,$manager);
            $record=ClubManagementService::query($db,"SELECT P.*,D.plan FROM club_management_proposal P
                JOIN club_management_training_plan D ON D.proposal_id=P.id
                WHERE P.id=? AND P.club_id=? AND P.manager_id=? AND P.kind IN ('training','recovery')
                AND P.status='pending' AND P.expires_at>? FOR UPDATE",[$id,$club,$manager,getNowAsTimestamp()])[0]??[];
            if (!$record) throw new BusinessRuleException('Der Vorschlag ist abgelaufen oder wurde bereits bearbeitet.');
            if ($approve) self::schedule($env,$db,$club,$record);
            ClubManagementService::query($db,'UPDATE club_management_proposal SET status=? WHERE id=?',
                [$approve?'approved':'declined',$id]);
        });
    }

    private static function schedule(WebSoccer $env,DbConnection $db,int $club,array $record): void {
        $task=$record['kind'];
        $staff=new StaffCenterService($db,$env);
        $position=$task==='recovery'?'physiotherapist':'co_trainer';
        $eligible=ClubManagementService::query($db,"SELECT T.staff_id FROM staff_center_task T
            JOIN staff_member M ON M.id=T.staff_id AND M.team_id=T.team_id AND M.position=?
            JOIN staff_center_role R ON R.role_code=M.position AND R.enabled=1
            WHERE T.team_id=? AND T.task=? AND T.mode='recommend' AND M.status='active' AND M.contract_seasons_remaining>0",
            [$position,$club,$task])[0]['staff_id']??0;
        if ((int)$eligible!==(int)$record['staff_id'] || empty($staff->settings()['automation'])) {
            throw new BusinessRuleException('Die Zuständigkeit für diesen Vorschlag hat sich geändert.');
        }
        $week=TrainingCenterService::monday(getNowAsTimestamp());
        if ((int)$record['subject_id']!==(int)$week->format('oW')) throw new BusinessRuleException('Diese Trainingswoche ist abgelaufen.');
        $settings=TrainingCenterService::settings($db,$club,'pro',true);
        if ($task==='recovery') $settings['philosophy']='gentle';
        $allowed=$task==='recovery'?['regeneration']:null;
        $expected=json_decode($record['plan'],true,32,JSON_THROW_ON_ERROR);
        $current=TrainingCenterService::assistant($env,$db,$club,'pro',$week,$settings,true,true,true,$allowed);
        if ($current!=$expected) throw new BusinessRuleException('Der Wochenplan hat sich geändert. Prüfe die freien Einheiten in der Trainingszentrale.');
        TrainingCenterService::assistant($env,$db,$club,'pro',$week,$settings,true,false,true,$allowed);
        ClubManagementService::query($db,"INSERT INTO staff_center_log (team_id,staff_id,event,detail,event_at,event_key)
            VALUES (?,?,'Genehmigt',?,?,?)",[$club,$eligible,'Plan für '.$record['quantity'].' Einheiten bestätigt.',getNowAsTimestamp(),'training-approved/'.$record['id']]);
    }
}