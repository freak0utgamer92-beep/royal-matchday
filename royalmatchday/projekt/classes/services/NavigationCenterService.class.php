<?php

/** One live menu catalogue, with drafts and one reversible publication. */
final class NavigationCenterService {
    public const MIGRATION = '202611200002';
    public const STATE = 'frontend_nav_state';
    private const PLACEMENT = [
        'show_left'=>'TINYINT UNSIGNED NULL',
        'show_top'=>'TINYINT UNSIGNED NULL',
        'show_mobile'=>'TINYINT UNSIGNED NULL',
        'top_weight'=>'DECIMAL(8,2) NULL',
        'top_root'=>'TINYINT UNSIGNED NULL',
    ];
    private const BREAKPOINTS = [
        'left_desktop'=>true,'left_tablet'=>true,'left_mobile'=>true,
        'top_desktop'=>true,'top_tablet'=>false,'top_mobile'=>false,
    ];
    private const HEADER = [
        'home'=>[0,'home'], 'office'=>[10,'briefcase',true], 'nav_club'=>[20,'flag'],
        'transfermarket'=>[30,'exchange'], 'formation'=>[40,'group'],
        'leagues'=>[50,'trophy'], 'tickets'=>[55,'tags',true], 'stadium'=>[57,'map-marker',true], 'nav_community'=>[60,'comments'],
        'royal-football-index'=>[58,'signal',true], 'royal-football-database'=>[59,'globe',true], 'awards-center'=>[62,'trophy'],
    ];

    private static function query(DbConnection $db,string $sql) {
        $result=$db->connection->query($sql);
        if ($result===false) throw new RuntimeException($db->connection->error,$db->connection->errno);
        return $result;
    }

    private static function execute(mysqli_stmt $statement): void {
        if (!$statement->execute()) throw new RuntimeException($statement->error,$statement->errno);
    }

