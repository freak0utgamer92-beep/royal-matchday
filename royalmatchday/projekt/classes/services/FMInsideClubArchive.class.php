<?php

final class FMInsideClubArchive {
    private const MAX_HTML=6291456;

    public static function ready(DbConnection $db): bool {
        return DatabaseMigrationService::isMigrationApplied($db,'202612110006');
    }

    public static function metadata(DbConnection $db,int $club): array {
        if (!$club || !self::ready($db)) return [];
        return array_column(RmdSpotlightService::query($db,'SELECT squad,source_url,edition,players,status,digest,
            stored_at,processed_at FROM rmd_fm_club_html WHERE club_id=?',[$club]),null,'squad');
    }

    public static function load(DbConnection $db,int $club,string $squad): ?array {
        if (!self::ready($db) || !isset(PlayerDataEngineService::SQUADS[$squad])) return null;
        $row=RmdSpotlightService::query($db,'SELECT * FROM rmd_fm_club_html WHERE club_id=? AND squad=?',[$club,$squad])[0]??null;
        if (!$row) return null;
        $html=@gzdecode($row['html_gzip'],self::MAX_HTML+1);
        if ($html===false || strlen($html)>self::MAX_HTML || !hash_equals($row['digest'],hash('sha256',$html))) {
            throw new DomainException('Der gespeicherte FMInside-Quelltext konnte nicht verifiziert werden.');
        }
        unset($row['html_gzip']);
        return $row+['html'=>$html];
    }

    public static function stage(string $html,array $parsed): array {
        if (stripos($html,'<html')===false || stripos($html,'</head>')===false || stripos($html,'<body')===false
            || !preg_match('/<\/body\s*>\s*<\/html\s*>\s*$/iD',substr($html,-1024))
            || !array_filter($parsed['players'],static fn($player)=>!empty($player['name']) && isset($player['strength']))) {
            throw new DomainException('Der FMInside-Kaderquelltext ist unvollständig. Der gültige Archivstand bleibt erhalten.');
        }
        $packed=gzencode($html,6);
        if ($packed===false) throw new RuntimeException('FMInside-Quelltext konnte nicht komprimiert werden.');
        return ['digest'=>hash('sha256',$html),'packed'=>$packed,'source'=>$parsed['source'],'players'=>count($parsed['players'])];
    }

    public static function validateCurrent(DbConnection $db,int $club,array $items): void {
        if (!$club || !$items || !self::ready($db)) return;
        $archived=self::metadata($db,$club);
        foreach ($items as $squad=>$item) {
            $current=$archived[$squad]['digest']??null;
            if ($current!==$item['digest'] && (!isset($item['packed']) || $current!==($item['prior_digest']??null))) {
                throw new DomainException('Der gespeicherte Kaderquelltext hat sich seit der Vorschau geändert. Bitte eine neue Vorschau öffnen.');
            }
        }
    }

    public static function save(DbConnection $db,int $club,array $items): void {
        if (!$club || !$items || !self::ready($db)) return;
        RmdSpotlightService::query($db,'SELECT id FROM verein WHERE id=? FOR UPDATE',[$club]);
        $now=time();
        foreach ($items as $squad=>$item) {
            if (!isset(PlayerDataEngineService::SQUADS[$squad])) throw new DomainException('Der Kaderbereich ist ungültig.');
            $current=RmdSpotlightService::query($db,'SELECT digest FROM rmd_fm_club_html WHERE club_id=? AND squad=? FOR UPDATE',
                [$club,$squad])[0]['digest']??null;
            if (!isset($item['packed'])) {
                if ($current!==$item['digest']) throw new DomainException('Der gespeicherte Kaderquelltext hat sich seit der Vorschau geändert.');
                RmdSpotlightService::query($db,'UPDATE rmd_fm_club_html SET processed_at=? WHERE club_id=? AND squad=? AND digest=?',
                    [$now,$club,$squad,$item['digest']]);
                continue;
            }
            if ($current!==($item['prior_digest']??null) && $current!==$item['digest']) {
                throw new DomainException('Der gespeicherte Kaderquelltext hat sich seit der Vorschau geändert.');
            }
            RmdSpotlightService::query($db,"INSERT INTO rmd_fm_club_html
                (club_id,squad,source_url,edition,players,status,digest,html_gzip,stored_at,processed_at)
                VALUES(?,?,?,?,?,'valid',?,?,?,?)
                ON DUPLICATE KEY UPDATE stored_at=IF(digest=VALUES(digest),stored_at,VALUES(stored_at)),
                html_gzip=IF(digest=VALUES(digest),html_gzip,VALUES(html_gzip)),digest=VALUES(digest),
                source_url=VALUES(source_url),edition=VALUES(edition),players=VALUES(players),status='valid',processed_at=VALUES(processed_at)",
                [$club,$squad,$item['source']['url'],$item['source']['edition'],$item['players'],$item['digest'],$item['packed'],$now,$now]);
        }
    }

    public static function delete(DbConnection $db,int $club,string $squad,string $digest): void {
        if (!self::ready($db) || !isset(PlayerDataEngineService::SQUADS[$squad])) throw new DomainException('Der Kaderbereich ist ungültig.');
        RmdSpotlightService::query($db,'DELETE FROM rmd_fm_club_html WHERE club_id=? AND squad=? AND digest=?',
            [$club,$squad,$digest],$affected);
        if (!$affected) throw new DomainException('Die Quelle wurde bereits geändert. Bitte neu laden.');
    }
}
