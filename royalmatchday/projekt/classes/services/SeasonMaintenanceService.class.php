<?php

final class SeasonMaintenanceService {
    public const JOB='rmd-season-preflight';
    private const ACTIVITY_SLOTS=64;
    private static bool $realtimeViewer=false;
    private static bool $testFrontend=false;

    public static function realtimeViewer(): bool {
        return self::$realtimeViewer;
    }

    public static function testFrontend(): bool {
        return self::$testFrontend || self::$realtimeViewer;
    }

    private static function authorizeRealtimeViewer(DbConnection $db,array $run,string $script): bool {
        if (!self::isFrontend($script) || session_status()!==PHP_SESSION_ACTIVE) return false;
        $adminCookie=$_COOKIE['owsproadmin']??null;
        if (!is_string($adminCookie) || $adminCookie==='') return false;
        $browserSession=hash('sha256',$adminCookie);
        $grant=$_SESSION['rmd_realtime_viewer']??[];
        $provided=$_GET['admin_preview']??null;
        if ($script===realpath(BASE_FOLDER.'/index.php') && is_string($provided)
            && preg_match('/^(\d{10}):(\d{1,10}):([a-f0-9]{64})$/D',$provided,$parts)) {
            $secretPath=BASE_FOLDER.'/admin/config/admin-preview-secret.inc.php';
            $secret=is_file($secretPath)?include $secretPath:null;
            $issued=(int)$parts[1];
            if (is_string($secret) && strlen($secret)>=32 && $issued<=time() && $issued>=time()-300
                && hash_equals(hash_hmac('sha256',$parts[2].':'.$parts[1].':'.$adminCookie,$secret),$parts[3])) {
                $grant=['run'=>(int)$run['id'],'admin'=>(int)$parts[2],'expires'=>time()+43200,'browser'=>$browserSession];
            }
        }
        if ((int)($grant['run']??0)!==(int)$run['id'] || (int)($grant['expires']??0)<time()
            || !hash_equals((string)($grant['browser']??''),$browserSession)
            || !self::query($db,"SELECT id FROM admin WHERE id=? AND r_admin='1' AND COALESCE(r_demo,'0')='0'",[(int)($grant['admin']??0)])) return false;
        $_SESSION['rmd_realtime_viewer']=$grant;
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        if (isset($parts)) {
            $page=$_GET['page']??'home';
            $page=in_array($page,['home','todaysmatches','results'],true)?$page:'home';
            header('Location: '.(getConfig('context_root')?:'/').'?page='.$page,true,303);
            exit;
        }
        return self::$realtimeViewer=true;
    }

    private static function isFrontend(string $script): bool {
        foreach ([
            'index.php', 'ajax.php', 'rmd-dashboard.php',
            'community-chat.php', 'community-chat-file.php',
            'community-forum.php', 'community-forum-file.php',
            'fmpad.php', 'fmpad-community.php',
            'award-portrait.php', 'campus-image.php', 'club-ground-asset.php',
            'fanshop-media.php', 'global-search-ajax.php', 'managerphone.php',
            'negotiation-room.php', 'supportbot.php',
        ] as $route) {
            if ($script === realpath(BASE_FOLDER . '/' . $route)) return true;
        }
        return false;
    }

    public static function normalTestAccess(DbConnection $db,?array $run): bool {
        return RmdTestSeasonRun::isRealtime($run)
            && !in_array($run['state'],['completed','cancelled'],true);
    }

    public static function accessMessage(DbConnection $db,bool $manuallyClosed): string {
        if (self::active($db)) return 'Saisonwartung aktiv. Die Spielwelt öffnet nach Abschluss der Verarbeitung.';
        if ($manuallyClosed) return 'Die Website ist durch den Wartungsmodus gesperrt.';
        $run=RmdTestSeasonRun::current($db);
        if (self::normalTestAccess($db,$run)) return 'Echtzeit-Probebetrieb · Die Website ist regulär erreichbar.';
        if (RmdTestSeasonRun::blocksRegularWork($db)) return 'Die Spielwelt ist durch den gespeicherten Testlauf gesperrt.';
        return 'Die Website ist für den normalen Zugriff freigegeben.';
    }

    private static function query(DbConnection $db,string $sql,array $args=[]): array {
        return RmdSpotlightService::query($db,$sql,$args);
    }

    public static function ready(DbConnection $db): bool {
        static $cache;
        $cache??=new WeakMap();
        return $cache[$db->connection]??= (bool)self::query($db,"SHOW TABLES LIKE 'rmd_evolution_maintenance'");
    }

