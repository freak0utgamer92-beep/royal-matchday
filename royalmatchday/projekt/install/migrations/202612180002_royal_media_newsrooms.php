<?php
return static function (DbConnection $db): void {
    require_once BASE_FOLDER.'/classes/services/MediaNewsroomService.class.php';
    $columns=[
        'media_newsroom'=>['persona_seed'=>'VARCHAR(64) NULL','country'=>"VARCHAR(80) NOT NULL DEFAULT 'International'",'room_type'=>"VARCHAR(80) NOT NULL DEFAULT 'Qualitätsmedium'",'persona_json'=>'MEDIUMTEXT NULL'],
        'media_journalist'=>['persona_seed'=>'VARCHAR(64) NULL','nationality'=>"VARCHAR(80) NOT NULL DEFAULT ''",'journalist_type'=>"VARCHAR(80) NOT NULL DEFAULT ''",'persona_json'=>'MEDIUMTEXT NULL']
    ];
    foreach($columns as $table=>$fields) foreach($fields as $field=>$definition){
        if(!$db->queryRows("SHOW COLUMNS FROM `$table` LIKE '$field'")) $db->connection->query("ALTER TABLE `$table` ADD `$field` $definition");
    }
    foreach(array_keys($columns) as $table) if(!$db->queryRows("SHOW INDEX FROM `$table` WHERE Key_name='uq_persona_seed'")) $db->connection->query("ALTER TABLE `$table` ADD UNIQUE KEY uq_persona_seed (persona_seed)");
    $db->connection->query("CREATE TABLE IF NOT EXISTS media_editorial_queue (event_key CHAR(64) PRIMARY KEY,payload MEDIUMTEXT NOT NULL,created_at INT NOT NULL,news_score INT NOT NULL DEFAULT 0,status VARCHAR(16) NOT NULL DEFAULT 'pending',article_id INT NOT NULL DEFAULT 0,reason VARCHAR(200) NOT NULL DEFAULT '',KEY idx_queue_pending(status,news_score,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS media_journalist_quality (article_id INT NOT NULL,assessment VARCHAR(40) NOT NULL,journalist_id INT NOT NULL,old_score DECIMAL(5,2) NOT NULL,new_score DECIMAL(5,2) NOT NULL,reviewed_at INT NOT NULL,PRIMARY KEY(article_id,assessment),KEY idx_journalist_history(journalist_id,reviewed_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS media_journalist_read (journalist_id INT NOT NULL,user_id INT NOT NULL,day_key DATE NOT NULL,PRIMARY KEY(journalist_id,user_id,day_key),KEY idx_media_read_day(journalist_id,day_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS media_journalist_reach (journalist_id INT NOT NULL,day_key DATE NOT NULL,PRIMARY KEY(journalist_id,day_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS media_journalist_contact (journalist_id INT NOT NULL,club_id INT NOT NULL,strength TINYINT UNSIGNED NOT NULL,updated_at INT NOT NULL,PRIMARY KEY(journalist_id,club_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS media_journalist_career (id INT AUTO_INCREMENT PRIMARY KEY,journalist_id INT NOT NULL,old_newsroom INT NOT NULL,new_newsroom INT NOT NULL,changed_at INT NOT NULL,KEY idx_media_career_journalist(journalist_id,changed_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS media_editorial_selection (article_id INT PRIMARY KEY,journalist_id INT NOT NULL,selection_score DECIMAL(5,2) NOT NULL,topic VARCHAR(40) NOT NULL,club_id INT NOT NULL,created_at INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    MediaNewsroomService::seed($db);
    if (!$db->queryRows("SHOW COLUMNS FROM social_feed_journalist LIKE 'media_journalist_id'")) $db->connection->query('ALTER TABLE social_feed_journalist ADD media_journalist_id INT NULL, ADD UNIQUE KEY uq_shared_media_journalist (media_journalist_id)');
    $db->connection->query("INSERT IGNORE INTO social_feed_journalist (name,picture,credibility,activity,enabled,media_journalist_id) SELECT LEFT(name,80),picture,credibility,50,enabled,id FROM media_journalist");
};
