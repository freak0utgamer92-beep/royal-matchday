<?php

final class RmdIngameAdmin
{
    public const LINK_COOKIE = 'ingame_admin_link';

    public static function ready(DbConnection $db): bool
    {
        return (bool) RmdSpotlightService::query($db, "SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('rmd_ingame_admin','rmd_ingame_admin_link')
            HAVING COUNT(*)=2");
    }

    public static function condition(DbConnection $db, string $userAlias, bool $linkedOnly = false): string
    {
        if (!self::ready($db)) return '1=0';
        $source = $linkedOnly ? "A.r_admin='1' AND A.r_demo='0'"
            : "(G.admin_id IS NULL OR (A.r_admin='1' AND A.r_demo='0'))";
        return "($userAlias.status='1' AND EXISTS (
            SELECT 1 FROM rmd_ingame_admin G LEFT JOIN admin A ON A.id=G.admin_id
            WHERE G.user_id=$userAlias.id AND G.enabled=1
            AND $source
        ))";
    }

    public static function hasRank(DbConnection $db, int $userId, bool $linkedOnly = false): bool
    {
        return $userId > 0 && (bool) RmdSpotlightService::query($db,
            'SELECT U.id FROM user U WHERE U.id=? AND '.self::condition($db, 'U', $linkedOnly), [$userId]);
    }

    public static function setRank(DbConnection $db, int $userId, int $actorId, bool $enabled): void
    {
        RmdCommunityAwards::transaction($db, static function () use ($db, $userId, $actorId, $enabled): void {
            $user = RmdSpotlightService::query($db, 'SELECT status FROM user WHERE id=? FOR UPDATE', [$userId])[0] ?? null;
            if (!$user || ($enabled && $user['status'] !== '1')) {
                throw new DomainException('Der Adminrang kann nur für ein aktives Spielkonto vergeben werden.');
            }
            RmdSpotlightService::query($db, 'INSERT INTO rmd_ingame_admin (user_id,enabled) VALUES (?,?)
                ON DUPLICATE KEY UPDATE admin_id=NULL,enabled=VALUES(enabled)', [$userId, (int) $enabled]);
            RmdTeamCenter::audit($db, $userId, $actorId, $enabled ? 'ingame_admin_granted' : 'ingame_admin_revoked', []);
        });
    }

    public static function linkOnAdminLogin(DbConnection $db, int $adminId, string $password): void
    {
        CookieHelper::destroyCookie(self::LINK_COOKIE);
        if (!self::ready($db)) return;
        $matches = RmdSpotlightService::query($db, "SELECT U.id,U.passwort,U.passwort_salt,G.user_id AS rank_user
            FROM admin A JOIN user U ON BINARY U.nick=BINARY A.name AND U.status='1'
            LEFT JOIN rmd_ingame_admin G ON G.user_id=U.id
            WHERE A.id=? AND A.r_admin='1' AND A.r_demo='0' LIMIT 2", [$adminId]);
        if (count($matches) !== 1 || $matches[0]['rank_user'] !== null) return;

        $user = $matches[0];
        $hash = SecurityUtil::hashPassword($password, (string) $user['passwort_salt']);
        if (hash_equals((string) $user['passwort'], $hash)) {
            self::link($db, (int) $user['id'], $adminId);
            return;
        }

        // Different passwords are supported by proving the game session in the same browser.
        $token = bin2hex(random_bytes(32));
        $expires = time() + 900;
        RmdSpotlightService::query($db, 'INSERT INTO rmd_ingame_admin_link (admin_id,user_id,token_hash,expires_at)
            VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),
            token_hash=VALUES(token_hash),expires_at=VALUES(expires_at)',
            [$adminId, (int) $user['id'], hash('sha256', $token), $expires]);
        CookieHelper::createCookie(self::LINK_COOKIE, $token, 900/86400);
    }

    public static function finishLink(DbConnection $db, int $userId): void
    {
        $token = CookieHelper::getCookieValue(self::LINK_COOKIE);
        if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token) || !self::ready($db)) return;
        $hash = hash('sha256', $token);
        $linked = false;
        RmdCommunityAwards::transaction($db, static function () use ($db, $userId, $hash, &$linked): void {
            $proof = RmdSpotlightService::query($db, "SELECT P.admin_id FROM rmd_ingame_admin_link P
                JOIN admin A ON A.id=P.admin_id AND A.r_admin='1' AND A.r_demo='0'
                JOIN user U ON U.id=P.user_id AND U.status='1' AND BINARY U.nick=BINARY A.name
                WHERE P.user_id=? AND P.token_hash=? AND P.expires_at>? FOR UPDATE",
                [$userId, $hash, time()])[0] ?? null;
            if (!$proof) return;
            self::link($db, $userId, (int) $proof['admin_id']);
            RmdSpotlightService::query($db, 'DELETE FROM rmd_ingame_admin_link WHERE token_hash=?', [$hash]);
            $linked = true;
        });
        if ($linked) CookieHelper::destroyCookie(self::LINK_COOKIE);
    }

    private static function link(DbConnection $db, int $userId, int $adminId): void
    {
        // Existing manual decisions and links take precedence over a later login.
        RmdSpotlightService::query($db, 'INSERT INTO rmd_ingame_admin (user_id,admin_id) VALUES (?,?)
            ON DUPLICATE KEY UPDATE enabled=enabled', [$userId, $adminId]);
    }
}
