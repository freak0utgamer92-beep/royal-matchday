<?php if (!defined('BASE_FOLDER')) exit;
$catalogue=$featureCenter->categories();
$id=is_string($_GET['edit']??null)?$_GET['edit']:'';
$item=$id==='neu'?PublicFeatureCenter::blank():($catalogue[$id]??null);
$previewUrl=static fn($section)=>$url('features',['preview_presentation'=>$section]);
?>
<section class="pwa-settings-form well">
    <h2>Projektpräsentation</h2>
    <p><a class="btn" href="<?= $esc($url('roadmap')) ?>">Roadmap, Teilfunktionen und Hervorhebungen</a>
        <a class="btn" href="<?= $esc($url('media')) ?>">Medien und Screenshots</a>
        <?php foreach (['home'=>'Startseite','roadmap'=>'Roadmap','features'=>'Features'] as $section=>$label): ?>
            <a class="btn" target="_blank" rel="noopener" href="<?= $esc($previewUrl($section)) ?>">Vorschau <?= $esc($label) ?> ↗</a>
        <?php endforeach ?></p>
    <?php if ($writable): ?><p><a class="btn btn-primary" href="<?= $esc($url('features',['edit'=>'neu'])) ?>">Neue Feature-Kategorie</a></p><?php endif ?>
    <table class="table table-striped"><thead><tr><th>Feature-Kategorie</th><th>Freigabe</th><th>Sichtbarkeit</th><th>Sortierung</th></tr></thead><tbody>
    <?php foreach ($catalogue as $category): ?><tr>
        <td><a href="<?= $esc($url('features',['edit'=>$category['slug']])) ?>"><?= $esc($category['title']) ?></a></td>
        <td><?= $esc(PublicFeatureCenter::STATES[$category['state']]) ?></td>
        <td><?= PublicFeatureCenter::visible($category['visible'],$category['state'],$category['publish_at'],time())?'Öffentlich':'Intern' ?></td>
        <td><?= (int)$category['sort'] ?></td>
    </tr><?php endforeach ?>
    </tbody></table>
</section>
<?php if ($item): ?>
<?php if ($item['slug']): ?><p><a class="btn" target="_blank" rel="noopener" href="<?= $esc($url('features',['preview_presentation'=>'features','feature_draft'=>$item['slug']]).'#'.$item['slug']) ?>">Diese Kategorie vor Veröffentlichung ansehen ↗</a></p><?php endif ?>
<form class="well pwa-settings-form" method="post" action="<?= $esc($url('features',['edit'=>$id])) ?>">
    <?= $csrf ?>
    <input type="hidden" name="feature_id" value="<?= $esc($item['slug']) ?>">
    <input type="hidden" name="feature_revision" value="<?= hash('sha256',json_encode($item,JSON_THROW_ON_ERROR)) ?>">
    <fieldset class="pwa-fields" <?= $writable?'':'disabled' ?>>
        <legend><?= $esc($item['title'] ?: 'Neue Feature-Kategorie') ?></legend>
        <?php if (!$item['slug']) echo $input('value[slug]','URL-Kennung (z. B. rmd-awards)',$item['slug']); ?>
        <?= $input('value[title]','Titel',$item['title']) ?>
        <?= $input('value[icon]','Icon-Kennung',$item['icon']) ?>
        <?= $textarea('value[summary]','Kurzbeschreibung',$item['summary'],2) ?>
        <?= $textarea('value[detail]','Detailbeschreibung',$item['detail']) ?>
        <?= $imgField('value[image]','Titelbild',$item['image']) ?>
        <?= $textarea('value[screenshots]','Screenshots (ein Medienpfad je Zeile)',implode("\n",$item['screenshots']),3) ?>
        <?= $input('value[sort]','Reihenfolge',$item['sort'],'number') ?>
        <label>Freigabestatus <select name="value[state]">
            <?php foreach (PublicFeatureCenter::STATES as $key=>$label): ?><option value="<?= $esc($key) ?>" <?= $item['state']===$key?'selected':'' ?>><?= $esc($label) ?></option><?php endforeach ?>
        </select></label>
        <?= $input('value[publication]','Veröffentlichung (Berlin)',PublicFeatureCenter::formattedDate($item['publish_at']),'datetime-local') ?>
        <?= $checkbox('value[visible]','Öffentlich sichtbar',$item['visible']) ?>
        <label>Entwicklertagebuch <select name="value[post_ids][]" multiple size="7">
            <?php foreach ($siteCms->posts(true,'',false) as $post): ?><option value="<?= (int)$post['id'] ?>" <?= in_array((int)$post['id'],$item['post_ids'],true)?'selected':'' ?>><?= $esc($post['title']) ?></option><?php endforeach ?>
        </select></label>
    </fieldset>
    <?php if ($writable): ?><button class="btn btn-primary">Kategorie speichern</button><?php endif ?>
</form>
<?php endif ?>
