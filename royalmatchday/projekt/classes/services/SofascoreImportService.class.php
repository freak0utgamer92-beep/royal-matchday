<?php

final class SofascoreImportService {
    public static function json(array $data): string {
        return json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    }

    private static function decode(?string $data): array {
        return $data?json_decode($data,true,64,JSON_THROW_ON_ERROR):[];
    }

    public static function combine(array $earlier,array $later): array {
        if (!$earlier) return $later;
        $nonempty=static fn($value)=>$value!=='' && $value!==[] && $value!==0 && $value!==null;
        $events=$earlier['events'];
        foreach ($later['events'] as $id=>$event) {
            $old=$events[$id]??[];
            if ($old && ($old['competition_id']!==$event['competition_id'] || $old['at']!==$event['at']
                || (!empty($old['team_id']) && !empty($event['team_id']) && $old['team_id']!==$event['team_id']))) continue;
            if ($old && empty($event['team_id'])) unset($event['team_id']);
            $events[$id]=array_replace($old,$event);
        }
        $seasons=$earlier['seasons'];
        foreach ($later['seasons'] as $key=>$season) {
            $old=$seasons[$key]??null;
            if ($old && (($old['coverage']==='complete' && $season['coverage']!=='complete')
                || (($old['source']??'')==='JSON · Saisonstatistik' && ($season['source']??'')==='HTML · Karriere'))) continue;
            $seasons[$key]=$season;
        }
        return [
            'profile'=>array_replace($earlier['profile'],array_filter($later['profile'],$nonempty)),
            'events'=>$events,
            'seasons'=>$seasons,
        ];
    }

    public static function parseSources(string $text, array $files, string $json=''): array {
        $sizes = $files['size'] ?? [];
        $uploadErrors = $files['error'] ?? [];
        if (!is_array($sizes) || !is_array($uploadErrors) || count($sizes)>12
            || strlen($text)+strlen($json)+array_sum($sizes)>10_000_000
            || max(strlen($text),strlen($json))>SofascoreHtmlParser::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('Je Textfeld sind höchstens 3 MB und zusammen höchstens 10 MB zulässig.');
        }
        $documents=[]; $errors=[];$performance=[];
        $parse=static function (string $name, string $html) use (&$documents,&$errors,&$performance): void {
            try {
                $html=ltrim(str_starts_with($html,"\xEF\xBB\xBF")?substr($html,3):$html);
                if (str_starts_with($html,'{') || preg_match('/\.(json|har)$/iD',$name)) {
                    $package=SofascoreBrowserPackage::read($html);
                    foreach ($package['documents'] as $parsed) $documents[]=$parsed+['label'=>$name];
                    foreach ($package['players'] as $source) $performance[]=$source+['label'=>$name];
                    foreach ($package['errors'] as $error) $errors[]=$name.' · '.$error;
                    return;
                }
                $parsed=SofascoreHtmlParser::parse($html);
                if (!$parsed['players'] && !$parsed['errors']) $errors[]=$name.' enthält keine Spieler.';
                foreach ($parsed['errors'] as $error) $errors[]=$name.' · '.$error;
                if ($parsed['players']) $documents[]=$parsed+['label'=>$name];
            } catch (InvalidArgumentException $error) {
                $errors[]=$name.' · '.$error->getMessage();
            }
        };
        if (trim($text)!=='') $parse('Eingefügter Quelltext',$text);
        if (trim($json)!=='') $parse('Eingefügte Saison-JSON.json',$json);
        foreach ($sizes as $index=>$size) {
            $error=$uploadErrors[$index]??UPLOAD_ERR_NO_FILE;
            if ($error===UPLOAD_ERR_NO_FILE) continue;
            $name=SofascoreHtmlParser::label($files['name'][$index]??'',100)?:'Datei '.($index+1);
            $path=$files['tmp_name'][$index]??'';
            $limit=str_ends_with(strtolower($name),'.har')?10_000_000:SofascoreHtmlParser::MAX_FILE_BYTES;
            if ($error!==UPLOAD_ERR_OK || !is_uploaded_file($path) || $size<1 || $size>$limit) {
                $errors[]=$name.' · Datei konnte nicht gelesen werden oder überschreitet das Größenlimit.';
                continue;
            }
            $bytes=file_get_contents($path,false,null,0,$limit+1);
            if ($bytes===false || strlen($bytes)>$limit) $errors[]=$name.' · Datei konnte nicht vollständig gelesen werden.';
            else $parse($name,$bytes);
        }
        $profiles=[];
        foreach ($documents as $document) {
            foreach ($document['players'] as $id=>$player) $profiles[$id]=self::combine($profiles[$id]??[],$player);
        }
        foreach ($performance as $source) {
            $id=$source['player_id'];
            if (!isset($profiles[$id])) {
                $errors[]=$source['label'].' · Kein passender Sofascore-Kader oder Spielerquelltext für ID '.$id.' im Import.';
                continue;
            }
            $player=$profiles[$id];
            $profile=$player['profile'];
            $knownTeams=array_keys($profile['past_clubs']??[]);
            $knownTeams[]=$profile['team_id'];
            foreach ($player['events'] as $event) $knownTeams[]=$event['team_id'];
            $knownTeams=array_fill_keys($knownTeams,true);
            $verified=static fn(array $item): bool=>isset($knownTeams[$item['team_id']]);
            $seasons=array_filter($source['seasons'],$verified);
            $events=array_filter($source['events'],$verified);
            if (count($seasons)!==count($source['seasons']) || count($events)!==count($source['events'])) {
                $errors[]=$source['label'].' · Mannschaften ohne Beleg im Spielerprofil oder dessen Spielhistorie wurden ausgelassen.';
            }
            $profiles[$id]=self::combine($player,['profile'=>$profile,'seasons'=>$seasons,'events'=>$events]);
        }
        if ($performance) {
            foreach ($documents as &$document) {
                foreach ($document['players'] as $id=>&$player) $player=$profiles[$id];
                unset($player);
            }
            unset($document);
        }
        if (array_sum(array_map(static fn($document)=>count($document['players']),$documents))>1000
            || strlen(self::json($documents))>3_000_000) {
            throw new InvalidArgumentException('Die normalisierten Sofascore-Daten sind zu groß. Bitte kleinere Pakete verwenden.');
        }
        return ['documents'=>$documents, 'errors'=>$errors];
    }

