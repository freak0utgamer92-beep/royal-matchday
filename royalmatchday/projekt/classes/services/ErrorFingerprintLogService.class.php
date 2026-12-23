<?php

/** Stores one compact diagnostic file per distinct runtime error. */
final class ErrorFingerprintLogService {
	public static function capture($channel, $message, array $context = array()) {
		$message = trim((string) $message);
		if ($message === '') return false;
		$normalized = self::normalize($message);
		$fingerprint = substr(hash('sha256', $normalized), 0, 20);
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$dir = $base . '/generated/error-diagnostics';
		if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return false;
		$path = $dir . '/' . preg_replace('/[^a-z0-9_-]+/i', '-', (string) $channel) . '-' . $fingerprint . '.json';
		$now = time();
		$document = array();
		if (is_file($path)) {
			$document = json_decode((string) @file_get_contents($path), true);
			if (!is_array($document)) $document = array();
		}
		$matches = isset($document['match_ids']) && is_array($document['match_ids']) ? $document['match_ids'] : array();
		if (!empty($context['match_id'])) {
			$matches[] = (int) $context['match_id'];
			$matches = array_slice(array_values(array_unique($matches)), -20);
		}
		$document = array(
			'fingerprint' => $fingerprint,
			'channel' => (string) $channel,
			'first_seen_at' => isset($document['first_seen_at']) ? (int) $document['first_seen_at'] : $now,
			'last_seen_at' => $now,
			'occurrences' => (int) ($document['occurrences'] ?? 0) + 1,
			'normalized_error' => $normalized,
			'latest_error' => substr($message, 0, 12000),
			'match_ids' => $matches,
			'context' => $context,
		);
		$json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		return is_string($json) && @file_put_contents($path, $json . PHP_EOL, LOCK_EX) !== false;
	}

	private static function normalize($message) {
		$message = preg_replace('/match_id=\d+/i', 'match_id={id}', (string) $message);
		$message = preg_replace('/Spiel\s*#\d+/iu', 'Spiel #{id}', $message);
		$message = preg_replace('/(?:[A-Z]:)?[\\\\\/][^\s|]+\.php:\d+/i', '{php-file}:{line}', $message);
		$message = preg_replace('/\s+/', ' ', $message);
		return trim((string) $message);
	}
}

?>
