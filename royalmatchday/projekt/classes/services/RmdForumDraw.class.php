<?php

/** Forum publication for completed draws already released to the game schedule. */
final class RmdForumDraw {
    private static function q(DbConnection $db,string $sql,array $args=[]): array {
        return RmdSpotlightService::query($db,$sql,$args);
    }

    public static function ready(DbConnection $db): bool {
        return (bool)self::q($db,"SHOW TABLES LIKE 'rmd_forum_draw'");
    }

    public static function saveNativeFixtures(DbConnection $db,int $season,string $cup,string $round,array $fixtures): void {
        $save=static function()use($db,$season,$cup,$round,$fixtures):void {
            $ids=[];
            foreach ($fixtures as $fixture) {
                unset($fixture['_return']);
                $db->queryInsert($fixture,'spiel');
                $ids[]=(int)$db->getLastInsertedId();
            }
            if ($season>0 && $ids && self::ready($db)) self::record($db,$season,$cup,$round,$ids,getNowAsTimestamp());
        };
        // Season Center and simulation may already own the transaction.
        if ((int)self::q($db,'SELECT @@in_transaction AS active')[0]['active']) $save();
        else TrainingCenterService::atomic($db,$save);
    }

    private static function record(DbConnection $db,int $season,string $cup,string $round,array $ids,int $time,?int $show=null): void {
        $name=mb_strtolower(trim($cup));
        $aliases=['champions league','europa league','conference league'];
        if (in_array($name,$aliases,true)) $name='uefa '.$name;
        $key=hash('sha256',json_encode([$season,$name,mb_strtolower(trim($round))],JSON_THROW_ON_ERROR));
        self::q($db,'INSERT INTO rmd_forum_draw (draw_key,season_id,competition,round_name,published_at,show_id,match_ids)
            VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE draw_key=draw_key',
            [$key,$season,$cup,$round,$time,$show,json_encode($ids,JSON_THROW_ON_ERROR)]);
    }

