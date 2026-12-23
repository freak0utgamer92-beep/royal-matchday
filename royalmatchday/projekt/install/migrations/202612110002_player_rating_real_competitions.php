<?php

return static function (DbConnection $db): void {
    require_once BASE_FOLDER.'/classes/services/CompetitionStrengthService.class.php';
    require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
    $query=static fn(string $sql,array $args=[])=>RmdSpotlightService::query($db,$sql,$args);
    $query("CREATE TABLE IF NOT EXISTS rmd_real_competition (
        reference_season SMALLINT UNSIGNED NOT NULL, competition_key VARCHAR(24) NOT NULL,
        version SMALLINT UNSIGNED NOT NULL, country VARCHAR(8) NOT NULL, name VARCHAR(120) NOT NULL,
        tier TINYINT UNSIGNED NOT NULL, lqi DECIMAL(5,2) UNSIGNED NOT NULL,
        rating_low DECIMAL(4,1) UNSIGNED NOT NULL, rating_high DECIMAL(4,1) UNSIGNED NOT NULL,
        rating_model VARCHAR(32) NOT NULL, source_url VARCHAR(255) NOT NULL, source_date DATE NOT NULL,
        active TINYINT UNSIGNED NOT NULL DEFAULT 1,
        PRIMARY KEY(reference_season,competition_key,version), KEY rating_country(reference_season,country,tier)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $query("CREATE TABLE IF NOT EXISTS rmd_real_club_competition (
        transfermarkt_club_id INT UNSIGNED NOT NULL, reference_season SMALLINT UNSIGNED NOT NULL, squad VARCHAR(12) NOT NULL,
        competition_key VARCHAR(24) NOT NULL, source_url VARCHAR(255) NOT NULL, source_date DATE NOT NULL,
        PRIMARY KEY(transfermarkt_club_id,reference_season,squad), KEY rating_competition(reference_season,competition_key,squad)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $competitions=[
        ['GB1','GB-ENG',1,'Premier League'],['GB2','GB-ENG',2,'Championship'],
        ['GB3','GB-ENG',3,'League One'],['GB4','GB-ENG',4,'League Two'],['CNAT','GB-ENG',5,'National League'],
        ['ES1','ES',1,'La Liga'],['ES2','ES',2,'Segunda División'],
        ['L1','DE',1,'Bundesliga'],['L2','DE',2,'2. Bundesliga'],['L3','DE',3,'3. Liga'],
        ['RLW3','DE',4,'Regionalliga West'],['RLN3','DE',4,'Regionalliga Nord'],
        ['RLN4','DE',4,'Regionalliga Nordost'],['RLSW','DE',4,'Regionalliga Südwest'],
        ['RLB3','DE',4,'Regionalliga Bayern'],
        ['OLNI','DE',5,'Oberliga Niederrhein'],['OLW3','DE',5,'Oberliga Westfalen'],['OBLN','DE',5,'Oberliga Niedersachsen'],
        ['IT1','IT',1,'Serie A'],['IT2','IT',2,'Serie B'],['FR1','FR',1,'Ligue 1'],['FR2','FR',2,'Ligue 2'],['FR3','FR',3,'Ligue 3'],
        ['PO1','PT',1,'Primeira Liga'],['PO2','PT',2,'Liga Portugal 2'],
        ['NL1','NL',1,'Eredivisie'],['NL2','NL',2,'Eerste Divisie'],
        ['BE1','BE',1,'Pro League'],['BE2','BE',2,'Challenger Pro League'],
        ['TR1','TR',1,'Süper Lig'],['TR2','TR',2,'1. Lig'],
        ['A1','AT',1,'Bundesliga'],['A2','AT',2,'2. Liga'],
        ['C1','CH',1,'Super League'],['C2','CH',2,'Challenge League'],
        ['SC1','GB-SCT',1,'Scottish Premiership'],['SC2','GB-SCT',2,'Scottish Championship'],
        ['SC3','GB-SCT',3,'Scottish League One'],['SC4','GB-SCT',4,'Scottish League Two'],
    ];
    $official=[
        'GB1'=>'https://www.premierleague.com/en/news/4673099/the-202627-premier-league-season-officially-starts',
        'L1'=>'https://www.bundesliga.com/en/bundesliga/table/2026-2027',
        'L2'=>'https://www.bundesliga.com/de/2bundesliga/clubs',
        'RLW3'=>'https://wdfv.de/spielbetrieb/herren-regionalliga-west',
        'ES1'=>'https://www.laliga.com/laliga-easports/clasificacion',
        'IT1'=>'https://www.legaseriea.it/serie-a/classifica',
        'FR1'=>'https://ligue1.com/fr/articles/l1_article_5886-j5-les-stats-marquantes-l1-2627',
    ];
    foreach ($competitions as [$key,$country,$tier,$name]) {
        $limits=CompetitionStrengthService::ratingDefaults($country,$tier);
        $source=$official[$key]??'https://www.transfermarkt.de/wettbewerb/startseite/wettbewerb/'.$key.'/saison_id/2026';
        $query("INSERT INTO rmd_real_competition(reference_season,competition_key,version,country,name,tier,lqi,
            rating_low,rating_high,rating_model,source_url,source_date) VALUES (?,?,1,?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE competition_key=rmd_real_competition.competition_key",
            [CompetitionStrengthService::RATING_SEASON,$key,$country,$name,$tier,$limits['lqi'],$limits['rating_low'],
                $limits['rating_high'],CompetitionStrengthService::RATING_MODEL,$source,'2026-12-11']);
    }
    // Transfermarkt 2026/27 participant tables, keyed by club ID. Omit reserve sides and conflicting memberships.
    $memberships=[
        'A1'=>[14,122,170,266,316,409,413,541,2446,3551,4441,4467],
        'A2'=>[503,936,2157,2364,2394,2444,2662,3260,4383,7443,11853,12210,23158,37024],
        'BE1'=>[58,157,172,354,475,520,601,968,1096,1184,2282,2727,3057,3508,3901,3948,5026,28643],
        'BE2'=>[1199,1245,2715,2974,3159,3225,3789,7773,9010,28107,41274,43560],
        'C1'=>[26,61,163,257,260,321,434,452,504,527,938,2790],
        'C2'=>[116,242,322,625,850,1292,2074,5499,5507,8463],
        'CNAT'=>[972,1127,1195,1220,2577,2793,2796,2962,2964,3052,3455,3456,3489,3539,3717,3867,3868,4117,6168,8123,10391,12020,12335,22672],
        'ES1'=>[13,131,150,331,367,368,418,621,630,681,714,897,940,1049,1050,1084,1108,1531,3368,3709],
        'ES2'=>[237,366,472,648,993,1244,1532,1533,1536,2448,2497,2502,2687,3302,8568,8733,10718,11422,12321,12567,16795],
        'FR1'=>[162,244,273,290,415,417,583,667,738,826,1041,1082,1095,1158,1164,1420,3911,10004],
        'FR2'=>[347,618,750,855,969,995,1080,1154,1159,1290,1421,2969,3166,3524,7042,9202,11273,30204],
        'FR3'=>[595,895,1162,1416,1423,1564,2972,3541,7124,10868,13466,17442,18633,21688,26863,42609,62382,94385],
        'GB1'=>[11,29,31,148,281,289,399,405,631,677,703,762,873,931,985,989,990,1148,1237,3008],
        'GB2'=>[22,164,180,337,350,355,358,379,466,512,543,603,641,698,984,1010,1020,1028,1039,1112,1123,1132,1198,2288],
        'GB3'=>[349,986,988,991,1003,1027,1031,1032,1035,1045,1071,1072,1098,1110,1150,1181,2262,2454,2805,2963,3684,3820,3884,8981],
        'GB4'=>[352,899,1034,1042,1060,1074,1078,1088,1194,1211,1219,1252,1302,2455,2804,2814,3054,3371,3537,3688,3716,6699,11177,34888],
        'IT1'=>[5,12,46,130,252,398,410,416,430,506,607,800,1005,1025,1047,1390,2919,6195,6574,8970],
        'IT2'=>[276,408,458,749,1038,1385,1429,2239,2331,2581,2655,3037,4097,4159,4171,4172,4255,4554,5587,20519],
        'L1'=>[3,15,16,18,24,27,33,39,41,60,64,79,86,89,127,167,533,23826],
        'L2'=>[2,4,10,23,25,35,42,44,48,65,80,81,82,105,129,187,269,2036],
        'L3'=>[1,8,30,38,52,56,85,91,92,93,108,109,247,476,1557,1622,2589,4795],
        'NL1'=>[133,200,202,234,306,317,383,385,467,468,610,798,1090,1268,1269,1434,1435],
        'NL2'=>[132,192,235,384,404,499,500,642,723,724,1228,1283,1304,1426,1455,3892],
        'OBLN'=>[96,2106,2540,2541,4883,5560,6243,10381,18324,18427,18603,38960,40505],
        'OLNI'=>[95,299,463,954,2530,2738,5328,6311,12719,17979,22009,28006,28916,42604,42635,47583,49126],
        'OLW3'=>[767,909,1000,1048,1137,1459,1619,2188,2211,2508,4618,8712,9553,10193,37249],
        'PO1'=>[294,336,720,979,982,1075,1301,1465,2420,2423,2424,2425,2431,2521,3268,3329,7788,8024],
        'PO2'=>[1701,2432,2639,2990,3325,3327,3345,3349,4294,6912,7179,7378,7789,8189,110302],
        'RLB3'=>[66,72,103,110,615,752,1316,1468,1471,1615,1712,3312,5646,5683,7679],
        'RLN3'=>[78,117,139,166,803,1328,2773,3925,7025,10213,10284,29988,37381],
        'RLN4'=>[21,90,94,111,113,222,275,440,497,4700,5608,5761,9572,17847,29476,48991],
        'RLSW'=>[69,71,83,104,106,107,254,293,373,435,459,1348,39470,66588],
        'RLW3'=>[57,63,97,215,220,392,668,2442,4855,4955,5336,26957],
        'SC1'=>[43,124,370,371,465,511,903,987,1191,1519,2553,2578],
        'SC2'=>[1192,1241,1270,2451,2760,2795,3012,3021,3026,3031],
        'SC3'=>[2759,2802,2999,3001,3020,3024,3030,3032,8933,28457],
        'SC4'=>[2575,3015,3016,3023,3028,3033,3034,3804,12886,17602],
        'TR1'=>[36,114,120,126,141,152,449,820,1467,2293,2832,6890,7160,10484,11282,12382,37951,39722],
        'TR2'=>[20,518,589,924,2378,2381,3173,3205,3207,3209,3211,6646,12388,20760,24245,44006,45269,48913,68377,74664],
    ];
    foreach ($memberships as $key=>$clubs) {
        $source='https://www.transfermarkt.de/wettbewerb/startseite/wettbewerb/'.$key.'/saison_id/2026';
        foreach ($clubs as $club) {
            $query("INSERT INTO rmd_real_club_competition
                (transfermarkt_club_id,reference_season,squad,competition_key,source_url,source_date)
                VALUES (?,?,'first',?,?,?) ON DUPLICATE KEY UPDATE competition_key=rmd_real_club_competition.competition_key",
                [$club,CompetitionStrengthService::RATING_SEASON,$key,$source,CompetitionStrengthService::RATING_DATA_DATE]);
        }
    }
};
