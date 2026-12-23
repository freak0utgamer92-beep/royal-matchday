<?php
require_once __DIR__.'/OfficeTicketDesignService.class.php';

final class OfficeVisualService {
    public const MIGRATION = '202611200001';
    private const COLUMNS = [
        'header_picture' => "VARCHAR(80) NOT NULL DEFAULT ''",
        'focus_x' => 'TINYINT UNSIGNED NOT NULL DEFAULT 50',
        'focus_y' => 'TINYINT UNSIGNED NOT NULL DEFAULT 50',
    ];

    public static function ready($db): bool {
        try {
            $columns = array_column($db->connection->query('SHOW COLUMNS FROM office_ticket_design')->fetch_all(MYSQLI_ASSOC), 'Field');
            return !array_diff(array_keys(self::COLUMNS), $columns);
        } catch (mysqli_sql_exception $error) {
            if ((int)$error->getCode() !== 1146) {
                error_log('Office visual schema: '.$error->getMessage());
            }
            return false;
        }
    }

    public static function migrate($db): void {
        // Schema changes run only inside a database migration, never during normal page requests.
        if (DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return;
        OfficeTicketDesignService::migrate($db);
        $columns = array_column($db->connection->query('SHOW COLUMNS FROM office_ticket_design')->fetch_all(MYSQLI_ASSOC), 'Field');
        foreach (array_diff_key(self::COLUMNS, array_flip($columns)) as $column => $type) {
            $db->connection->query('ALTER TABLE office_ticket_design ADD COLUMN '.$column.' '.$type);
        }
    }

    public static function rows($db, array $ids): array {
        $ids = array_unique(array_filter(array_map('intval', $ids)));
        if (!$ids) return [];
        if (!self::ready($db)) return OfficeTicketDesignService::rows($db, $ids);
        $result = $db->connection->query('SELECT club_id,variant,picture,header_picture,focus_x,focus_y FROM office_ticket_design WHERE club_id IN ('.implode(',', $ids).')');
        return array_column($result->fetch_all(MYSQLI_ASSOC), null, 'club_id');
    }

    public static function localImage(string $folder, string $file, string $context): string {
        $url = OfficeTicketDesignService::imagePath($folder, $file, $context);
        return $url && is_file(dirname(__DIR__, 2).'/uploads/'.$folder.'/'.$file) ? $url : '';
    }

    public static function position($value): int {
        return max(0, min(100, is_scalar($value) && is_numeric($value) ? (int)$value : 50));
    }

    public static function header(array $design, string $stadium, string $club, string $context): string {
        return self::localImage('office-tickets', $design['header_picture']??'', $context)
            ?: self::localImage('stadium', $stadium, $context)
            ?: self::localImage('club', $club, $context)
            ?: OfficeTicketDesignService::background(['variant'=>'standard'], '', $context);
    }

    public static function ticket(array $design, string $stadium, string $context): string {
        return self::localImage('office-tickets', ($design['variant']??'')==='custom' ? ($design['picture']??'') : '', $context)
            ?: self::localImage('stadium', $stadium, $context)
            ?: OfficeTicketDesignService::background(['variant'=>'standard'], '', $context);
    }

    public static function saveHeader($db, int $club, ?array $upload, bool $reset): void {
        if (!$reset && (!$upload || ($upload['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)) return;
        $row = self::rows($db, [$club])[$club]??[];
        $new = $reset ? '' : OfficeTicketDesignService::upload($upload);
        try {
            $statement = $db->connection->prepare("INSERT INTO office_ticket_design (club_id,variant,header_picture) VALUES (?,'stadium',?) ON DUPLICATE KEY UPDATE header_picture=?");
            $statement->bind_param('iss', $club, $new, $new);
            $statement->execute();
        } catch (Throwable $error) {
            self::remove($new);
            throw $error;
        }
        self::remove($row['header_picture']??'');
    }

    private static function remove(string $file): void {
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|webp)$/D', $file)) return;
        $path = dirname(__DIR__, 2).'/uploads/office-tickets/'.$file;
        if (is_file($path) && !is_link($path)) unlink($path);
    }
}
