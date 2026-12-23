<?php

final class RmdAwardCatalogue {
    public const VERSION = 1;
    public const GROUPS = [
        'TW'=>['TW'], 'IV'=>['IV'], 'AV'=>['LV','LAV','RV','RAV'], 'ZDM'=>['ZDM'],
        'ZM'=>['ZM'], 'ZOM'=>['ZOM'], 'FL'=>['LM','LF','RM','RF'], 'ST'=>['HS','MS'],
    ];
    public const CRITERIA = [
        'production'=>'Positionsleistung','grade'=>'Durchschnittsnote','team'=>'Mannschaftserfolg',
        'final'=>'Leistung in Endspielen','consistency'=>'Konstanz','fair'=>'Fair Play','practice'=>'Spielpraxis',
        'save_rate'=>'Paradenquote','clean_rate'=>'Weiße-Weste-Quote','conceded_rate'=>'Gegentore pro 90',
        'prevented'=>'Verhinderte Gegentore (Post-Shot-xG)','penalty_saves'=>'Gehaltene Elfmeter',
        'claim_rate'=>'Strafraumbeherrschung','pass_rate'=>'Passquote','duel_rate'=>'Zweikampfquote',
        'interceptions'=>'Abgefangene Bälle','blocks'=>'Blocks','aerial'=>'Gewonnene Kopfballduelle',
        'errors'=>'Fehler mit gegnerischem Abschluss','chances'=>'Herausgespielte Chancen',
        'crossing'=>'Flankenqualität','recoveries'=>'Ballgewinne','progressive'=>'Progressive Pässe',
        'losses'=>'Ballverluste','assists'=>'Vorlagen','goals'=>'Tore','dribbles'=>'Erfolgreiche Dribblings',
        'conversion'=>'Tore pro Schuss','over_xg'=>'Tore gegenüber xG','attack_duels'=>'Offensivzweikämpfe',
        'international'=>'Internationale Erfolge','league_rank'=>'Ligaerfolg','cup'=>'Nationale Pokalerfolge',
        'points_rate'=>'Punkteausbeute','expectation'=>'Leistung gegenüber der Saisonerwartung',
        'trophies'=>'Mannschaftserfolge und Titel','youth'=>'Nachwuchsförderung',
        'difficulty'=>'Abschlussschwierigkeit','technique'=>'Technik','distance'=>'Distanz und Schusswinkel',
        'build_up'=>'Entstehung des Tores','rarity'=>'Seltenheit','importance'=>'Bedeutung des Tores',
    ];
    public const MATRICES = [
        'TW'=>['save_rate'=>25,'grade'=>20,'prevented'=>15,'clean_rate'=>15,'conceded_rate'=>10,'claim_rate'=>5,'pass_rate'=>5,'penalty_saves'=>5],
        'IV'=>['duel_rate'=>25,'grade'=>20,'interceptions'=>15,'blocks'=>15,'aerial'=>10,'errors'=>10,'pass_rate'=>5],
        'AV'=>['duel_rate'=>20,'grade'=>20,'interceptions'=>15,'chances'=>15,'assists'=>10,'crossing'=>10,'pass_rate'=>10],
        'ZDM'=>['recoveries'=>25,'grade'=>20,'interceptions'=>15,'duel_rate'=>15,'pass_rate'=>15,'progressive'=>5,'losses'=>5],
        'ZM'=>['grade'=>20,'pass_rate'=>20,'chances'=>20,'recoveries'=>15,'assists'=>10,'progressive'=>10,'goals'=>5],
        'ZOM'=>['chances'=>25,'grade'=>20,'assists'=>20,'goals'=>15,'dribbles'=>10,'pass_rate'=>10],
        'FL'=>['goals'=>20,'assists'=>20,'grade'=>20,'dribbles'=>15,'chances'=>15,'crossing'=>10],
        'ST'=>['goals'=>30,'grade'=>20,'conversion'=>15,'over_xg'=>10,'assists'=>10,'chances'=>10,'attack_duels'=>5],
    ];
    public const EXTRA = [
        'defender_v3'=>'Defender of the Year','midfielder_v3'=>'Midfielder of the Year',
        'forward_v3'=>'Forward of the Year','playmaker_v3'=>'Playmaker of the Year',
        'breakthrough_v3'=>'Breakthrough of the Year','socrates_v3'=>'Sócrates Award',
        'liga_scorer_v3'=>'Scorerkönig','liga_weisse_weste_v3'=>'Weiße Weste',
        'liga_tor_v3'=>'Tor der Saison','liga_durchbruch_v3'=>'Überraschungsspieler der Saison',
        'liga_aufsteiger_v3'=>'Aufsteiger der Saison',
    ];
    public const TROPHIES = [
        'defender_v3'=>'liga_bester_vertreidiger','midfielder_v3'=>'liga_bester_mittelfeldspieler',
        'forward_v3'=>'liga_bester_stuermer_v2','playmaker_v3'=>'liga_bester_vorlagengeber','breakthrough_v3'=>'liga_nachwuchs_v2',
        'liga_scorer_v3'=>'liga_torschuetzenkoenig','liga_weisse_weste_v3'=>'liga_bester_torwart',
        'liga_tor_v3'=>'liga_tor_der_saison','liga_durchbruch_v3'=>'liga_nachwuchs_v2','liga_aufsteiger_v3'=>'liga_meister',
    ];

