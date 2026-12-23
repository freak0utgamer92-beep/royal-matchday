<?php

class MatchTickerIconService {
	const T_ICON = 'match_ticker_icon';
	const UPLOAD_DIR_REL = 'uploads/matchticker';

	private static $_schemaEnsured = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured) {
			return;
		}
		self::$_schemaEnsured = true;
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_ICON . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`action_key` VARCHAR(120) NOT NULL,
				`icon_file` VARCHAR(255) NOT NULL,
				`is_active` TINYINT(1) NOT NULL DEFAULT 1,
				`updated_at` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_action_key` (`action_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
	}

	public static function getOverridesMap(DbConnection $db) {
		self::ensureSchema($db);
		$r = $db->querySelect('action_key, icon_file, is_active', self::T_ICON, 'is_active = 1 ORDER BY action_key ASC');
		$out = array();
		while ($row = $r->fetch_array()) {
			$key = trim((string) ($row['action_key'] ?? ''));
			$file = trim((string) ($row['icon_file'] ?? ''));
			if ($key !== '' && $file !== '') {
				$out[$key] = $file;
			}
		}
		$r->free();
		return $out;
	}

	public static function getActionKeysFromSpielText(DbConnection $db) {
		$selfrom = 'spiel_text';
		$r = $db->querySelect('DISTINCT aktion', $selfrom, "`active`=1 AND aktion <> '' ORDER BY aktion ASC");
		$out = array();
		while ($row = $r->fetch_array()) {
			$key = trim((string) ($row['aktion'] ?? ''));
			if ($key !== '') {
				$out[] = $key;
			}
		}
		$r->free();
		return $out;
	}

	public static function saveOverride(DbConnection $db, $actionKey, $iconFile) {
		self::ensureSchema($db);
		$actionKey = trim((string) $actionKey);
		$iconFile = trim((string) $iconFile);
		if ($actionKey === '' || $iconFile === '') {
			throw new Exception('Ungültiger Aktionstyp oder Dateiname.');
		}
		$now = (int) getNowAsTimestamp();
		$r = $db->querySelect('id, icon_file', self::T_ICON, "action_key = '%s'", $actionKey, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if ($row) {
			$old = trim((string) ($row['icon_file'] ?? ''));
			$db->queryUpdate(array(
				'icon_file' => $iconFile,
				'is_active' => '1',
				'updated_at' => (string) $now
			), self::T_ICON, "action_key = '%s'", $actionKey);
			if ($old !== '' && $old !== $iconFile) {
				self::deleteFileIfUnused($db, $old);
			}
		} else {
			$db->queryInsert(array(
				'action_key' => $actionKey,
				'icon_file' => $iconFile,
				'is_active' => '1',
				'updated_at' => (string) $now
			), self::T_ICON);
		}
	}

	public static function removeOverride(DbConnection $db, $actionKey) {
		self::ensureSchema($db);
		$actionKey = trim((string) $actionKey);
		if ($actionKey === '') {
			return;
		}
		$r = $db->querySelect('icon_file', self::T_ICON, "action_key = '%s'", $actionKey, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		$old = trim((string) ($row['icon_file'] ?? ''));
		$db->queryDelete(self::T_ICON, "action_key = '%s'", $actionKey);
		if ($old !== '') {
			self::deleteFileIfUnused($db, $old);
		}
	}

	public static function getUploadDirAbsolute() {
		return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . self::UPLOAD_DIR_REL;
	}

	public static function ensureUploadDir() {
		$dir = self::getUploadDirAbsolute();
		if (!is_dir($dir)) {
			@mkdir($dir, 0777, true);
		}
		return $dir;
	}

	public static function getPublicIconUrl($iconFile) {
		$iconFile = trim((string) $iconFile);
		if ($iconFile === '') {
			return '';
		}
		return rtrim((string) getConfig('context_root'), '/') . '/' . self::UPLOAD_DIR_REL . '/' . rawurlencode($iconFile);
	}

	private static function deleteFileIfUnused(DbConnection $db, $fileName) {
		$fileName = trim((string) $fileName);
		if ($fileName === '') {
			return;
		}
		$r = $db->querySelect('COUNT(*) AS hits', self::T_ICON, "icon_file = '%s'", $fileName, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if ((int) ($row['hits'] ?? 0) > 0) {
			return;
		}
		$path = self::getUploadDirAbsolute() . DIRECTORY_SEPARATOR . $fileName;
		if (is_file($path)) {
			@unlink($path);
		}
	}
}

?>
