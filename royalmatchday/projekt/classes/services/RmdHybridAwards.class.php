<?php

require_once __DIR__.'/RmdCommunityAwards.class.php';

final class RmdHybridAwards {
    public const DEFAULTS = [
        'enabled'=>1, 'auto_create'=>1, 'auto_missing'=>1, 'auto_deadline'=>1, 'auto_results'=>1, 'auto_fmtv'=>1,
        'small_from'=>1, 'medium_from'=>3, 'community_from'=>6, 'small_weight'=>30, 'medium_weight'=>60,
        'min_votes'=>3, 'min_turnout'=>50, 'jury_size'=>8, 'regional'=>1, 'missing_jury'=>'manager',
        'publish_manager_ballots'=>0,'transfer_conflict'=>'both', 'review_hours'=>24, 'vote_hours'=>72, 'reminder_hours'=>24,
    ];

    public static function ready(DbConnection $db): bool {
        return (bool)RmdCommunityAwards::query($db,"SHOW TABLES LIKE 'rmd_award_schedule'");
    }

    public static function settings(DbConnection $db): array {
        $row = RmdCommunityAwards::query($db,'SELECT config_json FROM rmd_award_policy WHERE id=1')[0] ?? null;
        return array_replace(self::DEFAULTS,$row ? json_decode($row['config_json'],true,512,JSON_THROW_ON_ERROR) : []);
    }

