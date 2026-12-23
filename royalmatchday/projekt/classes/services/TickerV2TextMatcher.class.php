<?php
/** V2 matching never preselects a category winner or discards low-ranked safe rows. */
final class TickerV2TextMatcher {
    public static function candidates(SimulationMatch $match,array $scene,$category,array $rows,array $allowedIds,array $names) {
        $context=self::context($match,$scene,$category);
        $allowed=array_fill_keys(array_map('intval',$allowedIds),true);
        $ids=array();$scores=array();$failures=array();
        foreach($rows as $row) {
            $id=(int)($row['id']??0);if(!isset($allowed[$id]))continue;
            $text=(string)($row['nachricht']??'');$failure=null;
            if($category==='Auswechslung' && preg_match('/(?:soliden?|starken?|schwachen?|guten?|schlechten?) (?:Leistung|Partie)/iu',$text)
                && !isset($scene['flags']['performance_rating']))$failure='unproven_performance';
            if(preg_match('/^(?:Formation_|Taktik_)/',$category) && preg_match('/ein einzelner Spieler/iu',$text)
                && !preg_match('/\{(?:ma[12]|sp[1-4])\}/',$text))$failure='ambiguous_tactical_actor';
            if ($category==='Wetter' && !self::weatherMatches($scene,$text)) $failure='weather_notice';
            if (str_starts_with($category,'ZweiterBall_') && !empty($scene['flags']['second_ball_recovery'])) {
                $source=$scene['flags']['race_resolution']['kind']??'';
                if (preg_match('/langer? (?:Ball|Pass)|erster? Zweikampf/iu',$text)
                    || ($source!=='blocked_shot' && preg_match('/nach einem Block|zurück an die Strafraumkante/iu',$text))
                    || preg_match('/erste Hereingabe/iu',$text)) $failure='second_ball_source';
            }
            if (in_array($category,['Ecke_Abschluss_Daneben','Ecke_kein_Tor'],true) && $scene['event_type']==='shot') {
                $outcome=$scene['event_subtype'];
                if ((preg_match('/vorbei|verfehlt/iu',$text) && $outcome!=='wide')
                    || (preg_match('/zu hoch|über das Tor/iu',$text) && $outcome!=='over')
                    || (preg_match('/Kopfball/iu',$text) && $scene['shot_type']!=='header')
                    || (preg_match('/pariert|hält den/iu',$text) && $outcome!=='saved')) $failure='corner_shot_outcome';
            }
            if ($category==='Elfmeterschiessen_Verschossen') {
                $saved=$scene['event_subtype']==='saved';
                if (($saved && preg_match('/verfehlt.*?das Tor|am Tor vorbei|übers Tor/iu',$text))
                    || (!$saved && preg_match('/pariert|hält den (?:Ball|Strafstoß|Elfmeter)|wehrt .*?ab/iu',$text))) {
                    $failure='shootout_outcome';
                }
            }
            $hard=self::decode($row['context_hard']??'');$soft=self::decode($row['context_soft']??'');
            // Persist V2 declarations inside the existing metadata JSON column.
            if(is_array($hard))unset($hard['_v2']);
            if($hard===null || $soft===null)$failure='invalid_metadata';
            $score=0;
            foreach($hard??array() as $field=>$expected) {
                if(!self::matches($expected,$context[$field]??null)){$failure='hard:'.$field;break;}
                if($field!=='scene_category')$score+=8;
            }
            if($failure){$failures[$failure]=($failures[$failure]??0)+1;
                $match->laboratoryCoverage?->text($id,'context:'.$failure);
                if(class_exists('LocalTickerUsageAudit',false))LocalTickerUsageAudit::matcherReason($row,$failure);continue;}
            foreach($soft as $field=>$expected)if(self::matches($expected,$context[$field]??null))$score+=3;
            $ids[]=$id;$scores[$id]=$score;
        }
        return array('ids'=>$ids,'scores'=>$scores,'failures'=>$failures);
    }
    public static function context(SimulationMatch $match,array $scene,$category) {
        $flags=$scene['flags'];$context=$flags;
        $minute=(int)$scene['minute'];
        $context['minute']=$minute;
        $context['minute_phase']=$minute<=15?'early':($minute<=45?'first_half':($minute<=74?'second_half':($minute<=90?'late':'stoppage')));
        $context['period']=$scene['period']??null;
        $home=$scene['acting_team_id']===(int)$match->homeTeam->id;
        $context['event_team']=$home?'home':'away';
        $context['attack_side']=str_starts_with($category,'Angriff_Abschluss_') || $category==='Angriff_Tor_Kombination'
            ? ($flags['combination_start_side']??$scene['side']) : $scene['side'];
        $context['zone']=$scene['zone'];
        $context['action_type']=$category;$context['scene_category']=$category;
        $context['assist_type']=$scene['pass_type'];
        $context['finish_type']=$scene['shot_type'];
        $context['shot_outcome']=$flags['shot_outcome']??(in_array($scene['event_type'],array('shot','goal'),true)?$scene['event_subtype']:null);
        $context['rebound_source']=$flags['rebound_origin']??$flags['rebound_source']??null;
        $context['weather']=$flags['weather_type']??$scene['weather'];
        $context['goal_line_result']=$flags['goal_line_decision']??null;
        $decision=$flags['var_decision']??null;
        $context['var_result']=$flags['var_result']??(in_array($decision,array('confirmed','confirmed_goal'),true)?'confirmed':(in_array($decision,array('overturned','no_penalty'),true)?'overturned':null));
        $flavor=$flags['goal_flavor']??null;$outcome=$context['shot_outcome'];
        $context['keeper_action']=$flags['keeper_action']??($scene['shot_type']==='nutmeg_goalkeeper'?'nutmegged':($flavor==='keeper_error'?'handling_error':($flavor==='keeper_positioning'?'positioning_error':($outcome==='saved'?'save':null))));
        $context['defender_action']=$flavor==='defensive_pass_error'?'failed_clearance':($outcome==='goal_line_clearance'?'line_clearance':($outcome==='blocked'?'block_attempt':null));
        $context['after_trick']=$flags['after_trick']??false;
        $sprint=$flags['sprint_context']??null;
        $context['sprint_context']=array('sprintduell_nach_konter'=>'counter','sprintduell_nach_steilpass'=>'through_ball','sprintduell_fluegel'=>'wing','sprintduell'=>'generic')[$sprint]??$sprint;
        if(($flags['race_resolution']['kind']??'')==='through_pass')$context['sprint_context']='through_ball';
        if ($category==='Sprintduell_nach_Konter' && !empty($flags['counterattack'])) $context['sprint_context']='counter';
        if ($category==='Sprintduell_Fluegel' && TickerV2ContentBinding::isWingRace(TickerV2ContentBinding::event($scene))) {
            $context['sprint_context']='wing';
        }
        $score=$scene['score'];$active=$score[$home?'home':'away'];$opponent=$score[$home?'away':'home'];
        $goal=$scene['event_type']==='goal' || ($scene['event_type']==='penalty' && $scene['event_subtype']==='goal');
        $before=max(0,$active-($goal?1:0));
        $context['score_effect']=!$goal?'none':($before===0 && $opponent===0?'opening_goal':($before<$opponent && $active===$opponent?'equalizer':($before===$opponent && $active>$opponent?'lead_goal':($before>$opponent?'extends_lead':'comeback_goal'))));
        $competition=CompetitionContextService::contextFromSimulationMatch($match);
        $context['competition_type']=$competition['competition_type']??null;$context['competition_phase']=$competition['phase']??null;
        return $context;
    }
    private static function weatherMatches(array $scene,string $text): bool {
        $notice=$scene['flags']['weather_notice']??null;
        $lead=match ($notice) {
            0=>'Wetter auf dem Platz: sonnig',
            1=>'Bewölkter Himmel heute',
            2=>'Es regnet',
            3=>'Schneefall!',
            4=>'Es beginnt stärker zu regnen',
            5=>'Der Regen lässt etwas nach',
            6=>'Starker Wind',
            7=>'Die Hitze setzt den Spielern zu',
            8=>'Es beginnt leicht zu regnen',
            default=>null,
        };
        if ($lead!==null && str_starts_with($text,$lead)) return true;
        $short=match ($notice) {
            2,8=>'Der Rasen ist nass.',
            3=>'Es ist kalt am Platz.',
            4=>'Der Regen wird stärker.',
            6=>'Kräftiger Wind zieht durch das Stadion.',
            7=>'Die Hitze ist inzwischen deutlich zu spüren.',
            default=>null,
        };
        return $short!==null && $text===$short;
    }

    private static function decode($json) {
        if(trim((string)$json)==='')return array();
        $value=json_decode((string)$json,true);return is_array($value)?$value:null;
    }
    private static function matches($expected,$actual) {
        if($actual===null)return false;
        if(is_array($expected)){foreach($expected as $v)if(self::matches($v,$actual))return true;return false;}
        if(is_bool($expected))return is_bool($actual) && $expected===$actual;
        if(is_numeric($expected) && is_numeric($actual))return (float)$expected===(float)$actual;
        return mb_strtolower(trim((string)$expected))===mb_strtolower(trim((string)$actual));
    }
}
