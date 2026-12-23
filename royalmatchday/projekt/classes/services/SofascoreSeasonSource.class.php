<?php

final class SofascoreSeasonSource {
    // Reserve a range for calendar keys when a saved view contains no provider season ID.
    private const CALENDAR_KEY=1000000000;

    private static function period(int $year): array {
        return ['id'=>self::CALENDAR_KEY+$year,'name'=>($year-1).'/'.substr((string)$year,2),
            'startDateTimestamp'=>gmmktime(0,0,0,7,1,$year-1),
            'endDateTimestamp'=>gmmktime(23,59,59,6,30,$year)];
    }

    public static function normalize(array $data,string $source): array {
        $id=SofascoreHtmlParser::id($data['playerId']??null);
        $entries=$data['seasons']??null;
        if (!$id || !is_array($entries) || !array_is_list($entries) || !$entries || count($entries)>60) {
            throw new InvalidArgumentException('Saison-JSON benötigt playerId und eine Liste seasons mit höchstens 60 Einträgen.');
        }
        $seasons=[];$events=[];$warnings=[];
        foreach ($entries as $index=>$entry) {
            try {
                if (!is_array($entry)) throw new InvalidArgumentException('Ungültiger Eintrag.');
                $team=$entry['team']??[];
                $tournament=$entry['tournament']??[];
                $stats=$entry['statistics']??null;
                $teamId=SofascoreHtmlParser::id($team['id']??null);
                $competitionId=SofascoreHtmlParser::id($tournament['id']??null);
                $year=SofascoreHtmlParser::number($entry['seasonEndYear']??null,2200);
                if (!$teamId || !$competitionId || !$year || $year<1901 || ($stats!==null && !is_array($stats))) {
                    throw new InvalidArgumentException('Vereins-ID, Wettbewerbs-ID, Saisonendjahr und gegebenenfalls Statistikobjekt prüfen.');
                }
                $period=self::period($year);
                if (isset($entry['season'])) {
                    $explicit=$entry['season'];
                    if (!is_array($explicit) || !is_int($explicit['startDateTimestamp']??null) || !is_int($explicit['endDateTimestamp']??null)
                        || $explicit['startDateTimestamp']<=0 || $explicit['endDateTimestamp']<=$explicit['startDateTimestamp']
                        || $explicit['endDateTimestamp']-$explicit['startDateTimestamp']>2*366*86400
                        || (int)gmdate('Y',$explicit['endDateTimestamp'])!==$year) {
                        throw new InvalidArgumentException('Saisondaten widersprechen dem Saisonendjahr.');
                    }
                    $period=array_replace($period,$explicit);
                } elseif ($competitionId===357 && $year===2025) {
                    $period['startDateTimestamp']=gmmktime(0,0,0,6,15,2025);
                    $period['endDateTimestamp']=gmmktime(23,59,59,7,13,2025);
                } elseif (!SofascoreHistory::usesClubCalendar($competitionId) && !SofascoreHistory::isFriendly([
                    'competition_id'=>$competitionId,'competition'=>$tournament['name']??'',
                ])) {
                    throw new InvalidArgumentException('Für diesen Wettbewerb sind ausdrückliche Start- und Enddaten erforderlich.');
                }
                $row=null;
                if ($stats!==null) {
                    $row=SofascoreHtmlParser::season(['season'=>$period,'team'=>$team,'tournament'=>$tournament,
                        'statistics'=>$stats,'coverage'=>$entry['coverage']??'partial','source'=>$source]);
                    if (!$row) throw new InvalidArgumentException('Saisonstatistik ohne gültige Minuten oder Saisonangaben.');
                    $providerId=SofascoreHtmlParser::id($entry['providerSeasonId']??null);
                    if ($providerId) $row['provider_season_id']=$providerId;
                    $key=$row['competition_id'].':'.$row['season_id'].':'.$row['team_id'];
                    if (isset($seasons[$key])) throw new InvalidArgumentException('Saisonstatistik bereits in dieser Datei vorhanden.');
                    $seasons[$key]=$row;
                }
                $ratings=$entry['seasonRatings']??[];
                if (!is_array($ratings) || count($ratings)>180) throw new InvalidArgumentException('Die Einzelspielübersicht ist ungültig oder zu groß.');
                foreach ($ratings as $rating) {
                    $event=is_array($rating)?($rating['event']??[]):[];
                    $eventId=SofascoreHtmlParser::id($rating['eventId']??null);
                    $at=$event['startTimestamp']??null;
                    $value=SofascoreHtmlParser::number($rating['rating']??null,10,true);
                    $home=SofascoreHtmlParser::id($event['homeTeam']['id']??null);
                    $away=SofascoreHtmlParser::id($event['awayTeam']['id']??null);
                    if (!$eventId || SofascoreHtmlParser::id($event['id']??null)!==$eventId || $value===null || $value<3
                        || ($event['status']['type']??'')!=='finished' || !is_int($at)
                        || (isset($rating['startTimestamp']) && $rating['startTimestamp']!==$at)
                        || $at<$period['startDateTimestamp'] || $at>$period['endDateTimestamp']
                        || SofascoreHtmlParser::id($event['tournament']['uniqueTournament']['id']??null)!==$competitionId
                        || !in_array($teamId,[$home,$away],true)) {
                        $warnings[]='Einzelspiel '.($eventId?:'ohne ID').' ohne eindeutigen Spiel-, Mannschafts- oder Wettbewerbsbezug.';
                        continue;
                    }
                    if (isset($events[$eventId])) {
                        if ($events[$eventId]['team_id']!==$teamId || $events[$eventId]['rating']!==$value) {
                            $warnings[]='Widersprüchliche Einzelspielbewertung für Spiel '.$eventId.'.';
                        }
                        continue;
                    }
                    $events[$eventId]=['event_id'=>$eventId,'at'=>$at,'competition_id'=>$competitionId,
                        'competition'=>SofascoreHtmlParser::label($event['tournament']['uniqueTournament']['name']??null),
                        'team_id'=>$teamId,'appearance'=>true,'rating'=>$value,'source'=>'JSON · Einzelspielnote'];
                }
            } catch (InvalidArgumentException $error) {
                $warnings[]='Saisonzeile '.($index+1).' · '.$error->getMessage();
            }
        }
        return ['player_id'=>$id,'events'=>$events,'seasons'=>$seasons,'errors'=>array_values(array_unique($warnings))];
    }

