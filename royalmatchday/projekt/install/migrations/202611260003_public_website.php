<?php
return static function (DbConnection $db): void {
    $statements = [
        "CREATE TABLE IF NOT EXISTS public_site_settings (
            section VARCHAR(32) NOT NULL PRIMARY KEY,
            content LONGTEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS public_site_posts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(150) NOT NULL UNIQUE,
            title VARCHAR(200) NOT NULL,
            category VARCHAR(40) NOT NULL,
            author VARCHAR(100) NOT NULL,
            summary VARCHAR(500) NOT NULL,
            body MEDIUMTEXT NOT NULL,
            cover VARCHAR(500) NOT NULL DEFAULT '',
            status ENUM('draft','scheduled','published') NOT NULL DEFAULT 'draft',
            visibility ENUM('public','private') NOT NULL DEFAULT 'public',
            publish_at INT UNSIGNED NOT NULL DEFAULT 0,
            featured TINYINT(1) NOT NULL DEFAULT 0,
            INDEX public_site_post_feed (visibility, status, publish_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS public_site_media (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            category VARCHAR(40) NOT NULL,
            image MEDIUMBLOB NOT NULL,
            public TINYINT(1) NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ];
    foreach ($statements as $statement) {
        if (!$db->connection->query($statement)) {
            throw new RuntimeException($db->connection->error);
        }
    }
    require_once BASE_FOLDER.'/classes/services/PublicWebsiteService.class.php';
    $service = new PublicWebsiteService($db,null);
    $wix = 'https://konzeptfussballman.wixsite.com/konzept-fussball-man/beitrag/';
    $articles = [
        ['spielerentwicklung-11-1','Vom Jugendtalent zur Fußballlegende','Wie sich die Entwicklung eines Spielers über mehrere Saisons verfolgen lässt.',
            'Die vorgestellte Spielerentwicklung gibt Managern Anlass, bei der Kaderplanung auch auf das langfristige Potenzial zu achten.',
            'img/campus-center/academy.webp','11-1--vom-jugendtalent-zur-fu%C3%9Fballlegende-so-funktioniert-unsere-neue-spielerentwicklung',1795616133,1],
        ['trainingszentrale-10','Ein Blick in die Trainingszentrale','Wie taktische Vorgaben und die Arbeit auf dem Trainingsplatz zusammenhängen.',
            'Der Beitrag stellt den Trainingsalltag aus Managersicht vor und erklärt, warum ein Spielplan auf dem Platz vorbereitet werden muss.',
            'img/campus-center/training-3.webp','10--trainingszentrale-was-bringt-die-beste-taktik-ohne-training',1795189732,0],
        ['taktische-spielanalyse-9','Taktische Spielanalyse 2.0','Welche Hinweise Manager aus dem Spielverlauf für ihre Taktik ableiten können.',
            'Das Entwicklertagebuch stellt die taktische Auswertung eines Spiels vor. Sie hilft dabei, die Leistung einer Mannschaft über das Ergebnis hinaus einzuordnen.',
            'img/campus-center/analysis.webp','9--taktische-spielanalyse-2-0-was-passiert-wirklich-auf-dem-platz',1795039148,0],
    ];
    foreach ($articles as [$slug,$title,$summary,$text,$cover,$source,$published,$featured]) {
        $body = '<p>'.PublicWebsiteService::escape($text).'</p><p><a href="'.$wix.$source.'">Originalbeitrag im bisherigen Entwicklertagebuch lesen</a></p>';
        $service->execute("INSERT INTO public_site_posts (slug,title,category,author,summary,body,cover,status,publish_at,featured)
            VALUES (?,?,'Entwicklertagebuch','Konzept FM',?,?,?,'published',?,?) ON DUPLICATE KEY UPDATE id=id",
            [$slug,$title,$summary,$body,$cover,$published,$featured]);
    }
};

