<?php

/**
 * API ingest for external forum (WoltLab) activity events.
 * Auth: X-Api-Key header or api_key POST field matching manager_activity_api_key.
 *
 * Single: { "username": "Nick", "type": "forum_reply", "post_id": 123 }
 * Batch:  { "events": [ { "username": "...", "type": "..." }, ... ] }
 */
class ManagerActivityIngestController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		header('Content-Type: application/json; charset=utf-8');

		if (!class_exists('ManagerActivityService') || !ManagerActivityService::isEnabled()) {
			$this->_respond(503, array('ok' => false, 'error' => 'disabled'));
		}

		$expectedKey = trim((string) getConfig('manager_activity_api_key', ''));
		if ($expectedKey === '') {
			$this->_respond(503, array('ok' => false, 'error' => 'api_not_configured'));
		}

		$provided = '';
		if (isset($_SERVER['HTTP_X_API_KEY'])) {
			$provided = trim((string) $_SERVER['HTTP_X_API_KEY']);
		} elseif (isset($parameters['api_key'])) {
			$provided = trim((string) $parameters['api_key']);
		}

		if ($provided === '' || !hash_equals($expectedKey, $provided)) {
			$this->_respond(403, array('ok' => false, 'error' => 'forbidden'));
		}

		$raw = file_get_contents('php://input');
		$body = array();
		if (strlen((string) $raw)) {
			$decoded = json_decode((string) $raw, true);
			if (is_array($decoded)) {
				$body = $decoded;
			}
		}
		if (!count($body)) {
			$body = is_array($parameters) ? $parameters : array();
		}

		if (!empty($body['events']) && is_array($body['events'])) {
			$recorded = 0;
			$processed = 0;
			foreach ($body['events'] as $ev) {
				if (!is_array($ev)) {
					continue;
				}
				$processed++;
				if ($this->_recordEvent($ev, $parameters)) {
					$recorded++;
				}
			}
			$this->_respond(200, array('ok' => true, 'batch' => true, 'processed' => $processed, 'recorded' => $recorded));
		}

		$username = trim((string) ($body['username'] ?? $parameters['username'] ?? ''));
		$type = trim((string) ($body['type'] ?? $parameters['type'] ?? ''));
		if ($username === '' || $type === '') {
			$this->_respond(400, array('ok' => false, 'error' => 'missing_fields'));
		}

		$ok = $this->_recordEvent($body, $parameters);
		$this->_respond(200, array('ok' => true, 'recorded' => (bool) $ok));
	}

	private function _recordEvent(array $body, array $parameters) {
		$username = trim((string) ($body['username'] ?? $parameters['username'] ?? ''));
		$type = self::normalizeEventType(
			trim((string) ($body['type'] ?? $parameters['type'] ?? '')),
			!empty($body['is_reply']) || !empty($parameters['is_reply'])
		);
		if ($username === '' || $type === '') {
			return false;
		}

		$context = array(
			'post_id' => (int) ($body['post_id'] ?? $parameters['post_id'] ?? 0),
			'text_length' => (int) ($body['text_length'] ?? $parameters['text_length'] ?? 0),
		);

		return ManagerActivityService::recordByUsername($this->_websoccer, $this->_db, $username, $type, $context);
	}

	private static function normalizeEventType($type, $isReply) {
		if ($type === 'forum_post') {
			return $isReply ? 'forum_reply' : 'forum_thread';
		}
		if ($type === 'forum_like' || $type === 'reaction') {
			return 'forum_reaction';
		}
		return $type;
	}

	private function _respond($code, array $payload) {
		http_response_code((int) $code);
		echo json_encode($payload);
		exit;
	}
}
