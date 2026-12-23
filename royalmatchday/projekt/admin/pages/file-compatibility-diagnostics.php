<?php
/**
 * Admin webspace file and compatibility diagnostics.
 */
if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . getMessage('error_access_denied') . '</p>';
	exit;
}

if (!class_exists('FileCompatibilityDiagnosticsService', false)) {
	require_once BASE_FOLDER . '/classes/services/FileCompatibilityDiagnosticsService.class.php';
}

$report = FileCompatibilityDiagnosticsService::runReport();
$summary = $report['summary'];
$labels = array('error' => 'Fehler', 'warn' => 'Warnungen', 'ok' => 'In Ordnung', 'info' => 'Hinweise');
$statusLabels = array('error' => 'Fehler', 'warn' => 'Prüfen', 'ok' => 'OK', 'info' => 'Info');
?>
<div class="ftg-diagnostics" id="fileCompatibilityDiagnostics">
	<header class="ftg-diagnostics__header">
		<div>
			<h1><i class="fa-solid fa-file-shield"></i> Datei- & Kompatibilitätsdiagnose</h1>
			<p>Prüft den Webspace auf fehlende Dateien, unvollständige Module, Versionskonflikte, ungültiges XML und ungeeignete Servereinstellungen.</p>
		</div>
		<div>
			<a class="btn btn-outline-primary" href="index.php?site=system-diagnostics"><i class="fa-solid fa-stethoscope"></i> System-Diagnose</a>
			<a class="btn btn-primary" href="index.php?site=file-compatibility-diagnostics"><i class="fa-solid fa-arrows-rotate"></i> Neu prüfen</a>
		</div>
	</header>

	<div class="ftg-diagnostics__summary">
		<?php foreach (array('error', 'warn', 'ok', 'info') as $level): ?>
			<div class="ftg-diagnostics__stat">
				<span><?= escapeOutput($labels[$level]) ?></span>
				<strong><?= (int) ($summary[$level] ?? 0) ?></strong>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="ftg-diagnostics__toolbar">
		<i class="fa-solid fa-magnifying-glass"></i>
		<input class="form-control" id="fileDiagnosticsSearch" type="search" placeholder="Datei, Modul oder Fehler suchen..." autocomplete="off">
		<button class="btn btn-primary is-active" type="button" data-diagnostic-filter="problem">Nur Probleme</button>
		<button class="btn btn-outline-primary" type="button" data-diagnostic-filter="all">Alle Prüfungen</button>
	</div>

	<?php foreach ($report['sections'] as $section): ?>
		<section class="ftg-diagnostics__section" data-diagnostic-section>
			<header>
				<h2><?= escapeOutput($section['title']) ?></h2>
				<span><?= count($section['items']) ?> Prüfungen</span>
			</header>
			<div>
				<?php foreach ($section['items'] as $item): ?>
					<?php
						$level = isset($statusLabels[$item['level']]) ? $item['level'] : 'info';
						$search = strtolower(implode(' ', array($item['title'], $item['problem'], $item['impact'], $item['solution'], $item['path'])));
					?>
					<article class="ftg-diagnostic ftg-diagnostic--<?= escapeOutput($level) ?>"
						data-diagnostic-level="<?= escapeOutput($level) ?>"
						data-diagnostic-search="<?= escapeOutput($search) ?>">
						<span class="ftg-diagnostic__status"><?= escapeOutput($statusLabels[$level]) ?></span>
						<div>
							<h3><?= escapeOutput($item['title']) ?></h3>
							<p><?= nl2br(escapeOutput($item['problem'])) ?></p>
							<?php if (strlen($item['path'])): ?><code><?= escapeOutput($item['path']) ?></code><?php endif; ?>
						</div>
						<div>
							<h3>Was funktioniert deshalb nicht?</h3>
							<p><?= nl2br(escapeOutput($item['impact'])) ?></p>
						</div>
						<div class="ftg-diagnostic__solution">
							<h3>Fehlerlösung</h3>
							<p><?= nl2br(escapeOutput($item['solution'])) ?></p>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endforeach; ?>

	<div class="alert alert-info">
		<strong>Wichtig:</strong> Die Diagnose verändert keine Dateien. Nach einem Upload oder einer Modulkorrektur bitte den Admin-Cache leeren und die Prüfung erneut starten.
	</div>
</div>
<script>
(function () {
	var root = document.getElementById('fileCompatibilityDiagnostics');
	if (!root) return;
	var search = document.getElementById('fileDiagnosticsSearch');
	var filter = 'problem';
	var buttons = root.querySelectorAll('[data-diagnostic-filter]');

	function applyFilter() {
		var query = (search.value || '').toLowerCase().trim();
		var sections = root.querySelectorAll('[data-diagnostic-section]');
		for (var s = 0; s < sections.length; s++) {
			var visible = 0;
			var items = sections[s].querySelectorAll('.ftg-diagnostic');
			for (var i = 0; i < items.length; i++) {
				var level = items[i].getAttribute('data-diagnostic-level');
				var text = items[i].getAttribute('data-diagnostic-search') || '';
				var matchesLevel = filter === 'all' || level === 'error' || level === 'warn';
				var matchesSearch = !query || text.indexOf(query) !== -1;
				items[i].style.display = matchesLevel && matchesSearch ? '' : 'none';
				if (matchesLevel && matchesSearch) visible++;
			}
			sections[s].style.display = visible ? '' : 'none';
		}
	}

	for (var b = 0; b < buttons.length; b++) {
		buttons[b].addEventListener('click', function () {
			filter = this.getAttribute('data-diagnostic-filter');
			for (var j = 0; j < buttons.length; j++) {
				buttons[j].classList.toggle('btn-primary', buttons[j] === this);
				buttons[j].classList.toggle('btn-outline-primary', buttons[j] !== this);
			}
			applyFilter();
		});
	}
	search.addEventListener('input', applyFilter);
	applyFilter();
})();
</script>
