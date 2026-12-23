<?php
/** Native FTG community forum. All mutating calls are made through the CSRF protected POST endpoint. */
require_once __DIR__.'/CommunityForumEditorMethods.trait.php';
class CommunityForumService {
    use CommunityForumEditorMethods;
    private $db;
    private $ws;
    private $uid;
    private $admin;
    private $threadConfigCache = array();
    private $editorConfigCache = array();
    private $boardAccessCache = array();

    private function threadConfig($boardId) {
        if(isset($this->threadConfigCache[$boardId]))return $this->threadConfigCache[$boardId];
        $config=CommunityForumThreadConfig::resolve(array());$settings=array();
        foreach($this->query('SELECT setting_key,setting_value FROM forum_setting WHERE setting_key IN (?,?)',array('thread_view','thread_view_'.(int)$boardId)) as $row)$settings[$row['setting_key']]=json_decode($row['setting_value'],true);
        foreach(array('thread_view','thread_view_'.(int)$boardId) as $key)$config=CommunityForumThreadConfig::resolve($settings[$key]??array(),$config);
        return $this->threadConfigCache[$boardId]=$config;
    }

    private function canModerate($boardId) {
        if (!in_array((int)$boardId,$this->allowedBoardIds('view'),true)) return false;
        if($this->admin)return true;
        $rule=$this->one("SELECT decision FROM forum_user_permission WHERE board_id=? AND user_id=? AND permission_key='moderate'",array($boardId,$this->uid));
        if($rule&&$rule['decision']!=='inherit')return $rule['decision']==='allow';
        $allow=false;
        foreach($this->query("SELECT P.decision FROM forum_permission P JOIN forum_user_group G ON G.group_id=P.group_id WHERE P.board_id=? AND G.user_id=? AND P.permission_key='moderate'",array($boardId,$this->uid)) as $group){
            if($group['decision']==='deny')return false;if($group['decision']==='allow')$allow=true;
        }
        return $allow||(bool)$this->one('SELECT 1 yes FROM forum_moderator WHERE board_id=? AND user_id=?',array($boardId,$this->uid));
    }

    private function canEditPost($post,$config,$moderator) {
        return $moderator||($config['own_edit']&&(int)$post['user_id']===$this->uid&&(int)$post['deleted_at']===0
            &&time()-(int)$post['created_at']<=$config['edit_minutes']*60);
    }

    private function enforcePostRules($boardId,$body) {
        $this->validateEditorBody($boardId,$body);
        $config=$this->threadConfig($boardId);
        if(mb_strlen($body)>$config['max_length'])throw new InvalidArgumentException('Maximal '.$config['max_length'].' Zeichen pro Beitrag.');
        if(!$config['quote']&&preg_match('/\[quote[=\]]/i',$body))throw new InvalidArgumentException('Zitate sind in diesem Forum deaktiviert.');
        if(!$config['links']&&(preg_match('/\[url[=\]]/i',$body)||preg_match('#https?://#i',$body)))throw new InvalidArgumentException('Links sind in diesem Forum deaktiviert.');
        // Lock one manager row so simultaneous submissions cannot bypass the interval.
        $user=$this->one('SELECT id,datum_anmeldung FROM user WHERE id=? FOR UPDATE',array($this->uid));
        $interval=$config['min_interval'];
        if(time()-(int)($user['datum_anmeldung']??0)<$config['new_user_days']*86400)$interval=max($interval,$config['new_user_interval']);
        $last=$this->one('SELECT MAX(created_at) stamp FROM forum_post WHERE user_id=?',array($this->uid));
        if($last&&time()-(int)$last['stamp']<$interval)throw new InvalidArgumentException('Bitte mindestens '.$interval.' Sekunden zwischen Beiträgen warten.');
    }

    public function __construct($db, $ws) {
        $this->db = $db;
        $this->ws = $ws;
        $this->uid = (int) $ws->getUser()->id;
        $this->admin = (bool) $ws->getUser()->isAdmin();
        if (!$this->uid) throw new InvalidArgumentException('Bitte zuerst einloggen.');
        $db->connection->set_charset('utf8mb4');
        if (!$this->tableExists('forum_board')) throw new RuntimeException('Forum-Migration 202610010001 ist noch nicht installiert.');
    }

    private function tableExists($table) {
        $name = $this->db->connection->real_escape_string($table);
        $result = $this->db->connection->query("SHOW TABLES LIKE '" . $name . "'");
        $found = $result && $result->num_rows > 0;
        if ($result) $result->free();
        return $found;
    }

    private function query($sql, $values = array()) {
        $statement = $this->db->connection->prepare($sql);
        if (!$statement) throw new RuntimeException('Forum-Abfrage konnte nicht vorbereitet werden: ' . $this->db->connection->error);
        if ($values) {
            $types = '';
            foreach ($values as $value) $types .= is_int($value) ? 'i' : 's';
            $statement->bind_param($types, ...$values);
        }
        if (!$statement->execute()) {
            $message = $statement->error;
            $statement->close();
            throw new RuntimeException('Forum-Abfrage fehlgeschlagen: ' . $message);
        }
        $result = $statement->get_result();
        $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : array();
        $statement->close();
        return $rows;
    }

    private function one($sql, $values = array()) {
        $rows = $this->query($sql, $values);
        return $rows ? $rows[0] : null;
    }

    /** Viewing a topic must still work when the host prevents optional metadata writes. */
    private function recordViewMetadata(string $sql, array $values): void {
        try {
            $this->query($sql,$values);
        } catch (mysqli_sql_exception $error) {
            if (!in_array($error->getCode(),[1142,1143,1227],true)) throw $error;
            PageDiagnosticsHelper::logError($error,'forum/lesestatus');
        }
    }

    private function cleanText($value, $minimum, $maximum, $label) {
        $value = trim(str_replace("\0", '', (string) $value));
        $length = mb_strlen($value);
        if ($length < $minimum || $length > $maximum) throw new InvalidArgumentException($label . ' muss zwischen ' . $minimum . ' und ' . $maximum . ' Zeichen lang sein.');
        return $value;
    }

    private function isBanned() {
        $row = $this->one('SELECT until_at FROM forum_ban WHERE user_id=?', array($this->uid));
        return $row && ((int) $row['until_at'] === 0 || (int) $row['until_at'] > time());
    }

    private function requireWritable() {
        if ($this->isBanned()) throw new InvalidArgumentException('Dein Forum-Zugang ist gesperrt.');
    }

    private function allowedBoardIds($permission = 'view') {
        return $this->boardAccessCache[$permission]??=RmdForumStructure::allowedBoards($this->db,$this->uid,$this->admin,$permission);
    }

    private function requireBoardAccess($boardId, $permission = 'view') {
        if (!in_array((int)$boardId, $this->allowedBoardIds($permission), true)) throw new InvalidArgumentException('Dieses Forum ist nicht sichtbar oder du besitzt nicht die erforderliche Berechtigung.');
    }

    private function authorSelect() {
        return "U.nick author_name,U.picture author_picture,U.datum_anmeldung author_since,V.id club_id,V.name club_name,V.bild club_picture";
    }

    private function authorJoin() {
        return " JOIN user U ON U.id=P.user_id LEFT JOIN verein V ON V.id=(SELECT VV.id FROM verein VV WHERE VV.user_id=U.id ORDER BY VV.id LIMIT 1) ";
    }

    public function state($input) {
        $view = (string) ($input['view'] ?? 'home');
        if($view==='preview')return $this->chatThreadPreview((int)($input['id']??0));
        if($view==='editor')return $this->editorState($input);
        if($view==='mention-search')return $this->mentionSearch($input);
        if($view==='reaction-users')return $this->reactionUsers((int)($input['post_id']??0));
        if ($view === 'dashboard') return $this->dashboard();
        $base = array(
            'view' => $view,
            'uid' => $this->uid,
            'name' => (string) $this->ws->getUser()->username,
            'admin' => $this->admin,
            'unread' => $this->unreadCount(),
            'open_reports' => $this->admin ? (int) (($this->one("SELECT COUNT(*) amount FROM forum_report WHERE status='open'")['amount'] ?? 0)) : 0,
            'summary' => $this->communitySummary(),
        );
        if ($view === 'home') return $base + $this->home();
        if ($view === 'board') return $base + $this->board((int) ($input['id'] ?? 0), $input);
        if ($view === 'thread') return $base + $this->thread((int) ($input['id'] ?? 0), (int) ($input['page_no'] ?? 1), (string)($input['target']??''),$input);
        if ($view === 'search') return $base + $this->search((string) ($input['q'] ?? ''));
        if ($view === 'subscriptions') {
            $where='EXISTS(SELECT 1 FROM forum_subscription S WHERE S.thread_id=T.id AND S.user_id=?)';$values=array($this->uid);
            if($this->tableExists('forum_board_subscription')){$where.=' OR EXISTS(SELECT 1 FROM forum_board_subscription BS WHERE BS.board_id=T.board_id AND BS.user_id=?)';$values[]=$this->uid;}
            return $base + array('title'=>'Abonnierte Themen und Foren','threads'=>$this->threadRows('',$where,$values));
        }
        if ($view === 'unread') return $base + array('title' => 'Ungelesene Themen', 'threads' => $this->threadRows('', 'T.last_post_id>COALESCE(R.last_post_id,0)', array()));
        if ($view === 'recent') return $base + array('title' => 'Neueste Beiträge', 'threads' => $this->threadRows('', '1=1', array(), 50, 0, false));
        if ($view === 'members') return $base + array('title' => 'Mitglieder', 'members' => $this->members());
        if ($view === 'moderation' && $this->admin) return $base + $this->moderation();
        throw new InvalidArgumentException('Unbekannte Forum-Ansicht.');
    }

