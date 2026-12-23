<?php

require_once __DIR__ . '/OpenAiImageProvider.class.php';

class AiAssetGeneratorService {
	const MIGRATION_ID = '202608020003';
	const DEFAULT_MODEL = 'gpt-image-2';

	private $db;
	private $root;

	public function __construct(DbConnection $db) {
		$this->db = $db;
		$this->root = dirname(__DIR__, 2);
	}

	public function isInstalled() {
		return $this->tableExists('ai_asset_job') && $this->tableExists('ai_asset_candidate');
	}

	public function categories() {
		$definitions = array(
			'referees' => array('label' => 'Schiedsrichter', 'tables' => array('referee'), 'image' => array('picture'), 'folder' => 'referee', 'type' => 'portrait', 'meta' => array('age','nation','attr_autoritaet','attr_erfahrung_spiele')),
			'sponsors' => array('label' => 'Sponsoren', 'tables' => array('sponsor'), 'image' => array('bild','logo'), 'folder' => 'sponsor', 'type' => 'logo', 'meta' => array('liga_id')),
			'scouts' => array('label' => 'Scouts', 'tables' => array('scouting_scouts'), 'image' => array('picture'), 'folder' => 'scouting', 'type' => 'portrait', 'meta' => array('age','nationality','specialization','experience','talent_rating')),
			'youth_scouts' => array('label' => 'Jugendscouts', 'tables' => array('youthscout'), 'image' => array('picture'), 'folder' => 'youthscout', 'type' => 'portrait', 'meta' => array('expertise','speciality')),
			'journalists' => array('label' => 'Journalisten', 'tables' => array('media_journalist','social_feed_journalist'), 'image' => array('picture'), 'folder' => 'media', 'type' => 'portrait', 'meta' => array('age','specialization','credibility','experience')),
			'newsrooms' => array('label' => 'Medienredaktionen', 'tables' => array('media_newsroom'), 'image' => array('logo'), 'folder' => 'media', 'type' => 'logo', 'meta' => array()),
			'staff' => array('label' => 'Vereinsmitarbeiter & Vorstände', 'tables' => array('staff_member'), 'image' => array('picture'), 'folder' => 'staff', 'type' => 'portrait', 'meta' => array('age','nationality','position','strength','experience')),
			'trainers' => array('label' => 'Trainer', 'tables' => array('trainer'), 'image' => array('picture'), 'folder' => 'trainer', 'type' => 'portrait', 'meta' => array('p_technique','p_stamina')),
			'shareholders' => array('label' => 'Aktionäre', 'tables' => array('stockmarket_investor','stockmarket_investors','shareholder'), 'image' => array('picture','logo'), 'folder' => 'shareholders', 'type' => 'portrait', 'meta' => array('age','nationality','wealth','risk')),
			'fanclubs' => array('label' => 'Fanclubs', 'tables' => array('fanclub'), 'image' => array('logo','picture'), 'folder' => 'fanclubs', 'type' => 'logo', 'meta' => array('country','city')),
			'moderators' => array('label' => 'Moderatoren', 'tables' => array('moderator','media_moderator'), 'image' => array('picture'), 'folder' => 'moderators', 'type' => 'portrait', 'meta' => array('age','nationality'))
		);
		$out = array();
		foreach ($definitions as $key => $definition) {
			$definition['key'] = $key;
			$definition['table'] = '';
			$definition['image_column'] = '';
			foreach ($definition['tables'] as $table) {
				if ($this->tableExists($table)) { $definition['table'] = $table; break; }
			}
			if ($definition['table'] !== '') {
				$columns = $this->columns($definition['table']);
				foreach ($definition['image'] as $imageColumn) {
					if (isset($columns[$imageColumn])) { $definition['image_column'] = $imageColumn; break; }
				}
				$definition['available'] = ($definition['image_column'] !== '' && isset($columns['id']) && isset($columns['name']));
				$definition['missing'] = $definition['available'] ? $this->countMissing($definition['table'], $definition['image_column']) : 0;
			} else {
				$definition['available'] = false;
				$definition['missing'] = 0;
			}
			$out[$key] = $definition;
		}
		return $out;
	}

