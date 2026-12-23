<?php

final class FanshopMediaService {
    private const MAX_BYTES = 2 * 1024 * 1024;
    private const FORMATS = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
    ];

    public static function ready(DbConnection $db): bool {
        return DatabaseMigrationService::isMigrationApplied($db, '202611260010');
    }

    public static function revisions(DbConnection $db, int $club, bool $headerOnly): array {
        $filter = $headerOnly ? ' AND product_id=0' : '';
        return array_column(MerchandisingService::rows($db,
            "SELECT product_id,revision FROM fanshop_club_media WHERE club_id=$club$filter"), 'revision', 'product_id');
    }

    public static function save(DbConnection $db, int $club, int $manager, int $product, bool $remove, array $file): void {
        if (!self::ready($db)) {
            throw new BusinessRuleException('Eigene Fanshop-Bilder sind derzeit nicht verfügbar.');
        }
        if ($product !== 0 && !in_array($product, array_map('intval', array_column(
            FanshopDataService::getActiveProducts($db, null, $club, true), 'id')), true)) {
            throw new BusinessRuleException('Dieser Fanshop-Artikel ist für deinen Verein nicht verfügbar.');
        }

        if (!$remove) {
            [$mime, $image] = self::validateImage($file);
            $revision = bin2hex(random_bytes(12));
        }

        $db->connection->begin_transaction();
        try {
            CampusCenterService::lockClub($db, $club, $manager);
            if ($remove) {
                $sql = 'DELETE FROM fanshop_club_media WHERE club_id=? AND product_id=?';
                $values = [$club, $product];
            } else {
                $sql = 'INSERT INTO fanshop_club_media (club_id,product_id,mime,revision,image) VALUES (?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE mime=VALUES(mime),revision=VALUES(revision),image=VALUES(image)';
                $values = [$club, $product, $mime, $revision, $image];
            }
            $stmt = $db->connection->prepare($sql);
            try {
                $stmt->execute($values);
            } finally {
                $stmt->close();
            }
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    private static function validateImage(array $file): array {
        $path = $file['tmp_name'] ?? null;
        $size = $file['size'] ?? 0;
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)
            || !is_int($size) || $size < 1 || $size > self::MAX_BYTES) {
            throw new BusinessRuleException('Bitte wähle ein Bild mit höchstens 2 MB.');
        }
        $details = @getimagesize($path);
        $mime = self::FORMATS[$details[2] ?? 0] ?? null;
        if (!$mime || (new finfo(FILEINFO_MIME_TYPE))->file($path) !== $mime) {
            throw new BusinessRuleException('Erlaubt sind nur Bilder im Format JPG, PNG oder WebP.');
        }
        [$width,$height] = $details;
        if ($width < 1 || $height < 1 || $width > 4096 || $height > 4096 || $width * $height > 12000000) {
            throw new BusinessRuleException('Das Bild darf höchstens 4.096 Pixel je Seite und insgesamt 12 Megapixel haben.');
        }
        $image = file_get_contents($path);
        if ($image === false || strlen($image) !== $size) {
            throw new BusinessRuleException('Das Bild konnte nicht gelesen werden.');
        }
        return [$mime, $image];
    }

    public static function read(DbConnection $db, int $club, int $product, string $revision, int $manager): ?array {
        if (!preg_match('/\A[a-f0-9]{24}\z/', $revision) || !self::ready($db)) {
            return null;
        }
        $stmt = $db->connection->prepare('SELECT M.mime,M.image FROM fanshop_club_media M
            JOIN verein V ON V.id=M.club_id AND V.status=1
            LEFT JOIN verein P ON P.id=V.parent_club_id AND V.is_reserve=1
            WHERE M.club_id=? AND M.product_id=? AND M.revision=? AND COALESCE(P.user_id,V.user_id)=?');
        try {
            $stmt->execute([$club, $product, $revision, $manager]);
            $row = $stmt->get_result()->fetch_assoc();
            return $row && in_array($row['mime'], self::FORMATS, true) ? $row : null;
        } finally {
            $stmt->close();
        }
    }
}

