<?php

/**
 * Reads and updates jobs.xml without exposing a truncated file to parallel jobs.
 */
class JobConfigFileService {

	public static function load($path, $allowRecovery = true) {
		$path = (string) $path;
		$xml = self::readValidXml($path);
		if ($xml !== null) return $xml;
		if (!$allowRecovery) throw new RuntimeException('Job-Konfiguration ist leer oder ungültig: ' . $path);

		$lock = self::openLock($path);
		try {
			$xml = self::readValidXml($path);
			if ($xml !== null) return $xml;
			$xml = self::recoverUnlocked($path);
			if ($xml !== null) return $xml;
			throw new RuntimeException('Job-Konfiguration ist leer oder ungültig und konnte nicht wiederhergestellt werden: ' . $path);
		} finally {
			self::closeLock($lock);
		}
	}

	public static function ensureHealthy($path) {
		self::load($path, true);
		return true;
	}

	public static function updateJobAttributes($path, $jobId, array $attributes) {
		$path = (string) $path;
		$jobId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $jobId);
		if ($jobId === '') throw new InvalidArgumentException('Ungültige Job-ID.');

		$lock = self::openLock($path);
		try {
			$xml = self::readValidXml($path);
			if ($xml === null) $xml = self::recoverUnlocked($path);
			if ($xml === null) throw new RuntimeException('Job-Konfiguration konnte vor dem Schreiben nicht geladen werden.');
			$nodes = $xml->xpath('//job[@id = \'' . $jobId . '\']');
			if (!$nodes || !isset($nodes[0])) throw new RuntimeException('Job nicht in jobs.xml gefunden: ' . $jobId);
			foreach ($attributes as $name => $value) {
				$name = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $name);
				if ($name === '') continue;
				$nodes[0][$name] = (string) $value;
			}
			$contents = $xml->asXML();
			if (!self::isValidContents($contents)) throw new RuntimeException('Die aktualisierte Job-Konfiguration ist ungültig.');
			self::writeAtomically($path, $contents);
			self::writeAtomically($path . '.last-good', $contents);
			return true;
		} finally {
			self::closeLock($lock);
		}
	}

    /** Add one job atomically without replacing any runtime attributes of existing jobs. */
    public static function registerJob($path,$jobId,array $attributes) {
        if(!preg_match('/^[A-Za-z0-9_-]{1,40}$/D',(string)$jobId))throw new InvalidArgumentException('Ungültige Job-ID.');
        $lock=self::openLock($path);
        try {
            $xml=self::readValidXml($path);if($xml===null)$xml=self::recoverUnlocked($path);
            if($xml===null)throw new RuntimeException('Job-Konfiguration fehlt oder ist ungültig.');
            $existing=$xml->xpath('//job[@id = "'.$jobId.'"]');if($existing)return false;
            $node=$xml->addChild('job');$node['id']=$jobId;
            foreach($attributes as$key=>$value){if(!preg_match('/^[A-Za-z0-9_-]+$/D',$key))throw new InvalidArgumentException('Ungültiges Job-Attribut.');$node[$key]=(string)$value;}
            $contents=$xml->asXML();if(!self::isValidContents($contents))throw new RuntimeException('Ungültige Job-Konfiguration.');
            self::writeAtomically($path,$contents);self::writeAtomically($path.'.last-good',$contents);return true;
        } finally {self::closeLock($lock);}
    }

	private static function recoverUnlocked($path) {
		$candidates = array($path . '.last-good');
		if (defined('BASE_FOLDER') && basename($path) === 'jobs.xml') {
			$candidates[] = rtrim(BASE_FOLDER, '/\\') . '/admin/actions/jobs.xml';
		}
		foreach ($candidates as $candidate) {
			$contents = @file_get_contents($candidate);
			if (!self::isValidContents($contents)) continue;
			self::writeAtomically($path, $contents);
			self::writeAtomically($path . '.last-good', $contents);
			return self::parse($contents);
		}
		return null;
	}

	private static function readValidXml($path) {
		if (!is_file($path) || !is_readable($path)) return null;
		$contents = @file_get_contents($path);
		return self::isValidContents($contents) ? self::parse($contents) : null;
	}

	private static function isValidContents($contents) {
		if (!is_string($contents) || strlen(trim($contents)) < 64) return false;
		$xml = self::parse($contents);
		return $xml !== null && $xml->getName() === 'jobs' && count($xml->job) > 0;
	}

	private static function parse($contents) {
		$previous = libxml_use_internal_errors(true);
		$xml = @simplexml_load_string((string) $contents, 'SimpleXMLElement', LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		return $xml === false ? null : $xml;
	}

	private static function writeAtomically($path, $contents) {
		$directory = dirname($path);
		if (!is_dir($directory) || !is_writable($directory)) throw new RuntimeException('Job-Konfigurationsordner ist nicht beschreibbar: ' . $directory);
		$temp = $path . '.tmp.' . getmypid() . '.' . str_replace('.', '', uniqid('', true));
		$handle = @fopen($temp, 'xb');
		if ($handle === false) throw new RuntimeException('Temporäre Job-Konfiguration konnte nicht angelegt werden.');
		try {
			$length = strlen($contents);
			$written = 0;
			while ($written < $length) {
				$result = fwrite($handle, substr($contents, $written));
				if ($result === false || $result === 0) throw new RuntimeException('Job-Konfiguration konnte nicht vollständig geschrieben werden.');
				$written += $result;
			}
			fflush($handle);
			if (function_exists('fsync')) @fsync($handle);
		} finally {
			fclose($handle);
		}
		if (!self::isValidContents(@file_get_contents($temp))) {
			@unlink($temp);
			throw new RuntimeException('Temporäre Job-Konfiguration hat die Integritätsprüfung nicht bestanden.');
		}
		if (is_file($path)) {
			$permissions = @fileperms($path);
			if ($permissions !== false) @chmod($temp, $permissions & 0777);
		}
		if (!@rename($temp, $path)) {
			$written = @file_put_contents($path, $contents, LOCK_EX);
			@unlink($temp);
			if ($written !== strlen($contents)) throw new RuntimeException('Job-Konfiguration konnte nicht ersetzt werden.');
		}
	}

	private static function openLock($path) {
		$lockPath = dirname($path) . '/lockfile.txt';
		$handle = @fopen($lockPath, 'c+');
		if ($handle === false || !flock($handle, LOCK_EX)) {
			if (is_resource($handle)) fclose($handle);
			throw new RuntimeException('Job-Konfiguration konnte nicht gesperrt werden.');
		}
		return $handle;
	}

	private static function closeLock($handle) {
		if (!is_resource($handle)) return;
		@flock($handle, LOCK_UN);
		fclose($handle);
	}
}

?>