	public function dashboard() {
		$usageToday = 0; $approvedToday = 0; $rejectedToday = 0; $queued = 0;
		$review = 0;
		if ($this->isInstalled()) {
			$start = strtotime('today');
			$usageToday = $this->scalar("SELECT COALESCE(SUM(image_count),0) FROM ai_asset_usage WHERE created_at >= " . (int) $start);
			$approvedToday = $this->scalar("SELECT COUNT(*) FROM ai_asset_candidate WHERE status='approved' AND reviewed_at >= " . (int) $start);
			$rejectedToday = $this->scalar("SELECT COUNT(*) FROM ai_asset_candidate WHERE status='rejected' AND reviewed_at >= " . (int) $start);
			$queued = $this->scalar("SELECT COUNT(*) FROM ai_asset_job WHERE status IN ('queued','generating')");
			$review = $this->scalar("SELECT COUNT(*) FROM ai_asset_candidate WHERE status='review'");
		}
		$categories = $this->categories();
		$missing = 0;
		foreach ($categories as $category) {
			$missing += isset($category['missing']) ? (int) $category['missing'] : 0;
		}
		return array('categories' => $categories, 'missing_total' => $missing, 'today_generated' => $usageToday, 'today_approved' => $approvedToday, 'today_rejected' => $rejectedToday, 'queued' => $queued, 'queued_total' => $queued, 'review_total' => $review);
	}

	public function getSettings() {
		$defaults = array('provider' => 'openai', 'model' => self::DEFAULT_MODEL, 'daily_limit' => '500', 'max_per_job' => '100', 'variants' => '3', 'quality' => 'medium', 'webp' => '1', 'png' => '1', 'compression' => '1');
		if (!$this->tableExists('ai_asset_setting')) return $defaults + array('api_key_set' => false);
		$result = $this->db->connection->query("SELECT setting_key,setting_value,is_secret FROM ai_asset_setting");
		if ($result) while ($row = $result->fetch_assoc()) {
			if ((int) $row['is_secret'] === 0) $defaults[$row['setting_key']] = $row['setting_value'];
			if ($row['setting_key'] === 'openai_api_key' && $row['setting_value'] !== '') $defaults['api_key_set'] = true;
		}
		if (!isset($defaults['api_key_set'])) $defaults['api_key_set'] = false;
		return $defaults;
	}

	public function saveSettings(array $values) {
		$this->requireInstalled();
		$allowed = array('provider','model','daily_limit','max_per_job','variants','quality','webp','png','compression');
		foreach ($allowed as $key) {
			if (!array_key_exists($key, $values)) continue;
			$value = trim((string) $values[$key]);
			if (in_array($key, array('daily_limit','max_per_job','variants'), true)) $value = (string) max(1, (int) $value);
			$this->setSetting($key, $value, false);
		}
		if (isset($values['openai_api_key']) && trim((string) $values['openai_api_key']) !== '') {
			$this->setSetting('openai_api_key', $this->encrypt(trim((string) $values['openai_api_key'])), true);
		}
	}

	public function testProvider() {
		$provider = $this->provider();
		return $provider->testConnection();
	}

	public function listEntities($category, $onlyMissing = true, $limit = 100, $search = '') {
		$definition = $this->category($category);
		$columns = $this->columns($definition['table']);
		$select = array('id','name',$definition['image_column']);
		foreach ($definition['meta'] as $column) if (isset($columns[$column])) $select[] = $column;
		$where = array();
		if ($onlyMissing) $where[] = "COALESCE(TRIM(`" . $definition['image_column'] . "`),'')=''";
		if ($search !== '') $where[] = "`name` LIKE '%" . $this->db->connection->real_escape_string($search) . "%'";
		$sql = "SELECT `" . implode('`,`', array_unique($select)) . "` FROM `" . $definition['table'] . "`";
		if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
		$sql .= ' ORDER BY name ASC LIMIT ' . max(1, min(500, (int) $limit));
		$result = $this->db->connection->query($sql); $rows = array();
		if ($result) while ($row = $result->fetch_assoc()) {
			$meta = array();
			foreach ($definition['meta'] as $column) {
				if (isset($row[$column]) && trim((string) $row[$column]) !== '') {
					$meta[] = $column . ': ' . $row[$column];
				}
			}
			$row['meta'] = implode(' · ', array_slice($meta, 0, 4));
			$rows[] = $row;
		}
		return $rows;
	}

