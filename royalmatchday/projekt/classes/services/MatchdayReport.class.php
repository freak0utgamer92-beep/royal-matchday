<?php

/** Shared matchday article for the established League News and forum routes. */
final class MatchdayReport {
    public static function isMatchday(string $category): bool {
        return in_array($category,[LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU,LeagueNewsDataService::CAT_SPIELTAG_BERICHT],true);
    }

    public static function highlights(array $matches,array $standings=[]): array {
        $best=null; $highest=null;
        foreach ($matches as $match) {
            if (!preg_match('/^(\d+):(\d+)$/',$match['score']??'',$score)) continue;
            $pair=$match['home_name'].' – '.$match['away_name'];
            $total=(int)$score[1]+(int)$score[2];
            if (!$highest || $total>$highest['total']) {
                $highest=['label'=>'Torreichste Begegnung','title'=>$pair,'detail'=>$match['score'].' · '.$total.' Tore','total'=>$total];
            }
            $players=[];$previous=[0,0];$last=null;
            foreach ($match['postgame_detail_lines']??[] as $line) {
                if (!preg_match('/^\s*(\d+)\. Minute\s+(\d+):(\d+)\s+(.+?)(?: \(Vorlage: (.+)\))?\s*$/u',$line,$parts)) continue;
                $now=[(int)$parts[2],(int)$parts[3]];
                if (array_sum($now)!==array_sum($previous)+1 || $now[0]<$previous[0] || $now[1]<$previous[1]) { $players=[]; break; }
                $club=$now[0]>$previous[0]?$match['home_name']:$match['away_name'];
                $key=$club.'|'.$parts[4];
                $players[$key]['goals']=($players[$key]['goals']??0)+1;
                $players[$key]['name']=$parts[4];$players[$key]['club']=$club;
                $last=['key'=>$key,'minute'=>$parts[1],'before'=>$previous];$previous=$now;
            }
            if ($previous!==[(int)$score[1],(int)$score[2]]) continue;
            foreach ($players as $key=>$player) {
                $decisive=$last && $last['key']===$key && $last['before'][0]===$last['before'][1] && $score[1]!==$score[2];
                $rank=$player['goals']*2+(int)$decisive;
                if (!$best || $rank>$best['rank']) {
                    $best=['label'=>'Herausragender Spieler','title'=>$player['name'],'club'=>$player['club'],
                        'detail'=>$pair.' ('.$match['score'].') · '.$player['goals'].($player['goals']===1?' Tor':' Tore')
                            .($decisive?' · Siegtreffer in der '.$last['minute'].'. Minute.':'.'),'rank'=>$rank];
                }
            }
        }
        $series=null;
        foreach ($standings as $row) {
            $form=$row['form']??[];
            if (count($form)<3 || in_array('N',$form,true)) continue;
            $points=count(array_keys($form,'S',true))*3+count(array_keys($form,'U',true));
            if (!$series || $points>$series['points']) {
                $series=['label'=>'Serie','title'=>$row['name'],'detail'=>'Seit '.count($form).' Ligaspielen ungeschlagen · '.$points.' Punkte aus diesen Spielen.','points'=>$points];
            }
        }
        return array_values(array_filter([$best,$highest,$series]));
    }

