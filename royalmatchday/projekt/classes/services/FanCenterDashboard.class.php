<?php

final class FanCenterDashboard {
    public static function seasons(DbConnection $db,int $club,int $current): array {
        return FanCenterService::query($db,"SELECT S.id,S.name,S.beendet,
            (SELECT MIN(M.datum) FROM spiel M WHERE M.saison_id=S.id AND M.spieltyp='Ligaspiel') kickoff
            FROM saison S WHERE S.id=? OR EXISTS (SELECT 1 FROM spiel M WHERE M.saison_id=S.id
                AND M.spieltyp='Ligaspiel' AND (M.home_verein=? OR M.gast_verein=?))
            OR EXISTS (SELECT 1 FROM fan_center_seasons F WHERE F.season_id=S.id AND F.club_id=?)
            ORDER BY S.id DESC",[$current,$club,$club,$club]);
    }

    public static function timeline(DbConnection $db,int $club,array $seasons,int $current,array $profile,array $state): array {
        $snapshots=array_column(FanCenterService::query($db,'SELECT * FROM fan_center_seasons WHERE club_id=?',[$club]),null,'season_id');
        $legacy=array_column(FanCenterService::query($db,"WITH history AS (
            SELECT M.saison_id AS season_id,H.fans_before,H.fans_after,H.mood_after,
                ROW_NUMBER() OVER(PARTITION BY M.saison_id ORDER BY M.datum,H.id) opening_row,
                ROW_NUMBER() OVER(PARTITION BY M.saison_id ORDER BY M.datum DESC,H.id DESC) closing_row
            FROM club_fan_history H JOIN spiel M ON H.event_ref=CONCAT('match:',M.id,':',H.club_id)
            WHERE H.club_id=? AND H.event_ref LIKE 'match:%' AND M.spieltyp='Ligaspiel' AND M.saison_id>0
        ) SELECT season_id,MAX(IF(opening_row=1,fans_before,NULL)) fans_open,
            MAX(IF(closing_row=1,fans_after,NULL)) fans_latest,MAX(IF(closing_row=1,mood_after,NULL)) mood_latest,
            MIN(mood_after) mood_min,MAX(mood_after) mood_max,AVG(mood_after) mood_avg
            FROM history GROUP BY season_id",[$club]),null,'season_id');
        $attendance=array_column(FanCenterService::query($db,"SELECT saison_id,COUNT(*) games,
            MAX(zuschauer) crowd,AVG(zuschauer) average_audience
            FROM spiel WHERE home_verein=? AND berechnet='1' AND spieltyp='Ligaspiel' AND zuschauer IS NOT NULL
            GROUP BY saison_id",[$club]),null,'saison_id');
        $occupancy=[];
        if (self::hasTable($db,'ticketing_match_sale')) {
            $occupancy=array_column(FanCenterService::query($db,"SELECT M.saison_id,
                AVG(LEAST(100,100*M.zuschauer/NULLIF(CAST(JSON_UNQUOTE(JSON_EXTRACT(X.payload,'$.capacity')) AS UNSIGNED),0))) occupancy
                FROM ticketing_match_sale X JOIN spiel M ON M.id=X.match_id
                WHERE X.club_id=? AND M.home_verein=? AND M.berechnet='1' AND M.spieltyp='Ligaspiel'
                AND M.zuschauer IS NOT NULL AND JSON_VALID(X.payload) GROUP BY M.saison_id",[$club,$club]),'occupancy','saison_id');
        }
        $rows=[];
        foreach ($seasons as $season) {
            $id=(int)$season['id'];
            $snapshot=$snapshots[$id]??[];
            $historic=$legacy[$id]??[];
            $row=$snapshot?:$historic;
            // Match history predating the upgrade remains the earliest observed starting point.
            if ($historic) $row['fans_open']=$historic['fans_open'];
            if ($snapshot && $historic) {
                $row['mood_min']=min((int)$snapshot['mood_min'],(int)$historic['mood_min']);
                $row['mood_max']=max((int)$snapshot['mood_max'],(int)$historic['mood_max']);
            }
            $row['mood_avg']=$snapshot ? (float)$snapshot['mood_sum']/max(1,(int)$snapshot['observations']) : ($historic['mood_avg']??null);
            if ($id===$current) {
                $row['fans_latest']=(int)$profile['fans_total'];
                $row['mood_latest']=(int)$profile['fan_mood'];
                $row['binding']=$state['binding'];
                $row['reach']=$state['reach'];
            }
            $opening=(int)($row['fans_open']??0);
            $closing=$row['fans_latest']??null;
            $row['delta']=$opening>0 && $closing!==null ? $closing-$opening : null;
            $row['growth']=$row['delta']!==null ? $row['delta']*100/$opening : null;
            $row['occupancy']=$occupancy[$id]??null;
            $rows[$id]=$season+$row+($attendance[$id]??[]);
        }
        return $rows;
    }

    public static function hasTable(DbConnection $db,string $name): bool {
        return (bool)FanCenterService::query($db,'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$name]);
    }

    public static function hasColumn(DbConnection $db,string $table,string $column): bool {
        return (bool)FanCenterService::query($db,'SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$column]);
    }

    public static function fixture(WebSoccer $env,DbConnection $db,int $club): array {
        $fixture=FanCenterService::query($db,"SELECT M.id,M.datum,M.spieltyp,M.spieltag,M.pokalname,M.pokalrunde,
            S.id AS venue_id,G.id AS opponent_id,G.name AS opponent,G.bild AS crest,S.name AS stadium,
            COALESCE(S.p_steh,0)+COALESCE(S.p_sitz,0)+COALESCE(S.p_haupt_steh,0)+COALESCE(S.p_haupt_sitz,0)+COALESCE(S.p_vip,0) AS physical
            FROM spiel M JOIN verein V ON V.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
            LEFT JOIN stadion S ON S.id=COALESCE(NULLIF(M.stadion_id,0),V.stadion_id)
            WHERE M.home_verein=? AND M.berechnet='0' AND M.datum>=? ORDER BY M.datum,M.id LIMIT 1",[$club,getNowAsTimestamp()])[0]??[];
        if (!$fixture || $fixture['physical']<1) return $fixture;
        try {
            $input=SimulationAudienceCalculator::ticketInput($env,$db,$club,(int)$fixture['opponent_id'],$fixture['spieltyp'],
                (string)$fixture['pokalname'],(int)$fixture['venue_id'],(string)$fixture['pokalrunde']);
            $quote=SimulationAudienceCalculator::ticketEstimate($input,$input['prices'],1.0,true);
        } catch (Throwable $error) {
            error_log('Fan-Zentrale ticket forecast: '.$error->getMessage());
            return $fixture;
        }
        $capacity=min((int)$fixture['physical'],(int)$quote['capacity']);
        if ($capacity<1) return $fixture;
        $expected=min($capacity,(int)$quote['audience']);
        $demand=max($expected,(int)$quote['ticket_demand']);
        return $fixture+['capacity'=>$capacity,'expected'=>$expected,'demand'=>$demand,'unmet'=>max(0,$demand-$expected),
            'occupancy'=>$expected*100/$capacity,'demand_pct'=>$demand*100/$capacity,
            'revenue'=>$expected===(int)$quote['audience']?$quote['revenue']:null];
    }

    public static function expectations(DbConnection $db,int $club,int $season,array $stats,bool $live): array {
        $matches=$season?FanCenterService::query($db,"SELECT home_verein,gast_verein,home_tore,gast_tore FROM spiel
            WHERE saison_id=? AND spieltyp='Ligaspiel' AND berechnet='1'",[$season]):[];
        $standings=[];
        $goals=$played=0;
        foreach ($matches as $match) {
            $home=(int)$match['home_verein'];
            $away=(int)$match['gast_verein'];
            $diff=(int)$match['home_tore']-(int)$match['gast_tore'];
            foreach ([$home=>$diff,$away=>-$diff] as $team=>$balance) {
                $standings[$team]??=['id'=>$team,'points'=>0,'diff'=>0,'goals'=>0];
                $scored=(int)($team===$home?$match['home_tore']:$match['gast_tore']);
                $standings[$team]['points']+=$balance>0?3:($balance===0?1:0);
                $standings[$team]['diff']+=$balance;
                $standings[$team]['goals']+=$scored;
                if ($team===$club) {
                    $goals+=$scored;
                    $played++;
                }
            }
        }
        uasort($standings,static fn($a,$b)=>$b['points']<=>$a['points'] ?: $b['diff']<=>$a['diff'] ?: $b['goals']<=>$a['goals'] ?: $a['id']<=>$b['id']);
        $index=array_search($club,array_keys($standings),true);
        $rank=$index===false?null:$index+1;
        if (!$live && $season && self::hasTable($db,'achievement')) {
            $place=FanCenterService::query($db,'SELECT `rank` FROM achievement WHERE team_id=? AND season_id=? AND `rank`>0 ORDER BY id DESC LIMIT 1',[$club,$season])[0]['rank']??null;
            if ($place!==null) $rank=(int)$place;
        }
        $target=(int)($stats['target_rank']??0);
        $label=$target===1?'Um die Meisterschaft spielen':($target===0?'Sportliches Saisonziel':'Platz '.$target.' oder besser erreichen');
        $record=$rank!==null && $target>0 ? max(0,min(100,90+($target-$rank)*12)) : null;
        $price=$live ? self::priceRatio($db,$club) : null;
        $youth=null;
        if ($played && $live && self::hasColumn($db,'transfer','transfer_youth_promotion')) {
            $start=(int)($stats['kickoff']??0);
            $data=FanCenterService::query($db,"SELECT COUNT(DISTINCT P.id) n FROM transfer T
                JOIN spieler P ON P.id=T.spieler_id AND P.verein_id=T.buyer_club_id
                WHERE T.buyer_club_id=? AND T.seller_club_id=T.buyer_club_id AND T.transfer_youth_promotion='to_first' AND T.datum>=? AND P.st_spiele>0",[$club,$start]);
            $youth=(int)$data[0]['n']*50;
        }
        $values=[
            [$label,'Erfolgsfans und Stammfans',$record,$rank ? 'Tabellenplatz '.$rank : 'Nach dem ersten Ligaspiel messbar'],
            ['Eigene Nachwuchsspieler integrieren','Hardcore-Fans und Stammfans',$youth,'Einsätze nach Beförderung aus der eigenen Jugend'],
            ['Bezahlbare Eintrittspreise','Familien-Fans',$price===null?null:max(0,100-max(0,$price-1)*125),'Reguläre Preise im Vergleich zum Liganiveau'],
            ['Attraktiven Fußball zeigen','Alle Fangruppen',$played?min(100,$goals/$played*55):null,$played?number_format($goals/$played,2,',','.').' Tore pro Ligaspiel':'Nach dem ersten Ligaspiel messbar'],
        ];
        return array_map(static function ($item) {
            [$label,$group,$score,$reason]=$item;
            $score=$score===null?null:(int)round(min(100,$score));
            return compact('label','group','score','reason')+['status'=>$score===null?'Noch offen':($score>=90?'Erfüllt':($score>=60?'Auf Kurs':'Handlungsbedarf'))];
        },$values);
    }

    public static function priceRatio(DbConnection $db,int $club): ?float {
        $row=FanCenterService::query($db,"SELECT V.preis_liga_stehen,V.preis_liga_sitz,L.preis_steh,L.preis_sitz
            FROM verein V JOIN liga L ON L.id=V.liga_id WHERE V.id=?",[$club])[0]??[];
        return ($row['preis_steh']??0)>0 && ($row['preis_sitz']??0)>0
            ? .60*$row['preis_liga_stehen']/$row['preis_steh']+.40*$row['preis_liga_sitz']/$row['preis_sitz'] : null;
    }

    public static function groups(int $fans,?array $mix,?array $opening,?int $start,?int $mood,?int $binding,?float $prices,array $settings): array {
        if (!$mix || array_sum($mix)<=0) return [];
        $total=array_sum($mix);
        $rows=[];
        $remaining=$fans;
        $degrees=0;
        foreach (FanCenterService::GROUPS as $key=>[$label,$priorities,$loyalty,$purchase,$sensitivity,$color]) {
            $sensitivity=(float)($settings['sensitivity_'.$key]??$sensitivity);
            $share=100*(float)($mix[$key]??0)/$total;
            $count=$key==='corporate'?$remaining:min($remaining,(int)round($fans*$share/100));
            $remaining-=$count;
            $next=$key==='corporate'?100:$degrees+$share;
            $startCount=$opening && $start!==null ? $start*(float)($opening[$key]??0)/100 : null;
            $rows[$key]=[
                'label'=>$label,'priorities'=>$priorities,'share'=>$share,'count'=>$count,'color'=>$color,
                'start'=>$degrees,'end'=>$next,'loyalty'=>$binding===null?null:self::score($loyalty+($binding-60)*.45),
                'mood'=>$mood===null?null:self::score(65+($mood-65)*(1.55-$loyalty/100)-max(0,($prices??1)-1)*$sensitivity),
                'purchase'=>$mood===null?null:self::score($purchase+($mood-60)*.4-max(0,($prices??1)-1)*$sensitivity),
                'sensitivity'=>$sensitivity>=25?'Hoch':($sensitivity>=15?'Mittel':'Gering'),
                'growth'=>$startCount>0 ? ($count-$startCount)*100/$startCount : null,
            ];
            $degrees=$next;
        }
        return $rows;
    }

    private static function score(float $value): int {
        return (int)round(max(0,min(100,$value)));
    }

    public static function finance(DbConnection $db,int $club,int $season): array {
        if ($season<1) return [];
        return FanCenterService::query($db,"SELECT finance_source_system source,COALESCE(SUM(betrag),0) total
            FROM konto WHERE verein_id=? AND finance_season_id=?
            AND ((finance_source_system IN ('tickets','fanshop','sponsoring','sponsor') AND betrag>0)
                OR (finance_source_system='fan_center' AND betrag<0)) GROUP BY finance_source_system",[$club,$season]);
    }
}

