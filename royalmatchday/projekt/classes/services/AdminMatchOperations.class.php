<?php

final class AdminMatchOperations {
    public const MIGRATION='202612210001';

    public static function recordFailure(DbConnection $db,bool $youth,int $id,?Throwable $error): void {
        try {
            static $schema;
            $schema??=new WeakMap();
            $ready=$schema[$db->connection]??=DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION);
            if (!$ready) return;
            $table=$youth?'youthmatch':'spiel';
            $message=$error?mb_substr($error->getMessage(),0,450):null;
            RmdSpotlightService::query($db,"UPDATE $table SET rmd_simulation_error=? WHERE id=?
                AND NOT (rmd_simulation_error <=> ?)",[$message??'',$id,$message??'']);
        } catch (Throwable $writeError) {
            error_log('Spielstatus #'.$id.': '.$writeError->getMessage());
        }
    }

    public static function canRemove(array $row): bool {
        return $row['kind']==='friendly' && in_array($row['state'],['planned','soon'],true)
            && !$row['report_present'] && !$row['ticker_present'] && (int)$row['kickoff']>getNowAsTimestamp();
    }

    public static function deleteFriendlies(DbConnection $db,bool $youth,$requested): int {
        if (!is_array($requested) || count($requested)>100 || RmdTestSeasonRun::blocksRegularWork($db)) return 0;
        $ids=array_values(array_unique(array_filter(array_map(static fn($id)=>is_scalar($id)
            ? filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) : null,$requested))));
        $table=$youth?'youthmatch':'spiel';
        $cols=array_column(RmdSpotlightService::query($db,"SHOW COLUMNS FROM $table"),'Field');
        $future=$youth?"M.matchdate>? AND COALESCE(M.simulated,'0')='0' AND COALESCE(M.youth_league_match,0)=0
            AND NOT EXISTS (SELECT 1 FROM youthmatch_reportitem R WHERE R.match_id=M.id)":
            "M.datum>? AND M.spieltyp='Freundschaft' AND M.berechnet='0' AND COALESCE(M.minutes,0)=0
            AND COALESCE(M.blocked,'0')='0' AND COALESCE(M.bericht,'')=''
            AND NOT EXISTS (SELECT 1 FROM matchreport R WHERE R.match_id=M.id)";
        if ($youth && in_array('international_phase',$cols,true)) $future.=' AND M.international_phase IS NULL';
        if ($youth && ImportGovernanceService::tableExists($db,'youth_matchreport')) {
            $future.=' AND NOT EXISTS (SELECT 1 FROM youth_matchreport R WHERE R.match_id=M.id)';
        }
        if (in_array('rmd_simulation_error',$cols,true)) $future.=" AND COALESCE(M.rmd_simulation_error,'')=''";
        $removed=0;
        foreach ($ids as $id) {
            RmdSpotlightService::query($db,"DELETE M FROM $table M WHERE M.id=? AND $future",[$id,getNowAsTimestamp()],$affected);
            $removed+=$affected;
        }
        return $removed;
    }

    public static function resultProtected(DbConnection $db,bool $youth,int $id): bool {
        $table=$youth?'youthmatch':'spiel';
        $state=$youth?"simulated='1'":"berechnet='1' OR COALESCE(minutes,0)>0 OR blocked='1'";
        return (bool)RmdSpotlightService::query($db,"SELECT id FROM $table WHERE id=? AND ($state)",[$id]);
    }
}
