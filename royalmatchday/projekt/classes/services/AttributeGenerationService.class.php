<?php

final class AttributeGenerationService {
    public const VERSION = '1.5.0';
    public const MODES = [
        'analysis' => 'Nur analysieren',
        'missing' => 'Fehlende Attribute ergänzen',
        'generated' => 'Generierte Attribute neu initialisieren',
        'full' => 'Vollständige Neuinitialisierung',
        'repair' => 'Unplausible Attribute korrigieren',
    ];

    private const FAMILIES = [
        'speed'=>['antritt','schnelligkeit','beschleunigung','tempowechsel','tempo'],
        'control'=>['technik','ballannahme','ballkontrolle','dribbling','eins_gegen_eins_offensiv','pressingresistenz'],
        'pass'=>['passspiel_kurz','passspiel_lang','passgenauigkeit','uebersicht','steilpaesse','ballverteilung','abschlaege'],
        'finish'=>['abschluss','schusskraft','abschluss_distanz','abschluss_unter_druck','chancenverwertung','elfmeter','kaltschnaeuzigkeit'],
        'defend'=>['zweikampf','tackling','defensivverhalten','balleroberung','abfangverhalten','defensives_stellungsspiel','defensivlaufwege'],
        'mental'=>['konzentration','antizipation','spielintelligenz','entscheidungsverhalten','kommunikation','positionierung','stellungsspiel'],
        'air'=>['kopfballspiel','sprungkraft','strafraumbeherrschung'],
        'engine'=>['ausdauer','belastbarkeit','laufstaerke'],
        'body'=>['robustheit','koerperbalance','koerperkraft'],
        'creative'=>['kreativitaet'],
        'movement'=>['offensivlaufwege'],
    ];
    private const SLOT_ALIASES = [
        'tempo'=>'schnelligkeit','reflexe'=>'reaktionsgeschwindigkeit','passspiel'=>'passspiel_kurz',
        'passspiel_sicher'=>'passgenauigkeit','flanken'=>'flankenpraezision','flanken_hineinziehen'=>'flankenpraezision',
        'flanken_schuss_distanz'=>'flankenpraezision','laufstaerke'=>'ausdauer','entscheidungsfreude'=>'entscheidungsverhalten',
        'rueckwaertsarbeit'=>'defensivlaufwege','spielwitz'=>'kreativitaet',
    ];

    public static function metadata(array $row): array {
        return (json_decode((string)($row[GamePlayerDevelopmentService::STATE]??''), true)['attribute_generation']??[]);
    }

    public static function slotAttributeKey(string $key): string {
        return self::SLOT_ALIASES[$key]??$key;
    }

    public static function supports(array $row): bool {
        if (!array_key_exists(GamePlayerDevelopmentService::STATE,$row)) return false;
        foreach (PlayerRatingService::weights($row['position_main']??'ZM') as $key=>$_) {
            if (!array_key_exists('ga_'.$key,$row)) return false;
        }
        return true;
    }

    public static function original(array $row, array $source=[]): array {
        $attributes=json_decode((string)($row['fminside_attributes_json']??''),true)?:[];
        foreach ($source['attributes']??[] as $key=>$value) $attributes[$key]=$value['display'];
        $position=PlayerRatingService::position($row['position_main']??'ZM');
        return array_column(array_filter(FMInsideImportService::mapPublicAttributes($attributes,$position),
            static fn(array $item):bool=>$item['type']==='FMInside'),'value','column');
    }

    public static function blankAttributes(): array {
        return array_fill_keys(array_merge(
            array_map(static fn(string $key):string=>'ga_'.$key,PlayerGlobalAttributeService::getAllAttributeKeys()),
            array_map(static fn(int $index):string=>'pa_'.$index,range(1,8)),
            ['standard_corner','standard_freekick','standard_penalty']),null);
    }

    public static function storedObservations(DbConnection $db,int $tm): array {
        if ($tm<1 || !ImportGovernanceService::tableExists($db,'sofascore_player')) return [];
        $rows=RmdSpotlightService::query($db,'SELECT result FROM sofascore_player WHERE transfermarkt_id=? LIMIT 2',[$tm]);
        if (count($rows)!==1) return [];
        $document=json_decode((string)$rows[0]['result'],true)?:[];
        return in_array($document['status']??'',['linked','manual'],true)?($document['proposal']['attributes']??[]):[];
    }

