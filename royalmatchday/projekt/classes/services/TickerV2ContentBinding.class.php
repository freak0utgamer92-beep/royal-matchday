<?php
/** Content compatibility and placeholder contracts only. No visibility, prose or gameplay decisions.
 * Existing category-specific role contracts are preserved here as library compatibility data.
 * Public V2 callers use their immutable SceneContext, never a mutable current-event lookup.
 */
final class TickerV2ContentBinding {
    public static function event(array $scene) {
        return array('event_type'=>$scene['event_type'],'outcome'=>$scene['event_subtype'],
            'team_id'=>$scene['acting_team_id'],'roles'=>$scene['roles'],'flags'=>$scene['flags']);
    }
    public static function throwInCategory(array $event): ?string {
        $facts=$event['flags']['throw_in_resolution']??[];
        $roles=$event['roles']??[];
        if (($event['flags']['assist_type']??'')!=='throw_in'
            || empty($facts['restart_event_id']) || empty($roles['thrower']['id']) || empty($roles['receiver']['id'])
            || (int)$roles['thrower']['id']===(int)$roles['receiver']['id']
            || (int)$roles['thrower']['team_id']!==(int)$roles['receiver']['team_id']) return null;
        $retained=$event['event_type']==='pass_completed' && $event['outcome']==='completed' && ($facts['retained']??null)===true;
        $lost=$event['event_type']==='pass_intercepted' && $event['outcome']==='intercepted' && ($facts['retained']??null)===false;
        if (!$retained && !$lost) return null;
        $opponent=$roles['opponent']??[];
        $hasOpponent=!empty($opponent['id']) && (int)$opponent['id']===(int)($facts['opponent_id']??0)
            && (int)$opponent['team_id']!==(int)$roles['thrower']['team_id'];
        if ($lost && (!$hasOpponent || (int)($roles['interceptor']['id']??0)!==(int)$opponent['id'])) return null;
        return match (true) {
            !empty($facts['contested']) && $hasOpponent=>$retained?'Einwurf_Zweikampf_gewonnen':'Einwurf_Zweikampf_verloren',
            $lost=>'Einwurf_Ballverlust',
            (int)($facts['distance_cells']??0)>=3=>'Einwurf_Lang',
            !empty($facts['quick'])=>'Einwurf_Schnell',
            default=>'Einwurf_Sicher',
        };
    }

    public static function cutbackCategory(array $event): ?string {
        $delivery=$event['flags']['delivery_resolution']??[];
        if (($delivery['type']??'')!=='cutback' || empty($delivery['from_byline'])) return null;
        return match ($event['event_type']) {
            'pass_completed'=>'Cutback_erreicht_Abnehmer',
            'pass_intercepted'=>'Cutback_abgefangen',
            'defensive_action'=>($event['outcome']??'')==='pass_deflected'?'Cutback_geblockt':null,
            'pass_out'=>!empty($event['flags']['receiver_narrowly_missed'])?'Cutback_verpasst':null,
            default=>null,
        };
    }

    public static function isWingRace(array $event): bool {
        $race=$event['flags']['race_resolution']??[];
        $start=$race['runner_start_cell']??$race['start_cell']??null;
        $target=$race['target_cell']??null;
        return $event['event_type']==='sprint_duel' && $start && $target
            && $start[1]===$target[1] && in_array($target[1],[0,4],true)
            && !empty($event['roles']['runner']['id']) && !empty($event['roles']['pursuer']['id']);
    }

    public static function isForwardTransition(array $event): bool {
        $flags=$event['flags']??[];
        return in_array($event['event_type'],['pass_completed','long_pass_completed'],true)
            && !empty($flags['transition_ball_win_event_id']) && ($flags['progress_cells']??0)>0
            && !empty($flags['counterattack']);
    }

