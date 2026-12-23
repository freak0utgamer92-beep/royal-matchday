<?php
/** Deterministic prose from explicit facts. Assessments carry separate evidence. */
final class MatchEditorialService {
    private static function block($text,$sources=array(),$kind='fact',$rule=null) {
        return array('text'=>$text,'kind'=>$kind,'sources'=>$sources,'rule'=>$rule);
    }
    private static function team(array $c,$id) {return (int)$id===(int)$c['home']['id']?$c['home']['name']:$c['away']['name'];}
    public static function minute(array $c,$minute) {
        return MatchClockService::at($minute,$c['clock']??array())['label'];
    }
    public static function render(array $c) {
        if(in_array($c['stage'],array('half_time','full_time'),true) && !empty($c['quality']['complete_event_coverage'])
            && !empty($c['quality']['goal_score_consistent']))return MatchEditorialReportage::render($c);
        $stage=$c['stage'];$home=$c['home']['name'];$away=$c['away']['name'];$score=$c['score'];$b=array();
        $pair=$home.' gegen '.$away;$result=$score['home'].':'.$score['away'];
        $titles=array('pre_match'=>'VORBERICHT','coin_toss'=>'ANSTOSSWAHL','kickoff'=>'ANPFIFF','half_time'=>'HALBZEITFAZIT',
            'second_half'=>'WIEDERANPFIFF','full_time'=>'SCHLUSSFAZIT','interim'=>'ZWISCHENFAZIT');
        if($stage==='pre_match') {
            $competition=$c['competition'];
            $compTitle = '';
            if($competition['type']==='Freundschaft')$compTitle='einem packenden Freundschaftsspiel';
            elseif($competition['type']==='Pokalspiel' && $competition['cup']!=='')$compTitle='dem Pokalwettbewerb '.$competition['cup'].($competition['round']!==''?' ('.$competition['round'].')':'');
            elseif($competition['matchday']>0 && $competition['type']==='Ligaspiel')$compTitle='dem '.$competition['matchday'].'. Spieltag der Liga';
            $seed = abs((int)($c['match_id'] ?? 1));
            $introVariants = $compTitle ? array(
                'Herzlich willkommen zum Duell zwischen '.$pair.'! Beide Vereine stehen sich heute in '.$compTitle.' gegenüber.',
                'Alles blickt heute auf '.$pair.': In '.$compTitle.' stehen wichtige Minuten auf dem Programm.',
                'Flutlicht, Spannung, Vorfreude – '.$home.' empfängt '.$away.' zu '.$compTitle.'.',
                'Ein interessanter Vergleich erwartet uns heute zwischen '.$home.' und '.$away.' in '.$compTitle.'.',
                'Es ist angerichtet für '.$pair.'! Beide Teams messen sich heute in '.$compTitle.'.',
            ) : array(
                'Herzlich willkommen zur Begegnung zwischen '.$pair.'!',
                'Gleich rollt der Ball bei '.$pair.'!',
            );
            $intro = $introVariants[$seed % count($introVariants)];
            $facts=$c['confirmed_facts'];
            $stadiumPart = !empty($facts['stadium']) ? ' Austragungsort ist '.($seed % 2 === 0 ? 'das stimmungsvolle ' : 'die Arena ').$facts['stadium'].(!empty($facts['city'])?' in '.$facts['city']:'').'. Die Ränge sind bestens gefüllt und die Fans fiebern dem Anpfiff entgegen.' : '';
            $h2hPart = '';
            if (!empty($facts['h2h']) && is_array($facts['h2h'])) {
                $h2h = $facts['h2h'];
                $total = (int) ($h2h['total'] ?? 0);
                if ($total > 0) {
                    $hw = (int) ($h2h['home_wins'] ?? 0);
                    $dr = (int) ($h2h['draws'] ?? 0);
                    $aw = (int) ($h2h['away_wins'] ?? 0);
                    $h2hPart = ' Direktvergleich: In bisher '.$total.' '.($total === 1 ? 'Aufeinandertreffen' : 'Duellen').' gab es '.$hw.' '.($hw === 1 ? 'Sieg' : 'Siege').' für '.$home.', '.$dr.' Remis und '.$aw.' '.($aw === 1 ? 'Erfolg' : 'Erfolge').' für '.$away.'.';
                    if (!empty($h2h['last']['score'])) {
                        $lastWinnerSide = ((int)($h2h['last']['home_team_id'] ?? 0) === (int)$c['home']['id']) ? $home : $away;
                        $h2hPart .= ' Das letzte Duell'.(!empty($h2h['last']['date']) ? ' am '.$h2h['last']['date'] : '').' endete aus Sicht von '.$lastWinnerSide.' '.$h2h['last']['score'].'.';
                    }
                } else {
                    $h2hPart = ' Premiere: Beide Vereine treffen in dieser Konstellation erstmals aufeinander.';
                }
            }
            $b[]=self::block($intro . $stadiumPart . $h2hPart, array('home.name','away.name','competition','confirmed_facts.stadium'));

            $tacticsParts = array();
            foreach(array('home','away') as $side) {
                if($c[$side]['formation']!=='') {
                    $tacticsParts[] = $c[$side]['name'].' beginnt im taktischen '.$c[$side]['formation'].'.';
                }
            }
            if(!empty($facts['home_manager'])) {
                $tacticsParts[] = 'An der Seitenlinie coacht Cheftrainer '.$facts['home_manager'].' die Elf von '.$c['home']['name'].'.';
            }
            if(!empty($facts['away_manager'])) {
                $tacticsParts[] = 'Gäste-Trainer '.$facts['away_manager'].' betreut '.$c['away']['name'].'.';
            }
            if($tacticsParts) {
                $b[]=self::block(implode(' ', $tacticsParts), array('home.formation','away.formation'));
            }

            $lineupParts = array();
            foreach(array('home','away') as $side) {
                if(count($c['lineups'][$side]??array())===11) {
                    $lineupParts[] = 'Startelf ' . $c[$side]['name'] . ': ' . implode(', ', array_column($c['lineups'][$side], 'name')) . '.';
                }
            }
            if($lineupParts) {
                $b[]=self::block(implode("\n", $lineupParts), array('lineups.home','lineups.away'));
            }

            if (!empty($facts['storylines']) && is_array($facts['storylines'])) {
                $storyParts = array();
                foreach (array('home', 'away') as $side) {
                    $st = $facts['storylines'][$side] ?? array();
                    $tname = $c[$side]['name'];
                    if (!empty($st['games'])) {
                        $storyParts[] = 'Formcheck ' . $tname . ': In den letzten ' . (int) $st['games'] . ' Partien gab es ' . (int) $st['wins'] . ' Siege, ' . (int) $st['draws'] . ' Remis und ' . (int) $st['losses'] . ' Niederlagen (Torbilanz ' . (int) $st['gf'] . ':' . (int) $st['ga'] . ').';
                    }
                    if (!empty($st['last_competitive']['score'])) {
                        $lc = $st['last_competitive'];
                        $storyParts[] = 'Das jüngste Pflichtspiel (' . ($lc['type'] ?: 'Wettbewerb') . ') endete aus Sicht von ' . $tname . ($lc['opponent'] ? ' gegen ' . $lc['opponent'] : '') . ' ' . $lc['score'] . '.';
                    }
                    if (!empty($st['clean_sheet_streak']) && (int) $st['clean_sheet_streak'] >= 2) {
                        $storyParts[] = 'Die Defensive von ' . $tname . ' blieb zuletzt ' . (int) $st['clean_sheet_streak'] . ' Spiele in Folge ohne Gegentor – hält diese Serie auch heute?';
                    }
                    $stars = array();
                    if (!empty($st['top_scorer'])) $stars[] = 'Torjäger ' . $st['top_scorer']['name'] . ' (' . (int) $st['top_scorer']['goals'] . ' Treffer)';
                    if (!empty($st['top_assister'])) $stars[] = 'Vorlagengeber ' . $st['top_assister']['name'] . ' (' . (int) $st['top_assister']['assists'] . ' Assists)';
                    if (!empty($st['top_rated'])) $stars[] = 'Notenbester ' . $st['top_rated']['name'] . ' (Ø ' . number_format((float) $st['top_rated']['note'], 2, ',', '') . ')';
                    if ($stars) {
                        $storyParts[] = 'Auf diese Akteure ist bei ' . $tname . ' besonders zu achten: ' . implode(', ', $stars) . '.';
                    }
                    if (!empty($st['tactic_changed'])) {
                        $storyParts[] = 'Taktische Anpassung: ' . $tname . ' verändert seine Grundordnung im Vergleich zur letzten Partie.';
                    }
                    if (!empty($st['youngsters'])) {
                        $y = $st['youngsters'][0];
                        $storyParts[] = 'Talent im Fokus: Der erst ' . (int) $y['age'] . '-jährige ' . $y['name'] . ' rückt in die Startelf von ' . $tname . ' – kann er seine Chance heute nutzen?';
                    }
                }
                if ($storyParts) {
                    $b[] = self::block(implode(' ', $storyParts), array('confirmed_facts.storylines'));
                }
            }

            $conditionsParts = array();
            if($c['referee']) {
                $conditionsParts[] = 'Die Spielleitung übernimmt Schiedsrichter '.$c['referee'].'.';
            }
            if(is_numeric($c['weather']['temperature'])) {
                $weather=array('sunny'=>'Sonnenschein','clear'=>'klarem Himmel','cloudy'=>'bewölktem Himmel','rain'=>'Regen','snow'=>'Schneefall')[$c['weather']['type']]??'trockenen Bedingungen';
                $conditionsParts[] = 'Äußere Bedingungen: Bei '.$c['weather']['temperature'].' °C und '.$weather.' pfeift der Unparteiische gleich an. Alles ist bereit für 90 spannende Minuten!';
            }
            if($conditionsParts) {
                $b[]=self::block(implode(' ', $conditionsParts), array('referee','weather.temperature'));
            }
        } elseif($stage==='coin_toss') {
            $d=$c['kickoff'];if(!empty($d['coin_toss_winner_team_id'])) {
                $b[]=self::block(self::team($c,$d['coin_toss_winner_team_id']).' gewinnt den Münzwurf und entscheidet sich für '.($d['coin_toss_choice']==='kickoff'?'den Anstoß.':'die Spielrichtung.'),array('kickoff'));
                $b[]=self::block($d['first_team_name'].' hat in der ersten Halbzeit Anstoß. '.$d['second_team_name'].' beginnt den zweiten Durchgang.',array('kickoff'));
            }
        } elseif($stage==='kickoff') {
            $d=$c['kickoff'];if(!empty($d['first_team_name']))$b[]=self::block('Anpfiff! '.$d['first_team_name'].' eröffnet die Partie. '.$d['first_player_name'].' hat beim Spielbeginn den Ball.',array('kickoff'));
        } elseif($stage==='second_half') {
            $d=$c['kickoff'];if(!empty($d['second_team_name']))$b[]=self::block('Die zweite Halbzeit beginnt beim Stand von '.$result.'. '.$d['second_team_name'].' hat Anstoß; die Mannschaften wechseln die Spielrichtung.',array('score','kickoff'));
            $half=$c['facts']['half_time_minute'];
            foreach($c['facts']['substitutions'] as $sub)if($half!==null && $sub['minute']>=$half && $sub['minute']<=$c['minute'] && $sub['in'] && $sub['out'])
                $b[]=self::block(self::team($c,$sub['team_id']).' hat gewechselt: '.$sub['in'].' ersetzt '.$sub['out'].'.',array($sub['event_id']));
            foreach(array('home','away') as $side) {
                $before=$c['facts']['halftime_lineups'][$side]??array();$after=$c['lineups'][$side]??array();
                if($before && $after && array_keys($before)===array_keys($after))
                    $b[]=self::block($c[$side]['name'].' nimmt in der Halbzeitpause keinen weiteren personellen Wechsel vor.',array('facts.halftime_lineups.'.$side,'lineups.'.$side));
            }
            self::tactics($c,$b,$half);
        } elseif($stage==='interim') {
            $w=$c['window']??array();$e=$c['window_evidence']??array();
            if(isset($w['window_start'],$w['window_end']) && !empty($e['evidence_event_ids'])) {
                $shots=$w['shots_by_team']??null;
                if(!is_array($shots))return array('version'=>1,'stage'=>$stage,'title'=>'ZWISCHENFAZIT','blocks'=>array(),'text'=>'','quality'=>$c['quality'],'through_event_id'=>$c['facts']['last_event_id']);
                $h=(int)($shots[$c['home']['id']]??0);$a=(int)($shots[$c['away']['id']]??0);
                if(max($h,$a)>=3 && min($h,$a)===0) {
                    // A shot-count window alone establishes neither a pressure
                    // phase nor a tactical change. Keep these measurements in
                    // the context, but do not publish repetitive pseudo-analysis.
                }
            }
        } else {
            if($stage==='half_time')$b[]=self::block('Pause bei '.$pair.($score['home']===$score['away']?'! Mit '.$result.' geht es in die Halbzeit.':'. '.self::team($c,$score['home']>$score['away']?$c['home']['id']:$c['away']['id']).' führt mit '.$result.'.'),array('score'));
            elseif($stage==='full_time') {
                $d=$c['decision']??array();$shootout=($d['type']??'')==='penalties' && ($d['shootout_home']??0)!==($d['shootout_away']??0);
                $text='Abpfiff! '.$pair.' endet '.$result.(($d['type']??'')==='extra_time'?' nach Verlängerung.':'.');
                if($shootout)$text.=' Im Elfmeterschießen setzt sich '.self::team($c,$d['shootout_home']>$d['shootout_away']?$c['home']['id']:$c['away']['id']).' mit '.$d['shootout_home'].':'.$d['shootout_away'].' durch.';
                elseif($score['home']===$score['away'])$text.=' Die Begegnung hat keinen Sieger.';
                $b[]=self::block($text,array('score','decision'));
            }
            else $b[]=self::block('Zwischenstand bei '.$pair.': '.$result.'.',array('score'));
            $complete=$c['quality']['complete_event_coverage'] && $c['quality']['goal_score_consistent'];
            if($complete) {
                $difference=abs($score['home']-$score['away']);
                if($difference===1)$b[]=self::block('Nur ein Tor trennt '.$home.' und '.$away.'.',array('score'));
                elseif($difference>=3)$b[]=self::block(self::team($c,$score['home']>$score['away']?$c['home']['id']:$c['away']['id']).' hat einen deutlichen Vorsprung herausgespielt.',array('score'),'assessment','score_margin_gte_3');
                $first=array_values(array_filter($c['facts']['goals'],function($g){return $g['period']==='first';}));
                $second=array_values(array_filter($c['facts']['goals'],function($g){return $g['period']==='second';}));
                if($stage==='full_time' && !$first && $second)$b[]=self::block('Nach einer torlosen ersten Halbzeit fielen die Treffer erst nach dem Seitenwechsel.',array_column($second,'event_id'));
                $arc=self::comebackArc($c);
                if($stage==='full_time' && $arc)$b[]=self::block($arc['text'],$arc['sources'],'assessment','verified_large_lead_reduced_to_one_no_inferred_cause');
                foreach(array('first'=>$first,'second'=>$second) as $period=>$goals) {
                    if(!$goals)continue;
                    if($stage==='full_time' && $arc)continue;
                    $paragraph=self::goalParagraph($c,$goals,$period);
                    $b[]=self::block($paragraph['text'],$paragraph['sources']);
                }
                self::story($c,$b);
                foreach(array_slice($c['facts']['highlights']??array(),-1) as $chance) {
                    if(!$chance['shooter'])continue;$text='';$who=$chance['shooter'];$clock=self::minute($c,$chance['minute']);
                    if(in_array($chance['outcome'],array('post_on_target','post_off_target'),true))$text=$who.' traf in Minute '.$clock.' '.(in_array($chance['frame_part'],array('bar','crossbar'),true)?'die Latte':'das Aluminium').'.';
                    elseif($chance['outcome']==='saved' && $chance['goalkeeper'])$text=$chance['goalkeeper'].' hielt den Abschluss von '.$who.' in Minute '.$clock.'.';
                    elseif($chance['outcome']==='goal_line_clearance' && $chance['defender'])$text=$chance['defender'].' klärte den Abschluss von '.$who.' in Minute '.$clock.' auf der Linie.';
                    elseif(in_array($chance['outcome'],array('wide','over'),true))$text=$who.' verfehlte in Minute '.$clock.' das Tor.';
                    if($text)$b[]=self::block($text,array($chance['event_id']));
                }
            }
            $period=$stage==='half_time'?'first':null;$metrics=MatchEditorialContext::metrics($c,$period);
            $hm=$metrics[$c['home']['id']];$am=$metrics[$c['away']['id']];$shots=$hm['shots']+$am['shots'];
            if($complete && $shots>0) {
                if($hm['shots']!==$am['shots']) {
                    $more=$hm['shots']>$am['shots']?'home':'away';$less=$more==='home'?'away':'home';
                    $text=$c[$more]['name'].' kam häufiger zum Abschluss: '.$metrics[$c[$more]['id']]['shots'].' Versuche stehen '.$metrics[$c[$less]['id']]['shots'].' von '.$c[$less]['name'].' gegenüber.';
                    if($score[$more]<$score[$less])$text.=' Auf der Anzeigetafel liegt '.$c[$more]['name'].' trotzdem zurück.';
                    elseif($score[$more]===$score[$less] && empty($shootout))$text.=' Ein Vorsprung auf der Anzeigetafel entstand daraus nicht.';
                    $b[]=self::block($text,array_merge($hm['shot_ids'],$am['shot_ids'],array('score')));
                }
                else
                if($hm['shots'] && $am['shots'])$b[]=self::block('Beide Mannschaften kamen zum Abschluss. '.$home.' verzeichnete '.$hm['shots'].', '.$away.' '.$am['shots'].' Abschlüsse.',array_merge($hm['shot_ids'],$am['shot_ids']));
                elseif($hm['shots'])$b[]=self::block('Die registrierten Abschlüsse kamen von '.$home.'; '.$away.' blieb ohne Abschluss.',array_merge($hm['shot_ids'],$am['shot_ids']));
                else $b[]=self::block('Die registrierten Abschlüsse kamen von '.$away.'; '.$home.' blieb ohne Abschluss.',array_merge($hm['shot_ids'],$am['shot_ids']));
            } elseif($complete && !$shots)$b[]=self::block('Ein Abschluss ist für diesen Spielabschnitt nicht aufgezeichnet.',array('facts.periods'));
            if($complete && $shots<=4)$b[]=self::block('Gemessen an den wenigen Abschlüssen blieb die Begegnung chancenarm.',array('facts.periods'),'assessment','complete_coverage_and_total_shots_lte_4');
            if($complete && $shots>=16 && $score['home']+$score['away']<=1)$b[]=self::block('Viele Abschlüsse, aber wenig Ertrag: Trotz der Versuche fiel höchstens ein Treffer.',array('facts.periods','score'),'assessment','at_least_16_shots_at_most_one_goal');
            foreach($c['facts']['cards'] as $card)if(in_array($card['type'],array('red_card','second_yellow_card'),true) && $card['name']) {
                $after=array_values(array_filter($c['facts']['goals'],function($g)use($card){return $g['event_id']>$card['event_id'];}));
                $team=self::team($c,$card['team_id']);$own=0;$opposition=0;
                foreach($after as $g)if($g['team_id']===$card['team_id'])$own++;else $opposition++;
                $text=$team.' musste nach '.($card['type']==='red_card'?'Rot':'Gelb-Rot').' für '.$card['name'].' in Minute '.self::minute($c,$card['minute']).' in Unterzahl weiterspielen.';
                if($after)$text.=' Im weiteren Verlauf erzielte '.$team.' '.$own.' '.($own===1?'Tor':'Tore').' und kassierte '.$opposition.' '.($opposition===1?'Gegentreffer':'Gegentreffer').'.';
                $b[]=self::block($text,array_merge(array($card['event_id']),array_column($after,'event_id')),'fact','chronology_after_dismissal_no_claim_of_causation');
            }
            if($stage==='full_time') {
                foreach(array_slice($c['facts']['substitutions'],-2) as $sub)if($sub['in'] && $sub['out'])
                    $b[]=self::block(self::team($c,$sub['team_id']).' brachte in Minute '.self::minute($c,$sub['minute']).' '.$sub['in'].' für '.$sub['out'].'.',array($sub['event_id']));
                self::tactics($c,$b,null);
                if (!empty($c['confirmed_facts']['storylines'])) {
                    foreach (array('home', 'away') as $side) {
                        foreach ((array) ($c['confirmed_facts']['storylines'][$side]['youngsters'] ?? array()) as $y) {
                            $yGoals = 0; $yAssists = 0; $ySubbedOut = false; $yMark = null;
                            foreach ((array) ($c['facts']['goals'] ?? array()) as $g) {
                                if (($g['scorer'] ?? '') === $y['name']) $yGoals++;
                                if (($g['assist']['name'] ?? '') === $y['name']) $yAssists++;
                            }
                            foreach ((array) ($c['facts']['substitutions'] ?? array()) as $sub) {
                                if (($sub['out'] ?? '') === $y['name']) { $ySubbedOut = true; break; }
                            }
                            if ($yGoals > 0 || $yAssists > 0) {
                                $b[] = self::block('Nachwuchs-Check: ' . $y['name'] . ' (' . (int) $y['age'] . ') nutzte seine Startelf-Chance eindrucksvoll und sammelte ' . ($yGoals > 0 ? $yGoals . ' ' . ($yGoals === 1 ? 'Tor' : 'Tore') : '') . ($yGoals > 0 && $yAssists > 0 ? ' sowie ' : '') . ($yAssists > 0 ? $yAssists . ' ' . ($yAssists === 1 ? 'Vorlage' : 'Vorlagen') : '') . '.', array('confirmed_facts.storylines'));
                            } elseif ($ySubbedOut) {
                                $b[] = self::block('Nachwuchs-Check: Für Youngster ' . $y['name'] . ' (' . (int) $y['age'] . ') war der Arbeitstag nach der Auswechslung beendet – wichtige Spielpraxis für seine Entwicklung.', array('confirmed_facts.storylines'));
                            } else {
                                $b[] = self::block('Nachwuchs-Check: Talent ' . $y['name'] . ' (' . (int) $y['age'] . ') stand über die volle Distanz auf dem Platz und sammelte wertvolle Erfahrung.', array('confirmed_facts.storylines'));
                            }
                            break;
                        }
                    }
                }
            }
            // No inferred possession percentages, tactic effectiveness, favourites or deserved winner.
            if(!$complete)$b[]=self::block('Für eine vollständige Einordnung des Verlaufs liegt keine lückenlose Ereignisgrundlage vor.',array('quality'));
        }
        return array('version'=>1,'stage'=>$stage,'title'=>$titles[$stage]??'SPIELBERICHT','blocks'=>$b,
            'text'=>$stage==='interim' && !$b?'':implode("\n\n",array_column($b,'text')),
            'quality'=>$c['quality'],'through_event_id'=>$c['facts']['last_event_id']);
    }
    private static function goalParagraph(array $c,array $goals,$period) {
        $parts=array();$ids=array();$leaders=array();
        foreach(array_slice($goals,-8) as $index=>$g) {
            $ids[]=$g['event_id'];$name=$g['scorer'];$team=self::team($c,$g['team_id']);$clock=self::minute($c,$g['minute']);
            $s=$g['score'];$own=$g['team_id']===$c['home']['id']?'home':'away';$other=$own==='home'?'away':'home';
            $assist=$g['assist'] && $g['assist']['name']?' nach Zuspiel von '.$g['assist']['name']:'';
            if($assist!=='')$ids[]=$g['assist']['id'];
            if(!$name || !$s || $g['own_goal']) {
                $parts[]=$g['own_goal'] && $name?'Ein Eigentor von '.$name.' brachte '.$team.' in Minute '.$clock.' einen Treffer.':'In Minute '.$clock.' traf '.$team.'.';continue;
            }
            $penalty=$g['penalty']?' per Elfmeter':'';
            if($s[$own]===$s[$other])$line=$team.' antwortete: '.$name.' glich'.$assist.$penalty.' in Minute '.$clock.' zum '.$s['home'].':'.$s['away'].' aus.';
            elseif($s[$own]-1===$s[$other]) {
                if(isset($leaders[$g['team_id']]))$line='Doch '.$team.' ging erneut in Führung: '.$name.' stellte'.$assist.$penalty.' in Minute '.$clock.' auf '.$s['home'].':'.$s['away'].'.';
                else $line=($index===0 && (int)$g['minute']<=5?'Bereits in Minute '.$clock:'In Minute '.$clock).' brachte '.$name.' '.$team.$assist.$penalty.' mit '.$s['home'].':'.$s['away'].' in Führung.';
                $leaders[$g['team_id']]=true;
            } elseif($s[$own]<$s[$other])$line=$name.' verkürzte'.$assist.$penalty.' in Minute '.$clock.' auf '.$s['home'].':'.$s['away'].'.';
            else {
                $leadIns=array(' legte nach',' erhöhte den Vorsprung',' sorgte für den nächsten Treffer');
                $line=$name.$leadIns[$index%3].' und traf'.$assist.$penalty.' in Minute '.$clock.' zum '.$s['home'].':'.$s['away'].'.';
            }
            $parts[]=$line;
        }
        $prefix=$c['stage']==='full_time'?($period==='first'?'Vor der Pause: ':'Nach dem Seitenwechsel: '):'';
        return array('text'=>$prefix.implode(' ',$parts),'sources'=>$ids);
    }
    private static function comebackArc(array $c) {
        $s=$c['score'];if(abs($s['home']-$s['away'])!==1)return null;
        $winner=$s['home']>$s['away']?'home':'away';$loser=$winner==='home'?'away':'home';$peak=null;$margin=0;
        foreach($c['facts']['goals'] as $g)if(!empty($g['score'])) {
            $lead=$g['score'][$winner]-$g['score'][$loser];if($lead>$margin){$margin=$lead;$peak=$g;}
        }
        if($margin<2 || !$peak)return null;
        // A compact uninterrupted comeback must not erase a winner's intervening goal.
        foreach($c['facts']['goals'] as $g)if($g['event_id']>$peak['event_id']
            && $g['team_id']===$c[$winner]['id'])return null;
        $reply=array_values(array_filter($c['facts']['goals'],function($g)use($peak,$c,$loser){
            return $g['event_id']>$peak['event_id'] && $g['team_id']===$c[$loser]['id'];}));
        if(!$reply)return null;$last=end($c['facts']['goals']);
        if($last['team_id']!==$c[$loser]['id'])return null;
        $text=$c[$winner]['name'].' hatte sich bis Minute '.self::minute($c,$peak['minute']).' einen '.$peak['score']['home'].':'.$peak['score']['away'].'-Vorsprung erspielt.';
        $scorers=array_values(array_unique(array_filter(array_column($reply,'scorer'))));
        $text.=' Doch '.$c[$loser]['name'].' kam noch einmal heran: '.implode(' und ',$scorers).' '.(count($scorers)===1?'verkürzte':'verkürzten');
        $text.=' in '.(count($reply)===1?'Minute ':'den Minuten ').implode(' und ',array_map(function($g)use($c){return self::minute($c,$g['minute']);},$reply)).' auf '.$s['home'].':'.$s['away'].'.';
        $text.=' Der Ausgleich fiel nicht mehr. '.$c[$winner]['name'].' behielt den knappen Vorsprung bis zum Abpfiff.';
        return array('text'=>$text,'sources'=>array_column($c['facts']['goals'],'event_id'));
    }
    private static function tactics(array $c,array &$blocks,$since) {
        foreach($c['facts']['tactics'] as $t)if($since===null || ($t['minute']>=$since && $t['minute']<=$c['minute'])) {
            $change=$t['change'];
            if(in_array('formation_preset',$change['changed_fields'],true) && isset($change['before']['formation_preset'],$change['after']['formation_preset']))
                $blocks[]=self::block(self::team($c,$t['team_id']).' änderte die Formation von '.TacticalSystemService::getPresetLabel($change['before']['formation_preset']).' auf '.TacticalSystemService::getPresetLabel($change['after']['formation_preset']).'.',array($t['event_id']));
        }
    }
    private static function story(array $c,array &$blocks) {
        $goals=$c['facts']['goals'];if(!$goals)return;
        $lastLeader=0;$changes=0;$comeback=array();$trail=array();$sources=array();
        foreach($goals as $g) {
            if(!$g['score'])continue;$sources[]=$g['event_id'];$s=$g['score'];
            $leader=$s['home']===$s['away']?0:($s['home']>$s['away']?$c['home']['id']:$c['away']['id']);
            if($leader){$trail[$leader===$c['home']['id']?$c['away']['id']:$c['home']['id']]=true;if($lastLeader && $leader!==$lastLeader)$changes++;$lastLeader=$leader;}
            if(!$leader && !empty($trail[$g['team_id']]))$comeback[$g['team_id']]=true;
        }
        if($changes)$blocks[]=self::block('Die Führung wechselte im Verlauf der Partie die Seiten.', $sources,'assessment','verified_score_timeline_leader_changed');
        // Equalizers are already narrated in goalParagraph; do not repeat the same conclusion.
        $last=end($goals);$s=$c['score'];$winner=$s['home']===$s['away']?0:($s['home']>$s['away']?$c['home']['id']:$c['away']['id']);
        if($c['stage']==='full_time' && $winner && $last['team_id']===$winner && $last['minute']>=85 && $last['score']) {
            $before=$last['score'];$before[$winner===$c['home']['id']?'home':'away']--;
            if($before['home']===$before['away'] && (int)self::minute($c,$last['minute'])>=85)$blocks[]=self::block('Die Entscheidung fiel spät: Der Treffer in Minute '.self::minute($c,$last['minute']).' gab den Ausschlag.',array($last['event_id']),'assessment','last_goal_turns_draw_into_final_lead_minute_gte_85');
        }
        if(count($goals)>=6)$blocks[]=self::block('Mit '.count($goals).' Treffern entwickelte sich eine torreiche Begegnung.',$sources,'assessment','six_verified_goals');
    }
}
