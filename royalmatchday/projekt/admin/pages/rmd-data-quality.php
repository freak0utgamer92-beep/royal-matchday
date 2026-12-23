<?php

if (empty($admin['r_admin'])) {
    http_response_code(403);
    return;
}
require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
$query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
$checks = [
    'Lücken im Spielplan'=>['Spielbetrieb', "SELECT M.id,CONCAT_WS(' – ',H.name,G.name) AS label
        FROM spiel M LEFT JOIN verein H ON H.id=M.home_verein LEFT JOIN verein G ON G.id=M.gast_verein
        WHERE M.berechnet='0' AND M.spieltyp='Ligaspiel'
        AND (H.id IS NULL OR G.id IS NULL OR M.home_verein=M.gast_verein OR M.datum<=0)
        ORDER BY M.id LIMIT 50",
        'index.php?site=manage&entity=match&show=edit&id='],
    'Aktive Ligavereine ohne Wappen'=>['Vereinsdaten', "SELECT V.id,V.name AS label FROM verein V
        JOIN liga L ON L.id=V.liga_id AND L.is_reserve=0 WHERE V.status='1' AND V.is_reserve=0 AND V.nationalteam='0'
        AND TRIM(COALESCE(V.bild,''))='' ORDER BY V.name,V.id LIMIT 50",
        'index.php?site=manage&entity=club&show=edit&id='],
    'Mehrfach verwendete Transfermarkt-Spieler-ID'=>['Externe Zuordnung', "SELECT P.id,
        CONCAT_WS(' · ',CONCAT_WS(' ',P.vorname,P.nachname),CONCAT('Transfermarkt #',P.transfermarkt_player_id)) AS label
        FROM spieler P JOIN (SELECT transfermarkt_player_id FROM spieler WHERE transfermarkt_player_id>0
        GROUP BY transfermarkt_player_id HAVING COUNT(*)>1) D ON D.transfermarkt_player_id=P.transfermarkt_player_id
        ORDER BY P.transfermarkt_player_id,P.id LIMIT 50",
        'index.php?site=manage&entity=player&show=edit&id='],
];
?>
<h1>Datenqualitätszentrum</h1>
<?php foreach ($checks as $title=>[$area,$sql,$url]): ?>
    <section class="ac-settings-card">
        <h2><?=acEsc($title)?></h2>
        <?php try { $rows = $query($sql); } catch (Throwable $error) {
            error_log('RMD data quality: '.$error->getMessage());
            echo '<p>Diese Prüfung ist mit dem aktuellen Datenbankschema nicht verfügbar.</p></section>';
            continue;
        } ?>
        <p><?=acEsc($area)?> · <?=count($rows)===50?'Erste 50 Treffer':(count($rows).' Treffer')?></p>
        <?php if ($rows): ?><ul><?php foreach ($rows as $item): ?>
            <li><a href="<?=acEsc($url.$item['id'])?>"><?=acEsc($item['label'] ?: '#'.$item['id'])?></a></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
<?php endforeach; ?>
<p><a href="?site=import-governance">Import-Konflikte und Zuordnungen</a> ·
    <a href="?site=season-game-diagnostics">Saison- und Wettbewerbsdiagnose</a></p>
