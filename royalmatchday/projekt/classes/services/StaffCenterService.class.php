<?php

final class StaffCenterService {
    public const COURSE_FEE = 5000;
    public const TABS = ['overview'=>'Übersicht','roster'=>'Mein Stab','market'=>'Mitarbeitermarkt','tasks'=>'Aufgaben & Verantwortung','contracts'=>'Verträge','effects'=>'Wirkungen','board'=>'Vorstand'];
    public const MODES = ['self'=>'Selbst','recommend'=>'Empfehlung','auto'=>'Automatisch'];
    public const TASKS = [
        'training'=>['coaching','Mannschaftstraining','co_trainer','training',true],
        'formation'=>['coaching','Aufstellung der Profis','co_trainer','formation',false],
        'tactics'=>['coaching','Taktikvorschläge','tactical_analyst','formation',false],
        'live'=>['coaching','Live-Wechsel und taktische Eingriffe','co_trainer','matches',false],
        'reserve'=>['coaching','Aufstellung der Reserve','reserve_trainer','formation',false],
        'youth'=>['coaching','Aufstellung der Jugend','youth_trainer','youth-formation',true],
        'promote'=>['coaching','Beförderung von Jugendspielern','youth_director','youth',false],
        'load'=>['medical','Belastungssteuerung','fitness_trainer','training-center',false],
        'recovery'=>['medical','Regenerationsplanung','physiotherapist','training',true],
        'medicine'=>['medical','Medizinische Betreuung','team_doctor','training-center',false],
        'opponents'=>['analysis','Gegneranalyse','tactical_analyst','matches',false],
        'scouting'=>['analysis','Scoutingaufträge','chief_scout','scouting-center',false],
        'talents'=>['analysis','Nachwuchssuche','youth_scout','youthscouting',false],
        'search'=>['sport','Transfersuche','sport_director','scouting-center',false],
        'transfer'=>['sport','Transferverhandlungen','sport_director','transfermarket',false],
        'renew'=>['sport','Spielervertragsverlängerungen','contract_manager','myteam',true],
        'loans'=>['sport','Spielpraxis verliehener Spieler','loan_coordinator','myteam',true],
        'wages'=>['sport','Gehaltsstruktur des Spielerkaders','contract_analyst','finances',true],
        'travel'=>['finance','Auswärtsreisen planen','travel_coordinator','myschedule',true],
        'language'=>['sport','Sprachkurse','translator','squad',false],
        'sponsor_offers'=>['finance','Sponsorenangebote prüfen','sponsorship_manager','sponsor',true],
        'sponsor'=>['finance','Sponsorenverhandlungen vorbereiten','sponsorship_manager','sponsor',false],
        'sponsor_sign'=>['finance','Sponsorenverträge prüfen und abschließen','sponsorship_manager','sponsor',true],
        'sponsor_renew'=>['finance','Sponsorenverlängerungen vorbereiten','sponsorship_manager','sponsor',true],
        'sponsor_ads'=>['finance','Bandenwerbung prüfen','sponsorship_manager','sponsor',true],
        'sponsor_naming'=>['finance','Stadionnamensrechte prüfen','sponsorship_manager','sponsor',false],
        'finance'=>['finance','Finanzplanung','finance_manager','finances',false],
        'tickets'=>['finance','Eintrittspreise','ticket_manager','tickets',true],
        'season_tickets'=>['finance','Dauerkartenverwaltung','ticket_manager','ticketing',false],
        'stadium'=>['finance','Stadionwartung','stadium_manager','stadium',false],
        'grass'=>['finance','Rasenpflege','greenkeeper','stadium',false],
        'maintenance'=>['finance','Gebäudewartung','infrastructure_manager','stadiumenvironment',false],
        'build'=>['finance','Gebäudeausbau','infrastructure_manager','stadiumenvironment',false],
        'fanshop'=>['fans','Fanshopverwaltung','fanshop_manager','fanshop',false],
        'catering'=>['fans','Cateringverwaltung','catering_manager','stadiumenvironment',false],
        'media'=>['fans','Öffentlichkeitsarbeit','press_officer','office',false],
        'fans'=>['fans','Fanbetreuung','fan_officer','office',false],
        'fan_actions'=>['fans','Fanaktionen organisieren','fan_officer','fan-ecosystem',true],
        'fan_clubs'=>['fans','Fanclubs betreuen','fan_officer','fan-ecosystem',true],
        'fan_expectations'=>['fans','Fanerwartungen analysieren','fan_officer','fan-ecosystem',true],
        'fan_surveys'=>['fans','Fanumfragen durchführen','fan_officer','fan-ecosystem',true],
        'fan_conflicts'=>['fans','Konflikte bearbeiten','fan_officer','fan-ecosystem',true],
        'fan_international'=>['fans','Internationale Fanpflege','fan_officer','fan-ecosystem',true],
    ];
    public const REVIEW_TASKS = [
        'sponsor_offers'=>'sponsorship_manager','sponsor'=>'sponsorship_manager','sponsor_sign'=>'sponsorship_manager',
        'sponsor_renew'=>'sponsorship_manager','sponsor_ads'=>'sponsorship_manager','sponsor_naming'=>'sponsorship_manager',
        'renew'=>'contract_manager','search'=>'sport_director','scouting'=>'chief_scout',
        'loans'=>'loan_coordinator','wages'=>'contract_analyst','travel'=>'travel_coordinator',
        'tickets'=>'ticket_manager','season_tickets'=>'ticket_manager','stadium'=>'stadium_manager','maintenance'=>'infrastructure_manager',
    ];
    public const ATTRIBUTES = [
        'strength'=>'Fachkompetenz','tactics'=>'Taktikverständnis','experience'=>'Erfahrung','organization'=>'Organisation',
        'marketing'=>'Kommunikation','sales'=>'Verhandlung','trend'=>'Anpassungsfähigkeit','efficiency'=>'Zuverlässigkeit',
        'professionalism'=>'Professionalität','judgement'=>'Urteilsvermögen','potential'=>'Entwicklungspotenzial',
        'leadership'=>'Führung','network'=>'Netzwerk','cost_management'=>'Kostenmanagement',
    ];

