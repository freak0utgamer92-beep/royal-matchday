<?php

final class RmdAwardNominees {
    public static function editions(DbConnection $db,int $now): array {
        $query=static fn($sql,$values=[])=>RmdCommunityAwards::query($db,$sql,$values);
        $editions=[];
        if (RmdCommunityAwards::ready($db)) {
            foreach ($query("SELECT A.id,A.category AS code,A.title AS label,S.name AS season,A.season_id,
                A.league_id,L.name AS league,A.country
                FROM rmd_award_ballot A LEFT JOIN season_cycle S ON S.id=A.season_id LEFT JOIN liga L ON L.id=A.league_id
                WHERE A.released=1 AND A.starts_at<=? AND EXISTS (SELECT 1 FROM rmd_award_candidate N WHERE N.ballot_id=A.id)
                ORDER BY A.season_id DESC,A.starts_at DESC,A.id DESC",[$now]) as $row) {
                $editions[]=$row+['key'=>'liga-'.$row['id'],'kind'=>'league'];
            }
        }
        if (RmdAwardCeremony::ready($db)) {
            foreach ($query("SELECT C.id,C.cycle_id AS season_id,S.name AS season,A.code,A.label,
                0 AS league_id,'' AS league,'' AS country
                FROM rmd_ceremony C JOIN rmd_ceremony_award A ON A.ceremony_id=C.id
                JOIN season_cycle S ON S.id=C.cycle_id
                WHERE C.scope='global' AND C.scheduled_at>0 AND JSON_LENGTH(A.results,'$.nominees')>0
                ORDER BY C.cycle_id DESC,C.id DESC,A.sort_order") as $row) {
                $editions[]=$row+['key'=>'gala-'.$row['id'].'-'.$row['code'],'kind'=>'global'];
            }
        }
        return $editions;
    }

    public static function selection(array $editions,array $input): array {
        $options=[];
        $filtered=$editions;
        foreach (['season_id'=>'season','country'=>'country','league_id'=>'league','code'=>'label'] as $field=>$label) {
            $choices=[];
            foreach ($filtered as $edition) {
                if (!empty($edition[$label])) $choices[(string)$edition[$field]]=$edition[$label];
            }
            $value=$input[$field]??'';
            if (!is_string($value) || !isset($choices[$value])) $value='';
            $options[$field]=['choices'=>$choices,'selected'=>$value];
            if ($value!=='') {
                $filtered=array_values(array_filter($filtered,static fn($edition)=>(string)$edition[$field]===$value));
            }
        }
        $key=$input['edition']??'';
        $indexed=array_column($filtered,null,'key');
        $selected=is_string($key) ? ($indexed[$key]??null) : null;
        return ['options'=>$options,'editions'=>$filtered,'selected'=>$selected??($filtered[0]??null)];
    }

    public static function candidates(DbConnection $db,array $edition,int $now): array {
        $id=(int)$edition['id'];
        if ($edition['kind']==='global') {
            $award=array_column(RmdAwardPortal::globalNominees($db,$id),null,'code')[$edition['code']]??[];
            return self::present($award['nominees']??[],$edition['code']);
        }
        $ballot=RmdCommunityAwards::ballot($db,$id);
        if (!$ballot || !$ballot['released'] || $ballot['starts_at']>$now) return [];
        $rows=RmdCommunityAwards::query($db,'SELECT C.*,N.club_id FROM rmd_award_candidate C
            LEFT JOIN rmd_award_nominee_club N ON N.candidate_id=C.id WHERE C.ballot_id=? ORDER BY C.name_snapshot,C.id',[$id]);
        $frozen=array_column(RmdHybridAwards::snapshot($db,$id)['rules']['ranked_candidates']??[],null,'id');
        $people=[];
        foreach ($rows as $row) {
            $person=$frozen[$row['id']]??[];
            if (str_starts_with($ballot['category'],'coach_')) $person['user_id']??=(int)$row['subject_id'];
            $people[]=array_replace(['name'=>$row['name_snapshot'],'club'=>$row['details_snapshot'],
                'crest'=>$row['club_logo'],'reason'=>$row['reason'],'team_id'=>(int)$row['club_id']],$person);
        }
        $people=RmdAwardPortal::portraits($db,['nominees'=>$people])['nominees'];
        return self::present($people,$edition['code']);
    }

    public static function present(array $people,string $code): array {
        $cards=[];
        foreach ($people as $person) {
            $identity=array_intersect_key($person,array_flip(['name','club','crest','picture','nation','position',
                'age','player_id','user_id','team_id','demo_portrait','award_portrait']));
            $display=RmdAwardPortal::person($identity);
            $stat=RmdAwardBallotPresentation::candidate(['name_snapshot'=>$person['name'],'reason'=>$person['reason']??''],$person,$code);
            $cards[]=$display+['initials'=>$stat['initials'],'statistics'=>$stat['statistics'],'reason'=>$stat['reason']];
        }
        usort($cards,static fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));
        return $cards;
    }
}
