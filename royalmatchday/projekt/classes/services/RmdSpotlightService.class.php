<?php

class RmdSpotlightService {
    const TYPES = [
        'live'=>'Live-Event', 'draw'=>'Pokalauslosung', 'season'=>'Saisonstart',
        'competition'=>'Wettbewerbsereignis', 'news'=>'Offizielle RMD-News', 'update'=>'Entwicklungsupdate',
        'maintenance'=>'Wartungsankündigung', 'notice'=>'Wichtige Information',
        'community'=>'Community-Veranstaltung', 'poll'=>'Umfrage', 'other'=>'Ankündigung'
    ];
    const ICONS = ['bullhorn'=>'Megafon','trophy'=>'Pokal','calendar'=>'Kalender','wrench'=>'Werkzeug','comments'=>'Community','flag'=>'Flagge'];
    const WIDGETS = ['calendar','hero','next','last','quick','score','chat','social','forum','news','stats'];

    public static function query(DbConnection $db, string $sql, array $args = [], ?int &$affected = null): array {
        $stmt = $db->connection->prepare($sql);
        if (!$stmt) throw new RuntimeException($db->connection->error);
        try {
            $types = implode('', array_map(static function ($value) { return is_int($value) ? 'i' : 's'; }, $args));
            if ($args) $stmt->bind_param($types, ...$args);
            if (!$stmt->execute()) throw new RuntimeException($stmt->error);
            $affected = $stmt->affected_rows;
            $result = $stmt->get_result();
            return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        } finally {
            $stmt->close();
        }
    }

    public static function ready(DbConnection $db): bool {
        return (bool) self::query($db, "SHOW TABLES LIKE 'rmd_spotlight'");
    }

    public static function hiddenWidgets(DbConnection $db, int $userId): ?array {
        if ($userId < 1) return null;
        $row = self::query($db,'SELECT hidden_widgets FROM rmd_dashboard_preference WHERE user_id=?',[$userId])[0]??null;
        $hidden = $row ? json_decode($row['hidden_widgets'],true) : null;
        return is_array($hidden) ? $hidden : null;
    }

    public static function date($raw): int {
        if ($raw === '' || $raw === null) return 0;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', (string)$raw);
        if (!$date || $date->format('Y-m-d\TH:i') !== $raw || $date->getTimestamp() < 1) {
            throw new InvalidArgumentException('Bitte ein gültiges Datum mit Uhrzeit eingeben.');
        }
        return $date->getTimestamp();
    }