    public function __construct(private DbConnection $db, private WebSoccer $env) {}

    public static function catalog(): array {
        static $catalog;
        return $catalog ??= require BASE_FOLDER.'/content/staff-center-catalog.php';
    }

    public static function installed(DbConnection $db): bool {
        static $ready;
        $ready ??= new WeakMap();
        return $ready[$db->connection] ??= (bool)$db->connection->query("SHOW TABLES LIKE 'staff\\_center\\_settings'")->fetch_row();
    }

    public function query(string $sql,array $values=[]): array {
        $stmt=$this->db->connection->prepare($sql);
        try {
            $stmt->execute($values);
            $result=$stmt->get_result();
            return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        } finally {
            $stmt->close();
        }
    }

    private function atomic(callable $work): mixed {
        $connection=$this->db->connection;
        $connection->begin_transaction();
        try {
            $value=$work();
            $connection->commit();
            return $value;
        } catch (Throwable $error) {
            $connection->rollback();
            throw $error;
        }
    }

    public static function csrf(): string {
        return $_SESSION['staff_center_token'] ??= bin2hex(random_bytes(32));
    }

    public function settings(): array {
        return array_column($this->query('SELECT setting,value FROM staff_center_settings'),'value','setting');
    }

    public function roles(): array {
        $overrides=array_column($this->query('SELECT * FROM staff_center_role'),null,'role_code');
        $roles=[];
        foreach (self::catalog()['positions'] as $code=>[$department,$label,$min,$max,$description]) {
            $saved=$overrides[$code] ?? [];
            $roles[$code]=[
                'department'=>$department,'label'=>$label,'min'=>(int)($saved['min_salary']??$min),'max'=>(int)($saved['max_salary']??$max),
                'description'=>$description,'enabled'=>(bool)($saved['enabled']??true),
                'weights'=>json_decode($saved['weights']??'null',true) ?? self::weights($code,$department),
            ];
        }
        return $roles;
    }

