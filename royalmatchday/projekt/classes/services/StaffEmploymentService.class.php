<?php

final class StaffEmploymentService {
    public static function open(DbConnection $db,int $id,int $club,int $season,int $salary,int $quality): void {
        if (!ClubManagementService::ready($db)) return;
        $now=getNowAsTimestamp();
        ClubManagementService::query($db,"INSERT INTO staff_employment_station
            (staff_id,club_id,club_name,crest,position,started_at,start_season,observed_at,salary,entry_quality)
            SELECT P.id,V.id,V.name,COALESCE(V.bild,''),P.position,?,NULLIF(?,0),?,?,?
            FROM staff_member P JOIN verein V ON V.id=? WHERE P.id=?
            ON DUPLICATE KEY UPDATE id=staff_employment_station.id",[$now,$season,$now,$salary,$quality,$club,$id]);
    }

    public static function extend(DbConnection $db,int $id,int $club,int $season,int $salary,int $seasons): void {
        if (!ClubManagementService::ready($db)) return;
        ClubManagementService::query($db,"INSERT INTO staff_employment_renewal (station_id,renewed_at,season_id,salary,additional_seasons)
            SELECT id,?,?,?,? FROM staff_employment_station WHERE active_staff=? AND club_id=?",
            [getNowAsTimestamp(),$season,$salary,$seasons,$id,$club]);
        ClubManagementService::query($db,'UPDATE staff_employment_station SET salary=? WHERE active_staff=? AND club_id=?',[$salary,$id,$club]);
    }

    public static function close(DbConnection $db,int $id,int $club,int $season,int $score,string $reason): void {
        if (!ClubManagementService::ready($db)) return;
        ClubManagementService::query($db,'UPDATE staff_employment_station SET ended_at=?,end_season=NULLIF(?,0),
            exit_quality=?,end_reason=? WHERE active_staff=? AND club_id=?',[getNowAsTimestamp(),$season,$score,$reason,$id,$club]);
    }

    public static function seasonCompleted(DbConnection $db,int $id,int $club): void {
        if (!ClubManagementService::ready($db)) return;
        ClubManagementService::query($db,'UPDATE staff_employment_station SET seasons_served=seasons_served+1
            WHERE active_staff=? AND club_id=?',[$id,$club]);
    }

    public static function history(DbConnection $db,array $ids): array {
        if (!$ids || !ClubManagementService::ready($db)) return [];
        $values=implode(',',array_fill(0,count($ids),'?'));
        $rows=ClubManagementService::query($db,"SELECT E.*,S.name start_name,F.name end_name
            FROM staff_employment_station E LEFT JOIN saison S ON S.id=E.start_season LEFT JOIN saison F ON F.id=E.end_season
            WHERE E.staff_id IN ($values) ORDER BY E.id DESC",$ids);
        $renewals=[];
        if ($rows) {
            $stationIds=array_column($rows,'id');
            $placeholders=implode(',',array_fill(0,count($stationIds),'?'));
            foreach (ClubManagementService::query($db,"SELECT * FROM staff_employment_renewal WHERE station_id IN ($placeholders)
                ORDER BY id DESC",$stationIds) as $record) $renewals[$record['station_id']][]=$record;
        }
        $history=[];
        foreach ($rows as $row) {
            $row['renewals']=$renewals[$row['id']]??[];
            $row['days']=$row['started_at']===null?null:max(0,intdiv((int)($row['ended_at']??getNowAsTimestamp())-(int)$row['started_at'],86400));
            $history[$row['staff_id']][]=$row;
        }
        return $history;
    }
}
