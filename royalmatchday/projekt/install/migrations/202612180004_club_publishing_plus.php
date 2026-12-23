<?php
return static function (DbConnection $db): void {
    $db->connection->query("CREATE TABLE IF NOT EXISTS club_news_community_template (id INT AUTO_INCREMENT PRIMARY KEY, creator_user_id INT NOT NULL, club_id INT NOT NULL, name VARCHAR(180) NOT NULL, description VARCHAR(500) NOT NULL, format VARCHAR(24) NOT NULL, document_json MEDIUMTEXT NOT NULL, created_at INT NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'published', KEY idx_community_status(status,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS club_news_community_interaction (template_id INT NOT NULL,user_id INT NOT NULL, rating TINYINT NOT NULL DEFAULT 0,favorite TINYINT NOT NULL DEFAULT 0,report_reason VARCHAR(500) NOT NULL DEFAULT '',adopted INT NOT NULL DEFAULT 0,PRIMARY KEY(template_id,user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS club_news_studio_share (news_id INT NOT NULL,user_id INT NOT NULL,share_day DATE NOT NULL,PRIMARY KEY(news_id,user_id,share_day)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