    private static function weights(string $code,string $department): array {
        if (isset(StaffCenterProfiles::ROLE_WEIGHTS[$code])) return StaffCenterProfiles::ROLE_WEIGHTS[$code];
        if ($code==='fanshop_manager') return ['sales'=>25,'marketing'=>20,'organization'=>20,'trend'=>15,'efficiency'=>10,'experience'=>10];
        return match($department) {
            'coaching'=>['strength'=>25,'tactics'=>25,'experience'=>15,'efficiency'=>15,'organization'=>10,'judgement'=>10],
            'medical'=>['strength'=>25,'efficiency'=>25,'experience'=>20,'organization'=>10,'judgement'=>10,'professionalism'=>10],
            'analysis'=>['tactics'=>30,'strength'=>20,'organization'=>20,'judgement'=>15,'experience'=>15],
            'sport'=>['sales'=>25,'organization'=>25,'judgement'=>20,'experience'=>15,'marketing'=>15],
            'finance'=>['organization'=>25,'efficiency'=>25,'judgement'=>20,'experience'=>15,'sales'=>15],
            default=>['marketing'=>30,'sales'=>25,'trend'=>20,'efficiency'=>15,'experience'=>10],
        };
    }

    public static function quality(array $staff,array $weights): array {
        $values=[];
        foreach (self::ATTRIBUTES as $key=>$label) $values[$key]=max(1,min(100,(int)($staff[$key]??50)));
        $values['professionalism']=(int)round(($values['efficiency']+$values['organization'])/2);
        $values['judgement']=(int)round(($values['tactics']+$values['experience'])/2);
        $profile=StaffCenterProfiles::profile($staff);
        $values=array_replace($values,$profile['stats'],['potential'=>$profile['potential']]);
        $attributes=[];
        $total=0;
        foreach ($weights as $key=>$weight) {
            $total+=$values[$key]*$weight;
            $label=StaffCenterProfiles::ROLE_LABELS[$staff['position']??''][$key]??self::ATTRIBUTES[$key];
            $attributes[]=['label'=>$label,'value'=>$values[$key],'weight'=>$weight];
        }
        $score=(int)round($total/max(1,array_sum($weights)));
        $tier=match(true) {$score>=90=>'Weltklasse',$score>=80=>'Hervorragend',$score>=70=>'Sehr gut',$score>=60=>'Gut',$score>=45=>'Durchschnittlich',default=>'Einsteiger'};
        return ['score'=>$score,'tier'=>$tier,'attributes'=>$attributes];
    }

