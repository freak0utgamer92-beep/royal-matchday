<?php

final class RfiHistoryEditor {
    public static function change(DbConnection $db,int $admin,array $input): int {
        if (!$admin || !RfiPersonal::ready($db) || !ClubHistoryService::ready($db)) throw new DomainException('Historienpflege ist noch nicht verfügbar.');
        $string=static fn($key)=>is_string($input[$key]??null)?trim($input[$key]):'';
        $id=(int)$string('event_id');
        $revision=(int)$string('revision');
        $reason=$string('reason');
        $source=$string('source');
        $title=$string('title');
        $description=$string('description');
        $operation=$string('operation');
        $nonce=$string('nonce');
        if (!in_array($operation,['save','withdraw'],true) || !$reason || mb_strlen($reason)>500 || !preg_match('/^[a-f0-9]{32}$/D',$nonce)) {
            throw new DomainException('Gib eine Begründung an und öffne das Formular bei Bedarf erneut.');
        }
        if ($operation==='withdraw' && !$id) throw new DomainException('Wähle einen bestehenden Eintrag.');
        if ($operation==='save' && (!$source || !$title || mb_strlen($title)>190 || mb_strlen($source)>500 || mb_strlen($description)>3000)) {
            throw new DomainException('Titel und Quelle sind Pflicht. Die Beschreibung darf bis zu 3.000 Zeichen enthalten.');
        }
        $club=(int)$string('club_id');
        $season=(int)$string('season_id');
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$string('event_date'),new DateTimeZone('Europe/Berlin'));
        $stamp=$date && $date->format('Y-m-d')===$string('event_date')?$date->getTimestamp():0;
        $eventId=0;
        RmdCommunityAwards::transaction($db,static function()use($db,$admin,$id,$revision,$reason,$source,$title,$description,$operation,$nonce,$club,$season,$stamp,&$eventId): void {
            $q=[RmdSpotlightService::class,'query'];
            $before=$id?($q($db,"SELECT * FROM club_history_events WHERE id=? AND event_unique_key LIKE 'rfi:%' FOR UPDATE",[$id])[0]??[]):[];
            if ($id && (!$before || $before['event_subtype']==='rfi_withdrawn')) throw new DomainException('Dieser Redaktionseintrag ist nicht mehr bearbeitbar.');
            if ($id && (int)($q($db,'SELECT MAX(revision) AS version FROM rfi_history_revision WHERE event_id=?',[$id])[0]['version']??0)!==$revision) {
                throw new DomainException('Der Eintrag wurde inzwischen geändert. Lade die aktuelle Fassung.');
            }
            if ($operation==='withdraw') {
                $q($db,"UPDATE club_history_events SET event_subtype='rfi_withdrawn' WHERE id=?",[$id]);
                $eventId=$id;
            } else {
                $placement=$q($db,"SELECT C.start_date,C.completed_at FROM saison S JOIN season_cycle C ON C.id=S.season_cycle_id
                    JOIN rmd_world_season_snapshot W ON W.cycle_id=C.id
                    JOIN rmd_world_club_snapshot A ON A.cycle_id=C.id AND A.league_id=S.liga_id AND A.club_id=?
                    WHERE S.id=? AND S.beendet='1' AND C.status IN ('completed','finished')",[$club,$season])[0]??null;
                if (!$placement || !$stamp || $stamp>getNowAsTimestamp()
                    || ($placement['start_date'] && $stamp+86400<=(int)$placement['start_date'])
                    || ($placement['completed_at'] && $stamp>(int)$placement['completed_at'])) {
                    throw new DomainException('Verein, archivierte Ligasaison und Ereignisdatum müssen zusammenpassen.');
                }
                $meta=json_encode(['source'=>$source],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                if ($id) {
                    $q($db,'UPDATE club_history_events SET club_id=?,season_id=?,event_date=?,title=?,description=?,metadata_json=? WHERE id=?',
                        [$club,$season,$stamp,$title,$description,$meta,$id]);
                    $eventId=$id;
                } else {
                    $key='rfi:'.$nonce;
                    $q($db,"INSERT INTO club_history_events
                        (club_id,season_id,event_unique_key,event_type,event_subtype,importance,event_date,title,description,metadata_json,created_at)
                        VALUES (?,?,?,'club','rfi_editorial',75,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)",
                        [$club,$season,$key,$stamp,$title,$description,$meta,time()],$affected);
                    $eventId=(int)$db->connection->insert_id;
                    if (!$affected) return;
                }
            }
            $after=$q($db,'SELECT * FROM club_history_events WHERE id=?',[$eventId])[0];
            $q($db,'INSERT INTO rfi_history_revision (event_id,revision,admin_id,reason,before_json,after_json,created_at)
                VALUES (?,?,?,?,?,?,?)',[$eventId,$revision+1,$admin,$reason,
                json_encode($before,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode($after,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),time()]);
        });
        return $eventId;
    }

    public static function forArchive(DbConnection $db,int $cycle,int $club=0): array {
        if (!$cycle || !RfiPersonal::ready($db)) return [];
        return RmdSpotlightService::query($db,"SELECT E.id,E.title,E.description,E.event_date,E.metadata_json,
            A.club_name,A.club_id,A.club_picture,A.league_name
            FROM club_history_events E JOIN saison S ON S.id=E.season_id
            JOIN rmd_world_club_snapshot A ON A.cycle_id=S.season_cycle_id AND A.club_id=E.club_id AND A.league_id=S.liga_id
            JOIN liga L ON L.id=A.league_id
            WHERE E.event_subtype='rfi_editorial' AND S.season_cycle_id=? AND (?=0 OR E.club_id=?) AND "
            .LeagueVisibilityService::publicLeagueWhere('L').' ORDER BY E.event_date DESC,E.id DESC LIMIT 100',[$cycle,$club,$club]);
    }
}