	public function createJobs($category, array $entityIds, $variants, $assetType, array $options, $adminId) {
		$this->requireInstalled();
		$definition = $this->category($category);
		$settings = $this->getSettings();
		$entityIds = array_values(array_unique(array_filter(array_map('intval', $entityIds))));
		$max = max(1, min(500, (int) $settings['max_per_job']));
		$entityIds = array_slice($entityIds, 0, $max);
		$variants = max(1, min(4, (int) $variants));
		$created = 0;
		$stmt = $this->db->connection->prepare("INSERT INTO ai_asset_job (category,entity_table,entity_id,entity_name,asset_type,provider,model,variant_count,status,options_json,created_by,created_at) VALUES (?,?,?,?,?,?,?,?, 'queued',?,?,?)");
		foreach ($entityIds as $entityId) {
			$row = $this->entity($definition, $entityId); if (!$row) continue;
			$provider = isset($settings['provider']) ? $settings['provider'] : 'openai';
			$model = isset($settings['model']) ? $settings['model'] : self::DEFAULT_MODEL;
			$name = (string) $row['name']; $json = json_encode($options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $now = time();
			$stmt->bind_param('ssissssisii', $category, $definition['table'], $entityId, $name, $assetType, $provider, $model, $variants, $json, $adminId, $now);
			if ($stmt->execute()) $created++;
		}
		$stmt->close();
		return $created;
	}

	public function processNext() {
		$this->requireInstalled();
		$settings = $this->getSettings();
		$used = (int) $this->scalar("SELECT COALESCE(SUM(image_count),0) FROM ai_asset_usage WHERE created_at >= " . (int) strtotime('today'));
		if ($used >= (int) $settings['daily_limit']) throw new RuntimeException('Das Tageslimit von ' . (int) $settings['daily_limit'] . ' Bildern ist erreicht.');
		$result = $this->db->connection->query("SELECT * FROM ai_asset_job WHERE status IN ('queued','generating') AND (completed_count+failed_count)<variant_count ORDER BY id ASC LIMIT 1");
		$job = $result ? $result->fetch_assoc() : null;
		if (!$job) return array('processed' => false, 'queue' => $this->listJobs());
		$this->db->connection->query("UPDATE ai_asset_job SET status='generating',started_at=IF(started_at=0," . time() . ",started_at) WHERE id=" . (int) $job['id']);
		try {
			$definition = $this->category($job['category']);
			$entity = $this->entity($definition, (int) $job['entity_id']);
			if (!$entity) throw new RuntimeException('Der Datensatz existiert nicht mehr.');
			$options = json_decode((string) $job['options_json'], true); if (!is_array($options)) $options = array();
			$prompt = trim((string) $job['prompt_override']);
			if ($prompt === '') $prompt = $this->buildPrompt($definition, $entity, $options);
			$options['quality'] = isset($settings['quality']) ? $settings['quality'] : 'medium';
			$options['transparent'] = ($definition['type'] === 'logo' && !empty($options['transparent']));
			$binary = $this->provider()->generate($prompt, $options);
			$variant = (int) $job['completed_count'] + (int) $job['failed_count'] + 1;
			$files = $this->storeCandidate($job, $variant, $binary);
			$hash = $this->perceptualHash($files['thumb_absolute']);
			$similarity = $this->duplicateSimilarity($job['category'], $hash);
			$stmt = $this->db->connection->prepare("INSERT INTO ai_asset_candidate (job_id,variant_no,provider,model,prompt_text,original_file,web_file,profile_file,thumb_file,perceptual_hash,similarity_score,status,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,'review',?)");
			$now = time(); $stmt->bind_param('iissssssssdi', $job['id'], $variant, $job['provider'], $job['model'], $prompt, $files['original'], $files['web'], $files['profile'], $files['thumb'], $hash, $similarity, $now); $stmt->execute(); $stmt->close();
			$this->db->connection->query("INSERT INTO ai_asset_usage (provider,model,operation,image_count,job_id,created_at) VALUES ('" . $this->db->connection->real_escape_string($job['provider']) . "','" . $this->db->connection->real_escape_string($job['model']) . "','generation',1," . (int) $job['id'] . "," . $now . ")");
			$this->db->connection->query("UPDATE ai_asset_job SET completed_count=completed_count+1,status=IF(completed_count+failed_count+1>=variant_count,'review','generating'),finished_at=IF(completed_count+failed_count+1>=variant_count," . $now . ",0) WHERE id=" . (int) $job['id']);
		} catch (Throwable $e) {
			$error = $this->db->connection->real_escape_string(substr($e->getMessage(), 0, 1500));
			$this->db->connection->query("UPDATE ai_asset_job SET failed_count=failed_count+1,error_message='" . $error . "',status=IF(completed_count+failed_count+1>=variant_count,'failed','generating'),finished_at=IF(completed_count+failed_count+1>=variant_count," . time() . ",0) WHERE id=" . (int) $job['id']);
			throw $e;
		}
		return array('processed' => true, 'queue' => $this->listJobs());
	}

	public function listJobs($limit = 100) {
		if (!$this->isInstalled()) return array();
		$result = $this->db->connection->query("SELECT * FROM ai_asset_job ORDER BY id DESC LIMIT " . max(1, min(500, (int) $limit))); $rows = array();
		if ($result) while ($row = $result->fetch_assoc()) $rows[] = $row;
		return $rows;
	}

	public function listCandidates($status = 'review', $limit = 100) {
		if (!$this->isInstalled()) return array();
		$status = $this->db->connection->real_escape_string($status);
		$sql = "SELECT c.*,j.category,j.entity_table,j.entity_id,j.entity_name,j.asset_type FROM ai_asset_candidate c JOIN ai_asset_job j ON j.id=c.job_id WHERE c.status='" . $status . "' ORDER BY c.id DESC LIMIT " . max(1, min(500, (int) $limit));
		$result = $this->db->connection->query($sql); $rows = array();
		if ($result) while ($row = $result->fetch_assoc()) $rows[] = $row;
		return $rows;
	}

	public function approve($candidateId, $adminId) {
		$candidate = $this->candidate($candidateId); if (!$candidate) throw new RuntimeException('Bildvariante nicht gefunden.');
		if ($candidate['status'] !== 'review') throw new RuntimeException('Diese Bildvariante wurde bereits bearbeitet.');
		$definition = $this->category($candidate['category']);
		$source = $this->absolute($candidate['profile_file']); if (!is_file($source)) throw new RuntimeException('Die Bilddatei fehlt.');
		$targetDir = $this->root . '/uploads/' . $definition['folder']; $this->ensureDirectory($targetDir);
		$extension = strtolower(pathinfo($source, PATHINFO_EXTENSION)) ?: 'webp';
		$fileName = preg_replace('/[^a-z0-9-]+/i', '-', $candidate['category'] . '-' . $candidate['entity_id'] . '-' . time()) . '.' . $extension;
		$target = $targetDir . '/' . $fileName;
		if (!copy($source, $target)) throw new RuntimeException('Das freigegebene Bild konnte nicht in den Zielordner kopiert werden.');
		$previous = '';
		$result = $this->db->connection->query("SELECT `" . $definition['image_column'] . "` AS image_value FROM `" . $definition['table'] . "` WHERE id=" . (int) $candidate['entity_id']);
		if ($result && ($row = $result->fetch_assoc())) $previous = (string) $row['image_value'];
		$stmt = $this->db->connection->prepare("UPDATE `" . $definition['table'] . "` SET `" . $definition['image_column'] . "`=? WHERE id=?"); $entityId = (int) $candidate['entity_id']; $stmt->bind_param('si', $fileName, $entityId); $stmt->execute(); $stmt->close();
		$now = time();
		$this->db->connection->query("UPDATE ai_asset_candidate SET status='approved',reviewed_at=" . $now . ",reviewed_by=" . (int) $adminId . " WHERE id=" . (int) $candidateId);
		$this->db->connection->query("UPDATE ai_asset_candidate SET status='rejected',reviewed_at=" . $now . ",reviewed_by=" . (int) $adminId . " WHERE job_id=" . (int) $candidate['job_id'] . " AND id<>" . (int) $candidateId . " AND status='review'");
		$this->db->connection->query("UPDATE ai_asset_job SET status='approved',finished_at=" . $now . " WHERE id=" . (int) $candidate['job_id']);
		$stmt = $this->db->connection->prepare("INSERT INTO ai_asset_assignment (candidate_id,category,entity_table,entity_id,column_name,previous_value,assigned_value,assigned_by,assigned_at) VALUES (?,?,?,?,?,?,?,?,?)");
		$stmt->bind_param('ississsii', $candidateId, $candidate['category'], $definition['table'], $entityId, $definition['image_column'], $previous, $fileName, $adminId, $now); $stmt->execute(); $stmt->close();
		return $fileName;
	}

	public function setCandidateStatus($candidateId, $status, $adminId) {
		if (!in_array($status, array('rejected','review'), true)) throw new InvalidArgumentException('Ungültiger Prüfstatus.');
		$candidate = $this->candidate($candidateId); if (!$candidate) throw new RuntimeException('Bildvariante nicht gefunden.');
		$stmt = $this->db->connection->prepare("UPDATE ai_asset_candidate SET status=?,reviewed_at=?,reviewed_by=? WHERE id=?"); $now = time(); $stmt->bind_param('siii', $status, $now, $adminId, $candidateId); $stmt->execute(); $stmt->close();
		if ($status === 'rejected') {
			$remaining = $this->scalar("SELECT COUNT(*) FROM ai_asset_candidate WHERE job_id=" . (int) $candidate['job_id'] . " AND status='review'");
			if ($remaining === 0) $this->db->connection->query("UPDATE ai_asset_job SET status='rejected',finished_at=" . $now . " WHERE id=" . (int) $candidate['job_id']);
		}
	}

	public function regenerate($candidateId, array $adjustments, $adminId) {
		$candidate = $this->candidate($candidateId); if (!$candidate) throw new RuntimeException('Bildvariante nicht gefunden.');
		$options = array('adjustments' => array_values(array_filter(array_map('trim', $adjustments))));
		return $this->createJobs($candidate['category'], array((int) $candidate['entity_id']), 1, $candidate['asset_type'], $options, $adminId);
	}

	public function uploadReference($category, $styleGroup, $label, array $file, $adminId) {
		$this->requireInstalled(); $this->category($category);
		if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) throw new RuntimeException('Keine Referenzdatei empfangen.');
		$info = @getimagesize($file['tmp_name']); if (!$info || !in_array($info[2], array(IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP), true)) throw new RuntimeException('Nur JPG, PNG und WebP sind als Referenz erlaubt.');
		$dir = $this->root . '/uploads/ai-asset-references/' . $category; $this->ensureDirectory($dir);
		$ext = image_type_to_extension($info[2], false); $name = 'reference-' . time() . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
		if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Referenzbild konnte nicht gespeichert werden.');
		$path = 'uploads/ai-asset-references/' . $category . '/' . $name; $mime = isset($info['mime']) ? $info['mime'] : ''; $now = time();
		$stmt = $this->db->connection->prepare("INSERT INTO ai_asset_reference (category,style_group,label,file_path,mime_type,width,height,active,created_by,created_at) VALUES (?,?,?,?,?,?,?,1,?,?)"); $stmt->bind_param('sssssiiii', $category, $styleGroup, $label, $path, $mime, $info[0], $info[1], $adminId, $now); $stmt->execute(); $stmt->close();
	}

