<?php

require_once __DIR__.'/RmdAwardResults.class.php';
require_once __DIR__.'/RmdCeremonySelection.class.php';
require_once __DIR__.'/RmdAwardRatings.class.php';

final class RmdAwardCeremony {
    public const DEFAULTS = ['from_cycle'=>0,'jury_size'=>100,'formation'=>'4-3-3','league_gap'=>1,
        'global_gap'=>2,'season_break'=>3,'hour'=>20,'stagger'=>15,'nominee_limit'=>30,'segment_seconds'=>95,
        'intl_show'=>1,'prestige_enabled'=>0,'prestige_days'=>14,'prestige_market_pct'=>3,
        'prestige_demand_pct'=>10,'prestige_reputation_points'=>3,'prestige_fan_interest'=>0,
        'rating_from_cycle'=>0,'rating_awards'=>[],'rating_matrices'=>[],'rating_coefficients'=>[],'rating_jury_minimum'=>10];
    private const CUP_NAMES = ['cl'=>'Champions League','el'=>'Europa League','ecl'=>'Conference League',
        'wm'=>'Weltmeisterschaft','em'=>'Europameisterschaft'];
    private const JURY = ['ballon_dor','yashin','kopa','puskas','cruyff_trainer_v2'];
    private const LEAGUE = ['liga_meister','liga_spieler_der_saison','liga_torschuetzenkoenig','liga_bester_vorlagengeber',
        'liga_bester_torwart','liga_bester_vertreidiger','liga_bester_mittelfeldspieler','liga_bester_stuermer_v2','liga_nachwuchs_v2',
        'liga_beste_offensive','liga_beste_defensive','liga_fairplay','liga_neuzugang','liga_ueberraschung_v2','liga_elf_v2'];
    private const GLOBAL = ['kopa','yashin','puskas','klub_des_jahres','cruyff_trainer_v2','goldener_schuh',
        'gerd_mueller','the_best','globe_soccer','europa_spieler','weltelf_v2','ballon_dor'];

    public static function ready(DbConnection $db): bool {
        return (bool)RmdCommunityAwards::query($db,"SHOW TABLES LIKE 'rmd_award_forecast'");
    }

    public static function config(DbConnection $db): array {
        if (!self::ready($db)) return self::DEFAULTS;
        $row = RmdCommunityAwards::query($db,'SELECT config FROM rmd_ceremony_policy WHERE id=1')[0] ?? null;
        return array_replace(self::DEFAULTS,$row ? self::decode($row['config']) : []);
    }

    public static function enabled(DbConnection $db,int $cycle): bool {
        $from = (int)self::config($db)['from_cycle'];
        return $from > 0 && $cycle >= $from;
    }

