<?php
/** Current club and competition assignments shared by the existing entity lists. */
final class AdminEntitySmartFilters {
    public static function build(DbConnection $db,string $entity,array $request,array &$session): array {
        if (!in_array($entity,['player','youthplayer','club'],true)) return [];
        $youth=$entity==='youthplayer';
        $players=$entity!=='club';
        $query=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
        $leagueRows=$query('SELECT id,name,land FROM liga ORDER BY land,name,id');
        $seniorNations=[];
        foreach ($leagueRows as &$row) {
            $row['land']=self::nation((string)$row['land']);
            $seniorNations[(int)$row['id']]=$row['land'];
        }
        unset($row);
        $membership='';
        $pending='';
        if ($youth) {
            $leagueRows=$query('SELECT id,name,land FROM youth_league ORDER BY land,level,name,id');
            foreach ($leagueRows as &$row) $row['land']=self::nation((string)$row['land']);
            unset($row);
            if (RmdYouthCompetitionPlan::integrityReady($db)) {
                $membership="LEFT JOIN youth_league_membership YM ON YM.verein_id=V.id AND YM.season_cycle_id=(
                    SELECT MAX(C.id) FROM season_cycle C JOIN saison S ON S.season_cycle_id=C.id
                    WHERE S.liga_id=V.liga_id AND C.status IN ('setup','active','running'))
                    LEFT JOIN rmd_youth_assignment_pending YP ON YP.verein_id=V.id";
                $pending="COALESCE(YM.youth_league_id,CASE WHEN NOT EXISTS (
                    SELECT 1 FROM saison S JOIN season_cycle C ON C.id=S.season_cycle_id
                    WHERE S.liga_id=V.liga_id AND C.status IN ('setup','active','running'))
                    THEN YP.youth_league_id END,0)";
            }
        }
        $nationOptions=[];
        $leagueOptions=[];
        $clubOptions=[];
        foreach ($leagueRows as $row) {
            $land=$row['land'];
            if ($land!=='') $nationOptions[$land]=$land;
            $leagueOptions[(int)$row['id']]=[$row['name'],$land];
        }
        $competition=$youth?($pending?:'0'):'COALESCE(V.liga_id,0)';
        $clubs=$query("SELECT V.id,V.name,V.liga_id,V.parent_club_id,V.is_reserve,V.team_type,$competition competition_id
            FROM verein V $membership ORDER BY V.name,V.id");
        $clubMap=array_column($clubs,null,'id');
        foreach ($clubs as $club) {
            if ($youth && ((int)$club['is_reserve'] || ($club['team_type']??'first')!=='first')) continue;
            $id=(int)$club['id'];
            $league=(int)$club['competition_id'];
            $parent=$clubMap[(int)$club['parent_club_id']]??[];
            $land=$leagueOptions[$league][1]??$seniorNations[(int)$club['liga_id']]??$seniorNations[(int)($parent['liga_id']??0)]??'';
            if ($land!=='') $nationOptions[$land]=$land;
            $clubOptions[$id]=[$club['name'].($youth?' U19':''),$land,$league];
        }
        ksort($nationOptions,SORT_NATURAL|SORT_FLAG_CASE);
        $key='rmd_smart_filters_'.$entity;
        $values=($request['filterreset']??'')==='1'?[]:($session[$key]??[]);
        $options=[
            'sf_nation'=>['Nation des Vereins',array_map(static fn($v)=>[$v],$nationOptions)],
            'sf_league'=>[$youth?'Jugendliga':'Liga',['none'=>['Ohne Ligazugehörigkeit',''],...array_combine(
                array_map(static fn($id)=>'l'.$id,array_keys($leagueOptions)),array_values($leagueOptions))]],
            'sf_club'=>['Verein',array_combine(array_map(static fn($id)=>'c'.$id,array_keys($clubOptions)),array_values($clubOptions))],
        ];
        if ($players) {
            $options['sf_position']=['Position',array_combine(['T','LV','IV','RV','LM','DM','ZM','OM','RM','LS','MS','RS'],
                array_map(static fn($v)=>[$v],['Torwart','Linksverteidigung','Innenverteidigung','Rechtsverteidigung','Linkes Mittelfeld','Defensives Mittelfeld','Zentrales Mittelfeld','Offensives Mittelfeld','Rechtes Mittelfeld','Linksaußen','Mittelsturm','Rechtsaußen']))];
            if (AdminCenterWorkspace::query($db,"SHOW COLUMNS FROM ".($youth?'youthplayer':'spieler')." LIKE 'geburtstag'")) {
                $options['sf_birth']=['Geburtsdatum',['present'=>['Vorhanden'],'missing'=>['Fehlend']]];
            }
        }
        if ($players) {
            $table=$youth?'youthplayer':'spieler';
            $nationalityColumn='nation';
            $nationalities=$query("SELECT DISTINCT $nationalityColumn nation FROM $table WHERE $nationalityColumn IS NOT NULL AND $nationalityColumn<>'' ORDER BY $nationalityColumn");
            $options['sf_nationality']=['Nationalität des Spielers',array_column(array_map(
                static fn($row)=>['nation'=>$row['nation'],'option'=>[$row['nation']]],$nationalities),'option','nation')];
        }
        if ($players && ExternalPlayerIdentityService::ready($db)) {
            $options['sf_source']=['Datenquelle',['tm'=>['Transfermarkt'],'unmapped'=>['Ohne Transfermarkt-Zuordnung']]];
        }
        if ($players && $query("SHOW COLUMNS FROM ".($youth?'youthplayer':'spieler')." LIKE 'development_phase1'")) {
            $options['sf_import_value']=['Ursprünglicher Marktwert',['transfermarkt'=>['Veröffentlicht'],'unpublished'=>['Nicht veröffentlicht']]];
            $options['sf_import_rating']=['Ausgangsbewertung',['fm'=>['FMInside bestätigt'],'fallback'=>['Automatischer Fallback']]];
        }
        if ($youth && $query("SHOW TABLES LIKE 'youth_international_roster'")) {
            $options['sf_uefa']=['UEFA Youth League',['yes'=>['Aktuell registriert'],'no'=>['Aktuell ohne Registrierung']]];
        }
        if ($entity==='player') {
            $options['sf_team']=['Mannschaft',['senior'=>['Profis'],'reserve'=>['Reserve'],'unattached'=>['Vereinslos']]];
            $options['sf_contract']=['Vertragsstatus',['contract'=>['Mit Vertrag'],'free'=>['Vertragslos']]];
            $options['sf_loan']=['Leihe',['yes'=>['Auf Leihbasis'],'no'=>['Ohne Leihe']]];
            $options['sf_injury']=['Verletzung',['yes'=>['Verletzt'],'no'=>['Unverletzt']]];
            $options['sf_suspend']=['Sperre',['yes'=>['Gesperrt'],'no'=>['Ungesperrt']]];
        }
        if ($entity==='club') {
            $options['sf_youth_squad']=['Jugendkader',['present'=>['Vorhanden'],'missing'=>['Fehlend']]];
            $options['sf_reserve_squad']=['Reservemannschaft',['present'=>['Vorhanden'],'missing'=>['Fehlend']]];
            if ($query("SHOW COLUMNS FROM liga LIKE 'visibility_mode'")) {
                $options['sf_visibility']=['Liga-Modus',['active'=>['Aktiv'],'background'=>['Hintergrundbetrieb']]];
            }
        }
        foreach ($options as $name=>[$label,$choices]) {
            if (array_key_exists($name,$request)) $values[$name]=is_string($request[$name])?$request[$name]:'';
            if (!isset($choices[$values[$name]??''])) unset($values[$name]);
        }
        $nation=$values['sf_nation']??'';
        $league=$values['sf_league']??'';
        if ($nation && $league && $league!=='none' && $options['sf_league'][1][$league][1]!==$nation) {
            unset($values['sf_league']);
            $league='';
        }
        $club=$values['sf_club']??'';
        if ($club) {
            $selected=$options['sf_club'][1][$club];
            if (($nation && $selected[1]!==$nation) || ($league && $league!==($selected[2]?'l'.$selected[2]:'none'))) {
                unset($values['sf_club']);
                $club='';
            }
        }
        $columns=$players?array_column($query('SHOW COLUMNS FROM '.($youth?'youthplayer':'spieler')),'Field'):[];
        $ranges=$players?['age'=>[$youth?'age':'alter','Alter',0,120],
            'strength'=>[$youth?'strength':'w_staerke','Stärke',0,100],
            'potential'=>['potenzial','Potenzial',0,100],'value'=>['marktwert','Marktwert',0,10000000000],
            'contract_games'=>['vertrag_spiele','Vertragsrestlaufzeit (Spiele)',0,10000]]
            :['budget'=>['finanz_budget','Budget',-10000000000,10000000000]];
        $numbers=[];
        $numberWhere=[];
        $numberArgs=[];
        foreach ($ranges as $name=>[$column,$label,$minimum,$maximum]) {
            if ($players && !in_array($column,$columns,true)) continue;
            $expression=($players?'PlayerTab.':'ClubTab.').$column;
            foreach (['min'=>'>=','max'=>'<='] as $side=>$operator) {
                $field='sf_'.$name.'_'.$side;
                if (array_key_exists($field,$request)) $values[$field]=is_scalar($request[$field])?trim((string)$request[$field]):'';
                if (!is_numeric($values[$field]??null) || (float)$values[$field]<$minimum || (float)$values[$field]>$maximum) {
                    unset($values[$field]);
                }
                $numbers[$field]=[$label.($side==='min'?' von':' bis'),$minimum,$maximum];
                if (isset($values[$field])) {
                    $numberWhere[]=$expression.$operator.'%f';
                    $numberArgs[]=(float)$values[$field];
                }
            }
        }
        if (array_key_exists('sf_name',$request)) $values['sf_name']=is_string($request['sf_name'])?mb_substr(trim($request['sf_name']),0,120):'';
        if (($values['sf_name']??'')==='') unset($values['sf_name']);
        $session[$key]=$values;
        $where=[];
        $args=[];
        if ($nation || $league || $club) {
            $matches=[];
            foreach ($clubOptions as $id=>$row) {
                if ($nation && $row[1]!==$nation) continue;
                if ($league && $league!==($row[2]?'l'.$row[2]:'none')) continue;
                if ($club && $club!=='c'.$id) continue;
                $matches[]=$id;
            }
            $clubCondition=$matches?'ClubTab.id IN ('.implode(',',array_fill(0,count($matches),'%d')).')':'0=1';
            $where[]=(!$club && !$nation && $league==='none' && $entity==='player')
                ?'('.$clubCondition.' OR ClubTab.id IS NULL)':$clubCondition;
            $args=$matches;
        }
        if (isset($values['sf_name'])) {
            $name=$youth?"CONCAT_WS(' ',PlayerTab.firstname,PlayerTab.lastname)":
                ($players?"CONCAT_WS(' ',PlayerTab.vorname,PlayerTab.nachname,PlayerTab.kunstname)":'ClubTab.name');
            $where[]="UPPER($name) LIKE '%%%s%%'";
            $args[]=mb_strtoupper($values['sf_name']);
        }
        if (!empty($values['sf_position'])) {
            $where[]="PlayerTab.position_main='%s'";
            $args[]=$values['sf_position'];
        }
        if (!empty($values['sf_nationality'])) {
            $where[]="PlayerTab.nation='%s'";
            $args[]=$values['sf_nationality'];
        }
        if (isset($values['sf_source'])) {
            $scope=$youth?'youthplayer':'player';
            $mapped="EXISTS (SELECT 1 FROM external_import_mapping SF WHERE SF.source='transfermarkt'
                AND SF.entity_type='player' AND SF.internal_type='$scope' AND SF.internal_id=PlayerTab.id)";
            if (!$youth && in_array('transfermarkt_player_id',$columns,true)) $mapped='('.$mapped.' OR PlayerTab.transfermarkt_player_id>0)';
            $where[]=$values['sf_source']==='tm'?$mapped:'NOT ('.$mapped.')';
        }
        if (isset($values['sf_import_value']) || isset($values['sf_import_rating'])) {
            $state='IF(JSON_VALID(PlayerTab.development_phase1),PlayerTab.development_phase1,NULL)';
            if (isset($values['sf_import_value'])) {
                $where[]="JSON_UNQUOTE(JSON_EXTRACT($state,'$.import_market_value_source'))='%s'";
                $args[]=$values['sf_import_value'];
            }
            if (isset($values['sf_import_rating'])) {
                $hasFm="NULLIF(JSON_UNQUOTE(JSON_EXTRACT($state,'$.fm_reference.id')),'') IS NOT NULL";
                if (in_array('fminside_player_id',$columns,true) && in_array('fminside_rating',$columns,true)) {
                    $hasFm="($hasFm OR (NULLIF(PlayerTab.fminside_player_id,'') IS NOT NULL AND PlayerTab.fminside_rating>0))";
                }
                $where[]=$values['sf_import_rating']==='fm'?$hasFm:
                    "NOT ($hasFm) AND JSON_UNQUOTE(JSON_EXTRACT($state,'$.attribute_generation.estimated'))='true'";
            }
        }
        if (isset($values['sf_uefa'])) {
            $registered="EXISTS (SELECT 1 FROM youth_international_roster R JOIN saison S ON S.id=R.season_id
                JOIN season_cycle C ON C.id=S.season_cycle_id WHERE R.player_id=PlayerTab.id AND R.team_id=PlayerTab.team_id
                AND C.status IN ('setup','active','running') AND S.beendet='0')";
            $where[]=$values['sf_uefa']==='yes'?$registered:'NOT '.$registered;
        }
        if (!empty($values['sf_birth'])) {
            $missing="(PlayerTab.geburtstag IS NULL OR CAST(PlayerTab.geburtstag AS CHAR) IN ('','0000-00-00'))";
            $where[]=$values['sf_birth']==='missing'?$missing:'NOT '.$missing;
        }
        if (!empty($values['sf_team'])) $where[]=match($values['sf_team']) {
            'senior'=>'ClubTab.id IS NOT NULL AND COALESCE(ClubTab.is_reserve,0)=0',
            'reserve'=>"ClubTab.is_reserve=1 OR ClubTab.team_type IN ('reserve','u23','u19')",
            'unattached'=>'ClubTab.id IS NULL',
        };
        foreach (['sf_loan'=>'PlayerTab.lending_owner_id','sf_injury'=>'PlayerTab.verletzt',
            'sf_suspend'=>'GREATEST(COALESCE(PlayerTab.gesperrt,0),COALESCE(PlayerTab.gesperrt_cups,0),COALESCE(PlayerTab.gesperrt_nationalteam,0))'] as $name=>$column) {
            if (isset($values[$name])) $where[]='COALESCE('.$column.',0)'.($values[$name]==='yes'?'>0':'=0');
        }
        if (isset($values['sf_contract'])) {
            $where[]='COALESCE(PlayerTab.vertrag_spiele,0)'.($values['sf_contract']==='contract'?'>0':'=0');
        }
        if (isset($values['sf_visibility'])) {
            $where[]="EXISTS (SELECT 1 FROM liga SF WHERE SF.id=ClubTab.liga_id AND SF.visibility_mode='%s')";
            $args[]=$values['sf_visibility'];
        }
        if (isset($values['sf_reserve_squad'])) {
            $exists="EXISTS (SELECT 1 FROM verein SV WHERE SV.parent_club_id=ClubTab.id AND (SV.is_reserve=1 OR SV.team_type IN ('reserve','u23')))";
            $where[]=$values['sf_reserve_squad']==='present'?$exists:'NOT '.$exists;
        }
        if (!empty($values['sf_youth_squad'])) {
            $exists='EXISTS (SELECT 1 FROM youthplayer SQ WHERE SQ.team_id=ClubTab.id)';
            $where[]=$values['sf_youth_squad']==='present'?$exists:'NOT '.$exists;
        }

                $columnsForTable=[];
        if ($players) {
            foreach (['geburtstag'=>'Geburtsdatum','age'=>'Alter','alter'=>'Alter','nation'=>'Nationalität',
                'strength'=>'Stärke','w_staerke'=>'Stärke','potenzial'=>'Potenzial','marktwert'=>'Marktwert',
                'vertrag_spiele'=>'Vertragsrest (Spiele)'] as $name=>$title) {
                if (in_array($name,$columns,true)) $columnsForTable[$name]=[$title,'PlayerTab.'.$name];
            }
            if ($youth) unset($columnsForTable['alter'],$columnsForTable['w_staerke'],$columnsForTable['vertrag_spiele']);
            if ($youth) $columnsForTable['league']=['Jugendliga','NULL'];
            else $columnsForTable['league']=['Liga','(SELECT SF.name FROM liga SF WHERE SF.id=ClubTab.liga_id)'];
        } else {
            $columnsForTable=['nation'=>['Nation','(SELECT SF.land FROM liga SF WHERE SF.id=ClubTab.liga_id)'],
                'budget'=>['Budget','ClubTab.finanz_budget'],
                'youth_count'=>['Jugendkadergröße','(SELECT COUNT(*) FROM youthplayer SQ WHERE SQ.team_id=ClubTab.id)']];
        }
        return ['options'=>$options,'name_label'=>$players?'Spielername':'Vereinsname','numbers'=>$numbers,'columns'=>$columnsForTable,
            'club_competitions'=>array_column($clubs,'competition_id','id'),
            'league_names'=>array_map(static fn($row)=>$row[0],$leagueOptions),'values'=>$values,'where'=>[...$where,...$numberWhere],'args'=>[...$args,...$numberArgs]];
    }

    public static function select(DbConnection $db,string $fields,string $from,string $where,array $args,?string $limit=null): mysqli_result {
        $where=str_replace("'%%%s%%'","CONCAT('%', ?, '%')",$where);
        $where=str_replace(["'%s'",'%d','%f'],'?',$where);
        $stmt=$db->connection->prepare("SELECT $fields FROM $from WHERE $where".($limit?' LIMIT '.$limit:''));
        try {
            $stmt->execute($args);
            return $stmt->get_result();
        } finally {
            $stmt->close();
        }
    }

    private static function nation(string $value): string {
        $country=LeagueReputationService::countryCode($value);
        return CompetitionCoreConfiguration::NATIONS[$country][0]??trim($value);
    }
}
