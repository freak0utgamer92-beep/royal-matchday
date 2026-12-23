<?php
/** Authentic Sports Journalism narrative for Halbzeitfazit & Schlussfazit. */
final class MatchEditorialReportage {
    private static function name(array $c,$id){return (int)$id===(int)$c['home']['id']?$c['home']['name']:$c['away']['name'];}
    private static function minute(array $c,$m){return MatchEditorialService::minute($c,$m);}
    private static function block($text,array $sources,$rule='recorded_match_facts'){
        return array('text'=>$text,'sources'=>$sources,'kind'=>'fact','rule'=>$rule);
    }
    
    private static function chances(array $c,$period,&$mentionedKeepers=array()) {
        $available=array_values(array_filter($c['facts']['highlights']??array(),function($h)use($period){
            return $h['period']===$period && !empty($h['shooter']) && !in_array($h['outcome'],array('goal_line_pending','goal_confirmed'),true);
        }));
        if(!$available) return null;
        
        $selected=count($available)>2?array($available[0],end($available)):$available;
        $critical=array_values(array_filter($available,fn($h)=>in_array($h['outcome'],array('goal_line_clearance','post_on_target','post_off_target'),true)));
        if($critical) {
            $selected=array($critical[0]);$last=$available?end($available):null;
            if($last && $last['event_id']!==$critical[0]['event_id'])$selected[]=$last;
            usort($selected,fn($a,$b)=>$a['event_id']<=>$b['event_id']);
        }
        
        $parts=array();$sources=array();
        $savesByKeeper=array();
        $otherLines=array();
        
        foreach($selected as $h) {
            $who=$h['shooter'];$clock=self::minute($c,$h['minute']);$sources[]=$h['event_id'];
            if(!empty($h['decision_event_id']))$sources[]=$h['decision_event_id'];
            if($h['outcome']==='saved' && !empty($h['goalkeeper'])) {
                $savesByKeeper[$h['goalkeeper']][]=$who.' ('.$clock.'.)';
            } elseif(in_array($h['outcome'],array('post_on_target','post_off_target'),true)) {
                $otherLines[]='Pech für '.$who.' ('.$clock.'. Minute): Sein Abschluss klatschte '.(in_array($h['frame_part']??'',array('bar','crossbar'),true)?'an die Querlatte':'ans Aluminium').'.';
            } elseif($h['outcome']==='goal_line_clearance' && !empty($h['defender'])) {
                $otherLines[]='In höchster Not rettete '.$h['defender'].' in der '.$clock.'. Minute vor der Linie gegen '.$who.'.';
            } elseif(in_array($h['outcome'],array('wide','over'),true)) {
                $otherLines[]=$who.' hatte in Minute '.$clock.' eine erstklassige Gelegenheit, verfehlte den Kasten jedoch knapp.';
            }
        }
        foreach($savesByKeeper as $keeper=>$attempts) {
            $already = isset($mentionedKeepers[$keeper]);
            $mentionedKeepers[$keeper] = true;
            if(count($attempts)>=2) {
                if ($already) {
                    $parts[]='Auch im weiteren Spielverlauf stand '.$keeper.' im Fokus und parierte glänzend gegen '.implode(' sowie ',$attempts).'.';
                } else {
                    $parts[]='Torhüter '.$keeper.' erwies sich als starker Rückhalt und parierte unter anderem glänzend gegen '.implode(' sowie ',$attempts).'.';
                }
            } else {
                if ($already) {
                    $parts[]='Auch nach der Pause verhinderte '.$keeper.' mit einer starken Rettungstat gegen '.$attempts[0].' Schlimmeres.';
                } else {
                    $parts[]='Torhüter '.$keeper.' glänzte mit einer starken Rettungstat gegen '.$attempts[0].'.';
                }
            }
        }
        $parts=array_merge($parts,$otherLines);
        return $parts?self::block(implode(' ',$parts),$sources,'recorded_key_chances'):null;
    }

