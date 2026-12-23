<?php
if (!defined('BASE_FOLDER')) exit;

$site = new PublicWebsiteService($db, $website);
if ($publicRoute === 'public-media') {
    if (isset($_GET['video'])) {
        if (isset($publicMediaBuffer)) while (ob_get_level() > $publicMediaBuffer) ob_end_clean();
        PublicWebsiteVideo::serve($site,max(0,(int)$_GET['video']),false);
        return;
    }
    $mediaId = max(0, (int) ($_GET['id'] ?? 0));
    $media = $mediaId && $site->ready() ? ($site->rows('SELECT image,public FROM public_site_media WHERE id='.$mediaId)[0] ?? []) : [];
    $image = !empty($media) && ($media['public'] || $site->mediaUsages($mediaId,true)) ? $media['image'] : '';
    if (isset($publicMediaBuffer)) {
        while (ob_get_level() > $publicMediaBuffer) ob_end_clean();
    }
    if ($image === '') {
        http_response_code(404);
        return;
    }
    header('Content-Type: image/webp');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-cache');
    echo $image;
    return;
}

$presentationPreview=$presentationPreview??false;
$publicRoute = match ($publicRoute) {
    'public-spielwelt-vereine'=>'public-clubs',
    'public-spielwelt-statistiken'=>'public-stats',
    default=>$publicRoute,
};
$section = substr($publicRoute, 7);
$worldPages = PublicWebsiteEnrollment::WORLD_PAGES;
$worldPage = isset($worldPages[$section]);
$playerEvolution = $section==='spielwelt-spielerentwicklung';
$worldGuide = $section==='spielwelt-ligen' || $section==='spielwelt-international';
if ($playerEvolution) $guide = ['intro'=>'Entdecke, wie Spielerstärken, individuelle Attribute, Potenzial und langfristige Karriereentwicklungen bei Royal Matchday entstehen. Vom unbekannten Nachwuchstalent bis zum erfahrenen Weltklassespieler – jede Karriere ist einzigartig.'];
if ($worldGuide) $guide = (require BASE_FOLDER.'/content/public-world-guide-data.php')[$section];
require_once BASE_FOLDER.'/classes/services/PublicWebsiteWorld.class.php';
$world = new PublicWebsiteWorld($site);
$config = $site->settings();
if (in_array($section,['home','roadmap','features','technology','article'],true)) {
    require_once BASE_FOLDER.'/classes/services/PublicFeatureCenter.class.php';
    $roadmap=new PublicWebsiteRoadmap($db,$site);
    $featureCenter=new PublicFeatureCenter($site);
    $publishedRoadmap=$roadmap->published();
    $catalogueRoadmap=$publishedRoadmap;
    if ($presentationPreview && $section==='features' && is_string($_GET['feature_draft']??null)) {
        $previewKey=$_GET['feature_draft'];
        foreach ($roadmap->entries() as $item) {
            if ($item['release']==='legacy' || !in_array($previewKey,$item['feature_keys'],true)) continue;
            $editorial=PublicWebsiteRoadmap::presentation($item,true);
            if ($editorial && !in_array($editorial['id'],array_column($catalogueRoadmap,'id'),true)) $catalogueRoadmap[]=$editorial;
        }
    }
    $cataloguePosts=$section==='features'?$site->posts(false,'',false):[];
    $projectFeatures=$featureCenter->catalogue($publishedRoadmap,$cataloguePosts);
    if (isset($previewKey)) {
        $drafts=$featureCenter->catalogue($catalogueRoadmap,$cataloguePosts,true);
        if (isset($drafts[$previewKey])) $projectFeatures[$previewKey]=$drafts[$previewKey];
    }
}
$esc = [PublicWebsiteService::class,'escape'];
$link = static fn($page,$params=[]) => $website->getInternalUrl($page,http_build_query($params));
$root = rtrim((string) getConfig('context_root'),'/').'/';
$asset = static fn($path) => str_starts_with($path,'?') ? $root.$path : $root.ltrim($path,'/');
$number = static fn($n) => number_format((int) $n,0,',','.');
$countryName = static function ($code) {
    if (class_exists('Locale') && preg_match('/^[A-Z]{2}$/iD',$code)) return Locale::getDisplayRegion('und_'.strtoupper($code),'de') ?: $code;
    return $code;
};
$icons = [
    'managers'=>'f0c0','clubs'=>'f132','competitions'=>'f091','countries'=>'f0ac','matches'=>'f073',
    'transfers'=>'f362','online'=>'f080','world'=>'f0ac','diary'=>'f15c','tactics'=>'f0ae',
    'stadium'=>'f3c5','youth'=>'f19d','finance'=>'f51e','community'=>'f0c0','features'=>'f091',
    'register'=>'f234','arrow'=>'f061','lock'=>'f023','game'=>'f11b','awards'=>'f091','history'=>'f1da',
    'media'=>'f26c','training'=>'f70c','office'=>'f0b1','players'=>'f183',
];
$icon = static fn($key) => '<span class="pw-icon" aria-hidden="true">&#x'.($icons[$key] ?? 'f111').';</span>';
$logoUpload = static function (string $bucket, ?string $file) use ($asset): string {
    $file = basename(str_replace('\\','/',trim((string) $file)));
    $directory = 'uploads/'.$bucket.'/';
    if ($file==='' || !preg_match('/\.(?:png|jpe?g|gif|webp|svg|avif)$/iD',$file) || !is_file(BASE_FOLDER.'/'.$directory.$file)) return '';
    return $asset($directory.rawurlencode($file));
};
$competitionLogo = static function (string $name, ?string $uploaded = null) use ($logoUpload,$asset,$root,$site): string {
    if ($url = $logoUpload('competitionlogo',$uploaded) ?: $logoUpload('cup',$uploaded)) return $url;
    static $registered = null;
    if ($registered===null) {
        $registered = [];
        if ($site->tableExists('competition_logo')) {
            foreach ($site->rows('SELECT match_type,name,logo FROM competition_logo ORDER BY id') as $row) {
                $registered['name'][mb_strtolower(trim((string) $row['name']))] = $row['logo'];
                $registered['type'][$row['match_type']] = $row['logo'];
            }
        }
    }
    $normalized = mb_strtolower(trim($name));
    if ($url = $logoUpload('competitionlogo',$registered['name'][$normalized] ?? null)) return $url;
    $names = [
        'cl'=>getConfig('intcomp_cl_name','Champions League'),
        'el'=>getConfig('intcomp_el_name','Europa League'),
        'ecl'=>getConfig('intcomp_ecl_name','Conference League'),
        'sc'=>getConfig('intcomp_supercup_name','Super Cup'),
    ];
    foreach ($names as $key=>$configuredName) {
        if ($normalized!==mb_strtolower(trim($configuredName))) continue;
        if ($url = $logoUpload('competitionlogo',$registered['type'][$key] ?? null)) return $url;
        $path = PublicWebsiteService::url(InternationalCompetitionModel::getCompetitionLogoPath($key));
        if (str_starts_with($path,'https://') || str_starts_with($path,'http://')) return $path;
        if (str_starts_with($path,$root)) $path = substr($path,strlen($root));
        $path = ltrim($path,'/');
        if (preg_match('~^(img|uploads/competitionlogo)/~',$path) && is_file(BASE_FOLDER.'/'.$path)) return $asset($path);
    }
    return '';
};
$flag = static function (string $country, string $code) use ($asset,$esc): string {
    $country = mb_strtolower(trim($country));
    $code = strtolower(trim($code));
    if ($country==='england' || in_array($code,['eng','gb-eng'],true)) return '<span class="pw-flag pw-flag-england" aria-hidden="true"></span>';
    if ($country==='schottland') return '<span class="pw-flag pwg-flag-scotland" aria-hidden="true"></span>';
    $codes = ['deutschland'=>'de','frankreich'=>'fr','italien'=>'it','spanien'=>'es','niederlande'=>'nl',
        'österreich'=>'at','schweiz'=>'ch','belgien'=>'be','türkei'=>'tr','portugal'=>'pt','griechenland'=>'gr',
        'dänemark'=>'dk','norwegen'=>'no','schweden'=>'se','polen'=>'pl','brasilien'=>'br','argentinien'=>'ar'];
    $code = $codes[$country] ?? ($code ?: $country);
    $path = 'img/fmpad-flags/'.$code.'.svg';
    return preg_match('/^[a-z]{2}$/D',$code) && is_file(BASE_FOLDER.'/'.$path)
        ? '<img class="pw-flag" src="'.$esc($asset($path)).'" width="24" height="16" alt="">' : '';
};
$logoMark = static fn(string $url,string $kind) => $url
    ? '<img class="pw-world-logo" src="'.$esc($url).'" width="28" height="28" loading="lazy" alt="">'
    : '<span class="pw-world-logo pw-world-logo-fallback">'.$icon($kind).'</span>';