    public static function recordManualChanges(array $row,array $changes): ?string {
        if (!array_key_exists(GamePlayerDevelopmentService::STATE,$row)) return null;
        $state=json_decode((string)($row[GamePlayerDevelopmentService::STATE]??''),true)?:[];
        $record=$state['attribute_generation']??[];
        $locked=false;
        foreach (array_intersect_key($changes,self::blankAttributes()) as $key=>$value) {
            if ((string)($row[$key]??'')===(string)$value) continue;
            $record['locks'][]=$key;
            $record['values'][$key]=(int)$value;
            $record['origins'][$key]='Manuell';
            $locked=true;
        }
        if (!$locked) return null;
        $record['locks']=array_values(array_unique($record['locks']));
        $state['attribute_generation']=$record;
        return json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }

    public static function generate(array $row, bool $youth, string $mode, array $original=[], ?float $target=null, ?int $at=null, bool $initializeStyles=false): array {
        $at??=time();
        $columns=array_intersect_key($row,PlayerPlayingStyleService::toDbColumns([]));
        $current=array_map(static fn($value):string=>(string)$value,$columns);
        $old=self::metadata($row);
        $tracked=isset($old['auto_playstyles']) && $old['auto_playstyles']==$current;
        $canAssign=$columns && (($initializeStyles && ($tracked || !array_filter($current))) || ($mode==='club' && $tracked))
            && PlayerPlayingStyleService::isEnabled();
        $result=self::buildProfile($row,$youth,$mode,$original,$target,$at);
        if (!$canAssign) {
            if ($tracked) $result['auto_playstyles']=$current;
            return $result;
        }

        $position=$result['position'];$strength=$result['target'];
        $existing=PlayerPlayingStyleService::fromDbRow(['position_main'=>$position]+$current);
        $neutral=array_filter($current)
            ?self::buildProfile(array_replace($row,PlayerPlayingStyleService::toDbColumns([])),$youth,$mode,$original,$target,$at)
            :$result;
        $evidence=PlayerPlayingStyleService::assignmentWeightsForProfile($position,$neutral['values'],$strength);
        $styleIds=$initializeStyles
            ?PlayerPlayingStyleService::profileAssignments($position,$neutral['values'],$strength,$result['age'],$result['seed'])
            :array_values(array_intersect($existing,array_keys($evidence)));
        $make=static fn(array $ids):array=>$ids
            ?self::buildProfile(array_replace($row,PlayerPlayingStyleService::toDbColumns($ids)),$youth,$mode,$original,$target,$at)
            :$neutral;
        $result=$make($styleIds);
        $supported=array_keys(PlayerPlayingStyleService::assignmentWeightsForProfile($position,$result['values'],$strength));
        $validated=array_values(array_intersect($styleIds,$supported));
        if ($validated!==$styleIds) {
            $styleIds=$validated;
            $result=$make($styleIds);
        }
        $supported=array_keys(PlayerPlayingStyleService::assignmentWeightsForProfile($position,$result['values'],$strength));
        if (($result['conflict'] && !$neutral['conflict']) || array_diff($styleIds,$supported)) {
            $styleIds=[];
            $result=$neutral;
        }
        if ($existing!==$styleIds && !$initializeStyles) $result['flags'][]='Automatische Spielstile anhand der Fähigkeiten überprüft.';
        $assigned=array_intersect_key(PlayerPlayingStyleService::toDbColumns($styleIds),$columns);
        $result['auto_playstyles']=$assigned;
        foreach ($assigned as $key=>$value) if ($current[$key]!==$value) $result['changes'][$key]=$value;
        return $result;
    }

