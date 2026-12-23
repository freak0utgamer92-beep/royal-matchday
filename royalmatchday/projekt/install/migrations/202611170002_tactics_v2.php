<?php
final class TacticsV2Migration202611170002 {
    public static function up(DbConnection $db): void {
        foreach (array('aufstellung'=>array('tactics_v2'),'spiel'=>array('home_tactics_v2','gast_tactics_v2'),'youthmatch'=>array('home_tactics_v2','guest_tactics_v2')) as $table=>$columns) {
            $exists=$db->connection->query("SHOW TABLES LIKE '".$table."'");
            if(!$exists->num_rows) { $exists->free(); continue; }
            $exists->free();
            foreach ($columns as $column) {
                $check=$db->connection->query("SHOW COLUMNS FROM `".$table."` LIKE '".$column."'");
                $present=$check->num_rows>0;$check->free();
                if(!$present && !$db->connection->query("ALTER TABLE `".$table."` ADD COLUMN `".$column."` MEDIUMTEXT NULL")) throw new RuntimeException('Taktikzentrale-Schema konnte nicht eingerichtet werden.');
            }
        }
    }
}
