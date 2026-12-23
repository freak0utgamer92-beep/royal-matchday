<?php
$mainTitle = 'Transferverhandlungen';
if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . getMessage('error_access_denied') . '</p>';
	return;
}

$saved = false;
$reversalMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['negotiation_approval']) && !empty($admin['r_admin']) && empty($admin['r_demo'])) {
	try {
		if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) {
			throw new DomainException('Bitte bestätige die Aktion im geöffneten AdminCenter.');
		}
		$decision = (string) $_POST['negotiation_approval'];
		$result = TransferNegotiationService::decideAdminApproval($website, $db,
			(int) ($_POST['offer_id'] ?? 0), (int) ($admin['id'] ?? 0), $decision);
		$reversalMessage = $result ? ($decision === 'approve' ? 'Der Transfer wurde abgewickelt.' : 'Die Freigabe wurde verweigert.')
			: 'Der Transfer konnte nicht abgewickelt werden.';
	} catch (Throwable $e) {
		$reversalMessage = $e->getMessage();
	}
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reverse_transfer']) && !$admin['r_demo']) {
	try {
		if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) throw new DomainException('Bitte das Storno im geöffneten AdminCenter bestätigen.');
		if (!class_exists('TransferReversalService')) require_once dirname(__FILE__) . '/../../classes/services/TransferReversalService.class.php';
		TransferReversalService::reverse($website, $db, (int) $_POST['transfer_id'], (int) ($admin['id'] ?? 0), (string) ($_POST['reversal_reason'] ?? ''));
		$reversalMessage = 'Der Transfer wurde storniert; Spieler und Geld wurden zurückgebucht.';
	} catch (Throwable $e) { $reversalMessage = 'Storno nicht ausgeführt: ' . $e->getMessage(); }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_transfer_negotiation']) && !$admin['r_demo']) {
	if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) {
		echo '<div class="alert alert-error">Bitte bestätige die Änderungen im geöffneten AdminCenter.</div>';
		return;
	}
	if (!class_exists('ConfigFileWriter')) {
		require_once dirname(__FILE__) . '/../../classes/ConfigFileWriter.class.php';
	}
	$newSettings = array(
		'transferoffers_enabled' => isset($_POST['transferoffers_enabled']) ? '1' : '0',
		'transferoffers_adminapproval_required' => isset($_POST['transferoffers_adminapproval_required']) ? '1' : '0',
		'transferoffers_club_acceptance_hours' => (string) max(24, min(168, (int) ($_POST['transferoffers_club_acceptance_hours'] ?? 72))),
		'transferoffers_transfer_stop_days' => (string) max(0, min(365, (int) ($_POST['transferoffers_transfer_stop_days'] ?? 30))),
	);
	ConfigFileWriter::getInstance($conf)->saveSettings($newSettings);
	foreach ($newSettings as $key => $value) { $conf[$key] = $value; }
	if (function_exists('resetConfigCache')) { resetConfigCache(); }
	if (function_exists('opcache_invalidate')) { @opcache_invalidate(GLOBAL_CONFIG_FILE, true); }
	$saved = true;
}

