<?php

final class RfiPersonal {
    public const MIGRATION='202612190003';

    public static function ready(DbConnection $db): bool {
        return DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION);
    }

    public static function token(): string {
        return $_SESSION['rfi_token']??=bin2hex(random_bytes(24));
    }

    public static function entries(DbConnection $db,int $user): array {
        if (!$user || !self::ready($db)) return [];
        $out=[];
        foreach (RmdSpotlightService::query($db,'SELECT kind,entry_key,payload FROM rfi_manager_entry
            WHERE user_id=? ORDER BY touched_at DESC,entry_key',[$user]) as $row) {
            $data=json_decode($row['payload'],true);
            if (is_array($data)) $out[$row['kind']][]=$data+['entry_key'=>$row['entry_key']];
        }
        return $out;
    }

    public static function save(DbConnection $db,int $user,string $kind,array $data): void {
        if (!$user || !self::ready($db)) throw new DomainException('Mein RFI ist noch nicht verfügbar.');
        $payload=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $key=hash('sha256',$payload);
        RmdCommunityAwards::transaction($db,static function()use($db,$user,$kind,$payload,$key): void {
            $q=[RmdSpotlightService::class,'query'];
            if (!$q($db,'SELECT id FROM user WHERE id=? AND status=1 FOR UPDATE',[$user])) throw new DomainException('Managerkonto nicht verfügbar.');
            $q($db,'INSERT INTO rfi_manager_entry (user_id,kind,entry_key,payload,touched_at) VALUES (?,?,?,?,?)
                ON DUPLICATE KEY UPDATE touched_at=VALUES(touched_at)',[$user,$kind,$key,$payload,(int)(microtime(true)*1000)]);
            foreach ($q($db,'SELECT entry_key FROM rfi_manager_entry WHERE user_id=? AND kind=?
                ORDER BY touched_at DESC,entry_key LIMIT 100 OFFSET 30',[$user,$kind]) as $entry) {
                $q($db,'DELETE FROM rfi_manager_entry WHERE user_id=? AND kind=? AND entry_key=?',[$user,$kind,$entry['entry_key']]);
            }
        });
    }

    public static function remove(DbConnection $db,int $user,string $kind,string $key): void {
        if ($user && self::ready($db) && preg_match('/^[a-f0-9]{64}$/D',$key)) {
            RmdSpotlightService::query($db,'DELETE FROM rfi_manager_entry WHERE user_id=? AND kind=? AND entry_key=?',[$user,$kind,$key]);
        }
    }

    public static function entity(DbConnection $db,string $kind,int $id): ?array {
        if (!$id) return null;
        $query=match($kind) {
            'club'=>"SELECT V.id,V.name,V.bild AS picture,L.name AS detail FROM verein V JOIN liga L ON L.id=V.liga_id
                WHERE V.id=? AND V.status=1 AND V.is_reserve=0 AND V.nationalteam<>'1' AND ".LeagueVisibilityService::publicLeagueWhere('L'),
            'league'=>"SELECT L.id,L.name,L.logo AS picture,L.land AS detail FROM liga L
                WHERE L.id=? AND L.is_reserve=0 AND ".LeagueVisibilityService::publicLeagueWhere('L'),
            default=>null,
        };
        return $query?(RmdSpotlightService::query($db,$query,[$id])[0]??null):null;
    }

    public static function notifyLeagueTitle(DbConnection $db,int $season): void {
        if (!$season || !self::ready($db)) return;
        $q=[RmdSpotlightService::class,'query'];
        $winner=$q($db,"SELECT S.season_cycle_id,S.name AS season,L.id AS league_id,L.name AS league_name,
            V.id AS club_id,V.name AS club_name FROM saison S JOIN liga L ON L.id=S.liga_id
            JOIN verein V ON V.id=S.platz_1_id WHERE S.id=? AND S.beendet='1' AND L.is_reserve=0
            AND ".LeagueVisibilityService::publicLeagueWhere('L'),[$season])[0]??null;
        if (!$winner) return;
        $key=static fn(array $payload)=>hash('sha256',json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
        $managers=$q($db,"SELECT N.user_id FROM rfi_manager_entry N JOIN user U ON U.id=N.user_id AND U.status=1
            WHERE N.kind='notice' AND N.entry_key=? AND EXISTS (SELECT 1 FROM rfi_manager_entry F WHERE F.user_id=N.user_id
            AND ((F.kind='club' AND F.entry_key=?) OR (F.kind='league' AND F.entry_key=?)))",
            [$key(['notice'=>'title']),$key(['id'=>(int)$winner['club_id']]),$key(['id'=>(int)$winner['league_id']])]);
        foreach ($managers as $manager) {
            MessagesDataService::createManagerInboxMessage($db,(int)$manager['user_id'],0,'Royal Football Index',
                'Ligatitel · '.$winner['league_name'],$winner['club_name'].' gewinnt die Liga in '.$winner['season'].'.',
                ['category'=>'system','actions'=>[['label'=>'Saisonarchiv öffnen','page'=>'royal-football-database',
                    'query'=>'section=history&cycle='.(int)$winner['season_cycle_id'],'variant'=>'primary']]]);
        }
    }

    public static function search(array $request): array {
        $mode=FootballWorldService::param($request,'mode');
        $sort=FootballWorldService::param($request,'sort');
        return ['q'=>FootballWorldService::param($request,'q'),
            'mode'=>$mode==='talents'?'talents':'',
            'age'=>in_array((int)FootballWorldService::param($request,'age'),[17,19,21],true)?(int)FootballWorldService::param($request,'age'):21,
            'nation'=>FootballWorldService::param($request,'nation'),
            'nationality'=>FootballWorldService::param($request,'nationality'),
            'liga'=>FootballWorldService::param($request,'liga'),
            'club'=>FootballWorldService::param($request,'club'),
            'age_min'=>FootballWorldService::param($request,'age_min'),
            'age_max'=>FootballWorldService::param($request,'age_max'),
            'value_min'=>FootballWorldService::param($request,'value_min'),
            'value_max'=>FootballWorldService::param($request,'value_max'),
            'position'=>FootballWorldService::param($request,'position'),
            'sort'=>$sort==='market'?'market':'strength'];
    }
}
