<?php
if (!defined('BASE_FOLDER')) exit;

$entries = $roadmap->entries();
$selected = (string) ($_GET['entry'] ?? '');
if ($roadmapAttempt && $feedback !== '') $selected = $roadmapAttempt['id'] ?: 'new';
$filter = (string) ($_GET['status'] ?? '');
$category = (string) ($_GET['category'] ?? '');
$scope = (string) ($_GET['visibility'] ?? '');
$categories = array_unique(array_column($entries,'category'));
natcasesort($categories);
$sitePublic = static fn($page,$params=[]) => $website->getInternalUrl($page,http_build_query($params));
$editing = $selected==='new' || isset($entries[$selected]);
$posts = $editing ? array_column($siteCms->posts(true,'',false),null,'id') : [];
$publicPosts = $editing ? array_column($siteCms->posts(false,'',false),null,'id') : [];
$visible = array_filter($entries,static fn($item) =>
    (!isset(PublicWebsiteRoadmap::STATUSES[$filter]) || $item['status']===$filter)
    && ($category==='' || $item['category']===$category)
    && ($scope!=='internal' || !$item['public']) && ($scope!=='public' || $item['public']));
$option = static fn($value,$label,$current) => '<option value="'.$esc($value).'" '.((string) $value===(string) $current?'selected':'').'>'.$esc($label).'</option>';
$printValue = static function ($value): string {
    if (is_array($value)) return implode(', ', $value);
    if (is_bool($value)) return $value?'Ja':'Nein';
    return (string) $value === '' ? '—' : (string) $value;
};
$featureOptions=$featureCenter->categories();
$historyNames = [
    'title'=>'Titel','category'=>'Kategorie','description'=>'Beschreibung','status'=>'Status','version'=>'Version',
    'priority'=>'Priorität','updated'=>'Aktualisiert am','position'=>'Reihenfolge','public'=>'Öffentlich sichtbar','post_id'=>'Entwicklertagebuch',
] + PublicWebsiteRoadmap::PRIVATE_FIELDS;
$editor = static function (array $item) use ($csrf,$input,$textarea,$checkbox,$esc,$url,$option,$posts,$publicPosts,$printValue,$historyNames,$roadmapAttempt,$feedback,$writable,$featureOptions,$imgField) {
    $values = $item;
    $revision = PublicWebsiteRoadmap::revision($item);
    if ($feedback!=='' && $roadmapAttempt && $item['id']===$roadmapAttempt['id']) {
        try {
            $values = array_replace($item,PublicWebsiteRoadmap::formValues($roadmapAttempt['fields']));
        } catch (InvalidArgumentException $error) {
            $values = $item;
        }
        $revision = $roadmapAttempt['revision'];
    }
    $id = $item['id'];
    $legacy=$values['release']==='legacy';
    $publication=$legacy ? ($id && $values['public']?'public':'draft') : $values['release'];
    ?>
    <form method="post" action="<?= $esc($url('roadmap',$id ? ['entry'=>$id] : ['entry'=>'new'])) ?>" class="pwa-roadmap-form">
        <?= $csrf ?>
        <input type="hidden" name="roadmap_id" value="<?= $esc($id) ?>">
        <input type="hidden" name="roadmap_revision" value="<?= $esc($revision) ?>">
        <fieldset class="pwa-fields" <?= $writable?'':'disabled' ?>>
            <?= $input('value[title]','Titel',$values['title']) ?>
            <?= $input('value[category]','Kategorie',$values['category']) ?>
            <?= $textarea('value[description]','Bisherige Roadmap-Beschreibung (Bestand)',$values['description'],3) ?>
            <label>Entwicklungsstatus
                <select name="value[status]"><?php foreach (PublicWebsiteRoadmap::STATUSES as $key=>$label) echo $option($key,$label,$values['status']); ?></select>
            </label>
            <label>Priorität
                <select name="value[priority]"><?php foreach (PublicWebsiteRoadmap::PRIORITIES as $key=>$label) echo $option($key,$label,$values['priority']); ?></select>
            </label>
            <?= $input('value[version]','Version',$values['version']) ?>
            <?= $input('value[updated]','Aktualisiert am',$values['updated'],'date') ?>
            <?= $input('value[position]','Reihenfolge (kleinere Zahlen zuerst)',$values['position'],'number') ?>
            <label>Entwicklertagebuch
                <select name="value[post_id]">
                    <?= $option(0,'Kein Beitrag',$values['post_id']) ?>
                    <?php foreach ($posts as $post) echo $option($post['id'],$post['title'].(isset($publicPosts[$post['id']])?'':' (nicht öffentlich)'),$values['post_id']); ?>
                    <?php if ($values['post_id'] && !isset($posts[$values['post_id']])) echo $option($values['post_id'],'Bisheriger Beitrag (nicht verfügbar)',$values['post_id']); ?>
                </select>
            </label>
        </fieldset>
        <fieldset class="pwa-fields" <?= $writable?'':'disabled' ?>>
            <legend>Öffentliche Projektpräsentation</legend>
            <?= $input('value[public_title]','Öffentlicher Titel',$legacy && $id && $values['public'] ? $values['title'] : $values['public_title']) ?>
            <label>Freigabestatus<select name="value[release]"><?php foreach (PublicFeatureCenter::STATES as $key=>$label) echo $option($key,$label,$publication); ?></select></label>
            <?= $textarea('value[public_summary]','Kurzbeschreibung',$legacy && $id && $values['public'] ? $values['description'] : $values['public_summary'],3) ?>
            <?= $textarea('value[public_detail]','Details zur Teilfunktion',$values['public_detail'],3) ?>
            <?= $input('value[publication]','Veröffentlichung (Berlin)',PublicFeatureCenter::formattedDate($values['publish_at']),'datetime-local') ?>
            <?= $input('value[planned_for]','Planungszeitraum',$values['planned_for'],'month') ?>
            <?= $imgField('value[image]','Titelbild',$values['image']) ?>
            <?= $textarea('value[screenshots]','Screenshots (ein Medienpfad je Zeile)',implode("\n",$values['screenshots']),3) ?>
            <?= $input('value[icon]','Icon-Kennung',$values['icon']) ?>
            <label>Feature-Kategorien<select name="value[feature_keys][]" multiple size="6"><?php foreach ($featureOptions as $key=>$category): ?>
                <option value="<?= $esc($key) ?>" <?= in_array($key,$values['feature_keys']??[],true)?'selected':'' ?>><?= $esc($category['title']) ?></option>
            <?php endforeach ?></select></label>
            <?= $checkbox('value[public]','Öffentlich sichtbar',$values['public']) ?>
            <input type="hidden" name="value[pin]" value="<?=empty($values['pin'])?'0':'1'?>">
        </fieldset>
        <fieldset class="pwa-fields pwa-roadmap-internal" <?= $writable?'':'disabled' ?>>
            <legend>Interne Entwicklung</legend>
            <?php foreach (PublicWebsiteRoadmap::PRIVATE_FIELDS as $key=>$label) echo $textarea('value['.$key.']',$label,$values[$key],3); ?>
        </fieldset>
        <?php if ($writable): ?>
            <div class="pwa-roadmap-actions">
                <button type="submit" class="btn btn-primary">Eintrag speichern</button>
                <button type="reset" class="btn">Eingaben zurücksetzen</button>
            </div>
        <?php endif ?>
    </form>
    <?php if ($id): ?>
        <details class="pwa-roadmap-history">
            <summary>Änderungshistorie (<?= count($item['history']) ?>)</summary>
            <?php if (!$item['history']): ?><p>Für diesen Eintrag sind noch keine Änderungen protokolliert.</p><?php endif ?>
            <?php foreach (array_reverse($item['history']) as $event): ?>
                <div class="pwa-roadmap-revision">
                    <strong><?= $esc((new DateTimeImmutable($event['at']))->format(strlen($event['at'])===10?'d.m.Y':'d.m.Y H:i')) ?></strong> · <?= $esc($event['actor']) ?>
                    <dl>
                    <?php foreach ($event['changes'] as $key=>$change):
                        $from = $change['from'];
                        $to = $change['to'];
                        if ($key==='status') {
                            $from = PublicWebsiteRoadmap::STATUSES[$from] ?? $from;
                            $to = PublicWebsiteRoadmap::STATUSES[$to] ?? $to;
                        } elseif ($key==='priority') {
                            $from = PublicWebsiteRoadmap::PRIORITIES[$from] ?? $from;
                            $to = PublicWebsiteRoadmap::PRIORITIES[$to] ?? $to;
                        }
                    ?>
                        <dt><?= $esc($historyNames[$key] ?? $key) ?></dt>
                        <dd><?= $esc($printValue($from)) ?> → <?= $esc($printValue($to)) ?></dd>
                    <?php endforeach ?>
                    </dl>
                </div>
            <?php endforeach ?>
        </details>
    <?php endif;
};
?>
<div class="pwa-roadmap">
    <div class="pwa-roadmap-actions">
        <a class="btn <?= !$filter && !$category && !$scope && !$selected?'btn-primary':'' ?>" href="<?= $esc($url('roadmap')) ?>">Alle Funktionen</a>
        <a class="btn" href="<?= $esc($sitePublic('public-roadmap')) ?>" target="_blank" rel="noopener">Öffentliche Vorschau ↗</a>
        <?php if ($writable): ?><a class="btn btn-primary" href="<?= $esc($url('roadmap',['entry'=>'new'])) ?>#roadmap-new">+ Neuer Eintrag</a><?php endif ?>
    </div>

    <form method="get" class="well pwa-fields pwa-roadmap-filters">
        <input type="hidden" name="site" value="public-website">
        <input type="hidden" name="section" value="roadmap">
        <label>Entwicklungsstatus
            <select name="status"><?= $option('','Alle Status',$filter) ?><?php foreach (PublicWebsiteRoadmap::STATUSES as $value=>$label) echo $option($value,$label,$filter); ?></select>
        </label>
        <label>Kategorie
            <select name="category"><?= $option('','Alle Kategorien',$category) ?><?php foreach ($categories as $value) echo $option($value,$value,$category); ?></select>
        </label>
        <label>Sichtbarkeit
            <select name="visibility"><?= $option('','Alle Einträge',$scope).$option('public','Öffentlich',$scope).$option('internal','Nur intern',$scope) ?></select>
        </label>
        <button type="submit" class="btn">Filtern</button>
    </form>

    <?php if ($selected==='new' && $writable): ?>
        <section class="pwa-record pwa-roadmap-new" id="roadmap-new">
            <h3>Neuer Eintrag</h3>
            <?php $editor(PublicWebsiteRoadmap::blank()); ?>
        </section>
    <?php endif ?>
    <p><?= count($visible) ?> von <?= count($entries) ?> Einträgen. „Integriert“ bedeutet, dass die Funktion im Projekt vorhanden ist. „Fertiggestellt“ setzt die erforderlichen Abnahmetests voraus.</p>
    <?php foreach ($visible as $item): ?>
        <details class="pwa-record pwa-roadmap-card" id="roadmap-<?= $esc($item['id']) ?>" <?= $selected===$item['id']?'open':'' ?>>
            <summary>
                <span class="pwa-roadmap-title"><strong><?= $esc($item['title']) ?></strong><small><?= $esc($item['category']) ?></small></span>
                <span class="pwa-roadmap-state">
                    <span class="pwa-roadmap-status" data-status="<?= $esc($item['status']) ?>"><?= $esc(PublicWebsiteRoadmap::STATUSES[$item['status']]) ?></span>
                    <small><?= $item['public']?'Öffentlich sichtbar':'Nur intern' ?> · <?= $esc(PublicWebsiteRoadmap::PRIORITIES[$item['priority']]) ?></small>
                </span>
            </summary>
            <?php if ($selected===$item['id']): ?>
                <?php $editor($item); ?>
            <?php else: ?>
                <?php if ($item['description']!==''): ?><p><?= nl2br($esc($item['description'])) ?></p><?php endif ?>
                <a class="btn" href="<?= $esc($url('roadmap',['entry'=>$item['id']])) ?>#roadmap-<?= $esc($item['id']) ?>"><?= $writable?'Eintrag bearbeiten':'Details ansehen' ?></a>
            <?php endif ?>
        </details>
    <?php endforeach ?>
    <details class="pwa-record pwa-roadmap-copy">
        <summary>Öffentliche Roadmap kopieren</summary>
        <label for="roadmap-copy-text">Text zum Kopieren</label>
        <?php
        $copy = ['Konzept FM – Entwicklungsroadmap'];
        foreach (PublicWebsiteRoadmap::groups(PublicWebsiteRoadmap::publicEntries($entries)) as $group=>$publicCategories) {
            if (!$publicCategories) continue;
            $copy[] = "\n".$group;
            foreach ($publicCategories as $name=>$items) {
                $copy[] = $name;
                foreach ($items as $item) $copy[] = '• '.$item['title'].' ('.PublicWebsiteRoadmap::STATUSES[$item['status']].') – '.$item['description'];
            }
        }
        ?>
        <textarea id="roadmap-copy-text" class="input-block-level" readonly rows="8"><?= $esc(implode("\n",$copy)) ?></textarea>
        <button type="button" class="btn" id="roadmap-copy">Text kopieren</button>
        <span role="status" id="roadmap-copy-status"></span>
    </details>
</div>
<script src="js/public-website-roadmap.js?v=1" defer></script>