$enabled = (int) getConfig('transferoffers_enabled', 1) === 1;
$approval = (int) getConfig('transferoffers_adminapproval_required', 0) === 1;
$hours = max(24, min(168, (int) getConfig('transferoffers_club_acceptance_hours', 72)));
$stopDays = max(0, (int) getConfig('transferoffers_transfer_stop_days', 30));
if (!class_exists('TransferReversalService')) require_once dirname(__FILE__) . '/../../classes/services/TransferReversalService.class.php';
$recentTransfers = TransferReversalService::recent($db, 50);
require_once BASE_FOLDER.'/classes/services/RmdTransferReviewSignals.class.php';
$signals=RmdTransferReviewSignals::forTransfers($db,array_column($recentTransfers,'id'));
$activeOffers = array();
if (!empty($admin['r_admin']) && empty($admin['r_demo'])) {
	$activeOffers = $db->queryRows("SELECT O.id,O.club_status,O.player_status,O.admin_status,O.admin_approval_pending,O.expires_at,
		P.vorname,P.nachname,P.kunstname,B.name AS buyer,S.name AS seller,
		(SELECT COUNT(*) FROM transfer_offer_revision R WHERE R.offer_id=O.id) AS revisions
		FROM transfer_offer O
		JOIN spieler P ON P.id=O.player_id
		LEFT JOIN verein B ON B.id=O.sender_club_id
		LEFT JOIN verein S ON S.id=O.receiver_club_id
		WHERE O.rejected_date=0 ORDER BY O.admin_approval_pending DESC,O.id DESC LIMIT 50");
}
?>
<style>
.tna-wrap{max-width:980px}.tna-hero{padding:22px;border-radius:10px;background:var(--ac-raised);color:var(--ac-muted);border:1px solid var(--ac-border);margin-bottom:18px}.tna-hero h2{margin:0 0 7px;color:var(--ac-muted)}.tna-card{border:1px solid var(--ac-border);border-radius:9px;background:var(--ac-card);margin-bottom:16px;overflow:hidden}.tna-head{padding:13px 17px;background:var(--ac-card);color:var(--ac-muted);font-weight:700}.tna-body{padding:18px}.tna-switch{display:flex;align-items:center;justify-content:space-between;gap:20px;padding:15px;border:1px solid var(--ac-border);border-radius:7px;margin-bottom:12px}.tna-switch strong{display:block}.tna-switch small{color:var(--ac-text)}.tna-toggle{position:relative;width:56px;height:30px}.tna-toggle input{opacity:0}.tna-toggle span{position:absolute;inset:0;border-radius:18px;background:var(--ac-raised);cursor:pointer}.tna-toggle span:after{content:'';position:absolute;width:24px;height:24px;left:3px;top:3px;background:var(--ac-card);border-radius:50%;transition:.2s}.tna-toggle input:checked+span{background:var(--ac-raised)}.tna-toggle input:checked+span:after{transform:translateX(26px)}.tna-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.tna-field label{display:block;font-weight:700;margin-bottom:5px}.tna-field input{width:100%;box-sizing:border-box;padding:9px}.tna-save{padding:11px 22px;background:var(--ac-raised);color:var(--ac-text);border:0;border-radius:5px;font-weight:800}@media(max-width:700px){.tna-grid{grid-template-columns:1fr}}
</style>
<div class="tna-wrap">
	<?php if (!empty($admin['r_admin'])): ?><p><a href="?site=rmd-team-reviews&amp;kind=transfer">Prüfverfahren des Transferkomitees</a></p><?php endif; ?>
	<div class="tna-hero"><h2>Transferverhandlungen</h2><p>Steuere Vereinsangebot, Spielervertrag und die abschließende Freigabe zentral.</p></div>
	<?php if ($saved): ?><div class="alert alert-success">Die Einstellungen wurden gespeichert.</div><?php endif; ?>
	<?php if ($reversalMessage): ?><div class="alert alert-info"><?= htmlspecialchars($reversalMessage, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
	<form method="post">
		<?=acActionField($acCsrf)?>
		<input type="hidden" name="save_transfer_negotiation" value="1">
		<div class="tna-card"><div class="tna-head">Freigabe und Betrieb</div><div class="tna-body">
			<div class="tna-switch"><div><strong>Transferverhandlungen aktiv</strong><small>Erlaubt Kauf-, Leih- und Vertragsverhandlungen.</small></div><label class="tna-toggle"><input type="checkbox" name="transferoffers_enabled" value="1"<?= $enabled ? ' checked' : '' ?>><span></span></label></div>
			<div class="tna-switch"><div><strong>Adminfreigabe erforderlich</strong><small>Aktiv: Nach Vereins- und Spielerzusage wartet der Transfer auf einen Administrator. Inaktiv: Der Käufer kann ihn direkt abschließen.</small></div><label class="tna-toggle"><input type="checkbox" name="transferoffers_adminapproval_required" value="1"<?= $approval ? ' checked' : '' ?>><span></span></label></div>
		</div></div>
		<div class="tna-card"><div class="tna-head">Fristen</div><div class="tna-body tna-grid"><div class="tna-field"><label>Vereinszusage gültig (Stunden)</label><input type="number" min="24" max="168" name="transferoffers_club_acceptance_hours" value="<?= $hours ?>"></div><div class="tna-field"><label>Wechselsperre (Tage)</label><input type="number" min="0" max="365" name="transferoffers_transfer_stop_days" value="<?= $stopDays ?>"></div></div></div>
		<button class="tna-save" type="submit"<?= $admin['r_demo'] ? ' disabled' : '' ?>>Einstellungen speichern</button>
	</form>
	<?php if (!empty($admin['r_admin']) && empty($admin['r_demo'])): ?>
	<div class="tna-card"><div class="tna-head">Offene Verhandlungen</div><div class="tna-body" style="overflow-x:auto">
		<table class="table"><thead><tr><th>Aktennummer</th><th>Spieler</th><th>Vereine</th><th>Verein / Vertrag / Freigabe</th><th>Versionen</th><th>Frist</th><th>Entscheidung</th></tr></thead><tbody>
		<?php foreach ($activeOffers as $offer): ?>
		<tr><td>RMD-TR-<?= (int) $offer['id'] ?></td>
			<td><?=acEsc($offer['kunstname'] ?: trim($offer['vorname'].' '.$offer['nachname']))?></td>
			<td><?=acEsc($offer['seller'])?> → <?=acEsc($offer['buyer'])?></td>
			<td><?=acEsc(implode(' / ',array($offer['club_status'],$offer['player_status'],$offer['admin_status'])))?></td>
			<td><?= (int) $offer['revisions'] ?></td>
			<td><?= $offer['expires_at'] ? acEsc(date('d.m.Y H:i',(int) $offer['expires_at'])) : '–' ?></td>
			<td><?php if ((int) $offer['admin_approval_pending'] === 1): ?>
				<form method="post">
					<?=acActionField($acCsrf)?>
					<input type="hidden" name="offer_id" value="<?= (int) $offer['id'] ?>">
					<button class="btn btn-success" name="negotiation_approval" value="approve">Freigeben</button>
					<button class="btn btn-danger" name="negotiation_approval" value="decline">Ablehnen</button>
				</form>
			<?php endif; ?></td>
		</tr>
		<?php endforeach; ?>
		<?php if (!$activeOffers): ?><tr><td colspan="7">Keine offenen Verhandlungen.</td></tr><?php endif; ?>
		</tbody></table>
	</div></div>
	<?php endif; ?>
	<div class="tna-card" style="margin-top:18px"><div class="tna-head">Abgeschlossene Transfers prüfen und stornieren</div><div class="tna-body">
		<p>Nur sichere Stornos sind möglich: Spieler müssen noch bei den beteiligten Vereinen sein und dürfen seitdem nicht erneut gewechselt sein. Raten- und Leihtransfers werden bewusst blockiert.</p>
		<table class="table"><thead><tr><th>Datum</th><th>Spieler</th><th>Von → Nach</th><th>Gesamtpaket</th><th>Prüfhinweise</th><th>Storno</th></tr></thead><tbody>
		<?php foreach ($recentTransfers as $t): $pn=trim((string)($t['kunstname'] ?: (($t['vorname'] ?? '').' '.($t['nachname'] ?? '')))); ?>
		<tr><td><?= date('d.m.Y H:i',(int)$t['datum']) ?></td><td><?= htmlspecialchars($pn,ENT_QUOTES,'UTF-8') ?></td><td><?= htmlspecialchars((string)$t['seller_name'],ENT_QUOTES,'UTF-8') ?> → <?= htmlspecialchars((string)$t['buyer_name'],ENT_QUOTES,'UTF-8') ?></td><td><?= number_format((int)$t['directtransfer_amount'],0,',','.') ?> €<?php if((int)$t['directtransfer_player1']>0||(int)$t['directtransfer_player2']>0): ?><br><strong>inkl. Tauschspieler</strong><?php endif; ?></td>
        <td><?php $signal=$signals[$t['id']]??null; if ($signal): ?>
            <?php if ($signal['value']): ?><p>Marktwert heute <?=number_format($signal['value'],0,',','.')?> €
                <?php if ($signal['deviation']!==null): ?> · <?=number_format($signal['deviation'],1,',','.')?> %<?php endif; ?></p><?php endif; ?>
            <p><?=$signal['age']?> Jahre · Stärke <?=$signal['strength']?> · Potenzial <?=$signal['potential']?></p>
            <?php if ($signal['reasons']): ?><ul><?php foreach ($signal['reasons'] as $reason): ?><li><?=acEsc($reason)?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if (!empty($admin['r_admin'])): ?><a href="?site=rmd-team-reviews&amp;kind=transfer&amp;record=<?=(int)$t['id']?>">Prüfung öffnen</a><?php endif; ?>
        <?php endif; ?>
        <?php if (!empty($admin['r_admin']) && empty($admin['r_demo'])):
            $impact = TransferHypeService::findForCompletedTransfer($db,(int) $t['id'],(int) $t['spieler_id'],(int) $t['buyer_club_id'],(int) $t['datum']); ?>
            <?php if ($impact): ?><p>Signing Day · Hype <?= (int) $impact['hype_score'] ?>/100 · <?= (int) $impact['new_fans'] ?> neue Fans</p>
                <p>Sponsorenbonus <?= number_format((int) $impact['sponsor_bonus'],0,',','.') ?> € · Trikotprognose <?= (int) $impact['jersey_preorders'] ?></p><?php endif; ?>
        <?php endif; ?></td>
        <td><form method="post" onsubmit="return confirm('Transfer wirklich vollständig rückgängig machen?');"><?=acActionField($acCsrf)?><input type="hidden" name="reverse_transfer" value="1"><input type="hidden" name="transfer_id" value="<?= (int)$t['id'] ?>"><input name="reversal_reason" required maxlength="255" placeholder="Begründung" style="width:170px"><button class="btn btn-danger" type="submit"<?= $admin['r_demo']?' disabled':'' ?>>Rückgängig</button></form></td></tr>
		<?php endforeach; ?>
		</tbody></table>
	</div></div>

</div>
