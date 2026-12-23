<?php

/** Read models for the existing competition administration route. */
final class CompetitionCenterData
{
    private array $tables = [];

    public function __construct(private DbConnection $db) {}

    public function rows(string $sql, array $parameters = []): array
    {
        return RmdSpotlightService::query($this->db, $sql, $parameters);
    }

    public function has(string $table, ?string $column = null): bool
    {
        $key = $table.'.'.$column;
        if (array_key_exists($key, $this->tables)) return $this->tables[$key];
        $found = $column === null
            ? $this->rows('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table])
            : $this->rows('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table,$column]);
        return $this->tables[$key] = (bool)$found;
    }

    public function cycles(): array
    {
        if (!$this->has('season_cycle')) return [];
        return array_column($this->rows('SELECT id,name,status,start_date,completed_at FROM season_cycle
            ORDER BY start_date DESC,id DESC'), null, 'id');
    }

    public function templates(bool $includeRewardTemplates=false): array
    {
        if (!$this->has('competition_config', 'competitioncore_rules')
            || !DatabaseMigrationService::isMigrationApplied($this->db, '202612100003')) return [];
        $out = [];
        foreach ($this->rows('SELECT id,country_key,country_name,display_name,active,competition_type,competitioncore_rules
            FROM competition_config WHERE competitioncore_rules IS NOT NULL ORDER BY country_name,country_key') as $row) {
            if (!$includeRewardTemplates && (in_array($row['competition_type'],['youth_rewards','reserve_rewards'],true)
                || ($row['competition_type']==='international_club' && $row['country_key']==='sc'))) continue;
            $row['rules'] = json_decode($row['competitioncore_rules'], true, 512, JSON_THROW_ON_ERROR);
            $out[$row['competition_type']][$row['country_key']] = $row;
        }
        return $out;
    }

    public function leagues(int $cycle, bool $reserve = false): array
    {
        $seasonJoin = $cycle > 0 && $this->has('saison','season_cycle_id')
            ? 'LEFT JOIN (SELECT liga_id,MAX(id) AS season_id FROM saison WHERE season_cycle_id=? GROUP BY liga_id) S ON S.liga_id=L.id'
            : 'LEFT JOIN (SELECT NULL liga_id,NULL season_id) S ON 1=0';
        $arguments = str_contains($seasonJoin, '?') ? [$cycle] : [];
        return $this->rows("SELECT L.id,L.name,L.land,L.logo,L.country_code,L.league_level,L.visibility_mode,
            L.federation_id,L.international_eligible,L.national_cup_eligible,L.promote_count,L.relegate_count,
            COALESCE(V.clubs,0) clubs,S.season_id,
            EXISTS(SELECT 1 FROM spiel M WHERE M.saison_id=S.season_id AND M.spieltyp='Ligaspiel') has_fixtures
            FROM liga L $seasonJoin
            LEFT JOIN (SELECT liga_id,COUNT(*) clubs FROM verein
                WHERE status='1' AND COALESCE(nationalteam,'0')='0' AND COALESCE(is_reserve,0)=? GROUP BY liga_id) V ON V.liga_id=L.id
            WHERE COALESCE(L.is_reserve,0)=? ORDER BY L.land,L.league_level,L.name,L.id",
            [...$arguments, (int)$reserve, (int)$reserve]);
    }

    public function matchGroups(int $cycle): array
    {
        if (!$cycle || !$this->has('saison','season_cycle_id')) return [];
        return $this->rows("SELECT CASE WHEN M.spieltyp='Pokalspiel' THEN M.pokalname ELSE L.name END AS competition,
            CASE WHEN M.spieltyp='Ligaspiel' THEN COALESCE(L.country_code,'') ELSE '' END AS country,
            M.spieltyp AS kind,COUNT(*) AS fixtures,SUM(M.berechnet='1') AS played,
            MIN(CASE WHEN M.berechnet<>'1' AND M.datum>0 THEN M.datum END) AS next_match
            FROM saison S JOIN spiel M ON M.saison_id=S.id LEFT JOIN liga L ON L.id=S.liga_id
            WHERE S.season_cycle_id=? AND M.spieltyp IN ('Pokalspiel','Ligaspiel')
            GROUP BY competition,country,kind ORDER BY competition,country,kind", [$cycle]);
    }

    public function qualification(int $cycle): array
    {
        if (!$cycle || !$this->has('international_competition_qualification') || !$this->has('saison','season_cycle_id')) return [];
        $managed = $this->has('rmd_season_competition_step')
            ? "OR EXISTS(SELECT 1 FROM rmd_season_competition_step C
                WHERE C.stage='core_qualification' AND C.reference_id=Q.season_id)" : '';
        return $this->rows("SELECT Q.competition,Q.team_id,MIN(Q.rank_pos) rank_pos,
            MAX(V.name) AS club,MAX(L.country_code) AS country,MAX(V.status='1' AND COALESCE(V.is_reserve,0)=0
                AND COALESCE(V.nationalteam,'0')='0' AND (COALESCE(L.international_eligible,0)=1 $managed)
                AND COALESCE(L.visibility_mode,'disabled')<>'disabled') eligible
            FROM international_competition_qualification Q JOIN saison S ON S.id=Q.season_id
            LEFT JOIN verein V ON V.id=Q.team_id LEFT JOIN liga L ON L.id=Q.league_id
            WHERE S.season_cycle_id=? AND Q.competition IN ('cl','el','ecl','youth')
            GROUP BY Q.competition,Q.team_id ORDER BY Q.competition,rank_pos,Q.team_id", [$cycle]);
    }

    public function youthRosterCheck(array $clubIds, int $seasonStart): ?array
    {
        if (!$this->has('youthplayer','team_id')) return null;
        if (!$clubIds) return [];
        $hasBirthday = $this->has('youthplayer','geburtstag');
        $birthday = $hasBirthday ? 'geburtstag' : 'NULL AS geburtstag';
        $cutoff = $seasonStart > 0 ? (new DateTimeImmutable())->setTimestamp($seasonStart)->setTime(0, 0) : null;
        $marks = implode(',', array_fill(0, count($clubIds), '?'));
        $counts = array_fill_keys($clubIds, ['players'=>0, 'u19'=>0, 'unknown'=>0, 'over_age'=>0]);
        $players = $this->rows("SELECT team_id,$birthday FROM youthplayer WHERE team_id IN ($marks)", array_values($clubIds));
        foreach ($players as $player) {
            $squad = &$counts[(int)$player['team_id']];
            $squad['players']++;
            $birth = GamePlayerDevelopmentService::birthday((string)$player['geburtstag']);
            if ($cutoff === null || $birth === null || $birth > $cutoff) {
                $squad['unknown']++;
            } elseif ($birth->diff($cutoff)->y <= 19) {
                $squad['u19']++;
            } else {
                $squad['over_age']++;
            }
            unset($squad);
        }
        return $counts;
    }

    public function nextDraws(int $cycle, int $now): array
    {
        if (!$cycle || !$this->has('fmtv_show') || !$this->has('saison','season_cycle_id')) return [];
        return $this->rows("SELECT F.competition,F.round_name,F.scheduled_at FROM fmtv_show F
            JOIN saison S ON S.id=F.season_id WHERE S.season_cycle_id=? AND F.scheduled_at>=?
            AND F.mode='official' AND F.status='scheduled' AND F.format NOT IN ('awards','ceremony')
            ORDER BY F.scheduled_at,F.id LIMIT 5", [$cycle,$now]);
    }

    public function fundBalance(): ?int
    {
        if (!$this->has('federation_fund')) return null;
        $balance = $this->rows('SELECT SUM(balance) AS total FROM federation_fund')[0]['total'] ?? null;
        return $balance === null ? null : (int)$balance;
    }

    public function contracts(): array
    {
        $contracts = [];
        foreach ([
            ['tv_country_contract','National','country_name'],
            ['international_competition_tv_contract','International','competition_name'],
        ] as [$table,$type,$name]) {
            if (!$this->has($table)) continue;
            $contracts = array_merge($contracts,$this->rows("SELECT ? AS type,$name AS competition,tv_partner,annual_value,
                start_season_seq,end_season_seq FROM $table ORDER BY end_season_seq DESC,id DESC", [$type]));
        }
        return $contracts;
    }

    public function payouts(int $cycle, string $search = '', bool $includeEntries = true): ?array
    {
        if (!$this->has('konto','finance_source_system') || !$this->has('konto','finance_season_id')) return null;
        if ($cycle && !$this->has('saison','season_cycle_id')) return null;
        $where = "K.betrag>0 AND (K.finance_source_system='competition' OR K.finance_category='cup_awards')";
        $args = [];
        if ($cycle) {
            $where .= ' AND S.season_cycle_id=?';
            $args[] = $cycle;
        }
        if ($search !== '') {
            $where .= ' AND (LOCATE(?,V.name)>0 OR LOCATE(?,K.verwendung)>0 OR LOCATE(?,K.finance_reference_type)>0)';
            array_push($args,$search,$search,$search);
        }
        $from = "FROM konto K LEFT JOIN verein V ON V.id=K.verein_id LEFT JOIN saison S ON S.id=K.finance_season_id WHERE $where";
        return [
            'total' => $this->rows("SELECT COALESCE(SUM(K.betrag),0) amount, COUNT(*) AS count $from", $args)[0],
            'types' => $this->rows("SELECT K.finance_reference_type AS type,COALESCE(SUM(K.betrag),0) AS amount,COUNT(*) AS count
                $from GROUP BY K.finance_reference_type ORDER BY amount DESC",$args),
            'rows' => $includeEntries ? $this->rows("SELECT K.id,K.datum,K.betrag,K.verwendung,K.absender,K.finance_reference_type,
                K.finance_reference_id,K.finance_source_system,K.finance_season_id,V.name AS club,S.name AS season
                $from ORDER BY K.datum DESC,K.id DESC LIMIT 200", $args) : [],
        ];
    }
}