    private static function buildProfile(array $row,bool $youth,string $mode,array $original,?float $target,int $at): array {
        $old=self::metadata($row);
        $position=PlayerRatingService::position($row['position_main']??PlayerAttributeDefinitionService::defaultMainPositionFromGroup($row['position']??''));
        $seed=$old['seed']??hash('sha256', !empty($row['transfermarkt_player_id'])
            ?'tm:'.$row['transfermarkt_player_id'] : (($youth?'youth:':'player:').($row['id']??0).':'.($row['geburtstag']??'').':'.($row['nachname']??$row['lastname']??'')));
        $age=(int)GamePlayerDevelopmentService::age($row,$at);
        $height=(int)($row['groesse']??0);
        $team=$youth?'youth':($row['generation_team']??$row['team_type']??'first');
        $estimated=false;
        $competition=$row['generation_competition']??CompetitionStrengthService::starter();
        $target??=(float)($row[$youth?'strength':'w_staerke']??0);
        $targetSource=$target>=1 && $target<=100?'Ausgangsstärke':null;
        if ($targetSource===null) {
            $state=json_decode((string)($row[GamePlayerDevelopmentService::STATE]??''),true)?:[];
            $fm=(int)($row['generation_fm_strength']
                ??(!empty($row['fminside_player_id'])?$row['fminside_rating']??null:null)
                ??(!empty($state['fm_reference']['id'])?$state['fm_reference']['strength']??null:null));
            if ($fm>=1 && $fm<=100) {
                $target=$fm;
                $targetSource='FMInside';
            }
        }
        if ($targetSource===null) {
            $estimated=true;
            $target=self::estimate($row,$age,$team,$competition);
            $targetSource='RMD-Schätzung';
        }
        $generationRules=$estimated?$competition:CompetitionStrengthService::starter();
        $secondary=[];
        foreach (['position_second','position_third'] as $field) if (!empty($row[$field])) {
            $alternative=PlayerRatingService::position($row[$field]);
            if ($alternative!==$position) $secondary[$alternative]=PlayerGlobalAttributeService::getPositionProfile($alternative);
        }
        $styleBias=[];
        $styles=[];$styleWeight=0.0;
        foreach (['ps_1'=>1.0,'ps_2'=>.6,'ps_3'=>.3] as $slot=>$weight) {
            $style=(string)($row[$slot]??'');
            if (!PlayerPlaystyleCatalog::isValidForPosition($style,$position) || in_array($style,$styles,true)) continue;
            $styles[]=$style;
            $styleWeight+=$weight;
            foreach (PlayerPlayingStyleService::profileForStyle($position,$style) as $skill=>$impact) {
                $styleBias[$skill]=($styleBias[$skill]??0)+$impact*$weight;
            }
        }
        $profile=PlayerGlobalAttributeService::getPositionProfile($position);
        $weights=PlayerRatingService::weights($position);
        if ($styleWeight) foreach ($styleBias as $skill=>$bias) {
            $scale=self::family($skill)==='speed'?2.0:3.5;
            $styleBias[$skill]=$scale*$bias/max(1.0,$styleWeight);
        }
        $center=0.0;
        foreach ($weights as $key=>$weight) $center+=($styleBias[$key]??0)*$weight/100;
        $group=PlayerRatingService::group($position);
        $mean=PlayerRatingService::attributeMeanForStrength($target);
        $flags=[];$limits=[];$values=[];$origins=[];$generated=[];
        if (!$age) $flags[]='Geburtsdatum unbekannt';
        if (empty($row['position_main'])) $flags[]='Hauptposition abgeleitet';
        if ($estimated) $flags[]='Ausgangsstärke geschätzt';
        if ($youth && $target>=80) $flags[]='Außergewöhnlich hohe Jugendstärke prüfen';
        if ($competition['index_value']!==null && abs($target-$competition['mean_value'])>2.5*$competition['spread']) {
            $flags[]='Individuelle Stärke außerhalb der üblichen Wettbewerbsverteilung';
        }
        $keys=[];
        foreach (PlayerGlobalAttributeService::getCategoryOrder() as $category) foreach (PlayerGlobalAttributeService::getCategoryAttributes($category) as $key) {
            $keys['ga_'.$key]=[$key,$category];
        }
        foreach (PlayerAttributeDefinitionService::getSlotDefinitions($position) as $i=>$slot) {
            $keys['pa_'.($i+1)]=[self::slotAttributeKey($slot['key']),$slot['cat']];
        }
        foreach (['corner'=>'flankenpraezision','freekick'=>'abschluss_distanz','penalty'=>'elfmeter'] as $standard=>$key) {
            if ($position!=='T') $keys['standard_'.$standard]=[$key,'offensive'];
        }
        foreach ($keys as $column=>[$key,$category]) {
            if (!array_key_exists($column,$row) || (str_starts_with($column,'ga_')
                && PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($key,$position))) continue;
            $family=self::family($key);
            $primary=isset($weights[$key]) || in_array($key,$profile,true);
            $secondarySkill=(bool)array_filter($secondary,static fn(array $p):bool=>in_array($key,$p,true));
            $physicalTrait=in_array($family,['speed','engine','air','body','beweglichkeit'],true);
            $weighted=isset($weights[$key]);
            $keeperSkill=$position==='T' && ($category==='gk' || in_array($key,
                ['reaktionsgeschwindigkeit','strafraumbeherrschung','elfmeter_halten','abschlaege','kommunikation'],true));
            $weak=!$secondarySkill && (($family==='defend' && in_array($group,['MS','FL','OM'],true))
                || ($family==='finish' && in_array($group,['IV','DM'],true))
                || (in_array($family,['air','body'],true) && $group==='FL'));
            $cap=self::cap($key,$family,$age,$group,$weighted,$weak,$target,$generationRules['age_limits'],$seed);
            $limits[$column]=$cap;
            $current=(int)($row[$column]??0);
            $known=$old['origins'][$column]??'Bestand';
            $manuallyLocked=in_array($column,$old['locks']??[],true) || $known==='Manuell';
            $locked=$manuallyLocked || ($mode!=='club' && ($known==='Entwickelt'
                || (isset($old['values'][$column]) && $current!==(int)$old['values'][$column])));
            $protected=$locked || ($known==='FMInside' && $current>=1 && $current<=100);
            $missing=$current<1 || $current>100;
            if ($missing) $flags[]=$column.' fehlt oder liegt außerhalb der Skala';
            elseif ($current>$cap+4) $flags[]=$column.' überschreitet Richtgrenze '.$cap;
            if ($mode==='analysis' || $protected || ($mode==='missing' && !$missing)
                || ($mode==='generated' && $known!=='RMD-generiert' && !$missing)
                || ($mode==='repair' && !$missing && $current<=$cap+4)) {
                if ($current>=1 && $current<=100) $values[$column]=$current;
                $origins[$column]=$locked?($known==='Manuell' || in_array($column,$old['locks']??[],true)?'Manuell':'Entwickelt'):$known;
                continue;
            }
            if ($mode==='calibrate' && !$missing) {
                $values[$column]=$current;
                $origins[$column]=$known;
                if ($weighted && !$physicalTrait && str_starts_with($column,'ga_')) {
                    $limits[$column]=max($current,$cap);
                    $generated[$column]=true;
                }
                continue;
            }
            if (isset($original[$column]) && $original[$column]>=1 && $original[$column]<=100) {
                $values[$column]=(int)$original[$column];
                $origins[$column]='FMInside';
                continue;
            }
            $offset=$weighted?0:($primary?-6:($secondarySkill?-10:-19));
            if ($weak && !$weighted) {
                // Scale off-position weaknesses before adding individual variation.
                $offset=$family==='defend'?-min(48,$mean*.52):-min(34,$mean*.45);
            }
            if ($group==='MS' && $family==='speed') $offset=-14;
            if ($group==='MS' && $family==='beweglichkeit') $offset-=9;
            if ($group==='ZM' && $family==='defend') $offset-=8;
            if ($group==='ZM' && $family==='air') $offset-=12;
            if ($group==='FL' && $key==='abschluss') $offset-=5;
            if ($group==='FL' && $key==='uebersicht') $offset+=10;
            if ($group==='FL' && in_array($key,['technik','ballannahme','eins_gegen_eins_offensiv','kreativitaet'],true)) $offset+=6;
            if ($group==='IV' && $family==='speed') $offset=max($offset,-7);
            if ($position==='T' && in_array($key,['fangtechnik','eins_gegen_eins','elfmeter_halten'],true)) $offset=max(-4,$offset);
            if ($position==='T' && !$weighted && in_array($family,['pass','creative'],true)) $offset+=4;
            if ($group==='ZM' && in_array($key,['technik','ballannahme','kreativitaet'],true)) $offset+=4;
            $specialization=$generationRules['position_bias'][$position]??0;
            $offset+=$primary?$specialization:-$specialization;
            $physical=self::ageOffset($key,$family,$age,$position);
            $curveFamily=$keeperSkill?'keeper':$family;
            if (in_array($curveFamily,['finish','pass'],true)) $curveFamily='control';
            $ageBand=$age<=19?0:($age<=31?1:2);
            if ($age) $physical+=$generationRules['age_deltas'][$curveFamily][$ageBand]??0;
            $body=($height>=140 && $height<=220)?($height-180)*match($key) {
                'sprungkraft'=>.40,'robustheit'=>.28,'koerperbalance','schnelligkeit','antritt','beweglichkeit'=>-.19,default=>0
            }:0;
            $foot=(string)($row['starker_fuss']??'');
            $footBias=($key==='flankenpraezision' && (($foot==='links' && in_array($position,['LS','LM','LV'],true))
                || ($foot==='rechts' && in_array($position,['RS','RM','RV'],true))))?3:0;
            $bias=($styleBias[$key]??0)-($weighted?$center:min(3,$center*.5));
            $value=$mean+$offset+$physical+$body+$footBias+$bias
                +(self::noise($seed,$family)%19-9)*.55+(self::noise($seed,'skill:'.$key)%15-7)*.55;
            if ($physicalTrait && (!$weighted || $target>10)) {
                $independent=32+self::noise($seed,'physical:'.$family)%30+max(-12,$physical)+$body;
                if ($group==='IV' && $family==='speed') {
                    $independent+=($mean-35)*.48+4;
                }
                $mix=$weighted?.12:.62;
                $value=max(1,$value);
                $value=$value*(1-$mix)+max($value,$independent)*$mix;
            } elseif ($position==='T' && $family==='mental' && !$keeperSkill && !$weighted) {
                $value=max($value,23+self::noise($seed,'keeper-mental')%14+$physical);
            }
            // Compress the upper tail continuously before rounding. Caps also constrain the fit.
            if ($value>$cap-9) {
                $value=$cap-9+9*(1-exp(-($value-$cap+9)/9));
            }
            $values[$column]=max(1,min($cap,(int)round($value)));
            $origins[$column]='RMD-generiert';
            $generated[$column]=true;
        }
        $aliasConflict=false;
        if ($mode!=='analysis') foreach ($keys as $column=>[$key]) {
            $global='ga_'.$key;
            if (!str_starts_with($column,'pa_') || !isset($values[$global],$values[$column]) || isset($generated[$column])) continue;
            if (!in_array($origins[$column],['FMInside','Manuell'],true)) continue;
            if (isset($generated[$global])) {
                $values[$global]=$values[$column];
                $origins[$global]=$origins[$column];
                unset($generated[$global]);
            } elseif ($values[$global]!==$values[$column]) {
                $aliasConflict=true;
                $flags[]='Geschützte Werte widersprechen sich: '.$global.' und '.$column;
            }
        }
        $score=PlayerRatingService::score($values,$position);
        if ($mode!=='analysis') {
            $scoring=array_intersect_key($generated,array_combine(array_map(static fn($key)=>'ga_'.$key,array_keys($weights)),array_values($weights)));
            $score=self::fit($values,$position,$scoring,$limits,$weights,$styleBias,$target);
            foreach (['beschleunigung'=>['antritt',10],'tempowechsel'=>['schnelligkeit',15],
                'chancenverwertung'=>['abschluss',12],'passgenauigkeit'=>['passspiel_kurz',9],
                'ballannahme'=>['ballkontrolle',11],
                'balleroberung'=>['tackling',14],'fangtechnik'=>['strafraumbeherrschung',14]] as $key=>[$anchor,$distance]) {
                $column=$key==='fangtechnik' && $position==='T'?'pa_4':'ga_'.$key;
                if (!isset($generated[$column],$values['ga_'.$anchor]) || isset($scoring[$column])) continue;
                $base=$values['ga_'.$anchor];
                $value=$key==='passgenauigkeit'?(int)round(($values[$column]+$base)/2):$values[$column];
                $values[$column]=min($limits[$column],max(1,$base-$distance,min($base+$distance,$value)));
            }
            if ($position==='T' && in_array('tw_mitspielend',$styles,true)) {
                $distribution=$values['ga_ballverteilung']??0;
                foreach (['technik'=>11,'ballkontrolle'=>12,'ballannahme'=>10] as $skill=>$gap) {
                    $column='ga_'.$skill;
                    if (isset($generated[$column]) && !isset($scoring[$column])) {
                        $values[$column]=min($limits[$column],max($values[$column],$distribution-$gap));
                    }
                }
            }
            foreach ($keys as $column=>[$key]) if (str_starts_with($column,'pa_') && isset($values['ga_'.$key])
                && (isset($generated[$column]) || ($mode==='calibrate' && isset($scoring['ga_'.$key])
                    && !in_array($origins[$column],['FMInside','Manuell','Entwickelt'],true)))) {
                $values[$column]=$values['ga_'.$key];
            }
        }
        $coverage=count(array_intersect_key($values,array_flip(array_map(static fn($key)=>'ga_'.$key,array_keys($weights)))));
        $deviation=PlayerRatingService::precise($score-$target);
        $usable=!$aliasConflict && $coverage===count($weights);
        $conflict=!$usable || abs($deviation)>.1;
        if ($conflict) $flags[]='Zielstärke '.$target.' · berechnet '.$score.($coverage!==count($weights)?' · Positionsattribute fehlen':'');
        if (count($values)>8 && count(array_unique($values))===1) {
            $conflict=true;
            $usable=false;
            $flags[]='Alle Attribute sind identisch';
        }
        $changes=[];
        foreach ($values as $column=>$value) if ($mode!=='analysis' && (int)($row[$column]??0)!==$value) $changes[$column]=$value;
        return ['changes'=>$changes,'values'=>$values,'origins'=>$origins,'flags'=>$flags,'conflict'=>$conflict,'usable'=>$usable,
            'target'=>$target,'score'=>$score,'deviation'=>$deviation,'estimated'=>$estimated,'target_source'=>$targetSource,'age'=>$age,'position'=>$position,'secondary'=>array_keys($secondary),
            'team'=>$team,'playstyles'=>$styles,'role_label'=>$styles?PlayerPlaystyleCatalog::getLabel($styles[0]):'Ausgeglichen','seed'=>$seed,'height'=>$height,
            'foot'=>$row['starker_fuss']??null,'potential'=>$row['potenzial']??null,'locks'=>$old['locks']??[],
            'level'=>$row['generation_level']??null,'competition_revision'=>$competition['revision'],
            'competition_source'=>$competition['source'],'competition_confidence'=>$competition['confidence'],'market_value'=>$row['marktwert']??null,
            'observations'=>$row['generation_observations']??[]];
    }