    private function dashboard() {
        $boards = $this->allowedBoardIds();
        $scope = implode(',', $boards ?: array(0));
        $totals = $this->one("SELECT
            (SELECT COUNT(*) FROM forum_thread WHERE board_id IN ($scope)) threads,
            (SELECT COUNT(*) FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id
                WHERE T.board_id IN ($scope) AND P.deleted_at=0) posts,
            (SELECT COUNT(*) FROM user WHERE status='1') members,
            (SELECT COUNT(*) FROM user WHERE status='1' AND lastonline>=?
                AND COALESCE(c_hideinonlinelist, '0') IN ('0', '')) online_count", array(time() - 900));

        return array(
            'summary' => $totals,
            'recent' => $this->dashboardThreads($scope, false),
            'new' => $this->dashboardThreads($scope, true),
        );
    }

    private function dashboardThreads($scope, $newTopics) {
        $order = $newTopics ? 'T.created_at' : 'T.last_post_at';
        return $this->query("SELECT T.id, T.title, T.created_at, T.last_post_at, T.reply_count,
            B.title board_title, U.nick author_name, LU.nick last_author_name,
            (T.last_post_id>COALESCE(R.last_post_id,0)) unread
            FROM forum_thread T
            JOIN forum_board B ON B.id=T.board_id
            LEFT JOIN user U ON U.id=T.user_id
            LEFT JOIN forum_post LP ON LP.id=T.last_post_id AND LP.deleted_at=0
            LEFT JOIN user LU ON LU.id=LP.user_id
            LEFT JOIN forum_thread_read R ON R.thread_id=T.id AND R.user_id=?
            WHERE T.board_id IN ($scope)
            ORDER BY $order DESC, T.id DESC LIMIT 5", array($this->uid));
    }

    private function communitySummary() {
        $scope=implode(',',$this->allowedBoardIds('read'))?:'0';
        $totals = $this->one("SELECT
            (SELECT COUNT(*) FROM forum_thread WHERE board_id IN ($scope)) threads,
            (SELECT COUNT(*) FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE T.board_id IN ($scope) AND P.deleted_at=0) posts,
            (SELECT COUNT(*) FROM user WHERE status='1') members,
            (SELECT COUNT(*) FROM user WHERE status='1' AND lastonline>=?) online_count",
            array(time()-900));
        return array(
            'threads' => (int) ($totals['threads'] ?? 0),
            'posts' => (int) ($totals['posts'] ?? 0),
            'members' => (int) ($totals['members'] ?? 0),
            'online_count' => (int) ($totals['online_count'] ?? 0)
        );
    }

    private function members() {
        $scope=implode(',',$this->allowedBoardIds('read'))?:'0';
        return $this->query("SELECT U.id,U.nick author_name,U.picture author_picture,U.datum_anmeldung author_since,U.lastonline,
            V.name club_name,V.bild club_picture,
            (SELECT COUNT(*) FROM forum_thread T WHERE T.user_id=U.id AND T.board_id IN ($scope)) thread_count,
            (SELECT COUNT(*) FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE P.user_id=U.id AND P.deleted_at=0 AND T.board_id IN ($scope)) post_count
            FROM user U
            LEFT JOIN verein V ON V.id=(SELECT VV.id FROM verein VV WHERE VV.user_id=U.id ORDER BY VV.id LIMIT 1)
            WHERE U.status='1'
            ORDER BY post_count DESC,U.lastonline DESC,U.nick ASC LIMIT 100");
    }

    private function home() {
        $allowed=$this->allowedBoardIds('read');
        if (!$allowed) return array('categories'=>array(),'trending'=>array());
        $categories = $this->query("SELECT * FROM forum_category WHERE active=1 AND archived=0 AND id IN (SELECT category_id FROM forum_board WHERE id IN (".implode(',',array_map('intval',$allowed)).")) ORDER BY sort_order,id");
        $boards = $this->query("SELECT B.*,
            (SELECT COUNT(*) FROM forum_thread T WHERE T.board_id=B.id) thread_count,
            (SELECT COUNT(*) FROM forum_post P JOIN forum_thread T2 ON T2.id=P.thread_id WHERE T2.board_id=B.id AND P.deleted_at=0) post_count,
            (SELECT T3.title FROM forum_thread T3 WHERE T3.board_id=B.id ORDER BY T3.last_post_at DESC,T3.id DESC LIMIT 1) last_title,
            (SELECT T3.id FROM forum_thread T3 WHERE T3.board_id=B.id ORDER BY T3.last_post_at DESC,T3.id DESC LIMIT 1) last_thread_id,
            (SELECT T3.last_post_at FROM forum_thread T3 WHERE T3.board_id=B.id ORDER BY T3.last_post_at DESC,T3.id DESC LIMIT 1) last_post_at,
            (SELECT U3.nick FROM forum_thread T3 JOIN forum_post P3 ON P3.id=T3.last_post_id JOIN user U3 ON U3.id=P3.user_id WHERE T3.board_id=B.id ORDER BY T3.last_post_at DESC,T3.id DESC LIMIT 1) last_author_name,
            (SELECT V3.bild FROM forum_thread T3 JOIN forum_post P3 ON P3.id=T3.last_post_id LEFT JOIN verein V3 ON V3.user_id=P3.user_id WHERE T3.board_id=B.id ORDER BY T3.last_post_at DESC,T3.id DESC,V3.id LIMIT 1) last_author_picture,
            (SELECT COUNT(*) FROM forum_thread TU LEFT JOIN forum_thread_read RU ON RU.thread_id=TU.id AND RU.user_id=? WHERE TU.board_id=B.id AND TU.last_post_id>COALESCE(RU.last_post_id,0)) unread_count
            FROM forum_board B WHERE B.active=1 AND B.id IN (".implode(',',array_map('intval',$allowed)).") ORDER BY B.category_id,B.sort_order,B.id", array($this->uid));
        $byCategory = [];
        $children = [];
        foreach ($boards as $board) {
            $byCategory[(int)$board['category_id']][] = $board;
            if ($board['parent_id']) $children[(int)$board['parent_id']][] = $board;
        }
        foreach ($categories as &$category) {
            $rows = $byCategory[(int)$category['id']] ?? [];
            if (str_starts_with($category['rmd_key'] ?? '', 'competition-')) {
                $rows = array_values(array_filter($rows, [RmdForumStructure::class,'isCompetitionRoot']));
                foreach ($rows as &$board) {
                    $board['competition_logo'] = RmdForumStructure::logo($this->db,$board);
                    $board['competition_children'] = [];
                    foreach ($children[(int)$board['id']] ?? [] as $child) {
                        $board['competition_children'][] = array_intersect_key($child,array_flip(['id','title','unread_count']));
                        foreach (['thread_count','post_count','unread_count'] as $field) $board[$field] += $child[$field];
                        if ([(int)$child['last_post_at'],(int)$child['last_thread_id']] > [(int)$board['last_post_at'],(int)$board['last_thread_id']]) {
                            foreach (['last_title','last_thread_id','last_post_at','last_author_name','last_author_picture'] as $field) $board[$field]=$child[$field];
                        }
                    }
                }
                unset($board);
            }
            $category['boards'] = $rows;
        }
        unset($category);
        // Only expose activity from boards the current manager may actually view.
        // The forum dashboard must not reveal that private/moderation boards exist.
        $scope=implode(',',array_map('intval',$allowed));
        $totals=$this->one("SELECT (SELECT COUNT(*) FROM forum_thread WHERE board_id IN ($scope)) threads,(SELECT COUNT(*) FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE T.board_id IN ($scope) AND P.deleted_at=0) posts,(SELECT COUNT(*) FROM user WHERE status='1') members");
        $online=$this->query("SELECT U.id,U.nick,U.lastonline,V.name club_name,V.bild club_picture FROM user U LEFT JOIN verein V ON V.id=(SELECT VV.id FROM verein VV WHERE VV.user_id=U.id ORDER BY VV.id LIMIT 1) WHERE U.status='1' AND U.lastonline>=? ORDER BY U.lastonline DESC LIMIT 64",array(time()-900));
        $authors=$this->query("SELECT U.id,U.nick author_name,V.name club_name,V.bild club_picture,COUNT(*) post_count FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id JOIN user U ON U.id=P.user_id LEFT JOIN verein V ON V.id=(SELECT VV.id FROM verein VV WHERE VV.user_id=U.id ORDER BY VV.id LIMIT 1) WHERE T.board_id IN ($scope) AND P.deleted_at=0 AND P.created_at>=? GROUP BY U.id,U.nick,V.name,V.bild ORDER BY post_count DESC,U.nick LIMIT 5",array(time()-604800));
        return array('categories' => $categories, 'trending' => $this->threadRows('', '1=1', array(), 8), 'community'=>array('threads'=>(int)($totals['threads']??0),'posts'=>(int)($totals['posts']??0),'members'=>(int)($totals['members']??0),'online_count'=>count($online),'online'=>$online,'top_authors'=>$authors));
    }

    private function threadRows($extraJoin, $where, $values, $limit = 50, $offset = 0, $pinFirst = true, $order = 'T.last_post_at DESC') {
        $allowed=$this->allowedBoardIds('read'); if(!$allowed)return array();
        $sql = "SELECT T.*,B.title board_title,U.nick author_name,V.name club_name,V.bild club_picture,
            LP.body last_post_body,LU.nick last_author_name,LV.bild last_club_picture,
            LEFT(FP.body,220) first_post_body,
            COALESCE(R.last_post_id,0) read_post_id,(T.last_post_id>COALESCE(R.last_post_id,0)) unread,
            EXISTS(SELECT 1 FROM forum_subscription FS WHERE FS.thread_id=T.id AND FS.user_id=?) subscribed
            FROM forum_thread T JOIN forum_board B ON B.id=T.board_id JOIN user U ON U.id=T.user_id
            LEFT JOIN verein V ON V.id=(SELECT VV.id FROM verein VV WHERE VV.user_id=U.id ORDER BY VV.id LIMIT 1)
            LEFT JOIN forum_post LP ON LP.id=T.last_post_id LEFT JOIN user LU ON LU.id=LP.user_id
            LEFT JOIN verein LV ON LV.id=(SELECT LVC.id FROM verein LVC WHERE LVC.user_id=LP.user_id ORDER BY LVC.id LIMIT 1)
            LEFT JOIN forum_post FP ON FP.id=(SELECT MIN(FPP.id) FROM forum_post FPP WHERE FPP.thread_id=T.id AND FPP.deleted_at=0)
            LEFT JOIN forum_thread_read R ON R.thread_id=T.id AND R.user_id=? " . $extraJoin . " WHERE T.board_id IN (".implode(',',array_map('intval',$allowed)).") AND (" . $where . ")
            ORDER BY " . ($pinFirst ? "T.is_pinned DESC," : "") . $order . ",T.id DESC LIMIT " . (int) $limit . " OFFSET " . (int) $offset;
        return $this->query($sql, array_merge(array($this->uid, $this->uid), $values));
    }

    private function board($id, $input) {
        $board = $this->one('SELECT B.*,C.title category_title FROM forum_board B JOIN forum_category C ON C.id=B.category_id WHERE B.id=? AND B.active=1', array($id));
        if (!$board) throw new InvalidArgumentException('Forum nicht gefunden.');
        $this->requireBoardAccess($id, 'view');
        $this->requireBoardAccess($id, 'read');
        if (RmdForumStructure::isCompetitionRoot($board)) {
            $allowed=$this->allowedBoardIds('read');
            $board['competition_logo']=RmdForumStructure::logo($this->db,$board);
            $board['competition_root']=true;
            $children=$this->query('SELECT id,title FROM forum_board WHERE parent_id=? AND id IN ('.implode(',',array_map('intval',$allowed)).') ORDER BY sort_order,id',[$id]);
            return ['board'=>$board,'children'=>$children];
        }
        if ($board['parent_id'] && in_array((int)$board['parent_id'],$this->allowedBoardIds('read'),true)) {
            $parent=$this->one('SELECT id,parent_id,title,rmd_key FROM forum_board WHERE id=?',[(int)$board['parent_id']]);
            if ($parent && RmdForumStructure::isCompetitionRoot($parent)) $board['competition_parent']=$parent;
        }
        $config=CommunityForumViewConfig::defaults();$roles=array();$settings=array();
        foreach ($this->query('SELECT setting_key,setting_value FROM forum_setting WHERE setting_key IN (?,?,?)',array('category_view','category_view_'.$id,'category_roles')) as $setting) {
            $settings[$setting['setting_key']]=json_decode($setting['setting_value'],true);
        }
        // Resolve global defaults first, then the selected forum's optional overrides.
        foreach(array('category_view','category_view_'.$id) as $key) {
            if(isset($settings[$key]))$config=CommunityForumViewConfig::sanitize($settings[$key],$config);
        }
        $roles=is_array($settings['category_roles']??null)?$settings['category_roles']:array();
        $filter=($config['filters'] && in_array($input['filter']??'',array('unread','pinned','closed'),true))?$input['filter']:'all';
        $orders=array('activity'=>'T.last_post_at DESC','newest'=>'T.created_at DESC','oldest'=>'T.created_at ASC','replies'=>'T.reply_count DESC','views'=>'T.views DESC','title'=>'T.title ASC');
        $sort=($config['sorting'] && isset($orders[$input['sort']??'']))?$input['sort']:$config['sort'];
        $perPage=in_array((int)($input['per_page']??0),array(10,20,30,50),true)?(int)$input['per_page']:$config['per_page'];
        $counts=$this->one("SELECT COUNT(*) total,COALESCE(SUM(T.last_post_id>COALESCE(R.last_post_id,0)),0) unread,
            COALESCE(SUM(T.is_pinned=1),0) pinned,COALESCE(SUM(T.status='locked'),0) closed
            FROM forum_thread T LEFT JOIN forum_thread_read R ON R.thread_id=T.id AND R.user_id=? WHERE T.board_id=?",array($this->uid,$id));
        $where='T.board_id=?';
        if($filter==='unread')$where.=' AND T.last_post_id>COALESCE(R.last_post_id,0)';
        if($filter==='pinned')$where.=' AND T.is_pinned=1';
        if($filter==='closed')$where.=" AND T.status='locked'";
        $total=(int)$counts[$filter==='all'?'total':$filter];
        $pages=max(1,(int)ceil($total/$perPage));$page=min($pages,max(1,(int)($input['page_no']??1)));
        $threads=$this->threadRows('',$where,array($id),$perPage,($page-1)*$perPage,$sort==='activity'||$config['keep_pinned'],$orders[$sort]);
        $userIds=array_unique(array_map('intval',array_column($threads,'user_id')));$authorGroups=array();
        if($userIds)foreach($this->query('SELECT UG.user_id,G.id,G.name FROM forum_user_group UG JOIN forum_group G ON G.id=UG.group_id AND G.active=1 WHERE UG.user_id IN ('.implode(',',$userIds).') ORDER BY G.sort_order DESC,G.id DESC') as $group) {
            if(!isset($authorGroups[$group['user_id']]))$authorGroups[$group['user_id']]=$group;
        }
        $adminUsers=array();
        if($userIds)foreach($this->query("SELECT U.id FROM user U WHERE ".RmdIngameAdmin::condition($this->db,'U')." AND U.id IN (".implode(',',$userIds).")") as $adminUser)$adminUsers[(int)$adminUser['id']]=true;
        foreach($threads as &$thread) {
            $group=$authorGroups[$thread['user_id']]??array('name'=>'Manager','id'=>0);
            if(isset($adminUsers[(int)$thread['user_id']])&&!isset($authorGroups[$thread['user_id']]))$group=array('name'=>'Administrator','id'=>0);
            $thread['author_role']=$group['name'];
            $defaultColor=stripos($group['name'],'admin')!==false?'#C8102E':(stripos($group['name'],'entwicklung')!==false?'#2869D8':(stripos($group['name'],'moderat')!==false?'#7650B8':'#159A59'));
            $color=$roles[$group['id']]??$defaultColor;
            $thread['author_role_color']=preg_match('/^#[0-9a-f]{6}$/i',$color)?$color:'#159A59';
            $thread['description']=mb_substr(preg_replace('/\[[^\]]*\]/','',trim($thread['first_post_body']??'')),0,180);
            unset($thread['first_post_body'],$thread['last_post_body']);
        }unset($thread);
        $board['can_create']=!$this->isBanned() && (!(int)$board['read_only']||$this->admin) && in_array($id,$this->allowedBoardIds('create_thread'),true);
        $ready=$this->tableExists('forum_board_subscription');
        $board['subscription_available']=$ready;
        $board['subscribed']=$ready && (bool)$this->one('SELECT 1 yes FROM forum_board_subscription WHERE board_id=? AND user_id=?',array($id,$this->uid));
        $allowed=$this->allowedBoardIds('read');
        $children=$allowed?$this->query('SELECT * FROM forum_board WHERE parent_id=? AND id IN ('.implode(',',array_map('intval',$allowed)).') ORDER BY sort_order,id',[$id]):[];
        foreach ($children as &$child) $child['competition_logo']=RmdForumStructure::logo($this->db,$child);
        unset($child);$board['competition_logo']=RmdForumStructure::logo($this->db,$board);
        return array('board'=>$board,'children'=>$children,'threads'=>$threads,'page_no'=>$page,'per_page'=>$perPage,'total'=>$total,'pages'=>$pages,
            'filter'=>$filter,'sort'=>$sort,'counts'=>$counts,'category_config'=>$config);
    }

    private function chatThreadPreview($id) {
        $thread=$this->one('SELECT T.id,T.board_id,T.title,B.title board_title FROM forum_thread T JOIN forum_board B ON B.id=T.board_id WHERE T.id=?',array($id));
        if(!$thread)throw new InvalidArgumentException('Thema nicht verfügbar.');
        $this->requireBoardAccess((int)$thread['board_id'],'view');
        $this->requireBoardAccess((int)$thread['board_id'],'read');
        $count=$this->one('SELECT COUNT(*) amount FROM forum_post WHERE thread_id=? AND deleted_at=0',array($id));
        return array('id'=>(int)$thread['id'],'title'=>$thread['title'],'board_title'=>$thread['board_title'],'reply_count'=>max(0,(int)$count['amount']-1));
    }

    private function thread($id, $page, $target = '', $input = array()) {
        $thread = $this->one('SELECT T.*,B.title board_title,B.read_only,B.category_id,C.title category_title,U.nick author_name FROM forum_thread T JOIN forum_board B ON B.id=T.board_id JOIN forum_category C ON C.id=B.category_id JOIN user U ON U.id=T.user_id WHERE T.id=?', array($id));
        if (!$thread) throw new InvalidArgumentException('Thema nicht gefunden.');
        $this->requireBoardAccess((int)$thread['board_id'], 'view');
        $this->requireBoardAccess((int)$thread['board_id'], 'read');
        if(!empty($thread['merged_into_id']))return $this->thread((int)$thread['merged_into_id'],$page,$target,$input);
        $config=$this->threadConfig((int)$thread['board_id']);$moderator=$this->canModerate((int)$thread['board_id']);
        $perPage=in_array((int)($input['per_page']??0),array(10,15,20,30,50),true)?(int)$input['per_page']:$config['per_page'];
        $includeDeleted=$moderator&&!empty($input['include_deleted']);$visibility=$includeDeleted?'1=1':'P.deleted_at=0';
        $totalRow=$this->one("SELECT COUNT(*) amount FROM forum_post P WHERE P.thread_id=? AND ".$visibility,array($id));
        $total=(int)($totalRow['amount']??0);$pages=max(1,(int)ceil($total/$perPage));
        $this->recordViewMetadata('UPDATE forum_thread SET views=views+1 WHERE id=?', array($id));
        $page = min($pages,max(1, $page));
        $targetPost=0;
        if(!empty($input['post_id'])){
            $direct=$this->one('SELECT P.id FROM forum_post P WHERE P.id=? AND P.thread_id=? AND '.$visibility,array((int)$input['post_id'],$id));
            if(!$direct)throw new InvalidArgumentException('Der Beitrag ist nicht sichtbar oder gehört nicht zu diesem Thema.');
            $targetPost=(int)$direct['id'];
        }
        if($target==='last')$targetPost=(int)$thread['last_post_id'];
        if($target==='unread'){
            $read=$this->one('SELECT last_post_id FROM forum_thread_read WHERE thread_id=? AND user_id=?',array($id,$this->uid));
            $first=$this->one('SELECT id FROM forum_post WHERE thread_id=? AND deleted_at=0 AND id>? ORDER BY id LIMIT 1',array($id,(int)($read['last_post_id']??0)));
            $targetPost=(int)($first['id']??$thread['last_post_id']);
        }
        if($targetPost){
            $before=$this->one('SELECT COUNT(*) amount FROM forum_post P WHERE P.thread_id=? AND '.$visibility.' AND P.id<?',array($id,$targetPost));
            $page=(int)floor((int)$before['amount']/$perPage)+1;
        }
        $scope=implode(',',$this->allowedBoardIds('read'))?:'0';
        $posts = $this->query("SELECT P.*," . $this->authorSelect() . ",
            (SELECT COUNT(*) FROM forum_post PX JOIN forum_thread TX ON TX.id=PX.thread_id WHERE PX.user_id=P.user_id AND PX.deleted_at=0 AND TX.board_id IN ($scope)) author_posts,
            U.lastonline,U.c_hideinonlinelist,
            IF(RP.deleted_at=0,RP.body,'') reply_body,RU.nick reply_author
            FROM forum_post P " . $this->authorJoin() . " LEFT JOIN forum_post RP ON RP.id=P.reply_to_post_id AND RP.thread_id=P.thread_id LEFT JOIN user RU ON RU.id=RP.user_id
            WHERE P.thread_id=? AND ".$visibility." ORDER BY P.id LIMIT ".(int)$perPage." OFFSET " . (($page - 1) * $perPage), array($id));
        $reactions = array();
        if ($posts) {
            $ids = array_map('intval', array_column($posts, 'id'));
            foreach ($this->query('SELECT post_id,reaction,COUNT(*) amount,MAX(user_id=?) selected FROM forum_reaction WHERE post_id IN (' . implode(',', $ids) . ') GROUP BY post_id,reaction', array($this->uid)) as $row) $reactions[(int) $row['post_id']][] = $row;
        }
        $authors=array_unique(array_map('intval',array_column($posts,'user_id')));$roles=array();$colors=array();
        $roleConfig=$this->one("SELECT setting_value FROM forum_setting WHERE setting_key='category_roles'");
        if($roleConfig)$colors=json_decode($roleConfig['setting_value'],true)?:array();
        if($authors){
            foreach($this->query('SELECT UG.user_id,G.id,G.name FROM forum_user_group UG JOIN forum_group G ON G.id=UG.group_id AND G.active=1 WHERE UG.user_id IN ('.implode(',',$authors).') ORDER BY G.sort_order DESC') as $group)if(!isset($roles[$group['user_id']]))$roles[$group['user_id']]=$group;
            foreach($this->query("SELECT U.id FROM user U WHERE ".RmdIngameAdmin::condition($this->db,'U')." AND U.id IN (".implode(',',$authors).")") as $admin)if(!isset($roles[$admin['id']]))$roles[$admin['id']]=array('id'=>0,'name'=>'Administrator');
        }
        $banned=$this->isBanned();
        foreach ($posts as $index=>&$post) {
            $post['reactions'] = (int)$post['deleted_at']===0?($reactions[(int) $post['id']] ?? array()):array();
            $role=$roles[$post['user_id']]??array('id'=>0,'name'=>'Manager');$post['author_role']=$role['name'];
            $post['author_role_color']=$colors[$role['id']]??(stripos($role['name'],'admin')!==false?'#C8102E':(stripos($role['name'],'moderat')!==false?'#7650B8':'#159A59'));
            $post['online']=empty($post['c_hideinonlinelist'])&&(int)$post['lastonline']>=time()-900;
            unset($post['lastonline'],$post['c_hideinonlinelist']);
            $post['number']=($page-1)*$perPage+$index+1;
            $post['can_edit']=!$banned&&$this->canEditPost($post,$config,$moderator);
            $post['can_delete']=$moderator||($config['own_delete']&&(int)$post['user_id']===$this->uid&&$post['can_edit']);
        }
        unset($post);
        if ($posts && $this->tableExists('forum_attachment')) {
            $ids=array_map('intval',array_column($posts,'id'));$attachments=array();
            foreach($this->query('SELECT * FROM forum_attachment WHERE post_id IN ('.implode(',',$ids).') ORDER BY id') as $attachment)$attachments[(int)$attachment['post_id']][]=$this->attachmentDescriptor($attachment);
            foreach($posts as &$post)$post['attachments']=$attachments[(int)$post['id']]??array();unset($post);
            $referenceIds=array();foreach($posts as $post)foreach(CommunityForumBBCode::ids($post['body'],'attach') as $referenceId)$referenceIds[$referenceId]=$referenceId;
            if($referenceIds){$references=array();$readBoards=array_intersect($this->allowedBoardIds('view'),$this->allowedBoardIds('read'));
                foreach($this->query('SELECT A.* FROM forum_attachment A JOIN forum_post P ON P.id=A.post_id JOIN forum_thread T ON T.id=P.thread_id WHERE A.id IN ('.implode(',',$referenceIds).') AND P.deleted_at=0 AND T.board_id IN ('.implode(',',$readBoards?:array(0)).')') as $f)$references[(int)$f['id']]=$this->attachmentDescriptor($f);
                foreach($posts as &$post){$known=array_map('intval',array_column($post['attachments'],'id'));foreach(CommunityForumBBCode::ids($post['body'],'attach') as $ref)if(isset($references[$ref])&&!in_array($ref,$known,true))$post['attachments'][]=$references[$ref];}unset($post);
            }
        }
        unset($post);
        if ($posts && $this->tableExists('forum_poll')) {
            $postIds=array_map('intval',array_column($posts,'id'));$polls=array();
            foreach($this->query('SELECT * FROM forum_poll WHERE post_id IN ('.implode(',', $postIds).') ORDER BY id') as $poll)$polls[(int)$poll['post_id']]=$this->pollResults($poll,(int)$thread['board_id']);
            foreach($posts as &$post)$post['poll']=$polls[(int)$post['id']]??null;unset($post);
        }
        $lastPost = $posts ? max(array_map('intval',array_column($posts,'id'))) : 0;
        $this->recordViewMetadata('INSERT INTO forum_thread_read(thread_id,user_id,last_post_id,read_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE last_post_id=GREATEST(last_post_id,VALUES(last_post_id)),read_at=VALUES(read_at)', array($id, $this->uid, $lastPost, time()));
        $thread['subscribed'] = (bool) $this->one('SELECT 1 yes FROM forum_subscription WHERE thread_id=? AND user_id=?', array($id, $this->uid));
        $thread['can_moderate']=$moderator;$thread['can_reply']=!$this->isBanned()&&($this->admin||($thread['status']==='open'&&!(int)$thread['read_only']&&in_array((int)$thread['board_id'],$this->allowedBoardIds('reply'),true)));
        $thread['can_upload']=$config['uploads']&&in_array((int)$thread['board_id'],$this->allowedBoardIds('upload'),true);
        $this->editorThreadExtras($posts,(int)$thread['board_id']);
        return array('thread' => $thread, 'posts' => $posts, 'page_no' => $page,'per_page'=>$perPage,'total'=>$total,'pages'=>$pages,
            'include_deleted'=>$includeDeleted,'thread_config'=>$config,'target_post_id'=>$targetPost,
            'smileys'=>$this->editorSmileys($this->editorConfig((int)$thread['board_id'])));
    }

    private function search($query) {
        $query = trim($query);
        if (mb_strlen($query) < 2) return array('query' => $query, 'threads' => array(), 'posts' => array());
        $like = '%' . $query . '%';
        $allowed=$this->allowedBoardIds('read'); if(!$allowed)return array('query'=>$query,'threads'=>array(),'posts'=>array());
        return array(
            'query' => $query,
            'threads' => $this->threadRows('', 'T.title LIKE ?', array($like), 40),
            'posts' => $this->query("SELECT P.id,P.thread_id,P.body,P.created_at,T.title,U.nick author_name FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id JOIN user U ON U.id=P.user_id WHERE T.board_id IN (".implode(',',array_map('intval',$allowed)).") AND P.deleted_at=0 AND P.body LIKE ? ORDER BY P.created_at DESC LIMIT 40", array($like)),
        );
    }

    private function unreadCount() {
        $allowed=$this->allowedBoardIds('read'); if(!$allowed)return 0;
        $row = $this->one('SELECT COUNT(*) amount FROM forum_thread T LEFT JOIN forum_thread_read R ON R.thread_id=T.id AND R.user_id=? WHERE T.board_id IN ('.implode(',',array_map('intval',$allowed)).') AND T.last_post_id>COALESCE(R.last_post_id,0) AND T.user_id<>?', array($this->uid, $this->uid));
        return (int) ($row['amount'] ?? 0);
    }

    public function mutate($action, $input) {
        if($action==='save-editor-draft')return $this->saveEditorDraft($input);
        if($action==='save-editor-preferences')return $this->saveEditorPreferences($input);
        if($action==='remove-attachment')return $this->removeAttachment($input);
        if($action==='close-poll')return $this->closeEditorPoll($input);
        if ($action === 'create-thread') return $this->createThread($input);
        if ($action === 'reply') return $this->reply($input);
        if ($action === 'react') return $this->react($input);
        if ($action === 'edit-post') return $this->editPost($input);
        if ($action === 'delete-post') return $this->deleteOwnPost($input);
        if ($action === 'subscribe') return $this->subscribe($input);
        if ($action === 'subscribe-board') return $this->subscribeBoard($input);
        if ($action === 'report') return $this->report($input);
        if ($action === 'mark-all-read') return $this->markAllRead();
        if ($action === 'moderate') return $this->moderate($input);
        if ($action === 'vote-poll') return $this->votePoll($input);
        throw new InvalidArgumentException('Unbekannte Forum-Aktion.');
    }

    private function createThread($input) {
        $this->requireWritable();
        $boardId = (int) ($input['board_id'] ?? 0);
        $this->requireBoardAccess($boardId,'view');$this->requireBoardAccess($boardId,'read');
        $this->requireBoardAccess($boardId, 'create_thread');
        $board = $this->one('SELECT * FROM forum_board WHERE id=? AND active=1 FOR UPDATE', array($boardId));
        if (!$board || RmdForumStructure::isCompetitionRoot($board) || ((int) $board['read_only'] && !$this->admin)) throw new InvalidArgumentException('In diesem Forum darfst du kein Thema erstellen.');
        $title = $this->cleanText($input['title'] ?? '', 4, 180, 'Der Titel');
        $body = $this->cleanText($input['body'] ?? '', 3, 20000, 'Der Beitrag');
        $now = time();
        $this->db->connection->begin_transaction();
        try {
            $body=$this->normalizeEditorInput($boardId,$body);
            $this->enforcePostRules($boardId,$body);
            $this->query('INSERT INTO forum_thread(board_id,user_id,title,created_at,updated_at,last_post_at) VALUES(?,?,?,?,?,?)', array($boardId, $this->uid, $title, $now, $now, $now));
            $threadId = (int) $this->db->connection->insert_id;
            $this->query('INSERT INTO forum_post(thread_id,user_id,body,created_at,updated_at) VALUES(?,?,?,?,?)', array($threadId, $this->uid, $body, $now, $now));
            $postId = (int) $this->db->connection->insert_id;
            $this->query('UPDATE forum_thread SET last_post_id=? WHERE id=?', array($postId, $threadId));
            $this->claimAttachments($input['attachment_ids'] ?? '', $postId, $boardId);
            $this->savePoll($input['poll_json'] ?? '',$threadId,$postId,$now);
            if (!empty($input['subscribe'])) $this->query('INSERT IGNORE INTO forum_subscription(thread_id,user_id,created_at) VALUES(?,?,?)', array($threadId, $this->uid, $now));
            $this->publishEditorMetadata($postId,$threadId,$boardId,$input);
            $this->deleteEditorDraft('new',$boardId);
            $this->db->connection->commit();
            $this->sendMentionNotifications($postId);
            $this->notifyForumSubscribers($threadId,true);
            return array('ok' => true, 'thread_id' => $threadId);
        } catch (Throwable $e) { $this->db->connection->rollback(); throw $e; }
    }

    private function reply($input) {
        $this->requireWritable();
        $threadId = (int) ($input['thread_id'] ?? 0);
        $body = $this->cleanText($input['body'] ?? '', 2, 20000, 'Der Beitrag');
        $replyTo = max(0, (int) ($input['reply_to'] ?? 0));
        $now = time();
        $this->db->connection->begin_transaction();
        try {
            $thread = $this->one('SELECT T.*,B.read_only FROM forum_thread T JOIN forum_board B ON B.id=T.board_id WHERE T.id=? FOR UPDATE', array($threadId));
            if (!$thread) throw new InvalidArgumentException('Thema nicht gefunden.');
            $this->requireBoardAccess((int)$thread['board_id'], 'reply');
            $this->requireBoardAccess((int)$thread['board_id'], 'read');
            if (($thread['status'] !== 'open' || (int) $thread['read_only']) && !$this->admin) throw new InvalidArgumentException('Dieses Thema ist geschlossen.');
            $body=$this->normalizeEditorInput((int)$thread['board_id'],$body);
            $this->enforcePostRules((int)$thread['board_id'],$body);
            if ($replyTo && !$this->one('SELECT 1 yes FROM forum_post WHERE id=? AND thread_id=?', array($replyTo, $threadId))) $replyTo = 0;
            $this->query('INSERT INTO forum_post(thread_id,user_id,body,reply_to_post_id,created_at,updated_at) VALUES(?,?,?,?,?,?)', array($threadId, $this->uid, $body, $replyTo, $now, $now));
            $postId = (int) $this->db->connection->insert_id;
            $this->query('UPDATE forum_thread SET reply_count=reply_count+1,last_post_id=?,last_post_at=?,updated_at=? WHERE id=?', array($postId, $now, $now, $threadId));
            $this->claimAttachments($input['attachment_ids'] ?? '', $postId, (int)$thread['board_id']);
            $this->savePoll($input['poll_json'] ?? '',$threadId,$postId,$now);
            if (!empty($input['subscribe'])) $this->query('INSERT IGNORE INTO forum_subscription(thread_id,user_id,created_at) VALUES(?,?,?)', array($threadId, $this->uid, $now));
            $this->publishEditorMetadata($postId,$threadId,(int)$thread['board_id'],$input);
            if(array_key_exists('subscribe',$input)&&empty($input['subscribe']))$this->query('DELETE FROM forum_subscription WHERE thread_id=? AND user_id=?',array($threadId,$this->uid));
            $this->deleteEditorDraft('reply',$threadId);
            $this->db->connection->commit();
            $this->sendMentionNotifications($postId);
            $this->notifyForumSubscribers($threadId,false);
            return array('ok' => true, 'thread_id' => $threadId, 'post_id' => $postId);
        } catch (Throwable $e) { $this->db->connection->rollback(); throw $e; }
    }

    private function react($input) {
        $this->requireWritable();
        $postId = (int) ($input['post_id'] ?? 0);
        $reaction = (string) ($input['reaction'] ?? '');
        if (!in_array($reaction, array('like','heart','laugh','fire','helpful'), true)) throw new InvalidArgumentException('Unbekannte Reaktion.');
        $post=$this->one('SELECT T.board_id FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE P.id=? AND P.deleted_at=0', array($postId));
        if (!$post) throw new InvalidArgumentException('Beitrag nicht gefunden.');
        $this->requireBoardAccess((int)$post['board_id'],'view');$this->requireBoardAccess((int)$post['board_id'],'read');
        $config=$this->threadConfig((int)$post['board_id']);
        if(!$config['reactions']||!in_array($reaction,$config['enabled_reactions'],true))throw new InvalidArgumentException('Diese Reaktion ist deaktiviert.');
        $this->db->connection->begin_transaction();
        try{
            $locked=$this->one('SELECT id FROM forum_post WHERE id=? AND deleted_at=0 FOR UPDATE',array($postId));
            if(!$locked)throw new InvalidArgumentException('Beitrag nicht mehr verfügbar.');
            if(!empty($input['remove']))$this->query('DELETE FROM forum_reaction WHERE post_id=? AND user_id=? AND reaction=?',array($postId,$this->uid,$reaction));
            else{$this->query('DELETE FROM forum_reaction WHERE post_id=? AND user_id=?',array($postId,$this->uid));$this->query('INSERT INTO forum_reaction(post_id,user_id,reaction,created_at) VALUES(?,?,?,?)',array($postId,$this->uid,$reaction,time()));}
            $this->db->connection->commit();
        }catch(Throwable $e){$this->db->connection->rollback();throw $e;}
        if(empty($input['remove']))$this->notifyEditorReaction($postId);
        return array('ok' => true);
    }

    private function reactionUsers($postId) {
        $post=$this->one('SELECT T.board_id FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE P.id=? AND P.deleted_at=0',array($postId));
        if(!$post)throw new InvalidArgumentException('Beitrag nicht gefunden.');
        $this->requireBoardAccess((int)$post['board_id'],'view');$this->requireBoardAccess((int)$post['board_id'],'read');
        return array('users'=>$this->query('SELECT U.id,U.nick,R.reaction FROM forum_reaction R JOIN user U ON U.id=R.user_id WHERE R.post_id=? ORDER BY R.created_at DESC LIMIT 100',array($postId)));
    }

    private function editPost($input) {
        $this->requireWritable();$id=(int)($input['post_id']??0);$body=$this->cleanText($input['body']??'',2,20000,'Der Beitrag');
        $this->db->connection->begin_transaction();
        try{
            $post=$this->one('SELECT P.*,T.board_id FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE P.id=? FOR UPDATE',array($id));
            if(!$post)throw new InvalidArgumentException('Beitrag nicht gefunden.');
            if (!empty($post['rmd_report_html'])) throw new InvalidArgumentException('Verknüpfte Spieltagsberichte werden über die Redaktion bearbeitet.');
            $board=(int)$post['board_id'];$this->requireBoardAccess($board,'view');$this->requireBoardAccess($board,'read');$config=$this->threadConfig($board);
            if(!$this->canEditPost($post,$config,$this->canModerate($board)))throw new InvalidArgumentException('Dieser Beitrag darf nicht mehr bearbeitet werden.');
            $body=$this->normalizeEditorInput($board,$body);
            if(mb_strlen($body)>$config['max_length'])throw new InvalidArgumentException('Beitrag zu lang.');
            $this->validateEditorBody($board,$body);
            if(!$config['links']&&preg_match('#https?://|\[url[=\]]#i',$body))throw new InvalidArgumentException('Links sind deaktiviert.');
            if(!$config['quote']&&preg_match('/\[quote[=\]]/i',$body))throw new InvalidArgumentException('Zitate sind deaktiviert.');
            if(!$this->tableExists('forum_post_revision'))throw new InvalidArgumentException('Bitte zuerst Migration 202611050002 ausführen.');
            $this->query('INSERT INTO forum_post_revision(post_id,actor_user_id,body,created_at) VALUES(?,?,?,?)',array($id,$this->uid,$post['body'],time()));
            $this->query('UPDATE forum_post SET body=?,updated_at=? WHERE id=?',array($body,time(),$id));
            $this->query("INSERT INTO forum_moderation_action(actor_user_id,thread_id,post_id,action,reason,created_at) VALUES(?,?,?,'edit-post','Beitrag bearbeitet',?)",array($this->uid,(int)$post['thread_id'],$id,time()));
            $this->claimAttachments($input['attachment_ids']??'',$id,$board);
            $this->publishEditorMetadata($id,(int)$post['thread_id'],$board,$input);
            $this->deleteEditorDraft('edit',$id);
            $this->db->connection->commit();$this->sendMentionNotifications($id);return array('ok'=>true);
        }catch(Throwable $e){$this->db->connection->rollback();throw $e;}
    }

    private function refreshThreadCounters($threadId) {
        $stats=$this->one('SELECT COUNT(*) amount,MAX(id) last_id FROM forum_post WHERE thread_id=? AND deleted_at=0',array($threadId));
        $last=$this->one('SELECT created_at FROM forum_post WHERE id=?',array((int)($stats['last_id']??0)));
        $this->query('UPDATE forum_thread SET reply_count=?,last_post_id=?,last_post_at=COALESCE(?,created_at) WHERE id=?',array(max(0,(int)$stats['amount']-1),(int)($stats['last_id']??0),$last?(int)$last['created_at']:null,$threadId));
    }

    private function deleteOwnPost($input) {
        $this->requireWritable();$id=(int)($input['post_id']??0);
        $post=$this->one('SELECT P.*,T.board_id FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE P.id=?',array($id));
        if(!$post)throw new InvalidArgumentException('Beitrag nicht gefunden.');
        $board=(int)$post['board_id'];$this->requireBoardAccess($board,'view');$this->requireBoardAccess($board,'read');$config=$this->threadConfig($board);
        if(!$this->canModerate($board)&&!($config['own_delete']&&(int)$post['user_id']===$this->uid&&$this->canEditPost($post,$config,false)))throw new InvalidArgumentException('Keine Löschberechtigung.');
        $this->setPostVisibility($id,(int)$post['thread_id'],true,'Beitrag ausgeblendet');
        return array('ok'=>true);
    }

    private function setPostVisibility($postId,$threadId,$hidden,$reason) {
        $this->db->connection->begin_transaction();
        try{
            $this->one('SELECT id FROM forum_thread WHERE id=? FOR UPDATE',array($threadId));
            $this->query('UPDATE forum_post SET deleted_at=?,deleted_by=? WHERE id=? AND thread_id=?',array($hidden?time():0,$hidden?$this->uid:0,$postId,$threadId));
            $this->refreshThreadCounters($threadId);
            $this->query('INSERT INTO forum_moderation_action(actor_user_id,thread_id,post_id,action,reason,created_at) VALUES(?,?,?,?,?,?)',array($this->uid,$threadId,$postId,$hidden?'delete-post':'restore-post',$reason,time()));
            $this->db->connection->commit();
        }catch(Throwable $e){$this->db->connection->rollback();throw $e;}
    }

    private function claimAttachments($value,$postId,$boardId=0) {return $this->claimEditorAttachments($value,$postId,$boardId);}

    private function savePoll($value,$threadId,$postId,$now) {return $this->saveEditorPoll($value,$threadId,$postId,$now);}

    private function votePoll($input) {
        $this->requireWritable();if(!$this->tableExists('forum_poll'))throw new InvalidArgumentException('Umfragen sind noch nicht aktiviert.');
        $pollId=(int)($input['poll_id']??0);$raw=$input['option_ids']??array();if(!is_array($raw))$raw=explode(',',(string)$raw);
        $optionIds=array_values(array_unique(array_filter(array_map('intval',$raw))));
        $poll=$this->one('SELECT Q.*,T.board_id,P.deleted_at FROM forum_poll Q JOIN forum_thread T ON T.id=Q.thread_id JOIN forum_post P ON P.id=Q.post_id WHERE Q.id=?',array($pollId));
        if(!$poll||$poll['deleted_at']||!$optionIds)throw new InvalidArgumentException('Ungültige Abstimmung.');
        $this->requireBoardAccess((int)$poll['board_id'],'view');$this->requireBoardAccess((int)$poll['board_id'],'read');
        if(!empty($poll['closed_at'])||($poll['ends_at']&&time()>=(int)$poll['ends_at']))throw new InvalidArgumentException('Diese Umfrage ist beendet.');
        if(count($optionIds)>max(1,(int)($poll['max_choices']??1)))throw new InvalidArgumentException('Zu viele Antworten ausgewählt.');
        if(!$poll['allow_multiple']&&count($optionIds)!==1)throw new InvalidArgumentException('Bitte genau eine Antwort wählen.');
        $valid=$this->query('SELECT id FROM forum_poll_option WHERE poll_id=? AND id IN ('.implode(',',$optionIds).')',array($pollId));
        if(count($valid)!==count($optionIds))throw new InvalidArgumentException('Antwort gehört nicht zu dieser Umfrage.');
        $this->db->connection->begin_transaction();
        try{
            $lockedPoll=$this->one('SELECT * FROM forum_poll WHERE id=? FOR UPDATE',array($pollId));
            if(!$lockedPoll||!empty($lockedPoll['closed_at'])||(!empty($lockedPoll['ends_at'])&&time()>=(int)$lockedPoll['ends_at']))throw new InvalidArgumentException('Diese Umfrage ist beendet.');
            $this->one('SELECT id FROM user WHERE id=? FOR UPDATE',array($this->uid));
            if(!$poll['allow_change']&&$this->one('SELECT 1 yes FROM forum_poll_vote WHERE poll_id=? AND user_id=?',array($pollId,$this->uid)))throw new InvalidArgumentException('Deine Stimme wurde bereits gespeichert.');
            $this->query('DELETE FROM forum_poll_vote WHERE poll_id=? AND user_id=?',array($pollId,$this->uid));
            foreach($optionIds as $optionId)$this->query('INSERT INTO forum_poll_vote(poll_id,option_id,user_id,created_at) VALUES(?,?,?,?)',array($pollId,$optionId,$this->uid,time()));
            $this->db->connection->commit();return array('ok'=>true);
        }catch(Throwable $e){$this->db->connection->rollback();throw $e;}
    }

    public function upload($input,$files) {return $this->uploadEditor($input,$files);}

    private function notifyForumSubscribers($threadId,$newTopic) {
        // Notification failures never undo an already committed forum contribution.
        try {
            $thread=$this->one('SELECT B.* FROM forum_board B JOIN forum_thread T ON T.board_id=B.id WHERE T.id=? AND B.active=1 AND B.archived=0',array($threadId));
            if(!$thread)return;
            $boardId=(int)$thread['id'];
            $subscription='EXISTS(SELECT 1 FROM forum_subscription S WHERE S.thread_id=? AND S.user_id=U.id)';
            $values=array($threadId);
            if($this->tableExists('forum_board_subscription')){$subscription.=' OR EXISTS(SELECT 1 FROM forum_board_subscription BS WHERE BS.board_id=? AND BS.user_id=U.id)';$values[]=$boardId;}
            $recipients=$this->query("SELECT U.id,".RmdIngameAdmin::condition($this->db,'U')." is_admin FROM user U WHERE U.status='1' AND U.id<>".(int)$this->uid." AND (".$subscription.")",$values);
            foreach($recipients as $recipient){
                $uid=(int)$recipient['id'];$permitted=true;
                if(!$recipient['is_admin'])foreach(array('view','read') as $permission){
                    $rule=$this->one('SELECT decision FROM forum_user_permission WHERE board_id=? AND user_id=? AND permission_key=?',array($boardId,$uid,$permission));
                    $decision=$rule['decision']??'inherit';
                    if($decision==='inherit'){
                        $rules=$this->query('SELECT P.decision FROM forum_permission P JOIN forum_user_group UG ON UG.group_id=P.group_id WHERE P.board_id=? AND UG.user_id=? AND P.permission_key=?',array($boardId,$uid,$permission));
                        foreach($rules as $groupRule){if($groupRule['decision']==='deny'){$decision='deny';break;}if($groupRule['decision']==='allow')$decision='allow';}
                    }
                    if($decision==='deny'||($decision!=='allow'&&$thread['visibility']!=='public')){$permitted=false;break;}
                }
                if($permitted)NotificationsDataService::createNotification($this->ws,$this->db,$uid,
                    $newTopic?'Neues Thema in einem abonnierten Forum':'Neue Antwort in einer abonnierten Diskussion',
                    array(),'forum','home','#forum-topic='.(int)$threadId);
            }
        }catch(Throwable $e){error_log('Forum subscription notification: '.$e->getMessage());}
    }

    private function subscribeBoard($input) {
        $id=(int)($input['board_id']??0);
        $this->requireWritable();$this->requireBoardAccess($id,'view');$this->requireBoardAccess($id,'read');
        if(!$this->tableExists('forum_board_subscription'))throw new InvalidArgumentException('Bitte zuerst die Forum-Migration 202611050001 im AdminCenter ausführen.');
        if(!empty($input['enabled']))$this->query('INSERT IGNORE INTO forum_board_subscription(board_id,user_id,created_at) VALUES(?,?,?)',array($id,$this->uid,time()));
        else $this->query('DELETE FROM forum_board_subscription WHERE board_id=? AND user_id=?',array($id,$this->uid));
        return array('ok'=>true);
    }

    private function subscribe($input) {
        $this->requireWritable();
        $threadId = (int) ($input['thread_id'] ?? 0);
        $thread=$this->one('SELECT board_id FROM forum_thread WHERE id=?',array($threadId));if(!$thread)throw new InvalidArgumentException('Thema nicht gefunden.');$this->requireBoardAccess((int)$thread['board_id'],'view');
        if (!empty($input['enabled'])) $this->query('INSERT IGNORE INTO forum_subscription(thread_id,user_id,created_at) SELECT id,?,? FROM forum_thread WHERE id=?', array($this->uid, time(), $threadId));
        else $this->query('DELETE FROM forum_subscription WHERE thread_id=? AND user_id=?', array($threadId, $this->uid));
        return array('ok' => true);
    }

    private function report($input) {
        $this->requireWritable();
        $postId = (int) ($input['post_id'] ?? 0);
        $post=$this->one('SELECT T.board_id FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE P.id=? AND P.deleted_at=0',array($postId));if(!$post)throw new InvalidArgumentException('Beitrag nicht gefunden.');$this->requireBoardAccess((int)$post['board_id'],'view');$this->requireBoardAccess((int)$post['board_id'],'read');
        if(!$this->threadConfig((int)$post['board_id'])['report'])throw new InvalidArgumentException('Meldungen sind in diesem Unterforum deaktiviert.');
        $reason = (string) ($input['reason'] ?? 'other');
        if (!in_array($reason, array('insult','spam','advertising','rules','other'), true)) $reason = 'other';
        $detail = trim(mb_substr((string) ($input['detail'] ?? ''), 0, 500));
        $this->query('INSERT INTO forum_report(post_id,reporter_user_id,reason,detail,created_at) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason),detail=VALUES(detail),status=\'open\',handled_by=0,handled_at=0', array($postId, $this->uid, $reason, $detail, time()));
        return array('ok' => true);
    }

    private function markAllRead() {
        $now = time();
        $this->query('INSERT INTO forum_thread_read(thread_id,user_id,last_post_id,read_at) SELECT id,?,last_post_id,? FROM forum_thread ON DUPLICATE KEY UPDATE last_post_id=VALUES(last_post_id),read_at=VALUES(read_at)', array($this->uid, $now));
        return array('ok' => true);
    }

    private function moderation() {
        return array(
            'title' => 'Moderation',
            'reports' => $this->query("SELECT R.*,P.body,T.title,U.nick author_name,RU.nick reporter_name FROM forum_report R JOIN forum_post P ON P.id=R.post_id JOIN forum_thread T ON T.id=P.thread_id JOIN user U ON U.id=P.user_id JOIN user RU ON RU.id=R.reporter_user_id WHERE R.status='open' ORDER BY R.created_at"),
            'audit' => $this->query('SELECT A.*,U.nick actor_name,T.nick target_name FROM forum_moderation_action A JOIN user U ON U.id=A.actor_user_id LEFT JOIN user T ON T.id=A.target_user_id ORDER BY A.id DESC LIMIT 50'),
        );
    }

    private function moderate($input) {
        $this->requireWritable();
        $mode = (string) ($input['mode'] ?? '');
        $threadId = (int) ($input['thread_id'] ?? 0);
        $postId = (int) ($input['post_id'] ?? 0);
        $reportId = (int) ($input['report_id'] ?? 0);
        $reason = trim(mb_substr((string) ($input['reason'] ?? ''), 0, 500));
        if($postId){$post=$this->one('SELECT thread_id,user_id FROM forum_post WHERE id=?',array($postId));if(!$post)throw new InvalidArgumentException('Beitrag nicht gefunden.');$threadId=(int)$post['thread_id'];}
        if($reportId){$report=$this->one('SELECT P.thread_id FROM forum_report R JOIN forum_post P ON P.id=R.post_id WHERE R.id=?',array($reportId));if(!$report)throw new InvalidArgumentException('Meldung nicht gefunden.');$threadId=(int)$report['thread_id'];}
        $thread=$this->one('SELECT board_id FROM forum_thread WHERE id=?',array($threadId));
        if(!$thread)throw new InvalidArgumentException('Thema nicht gefunden.');
        $boardId=(int)$thread['board_id'];$this->requireBoardAccess($boardId,'view');$this->requireBoardAccess($boardId,'read');
        if(!$this->canModerate($boardId))throw new InvalidArgumentException('Keine Moderationsberechtigung für dieses Forum.');
        if(($mode==='solve'||$mode==='unsolve')&&!$this->threadConfig($boardId)['solved'])throw new InvalidArgumentException('Gelöst-Status ist in diesem Forum deaktiviert.');
        if ($mode === 'lock' || $mode === 'unlock') $this->query('UPDATE forum_thread SET status=? WHERE id=?', array($mode === 'lock' ? 'locked' : 'open', $threadId));
        elseif ($mode === 'pin' || $mode === 'unpin') $this->query('UPDATE forum_thread SET is_pinned=? WHERE id=?', array($mode === 'pin' ? 1 : 0, $threadId));
        elseif ($mode === 'solve' || $mode === 'unsolve') $this->query('UPDATE forum_thread SET is_solved=? WHERE id=?', array($mode === 'solve' ? 1 : 0, $threadId));
        elseif ($mode === 'delete-post') {
            $this->setPostVisibility($postId,$threadId,true,$reason);return array('ok'=>true);
        }
        elseif($mode==='restore-post'){$this->setPostVisibility($postId,$threadId,false,$reason);return array('ok'=>true);}
        elseif($mode==='move-thread'){
            $target=(int)($input['board_id']??0);$this->requireBoardAccess($target,'view');$this->requireBoardAccess($target,'read');
            if(!$this->canModerate($target))throw new InvalidArgumentException('Keine Moderationsberechtigung im Ziel-Forum.');
            RmdForumStructure::requireSafeMove($this->db,$boardId,$target);
            $this->query('UPDATE forum_thread SET board_id=? WHERE id=?',array($target,$threadId));
        }
        elseif($mode==='merge-thread'){
            $targetId=(int)($input['target_thread_id']??0);
            if(!$targetId||$targetId===$threadId)throw new InvalidArgumentException('Ein anderes Ziel-Thema angeben.');
            if(!$this->tableExists('forum_post_revision'))throw new InvalidArgumentException('Bitte zuerst Migration 202611050002 ausführen.');
            $target=$this->one('SELECT board_id,merged_into_id FROM forum_thread WHERE id=?',array($targetId));
            if(!$target||$target['merged_into_id'])throw new InvalidArgumentException('Kein gültiges Ziel-Thema.');
            $this->requireBoardAccess((int)$target['board_id'],'read');$this->requireBoardAccess((int)$target['board_id'],'view');
            if(!$this->canModerate((int)$target['board_id']))throw new InvalidArgumentException('Keine Moderationsrechte im Ziel-Thema.');
            RmdForumStructure::requireSafeMove($this->db,$boardId,(int)$target['board_id']);
            $this->db->connection->begin_transaction();
            try{
                $locked=$this->query('SELECT id,merged_into_id FROM forum_thread WHERE id IN (?,?) ORDER BY id FOR UPDATE',array($threadId,$targetId));
                if(count($locked)!==2||array_sum(array_map('intval',array_column($locked,'merged_into_id'))))throw new InvalidArgumentException('Themen wurden inzwischen geändert.');
                $this->query('UPDATE forum_post SET thread_id=? WHERE thread_id=?',array($targetId,$threadId));
                if($this->tableExists('forum_poll'))$this->query('UPDATE forum_poll SET thread_id=? WHERE thread_id=?',array($targetId,$threadId));
                $this->query('INSERT IGNORE INTO forum_subscription(thread_id,user_id,created_at) SELECT ?,user_id,created_at FROM forum_subscription WHERE thread_id=?',array($targetId,$threadId));
                $this->query('DELETE FROM forum_thread_read WHERE thread_id=?',array($targetId));
                $this->query("UPDATE forum_thread SET merged_into_id=?,status='locked' WHERE id=?",array($targetId,$threadId));
                $this->refreshThreadCounters($threadId);$this->refreshThreadCounters($targetId);
                $this->query("INSERT INTO forum_moderation_action(actor_user_id,thread_id,action,reason,created_at) VALUES(?,?,'merge-thread',?,?)",array($this->uid,$threadId,'Ziel-Thema #'.$targetId.' · '.$reason,time()));
                $this->db->connection->commit();
            }catch(Throwable $e){$this->db->connection->rollback();throw $e;}
            return array('ok'=>true,'thread_id'=>$targetId);
        }
        elseif($mode==='warn'){
            if(!$postId||$reason==='')throw new InvalidArgumentException('Für eine Verwarnung sind Beitrag und Begründung erforderlich.');
            $this->query("INSERT INTO forum_moderation_action(actor_user_id,target_user_id,thread_id,post_id,action,reason,created_at) VALUES(?,?,?,?,'warn',?,?)",array($this->uid,(int)$post['user_id'],$threadId,$postId,$reason,time()));
            NotificationsDataService::createNotification($this->ws,$this->db,(int)$post['user_id'],'Du hast eine Verwarnung der Forenmoderation erhalten',array(),'forum','home','#forum-topic='.$threadId);
            return array('ok'=>true);
        }
        elseif ($mode === 'resolve-report' || $mode === 'dismiss-report') $this->query('UPDATE forum_report SET status=?,handled_by=?,handled_at=? WHERE id=?', array($mode === 'resolve-report' ? 'resolved' : 'dismissed', $this->uid, time(), $reportId));
        else throw new InvalidArgumentException('Unbekannte Moderationsaktion.');
        $this->query('INSERT INTO forum_moderation_action(actor_user_id,thread_id,post_id,action,reason,created_at) VALUES(?,?,?,?,?,?)', array($this->uid, $threadId, $postId, $mode, $reason, time()));
        return array('ok' => true);
    }
}
