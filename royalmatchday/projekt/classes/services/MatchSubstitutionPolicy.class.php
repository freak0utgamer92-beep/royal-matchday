<?php
/** Competition rules frozen with the native checkpoint; no presentation input. */
final class MatchSubstitutionPolicy {
    public static function rules(SimulationMatch $m) {
        if($m->substitutionRules!==null)return $m->substitutionRules;
        $type=CompetitionContextService::contextFromSimulationMatch($m)['competition_type']??'league';
        $group=$type==='friendly'?'friendly':($type==='cup'?'cup':(in_array($type,array('league','national'),true)?'league':'international'));
        $read=function($suffix,$default)use($group){return max(0,min(20,(int)getConfig('sim_sub_'.$group.'_'.$suffix,$default)));};
        return $m->substitutionRules=array('group'=>$group,'maximum'=>$read('maximum',5),'windows'=>$read('windows',3),
            'extra_maximum'=>$read('extra_maximum',1),'extra_windows'=>$read('extra_windows',1));
    }
    public static function allowance(SimulationMatch $m,SimulationTeam $team,$stop) {
        $r=self::rules($m);$extra=!empty($m->extraTimeStarted);
        $team->substitutionMaximum=$r['maximum']+($extra?$r['extra_maximum']:0);
        if($team->substitutionsExecuted >= $team->substitutionMaximum)return 'substitution_limit_reached';
        $used=$m->substitutionWindows[$team->id]??array();
        if(!$m->substitutionInterval && !isset($used[$stop]) && count($used)>=$r['windows']+($extra?$r['extra_windows']:0))return 'substitution_windows_exhausted';
        return null;
    }
    public static function commit(SimulationMatch $m,SimulationTeam $team,$stop) {
        $reason=self::allowance($m,$team,$stop);if($reason!==null)throw new LogicException('Illegal substitution: '.$reason);
        if(!$m->substitutionInterval)$m->substitutionWindows[$team->id][$stop]=true;
    }
}
