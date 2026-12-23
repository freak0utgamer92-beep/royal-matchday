<?php
/** Journalism from typed events, never a producer of passes, runs or outcomes. */
final class NarrativeSceneWriter {
    private static function person(array $e,$role) {return $e['roles'][$role]['name']??'';}
    private static function variant(array $event,$family,$count) {
        return hexdec(substr(hash('sha256',($event['match_id']??'').':'.$event['event_id'].':'.$family),0,8))%$count;
    }
    public static function opening($text,array $scene) {
        $names=array();
        foreach(array_merge(array($scene),$scene['event_chain']??array()) as $e)
            foreach($e['roles']??array() as $p)if(!empty($p['name']))$names[$p['name']]=true;
        foreach(array('acting_team_name','opponent_team_name') as $key)if(!empty($scene[$key]))$names[$scene[$key]]=true;
        $keys=array_keys($names);usort($keys,fn($a,$b)=>strlen($b)<=>strlen($a));
        $text=mb_strtolower(str_replace($keys,'[Name]',strip_tags($text)));
        $text=preg_replace('/reservetorwart\s+\d+|spieler\s+\d+/u','[name]',$text);
        return implode(' ',array_slice(preg_split('/\s+/u',preg_replace('/\d+/u','#',trim($text))),0,6));
    }
    private static function choose(array $variants,array $event,array $scene,$family) {
        $start=self::variant($event,$family,count($variants));
        $recent=array_column($scene['recent_public_openings']??array(),'opening');
        for($i=0;$i<count($variants);$i++) {
            $candidate=$variants[($start+$i)%count($variants)];
            if(!in_array(self::opening($candidate,$scene),$recent,true))return $candidate;
        }
        return $variants[$start]; // No event may disappear because all forms recurred.
    }
    private static function listNames(array $names) {$last=array_pop($names);return $names?implode(', ',$names).' und '.$last:$last;}
    /** A routine build-up should identify its route, not print an XI sheet. */
    private static function shortRoute(array $names,$limit=3) {
        $names=array_values(array_unique(array_filter($names)));
        if(count($names)<=$limit)return self::listNames($names);
        $head=array_slice($names,0,max(1,$limit-1));$last=end($names);
        return self::listNames($head).' und schließlich '.$last;
    }
    private static function isPass(array $e) {return in_array($e['event_type'],array('pass_completed','long_pass_completed'),true) || !empty($e['flags']['v21_completed_circulation']);}
    private static function keeperPass(array $e) {return ($e['roles']['passer']['position']??'')==='T' || ($e['roles']['receiver']['position']??'')==='T';}
    private static function cross(array $e) {return in_array($e['flags']['assist_type']??'',array('cross','cross_high','cross_low','half_space_cross','counter_cross','overlap_cross'),true);}
    /** Condense a resolved routine passage, retaining named duels and its outcome. */
    private static function routine(array $events,array $scene,$terminalText) {
        if(count($events)<6)return null;
        // A type-based summary shuffled intervening duels behind the whole
        // passing passage. Mixed sequences belong to the chronological writer.
        foreach ($events as $e) {
            if (!self::isPass($e) || self::keeperPass($e)) return null;
        }
        $last=end($events);$parts=array();$passers=array();$firstPass=null;$lastPass=null;$passCount=0;
        foreach($events as $index=>$e) {
            if($index===count($events)-1)break;
            if(self::isPass($e)) {
                if($firstPass===null)$firstPass=$e;$lastPass=$e;$passCount++;
                foreach(array('passer','receiver') as $role)if(!empty($e['roles'][$role]['name']))$passers[$e['roles'][$role]['id']]=$e['roles'][$role]['name'];
            }
        }
        // A foul's acting team is the offender's team, not the preceding
        // possession team. Do not label the passing sequence with that team.
        if($passers){
            if(count($passers)>4 && $firstPass && $lastPass) {
                $a=self::person($firstPass,'passer');$b=self::person($lastPass,'receiver');
                $parts[]=array(
                    $a.' leitet den Angriff ein. Über mehrere Stationen kommt der Ball zu '.$b.'.',
                    'Über mehrere Stationen gelangt der Ball von '.$a.' zu '.$b.'.',
                    $a.' spielt ab. Wenige Pässe später ist '.$b.' am Ball.',
                    'Die Zuspiele laufen zunächst über '.$a.', ehe der Ball '.$b.' erreicht.',
                )[self::variant($last,'circulation',4)];
            } else {
                $names=self::shortRoute(array_values($passers));$variant=(int)$last['event_id']%3;
                $parts[]=$variant===0?'Über '.$names.' läuft die Passfolge.':($variant===1?'Der Ball läuft über '.$names.'.':'Die Passfolge führt über '.$names.'.');
            }
        }
        $ending=$terminalText??TickerV21SceneComposer::clause($last,$scene);
        if($ending!=='')$parts[]=$ending;
        return $parts?array('text'=>implode(' ',$parts),'event_ids'=>array_column($events,'event_id'),'structure'=>'routine_resolved_passage','condensed_action_ids'=>array_column($events,'event_id')):null;
    }
    private static function zoneContext(array $e) {
        // Return a short spatial qualifier based on recorded zone + side data.
        $zone = $e['zone'] ?? '';
        $side = $e['side'] ?? '';
        $assist = $e['flags']['assist_type'] ?? '';
        if ($zone === 'AL' || $side === 'left')  return 'auf der linken Seite';
        if ($zone === 'AR' || $side === 'right') return 'auf der rechten Seite';
        if (substr($zone, 0, 1) === 'A')         return 'im Angriff';
        if (substr($zone, 0, 1) === 'D')         return 'in der eigenen Hälfte';
        if (in_array($assist, array('through_ball','through_pass'), true)) return 'in die Tiefe';
        return 'im Mittelfeld';
    }
    private static function passWords(array $e) {
        $receiver=self::person($e,'receiver');$zone=$e['zone']??'';
        if(($e['flags']['assist_type']??'')==='cutback')return 'legt den Ball zurück auf '.$receiver;
        if(($e['flags']['assist_type']??'')==='cross_low')return 'bringt den Ball flach herein zu '.$receiver;
        if(self::cross($e))return 'flankt'.($zone==='AR'?' von rechts':($zone==='AL'?' von links':'')).' auf '.$receiver;
        if(in_array($e['flags']['assist_type']??'',array('through_ball','through_pass'),true))return 'spielt einen Steilpass auf '.$receiver;
        if($e['event_type']==='long_pass_completed')return 'schickt einen langen Pass zu '.$receiver;
        // Zone-aware verb selection instead of blind round-robin on three verbs.
        $z = self::zoneContext($e);
        $variants = array(
            'spielt '.$z.' den Ball auf '.$receiver,
            'findet '.$receiver.' mit einem Pass '.$z,
            'leitet '.$z.' weiter zu '.$receiver,
            'passt '.$z.' auf '.$receiver,
        );
        return $variants[(int)$e['event_id'] % count($variants)];
    }
    /** Extract semantic context from blueprint flags for richer narration. */
    private static function blueprintContext(array $s) {
        $f = $s['flags'] ?? array();
        $chain = $s['event_chain'] ?? array();
        // Collect blueprint event types from the event chain + current event flags.
        $bpTypes = array();
        foreach ($chain as $e) {
            foreach ((array)($e['flags']['blueprint_events'] ?? array()) as $bp) {
                if (!empty($bp['type'])) $bpTypes[] = (string)$bp['type'];
            }
        }
        foreach ((array)($f['blueprint_events'] ?? array()) as $bp) {
            if (!empty($bp['type'])) $bpTypes[] = (string)$bp['type'];
        }
        return array_unique($bpTypes);
    }
    /** Return an opening beat for blueprint-identified attacks (replaces first plain pass line). */
    private static function blueprintOpeningBeat(array $s, array $bpTypes, array $events) {
        if (in_array('ATTACKING_TRANSITION', $bpTypes, true)) {
            $team = $s['acting_team_name'];
            return array(
                $team.' schaltet schnell um.',
                'Schnelles Umschalten von '.$team.'.',
                $team.' setzt nach Ballgewinn sofort nach.',
            )[(int)($s['event_id'] ?? 0) % 3];
        }
        if (in_array('RUN_IN_BEHIND', $bpTypes, true)) {
            // Find the runner from RUN_IN_BEHIND blueprint event attributes
            foreach ($events as $e) {
                foreach ((array)($e['flags']['blueprint_events'] ?? array()) as $bp) {
                    if (($bp['type'] ?? '') === 'RUN_IN_BEHIND') {
                        $runner = $bp['attributes']['runner']['name'] ?? '';
                        if ($runner) return $runner.' startet in die Tiefe.';
                    }
                }
            }
            return null; // No named runner found
        }
        return null;
    }
    public static function render(array $n,array $s,$terminalLibraryText=null,array $libraryCovers=array()) {
        // Collect blueprint semantic context for the whole scene.
        $bpTypes = self::blueprintContext($s);
        $events=$n['events'];
        // A goal directly following a recorded corner already has a complete,
        // typed origin and a score transition. Legacy templates regularly
        // recast it as an unverified flanke or add crowd/quality claims. Use
        // the factual composer for this narrow case; other goals may still
        // use a valid library text.
        $sceneEndsInGoal=(($events[count($events)-1]['event_type']??'')==='goal');
        $endingEvent=$events?end($events):array();
        $specificFinish=array('curl'=>'/Schlenz/iu','placed'=>'/platziert/iu','chip'=>'/Lupfer|lupft/iu',
            'volley'=>'/\bvolley\b/iu','half_volley'=>'/Halbvolley/iu','direct'=>'/Direktabnahme|direkt/iu');
        $finishKey=$endingEvent['flags']['finish_technique']??'';
        // Generic legacy prose must not erase the physically selected finish.
        // Use the typed factual ending for this scene; do not append two shots.
        // Do NOT discard the whole library text just because one technique
        // keyword is absent — many good texts describe the shot without naming
        // the exact technique. Only reject when the text claims a DIFFERENT
        // technique than the engine recorded (e.g. text says "Kopfball" but
        // engine says it was a distance shot).
        $conflictingFinish = array(
            'header' => '/Fernschuss|aus der Ferne|aus (?:großer|großem) Abstand/iu',
            'head'   => '/Fernschuss|aus der Ferne|aus (?:großer|großem) Abstand/iu',
            'distance'=> '/per Kopf|Kopfball|köpft\b/iu',
        );
        if($terminalLibraryText!==null && isset($conflictingFinish[$finishKey])
            && preg_match($conflictingFinish[$finishKey],$terminalLibraryText)) {
            $terminalLibraryText=null;$libraryCovers=array();
        }
        $cornerOrigin=false;
        if($sceneEndsInGoal)foreach($events as $origin)if(($origin['event_type']??'')==='corner'){$cornerOrigin=true;break;}
        // A fact-checked corner template may now carry the actual delivery.
        $libraryRetained=$terminalLibraryText!==null;
        // A long possession is useful engine evidence, but printing every
        // transition creates a technical player list rather than a scene.  A
        // bounded trailing window keeps the directly documented route into
        // the climax; older facts remain in the ledger and are not replaced
        // with invented bridges.
        $lastForWindow=$events?end($events):array();
        $endingType=$lastForWindow['event_type']??'';
        // A goal may need the documented route into the finish.  Routine
        // attempts and decisions, however, should not turn a whole
        // possession into a list of every throw-in and safe pass.  This is
        // a presentation window only: the complete, ordered event ledger
        // remains untouched for decisions, replay and persistence.
        if($endingType==='goal') $window=9;
        elseif(in_array($endingType,array('shot','penalty'),true)) $window=7;
        elseif(in_array($endingType,array('yellow_card','red_card','second_yellow_card','injury','var_review','goal_line_review'),true)) $window=7;
        else $window=6;
        if(count($events)>$window)$events=array_slice($events,-$window);
        $parts=array();$ids=array();$count=count($events);$i=0;
        // Blueprint semantic beat: prepend a context line for recognized attack types.
        // This runs BEFORE the individual event loop so it becomes the opening sentence.
        $bpBeat = self::blueprintOpeningBeat($s, $bpTypes, $events);
        if ($bpBeat !== null) { $parts[] = $bpBeat; }
        $finishEvent=$events?$events[$count-1]:null;
        $routine=self::routine($events,$s,$terminalLibraryText);if($routine)return $routine;
        if($terminalLibraryText!==null && ($finishEvent['event_type']??'')==='goal') {
            $team=preg_quote($s['acting_team_name'],'/');
            $terminalLibraryText=preg_replace('/^(?:TO+R|Tor|Treffer) für '.$team.'!\s*/u','',$terminalLibraryText);
        }
        if($terminalLibraryText!==null && ($finishEvent['event_type']??'')==='goal'
            && (in_array($finishEvent['flags']['finish_type']??'',array('header','head'),true)
                ? !preg_match('/Kopf|köpft/iu',$terminalLibraryText)
                : !preg_match('/Kopf|köpft|schießt|schiesst|Schuss|schließt|schliesst|zieht[^.!?]*ab|vollendet|Volley|trifft|netzt|versenkt|schiebt|hämmert|knallt|drischt|schlenzt|lupft|spitzelt|drückt|verwertet/iu',$terminalLibraryText))) {
            $scorer=self::person($finishEvent,'scorer')?:self::person($finishEvent,'shooter');
            $finish=$finishEvent['flags']['finish_type']??'';
            $distance=(int)($finishEvent['flags']['shot_distance_m']??0);
            $terminalLibraryText=$scorer.(in_array($finish,array('header','head'),true)?' köpft':' schließt').
                ($distance>0?' aus '.$distance.' Metern':'').(in_array($finish,array('header','head'),true)?'. ':' ab. ').$terminalLibraryText;
        }
        // Routine possession may be summarised; decisive sequences always keep
        // the actual build-up, opponents and resolution in the detailed path.
        $major=array('goal','shot','penalty','foul','injury','corner','free_kick','var_review','goal_line_review','yellow_card','red_card','second_yellow_card','duel_ball_won','dribble_completed','one_vs_one','sprint_duel','second_ball');
        $important=false;$passes=0;$participants=array();
        foreach($events as $event) {
            if(in_array($event['event_type'],$major,true))$important=true;
            if(self::isPass($event)) {
                $passes++;foreach(array('passer','receiver') as $role)if(!empty($event['roles'][$role]['name']))
                    $participants[(int)$event['roles'][$role]['id']]=$event['roles'][$role]['name'];
            }
        }
        if(!$important && $passes>=5 && count($participants)>=3 && $finishEvent) {
            $names=self::shortRoute(array_values($participants));
            $opening=(int)$s['event_id']%2===0?$s['acting_team_name'].' kombiniert über '.$names.'.':
                'Der Ball läuft durch mehrere Stationen bei '.$s['acting_team_name'].': '.$names.' sind an der Passfolge beteiligt.';
            $ending=$terminalLibraryText??TickerV21SceneComposer::clause($finishEvent,$s);
            $text=$opening.' '.$ending;
            $headline=self::sceneHeadline($s,$events,$finishEvent,false);
            if($headline!==''){$text='<strong>'.$headline.'</strong>'."\n".$text;}
            return array('text'=>$text,'event_ids'=>array_column($events,'event_id'),
                'structure'=>'routine_possession_summary','condensed_action_ids'=>array_column($events,'event_id'),'headline'=>$headline);
        }
        if($terminalLibraryText!==null && ($finishEvent['event_type']??'')==='goal'
            && ($finishEvent['flags']['finish_type']??'')==='distance' && !empty($finishEvent['flags']['shot_distance_m'])) {
            $distance=(int)$finishEvent['flags']['shot_distance_m'];
            if(!preg_match('/\b'.$distance.'\s*(?:Metern?|m\b)/u',$terminalLibraryText))
                $terminalLibraryText=(self::person($finishEvent,'scorer')?:self::person($finishEvent,'shooter')).
                    ' zieht aus '.$distance.' Metern ab – '.$terminalLibraryText;
        }
        while($i<$count) {
            $e=$events[$i];$next=$events[$i+1]??null;
            if(!empty($e['flags']['sliding_tackle_resolution']) && in_array($e['event_type'],array('duel_ball_won','defensive_action'),true)) {
                // The resolved sliding action cannot disappear in a generic
                // "wins the ball and passes" compression.
                $parts[]=TickerV21SceneComposer::clause($e,$s);$ids[]=$e['event_id'];
                if($i===$count-1 && $terminalLibraryText!==null){$terminalLibraryText=null;$libraryRetained=false;}
                $i++;continue;
            }
            if($next && in_array($e['event_type'],array('pass_completed','pass_intercepted'),true)
                && $next['event_type']==='sprint_duel' && ($next['flags']['race_resolution']['kind']??'')==='through_pass'
                && (int)($next['flags']['race_resolution']['pass_event_id']??0)===(int)$e['event_id']) {
                $passer=self::person($e,'passer');$runner=self::person($next,'runner');$pursuer=self::person($next,'pursuer');$winner=self::person($next,'winner');
                $raceLine=$i+1===$count-1 && $terminalLibraryText!==null?$terminalLibraryText:
                    $runner.' und '.$pursuer.' liefern sich ein Laufduell.';
                $raceLine=preg_replace('/^(?:Nach dem Steilpass gehen beide Spieler zum Ball\.|Nach dem Steilpass geht es um den Ball\.|Ein Steilpass leitet das Laufduell ein\.)\s*/u','',$raceLine);
                if(!preg_match('/erreicht|zuerst am Ball|gewinnt[^.!?]*(?:Laufduell|Sprintduell)/iu',$raceLine))$raceLine=rtrim($raceLine,'.').' – '.$winner.' erreicht den Ball zuerst.';
                $parts[]=$passer.' spielt einen Steilpass auf '.$runner.'. '.$raceLine;
                $ids[]=$e['event_id'];$ids[]=$next['event_id'];$i+=2;continue;
            }
            if($e['event_type']==='pass_intercepted' && $next && $next['event_type']==='goalkeeper_control'
                && $next['outcome']==='caught' && $i+1===$count-1 && $terminalLibraryText!==null
                && (int)($next['flags']['v21_cause_event_id']??0)===(int)$e['event_id']
                && self::person($e,'passer')!=='' && mb_stripos($terminalLibraryText,self::person($e,'passer'))!==false
                && self::person($next,'goalkeeper')!=='' && mb_stripos($terminalLibraryText,self::person($next,'goalkeeper'))!==false) {
                $ids[]=$e['event_id'];$i++;continue;
            }
            // A proven technical action must survive generic duel compression, but avoid 3x duplicate sentences in the same scene.
            if($e['event_type']==='dribble_completed' && !in_array((int)$e['event_id'],$libraryCovers,true)) {
                $winner = self::person($e, 'winner') ?: self::person($e, 'actor');
                $loser = self::person($e, 'loser') ?: self::person($e, 'opponent');
                $winnerId = (int)($e['roles']['winner']['id'] ?? $e['roles']['actor']['id'] ?? 0);
                
                // Check if following events are additional dribbles or carries by the SAME player
                $j = $i + 1;
                $opponents = array();
                if($loser) $opponents[] = $loser;
                $carryZones = array($e['zone']);
                $subIds = array($e['event_id']);
                
                while($j < $count) {
                    $cand = $events[$j];
                    if(in_array((int)$cand['event_id'], $libraryCovers, true)) break;
                    $candActorId = (int)($cand['roles']['winner']['id'] ?? $cand['roles']['actor']['id'] ?? 0);
                    if($candActorId !== $winnerId || $cand['team_id'] !== $e['team_id']) break;
                    
                    if($cand['event_type'] === 'ball_carry') {
                        $carryZones[] = $cand['zone'];
                        $subIds[] = $cand['event_id'];
                        $j++;
                    } elseif($cand['event_type'] === 'dribble_completed' || $cand['event_type'] === 'duel_ball_won') {
                        $cLoser = self::person($cand, 'loser') ?: self::person($cand, 'opponent');
                        if($cLoser && !in_array($cLoser, $opponents, true)) {
                            $opponents[] = $cLoser;
                        }
                        $subIds[] = $cand['event_id'];
                        $j++;
                    } else {
                        break;
                    }
                }
                
                if($j > $i + 1) {
                    // We condensed multiple consecutive dribble/carry events into ONE strong progressive sentence!
                    $uniqOpponents = array_values(array_unique($opponents));
                    $oppText = implode(' und ', $uniqOpponents);
                    $lastZone = end($carryZones);
                    $where = FootballSpatialLanguage::zone($lastZone ?: $e['zone']);
                    
                    if(count($uniqOpponents) >= 2) {
                        $parts[] = self::choose(array(
                            $winner.' setzt sich mit einer starken Einzelleistung gegen '.$oppText.' durch und treibt den Ball '.$where.' nach vorne.',
                            $winner.' behauptet das Leder glänzend gegen '.$oppText.' und marschiert '.$where.' weiter.',
                            $winner.' lässt '.$oppText.' mit geschickten Körpertäuschungen aussteigen und stößt '.$where.' vor.',
                            $winner.' behauptet sich couragiert gegen '.$oppText.' und leitet den nächsten Vorstoß '.$where.' ein.',
                            $winner.' zieht mit hohem Tempo an '.$oppText.' vorbei und öffnet so den Raum '.$where.'.',
                            $winner.' behält in der Drucksituation die Ruhe gegen '.$oppText.' und setzt '.$where.' Akzente.',
                        ), $e, $s, 'multi_dribble_success');
                    } else {
                        $firstOpp = !empty($uniqOpponents) ? reset($uniqOpponents) : 'seinen Gegenspieler';
                        $parts[] = self::choose(array(
                            $winner.' setzt sich mit einem schnellen Richtungswechsel gegen '.$firstOpp.' durch und führt den Ball '.$where.' weiter.',
                            $winner.' behauptet den Ball geschickt gegen '.$firstOpp.' und treibt das Spiel '.$where.' an.',
                            $winner.' lässt '.$firstOpp.' im Dribbling geschickt stehen und zieht '.$where.' auf.',
                            $winner.' schüttelt '.$firstOpp.' mit einer geschickten Körpertäuschung ab und marschiert '.$where.' vor.',
                            $winner.' gewinnt das direkte Duell gegen '.$firstOpp.', nimmt Tempo auf und treibt den Ball '.$where.' nach vorne.',
                            $winner.' schirmt den Ball stark gegen '.$firstOpp.' ab und verlagert das Geschehen '.$where.'.',
                            $winner.' lässt '.$firstOpp.' mit einem schnellen Antritt ins Leere laufen und verschafft sich '.$where.' Raum.',
                            $winner.' entwischt '.$firstOpp.' mit einer flinken Drehung und kurbelt die Offensive '.$where.' an.',
                        ), $e, $s, 'condensed_dribble_success');
                    }
                    $ids = array_merge($ids, $subIds);
                    $i = $j;
                    continue;
                }
                
                if(!empty($e['flags']['after_trick'])) {
                    $parts[] = TickerV21SceneComposer::clause($e, $s);
                    $ids[] = $e['event_id'];
                    $i++;
                    continue;
                }
            }
            if($e['event_type']==='ball_carry' && !empty($e['roles']['actor']['id'])) {
                $j=$i+1;
                while($j<$count && $events[$j]['event_type']==='ball_carry'
                    && $events[$j]['team_id']===$e['team_id'] && $events[$j]['zone']===$e['zone']
                    && (int)($events[$j]['roles']['actor']['id']??0)===(int)$e['roles']['actor']['id'])$j++;
                if($j>$i+1) {
                    $parts[]=TickerV21SceneComposer::clause($events[$j-1],$s);
                    foreach(array_slice($events,$i,$j-$i) as $carry)$ids[]=$carry['event_id'];
                    $i=$j;continue;
                }
            }
            if($e['event_type']==='goalkeeper_control' && $e['outcome']==='caught' && $next && self::isPass($next)
                && (int)($e['roles']['goalkeeper']['id']??0)===(int)($next['roles']['passer']['id']??0)) {
                $ids[]=$e['event_id'];$i++;continue;
            }
            $restart=$events[$i+2]??null;
            if($e['event_type']==='defensive_action' && $e['outcome']==='pass_deflected'
                && $next && $next['event_type']==='pass_out' && !empty($next['flags']['defensive_clearance'])
                && $restart && $restart['event_type']==='throw_in') {
                $team=(int)$restart['team_id']===(int)$s['acting_team_id']?$s['acting_team_name']:$s['opponent_team_name'];
                $incoming=($e['flags']['assist_type']??'')==='throw_in'?'Einwurf':'Zuspiel';
                $delivery=$events[$i+3]??null;
                $thrower=self::person($restart,'actor')?:self::person($restart,'passer');
                $throwerId=(int)($restart['roles']['actor']['id']??$restart['roles']['passer']['id']??0);
                if($delivery && self::isPass($delivery) && ($delivery['flags']['assist_type']??'')==='throw_in'
                    && $throwerId>0 && (int)($delivery['roles']['passer']['id']??0)===$throwerId
                    && self::person($delivery,'receiver')!=='' && $delivery['team_id']===$restart['team_id']) {
                    $defender=self::person($e,'defender');$passer=self::person($e,'passer');$target=self::person($e,'receiver');
                    $receiver=self::person($delivery,'receiver');
                    $isHighPass = in_array($e['flags']['assist_type']??'', array('cross','cross_high','cross_low','through_ball','through_pass'), true) || ($e['flags']['ball_height']??'')==='high';
                    $clearVariants = $isHighPass ? array(
                        $defender.' steigt hoch und köpft die Hereingabe von '.$passer.' vor '.$target.' ins Seitenaus',
                        $defender.' klärt den langen Ball von '.$passer.' per Kopf über die Seitenlinie',
                        $defender.' ist vor '.$target.' mit dem Kopf zur Stelle und bereinigt ins Aus',
                    ) : array(
                        $defender.' klärt das Zuspiel von '.$passer.' vor '.$target.' resolut ins Seitenaus',
                        $passer.' spielt den Steilpass auf '.$target.', aber '.$defender.' passt auf und grätscht den Ball sauber ins Seitenaus',
                        $defender.' bekommt den Fuß vor '.$target.' noch dazwischen und befördert das Leder ins Seitenaus',
                    );
                    $clearance = $clearVariants[abs((int)crc32($defender.$passer.$target)) % count($clearVariants)];
                    $parts[]=self::choose(array(
                        $clearance.'. '.$team.' setzt mit einem Einwurf von '.$thrower.' auf '.$receiver.' fort.',
                        'Das '.($incoming==='Einwurf'?'eingeworfene Zuspiel':'Zuspiel').' von '.$passer.' erreicht '.$target.' nicht: '.$defender.' klärt ins Seitenaus. Den folgenden Einwurf bringt '.$thrower.' für '.$team.' zu '.$receiver.'.',
                        $clearance.' – Einwurf für '.$team.'. '.$receiver.' erhält den Ball von '.$thrower.'.',
                    ),$e,$s,'clearance_throw_delivery');
                    $ids=array_merge($ids,array($e['event_id'],$next['event_id'],$restart['event_id'],$delivery['event_id']));$i+=4;continue;
                }
                $parts[]=self::person($e,'defender').' klärt '.($incoming==='Einwurf'?'den ':'das ').$incoming.' von '.self::person($e,'passer').' vor '.self::person($e,'receiver').
                    ' ins Seitenaus. Den Einwurf für '.$team.' übernimmt '.(self::person($restart,'actor')?:self::person($restart,'passer')).'.';
                $ids=array_merge($ids,array($e['event_id'],$next['event_id'],$restart['event_id']));$i+=3;continue;
            }
            if($i<$count-1 && in_array((int)$e['event_id'],$libraryCovers,true)) {
                $ids[]=$e['event_id'];$i++;continue;
            }
            $nextCovered=$next && in_array((int)$next['event_id'],$libraryCovers,true);
            // Category 2: Interception with follow-up counter/transition
            if ($e['event_type'] === 'pass_intercepted' && $next && !$nextCovered && self::isPass($next) && !self::keeperPass($next)) {
                $interceptor = self::person($e, 'interceptor') ?: self::person($e, 'defender') ?: self::person($e, 'actor');
                $passer = self::person($e, 'passer');
                $target = self::person($e, 'receiver');
                $teammate = self::person($next, 'receiver');
                if ($interceptor && $passer && $target && $teammate) {
                    $isLong = in_array($e['event_type'], array('long_pass_completed'), true)
                        || in_array($e['flags']['assist_type'] ?? '', array('cross','cross_high','cross_low','through_ball','through_pass'), true)
                        || ($e['flags']['ball_height'] ?? '') === 'high';
                    $variants = $isLong ? array(
                        'Langer Ball von '.$passer.' auf '.$target.', doch '.$interceptor.' gewinnt das Kopfballduell und legt auf '.$teammate.' ab. Der schaltet sofort um und leitet den Gegenangriff ein.',
                        $passer.' schlägt einen hohen Ball in Richtung '.$target.', aber '.$interceptor.' steigt hoch und köpft die Kugel zu '.$teammate.'.',
                        $passer.' steckt auf '.$target.' durch, aber '.$interceptor.' liest die Situation früh, fängt den Pass ab und bedient '.$teammate.'.',
                        'Flanke von '.$passer.', doch '.$interceptor.' klärt per Kopf. Der Ball landet bei '.$teammate.', der sofort umschaltet.',
                    ) : array(
                        $passer.' will '.$target.' anspielen, doch '.$interceptor.' antizipiert das Zuspiel glänzend und leitet direkt weiter zu '.$teammate.'.',
                        'Ein riskanter Pass von '.$passer.': '.$interceptor.' geht dazwischen, erobert das Leder und schickt '.$teammate.'.',
                        $interceptor.' stellt den Passweg von '.$passer.' auf '.$target.' geschickt zu und kombiniert mit '.$teammate.'.',
                    );
                    $parts[] = self::choose($variants, $e, $s, 'intercept_and_counter');
                    $ids[] = $e['event_id']; $ids[] = $next['event_id']; $i += 2; continue;
                }
            }
            if ($e['event_type'] === 'pass_intercepted' && $next && $next['event_type'] === 'second_ball') {
                $interceptor = self::person($e, 'interceptor') ?: self::person($e, 'defender');
                $passer = self::person($e, 'passer');
                $target = self::person($e, 'receiver');
                $winner = self::person($next, 'winner');
                if ($interceptor && $target && $winner) {
                    $parts[] = 'Hoher Ball von '.$passer.' auf '.$target.', doch '.$interceptor.' klärt per Kopf. Den zweiten Ball sichert sich '.$winner.'!';
                    $ids[] = $e['event_id']; $ids[] = $next['event_id']; $i += 2; continue;
                }
            }
            // Preserve the complete receiver order, but narrate circulation as
            // a passage rather than repeating the same verb after each touch.
            if(self::isPass($e) && !self::keeperPass($e) && !self::cross($e) && ($e['flags']['assist_type']??'')!=='throw_in') {
                $run=array($e);$j=$i+1;
                while($j<$count && count($run)<6) {
                    $candidate=$events[$j];$previous=end($run);
                    if(!self::isPass($candidate) || self::keeperPass($candidate) || self::cross($candidate)
                        || ($candidate['flags']['assist_type']??'')==='throw_in'
                        || in_array((int)$candidate['event_id'],$libraryCovers,true)
                        || (int)($previous['roles']['receiver']['id']??0)!==(int)($candidate['roles']['passer']['id']??0)
                        || $candidate['team_id']!==$e['team_id'])break;
                    $run[]=$candidate;$j++;
                }
                if(count($run)>=3) {
                    $first=array_shift($run);$a=self::person($first,'passer');$b=self::person($first,'receiver');
                    $receivers=array_map(function($pass){return self::person($pass,'receiver');},$run);
                    $lastReceiver=array_pop($receivers);
                    $lastPass=end($run);$lastPasser=self::person($lastPass,'passer');
                    $returnsToOrigin=(int)($first['roles']['passer']['id']??0)===(int)($lastPass['roles']['passer']['id']??-1);
                    // Add zone info for the last pass to convey spatial progress
                    $finalZone = FootballSpatialLanguage::zone($lastPass['zone']??'');
                    $zoneClause = $finalZone ? ' '.$finalZone : '';
                    $variants=$returnsToOrigin?array(
                        'Der Ball kommt wieder zu '.$a.', der '.$lastReceiver.' anspielt.',
                        $lastReceiver.' erhält nach der Ballzirkulation das Zuspiel von '.$lastPasser.'.',
                        'Am Ende der Passfolge spielt '.$lastPasser.' den Ball zu '.$lastReceiver.'.',
                    ):array(
                        'Nach mehreren Zuspielen bringt '.$lastPasser.' den Ball'.$zoneClause.' zu '.$lastReceiver.'.',
                        $lastReceiver.' erhält das Zuspiel von '.$lastPasser.$zoneClause.'.',
                        $lastPasser.' setzt die Aktion fort und findet '.$lastReceiver.$zoneClause.'.',
                        $a.' setzt ein und über mehrere Stationen landet der Ball'.$zoneClause.' bei '.$lastReceiver.'.',
                    );
                    $parts[]=self::choose($variants,$first,$s,'resolved_pass_route');
                    $ids[]=$first['event_id'];foreach($run as $pass)$ids[]=$pass['event_id'];
                    $i=$j;continue;
                }
            }
            // Several resolved duels by the SAME ball carrier form a sequence,
            // not several repetitions of the same sentence pattern.
            $duelTypes=array('duel_ball_won','dribble_completed','one_vs_one');
            $isCardEnding = in_array($last['event_type'] ?? '', array('yellow_card','red_card','second_yellow_card'), true);
            $cardOffenderId = $isCardEnding ? (int)($last['roles']['offender']['id'] ?? $last['roles']['actor']['id'] ?? 0) : 0;
            $duelInvolvesCardOffender = !$isCardEnding || ($cardOffenderId > 0 && ((int)($e['roles']['winner']['id'] ?? 0) === $cardOffenderId || (int)($e['roles']['loser']['id'] ?? 0) === $cardOffenderId));
            if(in_array($e['event_type'],$duelTypes,true) && !empty($e['roles']['winner']['id']) && $duelInvolvesCardOffender) {
                $j=$i;$opponents=array();$duelIds=array();$carryCount=0;$endZone=$e['zone'];
                while($j<$count && $j<$i+8) {
                    $d=$events[$j];
                    if(in_array((int)$d['event_id'],$libraryCovers,true))break;
                    if($d['event_type']==='ball_carry' && (int)($d['roles']['actor']['id']??0)===(int)$e['roles']['winner']['id']
                        && $d['team_id']===$e['team_id']) {
                        $carryCount++;$endZone=$d['zone'];$duelIds[]=$d['event_id'];$j++;continue;
                    }
                    if(!in_array($d['event_type'],$duelTypes,true) || (int)($d['roles']['winner']['id']??0)!==(int)$e['roles']['winner']['id']
                        || $d['team_id']!==$e['team_id'])break;
                    $loser=self::person($d,'loser')?:self::person($d,'opponent');if(!$loser)break;
                    $opponents[]=array('name'=>$loser,'id'=>(int)($d['roles']['loser']['id']??$d['roles']['opponent']['id']??0));
                    $duelIds[]=$d['event_id'];$j++;
                }
                if(count($opponents)>=2 || (count($opponents)===1 && $carryCount>0)) {
                    $winner=self::person($e,'winner');
                    $where=FootballSpatialLanguage::zone($e['zone']??'');
                    // Repeated contact with one opponent is not several distinct opponents.
                    // Preserve the recorded order and every event ID, but group consecutive names.
                    $groups=array();foreach($opponents as $opponent) {
                        $key=$opponent['id']?:$opponent['name'];
                        if(isset($groups[$key]))$groups[$key]['count']++;
                        else $groups[$key]=array('name'=>$opponent['name'],'id'=>$opponent['id'],'count'=>1);
                    }$groups=array_values($groups);
                    $first=array_shift($groups);
                    $variant=(int)$e['event_id']%3;
                    if($e['event_type']==='duel_ball_won')$line=$variant===0?$winner.' nimmt '.$first['name'].' '.$where.' den Ball ab':$winner.' erobert '.$where.' den Ball gegen '.$first['name'];
                    else $line=$variant===0?'Gegen '.$first['name'].' hält '.$winner.' '.$where.' den Ball':$winner.' setzt sich '.$where.' gegen '.$first['name'].' durch';
                    $repeated=$first['count']>1;
                    $following=array();foreach($groups as $group){$following[]=$group['name'];$repeated=$repeated || $group['count']>1;}
                    if($following)$line.=' und behauptet sich auch gegen '.self::listNames($following);
                    if($repeated)$line.='. Auch bei weiteren Zweikämpfen mit '.self::listNames(array_values(array_unique(array_column($opponents,'name')))).' bleibt '.$winner.' am Ball';
                    if($endZone!==$e['zone']) {
                        $destination=FootballSpatialLanguage::zone($endZone);
                        if($destination)$line.='. '.$winner.' führt den Ball nun '.$destination;
                    }
                    $after=$events[$j]??null;
                    if($after && !in_array((int)$after['event_id'],$libraryCovers,true) && self::isPass($after) && !self::keeperPass($after)
                        && (int)($after['roles']['passer']['id']??0)===(int)$e['roles']['winner']['id'] && $after['team_id']===$e['team_id']) {
                        $line.='. '.$winner.' '.self::passWords($after);$duelIds[]=$after['event_id'];$j++;
                    }
                    $parts[]=$line.'.';
                    $ids=array_merge($ids,$duelIds);$i=$j;continue;
                }
            }
            if(in_array($e['event_type'],array('duel_ball_won','dribble_completed','one_vs_one'),true) && $next && !$nextCovered && self::isPass($next) && !self::keeperPass($next)
                && (int)($e['roles']['winner']['id']??0)>0
                && (int)$e['roles']['winner']['id']===(int)($next['roles']['passer']['id']??0)
                && (int)$e['team_id']===(int)$next['team_id']) {
                $winner=self::person($e,'winner');$loser=self::person($e,'loser')?:self::person($e,'opponent');
                if($winner && $loser && self::person($next,'receiver')) {
                    $where=FootballSpatialLanguage::zone($e['zone']??'');
                    if($e['event_type']==='duel_ball_won') {
                        $rec = self::person($next, 'receiver');
                        $parts[]=self::choose(array(
                            $winner.' nimmt '.$loser.' '.$where.' den Ball ab und '.self::passWords($next).'.',
                            'Ballgewinn '.$where.': '.$winner.' setzt sich gegen '.$loser.' durch und bedient sofort '.$rec.'.',
                            $loser.' verliert den Ball '.$where.' an '.$winner.'. Der leitet direkt weiter zu '.$rec.'.',
                            'Gegen '.$loser.' gewinnt '.$winner.' '.$where.' den Ball und spielt auf '.$rec.'.',
                            'Robuster Körpereinsatz von '.$winner.' gegen '.$loser.' – die Kugel prallt zu '.$rec.'.',
                            $winner.' stellt geschickt den Körper rein, erobert das Leder von '.$loser.' und findet '.$rec.'.',
                            $winner.' trennt '.$loser.' mit einer sauberen Grätsche vom Ball! Die Kugel landet bei '.$rec.', der sofort umschaltet.',
                            $winner.' geht energisch dazwischen, spitzelt '.$loser.' den Ball vom Fuß und legt auf '.$rec.' ab.',
                        ),$e,$s,'recovery_pass');
                    }
                    else $parts[]='Gegen '.$loser.' behält '.$winner.' '.$where.' den Ball. '.$winner.' '.self::passWords($next).'.';
                    $ids[]=$e['event_id'];$ids[]=$next['event_id'];$i+=2;continue;
                }
            }
            // Compress two genuinely connected passes, without inventing tempo or one-touch play.
            if(self::isPass($e) && !self::keeperPass($e) && $next && !$nextCovered && self::isPass($next) && !self::keeperPass($next)
                && !empty($e['roles']['receiver']['id'])
                && (int)$e['roles']['receiver']['id']===(int)($next['roles']['passer']['id']??0)
                && (int)$e['team_id']===(int)$next['team_id']
                // Three or more connected passes use the dedicated compact
                // route below, rather than consuming only their first pair.
                && !(isset($events[$i+2]) && self::isPass($events[$i+2]) && !self::keeperPass($events[$i+2])
                    && (int)($next['roles']['receiver']['id']??0)>0
                    && (int)($next['roles']['receiver']['id']??0)===(int)($events[$i+2]['roles']['passer']['id']??0)
                    && (int)($next['team_id']??0)===(int)($events[$i+2]['team_id']??0))) {
                $a=self::person($e,'passer');$b=self::person($e,'receiver');
                if($a && $b && self::person($next,'receiver')) {
                    if(self::cross($next)) {
                        $from=($next['zone']??'')==='AR'?' von rechts':((($next['zone']??'')==='AL')?' von links':'');
                        $parts[]=$a.' spielt '.$b.' an, dessen Flanke'.$from.' '.self::person($next,'receiver').' erreicht.';
                    } elseif($e['event_type']==='pass_completed' && $next['event_type']==='pass_completed'
                        && !in_array($e['flags']['assist_type']??'',array('through_ball','through_pass'),true)
                        && !in_array($next['flags']['assist_type']??'',array('through_ball','through_pass'),true)
                        && !self::cross($e)) {
                        $c=self::person($next,'receiver');
                        $zoneA = FootballSpatialLanguage::zone($e['zone']??'');
                        $zoneB = FootballSpatialLanguage::zone($next['zone']??'');
                        if($c===$a)$parts[]=$a.' bezieht '.$b.' ein und erhält den Ball zurück.';
                        else {
                            // Richer spatial variants instead of three robot sentences
                            $zonePhrase = ($zoneB && $zoneB !== $zoneA) ? ' ' . $zoneB : '';
                            $variants = array(
                                $b . ' setzt das Spiel fort und spielt' . $zonePhrase . ' auf ' . $c . '.',
                                $b . ' leitet den Ball' . $zonePhrase . ' weiter zu ' . $c . '.',
                                $a . ' spielt ' . $b . ' an; der kombiniert' . $zonePhrase . ' mit ' . $c . '.',
                                'Über ' . $a . ' und ' . $b . ' gelangt der Ball' . $zonePhrase . ' zu ' . $c . '.',
                                $b . ' verlagert das Spiel' . $zonePhrase . ' auf ' . $c . '.',
                            );
                            $parts[]=self::choose($variants,$e,$s,'connected_passes');
                        }
                    } else $parts[]=$a.' spielt '.$b.' an; der '.self::passWords($next).'.';
                    $ids[]=$e['event_id'];$ids[]=$next['event_id'];$i+=2;continue;
                }
            }
            // Several linked routine passes are engine facts, but naming every
            // station turns an attack into a database protocol.  Keep the
            // documented first and last station; the following recorded event
            // still supplies the actual outcome (shot, loss, restart, ...).
            if(self::isPass($e) && !self::keeperPass($e)) {
                $run=array($e);$j=$i;
                while(isset($events[$j+1]) && self::isPass($events[$j+1]) && !self::keeperPass($events[$j+1])
                    && (int)($events[$j]['roles']['receiver']['id']??0)>0
                    && (int)($events[$j]['roles']['receiver']['id']??0)===(int)($events[$j+1]['roles']['passer']['id']??0)
                    && (int)($events[$j]['team_id']??0)===(int)($events[$j+1]['team_id']??0)) {
                    $j++;$run[]=$events[$j];
                }
                if(count($run)>=3) {
                    $first=$run[0];$final=end($run);$from=self::person($first,'passer');$to=self::person($final,'receiver');
                    if($from && $to) {
                        $zoneFrom = FootballSpatialLanguage::zone($first['zone']??'');
                        $zoneTo   = FootballSpatialLanguage::zone($final['zone']??'');
                        $movement = ($zoneTo && $zoneFrom && $zoneTo !== $zoneFrom) ? ' weiter '.$zoneTo : '';
                        $variants=$from===$to?array(
                            $to.' bleibt nach einer Passfolge am Ball.',
                            'Über mehrere gesicherte Zuspiele gelangt der Ball wieder zu '.$to.'.',
                        ):array(
                            $from.' eröffnet die Passfolge; schließlich übernimmt '.$to.' den Ball'.$movement.'.',
                            'Über mehrere gesicherte Zuspiele gelangt der Ball von '.$from.' zu '.$to.$movement.'.',
                            $to.' kommt nach einer Passfolge von '.$from.' wieder an den Ball'.$movement.'.',
                            $from.' leitet ein und der Ball läuft über mehrere Stationen'.$movement.' zu '.$to.'.',
                        );
                        $parts[]=self::choose($variants,$final,$s,'condensed_pass_run');
                        foreach($run as $pass)$ids[]=$pass['event_id'];
                        $i=$j+1;continue;
                    }
                }
            }
            // Un-silence goal kicks and throw-ins when followed by action
            if($e['event_type']==='goal_kick') {
                $keeper = self::person($e, 'actor') ?: self::person($e, 'goalkeeper');
                if(!$keeper || $keeper==='Torwart') {
                    $team = (int)$e['team_id'] === (int)$s['acting_team_id'] ? $s['acting_team'] : $s['opponent_team'];
                    $keeper = $team['keeper'] ?? 'Der Torwart';
                }
                if($next && self::isPass($next)) {
                    $receiver = self::person($next, 'receiver');
                    $isLong = !empty($next['flags']['pass_style']) && in_array($next['flags']['pass_style'], array('long', 'clearance', 'high'), true);
                    if($isLong) {
                        $parts[] = self::choose(array(
                            $keeper.' schlägt den Abstoß weit nach vorne über die Mittellinie.',
                            'Abstoß für '.self::teamName($e, $s).': '.$keeper.' schlägt die Kugel lang in die gegnerische Hälfte.',
                            $keeper.' befördert den Ball per weitem Abstoß nach vorne.',
                            $keeper.' nimmt Maß und befördert den Abstoß tief in die gegnerische Hälfte.',
                        ), $e, $s, 'goal_kick_long');
                    } else {
                        $parts[] = self::choose(array(
                            $keeper.' führt den Abstoß kurz auf '.$receiver.' aus. Der Spielaufbau beginnt.',
                            'Kurzer Abstoß von '.$keeper.' auf '.$receiver.', der das Spiel von hinten aufbaut.',
                            $keeper.' eröffnet mit einem flachen Zuspiel auf '.$receiver.', der den Angriff vorbereitet.',
                            $keeper.' rollt den Ball kurz zu '.$receiver.' und leitet die nächste Ballstafette ein.',
                        ), $e, $s, 'goal_kick_short');
                    }
                    $ids[] = $e['event_id'];
                    $ids[] = $next['event_id'];
                    $i += 2;
                    continue;
                } else {
                    $parts[] = self::choose(array(
                        $keeper.' führt den Abstoß aus.',
                        'Abstoß von '.$keeper.'.',
                        $keeper.' legt sich die Kugel im Fünfmeterraum zurecht und schlägt ab.',
                    ), $e, $s, 'goal_kick_standalone');
                    $ids[] = $e['event_id'];
                    $i++;
                    continue;
                }
            }
            if($e['event_type']==='throw_in' && $next && self::isPass($next)) {
                $taker = self::person($next, 'passer') ?: self::person($e, 'actor') ?: 'Der Einwurfspieler';
                $receiver = self::person($next, 'receiver');
                $zone = FootballSpatialLanguage::zone($e['zone'] ?? '');
                if($receiver) {
                    $parts[] = self::choose(array(
                        'Einwurf '.$zone.': '.$taker.' wirft den Ball zu '.$receiver.'.',
                        $taker.' führt den Einwurf '.$zone.' auf '.$receiver.' aus.',
                        $taker.' bedient '.$receiver.' per Einwurf an der Seitenlinie.',
                    ), $e, $s, 'throw_in_continuation');
                    $ids[] = $e['event_id'];
                    $ids[] = $next['event_id'];
                    $i += 2;
                    continue;
                }
            }
            if($i<$count-1 && in_array($e['event_type'],array('throw_in','goal_kick'),true)
                && empty($e['flags']['creates_chance'])) {$i++;continue;}
            $line=($i===$count-1 && $terminalLibraryText!==null)
                ?$terminalLibraryText:TickerV21SceneComposer::clause($e,$s);
            if($i===$count-1 && $terminalLibraryText!==null && $e['event_type']==='goal'
                && !empty($e['flags']['shot_flight']) && !preg_match('/Tormitte|Toreck|ins [^.!?]*Eck|in [^.!?]*Eck/iu',$line)) {
                $scorer=self::person($e,'scorer')?:self::person($e,'shooter');$target=FootballSpatialLanguage::target($e);
                $technique=array('curl'=>'mit einem Schlenzer','volley'=>'volley','half_volley'=>'per Halbvolley','direct'=>'per Direktabnahme',
                    'chip'=>'mit einem Lupfer','placed'=>'mit einem platzierten Schuss')[$e['flags']['finish_technique']??'']??'';
                $extra=$technique!=='' && mb_stripos($line,$technique)===false?' '.$technique:'';
                if(!empty($e['flags']['shot_distance_m']) && !preg_match('/\baus \d+ Metern/iu',$line))$extra.=' aus '.(int)$e['flags']['shot_distance_m'].' Metern';
                $changed=0;
                $line=preg_replace_callback('/'.preg_quote($scorer,'/').' (?:trifft|köpft|vollendet|netzt|versenkt|schiebt|hämmert|knallt)\b/u',
                    function($m)use($extra,$target){return $m[0].$extra.' '.$target;},$line,1,$changed);
                // Keep the rich DB library text even if its verb didn't match the narrow regex above.
            }
            if($i===$count-1 && $terminalLibraryText!==null
                && in_array($e['event_type'],array('foul','yellow_card','red_card','second_yellow_card','offside','var_review','goal_line_review','match_boundary'),true)) {
                // The typed clause carries offence, original/final decision,
                // cautions and restart. Library wording cannot replace it.
                $fact=TickerV21SceneComposer::clause($e,$s);
                $actor=self::person($e,'actor')?:self::person($e,'offender');
                $card=array('yellow_card'=>'Gelb','red_card'=>'Rot')[$e['event_type']]??null;
                $prefix=$actor.' sieht '.$card;
                $first=preg_split('/(?<=[!?])\s+|(?<!\d\.)(?<=\.)\s+/u',$line)[0];
                if($e['event_type']==='foul' && preg_match('/zu spät|ein Bein|Halten|Stoßen|Stossen|schubst|hält[^.!?]*fest|Grätsche|grätscht/iu',$line)) {
                    // A fully checked original may narrate this actual foul.
                    // Add its restart once if the original did not include it.
                    if(!preg_match('/Freistoß|Freistoss|Elfmeter/iu',$line))$line.=' '.(!empty($e['flags']['decision_incident']['penalty_area_fact'])?'Elfmeter.':'Freistoß.');
                } elseif(in_array($e['event_type'],array('foul','offside','var_review','goal_line_review'),true)) {
                    $line=$terminalLibraryText ?? $fact;
                    $libraryRetained=$terminalLibraryText!==null;
                } elseif($card && $actor!=='' && strpos($fact,$prefix)===0
                    && mb_stripos($first,$actor)!==false && mb_stripos($first,$card)!==false) {
                    $line=$terminalLibraryText ?? ($first.' '.$explanation);
                    $libraryRetained=true;
                } elseif(in_array($e['event_type'],array('yellow_card','red_card','second_yellow_card'),true)) {
                    $hasSpecificCause = !empty($e['flags']['decision_incident']['card_offence'])
                        || ($e['event_type'] === 'second_yellow_card' && !empty($e['flags']['card_history']['prior_cautions']));
                    $libraryExplainsCause = $terminalLibraryText !== null
                        && preg_match('/Handspiel|Abstand|taktisch|Rudelbildung|Reklamieren|Protest|verwarnt|Tätlichkeit|Notbremse|Härte/iu', $terminalLibraryText);
                    if ($hasSpecificCause && !$libraryExplainsCause) {
                        $line = $fact;
                        $libraryRetained = false;
                    } else {
                        $line = $terminalLibraryText ?? $fact;
                        $libraryRetained = $terminalLibraryText !== null;
                    }
                } elseif($e['event_type']==='match_boundary' && $e['outcome']==='stoppage_time') {
                    $line=$fact;$libraryRetained=false;$duration=(int)($e['flags']['added_minutes']??0);
                    foreach(preg_split('/(?<=[!?])\s+|(?<!\d\.)(?<=\.)\s+/u',$terminalLibraryText) as $sentence)
                        if($duration>0 && preg_match('/\b'.$duration.'\s+(?:zusätzliche[nr]?\s+)?Minuten?\b/u',$sentence)
                            && !preg_match('/entscheidend|letzten? Angriff|letzte entscheidende|vollständig nachholen/iu',$sentence)) {
                            $line=$sentence;$libraryRetained=true;break;
                        }
                } elseif($fact!=='' && $fact!==$line)$line=$line.' '.$fact;
            }
            if($line!==''){
                if($e['event_type']==='pass_out' && $parts && end($parts)===$line && preg_match('/^(.+) befördert den Ball über die Seitenlinie\.$/u',$line,$same))
                    $parts[count($parts)-1]=$same[1].' befördert den Ball zweimal über die Seitenlinie.';
                else $parts[]=$line;
                $ids[]=$e['event_id'];
            }$i++;
        }
        if(!$parts)return null;
        $last=end($events);$isGoal=($last['event_type']??'')==='goal';$encounterIntro='';
        if(in_array($last['event_type']??'',array('shot','goal'),true) && TickerV21SceneComposer::verifiedEncounter($s)) {
            $encounter=$s['flags']['spatial_encounter'];$a=$encounter['attackers'];$d=$encounter['defenders'];
            if(count($a)===4 && count($d)===2) {
                $encounterIntro='Beim Abschluss stehen '.implode(', ',array_column($a,'name')).' in diesem Spielfeldbereich '.implode(', ',array_column($d,'name')).
                    ' gegenüber – '.count($a).' gegen '.count($d).'. ';
            }
        }
        if($terminalLibraryText!==null) {
            $ending=array_pop($parts);
            if($last['event_type']==='substitution') {
                $outName=self::person($last,'sub_out');
                $inName=self::person($last,'sub_in');
                $libraryRetained=$outName!=='' && $inName!=='' && str_contains($ending,$outName) && str_contains($ending,$inName);
                $text=$libraryRetained?trim($ending):self::formatSubstitutionScene($last,$s,$encounterIntro);
            } elseif(in_array($last['event_type'],array('offside','injury','treatment','match_boundary'),true)) {
                $text=trim($encounterIntro.$ending);
            } elseif(in_array($last['event_type'],array('yellow_card','red_card','second_yellow_card','foul'),true)) {
                $leadIn = $parts ? (count($parts) > 1 ? implode(' ', array_slice($parts, -2)) : implode(' ', $parts)) : '';
                $text = trim(($leadIn !== '' ? $leadIn . ' ' : '') . $encounterIntro . $ending);
            } else {
                $hasRestartInScene=false;
                foreach($events as $sceneEvent) {
                    if(in_array($sceneEvent['event_type']??'',array('corner','throw_in','free_kick','indirect_free_kick'),true)) {$hasRestartInScene=true;break;}
                }
                $limit=($isGoal || $hasRestartInScene || ($last['flags']['chance_quality']??0)>=70)?2:1;
                $parts=array_slice($parts,-$limit);
                $text=trim(implode(' ',$parts).' '.$encounterIntro.$ending);
            }
            if($isGoal && $parts) {
                $buildUp=trim(implode(' ',$parts));
                $hasRestartOrigin=false;
                foreach($events as $sceneEvent)
                    if(in_array($sceneEvent['event_type']??'',array('corner','throw_in','free_kick','indirect_free_kick'),true)) {$hasRestartOrigin=true;break;}
                $text=$hasRestartOrigin
                    ?$buildUp."\n".$encounterIntro.$ending
                    :$buildUp."\n".$encounterIntro.$ending;
            } elseif(($last['event_type']??'')==='shot' && ($last['flags']['chance_quality']??0)>=70 && $parts)
                $text=trim(implode(' ',$parts))."\n".$encounterIntro.$ending;
            if($isGoal || (in_array($last['event_type'],array('penalty','free_kick'),true) && $last['outcome']==='goal' && empty($last['flags']['penalty_shootout']))) {
                $scorer=self::person($last,'scorer')?:self::person($last,'shooter');
                if(in_array($last['flags']['finish_type']??'',array('header','head'),true) && !preg_match('/Kopf|köpft/u',$text))
                    $text.=' '.$scorer.' vollendet per Kopf.';
                $score=$s['score']['home'].':'.$s['score']['away'];
                if(strpos($text,$score)===false)$text.=' Spielstand '.$score.'.';
            }
            $headline = self::sceneHeadline($s, $events, $last, $isGoal);
            if ($headline !== '') {
                $text = preg_replace('/^(?:<strong>[^<]+<\/strong>|TOOOR[^!]+!|Tor für[^!]+!|Treffer für[^!]+!|Große Chance[^!]+!)\s*/u', '', $text);
                $text = '<strong>' . $headline . '</strong>' . "\n" . $text;
            }
            return array('text'=>$text,'event_ids'=>$ids,'structure'=>'recorded_build_up_with_verified_library','library_retained'=>$libraryRetained,'headline'=>$headline);
        }
        if($isGoal && count($parts)>=1) {
            $scorer=self::person($last,'scorer')?:self::person($last,'shooter');$f=$last['flags']??array();
            if($scorer && ($f['finish_type']??$f['goal_flavor']??'')!=='own_goal') {
                array_pop($parts);$score=$s['score'];$before=$s['score_before']??null;
                $head=in_array($f['finish_type']??'',array('header','head'),true);
                $techniqueWords=array('curl'=>' trifft mit einem Schlenzer','volley'=>' trifft volley','half_volley'=>' trifft per Halbvolley',
                    'direct'=>' trifft per Direktabnahme','chip'=>' trifft mit einem Lupfer','placed'=>' trifft mit einem platzierten Schuss');
                $goalVerb=$techniqueWords[$f['finish_technique']??'']??($head?' trifft per Kopf':' trifft');
                $ending=$scorer.$goalVerb.' – '.$score['home'].':'.$score['away'].'!';
                if($before && $before['home']===$before['away'] && abs($score['home']-$score['away'])===1)
                    $ending=$scorer.$goalVerb.' und bringt '.$s['acting_team_name'].' in Führung – '.$score['home'].':'.$score['away'].'!';
                elseif($before && $before['home']!==$before['away'] && $score['home']===$score['away'])
                    $ending=$scorer.$goalVerb.' zum Ausgleich – '.$score['home'].':'.$score['away'].'!';
                $finishZone=FootballSpatialLanguage::shot($last);
                if($finishZone) {
                    $location=' '.$finishZone.(!empty($f['shot_distance_m'])?' aus '.(int)$f['shot_distance_m'].' Metern':'');
                    $verb=$head?' trifft per Kopf':' trifft';
                    $ending=preg_replace_callback('/'.preg_quote($scorer,'/').' (?:ist per Kopf zur Stelle|trifft per Kopf|trifft)/u',
                        function()use($scorer,$verb,$location){return $scorer.$verb.$location;},$ending,1);
                    if(($f['finish_type']??'')==='distance' && !isset($techniqueWords[$f['finish_technique']??'']))$ending=$scorer.' zieht'.$location.' ab und trifft – '.$score['home'].':'.$score['away'].'!';
                }
                $buildUp=trim(implode(' ',$parts));
                $target=FootballSpatialLanguage::target($last);
                if($target!=='' && !empty($f['shot_flight']['execution']['inside_goal_frame']))
                    $ending=$scorer.(!empty($f['direct_free_kick'])?' verwandelt den direkten Freistoß':($head?' köpft':$goalVerb)).
                        (!empty($f['shot_distance_m'])?' aus '.(int)$f['shot_distance_m'].' Metern':'').' '.$target.' – '.$score['home'].':'.$score['away'].'!';
                $hasRestartOrigin=false;
                foreach($events as $sceneEvent)
                    if(in_array($sceneEvent['event_type']??'',array('corner','throw_in','free_kick','indirect_free_kick'),true)) {$hasRestartOrigin=true;break;}
                $text=$hasRestartOrigin
                    ?trim($buildUp."\n".$encounterIntro.$ending)
                    :trim($buildUp.' '.$encounterIntro.$ending);
                $headline = self::sceneHeadline($s, $events, $last, true);
                if ($headline !== '') {
                    $text = preg_replace('/^(?:<strong>[^<]+<\/strong>|TOOOR[^!]+!|Tor für[^!]+!|Treffer für[^!]+!|Große Chance[^!]+!)\s*/u', '', $text);
                    $text = '<strong>' . $headline . '</strong>' . "\n" . $text;
                }
                return array('text'=>$text,'event_ids'=>$ids,'structure'=>'goal_with_recorded_build_up','headline'=>$headline);
            }
        }
        $structure=count($parts)>1?'connected_actions':'short_action';$ending=array_pop($parts);
        if($last['event_type']==='substitution') {
            $text=self::formatSubstitutionScene($last,$s,$encounterIntro);
        } else {
            $text = trim(implode(' ',$parts).' '.$encounterIntro.$ending);
        }
        $headline = self::sceneHeadline($s, $events, $last, false);
        if ($headline !== '') {
            $text = preg_replace('/^(?:<strong>[^<]+<\/strong>|TOOOR[^!]+!|Tor für[^!]+!|Treffer für[^!]+!|Große Chance[^!]+!)\s*/u', '', $text);
            $text = '<strong>' . $headline . '</strong>' . "\n" . $text;
        }
        return array('text'=>$text,'event_ids'=>$ids,'structure'=>$structure,'headline'=>$headline);
    }

