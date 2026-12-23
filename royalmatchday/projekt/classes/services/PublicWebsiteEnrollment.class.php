<?php

final class PublicWebsiteEnrollment {
    private const RATE_WINDOW=900;
    private const RATE_HEADER="<?php http_response_code(404); exit; ?>\n";
    private const RATE_SHARD_LIMIT=2048;
    public const MODES = [
        'inherit'=>'Bestehende Registrierungseinstellung',
        'closed'=>'Geschlossen',
        'waitlist'=>'Warteliste',
        'beta'=>'Geschlossene Beta',
        'open_beta'=>'Offene Beta',
        'regular'=>'Regulärer Spielbetrieb',
    ];

    public const WORLD_PAGES = [
        'spielwelt-ligen'=>'Ligen & Wettbewerbe',
        'clubs'=>'Freie Vereine',
        'spielwelt-international'=>'Internationale Wettbewerbe',
        'stats'=>'Spielweltstatistiken',
        'spielwelt-spielerentwicklung'=>'Spieler & Spielerentwicklung',
    ];

    public const PAGES = [
        'public-home','public-clubs','public-world','public-features','public-technology','public-diary','public-article','public-community',
        'public-faq','public-roadmap','public-media','public-directory','public-results','public-stats','public-sitemap','public-interest','public-wish',
        'public-spielwelt-ligen','public-spielwelt-vereine','public-spielwelt-international','public-spielwelt-statistiken','public-spielwelt-spielerentwicklung',
    ];

    public static function token(): string {
        return $_SESSION['public_website_csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function authorize(PublicWebsiteService $site, string $scope, int $max): void {
        $input = $_POST['website_csrf'] ?? null;
        if ($_SERVER['REQUEST_METHOD']!=='POST' || !is_string($input) || !hash_equals(self::token(),$input)) {
            throw new RuntimeException('Das Formular ist abgelaufen. Bitte öffne die Seite erneut.');
        }
        $bucket = intdiv(time(),self::RATE_WINDOW);
        $key = hash('sha256',$scope.'|'.$bucket.'|'.($_SERVER['REMOTE_ADDR'] ?? ''));
        try {
            $attempts=self::recordAttempt($site,$bucket,$key,$max);
        } catch (Throwable $error) {
            error_log('Öffentliche Anfragenbegrenzung: '.$error->getMessage());
            throw new RuntimeException('Das Formular ist vorübergehend nicht verfügbar. Bitte versuche es in einigen Minuten erneut.');
        }
        if ($attempts>$max) throw new RuntimeException('Zu viele Versuche. Bitte warte einige Minuten.');
    }

    private static function recordAttempt(PublicWebsiteService $site,int $bucket,string $key,int $max): int {
        $dir=BASE_FOLDER.'/generated/public-rate-limits';
        if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) {
            throw new RuntimeException('Zählerverzeichnis fehlt.');
        }
        // A fixed set of files bounds storage under traffic from many addresses.
        // Two sets prevent a delayed request from replacing the next window.
        $path=$dir.'/'.($bucket%2).'-'.substr($key,0,2).'.php';
        $handle=@fopen($path,'c+b');
        if (!$handle) throw new RuntimeException('Zählerdatei konnte nicht geöffnet werden.');
        try {
            if (!flock($handle,LOCK_EX|LOCK_NB)) throw new RuntimeException('Zählerdatei ist gerade belegt.');
            $raw=stream_get_contents($handle,200000);
            if ($raw===false) throw new RuntimeException('Zählerdatei konnte nicht gelesen werden.');
            $window=['bucket'=>$bucket,'counts'=>[]];
            if ($raw!=='') {
                if (!str_starts_with($raw,self::RATE_HEADER)) throw new RuntimeException('Zählerdatei hat ein ungültiges Format.');
                $stored=json_decode(substr($raw,strlen(self::RATE_HEADER)),true,8,JSON_THROW_ON_ERROR);
                if (!is_int($stored['bucket']??null) || !is_array($stored['counts']??null) || $stored['bucket']>$bucket) {
                    throw new RuntimeException('Zeitfenster der Zählerdatei ist ungültig.');
                }
                if ($stored['bucket']===$bucket) $window=$stored;
            }
            if (!isset($window['counts'][$key])) {
                if (count($window['counts'])>=self::RATE_SHARD_LIMIT) return $max+1;
                // Adopt existing attempts once during the deployment window.
                try {
                    $row=$site->rows("SELECT attempts FROM public_site_rate_limits WHERE scope_key='".$key."'")[0]??[];
                } catch (mysqli_sql_exception $error) {
                    if (!in_array($error->getCode(),[1142,1146],true)) throw $error;
                    $row=[];
                }
                $window['counts'][$key]=(int)($row['attempts']??0);
            }
            if ($window['counts'][$key]>$max) return $window['counts'][$key];
            $attempts=++$window['counts'][$key];
            $payload=self::RATE_HEADER.json_encode($window,JSON_THROW_ON_ERROR);
            if (!rewind($handle) || fwrite($handle,$payload)!==strlen($payload)
                || !ftruncate($handle,strlen($payload)) || !fflush($handle)) {
                throw new RuntimeException('Zählerdatei konnte nicht aktualisiert werden.');
            }
            return $attempts;
        } finally {
            fclose($handle);
        }
    }

