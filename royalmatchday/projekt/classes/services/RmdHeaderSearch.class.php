<?php
require_once __DIR__.'/RmdSpotlightService.class.php';

class RmdHeaderSearch {
    public static function search(WebSoccer $ws, DbConnection $db, string $input, int $pageNumber = 1): array {
        $input = trim(mb_substr($input,0,80));
        if (mb_strlen($input) < 2 || !preg_match('/[\p{L}\p{N}]/u',$input)) return ['items'=>[],'more'=>false];
        $offset = (max(1,min(5,$pageNumber))-1)*5;
        $tokens = array_slice(preg_split('/\s+/u',$input,-1,PREG_SPLIT_NO_EMPTY),0,6);
        $club = (int)$ws->getUser()->getClubId($ws,$db);
        $admin=LeagueVisibilityService::isAdminUser($ws);
        $visibleLeague=LeagueVisibilityService::searchLeagueWhere($ws);
        $visibleClub = $admin?'1=1':"V.status=1 AND COALESCE(V.nationalteam,0)<>1 AND COALESCE(V.is_reserve,0)=0 AND $visibleLeague";
        $clubTables = 'verein V LEFT JOIN liga L ON L.id=V.liga_id';
        $visiblePlayerLeague = $admin ? '1=1' : LeagueVisibilityService::publicPlayerLeagueWhere();
        $defs = [
            'team'=>["V.id,V.name label,CONCAT_WS(' · ',L.land,L.name) meta,V.bild image,L.visibility_mode",$clubTables,$visibleClub,'V.name','team','club'],
            'player'=>["P.id,COALESCE(NULLIF(P.kunstname,''),CONCAT_WS(' ',P.vorname,P.nachname)) label,CONCAT_WS(' · ',NULLIF(P.position_main,''),V.name,IF(P.team_type='reserve' OR V.is_reserve=1,'Reserve',NULL)) meta,P.picture image,L.visibility_mode",
                'spieler P LEFT JOIN verein V ON V.id=P.verein_id LEFT JOIN liga L ON L.id=V.liga_id',
                $admin?'1=1':"P.status=1 AND $visiblePlayerLeague AND COALESCE(NULLIF(P.team_type,''),'first')='first'",
                "CONCAT_WS(' ',P.kunstname,P.vorname,P.nachname)",'player','player'],
            'competition'=>["L.id,L.name label,L.land meta,L.logo image,L.visibility_mode",'liga L',$admin?'1=1':"$visibleLeague AND COALESCE(L.is_reserve,0)=0",'L.name','leagues','league'],
            'cup'=>["C.id,C.name label,'Pokal' meta,C.logo image,C.archived",'cup C',$admin?'1=1':"COALESCE(C.archived,'0')='0'",'C.name','nationalcup','cup'],
            'manager'=>["U.id,U.nick label,COALESCE((SELECT MIN(V.name) FROM $clubTables WHERE V.user_id=U.id AND $visibleClub),'') meta,U.picture image",
                'user U',"U.status=1",'U.nick','user','users'],
            'stadium'=>["V.id,S.name label,V.name meta,S.picture image",$clubTables.' JOIN stadion S ON S.id=V.stadion_id',$visibleClub,'S.name','team','stadium']
        ];
        if ($admin) {
            $defs['youth']=["Y.id,TRIM(CONCAT_WS(' ',Y.firstname,Y.lastname)) label,
                CONCAT_WS(' · ','Jugend',Y.position,V.name) meta,'' image,L.visibility_mode",
                'youthplayer Y LEFT JOIN verein V ON V.id=Y.team_id LEFT JOIN liga L ON L.id=V.liga_id',
                '1=1',"CONCAT_WS(' ',Y.firstname,Y.lastname)",'youth-playerdetails','player'];
        }
        if ($club) {
            $defs['staff'] = ["M.id,M.name label,M.position meta,'' image,M.position,M.nationality,M.age,M.staff_profile",'staff_member M',"M.team_id=$club AND M.status='active'",'M.name','mitarbeiter','staff'];
        }
        $out = [];
        $errors = 0;
        $more = false;
        foreach ($defs as $type=>[$select,$tables,$where,$search,$page,$folder]) {
            try {
                $rows = self::rows($db,$select,$tables,$where,$search,$tokens,$input,$offset);
            } catch (Throwable $error) {
                $errors++;
                error_log('RMD Suche '.$type.': '.$error->getMessage());
                continue;
            }
            if (count($rows)>5) $more = true;
            foreach (array_slice($rows,0,5) as $row) {
                $id = (int)$row['id'];
                $query = $type === 'staff' ? 'staff_tab=roster&staff='.$id.'#staff-'.$id : 'id='.$id;
                if ($type === 'cup') $query = 'cup='.rawurlencode($row['label']);
                if ($type === 'stadium') $query .= '#club-stadium';
                $image = self::image($ws,(string)$row['image'],$folder);
                if ($type==='staff') {
                    $profile = StaffCenterProfiles::profile($row);
                    $portrait = 'img/staff-center/person-'.(int)($profile['portrait']??0).'.webp';
                    if (is_file(BASE_FOLDER.'/'.$portrait)) $image = rtrim($ws->getConfig('context_root'),'/').'/'.$portrait;
                    $row['meta'] = StaffsDataService::getPositionLabelDe($row['position']);
                }
                $out[] = [
                    'type'=>match($type){'cup'=>'competition','youth'=>'player',default=>$type}, 'label'=>$row['label'], 'meta'=>$row['meta'],
                    'status'=>$admin && (isset($row['visibility_mode']) || in_array($type,['team','player','youth','competition','cup'],true))
                        ?(!empty($row['archived'])?'Archiviert':LeagueVisibilityService::searchStatus($row['visibility_mode']??null,$type)):'',
                    'image'=>$image,
                    'url'=>$ws->getInternalUrl($page,$query)
                ];
            }
        }
        if ($errors === count($defs)) throw new RuntimeException('Die Spielsuche ist nicht verfügbar.');

        $pages = [
            'home'=>'Startseite', 'office'=>'Managerbüro', 'community'=>'Community', 'media-center'=>'Medienzentrum Nachrichten News',
            'myschedule'=>'Spielplan Kalender', 'formation'=>'Aufstellung Taktik', 'finances'=>'Finanzen Budget',
            'transfermarket'=>'Transfermarkt', 'club-relations'=>'Vereinsbeziehungen Fankultur Fanclubs',
            'mitarbeiter'=>'Mitarbeiter Personal', 'training'=>'Training', 'stadium'=>'Stadion', 'youth-academy'=>'Jugendakademie',
            'notifications-center'=>'Nachrichtenzentrale', 'game-guide'=>'Spielanleitung Hilfe'
        ];
        global $page;
        if (!$offset) foreach ($pages as $id=>$label) {
            if (!isset($page[$id]) || (!$club && in_array($id,['formation','finances','club-relations','mitarbeiter','training','stadium','youth-academy'],true))) continue;
            $folded = self::fold($label);
            foreach ($tokens as $token) if (strpos($folded,self::fold($token))===false) continue 2;
            $out[] = ['type'=>'page','label'=>$label,'meta'=>'Spielbereich','image'=>'','url'=>$ws->getInternalUrl($id)];
        }
        if (!$offset) {
            foreach (LeagueVisibilityService::INTERNATIONAL_SEARCH_ROUTES as [$route,$config,$fallback,$alias]) {
                if (!isset($page[$route])) continue;
                $label=(string)(getConfig($config,$fallback)?:$fallback);
                $search=self::fold($label.' '.$fallback.' '.$alias);
                foreach ($tokens as $token) if (!str_contains($search,self::fold($token))) continue 2;
                $out[]=['type'=>'competition','label'=>$label,'meta'=>'Internationaler Wettbewerb','image'=>'',
                    'url'=>$ws->getInternalUrl($route)];
            }
        }
        if ($admin && $db->queryRows("SHOW TABLES LIKE 'international_competition_archive'")) {
            $archives=self::rows($db,"A.id,A.competition_name label,A.season_name meta,A.competition_code,A.season_id",
                'international_competition_archive A','1=1',"CONCAT_WS(' ',A.competition_name,A.season_name)",$tokens,$input,$offset);
            if (count($archives)>5) $more=true;
            foreach (array_slice($archives,0,5) as $archive) {
                $route=LeagueVisibilityService::INTERNATIONAL_SEARCH_ROUTES[$archive['competition_code']][0]??null;
                if (!$route || !isset($page[$route])) continue;
                $out[]=['type'=>'competition','label'=>$archive['label'],'meta'=>$archive['meta'],'status'=>'Archiviert',
                    'image'=>'','url'=>$ws->getInternalUrl($route,'tab=archive&archive_season='.(int)$archive['season_id'])];
            }
        }
        return ['items'=>$out,'more'=>$more && $offset<20];
    }