	public function references() {
		if (!$this->tableExists('ai_asset_reference')) return array();
		$result = $this->db->connection->query("SELECT * FROM ai_asset_reference ORDER BY category,style_group,id DESC"); $rows = array(); if ($result) while ($row = $result->fetch_assoc()) $rows[] = $row; return $rows;
	}

	private function buildPrompt(array $definition, array $entity, array $options) {
		$meta = array(); foreach ($definition['meta'] as $column) if (isset($entity[$column]) && trim((string) $entity[$column]) !== '') $meta[] = $column . ': ' . $entity[$column];
		$style = isset($options['style']) ? trim((string) $options['style']) : 'FTG Standard';
		$adjustments = !empty($options['adjustments']) && is_array($options['adjustments']) ? implode(', ', $options['adjustments']) : '';
		if ($definition['type'] === 'logo') {
			$prompt = 'Erstelle ein vollständig fiktives, professionelles Fußball-Branding-Logo für „' . $entity['name'] . '“. Klare Vektorwirkung, eigenständige Formen, gut lesbar, keine realen Marken oder geschützten Logos, keine Mockup-Szene. Stil: ' . $style . '. ';
			if (!empty($options['palette'])) $prompt .= 'Farbpalette: ' . $options['palette'] . '. ';
			if (!empty($options['asset_format'])) $prompt .= 'Ausgabeart: ' . $options['asset_format'] . '. ';
		} else {
			$role = rtrim($definition['label'], 's');
			$prompt = 'Erstelle ein fotorealistisches, vollständig fiktives professionelles Porträt für die Fußballmanager-Spielwelt. Rolle: ' . $role . '. Name dient nur der Zuordnung: ' . $entity['name'] . '. ' . implode('; ', $meta) . '. Professionelles Auftreten, natürliche Hautstruktur, neutrale Studiobeleuchtung, Brustbild, ruhiger sportlicher Hintergrund. Keine Ähnlichkeit zu einer realen oder bekannten Person. Stil: ' . $style . '. ';
		}
		if ($adjustments !== '') $prompt .= 'Gewünschte Anpassungen: ' . $adjustments . '. ';
		$references = $this->activeReferenceLabels($definition['key']); if ($references) $prompt .= 'Stilreferenzen im Admin: ' . implode(', ', $references) . '. Übernimm nur Stilmerkmale wie Licht, Outfit und Hintergrund, niemals Identität oder Gesicht.';
		return trim($prompt);
	}

