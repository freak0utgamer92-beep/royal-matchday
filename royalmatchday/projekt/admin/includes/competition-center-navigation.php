<?php
$ccUrl = static fn(string $target, array $parameters = []): string => 'index.php?'.http_build_query(
    ['site'=>'competition-management','view'=>$target] + $parameters
);
$ccGroups = [
    'Übersicht' => ['home',['overview'=>'Leitstelle']],
    'Wettbewerbsverwaltung' => ['cup',['nations'=>'Nationen & Verbände','leagues'=>'Nationale Ligen','national'=>'Nationale Pokale',
        'international'=>'International','squads'=>'Reserve & Jugend','youth'=>'UEFA Youth League','qualification'=>'Qualifikation']],
    'Wettbewerbsfinanzen' => ['server',['tv'=>'TV-Verträge','prizes'=>'Preisgeldverwaltung','federation-finance'=>'Verbandsfinanzordnung',
        'solidarity'=>'Solidaritätsfonds','youth-funding'=>'Nachwuchsförderung','payouts'=>'Auszahlungsmonitor']],
    'Daten & Reputation' => ['list',['statistics'=>'Statistiken','reputation'=>'Reputation & Koeffizienten','archive'=>'Saisonarchive']],
    'Wirtschaftsanalyse' => ['ball',['simulation'=>'Wirtschaftssimulation']],
    'System & Automatisierung' => ['gear',['readiness'=>'Saisonbereitschaft','diagnostics'=>'Datenqualität','calendar'=>'Scheduler & Jobs','registry'=>'Wettbewerbsregister','evolution'=>'Entwicklungsvorschau']],
];
$ccAdminOnly = ['tv','federation-finance','solidarity','youth-funding','payouts','simulation','evolution'];
$ccCan = static fn(string $target): bool => (!in_array($target,$ccAdminOnly,true) || (!empty($admin['r_admin']) && empty($admin['r_demo'])));
$ccLink = static function (string $route, string $label, array $parameters = []) use ($admin,$acCatalog): string {
    $entity = $parameters['entity'] ?? '';
    if (!AdminCenterWorkspace::find($acCatalog,$route,$entity) || !AdminCenterWorkspace::canRoute($acCatalog,$admin,$route,$entity)) return '';
    return '<a class="cc-button cc-secondary" href="'.escapeOutput('index.php?'.http_build_query(['site'=>$route]+$parameters)).'">'
        .escapeOutput($label).'</a>';
};
$ccViews = ['overview'];
foreach ($ccGroups as [$groupIcon,$groupViews]) array_push($ccViews,...array_keys($groupViews));
$ccViews[] = 'venues';
$ccLegacy = ['national','calendar','venues','diagnostics','registry'];

