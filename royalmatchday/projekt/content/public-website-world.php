<?php
if (!defined('BASE_FOLDER')) exit;
$league = array_column($leagues,null,'id')[(int) ($_GET['liga'] ?? 0)] ?? null;
$competition = array_column($competitions,null,'id')[(int) ($_GET['wettbewerb'] ?? 0)] ?? null;
$fixtures = $winners = $participants = $tables = [];
$pagination = ['page'=>1,'pages'=>1,'total'=>0];
$archive = ($_GET['zeitraum'] ?? '')==='archiv';
$recent = !$league && !$competition && !$archive;
if (((int) ($_GET['liga'] ?? 0)>0 && !$league) || ((int) ($_GET['wettbewerb'] ?? 0)>0 && !$competition)) {
    http_response_code(404);
    echo '<p class="pw-panel pw-empty">Dieser Wettbewerb ist nicht öffentlich verfügbar.</p>';
    return;
}
try {
    $leagueId = (int) ($league['id'] ?? 0);
    $cupName = (string) ($competition['name'] ?? '');
    $filterSeason = $recent ? 0 : $seasonId;
    $pagination = $world->fixturePage($filterSeason,$leagueId,$cupName,$recent,max(1,(int) ($_GET['seite'] ?? 1)));
    $fixtures = $pagination['rows'];
    if ($league || $competition) {
        [$participants,$tables] = PublicWebsiteWorld::standings($world->standingsFixtures($seasonId,$leagueId,$cupName),(bool) $competition);
        $winners = $world->winners($league,$competition);
    }
} catch (Throwable $e) {
    $dataError = true;
    error_log('Public competition data: '.$e->getMessage());
}
$resultParams = array_filter(['liga'=>$league['id'] ?? null,'wettbewerb'=>$competition['id'] ?? null,
    'saison'=>$recent ? null : $seasonId,'zeitraum'=>$archive && !$league && !$competition ? 'archiv' : null]);
