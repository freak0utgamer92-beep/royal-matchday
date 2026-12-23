<?php

echo '<h1>' . escapeOutput(getMessage('stockmarket_investors_navlabel')) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!class_exists('StockMarketService')) {
	throw new Exception('StockMarketService not available.');
}

require __DIR__.'/stockmarket-navigation.inc.php';
$flash = '';
$stockCsrf=$_SESSION['stockmarket_admin_csrf']??=bin2hex(random_bytes(32));
if ($_POST && empty($admin['r_demo']) && (!is_string($_POST['stock_csrf']??null) || !hash_equals($stockCsrf,$_POST['stock_csrf']))) {
    throw new RuntimeException('Bitte öffne die Börsenzentrale erneut.');
}
$stockToken='<input type="hidden" name="stock_csrf" value="'.escapeOutput($stockCsrf).'">';
$uploadDir = BASE_FOLDER . '/uploads/investors';
$uploadWebBase = '../uploads/investors/';

if (!is_dir($uploadDir)) {
	@mkdir($uploadDir, 0775, true);
}

if (!function_exists('sm_inv_valid_slug')) {
	function sm_inv_valid_slug($slug) {
		return (bool) preg_match('/^[a-z0-9][a-z0-9\\-]{1,120}$/', (string) $slug);
	}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($admin['r_demo'])) {
	$mode = isset($_POST['mode']) ? (string) $_POST['mode'] : '';
	$slug = isset($_POST['slug']) ? trim((string) $_POST['slug']) : '';
	if (!sm_inv_valid_slug($slug)) {
		$flash = '<p class="alert alert-danger">Ungültiger Bild-Schlüssel.</p>';
	} else {
		$target = $uploadDir . '/' . $slug . '.jpg';
		if ($mode === 'delete') {
			if (is_file($target)) {
				@unlink($target);
				$flash = '<p class="alert alert-success">Bild gelöscht.</p>';
			} else {
				$flash = '<p class="alert alert-warning">Kein Bild vorhanden.</p>';
			}
		} elseif ($mode === 'upload') {
			if (!isset($_FILES['img']) || !is_array($_FILES['img']) || (int) $_FILES['img']['error'] !== 0) {
				$flash = '<p class="alert alert-danger">Upload fehlgeschlagen.</p>';
			} else {
				$tmp = (string) $_FILES['img']['tmp_name'];
				$size = (int) $_FILES['img']['size'];
				$imgInfo = @getimagesize($tmp);
				if (!$imgInfo || !isset($imgInfo[2]) || !in_array((int) $imgInfo[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP), true)) {
					$flash = '<p class="alert alert-danger">Nur JPG/PNG/WEBP erlaubt.</p>';
				} elseif ($size > 4 * 1024 * 1024) {
					$flash = '<p class="alert alert-danger">Bild ist zu groß (max 4 MB).</p>';
				} else {
					$raw = @file_get_contents($tmp);
					$src = $raw ? @imagecreatefromstring($raw) : false;
					if (!$src) {
						$flash = '<p class="alert alert-danger">Bild konnte nicht verarbeitet werden.</p>';
					} else {
						$w = imagesx($src);
						$h = imagesy($src);
						$side = min($w, $h);
						$cx = (int) floor(($w - $side) / 2);
						$cy = (int) floor(($h - $side) / 2);
						$dst = imagecreatetruecolor(320, 320);
						imagecopyresampled($dst, $src, 0, 0, $cx, $cy, 320, 320, $side, $side);
						if (@imagejpeg($dst, $target, 88)) {
							$flash = '<p class="alert alert-success">Bild gespeichert.</p>';
						} else {
							$flash = '<p class="alert alert-danger">Bild konnte nicht gespeichert werden.</p>';
						}
						imagedestroy($dst);
						imagedestroy($src);
					}
				}
			}
		}
	}
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($admin['r_demo'])) {
	$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
}

$catalog = StockMarketService::getInvestorAssetCatalog();
$investors = isset($catalog['investors']) && is_array($catalog['investors']) ? $catalog['investors'] : array();
$companies = isset($catalog['companies']) && is_array($catalog['companies']) ? $catalog['companies'] : array();

echo $flash;
echo '<p class="muted">Hier können Sie pro Aktionär und pro Firmengruppe ein Bild hinterlegen. Empfohlen: Portrait 1:1, mindestens 320x320.</p>';

function sm_inv_render_rows($rows, $title, $uploadWebBase, $site) {
	echo '<div style="margin:14px 0; border:1px solid #333; border-radius:8px; padding:10px;">';
	echo '<h3 style="margin-top:0;">' . escapeOutput($title) . '</h3>';
	echo '<table class="table table-striped table-bordered">';
	echo '<thead><tr><th>Name</th><th>Land</th><th>Schlüssel</th><th>Bild</th><th>Upload</th><th>Aktion</th></tr></thead><tbody>';
	foreach ($rows as $r) {
		$name = (string) ($r['name'] ?? '');
		$slug = (string) ($r['slug'] ?? '');
		$countryFlag = (string) ($r['country_flag'] ?? '');
		$countryLabel = (string) ($r['country_label'] ?? '');
		$countryKey = (string) ($r['country_key'] ?? '');
		$file = BASE_FOLDER . '/uploads/investors/' . $slug . '.jpg';
		$exists = is_file($file);
		echo '<tr>';
		echo '<td>' . escapeOutput($name) . '</td>';
		echo '<td>' . escapeOutput(trim($countryFlag . ' ' . $countryLabel . ' ' . ($countryKey !== '' ? '(' . $countryKey . ')' : ''))) . '</td>';
		echo '<td><code>' . escapeOutput($slug) . '.jpg</code></td>';
		echo '<td>';
		if ($exists) {
			echo '<img src="' . escapeOutput($uploadWebBase . $slug . '.jpg') . '?t=' . time() . '" style="width:56px;height:56px;object-fit:cover;border-radius:6px;border:1px solid #555;">';
		} else {
			echo '<span class="muted">Kein Bild</span>';
		}
		echo '</td>';
		echo '<td>';
		echo '<form method="post" enctype="multipart/form-data" style="margin:0; display:flex; gap:8px; align-items:center;">';
		echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
		echo $stockToken;
		echo '<input type="hidden" name="mode" value="upload">';
		echo '<input type="hidden" name="slug" value="' . escapeOutput($slug) . '">';
		echo '<input type="file" name="img" accept="image/jpeg,image/png,image/webp" required>';
		echo '<button class="btn btn-small btn-primary" type="submit">Speichern</button>';
		echo '</form>';
		echo '</td>';
		echo '<td>';
		echo '<form method="post" style="margin:0;">';
		echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
		echo $stockToken;
		echo '<input type="hidden" name="mode" value="delete">';
		echo '<input type="hidden" name="slug" value="' . escapeOutput($slug) . '">';
		echo '<button class="btn btn-small" type="submit">Löschen</button>';
		echo '</form>';
		echo '</td>';
		echo '</tr>';
	}
	echo '</tbody></table></div>';
}

sm_inv_render_rows($investors, 'Aktionärsbilder', $uploadWebBase, $site);
sm_inv_render_rows($companies, 'Firmengruppenbilder', $uploadWebBase, $site);

?>
