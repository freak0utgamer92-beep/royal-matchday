<?php

final class CompetitionStrengthService {
    public const RATING_SEASON = 2026;
    public const RATING_DATA_DATE = '2026-12-11';
    public const RATING_MODEL = '3.3-international';
    private const LQI = [
        'GB-ENG'=>[100,85,68,54,43], 'ES'=>[96,75,57,44,33], 'DE'=>[94,72,56,43,32],
        'IT'=>[94,74,56,42,31], 'FR'=>[88,69,52,40,30], 'PT'=>[84,64,48,36,27],
        'NL'=>[83,63,47,35,26], 'BE'=>[82,62,46,35,26], 'TR'=>[79,60,44,33,25],
        'AT'=>[70,51,37,28,21], 'CH'=>[70,52,38,29,22], 'GB-SCT'=>[69,49,35,26,20],
    ];
    private const TARGETS = [[78,84],[58,69],[44,54],[32,39],[23,31]];
    private const KNOWN_RANGES = [
        'GB-ENG'=>[1=>[74,88],2=>[58,72]], 'ES'=>[1=>[70,84],2=>[52,66]],
        'DE'=>[1=>[68,82],2=>[53,66],3=>[42,54],4=>[32,45]],
        'IT'=>[1=>[69,83],2=>[52,66]], 'FR'=>[1=>[65,79],2=>[49,63]],
        'NL'=>[1=>[59,75]], 'BE'=>[1=>[57,73]], 'PT'=>[1=>[59,75]], 'TR'=>[1=>[55,72]],
        'AT'=>[1=>[49,64]], 'CH'=>[1=>[49,64]], 'GB-SCT'=>[1=>[48,64]],
    ];

    public static function initialLqi(): array {
        return self::LQI;
    }

    public static function ratingDefaults(string $country,int $tier,bool $synthetic=false): ?array {
        $country=self::country($country);
        $index=self::LQI[$country][$tier-1]??null;
        if ($index===null) return null;
        $bounds=self::KNOWN_RANGES[$country][$tier]??self::TARGETS[$tier-1];
        if ($tier===1 && !isset(self::KNOWN_RANGES[$country][1])) {
            $bounds=array_map(static fn($v)=>round($v-0.7*(100-$index),1),$bounds);
        }
        if ($synthetic && $tier>1 && !isset(self::KNOWN_RANGES[$country][$tier])) {
            // Adjust generic division bands to the country-specific level used by RMD.
            $gap=max(0,self::LQI['GB-ENG'][$tier-1]-$index);
            $bounds=array_map(static fn($v)=>round(max(1,$v-0.65*$gap),1),$bounds);
        }
        return ['lqi'=>$index,'rating_low'=>$bounds[0],'rating_high'=>$bounds[1]];
    }

    public static function ratingReferencesReady(DbConnection $db): bool {
        return DatabaseMigrationService::isMigrationApplied($db,'202612110002');
    }