$isGuest = $website->getUser()->getRole() == ROLE_GUEST;
$origin = rtrim((string) getConfig('homepage',''),'/');
$absolute = static fn($path) => $origin.'/'.ltrim((string) $path,'/');
if ($section==='sitemap') {
    if (!preg_match('~^https?://[^/]+~i',$origin)) { http_response_code(503); return; }
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>','<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach (['home','directory','results','features','technology','diary','community','faq','roadmap',...array_keys($worldPages)] as $item) {
        $path = $item==='home' ? $root : $link('public-'.$item);
        echo '<url><loc>',$esc($absolute($path)),'</loc></url>';
    }
    foreach ([FootballPortalRoutes::INDEX,FootballPortalRoutes::DATABASE] as $portal) {
        echo '<url><loc>',$esc($absolute($link($portal))),'</loc></url>';
    }
    foreach ($site->posts(false,'',false) as $item) {
        echo '<url><loc>',$esc($absolute($link('public-article',['artikel'=>$item['slug']]))),'</loc><lastmod>',gmdate('Y-m-d',(int) $item['publish_at']),'</lastmod></url>';
    }
    echo '</urlset>';
    return;
}
$registerMode = PublicWebsiteEnrollment::mode($site);
$registration = $registerMode==='inherit' ? PublicWebsiteService::url((string) getConfig('registration_url','')) : '';
if ($registration === '' && PublicWebsiteEnrollment::open($registerMode)) $registration = $link('register');
if ($registerMode==='waitlist') $registration = $link('public-interest');
$registerLabel = $registerMode==='waitlist' ? 'Interessentenliste' : 'Registrieren';
if ($section==='wish') {
    try {
        PublicWebsiteEnrollment::remember($site,(int) ($_POST['verein'] ?? 0));
        header('Location: '.$link('register'));
        return;
    } catch (Throwable $e) {
        $website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR,'Vereinsvormerkung',
            get_class($e)===RuntimeException::class?$e->getMessage():'Die Vereinsvormerkung konnte nicht gespeichert werden.'));
        $section = 'login';
    }
}
$betaClubIds = array_map('intval',$config['project']['beta_clubs'] ?? []);
$canWishForClub = static fn($clubId) => !in_array($registerMode,['beta','open_beta'],true) || in_array((int)$clubId,$betaClubIds,true);
$clubModes = ['direct'=>'Sofort verfügbar','application'=>'Bewerbung möglich','reserved'=>'Reserviert','locked'=>'Gesperrt','managed'=>'Manager vorhanden'];
$leagues = $clubs = $competitions = $stats = $posts = $seasons = [];
$seasonId = 0;
$dataError = false;
if (in_array($section, ['home','clubs','directory','results','stats'],true)) {
    try {
        $leagues = $site->leagues();
        $clubs = $site->clubs($leagues);
        if ($isGuest && in_array($registerMode,['beta','open_beta'],true)) {
            foreach ($clubs as &$candidate) {
                if (!$canWishForClub($candidate['team_id'])) $candidate['availability'] = 'locked';
            }
            unset($candidate);
        }
        if ($section==='directory' || $section==='clubs') {
            $vacancies = $clubs;
            $clubs = $world->directory($leagues,$vacancies);
            if ($section==='clubs') $clubs = array_values(array_filter($clubs,static fn($club)=>$club['availability']!=='managed'));
        }
        if (in_array($section,['home','world','results','stats'],true)) {
            $competitions = $site->competitions();
            $seasons = $world->seasons();
            $requestedSeason = max(0,(int) ($_GET['saison'] ?? 0));
            $seasonId = isset($seasons[$requestedSeason]) ? $requestedSeason : (int) (array_key_first($seasons) ?? 0);
        }
    } catch (Throwable $error) {
        $dataError = true;
        error_log('Public website game data: '.$error->getMessage());
    }
}
if ($section === 'home' || $section==='stats') {
    try {
        if ($leagues || !$dataError) {
            $stats = $site->stats($leagues,$competitions,$seasons[$seasonId] ?? []);
            $stats['matches'] = $world->completed($seasonId);
            $stats['free'] = count(array_filter($clubs,static fn($club)=>in_array($club['availability'],['direct','application'],true)));
            $stats['seasons'] = count($seasons);
            $stats['live'] = $world->live();
        }
    } catch (Throwable $error) {
        error_log('Public website statistics: '.$error->getMessage());
    }
}
if ($section === 'home') $posts = $site->posts(false,'',false,5);
if ($section === 'diary') $posts = $site->posts(false,'',false);
$post = null;
if ($section === 'article') {
    $slug = (string) $website->getRequestParameter('artikel');
    if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug) && strlen($slug)<=150) $post = $site->posts(false,$slug)[0] ?? null;
    if (!$post) http_response_code(404);
}
$projectName=getConfig('projectname');
$projectLogo=$asset('img/royal-matchday-logo.png');
$projectFavicon=getConfig('project_favicon','');
$labels = [
    'home'=>'Startseite','clubs'=>'Freie Vereine','world'=>'Football World','features'=>'Features','technology'=>'RMD Technology','diary'=>'Entwicklertagebuch',
    'article'=>$post['title'] ?? 'Beitrag nicht gefunden','community'=>'Community','faq'=>'Häufig gestellte Fragen','roadmap'=>'Roadmap',
    'login'=>'Anmelden','auth'=>$publicAuthTitle ?? $projectName,'directory'=>'Alle Vereine','results'=>'Spielplan und Ergebnisse',
    'stats'=>'Spielweltstatistiken','interest'=>'Interessentenliste',
];
$sectionTitle = $worldPages[$section] ?? $labels[$section];
$coverUrl = static function ($path) use ($asset,$presentationPreview) {
    require_once BASE_FOLDER.'/classes/services/PublicFeatureCenter.class.php';
    $path = PublicFeatureCenter::image((string) $path);
    if ($presentationPreview && preg_match('/^\?page=public-media&id=([1-9][0-9]*)$/D',$path,$match)) {
        return $asset('admin/index.php?site=public-website&preview_image='.$match[1]);
    }
    return $path ? $asset($path) : '';
};
$clubCard = static function ($club,$full=false) use ($esc,$link,$asset,$clubModes,$countryName,$number,$icon,$section) {
    $crest = basename((string) ($club['team_picture'] ?? ''));
    $clubLink = $link($section==='directory'?'public-directory':'public-clubs',['verein'=>$club['team_id']]);
    $mode = !$full && $club['availability']==='direct' ? 'Manager gesucht' : ($clubModes[$club['availability']] ?? 'Verfügbarkeit prüfen');
    ?>
    <a class="pw-club" href="<?= $esc($clubLink) ?>" <?= !$full ? 'data-domestic="'.(in_array(mb_strtolower(trim((string) $club['league_country'])),['de','deu','germany','deutschland'],true) ? '1' : '0').'"' : '' ?>>
        <?php if ($crest !== '' && is_file(BASE_FOLDER.'/uploads/club/'.$crest)): ?><img width="62" height="62" loading="lazy" src="<?= $esc($asset('uploads/club/'.rawurlencode(basename($crest)))) ?>" alt=""><?php else: ?><?= $icon('clubs') ?><?php endif ?>
        <strong><?= $esc($club['team_name']) ?></strong>
        <small><?= $full ? $esc($countryName($club['league_country'])).' · ' : '' ?><?= $esc($club['league_name']) ?></small>
        <span class="pw-pill <?= $esc($club['availability']) ?>"><?= $esc($mode) ?></span>
        <?php if ($full): ?><small><?= $number($club['squad_players']) ?> Spieler · <?= $number($club['squad_marketvalue']) ?> € Kaderwert<?php if (isset($club['table_rank'])): ?> · Platz <?= (int) $club['table_rank'] ?><?php endif ?></small><?php endif ?>
    </a>
    <?php
};
$mediaAttrs = static function ($path,bool $decorative=false) use ($site,$esc) {
    $data = preg_match('/^\\?page=public-media&id=([1-9][0-9]*)$/D',(string)$path,$m)?$site->mediaDetails((int)$m[1]):[];
    $alt = $decorative ? '' : (string) ($data['alt_text'] ?? '');
    $style = $data ? ' style="object-position:'.(int)$data['position_x'].'% '.(int)$data['position_y'].'%"' : '';
    return 'alt="'.$esc($alt).'"'.$style;
};
$loginForm = static function ($prefix) use ($esc,$link,$website,$registration,$registerLabel) {

    ?>
    <form action="<?= $esc($link('login')) ?>" method="post" class="pw-login-form">
        <input type="hidden" name="page" value="login"><input type="hidden" name="action" value="login">
        <input type="hidden" name="website_csrf" value="<?= $esc(PublicWebsiteEnrollment::token()) ?>">
        <label for="<?= $prefix ?>-identity">Benutzername oder E-Mail-Adresse</label>
        <input id="<?= $prefix ?>-identity" name="loginstr" type="text" autocapitalize="none" spellcheck="false" value="<?= $esc($website->getRequestParameter('loginstr')) ?>" autocomplete="username" required>
        <label for="<?= $prefix ?>-password">Passwort</label>
        <div class="pw-password"><input id="<?= $prefix ?>-password" name="loginpassword" type="password" maxlength="32" autocomplete="current-password" required>
            <button type="button" data-password="<?= $prefix ?>-password" aria-pressed="false">Anzeigen</button></div>
        <div class="pw-login-options"><label><input type="checkbox" name="rememberme" value="1"> Angemeldet bleiben</label>
            <?php if (getConfig('login_allow_sendingpassword')): ?><a href="<?= $esc($link('forgot-password')) ?>">Passwort vergessen?</a><?php endif ?></div>
        <button class="pw-button pw-primary" type="submit">Anmelden</button>
        <?php if ($registration): ?><a class="pw-button pw-light" href="<?= $esc($registration) ?>"><?= $esc($registerLabel) ?></a><?php endif ?>
    </form>
    <?php
};
$privacy = PublicWebsiteService::url((string) getConfig('privacypolicy_url'));
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $esc($sectionTitle.' · '.$projectName) ?></title>
    <?php
        $description = $guide['intro'] ?? $post['summary'] ?? ($section==='home' ? $config['home']['intro'] : $sectionTitle.' · '.$projectName);
        $canonical = $section==='home' ? $root : $link($section==='auth'?$pageId:$publicRoute,$post?['artikel'=>$post['slug']]:[]);
        if (in_array($section,['clubs','directory'],true) && (int) ($_GET['verein'] ?? 0)>0) {
            $canonical = $link($publicRoute,['verein'=>(int) $_GET['verein']]);
        }
        if ($section==='results') {
            $canonical = $link($publicRoute,array_filter(['liga'=>max(0,(int) ($_GET['liga'] ?? 0)),
                'wettbewerb'=>max(0,(int) ($_GET['wettbewerb'] ?? 0)),'saison'=>max(0,(int) ($_GET['saison'] ?? 0)),
                'zeitraum'=>($_GET['zeitraum'] ?? '')==='archiv'?'archiv':null,
                'seite'=>(int) ($_GET['seite'] ?? 0)>1?(int) $_GET['seite']:null]));
        }
        $socialCover = $coverUrl($post['cover'] ?? $config['home']['image']);
        ?>
    <meta name="description" content="<?= $esc($description) ?>">
    <?php if (in_array($section,['login','auth','interest'],true) || ($section==='article' && !$post)): ?><meta name="robots" content="noindex"><?php endif ?>
    <?php if (preg_match('~^https?://[^/]+~i',$origin)): ?>
        <link rel="canonical" href="<?= $esc($absolute($canonical)) ?>">
        <meta property="og:type" content="<?= $post?'article':'website' ?>">
        <meta property="og:title" content="<?= $esc($sectionTitle) ?>">
        <meta property="og:description" content="<?= $esc($description) ?>">
        <meta property="og:url" content="<?= $esc($absolute($canonical)) ?>">
        <?php if ($socialCover): ?><meta property="og:image" content="<?= $esc($absolute($socialCover)) ?>"><?php endif ?>
    <?php endif ?>
    <?php if ($projectFavicon): ?><link rel="icon" href="<?= $esc($projectFavicon) ?>"><?php endif ?>
    <link rel="sitemap" type="application/xml" href="<?= $esc($link('public-sitemap')) ?>">
    <link rel="stylesheet" href="<?= $esc($asset('css/public-website.css?v=13')) ?>">
    <?php if ($worldPage): ?>
        <link rel="stylesheet" href="<?= $esc($asset('css/public-world-guide.css?v=3')) ?>">
        <?php if (!empty($guide['calculator'])): ?><script src="<?= $esc($asset('js/public-world-guide.js?v=1')) ?>" defer></script><?php endif ?>
    <?php endif ?>

    <?php if ($playerEvolution): ?><link rel="stylesheet" href="<?= $esc($asset('css/public-player-evolution.css?v=1')) ?>"><script src="<?= $esc($asset('js/public-player-evolution.js?v=1')) ?>" defer></script><?php endif ?>
    <script src="<?= $esc($asset('js/public-website.js?v=4')) ?>" defer></script>