    private static function estimate(array $row,int $age,string $team,array $competition): float {
        $available=array_filter(array_intersect_key($row,array_flip(array_map(
            static fn($key)=>'ga_'.$key, array_keys(PlayerRatingService::weights($row['position_main']??'ZM'))))),
            static fn($value)=>(int)$value>0);
        if (count($available)>=4) return PlayerRatingService::score($row);
        return CompetitionStrengthService::estimate(array_replace($row,['generation_team'=>$team]),$age,$competition);
    }

    private static function fit(array &$values,string $position,array $columns,array $limits,array $weights,array $styleBias,float $target): float {
        $score=PlayerRatingService::score($values,$position);
        if (!$columns) return $score;
        $original=$values;
        $weightedTotal=0.0;
        $covered=0;
        foreach ($weights as $key=>$weight) {
            $value=$values['ga_'.$key]??null;
            if (is_numeric($value) && (float)$value>=1) {
                $weightedTotal+=PlayerRatingService::clamp((float)$value,1,100)*$weight;
                $covered+=$weight;
            }
        }
        for ($step=0;$step<99*count($columns);$step++) {
            $distance=abs(PlayerRatingService::precise($target-$score));
            if ($distance<=.1 && PlayerRatingService::publicStrength($score)===PlayerRatingService::publicStrength($target)) break;
            $direction=$score<$target?1:-1;
            $chosen=null;
            $bestRank=null;
            $bestScore=$score;
            $bestTotal=$weightedTotal;
            foreach ($columns as $column=>$_) {
                $next=$values[$column]+$direction;
                if ($next<1 || $next>$limits[$column]) continue;
                $key=substr($column,3);
                $weight=$weights[$key];
                $nextTotal=$weightedTotal+$direction*$weight;
                $nextScore=PlayerRatingService::scoreWeightedTotal($nextTotal,$covered);
                $nextDistance=abs(PlayerRatingService::precise($target-$nextScore));
                if ($nextDistance>=$distance) continue;
                $eliteCost=$direction>0?max(0,$next-93)**2:0;
                $styleCost=max(0,-$direction*($styleBias[$key]??0))*.40;
                $stepCost=(1+abs($next-$original[$column])+$eliteCost+$styleCost)/sqrt($weight);
                $inBand=$nextDistance<=.1 && PlayerRatingService::publicStrength($nextScore)===PlayerRatingService::publicStrength($target);
                $rank=$inBand?[0,$nextDistance,$stepCost]:[1,$stepCost,$nextDistance];
                if ($bestRank===null || $rank<$bestRank) {
                    $bestRank=$rank;
                    $chosen=$column;
                    $bestScore=$nextScore;
                    $bestTotal=$nextTotal;
                }
            }
            if ($chosen===null) break;
            $values[$chosen]+=$direction;
            $weightedTotal=$bestTotal;
            $score=$bestScore;
        }
        return $score;
    }

