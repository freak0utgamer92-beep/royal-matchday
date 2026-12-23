<?php
/** Additive follow-up: preserve the checksum and data of migration 202611170002. */
final class TacticsV2QualityMigration202611180001 {
    public static function up(DbConnection $db): void {
        $definitions=array('aufstellung'=>array('tactics_v2'),'spiel'=>array('home_tactics_v2','gast_tactics_v2'),'youthmatch'=>array('home_tactics_v2','guest_tactics_v2'));
        foreach($definitions as $table=>$columns) {
            $r=$db->connection->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$table."'");
            $metadata=$r->fetch_assoc();$r->free();
            if(!$metadata){if($table==='youthmatch')continue;throw new RuntimeException('Fehlende Kerntabelle: '.$table.'. Keine Taktikdaten gelöscht.');}
            if(strtoupper((string)$metadata['ENGINE'])!=='INNODB')throw new RuntimeException('InnoDB erforderlich: '.$table.'. Keine automatische Tabellenkonvertierung.');
            foreach($columns as $column) {
                $r=$db->connection->query("SELECT DATA_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$table."' AND COLUMN_NAME='".$column."'");
                $field=$r->fetch_assoc();$r->free();
                if(!$field)$db->connection->query('ALTER TABLE `'.$table.'` ADD COLUMN `'.$column.'` MEDIUMTEXT NULL');
                elseif(!in_array(strtolower((string)$field['DATA_TYPE']),array('text','mediumtext','longtext'),true) || $field['IS_NULLABLE']!=='YES')throw new RuntimeException('Unerwarteter Typ/NULL-Status: '.$table.'.'.$column.'. Bestehende Inhalte bleiben erhalten; Schema gezielt prüfen.');
            }
        }
        $db->connection->query("CREATE TABLE IF NOT EXISTS `match_live_change_log` (
            `id` int NOT NULL AUTO_INCREMENT,`match_id` int NOT NULL,`minute` smallint NOT NULL DEFAULT 0,
            `active_home` enum('0','1') NOT NULL DEFAULT '1',`manager_user_id` int NOT NULL DEFAULT 0,
            `offensive_before` tinyint NOT NULL DEFAULT 0,`offensive_after` tinyint NOT NULL DEFAULT 0,
            `longpasses_before` enum('0','1') NOT NULL DEFAULT '0',`longpasses_after` enum('0','1') NOT NULL DEFAULT '0',
            `counter_before` enum('0','1') NOT NULL DEFAULT '0',`counter_after` enum('0','1') NOT NULL DEFAULT '0',
            `created_ts` int NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_match_live_change_lookup` (`match_id`,`active_home`,`minute`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
        $r=$db->connection->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='match_live_change_log'");$row=$r->fetch_assoc();$r->free();
        if(!$row || strtoupper((string)$row['ENGINE'])!=='INNODB')throw new RuntimeException('Live-Änderungsprotokoll benötigt InnoDB.');
        $required=array('id','match_id','minute','active_home','manager_user_id','offensive_before','offensive_after','longpasses_before','longpasses_after','counter_before','counter_after','created_ts');
        $r=$db->connection->query('SHOW COLUMNS FROM `match_live_change_log`');$present=array();while($field=$r->fetch_assoc())$present[]=$field['Field'];$r->free();
        if(array_diff($required,$present))throw new RuntimeException('Unvollständiges Live-Änderungsprotokoll; vorhandene Daten bleiben erhalten.');
    }
}
