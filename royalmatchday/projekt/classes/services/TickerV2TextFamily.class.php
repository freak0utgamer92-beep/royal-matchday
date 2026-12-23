<?php
/** Content-family lookup is driven by recorded football facts, not weights. */
final class TickerV2TextFamily {
    public static function categories(array $scene,array $library,array $legacyHints=array(),?RmdLabCoverage $coverage=null) {
        $families=self::sceneFamilies($scene);
        if ($coverage) $coverage->families($families,$scene);
        return array_values(array_intersect(array_keys($library),$families));
    }

    public static function sceneFamilies(array $scene): array {
        $base=self::baseFamilies($scene);
        $extra=self::situations(TickerV2ContentBinding::event($scene));
        return $extra?array_values(array_unique(array_merge($extra,$base))):$base;
    }

    public static function situations(array $event): array {
        $type=$event['event_type']??'';
        $out=$event['outcome']??'';
        $f=$event['flags']??[];
        $r=$event['roles']??[];
        $assist=!empty($r['assist']['id']) && $r['assist']['id']!==($r['scorer']['id']??null);
        $keys=[];
        if ($type==='goal_line_review' && $out==='goal' && $assist) return ['Tor_mit_vorlage_Torlinientechnik'];
        if (($type==='goal' && $out==='goal') || ($type==='var_review' && $out==='confirmed' && ($f['var_decision']??'')==='confirmed' && !empty($r['scorer']['id']))) {
            if (($f['var_decision']??'')==='confirmed') {
                if ($assist) $keys[]='Tor_mit_vorlage_VAR';
                if (($f['var_reason']??'')==='foul') {
                    $keys[]='Tor_VAR_kein_Foul';
                    if ($assist) $keys[]='Tor_mit_vorlage_VAR_kein_Foul';
                }
                return $keys;
            }
            if (($f['goal_line_decision']??'')==='goal' && $assist) return ['Tor_mit_vorlage_Torlinientechnik'];
            if ($assist && ($f['assist_type']??'')==='indirect_free_kick') $keys[]='Tor_mit_vorlage_Indirekter_FK';
            if (!empty($f['late_decider'])) $keys[]='Spätes Entscheidungstor';
            if (!empty($f['keeper_forward_scorer_id']) && $f['keeper_forward_scorer_id']===($r['scorer']['id']??null)) $keys[]='Torwarttor bei Standard vorne';
            if (!empty($f['counter_against_advanced_keeper'])) $keys[]='Gegentor bei Torwartstandard vorne';
        }
        if ($type==='match_boundary' && $out==='full_time' && !empty($f['late_decider'])) $keys[]='Schlusspfiff nach Entscheidungstor';
        if (in_array($type,['corner','free_kick'],true) && !empty($f['advanced_keeper_id']) && $f['advanced_keeper_id']===($r['advanced_keeper']['id']??null)) $keys[]='Torwart bei Standard vorne';
        if ($type==='shot' && $out==='var_disallowed_goal' && ($f['var_reason']??'')==='offside') $keys[]='Abseits_VAR_Tor_aberkannt';
        if ($type==='shot' && $out==='wide' && !empty($f['keeper_error']) && !empty($f['rebound_source'])) $keys[]='Torschuss_daneben_nach_TW_Abwehr_Fehler';
        if ($type==='penalty' && empty($f['penalty_shootout']) && in_array($out,['goal','saved','wide','over','post_on_target','post_off_target'],true)) {
            if ($out==='goal' && !empty($f['penalty_review_confirmed'])) {
                $keys[]='Tor_nach_VAR_Elfmeter';
                if (($f['var_reason']??'')==='handball') $keys[]='Tor_Elfmeter_VAR_Hand';
            }
            if (!empty($f['after_advantage'])) $keys=array_merge($keys,$out==='goal'?['Elfmeter_erfolg_nach_Vorteil','Tor_Elfmeter_nach_Vorteil']:['Elfmeter_kein_Tor_nach_Vorteil']);
            if (!empty($f['special_run_up'])) {
                $keys[]=$out==='goal'?'Elfmeter_erfolg_spezielles_Anlauf':'Elfmeter_verschossen_Anlauf';
                if ($out==='wide') $keys[]='Torschuss_daneben_Elfmeter_Anlauf';
            }
        }
        if ($type==='free_kick' || (in_array($type,['shot','goal'],true) && !empty($f['direct_free_kick']))) {
            if ($out==='goal') {
                if (!empty($f['wall_bypassed'])) $keys[]='Freistoss_Tor_Mauer_um';
                if (($f['free_kick_flavor']??'')==='idea') $keys[]='Tor_Freistoss_Idee';
                if (!empty($f['after_advantage'])) $keys[]='Tor_FK_nach_Vorteil';
            } elseif (in_array($out,['wide','over','saved','blocked'],true) && !empty($f['after_advantage'])) $keys[]='Freistoss_kein_Tor_nach_Vorteil';
            if ($out==='short_pass' && !empty($f['quick_restart'])) $keys[]='Freistoss_Schnell_Ausgefuehrt';
        }
        if ($type==='red_card' && !empty($f['extreme_violent_conduct'])) $keys[]='Rot_nach_Tätlichkeit_extrem';
        if ($type==='yellow_card' && !empty($f['distance_violation'])) $keys[]='Karte_gelb_Abstand';
        if ($type==='var_review') {
            // Der Elfmeter-Review liefert die Entscheidung mit Begründung; die
            // Grundfamilie wird immer angeboten, die Kartenfamilie nur mit Nachweis.
            $decision=$f['var_decision']??$out;
            $prefix=($f['var_reason']??'')==='handball'?'VAR_Handspiel':'VAR_Foul';
            if ($out==='checking' || ($f['var_stage']??'')==='review') {
                $keys[]=$prefix.'_Pruefung';
            } elseif ($decision==='penalty_withdrawn') {
                $keys[]='VAR_Elfmeter_zurueckgenommen';
                $keys[]=$prefix.'_Elfmeter_Zurueckgenommen';
            } elseif ($decision==='no_penalty') {
                $keys[]=$prefix.'_Kein_Elfmeter';
            } elseif ($decision==='penalty') {
                $keys[]=$prefix.'_Elfmeter_'.(array('none'=>'Keine_Karte','yellow'=>'Gelb',
                    'second_yellow'=>'GelbRot','red'=>'Rot')[$f['card_outcome']??'none']??'Keine_Karte');
            }
        }
        if ($type==='foul' && $out==='advantage' && !empty($f['advantage_played'])) $keys[]='Vorteil_weitergespielt';
        if ($type==='foul' && !empty($f['dribble_foul'])) $keys[]='Dribbling_1gegen1_Foul';
        if ($type==='substitution_preparation' && $out==='planned' && count($f['planned_substitutions']??[])===1) {
            $reason=$f['planned_substitutions'][0]['reason']??'';
            if ($reason==='injury') $keys[]='Auswechslung_Vorbereitung_Verletzung';
            if ($reason==='tactical') $keys[]='Auswechslung_Vorbereitung_Taktisch';
        }
        return $keys;
    }