    public static function career(string $html,array $profile,array &$errors): array {
        $dom=new DOMDocument();
        if (!$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)) return [];
        $xpath=new DOMXPath($dom);
        $marker=$xpath->query('//span[normalize-space(.)="Select competition category in career statistics"]')->item(0);
        if (!$marker) return [];
        $container=$marker;
        while ($container->parentNode instanceof DOMElement
            && !$xpath->query('.//span[normalize-space(.)="MP"]',$container)->length) {
            $container=$container->parentNode;
        }
        if (!$xpath->query('.//input[@value="total" and @checked]',$container)->length
            || !$xpath->query('.//span[normalize-space(.)="ASR"]',$container)->length
            || !$xpath->query('.//div[contains(@class,"name:selected-item_total")]/span[normalize-space(.)="Select home/away filter"]',$container)->length) {
            $errors[]='Karriereansicht mit „Allgemein“ und „Gesamt“ speichern.';
            return [];
        }
        $items=[];
        foreach ($xpath->query('.//text()[normalize-space() and not(ancestor::script or ancestor::style)] | .//img[@alt!=""]',$container) as $node) {
            if ($node instanceof DOMElement) $items[]=['club'=>$node->getAttribute('alt')];
            else $items[]=trim($node->nodeValue);
        }
        $begin=array_search('Jahr',$items,true);
        $columns=array_search('MP',$items,true);
        if ($begin===false || $columns===false || array_slice($items,$columns,5)!==['MP','MIN','GLS','AST','ASR']) return [];
        $labels=[];$teams=[];$year=0;
        foreach (array_slice($items,$begin+2,$columns-$begin-2) as $token) {
            if (is_string($token) && preg_match('~^(\d{2})/(\d{2})$~D',$token,$parts) && (int)$parts[2]===(int)$parts[1]+1) {
                $year=2000+(int)$parts[2];
                $labels[]=['year'=>$year,'competition'=>null];
            } elseif ($year && is_array($token)) {
                $teams[$year][]=$token['club'];
            } elseif ($year && is_string($token) && $token!=='') {
                $labels[]=['year'=>$year,'competition'=>$token];
            }
        }
        $values=array_slice($items,$columns+5,count($labels)*5);
        if (count($values)!==count($labels)*5) return [];
        $result=[];$knownClubs=$profile['past_clubs'];
        if ($profile['team_id']) $knownClubs[$profile['team_id']]=$profile['team'];
        $names=[];
        foreach ($knownClubs as $id=>$club) $names[mb_strtolower($club)][]=(int)$id;
        $expanded=[];
        foreach ($labels as $index=>$label) {
            $year=$label['year'];$name=$label['competition'];
            if ($name===null) continue;
            $expanded[$year]=true;
            $competition=SofascoreHistory::competitionId($name);
            $clubs=array_values(array_unique($teams[$year]??[]));
            $ids=count($clubs)===1?($names[mb_strtolower($clubs[0])]??[]):[];
            if (!$competition || count($ids)!==1) {
                $errors[]=$year.' · '.$name.' · Wettbewerb oder Mannschaft im Karriere-HTML ungeklärt.';
                continue;
            }
            [$games,$minutes,$goals,$assists,$rating]=array_slice($values,$index*5,5);
            $integer=static fn($value)=>is_string($value)&&preg_match('/^\d+$/D',$value)?(int)$value:null;
            if ($integer($games)===null || $integer($minutes)===null) continue;
            $period=self::period($year);
            if ($competition===357 && $year===2025) {
                $period['startDateTimestamp']=gmmktime(0,0,0,6,15,2025);
                $period['endDateTimestamp']=gmmktime(23,59,59,7,13,2025);
            }
            $season=SofascoreHtmlParser::season(['season'=>$period,'team'=>['id'=>$ids[0],'name'=>$clubs[0]],
                'tournament'=>['id'=>$competition,'name'=>$name],'source'=>'HTML · Karriere',
                'coverage'=>'partial','statistics'=>['appearances'=>$integer($games),'minutesPlayed'=>$integer($minutes),
                    'goals'=>$integer($goals),'assists'=>$integer($assists),'rating'=>is_string($rating)?str_replace(',','.',$rating):null]]);
            if ($season) $result[$competition.':'.$season['season_id'].':'.$ids[0]]=$season;
        }
        $collapsed=array_diff(array_unique(array_column($labels,'year')),array_keys($expanded));
        if ($collapsed) $errors[]='Karriere ohne Wettbewerbszeilen für '.implode(', ',$collapsed).'. Saison-Gesamtzeilen wurden ausgelassen.';
        return $result;
    }

    public static function visibleSeason(string $html,array $profile,array $transfers,array &$errors): array {
        $dom=new DOMDocument();
        if (!$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)) return [];
        $xpath=new DOMXPath($dom);
        $tokens=[];
        foreach ($xpath->query('//body//text()[normalize-space() and not(ancestor::script or ancestor::style)]') as $node) {
            $tokens[]=trim($node->nodeValue);
        }
        $first=array_search('tournaments',$tokens,true);
        if ($first===false || ($tokens[$first+2]??'')!=='seasons'
            || !preg_match('~^(\d{2})/(\d{2})$~D',$tokens[$first+3]??'',$year) || (int)$year[2]!==((int)$year[1]+1)) return [];
        $competition=SofascoreHistory::competitionId($tokens[$first+1]);
        if (!$competition || !SofascoreHistory::usesClubCalendar($competition)) {
            $errors[]='Saisonansicht · Wettbewerb oder Kalender ungeklärt.';
            return [];
        }
        $period=self::period(2000+(int)$year[2]);
        $moves=[];
        foreach ($transfers as $transfer) {
            $at=$transfer['transferDateTimestamp']??null;
            $id=SofascoreHtmlParser::id($transfer['transferTo']['id']??null);
            if (is_int($at) && $id) $moves[$at]=['id'=>$id,'name'=>$transfer['transferTo']['name']??''];
        }
        ksort($moves,SORT_NUMERIC);
        $team=null;
        foreach ($moves as $at=>$destination) {
            if ($at>$period['endDateTimestamp']) break;
            if ($at>$period['startDateTimestamp'] && ($team['id']??null)!==$destination['id']) {
                $team=null;
                break;
            }
            $team=$destination;
        }
        if (!$team) {
            $errors[]=$profile['name'].' · Mannschaft für die sichtbare Saisonstatistik nicht eindeutig. Saison-JSON kann sie ausdrücklich belegen.';
            return [];
        }
        $fields=['Einsätze'=>'appearances','Gestartet'=>'matchesStarted','Spielminuten insgesamt'=>'minutesPlayed',
            'Tore'=>'goals','Vorlagen'=>'assists','Durchschn. Sofascore-Bewertung'=>'rating',
            'Erwartete Tore (xG)'=>'expectedGoals','Erwartete Vorlagen (xA)'=>'expectedAssists',
            'Großchancen kreiert'=>'bigChancesCreated','Verpasste Großchancen'=>'bigChancesMissed',
            'Schlüsselpässe'=>'keyPassesPerGame','Schüsse gesamt'=>'shotsPerGame','Schüsse aufs Tor pro Spiel'=>'shotsOnTargetPerGame',
            'Erfolgreiche Pässe'=>'accuratePassesPerGame','Präzise Flanken'=>'accurateCrossesPerGame',
            'Tackles pro Spiel'=>'tacklesPerGame','Abgefangene Bälle'=>'interceptionsPerGame',
            'Klärende Aktionen pro Spiel'=>'clearancesPerGame','Geblockte Schüsse pro Spiel'=>'blocksPerGame',
            'Erfolgreiche Dribblings'=>'successfulDribblesPerGame','Gewonnene Zweikämpfe Total'=>'duelsWonPerGame',
            'Gelb'=>'yellowCards','Rot'=>'redCards','Anzahl der Sprints'=>'numberOfSprintsPer90','Höchstgeschwindigkeit'=>'topSpeed'];
        $stats=[];
        for ($i=$first+4,$n=count($tokens)-1;$i<$n && $tokens[$i]!==$profile['name'];$i++) {
            $key=$fields[$tokens[$i]]??null;
            if (!$key || !preg_match('/^(\d+(?:[.,]\d+)?)(?:\s*\((\d+(?:[.,]\d+)?)%\)|\s*km\/h)?$/uD',$tokens[$i+1],$match)) continue;
            $stats[$key]=0+str_replace(',','.',$match[1]);
            if (isset($match[2])) $stats[$key.'SuccessPercentage']=0+str_replace(',','.',$match[2]);
        }
        $row=SofascoreHtmlParser::season(['season'=>$period,'team'=>$team,'tournament'=>['id'=>$competition,'name'=>$tokens[$first+1]],
            'source'=>'HTML · Saisonansicht','coverage'=>'partial','statistics'=>$stats]);
        return $row?[$competition.':'.$row['season_id'].':'.$team['id']=>$row]:[];
    }
}