    public static function allows(array $scene,$category) {
        // Failed/intercepted is not proof of an inaccurate or overhit pass.
        // This legacy family narrates missed targets, not just ball loss.
        if(strpos($category,'Pass_daneben')===0 && !in_array($scene['flags']['pass_failure_reason']??'',array('inaccurate','overhit'),true))return false;
        // Older rows often declare no hard context. Their category still makes a claim.
        $flags=$scene['flags'];
        if (in_array($scene['event_type'],['goal','shot'],true)) {
            $finish=$scene['shot_type']??$flags['finish_type']??'';
            $technique=preg_replace('/^(?:Tor(?:_mit_vorlage)?|Torschuss_daneben)_/','',$category);
            $required=[
                'Trick'=>['trick'],'NoLook'=>['no_look'],'Aussenriss'=>['outside_foot'],
                'Flatterball'=>['knuckleball'],'Hackentrick'=>['backheel'],'Seitfallzieher'=>['side_volley'],
                'Tunnel_TW'=>['nutmeg_goalkeeper'],'Koerperteil'=>['body_finish'],'Picke'=>['toe_poke'],
                'angeschnitten'=>['curled','curl'],'Cruyff_Rabona'=>['cruyff','rabona'],
                'Spezialabschluss'=>['bicycle','bicycle_kick','side_volley','backheel','knuckleball','body_finish','toe_poke','rabona','special_finish'],
            ];
            if (isset($required[$technique]) && !in_array($finish,$required[$technique],true)) return false;
            if ($technique==='nach_Trick' && empty($flags['after_trick'])) return false;
            if ($technique==='Kombinationsfussball' && ($flags['combination_passes']??0)<3) return false;
            if ($technique==='nach_Ballverlagerung' && empty($flags['zone_switch'])) return false;
            if ($technique==='Abpraller' && empty($flags['rebound_source']) && ($flags['goal_flavor']??'')!=='rebound') return false;
            if ($technique==='nach_Fehler_TW_Abwehr' && empty($flags['keeper_error']) && empty($flags['defensive_error'])) return false;
            if (str_starts_with($technique,'Distanz_') && ($scene['distance']??0)<22) return false;
            if ($category==='Torschuss_geblockt_Konter' && empty($flags['counterattack'])) return false;
        }
        if(strpos($category,'Nachspielzeit_')===0)return in_array($category,TickerV2DecisionState::families($scene),true);
        if(strpos($category,'Auswechslung_Vorbereitung')===0) {
            if(!in_array($category,TickerV2DecisionState::families($scene),true)
                && !in_array($category,TickerV2TextFamily::situations(self::event($scene)),true))return false;
            $planned=$scene['flags']['planned_substitutions']??array();$incoming=array();
            foreach($planned as $index=>$sub) {
                $in=$scene['roles']['sub_in_'.($index+1)]??array();$out=$scene['roles']['sub_out_'.($index+1)]??array();
                if(empty($in['name']) || empty($out['name']) || empty($in['id']) || empty($out['id'])
                    || (int)$in['id']!==(int)($sub['in']??0) || (int)$out['id']!==(int)($sub['out']??0)
                    || (int)$in['id']===(int)$out['id'] || (int)$in['team_id']!==(int)$scene['acting_team_id']
                    || (int)$out['team_id']!==(int)$scene['acting_team_id'] || isset($incoming[(int)$in['id']]))return false;
                $incoming[(int)$in['id']]=true;
            }
            // This library's single-change sp2 is a target position, not the outgoing player.
            return count($planned)!==1 || trim((string)($planned[0]['position']??''))!=='';
        }
        return self::allowsEvent(self::event($scene),$category);
    }
    /** Non-player placeholders have explicit event-specific types; never fake player roles. */
    public static function values(array $scene,$category) {
        if(strpos($category,'Nachspielzeit_')===0)
            return self::allows($scene,$category) && isset($scene['flags']['added_minutes'])
                ?array('{sp1}'=>(string)(int)$scene['flags']['added_minutes']):array();
        if($category==='Auswechslung_Vorbereitung_Verletzung' && self::allows($scene,$category))
            return ['{sp3}'=>(string)$scene['flags']['planned_substitutions'][0]['position']];
        if(in_array($category,['Auswechslung_Vorbereitung','Auswechslung_Vorbereitung_Taktisch'],true) && self::allows($scene,$category))
            return array('{sp2}'=>(string)$scene['flags']['planned_substitutions'][0]['position']);
        $values=array();
        if ($category==='Formation_Geaendert' && $scene['event_type']==='tactical_change') {
            $change=$scene['flags']['tactical_change']??array();
            $before=(string)($change['before']['formation_preset']??'');
            $after=(string)($change['after']['formation_preset']??'');
            if (class_exists('TacticalSystemService') && method_exists('TacticalSystemService','getPresetLabel')) {
                $before=TacticalSystemService::getPresetLabel($before);
                $after=TacticalSystemService::getPresetLabel($after);
            }
            if ($before!=='') $values['{sp1}']=$before;
            if ($after!=='') $values['{sp2}']=$after;
        }
        if (in_array($category,array('Formation_Position_Geaendert','Formation_Mehrere_Positionen_Geaendert'),true)
            && $scene['event_type']==='tactical_change') {
            $positions=$scene['flags']['tactical_change']['position_changes']??array();
            $labels=array('T'=>'Torwart','A'=>'Abwehr','M'=>'Mittelfeld','S'=>'Sturm');
            $positionName=function($code) use ($labels) {
                $code=(string)$code;
                if ($code==='') return '';
                if (class_exists('FormationDataService') && method_exists('FormationDataService','normalizeCoachSlotCode'))
                    $code=FormationDataService::normalizeCoachSlotCode($code);
                return $labels[substr($code,0,1)]??$code;
            };
            $slot=1;
            foreach ($positions as $position) {
                $name=(string)($position['player']??'');
                $from=$positionName($position['old']??'');
                $to=$positionName($position['new']??'');
                if ($category==='Formation_Position_Geaendert') {
                    if ($name!=='') $values['{sp1}']=$name;
                    if ($from!=='') $values['{sp2}']=$from;
                    if ($to!=='') $values['{sp3}']=$to;
                    break;
                }
                // {sp1}/{sp2} sind die Spieler, danach folgen je Spieler zwei Positionen.
                if ($name!=='') $values['{sp'.$slot.'}']=$name;
                if ($from!=='') $values['{sp'.($slot+2).'}']=$from;
                if ($to!=='') $values['{sp'.($slot+3).'}']=$to;
                $slot++;
                if ($slot>2) break;
            }
        }
        if ($category==='Formation_Position_Geaendert' && $scene['event_type']==='position_change') {
            $labels=['T'=>'Torwart','A'=>'Abwehr','M'=>'Mittelfeld','S'=>'Sturm'];
            foreach ([2=>'position_before',3=>'position_after'] as $slot=>$field) {
                $position=(string)($scene['flags'][$field]??'');
                if ($position!=='') $values['{sp'.$slot.'}']=$labels[$position]??$position;
            }
        }
        if ($category==='Elfmeter_Entscheidung' && $scene['event_type']==='foul' && !empty($scene['opponent_team_name'])) {
            $values['{ma1}']=$scene['opponent_team_name'];
            $values['{ma2}']=$scene['acting_team_name'];
        }
        $score=!empty($scene['flags']['penalty_shootout'])?($scene['flags']['shootout_score']??null):($scene['score']??null);
        if (is_array($score) && isset($score['home'],$score['away'])) {
            $values['{scoreline}']=(int)$score['home'].':'.(int)$score['away'];
            if (in_array($scene['event_type'],['goal','penalty','free_kick'],true) && $scene['event_subtype']==='goal') {
                $values['{score}']=$values['{scoreline}'];
            }
        }
        $finish=$scene['flags']['finish_type']??'';
        $finishes=array('header'=>'per Kopf','head'=>'per Kopf','volley'=>'volley','half_volley'=>'per Halbvolley','chip'=>'mit einem Lupfer','placed'=>'mit einem platzierten Abschluss',
            'power'=>'mit einem wuchtigen Schuss','distance'=>'mit einem Distanzschuss','penalty'=>'vom Elfmeterpunkt');
        if(isset($finishes[$finish]))$values['{finish_description}']=$finishes[$finish];
        // Existing zone/side placeholders are filled only from recorded facts.
        // Nine coarse zones do NOT prove a half-space, penalty box or distance.
        $zone=strtoupper(str_replace('-','',(string)($scene['zone']??'')));
        $zones=array('DL'=>'linker Defensivbereich','DM'=>'zentrale Defensive','DR'=>'rechter Defensivbereich',
            'ML'=>'linkes Mittelfeld','MM'=>'zentrales Mittelfeld','MR'=>'rechtes Mittelfeld',
            'AL'=>'linker Angriffsbereich','AM'=>'zentrales Angriffsdrittel','AR'=>'rechter Angriffsbereich');
        if(isset($zones[$zone]))$values['{zone}']=$zones[$zone];
        $fine=(string)($scene['engine_scene']['fine_zone']??'');
        if(in_array($fine,array('linker Flügel','rechter Flügel','linker Halbraum','rechter Halbraum',
            'defensives Zentrum','offensives Zentrum','Rückraum','Strafraum','Zentrum'),true))$values['{zone}']=$fine;
        $sides=array('left'=>'linke','right'=>'rechte','center'=>'zentrale');
        if(isset($sides[$scene['side']??'']))$values['{side}']=$sides[$scene['side']];
        return $values;
    }
    public static function names(array $scene,$category) {
        if(strpos($category,'Auswechslung_Vorbereitung')===0) {
            if(!self::allows($scene,$category))return array();
            $names=array();foreach($scene['flags']['planned_substitutions'] as $index=>$sub)$names[]=$scene['roles']['sub_in_'.($index+1)]['name'];
            if ($category==='Auswechslung_Vorbereitung_Verletzung') $names[]=$scene['roles']['sub_out_1']['name'];
            return $names;
        }
        return self::namesForEvent(self::event($scene),$category);
    }
	public static function namesForEvent(array $ctx, $category,$returnKeys=false) {
		if (!$returnKeys && (!$ctx || empty($ctx['roles']) || !self::contextMatchesCategory($ctx, $category))) {
			return array();
		}
		$r = $ctx['roles']??array();
		$category = (string) $category;
		$keys = array('actor', 'receiver', 'opponent', 'goalkeeper');
        if ($category==='Torwart bei Standard vorne') $keys=['advanced_keeper'];
        elseif ($category==='Dribbling_1gegen1_Foul') $keys=['fouled','offender'];
        elseif ($category==='Rot_nach_Tätlichkeit_extrem') $keys=['offender','fouled'];
        elseif (in_array($category,['Gegentor bei Torwartstandard vorne','Spätes Entscheidungstor','Torwarttor bei Standard vorne','Tor_FK_nach_Vorteil','Tor_Freistoss_Idee','Freistoss_Tor_Mauer_um','Tor_Elfmeter_nach_Vorteil','Tor_Elfmeter_VAR_Hand','Tor_nach_VAR_Elfmeter','Torschuss_daneben_Elfmeter_Anlauf'],true))
            $keys=[!empty($r['scorer']['id'])?'scorer':'shooter','goalkeeper','assist','defender'];
        elseif ($category==='Tor' || $category==='Tor_Volley' || $category==='Tor_Spielsituation') {
            $keys=[!empty($r['scorer']['id'])?'scorer':'shooter','goalkeeper','creator','defender'];
        } elseif ($category==='Sweeper_Keeper') {
            $keys=['goalkeeper','receiver'];
        } elseif ($category==='Sprintduell_Ball_erreicht' && !empty($r['winner']['id'])) {
            $keys=['winner','opponent'];
        } elseif ($category==='Formation_Position_Geaendert') {
            $keys=['actor'];
        } elseif ($category==='Vorteil_weitergespielt') {
            $keys=['fouled','offender','receiver'];
        } elseif (in_array($category,['Pressing_Rueckpass_erzwungen','Pressing_Langball_erzwungen'],true)) {
            $keys=['presser','passer','receiver'];
        } elseif ($category==='Pressing_ueberspielt') {
            $keys=['passer','presser','receiver'];
        } elseif ($category==='Flanke_Abgefangen') {
            $keys=['passer','receiver','interceptor','goalkeeper'];
        } elseif ($category==='Spielaufbau_Gegnerdruck') {
            $keys=['passer','presser','receiver'];
        } elseif ($category==='Seitenwechsel') {
            $keys=['passer','receiver'];
        } elseif ($category==='Box_Defending') {
            $keys=['defender','shooter'];
        } elseif ($category==='Line_Breaking_Pass') {
            $keys=['passer','receiver'];
        } elseif ($category==='Between_Lines_Reception') {
            $keys=['receiver','passer'];
        } elseif (in_array($category,['Overlap','Underlap'],true)) {
            $keys=['runner','actor'];
        } elseif ($category === 'Auswechslung') {
			$keys = array('sub_out', 'sub_in');
		} elseif (strpos($category, 'Spielphase_') === 0) {
			$keys = array('actor', 'receiver', 'opponent', 'goalkeeper');
		} elseif (strpos($category, 'Sprintduell_') === 0 || $category === 'Sprintduell') {
			$keys = isset($r['runner'],$r['pursuer'])?array('runner','pursuer','receiver','goalkeeper'):array('actor', 'opponent', 'receiver', 'goalkeeper');
		} elseif(in_array($category,array('Flanke_Gefangen','Flanke_Herausgefaustet','Flanke_Geklaert'),true)) {
			$keys=array('passer','receiver','defender','goalkeeper');
		} elseif (strpos($category, 'Torwart_Verletzung') === 0
				|| strpos($category, 'Torwart_Zusammenprall_') === 0
				|| strpos($category, 'Torwart_Kollision_') === 0
				|| strpos($category, 'Torwart_ohne_Kontakt_') === 0) {
			$keys = array('goalkeeper', 'opponent', 'actor', 'receiver');
		} elseif ($category === 'Behandlungspause' || strpos($category, 'Behandlung_') === 0) {
			if (strpos($category, 'Behandlung_Torwart') === 0) {
				$keys = array('goalkeeper', 'opponent', 'actor', 'receiver');
			} else {
				$keys = array('actor', 'opponent', 'receiver', 'goalkeeper');
			}
		} elseif (strpos($category, 'Spielaufbau_') === 0 || strpos($category, 'Ballbesitz_') === 0
				|| $category === 'Angriff_Abgebrochen' || $category === 'Konter_Abgebrochen') {
			$keys = array('actor', 'receiver', 'opponent', 'goalkeeper');
		} elseif ($category === 'Dribbling_1gegen1_verloren' || ($category === 'Dribbling' && ($ctx['event_type']??'')==='duel_ball_won')) {
			$keys = array('loser', 'winner', 'receiver', 'goalkeeper');
		} elseif ($category === 'Dribbling' || strpos($category, 'Dribbling_1gegen1_') === 0) {
			$keys = array('actor', 'opponent', 'receiver', 'goalkeeper');
		} elseif (strpos($category, 'Pressing_') === 0 || strpos($category, 'Defensive_') === 0) {
			$keys = array('actor', 'opponent', 'receiver', 'goalkeeper');
		} elseif ($category === 'ZweiterBall_verloren') {
			$keys = array('loser', 'winner', 'receiver', 'opponent');
		} elseif (strpos($category, 'ZweiterBall_') === 0) {
			$keys = array('winner', 'loser', 'receiver', 'opponent');
		} elseif ($category === 'Torwart_1gegen1_gehalten') {
			$keys = array('shooter', 'goalkeeper', 'defender', 'creator');
		} elseif ($category === 'Torwart_1gegen1_vorher_geklart') {
			$keys = array('receiver', 'goalkeeper', 'passer', 'opponent');
		} elseif ($category === 'Ecke_Tor' || $category === 'Tor_mit_vorlage_Ecke') {
			$keys = array('scorer', 'assist', 'goalkeeper', 'defender');
		} elseif ($category === 'Tor_Eigentor') {
			// The event's scorer is deliberately the defender who put the ball
			// into his own net. Do not fall through to the generic goal mapping
			// below, which uses the original attacking shooter instead.
			$keys = array('scorer', 'shooter', 'goalkeeper', 'defender');
		} elseif ($category === 'Tor_Fehlpass_Abwehr') {
			$keys = array('scorer', 'defender', 'goalkeeper', 'creator');
		} elseif ($category === 'Tor_TW_Fehler' || $category === 'Tor_TW_Stellungsfehler') {
			$keys = array('scorer', 'goalkeeper', 'creator', 'defender');
		} elseif ($category === 'Duell_vor_Abschluss_gewonnen') {
			$keys = array('winner', 'loser', 'receiver', 'opponent');
		} elseif ($category === 'Duell_vor_Abschluss_verloren') {
			$keys = array('loser', 'winner', 'receiver', 'opponent');
		} elseif (strpos($category, 'VAR_Handspiel_') === 0 || strpos($category, 'VAR_Foul_') === 0) {
			$keys = array('offender', 'fouled', 'actor', 'opponent');
		} elseif ($category === 'VAR_Elfmeter_zurueckgenommen') {
			$keys = array('fouled', 'offender', 'actor', 'opponent');
		} elseif (strpos($category, 'Abseits') === 0) {
			$keys = array('receiver', 'passer', 'defender', 'goalkeeper');
		} elseif ($category === 'Foul_ohne_Karte') {
			$keys = array(isset($r['offender']['id']) ? 'offender' : 'actor', 'fouled', 'opponent', 'defender');
		} elseif (strpos($category, 'Karte_') === 0) {
			// Card recipient and victim are different semantic roles. A receiver
			// from an earlier pass must never become the player who was fouled.
			$keys = array(isset($r['offender']['id']) ? 'offender' : 'actor',
				isset($r['fouled']['id']) ? 'fouled' : 'opponent', 'defender', 'goalkeeper');
		} elseif (strpos($category, 'Elfmeter_') === 0) {
			$keys = array('shooter', 'goalkeeper', 'creator', 'defender');
		} elseif (strpos($category, 'Angriff_Pass_Abgefangen') === 0) {
			$keys = array('passer', 'receiver', 'interceptor', 'opponent');
		} elseif (strpos($category, 'Torwart_Auslaufen') === 0
				|| strpos($category, 'Torwart_Ball_abgelaufen') === 0
				|| strpos($category, 'Torwart_Klaerung') === 0) {
			$keys=array('passer','receiver','goalkeeper','defender');
		} elseif ($category==='Run_In_Behind') {
            $keys=array('runner','passer','pursuer');
        } elseif ($category==='Pre_Assist') {
            $keys=array('originator','creator','shooter');
        } elseif ($category==='Attacking_Transition') {
            $keys=array('passer','receiver','opponent');
		} elseif ($category==='Cutback_abgefangen') {
            $keys=array('passer','interceptor','receiver');
        } elseif ($category==='Cutback_geblockt') {
            $keys=array('passer','defender','receiver');
        } elseif (str_starts_with($category,'Cutback_') || $category==='Keeper_Spieleroeffnung') {
            $keys=array('passer','receiver','opponent');
        } elseif ($category==='Box_Entry') {
            $keys=array(isset($r['receiver'])?'receiver':'actor','passer','opponent');
        } elseif (str_starts_with($category,'Elfmeterschiessen_')) {
            $keys=array('shooter','goalkeeper');
		} elseif (strpos($category, 'Einwurf_') === 0) {
			$keys = array('thrower', 'receiver', 'opponent', 'support');
		} elseif (strpos($category, 'Angriff_Abschluss_Geblockt') === 0) {
			$keys = array('originator', 'creator', 'shooter', 'defender');
		} elseif (strpos($category, 'Angriff_Tor_Kombination') === 0 || strpos($category, 'Angriff_Abschluss_') === 0) {
			$keys = array('originator', 'creator', 'shooter', 'goalkeeper');
		} elseif (strpos($category, 'Angriff_Ballgewinn') === 0) {
			$keys = array('winner', 'loser', 'receiver', 'opponent');
		} elseif ($category === 'Zweikampf' || $category === 'Zweikampf_gewonnen') {
			$keys = array('winner', 'loser', 'receiver', 'opponent');
		} elseif ($category === 'Zweikampf_verloren') {
			$keys = array('loser', 'winner', 'receiver', 'opponent');
		} elseif (strpos($category, 'Tor_mit_vorlage') === 0) {
            $keys = array(!empty($r['scorer']['id'])?'scorer':'shooter', 'assist', 'goalkeeper', 'defender');
		} elseif (strpos($category, 'Tor_Einwurf') === 0
				|| strpos($category, 'Tor_nach_Einwurf') === 0) {
			$keys = array('scorer', 'assist', 'goalkeeper', 'defender');
		} elseif (strpos($category, 'Tor nach Vorlage Freisto') === 0
				|| strpos($category, 'Torwarttor bei Standard') === 0) {
			$keys = array('scorer', 'assist', 'goalkeeper', 'defender');
		} elseif (self::isCornerFollowupCategory($category)) {
			if ($category === 'Parade_zur_Ecke') {
				$keys = array('goalkeeper', 'shooter', 'defender', 'receiver');
			} elseif ($category === 'Schussblock_zur_Ecke') {
				$keys = array('defender', 'shooter', 'passer', 'goalkeeper');
			} elseif ($category === 'Flankenblock_zur_Ecke') {
				$keys = array('passer', 'defender', 'receiver', 'goalkeeper');
			} elseif ($category === 'Sprintduell_Notklaerung_Ecke') {
				$keys = array('actor', 'defender', 'passer', 'goalkeeper');
			} elseif ($category === 'Freistoss_Mauer_Ecke') {
				$keys = array('shooter', 'defender', 'goalkeeper', 'receiver');
			} else {
				$keys = array('actor', 'defender', 'goalkeeper', 'receiver');
			}
		} elseif ($category === 'Ecke_Abschluss_Daneben' || $category==='Ecke_kein_Tor') {
            $keys = ($ctx['event_type']??'')==='shot'?array('assist','shooter','goalkeeper','defender')
                :array('passer','receiver','goalkeeper','defender');
        } elseif ($category==='Tor_Abpraller' && !empty($ctx['flags']['direct_rebound_finish'])) {
            $keys=array('shooter','creator','goalkeeper','defender');
		} elseif (strpos($category, 'Freistoss_Hereingabe_') === 0
				|| strpos($category, 'Ecke_') === 0
				|| strpos($category, 'Flanke_') === 0) {
			$keys = array('passer', 'receiver', 'defender', 'goalkeeper');
		} elseif (strpos($category, 'Freistoss') === 0 || strpos($category, 'Freisto') === 0) {
			// Direct and missed free-kick texts use sp1=shooter and sp2=keeper.
			// The assist belongs only to explicit "Tor mit Vorlage" categories.
			$keys = array('shooter', 'goalkeeper', 'assist', 'defender');
		} elseif (strpos($category, 'Torschuss_kein_Tor_Block') === 0
				|| strpos($category, 'Torschuss_geblockt') === 0) {
			$keys = array('shooter', 'defender', 'creator', 'goalkeeper');
		} elseif (strpos($category, 'Tor') === 0 || strpos($category, 'Torschuss_') === 0) {
			$keys = array('shooter', 'goalkeeper', 'creator', 'defender');
		}
		if($returnKeys)return $keys;
		$out = array();
		foreach ($keys as $key) {
			$out[] = isset($r[$key]['name']) ? (string) $r[$key]['name'] : '';
		}
		return array_slice(array_pad($out, 4, ''), 0, 4);
	}

