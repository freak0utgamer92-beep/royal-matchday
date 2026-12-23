<?php

final class GamePlayerDevelopmentService {
    public const STATE='development_phase1';
    private const PHYSICAL=['schnelligkeit','antritt','beschleunigung','beweglichkeit','robustheit','ausdauer','koerperbalance'];
    public const MODEL_VERSION='2026.12-evolution3-precision';
    private const TRAINING_FREE_VERSION='2026.11-phase1-balance';
    private const BREAKTHROUGH_WINDOW_DAYS=180;
    private const BREAKTHROUGH_WINDOW_MATCHES=16;
    public const EVENTS=['match','background_season','aging','season_close','winter_update','final_update'];
    private const DERIVED=['kopfballspiel','sprungkraft','elfmeter','elfmeter_halten'];

    public static function installed(DbConnection $db):bool {
        static $cache;
        $cache??=new WeakMap();
        if (isset($cache[$db->connection])) return $cache[$db->connection];
        $result=$db->connection->query("SELECT
            (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME IN ('spieler','youthplayer') AND COLUMN_NAME='".self::STATE."') AS state_columns,
            (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME IN ('spieler','youthplayer','core_player_development_run') AND ENGINE='InnoDB') AS transactional_tables");
        $row=$result->fetch_assoc();
        $ready=(int)$row['state_columns']===2 && (int)$row['transactional_tables']===3;
        $result->free();
        return $cache[$db->connection]=$ready;
    }

    public static function age(array $row,int $at):float {
        $birthday = self::birthday((string)($row['geburtstag']??''));
        $today = self::calendarDay($at);
        if ($birthday && $birthday <= $today) {
            $age = $birthday->diff($today)->y;
            $last = $birthday->modify("+$age years");
            $next = $birthday->modify('+'.($age+1).' years');
            return $age + $last->diff($today)->days / $last->diff($next)->days;
        }
        return (float)($row['age']??0);
    }

    private static function calendarDay(int $at): DateTimeImmutable {
        return (new DateTimeImmutable('@'.$at))->setTimezone(new DateTimeZone(date_default_timezone_get()))->setTime(0,0);
    }

    public static function birthday(string $date): ?DateTimeImmutable {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$date,$parts)
            || !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])) return null;
        return new DateTimeImmutable($date);
    }

    public static function potential(array $row,int $at):float {
        $saved=(float)($row['potenzial']??0);
        $strength=(float)($row['w_staerke']??$row['strength']??50);
        if ($saved>=1 && $saved<=100) return max($saved,$strength);
        $age=(int)self::age($row,$at);
        return $age>0?PlayerRatingService::projectedPotential($strength,$age,$row['position_main']??'ZM',0,0.3,
            (float)($row['development_rate']??100)/100):PlayerRatingService::clamp($strength,1,100);
    }

    private static function career(array $row,array $state): array {
        if (isset($state['career'])) return $state['career'];
        $identity=($row['id']??0).':'.($row['geburtstag']??'').':'.($row['vorname']??$row['firstname']??'');
        $seed=hash('sha256',$identity);
        return [
            'timing'=>round(hexdec(substr($seed,0,4))/65535*5-2.5,3),
            'growth'=>round(0.83+hexdec(substr($seed,4,4))/65535*0.34,3),
            'durability'=>round(0.8+hexdec(substr($seed,8,4))/65535*0.4,3),
        ];
    }

    private static function ageCurve(float $age,float $peak):float {
        if ($age<13 || $age>=$peak+3) return 0.0;
        return max(0,min(1.08,1.08-max(0,$age-17)/max(7,$peak-16)-max(0,16-$age)*0.04));
    }

    public static function transferColumns(DbConnection $db,array $player,bool $toYouth):array {
        $table=$toYouth?'youthplayer':'spieler';
        $present=array_column(TrainingCenterService::rows($db,"SHOW COLUMNS FROM $table"),'Field');
        $fields=['potenzial','potenzial_band_min','potenzial_band_max','potenzial_trend','potenzial_trait','talent',
            'development_rate','development_points','development_attr_points','form_rating','talent_factor','pro_readiness',
            'last_performance_score','geburtstag','identity_full_name','w_kondition','w_frische','verletzt','standard_corner','standard_freekick','standard_penalty'];
        for ($slot=1;$slot<=8;$slot++) $fields[]='pa_'.$slot;
        for ($slot=1;$slot<=3;$slot++) $fields[]='ps_'.$slot;
        foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $key) $fields[]='ga_'.$key;
        $result=array_intersect_key($player,array_flip(array_intersect($fields,$present)));
        if (self::installed($db)) {
            $state=json_decode($player[self::STATE]??'{}',true)?:[];
            $state['identities'][]=['scope'=>$toYouth?'senior':'youth','id'=>(int)$player['id']];
            $result[self::STATE]=json_encode($state,JSON_THROW_ON_ERROR);
        }
        return $result;
    }

    public static function movePlans(DbConnection $db,int $oldId,int $newId,int $team,bool $toYouth,string $squad):void {
        if (!self::installed($db)) return;
        $from=$toYouth?'senior':'youth';
        $to=$toYouth?'youth':'senior';
        ExternalPlayerIdentityService::move($db,$oldId,$newId,$toYouth);
        $billing=TrainingCenterService::rows($db,"SHOW COLUMNS FROM player_individual_training LIKE 'billing_team_id'")
            ? 'billing_team_id=COALESCE(billing_team_id,team_id),' : '';
        TrainingCenterService::query($db,"UPDATE player_individual_training SET {$billing}player_id=$newId,team_id=$team,player_scope='$to'
            WHERE player_id=$oldId AND player_scope='$from' AND status='active'");
        if (TrainingPhysicalService::ready($db)) {
            $now=(int)getNowAsTimestamp();
            $teamScope=TrainingCenterService::quote($db,$squad);
            TrainingCenterService::query($db,"UPDATE training_personal_fitness SET player_id=$newId,team_id=$team,player_scope='$to',squad=$teamScope
                WHERE player_id=$oldId AND player_scope='$from' AND end_at>$now AND cancelled_at IS NULL");
        }
    }

    public static function slotColumn(string $slot):string {
        return 'ga_'.strtr(AttributeGenerationService::slotAttributeKey($slot),['passen'=>'passspiel_kurz','torabschluss'=>'abschluss']);
    }

    public static function isFriendly(string $competition):bool {
        return stripos($competition,'freundschaft')!==false || stripos($competition,'friendly')!==false;
    }

    public static function defaultPolicy(): array {
        return ['learning'=>1.0,'practice'=>1.0,'performance'=>1.0,'opponent'=>1.0,
            'aging'=>1.0,'injury'=>1.0,'breakthrough'=>1.0,'friendly'=>.10];
    }

    private static function friendlyCredits(array $row,array $context,array &$state): array {
        $policy=($context['policy']??[])+self::defaultPolicy();
        $minutes=PlayerRatingService::clamp((float)($context['minutes']??0),0,90);
        $week=date('oW',(int)$context['played_at']);
        $used=(float)($state['friendly_weeks'][$week]??0);
        $credit=round(min(max(0,.020-$used),$policy['friendly']*.15*$minutes/90),6);
        if ($credit<=0) return [];
        $state['friendly_weeks'][$week]=round($used+$credit,6);
        ksort($state['friendly_weeks']);
        $state['friendly_weeks']=array_slice($state['friendly_weeks'],-52,null,true);
        $main=$row['position_main']??'ZM';
        $credits=[];
        foreach (PlayerRatingService::weights(($context['position']??'')?:$main) as $attribute=>$weight) {
            $column='ga_'.$attribute;
            if (($row[$column]??0)>0 && !in_array($attribute,self::DERIVED,true)
                && !PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($attribute,$main)
                && !in_array($column,$state['attribute_generation']['locks']??[],true)) {
                $credits[$column]=round($credit*$weight/100,6);
            }
        }
        return $credits;
    }

    private static function breakthrough(array $row,array $context,int $at,array &$state,float $peak,float $potential,float $level):array {
        $age=self::age($row,$at);
        $strength=(float)($row['w_staerke']??$row['strength']??50);
        $headroom=$potential-$strength;
        $ageLimit=min(25.0,22.5+0.60*$state['career']['timing']+(PlayerRatingService::group($row['position_main']??'ZM')==='T'?1:0));
        if ($age<15 || $age>=$ageLimit || $headroom<7 || $strength>=85 || $potential<76) {
            unset($state['breakthrough_matches']);
            return [];
        }
        $kickoff=(int)($context['played_at']??$at);
        $minutes=(int)PlayerRatingService::clamp((float)($context['minutes']??0),0,120);
        if ($minutes<30 || $kickoff<1 || $level<0.48 || !isset($context['performance']) || !is_numeric($context['performance'])) return [];

        $position=PlayerRatingService::position(($context['position']??'')?:($row['position_main']??'ZM'));
        $group=PlayerRatingService::group($position);
        $benchmark=match($group) {'T','IV','AV'=>73,'MS','FL'=>77,default=>74};
        $quality=PlayerRatingService::clamp((float)$context['performance'],0,100)-$benchmark;
        $knownPositions=array_filter([$row['position_main']??'ZM',$row['position_second']??'',$row['position_third']??'']);
        $inRole=in_array($group,array_map([PlayerRatingService::class,'group'],$knownPositions),true);
        $matches=$state['breakthrough_matches']??[];
        // Older results still get their normal match credit, but cannot use a future performance window.
        $last=end($matches);
        if ($last && $kickoff<=$last['kickoff']) return [];
        $matches=array_filter($matches,static fn($match)=>$match['kickoff'] >= $kickoff-self::BREAKTHROUGH_WINDOW_DAYS*86400);
        $matches[]=['kickoff'=>$kickoff,'minutes'=>$minutes,'quality'=>$quality,'level'=>$level,'in_role'=>$inRole];
        $matches=array_slice($matches,-self::BREAKTHROUGH_WINDOW_MATCHES);
        $state['breakthrough_matches']=$matches;
        if (count($matches)<12 || $kickoff-$matches[0]['kickoff']<70*86400) return [];

        $total=0;
        $strong=0;
        $qualitySum=0;
        $levelSum=0;
        $recentMinutes=0;
        $recentQuality=0;
        foreach ($matches as $index=>$match) {
            $weight=$match['minutes']*($match['in_role']?1:0.65);
            $total+=$weight;
            $qualitySum+=$weight*$match['quality'];
            $levelSum+=$weight*$match['level'];
            if ($match['quality']>=2) $strong+=$weight;
            if ($index>=count($matches)-6) {
                $recentMinutes+=$weight;
                $recentQuality+=$weight*$match['quality'];
            }
        }
        $competition=$levelSum/$total;
        $average=$qualitySum/$total;
        $recent=$recentQuality/$recentMinutes;
        $trend=$recent-($qualitySum-$recentQuality)/($total-$recentMinutes);
        $career=$state['career'];
        $threshold=5.5+max(0,0.9-$competition)*4+(1-$career['growth'])*8;
        if ($total<900 || $strong/$total<0.72 || $average<$threshold || $recent<$threshold || $quality<2) return [];

        $form=PlayerRatingService::clamp(($average-$threshold+2)/10,0,1);
        $capacity=PlayerRatingService::clamp(($headroom-6)/16,0,1)
            *PlayerRatingService::clamp((89-$strength)/20,0,1)
            *PlayerRatingService::clamp(($ageLimit-$age)/2,0,1);
        $response=PlayerRatingService::clamp(($career['growth']-0.80)/0.34,0,1);
        $momentum=PlayerRatingService::clamp(1+$trend/28,0.65,1.15);
        $bonus=$form*$capacity*$response*$momentum*1.85*min(1,$competition)*min(1,$level)*min(1,self::ageCurve($age,$peak));
        if ($bonus<0.05) return [];
        return ['multiplier'=>round(1+$bonus,4),'matches'=>count($matches),'minutes'=>(int)round($total),
            'average_above_role_benchmark'=>round($average,2),'recent_trend'=>round($trend,2),'competition_level'=>round($competition,3)];
    }

    private static function attributeChanges(array $row,string $type,array $context,int $at,array &$state,float $potential,array &$breakthrough):array {
        $main=$row['position_main']??'ZM';
        $weights=PlayerRatingService::weights($main);
        $position=PlayerRatingService::group($main);
        $policy=($context['policy']??[])+self::defaultPolicy();
        $age=self::age($row,$at);
        if ($age<13) return [];
        $career=$state['career'];
        $peak=match($position){'T'=>32,'IV','DM'=>29,'FL'=>26,default=>28}+$career['timing'];
        $potentialLimit=PlayerRatingService::clamp((float)($row['development_rate']??100)/100,0.60,1.35);
        $talent=PlayerRatingService::clamp((float)($row['talent_factor']??1),0.75,1.25);
        $learning=self::ageCurve($age,$peak)*$potentialLimit*$talent*$career['growth']*$policy['learning'];
        $amounts=[];
        if ($type==='aging') {
            $available=(int)($row['verletzt']??0)===0;
            foreach (array_unique(array_merge(array_keys($weights),self::PHYSICAL)) as $key) {
                if (in_array($key,self::DERIVED,true) || PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($key,$main)) continue;
                $physical=in_array($key,self::PHYSICAL,true);
                $technical=in_array($key,['reaktionsgeschwindigkeit','abschluss','zweikampf','dribbling','flankenpraezision'],true);
                $onset=$peak+($physical?0:($technical?3:6));
                $loss=max(0,$age-$onset)/8*($physical?0.082:($technical?0.044:0.019))/$career['durability'];
                $natural=$available && $age<21 && isset($weights[$key])
                    ? ($age<19?.030:.015)*$learning*min(1,$weights[$key]/16) : 0;
                $injury=$available || !$physical?0.0:max(0,(int)($state['injury_streak_weeks']??0)-4)*.002*$policy['injury'];
                $amounts['ga_'.$key]=$natural-($loss+$injury)*$policy['aging'];
            }
            return $amounts;
        }

        $aggregate=$type==='background_season';
        $minutes=PlayerRatingService::clamp((float)($context['minutes']??0),0,$aggregate?3000:120);
        if (!$minutes) return [];
        $performance=PlayerRatingService::clamp((float)($context['performance']??50)/100,0,1);
        $previous=(float)($state['performance_trend']??$performance);
        $evidence=$minutes/($minutes+($aggregate?900:420));
        $state['performance_trend']=round($previous+($performance-$previous)*$evidence,6);
        $rating=0.62*$performance+0.38*$previous;
        $level=PlayerRatingService::clamp((float)($context['level']??1),0.35,1.12);
        $strength=(float)($row['w_staerke']??$row['strength']??50);
        $peer=(float)($context['peer_strength']??$strength);
        $challenge=PlayerRatingService::clamp(1+($peer-$strength)*$policy['opponent']/95,0.16,1.12);
        if (($context['squad']??'')==='reserve') $challenge*=max(.15,1-max(0,$strength-$peer-8)/42);
        $used=PlayerRatingService::weights(!empty($context['position'])?$context['position']:$main);
        $signal=$rating>.59?($rating-.59)/.34:min(0,($rating-.47)/.38);
        $experience=($aggregate?.067:.16)*($minutes/90)*$signal*$level*$challenge*($signal<0?.55:max(.14,$learning))
            *$policy['practice']*$policy['performance'];
        if (!$aggregate) {
            $breakthrough=self::breakthrough($row,$context,$at,$state,$peak,$potential,$level);
            if ($policy['breakthrough']<=0) $breakthrough=[];
            $experience*=1+(($breakthrough['multiplier']??1)-1)*$policy['breakthrough'];
        }
        foreach ($used as $key=>$weight) {
            if (in_array($key,self::DERIVED,true) || PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($key,$main)) continue;
            $amounts['ga_'.$key]=$experience*min(1,$weight/19)*(isset($weights[$key])?1:0.48);
        }
        if ($experience>0) foreach (match (PlayerRatingService::group(($context['position']??'')?:$main)) {
            'T'=>['ballverteilung','technik'], 'IV'=>['tackling','defensives_stellungsspiel'],
            'AV'=>['passgenauigkeit','ballannahme'], 'DM','ZM'=>['passgenauigkeit','technik'],
            'OM','FL'=>['technik','ballannahme','entscheidungsverhalten'],
            default=>['chancenverwertung','spielintelligenz'],
        } as $key) {
            if (!PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($key,$main)) $amounts['ga_'.$key]??=$experience*.31;
        }
        $skills=$context['skills']??[];
        foreach ([
            'pass'=>['passspiel_kurz','passspiel_lang','passgenauigkeit','ballverteilung','abschlaege'],
            'defense'=>['zweikampf','tackling','abfangverhalten','balleroberung','defensives_stellungsspiel'],
            'finish'=>['abschluss','abschluss_unter_druck','chancenverwertung'],
            'control'=>['dribbling','technik','ballkontrolle','ballannahme'],
            'keeper'=>['reaktionsgeschwindigkeit','strafraumbeherrschung'],
        ] as $skill=>$keys) {
            $factor=PlayerRatingService::clamp((float)($skills[$skill]??0),-.22,.22);
            foreach ($keys as $key) {
                if (isset($amounts['ga_'.$key])) $amounts['ga_'.$key]*=1+($experience<0?-$factor:$factor);
            }
        }
        return $amounts;
    }

    public static function evolve(array $row,string $type,array $context,int $at):array {
        $strengthColumn=array_key_exists('w_staerke',$row)?'w_staerke':'strength';
        $strength=(float)($row[$strengthColumn]??PlayerRatingService::score($row));
        $main=$row['position_main']??'ZM';
        $friendly=$type==='match' && self::isFriendly((string)($context['competition']??''));
        if (!in_array($type,self::EVENTS,true) || ($friendly && empty($context['allow_friendly']))) {
            return ['credits'=>[],'columns'=>[],'strength_delta'=>0,'attributes'=>[]];
        }
        $state=json_decode($row[self::STATE]??'{}',true)?:[];
        if ($type==='season_close') {
            $campaign=self::campaign((int)($context['closing_at']??$at));
            if (!isset($state['evolution_seasons'][$campaign])) {
                return ['credits'=>[],'columns'=>[],'strength_delta'=>0,'attributes'=>[]];
            }
            $season=$state['evolution_seasons'][$campaign];
            $season['current']=$strength;
            $season['archived_at']=$at;
            $season['closing_season_id']=(int)($context['closing_season_id']??0);
            $state['evolution_seasons'][$campaign]=$season;
            return ['credits'=>[],'columns'=>[self::STATE=>json_encode($state,JSON_THROW_ON_ERROR)],'strength_delta'=>0,'attributes'=>[]];
        }
        if (!in_array($state['version']??'', [self::MODEL_VERSION,self::TRAINING_FREE_VERSION,'2026.11-breakthrough','2026.12-evolution3','2026.12-evolution3-cycles'],true)) {
            // The previous remainder combined training and match credits. Only new eligible events may supply future points.
            unset($state['remainders'],$state['weekly'],$state['week'],$state['strength_fraction']);
        }
        $state['remainders']=$state['remainders']??[];
        $state['career']=self::career($row,$state);
        if (!empty($context['activation']['activated_at']) && !$friendly && !isset($state['career_baseline'])) {
            $state['career_baseline']=['at'=>(int)$context['activation']['activated_at'],'strength'=>$strength,
                'potential'=>(float)($row['potenzial']??0)];
        }
        unset($state['strength_fraction']);
        $state['version']=self::MODEL_VERSION;
        $budgetWeek=date('oW',$at);
        if ($type==='aging') {
            if (($state['aging_week']??'')===$budgetWeek) return ['credits'=>[],'columns'=>[],'strength_delta'=>0,'attributes'=>[]];
            $state['aging_week']=$budgetWeek;
            $state['injury_streak_weeks']=(int)($row['verletzt']??0)>0?1+(int)($state['injury_streak_weeks']??0):0;
        }
        if (($state['week']??'')!==$budgetWeek) { $state['week']=$budgetWeek; $state['weekly']=[]; }
        $realNow=(int)($context['real_at']??$at);
        $potential=self::potential($row,$realNow);
        $changes=[];
        if (!$friendly && $type==='match' && is_numeric($context['performance']??null) && is_numeric($row['potenzial']??null)
            && (float)$row['potenzial']>0) {
            $minutes=PlayerRatingService::clamp((float)($context['minutes']??0),0,$type==='match'?120:3000);
            $performance=PlayerRatingService::clamp((float)($context['performance']??50),0,100);
            $age=self::age($row,$realNow);
            if ($age>=15 && $age<26 && $minutes>=30 && ($context['level']??1)>=.60 && !isset($state['pending_potential'])) {
                $evidence=$state['career_potential_evidence']??['from'=>$realNow,'minutes'=>0,'weighted'=>0.0,'cycles'=>[]];
                $evidence['minutes']+=$minutes;
                $evidence['weighted']+=$performance*$minutes;
                if ($cycleId=(int)($context['cycle']??0)) $evidence['cycles'][$cycleId]=true;
                if ($evidence['minutes']>=3600 && count($evidence['cycles'])>=2 && $realNow-$evidence['from']>=180*86400
                    && $realNow-(int)($state['career_potential_changed_at']??0)>=365*86400) {
                    $average=$evidence['weighted']/$evidence['minutes'];
                    $adjustment=$average>=88?0.8:($average<=36?-0.6:0);
                    $forecast=PlayerRatingService::precise(PlayerRatingService::clamp($potential+$adjustment,$strength,100));
                    if ($forecast!==$potential) $changes['potenzial']=$forecast;
                    $evidence=['from'=>$realNow,'minutes'=>0,'weighted'=>0.0,'cycles'=>[]];
                }
                $state['career_potential_evidence']=$evidence;
            }
        }
        if ($changes) {
            $state['pending_potential']=['at'=>(int)($context['played_at']??$at),'values'=>$changes];
            $changes=[];
        }
        $credits=[];
        $breakthrough=[];
        $official=in_array($type,['winter_update','final_update'],true);
        $cycle=(int)($context['cycle']??0);
        $updateKey=$cycle.':'.$type;
        if ($official && ($cycle<1 || isset($state['official_updates'][$updateKey]))) {
            return ['credits'=>[],'columns'=>[],'strength_delta'=>0,'attributes'=>[]];
        }
        $amounts=$official?[]:($friendly?self::friendlyCredits($row,$context,$state):
            self::attributeChanges($row,$type,$context,$realNow,$state,$potential,$breakthrough));
        $aging=0.0;
        if ($official || $type==='aging') {
            $ageTime=(int)($context['real_at']??$at);
            $activationAt=(int)($context['activation']['activated_at']??0);
            $previous=max((int)($state['aging_real_at']??($activationAt?:$ageTime)),$activationAt);
            $amounts=[];
            if ($ageTime>$previous && self::birthday((string)($row['geburtstag']??''))) {
                $previous=max($previous,$ageTime-366*86400);
                $days=self::calendarDay($previous)->diff(self::calendarDay($ageTime))->days;
                $ageDate=(int)(($previous+$ageTime)/2);
                $ageAmounts=self::attributeChanges($row,'aging',$context,$ageDate,$state,$potential,$breakthrough);
                if ($days) $state['pending_age_credits'][$ageTime]=['from'=>$previous,
                    'credits'=>array_map(static fn($v)=>$v*$days/7,$ageAmounts)];
            }
            $state['aging_real_at']=max($ageTime,$previous);
            foreach ($state['pending_age_credits']??[] as $end=>$interval) {
                if ($end<=$ageTime-366*86400) {
                    unset($state['pending_age_credits'][$end]);
                    continue;
                }
                if (!$official || $interval['from']>=$ageTime) continue;
                $from=self::calendarDay((int)$interval['from']);
                $share=$end<=$ageTime?1:min(1,$from->diff(self::calendarDay($ageTime))->days
                    /max(1,$from->diff(self::calendarDay((int)$end))->days));
                foreach ($interval['credits'] as $column=>$credit) $amounts[$column]=($amounts[$column]??0)+$credit*$share;
                if ($share===1) unset($state['pending_age_credits'][$end]);
                else $state['pending_age_credits'][$end]=['from'=>$ageTime,
                    'credits'=>array_map(static fn($v)=>$v*(1-$share),$interval['credits'])];
            }
            $aging=array_sum($amounts);
        }
        if (in_array($type,['match','background_season'],true)) {
            $stamp=(int)($context['played_at']??$context['closing_at']??$at);
            $budgetWeek=date('oW',$stamp);
            foreach ($amounts as $column=>$amount) {
                if (!isset($row[$column]) || (int)$row[$column]<1) continue;
                $weekly=(float)($state['match_credit_budgets'][$budgetWeek][$column]??0);
            $limited=$type==='background_season'?$weekly+$amount:round(PlayerRatingService::clamp($weekly+$amount,-.22,.32),6);
                $state['match_credit_budgets'][$budgetWeek][$column]=$limited;
                $credits[$column]=$limited-$weekly;
                $state['match_credits_by_time'][$stamp][$column]=round(($state['match_credits_by_time'][$stamp][$column]??0)+$credits[$column],6);
            }
            ksort($state['match_credit_budgets']);
            $state['match_credit_budgets']=array_slice($state['match_credit_budgets'],-12,null,true);
            foreach ($state['match_credits_by_time'] as $date=>$_) {
                if ($date<$stamp-365*86400) unset($state['match_credits_by_time'][$date]);
            }
            if ($breakthrough) $state['breakthrough_at']=$stamp;
            $amounts=[];
        } elseif ($official) {
            $cutoff=(int)($context['cutoff']??$at);
            foreach ($state['match_credits_by_time']??[] as $date=>$pending) {
                if ($date>$cutoff) continue;
                foreach ($pending as $column=>$amount) $amounts[$column]=($amounts[$column]??0)+$amount;
                unset($state['match_credits_by_time'][$date]);
            }
            foreach ($state['pending_match_credits']??[] as $week=>$pending) {
                if ($week>date('oW',(int)($context['cutoff']??$at))) continue;
                foreach ($pending as $column=>$amount) $amounts[$column]=($amounts[$column]??0)+$amount;
                unset($state['pending_match_credits'][$week]);
            }
        }
        foreach ($amounts as $column=>$amount) {
            if (!isset($row[$column]) || (int)$row[$column]<1 || $amount==0
                || in_array($column,$state['attribute_generation']['locks']??[],true)) continue;
            $old=(int)$row[$column];
            if ($amount>0) {
                $room=PlayerRatingService::clamp(($potential-$strength)/9,.10,1);
                $efficiency=PlayerRatingService::clamp((104-$old)/49,0.1,1);
                $amount=$amount*$room*$efficiency;
            }
            $credits[$column]=round($amount,6);
            $accumulated=(float)($state['remainders'][$column]??0)+$amount;
            $state['remainders'][$column]=round(PlayerRatingService::clamp($accumulated,-4,6),6);
        }
        $budget=[];
        if ($official) {
            [$changes,$budget]=self::release($row,$state,$context,$cycle,$at,$strengthColumn);
            $state['official_updates'][$updateKey]=$at;
            $state['official_updates']=array_slice($state['official_updates'],-45,null,true);
            if (isset($state['pending_potential']['at']) && $state['pending_potential']['at']<=(int)($context['cutoff']??$at)) {
                $changes+=$state['pending_potential']['values'];
                if (isset($changes['potenzial'])) $state['career_potential_changed_at']=$realNow;
                unset($state['pending_potential']);
            }
        }
        $attributeChanges=array_filter($changes,static fn($key)=>str_starts_with($key,'ga_'),ARRAY_FILTER_USE_KEY);
        if ($attributeChanges) {
            foreach (PlayerAttributeDefinitionService::getSlotDefinitions($main) as $index=>$slot) {
                $source=self::slotColumn($slot['key']);
                $pa='pa_'.($index+1);
                if (isset($changes[$source],$row[$pa]) && (int)$row[$pa]>0
                    && !in_array($pa,$state['attribute_generation']['locks']??[],true)) {
                    $changes[$pa]=(int)PlayerRatingService::clamp((int)$row[$pa]+$changes[$source]-(int)$row[$source],1,100);
                }
            }
            $updated=array_replace($row,$changes);
            $score=PlayerRatingService::score($updated,$main);
            $weightColumns=array_map(static fn($key)=>'ga_'.$key,array_keys(PlayerRatingService::weights($main)));
            if (array_intersect(array_keys($attributeChanges),$weightColumns)
                && min(array_map(static fn($column)=>(int)($updated[$column]??0),$weightColumns))>0) {
                $new=PlayerRatingService::precise($score);
                if ($new!==$strength) $changes[$strengthColumn]=$new;
            }
            if (isset($changes['ga_technik'],$row['w_technik'])) {
                $changes['w_technik']=(int)PlayerRatingService::clamp(
                    (int)$row['w_technik']+$changes['ga_technik']-(int)$row['ga_technik'],1,100);
            }
        }
        if ($type==='match' && !$friendly) {
            $score=(int)PlayerRatingService::clamp((float)($context['performance']??50),0,100);
            if (array_key_exists('last_performance_score',$row)) $changes['last_performance_score']=$score;
            if (array_key_exists('form_rating',$row)) $changes['form_rating']=round((float)($row['form_rating']??0)*0.88+($score-50)/50*0.12,4);
        }
        if ($official && ($row['potenzial']??0)>0 && (isset($changes['potenzial']) || (float)$row['potenzial']<$strength)) {
            $basis=$changes[$strengthColumn]??$strength;
            $changes['potenzial']=PlayerRatingService::precise(PlayerRatingService::clamp((float)($changes['potenzial']??$row['potenzial']),$basis,100));
            if (isset($row['potenzial_band_min'],$row['potenzial_band_max'])) {
                $changes['potenzial_band_min']=PlayerRatingService::clamp((float)($changes['potenzial_band_min']??$row['potenzial_band_min']),$basis,$changes['potenzial']);
                $changes['potenzial_band_max']=PlayerRatingService::clamp((float)($changes['potenzial_band_max']??$row['potenzial_band_max']),$changes['potenzial'],100);
            }
        }
        if (!$friendly) self::recordSeason($state,$row,$strengthColumn,$changes,$attributeChanges,$type,$context,$at,$aging);
        return ['credits'=>$credits,'breakthrough'=>$breakthrough,'columns'=>$changes+[self::STATE=>json_encode($state,JSON_THROW_ON_ERROR)],
            'limits'=>$budget,'real_age_effect'=>$aging,
            'strength_delta'=>PlayerRatingService::precise(($changes[$strengthColumn]??$strength)-$strength),
            'attributes'=>array_filter($changes,static fn($key)=>str_starts_with($key,'ga_')||str_starts_with($key,'standard_'),ARRAY_FILTER_USE_KEY)];
    }

    public const LIMIT_TYPES=[
        'exceptional'=>'Außergewöhnliches Jugendtalent','youth'=>'Jugendspieler','young'=>'Junger Profi',
        'established'=>'Etablierter Profi','world'=>'Weltklassespieler','older'=>'Älterer Profi',
    ];

    public static function defaultLimits(): array {
        $base=[
            'exceptional'=>[3,0,6,0,15,0], 'youth'=>[2,1,4,2,7,3], 'young'=>[2,1,4,2,5,3],
            'established'=>[1,1,2,2,3,3], 'world'=>[1,1,2,2,2,2], 'older'=>[1,1,2,2,2,4],
        ];
        return array_map(static fn($v)=>['strength'=>$v,'attribute'=>$v],$base);
    }

    private static function release(array $row,array &$state,array $context,int $cycle,int $at,string $strengthColumn): array {
        $real=(int)($context['real_at']??$at);
        $age=self::age($row,$real);
        $strength=(float)($row[$strengthColumn]??0);
        $potential=self::potential($row,$real);
        $cutoff=(int)($context['cutoff']??$at);
        $breakthrough=(int)($state['breakthrough_at']??0);
        $type=match(true) {
            $age<21 && $breakthrough && $breakthrough<=$cutoff && $breakthrough>=$cutoff-90*86400=>'exceptional',
            $strength>=90=>'world', $strengthColumn==='strength'=>'youth', $age<24=>'young', $age>=31=>'older',default=>'established',
        };
        $limits=$context['limits'][$type]??self::defaultLimits()[$type];
        $floor=(new DateTimeImmutable('@'.$real))->modify('-12 months')->getTimestamp();
        $history=array_values(array_filter($state['official_history']??[],static fn($entry)=>$entry['at']>$floor || $entry['cycle']===$cycle));
        $budget=static function(string $metric,int $direction)use($history,$limits,$cycle,$floor):array {
            $side=$direction===1?0:1;
            $season=$annual=0;
            foreach ($history as $item) {
                $value=$metric==='strength'
                    ? (float)($item['strength_budget'][$direction]??max(0,$direction*(float)($item['deltas'][$metric]??0)))
                    : max(0,$direction*(int)($item['deltas'][$metric]??0));
                if ($item['cycle']===$cycle) $season+=$value;
                if ($item['at']>$floor) $annual+=$value;
            }
            $cap=$limits[$metric==='strength'?'strength':'attribute'];
            return [PlayerRatingService::precise(max(0,min($cap[$side],$cap[$side+2]-$season,$cap[$side+4]-$annual))),$annual,$season];
        };
        $rating=static fn(array $changes):float=>PlayerRatingService::precise(PlayerRatingService::score(array_replace($row,$changes)));
        $keys=array_map(static fn($key)=>'ga_'.$key,array_keys(PlayerRatingService::weights($row['position_main']??'ZM')));
        $complete=min(array_map(static fn($key)=>(int)($row[$key]??0),$keys))>0;
        $baseline=$rating([]);
        $changes=[];$deltas=[];$remaining=[];$attributeBudgets=[];$strengthBudget=[];
        $credits=$state['remainders']??[];
        uasort($credits,static fn($a,$b)=>abs($b)<=>abs($a));
        foreach ([1,-1] as $direction) {
            $separate=[];
            [$allowed,$annual,$season]=$budget('strength',$direction);
            $remaining[$direction]=['available'=>$allowed,'used_12m'=>$annual,'used_season'=>$season];
            foreach ($credits as $column=>$amount) {
                if (!str_starts_with($column,'ga_') || !isset($row[$column]) || (int)$row[$column]<1 || $direction*$amount<1
                    || in_array($column,$state['attribute_generation']['locks']??[],true)) continue;
                $base=(int)$row[$column];
                [$attributeRoom,$attributeAnnual,$attributeSeason]=$budget($column,$direction);
                $attributeBudgets[$column][$direction]=['available'=>$attributeRoom,'used_12m'=>$attributeAnnual,'used_season'=>$attributeSeason];
                $max=min((int)abs($amount),$attributeRoom,$direction>0?100-$base:$base-1);
                for ($step=1;$step<=$max;$step++) {
                    $candidate=$base+$direction*$step;
                    $one=$rating(array_replace($separate,[$column=>$candidate]));
                    $mixed=$rating(array_replace($changes,[$column=>$candidate]));
                    if (in_array($column,$keys,true)
                        && (!$complete || PlayerRatingService::precise($direction*($one-$baseline))>$allowed
                            || PlayerRatingService::precise($mixed-$strength)>$budget('strength',1)[0]
                            || PlayerRatingService::precise($strength-$mixed)>$budget('strength',-1)[0]
                            || ($mixed>$strength && $mixed>$potential))) break;
                    $separate[$column]=$changes[$column]=$candidate;
                }
                if (isset($separate[$column])) {
                    $deltas[$column]=$separate[$column]-$base;
                    $state['remainders'][$column]=round($amount-$deltas[$column],6);
                }
            }
            $strengthBudget[$direction]=PlayerRatingService::precise(max(0,$direction*($rating($separate)-$baseline)));
        }
        // A bounded carry-over retains near-complete steps while preventing an accumulated backlog.
        foreach ($state['remainders'] as $column=>$amount) {
            $state['remainders'][$column]=round(PlayerRatingService::clamp($amount,-1.49,2.49),6);
        }
        if ($complete && array_intersect(array_keys($changes),$keys)) {
            $deltas['strength']=PlayerRatingService::precise($rating($changes)-$strength);
            foreach ([1,-1] as $dir) $strengthBudget[$dir]=max($strengthBudget[$dir],$dir*$deltas['strength']);
        }
        if ($deltas) $history[]=['cycle'=>$cycle,'at'=>$real,'deltas'=>$deltas,'strength_budget'=>$strengthBudget];
        $state['official_history']=$history;
        return [$changes,['type'=>$type,'strength'=>$remaining,'attributes'=>$attributeBudgets,'breakthrough'=>$type==='exceptional','profile_warning'=>!$complete || abs($baseline-$strength)>2]];
    }

    public static function campaign(int $at): int {
        return (int)date('Y',$at)-((int)date('n',$at)<7?1:0);
    }

    private static function recordSeason(array &$state,array $row,string $strengthColumn,array $changes,array $attributes,string $type,array $context,int $at,float $aging): void {
        $observed=$type==='match'?(int)($context['played_at']??$at):$at;
        $cycle=(int)($context['cycle']??0);
        $campaign=$cycle>0?'cycle_'.$cycle:self::campaign($observed);
        $season=$state['evolution_seasons'][$campaign]??['from'=>$observed,'start'=>(float)($row[$strengthColumn]??0),
            'current'=>(float)($row[$strengthColumn]??0),'minutes'=>[],'months'=>[],'attributes'=>[],'performance'=>0,'injured_weeks'=>0];
        if ($type==='match' || $type==='background_season') {
            $squad=$context['squad']??($strengthColumn==='strength'?'youth':'pro');
            $minutes=max(0,(int)($context['minutes']??0));
            $season['minutes'][$squad]=($season['minutes'][$squad]??0)+$minutes;
            $season['performance']+=$minutes*(int)($context['performance']??50);
        } elseif ($type==='aging' && (int)($row['verletzt']??0)>0) {
            $season['injured_weeks']++;
        }
        if ($type!=='match') {
            if (in_array($type,['winter_update','final_update'],true)) {
                $season['age_effect']=round(($season['age_effect']??0)+$aging,4);
            }
            $season['current']=(float)($changes[$strengthColumn]??$row[$strengthColumn]??0);
            $season['months'][date('Y-m',$observed)]=$season['current'];
            foreach ($attributes as $column=>$value) {
                $season['attributes'][$column]=[$season['attributes'][$column][0]??(int)$row[$column],$value];
            }
        }
        if (!empty($context['cycle_name'])) $season['label']=$context['cycle_name'];
        if (in_array($type,['winter_update','final_update'],true)) {
            $phase=$type==='winter_update'?'Winterpause':'Saisonende';
            $season['updates'][$type]=['label'=>$phase,'at'=>$at,'strength'=>$season['current'],'changed_attributes'=>count($attributes),
                'strength_before'=>(float)($row[$strengthColumn]??0),'potential'=>(float)($changes['potenzial']??$row['potenzial']??0)];
            if ($type==='final_update') $season['archived_at']=$at;
        }
        $state['evolution_seasons'][$campaign]=$season;
        uasort($state['evolution_seasons'],static fn($a,$b)=>$a['from']<=>$b['from']);
        $state['evolution_seasons']=array_slice($state['evolution_seasons'],-12,null,true);
    }

    public static function seasonHistory(array $row): array {
        $state=json_decode($row[self::STATE]??'{}',true)?:[];
        return $state['evolution_seasons']??[];
    }
}
