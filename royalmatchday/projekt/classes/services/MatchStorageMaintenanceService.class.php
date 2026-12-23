<?php
/** Periodic MariaDB storage maintenance. All historical rows remain queryable. */
final class MatchStorageMaintenanceService {
    const MIN_REBUILD_BYTES = 67108864;

    public static function maintain(DbConnection $db, $removedRuntime = 0) {
        $sql = $db->connection;
        if (stripos($sql->server_info, 'MariaDB') === false) return array('status'=>'unsupported_server');
        $lock = $sql->query("SELECT GET_LOCK(CONCAT('rmd-storage-',MD5(DATABASE())),0) AS acquired");
        $acquired = $lock && (int)$lock->fetch_assoc()['acquired'] === 1;
        if ($lock) $lock->free();
        if (!$acquired) return array('status'=>'busy');
        try {
            $active = $sql->query("SELECT id FROM spiel WHERE blocked='1' LIMIT 1");
            $busy = $active && $active->num_rows > 0;
            if ($active) $active->free();
            if ($busy) return array('status'=>'simulation_running');
            $presentation = $sql->query("SELECT id FROM spiel WHERE berechnet='1' AND live_presentation_started_at>0 AND live_presentation_finished=0 AND datum>".(time()-14400)." LIMIT 1");
            $presenting = $presentation && $presentation->num_rows > 0;
            if ($presentation) $presentation->free();
            if ($presenting) return array('status'=>'presentation_running');
            $tables = array('standard_match_event'=>'context_json', 'matchreport'=>'event_context', 'match_runtime_state_v21'=>'state_payload');
            foreach ($tables as $table=>$column) {
                $metadata = $sql->query("SHOW FULL COLUMNS FROM `$table` WHERE Field='$column'");
                $field = $metadata ? $metadata->fetch_assoc() : null;
                if ($metadata) $metadata->free();
                if (!$field || !preg_match('/^(mediumtext|longtext)(?:\\s|$)/i',$field['Type'],$type)) continue;
                $definition = $sql->query("SHOW CREATE TABLE `$table`");
                $create = $definition ? $definition->fetch_row()[1] : '';
                if ($definition) $definition->free();
                if (preg_match('/`'.preg_quote($column,'/').'`[^\\r\\n]*\\bCOMPRESSED\\b/i',$create)) continue;
                if (!preg_match('/^[a-z0-9_]+$/i',$field['Collation'] ?? '') || $field['Default'] !== null) continue;
                $collation = $field['Collation'];
                $charset = explode('_',$collation)[0];
                $nullability = $field['Null'] === 'YES' ? ' NULL DEFAULT NULL' : ' NOT NULL';
                $lockMode = $table === 'matchreport' ? 'SHARED' : 'NONE';
                if (!$sql->query("ALTER TABLE `$table` WAIT 3 MODIFY COLUMN `$column` {$type[1]} COMPRESSED CHARACTER SET $charset COLLATE $collation$nullability, LOCK=$lockMode")) throw new RuntimeException($sql->error);
                return array('status'=>'compressed','table'=>$table);
            }
            $sizes = $sql->query("SELECT TABLE_NAME, DATA_LENGTH+INDEX_LENGTH AS allocated, DATA_FREE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('standard_match_event','matchreport','match_runtime_state_v21') ORDER BY DATA_FREE DESC");
            $rebuild = null;
            while ($row = $sizes->fetch_assoc()) {
                if ((int)$row['allocated'] < self::MIN_REBUILD_BYTES) continue;
                if ((int)$row['DATA_FREE'] >= self::MIN_REBUILD_BYTES || ($row['TABLE_NAME']==='match_runtime_state_v21' && $removedRuntime>0)) {
                    $rebuild=$row['TABLE_NAME'];break;
                }
            }
            $sizes->free();
            if ($rebuild !== null) {
                $lockMode = $rebuild === 'matchreport' ? 'SHARED' : 'NONE';
                if (!$sql->query("ALTER TABLE `$rebuild` WAIT 3 FORCE, LOCK=$lockMode")) throw new RuntimeException($sql->error);
                return array('status'=>'compacted','table'=>$rebuild);
            }
            $usage = $sql->query("SELECT COALESCE(SUM(DATA_LENGTH+INDEX_LENGTH),0) AS bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()");
            $bytes = (int)$usage->fetch_assoc()['bytes'];
            $usage->free();
            if ($bytes>=1500000000) error_log('RMD Datenbankspeicher: '.round($bytes/1000000000,2).' GB nach automatischer Wartung.');
            return array('status'=>'current','database_bytes'=>$bytes);
        } finally {
            $sql->query("SELECT RELEASE_LOCK(CONCAT('rmd-storage-',MD5(DATABASE())))");
        }
    }
}
