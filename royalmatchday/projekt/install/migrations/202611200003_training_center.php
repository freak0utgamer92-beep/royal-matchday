<?php
final class TrainingCenterMigration202611200003 {
    public static function up(DbConnection $db): void {
        $sql = $db->connection;
        $run = static function (string $statement) use ($sql) {
            $result = $sql->query($statement);
            if ($result === false) throw new RuntimeException($sql->error);
            return $result;
        };
        $run("CREATE TABLE IF NOT EXISTS training_center_setting (
            team_id INT UNSIGNED NOT NULL, squad VARCHAR(8) NOT NULL,
            mode VARCHAR(12) NOT NULL DEFAULT 'manager', philosophy VARCHAR(16) NOT NULL DEFAULT 'balanced',
            prepare TINYINT NOT NULL DEFAULT 1, protect TINYINT NOT NULL DEFAULT 1,
            planned_at INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY(team_id,squad), KEY planning(mode,planned_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $run("CREATE TABLE IF NOT EXISTS training_center_unit (
            team_id INT UNSIGNED NOT NULL, squad VARCHAR(8) NOT NULL, training_date DATE NOT NULL, slot TINYINT UNSIGNED NOT NULL,
            due_at INT UNSIGNED NOT NULL, kind VARCHAR(32) NOT NULL, intensity TINYINT UNSIGNED NOT NULL DEFAULT 3,
            source VARCHAR(8) NOT NULL DEFAULT 'manual', locked TINYINT NOT NULL DEFAULT 0,
            state VARCHAR(12) NOT NULL DEFAULT 'planned', match_id INT UNSIGNED NOT NULL DEFAULT 0,
            executed_at INT UNSIGNED NOT NULL DEFAULT 0, effect JSON NULL, tactics JSON NULL,
            PRIMARY KEY(team_id,squad,training_date,slot), KEY due(state,due_at),
            KEY match_preparation(team_id,squad,match_id,state)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $run("CREATE TABLE IF NOT EXISTS training_center_load (
            team_id INT UNSIGNED NOT NULL, squad VARCHAR(8) NOT NULL, player_id INT UNSIGNED NOT NULL,
            training_date DATE NOT NULL, slot TINYINT UNSIGNED NOT NULL, load_points SMALLINT UNSIGNED NOT NULL,
            PRIMARY KEY(team_id,squad,training_date,slot,player_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $run("CREATE TABLE IF NOT EXISTS training_center_snapshot (
            team_id INT UNSIGNED NOT NULL, squad VARCHAR(8) NOT NULL, training_date DATE NOT NULL,
            freshness DECIMAL(5,2) NULL, fitness DECIMAL(5,2) NULL,
            PRIMARY KEY(team_id,squad,training_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $run("CREATE TABLE IF NOT EXISTS training_center_template (
            team_id INT UNSIGNED NOT NULL, squad VARCHAR(8) NOT NULL, name VARCHAR(50) NOT NULL, units JSON NOT NULL,
            PRIMARY KEY(team_id,squad,name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $columns = $run('SHOW COLUMNS FROM youthplayer');
        $existing = array_column($columns->fetch_all(MYSQLI_ASSOC), 'Field');
        $columns->free();
        foreach (['w_frische'=>'TINYINT UNSIGNED NOT NULL DEFAULT 100',
                  'w_kondition'=>'TINYINT UNSIGNED NOT NULL DEFAULT 100',
                  'verletzt'=>'TINYINT UNSIGNED NOT NULL DEFAULT 0',
                  'standard_corner'=>'TINYINT UNSIGNED NOT NULL DEFAULT 50',
                  'standard_freekick'=>'TINYINT UNSIGNED NOT NULL DEFAULT 50',
                  'standard_penalty'=>'TINYINT UNSIGNED NOT NULL DEFAULT 50'] as $column=>$definition) {
            if (!in_array($column,$existing,true)) $run("ALTER TABLE youthplayer ADD COLUMN `$column` $definition");
        }
        require_once __DIR__.'/../../classes/services/IndividualTrainingService.class.php';
        IndividualTrainingService::ensureSchema($db);
        $columns = $run("SHOW COLUMNS FROM player_individual_training LIKE 'player_scope'");
        if (!$columns->num_rows) $run("ALTER TABLE player_individual_training ADD COLUMN player_scope VARCHAR(8) NOT NULL DEFAULT 'senior',
            ADD KEY idx_training_scope_player (player_scope,player_id,status)");
        $columns->free();
        // Old slot entries can have already produced recovery, fitness, or mental effects.
        // They stay visible as historical records without entering the execution queue.
        $exists = $run("SHOW TABLES LIKE 'team_training_boost_daylog'");
        if ($exists->num_rows) {
            $run("INSERT IGNORE INTO training_center_unit
                (team_id,squad,training_date,slot,due_at,kind,source,locked,state,executed_at)
                SELECT D.team_id,IF(V.is_reserve=1,'reserve','pro'),STR_TO_DATE(D.day_stamp,'%Y%m%d'),D.slot_no,
                    D.created_at,D.unit_type,'legacy',1,'archived',D.created_at
                FROM team_training_boost_daylog D JOIN verein V ON V.id=D.team_id
                WHERE D.slot_no BETWEEN 1 AND 3 AND D.day_stamp BETWEEN 20000101 AND 20991231
                ORDER BY D.id DESC");
        }
        $exists->free();
        $exists = $run("SHOW TABLES LIKE 'team_training_auto_plan'");
        if ($exists->num_rows) {
            $run("INSERT IGNORE INTO training_center_setting(team_id,squad,mode)
                SELECT A.team_id,IF(V.is_reserve=1,'reserve','pro'),'assistant'
                FROM team_training_auto_plan A JOIN verein V ON V.id=A.team_id WHERE A.enabled=1");
        }
        $exists->free();
        if (!class_exists('JobConfigFileService')) {
            require_once __DIR__.'/../../classes/services/JobConfigFileService.class.php';
        }
        $path = __DIR__.'/../../admin/config/jobs.xml';
        $registered = JobConfigFileService::registerJob($path, 'training-center', array(
            'name'=>'Training center', 'name_de'=>'Trainingszentrale',
            'class'=>'TrainingCenterJob', 'interval'=>'5', 'last_ping'=>'', 'stop'=>'0', 'error'=>'', 'inittime'=>'0'
        ));
        if (!$registered) {
            JobConfigFileService::updateJobAttributes($path, 'training-center', array('name_de'=>'Trainingszentrale'));
        }
    }
}
