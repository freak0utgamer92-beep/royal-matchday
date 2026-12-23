<?php
if (empty($admin['r_admin']) && empty($admin['r_demo'])) throw new RuntimeException('Zugriff verweigert.');
?>
<nav aria-label="Börsenzentrale" class="btn-group" style="margin-bottom:1rem">
    <a class="btn" href="?site=stockmarket-monitor">Börsenmonitor &amp; Einstellungen</a>
    <a class="btn" href="?site=stockmarket-monitor#stock-quality">Datenqualität &amp; Automatisierung</a>
    <a class="btn" href="?site=stockmarket-monitor#stock-clubs">Vereinsverwaltung &amp; Maßnahmen</a>
    <a class="btn" href="?site=stockmarket-investors">Investoren &amp; Medien</a>
</nav>
