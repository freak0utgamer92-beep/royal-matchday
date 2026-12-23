<?php

/**
 * Source-neutral season splits. Ratings use a 0–10 scale. Skill observations are
 * percentiles from same-position peers in the given competition, with an optional sample size.
 */
final class HistoricalPlayerAssessmentService {
    private const SEASON_WEIGHTS=[0.6,0.3,0.1];
    private const PERFORMANCE=[
        'T'=>['save_percentile'=>0.60,'claims_percentile'=>0.25,'distribution_percentile'=>0.15],
        'IV'=>['duels_percentile'=>0.45,'interceptions_percentile'=>0.35,'passing_percentile'=>0.20],
        'AV'=>['duels_percentile'=>0.35,'interceptions_percentile'=>0.25,'creation_percentile'=>0.40],
        'DM'=>['interceptions_percentile'=>0.40,'duels_percentile'=>0.25,'passing_percentile'=>0.35],
        'ZM'=>['passing_percentile'=>0.55,'creation_percentile'=>0.30,'interceptions_percentile'=>0.15],
        'OM'=>['creation_percentile'=>0.55,'passing_percentile'=>0.25,'finishing_percentile'=>0.20],
        'FL'=>['creation_percentile'=>0.40,'dribbling_percentile'=>0.35,'finishing_percentile'=>0.25],
        'MS'=>['finishing_percentile'=>0.65,'creation_percentile'=>0.15,'aerial_percentile'=>0.20],
    ];
    private const ATTRIBUTES=[
        'short_passing_percentile'=>'passspiel_kurz','long_passing_percentile'=>'passspiel_lang',
        'dribbling_percentile'=>'dribbling','crossing_percentile'=>'flankenpraezision',
        'finishing_percentile'=>'abschluss','interceptions_percentile'=>'abfangverhalten',
        'duels_percentile'=>'zweikampf','handling_percentile'=>'strafraumbeherrschung',
        'distribution_percentile'=>'abschlaege','sprint_percentile'=>'schnelligkeit',
        'reaction_percentile'=>'reaktionsgeschwindigkeit','first_touch_percentile'=>'ballannahme',
    ];


    public static function initialImportProfile(array $row, string $position, int $reference): array {
        $generated=PlayerGlobalAttributeService::buildColumnsFromInput(
            array_replace($row,['base_strength'=>$reference]),$position,0,true
        );
        $weights=PlayerRatingService::weights($position);
        $fixedWeight=0;
        if (isset($weights['kopfballspiel'])) {
            $generated['ga_kopfballspiel']=KopfballStaerkeService::compute(
                (int)($row['groesse']??0),$position,(string)($row['position']??''),0
            );
            $fixedWeight=$weights['kopfballspiel'];
        }
        $shift=($reference-PlayerRatingService::score($generated,$position))*100/(100-$fixedWeight);
        foreach (array_keys($weights) as $attribute) {
            $field='ga_'.$attribute;
            if ($attribute!=='kopfballspiel' && isset($generated[$field])) {
                $generated[$field]=(int)round(PlayerRatingService::clamp($generated[$field]+$shift));
            }
        }
        if (isset($row['pa_1'])) {
            foreach (PlayerAttributeDefinitionService::getSlotDefinitions($position) as $index=>$slot) {
                $field=GamePlayerDevelopmentService::slotColumn($slot['key']);
                $generated['pa_'.($index+1)]=isset($generated[$field])?(int)$generated[$field]:$reference;
            }
        }
        if (isset($row['w_technik'],$row['pa_1'])) {
            $legacy=PlayerAttributeDefinitionService::deriveLegacyStrengthsFromPaRow(
                array_replace($row,$generated,['position_main'=>$position]));
            $generated['w_technik']=$legacy['w_technik'];
        }
        $strength=(int)round(PlayerRatingService::score($generated,$position));
        $generated[array_key_exists('strength',$row)?'strength':'w_staerke']=$strength;
        if (isset($row['potenzial'])) $generated['potenzial']=max($strength,(int)$row['potenzial']);
        return $generated;
    }

