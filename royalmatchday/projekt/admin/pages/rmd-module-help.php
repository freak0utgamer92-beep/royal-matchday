<?php

require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
$moduleKey = is_string($_GET['module'] ?? null) ? $_GET['module'] : '';
$module = $acCatalog[$moduleKey] ?? null;
if (!$module || $module['id']==='rmd-module-help' || !AdminCenterWorkspace::allowed($admin,$module)) {
    http_response_code(403);
    return;
}
$fields = [
    'instructions'=>'Schritt-für-Schritt-Anleitung','settings'=>'Einstellungen',
    'dependencies'=>'Voraussetzungen und Abhängigkeiten','troubleshooting'=>'Häufige Fehler und Lösungen',
    'contacts'=>'Ansprechpartner',
];
$query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
$available = (bool)$query("SHOW TABLES LIKE 'rmd_module_help'");
$editable = $available && !empty($admin['r_admin']) && empty($admin['r_demo']);
$helpUrl = 'index.php?site=rmd-module-help&module='.rawurlencode($moduleKey);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['admincenter_csrf'] ?? null;
    if (!$editable || !is_string($csrf) || !hash_equals($acCsrf,$csrf)) {
        http_response_code(403);
        return;
    }
    try {
        $values = [];
        foreach (array_keys($fields) as $key) {
            $value = $_POST[$key] ?? null;
            if (!is_string($value) || mb_strlen($value)>6000) throw new DomainException('Bitte maximal 6.000 Zeichen je Feld eingeben.');
            $values[] = trim($value);
        }
        $query('INSERT INTO rmd_module_help (module_key,instructions,settings,dependencies,troubleshooting,contacts,updated_by,updated_at)
            VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE instructions=?,settings=?,dependencies=?,troubleshooting=?,
            contacts=?,updated_by=?,updated_at=?',array_merge([$moduleKey],$values,[$acId,time()],$values,[$acId,time()]));
        echo '<p class="alert alert-success" role="status">Die Modulhilfe wurde gespeichert.</p>';
    } catch (DomainException $error) {
        echo '<p class="alert alert-warning">'.acEsc($error->getMessage()).'</p>';
    } catch (Throwable $error) {
        error_log('RMD module help: '.$error->getMessage());
        echo '<p class="alert alert-danger">Die Modulhilfe konnte nicht gespeichert werden.</p>';
    }
}
$help = $available ? ($query('SELECT * FROM rmd_module_help WHERE module_key=?',[$moduleKey])[0] ?? []) : [];
?>
<section class="ac-settings-card">
    <h1>Hilfe · <?=acEsc($module['title'])?></h1>
    <p><a href="<?=acEsc($module['url'])?>">Zurück zum Modul</a></p>
    <?php if (!empty($module['description'])): ?><p><?=acEsc($module['description'])?></p><?php endif; ?>
    <?php foreach ($fields as $key=>$label): if (empty($help[$key])) continue; ?>
        <details><summary><?=acEsc($label)?></summary><p><?=nl2br(acEsc($help[$key]))?></p></details>
    <?php endforeach; ?>
    <?php if (!array_filter(array_intersect_key($help,$fields))): ?><p>Für dieses Modul ist noch keine Anleitung hinterlegt.</p><?php endif; ?>
</section>
<?php if ($editable): ?>
<details class="ac-settings-card"><summary>Modulhilfe bearbeiten</summary>
    <form method="post" action="<?=acEsc($helpUrl)?>">
        <?=acActionField($acCsrf)?>
        <div class="ac-settings-grid">
            <?php foreach ($fields as $key=>$label): ?>
                <label><?=acEsc($label)?><textarea name="<?=$key?>" rows="6" maxlength="6000"><?=acEsc($help[$key]??'')?></textarea></label>
            <?php endforeach; ?>
        </div>
        <button class="btn btn-primary">Hilfe speichern</button>
    </form>
</details>
<?php endif; ?>
