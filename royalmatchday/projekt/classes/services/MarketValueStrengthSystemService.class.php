<?php
/******************************************************
 * Dynamischer Marktwert.
 * Staerke und Attribute werden im laufenden System nicht mehr aus MW-Gruppen
 * abgeleitet, sondern separat ueber Performance, Talent, Alter und Potenzial.
 * Historische Korridore bleiben für bestehende Import- und Anzeigeaufrufe verfügbar.
 ******************************************************/

class MarketValueStrengthSystemService {

	/** @var array[] [min_eur, max_eur, min_strength, max_strength] — max_eur exklusiv außer letzte Stufe */
	private static $YOUTH_TIERS = array(
		array(0, 250000, 1, 18),
		array(250000, 1000000, 15, 28),
		array(1000000, 2000000, 25, 38),
	);

	/** @var array[] Profi-Mannschaft */
	private static $PRO_TIERS = array(
		array(0, 250000, 1, 18),
		array(250000, 1000000, 15, 28),
		array(1000000, 2000000, 25, 38),
		array(2000000, 5000000, 35, 48),
		array(5000000, 10000000, 40, 52),
		array(10000000, 25000000, 50, 60),
		array(25000000, 50000000, 58, 68),
		array(50000000, 100000000, 65, 78),
		array(100000000, 150000000, 75, 85),
		array(150000000, 200000000, 85, 90),
		array(200000000, 250000001, 90, 95),
	);

	public static function isEnabled() {
		return (int) getConfig('marketvalue_dynamic_system_enabled', 1) === 1;
	}

	public static function isMatchUpdateEnabled() {
		return self::isEnabled() && (int) getConfig('marketvalue_dynamic_match_enabled', 0) === 1;
	}

	/**
	 * Glättet Marktwerte auf nachvollziehbare Schritte.
	 *
	 * Dadurch entstehen keine "krummen" Cent-/Ein-Euro-artigen Enden wie
	 * 176.461.712 €, sondern Spielwerte wie 176.500.000 €, 20.100.000 €,
	 * 20.100 € oder 2.100 €.
	 */
	public static function normalizeMarketValue($marketValue) {
		$marketValue = (int) $marketValue;
		if ($marketValue <= 0) {
			return 0;
		}
		if ($marketValue >= 1000000) {
			$step = 100000;
		} else {
			$step = 100;
		}
		return max($step, (int) round($marketValue / $step) * $step);
	}


    public const MAX_MATCH_MOVEMENT=0.004;
    public const MAX_SEASON_MOVEMENT=0.08;

    public static function projectValue(array $row,int $at,array $evidence,bool $season): int {
        $youth=!array_key_exists('w_staerke',$row);
        $strength=PlayerRatingService::clamp((float)($row['w_staerke']??$row['strength']??50));
        $age=GamePlayerDevelopmentService::age($row,$at)?:25;
        $potential=GamePlayerDevelopmentService::potential($row,$at);
        $ageFactor=match(true) {$age<=22=>1.07,$age<=27=>1.0,default=>max(0.27,exp(-($age-27)*0.095))};
        $headroom=max(0,$potential-$strength)*max(0,min(1,(29-$age)/11));
        $minutes=PlayerRatingService::clamp((float)($evidence['minutes']??0),0,5000);
        $sample=$minutes/($minutes+1000);
        $performance=PlayerRatingService::clamp((float)($evidence['performance']??0.55),0,1);
        $level=PlayerRatingService::clamp((float)($evidence['level']??1),0.4,1.2);
        $contract=isset($row['vertrag_spiele']) ? 0.90+min(5,max(0,(int)$row['vertrag_spiele']))*0.035 : 1;
        $signals=PlayerRatingService::clamp((float)($evidence['context']??0),-0.012,0.012);
        $target=1_800_000*exp(($strength-65)*0.153)*$ageFactor
            *(1+min(0.35,$headroom*0.023))*$contract*(0.62+0.38*$level)
            *(0.84+0.22*$sample+($performance-0.55)*0.50*$sample)*(1+5*$signals);
        if ($youth) $target*=0.48;
        else $target *= 1+max(0,min(3,(int)($evidence['award_prestige_pct']??0)))/100;
        $target=PlayerRatingService::clamp($target,500,(float)($evidence['ceiling']??250_000_000));
        $previous=(int)($row['marktwert']??0);
        if ($previous<=0) {
            // A first valuation needs sustained playing time and above-neutral performance.
            if ($minutes<270 || $performance<=0.55) return 0;
            $entryWeight=min(1,$minutes/1800)*min(1,($performance-0.55)/0.20);
            return self::normalizeMarketValue((int)round($target*$entryWeight));
        }
        $limit=min($season?self::MAX_SEASON_MOVEMENT:self::MAX_MATCH_MOVEMENT,
            PlayerRatingService::clamp((float)($evidence['limit']??1),0,1));
        if (!$limit) return $previous;
        $weight=$season?0.12:(0.002+0.004*$sample);
        $delta=PlayerRatingService::clamp(log($target/$previous)*$weight,-$limit,$limit);
        $movement=(int)floor(abs($delta*$previous));
        return max(1,$previous+($delta<0?-$movement:$movement));
    }

