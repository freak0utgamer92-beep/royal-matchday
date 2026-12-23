<?php
/******************************************************
 *
 *  This file is part of OpenWebSoccer-Sim.
 *
 *  OpenWebSoccer-Sim is free software: you can redistribute it
 *  and/or modify it under the terms of the
 *  GNU Lesser General Public License
 *  as published by the Free Software Foundation, either version 3 of
 *  the License, or any later version.
 *
 *  OpenWebSoccer-Sim is distributed in the hope that it will be
 *  useful, but WITHOUT ANY WARRANTY; without even the implied
 *  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *  See the GNU Lesser General Public License for more details.
 *
 *  You should have received a copy of the GNU Lesser General Public License
 *  along with OpenWebSoccer-Sim.
 *  If not, see <http://www.gnu.org/licenses/>.
 *
 ******************************************************/

class WoltLabForumBridgeService {
	const DEFAULT_FORUM_BASE_URL = 'https://forum.football-to-glory.de/forum';
	const DEFAULT_API_ENDPOINT = 'https://forum.football-to-glory.de/websoccer-squadbridge.php';
	const DEFAULT_API_KEY = '8f4d9c3b7a1e4e2db6c9a1f0d7e3b8a5c2f9e1d4a7b6c0e8f3d1a9b5c7e2f6a1';
	const DEFAULT_TRANSFER_ROOT_BOARD_ID = 11;

	public static function getForumBaseUrl() {
		$value = trim((string) getConfig('woltlab_forum_base_url', ''));
		if (stripos($value, 'champions-football-manager.de') !== false) $value = '';
		return rtrim($value !== '' ? $value : self::DEFAULT_FORUM_BASE_URL, '/');
	}

	public static function getEndpoint() {
		$value = trim((string) getConfig('woltlab_forum_api_endpoint', ''));
		if (stripos($value, 'champions-football-manager.de') !== false) $value = '';
		return $value !== '' ? $value : self::DEFAULT_API_ENDPOINT;
	}

	/**
	 * Bilder müssen über die Forum-Domain ausgeliefert werden: WoltLab sperrt
	 * externe und data:-URLs in automatisch geschriebenen Beiträgen.
	 */
	public static function getForumMediaUrl($type, $file) {
		$type = in_array($type, array('club', 'player', 'league', 'club_news', 'media_interviews'), true) ? $type : 'club';
		$file = trim((string) $file);
		if ($file === '' || basename($file) !== $file || !preg_match('/^[A-Za-z0-9_.-]+$/', $file)) return '';
		$endpoint = self::getEndpoint();
		if ($endpoint === '') return '';
		$endpointPath = parse_url($endpoint, PHP_URL_PATH);
		$mediaEndpoint = rtrim(str_replace('\\', '/', dirname((string) $endpointPath)), '/');
		$origin = preg_replace('~^(https?://[^/]+).*$~i', '$1', $endpoint);
		if (!is_string($origin) || $origin === '') return '';
		return rtrim($origin, '/') . ($mediaEndpoint === '' || $mediaEndpoint === '.' ? '' : $mediaEndpoint) . '/websoccer-forum-media.php?type=' . rawurlencode($type) . '&file=' . rawurlencode($file);
	}

	private static function getApiKey() {
		$value = trim((string) getConfig('woltlab_forum_api_key', ''));
		return $value !== '' ? $value : self::DEFAULT_API_KEY;
	}

	public static function getBoardUrl($boardId) {
		return self::getForumBaseUrl() . '/index.php?board/' . (int) $boardId . '/';
	}

	public static function isConfigured() {
		return !RmdTestSeasonRun::suppressExternalDelivery()
			&& self::getEndpoint() !== '' && self::getApiKey() !== '';
	}

