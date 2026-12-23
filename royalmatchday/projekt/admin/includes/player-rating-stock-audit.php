<?php
$auditCounts=['players'=>0,'full'=>0,'partial'=>0,'blocked'=>0,'needs_review'=>0,'fm'=>0,'market'=>0,'performance'=>0,'potential'=>0];
$auditReasons=[];
$auditReferences=['matched'=>0,'missing'=>0,'conflict'=>0,'pending_lqi'=>0];
$audited=0;
foreach ($plan['children'] as $entry) {
    $snapshot=$entry['rating']??[];
    if (!isset($snapshot['coverage'])) continue;
    $audited++;
    foreach ($auditCounts as $key=>$_) $auditCounts[$key]+=(int)($snapshot['coverage'][$key]??0);
    foreach ($snapshot['blocked_reasons'] as $reason=>$count) $auditReasons[$reason]=($auditReasons[$reason]??0)+(int)$count;
    $statusKey=$snapshot['reference_status']['status'];
    $auditReferences[$statusKey]++;
}
arsort($auditReasons);
?>
<?php if (!empty($plan['audit_only'])): ?><p>Bestandsprüfung zur Ansicht</p><?php endif; ?>
<?php if (!empty($plan['reset_initial'])): ?><p>Vorschau zur einmaligen administrativen Neufestlegung</p><?php endif; ?>
<dl>
    <dt>Profivereine im ausgewählten Bestand</dt><dd><?=(int)$groupTotal?> · <?=$audited?> ausgewertet</dd>
    <dt>Reale Ligareferenzen 2026/27</dt><dd><?=$auditReferences['matched']+$auditReferences['pending_lqi']?> eindeutig zugeordnet
        · davon <?=$auditReferences['pending_lqi']?> mit offenem LQI · <?=$auditReferences['missing']?> fehlen · <?=$auditReferences['conflict']?> widersprüchlich</dd>
    <dt>Spieler in den ausgewählten Kaderbereichen</dt><dd><?=$auditCounts['players']?> erfasst · <?=$auditCounts['full']?> mit vollständigen Quellen bewertbar
        · <?=$auditCounts['partial']?> mit Teilquellen bewertbar · <?=$auditCounts['blocked']?> blockiert
        · <?=$auditCounts['needs_review']?> Vorschläge mit gesonderter Freigabe</dd>
    <dt>Fehlende Bewertungsgrundlagen</dt><dd>FMInside-Stärke <?=$auditCounts['fm']?> · Marktwert <?=$auditCounts['market']?>
        · Positionsleistung <?=$auditCounts['performance']?> · FM-Karrierepotenzial <?=$auditCounts['potential']?></dd>
</dl>
<?php if ($auditReasons): ?>
    <h5>Gründe für blockierte Bewertungen</h5>
    <ul><?php foreach ($auditReasons as $reason=>$count): ?><li><?=acEsc($reason)?> · <?=$count?></li><?php endforeach; ?></ul>
<?php endif; ?>
