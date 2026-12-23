<?php
if (!defined('BASE_FOLDER')) exit;
$info = [
    'roadmap'=>['Unser Weg zum Anpfiff','Vollständige Roadmap'],
    'faq'=>['Häufig gestellte Fragen','Alle Fragen'],
    'community'=>['Von der Community. Für die Community.','Zur Community'],
    'interest'=>['Projektupdates erhalten','Zur Interessentenliste'],
][$module];
$limit = max(1,(int) $moduleValue($module,'limit',3));
?>
<section class="pw-panel <?= $module==='roadmap'?'pw-home-roadmap':'pw-home-wide pw-block' ?> <?= $module==='community'?'pw-dark':'' ?>">
    <div class="<?= $module==='roadmap'?'pw-panel-head':'pw-section-title' ?>"><h2><?= $esc($moduleValue($module,'title',$info[0])) ?></h2>
        <a class="<?= $module==='roadmap'?'':'pw-button pw-light' ?>" href="<?= $esc($link('public-'.$module)) ?>"><?= $esc($info[1]) ?> →</a></div>
    <?php if ($about=$moduleValue($module,'description','')): ?><p><?= $esc($about) ?></p><?php endif ?>
    <?php if ($module==='roadmap'): ?>
        <div class="pw-roadmap-highlight-grid">
        <?php foreach (PublicWebsiteRoadmap::highlights($publishedRoadmap) as $group=>$items): ?>
            <section class="pw-roadmap-highlight" data-stage="<?= $esc($group) ?>">
                <h3><?= $esc(['complete'=>'Zuletzt umgesetzt','development'=>'In Entwicklung','planned'=>'Als Nächstes geplant'][$group]) ?></h3>
                <?php if (!$items): ?><small>Keine Einträge</small><?php else: ?><ul class="pw-roadmap-timeline" role="list"><?php foreach ($items as $item): ?>
                    <li><?= $esc($item['title']) ?><?php if ($item['highlight_summary']): ?><small><?= $esc($item['highlight_summary']) ?></small><?php endif ?></li>
                <?php endforeach ?></ul><?php endif ?>
            </section>
        <?php endforeach ?>
        </div>
    <?php elseif ($module==='faq'): ?>
        <?php $visibleFaq = array_filter($config['faq'],static fn($row)=>!isset($row[3])||$row[3]); ?>
        <?php foreach (array_slice($visibleFaq,0,$limit) as [$question,$answer]): ?>
            <details class="pw-accordion"><summary><?= $esc($question) ?></summary><p><?= nl2br($esc($answer)) ?></p></details>
        <?php endforeach ?>
    <?php elseif ($module==='community'): ?>
        <div class="pw-community-grid">
        <?php if ($config['links']['discord']): ?><div><h3>Discord</h3><a class="pw-button pw-primary" href="<?= $esc($config['links']['discord']) ?>">Discord beitreten</a></div><?php endif ?>
        <?php if ($config['links']['forum']): ?><div><h3>Community-Forum</h3><a class="pw-button pw-light" href="<?= $esc($config['links']['forum']) ?>">Zum Forum</a></div><?php endif ?>
        </div>
    <?php endif ?>
</section>

