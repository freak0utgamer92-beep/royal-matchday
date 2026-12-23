<?php
if (!defined('BASE_FOLDER')) exit;
require_once BASE_FOLDER.'/classes/services/LeagueReputationService.class.php';
$cycles = [];
$rankings = [];
$requestedCycle = 0;
try {
    if (LeagueReputationService::ready($db)) {
        $cycles = RmdSpotlightService::query($db,'SELECT DISTINCT C.id,C.name FROM season_cycle C
            JOIN rmd_league_reputation_snapshot W ON W.cycle_id=C.id ORDER BY C.id DESC',[]);
        $cycleOptions = array_column($cycles,null,'id');
        $requestedCycle = isset($cycleOptions[(int)($_GET['ranglisten_saison'] ?? 0)]) ? (int)$_GET['ranglisten_saison'] : 0;
        $leagueById = array_column($leagues,null,'id');
        $visible = array_fill_keys(array_keys($leagueById),true);
        $rankings = array_values(array_filter(LeagueReputationService::ranking($db,$requestedCycle),
            static fn($row)=>isset($visible[$row['league_id']])));
    }
} catch (Throwable $e) {
    error_log('Ligareputation: '.$e->getMessage());
}
?>
<link rel="stylesheet" href="<?= $esc($asset('css/rmd-technology.css?v=1')) ?>">
<section class="rt-card rt-ranking" id="ligareputation">
    <h2 class="rt-bar">Internationale Ligareputation</h2>
    <div class="rt-body">
        <p><a href="<?= $esc($link('public-technology',['technologie'=>'worlddynamics']).'#technology-detail') ?>">Powered by RMD WorldDynamics</a></p>
        <?php if ($cycles): ?>
            <form method="get" action="<?= $esc($root) ?>#ligareputation" class="rt-actions">
                <input type="hidden" name="page" value="public-world">
                <label>Saisonstand <select name="ranglisten_saison">
                    <option value="0">Letzter verfügbarer Stand</option>
                    <?php foreach ($cycles as $cycle): ?><option value="<?= (int)$cycle['id'] ?>"<?= (int)$cycle['id']===$requestedCycle?' selected':'' ?>><?= $esc($cycle['name']) ?></option><?php endforeach ?>
                </select></label><button class="pw-button pw-light" type="submit">Anzeigen</button>
            </form>
        <?php endif ?>
        <?php if (!$rankings): ?><p>Für die öffentlich sichtbaren Ligen sind derzeit keine Wertungen verfügbar.</p><?php else: ?>
        <ol class="rt-ranking-list">
            <?php foreach ($rankings as $row): ?>
                <li><div><?= $flag((string)($leagueById[$row['league_id']]['land'] ?? ''),strtolower($row['country_code'])) ?><a href="<?= $esc($link('public-results',['liga'=>$row['league_id']])) ?>"><?= $esc($row['league_name']) ?></a>
                    <small><?= $esc($countryName($leagueById[$row['league_id']]['land'] ?? $row['country_code'])) ?>
                        · <?= $esc($row['classification']) ?><?= empty($row['cycle_id'])?' · Startwert':'' ?></small>
                </div><strong><?= number_format((float)$row['score'],2,',','.') ?></strong></li>
            <?php endforeach ?>
        </ol>
        <?php endif ?>
    </div>
</section>