    public static function save(DbConnection $db,array $data): void {
        $config = self::config($db);
        foreach (['from_cycle'=>[0,2147483647],'jury_size'=>[1,100],'league_gap'=>[1,14],
            'global_gap'=>[1,14],'season_break'=>[0,21],'hour'=>[0,23],'stagger'=>[0,120],
            'nominee_limit'=>[1,30],'segment_seconds'=>[30,150],'intl_show'=>[0,1]] as $key=>[$min,$max]) {
            $value = filter_var($data[$key] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
            if ($value === false) throw new DomainException('Bitte alle Termine und Grenzen im zulässigen Bereich eingeben.');
            $config[$key] = $value;
        }
        foreach (['prestige_enabled'=>[0,1],'prestige_days'=>[1,30],'prestige_market_pct'=>[0,3],
            'prestige_demand_pct'=>[0,15],'prestige_reputation_points'=>[0,5],'prestige_fan_interest'=>[0,5]] as $key=>[$min,$max]) {
            $value=filter_var($data[$key] ?? $config[$key],FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
            if ($value===false) throw new DomainException('Bitte Prestigegrenzen prüfen.');
            $config[$key]=$value;
        }
        $formation = $data['formation'] ?? '';
        if (!is_string($formation) || !isset(RmdCeremonySelection::FORMATIONS[$formation])) throw new DomainException('Ungültige Formation.');
        $config['formation'] = $formation;
        if ($config['from_cycle'] && !HallOfFameService::isEnabled()) throw new DomainException('Bitte die Hall of Fame aktivieren.');
        if ($config['from_cycle'] && $config['from_cycle'] !== (int)self::config($db)['from_cycle']
            && !RmdCommunityAwards::query($db,"SELECT C.id FROM season_cycle C WHERE C.id=? AND C.status IN ('setup','active')
                AND NOT EXISTS (SELECT 1 FROM saison S JOIN liga L ON L.id=S.liga_id AND L.is_reserve=0
                    WHERE S.season_cycle_id=C.id AND S.beendet='1')",[$config['from_cycle']])) {
            throw new DomainException('Bitte einen Saisonzyklus wählen, in dem noch kein Ligaabschluss durchgeführt wurde.');
        }
        $json = self::encode($config);
        RmdCommunityAwards::query($db,'INSERT INTO rmd_ceremony_policy VALUES (1,?) ON DUPLICATE KEY UPDATE config=?',[$json,$json]);
    }

    public static function encode(array $data): string {
        return json_encode($data,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function decode(string $data): array {
        return json_decode($data,true,512,JSON_THROW_ON_ERROR);
    }

    public static function recordExpectations(DbConnection $db,int $cycle): void {
        if (!self::enabled($db,$cycle)) return;
        RmdCommunityAwards::query($db,"INSERT IGNORE INTO rmd_ceremony_expectation (cycle_id,club_id,league_id,target_rank,recorded_at)
            SELECT C.id,V.id,V.liga_id,V.min_target_rank,? FROM season_cycle C JOIN saison S ON S.season_cycle_id=C.id
            JOIN verein V ON V.liga_id=S.liga_id AND V.is_reserve=0 AND V.nationalteam='0'
            WHERE C.id=? AND C.start_date>? AND V.min_target_rank>0 AND NOT EXISTS
                (SELECT 1 FROM spiel M WHERE M.saison_id=S.id AND M.spieltyp='Ligaspiel' AND M.berechnet='1')",
            [time(),$cycle,time()]);
    }

    public static function stage(DbConnection $db,int $cycle,int $season,int $league,string $scope): void {
        $config = self::config($db);
        if (!(int)$config['from_cycle'] || $cycle < (int)$config['from_cycle']) return;
        $query = static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $lock = 'rmd-ceremony-'.substr(hash('sha256',$query('SELECT DATABASE() AS db')[0]['db']."/$cycle/$scope/$league"),0,40);
        if (!(int)$query('SELECT GET_LOCK(?,5) AS acquired',[$lock])[0]['acquired']) throw new RuntimeException('Award-Berechnung läuft bereits.');
        try {
            if ($query('SELECT id FROM rmd_ceremony WHERE cycle_id=? AND scope=? AND league_id=?',[$cycle,$scope,$league])) return;
            $leagueName = $league ? $query('SELECT name FROM liga WHERE id=?',[$league])[0]['name'] : '';
            $title = $league ? $leagueName.' Awards' : ($scope === 'global' ? 'RMD – The Golden Night' : self::cupName($scope).' Awards');
            if ($scope==='global' || $league) {
                $config['rating_policy']=RmdAwardRatings::forLeague(RmdAwardRatings::policy($db,$cycle,$config,true),$league);
            }
            $awards = self::compute($db,$cycle,$season,$league,$scope,$config);
            if (!$awards) return;
            RmdCommunityAwards::transaction($db,static function()use($db,$query,$cycle,$season,$league,$scope,$title,$config,$awards) {
                $now = RmdTestSeasonCenter::seasonTimestamp($db);
                $planned = $league ? self::eventDate($now,$config['league_gap'],$config['hour']) : 0;
                $query('INSERT INTO rmd_ceremony (cycle_id,season_id,league_id,scope,title,config,prepared_at,scheduled_at)
                    VALUES (?,?,?,?,?,?,?,?)',[$cycle,$season,$league,$scope,$title,self::encode($config),$now,$planned]);
                $id = (int)$db->connection->insert_id;
                $offset = 15;
                $index=0;
                foreach ($awards as $award) {
                    if ($award['mode']==='community' && !empty($award['candidates'])) {
                        RmdRatedLeagueVoting::create($db,$cycle,$league,$award,$config,$now);
                        continue;
                    }
                    $offset += $config['segment_seconds'];
                    $query('INSERT INTO rmd_ceremony_award (ceremony_id,code,label,mode,results,sort_order,reveal_offset)
                        VALUES (?,?,?,?,?,?,?)',[$id,$award['code'],$award['label'],$award['mode'],self::encode($award['result']),$index++,$offset]);
                    if (!empty($award['result']['lineup'])) $offset += 32;
                    if ($award['code']==='ballon_dor') $offset += 25;
                    foreach ($award['ballots'] ?? [] as $ballot) {
                        $query('INSERT INTO rmd_ceremony_ballot VALUES (?,?,?,?,?)',[$id,$award['code'],(int)$ballot['profile']['id'],
                            self::encode($ballot['profile']),self::encode($ballot['choices'])]);
                    }
                }
            });
        } finally {
            $query('SELECT RELEASE_LOCK(?)',[$lock]);
        }
    }

    public static function cupName(string $scope): string {
        $name = self::CUP_NAMES[$scope];
        return in_array($scope,['cl','el','ecl'],true) ? (string)getConfig('intcomp_'.$scope.'_name',$name) : $name;
    }

    public static function eventDate(int $base,int $days,int $hour): int {
        $date = (new DateTimeImmutable('@'.$base))->setTimezone(new DateTimeZone(date_default_timezone_get()));
        return max($base,$date->modify('+'.$days.' days')->setTime($hour,0)->getTimestamp());
    }

    public static function jurors(DbConnection $db,int $limit,bool $persist,string $country=''): array {
        $query = static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        if (!$query("SHOW TABLES LIKE 'media_journalist'") || !$query("SHOW TABLES LIKE 'media_newsroom'")) return [];
        $mapping = RmdHybridAwards::ready($db) ? 'LEFT JOIN rmd_award_media_scope S ON S.newsroom_id=N.id' : '';
        $conflict = $mapping ? 'COALESCE(S.conflict_club,0)' : '0';
        $local = $mapping ? "COALESCE(S.country,'')" : "''";
        $newProfiles=(bool)$query("SHOW COLUMNS FROM media_journalist LIKE 'nationality'");
        if ($newProfiles) $local=$mapping?"COALESCE(NULLIF(J.nationality,''),S.country,'')":"COALESCE(J.nationality,'')";
        $ordering=$newProfiles&&$country===''?"ROW_NUMBER() OVER (PARTITION BY $local ORDER BY J.credibility DESC,J.experience DESC,J.id), J.credibility DESC,J.experience DESC,J.id":"J.credibility DESC,J.experience DESC,J.id";
        $countryClause=$country!=='' ? " AND $local=?" : '';
        $params=$country!=='' ? [$country,$limit] : [$limit];
        $picture=$query("SHOW COLUMNS FROM media_journalist LIKE 'picture'") ? 'J.picture' : "''";
        $reporters = $query("SELECT J.id,$picture AS picture,J.name,J.specialization,N.name AS newsroom,$conflict AS conflict_club,$local AS country,P.weights
            FROM media_journalist J JOIN media_newsroom N ON N.id=J.newsroom_id
            LEFT JOIN rmd_ceremony_juror P ON P.journalist_id=J.id $mapping
            WHERE J.enabled=1 AND N.enabled=1 $countryClause ORDER BY $ordering LIMIT ?",$params);
        foreach ($reporters as &$reporter) {
            $reporter['weights'] = $reporter['weights'] ? self::decode($reporter['weights']) : RmdCeremonySelection::weights($reporter);
            if ($persist) $query('INSERT IGNORE INTO rmd_ceremony_juror VALUES (?,?)',[(int)$reporter['id'],self::encode($reporter['weights'])]);
        }
        return $reporters;
    }

    public static function studioCatalogue(string $scope,?array $policy=null): array {
        $labels = self::newLabels();
        $definitions = HallOfFameService::getAwardDefinitions();
        foreach ($scope==='global' ? self::GLOBAL : self::LEAGUE as $code) {
            $catalogue[$code] = ['label'=>$labels[$code] ?? $definitions[$code]['name'],
                'mode'=>in_array($code,self::JURY,true)?'jury':(str_ends_with($code,'elf_v2')?'eleven':'auto')];
        }
        if ($scope==='league') {
            foreach (RmdCommunityAwards::CATEGORIES as $code=>$label) {
                if (str_ends_with($code,'_season')) $catalogue[$code] = ['label'=>$label,'mode'=>'community'];
            }
        }
        foreach ($policy['awards']??[] as $code=>$rule) {
            if ($rule['scope']!==$scope) continue;
            if (!$rule['enabled']) {
                unset($catalogue[$code]);
            } else {
                $catalogue[$code]=['label'=>$labels[$code]??$definitions[$code]['name']??$code,'mode'=>$rule['mode']];
            }
        }
        return $catalogue;
    }

    public static function studioPreview(DbConnection $db,int $cycle,int $season,int $league,string $scope): array {
        $config=self::config($db);
        $config['rating_policy']=RmdAwardRatings::forLeague(RmdAwardRatings::policy($db,$cycle,$config),$league);
        return self::compute($db,$cycle,$season,$league,$scope,$config,false);
    }

    public static function ratedResult(DbConnection $db,int $cycle,int $season,int $league,array $data,array $rule,array $policy,
        string $formation,array $jurors): array {
        $mode=$rule['mode'];
        $ballots=[];
        $candidates=[];
        if ($mode==='eleven') {
            $result=RmdAwardRatings::eleven($data,$rule,$formation);
        } else {
            $ranked=match ($rule['metric']) {
                'goal'=>RmdCeremonyEvidence::goalCandidates($db,$cycle,$season,$league,$data['scorers'],$rule['competition']==='liga',$rule['weights']),
                'golden_shoe'=>RmdAwardRatings::goldenShoe($db,$season,$policy['coefficients']),
                'breakthrough'=>RmdAwardRatings::breakthrough($db,$cycle,$league,$data,$rule,$policy),
                'promoted'=>RmdCeremonyEvidence::clubCandidates($db,$cycle,$league,true),
                'clubs'=>RmdCeremonyEvidence::clubCandidates($db,$cycle),
                'coaches'=>RmdCeremonyEvidence::ratedCoaches($db,$cycle,$rule['competition']==='liga',$league,$rule['league_pct']),
                default=>RmdAwardRatings::candidates($data,$rule),
            };
            if (in_array($rule['metric'],['clubs','coaches'],true)) {
                foreach ($ranked as &$row) {
                    $row['criteria_weights']=$rule['weights'];
                    $row['score']=RmdAwardCatalogue::weighted($row['criteria'],$rule['weights']);
                }
                unset($row);
                $ranked=array_values(array_filter($ranked,static fn($row)=>$row['score']!==null && $row['games']>=($rule['appearances']??0)));
                usort($ranked,static fn($a,$b)=>($b['score']<=>$a['score']) ?: ($a['id']<=>$b['id']));
            }
            if ($rule['metric']==='goal') {
                $ranked=array_values(array_filter($ranked,static function($goal)use($data,$rule){
                    $profile=$data['scorers'][$goal['player_id']];
                    return in_array(RmdAwardCatalogue::position((string)$profile['position']),$rule['positions'],true)
                        && RmdAwardRatings::allowsAge($rule,$profile,$data['date'])
                        && $profile['minutes']>=RmdAwardRatings::minimum($rule,(int)($data['club_games'][$profile['team_id']]??$data['games']));
                }));
            }
            $candidates=array_slice($ranked,0,$rule['limit']);
            if ($mode==='jury') {
                $result=RmdCeremonySelection::jury($candidates,$jurors,$rule['code']);
                $ballots=$result['ballots'];
                unset($result['ballots']);
            } else {
                $result=['winner'=>$mode==='community'?null:($candidates[0]??null),'ranking'=>$mode==='community'?[]:$candidates];
                if ($rule['code']==='gerd_mueller') {
                    $winners=RmdCeremonyEvidence::goldenScorers($db,$cycle,$rule['competition']==='liga',$ranked);
                    $result['winner']=$winners[0]??null;
                    if (count($winners)>1) $result['shared_winners']=$winners;
                }
            }
            $result['nominees']=array_map(static fn($row)=>array_intersect_key($row,
                array_flip(['player_id','name','club','picture','crest','nation','minutes','goals','assists','grade','goal_evidence',
                    'position','games','clean_sheets','saves','interceptions','tackles','age','team_id','user_id','save_rate',
                    'conceded','pass_rate','conversion','position_minutes','minimum_minutes','improvement','wins'])),$candidates);
            if (!$candidates) $result['empty_reason']='Für diese Auszeichnung fehlen qualifizierte und belegte Saisonleistungen.';
        }
        $result['rule_version']=$policy['version'];
        $result['rule_revision']=$policy['revision'];
        $result['ranking_metric']=$rule['metric'];
        return compact('mode','result','ballots','candidates');
    }

    private static function compute(DbConnection $db,int $cycle,int $season,int $league,string $scope,array $config,bool $persist=true): array {
        $global = $scope === 'global';
        $definitions = HallOfFameService::getAwardDefinitions();
        $codes = $global ? self::GLOBAL : ($league ? self::LEAGUE : HallOfFameService::getAwardCodesForScope('international'));
        if ($league && !RmdCommunityAwards::query($db,"SELECT id FROM spiel WHERE saison_id=? AND liga_id=?
            AND spieltyp='Ligaspiel' AND berechnet='1' AND home_tore IS NOT NULL AND gast_tore IS NOT NULL LIMIT 1",[$season,$league])) return [];
        $rows = ($global || $league) ? HallOfFameService::ceremonyPlayerRows($db,$season,$league) : [];
        $jurors = $global ? self::jurors($db,$config['jury_size'],$persist) : [];
        $policy=$config['rating_policy']??null;
        $rated=$policy ? RmdAwardRatings::season($db,$cycle,$season,$league,$policy) : null;
        $leagueRated=null;
        if ($rated) {
            foreach ($policy['awards'] as $code=>$rule) {
                if ($rule['scope']===($global?'global':'league') && $rule['metric']!=='legacy' && !in_array($code,$codes,true)) $codes[]=$code;
            }
            if ($global) $codes=[...array_diff($codes,['ballon_dor']),'ballon_dor'];
        }
        $awards = [];
        $labels = self::newLabels();
        foreach ($codes as $code) {
            if (!$global && !$league && !str_starts_with($code,'int_'.$scope.'_')) continue;
            $label = $definitions[$code]['name'] ?? '';
            if (isset($labels[$code])) $label = $labels[$code];
            $rule=$policy['awards'][$code]??null;
            if ($rule && !$rule['enabled']) continue;
            if ($rule && $rule['metric']!=='legacy') {
                $data=$rated;
                if ($global && $rule['competition']==='liga' && $rule['metric']!=='golden_shoe') {
                    $data=$leagueRated??=RmdAwardRatings::season($db,$cycle,$season,0,$policy,true);
                }
                $awards[] = compact('code','label')+self::ratedResult($db,$cycle,$season,$league,$data,$rule,$policy,$policy['formation'],$jurors);
                continue;
            }
            $mode = 'auto';
            $ballots = [];
            if (in_array($code,self::JURY,true)) {
                $candidates = $code === 'cruyff_trainer_v2' ? RmdCeremonyEvidence::coaches($db,$cycle)
                    : RmdCeremonyEvidence::playerCandidates($rows,$code,$code==='puskas'?RmdCeremonyEvidence::specialGoals($db,$cycle):[]);
                $candidates = array_slice($candidates,0,$config['nominee_limit']);
                $tally = RmdCeremonySelection::jury($candidates,$jurors,$code);
                $mode = 'jury';
                $ballots = $tally['ballots'];
                unset($tally['ballots']);
                $result = $tally+['nominees'=>array_map(static fn($row)=>array_intersect_key($row,
                    array_flip(['player_id','name','club','picture','crest','nation','minutes','goals','assists','grade'])),$candidates)];
            } elseif (in_array($code,['liga_elf_v2','weltelf_v2'],true)) {
                $mode = 'eleven';
                $result = ['formation'=>$config['formation'],'lineup'=>RmdCeremonySelection::lineup(
                    HallOfFameService::ceremonyPlayerRows($db,$season,$league,true),$config['formation'])];
            } elseif (in_array($code,['liga_bester_stuermer_v2','liga_nachwuchs_v2','liga_fairplay','liga_neuzugang','liga_ueberraschung_v2'],true)) {
                $result = ['winner'=>RmdCeremonyEvidence::leagueExtra($db,$season,$cycle,$league,$code,$rows)];
            } else {
                if (($definitions[$code]['mode'] ?? 'manual') === 'manual') continue;
                $winner = HallOfFameService::ceremonyLegacyWinner($db,$season,$league,$code);
                $result = ['winner'=>$winner ? RmdCeremonyEvidence::legacySnapshot($winner) : null];
            }
            $awards[] = compact('code','label','mode','result','ballots');
        }
        return $awards;
    }

    public static function newLabels(): array {
        return ['cruyff_trainer_v2'=>'Johan-Cruyff-Trophäe für Trainer','liga_elf_v2'=>'Elf der Saison','weltelf_v2'=>'Weltelf der Saison',
            'liga_ueberraschung_v2'=>'Überraschungsteam der Saison','liga_fairplay'=>'Fair-Play-Award',
            'liga_neuzugang'=>'Bester Neuzugang','liga_nachwuchs_v2'=>'Bester Nachwuchsspieler',
            'liga_bester_stuermer_v2'=>'Bester Stürmer']+RmdAwardCatalogue::EXTRA;
    }
}

require_once __DIR__.'/RmdCeremonyEvidence.class.php';
require_once __DIR__.'/RmdRatedLeagueVoting.class.php';
