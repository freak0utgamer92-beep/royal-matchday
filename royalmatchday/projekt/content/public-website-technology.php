<?php
if (!defined('BASE_FOLDER')) exit;
require_once BASE_FOLDER.'/classes/services/RmdTechnologyRegistry.class.php';
$technology = RmdTechnologyRegistry::entries();
$selection = $_GET['technologie'] ?? '';
$selectedTech = is_string($selection) ? ($technology[$selection] ?? null) : null;
?>
<link rel="stylesheet" href="<?= $esc($asset('css/rmd-technology.css?v=1')) ?>">
<section class="rt-wrap rt-public">
    <header class="rt-header rt-hero">
        <img src="<?= $esc($asset('img/royal-matchday-logo.png')) ?>" alt="Royal Matchday">
        <p>Powered by Royal Matchday</p>
        <h1>RMD <span>Technology</span></h1>
        <p>Intelligence. Simulation. Evolution.</p>
    </header>
    <?php if ($selectedTech): ?>
        <article class="rt-card" id="technology-detail">
            <h2 class="rt-bar"><?= $esc($selectedTech['name']) ?></h2>
            <div class="rt-body">
                <p><?= $esc($selectedTech['status']) ?></p><p><?= $esc($selectedTech['description']) ?></p>
                <?php if ($selectedTech['dependencies']): ?><h3>Verbundene Technologien</h3><div class="rt-actions">
                <?php foreach ($selectedTech['dependencies'] as $dependency): ?>
                    <a href="<?= $esc($link('public-technology',['technologie'=>$dependency]).'#technology-detail') ?>"><?= $esc($technology[$dependency]['name']) ?></a>
                <?php endforeach ?></div><?php endif ?>
                <?php $released = array_filter($publishedRoadmap ?? [],static fn($item)=>in_array($item['id'],$selectedTech['roadmap'],true)); ?>
                <?php if ($released): ?><h3>Veröffentlichte Entwicklungen</h3><ul>
                    <?php foreach ($released as $feature): ?><li><strong><?= $esc($feature['title']) ?></strong> · <?= $esc(PublicWebsiteRoadmap::STATUSES[$feature['status']] ?? '') ?>
                        <?php if ($feature['description']): ?><p><?= $esc($feature['description']) ?></p><?php endif ?>
                    </li><?php endforeach ?>
                </ul><?php endif ?>
                <p><a href="<?= $esc($link('public-features')) ?>">Zur Feature-Übersicht</a> · <a href="<?= $esc($link('public-roadmap')) ?>">Öffentliche Roadmap</a> · <a href="<?= $esc($link('public-diary')) ?>">Entwicklertagebuch</a></p>
                <?php if ($selection==='worlddynamics'): ?><p><a href="<?= $esc($link('public-world',['section'=>'rankings','mode'=>'leagues']).'#ligareputation') ?>">Zur Ligareputation</a></p><?php endif ?>
            </div>
        </article>
    <?php endif ?>
    <div class="rt-cards">
        <?php foreach ($technology as $id=>$row): ?><article class="rt-card">
            <h2 class="rt-bar"><i class="<?= $esc($row['icon']) ?>" aria-hidden="true"></i> <?= $esc($row['name']) ?></h2>
            <div class="rt-body"><p><?= $esc($row['summary']) ?></p><small><?= $esc($row['status']) ?></small>
                <a class="rt-discover" href="<?= $esc($link('public-technology',['technologie'=>$id]).'#technology-detail') ?>"
                    aria-label="<?= $esc($row['name'].' entdecken') ?>">Technologie entdecken →</a>
            </div>
        </article><?php endforeach ?>
    </div>
    <article class="rt-card"><h2 class="rt-bar">Wenn ein Transfer abgeschlossen wird</h2><ol class="rt-body rt-flow">
        <li><strong>TransferLogic</strong> wickelt den Vereinswechsel ab.</li>
        <li><strong>EconomyCore</strong> verarbeitet die vereinbarten Zahlungen.</li>
        <li><strong>FanPulse und MediaDynamics</strong> greifen bestätigte Transferereignisse auf.</li>
        <li><strong>DataCore</strong> hält die gespeicherten Angaben für das Transferarchiv verfügbar.</li>
    </ol></article>
</section>
