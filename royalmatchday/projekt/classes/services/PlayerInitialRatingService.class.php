<?php

/** Initial rating preview. The current in-game strength is never an input. */
final class PlayerInitialRatingService
{
    private const MIN_SAMPLE = 25;
    private const REFERENCE_DATE = '2026-07-01';
    private const SOFASCORE_DOMESTIC = [17=>['GB-ENG',1],8=>['ES',1],35=>['DE',1]];
    private const FORMATIONS = [
        '4-3-3'=>['T','LV','IV','IV','RV','DM','ZM','ZM','LS','MS','RS'],
        '4-2-3-1'=>['T','LV','IV','IV','RV','DM','ZM','LM','OM','RM','MS'],
        '4-4-2'=>['T','LV','IV','IV','RV','LM','ZM','ZM','RM','MS','MS'],
        '3-5-2'=>['T','IV','IV','IV','LM','DM','ZM','OM','RM','MS','MS'],
    ];

    public static function storedInputs(DbConnection $db,array $player,?array $league=null,?array $incoming=null,
        bool $allowBookValue=false,bool $inspectUnassigned=false): array
    {
        $tm = (int)($player['transfermarkt_player_id'] ?? 0);
        $state=json_decode((string)($player[GamePlayerDevelopmentService::STATE]??''),true);
        $birthday = ($state['initial_rating_birth_verified']??true) ? (string)($player['geburtstag']??'') : '';
        $linked = $incoming ?? self::fmSource($db,$player);
        $sourceBirth=(string)($linked['birthday']??'');
        $conflict=self::date($birthday) && self::date($sourceBirth) && $sourceBirth!==$birthday;
        $matchesIdentity=$linked && !$conflict;
        $asOf=max(CompetitionStrengthService::RATING_DATA_DATE,gmdate('Y-m-d'));
        $market=$league || $inspectUnassigned?self::marketEvidence($db,$player,$state??[],$asOf,$allowBookValue):[];
        $min = $linked['potential_min'] ?? null;
        $max = $linked['potential_max'] ?? null;
        $position=($player['position_main']??'')?:PlayerAttributeDefinitionService::defaultMainPositionFromGroup($player['position']??'');
        return ['birthday'=>$birthday,'age'=>$player['age']??null,'position_main'=>$position,'fm_source'=>$linked,
            'identity_key'=>(string)($tm?:($player['id']??'')),
            'fm_id'=>$linked['id']??($player['fminside_player_id']??null),
            'fm_strength'=>$linked['strength']??($player['fminside_rating']??null),
            'fm_potential'=>$min!==null && $max!==null ? ($min+$max)/2 : null,
            'fm_status'=>$matchesIdentity?'confirmed':'unconfirmed',
            'real_market_value'=>$market['value']??null,
            'market_date'=>$market['date']??'','market_source'=>$market['source']??null,'market_issue'=>$market['issue']??null,
            'market_book_value'=>$market['book_value']??false,'as_of'=>$asOf,
            'performances'=>self::storedPerformance($db,$tm,$birthday,$position,$league)];
    }

