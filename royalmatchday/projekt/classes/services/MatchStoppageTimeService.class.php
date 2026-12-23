<?php

/** Computes a fixed simulation time budget. Public prose is never an input. */
class MatchStoppageTimeService {
	public static function register(SimulationMatch $m,$type,$key,$seconds,$late=false) {
		if(isset($m->stoppageInterruptions[$key]))return;
		if(count($m->stoppageInterruptions)>=1024)throw new LogicException('Interruption checkpoint limit exceeded');
		$m->stoppageInterruptions[$key]=array('minute'=>(int)$m->minute,'type'=>$type,'seconds'=>(int)$seconds,
			'late_extension'=>(bool)$late,'duration_model'=>'fixed_budget_not_measured_real_time');
	}
	public static function observe(SimulationMatch $m,array $e) {
		if(!empty($e['flags']['ticker_v2_observation']) || !empty($e['flags']['penalty_shootout']))return;
		$type=$e['event_type'];$actor=(int)($e['roles']['actor']['id']??0);$minute=(int)$e['minute'];
		if($type==='goal' || (in_array($type,array('penalty','free_kick'),true) && $e['outcome']==='goal'))
			self::register($m,'goal','goal:'.$minute.':'.$e['team_id'].':'.json_encode($e['match_snapshot']['score']??array()),28);
		elseif(in_array($type,array('yellow_card','second_yellow_card','red_card'),true))
			self::register($m,'card','card:'.$minute.':'.$actor.':'.$type,10);
		elseif(in_array($type,array('injury','treatment'),true))
			self::register($m,'medical','medical:'.$minute.':'.$actor,38,true);
	}

	public static function minutes(?DbConnection $db, SimulationMatch $match, $fromMinute, $toMinute, $min, $max) {
		$seconds = 0;
		foreach($match->stoppageInterruptions as $i)
			if($i['minute']>=$fromMinute && $i['minute']<=$toMinute)$seconds+=$i['seconds'];
		$calculated = (int) ceil($seconds / 60);
		return max((int) $min, min((int) $max, $calculated));
	}

	public static function hasLateExtensionTrigger(?DbConnection $db, SimulationMatch $match, $minute) {
		foreach($match->stoppageInterruptions as $i)if($i['minute']===(int)$minute && $i['late_extension'])return true;
		return false;
	}
}
