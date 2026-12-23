<?php

final class ClubCenterModel {
    public static function build(WebSoccer $env, DbConnection $db, array $team): array {
        $id=(int)$team['team_id'];
        $request=static fn(string $key): string=>trim((string)$env->getRequestParameter($key));
        $tab=$request('clubtab')?:($team['is_reserve']?'reserveplayers':'general');
        $group='general';
        $title='';
        foreach (ClubCenterService::TABS as $key=>[$label,$children]) {
            if (isset($children[$tab])) {
                $group=$key;
                $title=$children[$tab];
                break;
            }
        }
        if (!$title) {
            $tab='general';
            $title='Vereinsdashboard';
        }

        $scope=$team['is_reserve']?'reserve':'pro';
        $own=(int)$env->getUser()->id>0 && (int)$env->getUser()->getClubId($env,$db)===$id;
        $totals=ClubCenterService::totals($db,$id);
        $stadium=ClubCenterService::stadium($db,$id);
        $admin=LeagueVisibilityService::isAdminUser($env);
        $filters=[
            'season'=>max(0,(int)$request('season')),
            'competition'=>mb_substr($request('competition'),0,100),
            'venue'=>$request('venue'),
            'p'=>max(1,min(1000,(int)$request('p'))),
            'q'=>mb_substr($request('q'),0,80),
            'category'=>mb_substr($request('category'),0,40),
            'browse'=>true,'admin'=>$admin,
        ];
        $club=[
            'id'=>$id,'name'=>$team['team_name'],'logo'=>ClubCenterService::asset('uploads/club',$team['team_logo']),
            'league'=>$team['team_league_name'],'country'=>$team['league_country'],'is_reserve'=>(bool)$team['is_reserve'],
            'league_logo'=>ClubCenterService::asset('uploads/league',$team['league_logo']??null),
            'country_flag'=>ClubCenterService::countryFlag($team['league_country']),
            'manager_picture'=>ClubCenterService::asset('uploads/users',$team['manager_picture']??null),
            'manager_name'=>$team['team_user_name'],'manager_id'=>(int)$team['team_user_id'],
            'totals'=>$totals,'stadium'=>$stadium,'hero'=>$stadium['image']??'img/assets/stadium/asset_stadium_default_large_night.webp',
            'fans'=>ClubCenterService::fans($db,$id),'budget'=>$own?$team['team_budget']:null,
        ];
        $context=['stadium_country_flag'=>ClubCenterService::countryFlag($stadium['land']??null),'tabs'=>ClubCenterService::TABS,'tab'=>$tab,'group'=>$group,'title'=>$title,'club'=>$club,'filters'=>$filters,'own'=>$own];
        if ($tab==='general') {
            $standings=ClubCenterService::standings($db,(int)$team['team_league_id']);
            $context['table']=array_slice($standings,0,5);
            $context['standing']=array_column($standings,null,'id')[$id]??null;
            $context['matches']=self::matchCards($db,$id,false,$admin);
            $context['history']=ClubCenterService::chronicle($db,$id,[],4);
            $context['titles']=TeamTitlesService::getTitlesPresentation($db,$id,false,(int)$team['team_league_id']);
            $context['identity']=ClubIdentityService::getProfileForClub($env,$db,$id,true);
            $context['snapshots']=ClubCenterService::snapshots($db,$id,0,0,1,6)['items'];
        } elseif ($tab==='development') {
            $range=(int)$request('range');
            $range=in_array($range,[1,3,5],true)?$range:0;
            $reserveId=(int)(ClubCenterService::reserve($db,$id)['id']??0);
            if ($reserveId && !LeagueVisibilityService::canUserSeeClub($db,$reserveId,$env)) $reserveId=0;
            $context['filters']['range']=$range;
            $context['development']=ClubCenterService::snapshots($db,$id,$reserveId,$range,$filters['p']);
        } elseif ($group==='squads') {
            $youth=$tab==='youthplayers';
            $reserve=$tab==='reserveplayers';
            $squad=['id'=>$id,'name'=>$club['name'],'league'=>$club['league'],'liga_id'=>(int)$team['team_league_id']];
            if ($reserve && !$team['is_reserve']) {
                $squad=ClubCenterService::reserve($db,$id);
                if ($squad && !LeagueVisibilityService::canUserSeeClub($db,(int)$squad['id'],$env)) $squad=null;
            }
            if ($youth) {
                $squad['name']=$club['name'].' · Jugend';
                $squad['league']=null;
            }
            $context['squad']=$squad;
            if ($squad) {
                $squadId=(int)$squad['id'];
                $context['roster_scope']=$youth?'youth':($reserve?'reserve':$scope);
                $context['squad_totals']=($squadId===$id && !$youth)?$totals:ClubCenterService::totals($db,$squadId,$youth);
                $context['players']=ClubCenterService::roster($db,$squadId,$youth,$context['roster_scope']);
                if ($reserve || $youth) {
                    $rows=$youth?[]:ClubCenterService::standings($db,(int)$squad['liga_id']);
                    $context['standing']=$youth?ClubCenterService::youthStanding($db,$squadId):(array_column($rows,null,'id')[$squadId]??null);
                    $context['matches']=self::matchCards($db,$squadId,$youth,$admin);
                }
                $league=$context['standing']['league']??$squad['league'];
                $context['squad_league_logo']=ClubCenterService::asset('uploads/league',$squad['league_picture']??null)
                    ??ClubCenterService::competitionLogo($db,$league);
                if ($youth) {
                    $top=array_values(array_filter($context['players'],static fn($p)=>(float)$p['strength']>0));
                    usort($top,static fn($a,$b)=>$b['strength']<=>$a['strength'] ?: $a['id']<=>$b['id']);
                    $context['top_players']=array_slice($top,0,3);
                    $context['promotions']=ClubCenterService::youthPromotions($db,$squadId);
                    $context['development']=ClubCenterService::youthDevelopment($db,$context['top_players']);
                    $policy=PlayerProfilePolicyService::load($db);
                    $access=PlayerProfilePolicyService::context($env,$db,['team_id'=>$squadId]);
                    if (PlayerProfilePolicyService::allowed('potential',$policy,$access)) {
                        $potential=ClubCenterService::rows($db,'SELECT id,potenzial FROM youthplayer WHERE team_id=?',[$squadId]);
                        $context['potential']=array_column($potential,'potenzial','id');
                    }
                }
            }
        } elseif ($group==='sport') {
            $squads=[$scope=>$id];
            if (!$team['is_reserve']) {
                $reserveId=(int)(ClubCenterService::reserve($db,$id)['id']??0);
                if ($reserveId && LeagueVisibilityService::canUserSeeClub($db,$reserveId,$env)) $squads['reserve']=$reserveId;
                $squads['youth']=$id;
            }
            $requested=$request('squad');
            $filters['squad']=isset($squads[$requested])?$requested:$scope;
            $squadId=$squads[$filters['squad']];
            $youth=$filters['squad']==='youth';
            $context['squads']=array_keys($squads);
            $context['filters']=$filters;
            $context['matches']=ClubCenterService::matchList($db,$squadId,$youth,$tab!=='fixtures',$filters);
            if ($tab==='statistic') {
                $context['statistics']=ClubCenterService::statistics($db,$squadId,$filters['season'],$filters['competition'],$admin,$youth,$filters['venue']);
            }
        } elseif ($tab==='identity' || $tab==='philosophy') {
            $context['identity']=ClubIdentityService::getProfileForClub($env,$db,$id,true);
            if ($tab==='philosophy') $context['identity']['history']=trim((string)$team['team_history']);
        } elseif ($tab==='fans') {
            $context['fan_history']=ClubCenterService::fanHistory($db,$id);
        } elseif ($tab==='campus') {
            $context['campus']=ClubCenterService::campus($db,$id);
        } elseif ($tab==='victories') {
            $context['titles']=TeamTitlesService::getTitlesPresentation($db,$id,false,(int)$team['team_league_id']);
            $context['museum']=ClubMuseumService::view($db,$id,'trophy',$filters['p']);
        } elseif ($tab==='chronicle') {
            $context['history']=ClubCenterService::chronicle($db,$id,$filters,12);
        } elseif ($tab==='museum') {
            $context['museum']=ClubMuseumService::collection($db,$id,$filters['category'],$filters['p'],max(0,(int)$request('exhibit')),$filters['q']);
        } elseif ($tab==='records') {
            $context['museum']=ClubMuseumService::view($db,$id,'record',$filters['p'],0,$filters);
            ClubCenterService::addHistoryImages($db,$id,$context['museum']['items']);
        } elseif ($tab==='managers') {
            $context['manager_history']=ClubManagerHistoryService::forClub($db,$club,getNowAsTimestamp(),(bool)$team['is_reserve']);
            $context['competition_logos']=[];
            foreach ($context['manager_history']['former'] as $era) foreach ($era['seasons'] as $season) {
                foreach (array_keys($season['competitions']) as $name) $context['competition_logos'][$name]??=ClubCenterService::competitionLogo($db,$name);
            }
        } elseif ($tab==='clubnews') {
            $context['news']=ClubCenterService::news($db,$id,$filters['q'],$filters['category'],$filters['p']);
        } elseif ($tab==='compare') {
            $context['candidates']=ClubCenterService::comparisonOptions($env,$db,$id,$filters['q']);
            $other=(int)$request('opponent');
            if ($other>0 && $other!==$id && LeagueVisibilityService::canUserSeeClub($db,$other,$env)) {
                $candidate=ClubCenterService::rows($db,"SELECT id,name,bild FROM verein WHERE id=? AND status=1 AND nationalteam='0'",[$other])[0]??null;
                if ($candidate) {
                    $candidate['logo']=ClubCenterService::asset('uploads/club',$candidate['bild']);
                    $candidate['totals']=ClubCenterService::totals($db,$other);
                    $candidate['fans']=ClubCenterService::fans($db,$other);
                    $candidate['stadium']=ClubCenterService::stadium($db,$other);
                    $context['opponent']=$candidate;
                    $context['meetings']=ClubCenterService::matchList($db,$id,false,true,['opponent'=>$other,'admin'=>$admin],5)['items'];
                }
            }
        }
        return $context;
    }

    private static function matchCards(DbConnection $db,int $id,bool $youth,bool $admin): array {
        return [
            'next'=>ClubCenterService::matchList($db,$id,$youth,false,['admin'=>$admin,'upcoming'=>true],1)['items'][0]??null,
            'last'=>ClubCenterService::matchList($db,$id,$youth,true,['admin'=>$admin],1)['items'][0]??null,
            'form'=>ClubCenterService::matchList($db,$id,$youth,true,['official'=>true,'admin'=>$admin],5)['items'],
        ];
    }
}

