<?php

final class FMInsideClubWorkflow {
    private const MAX_HTML=6291456;
    private static function fetch(array $source): string {
        if (!getConfig('player_data_engine_allow_live_fetch',false)) {
            throw new DomainException('Der FMInside-Live-Abruf ist deaktiviert. Bitte freigegebenen Seitenquelltext einfügen oder hochladen.');
        }
        $address=null;
        foreach (gethostbynamel('fminside.net')?:[] as $candidate) {
            $global=defined('FILTER_FLAG_GLOBAL_RANGE')?FILTER_FLAG_GLOBAL_RANGE:FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE;
            if (filter_var($candidate,FILTER_VALIDATE_IP,$global|FILTER_FLAG_IPV4)) {
                $address=$candidate;
                break;
            }
        }
        if (!$address || !function_exists('curl_init')) throw new DomainException('FMInside ist nicht erreichbar. Bitte Seitenquelltext verwenden.',503);
        $html='';
        $request=curl_init($source['url']);
        try {
            curl_setopt_array($request,[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_PROXY=>'',CURLOPT_RESOLVE=>['fminside.net:443:'.$address],CURLOPT_CONNECTTIMEOUT=>3,
                CURLOPT_TIMEOUT=>6,CURLOPT_USERAGENT=>'Royal Matchday source importer',
                CURLOPT_WRITEFUNCTION=>static function($request,string $chunk)use(&$html):int {
                    if (strlen($html)+strlen($chunk)>self::MAX_HTML) return 0;
                    $html.=$chunk;
                    return strlen($chunk);
                }]);
            $ok=curl_exec($request);
            $status=(int)curl_getinfo($request,CURLINFO_RESPONSE_CODE);
            if (!$ok || $status!==200 || $html==='') {
                $pause=!$ok && $status===0?503:(in_array($status,[403,429,503],true)?$status:0);
                $reason=match ($status) {
                    403=>'FMInside verweigert dem Server den Profilabruf (HTTP 403). Der Sammelabruf wurde angehalten.',
                    429=>'FMInside begrenzt die Anfragen (HTTP 429). Bitte später fortsetzen.',
                    503=>'FMInside ist vorübergehend nicht verfügbar (HTTP 503). Bitte später fortsetzen.',
                    0=>'Der Server konnte keine Verbindung zu FMInside herstellen (cURL '.curl_errno($request).').',
                    200=>'Die Antwort von FMInside konnte nicht vollständig gelesen werden.',
                    default=>'FMInside lieferte HTTP '.$status.' für das Profil.',
                };
                throw new DomainException($reason.' Betroffene Quelle '.$source['url'],$pause);
            }
            return $html;
        } finally {
            curl_close($request);
        }
    }

    private static function text($value): string {
        return is_string($value)?trim($value):'';
    }

    private static function validateSource(?array $chosen,array $actual): void {
        if ($chosen && ($chosen['id']!==$actual['id'] || $chosen['edition']!==$actual['edition'])) {
            throw new DomainException('FMInside-Link und Seitenquelltext gehören zu verschiedenen Profilen oder FM-Datenbanken.');
        }
    }

    private static function mergeProfile(array $profile,array $roster): array {
        foreach (['edition','strength','potential_min','potential_max'] as $field) {
            if (isset($roster[$field],$profile[$field]) && $roster[$field]!==$profile[$field]) {
                throw new DomainException('Spielerprofil und Kaderwerte unterscheiden sich für '.$profile['name'].'. Bitte dieselbe Version verwenden.');
            }
        }
        if (!empty($roster['birthday']) && !empty($profile['birthday']) && $roster['birthday']!==$profile['birthday']) {
            throw new DomainException('Abweichende Geburtsdaten in den FMInside-Quellen für '.$profile['name'].'. Bitte Profile prüfen.');
        }
        foreach ($roster as $key=>$value) $profile[$key]=$profile[$key]??$value;
        $profile['aliases']=array_values(array_unique(array_merge($profile['aliases'],$roster['aliases']??[])));
        return $profile;
    }