	private static function request(array $payload, $timeout = 20) {
		if (RmdTestSeasonRun::suppressExternalDelivery()) {
			return ['ok'=>false,'error'=>'Externe Forenveröffentlichung ist für diese Testspielwelt gesperrt.'];
		}
		$endpoint = self::getEndpoint();
		$apiKey = self::getApiKey();

		if ($endpoint === '' || $apiKey === '') {
			return array(
				'ok' => false,
				'error' => 'WoltLab Forum API not configured (woltlab_forum_api_endpoint / woltlab_forum_api_key).'
			);
		}

		$ch = curl_init($endpoint);
		if (!$ch) {
			return array('ok' => false, 'error' => 'Failed to initialize HTTP client.');
		}

		$body = json_encode($payload);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, array(
			'Content-Type: application/json; charset=utf-8',
			'Accept: application/json',
			'X-Api-Key: ' . $apiKey
		));
		curl_setopt($ch, CURLOPT_USERAGENT, 'Football-To-Glory Websoccer Forum Bridge/1.0');
		curl_setopt($ch, CURLOPT_TIMEOUT, (int) $timeout);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(4, (int) $timeout));

		$responseBody = curl_exec($ch);
		$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$curlErr = curl_error($ch);
		curl_close($ch);

		if ($responseBody === false) {
			return array('ok' => false, 'error' => 'HTTP request failed: ' . $curlErr);
		}

		$decoded = json_decode($responseBody, true);
		if (!is_array($decoded)) {
			$rawPreview = trim((string) $responseBody);
			if (strlen($rawPreview) > 240) {
				$rawPreview = substr($rawPreview, 0, 240) . '...';
			}
			$error = $httpCode === 404
				? 'Forum-Bridge-Datei nicht gefunden. websoccer-squadbridge.php muss im Forum-Verzeichnis neben global.php liegen.'
				: 'Invalid response from forum endpoint (HTTP ' . $httpCode . ').';
			return array(
				'ok' => false,
				'error' => $error,
				'raw' => $rawPreview
			);
		}

		$decoded['httpCode'] = $httpCode;
		if ($httpCode >= 400 && !isset($decoded['error'])) {
			$decoded['ok'] = false;
			$decoded['error'] = 'Forum endpoint returned HTTP ' . $httpCode . '.';
		}
		return $decoded;
	}

	public static function healthCheck() {
		return self::request(array('action' => 'health'), 10);
	}
	/** Publishes the current missing-lineup snapshot for the forum dashboard. */
	public static function pushLineupDashboard(array $snapshot) {
		return self::request(array('action' => 'dashboardLineups', 'snapshot' => $snapshot), 8);
	}

	/**
	 * Publishes a squad offer thread via a custom WoltLab endpoint.
	 *
	 * WoltLab Suite 6.2 does not ship a public "create thread" RPC endpoint.
	 * Therefore this integration expects a custom endpoint/plugin on the WoltLab side.
	 *
	 * Expected API (example):
	 * POST {woltlab_forum_api_endpoint}
	 * Headers: X-Api-Key: {woltlab_forum_api_key}
	 * Body: { boardId, threadId?, title, message }
	 * Body: HTML when the WoltLab plugin stores the message as HTML (e.g. br tags between paragraphs); plain newlines are often collapsed to spaces.
	 * Optional: overwrite: true plus threadId to replace the opening post instead of spawning duplicates.
	 * Response: { ok: true, threadId: 123, url: "..." }
	 */
	public static function publishSquadThread(array $payload) {
		if (!isset($payload['action'])) {
			$payload['action'] = 'publishThread';
		}
		return self::request($payload, 10);
	}

	/** Publish an editorial interview in the dedicated interviews board. */
	public static function publishInterviewThread(array $payload) {
		$payload['action'] = 'publishThread';
		$payload['boardId'] = 64;
		$payload['authorId'] = 50;
		$payload['authorName'] = 'FTG|Medien';
		return self::request($payload, 10);
	}

	public static function getTransferTree($rootBoardId = 0, $rootTitle = '') {
		if ((int) $rootBoardId <= 0) $rootBoardId = self::DEFAULT_TRANSFER_ROOT_BOARD_ID;
		if (trim((string) $rootTitle) === '') $rootTitle = 'FTG-Transfermarkt';
		return self::request(array(
			'action' => 'transferTree',
			'rootBoardId' => (int) $rootBoardId,
			'rootTitle' => (string) $rootTitle
		));
	}

	public static function listThreads($boardId, $limit = 40, $offset = 0) {
		return self::request(array(
			'action' => 'threads',
			'boardId' => (int) $boardId,
			'limit' => (int) $limit,
			'offset' => (int) $offset
		));
	}

	public static function getThread($threadId, array $identity = array()) {
		return self::request(array(
			'action' => 'thread',
			'threadId' => (int) $threadId,
			'identity' => $identity
		));
	}

	public static function replyToThread($threadId, $message, array $identity = array()) {
		return self::request(array(
			'action' => 'reply',
			'threadId' => (int) $threadId,
			'message' => (string) $message,
			'identity' => $identity
		));
	}

	public static function editPost($postId, $message, array $identity = array()) {
		return self::request(array(
			'action' => 'editPost',
			'postId' => (int) $postId,
			'message' => (string) $message,
			'identity' => $identity
		));
	}

	public static function deletePost($postId, array $identity = array()) {
		return self::request(array(
			'action' => 'deletePost',
			'postId' => (int) $postId,
			'identity' => $identity
		));
	}
}

?>


