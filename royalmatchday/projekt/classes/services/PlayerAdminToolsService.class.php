<?php

final class PlayerAdminToolsService {
    public const RESET_LABELS = [
        'fitness' => 'Kondition und Frische auf 100 setzen',
        'injury' => 'Aktive Verletzungen auf 0 setzen',
    ];

    public static function reset(DbConnection $db,string $action,int $adminId,string $adminName): array {
        $columns=match($action) {
            'fitness'=>['w_kondition'=>100,'w_frische'=>100],
            'injury'=>['verletzt'=>0],
            default=>throw new DomainException('Unbekannte Spieleraktion.'),
        };
        $set=[];$conditions=[];
        foreach ($columns as $field=>$value) {
            $set[]="$field=$value";
            $conditions[]="NOT ($field <=> $value)";
        }
        return TrainingCenterService::atomic($db,static function()use($db,$action,$adminId,$adminName,$set,$conditions) {
            $counts=[];
            foreach (['spieler','youthplayer'] as $table) {
                TrainingCenterService::query($db,"UPDATE $table SET ".implode(', ',$set).' WHERE '.implode(' OR ',$conditions));
                $counts[$table]=$db->connection->affected_rows;
            }
            AdminAuditLogService::record($db,$adminId,$adminName,'player_bulk_'.$action,'player_world','all',self::RESET_LABELS[$action],$counts,'warn');
            return $counts;
        });
    }

