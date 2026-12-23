<?php
/** Versioned profile schema migration, loaded by the AdminCenter runner independently of install/. */
class PlayerProfileSettingsMigration202611090002 {
    public static function up($db) {
        $queries=array(
            "CREATE TABLE IF NOT EXISTS player_profile_settings (setting_key VARCHAR(80) NOT NULL PRIMARY KEY,setting_value TEXT NOT NULL,updated_at INT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS player_profile_field_settings (field_key VARCHAR(80) NOT NULL PRIMARY KEY,section_key VARCHAR(40) NOT NULL,is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 1,visibility VARCHAR(12) NOT NULL DEFAULT 'own',sort_order INT UNSIGNED NOT NULL DEFAULT 0,overview_enabled TINYINT UNSIGNED NOT NULL DEFAULT 1,layout_column TINYINT UNSIGNED NOT NULL DEFAULT 0,updated_at INT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        foreach($queries as$sql)if(!$db->connection->query($sql))throw new RuntimeException('Spielerprofil-Konfiguration konnte nicht angelegt werden.');
        $cfg=PlayerProfilePolicyService::defaults();$now=time();
        $db->connection->begin_transaction();
        try{
            $s=$db->connection->prepare('INSERT IGNORE INTO player_profile_settings (setting_key,setting_value,updated_at) VALUES (?,?,?)');
            foreach($cfg['settings']as$key=>$value){$s->bind_param('ssi',$key,$value,$now);if(!$s->execute())throw new RuntimeException('Profil-Standardwerte konnten nicht gespeichert werden.');}$s->close();
            $s=$db->connection->prepare('INSERT IGNORE INTO player_profile_field_settings (field_key,section_key,is_enabled,visibility,sort_order,overview_enabled,layout_column,updated_at) VALUES (?,?,?,?,?,?,?,?)');
            foreach($cfg['fields']as$key=>$f){$section=$f['section_key'];$enabled=(int)$f['is_enabled'];$scope=$f['visibility'];$order=(int)$f['sort_order'];$overview=(int)$f['overview_enabled'];$column=(int)$f['layout_column'];$s->bind_param('ssisiiii',$key,$section,$enabled,$scope,$order,$overview,$column,$now);if(!$s->execute())throw new RuntimeException('Profil-Feldregeln konnten nicht gespeichert werden.');}$s->close();$db->connection->commit();
        }catch(Throwable $e){$db->connection->rollback();throw $e;}
    }
}
