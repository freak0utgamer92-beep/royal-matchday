<?php
$ccTitles = ['venues'=>'Finalstadien'];
$ccCurrentGroup = $view === 'venues' ? 'Wettbewerbsverwaltung' : 'Übersicht';
foreach ($ccGroups as $group => [, $pages]) {
    $ccTitles += $pages;
    if (isset($pages[$view])) $ccCurrentGroup = $group;
}
$ccParams = $ccCycle ? ['cycle'=>$ccCycle] : [];
?>
<link rel="stylesheet" href="css/competition-center.css?v=<?= (int)filemtime(__DIR__.'/../css/competition-center.css') ?>">
<script src="js/competition-center.js?v=<?= (int)filemtime(__DIR__.'/../js/competition-center.js') ?>" defer></script>
<div class="cc-center">
    <?php if ($view !== 'overview'): ?>
        <p class="cc-breadcrumb"><a href="<?= escapeOutput($ccUrl('overview',$ccParams)) ?>">Competition Center</a>
            <span aria-hidden="true"> › </span><?= escapeOutput($ccTitles[$view]) ?></p>
    <?php endif ?>
    <header class="cc-head">
        <div class="cc-title">
            <span class="cc-title-mark"><?= acIcon('cup') ?></span>
            <div>
                <h1><?= escapeOutput($view === 'overview' ? 'Competition Center' : $ccTitles[$view]) ?></h1>
                <?php if ($view === 'overview'): ?><p class="cc-muted">Wettbewerbe, Saisonvorbereitung und Finanzen</p><?php endif ?>
            </div>
        </div>
        <div class="cc-actions">
            <?php if ($ccCycles): ?>
            <form method="get" class="cc-actions">
                <input type="hidden" name="site" value="competition-management">
                <input type="hidden" name="view" value="<?= escapeOutput($view) ?>">
                <label for="cc-cycle">Saison</label>
                <select id="cc-cycle" name="cycle">
                    <?php foreach ($ccCycles as $id=>$row): ?><option value="<?= (int)$id ?>"<?= (int)$id === $ccCycle ? ' selected' : '' ?>><?= escapeOutput($row['name']) ?></option><?php endforeach ?>
                </select>
                <button class="cc-button cc-secondary" type="submit">Anzeigen</button>
            </form>
            <?php endif ?>
            <?php if ($view === 'overview'): ?><a class="cc-button" href="<?= escapeOutput($ccUrl('readiness',$ccParams)) ?>">Saisonbereitschaft prüfen</a><?php endif ?>
        </div>
    </header>
    <nav class="cc-nav" aria-label="Competition Center">
        <div class="cc-nav-categories">
            <?php foreach ($ccGroups as $group=>[$icon,$pages]):
                $allowed = array_filter(array_keys($pages),$ccCan);
                if (!$allowed) continue; ?>
                <a class="<?= $group === $ccCurrentGroup ? 'cc-current' : '' ?>" href="<?= escapeOutput($ccUrl(reset($allowed),$ccParams)) ?>">
                    <?= acIcon($icon) ?><?= escapeOutput($group) ?>
                </a>
            <?php endforeach ?>
        </div>
        <div class="cc-nav-pages" aria-label="<?= escapeOutput($ccCurrentGroup) ?>">
            <?php foreach ($ccGroups[$ccCurrentGroup][1] as $target=>$title): if (!$ccCan($target)) continue; ?>
                <a <?= $target === $view ? 'class="cc-current" aria-current="page"' : '' ?> href="<?= escapeOutput($ccUrl($target,$ccParams)) ?>"><?= escapeOutput($title) ?></a>
            <?php endforeach ?>
        </div>
    </nav>