    public static function sceneHeadline(array $s, array $events, array $last, $isGoal = false) {
        $type = $last['event_type'] ?? '';
        $subtype = $last['event_subtype'] ?? $last['outcome'] ?? '';
        $flags = $last['flags'] ?? array();
        $acting = $s['acting_team_name'] ?? '';
        $opp = $s['opponent_team_name'] ?? '';
        $score = ($s['score']['home'] ?? 0) . ':' . ($s['score']['away'] ?? 0);

        if ($type==='tactical_observation') return 'Taktik von '.$acting;
        // 1. Match boundaries
        if ($type === 'match_boundary') {
            if ($subtype === 'pre_match' || stripos($subtype, 'vorbericht') !== false) return 'SPIELVORBERICHT';
            if ($subtype === 'coin_toss' || $subtype === 'toss' || stripos($subtype, 'platzwahl') !== false) return 'PLATZWAHL';
            if ($subtype === 'kickoff' || ($last['outcome'] ?? '') === 'kickoff') {
                return (int)($s['minute'] ?? 0) > 40 ? 'ANPFIFF ZWEITE HALBZEIT!' : 'ANPFIFF!';
            }
            if ($subtype === 'kickoff_after_goal' || strpos($subtype, 'goal') !== false) return 'ANSTOSS NACH DEM TREFFER';
            if ($subtype === 'half_time' || ($last['outcome'] ?? '') === 'half_time') {
                return 'HALBZEIT!';
            }
            if ($subtype === 'full_time' || ($last['outcome'] ?? '') === 'full_time') {
                return 'ABPFIFF!';
            }
            if ($subtype === 'stoppage_time' || ($last['outcome'] ?? '') === 'stoppage_time') {
                $added = (int)($flags['added_minutes'] ?? 0);
                return $added > 0 ? $added . ' Minuten Nachspielzeit' : 'Nachspielzeit';
            }
            if ($subtype === 'extra_time') return 'VERLÄNGERUNG!';
            if ($subtype === 'penalty_shootout') return 'ELFMETERSCHIESSEN!';
            return 'SPIELPHASE';
        }

        // 2. Goal (mc_stadium_title + Torschütze/Vorlage meta already render the goal header cleanly)
        if ($isGoal || $type === 'goal') {
            return '';
        }

        // 3. VAR & GLT
        if ($type === 'goal_line_review') {
            return ($subtype === 'goal' || ($flags['goal_line_decision'] ?? '') === 'goal')
                ? 'Torlinientechnik: Ball hinter der Linie!'
                : 'Torlinientechnik: Kein Tor';
        }
        if ($type === 'var_review') {
            if ($subtype === 'checking') return 'VAR-Überprüfung läuft';
            if ($subtype === 'confirmed') return 'VAR: Treffer bestätigt!';
            if ($subtype === 'overturned') return 'VAR: Entscheidung zurückgenommen!';
            if ($subtype === 'penalty') return 'VAR: Elfmeter!';
            return 'VAR-Entscheidung';
        }

        // 4. Cards
        if ($type === 'red_card') {
            $p = self::person($last, 'offender') ?: self::person($last, 'actor');
            return 'Rote Karte' . ($p ? ' für ' . $p : '') . '!';
        }
        if ($type === 'second_yellow_card') {
            $p = self::person($last, 'offender') ?: self::person($last, 'actor');
            return 'Gelb-Rote Karte' . ($p ? ' für ' . $p : '') . '!';
        }
        if ($type === 'yellow_card') {
            $p = self::person($last, 'offender') ?: self::person($last, 'actor');
            $offence = (string)($last['flags']['card_offence'] ?? $last['flags']['offence'] ?? $subtype);
            if ($offence === 'foul_tactic' || !empty($flags['foul_tactic'])) {
                return 'Gelbe Karte (Taktisches Foul)' . ($p ? ' für ' . $p : '');
            }
            if ($offence === 'dissent' || !empty($flags['dissent'])) {
                return 'Gelbe Karte (Reklamieren)' . ($p ? ' für ' . $p : '');
            }
            if ($offence === 'delaying_restart' || !empty($flags['delaying_restart'])) {
                return 'Gelbe Karte (Zeitspiel)' . ($p ? ' für ' . $p : '');
            }
            if (!empty($flags['mass_confrontation']) || $offence === 'rudelbildung') {
                return 'Gelbe Karte nach Rudelbildung' . ($p ? ' für ' . $p : '');
            }
            $cardTitles = array(
                'Gelbe Karte' . ($p ? ' für ' . $p : ''),
                'Verwarnung für ' . ($p ?: $acting),
                'Gelbe Karte nach Foulspiel' . ($p ? ' für ' . $p : ''),
                'Schiedsrichter zückt Gelb' . ($p ? ' für ' . $p : ''),
            );
            return $cardTitles[abs((int)crc32(($last['event_id'] ?? 0) . $p)) % count($cardTitles)];
        }

        // 5. Shots / Chances
        if ($type === 'shot' || $type === 'penalty') {
            if (in_array($subtype, array('post_on_target', 'post_off_target', 'woodwork'), true)) {
                return self::choose(array(
                    'Aluminium-Pech für ' . $acting . '!',
                    $acting . ' scheitert am Gestänge!',
                    'Das Aluminium rettet gegen ' . $acting . '!',
                ), $last, $s, 'headline_woodwork');
            }
            if (!empty($flags['big_chance']) || ($flags['chance_quality'] ?? 0) >= 70) {
                return self::choose(array(
                    'Großchance ' . $acting . '!',
                    'Riesengelegenheit für ' . $acting . '!',
                    'Das muss fast das Tor für ' . $acting . ' sein!',
                ), $last, $s, 'headline_big_chance');
            }
            if ($subtype === 'blocked') {
                $def = self::person($last, 'defender');
                return $def ? self::choose(array(
                    'Schuss geblockt von ' . $def . '!',
                    $def . ' wirft sich dazwischen!',
                    'Wichtiger Block von ' . $def . '!',
                ), $last, $s, 'headline_blocked') : 'Schuss abgeblockt!';
            }
            if ($subtype === 'saved') {
                $gk = self::person($last, 'goalkeeper');
                return $gk ? self::choose(array(
                    'Glanzparade von ' . $gk . '!',
                    $gk . ' hält stark!',
                    $gk . ' ist zur Stelle!',
                ), $last, $s, 'headline_saved') : 'Chance für ' . $acting . '!';
            }
            if ((int)($s['minute'] ?? 0) <= 8) {
                return 'Früher Abschluss für '.$acting.'!';
            }
            $dist = (int)($flags['shot_distance_m'] ?? 0);
            if ($dist >= 22) {
                return self::choose(array(
                    'Distanzschuss ' . $acting . '!',
                    $acting . ' versucht es aus der Ferne!',
                    'Strammer Fernschuss für ' . $acting . '!',
                ), $last, $s, 'headline_long_shot');
            }
            return self::choose(array(
                'Abschluss ' . $acting . '!',
                $acting . ' sucht den Abschluss!',
                'Torgefahr durch ' . $acting . '!',
                'Offensivaktion von ' . $acting . '!',
            ), $last, $s, 'headline_shot');
        }

        // 6. Corners / Free Kicks
        if ($type === 'corner') {
            return self::choose(array(
                'Ecke für ' . $acting,
                'Eckball ' . $acting,
                'Standardgefahr: Ecke für ' . $acting,
            ), $last, $s, 'headline_corner');
        }
        if ($type === 'free_kick') {
            return self::choose(array(
                'Freistoß für ' . $acting,
                'Ruhender Ball für ' . $acting,
                'Freistoßgelegenheit ' . $acting,
            ), $last, $s, 'headline_fk');
        }

        // 7. Fouls & Confrontations
        if ($type === 'foul') {
            if (!empty($flags['mass_confrontation'])) {
                return 'Rudelbildung nach Foulspiel';
            }
            $zone = strtoupper((string)($s['zone'] ?? $last['zone'] ?? 'M'));
            $zoneRow = substr($zone, 0, 1);
            $actor = self::person($last, 'offender') ?: self::person($last, 'actor');
            $victim = self::person($last, 'fouled') ?: self::person($last, 'victim');

            if ($zoneRow === 'A') {
                $foulVariants = array(
                    'Freistoß in Tornähe',
                    'Foulspiel vor dem Strafraum',
                    'Gefährliche Freistoßposition für ' . $acting,
                    'Taktisches Zupacken an der Strafraumgrenze'
                );
            } elseif ($zoneRow === 'D') {
                $foulVariants = array(
                    'Stürmerfoul in der gegnerischen Hälfte',
                    'Offensives Foulspiel von ' . ($actor ?: $acting),
                    'Entlastungsfreistoß in der Abwehr',
                    'Offensiv-Foul von ' . ($actor ?: $acting)
                );
            } else {
                $foulVariants = array(
                    'Foulspiel im Mittelfeld',
                    'Zweikampffoul im Mittelfeldzentrum',
                    'Hartes Einsteigen von ' . ($actor ?: $acting),
                    'Taktisches Foulspiel im Mittelfeld',
                    'Schiedsrichter unterbricht nach Foul',
                    'Foul im Halbfeld'
                );
            }
            return $foulVariants[abs((int)crc32(($last['event_id'] ?? 0) . $actor . $victim)) % count($foulVariants)];
        }

        // 8. Substitutions & Injuries
        if ($type === 'substitution') {
            $reason = (string)($last['flags']['substitution_reason'] ?? $last['flags']['engine_reason'] ?? '');
            if ($reason === 'injury') return 'Verletzungsbedingter Wechsel bei ' . $acting;
            if (in_array($reason, array('offensive_change', 'defensive_change', 'tactical'), true)) return 'Taktischer Wechsel bei ' . $acting;
            return 'Wechsel bei ' . $acting;
        }
        if ($type === 'injury' || $type === 'treatment') {
            $inj = self::person($last, 'injured') ?: self::person($last, 'actor');
            return $inj ? 'Sorge um ' . $inj : 'Behandlung auf dem Platz';
        }

        // 9. Defensive action & clearance
        if ($type === 'defensive_action' || ($type === 'pass_out' && !empty($flags['defensive_clearance']))) {
            $def = self::person($last, 'defender') ?: self::person($last, 'actor');
            return $def ? self::choose(array(
                'Starke Abwehraktion von ' . $def,
                $def . ' klärt entschlossen',
                'Sauber dazwischengegangen von ' . $def,
            ), $last, $s, 'headline_def') : 'Klärungsversuch in der Abwehr';
        }

        // 10. Counter-attack
        if (!empty($flags['counterattack']) || ($flags['attack_type'] ?? '') === 'counter') {
            return self::choose(array(
                'Schneller Konter ' . $acting . '!',
                'Umschaltmoment für ' . $acting . '!',
                $acting . ' schaltet blitzschnell um!',
            ), $last, $s, 'headline_counter');
        }

        // 11. Tactical change
        if ($type === 'tactical_change') {
            return 'Taktische Umstellung bei ' . $acting;
        }

        // Routine reports need no invented headline about possession or a switch of play.
        return '';
    }