    public static function active(DbConnection $db): ?array {
        if (!self::ready($db)) return null;
        return self::query($db,'SELECT M.*,COALESCE(S.stage,\'failed\') stage,S.total,S.processed,S.updated_at
            FROM rmd_evolution_maintenance M LEFT JOIN rmd_evolution_schedule S
            ON S.cycle_id=M.cycle_id AND S.phase=M.phase WHERE M.id=1 AND M.cycle_id>0')[0]??null;
    }

    /**
     * Register before checking the gate. A request accepted just before closure
     * is visible to the drain. A request arriving after closure cannot enter.
     * The connection lock survives commits and disappears on a killed process.
     */
    private static function activityPrefix(DbConnection $db): string {
        static $prefix;
        $prefix??=new WeakMap();
        return $prefix[$db->connection]??='rmd-activity-'.substr(hash('sha256',RmdTestSeasonCenter::databaseName($db)),0,32).'-';
    }

    public static function enter(DbConnection $db,string $kind): ?string {
        if (RmdTestSeasonRun::blocksRegularWork($db) && !($kind==='Webzugriff' && self::$testFrontend)) return null;
        if (!self::ready($db)) return '';
        if (self::active($db)) return null;
        $first=random_int(0,self::ACTIVITY_SLOTS-1);
        $prefix=self::activityPrefix($db);
        for ($offset=0;$offset<self::ACTIVITY_SLOTS;$offset++) {
            $name=$prefix.(($first+$offset)%self::ACTIVITY_SLOTS);
            $owner=self::query($db,'SELECT IF(IS_FREE_LOCK(?)=1,GET_LOCK(?,0),0) acquired',[$name,$name])[0]['acquired'];
            if ((int)$owner!==1) continue;
            try {
                if (!self::active($db)) return $name;
            } catch (Throwable $error) {
                self::leave($db,$name);
                throw $error;
            }
            self::leave($db,$name);
            break;
        }
        return null;
    }

    public static function leave(DbConnection $db,?string $lease): void {
        if (!$lease) return;
        self::query($db,'SELECT RELEASE_LOCK(?)',[$lease]);
    }

    public static function drain(DbConnection $db): array {
        // Include still-running requests from the previous release during deployment.
        $rows=self::query($db,'SELECT kind FROM rmd_evolution_activity WHERE IS_USED_LOCK(name) IS NOT NULL LIMIT 25');
        $prefix=self::activityPrefix($db);
        $check=implode(' OR ',array_fill(0,self::ACTIVITY_SLOTS,'IS_USED_LOCK(?) IS NOT NULL'));
        $names=array_map(static fn($slot)=>$prefix.$slot,range(0,self::ACTIVITY_SLOTS-1));
        if ((int)self::query($db,'SELECT ('.$check.') AS busy',$names)[0]['busy']===1) {
            $rows[]=['kind'=>'Laufender Web- oder Jobzugriff'];
        }
        foreach (self::query($db,"SELECT job_name kind FROM core_job_state
            WHERE status='running' AND locked_until>? AND job_id<>? LIMIT 25",[time(),self::JOB]) as $job) {
            $rows[]=$job;
        }
        return array_values(array_unique(array_column($rows,'kind')));
    }

    public static function close(DbConnection $db,int $cycle,string $phase): void {
        self::query($db,'UPDATE rmd_evolution_maintenance SET cycle_id=?,phase=?,opened_at=?
            WHERE id=1 AND cycle_id=0',[$cycle,$phase,time()]);
    }

    public static function reopen(DbConnection $db,int $cycle,string $phase): void {
        $owner=self::active($db);
        if ((int)($owner['cycle_id']??0)!==$cycle || ($owner['phase']??null)!==$phase) return;
        $now=time();
        self::query($db,"UPDATE core_job_state SET next_run_at=?+MOD(CRC32(job_id),90)
            WHERE enabled=1 AND status<>'running' AND next_run_at<=? AND job_id<>?",[$now,$now,self::JOB]);
        self::query($db,"UPDATE rmd_evolution_maintenance SET cycle_id=0,phase='',released_at=?
            WHERE id=1 AND cycle_id=? AND phase=?",[$now,$cycle,$phase]);
    }

    /** Keep navigation and diagnostics available; protect conflicting mutations. */
    public static function guardAdminOperation(DbConnection $db,array $admin): void {
        if (!RmdTestSeasonRun::blocksRegularWork($db) && !self::active($db)) return;
        $site=(string)($_REQUEST['site']??'');
        $method=$_SERVER['REQUEST_METHOD']??'GET';
        $action=(string)($_REQUEST['action']??'');
        $show=(string)($_REQUEST['show']??'');
        $readActions=['','view','show','edit','detail','details','list','search','preview','export'];
        $safeRead=($method==='GET' || $method==='HEAD') && in_array($action,$readActions,true)
            && in_array($show,['','0','1','add','edit','view','show','details','list','preview','selectoptions','configure_transfer_forum'],true)
            && !isset($_REQUEST['testworld_batch']);
        if ($safeRead) return;
        $safeTechnical=$site==='clearcache' && $method==='POST' && $action==='';
        $safeTest=$site==='rmd-test-season-center' && $method==='POST' && $action===''
            && in_array($_POST['run_action']??'',['pause','resume','retry','recover','cancel','start','switch_realtime','install_realtime_migration'],true);
        $safeEvolution=$site==='rmd-season-execution' && $method==='POST' && $action===''
            && in_array($_POST['operation']??'',['evolution_resume','evolution_restore'],true);
        $safeScheduler=$site==='job-scheduler' && $method==='POST' && in_array($action,['run-due','clear-stale','rotate-central-key'],true)
            && !empty($admin['r_admin']) && empty($admin['r_demo'])
            && !empty($_SESSION['admincenter_csrf']) && is_string($_POST['admincenter_csrf']??null)
            && hash_equals($_SESSION['admincenter_csrf'],$_POST['admincenter_csrf']);
        $safePreferences=$site==='' && $method==='POST' && in_array($_GET['ac_action']??'',['favorite','preferences'],true);
        if ($safeTechnical || $safeTest || $safeEvolution || $safeScheduler || $safePreferences) return;
        http_response_code(409);
        header('Cache-Control: no-store');
        if (isset($_GET['ac_action']) || isset($_REQUEST['ajax']) || isset($_REQUEST['testworld_batch'])) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status'=>'blocked','message'=>'Diese Änderung ist während der Test- oder Wartungsverarbeitung gesperrt.']);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            echo '<h1>Änderung vorübergehend gesperrt</h1><p>Diese Aktion kann mit der laufenden Test- oder Wartungsverarbeitung kollidieren.</p><p><a href="index.php?site='.rawurlencode($site).'">Zur Verwaltungsseite</a> · <a href="index.php?site=rmd-test-season-center&amp;section=run">Saisonprobelauf</a> · <a href="index.php">Leitstelle</a></p>';
        }
        exit;
    }

    /** Return true only if admission needs the frontend session first. */
    public static function guardRequest(DbConnection $db,bool $sessionReady=false): bool {
        $script=realpath((string)($_SERVER['SCRIPT_FILENAME']??''));
        if (!$script || PHP_SAPI==='cli') return false;
        foreach (['webservices/executeScheduler.php','webservices/executeJob.php','admin/login.php','admin/logout.php'] as $allowed) {
            if ($script===realpath(BASE_FOLDER.'/'.$allowed)) return false;
        }
        // The admin index performs its own session and role checks. Its operation
        // guard runs only after authentication, so the public gate cannot hide it.
        foreach (['admin/index.php','admin/itemsprovider.php','admin/club-ground-inventory.php','admin/match-worker-export.php','admin/match-event-export.php'] as $adminScript) {
            if ($script===realpath(BASE_FOLDER.'/'.$adminScript)) return false;
        }
        $testRun=RmdTestSeasonRun::current($db);
        $realtime=RmdTestSeasonRun::isRealtime($testRun);
        self::$testFrontend=self::isFrontend($script) && self::normalTestAccess($db,$testRun);
        $previewPossible=$realtime && $testRun['state']==='running' && isset($_GET['admin_preview'])
            && self::isFrontend($script) && is_string($_COOKIE['owsproadmin']??null) && $_COOKIE['owsproadmin']!==''
            && !self::active($db);
        if ($previewPossible && !$sessionReady) return true;
        if ($previewPossible) self::authorizeRealtimeViewer($db,$testRun,$script);
        $allowed=!RmdTestSeasonRun::blocksRegularWork($db) || self::$testFrontend;
        $lease=$allowed?self::enter($db,'Webzugriff'):null;
        if ($lease!==null) {
            if ($lease!=='') register_shutdown_function(static function()use($db,$lease) {
                try {self::leave($db,$lease);} catch (Throwable $ignored) {}
            });
            return false;
        }
        $state=self::active($db);
        if (!$state && $allowed) {
            // The window closed between the admission check and reading its public state.
            $lease=self::enter($db,'Webzugriff');
            if ($lease!==null) {
                if ($lease!=='') register_shutdown_function(static function()use($db,$lease) {
                    try {self::leave($db,$lease);} catch (Throwable $ignored) {}
                });
                return false;
            }
        }
        $testProgress=$testRun && !$state && !self::$testFrontend ? RmdTestSeasonRun::publicProgress($db,$testRun,false) : null;
        $maintenanceEnd=null;
        if (!$testProgress && $state && !empty($state['opened_at']) && $state['stage']!=='failed') {
            $estimate=(int)$state['opened_at']+SeasonDevelopmentSchedule::window($db,(int)$state['total']);
            if ($estimate>time()) $maintenanceEnd=$estimate;
        }
        http_response_code(503);
        header('Cache-Control: no-store');
        header('Retry-After: 30');
        if ($testProgress && $script===realpath(BASE_FOLDER.'/index.php') && ($_GET['rmd_test_status']??'')==='1' && ($_SERVER['REQUEST_METHOD']??'GET')==='GET') {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(200);
            echo json_encode(array_intersect_key($testProgress,array_flip(['percent','season_percent','eta','completed','planned','phase','prepared','expected','stale','state','virtual_at','updated_at','realtime'])),JSON_UNESCAPED_UNICODE);
        } elseif (basename($script)!=='index.php' || ($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
            header('Content-Type: application/json; charset=utf-8');
            echo '{"status":"maintenance","message":"Royal Matchday wird gerade aktualisiert."}';
        } else {
            header('Content-Type: text/html; charset=utf-8');
            require BASE_FOLDER.'/content/season-maintenance.php';
        }
        exit;
    }
}