</head>
<body<?= $section==='auth' && $pageId==='help-center' ? ' class="pw-help-page"' : '' ?>>
<?php if ($presentationPreview): ?><div class="pw-preview-banner">Admin-Vorschau · <?= isset($previewKey)?'Feature-Entwurf':'Veröffentlichter Stand' ?></div><?php endif ?>
<a class="pw-skip" href="#inhalt">Zum Inhalt</a>
<header class="pw-header">
    <a class="pw-brand" href="<?= $esc($link('public-home')) ?>" aria-label="<?= $esc($projectName.', Startseite') ?>">
        <img src="<?= $esc($projectLogo) ?>" alt="<?= $esc($projectName) ?>" width="1536" height="512">
    </a>
    <button class="pw-menu pw-button" aria-label="Menü" type="button" aria-controls="pw-nav" aria-expanded="false">☰ <span>Menü</span></button>
    <nav id="pw-nav" class="pw-nav" aria-label="Hauptnavigation">
        <a<?= $section==='home' ? ' aria-current="page"' : '' ?> href="<?= $esc($link('public-home')) ?>">Startseite</a>
        <?php foreach ($config['navigation'] as $key=>$label): ?>
            <?php if ($key==='world'): ?>
                <details class="pw-dropdown">
                    <summary<?= $worldPage ? ' class="pw-current"' : '' ?>><?= $esc($label) ?></summary>
                    <div><?php foreach ($worldPages as $key=>$name): ?>
                        <a<?= $section===$key ? ' aria-current="page"' : '' ?> href="<?= $esc($link('public-'.$key)) ?>"><?= $esc($name) ?></a>
                    <?php endforeach ?>
                        <a href="<?= $esc($link(FootballPortalRoutes::INDEX)) ?>">Royal Football Index</a>
                        <a href="<?= $esc($link(FootballPortalRoutes::DATABASE)) ?>">Royal Football Database</a>
                    </div>
                </details>
            <?php else: ?><a<?= $key===$section ? ' aria-current="page"' : '' ?> href="<?= $esc($link('public-'.$key)) ?>"><?= $esc($label) ?></a><?php endif ?>
        <?php endforeach ?>
        <a<?= ($_GET['page'] ?? '') === 'help-center' ? ' aria-current="page"' : '' ?> href="<?= $esc($link('help-center')) ?>">Hilfe &amp; Kontakt</a>
    </nav>
    <div class="pw-nav-actions">
    <?php if ($isGuest): ?>
        <a class="pw-button pw-outline" data-login href="<?= $esc($link('login')) ?>">Anmelden</a>
        <?php if ($registration): ?><a class="pw-button pw-primary pw-register" href="<?= $esc($registration) ?>"><?= $icon('register') ?> <?= $esc($registerLabel) ?></a><?php endif ?>
    <?php else: ?><a class="pw-button pw-primary" href="<?= $esc($link('office')) ?>">Managerbüro</a><?php endif ?>
    </div>
