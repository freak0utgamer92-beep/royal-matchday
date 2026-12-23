<?php

final class RfiPlayerComparison {
    public static function ids(mixed $input): array {
        if (is_string($input)) $input=explode(',',$input);
        if (!is_array($input) || count($input)>4) return [];
        $ids=[];
        foreach ($input as $value) {
            if (is_scalar($value) && ctype_digit((string)$value) && (int)$value>0) $ids[(int)$value]=(int)$value;
        }
        return array_values($ids);
    }

    public static function players(DbConnection $db, WebSoccer $website, array $ids, int $cycle=0, bool $detail=false): array {
        if (!$ids) return [];
        $config=PlayerProfilePolicyService::load($db);
        $extra='';
        if ($detail) {
            $available=array_column(RmdSpotlightService::query($db,'SHOW COLUMNS FROM spieler'),'Field');
            $columns=array_map([PlayerGlobalAttributeService::class,'getDbColumnForKey'],PlayerGlobalAttributeService::getAllAttributeKeys());
            $columns=array_intersect(array_merge($columns,['ps_1','ps_2','ps_3']),$available);
            if ($columns) $extra=',P.'.implode(',P.',$columns);
        }
        $placeholders=implode(',',array_fill(0,count($ids),'?'));
        $rows=array_column(RmdSpotlightService::query($db,"SELECT P.id,P.verein_id,P.picture,P.nation,P.age,P.position,
            P.position_main,P.position_second,P.position_third,P.geburtstag,P.groesse,P.starker_fuss,P.w_staerke,P.potenzial,P.marktwert,P.vertrag_spiele,P.pa_1,P.pa_2,P.pa_3,P.pa_4,
            P.pa_5,P.pa_6,P.pa_7,P.pa_8,P.team_type,V.name AS club_name,V.bild AS crest,L.id AS league_id,L.name AS league_name,L.logo AS league_logo $extra,
            COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname))) AS name
            FROM spieler P LEFT JOIN verein V ON V.id=P.verein_id LEFT JOIN liga L ON L.id=V.liga_id
            WHERE P.id IN ($placeholders) AND ".LeagueVisibilityService::publicPlayerLeagueWhere(),array_values($ids)),null,'id');
        $players=[];
        $contexts=[];
        foreach ($ids as $id) {
            if (!isset($rows[$id])) continue;
            $row=$rows[$id];
            $ctx=$contexts[(int)$row['verein_id']]??=PlayerProfilePolicyService::context($website,$db,['team_id'=>$row['verein_id']]);
            $allowed=static fn($key)=>PlayerProfilePolicyService::allowed($key,$config,$ctx);
            if (!$allowed('name')) continue;
            $player=['id'=>$id,'name'=>$row['name']];
            foreach (['picture'=>'image','nation'=>'nationality','age'=>'age','position'=>'main_position',
                'position_main'=>'main_position','w_staerke'=>'overall','potenzial'=>'potential',
                'marktwert'=>'market_value','vertrag_spiele'=>'contract_length','verein_id'=>'club',
                'club_name'=>'club','crest'=>'club','league_id'=>'club','league_name'=>'club','league_logo'=>'club','team_type'=>'club','position_second'=>'secondary_positions',
                'position_third'=>'secondary_positions','geburtstag'=>'birthday','groesse'=>'height','starker_fuss'=>'foot'] as $field=>$policy) {
                $player[$field]=$allowed($policy)?$row[$field]:null;
            }
            if ($detail) {
                $player['number']=null;
                if ($allowed('number') && $allowed('club') && SquadNumberService::isInstalled($db)) {
                    $player['number']=RmdSpotlightService::query($db,"SELECT shirt_number FROM squad_number_assignment WHERE team_id=? AND player_id=? AND player_scope='player' AND squad_scope=?",[(int)$row['verein_id'],$id,$row['team_type']==='reserve'?'reserve':'pro'])[0]['shirt_number']??null;
                }
                $player['career_allowed']=$allowed('career_history');
                $player['attributes']=$allowed('attributes') && $allowed('main_position')
                    ? array_column(PlayerAttributeDefinitionService::getAttributeSlotDisplayRows($row),null,'key'):[];
                $player['attribute_groups']=$allowed('attributes') && $allowed('main_position')
                    ? PlayerGlobalAttributeService::getCategoryRowsForPlayer($row,array_values($player['attributes'])):[];
                $player['playstyles']=[];
                if ($allowed('playstyles')) foreach (['ps_1','ps_2','ps_3'] as $slot) {
                    if (!empty($row[$slot])) $player['playstyles'][]=PlayerPlaystyleCatalog::getLabel($row[$slot]);
                }
                $player['performance']=$allowed('statistics') && $cycle
                    ? PlayerProfileStatsService::rfiCyclePerformance($db,$id,$cycle):[];
                if (!$allowed('form')) unset($player['performance']['grade_avg']);
                $player['history']=$allowed('career_history')?FootballWorldArchive::playerHistory($db,0,0,$id):[];
                foreach ($player['history'] as &$history) {
                    if (!$allowed('club')) $history['club_name']=null;
                    if (!$allowed('overall')) $history['strength']=null;
                    if (!$allowed('market_value') || !$allowed('market_history')) $history['market_value']=null;
                }
                unset($history);
                $player['evolution']=[];
                if ($allowed('overall') && $allowed('career_history')) {
                    foreach (PlayerDevelopmentPipelineService::profileDevelopment($db,$id,false,false) as $period) {
                        foreach ($period['updates']??[] as $update) {
                            if (isset($update['at'],$update['strength'])) $player['evolution'][]=$update;
                        }
                    }
                    usort($player['evolution'],static fn($a,$b)=>$b['at']<=>$a['at']);
                }
                $player['awards']=$allowed('awards') && (new PublicWebsiteService($db,$website))->tableExists(HallOfFameService::T_ENTRY)
                    ? array_slice(HallOfFameService::getPlayerAwardHistory($db,$id),0,8):[];
            }
            $players[$id]=$player;
        }
        return $players;
    }
}