    private static function archiveProfiles(array $upload): Generator {
        $error=$upload['error']??UPLOAD_ERR_NO_FILE;
        if ($error===UPLOAD_ERR_NO_FILE) return;
        $path=$upload['tmp_name']??'';
        if ($error!==UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path) || !class_exists('ZipArchive')) {
            throw new DomainException('Das Profil-ZIP konnte nicht gelesen werden. Bitte Uploadlimit und PHP-Zip-Erweiterung prüfen.');
        }
        $zip=new ZipArchive();
        if ($zip->open($path,ZipArchive::RDONLY)!==true) throw new DomainException('Bitte ein gültiges ZIP mit FMInside-Spielerprofilen hochladen.');
        try {
            $entries=[];$total=0;
            if ($zip->numFiles>2000) throw new DomainException('Das Profil-ZIP enthält zu viele Einträge.');
            for ($i=0;$i<$zip->numFiles;$i++) {
                $stat=$zip->statIndex($i);
                if (!$stat || !preg_match('/\.(?:html?|txt)$/iD',$stat['name']) ||
                    str_starts_with($stat['name'],'__MACOSX/') || str_starts_with(basename($stat['name']),'._')) continue;
                $total+=$stat['size'];
                if ($stat['size']>self::MAX_HTML || $total>268435456 || count($entries)>=500) {
                    throw new DomainException('Das ZIP darf bis zu 500 Profilseiten mit je 6 MB und insgesamt 256 MB enthalten.');
                }
                $entries[]=$i;
            }
            if (!$entries) throw new DomainException('Im ZIP wurden keine HTML- oder TXT-Profildateien gefunden.');
            foreach ($entries as $i) {
                $html=$zip->getFromIndex($i,self::MAX_HTML+1);
                if ($html===false) throw new DomainException('Eine Profilseite im ZIP konnte nicht entpackt werden.');
                yield $html;
            }
        } finally {
            $zip->close();
        }
    }

    private static function prepareProfiles(DbConnection $db,array &$input,bool $allowFetch=true,int $club=0): void {
        $ids=[];
        foreach ($input['players'] as $id=>$player) {
            if (!empty($player['link_only'])) continue;
            $cached=PlayerDataEngineService::ready($db)?PlayerDataEngineService::latest($db,(string)$id,$player['edition']??null):null;
            if ($cached) {
                try {
                    unset($cached['snapshot_at']);
                    $player=$input['players'][$id]=self::mergeProfile($cached,$player);
                } catch (DomainException $error) {
                    // The current roster and the stored profile represent different source revisions.
                }
            }
            $shortName=!preg_match('/\S+\s+\S+/u',$player['name']??'');
            if ((empty($player['birthday']) || ($shortName && empty($player['full_name'])))
                && !PlayerDataEngineService::transfermarktLink($db,(string)$id)) $ids[]=$id;
        }
        if ($ids && $allowFetch && getConfig('player_data_engine_allow_live_fetch',false)) {
            if ($club) {
                $targets=self::existingTargets($db,$club);
                $priorities=[];
                foreach ($ids as $id) {
                    $player=$input['players'][$id];
                    $priorities[$id]=0;
                    foreach ($targets as $target) {
                        if (ExternalPlayerIdentityService::sameName($player['name'],$target['name'])
                            || ExternalPlayerIdentityService::isNameVariant($player['name'],$target['name'])) {
                            $priorities[$id]=1;
                            break;
                        }
                    }
                }
                usort($ids,static fn($a,$b)=>$priorities[$b]<=>$priorities[$a]);
            }
            $input['profile_queue']=['ids'=>$ids,'cursor'=>0,'pause'=>'','failed'=>[]];
            self::continueProfiles($input);
        }
    }

    public static function profilesPending(array $input): bool {
        $queue=$input['profile_queue']??null;
        return $queue && $queue['cursor']<count($queue['ids']);
    }

    public static function continueProfiles(array &$input): void {
        if (!self::profilesPending($input)) return;
        $queue=&$input['profile_queue'];
        $stop=min($queue['cursor']+3,count($queue['ids']));
        for (;$queue['cursor']<$stop;$queue['cursor']++) {
            $id=$queue['ids'][$queue['cursor']];
            try {
                $player=$input['players'][$id];
                $source=FMInsideSourceParser::source($player['url'],'players');
                $profile=FMInsideSourceParser::profile(self::fetch($source));
                self::validateSource($source,$profile);
                $input['players'][$id]=self::mergeProfile($profile,$player);
            } catch (DomainException $error) {
                $queue['failed'][$id]=$error->getMessage();
                if (in_array($error->getCode(),[403,429,503],true)) {
                    $input['warnings'][]=$error->getMessage().' Die Vorschau verwendet vorhandene Quelldaten. Fehlende Profile können als HTML ergänzt werden.';
                    $queue['cursor']=count($queue['ids']);
                    return;
                }
            }
            if ($queue['cursor']+1<$stop) usleep(300000);
        }
    }

    public static function input(array $post,array $files=[],?DbConnection $db=null,int $club=0,bool $archiveOnly=false): array {
        $inputs=is_array($post['fm']??null)?$post['fm']:[];
        $sources=[];$players=[];$facilities=[];$warnings=[];$htmlArchive=[];
        $archived=$db?FMInsideClubArchive::metadata($db,$club):[];
        $uploaded=$files['fm_profiles']??[];
        $errors=$uploaded['error']??[];
        if (!is_array($errors)) throw new DomainException('Ungültiger Profil-Upload.');
        if (count($errors)>12) throw new DomainException('Bitte höchstens zwölf Spielerdateien pro Vorschau hochladen.');
        $profileFiles=[];
        foreach ($errors as $i=>$error) {
            if ($error===UPLOAD_ERR_NO_FILE) continue;
            $file=$uploaded['tmp_name'][$i]??'';
            if ($error!==UPLOAD_ERR_OK || (int)($uploaded['size'][$i]??0)>self::MAX_HTML || !is_uploaded_file($file)) {
                throw new DomainException('Ein FMInside-Spielerquelltext konnte nicht hochgeladen werden.');
            }
            $profileFiles[]=(string)file_get_contents($file);
        }
        $fields=['players'=>[], 'sources'=>[], 'facilities'=>[], 'warnings'=>[]];
        $profileUrl=self::text($post['fm_player_url']??null);
        $profileHtml=self::text($post['fm_player_html']??null);
        $archive=$files['fm_profile_zip']??[];
        $profileFetch=($post['fm_fetch_missing']??null)==='1';
        $external=$profileFetch || $profileUrl!=='' || $profileHtml!=='' || (bool)$profileFiles || ($archive['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE;
        $hasInput=$external;
        foreach (PlayerDataEngineService::SQUADS as $squad=>$_) {
            if (isset($post['fm_squads_present']) && ($post['fm_squad'][$squad]??null)!=='1') continue;
            $url=self::text($inputs[$squad]['url']??null);
            $html=self::text($inputs[$squad]['html']??null);
            $external=$external || $html!=='' || ($url!=='' && $url!==($archived[$squad]['source_url']??null));
            $hasInput=$hasInput || $url!=='' || $html!=='' || isset($archived[$squad]);
        }
        if (!$hasInput) return $fields;
        if ($external && ($post['fm_authorized']??null)!=='1') throw new DomainException('Bitte die Nutzungsfreigabe für die FMInside-Quellen bestätigen.');

        foreach (PlayerDataEngineService::SQUADS as $squad=>$label) {
            if (isset($post['fm_squads_present']) && ($post['fm_squad'][$squad]??null)!=='1') continue;
            $url=self::text($inputs[$squad]['url']??null);
            $html=self::text($inputs[$squad]['html']??null);
            if ($url==='' && $html==='' && !isset($archived[$squad])) continue;
            $chosen=$url===''?null:FMInsideSourceParser::source($url,'clubs');
            $parsed=null;
            $stored=null;
            if ($html==='' && isset($archived[$squad]) && (!$chosen || $chosen['url']===$archived[$squad]['source_url'])) {
                $stored=FMInsideClubArchive::load($db,$club,$squad);
                $html=$stored['html']??'';
            }
            if ($html==='' && $chosen) {
                try { $html=self::fetch($chosen); }
                catch (DomainException $error) {
                    if (isset($archived[$squad])) {
                        $stored=FMInsideClubArchive::load($db,$club,$squad);
                        $html=$stored['html'];
                        $chosen=null;
                        $warnings[]=$label.' · '.$error->getMessage().' Die Vorschau verwendet die gültige Archivquelle.';
                    } else {
                        $cached=$db?PlayerDataEngineService::cachedRoster($db,$chosen['url']):[];
                        $parsed=['source'=>$chosen,'players'=>$cached,'facilities'=>[]];
                        $warnings[]=$label.' · '.$error->getMessage().($cached?' Gespeicherte Quellenwerte werden verwendet.':' Der Link kann vorgemerkt werden.');
                    }
                }
            }
            $parsed??=FMInsideSourceParser::club($html);
            self::validateSource($chosen,$parsed['source']);
            if ($html!=='' && $db && FMInsideClubArchive::ready($db)) {
                $htmlArchive[$squad]=$stored?['digest'=>$stored['digest']]:
                    FMInsideClubArchive::stage($html,$parsed)+['prior_digest'=>$archived[$squad]['digest']??null];
            }
            $categories=array_count_values(array_column($parsed['players'],'source_squad'));
            $sources[$squad]=$parsed['source']+['count'=>count($parsed['players']),'categories'=>$categories,
                'duplicates'=>$parsed['duplicates']??0,'excluded'=>$parsed['excluded']??0];
            $facilities[$squad]=$parsed['facilities'];
            foreach ($parsed['players'] as $entry) {
                $id=$entry['id'];
                if (isset($players[$id])) {
                    foreach (['edition','strength','potential_min','potential_max'] as $field) {
                        if ($players[$id][$field]!==$entry[$field]) throw new DomainException('Widersprüchliche Kaderwerte für '.$entry['name'].'. Bitte Quellen getrennt prüfen.');
                    }
                    $players[$id]['squads'][]=$squad;
                    $players[$id]['source_clubs'][]=$parsed['source']['url'];
                } else {
                    $players[$id]=$entry+['squads'=>[$squad],'source_club'=>$parsed['source']['url'],'source_clubs'=>[]];
                    $players[$id]['source_clubs'][]=$parsed['source']['url'];
                }
            }
        }
        if ($profileHtml!=='' || $profileUrl!=='') {
            $chosen=$profileUrl===''?null:FMInsideSourceParser::source($profileUrl,'players');
            if ($profileHtml==='') {
                $id=$chosen['id'];
                if (isset($players[$id])) self::validateSource($chosen,$players[$id]);
                else $players[$id]=($db?PlayerDataEngineService::latest($db,$id):null)??$chosen+
                    ['name'=>'FMInside #'.$id,'aliases'=>[],'birthday'=>null,'strength'=>null,
                        'potential_min'=>null,'potential_max'=>null,'attributes'=>[],'link_only'=>true];
                $warnings[]='Spielerlink als Referenz erfasst. Originalattribute können mit freigegebenem Quelltext ergänzt werden.';
            }
            if ($profileHtml!=='') {
                $profile=FMInsideSourceParser::profile($profileHtml);
                self::validateSource($chosen,$profile);
                $profileFiles[]=$profileHtml;
            }
        }
        $profiles=(static function()use($profileFiles,$archive):Generator {
            yield from $profileFiles;
            yield from self::archiveProfiles($archive);
        })();
        foreach ($profiles as $html) {
            $profile=FMInsideSourceParser::profile($html);
            $id=$profile['id'];
            $players[$id]=self::mergeProfile($profile,$players[$id]??[]);
        }
        if (count($players)>500) throw new DomainException('Bitte höchstens 500 Spieler je Lauf verarbeiten.');
        $input=compact('sources','players','facilities','warnings','htmlArchive');
        if ($db && !$archiveOnly) self::prepareProfiles($db,$input,$club>0?$external:$profileFetch,$club);
        return $input;
    }

    public static function settings(array $post,bool $new): array {
        $mode=$new?'new':(($post['fm_apply_mode']??null)==='rating'?'rating':'reference');
        return ['mode'=>$mode,'strength'=>true,'potential'=>true,'attributes'=>$new,
            'reset_initial'=>$mode==='rating' && ($post['rating_reset_initial']??null)==='1',
            'allow_book_value'=>$mode==='rating' && ($post['rating_allow_book_value']??null)==='1',
            'rating_squad'=>in_array($post['fm_rating_squad']??null,['first','reserve','youth'],true)?$post['fm_rating_squad']:'first',
            'links'=>true,'bind'=>true,'pool'=>true,'facilities'=>false];
    }

    public static function transfermarktTargets(DbConnection $db,array $family): array {
        $targets=[];
        $day=RmdTestSeasonCenter::seasonTimestamp($db);
        foreach ($family['teams'] as $sourceClub=>$team) {
            if ($team['type']!=='first' && ($team['type']!=='youth' || empty($team['youth_source']))) continue;
            foreach ($team['context']['squad']??[] as $row) {
                $tm=(int)($row['tm_player_id']??0);
                if (!$tm) continue;
                $name=(string)($row['full_name']??'');
                $birth=TransfermarktImportService::normalizeImportedBirthday((string)($row['birthday']??''));
                if (!$birth || ($team['type']==='youth' && empty($team['youth_source']))) continue;
                $type=$team['type'];
                if ($type==='youth' && YouthPlayersDataService::eligibleYouthAge($birth,$day)===null) continue;

                $identity=ExternalPlayerIdentityService::identifyTransfermarkt($db,$tm,$name,$birth);
                if ($identity['status']==='conflict') continue;
                if ($identity['player']) {
                    $target=$identity['player'];
                    $target['prior_tm']=$target['tm'];
                    $target['tm']=$tm;
                    $target['row']+=['club_name'=>$team['name']];
                    $target['birth']=$target['row']['geburtstag']??'';
                } else {
                    $sourceSeason=(int)($team['context']['parsed']['season_id']??0);
                    $realClub=$team['type']==='first' && (!$sourceSeason || $sourceSeason===CompetitionStrengthService::RATING_SEASON)
                        ?(int)($team['context']['parsed']['club_id']??0):0;
                    $target=['scope'=>$type==='youth'?'youthplayer':'player','id'=>0,'tm'=>$tm,
                        'name'=>$name,'birth'=>$birth,'row'=>['club_name'=>$team['name'],
                            'position_main'=>$row['position_main_code']??'','nation'=>$row['nation']??'','geburtstag'=>$birth,
                            'position'=>$row['position_group']??'',
                            'position_second'=>$row['position_second_code']??null,'position_third'=>$row['position_third_code']??null,
                            'groesse'=>$row['groesse']??null,'starker_fuss'=>$row['starker_fuss']??null,'age'=>$row['age']??null,
                            'generation_team'=>$type,'transfermarkt_player_id'=>$tm,
                            GamePlayerDevelopmentService::STATE=>json_encode(
                                PlayerInitialRatingService::transfermarktEvidence([],$row,$realClub,gmdate('Y-m-d')),JSON_THROW_ON_ERROR),
                            'picture'=>null]];
                }
                $target['tm_birth']=$birth;
                $target['tm_nations']=$row['nations']??[$row['nation']??''];
                $target['tm_age']=$row['age']??null;
                $target['tm_squad']=$type;
                $target['tm_positions']=array_values(array_filter([
                    $row['position_main_code']??null,$row['position_second_code']??null,$row['position_third_code']??null,
                ]));
                $target['tm_source_club']=(int)$sourceClub;
                $targets['tm:'.$tm]??=$target;
            }
        }
        return $targets;
    }

    public static function existingTargets(DbConnection $db,int $club): array {
        if (!RmdSpotlightService::query($db,"SELECT id FROM verein WHERE id=? AND COALESCE(parent_club_id,0)=0
            AND COALESCE(is_reserve,0)=0 AND COALESCE(nationalteam,0)=0",[$club])) {
            throw new DomainException('Bitte einen vorhandenen RMD-Hauptverein auswählen.');
        }
        $targets=[];
        $identities=[];
        if (RmdSpotlightService::query($db,"SHOW COLUMNS FROM external_import_mapping LIKE 'payload_json'")) {
            foreach (RmdSpotlightService::query($db,"SELECT M.external_id,M.internal_type,M.internal_id,M.payload_json
                FROM external_import_mapping M LEFT JOIN spieler P ON M.internal_type='player' AND P.id=M.internal_id
                LEFT JOIN youthplayer Y ON M.internal_type='youthplayer' AND Y.id=M.internal_id
                JOIN verein V ON V.id=COALESCE(P.verein_id,Y.team_id)
                WHERE (V.id=? OR V.parent_club_id=?) AND M.source='transfermarkt'
                AND M.entity_type='player' AND M.payload_json IS NOT NULL AND M.confidence>=90",[$club,$club]) as $mapping) {
                $identities[$mapping['internal_type'].':'.$mapping['internal_id']][]=$mapping;
            }
        }
        foreach (['player'=>['spieler','verein_id','vorname','nachname'],'youthplayer'=>['youthplayer','team_id','firstname','lastname']] as $scope=>[$table,$column,$first,$last]) {
            $status=$scope==='player'?"AND P.status='1'":'';
            foreach (RmdSpotlightService::query($db,"SELECT P.*,V.name AS club_name FROM $table P JOIN verein V ON V.id=P.$column
                WHERE (V.id=? OR V.parent_club_id=?) $status",[$club,$club]) as $row) {
                $id=(int)$row['id'];
                $tm=(int)($row['transfermarkt_player_id']??0);
                if (!$tm) {
                    $links=RmdSpotlightService::query($db,"SELECT external_id FROM external_import_mapping
                        WHERE source='transfermarkt' AND entity_type='player' AND internal_type=? AND internal_id=?",[$scope,$id]);
                    if (count($links)===1) $tm=(int)$links[0]['external_id'];
                }
                $targetKey=$scope.':'.$id;
                $evidence=[];
                foreach ($identities[$targetKey]??[] as $mapping) {
                    if ((int)$mapping['external_id']!==$tm) continue;
                    $profile=json_decode($mapping['payload_json'],true);
                    if ((int)($profile['tm_player_id']??0)===$tm) $evidence=$profile;
                }
                $targets[$targetKey]=['scope'=>$scope,'id'=>$id,'tm'=>$tm,'identity_evidence'=>$evidence,
                    'name'=>trim($row[$first].' '.$row[$last]),
                    'birth'=>$row['geburtstag']??'','row'=>$row];
            }
        }
        return $targets;
    }

    public static function ratingMatches(DbConnection $db,int $club,array &$matches,bool $allowBookValue=false,string $squadType='first',bool $reset=false): array {
        if (!PlayerRatingService::decimalStorageReady($db)) throw new DomainException('Bitte die Migration für Dezimalstärken ausführen.');
        $reference=$squadType==='first'?CompetitionStrengthService::realCompetitionForClub($db,$club):null;
        $sample=!empty($reference['active'])?CompetitionStrengthService::ratingSample($db,$reference['competition_key']):[];
        $targets=self::existingTargets($db,$club);
        $profis=$squadType==='first'?array_column(CompetitionStrengthService::professionalSquad($db,$club),null,'id'):[];
        $squad=array_filter($targets,static function($target)use($club,$squadType,$profis) {
            if ($target['scope']==='youthplayer') return $squadType==='youth';
            if ($squadType==='first') return isset($profis[$target['id']]);
            return $squadType==='reserve' && (int)$target['row']['verein_id']!==$club;
        });
        $considered=array_fill_keys(array_filter(array_column($matches,'key')),true);
        foreach ($matches as $match) {
            if ($match['target']) $considered[$match['target']['scope'].':'.$match['target']['id']]=true;
        }
        foreach ($squad as $key=>$target) {
            if (isset($considered[$key])) continue;
            $source=PlayerInitialRatingService::fmSource($db,array_replace($target['row'],['transfermarkt_player_id'=>$target['tm']]));
            if ($source && !isset($matches[$source['id']])) {
                $matches[$source['id']]=['source'=>$source+['name'=>$target['name']],'status'=>'matched','confirmed_link'=>true,
                    'stored_only'=>true,'candidates'=>[],'after'=>[],'target'=>$target];
            }
        }
        $covered=[];
        foreach ($matches as $match) {
            if ($match['target']) $covered[$match['target']['scope'].':'.$match['target']['id']]=true;
        }
        foreach ($matches as &$match) {
            $target=$match['target'];
            if (!$target) continue;
            $row=$squad[$target['scope'].':'.$target['id']]['row']??null;
            if (!$row) {
                $match['rating_reason']='Spieler gehört nicht zum gewählten Kaderbereich.';
                continue;
            }
            $incoming=empty($match['stored_only'])?$match['source']:null;
            [$item,$reason]=PlayerDataEngineService::ratingItem($db,$row,$reference??[],$sample,false,$incoming,$squadType,$allowBookValue,$reset);
            $match['rating_reason']=$reason;
            if ($item) {
                $match['rating_item']=$item;
                $match['after']=$item['after'];
            }
        }
        unset($match);
        return array_values(array_map(static fn($target)=>$target['name'],array_diff_key($squad,$covered)));
    }

    private static function compatiblePositions(string $source,array $positions): bool {
        $families=[
            'T'=>['GK'],'IV'=>['D','DC'],'AV'=>['DL','DR','WBL','WBR','WB'],
            'DM'=>['DM','DMC'],'ZM'=>['M','MC'],'OM'=>['AM','AMC'],
            'FL'=>['ML','MR','AML','AMR','AMRL'],'MS'=>['ST','STC','CF'],
        ];
        $roles=preg_split('/[^A-Z]+/',strtoupper($source),-1,PREG_SPLIT_NO_EMPTY);
        foreach ($positions as $position) {
            if (array_intersect($roles,$families[PlayerRatingService::group($position)]??[])) return true;
        }
        return false;
    }

    public static function matches(DbConnection $db,array $players,array $targets,array $settings): array {
        $matches=[];$usage=[];$boundTargets=[];
        $tmIds=array_values(array_unique(array_filter(array_map('intval',array_column($targets,'tm')))));
        $legacyIds=array_count_values(array_filter(array_map(static fn($target)=>(string)($target['row']['fminside_player_id']??''),$targets)));
        if ($tmIds && PlayerDataEngineService::ready($db)) {
            $params=implode(',',array_fill(0,count($tmIds),'?'));
            $boundTargets=array_column(RmdSpotlightService::query($db,"SELECT tm_id,fm_id FROM rmd_fm_identity WHERE tm_id IN ($params)",$tmIds),'fm_id','tm_id');
        }
        foreach ($players as $source) {
            $id=$source['id'];
            $bound=PlayerDataEngineService::transfermarktLink($db,$id);
            $qualified=[];$review=[];$conflicting=[];$linked=[];
            $sourceBirth=FMInsideSourceParser::birthday((string)($source['birthday']??''));
            $sourceNation=ExternalPlayerIdentityService::nationKey((string)($source['nation']??''));
            foreach ($targets as $key=>$target) {
                $birth=FMInsideSourceParser::birthday((string)($target['birth']??''));
                $profile=$target['identity_evidence']??[];
                $profileBirth=FMInsideSourceParser::birthday((string)($profile['birthday']??''));
                $state=json_decode((string)($target['row'][GamePlayerDevelopmentService::STATE]??''),true);
                $verifiedBirth=($state['initial_rating_birth_verified']??true)?$birth:null;
                $evidenceBirth=$target['tm_birth']??$verifiedBirth??$profileBirth;
                $known=$bound && $bound===$target['tm'];
                if ($bound && !$known) continue;
                $fullName=(string)($target['row']['identity_full_name']??$target['name']);
                $names=array_filter([$fullName,$target['name'],$target['row']['kunstname']??'',$profile['full_name']??'',$profile['name']??'']);
                $nameScore=0;
                $similar=false;
                $sharedName=false;
                foreach ($source['aliases'] as $alias) {
                    foreach ($names as $name) {
                        $matchScore=ExternalPlayerIdentityService::nameMatch($name,$alias);
                        if (ExternalPlayerIdentityService::sameName($name,$alias) || $matchScore===3) $nameScore=1;
                        if ($matchScore===2 || ExternalPlayerIdentityService::isNameVariant($name,$alias)) $similar=true;
                        if ($matchScore===1) $sharedName=true;
                    }
                }
                if (!empty($source['full_name']) && ExternalPlayerIdentityService::nameMatch($fullName,$source['full_name'])===3) $nameScore=2;
                $boundElsewhere=!empty($boundTargets[$target['tm']]) && (string)$boundTargets[$target['tm']]!==(string)$id;
                $nations=$target['tm_nations']??[$profile['nationality']??$target['row']['nation']??''];
                $nationAgrees=$sourceNation!=='' && in_array($sourceNation,array_map([ExternalPlayerIdentityService::class,'nationKey'],$nations),true);
                $ageGap=!empty($source['age']) && !empty($target['tm_age'])
                    ?abs((int)$source['age']-(int)$target['tm_age']):null;

                $rosterEvidence=isset($target['tm_birth']) && $nationAgrees && $ageGap!==null && $ageGap<=1;
                $sameBirth=$sourceBirth && $evidenceBirth===$sourceBirth;
                if ($sharedName && $sameBirth && $nationAgrees) {
                    $similar=$similar || self::compatiblePositions((string)($source['position_hint']??''),$target['tm_positions']??[]);
                }
                if (($known || $nameScore || ($similar && ($sameBirth || $nationAgrees)))
                    && (($sourceBirth && $evidenceBirth && $sourceBirth!==$evidenceBirth) || $boundElsewhere
                    || ($verifiedBirth && $profileBirth && $verifiedBirth!==$profileBirth)
                    || (isset($target['tm_birth']) && $verifiedBirth && $verifiedBirth!==$target['tm_birth'])
                    || (!$sourceBirth && !$known && $ageGap!==null && $ageGap>1))) {
                    $conflicting[]=$key;
                    continue;
                }
                $legacy=($legacyIds[$id]??0)===1 && !$boundElsewhere
                    && (string)($target['row']['fminside_player_id']??'')===(string)$id
                    && (PlayerInitialRatingService::fmSource($db,array_replace($target['row'],['transfermarkt_player_id'=>$target['tm']]))['id']??null)===(string)$id;
                if ($legacy && $sourceBirth && $evidenceBirth && $sourceBirth!==$evidenceBirth) {
                    $conflicting[]=$key;
                    continue;
                }
                if ($known || $legacy) {
                    $linked[$key]=true;
                    $qualified[$key]=4;
                }
                elseif ($sameBirth && (($target['tm'] && $nameScore) || ($target['id'] && $nationAgrees && $nameScore)
                    || ($target['tm'] && $similar && $nationAgrees))) $qualified[$key]=$nameScore+1;
                elseif (!$sourceBirth && $rosterEvidence && ($nameScore || ($similar && $ageGap===0))) {
                    $qualified[$key]=$nameScore?3:2;
                }
                elseif ($nameScore || ($similar && ($sameBirth || $nationAgrees))) $review[]=$key;
            }
            $highest=$qualified?max($qualified):null;
            $keys=$qualified?array_keys($qualified,$highest,true):$review;
            $key=count($keys)===1?$keys[0]:null;
            $target=$key!==null?$targets[$key]:null;
            $rank=$highest??0;
            if ($key!==null) $usage[$key][$rank]=($usage[$key][$rank]??0)+1;
            $status=$key!==null?($qualified?'matched':'review'):($keys?'ambiguous':($conflicting?'conflict':
                ($bound || $settings['mode']!=='new' || ($source['source_squad']??null)==='loan'?'outside':($sourceBirth?'pool':'incomplete'))));
            $blocked=$status==='ambiguous'?$keys:($status==='conflict'?$conflicting:[]);
            $matches[$id]=['source'=>$source,'key'=>$key,'rank'=>$rank,'target'=>$target,'confirmed_link'=>isset($linked[$key]),
                'blocked_tm'=>array_values(array_filter(array_map(static fn($key)=>$targets[$key]['tm'],$blocked))),
                'missing_profile'=>!$sourceBirth,
                'name_variant'=>$target && !ExternalPlayerIdentityService::sameName((string)$target['name'],(string)$source['name']),
                'candidates'=>array_map(static fn($candidate)=>$targets[$candidate]['name'].' (#'.$targets[$candidate]['id'].')',$keys?:$conflicting),
                'status'=>$status];
        }
        foreach ($matches as &$match) {
            if ($match['key']!==null && (max(array_keys($usage[$match['key']]))>$match['rank']
                || $usage[$match['key']][$match['rank']]>1)) {
                $match['status']='ambiguous';
                $match['confirmed_link']=false;
                $match['blocked_tm']=array_values(array_filter([$match['target']['tm']]));
                $match['target']=null;
            }
            $target=$match['target'];
            $match['after']=$target && $target['id'] && !in_array($settings['mode'],['new','rating','reference'],true)
                ?PlayerDataEngineService::selectedColumns($match['source'],$target['row'],$target['scope']==='youthplayer',$settings):[];
            if ($target && !$target['id'] && $settings['mode']==='new' && $settings['attributes'] && empty($settings['club_preview'])) {
                $row=$target['row']+AttributeGenerationService::blankAttributes()+PlayerPlayingStyleService::toDbColumns([]);
                if (!$row['position_main']) {
                    $row['position_main']=PlayerAttributeDefinitionService::defaultMainPositionFromGroup($row['position']??'');
                }
                $row['generation_observations']=AttributeGenerationService::storedObservations($db,$target['tm']);
                $reference=null;
                if ($row['generation_team']==='first' && CompetitionStrengthService::ratingReferencesReady($db)) {
                    $reference=CompetitionStrengthService::realCompetitionForPlayer($db,$row,null);
                }
                $input=PlayerInitialRatingService::storedInputs($db,$row,$reference,$match['source']);
                $input['squad']=$row['generation_team'];
                $evaluation=PlayerInitialRatingService::evaluate($input,$reference,
                    !empty($reference['active'])?CompetitionStrengthService::ratingSample($db,$reference['competition_key']):[]);
                $strength=abs($evaluation['fm_delta']??0)>6?$evaluation['fm_original']:$evaluation['strength'];
                $match['rating_details']=['target'=>$strength,'league'=>$reference['competition_key']??null]+$evaluation;
                $match['generation']=AttributeGenerationService::generate($row,$target['scope']==='youthplayer','full',
                    AttributeGenerationService::original($row,$match['source']),$strength,strtotime($input['as_of'].' UTC'),true);
                $match['rating_details']['basis']=$match['generation']['score'];
                $match['rating_details']['potential']=PlayerPotentialService::initialRating((float)$match['generation']['score'],$input,$evaluation);
            } elseif (isset($match['after'][GamePlayerDevelopmentService::STATE])
                && AttributeGenerationService::supports($target['row'])
                && (in_array($settings['mode'],['full','missing'],true) || $settings['attributes'])) {
                $state=json_decode($match['after'][GamePlayerDevelopmentService::STATE],true);
                $match['generation']=$state['attribute_generation_issue']??$state['attribute_generation']??null;
            }
        }
        unset($match);
        return $matches;
    }
}
