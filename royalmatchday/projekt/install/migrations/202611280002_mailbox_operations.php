<?php

return static function (DbConnection $db): void {
    $tables = [
        'mail_draft' => "user_id INT PRIMARY KEY, content JSON NULL, revision INT UNSIGNED NOT NULL DEFAULT 1",
        'mail_block' => "user_id INT NOT NULL, blocked_id INT NOT NULL, PRIMARY KEY (user_id, blocked_id)",
        'mail_report' => "id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, reporter_id INT NOT NULL, message_id INT NOT NULL,
            sender_id INT NOT NULL, subject VARCHAR(255) NOT NULL, body TEXT NOT NULL, reason VARCHAR(500) NOT NULL,
            created_at INT UNSIGNED NOT NULL, resolved_at INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY one_report (reporter_id,message_id), KEY review (resolved_at,id)",
        'mail_campaign' => "id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, admin_id INT NOT NULL, subject VARCHAR(50) NOT NULL,
            body TEXT NOT NULL, target VARCHAR(20) NOT NULL, target_value VARCHAR(255) NOT NULL, priority VARCHAR(12) NOT NULL,
            confirm_read TINYINT NOT NULL DEFAULT 0, created_at INT UNSIGNED NOT NULL, recipient_ceiling INT UNSIGNED NOT NULL,
            recipient_cursor INT UNSIGNED NOT NULL DEFAULT 0, finished TINYINT NOT NULL DEFAULT 0, KEY pending (finished,id)",
        'mail_campaign_receipt' => "message_id INT PRIMARY KEY, campaign_id BIGINT UNSIGNED NOT NULL,
            user_id INT NOT NULL, confirmed_at INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY delivery (campaign_id,user_id)",
        'mail_link' => 'message_id INT PRIMARY KEY, target VARCHAR(45) CHARACTER SET ascii NOT NULL',
        'mail_event_template' => 'category VARCHAR(16) PRIMARY KEY, enabled TINYINT NOT NULL, subject_format VARCHAR(160) NOT NULL, body_format TEXT NOT NULL',
        'mail_routine' => "user_id INT PRIMARY KEY, cadence ENUM('daily','weekly','individual','none') NOT NULL",
        'mail_deadline_reminder' => 'message_id INT PRIMARY KEY, FOREIGN KEY (message_id) REFERENCES briefe(id) ON DELETE CASCADE',
        'mail_news_options' => 'post_id INT UNSIGNED PRIMARY KEY, options JSON NOT NULL',
        'mail_news_ack' => 'message_id INT PRIMARY KEY,user_id INT NOT NULL,confirmed_at INT UNSIGNED NOT NULL DEFAULT 0',
        'mail_domain_delivery' => 'event_id BIGINT UNSIGNED PRIMARY KEY',
        'mail_operation_config' => "id TINYINT PRIMARY KEY, trash_days SMALLINT UNSIGNED NOT NULL DEFAULT 0",
    ];
    foreach ($tables as $name=>$columns) {
        $db->executeQuery("CREATE TABLE IF NOT EXISTS $name ($columns) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!$db->queryRows("SHOW COLUMNS FROM mail_news_delivery LIKE 'delivery_options'")) {
        $db->executeQuery('ALTER TABLE mail_news_delivery ADD COLUMN delivery_options JSON NULL');
    }
    $targetColumn = $db->queryRows("SHOW COLUMNS FROM mail_campaign LIKE 'target_value'")[0] ?? [];
    if (($targetColumn['Type'] ?? '') !== 'varchar(255)') $db->executeQuery('ALTER TABLE mail_campaign MODIFY target_value VARCHAR(255) NOT NULL');
    $indexes = $db->queryRows("SHOW INDEX FROM briefe WHERE Key_name='mail_trash_expiry'");
    if (!$indexes) $db->executeQuery('ALTER TABLE briefe ADD INDEX mail_trash_expiry (mail_folder,mail_trashed_at)');
    $db->executeQuery('INSERT IGNORE INTO mail_operation_config (id) VALUES (1)');
};