    public static function fmSource(DbConnection $db,array $player): ?array
    {
        if (!PlayerDataEngineService::ready($db)) return null;
        $tm=(int)($player['transfermarkt_player_id']??0);
        if ($tm && ($linked=PlayerDataEngineService::linkedSource($db,$tm))!==null) return $linked;
        $id=(string)($player['fminside_player_id']??'');
        if (!$id || empty($player['id']) || empty($player['fminside_player_url'])) return null;
        $modernBinding=RmdSpotlightService::query($db,'SELECT fm_id FROM rmd_fm_identity WHERE tm_id=?',[$tm])[0]['fm_id']??null;
        if ($modernBinding!==null && $modernBinding!==$id) return null;
        if (!$tm) {
            try { $reference=FMInsideSourceParser::source($player['fminside_player_url'],'players'); }
            catch (DomainException $error) { return null; }
            if ($reference['id']!==$id || PlayerDataEngineService::transfermarktLink($db,$id)) return null;
            return PlayerDataEngineService::latest($db,$id,$reference['edition']);
        }
        $other=RmdSpotlightService::query($db,"SELECT id FROM spieler
            WHERE (fminside_player_id=? OR transfermarkt_player_id=?) AND id<>? LIMIT 1",[$id,$tm,(int)$player['id']]);
        $bound=PlayerDataEngineService::transfermarktLink($db,$id);
        return self::legacyFmSource($player,!$other && (!$bound || $bound===$tm));
    }

    public static function legacyFmSource(array $player,bool $unique): ?array
    {
        $strength=self::rating($player['fminside_rating']??null);
        if (!$unique || $strength===null || empty($player['fminside_player_url'])) return null;
        try {
            $source=FMInsideSourceParser::source($player['fminside_player_url'],'players');
        } catch (DomainException $error) {
            return null;
        }
        if ($source['id']!==(string)($player['fminside_player_id']??'')) return null;
        $potential=self::rating($player['fminside_potential']??null);
        return $source+['strength'=>$strength,'potential_min'=>$potential,'potential_max'=>$potential,'stored_player_reference'=>true];
    }

    private static function marketEvidence(DbConnection $db,array $player,array $state,string $asOf,bool $allowBookValue): array
    {
        $tm=(int)($player['transfermarkt_player_id']??0);
        $evidence=[];
        $stored=$state['initial_rating_market']??[];
        if ($tm && (int)($stored['tm_id']??0)===$tm && ($stored['source']??'')==='Transfermarkt' && (int)($stored['value']??0)>0) {
            $evidence[]=['value'=>(int)$stored['value'],'date'=>(string)($stored['observed_on']??''),'source'=>'Transfermarkt · Quellenwert'];
        }
        if ($tm && !empty($player['id'])) {
            $mapping=ImportGovernanceService::MAPPING_TABLE;
            $items=ImportGovernanceService::QUEUE_ITEM_TABLE;
            $inputs=[];
            if (ImportGovernanceService::tableExists($db,$items)) {
                $inputs=RmdSpotlightService::query($db,"SELECT raw_json AS payload, created_at AS captured_at FROM $items
                    WHERE source='transfermarkt' AND entity_type='roster_sync' AND external_id=? AND internal_type='player'
                    AND internal_id=? AND status='applied' AND match_confidence>=90 ORDER BY created_at DESC,id DESC",
                    [(string)$tm,(int)$player['id']]);
            }
            if (ImportGovernanceService::tableExists($db,$mapping)
                && RmdSpotlightService::query($db,"SHOW COLUMNS FROM $mapping LIKE 'payload_json'")) {
                $inputs=array_merge($inputs,RmdSpotlightService::query($db,"SELECT payload_json AS payload,updated_at AS captured_at
                    FROM $mapping WHERE source='transfermarkt' AND entity_type='player' AND external_id=?
                    AND internal_type='player' AND internal_id=? AND confidence>=90",[(string)$tm,(int)$player['id']]));
            }
            foreach ($inputs as $input) {
                $payload=json_decode((string)($input['payload']??''),true);
                $value=(int)($payload['marktwert_eur']??0);
                if ($value<=0 || (int)($payload['tm_player_id']??0)!==$tm) continue;
                $birth=(string)($payload['birthday']??'');
                if (self::date($birth) && self::date((string)($player['geburtstag']??'')) && $birth!==$player['geburtstag']) continue;
                $time=(int)($input['captured_at']??0);
                $evidence[]=['value'=>$value,'date'=>$time>0?gmdate('Y-m-d',$time):'','source'=>'Transfermarkt · gespeicherter Kaderimport'];
            }
        }
        usort($evidence,static fn($a,$b)=>strcmp($b['date'],$a['date']));
        $at=new DateTimeImmutable($asOf);
        $oldest=$at->modify('-18 months')->format('Y-m-d');
        foreach ($evidence as $entry) {
            if (self::date($entry['date']) && $entry['date']>=$oldest && $entry['date']<=$asOf) return $entry;
        }
        if ($allowBookValue) {
            foreach ($evidence as $entry) {
                if ($entry['date']==='') return $entry+['book_value'=>true,'issue'=>'Transfermarkt-Beleg ohne Importdatum ausdrücklich freigegeben'];
            }
            if ((int)($player['marktwert']??0)>0) return ['value'=>(int)$player['marktwert'],'date'=>'',
                'source'=>'Freigegebener RMD-Bestandsmarktwert','book_value'=>true,
                'issue'=>'Externe Herkunft und historisches Datum des Bestandsmarktwerts unbelegt'];
        }
        return ['issue'=>$evidence?
            ($evidence[0]['date']===''?'Transfermarkt-Beleg ohne Importdatum, Bestandsfreigabe fehlt':'Transfermarkt-Beleg außerhalb des zulässigen Zeitfensters'):
            'Kein Transfermarkt-Importbeleg mit Marktwert, RMD-Bestandswert nicht freigegeben'];
    }

    public static function transfermarktEvidence(array $state,array $source,int $tmClub,string $date): array
    {
        $tm=(int)($source['tm_player_id']??0);
        if (!$tm || !$tmClub) return $state;
        $state['initial_rating_origin']=['tm_id'=>$tm,'tm_club_id'=>$tmClub,
            'season'=>CompetitionStrengthService::RATING_SEASON,'observed_on'=>$date];
        $value=(int)($source['marktwert_eur']??0);
        if ($value>0 && $date>=($state['initial_rating_market']['observed_on']??'')) {
            $state['initial_rating_market']=['value'=>$value,'observed_on'=>$date,'source'=>'Transfermarkt','tm_id'=>$tm];
        }
        return $state;
    }

    public static function refreshTransfermarktEvidence(DbConnection $db,int $player,array $source,int $tmClub): void
    {
        if (!$tmClub || empty($source['tm_player_id'])) return;
        $save=static function()use($db,$player,$source,$tmClub) {
            $key=GamePlayerDevelopmentService::STATE;
            $stored=RmdSpotlightService::query($db,"SELECT $key,transfermarkt_player_id FROM spieler WHERE id=? FOR UPDATE",[$player])[0]??null;
            if (!$stored || (int)$stored['transfermarkt_player_id']!==(int)$source['tm_player_id']) return;
            $state=json_decode((string)$stored[$key],true)?:[];
            $next=self::transfermarktEvidence($state,$source,$tmClub,gmdate('Y-m-d'));
            if ($next!==$state) RmdSpotlightService::query($db,"UPDATE spieler SET $key=? WHERE id=?",
                [json_encode($next,JSON_THROW_ON_ERROR),$player]);
        };
        if (TrainingCenterService::inTransaction($db)) $save();
        else TrainingCenterService::atomic($db,$save);
    }

    private static function storedPerformance(DbConnection $db,int $tm,string $birthday,string $position,?array $league): array
    {
        if (!$tm || !self::date($birthday) || !ImportGovernanceService::tableExists($db,'sofascore_player')) return [];
        $matches=RmdSpotlightService::query($db,'SELECT result FROM sofascore_player WHERE transfermarkt_id=? LIMIT 2',[$tm]);
        if (count($matches)!==1) return [];
        $stored=json_decode((string)$matches[0]['result'],true);
        if (!in_array($stored['status']??'',['linked','manual'],true) || ($stored['profile']['birthday']??'')!==$birthday) return [];
        $fields=match (PlayerRatingService::group($position)) {
            'T'=>['save','claims','distribution'],
            'IV','AV'=>['duels','interceptions','passing'],
            'DM','ZM'=>['passing','interceptions','creation'],
            'OM','FL'=>['creation','dribbling','finishing'],
            'MS'=>['finishing','creation','duels'],
        };
        $output=[];
        foreach ($stored['seasons']??[] as $segment) {
            $id=(int)($segment['competition_id']??0);
            $reference=self::SOFASCORE_DOMESTIC[$id]??null;
            $season=(int)gmdate('Y',(int)($segment['start']??0));
            $minutes=(int)($segment['minutes']??0);
            if (!$reference || $minutes<180 || !empty($segment['youth']) || !empty($segment['conflict'])
                || !in_array($season,[2024,2025,2026],true)) continue;
            $index=self::competitionIndex($reference,$season,$league);
            $note=$segment['rating']??null;
            $score=is_numeric($note)&&$note>=3&&$note<=10?65+18*($note-6.7):null;
            $stats=[];
            foreach ($fields as $field) {
                $value=$segment['metrics'][$field.'_percentile']??null;
                if (is_numeric($value) && $value>=0 && $value<=100) $stats[]=(float)$value;
            }
            if (count($stats)>=2) {
                $role=65+.45*(array_sum($stats)/count($stats)-50);
                $score=$score===null?$role:.65*$score+.35*$role;
            }
            if ($score!==null) $output[]=['season'=>$season,'minutes'=>$minutes,'lqi'=>$index,'position_score'=>self::clamp($score),
                'quality'=>(float)($segment['quality']??.5)];
        }
        return $output;
    }

    private static function competitionIndex(array $reference,int $season,?array $league): float
    {
        [$country,$tier]=$reference;
        if ($season===CompetitionStrengthService::RATING_SEASON && ($league['country']??null)===$country
            && (int)($league['tier']??0)===$tier && (int)($league['active']??0)) {
            return (float)$league['lqi'];
        }
        return (float)CompetitionStrengthService::ratingDefaults($country,$tier)['lqi'];
    }

    public static function evaluate(array $player, ?array $league, array $calibration = []): array
    {
        $age = self::ageAt($player['birthday']??'', $player['as_of']??self::REFERENCE_DATE);
        $storedAge=(int)($player['age']??0);
        $ageFromStock=!$age && $storedAge>=12 && $storedAge<=65;
        if ($ageFromStock) $age=$storedAge;
        $raw = self::rating($player['fm_strength'] ?? null);
        $confirmed = ($player['fm_status'] ?? '') === 'confirmed' && $raw !== null;
        $competition = ($league['active'] ?? true) ? $league : null;
        $index = $competition ? (float)$competition['lqi'] : null;
        $reference = $competition ? ((float)$competition['rating_low'] + (float)$competition['rating_high']) / 2 : null;
        if ($competition && isset($competition['country'],$competition['tier'])) {
            $starting=CompetitionStrengthService::ratingDefaults($competition['country'],(int)$competition['tier']);
            if ($starting) $reference=self::clamp($reference + .35*($index-$starting['lqi']));
        }
        $sample = $calibration['fm_median'] ?? null;
        $first = ($player['squad'] ?? 'first') === 'first';
        $sampleSize=(int)($calibration['fm_count']??0);
        // FMInside's input is already on an international scale. A local cohort can inform
        // the missing-source prior, but it does not shift confirmed FMInside players.
        $empirical=$first && !$confirmed && $reference!==null && is_numeric($sample)
            && $sampleSize>=self::MIN_SAMPLE && !empty($calibration['representative']);
        $fm=$confirmed?$raw:null;
        $marketTrace=[];
        $market=$first?self::market($player,$age,$marketTrace):null;
        $performance=$first?self::performance($player['performances']??[]):null;
        $flags = [];
        if (!$age) $flags[] = 'Geburtsdatum fehlt oder ist ungültig';
        if ($ageFromStock) $flags[] = 'Alter aus dem Spielerstammsatz';
        if (!$competition) $flags[] = 'Reale Ligareferenz fehlt';
        if (!$confirmed) $flags[] = $raw === null ? 'FMInside-Stärke fehlt' : 'FMInside-Zuordnung ungeklärt';
        if (!empty($player['market_issue'])) $flags[]=$player['market_issue'];
        elseif ($market === null) $flags[] = 'Kein verwendbarer Marktwert';
        if ($performance === null) $flags[] = 'Keine ausreichend belegte Positionsleistung';
        if ($first && !$confirmed && !$empirical) $flags[]='Ersatzbewertung mit fester Ligareferenz. Repräsentative Ligastichprobe fehlt.';
        $potential = $confirmed ? self::rating($player['fm_potential'] ?? null) : null;
        if ($potential === null) $flags[] = 'Quellpotenzial fehlt';
        $fmWeight=$confirmed?100:0;
        $marketWeight=0;
        $performanceWeight=0;
        $prior=$empirical?0.75*$reference+0.25*(float)$sample:($reference??40.0);
        $priorWeight=$confirmed?0:100-$marketWeight-$performanceWeight;
        $total=$fmWeight+$marketWeight+$performanceWeight+$priorWeight;
        $weights=['fm'=>$fmWeight*100/$total,'market'=>$marketWeight*100/$total,
            'performance'=>$performanceWeight*100/$total,'reference'=>$priorWeight*100/$total];
        $base=$fm??$prior;
        $marketAdjustment=$market===null?0.0:$weights['market']/100*($market-$base);
        $performanceAdjustment=$performance===null?0.0:$weights['performance']/100*($performance-$base);
        $strength=self::clamp($base+$marketAdjustment+$performanceAdjustment);
        $status=$confirmed?(!$flags?'Vollständig bewertet':'Teilweise bewertet')
            :($raw!==null?'Unsichere Zuordnung':'Vorläufige Ersatzbewertung');
        $correction=$confirmed?PlayerRatingService::precise($strength-$fm):null;
        if ($correction!==null && abs($correction)>3) {
            $flags[]=abs($correction)>6?'Gesonderte Prüfung: Abweichung vom FMInside-Rohwert über 6 Punkte':
                'Erweiterte Plausibilitätsprüfung: Abweichung vom FMInside-Rohwert über 3 Punkte';
        }
        return ['strength'=>PlayerRatingService::precise(self::clamp($strength)),'fm_original'=>$raw,'fm_calibrated'=>$fm,'potential'=>$potential,
            'market'=>$market,'performance'=>$performance,'minutes'=>array_sum(array_column($player['performances']??[],'minutes')),'status'=>$status,'flags'=>$flags,'age'=>$age,
            'market_value'=>$player['real_market_value']??null,'market_date'=>$player['market_date']??null,
            'market_source'=>$player['market_source']??null,'market_book_value'=>!empty($player['market_book_value']),
            'weights'=>$weights,'fm_delta'=>$correction,'market_signal'=>$market,
            'market_trace'=>$marketTrace,
            'sample_reason'=>!$first?'Kaderbereich ohne Ligastichprobe':($confirmed?
                'Bestätigter FMInside-Rohwert. Die Ligastichprobe wird für Ersatzbewertungen verwendet.':
                ($empirical?'Repräsentative Stichprobe für die Ersatzbewertung.':'Feste Ligareferenz für die Ersatzbewertung.')),
            'market_adjustment'=>$market===null?null:PlayerRatingService::precise($marketAdjustment),
            'performance_adjustment'=>$performance===null?null:PlayerRatingService::precise($performanceAdjustment),
            'league_adjustment'=>$empirical?PlayerRatingService::precise($prior-$reference):null,
            'sample_size'=>$sampleSize,'sample_used'=>$empirical?$sampleSize:0,'minimum_sample'=>self::MIN_SAMPLE,
            'lqi'=>$index,'competition'=>$competition['name']??null,'lqi_version'=>$competition['version']??null,
            'source'=>$confirmed?'FMInside':'RMD-Referenz',
            'version'=>CompetitionStrengthService::RATING_MODEL];
    }

    private static function marketCurve(float $euros): float
    {
        $logValue=log10($euros/100000);
        // The extra curvature starts at €10m and keeps the lower value bands gradual.
        return 40+16*$logValue+1.95*max(0,$logValue-2)**2;
    }

    private static function market(array $player,int $age,array &$trace): ?float
    {
        $value = (float)($player['real_market_value'] ?? 0);
        $date = self::date($player['market_date'] ?? '');
        $at = new DateTimeImmutable($player['as_of'] ?? self::REFERENCE_DATE);
        $approvedUndated=!empty($player['market_book_value']) && ($player['market_date']??'')==='';
        if (!is_finite($value) || $value<=0 || (!$approvedUndated && (!$date || $date>$at || $date<$at->modify('-18 months')))) return null;
        $group = PlayerRatingService::group($player['position_main'] ?? '');
        $positionFactor = match ($group) { 'T'=>.45, 'IV','AV'=>.72, 'MS','FL'=>1.2, default=>1.0 };
        $ageFactor = !$age ? 1 : exp(max(-.5,min(.5,(25-$age)*.045)));
        $normalizedValue=$value/($positionFactor*$ageFactor);
        $score=self::marketCurve($normalizedValue);
        $support = $approvedUndated?1.0:1-min(.5,(int)$date->diff($at)->days/1095);
        $trace=['raw_signal'=>self::marketCurve($value),'age_factor'=>$ageFactor,'position_factor'=>$positionFactor,
            'normalized_value'=>$normalizedValue,'age_position_signal'=>$score,
            'date_support'=>$support,'approved_undated'=>$approvedUndated];
        return self::clamp(50 + $support * ($score - 50));
    }

    private static function performance(array $rows): ?float
    {
        $weighted = $minutes = $qualifiedWeight = 0.0;
        foreach ($rows as $row) {
            $season = (int)($row['season'] ?? 0);
            $score = self::rating($row['position_score'] ?? null);
            $level = self::rating($row['lqi'] ?? null);
            $played = min(3600, (int)($row['minutes'] ?? 0));
            if ($score === null || $level === null || $played < 1 || !in_array($season,[2024,2025,2026],true)) continue;
            $weight = $played * match ($season) {2024=>.25, 2025=>.65, default=>1.0};
            $reliable = $weight*self::clamp((float)($row['quality']??1),.2,1);
            $qualifiedWeight += $reliable;
            $weighted += $reliable*self::clamp($score - .35 * (100 - $level));
            $minutes += $weight;
        }
        return $minutes >= 450 && $qualifiedWeight >= 225 ? $weighted / $qualifiedWeight : null;
    }

    private static function date(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    private static function ageAt(string $birth,string $asOf): int
    {
        $date = self::date($birth);
        $asOf = new DateTimeImmutable($asOf);
        if (!$date || $date > $asOf) return 0;
        $age = $date->diff($asOf)->y;
        return $age >= 12 && $age <= 65 ? $age : 0;
    }

    private static function rating($value): ?float
    {
        return is_numeric($value) && (float)$value >= 1 && (float)$value <= 100 ? (float)$value : null;
    }

    private static function clamp(float $value, float $min = 1, float $max = 100): float
    {
        return PlayerRatingService::clamp($value,$min,$max);
    }

    public static function teamStrength(array $players): array
    {
        $profis = [];
        foreach ($players as $player) {
            if (($player['squad'] ?? 'first') !== 'first' || !empty($player['loaned_out'])) continue;
            $strength = self::rating($player['rating'] ?? null);
            if ($strength === null) continue;
            $positions = array_values(array_filter(array_map(static fn($v)=>trim((string)$v),
                [$player['position_main'] ?? '',$player['position_second'] ?? '',$player['position_third'] ?? ''])));
            $profis[(int)$player['id']] = ['rating'=>$strength,'attributes'=>$player,'positions'=>array_map([PlayerRatingService::class,'position'],$positions)];
        }
        $best = null;
        foreach (self::FORMATIONS as $formation=>$slots) {
            $lineup = self::assign($profis,$slots,true);
            if ($lineup && ($best === null || $lineup['score'] > $best['score'])) $best = $lineup + ['formation'=>$formation];
        }
        $mean = $profis ? PlayerRatingService::precise(array_sum(array_column($profis,'rating')) / count($profis)) : null;
        if (!$best) return ['formation'=>null,'lineup'=>null,'bench'=>null,'overall'=>null,'mean'=>$mean,'coverage'=>0];
        $remaining = array_diff_key($profis,array_fill_keys($best['ids'],true));
        $bench = self::assign($remaining,['T','IV','RV','DM','ZM','LS','MS'],false);
        $first = $best['score']/11;
        $second = ($bench['score']??0)/7;
        return ['formation'=>$best['formation'],'lineup'=>PlayerRatingService::precise($first),'bench'=>PlayerRatingService::precise($second),
            'overall'=>PlayerRatingService::precise(.7*$first+.3*$second),'mean'=>$mean,'coverage'=>count($bench['ids']??[]),
            'lineup_ids'=>$best['ids'],'bench_ids'=>$bench['ids']??[]];
    }

    private static function assign(array $players, array $slots, bool $complete): ?array
    {
        ksort($players,SORT_NUMERIC);
        $states = [0=>['score'=>0.0,'ids'=>[]]];
        foreach ($players as $id=>$player) {
            if (!$player['positions']) continue;
            [$main,$second,$third] = $player['positions'] + [1=>'',2=>''];
            $suitable = [];
            foreach ($slots as $i=>$target) {
                if (($target==='T') !== in_array('T',$player['positions'],true)) continue;
                $loss = SimulationHelper::getPositionStrengthReduction($target,$main,$second,$third);
                if ($loss <= 15) {
                    $suitable[$i]=PlayerRatingService::matchStrength($player['attributes'],$player['rating'],$target,$main,$second,$third);
                }
            }
            $previous = $states;
            foreach ($previous as $mask=>$state) {
                foreach ($suitable as $i=>$score) {
                    $bit = 1<<$i;
                    if ($mask & $bit) continue;
                    $next = $mask | $bit;
                    $value = $state['score'] + $score;
                    if ($value > ($states[$next]['score']??-1)) $states[$next]=['score'=>$value,'ids'=>[...$state['ids'],$id]];
                }
            }
        }
        if ($complete) return $states[(1<<count($slots))-1] ?? null;
        return array_reduce($states,static fn($best,$entry)=>$entry['score']>$best['score']?$entry:$best,$states[0]);
    }
}