    private static function formatSubstitutionScene(array $last, array $s, $encounterIntro = '') {
        $out = $last['roles']['sub_out'] ?? array();
        $in = $last['roles']['sub_in'] ?? array();
        $outName = self::person($last, 'sub_out');
        $inName = self::person($last, 'sub_in');
        if (!$outName || !$inName) return trim($encounterIntro . 'Auswechslung bei ' . $s['acting_team_name'] . '.');

        $reason = (string)($last['flags']['substitution_reason'] ?? $last['flags']['engine_reason'] ?? 'tactical');
        $outPos = !empty($out['position']) ? $out['position'] : '';
        $inPos = !empty($in['position']) ? $in['position'] : '';
        $outMarkVal = !empty($out['mark']) ? (float)$out['mark'] : 0.0;
        $outMark = ($outMarkVal > 0 && abs($outMarkVal - 3.0) >= 0.05) ? number_format($outMarkVal, 1, ',', '') : '';
        $yellow = !empty($out['yellow_cards']);
        $injured = !empty($out['injured']) || $reason === 'injury';

        $outDesc = $outName . ($outPos ? ' (' . $outPos . ($outMark ? ', Note ' . $outMark : '') . ')' : ($outMark ? ' (Note ' . $outMark . ')' : ''));
        $inDesc = $inName . ($inPos ? ' (' . $inPos . ')' : '');

        $isAttackingPos = static function ($pos) {
            return (bool)preg_match('/Sturm|MS|LS|RS|LA|RA|OM/iu', (string)$pos);
        };
        $isDefensivePos = static function ($pos) {
            return (bool)preg_match('/Abwehr|IV|LV|RV|DM|LAV|RAV/iu', (string)$pos);
        };
        $ownSide = (string)($s['acting_side'] ?? '');
        $otherSide = $ownSide === 'home' ? 'away' : ($ownSide === 'away' ? 'home' : '');
        $ownGoals = ($ownSide !== '' && isset($s['score'][$ownSide])) ? (int)$s['score'][$ownSide] : 0;
        $oppGoals = ($otherSide !== '' && isset($s['score'][$otherSide])) ? (int)$s['score'][$otherSide] : 0;
        $isTrailing = $ownSide !== '' && $ownGoals < $oppGoals;
        $isLeading = $ownSide !== '' && $ownGoals > $oppGoals;
        $minute = (int)($s['minute'] ?? 65);
        $hash = hexdec(substr(md5(($last['event_id'] ?? 0) . $outName . $inName), 0, 4));

        $reasonText = '';
        if ($injured) {
            $reasonText = 'Bitterer Moment für ' . $s['acting_team_name'] . ': ' . $outName . ' hat sich bei einer vorherigen Aktion verletzt und kann nicht weiterspielen. Die medizinische Abteilung fordert den vorzeitigen Wechsel.';
        } elseif ($yellow || $reason === 'card_risk') {
            $reasonText = 'Vorsichtsmaßnahme des Trainers: Der bereits mit Gelb vorbelastete ' . $outName . ' geht vom Platz, um in der umkämpften Partie kein Risiko eines Platzverweises einzugehen.';
        } elseif ($reason === 'offensive_change' || ($isTrailing && $isAttackingPos($inPos) && $isDefensivePos($outPos))) {
            $offVariants = array(
                'Offensives Signal bei Rückstand: Das Trainerteam löst hinten etwas auf und bringt mit ' . $inName . ' zusätzliche Durchschlagskraft für den Angriff.',
                'Alles nach vorne bei ' . $s['acting_team_name'] . ': ' . $inName . ' soll in der Offensive für mehr Präsenz im Strafraum sorgen.',
                'Aufholjagd eingeläutet: Der Trainer reagiert auf den Rückstand und schickt mit ' . $inName . ' eine frische Offensivkraft auf das Feld.',
            );
            $reasonText = $offVariants[$hash % count($offVariants)];
        } elseif ($reason === 'defensive_change' || ($isLeading && $minute >= 68 && $isDefensivePos($inPos) && $isAttackingPos($outPos))) {
            $defVariants = array(
                'Taktische Absicherung: ' . $inName . ' soll helfen, die Räume eng zu halten und die Führung über die Zeit zu bringen.',
                'Ergebnis verwalten: Mit ' . $inName . ' stärkt ' . $s['acting_team_name'] . ' die Defensive für die Schlussphase.',
                'Mehr Stabilität im Verbund: ' . $inName . ' übernimmt defensive Aufgaben, um hinten nichts mehr anbrennen zu lassen.',
            );
            $reasonText = $defVariants[$hash % count($defVariants)];
        } elseif ($outMark !== '' && $outMarkVal >= 4.0) {
            $reasonText = 'Nach einem glücklosen Auftritt mit wenig Akzenten (Note ' . $outMark . ') soll ' . $inName . ' nun für neue Impulse im Spiel sorgen.';
        } elseif ($outMark !== '' && $outMarkVal <= 2.6) {
            $reasonText = 'Begleitet vom Beifall der Zuschauer verlässt ' . $outName . ' nach einer starken Leistung (Note ' . $outMark . ') den Rasen.';
        } else {
            $variants = array(
                'Frische Kräfte für ' . $s['acting_team_name'] . ': ' . $inName . ' übernimmt die Aufgabe und soll sofort neue Akzente setzen.',
                'Nach ' . $minute . ' Minuten kommt ' . $inName . ' mit frischen Beinen für ' . $outName . ' ins Spiel.',
                'Taktische Anpassung an der Seitenlinie: ' . $inName . ' ersetzt ' . $outName . ' und fügt sich nahtlos ein.',
                $outName . ' räumt das Feld für ' . $inName . ', der von der Bank sofort Betrieb machen soll.',
                'Personeller Tausch bei ' . $s['acting_team_name'] . ': ' . $inName . ' übernimmt für ' . $outName . '.',
                'Neuer Impuls von der Bank: ' . $inName . ' ersetzt ' . $outName . ' in der ' . $minute . '. Spielminute.',
            );
            $reasonText = $variants[$hash % count($variants)];
        }

        return $outDesc . ' macht Platz für ' . $inDesc . '. ' . $reasonText;
    }
}
