<?php

final class PlayerAssessmentReviewService {
    public const QUALITY=['high'=>'Hoch','medium'=>'Mittel','low'=>'Niedrig','insufficient'=>'Unzureichend'];
    public const STATUS=['open'=>'Offen','draft'=>'Entwurf','deferred'=>'Zurückgestellt','rejected'=>'Abgelehnt','approved'=>'Freigegeben','reverted'=>'Zurückgenommen'];
    private const MIN_HIGH=0.43;
    private const MIN_MEDIUM=0.18;

    public static function json($value): string {
        return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }

    public static function decode(?string $value): array {
        return $value?json_decode($value,true,64,JSON_THROW_ON_ERROR):[];
    }

    public static function ready(DbConnection $db): bool {
        return ImportGovernanceService::tableExists($db,'player_assessment_review')
            && ImportGovernanceService::tableExists($db,'player_assessment_review_log');
    }

    private static function rows(DbConnection $db,string $sql): array {
        return TrainingCenterService::rows($db,$sql);
    }

    private static function quote(DbConnection $db,string $value): string {
        return TrainingCenterService::quote($db,$value);
    }

    public static function parseKey(string $key): array {
        if (!preg_match('/^([shpy]):([1-9][0-9]{0,14})$/D',$key,$m)) throw new InvalidArgumentException('Ungültige Bewertungsreferenz.');
        return [$m[1],(int)$m[2]];
    }