    private static function load(DbConnection $db,int $id): array {
        $source=TrainingCenterService::rows($db,"SELECT * FROM sofascore_player WHERE id=$id")[0]??null;
        if (!$source) return [];
        $data=['profile'=>self::decode($source['profile']),'events'=>[],'seasons'=>[],
            'tm'=>(int)$source['transfermarkt_id'],'stored_result'=>self::decode($source['result'])];
        foreach (TrainingCenterService::rows($db,"SELECT event_id,performance FROM sofascore_event WHERE player_id=$id ORDER BY event_id") as $row) {
            $data['events'][(int)$row['event_id']]=self::decode($row['performance']);
        }
        foreach (TrainingCenterService::rows($db,"SELECT tournament_id,season_id,team_id,performance FROM sofascore_season WHERE player_id=$id
            ORDER BY tournament_id,season_id,team_id") as $row) {
            $data['seasons'][$row['tournament_id'].':'.$row['season_id'].':'.$row['team_id']]=self::decode($row['performance']);
        }
        return $data;
    }

    private static function evaluate(DbConnection $db,array $data,int $tm,?array $manual,int $now,bool $verifiedInput=false,bool $holdIdentity=false): array {
        $profile=$data['profile'];
        $identity=ExternalPlayerIdentityService::resolve($db,$profile,$tm);
        if ($manual) {
            $chosen=ExternalPlayerIdentityService::byInternal($db,$manual['scope'],$manual['id']);
            if (!$chosen) throw new InvalidArgumentException('Der ausgewählte interne Spieler wurde nicht gefunden.');
            if (($tm && $chosen['tm'] && $tm!==$chosen['tm']) || ($identity['status']==='linked'
                && ($identity['player']['scope']!==$chosen['scope'] || $identity['player']['id']!==$chosen['id']))) {
                throw new InvalidArgumentException('Die Auswahl widerspricht einer bestehenden externen Kennung.');
            }
            $identity=['status'=>'manual','player'=>$chosen,'candidates'=>[]];
        }
        $history=SofascoreHistory::build($data['events'],$data['seasons'],$now);
        $target=$identity['player'];
        $resolvedTm=$tm?:($target['tm']??0);
        $conflictingMapping=ExternalPlayerIdentityService::sofascoreConflict($db,(int)$profile['id'],$resolvedTm,$target);
        if ($holdIdentity && $identity['status']!=='linked') {
            if ($target) $identity['candidates'][]=$target;
            $identity['status']='conflict';
            $target=null;
            $resolvedTm=0;
            $conflictingMapping=true;
        } elseif ($conflictingMapping) {
            if ($manual || $verifiedInput) throw new InvalidArgumentException('Die Kennung oder der interne Spieler ist bereits einer anderen Sofascore-ID zugeordnet.');
            $identity['status']='conflict';
            if ($target) $identity['candidates'][]=$target;
            $target=null;
            $resolvedTm=$tm;
        }
        $position=$target['row']['position_main']??($profile['positions'][0]??'');
        if ($position==='') $position=['G'=>'T','D'=>'IV','M'=>'ZM','F'=>'MS'][$profile['position_group']??'']??'';
        $targetAge=$target?GamePlayerDevelopmentService::age($target['row'],$now):0;
        $birth=$profile['birthday'];
        if (!$targetAge && $birth!=='' && $birth<=gmdate('Y-m-d',$now)) {
            $targetAge=(new DateTimeImmutable($birth,new DateTimeZone('UTC')))->diff(new DateTimeImmutable('@'.$now))->y;
        }
        $proposal=null;
        if (!$conflictingMapping && $history['splits'] && $position!=='' && $targetAge>=12 && $targetAge<=55) {
            $youth=($target['scope']??'')==='youthplayer' || (!$target && $targetAge<18);
            $ratingProfile=array_replace($target['row']??[],['position_main'=>$position,'age'=>(int)$targetAge,'youth'=>$youth]);
            if ($target) $ratingProfile['reference_strength']=(int)PlayerRatingService::clamp(
                (float)($target['row']['w_staerke']??$target['row']['strength']??PlayerRatingService::score($target['row'])));
            $clubReference=$profile['club_reference']??[];
            if (isset($clubReference['value']) && is_numeric($clubReference['value'])) {
                $current=(float)($ratingProfile['reference_strength']??0);
                $prior=(float)$clubReference['value'];
                $seniorMinutes=0;
                foreach ($history['splits'] as $line) {
                    $level=$history['policy']['competition_levels'][$line['competition']]??0;
                    if (empty($line['youth']) && $level>=0.85) $seniorMinutes+=(int)$line['minutes'];
                }
                if ($seniorMinutes>=900 && !empty($clubReference['senior_reference'])) {
                    $prior=max($prior,(float)$clubReference['senior_reference']);
                }
                $ratingProfile['reference_strength']=max($current,$prior);
            }
            $generated=HistoricalPlayerAssessmentService::assess($target['id']??null,$ratingProfile,$history['splits'],3,$history['policy']);
            if ($generated['seasons']) {
                $proposal=$generated+['source'=>'sofascore','source_id'=>$profile['id'],'provisional_profile'=>!$target];
                if ($target) $proposal['review_baseline']=PlayerAssessmentReviewService::fingerprint($target['row']);
                $proposal['review_evidence']=PlayerAssessmentReviewService::evidenceFingerprint($history['splits'],$history['policy']);
                $reviewEvidence=PlayerAssessmentReviewService::evidence($proposal,$history['segments'],
                    ['profile'=>$profile,'unassigned'=>$history['unassigned']],$target['row']??[]);
                $proposal['review_quality']=$reviewEvidence['quality'];
                $proposal['review_potential_supported']=$reviewEvidence['potential_supported'];
            }
        }
        $summarize=static fn($candidate)=>array_intersect_key($candidate,array_flip(['scope','id','name','tm']));
        $events=$history['competitive_events'];
        usort($events,static fn($a,$b)=>$b['at']<=>$a['at']);
        $teams=$profile['past_clubs']??[];
        if (!empty($profile['team_id'])) $teams[$profile['team_id']]=$profile['team'];
        $seasons=$history['segments'];
        foreach ($seasons as &$season) {
            if (empty($season['team']) && !empty($teams[$season['team_id']])) $season['team']=$teams[$season['team_id']];
        }
        unset($season);
        return ['profile'=>$profile,'tm'=>$resolvedTm,'status'=>$identity['status'],'target'=>$target?$summarize($target):null,
            'candidates'=>array_map($summarize,$identity['candidates']),'seasons'=>$seasons,'unassigned'=>$history['unassigned'],
            'unassigned_competitions'=>$history['unassigned_competitions'],'friendlies'=>$history['friendlies'],
            'friendly_seasons'=>$history['friendly_seasons'],'competition_totals'=>$history['competition_totals'],
            'events'=>$events,'proposal'=>$proposal,'assessment_policy'=>$history['policy']];
    }

    public static function preview(DbConnection $db,array $incoming,int $now,int $tm=0): array {
        $stored=self::load($db,(int)$incoming['profile']['id']);
        return self::evaluate($db,self::combine($stored,$incoming),($stored['tm']??0)?:$tm,null,$now)+['known'=>(bool)$stored];
    }

    public static function saved(DbConnection $db,int $id): ?array {
        $stored=self::load($db,$id);
        if (!$stored) return null;
        return self::evaluate($db,$stored,$stored['tm'],null,getNowAsTimestamp())
            +['saved_proposal'=>$stored['stored_result']['proposal']??null,'known'=>true];
    }

    public static function refreshAssessment(DbConnection $db,int $id): void {
        $stored=self::load($db,$id);
        if (!$stored) return;
        $result=self::evaluate($db,$stored,$stored['tm'],null,getNowAsTimestamp());
        self::writeResult($db,$id,$stored,$result);
    }

    private static function writeResult(DbConnection $db,int $id,array $stored,array $result): void {
        unset($result['events']);
        $snapshot=$stored['stored_result']??[];
        $stable=$snapshot;
        unset($stable['assessed_at']);
        if ($stable==$result) return;
        $now=(int)getNowAsTimestamp();
        $result['assessed_at']=$now;
        $db->queryUpdate(['result'=>self::json($result),'updated_at'=>$now],'sofascore_player','id = %d',$id);
    }

    public static function save(DbConnection $db,array $incoming,int $tm=0,?array $manual=null,?callable $before=null,?callable $after=null,bool $holdIdentity=false): array {
        return ExternalPlayerIdentityService::lock($db,static function() use($db,$incoming,$tm,$manual,$before,$after,$holdIdentity) {
            return TrainingCenterService::atomic($db,static function() use($db,$incoming,$tm,$manual,$before,$after,$holdIdentity) {
                $id=(int)$incoming['profile']['id'];
                if ($before) $before();
                $stored=self::load($db,$id);
                $now=(int)getNowAsTimestamp();
                if (!empty($stored['tm']) && $tm && $stored['tm']!==$tm) {
                    throw new InvalidArgumentException('Für diese Sofascore-ID ist bereits eine andere Transfermarkt-ID bestätigt.');
                }
                $data=self::combine($stored,$incoming);
                $result=self::evaluate($db,$data,$tm?:($stored['tm']??0),$manual,$now,$tm>0,$holdIdentity);
                $profile=$data['profile'];
                $resolvedTm=$result['tm'];
                $quote=static fn(string $s)=>TrainingCenterService::quote($db,$s);
                $name=$quote($profile['name']);
                $birthday=$profile['birthday']!==''?$quote($profile['birthday']):'NULL';
                $encoded=$quote(self::json($profile));
                $transfer=$resolvedTm?:'NULL';
                TrainingCenterService::query($db,"INSERT INTO sofascore_player (id,name,birthday,transfermarkt_id,profile,updated_at)
                    VALUES($id,$name,$birthday,$transfer,$encoded,$now)
                    ON DUPLICATE KEY UPDATE name=VALUES(name),birthday=VALUES(birthday),profile=VALUES(profile),transfermarkt_id=VALUES(transfermarkt_id)");
                foreach ($data['events'] as $event) {
                    $eventId=(int)$event['event_id'];
                    if (($stored['events'][$eventId]??null)===$event) continue;
                    $value=$quote(self::json($event));
                    TrainingCenterService::query($db,"INSERT INTO sofascore_event (player_id,event_id,performance)
                        VALUES($id,$eventId,$value) ON DUPLICATE KEY UPDATE performance=VALUES(performance)");
                }
                foreach ($data['seasons'] as $key=>$season) {
                    if (($stored['seasons'][$key]??null)===$season) continue;
                    $comp=(int)$season['competition_id'];$seasonId=(int)$season['season_id'];$team=(int)$season['team_id'];
                    $value=$quote(self::json($season));
                    TrainingCenterService::query($db,"INSERT INTO sofascore_season (player_id,tournament_id,season_id,team_id,performance)
                        VALUES($id,$comp,$seasonId,$team,$value) ON DUPLICATE KEY UPDATE performance=VALUES(performance)");
                }
                if ($result['target']) {
                    $target=$result['target'];
                    ExternalPlayerIdentityService::bind($db,'sofascore',$id,$target['scope'],$target['id']);
                    if ($resolvedTm) ExternalPlayerIdentityService::bind($db,'transfermarkt',$resolvedTm,$target['scope'],$target['id']);
                    $result['status']='linked';
                }
                self::writeResult($db,$id,$stored,$result);
                if ($after) $after($result);
                return $result;
            });
        });
    }

    public static function link(DbConnection $db,int $id,int $tm,?array $manual,?callable $before=null,?callable $after=null): array {
        $stored=self::load($db,$id);
        if (!$stored) throw new InvalidArgumentException('Diese Sofascore-Identität wurde noch nicht importiert.');
        return self::save($db,['profile'=>$stored['profile'],'events'=>[],'seasons'=>[]],$tm,$manual,$before,$after);
    }

    public static function saveBatch(DbConnection $db,array $players,array $links,array $errors,int $adminId,array $heldIdentities=[]): array {
        $now=(int)getNowAsTimestamp();
        $db->queryInsert(['source'=>'sofascore','entity_type'=>'player','label'=>'Sofascore-Import','status'=>'processing',
            'total_items'=>count($players),'created_at'=>$now,'updated_at'=>$now,'created_by'=>$adminId,'payload_json'=>self::json(['errors'=>$errors])],
            ImportGovernanceService::QUEUE_TABLE);
        $queue=(int)$db->getLastInsertedId();
        $saved=0;$unmapped=0;$conflicts=0;$linked=0;$withPerformance=0;$proposals=0;$blocked=0;
        $reviewReady=PlayerAssessmentReviewService::ready($db);
        foreach ($players as $id=>$data) {
            $target=null;
            try {
                $link=self::requestedLink((array)($links[$id]??[]));
                $result=self::save($db,$data,$link['tm'],$link['manual'],null,null,isset($heldIdentities[$id]));
                if ($result['target']) $linked++;
                if ($result['seasons'] || array_filter($result['events'],static fn($event)=>$event['appearance'] && !empty($event['minutes']))) {
                    $withPerformance++;
                }
                if ($result['proposal']) {
                    $proposals++;
                    try {
                        if (!$reviewReady || PlayerAssessmentReviewService::issue(PlayerAssessmentReviewService::detail($db,'s:'.$id),false)!==null) $blocked++;
                    } catch (Throwable $error) {
                        $blocked++;
                        error_log('Sofascore-Freigabestatus '.$id.': '.$error->getMessage());
                    }
                }
                $target=$result['target'];
                $status=$result['status'];
                unset($result['events']);
                $detail=$result+['assessed_at'=>$now];
                $saved++;
                if ($status==='unmapped') $unmapped++;
                if ($status==='conflict') $conflicts++;
            } catch (Throwable $error) {
                $status='failed';
                $message=$error instanceof InvalidArgumentException?$error->getMessage():'Speicherung fehlgeschlagen. Siehe Serverprotokoll.';
                if (!($error instanceof InvalidArgumentException)) error_log('Sofascore-Import '.$id.': '.$error->getMessage());
                $detail=['error'=>$message];
                $errors[]=$data['profile']['name'].': '.$message;
            }
            $db->queryInsert(['queue_id'=>$queue,'source'=>'sofascore','entity_type'=>'player','external_id'=>$id,
                'internal_type'=>$target['scope']??'','internal_id'=>$target['id']??0,'status'=>$status,
                'changes_json'=>self::json($detail),'created_at'=>$now,'updated_at'=>$now],ImportGovernanceService::QUEUE_ITEM_TABLE);
        }
        $db->queryUpdate(['status'=>$errors||$unmapped||$conflicts?'partially_applied':'applied','applied_count'=>$saved,
            'unmapped_count'=>$unmapped,'conflict_count'=>$conflicts,'updated_at'=>$now,'payload_json'=>self::json(['errors'=>$errors])],
            ImportGovernanceService::QUEUE_TABLE,'id = %d',$queue);
        return ['queue'=>$queue,'saved'=>$saved,'errors'=>$errors,'linked'=>$linked,'with_performance'=>$withPerformance,'proposals'=>$proposals,'blocked'=>$blocked];
    }

    public static function requestedLink(array $input): array {
        $raw=$input['tm']??'';
        $target=$input['target']??'';
        if (!is_scalar($raw) || !is_scalar($target)) throw new InvalidArgumentException('Ungültige Eingabe für die Spielerzuordnung.');
        $tm=trim((string)$raw);
        $target=trim((string)$target);
        if ($tm!=='' && !SofascoreHtmlParser::id($tm)) throw new InvalidArgumentException('Ungültige Transfermarkt-ID.');
        $manual=null;
        if ($target!=='') {
            if (!preg_match('/^(player|youthplayer):(\d+)$/D',$target,$matches) || !SofascoreHtmlParser::id($matches[2])) {
                throw new InvalidArgumentException('Interne Zuordnung bitte als player:123 oder youthplayer:123 eingeben.');
            }
            $manual=['scope'=>$matches[1],'id'=>(int)$matches[2]];
        }
        return ['tm'=>(int)$tm,'manual'=>$manual];
    }
}