    public static function realCompetitions(DbConnection $db): array {
        return RmdSpotlightService::query($db,'SELECT C.*,
            (SELECT COUNT(*) FROM rmd_real_club_competition B
              WHERE B.reference_season=C.reference_season AND B.competition_key=C.competition_key) AS memberships
            FROM rmd_real_competition C WHERE C.reference_season=? AND C.active=1
            AND C.version=(SELECT MAX(R.version) FROM rmd_real_competition R WHERE R.reference_season=C.reference_season
                AND R.competition_key=C.competition_key) ORDER BY C.country,C.tier,C.name',[self::RATING_SEASON]);
    }

    public static function realCompetitionForClub(DbConnection $db,int $club): ?array {
        return self::clubReferenceStatus($db,$club)['reference'];
    }

    public static function conflictTrackingReady(DbConnection $db): bool {
        static $applied;
        $applied??=new WeakMap();
        if (isset($applied[$db->connection])) return true;
        if (!DatabaseMigrationService::isMigrationApplied($db,'202612110008')) return false;
        $applied[$db->connection]=true;
        return true;
    }

    public static function clubReferenceStatus(DbConnection $db,int $club): array {
        $row=RmdSpotlightService::query($db,'SELECT transfermarkt_verein_id FROM verein WHERE id=?',[$club])[0]??[];
        $tm=self::externalClubId($row['transfermarkt_verein_id']??'');
        return self::externalReferenceStatus($db,$tm)+['tm_id'=>$tm];
    }

    private static function externalClubId(mixed $value): int {
        return preg_match('/^[1-9][0-9]{0,9}$/D',(string)$value) && (int)$value<=4294967295?(int)$value:0;
    }

    private static function externalReferenceStatus(DbConnection $db,int $tm): array {
        if (!$tm) return ['status'=>'missing','reference'=>null,'reason'=>'Eindeutige Transfermarkt-Vereins-ID fehlt'];
        $conflict=self::conflictTrackingReady($db)?RmdSpotlightService::query($db,'SELECT competition_key,source_url
            FROM rmd_real_club_competition_conflict WHERE transfermarkt_club_id=? AND reference_season=?',
            [$tm,self::RATING_SEASON])[0]??null:null;
        $reference=RmdSpotlightService::query($db,'SELECT C.*,B.source_url membership_source,B.source_date membership_date,
            B.competition_key membership_key
            FROM rmd_real_club_competition B LEFT JOIN rmd_real_competition C ON C.reference_season=B.reference_season
            AND C.competition_key=B.competition_key WHERE B.transfermarkt_club_id=? AND B.reference_season=?
            AND B.squad=\'first\' ORDER BY C.version DESC LIMIT 1',[$tm,self::RATING_SEASON])[0]??null;
        if ($conflict) return ['status'=>'conflict','reference'=>null,'reason'=>'Widersprüchliche Ligabelege',
            'current'=>$reference,'proposed'=>$conflict];
        if (!$reference) return ['status'=>'missing','reference'=>null,'reason'=>'Saisonbeleg 2026/27 fehlt'];
        if (empty($reference['active'])) return ['status'=>'pending_lqi','reference'=>null,
            'reason'=>'Liga '.$reference['membership_key'].' belegt · aktiver LQI fehlt','current'=>$reference];
        return ['status'=>'matched','reference'=>$reference,'reason'=>null];
    }

    public static function realCompetitionForPlayer(DbConnection $db,array $player,?array $clubReference): ?array {
        $state=json_decode((string)($player[GamePlayerDevelopmentService::STATE]??''),true);
        $origin=$state['initial_rating_origin']??[];
        $tmClub=($origin['season']??null)===self::RATING_SEASON
            && (int)($origin['tm_id']??0)===(int)($player['transfermarkt_player_id']??0)
            ?(int)($origin['tm_club_id']??0):0;
        if ($tmClub) {
            return self::externalReferenceStatus($db,$tmClub)['reference'];
        }
        if (!empty($player['id']) && ImportGovernanceService::tableExists($db,'transfer')) {
            $initial=RmdSpotlightService::query($db,'SELECT seller_club_id FROM transfer
                WHERE spieler_id=? AND seller_club_id IS NOT NULL AND seller_club_id<>buyer_club_id
                ORDER BY datum,id LIMIT 1',[(int)$player['id']])[0]??null;
            if ($initial) return self::realCompetitionForClub($db,(int)$initial['seller_club_id']);
        }
        return $clubReference;
    }

    public static function reviseRealLqi(DbConnection $db,string $key,int $version,float $index): void {
        if (!is_finite($index) || $index<1 || $index>100 || ($key==='GB1' && $index!==100.0)) {
            throw new DomainException('Der LQI muss zwischen 1 und 100 liegen. Die Premier League bleibt bei 100.');
        }
        try {
            TrainingCenterService::atomic($db,static function()use($db,$key,$version,$index) {
                $values=[self::RATING_SEASON,$key];
                $current=RmdSpotlightService::query($db,"SELECT * FROM rmd_real_competition
                    WHERE reference_season=? AND competition_key=? ORDER BY version DESC LIMIT 1 FOR UPDATE",$values)[0]??null;
                if (!$current || !(int)$current['active'] || (int)$current['version']!==$version || $version>=65535) {
                    throw new DomainException('Die Wettbewerbsreferenz wurde geändert. Bitte neu laden.');
                }
                if ((float)$current['lqi']===$index) return;
                RmdSpotlightService::query($db,"INSERT INTO rmd_real_competition(reference_season,competition_key,version,country,name,tier,
                    lqi,rating_low,rating_high,rating_model,source_url,source_date,active)
                    SELECT reference_season,competition_key,version+1,country,name,tier,?,rating_low,rating_high,
                    rating_model,source_url,source_date,active FROM rmd_real_competition
                    WHERE reference_season=? AND competition_key=? AND version=?",[$index,...$values,$version]);
            });
        } catch (mysqli_sql_exception $error) {
            if ($error->getCode()===1062) throw new DomainException('Die Wettbewerbsreferenz wurde gleichzeitig geändert. Bitte neu laden.');
            throw $error;
        }
    }

    public static function registerRealCompetition(DbConnection $db,string $key,string $country,int $tier,string $name,
        float $lqi,float $low,float $high,string $source): void {
        self::validateEvidenceUrl($source);
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,23}$/D',$key) || !preg_match('/^[A-Z]{2}(?:-[A-Z]{2,3})?$/D',$country)
            || $tier<1 || $tier>255 || $name==='' || mb_strlen($name)>120
            || !is_finite($lqi) || $lqi<1 || $lqi>100 || !is_finite($low) || !is_finite($high) || $low<1 || $high>100 || $low>$high) {
            throw new DomainException('Bitte Wettbewerbsschlüssel, Land, Ligastufe, LQI und Bewertungsbereich prüfen.');
        }
        try {
            RmdSpotlightService::query($db,'INSERT INTO rmd_real_competition(reference_season,competition_key,version,country,name,tier,
                lqi,rating_low,rating_high,rating_model,source_url,source_date) VALUES (?,?,1,?,?,?,?,?,?,?,?,?)',
                [self::RATING_SEASON,$key,$country,$name,$tier,$lqi,$low,$high,self::RATING_MODEL,$source,gmdate('Y-m-d')]);
        } catch (mysqli_sql_exception $error) {
            if ($error->getCode()===1062) throw new DomainException('Der Wettbewerbsschlüssel existiert bereits für diese Saison.');
            throw $error;
        }
    }