    private static function goals(array $c,array $goals,$period) {
        $parts=array();$sources=array();
        foreach($goals as $index=>$g) {
            $who=$g['scorer'];$team=self::name($c,$g['team_id']);$clock=self::minute($c,$g['minute']);$score=$g['score'];
            if(!$who || !$score)continue;
            $sources[]=$g['event_id'];$side=$g['team_id']===$c['home']['id']?'home':'away';$other=$side==='home'?'away':'home';
            
            $assist='';
            if(!empty($g['assist']['name'])) {
                $cross=in_array($g['assist']['type']??'',array('cross_high','cross_low','cross','overlap_cross','counter_cross'),true);
                $assist=$cross?' nach einer feinen Flanke von '.$g['assist']['name']:' nach schöner Vorarbeit von '.$g['assist']['name'];
                $sources[]=$g['assist']['id'];
            }
            
            $finishDesc = '';
            if(in_array($g['finish_type']??'',array('head','header'),true)) {
                $finishDesc = ' per Kopfball';
            } elseif(!empty($g['distance'])) {
                $dist = (int)$g['distance'];
                if($dist >= 25) $finishDesc = ' mit einem platzierten Weitschuss';
                elseif($dist >= 16) $finishDesc = ' von der Strafraumgrenze';
                else $finishDesc = ' aus kurzer Distanz';
            }
            
            $penalty=!empty($g['penalty'])?' per Elfmeter':'';
            $result=$score['home'].':'.$score['away'];
            
            if(!empty($g['own_goal'])){
                $parts[]='Ein unglückliches Eigentor von '.$who.' bescherte '.$team.' in der '.$clock.'. Minute das '.$result.'.';
                continue;
            }
            
            if($score[$side]===$score[$other]) {
                $parts[]='Der Ausgleich folgte in Minute '.$clock.': '.$who.' traf'.$assist.$finishDesc.$penalty.' für '.$team.' zum '.$result.'.';
            } elseif($score[$side]-1===$score[$other]) {
                if($index===0 && $period==='first' && (int)$g['minute']<=15) {
                    $parts[]='Der erste Treffer fiel früh: '.$who.' brachte '.$team.$assist.$finishDesc.$penalty.' bereits in Minute '.$clock.' mit '.$result.' in Führung.';
                } else {
                    $parts[]='In der '.$clock.'. Minute schlug '.$team.' zu: '.$who.' vollendete'.$assist.$finishDesc.$penalty.' zum '.$result.'.';
                }
            } elseif($score[$side]<$score[$other]) {
                $parts[]=$team.' steckte nicht auf: '.$who.' verkürzte in der '.$clock.'. Minute'.$assist.$finishDesc.$penalty.' auf '.$result.'.';
            } else {
                $parts[]=$who.' legte in der '.$clock.'. Minute nach und erhöhte'.$assist.$finishDesc.$penalty.' souverän auf '.$result.'.';
            }
        }
        return self::block(implode(' ',$parts),$sources,'verified_score_timeline');
    }

