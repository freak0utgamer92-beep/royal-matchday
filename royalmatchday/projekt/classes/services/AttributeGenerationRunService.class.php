<?php

final class AttributeGenerationRunService {
    private const SIZE=20;
    private const TABLE='rmd_attribute_generation_item';
    public const SQUADS=['first'=>'Profis','reserve'=>'Reserve','youth'=>'Jugend'];

    public static function clubs(DbConnection $db): array {
        return RmdSpotlightService::query($db,"SELECT V.id,V.name,V.bild,L.name AS league,L.land,
            COALESCE(S.first_count,0) AS first_count,COALESCE(S.reserve_count,0) AS reserve_count,
            COALESCE(Y.player_count,0) AS youth_count
            FROM verein V LEFT JOIN liga L ON L.id=V.liga_id
            LEFT JOIN (SELECT COALESCE(NULLIF(T.parent_club_id,0),T.id) AS club,
                SUM(T.parent_club_id IS NULL OR T.parent_club_id=0) AS first_count,
                SUM(COALESCE(T.parent_club_id,0)>0) AS reserve_count
                FROM spieler P JOIN verein T ON T.id=P.verein_id WHERE P.status='1' GROUP BY club) S ON S.club=V.id
            LEFT JOIN (SELECT COALESCE(NULLIF(T.parent_club_id,0),T.id) AS club,COUNT(*) AS player_count
                FROM youthplayer P JOIN verein T ON T.id=P.team_id GROUP BY club) Y ON Y.club=V.id
            WHERE COALESCE(V.parent_club_id,0)=0 AND COALESCE(V.is_reserve,0)=0
                AND COALESCE(V.nationalteam,0)=0 ORDER BY V.name,V.id");
    }

    public static function startClub(DbConnection $db,int $club,int $admin): int {
        return ExternalPlayerIdentityService::lock($db,static function()use($db,$club,$admin) {
            return TrainingCenterService::atomic($db,static function()use($db,$club,$admin) {
                $team=RmdSpotlightService::query($db,"SELECT id FROM verein WHERE id=? AND COALESCE(parent_club_id,0)=0
                    AND COALESCE(is_reserve,0)=0 AND COALESCE(nationalteam,0)=0 FOR UPDATE",[$club])[0]??null;
                if (!$team) throw new DomainException('Bitte einen bestehenden Verein auswählen.');
                $active=RmdSpotlightService::query($db,"SELECT id,admin_id FROM rmd_fm_batch WHERE status IN ('ag_club','ag_revert')
                    AND JSON_UNQUOTE(JSON_EXTRACT(changes_json,'$.club'))=? AND JSON_UNQUOTE(JSON_EXTRACT(changes_json,'$.kind'))='club_attributes'
                    ORDER BY id DESC LIMIT 1",[(string)$club])[0]??null;
                if ($active) {
                    if ((int)$active['admin_id']===$admin) return (int)$active['id'];
                    throw new DomainException('Für diesen Verein läuft bereits eine Generierung oder Wiederherstellung.');
                }
                $batch=PlayerDataEngineService::savePreview($db,['kind'=>'club_attributes','club'=>$club,'at'=>time()],$admin);
                foreach (['player'=>['spieler','verein_id'],'youthplayer'=>['youthplayer','team_id']] as $scope=>[$table,$column]) {
                    $squad=$scope==='player'?"IF(V.id=?,'first','reserve')":"'youth'";
                    $activePlayer=$scope==='player'?" AND P.status='1'":'';
                    $args=$scope==='player'?[$batch,$scope,$club,$club,$club]:[$batch,$scope,$club,$club];
                    RmdSpotlightService::query($db,"INSERT INTO ".self::TABLE." (batch_id,scope,player_id,status,proposal)
                        SELECT ?,?,P.id,'queued',JSON_OBJECT('squad',$squad,'team',V.id)
                        FROM $table P JOIN verein V ON P.$column=V.id WHERE (V.id=? OR V.parent_club_id=?)$activePlayer",$args);
                }
                $count=(int)(RmdSpotlightService::query($db,'SELECT COUNT(*) AS n FROM '.self::TABLE.' WHERE batch_id=?',[$batch])[0]['n']??0);
                if (!$count) throw new DomainException('Dieser Verein hat keine Spieler in seinen Kadern.');
                self::status($db,$batch,'ag_club');
                return $batch;
            });
        });
    }

    public static function overview(DbConnection $db,int $id): array {
        $rows=RmdSpotlightService::query($db,"SELECT JSON_UNQUOTE(JSON_EXTRACT(proposal,'$.squad')) AS squad,status,COUNT(*) AS n
            FROM ".self::TABLE." WHERE batch_id=? GROUP BY squad,status",[$id]);
        $counts=[];
        foreach ($rows as $row) $counts[$row['squad']??'first'][$row['status']]=(int)$row['n'];
        return $counts;
    }

    public static function problems(DbConnection $db,int $id): array {
        return RmdSpotlightService::query($db,"SELECT player_id,proposal FROM ".self::TABLE."
            WHERE batch_id=? AND status IN ('conflict','stale','undo_conflict') ORDER BY scope,player_id LIMIT 20",[$id]);
    }

    public static function recentClub(DbConnection $db,int $admin): ?array {
        return RmdSpotlightService::query($db,"SELECT * FROM rmd_fm_batch WHERE admin_id=?
            AND JSON_UNQUOTE(JSON_EXTRACT(changes_json,'$.kind'))='club_attributes'
            ORDER BY status IN ('ag_club','ag_revert') DESC,id DESC LIMIT 1",[$admin])[0]??null;
    }

    public static function ready(DbConnection $db): bool {
        return PlayerDataEngineService::ready($db) && (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE '".self::TABLE."'");
    }

    public static function create(DbConnection $db,array $post,int $admin): int {
        $mode=(string)($post['ag_mode']??'analysis');
        if (!isset(AttributeGenerationService::MODES[$mode])) throw new DomainException('Bitte einen gültigen Modus auswählen.');
        $scope=(string)($post['ag_scope']??'');
        $squads=array_values(array_intersect(['first','reserve','youth'],(array)($post['ag_squad']??[])));
        if (!$squads || !in_array($scope,['world','country','league','club','player'],true)) throw new DomainException('Bitte einen Bereich und mindestens eine Mannschaft auswählen.');
        $filter=['scope'=>$scope,'squads'=>$squads,'quality'=>(string)($post['ag_quality']??'all')];
        if (!in_array($filter['quality'],['all','empty','incomplete','unusual'],true)) throw new DomainException('Ungültiger Qualitätsfilter.');
        if ($scope==='country') {
            $filter['country']=trim((string)($post['ag_country']??''));
            if ($filter['country']==='' || strlen($filter['country'])>80) throw new DomainException('Bitte ein Land auswählen.');
        }
        if (in_array($scope,['league','club','player'],true)) {
            $filter['target']=(int)($post['ag_target']??0);
            if ($filter['target']<1) throw new DomainException('Bitte die zugehörige ID eingeben.');
        }
        if ($scope==='player' && in_array('youth',$squads,true) && count($squads)>1) {
            throw new DomainException('Für eine einzelne Spieler-ID bitte entweder Jugend oder Profis und Reserve auswählen.');
        }
        $plan=['kind'=>'attribute_generation','mode'=>$mode,'filter'=>$filter,'scope'=>'player','cursor'=>0,'at'=>time()];
        return ExternalPlayerIdentityService::lock($db,static function()use($db,$plan,$admin) {
            $busy=RmdSpotlightService::query($db,"SELECT id FROM rmd_fm_batch WHERE admin_id=? AND status IN ('ag_scan','ag_ready','ag_apply','ag_revert')
                AND JSON_UNQUOTE(JSON_EXTRACT(changes_json,'$.mode'))=? AND JSON_EXTRACT(changes_json,'$.filter')=CAST(? AS JSON) LIMIT 1",
                [$admin,$plan['mode'],self::json($plan['filter'])])[0]??null;
            if ($busy) return (int)$busy['id'];
            $id=PlayerDataEngineService::savePreview($db,$plan,$admin);
            self::status($db,$id,'ag_scan');
            return $id;
        });
    }

    public static function batch(DbConnection $db,int $id,int $admin): ?array {
        return RmdSpotlightService::query($db,"SELECT * FROM rmd_fm_batch WHERE id=? AND admin_id=? AND LEFT(status,3)='ag_'",[$id,$admin])[0]??null;
    }

    public static function process(DbConnection $db, int $id=0): int {
        if (!self::ready($db)) return 0;
        return TrainingCenterService::atomic($db,static function()use($db,$id) {
            $batch=RmdSpotlightService::query($db,"SELECT * FROM rmd_fm_batch WHERE status IN ('ag_club','ag_scan','ag_apply','ag_revert')
                AND (?=0 OR id=?) ORDER BY status='ag_club' DESC,updated_at,id LIMIT 1 FOR UPDATE SKIP LOCKED",[$id,$id])[0]??null;
            if (!$batch) return 0;
            $plan=PlayerDataEngineService::decode($batch['changes_json']);
            if ($batch['status']==='ag_club') return self::generateClubPart($db,(int)$batch['id'],$plan);
            if ($batch['status']==='ag_scan') return self::scan($db,(int)$batch['id'],$plan);
            return self::writePart($db,(int)$batch['id'],$batch['status']==='ag_revert');
        });
    }

    private static function generateClubPart(DbConnection $db,int $id,array $plan): int {
        $items=RmdSpotlightService::query($db,"SELECT scope,player_id,proposal FROM ".self::TABLE."
            WHERE batch_id=? AND status='queued'
            ORDER BY FIELD(JSON_UNQUOTE(JSON_EXTRACT(proposal,'$.squad')),'first','reserve','youth'),player_id LIMIT 12",[$id]);
        $profiles=[];
        foreach ($items as $item) {
            $scope=$item['scope'];$player=(int)$item['player_id'];
            $proposal=PlayerDataEngineService::decode($item['proposal']);
            $youth=$scope==='youthplayer';
            $table=$youth?'youthplayer':'spieler';
            $club=$youth?'team_id':'verein_id';
            $row=RmdSpotlightService::query($db,"SELECT * FROM $table WHERE id=? FOR UPDATE",[$player])[0]??[];
            $proposal['name']=trim(($row['vorname']??$row['firstname']??'').' '.($row['nachname']??$row['lastname']??''));
            try {
                if ((int)($row[$club]??0)!==(int)$proposal['team'] || (!$youth && (string)$row['status']!=='1')) {
                    throw new DomainException('Der Spieler gehört inzwischen zu einem anderen Kader.');
                }
                if (!AttributeGenerationService::supports($row)) {
                    throw new DomainException('In der Spielertabelle fehlen benötigte Attribut- oder Metadatenfelder.');
                }
                $target=(float)($row[$youth?'strength':'w_staerke']??0);
                if ($target<1 || $target>100) throw new DomainException('Die gespeicherte Spielerstärke liegt außerhalb von 1 bis 100.');
                $team=(int)$proposal['team'];$squad=$proposal['squad'];
                if (!isset($profiles[$team][$squad])) {
                    $liga=(int)(RmdSpotlightService::query($db,'SELECT liga_id FROM verein WHERE id=?',[$team])[0]['liga_id']??0);
                    $profiles[$team][$squad]=CompetitionStrengthService::forTeam($db,$liga,$team,$squad);
                }
                $tm=(int)($row['transfermarkt_player_id']??0);
                $context=$row+['generation_team'=>$squad,'generation_competition'=>$profiles[$team][$squad],
                    'generation_observations'=>AttributeGenerationService::storedObservations($db,$tm)];
                $source=$tm?PlayerDataEngineService::linkedSource($db,$tm)??[]:[];
                $result=AttributeGenerationService::generate($context,$youth,'club',AttributeGenerationService::original($row,$source),$target,$plan['at']);
                if ($result['conflict']) {
                    throw new DomainException('Zielstärke '.$target.' · berechnet '.$result['score'].'. '.implode(' ',array_filter(
                        $result['flags'],static fn(string $flag):bool=>!str_contains($flag,' fehlt ') && !str_starts_with($flag,'Zielstärke '))));
                }
                $columns=$result['changes']+[GamePlayerDevelopmentService::STATE=>AttributeGenerationService::state($row,$result,$plan['at'])];
                $proposal['before']=self::snapshot($row,array_keys($columns));
                $proposal['written']=$columns;
                $proposal['club_run']=true;
                $set=implode(',',array_map(static fn(string $key):string=>"$key=?",array_keys($columns)));
                RmdSpotlightService::query($db,"UPDATE $table SET $set WHERE id=?",array_merge(array_values($columns),[$player]));
                $status='applied';
            } catch (DomainException $error) {
                $proposal['error']=$error->getMessage();
                $status='conflict';
            } catch (mysqli_sql_exception $error) {
                if (!in_array($error->getCode(),[1264,1366,1406],true)) throw $error;
                error_log('RMD Attributgenerator · Lauf '.$id.' · '.$scope.' #'.$player.' · '.$error->getMessage());
                unset($proposal['before'],$proposal['written']);
                $proposal['error']='Die Datenbank konnte die Attributwerte dieses Spielers nicht speichern. Details stehen im Fehlerprotokoll.';
                $status='conflict';
            }
            self::saveItem($db,$id,$scope,$player,$status,$proposal);
        }
        $pending=RmdSpotlightService::query($db,"SELECT 1 FROM ".self::TABLE." WHERE batch_id=? AND status='queued' LIMIT 1",[$id]);
        self::status($db,$id,$pending?'ag_club':'ag_done');
        return count($items);
    }

    private static function scan(DbConnection $db,int $id,array $plan): int {
        $scope=$plan['scope'];
        $youth=$scope==='youthplayer';
        $table=$youth?'youthplayer':'spieler';
        $club=$youth?'team_id':'verein_id';
        $filter=$plan['filter'];$checks=['P.id>?'];$args=[(int)$plan['cursor']];
        if (!$youth) $checks[]="P.status='1'";
        $reserve="(COALESCE(V.is_reserve,0)=1 OR COALESCE(V.parent_club_id,0)>0)";
        $senior=array_intersect($filter['squads'],['first','reserve']);
        if (($youth && !in_array('youth',$filter['squads'],true)) || (!$youth && !$senior)) $checks[]='1=0';
        elseif (!$youth && count($senior)===1) $checks[]=in_array('reserve',$senior,true)?$reserve:"NOT $reserve";
        $filterColumn=['country'=>'L.land','league'=>'L.id','club'=>'COALESCE(NULLIF(V.parent_club_id,0),V.id)','player'=>'P.id'][$filter['scope']]??null;
        if ($filterColumn) {
            $checks[]=$filterColumn.'=?';
            $args[]=$filter['country']??$filter['target'];
        }
        $team=$youth?"'youth'":"CASE WHEN $reserve THEN 'reserve' ELSE 'first' END";
        $rows=RmdSpotlightService::query($db,"SELECT P.*,$team AS generation_team,V.name AS generation_club,V.bild AS generation_logo,
            L.id AS generation_league FROM $table P LEFT JOIN verein V ON P.$club=V.id LEFT JOIN liga L ON L.id=V.liga_id WHERE ".
            implode(' AND ',$checks).' ORDER BY P.id LIMIT '.self::SIZE,$args);
        $profiles=[];
        foreach ($rows as $row) {
            $plan['cursor']=(int)$row['id'];
            if (!AttributeGenerationService::supports($row)) continue;
            $teamId=(int)($row[$club]??0);
            $row['generation_competition']=$profiles[$teamId]??=CompetitionStrengthService::forTeam(
                $db,(int)($row['generation_league']??0),$teamId,$row['generation_team']);
            $row['generation_observations']=AttributeGenerationService::storedObservations($db,(int)($row['transfermarkt_player_id']??0));
            $original=AttributeGenerationService::original($row);
            if (empty($original) && !empty($row['transfermarkt_player_id'])) {
                $source=PlayerDataEngineService::linkedSource($db,(int)$row['transfermarkt_player_id'])??[];
                $original=AttributeGenerationService::original($row,$source);
                if (isset($source['strength'],$source['id'])) {
                    $row['generation_fm_strength']=$source['strength'];
                }
            }
            $analysis=AttributeGenerationService::generate($row,$youth,'analysis',$original,null,$plan['at']);
            $fields=array_keys($analysis['origins']);
            $known=count($analysis['values']);
            $matches=match($filter['quality']) {
                'empty'=>$known===0,
                'incomplete'=>$known>0 && $known<count($fields),
                'unusual'=>true,
                default=>true,
            };
            if (!$matches) continue;
            $result=$plan['mode']==='analysis'?$analysis:AttributeGenerationService::generate($row,$youth,$plan['mode'],$original,null,$plan['at']);
            $status=$plan['mode']==='analysis'?'analysis':($result['conflict']?'conflict':($result['changes']?'pending':'unchanged'));
            $snapshot=self::snapshot($row,$fields);
            $proposal=['result'=>$result,'before'=>$snapshot,'name'=>trim(($row['vorname']??$row['firstname']??'').' '.($row['nachname']??$row['lastname']??'')),
                'picture'=>$row['picture']??'','club'=>$row['generation_club'],'logo'=>$row['generation_logo'],'at'=>$plan['at'],
                'analysis_flags'=>$analysis['flags']];
            $profile=$analysis['values'];ksort($profile);
            $hash=$known>=8?hash('sha256',self::json($profile)):null;
            RmdSpotlightService::query($db,'INSERT INTO '.self::TABLE.' (batch_id,scope,player_id,status,proposal,profile_hash)
                VALUES(?,?,?,?,?,?)',[$id,$scope,$plan['cursor'],$status,self::json($proposal),$hash]);
        }
        $status='ag_scan';
        if (count($rows)<self::SIZE) {
            if ($youth) {
                self::checkDuplicates($db,$id,$filter['quality']==='unusual');
                $status='ag_ready';
            }
            else {$plan['scope']='youthplayer';$plan['cursor']=0;}
        }
        RmdSpotlightService::query($db,'UPDATE rmd_fm_batch SET status=?,changes_json=?,updated_at=? WHERE id=?',
            [$status,self::json($plan),time(),$id]);
        return count($rows);
    }

    private static function checkDuplicates(DbConnection $db,int $id,bool $onlyUnusual): void {
        RmdSpotlightService::query($db,'UPDATE '.self::TABLE.' AS I JOIN (
            SELECT profile_hash FROM '.self::TABLE." WHERE batch_id=? AND profile_hash IS NOT NULL GROUP BY profile_hash HAVING COUNT(*)>1
            ) AS D ON D.profile_hash=I.profile_hash SET I.proposal=JSON_SET(I.proposal,'$.duplicate_profile',TRUE) WHERE I.batch_id=?",[$id,$id]);
        if ($onlyUnusual) RmdSpotlightService::query($db,'DELETE FROM '.self::TABLE." WHERE batch_id=?
            AND JSON_EXTRACT(proposal,'$.duplicate_profile') IS NULL
            AND JSON_LENGTH(JSON_EXTRACT(proposal,'$.analysis_flags'))=0",[$id]);
    }

    private static function snapshot(array $row,array $fields): array {
        $fields=array_merge($fields,['w_staerke','strength','potenzial','position_main','position_second','position_third',
            'verein_id','team_id','geburtstag','groesse','starker_fuss',GamePlayerDevelopmentService::STATE]);
        return array_intersect_key($row,array_flip($fields));
    }

    public static function decide(DbConnection $db,int $id,int $admin,string $action,array $post): void {
        TrainingCenterService::atomic($db,static function()use($db,$id,$admin,$action,$post) {
            $batch=RmdSpotlightService::query($db,'SELECT * FROM rmd_fm_batch WHERE id=? AND admin_id=? FOR UPDATE',[$id,$admin])[0]??null;
            if (!$batch || !str_starts_with($batch['status'],'ag_')) throw new DomainException('Der Generatorlauf ist nicht verfügbar.');
            $plan=PlayerDataEngineService::decode($batch['changes_json']);
            if ($action==='cancel' && in_array($batch['status'],['ag_ready','ag_scan'],true)) {
                self::status($db,$id,'ag_cancelled');
                return;
            }
            if ($action==='edit' && $batch['status']==='ag_ready' && $plan['mode']!=='analysis') {
                self::edit($db,$id,$post);
                return;
            }
            if (($post['ag_confirm']??'')!=='1') throw new DomainException('Bitte die Änderung ausdrücklich bestätigen.');
            if ($action==='approve' && $batch['status']==='ag_ready' && $plan['mode']!=='analysis') {
                if (!getConfig('player_data_engine_allow_preseason_reset',false)) throw new DomainException('Die Vorsaison-Freigabe für Spielerwerte fehlt.');
                self::status($db,$id,'ag_apply');
            } elseif ($action==='revert' && $batch['status']==='ag_done') {
                if (($plan['kind']??'')==='club_attributes') {
                    $club=(int)$plan['club'];
                    RmdSpotlightService::query($db,'SELECT id FROM verein WHERE id=? FOR UPDATE',[$club]);
                    $newer=RmdSpotlightService::query($db,"SELECT id FROM rmd_fm_batch WHERE id>?
                        AND status IN ('ag_club','ag_done','ag_revert')
                        AND JSON_UNQUOTE(JSON_EXTRACT(changes_json,'$.club'))=?
                        AND JSON_UNQUOTE(JSON_EXTRACT(changes_json,'$.kind'))='club_attributes' LIMIT 1",[$id,(string)$club]);
                    if ($newer) throw new DomainException('Für diesen Verein gibt es einen neueren Lauf. Verwende dessen Wiederherstellungspunkt.');
                }
                self::status($db,$id,'ag_revert');
            } else throw new DomainException('Dieser Lauf kann in seinem aktuellen Status nicht geändert werden.');
        });
    }

    private static function edit(DbConnection $db,int $id,array $post): void {
        $scope=(string)($post['ag_item_scope']??'');$player=(int)($post['ag_item_id']??0);
        $item=RmdSpotlightService::query($db,'SELECT * FROM '.self::TABLE.' WHERE batch_id=? AND scope=? AND player_id=?',
            [$id,$scope,$player])[0]??null;
        if (!$item || !in_array($item['status'],['pending','conflict','skipped','unchanged'],true)) throw new DomainException('Der Vorschlag ist nicht bearbeitbar.');
        $proposal=PlayerDataEngineService::decode($item['proposal']);
        $result=&$proposal['result'];
        $base=$proposal['initial_changes']??$result['changes'];
        $proposal['initial_changes']=$base;
        $result['changes']=[];
        $values=array_replace($proposal['before'],$base);
        $keep=(array)($post['ag_keep']??[]);
        $custom=(array)($post['ag_custom']??[]);
        foreach ($base as $field=>$value) {
            if (!isset($keep[$field])) {
                $values[$field]=$proposal['before'][$field];
                $result['origins'][$field]='Bestand';
                continue;
            }
            if (isset($custom[$field]) && trim((string)$custom[$field])!=='') {
                $value=filter_var($custom[$field],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>99]]);
                if ($value===false || ($result['origins'][$field]??'')==='FMInside') throw new DomainException('Eigene Werte müssen zwischen 1 und 99 liegen. Originale bleiben geschützt.');
                $result['origins'][$field]='Manuell';
                $result['locks'][]=$field;
            }
            $values[$field]=$value;
            if ((int)$proposal['before'][$field]!==$value) $result['changes'][$field]=$value;
        }
        $result['locks']=array_values(array_unique($result['locks']));
        $result['values']=array_intersect_key($values,$result['origins']);
        $result['score']=PlayerRatingService::score($values,$result['position']);
        $result['deviation']=PlayerRatingService::precise($result['score']-$result['target']);
        $result['conflict']=abs($result['deviation'])>.1 || count(array_unique($result['values']))<2;
        $status=!empty($post['ag_exclude'])?'skipped':($result['conflict']?'conflict':($result['changes']?'pending':'unchanged'));
        self::saveItem($db,$id,$scope,$player,$status,$proposal);
    }

    private static function writePart(DbConnection $db,int $id,bool $reverse): int {
        $items=RmdSpotlightService::query($db,'SELECT * FROM '.self::TABLE.' WHERE batch_id=? AND status=? ORDER BY scope,player_id LIMIT '.self::SIZE,
            [$id,$reverse?'applied':'pending']);
        foreach ($items as $item) {
            $scope=$item['scope'];$player=(int)$item['player_id'];$proposal=PlayerDataEngineService::decode($item['proposal']);
            $status=$reverse?'restored':'applied';
            try { self::writeItem($db,$scope,$player,$proposal,$reverse); }
            catch (DomainException $error) {
                $status=$reverse?'undo_conflict':'stale';
                $proposal['error']=$error->getMessage();
            }
            self::saveItem($db,$id,$scope,$player,$status,$proposal);
        }
        self::status($db,$id,count($items)<self::SIZE?($reverse?'ag_reverted':'ag_done'):($reverse?'ag_revert':'ag_apply'));
        return count($items);
    }

    private static function writeItem(DbConnection $db,string $scope,int $player,array &$proposal,bool $reverse): void {
        $youth=$scope==='youthplayer';
        $table=$youth?'youthplayer':'spieler';
        $row=RmdSpotlightService::query($db,"SELECT * FROM $table WHERE id=? FOR UPDATE",[$player])[0]??null;
        if (!$row) throw new DomainException('Spieler nicht mehr vorhanden.');
        if (empty($proposal['club_run'])) PlayerDataEngineService::assertPreSeason($db,$row,$youth,true);
        $before=$proposal['before'];
        $result=$proposal['result']??[];
        $expected=$reverse?array_replace($before,$proposal['written']):$before;
        foreach ($expected as $key=>$value) {
            $current=$row[$key]??null;
            $same=$key===GamePlayerDevelopmentService::STATE
                ?json_decode((string)$current,true)==json_decode((string)$value,true)
                :($current===null?$value===null:$value!==null && (string)$current===(string)$value);
            if (!$same) throw new DomainException('Spielerdaten wurden seit der Vorschau beziehungsweise Übernahme geändert.');
        }
        if ($reverse) $columns=array_intersect_key($before,$proposal['written']);
        else {
            if ($result['conflict']) throw new DomainException('Offener Attributkonflikt.');
            $columns=$result['changes']+[GamePlayerDevelopmentService::STATE=>AttributeGenerationService::state($row,$result,$proposal['at'])];
            $strengthColumn=$youth?'strength':'w_staerke';
            $strength=(float)($row[$strengthColumn]??0);
            if ($strength<1 || $strength>100) {
                $columns[$strengthColumn]=PlayerRatingService::decimalStorageReady($db)?$result['score']:round($result['score']);
            }
            $proposal['written']=$columns;
        }
        $set=implode(',',array_map(static fn(string $key):string=>"$key=?",array_keys($columns)));
        RmdSpotlightService::query($db,"UPDATE $table SET $set WHERE id=?",array_merge(array_values($columns),[$player]));
    }

    private static function saveItem(DbConnection $db,int $id,string $scope,int $player,string $status,array $proposal): void {
        RmdSpotlightService::query($db,'UPDATE '.self::TABLE.' SET status=?,proposal=? WHERE batch_id=? AND scope=? AND player_id=?',
            [$status,self::json($proposal),$id,$scope,$player]);
    }

    private static function status(DbConnection $db,int $id,string $status): void {
        RmdSpotlightService::query($db,'UPDATE rmd_fm_batch SET status=?,updated_at=? WHERE id=?',[$status,time(),$id]);
    }

    private static function json(array $data): string {
        return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
}
