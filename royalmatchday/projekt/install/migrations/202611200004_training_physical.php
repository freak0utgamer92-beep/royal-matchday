<?php
final class TrainingPhysicalMigration202611200004 {
    public static function up(DbConnection $db): void {
        self::addMissingGlobalAttributes($db);
        $sql="CREATE TABLE IF NOT EXISTS training_personal_fitness (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            team_id INT UNSIGNED NOT NULL,
            squad VARCHAR(8) NOT NULL,
            player_scope VARCHAR(8) NOT NULL,
            player_id INT UNSIGNED NOT NULL,
            kind VARCHAR(12) NOT NULL,
            start_at INT UNSIGNED NOT NULL,
            end_at INT UNSIGNED NOT NULL,
            last_day INT UNSIGNED NOT NULL DEFAULT 0,
            cancelled_at INT UNSIGNED NULL,
            PRIMARY KEY(id),
            KEY player_period(player_scope,player_id,start_at,end_at),
            KEY squad_period(team_id,squad,start_at,end_at),
            KEY due(last_day,start_at,end_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        self::query($db,$sql);
        self::query($db,"CREATE TABLE IF NOT EXISTS training_personal_fitness_day (
            period_id INT UNSIGNED NOT NULL,
            training_date DATE NOT NULL,
            freshness_delta TINYINT NOT NULL,
            fitness_delta TINYINT NOT NULL,
            reason VARCHAR(80) NOT NULL DEFAULT '',
            PRIMARY KEY(period_id,training_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    private static function query(DbConnection $db,string $sql) {
        $result=$db->connection->query($sql);
        if ($result===false) throw new RuntimeException($db->connection->error);
        return $result;
    }

    private static function addMissingGlobalAttributes(DbConnection $db): void {
        require_once dirname(__DIR__,2).'/classes/services/PlayerGlobalAttributeService.class.php';
        foreach (['spieler'=>'w_staerke','youthplayer'=>'strength'] as $table=>$rating) {
            $result=self::query($db,"SHOW COLUMNS FROM $table");
            $existing=array_column($result->fetch_all(MYSQLI_ASSOC),null,'Field');
            $result->free();
            $added=[];
            $nullable=[];
            foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $key) {
                $field=PlayerGlobalAttributeService::getDbColumnForKey($key);
                if (!isset($existing[$field])) $added[]="ADD COLUMN `$field` TINYINT(3) NULL DEFAULT NULL";
                else if ($existing[$field]['Null']!=='YES' || $existing[$field]['Default']!==null) continue;
                $nullable[]=$field;
            }
            if ($added) self::query($db,"ALTER TABLE $table ".implode(', ',$added));
            if (!$nullable) continue;
            // Existing ratings supply the starting values only when the canonical attributes do not exist yet.
            $sets=[];
            foreach ($nullable as $field) {
                $anchor=match($field) {
                    'ga_ausdauer','ga_belastbarkeit'=>'w_kondition',
                    'ga_technik','ga_passgenauigkeit','ga_passspiel_kurz','ga_passspiel_lang','ga_ballkontrolle','ga_ballannahme','ga_dribbling','ga_flankenpraezision'=>$table==='spieler'?'w_technik':$rating,
                    default=>$rating,
                };
                $sets[]="`$field`=COALESCE(`$field`,LEAST(100,GREATEST(1,COALESCE(`$anchor`,50))))";
            }
            self::query($db,"UPDATE $table SET ".implode(', ',$sets));
            $format=array_map(static fn($column)=>"MODIFY COLUMN `$column` TINYINT(3) NOT NULL DEFAULT 50",$nullable);
            self::query($db,"ALTER TABLE $table ".implode(', ',$format));
        }
    }
}
