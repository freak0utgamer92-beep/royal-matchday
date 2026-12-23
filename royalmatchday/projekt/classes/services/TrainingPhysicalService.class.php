<?php
require_once __DIR__.'/TrainingCenterService.class.php';

final class TrainingPhysicalService {
    public const KINDS=['recovery'=>'Leichte Regeneration','leave'=>'Vollständige Regenerationsfreistellung','fitness'=>'Kondition'];

    public static function ready(DbConnection $db): bool {
        static $installed;
        if (!($db->connection instanceof mysqli)) return false;
        $installed=$installed??new WeakMap();
        if (isset($installed[$db->connection])) return $installed[$db->connection];
        $result=TrainingCenterService::rows($db,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('training_personal_fitness','training_personal_fitness_day')");
        return $installed[$db->connection]=count($result)===2;
    }

    public static function scope(bool $youth): string { return $youth?'youth':'senior'; }

    public static function exclusion(DbConnection $db, bool $youth, int $at, string $playerColumn): string {
        if ($at<1 || !self::ready($db)) return '';
        $scope=self::scope($youth);
        return " AND NOT EXISTS (SELECT 1 FROM training_personal_fitness TF WHERE TF.player_scope='$scope'
            AND TF.player_id=$playerColumn AND TF.kind='leave' AND TF.start_at<=$at AND TF.end_at>$at
            AND (TF.cancelled_at IS NULL OR TF.cancelled_at>$at))";
    }

    public static function matchTime(DbConnection $db, bool $youth, int $id): int {
        if ($id<1 || !self::ready($db)) return 0;
        $table=$youth?'youthmatch':'spiel';
        $field=$youth?'matchdate':'datum';
        return (int)(TrainingCenterService::rows($db,"SELECT $field kickoff FROM $table WHERE id=$id")[0]['kickoff']??0);
    }