	private function storeCandidate(array $job, $variant, $binary) {
		$info = @getimagesizefromstring($binary); if (!$info) throw new RuntimeException('Generierte Datei ist kein gültiges Bild.');
		$settings = $this->getSettings();
		$useWebp = !empty($settings['webp']) && function_exists('imagewebp');
		$compress = !empty($settings['compression']);
		$relativeDir = 'uploads/ai-assets/' . preg_replace('/[^a-z0-9_-]/i', '', $job['category']) . '/' . (int) $job['entity_id'];
		$dir = $this->root . '/' . $relativeDir; $this->ensureDirectory($dir);
		$base = 'job-' . (int) $job['id'] . '-v' . (int) $variant . '-' . time();
		$original = $relativeDir . '/' . $base . '.png'; file_put_contents($this->root . '/' . $original, $binary, LOCK_EX);
		$files = array('original' => $original);
		if (function_exists('imagecreatefromstring')) {
			$source = imagecreatefromstring($binary);
			foreach (array('web' => 512, 'profile' => 256, 'thumb' => 128) as $key => $size) {
				$target = imagecreatetruecolor($size, $size); imagealphablending($target, false); imagesavealpha($target, true); $clear = imagecolorallocatealpha($target, 0, 0, 0, 127); imagefill($target, 0, 0, $clear);
				$scale = max($size / imagesx($source), $size / imagesy($source)); $sw = (int) round($size / $scale); $sh = (int) round($size / $scale); $sx = max(0, (int) floor((imagesx($source)-$sw)/2)); $sy = max(0, (int) floor((imagesy($source)-$sh)/2));
				imagecopyresampled($target, $source, 0, 0, $sx, $sy, $size, $size, $sw, $sh);
				$extension = $useWebp ? 'webp' : 'png'; $relative = $relativeDir . '/' . $base . '-' . $key . '.' . $extension; $absolute = $this->root . '/' . $relative;
				if ($extension === 'webp') imagewebp($target, $absolute, $compress ? 86 : 100); else imagepng($target, $absolute, $compress ? 6 : 0);
				imagedestroy($target); $files[$key] = $relative;
			}
			imagedestroy($source);
		} else {
			$files['web'] = $files['profile'] = $files['thumb'] = $original;
		}
		$files['thumb_absolute'] = $this->root . '/' . $files['thumb']; return $files;
	}

