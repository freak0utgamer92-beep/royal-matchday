<?php

require_once __DIR__.'/FmtvAwardPortrait.class.php';

final class FmtvService {
    public const MIGRATION='202611270002';
    public const DRAW_TIME='18:00';

    public static function ready(DbConnection $db): bool {
        static $ready;
        $ready??=new WeakMap();
        return $ready[$db->connection]??=DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION);
    }

    public static function rows(DbConnection $db,string $sql,array $args=[]): array {
        $statement=$db->connection->prepare($sql);
        try {
            $statement->execute($args);
            $result=$statement->get_result();
            return $result?$result->fetch_all(MYSQLI_ASSOC):[];
        } finally { $statement->close(); }
    }

    public static function settings(DbConnection $db): array {
        $settings=self::ready($db)?(self::rows($db,'SELECT * FROM fmtv_settings WHERE id=1')[0]??[]):[];
        if ($settings && RmdTestSeasonRun::usesOfficialDraws()) $settings['official']=1;
        return $settings;
    }

    private static function key(int $season,string $competition,string $round): string {
        return hash('sha256',$season.'|'.mb_strtolower(trim($competition)).'|'.mb_strtolower(trim($round)));
    }

    public static function round(DbConnection $db,int $season,string $competition,string $round): array {
        if (!self::ready($db) || !$season) return [];
        return self::rows($db,'SELECT * FROM fmtv_show WHERE round_key=?',[self::key($season,$competition,$round)])[0]??[];
    }

    public static function locked(DbConnection $db,array $show,callable $work): mixed {
        $key='fmtv/'.(int)$show['id'];
        $r=self::rows($db,'SELECT GET_LOCK(?,5) acquired',[$key])[0];
        if (!$r['acquired']) throw new RuntimeException('Die Auslosung wird bereits vorbereitet.');
        try { return $work(); }
        finally { self::rows($db,'SELECT RELEASE_LOCK(?)',[$key]); }
    }

    public static function nationalRound(DbConnection $db,string $competition,string $round,int $date): array {
        if (!self::ready($db)) return [];
        return self::rows($db,"SELECT F.* FROM fmtv_show F JOIN saison S ON S.id=F.season_id AND S.beendet='0'
            WHERE F.mode='official' AND F.competition=? AND F.round_name=?
            ORDER BY (F.kickoff=?) DESC,F.season_id DESC LIMIT 1",[$competition,$round,$date])[0]??[];
    }

    public static function reserve(DbConnection $db,int $season,string $competition,string $round,int $kickoff,int $expected,string $format='knockout'): array {
        if (!$season || !$kickoff || !$expected || !self::ready($db)) return [];
        $show=self::round($db,$season,$competition,$round);
        if ($show) return $show;
        $settings=self::settings($db);
        if (empty($settings['official'])) return [];
        $matchRound=$format==='league'?'Ligaphase Spieltag %':$round.' (%';
        if (self::rows($db,"SELECT id FROM spiel WHERE saison_id=? AND pokalname=? AND
            (pokalrunde=? OR pokalrunde LIKE ?) LIMIT 1",[$season,$competition,$round,$matchRound])) return [];
        $planned=RmdSeasonCalendar::forSeason($db,$season)['draw'][$competition][$round]??0;
        $now=getNowAsTimestamp();
        $start=$planned?(int)$planned:0;
        if (!$planned) {
            $range=RmdCompetitionTimes::shift($now,0,'00:00');
            $rows=self::rows($db,"SELECT M.datum AS at FROM spiel M LEFT JOIN liga L ON L.id=M.liga_id
                WHERE M.datum>=? AND M.datum<=? AND
                (M.spieltyp<>'Ligaspiel' OR COALESCE(L.visibility_mode,'active')='active')
                UNION SELECT scheduled_at FROM fmtv_show WHERE scheduled_at>=? AND scheduled_at<=?
                AND mode IN ('official','public') AND status IN ('scheduled','live','finished')",[$range,$kickoff,$range,$kickoff]);
            $occupied=[];
            foreach ($rows as $row) $occupied[RmdCompetitionTimes::day($row['at'])->format('Y-m-d')]=true;
            $duration=(($format==='league'?36:$expected)*(int)$settings['spacing'])+30;
            $start=self::availableDrawStart($kickoff-max(24,(int)$settings['lead_hours'])*3600-$duration,$now+120,$occupied);
        }
        if ($start<=$now) {
            throw new DomainException($competition.' · '.$round.': Kein freier fmTV-Termin mit ausreichendem Vorlauf. Bitte den Saisonkalender prüfen.');
        }
        self::rows($db,"INSERT IGNORE INTO fmtv_show
            (round_key,season_id,competition,round_name,format,mode,scheduled_at,kickoff,expected,spacing)
            VALUES (?,?,?,?,?,'official',?,?,?,?)",
            [self::key($season,$competition,$round),$season,$competition,$round,$format,$start,$kickoff,$expected,(int)$settings['spacing']]);
        return self::round($db,$season,$competition,$round);
    }

    public static function availableDrawStart(int $latest,int $earliest,array $occupied): int {
        if ($latest<$earliest) return 0;
        $at=RmdCompetitionTimes::shift($latest,0,self::DRAW_TIME);
        if ($at>$latest) $at=RmdCompetitionTimes::shift($at,-1);
        for (;$at>=$earliest;$at=RmdCompetitionTimes::shift($at,-1)) {
            if (!isset($occupied[RmdCompetitionTimes::day($at)->format('Y-m-d')])) return $at;
        }
        return 0;
    }

    public static function stage(DbConnection $db,array $show,array $fixtures,array $pots=[]): void {
        if (!$show || $show['status']!=='scheduled') return;
        $id=(int)$show['id'];
        $current=self::rows($db,'SELECT status FROM fmtv_show WHERE id=?',[$id])[0]['status']??'';
        if ($current!=='scheduled') return;
        usort($fixtures,static fn($a,$b)=>(int)!empty($b['_return'])<=>(int)!empty($a['_return']));
        foreach ($fixtures as $fixture) {
            $reveal=empty($fixture['_return']);
            unset($fixture['_return']);
            $key=hash('sha256',implode('|',[$fixture['pokalrunde'],$fixture['home_verein'],$fixture['gast_verein'],(string)($fixture['datum']??''),(int)$reveal]));
            foreach (['home_verein','gast_verein'] as $side) {
                self::rows($db,'INSERT IGNORE INTO fmtv_participant (show_id,team_id,pot) VALUES (?,?,?)',
                    [$id,(int)$fixture[$side],$pots[$fixture[$side]]??null]);
            }
            self::rows($db,"INSERT IGNORE INTO fmtv_fixture (show_id,fixture_key,reveal,payload)
                SELECT id,?,?,? FROM fmtv_show WHERE id=? AND status='scheduled'",
                [$key,(int)$reveal,json_encode($fixture,JSON_THROW_ON_ERROR),$id]);
        }
    }

    public static function nativeCount(DbConnection $db,array $show): int {
        return $show?(int)(self::rows($db,'SELECT COUNT(*) n FROM fmtv_fixture WHERE show_id=? AND reveal=1',[(int)$show['id']])[0]['n']??0):0;
    }

    public static function hasParticipant(DbConnection $db,array $show,int $team): bool {
        return $show && (bool)self::rows($db,'SELECT team_id FROM fmtv_participant WHERE show_id=? AND team_id=?',[$show['id'],$team]);
    }

    public static function nextTestEvent(DbConnection $db,int $at): ?int {
        $times=self::rows($db,"SELECT MIN(next_at) AS next_at FROM (
            SELECT CASE WHEN status='live' THEN ends_at
                WHEN last_error IS NOT NULL AND scheduled_at<=? THEN LEAST(kickoff,?+60)
                ELSE scheduled_at END AS next_at
            FROM fmtv_show WHERE mode IN ('official','public') AND competition<>'UEFA Youth League'
                AND status IN ('scheduled','live')
            UNION ALL
            SELECT GREATEST(0,S.scheduled_at-R.minutes*60) FROM fmtv_reminder R
            JOIN fmtv_show S ON S.id=R.show_id WHERE R.sent=0 AND S.status='scheduled' AND S.scheduled_at>?
            ) E",[$at,$at,$at])[0]['next_at'];
        if (RmdAwardCeremony::ready($db)) {
            $award=self::rows($db,"SELECT MIN(IF(C.show_id IS NULL,C.scheduled_at,F.airing_at)+A.reveal_offset) AS next_at
                FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id
                LEFT JOIN fmtv_show F ON F.id=C.show_id WHERE A.released_at=0 AND
                (C.show_id IS NULL OR F.status IN ('live','finished')) AND
                (C.scope<>'ecl' OR C.show_id IS NOT NULL OR ?=1)",
                [(int)SeasonSchedulerService::conferenceLeagueEnabled($db)])[0]['next_at'];
            if ($award!==null) $times=$times===null?$award:min($times,$award);
        }
        return $times===null?null:(int)$times;
    }

    public static function tick(WebSoccer $env,DbConnection $db): void {
        if (!self::ready($db)) return;
        $now=getNowAsTimestamp();
        foreach (self::rows($db,"SELECT id FROM fmtv_show WHERE mode IN ('official','public') AND competition<>'UEFA Youth League' AND
            ((status='scheduled' AND scheduled_at<=?) OR (status='live' AND ends_at<=?))
            ORDER BY scheduled_at,id LIMIT 100",[$now,$now]) as $row) {
            $id=(int)$row['id'];
            try {
                self::locked($db,['id'=>$id],static function () use ($db,$id,$now) {
                $db->connection->begin_transaction();
                $show=self::rows($db,'SELECT * FROM fmtv_show WHERE id=? FOR UPDATE',[$id])[0]??[];
                if (($show['status']??'')==='scheduled' && $show['scheduled_at']<=$now) {
                    $ceremony=$show['format']==='ceremony';
                    if ($ceremony) require_once __DIR__.'/RmdCeremonyProgram.class.php';
                    $awards=$show['format']==='awards';
                    if ($awards) require_once __DIR__.'/RmdAwardGala.class.php';
                    $ready=$awards ? RmdAwardGala::canAir($db,$id,(int)$show['expected']) : self::nativeCount($db,$show)===(int)$show['expected'];
                    if ($ceremony ? RmdCeremonyProgram::canAir($db,$id) : $ready) {
                        $duration=self::compile($db,$show);
                        FmtvMedia::pin($db,$show);
                        self::rows($db,"UPDATE fmtv_show SET status='live',airing_at=?,ends_at=?,last_error=NULL WHERE id=?",[$now,$now+$duration,$id]);
                    } else {
                        $reason=($awards || $ceremony)?'Auswertung der Liga-Awards steht aus.':'Teilnehmer oder Paarungen stehen noch aus.';
                        self::rows($db,'UPDATE fmtv_show SET last_error=COALESCE(last_error,?) WHERE id=?',[$reason,$id]);
                    }
                } elseif (($show['status']??'')==='live' && $show['ends_at']<=$now) {
                    if ($show['mode']==='official') {
                        self::publish($db,$show);
                        self::news($db,$show);
                    }
                    self::rows($db,"UPDATE fmtv_show SET status='finished',last_error=NULL WHERE id=?",[$id]);
                }
                $db->connection->commit();
                });
            } catch (Throwable $error) {
                $db->connection->rollback();
                self::rows($db,'UPDATE fmtv_show SET last_error=? WHERE id=?',[mb_substr($error->getMessage(),0,490),$id]);
                error_log('fmTV '.$id.' '.$error->getMessage());
            }
        }
        self::rows($db,'DELETE FROM fmtv_viewer WHERE seen_at<?',[$now-600]);
        self::sendReminders($db,$now);
        self::announceCeremonyStart($db,$now);
        if (RmdTestSeasonRun::usesOfficialDraws()) {
            $failed=self::rows($db,"SELECT F.competition,F.round_name,F.last_error FROM fmtv_show F
                JOIN saison S ON S.id=F.season_id JOIN season_cycle C ON C.id=S.season_cycle_id
                WHERE C.status='active' AND F.mode='official' AND F.competition<>'UEFA Youth League'
                AND F.status IN ('scheduled','live') AND F.kickoff<=? AND F.last_error IS NOT NULL
                ORDER BY F.kickoff,F.id LIMIT 1",[$now])[0]??null;
            if ($failed) throw new DomainException($failed['competition'].' · '.$failed['round_name'].' · '.$failed['last_error']);
        }
    }

    private static function publish(DbConnection $db,array $show): void {
        $id=(int)$show['id'];
        $fixtures=self::rows($db,'SELECT payload FROM fmtv_fixture WHERE show_id=? ORDER BY id',[$id]);
        if (!$fixtures) throw new RuntimeException('Der verbindliche Spielplan fehlt.');
        $kickoff=(int)$show['kickoff'];
        $shift=max(0,getNowAsTimestamp()+900-$kickoff);
        $calendar=RmdSeasonCalendar::forSeason($db,(int)$show['season_id']);
        if ($shift && isset($calendar['draw'][$show['competition']][$show['round_name']])) {
            if (getNowAsTimestamp()>=$kickoff) {
                throw new DomainException('Der reservierte Anstoß ist verstrichen. Die Runde muss vor der Veröffentlichung neu eingeplant werden.');
            }
            $shift=0;
        }
        $phase=$show['format']==='league'?'Ligaphase Spieltag %':$show['round_name'].' (%';
        if (self::rows($db,'SELECT id FROM spiel WHERE saison_id=? AND pokalname=? AND (pokalrunde=? OR pokalrunde LIKE ?) LIMIT 1',
            [$show['season_id'],$show['competition'],$show['round_name'],$phase])) {
            throw new RuntimeException('Ein parallel veröffentlichter Spielplan kollidiert mit der Auslosung.');
        }
        foreach ($fixtures as $fixture) {
            $match=json_decode($fixture['payload'],true,32,JSON_THROW_ON_ERROR);
            $match['datum']=(int)$match['datum']+$shift;
            $db->queryInsert($match,'spiel');
        }
    }

    private static function news(DbConnection $db,array $show): void {
        if (in_array($show['competition'],LeagueVisibilityService::hiddenNationalCups($db),true)) return;
        if (self::rows($db, 'SELECT D.id FROM fmtv_show D WHERE D.id=? AND NOT ('.self::drawParticipantsVisibilitySql('D').')', [(int)$show['id']])) {
            return;
        }
        $title=$show['competition'].' · '.$show['round_name'].' ausgelost';
        $text='Die Auslosung ist abgeschlossen. '.(int)$show['expected'].' Begegnungen stehen jetzt im Spielplan bereit.';
        $opening=rtrim((string)getConfig('context_root',''),'/').'/index.php?page=home&fmtv='.(int)$show['id'];
        $body=htmlspecialchars($text,ENT_QUOTES,'UTF-8').'<br><a href="'.htmlspecialchars($opening,ENT_QUOTES,'UTF-8').'">Auslosung auf fmTV ansehen</a>';
        $db->queryInsert(['datum'=>getNowAsTimestamp(),'autor_id'=>0,'titel'=>mb_substr($title,0,150),'nachricht'=>$body,
            'status'=>1,'c_br'=>0,'c_links'=>0,'c_smilies'=>0],'news');

    }

    public static function drawParticipantsVisibilitySql(string $alias): string {
        return "NOT EXISTS (SELECT 1 FROM fmtv_participant P WHERE P.show_id=$alias.id)
            OR EXISTS (
                SELECT 1 FROM fmtv_participant P
                LEFT JOIN verein V ON V.id=P.team_id
                LEFT JOIN liga L ON L.id=V.liga_id
                WHERE P.show_id=$alias.id AND COALESCE(NULLIF(L.visibility_mode,''),'active') NOT IN ('background','disabled')
            )";
    }

    /** Exclude historical automatic announcements linked to background-only draws. */
    public static function drawNewsVisibilitySql(DbConnection $db,string $alias): string {
        if (!self::ready($db)) return '';
        return " AND ($alias.autor_id<>0 OR NOT EXISTS (
            SELECT 1 FROM fmtv_show D
            WHERE D.id=CAST(NULLIF(REGEXP_SUBSTR($alias.nachricht,'(?<=page=home&amp;fmtv=)[0-9]+'),'') AS UNSIGNED)
            AND $alias.titel=LEFT(CONCAT(D.competition,' · ',D.round_name,' ausgelost'),150)
            AND D.mode='official' AND NOT ((".self::drawParticipantsVisibilitySql('D').") AND ".
                LeagueVisibilityService::nationalCupVisibilitySql($db,'D.competition').")
        ))";
    }

    public static function timeline(array $show,array $fixtures,array $clubs): array {
        $events=[[0,'intro',[]]];
        $spacing=(int)$show['spacing'];
        if ($show['format']==='league') {
            $opponents=[];
            $seen=0;
            foreach ($fixtures as [$home,$away]) {
                $opponents[$home]['home'][]=$clubs[$away];
                $opponents[$away]['away'][]=$clubs[$home];
            }
            foreach ($clubs as $club) {
                $id=$club['id'];
                if (!isset($opponents[$id])) continue;
                $time=5+$seen++*$spacing;
                if (!empty($show['media_version'])) {
                    $events[]=[$time,'ball',[]];
                    $time+=max(3,(int)floor($spacing*.25));
                }
                $events[]=[$time,'team',[
                    'club'=>$club,'home'=>$opponents[$id]['home']??[],'away'=>$opponents[$id]['away']??[],
                ]];
            }
        } else {
            foreach ($fixtures as $i=>[$home,$away]) {
                $t=5+$i*$spacing;
                $events[]=[$t,'ball',[]];
                $events[]=[$t+(int)floor($spacing*.22),'club',['club'=>$clubs[$home],'side'=>'home']];
                $events[]=[$t+(int)floor($spacing*.46),'ball',[]];
                $events[]=[$t+(int)floor($spacing*.65),'club',['club'=>$clubs[$away],'side'=>'away']];
                $events[]=[$t+(int)floor($spacing*.86),'pair',['home'=>$clubs[$home],'away'=>$clubs[$away]]];
            }
        }
        $end=(int)end($events)[0]+max(5,(int)floor($spacing*.55));
        $events[]=[$end,'finish',[]];
        return $events;
    }

    private static function compile(DbConnection $db,array $show): int {
        $id=(int)$show['id'];
        if (in_array($show['format'],['awards','ceremony'],true)) {
            $events = $show['format']==='ceremony' ? RmdCeremonyProgram::timeline($db,$id) : RmdAwardGala::timeline($db,$id);
            foreach ($events as $seq=>[$time,$kind,$payload]) self::rows($db,'INSERT INTO fmtv_event VALUES (?,?,?,?,?)',
                [$id,$seq,$time,$kind,json_encode($payload,JSON_THROW_ON_ERROR)]);
            return (int)end($events)[0]+($show['format']==='ceremony'?5:0);
        }
        $clubs=[];
        if ($show['mode']!=='official' && $show['pots']) {
            $clubs=json_decode($show['pots'],true,32,JSON_THROW_ON_ERROR);
        } else {
            foreach (self::rows($db,"SELECT P.team_id id,P.pot,V.name,V.bild crest FROM fmtv_participant P
                JOIN verein V ON V.id=P.team_id WHERE P.show_id=? ORDER BY P.pot,V.name",[$id]) as $row) {
                $row['id']=(int)$row['id'];
                $clubs[$row['id']]=$row;
            }
        }
        $fixtures=[];
        foreach (self::rows($db,'SELECT payload FROM fmtv_fixture WHERE show_id=? AND reveal=1 ORDER BY id',[$id]) as $row) {
            $match=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
            $fixtures[]=[(int)$match['home_verein'],(int)$match['gast_verein']];
        }
        if ($show['format']==='knockout') {
            $used=[];
            foreach ($fixtures as [$home,$away]) {
                if ($home===$away || isset($used[$home]) || isset($used[$away]) || !isset($clubs[$home],$clubs[$away])) {
                    throw new RuntimeException('Ein Teilnehmer wurde der Runde mehrfach oder ungültig zugeordnet.');
                }
                $used[$home]=$used[$away]=true;
            }
        }
        $events=self::timeline($show+['media_version'=>FmtvMedia::ready($db)?2:0],$fixtures,$clubs);
        foreach ($events as $seq=>[$time,$kind,$payload]) self::rows($db,'INSERT INTO fmtv_event VALUES (?,?,?,?,?)',
            [$id,$seq,$time,$kind,json_encode($payload,JSON_THROW_ON_ERROR)]);
        return (int)end($events)[0];
    }

    private static function visible(array $show,int $user,bool $admin): bool {
        return $show && $show['status']!=='cancelled'
            && ($show['mode']!=='private' || ($admin && (int)$show['owner_id']===$user));
    }

    public static function publicShow(array $row): array {
        $fields=['id','competition','round_name','format','mode','scheduled_at','airing_at','ends_at','status','expected','replay','spacing','participant_count','pot_count'];
        return array_intersect_key($row,array_fill_keys($fields,true));
    }

    public static function isLive(DbConnection $db): bool {
        return self::ready($db) && (bool)self::rows($db,"SELECT id FROM fmtv_show WHERE mode IN ('official','public')
            AND status='live' AND airing_at<=? AND ends_at>? LIMIT 1",[getNowAsTimestamp(),getNowAsTimestamp()]);
    }

    public static function dashboardShows(DbConnection $db,int $now): array {
        if (!self::ready($db)) return [];
        return array_map([self::class,'publicShow'],self::rows($db,"SELECT * FROM fmtv_show
            WHERE mode IN ('official','public') AND ((status='live' AND airing_at<=? AND ends_at>?)
            OR (status='scheduled' AND scheduled_at>? AND scheduled_at<=?))
            ORDER BY (status='live') DESC,scheduled_at,id LIMIT 6",[$now,$now,$now,$now+86400]));
    }

    public static function calendar(DbConnection $db,int $from,int $to,int $club=0): array {
        if (!self::ready($db)) return [];
        $sql="SELECT S.* FROM fmtv_show S WHERE (S.mode='official' OR S.format IN ('awards','ceremony')) AND S.mode<>'private' AND S.status<>'cancelled' AND S.scheduled_at>=? AND S.scheduled_at<?";
        $args=[$from,$to];
        if ($club) {
            $sql.=" AND (S.format IN ('awards','ceremony') OR EXISTS (SELECT 1 FROM fmtv_participant P WHERE P.show_id=S.id AND P.team_id=?))";
            $args[]=$club;
        }
        return array_map([self::class,'publicShow'],self::rows($db,$sql.' ORDER BY S.scheduled_at LIMIT 160',$args));
    }

    public static function competition(DbConnection $db,int $season,string $competition): array {
        if (!self::ready($db) || !$season) return [];
        return array_map([self::class,'publicShow'],self::rows($db,"SELECT S.*,
            (SELECT COUNT(*) FROM fmtv_participant P WHERE P.show_id=S.id) participant_count,
            (SELECT COUNT(DISTINCT P.pot) FROM fmtv_participant P WHERE P.show_id=S.id) pot_count
            FROM fmtv_show S WHERE season_id=? AND competition=? AND mode='official' AND status<>'cancelled' ORDER BY kickoff",[$season,$competition]));
    }

    public static function program(DbConnection $db,int $user,bool $admin): array {
        $shows=self::rows($db,"SELECT * FROM fmtv_show WHERE status<>'cancelled'
            AND (mode<>'private' OR (owner_id=? AND ?=1)) ORDER BY scheduled_at DESC,id DESC LIMIT 140",[$user,(int)$admin]);
        require_once __DIR__.'/RmdCeremonyViews.class.php';
        $forecast=RmdCeremonyViews::forecast($db);
        if ($forecast) $forecast['ranking']=array_map(static fn($player)=>array_intersect_key($player,
            array_flip(['name','club','score','movement'])),array_slice($forecast['ranking'],0,5));
        return ['shows'=>array_map([self::class,'publicShow'],$shows),'forecast'=>$forecast,'studio'=>$admin && !empty(self::settings($db)['test_studio']),
            'award_studio'=>$admin && class_exists('RmdAwardCeremony') && RmdAwardCeremony::ready($db),
            'can_public'=>$admin && !empty(self::settings($db)['test_public'])];
    }

    public static function state(DbConnection $db,int $id,int $user,bool $admin,int $club,int $after=-1): array {
        $show=self::rows($db,'SELECT * FROM fmtv_show WHERE id=?',[$id])[0]??[];
        if (!self::visible($show,$user,$admin)) throw new InvalidArgumentException('Diese Sendung ist nicht verfügbar.');
        $now=getNowAsTimestamp();
        $playable=$show['status']==='finished';
        $offset=$playable?PHP_INT_MAX:($show['status']==='live'?$now-(int)$show['airing_at']:-1);
        $timeline=[];
        foreach (self::rows($db,'SELECT seq,offset_s,kind,payload FROM fmtv_event WHERE show_id=? AND seq>? AND offset_s<=? ORDER BY seq',
            [$id,$after,$offset]) as $row) {
            $row['payload']=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
            if ($show['format']==='world-review' && $row['kind']==='world_summary') {
                $references = FootballWorldBroadcast::references($db,(int)($row['payload']['cycle_id'] ?? 0));
                $row['payload']['article_id'] = $references['article'] ?? 0;
            }
            if (($row['payload']['code']??'')==='liga_meister' &&
                in_array($row['kind'],['nominees','candidates','finalists','jury','ranking'],true)) continue;
            if (($row['payload']['code']??'')==='liga_meister' && in_array($row['kind'],['award','analysis'],true)) {
                $profile=$row['payload']['profile']??[];
                unset($profile['picture']);
                if (!empty($profile['club'])) $row['payload']['winner']=$profile['club'];
                $row['payload']['profile']=$profile;
                $row['payload']['subject']='club';
            }
            $timeline[]=$row;
        }
        if ($show['format']==='ceremony') FmtvAwardPortrait::apply($db,$timeline);
        $programme=[];
        $trophyPreview=[];
        if ($show['format']==='ceremony') {
            $chapters=self::rows($db,"SELECT offset_s,kind,JSON_UNQUOTE(JSON_EXTRACT(payload,'$.title')) AS title
                FROM fmtv_event WHERE show_id=? AND kind IN ('category','trophy') ORDER BY seq",[$id]);
            if (!$chapters && $show['status']==='scheduled') {
                $chapters=self::rows($db,"SELECT A.reveal_offset AS offset_s,'category' AS kind,A.label AS title
                    FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id
                    WHERE C.show_id=? ORDER BY A.sort_order",[$id]);
            }
            foreach ($chapters as $chapter) {
                $programme[]=['offset_s'=>(int)$chapter['offset_s'],'kind'=>$chapter['kind'],'payload'=>['title'=>$chapter['title']]];
            }
            if (str_contains($show['competition'],'Golden Night')) {
                $trophyPreview=self::rows($db,"SELECT JSON_UNQUOTE(JSON_EXTRACT(payload,'$.title')) AS title,
                    JSON_UNQUOTE(JSON_EXTRACT(payload,'$.code')) AS code,
                    JSON_UNQUOTE(JSON_EXTRACT(payload,'$.artwork')) AS artwork
                    FROM fmtv_event WHERE show_id=? AND kind='award' ORDER BY offset_s,seq",[$id]);
            }
        }
        $viewers=0;
        if ($show['status']==='live') {
            $db->connection->query('INSERT INTO fmtv_viewer VALUES ('.(int)$id.','.(int)$user.','.$now.')
                ON DUPLICATE KEY UPDATE seen_at=IF(seen_at<VALUES(seen_at)-15,VALUES(seen_at),seen_at)');
            $viewers=(int)self::rows($db,'SELECT COUNT(*) n FROM fmtv_viewer WHERE show_id=? AND seen_at>=?',[$id,$now-32])[0]['n'];
        }
        $participants=[];
        if ($show['mode']!=='official' && $show['pots']) $participants=array_values(json_decode($show['pots'],true));
        if ($show['mode']==='official') {
            $participants=self::rows($db,"SELECT P.team_id id,P.pot,V.name,V.bild crest FROM fmtv_participant P
                JOIN verein V ON V.id=P.team_id WHERE P.show_id=? ORDER BY P.pot,V.name",[$id]);
        }
        $reminder=self::rows($db,'SELECT minutes FROM fmtv_reminder WHERE show_id=? AND user_id=?',[$id,$user])[0]['minutes']??0;
        $art=$after<0?FmtvMedia::artwork($db,$show['competition']):['logo'=>'','logos'=>[],'trophy'=>''];
        $media=FmtvMedia::forShow($db,$id);
        if ($media===null && $show['status']==='scheduled' && FmtvMedia::ready($db)) $media=FmtvMedia::resolve($db,$show);
        $layout=$after<0?FmtvMedia::logoLayout($db,$media['pack']??null):null;
        $brand=[];
        if ($after<0 && $show['format']==='ceremony') {
            $league=(int)(self::rows($db,'SELECT league_id FROM rmd_ceremony WHERE show_id=?',[$id])[0]['league_id']??0);
            if ($league) {
                require_once __DIR__.'/FmtvAwardArtwork.class.php';
                $brand=FmtvAwardArtwork::leagueBrand($db,$league);
            }
        }
        return [...$art,'logo_layout'=>$layout,'league_brand'=>$brand,'show'=>self::publicShow($show),'programme'=>$programme,'trophy_preview'=>$trophyPreview,'events'=>$timeline,'now'=>$now,'club'=>$club,'viewers'=>$viewers,
            'participants'=>$participants,'media'=>$media,'sound'=>(bool)self::settings($db)['sound'],'reminder'=>(int)$reminder,
            'can_cancel'=>$admin && $show['mode']!=='official' && (int)$show['owner_id']===$user];
    }

    public static function remember(DbConnection $db,int $id,int $user,int $minutes): void {
        $show=self::rows($db,"SELECT id FROM fmtv_show WHERE id=? AND (mode='official' OR format='ceremony') AND status='scheduled' AND scheduled_at>?",[$id,getNowAsTimestamp()]);
        if (!$show || !in_array($minutes,[0,5,15],true)) throw new InvalidArgumentException('Für diese Sendung gibt es keinen Erinnerungszeitpunkt.');
        if (!$minutes) self::rows($db,'DELETE FROM fmtv_reminder WHERE show_id=? AND user_id=?',[$id,$user]);
        else self::rows($db,'INSERT INTO fmtv_reminder VALUES (?,?,?,0) ON DUPLICATE KEY UPDATE minutes=VALUES(minutes)',[$id,$user,$minutes]);
    }

    private static function announceCeremonyStart(DbConnection $db,int $now): void {
        if (!getConfig('halloffame_notify_enabled',1)) return;
        $rows=self::rows($db,"SELECT R.show_id,R.user_id,S.competition,S.round_name
            FROM fmtv_reminder R JOIN fmtv_show S ON S.id=R.show_id JOIN user U ON U.id=R.user_id AND U.status='1'
            WHERE R.sent<2 AND S.format='ceremony' AND S.status='live' AND S.airing_at<=?
            ORDER BY S.airing_at,R.user_id LIMIT 150",[$now]);
        if ($rows) require_once __DIR__.'/RmdCommunityAwards.class.php';
        foreach ($rows as $item) {
            RmdCommunityAwards::transaction($db,static function()use($db,$item,$now) {
                $id=(int)$item['show_id'];
                $user=(int)$item['user_id'];
                $pending=self::rows($db,'SELECT sent FROM fmtv_reminder WHERE show_id=? AND user_id=? FOR UPDATE',[$id,$user])[0]??null;
                if (!$pending || $pending['sent']>=2) return;
                $db->queryInsert(['user_id'=>$user,'eventdate'=>$now,'message_key'=>'fmtv_gala_live_notice',
                    'message_data'=>json_encode(['gala'=>$item['competition'].' · '.$item['round_name']],JSON_THROW_ON_ERROR),
                    'target_pageid'=>'home','target_querystr'=>'fmtv='.$id],'notification');
                self::rows($db,'UPDATE fmtv_reminder SET sent=2 WHERE show_id=? AND user_id=?',[$id,$user]);
            });
        }
    }

    private static function sendReminders(DbConnection $db,int $now): void {
        foreach (self::rows($db,"SELECT R.show_id,R.user_id,S.competition,S.round_name FROM fmtv_reminder R JOIN fmtv_show S ON S.id=R.show_id
            WHERE R.sent=0 AND S.status='scheduled' AND S.scheduled_at>? AND S.scheduled_at-R.minutes*60<=?
            AND (S.mode<>'official' OR ((".self::drawParticipantsVisibilitySql('S').") AND ".
                LeagueVisibilityService::nationalCupVisibilitySql($db,'S.competition').")) LIMIT 150",[$now,$now]) as $row) {
            $db->connection->begin_transaction();
            try {
                $pending=self::rows($db,'SELECT sent FROM fmtv_reminder WHERE show_id=? AND user_id=? FOR UPDATE',[$row['show_id'],$row['user_id']])[0]??[];
                if ($pending && !$pending['sent']) {
                    $db->queryInsert(['user_id'=>$row['user_id'],'eventdate'=>$now,'message_key'=>'fmtv_reminder_notice',
                        'message_data'=>json_encode(['draw'=>$row['competition'].' · '.$row['round_name']]),'target_pageid'=>'home','target_querystr'=>'fmtv='.$row['show_id']], 'notification');
                    self::rows($db,'UPDATE fmtv_reminder SET sent=1 WHERE show_id=? AND user_id=?',[$row['show_id'],$row['user_id']]);
                }
                $db->connection->commit();
            } catch (Throwable $error) {
                $db->connection->rollback();
                error_log('fmTV Erinnerung '.$row['show_id'].': '.$error->getMessage());
                break;
            }
        }
    }
}
