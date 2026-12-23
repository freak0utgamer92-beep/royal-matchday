<?php

final class SofascoreHtmlParser {
    public const MAX_FILE_BYTES=3_000_000;
    private const POSITIONS=['GK'=>'T','CB'=>'IV','LB'=>'LV','RB'=>'RV','LWB'=>'LV','RWB'=>'RV','DM'=>'DM','CDM'=>'DM',
        'CM'=>'ZM','AM'=>'OM','CAM'=>'OM','LM'=>'LM','RM'=>'RM','LW'=>'LS','RW'=>'RS','ST'=>'MS','CF'=>'MS'];
    private const STATS=['goals'=>'goals','assists'=>'assists','xg'=>'xg','xa'=>'xa','saves'=>'saves','goalsConceded'=>'goals_conceded',
        'yellowCards'=>'yellow_cards','redCards'=>'red_cards','totalShots'=>'shots','accuratePasses'=>'accurate_passes','totalPasses'=>'passes',
        'tackles'=>'tackles','interceptions'=>'interceptions','duelsWon'=>'duels_won'];
    private const METRICS=['save','claims','distribution','duels','interceptions','passing','creation','finishing','dribbling',
        'aerial','short_passing','long_passing','crossing','handling','sprint','reaction','first_touch'];

    public static function id($value): int {
        return (is_int($value) || (is_string($value) && ctype_digit($value)))
            && $value>0 && $value<=4294967295 ? (int)$value : 0;
    }

    public static function label($value,int $limit=180): string {
        return is_string($value)?mb_substr(trim($value),0,$limit):'';
    }

    public static function number($value,float $max,bool $decimal=false) {
        if ((!is_float($value) && !is_int($value) && !is_string($value)) || !is_numeric($value)
            || !is_finite((float)$value) || $value<0 || $value>$max || (!$decimal && floor((float)$value)!==(float)$value)) return null;
        return $decimal?(float)$value:(int)$value;
    }

    private static function timestamp($value): ?int {
        if (!is_numeric($value) || (float)$value < -2524521600 || (float)$value > 7258118400) return null;
        return (int)$value;
    }

