<?php
return static function (DbConnection $db): void {
    $definitions = [
        "CREATE TABLE IF NOT EXISTS staff_center_role (
            role_code VARCHAR(40) PRIMARY KEY, enabled TINYINT NOT NULL DEFAULT 1,
            min_salary INT UNSIGNED NOT NULL, max_salary INT UNSIGNED NOT NULL,
            weights JSON NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS staff_center_settings (
            setting VARCHAR(40) PRIMARY KEY, value VARCHAR(255) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS staff_center_task (
            team_id INT UNSIGNED NOT NULL, task VARCHAR(40) NOT NULL, staff_id INT UNSIGNED NOT NULL,
            mode VARCHAR(15) NOT NULL, rules JSON NULL, PRIMARY KEY(team_id,task)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS staff_center_watch (
            team_id INT UNSIGNED NOT NULL, staff_id INT UNSIGNED NOT NULL, PRIMARY KEY(team_id,staff_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS staff_center_log (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, team_id INT UNSIGNED NOT NULL,
            staff_id INT UNSIGNED NOT NULL DEFAULT 0, event VARCHAR(40) NOT NULL, detail VARCHAR(500) NOT NULL,
            event_at INT UNSIGNED NOT NULL, event_key VARCHAR(100) NULL,
            UNIQUE KEY team_event (team_id,event_key), KEY club_recent(team_id,id), KEY staff_history(staff_id,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS staff_center_board (
            team_id INT UNSIGNED NOT NULL, role VARCHAR(24) NOT NULL, name VARCHAR(90) NOT NULL,
            portrait VARCHAR(200) NOT NULL DEFAULT '', PRIMARY KEY(team_id,role)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    $connection = $db->connection;
    $connection->query("CREATE TABLE IF NOT EXISTS staff_member (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, position VARCHAR(40) NOT NULL,
        team_id INT NOT NULL DEFAULT 0, status ENUM('market','active') NOT NULL DEFAULT 'market',
        name VARCHAR(60) NOT NULL, nationality VARCHAR(30) NOT NULL DEFAULT '', age TINYINT NOT NULL DEFAULT 0,
        strength TINYINT NOT NULL DEFAULT 0, tactics TINYINT NOT NULL DEFAULT 50, experience TINYINT NOT NULL DEFAULT 50,
        organization TINYINT NOT NULL DEFAULT 50, marketing TINYINT NOT NULL DEFAULT 50,
        sales TINYINT NOT NULL DEFAULT 50, trend TINYINT NOT NULL DEFAULT 50, efficiency TINYINT NOT NULL DEFAULT 50,
        salary_weekly_base INT NOT NULL DEFAULT 0, contract_seasons_total TINYINT NOT NULL DEFAULT 1,
        contract_seasons_remaining TINYINT NOT NULL DEFAULT 0, last_salary_week INT NOT NULL DEFAULT 0,
        created_at INT NOT NULL DEFAULT 0, INDEX idx_staff_team_pos_status(team_id,position,status), INDEX idx_staff_status(status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $connection->query("CREATE TABLE IF NOT EXISTS staff_hire_cooldown (
        team_id INT PRIMARY KEY, cooldown_until_ts INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $connection->query("CREATE TABLE IF NOT EXISTS staff_dismissal_log (
        team_id INT NOT NULL, position VARCHAR(40) NOT NULL, season_id INT NOT NULL,
        dismissed_ts INT NOT NULL DEFAULT 0, PRIMARY KEY(team_id,position,season_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $connection->query('ALTER TABLE staff_dismissal_log MODIFY position VARCHAR(40) NOT NULL');
    foreach (['tactics','experience','organization','marketing','sales','trend','efficiency'] as $column) {
        if (!$connection->query("SHOW COLUMNS FROM staff_member LIKE '$column'")->fetch_row()) {
            $connection->query("ALTER TABLE staff_member ADD COLUMN $column TINYINT NOT NULL DEFAULT 50");
        }
    }
    $connection->query('ALTER TABLE staff_member MODIFY position VARCHAR(40) NOT NULL');
    if (!$connection->query("SHOW COLUMNS FROM staff_member LIKE 'contract_salary_season'")->fetch_row()) {
        $connection->query('ALTER TABLE staff_member ADD COLUMN contract_salary_season INT UNSIGNED NULL');
    }
    if (!$connection->query("SHOW COLUMNS FROM staff_member LIKE 'staff_center_season'")->fetch_row()) {
        $connection->query('ALTER TABLE staff_member ADD COLUMN staff_center_season INT UNSIGNED NOT NULL DEFAULT 0');
    }
    if (!$connection->query("SHOW COLUMNS FROM staff_member LIKE 'market_show_until'")->fetch_row()) {
        $connection->query('ALTER TABLE staff_member ADD COLUMN market_show_until INT UNSIGNED NOT NULL DEFAULT 0');
    }
    foreach ($definitions as $sql) $connection->query($sql);
    $catalog = require BASE_FOLDER.'/content/staff-center-catalog.php';
    $insert = $connection->prepare('INSERT IGNORE INTO staff_center_role(role_code,min_salary,max_salary) VALUES (?,?,?)');
    foreach ($catalog['positions'] as $code=>[,,$min,$max]) $insert->execute([$code,$min,$max]);
    $insert->close();
    $connection->query("INSERT IGNORE INTO staff_center_settings VALUES
        ('enabled','1'),('automation','1'),('development','1'),('market_size','100'),
        ('small_limit','12'),('medium_limit','24'),('large_limit','36'),('minimum_reserve','0')");
};

