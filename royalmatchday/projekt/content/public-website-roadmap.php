<?php
if (!defined('BASE_FOLDER')) exit;

$groupIds = ['Im Spiel'=>'im-spiel','Aktuell in Arbeit'=>'in-arbeit','Geplant'=>'geplant','Zurückgestellt'=>'zurueckgestellt'];
$groups = array_filter(PublicWebsiteRoadmap::groups($publishedRoadmap));
$latestUpdate = $publishedRoadmap ? max(array_column($publishedRoadmap,'updated')) : '';
?>
<div class="pw-roadmap-page">
    <?php if (!$groups): ?>
        <section class="pw-panel pw-block"><p>Derzeit sind keine Roadmap-Einträge veröffentlicht.</p></section>
    <?php else: ?>
        <section class="pw-panel pw-block pw-roadmap-intro">
            <p>Hier siehst du, was bereits im Spiel ist, woran wir arbeiten und welche Schritte geplant sind.</p>
            <?php if ($latestUpdate): ?><p class="pw-roadmap-updated">Stand <time datetime="<?= $esc($latestUpdate) ?>"><?= $esc((new DateTimeImmutable($latestUpdate))->format('d.m.Y')) ?></time></p><?php endif ?>
        </section>

        <?php foreach ($groups as $group=>$categories): ?>
            <section class="pw-roadmap-group" id="<?= $esc($groupIds[$group]) ?>">
                <h2><?= $esc($group) ?></h2>
                <div class="pw-roadmap-grid">
                    <?php foreach ($categories as $category=>$items): ?>
                        <section class="pw-panel pw-block pw-roadmap-category">
                            <h3><?= $esc($category) ?></h3>
                            <ul class="pw-roadmap-timeline" role="list">
                                <?php foreach ($items as $item): ?>
                                    <li id="roadmap-<?= $esc($item['id']) ?>">
                                        <h4><?= $esc($item['title']) ?></h4>
                                        <?php if ($item['description']!==''): ?><p><?= nl2br($esc($item['description'])) ?></p><?php endif ?>
                                        <?php if ($item['version']): ?><small>Version <?= $esc($item['version']) ?></small><?php endif ?>
                                    </li>
                                <?php endforeach ?>
                            </ul>
                        </section>
                    <?php endforeach ?>
                </div>
            </section>
        <?php endforeach ?>
    <?php endif ?>
</div>