    public static function snapshot(array $row): array {
        $columns=['w_staerke','strength','w_technik','potenzial','position_main','position_second','position_third',
            'verein_id','team_id','geburtstag','status','standard_corner','standard_freekick','standard_penalty'];
        for ($i=1;$i<=8;$i++) $columns[]='pa_'.$i;
        foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $skill) $columns[]='ga_'.$skill;
        $result=[];
        foreach ($columns as $column) {
            if (array_key_exists($column,$row)) {
                $value=$row[$column];
                $result[$column]=$value!==null && is_numeric($value)?(int)$value:$value;
            }
        }
        return $result;
    }

    public static function fingerprint(array $row): string {
        return hash('sha256',self::json(self::snapshot($row)));
    }

    public static function evidenceFingerprint(array $splits,array $policy): string {
        $normalized=[];
        foreach ($splits as $split) {
            if (isset($split['metrics']) && is_array($split['metrics'])) ksort($split['metrics']);
            ksort($split);
            $normalized[]=self::json($split);
        }
        sort($normalized);
        ksort($policy);
        return hash('sha256',self::json([$normalized,$policy]));
    }

    private static function player(DbConnection $db,string $scope,int $id,bool $lock): ?array {
        $table=$scope==='player'?'spieler':'youthplayer';
        return self::rows($db,"SELECT * FROM $table WHERE id=$id".($lock?' FOR UPDATE':''))[0]??null;
    }

    public static function evidence(array $proposal,array $segments,array $profile,array $row): array {
        $minutes=0;$full=0;$rated=0;$known=0;$unassigned=(int)($profile['unassigned']??0);
        foreach ($proposal['seasons']??[] as $season) {
            $minutes+=(int)$season['minutes'];
            foreach ($season['splits'] as $split) $known+=count($split['known_indicators']??[]);
        }
        foreach ($segments as $segment) {
            if (empty($segment['closed']) || !isset($proposal['seasons'][(int)$segment['year']]) || !empty($segment['conflict'])) continue;
            $full+=(int)(($segment['coverage']??'')==='complete');
            $rated+=(int)($segment['rated_matches']??0);
        }
        $confidence=(float)($proposal['confidence']??0);
        $identity=!empty($row);
        $position=PlayerRatingService::position($row['position_main']??'ZM');
        $sourcePositions=$profile['profile']['positions']??[];
        $roleMismatch=$identity && $sourcePositions && !in_array(PlayerRatingService::group($position),
            array_map([PlayerRatingService::class,'group'],$sourcePositions),true);
        $latest=$proposal['seasons']?max(array_keys($proposal['seasons'])):0;
        $age=(int)($row['age']??0);
        $dated=$latest>=(int)gmdate('Y',getNowAsTimestamp())-1;
        $insufficient=!$identity || !$proposal || $minutes<300 || $confidence<0.025;
        $high=$full>0 && $minutes>=1400 && ($rated>=15 || $known>=2)
            && $confidence>=self::MIN_HIGH && !$roleMismatch && $dated && $unassigned<=5;
        $quality=$insufficient?'insufficient':($high?'high':($confidence>=self::MIN_MEDIUM && $minutes>=700?'medium':'low'));
        return compact('quality','confidence','minutes','full','rated','known','unassigned','roleMismatch','dated','age')+
            ['potential_supported'=>in_array($quality,['high','medium'],true) && $confidence>=0.26 && $minutes>=1400
                && ($rated>=15 || $known>=2) && !$roleMismatch];
    }

    public static function detail(DbConnection $db,string $key,bool $lock=false): array {
        [$type,$id]=self::parseKey($key);
        $source=[];$proposal=[];$scope='';$playerId=0;
        $tail=$lock?' FOR UPDATE':'';
        if ($type==='s') {
            $entry=self::rows($db,"SELECT * FROM sofascore_player WHERE id=$id".$tail)[0]??null;
            if (!$entry) throw new InvalidArgumentException('Sofascore-Datensatz wurde nicht gefunden.');
            $source=self::decode($entry['result']);
            $source['profile']=self::decode($entry['profile']);
            $source['tm']=(int)$entry['transfermarkt_id'];
            $proposal=$source['proposal']??[];
            $mappings=self::rows($db,"SELECT internal_type,internal_id FROM external_import_mapping WHERE source='sofascore'
                AND entity_type='player' AND external_id='$id' AND internal_type IN ('player','youthplayer')
                AND internal_id>0 LIMIT 2".$tail);
            if (count($mappings)===1 && ($source['status']??'')==='linked') {
                $scope=$mappings[0]['internal_type'];
                $playerId=(int)$mappings[0]['internal_id'];
            }
        } elseif ($type==='h') {
            $entry=self::rows($db,"SELECT * FROM core_player_development_run WHERE id=$id
                 AND evaluation_type='initial_assessment' AND status='completed'".$tail)[0]??null;
            if (!$entry) throw new InvalidArgumentException('Historische Bewertung wurde nicht gefunden.');
            $scope=$entry['player_type']==='youth'?'youthplayer':'player';
            $playerId=(int)$entry['player_id'];
            $proposal=self::decode($entry['result_json']);
            $segments=$proposal['review_segments']??[];
            if (!$segments) foreach ($proposal['seasons']??[] as $year=>$season) {
                foreach ($season['splits'] as $split) {
                    $segments[]=['closed'=>true,'year'=>(int)$year,'name'=>(string)$year,
                        'team'=>$split['club'],'coverage'=>'unknown','competition'=>$split['competition'],'minutes'=>$split['minutes']];
                }
            }
            $source=['proposal'=>$proposal,'assessed_at'=>(int)$entry['finished_at'],'status'=>'linked',
                'seasons'=>$segments,'profile'=>[]];
        } else {
            $scope=$type==='p'?'player':'youthplayer';
            $playerId=$id;
        }
        $row=$playerId?self::player($db,$scope,$playerId,$lock):null;
        if ($row && $scope==='player' && empty($row['status'])) $row=null;
        $identity=$row && (($proposal['player_id']??$playerId)===$playerId || (int)($proposal['player_id']??0)===$playerId);
        if ($type==='s' && $identity && !empty($source['target']['scope']) && $source['target']['scope']!==$scope) $identity=false;
        $revision=hash('sha256',self::json([$proposal,$source['assessed_at']??null,$scope,$playerId]));
        $quoted=self::quote($db,$key);
        $stored=self::rows($db,"SELECT * FROM player_assessment_review WHERE case_key=$quoted".$tail)[0]??null;
        $review=($stored['revision']??'')===$revision?$stored:null;
        $draft=self::decode($review['draft']??null);
        $base=$proposal['review_baseline']??'';
        $current=$row?self::fingerprint($row):'';
        $quality=self::evidence($proposal+['seasons'=>[]],$source['seasons']??[],$source,$identity?$row:[]);
        $playerName=$row?trim(($row['vorname']??$row['firstname']??'').' '.($row['nachname']??$row['lastname']??'')):($source['profile']['name']??'');
        $clubId=(int)($row['verein_id']??$row['team_id']??0);
        $club=$clubId?self::rows($db,"SELECT V.name,L.name AS league,L.land FROM verein V LEFT JOIN liga L ON L.id=V.liga_id WHERE V.id=$clubId")[0]??[]:[];
        $details=compact('key','type','id','scope','playerId','row','playerName','club','clubId','source','proposal','quality','revision','review','draft','base','current','identity');
        $default=self::defaultChanges($details);
        $plan=$row && $proposal?self::plan($details,$draft['request']??$default):['changes'=>[],'errors'=>[],'strength'=>null];
        $details['plan']=$plan;
        $details['flags']=array_merge(self::flags($details),self::peerFlags($db,$details));
        $details['status']=$review['status']??'open';
        $details['stale']=$proposal && ($base==='' || $base!==$current);
        $details['already_used']=false;
        if ($playerId && !empty($proposal['review_evidence'])) {
            $evidence=self::quote($db,$proposal['review_evidence']);
            $details['already_used']=(bool)self::rows($db,"SELECT id FROM player_assessment_review_log
                WHERE action='approved' AND ((player_scope='$scope' AND player_id=$playerId) OR case_key=$quoted)
                    AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.proposal.review_evidence'))=$evidence LIMIT 1");
        }
        $details['token']=hash('sha256',self::json([$revision,$current,$details['status'],$draft]));
        return $details;
    }

    public static function defaultChanges(array $data): array {
        $proposal=$data['proposal'];
        $attributes=[];
        foreach ($proposal['attributes']??[] as $field=>$value) {
            if (isset($data['row'][$field]) && (int)$data['row'][$field] !== (int)$value['value'] && (float)($value['confidence']??0)>=0.18) {
                $attributes[$field]=(int)$value['value'];
            }
        }
        return ['attrs'=>$attributes,'strength'=>$proposal['strength_proposal']??null,
            'potential'=>$data['quality']['potential_supported'] && (int)($proposal['potential_proposal']??0)!==(int)($data['row']['potenzial']??0)
                ?($proposal['potential_proposal']??null):null];
    }

    private static function integer($value): ?int {
        if ($value===null || $value==='') return null;
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[0-9]{1,3}$/D',(string)$value) || (int)$value<1 || (int)$value>99) {
            throw new InvalidArgumentException('Werte müssen ganze Zahlen zwischen 1 und 99 sein.');
        }
        return (int)$value;
    }

    public static function request(array $input): array {
        $attrs=[];
        foreach ((array)($input['selected']??[]) as $field=>$checked) {
            if ((string)$checked!=='1') continue;
            $value=self::integer($input['attribute'][$field]??null);
            if ($value===null) throw new InvalidArgumentException('Bitte für jedes ausgewählte Attribut einen Wert eingeben.');
            $attrs[$field]=$value;
        }
        ksort($attrs);
        return ['attrs'=>$attrs,'strength'=>!empty($input['use_strength'])?self::integer($input['strength']??null):null,
            'potential'=>!empty($input['use_potential'])?self::integer($input['potential']??null):null];
    }

    public static function plan(array $data,array $request): array {
        $row=$data['row'];
        $position=$row['position_main']??'ZM';
        $strengthField=$data['scope']==='player'?'w_staerke':'strength';
        $old=(int)$row[$strengthField];
        $attrs=[];$errors=[];
        $validKeys=PlayerGlobalAttributeService::getAllAttributeKeys();
        foreach ($request['attrs'] as $field=>$value) {
            $name=substr($field,3);
            if (!str_starts_with($field,'ga_') || !in_array($name,$validKeys,true) || !isset($row[$field])
                || PlayerGlobalAttributeService::isExternallyManagedAttribute($name)
                || PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($name,$position)) {
                $errors[]='Attribut ist für diese Position nicht freigabefähig: '.$field;
                continue;
            }
            if ((int)$row[$field]!==$value) $attrs[$field]=$value;
        }
        $new=array_replace($row,$attrs);
        $computed=(int)round(PlayerRatingService::clamp($old+PlayerRatingService::score($new,$position)-PlayerRatingService::score($row,$position)));
        if ($request['strength']!==null && $request['strength']!==$computed) {
            $errors[]='Die ausgewählten Attribute ergeben Stärke '.$computed.'. Passe die Attribute an oder wähle die manuelle Zielstärke ab.';
        }
        $changes=$attrs;
        if ($computed!==$old) $changes[$strengthField]=$computed;
        foreach (PlayerAttributeDefinitionService::getSlotDefinitions($position) as $offset=>$slot) {
            $column='pa_'.($offset+1);
            $source=GamePlayerDevelopmentService::slotColumn($slot['key']);
            if (isset($changes[$source],$row[$column]) && (int)$row[$column]>0) {
                $changes[$column]=(int)PlayerRatingService::clamp((int)$row[$column]+$changes[$source]-(int)$row[$source]);
            }
        }
        if (isset($row['w_technik']) && array_intersect_key($attrs,array_flip(['ga_technik','ga_passspiel_kurz','ga_ballkontrolle']))) {
            $technical=(int)round(PlayerRatingService::clamp((int)$row['w_technik']
                +((int)($attrs['ga_technik']??$row['ga_technik']??50)-(int)($row['ga_technik']??50))
                +0.35*(PlayerRatingService::score($new,'ZM')-PlayerRatingService::score($row,'ZM'))));
            if ($technical!==(int)$row['w_technik']) $changes['w_technik']=$technical;
        }
        $potential=$request['potential'];
        if ($potential!==null) {
            if (empty($data['quality']['potential_supported']) || empty($data['proposal']['potential_proposal']) || !array_key_exists('potenzial',$row)) {
                $errors[]='Für das Potenzial liegt kein ausreichend belegter Vorschlag vor.';
            } elseif ($potential<$computed) {
                $errors[]='Das neue Potenzial darf die resultierende Stärke nicht unterschreiten.';
            } elseif ($potential!==(int)$row['potenzial']) {
                $changes['potenzial']=$potential;
            }
        } elseif ((int)($row['potenzial']??0)>0 && $computed>max($old,(int)$row['potenzial'])) {
            $errors[]='Die geplante Stärke überschreitet das bestehende Potenzial.';
        }
        return ['changes'=>$changes,'errors'=>$errors,'strength'=>$computed];
    }

    private static function flags(array $data): array {
        if (!$data['proposal'] || !$data['row']) return [];
        $p=$data['proposal'];$q=$data['quality'];$row=$data['row'];$flags=[];
        $current=(int)($row['w_staerke']??$row['strength']);
        $strength=(int)($p['strength_proposal']??$current);
        $potential=(int)($p['potential_proposal']??0);
        if (abs($strength-$current)>=7) $flags[]='Stärkedifferenz '.sprintf('%+d',$strength-$current).' bei '.$q['minutes'].' belegten Minuten.';
        if ($potential>=93 && ($potential-$current>=15 || $q['confidence']<0.43)) $flags[]='Potenzial '.$potential.' erfordert Prüfung der Alters- und Leistungsdaten.';
        if ($strength>=85 && ($q['minutes']<900 || ($q['age']>0 && $q['age']<=18 && $q['quality']!=='high'))) $flags[]='Hohe vorgeschlagene Stärke bei '.$q['minutes'].' Spielminuten und Alter '.$q['age'].'.';
        if ($q['roleMismatch']) $flags[]='Die Positionsgruppen der Quelle und des Blueprint-Profils weichen ab.';
        if (!$q['known'] && empty($p['attributes'])) $flags[]='Für die Position fehlen belegte Einzelindikatoren.';
        $externalRating=(int)($row['fminside_rating']??0);
        if ($externalRating>=40 && $externalRating<=99 && abs($externalRating-$strength)>=10) {
            $flags[]='Die hinterlegte FMInside-Bewertung '.$externalRating.' weicht vom historischen Vorschlag '.$strength.' ab.';
        }
        if (!$q['dated']) $flags[]='Die jüngste verwendete Saison ist älter als ein Kalenderjahr.';
        $plannedStrength=$data['plan']['strength'];
        if ($plannedStrength!==$strength && abs($plannedStrength-$current)>=7) {
            $flags[]='Der geplante Entwurf verändert die Stärke um '.sprintf('%+d',$plannedStrength-$current).'.';
        }
        foreach ($data['plan']['changes'] as $column=>$value) {
            if (str_starts_with($column,'ga_') && (!isset($p['attributes'][$column]) || abs($value-(int)$row[$column])>=10)) {
                $flags[]='Manuelle oder große Attributkorrekturen erfordern eine Einzelprüfung.';
                break;
            }
        }
        $plannedPotential=(int)($data['plan']['changes']['potenzial']??0);
        if ($plannedPotential!==$potential && $plannedPotential>=93 && $plannedPotential-$current>=15) {
            $flags[]='Das manuell geplante Potenzial '.$plannedPotential.' erfordert eine Einzelprüfung.';
        }
        if ($data['plan']['errors']) $flags=array_merge($flags,$data['plan']['errors']);
        return $flags;
    }

    private static function peerFlags(DbConnection $db,array $data): array {
        if (!$data['identity'] || !$data['proposal'] || $data['quality']['minutes']<900 || !$data['clubId']) return [];
        $seasons=$data['proposal']['seasons'];
        $latest=reset($seasons);
        $reference=$latest['splits'][0]??null;
        if (!$reference || !isset($reference['level'],$reference['competition']) || $latest['minutes']<900) return [];
        $club=$data['clubId'];$id=$data['playerId'];$age=$data['quality']['age'];
        $scope=$data['scope'];
        if ($age<12) return [];
        $table=$scope==='player'?'spieler':'youthplayer';
        $owner=$scope==='player'?'verein_id':'team_id';
        $position=self::quote($db,PlayerRatingService::position($data['row']['position_main']??''));
        $active=$scope==='player'?' AND P.status=1':'';
        $peers=self::rows($db,"SELECT S.result FROM $table P JOIN verein V ON V.id=P.$owner
            JOIN verein C ON C.id=$club AND V.liga_id=C.liga_id
            JOIN external_import_mapping M ON M.source='sofascore' AND M.entity_type='player'
                AND M.internal_type='$scope' AND M.internal_id=P.id
            JOIN sofascore_player S ON S.id=CAST(M.external_id AS UNSIGNED)
            WHERE P.id<>$id AND P.position_main=$position AND P.age BETWEEN ".($age-3)." AND ".($age+3)
            .$active." AND JSON_TYPE(JSON_EXTRACT(S.result,'$.proposal'))='OBJECT' ORDER BY S.updated_at DESC LIMIT 50");
        $compared=[];
        foreach ($peers as $peer) {
            $proposal=self::decode($peer['result'])['proposal']??[];
            $season=$proposal['seasons'][key($seasons)]??null;
            if (!$season || $season['minutes']<$latest['minutes']*0.6 || $season['minutes']>$latest['minutes']*1.7
                || abs($season['score']-$latest['score'])>8) continue;
            foreach ($season['splits'] as $split) {
                if (($split['competition']??null)===$reference['competition'] && isset($split['level'])
                    && abs($split['level']-$reference['level'])<=0.12) {
                    $compared[]=(int)$proposal['strength_proposal'];
                    break;
                }
            }
        }
        if (count($compared)<8) return [];
        sort($compared);
        $median=$compared[intdiv(count($compared),2)];
        return abs((int)$data['proposal']['strength_proposal']-$median)>=9
            ? ['Der Vorschlag weicht mindestens 9 Punkte vom Median '.$median.' aus '.count($compared).' vergleichbaren Spielern ab.'] : [];
    }

    private static function history(DbConnection $db,array $data,array $admin,string $action,string $mode,string $reason,array $payload,?int $reversal=null): int {
        $db->queryInsert(['case_key'=>$data['key'],'player_scope'=>$data['scope']??'','player_id'=>$data['playerId']??0,
            'admin_id'=>(int)$admin['id'],'admin_name'=>mb_substr((string)($admin['name']??''),0,120),'action'=>$action,
            'mode'=>$mode,'reason'=>$reason,'data'=>self::json($payload),'created_at'=>(int)getNowAsTimestamp()]
            +($reversal===null?[]:['reverted_log_id'=>$reversal]),'player_assessment_review_log');
        return (int)$db->getLastInsertedId();
    }

    private static function saveState(DbConnection $db,array $data,array $admin,string $status,array $draft=[]): void {
        $key=self::quote($db,$data['key']);
        $revision=self::quote($db,$data['revision']);
        $json=self::quote($db,self::json($draft));
        $adminId=(int)$admin['id'];
        $now=(int)getNowAsTimestamp();
        TrainingCenterService::query($db,"INSERT INTO player_assessment_review (case_key,revision,status,draft,admin_id,updated_at)
            VALUES($key,$revision,'$status',$json,$adminId,$now) ON DUPLICATE KEY UPDATE revision=VALUES(revision),
            status=VALUES(status),draft=VALUES(draft),admin_id=VALUES(admin_id),updated_at=VALUES(updated_at)");
    }

    private static function authorize(array $admin): void {
        if (empty($admin['r_admin']) || !empty($admin['r_demo']) || (int)($admin['id']??0)<1) {
            throw new InvalidArgumentException('Keine Berechtigung zur Bearbeitung von Spielerbewertungen.');
        }
    }

    private static function reason(string $reason): string {
        $reason=trim($reason);
        if ($reason==='' || mb_strlen($reason)>1000) throw new InvalidArgumentException('Bitte eine Begründung mit höchstens 1.000 Zeichen angeben.');
        return $reason;
    }

    public static function issue(array $data,bool $bulk): ?string {
        if ($data['type']==='s') return 'Sofascore-Bewertungen sind archiviert.';
        if (!$data['identity']) return 'Spieleridentität ist offen oder hat sich geändert.';
        if (!$data['proposal'] || $data['quality']['quality']==='insufficient') return 'Keine ausreichend belegte Bewertung.';
        if ($data['status']==='approved') return 'Diese Bewertung ist bereits freigegeben.';
        if ($data['already_used']) return 'Diese Leistungsgrundlage wurde bereits freigegeben.';
        if ($data['stale']) return 'Vorschlag veraltet – erneute Prüfung erforderlich.';
        if ($bulk && ($data['quality']['quality']!=='high' || $data['flags'] || in_array($data['status'],['rejected','deferred','reverted'],true))) {
            return 'Dieser Vorschlag erfordert eine Einzelprüfung.';
        }
        if ($data['plan']['errors']) return implode(' ',$data['plan']['errors']);
        if (!$data['plan']['changes']) return 'Die Auswahl enthält keine wirksame Änderung.';
        return null;
    }

    private static function verify(array $data,string $token): void {
        if (!hash_equals($data['token'],$token)) throw new InvalidArgumentException('Die Bewertung oder die Spielerdaten wurden inzwischen geändert. Bitte erneut prüfen.');
    }

    public static function draft(DbConnection $db,string $key,string $token,array $request,string $reason,array $admin): void {
        if (str_starts_with($key,'s:')) throw new InvalidArgumentException('Sofascore-Bewertungen sind archiviert.');
        self::authorize($admin);
        $reason=self::reason($reason);
        TrainingCenterService::atomic($db,static function() use($db,$key,$token,$request,$reason,$admin) {
            $data=self::detail($db,$key,true);
            self::verify($data,$token);
            if (!$data['identity'] || !$data['proposal'] || $data['stale'] || $data['status']==='approved') {
                throw new InvalidArgumentException('Für diesen Datensatz muss zuerst ein aktueller Vorschlag vorliegen.');
            }
            $plan=self::plan($data,$request);
            if ($plan['errors']) throw new InvalidArgumentException(implode(' ',$plan['errors']));
            self::saveState($db,$data,$admin,'draft',['request'=>$request,'reason'=>$reason]);
            self::history($db,$data,$admin,'draft','single',$reason,['request'=>$request,'planned'=>$plan['changes']]);
        });
    }

    public static function decide(DbConnection $db,string $key,string $token,string $decision,string $reason,array $admin,bool $bulk=false): void {
        if (str_starts_with($key,'s:')) throw new InvalidArgumentException('Sofascore-Bewertungen sind archiviert.');
        self::authorize($admin);
        $reason=self::reason($reason);
        if (!in_array($decision,['deferred','rejected','open'],true)) throw new InvalidArgumentException('Ungültige Entscheidung.');
        TrainingCenterService::atomic($db,static function() use($db,$key,$token,$decision,$reason,$admin,$bulk) {
            $data=self::detail($db,$key,true);
            self::verify($data,$token);
            if ($data['status']==='approved' || (!$data['proposal'] && $data['type']!=='s')) {
                throw new InvalidArgumentException('Für diesen Datensatz ist diese Entscheidung nicht verfügbar.');
            }
            self::saveState($db,$data,$admin,$decision,$data['draft']);
            self::history($db,$data,$admin,$decision,$bulk?'bulk':'single',$reason,['previous_status'=>$data['status']]);
        });
    }

    public static function approve(DbConnection $db,string $key,string $token,bool $bulk,bool $acknowledged,string $reason,array $admin): int {
        self::authorize($admin);
        $reason=self::reason($reason);
        try {
            return TrainingCenterService::atomic($db,static function() use($db,$key,$token,$bulk,$acknowledged,$reason,$admin) {
                $data=self::detail($db,$key,true);
                self::verify($data,$token);
                if ($issue=self::issue($data,$bulk)) throw new InvalidArgumentException($issue);
                if (!$bulk && ($data['quality']['quality']!=='high' || $data['flags']) && !$acknowledged) {
                    throw new InvalidArgumentException('Bitte bestätige die Einzelprüfung der Qualitäts- und Warnhinweise.');
                }
                $changes=$data['plan']['changes'];
                $table=$data['scope']==='player'?'spieler':'youthplayer';
                $db->queryUpdate($changes,$table,'id = %d',$data['playerId']);
                $after=self::player($db,$data['scope'],$data['playerId'],true);
                self::saveState($db,$data,$admin,'approved',$data['draft']);
                return self::history($db,$data,$admin,'approved',$bulk?'bulk':'single',$reason,
                    ['before'=>self::snapshot($data['row']),'after'=>self::snapshot($after),'changed'=>array_keys($changes),
                        'name'=>$data['playerName'],'proposal'=>$data['proposal'],'quality'=>$data['quality'],
                        'revision'=>$data['revision'],'sofascore_id'=>$data['type']==='s'?$data['id']:null,
                        'transfermarkt_id'=>$data['source']['tm']??$data['row']['transfermarkt_player_id']??null]);
            });
        } catch (Throwable $error) {
            try {
                $data=self::detail($db,$key);
                self::history($db,$data,$admin,'failed',$bulk?'bulk':'single',$reason,
                    ['name'=>$data['playerName'],'error'=>$error instanceof InvalidArgumentException?$error->getMessage():'Datenbankfehler bei der Freigabe.']);
            } catch (Throwable $loggingError) {
                error_log('Spielerfreigabe: '.$loggingError->getMessage());
            }
            throw $error;
        }
    }

    public static function logEntry(DbConnection $db,int $id,bool $lock=false): ?array {
        $entry=self::rows($db,"SELECT * FROM player_assessment_review_log WHERE id=$id".($lock?' FOR UPDATE':''))[0]??null;
        if (!$entry) return null;
        $entry['detail']=self::decode($entry['data']);
        return $entry;
    }

    public static function rollback(DbConnection $db,int $logId,string $reason,array $admin): int {
        self::authorize($admin);
        $reason=self::reason($reason);
        return TrainingCenterService::atomic($db,static function() use($db,$logId,$reason,$admin) {
            $initial=self::logEntry($db,$logId);
            if (!$initial || $initial['action']!=='approved') throw new InvalidArgumentException('Freigabe wurde nicht gefunden.');
            // Use the same source → player → review lock order as approve.
            $data=self::detail($db,$initial['case_key'],true);
            $entry=self::logEntry($db,$logId,true);
            $log=$entry['detail'];
            if ($entry['player_scope']!==$data['scope'] || (int)$entry['player_id']!==$data['playerId'] || !$data['row']) {
                throw new InvalidArgumentException('Die Spieleridentität hat sich seit der Freigabe geändert. Bitte manuell prüfen.');
            }
            $scope=$data['scope'];
            $player=$data['playerId'];
            if (self::rows($db,"SELECT id FROM player_assessment_review_log WHERE reverted_log_id=$logId")
                || self::rows($db,"SELECT id FROM player_assessment_review_log WHERE player_scope='$scope' AND player_id=$player
                    AND id>$logId AND action IN ('approved','reverted') LIMIT 1")) {
                throw new InvalidArgumentException('Diese Freigabe wurde bereits zurückgenommen oder durch eine spätere Änderung abgelöst.');
            }
            if (self::snapshot($data['row'])!=$log['after']) {
                $fields=[];
                foreach (self::snapshot($data['row']) as $field=>$current) {
                    if (!array_key_exists($field,$log['after']) || $current!==$log['after'][$field]) $fields[]=$field;
                }
                throw new InvalidArgumentException('Seit der Freigabe geänderte Werte: '.implode(', ',$fields).'. Bitte manuell korrigieren.');
            }
            $table=$scope==='player'?'spieler':'youthplayer';
            $changes=array_intersect_key($log['before'],array_flip($log['changed']));
            $db->queryUpdate($changes,$table,'id = %d',$player);
            if ($log['revision']===$data['revision']) self::saveState($db,$data,$admin,'reverted',$data['draft']);
            return self::history($db,$data,$admin,'reverted','single',$reason,
                ['name'=>$data['playerName'],'before'=>$log['after'],'after'=>$log['before'],'changed'=>$log['changed']],$logId);
        });
    }

    public static function refresh(DbConnection $db,string $key,string $token,string $reason,array $admin): string {
        if (str_starts_with($key,'s:')) throw new InvalidArgumentException('Sofascore-Bewertungen sind archiviert.');
        self::authorize($admin);
        [$type,$id]=self::parseKey($key);
        $reason=self::reason($reason);
        if ($type==='s') {
            return ExternalPlayerIdentityService::lock($db,static function() use($db,$id,$key,$token,$reason,$admin) {
                return TrainingCenterService::atomic($db,static function() use($db,$id,$key,$token,$reason,$admin) {
                    $data=self::detail($db,$key,true);
                    self::verify($data,$token);
                    if (!$data['identity']) throw new InvalidArgumentException('Bitte zuerst die Spieleridentität klären.');
                    SofascoreImportService::refreshAssessment($db,$id);
                    self::history($db,$data,$admin,'refreshed','single',$reason,['previous_revision'=>$data['revision']]);
                    return $key;
                });
            });
        }
        if ($type==='h') {
            $data=self::detail($db,$key);
            self::verify($data,$token);
            $entry=self::rows($db,"SELECT factors_json FROM core_player_development_run WHERE id=$id")[0];
            $factors=self::decode($entry['factors_json']);
            if (empty($factors['review_splits'])) {
                throw new InvalidArgumentException('Für diesen älteren Vorschlag sind die Berechnungseingaben nicht gespeichert. Bitte die Leistungsdaten erneut importieren.');
            }
            $request='review-'.substr(hash('sha256',$key.$data['current']),0,40);
            PlayerDevelopmentPipelineService::assessHistorical($db,$data['scope']==='youthplayer',$data['playerId'],
                $factors['review_splits'],(int)$factors['mode'],(array)$factors['policy'],$request);
            $prefix=$data['scope']==='youthplayer'?'youth':'senior';
            $lookup=self::quote($db,$prefix.'-assessment:'.$data['playerId'].':'.$request);
            $new=self::rows($db,"SELECT id FROM core_player_development_run WHERE idempotency_key=$lookup")[0]??[];
            self::history($db,$data,$admin,'refreshed','single',$reason,['new_id'=>$new['id']??null]);
            return 'h:'.(int)$new['id'];
        }
        throw new InvalidArgumentException('Für diesen Spieler liegt noch kein Vorschlag vor.');
    }

    public static function identity(DbConnection $db,string $key,string $token,array $link,string $reason,array $admin): void {
        if (str_starts_with($key,'s:')) throw new InvalidArgumentException('Sofascore-Bewertungen sind archiviert.');
        self::authorize($admin);
        $reason=self::reason($reason);
        [$type,$id]=self::parseKey($key);
        if ($type!=='s' || (!$link['tm'] && !$link['manual'])) throw new InvalidArgumentException('Bitte eine Sofascore-Zuordnung eingeben.');
        $before=[];
        SofascoreImportService::link($db,$id,$link['tm'],$link['manual'],
            static function() use($db,$key,$token,&$before) {
                $before=self::detail($db,$key,true);
                self::verify($before,$token);
            },
            static function(array $result) use($db,$key,$reason,$admin,&$before) {
                $target=$result['target'];
                self::history($db,['key'=>$key,'scope'=>$target['scope']??'','playerId'=>$target['id']??0],
                    $admin,'identity','single',$reason,['old'=>$before['source']['target']??null,'new'=>$target,
                    'name'=>$result['profile']['name'],'old_tm'=>$before['source']['tm']??null,'new_tm'=>$result['tm']]);
            });
    }
}
