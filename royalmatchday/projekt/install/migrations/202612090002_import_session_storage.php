<?php

return static function (DbConnection $db): void {
    $column = RmdSpotlightService::query($db,
        "SELECT DATA_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'session' AND COLUMN_NAME = 'session_data'")[0] ?? [];
    $type = strtolower((string) ($column['DATA_TYPE'] ?? ''));
    if (in_array($type, ['mediumtext', 'longtext'], true)) {
        return;
    }
    if ($type !== 'text') {
        throw new RuntimeException('Unerwarteter Datentyp für session.session_data. Die Sitzungstabelle wurde nicht geändert.');
    }
    RmdSpotlightService::query($db, 'ALTER TABLE `session` MODIFY COLUMN `session_data` MEDIUMTEXT DEFAULT NULL');
};
