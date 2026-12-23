<?php
if (!defined('BASE_FOLDER')) exit;
$operation = (string) ($_GET['aktion'] ?? '');
$token = (string) ($_GET['token'] ?? '');
$interestNote = '';
if ($registerMode!=='waitlist' && !in_array('interest',$config['home']['modules'],true)
    && !in_array($operation,['confirm','unsubscribe'],true)
    && !in_array($_POST['operation'] ?? '',['confirm','unsubscribe'],true)) {
    http_response_code(404);
    echo '<p class="pw-panel pw-empty">Die Interessentenliste ist derzeit geschlossen.</p>';
    return;
}
try {
    $interestNote = PublicWebsiteEnrollment::interest($site,$website);
} catch (Throwable $e) {
    $interestNote = get_class($e)===RuntimeException::class ? $e->getMessage() : 'Die Anfrage konnte derzeit nicht verarbeitet werden.';
}
?>
<section class="pw-panel pw-auth">
    <h2><?= $operation==='confirm'?'E-Mail-Adresse bestätigen':($operation==='unsubscribe'?'Vormerkung aufheben':'Für Projektupdates vormerken') ?></h2>
    <?php if ($interestNote): ?><p class="pw-message" role="status"><?= $esc($interestNote) ?></p><?php endif ?>
    <?php if (!$interestNote || $_SERVER['REQUEST_METHOD']!=='POST'): ?>
    <form class="pw-login-form" method="post" action="<?= $esc($link('public-interest')) ?>">
        <input type="hidden" name="website_csrf" value="<?= $esc(PublicWebsiteEnrollment::token()) ?>">
        <?php if (in_array($operation,['confirm','unsubscribe'],true)): ?>
            <input type="hidden" name="operation" value="<?= $esc($operation) ?>">
            <input type="hidden" name="token" value="<?= $esc($token) ?>">
            <button class="pw-button pw-primary"><?= $operation==='confirm'?'E-Mail bestätigen':'Abmelden' ?></button>
        <?php else: ?>
            <label for="pw-interest-email">E-Mail-Adresse</label><input type="email" id="pw-interest-email" name="email" maxlength="190" required autocomplete="email">
            <label><input type="checkbox" name="launch" value="1"> Offizieller Start</label>
            <label><input type="checkbox" name="diary" value="1"> Neue Entwicklertagebücher</label>
            <label><input type="checkbox" name="beta" value="1"> Betatests</label>
            <label><input type="checkbox" name="consent" value="1" required> Ich möchte zu den ausgewählten Themen per E-Mail informiert werden. Ich kann mich jederzeit abmelden.</label>
            <?php if ($privacy): ?><a href="<?= $esc($privacy) ?>">Datenschutz</a><?php endif ?>
            <button class="pw-button pw-primary">Bestätigungsmail anfordern</button>
        <?php endif ?>
    </form>
    <?php endif ?>
</section>

