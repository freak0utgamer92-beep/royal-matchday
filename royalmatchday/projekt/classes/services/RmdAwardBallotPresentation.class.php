<?php

final class RmdAwardBallotPresentation {
    public static function candidate(array $candidate, array $person, string $category): array {
        $manager = str_starts_with($category, 'coach_');
        $profileId = (int)($person[$manager ? 'user_id' : 'player_id'] ?? 0);
        $labels = match ($category) {
            'liga_bester_torwart' => ['saves'=>'Paraden','save_rate'=>'Paradenquote','conceded'=>'Gegentore','clean_sheets'=>'Zu null','grade'=>'Ø Note'],
            'liga_bester_vertreidiger' => ['tackles'=>'Gewonnene Zweikämpfe','interceptions'=>'Interceptions','games'=>'Spiele','grade'=>'Ø Note'],
            'liga_bester_mittelfeldspieler' => ['pass_rate'=>'Passquote','assists'=>'Vorlagen','chances'=>'Chancen','grade'=>'Ø Note'],
            'liga_bester_stuermer_v2' => ['goals'=>'Tore','assists'=>'Vorlagen','conversion'=>'Chancenverwertung','grade'=>'Ø Note'],
            'liga_nachwuchs_v2', 'liga_durchbruch_v3' => ['age'=>'Alter','minutes'=>'Minuten','games'=>'Spiele','grade'=>'Ø Note','improvement'=>'Indexzuwachs'],
            'coach_season' => ['points'=>'Punkte','wins'=>'Siege','rank'=>'Tabellenplatz'],
            'liga_tor_v3' => [],
            default => ['games'=>'Spiele','goals'=>'Tore','assists'=>'Vorlagen','grade'=>'Ø Note','minutes'=>'Minuten'],
        };
        $statistics = [];
        foreach ($labels as $key=>$label) {
            if (!isset($person[$key]) || !is_numeric($person[$key])) continue;
            $ratio = in_array($key,['save_rate','pass_rate','conversion'],true);
            $decimal = in_array($key,['grade','improvement'],true);
            $value = number_format((float)$person[$key]*($ratio ? 100 : 1),$decimal ? 2 : ($ratio ? 1 : 0),',','.');
            if ($ratio) $value .= ' %';
            $statistics[$label] = $value;
        }
        $parts = preg_split('/\s+/u',trim($candidate['name_snapshot']),-1,PREG_SPLIT_NO_EMPTY);
        $initials = $parts ? mb_substr($parts[0],0,1).(count($parts)>1 ? mb_substr(end($parts),0,1) : '') : '';
        $candidate['initials'] = mb_strtoupper($initials);
        $candidate['portrait_url'] = self::portrait($person,$manager);
        $candidate['profile_page'] = $profileId > 0 ? ($manager ? 'user' : 'player') : '';
        $candidate['profile_id'] = $profileId;
        $candidate['club_name'] = $person['club'] ?? '';
        if (!$candidate['reason'] && $category === 'liga_tor_v3') $candidate['reason'] = $person['stat'] ?? '';
        $candidate['position'] = $person['position'] ?? '';
        $candidate['nation'] = $person['nation'] ?? '';
        $candidate['flag_symbol']=RmdAwardPortal::flag($candidate['nation']);
        $candidate['age'] = $person['age'] ?? null;
        $candidate['statistics'] = $statistics;
        if ($candidate['reason'] === '' && isset($person['position_minutes'],$person['minimum_minutes'])) {
            $candidate['reason'] = sprintf('%s Minuten auf gewerteten Positionen. Mindesteinsatzzeit: %s Minuten.',
                number_format((int)$person['position_minutes'],0,',','.'),number_format((int)$person['minimum_minutes'],0,',','.'));
        }
        return $candidate;
    }

    public static function portrait(array $person,bool $manager=false): string {
        $token=$person['award_portrait']??'';
        if (!$manager && preg_match('/^[0-9a-f]{48}$/D',$token)) {
            return rtrim(getConfig('context_root'),'/').'/award-portrait.php?photo='.$token;
        }
        return self::image($manager?'users':'player',(string)($person['picture']??''));
    }

    public static function image(string $folder,string $file): string {
        if ($file === '' || $file !== basename($file) || str_contains($file,'\\')
            || !is_file(BASE_FOLDER.'/uploads/'.$folder.'/'.$file)) return '';
        return rtrim(getConfig('context_root'),'/').'/uploads/'.$folder.'/'.rawurlencode($file);
    }

    public static function ranking(array $candidates,bool $points): array {
        $rows=[];
        foreach ($candidates as $index=>$candidate) {
            $score=$candidate['score']??[];
            $rows[]=['rank'=>$index+1,'name'=>$candidate['name_snapshot'],'club'=>$candidate['club_name']?:$candidate['details_snapshot'],
                'picture'=>$candidate['portrait_url'],'portrait_url'=>$candidate['portrait_url'],'crest_url'=>$candidate['logo_url'],
                'nation'=>$candidate['nation'],'flag_symbol'=>$candidate['flag_symbol']??'','position'=>$candidate['position'],
                'profile_id'=>$candidate['profile_id'],'profile_page'=>$candidate['profile_page'],'statistics'=>$candidate['statistics'],
                'demo_portrait'=>$candidate['demo_portrait']??null,'points'=>$points?($score['points']??null):null,
                'vote_count'=>isset($score['manager_votes'],$score['jury_votes'])?$score['manager_votes']+$score['jury_votes']:null,
                'places'=>$score['places']??[],'stat'=>$candidate['reason']??''];
        }
        return $rows;
    }

    public static function fields(array $candidates, array $personal): array {
        $count = count(array_filter($candidates,static fn($candidate) => !$candidate['own']));
        return array_slice(RmdCommunityAwards::RANK_FIELDS,0,max(count($personal),min($count,count(RmdCommunityAwards::RANK_FIELDS))),true);
    }
}
