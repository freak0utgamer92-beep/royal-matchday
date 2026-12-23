<?php

final class SupportHelpService {
    public const CATEGORIES = [
        'general'=>'Allgemeine Anfrage', 'interest'=>'Interesse an Royal Matchday', 'project'=>'Fragen zum Projekt',
        'account'=>'Registrierung & Anmeldung', 'technical'=>'Technisches Problem', 'partnership'=>'Kooperation & Partnerschaft',
        'media'=>'Presse & Medien', 'feedback'=>'Feedback & Verbesserungsvorschläge', 'privacy'=>'Datenschutz',
        'legal'=>'Rechtliche Anliegen', 'other'=>'Sonstiges',
    ];
    public const IMPACT = ['question'=>'Allgemeine Frage','normal'=>'Normales Problem',
        'limited'=>'Wichtige Funktion eingeschränkt','blocked'=>'Spielbetrieb erheblich beeinträchtigt'];
    public const TOPICS = ['Erste Schritte','Transfers & Verträge','Training & Taktik','Finanzen','Wettbewerbe','Regelwerk'];
    public const COMPONENTS = ['Spielserver','Match-Engine','Transfermarkt','Automatische Spielprozesse','Nachrichtensystem'];
    public const IDEA_STATUS = ['proposed'=>'Vorgeschlagen','review'=>'In Prüfung','accepted'=>'Angenommen',
        'planned'=>'Geplant','building'=>'In Entwicklung','done'=>'Umgesetzt','rejected'=>'Abgelehnt'];
    public const INCIDENT_STATUS = ['degraded'=>'Eingeschränkt','outage'=>'Störung','monitoring'=>'In Beobachtung','resolved'=>'Behoben','operational'=>'Betriebsbereit'];

    public static function db(DbConnection $db, string $sql, array $parameters=[]): array {
        return RmdSpotlightService::query($db, $sql, $parameters);
    }

    public static function contactCategories(DbConnection $db): array {
        return array_column(self::db($db,'SELECT kind,label FROM rmd_support_contact_category WHERE active=1 ORDER BY kind=\'general\' DESC,label'),'label','kind');
    }

    public static function csrf(): string {
        return $_SESSION['rmd_help_csrf'] ??= bin2hex(random_bytes(24));
    }