	private function perceptualHash($file) {
		if (!function_exists('imagecreatefromstring') || !is_file($file)) return hash_file('sha256', $file);
		$image = @imagecreatefromstring(file_get_contents($file)); if (!$image) return '';
		$small = imagecreatetruecolor(9, 8); imagecopyresampled($small, $image, 0, 0, 0, 0, 9, 8, imagesx($image), imagesy($image)); $bits = '';
		for ($y=0;$y<8;$y++) for ($x=0;$x<8;$x++) { $a=imagecolorat($small,$x,$y); $b=imagecolorat($small,$x+1,$y); $ga=((($a>>16)&255)*3+(($a>>8)&255)*6+($a&255)); $gb=((($b>>16)&255)*3+(($b>>8)&255)*6+($b&255)); $bits .= $ga>$gb?'1':'0'; }
		imagedestroy($small); imagedestroy($image); $hex=''; for($i=0;$i<64;$i+=4)$hex.=dechex(bindec(substr($bits,$i,4))); return $hex;
	}

	private function duplicateSimilarity($category, $hash) {
		if ($hash === '' || !$this->tableExists('ai_asset_candidate')) return 0;
		$category = $this->db->connection->real_escape_string($category); $result = $this->db->connection->query("SELECT c.perceptual_hash FROM ai_asset_candidate c JOIN ai_asset_job j ON j.id=c.job_id WHERE c.status='approved' AND j.category='".$category."' AND c.perceptual_hash<>'' ORDER BY c.id DESC LIMIT 300"); $best=0;
		if ($result) while($row=$result->fetch_assoc()){ $other=$row['perceptual_hash']; if(strlen($other)!==strlen($hash))continue; $distance=0; for($i=0;$i<strlen($hash);$i++)$distance+=substr_count(decbin(hexdec($hash[$i])^hexdec($other[$i])),'1'); $score=max(0,100-($distance/64*100)); if($score>$best)$best=$score; }
		return round($best,3);
	}