    public static function leave(DbConnection $db, bool $youth, int $at,array $ids=[]): array {
        if ($at<1 || !self::ready($db)) return [];
        $scope=self::scope($youth);
        $ids=array_values(array_unique(array_map('intval',$ids)));
        $only=$ids?' AND player_id IN ('.implode(',',$ids).')':'';
        $rows=TrainingCenterService::rows($db,"SELECT player_id,end_at FROM training_personal_fitness
            WHERE player_scope='$scope' AND kind='leave' AND start_at<=$at AND end_at>$at
            AND (cancelled_at IS NULL OR cancelled_at>$at)$only");
        return array_column($rows,'end_at','player_id');
    }

    public static function annotate(DbConnection $db, array &$groups,bool $youth,int $at): array {
        $ids=[];
        foreach ($groups as $players) foreach ($players as $player) $ids[]=(int)$player['id'];
        if (!$ids) return [];
        $leave=self::leave($db,$youth,$at,$ids);
        foreach ($groups as &$players) foreach ($players as &$player) {
            if (!isset($leave[$player['id']])) continue;
            $player['training_leave_until']=date('d.m.Y',(int)$leave[$player['id']]-1);
            // The existing disabled-state drives drag/drop, keyboard, and fallback pickers.
            $player['matches_blocked']=max(1,(int)($player['matches_blocked']??0));
            if ($youth) $player['gesperrt']=max(1,(int)($player['gesperrt']??0));
        }
        unset($players,$player);
        return $leave;
    }

    public static function periods(DbConnection $db,int $team,string $squad,int $from,int $to): array {
        if (!self::ready($db)) return [];
        $scope=TrainingCenterService::quote($db,$squad);
        return TrainingCenterService::rows($db,"SELECT * FROM training_personal_fitness WHERE team_id=$team AND squad=$scope
            AND start_at<$to AND end_at>$from AND (cancelled_at IS NULL OR cancelled_at>$from) ORDER BY start_at,id");
    }

    public static function results(DbConnection $db,int $team,string $squad,string $from,string $end): array {
        if (!self::ready($db)) return [];
        $scope=TrainingCenterService::quote($db,$squad);
        $start=TrainingCenterService::quote($db,$from);
        $until=TrainingCenterService::quote($db,$end);
        return TrainingCenterService::rows($db,"SELECT D.*, P.player_id, P.kind
            FROM training_personal_fitness_day D JOIN training_personal_fitness P ON P.id=D.period_id
            WHERE P.team_id=$team AND P.squad=$scope AND D.training_date >= $start AND D.training_date < $until
            ORDER BY D.training_date DESC,D.period_id DESC");
    }

    public static function active(DbConnection $db,int $team,string $squad,int $when): array {
        return array_column(self::periods($db,$team,$squad,$when,$when+1),null,'player_id');
    }

    public static function conflict(DbConnection $db,bool $youth,int $player,int $from,int $to): bool {
        if (!self::ready($db)) return false;
        $scope=self::scope($youth);
        return (bool)TrainingCenterService::rows($db,"SELECT id FROM training_personal_fitness WHERE player_scope='$scope' AND player_id=$player
            AND start_at<$to AND end_at>$from AND (cancelled_at IS NULL OR cancelled_at>$from) LIMIT 1");
    }

    public static function interval(string $date,int $days,int $now): array {
        $start=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if (!$start || $start->format('Y-m-d')!==$date || $date<date('Y-m-d',$now)
            || $start->getTimestamp()>$now+90*86400 || $days<1 || $days>14) {
            throw new Exception('Wähle ein Startdatum in den nächsten 90 Tagen und eine Dauer von 1 bis 14 Tagen.');
        }
        return [max($now,$start->getTimestamp()),$start->modify("+$days days")->getTimestamp()];
    }

    public static function book(DbConnection $db,int $team,string $squad,array $data,int $now): void {
        if (!self::ready($db)) throw new Exception('Die Datenbankmigration für persönliche Fitnessmaßnahmen fehlt.');
        $player=(int)($data['player_id']??0);
        $kind=$data['fitness_kind']??'';
        if (!is_string($kind) || !isset(self::KINDS[$kind]) || !is_string($data['start_date']??null)) throw new Exception('Ungültige Fitnessmaßnahme.');
        [$start,$end]=self::interval($data['start_date'],(int)($data['fitness_days']??0),$now);
        $youth=$squad==='youth';
        $owner=$youth?'team_id':'verein_id';
        $table=$youth?'youthplayer':'spieler';
        $status=$youth?'':' AND status=1';
        $row=TrainingCenterService::rows($db,"SELECT id,verletzt,w_frische FROM $table WHERE id=$player AND $owner=$team$status FOR UPDATE")[0]??null;
        if (!$row || ($kind==='fitness' && ($row['verletzt'] || (int)$row['w_frische']<65))) {
            throw new Exception('Für diesen Spieler ist die Maßnahme bei seiner aktuellen Verfügbarkeit nicht möglich.');
        }
        $scope=self::scope($youth);
        if (self::conflict($db,$youth,$player,$start,$end)) throw new Exception('Für diesen Zeitraum ist bereits eine persönliche Fitnessmaßnahme geplant.');
        $course=TrainingCenterService::rows($db,"SELECT id FROM player_individual_training WHERE player_scope='$scope' AND player_id=$player
            AND status='active' AND date_start<$end AND date_end>$start LIMIT 1");
        if ($course) throw new Exception('Beende zuerst das aktive Einzeltraining, bevor du eine parallele Fitnessmaßnahme planst.');
        if ($kind==='leave') {
            $matches=self::openMatchRows($db,$team,$youth,$start,$end,true);
            $confirmed=$data['confirm_matches']??'';
            $ids=array_map('intval',array_column($matches,'id'));
            sort($ids,SORT_NUMERIC);
            if ($ids && (!is_string($confirmed) || $confirmed!==implode(',',$ids))) {
                throw new Exception('Bestätige die aktuell betroffenen Begegnungen im Dialog.');
            }
            $nominations=self::nominations($db,$team,$youth,$matches,true);
            foreach ($matches as $match) {
                if (in_array($player,$nominations[$match['id']]??[],true)) {
                    throw new Exception('Der Spieler ist am '.date('d.m.Y H:i',(int)$match['kickoff']).' Uhr bereits nominiert. Entferne ihn zuerst aus Startelf, Bank und geplanten Wechseln.');
                }
            }
        }
        $squadSql=TrainingCenterService::quote($db,$squad);
        $kindSql=TrainingCenterService::quote($db,$kind);
        TrainingCenterService::query($db,"INSERT INTO training_personal_fitness(team_id,squad,player_scope,player_id,kind,start_at,end_at)
            VALUES($team,$squadSql,'$scope',$player,$kindSql,$start,$end)");
    }

    public static function openMatchRows(DbConnection $db,int $team,bool $youth,int $start,int $end,bool $lock=false): array {
        $table=$youth?'youthmatch':'spiel';
        $home=$youth?'home_team_id':'home_verein';
        $away=$youth?'guest_team_id':'gast_verein';
        $kick=$youth?'matchdate':'datum';
        $open=$youth?"simulated='0'":"berechnet='0' AND COALESCE(minutes,0)=0";
        return TrainingCenterService::rows($db,"SELECT *, $kick kickoff FROM $table
            WHERE ($home=$team OR $away=$team) AND $kick >= $start AND $kick < $end AND $open ORDER BY id".($lock?' FOR UPDATE':''));
    }

    public static function nominations(DbConnection $db,int $team,bool $youth,array $matches,bool $lock=false): array {
        if (!$matches) return [];
        $ids=implode(',',array_map('intval',array_column($matches,'id')));
        $result=[];
        $forUpdate=$lock?' FOR UPDATE':'';
        if ($youth) {
            foreach ($matches as $match) {
                $prefix=(int)$match['home_team_id']===$team?'home':'guest';
                for ($slot=1;$slot<=5;$slot++) {
                    $player=(int)($match[$prefix.'_s'.$slot.'_in']??0);
                    if ($player>0) $result[$match['id']][]=$player;
                }
            }
            foreach (TrainingCenterService::rows($db,"SELECT match_id,player_id FROM youthmatch_player WHERE team_id=$team AND match_id IN ($ids)$forUpdate") as $row) {
                $result[$row['match_id']][]=(int)$row['player_id'];
            }
            return $result;
        }
        foreach ($matches as $match) {
            $prefix=(int)$match['home_verein']===$team?'home_':'gast_';
            foreach ($match as $column=>$value) {
                if ((int)$value>0 && preg_match('/^'.$prefix.'(?:spieler\d+|w\d+_rein)$/D',$column)) $result[$match['id']][]=(int)$value;
            }
        }
        foreach (TrainingCenterService::rows($db,"SELECT * FROM aufstellung WHERE verein_id=$team AND match_id IN ($ids)$forUpdate") as $row) {
            foreach ($row as $column=>$value) {
                if ((int)$value>0 && preg_match('/^(?:spieler\d+|ersatz\d+|w\d+_rein)$/D',$column)) $result[$row['match_id']][]=(int)$value;
            }
        }
        return array_map(static fn($players)=>array_values(array_unique($players)),$result);
    }

    public static function cancel(DbConnection $db,int $team,string $squad,int $id,int $now): void {
        $scope=TrainingCenterService::quote($db,$squad);
        TrainingCenterService::query($db,"UPDATE training_personal_fitness SET cancelled_at=$now WHERE id=$id AND team_id=$team
            AND squad=$scope AND cancelled_at IS NULL AND end_at>$now");
        if (!$db->connection->affected_rows) throw new Exception('Diese Fitnessmaßnahme ist nicht mehr aktiv.');
    }

    public static function run(DbConnection $db,int $now): void {
        if (!self::ready($db)) return;
        $day=(int)date('Ymd',$now);
        foreach (TrainingCenterService::rows($db,"SELECT id FROM training_personal_fitness
            WHERE start_at<=$now AND end_at>$now AND cancelled_at IS NULL AND last_day<$day ORDER BY id LIMIT 300") as $candidate) {
            TrainingCenterService::atomic($db,static function() use($db,$candidate,$day,$now) {
                $id=(int)$candidate['id'];
                $period=TrainingCenterService::rows($db,"SELECT * FROM training_personal_fitness WHERE id=$id
                    AND start_at<=$now AND end_at>$now AND cancelled_at IS NULL AND last_day<$day FOR UPDATE")[0]??null;
                if (!$period) return;
                $player=(int)$period['player_id']; $team=(int)$period['team_id'];
                $youth=$period['player_scope']==='youth';
                $table=$youth?'youthplayer':'spieler'; $owner=$youth?'team_id':'verein_id';
                $status=$youth?'':' AND status=1';
                $p=TrainingCenterService::rows($db,"SELECT id,w_frische,w_kondition,verletzt FROM $table WHERE id=$player AND $owner=$team$status FOR UPDATE")[0]??null;
                if (!$p) {
                    TrainingCenterService::query($db,"UPDATE training_personal_fitness SET cancelled_at=$now WHERE id=$id");
                    return;
                }
                $date=new DateTimeImmutable(date('Y-m-d',$now));
                $matchday=TrainingCenterService::calendar($db,$team,$period['squad'],$date->getTimestamp(),$date->modify('+1 day')->getTimestamp());
                // Preserve the team's normal matchday recovery and injured-player treatment.
                $fitness=$period['kind']==='fitness';
                $stamp=TrainingCenterService::quote($db,$date->format('Y-m-d'));
                $personScopes=$youth?"'youth'":"'pro','reserve'";
                $already=TrainingCenterService::rows($db,"SELECT 1 FROM training_center_load L
                    LEFT JOIN training_center_unit U ON U.team_id=L.team_id AND U.squad=L.squad
                    AND U.training_date=L.training_date AND U.slot=L.slot AND U.kind='regeneration' AND U.state='done'
                    WHERE L.squad IN ($personScopes) AND L.player_id=$player AND L.training_date=$stamp
                    AND (L.slot IN (0,4) OR U.slot IS NOT NULL) LIMIT 1");
                $fresh=(int)$p['w_frische'];
                $fit=(int)$p['w_kondition'];
                $reason=match(true) {
                    (bool)$p['verletzt']=>'Verletzung',
                    $p['w_frische']===null || $p['w_kondition']===null=>'Fitnesswerte fehlen',
                    (bool)$already=>'Belastung oder Erholung bereits erfasst',
                    (bool)$matchday && $period['kind']!=='leave'=>'Spieltag',
                    $fitness && $fresh<65=>'Frische unter 65 %',
                    $fitness && $fit>=98=>'Konditionsziel erreicht',
                    default=>'',
                };
                $freshDelta=$fitDelta=0;
                if ($reason==='') {
                    $freshDelta=max(1,min(100,$fresh+($fitness?-2:2)))-$fresh;
                    $fitDelta=$fitness?1:0;
                    $newFresh=$fresh+$freshDelta;
                    $newFit=$fit+$fitDelta;
                    TrainingCenterService::query($db,"UPDATE $table SET w_frische=$newFresh,w_kondition=$newFit WHERE id=$player");
                    $scope=TrainingCenterService::quote($db,$period['squad']);
                    $load=$fitness?3:0;
                    TrainingCenterService::query($db,"INSERT INTO training_center_load VALUES($team,$scope,$player,$stamp,4,$load)");
                }
                $record=TrainingCenterService::quote($db,$reason);
                TrainingCenterService::query($db,"INSERT INTO training_personal_fitness_day VALUES($id,$stamp,$freshDelta,$fitDelta,$record)");
                TrainingCenterService::query($db,"UPDATE training_personal_fitness SET last_day=$day WHERE id=$id");
            });
        }
    }
}