    public static function save(DbConnection $db,array $input): void {
        $config = self::settings($db);
        foreach (['enabled','auto_create','auto_missing','auto_deadline','auto_results','auto_fmtv'] as $key) {
            $config[$key] = isset($input[$key]) ? 1 : 0;
        }
        foreach ([
            'review_hours'=>[1,336], 'vote_hours'=>[1,336], 'reminder_hours'=>[0,336],
        ] as $key=>[$min,$max]) {
            $value = filter_var($input[$key] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
            if ($value === false) throw new DomainException('Ungültiger Wert für '.$key.'.');
            $config[$key] = $value;
        }
        if ($config['reminder_hours'] > $config['vote_hours']) {
            throw new DomainException('Die Erinnerung muss in den Abstimmungszeitraum fallen.');
        }
        if (!in_array($input['transfer_conflict']??null,['both','buyer','none'],true)) throw new DomainException('Ungültige Transferregel.');
        $config['transfer_conflict']=$input['transfer_conflict'];
        RmdCommunityAwards::query($db,'INSERT INTO rmd_award_policy VALUES (1,?) ON DUPLICATE KEY UPDATE config_json=?',
            [self::encode($config),self::encode($config)]);
    }

    public static function weight(array $rules,int $number,bool $community=true): int {
        if ($community && $number >= $rules['community_from']) return 100;
        if ($number >= $rules['medium_from']) return $rules['medium_weight'];
        return $number >= $rules['small_from'] ? $rules['small_weight'] : 0;
    }

    private static function encode(array $data): string {
        return json_encode($data,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public static function snapshot(DbConnection $db,int $id): ?array {
        if (!self::ready($db)) return null;
        $row = RmdCommunityAwards::query($db,'SELECT * FROM rmd_award_hybrid WHERE ballot_id=?',[$id])[0] ?? null;
        if (!$row) return null;
        $row['rules'] = json_decode($row['rules_json'],true,512,JSON_THROW_ON_ERROR);
        $row['final'] = $row['final_json'] ? json_decode($row['final_json'],true,512,JSON_THROW_ON_ERROR) : null;
        return $row;
    }

    public static function conflict(array $ballot,array $candidate,int $userId,?array $hybrid): bool {
        return self::conflictReason($ballot,$candidate,$userId,$hybrid) !== '';
    }

    public static function conflictReason(array $ballot,array $candidate,int $userId,?array $hybrid): string {
        if ($userId < 1) return '';
        $owner = $userId === (int)$candidate['owner_id'];
        $other = $userId === (int)$candidate['other_owner_id'];
        $category = $ballot['category'];
        if (str_starts_with($category,'transfer_')) {
            $rule = $hybrid['rules']['transfer_conflict'] ?? 'both';
            if ($other && $rule !== 'none') return 'Eigener Transfer als Käufer';
            if ($owner && $rule === 'both') return 'Eigener Transfer als Verkäufer';
            return '';
        }
        $affiliation=$hybrid['rules']['conflict_users'][$candidate['id']??0]??[];
        if (!$owner && !$other && !in_array($userId,$affiliation,true)) return '';
        if (str_starts_with($category,'coach_')) return 'Eigene Trainernominierung';
        if (isset(RmdRatedLeagueVoting::CATEGORIES[$category])) return 'Eigener Spieler zum Nominierungsstichtag';
        return 'Eigener betreuter Verein';
    }

    public static function listsUser(DbConnection $db,array $hybrid,int $user): bool {
        return (bool)RmdCommunityAwards::query($db,'SELECT user_id FROM rmd_award_elector WHERE ballot_id=? AND user_id=?',
            [(int)$hybrid['ballot_id'],$user]);
    }

    // The release path holds the ballot lock while fixing rules, eligibility and sporting evidence.
    public static function freeze(DbConnection $db,array $ballot,array $rules,int $from,int $until): void {
        $id = (int)$ballot['id'];
        $query = static fn($sql,$args=[]) => RmdCommunityAwards::query($db,$sql,$args);
        $candidates = $query('SELECT C.*,N.club_id,N.league_id FROM rmd_award_candidate C
            LEFT JOIN rmd_award_nominee_club N ON N.candidate_id=C.id WHERE C.ballot_id=? ORDER BY C.id',[$id]);
        [$where,$args] = RmdCommunityAwards::voterScope($ballot);
        $ban = RmdCommunityAwards::managerBanClause($db);
        if ($ban !== '') $args[] = time();
        $users = $query("SELECT DISTINCT U.id FROM verein V JOIN user U ON U.id=V.user_id JOIN liga L ON L.id=V.liga_id
            WHERE $where $ban ORDER BY U.id",$args);
        $eligible = [];
        foreach ($users as $user) {
            foreach ($candidates as $candidate) {
                if (!self::conflict($ballot,$candidate,(int)$user['id'],['rules'=>$rules])) {
                    $eligible[] = (int)$user['id'];
                    break;
                }
            }
        }
        $facts = RmdAwardSportEvidence::collect($db,$ballot,$candidates,$from,$until);
        $rules['community_only'] = in_array($ballot['category'],['coach_month','coach_season','transfer_month','transfer_season'],true);
        $jury = $rules['community_only'] ? [] : self::jury($db,$ballot,$rules,$facts);
        $rules['period_start'] = $from;
        $rules['period_end'] = $until;
        $rules['jury_count'] = count($jury);
        $rules['facts'] = $facts;
        $weight = $rules['community_only'] ? 100 : self::weight($rules,count($eligible));
        $query('INSERT INTO rmd_award_hybrid (ballot_id,electorate,manager_weight,rules_json) VALUES (?,?,?,?)',
            [$id,count($eligible),$weight,self::encode($rules)]);
        foreach ($eligible as $user) $query('INSERT INTO rmd_award_elector VALUES (?,?)',[$id,$user]);
        foreach ($jury as $voter) {
            $query('INSERT INTO rmd_award_jury VALUES (?,?,?,?)',[$id,(int)$voter['id'],$voter['candidate'],self::encode($voter)]);
        }
        if (RmdAwardDelivery::ready($db)) {
            $query("INSERT INTO rmd_award_delivery_rule (ballot_id,notice_mode,reminder_hours)
                VALUES (?,'both',?) ON DUPLICATE KEY UPDATE reminder_hours=rmd_award_delivery_rule.reminder_hours",[$id,$rules['reminder_hours']]);
        }
    }

    private static function jury(DbConnection $db,array $ballot,array $rules,array $facts): array {
        if (!$facts) return [];
        $query = static fn($sql,$args=[]) => RmdCommunityAwards::query($db,$sql,$args);
        if (!$query("SHOW TABLES LIKE 'media_journalist'") || !$query("SHOW TABLES LIKE 'media_newsroom'")) return [];
        $country = $ballot['country'];
        if ($country === '' && $ballot['league_id']) {
            $country = $query('SELECT land FROM liga WHERE id=?',[(int)$ballot['league_id']])[0]['land'] ?? '';
        }
        $region = $query('SELECT region FROM rmd_award_country_region WHERE country=?',[$country])[0]['region'] ?? '';
        $reporters = $query("SELECT J.id,J.name,J.specialization,J.experience,J.credibility,N.id AS newsroom_id,
            N.name AS newsroom,COALESCE(S.conflict_club,0) AS conflict_club,
            CASE WHEN ?<>'' AND S.country=? THEN 1 WHEN ?=1 AND ?<>'' AND S.region=? THEN 2 ELSE 3 END AS priority
            FROM media_journalist J JOIN media_newsroom N ON N.id=J.newsroom_id
            LEFT JOIN rmd_award_media_scope S ON S.newsroom_id=N.id
            WHERE J.enabled=1 AND N.enabled=1 ORDER BY priority,J.credibility DESC,J.experience DESC,J.id",
            [$country,$country,$rules['regional'],$region,$region]);
        $selected = [];
        foreach ($reporters as $reporter) {
            $choices = array_filter($facts, static function ($fact) use ($reporter) {
                return $fact['measured'] && ((int)$reporter['conflict_club'] === 0
                    || !in_array((int)$reporter['conflict_club'],$fact['clubs'],true));
            });
            if (!$choices) continue;
            $focus = RmdAwardSportEvidence::focus($reporter['specialization'],$ballot['category']);
            uasort($choices,static fn($a,$b) => [$b[$focus],$b['sport'],-$b['id']] <=> [$a[$focus],$a['sport'],-$a['id']]);
            $reporter['focus'] = $focus;
            $reporter['candidate'] = (int)array_key_first($choices);
            $selected[] = $reporter;
            if (count($selected) >= $rules['jury_size']) break;
        }
        return $selected;
    }

    public static function tally(DbConnection $db,array $award,array $hybrid): array {
        $id = (int)$award['id'];
        if (!empty($hybrid['rules']['ranked'])) return RmdRatedLeagueVoting::tally($db,$id,$hybrid['rules']);
        $query = static fn($sql,$args=[]) => RmdCommunityAwards::query($db,$sql,$args);
        $managers = $query('SELECT V.candidate_id,COUNT(*) AS n FROM rmd_award_vote V JOIN rmd_award_elector E
            ON E.ballot_id=V.ballot_id AND E.user_id=V.user_id WHERE V.ballot_id=? GROUP BY V.candidate_id',[$id]);
        $jury = $query('SELECT candidate_id,COUNT(*) AS n FROM rmd_award_jury WHERE ballot_id=? GROUP BY candidate_id',[$id]);
        return self::calculate($hybrid,array_column($managers,'n','candidate_id'),array_column($jury,'n','candidate_id'));
    }

    public static function calculate(array $hybrid,array $managers,array $jury): array {
        $rules = $hybrid['rules'];
        $managerCount = array_sum($managers);
        $juryCount = array_sum($jury);
        $weight = (int)$hybrid['manager_weight'];
        $community = !empty($rules['community_only']);
        $method = $community ? 'community' : 'weighted';
        if ($community) {
            $jury=[];
            $juryCount=0;
            $weight=100;
        } elseif ($managerCount === 0) $weight = 0;
        if (!$community && $weight === 100 && ($managerCount < $rules['min_votes']
            || 100*$managerCount < $rules['min_turnout']*(int)$hybrid['electorate'])) {
            $weight = self::weight($rules,$managerCount,false);
        }
        if (!$community && $weight < 100 && !$juryCount) {
            $method = match (true) {
                $rules['missing_jury'] === 'manager' && $managerCount > 0 => 'managers_without_jury',
                $rules['missing_jury'] === 'sport' => 'sport',
                default => 'undecidable',
            };
            $weight = $method === 'managers_without_jury' ? 100 : 0;
        }
        $judgeWeight = in_array($method,['sport','undecidable'],true) ? 0 : 100-$weight;
        $scores = [];
        foreach ($rules['facts'] as $candidate=>$fact) {
            $m = (int)($managers[$candidate] ?? 0);
            $j = (int)($jury[$candidate] ?? 0);
            $scores[] = ['id'=>(int)$candidate,'manager_votes'=>$m,'jury_votes'=>$judgeWeight ? $j : 0,
                'manager_share'=>100*$m/max(1,$managerCount),'jury_share'=>$judgeWeight ? 100*$j/max(1,$juryCount) : 0,
                'manager_points'=>$weight*$m/max(1,$managerCount),'jury_points'=>$judgeWeight*$j/max(1,$juryCount),
                'total'=>$weight*$m/max(1,$managerCount)+$judgeWeight*$j/max(1,$juryCount),
                'numerator'=>$weight*$m*max(1,$juryCount)+$judgeWeight*$j*max(1,$managerCount),
                'measured'=>$fact['measured'],'sport'=>$fact['sport']];
        }
        usort($scores,static fn($a,$b) => [$b['numerator'],$b['measured'],$b['sport'],-$b['id']]
            <=> [$a['numerator'],$a['measured'],$a['sport'],-$a['id']]);
        $first = $scores[0] ?? null;
        $winner = $first && ($first['numerator'] > 0 || ($method === 'sport' && $first['measured'])) ? $first['id'] : null;
        if (!$winner) $method = 'undecidable';
        return ['method'=>$method,'winner'=>$winner,'manager_votes'=>$managerCount,'jury_votes'=>$judgeWeight ? $juryCount : 0,
            'manager_weight'=>$weight,'jury_weight'=>$judgeWeight,'scores'=>$scores];
    }

    public static function archive(DbConnection $db,int $id,array $result): void {
        RmdCommunityAwards::query($db,'UPDATE rmd_award_hybrid SET final_json=? WHERE ballot_id=?',[self::encode($result),$id]);
    }
}

require_once __DIR__.'/RmdAwardSportEvidence.class.php';
require_once __DIR__.'/RmdAwardDelivery.class.php';