    public static function completeNationalRound(DbConnection $db,int $season,string $cup,string $round,int $roundId,bool $twoLegs): void {
        if ($season<=0 || !self::ready($db)) return;
        $expected=(int)(self::q($db,"SELECT R.participant_count FROM competition_season S
            JOIN competition_round_config R ON R.config_id=S.config_id AND R.round_name=?
            WHERE S.season_id=? AND S.cup_name=? ORDER BY S.id DESC LIMIT 1",[$round,$season,$cup])[0]['participant_count']??0);
        if ($expected<2 || self::q($db,'SELECT team_id FROM cup_round_pending WHERE cup_round_id=? LIMIT 1',[$roundId])) return;
        $ids=array_map('intval',array_column(self::q($db,"SELECT id FROM spiel WHERE saison_id=? AND pokalname=? AND pokalrunde=?
            AND home_verein>0 AND gast_verein>0 ORDER BY id",[$season,$cup,$round]),'id'));
        if (count($ids)===intdiv($expected,2)*($twoLegs?2:1)) self::record($db,$season,$cup,$round,$ids,getNowAsTimestamp());
    }

    private static function importFinishedBroadcasts(DbConnection $db): void {
        if (!FmtvService::ready($db)) return;
        foreach (self::q($db,"SELECT S.id,S.season_id,S.competition,S.round_name,S.ends_at
            FROM fmtv_show S WHERE S.mode='official' AND S.status='finished' AND S.ends_at BETWEEN 1 AND ?
                AND S.format IN ('knockout','league') AND S.competition<>'UEFA Youth League'
                AND (".FmtvService::drawParticipantsVisibilitySql('S').")
                AND ".LeagueVisibilityService::nationalCupVisibilitySql($db,'S.competition')."
                AND NOT EXISTS (SELECT 1 FROM rmd_forum_draw D WHERE D.show_id=S.id)
            ORDER BY S.ends_at,S.id",[getNowAsTimestamp()]) as $show) {
            try {
                $ids=self::broadcastMatchIds($db,$show);
                if ($ids) self::record($db,(int)$show['season_id'],$show['competition'],$show['round_name'],$ids,(int)$show['ends_at'],(int)$show['id']);
            } catch (Throwable $error) {
                error_log('Forum-Auslosung fmTV '.$show['id'].' '.$error->getMessage());
            }
        }
    }

    private static function broadcastMatchIds(DbConnection $db,array $show): array {
        $key=static fn(array $match): string => $match['pokalrunde'].':'.$match['home_verein'].':'.$match['gast_verein'];
        $saved=[];
        foreach (self::q($db,'SELECT id,pokalrunde,home_verein,gast_verein FROM spiel WHERE saison_id=? AND pokalname=?',
            [(int)$show['season_id'],$show['competition']]) as $match) {
            $saved[$key($match)][]=(int)$match['id'];
        }
        $ids=[];
        foreach (self::q($db,'SELECT payload FROM fmtv_fixture WHERE show_id=? ORDER BY id',[(int)$show['id']]) as $row) {
            $fixture=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
            $matches=$saved[$key($fixture)]??[];
            if (count($matches)!==1) return [];
            $ids[]=$matches[0];
        }
        return $ids;
    }

    public static function publishPending(DbConnection $db): void {
        self::importFinishedBroadcasts($db);
        $author=(int)(self::q($db,"SELECT U.id FROM user U WHERE U.status='1' ORDER BY (".
            RmdIngameAdmin::condition($db,'U').") DESC,U.id LIMIT 1")[0]['id']??0);
        if (!$author) return;

        foreach (self::q($db,'SELECT draw_key,competition FROM rmd_forum_draw WHERE thread_id=0 ORDER BY published_at,draw_key') as $entry) {
            try {
                $board=RmdForumStructure::drawBoard($db,$entry['competition']);
                if ($board) self::publish($db,$entry['draw_key'],$board,$author);
            } catch (Throwable $error) {
                error_log('Forum-Auslosung '.$entry['draw_key'].' '.$error->getMessage());
            }
        }
    }

    private static function publish(DbConnection $db,string $key,int $board,int $author): void {
        TrainingCenterService::atomic($db,static function()use($db,$key,$board,$author):void {
            $entry=self::q($db,'SELECT * FROM rmd_forum_draw WHERE draw_key=? AND thread_id=0 FOR UPDATE',[$key])[0]??null;
            if (!$entry) return;
            $target=self::q($db,"SELECT P.title,P.rmd_key FROM forum_board B JOIN forum_board P ON P.id=B.parent_id
                JOIN forum_category C ON C.id=P.category_id AND C.id=B.category_id
                WHERE B.id=? AND B.archived=0 AND P.archived=0 AND C.archived=0 AND B.active=1 AND P.active=1 AND C.active=1
                    AND B.visibility='public' AND P.visibility='public' AND C.visibility='public' FOR UPDATE",[$board])[0]??null;
            if (!$target) return;
            $ids=array_unique(array_map('intval',json_decode($entry['match_ids'],true,32,JSON_THROW_ON_ERROR)));
            if (!$ids) return;
            $matches=self::q($db,"SELECT M.*,H.name home_name,H.bild home_logo,A.name away_name,A.bild away_logo,
                COALESCE(NULLIF(HL.visibility_mode,''),'active') home_league_mode,
                COALESCE(NULLIF(AL.visibility_mode,''),'active') away_league_mode
                FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein A ON A.id=M.gast_verein
                LEFT JOIN liga HL ON HL.id=H.liga_id LEFT JOIN liga AL ON AL.id=A.liga_id
                WHERE M.id IN (".implode(',',$ids).") AND M.saison_id=? AND M.pokalname=?
                ORDER BY M.pokalgruppe,M.spieltag,M.datum,M.id",[(int)$entry['season_id'],$entry['competition']]);
            if (count($matches)!==count($ids)) return;
            if (!array_filter($matches,static fn($match)=>$match['home_league_mode']==='active'||$match['away_league_mode']==='active')) return;
            $season=self::q($db,'SELECT name FROM saison WHERE id=?',[(int)$entry['season_id']])[0]['name']??'';
            $pots=$entry['show_id']?self::q($db,'SELECT P.pot,V.name FROM fmtv_participant P JOIN verein V ON V.id=P.team_id
                WHERE P.show_id=? AND P.pot>0 ORDER BY P.pot,V.name',[(int)$entry['show_id']]):[];
            [$body,$html]=self::content($db,$entry,$target,$season,$matches,$pots);
            $title=mb_substr('Auslosung | '.$target['title'].' – '.$entry['round_name'],0,240);
            $now=getNowAsTimestamp();
            self::q($db,'INSERT INTO forum_thread(board_id,user_id,title,created_at,updated_at,last_post_at)
                VALUES(?,?,?,?,?,?)',[$board,$author,$title,$now,$now,$now]);
            $thread=(int)$db->getLastInsertedId();
            self::q($db,'INSERT INTO forum_post(thread_id,user_id,body,created_at,updated_at,rmd_report_html)
                VALUES(?,?,?,?,?,?)',[$thread,$author,$body,$now,$now,$html]);
            $post=(int)$db->getLastInsertedId();
            self::q($db,'UPDATE forum_thread SET last_post_id=? WHERE id=?',[$post,$thread]);
            self::q($db,'UPDATE rmd_forum_draw SET thread_id=? WHERE draw_key=?',[$thread,$key]);
        });
    }

    private static function e(string $text): string {
        return htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    private static function image(string $root,?string $path): string {
        if (!$path) return '';
        $url=preg_match('~^https?://~i',$path)?$path:$root.'/'.$path;
        return '<img src="'.self::e($url).'" alt="" width="34" height="34" loading="lazy">';
    }

    private static function content(DbConnection $db,array $entry,array $target,string $season,array $matches,array $pots): array {
        $root=rtrim((string)getConfig('context_root',''),'/');
        $title=$target['title'].' · '.$entry['round_name'];
        $date=date('d.m.Y H:i',(int)$entry['published_at']).' Uhr';
        $context=implode(' · ',array_filter([$season,$date]));
        $html='<div class="forum-draw"><header>'.self::image($root,RmdForumStructure::logo($db,$target)).
            '<div><strong>'.self::e($title).'</strong><div>'.self::e($context).'</div></div></header>';
        $lines=[$title,$context];
        $byGroup=[];
        foreach ($matches as $match) $byGroup[trim((string)$match['pokalgruppe'])][]=$match;
        foreach ($byGroup as $group=>$fixtures) {
            if ($group!=='') {
                $label=str_starts_with((string)$group,'Gruppe ') ? (string)$group : 'Gruppe '.$group;
                $teams=array_unique([...array_column($fixtures,'home_name'),...array_column($fixtures,'away_name')]);
                natcasesort($teams);
                $html.='<h4>'.self::e($label).'</h4><p>'.self::e(implode(', ',$teams)).'</p>';
                $lines[]=$label.' · '.implode(', ',$teams);
            }
            $datesByPair=[];
            foreach ($fixtures as $match) {
                $pair=$match['home_verein'].':'.$match['gast_verein'];
                $datesByPair[$pair]=(int)$match['datum'];
            }
            $html.='<ul>';
            foreach ($fixtures as $match) {
                $info=(int)$match['datum']>0?date('d.m.Y H:i',(int)$match['datum']).' Uhr':'';
                if ($match['pokalrunde']!==$entry['round_name']) {
                    $info=$match['pokalrunde'].($info?' · '.$info:'');
                } elseif ($group==='' && ($reverseDate=$datesByPair[$match['gast_verein'].':'.$match['home_verein']]??0)>0
                    && $reverseDate!==(int)$match['datum']) {
                    $info=((int)$match['datum']<$reverseDate?'Hinspiel':'Rückspiel').($info?' · '.$info:'');
                }
                $home=self::image($root,ClubCenterService::asset('uploads/club',$match['home_logo'])).self::e($match['home_name']);
                $away=self::image($root,ClubCenterService::asset('uploads/club',$match['away_logo'])).self::e($match['away_name']);
                $html.='<li><div class="forum-draw-pair"><span>'.$home.'</span><b>–</b><span>'.$away.'</span></div>'.
                    ($info?'<small>'.self::e($info).'</small>':'').'</li>';
                $lines[]=$match['home_name'].' – '.$match['away_name'].($info?' · '.$info:'');
            }
            $html.='</ul>';
        }
        $groups=[];
        foreach ($pots as $pot) $groups[(int)$pot['pot']][]=$pot['name'];
        if ($groups) {
            $html.='<details><summary>Lostöpfe</summary><ul>';
            foreach ($groups as $pot=>$teams) {
                $line='Topf '.$pot.' · '.implode(', ',$teams);
                $lines[]=$line;
                $html.='<li>'.self::e($line).'</li>';
            }
            $html.='</ul></details>';
        }
        $page=match($target['rmd_key']) {
            'international:cl'=>'champions-league', 'international:el'=>'europa-league',
            'international:ecl'=>'conference-league', 'international:sc'=>'super-cup',
            default=>str_starts_with($target['rmd_key'],'international:')?'international-competition':'nationalcup',
        };
        $params=$page==='nationalcup'?['cup'=>$entry['competition'],'season'=>$season,'round'=>$entry['round_name']]
            : ['season'=>(int)$entry['season_id']];
        $link=$root.'/index.php?'.http_build_query(['page'=>$page]+$params);
        $html.='<footer><a href="'.self::e($link).'">Zum Wettbewerb</a>';
        if ($entry['show_id']) {
            $link=$root.'/index.php?page=home&fmtv='.(int)$entry['show_id'];
            $html.=' <a href="'.self::e($link).'">Auslosung auf fmTV</a>';
        }
        return [implode("\n",$lines),$html.'</footer></div>'];
    }
}