$pageUrl = static fn(int $page) => $link('public-results',$resultParams+($page>1?['seite'=>$page]:[])).'#ergebnisliste';
?>
<section class="pw-panel pw-block">

    <h2 class="pw-world-label"><?php if ($league): ?><?= $logoMark($logoUpload('league',$league['logo']),'competitions') ?>
        <?php elseif ($competition): ?><?= $logoMark($competitionLogo($competition['name'],$competition['logo']),'competitions') ?><?php endif ?>
        <?= $esc($league['name'] ?? $competition['name'] ?? 'Ergebnisse der Spielwelt') ?></h2>
    <?php if ($league): ?>
        <?php
        require_once BASE_FOLDER.'/classes/services/LeagueReputationService.class.php';
        try { $leagueRating = array_column(LeagueReputationService::ranking($db),null,'league_id')[$leagueId] ?? null; }
        catch (Throwable $e) { $leagueRating = null; }
        ?>
        <?php if ($leagueRating): ?><p><a href="<?= $esc($link('public-world',['section'=>'competitions','liga'=>$leagueId]).'#ligareputation') ?>">Ligareputation</a>
            <?= number_format((float)$leagueRating['score'],2,',','.') ?> · <?= $esc($leagueRating['classification']) ?></p><?php endif ?>
    <?php endif ?>
    <?php if (!$league && !$competition): ?>
        <nav class="pw-result-period" aria-label="Zeitraum der Ergebnisse">
            <a class="pw-button <?= $recent?'pw-primary':'pw-light' ?>" href="<?= $esc($link('public-results')) ?>" <?= $recent?'aria-current="page"':'' ?>>Letzte 24 Stunden</a>
            <a class="pw-button <?= $archive?'pw-primary':'pw-light' ?>" href="<?= $esc($link('public-results',['zeitraum'=>'archiv'])) ?>" <?= $archive?'aria-current="page"':'' ?>>Ergebnisarchiv</a>
        </nav>
    <?php endif ?>
    <?php if (!$recent && $seasons): ?><form method="get" action="<?= $esc($root) ?>" class="pw-season-filter">
        <input type="hidden" name="page" value="public-results">
        <?php if ($league): ?><input type="hidden" name="liga" value="<?= (int) $league['id'] ?>"><?php endif ?>
        <?php if ($competition): ?><input type="hidden" name="wettbewerb" value="<?= (int) $competition['id'] ?>"><?php endif ?>
        <?php if ($archive && !$league && !$competition): ?><input type="hidden" name="zeitraum" value="archiv"><?php endif ?>
        <label>Saison <select name="saison">
            <?php foreach ($seasons as $season): ?><option value="<?= (int) $season['id'] ?>" <?= $seasonId===(int) $season['id']?'selected':'' ?>><?= $esc($season['name']) ?></option><?php endforeach ?>
        </select></label> <button class="pw-button pw-light">Anzeigen</button>
    </form><?php endif ?>
    <?php if ($league || $competition): ?>
        <?php if ($participants): ?><details class="pw-accordion"><summary>Teilnehmer (<?= count($participants) ?>)</summary>
            <ul class="pw-participants">
                <?php foreach ($participants as $id=>$name): ?><li><a href="<?= $esc($link('public-directory',['verein'=>$id])) ?>"><?= $esc($name) ?></a></li><?php endforeach ?>
            </ul></details><?php endif ?>
        <?php foreach ($tables as $group=>$table): ?>
            <h3><?= $group===''?'Tabelle':$esc($group) ?></h3>
            <div class="pw-table-scroll"><table class="pw-results-table"><thead><tr><th>Platz</th><th>Verein</th><th>Spiele</th><th>Tore</th><th>Punkte</th></tr></thead><tbody>
            <?php foreach ($table as $i=>$row): ?><tr><td><?= $i+1 ?></td><td><?= $esc($row['name']) ?></td><td><?= $row['games'] ?></td><td><?= $row['gf'] ?>:<?= $row['ga'] ?></td><td><?= $row['points'] ?></td></tr><?php endforeach ?>
            </tbody></table></div>
        <?php endforeach ?>
        <h3>Spielplan und Ergebnisse</h3>
    <?php endif ?>
    <div id="ergebnisliste">
    <?php if ($fixtures): ?><div class="pw-table-scroll"><table class="pw-results-table pw-fixtures"><thead><tr><th>Datum</th><th>Wettbewerb / Runde</th><th>Heim</th><th>Gast</th><th>Ergebnis</th></tr></thead><tbody>
    <?php foreach ($fixtures as $game):
        $name = match($game['spieltyp']) {
            'Ligaspiel' => $game['league_name'] ?: 'Ligaspiel',
            'Pokalspiel' => $game['pokalname'] ?: 'Pokalspiel',
            'Freundschaft' => $game['pokalname'] ?: 'Freundschaftsspiel',
            default => $game['spieltyp'] ?: 'Spiel',
        };
        $badge = match($game['spieltyp']) {
            'Ligaspiel' => $logoUpload('league',$game['league_logo']),
            'Pokalspiel', 'Freundschaft' => $competitionLogo($name,$game['cup_logo']),
            default => '',
        };
        $round = $game['pokalrunde'] ?: ($game['spieltag'] ? $game['spieltag'].'. Spieltag' : '');
        ?>
        <tr>
            <td class="pw-fixture-date"><?= $esc(date('d.m.Y H:i',(int) $game['datum'])) ?></td>
            <td><span class="pw-world-label"><?= $logoMark($badge,$game['spieltyp']==='Freundschaft'?'matches':'competitions') ?>
                <span><strong><?= $esc($name) ?></strong><?php if ($round): ?><small class="pw-fixture-round"><?= $esc($round) ?></small><?php endif ?></span>
            </span></td>
            <td><span class="pw-world-label"><?= $logoMark($logoUpload('club',$game['home_logo']),'clubs') ?><?= $esc($game['home_name']) ?></span></td>
            <td><span class="pw-world-label"><?= $logoMark($logoUpload('club',$game['guest_logo']),'clubs') ?><?= $esc($game['guest_name']) ?></span></td>
            <td><strong><?= (int) $game['berechnet']===1 ? (int) $game['home_tore'].':'.(int) $game['gast_tore'] : 'Offen' ?></strong></td>
        </tr>
    <?php endforeach ?></tbody></table></div>
    <nav class="pw-result-pages" aria-label="Ergebnisseiten">
        <span><?= $number($pagination['total']) ?> <?= $pagination['total']===1?'Spiel':'Spiele' ?> · Seite <?= $pagination['page'] ?> von <?= $pagination['pages'] ?></span>
        <?php if ($pagination['page']>1): ?><a class="pw-button pw-light" rel="prev" href="<?= $esc($pageUrl($pagination['page']-1)) ?>">← Zurück</a><?php endif ?>
        <?php if ($pagination['page']<$pagination['pages']): ?><a class="pw-button pw-light" rel="next" href="<?= $esc($pageUrl($pagination['page']+1)) ?>">Weiter →</a><?php endif ?>
    </nav>
    <?php else: ?><p><?= $dataError?'Spieldaten sind gerade nicht verfügbar.':($recent?'In den letzten 24 Stunden liegen keine Ergebnisse vor.':'Für diese Auswahl liegen noch keine Spiele vor.') ?></p><?php endif ?>
    </div>
    <?php if ($winners): ?><h3>Bisherige Titelträger</h3><ul>
        <?php foreach ($winners as $winner): ?><li><?= $esc($winner['season']) ?> · <?= $esc($winner['winner']) ?></li><?php endforeach ?>
    </ul><?php endif ?>
</section>

