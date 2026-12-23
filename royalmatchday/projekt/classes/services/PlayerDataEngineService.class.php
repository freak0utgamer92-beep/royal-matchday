<?php

final class PlayerDataEngineService {
    public const SQUADS=['pro'=>'Profis','reserve'=>'Reserve','youth'=>'U19 / Jugend'];

    public static function ready(DbConnection $db): bool {
        static $cache;
        $cache??=new WeakMap();
        return $cache[$db->connection]??=$db->connection->query(
            "SHOW TABLES LIKE 'rmd_fm_batch'"
        )->num_rows>0;
    }

    private static function json(array $value): string {
        return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }

    public static function decode(string $value): array {
        return json_decode($value,true,64,JSON_THROW_ON_ERROR);
    }

    public static function preview(string $clubHtml,array $profiles): array {
        $club=trim($clubHtml)!==''?FMInsideSourceParser::club($clubHtml):null;
        $players=array_column($club['players']??[],null,'id');
        foreach ($profiles as $html) {
            $profile=FMInsideSourceParser::profile($html);
            $id=$profile['id'];
            if (isset($players[$id])) {
                $roster=$players[$id];
                if ($roster['edition']!==$profile['edition']) throw new DomainException('Profil und Kader stammen aus verschiedenen FM-Datenbanken.');
                foreach (['strength','potential_min','potential_max'] as $key) {
                    if ($roster[$key]!==null && $profile[$key]!==null && $roster[$key]!==$profile[$key]) {
                        throw new DomainException('Kader und Profil enthalten abweichende Werte für '.$profile['name'].'. Bitte getrennt importieren.');
                    }
                    $profile[$key]=$roster[$key]??$profile[$key];
                }
                $profile['aliases']=array_values(array_unique(array_merge($profile['aliases'],$roster['aliases'])));
                foreach ($roster as $key=>$value) $profile[$key]=$profile[$key]??$value;
            }
            $players[$id]=$profile;
        }
        if (!$players) throw new DomainException('Bitte mindestens eine FMInside-Datei auswählen.');
        return ['club'=>$club['source']??null,'facilities'=>$club['facilities']??[], 'players'=>array_values($players)];
    }

    public static function savePreview(DbConnection $db,array $preview,int $admin): int {
        RmdSpotlightService::query($db,'INSERT INTO rmd_fm_batch(admin_id,created_at,changes_json) VALUES(?,?,?)',
            [$admin,time(),self::json($preview)]);
        return (int)$db->connection->insert_id;
    }