</header>

<main id="inhalt">
<?php if ($section==='home'): ?>
    <?php $modules = array_values(array_diff($config['home']['modules'], ['world']));
    $options = $config['home']['module_options'] ?? [];
    $moduleValue = static fn($module,$key,$fallback) => ($options[$module][$key] ?? '') ?: $fallback;
    $top = array_values(array_intersect(['hero','project','stats','clubs','news','features'],$modules));
    $defaultTop = array_slice($modules,0,count($top))===$top;
    $newsWithRoadmap = in_array('news',$modules,true) && in_array('roadmap',$modules,true);
    if ($newsWithRoadmap) {
        $first = min(array_search('news',$modules,true),array_search('roadmap',$modules,true));
        $modules = array_values(array_diff($modules,['news','roadmap']));
        array_splice($modules,$first,0,['news']);
    }
    ?>
    <div class="pw-container pw-home <?= $defaultTop ? 'pw-home-default' : 'pw-home-custom' ?>">
    <div class="pw-home-grid<?= $defaultTop && !$newsWithRoadmap ? ' pw-home-tiles' : '' ?>">
    <?php foreach ($modules as $module): ?>
    <?php if ($module==='hero'): ?>
    <?php $hero = $coverUrl($config['home']['image']) ?: $asset('img/stadium-bg.webp'); ?>
    <section class="pw-hero pw-home-wide">
        <img class="pw-hero-photo" src="<?= $esc($hero) ?>" <?= $mediaAttrs($config['home']['image'],true) ?> fetchpriority="high">
        <div class="pw-hero-copy">
            <p class="pw-eyebrow"><?= $esc($config['home']['eyebrow']) ?></p>
            <h1><?= nl2br($esc($moduleValue('hero','title',$config['home']['headline'])),false) ?></h1>
            <p><?= $esc($moduleValue('hero','description',$config['home']['intro'])) ?></p>

            <div class="pw-hero-actions">
                <?php if ($isGuest && $registration): ?><a class="pw-button pw-primary" href="<?= $esc($registration) ?>"><?= $icon('game') ?> <?= $registerMode==='waitlist'?'Jetzt vormerken':'Jetzt kostenlos mitspielen' ?></a><?php endif ?>
                <a class="pw-button pw-light" href="<?= $esc($link('public-clubs')) ?>"><?= $icon('clubs') ?> Freie Vereine entdecken</a>
            </div>
        </div>
    </section>
    <?php elseif ($module==='project'): ?>
        <?php if ($config['project']['status'] || $config['project']['launch']): ?>
        <section class="pw-panel pw-home-wide pw-project-summary">
            <h2><?= $esc($moduleValue('project','title',$config['project']['status'] ?: 'Projektstatus')) ?></h2>
            <?php if ($config['project']['launch']): ?><p>Geplanter Start: <?= $esc($config['project']['launch']) ?></p><?php endif ?>
            <?php if ($description=$moduleValue('project','description','')): ?><p><?= $esc($description) ?></p><?php endif ?>
        </section>
        <?php endif ?>
    <?php elseif ($module==='stats'): ?>
        <?php if ($stats && $config['stats']): ?><section class="pw-stats pw-home-wide" aria-label="<?= $esc($moduleValue('stats','title','Spielwelt in Zahlen')) ?>">
            <?php if ($description=$moduleValue('stats','description','')): ?><p class="pw-stats-description"><?= $esc($description) ?></p><?php endif ?>
            <?php foreach (array_slice($config['stats'],0,(int)$moduleValue('stats','limit',count($config['stats'])),true) as $key=>$label): if (!isset($stats[$key])) continue; ?>
                <div class="pw-stat"><?= $icon($key) ?><div><strong><?= $number($stats[$key]) ?><?php if ($key==='online' && $stats[$key]>0): ?><span class="pw-online"></span><?php endif ?></strong><span><?= $esc($label) ?></span></div></div>
            <?php endforeach ?>
        </section><?php endif ?>
            <?php elseif ($module==='clubs'): ?>
            <section class="pw-panel pw-home-clubs">
                <div class="pw-panel-head"><h2><?= $icon('clubs') ?> <?= $esc($moduleValue('clubs','title','Freie Vereine')) ?> <span>– <?= $esc($moduleValue('clubs','description','Übernimm deinen Wunschverein')) ?></span></h2><a href="<?= $esc($link('public-clubs')) ?>">Alle freien Vereine →</a></div>
                <?php $available = array_values(array_filter($clubs,static fn($club) => in_array($club['availability'],['direct','application'],true))); ?>
                <?php if ($available): ?>
                <div class="pw-carousel-filters" role="group" aria-label="Vereine nach Region filtern" hidden>
                    <button type="button" data-club-filter="all" aria-pressed="true">Alle</button>
                    <button type="button" data-club-filter="1" aria-pressed="false">Deutschland</button>
                    <button type="button" data-club-filter="0" aria-pressed="false">International</button>
                </div>
                <div class="pw-carousel">
                    <button type="button" data-carousel="-1" aria-label="Vorherige Vereine">‹</button>
                    <div class="pw-carousel-track" tabindex="0" aria-label="Verfügbare Vereine">
                    <?php foreach (array_slice($available,0,(int) $moduleValue('clubs','limit',24)) as $club) $clubCard($club); ?>
                    </div>
                    <button type="button" data-carousel="1" aria-label="Weitere Vereine">›</button>
                </div>
                <p class="pw-empty" data-carousel-empty hidden>Für diese Region sind derzeit keine Vereine ausgeschrieben.</p>
                <?php else: ?><p class="pw-empty"><?= $dataError ? 'Vereinsdaten sind gerade nicht verfügbar.' : 'Derzeit sind keine Vereine zur Übernahme ausgeschrieben.' ?></p><?php endif ?>
            </section>
            <?php elseif ($module==='news'): ?>
            <?php if ($newsWithRoadmap): ?><div class="pw-home-project-updates"><?php endif ?>
            <section class="pw-panel pw-home-news">
                <div class="pw-panel-head"><h2><?= $icon('diary') ?> <?= $esc($moduleValue('news','title','Aktuelle Projektneuigkeiten')) ?></h2><a href="<?= $esc($link('public-diary')) ?>">Alle Beiträge →</a></div>
                <?php if ($description=$moduleValue('news','description','')): ?><p class="pw-module-description"><?= $esc($description) ?></p><?php endif ?>
                <?php
                $featured = null;
                foreach ($posts as $item) { if ($item['featured']) { $featured = $item; break; } }
                $featured ??= $posts[0] ?? null;
                ?>
                <?php if ($featured): ?>
                    <a class="pw-lead" href="<?= $esc($link('public-article',['artikel'=>$featured['slug']])) ?>">
                        <?php if ($img=$coverUrl($featured['cover'])): ?><img src="<?= $esc($img) ?>" loading="lazy" <?= $mediaAttrs($featured['cover'],true) ?>><?php endif ?>
                        <span><small><?= $esc($featured['category']) ?></small><strong><?= $esc($featured['title']) ?></strong><span><?= $esc($featured['summary']) ?></span></span>
                    </a>
                    <?php $more = array_filter($posts,static fn($item)=>$item['id']!==$featured['id']); foreach (array_slice($more,0,min(4,(int)$moduleValue('news','limit',4))) as $item): ?>
                        <a class="pw-news-row" href="<?= $esc($link('public-article',['artikel'=>$item['slug']])) ?>">
                            <?php if ($img=$coverUrl($item['cover'])): ?><img src="<?= $esc($img) ?>" loading="lazy" alt=""><?php endif ?>
                            <span><strong><?= $esc($item['title']) ?></strong><small><?= $esc($item['summary']) ?></small></span><b aria-hidden="true">›</b>
                        </a>
                    <?php endforeach ?>
                <?php else: ?><p class="pw-empty">Projektbeiträge erscheinen hier nach der Veröffentlichung.</p><?php endif ?>
            </section>
            <?php if ($newsWithRoadmap):
                $module='roadmap';
                require BASE_FOLDER.'/content/public-website-home-info.php';
            ?></div><?php endif ?>
            <?php elseif ($module==='features'): ?>
            <section class="pw-panel pw-home-features">
                <div class="pw-panel-head"><h2><?= $icon('features') ?> <?= $esc($moduleValue('features','title','Was erwartet dich bei '.$projectName.'?')) ?></h2></div>
                <?php if ($description=$moduleValue('features','description','')): ?><p class="pw-module-description"><?= $esc($description) ?></p><?php endif ?>
                <div class="pw-feature-strip">
                <?php foreach (array_slice($projectFeatures,0,min(6,(int)$moduleValue('features','limit',6))) as $key=>$feature): ?>
                    <a href="<?= $esc($link('public-features').'#'.$key) ?>"><?= $icon($feature['icon']) ?><strong><?= $esc($feature['title']) ?></strong><small><?= $esc($feature['summary']) ?></small></a>
                <?php endforeach ?>
                </div>
            </section>
            <?php elseif (in_array($module,['roadmap','faq','community','interest'],true)): ?>
                <?php require BASE_FOLDER.'/content/public-website-home-info.php'; ?>
            <?php endif ?>
        <?php endforeach ?>
        </div>
    </div>
