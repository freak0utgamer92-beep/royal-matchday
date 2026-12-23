<?php

final class RmdTestWorldService {
    public const MAX_NEW_CLUBS = 64;

    private const TABLES=['club'=>'verein','stadium'=>'stadion','pro'=>'spieler','youth'=>'youthplayer',
        'youth_entry'=>YouthLeagueDataService::T_MEMBERSHIP];

    private static function query(DbConnection $db,string $sql,array $args=[]): array {
        return RmdSpotlightService::query($db,$sql,$args);
    }

    private static function encode(array $value): string {
        return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }

    private static function decode(string $value): array {
        return json_decode($value,true,64,JSON_THROW_ON_ERROR);
    }

    public static function ready(DbConnection $db): bool {
        static $ready;
        $ready??=new WeakMap();
        if (isset($ready[$db->connection])) return true;
        $available=DatabaseMigrationService::isMigrationApplied($db,'202612110010')
            && RmdCalendarContractService::installed($db) && PlayerRatingService::decimalStorageReady($db) && GamePlayerDevelopmentService::installed($db)
            && count(self::query($db,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME IN ('verein','stadion','spieler','youthplayer') AND ENGINE='InnoDB'"))===4;
        if (!$available) return false;
        $required=array_keys(AttributeGenerationService::blankAttributes()+['geburtstag'=>0,'position_main'=>0,'potenzial'=>0]);
        $count=(int)self::query($db,"SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('spieler','youthplayer') AND COLUMN_NAME IN (".implode(',',array_fill(0,count($required),'?')).')',$required)[0]['n'];
        if ($count!==2*count($required)) return false;
        return $ready[$db->connection]=true;
    }

    public static function leagues(DbConnection $db): array {
        $leagues=self::query($db,"SELECT * FROM liga WHERE COALESCE(is_reserve,0)=0 ORDER BY land,league_level,name,id");
        return array_values(array_filter($leagues,static fn($league)=>self::configuredLeague($league)));
    }

    private static function configuredLeague(array $league): bool {
        return in_array($league['visibility_mode']??'active',['active','background'],true)
            || CompetitionCoreConfiguration::leagueSize($league)!==null;
    }

    /** Initial provisioning may touch only clubs with empty or generator-owned rosters. */
    private static function setupSquads(string $club): string {
        return "NOT EXISTS (SELECT 1 FROM spieler P WHERE P.verein_id=$club
                    AND NOT EXISTS (SELECT 1 FROM rmd_testworld_origin O WHERE O.kind='pro' AND O.entity_id=P.id))
            AND NOT EXISTS (SELECT 1 FROM youthplayer Y WHERE Y.team_id=$club
                    AND NOT EXISTS (SELECT 1 FROM rmd_testworld_origin O WHERE O.kind='youth' AND O.entity_id=Y.id))
            AND NOT EXISTS (SELECT 1 FROM verein J WHERE J.parent_club_id=$club AND J.team_type='u19')";
    }

    public static function clubs(DbConnection $db,?string $cutoff=null,bool $setupOnly=false): array {
        $scope=$setupOnly?", (".self::setupSquads("V.id").") AS setup_squads":"";
        $cutoff??=date('Y-m-d',getNowAsTimestamp());
        return self::query($db,"SELECT V.id,V.name,V.liga_id,V.stadion_id,V.finanz_budget,V.strength,V.status,
            (SELECT COUNT(*) FROM spieler P WHERE P.verein_id=V.id AND P.status=1
                AND COALESCE(P.team_type,'first')='first') pro,
            (SELECT AVG(NULLIF(P.w_staerke,0)) FROM spieler P WHERE P.verein_id=V.id AND P.status=1
                AND COALESCE(P.team_type,'first')='first') pro_strength,
            (SELECT COUNT(*) FROM youthplayer Y WHERE Y.team_id=V.id) youth,
            (SELECT COUNT(*) FROM youthplayer Y WHERE Y.team_id=V.id
                AND Y.geburtstag BETWEEN '1900-01-01' AND ? AND TIMESTAMPDIFF(YEAR,Y.geburtstag,?)<=19) eligible_youth$scope
            FROM verein V WHERE COALESCE(V.nationalteam,'0')='0'
            AND COALESCE(V.is_reserve,0)=0 AND COALESCE(V.team_type,'first')='first' ORDER BY V.name,V.id",[$cutoff,$cutoff]);
    }

    public static function leagueOverview(DbConnection $db,?string $cutoff=null,bool $defaultSize=false,bool $setupOnly=false): array {
        $byLeague=[];
        foreach (self::clubs($db,$cutoff,$setupOnly) as $club) $byLeague[(int)$club['liga_id']][]=$club;
        $result=[];
        foreach (self::leagues($db) as $league) {
            $id=(int)$league['id'];
            $members=$byLeague[$id]??[];
            $size=self::leagueSize($db,$league)??($defaultSize?18:null);
            $result[$id]=['league'=>$league,'members'=>$members,'size'=>$size,
                'free'=>$size===null?null:max(0,$size-count($members))];
        }
        return $result;
    }

    private static function leagueSize(DbConnection $db,array $league): ?int {
        $size=CompetitionCoreConfiguration::leagueSize($league);
        if ($size!==null) return $size;
        $row=self::query($db,"SELECT X.n FROM (
            SELECT S.saison_id,COUNT(DISTINCT F.team) n,
                COUNT(DISTINCT LEAST(S.home_verein,S.gast_verein),GREATEST(S.home_verein,S.gast_verein)) pairs
            FROM spiel S JOIN (
                SELECT id,home_verein team FROM spiel WHERE liga_id=? AND spieltyp='Ligaspiel'
                UNION ALL
                SELECT id,gast_verein team FROM spiel WHERE liga_id=? AND spieltyp='Ligaspiel'
            ) F ON F.id=S.id
            JOIN saison A ON A.id=S.saison_id AND A.liga_id=S.liga_id
            WHERE S.liga_id=? AND S.spieltyp='Ligaspiel' AND S.home_verein>0 AND S.gast_verein>0
                AND S.home_verein<>S.gast_verein
            GROUP BY S.saison_id HAVING n>=4 AND pairs=n*(n-1)/2
        ) X ORDER BY X.saison_id DESC LIMIT 1",array_fill(0,3,(int)$league['id']))[0]??null;
        $size=(int)($row['n']??0);
        return $size>=4?$size:null;
    }

    private static function bounded(array $input,string $name,int $default,int $min,int $max,string $label): int {
        $value=filter_var($input[$name]??$default,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
        if ($value===false) throw new DomainException($label.' muss zwischen '.$min.' und '.$max.' liegen.');
        return $value;
    }

    public static function draft(DbConnection $db,int $admin,array $input,bool $manual=false,bool $quick=false,bool $setupOnly=false): array {
        if ($admin<1 || !self::ready($db)) throw new DomainException('Bitte die ausstehenden Generator-Migrationen anwenden.');
        $setupOnly=$quick && $setupOnly;
        if (!$manual && ($input['tw_league']??null)==='all') self::assertTestWorldIdle($db,$setupOnly);
        $at=getNowAsTimestamp();
        $seed=bin2hex(random_bytes(16));
        $settings=['mode'=>$quick?'quick_complete':($manual?'manual':'complete'),'as_of'=>$at,'calendar_ends'=>RmdCalendarContractService::ends($db,$at),
            'pro'=>self::bounded($input,'pro',26,11,45,'Profispieler je Verein'),
            'youth'=>self::bounded($input,'youth',24,11,36,'Jugendspieler je Verein'),
            'min_years'=>1,'max_years'=>5,'include_youth'=>!$manual && ($input['include_youth']??'')==='1',
            'include_empty_pro'=>!$manual && ($input['include_empty_pro']??'')==='1',
            'nationality'=>'','salary'=>0,'positions'=>[],'ages'=>RmdTestSquadService::AGE_GROUPS,'target'=>null,'vary_ages'=>!$manual];
        if ($setupOnly) $settings['setup_only']=true;
        if ($manual) {
            $settings['min_years']=self::bounded($input,'min_years',1,1,5,'Vertragsdauer mindestens');
            $settings['max_years']=self::bounded($input,'max_years',5,$settings['min_years'],5,'Vertragsdauer höchstens');
            $settings['nationality']=mb_substr(trim((string)($input['nationality']??'')),0,25);
            $settings['salary']=self::bounded($input,'salary',0,0,10000000,'Grundgehalt');
            $target=trim((string)($input['target']??''));
            if ($target!=='') {
                $settings['target']=PlayerRatingService::parsePublic($target)
                    ?? throw new DomainException('Die manuelle Zielstärke muss zwischen 1,0 und 100,0 liegen.');
            }
            foreach (array_unique(RmdTestSquadService::POSITIONS) as $position) {
                $count=self::bounded((array)($input['positions']??[]),$position,0,0,20,'Anzahl für '.$position);
                array_push($settings['positions'],...array_fill(0,$count,$position));
            }
            if ($settings['positions']) $settings['pro']=count($settings['positions']);
            if ($settings['pro']>45) throw new DomainException('Je Auftrag und Verein sind höchstens 45 Profis möglich.');
            foreach (RmdTestSquadService::AGE_GROUPS as $i=>[$min,$max,$count]) {
                $settings['ages'][$i]=[$min,$max,self::bounded((array)($input['ages']??[]),(string)$i,$count,0,50,'Gewicht der Altersgruppe')];
            }
            if (!array_sum(array_column($settings['ages'],2))) throw new DomainException('Mindestens eine Altersgruppe braucht ein Gewicht.');
            $settings['vary_ages']=$settings['ages']===RmdTestSquadService::AGE_GROUPS;
        }
        $settings['youth_cutoff']=self::youthCutoff($db,$at);
        $overview=self::leagueOverview($db,$settings['youth_cutoff'],$quick,$setupOnly);
        $leagueId=(int)($input['tw_league']??0);
        $club=$manual && ($input['scope']??'')==='club'?(int)($input['club']??0):0;
        $all=($input['tw_league']??'')==='all';
        $explicitCount=!$manual && !$all;
        if ($explicitCount) $settings['explicit_new_clubs']=true;
        if ($manual) {
            if (($input['scope']??'')==='club' && !$club) throw new DomainException('Bitte einen Verein auswählen.');
            if (!$club) {
                $selected=array_map('intval',(array)($input['leagues']??[]));
                $overview=array_intersect_key($overview,array_flip($selected));
            }
        } elseif (!$all) {
            $overview=array_intersect_key($overview,[$leagueId=>true]);
        }
        if (!$overview) throw new DomainException('Bitte eine eingerichtete Profiliga auswählen.');
        $used=$manual?[]:RmdTestSquadService::usedClubNames($db);
        $items=[]; $groups=[]; $warnings=[];
        foreach ($overview as $id=>$scope) {
            ['league'=>$league,'members'=>$members,'size'=>$size,'free'=>$free]=$scope;
            $nation=RmdTestSquadService::leagueNation($league);
            $existing=$members;
            if (($league['visibility_mode']??'active')==='disabled') {
                $warnings[]=$league['name'].' · Die Liga ist für den Spielbetrieb deaktiviert.';
            }
            if (!RmdTestSquadService::hasDomesticPlayerNames($nation)) {
                $warnings[]=($nation?:$league['name']).' · Heimische Spielernamenslisten fehlen. Es werden nur Nationalitäten mit gültigen Namenslisten verwendet.';
            }
            if ($manual && $club) {
                $members=array_values(array_filter($members,static fn($entry)=>(int)$entry['id']===$club));
                if (!$members) continue;
            }
            $count=0;
            if (!$manual) {
                $count=$explicitCount
                    ?self::bounded($input,'new_clubs',0,0,self::MAX_NEW_CLUBS,'Anzahl neuer Vereine')
                    :($free??0);
                if (!$explicitCount && $size===null) $warnings[]=$league['name'].' · Sollgröße unbekannt. Das automatische Auffüllen überspringt diese Liga.';
                if (!$explicitCount && $size!==null && count($existing)>$size) $warnings[]=$league['name'].' · Die Liga ist bereits überbelegt.';
                for ($i=0;$i<$count;$i++) {
                    [$name,$city]=RmdTestSquadService::clubName($nation,$seed.':'.$id.':'.$i,$used);
                    $members[]=['id'=>0,'name'=>$name,'city'=>$city,'stadion_id'=>0,'pro'=>0,'youth'=>0,'eligible_youth'=>0,'status'=>1,
                        'level'=>array_keys(RmdTestSquadService::LEVELS)[intdiv((2*$i+1)*7,2*$count)]];
                }
            }
            $groups[$id]=['name'=>$league['name'],'nation'=>$nation,'existing'=>array_column($existing,'name'),
                'size'=>$size,'new'=>$count,'free'=>$free];
            foreach ($members as $entry) {
                $new=!(int)$entry['id'];
                if ((int)$entry['status']!==1 || ($setupOnly && !$new && empty($entry['setup_squads']))) continue;
                $youth=$settings['include_youth']?max(0,$settings['youth']-(int)$entry['eligible_youth']):0;
                $pro=$quick?max(0,$settings['pro']-(int)$entry['pro']):($manual||$new||($settings['include_empty_pro'] && (int)$entry['pro']===0)?$settings['pro']:0);
                if (!$youth && !$pro) continue;
                $plan=['pro'=>$pro,'youth'=>$youth,'known_pro'=>(int)$entry['pro'],'known_youth'=>(int)$entry['youth'],
                    'stadium'=>$new,'has_stadium'=>!empty($entry['stadion_id']),'city'=>$entry['city']??'',
                    'level'=>$entry['level']??'Mittelfeld','known_strength'=>(float)($entry['pro_strength']??0),
                    'remaining'=>$explicitCount?0:max(0,($free??0)-$count),
                    'target'=>$size,'budget'=>(int)($entry['finanz_budget']??0),'nation'=>$nation,'league'=>$league['name']];
                $items[]=['league_id'=>$id,'club_id'=>(int)$entry['id'],'club_name'=>$entry['name'],'plan'=>self::encode($plan)];
            }
        }
        if (!$groups) throw new DomainException('Der gewählte Verein ist nicht in einer eingerichteten Profiliga verfügbar.');
        return ['token'=>$seed,'admin'=>$admin,'settings'=>$settings,'groups'=>$groups,'items'=>$items,'warnings'=>array_values(array_unique($warnings)),'computed'=>0];
    }

    private static function youthCutoff(DbConnection $db,int $at): string {
        $start=self::query($db,"SHOW TABLES LIKE 'season_cycle'")
            ? (int)(self::query($db,"SELECT MIN(start_date) AS at FROM season_cycle
                WHERE status IN ('planned','setup','active') AND start_date>=?",[$at])[0]['at']??0):0;
        return date('Y-m-d',$start?:$at);
    }

    public static function canReplaceYouth(DbConnection $db): bool {
        return RmdTestSeasonCenter::legacyTestWorldAuthorized($db) && !RmdTestSeasonRun::current($db);
    }

    /** Origin entries belong to the successful generator item for the same club. */
    private static function replaceableYouth(DbConnection $db,int $club): array {
        $state=GamePlayerDevelopmentService::STATE;
        $registration=YouthInternationalCompetition::installed($db)
            ?' AND NOT EXISTS (SELECT 1 FROM youth_international_roster A WHERE A.player_id=Y.id)':'';
        return self::query($db,"SELECT Y.id FROM youthplayer Y
            JOIN rmd_testworld_origin O ON O.kind='youth' AND O.entity_id=Y.id
            JOIN rmd_testworld_item I ON I.run_id=O.run_id AND I.number=O.item_number
                AND I.club_id=Y.team_id AND I.state='done'
            JOIN rmd_testworld_run R ON R.id=O.run_id
            WHERE Y.team_id=? AND JSON_UNQUOTE(JSON_EXTRACT(Y.$state,'$.initial_rating.source'))='rmd-synthetic'
                AND COALESCE(Y.st_matches,0)=0
                AND NOT EXISTS (SELECT 1 FROM youthmatch_player M WHERE M.player_id=Y.id)
                AND NOT EXISTS (SELECT 1 FROM youthmatch M WHERE M.simulated='1' AND M.matchdate>=R.created_at
                    AND (M.home_team_id=Y.team_id OR M.guest_team_id=Y.team_id))
                AND NOT EXISTS (SELECT 1 FROM core_player_development_run D WHERE D.player_type='youth' AND D.player_id=Y.id)
            $registration ORDER BY Y.id",[$club]);
    }

    private static function replacementCandidates(DbConnection $db,int $club,array $members): array {
        $recorded=array_fill_keys(array_column(self::replaceableYouth($db,$club),'id'),true);
        return array_values(array_filter($members,static fn($row)=>isset($recorded[$row['id']])
            && empty($row['transfermarkt_player_id']) && empty($row['fminside_player_id'])
            && empty($row['professional_to_youth_ts'])));
    }

    public static function youthReplacementDraft(DbConnection $db,int $admin,array $input): array {
        if ($admin<1 || !self::ready($db) || !self::canReplaceYouth($db)) {
            throw new DomainException('Die Neugenerierung ist nur in der freigegebenen Testwelt vor dem ersten Testlauf möglich.');
        }
        $at=getNowAsTimestamp();
        $settings=['mode'=>'replace_youth','as_of'=>$at,'youth_cutoff'=>self::youthCutoff($db,$at),
            'ages'=>RmdTestSquadService::AGE_GROUPS,'positions'=>[],'nationality'=>'','target'=>null,'bias'=>0];
        $chosenLeague=(string)($input['tw_league']??'');
        $chosenClub=(int)($input['replacement_club']??0);
        $items=[]; $groups=[];
        foreach (self::leagueOverview($db,$settings['youth_cutoff']) as $id=>$scope) {
            if ($chosenLeague!=='all' && $id!==(int)$chosenLeague) continue;
            $league=$scope['league'];
            $nation=RmdTestSquadService::leagueNation($league);
            $groups[$id]=['name'=>$league['name'],'nation'=>$nation,'new'=>0,'existing'=>[]];
            foreach ($scope['members'] as $entry) {
                $club=(int)$entry['id'];
                if ((int)$entry['status']!==1 || ($chosenClub && $club!==$chosenClub)) continue;
                $members=self::youthMembers($db,$club,$settings['youth_cutoff']);
                $replace=self::replacementCandidates($db,$club,$members);
                if (!$replace) continue;
                $plan=['pro'=>0,'youth'=>count($replace),'known_pro'=>(int)$entry['pro'],'known_youth'=>count($members),
                    'stadium'=>false,'has_stadium'=>!empty($entry['stadion_id']),'level'=>'Mittelfeld','remaining'=>0,
                    'budget'=>(int)$entry['finanz_budget'],'nation'=>$nation,'league'=>$league['name'],
                    'replace_ids'=>array_map('intval',array_column($replace,'id'))];
                $items[]=['league_id'=>$id,'club_id'=>$club,'club_name'=>$entry['name'],'plan'=>self::encode($plan)];
                $groups[$id]['existing'][]=$entry['name'];
            }
            if (!$groups[$id]['existing']) unset($groups[$id]);
        }
        if (!$items) throw new DomainException('Für die Auswahl gibt es keine eindeutig markierten Testjugendspieler ohne sportliche Daten.');
        return ['token'=>bin2hex(random_bytes(16)),'admin'=>$admin,'settings'=>$settings,'groups'=>$groups,
            'items'=>$items,'warnings'=>[],'computed'=>0];
    }

    private static function youthMembers(DbConnection $db,int $club,string $cutoff,bool $lock=false): array {
        return self::query($db,"SELECT Y.*,geburtstag BETWEEN '1900-01-01' AND ?
            AND TIMESTAMPDIFF(YEAR,geburtstag,?)<=19 AS eligible FROM youthplayer Y
            WHERE team_id=? ORDER BY id".($lock?' FOR UPDATE':''),[$cutoff,$cutoff,$club]);
    }

    public static function restoreDraft(?string $path): ?array {
        if (!$path || !is_file($path.'.json')) return null;
        $data=file_get_contents($path.'.json');
        return $data===false?null:self::decode($data);
    }

    public static function storeDraft(array $draft): string {
        self::prepareSpool($draft);
        $path=$draft['spool'].'.json';
        $temporary=tempnam(dirname($path),'rmd-tw-');
        if (!$temporary) throw new RuntimeException('Vorschau konnte nicht zwischengespeichert werden.');
        try {
            $data=self::encode($draft);
            if (file_put_contents($temporary,$data)!==strlen($data) || !rename($temporary,$path)) {
                throw new RuntimeException('Vorschau konnte nicht zwischengespeichert werden.');
            }
        } finally {
            if (is_file($temporary)) @unlink($temporary);
        }
        return $draft['spool'];
    }

    private static function prepareSpool(array &$draft): void {
        if (!empty($draft['spool'])) return;
        $root=sys_get_temp_dir();
        foreach (glob($root.DIRECTORY_SEPARATOR.'rmd-tw-*')?:[] as $old) {
            if (is_file($old) && filemtime($old)<time()-86400) @unlink($old);
        }
        $draft['spool']=tempnam($root,'rmd-tw-');
        $draft['offset']=0;
        if (!$draft['spool']) throw new RuntimeException('Temporärer Vorschauordner ist nicht verfügbar.');
    }

    private static function previewStream(array $draft,string $mode) {
        $path=$draft['spool']??'';
        $file=$path!==''?@fopen($path,$mode):false;
        if ($file===false) throw new DomainException('Die Vorschau ist nicht mehr verfügbar. Bitte erneut berechnen.');
        return $file;
    }

    private static function readPayload($file,array $item): string {
        if (fseek($file,$item['offset'])!==0) throw new RuntimeException('Vorschau konnte nicht gelesen werden.');
        $payload=stream_get_contents($file,$item['length']);
        if ($payload===false || strlen($payload)!==$item['length']) {
            throw new DomainException('Die Vorschau ist unvollständig. Bitte erneut berechnen.');
        }
        return $payload;
    }

    public static function discardDraft(array $draft): void {
        if (!empty($draft['spool'])) {
            if (is_file($draft['spool'])) @unlink($draft['spool']);
            if (is_file($draft['spool'].'.json')) @unlink($draft['spool'].'.json');
        }
    }

    public static function previewBatch(DbConnection $db,array &$draft): void {
        if ($draft['computed']>=count($draft['items'])) return;
        self::prepareSpool($draft);
        $file=self::previewStream($draft,'r+b');
        try {
            if (fseek($file,$draft['offset'])!==0) throw new RuntimeException('Vorschau konnte nicht fortgesetzt werden.');
            $deadline=microtime(true)+3;
            while ($draft['computed']<count($draft['items']) && microtime(true)<$deadline) {
                $index=$draft['computed'];
                $item=$draft['items'][$index];
                [$summary,$payload]=self::calculate($db,$item,$draft['settings'],$draft['token'].':'.$index);
                $length=strlen($payload);
                if (fwrite($file,$payload)!==$length) throw new RuntimeException('Temporärer Vorschauordner hat keinen freien Speicher.');
                $draft['items'][$index]=$item+['summary'=>self::encode($summary),'offset'=>$draft['offset'],'length'=>$length];
                $draft['offset']+=$length;
                $draft['computed']++;
            }
        } finally {
            fclose($file);
        }
    }

    public static function draftPlayers(array $draft,int $number): ?array {
        if ($number<1 || $number>$draft['computed']) return null;
        $item=$draft['items'][$number-1];
        $file=self::previewStream($draft,'rb');
        try {
            return ['club'=>$item['club_name'],'players'=>self::decode(gzdecode(self::readPayload($file,$item)))];
        } finally {
            fclose($file);
        }
    }

    public static function enqueue(DbConnection $db,int $admin,array $draft): int {
        if ($admin!==$draft['admin'] || $draft['settings']['as_of']<getNowAsTimestamp()-3600
            || !$draft['items'] || count($draft['items'])!==$draft['computed']) {
            throw new DomainException('Bitte zuerst eine vollständige Vorschau berechnen.');
        }
        if (self::isBulk($draft['settings'])) self::assertTestWorldIdle($db);
        if ($draft['settings']['mode']==='replace_youth' && !self::canReplaceYouth($db)) {
            throw new DomainException('Der Austausch ist nach Beginn des Testlaufs gesperrt.');
        }
        return TrainingCenterService::atomic($db,static function()use($db,$admin,$draft) {
            $now=getNowAsTimestamp();
            $affected=0;
            RmdSpotlightService::query($db,"INSERT INTO rmd_testworld_run(admin_id,state,options,created_at,updated_at,draft_token)
                VALUES (?,'queued',?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)",
                [$admin,self::encode($draft['settings']),$now,$now,$draft['token']],$affected);
            $run=(int)$db->connection->insert_id;
            if (!$affected) return $run;
            $file=self::previewStream($draft,'rb');
            try {
                foreach ($draft['items'] as $index=>$item) {
                    self::query($db,"INSERT INTO rmd_testworld_item(run_id,number,league_id,club_id,club_name,state,plan,summary,payload)
                        VALUES (?,?,?,?,?,'preview',?,?,?)",[$run,$index+1,$item['league_id'],$item['club_id'],$item['club_name'],
                        $item['plan'],$item['summary'],self::readPayload($file,$item)]);
                }
            } finally {
                fclose($file);
            }
            return $run;
        });
    }

    public static function run(DbConnection $db,int $id): ?array {
        return self::query($db,'SELECT * FROM rmd_testworld_run WHERE id=?',[$id])[0]??null;
    }

    public static function recent(DbConnection $db): array {
        return self::query($db,'SELECT id,state,created_at FROM rmd_testworld_run ORDER BY id DESC LIMIT 12');
    }

    public static function progress(DbConnection $db,int $id,int $page): array {
        $counts=self::query($db,'SELECT state,COUNT(*) n FROM rmd_testworld_item WHERE run_id=? GROUP BY state',[$id]);
        $offset=max(0,min(40000,($page-1)*25));
        $items=self::query($db,'SELECT number,club_id,club_name,state,plan,summary FROM rmd_testworld_item WHERE run_id=?
            ORDER BY number LIMIT 25 OFFSET '.$offset,[$id]);
        $totals=self::query($db,"SELECT
            SUM(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(plan,'$.stadium'))='true',FALSE)) clubs,
            SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(plan,'$.pro')) AS UNSIGNED)) pro,
            SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(plan,'$.youth')) AS UNSIGNED)>0
                AND CAST(JSON_UNQUOTE(JSON_EXTRACT(plan,'$.known_youth')) AS UNSIGNED)=0) youth_teams,
            SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(plan,'$.youth')) AS UNSIGNED)>0
                AND CAST(JSON_UNQUOTE(JSON_EXTRACT(plan,'$.known_youth')) AS UNSIGNED)>0) topups,
            SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(plan,'$.youth')) AS UNSIGNED)) youth,
            SUM(IF(state='done',COALESCE(JSON_LENGTH(JSON_EXTRACT(plan,'$.replace_ids')),0),0)) replaced_youth,
            SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(summary,'$.wages')) AS UNSIGNED)) wages,
            SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(summary,'$.pro.market')) AS UNSIGNED)
                + CAST(JSON_UNQUOTE(JSON_EXTRACT(summary,'$.youth.market')) AS UNSIGNED)) market
            FROM rmd_testworld_item WHERE run_id=?",[$id])[0];
        $created=array_column(self::query($db,'SELECT kind,COUNT(*) n FROM rmd_testworld_origin WHERE run_id=? GROUP BY kind',[$id]),'n','kind');
        foreach (['clubs'=>'club','pro'=>'pro','youth'=>'youth'] as $label=>$kind) $totals['created_'.$label]=$created[$kind]??0;
        $current=self::query($db,"SELECT club_name,JSON_UNQUOTE(JSON_EXTRACT(plan,'$.league')) league FROM rmd_testworld_item
            WHERE run_id=? AND state IN ('preview','planning') ORDER BY number LIMIT 1",[$id])[0]??null;
        return ['counts'=>array_column($counts,'n','state'),'items'=>$items,'totals'=>$totals,'current'=>$current];
    }

    public static function playerPreview(DbConnection $db,int $run,int $number): ?array {
        $item=self::query($db,"SELECT club_name,payload FROM rmd_testworld_item
            WHERE run_id=? AND number=? AND state='preview' AND payload IS NOT NULL",[$run,$number])[0]??null;
        if (!$item) return null;
        return ['club'=>$item['club_name'],'players'=>self::decode(gzdecode($item['payload']))];
    }

    public static function command(DbConnection $db,int $id,string $command): void {
        $run=self::run($db,$id);
        if ($run) {
            $options=self::decode($run['options']);
            if (self::isBulk($options)) self::assertTestWorldIdle($db,!empty($options['setup_only']));
        }
        [$from,$to]=match($command) {
            'confirm'=>['review','queued'],
            'retry'=>['failed','queued'],
            'retry_preview'=>['plan_failed','planning'],
            default=>throw new DomainException('Unbekannte Aktion.'),
        };
        $affected=0;
        RmdSpotlightService::query($db,'UPDATE rmd_testworld_run SET state=?,updated_at=?,error_text=NULL WHERE id=? AND state=?',
            [$to,time(),$id,$from],$affected);
        if (!$affected) throw new DomainException('Der Auftrag hat inzwischen einen anderen Status.');
    }

    public static function quickAvailable(DbConnection $db): bool {
        return self::ready($db);
    }

    private static function assertTestWorldIdle(DbConnection $db,bool $setupOnly=false): void {
        if (!self::ready($db)) throw new DomainException('Bitte die ausstehenden Generator-Migrationen anwenden.');
        if (!$setupOnly && !RmdTestSeasonCenter::legacyTestWorldAuthorized($db)) {
            throw new DomainException('Dieser ältere Auftrag benötigt die ursprünglich freigegebene Testdatenbank.');
        }
        $current=RmdTestSeasonRun::current($db);
        if (($current && !in_array($current['state'],['completed','cancelled'],true))
            || (SeasonMaintenanceService::ready($db) && SeasonMaintenanceService::active($db))) {
            throw new DomainException('Während eines Saisonprobelaufs oder Saisonwechsels ist die Generierung pausiert.');
        }
    }

    private static function isBulk(array $options): bool {
        return ($options['mode']??null)==='quick_complete' || (($options['mode']??null)==='complete' && empty($options['explicit_new_clubs']));
    }

    private static function runEligibility(DbConnection $db): string {
        if (RmdTestSeasonCenter::legacyTestWorldAuthorized($db)) return '';
        return " AND (JSON_UNQUOTE(JSON_EXTRACT(options,'$.mode'))='quick_complete'
                AND JSON_UNQUOTE(JSON_EXTRACT(options,'$.setup_only'))='true'
            OR JSON_UNQUOTE(JSON_EXTRACT(options,'$.mode')) NOT IN ('quick_complete','replace_youth')
                AND (JSON_UNQUOTE(JSON_EXTRACT(options,'$.mode'))<>'complete' OR JSON_EXTRACT(options,'$.explicit_new_clubs') IS NOT NULL))";
    }

    public static function bulkRun(DbConnection $db): ?array {
        return self::query($db,"SELECT id,state,error_text FROM rmd_testworld_run
            WHERE (JSON_UNQUOTE(JSON_EXTRACT(options,'$.mode'))='quick_complete'
                OR (JSON_UNQUOTE(JSON_EXTRACT(options,'$.mode'))='complete' AND JSON_EXTRACT(options,'$.explicit_new_clubs') IS NULL))"
            .self::runEligibility($db)." ORDER BY state IN ('queued','failed','planning','plan_failed','review') DESC,id DESC LIMIT 1")[0]??null;
    }

    public static function queueQuick(DbConnection $db,int $admin): int {
        $setupOnly=!RmdTestSeasonCenter::legacyTestWorldAuthorized($db);
        self::assertTestWorldIdle($db,$setupOnly);
        if (!RmdTestSquadService::acquireClubNameLock($db)) throw new DomainException('Der Generator arbeitet bereits. Bitte erneut versuchen.');
        try {
            $existing=self::bulkRun($db);
            if ($existing && in_array($existing['state'],['queued','failed','planning','plan_failed','review'],true)) {
                return (int)$existing['id'];
            }
            $draft=self::draft($db,$admin,['tw_league'=>'all','include_youth'=>'1'],false,true,$setupOnly);
            if (!$draft['items']) return 0;
            return TrainingCenterService::atomic($db,static function()use($db,$admin,$draft) {
                self::query($db,"INSERT INTO rmd_testworld_run(admin_id,state,options,created_at,updated_at,draft_token) VALUES (?,'queued',?,?,?,?)",
                    [$admin,self::encode($draft['settings']),time(),time(),$draft['token']]);
                $run=(int)$db->connection->insert_id;
                foreach (array_chunk($draft['items'],80,true) as $items) {
                    $args=[];
                    foreach ($items as $index=>$item) array_push($args,$run,$index+1,$item['league_id'],$item['club_id'],$item['club_name'],$item['plan']);
                    self::query($db,'INSERT INTO rmd_testworld_item(run_id,number,league_id,club_id,club_name,state,plan) VALUES '
                        .implode(',',array_fill(0,count($items),"(?,?,?,?,?,'planning',?)")),$args);
                }
                return $run;
            });
        } finally {
            RmdTestSquadService::releaseClubNameLock($db);
        }
    }

    public static function quickStep(DbConnection $db,int $id,bool $resume=false): array {
        $run=self::run($db,$id);
        $options=$run?self::decode($run['options']):[];
        if (!self::isBulk($options)) throw new DomainException('Testwelt-Auftrag nicht gefunden.');
        self::assertTestWorldIdle($db,!empty($options['setup_only']));
        if ($resume && in_array($run['state'],['failed','plan_failed','review'],true)) {
            self::command($db,$id,match($run['state']) {'failed'=>'retry','plan_failed'=>'retry_preview',default=>'confirm'});
        }
        if (in_array(self::run($db,$id)['state'],['queued','planning'],true)) self::work($db,$id);
        $run=self::run($db,$id);
        $counts=array_column(self::query($db,'SELECT state,COUNT(*) n FROM rmd_testworld_item WHERE run_id=? GROUP BY state',[$id]),'n','state');
        return ['id'=>$id,'state'=>$run['state'],'error'=>$run['error_text'],'processed'=>(int)($counts['done']??0)+(int)($counts['skipped']??0),
            'total'=>array_sum($counts),'skipped'=>(int)($counts['skipped']??0)];
    }

    public static function work(DbConnection $db,int $onlyRun=0): void {
        if (!self::ready($db) || (SeasonMaintenanceService::ready($db)&&SeasonMaintenanceService::active($db))) return;
        if (!RmdTestSquadService::acquireClubNameLock($db)) return;
        try {
            $eligible=self::runEligibility($db);
            $run=self::query($db,"SELECT * FROM rmd_testworld_run WHERE state IN ('planning','queued')".$eligible
                .($onlyRun?' AND id=?':'').' ORDER BY id LIMIT 1',$onlyRun?[$onlyRun]:[])[0]??null;
            if (!$run) return;
            $id=(int)$run['id'];
            $planning=$run['state']==='planning';
            $options=self::decode($run['options']);
            $quick=$options['mode']==='quick_complete';
            if (self::isBulk($options)) {
                $current=RmdTestSeasonRun::current($db);
                if ($current && !in_array($current['state'],['completed','cancelled'],true)) return;
            }
            $source=$planning||$quick?'planning':'preview';
            try {
                $bulk=self::isBulk($options);
                $deadline=microtime(true)+($onlyRun?5:($bulk?12:6));
                for ($i=0;$i<($bulk?150:12) && microtime(true)<$deadline;$i++) {
                    $item=self::query($db,'SELECT * FROM rmd_testworld_item WHERE run_id=? AND state=? ORDER BY number LIMIT 1',[$id,$source])[0]??null;
                    if (!$item) {
                        if (!$planning && $bulk) self::finalizeYouthAssignments($db,$id);
                        self::query($db,'UPDATE rmd_testworld_run SET state=?,updated_at=? WHERE id=?',
                            [$planning?'review':'done',time(),$id]);
                        break;
                    }
                    if ($planning) self::preview($db,$run,$item);
                    elseif ($quick) {
                        [$summary,$profile]=self::calculate($db,$item,$options,$id.':'.$item['number'],true);
                        self::save($db,$run,$item,$summary,$profile);
                    } else self::save($db,$run,$item);
                }
            } catch (Throwable $exception) {
                self::query($db,'UPDATE rmd_testworld_run SET state=?,updated_at=?,error_text=? WHERE id=?',
                    [$planning?'plan_failed':'failed',time(),mb_substr(($item['club_name']??'Auftrag').' · '.$exception->getMessage(),0,500),$id]);
            }
        } finally {
            RmdTestSquadService::releaseClubNameLock($db);
        }
    }

    private static function checkedLeague(DbConnection $db,int $id,bool $lock=false): array {
        $league=self::query($db,"SELECT * FROM liga WHERE id=? AND COALESCE(is_reserve,0)=0".($lock?' FOR UPDATE':''),[$id])[0]??null;
        if (!$league || !self::configuredLeague($league)) throw new DomainException('Die Profiliga ist nicht mehr verfügbar.');
        return $league;
    }

    private static function preview(DbConnection $db,array $run,array $item): void {
        [$summary,$payload]=self::calculate($db,$item,self::decode($run['options']),$run['id'].':'.$item['number']);
        self::query($db,"UPDATE rmd_testworld_item SET state='preview',summary=?,payload=? WHERE run_id=? AND number=? AND state='planning'",
            [self::encode($summary),$payload,(int)$run['id'],(int)$item['number']]);
    }

    private static function calculate(DbConnection $db,array $item,array $options,string $seed,bool $raw=false): array {
        $league=self::checkedLeague($db,(int)$item['league_id']);
        $nation=RmdTestSquadService::leagueNation($league);
        $plan=self::decode($item['plan']);
        $replacement=$options['mode']==='replace_youth';
        $retained=[];
        if ($replacement && !self::canReplaceYouth($db)) throw new DomainException('Die Testwelt hat den zulässigen Zeitpunkt für einen Austausch überschritten.');
        if ((int)$item['club_id']>0) {
            $club=(int)$item['club_id'];
            if ($plan['youth']) {
                $cutoff=$options['youth_cutoff']??date('Y-m-d',$options['as_of']);
                $members=self::youthMembers($db,$club,$cutoff);
                if (count($members)!==$plan['known_youth']) throw new DomainException('Der Jugendkader von '.$item['club_name'].' wurde geändert. Bitte eine neue Vorschau berechnen.');
                $youthSignature=self::youthSignature($members);
                $retained=$members;
                if ($replacement) {
                    $replace=self::replacementCandidates($db,$club,$members);
                    if (array_map('intval',array_column($replace,'id'))!==$plan['replace_ids']) {
                        throw new DomainException('Die austauschbaren Jugendspieler haben sich verändert. Bitte neu planen.');
                    }
                    $options['replacement_positions']=array_map(static fn($row)=>PlayerRatingService::position($row['position_main']),$replace);
                    $retained=array_values(array_filter($members,static fn($row)=>!in_array((int)$row['id'],$plan['replace_ids'],true)));
                    $youthSignature=hash('sha256',self::encode($members));
                }
                $eligible=array_filter($retained,static fn($p)=>!empty($p['eligible']));
                $options['youth_positions']=array_count_values(array_map('strval',array_column($eligible,'position_main')));
                $options['youth_names']=array_fill_keys(array_map(static fn($p)=>RmdTestSquadService::nameKey($p['firstname'].' '.$p['lastname']),$members),true);
            }
            if ($plan['pro']) {
                $members=self::query($db,"SELECT vorname,nachname,position_main,position FROM spieler WHERE verein_id=? AND status=1
                    AND COALESCE(team_type,'first')='first'",[$club]);
                $options['pro_names']=array_fill_keys(array_map(static fn($p)=>RmdTestSquadService::nameKey($p['vorname'].' '.$p['nachname']),$members),true);
                if ($options['mode']==='quick_complete') {
                    $options['pro_positions']=array_count_values(array_map(static fn($p)=>PlayerRatingService::position($p['position_main']?:PlayerAttributeDefinitionService::defaultMainPositionFromGroup($p['position'])),$members));
                }
            }
        }
        $reference=(int)$item['club_id']>0?CompetitionStrengthService::realCompetitionForClub($db,(int)$item['club_id']):null;
        $baseCurve=CompetitionStrengthService::forTeam($db,(int)$league['id'],0,'first');
        $curve=$baseCurve;
        if (empty($curve['revision']) && trim((string)$league['land'])!==$nation) {
            $curve=CompetitionStrengthService::starter($league['name'],$nation,(int)$league['league_level']);
        }
        $basis=$reference ?? (empty($curve['revision'])?CompetitionStrengthService::ratingDefaults(
            LeagueReputationService::countryCode($nation)??'',(int)$league['league_level'],true):null);
        if ($basis) {
            $curve['mean_value']=((float)$basis['rating_low']+(float)$basis['rating_high'])/2;
            $curve['index_value']=(float)$basis['lqi'];
        }
        $curve['spread']=max(3.2,min(7.5,$curve['spread']*.35));
        $curve['tail_pct']=min(4,$curve['tail_pct']);
        $options['level']=$plan['level'];
        $difference=RmdTestSquadService::LEVELS[$plan['level']];
        if (empty($plan['stadium']) && ($plan['known_strength']??0)>0) {
            $difference=PlayerRatingService::clamp(($plan['known_strength']-$curve['mean_value'])*0.6,-7,8);
            $levels=RmdTestSquadService::LEVELS;
            uasort($levels,static fn($a,$b)=>abs($a-$difference)<=>abs($b-$difference));
            $options['level']=array_key_first($levels);
        }
        $options['bias']=$difference+RmdTestSquadService::random($seed,'club',-7,7)/10;
        $options['reference']=$reference['competition_key']??null;
        $options=RmdTestSquadService::applyAgeProfile($options,$seed);
        $pro=RmdTestSquadService::roster($league,$options,$seed,$plan['pro'],false,$curve);
        $academy=null;
        $youth=[];
        if ($plan['youth']) {
            $clubSeed=RmdTestSquadService::nameKey($nation.':'.$item['club_name']);
            $academy=RmdTestYouthProfile::club($db,(int)$item['club_id'],$clubSeed);
            $youthCurve=$baseCurve;
            if (empty($youthCurve['revision'])) {
                $youthCurve=CompetitionStrengthService::starter($league['name'],$nation,(int)$league['league_level']);
                $defaults=CompetitionStrengthService::ratingDefaults(LeagueReputationService::countryCode($nation)??'',(int)$league['league_level']);
                $youthCurve['index_value']=$defaults['lqi']??$youthCurve['index_value'];
            }
            $youthOptions=array_replace($options,['target'=>null,'bias'=>0,'philosophy'=>null,'youth_profile'=>$academy,
                'level'=>$academy['label'],'reference'=>null]);
            $youth=RmdTestSquadService::roster($league,$youthOptions,$seed,$plan['youth'],true,$youthCurve);
        }
        $wages=array_sum(array_column($pro,'vertrag_gehalt'));
        $budget=$plan['stadium']?RmdClubInitialization::budget():$plan['budget'];
        $stadium=$plan['stadium']?(int)round(max(2500,34000/(max(1,(int)$league['league_level'])**0.9)*(1+$options['bias']/15)),-2):0;
        $reputation=$plan['stadium']?(int)round(PlayerRatingService::clamp(($curve['index_value']??$curve['mean_value'])*.7
            +($curve['mean_value']+$options['bias'])*.3,1,100)):null;
        $transferBudget=$plan['stadium']?(int)round(max(0,($budget-$wages)*.35),-3):null;
        $youthStats=self::summarize($youth,'strength');
        if ($academy) {
            $aged=array_merge($youth,array_map(static function($row)use($options) {
                $age=GamePlayerDevelopmentService::age($row,$options['as_of']);
                $row['age']=$age>0?(int)$age:0;
                return $row;
            },$retained));
            $youthStats['academy']=$academy['label'];
            $youthStats['roster']=self::summarize($aged,'strength');
            $categories=[];
            foreach ($aged as $player) {
                $meta=json_decode((string)($player[GamePlayerDevelopmentService::STATE]??''),true)['initial_rating']??[];
                if (($meta['source']??'')==='rmd-synthetic' && isset($meta['youth_category'])) {
                    $category=$meta['youth_category'];
                    $categories[$category]=($categories[$category]??0)+1;
                }
            }
            $youthStats['major']=$categories['major']??0;
            $youthStats['exceptional']=$categories['exceptional']??0;
        }
        $summary=['pro'=>self::summarize($pro,'w_staerke'),'youth'=>$youthStats,
            'budget'=>$budget,'stadium'=>$stadium,'wages'=>$wages,'reference'=>$options['reference'],
            'reputation'=>$reputation,'transfer_budget'=>$transferBudget,'youth_signature'=>$youthSignature??null,'philosophy'=>$options['philosophy']??null,
            'issues'=>array_values(array_filter([
                !$plan['stadium']&&!$plan['has_stadium']?'Stadion fehlt':null,
                $budget<$wages?'Grundgehälter übersteigen vorhandenes Budget':null,
                !$pro && $plan['known_pro']<11?'Profikader unvollständig':null,
                !$youth && $plan['known_youth']<YouthInternationalCompetition::MIN_PLAYERS?'Jugendkader unvollständig':null,
                $plan['remaining']?$plan['remaining'].' Vereinsplätze unbesetzt':null,
                $youth && !$replacement && !RmdYouthCompetitionPlan::leagues($db,$league['land']) && !self::youthTarget($db,$league)
                    ?'Nationale Jugendliga ist nicht eindeutig eingerichtet.':null,
                $youth && !$replacement && (RmdYouthCompetitionPlan::leagues($db,$league['land'])
                    || !YouthLeagueDataService::getOpenSeasonIdForLand($db,$league['land']))
                    ?'Die Jugendmannschaft wird bei der nächsten Saisonplanung automatisch einer nationalen Jugendliga zugeordnet.':null,
            ]))];
        $profile=['pro'=>$pro,'youth'=>$youth];
        return [$summary,$raw?$profile:gzencode(self::encode($profile),4)];
    }

    public static function readiness(DbConnection $db,int $run): array {
        $groups=self::query($db,"SELECT DISTINCT L.* FROM rmd_testworld_item M JOIN liga L ON L.id=M.league_id
            WHERE M.run_id=? ORDER BY L.land,L.name",[$run]);
        foreach ($groups as &$league) $league['league_id']=$league['id'];
        unset($league);
        $scope=array_column($groups,null,'league_id');
        $clubs=array_values(array_filter(self::clubs($db),static fn($club)=>isset($scope[$club['liga_id']]) && (int)$club['status']===1));
        $global=self::query($db,"SHOW TABLES LIKE 'season_cycle'")?self::query($db,"SELECT id,start_date,status FROM season_cycle WHERE status IN ('setup','planned','active') AND start_date>0
            ORDER BY start_date LIMIT 1")[0]??null:null;
        $youth=YouthInternationalCompetition::assess($db,array_map('intval',array_column($clubs,'id')),(int)($global['start_date']??0));
        $issues=[];
        $counts=array_count_values(array_column($clubs,'liga_id'));
        $options=self::decode(self::query($db,'SELECT options FROM rmd_testworld_run WHERE id=?',[$run])[0]['options']??'{}');
        foreach ($groups as $league) {
            if (($league['visibility_mode']??'active')==='disabled') $issues[]=$league['name'].' · Spielbetrieb ist deaktiviert.';
            if (!empty($options['explicit_new_clubs']) || ($options['mode']??'')==='manual') continue;
            $size=self::leagueSize($db,$league);
            $count=$counts[$league['id']]??0;
            if ($size===null) $issues[]=$league['name'].' · Staffelgröße unbekannt.';
            elseif ($size!==$count) $issues[]=$league['name'].' · '.$count.' von '.$size.' vorgesehenen Vereinsplätzen belegt.';
        }
        foreach ($clubs as $club) {
            $missing=[];
            if (!$club['stadion_id']) $missing[]='Stadion fehlt';
            if ($club['pro']<11) $missing[]='weniger als elf Profis';
            foreach ($youth[(int)$club['id']]['issues']??[] as $problem) $missing[]=$problem;
            if ($missing) $issues[]=$club['name'].' · '.implode(', ',$missing).'.';
        }
        if (!$global) $issues[]='Ein beginnender oder aktiver Saisonzyklus fehlt.';
        if (!RmdSeasonExecution::ready($db)) $issues[]='Die automatische Saisonfortschaltung ist noch nicht eingerichtet.';
        if (!YouthInternationalCompetition::installed($db)) $issues[]='Youth-League-Migration fehlt.';
        if (!DatabaseMigrationService::isMigrationApplied($db,'202612100005')) $issues[]='Die Startplatzmigration für die internationalen Wettbewerbe fehlt.';
        if (PlayerEvolutionCycleService::activation($db)===[]) $issues[]='Der reguläre Entwicklungsstart wartet auf Freigabe.';
        return ['clubs'=>count($clubs),'leagues'=>count($groups),'issues'=>array_values(array_unique($issues))];
    }

    private static function youthSignature(array $members): string {
        $columns=array_flip(['id','firstname','lastname','position_main','geburtstag']);
        return hash('sha256',self::encode(array_map(static fn($row)=>array_intersect_key($row,$columns),$members)));
    }

    private static function summarize(array $rows,string $strength): array {
        $values=array_values(array_filter(array_column($rows,$strength),static fn($value)=>is_numeric($value) && $value>0));
        $potentials=array_values(array_filter(array_column($rows,'potenzial'),static fn($value)=>is_numeric($value) && $value>0));
        $ages=array_values(array_filter(array_column($rows,'age')));
        return ['n'=>count($rows),'age'=>$ages?array_sum($ages)/count($ages):null,
            'average'=>$values?array_sum($values)/count($values):null,'min'=>$values?min($values):null,'max'=>$values?max($values):null,
            'potential'=>$potentials?[min($potentials),max($potentials)]:[],
            'potential_average'=>$potentials?array_sum($potentials)/count($potentials):null,
            'nationalities'=>array_count_values(array_filter(array_column($rows,'nation'))),
            'market_range'=>$rows?[min(array_column($rows,'marktwert')),max(array_column($rows,'marktwert'))]:[],
            'positions'=>array_count_values(array_filter(array_column($rows,'position_main'))),'ages'=>array_count_values($ages),
            'market'=>array_sum(array_column($rows,'marktwert'))];
    }

    private static function save(DbConnection $db,array $run,array $item,?array $summary=null,?array $profile=null): void {
        TrainingCenterService::atomic($db,static function()use($db,$run,$item,$summary,$profile) {
            $key=[(int)$run['id'],(int)$item['number']];
            $plan=self::decode($item['plan']);
            $summary??=self::decode($item['summary']);
            $options=self::decode($run['options']);
            $profile??=self::decode(gzdecode($item['payload']));
            $quick=$options['mode']==='quick_complete';
            if ($profile['youth'] && empty($summary['youth']['academy'])) {
                self::skip($db,$key,'Die Jugendvorschau stammt aus einem älteren Modell. Bitte neu berechnen.');
                return;
            }
            $replacement=$options['mode']==='replace_youth';
            if ($replacement && !self::canReplaceYouth($db)) {
                self::skip($db,$key,'Der Austausch ist nach Beginn des Testlaufs gesperrt.');
                return;
            }
            $league=self::checkedLeague($db,(int)$item['league_id'],true);
            $club=(int)$item['club_id'];
            if ($club) {
                $row=self::query($db,"SELECT id FROM verein WHERE id=? AND liga_id=? AND status=1
                    AND COALESCE(nationalteam,'0')='0' AND COALESCE(is_reserve,0)=0
                    AND COALESCE(team_type,'first')='first' FOR UPDATE",[$club,(int)$league['id']])[0]??null;
                if (!$row) throw new DomainException('Ein Zielverein wurde seit der Vorschau verschoben oder deaktiviert.');
                if (!empty($options['setup_only']) && !self::query($db,'SELECT 1 FROM verein V WHERE V.id=? AND '.self::setupSquads('V.id'),[$club])) {
                    self::skip($db,$key,'Der Verein hat inzwischen einen bestehenden Kader außerhalb des Generators.');
                    return;
                }
                if ($profile['pro'] && $options['mode']!=='manual') {
                    $currentPro=self::query($db,"SELECT id FROM spieler WHERE verein_id=? AND status=1
                        AND COALESCE(team_type,'first')='first' FOR UPDATE",[$club]);
                    if (count($currentPro)!==($quick?(int)$plan['known_pro']:0)) {
                        self::skip($db,$key,'Profikader wurde seit der Planung verändert.');
                        return;
                    }
                }
                if ($profile['youth']) {
                    $current=self::youthMembers($db,$club,$options['youth_cutoff']??date('Y-m-d',$options['as_of']),true);
                    $signature=$replacement?hash('sha256',self::encode($current)):self::youthSignature($current);
                    if (count($current)!==($plan['known_youth']??0)
                        || (!empty($summary['youth_signature']) && $signature!==$summary['youth_signature'])) {
                        self::skip($db,$key,'Der Jugendkader wurde seit der Vorschau verändert. Bitte neu planen.');
                        return;
                    }
                }
            } else {
                if ($league['land']!==$plan['nation'] && RmdTestSquadService::leagueNation($league)!==$plan['nation']) {
                    self::skip($db,$key,'Die Nation der Liga hat sich seit der Vorschau geändert. Bitte neu planen.');
                    return;
                }
                if (empty($options['explicit_new_clubs'])) {
                    $target=self::leagueSize($db,$league)??($quick?18:null);
                    if ($target===null || $target!==(int)($plan['target']??0)) {
                        self::skip($db,$key,'Die Staffelgröße hat sich seit der Vorschau geändert. Bitte neu planen.');
                        return;
                    }
                    $teamCount=count(self::query($db,"SELECT id FROM verein WHERE liga_id=?
                        AND COALESCE(nationalteam,'0')='0' AND COALESCE(is_reserve,0)=0
                        AND COALESCE(team_type,'first')='first' FOR UPDATE",[(int)$league['id']]));
                    if ($teamCount>=$target) {
                        self::skip($db,$key,'Die Liga hat ihre Sollgröße inzwischen erreicht.');
                        return;
                    }
                }
                if (self::query($db,"SELECT V.id FROM verein V WHERE LOWER(TRIM(V.name))=LOWER(TRIM(?))
                    LIMIT 1",[$item['club_name']])) {
                    self::skip($db,$key,'Ein gleichnamiger Verein ist bereits vorhanden.');
                    return;
                }
                $capacity=$summary['stadium'];
                $standing=(int)round($capacity*.23);
                $vip=max(40,(int)round($capacity*.012));
                $stadium=self::insert($db,'stadium',['name'=>mb_substr($item['club_name'],0,22,'UTF-8').'-Stadion','stadt'=>mb_substr(($plan['city']??'')?:$item['club_name'],0,30,'UTF-8'),
                    'land'=>RmdTestSquadService::leagueNation($league),'p_sitz'=>$capacity-$standing-$vip,'p_steh'=>$standing,'p_vip'=>$vip,'p_haupt_sitz'=>0,'p_haupt_steh'=>0],$key);
                $club=self::insert($db,'club',['name'=>$item['club_name'],'kurz'=>mb_strtoupper(mb_substr($item['club_name'],0,3)),
                    'liga_id'=>(int)$league['id'],'stadion_id'=>$stadium,'finanz_budget'=>RmdClubInitialization::newClub([])['finanz_budget'],'strength'=>$summary['pro']['average']??0,
                    'reputation'=>$summary['reputation'],'transfer_budget'=>$summary['transfer_budget'],
                    'status'=>'1','team_type'=>'first','is_reserve'=>0,'nationalteam'=>'0',
                    'preis_stehen'=>$league['preis_steh']??0,'preis_sitz'=>$league['preis_sitz']??0,'preis_vip'=>$league['preis_vip']??0,
                    'preis_haupt_stehen'=>$league['preis_steh']??0,'preis_haupt_sitze'=>$league['preis_sitz']??0],$key);
            }
            if ($replacement) {
                $candidates=self::replacementCandidates($db,$club,$current);
                if (array_map('intval',array_column($candidates,'id'))!==$plan['replace_ids']) {
                    self::skip($db,$key,'Seit der Vorschau sind sportliche Daten oder Importdaten hinzugekommen.');
                    return;
                }
                self::replaceYouth($db,$club,$candidates,$profile['youth']);
            }
            foreach ($replacement?[]:['pro','youth'] as $kind) {
                if (self::isBulk($options) && self::batchPlayers($db,$kind,$profile[$kind],$club,$key)) continue;
                foreach ($profile[$kind] as $row) {
                    $row[$kind==='pro'?'verein_id':'team_id']=$club;
                    self::insert($db,$kind,$row,$key);
                }
            }
            if (!$replacement && $profile['youth']) {
                $youthLeagues=RmdYouthCompetitionPlan::leagues($db,$league['land']);
                // Finalize national plans after the last club; published season memberships remain protected.
                if ($youthLeagues && !empty($options['setup_only']) && RmdYouthCompetitionPlan::integrityReady($db)) {
                    self::query($db,'INSERT INTO rmd_youth_assignment_pending(verein_id) VALUES (?) ON DUPLICATE KEY UPDATE verein_id=verein_id',[$club]);
                } elseif ($youthLeagues && (!self::isBulk($options) || count($youthLeagues)>1)) {
                    RmdYouthCompetitionPlan::noticeSquad($db,$club,RmdTestSeasonCenter::seasonTimestamp($db));
                } elseif (!$youthLeagues && !self::assignYouth($db,$league,$club,$key)) {
                    $summary['issues'][]='Jugendliga oder offene Saison ohne Spielplan fehlt. Zuordnung im Saisonplan prüfen.';
                }
            }
            self::query($db,"UPDATE rmd_testworld_item SET state='done',club_id=?,payload=NULL,summary=? WHERE run_id=? AND number=?",
                [$club,self::encode($summary),...$key]);
        });
    }

    private static function finalizeYouthAssignments(DbConnection $db,int $run): void {
        if (!RmdYouthCompetitionPlan::integrityReady($db)) return;
        $countries=self::query($db,"SELECT DISTINCT L.land FROM rmd_testworld_item I JOIN liga L ON L.id=I.league_id
            WHERE I.run_id=? AND I.state='done' AND JSON_EXTRACT(I.plan,'$.youth')>0",[$run]);
        foreach ($countries as $country) {
            $nation=(string)$country['land'];
            try {
                RmdYouthCompetitionPlan::prepare($db,$nation,RmdTestSeasonCenter::seasonTimestamp($db),true);
            } catch (DomainException $error) {
                // A national planning conflict can be resolved from the youth league centre.
                error_log('Testwelt-Jugendzuordnung '.$nation.': '.$error->getMessage());
            }
        }
    }

    private static function replaceYouth(DbConnection $db,int $club,array $candidates,array $players): void {
        if (count($candidates)!==count($players)) throw new LogicException('Vorschau und Austauschliste unterscheiden sich.');
        foreach ($players as $index=>$row) {
            $old=$candidates[$index];
            $values=array_intersect_key($row+['position_second'=>null,'position_third'=>null],$old);
            $fields=[]; $params=[];
            foreach ($values as $key=>$value) {
                if ($value===null || $value==='') {
                    $fields[]="`$key`=DEFAULT";
                } else {
                    $fields[]="`$key`=?";
                    $params[]=$value;
                }
            }
            self::query($db,'UPDATE youthplayer SET '.implode(',',$fields).' WHERE id=? AND team_id=?',
                [...$params,(int)$old['id'],$club]);
        }
    }

    private static function assignYouth(DbConnection $db,array $league,int $club,array $key): bool {
        if (RmdYouthCompetitionPlan::leagues($db,$league['land'])) return false;
        $season=(int)YouthLeagueDataService::getOpenSeasonIdForLand($db,$league['land']);
        $youthLeague=self::youthTarget($db,$league,true);
        if (!$season || !$youthLeague) return false;
        if (self::query($db,'SELECT id FROM youth_league_membership WHERE saison_id=? AND verein_id=? LIMIT 1',[$season,$club])) return true;
        if (YouthLeagueDataService::countLeagueMatches($db,$youthLeague,$season)>0) return false;
        $entry=['youth_league_id'=>$youthLeague,'verein_id'=>$club,'saison_id'=>$season];
        if (RmdYouthCompetitionPlan::integrityReady($db)) {
            $entry['season_cycle_id']=(int)(RmdYouthCompetitionPlan::cycleScope($db,$season)['cycle']??0);
            if (!$entry['season_cycle_id']) return false;
        }
        self::insert($db,'youth_entry',$entry,$key);
        return true;
    }

    private static function youthTarget(DbConnection $db,array $league,bool $lock=false): ?int {
        static $cache=[];
        $cacheKey=spl_object_id($db->connection).':'.$league['id'];
        if (!$lock && array_key_exists($cacheKey,$cache)) return $cache[$cacheKey];
        $tables=self::query($db,"SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('youth_league','youth_league_membership','youthmatch')
            AND ENGINE='InnoDB'");
        if (count($tables)!==3 || !YouthLeagueDataService::isEnabled()) return null;
        $matches=self::query($db,'SELECT id,level FROM youth_league WHERE LOWER(TRIM(land))=LOWER(TRIM(?)) ORDER BY id'
            .($lock?' FOR UPDATE':''),[$league['land']]);
        $sameTier=array_values(array_filter($matches,static fn($row)=>(int)$row['level']===(int)$league['league_level']));
        $target=count($sameTier)===1?(int)$sameTier[0]['id']:(count($matches)===1?(int)$matches[0]['id']:null);
        if (!$lock) $cache[$cacheKey]=$target;
        return $target;
    }

    /** Join generated youth squads to their configured competition when a season is prepared. */
    public static function assignYouthForSeason(DbConnection $db,int $youthLeague,int $season): void {
        if (!RmdCalendarContractService::installed($db)
            || YouthLeagueDataService::countLeagueMatches($db,$youthLeague,$season)>0) return;
        $youth=self::query($db,'SELECT id,land FROM youth_league WHERE id=?',[$youthLeague])[0]??null;
        if (!$youth) return;
        $candidates=self::query($db,"SELECT L.*,V.id club FROM liga L JOIN verein V ON V.liga_id=L.id
            WHERE L.land=? AND V.status=1 AND COALESCE(V.is_reserve,0)=0
            AND COALESCE(V.team_type,'first')='first' AND COALESCE(V.nationalteam,'0')='0'
            AND EXISTS (SELECT 1 FROM rmd_testworld_item I WHERE I.club_id=V.id AND I.state='done'
                AND JSON_EXTRACT(I.plan,'$.youth')>0)
            AND NOT EXISTS (SELECT 1 FROM youth_league_membership M WHERE M.verein_id=V.id AND M.saison_id=?)",[$youth['land'],$season]);
        foreach ($candidates as $league) {
            if (self::youthTarget($db,$league)!==$youthLeague) continue;
            RmdYouthCompetitionPlan::insertMembership($db,$youthLeague,(int)$league['club'],$season);
        }
    }

    private static function skip(DbConnection $db,array $key,string $issue): void {
        self::query($db,"UPDATE rmd_testworld_item SET state='skipped',payload=NULL,summary=JSON_ARRAY_APPEND(COALESCE(summary,JSON_OBJECT('issues',JSON_ARRAY())), '$.issues', ?)
            WHERE run_id=? AND number=?",[$issue,...$key]);
    }

    private static function batchPlayers(DbConnection $db,string $kind,array $rows,int $club,array $key): bool {
        if (!$rows) return true;
        if (!str_contains(strtolower($db->connection->server_info),'mariadb')) return false;
        $table=self::TABLES[$kind];
        $owner=$kind==='pro'?'verein_id':'team_id';
        $known=self::columns($db,$table);
        $rows=array_map(static fn($row)=>array_intersect_key([$owner=>$club]+$row,$known),$rows);
        $present=[];
        foreach ($rows as $row) $present+=$row;
        $columns=array_keys($present);
        $fields='`'.implode('`,`',$columns).'`';
        $tuples=[];
        $params=[];
        foreach ($rows as $row) {
            $parts=[];
            foreach ($columns as $column) {
                $value=$row[$column]??null;
                if ((string)$value==='') {
                    $parts[]='DEFAULT';
                } else {
                    $parts[]='?';
                    $params[]=$value;
                }
            }
            $tuples[]='('.implode(',',$parts).')';
        }
        $inserted=self::query($db,"INSERT INTO $table ($fields) VALUES ".implode(',',$tuples).' RETURNING id',$params);
        if (count($inserted)!==count($rows)) throw new RuntimeException('Anlage der Spielerdaten konnte nicht verifiziert werden.');
        $origins=[];
        foreach ($inserted as $row) array_push($origins,$kind,(int)$row['id'],...$key);
        self::query($db,'INSERT INTO rmd_testworld_origin(kind,entity_id,run_id,item_number) VALUES '
            .implode(',',array_fill(0,count($rows),'(?,?,?,?)')),$origins);
        return true;
    }

    private static function columns(DbConnection $db,string $table): array {
        static $fields;
        $fields??=new WeakMap();
        $known=$fields[$db->connection]??[];
        if (!isset($known[$table])) {
            $known[$table]=array_flip(array_column(self::query($db,"SHOW COLUMNS FROM $table"),'Field'));
            $fields[$db->connection]=$known;
        }
        return $known[$table];
    }

    private static function insert(DbConnection $db,string $kind,array $values,array $key): int {
        $table=self::TABLES[$kind];
        $fieldsToStore=array_intersect_key($values,self::columns($db,$table));
        if ($kind==='youth') $entity=YouthPlayersDataService::insertGeneratedProfile($db,$fieldsToStore,false);
        else {
            $db->queryInsert($fieldsToStore,$table);
            $entity=(int)$db->getLastInsertedId();
        }
        if (!$entity) throw new RuntimeException('Anlage konnte nicht verifiziert werden.');
        self::query($db,'INSERT INTO rmd_testworld_origin(kind,entity_id,run_id,item_number) VALUES (?,?,?,?)',[$kind,$entity,...$key]);
        return $entity;
    }
}
