<?php

final class PlayerRatingService {
    public const VERSION = '2026.12-attribute-balance';

    private const WEIGHTS = [
        'T' => ['reaktionsgeschwindigkeit'=>28,'strafraumbeherrschung'=>23,'stellungsspiel'=>21,'konzentration'=>13,'abschlaege'=>9,'kommunikation'=>6],
        'IV'=> ['zweikampf'=>19,'tackling'=>15,'defensives_stellungsspiel'=>19,'abfangverhalten'=>14,'kopfballspiel'=>15,'robustheit'=>12,'passspiel_kurz'=>6],
        'AV'=> ['schnelligkeit'=>16,'antritt'=>11,'tackling'=>17,'defensivlaufwege'=>17,'flankenpraezision'=>16,'passspiel_kurz'=>13,'stellungsspiel'=>10],
        'DM'=> ['zweikampf'=>15,'antizipation'=>14,'abfangverhalten'=>15,'stellungsspiel'=>14,'passspiel_kurz'=>16,'passspiel_lang'=>14,'entscheidungsverhalten'=>12],
        'ZM'=> ['passspiel_kurz'=>19,'passspiel_lang'=>13,'ballkontrolle'=>15,'uebersicht'=>17,'entscheidungsverhalten'=>16,'spielintelligenz'=>12,'stellungsspiel'=>8],
        'OM'=> ['ballannahme'=>12,'ballkontrolle'=>14,'passspiel_kurz'=>14,'kreativitaet'=>18,'uebersicht'=>17,'abschluss'=>11,'offensivlaufwege'=>14],
        'FL'=> ['schnelligkeit'=>10,'antritt'=>10,'dribbling'=>21,'flankenpraezision'=>14,'ballkontrolle'=>13,'offensivlaufwege'=>9,'abschluss'=>7,'kreativitaet'=>9,'eins_gegen_eins_offensiv'=>7],
        'MS'=> ['abschluss'=>22,'positionierung'=>18,'offensivlaufwege'=>12,'abschluss_unter_druck'=>10,'kopfballspiel'=>7,'ballannahme'=>10,'kaltschnaeuzigkeit'=>8,'spielintelligenz'=>8,'passspiel_kurz'=>5],
    ];

    public static function position($value): string {
        $value = explode('.',strtoupper(trim((string)$value)))[0];
        return PlayerAttributeDefinitionService::normalizeMainPosition(strtr($value,['LA'=>'LS','RA'=>'RS','TORWART'=>'T']));
    }

    public static function group($position): string {
        return match (self::position($position)) {
            'LV','RV'=>'AV','LM','RM','LS','RS'=>'FL',
            'T'=>'T','IV'=>'IV','DM'=>'DM','OM'=>'OM','MS'=>'MS',
            default=>'ZM',
        };
    }

    public static function weights($position): array {
        return self::WEIGHTS[self::group($position)];
    }

    public static function clamp(float $value,float $min=1,float $max=99): float {
        return min($max,max($min,$value));
    }

    public static function precise(float $strength): float {
        return round($strength,4,PHP_ROUND_HALF_UP);
    }

    public static function publicStrength(float $strength): float {
        return round(self::precise($strength),1,PHP_ROUND_HALF_UP);
    }

    public static function visibleChange(float $before,float $after): float {
        return self::precise(self::publicStrength($after)-self::publicStrength($before));
    }

    public static function format(?float $strength): string {
        return $strength===null?'–':number_format(self::publicStrength($strength),1,',','');
    }

    public static function formatChange(?float $change): string {
        if ($change===null) return '–';
        $visible=self::publicStrength($change);
        return ($visible>0?'+':($visible<0?'−':'')).self::format(abs($visible));
    }

    public static function parsePublic($value): ?float {
        if (!is_scalar($value)) return null;
        $input=str_replace(',','.',trim((string)$value));
        if (!preg_match('/^\d{1,3}(?:\.\d)?$/D',$input)) return null;
        $strength=(float)$input;
        return $strength>=1 && $strength<=100?$strength:null;
    }

    public static function filterBoundary(float $visible,bool $upper): float {
        return self::precise($visible+($upper?.05:-.05));
    }

    public static function decimalStorageReady(DbConnection $db): bool {
        return DatabaseMigrationService::isMigrationApplied($db,'202612110003');
    }

    public static function score(array $row,$position=null): float {
        $position = $position ?? $row['position_main'] ?? 'ZM';
        $total = 0.0;
        $covered = 0;
        foreach (self::weights($position) as $key=>$weight) {
            $value=$row['ga_'.$key]??null;
            if (is_numeric($value) && (float)$value>=1) {
                $total+=self::clamp((float)$value,1,100)*$weight;
                $covered+=$weight;
            }
        }
        if (!$covered) {
            if (isset($row['pa_1'])) return PlayerAttributeDefinitionService::computeOverallStrength($row);
            return self::clamp((float)($row['w_staerke']??$row['strength']??50),1,100);
        }
        return self::scoreWeightedTotal($total,$covered);
    }

    public static function scoreWeightedTotal(float $total,int $covered): float {
        $mean=$total/$covered;
        // The elite region measures positional proficiency without requiring perfect individual attributes.
        return self::precise(min(100,$mean+max(0,$mean-80)*0.20));
    }

    public static function attributeMeanForStrength(float $strength): float {
        return $strength<=80?$strength:80+($strength-80)/1.20;
    }

    public static function matchStrength(array $attributes,float $saved,$target,$main,$second='',$third=''): float {
        $main=self::position($main);
        $target=self::position($target);
        // Difference relative to the persisted main-position level preserves existing players.
        $delta=self::score($attributes,$target)-self::score($attributes,$main);
        $ceiling=100;
        if ($target!==$main && $target!==self::position($second?:$main) && $target!==self::position($third?:$main)) {
            $delta=min(0,$delta);
        }
        $candidate=self::clamp($saved+$delta,1,$ceiling);
        $reduction=SimulationHelper::getPositionStrengthReduction($target,$main,$second,$third);
        return self::precise(self::clamp($candidate*(1-$reduction/100),1,$ceiling));
    }

    public static function ratingsForPositions(array $row,array $positions): array {
        $main=$row['position_main']??'ZM';
        $second=$row['position_second']??'';
        $third=$row['position_third']??'';
        $saved=(float)($row['w_staerke']??$row['strength']??self::score($row,$main));
        $values=[];
        foreach ($positions as $position) {
            $values[self::position($position)]=self::matchStrength($row,$saved,$position,$main,$second,$third);
        }
        return $values;
    }

    public static function positionRatings(DbConnection $db,bool $youth,int $id):array {
        if (!GamePlayerDevelopmentService::installed($db)) return [];
        $table=$youth?'youthplayer':'spieler';
        $row=TrainingCenterService::rows($db,"SELECT * FROM $table WHERE id=$id")[0]??[];
        if (!$row) return [];
        return self::ratingsForPositions($row,array_unique(array_filter([$row['position_main']??'ZM',
            $row['position_second']??'',$row['position_third']??''])));
    }

    public static function projectedPotential(float $current,int $age,$position,float $trend,float $evidence,float $developmentRate=1): float {
        $peak=self::group($position)==='T'?31:(self::group($position)==='FL'?26:28);
        $runway=self::clamp(($peak-$age)/11,0,1);
        $headroom=$runway*(4.5+7*$evidence+5*self::clamp($trend,-0.65,1))*self::clamp($developmentRate,0.65,1.35);
        return self::precise(self::clamp($current+$headroom,1,100));
    }
}