    public static function mode(PublicWebsiteService $site): string {
        $mode = $site->settings()['project']['registration'] ?? 'inherit';
        return isset(self::MODES[$mode]) && ($mode==='inherit' || $site->tableExists('public_site_invites')) ? $mode : 'inherit';
    }

    public static function open(string $mode): bool {
        return !in_array($mode,['closed','waitlist'],true) && (bool) getConfig('allow_userregistration',0);
    }

    public static function withRegistrationLock(PublicWebsiteService $site, array $fields, callable $register): string {
        $keys = [];
        foreach (['email','nick'] as $key) {
            $keys[] = hash('sha256','public-register|'.getConfig('db_name','').'|'.$key.'|'.mb_strtolower(trim((string)$fields[$key])));
        }
        sort($keys,SORT_STRING);
        $held = [];
        try {
            foreach ($keys as $key) {
                $result = $site->rows("SELECT GET_LOCK('".$key."',5) AS acquired");
                if (empty($result[0]['acquired'])) throw new RuntimeException('Bitte versuche die Registrierung erneut.');
                $held[] = $key;
            }
            return $register();
        } finally {
            foreach ($held as $key) $site->rows("SELECT RELEASE_LOCK('".$key."')");
        }
    }

    public static function invite(PublicWebsiteService $site, string $input): void {
        $hash = hash('sha256',trim($input));
        $row = $site->rows("SELECT remaining FROM public_site_invites WHERE digest='".$hash."' AND expires_at>=".time()." FOR UPDATE")[0] ?? [];
        if (empty($row['remaining'])) throw new RuntimeException('Der Einladungscode ist ungültig oder bereits aufgebraucht.');
        $site->execute("UPDATE public_site_invites SET remaining=remaining-1 WHERE digest=?",[$hash]);
    }

    public static function isBetaParticipant(PublicWebsiteService $site, int $userId): bool {
        $mode = self::mode($site);
        return in_array($mode,['beta','open_beta'],true) && $userId>0 && $site->tableExists('public_site_beta_users')
            && (bool) $site->rows("SELECT user_id FROM public_site_beta_users WHERE user_id=".$userId);
    }

    public static function assertBetaClub(PublicWebsiteService $site, int $userId, int $clubId): void {
        if (self::isBetaParticipant($site,$userId)
            && !in_array($clubId,array_map('intval',$site->settings()['project']['beta_clubs'] ?? []),true)) {
            throw new RuntimeException('Dieser Verein ist nicht für die Beta freigegeben.');
        }
    }

    public static function remember(PublicWebsiteService $site, int $clubId): void {
        self::authorize($site,'club-wish',30);
        if ($clubId<1) throw new RuntimeException('Wähle zuerst einen verfügbaren Verein.');
        if (in_array(self::mode($site),['beta','open_beta'],true)
            && !in_array($clubId,array_map('intval',$site->settings()['project']['beta_clubs'] ?? []),true)) {
            throw new RuntimeException('Dieser Verein ist nicht für die Beta freigegeben.');
        }
        $leagues = $site->leagues();
        $club = array_column($site->clubs($leagues),null,'team_id')[$clubId] ?? [];
        if (!in_array($club['availability'] ?? '',['direct','application'],true)) {
            throw new RuntimeException('Der Verein ist zurzeit nicht zur Übernahme ausgeschrieben.');
        }
        $_SESSION['public_club_wish'] = $clubId;
    }

