<?php

final class MailboxDomainReports {
    public static function supports(string $type): bool {
        return in_array($type,[DomainEventTypes::MATCH_COMPLETED_V1,DomainEventTypes::PLAYER_CONTRACT_EXTENDED_V1,DomainEventTypes::SEASON_COMPLETED_V1],true);
    }

    public static function deliver(DbConnection $db,string $type,int $event,array $data): void {
        if ($type === DomainEventTypes::SEASON_COMPLETED_V1 && !RfiPersonal::ready($db)) return;
        if ($event < 1 || !MailboxOperations::ready($db) || !getConfig('messages_enabled')) return;
        $db->connection->begin_transaction();
        try {
            $db->executeQuery("INSERT IGNORE INTO mail_domain_delivery (event_id) VALUES ($event)");
            if ($db->connection->affected_rows === 1) {
                if ($type === DomainEventTypes::MATCH_COMPLETED_V1) self::match($db,$data);
                elseif ($type === DomainEventTypes::PLAYER_CONTRACT_EXTENDED_V1) self::contract($db,$data);
                elseif ($type === DomainEventTypes::SEASON_COMPLETED_V1 && empty($data['is_reserve_league'])) {
                    RfiPersonal::notifyLeagueTitle($db,(int)($data['season_id']??0));
                }
            }
            $db->connection->commit();
        } catch (Throwable $e) {
            $db->connection->rollback();
            throw $e;
        }
    }

    private static function match(DbConnection $db,array $data): void {
        $snapshot = $data['museum_snapshot'] ?? [];
        if (empty($snapshot['row'])) return;
        $row = $snapshot['row'];
        $home = (int)($data['home_team_id'] ?? 0);
        $away = (int)($data['guest_team_id'] ?? 0);
        $result = [];
        foreach (['home'=>$home,'gast'=>$away] as $side=>$club) {
            $team = $snapshot['clubs'][$club] ?? [];
            $result[] = [
                'name'=>$team['name'] ?? '', 'crest'=>basename((string)($team['bild'] ?? '')),
                'score'=>(int)($data[$side==='home'?'home_goals':'guest_goals'] ?? 0),
            ];
        }
        $facts = [];
        $competition = ($data['cup_name'] ?? '') ?: ($snapshot['league']['name'] ?? '');
        if ($competition !== '') $facts[] = ['label'=>'Wettbewerb','value'=>$competition];
        if (!empty($data['cup_round'])) $facts[] = ['label'=>'Runde','value'=>$data['cup_round']];
        elseif (!empty($row['spieltag'])) $facts[] = ['label'=>'Spieltag','value'=>(string)$row['spieltag']];
        $homeShots = array_column($snapshot['players'][$home] ?? [],'shoots');
        $awayShots = array_column($snapshot['players'][$away] ?? [],'shoots');
        if (array_filter($homeShots,'is_numeric') && array_filter($awayShots,'is_numeric')) {
            $facts[] = ['label'=>'Torschüsse','value'=>array_sum($homeShots).' : '.array_sum($awayShots)];
        }
        foreach (['home'=>$home,'gast'=>$away] as $side=>$club) {
            MessagesDataService::createManagerInboxMessage($db,(int)($row[$side.'_user_id'] ?? 0),$club,
                'Spielleitung','Spielbericht · '.($result[0]['name'] ?: 'Heimspiel'),
                'Der Spielbericht steht bereit.',['category'=>'match','preference'=>'match','match_result'=>$result,'facts'=>$facts,
                    'actions'=>[['label'=>'Spielbericht öffnen','page'=>'match','query'=>'id='.(int)$data['match_id'],'variant'=>'primary']]]);
        }
    }

    private static function contract(DbConnection $db,array $data): void {
        $player = (int)($data['player_id'] ?? 0);
        $club = (int)($data['club_id'] ?? 0);
        $name = $db->queryRows("SELECT CONCAT_WS(' ',vorname,nachname) AS name,picture FROM spieler WHERE id=$player")[0] ?? [];
        $nameText = trim((string)($name['name'] ?? '')) ?: 'Spieler';
        $facts = [
            ['label'=>'Neue Laufzeit','value'=>(int)$data['seasons'].' Saison(en)'],
            ['label'=>'Gehalt pro Saison','value'=>number_format((int)$data['salary'],0,',','.').' €'],
        ];
        MessagesDataService::createManagerInboxMessage($db,(int)($data['user_id'] ?? 0),$club,'Vertragszentrale',
            'Vertrag verlängert · '.$nameText,'Die Vertragsverlängerung wurde abgeschlossen.',[
                'category'=>'contracts','entity_card'=>['name'=>$nameText,'player_picture'=>basename((string)($name['picture'] ?? ''))],
                'facts'=>$facts,'actions'=>[['label'=>'Spielerprofil öffnen','page'=>'player','query'=>'id='.$player,'variant'=>'primary']],
            ]);
    }
}