	public static function allowsEvent(array $ctx, $category) {
		if (!$ctx || !self::contextMatchesCategory($ctx, $category)) {
			return false;
		}
        if ($category==='Wetter') return true;
        if (($ctx['event_type']??'')==='match_phase' && str_starts_with($category,'Spielphase_')) {
            return !empty($ctx['flags']['phase_evidence']);
        }
        if (empty($ctx['roles'])) return false;
		$r = $ctx['roles'];
		$teamId = (int) ($ctx['team_id'] ?? 0);
		$category = (string) $category;

		if (strpos($category, 'Angriff_Ballgewinn') === 0) {
			return self::rolesAreDistinct($r, array('winner', 'loser'))
				&& self::roleHasTeam($r, 'winner', $teamId)
				&& self::roleHasOpponentTeam($r, 'loser', $teamId);
		}
		if (strpos($category, 'Angriff_Pass_Abgefangen') === 0) {
			return self::rolesAreDistinct($r, array('passer', 'receiver', 'interceptor'))
				&& self::roleHasTeam($r, 'passer', $teamId)
				&& self::roleHasTeam($r, 'receiver', $teamId)
				&& self::roleHasOpponentTeam($r, 'interceptor', $teamId);
		}
		if (strpos($category, 'Torwart_Auslaufen') === 0
				|| strpos($category, 'Torwart_Ball_abgelaufen') === 0
				|| strpos($category, 'Torwart_Klaerung') === 0) {
			return self::rolesAreDistinct($r, array('passer', 'receiver', 'goalkeeper'))
				&& self::roleHasOpponentTeam($r, 'passer', $teamId)
				&& self::roleHasOpponentTeam($r, 'receiver', $teamId)
				&& self::roleHasTeam($r, 'goalkeeper', $teamId);
		}
		if (strpos($category, 'Angriff_Abschluss_Geblockt') === 0) {
			return self::rolesAreDistinct($r, array('originator', 'creator', 'shooter', 'defender'))
				&& self::roleHasTeam($r, 'originator', $teamId)
				&& self::roleHasTeam($r, 'creator', $teamId)
				&& self::roleHasTeam($r, 'shooter', $teamId)
				&& self::roleHasOpponentTeam($r, 'defender', $teamId);
		}
		if (strpos($category, 'Angriff_Tor_Kombination') === 0
				|| strpos($category, 'Angriff_Abschluss_') === 0) {
			return self::rolesAreDistinct($r, array('originator', 'creator', 'shooter', 'goalkeeper'))
				&& self::roleHasTeam($r, 'originator', $teamId)
				&& self::roleHasTeam($r, 'creator', $teamId)
				&& self::roleHasTeam($r, 'shooter', $teamId)
				&& self::roleHasOpponentTeam($r, 'goalkeeper', $teamId);
		}
		if (strpos($category, 'Torschuss_kein_Tor_Block') === 0
				|| strpos($category, 'Torschuss_geblockt') === 0) {
			return self::rolesAreDistinct($r, array('shooter', 'defender'))
				&& self::roleHasTeam($r, 'shooter', $teamId)
				&& self::roleHasOpponentTeam($r, 'defender', $teamId);
		}
		return true;
	}

