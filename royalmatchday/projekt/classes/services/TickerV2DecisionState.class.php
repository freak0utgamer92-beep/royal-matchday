<?php
/** Maps only decision states the existing engine has recorded. */
final class TickerV2DecisionState {
    public static function families(array $s) {
        $f=$s['flags'];$type=$s['event_type'];$outcome=$s['event_subtype'];
        if($type==='substitution_preparation' && $outcome==='planned') {
            $count=count($f['planned_substitutions']??array());
            $family=array(1=>'Auswechslung_Vorbereitung',2=>'Auswechslung_Vorbereitung_Doppelwechsel',3=>'Auswechslung_Vorbereitung_Dreifachwechsel')[$count]??null;
            return $family?array($family):array();
        }
        if($type==='match_boundary' && $outcome==='stoppage_time') {
            if(!isset($f['added_minutes']) || !is_numeric($f['added_minutes']) || (int)$f['added_minutes']<1)return array();
            $category=array('first_half'=>'Nachspielzeit_Erste_Halbzeit','second_half'=>'Nachspielzeit_Zweite_Halbzeit',
                'extra_first'=>'Nachspielzeit_Verlaengerung_Erste_Haelfte','extra_second'=>'Nachspielzeit_Verlaengerung_Zweite_Haelfte',
                'extended'=>'Nachspielzeit_Verlaengert')[$f['period']??'']??null;
            return $category?array($category):array();
        }
        if(($f['goal_line_decision']??'')==='goal')return array('Tor_Torlinientechnik');
        if(($f['goal_line_decision']??'')==='no_goal')return array('Torschuss_kein_Tor_Torlinientechnik');
        if($type==='goal_line_review' && $outcome==='goal')return array('Tor_Torlinientechnik');
        if($type==='goal_line_review' && $outcome==='no_goal')return array('Torschuss_kein_Tor_Torlinientechnik');
        if(($f['var_decision']??'')==='confirmed') {
            $families=array('Tor_VAR');
            if (($f['var_reason']??'')==='offside') {
                $families[]='Tor_VAR_kein_Abseits';
                if (!empty($s['roles']['assist']['id'])) $families[]='Tor_mit_vorlage_VAR_kein_Abseits';
            }
            return $families;
        }
        if(($f['var_decision']??'')==='overturned')return array('Torschuss_auf_Tor_VAR_kein_Tor');
        if($type==='penalty') {
            if($outcome==='awarded')return array('Elfmeter_Entscheidung');
            if (!empty($f['penalty_shootout'])) {
                return array($outcome==='goal'?'Elfmeterschiessen_Treffer':'Elfmeterschiessen_Verschossen');
            }
            $reviewed=!empty($f['penalty_review_confirmed']);
            if ($outcome==='goal') {
                $families=['Elfmeter_erfolg','Elfmeter_Tor'];
                if ($reviewed) {
                    $families[]='Elfmeter_erfolg_VAR';
                    if (($f['var_reason']??'')==='handball') $families[]='Elfmeter_erfolg_VAR_Hand';
                }
                return $families;
            }
            $specific=array('saved'=>'Elfmeter_TW_haelt','wide'=>'Elfmeter_daneben',
                'post_on_target'=>'Elfmeter_Aluminium','post_off_target'=>'Elfmeter_Aluminium')[$outcome]??null;
            $legacy=array('tw_haelt'=>'Elfmeter_TW_haelt','aluminium'=>'Elfmeter_Aluminium','wide'=>'Elfmeter_daneben')[$f['penalty_flavor']??'']??null;
            $families=array_filter(array($legacy??$specific,'Elfmeter_verschossen'));
            if ($reviewed) {
                $families[]='Elfmeter_VAR_kein_Tor';
                if (($f['var_reason']??'')==='handball') $families[]='Elfmeter_kein_Tor_VAR_Hand';
            }
            return array_values($families);
        }
        if($type==='var_review') {
            $subject=$f['decision_incident']['review_type']??$f['var_subject']??'';
            $prefix=($f['var_reason']??'')==='handball'?'VAR_Handspiel':'VAR_Foul';
            $decision=$f['var_decision']??$outcome;
            if($outcome==='checking' || ($f['var_stage']??'')==='review') {
                return $subject==='penalty'?array($prefix.($prefix==='VAR_Foul'?'_Pruefung_Elfmeter':'_Pruefung')):array();
            }
            if(in_array($decision,array('red_confirmed','red_upgraded'),true))return array('Karte_rot_VAR');
            if($decision==='disallowed' && ($f['var_reason']??'')==='offside')return array('Abseits_VAR_Tor_aberkannt');
            if($decision==='no_penalty')return array($prefix.'_Kein_Elfmeter');
            if($decision==='penalty_withdrawn')return array($prefix.'_Elfmeter_Zurueckgenommen');
            if($decision==='penalty')return array($prefix.'_Elfmeter_'.(array('none'=>'Keine_Karte','yellow'=>'Gelb','second_yellow'=>'GelbRot','red'=>'Rot')[$f['card_outcome']??$f['decision_incident']['final_adjudication']['card']??'none']??'Keine_Karte'));
        }
        return array();
    }
    public static function text(array $s) {
        $f=$s['flags'];$outcome=$s['event_subtype'];$team=$s['acting_team_name'];
        if(($f['goal_line_decision']??'')==='goal')return 'Torlinientechnik: Tor.';
        if(($f['goal_line_decision']??'')==='no_goal')return 'Torlinientechnik: Kein Tor.';
        if(($f['var_decision']??'')==='overturned')return 'VAR: Tor aberkannt.';
        if(($f['var_decision']??'')==='confirmed')return 'VAR: Tor bestätigt.';
        if($s['event_type']==='goal_line_review')return 'Torlinientechnik: Die Torlinie wird überprüft.';
        if($s['event_type']==='match_boundary') {
            $stages=array('pre_match'=>$team.' gegen '.$s['opponent_team_name'].'.', 'kickoff'=>'Anpfiff! Das Spiel beginnt.',
                'half_time'=>'Halbzeit.', 'second_half'=>'Die zweite Halbzeit beginnt.', 'full_time'=>'Schlusspfiff.');
            if($outcome==='stoppage_time')return 'Nachspielzeit: '.(int)$f['added_minutes'].((int)$f['added_minutes']===1?' Minute.':' Minuten.');
            return $stages[$outcome]??'';
        }
        if ($s['event_type']==='weather') {
            $weather=array('sunny'=>'sonnig','cloudy'=>'bewölkt','rain'=>'Regen','snow'=>'Schnee')[$f['weather_type']??'']??'';
            return $weather!==''?'Wetter am Platz: '.$weather.' bei '.(int)($f['weather_temperature']??0).' °C und '.(int)($f['weather_wind']??0).' km/h Wind.':'';
        }
        if($s['event_type']==='substitution_preparation') {
            $names=array();foreach($f['planned_substitutions']??array() as $i=>$sub) {
                $name=$s['roles']['sub_in_'.($i+1)]['name']??'';if($name!=='')$names[]=$name;
            }
            $last=array_pop($names);$list=($names?implode(', ',$names).' und ':'').$last;
            return $list.' machen sich an der Seitenlinie bereit. '.$team.' bereitet '.count($f['planned_substitutions']).' Wechsel vor.';
        }
        if($s['event_type']==='var_review') {
            if($outcome==='checking' || ($f['var_stage']??'')==='review')return 'VAR-Überprüfung läuft.';
            return array('confirmed'=>'VAR: Tor bestätigt.','disallowed'=>'VAR: Tor aberkannt.',
                'penalty'=>'VAR: Elfmeter gegeben.','no_penalty'=>'VAR: Kein Elfmeter.',
                'penalty_withdrawn'=>'VAR: Elfmeter zurückgenommen.', 'red_confirmed'=>'VAR: Rote Karte bestätigt.',
                'red_withdrawn'=>'VAR: Rote Karte zurückgenommen.')[$f['var_decision']??$outcome]??'';
        }
        return '';
    }
}