    public static function recordClubEvidence(DbConnection $db,int $club,string $key,string $source,int $admin,bool $resolve=false): bool {
        self::validateEvidenceUrl($source);
        if (!self::conflictTrackingReady($db)) throw new DomainException('Bitte die Datenbankmigration für reale Ligabelege anwenden.');
        return TrainingCenterService::atomic($db,static function()use($db,$club,$key,$source,$admin,$resolve) {
            $team=RmdSpotlightService::query($db,"SELECT transfermarkt_verein_id FROM verein WHERE id=? AND COALESCE(parent_club_id,0)=0
                AND COALESCE(is_reserve,0)=0 AND COALESCE(nationalteam,0)=0 FOR UPDATE",[$club])[0]??null;
            $tm=self::externalClubId($team['transfermarkt_verein_id']??'');
            if (!$tm) throw new DomainException('Dem Profiverein fehlt eine eindeutige Transfermarkt-Vereins-ID.');
            $definition=RmdSpotlightService::query($db,'SELECT active FROM rmd_real_competition WHERE reference_season=? AND competition_key=?
                ORDER BY version DESC LIMIT 1',[self::RATING_SEASON,$key])[0]??null;
            if (empty($definition['active'])) throw new DomainException('Bitte einen aktiven realen Wettbewerb der Saison 2026/27 auswählen.');
            $current=RmdSpotlightService::query($db,"SELECT competition_key FROM rmd_real_club_competition
                WHERE transfermarkt_club_id=? AND reference_season=? AND squad='first' FOR UPDATE",[$tm,self::RATING_SEASON])[0]??null;
            $pending=RmdSpotlightService::query($db,'SELECT competition_key FROM rmd_real_club_competition_conflict
                WHERE transfermarkt_club_id=? AND reference_season=? FOR UPDATE',[$tm,self::RATING_SEASON])[0]??null;
            if ($pending && (!$resolve || !in_array($key,[$pending['competition_key'],$current['competition_key']??null],true))) {
                throw new DomainException('Bitte den gespeicherten Widerspruch prüfen und eine der beiden Referenzen ausdrücklich bestätigen.');
            }
            if (!$pending && $resolve) throw new DomainException('Für diesen Verein liegt kein offener Widerspruch vor.');
            if (!$pending && $current && $current['competition_key']!==$key) {
                RmdSpotlightService::query($db,'INSERT INTO rmd_real_club_competition_conflict
                    (transfermarkt_club_id,reference_season,competition_key,source_url,reported_by,recorded_at) VALUES (?,?,?,?,?,?)',
                    [$tm,self::RATING_SEASON,$key,$source,$admin,time()]);
                return false;
            }
            RmdSpotlightService::query($db,"INSERT INTO rmd_real_club_competition
                (transfermarkt_club_id,reference_season,squad,competition_key,source_url,source_date) VALUES (?,?,'first',?,?,?)
                ON DUPLICATE KEY UPDATE competition_key=VALUES(competition_key),source_url=VALUES(source_url),source_date=VALUES(source_date)",
                [$tm,self::RATING_SEASON,$key,$source,gmdate('Y-m-d')]);
            if ($pending) RmdSpotlightService::query($db,'DELETE FROM rmd_real_club_competition_conflict
                WHERE transfermarkt_club_id=? AND reference_season=?',[$tm,self::RATING_SEASON]);
            return true;
        });
    }

    private static function validateEvidenceUrl(string $source): void {
        if (strlen($source)>255 || !filter_var($source,FILTER_VALIDATE_URL) || parse_url($source,PHP_URL_SCHEME)!=='https'
            || parse_url($source,PHP_URL_USER)!==null) {
            throw new DomainException('Bitte eine gültige HTTPS-Adresse als Saisonbeleg angeben.');
        }
    }

    public static function professionalSquad(DbConnection $db,int $club): array {
        $loans=(new CompetitionCenterData($db))->has('player_loan_contract')
            ? "AND NOT EXISTS (SELECT 1 FROM player_loan_contract C WHERE C.player_id=P.id AND C.lender_team_id=P.verein_id
                AND C.borrower_team_id<>P.verein_id AND C.status='active')" : '';
        return RmdSpotlightService::query($db,"SELECT P.* FROM spieler P WHERE P.verein_id=? AND P.status='1' $loans
            ORDER BY P.nachname,P.vorname,P.id",[$club]);
    }

    public static function rateClub(DbConnection $db,int $club,bool $withPlayers=true): array {
        $team=RmdSpotlightService::query($db,"SELECT V.id,V.name,L.name rmd_league FROM verein V LEFT JOIN liga L ON L.id=V.liga_id
            WHERE V.id=? AND COALESCE(V.is_reserve,0)=0 AND COALESCE(V.parent_club_id,0)=0
            AND COALESCE(V.nationalteam,0)=0",[$club])[0]??null;
        if (!$team) throw new DomainException('Bitte einen Profiverein auswählen.');
        $referenceStatus=self::clubReferenceStatus($db,$club);
        $reference=$referenceStatus['reference'];
        $calibration=$reference && (int)$reference['active'] ? self::ratingSample($db,$reference['competition_key']) : [];
        if (!$withPlayers) return ['club'=>$team,'reference'=>$reference,'sample'=>$calibration,'reference_status'=>$referenceStatus];
        $canCalculate=PlayerRatingService::decimalStorageReady($db) && PlayerDataEngineService::ready($db);
        $players=self::professionalSquad($db,$club);
        $rows=$before=$after=[];
        foreach ($players as $player) {
            $playerReference=self::realCompetitionForPlayer($db,$player,$reference);
            $sample=$playerReference && (int)$playerReference['active']
                ? (($playerReference['competition_key']===($reference['competition_key']??null))?$calibration:
                    self::ratingSample($db,$playerReference['competition_key'])) : [];
            $input=PlayerInitialRatingService::storedInputs($db,$player,$playerReference);
            $result=PlayerInitialRatingService::evaluate($input,$playerReference,$sample);
            $position=($player['position_main']??'')?:PlayerAttributeDefinitionService::defaultMainPositionFromGroup($player['position']??'');
            $old=(float)$player['w_staerke'];
            [$planned,$review]=$canCalculate
                ?PlayerDataEngineService::ratingItem($db,$player,$reference??[],$calibration):[null,null];
            $next=$planned?array_replace($player,$planned['after']):$player;
            $rows[]=['id'=>(int)$player['id'],'name'=>ExternalPlayerIdentityService::displayName($player['kunstname']??null,$player['vorname'],$player['nachname']),
                'full_name'=>$player['identity_full_name']??null,
                'position'=>$position,'old'=>$old,'actual'=>$planned['rating']['basis']??null,
                'delta'=>$planned?PlayerRatingService::precise($planned['rating']['basis']-$old):null,'fm_id'=>$input['fm_id'],
                'old_potential'=>(float)($player['potenzial']??0),'new_potential'=>(float)($next['potenzial']??0),
                'review'=>$review,
                'attribute_score'=>PlayerRatingService::score($player,$position)]+$result;
            $details=['id'=>(int)$player['id'],'position_main'=>$position,
                'position_second'=>$player['position_second']??'','position_third'=>$player['position_third']??''];
            $before[]=$details+['rating'=>$old]+$player;
            $after[]=$details+['rating'=>(float)$next['w_staerke']]+$next;
        }
        return ['club'=>$team,'reference'=>$reference,'sample'=>$calibration,'players'=>$rows,'reference_status'=>$referenceStatus,
            'before'=>self::ratingSquadSummary($before),'after'=>self::ratingSquadSummary($after)];
    }

    public static function ratingSquadSummary(array $players): array {
        $known=array_filter(array_map(static fn($row)=>(float)($row['potenzial']??0),$players),
            static fn($potential)=>$potential>0);
        return PlayerInitialRatingService::teamStrength($players)+[
            'players'=>count($players),'potential_known'=>count($known),
            'potential_mean'=>$known?PlayerRatingService::precise(array_sum($known)/count($known)):null];
    }

    public static function ratingExtremes(array $changes): array {
        $changes=array_values(array_filter($changes,static fn($row)=>!empty($row['delta'])));
        usort($changes,static fn($a,$b)=>($a['delta']<=>$b['delta'])?:strcmp($a['name'],$b['name']));
        return ['down'=>array_slice(array_filter($changes,static fn($row)=>$row['delta']<0),0,3),
            'up'=>array_slice(array_filter(array_reverse($changes),static fn($row)=>$row['delta']>0),0,3)];
    }

    public static function ratingSample(DbConnection $db,string $competition): array {
        $state=GamePlayerDevelopmentService::STATE;
        $rosterOrigin=static fn(string $field):string=>"JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(P.$state), P.$state, '{}'), '$.initial_rating_origin.$field'))";
        $origin="CASE WHEN {$rosterOrigin('season')}=".self::RATING_SEASON."
            AND {$rosterOrigin('tm_id')}=P.transfermarkt_player_id THEN {$rosterOrigin('tm_club_id')} END";
        $transferOrigin=ImportGovernanceService::tableExists($db,'transfer')
            ? '(SELECT T.seller_club_id FROM transfer T WHERE T.spieler_id=P.id AND T.seller_club_id IS NOT NULL
                AND T.seller_club_id<>T.buyer_club_id ORDER BY T.datum,T.id LIMIT 1),' : '';
        $withoutConflicts=self::conflictTrackingReady($db)?'AND NOT EXISTS (SELECT 1 FROM rmd_real_club_competition_conflict X
            WHERE X.transfermarkt_club_id=B.transfermarkt_club_id AND X.reference_season=B.reference_season)':'';
        $points=RmdSpotlightService::query($db,"SELECT P.*, B.transfermarkt_club_id AS real_club, I.fm_id AS bound_fm_id, S.source_json AS fm_snapshot,
            (SELECT COUNT(*) FROM spieler D WHERE D.fminside_player_id=P.fminside_player_id) AS legacy_count,
            (SELECT F.tm_id FROM rmd_fm_identity F WHERE F.fm_id=P.fminside_player_id) AS legacy_binding
            FROM spieler P
            JOIN verein CurrentClub ON CurrentClub.id=P.verein_id AND COALESCE(CurrentClub.is_reserve,0)=0
                AND COALESCE(CurrentClub.parent_club_id,0)=0
            LEFT JOIN verein V ON V.id=COALESCE({$transferOrigin}P.verein_id) AND V.is_reserve=0
            JOIN rmd_real_club_competition B ON B.transfermarkt_club_id=COALESCE($origin,V.transfermarkt_verein_id)
            LEFT JOIN rmd_fm_identity I ON I.tm_id=P.transfermarkt_player_id
            LEFT JOIN rmd_fm_snapshot S ON S.id=(SELECT MAX(X.id) FROM rmd_fm_snapshot X WHERE X.fm_id=I.fm_id)
            WHERE B.reference_season=? AND B.competition_key=? AND B.squad='first' AND P.status='1'
            AND P.transfermarkt_player_id>0 AND (I.fm_id IS NOT NULL OR P.fminside_player_id<>'') $withoutConflicts
            AND NOT EXISTS (SELECT 1 FROM spieler D WHERE D.transfermarkt_player_id=P.transfermarkt_player_id AND D.id<>P.id)",
            [self::RATING_SEASON,$competition]);
        $values=[];
        $clubs=[];
        foreach ($points as $row) {
            $tm=(int)$row['transfermarkt_player_id'];
            if (in_array($row['team_type']??'first',['reserve','u23','youth'],true)) continue;
            $source=json_decode((string)($row['fm_snapshot']??''),true);
            if (!$source && (!$row['bound_fm_id'] || $row['bound_fm_id']===(string)$row['fminside_player_id'])) {
                $source=PlayerInitialRatingService::legacyFmSource($row,(int)$row['legacy_count']===1
                    && (empty($row['legacy_binding']) || (int)$row['legacy_binding']===$tm));
            }
            if (!$source || in_array($source['source_squad']??'',['reserve','youth','loan','other'],true)) continue;
            $birth=FMInsideSourceParser::birthday((string)($row['geburtstag']??''));
            $sourceBirth=FMInsideSourceParser::birthday((string)($source['birthday']??''));
            if ($birth && $sourceBirth && $birth!==$sourceBirth) continue;
            $raw=$source['strength']??null;
            if (is_numeric($raw) && $raw>=1 && $raw<=100) {
                $values[]=(float)$raw;
                $club=(int)$row['real_club'];
                $clubs[$club]=($clubs[$club]??0)+1;
            }
        }
        sort($values,SORT_NUMERIC);
        $count=count($values);
        return ['fm_count'=>$count,'fm_median'=>$count?($values[intdiv($count-1,2)]+$values[intdiv($count,2)])/2:null,
            'clubs'=>count($clubs),'representative'=>count($clubs)>=4 && max($clubs)<=.4*$count];
    }

    public const AGE_LIMITS=[85,92,97,99,94,85,78,70,60];
    private const DEFAULTS=[
        'de'=>[[83,76,10],[65,63,10],[53,53,10],[40,40,12],[28,28,10],[20,20,8],[15,15,8],[10,10,6],[7,7,5],[5,5,4],[3,3,3]],
        'gb-eng'=>[[88,80,10]],'nl'=>[[72,66,11]],'at'=>[[64,58,11]],'gi'=>[[27,25,11]],
    ];
    private const NAMED=[
        'bundesliga'=>['de',1],'2. bundesliga'=>['de',2],'3. liga'=>['de',3],
        'regionalliga'=>['de',4],'oberliga'=>['de',5],'verbandsliga'=>['de',6],
        'landesliga'=>['de',7],'bezirksliga'=>['de',8],'kreisliga a'=>['de',9],
        'kreisliga b'=>['de',10],'kreisliga c'=>['de',11],'premier league'=>['gb-eng',1],
        'eredivisie'=>['nl',1],'national league'=>['gi',1],
    ];

    private const YOUTH_RANGES=[
        'U19-BL'=>[23,35], 'U19-2BL'=>[19,30], 'U19-RL'=>[15,25], 'U19-OL'=>[11,21],
        'U19-PL'=>[25,37], 'U19-CH'=>[20,31], 'U19-DH'=>[23,35], 'U19-LN'=>[17,28],
        'PRIM1'=>[23,35], 'PRIM2'=>[18,29], 'U19-L1'=>[22,34], 'U19-L2'=>[17,28],
        'U19-ERE'=>[20,33], 'U19-BE'=>[19,32], 'U19-LP'=>[20,33], 'U19-SL'=>[17,30],
        'U19-AT'=>[15,28], 'U19-CH1'=>[15,28], 'U19-SPL'=>[15,28],
    ];

    private static function country(string $country): string {
        return strtoupper(LeagueReputationService::countryCode($country)??$country);
    }

    public static function youthReference(string $name,string $country,?array $senior=null): array {
        $code=self::country($country);
        $label=mb_strtolower(trim($name));
        $matches=[];
        foreach (RmdYouthCompetitionPlan::profiles() as $league) {
            if ($code!=='' && self::country($league['land'])!==$code) continue;
            if (in_array($label,array_map('mb_strtolower',[$league['name'],$league['code'],$league['alias']]),true)) $matches[]=$league;
        }
        $match=count($matches)===1?$matches[0]:null;
        $range=$match?(self::YOUTH_RANGES[$match['code']]??null):null;
        if (!$range && $code==='DE' && preg_match('/(?:u19|a-junioren|a-jugend).*regionalliga|regionalliga.*(?:u19|a-junioren|a-jugend)/u',$label)) $range=self::YOUTH_RANGES['U19-RL'];
        if (!$range && $code==='DE' && preg_match('/(?:u19|a-junioren|a-jugend).*oberliga|oberliga.*(?:u19|a-junioren|a-jugend)/u',$label)) $range=self::YOUTH_RANGES['U19-OL'];
        $seniorMean=isset($senior['rating_low'],$senior['rating_high'])?((float)$senior['rating_low']+(float)$senior['rating_high'])/2:null;
        $mean=$range?array_sum($range)/2:($seniorMean!==null?max(16,min(26,19+($seniorMean-40)*.15)):20.0);
        $spread=$range?($range[1]-$range[0])/2:6.0;
        return array_replace(self::starter(),['mean_value'=>$mean,'spread'=>$spread,'bounded_import'=>true,'youth_reference'=>true,
            'reference_code'=>$match['code']??null,'reference_known'=>$range!==null,'confidence'=>0,'source'=>$range?'Vorläufiges Nachwuchsprofil · '.($match['name']??$name):
            ($seniorMean!==null?'Konservative Nachwuchsschätzung · Profireferenz als Ersatzindikator':'Konservative Nachwuchsschätzung · Jugendwettbewerb ungeklärt')]);
    }

    public static function ready(DbConnection $db): bool {
        return (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_competition_strength'");
    }

    public static function season(DbConnection $db): int {
        return (int)(RmdSpotlightService::query($db,"SELECT COALESCE(MAX(CASE WHEN beendet='0' THEN id END),MAX(id),0) AS id FROM saison")[0]['id']??0);
    }

    public static function positions(): array {
        return array_values(array_unique(array_merge(...array_column(TacticsV2Catalog::get()['roles'],'positions'))));
    }

    public static function starter(string $name='',string $country='',int $tier=0): array {
        $known=self::knownImportCompetition($name,$country);
        if (!$known && $tier>0 && $country!=='') $known=self::ratingDefaults(self::country($country),$tier,true);
        $name=mb_strtolower(trim($name));
        $country=mb_strtolower(LeagueReputationService::countryCode($country)??$country);
        $mapped=['l1'=>['de',1],'l2'=>['de',2],'l3'=>['de',3],'gb1'=>['gb-eng',1],'nl1'=>['nl',1],'a1'=>['at',1],'gi1'=>['gi',1]][$name]??null;
        if (!$mapped) {
            foreach (self::NAMED as $match=>$record) {
                if ($name===$match || (in_array($record[1],[4,5,6,7,8],true) && str_starts_with($name,$match.' '))) {
                    $mapped=$record;
                    break;
                }
            }
        }
        if ($country==='gibraltar') $country='gi';
        if ($country==='' && $mapped) [$country,$tier]=$mapped;
        elseif ($mapped && $mapped[0]===$country) $tier=$mapped[1];
        [$index,$mean,$spread]=self::DEFAULTS[$country][$tier-1]??[null,45,17];
        if ($known) {
            $index=$known['lqi'];
            $mean=($known['rating_low']+$known['rating_high'])/2;
            $spread=($known['rating_high']-$known['rating_low'])/2;
        }
        return ['index_value'=>$index,'mean_value'=>$mean,'spread'=>$spread,'club_bias'=>0,'youth_bias'=>0,'tail_pct'=>10,
            'academy_chance'=>4,'age_limits'=>self::AGE_LIMITS,'source'=>$index===null?'Unkalibrierter Schätzwert':'Vorläufiges RMD-Balancing',
            'confidence'=>0,'revision'=>0];
    }

    public static function knownImportCompetition(string $name,string $country): ?array {
        $label=mb_strtolower(trim($name));
        $code=self::country($country);
        $configCode=$code==='GB-ENG'?'EN':$code;
        $tier=null;
        foreach (CompetitionCoreConfiguration::NATIONS[$configCode][5]??[] as $index=>$aliases) {
            if (in_array($label,array_map('mb_strtolower',$aliases),true)) $tier=$index+1;
        }
        $additional=[
            'GB-ENG'=>['gb1'=>1,'gb2'=>2,'gb3'=>3,'league one'=>3,'gb4'=>4,'league two'=>4,'cnat'=>5,'national league'=>5],
            'DE'=>['l1'=>1,'l2'=>2,'l3'=>3,'rlw3'=>4,'rln3'=>4,'rln4'=>4,'rlsw'=>4,'rlb3'=>4,'olni'=>5,'olw3'=>5,'obln'=>5],
            'ES'=>['es1'=>1,'es2'=>2,'laliga2'=>2], 'IT'=>['it1'=>1,'it2'=>2], 'FR'=>['fr1'=>1,'fr2'=>2,'fr3'=>3,'ligue 3'=>3],
            'PT'=>['po1'=>1,'po2'=>2], 'NL'=>['nl1'=>1,'nl2'=>2], 'TR'=>['tr1'=>1,'tr2'=>2],
            'AT'=>['a1'=>1,'a2'=>2], 'CH'=>['c1'=>1,'c2'=>2],
            'GB-SCT'=>['sc1'=>1,'sc2'=>2,'sc3'=>3,'sc4'=>4,'scottish championship'=>2,'scottish league one'=>3,'scottish league two'=>4],
        ];
        $tier??=$additional[$code][$label]??null;
        if ($code==='DE' && str_starts_with($label,'regionalliga')) $tier=4;
        if ($code==='DE' && str_starts_with($label,'oberliga')) $tier=5;
        if (!$tier || !$code) return null;
        $defaults=self::ratingDefaults($code,(int)$tier);
        return $defaults?['active'=>true,'name'=>$name]+$defaults:null;
    }

    public static function importReference(string $name,string $country,string $scope,?array $real=null): array {
        $profile=self::starter($name,$country);
        if ($scope==='youth') {
            return self::youthReference($name,$country,$real);
        } elseif ($scope==='first' && isset($real['rating_low'],$real['rating_high']) && !empty($real['active'])) {
            $profile['mean_value']=((float)$real['rating_low']+(float)$real['rating_high'])/2;
            $profile['source']=$real['name']??$name;
        } elseif ($scope==='first' && $profile['index_value']===null) {
            $profile['mean_value']=40;
            $profile['source']='RMD-Profireferenz';
        }
        $profile['bounded_import']=true;
        return $profile;
    }

    public static function estimate(array $row,int $age,array $profile): float {
        $id=(string)($row['transfermarkt_player_id']??$row['tm_player_id']??$row['id']??$row['full_name']
            ??trim(($row['firstname']??'').' '.($row['lastname']??'')));
        $seed=hash('sha256','strength:'.$id.':'.($row['geburtstag']??$row['birthday']??''));
        $unit=static fn(int $part):float=>hexdec(substr($seed,$part*4,4))/65535;
        $spread=(float)$profile['spread'];
        $z=($unit(0)+$unit(1)+$unit(2)-1.5)*1.8;
        $tail=$unit(3)*100 < (int)$profile['tail_pct'];
        if ($tail) $z+=($unit(4)<0.52?-1:1)*(1.2+$unit(5)*1.6);
        $role=match($row['generation_role_status']??'') {'starter'=>3,'backup'=>-3,default=>0};
        $youth=($row['generation_team']??'')==='youth';
        if ($youth && empty($profile['youth_reference'])) $profile=self::youthReference('','');
        $ageEffect=$age>0?max(-8,min(0,($age-21)*0.75))-max(0,$age-33)*0.45:0;
        $academy=$youth && !empty($row['academy_generated']) && $unit(6)*100<(float)$profile['academy_chance'];
        $ageEffect+=$youth?(float)$profile['youth_bias']:0;
        $peer=$row['generation_squad_reference']??null;
        $reference=$profile['mean_value'];
        if (!empty($profile['bounded_import'])) {
            $variation=$z*($youth?$profile['spread']:5.0);
            $ageEffect=$age>0?($youth?(match($age){14=>-8,15=>-6,16=>-4,17=>-2,18=>0,19=>1,default=>max(-10,min(2,($age-18)*2))}):-max(0,23-$age)*1.35-max(0,$age-33)*0.45):0;
            $peerEffect=$youth && is_numeric($peer)?max(-5,min(5,((float)$peer-$reference)*0.4)):0;
            $position=PlayerRatingService::group($row['position_main']??'ZM');
            if ($position==='T' && !$youth && $age>=27 && $age<=35) $ageEffect+=1.0;
            $estimate=$reference+$variation+$ageEffect+$peerEffect;
            return PlayerRatingService::precise(max(1,min(100,$estimate)));
        }
        if (is_numeric($peer)) $reference+=max(-5,min(5,((float)$peer-$reference)*0.25));
        return max(1,min(100,(int)round($reference+$z*$spread+$profile['club_bias']+$role+$ageEffect
            +($academy?10+$unit(7)*16:0))));
    }

    public static function latest(DbConnection $db,int $league,int $season): ?array {
        if ($league<1 || !self::ready($db)) return null;
        $row=RmdSpotlightService::query($db,'SELECT * FROM rmd_competition_strength WHERE league_id=? AND season_id<=?
            ORDER BY season_id DESC,id DESC LIMIT 1',[$league,$season])[0]??null;
        return $row?json_decode($row['profile'],true,16,JSON_THROW_ON_ERROR)+['revision'=>(int)$row['id'],'saved_season'=>(int)$row['season_id']]:null;
    }

    public static function forTeam(DbConnection $db,int $league,int $team,string $scope,string $name='',string $country='',int $tier=0): array {
        if ($scope==='youth') {
            $stored=$team && self::ready($db)?RmdSpotlightService::query($db,'SELECT label,country FROM rmd_competition_strength_reference WHERE team_id=? AND squad=\'youth\' ORDER BY season_id DESC LIMIT 1',[$team])[0]??null:null;
            if ($stored) {
                $profile=self::youthReference($stored['label'],$stored['country']);
                if ($profile['reference_known']) return $profile;
            }
            if ($name!=='') {
                $profile=self::youthReference($name,$country);
                if ($profile['reference_known']) return $profile;
            }
            if ($team && RmdYouthCompetitionPlan::ready($db)) {
                $assigned=RmdSpotlightService::query($db,'SELECT Y.name,Y.land FROM youth_league_membership M JOIN youth_league Y ON Y.id=M.youth_league_id WHERE M.verein_id=? ORDER BY M.saison_id DESC LIMIT 1',[$team])[0]??null;
                if ($assigned) return self::youthReference($assigned['name'],$assigned['land']);
            }
            $senior=$team && self::ratingReferencesReady($db)?self::realCompetitionForClub($db,$team):null;
            return self::youthReference($stored['label']??$name,$stored['country']??$country,$senior);
        }
        if (self::ready($db)) {
            $season=self::season($db);
            $reference=$team?RmdSpotlightService::query($db,'SELECT * FROM rmd_competition_strength_reference
                WHERE team_id=? AND squad=? AND season_id<=? ORDER BY season_id DESC LIMIT 1',[$team,$scope,$season])[0]??null:null;
            if ($reference) {
                if (!empty($reference['league_id'])) return self::latest($db,(int)$reference['league_id'],$season)
                    ??self::starter($reference['label'],$reference['country'],(int)(RmdSpotlightService::query($db,
                        'SELECT * FROM liga WHERE id=?',[(int)$reference['league_id']])[0]['league_level']??0));
                $name=$reference['label'];
                $country=$reference['country'];
            }
            if ($name!=='') {
                $starter=self::starter($name,$country);
                $liga=RmdSpotlightService::query($db,'SELECT id FROM liga WHERE LOWER(name)=LOWER(?) AND (?=\'\' OR LOWER(land)=LOWER(?)) LIMIT 2',[$name,$country,$country]);
                if (count($liga)===1) return self::latest($db,(int)$liga[0]['id'],$season)??$starter;
                return $starter;
            }
            $saved=$scope==='first' && $team<1?self::latest($db,$league,$season):null;
            if ($saved) return $saved;
        }
        if ($league && $name==='' && $team<1 && $scope==='first') {
            $destination=RmdSpotlightService::query($db,'SELECT * FROM liga WHERE id=?',[$league])[0]??null;
            if ($destination) return self::starter($destination['name'],$destination['land'],(int)($destination['league_level']??0));
        }
        return self::starter($name,$country,$tier);
    }

    public static function rememberReference(DbConnection $db,int $team,string $scope,int $league,string $label,string $country): void {
        if ($team<1 || !in_array($scope,['first','reserve','youth'],true) || !self::ready($db)) return;
        $label=mb_substr(trim($label),0,100);
        if ($label==='' && !$league) return;
        if ($scope==='youth' && !$league) {
            $existing=RmdSpotlightService::query($db,'SELECT label,country FROM rmd_competition_strength_reference WHERE team_id=? AND squad=? ORDER BY season_id DESC LIMIT 1',[$team,$scope])[0]??null;
            $known=self::youthReference($label,$country)['reference_known'];
            if ($existing && !$known && self::youthReference($existing['label'],$existing['country'])['reference_known']) return;
            RmdSpotlightService::query($db,'INSERT INTO rmd_competition_strength_reference(team_id,squad,season_id,league_id,label,country)
                VALUES(?,?,?,0,?,?) ON DUPLICATE KEY UPDATE league_id=0,label=VALUES(label),country=VALUES(country)',
                [$team,$scope,self::season($db),$label,$country]);
            return;
        }
        RmdSpotlightService::query($db,'INSERT INTO rmd_competition_strength_reference(team_id,squad,season_id,league_id,label,country)
            VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE label=IF(?<>0 OR league_id=0,?,label),
                country=IF(?<>0 OR league_id=0,?,country),league_id=IF(?<>0,?,league_id)',
            [$team,$scope,self::season($db),$league,$label,$country,$league,$label,$league,$country,$league,$league]);
    }

    public static function statistics(DbConnection $db,int $league,string $scope='first'): array {
        $youth=$scope==='youth';$table=$youth?'youthplayer':'spieler';$club=$youth?'team_id':'verein_id';$strength=$youth?'strength':'w_staerke';
        $source=(bool)RmdSpotlightService::query($db,"SHOW COLUMNS FROM $table LIKE 'fminside_rating'");
        $identity=(bool)RmdSpotlightService::query($db,"SHOW COLUMNS FROM $table LIKE 'fminside_player_id'");
        $state=(bool)RmdSpotlightService::query($db,"SHOW COLUMNS FROM $table LIKE 'development_phase1'");
        $stored=$source && $identity?"IF(NULLIF(P.fminside_player_id,'') IS NOT NULL,P.fminside_rating,NULL)":'NULL';
        $fallback=$state?"IF(JSON_VALID(P.development_phase1),IF(JSON_EXTRACT(P.development_phase1,'$.fm_reference.id') IS NOT NULL,
            CAST(JSON_UNQUOTE(JSON_EXTRACT(P.development_phase1,'$.fm_reference.strength')) AS DECIMAL(6,2)),NULL),NULL)":'NULL';
        $fm="COALESCE($stored,$fallback)";
        $reserve='(COALESCE(V.is_reserve,0)=1 OR COALESCE(V.parent_club_id,0)>0)';
        $scopeCheck=$scope==='first'?"AND NOT $reserve":($youth?'':"AND $reserve");
        $competition='V.liga_id';
        $join='';
        $args=[$league];
        if ($scope==='reserve' && self::ready($db)) {
            $join=" LEFT JOIN rmd_competition_strength_reference R ON R.team_id=V.id AND R.squad=?
                AND R.season_id=(SELECT MAX(S.season_id) FROM rmd_competition_strength_reference S WHERE S.team_id=V.id AND S.squad=R.squad AND S.season_id<=?)";
            $competition='R.league_id';
            $args=[$scope,self::season($db),$league];
        }
        $counts=RmdSpotlightService::query($db,"SELECT P.$strength AS current_strength,$fm AS original,COUNT(*) AS n
            FROM $table P JOIN verein V ON V.id=P.$club $join WHERE $competition=? $scopeCheck ".($youth?'':"AND P.status='1'").
            " GROUP BY P.$strength,original",$args);
        $bins=$originals=[];
        foreach ($counts as $row) {
            $n=(int)$row['n'];$current=(string)round((float)$row['current_strength'],1);$original=(string)round((float)$row['original'],1);
            if ($current>=1 && $current<=100) $bins[$current]=($bins[$current]??0)+$n;
            if ($original>=1 && $original<=100) $originals[$original]=($originals[$original]??0)+$n;
        }
        return ['current'=>self::distribution($bins),'fm'=>self::distribution($originals)];
    }

    public static function distribution(array $bins): array {
        ksort($bins,SORT_NUMERIC);$n=array_sum($bins);
        if (!$n) return ['n'=>0,'mean'=>null,'median'=>null,'spread'=>null,'low'=>null,'high'=>null,'min'=>null,'p25'=>null,'p75'=>null,'max'=>null,'outliers'=>0];
        $sum=0;$squares=0;
        foreach ($bins as $value=>$count) {$sum+=$value*$count;$squares+=$value*$value*$count;}
        $mean=$sum/$n;$spread=sqrt(max(0,$squares/$n-$mean*$mean));
        $quantile=static function(float $q)use($bins,$n):float {
            $target=max(1,(int)ceil($n*$q));
            foreach ($bins as $value=>$count) if (($target-=$count)<=0) return (float)$value;
            return (float)array_key_last($bins);
        };
        $outliers=0;
        foreach ($bins as $value=>$count) if (abs($value-$mean)>2.5*max(1,$spread)) $outliers+=$count;
        return ['n'=>$n,'mean'=>round($mean,2),'median'=>($quantile(.5)+$quantile((floor($n/2)+1)/$n))/2,
            'spread'=>round($spread,2),'low'=>$quantile(.1),'high'=>$quantile(.9),'min'=>$quantile(0),'p25'=>$quantile(.25),'p75'=>$quantile(.75),'max'=>$quantile(1),'outliers'=>$outliers];
    }

    public static function input(array $post): array {
        $limits=['index_value'=>[1,100],'mean_value'=>[1,100],'spread'=>[1,35],'club_bias'=>[-20,20],
            'youth_bias'=>[-25,15],'tail_pct'=>[0,35],'academy_chance'=>[0,30],'confidence'=>[0,100]];
        $profile=[];
        foreach ($limits as $key=>[$min,$max]) {
            $value=filter_var($post[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
            if ($value===false) throw new DomainException('Bitte alle Profilwerte innerhalb ihrer angegebenen Spanne eingeben.');
            $profile[$key]=$value;
        }
        $profile['age_limits']=array_map('intval',(array)($post['age_limits']??[]));
        if (count($profile['age_limits'])!==9 || min($profile['age_limits'])<30 || max($profile['age_limits'])>100) {
            throw new DomainException('Neun Tempospitzen zwischen 30 und 100 sind erforderlich.');
        }
        $profile['age_limits']=array_values($profile['age_limits']);
        $profile['age_deltas']=[];
        foreach (['engine','air','control','mental','keeper'] as $family) {
            $values=(array)($post['age_deltas'][$family]??array_fill(0,3,0));
            if (count($values)!==3) throw new DomainException('Bitte alle Altersphasen angeben.');
            foreach ($values as $delta) {
                $value=filter_var($delta,FILTER_VALIDATE_INT,['options'=>['min_range'=>-12,'max_range'=>12]]);
                if ($value===false) throw new DomainException('Altersprofile erlauben Anpassungen von −12 bis +12.');
                $profile['age_deltas'][$family][]=$value;
            }
        }
        $profile['position_bias']=[];
        foreach (self::positions() as $position) {
            $value=filter_var($post['position_bias'][$position]??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>-6,'max_range'=>6]]);
            if ($value===false) throw new DomainException('Positionsprofile erlauben Spezialisierungen von −6 bis +6.');
            $profile['position_bias'][$position]=$value;
        }
        $profile['source']=mb_substr(trim((string)($post['source']??'')),0,160);
        if ($profile['source']==='') throw new DomainException('Bitte die Datenbasis eintragen.');
        return $profile;
    }

    public static function save(DbConnection $db,int $league,int $season,int $admin,array $profile,int $expected): void {
        TrainingCenterService::atomic($db,static function()use($db,$league,$season,$admin,$profile,$expected) {
            $row=RmdSpotlightService::query($db,'SELECT * FROM liga WHERE id=? FOR UPDATE',[$league])[0]??null;
            if (!$row || $season!==self::season($db) || (int)(self::latest($db,$league,$season)['revision']??0)!==$expected) {
                throw new DomainException('Wettbewerbsprofil oder Saison wurde geändert. Bitte erneut prüfen.');
            }
            RmdSpotlightService::query($db,'INSERT INTO rmd_competition_strength(league_id,season_id,country,tier,profile,observed,admin_id,created_at)
                VALUES(?,?,?,?,?,?,?,?)',[$league,$season,(string)$row['land'],(int)($row['league_level']??0),
                json_encode($profile,JSON_THROW_ON_ERROR),json_encode(self::statistics($db,$league),JSON_THROW_ON_ERROR),$admin,time()]);
        });
    }
}