    public static function writeClubCsv(DbConnection $db,int $club,$file): void {
        $owner=RmdSpotlightService::query($db,'SELECT name FROM verein WHERE id=? AND COALESCE(parent_club_id,0)=0
            AND COALESCE(is_reserve,0)=0 AND COALESCE(nationalteam,0)=0',[$club])[0]??null;
        if (!$owner) throw new DomainException('Bitte einen gültigen Verein auswählen.');
        $attributes=PlayerGlobalAttributeService::getAllAttributeKeys();
        $header=['ID','Verein','Kader','Name','Alter','Stärke','Potenzial','Potenzial von','Potenzial bis',
            'Hauptposition','Nebenposition 1','Nebenposition 2','Spielstil 1','Spielstil 2','Spielstil 3',
            'Einsatzrolle','Kondition','Frische','Verletzung (Spiele)'];
        foreach ($attributes as $key) $header[]=PlayerGlobalAttributeService::getAttributeLabelDe($key);
        for ($i=1;$i<=8;$i++) {
            $header[]='Positionsattribut '.$i;
            $header[]='Positionswert '.$i;
        }
        $header[]='Pflichtspiele für Einsatzrolle';
        $header=array_merge($header,['Geburtsdatum','Marktwert (Spielwelt)','Marktwert (Transfermarkt)','Marktwert beobachtet am','FMInside-ID',
            'FMInside-Quellstärke','FMInside-Quellpotenzial','FMInside kalibriert (Vorschau)','Marktwert-Score (Vorschau)',
            'Leistungs-Score (Vorschau)','RMD-Ausgangsstärke (Vorschau)','Reale Liga 2026/27','Reale Ligastufe',
            'RMD-Liga','LQI','Bewertungsquelle','Datenqualität','Zuordnungsstatus','Bewertungsmodell','LQI-Version','Sofascore-Minuten','Stärke (Anzeige)',
            'Anzeigename','Vollständiger Name','Transfermarkt-ID','Basisstärke vor Neubewertung','Zielstärke der Neubewertung',
            'Basisstärke nach Neubewertung','Stärkedifferenz','Attributkalibrierung','Hauptpositionsstärke',
            'Nebenpositionsstärke 1','Nebenpositionsstärke 2']);
        $ratingReady=CompetitionStrengthService::ratingReferencesReady($db);
        $reference=$ratingReady?CompetitionStrengthService::realCompetitionForClub($db,$club):null;
        $sample=$reference?CompetitionStrengthService::ratingSample($db,$reference['competition_key']):[];
        $senior=RmdSpotlightService::query($db,"SELECT P.*,V.name AS club_name,L.name AS rating_rmd_league FROM spieler P JOIN verein V ON V.id=P.verein_id LEFT JOIN liga L ON L.id=V.liga_id
            WHERE (V.id=? OR V.parent_club_id=?) AND P.status='1' ORDER BY V.id<>?, V.name,P.nachname,P.vorname,P.id",[$club,$club,$club]);
        $youth=RmdSpotlightService::query($db,'SELECT P.*,V.name AS club_name,L.name AS rating_rmd_league FROM youthplayer P JOIN verein V ON V.id=P.team_id LEFT JOIN liga L ON L.id=V.liga_id
            WHERE V.id=? OR V.parent_club_id=? ORDER BY V.name,P.lastname,P.firstname,P.id',[$club,$club]);
        $teams=[];
        foreach ($senior as $player) $teams[$player['verein_id']][]=$player;
        $at=getNowAsTimestamp();
        fwrite($file,"\xEF\xBB\xBF");
        fputcsv($file,$header,';','"','');
        foreach ($teams as $team=>$players) {
            $squad=(int)$team===$club?'Profis':'Reserve';
            foreach (SquadUsageRoleService::enrichPlayers($db,$team,$players) as $player) {
                self::writePlayer($file,$player,$squad,$attributes,$at,$ratingReady?$db:null,
                    $squad==='Profis'?$reference:null,$squad==='Profis'?$sample:[]);
            }
        }
        foreach ($youth as $player) self::writePlayer($file,$player,'Jugend',$attributes,$at,$ratingReady?$db:null,null,[]);
    }

    private static function writePlayer($file,array $player,string $squad,array $attributes,int $at,
        ?DbConnection $ratingDb,?array $reference,array $sample): void {
        $age=(int)GamePlayerDevelopmentService::age($player,$at);
        $style=[];
        foreach (['ps_1','ps_2','ps_3'] as $key) $style[]=PlayerPlaystyleCatalog::getLabel((string)($player[$key]??''));
        $main=$player['position_main']??'';
        if ($main==='') $main=PlayerAttributeDefinitionService::defaultMainPositionFromGroup($player['position']??'');
        $row=[(int)$player['id'],$player['club_name'],$squad,trim(($player['vorname']??$player['firstname']??'').' '.($player['nachname']??$player['lastname']??'')),
            $age?:null,$player['w_staerke']??$player['strength']??null,$player['potenzial']??null,
            $player['potenzial_band_min']??null,$player['potenzial_band_max']??null,$main,$player['position_second']??'', $player['position_third']??'',
            ...$style,$player['squad_usage_role_label']??'',$player['w_kondition']??null,$player['w_frische']??null,$player['verletzt']??null];
        foreach ($attributes as $key) {
            $row[]=PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($key,$main)?null:($player['ga_'.$key]??null);
        }
        $slots=PlayerAttributeDefinitionService::getSlotDefinitions($main);
        foreach ($slots as $i=>$slot) {
            $row[]=PlayerAttributeDefinitionService::getAttributeLabelDe($slot['key']);
            $row[]=$player['pa_'.($i+1)]??null;
        }
        $missingSlots=8-count($slots);
        $input=$ratingDb?PlayerInitialRatingService::storedInputs($ratingDb,$player,$reference):[];
        $input['squad']=match ($squad) {'Jugend'=>'youth','Reserve'=>'reserve',default=>'first'};
        $preview=$ratingDb?PlayerInitialRatingService::evaluate($input,$reference,$sample):[];
        $row=array_merge($row,array_fill(0,2*$missingSlots,null),[$player['squad_usage_matches']??null,
            $player['geburtstag']??null,isset($player['marktwert'])?(int)$player['marktwert']:null,$input['real_market_value']??null,
            $input['market_date']??null,$input['fm_id']??null,$preview['fm_original']??null,$preview['potential']??null,
            $preview['fm_calibrated']??null,$preview['market']??null,$preview['performance']??null,$preview['strength']??null,
            $reference['name']??null,$reference['tier']??null,$player['rating_rmd_league'],$reference['lqi']??null,
            $preview['source']??null,$preview['status']??null,$input['fm_status']??null,$preview['version']??null,
            $preview['lqi_version']??null,($preview['minutes']??0)?:null,
            ($strength=$player['w_staerke']??$player['strength']??null)>0?PlayerRatingService::format((float)$strength):null]);
        $state=json_decode((string)($player[GamePlayerDevelopmentService::STATE]??''),true);
        $rating=$state['initial_rating']['calibration']??[];
        $positions=PlayerRatingService::ratingsForPositions($player+['position_main'=>$main],
            array_filter([$main,$player['position_second']??'',$player['position_third']??'']));
        $format=static fn($value)=>is_numeric($value)?(float)$value:null;
        $row=array_merge($row,[trim((string)($player['kunstname']??''))?:$row[3],
            $player['identity_full_name']??null,$player['transfermarkt_player_id']??null,
            $format($rating['previous']??null),$format($rating['target']??null),$format($rating['basis']??null),
            isset($rating['basis'],$rating['previous'])?PlayerRatingService::precise($rating['basis']-$rating['previous']):null,
            $rating['mode']??null,$positions[PlayerRatingService::position($main)]??null,
            !empty($player['position_second'])?($positions[PlayerRatingService::position($player['position_second'])]??null):null,
            !empty($player['position_third'])?($positions[PlayerRatingService::position($player['position_third'])]??null):null]);
        $row=array_map(static fn($v)=>is_string($v) && preg_match('/^\s*[=+\-@\t\r\n]/u',$v)?"'".$v:$v,$row);
        fputcsv($file,$row,';','"','');
    }
}
