<?php

final class FanCenterActions {
    public static function quote(string $code,int $fans,array $config,array $staff): int {
        $scale=.65+min(1.2,log10(max(1000,$fans)/1000)/2.5);
        $skill=(int)($staff['fan_attributes']['Wirtschaftlichkeit']??50);
        $discount=(($skill-50)/500)*$config['staff_effect'];
        $factor=max(.75,min(1.25,1-$discount));
        return max(100,(int)round(($config['cost_'.$code]??FanCenterService::ACTIONS[$code][3])*$scale*$config['event_cost']*$factor/100)*100);
    }

    public static function policy(WebSoccer $env,DbConnection $db,int $club): array {
        if (!StaffCenterService::installed($db)) return [];
        $service=new StaffCenterService($db,$env);
        if (empty($service->settings()['automation'])) return [];
        $rows=FanCenterService::query($db,"SELECT T.task,T.mode,T.rules,T.staff_id FROM staff_center_task T
            JOIN staff_member M ON M.id=T.staff_id AND M.team_id=T.team_id AND M.position='fan_officer'
            JOIN staff_center_role R ON R.role_code=M.position AND R.enabled=1
            WHERE T.team_id=? AND M.status='active' AND M.contract_seasons_remaining>0 AND T.task LIKE 'fan_%'",[$club]);
        return array_column($rows,null,'task');
    }

    public static function seasonBudget(DbConnection $db,int $club): int {
        if (!StaffCenterService::installed($db)) return 0;
        $row=FanCenterService::query($db,"SELECT rules FROM staff_center_task WHERE team_id=? AND task='fan_actions'",[$club])[0]??[];
        return (int)(json_decode($row['rules']??'{}',true)['budget']??0);
    }

    public static function request(WebSoccer $env,DbConnection $db,int $club,?int $manager,string $code,int $player=0,
        string $country='',string $source='manual',int $proposal=0,string $task='fan_actions',int $partner=0,int $fanclub=0): void {
        if (!isset(FanCenterService::ACTIONS[$code])) throw new BusinessRuleException('Diese Fanaktion ist nicht verfügbar.');
        FanCenterService::atomic($db,static function () use ($env,$db,$club,$manager,$code,$player,$country,$source,$proposal,$task,$partner,$fanclub) {
            $locked=CampusCenterService::lockClub($db,$club,$manager);
            $season=FanCenterService::currentSeason($db,$club);
            $profile=FanCenterService::query($db,'SELECT * FROM club_fan_profile WHERE club_id=? FOR UPDATE',[$club])[0]??[];
            if (!$season || !$profile) throw new BusinessRuleException('Für Fanaktionen wird eine laufende Ligasaison benötigt.');
            if ($fanclub && (!in_array($code,ClubCultureService::FAN_ACTIVITIES,true)
                || !ClubCultureService::activityTarget($db,$club,$fanclub,true))) {
                throw new BusinessRuleException('Der Fanclub steht für diese Veranstaltung nicht zur Verfügung.');
            }
            $now=getNowAsTimestamp();
            [$label, , , ,$hours,$cooldown]=FanCenterService::ACTIONS[$code];
            $fanOfficer=FanCenterService::staff($env,$db,$club);
            $budget=null;
            if (in_array($source,['proposal','auto'],true)) {
                $policy=self::policy($env,$db,$club)[$task]??[];
                $mode=$source==='proposal'?'recommend':'auto';
                if (!$fanOfficer || ($policy['mode']??'')!==$mode) return;
                if ($mode==='auto') $budget=self::seasonBudget($db,$club);
            }
            if ($code==='autograph') {
                if (!FanCenterService::query($db,"SELECT id FROM spieler WHERE id=? AND verein_id=? AND status='1' AND team_type='first'",[$player,$club])) {
                    throw new BusinessRuleException('Wähle einen aktiven Spieler aus deiner ersten Mannschaft.');
                }
            } else $player=0;
            if ($code==='international') {
                $network=array_column(FanCenterService::network($db,$club),null,'country');
                $home=FanCenterService::query($db,'SELECT L.land FROM verein V JOIN liga L ON L.id=V.liga_id WHERE V.id=?',[$club])[0]['land']??'';
                if ($country===$home || !isset($network[$country])) {
                    throw new BusinessRuleException('Wähle ein Land mit einem bereits aktiven internationalen Fanclub.');
                }
            } else $country='';
            if ($code==='tour' && !isset(FanCenterService::facilities($db,$club)['museum'])) {
                throw new BusinessRuleException('Für diese Stadionführung wird ein geöffnetes Vereinsmuseum benötigt.');
            }
            if ($code==='opening' && FanCenterService::query($db,"SELECT id FROM spiel WHERE saison_id=? AND spieltyp='Ligaspiel'
                AND berechnet='1' AND (home_verein=? OR gast_verein=?) LIMIT 1 OFFSET 4",[$season,$club,$club])) {
                throw new BusinessRuleException('Die Saisoneröffnung ist bis zum vierten Ligaspiel verfügbar.');
            }
            $previous=FanCenterService::query($db,"SELECT id,created_at,status,completed_at FROM fan_center_actions
                WHERE club_id=? AND code=? AND id<>? AND status IN ('proposed','planned','done')
                ORDER BY created_at DESC,id DESC LIMIT 1",[$club,$code,$proposal])[0]??[];
            if ($previous && ($previous['status']!=='done' || (int)$previous['completed_at']+$cooldown*86400>$now)) {
                throw new BusinessRuleException('Diese Aktion ist bereits geplant oder befindet sich in der Abklingzeit.');
            }
            if ($source!=='proposal' && FanCenterService::query($db,"SELECT id FROM fan_center_actions
                WHERE club_id=? AND (status='planned' OR (status='done' AND completed_at>?)) LIMIT 1",[$club,$now-2*86400])) {
                throw new BusinessRuleException('Zwischen Fanaktionen müssen mindestens zwei Tage liegen.');
            }
            $config=FanCenterService::settings($db);
            if (empty($config['enabled_'.$code]??1)) throw new BusinessRuleException('Diese Fanaktion ist derzeit deaktiviert.');
            $cost=self::quote($code,(int)$profile['fans_total'],$config,$fanOfficer);
            if ($proposal) {
                $pending=FanCenterService::query($db,"SELECT id FROM fan_center_actions WHERE id=? AND club_id=?
                    AND status='proposed' AND season_id=? AND code=? AND created_at>=?",[$proposal,$club,$season,$code,$now-7*86400]);
                if (!$pending) throw new BusinessRuleException('Dieser Vorschlag ist nicht mehr verfügbar.');
            }
            if ($budget!==null) {
                $spent=(int)(FanCenterService::query($db,"SELECT COALESCE(SUM(cost),0) spent FROM fan_center_actions
                    WHERE club_id=? AND season_id=? AND source='auto' AND status IN ('planned','done')",[$club,$season])[0]['spent']??0);
                if ($spent+$cost>$budget) throw new BusinessRuleException('Das Saisonbudget für automatische Fanaktionen ist ausgeschöpft.');
            }
            $queued=$source!=='proposal';
            $grant=0;
            if ($partner) {
                $available=$code==='family' && $source==='manual'
                    ? array_column(SponsorCenterService::eventPartners($db,$club,$season,$cost),'amount','id') : [];
                $grant=(int)($available[$partner]??0);
                if (!$grant) throw new BusinessRuleException('Die Beteiligung dieses Sponsors steht für den Familientag nicht mehr zur Verfügung.');
            }
            if ($queued && (int)$locked['finanz_budget']<$cost-$grant) throw new BusinessRuleException('Das Vereinsbudget reicht für diese Fanaktion nicht aus.');
            $status=$queued?'planned':'proposed';
            $due=$queued?$now+$hours*3600:0;
            if ($proposal) {
                FanCenterService::query($db,"UPDATE fan_center_actions SET cost=?,status='planned',due_at=?,source='approved' WHERE id=?",[$cost,$due,$proposal]);
                $id=$proposal;
            } else {
                $statement=$db->connection->prepare('INSERT INTO fan_center_actions
                    (club_id,season_id,code,player_id,country,cost,status,created_at,due_at,source) VALUES (?,?,?,?,?,?,?,?,?,?)');
                try {
                    $statement->execute([$club,$season,$code,$player,$country,$cost,$status,$now,$due,$source]);
                    $id=(int)$statement->insert_id;
                } finally {
                    $statement->close();
                }
                if ($fanclub) FanCenterService::query($db,'UPDATE fan_center_actions SET target_fanclub_id=? WHERE id=?',[$fanclub,$id]);
            }
            if ($grant) {
                FanCenterService::query($db,'INSERT INTO club_sponsor_event_grant VALUES (?,?,?,?)',[$partner,$season,$id,$grant]);
                if (!BankAccountDataService::bookCredit($env,$db,$club,$grant,'Sponsorenzuschuss · '.$label,'Sponsoring',[
                    'source_system'=>'sponsoring','season_id'=>$season,'reference_type'=>'partner_event','reference_id'=>$id,
                    'idempotency_key'=>"sponsors/partner-event/$club/$id",
                ],true)) throw new BusinessRuleException('Der Sponsorenzuschuss konnte nicht gebucht werden.');
            }
            if ($queued && !BankAccountDataService::bookDebit($env,$db,$club,$cost,'Fanaktion · '.$label,'Fan-Zentrale',[
                'source_system'=>'fan_center','season_id'=>$season,'reference_type'=>'fan_action','reference_id'=>$id,
                'idempotency_key'=>"fan-center/action/$id",
            ],true)) {
                throw new BusinessRuleException('Die Veranstaltungskosten konnten nicht gebucht werden.');
            }
        });
    }

    public static function process(WebSoccer $env,DbConnection $db): void {
        if (!FanCenterService::ready($db)) return;
        $now=getNowAsTimestamp();
        foreach (FanCenterService::query($db,"SELECT id,club_id FROM fan_center_actions WHERE status='planned' AND due_at<=? ORDER BY due_at,id LIMIT 50",[$now]) as $row) {
            try {
                self::complete($env,$db,(int)$row['club_id'],(int)$row['id'],$now);
            } catch (Throwable $error) {
                error_log('Fan-Zentrale action '.$row['id'].': '.$error->getMessage());
            }
        }
        if (!StaffCenterService::installed($db)) return;
        FanCenterService::query($db,"UPDATE fan_center_actions SET status='expired' WHERE status='proposed' AND created_at<?",[$now-7*86400]);
        $clubs=FanCenterService::query($db,"SELECT DISTINCT T.team_id FROM staff_center_task T
            JOIN verein V ON V.id=T.team_id AND V.status=1 AND V.user_id>0
            JOIN club_fan_profile F ON F.club_id=T.team_id
            LEFT JOIN fan_center_automation Q ON Q.club_id=T.team_id
            WHERE T.task LIKE 'fan_%' AND T.mode IN ('recommend','auto') AND COALESCE(Q.last_check,0)<?
            AND NOT EXISTS (SELECT 1 FROM fan_center_actions A WHERE A.club_id=T.team_id AND
                (A.status IN ('planned','proposed') OR A.created_at>?)) ORDER BY T.team_id LIMIT 50",[$now-3600,$now-7*86400]);
        foreach ($clubs as $row) {
            $club=(int)$row['team_id'];
            FanCenterService::query($db,'INSERT INTO fan_center_automation VALUES (?,?) ON DUPLICATE KEY UPDATE last_check=?',[$club,$now,$now]);
            $profile=FanCenterService::profile($db,$club);
            $policy=self::policy($env,$db,$club);
            $choices=(int)$profile['fan_mood']<60
                ? ['fan_conflicts'=>'forum','fan_surveys'=>'forum','fan_expectations'=>'forum','fan_actions'=>'training']
                : ['fan_clubs'=>'club_meet','fan_surveys'=>'forum','fan_expectations'=>'training','fan_actions'=>'training'];
            $international=FanCenterService::query($db,'SELECT N.country FROM fan_center_network N JOIN verein V ON V.id=N.club_id
                JOIN liga L ON L.id=V.liga_id WHERE N.club_id=? AND N.country<>L.land AND N.interest>=4 ORDER BY N.interest DESC LIMIT 1',[$club])[0]['country']??'';
            if ($international!=='') $choices['fan_international']='international';
            foreach ($choices as $task=>$code) {
                $mode=$policy[$task]['mode']??'self';
                if ($mode==='self') continue;
                try {
                    $target=$task==='fan_clubs' && ClubCultureService::ready($db)
                        ? (int)(FanCenterService::query($db,"SELECT id FROM fanclub WHERE club_id=? AND recognized_at IS NOT NULL
                            AND culture_status IN ('active','established') ORDER BY loyalty,id LIMIT 1",[$club])[0]['id']??0):0;
                    self::request($env,$db,$club,null,$code,0,$international,$mode==='auto'?'auto':'proposal',0,$task,0,$target);
                    break;
                } catch (BusinessRuleException $ignored) {
                    // Try another delegated task when a prerequisite or budget prevents this one.
                } catch (Throwable $error) {
                    error_log('Fan-Zentrale automation for club '.$club.': '.$error->getMessage());
                    break;
                }
            }
        }
    }

    private static function complete(WebSoccer $env,DbConnection $db,int $club,int $id,int $now): void {
        FanCenterService::atomic($db,static function () use ($env,$db,$club,$id,$now) {
            CampusCenterService::lockClub($db,$club);
            $row=FanCenterService::query($db,"SELECT * FROM fan_center_actions WHERE id=? AND status='planned' AND due_at<=? FOR UPDATE",[$id,$now])[0]??[];
            $profile=FanCenterService::query($db,'SELECT * FROM club_fan_profile WHERE club_id=? FOR UPDATE',[$club])[0]??[];
            if (!$row || !$profile) return;
            $code=$row['code'];
            [, , , , , ,$mood,$binding,$growth,$reach]=FanCenterService::ACTIONS[$code];
            $config=FanCenterService::settings($db);
            $staff=FanCenterService::staff($env,$db,$club);
            $facilities=FanCenterService::facilities($db,$club);
            $level=(int)($facilities['fanpark']['infra_level']??0)+(int)($facilities['museum']['infra_level']??0)
                +(int)($facilities['fan_center']['infra_level']??0)+(int)($facilities['fan_mile']['infra_level']??0);
            $staffFactor=max(.7,min(1.3,1+(($staff['score']??50)-50)/150*$config['staff_effect']));
            $effect=min(2,$config['event_effect']*$staffFactor*(1+min(.15,$level*.02)));
            $moodBefore=(int)$profile['fan_mood'];
            $fansBefore=(int)$profile['fans_total'];
            $growth=min((float)$config['growth_cap'],$growth*$effect*FanEcosystemService::getSaturationFactor($fansBefore));
            $fansAfter=$fansBefore+(int)round($fansBefore*$growth/100);
            $moodAfter=min(100,$moodBefore+(int)round($mood*$effect));
            if (in_array($code,['family','away','tour'],true) && $fansAfter>$fansBefore) {
                $favored=$code==='away'?'core':'family';
                foreach (FanCenterService::GROUPS as $group=>$unused) {
                    $allocation=$group===$favored ? 1 : 0;
                    $pct=$profile[$group.'_pct']*$fansBefore/100 + ($fansAfter-$fansBefore)*$allocation;
                    $profile[$group.'_pct']=round(100*$pct/$fansAfter,2);
                }
            }
            $update=['fans_total'=>$fansAfter,'fan_mood'=>$moodAfter,'last_growth_pct'=>$growth,'updated_ts'=>$now];
            foreach (FanCenterService::GROUPS as $group=>$unused) $update[$group.'_pct']=$profile[$group.'_pct'];
            $db->queryUpdate($update,'club_fan_profile','club_id=%d',$club);
            $db->queryInsert(['club_id'=>$club,'event_ts'=>$now,'event_key'=>'fan_action_'.$code,'event_ref'=>'fan-action:'.$id,
                'fans_before'=>$fansBefore,'fans_after'=>$fansAfter,'growth_pct'=>$growth,'mood_after'=>$moodAfter],'club_fan_history');
            FanCenterService::updateState($db,$club,$profile,(int)round($binding*$effect),(int)round($reach*$effect));
            if ($code==='international') FanCenterService::query($db,'UPDATE fan_center_network SET interest=LEAST(600,interest+?) WHERE club_id=? AND country=?',
                [max(0,(int)round(4*$effect)),$club,$row['country']]);
            if ($code==='club_meet') FanCenterService::query($db,'UPDATE fan_center_network SET interest=LEAST(600,interest+?) WHERE club_id=? AND interest>=4',
                [max(0,(int)round(2*$effect)),$club]);
            if (!empty($row['target_fanclub_id'])) ClubCultureService::completeActivity($db,$club,(int)$row['target_fanclub_id'],
                $id,$now,FanCenterService::ACTIONS[$code][0],$effect);
            $bonus=(int)round(($code==='opening'?7:($code==='autograph'?6:0))*$effect);
            FanCenterService::query($db,"UPDATE fan_center_actions SET status='done',completed_at=?,mood_delta=?,fan_delta=?,bonus=?,bonus_until=? WHERE id=?",
                [$now,$moodAfter-$moodBefore,$fansAfter-$fansBefore,$bonus,$bonus?$now+14*86400:0,$id]);
            FanCenterService::sample($db,$club,FanCenterService::currentSeason($db,$club),array_replace($profile,$update),$fansBefore);
        });
    }
}

