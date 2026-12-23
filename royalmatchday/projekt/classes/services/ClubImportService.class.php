<?php

final class ClubImportService {
    public static function preview(DbConnection $db,array $family,array $matches=[]): array {
        $day=RmdTestSeasonCenter::seasonTimestamp($db);
        $rosters=[];$unique=[];$plans=[];$linked=[];$positionUpdates=[];
        foreach ($matches as $id=>$match) {
            if ($match['target'] && (isset($match['source']['strength']) || !empty($match['source']['position_hint'])) && in_array($match['status'],['matched','review'],true)) {
                $linked[$match['target']['tm']]=['id'=>$id,'status'=>$match['status'],'source'=>$match['source'],
                    'name_variant'=>$match['name_variant'],'confirmed_link'=>$match['confirmed_link']];
            }
        }
        $schemas=[];
        $youthShown=false;
        $mainContext=reset($family['teams'])['context']??[];
        $mainHeader=$mainContext['header']??[];
        $seniorReference=CompetitionStrengthService::knownImportCompetition((string)(($mainHeader['league']??'')?:($mainHeader['league_code']??'')),(string)($mainHeader['country']??''));
        foreach ($family['teams'] as $teamId=>$team) {
            $squad=$team['type'];
            if ($squad!=='first' && ($squad!=='youth' || empty($team['youth_source']) || $youthShown)) continue;
            $youth=$squad==='youth';
            if ($youth) {
                $team['context']['rmd_parent_id']=(int)($family['existing']??0);
                $team['context']['rmd_parent_reference']=$seniorReference;
            }
            $youthShown=$youthShown || $youth;
            $scope=$youth?'youthplayer':'player';
            $table=$youth?'youthplayer':'spieler';
            $schema=$schemas[$table]??=array_column(RmdSpotlightService::query($db,"SHOW COLUMNS FROM $table"),'Type','Field');
            $rosters[$teamId]=[];
            foreach ($team['context']['squad']??[] as $index=>$sourceRow) {
                $tm=(int)($sourceRow['tm_player_id']??0);
                $name=(string)($sourceRow['full_name']??'');
                $birth=TransfermarktImportService::normalizeImportedBirthday((string)($sourceRow['birthday']??''));
                $youthAge=$youth?YouthPlayersDataService::eligibleYouthAge($birth,$day):null;
                $identity=ExternalPlayerIdentityService::identifyTransfermarkt($db,$tm,$name,$birth??'');
                $stored=$identity['player']['row']??[];
                $main=$stored['position_main']??$sourceRow['position_main_code']??'';
                $positions=TransfermarktImportService::importPositions(
                    $main?:PlayerAttributeDefinitionService::defaultMainPositionFromGroup($sourceRow['position_group']??'Mittelfeld'),
                    $stored?$stored['position_second']??null:$sourceRow['position_second_code']??null,
                    $stored?$stored['position_third']??null:$sourceRow['position_third_code']??null
                );
                $status=match(true) {
                    $identity['status']==='conflict' || $tm<1=>'identity',
                    !$birth=>'birthday',
                    $youth && $youthAge===null=>'age',
                    $identity['status']!=='unmapped'=>'existing',
                    default=>'ready',
                };
                $association=$linked[$tm]??null;
                $fallback=$rated=null;
                if ($status==='ready') {
                    $sourceRow['birthday']=$birth;
                    $sourceRow['age']=$youthAge??$sourceRow['age']??null;
                    $fallback=PlayerDataEngineService::planClubImport($db,$sourceRow,$positions,$squad,$team['context'],$schema,null);
                    $rated=isset($association['source']['strength'])?PlayerDataEngineService::planClubImport(
                        $db,$sourceRow,$positions,$squad,$team['context'],$schema,$association['source']
                    ):null;
                    $plans[$scope][$tm]=['fallback'=>$fallback,'fm'=>$rated,
                        'position_fm'=>TransfermarktImportService::mergeImportPositions($positions,$association['source']??null),
                        'position_fm_id'=>$association['id']??null];
                }
                $storedPlan=$stored?['strength'=>$stored[$scope==='youthplayer'?'strength':'w_staerke']??$stored['w_staerke']??$stored['strength']??null,
                    'potential'=>$stored['potenzial']??null,'target'=>null,'columns'=>[],'competition'=>'Bestandswerte']:null;
                $positionBase=$stored?array_values(array_unique(array_merge($positions,TransfermarktImportService::importPositions(
                    $positions[0],$sourceRow['position_second_code']??null,$sourceRow['position_third_code']??null
                )))):$positions;
                $positionVariants=['fallback'=>TransfermarktImportService::mergeImportPositions($positionBase,null),
                    'fm'=>TransfermarktImportService::mergeImportPositions($positionBase,$association['source']??null)];
                $storedClub=(int)($stored['verein_id']??$stored['team_id']??0);
                if ($status==='existing' && !empty($stored['position_main']) && $storedClub>0
                    && $storedClub===(int)($family['existing']??0) && $identity['player']['scope']===$scope
                    && ($positionVariants['fm']!==$positions || $positionVariants['fallback']!==$positions)) {
                    $positionUpdates[$teamId][$tm]=[
                        'scope'=>$identity['player']['scope'],'id'=>(int)$stored['id'],'main'=>$stored['position_main'],
                        'birthday'=>$stored['geburtstag']??null,'club'=>$storedClub,
                        'fm_id'=>$association['id']??null,'positions'=>$positionVariants,
                    ];
                }
                $entry=['birthday'=>$birth,'market_value'=>max(0,(int)($sourceRow['marktwert_eur']??0)),
                    'import_status'=>$status,'target_squad'=>$squad,'selectable'=>in_array($status,['ready','existing'],true),
                    'contract_end'=>$sourceRow['transfermarkt_contract_end']??null,'loan_note'=>$sourceRow['transfermarkt_loan_note']??'',
                    'fallback'=>$fallback,'rated'=>$rated,'association'=>in_array($status,['ready','existing'],true)?$association:null,
                    'current'=>$storedPlan,'profile_state'=>$sourceRow['profile_state']??'Nur Kaderdaten',
                    'positions'=>implode(' / ',$positions),
                    'position_variants'=>$positionVariants,
                    'name'=>$name,'tm'=>$tm,'status'=>$identity['status']];
                $rosters[$teamId][]=$entry;
                $key=$tm?'tm:'.$tm:$teamId.':'.$index;
                $unique[$key]??=$entry;
            }
        }
        return ['rosters'=>$rosters,'unique'=>$unique,'plans'=>$plans,'position_updates'=>$positionUpdates,'warnings'=>$family['warnings']];
    }

