<?php

/**
 * Read-only enrichment for system letters written before their producers stored references.
 * The original letter, delivery timestamp and read state remain authoritative.
 */
final class MailboxHistoricalContent {
    public static function enrich(WebSoccer $ws, DbConnection $db, array &$letter): void {
        if (!empty($letter['sender_id']) || ($letter['brief_typ'] ?? '') !== 'eingang'
            || (int)($letter['recipient_id'] ?? 0) !== (int)$ws->getUser()->id) return;

        $club = (int)($letter['verein_id'] ?? 0);
        $uid = (int)$ws->getUser()->id;
        $ownership = "user_id=$uid AND nationalteam='0' AND status='1'";
        if ($club === 0) {
            $clubs = $db->queryRows("SELECT id FROM verein WHERE $ownership ORDER BY id LIMIT 2");
            if (count($clubs) === 1) $club = (int)$clubs[0]['id'];
        }
        $team = $club ? $db->queryRows("SELECT V.id,V.name,V.bild,S.picture AS stadium_picture
            FROM verein V LEFT JOIN stadion S ON S.id=V.stadion_id
            WHERE V.id=$club AND V.user_id=$uid AND V.nationalteam='0' AND V.status='1'")[0] ?? [] : [];
        if (!$team) return;
        $at = (int)($letter['date'] ?? 0);
        if (!$at) return;

        $data = &$letter['inbox_structured'];
        $body = trim(html_entity_decode(strip_tags((string)$letter['inbox_content_visible']),ENT_QUOTES,'UTF-8'));
        if (preg_match('~(?:Ausbau im Vereinsgelände ist abgeschlossen|Ausbau auf deinem Vereinsgelände ist abgeschlossen)\s*:\s*([^\r\n]+)~iu',$body,$match)) {
            $name = trim($match[1]," .\t");
            $letter['inbox_bucket'] = 'campus';
            $letter['inbox_label_key'] = 'messages_hub_cat_campus';
            if (empty($data['building_card'])) $data['building_card'] = self::building($db,$club,$name,$at);
            self::action($data,'stadiumenvironment','Zum Vereinsgelände');
            if (($data['building_card']['type'] ?? '') === 'fanshop') self::action($data,'fanshop','Fanshop verwalten');
        }
        if ($letter['inbox_bucket'] === 'sponsors' && preg_match('~(?:(\d+) neue Stadion-Sponsorenangebote|Ein neues Stadion-Sponsorenangebot)~iu',$body,$count)) {
            $data['stadium_announced_count'] = (int)($count[1] ?? 1);
            if (empty($data['stadium_offers'])) {
                $data['stadium_current_offers'] = self::currentStadiumOffers($db,$club);
            }
            self::action($data,'stadium','Stadionangebote anzeigen','stadium_tab=sponsoring');
        }
        if (!empty($data['stadium_offers']) || !empty($data['stadium_announced_count'])) {
            $data['stadium_picture'] = basename((string)$team['stadium_picture']);
        }
        if (in_array($letter['inbox_bucket'],['medical','sportcourt','training','players','events'],true)) {
            self::player($db,$data,$letter,$team,$body,$at);
        }
        $financialText = preg_match('~versicherung|budgetbelastung|nachzahlung~iu',$body);
        if (empty($data['finance_card']) && (in_array($letter['inbox_bucket'],['events','finance'],true) || $financialText)) {
            $booking = self::booking($db,$club,$body,$at);
            if ($booking) {
                $data['finance_card'] = $booking;
                self::action($data,'finances','Finanzbuchung anzeigen','tab=journal&season=all&range=all&booking='.$booking['id']);
            } elseif ($financialText) {
                self::action($data,'finances','Finanzjournal öffnen','tab=journal');
            }
        }
        if (!empty($data['entity_card']['player_picture'])) {
            $letter['inbox_avatar_file'] = $data['entity_card']['player_picture'];
            $letter['inbox_avatar_folder'] = 'player';
        } elseif (empty($letter['inbox_avatar_file']) && (!empty($data['building_card']) || !empty($data['stadium_announced_count']))) {
            $letter['inbox_avatar_file'] = basename((string)$team['bild']);
            $letter['inbox_avatar_folder'] = 'club';
        }
    }

    private static function building(DbConnection $db,int $club,string $name,int $at): array {
        $card = ['name'=>$name,'completed'=>$at,'kind'=>'campus','date_label'=>'Gemeldet am'];
        if (preg_match('~^Fanshop(?:[-\s]|$)~iu',$name) && is_file(BASE_FOLDER.'/img/campus-center/fanshop.webp')) {
            $card['type'] = 'fanshop';
            $card['asset'] = 'img/campus-center/fanshop.webp';
        }
        if (!CampusConstructionService::isSchemaReady($db)) return $card;
        $rows = $db->queryRows("SELECT B.*,T.construction_started,T.construction_deadline
            FROM buildings_of_team T JOIN stadiumbuilding B ON B.id=T.building_id
            WHERE T.team_id=$club AND T.construction_deadline>0 AND T.construction_deadline<=$at");
        $matching = array_values(array_filter($rows,static function (array $row) use ($name): bool {
            $label = (string)$row['name'];
            return self::key($label) === self::key($name) || (hasMessage($label) && self::key(getMessage($label)) === self::key($name));
        }));
        if (count($matching) !== 1) return $card;
        $row = $matching[0];
        $building = (int)$row['id'];
        $card['completed'] = (int)$row['construction_deadline'];
        $card['started'] = (int)$row['construction_started'];
        $card['date_label'] = 'Registrierter Bauabschluss';
        if (!CampusCenterService::ready($db)) return $card;
        $card['type'] = $card['type'] ?? CampusCenterService::typeOf($db,$row);
        $card['level'] = (int)$row['infra_level'];
        $order = $db->queryRows("SELECT cost FROM campus_v3_order WHERE club_id=$club AND building_id=$building")[0] ?? [];
        if (isset($order['cost'])) $card['cost'] = (int)$order['cost'];
        return self::buildingImage($db,$club,$row,$card);
    }

    public static function buildingImage(DbConnection $db,int $club,array $row,array $card): array {
        foreach (CampusCenterMedia::media($db,$club,false) as $image) {
            if ($image['building_type'] === $card['type']) {
                $card['image_id'] = (int)$image['id'];
                return $card;
            }
        }
        $asset = CampusCenterService::asset(['code'=>$card['type'],'completed'=>$row],max(1,$card['level']));
        if ($asset) $card['asset'] = $asset;
        return $card;
    }

    private static function currentStadiumOffers(DbConnection $db,int $club): array {
        if (!$db->queryRows("SHOW TABLES LIKE 'stadium_sponsor_offer'")) return [];
        $now = (int)getNowAsTimestamp();
        $rows = $db->queryRows("SELECT O.*,S.name AS sponsor_name,S.logo AS sponsor_logo FROM stadium_sponsor_offer O
            JOIN stadium_sponsor S ON S.id=O.sponsor_id WHERE O.team_id=$club AND O.expires_at>$now ORDER BY O.amount_per_home_match DESC,O.id");
        return array_map([StadiumSponsoringDataService::class,'mailboxOffer'], $rows);
    }

    private static function player(DbConnection $db,array &$data,array $letter,array $team,string $body,int $at): void {
        if (!empty($data['entity_card']['player_picture'])) return;
        $name = (string)($data['entity_card']['name'] ?? '');
        $parsed = [];
        if (preg_match('~(?:^|[\n.!?]\s+)(?:Spieler\s+)?([^\r\n.!?]{2,80}?)\s+hat sich\b~iu',$body,$parsed) && !$name) $name = trim($parsed[1]);
        if (!$name) return;
        $club = (int)$team['id'];
        $quoted = $db->connection->real_escape_string($name);
        $duration = preg_match('~(?:Ausfallzeit\s*:\s*|fällt\s+)(\d+)\s*(?:Spieltage?|Pflichtspiele?)~iu',$body,$span) ? (int)$span[1] : 0;
        $identity = "(P.kunstname='$quoted' OR CONCAT_WS(' ',NULLIF(P.vorname,''),NULLIF(P.nachname,''))='$quoted')";
        $matches = [];
        if ($letter['inbox_bucket']==='medical' && $db->queryRows("SHOW TABLES LIKE 'player_injury_history'")) {
            $from = $at-300;
            $to = $at+300;
            $matches = $db->queryRows("SELECT P.id,P.picture,H.injury_name,H.duration_matches FROM player_injury_history H
                JOIN spieler P ON P.id=H.player_id WHERE H.player_scope='spieler' AND H.team_id=$club
                AND H.created_at BETWEEN $from AND $to AND $identity".($duration ? " AND H.duration_matches=$duration" : '').' LIMIT 2');
        }
        $history = count($matches)===1 ? $matches[0] : [];
        if (!$history) $matches = $db->queryRows("SELECT P.id,P.picture FROM spieler P WHERE P.verein_id=$club AND $identity LIMIT 2");
        $row = count($matches)===1 ? $matches[0] : [];
        $data['entity_card'] = ($data['entity_card'] ?? []) + ['name'=>$name,
            'club'=>(string)$team['name'],'crest'=>basename((string)$team['bild'])];
        $data['entity_card']['player_picture'] = basename((string)($row['picture'] ?? ''));
        if ($row) self::action($data,'player','Spielerprofil öffnen','id='.(int)$row['id']);
        if ($letter['inbox_bucket']!=='medical') return;
        if ($duration && empty($data['facts'])) $data['facts'][] = ['label'=>'Gemeldete Ausfallzeit','value'=>$duration.' Spieltag(e)'];
        if (!empty($history['injury_name']) && !in_array('Diagnose',array_column($data['facts'] ?? [],'label'),true)) {
            $data['facts'][] = ['label'=>'Dokumentierte Verletzung','value'=>$history['injury_name']];
        }
        if ($duration && empty($data['impact'])) $data['impact'] = ['title'=>'Sportliche Auswirkungen','rows'=>[
            ['label'=>'Aufstellung','text'=>'Im damaligen Bericht wurde ein verletzungsbedingter Ausfall gemeldet.'],
        ]];
        self::action($data,'injury-list','Medizinische Übersicht');
    }

    private static function booking(DbConnection $db,int $club,string $body,int $at): array {
        if (!$body || !$db->queryRows("SHOW TABLES LIKE 'konto'")) return [];
        $begin = $at-90;
        $end = $at+10;
        $rows = $db->queryRows("SELECT id,datum,betrag,verwendung FROM konto WHERE verein_id=$club AND datum BETWEEN $begin AND $end");
        $rows = array_values(array_filter($rows,static function (array $row) use ($body): bool {
            return self::key(NotificationsDataService::renderNotificationText($row['verwendung'])) === self::key($body);
        }));
        if (count($rows)!==1) return [];
        $row = $rows[0];
        return ['id'=>(int)$row['id'],'at'=>(int)$row['datum'],'amount'=>(int)$row['betrag']];
    }

    private static function key(string $text): string {
        return preg_replace('~[^\p{L}\p{N}]+~u','',mb_strtolower($text)) ?? '';
    }

    private static function action(array &$data,string $page,string $label,string $query=''): void {
        $data['actions'] = array_values(array_filter($data['actions'] ?? [],static fn(array $action): bool=>($action['page'] ?? '')!==$page));
        $data['actions'][] = ['page'=>$page,'label'=>$label,'query'=>$query,'primary'=>count($data['actions'])===0];
    }
}
