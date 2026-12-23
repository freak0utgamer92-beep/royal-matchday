<?php

final class SofascoreBrowserPackage {
    public static function read(string $text): array {
        try {
            $data=json_decode($text,true,64,JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException('Die Sofascore-Datei enthält ungültiges JSON.');
        }
        if (!is_array($data)) throw new InvalidArgumentException('Ein Sofascore-JSON-Objekt wird benötigt.');
        $errors=[];$documents=[];
        $har=isset($data['log']);
        $entries=$har?self::fromHar($data,$documents,$errors):($data['players']??[$data]);
        if (!is_array($entries) || !array_is_list($entries) || count($entries)>80) {
            throw new InvalidArgumentException('Ein Paket kann bis zu 80 Spieler enthalten.');
        }
        $players=[];
        foreach ($entries as $entry) {
            try {
                if (!is_array($entry)) throw new InvalidArgumentException('Ungültiger Spielerblock.');
                $player=SofascoreSeasonSource::normalize($entry,$har?'HAR · Saisonstatistik':'JSON · Saisonstatistik');
                $players[]=$player;
                foreach ($player['errors'] as $error) $errors[]='Spieler '.$player['player_id'].' · '.$error;
            } catch (InvalidArgumentException $error) {
                $errors[]=$error->getMessage();
            }
        }
        return ['players'=>$players,'documents'=>$documents,'errors'=>array_values(array_unique($errors))];
    }

    private static function fromHar(array $data,array &$documents,array &$errors): array {
        $entries=$data['log']['entries']??null;
        if (!is_array($entries) || !array_is_list($entries) || count($entries)>1500) {
            throw new InvalidArgumentException('Das HAR muss eine Aufzeichnung mit höchstens 1.500 Anfragen enthalten.');
        }
        $calendars=[];$playerCalendars=[];$splits=[];$profiles=[];$teams=[];$squads=[];
        foreach ($entries as $entry) {
            $url=$entry['request']['url']??null;
            if (!is_string($url) || strlen($url)>700 || ($entry['request']['method']??'')!=='GET'
                || ($entry['response']['status']??0)!==200) continue;
            $parts=parse_url($url);
            if (($parts['scheme']??'')!=='https'
                || !in_array(strtolower($parts['host']??''),['www.sofascore.com','api.sofascore.com','sofascore.com'],true)
                || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])) continue;
            $path=$parts['path']??'';
            $content=$entry['response']['content']??[];
            $body=$content['text']??null;
            if (!is_string($body) || $body==='') continue;
            if (($content['encoding']??'')==='base64') $body=base64_decode($body,true);
            if ($body===false) continue;
            if (preg_match('~^/(?:[a-z]{2}(?:-[a-z]{2})?/)?football/(team|player)/[a-z0-9%-]+/(\d+)/?$~iD',$path,$match)) {
                try {
                    $source=SofascoreHtmlParser::parse($body);
                    if ($source['source']['type']===$match[1] && $source['source']['id']===(int)$match[2] && $source['players']) {
                        $profiles[$match[1].':'.$match[2]]=$source;
                    }
                } catch (InvalidArgumentException $error) {
                    $errors[]='Im HAR konnte ein Profil-Dokument nicht eindeutig ausgewertet werden.';
                }
                continue;
            }
            if (preg_match('~^/api/v1/unique-tournament/(\d+)/seasons$~D',$path,$match)) {
                $payload=json_decode($body,true,64);
                foreach (array_slice((array)($payload['seasons']??[]),0,150) as $season) {
                    $id=SofascoreHtmlParser::id($season['id']??null);
                    if ($id) $calendars[(int)$match[1]][$id]=$season;
                }
                continue;
            }
            if (preg_match('~^/api/v1/(team|player)/(\d+)(/players)?$~D',$path,$match)) {
                $payload=json_decode($body,true,64);
                $id=SofascoreHtmlParser::id($match[2]);
                if (!$id) continue;
                if ($match[1]==='team' && !empty($match[3])) {
                    $squads[$id]=array_slice((array)($payload['players']??[]),0,250);
                } elseif ($match[1]==='team' && SofascoreHtmlParser::id($payload['team']['id']??null)===$id) {
                    $teams[$id]=$payload['team'];
                } elseif ($match[1]==='player' && empty($match[3]) && SofascoreHtmlParser::id($payload['player']['id']??null)===$id
                    && !isset($profiles['player:'.$id])) {
                    $parsed=self::profileDocument(['player'=>$payload['player']]);
                    if ($parsed['players']) $profiles['player:'.$id]=$parsed;
                }
                continue;
            }
            if (preg_match('~^/api/v1/player/(\d+)/statistics/seasons$~D',$path,$match)) {
                $payload=json_decode($body,true,64);
                foreach (array_slice((array)($payload['uniqueTournamentSeasons']??[]),0,100) as $group) {
                    $tournament=SofascoreHtmlParser::id($group['uniqueTournament']['id']??null);
                    if (!$tournament) continue;
                    foreach (array_slice((array)($group['seasons']??[]),0,150) as $season) {
                        $id=SofascoreHtmlParser::id($season['id']??null);
                        if ($id) $playerCalendars[(int)$match[1]][$tournament][$id]=$season;
                    }
                }
                continue;
            }
            if (!preg_match('~^/api/v1/player/(\d+)/unique-tournament/(\d+)/season/(\d+)/(statistics|ratings)/overall$~D',$path,$match)) continue;
            $player=SofascoreHtmlParser::id($match[1]);
            $tournament=SofascoreHtmlParser::id($match[2]);
            $season=SofascoreHtmlParser::id($match[3]);
            $payload=json_decode($body,true,64);
            if (!$player || !$tournament || !$season || !is_array($payload)) continue;
            $splits[$player][$tournament][$season][$match[4]]=$payload;
        }
        foreach ($squads as $id=>$rows) {
            if (isset($profiles['team:'.$id]) || !isset($teams[$id])) continue;
            foreach ($rows as &$row) {
                if (is_array($row) && empty($row['team']['id'])) $row['team']=$teams[$id];
            }
            unset($row);
            $parsed=self::profileDocument(['teamDetails'=>$teams[$id],'players'=>['players'=>$rows]]);
            if ($parsed['players']) $profiles['team:'.$id]=$parsed;
        }
        $documents=array_values($profiles);
        $players=[];
        foreach ($splits as $player=>$tournaments) foreach ($tournaments as $tournament=>$seasons) foreach ($seasons as $season=>$resources) {
            $aggregate=$resources['statistics']??[];
            $ratings=$resources['ratings']['seasonRatings']??[];
            if (!is_array($ratings)) $ratings=[];
            $ratings=array_slice($ratings,0,180);
            $calendar=array_replace($playerCalendars[$player][$tournament][$season]??[],$calendars[$tournament][$season]??[]);
            $end=self::seasonYear($calendar,$ratings,(int)$tournament);
            $stats=$aggregate['statistics']??null;
            $team=$aggregate['team']??[];
            if (!$end || !is_array($stats) || !SofascoreHtmlParser::id($team['id']??null)) {
                $errors[]='Spieler '.$player.' · Wettbewerb '.$tournament.' · Saison '.$season.' · Mannschaft, Zeitraum oder Statistikantwort im HAR fehlt.';
                continue;
            }
            $tournamentData=['id'=>$tournament];
            foreach ($ratings as $rating) {
                $fromEvent=$rating['event']['tournament']['uniqueTournament']??[];
                if (SofascoreHtmlParser::id($fromEvent['id']??null)===$tournament) {
                    $tournamentData=$fromEvent;
                    break;
                }
            }
            $tournamentData['name']??=SofascoreHistory::competitionLabel($tournament);
            $record=['seasonEndYear'=>$end,'team'=>$team,'tournament'=>$tournamentData,'statistics'=>$stats,'seasonRatings'=>$ratings,
                'providerSeasonId'=>$season];
            if (is_int($calendar['startDateTimestamp']??null) && is_int($calendar['endDateTimestamp']??null)) {
                $record['season']=$calendar;
            }
            $players[$player]['playerId']=$player;
            $players[$player]['seasons'][]=$record;
        }
        if (!$players) $errors[]='Keine vollständig zuordenbare Statistikantwort mit Inhalt im HAR erkannt.';
        return array_values($players);
    }

    private static function profileDocument(array $page): array {
        $json=json_encode(['props'=>['pageProps'=>$page]],JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
        return SofascoreHtmlParser::parse('<script id="__NEXT_DATA__" type="application/json">'.$json.'</script>');
    }

    private static function seasonYear(array $calendar,array $ratings,int $competition): int {
        if (is_int($calendar['endDateTimestamp']??null) && $calendar['endDateTimestamp']>0) {
            return (int)gmdate('Y',$calendar['endDateTimestamp']);
        }
        if (preg_match('~^(\d{2}|\d{4})/(\d{2}|\d{4})$~D',(string)($calendar['year']??''),$match)) {
            $first=(int)$match[1];$last=(int)$match[2];
            $first=$first<100?$first+2000:$first;
            $last=$last<100?$last+2000:$last;
            if ($last===$first+1) return $last;
        }
        if (!SofascoreHistory::usesClubCalendar($competition)) return 0;
        $years=[];
        foreach ($ratings as $rating) {
            $event=$rating['event']??[];
            $at=$event['startTimestamp']??null;
            if (SofascoreHtmlParser::id($event['tournament']['uniqueTournament']['id']??null)!==$competition || !is_int($at) || $at<=0) continue;
            $years[(int)gmdate('Y',$at)+((int)gmdate('n',$at)>=7?1:0)]=true;
        }
        return count($years)===1?(int)array_key_first($years):0;
    }
}
