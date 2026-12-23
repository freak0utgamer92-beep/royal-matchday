<?php

final class FootballWorldBroadcast {
    public static function publish(DbConnection $db,int $cycle): void {
        $snapshot = FootballWorldArchive::load($db,$cycle);
        if (!$snapshot) return;
        $site = new PublicWebsiteService($db,null);
        $season = RmdSpotlightService::query($db,'SELECT name FROM season_cycle WHERE id=?',[$cycle])[0] ?? null;
        if (!$season) return;
        $leagues = array_column($site->leagues(false),null,'id');
        $clubs = FootballWorldArchive::clubs($db,$cycle);
        if (!$clubs) return;
        $rating = array_intersect_key(array_column(LeagueReputationService::ranking($db,$cycle),null,'league_id'),$leagues);
        $summary = [
            'cycle_id'=>$cycle,
            'season'=>mb_substr($season['name'],0,95),
            'clubs'=>count($clubs),
            'matches'=>FootballWorldArchive::publicMatchCount($snapshot,$leagues),
            'rated_leagues'=>count($rating),
            'transfers'=>count(FootballWorldArchive::transferRows($db,$cycle,true)),
        ];
        $publishedAt = (int)getNowAsTimestamp();
        $mediaId = self::article($db,$site,$summary,$publishedAt);
        if (!empty(FmtvService::settings($db)['official'])) {
            self::broadcast($db,$summary+['article_id'=>$mediaId],$publishedAt);
        }
    }

    private static function article(DbConnection $db,PublicWebsiteService $site,array $summary,int $publishedAt): int {
        if (!getConfig('media_center_enabled',1) || !$site->tableExists(MediaCenterDataService::T_ARTICLE)) return 0;
        $cycle = $summary['cycle_id'];
        $key = 'football-world-season-'.$cycle;
        $hash = hash('sha256','story|'.$key.'|1');
        $id = (int)(RmdSpotlightService::query($db,'SELECT id FROM media_article WHERE variant_hash=?',[$hash])[0]['id'] ?? 0);
        if ($id) return $id;
        $article = [
            'type'=>'analysis',
            'category'=>'world',
            'story_key'=>$key,
            'title'=>'Football World · Saisonrückblick '.$summary['season'],
            'subtitle'=>'Die abgeschlossene Saison im Überblick',
            'body'=>sprintf('Die Saisonchronik umfasst %s Pflichtspiele von %s erfassten Vereinen. In Global Markets sind %s Transfers erfasst. Für %s Ligen liegen archivierte WorldDynamics-Wertungen vor.',
                number_format($summary['matches'],0,',','.'),number_format($summary['clubs'],0,',','.'),
                number_format($summary['transfers'],0,',','.'),number_format($summary['rated_leagues'],0,',','.')),
            'data'=>['world_cycle'=>$cycle],
            'ticker'=>'Football World · Saisonrückblick veröffentlicht',
            'source_type'=>'world_dynamics',
            'source_status'=>'season_archived',
        ];
        $id = MediaCenterDataService::publishEditorialEvent($db,$article,$publishedAt,false);
        if (!$id) {
            $id = (int)(RmdSpotlightService::query($db,'SELECT id FROM media_article WHERE variant_hash=?',[$hash])[0]['id'] ?? 0);
        }
        if (!$id) throw new RuntimeException('Football World: Saisonrückblick konnte im Medienzentrum nicht veröffentlicht werden.');
        return $id;
    }

    private static function broadcast(DbConnection $db,array $summary,int $now): void {
        RmdCommunityAwards::transaction($db,static function() use ($db,$summary,$now): void {
            $key = hash('sha256','football-world-review|'.$summary['cycle_id']);
            $inserted = 0;
            RmdSpotlightService::query($db,"INSERT INTO fmtv_show
                (round_key,competition,round_name,format,mode,scheduled_at,airing_at,ends_at,status,expected,spacing,replay)
                VALUES (?,'RMD Football World',?,'world-review','official',?,?,?,'finished',1,0,1)
                ON DUPLICATE KEY UPDATE round_key=round_key",
                [$key,'Saisonrückblick '.$summary['season'],$now,$now,$now],$inserted);
            if ($inserted!==1) return;
            $id = (int)$db->connection->insert_id;
            RmdSpotlightService::query($db,"INSERT INTO fmtv_event (show_id,seq,offset_s,kind,payload)
                VALUES (?,0,0,'world_summary',?)",[$id,json_encode($summary,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
        });
    }

    public static function references(DbConnection $db,int $cycle): array {
        if (!FootballWorldArchive::ready($db)) return [];
        $out = [];
        $site = new PublicWebsiteService($db,null);
        if ($site->tableExists(MediaCenterDataService::T_ARTICLE)) {
            $hash = hash('sha256','story|football-world-season-'.$cycle.'|1');
            $out['article'] = (int)(RmdSpotlightService::query($db,"SELECT id FROM media_article WHERE variant_hash=?
                AND status='published' AND published_at<=?",[$hash,time()])[0]['id'] ?? 0);
        }
        if (FmtvService::ready($db)) {
            $out['show'] = (int)(RmdSpotlightService::query($db,"SELECT id FROM fmtv_show WHERE round_key=?
                AND status='finished' AND mode='official' AND format='world-review'",[hash('sha256','football-world-review|'.$cycle)])[0]['id'] ?? 0);
        }
        return $out;
    }
}
