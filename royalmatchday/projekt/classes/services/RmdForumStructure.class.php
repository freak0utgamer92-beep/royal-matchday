<?php

/** Stable bindings for the existing community forum and TeamCenter. */
final class RmdForumStructure {
    public const MIGRATION='202612200001';
    private const COMPETITION_CATEGORIES = [
        'league' => 'Ligabetrieb',
        'cup' => 'Nationale Pokalwettbewerbe',
        'international' => 'Internationale Wettbewerbe',
    ];
    private const PUBLIC_BOARDS=[
        'official'=>['Royal Matchday – Offizielles',['Ankündigungen','Entwicklungsupdates','Entwicklertagebuch','Spielregeln und Regeländerungen','Wartungsarbeiten und technische Informationen','Offizielle Entscheidungen','Community-Abstimmungen']],
        'community'=>['Community',['Allgemeine Diskussion','Vorstellungen neuer Mitglieder','Wünsche und Verbesserungsvorschläge','Feedback zu Royal Matchday','Community-Events','Umfragen','Realer Fußball','Off-Topic']],
        'clubs'=>['Vereinsmanagement',['Vereinsvorstellungen','Vereinstagebücher','Vereinsentwicklung','Mannschaften und Kader','Taktik und Aufstellung','Training','Jugend und Talente','Reservemannschaften','Finanzen und Sponsoren','Stadion und Vereinsinfrastruktur','Managerkarrieren']],
        'transfers'=>['Transfermarkt',['Allgemeine Transferdiskussion','Spielerangebote','Spielergesuche','Leihangebote','Leihgesuche','Transfergerüchte','Abgeschlossene Transfers','Transferbewertungen und Diskussionen']],
        'media'=>['Royal Media',['Nachrichten aus der Spielwelt','Interviews','Reportagen und Hintergrundberichte','Vereinsnews','Pressekonferenzen','Diskussionen zu redaktionellen Beiträgen','fmTV']],
        'organization'=>['Vereinsvergabe und Organisation',['Freie Vereine','Vereinsbewerbungen','Vereinswechsel','Managerwechsel','Team-Bewerbungen','Organisatorische Informationen']],
        'justice'=>['Sportgericht und offizielle Entscheidungen',['Veröffentlichte Entscheidungen','Offizielle Bekanntmachungen','Regelwerksfragen']],
        'support'=>['Support und Hilfe',['Hilfe und Fragen','Einsteigerhilfe','Fehler melden','Bekannte Probleme','Behobene Fehler','Anleitungen und Tutorials']],
        'archive'=>['Archiv',['Abgeschlossene Community-Themen','Ältere Bekanntmachungen','Vergangene Projekte und Diskussionen','Sonstige archivierte Inhalte']],
    ];
    private const INTERNAL=[
        'team'=>['RMD-Team – Allgemein',['Interne Ankündigungen','Allgemeiner Teamaustausch','Aufgaben und Organisation','Team-Besprechungen','Termine und Abwesenheiten','Team-Handbuch','Interne Verbesserungsvorschläge'],['team-allgemein','team-ankuendigungen','organisation','aufgaben','abwesenheiten']],
        'admin'=>['Administration – Intern',['Organisation und Internes','Projektleitung','Besprechungen','Konzepte und Feature-Entwicklung','Entwicklung und Technik','Interne Roadmap','Planung des Spielbetriebs','Season Center und Saisonplanung','Öffentliche Vorstellungen und Texte','Bewerbungen und Personal','Administrative Entscheidungen','Testberichte und Qualitätssicherung','Internes Archiv'],['admin-allgemein','entwicklung','technik','projektplanung','spielbetrieb','tests']],
        'league_director'=>['Ligadirektoren – Intern',['Organisation der Ligaleitung','Planung und Koordination','Ligaleiterbesprechungen','Aufgabenverteilung','Redaktionelle Qualitätssicherung','Saisonplanung','Auszeichnungen und Abstimmungen','Interne Entscheidungen','Archiv'],['ligadirektoren','koordination','saisonplanung']],
        'league_editor'=>['Ligaleiter – Intern',['Ligaleitung und Organisation','Spielbetrieb','Spieltagsvorberichte','Spieltagsnachberichte','Medienzentrum und Interviews','Saisonvorbereitung','Liga-Auszeichnungen','Ligaleiter-Handbuch','Aufgaben und Rückfragen','Archiv'],['ligaleiter','spielbetrieb','medienzentrum','vorberichte','nachberichte','auszeichnungen']],
        'transfer_committee'=>['Transferkomitee – Intern',['Organisation und Bekanntmachungen','Offene Transferprüfungen','Auffällige Transfers','Laufende Prüfverfahren','Rückfragen und Abstimmungen','Abgeschlossene Prüfungen','Transferregelwerk','Archiv'],['transferkomitee','transferpruefungen','rueckfragen']],
        'sport_court'=>['Sportgericht – Intern',['Organisation','Eingegangene Verfahren','Laufende Verfahren','Interne Beratungen','Beweismittel und Stellungnahmen','Entscheidungen und Urteile','Abgeschlossene Verfahren','Regelwerk','Archiv'],['sportgericht','verfahren','entscheidungen']],
        'import_helper'=>['Import-Helfer – Intern',['Organisation und Bekanntmachungen','Vereinsimport','Kaderimport','Offene Vereins- und Kaderaufgaben','Transfermarkt-Zuordnungen','FMInside-Zuordnungen','Fehlerhafte Spielerzuordnungen','Rückfragen und Qualitätssicherung','Import-Handbuch','Abgeschlossene Aufgaben','Archiv'],['import-helfer','vereinsimport','kaderimport','spielerzuordnung']],
    ];
    private static function q(DbConnection $db,string $sql,array $args=[]): array {return RmdSpotlightService::query($db,$sql,$args);}
    public static function ready(DbConnection $db): bool {return (bool)self::q($db,"SHOW TABLES LIKE 'forum_board'") && (bool)self::q($db,"SHOW COLUMNS FROM forum_board LIKE 'rmd_key'");}
    public static function assignments(DbConnection $db,int $id): array {return RmdTeamCenter::ready($db)?RmdTeamCenter::active($db,$id,time()):[];}
    public static function roleAllowed(string $role,int $league,string $country,array $assignments,bool $admin): bool {
        if ($admin || $role==='') return true;
        if ($role==='admin') return false;
        foreach ($assignments as $assignment) {
            $actual=$assignment['team_role'];
            if ($role==='team' || $actual===$role || ($role==='league_editor' && $actual==='league_director')) {
                if (!$league || ((!(int)$assignment['league_id'] || (int)$assignment['league_id']===$league) && ($assignment['country']==='' || $assignment['country']===$country))) return true;
            }
        }
        return false;
    }
    public static function allowedBoards(DbConnection $db,int $uid,bool $admin,string $permission): array {
        if (!self::q($db,"SELECT id FROM user WHERE id=? AND status='1'",[$uid])) return [];
        $rows=array_column(self::q($db,'SELECT B.*,C.active category_active,C.archived category_archived,C.visibility category_visibility'.
            (self::ready($db)?',C.rmd_role category_role':'').' FROM forum_board B JOIN forum_category C ON C.id=B.category_id'),null,'id');
        $ready=self::ready($db);
        $assignments=$ready?self::assignments($db,$uid):[];
        $visibleCompetitionKeys=$ready?self::competitions($db):[];
        $user=[];$group=[];
        if (!$admin && self::q($db,"SHOW TABLES LIKE 'forum_permission'")) {
            foreach(self::q($db,'SELECT board_id,permission_key,decision FROM forum_user_permission WHERE user_id=?',[$uid]) as $rule)$user[$rule['board_id']][$rule['permission_key']]=$rule['decision'];
            foreach(self::q($db,'SELECT P.board_id,P.permission_key,P.decision FROM forum_permission P JOIN forum_user_group G ON G.group_id=P.group_id WHERE G.user_id=?',[$uid]) as $rule) {
                $prior=$group[$rule['board_id']][$rule['permission_key']]??'inherit';
                if ($prior!=='deny' && $rule['decision']!=='inherit') $group[$rule['board_id']][$rule['permission_key']]=$rule['decision'];
            }
        }
        $check=static function(int $id,string $key)use($rows,$assignments,$admin,$user,$group,$visibleCompetitionKeys,$ready):bool {
            $visited=[];
            while($id>0) {
                if (isset($visited[$id]) || !isset($rows[$id])) return false;
                $visited[$id]=true;$row=$rows[$id];
                if (!$row['active'] || $row['archived'] || !$row['category_active'] || $row['category_archived']) return false;
                if ($ready && preg_match('/^(league|cup|cup-id|international):[^:]+/',(string)($row['rmd_key']??''),$match)
                    && !isset($visibleCompetitionKeys[$match[0]])) return false;
                if (!$admin) {
                    $role=$row['rmd_role']??'';$categoryRole=$row['category_role']??'';
                    if (!self::roleAllowed($categoryRole,0,'',$assignments,false) || !self::roleAllowed($role,(int)($row['rmd_league_id']??0),$row['rmd_country']??'',$assignments,false)) return false;
                    $decision=$user[$id][$key]??'inherit';
                    if ($decision==='inherit')$decision=$group[$id][$key]??'inherit';
                    if ($decision==='deny') return false;
                    if ($key==='moderate' && $decision!=='allow') return false;
                    if ($decision!=='allow' && !$role && !$categoryRole && ($row['visibility']!=='public' || $row['category_visibility']!=='public')) return false;
                }
                $id=(int)$row['parent_id'];$key='view';
            }
            return true;
        };
        $ids=[];foreach($rows as $id=>$row)if($check((int)$id,'view') && $check((int)$id,$permission))$ids[]=(int)$id;
        return $ids;
    }
    private static function category(DbConnection $db,string $key,string $title,int $order,string $role=''): int {
        $row=self::q($db,'SELECT id FROM forum_category WHERE rmd_key=?',[$key])[0]??null;
        if ($row) return (int)$row['id'];
        $existing=self::q($db,'SELECT id FROM forum_category WHERE title=? AND visibility=? AND rmd_key IS NULL ORDER BY id LIMIT 2',[$title,$role?'private':'public']);
        if (count($existing)===1 && !$role) {
            self::q($db,'UPDATE forum_category SET rmd_key=? WHERE id=?',[$key,(int)$existing[0]['id']]);return (int)$existing[0]['id'];
        }
        self::q($db,'INSERT INTO forum_category(title,sort_order,visibility,created_at,rmd_key,rmd_role) VALUES(?,?,?,?,?,?)',[$title,$order,$role?'private':'public',time(),$key,$role]);
        return (int)$db->getLastInsertedId();
    }
    private static function board(DbConnection $db,int $category,int $parent,string $key,string $name,int $order,string $role='',int $league=0,string $country='',bool $container=false): int {
        $row=self::q($db,'SELECT id,title FROM forum_board WHERE rmd_key=?',[$key])[0]??null;
        if ($row) {
            if ($league && $container && $row['title']!==$name) self::q($db,'UPDATE forum_board SET title=? WHERE id=?',[$name,(int)$row['id']]);
            return (int)$row['id'];
        }
        $existing=self::q($db,'SELECT id FROM forum_board WHERE category_id=? AND parent_id=? AND title=? AND visibility=? AND rmd_key IS NULL ORDER BY id LIMIT 2',[$category,$parent,$name,$role?'private':'public']);
        if (!$role && !$parent && $key==='community:0' && !$existing) $existing=self::q($db,"SELECT id FROM forum_board WHERE category_id=? AND parent_id=0 AND slug='allgemeines' AND visibility='public' AND rmd_key IS NULL",[$category]);
        if (!$role && count($existing)===1) {
            $id=(int)$existing[0]['id'];self::q($db,'UPDATE forum_board SET rmd_key=?,rmd_league_id=?,rmd_country=? WHERE id=?',[$key,$league,$country,$id]);return $id;
        }
        self::q($db,'INSERT INTO forum_board(category_id,parent_id,title,slug,sort_order,visibility,read_only,upload_enabled,created_at,rmd_key,rmd_role,rmd_league_id,rmd_country) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$category,$parent,$name,'rmd-'.substr(hash('sha256',$key),0,30),$order,$role?'private':'public',$container?1:0,$container?0:1,time(),$key,$role,$league,$country]);
        return (int)$db->getLastInsertedId();
    }
    public static function synchronize(DbConnection $db): void {
        $lock=self::q($db,"SELECT GET_LOCK(CONCAT('rmd-forum:',MD5(DATABASE())),10) acquired")[0]['acquired']??0;
        if (!$lock) throw new RuntimeException('Forumsynchronisierung läuft bereits.');
        try {TrainingCenterService::atomic($db,static function()use($db){
            $i=0;foreach (self::PUBLIC_BOARDS as $key=>[$title,$boards]) {
                $category=self::category($db,$key,$title,++$i*10);
                foreach ($boards as $index=>$name) self::board($db,$category,0,$key.':'.$index,$name,($index+1)*10);
            }
            self::synchronizeCompetitions($db);
            if (self::q($db,"SHOW COLUMNS FROM forum_board LIKE 'rmd_visibility_archived'")) {
                self::q($db,"UPDATE forum_board B JOIN liga L ON L.id=B.rmd_league_id SET B.archived=1,B.rmd_visibility_archived=1 WHERE B.rmd_key LIKE 'internal:league:%' AND COALESCE(NULLIF(L.visibility_mode,''),'active')<>'active' AND B.archived=0");
                self::q($db,"UPDATE forum_board B JOIN liga L ON L.id=B.rmd_league_id SET B.archived=0,B.rmd_visibility_archived=0 WHERE B.rmd_key LIKE 'internal:league:%' AND COALESCE(NULLIF(L.visibility_mode,''),'active')='active' AND B.rmd_visibility_archived=1");
            }
            $internal=self::category($db,'internal','RMD-Team – Intern',150,'team');
            foreach(self::INTERNAL as $role=>[$name,$boards,$channels]) {
                $root=self::board($db,$internal,0,'internal:'.$role,$name,10,$role,0,'',true);
                foreach($boards as $i=>$text)self::board($db,$internal,$root,'internal:'.$role.':'.$i,$text,($i+1)*10,$role);
                if ($role==='league_editor')foreach(self::q($db,"SELECT id,name,land FROM liga WHERE is_reserve=0 AND COALESCE(NULLIF(visibility_mode,''),'active')='active' ORDER BY land,name") as $league)self::board($db,$internal,$root,'internal:league:'.$league['id'],$league['name'].' – Intern ('.$league['land'].')',100,$role,(int)$league['id'],$league['land']);
                self::chat($db,$role,$name,$channels);
                if ($role==='admin') {
                    $tests=self::board($db,$internal,$root,'internal:admin:11',$boards[11],120,'admin');
                    self::board($db,$internal,$tests,'internal:demo:preview','Fiktive Vorberichte',10,'admin');
                    self::board($db,$internal,$tests,'internal:demo:review','Fiktive Nachberichte',20,'admin');
                }
            }
        });} finally {self::q($db,"SELECT RELEASE_LOCK(CONCAT('rmd-forum:',MD5(DATABASE())))");}
    }
    public static function isCompetitionRoot(array $board): bool {
        return (int)$board['parent_id']===0 && (bool)preg_match('/^(league|cup|cup-id|international):[^:]+$/', $board['rmd_key'] ?? '');
    }

    private static function competitions(DbConnection $db): array {
        $competitions = [];
        foreach (self::q($db, "SELECT id,name,land FROM liga
            WHERE COALESCE(is_reserve,0)=0 AND COALESCE(NULLIF(visibility_mode,''),'active')='active'
            ORDER BY land,league_level,name,id") as $row) {
            $competitions['league:'.$row['id']] = ['league',$row['name'],(int)$row['id'],(string)$row['land']];
        }

        $cups = array_column(self::q($db,"SELECT id,name,archived FROM cup WHERE name IS NOT NULL"),null,'name');
        $configurations = self::q($db,"SELECT id,country_key,country_code,country_name,display_name,active,competition_type,competitioncore_rules
            FROM competition_config WHERE competition_type IN ('national_cup','international_club') ORDER BY id");
        $native = CompetitionCoreConfiguration::international();
        $seasonNames = [];
        foreach (self::q($db,"SELECT DISTINCT config_id,cup_name FROM competition_season WHERE cup_name<>''") as $row) {
            $seasonNames[$row['config_id']][]=$row['cup_name'];
        }
        $hiddenCups=LeagueVisibilityService::hiddenNationalCups($db);
        foreach ($configurations as $config) {
            $name = trim($config['display_name']);
            if ($config['competition_type']==='national_cup') {
                if (!$config['active'] || $name==='' || in_array($name,$hiddenCups,true) || ($cups[$name]['archived'] ?? '0')==='1') continue;
                $code = $config['country_code'] ?: $config['country_key'];
                foreach (CompetitionCoreConfiguration::NATIONS as $nationCode=>$nation) {
                    if ($nation[3]===$name || $nation[0]===$config['country_name']) {
                        $code=$nationCode;
                        break;
                    }
                }
                $key = isset(CompetitionCoreConfiguration::NATIONS[$code]) ? 'cup:'.$code
                    : (isset($cups[$name]) ? 'cup-id:'.$cups[$name]['id'] : 'cup:config-'.$config['id']);
                $competitions[$key] = ['cup',$name,0,$config['country_name'],$seasonNames[$config['id']]??[]];
                continue;
            }

            $code = $config['country_key'];
            $rules = json_decode($config['competitioncore_rules'] ?? '',true);
            if (($rules['squad'] ?? $native[$code]['squad'] ?? '')!=='senior') continue;
            $name = $native[$code]['name'] ?? $name;
            $legacy = (string)preg_replace('/^UEFA /','',$name);
            $runtime = (string)getConfig('intcomp_'.$code.'_name',$legacy);
            $cup = $cups[$runtime] ?? $cups[$name] ?? $cups[$legacy] ?? null;
            $enabled = match($code) {
                'cl','el' => (int)getConfig('intcomp_enabled',1)===1,
                'ecl' => (int)getConfig('intcomp_enabled',1)===1 && SeasonSchedulerService::conferenceLeagueEnabled($db),
                default => (bool)$config['active'],
            };
            if ($name==='' || !$enabled || ($cup && $cup['archived']==='1')) continue;
            $competitions['international:'.$code] = ['international',$name,0,'',[$runtime,$legacy]];
        }
        return $competitions;
    }

    private static function labels(string $type): array {
        $labels = ['preview'=>'Vorberichte','review'=>'Nachberichte'];
        if ($type!=='league') $labels['draw']='Auslosungen';
        return $labels;
    }

    private static function synchronizeCompetitions(DbConnection $db): void {
        $categories = [];
        foreach (self::COMPETITION_CATEGORIES as $type=>$title) {
            $categories[$type] = self::category($db,'competition-'.$type,$title,50+count($categories));
        }
        $managed = [];
        $position = [];
        foreach (self::competitions($db) as $key=>[$type,$name,$league,$country]) {
            $category = $categories[$type];
            $order = $position[$type] = ($position[$type] ?? 0)+10;
            $root = self::board($db,$category,0,$key,$name,$order,'',$league,$country,true);
            $managed[$root] = [$category,0,$name,$order,$league,$country];
            $childOrder = 0;
            foreach (self::labels($type) as $suffix=>$label) {
                $childOrder += 10;
                $id = self::board($db,$category,$root,$key.':'.$suffix,$label,$childOrder,'',$league,$country);
                $managed[$id] = [$category,$root,$label,$childOrder,$league,$country];
            }
        }
        $hasArchiveFlag = (bool)self::q($db,"SHOW COLUMNS FROM forum_board LIKE 'rmd_visibility_archived'");
        foreach ($managed as $id=>$row) {
            self::q($db,'UPDATE forum_board SET category_id=?,parent_id=?,title=?,sort_order=?,rmd_league_id=?,rmd_country=?'.
                ($hasArchiveFlag?',archived=IF(rmd_visibility_archived=1,0,archived),rmd_visibility_archived=0':'').' WHERE id=?',[...$row,$id]);
        }
        $old = (int)(self::q($db,"SELECT id FROM forum_category WHERE rmd_key='competition'")[0]['id'] ?? 0);
        if ($old) self::q($db,'UPDATE forum_category SET archived=1 WHERE id=?',[$old]);
        if ($hasArchiveFlag) {
            $scope = implode(',',[...array_values($categories),$old]);
            $keep = implode(',',array_keys($managed) ?: [0]);
            self::q($db,"UPDATE forum_board SET archived=1,rmd_visibility_archived=1
                WHERE category_id IN ($scope) AND id NOT IN ($keep) AND archived=0");
        }
    }

    public static function syncCompetitionChanges(DbConnection $db): void {
        $existing = array_column(self::q($db,"SELECT B.rmd_key,B.title FROM forum_board B
            JOIN forum_category C ON C.id=B.category_id
            WHERE C.rmd_key IN ('competition-league','competition-cup','competition-international')
                AND B.rmd_key IS NOT NULL AND B.rmd_visibility_archived=0"),'title','rmd_key');
        $expected = [];
        foreach (self::competitions($db) as $key=>[$type,$name]) {
            $expected[$key] = $name;
            foreach (self::labels($type) as $suffix=>$label) $expected[$key.':'.$suffix] = $label;
        }
        if (array_diff_assoc($expected,$existing) || array_diff_assoc($existing,$expected)) self::synchronize($db);
    }

    public static function reportBoard(DbConnection $db,int $league,string $cup,bool $review): int {
        if (!self::ready($db)) return 0;
        return self::competitionBoard($db,$league,$cup,$review?'review':'preview');
    }

    public static function drawBoard(DbConnection $db,string $cup): int {
        return $cup==='' ? 0 : self::competitionBoard($db,0,$cup,'draw');
    }

    private static function competitionBoard(DbConnection $db,int $league,string $cup,string $suffix): int {
        if ($cup==='') {
            $key='league:'.$league;
            if (!self::q($db,"SELECT id FROM liga WHERE id=? AND COALESCE(is_reserve,0)=0 AND COALESCE(NULLIF(visibility_mode,''),'active')='active'",[$league])) return 0;
        } else {
            $key='';
            foreach (self::competitions($db) as $candidate=>$competition) {
                if ($competition[0]!=='league' && in_array(mb_strtolower(trim($cup)),array_map('mb_strtolower',[$competition[1],...($competition[4]??[])]),true)) {
                    $key=$candidate;
                    break;
                }
            }
            if ($key==='') return 0;
        }
        return (int)(self::q($db,"SELECT B.id FROM forum_board B JOIN forum_board P ON P.id=B.parent_id
            JOIN forum_category C ON C.id=P.category_id AND C.id=B.category_id
            WHERE B.rmd_key=? AND P.rmd_key=?
                AND B.visibility='public' AND P.visibility='public' AND C.visibility='public'
                AND B.active=1 AND P.active=1 AND C.active=1 AND B.archived=0 AND P.archived=0 AND C.archived=0", [$key.':'.$suffix,$key])[0]['id'] ?? 0);
    }
    public static function logo(DbConnection $db,array $board): ?string {
        if (!empty($board['rmd_league_id'])) {
            $row=self::q($db,'SELECT name,logo FROM liga WHERE id=?',[(int)$board['rmd_league_id']])[0]??[];
            return ClubCenterService::asset('uploads/league',$row['logo']??null)
                ?? ClubCenterService::competitionLogo($db,$row['name']??null);
        }
        $key=$board['rmd_key']??'';
        if (preg_match('/^international:(cl|el|ecl|sc)(?::|$)/',$key,$match)) {
            $code=$match[1];
            $path=InternationalCompetitionModel::getCompetitionLogoPath($code);
            $base=rtrim((string)getConfig('context_root',''),'/');
            if ($base!=='' && str_starts_with($path,$base.'/')) $path=substr($path,strlen($base));
            if (preg_match('~^https?://~i',$path) && filter_var($path,FILTER_VALIDATE_URL) && !parse_url($path,PHP_URL_USER)) return $path;
            $relative=ltrim((string)parse_url($path,PHP_URL_PATH),'/');
            if (!parse_url($path,PHP_URL_HOST) && preg_match('~^(img|uploads)/[a-zA-Z0-9_./%-]+$~D',$relative)
                && !str_contains(rawurldecode($relative),'..') && is_file(BASE_FOLDER.'/'.rawurldecode($relative))) return $relative;
            $central=ClubCenterService::competitionLogo($db,$board['title']);
            if ($central) return $central;
            $trophy=ltrim(InternationalCompetitionModel::getCompetitionTrophyPath($code),'/');
            return $trophy && is_file(BASE_FOLDER.'/'.$trophy)?$trophy:null;
        }
        return preg_match('/^(cup|cup-id|international|international-youth|youth|youth-id):[^:]+$/',$key)?ClubCenterService::competitionLogo($db,$board['title']):null;
    }
    public static function publishReport(DbConnection $db,WebSoccer $website,int $newsId): int {
        if (!self::ready($db) || !self::q($db,"SHOW COLUMNS FROM forum_thread LIKE 'rmd_news_id'")) return 0;
        $news=LeagueNewsDataService::getNewsByIdIncludingUnpublished($db,$newsId);
        if (!$news || (int)$news['published']!==1 || !MatchdayReport::isMatchday($news['category'])) return 0;
        $review=$news['category']===LeagueNewsDataService::CAT_SPIELTAG_BERICHT;
        $board=self::reportBoard($db,(int)$news['liga_id'],(string)($news['cup_pokalname']??''),$review);
        if (!$board) return 0;
        $html=MatchdayReport::fromNews($website,$db,$newsId);
        if ($html==='') return 0;
        $author=(int)$news['author_user_id'];
        if (!$author || !self::q($db,'SELECT id FROM user WHERE id=?',[$author])) return 0;
        $title=mb_substr(($review?'Nachbericht':'Vorbericht').' | '.$news['title'],0,240);
        $body=trim(html_entity_decode(strip_tags($html),ENT_QUOTES,'UTF-8'));
        return TrainingCenterService::atomic($db,static function()use($db,$newsId,$board,$author,$title,$body,$html){
            self::q($db,'SELECT id FROM forum_board WHERE id=? FOR UPDATE',[$board]);
            $existing=self::q($db,'SELECT id FROM forum_thread WHERE rmd_news_id=? FOR UPDATE',[$newsId])[0]??null;
            if ($existing) {
                $thread=(int)$existing['id'];
                self::q($db,'UPDATE forum_thread SET title=?,updated_at=? WHERE id=?',[$title,time(),$thread]);
                self::q($db,'UPDATE forum_post SET body=?,rmd_report_html=?,updated_at=? WHERE thread_id=? AND rmd_report_html IS NOT NULL AND deleted_at=0',[$body,$html,time(),$thread]);
                return $thread;
            }
            $now=time();self::q($db,'INSERT INTO forum_thread(board_id,user_id,title,created_at,updated_at,last_post_at,rmd_news_id) VALUES(?,?,?,?,?,?,?)',[$board,$author,$title,$now,$now,$now,$newsId]);
            $thread=(int)$db->getLastInsertedId();self::q($db,'INSERT INTO forum_post(thread_id,user_id,body,created_at,updated_at,rmd_report_html) VALUES(?,?,?,?,?,?)',[$thread,$author,$body,$now,$now,$html]);
            $post=(int)$db->getLastInsertedId();self::q($db,'UPDATE forum_thread SET last_post_id=? WHERE id=?',[$post,$thread]);return $thread;
        });
    }
    public static function publishDemo(DbConnection $db,int $author,string $scenario,array $pair): array {
        if (!self::ready($db) || !RmdIngameAdmin::hasRank($db,$author)) throw new DomainException('Ein verknüpfter RMD-Administrator wird benötigt.');
        return TrainingCenterService::atomic($db,static function()use($db,$author,$scenario,$pair){
            $result=[];
            foreach(['preview','review'] as $kind) {
                $board=(int)(self::q($db,"SELECT id FROM forum_board WHERE rmd_key=? AND visibility='private' AND rmd_role='admin' AND active=1 AND archived=0 FOR UPDATE",['internal:demo:'.$kind])[0]['id']??0);
                if (!$board) throw new DomainException('Geschütztes Testforum fehlt.');
                $key=$scenario.':'.$kind;
                $existing=self::q($db,'SELECT id FROM forum_thread WHERE rmd_demo_key=?',[$key])[0]??null;
                if ($existing) {$result[$kind]=(int)$existing['id'];continue;}
                $now=time();$title=mb_substr('[FIKTIV] '.$pair[$kind.'_title'],0,240);$html=$pair[$kind.'_html'];
                self::q($db,'INSERT INTO forum_thread(board_id,user_id,title,created_at,updated_at,last_post_at,rmd_demo_key) VALUES(?,?,?,?,?,?,?)',[$board,$author,$title,$now,$now,$now,$key]);
                $thread=(int)$db->getLastInsertedId();
                self::q($db,'INSERT INTO forum_post(thread_id,user_id,body,created_at,updated_at,rmd_report_html) VALUES(?,?,?,?,?,?)',[$thread,$author,strip_tags($html),$now,$now,$html]);
                $post=(int)$db->getLastInsertedId();self::q($db,'UPDATE forum_thread SET last_post_id=? WHERE id=?',[$post,$thread]);$result[$kind]=$thread;
            }
            return $result;
        });
    }
    public static function requireSafeMove(DbConnection $db,int $from,int $to): void {
        if ($from===$to || !self::ready($db)) return;
        $rows=self::q($db,'SELECT B.rmd_role,B.visibility,C.visibility category_visibility,C.rmd_role category_role FROM forum_board B JOIN forum_category C ON C.id=B.category_id WHERE B.id IN (?,?)',[$from,$to]);
        foreach($rows as $row) if ($row['rmd_role'] || $row['category_role'] || $row['visibility']!=='public' || $row['category_visibility']!=='public') throw new DomainException('Geschützte Themen bleiben in ihrem ursprünglichen Forum.');
    }
    private static function chat(DbConnection $db,string $role,string $name,array $channels): void {
        $category=self::q($db,'SELECT id FROM community_chat_category WHERE rmd_role=?',[$role])[0]['id']??0;
        if (!$category) {
            self::q($db,'INSERT INTO community_chat_category(name,sort_order,rmd_role,permissions) VALUES(?,100,?,?)',[$name,$role,'{"*":{"read":"deny","write":"deny"}}']);$category=(int)$db->getLastInsertedId();
        }
        $i=0;foreach($channels as $channel) {
            $slug='rmd-'.substr(hash('sha256',$role.':'.$channel),0,16);
            self::q($db,'INSERT IGNORE INTO community_chat_channel(slug,category_id,name,sort_order,permissions,rmd_role) VALUES(?,?,?,?,?,?)',[$slug,(int)$category,'#'.$channel,++$i*10,'{"*":{"read":"deny","write":"deny"}}',$role]);
        }
    }
}