    public static function approve(DbConnection $db,int $batch,int $admin,bool $approveLarge=false,bool $approveReset=false): void {
        TrainingCenterService::atomic($db,static function()use($db,$batch,$admin,$approveLarge,$approveReset) {
            $row=RmdSpotlightService::query($db,'SELECT * FROM rmd_fm_batch WHERE id=? FOR UPDATE',[$batch])[0]??null;
            if (!$row || $row['status']!=='preview') throw new DomainException('Diese Vorschau wurde bereits verarbeitet.');
            $changes=self::decode($row['changes_json']);
            if (!empty($changes['audit_only'])) throw new DomainException('Die Bestandsprüfung ist ausschließlich zur Ansicht.');
            if ((!empty($changes['reset_initial']) || !empty($changes['rating']['reset_initial'])) && !$approveReset) {
                throw new DomainException('Bitte die einmalige Neufestlegung ausdrücklich freigeben.');
            }
            if (!$approveLarge && (!empty($changes['rating']['requires_review'])
                || array_filter($changes['children']??[],static fn($entry)=>!empty($entry['requires_review']))
                || self::requiresRatingReview($changes['initialization']??[]))) {
                throw new DomainException('Bitte die gesondert ausgewiesenen Abweichungen über sechs Punkte prüfen und freigeben.');
            }
            if (isset($changes['rating_group'])) {
                if (empty($changes['children'])) throw new DomainException('Es liegen keine Vereinsvorschauen vor.');
                $active=RmdSpotlightService::query($db,"SELECT id FROM rmd_fm_batch WHERE status IN ('queued','running')
                    AND JSON_CONTAINS_PATH(changes_json,'one','$.rating') LIMIT 1 FOR UPDATE");
                if ($active) throw new DomainException('Eine Kader-Neubewertung läuft bereits.');
                $queued=0;
                foreach ($changes['children'] as $entry) {
                    if (!$entry['count']) continue;
                    if (($entry['rating']['version']??null)!==CompetitionStrengthService::RATING_MODEL) {
                        throw new DomainException('Das Bewertungsmodell wurde aktualisiert. Bitte eine neue Gruppenvorschau erstellen.');
                    }
                    RmdSpotlightService::query($db,"UPDATE rmd_fm_batch SET status='queued',approved_by=?,updated_at=?
                        WHERE id=? AND status='preview'",[$admin,time(),$entry['batch']],$affected);
                    if ($affected!==1) throw new DomainException('Eine Vereinsvorschau wurde inzwischen verarbeitet.');
                    $queued++;
                }
                if (!$queued) throw new DomainException('Es sind keine Änderungen zur Übernahme vorhanden.');
                RmdSpotlightService::query($db,"UPDATE rmd_fm_batch SET status='completed',approved_by=?,updated_at=? WHERE id=?",
                    [$admin,time(),$batch]);
                return;
            }
            if (isset($changes['rating'])) {
                if (!$changes['initialization']) throw new DomainException('Für diesen Lauf sind keine Änderungen freigegeben.');
                if (($changes['rating']['version']??null)!==CompetitionStrengthService::RATING_MODEL) {
                    throw new DomainException('Das Bewertungsmodell wurde aktualisiert. Bitte eine neue Vorschau erstellen.');
                }
                $active=RmdSpotlightService::query($db,"SELECT id FROM rmd_fm_batch WHERE id<>?
                    AND status IN ('queued','running') AND JSON_CONTAINS_PATH(changes_json,'one','$.rating') LIMIT 1 FOR UPDATE",[$batch]);
                if ($active) throw new DomainException('Eine Kader-Neubewertung läuft bereits.');
            } elseif (isset($changes['initialization'])) {
                self::applyInitialization($db,$changes);
                RmdSpotlightService::query($db,"UPDATE rmd_fm_batch SET status='completed',approved_by=?,updated_at=? WHERE id=?",
                    [$admin,time(),$batch]);
                return;
            }
            RmdSpotlightService::query($db,"UPDATE rmd_fm_batch SET status='queued',approved_by=?,updated_at=? WHERE id=?",
                [$admin,time(),$batch]);
        });
    }

    public static function process(DbConnection $db,int $batch=0): int {
        if (!self::ready($db)) return 0;
        return ExternalPlayerIdentityService::lock($db,static function()use($db,$batch) {
            $ratingBatch=0;
            try {
                return TrainingCenterService::atomic($db,static function()use($db,$batch,&$ratingBatch) {
                    $rows=RmdSpotlightService::query($db,"SELECT * FROM rmd_fm_batch WHERE status IN ('queued','running')
                        AND (?=0 OR id=?)
                        AND (?<>0 OR COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(changes_json,'$.retry_at')) AS UNSIGNED),0)<=?)
                        ORDER BY id LIMIT 1 FOR UPDATE",[$batch,$batch,$batch,time()]);
                    if (!$rows) return 0;
                    $job=$rows[0]; $changes=self::decode($job['changes_json']);
                    $cursor=(int)($changes['cursor']??0);
                    if (isset($changes['rating_group'])) {
                        $part=array_slice($changes['rating_group'],$cursor,1);
                        foreach ($part as $club) {
                            try {
                                $child=self::previewRating($db,(int)$club['id'],[],(int)$job['admin_id'],false,
                                    $changes['family']??false,!empty($changes['allow_book_value']),
                                    !empty($changes['reset_initial']),!empty($changes['audit_only']));
                                $row=RmdSpotlightService::query($db,'SELECT changes_json FROM rmd_fm_batch WHERE id=?',[$child])[0];
                                $plan=self::decode($row['changes_json']);
                                $changes['children'][]=['batch'=>$child,'name'=>$club['name'],
                                    'count'=>count($plan['initialization']),'skipped'=>count($plan['rating']['skipped']),
                                    'rating'=>array_diff_key($plan['rating'],['skipped'=>true]),
                                    'requires_review'=>$plan['rating']['requires_review']??false];
                            } catch (DomainException $error) {
                                $changes['children'][]=['batch'=>0,'name'=>$club['name'],'count'=>0,'reason'=>$error->getMessage()];
                            }
                        }
                        $changes['cursor']=$cursor+count($part);
                        $finished=$changes['cursor']===count($changes['rating_group']);
                        RmdSpotlightService::query($db,'UPDATE rmd_fm_batch SET changes_json=?,status=?,updated_at=? WHERE id=?',
                            [self::json($changes),$finished?'preview':'running',time(),(int)$job['id']]);
                        return count($part);
                    }
                    if (isset($changes['rating'])) {
                        $ratingBatch=(int)$job['id'];
                        unset($changes['retry_at'],$changes['retry_reason']);
                        $part=array_slice($changes['initialization'],$cursor,10);
                        self::lockRatingMatches($db,(int)$changes['rating']['club'],$part);
                        self::assertRatingReference($db,(int)$changes['rating']['club'],$part);
                        self::applyInitialization($db,['initialization'=>$part]);
                        $changes['cursor']=$cursor+count($part);
                        $finished=$changes['cursor']===count($changes['initialization']);
                        RmdSpotlightService::query($db,'UPDATE rmd_fm_batch SET changes_json=?,status=?,updated_at=? WHERE id=?',
                            [self::json($changes),$finished?'completed':'running',time(),(int)$job['id']]);
                        return count($part);
                    }
                    $part=array_slice($changes['players'],$cursor,25);
                    foreach ($part as $player) self::remember($db,$player,(int)$job['approved_by']);
                    if ($cursor===0 && $changes['club'] && $changes['facilities']) {
                        $url=$changes['club']['url']; $json=self::json($changes['facilities']);
                        RmdSpotlightService::query($db,'INSERT INTO rmd_fm_club_snapshot(source_url,values_json,digest,created_at)
                            VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$url,$json,hash('sha256',$url."\n".$json),time()]);
                    }
                    $changes['cursor']=$cursor+count($part);
                    $finished=$changes['cursor']===count($changes['players']);
                    if ($finished && ExternalPlayerIdentityService::ready($db)) {
                        foreach ($changes['players'] as $profile) {
                            if ($profile['birthday']) self::matchExisting($db,$profile);
                        }
                    }
                    RmdSpotlightService::query($db,'UPDATE rmd_fm_batch SET changes_json=?,status=?,updated_at=? WHERE id=?',
                        [self::json($changes),$finished?'completed':'running',time(),(int)$job['id']]);
                    return count($part);
                });
            } catch (DomainException $error) {
                if ($batch || !$ratingBatch) throw $error;
                RmdSpotlightService::query($db,"UPDATE rmd_fm_batch SET changes_json=JSON_SET(changes_json,
                    '$.retry_at',?,'$.retry_reason',?),updated_at=? WHERE id=? AND status IN ('queued','running')",
                    [time()+300,$error->getMessage(),time(),$ratingBatch]);
                return 0;
            }
        });
    }

    private static function remember(DbConnection $db,array $player,int $admin): void {
        $id=$player['id']; $edition=$player['edition'];
        RmdSpotlightService::query($db,'INSERT INTO rmd_fm_identity(fm_id) VALUES(?) ON DUPLICATE KEY UPDATE fm_id=fm_id',[$id]);
        $old=RmdSpotlightService::query($db,'SELECT source_json FROM rmd_fm_snapshot WHERE fm_id=? AND edition=? ORDER BY id DESC LIMIT 1',
            [$id,$edition])[0]??null;
        if ($old) {
            if (!empty($player['link_only'])) return;
            $previous=self::decode($old['source_json']);
            unset($previous['link_only']);
            foreach ($previous as $key=>$value) $player[$key]=$player[$key]??$value;
            if (empty($player['attributes']) && !empty($previous['attributes'])
                && ($player['strength']??null)===($previous['strength']??null)
                && ($player['potential_min']??null)===($previous['potential_min']??null)
                && ($player['potential_max']??null)===($previous['potential_max']??null)) {
                $player['attributes']=$previous['attributes'];
            }
            $player['aliases']=array_values(array_unique(array_merge($player['aliases'],$previous['aliases'])));
            if (isset($player['source_clubs']) || isset($previous['source_clubs'])) {
                $player['source_clubs']=array_values(array_unique(array_merge($player['source_clubs']??[],$previous['source_clubs']??[])));
            }
        }
        ksort($player);
        $json=self::json($player);
        RmdSpotlightService::query($db,'INSERT INTO rmd_fm_snapshot(fm_id,edition,birthday,source_json,digest,created_at,admin_id)
            VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE digest=digest',
            [$id,$edition,$player['birthday'],$json,hash('sha256',$json),time(),$admin]);
    }

    private static function matchExisting(DbConnection $db,array $profile): void {
        $matches=[];
        foreach (($profile['aliases']??[]) as $alias) {
            foreach (ExternalPlayerIdentityService::birthCandidates($db,$alias,$profile['birthday']) as $player) {
                $key=$player['scope'].':'.$player['id'];
                if (!isset($matches[$key]) || $matches[$key]['score']<$player['score']) $matches[$key]=$player;
            }
        }
        if (count($matches)!==1) return;
        $match=reset($matches);
        $tm=(int)$match['tm'];
        $names=array_filter([$match['name'],$match['row']['kunstname']??'',$match['row']['identity_full_name']??'']);
        $aliases=$profile['aliases']??[];
        $exact=false;
        foreach ($names as $name) foreach ($aliases as $alias) {
            if (ExternalPlayerIdentityService::sameName($name,$alias)) $exact=true;
        }
        if ((!$exact && $match['score']<3) || !$tm || count(ExternalPlayerIdentityService::byTransfermarkt($db,$tm))!==1) return;
        $candidate=self::candidateForTransfermarkt($db,$tm,$match['name'],$profile['birthday']);
        if (($candidate['id']??null)===$profile['id'] && self::tryBind($db,$profile['id'],$tm)) {
            self::storeFullName($db,$match,$profile);
        }
    }

    private static function storeFullName(DbConnection $db,array $player,array $profile): void {
        $fullName=trim((string)($profile['full_name']??''));
        if ($fullName==='' || !array_key_exists('identity_full_name',$player['row'])) return;
        $table=$player['scope']==='player'?'spieler':'youthplayer';
        RmdSpotlightService::query($db,"UPDATE $table SET identity_full_name=? WHERE id=?
            AND (identity_full_name IS NULL OR identity_full_name='')",[mb_substr($fullName,0,180),(int)$player['id']]);
    }

    private static function tryBind(DbConnection $db,string $id,int $tm): bool {
        RmdSpotlightService::query($db,'SELECT fm_id FROM rmd_fm_identity WHERE fm_id=? FOR UPDATE',[$id]);
        $other=RmdSpotlightService::query($db,'SELECT fm_id,tm_id FROM rmd_fm_identity WHERE fm_id=? OR tm_id=?',[$id,$tm]);
        foreach ($other as $row) {
            if ($row['tm_id']!==null && ($row['fm_id']!==$id || (int)$row['tm_id']!==$tm)) return false;
        }
        RmdSpotlightService::query($db,'UPDATE rmd_fm_identity SET tm_id=? WHERE fm_id=?',[$tm,$id]);
        return true;
    }

    public static function manualBind(DbConnection $db,string $id,int $tm,int $admin): void {
        ExternalPlayerIdentityService::lock($db,static function()use($db,$id,$tm,$admin) {
            TrainingCenterService::atomic($db,static function()use($db,$id,$tm,$admin) {
                $one=self::latest($db,$id);
                $players=ExternalPlayerIdentityService::byTransfermarkt($db,$tm);
                if (!$one || count($players)!==1) throw new DomainException('Die Kennungen fehlen oder sind mehrdeutig.');
                $birth=(string)($players[0]['row']['geburtstag']??'');
                if ($one['birthday'] && GamePlayerDevelopmentService::birthday($birth) && $one['birthday']!==$birth) {
                    throw new DomainException('Die Geburtsdaten widersprechen sich. Bitte zuerst die Quelldaten prüfen.');
                }
                if (!self::tryBind($db,$id,$tm)) throw new DomainException('Eine Kennung ist bereits anderweitig verknüpft.');
                self::storeFullName($db,$players[0],$one);
                RmdSpotlightService::query($db,"INSERT INTO rmd_fm_batch(admin_id,approved_by,created_at,updated_at,changes_json,status)
                    VALUES(?,?,?,?,?,'linked')",[$admin,$admin,time(),time(),self::json(['fm_id'=>$id,'tm_id'=>$tm])]);
            });
        });
    }

    public static function clubFacilities(DbConnection $db,int $club): array {
        if (!self::ready($db)) return [];
        $rows=RmdSpotlightService::query($db,"SELECT S.values_json FROM rmd_fm_club C
            JOIN rmd_fm_club_snapshot S ON S.source_url=C.source_url
            WHERE C.club_id=? AND C.squad IN ('pro','youth') ORDER BY (C.squad='youth') DESC,S.id DESC LIMIT 1",[$club]);
        return $rows?self::decode($rows[0]['values_json']):[];
    }

    public static function latest(DbConnection $db,string $id,?string $edition=null): ?array {
        $row=RmdSpotlightService::query($db,'SELECT source_json,created_at FROM rmd_fm_snapshot WHERE fm_id=?
            AND (? IS NULL OR edition=?) ORDER BY id DESC LIMIT 1',[$id,$edition,$edition])[0]??null;
        return $row?self::decode($row['source_json'])+['snapshot_at'=>(int)$row['created_at']]:null;
    }

    public static function cachedRoster(DbConnection $db,string $url): array {
        if (!self::ready($db)) return [];
        $rows=RmdSpotlightService::query($db,"SELECT source_json FROM rmd_fm_snapshot S
            WHERE (JSON_UNQUOTE(JSON_EXTRACT(S.source_json,'$.source_club'))=?
                OR JSON_CONTAINS(JSON_EXTRACT(S.source_json,'$.source_clubs'),JSON_QUOTE(?)))
            AND S.id=(SELECT MAX(X.id) FROM rmd_fm_snapshot X WHERE X.fm_id=S.fm_id) LIMIT 500",[$url,$url]);
        return array_map(static fn($row)=>self::decode($row['source_json']),$rows);
    }

    public static function transfermarktLink(DbConnection $db,string $id): int {
        if (!self::ready($db)) return 0;
        return (int)(RmdSpotlightService::query($db,'SELECT tm_id FROM rmd_fm_identity WHERE fm_id=?',[$id])[0]['tm_id']??0);
    }

    public static function selectedColumns(array $source,array $row,bool $youth,array $settings): array {
        $columns=self::columns($source,$row,$youth);
        $strength=$youth?'strength':'w_staerke';
        $potential=['potenzial','potenzial_band_min','potenzial_band_max'];
        $reference=['fminside_player_id','fminside_player_url','fminside_rating','fminside_potential','fminside_attributes_json'];
        $result=[];
        foreach ($columns as $key=>$value) {
            if ($value===null || in_array($key,$reference,true) || $key===GamePlayerDevelopmentService::STATE) continue;
            $section=$key===$strength?'strength':(in_array($key,$potential,true)?'potential':'attributes');
            if ($settings['mode']==='missing') {
                if ($section!=='attributes' || !preg_match('/^(ga_|pa_|standard_)/',$key) || (int)($row[$key]??0)>0) continue;
            } elseif ($settings['mode']!=='full' && empty($settings[$section])) continue;
            $result[$key]=$value;
        }
        if ($result && !empty($settings['links'])) $result+=array_intersect_key($columns,array_flip($reference));
        if ($settings['mode']==='full' && isset($columns[GamePlayerDevelopmentService::STATE])) {
            $result[GamePlayerDevelopmentService::STATE]=$columns[GamePlayerDevelopmentService::STATE];
        } elseif ((isset($result[$strength]) || isset($result['potenzial'])) && isset($columns[GamePlayerDevelopmentService::STATE])) {
            $state=json_decode($row[GamePlayerDevelopmentService::STATE]??'{}',true)?:[];
            $origin=self::decode($columns[GamePlayerDevelopmentService::STATE])['fm_reference'];
            if (isset($result[$strength])) $state['fm_reference']=array_replace($state['fm_reference']??[],$origin);
            if (isset($result['potenzial'])) $state['fm_reference']=array_replace($state['fm_reference']??[],
                array_intersect_key($origin,array_flip(['id','edition','potential_min','potential_max'])));
            $result[GamePlayerDevelopmentService::STATE]=self::json($state);
        }
        if (($settings['mode']==='full' || $settings['mode']==='missing' || !empty($settings['attributes']))
            && AttributeGenerationService::supports($row)) {
            return self::withGeneratedAttributes($row,$youth,$source,$result,$settings['mode']==='missing'?'missing':'full');
        }
        return $result;
    }

    private static function withGeneratedAttributes(array $row,bool $youth,array $source,array $columns,string $mode,bool $estimated=false,bool $newPlayer=false,bool $decimalBasis=false,?int $ratingAt=null): array {
        foreach (array_keys($columns) as $key) {
            if (preg_match('/^(ga_|pa_|standard_)/',$key) || $key==='w_technik') unset($columns[$key]);
        }
        $strength=$youth?'strength':'w_staerke';
        $at=time();
        $result=AttributeGenerationService::generate($row,$youth,$mode,AttributeGenerationService::original($row,$source),
            $columns[$strength]??null,$ratingAt??$at,$newPlayer);
        $result['estimated']=$result['estimated']||$estimated;
        if ($newPlayer && $decimalBasis) $columns[$strength]=$result['score'];
        $metadataRow=array_replace($row,$columns);
        if ($result['conflict']) {
            $state=json_decode((string)($metadataRow[GamePlayerDevelopmentService::STATE]??''),true)?:[];
            if ($newPlayer) {
                $columns[GamePlayerDevelopmentService::STATE]=AttributeGenerationService::state($metadataRow,$result,$at);
                return $columns+$result['changes'];
            }
            $state['attribute_generation_issue']=['target'=>$result['target'],'score'=>$result['score'],'flags'=>$result['flags'],'conflict'=>true];
            $columns[GamePlayerDevelopmentService::STATE]=self::json($state);
            return $columns;
        }
        $columns[GamePlayerDevelopmentService::STATE]=AttributeGenerationService::state($metadataRow,$result,$at);
        return $columns+$result['changes'];
    }

    public static function saveClubLinks(DbConnection $db,int $club,array $sources): void {
        if (!$club) return;
        foreach ($sources as $squad=>$source) {
            RmdSpotlightService::query($db,'INSERT INTO rmd_fm_club(club_id,squad,source_url) VALUES(?,?,?)
                ON DUPLICATE KEY UPDATE source_url=?',[$club,$squad,$source['url'],$source['url']]);
        }
    }

    public static function clubSourceStatus(DbConnection $db,int $club,string $squad,string $url): ?array {
        $path='$.sources.'.$squad;
        $row=RmdSpotlightService::query($db,"SELECT updated_at,JSON_EXTRACT(changes_json,?) AS source FROM rmd_fm_batch
            WHERE status='completed' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(changes_json,'$.club')) AS UNSIGNED)=?
              AND JSON_UNQUOTE(JSON_EXTRACT(changes_json,?))=? ORDER BY id DESC LIMIT 1",
            [$path,$club,$path.'.url',$url])[0]??null;
        return $row?self::decode($row['source'])+['imported_at'=>(int)$row['updated_at']]:null;
    }

    public static function finalizeClubSources(DbConnection $db,int $batch,int $club,array $sources,bool $saveLinks,array $htmlArchive=[]): void {
        TrainingCenterService::atomic($db,static function()use($db,$batch,$club,$sources,$saveLinks,$htmlArchive) {
            if ($saveLinks) self::saveClubLinks($db,$club,$sources);
            FMInsideClubArchive::save($db,$club,$htmlArchive);
            $row=RmdSpotlightService::query($db,'SELECT changes_json FROM rmd_fm_batch WHERE id=? FOR UPDATE',[$batch])[0];
            $audit=self::decode($row['changes_json']);
            $audit['club']=$club;
            RmdSpotlightService::query($db,'UPDATE rmd_fm_batch SET changes_json=? WHERE id=?',[self::json($audit),$batch]);
        });
    }

    public static function commitClubSources(DbConnection $db,array $input,array $matches,array $settings,
        array $selected,array $confirmed,int $club,int $admin,?string $draftToken=null): array {
        if (!empty($settings['reset_initial']) && empty($settings['approve_reset'])) {
            throw new DomainException('Bitte die einmalige Neufestlegung ausdrücklich freigeben.');
        }
        return ExternalPlayerIdentityService::lock($db,static function()use($db,$input,$matches,$settings,$selected,$confirmed,$club,$admin,$draftToken) {
            return TrainingCenterService::atomic($db,static function()use($db,$input,$matches,$settings,$selected,$confirmed,$club,$admin,$draftToken) {
                if ($draftToken!==null) ClubImportDraft::consume($db,$admin,ClubImportDraft::NACHIMPORT,$draftToken);
                $plan=[];$skip=[];$saved=0;$localBindings=[];$approvedTm=[];
                foreach ($matches as $id=>$item) {
                    $source=$item['source'];
                    $target=$item['target'];
                    $allowed=isset($selected[$id]) && (
                        ($item['status']==='matched' && (empty($settings['confirm_identity']) || isset($confirmed[$id])))
                        || ($item['status']==='review' && isset($confirmed[$id])));
                    if ($allowed && !empty($item['rating_item']['rating']['requires_review']) && empty($settings['approve_large'])) {
                        throw new DomainException('Bitte die gesondert ausgewiesenen Abweichungen über sechs Punkte prüfen und freigeben.');
                    }
                    if (!empty($item['stored_only'])) {
                        if ($settings['mode']==='rating' && $allowed && !empty($item['rating_item'])) $plan[]=$item['rating_item'];
                        continue;
                    }
                    if (!empty($item['blocked_tm'])) array_push($skip,...$item['blocked_tm']);
                    if ($target && !$allowed && $target['tm']) $skip[]=$target['tm'];
                    if (!$allowed && !$settings['pool']) continue;
                    self::remember($db,$source,$admin);
                    $saved++;
                    if (!$allowed) continue;
                    if ($target['id']) {
                        $live=ExternalPlayerIdentityService::byInternal($db,$target['scope'],$target['id']);
                        if (!$live || $live['tm']!==($target['prior_tm']??$target['tm']) || $live['name']!==$target['name']
                            || ($live['row']['geburtstag']??'')!==($target['birth']??'')) {
                            throw new DomainException('Die Zuordnung hat sich seit der Vorschau geändert.');
                        }
                    }
                    if ($target['tm'] && $settings['bind'] && !self::tryBind($db,$source['id'],$target['tm'])) {
                        throw new DomainException('Für '.$source['name'].' besteht bereits eine andere Quellenzuordnung.');
                    }
                    if ($target['tm'] && $settings['bind']) $approvedTm[]=$target['tm'];
                    if ($target['id'] && !$target['tm'] && $settings['bind']) {
                        $localBindings[]=[$target,$source];
                    }
                    if ($target['id'] && $target['tm'] && $settings['bind']) self::storeFullName($db,$target,$source);
                    if (!$target['id'] && !$settings['bind']) $skip[]=$target['tm'];
                    if (!empty($item['rating_item'])) {
                        $plan[]=$item['rating_item'];
                        continue;
                    }
                    if (!$item['after']) continue;
                    $row=$target['row'];$scope=$target['scope'];
                    $plan[]=['scope'=>$scope,'id'=>$target['id'],'name'=>$target['name'],
                        'club'=>(int)($row[$scope==='player'?'verein_id':'team_id']??0),'position'=>$row['position_main']??null,
                        'before'=>array_intersect_key($row,$item['after']),'after'=>$item['after']];
                }
                usort($plan,static fn($a,$b)=>strcmp($a['scope'],$b['scope'])?:($a['id']<=>$b['id']));
                $summary=null;
                if ($plan && $settings['mode']==='rating') {
                    self::lockRatingMatches($db,$club,$plan);
                    self::assertRatingReference($db,$club,$plan);
                    $squad=CompetitionStrengthService::professionalSquad($db,$club);
                    $updates=array_column(array_filter($plan,static fn($item)=>($item['rating']['squad']??'first')==='first'),'after','id');
                    $before=array_map(static fn($row)=>$row+['rating'=>(float)$row['w_staerke']],$squad);
                    $after=array_map(static function($row)use($updates) {
                        $next=array_replace($row,$updates[$row['id']]??[]);
                        $next['rating']=(float)$next['w_staerke'];
                        return $next;
                    },$before);
                    $summary=['club'=>$club,'version'=>CompetitionStrengthService::RATING_MODEL,
                        'name'=>$matches[array_key_first($matches)]['target']['row']['club_name']??
                        (RmdSpotlightService::query($db,'SELECT name FROM verein WHERE id=?',[$club])[0]['name']??'Verein'),
                        'before'=>CompetitionStrengthService::ratingSquadSummary($before),'after'=>CompetitionStrengthService::ratingSquadSummary($after),
                        'skipped'=>[]];
                }
                if ($plan) self::applyInitialization($db,['initialization'=>$plan]);
                foreach ($localBindings as [$target,$source]) self::bindLocalFmReference($db,$target,$source);
                if ($settings['links']) self::saveClubLinks($db,$club,$input['sources']);
                FMInsideClubArchive::save($db,$club,$input['htmlArchive']??[]);
                if ($settings['facilities']) foreach ($input['facilities'] as $squad=>$values) {
                    if (!$values) continue;
                    $url=$input['sources'][$squad]['url'];
                    $json=self::json($values);
                    RmdSpotlightService::query($db,'INSERT INTO rmd_fm_club_snapshot(source_url,values_json,digest,created_at)
                        VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$url,$json,hash('sha256',$url."\n".$json),time()]);
                }
                $audit=['mode'=>$settings['mode'],'club'=>$club,'sources'=>$input['sources'],'saved'=>$saved];
                if ($plan) {
                    $audit['cursor']=count($plan);
                    $audit['initialization']=$plan;
                    if ($summary) $audit['rating']=$summary;
                }
                $id=self::savePreview($db,$audit,$admin);
                RmdSpotlightService::query($db,"UPDATE rmd_fm_batch SET status='completed',approved_by=?,updated_at=? WHERE id=?",[$admin,time(),$id]);
                $strengthChanged=count(array_filter($plan,static function(array $item): bool {
                    $key=$item['scope']==='youthplayer'?'strength':'w_staerke';
                    return isset($item['after'][$key]) && (float)($item['before'][$key]??0)!==(float)$item['after'][$key];
                }));
                return ['batch'=>$id,'updated'=>count($plan),'saved'=>$saved,
                    'skip'=>array_values(array_diff(array_unique($skip),$approvedTm)),'strength_changed'=>$strengthChanged];
            });
        });
    }

    public static function linkedSource(DbConnection $db,int $tm): ?array {
        $row=RmdSpotlightService::query($db,'SELECT fm_id FROM rmd_fm_identity WHERE tm_id=?',[$tm])[0]??null;
        return $row?self::latest($db,$row['fm_id']):null;
    }

    public static function candidateForTransfermarkt(DbConnection $db,int $tm,string $name,string $birth): ?array {
        if ($tm<1 || !self::ready($db)) return null;
        $source=self::linkedSource($db,$tm);
        $sourceBirth=(string)($source['birthday']??'');
        if ($source && GamePlayerDevelopmentService::birthday($birth)
            && GamePlayerDevelopmentService::birthday($sourceBirth) && $sourceBirth!==$birth) {
            return null;
        }
        if (!$source && GamePlayerDevelopmentService::birthday($birth)) {
            $candidates=[];
            foreach (RmdSpotlightService::query($db,'SELECT S.fm_id,S.source_json FROM rmd_fm_snapshot S
                WHERE S.birthday=? AND S.id=(SELECT MAX(X.id) FROM rmd_fm_snapshot X WHERE X.fm_id=S.fm_id)',[$birth]) as $snapshot) {
                $profile=self::decode($snapshot['source_json']);
                foreach (($profile['aliases']??[]) as $alias) {
                    if (ExternalPlayerIdentityService::sameName($name,$alias)
                        || ExternalPlayerIdentityService::nameMatch($name,$alias)===3) $candidates[$snapshot['fm_id']]=$profile;
                }
            }
            if (count($candidates)===1) {
                $candidate=reset($candidates);
                $identity=RmdSpotlightService::query($db,'SELECT tm_id FROM rmd_fm_identity WHERE fm_id=?',[$candidate['id']])[0];
                if (!$identity['tm_id'] || (int)$identity['tm_id']===$tm) $source=$candidate;
            }
        }
        return $source;
    }

    public static function planClubImport(DbConnection $db,array $tmRow,array $positions,string $squad,
        array $context,array $schema,?array $source): array {
        $youth=$squad==='youth';
        $field=$youth?'strength':'w_staerke';
        $header=$context['header'];
        $name=(string)(($header['league']??'')?:($header['league_code']??''));
        $country=(string)($header['country']??'');
        $tm=(int)$tmRow['tm_player_id'];
        $season=(int)($context['parsed']['season_id']??0);
        $realClub=!$youth && (!$season || $season===CompetitionStrengthService::RATING_SEASON)
            ?(int)$context['parsed']['club_id']:0;
        $stateKey=GamePlayerDevelopmentService::STATE;
        $state=PlayerInitialRatingService::transfermarktEvidence(
            ['initial_rating_birth_verified'=>true,'import_market_value_source'=>empty($tmRow['marktwert_eur'])?'unpublished':'transfermarkt'],
            $tmRow,$realClub,gmdate('Y-m-d')
        );
        $row=array_fill_keys(array_keys($schema),null)+AttributeGenerationService::blankAttributes();
        $row=array_replace($row,['transfermarkt_player_id'=>$tm,'geburtstag'=>$tmRow['birthday'],'age'=>$tmRow['age']??null,
            'position'=>$tmRow['position_group']??'Mittelfeld','position_main'=>$positions[0],
            'position_second'=>$positions[1]??null,'position_third'=>$positions[2]??null,'generation_team'=>$squad,
            'groesse'=>($tmRow['groesse']??null)?:175,'starker_fuss'=>($tmRow['starker_fuss']??null)?:'rechts',$stateKey=>self::json($state)]);
        $row['generation_observations']=$tmRow['generation_observations']=AttributeGenerationService::storedObservations($db,$tm);
        $reference=$realClub && CompetitionStrengthService::ratingReferencesReady($db)
            ?CompetitionStrengthService::realCompetitionForPlayer($db,$row,null):null;
        $decimal=PlayerRatingService::decimalStorageReady($db);
        if (!empty($reference['active']) && !$source) {
            $sample=CompetitionStrengthService::ratingSample($db,$reference['competition_key']);
            if (!empty($sample['representative']) && ($sample['fm_count']??0)>=25) {
                $reference=array_replace($reference,['rating_low'=>.75*$reference['rating_low']+.25*$sample['fm_median'],
                    'rating_high'=>.75*$reference['rating_high']+.25*$sample['fm_median']]);
            }
        }
        $profile=$youth?CompetitionStrengthService::forTeam($db,0,(int)($context['rmd_parent_id']??0),'youth',$name,$country):
            CompetitionStrengthService::importReference($name,$country,$squad,$reference);
        if ($youth && empty($context['rmd_parent_id']) && !$profile['reference_known'] && !empty($context['rmd_parent_reference'])) {
            $profile=CompetitionStrengthService::youthReference($name,$country,$context['rmd_parent_reference']);
        }
        if (!$youth && !$source && empty($reference['active'])) {
            $profile=CompetitionStrengthService::importReference($name,$country,$squad,
                CompetitionStrengthService::knownImportCompetition($name,$country));
        }
        if ($source) {
            $row['generation_competition']=$profile;
            $inputs=PlayerInitialRatingService::storedInputs($db,$row,$reference,$source);
            $inputs['squad']=$squad;
            $rating=PlayerInitialRatingService::evaluate($inputs,$decimal?$reference:null);
            $target=($decimal && !empty($reference['active']) && abs($rating['fm_delta']??0)<=6)
                ?$rating['strength']:(float)$source['strength'];
            $columns=self::columns($source,$row,$youth);
            $columns[$field]=$target;
            if (isset($schema[$stateKey])) {
                $state=json_decode($columns[$stateKey]??self::json($state),true);
                $state['initial_rating']=$rating+['applied_target'=>$target,'rated_at'=>time()];
                $columns[$stateKey]=self::json($state);
            }
            $columns=self::withGeneratedAttributes($row,$youth,$source,$columns,'full',false,true,true,
                strtotime($inputs['as_of'].' UTC'));
        } else {
            $columns=HistoricalPlayerAssessmentService::provisionalImportProfile($tmRow,$name,$squad,$positions,$schema,$profile,true);
            $target=(float)(AttributeGenerationService::metadata($columns)['target']??$columns[$field]);
            $inputs=['birthday'=>$tmRow['birthday'],'age'=>$tmRow['age']??null,'squad'=>$squad,'as_of'=>gmdate('Y-m-d'),'identity_key'=>(string)$tm];
            $rating=[];
        }
        if (!$decimal) $columns[$field]=(int)round($columns[$field]);
        if (isset($schema['potenzial'])) {
            $rating['age']??=(int)GamePlayerDevelopmentService::age($row,(int)getNowAsTimestamp());
            $inputs['position_main']=$positions[0];
            $potential=PlayerPotentialService::initialRating((float)$columns[$field],$inputs,$rating);
            $columns=array_replace($columns,self::initialPotentialColumns($row,$potential));
            foreach (['potenzial','potenzial_band_min','potenzial_band_max'] as $potentialColumn) {
                if (isset($columns[$potentialColumn]) && !str_contains($schema[$potentialColumn],'decimal')) {
                    $columns[$potentialColumn]=(int)round($columns[$potentialColumn]);
                }
            }
            if (isset($schema[$stateKey])) {
                $details=json_decode($columns[$stateKey]??'{}',true);
                $details['initial_potential']=$potential;
                $columns[$stateKey]=self::json($details);
            }
        }
        return ['source_id'=>$source['id']??null,'position'=>$positions[0],
            'positions'=>TransfermarktImportService::mergeImportPositions($positions,$source),'target'=>$target,
            'strength'=>$columns[$field],'potential'=>$columns['potenzial']??null,
            'columns'=>array_intersect_key($columns,$schema),'competition'=>$profile['source']];
    }

    // Runs inside the existing Transfermarkt identity transaction.
    public static function onTransfermarkt(DbConnection $db,int $tm,string $name,string $birth,string $scope,int $id,bool $created,
        ?array $options=null,?array &$attributeIssue=null): bool {
        $allowed=$tm>0 && !in_array($tm,$options['skip']??[],true);
        $source=$allowed?self::candidateForTransfermarkt($db,$tm,$name,$birth):null;
        if ($source && !self::tryBind($db,$source['id'],$tm)) $source=null;
        if ($source && ($player=ExternalPlayerIdentityService::byInternal($db,$scope,$id))) {
            self::storeFullName($db,$player,$source);
        }
        $plan=$options['plans'][$scope][$tm]??null;
        if ($created && $plan) {
            [$table,$row]=self::target($db,$scope,$id);
            if (($source['id']??null)!==$plan['source_id'] || $row['position_main']!==$plan['position']) {
                throw new DomainException('Die Quellenzuordnung oder Hauptposition hat sich geändert. Bitte eine neue Importvorschau öffnen.');
            }
            $columns=$plan['columns'];
            $key=GamePlayerDevelopmentService::STATE;
            if (isset($columns[$key]) && array_key_exists($key,$row)) {
                $columns[$key]=self::json(array_replace(json_decode((string)$row[$key],true)?:[],self::decode($columns[$key])));
                $attributeIssue=self::decode($columns[$key])['attribute_generation_issue']??null;
            }
            self::update($db,$table,$id,array_intersect_key($columns,$row));
            return true;
        }
        if ($created && self::ready($db)) {
            [$table,$row]=self::target($db,$scope,$id);
            $youth=$scope==='youthplayer';
            $decimal=PlayerRatingService::decimalStorageReady($db);
            $target=null;
            $row['generation_observations']=AttributeGenerationService::storedObservations($db,$tm);
            $team=(int)($row[$youth?'team_id':'verein_id']??0);
            $club=$team?RmdSpotlightService::query($db,'SELECT liga_id,is_reserve,parent_club_id FROM verein WHERE id=?',[$team])[0]??[]:[];
            $row['generation_team']=$youth?'youth':(!empty($club['is_reserve']) || !empty($club['parent_club_id'])?'reserve':'first');
            $useRealReferences=$row['generation_team']==='first' && CompetitionStrengthService::ratingReferencesReady($db);
            $row['generation_competition']=$useRealReferences?CompetitionStrengthService::starter():
                CompetitionStrengthService::forTeam($db,(int)($club['liga_id']??0),$team,$row['generation_team']);
            $columns=$source?self::columns($source,$row,$youth):[];
            $reference=null;
            if ($decimal && $useRealReferences && $team) {
                $reference=CompetitionStrengthService::realCompetitionForPlayer($db,$row,
                    CompetitionStrengthService::realCompetitionForClub($db,$team));
                if ($reference && (int)$reference['active']) {
                    $inputs=PlayerInitialRatingService::storedInputs($db,$row,$reference,$source);
                    if (!$source) $inputs['fm_status']='unconfirmed';
                    $target=PlayerInitialRatingService::evaluate($inputs,$reference,
                        CompetitionStrengthService::ratingSample($db,$reference['competition_key']));
                    if (!$source) {
                        $profile=CompetitionStrengthService::importReference($reference['name'],$reference['country'],'first',$reference);
                        $target['strength']=CompetitionStrengthService::estimate($row,(int)$target['age'],$profile);
                    }
                }
            }
            $alreadyGenerated=!$source && !$target && !empty(AttributeGenerationService::metadata($row)['version']);
            if (!$alreadyGenerated && AttributeGenerationService::supports($row)) {
                if ($target) {
                    $columns['w_staerke']=abs($target['fm_delta']??0)>6?$target['fm_original']:$target['strength'];
                    $state=self::decode($columns[GamePlayerDevelopmentService::STATE]??($row[GamePlayerDevelopmentService::STATE]?:'{}'));
                    $state['initial_rating']=$target+['rated_at'=>time(),'applied_target'=>$columns['w_staerke'],
                        'requires_review'=>abs($target['fm_delta']??0)>6];
                    $columns[GamePlayerDevelopmentService::STATE]=self::json($state);
                }
                $columns=self::withGeneratedAttributes($row,$youth,$source??[],$columns,'full',!isset($source['strength']),true,
                    $decimal,isset($inputs['as_of'])?strtotime($inputs['as_of'].' UTC'):null);
            }
            if ($decimal && array_key_exists('potenzial',$row)) {
                $inputs??=PlayerInitialRatingService::storedInputs($db,$row,$reference,$source);
                $inputs['squad']=$row['generation_team'];
                if (!$source) $inputs['fm_status']='unconfirmed';
                $rating=$target??PlayerInitialRatingService::evaluate($inputs,$reference);
                $basis=(float)($columns[$youth?'strength':'w_staerke']??$row[$youth?'strength':'w_staerke']);
                $potential=PlayerPotentialService::initialRating($basis,$inputs,$rating);
                $columns=array_replace($columns,self::initialPotentialColumns($row,$potential));
                $state=self::decode($columns[GamePlayerDevelopmentService::STATE]??($row[GamePlayerDevelopmentService::STATE]??'{}'));
                $state['initial_potential']=$potential;
                $columns[GamePlayerDevelopmentService::STATE]=self::json($state);
            }
            if (!$columns) return false;
            if (isset($columns[GamePlayerDevelopmentService::STATE])) {
                $attributeIssue=self::decode($columns[GamePlayerDevelopmentService::STATE])['attribute_generation_issue']??null;
            }
            self::update($db,$table,$id,$columns);
            return true;
        }
        return false;
    }

    private static function target(DbConnection $db,string $scope,int $id): array {
        $table=match($scope) {'player'=>'spieler','youthplayer'=>'youthplayer',default=>throw new DomainException('Ungültiger Spielertyp.')};
        $row=RmdSpotlightService::query($db,"SELECT * FROM $table WHERE id=? FOR UPDATE",[$id])[0]??null;
        if (!$row) throw new DomainException('Der Spieler ist nicht mehr vorhanden.');
        return [$table,$row];
    }

    public static function columns(array $source,array $row,bool $youth): array {
        $position=$row['position_main']??PlayerAttributeDefinitionService::defaultMainPositionFromGroup(
            $row['position']??'');
        $mapped=FMInsideImportService::mapPublicAttributes(array_map(static fn($v)=>$v['display'],$source['attributes']??[]),$position);
        $columns=array_column($mapped,'value','column');
        if ($source['strength']!==null) $columns[$youth?'strength':'w_staerke']=$source['strength'];
        $min=$source['potential_min']; $max=$source['potential_max'];
        if ($min!==null && $max!==null) {
            $columns['potenzial']=PlayerRatingService::precise(($min+$max)/2);
            $columns['potenzial_band_min']=$min;
            $columns['potenzial_band_max']=$max;
        }
        $columns['fminside_player_id']=$source['id'];
        $columns['fminside_player_url']=$source['url'];
        $columns['fminside_rating']=$source['strength'];
        $columns['fminside_potential']=$columns['potenzial']??null;
        if (!empty($source['attributes'])) {
            $columns['fminside_attributes_json']=self::json(array_map(static fn($v)=>$v['display'],$source['attributes']));
        }
        if (array_key_exists(GamePlayerDevelopmentService::STATE,$row)) {
            $state=json_decode($row[GamePlayerDevelopmentService::STATE]??'{}',true)?:[];
            unset($state['remainders'],$state['strength_fraction'],$state['fm_performance']);
            $state['fm_reference']=['id'=>$source['id'],'edition'=>$source['edition'],'strength'=>$source['strength'],
                'potential_min'=>$min,'potential_max'=>$max];
            $columns[GamePlayerDevelopmentService::STATE]=self::json($state);
        }
        $columns=array_intersect_key($columns,$row);
        if (!$youth && $mapped) {
            $legacy=PlayerAttributeDefinitionService::deriveLegacyStrengthsFromPaRow(array_replace($row,$columns));
            unset($legacy['w_staerke'],$legacy['w_kondition']);
            $columns+=array_intersect_key($legacy,$row);
        }
        return $columns;
    }

    private static function update(DbConnection $db,string $table,int $id,array $columns): void {
        $set=implode(',',array_map(static fn($key)=>"$key=?",array_keys($columns)));
        RmdSpotlightService::query($db,"UPDATE $table SET $set WHERE id=?",array_merge(array_values($columns),[$id]));
    }

    public static function assertPreSeason(DbConnection $db,array $row,bool $youth,bool $allowUnattached=false): void {
        $club=(int)($row[$youth?'team_id':'verein_id']??0);
        $family=$club?RmdSpotlightService::query($db,'SELECT COALESCE(NULLIF(parent_club_id,0),id) AS root FROM verein WHERE id=?',[$club]):[];
        $root=(int)($family[0]['root']??0);
        $played=$root?RmdSpotlightService::query($db,"SELECT G.id FROM spiel G
                JOIN saison S ON S.id=G.saison_id AND S.beendet='0'
                JOIN verein V ON V.id IN (G.home_verein,G.gast_verein)
                WHERE (G.berechnet='1' OR G.minutes>0) AND (V.id=? OR V.parent_club_id=?) LIMIT 1",[$root,$root])
            :(!$allowUnattached || RmdSpotlightService::query($db,"SELECT G.id FROM spiel G JOIN saison S ON S.id=G.saison_id
                WHERE S.beendet='0' AND (G.berechnet='1' OR G.minutes>0) LIMIT 1"));
        if (!getConfig('player_data_engine_allow_preseason_reset',false) || $played) {
            throw new DomainException('Neuinitialisierung setzt den freigegebenen Vorsaisonmodus ohne berechnete Saisonspiele voraus.');
        }
    }

    private static function assertRatingReference(DbConnection $db,int $club,array $part): void {
        $league=CompetitionStrengthService::realCompetitionForClub($db,$club);
        foreach ($part as $item) {
            $reference=$league;
            if (array_key_exists('sample_size',$item['rating'])) {
                if ($item['rating']['squad']!=='first') continue;
                [, $row]=self::target($db,$item['scope'],$item['id']);
                $reference=CompetitionStrengthService::realCompetitionForPlayer($db,$row,$league);
            }
            if (empty($reference['active']) || ($reference['competition_key']??null)!==$item['rating']['league']
                || (int)($reference['version']??0)!==(int)$item['rating']['lqi_version']) {
                throw new DomainException('Die reale Liga oder die LQI-Version hat sich seit der Vorschau geändert.');
            }
        }
    }

    private static function lockRatingMatches(DbConnection $db,int $club,array $items): void {
        $matches=RmdSpotlightService::query($db,"SELECT G.id,G.blocked,G.minutes FROM spiel G
            JOIN verein V ON V.id IN (G.home_verein,G.gast_verein)
            WHERE (V.id=? OR V.parent_club_id=?) AND G.berechnet<>'1' FOR UPDATE",[$club,$club]);
        foreach ($matches as $match) {
            if ((int)$match['blocked']===1 || (int)$match['minutes']>0
                || SpatialMatchRuntimeStore::hasCheckpoint($db,(int)$match['id'])) {
                throw new DomainException('Der Kader ist an einem laufenden Spiel beteiligt.');
            }
        }
        foreach ($items as $item) {
            if ($item['scope']!=='youthplayer') continue;
            $team=$item['club'];
            $due=RmdSpotlightService::query($db,"SELECT id FROM youthmatch WHERE simulated<>'1' AND matchdate<=?
                AND (home_team_id=? OR guest_team_id=?) LIMIT 1 FOR UPDATE",[time()+60,$team,$team]);
            if ($due) throw new DomainException('Für die Jugendmannschaft ist ein Spiel zur Berechnung fällig.');
        }
    }

    private static function attributesDigest(array $row): string {
        $attributes=array_intersect_key($row,AttributeGenerationService::blankAttributes());
        ksort($attributes);
        return hash('sha256',self::json($attributes));
    }

    private static function initialPotentialColumns(array $row,array $potential): array {
        return array_intersect_key(['potenzial'=>$potential['potential'],
            'potenzial_band_min'=>$potential['minimum'],'potenzial_band_max'=>$potential['maximum']],$row);
    }

    public static function ratingItem(DbConnection $db,array $row,array $reference,array $sample,
        bool $fallbackOnly=false,?array $incoming=null,string $squad='first',bool $allowBookValue=false,bool $reset=false): array {
        $id=(int)$row['id'];
        $youth=$squad==='youth';
        $scope=$youth?'youthplayer':'player';
        $strengthKey=$youth?'strength':'w_staerke';
        $team=(int)$row[$youth?'team_id':'verein_id'];
        $tm=(int)($row['transfermarkt_player_id']??0);
        if (!$tm) $tm=(int)(ExternalPlayerIdentityService::byInternal($db,$scope,$id)['tm']??0);
        $name=trim((string)($row['kunstname']??'')) ?: trim(($row['vorname']??$row['firstname']??'').' '.($row['nachname']??$row['lastname']??''));
        $item=null;
        $state=json_decode((string)($row[GamePlayerDevelopmentService::STATE]??''),true)?:[];
        $ratingsRow=array_replace($row,['transfermarkt_player_id'=>$tm]);
        $playerReference=$squad==='first'?CompetitionStrengthService::realCompetitionForPlayer($db,$ratingsRow,$reference):null;
        $input=PlayerInitialRatingService::storedInputs($db,$ratingsRow,$playerReference,$incoming,$allowBookValue,$squad==='first');
        $input['squad']=$squad;
        if ($playerReference && $playerReference['competition_key']!==($reference['competition_key']??null)) {
            $sample=CompetitionStrengthService::ratingSample($db,$playerReference['competition_key']);
        }
        $model=PlayerInitialRatingService::evaluate($input,$playerReference,$squad==='first'?$sample:[]);
        $confirmed=$input['fm_status']==='confirmed' && $model['fm_original']!==null;
        $fallbackYouth = $youth && !$confirmed && $model['fm_original'] === null && $tm > 0
            && !empty($state['initial_rating_birth_verified']) && GamePlayerDevelopmentService::birthday((string)($input['birthday']??''))
            && in_array($state['import_market_value_source'] ?? '', ['transfermarkt','unpublished'], true)
            && $model['age'] >= 14 && $model['age'] <= 19;
        if ($fallbackYouth) {
            $profile = CompetitionStrengthService::forTeam($db,0,$team,'youth');
            $verifiedMarket = ($state['initial_rating_market']['source'] ?? '') === 'Transfermarkt'
                && (int)($state['initial_rating_market']['tm_id'] ?? 0) === $tm
                ? (int)$state['initial_rating_market']['value'] : 0;
            $model['strength'] = CompetitionStrengthService::estimate(array_replace($ratingsRow, [
                'generation_team'=>'youth', 'generation_market_value'=>$verifiedMarket,
            ]), (int)$model['age'], $profile);
            $model['status'] = 'Vorläufige Nachwuchsbewertung';
            $model['sample_reason'] = $profile['source'];
            $model['market_value'] = $verifiedMarket ?: null;
            $model['market_source'] = $verifiedMarket ? 'Transfermarkt' : null;
        }
        if (!$youth && !$confirmed && $model['fm_original']===null && $model['age']>0 && $playerReference) {
            $profile=CompetitionStrengthService::importReference($playerReference['name'],$playerReference['country'],$squad,$playerReference);
            $model['strength']=CompetitionStrengthService::estimate(array_replace($ratingsRow,['generation_team'=>$squad]),(int)$model['age'],$profile);
            $model['sample_reason']=$profile['source'];
        }
        $coverage=['squad'=>$squad,'fm'=>!$confirmed,'market'=>$squad==='first' && $model['market']===null,
            'performance'=>$squad==='first' && $model['performance']===null,'potential'=>$model['potential']===null];
        $protection=InitialRatingProtection::reason($row,$state);
        if ($protection!==null && (!$reset || !empty($state['career_baseline']))) return [null,$protection,$coverage];
        $reason=null;
        if (!AttributeGenerationService::supports($row)) {
            $reason='Attributschema unvollständig';
        } elseif ($squad==='first' && empty($playerReference['active'])) {
            $reason='Aktive reale Ligareferenz des Spielers fehlt';
        } else {
            $supportedFallback=$model['status']==='Vorläufige Ersatzbewertung' && $model['age']>0 && !empty($playerReference['active']);
            if ($fallbackOnly && $confirmed) {
                $reason='Bereits bestätigte FMInside-Ausgangsstärke';
            } elseif (!$confirmed && !$fallbackYouth && !($squad==='first' && $supportedFallback)) {
                $reason=$fallbackOnly?'Ersatzbewertung ohne ausreichende individuelle Daten':'Bestätigte FMInside-Ausgangsstärke fehlt';
            } elseif (!$reset && abs($model['fm_delta']??0)>6 && $model['performance']===null && empty($model['market_date'])) {
                $reason='Gesonderte Prüfung nötig · FMInside '.PlayerRatingService::format($model['fm_original'])
                    .' · Ziel '.PlayerRatingService::format($model['strength']).' · Marktwertkorrektur '
                    .PlayerRatingService::formatChange($model['market_adjustment']).' · Leistungskorrektur '
                    .PlayerRatingService::formatChange($model['performance_adjustment']);
            } else {
                $profile=$reset?InitialRatingProtection::resetProfile($row,$state):$row;
                $generated=AttributeGenerationService::generate($profile,$youth,'calibrate',[],(float)$model['strength'],
                    strtotime($input['as_of'].' UTC'));
                $potential=PlayerPotentialService::initialRating((float)$generated['score'],$input,$model);
                $stats=['previous'=>(float)$row[$strengthKey],'target'=>$model['strength'],'basis'=>$generated['score'],'deviation'=>$generated['deviation'],
                    'fm'=>$model['fm_original'],'league'=>$playerReference['competition_key']??null,'lqi'=>$playerReference['lqi']??null,
                    'mode'=>'calibrate','squad'=>$squad,'version'=>CompetitionStrengthService::RATING_MODEL,'locks'=>$generated['locks'],
                    'lqi_version'=>$playerReference['version']??null,'market'=>$model['market'],'performance'=>$model['performance'],
                    'fm_calibrated'=>$model['fm_calibrated'],'reason'=>$model['status'],'approximate'=>$generated['conflict']]
                    +array_intersect_key($model,array_flip(['competition','sample_size','market_value','market_date','minutes',
                        'market_source','market_book_value','weights','minimum_sample','sample_used','fm_delta','market_signal',
                        'market_trace','sample_reason',
                        'league_adjustment','market_adjustment','performance_adjustment','flags']));
                $stats['requires_review']=abs($model['fm_delta']??0)>6;
                if (!$generated['usable']) {
                    $reason='Ziel '.PlayerRatingService::format($generated['target']).' · erreichbar '.PlayerRatingService::format($generated['score']).' · Attributprofil prüfen';
                } else {
                    $columns=$generated['changes']+[$strengthKey=>$generated['score']]+self::initialPotentialColumns($row,$potential);
                    $stats['potential']=$potential+['previous'=>(float)($row['potenzial']??0)];
                    $source=$input['fm_source'];
                    foreach (['fminside_player_id'=>$source['id']??null,'fminside_player_url'=>$source['url']??null,'fminside_rating'=>$model['fm_original'],
                        'fminside_potential'=>$model['potential']] as $key=>$value) {
                        if (array_key_exists($key,$row) && $value!==null) $columns[$key]=$value;
                    }
                    if ($confirmed && $source) {
                        $state['fm_reference']=array_intersect_key($source,array_flip(['id','edition','strength','potential_min','potential_max']));
                    }
                    if ($protection===null) $state=InitialRatingProtection::updateBaseline($state,$generated['score']);
                    if ($reset) {
                        $stats['development_before_reset']=$protection;
                        $state['initial_rating_reset']=['at'=>time(),'previous'=>(float)$row[$strengthKey],
                            'pending_potential'=>$state['pending_potential']??null];
                        // Absolute forecasts from the old baseline would override the new potential.
                        unset($state['pending_potential']);
                    }
                    $state['initial_rating']=$model+['rated_at'=>time(),'calibration'=>$stats];
                    $state['initial_potential']=$potential;
                    $rowWithState=array_replace($row,[GamePlayerDevelopmentService::STATE=>self::json($state)]);
                    $columns[GamePlayerDevelopmentService::STATE]=AttributeGenerationService::state($rowWithState,$generated,time());
                    $positions=array_unique(array_filter([$row['position_main']??null,$row['position_second']??null,$row['position_third']??null]));
                    $stats['positions_before']=PlayerRatingService::ratingsForPositions($row,$positions);
                    $stats['positions_after']=PlayerRatingService::ratingsForPositions(array_replace($row,$columns),$positions);
                    $item=['scope'=>$scope,'id'=>$id,'name'=>$name,'club'=>$team,'position'=>$row['position_main']??null,'reset_initial'=>$reset,
                        'before'=>array_intersect_key($row,$columns),'after'=>$columns,'rating'=>$stats,
                        'fm_snapshot'=>hash('sha256',self::json($source??[])),
                        'transfermarkt_id'=>$tm,
                        'source_id'=>$source['id']??null,
                        'source_is_incoming'=>$incoming!==null,'resolved_fm_source'=>true,
                        'approved_market_value'=>!empty($model['market_book_value']) && ($model['market_source']??null)==='Freigegebener RMD-Bestandsmarktwert'
                            ? (int)$model['market_value']:null,
                        'attributes_digest'=>self::attributesDigest($row),
                        'styles'=>array_intersect_key($row,array_flip(['ps_1','ps_2','ps_3','position_second','position_third','geburtstag']))];

                }
            }
        }
        return [$item,$reason,$coverage];
    }

    public static function startRatingGroup(DbConnection $db,string $scope,array $selected,int $league,string $country,int $admin,
        bool|array $family=false,bool $allowBookValue=false,bool $reset=false,bool $auditOnly=false): int {
        if (!PlayerRatingService::decimalStorageReady($db)) throw new DomainException('Die Migration für Dezimalstärken fehlt.');
        if (($scope==='league' && $league<1) || ($scope==='country' && $country==='')) {
            throw new DomainException('Bitte eine Liga beziehungsweise Nation auswählen.');
        }
        $selected=array_values(array_unique(array_filter(array_map('intval',$selected))));
        [$filter,$params]=match ($scope) {
            'clubs'=>$selected?['AND V.id IN ('.implode(',',array_fill(0,count($selected),'?')).')',$selected]:['AND 1=0',[]],
            'league'=>['AND V.liga_id=?',[$league]],
            'country'=>['AND L.land=?',[$country]],
            'all'=>['',[]],
            default=>throw new DomainException('Unbekannter Auswahlbereich.'),
        };
        $clubs=RmdSpotlightService::query($db,"SELECT V.id,V.name FROM verein V LEFT JOIN liga L ON L.id=V.liga_id
            WHERE COALESCE(V.parent_club_id,0)=0 AND COALESCE(V.is_reserve,0)=0
            AND COALESCE(V.nationalteam,0)=0 $filter ORDER BY V.id",$params);
        if (!$clubs) throw new DomainException('Keine Vereine für diese Auswahl gefunden.');
        return TrainingCenterService::atomic($db,static function()use($db,$clubs,$admin,$family,$allowBookValue,$reset,$auditOnly) {
            $id=self::savePreview($db,['rating_group'=>$clubs,'family'=>$family,'allow_book_value'=>$allowBookValue,
                'reset_initial'=>$reset,'audit_only'=>$auditOnly,'children'=>[],'cursor'=>0],$admin);
            RmdSpotlightService::query($db,"UPDATE rmd_fm_batch SET status='queued' WHERE id=?",[$id]);
            return $id;
        });
    }

    public static function requiresRatingReview(array $items): bool {
        foreach ($items as $item) {
            if (!empty($item['rating']['requires_review'])) return true;
        }
        return false;
    }

    public static function previewRating(DbConnection $db,int $club,array $ids,int $admin,bool $fallbackOnly=false,
        bool|array $family=false,bool $allowBookValue=false,bool $reset=false,bool $auditOnly=false): int {
        if (!PlayerRatingService::decimalStorageReady($db)) throw new DomainException('Die Migration für Dezimalstärken fehlt.');
        $squads=is_array($family)?array_intersect(['first','reserve','youth'],$family):($family?['first','reserve','youth']:['first']);
        if (!$squads) throw new DomainException('Bitte mindestens einen Kaderbereich auswählen.');
        $preview=CompetitionStrengthService::rateClub($db,$club,false);
        $plan=[];$skipped=[];$before=[];$after=[];
        $counts=['players'=>0,'full'=>0,'partial'=>0,'blocked'=>0,'needs_review'=>0,'fm'=>0,'market'=>0,'performance'=>0,'potential'=>0];
        $missing=['fm'=>0,'market'=>0,'performance'=>0,'potential'=>0];
        $reasons=[];
        $track=static function(?array $item,?string $reason,array $coverage,string $name)use(&$plan,&$skipped,&$counts,&$missing,&$reasons): void {
            $counts['players']++;
            foreach ($missing as $key=>$_) $counts[$key]+=(int)$coverage[$key];
            if ($item) {
                $plan[]=$item;
                $complete=!($coverage['fm'] || $coverage['market'] || $coverage['performance'] || $coverage['potential']);
                $counts[$complete?'full':'partial']++;
                $counts['needs_review']+=(int)!empty($item['rating']['requires_review']);
                if ($coverage['squad']==='first') foreach ($missing as $key=>$_) $missing[$key]+=(int)$coverage[$key];
                return;
            }
            $counts['blocked']++;
            $category=explode(' · ',$reason,2)[0];
            $reasons[$category]=($reasons[$category]??0)+1;
            $skipped[]=['name'=>$name,'reason'=>$reason];
        };
        $selected=array_fill_keys(array_map(static fn($id)=>str_contains((string)$id,':')?(string)$id:'player:'.(int)$id,$ids),true);
        foreach (CompetitionStrengthService::professionalSquad($db,$club) as $row) {
            $id=(int)$row['id'];
            $next=$row;
            $name=trim((string)($row['kunstname']??'')) ?: trim($row['vorname'].' '.$row['nachname']);
            if (in_array('first',$squads,true) && (!$selected || isset($selected['player:'.$id]))) {
                [$item,$reason,$coverage]=self::ratingItem($db,$row,$preview['reference']??[],$preview['sample'],$fallbackOnly,null,'first',$allowBookValue,$reset);
                $track($item,$reason,$coverage,$name);
                if ($item) $next=array_replace($row,$item['after']);
            }
            $position=($row['position_main']??'')?:PlayerAttributeDefinitionService::defaultMainPositionFromGroup($row['position']??'');
            $before[]=array_replace($row,['rating'=>(float)$row['w_staerke'],'position_main'=>$position]);
            $after[]=array_replace($next,['rating'=>(float)$next['w_staerke'],'position_main'=>$position]);
        }
        if (array_intersect(['reserve','youth'],$squads)) foreach (FMInsideClubWorkflow::existingTargets($db,$club) as $candidate) {
            $row=$candidate['row'];
            $youth=$candidate['scope']==='youthplayer';
            if (!$youth && (int)$row['verein_id']===$club) continue;
            $squad=$youth?'youth':'reserve';
            if (!in_array($squad,$squads,true)
                || ($family!==true && $selected && !isset($selected[$candidate['scope'].':'.$candidate['id']]))) continue;
            [$item,$reason,$coverage]=self::ratingItem($db,$row,$preview['reference']??[],$preview['sample'],false,null,$squad,false,$reset);
            $track($item,$reason,$coverage,$candidate['name']);
        }
        $professional=array_filter($plan,static fn($item)=>$item['rating']['squad']==='first');
        $deltas=array_map(static fn($item)=>['name'=>$item['name'],'delta'=>PlayerRatingService::precise(
            $item['rating']['basis']-$item['rating']['previous'])],$professional);
        return self::savePreview($db,['audit_only'=>$auditOnly,'rating'=>['club'=>$club,'name'=>$preview['club']['name'],'skipped'=>$skipped,
            'reset_initial'=>$reset,'coverage'=>$counts,'blocked_reasons'=>$reasons,'reference_status'=>$preview['reference_status'],
            'version'=>CompetitionStrengthService::RATING_MODEL,'real_league'=>$preview['reference']['name']??null,
            'rated_first'=>count($professional),'missing'=>$missing,'extremes'=>CompetitionStrengthService::ratingExtremes($deltas),
            'requires_review'=>self::requiresRatingReview($plan),
            'before'=>CompetitionStrengthService::ratingSquadSummary($before),'after'=>CompetitionStrengthService::ratingSquadSummary($after)],
            'initialization'=>$plan],$admin);
    }

    public static function previewInitialization(DbConnection $db,array $ids,int $admin): int {
        $plan=[];
        $ids=array_unique($ids);
        if (!$ids || count($ids)>50) throw new DomainException('Bitte 1 bis 50 Spieler auswählen.');
        sort($ids,SORT_STRING);
        foreach ($ids as $identity) {
            if (!preg_match('/^(player|youthplayer):([1-9]\d*)$/D',$identity,$m)) throw new DomainException('Ungültige Spielerauswahl.');
            $scope=$m[1]; $id=(int)$m[2];
            $candidate=ExternalPlayerIdentityService::byInternal($db,$scope,$id);
            $source=$candidate?self::linkedSource($db,$candidate['tm']):null;
            if (!$source || $source['strength']===null) throw new DomainException('Eine eindeutige Quellstärke fehlt für '.$identity.'.');
            $row=$candidate['row'];
            $youth=$scope==='youthplayer';
            self::assertPreSeason($db,$row,$youth);
            if (!PlayerRatingService::decimalStorageReady($db)) throw new DomainException('Die Migration für Dezimalstärken fehlt.');
            $team=(int)($row[$youth?'team_id':'verein_id']??0);
            $club=RmdSpotlightService::query($db,'SELECT parent_club_id,is_reserve FROM verein WHERE id=?',[$team])[0]??[];
            $squad=$youth?'youth':(!empty($club['parent_club_id']) || !empty($club['is_reserve'])?'reserve':'first');
            $reference=$squad==='first'?CompetitionStrengthService::realCompetitionForClub($db,$team):null;
            $sample=!empty($reference['active'])?CompetitionStrengthService::ratingSample($db,$reference['competition_key']):[];
            [$item,$reason]=self::ratingItem($db,$row,$reference??[],$sample,false,null,$squad);
            if (!$item) throw new DomainException($candidate['name'].' · '.$reason);
            $plan[]=$item+['preseason'=>true];
        }
        return self::savePreview($db,['initialization'=>$plan],$admin);
    }

    private static function applyInitialization(DbConnection $db,array $plan,bool $reverse=false): void {
        foreach ($plan['initialization'] as $item) {
            [$table,$row]=self::target($db,$item['scope'],$item['id']);
            $youth=$item['scope']==='youthplayer';
            if (!isset($item['rating']) || !empty($item['preseason'])) self::assertPreSeason($db,$row,$youth);
            if (!$reverse && !empty($item['preseason'])) self::assertRatingReference($db,$item['club'],[$item]);
            if ((int)($row[$youth?'team_id':'verein_id']??0)!==$item['club'] || ($row['position_main']??null)!==$item['position']) {
                throw new DomainException('Verein oder Position hat sich seit der Vorschau geändert.');
            }
            if (!$reverse && isset($item['rating'])) {
                $state=json_decode((string)($row[GamePlayerDevelopmentService::STATE]??''),true)?:[];
                if ((empty($item['reset_initial']) || !empty($state['career_baseline']))
                    && ($reason=InitialRatingProtection::reason($row,$state))!==null) {
                    throw new DomainException($item['name'].' · '.$reason);
                }
                $tm=(int)($row['transfermarkt_player_id']??0);
                if (!$tm) $tm=(int)(ExternalPlayerIdentityService::byInternal($db,$item['scope'],$item['id'])['tm']??0);
                $source=!empty($item['resolved_fm_source'])
                    ?PlayerInitialRatingService::fmSource($db,array_replace($row,['transfermarkt_player_id'=>$tm]))
                    :self::linkedSource($db,$item['transfermarkt_id']);
                if (!$tm && !empty($item['source_is_incoming']) && !empty($item['source_id'])) {
                    $source=self::latest($db,$item['source_id']);
                }
                if (isset($item['approved_market_value']) && (int)($row['marktwert']??0)!==$item['approved_market_value']) {
                    throw new DomainException('Der freigegebene Bestandsmarktwert wurde seit der Vorschau geändert.');
                }
                if ($tm!==$item['transfermarkt_id']
                    || array_intersect_key($row,$item['styles'])!=$item['styles']
                    || (isset($item['attributes_digest']) && self::attributesDigest($row)!==$item['attributes_digest'])
                    || (!empty($item['source_is_incoming'])
                        ? ($source['id']??null)!==($item['source_id']??null)
                        : hash('sha256',self::json($source??[]))!==$item['fm_snapshot'])) {
                    throw new DomainException('Spielerprofil oder Bewertungsquelle hat sich seit der Vorschau geändert.');
                }
            }
            $old=$item[$reverse?'after':'before']; $next=$item[$reverse?'before':'after'];
            foreach ($old as $key=>$value) {
                $current=$row[$key]??null;
                if ($current!==null && $value!==null && in_array($key,[GamePlayerDevelopmentService::STATE,'fminside_attributes_json'],true)) {
                    if (json_decode((string)$current,true)==json_decode((string)$value,true)) continue;
                }
                if (is_numeric($current) && is_numeric($value) && (float)$current===(float)$value) continue;
                if ($current===null ? $value!==null : $value===null || (string)$current!==(string)$value) {
                    throw new DomainException('Spielwerte wurden inzwischen geändert. Der Lauf bleibt unverändert.');
                }
            }
            self::update($db,$table,$item['id'],$next);
        }
    }

    private static function bindLocalFmReference(DbConnection $db,array $target,array $source): void {
        $scope=$target['scope'];
        $id=(int)$target['id'];
        [$table,$row]=self::target($db,$scope,$id);
        $fmId=(string)$source['id'];
        if (self::transfermarktLink($db,$fmId) || !array_key_exists('fminside_player_id',$row)
            || (!empty($row['fminside_player_id']) && (string)$row['fminside_player_id']!==$fmId)) {
            throw new DomainException('Die FMInside-Identität ist bereits anderweitig verknüpft oder kann nicht gespeichert werden.');
        }
        foreach (['spieler','youthplayer'] as $candidate) {
            if (!RmdSpotlightService::query($db,"SHOW COLUMNS FROM $candidate LIKE 'fminside_player_id'")) continue;
            if (RmdSpotlightService::query($db,"SELECT id FROM $candidate WHERE fminside_player_id=? AND (?=0 OR id<>?) LIMIT 1",
                [$fmId,(int)($candidate===$table),$id])) throw new DomainException('Die FMInside-ID ist bereits einem anderen Spieler zugeordnet.');
        }
        $values=array_intersect_key(['fminside_player_id'=>$fmId,'fminside_player_url'=>$source['url']],$row);
        self::update($db,$table,$id,$values);
        self::storeFullName($db,$target,$source);
    }

    public static function rollback(DbConnection $db,int $batch,int $admin): void {
        TrainingCenterService::atomic($db,static function()use($db,$batch,$admin) {
            $row=RmdSpotlightService::query($db,'SELECT * FROM rmd_fm_batch WHERE id=? FOR UPDATE',[$batch])[0]??null;
            $plan=$row?self::decode($row['changes_json']):[];
            $partial=isset($plan['rating']) && in_array($row['status']??'',['queued','running'],true);
            if ((!$partial && ($row['status']??'')!=='completed') || !isset($plan['initialization'])) {
                throw new DomainException('Dieser Lauf enthält keine rücksetzbare Neuinitialisierung.');
            }
            $applied=$partial?array_slice($plan['initialization'],0,(int)($plan['cursor']??0)):$plan['initialization'];
            if ($applied && isset($plan['rating'])) self::lockRatingMatches($db,(int)$plan['rating']['club'],$applied);
            self::applyInitialization($db,['initialization'=>$applied],true);
            $plan['rollback_by']=$admin;
            RmdSpotlightService::query($db,"UPDATE rmd_fm_batch SET status='reverted',changes_json=?,updated_at=? WHERE id=?",
                [self::json($plan),time(),$batch]);
        });
    }
}