    private static function rows(DbConnection $db,string $select,string $from,string $where,string $column,array $tokens,string $input,int $offset): array {
        $column = "CONVERT($column USING utf8mb4)";
        $alternate = "REPLACE(REPLACE(REPLACE(REPLACE(LOWER($column) COLLATE utf8mb4_bin,'ä','ae'),'ö','oe'),'ü','ue'),'ß','ss')";
        $args = [];
        foreach ($tokens as $token) {
            $where .= " AND ($column COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!' OR $alternate COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!')";
            $args[] = '%'.self::escapeLike($token).'%';
            $args[] = '%'.self::escapeLike(self::fold($token)).'%';
        }
        $args[] = $input;
        $args[] = self::escapeLike($input).'%';
        return RmdSpotlightService::query($db,"SELECT $select FROM $from WHERE $where
            ORDER BY (CONVERT(label USING utf8mb4) COLLATE utf8mb4_unicode_ci=?) DESC,
            (CONVERT(label USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!') DESC,label,id LIMIT 6 OFFSET $offset",$args);
    }

    private static function escapeLike(string $s): string {
        return strtr($s,['!'=>'!!','%'=>'!%','_'=>'!_']);
    }

    private static function fold(string $s): string {
        return strtr(mb_strtolower($s),['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
    }

    private static function image(WebSoccer $ws,string $name,string $folder): string {
        $name = trim($name);
        if (!$name || !preg_match('/^[\pL\pN_. -]+\.(png|jpe?g|webp|gif|avif)$/iuD',$name)) return '';
        return rtrim($ws->getConfig('context_root'),'/').'/uploads/'.$folder.'/'.rawurlencode($name);
    }
}
