<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it and/or modify it
  under the terms of the GNU Lesser General Public License as published by the
  Free Software Foundation, either version 3 of the License, or any later version.

******************************************************/

/**
 * Observer which creates match report texts for each action.
 *
 * @author Ingo Hofmann
 */
class MatchReportSimulatorObserver implements ISimulatorObserver {
    private $_db;
    function __construct(WebSoccer $websoccer, DbConnection $db) { $this->_db=$db; }
    public function onSubstitution(SimulationMatch $match, SimulationSubstitution $substitution) {
        $rawReason=(string)($substitution->reason??$substitution->source??'neutral');
        $reason=array('normal'=>'neutral','chasing_no_chances'=>'offensive_change','down_to_ten_chasing'=>'offensive_change',
            'protecting_under_pressure'=>'defensive_change','down_to_ten_compact'=>'defensive_change',
            'stabilize_pressure'=>'tactical','friendly_experiment'=>'tactical')[$rawReason]??$rawReason;
        if(!in_array($reason,array('injury','fatigue','tactical','formation_change','offensive_change','defensive_change','performance','card_risk','time_management','neutral'),true))$reason='neutral';
        TickerV2Output::decision($this->_db,$match,'substitution',$substitution->playerIn->team,
            array('sub_out'=>$substitution->playerOut,'sub_in'=>$substitution->playerIn),
            'completed',array('substitution_reason'=>$reason,'engine_reason'=>$rawReason));
    }
    public function onSubstitutionPreparation(SimulationMatch $match, SimulationTeam $team, array $substitutions) {
        if(!$substitutions)return;
        $roles=array();$planned=array();
        foreach($substitutions as $index=>$sub) {
            $roles['sub_in_'.($index+1)]=$sub->playerIn;
            $roles['sub_out_'.($index+1)]=$sub->playerOut;
            $planned[]=array('in'=>(int)$sub->playerIn->id,'out'=>(int)$sub->playerOut->id,
                'reason'=>(string)($sub->reason??$sub->source??'neutral'),'position'=>(string)$sub->position,
                'scheduled_minute'=>(int)$sub->minute);
        }
        TickerV2Output::decision($this->_db,$match,'substitution_preparation',$team,$roles,
            'planned',array('planned_substitutions'=>$planned));
    }
    public function onStoppageTime(SimulationMatch $match,$period,$minutes) {
        TickerV2Output::decision($this->_db,$match,'match_boundary',$match->homeTeam,array(),
            'stoppage_time',array('period'=>(string)$period,'added_minutes'=>(int)$minutes));
    }
    public function onPeriodBoundary(SimulationMatch $match,$stage) {
        if(in_array($stage,array('extra_time','extra_time_half','extra_time_end','shootout_start'),true)) {
            TickerV2Output::decision($this->_db,$match,'match_boundary',$match->homeTeam,array(),$stage,
                array('boundary_stage'=>$stage,'is_key_event'=>true));return;
        }
        $intro=array('home_formation'=>TacticalSystemService::getPresetLabel((string)$match->homeTeam->formationPreset),
            'away_formation'=>TacticalSystemService::getPresetLabel((string)$match->guestTeam->formationPreset),
            'weather'=>(string)$match->weatherType,'temperature'=>$match->weatherTempC,'wind_kmh'=>$match->weatherWindKmh);
        $editorialContext=MatchEditorialContext::build($match,(string)$stage);
        $editorial=MatchEditorialService::render($editorialContext);
        $output=TickerV2Output::decision($this->_db,$match,'match_boundary',$match->homeTeam,array(),
            (string)$stage,array('boundary_stage'=>(string)$stage,'prematch_decision'=>$match->v21PrematchDecision,'v21_match_intro'=>$intro,
                'match_editorial'=>$editorial,'match_editorial_context'=>$editorialContext));
    }
    public function onMatchCompleted(SimulationMatch $match) { $this->onPeriodBoundary($match,'full_time'); }
    public function onBeforeMatchStarts(SimulationMatch $match) { $this->onPeriodBoundary($match,'pre_match'); }
}
