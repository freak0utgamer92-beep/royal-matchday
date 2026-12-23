<?php

final class RmdCompetitionRewards {
    public const MIGRATION='202612120010';
    public const CUP=['entry'=>250000,'qualifying_win'=>150000,'main_win'=>250000,'r16'=>500000,
        'quarter'=>1000000,'semi'=>2000000,'final'=>3500000,'title'=>5000000];
    public const CUP_LABELS=['entry'=>'Teilnahme','qualifying_win'=>'Sieg in der Vorrunde',
        'main_win'=>'Sieg in einer Hauptrunde vor dem Achtelfinale','r16'=>'Achtelfinale',
        'quarter'=>'Viertelfinale','semi'=>'Halbfinale','final'=>'Finale','title'=>'Pokalsieg'];
    public const YOUTH=[1=>[1000000,0],[750000,500000],[500000,350000],[250000,200000]];
    public const RESERVE=[1=>[750000,0],[500000,350000],[350000,250000],[200000,150000]];
    public const EUROPE=[
        'cl'=>[10000000,1500000,500000,[5000000,4000000,3000000,2000000,1000000,500000],[1000000,3000000,4000000,5000000,7000000,10000000]],
        'el'=>[6000000,1000000,350000,[3000000,2500000,2000000,1250000,750000,350000],[750000,2000000,3000000,4000000,5000000,7500000]],
        'ecl'=>[3000000,600000,200000,[2000000,1500000,1000000,750000,500000,250000],[500000,1250000,2000000,2750000,3500000,5000000]],
        'youth'=>[250000,0,0,[0,0,0,0,0,0],[100000,250000,500000,750000,1000000,2000000]],
        'sc'=>[2000000,0,0,[0,0,0,0,0,0],[0,0,0,0,0,3000000]],
    ];
    private static ?WeakMap $installed=null;

