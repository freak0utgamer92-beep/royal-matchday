<?php

final class ClubCenterSnapshot {
    public const TABLE='rmd_club_center_snapshot';

    public static function recordDueStarts(DbConnection $db,int $now): void {
        if (!ImportGovernanceService::tableExists($db,self::TABLE)) return;
        $starts=RmdSpotlightService::query($db,"SELECT S.season_cycle_id,S.liga_id
            FROM saison S JOIN season_cycle C ON C.id=S.season_cycle_id AND C.status='active'
            WHERE S.beendet='0' AND EXISTS (
                SELECT 1 FROM spiel M WHERE M.saison_id=S.id AND M.spieltyp='Ligaspiel' AND M.spieltag=1
                    AND M.berechnet='0' AND M.datum BETWEEN 1 AND ?
            ) AND NOT EXISTS (
                SELECT 1 FROM spiel M WHERE M.saison_id=S.id AND M.spieltyp='Ligaspiel' AND M.berechnet='1'
            ) AND NOT EXISTS (
                SELECT 1 FROM ".self::TABLE." X JOIN verein V ON V.id=X.team_id
                WHERE X.cycle_id=S.season_cycle_id AND X.phase='start' AND V.liga_id=S.liga_id
            ) ORDER BY S.id",[$now]);
        foreach ($starts as $start) {
            TrainingCenterService::atomic($db,static function()use($db,$start,$now) {
                self::record($db,(int)$start['season_cycle_id'],'start',$now,(int)$start['liga_id']);
            });
        }
    }

    public static function record(DbConnection $db,int $cycle,string $phase,int $timestamp,int $league=0): void {
        if ($cycle<1 || !in_array($phase,['start','winter','final'],true)
            || !ImportGovernanceService::tableExists($db,self::TABLE)) return;
        $age=getConfig('players_aging','')==='birthday'
            ?'COALESCE(TIMESTAMPDIFF(YEAR,P.geburtstag,?),P.age)':'P.age';
        $where="V.status=1 AND V.nationalteam='0' AND EXISTS (
            SELECT 1 FROM saison S WHERE S.season_cycle_id=? AND S.liga_id=V.liga_id)";
        if ($league) $where.=' AND V.liga_id=?';
        $args=[$cycle,$phase,$timestamp];
        $leagues=$league?[$cycle,$league]:[$cycle];
        $into='INSERT INTO '.self::TABLE.' (cycle_id,team_id,scope,phase,recorded_at,players,avg_age,avg_strength,market_value)';
        $keep=' ON DUPLICATE KEY UPDATE recorded_at=rmd_club_center_snapshot.recorded_at';
        RmdSpotlightService::query($db,"$into
            SELECT ?,V.id,IF(V.is_reserve=1,'reserve','pro'),?,?,COUNT(P.id),
                AVG(NULLIF($age,0)),AVG(NULLIF(P.w_staerke,0)),SUM(GREATEST(0,COALESCE(P.marktwert,0)))
            FROM verein V LEFT JOIN spieler P ON P.verein_id=V.id AND P.status=1
            WHERE $where GROUP BY V.id,V.is_reserve $keep",
            [...$args,...($age==='P.age'?[]:[(new DateTimeImmutable('@'.$timestamp))->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d')]),...$leagues]);
        RmdSpotlightService::query($db,"$into
            SELECT ?,V.id,'youth',?,?,COUNT(P.id),AVG(NULLIF(P.age,0)),AVG(NULLIF(P.strength,0)),
                SUM(GREATEST(0,COALESCE(P.marktwert,0))) FROM verein V JOIN youthplayer P ON P.team_id=V.id
            WHERE $where AND V.is_reserve=0 GROUP BY V.id $keep",[...$args,...$leagues]);
    }
}

