<?php

final class ClubImportDraft {
    public const NACHIMPORT='fm';
    public const CLUB_IMPORT='club';
    private const MAX_BYTES=33554432;
    private const EXPIRED='Diese Importvorschau ist abgelaufen oder wurde bereits verarbeitet. Bitte eine neue Vorschau erstellen.';

    public static function ready(DbConnection $db): bool {
        return DatabaseMigrationService::isMigrationApplied($db,'202612110007');
    }

    private static function sessionKey(): string {
        if (session_status()!==PHP_SESSION_ACTIVE) throw new DomainException(self::EXPIRED);
        return hash('sha256',session_id());
    }

    public static function save(DbConnection $db,int $admin,string $kind,array $draft,?string $previous=null): string {
        $token=bin2hex(random_bytes(24));
        $expires=time()+1200;
        $session=self::sessionKey();
        // The payload contains binary HTML archives and stays outside the login session.
        $data=serialize($draft);
        $packed=strlen($data)<=self::MAX_BYTES?gzencode($data,6):false;
        if ($packed===false || strlen($packed)>8388608) throw new DomainException('Die Importvorschau ist zu groß. Bitte weniger Quellen gleichzeitig verarbeiten.');
        if ($previous!==null) {
            RmdSpotlightService::query($db,'UPDATE rmd_club_import_draft SET token=?,expires=?,payload=?
                WHERE admin_id=? AND session_key=? AND kind=? AND token=? AND expires>=?',
                [$token,$expires,$packed,$admin,$session,$kind,$previous,time()],$affected);
            if ($affected!==1) throw new DomainException(self::EXPIRED);
        } else {
            RmdSpotlightService::query($db,'DELETE FROM rmd_club_import_draft WHERE expires<? LIMIT 25',[time()]);
            RmdSpotlightService::query($db,'INSERT INTO rmd_club_import_draft(admin_id,session_key,kind,token,expires,payload) VALUES(?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE token=VALUES(token),expires=VALUES(expires),payload=VALUES(payload)',
                [$admin,$session,$kind,$token,$expires,$packed]);
        }
        return $token;
    }

    public static function load(DbConnection $db,int $admin,string $kind,mixed $token): array {
        if (!is_string($token) || !preg_match('/\A[0-9a-f]{48}\z/D',$token)) throw new DomainException(self::EXPIRED);
        $row=RmdSpotlightService::query($db,'SELECT payload FROM rmd_club_import_draft
            WHERE admin_id=? AND session_key=? AND kind=? AND token=? AND expires>=?',
            [$admin,self::sessionKey(),$kind,$token,time()])[0]??null;
        if (!$row) throw new DomainException(self::EXPIRED);
        $data=@gzdecode($row['payload'],self::MAX_BYTES);
        $draft=$data===false?false:@unserialize($data,['allowed_classes'=>false]);
        if (!is_array($draft)) throw new DomainException(self::EXPIRED);
        return $draft;
    }

    public static function consume(DbConnection $db,int $admin,string $kind,string $token): void {
        RmdSpotlightService::query($db,'DELETE FROM rmd_club_import_draft WHERE admin_id=? AND session_key=? AND kind=? AND token=? AND expires>=?',
            [$admin,self::sessionKey(),$kind,$token,time()],$affected);
        if ($affected!==1) throw new DomainException(self::EXPIRED);
    }
}
