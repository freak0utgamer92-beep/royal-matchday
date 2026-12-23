<?php

final class FootballWorldCommunityCups {
    public static function ready(DbConnection $db): bool {
        return (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_community_cup'")
            && (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_community_cup_entry'");
    }

    public static function list(DbConnection $db, int $user, bool $admin=false): array {
        if (!self::ready($db)) return [];
        $where = $admin ? '' : "WHERE C.state IN ('published','cancelled') AND
            (C.starts_at >= ? OR C.results_published_at IS NOT NULL OR E.user_id IS NOT NULL)";
        $args = [$user];
        if (!$admin) $args[] = time()-30*86400;
        return RmdSpotlightService::query($db,"SELECT C.*,E.club_id AS entered_club,V.name AS entered_club_name,
            (SELECT COUNT(*) FROM rmd_community_cup_entry A WHERE A.cup_id=C.id) AS entrants
            FROM rmd_community_cup C LEFT JOIN rmd_community_cup_entry E ON E.cup_id=C.id AND E.user_id=?
            LEFT JOIN verein V ON V.id=E.club_id
            $where ORDER BY (C.starts_at>=UNIX_TIMESTAMP()) DESC,ABS(CAST(C.starts_at AS SIGNED)-UNIX_TIMESTAMP()),C.id LIMIT 50",$args);
    }

    public static function entries(DbConnection $db, int $id): array {
        return RmdSpotlightService::query($db,"SELECT E.user_id,E.club_id,V.name AS club_name,U.nick,E.registered_at
            FROM rmd_community_cup_entry E LEFT JOIN verein V ON V.id=E.club_id LEFT JOIN user U ON U.id=E.user_id
            WHERE E.cup_id=? ORDER BY E.registered_at,E.user_id",[$id]);
    }

    public static function open(array $cup, int $now): bool {
        return $cup['state']==='published' && $now>=(int)$cup['registration_opens'] && $now<(int)$cup['registration_closes'];
    }

    public static function changeEntry(DbConnection $db, int $id, int $user, int $club, bool $join): void {
        if (!$user || !self::ready($db)) throw new DomainException('Die Turnieranmeldung ist derzeit nicht verfügbar.');
        $db->connection->begin_transaction();
        try {
            $cup = self::lock($db,$id);
            $now = time();
            if (!self::open($cup,$now)) throw new DomainException('Die Anmeldefrist für dieses Turnier ist geschlossen.');
            $existing = RmdSpotlightService::query($db,'SELECT club_id FROM rmd_community_cup_entry WHERE cup_id=? AND user_id=?',[$id,$user])[0] ?? null;
            if ($join && !$existing) {
                $eligible = RmdSpotlightService::query($db,"SELECT V.id FROM verein V JOIN liga L ON L.id=V.liga_id
                    WHERE V.id=? AND V.user_id=? AND V.status='1' AND V.nationalteam='0' AND COALESCE(L.is_reserve,0)=0
                    AND ".LeagueVisibilityService::publicLeagueWhere('L')." FOR UPDATE",[$club,$user]);
                if (!$eligible) throw new DomainException('Wähle einen von dir betreuten Profiverein aus.');
                $entries = RmdSpotlightService::query($db,'SELECT club_id FROM rmd_community_cup_entry WHERE cup_id=?',[$id]);
                if (in_array($club,array_map('intval',array_column($entries,'club_id')),true)) {
                    throw new DomainException('Dieser Verein ist bereits angemeldet.');
                }
                if (count($entries)>=(int)$cup['capacity']) throw new DomainException('Das Turnier ist ausgebucht.');
                RmdSpotlightService::query($db,'INSERT INTO rmd_community_cup_entry(cup_id,user_id,club_id,registered_at) VALUES (?,?,?,?)',
                    [$id,$user,$club,$now]);
            } elseif (!$join && $existing) {
                RmdSpotlightService::query($db,'DELETE FROM rmd_community_cup_entry WHERE cup_id=? AND user_id=?',[$id,$user]);
            }
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    private static function lock(DbConnection $db, int $id): array {
        $cup = RmdSpotlightService::query($db,'SELECT * FROM rmd_community_cup WHERE id=? FOR UPDATE',[$id])[0] ?? null;
        if (!$cup) throw new DomainException('Das Turnier wurde nicht gefunden.');
        return $cup;
    }

    public static function removeEntry(DbConnection $db, int $id, int $user): void {
        $db->connection->begin_transaction();
        try {
            self::lock($db,$id);
            RmdSpotlightService::query($db,'DELETE FROM rmd_community_cup_entry WHERE cup_id=? AND user_id=?',[$id,$user]);
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    public static function save(DbConnection $db, int $id, int $admin, array $data): int {
        $now = time();
        $title = self::text($data,'title');
        $rules = self::text($data,'rules');
        $result = self::text($data,'results');
        $state = self::text($data,'state');
        $capacity = filter_var($data['capacity'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>2,'max_range'=>256]]);
        $starts = self::date(self::text($data,'starts_at'));
        $opens = self::date(self::text($data,'registration_opens'));
        $closes = self::date(self::text($data,'registration_closes'));
        if ($title==='' || mb_strlen($title)>120 || $rules==='' || mb_strlen($rules)>12000 || mb_strlen($result)>12000 ||
            !in_array($state,['draft','published','cancelled'],true) || $capacity===false ||
            !$opens || $opens>=$closes || $closes>$starts) {
            throw new DomainException('Prüfe Titel, Regeln, Platzanzahl sowie die Reihenfolge der Termine.');
        }
        $published = !empty($data['publish_result']) && $result!=='' && $state==='published';
        if ($published && $starts>$now) throw new DomainException('Ergebnisse lassen sich ab Turnierbeginn veröffentlichen.');
        $db->connection->begin_transaction();
        try {
            $values = [$title,$rules,$starts,$opens,$closes,$capacity,$state,$result];
            $previous = $id ? self::lock($db,$id) : [];
            if ($id) {
                $n = RmdSpotlightService::query($db,'SELECT COUNT(*) AS n FROM rmd_community_cup_entry WHERE cup_id=?',[$id])[0]['n'];
                if ((int)$n>$capacity) throw new DomainException('Die Platzanzahl liegt unter der Zahl der Anmeldungen.');
            }
            $values[] = $published ? ((int)($previous['results_published_at'] ?? 0) ?: $now) : null;
            $values[] = $now;
            if ($id) {
                RmdSpotlightService::query($db,'UPDATE rmd_community_cup SET title=?,rules=?,starts_at=?,registration_opens=?,
                    registration_closes=?,capacity=?,state=?,results=?,results_published_at=?,updated_at=? WHERE id=?',[...$values,$id]);
            } else {
                RmdSpotlightService::query($db,'INSERT INTO rmd_community_cup(title,rules,starts_at,registration_opens,
                    registration_closes,capacity,state,results,results_published_at,updated_at,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [...$values,$admin]);
                $id = (int)$db->connection->insert_id;
            }
            $db->connection->commit();
            return $id;
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    private static function text(array $data,string $key): string {
        return is_string($data[$key] ?? null) ? trim($data[$key]) : '';
    }

    public static function date(string $value): int {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,new DateTimeZone('Europe/Berlin'));
        return $date && $date->format('Y-m-d\TH:i')===$value ? $date->getTimestamp() : 0;
    }

    public static function displayDate(int $time, string $format='d.m.Y · H:i'): string {
        return (new DateTimeImmutable('@'.$time))->setTimezone(new DateTimeZone('Europe/Berlin'))->format($format);
    }
}