    private static function evidence(DbConnection $db,int $id,bool $youth,int $at,int $season):array {
        if ($youth) {
            $from='youthmatch_player P JOIN youthmatch M ON M.id=P.match_id';
            $player='P.player_id';
            $minutes='P.minutes_played';
            $grade='P.grade';
            $completed="M.simulated='1' AND M.youth_saison_id>0 AND M.youth_league_match=1";
            $period=$season>0?"M.youth_saison_id=$season":"M.matchdate>=".($at-180*86400)." AND M.matchdate<=$at";
        } else {
            $from='spiel_berechnung P JOIN spiel M ON M.id=P.spiel_id';
            $player='P.spieler_id';
            $minutes='P.minuten_gespielt';
            $grade='P.note';
            $completed="M.berechnet='1' AND LOWER(M.spieltyp) NOT LIKE '%freundschaft%' AND LOWER(M.spieltyp) NOT LIKE '%friendly%'";
            $period=$season>0?"M.saison_id=$season":"M.datum>=".($at-180*86400)." AND M.datum<=$at";
        }
        $mark="CASE WHEN $grade BETWEEN 1 AND 6 THEN (6-$grade)/5 WHEN $grade>6 AND $grade<=10 THEN ($grade-3)/7 END";
        $result=TrainingCenterService::rows($db,"SELECT SUM($minutes) minutes,
            SUM(($mark)*$minutes)/NULLIF(SUM(CASE WHEN ($mark) IS NOT NULL THEN $minutes ELSE 0 END),0) performance
            FROM $from WHERE $player=$id AND $minutes>0 AND $completed AND $period")[0]??[];
        return ['minutes'=>(int)($result['minutes']??0),'performance'=>(float)($result['performance']??0.55)];
    }

    public static function writeEventValue(DbConnection $db,array $row,bool $youth,int $at,array $context,int $season=0): void {
        if ($season ? !self::isEnabled() : !self::isMatchUpdateEnabled()) return;
        $id=(int)$row['id'];
        $evidence=self::evidence($db,$id,$youth,$at,$season);
        if (!$youth) {
            require_once __DIR__.'/RmdAwardPrestige.class.php';
            $evidence['award_prestige_pct']=RmdAwardPrestige::bonus($db,'market_pct',$id,$at);
        }
        if (!$season) {
            // The current match can still be marked open while its development event is being persisted.
            $state=json_decode($row[GamePlayerDevelopmentService::STATE]??'{}',true)?:[];
            $evidence['performance']=(float)($state['performance_trend']??$evidence['performance']);
            $evidence['minutes']=max($evidence['minutes'],(int)($context['minutes']??0));
        }
        $level=(float)($context['level']??$row['market_league_level']??($youth?0.66:1.0));
        if (!$youth && ($row['team_type']??'')==='reserve' && $season) $level*=0.84;
        $strategy=$season?'season':'match';
        $evidence+=['level'=>$level,'limit'=>max(0,(float)getConfig('marketvalue_dynamic_'.$strategy.'_max_pct',$season?8:0.4)/100)];
        $configured=(int)getConfig($youth?'marketvalue_dynamic_youth_mv_cap':'marketvalue_dynamic_senior_mv_cap',0);
        if ($configured>0) $evidence['ceiling']=$configured;
        $new=self::projectValue($row,$at,$evidence,$season>0);
        if ($new===(int)($row['marktwert']??0)) return;
        $db->queryUpdate(['marktwert'=>$new],$youth?'youthplayer':'spieler','id = %d',$id);
        if (!$youth && class_exists('PlayerMarketValueHistoryService')) {
            PlayerMarketValueHistoryService::recordSeniorChange($db,$id,$new,(int)($row['verein_id']??0));
        }
    }


	public static function getStrengthCorridorForMv($mv, $isYouth) {
		$tier = self::_findTier((int) $mv, $isYouth);
		return array((int) $tier[2], (int) $tier[3]);
	}

	private static function _findTier($mv, $isYouth) {
		$tiers = $isYouth ? self::$YOUTH_TIERS : self::$PRO_TIERS;
		$n = count($tiers);
		for ($i = 0; $i < $n - 1; $i++) {
			if ($mv >= $tiers[$i][0] && $mv < $tiers[$i][1]) {
				return $tiers[$i];
			}
		}
		return $tiers[$n - 1];
	}

}