    public static function migrate(DbConnection $db): void {
        // Schema changes run only inside a database migration, never during normal page requests.
        if (DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return;
        FrontendNavigationService::ensureSchema($db);
        $columns = array_column(self::query($db,'SHOW COLUMNS FROM frontend_nav_item')->fetch_all(MYSQLI_ASSOC),'Field');
        foreach (array_diff_key(self::PLACEMENT,array_flip($columns)) as $name=>$definition) {
            self::query($db,"ALTER TABLE frontend_nav_item ADD COLUMN `$name` $definition");
        }
        self::query($db,'CREATE TABLE IF NOT EXISTS frontend_nav_state (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            revision INT UNSIGNED NOT NULL DEFAULT 0,
            settings JSON NOT NULL,
            draft JSON NULL,
            previous JSON NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        self::query($db,"INSERT IGNORE INTO frontend_nav_state (id,settings) VALUES (1,'{}')");
    }

    public static function state(DbConnection $db, bool $lock = false): array {
        $fields=$lock?'revision,settings,draft,previous':'revision,settings,draft IS NOT NULL AS has_draft,previous IS NOT NULL AS has_previous';
        $result=self::query($db,'SELECT '.$fields.' FROM frontend_nav_state WHERE id=1'.($lock?' FOR UPDATE':''));
        $state=$result->fetch_assoc();
        if (!$state) throw new RuntimeException('NavigationCenter-Migration fehlt.');
        $state['settings']=self::settings(json_decode($state['settings'],true)?:[]);
        return $state;
    }

    public static function editorState(DbConnection $db): array {
        $state=self::query($db,'SELECT revision,settings,draft,previous IS NOT NULL AS has_previous FROM frontend_nav_state WHERE id=1')->fetch_assoc();
        if (!$state) throw new RuntimeException('NavigationCenter-Migration fehlt.');
        $state['settings']=self::settings(json_decode($state['settings'],true)?:[]);
        $state['draft']=$state['draft']===null?null:json_decode($state['draft'],true,512,JSON_THROW_ON_ERROR);
        return $state;
    }

    public static function settings(array $values): array {
        $result=self::BREAKPOINTS;
        foreach ($result as $key=>$default) {
            if (isset($values[$key])) $result[$key]=(bool)$values[$key];
        }
        return $result;
    }

    public static function catalogue(array $pages, $i18n, array $rows): array {
        $defaults = [];
        $parents = [];
        foreach (FrontendNavigationService::getRecommendedPageGroups() as $parent=>$children) {
            foreach ($children as $index=>$key) $parents[$key]=[$parent,($index+1)*10];
        }
        foreach (FrontendNavigationService::getRecommendedCategories() as $key=>$category) {
            $defaults[$key]=[
                'kind'=>'custom','label'=>$category['label'],'url'=>'#','icon'=>$category['icon'],
                'weight'=>$category['weight'],'active'=>true,
            ];
        }
        $stored=[];
        foreach ($rows as $row) {
            $key=(string)($row['item_type']==='page'?$row['page_id']:$row['custom_key']);
            if ($key==='' || str_starts_with($key,'nav_preset_') || in_array($key,[
                FrontendNavigationService::DETAIL_DEFAULTS_MARKER,FrontendNavigationService::TASK_STRUCTURE_MARKER,
            ],true)) continue;
            if($row['item_type']==='custom'&&isset($pages[$key]))$key='custom_legacy_'.$row['id'];
            $stored[$key]=$row;
        }
        foreach ($pages as $key=>$page) {
            $config=is_array($page)?$page:json_decode($page,true);
            if (!is_array($config)) continue;
            $menu=($config['navitem']??'')==='true';
            if (!$menu && !isset($parents[$key]) && !isset($stored[$key]) && $key!=='match' && !isset(self::HEADER[$key])) continue;
            [$parent,$weight]=$parents[$key]??[$config['parentItem']??'',(float)($config['navweight']??0)];
            $defaults[$key]=[
                'kind'=>'page','label'=>NavigationLabelResolver::getNavLabel($i18n,$key)?:$key,
                'parent'=>$parent,'weight'=>$weight,'active'=>($menu||isset($parents[$key])||isset(self::HEADER[$key]))&&$key!=='match',
                'allowed'=>array_filter(array_map('trim',explode(',',(string)($config['role']??'')))),
                'condition'=>$config['navitemOnlyForConfigEnabled']??'',
            ];
        }
        foreach ($stored as $key=>$row) {
            $defaults[$key]??=['kind'=>$row['item_type'],'label'=>$key,'active'=>false,'available'=>$row['item_type']==='custom'];
        }
        $items=[];
        foreach ($defaults as $key=>$base) {
            $row=$stored[$key]??[];
            if ($key==='today-in-ftg') continue;
            $kind=$row['item_type']??$base['kind'];
            $parent=$row['parent_page_id']??($base['parent']??'');
            if ($key===$parent) $parent='';
            $top=self::HEADER[$key]??null;
            $clubChild=in_array($parent,['nav_club','custom_nav_club'],true);
            $communityChild=$parent==='nav_community';
            $defaultIcon=$base['icon']??($top?'icon-'.$top[1]:'');
            $items[$key]=[
                'id'=>$key,'storageKey'=>$kind==='custom'?($row['custom_key']??$key):$key,'kind'=>$kind,'available'=>$base['available']??true,
                'label'=>trim((string)($row['label_override']??''))?:($key==='today-in-ftg'?'Royal Football Index':$base['label']),
                'icon'=>trim((string)($row['icon_override']??''))?:$defaultIcon,
                'url'=>trim((string)($row['custom_url']??($base['url']??''))),
                'parent'=>$parent,'active'=>$row?!(bool)$row['is_hidden']:(bool)$base['active'],
                'roles'=>array_values(array_intersect(['guest','user','admin'],array_map('trim',explode(',',(string)($row['role_visibility']??''))))),
                'allowed'=>$base['allowed']??[],'condition'=>$base['condition']??'',
                'left'=>isset($row['show_left'])?(bool)$row['show_left']:true,
                'top'=>isset($row['show_top'])?(bool)$row['show_top']:($top!==null||$clubChild||$communityChild),
                'mobile'=>isset($row['show_mobile'])?(bool)$row['show_mobile']:true,
                'topRoot'=>isset($row['top_root'])?(bool)$row['top_root']:($top[2]??false),
                'leftOrder'=>(float)($row['weight_override']??$base['weight']??9999),
                'topOrder'=>(float)($row['top_weight']??$top[0]??$row['weight_override']??$base['weight']??9999),
            ];
        }
        return $items;
    }

    public static function rows(DbConnection $db): array {
        return self::query($db,'SELECT * FROM frontend_nav_item ORDER BY id')->fetch_all(MYSQLI_ASSOC);
    }

    public static function frontend(DbConnection $db, $website, $i18n, array $pages, string $current): array {
        // Read menu and global settings from the same committed database snapshot.
        try {
            $result=self::query($db,'SELECT I.*,S.settings AS center_settings FROM frontend_nav_state S LEFT JOIN frontend_nav_item I ON 1=1 WHERE S.id=1 ORDER BY I.id');
            $snapshot=$result->fetch_all(MYSQLI_ASSOC);
            $settings=self::settings(json_decode($snapshot[0]['center_settings']??'{}',true)?:[]);
            $rows=array_values(array_filter($snapshot,static fn($row)=>$row['id']!==null));
        } catch (Throwable $error) {
            if ((int)$error->getCode()!==1146) throw $error;
            $settings=self::settings([]);
            try {$rows=self::rows($db);} catch (Throwable $legacyError) {
                if ((int)$legacyError->getCode()!==1146) throw $legacyError;
                $rows=[];
            }
        }
        $items=self::catalogue($pages,$i18n,$rows);
        $user=$website->getUser();
        $role=$user->getRole();
        $audience=$role;
        // Only check the admin account when it can add a menu entry to the manager view.
        if ($role==='user' && $user->id && method_exists($user,'isAdmin')) {
            foreach ($items as $item) {
                if (!$item['active'] || in_array('user',$item['roles'],true) || !in_array('admin',$item['roles'],true)) continue;
                try {if ($user->isAdmin()) $audience='admin';} catch (Throwable $error) {error_log('NavigationCenter admin role: '.$error->getMessage());}
                break;
            }
        }
        return self::project($items,$pages,$website,$current,$role,$audience,$settings);
    }

    public static function project(array $items,array $pages,$website,string $current,string $role,string $audience,array $settings): array {
        $routes=[];
        foreach ($pages as $key=>$page) {
            $cfg=is_array($page)?$page:json_decode($page,true);
            $routes[$key]=array_map('trim',explode(',',(string)($cfg['role']??'')));
        }
        $context=rtrim((string)$website->getConfig('context_root'),'/');
        $host=(string)parse_url((string)$website->getConfig('homepage'),PHP_URL_HOST);
        $resolve=static function(array $item) use($website,$role,$audience,$routes,$context,$host,$current): ?array {
            if (!$item['available'] || !$item['active']) return null;
            if ($item['roles'] && !in_array($audience,$item['roles'],true) && !in_array($role,$item['roles'],true)) return null;
            if ($item['kind']==='page'&&!in_array($role,$item['allowed'],true)) return null;
            if ($item['condition']&&!$website->getConfig($item['condition'])) return null;
            $url=$item['url'];
            $target=$item['id'];
            if ($url==='') {
                if ($item['kind']!=='page') $url='#';
                else {
                    if ($item['id']==='transfermarket'&&$website->getConfig('transferroom_enabled')&&isset($routes['transferroom'])) $target='transferroom';
                    $url=$website->getInternalUrl($target);
                }
            }
            if (!self::validUrl($url)) return null;
            $parts=parse_url($url);
            if (!isset($parts['host']) || ($host!==''&&strcasecmp($parts['host'],$host)===0)) {
                parse_str($parts['query']??'',$query);
                $path=$parts['path']??'';
                $route=$query['page']??((in_array($path,['','/','/index.php',$context,$context.'/',$context.'/index.php'],true)&&$url!=='#')?'home':null);
                if ($route!==null && (!is_string($route)||!isset($routes[$route])||!in_array($role,$routes[$route],true))) return null;
                if ($route!==null) $target=$route;
            }
            $item['url']=$url;
            $item['current']=$current===$target||($item['id']==='transfermarket'&&$current==='transfermarket');
            return $item;
        };
        $available=[];
        foreach ($items as $key=>$item) {
            $candidate=$resolve($item);
            if ($candidate!==null) $available[$key]=$candidate;
        }
        $result=['settings'=>$settings];
        foreach (['left','top'] as $surface) {
            $mobileKey='mobile'.ucfirst($surface);
            $wide=$settings[$surface.'_desktop']||$settings[$surface.'_tablet'];
            $small=$settings[$surface.'_mobile'];
            $result[$surface]=$wide?self::tree($items,$available,$surface):[];
            if (!$small) {
                $result[$mobileKey]=[];
                continue;
            }
            $hasMobileFilter=false;
            foreach ($available as $item) {
                if ($item[$surface]&&!$item['mobile']) {$hasMobileFilter=true;break;}
            }
            $result[$mobileKey]=$wide&&!$hasMobileFilter?$result[$surface]:self::tree($items,$available,$surface,true);
        }
        return $result;
    }

    /** Use the nearest visible ancestor instead of promoting a child of a visible category. */
    public static function tree(array $all,array $available,string $surface,bool $mobile=false): array {
        $visible=array_filter($available,static fn($item)=>$item[$surface]&&(!$mobile||$item['mobile']));
        $children=[];
        foreach ($visible as $key=>$item) {
            $parent=$item['parent'];
            if ($surface==='top' && in_array($key,['office','tickets','stadium'],true) && $parent==='nav_club' && $item['topRoot'] && isset($available[$parent])) $parent='';
            $visited=[$key=>true];
            while ($parent!=='') {
                if (isset($visited[$parent])) {$parent='';break;}
                $visited[$parent]=true;
                if (isset($all[$parent])&&!isset($available[$parent])) {$parent=null;break;}
                if (isset($visible[$parent])) break;
                $parent=$all[$parent]['parent']??'';
            }
            if ($parent!==null) $children[$parent][]=$item;
        }
        $order=$surface==='top'?'topOrder':'leftOrder';
        $walk=static function(string $parent) use (&$walk,$children,$order): array {
            $level=$children[$parent]??[];
            usort($level,static fn($a,$b)=>[$a[$order],$a['id']]<=>[$b[$order],$b['id']]);
            $result=[];$seen=[];
            foreach ($level as $item) {
                $nested=$walk($item['id']);
                if ($item['url']==='#'&&!$nested) continue;
                $signature=json_encode([$item['label'],$item['url']]);
                if (!$nested&&isset($seen[$signature])) continue;
                if (!$nested) $seen[$signature]=true;
                $item['children']=$nested;
                $item['activePath']=!empty($item['current'])||in_array(true,array_column($nested,'activePath'),true);
                $result[]=$item;
            }
            return $result;
        };
        return $walk('');
    }

    private static function validUrl(string $url): bool {
        if ($url===''||$url==='#') return true;
        if (preg_match('/[\x00-\x20\\\\]/',$url)||str_starts_with($url,'//')) return false;
        $parts=parse_url($url);
        if ($parts===false) return false;
        if (isset($parts['scheme'])) return in_array(strtolower($parts['scheme']),['https','http'],true)&&!empty($parts['host'])&&!isset($parts['user'])&&!isset($parts['pass']);
        return in_array($url[0],['/','?','#'],true)||preg_match('~^[A-Za-z0-9_.-]+(?:[/?#]|$)~D',$url)===1;
    }

    public static function itemValues(array $item): array {
        return array_intersect_key($item,array_flip(['id','kind','storageKey','label','icon','url','parent','active','roles','left','top','mobile','topRoot','leftOrder','topOrder']));
    }

    public static function validate(array $payload,array $catalogue): array {
        if (!isset($payload['items'],$payload['settings'])||!is_array($payload['items'])||!is_array($payload['settings'])||count($payload['items'])>1000) {
            throw new InvalidArgumentException('Der Entwurf hat ein ungültiges Format.');
        }
        $updates=[];
        foreach ($payload['items'] as $raw) {
            if (!is_array($raw)) throw new InvalidArgumentException('Ungültiger Menüpunkt.');
            $id=$raw['id']??'';
            if (!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$id)||isset($updates[$id])
                ||(!isset($catalogue[$id])&&!preg_match('/^custom_nc_[a-f0-9]{24}$/D',$id))) {
                throw new InvalidArgumentException('Ungültige oder doppelte Menü-ID.');
            }
            $item=['id'=>$id,'kind'=>$catalogue[$id]['kind']??'custom','storageKey'=>$catalogue[$id]['storageKey']??$id];
            foreach (['label'=>255,'icon'=>32,'url'=>255,'parent'=>64] as $field=>$max) {
                if (!is_string($raw[$field]??null)||mb_strlen($raw[$field])>$max) throw new InvalidArgumentException('Ungültige Eingabe bei '.$id.'.');
                $item[$field]=trim($raw[$field]);
            }
            if (($catalogue[$item['url']]['kind']??'')==='page') $item['url']='?page='.rawurlencode($item['url']);
            if ($item['label']===''||!self::validUrl($item['url'])) throw new InvalidArgumentException('Bezeichnung oder URL ungültig bei '.$id.'.');
            foreach (['active','left','top','mobile','topRoot'] as $key) $item[$key]=($raw[$key]??false)===true;
            foreach (['leftOrder','topOrder'] as $key) {
                if (!is_numeric($raw[$key]??null)||!is_finite((float)$raw[$key])||abs((float)$raw[$key])>999999) throw new InvalidArgumentException('Ungültige Reihenfolge bei '.$id.'.');
                $item[$key]=round((float)$raw[$key],2);
            }
            $item['roles']=array_values(array_intersect(['guest','user','admin'],array_filter((array)($raw['roles']??[]),'is_string')));
            $updates[$id]=$item;
        }
        $merged=array_replace($catalogue,$updates);
        foreach ($updates as $id=>$item) {
            if ($item['parent']!==''&&!isset($merged[$item['parent']])&&$item['parent']!==($catalogue[$id]['parent']??null)) throw new InvalidArgumentException('Übergeordneter Menüpunkt fehlt bei '.$id.'.');
            $seen=[$id=>true];
            for ($parent=$item['parent']; $parent!==''; $parent=$merged[$parent]['parent']??'') {
                if (isset($seen[$parent])) throw new InvalidArgumentException('Ein Menüpunkt kann sich nicht selbst untergeordnet sein.');
                $seen[$parent]=true;
            }
        }
        return ['items'=>$updates,'settings'=>self::settings($payload['settings'])];
    }

    /** Serialize editor writes; live readers only see a committed publication. */
    public static function edit(DbConnection $db,string $action,int $revision,array $payload,array $catalogue): void {
        $connection=$db->connection;
        if (!$connection->begin_transaction()) throw new RuntimeException($connection->error,$connection->errno);
        try {
            $state=self::state($db,true);
            if ((int)$state['revision']!==$revision) throw new InvalidArgumentException('Die Navigation wurde inzwischen geändert. Bitte lade den Editor neu.');
            if ($action==='draft') {
                $draft=self::validate($payload,$catalogue);
                self::updateState($db,$state['settings'],$draft,$state['previous']===null?null:json_decode($state['previous'],true));
            } elseif ($action==='publish' || $action==='save_and_publish') {
                if ($action==='publish') {
                    if ($state['draft']===null) throw new InvalidArgumentException('Speichere zuerst einen Entwurf.');
                    $payload=json_decode($state['draft'],true,512,JSON_THROW_ON_ERROR);
                }
                $draft=self::validate($payload,$catalogue);
                $previous=[];$stored=[];
                if ($draft['items']) {
                    foreach (self::rows($db) as $row) {
                        $stored[$row['item_type']][$row['item_type']==='page'?$row['page_id']:$row['custom_key']]=$row;
                    }
                }
                foreach ($draft['items'] as $key=>$item) {
                    $storageKey=$item['storageKey']??$key;
                    $raw=$stored[$item['kind']][$storageKey]??null;
                    if ($raw!==null) $previous[$key]=['raw'=>$raw];
                    elseif (isset($catalogue[$key])) $previous[$key]=['reset'=>$item];
                    else $previous[$key]=['item'=>array_replace($item,['active'=>false])];
                    self::saveItem($db,$item);
                }
                $backup=$draft['items']||$draft['settings']!==$state['settings']
                    ?['settings'=>$state['settings'],'items'=>$previous]
                    :($state['previous']===null?null:json_decode($state['previous'],true,512,JSON_THROW_ON_ERROR));
                self::updateState($db,$draft['settings'],null,$backup);
            } elseif ($action==='restore') {
                if ($state['previous']===null) throw new InvalidArgumentException('Es ist keine vorherige Veröffentlichung verfügbar.');
                $previous=json_decode($state['previous'],true,512,JSON_THROW_ON_ERROR);
                foreach ($previous['items'] as $entry) {
                    if (isset($entry['raw'])) self::restoreRow($db,$entry['raw']);
                    elseif (isset($entry['reset'])) {
                        // Only remove the override created by this publication; the project route stays in the catalogue.
                        $item=$entry['reset'];
                        $column=$item['kind']==='page'?'page_id':'custom_key';
                        $stmt=$connection->prepare('DELETE FROM frontend_nav_item WHERE '.$column.'=? AND item_type=?');
                        $stmt->bind_param('ss',$item['storageKey'],$item['kind']);
                        self::execute($stmt);$stmt->close();
                    } elseif (isset($entry['item'])) self::saveItem($db,$entry['item']);
                    else self::saveItem($db,$entry);
                }
                self::updateState($db,$previous['settings'],null,null);
            } else throw new InvalidArgumentException('Unbekannte Aktion.');
            if (!$connection->commit()) throw new RuntimeException($connection->error,$connection->errno);
        } catch (Throwable $error) {
            $connection->rollback();
            throw $error;
        }
    }

    private static function restoreRow(DbConnection $db,array $row): void {
        $fields=['custom_url','label_override','parent_page_id','weight_override','icon_override','role_visibility','is_hidden',
            'show_left','show_top','show_mobile','top_weight','top_root','updated_at'];
        $values=array_map(static fn($key)=>$row[$key],$fields);
        $values[]=$row['id'];
        $stmt=$db->connection->prepare('UPDATE frontend_nav_item SET '.implode('=?,',$fields).'=? WHERE id=?');
        $stmt->bind_param(str_repeat('s',count($values)),...$values);
        self::execute($stmt);
        $stmt->close();
    }

    private static function updateState(DbConnection $db,array $settings,?array $draft,?array $previous): void {
        $s=json_encode($settings,JSON_THROW_ON_ERROR);
        $d=$draft===null?null:json_encode($draft,JSON_THROW_ON_ERROR);
        $p=$previous===null?null:json_encode($previous,JSON_THROW_ON_ERROR);
        $stmt=$db->connection->prepare('UPDATE frontend_nav_state SET revision=revision+1,settings=?,draft=?,previous=? WHERE id=1');
        $stmt->bind_param('sss',$s,$d,$p);
        self::execute($stmt);
        $stmt->close();
    }

    private static function saveItem(DbConnection $db,array $item): void {
        $page=$item['kind']==='page'?$item['id']:null;
        $custom=$page===null?($item['storageKey']??$item['id']):null;
        $roles=implode(',',$item['roles']);
        $hidden=(int)!$item['active'];
        $left=(int)$item['left'];$top=(int)$item['top'];$mobile=(int)$item['mobile'];$root=(int)$item['topRoot'];
        $now=time();
        $stmt=$db->connection->prepare('INSERT INTO frontend_nav_item
            (item_type,page_id,custom_key,custom_url,label_override,parent_page_id,weight_override,icon_override,role_visibility,is_hidden,
            show_left,show_top,show_mobile,top_weight,top_root,created_at,updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE custom_url=VALUES(custom_url),label_override=VALUES(label_override),parent_page_id=VALUES(parent_page_id),
            weight_override=VALUES(weight_override),icon_override=VALUES(icon_override),role_visibility=VALUES(role_visibility),is_hidden=VALUES(is_hidden),
            show_left=VALUES(show_left),show_top=VALUES(show_top),show_mobile=VALUES(show_mobile),top_weight=VALUES(top_weight),top_root=VALUES(top_root),updated_at=VALUES(updated_at)');
        $stmt->bind_param('ssssssdssiiiidiii',$item['kind'],$page,$custom,$item['url'],$item['label'],$item['parent'],
            $item['leftOrder'],$item['icon'],$roles,$hidden,$left,$top,$mobile,$item['topOrder'],$root,$now,$now);
        self::execute($stmt);
        $stmt->close();
    }
}