    public static function fixtures(DbConnection $db,int $seed): array {
        $fixture=RmdSpotlightService::query($db,"SELECT id,liga_id,saison_id,spieltag,spieltyp,pokalname,pokalrunde,pokalgruppe FROM spiel WHERE id=? AND spieltyp IN ('Ligaspiel','Pokalspiel')",[$seed])[0]??null;
        if (!$fixture) return [];
        $cup=$fixture['spieltyp']==='Pokalspiel';
        $where=$cup?"M.pokalname=? AND COALESCE(M.pokalrunde,'')=? AND COALESCE(M.pokalgruppe,'')=?":"M.liga_id=?";
        $args=[$fixture['saison_id'],$fixture['spieltag'],$fixture['spieltyp'],...($cup?[$fixture['pokalname'],$fixture['pokalrunde']??'',$fixture['pokalgruppe']??'']:[$fixture['liga_id']])];
        return RmdSpotlightService::query($db,"SELECT M.id,M.datum,M.liga_id,M.saison_id,M.spieltag,M.berechnet,M.pokalname,M.pokalrunde,M.home_tore,M.gast_tore,
            M.home_verein AS home_team_id,M.gast_verein AS away_team_id,H.name AS home_name,G.name AS guest_name FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
            WHERE M.saison_id=? AND M.spieltag=? AND M.spieltyp=? AND $where ORDER BY M.datum,M.id",$args);
    }

    public static function roundLabel(array $fixture): string {
        $day=(int)($fixture['spieltag']??$fixture['matchday']??0);
        $cup=trim($fixture['pokalrunde']??'');
        return $cup!==''?$cup.($day>0?' · '.$day.'. Spieltag':''):$day.'. Spieltag';
    }

    public static function narrative(array $match,bool $review): array {
        $home=$match['home_name'];
        $away=$match['guest_name'];
        if (!$review) {
            $heading=$home.' empfängt '.$away;
            $date=(int)($match['datum']??0);
            $paragraphs=[$date ? 'Am '.date('d.m.Y um H:i',$date).' Uhr trifft '.$home.' zu Hause auf '.$away.'.' : $home.' hat gegen '.$away.' Heimrecht. Der Anstoß steht noch nicht fest.'];
            $left=$match['home_standing']??null;
            $right=$match['away_standing']??null;
            if ($left && $right && ($left['played'] || $right['played'])) {
                $gap=abs($left['pts']-$right['pts']);
                if ($left['rank']<=3 && $right['rank']<=3) $heading=$home.' und '.$away.' treffen im Spitzenspiel aufeinander';
                elseif ($gap<=3) $heading=$home.' gegen '.$away.' im direkten Punkteduell';
                $paragraphs[]=$home.' geht als '.$left['rank'].'. mit '.$left['pts'].' Punkten in die Partie, '.$away.' steht auf Rang '.$right['rank'].' bei '.$right['pts'].' Punkten. '
                    .($gap===0?'Beide beginnen den Spieltag punktgleich.':($gap<=3?'Der Abstand liegt innerhalb der Reichweite eines Sieges.':'Zwischen beiden Mannschaften liegen '.$gap.' Punkte.'));
                foreach ([$home=>$left,$away=>$right] as $club=>$row) {
                    if (!$row['played']) continue;
                    $form=$row['form']??[];
                    $points=count(array_keys($form,'S',true))*3+count(array_keys($form,'U',true));
                    $paragraph=$club.' hat nach '.$row['played'].' Ligaspielen '.$row['gf'].' Treffer erzielt und '.$row['ga'].' Gegentore kassiert.';
                    if ($form) $paragraph.=' Aus den jüngsten '.count($form).' Partien holte der Verein '.$points.' Punkte.';
                    $paragraphs[]=$paragraph;
                }
            } elseif ($left && $right) {
                $paragraphs[]='In dieser Saison haben beide Vereine vor dem Anstoß noch kein Ligaspiel gewertet bekommen. Das erste Ergebnis bestimmt, mit wie vielen Punkten sie in die nächste Runde gehen.';
            }
            return ['heading'=>$heading,'text'=>implode("\n\n",$paragraphs)];
        }
        if ((string)$match['berechnet']!=='1') return ['heading'=>$home.' gegen '.$away,'text'=>'Für die Begegnung liegt noch kein bestätigtes Ergebnis vor.'];
        $h=(int)$match['home_tore'];
        $a=(int)$match['gast_tore'];
        $winner=$h>$a?$home:$away;
        $heading=$h===$a?($h===0?'Torlos zwischen '.$home.' und '.$away:$home.' und '.$away.' teilen die Punkte')
            :($winner.(abs($h-$a)>=3?' gewinnt deutlich':($h>$a?' setzt sich zu Hause durch':' gewinnt auswärts')));
        $paragraphs=[$h===$a
            ? "$home und $away haben sich $h:$a getrennt."
            : "Endstand zwischen $home und $away: $h:$a. ".$winner.' entschied die Begegnung für sich.'];
        $goals=[];
        $score=[0,0];
        foreach ($match['postgame_detail_lines']??[] as $line) {
            if (!preg_match('/^\s*(\d+)\. Minute\s+(\d+):(\d+)\s+(.+?)(?: \(Vorlage: (.+)\))?\s*$/u',$line,$parts)) continue;
            $next=[(int)$parts[2],(int)$parts[3]];
            if ($next[0]<$score[0] || $next[1]<$score[1] || array_sum($next)!==array_sum($score)+1) {
                $goals=[];break;
            }
            $goals[]=['minute'=>(int)$parts[1],'score'=>$next,'name'=>$parts[4],'assist'=>$parts[5]??'',
                'side'=>$next[0]>$score[0]?$home:$away];
            $score=$next;
        }
        if ($goals && $score===[$h,$a]) {
            $previous=[0,0];
            $lastGoal=end($goals);
            $counts=array_count_values(array_column($goals,'name'));
            if ($lastGoal['minute']>=80 && ($h===$a || abs($h-$a)===1)) {
                $heading=$lastGoal['name'].($h===$a?' trifft spät zum Ausgleich':' entscheidet die Partie in Minute '.$lastGoal['minute']);
            } elseif (max($counts)>=2) {
                $scorer=array_search(max($counts),$counts,true);
                $heading=$scorer.' trifft '.(max($counts)===2?'doppelt':max($counts).'-mal').' bei '.$home.' gegen '.$away;
            }
            $halves=[[],[]];
            foreach ($goals as $goal) {
                [$left,$right]=$goal['score'];
                $margin=$left-$right;
                $oldMargin=$previous[0]-$previous[1];
                $time='In der '.$goal['minute'].'. Minute';
                if ($margin===0) $sentence="$time glich {$goal['name']} für {$goal['side']} zum $left:$right aus.";
                elseif ($oldMargin===0) $sentence="$time brachte {$goal['name']} {$goal['side']} mit $left:$right in Führung.";
                elseif (abs($margin)>abs($oldMargin)) $sentence="$time baute {$goal['name']} den Vorsprung auf $left:$right aus.";
                else $sentence="$time verkürzte {$goal['name']} auf $left:$right.";
                if ($goal['assist']!=='') $sentence.=' Die Vorlage kam von '.$goal['assist'].'.';
                $halves[(int)($goal['minute']>45)][]=$sentence;
                $previous=$goal['score'];
            }
            foreach (array_filter($halves) as $sentences) $paragraphs[]=implode(' ',$sentences);
            if (max($counts)>1 && $h!==$a) {
                $scorer=array_search(max($counts),$counts,true);
                $paragraphs[]=$scorer.' war '.$counts[$scorer].'-mal erfolgreich. '
                    .($lastGoal['minute']>=80 && abs($h-$a)===1?'Der letzte Treffer fiel erst in der Schlussphase.':'Den Schlusspunkt setzte '.$lastGoal['name'].'.');
            }
        } elseif ($h===0 && $a===0) {
            $paragraphs[]='Keine Mannschaft erzielte einen Treffer. Für die Heim- und die Auswärtsseite blieb damit jeweils die Null stehen.';
        }
        $left=$match['home_standing']??null;
        $right=$match['away_standing']??null;
        if ($left && $right) {
            $paragraphs[]=$home.' steht nach der Auswertung mit '.$left['pts'].' Punkten auf Platz '.$left['rank'].'. '
                .$away.' belegt mit '.$right['pts'].' Punkten Rang '.$right['rank'].'.';
        }
        return ['heading'=>$heading,'text'=>implode("\n\n",$paragraphs)];
    }

    public static function draft(array $fixtures,string $competition,bool $review): array {
        $blocks=[];$lead=$fixtures[0]??null;
        if (!$lead) return ['title'=>'','blocks'=>[]];
        if ($review) {
            $finished=array_values(array_filter($fixtures,static fn($m)=>(string)$m['berechnet']==='1'));
            if ($finished) {
                usort($finished,static fn($a,$b)=>abs($b['home_tore']-$b['gast_tore'])<=>abs($a['home_tore']-$a['gast_tore'])
                    ?: (($b['home_tore']+$b['gast_tore'])<=>($a['home_tore']+$a['gast_tore'])));
                $lead=$finished[0];
            }
        }
        $leadText=self::narrative($lead,$review);
        $title=$competition.' · '.$leadText['heading'];
        $leadParagraph=explode("\n\n",$leadText['text'],2)[0];
        $intro=$leadParagraph;
        if ($review && isset($finished) && count($finished)===count($fixtures)) {
            $goals=array_sum(array_column($finished,'home_tore'))+array_sum(array_column($finished,'gast_tore'));
            $intro.="\n\nIn den ".count($fixtures).' Begegnungen der Runde fielen insgesamt '.$goals.' Tore.';
        } elseif (!$review && count($fixtures)>1) {
            $intro.="\n\nDer Spielplan umfasst ".count($fixtures).' Begegnungen. '.$fixtures[1]['home_name'].' hat gegen '.$fixtures[1]['guest_name'].' Heimrecht.';
        }
        $blocks[]=['type'=>LeagueNewsDataService::BLK_TEXT,'content'=>['body'=>$intro]];
        foreach ($fixtures as $fixture) $blocks[]=['type'=>LeagueNewsDataService::BLK_MATCH,
            'content'=>['spiel_id'=>(int)$fixture['id'],'auto_text'=>true]+self::narrative($fixture,$review)];
        return ['title'=>mb_substr($title,0,240),'blocks'=>$blocks];
    }

    public static function fromNews(WebSoccer $website,DbConnection $db,int $id): string {
        $news=LeagueNewsDataService::getNewsById($db,$id);
        if (!$news || !self::isMatchday($news['category'])) return '';
        $blocks=LeagueNewsDataService::decodeBlocksFromRows($website,$db,LeagueNewsDataService::getBlocksForNews($db,$id));
        return self::render($website,$db,$news,$blocks);
    }

    public static function render(WebSoccer $website,DbConnection $db,array $news,array $blocks): string {
        $review=$news['category']===LeagueNewsDataService::CAT_SPIELTAG_BERICHT;
        $leagueId=(int)$news['liga_id'];$seed=0;$saved=[];$intro=[];$after=[];$last=null;
        foreach ($blocks as $block) {
            $content=$block['content'];
            if ($block['type']===LeagueNewsDataService::BLK_MATCH && ($mid=(int)($content['match_id']??$content['spiel_id']??0))) {
                $seed=$seed?:$mid;
                $last=$mid;
                $saved[$mid]=$content;
            } elseif ($block['type']===LeagueNewsDataService::BLK_TEXT && trim($content['body']??'')!=='') {
                if (!$seed) $intro[]=$content['body'];
                elseif ($last && trim($saved[$last]['text']??'')==='') $saved[$last]['text']=$content['body'];
                else $after[]=$content['body'];
                $last=null;
            } elseif ($block['type']===LeagueNewsDataService::BLK_LIST) {
                $after[]=implode("\n",(array)($content['items']??[]));$last=null;
            } elseif ($block['type']===LeagueNewsDataService::BLK_TEAM_ROW) {
                $after[]=trim(($content['club_name']??'')."\n".($content['text']??''));$last=null;
            } elseif ($block['type']===LeagueNewsDataService::BLK_DIVIDER) $last=null;
        }
        if (!$fixtures=self::fixtures($db,$seed)) return '';
        $first=$fixtures[0];
        $cup=trim($first['pokalname']??'');
        if ((!$cup && (int)$first['liga_id']!==$leagueId) || ($cup && $cup!==trim($news['cup_pokalname']??''))) return '';
        $league=RmdSpotlightService::query($db,'SELECT name,logo,is_reserve FROM liga WHERE id=?',[$leagueId])[0]??[];
        $name=$cup?:($league['name']??'Wettbewerb');
        $round=self::roundLabel($first);
        $root=rtrim((string)$website->getConfig('context_root'),'/').'/';
        $logo=(!$cup?ClubCenterService::asset('uploads/league',$league['logo']??null):null)??ClubCenterService::competitionLogo($db,$name);
        $cover=$news['cover']??(!empty($news['id'])?LeagueNewsDataService::getHeroImageUrl($website,$db,(int)$news['id']):'');
        if (!$cover) $cover=$root.'img/assets/stadium/asset_stadium_default_large_night.webp';
        $season=(int)$first['saison_id'];$matchday=(int)$first['spieltag'];
        $news['season']=RmdSpotlightService::query($db,'SELECT name FROM saison WHERE id=?',[$season])[0]['name']??'';
        $news['author']=!empty($news['author_user_id'])
            ?(RmdSpotlightService::query($db,'SELECT nick FROM user WHERE id=?',[(int)$news['author_user_id']])[0]['nick']??'')
            :'';
        $standings=$cup?[]:LeagueNewsDataService::getLeagueNewsMatchdayStandings($website,$db,$leagueId,$season,$matchday,$review?'review':'preview');
        $previousRound=$review?$matchday:$matchday-1;
        $previousRanks=$standings && $previousRound>1
            ?array_column(LeagueNewsDataService::getLeagueNewsMatchdayStandings($website,$db,$leagueId,$season,$previousRound,'preview'),'rank','team_id')
            :[];
        $markers=$standings && empty($league['is_reserve'])
            ?LeagueTablePresentationService::buildSystemMarkers($db,$leagueId,count($standings))
            :[];
        $ranks=array_column($standings,null,'team_id');
        $context=$cup?[]:LeagueNewsDataService::getMatchdayArticleContext($website,$db,$leagueId,$season,$matchday,$review);
        $matches=[];
        foreach ($fixtures as $fixture) {
            $mid=(int)$fixture['id'];
            $match=$saved[$mid]??[];
            if (!isset($match['match_id'])) $match+=LeagueNewsDataService::buildMatchHighlightBlockForView($website,$db,$mid)['content']??[];
            foreach (['home','away'] as $side) $match[$side.'_standing']=$ranks[$match[$side.'_team_id']??0]??null;
            if (!$review && !$cup) {
                $match['home_form']=$match['home_standing']['form']??[];
                $match['away_form']=$match['away_standing']['form']??[];
            }
            $copy=self::narrative($match+$fixture,$review);
            foreach ($copy as $key=>$value) {
                if (!empty($match['auto_text']) || trim($match[$key]??'')==='') $match[$key]=$value;
            }
            $matches[]=$match;
        }
        $highlights=$review?self::highlights($matches,$standings):[];
        $next=$review?($context['next_matches']??[]):[];
        $nextTitle=$next?'Nächster Spieltag · '.(int)$context['next_matchday'].'. Spieltag':'';
        if ($review && $cup) {
            $nextSeed=RmdSpotlightService::query($db,"SELECT id,pokalrunde FROM spiel WHERE saison_id=? AND spieltyp='Pokalspiel' AND pokalname=?
                AND datum>? AND (COALESCE(pokalrunde,'')<>? OR spieltag>?) ORDER BY datum,id LIMIT 1",
                [$season,$cup,max(array_column($fixtures,'datum')),$first['pokalrunde']??'',$matchday])[0]??null;
            if ($nextSeed) {
                $nextTitle='Nächste Runde · '.($nextSeed['pokalrunde']?:$cup);
                foreach (self::fixtures($db,(int)$nextSeed['id']) as $future) {
                    $data=LeagueNewsDataService::buildMatchHighlightBlockForView($website,$db,(int)$future['id'])['content']??[];
                    $next[]=['id'=>$future['id'],'date_label'=>$data['match_datetime']??'','home_name'=>$future['home_name'],'away_name'=>$future['guest_name'],
                        'home_logo_url'=>$data['home_logo_url']??'','away_logo_url'=>$data['away_logo_url']??''];
                }
            }
        }
        if (!$after && $next) {
            $nextFirst=$next[0];
            $after[]=($cup?'In der nächsten Runde trifft ':'Am nächsten Spieltag trifft ').$nextFirst['home_name'].' auf '.$nextFirst['away_name'].'. Insgesamt sind '.count($next).' Begegnungen angesetzt.';
        }
        $metrics=$review?($context['metrics']??[]):[];
        if ($review && $cup) {
            $finished=array_filter($fixtures,static fn($m)=>(string)$m['berechnet']==='1');
            $metrics=['matches'=>count($fixtures),'goals'=>count($finished)===count($fixtures)
                ?array_sum(array_column($finished,'home_tore'))+array_sum(array_column($finished,'gast_tore')):null];
        }
        if (!$intro) $intro[]=self::draft($fixtures,$name,$review)['blocks'][0]['content']['body'];
        return self::renderArticle($website,compact('news','review','fixtures','matches','name','round','root','logo',
            'cover','intro','standings','previousRanks','markers','metrics','highlights','next','nextTitle','after'));
    }

    public static function renderArticle(WebSoccer $website,array $article): string {
        extract($article,EXTR_SKIP);
        $e=[PublicWebsiteService::class,'escape'];
        $url=static fn(string $page,int $id)=>$website->getInternalUrl($page,'id='.$id,true);
        $photo=static function(?string $src,string $name,int $size) use ($e): string {
            return $src?'<img src="'.$e($src).'" alt="" width="'.$size.'" height="'.$size.'" style="width:'.$size.'px;height:'.$size.'px;max-width:100%;object-fit:contain;vertical-align:middle">':
                '<span aria-hidden="true" style="display:inline-grid;place-items:center;min-width:2.5em;min-height:2.3em;background:#eaf3fc;border-radius:8px;font-weight:700">'.$e(mb_strtoupper(mb_substr($name,0,3))).'</span>';
        };
        $inline=static function(string $text) use ($e): string {
            return preg_replace(['/\*\*([^*\r\n]+)\*\*/u','/(?<![\pL\pN])_([^_\r\n]+)_(?![\pL\pN])/u'],
                ['<strong>$1</strong>','<em>$1</em>'],$e($text));
        };
        $paragraphs=static function(string $body) use ($inline): string {
            $result='';
            foreach (preg_split('/\R\h*\R/u',trim($body))?:[] as $text) {
                if ($text==='') continue;
                $lines=preg_split('/\R/u',$text);
                if (str_starts_with($text,'## ') && count($lines)===1) {
                    $result.='<h4>'.$inline(substr($text,3)).'</h4>';
                } elseif (count(array_filter($lines,static fn(string $line): bool => str_starts_with($line,'- ')))===count($lines)) {
                    $result.='<ul>'.implode('',array_map(static fn($line)=>'<li>'.$inline(substr($line,2)).'</li>',$lines)).'</ul>';
                } else {
                    $result.='<p style="margin:0 0 .85em">'.nl2br($inline($text),false).'</p>';
                }
            }
            return $result;
        };
        $card='background:#fff;border:1px solid #d3deec;border-radius:12px;padding:clamp(12px,2.4vw,25px);margin:0 0 15px';
        ob_start();
        require BASE_FOLDER.'/content/matchday-report.php';
        return (string)ob_get_clean();
    }
}
