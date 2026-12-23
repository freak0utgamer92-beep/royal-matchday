<?php
return static function (DbConnection $db): void {
    $statements = [
        "CREATE TABLE IF NOT EXISTS public_site_revisions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, post_id INT UNSIGNED NOT NULL,
            editor_id INT UNSIGNED NOT NULL, saved_at INT UNSIGNED NOT NULL, snapshot MEDIUMTEXT NOT NULL,
            INDEX public_revision_post (post_id,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS public_site_autosaves (
            editor_id INT UNSIGNED NOT NULL, post_id INT UNSIGNED NOT NULL,
            saved_at INT UNSIGNED NOT NULL, payload MEDIUMTEXT NOT NULL,
            PRIMARY KEY (editor_id,post_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS public_site_invites (
            digest CHAR(64) NOT NULL PRIMARY KEY, label VARCHAR(100) NOT NULL,
            expires_at INT UNSIGNED NOT NULL, remaining INT UNSIGNED NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS public_site_activation (
            user_id INT UNSIGNED NOT NULL PRIMARY KEY, digest CHAR(64) NOT NULL UNIQUE,
            expires_at INT UNSIGNED NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS public_site_beta_users (
            user_id INT UNSIGNED NOT NULL PRIMARY KEY
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS public_site_claims (
            user_id INT UNSIGNED NOT NULL PRIMARY KEY, club_id INT UNSIGNED NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS public_site_subscribers (
            email VARCHAR(190) NOT NULL PRIMARY KEY, topics TINYINT UNSIGNED NOT NULL,
            confirm_hash CHAR(64) UNIQUE, unsubscribe_hash CHAR(64) NOT NULL UNIQUE,
            created_at INT UNSIGNED NOT NULL, confirmed_at INT UNSIGNED NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS public_site_rate_limits (
            scope_key CHAR(64) NOT NULL PRIMARY KEY, bucket INT UNSIGNED NOT NULL,
            attempts INT UNSIGNED NOT NULL, INDEX public_limit_cleanup(bucket)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS public_site_post_details (
            post_id INT UNSIGNED PRIMARY KEY, forum_url VARCHAR(500) NOT NULL DEFAULT '',
            archived TINYINT(1) NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS public_site_media_details (
            media_id INT UNSIGNED PRIMARY KEY, alt_text VARCHAR(180) NOT NULL DEFAULT '',
            description VARCHAR(500) NOT NULL DEFAULT '', position_x TINYINT UNSIGNED NOT NULL DEFAULT 50,
            position_y TINYINT UNSIGNED NOT NULL DEFAULT 50
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ];
    foreach ($statements as $sql) {
        if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
    }
    $job = ['id'=>'publicsite','name'=>'Publish scheduled website posts','name_de'=>'Geplante Website-Beiträge veröffentlichen',
        'class'=>'PublishPublicWebsitePostsJob','interval'=>'1','last_ping'=>'0','stop'=>'0','error'=>'','inittime'=>'0'];
    $path = BASE_FOLDER.'/admin/config/jobs.xml';
    $file = fopen($path,'c+');
    if (!$file || !flock($file,LOCK_EX)) throw new RuntimeException('Die Job-Konfiguration ist nicht beschreibbar.');
    try {
        $xml = simplexml_load_string(stream_get_contents($file));
        if (!$xml) throw new RuntimeException('Die Job-Konfiguration ist ungültig.');
        if (!$xml->xpath('//job[@id="publicsite"]')) {
            $entry = $xml->addChild('job');
            foreach ($job as $key=>$value) $entry->addAttribute($key,$value);
            $contents = $xml->asXML();
            if (!$contents || !rewind($file) || !ftruncate($file,0) || fwrite($file,$contents)!==strlen($contents)) {
                throw new RuntimeException('Der Veröffentlichungsjob konnte nicht registriert werden.');
            }
            fflush($file);
        }
    } finally {
        fclose($file);
    }
};