    private static function baseFamilies(array $scene): array {
        $type=$scene['event_type']; $outcome=$scene['event_subtype']; $flags=$scene['flags'];
        $families=array();
        if ($type==='position_change' && !empty($flags['position_before']) && !empty($flags['position_after'])
            && $flags['position_before']!==$flags['position_after'] && !empty($scene['roles']['actor']['id']))
            $families[]='Formation_Position_Geaendert';
        if ($type==='shot') {
            $families=array(
                'saved'=>array('Angriff_Abschluss_Gehalten','Torschuss_gehalten','Torschuss_kein_Tor_TW_haelt','Torwart_1gegen1_gehalten','Torschuss_auf_Tor','Torschuss_kein_Tor_Torlinientechnik','Parade_zur_Ecke'),
                'wide'=>array('Angriff_Abschluss_Daneben','Torschuss_vorbei','Torschuss_daneben','Torschuss_1gegen1_daneben','Torschuss_daneben_neben_Tor','Torschuss_daneben_Aussenriss','Torschuss_daneben_Kombinationsfussball','Torschuss_daneben_nach_Ballverlagerung','Torschuss_daneben_nach_Trick','Torschuss_daneben_Trick','Torschuss_daneben_Spezialabschluss','Torschuss_daneben_NoLook','Torschuss_daneben_Abpraller','Torschuss_daneben_nach_Fehler_TW_Abwehr'),
                'over'=>array('Torschuss_daneben','Torschuss_daneben_ueber_Tor','Torschuss_1gegen1_daneben','Torschuss_daneben_Aussenriss','Torschuss_daneben_Spezialabschluss'),
                'blocked'=>array('Torschuss_geblockt','Torschuss_kein_Tor_Block','Torschuss_geblockt_Konter','Schussblock_zur_Ecke','Angriff_Abschluss_Geblockt'),
                'post_on_target'=>array('Torschuss_kein_Tor_Aluminium','Torschuss_daneben_Aluminium'),
                'post_off_target'=>array('Torschuss_daneben_Aluminium','Torschuss_kein_Tor_Aluminium'),
                'goal_line_clearance'=>array('Torschuss_auf_Tor_Linie_geklaert'),
            )[$outcome]??array();
        
            if(in_array($outcome,array('post_on_target','post_off_target'),true)) {
                if(($flags['frame_part']??'')==='crossbar')$families[]='Torschuss_Latte';
                if(($flags['frame_part']??'')==='post')$families[]='Torschuss_Pfosten';
            }
        } elseif ($type==='goal') {
            $specialGoals=array('Tor','Tor_Spielsituation','Tor_Aussenriss','Tor_Flatterball','Tor_Hackentrick',
                'Tor_Seitfallzieher','Tor_Trick','Tor_Tunnel_TW','Tor_NoLook','Tor_Koerperteil',
                'Tor_Distanz_unhaltbar','Tor_Distanz_haltbar');
            $specialAssisted=array('Tor_mit_vorlage','Tor_mit_vorlage_Spielsituation','Tor_mit_vorlage_Aussenriss',
                'Tor_mit_vorlage_Flatterball','Tor_mit_vorlage_Hackentrick','Tor_mit_vorlage_Seitfallzieher',
                'Tor_mit_vorlage_Trick','Tor_mit_vorlage_Tunnel_TW','Tor_mit_vorlage_NoLook',
                'Tor_mit_vorlage_Picke','Tor_mit_vorlage_Spezialabschluss','Tor_mit_vorlage_angeschnitten',
                'Tor_mit_vorlage_Cruyff_Rabona','Tor_mit_vorlage_Koerperteil');
            $families=$specialGoals;
            if (!empty($scene['roles']['originator']['id']) && !empty($scene['roles']['creator']['id'])) {
                $families[]='Angriff_Tor_Kombination';
                $families[]='Pre_Assist';
            }
            $assist=$scene['roles']['assist']??array();$scorer=$scene['roles']['scorer']??$scene['roles']['shooter']??array();
            $hasAssist=!empty($assist['id']) && !empty($scorer['id']) && (int)$assist['id']!==(int)$scorer['id']
                && (int)$assist['team_id']===(int)$scene['acting_team_id'];
            if($hasAssist)$families=array_merge($specialAssisted,$families);
            $delivery=null;
            foreach(array_merge($scene['event_chain']??array(),$scene['previous_relevant_events']??array()) as $prior) {
                if((int)$prior['event_id']!==(int)($flags['delivery_event_id']??0))continue;
                if((int)($prior['roles']['passer']['id']??0)===(int)($assist['id']??0)
                    && (int)($prior['roles']['receiver']['id']??0)===(int)($scorer['id']??0)
                    && (int)$prior['team_id']===(int)$scene['acting_team_id'])$delivery=$prior;
            }
            $isCornerOrigin = ($delivery && $delivery['event_type']==='corner') || ($flags['origin_event_type']??'')==='corner' || ($flags['assist_type']??'')==='corner';
            $isFreeKickOrigin = ($delivery && $delivery['event_type']==='free_kick') || ($flags['origin_event_type']??'')==='free_kick' || ($flags['assist_type']??'')==='free_kick';
            $isThrowInOrigin = ($delivery && ($delivery['flags']['assist_type']??'')==='throw_in') || ($flags['origin_event_type']??'')==='throw_in' || ($flags['assist_type']??'')==='throw_in';

            if($hasAssist && in_array($scene['pass_type']??'',array('cross','cross_high','cross_low','half_space_cross','counter_cross','overlap_cross'),true))
                $families[]='Tor_mit_vorlage_Flanke';
            if($isCornerOrigin && !$hasAssist && ($flags['goal_flavor']??'')!=='own_goal') $families[]='Ecke_Tor';
            if($hasAssist && $isCornerOrigin)$families=array_merge(array('Ecke_Tor','Tor_mit_vorlage_Ecke'),$families);
            if($hasAssist && $isThrowInOrigin)$families[]='Tor_Einwurf';
            if($hasAssist && $isFreeKickOrigin)$families[]='Tor nach Vorlage Freistoß';
            $finish=array('head'=>'Kopfball','bicycle_kick'=>'Fallrueckzieher','header'=>'Kopfball','power'=>'Vollspann','chip'=>'Lupfer','volley'=>'Volley','bicycle'=>'Fallrueckzieher')[$scene['shot_type']??'']??null;
            if($finish){$families[]='Tor_'.$finish;if($hasAssist)$families[]='Tor_mit_vorlage_'.$finish;}
            if(($flags['goal_flavor']??'')==='own_goal')$families=array('Tor_Eigentor');
            else {
                // The old fixed list omitted whole families even when their
                // distinguishing physical fact was already recorded.
                $flavors=array('rebound'=>'Abpraller','counter'=>'Konter','zone_switch'=>'Ballverlagerung',
                    'defensive_pass_error'=>'Fehlpass_Abwehr','own_half'=>'eigene_Haelfte',
                    'advantage'=>'nach_Vorteil','keeper_error'=>'TW_Fehler','keeper_positioning'=>'TW_Stellungsfehler');
                $special=$flavors[$flags['goal_flavor']??'']??null;
                if($special){$families[]='Tor_'.$special;if($hasAssist)$families[]='Tor_mit_vorlage_'.$special;}
                if(!empty($flags['one_vs_one']))$families[]='Tor_1gegen1';
            }
        }
        if(!empty($flags['direct_free_kick']) && in_array($type,array('goal','shot'),true)) {
            $families=array_merge(array(
                'goal'=>array('Freistoss_Tor_per_Direkt','Freistoss_Tor'),
                'saved'=>array('Freistoss_daneben_TW_haelt'),
                'wide'=>array('Freistoss_daneben','Freistoss_daneben_neben_Tor'),
                'over'=>array('Freistoss_daneben','Freistoss_daneben_ueber_Tor'),
                'blocked'=>array('Freistoss_daneben_Mauer'),
            )[$type==='goal'?'goal':$outcome]??array(),$families);
        }
        if($type==='free_kick') {
            if ($outcome==='goal') $families[]='Freistoss_Tor';
            $families=array_merge($families,array(
                'goal'=>array('Freistoss_Tor_per_Direkt'),
                'saved'=>array('Freistoss_daneben_TW_haelt'),
                'wide'=>array('Freistoss_daneben','Freistoss_daneben_neben_Tor'),
                'over'=>array('Freistoss_daneben','Freistoss_daneben_ueber_Tor'),
                'post_on_target'=>array('Freistoss_daneben_Aluminium'),
                'post_off_target'=>array('Freistoss_daneben_Aluminium'),
                'caught'=>array('Freistoss_Hereingabe_Gefangen'),
                'cleared'=>array('Freistoss_Hereingabe_Geklaert'),
                'punched'=>array('Freistoss_Hereingabe_Herausgefaustet'),
                'intercepted'=>array('Freistoss_Hereingabe_Abgefangen'),
            )[$outcome]??array());
        }
        if (!$families) {
            $families=array(
                'substitution'=>array('Auswechslung'),
                'injury'=>array('Verletzung','Behandlungspause','Behandlung_Feldspieler','Behandlung_Torwart','Torwart_Verletzung_Wechsel_noetig','Torwart_Verletzung_Feldspieler_ins_Tor','Torwart_Kollision_Pfosten','Torwart_Zusammenprall_Mitspieler','Torwart_ohne_Kontakt_Beschwerden'),
                'treatment'=>array('Behandlungspause','Behandlung_Feldspieler','Behandlung_Torwart'),
                'pass_intercepted'=>array('Angriff_Pass_Abgefangen','Pass_daneben','Pass_daneben_Langball','Pass_daneben_Dribbling','Pass_daneben_Kombination','Pass_daneben_Trick','Flanke_Abgefangen'),
                'duel_ball_won'=>array('Zweikampf','Angriff_Ballgewinn_Eingeleitet','Zweikampf_gewonnen','Zweikampf_verloren','Duell_vor_Abschluss_gewonnen','Duell_vor_Abschluss_verloren'),
                'dribble_completed'=>array('Dribbling','Dribbling_1gegen1_gewonnen','Zweikampf_gewonnen','Zweikampf_verloren'),
                'one_vs_one'=>array('Dribbling_1gegen1_gewonnen','Dribbling_1gegen1_verloren','Zweikampf_gewonnen','Zweikampf_verloren'),
                'ball_carry'=>array('Ballbesitz_Kontrolle','Ballbesitz_Geduld','Ballbesitz_Tempo_herausgenommen','Progressive_Carry','Spielaufbau_Gegnerdruck'),
                'possession'=>array('Ballbesitz_Kontrolle','Ballbesitz_Tempo_herausgenommen','Ballbesitz_Geduld','Spielaufbau_Neuaufbau','Spielaufbau_Gegnerdruck','Spielaufbau_Kein_Zielspieler','Spielaufbau_Rueckpass'),
                'pass_completed'=>array('Ballbesitz_Geduld','Ballbesitz_Kontrolle','Ballbesitz_Tempo_herausgenommen','Spielaufbau_Seitenverlagerung','Spielaufbau_Neuaufbau','Spielaufbau_Gegnerdruck','Spielaufbau_Kein_Zielspieler','Spielaufbau_Rueckpass'),
                'long_pass_completed'=>array('Spielaufbau_Langer_Ball','Spielaufbau_Seitenverlagerung'),
                'corner'=>array('Ecke_Gefangen','Ecke_Geklaert','Ecke_Herausgefaustet','Ecke_Abgefangen','Ecke_Abschluss_Daneben'),
                'goalkeeper_sweep'=>array('Flanke_Gefangen','Flanke_Geklaert','Flanke_Herausgefaustet','Torwart_1gegen1_vorher_geklart','Torwart_Auslaufen'),
                'offside'=>array('Abseits'),
                'yellow_card'=>!empty($flags['mass_confrontation'])?array('Karte_gelb_Rudelbildung'):(!empty($flags['dissent'])?array('Karte_gelb_Meckern'):(!empty($flags['delaying_restart'])||!empty($flags['ball_kicked_away'])?array('Karte_gelb_Ballwegschieben'):(!empty($flags['foul_tactic'])?array('Karte_gelb_Taktikfoul','Karte_gelb'):array('Karte_gelb','Karte_gelb_Taktikfoul')))),
                'red_card'=>!empty($flags['violent_conduct'])?array('Karte_rot_Taetlichkeit','Karte_rot_schwere_Taetlichkeit'):(!empty($flags['offensive_insult'])?array('Karte_rot_Beleidigung'):(!empty($flags['var_decision'])?array('Karte_rot_VAR','Karte_rot'):array('Karte_rot'))),
                'second_yellow_card'=>!empty($flags['mass_confrontation'])?array('Karte_gelb_rot_Rudelbildung'):(!empty($flags['dissent'])?array('Karte_gelb_rot_Meckern'):array('Karte_gelb_rot')),
                'tactical_change'=>array('Taktikaenderung','Formation_Geaendert'),
                'foul'=>array('Foul_ohne_Karte','Dribbling_1gegen1_Foul'),
                'penalty'=>array('Elfmeter_Tor','Torschuss_daneben_Elfmeter_Anlauf','Tor_Elfmeter_nach_Vorteil','Tor_Elfmeter_VAR_Hand'),
                'sprint_duel'=>array('Sprintduell','Sprintduell_Ball_erreicht','Sprintduell_nach_Steilpass','Sprintduell_nach_Konter','Sprintduell_Notklaerung_Ecke'),
            )[$type]??array();
        }
        if($type==='tactical_change') {
            // Ein reiner Formationswechsel ist eine eigene Bindung; die
            // generelle Taktikmeldung bleibt daneben als Rückfall erhalten.
            $change=$flags['tactical_change']??array();
            $changed=$change['changed_fields']??array();
            $positions=$change['position_changes']??array();
            if(empty($positions) && $outcome==='formation_changed' && in_array('formation_preset',$changed,true)
                && ($change['before']['formation_preset']??null)!==($change['after']['formation_preset']??null))
                $families[]='Formation_Geaendert';
            if(count($positions)===1) $families[]='Formation_Position_Geaendert';
            elseif(count($positions)>=2) $families[]='Formation_Mehrere_Positionen_Geaendert';
        }
        if($type==='sprint_duel' && !empty($flags['race_resolution'])) {
            $families=array('Sprintduell','Sprintduell_Ball_erreicht');
            if (($flags['race_resolution']['kind']??'')==='through_pass') {
                $families[]='Sprintduell_nach_Steilpass';
                $families[]=!empty($flags['race_resolution']['runner_retained'])?'Sprintduell_Angreifer_gewonnen':'Sprintduell_Verteidiger_gewonnen';
            }
            if(!empty($flags['counterattack']))$families[]='Sprintduell_nach_Konter';
        }
        if ($type==='foul' && ($outcome==='penalty' || ($flags['decision_incident']['restart']??'')==='penalty')
            && empty($flags['decision_incident']['reviews'])) {
            $families=['Elfmeter_Entscheidung'];
        }
        if ($type==='shot' && $outcome==='saved' && ($flags['keeper_action']??'')==='parry') $families[]='Torschuss_abgewehrt';
        if ($type==='goalkeeper_sweep' && $outcome!=='punched' && !empty($flags['through_ball'])) {
            $families[]='Torwart_Ball_abgelaufen';
            $families[]='Sweeper_Keeper';
            if ($outcome==='cleared') $families[]='Torwart_Klaerung';
        }
        if ($type==='long_pass_completed' && !empty($flags['resolved_backpass'])) $families[]='Spielaufbau_Rueckpass';
        if ($type==='goal' && !empty($flags['counterattack']) && ($flags['goal_flavor']??'')!=='own_goal') {
            $families[]='Tor_Konter';
            if ($hasAssist) $families[]='Tor_mit_vorlage_Konter';
        }
        // Blueprint semantic categories: inject whenever the recorded event
        // carries the matching blueprint event type in its flags.
        $bpMap=array(
            'ATTACKING_TRANSITION'=>'Attacking_Transition',
            'RUN_IN_BEHIND'=>'Run_In_Behind',
            'BOX_ENTRY'=>'Box_Entry',
            'THIRD_MAN_COMBINATION'=>'Third_Man_Combination',
            'PROGRESSIVE_CARRY'=>'Progressive_Carry',
            'BETWEEN_LINES_RECEPTION'=>'Between_Lines_Reception',
            'CUTBACK'=>array('Cutback_erreicht_Abnehmer','Cutback_abgefangen','Cutback_geblockt','Cutback_verpasst'),
            'OVERLAP'=>'Overlap',
            'UNDERLAP'=>'Underlap',
            'LINE_BREAKING_PASS'=>'Line_Breaking_Pass',
            'DEFENSIVE_TRANSITION'=>'Defensive_Transition',
            'DEFENSIVE_SHIFT'=>'Defensive_Shift',
            'BOX_DEFENDING'=>'Box_Defending',
            'RUNNER_TRACKING'=>'Runner_Tracking',
            'DECOY_RUN'=>'Decoy_Run',
            'PRE_ASSIST'=>'Pre_Assist',
            'COUNTERPRESS'=>'Gegenpressing_Ballgewinn',
            'PRESSING_TRAP'=>'Pressingfalle_funktioniert',
            'GK_DISTRIBUTION'=>'Keeper_Spieleroeffnung',
            'SWEEPER_KEEPER'=>'Sweeper_Keeper',
        );
        foreach((array)($flags['blueprint_events']??array()) as $bp) {
            $bpType=strtoupper((string)($bp['type']??''));
            if(!isset($bpMap[$bpType]))continue;
            $cats=is_array($bpMap[$bpType])?$bpMap[$bpType]:array($bpMap[$bpType]);
            // Cutback-Familien gehören zur Pass-/Abwehrsituation des Ausgangsereignisses,
            // nicht zum Torschuss. Sonst wären sie am Abschluss mit falscher Rolle bindbar.
            if($bpType==='CUTBACK') {
                if(!in_array($type,array('pass_completed','long_pass_completed','pass_intercepted','pass_out','defensive_action'),true))continue;
                $bpOutcome=(string)($bp['outcome']??'');
                $cut=array('completed'=>'Cutback_erreicht_Abnehmer','intercepted'=>'Cutback_abgefangen',
                    'blocked'=>'Cutback_geblockt','missed'=>'Cutback_verpasst')[$bpOutcome]??null;
                if($cut!==null)$families[]=$cut;
                continue;
            }
            $families=array_merge($families,$cats);
        }
        // Only phase categories supported by the recorded match window.
        if($type==='match_phase') {
            $phase=$flags['flow_phase']??$flags['match_phase_type']??'';
            $phaseMap=array(
                'quiet'=>'Spielphase_ruhig','probing'=>'Spielphase_abtasten','dominance'=>'Spielphase_dominanz',
                'pressure'=>'Spielphase_druck','wild'=>'Spielphase_wild',
                'hectic'=>'Spielphase_hektisch','management'=>'Spielphase_verwaltung','managing'=>'Spielphase_verwaltung',
                'late_pressure'=>'Spielphase_schlussdruck',
            );
            if(isset($phaseMap[$phase]))$families[]=$phaseMap[$phase];
        }
        if($type==='goalkeeper_control' && $outcome==='caught' && !empty($flags['delivery_resolution']))$families=array('Flanke_Gefangen');
        if($type==='offside') {
            $offsideCategory=array('through_ball'=>'Abseits_Steilpass','cross'=>'Abseits_Flanke','combination'=>'Abseits_Kombination',
                'counter'=>'Abseits_Konter','after_corner'=>'Abseits_nach_Ecke','free_kick'=>'Abseits_Freistoss',
                'interfering'=>'Abseits_Behinderung','rebound'=>'Abseits_Abpraller','second_ball'=>'Abseits_Zweiter_Ball',
                'goal_disallowed'=>'Abseits_Tor_nicht_gegeben')[$flags['offside_context']??'']??null;
            if($offsideCategory!==null)$families[]=$offsideCategory;
        }
        if ($type==='duel_ball_won' && ($flags['dribble_resolution']['succeeded']??null)===false) {
            $families[]='Dribbling_1gegen1_verloren';
        }
        $event=TickerV2ContentBinding::event($scene);
        if (in_array($type,['pass_completed','long_pass_completed'],true)) {
            if (TickerV2ContentBinding::contextMatchesCategory($event,'Seitenwechsel')) $families[]='Seitenwechsel';
            // Die Rolle allein belegt keinen Gegnerdruck: Passgeber und Empfänger
            // müssen zum eigenen Team gehören, der Dränger zum Gegner.
            // Dieselbe Prüfung wie in der Bindung: sonst wird die Familie
            // angeboten, an der Textauswahl aber wieder verworfen.
            $passRoles=$scene['roles']??array();
            $ownTeamId=(int)($scene['acting_team_id']??0);
            if (TickerV2ContentBinding::contextMatchesCategory($event,'Spielaufbau_Gegnerdruck'))
                $families[]='Spielaufbau_Gegnerdruck';
            if (empty($flags['resolved_backpass']) && isset($flags['resolved_backpass']))
                $families=array_diff($families,['Ballbesitz_Tempo_herausgenommen','Spielaufbau_Neuaufbau','Spielaufbau_Rueckpass']);
        }
        if ($type==='shot' && $outcome==='blocked' && !empty($flags['inside_box'])) $families[]='Box_Defending';
        if ($type==='ball_carry' && ($flags['physical_model']??'')==='discrete_pitch_v1') $families=['Progressive_Carry'];
        $cutback=TickerV2ContentBinding::cutbackCategory($event);
        if ($cutback!==null) $families[]=$cutback;
        if (TickerV2ContentBinding::isWingRace($event)) $families[]='Sprintduell_Fluegel';
        if ($type==='sprint_duel' && !empty($flags['depth_run_behind_line'])) $families[]='Run_In_Behind';
        if (!empty($flags['keeper_distribution'])) $families[]='Keeper_Spieleroeffnung';
        if (!empty($flags['box_entry'])) $families[]='Box_Entry';
        if (TickerV2ContentBinding::isForwardTransition($event)) $families[]='Attacking_Transition';
        if ($type==='injury' && !empty($flags['substitution_required'])) $families[]='Verletzung_Auswechslung_noetig';
        if ($type==='treatment' && $outcome==='return_authorised' && !empty($flags['medical_return']['referee_permission'])) $families[]='Behandlung_weiterspielen';
        if ($type==='weather' && isset($flags['weather_notice'])) $families[]='Wetter';
        if ($type==='shot' && ($flags['delivery_event_type']??'')==='corner' && !empty($scene['roles']['assist']['id'])) {
            if (in_array($outcome,['wide','over'],true)) $families[]='Ecke_Abschluss_Daneben';
            if (in_array($outcome,['wide','over','saved','blocked'],true)) $families[]='Ecke_kein_Tor';
        }
        if (!empty($flags['second_ball_recovery']) && !empty($scene['roles']['loser']['id'])) {
            $families[]='ZweiterBall_gewonnen';
            $families[]='ZweiterBall_verloren';
            if (!empty($flags['second_ball_attack_continues'])) $families[]='ZweiterBall_Offensiv';
        }
        $throwIn=TickerV2ContentBinding::throwInCategory($event);
        if ($throwIn!==null) return [$throwIn];
        if ($type==='throw_in') {
            $legacy=array('retained'=>'Einwurf_Sicher','quick'=>'Einwurf_Schnell','long'=>'Einwurf_Lang',
                'lost'=>'Einwurf_Ballverlust','duel_won'=>'Einwurf_Zweikampf_gewonnen','duel_lost'=>'Einwurf_Zweikampf_verloren');
            if (isset($legacy[$outcome])) return [$legacy[$outcome]];
        }
        $decisionFamilies=TickerV2DecisionState::families($scene);
        if ($decisionFamilies) return $decisionFamilies;
        if ($type==='shot' && !empty($flags['direct_free_kick']) && in_array($outcome,['post_on_target','post_off_target'],true)) {
            $families[]='Freistoss_daneben_Aluminium';
        }
        if (!empty($flags['scene_category'])) $families[]=$flags['scene_category'];
        return array_values(array_unique($families));
    }
}