    public static function checkCsrf(): void {
        $token = $_POST['help_csrf'] ?? null;
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($token) || !hash_equals(self::csrf(), $token)) {
            throw new ApplicationValidationException('Das Formular ist abgelaufen. Bitte lade die Seite erneut.');
        }
    }

    public static function formNonce(string $scope): string {
        $nonce = bin2hex(random_bytes(16));
        $pending = $_SESSION['rmd_support_forms'][$scope] ?? [];
        $pending[$nonce] = time();
        $_SESSION['rmd_support_forms'][$scope] = array_slice($pending,-40,null,true);
        return $nonce;
    }

    public static function consumeFormNonce(string $scope): void {
        $nonce = $_POST['help_form'] ?? null;
        if (!is_string($nonce) || empty($_SESSION['rmd_support_forms'][$scope][$nonce])) {
            throw new ApplicationValidationException('Das Formular wurde bereits verarbeitet. Bitte öffne es erneut.');
        }
        unset($_SESSION['rmd_support_forms'][$scope][$nonce]);
    }

    public static function text(string $field, int $min, int $max): string {
        $raw = $_POST[$field] ?? '';
        $text = is_string($raw) ? trim($raw) : '';
        $length = mb_strlen($text, 'UTF-8');
        if ($length < $min || $length > $max) {
            throw new ApplicationValidationException('Bitte prüfe die Pflichtfelder und die erlaubte Textlänge.');
        }
        return $text;
    }

    private static function throttle(DbConnection $db, string $action, string $identity, int $limit): void {
        $window = intdiv(time(), 3600);
        $key = hash('sha256', $action . ':' . $identity . ':' . $window);
        self::db($db, 'INSERT INTO rmd_support_rate (rate_key,window_id,hits) VALUES (?,?,1)
            ON DUPLICATE KEY UPDATE hits=LEAST(hits+1,1000)', [$key,$window]);
        $row = self::db($db, 'SELECT hits FROM rmd_support_rate WHERE rate_key=? AND window_id=?', [$key,$window])[0];
        if ((int)$row['hits'] > $limit) {
            throw new ApplicationValidationException('Zu viele Anfragen. Bitte versuche es später erneut.');
        }
    }

    private static function email(): string {
        $email = strtolower(self::text('email', 3, 254));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApplicationValidationException('Bitte gib eine gültige E-Mail-Adresse an.');
        }
        return $email;
    }

    public static function attachmentLimit(): int {
        return max(1,min(10,(int)getConfig('support_attachment_max_mb',5)));
    }

    public static function upload(string $field='attachment'): ?array {
        $upload = $_FILES[$field] ?? null;
        if (!$upload || ($upload['error'] ?? null) === UPLOAD_ERR_NO_FILE) return null;
        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])
                || filesize($upload['tmp_name']) > self::attachmentLimit() * 1024 * 1024) {
            throw new ApplicationValidationException('Anhang zu groß. Erlaubt sind bis zu '.self::attachmentLimit().' MB.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
        $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'];
        if (!isset($extensions[$mime]) || (str_starts_with($mime,'image/') && !getimagesize($upload['tmp_name']))) {
            throw new ApplicationValidationException('Erlaubt sind JPG, PNG, WebP und PDF.');
        }
        $stem = pathinfo(basename(str_replace(chr(92),'/', (string)$upload['name'])), PATHINFO_FILENAME);
        $name = mb_substr(preg_replace('/[^\pL\pN ._-]/u','_', $stem) ?: 'Anhang', 0, 150);
        return [$name . '.' . $extensions[$mime],$mime,file_get_contents($upload['tmp_name'])];
    }

    public static function storeUpload(DbConnection $db, ?array $upload, ?int $contactId, ?int $ticketId, ?int $messageId): void {
        if ($upload === null) return;
        $stmt = $db->connection->prepare('INSERT INTO rmd_support_attachment (contact_id,ticket_id,message_id,filename,mime,contents) VALUES (?,?,?,?,?,?)');
        try {
            [$name,$mime,$contents] = $upload;
            $blob = null;
            $stmt->bind_param('iiissb',$contactId,$ticketId,$messageId,$name,$mime,$blob);
            for ($offset=0; $offset<strlen($contents); $offset+=65536) {
                $stmt->send_long_data(5,substr($contents,$offset,65536));
            }
            $stmt->execute();
        } finally {
            $stmt->close();
        }
    }

    private static function sendLink(WebSoccer $ws, string $email, string $subject, string $query, string $text): void {
        $url = $ws->getInternalUrl('help-center',$query,true);
        if (!preg_match('~^https?://[^/]+/~D',$url)) throw new RuntimeException('Invalid support mail base URL');
        EmailHelper::sendSystemEmail($ws,$email,$subject,$text . "\n\n" . $url . "\n");
    }

    public static function submit(DbConnection $db, WebSoccer $ws): void {
        if (!empty($_POST['website'])) return;
        $email = self::email();
        self::throttle($db,'contact',$_SERVER['REMOTE_ADDR'] ?? '',8);
        self::throttle($db,'contact-mail',$email,4);
        $kind = self::text('kind',1,32);
        if (!isset(self::contactCategories($db)[$kind]) || ($_POST['privacy'] ?? '') !== '1') {
            throw new ApplicationValidationException('Bitte wähle eine Kategorie und bestätige die Datenschutzhinweise.');
        }
        $sender = self::text('sender',0,100);
        $title = self::text('subject',3,180);
        $body = self::text('body',10,8000);
        $upload = self::upload();
        $token = bin2hex(random_bytes(32));
        $now = time();
        self::db($db,'DELETE FROM rmd_support_contact WHERE ticket_id IS NULL AND expires < ? LIMIT 100',[$now]);
        self::db($db,'DELETE FROM rmd_support_rate WHERE window_id < ? LIMIT 100',[intdiv($now,3600)-48]);

        $db->connection->begin_transaction();
        try {
            self::db($db,'INSERT INTO rmd_support_contact (email,sender,kind,subject,message,challenge,expires,created_at)
                VALUES (?,?,?,?,?,?,?,?)',[$email,$sender,$kind,$title,$body,hash('sha256',$token),$now+86400,$now]);
            $contactId = (int)$db->connection->insert_id;
            self::storeUpload($db,$upload,$contactId,null,null);
            $db->connection->commit();
        } catch (Throwable $e) {
            $db->connection->rollback();
            throw $e;
        }
        try {
            self::sendLink($ws,$email,'Royal Matchday – E-Mail-Adresse bestätigen','view=verify&token='.$token,
                'Bestätige deine E-Mail-Adresse innerhalb von 24 Stunden, damit das Support-Team deine Anfrage erhält.');
        } catch (Throwable $e) {
            self::db($db,'DELETE FROM rmd_support_contact WHERE id=? AND ticket_id IS NULL',[$contactId]);
            throw new ApplicationValidationException('Die Bestätigungs-E-Mail konnte nicht gesendet werden. Bitte versuche es später erneut.');
        }
    }

    public static function redeem(DbConnection $db, string $token, bool $verify): int {
        if (!preg_match('/^[a-f0-9]{64}$/D',$token)) throw new ApplicationValidationException('Der Zugangslink ist ungültig oder abgelaufen.');
        self::throttle($db,'redeem',$_SERVER['REMOTE_ADDR'] ?? '',24);
        $db->connection->begin_transaction();
        try {
            $row = self::db($db,'SELECT * FROM rmd_support_contact WHERE challenge=? AND expires>=? FOR UPDATE',
                [hash('sha256',$token),time()])[0] ?? null;
            if (!$row || $verify !== ($row['ticket_id'] === null)) {
                throw new ApplicationValidationException('Der Zugangslink ist ungültig oder abgelaufen.');
            }
            $ticket = (int)$row['ticket_id'];
            if ($verify) {
                $now = getNowAsTimestamp();
                self::db($db,"INSERT INTO support_ticket (user_id,category,title,priority,status,created_at,updated_at,last_reply_at)
                    VALUES (0,'allgemein',?,'normal','offen',?,?,?)",[self::sensitive($row)?'Vertrauliche externe Anfrage':$row['subject'],$now,$now,$now]);
                $ticket = (int)$db->connection->insert_id;
                $team = match ($row['kind']) {
                    'legal','privacy'=>'Administration',
                    'media','partnership'=>'Projektleitung',
                    'technical'=>'Technik',
                    default=>'Support',
                };
                self::db($db,'UPDATE support_ticket SET assignment_team=? WHERE id=?',[$team,$ticket]);
                self::db($db,'INSERT INTO support_ticket_message (ticket_id,body,created_at) VALUES (?,?,?)',
                    [$ticket,$row['message'],$now]);
                $messageId = (int)$db->connection->insert_id;
                self::db($db,'UPDATE rmd_support_attachment SET ticket_id=?,message_id=?,contact_id=NULL WHERE contact_id=?',
                    [$ticket,$messageId,(int)$row['id']]);
            }
            self::db($db,'UPDATE rmd_support_contact SET ticket_id=?,challenge=NULL,expires=0,message=NULL WHERE id=?',
                [$ticket,(int)$row['id']]);
            $db->connection->commit();
        } catch (Throwable $e) {
            $db->connection->rollback();
            throw $e;
        }
        session_regenerate_id(true);
        $_SESSION['rmd_support_guest'] = [$ticket,time()+3600];
        return $ticket;
    }

    public static function guestTicket(): int {
        [$ticket,$expires] = $_SESSION['rmd_support_guest'] ?? [0,0];
        return $expires >= time() ? (int)$ticket : 0;
    }

    public static function contact(DbConnection $db, int $ticket): ?array {
        return self::db($db,'SELECT id,ticket_id,sender,email,kind,subject FROM rmd_support_contact WHERE ticket_id=?',[$ticket])[0] ?? null;
    }

    public static function requestLink(DbConnection $db, WebSoccer $ws, int $ticket): void {
        $email = self::email();
        self::throttle($db,'access',$_SERVER['REMOTE_ADDR'] ?? '',8);
        self::throttle($db,'access-mail',$email,4);
        $row = self::contact($db,$ticket);
        if ($row && hash_equals($row['email'],$email)) {
            try {
                self::notifyGuest($db,$ws,$ticket,'Zugang zu deiner Anfrage');
            } catch (ApplicationValidationException $e) {
                error_log('Support: Gast-Zugangslink konnte nicht versendet werden.');
            }
        }
    }

    public static function notifyGuest(DbConnection $db, WebSoccer $ws, int $ticket, string $subject): void {
        $row = self::contact($db,$ticket);
        if (!$row) return;
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256',$token);
        self::db($db,'UPDATE rmd_support_contact SET challenge=?,expires=? WHERE id=?',
            [$hash,time()+86400*7,(int)$row['id']]);
        try {
            self::sendLink($ws,$row['email'],'RMD-'.$ticket.' – '.$subject,'view=access&token='.$token,
                'Hier kannst du deine Anfrage öffnen. Der Link ist sieben Tage gültig und kann einmal verwendet werden.');
        } catch (Throwable $e) {
            self::db($db,'UPDATE rmd_support_contact SET challenge=NULL,expires=0 WHERE id=? AND challenge=?',[(int)$row['id'],$hash]);
            throw new ApplicationValidationException('Die E-Mail mit dem Zugangslink konnte nicht versendet werden.');
        }
    }

    public static function guestReply(DbConnection $db, int $ticket): void {
        if ($ticket < 1 || $ticket !== self::guestTicket()) throw new ApplicationValidationException('Bitte öffne deinen Zugangslink.');
        self::throttle($db,'reply',(string)$ticket,20);
        $body = self::text('body',2,8000);
        $upload = self::upload();
        $db->connection->begin_transaction();
        try {
            $row = self::db($db,'SELECT status FROM support_ticket WHERE id=? AND user_id=0 FOR UPDATE',[$ticket])[0] ?? null;
            if (!$row || in_array($row['status'],['geschlossen','abgelehnt'],true)) throw new ApplicationValidationException('Die Anfrage ist abgeschlossen.');
            $now = getNowAsTimestamp();
            self::db($db,'INSERT INTO support_ticket_message (ticket_id,body,created_at) VALUES (?,?,?)',[$ticket,$body,$now]);
            self::storeUpload($db,$upload,null,$ticket,(int)$db->connection->insert_id);
            $status = in_array($row['status'],['beantwortet','rueckfrage'],true) ? 'offen' : $row['status'];
            self::db($db,'UPDATE support_ticket SET status=?,updated_at=?,last_reply_at=? WHERE id=?',[$status,$now,$now,$ticket]);
            if ($status !== $row['status']) self::audit($db,$ticket,0,'guest_reply','Antwort des Gastes eingegangen');
            $db->connection->commit();
        } catch (Throwable $e) {
            $db->connection->rollback();
            throw $e;
        }
    }

    public static function attachments(DbConnection $db, int $ticket, bool $internal=false): array {
        return self::db($db,'SELECT A.id,A.message_id,A.filename,A.mime FROM rmd_support_attachment A
            JOIN support_ticket_message M ON M.id=A.message_id AND M.ticket_id=A.ticket_id WHERE A.ticket_id=?'
            . ($internal ? '' : ' AND M.is_internal=0').' ORDER BY A.id',[$ticket]);
    }

    public static function download(DbConnection $db, int $ticket, int $file, bool $internal=false): void {
        $row = self::db($db,'SELECT A.filename,A.mime,A.contents FROM rmd_support_attachment A
            JOIN support_ticket_message M ON M.id=A.message_id AND M.ticket_id=A.ticket_id WHERE A.ticket_id=? AND A.id=?'
            . ($internal ? '' : ' AND M.is_internal=0'),[$ticket,$file])[0] ?? null;
        if (!$row) { http_response_code(404); exit; }
        header('Content-Type: '.$row['mime']);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox; default-src 'none'");
        header('Cache-Control: private, no-store');
        header("Content-Disposition: ".(str_starts_with($row['mime'],'image/') ? 'inline' : 'attachment')."; filename*=UTF-8''".rawurlencode($row['filename']));
        echo $row['contents'];
        exit;
    }

    public static function downloadLegacy(DbConnection $db, array $ticket, int $message, bool $internal=false): void {
        $path = $ticket['screenshot_path'] ?? '';
        if ($message > 0) {
            $row = self::db($db,'SELECT attachment_path FROM support_ticket_message WHERE ticket_id=? AND id=?'
                . ($internal ? '' : ' AND is_internal=0'),[(int)$ticket['id'],$message])[0] ?? [];
            $path = $row['attachment_path'] ?? '';
        }
        if (!preg_match('~^uploads/support_tickets/(st_[0-9]+_[0-9]+\.(?:png|jpe?g|gif|webp))$~iD',$path,$matches)
            || !is_file(BASE_FOLDER.'/'.$path)) {
            http_response_code(404);
            exit;
        }
        $file = BASE_FOLDER.'/'.$path;
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
        if (!in_array($mime,['image/png','image/jpeg','image/webp','image/gif'],true)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: '.$mime);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox; default-src 'none'");
        header('Cache-Control: private, no-store');
        header('Content-Disposition: inline; filename="'.$matches[1].'"');
        readfile($file);
        exit;
    }

    public static function origin($source, $object): ?array {
        $modules = [
            'player'=>['Spielerprofil','squad'], 'match'=>['Spielbericht','match'],
            'youth-match'=>['Jugendspiel','match'], 'transfer-negotiation'=>['Transferverhandlung','transfers'],
            'finances'=>['Finanzübersicht','finances'], 'stadium'=>['Stadionmanagement','stadium_fans'],
            'training'=>['Training','squad'], 'league'=>['Wettbewerb','competitions'],
            'livematch'=>['Liveticker','match'], 'formation'=>['Aufstellung','squad'],
            'office'=>['Managerbüro','question'], 'scouting'=>['Scouting','squad'],
        ];
        if (!is_string($source) || !isset($modules[$source])) return null;
        return ['page'=>$source,'label'=>$modules[$source][0],'area'=>$modules[$source][1],
            'object'=>filter_var($object,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2000000000]]) ?: 0];
    }

    public static function legalAccess(array $admin): bool {
        if (empty($admin['r_admin']) || !empty($admin['r_demo'])) return false;
        $ids = preg_split('/[\s,]+/',trim((string)getConfig('support_legal_admin_ids','')));
        return in_array((string)($admin['id'] ?? ''),$ids,true) && !empty($admin['id']);
    }

    public static function sensitive(?array $contact): bool {
        return $contact && in_array($contact['kind'],['legal','privacy'],true);
    }

    public static function articles(DbConnection $db, string $search=''): array {
        $search = mb_substr(trim($search),0,100);
        $args = $search === '' ? [] : [$search,$search,$search];
        return self::db($db,'SELECT * FROM rmd_support_article WHERE published=1'
            . ($args ? ' AND (LOCATE(?,title)>0 OR LOCATE(?,topic)>0 OR LOCATE(?,body)>0)' : '').' ORDER BY updated_at DESC,id DESC LIMIT 50',$args);
    }

    public static function suggestArticles(DbConnection $db, string $query, string $topic=''): array {
        $articles = self::articles($db,$query);
        if ($topic !== '') $articles = array_values(array_filter($articles,static fn($article)=>$article['topic']===$topic));
        if ($articles || trim($query)==='') return $articles;
        $words = preg_split('/[^\pL\pN]+/u',mb_strtolower(mb_substr($query,0,100)),-1,PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_slice(array_unique(array_filter($words,static fn($word)=>mb_strlen($word)>3
            && !in_array($word,['kann','habe','haben','möchte','nicht','einer','einen','bitte','mein','meine','wird','sich'],true))),0,8);
        if (!$words) return [];
        $ranked = [];
        foreach (self::articles($db) as $article) {
            if ($topic !== '' && $article['topic'] !== $topic) continue;
            $heading = mb_strtolower($article['title'].' '.$article['topic']);
            $body = mb_strtolower($article['body']);
            $score = 0;
            foreach ($words as $word) {
                $stem = rtrim($word,'sn');
                if (mb_strlen($stem)<4) $stem=$word;
                $score += str_contains($heading,$stem) ? 3 : (str_contains($body,$stem) ? 1 : 0);
            }
            if ($score>0) $ranked[] = ['score'=>$score,'article'=>$article];
        }
        usort($ranked,static fn($a,$b)=>$b['score']<=>$a['score']);
        return array_column(array_slice($ranked,0,5),'article');
    }

    public static function incidents(DbConnection $db): array {
        return self::db($db,'SELECT * FROM rmd_support_incident WHERE published=1 ORDER BY updated_at DESC,id DESC LIMIT 100');
    }

    public static function audit(DbConnection $db, int $ticket, int $adminId, string $event, string $detail): void {
        self::db($db,'INSERT INTO rmd_support_history (ticket_id,admin_id,event,detail,created_at) VALUES (?,?,?,?,?)',
            [$ticket,$adminId,$event,$detail,getNowAsTimestamp()]);
    }
}

