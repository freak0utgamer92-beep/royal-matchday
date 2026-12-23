<?php

return static function (DbConnection $db): void {
    $columns = [
        'verein_id'=>'INT NULL',
        'mail_folder'=>"ENUM('active','archive','trash') NOT NULL DEFAULT 'active'",
        'mail_starred'=>'TINYINT(1) NOT NULL DEFAULT 0',
        'mail_pinned'=>'TINYINT(1) NOT NULL DEFAULT 0',
        'mail_trashed_at'=>'INT UNSIGNED NOT NULL DEFAULT 0',
        'mail_thread'=>'CHAR(32) CHARACTER SET ascii NULL',
        'mail_news_post'=>'INT UNSIGNED NULL',
        'mail_news_dispatch'=>'INT UNSIGNED NULL',
    ];
    $columnInfo = array_column($db->queryRows('SHOW FULL COLUMNS FROM briefe'), null, 'Field');
    $present = array_keys($columnInfo);
    $parts = [];
    if (!str_starts_with((string)($columnInfo['nachricht']['Collation'] ?? ''),'utf8mb4_')) {
        $parts[] = 'CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    }
    foreach ($columns as $name=>$definition) {
        if (!in_array($name,$present,true)) $parts[] = "ADD COLUMN `$name` $definition";
    }
    $indexes = array_column($db->queryRows('SHOW INDEX FROM briefe'), 'Key_name');
    if (!in_array('mail_inbox_folder', $indexes, true)) {
        $parts[] = 'ADD INDEX mail_inbox_folder (empfaenger_id, typ, mail_folder, gelesen, datum, id)';
    }
    if (!in_array('mail_sent_folder', $indexes, true)) {
        $parts[] = 'ADD INDEX mail_sent_folder (absender_id, typ, mail_folder, datum, id)';
    }
    if (!in_array('mail_thread_lookup', $indexes, true)) $parts[] = 'ADD INDEX mail_thread_lookup (mail_thread, datum, id)';
    if (!in_array('mail_news_unique_recipient', $indexes, true)) {
        $parts[] = 'ADD UNIQUE INDEX mail_news_unique_recipient (mail_news_post,mail_news_dispatch,empfaenger_id)';
    }
    if ($parts) $db->executeQuery('ALTER TABLE briefe ' . implode(', ', $parts));
    $db->executeQuery("CREATE TABLE IF NOT EXISTS mail_news_delivery (
        post_id INT UNSIGNED PRIMARY KEY, recipient_ceiling INT UNSIGNED NOT NULL DEFAULT 0,
        recipient_cursor INT UNSIGNED NOT NULL DEFAULT 0, finished TINYINT NOT NULL DEFAULT 0,
        started_at INT UNSIGNED NOT NULL DEFAULT 0, dispatch INT UNSIGNED NOT NULL DEFAULT 1, KEY pending (finished,post_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $newsColumns = array_column($db->queryRows('SHOW COLUMNS FROM mail_news_delivery'),'Field');
    if (!in_array('dispatch',$newsColumns,true)) $db->executeQuery('ALTER TABLE mail_news_delivery ADD COLUMN dispatch INT UNSIGNED NOT NULL DEFAULT 1');
    $db->executeQuery("CREATE TABLE IF NOT EXISTS mail_draw_delivery (
        show_id BIGINT UNSIGNED NOT NULL, delivery ENUM('preview','result') NOT NULL,
        PRIMARY KEY (show_id,delivery)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->executeQuery("CREATE TABLE IF NOT EXISTS mail_user_preference (
        user_id INT NOT NULL, category VARCHAR(16) CHARACTER SET ascii NOT NULL, enabled TINYINT(1) NOT NULL,
        PRIMARY KEY (user_id,category), FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->executeQuery('INSERT IGNORE INTO mail_news_delivery (post_id,started_at) VALUES (0,UNIX_TIMESTAMP())');
};