    public static function importAge(array $row): ?int {
        $age=(int)($row['age']??0);
        if ($age>=12 && $age<=60) return $age;
        $birthday=SofascoreHtmlParser::date($row['birthday']??'');
        return $birthday!=='' && $birthday<=date('Y-m-d')?(new DateTimeImmutable($birthday))->diff(new DateTimeImmutable('today'))->y:null;
    }

    public static function provisionalImportProfile(array $row,string $competition,string $squad,array $positions,?array $schema=null,?array $leagueProfile=null,bool $decimalBasis=false): array {
        $age=self::importAge($row);
        $position=$positions[0]??'ZM';
        $youth=$squad==='youth';
        $model=['position_main'=>$position,'position_second'=>$positions[1]??'','position_third'=>$positions[2]??'',
            'age'=>$age,'transfermarkt_player_id'=>$row['tm_player_id']??null,'geburtstag'=>$row['birthday']??null,
            'nachname'=>$row['full_name']??'','starker_fuss'=>$row['starker_fuss']??null,'groesse'=>$row['groesse']??null,
            'generation_team'=>$squad,'generation_competition'=>$leagueProfile??CompetitionStrengthService::starter($competition),
            'generation_performance'=>$row['generation_performance']??null,
            'generation_market_value'=>max(0,(int)($row['marktwert_eur']??0)),
            'generation_squad_reference'=>$row['generation_squad_reference']??null,
            'generation_observations'=>$row['generation_observations']??[]]+AttributeGenerationService::blankAttributes();
        $styleColumns=PlayerPlayingStyleService::toDbColumns([]);
        $model+=$schema===null?$styleColumns:array_intersect_key($styleColumns,$schema);
        $at=(int)getNowAsTimestamp();
        $generated=AttributeGenerationService::generate($model,$youth,'full',[],null,$at,true);
        $reference=$generated['target'];
        $profile=$generated['values']+array_intersect_key($generated['changes'],$styleColumns)+[$youth?'strength':'w_staerke'=>$decimalBasis?$generated['score']:$reference];
        if ($youth) {
            $potential=PlayerPotentialService::initialRating((float)$profile['strength'],[
                'identity_key'=>(string)($row['tm_player_id']??$row['full_name']??''),'birthday'=>$row['birthday']??'',
                'position_main'=>$position,'squad'=>'youth'],['age'=>$age]);
            $profile['potenzial']=$potential['potential'];
        } else $profile['w_technik']=PlayerAttributeDefinitionService::deriveLegacyStrengthsFromPaRow($profile+['position_main'=>$position])['w_technik'];
        if ($schema===null) return $profile;
        if (isset($schema[GamePlayerDevelopmentService::STATE])) {
            $state=GamePlayerDevelopmentService::STATE;
            $details=json_decode(AttributeGenerationService::state($model,$generated,$at),true,64,JSON_THROW_ON_ERROR);
            $details['initial_rating']=['source'=>'RMD-Referenz','version'=>CompetitionStrengthService::RATING_MODEL,
                'competition'=>$model['generation_competition']['source'],'reference_code'=>$model['generation_competition']['reference_code']??null,
                'strength'=>$profile[$youth?'strength':'w_staerke'],'applied_target'=>$reference,'rated_at'=>$at];
            $profile[$state]=json_encode($details,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        }
        return array_intersect_key($profile,$schema);
    }

    public static function assess(?int $playerId,array $profile,array $splits,int $mode=3,array $policy=[]): array {
        if (($playerId!==null && $playerId<1) || $mode<1 || $mode>3) throw new InvalidArgumentException('Ungültige Spieler-ID oder Saisonanzahl.');
        $seasonWeights=$policy['season_weights']??self::SEASON_WEIGHTS;
        if (!is_array($seasonWeights) || count($seasonWeights)!==3) throw new InvalidArgumentException('Drei Saisongewichte erforderlich.');
        $seasonWeights=array_map(static fn($v)=>self::number($v,0.001,100,'Saisongewicht'),array_values($seasonWeights));
        $position=PlayerRatingService::position($profile['position_main']??'ZM');
        $group=PlayerRatingService::group($position);
        $isYouth=(bool)($profile['youth']??false);
        $baseline=self::number($profile['reference_strength']??($isYouth?45:58),1,99,'Vergleichsstärke');
        $age=(int)self::number($profile['age']??23,12,55,'Alter');
        $competitions=$policy['competition_levels']??[];
        if (!is_array($competitions)) throw new InvalidArgumentException('Ungültige Wettbewerbsstufen.');
        $seasons=[]; $seen=[];
        foreach ($splits as $line) {
            if (!is_array($line) || empty($line['completed'])) continue;
            $year=self::integer($line['season_end_year']??null,1900,2200,'Saisonende');
            $competition=(string)($line['competition']??'');
            $club=(string)($line['club']??'');
            $key=$year.'|'.$competition.'|'.$club.'|'.(string)($line['segment']??'');
            if (isset($seen[$key])) throw new InvalidArgumentException('Überlappender Saisonausschnitt: '.$key);
            $seen[$key]=true;
            $minutes=self::integer($line['minutes']??0,0,10000,'Spielminuten');
            $rated=isset($line['rated_matches'])?self::integer($line['rated_matches'],0,150,'Bewertete Spiele'):null;
            $quality=self::number($line['quality']??0.65,0,1,'Datenqualität');
            $level=isset($competitions[$competition])?self::number($competitions[$competition],0,1,'Wettbewerbsstärke'):null;
            $youth=(bool)($line['youth']??$isYouth);
            $reference=PlayerRatingService::clamp($baseline+($level===null?0:(($level-0.5)*16))-($youth&&!$isYouth?5:0));
            $reliability=$minutes/($minutes+($youth?1250:950))*$quality*($level===null?0.85:1);
            $counts=[];
            foreach (['appearances','starts','goals','assists','yellow_cards','red_cards'] as $field) {
                if (isset($line[$field])) $counts[$field]=self::integer($line[$field],0,300,$field);
            }
            foreach (['xg','xa'] as $field) {
                if (isset($line[$field])) $counts[$field]=self::number($line[$field],0,250,$field);
            }
            if (isset($counts['starts'],$counts['appearances']) && $counts['starts']>$counts['appearances']) {
                throw new InvalidArgumentException('Startelfeinsätze überschreiten die Einsätze.');
            }
            $metrics=$line['metrics']??[];
            if (!is_array($metrics)) throw new InvalidArgumentException('Ungültige Leistungsindikatoren.');
            $roleGroup=PlayerRatingService::group($line['position']??$position);
            $role=self::PERFORMANCE[$roleGroup];
            $roleMetrics=$metrics;
            if ($minutes>0) foreach (['finishing_percentile'=>'xg','creation_percentile'=>'xa'] as $target=>$field) {
                if (!isset($counts[$field]) || isset($roleMetrics[$target])) continue;
                $benchmark=$policy['rate_benchmarks'][$competition][$roleGroup][$field]??null;
                if (!is_array($benchmark)) continue;
                $median=self::number($benchmark['median']??null,0,5,'Vergleichsmedian');
                $scale=self::number($benchmark['scale']??null,0.01,5,'Vergleichsstreuung');
                $roleMetrics[$target]=PlayerRatingService::clamp(50+20*($counts[$field]*90/$minutes-$median)/$scale,0,100);
            }
            $score=0.0; $weight=0.0;
            foreach ($role as $field=>$share) {
                if (!isset($roleMetrics[$field])) continue;
                $score+=(self::number($roleMetrics[$field],0,100,$field)-50)*$share*0.38;
                $weight+=$share;
            }
            if (isset($line['rating'])) {
                $rating=self::number($line['rating'],0,10,'Spielbewertung');
                $ratingsWeight=$rated===null?0.45:0.60*$rated/($rated+6);
                $score+=PlayerRatingService::clamp(($rating-6.75)*15,-17,19)*$ratingsWeight;
                $weight+=$ratingsWeight;
            }
            $confidence=$reliability*min(1,$weight);
            $value=PlayerRatingService::clamp($reference+($weight>0?$score/$weight*$confidence:0));
            $skills=[];
            foreach (self::ATTRIBUTES as $field=>$attribute) {
                if (!isset($metrics[$field]) || PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($attribute,$position)) continue;
                $skills[$attribute]=['signal'=>(self::number($metrics[$field],0,100,$field)-50)*0.38,'confidence'=>$reliability];
            }
            $seasons[$year][]=['minutes'=>$minutes,'weight'=>$minutes*$quality,'score'=>$value,'confidence'=>$confidence,
                'skills'=>$skills,'competition'=>$competition,'club'=>$club,'level'=>$level,'source'=>(string)($line['source']??''),'quality'=>$quality,
                'known_indicators'=>array_values(array_intersect(array_keys($roleMetrics),array_keys($role)))];
        }
        krsort($seasons,SORT_NUMERIC);
        $latest=isset($policy['latest_completed_year'])?self::integer($policy['latest_completed_year'],1900,2200,'Letzte abgeschlossene Saison'):(int)(array_key_first($seasons)??0);
        $yearWeights=0; $estimate=0.0; $confidence=0.0; $details=[]; $attributeTotals=[];
        foreach ($seasons as $year=>$periods) {
            $distance=$latest-$year;
            if ($distance<0 || $distance>=$mode) continue;
            $w=$seasonWeights[$distance];
            $exposure=array_sum(array_column($periods,'weight'));
            if ($exposure<=0) continue;
            $score=0.0; $reliability=0.0;
            foreach ($periods as $period) {
                $fraction=$period['weight']/$exposure;
                $score+=$period['score']*$fraction;
                $reliability+=$period['confidence']*$fraction;
                foreach ($period['skills'] as $key=>$skill) {
                    $q=$fraction*$w*$skill['confidence'];
                    $attributeTotals[$key][0]=($attributeTotals[$key][0]??0)+$skill['signal']*$q;
                    $attributeTotals[$key][1]=($attributeTotals[$key][1]??0)+$q;
                }
            }
            $yearWeights+=$w; $estimate+=$score*$w; $confidence+=$reliability*$w;
            $details[$year]=['score'=>round($score,3),'confidence'=>round($reliability,4),'weight'=>$w,
                'minutes'=>array_sum(array_column($periods,'minutes')),
                'splits'=>array_map(static function($p){unset($p['skills'],$p['weight']);return $p;},$periods)];
        }
        if ($yearWeights>0) {
            $estimate/=$yearWeights; $confidence/=$yearWeights;
            foreach ($details as &$detail) $detail['weight']=round($detail['weight']/$yearWeights,5);
            unset($detail);
        } else $estimate=$baseline;
        $series=array_column($details,'score');
        $trend=count($series)>1?PlayerRatingService::clamp(($series[0]-end($series))/10,-1,1):0;
        if (count($series)>1) $confidence*=1/(1+(max($series)-min($series))/30);
        $proposals=[]; $unknown=[];
        foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $key) {
            $column='ga_'.$key;
            $base=$profile[$column]??null;
            if (!is_numeric($base) || !isset($attributeTotals[$key]) || !$yearWeights) {
                $unknown[]=$key;
                continue;
            }
            $support=min(1,$attributeTotals[$key][1]/$yearWeights);
            $proposals[$column]=['value'=>(int)round(PlayerRatingService::clamp((float)$base+$attributeTotals[$key][0]/$yearWeights)),
                'confidence'=>round($support,4)];
        }
        return ['player_id'=>$playerId,'version'=>PlayerRatingService::VERSION,'position'=>$position,'season_mode'=>$mode,
            'review_required'=>true,'strength_proposal'=>(int)round($estimate),
            'potential_proposal'=>PlayerRatingService::projectedPotential($estimate,$age,$position,$trend,$confidence,(float)($profile['development_rate']??100)/100),
            'confidence'=>round($confidence,4),'seasons'=>$details,'attributes'=>$proposals,'unverified_attributes'=>$unknown,
            'reference_strength'=>$baseline];
    }

    private static function number($value,float $min,float $max,string $field): float {
        if (!is_numeric($value) || !is_finite((float)$value) || (float)$value<$min || (float)$value>$max) {
            throw new InvalidArgumentException('Ungültiger Wert für '.$field.'.');
        }
        return (float)$value;
    }

    private static function integer($value,int $min,int $max,string $field): int {
        $number=self::number($value,$min,$max,$field);
        if (floor($number)!==$number) throw new InvalidArgumentException('Ganzzahl erforderlich für '.$field.'.');
        return (int)$number;
    }
}