    public static function ready(DbConnection $db): bool {
        self::$installed??=new WeakMap();
        if (isset(self::$installed[$db->connection])) return true;
        if (!DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION)) return false;
        return self::$installed[$db->connection]=true;
    }

    public static function europeanDefaults(string $code): array {
        [$entry,$win,$draw,$placement,$rounds]=self::EUROPE[$code];
        return ['entry'=>$entry,'win'=>$win,'draw'=>$draw,'placement'=>array_combine([4,8,16,24,32,36],$placement),
            'rounds'=>array_combine(['playoff','r16','quarter','semi','final','title'],$rounds)];
    }

    public static function leagueSize(DbConnection $db,array $league): int {
        $size=CompetitionCoreConfiguration::leagueSize($league);
        if ($size) return $size;
        return (int)(RmdSpotlightService::query($db,"SELECT COUNT(*) n FROM verein
            WHERE liga_id=? AND status=1 AND COALESCE(nationalteam,'0')='0'",[(int)$league['id']])[0]['n']??0);
    }

    public static function placementDefaults(int $tier,int $size): array {
        $template=CompetitionCoreConfiguration::LEAGUE_PRIZES[$tier]['placement_thousands']??[];
        $result=[];
        if (!$template) return $result;
        $count=count($template);
        $tail=end($template)*1000;
        $tailBudget=(int)floor(array_sum($template)*100);
        for ($rank=1;$rank<=$size;$rank++) {
            $result[$rank]=$rank<=$count?$template[$rank-1]*1000:
                max(1,min($tail,intdiv($tailBudget,max(1,$size-$count))));
        }
        return $result;
    }

    public static function divisionTemplate(DbConnection $db,string $kind,int $level): array {
        $base=($kind==='youth_rewards'?self::YOUTH:self::RESERVE)[$level]??[0,0];
        if (!self::ready($db)) return ['id'=>0,'champion'=>$base[0],'promotion'=>$base[1]];
        $row=RmdSpotlightService::query($db,'SELECT id,competitioncore_rules FROM competition_config WHERE competition_type=? AND country_key=?',
            [$kind,(string)$level])[0]??null;
        $rules=$row?json_decode($row['competitioncore_rules'],true,16,JSON_THROW_ON_ERROR):[];
        return ['id'=>(int)($row['id']??0),'champion'=>(int)($rules['champion']??$base[0]),'promotion'=>(int)($rules['promotion']??$base[1])];
    }

    public static function leagueRules(DbConnection $db,array $league): array {
        $level=max(1,(int)($league['league_level']??1));
        $size=self::leagueSize($db,$league);
        if (!empty($league['is_reserve'])) {
            $template=self::divisionTemplate($db,'reserve_rewards',$level);
            $champion=$template['champion'];
            $promotion=$template['promotion'];
            return ['clubs'=>$size,'win'=>0,'draw'=>0,'promotion'=>!empty($league['promote_count'])?$promotion:0,
                'placement'=>$champion?[1=>$champion]:[]];
        }
        $rates=CompetitionCoreConfiguration::LEAGUE_PRIZES[$level]??['win'=>0,'draw'=>0,'promotion'=>0];
        $placement=self::placementDefaults($level,$size);
        foreach (RmdSpotlightService::query($db,'SELECT `rank`,amount FROM league_prize_money WHERE league_id=? ORDER BY `rank`',[(int)$league['id']]) as $row) {
            $rank=(int)$row['rank'];
            if (isset($placement[$rank]) && (int)$row['amount']>0) $placement[$rank]=(int)$row['amount'];
        }
        $factor=1.0;
        if (self::ready($db) && StadiumEconomyService::ready($db)) {
            foreach (RmdSpotlightService::query($db,'SELECT factors FROM rmd_stadium_review WHERE league_id=? ORDER BY cycle_id',
                [(int)$league['id']]) as $review) {
                $signals=json_decode($review['factors'],true,32,JSON_THROW_ON_ERROR);
                if (!isset($signals['economy']['signal'],$signals['trend'])) continue;
                $economy=(float)$signals['economy']['signal'];
                $trend=(float)$signals['trend'];
                if (abs($economy)<0.2 || abs($trend)<0.2) continue;
                // Existing economic review evidence. Positive balance pressure dampens future injections.
                $factor*=1-max(-0.1,min(0.1,0.1*$economy*abs($trend)));
            }
        }
        $adjust=static fn(int $amount)=>$amount?max(1,(int)round($amount*$factor)):0;
        return ['clubs'=>$size,'win'=>$adjust($rates['win']),'draw'=>$adjust($rates['draw']),
            'promotion'=>!empty($league['promote_count'])?$adjust($rates['promotion']):0,
            'placement'=>array_map($adjust,$placement),'base_placement'=>$placement,'economy_factor'=>$factor];
    }

    public static function snapshot(DbConnection $db,int $season,string $kind,string $key): ?array {
        if (!self::ready($db)) return null;
        $row=RmdSpotlightService::query($db,'SELECT rules FROM rmd_reward_snapshot WHERE season_id=? AND kind=? AND competition_key=?',[$season,$kind,$key])[0]??null;
        return $row?json_decode($row['rules'],true,32,JSON_THROW_ON_ERROR):null;
    }

    public static function freeze(DbConnection $db,int $season,string $kind,string $key,array $rules): void {
        RmdSpotlightService::query($db,'INSERT IGNORE INTO rmd_reward_snapshot (season_id,kind,competition_key,rules) VALUES (?,?,?,?)',
            [$season,$kind,$key,json_encode($rules,JSON_THROW_ON_ERROR)]);
    }

    public static function freezeYouth(DbConnection $db,int $season,int $league): void {
        if (!self::ready($db)) return;
        $row=RmdSpotlightService::query($db,'SELECT level,promote_up_count FROM youth_league WHERE id=?',[$league])[0]??null;
        if (!$row) return;
        $template=self::divisionTemplate($db,'youth_rewards',(int)$row['level']);
        $champion=$template['champion'];
        $promotion=$template['promotion'];
        self::freeze($db,$season,'youth',(string)$league,['placement'=>[1=>$champion],
            'promotion'=>$row['promote_up_count']?$promotion:0,'win'=>0,'draw'=>0]);
    }

    public static function freezeLeague(DbConnection $db,int $season): void {
        if (!self::ready($db)) return;
        $league=RmdSpotlightService::query($db,'SELECT L.* FROM saison S JOIN liga L ON L.id=S.liga_id WHERE S.id=?',[$season])[0]??null;
        if ($league) self::freeze($db,$season,'league',(string)$league['id'],self::leagueRules($db,$league));
    }

    public static function promotion(WebSoccer $website,DbConnection $db,int $team,int $cycle,int $source,int $target): void {
        if (!self::ready($db)) return;
        $q=static fn($sql,$args)=>RmdSpotlightService::query($db,$sql,$args);
        $leagues=array_column($q('SELECT id,land,league_level,is_reserve,promote_count,promote_target_league_id FROM liga WHERE id IN (?,?)',[$source,$target]),null,'id');
        if (!isset($leagues[$source],$leagues[$target])) return;
        $from=$leagues[$source];
        $to=$leagues[$target];
        if ($from['land']!==$to['land'] || (int)$from['is_reserve']!==(int)$to['is_reserve'] ||
            (int)$from['league_level']!==(int)$to['league_level']+1 || !$from['promote_count'] ||
            (int)$from['promote_target_league_id']!==$target) return;
        $season=(int)($q('SELECT id FROM saison WHERE season_cycle_id=? AND liga_id=? ORDER BY id DESC LIMIT 1',[$cycle,$source])[0]['id']??0);
        $rules=self::snapshot($db,$season,'league',(string)$source);
        if (!empty($from['is_reserve'])) {
            $team=(int)($q('SELECT parent_club_id FROM verein WHERE id=?',[$team])[0]['parent_club_id']??0);
        }
        if ($team && $rules && !empty($rules['promotion'])) {
            CompetitionPrizeService::credit($website,$db,$team,(int)$rules['promotion'],'season_league_prize_money_subject',
                'Aufstiegsprämie',$from['is_reserve']?'reserve_promotion':'league_promotion',$source,$season,'promotion:'.$source,true);
        }
    }

    public static function outstanding(DbConnection $db,int $season): bool {
        if (!self::ready($db)) return false;
        return (bool)RmdSpotlightService::query($db,"SELECT 1 FROM spiel M JOIN rmd_reward_snapshot R ON R.season_id=M.saison_id
            WHERE M.saison_id=? AND M.berechnet='1' AND (
                (R.kind='league' AND M.spieltyp='Ligaspiel' AND M.rmd_league_rewards_settled=0
                    AND (JSON_EXTRACT(R.rules,'$.win')>0 OR JSON_EXTRACT(R.rules,'$.draw')>0))
                OR (R.kind='international' AND M.rmd_international_rewards_settled=0
                    AND JSON_UNQUOTE(JSON_EXTRACT(R.rules,'$.match_name'))=M.pokalname)
            ) LIMIT 1",[$season]);
    }

    public static function leagueMatches(WebSoccer $website,DbConnection $db): void {
        if (!self::ready($db)) return;
        $query=static fn($sql,$args)=>RmdSpotlightService::query($db,$sql,$args);
        $matches=$query("SELECT M.id,M.saison_id,M.liga_id,M.home_verein,M.gast_verein,M.home_tore,M.gast_tore,R.rules
            FROM spiel M JOIN rmd_reward_snapshot R ON R.season_id=M.saison_id AND R.kind='league' AND R.competition_key=CAST(M.liga_id AS CHAR)
            WHERE M.spieltyp='Ligaspiel' AND M.berechnet='1' AND M.rmd_league_rewards_settled=0
                AND (JSON_EXTRACT(R.rules,'$.win')>0 OR JSON_EXTRACT(R.rules,'$.draw')>0) ORDER BY M.id LIMIT 200",[]);
        foreach ($matches as $match) {
            TrainingCenterService::atomic($db,static function()use($website,$db,$query,$match) {
                $id=(int)$match['id'];
                if ((int)$query('SELECT rmd_league_rewards_settled FROM spiel WHERE id=? FOR UPDATE',[$id])[0]['rmd_league_rewards_settled']) return;
                $rules=json_decode($match['rules'],true,32,JSON_THROW_ON_ERROR);
                foreach ([['home','gast'],['gast','home']] as [$side,$opponent]) {
                    $goals=(int)$match[$side.'_tore'];
                    $other=(int)$match[$opponent.'_tore'];
                    $amount=$goals>$other?($rules['win']??0):($goals===$other?($rules['draw']??0):0);
                    if ($amount>0) CompetitionPrizeService::credit($website,$db,(int)$match[$side.'_verein'],$amount,
                        'rmd_league_match_reward_subject',getConfig('projectname'),'league_match',
                        $id,(int)$match['saison_id'],'match:'.$id,true);
                }
                $query('UPDATE spiel SET rmd_league_rewards_settled=1 WHERE id=?',[$id]);
            });
        }
    }

    public static function internationalMatches(WebSoccer $website,DbConnection $db): void {
        if (!self::ready($db)) return;
        $query=static fn($sql,$args)=>RmdSpotlightService::query($db,$sql,$args);
        $snapshots=$query("SELECT R.season_id,R.competition_key,R.rules,R.phase_paid FROM rmd_reward_snapshot R JOIN saison S ON S.id=R.season_id
            WHERE R.kind='international' AND S.beendet='0'",[]);
        foreach ($snapshots as $snapshot) {
            $season=(int)$snapshot['season_id'];
            $code=$snapshot['competition_key'];
            $rules=json_decode($snapshot['rules'],true,32,JSON_THROW_ON_ERROR);
            $name=$rules['match_name'];
            $credit=static function(int $team,int $amount,int $reference,string $key)use($website,$db,$season,$code,$name) {
                if ($amount>0) CompetitionPrizeService::credit($website,$db,$team,$amount,'intcomp_round_award_subject',$name,
                    'international',$reference,$season,$code.':'.$key,true);
            };
            $matches=$query("SELECT id,home_verein,gast_verein,home_tore,gast_tore,pokalrunde,winner_team_id FROM spiel
                WHERE saison_id=? AND pokalname=? AND berechnet='1' AND rmd_international_rewards_settled=0 ORDER BY id LIMIT 200",[$season,$name]);
            foreach ($matches as $match) {
                TrainingCenterService::atomic($db,static function()use($query,$match,$credit,$rules) {
                    $id=(int)$match['id'];
                    if ((int)$query('SELECT rmd_international_rewards_settled FROM spiel WHERE id=? FOR UPDATE',[$id])[0]['rmd_international_rewards_settled']) return;
                    $home=(int)$match['home_verein'];
                    $away=(int)$match['gast_verein'];
                    $credit($home,(int)$rules['entry'],$id,'entry');
                    $credit($away,(int)$rules['entry'],$id,'entry');
                    $round=$match['pokalrunde'];
                    $homeGoals=(int)$match['home_tore'];
                    $awayGoals=(int)$match['gast_tore'];
                    if (str_starts_with($round,'Ligaphase Spieltag ')) {
                        $credit($home,$homeGoals>$awayGoals?$rules['win']:($homeGoals===$awayGoals?$rules['draw']:0),$id,'match:'.$id);
                        $credit($away,$awayGoals>$homeGoals?$rules['win']:($homeGoals===$awayGoals?$rules['draw']:0),$id,'match:'.$id);
                    } else {
                        foreach (['Play-offs'=>'playoff','Achtelfinale'=>'r16','Viertelfinale'=>'quarter','Halbfinale'=>'semi','Finale'=>'final'] as $label=>$key) {
                            if (!str_starts_with($round,$label)) continue;
                            $credit($home,(int)$rules['rounds'][$key],$id,'round:'.$key);
                            $credit($away,(int)$rules['rounds'][$key],$id,'round:'.$key);
                            break;
                        }
                        if ($round==='Finale') {
                            $winner=(int)$match['winner_team_id'];
                            if (!$winner && $homeGoals!==$awayGoals) $winner=$homeGoals>$awayGoals?$home:$away;
                            if (!in_array($winner,[$home,$away],true)) throw new DomainException('Internationales Finale ohne bestätigten Sieger.');
                            $credit($winner,(int)$rules['rounds']['title'],$id,'title');
                        }
                    }
                    $query('UPDATE spiel SET rmd_international_rewards_settled=1 WHERE id=?',[$id]);
                });
            }
            if ($snapshot['phase_paid'] || !$rules['expected_matches']) continue;
            $phase=$query("SELECT id,home_verein,gast_verein,home_tore,gast_tore,berechnet FROM spiel
                WHERE saison_id=? AND pokalname=? AND pokalrunde LIKE 'Ligaphase Spieltag %' ORDER BY id",[$season,$name]);
            if (count($phase)!==(int)$rules['expected_matches'] || count(array_filter($phase,static fn($match)=>!(int)$match['berechnet']))) continue;
            TrainingCenterService::atomic($db,static function()use($query,$phase,$rules,$season,$code,$credit) {
                $done=$query("SELECT phase_paid FROM rmd_reward_snapshot WHERE season_id=? AND kind='international' AND competition_key=? FOR UPDATE",[$season,$code])[0];
                if ($done['phase_paid']) return;
                $table=InternationalCompetitionService::buildTableFromMatches($phase);
                usort($table,[InternationalCompetitionService::class,'sortTableRows']);
                foreach ($table as $index=>$team) {
                    foreach ($rules['placement'] as $upTo=>$amount) {
                        if ($index+1>$upTo) continue;
                        $credit((int)$team['team_id'],(int)$amount,(int)$phase[0]['id'],'phase_placement');
                        break;
                    }
                }
                $query("UPDATE rmd_reward_snapshot SET phase_paid=1 WHERE season_id=? AND kind='international' AND competition_key=?",[$season,$code]);
            });
        }
    }

    public static function internationalRules(DbConnection $db,string $code): array {
        $row=RmdSpotlightService::query($db,"SELECT competitioncore_rules FROM competition_config
            WHERE competition_type='international_club' AND country_key=?",[$code])[0]??null;
        $rules=$row?json_decode($row['competitioncore_rules'],true,32,JSON_THROW_ON_ERROR):[];
        return $rules?:self::europeanDefaults($code);
    }

    public static function freezeInternational(DbConnection $db,int $season,string $code,string $name,int $phaseMatches): void {
        if (!self::ready($db)) return;
        $rules=self::internationalRules($db,$code);
        self::freeze($db,$season,'international',$code,$rules+['match_name'=>$name,'expected_matches'=>$phaseMatches]);
    }

    public static function overview(DbConnection $db,int $cycle=0,bool $public=false): array {
        if (!self::ready($db)) return [];
        $q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
        $templates=(new CompetitionCenterData($db))->templates(true);
        $rows=[];
        foreach ($q("SELECT L.*,S.id AS reward_season FROM liga L LEFT JOIN saison S ON S.liga_id=L.id AND S.season_cycle_id=?
            WHERE L.visibility_mode IN ('active','background') OR L.is_reserve=1 ORDER BY L.land,L.league_level,L.id",[$cycle]) as $league) {
            $reserve=(bool)$league['is_reserve'];
            if ($public && $league['visibility_mode']!=='active') continue;
            $rules=self::snapshot($db,(int)$league['reward_season'],'league',(string)$league['id'])??self::leagueRules($db,$league);
            $editor='?site=league-prize-money-bulk&league_id='.(int)$league['id'];
            if ($reserve) {
                $template=self::divisionTemplate($db,'reserve_rewards',(int)$league['league_level']);
                if ($template['id']) $editor='?site=competition-management&view=prizes&reward_config='.$template['id'];
            }
            $rows[]=['kind'=>$reserve?'Reserve':'Profiliga','name'=>$league['name'],'nation'=>$league['land'],'mode'=>$league['visibility_mode'],
                'rules'=>$rules,'editor'=>$editor];
        }
        foreach ($templates['national_cup']??[] as $cup) {
            $rules=$cup['rules']['cup_prizes']??[];
            if ($cycle) {
                $saved=$q('SELECT C.core_prize_rules FROM competition_season C JOIN saison S ON S.id=C.season_id
                    WHERE S.season_cycle_id=? AND C.config_id=? AND C.core_prize_rules IS NOT NULL ORDER BY C.id DESC LIMIT 1',[$cycle,(int)$cup['id']])[0]??null;
                if ($saved) $rules=json_decode($saved['core_prize_rules'],true,32,JSON_THROW_ON_ERROR);
            }
            $rows[]=['kind'=>'Nationaler Pokal','name'=>$cup['display_name'],'nation'=>$cup['country_name'],'mode'=>'',
                'rules'=>['awards'=>$rules],'editor'=>'?site=competition-management&view=prizes&reward_config='.(int)$cup['id']];
        }
        foreach ($templates['international_club']??[] as $code=>$entry) {
            if ($public && $code==='sc' && !RmdCompetitionTimes::settings($db)['international']['sc'][2]) continue;
            $rules=$entry['rules'];
            if ($cycle) {
                $saved=$q("SELECT R.rules FROM rmd_reward_snapshot R JOIN saison S ON S.id=R.season_id
                    WHERE S.season_cycle_id=? AND R.kind='international' AND R.competition_key=? LIMIT 1",[$cycle,$code])[0]??null;
                if ($saved) $rules=json_decode($saved['rules'],true,32,JSON_THROW_ON_ERROR);
                if ($code==='youth' && $q("SHOW TABLES LIKE 'competition_youth_budget'")) {
                    $saved=$q('SELECT B.rules FROM competition_youth_budget B JOIN saison S ON S.id=B.season_id
                        WHERE S.season_cycle_id=? LIMIT 1',[$cycle])[0]??null;
                    if ($saved) $rules=json_decode($saved['rules'],true,32,JSON_THROW_ON_ERROR);
                }
            }
            $rows[]=['kind'=>$code==='youth'?'Youth League':'International','name'=>$entry['display_name'],'nation'=>'Europa','mode'=>'',
                'rules'=>$rules,'editor'=>'?site=competition-management&view=prizes&reward_config='.(int)$entry['id']];
        }
        if (RmdYouthCompetitionPlan::ready($db)) foreach (RmdYouthCompetitionPlan::leagues($db) as $league) {
            $template=self::divisionTemplate($db,'youth_rewards',(int)$league['level']);
            $champion=$template['champion'];
            $promotion=$template['promotion'];
            $youthRules=['clubs'=>$league['rmd_capacity'],'placement'=>[1=>$champion],
                'promotion'=>$league['promote_up_count']?$promotion:0,'win'=>0,'draw'=>0];
            if ($cycle) {
                $saved=$q("SELECT R.rules FROM rmd_reward_snapshot R JOIN saison S ON S.id=R.season_id
                    WHERE S.season_cycle_id=? AND R.kind='youth' AND R.competition_key=? LIMIT 1",[$cycle,(string)$league['id']])[0]??null;
                if ($saved) $youthRules=array_replace($youthRules,json_decode($saved['rules'],true,32,JSON_THROW_ON_ERROR));
            }
            $rows[]=['kind'=>'Jugendliga','name'=>$league['name'],'nation'=>$league['land'],'mode'=>'','rules'=>$youthRules,'editor'=>$template['id']?'?site=competition-management&view=prizes&reward_config='.$template['id']:''];
        }
        return $rows;
    }

    public static function displayAwards(array $rules): array {
        $rows=[];
        foreach (['entry'=>'Teilnahme','win'=>'Sieg','draw'=>'Unentschieden','promotion'=>'Aufstieg'] as $key=>$label) {
            if (array_key_exists($key,$rules)) $rows[$label]=(int)$rules[$key];
        }
        foreach ($rules['awards']??[] as $key=>$amount) $rows[self::CUP_LABELS[$key]??($key==='r32'?'Sechzehntelfinale':$key)]=(int)$amount;
        foreach ($rules['rounds']??[] as $key=>$amount) {
            $label=['playoff'=>'Play-offs','r16'=>'Achtelfinale','quarter'=>'Viertelfinale','semi'=>'Halbfinale','final'=>'Finale','title'=>'Titelgewinn'][$key]??$key;
            $rows[$label]=(int)$amount;
        }
        $first=1;
        foreach ($rules['placement']??[] as $rank=>$amount) {
            $label=isset($rules['rounds']) && $rank>$first?'Ligaphase · Platz '.$first.'–'.$rank:'Platz '.$rank;
            $rows[$label]=(int)$amount;
            $first=(int)$rank+1;
        }
        return $rows;
    }

    public static function cupRules(array $config): array {
        $core=json_decode($config['competitioncore_rules']??'{}',true,32,JSON_THROW_ON_ERROR);
        return $core['cup_prizes']??self::CUP;
    }
}
