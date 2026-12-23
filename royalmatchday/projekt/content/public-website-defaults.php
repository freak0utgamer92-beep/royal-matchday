<?php
return [
    'authors' => [],
    'football-world' => ['enabled'=>true],
    'home' => [
        'eyebrow' => 'Von der Community. Für die Community.',
        'headline' => "Dein Verein. Deine Entscheidungen.\nDeine Fußballgeschichte.",
        'intro' => 'Übernimm einen Fußballverein, entwickle deinen Kader, verhandle Transfers und baue dein Stadion aus. Tritt gegen andere Manager aus der Community an.',
        'image' => 'img/public-website-hero.webp',
        'modules' => ['hero','news','roadmap','project','features','faq','community'],
        'module_options' => [],
    ],
    'navigation' => [
        'world' => 'Spielwelt', 'features' => 'Features', 'diary' => 'Entwicklertagebuch',
        'community' => 'Community', 'faq' => 'FAQ',
    ],
    'stats' => [
        'managers' => 'Registrierte Manager', 'clubs' => 'Vereine', 'competitions' => 'Ligen & Wettbewerbe',
        'countries' => 'Nationen', 'matches' => 'Absolvierte Spiele', 'transfers' => 'Transfers', 'online' => 'Manager online',
    ],
    'features' => [
        ['tactics','Taktik & Match-Engine','Stelle deine Mannschaft auf und verfolge ihre taktischen Entscheidungen im Liveticker.','img/campus-center/analysis.webp',''],
        ['transfers','Transfers & Kader','Verhandle Transfers und entwickle deinen Kader über mehrere Saisons.','img/public-website-transfers.webp',''],
        ['stadium','Stadion & Infrastruktur','Erweitere dein Stadion, plane Eintrittspreise und entwickle dein Vereinsgelände.','img/assets/stadium/match-munich-night.webp',''],
        ['youth','Jugend & Scouting','Entdecke Nachwuchstalente und begleite sie auf dem Weg in den Profikader.','img/campus-center/academy.webp',''],
        ['finance','Finanzen & Sponsoring','Plane deine Saisonfinanzen und verhandle mit Sponsoren.','img/campus-center/sponsor.webp',''],
        ['community','Community & Wettbewerbe','Miss dich mit anderen Managern in nationalen und internationalen Wettbewerben.','img/campus-center/esports.webp',''],
    ],
    'faq' => [
        ['Muss ich etwas herunterladen?', getConfig('projectname').' läuft im Browser.'],
        ['Kann ich meinen Wunschverein übernehmen?', 'In der Übersicht der freien Vereine siehst du, welche Vereine direkt verfügbar sind und wo eine Bewerbung nötig ist.'],
        ['Wie funktioniert die Spielerentwicklung?', 'Training, Einsatzzeiten und die Entwicklung über mehrere Saisons spielen zusammen. Das Entwicklertagebuch erklärt die einzelnen Systeme.'],
        ['Kann ich mich an der Entwicklung beteiligen?', 'Im Community-Bereich findest du die verfügbaren Anlaufstellen für Fragen, Ideen und Feedback.'],
    ],
    'project' => ['status'=>'','version'=>'','launch'=>'','registration'=>'inherit','beta_clubs'=>[],'excluded_users'=>[],'reservations'=>[]],
    'extra_stats' => ['free'=>'Freie Vereine','active'=>'Aktive Manager (30 Tage)','seasons'=>'Erfasste Saisons','live'=>'Laufende Spiele'],
    'links' => [
        'discord' => '', 'forum' => 'community-forum.php', 'contact' => '',
        'rules' => '', 'status' => '',
    ],
];

