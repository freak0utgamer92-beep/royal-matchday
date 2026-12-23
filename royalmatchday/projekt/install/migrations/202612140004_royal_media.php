<?php

return static function (DbConnection $db): void {
    MediaCenterDataService::ensureSchema($db);
    SocialFeedDataService::ensureSchema($db);
    LeagueNewsDataService::ensureSchema($db);
    $db->connection->query("CREATE TABLE IF NOT EXISTS social_feed_bookmark (
        user_id INT NOT NULL,
        post_id INT NOT NULL,
        saved_at INT UNSIGNED NOT NULL,
        PRIMARY KEY (user_id,post_id),
        KEY idx_sf_bookmark_time (user_id,saved_at,post_id),
        CONSTRAINT fk_sf_bookmark_post FOREIGN KEY (post_id) REFERENCES social_feed_post(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$db->queryRows("SHOW COLUMNS FROM league_news LIKE 'editorial_origin'")) {
        $db->connection->query("ALTER TABLE league_news ADD COLUMN editorial_origin ENUM('manual','automated') NOT NULL DEFAULT 'manual'");
    }
    if ($db->queryRows("SHOW TABLES LIKE 'competition_auto_news_log'")) {
        $db->connection->query("UPDATE league_news N JOIN competition_auto_news_log C ON C.news_ref=CONCAT('league:',N.id)
            SET N.editorial_origin='automated'");
    }
    $db->connection->query("UPDATE league_news SET editorial_origin='automated' WHERE matchday_phase LIKE 'hof|%'");
    $path = defined('JOBS_CONFIG_FILE') ? JOBS_CONFIG_FILE : BASE_FOLDER.'/admin/config/jobs.xml';
    JobConfigFileService::registerJob($path, 'mediacenter', array(
        'name'=>'Publish Royal Media articles',
        'name_de'=>'Royal Media: Artikel veröffentlichen',
        'class'=>'MediaCenterAutomationJob',
        'interval'=>'30',
        'last_ping'=>'0',
        'stop'=>'0',
        'error'=>'',
        'inittime'=>'0'
    ));
};