	private function provider() {
		$settings = $this->getSettings(); $provider = isset($settings['provider']) ? $settings['provider'] : 'openai';
		if ($provider !== 'openai') throw new RuntimeException('Der Anbieter „' . $provider . '“ ist vorbereitet, aber noch nicht installiert.');
		$key = $this->getSecretSetting('openai_api_key'); return new OpenAiImageProvider($key, isset($settings['model']) ? $settings['model'] : self::DEFAULT_MODEL);
	}

	private function category($key) {
		$categories = $this->categories(); if (!isset($categories[$key]) || !$categories[$key]['available']) throw new RuntimeException('Kategorie nicht verfügbar. Bitte zuerst Migration ' . self::MIGRATION_ID . ' ausführen.'); return $categories[$key];
	}

	private function entity(array $definition, $id) {
		$result = $this->db->connection->query("SELECT * FROM `" . $definition['table'] . "` WHERE id=" . (int) $id . " LIMIT 1"); return $result ? $result->fetch_assoc() : null;
	}

	private function candidate($id) {
		$result = $this->db->connection->query("SELECT c.*,j.category,j.entity_table,j.entity_id,j.entity_name,j.asset_type FROM ai_asset_candidate c JOIN ai_asset_job j ON j.id=c.job_id WHERE c.id=" . (int) $id . " LIMIT 1"); return $result ? $result->fetch_assoc() : null;
	}