    public static function date($value): string {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$parts)) return '';
        return checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]) && $parts[1]>=1900 && $parts[1]<=2200?$value:'';
    }

    public static function sourceLink(string $url, string $type): int {
        if ($url === '') return 0;
        $parts = parse_url($url);
        if (strlen($url) > 500 || preg_match('/[\\x00-\\x20\\x7f]/', $url)
            || ($parts['scheme'] ?? '') !== 'https'
            || !in_array(strtolower($parts['host'] ?? ''), ['www.sofascore.com', 'sofascore.com'], true)
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
            || !preg_match('~^/(?:[a-z]{2}(?:-[a-z]{2})?/)?football/(team|player)/[a-z0-9][a-z0-9%-]*/([1-9][0-9]*)/?$~i', $parts['path'] ?? '', $path)
            || strtolower($path[1]) !== $type || !($id = self::id($path[2]))) {
            throw new InvalidArgumentException($type === 'team'
                ? 'Bitte einen gültigen HTTPS-Vereinslink von Sofascore eingeben.'
                : 'Bitte einen gültigen HTTPS-Spielerlink von Sofascore eingeben.');
        }
        return $id;
    }

    public static function checkSource(array $parsed, int $teamId, int $playerId): void {
        if (!$teamId && !$playerId) return;
        $source = $parsed['source'];
        if ($source['type'] === 'team' && $teamId && $source['id'] === $teamId) return;
        if ($source['type'] === 'player' && $source['id']) {
            if ($playerId && $source['id'] === $playerId) return;
            if (!$playerId && ($parsed['players'][$source['id']]['profile']['team_id'] ?? 0) === $teamId) return;
        }
        throw new InvalidArgumentException('Der Quelltext passt nicht zum angegebenen Sofascore-Link.');
    }

    public static function parse(string $html): array {
        if (strlen($html)>self::MAX_FILE_BYTES) throw new InvalidArgumentException('Die HTML-Datei ist zu groß.');
        if (!preg_match('/<script\b[^>]*\bid\s*=\s*([\x22\x27])__NEXT_DATA__\1[^>]*>/i',$html,$script,PREG_OFFSET_CAPTURE)) {
            throw new InvalidArgumentException('Kein eingebetteter Sofascore-Datenblock gefunden.');
        }
        $start=$script[0][1]+strlen($script[0][0]);
        $end=stripos($html,'</script>',$start);
        if ($end===false) throw new InvalidArgumentException('Der eingebettete Datenblock ist abgeschnitten.');
        try {
            $payload=json_decode(substr($html,$start,$end-$start),true,64,JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException('Der eingebettete JSON-Datenblock ist beschädigt.');
        }
        $page=$payload['props']['pageProps']??[];
        if (!is_array($page)) throw new InvalidArgumentException('Unbekannter Sofascore-Seitenaufbau.');
        if (is_array($page['player']??null)) {
            $sourceType='player';
            $sourceData=$page['player'];
            if (preg_match('~<link\b(?=[^>]*\brel=["\x27]canonical["\x27])[^>]*\bhref=["\x27]([^"\x27]+)["\x27]~i',$html,$canonical)) {
                $canonicalId=self::sourceLink(html_entity_decode($canonical[1],ENT_QUOTES|ENT_HTML5,'UTF-8'),'player');
                if ($canonicalId!==self::id($sourceData['id']??null)) {
                    throw new InvalidArgumentException('Spieler-ID im gespeicherten Profil widerspricht der Seitenadresse. Bitte das Spielerprofil neu laden.');
                }
            }
            $rows=[['player'=>$page['player'],'events'=>$page['lastYearSummary']??[],'seasons'=>$page['seasonStatistics']??[],
                'transfers'=>$page['transfers']??[]]];
        } elseif (is_array($page['players']['players']??null)) {
            $sourceType='team';
            $sourceData=$page['teamDetails']??[];
            $rows=$page['players']['players'];
        } else {
            throw new InvalidArgumentException('Keine Kader- oder Spielerprofildaten gefunden.');
        }
        if (count($rows)>250) throw new InvalidArgumentException('Der Kader überschreitet 250 Einträge.');
        $players=[]; $errors=[];
        foreach ($rows as $index=>$row) {
            $raw=is_array($row)?($row['player']??$row):[];
            if (!is_array($raw)) $raw=[];
            $id=self::id($raw['id']??null);
            $name=self::label($raw['name']??null);
            if (!$id || $name==='') {
                $errors[]='Spielereintrag '.($index+1).' ohne gültigen Namen oder Sofascore-ID.';
                continue;
            }
            $team=$row['team']??$raw['team']??$page['teamDetails']??[];
            $positions=array_values(array_unique(array_filter(array_map(
                static fn($position)=>is_string($position)?(self::POSITIONS[strtoupper($position)]??null):null,
                (array)($raw['positionsDetailed']??[])
            ))));
            $birthday=self::timestamp($raw['dateOfBirthTimestamp']??null);
            $pastClubs=[];
            foreach (array_slice((array)($row['transfers']??[]),0,60) as $transfer) {
                if (!is_array($transfer)) continue;
                foreach (['transferFrom','transferTo'] as $side) {
                    $clubId=self::id($transfer[$side]['id']??null);
                    if ($clubId) $pastClubs[$clubId]=self::label($transfer[$side]['name']??null);
                }
            }
            $profile=[
                'id'=>$id,'name'=>$name,'slug'=>preg_match('/^[a-z0-9-]+$/i',(string)($raw['slug']??''))?(string)$raw['slug']:'','first'=>self::label($raw['firstName']??null,80),'last'=>self::label($raw['lastName']??null,100),
                'short'=>self::label($raw['shortName']??null),'birthday'=>$birthday!==null?self::date(gmdate('Y-m-d',$birthday)):self::date($raw['dateOfBirth']??null),
                'nationality'=>self::label($raw['country']['name']??$raw['nationality']['name']??null,100),'team_id'=>self::id($team['id']??null),
                'team'=>self::label($team['name']??null),'positions'=>$positions,
                'position_group'=>self::label($raw['position']??null,10),'past_clubs'=>$pastClubs,
            ];
            $events=[];$seasons=[];
            $rawEvents=is_array($row)?($row['events']??$row['lastYearSummary']??[]):[];
            if (!is_array($rawEvents) || count($rawEvents)>600) {
                $errors[]=$name.' hat eine ungültige oder zu umfangreiche Spielübersicht.';
                $rawEvents=[];
            }
            foreach ($rawEvents as $event) {
                if (!is_array($event) || !in_array($event['type']??'event',['event','bench'],true)) continue;
                $match=self::event($event,(array)($page['uniqueTournamentsMap']??[]));
                if ($match) $events[$match['event_id']]=$match;
                else $errors[]=$name.' enthält einen Spieleintrag ohne gültige Kennung, Wettbewerb oder Datum.';
            }
            $rawSeasons=$row['seasons']??$row['seasonStatistics']??[];
            if (is_array($rawSeasons['seasons']??null)) $rawSeasons=$rawSeasons['seasons'];
            foreach (array_slice(is_array($rawSeasons)?$rawSeasons:[],0,100) as $season) {
                $valid=is_array($season)?self::season($season):null;
                if ($valid) $seasons[$valid['competition_id'].':'.$valid['season_id'].':'.$valid['team_id']]=$valid;
                else $errors[]=$name.' enthält einen nicht eindeutig belegten Saisonstatistik-Eintrag.';
            }
            if ($sourceType==='player' && str_contains($html,'Select competition category in career statistics')) {
                $career=SofascoreSeasonSource::career($html,$profile,$errors);
                $seasons=array_replace($career,$seasons);
            } elseif ($sourceType==='player' && str_contains($html,'Spielminuten insgesamt')) {
                $rendered=SofascoreSeasonSource::visibleSeason($html,$profile,(array)($row['transfers']??[]),$errors);
                $seasons=array_replace($rendered,$seasons);
            }
            $players[$id]=['profile'=>$profile,'events'=>$events,'seasons'=>$seasons];
        }
        return ['players'=>$players,'errors'=>array_values(array_unique($errors)),
            'source'=>['type'=>$sourceType,'id'=>self::id($sourceData['id']??null),'name'=>self::label($sourceData['name']??null)]];
    }

    private static function event(array $row,array $tournaments): ?array {
        $event=self::id($row['eventId']??null);
        $competition=self::id($row['uniqueTournamentId']??null);
        $at=self::timestamp($row['timestamp']??null);
        if (!$event || !$competition || !$at || $at<0) return null;
        $tournament=$tournaments[$competition]??[];
        $item=[
            'event_id'=>$event,'competition_id'=>$competition,'competition'=>self::label($tournament['name']??$row['competition']??null),
            'competition_slug'=>self::label($tournament['slug']??null),
            'friendly'=>($tournament['isFriendly']??$row['isFriendly']??false)===true,
            'team_id'=>self::id($row['teamId']??null),'at'=>$at,'appearance'=>($row['type']??'event')==='event',
            'source'=>'HTML · Spielübersicht',
        ];
        $period=self::period((array)($row['season']??[]));
        if ($period && $at>=$period['start'] && $at<=$period['end']) $item['period']=$period;
        $minutes=self::number($row['minutesPlayed']??null,150);
        if ($minutes!==null) $item['minutes']=$minutes;
        $rating=self::number($row['rating']??null,10,true);
        if ($rating!==null && $rating>=3) $item['rating']=$rating;
        foreach (self::STATS as $key=>$target) {
            $value=self::number($row[$key]??null,150,in_array($target,['xg','xa'],true));
            if ($value!==null) $item[$target]=$value;
        }
        return $item;
    }

    private static function period(array $source): ?array {
        $id=self::id($source['id']??null);
        $start=self::timestamp($source['startDateTimestamp']??null);
        $end=self::timestamp($source['endDateTimestamp']??null);
        return $id && $start && $end && $start>0 && $end>$start && $end-$start<=2*366*86400
            ? ['season_id'=>$id,'start'=>$start,'end'=>$end,'name'=>self::label($source['name']??null,120)] : null;
    }

    public static function season(array $row): ?array {
        $period=self::period((array)($row['season']??[]));
        $competition=self::id($row['tournament']['id']??null);
        $team=self::id($row['team']['id']??null);
        $coverage=$row['coverage']??'unknown';
        $stats=$row['statistics']??[];
        if (!is_array($stats)) return null;
        $stats+=['starts'=>$stats['matchesStarted']??null,'ratedMatches'=>$stats['countRating']??null,
            'xg'=>$stats['expectedGoals']??null,'xa'=>$stats['expectedAssists']??null,'duelsWon'=>$stats['totalDuelsWon']??null];
        $minutes=self::number($stats['minutesPlayed']??null,10000);
        if (!$period || !$competition || !$team || !$minutes || !in_array($coverage,['complete','partial','unknown'],true)) return null;
        $item=$period+[
            'competition_id'=>$competition,'competition'=>self::label($row['tournament']['name']??null),
            'competition_slug'=>self::label($row['tournament']['slug']??null),
            'friendly'=>($row['tournament']['isFriendly']??false)===true,
            'team_id'=>$team,'team'=>self::label($row['team']['name']??null),'coverage'=>$coverage,'minutes'=>$minutes,
            'youth'=>($row['tournament']['youth']??false)===true,'metrics'=>[],
            'source'=>self::label($row['source']??'HTML · Saisondaten'),
        ];
        foreach (['appearances'=>'appearances','starts'=>'starts','ratedMatches'=>'rated_matches'] as $key=>$target) {
            $value=self::number($stats[$key]??null,150);
            if ($value!==null) $item[$target]=$value;
        }
        if (isset($item['starts'],$item['appearances']) && $item['starts']>$item['appearances']) return null;
        $rating=self::number($stats['rating']??null,10,true);
        if ($rating!==null && $rating>=3) $item['rating']=$rating;
        foreach (self::STATS as $key=>$target) {
            $value=self::number($stats[$key]??null,in_array($target,['xg','xa'],true)?250:10000,in_array($target,['xg','xa'],true));
            if ($value!==null && (!in_array($target,['goals','assists','yellow_cards','red_cards'],true) || $value<=300)) $item[$target]=$value;
        }
        foreach (self::METRICS as $metric) {
            $key=$metric.'_percentile';
            $percentile=self::number($stats['percentiles'][$key]??null,100,true);
            if ($percentile!==null) $item['metrics'][$key]=$percentile;
        }
        $item['statistics']=[];
        foreach ($stats as $key=>$value) {
            if (count($item['statistics'])>=200) break;
            if (is_string($key) && $key!=='id' && preg_match('/^[a-z][a-zA-Z0-9_]{0,60}$/D',$key)
                && (is_int($value) || is_float($value)) && is_finite((float)$value) && abs($value)<=10_000_000) {
                $item['statistics'][$key]=$value;
            }
        }
        return $item;
    }
}