    public static function render(array $c) {
        $full=$c['stage']==='full_time';
        $title=$full?'SCHLUSSFAZIT':'HALBZEITFAZIT';
        $blocks=array();$s=$c['score'];$goals=$c['facts']['goals'];
        $home=$c['home']['name'];$away=$c['away']['name'];$result=$s['home'].':'.$s['away'];
        $winner=$s['home']===$s['away']?null:($s['home']>$s['away']?'home':'away');
        $loser=$winner==='home'?'away':'home';
        $decision=$c['decision']??array();
        $shootout=$full && ($decision['type']??'')==='penalties';
        
        // 1. Editorial Opening
        if($shootout) {
            $win=$decision['shootout_home']>$decision['shootout_away']?'home':'away';
            $lose=$win==='home'?'away':'home';
            $intro='Nervenkitzel pur bis zum Schluss! Nach 120 packenden Minuten ('.$result.') entscheidet erst das Elfmeterschießen die Partie: '.$c[$win]['name'].' triumphiert mit '.$decision['shootout_'.$win].':'.$decision['shootout_'.$lose].' über '.$c[$lose]['name'].'!';
        } elseif(!$winner) {
            if($s['home']===0) {
                $intro=$full
                    ?'Schlusspfiff in einem taktisch disziplinierten Spiel! '.$home.' und '.$away.' trennen sich nach 90 intensiven Minuten mit einem torlosen 0:0-Unentschieden.'
                    :'Pausenpfiff! In einer taktisch geprägten ersten Halbzeit steht es zwischen '.$home.' und '.$away.' folgerichtig noch 0:0.';
            } else {
                $intro=$full
                    ?'Abpfiff nach einem packenden Duell auf Augenhöhe! '.$home.' und '.$away.' trennen sich leistungsgerecht '.$result.'.'
                    :'Halbzeit in einer lebhaften Begegnung! Mit einem '.$result.' gehen '.$home.' und '.$away.' in die Kabinen.';
            }
        } else {
            $diff = abs($s['home'] - $s['away']);
            $wasBehind = false;
            foreach($goals as $g) {
                if($g['score'] && $g['score'][$loser] > $g['score'][$winner]) $wasBehind = true;
            }
            $metrics=MatchEditorialContext::metrics($c,$full?null:'first');
            $winnerShots=$metrics[$c[$winner]['id']]['shots']??0;
            $loserShots=$metrics[$c[$loser]['id']]['shots']??0;
            $winnerName=$c[$winner]['name'];
            $loserName=$c[$loser]['name'];
            $scoreStr=$s[$winner].':'.$s[$loser];
            if($full) {
                if($wasBehind) {
                    $intro='Großartige Moral bewiesen! '.$winnerName.' dreht einen zwischenzeitlichen Rückstand und feiert einen umjubelten '.$scoreStr.'-Erfolg über '.$loserName.'!';
                } elseif($diff >= 3) {
                    $intro='Souveräner Auftritt von '.$winnerName.'! Mit einer abgezockten Leistung feiern die Akteure einen verdienten '.$scoreStr.'-Kantersieg gegen '.$loserName.'.';
                } elseif($diff === 1) {
                    if($loserShots >= $winnerShots + 2 && $loser === 'away') {
                        $intro='Schlusspfiff in einer packenden Begegnung! '.$winnerName.' bringt den knappen '.$scoreStr.'-Vorsprung gegen anrennende Gäste von '.$loserName.' über die Zeit.';
                    } elseif($loserShots >= $winnerShots + 2 && $loser === 'home') {
                        $intro='Abwehrschlacht belohnt! '.$winnerName.' verteidigt mit viel Leidenschaft das knappe '.$scoreStr.' und entführt die Punkte beim drängenden Gastgeber '.$loserName.'.';
                    } elseif($winnerShots >= $loserShots * 2) {
                        $intro='Verdienter Arbeitssieg für '.$winnerName.'! Trotz drückender Feldüberlegenheit reichte am Ende ein knappes '.$scoreStr.' gegen defensiv geforderte Gäste von '.$loserName.'.';
                    } elseif($winner === 'away') {
                        $intro='Auswärtserfolg für '.$winnerName.'! Mit hoher taktischer Disziplin sichert sich das Team einen hart erkämpften '.$scoreStr.'-Sieg bei '.$loserName.'.';
                    } else {
                        $intro='Schlusspfiff in einer umkämpften Partie! '.$winnerName.' behält am Ende knapp mit '.$scoreStr.' die Oberhand gegen '.$loserName.'.';
                    }
                } else {
                    $intro='Das Spiel ist aus! '.$winnerName.' entscheidet das Kräftemessen gegen '.$loserName.' mit '.$scoreStr.' für sich.';
                }
            } else {
                $htSeed = abs((int)($c['match_id'] ?? 1));
                $htVariants = array(
                    'Halbzeitpfiff! '.$winnerName.' geht mit einer '.$scoreStr.'-Führung gegen '.$loserName.' in die Pause.',
                    'Pause! '.$winnerName.' nimmt einen '.$scoreStr.'-Vorsprung gegen '.$loserName.' mit in die Kabine.',
                    'Nach 45 intensiven Minuten liegt '.$winnerName.' gegen '.$loserName.' mit '.$scoreStr.' vorn.',
                    'Halbzeit in dieser Partie: '.$winnerName.' führt aktuell mit '.$scoreStr.' gegen '.$loserName.'.',
                );
                $intro=$htVariants[$htSeed % count($htVariants)];
            }
        }
        $blocks[]=self::block($intro,array_merge(array('score','decision'),array_column($goals,'event_id')));

        // 2. Chronological Goals & Key Chances
        $periods = $full ? array('first','second','extra') : array('first');
        $mentionedKeepers = array();
        foreach($periods as $period) {
            $these=array_values(array_filter($goals,function($g)use($period){return $g['period']===$period;}));
            $chances=self::chances($c,$period,$mentionedKeepers);
            if(!$these) {
                if($chances)$blocks[]=$chances;
                continue;
            }
            $paragraph=self::goals($c,$these,$period);
            if($full && $period==='second' && count(array_filter($goals,fn($g)=>$g['period']==='first')) > 0) {
                $paragraph['text'] = 'Auch nach dem Seitenwechsel ging es Schlag auf Schlag: ' . $paragraph['text'];
            }
            if($paragraph['text']!=='')$blocks[]=$paragraph;
            if($chances)$blocks[]=$chances;
        }

        // 3. Dismissals
        foreach($c['facts']['cards'] as $card) {
            if(!in_array($card['type'],array('red_card','second_yellow_card'),true))continue;
            $teamName = self::name($c, $card['team_id']);
            $cardName = $card['type'] === 'red_card' ? 'glatt Rot' : 'Gelb-Rot';
            $text = 'Einen herben Dämpfer musste '.$teamName.' verkraften: '.$card['name'].' sah in Minute '.self::minute($c, $card['minute']).' '.$cardName.' und schwächte sein Team für die restliche Spielzeit.';
            $blocks[]=self::block($text, array($card['event_id']), 'dismissal_summary');
        }

        // 4. Statistical Match Balance
        $metrics=MatchEditorialContext::metrics($c,$full?null:'first');
        $h=$metrics[$c['home']['id']];$a=$metrics[$c['away']['id']];
        $total=$h['shots']+$a['shots'];
        if($total >= 2) {
            if(abs($h['shots'] - $a['shots']) >= 4) {
                $moreKey = $h['shots'] > $a['shots'] ? 'home' : 'away';
                $lessKey = $moreKey === 'home' ? 'away' : 'home';
                $moreSide = $c[$moreKey]['name'];
                $lessSide = $c[$lessKey]['name'];
                if ($s[$moreKey] < $s[$lessKey]) {
                    $statLine = 'Trotz des Chancenplus von '.max($h['shots'],$a['shots']).':'.min($h['shots'],$a['shots']).' Torschüssen für '.$moreSide.' liegt '.$lessSide.' dank hoher Effizienz vorn.';
                } else {
                    $statLine = 'Das Chancenplus von '.max($h['shots'],$a['shots']).':'.min($h['shots'],$a['shots']).' Torschüssen zu Gunsten von '.$moreSide.' unterstrich die optische Überlegenheit.';
                }
            } else {
                $statLine = 'In der Chancenbilanz begegneten sich beide Teams auf Augenhöhe ('.$h['shots'].':'.$a['shots'].' Torschüsse, davon '.$h['shots_on_target'].':'.$a['shots_on_target'].' auf das Tor).';
            }
            $blocks[]=self::block($statLine, array_merge($h['shot_ids'],$a['shot_ids']), 'shot_dominance');
        }

        // 5. Joker / Bench impact
        if($full) {
            foreach($c['facts']['substitutions'] as $sub) {
                foreach($goals as $g) {
                    if(!empty($sub['in_id']) && $sub['in_id']===$g['scorer_id'] && $g['event_id']>$sub['event_id']) {
                        $blocks[]=self::block('Ein glückliches Händchen bewies das Trainerteam bei der Einwechslung von '.$sub['in'].': Der Joker kam in der '.self::minute($c,$sub['minute']).'. Minute für '.$sub['out'].' und krönte seine Leistung mit dem Treffer zum '.($g['score']['home'].':'.$g['score']['away']).' ('.self::minute($c,$g['minute']).'.).', array($sub['event_id'],$g['event_id']), 'joker_goal');
                        break 2;
                    }
                }
            }
        }

        return array('version'=>2,'stage'=>$c['stage'],'title'=>$title,'blocks'=>$blocks,
            'text'=>$title.': '.implode("\n\n",array_column($blocks,'text')),
            'quality'=>$c['quality'],'through_event_id'=>$c['facts']['last_event_id']);
    }
}