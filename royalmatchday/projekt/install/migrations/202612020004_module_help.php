<?php
return static function (DbConnection $db): void {
    $result = $db->connection->query("CREATE TABLE IF NOT EXISTS rmd_module_help (
        module_key VARCHAR(120) PRIMARY KEY,
        instructions TEXT NOT NULL, settings TEXT NOT NULL, dependencies TEXT NOT NULL,
        troubleshooting TEXT NOT NULL, contacts TEXT NOT NULL,
        updated_by INT NOT NULL, updated_at INT UNSIGNED NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$result) throw new RuntimeException($db->connection->error);
};