    public static function destination(string $input): string {
        $input = trim($input);
        if ($input === '') return '';
        if (strlen($input) <= 500 && preg_match('/^\?page=[a-z0-9-]+(?:&[a-z0-9_-]+=[a-z0-9_.%+-]+)*$/iD', $input)) {
            parse_str(substr($input,1),$route);
            $pages = ['home','media-center','news','news-details','league-news','league-news-details','game-guide','community',
                'myschedule','alltimetable','team','leagues','nationalcup','champions-league','europa-league','conference-league',
                'super-cup','match','livematch','support-tickets','public-home','public-article','season-calendar','transfermarket','club-relations'];
            if (in_array($route['page']??'',$pages,true) && !array_intersect(['action','block','site'],array_keys($route))) {
                return $route['page']==='livematch' ? '?'.http_build_query(array_replace($route,['page'=>'match'])) : $input;
            }
            throw new InvalidArgumentException('Diese interne Zielseite ist für Spotlight nicht freigegeben.');
        }
        if (strlen($input)<=500 && preg_match('~^https?://~i',$input)
            && strpos($input,chr(92))===false && !preg_match('/[[:cntrl:][:space:]]/',$input)
            && filter_var($input,FILTER_VALIDATE_URL)) {
            $parts = parse_url($input);
            if (!empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])) return $input;
        }
        throw new InvalidArgumentException('Bitte eine interne Zielseite oder eine vollständige HTTPS- oder HTTP-Adresse eingeben.');
    }

    public static function websitePosts(DbConnection $db, int $id = 0): array {
        require_once __DIR__.'/PublicWebsiteService.class.php';
        return (new PublicWebsiteService($db,null))->posts(false,'',false,0,$id);
    }

    public static function article(DbConnection $db, string $source, int $id): ?array {
        if ($source === 'public') {
            $row = self::websitePosts($db,$id)[0]??null;
            return $row ? ['title'=>$row['title'],'subtitle'=>$row['summary'],'page'=>'public-article',
                'query'=>http_build_query(['artikel'=>$row['slug']])] : null;
        }
        if ($source === 'official') {
            $row = self::query($db,'SELECT id,titel FROM news WHERE id=? AND status=1 AND datum<=?',[$id,getNowAsTimestamp()])[0]??null;
            return $row ? ['title'=>$row['titel'],'subtitle'=>'','page'=>'news-details','query'=>'id='.$id] : null;
        }
        if ($source === 'league') {
            $row = self::query($db,"SELECT N.title FROM league_news N JOIN liga L ON L.id=N.liga_id
                WHERE N.id=? AND N.published=1 AND N.created_at<=? AND L.visibility_mode='active'",[$id,getNowAsTimestamp()])[0]??null;
            return $row ? ['title'=>$row['title'],'subtitle'=>'','page'=>'league-news-details','query'=>'id='.$id] : null;
        }
        if ($source !== 'media') return null;
        $row = MediaCenterDataService::getPublicArticleSummary($db,$id);
        if (!$row) return null;
        return ['title'=>$row['title'],'subtitle'=>$row['subtitle']??'','page'=>'media-center','query'=>'article='.$id];
    }

    public static function currentClub(DbConnection $db, WebSoccer $ws): ?array {
        $id = (int)$ws->getUser()->getClubId($ws,$db);
        return $id ? self::query($db,'SELECT V.id team_id,V.liga_id team_league_id,L.land league_country
            FROM verein V LEFT JOIN liga L ON L.id=V.liga_id WHERE V.id=? AND V.status=1',[$id])[0]??null : null;
    }

    private static function targeted(DbConnection $db, array $row, int $user, int $club): bool {
        try {
            if ($row['audience']==='group') {
                return (bool)self::query($db,'SELECT 1 FROM forum_user_group U JOIN forum_group G ON G.id=U.group_id AND G.active=1 WHERE U.user_id=? AND U.group_id=?',[$user,(int)$row['audience_value']]);
            }
            if ($row['audience']==='competition') {
                if (!$club) return false;
                return (bool)self::query($db,"SELECT 1 FROM spiel M JOIN saison S ON S.id=M.saison_id AND S.beendet='0'
                    WHERE M.pokalname=? AND (M.home_verein=? OR M.gast_verein=?) LIMIT 1",[$row['audience_value'],$club,$club]);
            }
        } catch (Throwable $e) {
            error_log('RMD Spotlight Zielgruppe: '.$e->getMessage());
            return false;
        }
        return true;
    }

    public static function visible(DbConnection $db, WebSoccer $ws, ?array $club): array {
        $now = getNowAsTimestamp();
        $user = (int)$ws->getUser()->id;
        $banners = [];
        try {
            if ($user && self::ready($db)) {
                $rows = self::query($db, "SELECT S.* FROM rmd_spotlight S LEFT JOIN rmd_spotlight_dismissal D
                    ON D.spotlight_id=S.id AND D.user_id=? AND D.revision=S.revision
                    WHERE S.state='published' AND S.starts_at<=? AND (S.ends_at=0 OR S.ends_at>?)
                    AND (S.priority=2 OR S.dismissible=0 OR D.user_id IS NULL)
                    AND (S.audience='all' OR (S.audience='club' AND S.audience_value=?)
                    OR (S.audience='league' AND S.audience_value=?) OR (S.audience='country' AND S.audience_value=?)
                    OR (S.audience='manager' AND ?>0) OR S.audience IN ('group','competition'))
                    ORDER BY (S.priority=2) DESC,S.pinned DESC,S.priority DESC,S.sort_order,S.starts_at DESC,S.id DESC LIMIT 20",
                    [$user,$now,$now,(string)($club['team_id']??0),(string)($club['team_league_id']??0),(string)($club['league_country']??''),$user]);
                foreach ($rows as $row) {
                    if (!self::targeted($db,$row,$user,(int)($club['team_id']??0))) continue;
                    $row['weight'] = (int)$row['priority'] === 2 ? 5 : (!empty($row['pinned']) ? 4 : 1);
                    $row['label'] = self::TYPES[$row['kind']] ?? self::TYPES['other'];
                    try {
                        $row['url'] = self::destination($row['destination']);
                    } catch (InvalidArgumentException $error) {
                        $row['url'] = '';
                    }
                    $row['external_link'] = (bool)preg_match('~^https?://~i',$row['url']);
                    if ((int)$row['article_id']) {
                        try {
                            $article = self::article($db,$row['article_source'],(int)$row['article_id']);
                        } catch (Throwable $error) { continue; }
                        if (!$article) continue;
                        $row['title'] = $row['title'] ?: $article['title'];
                        $row['description'] = $row['description'] ?: $article['subtitle'];
                        if ($row['url'] === '') $row['url'] = $ws->getInternalUrl($article['page'],$article['query']);
                    }
                    $banners[] = $row;
                }
            }
        } catch (Throwable $e) {
            error_log('RMD Spotlight (Redaktion): ' . $e->getMessage());
        }

        if ($user > 0) {
            $pad = null;
            try {
                $pad = new FmPadService($db,$ws);
                $pad->assertApp('fmtv');
                foreach (FmtvService::dashboardShows($db,$now) as $show) {
                    $start = (int)$show['scheduled_at'];
                    $live = $show['status'] === 'live' && (int)$show['airing_at'] <= $now && (int)$show['ends_at'] > $now;
                    if (!$live && ($show['status'] !== 'scheduled' || $start <= $now || $start > $now + 86400)) continue;
                    $banners[] = [
                        'id'=>0,'kind'=>$live?'live':'draw','weight'=>$live?3:2,'priority'=>0,'sort_order'=>0,
                        'starts_at'=>$start,'title'=>$show['competition'].' · '.$show['round_name'],
                        'description'=>$live?'Läuft auf fmTV':date('d.m.Y · H:i', $start).' Uhr auf fmTV',
                        'label'=>$live?'fmTV Live':'Pokalauslosung','url'=>$ws->getInternalUrl('home','fmtv='.(int)$show['id']),
                        'countdown_at'=>$live?0:$start,'button_label'=>'Zu fmTV','theme'=>'dark',
                        'visual_url'=>$ws->getConfig('context_root').'/img/fmtv-draw.webp',
                        'fmtv_id'=>(int)$show['id'], 'ends_at'=>$live?(int)$show['ends_at']:$start
                    ];
                }
            } catch (InvalidArgumentException $e) {
                // fmTV is disabled or not available to this manager.
            } catch (Throwable $e) {
                error_log('RMD Spotlight (fmTV): ' . $e->getMessage());
            }
            if ($pad && $club) {
                try {
                    $match = $pad->homeLiveMatch();
                    if ($match) $banners[] = [
                        'id'=>0,'kind'=>'live','weight'=>3,'priority'=>0,'sort_order'=>1,'starts_at'=>$match['timestamp'],
                        'title'=>$match['home_name'].' – '.$match['away_name'], 'label'=>'FMscore Live',
                        'description'=>$match['minute'].'′ · '.$match['home_goals'].':'.$match['away_goals'],
                        'url'=>$ws->getInternalUrl('match','id='.(int)$match['id']), 'button_label'=>'Zum Liveticker','theme'=>'dark'
                    ];
                } catch (InvalidArgumentException $error) {
                    // FMscore is not available to this manager.
                } catch (Throwable $error) {
                    error_log('RMD Spotlight (FMscore): '.$error->getMessage());
                }
            }
            try {
                if ($club && SeasonCycleService::tableAvailable($db)) {
                    $cycle = self::query($db, "SELECT C.start_date,C.name FROM season_cycle C
                        WHERE C.status IN ('setup','active') AND C.start_date>? AND C.start_date<=?
                        AND EXISTS(SELECT 1 FROM saison S WHERE S.season_cycle_id=C.id AND S.liga_id=? AND S.beendet='0')
                        ORDER BY C.start_date,C.id LIMIT 1", [$now,$now+604800,(int)$club['team_league_id']])[0] ?? null;
                    if ($cycle) $banners[] = [
                        'id'=>0,'kind'=>'season','label'=>'Saisonstart','weight'=>2,'priority'=>0,'sort_order'=>1,
                        'starts_at'=>(int)$cycle['start_date'],'title'=>$cycle['name'],'description'=>date('d.m.Y · H:i', (int)$cycle['start_date']).' Uhr',
                        'url'=>$ws->getInternalUrl('myschedule'),'countdown_at'=>(int)$cycle['start_date'],
                        'button_label'=>'Spielplanung','theme'=>'light','ends_at'=>(int)$cycle['start_date']
                    ];
                }
            } catch (Throwable $e) {
                error_log('RMD Spotlight (Saison): ' . $e->getMessage());
            }
        }
        if ($user && (string)$ws->getConfig('rmd_spotlight_official_news','1')==='1') {
            try {
                $manualNews = [];
                if (self::ready($db)) {
                    $manualNews = array_map('intval',array_column(self::query($db,"SELECT DISTINCT S.article_id FROM rmd_spotlight S
                        LEFT JOIN rmd_spotlight_dismissal D ON D.spotlight_id=S.id AND D.user_id=? AND D.revision=S.revision
                        WHERE S.state='published' AND S.article_source='official' AND S.starts_at<=? AND (S.ends_at=0 OR S.ends_at>?)
                        AND (S.audience IN ('all','manager') OR D.user_id IS NOT NULL)",[$user,$now,$now]),'article_id'));
                }
                foreach ($banners as $banner) {
                    if (($banner['article_source']??'')==='official') $manualNews[]=(int)$banner['article_id'];
                }
                $recent = self::query($db,"SELECT id,titel,datum FROM news WHERE status='1' AND datum>? AND datum<=?
                    ORDER BY datum DESC,id DESC LIMIT 3",[$now-86400,$now]);
                foreach ($recent as $news) {
                    if (in_array((int)$news['id'],$manualNews,true)) continue;
                    $banners[] = ['id'=>0,'kind'=>'news','label'=>'Offizielle RMD-News','weight'=>1,'priority'=>0,'sort_order'=>100,
                        'starts_at'=>(int)$news['datum'],'ends_at'=>(int)$news['datum']+86400,'title'=>$news['titel'],
                        'url'=>$ws->getInternalUrl('news-details','id='.(int)$news['id']),'button_label'=>'Zur Meldung','theme'=>'light'];
                    break;
                }
            } catch (Throwable $error) { error_log('RMD Spotlight (News): '.$error->getMessage()); }
        }
        foreach (explode(',', $ws->getConfig('offline_times','')) as $window) {
            if (!preg_match('/^(\d{2}:\d{2})-(\d{2}:\d{2})$/D',trim($window),$times)) continue;
            $start = strtotime(date('Y-m-d',$now).' '.$times[1]);
            $end = strtotime(date('Y-m-d',$now).' '.$times[2]);
            if (!$start || !$end || $start >= $end) continue;
            if ($start <= $now) { $start = strtotime('+1 day',$start); $end = strtotime('+1 day',$end); }
            if ($start > $now + 43200) continue;
            $banners[] = ['id'=>0,'kind'=>'maintenance','label'=>'Geplante Auszeit','weight'=>2,'priority'=>0,'sort_order'=>0,
                'starts_at'=>$start,'ends_at'=>$start,'title'=>'Der Spielserver ist vorübergehend geschlossen',
                'description'=>date('d.m. · H:i',$start).'–'.date('H:i',$end).' Uhr','theme'=>'warning'];
            break;
        }
        usort($banners, static function ($a, $b) {
            return ($b['weight'] <=> $a['weight']) ?: ($b['priority'] <=> $a['priority'])
                ?: ($a['sort_order'] <=> $b['sort_order']) ?: ($b['starts_at'] <=> $a['starts_at'])
                ?: ($b['id'] <=> $a['id']) ?: (($b['fmtv_id']??0) <=> ($a['fmtv_id']??0));
        });
        return array_slice($banners, 0, 3);
    }
}