<?php elseif ($playerEvolution): ?>
    <?php require BASE_FOLDER.'/content/public-player-evolution.php'; ?>
<?php elseif ($worldGuide): ?>
    <?php require BASE_FOLDER.'/content/public-world-guide.php'; ?>
<?php else: ?>
<div class="pw-container pw-subpage<?= $worldPage?' pw-world-wide':'' ?>">
    <?php if (!in_array($section,['article','login','auth','features'],true)): ?>
        <header class="pw-page-title"><a href="<?= $esc($link('public-home')) ?>">Startseite</a><h1><?= $esc($sectionTitle) ?></h1></header>
    <?php endif ?>
    <?php require BASE_FOLDER.'/content/public-website-pages.php'; ?>
</div>
<?php endif ?>
</main>

<footer class="pw-footer">
    <div class="pw-footer-grid pw-container">
        <div><strong>Konzept Fußball Manager</strong><p>Online-Fußballmanager</p></div>
        <div><strong>Projekt</strong><a href="<?= $esc($link('public-features')) ?>">Features</a><a href="<?= $esc($link('public-diary')) ?>">Entwicklertagebuch</a><a href="<?= $esc($link('public-roadmap')) ?>">Roadmap</a></div>
        <div><strong>Community</strong><a href="<?= $esc($link('public-community')) ?>">Community</a><a href="<?= $esc($link('public-faq')) ?>">FAQ</a><a href="<?= $esc($link('help-center',['view'=>'contact'])) ?>">Hilfe &amp; Kontakt</a></div>
        <div><strong>Rechtliches</strong><a href="<?= $esc($link('imprint')) ?>">Impressum</a><?php if ($privacy): ?><a href="<?= $esc($privacy) ?>">Datenschutz</a><?php endif ?><a href="<?= $esc($link('termsandconditions')) ?>">Nutzungsbedingungen</a><?php if ($config['links']['rules']): ?><a href="<?= $esc($config['links']['rules']) ?>">Regelwerk</a><?php endif ?></div>
    </div>
    <div class="pw-footer-bottom pw-container"><span>© <?= date('Y') ?> <?= $esc($projectName) ?></span><?php if ($config['project']['version']): ?><span>Version <?= $esc($config['project']['version']) ?></span><?php endif ?></div>
</footer>
<?php if ($isGuest && $section!=='login'): ?>
<dialog class="pw-dialog" id="pw-login" aria-labelledby="pw-dialog-title">
    <button type="button" class="pw-close" data-dialog-close aria-label="Anmeldefenster schließen">×</button>
    <h2 id="pw-dialog-title">Willkommen zurück</h2>
    <p>Melde dich an und übernimm wieder deinen Verein.</p>
    <?php $loginForm('dialog'); ?>
    <a class="pw-login-page-link" href="<?= $esc($link('login')) ?>">Zur Anmeldeseite →</a>
</dialog>
<?php endif ?>
</body>
</html>