    public static function position(string $position): ?string {
        $code = strtoupper(explode('.',trim($position),2)[0]);
        $code = match ($code) {
            'T','GK','TORWART'=>'TW', 'DM'=>'ZDM', 'OM'=>'ZOM',
            'LA','LS'=>'LF', 'RA','RS'=>'RF', 'ST'=>'MS', default=>$code,
        };
        foreach (self::GROUPS as $positions) if (in_array($code,$positions,true)) return $code;
        return null;
    }

    public static function group(string $position): ?string {
        foreach (self::GROUPS as $group=>$positions) if (in_array($position,$positions,true)) return $group;
        return null;
    }

    public static function definitions(): array {
        $base = ['mode'=>'auto','positions'=>array_merge(...array_values(self::GROUPS)),'minutes'=>0,
            'league_pct'=>0,'position_pct'=>0,'max_age'=>0,'limit'=>10,'weights'=>['production'=>100],
            'competition'=>'pflicht','metric'=>'index','enabled'=>true,'status'=>'Positionsindex'];
        $global = [
            'ballon_dor'=>['mode'=>'jury','minutes'=>1800,'limit'=>30,'weights'=>['production'=>35,'grade'=>20,'team'=>20,'final'=>15,'consistency'=>5,'fair'=>5]],
            'the_best'=>['minutes'=>1800,'weights'=>['production'=>40,'grade'=>25,'consistency'=>15,'team'=>10,'final'=>10]],
            'yashin'=>['mode'=>'jury','minutes'=>1800,'positions'=>['TW'],'position_pct'=>50,
                'weights'=>['save_rate'=>25,'grade'=>20,'clean_rate'=>15,'conceded_rate'=>10,'prevented'=>15,'final'=>10,'penalty_saves'=>5]],
            'kopa'=>['mode'=>'jury','minutes'=>900,'max_age'=>20,'weights'=>['production'=>35,'grade'=>25,'practice'=>15,'consistency'=>10,'final'=>10,'team'=>5]],
            'gerd_mueller'=>['metric'=>'goals','weights'=>[],'status'=>'Pflichtspieltore, Minuten, nachgewiesene Tore aus dem Spiel, Vorlagen'],
            'goldener_schuh'=>['metric'=>'golden_shoe','competition'=>'liga','weights'=>[],'status'=>'Ligatore × eingefrorener Liga-Koeffizient'],
            'puskas'=>['mode'=>'jury','metric'=>'goal','weights'=>['difficulty'=>30,'technique'=>25,'distance'=>15,'build_up'=>15,'rarity'=>10,'importance'=>5],
                'status'=>'Konkrete Torereignisse mit gespeicherten Abschlussdaten'],
            'cruyff_trainer_v2'=>['mode'=>'jury','metric'=>'coaches','positions'=>[],
                'weights'=>['trophies'=>25,'expectation'=>25,'points_rate'=>20,'final'=>15,'consistency'=>10,'youth'=>5],
                'status'=>'Trainerwertung aus tatsächlich betreuten Pflichtspielen'],
            'klub_des_jahres'=>['metric'=>'clubs','positions'=>[],
                'weights'=>['international'=>30,'league_rank'=>25,'cup'=>15,'points_rate'=>15,'expectation'=>10,'fair'=>5]],
            'globe_soccer'=>['metric'=>'legacy','weights'=>[],'status'=>'Bestehende Leistungsbewertung'],
            'europa_spieler'=>['metric'=>'legacy','weights'=>[],'status'=>'Bestehende Leistungsbewertung für europäische Nationalitäten'],
            'weltelf_v2'=>['mode'=>'eleven','minutes'=>1800,'position_pct'=>50],
            'defender_v3'=>['positions'=>['IV','LV','RV','LAV','RAV'],'minutes'=>1800,'position_pct'=>50],
            'midfielder_v3'=>['positions'=>['ZDM','ZM','LM','RM','ZOM'],'minutes'=>1800,'position_pct'=>50],
            'forward_v3'=>['positions'=>['LF','RF','HS','MS'],'minutes'=>1800,'position_pct'=>50],
            'playmaker_v3'=>['minutes'=>1800,'weights'=>['assists'=>30,'chances'=>50,'pass_rate'=>20],
                'required'=>['assists'],'status'=>'Vorlagen und Passquote als Ersatzwertung bei fehlenden herausgespielten Chancen'],
            'breakthrough_v3'=>['metric'=>'breakthrough','minutes'=>900,'weights'=>[],'status'=>'Leistungssteigerung und Spielpraxis gegenüber der Vorsaison'],
            'socrates_v3'=>['mode'=>'jury','metric'=>'unavailable','enabled'=>false,'weights'=>[],'status'=>'Kein Datensystem für gesellschaftliches Engagement'],
        ];
        $league = [
            'liga_meister'=>['metric'=>'legacy','positions'=>[],'weights'=>[],'status'=>'Abschlusstabelle'],
            'liga_spieler_der_saison'=>['mode'=>'community','league_pct'=>50],
            'liga_bester_torwart'=>['mode'=>'community','positions'=>['TW'],'league_pct'=>50,'position_pct'=>50],
            'liga_bester_vertreidiger'=>['mode'=>'community','positions'=>['IV','LV','RV','LAV','RAV'],'league_pct'=>50,'position_pct'=>50],
            'liga_bester_mittelfeldspieler'=>['mode'=>'community','positions'=>['ZDM','ZM','LM','RM','ZOM'],'league_pct'=>50,'position_pct'=>50],
            'liga_bester_stuermer_v2'=>['mode'=>'community','positions'=>['LF','RF','HS','MS'],'league_pct'=>50,'position_pct'=>50],
            'liga_nachwuchs_v2'=>['mode'=>'community','max_age'=>20,'league_pct'=>30],
            'coach_season'=>['mode'=>'community','metric'=>'coaches','positions'=>[],'league_pct'=>50,
                'weights'=>['points_rate'=>45,'trophies'=>20,'expectation'=>20,'consistency'=>10,'youth'=>5],
                'status'=>'Mindestens die Hälfte der Ligaspiele betreut'],
            'transfer_season'=>['mode'=>'community','metric'=>'legacy','positions'=>[],'weights'=>[],'status'=>'Bestehende Transferabstimmung'],
            'liga_durchbruch_v3'=>['mode'=>'community','metric'=>'breakthrough','league_pct'=>30,'weights'=>[],'status'=>'Vergleich mit der Vorsaison'],
            'liga_tor_v3'=>['mode'=>'community','metric'=>'goal','weights'=>['difficulty'=>30,'technique'=>25,'distance'=>15,'build_up'=>15,'rarity'=>10,'importance'=>5],
                'status'=>'Konkrete Torereignisse aus der Liga'],
            'liga_torschuetzenkoenig'=>['metric'=>'goals','weights'=>[],'status'=>'Absolute Ligatore'],
            'liga_bester_vorlagengeber'=>['metric'=>'assists','weights'=>[],'status'=>'Absolute Ligavorlagen'],
            'liga_scorer_v3'=>['metric'=>'scorers','weights'=>[],'status'=>'Ligatore plus Ligavorlagen'],
            'liga_weisse_weste_v3'=>['metric'=>'clean','positions'=>['TW'],'league_pct'=>50,'position_pct'=>50,'weights'=>[],
                'status'=>'Gegentorlose vollständige Einsätze als Torwart'],
            'liga_elf_v2'=>['mode'=>'eleven','league_pct'=>50,'position_pct'=>50],
            'liga_aufsteiger_v3'=>['metric'=>'promoted','positions'=>[],'weights'=>[],'status'=>'Eingefrorene Aufstiegsdaten und Abschlusstabelle'],
        ];
        foreach (['liga_beste_offensive','liga_beste_defensive','liga_fairplay','liga_neuzugang','liga_ueberraschung_v2'] as $code) {
            $league[$code]=['metric'=>'legacy','positions'=>[],'weights'=>[],'status'=>'Bestehende Liga-Berechnung'];
        }
        $out=[];
        foreach (['global'=>$global,'league'=>$league] as $scope=>$awards) {
            foreach ($awards as $code=>$rule) {
                $out[$code]=$rule+['code'=>$code,'scope'=>$scope,'competition'=>$scope==='league'?'liga':'pflicht']+$base;
            }
        }
        return $out;
    }

    public static function weighted(array $values,array $weights): ?float {
        $score=0;
        $used=0;
        foreach ($weights as $key=>$weight) {
            if (!isset($values[$key])) continue;
            $score += $values[$key]*$weight;
            $used += $weight;
        }
        return $used ? $score/$used : null;
    }
}
