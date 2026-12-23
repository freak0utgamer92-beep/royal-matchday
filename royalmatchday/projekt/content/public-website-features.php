<?php if (!defined('BASE_FOLDER')) exit; ?>
<section class="pw-feature-center" data-feature-center>
    <header class="pw-feature-banner">
        <p>Royal Matchday</p>
        <h1>Dein Verein. Deine Entscheidungen.</h1>
        <p>Entdecke die Möglichkeiten unserer Fußballwelt.</p>
        <p><a class="pw-button pw-light" href="<?= $esc($link('public-technology')) ?>">RMD Technology entdecken</a></p>
    </header>
    <?php if (!$projectFeatures): ?><p>Derzeit sind keine Features veröffentlicht.</p><?php endif ?>
    <div class="pw-feature-catalogue">
    <?php foreach ($projectFeatures as $key=>$feature): ?>
        <article class="pw-panel pw-feature-tile">
            <?php if ($img=$coverUrl($feature['image'])): ?><img class="pw-feature-image" src="<?= $esc($img) ?>" <?= $mediaAttrs($feature['image'],true) ?> loading="lazy"><?php endif ?>
            <div class="pw-feature-tile-content">
                <h2><?= $esc($feature['title']) ?></h2>
                <p><?= $esc($feature['summary']) ?></p>
                <a class="pw-feature-link" href="#<?= $esc($key) ?>" data-feature-open aria-label="<?= $esc('Mehr erfahren über '.$feature['title']) ?>">Mehr erfahren <span aria-hidden="true">→</span></a>
            </div>
        </article>
    <?php endforeach ?>
    </div>
    <?php foreach ($projectFeatures as $key=>$feature):
        $versions=array_values(array_unique(array_filter(array_column($feature['parts'],'version'))));
        $updated=max(['',...array_column($feature['parts'],'updated')]);
        $latest=array_filter($feature['parts'],static fn($part)=>$part['status']==='complete');
        usort($latest,static fn($a,$b)=>$b['published_at']<=>$a['published_at']);
        $screenshots=$feature['screenshots'];
        foreach ($feature['parts'] as $part) array_push($screenshots,...$part['screenshots']);
    ?>
        <dialog class="pw-feature-dialog" data-feature-dialog="<?= $esc($key) ?>" aria-labelledby="feature-title-<?= $esc($key) ?>">
            <div class="pw-feature-dialog-top"><span>Feature-Übersicht</span><button type="button" class="pw-button pw-light" data-feature-close autofocus>Schließen ×</button></div>
            <?php if ($img=$coverUrl($feature['image'])): ?><img class="pw-feature-dialog-cover" src="<?= $esc($img) ?>" <?= $mediaAttrs($feature['image'],true) ?>><?php endif ?>
            <div class="pw-feature-dialog-body">
                <h2 id="feature-title-<?= $esc($key) ?>"><?= $esc($feature['title']) ?></h2>
                <p><?= nl2br($esc($feature['detail'] ?: $feature['summary'])) ?></p>
                <?php if (in_array($key,['royal-football-index','royal-football-database'],true)): ?>
                    <p><a class="pw-button pw-light" href="<?= $esc($link($key)) ?>"><?= $esc($feature['title']) ?> öffnen →</a></p>
                <?php endif ?>
                <?php if ($feature['parts']): ?>
                    <h3>Was dich erwartet</h3>
                    <div class="pw-feature-parts">
                        <?php foreach ($feature['parts'] as $part): ?>
                            <article id="feature-part-<?= $esc($key.'-'.$part['id']) ?>">
                                <?php if ($image=$coverUrl($part['image'])): ?><img class="pw-feature-part-image" src="<?= $esc($image) ?>" <?= $mediaAttrs($part['image'],true) ?> loading="lazy"><?php endif ?>
                                <h4><?= $icon($part['icon'] ?: 'features') ?> <?= $esc($part['title']) ?></h4>
                                <?php if ($part['description'] || $part['public_detail']): ?><p><?= nl2br($esc($part['public_detail'] ?: $part['description'])) ?></p><?php endif ?>
                                <?php if ($part['version']): ?><small>Version <?= $esc($part['version']) ?></small><?php endif ?>
                            </article>
                        <?php endforeach ?>
                    </div>
                <?php endif ?>
                <?php if ($screenshots): ?><h3>Einblicke ins Spiel</h3><div class="pw-feature-screens">
                    <?php foreach (array_unique($screenshots) as $path): if (!$image=$coverUrl($path)) continue; ?>
                        <a href="<?= $esc($image) ?>" target="_blank" rel="noopener" aria-label="Screenshot in voller Größe öffnen"><img src="<?= $esc($image) ?>" <?= $mediaAttrs($path) ?> loading="lazy"></a>
                    <?php endforeach ?>
                </div><?php endif ?>
                <?php if ($latest): ?><h3>Zuletzt hinzugefügt</h3><ul>
                    <?php foreach (array_slice($latest,0,3) as $part): ?><li><?= $esc($part['title']) ?></li><?php endforeach ?>
                </ul><?php endif ?>
                <?php if ($feature['posts']): ?><h3>Entwicklertagebuch</h3><ul>
                    <?php foreach ($feature['posts'] as $article): ?><li><a href="<?= $esc($link('public-article',['artikel'=>$article['slug']])) ?>"><?= $esc($article['title']) ?></a></li><?php endforeach ?>
                </ul><?php endif ?>
                <?php if ($updated || $versions): ?><footer class="pw-feature-meta">
                    <?php if ($versions): ?><span>Versionen <?= $esc(implode(', ',$versions)) ?></span><?php endif ?>
                    <?php if ($updated): ?><span>Aktualisiert am <time datetime="<?= $esc($updated) ?>"><?= $esc(date('d.m.Y',strtotime($updated))) ?></time></span><?php endif ?>
                </footer><?php endif ?>
            </div>
        </dialog>
    <?php endforeach ?>
</section>
