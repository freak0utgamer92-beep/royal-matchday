<?php

return static function (DbConnection $db): void {
    $q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
    if (!$q("SHOW TABLES LIKE 'rmd_evolution_maintenance'") && $q("SELECT I.player_id FROM rmd_evolution_event E JOIN rmd_evolution_item I
        ON I.cycle_id=E.cycle_id AND I.phase=E.phase WHERE E.status='applying' AND I.outcome IS NOT NULL LIMIT 1")) {
        throw new RuntimeException('Ein laufendes Entwicklungsupdate der bisherigen Version muss vor der Migration abgeschlossen werden.');
    }
    if (!$q("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='rmd_evolution_item' AND COLUMN_NAME='sealed'")) {
        $q('ALTER TABLE rmd_evolution_item ADD COLUMN sealed TINYINT NOT NULL DEFAULT 0');
    }
    $q("CREATE TABLE IF NOT EXISTS rmd_evolution_schedule (
        cycle_id INT UNSIGNED NOT NULL, phase VARCHAR(12) NOT NULL,
        mode VARCHAR(12) NOT NULL DEFAULT 'automatic', approved_at BIGINT NOT NULL DEFAULT 0,
        approved_by INT UNSIGNED NOT NULL DEFAULT 0, planned_at BIGINT NOT NULL DEFAULT 0,
        deadline_at BIGINT NOT NULL DEFAULT 0, updated_at BIGINT NOT NULL DEFAULT 0,
        stage VARCHAR(16) NOT NULL DEFAULT 'waiting', blockers JSON DEFAULT NULL,
        total INT UNSIGNED NOT NULL DEFAULT 0, processed INT UNSIGNED NOT NULL DEFAULT 0,
        packages INT UNSIGNED NOT NULL DEFAULT 0, checked INT UNSIGNED NOT NULL DEFAULT 0,
        failures INT UNSIGNED NOT NULL DEFAULT 0, announced_for BIGINT NOT NULL DEFAULT 0,
        PRIMARY KEY(cycle_id,phase)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q("CREATE TABLE IF NOT EXISTS rmd_evolution_maintenance (
        id TINYINT PRIMARY KEY, cycle_id INT UNSIGNED NOT NULL DEFAULT 0,
        phase VARCHAR(12) NOT NULL DEFAULT '', opened_at BIGINT NOT NULL DEFAULT 0,
        released_at BIGINT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q('INSERT IGNORE INTO rmd_evolution_maintenance(id) VALUES(1)');
    $q("CREATE TABLE IF NOT EXISTS rmd_evolution_activity (
        name VARCHAR(64) CHARACTER SET ascii PRIMARY KEY, kind VARCHAR(80) NOT NULL, started_at BIGINT NOT NULL,
        KEY activity_started(started_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q("CREATE TABLE IF NOT EXISTS rmd_evolution_restore (
        cycle_id INT UNSIGNED NOT NULL, phase VARCHAR(12) NOT NULL, scope VARCHAR(6) NOT NULL,
        player_id INT UNSIGNED NOT NULL, target_scope VARCHAR(6) NOT NULL, target_id INT UNSIGNED NOT NULL,
        run_id BIGINT UNSIGNED NOT NULL, before_json JSON NOT NULL, after_json JSON NOT NULL,
        verified TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY(cycle_id,phase,scope,player_id), KEY pending_verification(cycle_id,phase,verified)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q("UPDATE rmd_evolution_event SET status='ready' WHERE status='applying'
        AND NOT EXISTS (SELECT 1 FROM rmd_evolution_schedule S WHERE S.cycle_id=rmd_evolution_event.cycle_id AND S.phase=rmd_evolution_event.phase)");
    $q("UPDATE core_job_state SET next_run_at=0 WHERE job_id='rmd-season-preflight'
        AND status<>'running' AND policy_overridden=0");
};