	public static function isCornerFollowupCategory($category) {
		return in_array((string) $category, array(
			'Parade_zur_Ecke',
			'Schussblock_zur_Ecke',
			'Flankenblock_zur_Ecke',
			'Sprintduell_Notklaerung_Ecke',
			'Freistoss_Mauer_Ecke',
			'Abfaelschung_zur_Ecke',
		), true);
	}

	public static function contextMatchesCategory(array $context, $category) {
		$type = (string) ($context['event_type'] ?? '');
		$category = (string) $category;
		if (in_array($category,TickerV2TextFamily::situations($context),true)) return true;
        if ($category === 'Auswechslung') return $type === 'substitution';
		$flags = isset($context['flags']) && is_array($context['flags']) ? $context['flags'] : array();
		$origin = (string) ($flags['origin_event_type'] ?? '');
		$goalFlavor = (string) ($flags['goal_flavor'] ?? '');
		$shotOutcome = (string) ($flags['shot_outcome'] ?? ($type==='shot'?($context['outcome']??''):''));
        if (str_starts_with($category,'Elfmeterschiessen_')) {
            return $type==='penalty' && in_array($category,TickerV2DecisionState::families([
                'flags'=>$flags,'event_type'=>$type,'event_subtype'=>$context['outcome']??'',
            ]),true);
        }
        if ($type==='goal' && str_starts_with($category,'Tor_mit_vorlage')) {
            $scorer=$context['roles']['scorer']??$context['roles']['shooter']??[];
            $assist=$context['roles']['assist']??[];
            if (empty($scorer['id']) || empty($assist['id']) || (int)$scorer['id']===(int)$assist['id']
                || (int)($assist['team_id']??0)!==(int)$context['team_id']
                || (int)($scorer['team_id']??0)!==(int)$context['team_id']) return false;
        }
        if ($category==='Elfmeter_Entscheidung') return
            ($type==='penalty' && ($context['outcome']??'')==='awarded')
            || ($type==='foul' && (($context['outcome']??'')==='penalty' || ($flags['decision_incident']['restart']??'')==='penalty')
                && empty($flags['decision_incident']['reviews']));
        if (in_array($category,array('Formation_Geaendert','Formation_Position_Geaendert','Formation_Mehrere_Positionen_Geaendert'),true)
            && $type==='tactical_change') {
            $change=$flags['tactical_change']??array();
            $positions=$change['position_changes']??array();
            if ($category==='Formation_Geaendert') {
                return empty($positions) && in_array('formation_preset',$change['changed_fields']??array(),true)
                    && ($change['before']['formation_preset']??null)!==($change['after']['formation_preset']??null);
            }
            if ($category==='Formation_Mehrere_Positionen_Geaendert') return count($positions)>=2;
            return count($positions)===1 && !empty($positions[0]['old']) && !empty($positions[0]['new']);
        }
        if ($category==='Formation_Position_Geaendert' && $type==='position_change')
            return !empty($flags['position_before']) && !empty($flags['position_after'])
                && $flags['position_before']!==$flags['position_after'] && !empty($context['roles']['actor']['id']);
        if ($category==='Sweeper_Keeper') return $type==='goalkeeper_sweep' && !empty($flags['through_ball'])
            && ($context['outcome']??'')!=='punched' && self::rolesAreDistinct($context['roles']??[],['goalkeeper','receiver']);
        if ($category==='Torwart_Auslaufen' && ($context['outcome']??'')==='punched') return false;
        if ($category==='Behandlung_Feldspieler') return $type==='treatment'
            && (($flags['medical_facts']['goalkeeper_injured']??null)===false || ($flags['medical_actor']??'')==='outfield')
            && !empty($context['roles']['actor']['id']);
        if ($category==='Tor_Volley') return $type==='goal' && ($flags['finish_type']??'')==='volley';
        if ($category==='Torschuss_daneben_ueber_Tor') return $type==='shot' && $shotOutcome==='over';
        if ($category==='Torschuss_geblockt') return $type==='shot' && $shotOutcome==='blocked';
        if ($category==='Tor_mit_vorlage_Kopfball' && !in_array($flags['finish_type']??'',['head','header'],true)) return false;
        if ($category==='Foul_ohne_Karte' && $type==='foul' && empty($context['roles']['fouled']['id'])) return false;
        if ($category==='Box_Defending') {
            return $type==='shot' && $shotOutcome==='blocked' && !empty($flags['inside_box']) && !empty($context['team_id'])
                && self::roleHasTeam($context['roles'],'shooter',$context['team_id'])
                && self::roleHasOpponentTeam($context['roles'],'defender',$context['team_id']);
        }
        if ($category==='Seitenwechsel') {
            return isset($flags['pass_path']['source_cell'][1],$flags['pass_path']['target_cell'][1])
                && self::contextMatchesCategory($context,'Spielaufbau_Seitenverlagerung');
        }
        if ($category==='Spielaufbau_Gegnerdruck') {
            $roles=$context['roles']??[];
            return in_array($type,['pass_completed','long_pass_completed'],true)
                && self::rolesAreDistinct($roles,['passer','presser','receiver'])
                && self::roleHasTeam($roles,'passer',$context['team_id'])
                && self::roleHasTeam($roles,'receiver',$context['team_id'])
                && self::roleHasOpponentTeam($roles,'presser',$context['team_id']);
        }
        if ($category==='Flanke_Abgefangen') {
            $roles=$context['roles']??[];
            return $type==='pass_intercepted' && empty($flags['interceptor_is_goalkeeper'])
                && self::isCrossAssistType($flags['assist_type']??'') && ($flags['assist_type']??'')!=='cutback'
                && self::rolesAreDistinct($roles,['passer','receiver','interceptor'])
                && self::roleHasTeam($roles,'passer',$context['team_id'])
                && self::roleHasTeam($roles,'receiver',$context['team_id'])
                && self::roleHasOpponentTeam($roles,'interceptor',$context['team_id']);
        }
        if ($category==='Behandlung_Torwart' && $type==='treatment' && isset($flags['medical_facts']['goalkeeper_injured']))
            return $flags['medical_facts']['goalkeeper_injured']===true;
        if ($category==='Progressive_Carry') {
            return !empty($context['roles']['actor']['id']) && (
                ($type==='ball_carry' && ($context['outcome']??'')==='advanced' && ($flags['progress_cells']??0)>0)
                || ($type==='dribble_completed' && !empty($flags['progresses_attack'])));
        }
        if (in_array($category,['Line_Breaking_Pass','Between_Lines_Reception','Overlap','Underlap'],true)) {
            if (!in_array($type,['pass_completed','long_pass_completed'],true)) return false;
            $roles=$context['roles']??[];
            $keys=in_array($category,['Overlap','Underlap'],true)?['runner','actor']:['passer','receiver'];
            foreach ($keys as $role) if (!self::roleHasTeam($roles,$role,$context['team_id'])) return false;
            if (!self::rolesAreDistinct($roles,$keys)) return false;
            foreach ($flags['blueprint_events']??[] as $action)
                if (strcasecmp($action['type']??'',$category)===0) return true;
            return false;
        }
        if ($category==='Spielaufbau_Rueckpass' && isset($flags['resolved_backpass'])) return $flags['resolved_backpass']===true;
        if ($category==='Spielaufbau_Seitenverlagerung' && isset($flags['pass_path']['source_cell'][1],$flags['pass_path']['target_cell'][1])) {
            $from=$flags['pass_path']['source_cell'][1]; $to=$flags['pass_path']['target_cell'][1];
            return in_array($type,['pass_completed','long_pass_completed'],true) && min($from,$to)<=1 && max($from,$to)>=3;
        }
        if ($category==='Wetter') return $type==='weather' && isset($flags['weather_notice'],$flags['weather_type'],$flags['weather_temperature'],$flags['weather_wind']);
        if (str_starts_with($category,'ZweiterBall_') && !empty($flags['second_ball_recovery'])) {
            return in_array($type,['sprint_duel','second_ball'],true)
                && self::rolesAreDistinct($context['roles']??[],['winner','loser'])
                && ($category!=='ZweiterBall_Offensiv' || !empty($flags['second_ball_attack_continues']));
        }
        if (in_array($category,['Ecke_Abschluss_Daneben','Ecke_kein_Tor'],true) && $type==='shot') {
            return ($flags['delivery_event_type']??'')==='corner' && !empty($context['roles']['assist']['id'])
                && in_array($shotOutcome,$category==='Ecke_Abschluss_Daneben'?['wide','over']:['wide','over','saved','blocked'],true);
        }
        if ($category==='Behandlung_weiterspielen') return $type==='treatment' && ($context['outcome']??'')==='return_authorised'
            && !empty($flags['medical_return']['referee_permission']);
        if ($category==='Formation_Ballbesitzstruktur') return $type==='tactical_observation'
            && ($flags['scene_category']??'')===$category && !empty($flags['evidence']['passes']);
        if ($category==='Sprintduell_Fluegel') return self::isWingRace($context);
        if ($category==='Run_In_Behind') return $type==='sprint_duel' && !empty($flags['depth_run_behind_line'])
            && self::rolesAreDistinct($context['roles']??[],['runner','passer','pursuer']);
        if ($category==='Attacking_Transition') return self::isForwardTransition($context);
        if ($category==='Pre_Assist') return $type==='goal' && self::rolesAreDistinct($context['roles']??[],['originator','creator','shooter']);
        if ($category==='Verletzung_Auswechslung_noetig') return $type==='injury' && !empty($flags['substitution_required']);
        if ($category==='Keeper_Spieleroeffnung') {
            return in_array($type,['pass_completed','long_pass_completed'],true) && !empty($flags['keeper_distribution']);
        }
        if ($category==='Box_Entry') {
            return in_array($type,['pass_completed','long_pass_completed','ball_carry'],true) && !empty($flags['box_entry']);
        }
        if (str_starts_with($category,'Cutback_')) {
            return self::cutbackCategory($context)===$category;
        }
        if($category==='Sprintduell_Ball_erreicht')return $type==='sprint_duel' && ($context['outcome']??'')==='sprintduell_ball_erreicht' && !empty($flags['race_resolution']);
        if(!empty($flags['direct_free_kick']) && in_array($type,array('goal','shot'),true)) {
            $directFamilies=array('Freistoss_Tor_per_Direkt'=>'goal','Freistoss_Tor'=>'goal','Freistoss_daneben_TW_haelt'=>'saved',
                'Freistoss_daneben_neben_Tor'=>'wide','Freistoss_daneben_ueber_Tor'=>'over',
                'Freistoss_daneben_Mauer'=>'blocked');
            if(isset($directFamilies[$category]))return ($type==='goal'?'goal':$shotOutcome)===$directFamilies[$category];
            if ($category==='Freistoss_daneben_Aluminium') return $type==='shot' && in_array($shotOutcome,['post_on_target','post_off_target'],true);
            if($category==='Freistoss_daneben')return $type==='shot' && in_array($shotOutcome,array('wide','over'),true);
        }
        if($category==='Sprintduell_nach_Steilpass')return $type==='sprint_duel' && ($flags['race_resolution']['kind']??'')==='through_pass';
        if (in_array($category,['Sprintduell_Angreifer_gewonnen','Sprintduell_Verteidiger_gewonnen'],true)) {
            return $type==='sprint_duel' && ($flags['race_resolution']['kind']??'')==='through_pass'
                && ($flags['race_resolution']['runner_retained']??null)===($category==='Sprintduell_Angreifer_gewonnen')
                && !empty($context['roles']['runner']['id']) && !empty($context['roles']['pursuer']['id']);
        }
        if($category==='Sprintduell_nach_Konter')return $type==='sprint_duel' && !empty($flags['counterattack']);
        if ($category==='Sprintduell') return $type==='sprint_duel' && !empty($flags['race_resolution'])
            && !empty($context['roles']['runner']['id']) && !empty($context['roles']['pursuer']['id']);
        if ($category==='Zweikampf') return $type==='duel_ball_won'
            && !empty($context['roles']['winner']['id']) && !empty($context['roles']['loser']['id']);
        if ($category==='Dribbling') return ($type==='dribble_completed' && ($flags['dribble_resolution']['succeeded']??null)===true)
            || ($type==='duel_ball_won' && ($flags['dribble_resolution']['succeeded']??null)===false);
        if($category==='Dribbling_1gegen1_gewonnen')return $type==='dribble_completed' && ($context['outcome']??'')==='won';
        if($category==='Dribbling_1gegen1_verloren')return $type==='duel_ball_won' && !empty($flags['dribble_resolution']) && empty($flags['dribble_resolution']['succeeded']);
		if (self::isCornerFollowupCategory($category)) {
			return (string) ($flags['scene_category'] ?? '') === $category
				&& (string) ($flags['restart_type'] ?? '') === 'corner'
				&& (string) ($flags['exit_line'] ?? '') === 'goal_line'
				&& (string) ($flags['last_touch_team'] ?? '') === 'defending';
		}
		if ($category === 'Behandlungspause' || strpos($category, 'Behandlung_') === 0) {
			if ((string) ($flags['scene_category'] ?? '') !== '') {
				return $type === StandardMatchEventType::TREATMENT
					&& (string) ($flags['scene_category'] ?? '') === $category;
			}
			return $type === StandardMatchEventType::TREATMENT;
		}
		if (strpos($category, 'Torwart_Verletzung') === 0) {
			return $type === StandardMatchEventType::INJURY
				&& (string) ($flags['scene_category'] ?? '') === $category;
		}
		if ($category === 'Tor_1gegen1') {
			return $type === StandardMatchEventType::GOAL && !empty($flags['one_vs_one']);
		}
		if ($category === 'Torschuss_1gegen1_daneben') {
			return $type === StandardMatchEventType::SHOT && !empty($flags['one_vs_one'])
				&& in_array($shotOutcome, array('wide', 'over'), true);
		}
		if ($category === 'Torwart_1gegen1_gehalten') {
			return $type === StandardMatchEventType::SHOT && !empty($flags['one_vs_one'])
				&& $shotOutcome === 'saved';
		}
		if ($category === 'Torwart_1gegen1_vorher_geklart') {
			return $type === StandardMatchEventType::GOALKEEPER_SWEEP
				&& !empty($flags['through_ball']);
		}
		if ($type!=='match_phase' && (string) ($flags['scene_category'] ?? '') === $category) {
			return in_array($type, array(
				StandardMatchEventType::BUILD_UP,
				StandardMatchEventType::POSSESSION,
				StandardMatchEventType::PRESSING,
				StandardMatchEventType::DEFENSIVE_ACTION,
				StandardMatchEventType::ATTACK_ABORTED,
				StandardMatchEventType::ONE_VS_ONE,
				StandardMatchEventType::SPRINT_DUEL,
				StandardMatchEventType::SECOND_BALL,
				StandardMatchEventType::FOUL,
				StandardMatchEventType::TREATMENT,
				StandardMatchEventType::INJURY,
				StandardMatchEventType::TACTICAL_OBSERVATION,
			), true);
		}
		if (strpos($category, 'Spielphase_') === 0) {
			$expectedPhase = array(
				'Spielphase_ruhig' => 'quiet',
				'Spielphase_abtasten' => 'probing',
				'Spielphase_dominanz' => 'dominance',
				'Spielphase_druck' => 'pressure',
				'Spielphase_hektisch' => 'hectic',
				'Spielphase_schlussdruck' => 'late_pressure',
				'Spielphase_verwaltung' => 'management',
				'Spielphase_wild' => 'wild',
			);
			if ($type !== StandardMatchEventType::MATCH_PHASE || !isset($expectedPhase[$category])) {
				return false;
			}
			$flowPhase = (string) ($flags['flow_phase'] ?? $flags['match_phase_type'] ?? '');
            if ($flowPhase==='managing') $flowPhase='management';
			return $flowPhase === $expectedPhase[$category]
				|| (string) ($flags['scene_category'] ?? '') === $category;
		}
		if ($category === 'Abseits_VAR_Tor_aberkannt') {
			return $type === StandardMatchEventType::SHOT
				&& $shotOutcome === 'var_disallowed_goal'
				&& (string) ($flags['var_reason'] ?? '') === 'offside';
		}
		if (strpos($category, 'Abseits') === 0) {
			$expected = array(
				'Abseits_Steilpass' => 'through_ball',
				'Abseits_Flanke' => 'cross',
				'Abseits_Freistoss' => 'free_kick',
				'Abseits_nach_Ecke' => 'after_corner',
				'Abseits_Kombination' => 'combination',
				'Abseits_Konter' => 'counter',
				'Abseits_Behinderung' => 'interfering',
				'Abseits_Abpraller' => 'rebound',
				'Abseits_Zweiter_Ball' => 'second_ball',
				'Abseits_Tor_nicht_gegeben' => 'goal_disallowed',
			);
			if ($type !== StandardMatchEventType::OFFSIDE) {
				return false;
			}
			return $category === 'Abseits'
				|| (isset($expected[$category])
					&& (string) ($flags['offside_context'] ?? '') === $expected[$category]);
		}
		if ($category === 'Foul_ohne_Karte') {
			return $type === StandardMatchEventType::FOUL
				&& (string) ($flags['discipline_outcome'] ?? $flags['card'] ?? $flags['decision_incident']['initial_card_decision'] ?? 'foul') === 'foul';
		}
		if ($category === 'VAR_Elfmeter_zurueckgenommen') {
			return $type === StandardMatchEventType::VAR_REVIEW
				&& in_array((string) ($flags['var_decision'] ?? ''), array('no_penalty', 'penalty_withdrawn'), true);
		}
		if (strpos($category, 'VAR_Handspiel_') === 0 || strpos($category, 'VAR_Foul_') === 0) {
			if ($type !== StandardMatchEventType::VAR_REVIEW) {
				return false;
			}
			$reason = strpos($category, 'VAR_Handspiel_') === 0 ? 'handball' : 'foul';
			if ((string) ($flags['var_reason'] ?? '') !== $reason) {
				return false;
			}
			if (strpos($category, '_Pruefung') !== false) {
				return (string) ($flags['var_stage'] ?? '') === 'review' || ($context['outcome']??'')==='checking';
			}
			if (strpos($category, '_Kein_Elfmeter') !== false) {
				return (string) ($flags['var_decision'] ?? '') === 'no_penalty';
			}
			if (strpos($category, '_Zurueckgenommen') !== false) {
				return (string) ($flags['var_decision'] ?? '') === 'penalty_withdrawn';
			}
			if ((string) ($flags['var_decision'] ?? '') !== 'penalty') {
				return false;
			}
			$cardMap = array(
				'_Keine_Karte' => 'none',
				'_GelbRot' => 'second_yellow',
				'_Gelb' => 'yellow',
				'_Rot' => 'red',
			);
			foreach ($cardMap as $suffix => $expectedCard) {
				if (substr($category, -strlen($suffix)) === $suffix) {
					return (string) ($flags['card_outcome'] ?? '') === $expectedCard;
				}
			}
			return false;
		}
        if (in_array($category,['Tor_VAR_kein_Abseits','Tor_mit_vorlage_VAR_kein_Abseits'],true)) {
            return ($flags['var_decision']??'')==='confirmed' && ($flags['var_reason']??'')==='offside'
                && ($category==='Tor_VAR_kein_Abseits' || !empty($context['roles']['assist']['id']));
        }
        if ($category==='Tor_Torlinientechnik' && ($flags['goal_line_decision']??'')==='goal') {
            return in_array($type,['goal','goal_line_review'],true) && ($context['outcome']??'')==='goal';
        }
        if ($category==='Torschuss_kein_Tor_Torlinientechnik' && ($flags['goal_line_decision']??'')==='no_goal') {
            return in_array($type,['shot','goal_line_review'],true) && in_array($context['outcome']??'',['no_goal','goal_line_clearance'],true);
        }
		if (strpos($category, 'Torlinientechnik') !== false) {
			return StandardMatchEventType::isShot($type)
				&& ($goalFlavor === 'goal_line_technology'
					|| $shotOutcome === 'goal_line_technology_no_goal');
		}
		if (strpos($category, 'VAR') !== false) {
			return StandardMatchEventType::isShot($type)
				|| $type === StandardMatchEventType::VAR_REVIEW
				|| $type === StandardMatchEventType::PENALTY
				|| in_array($type, array(
					StandardMatchEventType::YELLOW_CARD,
					StandardMatchEventType::SECOND_YELLOW_CARD,
					StandardMatchEventType::RED_CARD,
				), true);
		}
		if ($category === 'Ecke_Tor' || $category === 'Tor_mit_vorlage_Ecke') {
			return $type === StandardMatchEventType::GOAL
				&& ($origin === StandardMatchEventType::CORNER || (string) ($flags['assist_type'] ?? '') === 'corner');
		}
		if ($category === 'Tor_mit_vorlage_Flanke') {
			return $type === StandardMatchEventType::GOAL
				&& self::isCrossAssistType((string) ($flags['assist_type'] ?? ''));
		}
		if (strpos($category, 'Tor nach Vorlage Freisto') === 0) {
			return $type === StandardMatchEventType::GOAL && $origin === StandardMatchEventType::FREE_KICK;
		}
		if ($category === 'Tor_Freistoss_Idee') {
			return $type === StandardMatchEventType::FREE_KICK
				&& (string) ($flags['free_kick_flavor'] ?? '') === 'idea';
		}
		if (strpos($category, 'Freistoss_Hereingabe_') === 0) {
			$expected = array(
				'Freistoss_Hereingabe_Geklaert' => 'cleared',
				'Freistoss_Hereingabe_Gefangen' => 'caught',
				'Freistoss_Hereingabe_Herausgefaustet' => 'punched',
				'Freistoss_Hereingabe_Abgefangen' => 'intercepted',
			);
			return $type === StandardMatchEventType::FREE_KICK
				&& isset($expected[$category])
				&& (string) ($context['outcome'] ?? '') === $expected[$category];
		}
		if (strpos($category, 'Ecke_') === 0 && !in_array($category, array('Ecke_Tor'), true)) {
			$expected = array(
				'Ecke_Geklaert' => 'cleared',
				'Ecke_Gefangen' => 'caught',
				'Ecke_Herausgefaustet' => 'punched',
				'Ecke_Abgefangen' => 'intercepted',
				'Ecke_Abschluss_Daneben' => 'wide',
			);
			if (isset($expected[$category])) {
				return $type === StandardMatchEventType::CORNER
					&& (string) ($context['outcome'] ?? '') === $expected[$category];
			}
		}
		if (strpos($category, 'Flanke_') === 0) {
			if ($type === StandardMatchEventType::GOALKEEPER_SWEEP || ($type==='goalkeeper_control' && !empty($flags['delivery_resolution']))) {
				$expected = array(
					'Flanke_Gefangen' => 'caught',
					'Flanke_Herausgefaustet' => 'punched',
					'Flanke_Geklaert' => 'cleared',
				);
				return isset($expected[$category])
					&& (string) ($context['outcome'] ?? '') === $expected[$category];
			}
            return false;
		}
		if ($category === 'Tor_Einwurf') {
			return $type === StandardMatchEventType::GOAL
				&& ($origin === StandardMatchEventType::THROW_IN || ($flags['assist_type']??'')==='throw_in');
		}
		if ($category === 'Tor_Konter' || $category === 'Tor_mit_vorlage_Konter') {
			return $type === StandardMatchEventType::GOAL
				&& (!empty($flags['counterattack']) || $goalFlavor === 'counter');
		}
		if ($category === 'Tor_Ballverlagerung' || $category === 'Tor_mit_vorlage_Ballverlagerung') {
			return $type === StandardMatchEventType::GOAL && $goalFlavor === 'zone_switch';
		}
		if ($category === 'Tor_Fehlpass_Abwehr') {
			return $type === StandardMatchEventType::GOAL && $goalFlavor === 'defensive_pass_error';
		}
		if ($category === 'Tor_Eigentor') {
			return $type === StandardMatchEventType::GOAL && $goalFlavor === 'own_goal';
		}
		if ($category === 'Tor_eigene_Haelfte') {
			return $type === StandardMatchEventType::GOAL && $goalFlavor === 'own_half';
		}
		if ($category === 'Tor_Abpraller') {
			return $type === StandardMatchEventType::GOAL && $goalFlavor === 'rebound';
		}
		if ($category === 'Tor_nach_Vorteil') {
			return $type === StandardMatchEventType::GOAL && $goalFlavor === 'advantage';
		}
		if ($category === 'Tor_TW_Fehler' || $category === 'Tor_TW_Stellungsfehler') {
			return $type === StandardMatchEventType::GOAL
				&& in_array($goalFlavor, array('keeper_error', 'keeper_positioning'), true);
		}
		if ($category === 'Torschuss_kein_Tor_Aluminium'
				|| $category === 'Torschuss_daneben_Aluminium') {
			return $type === StandardMatchEventType::SHOT
				&& in_array($shotOutcome, array('post_on_target', 'post_off_target'), true);
		}
		if ($category === 'Torschuss_auf_Tor_Linie_geklaert') {
			return $type === StandardMatchEventType::SHOT && $shotOutcome === 'goal_line_clearance';
		}
		if (strpos($category, 'Ecke') === 0 || strpos($category, 'Torwart bei Standard') === 0) {
			return $type === StandardMatchEventType::CORNER;
		}
		if (strpos($category, 'Freistoss') === 0 || strpos($category, 'Freisto') === 0
				|| strpos($category, 'Tor nach Vorlage Freisto') === 0
				|| strpos($category, 'Torwarttor bei Standard') === 0) {
			return $type === StandardMatchEventType::FREE_KICK;
		}
		if (strpos($category, 'Elfmeter_') === 0) {
			return $type === StandardMatchEventType::PENALTY;
		}
		if (strpos($category, 'Karte_gelb_rot') === 0) {
			return $type === StandardMatchEventType::SECOND_YELLOW_CARD;
		}
		if (strpos($category, 'Karte_rot') === 0) {
			return $type === StandardMatchEventType::RED_CARD;
		}
		if (strpos($category, 'Karte_gelb') === 0) {
			return $type === StandardMatchEventType::YELLOW_CARD;
		}
		if (strpos($category, 'Verletzung') === 0) {
			return $type === StandardMatchEventType::INJURY;
		}
		if ($category === 'Taktikaenderung') {
			return $type === StandardMatchEventType::TACTICAL_CHANGE;
		}
		if (strpos($category, 'Spielaufbau_') === 0 || strpos($category, 'Ballbesitz_') === 0) {
			return in_array($type, array(
				StandardMatchEventType::PASS_COMPLETED,
				StandardMatchEventType::LONG_PASS_COMPLETED,
				StandardMatchEventType::POSSESSION,
				StandardMatchEventType::BUILD_UP,
				'ball_carry',
			), true);
		}
		if (strpos($category, 'Angriff_Pass_') === 0 || strpos($category, 'Pass_') === 0) {
			return StandardMatchEventType::isPass($type);
		}
		if (strpos($category, 'Torwart_Auslaufen') === 0
				|| strpos($category, 'Torwart_Ball_abgelaufen') === 0
				|| strpos($category, 'Torwart_Klaerung') === 0) {
			return $type === StandardMatchEventType::GOALKEEPER_SWEEP;
		}
		if (strpos($category, 'Einwurf_') === 0) {
			if (!empty($flags['throw_in_resolution'])) return self::throwInCategory($context)===$category;
			$legacyOutcomes=array('retained'=>'Einwurf_Sicher','quick'=>'Einwurf_Schnell','long'=>'Einwurf_Lang',
				'lost'=>'Einwurf_Ballverlust','duel_won'=>'Einwurf_Zweikampf_gewonnen','duel_lost'=>'Einwurf_Zweikampf_verloren');
			return $type===StandardMatchEventType::THROW_IN && ($legacyOutcomes[$context['outcome']??'']??null)===$category;
		}
		if (strpos($category, 'Angriff_Ballgewinn') === 0 || strpos($category, 'Zweikampf_') === 0) {
			return StandardMatchEventType::isDuel($type);
		}
		if (strpos($category, 'Angriff_Abschluss_') === 0 || strpos($category, 'Torschuss_') === 0) {
			return $type === StandardMatchEventType::SHOT;
		}
		if (strpos($category, 'Angriff_Tor_') === 0 || strpos($category, 'Tor') === 0) {
			return $type === StandardMatchEventType::GOAL;
		}
		return false;
	}

	private static function isCrossAssistType($assistType) {
		return in_array((string) $assistType, array(
			'cross', 'cross_high', 'cross_low', 'cutback', 'half_space_cross',
			'counter_cross', 'overlap_cross'
		), true);
	}

	private static function roleHasTeam(array $roles, $key, $teamId) {
		return !empty($roles[$key]['id'])
			&& (int) ($roles[$key]['team_id'] ?? 0) === (int) $teamId;
	}

	private static function roleHasOpponentTeam(array $roles, $key, $teamId) {
		return !empty($roles[$key]['id'])
			&& (int) ($roles[$key]['team_id'] ?? 0) > 0
			&& (int) $roles[$key]['team_id'] !== (int) $teamId;
	}

	private static function rolesAreDistinct(array $roles, array $keys) {
		$ids = array();
		foreach ($keys as $key) {
			$id = (int) ($roles[$key]['id'] ?? 0);
			if ($id < 1 || isset($ids[$id])) {
				return false;
			}
			$ids[$id] = true;
		}
		return true;
	}
}

