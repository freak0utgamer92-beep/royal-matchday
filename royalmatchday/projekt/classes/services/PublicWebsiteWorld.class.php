<?php

final class PublicWebsiteWorld {
    private PublicWebsiteService $site;

    public function __construct(PublicWebsiteService $site) {
        $this->site = $site;
    }

    public function seasons(): array {
        $rows = $this->site->rows("SELECT C.id,C.name,C.start_date,C.status,C.completed_at,
            CASE WHEN C.completed_at>0 THEN C.completed_at ELSE C.planned_end_date END AS end_date
            FROM season_cycle C WHERE C.status IN ('active','running','completed','finished')
            OR EXISTS (SELECT 1 FROM saison S JOIN liga L ON L.id=S.liga_id
                WHERE S.season_cycle_id=C.id AND ".LeagueVisibilityService::publicLeagueWhere('L').")
            ORDER BY (C.status IN ('active','running')) DESC,C.start_date DESC,C.id DESC");
        return array_column($rows,null,'id');
    }

    public function directory(array $leagues, array $vacancies, bool $includeWorldStats = false): array {
        if (!$leagues) return [];
        $ids = implode(',',array_map('intval',array_column($leagues,'id')));
        $free = array_column($vacancies,null,'team_id');
        $worldStats = $includeWorldStats ? 'COALESCE(S.p_sitz,0)+COALESCE(S.p_steh,0) AS capacity,
            V.sa_punkte AS points,V.sa_tore AS goals_for,V.sa_gegentore AS goals_against,
            V.sa_spiele AS played,V.sa_siege AS wins,V.sa_unentschieden AS draws,V.sa_niederlagen AS losses,' : '';
        $clubs = $this->site->rows("SELECT $worldStats V.id AS team_id,V.name AS team_name,V.bild AS team_picture,
            L.id AS league_id,L.name AS league_name,L.land AS league_country,S.picture AS stadium_picture,
            COALESCE(P.players,0) AS squad_players,COALESCE(P.market_value,0) AS squad_marketvalue,
            RANK() OVER (PARTITION BY L.id ORDER BY V.sa_punkte DESC,V.sa_tore-V.sa_gegentore DESC,V.sa_siege DESC,V.sa_tore DESC) AS table_rank
            FROM verein V JOIN liga L ON L.id=V.liga_id LEFT JOIN stadion S ON V.stadion_id=S.id
            LEFT JOIN (SELECT verein_id,COUNT(*) AS players,SUM(marktwert) AS market_value FROM spieler
                WHERE status=1 GROUP BY verein_id) P ON P.verein_id=V.id
            WHERE V.liga_id IN ($ids) AND V.status=1 AND V.nationalteam<>'1' AND COALESCE(V.is_reserve,0)=0
            ORDER BY V.name");
        foreach ($clubs as &$club) {
            $club['availability'] = $free[$club['team_id']]['availability'] ?? 'managed';
            $club['deadline'] = $free[$club['team_id']]['deadline'] ?? '';
            $club['size'] = PublicWebsiteService::clubSize((int) $club['squad_marketvalue']);
        }
        return $clubs;
    }

    private function matchWhere(int $seasonId, int $leagueId): string {
        $where = "WHERE ".LeagueVisibilityService::publicLeagueWhere('HL')." AND ".LeagueVisibilityService::publicLeagueWhere('GL')
            ." AND ((S.liga_id IS NULL OR S.liga_id=0) OR (ML.id IS NOT NULL AND ".LeagueVisibilityService::publicLeagueWhere('ML')."))";
        if ($seasonId) $where .= " AND A.season_cycle_id=".$seasonId;
        if ($leagueId) $where .= " AND S.liga_id=".$leagueId." AND S.spieltyp='Ligaspiel'";
        return $where;
    }

    private function matchSource(): string {
        return " FROM spiel S JOIN verein H ON H.id=S.home_verein JOIN verein G ON G.id=S.gast_verein
            JOIN liga HL ON HL.id=H.liga_id JOIN liga GL ON GL.id=G.liga_id
            LEFT JOIN liga ML ON ML.id=S.liga_id LEFT JOIN saison A ON A.id=S.saison_id ";
    }

    private function fixturesWhere(int $seasonId, int $leagueId, string $cup): string {
        $where = $this->matchWhere($seasonId,$leagueId);
        if ($cup!=='') return $where." AND S.spieltyp='Pokalspiel' AND S.pokalname='".$this->site->escapeSql($cup)."'";
        return $leagueId ? $where : $where." AND S.berechnet='1'";
    }

    public function standingsFixtures(int $seasonId, int $leagueId, string $cup): array {
        return $this->site->rows("SELECT S.pokalrunde,S.pokalgruppe,S.berechnet,S.home_tore,S.gast_tore,
            H.id AS home_id,H.name AS home_name,G.id AS guest_id,G.name AS guest_name".
            $this->matchSource().$this->fixturesWhere($seasonId,$leagueId,$cup));
    }

    public function fixturePage(int $seasonId, int $leagueId, string $cup, bool $recent, int $page): array {
        $size = 20;
        $where = $this->fixturesWhere($seasonId,$leagueId,$cup);
        if ($recent) {
            $now = (int) getNowAsTimestamp();
            $where .= ' AND S.datum BETWEEN '.($now - 86400).' AND '.$now;
        }
        $total = (int) $this->site->rows("SELECT COUNT(*) AS total".$this->matchSource().$where)[0]['total'];
        $pages = max(1,(int) ceil($total/$size));
        $page = max(1,min($page,$pages));
        $offset = ($page-1)*$size;
        $order = $leagueId || $cup!=='' ? ' ASC' : ' DESC';
        $rows = $this->site->rows("SELECT S.id,S.datum,S.spieltyp,S.spieltag,S.pokalrunde,S.pokalname,
            S.berechnet,S.home_tore,S.gast_tore,H.name AS home_name,H.bild AS home_logo,
            G.name AS guest_name,G.bild AS guest_logo,COALESCE(ML.name,HL.name) AS league_name,
            COALESCE(ML.logo,HL.logo) AS league_logo,C.logo AS cup_logo".
            $this->matchSource()." LEFT JOIN cup C ON C.name=S.pokalname ".$where.
            " ORDER BY S.datum".$order.",S.id".$order." LIMIT ".$size." OFFSET ".$offset);
        return ['rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>$pages];
    }

    public function footballWorldCups(int $cycleId): array {
        return $this->site->rows("SELECT S.pokalname AS name,COUNT(*) AS fixtures,
            GROUP_CONCAT(DISTINCT HL.land ORDER BY HL.land SEPARATOR '|') AS home_countries,
            GROUP_CONCAT(DISTINCT GL.land ORDER BY GL.land SEPARATOR '|') AS away_countries"
            .$this->matchSource().$this->matchWhere($cycleId,0)
            ." AND H.nationalteam<>'1' AND G.nationalteam<>'1' AND COALESCE(H.is_reserve,0)=0
            AND COALESCE(G.is_reserve,0)=0 AND S.spieltyp='Pokalspiel' AND TRIM(S.pokalname)<>''
            GROUP BY S.pokalname ORDER BY S.pokalname");
    }

    private function footballWorldCompletedMatches(int $cycleId): string {
        return $this->matchSource().$this->matchWhere($cycleId,0)
            ." AND S.berechnet='1' AND S.spieltyp IN ('Ligaspiel','Pokalspiel') AND S.datum>0 AND S.datum<=".(int)getNowAsTimestamp()
            ." AND H.nationalteam<>'1' AND G.nationalteam<>'1' AND COALESCE(H.is_reserve,0)=0 AND COALESCE(G.is_reserve,0)=0";
    }

    public function footballWorldMatchRecord(int $cycleId): ?array {
        return $this->site->rows("SELECT S.id,S.datum,S.home_tore,S.gast_tore,H.id AS home_id,G.id AS away_id,H.name AS home_name,G.name AS guest_name"
            .$this->footballWorldCompletedMatches($cycleId)
            ." ORDER BY S.home_tore+S.gast_tore DESC,S.datum ASC,S.id ASC LIMIT 1")[0] ?? null;
    }

    public function footballWorldMatches(int $cycleId): array {
        return $this->site->rows("SELECT S.id,S.liga_id,S.datum,S.home_tore,S.gast_tore,S.pokalname,
            H.name AS home_name,G.name AS guest_name,COALESCE(ML.name,HL.name) AS league_name"
            .$this->footballWorldCompletedMatches($cycleId)." ORDER BY S.datum DESC,S.id DESC LIMIT 50");
    }

    public function footballWorldSchedule(int $cycleId): array {
        if (!$cycleId) return [];
        $now = (int)getNowAsTimestamp();
        $base = "SELECT S.id,S.liga_id,S.datum,S.minutes,S.home_tore,S.gast_tore,S.pokalname,
                  H.name AS home_name,G.name AS guest_name,H.bild AS home_logo,G.bild AS guest_logo,
                  COALESCE(ML.name,HL.name) AS league_name"
            .$this->matchSource().$this->matchWhere($cycleId,0)
            ." AND S.berechnet='0' AND S.spieltyp IN ('Ligaspiel','Pokalspiel')
               AND H.nationalteam<>'1' AND G.nationalteam<>'1' AND COALESCE(H.is_reserve,0)=0 AND COALESCE(G.is_reserve,0)=0";
        return [
            'live'=>$this->site->rows($base." AND S.minutes>0 AND S.datum<=$now ORDER BY S.datum DESC,S.id DESC LIMIT 5"),
            'next'=>$this->site->rows($base." AND S.datum>=$now AND COALESCE(S.minutes,0)=0 ORDER BY S.datum,S.id LIMIT 5"),
        ];
    }

    public function footballWorldCupFinals(int $cycleId): array {
        $stored = $this->site->rows("SHOW COLUMNS FROM spiel LIKE 'winner_team_id'") ? 'NULLIF(S.winner_team_id,0),' : '';
        $winner = "COALESCE($stored CASE WHEN S.home_tore>S.gast_tore THEN H.id WHEN S.gast_tore>S.home_tore THEN G.id END)";
        return $this->site->rows("SELECT S.pokalname AS name,$winner AS winner_team_id"
            .$this->footballWorldCompletedMatches($cycleId)." AND S.spieltyp='Pokalspiel' AND S.pokalrunde='Finale'
            AND TRIM(S.pokalname)<>'' AND $winner IN (H.id,G.id) ORDER BY S.datum,S.id");
    }

    public function live(): int {
        return (int) ($this->site->rows("SELECT COUNT(*) AS n".$this->matchSource().$this->matchWhere(0,0)
            ." AND S.berechnet='0' AND S.minutes>0 AND S.datum<=".time())[0]['n'] ?? 0);
    }

    public function completed(int $seasonId): int {
        return (int) ($this->site->rows("SELECT COUNT(*) AS n".$this->matchSource().$this->matchWhere($seasonId,0)
            ." AND S.berechnet='1'")[0]['n'] ?? 0);
    }

    public function winners(?array $league, ?array $cup): array {
        if ($league) return $this->site->rows("SELECT C.name AS season,V.name AS winner FROM saison S
            JOIN season_cycle C ON C.id=S.season_cycle_id JOIN verein V ON V.id=S.platz_1_id
            JOIN liga L ON L.id=V.liga_id WHERE S.beendet='1' AND S.liga_id=".(int)$league['id']
            ." AND ".LeagueVisibilityService::publicLeagueWhere('L')." ORDER BY C.start_date DESC");
        if (!$cup || !$this->site->tableExists('international_competition_archive')) return [];
        return $this->site->rows("SELECT A.season_name AS season,V.name AS winner FROM international_competition_archive A
            JOIN verein V ON V.id=A.winner_team_id JOIN liga L ON L.id=V.liga_id
            WHERE A.competition_name='".$this->site->escapeSql($cup['name'])."' AND ".LeagueVisibilityService::publicLeagueWhere('L')."
            ORDER BY A.season_id DESC");
    }

    public static function standings(array $fixtures, bool $cup): array {
        $teams = $groups = [];
        foreach ($fixtures as $row) {
            $sides = [(int) $row['home_id']=>$row['home_name'],(int) $row['guest_id']=>$row['guest_name']];
            $teams += $sides;
            if ($cup && !str_starts_with(mb_strtolower((string) $row['pokalrunde']),'ligaphase') && empty($row['pokalgruppe'])) continue;
            $group = trim((string) $row['pokalgruppe']);
            foreach ($sides as $id=>$name) {
                $groups[$group][$id] ??= ['name'=>$name,'games'=>0,'gf'=>0,'ga'=>0,'points'=>0];
            }
            if ($row['berechnet']!=='1' && $row['berechnet']!==1) continue;
            foreach (['home','guest'] as $side) {
                $home = $side==='home';
                $id = (int) $row[$side.'_id'];
                $goals = (int) $row[$home?'home_tore':'gast_tore'];
                $against = (int) $row[$home?'gast_tore':'home_tore'];
                $groups[$group][$id]['games']++;
                $groups[$group][$id]['gf'] += $goals;
                $groups[$group][$id]['ga'] += $against;
                $groups[$group][$id]['points'] += $goals>$against ? 3 : ($goals===$against ? 1 : 0);
            }
        }
        asort($teams,SORT_NATURAL | SORT_FLAG_CASE);
        ksort($groups,SORT_NATURAL);
        foreach ($groups as &$table) {
            usort($table,static fn($a,$b)=>($b['points']<=>$a['points'])
                ?: (($b['gf']-$b['ga'])<=>($a['gf']-$a['ga'])) ?: ($b['gf']<=>$a['gf']) ?: strcasecmp($a['name'],$b['name']));
        }
        return [$teams,$groups];
    }
}

