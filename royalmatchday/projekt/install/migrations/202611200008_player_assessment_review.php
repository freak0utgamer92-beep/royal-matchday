<?php

final class PlayerAssessmentReviewMigration202611200008 {
    public static function up(DbConnection $db): void {
        $tables=[
            'player_assessment_review'=>"(case_key VARCHAR(32) PRIMARY KEY, revision CHAR(64) NOT NULL,
                status VARCHAR(16) NOT NULL, draft JSON NULL, admin_id INT UNSIGNED NOT NULL,
                updated_at INT UNSIGNED NOT NULL, KEY review_status (status, updated_at))",
            'player_assessment_review_log'=>"(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, case_key VARCHAR(32) NOT NULL,
                player_scope VARCHAR(12) NOT NULL, player_id INT UNSIGNED NOT NULL, admin_id INT UNSIGNED NOT NULL,
                admin_name VARCHAR(120) NOT NULL, action VARCHAR(16) NOT NULL, mode VARCHAR(12) NOT NULL,
                reason VARCHAR(1000) NOT NULL, data JSON NOT NULL, reverted_log_id BIGINT UNSIGNED NULL,
                created_at INT UNSIGNED NOT NULL, UNIQUE KEY one_reversal (reverted_log_id),
                KEY case_history (case_key,id), KEY player_history (player_scope,player_id,id), KEY action_history (action,id))",
        ];
        foreach ($tables as $name=>$definition) {
            if (!$db->connection->query("CREATE TABLE IF NOT EXISTS $name $definition ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
                throw new RuntimeException($db->connection->error);
            }
        }
    }
}
