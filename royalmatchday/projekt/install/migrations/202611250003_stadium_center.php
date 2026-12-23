<?php
return static function (DbConnection $db): void {
    require_once dirname(__DIR__, 2) . '/classes/services/StadiumFinalHostingService.class.php';
    StadiumFinalHostingService::ensureSchema($db);
    $db->connection->query("CREATE TABLE IF NOT EXISTS stadium_center_layout (
        stadium_id INT NOT NULL PRIMARY KEY,
        image VARCHAR(128) DEFAULT NULL,
        opened_year SMALLINT UNSIGNED DEFAULT NULL,
        blocks JSON DEFAULT NULL,
        markers JSON DEFAULT NULL,
        show_labels TINYINT UNSIGNED NOT NULL DEFAULT 1,
        revision INT UNSIGNED NOT NULL DEFAULT 0,
        CONSTRAINT fk_stadium_center_layout_stadion FOREIGN KEY(stadium_id) REFERENCES stadion(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $schema = $db->connection->query("SHOW COLUMNS FROM stadium_construction LIKE 'center_block_id'");
    $exists = $schema->num_rows > 0;
    $schema->free();
    if (!$exists) $db->connection->query("ALTER TABLE stadium_construction ADD COLUMN center_block_id VARCHAR(32) DEFAULT NULL");
    foreach (['p_steh','p_sitz','p_haupt_steh','p_haupt_sitz','p_vip'] as $column) {
        $result = $db->connection->query("SHOW COLUMNS FROM stadium_construction WHERE Field = '$column'");
        $definition = $result->fetch_assoc();
        $result->free();
        if (str_contains($definition['Type'] ?? '', 'unsigned')) {
            $db->connection->query("ALTER TABLE stadium_construction MODIFY COLUMN $column INT NOT NULL DEFAULT 0");
        }
    }
};
