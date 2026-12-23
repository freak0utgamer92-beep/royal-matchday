<?php

/** One presentation contract for history, filters and current live cards.
 * Commentary is supplied by spiel_text; this class never writes commentary.
 */
class BlueprintTickerPresentationService {
	public static function describe(array $row, array $context = array()) {
		$type = (string) ($row['type'] ?? '');
		$kind = (string) ($row['mc_kind'] ?? 'default');
		$event = (string) ($row['mc_event_type'] ?? $context['event_type'] ?? '');
		$flags = (array) ($context['flags'] ?? array());
		$outcome = (string) ($context['outcome'] ?? '');
		$key = '';
		$label = '';
		$decision = '';
		$stage = '';
		$isGoal = !empty($row['mc_is_goal']);
		$isVar = !empty($row['mc_is_var']) || $event === 'var_review';
		$isGlt = !empty($row['mc_is_glt']);
		$isV2=!empty($context['ticker_v2']);
		if($isV2){
			$isGoal=$event==='goal' || (in_array($event,array('penalty','free_kick'),true) && $outcome==='goal');
			$isVar=$event==='var_review' || in_array($flags['var_decision']??'',array('confirmed','overturned','penalty','no_penalty','penalty_withdrawn','red_confirmed','red_withdrawn'),true);
			$isGlt=$event==='goal_line_review' || in_array($flags['goal_line_decision']??'',array('goal','no_goal'),true);
			$kind=array('yellow_card'=>'card','red_card'=>'card','second_yellow_card'=>'card','substitution'=>'sub','penalty'=>'penalty','injury'=>'injury')[$event]??$kind;
			if(in_array($event,array('match_boundary','match_phase'),true))$kind='phase';
		}
		$isTreatment = preg_match('/^(?:Behandlung|Torwart_(?:Zusammenprall|Kollision|ohne_Kontakt)|Sprintduell_(?:Muskelproblem|nach_Kontakt|Sturz|Beschwerden))/', $type)
			&& !preg_match('/(?:Auswechslung_noetig|Wechsel_erforderlich)/i', $type);
		if($event==='treatment')$isTreatment=true;
		if(($flags['var_decision']??'')==='overturned' || ($flags['goal_line_decision']??'')==='no_goal')$isGoal=false;
		if(!empty($flags['penalty_shootout'])){$isGoal=false;$kind='shootout';}
		if ($isGlt) {
			$key = 'goal_line';
			$label = 'TORLINIENTECHNIK';
			$stage = $event==='goal_line_review'?'review':'decision';
			$decision = $stage==='review'?'BALL AUF DER LINIE':($isGoal ? 'TOR' : 'KEIN TOR');
		} elseif ($isVar) {
			$key = 'var';
			$stage = ($flags['var_stage'] ?? '') === 'review' || ($event==='var_review' && $outcome==='checking') || preg_match('/Pruefung|Review/i', $type) ? 'review' : 'decision';
			$label = $stage === 'review' ? 'VAR-ÜBERPRÜFUNG' : 'VAR-ENTSCHEIDUNG';
			if ($stage === 'review') {
				$decision = ($flags['var_reason'] ?? '') === 'handball' || strpos($type, 'Handspiel') !== false
					? 'MÖGLICHES HANDSPIEL' : (stripos($type,'Abseits')!==false?'MÖGLICHES ABSEITS':
						(stripos($type,'Foul')!==false?'MÖGLICHES FOUL':'ÜBERPRÜFUNG LÄUFT'));
			} elseif (preg_match('/Zurueckgenommen|zurueckgenommen|Kein_Elfmeter/', $type) || in_array($outcome, array('no_penalty', 'penalty_withdrawn'), true)) {
				$decision = 'KEIN ELFMETER';
			} elseif (preg_match('/Abseits_VAR_Tor_aberkannt|Torschuss_auf_Tor_VAR_kein_Tor/', $type)) {
				$decision = 'TOR ABERKANNT';
			} elseif (preg_match('/^Karte_rot_VAR/', $type)) {
				$decision = 'ROTE KARTE';
			} elseif (preg_match('/^VAR_(?:Handspiel|Foul)_Elfmeter_/', $type) || $outcome === 'penalty') {
				$decision = 'ELFMETER';
			} elseif ($isGoal) {
				$decision = 'TOR BESTÄTIGT';
			} elseif (preg_match('/Elfmeter/', $type)) {
				$decision = preg_match('/gehalten/i', $type) ? 'ELFMETER GEHALTEN' : 'ELFMETER VERGEBEN';
			}
			if($isV2) {
				if($stage==='review')$decision=array('offside'=>'MÖGLICHES ABSEITS','handball'=>'MÖGLICHES HANDSPIEL','foul'=>'MÖGLICHES FOUL')[$flags['var_reason']??'']??'ÜBERPRÜFUNG LÄUFT';
				else $decision=array('confirmed'=>'TOR BESTÄTIGT','overturned'=>'TOR ABERKANNT','penalty'=>'ELFMETER',
					'no_penalty'=>'KEIN ELFMETER','penalty_withdrawn'=>'ELFMETER ZURÜCKGENOMMEN',
					'red_confirmed'=>'ROTE KARTE BESTÄTIGT','red_withdrawn'=>'ROTE KARTE ZURÜCKGENOMMEN')[$flags['var_decision']??$outcome]??$decision;
			}
		} elseif ($kind === 'card') {
			$variant = $event === 'second_yellow_card' || preg_match('/gelb_rot|GelbRot/i', $type) ? 'second_yellow'
				: ($event === 'red_card' || preg_match('/^Karte_rot/', $type) ? 'red' : 'yellow');
			$key = $variant;
			$label = array('yellow' => 'GELBE KARTE', 'red' => 'ROTE KARTE', 'second_yellow' => 'GELB-ROTE KARTE')[$variant];
		} elseif ($isGoal) {
			$key = 'goal';
			$label = strpos($type, 'Eigentor') !== false || !empty($flags['own_goal'])
				|| ($flags['finish_type']??'')==='own_goal' || ($flags['goal_flavor']??'')==='own_goal' ? 'EIGENTOR' : 'TOR';
			if ($event === 'penalty' || preg_match('/Elfmeter/', $type)) $decision = 'ELFMETER VERWANDELT';
		} elseif (!empty($flags['penalty_shootout'])) {
			$key='shootout';$label='ELFMETERSCHIESSEN';$decision=$outcome==='goal'?'VERWANDELT':'NICHT VERWANDELT';
		} elseif ($kind === 'penalty' || $event === 'penalty') {
			$key = 'penalty';
			$label = 'ELFMETER';
			$decision = in_array($outcome, array('saved', 'caught'), true) || preg_match('/gehalten/i', $type) ? 'ELFMETER GEHALTEN'
				: (in_array($outcome, array('missed', 'wide', 'high', 'woodwork'), true) || preg_match('/kein_Tor|verschossen|daneben/', $type) ? 'ELFMETER VERGEBEN' : '');
		} elseif ($kind === 'injury' && !$isTreatment && ($event === 'injury' || preg_match('/^(?:Verletzung|Torwart_Verletzung|ymreport_injury)/', $type))) {
			$key = 'injury';
			$label = 'VERLETZUNG';
		}
		$isImportant = !empty($flags['big_chance']) || !empty($flags['is_big_chance'])
			|| in_array($outcome,array('post_on_target','post_off_target','woodwork','goal_line_clearance'),true)
			|| (int) ($row['mc_chance_quality'] ?? 0) >= 70
			|| preg_match('/Aluminium|Grosschance|Großchance|Glanzparade|starke_Parade/i', $type)
			|| $kind === 'tactic' || (int) ($row['mc_importance'] ?? 0) >= 70;
		$isSub = $kind === 'sub';
		return array(
			'level' => $key !== '' ? 'special' : ($isSub ? 'substitution' : ($isImportant ? 'important' : 'normal')),
			'event' => $key,
			'label' => $label,
			'decision' => $decision,
			'stage' => $stage,
			'highlight' => !$isSub && ($key !== '' || (bool) $isImportant),
			'is_goal' => $isGoal,
			'is_card' => $kind === 'card',
			'is_var' => $isVar,
			'is_goal_line' => $isGlt,
		);
	}
}