    private static function family(string $key): string {
        foreach (self::FAMILIES as $name=>$keys) if (in_array($key,$keys,true)) return $name;
        return $key;
    }

    private static function cap(string $key,string $family,int $age,string $position,bool $weighted,bool $weak,float $target,array $ageLimits,string $seed): int {
        $roll=self::noise($seed,'elite:'.$key)%100;
        $cap=$weighted?97+$roll%3:92+$roll%6;
        if ($weighted && $target>=98 && $roll===0) $cap=100;
        if ($weak) $cap=min($cap,$family==='defend'?62:75);
        if ($family==='speed' && $age) {
            $band=match(true){$age<=16=>0,$age<=19=>1,$age<=23=>2,$age<=28=>3,$age<=31=>4,
                $age<=34=>5,$age<=36=>6,$age<=39=>7,default=>8};
            $pace=$ageLimits[$band];
            $cap=min($cap,$pace);
        }
        if ($age>=29 && $key==='beweglichkeit') $cap=min($cap,89-max(0,$age-29)*2+($position==='T'?4:0));
        if ($age>=35 && in_array($key,['ausdauer','belastbarkeit'],true)) $cap=min($cap,$position==='T'?93:88);
        return max(1,$cap);
    }

    private static function ageOffset(string $key,string $family,int $age,string $position): float {
        if (!$age) return 0;
        $young=max(0,23-$age);
        $decline=max(0,$age-($position==='T'?33:28));
        if ($family==='speed') return -2.6*$decline;
        if ($key==='beweglichkeit') return -$young-2.7*$decline;
        if ($family==='engine') return -$young-1.6*$decline;
        if (in_array($key,['robustheit','koerperbalance','sprungkraft'],true)) return -1.5*$young-$decline;
        if ($family==='mental') return max(-15,min(8,$age-26));
        if (in_array($family,['control','pass','finish'],true)) return -$young+min(4,max(0,$age-27));
        if ($position==='T' && in_array($key,['reflexe','reaktionsgeschwindigkeit','eins_gegen_eins'],true)) return -$decline;
        return 0;
    }

    private static function noise(string $seed,string $key): int {
        return hexdec(substr(hash('sha256',$seed.':'.$key),0,6));
    }

    public static function state(array $row,array $result,int $at): string {
        $state=json_decode((string)($row[GamePlayerDevelopmentService::STATE]??''),true)?:[];
        unset($state['attribute_generation_issue']);
        $record=array_diff_key($result,array_flip(['changes','conflict']));
        $state['attribute_generation']=$record+['version'=>self::VERSION,'generated_at'=>$at,
            'validation_status'=>$result['conflict']?'Konflikt':'validiert'];
        if ($result['conflict']) {
            $state['attribute_generation_issue']=array_intersect_key($result,array_flip(['target','score','flags','conflict']));
        }
        return json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
}