    public static function absolute(WebSoccer $website, string $page, array $query): string {
        $origin = rtrim((string) getConfig('homepage',''),'/');
        if (!filter_var($origin,FILTER_VALIDATE_URL) || !preg_match('~^https?://~i',$origin)) {
            throw new RuntimeException('Für E-Mails muss die öffentliche Projektadresse konfiguriert sein.');
        }
        return $origin.'/'.ltrim($website->getInternalUrl($page,http_build_query($query)),'/');
    }

    public static function interest(PublicWebsiteService $site, WebSoccer $website): string {
        if (!$site->tableExists('public_site_subscribers')) return 'Die Interessentenliste ist noch nicht verfügbar.';
        $message = '';
        if ($_SERVER['REQUEST_METHOD']!=='POST') return $message;
        $operation = (string) ($_POST['operation'] ?? 'subscribe');
        if ($operation==='confirm' || $operation==='unsubscribe') {
            self::authorize($site,'interest-token',60);
            $token = (string) ($_POST['token'] ?? '');
            if (!preg_match('/^[0-9a-f]{64}$/D',$token)) throw new RuntimeException('Der Link ist ungültig.');
            $hash = hash('sha256',$token);
            if ($operation==='unsubscribe') {
                $site->execute('DELETE FROM public_site_subscribers WHERE unsubscribe_hash=?',[$hash]);
                return 'Die Anmeldung zur Interessentenliste wurde aufgehoben.';
            }
            $site->execute('UPDATE public_site_subscribers SET confirmed_at=?,confirm_hash=NULL WHERE confirm_hash=? AND created_at>=?',
                [time(),$hash,time()-7*86400]);
            return 'Wenn dieser Bestätigungslink gültig war, ist deine Anmeldung jetzt aktiv.';
        }

        self::authorize($site,'interest-subscribe',8);
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $topics = ((int) !empty($_POST['launch'])) + 2*((int) !empty($_POST['diary'])) + 4*((int) !empty($_POST['beta']));
        if (strlen($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL) || !$topics || empty($_POST['consent'])) {
            throw new RuntimeException('Bitte gib eine gültige E-Mail-Adresse an, wähle mindestens ein Thema und bestätige deine Einwilligung.');
        }
        $message = 'Wenn für diese E-Mail-Adresse eine Vormerkung möglich ist, erhältst du eine Bestätigungsmail.';
        $exists = $site->rows("SELECT confirmed_at,created_at FROM public_site_subscribers WHERE email='".$site->escapeSql($email)."'")[0] ?? [];
        if (!empty($exists['confirmed_at']) || (int) ($exists['created_at'] ?? 0)>time()-900) return $message;
        $confirm = bin2hex(random_bytes(32));
        $unsubscribe = bin2hex(random_bytes(32));
        $site->execute("INSERT INTO public_site_subscribers (email,topics,confirm_hash,unsubscribe_hash,created_at) VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE topics=IF(confirmed_at=0,VALUES(topics),topics),
            confirm_hash=IF(confirmed_at=0,VALUES(confirm_hash),confirm_hash),
            unsubscribe_hash=IF(confirmed_at=0,VALUES(unsubscribe_hash),unsubscribe_hash),
            created_at=IF(confirmed_at=0,VALUES(created_at),created_at)",
            [$email,$topics,hash('sha256',$confirm),hash('sha256',$unsubscribe),time()]);
        $confirmUrl = self::absolute($website,'public-interest',['aktion'=>'confirm','token'=>$confirm]);
        $unsubscribeUrl = self::absolute($website,'public-interest',['aktion'=>'unsubscribe','token'=>$unsubscribe]);
        try {
            EmailHelper::sendSystemEmail($website,$email,getConfig('projectname').' – Interessentenliste bestätigen',
                "Bestätige deine freiwillige Vormerkung:\n".$confirmUrl."\n\nAbmelden kannst du dich hier:\n".$unsubscribeUrl);
        } catch (Throwable $e) {
            $site->execute('DELETE FROM public_site_subscribers WHERE confirm_hash=?',[hash('sha256',$confirm)]);
            throw new RuntimeException('Die Bestätigungsmail konnte zurzeit nicht versendet werden.');
        }
        return $message;
    }
}