    public static function applyPositionUpdates(DbConnection $db,int $club,array $plans,array $selected,array $confirmed): int {
        return TrainingCenterService::atomic($db,static function()use($db,$club,$plans,$selected,$confirmed):int {
            $updated=0;
            foreach ($plans as $team=>$players) foreach ($players as $tm=>$plan) {
                if ($club<1 || !isset($selected[$team][$tm]) || $plan['club']!==$club) continue;
                $live=ExternalPlayerIdentityService::byTransfermarkt($db,(int)$tm);
                if (count($live)!==1 || $live[0]['scope']!==$plan['scope'] || $live[0]['id']!==$plan['id']) continue;
                $youth=$plan['scope']==='youthplayer';
                $table=$youth?'youthplayer':'spieler';
                $clubColumn=$youth?'team_id':'verein_id';
                $row=RmdSpotlightService::query($db,"SELECT * FROM $table WHERE id=? FOR UPDATE",[$plan['id']])[0]??null;
                if (!$row || (int)$row[$clubColumn]!==$plan['club'] || $row['position_main']!==$plan['main']
                    || ($row['geburtstag']??null)!==$plan['birthday']
                    || (!$youth && ((string)$row['status']!=='1'
                        || (!empty($row['transfermarkt_player_id']) && (int)$row['transfermarkt_player_id']!==(int)$tm)))
                    || !array_key_exists('position_second',$row) || !array_key_exists('position_third',$row)) continue;
                $variant=isset($confirmed[$plan['fm_id']??''])?'fm':'fallback';
                $positions=TransfermarktImportService::mergeImportPositions(array_merge(
                    TransfermarktImportService::importPositions($row['position_main'],$row['position_second'],$row['position_third']),
                    $plan['positions'][$variant]
                ),null);
                $second=$positions[1]??null;
                $third=$positions[2]??null;
                if (($row['position_second']?:null)===$second && ($row['position_third']?:null)===$third) continue;
                RmdSpotlightService::query($db,"UPDATE $table SET position_second=?,position_third=? WHERE id=?",
                    [$second,$third,$plan['id']]);
                $updated++;
            }
            return $updated;
        });
    }
}