    public static function fanshopSynergy(DbConnection $db,int $club,array $manager): float {
        if (!$club || !self::installed($db) || !CampusCenterService::ready($db)) return 0.0;
        static $cache;
        $cache ??= new WeakMap();
        $clubs=$cache[$db->connection]??[];
        if (!array_key_exists($club,$clubs)) {
            $query=$db->connection->prepare("SELECT S.strength,S.marketing FROM staff_member S
                JOIN staff_center_role R ON R.role_code=S.position AND R.enabled=1
                JOIN staff_center_settings F ON F.setting='enabled' AND F.value='1'
                WHERE S.team_id=? AND S.status='active' AND S.contract_seasons_remaining>0 AND S.position='marketing_manager' LIMIT 1");
            try {
                $query->execute([$club]);
                $marketer=$query->get_result()->fetch_assoc();
            } finally {
                $query->close();
            }
            $factor=0.0;
            if ($marketer) {
                $fanshop=CampusCenterService::catalog($db,$club,getNowAsTimestamp())['cards']['fanshop']??[];
                if (!empty($fanshop['operating'])) {
                    $factor=(min(5,(int)$fanshop['current'])/5)
                        * CampusFacilityOperations::availability((int)$fanshop['condition'])
                        * (min(100,max(0,(int)$marketer['marketing']))/100);
                }
            }
            $clubs[$club]=$factor;
            $cache[$db->connection]=$clubs;
        }
        return round(1.5*$clubs[$club]*min(100,max(0,(int)($manager['sales']??0)))/100,2);
    }

    public static function autoReady(string $task,DbConnection $db): bool {
        if (isset(FanCenterService::TASKS[$task])) return FanCenterService::ready($db);
        return match ($task) {
            'youth' => (bool)getConfig('youth_enabled',0) && (bool)getConfig('staff_enabled',1),
            'training','recovery' => TrainingCenterService::installed($db),
            'tickets' => (bool)getConfig('tickets_auto_enabled',0),
            'loans','renew','wages','travel' => StaffCenterProfiles::installed($db),
            'sponsor_sign' => !ClubManagementService::ready($db),
            'sponsor_offers','sponsor_renew','sponsor_ads' => true,
            default => false,
        };
    }

    public function youthLineupMode(int $club): ?string {
        if ($club < 1 || !self::installed($this->db)) return null;
        $task=$this->query("SELECT CASE WHEN R.role_code IS NOT NULL AND S.setting IS NOT NULL AND A.setting IS NOT NULL
            THEN T.mode ELSE 'self' END AS mode FROM staff_center_task T
            LEFT JOIN staff_member M ON M.id=T.staff_id AND M.team_id=T.team_id AND M.position='youth_trainer'
                AND M.status='active' AND M.contract_seasons_remaining>0
            LEFT JOIN staff_center_role R ON R.role_code=M.position AND R.enabled=1
            LEFT JOIN staff_center_settings S ON S.setting='enabled' AND S.value='1'
            LEFT JOIN staff_center_settings A ON A.setting='automation' AND A.value='1'
            WHERE T.team_id=? AND T.task='youth'",[$club])[0]??null;
        if (!$task) return null;
        return self::autoReady('youth',$this->db) ? $task['mode'] : 'self';
    }

    public static function ticketManager(DbConnection $db,int $club): int {
        if (!self::installed($db) || !getConfig('staff_enabled',1)) return 0;
        $stmt=$db->connection->prepare("SELECT M.id FROM staff_center_task T JOIN staff_member M
            ON M.id=T.staff_id AND M.team_id=T.team_id AND M.position='ticket_manager' AND M.status='active' AND M.contract_seasons_remaining>0
            JOIN staff_center_role R ON R.role_code=M.position AND R.enabled=1
            JOIN staff_center_settings S ON S.setting='enabled' AND S.value='1'
            JOIN staff_center_settings A ON A.setting='automation' AND A.value='1'
            JOIN verein V ON V.id=T.team_id AND V.user_id>0 AND V.status=1
            WHERE T.team_id=? AND T.task='tickets' AND T.mode='auto' LIMIT 1");
        try {
            $stmt->execute([$club]);
            return (int)($stmt->get_result()->fetch_row()[0]??0);
        } finally {
            $stmt->close();
        }
    }

    public static function reviewReady(string $task, DbConnection $db): bool {
        if (isset(FanCenterService::TASKS[$task])) return FanCenterService::ready($db);
        return match ($task) {
            'youth' => self::autoReady($task,$db),
            'renew','search','scouting','sponsor_offers','sponsor','sponsor_sign','sponsor_renew','sponsor_ads','sponsor_naming' => true,
            'loans','wages','travel' => StaffCenterProfiles::installed($db),
            'stadium','maintenance' => CampusCenterService::ready($db),
            'tickets' => (bool)getConfig('ticketing_enabled',1),
            'season_tickets' => SeasonTicketsService::enabled() && SeasonTicketsService::ready($db),
            default => false,
        };
    }

    public function recent(int $club,int $user,int $count=5): array {
        if (!$club || empty($this->settings()['enabled'])) return [];
        $count=max(1,min(20,$count));
        return $this->query("SELECT L.event,L.detail,L.event_at,M.name FROM staff_center_log L
            JOIN verein V ON V.id=L.team_id LEFT JOIN staff_member M ON M.id=L.staff_id
            WHERE L.team_id=? AND V.user_id=? AND V.status=1 ORDER BY L.id DESC LIMIT $count",[$club,$user]);
    }

    public function dashboard(int $club,int $user,array $request): array {
        $team=$this->club($club,$user);
        $settings=$this->settings();
        return StaffCenterDashboard::build($this,$this->env,$this->db,$team,$settings,$this->limit($team,$settings),$user,$request);
    }

    private function club(int $club,int $user,bool $lock=false): array {
        $row=$this->query("SELECT V.id,V.name,V.bild,V.finanz_budget,V.liga_id,V.stadion_id,V.strength,S.stadt,S.land
            FROM verein V LEFT JOIN stadion S ON S.id=V.stadion_id
            WHERE V.id=? AND V.user_id=? AND V.status=1 AND V.nationalteam='0'".($lock?' FOR UPDATE':''),[$club,$user])[0]??null;
        if (!$row) throw new DomainException('Die Mitarbeiterzentrale benötigt einen von dir geführten Verein.');
        return $row;
    }

    private function limit(array $club,array $settings): int {
        $capacity=(int)($this->query("SELECT COALESCE(SUM(B.infra_level),0) AS points FROM buildings_of_team T
            JOIN stadiumbuilding B ON B.id=T.building_id WHERE T.team_id=? AND T.construction_deadline<=?",[$club['id'],getNowAsTimestamp()])[0]['points']??0);
        $key=$capacity>=40?'large_limit':($capacity>=12?'medium_limit':'small_limit');
        return max(1,min(count(self::catalog()['positions']),(int)($settings[$key]??12)));
    }

    public function staffCard(array $staff,array $roles): array {
        $role=$roles[$staff['position']]??null;
        $role ??= ['label'=>StaffsDataService::getPositionLabelDe($staff['position']),'department'=>'sport','min'=>0,'max'=>0,'description'=>'','weights'=>self::weights('','sport'),'enabled'=>false];
        $quality=self::quality($staff,$role['weights']);
        $picture=(string)($staff['picture']??'');
        $avatar='';
        foreach (['uploads/staff/','uploads/staffs/','uploads/personnel/'] as $folder) {
            if ($picture && preg_match('/^[\w.-]+\.(?:png|jpe?g|webp)$/iD',$picture) && is_file(BASE_FOLDER.'/'.$folder.$picture)) {
                $avatar=$folder.$picture;
                break;
            }
        }
        $profile=StaffCenterProfiles::profile($staff);
        $portrait='img/staff-center/person-'.$profile['portrait'].'.webp';
        if (!$avatar && is_file(BASE_FOLDER.'/'.$portrait)) $avatar=$portrait;
        $salary=$staff['status']==='active'
            ? StaffsDataService::getFinalSeasonSalary($this->env,$this->db,$staff)
            : StaffCenterProfiles::askingSalary($profile,$role,$quality['score']);
        return array_replace($staff,$quality,['role'=>$role,'avatar'=>$avatar,'salary'=>$salary,'profile'=>$profile]);
    }

    public static function interest(array $staff,array $club): array {
        $sport=max(35,min(95,(int)round((float)($club['strength']??0))));
        if (empty($club['strength'])) $sport=58;
        $languageFit=trim((string)($club['land']??''))!=='' && strcasecmp((string)$club['land'],(string)$staff['nationality'])===0;
        $score=max(15,min(95,65+intdiv($sport-(int)$staff['score'],2)+($languageFit?8:0)+(int)($staff['organization']??50)%13-6));
        return ['score'=>$score,'label'=>$score>=75?'Hoch':($score>=55?'Mittel':'Gering')];
    }

    private function log(int $club,int $staff,string $event,string $detail,?string $key=null): void {
        $this->query('INSERT INTO staff_center_log(team_id,staff_id,event,detail,event_at,event_key) VALUES (?,?,?,?,?,?)',
            [$club,$staff,$event,$detail,getNowAsTimestamp(),$key]);
        if (in_array($event,['Verpflichtung','Verlängerung','Auflösung'],true)) {
            $manager=(int)($this->query('SELECT user_id FROM verein WHERE id=? AND status=1',[$club])[0]['user_id'] ?? 0);
            MessagesDataService::createManagerInboxMessage($this->db,$manager,$club,'Mitarbeiterzentrale','Mitarbeiter · '.$event,$detail,
                ['category'=>'staff','priority'=>'important','facts'=>[['label'=>'Vorgang','value'=>$event]],
                 'actions'=>[['label'=>'Mitarbeiterzentrale öffnen','page'=>'mitarbeiter','variant'=>'primary']]]);
        }
    }

    public function update(int $club,int $user,array $input): string {
        $settings=$this->settings();
        if (empty($settings['enabled'])) throw new DomainException('Die Mitarbeiterzentrale ist deaktiviert.');
        $roles=$this->roles();
        $id=max(0,(int)($input['staff_id']??0));
        $operation=(string)($input['operation']??'');
        return $this->atomic(function () use($club,$user,$settings,$roles,$id,$operation,$input) {
            $team=$this->club($club,$user,true);
            if ($operation==='watch') {
                $candidate=$this->query("SELECT id FROM staff_member WHERE id=? AND status='market' AND team_id=0 AND (market_show_until=0 OR market_show_until>=?)",[$id,getNowAsTimestamp()]);
                if (!$candidate && empty($input['remove'])) throw new DomainException('Dieser Mitarbeiter ist nicht verfügbar.');
                if (empty($input['remove'])) $this->query('INSERT IGNORE INTO staff_center_watch VALUES (?,?)',[$club,$id]);
                else $this->query('DELETE FROM staff_center_watch WHERE team_id=? AND staff_id=?',[$club,$id]);
                return 'Merkliste aktualisiert.';
            }
            if ($operation==='task') return $this->saveTask($club,$input,$settings,$roles);
            $row=$this->query('SELECT * FROM staff_member WHERE id=? FOR UPDATE',[$id])[0]??null;
            if (!$row) throw new DomainException('Der Mitarbeiter ist nicht verfügbar.');
            $staff=$this->staffCard($row,$roles);
            $owns=$row['status']==='active' && (int)$row['team_id']===$club;
            $name=$row['name'];
            $reserve=(int)($settings['minimum_reserve']??0);
            if ($operation==='course' && $owns && StaffCenterProfiles::installed($this->db)) {
                if (empty($settings['development']) || (int)$row['contract_seasons_remaining']<1) throw new DomainException('Die Fortbildung ist derzeit nicht verfügbar.');
                $season=StaffsDataService::getCurrentSeasonIdForTeam($this->db,$club);
                if (!$season) throw new DomainException('Für Fortbildungen benötigt der Verein eine aktive Saison.');
                $key="course/$id/$season";
                if ($this->query('SELECT id FROM staff_center_log WHERE staff_id=? AND event_key=?',[$id,$key])) {
                    throw new DomainException('Für diese Saison ist bereits eine Fortbildung gebucht.');
                }
                $fee=self::COURSE_FEE;
                if ($team['finanz_budget']-$fee<$reserve) throw new DomainException('Das Budget reicht für die Fortbildung nicht aus.');
                $this->debit($club,$fee,'Fortbildung Mitarbeiter',"staff-center/$club/$key");
                $this->log($club,$id,'Fortbildung','Die Fortbildung erhöht die Entwicklungschance beim Saisonwechsel.',$key);
                return 'Fortbildung gebucht.';
            }
            if ($operation==='dismiss' && $owns) {
                if (empty($input['confirm'])) throw new DomainException('Bitte stimme der vorzeitigen Auflösung zu.');
                $season=StaffsDataService::getCurrentSeasonIdForTeam($this->db,$club);
                if (!$season || StaffsDataService::hasDismissedPositionThisSeason($this->db,$club,$row['position'],$season)) {
                    throw new DomainException('Für diese Position ist in dieser Saison keine weitere Auflösung möglich.');
                }
                $amount=StaffsDataService::calculateDismissCompensation($this->env,$this->db,$row);
                if ($team['finanz_budget']-$amount<$reserve) throw new DomainException('Das verfügbare Budget reicht für die Abfindung nicht aus.');
                $this->debit($club,$amount,'staff_dismiss_compensation_subject',"staff-center/dismiss/$club/$id/$season");
                StaffEmploymentService::close($this->db,$id,$club,$season,(int)$staff['score'],'dismissal');
                $this->query("UPDATE staff_member SET status='market',team_id=0,last_salary_week=0,contract_salary_season=NULL,contract_seasons_remaining=contract_seasons_total,market_show_until=0 WHERE id=?",[$id]);
                $this->db->queryInsert(['team_id'=>$club,'position'=>$row['position'],'season_id'=>$season,'dismissed_ts'=>getNowAsTimestamp()],'staff_dismissal_log');
                StaffsDataService::setHireCooldownUntilTs($this->db,$club,getNowAsTimestamp()+86400);
                $this->query("UPDATE staff_center_task SET mode='self',staff_id=0 WHERE team_id=? AND staff_id=?",[$club,$id]);
                $this->log($club,$id,'Auflösung',"$name · Abfindung ".number_format($amount,0,',','.').' €');
                return 'Vertrag aufgelöst.';
            }
            if ($operation==='renew' && $owns) {
                if (!$staff['role']['enabled']) throw new DomainException('Die Position ist für neue Verträge deaktiviert.');
                $this->offer($staff,$input,false);
                $more=(int)$input['seasons'];
                $current=(int)$row['contract_seasons_remaining'];
                if ((int)($input['expected_remaining']??-1)!==$current || (int)($input['expected_salary']??-1)!==(int)$staff['salary']) {
                    throw new DomainException('Der Vertrag wurde zwischenzeitlich geändert. Bitte prüfe die aktuellen Daten.');
                }
                if ($current+$more>5) throw new DomainException('Es sind höchstens fünf verbleibende Saisons möglich.');
                $salary=(int)$input['salary'];
                $other=$this->committedSalary($club,$id);
                if ($team['finanz_budget']-$other-$salary<$reserve) throw new DomainException('Die saisonale Gehaltsbindung würde das Budget überschreiten.');
                $this->query('UPDATE staff_member SET contract_seasons_total=?,contract_seasons_remaining=?,contract_salary_season=? WHERE id=?',
                    [$current+$more,$current+$more,$salary,$id]);
                StaffEmploymentService::extend($this->db,$id,$club,StaffsDataService::getCurrentSeasonIdForTeam($this->db,$club),$salary,$more);
                $this->log($club,$id,'Verlängerung',"$name · +$more Saison(en)");
                return 'Vertrag verlängert.';
            }
            if ($operation==='offer' && $row['status']==='market' && (int)$row['team_id']===0
                && (!(int)$row['market_show_until'] || (int)$row['market_show_until']>=getNowAsTimestamp())) {
                if (!$staff['role']['enabled']) throw new DomainException('Diese Position ist deaktiviert.');
                $current=$this->query("SELECT COUNT(*) AS total,SUM(position=?) AS occupied FROM staff_member WHERE team_id=? AND status='active'",[$row['position'],$club])[0];
                if ((int)$current['occupied'] || (int)$current['total'] >= $this->limit($team,$settings)) throw new DomainException('Es ist keine freie Stelle verfügbar.');
                if (StaffsDataService::getHireCooldownUntilTs($this->db,$club)>getNowAsTimestamp()) throw new DomainException('Die Wartezeit nach der letzten Vertragsauflösung läuft noch.');
                $this->offer($staff,$input,true,self::interest($staff,$team)['score']);
                $salary=(int)$input['salary'];
                $seasons=(int)$input['seasons'];
                $fee=(int)($input['fee']??0);
                if ($team['finanz_budget']-$this->committedSalary($club,0)-$salary-$fee<$reserve) {
                    throw new DomainException('Vereinsbudget und Mindestreserve reichen für dieses Angebot nicht aus.');
                }
                $this->debit($club,$fee,'Handgeld Mitarbeiter',null);
                $this->query("UPDATE staff_member SET team_id=?,status='active',contract_seasons_total=?,contract_seasons_remaining=?,
                    contract_salary_season=?,last_salary_week=0,staff_center_season=? WHERE id=?",[$club,$seasons,$seasons,$salary,StaffsDataService::getCurrentSeasonIdForTeam($this->db,$club),$id]);
                StaffEmploymentService::open($this->db,$id,$club,StaffsDataService::getCurrentSeasonIdForTeam($this->db,$club),$salary,(int)$staff['score']);
                $this->query('DELETE FROM staff_center_watch WHERE team_id=? AND staff_id=?',[$club,$id]);
                $this->log($club,$id,'Verpflichtung',"$name · $seasons Saison(en)");
                return 'Das Vertragsangebot wurde angenommen.';
            }
            throw new DomainException('Die gewählte Aktion ist für diesen Mitarbeiter nicht verfügbar.');
        });
    }

    private function committedSalary(int $club,int $except): int {
        $total=0;
        foreach ($this->query("SELECT * FROM staff_member WHERE team_id=? AND status='active' AND id<>?",[$club,$except]) as $row) {
            $total+=StaffsDataService::getFinalSeasonSalary($this->env,$this->db,$row);
        }
        return $total;
    }

    private function offer(array $staff,array $input,bool $allowFee,int $interest=65): void {
        $salary=filter_var($input['salary']??null,FILTER_VALIDATE_INT);
        $seasons=filter_var($input['seasons']??null,FILTER_VALIDATE_INT);
        $fee=filter_var($input['fee']??0,FILTER_VALIDATE_INT);
        if ($salary===false || $salary<$staff['role']['min'] || $salary>$staff['role']['max']
            || $seasons===false || $seasons<1 || $seasons>5 || $fee===false || $fee<0 || $fee>$salary || (!$allowFee && $fee)) {
            throw new DomainException('Bitte prüfe Gehalt, Laufzeit und Handgeld.');
        }
        $desired=max(1,min(5,(int)$staff['contract_seasons_total']));
        $target=0.96+min(3,abs($seasons-$desired))*0.025+max(-0.03,min(0.04,(65-$interest)/800));
        $threshold=(int)round($staff['salary']*$target);
        if ($salary*$seasons+$fee<$threshold*$seasons) throw new DomainException('Der Mitarbeiter lehnt die angebotenen Konditionen ab.');
    }

    private function debit(int $club,int $amount,string $subject,?string $key): void {
        if (!$amount) return;
        $metadata=['source_system'=>'staff','reference_type'=>'staff_contract'];
        if ($key!==null) $metadata['idempotency_key']=$key;
        if (BankAccountDataService::bookDebit($this->env,$this->db,$club,$amount,$subject,'Mitarbeiterzentrale',$metadata,true)===false) {
            throw new RuntimeException('Die Personalbuchung konnte nicht angelegt werden.');
        }
    }

    private function saveTask(int $club,array $input,array $settings,array $roles): string {
        $code=(string)($input['task']??'');
        $mode=(string)($input['mode']??'');
        $task=self::TASKS[$code]??null;
        if (!$task || !isset(self::MODES[$mode])) throw new DomainException('Unbekannte Aufgabe oder Einstellung.');
        $id=(int)($input['staff_id']??0);
        if ($mode!=='self') {
            $automation=$mode==='auto' && self::autoReady($code,$this->db);
            $training=$mode==='recommend' && in_array($code,['training','recovery'],true) && self::autoReady($code,$this->db);
            $review=$mode==='recommend' && self::reviewReady($code,$this->db);
            if (empty($settings['automation']) || (!$automation && !$training && !$review)) throw new DomainException('Dieser Aufgabenmodus ist noch nicht verfügbar.');
            $staff=$this->query("SELECT position FROM staff_member WHERE id=? AND team_id=? AND status='active' AND contract_seasons_remaining>0",[$id,$club])[0]??[];
            if (($staff['position']??null)!==$task[2] || empty($roles[$task[2]]['enabled'])) throw new DomainException('Für diese Aufgabe ist kein geeigneter Mitarbeiter ausgewählt.');
        } else $id=0;
        $minAge=max(15,min(55,(int)($input['min_age']??15)));
        $maxAge=max($minAge,min(55,(int)($input['max_age']??55)));
        $rules=json_encode([
            'fee'=>max(0,min(1000000000,(int)($input['max_fee']??0))),
            'salary'=>max(0,min(100000000,(int)($input['max_salary']??0))),
            'budget'=>max(0,min(1000000000,(int)($input['season_budget']??0))),
            'reserve'=>max(0,min(1000000000,(int)($input['reserve']??0))),
            'min_age'=>$minAge,'max_age'=>$maxAge,
            'sponsor_min_base'=>max(0,min(1000000000,(int)($input['sponsor_min_base']??0))),
            'sponsor_max_seasons'=>max(0,min(10,(int)($input['sponsor_max_seasons']??0))),
            'approval'=>$code!=='sponsor_sign' || empty($input['sponsor_sign_confirmed']),
        ],JSON_THROW_ON_ERROR);
        $this->query('INSERT INTO staff_center_task VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE staff_id=?,mode=?,rules=?',
            [$club,$code,$id,$mode,$rules,$id,$mode,$rules]);
        return 'Aufgabe gespeichert.';
    }
}
