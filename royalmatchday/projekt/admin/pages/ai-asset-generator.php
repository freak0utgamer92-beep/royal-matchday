<?php
if (!defined('BASE_FOLDER')) {
	exit;
}

require_once(BASE_FOLDER . '/classes/services/AiAssetGeneratorService.class.php');

if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
	@session_start();
}
if (empty($_SESSION['ai_asset_csrf'])) {
	$_SESSION['ai_asset_csrf'] = bin2hex(function_exists('random_bytes') ? random_bytes(16) : openssl_random_pseudo_bytes(16));
}

function aiAssetAdminH($value) {
	return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function aiAssetAdminNum($value) {
	return number_format((float) $value, 0, ',', '.');
}

function aiAssetAdminImg($path) {
	$path = trim((string) $path);
	if ($path === '') return '';
	if (preg_match('/^https?:\/\//i', $path)) return $path;
	return '../' . ltrim(str_replace('\\', '/', $path), '/');
}

$service = new AiAssetGeneratorService($db);
$installed = $service->isInstalled();

if (!$installed) {
	?>
	<div class="ai-asset-admin">
		<div class="ai-asset-alert ai-asset-alert-warn">
			<strong>KI-Asset-Generator noch nicht installiert.</strong><br>
			Bitte zuerst die Migration <em>202608020003 – KI-Asset-Generator installieren</em> unter
			<a href="index.php?site=database-migrations">Datenbank und Migrationen</a> ausführen.
		</div>
	</div>
	<?php
	return;
}

$dashboard = $service->dashboard();
$categories = $service->categories();
$settings = $service->getSettings();
$jobs = $service->listJobs(80);
$reviewCandidates = $service->listCandidates('review', 80);
$approvedCandidates = $service->listCandidates('approved', 40);
$references = $service->references();
$firstCategory = '';
foreach ($categories as $key => $definition) {
	if (!empty($definition['available'])) {
		$firstCategory = $key;
		break;
	}
}
$entities = $firstCategory !== '' ? $service->listEntities($firstCategory, true, 80, '') : array();
$csrf = (string) $_SESSION['ai_asset_csrf'];
$endpoint = 'index.php?site=ai-asset-generator&ajax=1';
?>

<div class="ai-asset-admin" data-ai-asset-admin data-endpoint="<?php echo aiAssetAdminH($endpoint); ?>" data-csrf="<?php echo aiAssetAdminH($csrf); ?>">
	<div class="ai-asset-hero">
		<div>
			<div class="ai-eyebrow">Champions Football Manager · Spielwelt-Automation</div>
			<h1>KI-Asset Generator</h1>
			<p>Erzeuge Porträts, Sponsorlogos und fiktive Spielwelt-Assets aus vorhandenen Datenbankwerten. Jeder Treffer landet zuerst in der Prüfung und wird erst nach deiner Freigabe gespeichert.</p>
		</div>
		<div class="ai-hero-status">
			<span>Provider</span>
			<strong><?php echo aiAssetAdminH(strtoupper((string) $settings['provider'])); ?></strong>
			<small>Heute <?php echo aiAssetAdminNum($dashboard['today_generated']); ?> generiert · <?php echo aiAssetAdminNum($dashboard['today_approved']); ?> bestätigt</small>
		</div>
	</div>

	<div class="ai-asset-tabs" role="tablist">
		<button type="button" class="active" data-ai-section-button="dashboard">Dashboard</button>
		<button type="button" data-ai-section-button="settings">Einstellungen</button>
		<button type="button" data-ai-section-button="generator">Generator</button>
		<button type="button" data-ai-section-button="queue">Warteschlange</button>
		<button type="button" data-ai-section-button="review">Prüfung</button>
		<button type="button" data-ai-section-button="references">Referenzbilder</button>
		<button type="button" data-ai-section-button="approved">Bestätigte Assets</button>
	</div>

	<div class="ai-asset-status" data-ai-status></div>

	<section class="ai-asset-section active" data-ai-section="dashboard">
		<div class="ai-kpi-grid">
			<div class="ai-kpi"><span>Fehlende Bilder</span><strong><?php echo aiAssetAdminNum($dashboard['missing_total']); ?></strong></div>
			<div class="ai-kpi"><span>Zur Prüfung</span><strong><?php echo aiAssetAdminNum($dashboard['review_total']); ?></strong></div>
			<div class="ai-kpi"><span>Queue offen</span><strong><?php echo aiAssetAdminNum($dashboard['queued_total']); ?></strong></div>
			<div class="ai-kpi"><span>Heute abgelehnt</span><strong><?php echo aiAssetAdminNum($dashboard['today_rejected']); ?></strong></div>
		</div>
		<div class="ai-card">
			<h2>Fehlende Assets nach Kategorie</h2>
			<div class="ai-category-grid">
				<?php foreach ($dashboard['categories'] as $key => $row): ?>
					<div class="ai-category-card <?php echo empty($row['available']) ? 'is-disabled' : ''; ?>">
						<span><?php echo aiAssetAdminH($row['label']); ?></span>
						<strong><?php echo aiAssetAdminNum($row['missing']); ?></strong>
						<small><?php echo !empty($row['available']) ? 'bereit' : 'nicht verfügbar'; ?></small>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="ai-asset-section" data-ai-section="settings">
		<form class="ai-card ai-form-grid" data-ai-settings-form>
			<h2>KI-Einstellungen</h2>
			<label>KI-Anbieter
				<select name="provider">
					<option value="openai" <?php echo $settings['provider'] === 'openai' ? 'selected' : ''; ?>>OpenAI</option>
					<option value="gemini" disabled>Gemini (vorbereitet)</option>
					<option value="stability" disabled>Stability AI (vorbereitet)</option>
					<option value="custom" disabled>Eigener Server (vorbereitet)</option>
				</select>
			</label>
			<label>API-Key
				<input type="password" name="openai_api_key" autocomplete="off" placeholder="<?php echo !empty($settings['api_key_set']) ? 'Gespeichert – leer lassen zum Behalten' : 'sk-...'; ?>">
			</label>
			<label>Modell
				<input type="text" name="model" value="<?php echo aiAssetAdminH($settings['model']); ?>">
			</label>
			<label>Qualität
				<select name="quality">
					<option value="medium" <?php echo $settings['quality'] === 'medium' ? 'selected' : ''; ?>>Medium</option>
					<option value="high" <?php echo $settings['quality'] === 'high' ? 'selected' : ''; ?>>High</option>
					<option value="low" <?php echo $settings['quality'] === 'low' ? 'selected' : ''; ?>>Low</option>
				</select>
			</label>
			<label>Varianten pro Datensatz
				<input type="number" min="1" max="6" name="variants" value="<?php echo (int) $settings['variants']; ?>">
			</label>
			<label>Max. Generierungen pro Tag
				<input type="number" min="1" name="daily_limit" value="<?php echo (int) $settings['daily_limit']; ?>">
			</label>
			<label>Max. Bilder pro Auftrag
				<input type="number" min="1" max="500" name="max_per_job" value="<?php echo (int) $settings['max_per_job']; ?>">
			</label>
			<label class="ai-check"><input type="checkbox" name="webp" value="1" <?php echo !empty($settings['webp']) ? 'checked' : ''; ?>> WebP erzeugen</label>
			<label class="ai-check"><input type="checkbox" name="png" value="1" <?php echo !empty($settings['png']) ? 'checked' : ''; ?>> PNG zusätzlich speichern</label>
			<label class="ai-check"><input type="checkbox" name="compression" value="1" <?php echo !empty($settings['compression']) ? 'checked' : ''; ?>> Automatisch komprimieren</label>
			<div class="ai-actions">
				<button type="button" class="ai-btn ai-btn-primary" data-ai-save-settings>Speichern</button>
				<button type="button" class="ai-btn" data-ai-test-provider>Verbindung testen</button>
			</div>
		</form>
	</section>

	<section class="ai-asset-section" data-ai-section="generator">
		<div class="ai-two-col">
			<div class="ai-card">
				<h2>Generator</h2>
				<div class="ai-form-grid compact">
					<label>Kategorie
						<select data-ai-category>
							<?php foreach ($categories as $key => $definition): ?>
								<option value="<?php echo aiAssetAdminH($key); ?>" <?php echo $key === $firstCategory ? 'selected' : ''; ?> <?php echo empty($definition['available']) ? 'disabled' : ''; ?>><?php echo aiAssetAdminH($definition['label']); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label>Asset-Typ
						<select data-ai-asset-type>
							<option value="portrait">Porträt</option>
							<option value="logo">Logo</option>
							<option value="banner">Banner</option>
						</select>
					</label>
					<label>Varianten
						<input type="number" min="1" max="6" data-ai-variants value="<?php echo (int) $settings['variants']; ?>">
					</label>
					<label>Referenzstil
						<input type="text" data-ai-style value="Standard">
					</label>
					<label>Farbpalette
						<input type="text" data-ai-palette placeholder="Automatisch">
					</label>
					<label class="ai-check"><input type="checkbox" data-ai-only-missing checked> Nur Datensätze ohne Bild</label>
					<label class="ai-check"><input type="checkbox" data-ai-transparent> Transparent, falls Logo</label>
				</div>
				<div class="ai-generator-toolbar">
					<input type="search" data-ai-entity-search placeholder="Datensätze suchen ...">
					<button type="button" class="ai-btn" data-ai-reload-entities>Neu laden</button>
				</div>
				<div class="ai-entity-list" data-ai-entity-list>
					<?php foreach ($entities as $entity): ?>
						<label>
							<input type="checkbox" value="<?php echo (int) $entity['id']; ?>" checked>
							<span><?php echo aiAssetAdminH($entity['name']); ?></span>
							<small><?php echo aiAssetAdminH($entity['meta']); ?></small>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="ai-actions">
					<button type="button" class="ai-btn ai-btn-primary" data-ai-create-jobs>Ausgewählte generieren</button>
				</div>
			</div>
			<div class="ai-card">
				<h2>Automatische Promptlogik</h2>
				<p>Die Prompts werden aus Name, Alter, Nationalität, Rolle, Branche und vorhandenen Meta-Daten erstellt. Das System verlangt ausdrücklich vollständig fiktive Assets und keine Ähnlichkeit zu realen Personen.</p>
				<ul class="ai-clean-list">
					<li>Schiedsrichter: Alter, Autorität, Erfahrung</li>
					<li>Scouts/Mitarbeiter: Funktion, Region, Professionalität</li>
					<li>Sponsoren: Firmenname, Branche, Land, Farbstil</li>
					<li>Journalisten/Redaktionen: Presseumfeld, Medium, seriöser Look</li>
				</ul>
			</div>
		</div>
	</section>

	<section class="ai-asset-section" data-ai-section="queue">
		<div class="ai-card">
			<div class="ai-card-head">
				<h2>Warteschlange</h2>
				<button type="button" class="ai-btn ai-btn-primary" data-ai-process-queue>Bis zu 10 Jobs verarbeiten</button>
			</div>
			<table class="ai-table">
				<thead><tr><th>ID</th><th>Kategorie</th><th>Datensatz</th><th>Status</th><th>Varianten</th><th>Fehler</th><th>Erstellt</th></tr></thead>
				<tbody>
				<?php foreach ($jobs as $job): ?>
					<tr>
						<td>#<?php echo (int) $job['id']; ?></td>
						<td><?php echo aiAssetAdminH($job['category']); ?></td>
						<td><?php echo aiAssetAdminH($job['entity_name']); ?></td>
						<td><span class="ai-pill"><?php echo aiAssetAdminH($job['status']); ?></span></td>
						<td><?php echo (int) $job['variant_count']; ?></td>
						<td><?php echo aiAssetAdminH(isset($job['error_message']) ? $job['error_message'] : ''); ?></td>
						<td><?php echo !empty($job['created_at']) ? date('d.m.Y H:i', (int) $job['created_at']) : '-'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</section>

	<section class="ai-asset-section" data-ai-section="review">
		<div class="ai-card">
			<h2>Prüfung</h2>
			<div class="ai-candidate-grid">
				<?php foreach ($reviewCandidates as $candidate): ?>
					<div class="ai-candidate-card" data-candidate-id="<?php echo (int) $candidate['id']; ?>">
						<?php $img = aiAssetAdminImg(isset($candidate['profile_file']) ? $candidate['profile_file'] : ''); ?>
						<?php if ($img): ?><img src="<?php echo aiAssetAdminH($img); ?>" alt="Asset"><?php else: ?><div class="ai-image-empty">kein Bild</div><?php endif; ?>
						<h3><?php echo aiAssetAdminH($candidate['entity_name']); ?></h3>
						<p><?php echo aiAssetAdminH($candidate['category']); ?> · Variante <?php echo (int) $candidate['variant_no']; ?></p>
						<div class="ai-actions small">
							<button type="button" class="ai-btn ai-btn-primary" data-ai-approve="<?php echo (int) $candidate['id']; ?>">Übernehmen</button>
							<button type="button" class="ai-btn" data-ai-regenerate="<?php echo (int) $candidate['id']; ?>">Neu generieren</button>
							<button type="button" class="ai-btn ai-btn-danger" data-ai-reject="<?php echo (int) $candidate['id']; ?>">Löschen</button>
						</div>
					</div>
				<?php endforeach; ?>
				<?php if (!$reviewCandidates): ?><p class="ai-muted">Keine Assets in der Prüfung.</p><?php endif; ?>
			</div>
		</div>
	</section>

	<section class="ai-asset-section" data-ai-section="references">
		<div class="ai-two-col">
			<form class="ai-card" data-ai-reference-form enctype="multipart/form-data">
				<h2>Referenzbild hochladen</h2>
				<div class="ai-form-grid compact">
					<label>Kategorie
						<select name="category">
							<?php foreach ($categories as $key => $definition): ?>
								<option value="<?php echo aiAssetAdminH($key); ?>"><?php echo aiAssetAdminH($definition['label']); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label>Stilgruppe
						<input type="text" name="style_group" value="Standard">
					</label>
					<label>Label
						<input type="text" name="label" placeholder="z. B. Schiri Stadionlicht">
					</label>
					<label>Bilddatei
						<input type="file" name="file" accept="image/jpeg,image/png,image/webp">
					</label>
				</div>
				<button type="button" class="ai-btn ai-btn-primary" data-ai-upload-reference>Referenz speichern</button>
			</form>
			<div class="ai-card">
				<h2>Aktive Referenzen</h2>
				<div class="ai-ref-grid">
					<?php foreach ($references as $reference): ?>
						<div>
							<?php $img = aiAssetAdminImg($reference['file_path']); ?>
							<?php if ($img): ?><img src="<?php echo aiAssetAdminH($img); ?>" alt="Referenz"><?php endif; ?>
							<strong><?php echo aiAssetAdminH($reference['label']); ?></strong>
							<small><?php echo aiAssetAdminH($reference['category']); ?> · <?php echo aiAssetAdminH($reference['style_group']); ?></small>
						</div>
					<?php endforeach; ?>
					<?php if (!$references): ?><p class="ai-muted">Noch keine Referenzbilder vorhanden.</p><?php endif; ?>
				</div>
			</div>
		</div>
	</section>

	<section class="ai-asset-section" data-ai-section="approved">
		<div class="ai-card">
			<h2>Bestätigte Assets</h2>
			<div class="ai-candidate-grid">
				<?php foreach ($approvedCandidates as $candidate): ?>
					<div class="ai-candidate-card is-approved">
						<?php $img = aiAssetAdminImg(isset($candidate['profile_file']) ? $candidate['profile_file'] : ''); ?>
						<?php if ($img): ?><img src="<?php echo aiAssetAdminH($img); ?>" alt="Asset"><?php endif; ?>
						<h3><?php echo aiAssetAdminH($candidate['entity_name']); ?></h3>
						<p><?php echo aiAssetAdminH($candidate['category']); ?></p>
					</div>
				<?php endforeach; ?>
				<?php if (!$approvedCandidates): ?><p class="ai-muted">Noch keine Assets bestätigt.</p><?php endif; ?>
			</div>
		</div>
	</section>
</div>
