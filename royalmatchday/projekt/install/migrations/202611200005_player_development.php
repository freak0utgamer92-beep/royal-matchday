<?php

final class PlayerDevelopmentMigration202611200005 {
    public static function up(DbConnection $db): void {
        foreach (['spieler','youthplayer'] as $table) {
            $sql="SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table'";
            $result=self::query($db,$sql);
            $existing=array_column($result->fetch_all(MYSQLI_ASSOC),'COLUMN_NAME');
            $result->free();
            foreach (['potenzial','ga_passspiel_kurz','ga_schnelligkeit'] as $required) {
                if (!in_array($required,$existing,true)) throw new RuntimeException("Fehlende Spielerspalte $table.$required. Zuerst Migration 202611200004 ausführen.");
            }
            if (!in_array('development_phase1',$existing,true)) self::query($db,"ALTER TABLE $table ADD COLUMN development_phase1 JSON NULL");
        }
        $result=self::query($db,"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('spieler','youthplayer','core_player_development_run') AND ENGINE='InnoDB'");
        $ready=(int)$result->fetch_row()[0]===3;
        $result->free();
        if (!$ready) throw new RuntimeException('Spielertabellen und Entwicklungsprotokoll müssen für transaktionale Änderungen InnoDB verwenden.');
    }

    private static function query(DbConnection $db,string $sql) {
        $result=$db->connection->query($sql);
        if ($result===false) throw new RuntimeException($db->connection->error);
        return $result;
    }
}