	private function activeReferenceLabels($category) {
		if (!$this->tableExists('ai_asset_reference')) return array(); $category=$this->db->connection->real_escape_string($category); $result=$this->db->connection->query("SELECT label,style_group FROM ai_asset_reference WHERE active=1 AND category='".$category."' ORDER BY id DESC LIMIT 12"); $out=array(); if($result)while($row=$result->fetch_assoc())$out[]=$row['style_group'].': '.$row['label']; return $out;
	}

	private function setSetting($key, $value, $secret) {
		$stmt=$this->db->connection->prepare("INSERT INTO ai_asset_setting (setting_key,setting_value,is_secret,updated_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),is_secret=VALUES(is_secret),updated_at=VALUES(updated_at)"); $flag=$secret?1:0; $now=time(); $stmt->bind_param('ssii',$key,$value,$flag,$now); $stmt->execute(); $stmt->close();
	}

	private function getSecretSetting($key) {
		$stmt=$this->db->connection->prepare("SELECT setting_value FROM ai_asset_setting WHERE setting_key=? AND is_secret=1 LIMIT 1"); $stmt->bind_param('s',$key); $stmt->execute(); $result=$stmt->get_result(); $row=$result?$result->fetch_assoc():null; $stmt->close(); return $row?$this->decrypt($row['setting_value']):'';
	}

	private function encryptionKey() {
		$file=$this->root.'/generated/ai_asset_secret.key'; if(is_file($file)){ $key=base64_decode(trim(file_get_contents($file)),true); if($key!==false&&strlen($key)===32)return $key; }
		$this->ensureDirectory($this->root.'/generated');
		$key=random_bytes(32); if(file_put_contents($file,base64_encode($key),LOCK_EX)===false)throw new RuntimeException('Verschlüsselungsschlüssel konnte in generated/ nicht gespeichert werden.'); @chmod($file,0600); return $key;
	}

	private function encrypt($plain) {
		if(!function_exists('openssl_encrypt'))throw new RuntimeException('OpenSSL wird für die sichere API-Key-Speicherung benötigt.'); $iv=random_bytes(12); $tag=''; $cipher=openssl_encrypt($plain,'aes-256-gcm',$this->encryptionKey(),OPENSSL_RAW_DATA,$iv,$tag); if($cipher===false)throw new RuntimeException('API-Key konnte nicht verschlüsselt werden.'); return base64_encode($iv.$tag.$cipher);
	}

	private function decrypt($encoded) {
		$raw=base64_decode($encoded,true); if($raw===false||strlen($raw)<29)return ''; $iv=substr($raw,0,12);$tag=substr($raw,12,16);$cipher=substr($raw,28);$plain=openssl_decrypt($cipher,'aes-256-gcm',$this->encryptionKey(),OPENSSL_RAW_DATA,$iv,$tag); return $plain===false?'':$plain;
	}

	private function countMissing($table,$column){ return (int)$this->scalar("SELECT COUNT(*) FROM `".$table."` WHERE COALESCE(TRIM(`".$column."`),'')=''"); }
	private function scalar($sql){ $r=$this->db->connection->query($sql); if(!$r)return 0; $row=$r->fetch_row(); return isset($row[0])?(int)$row[0]:0; }
	private function tableExists($table){ $escaped=$this->db->connection->real_escape_string($table); $r=@$this->db->connection->query("SHOW TABLES LIKE '".$escaped."'"); return $r&&$r->num_rows>0; }
	private function columns($table){ $out=array(); $r=@$this->db->connection->query("SHOW COLUMNS FROM `".$table."`"); if($r)while($row=$r->fetch_assoc())$out[$row['Field']]=$row; return $out; }
	private function ensureDirectory($dir){ if(!is_dir($dir)&&!mkdir($dir,0775,true)&&!is_dir($dir))throw new RuntimeException('Ordner konnte nicht erstellt werden: '.$dir); }
	private function absolute($relative){ return $this->root.'/'.ltrim(str_replace('\\','/',$relative),'/'); }
	private function requireInstalled(){ if(!$this->isInstalled())throw new RuntimeException('Bitte zuerst Datenbankmigration '.self::MIGRATION_ID.' ausführen.'); }
}
