<?php
require_once __DIR__.'/RmdCommunityAwards.class.php';
require_once __DIR__.'/RmdOfficialNotice.class.php';

final class RmdCourtAppeals {
    public const OUTCOMES = ['upheld'=>'Urteil bestätigt','reopened'=>'Zur erneuten Beratung zurückgegeben','inadmissible'=>'Einspruch unzulässig'];

    public static function ready(DbConnection $db): bool {
        return (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_court_appeal'");
    }

    public static function deadline(int $decisionDate): int {
        return $decisionDate + max(0,(int)getConfig('sportcourt_appeal_days',7))*86400;
    }

    public static function visible(DbConnection $db,int $user,array $caseIds): array {
        if (!$caseIds || !self::ready($db)) return [];
        $marks = implode(',',array_fill(0,count($caseIds),'?'));
        $rows = RmdSpotlightService::query($db,"SELECT C.id,D.id AS decision_id,D.created_at,
            A.outcome,A.ruling,A.filed_at,C.status FROM sport_court_case C
            JOIN sport_court_decision D ON D.id=(SELECT D2.id FROM sport_court_decision D2 WHERE D2.case_id=C.id ORDER BY D2.id DESC LIMIT 1)
            LEFT JOIN rmd_court_appeal A ON A.decision_id=D.id AND A.user_id=?
            WHERE C.id IN ($marks) AND (C.status='entscheidung' OR A.id IS NOT NULL)
            AND (C.complainant_user_id=? OR C.accused_user_id=?)",
            array_merge([$user],$caseIds,[$user,$user]));
        foreach ($rows as &$row) {
            $row['can_file'] = $row['status']==='entscheidung' && !$row['filed_at'] && time() < self::deadline((int)$row['created_at']);
            $row['label'] = $row['outcome'] ? (self::OUTCOMES[$row['outcome']]??'Eingegangen') : '';
        }
        unset($row);
        return array_column($rows,null,'id');
    }

    public static function file(DbConnection $db,int $caseId,int $decision,int $user,string $reason): void {
        $reason = trim($reason);
        if (!self::ready($db) || mb_strlen($reason)<10 || mb_strlen($reason)>5000) throw new DomainException('Bitte den Einspruch mit 10 bis 5.000 Zeichen begründen.');
        RmdCommunityAwards::transaction($db,static function() use ($db,$caseId,$decision,$user,$reason) {
            $query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
            $case = $query("SELECT id FROM sport_court_case WHERE id=? AND status='entscheidung'
                AND (complainant_user_id=? OR accused_user_id=?) FOR UPDATE",[$caseId,$user,$user]);
            $judgment = $case ? ($query('SELECT id,created_at FROM sport_court_decision WHERE case_id=? ORDER BY id DESC LIMIT 1',[$caseId])[0]??null) : null;
            if (!$judgment || (int)$judgment['id']!==$decision || time()>=self::deadline((int)$judgment['created_at'])) {
                throw new DomainException('Für dieses Urteil ist kein Einspruch möglich oder die Frist ist abgelaufen.');
            }
            if ($query('SELECT id FROM rmd_court_appeal WHERE decision_id=? AND user_id=?',[$decision,$user])) {
                throw new DomainException('Zu diesem Urteil wurde bereits ein Einspruch eingereicht.');
            }
            $query('INSERT INTO rmd_court_appeal (case_id,decision_id,user_id,reason,filed_at) VALUES (?,?,?,?,?)',
                [$caseId,$decision,$user,$reason,time()]);
        });
    }

    public static function resolve(DbConnection $db,int $id,int $caseId,int $admin,string $outcome,string $ruling): void {
        $ruling = trim($ruling);
        if (!isset(self::OUTCOMES[$outcome]) || mb_strlen($ruling)<10 || mb_strlen($ruling)>5000) throw new DomainException('Bitte Entscheidung auswählen und begründen.');
        RmdCommunityAwards::transaction($db,static function() use ($db,$id,$caseId,$admin,$outcome,$ruling) {
            $query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
            $query('SELECT id FROM sport_court_case WHERE id=? FOR UPDATE',[$caseId]);
            $row = $query("SELECT A.user_id,A.decision_id,C.subject FROM rmd_court_appeal A JOIN sport_court_case C ON A.case_id=C.id
                WHERE A.id=? AND A.case_id=? AND A.outcome='open' FOR UPDATE",[$id,$caseId])[0] ?? null;
            if (!$row) throw new DomainException('Dieser Einspruch wurde bereits bearbeitet.');
            if ($outcome==='reopened') {
                $latest = $query('SELECT id FROM sport_court_decision WHERE case_id=? ORDER BY id DESC LIMIT 1',[$caseId])[0]??null;
                if (!$latest || (int)$latest['id']!==(int)$row['decision_id']) {
                    throw new DomainException('Zu diesem Verfahren liegt bereits ein neueres Urteil vor.');
                }
            }
            $query('UPDATE rmd_court_appeal SET outcome=?,ruling=?,reviewed_at=?,reviewed_by=? WHERE id=?',
                [$outcome,$ruling,time(),$admin,$id]);
            if ($outcome==='reopened') $query("UPDATE sport_court_case SET status='in_pruefung' WHERE id=? AND status='entscheidung'",[$caseId]);
            RmdOfficialNotice::send($db,(int)$row['user_id'],'both','Entscheidung über deinen Einspruch',
                $row['subject'].' · '.self::OUTCOMES[$outcome],'sport-court','tab=closed',true);
        });
    }
}
