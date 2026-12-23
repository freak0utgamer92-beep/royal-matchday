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
 ******************************************************/

class TransferForumModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return true;
	}

	public function getTemplateParameters() {
		$this->ensurePermissionsService();

		$boardId = (int) $this->_websoccer->getRequestParameter('boardid');
		$threadId = (int) $this->_websoccer->getRequestParameter('threadid');

		$result = array(
			'isConfigured' => WoltLabForumBridgeService::isConfigured(),
			'error' => '',
			'root' => null,
			'boards' => array(),
			'selectedBoardId' => $boardId,
			'selectedBoard' => null,
			'threads' => array(),
			'thread' => null,
			'posts' => array(),
			'forumBaseUrl' => WoltLabForumBridgeService::getForumBaseUrl(),
			'forumRootUrl' => WoltLabForumBridgeService::getBoardUrl(WoltLabForumBridgeService::DEFAULT_TRANSFER_ROOT_BOARD_ID),
			'canCreateThread' => false,
			'canReply' => false,
			'bridgeOnline' => false,
			'forumStats' => array('categories' => 0, 'threads' => 0, 'posts' => 0, 'activeToday' => 0)
		);

		if (!$result['isConfigured']) {
			$result['error'] = 'Die WoltLab-Forum-Bridge ist noch nicht konfiguriert.';
			return $result;
		}

		$tree = WoltLabForumBridgeService::getTransferTree(
			(int) getConfig('woltlab_forum_transfer_root_board_id'),
			(string) getConfig('woltlab_forum_transfer_root_title')
		);
		if (empty($tree['ok'])) {
			$error = isset($tree['error']) ? (string) $tree['error'] : 'Transfermarkt-Forum konnte nicht geladen werden.';
			if (stripos($error, 'Missing boardId/title/message') !== false) {
				$error = 'Die Forum-Bridge antwortet noch mit der alten Kader-Upload-Schnittstelle. Bitte die aktuelle websoccer-squadbridge.php aus diesem Paket in genau das Forum-Verzeichnis hochladen, das bei woltlab_forum_api_endpoint eingetragen ist.';
			}
			$result['error'] = $error;
			return $result;
		}
		$result['bridgeOnline'] = true;

		$result['root'] = isset($tree['root']) && is_array($tree['root']) ? $tree['root'] : null;
		if ($result['root'] && !$this->isBoardVisible((int) $result['root']['boardID'])) {
			$result['root'] = null;
		}
		if ($result['root']) $result['root'] = $this->prepareBoardForTemplate($result['root']);
		$result['boards'] = isset($tree['boards']) && is_array($tree['boards']) ? $this->filterVisibleBoards($tree['boards']) : array();
		$result['forumStats']['categories'] = count($result['boards']) + ($result['root'] ? 1 : 0);
		$result['forumStats']['threads'] = (int) ($result['root']['threads'] ?? 0);
		$result['forumStats']['posts'] = (int) ($result['root']['posts'] ?? 0);
		if ($result['forumStats']['threads'] < 1) {
			$result['forumStats']['threads'] = 0;
			$result['forumStats']['posts'] = 0;
			foreach ($result['boards'] as $statBoard) {
				if ((int) ($statBoard['depth'] ?? 0) === 0) {
					$result['forumStats']['threads'] += (int) ($statBoard['threads'] ?? 0);
					$result['forumStats']['posts'] += (int) ($statBoard['posts'] ?? 0);
				}
			}
		}

		if ($boardId <= 0 && $result['root'] && isset($result['root']['boardID'])) {
			$boardId = (int) $result['root']['boardID'];
			$result['selectedBoardId'] = $boardId;
		}

		foreach ($result['boards'] as $board) {
			if ((int) (isset($board['boardID']) ? $board['boardID'] : 0) === $boardId) {
				$result['selectedBoard'] = $board;
				break;
			}
		}
		if (!$result['selectedBoard'] && $result['root'] && (int) (isset($result['root']['boardID']) ? $result['root']['boardID'] : 0) === $boardId) {
			$result['selectedBoard'] = $result['root'];
		}

		if ($threadId > 0) {
			$thread = WoltLabForumBridgeService::getThread($threadId, $this->getIdentity());
			if (!empty($thread['ok'])) {
				$result['thread'] = isset($thread['thread']) && is_array($thread['thread']) ? $thread['thread'] : null;
				$result['posts'] = isset($thread['posts']) && is_array($thread['posts']) ? $thread['posts'] : array();
				$result['posts'] = $this->preparePostsForTemplate($result['posts']);
				if ($result['thread'] && isset($result['thread']['boardID'])) {
					$result['selectedBoardId'] = (int) $result['thread']['boardID'];
					if (!$this->isBoardVisible($result['selectedBoardId'])) {
						$result['thread'] = null;
						$result['posts'] = array();
						$result['error'] = getMessage('transferforum_board_hidden');
						return $result;
					}
				}
			} else {
				$result['error'] = isset($thread['error']) ? (string) $thread['error'] : 'Thread konnte nicht geladen werden.';
			}
		} elseif ($boardId > 0) {
			if (!$this->isBoardVisible($boardId)) {
				$result['error'] = getMessage('transferforum_board_hidden');
				return $result;
			}
			$threads = WoltLabForumBridgeService::listThreads($boardId);
			if (!empty($threads['ok'])) {
				$result['threads'] = isset($threads['threads']) && is_array($threads['threads']) ? $threads['threads'] : array();
				$result['threads'] = $this->prepareThreadsForTemplate($result['threads'], (string) ($result['selectedBoard']['title'] ?? ''));
				$todayStart = strtotime(date('Y-m-d 00:00:00'));
				foreach ($result['threads'] as $preparedThread) {
					if ((int) ($preparedThread['activityTime'] ?? 0) >= $todayStart) $result['forumStats']['activeToday']++;
				}
			} else {
				$result['error'] = isset($threads['error']) ? (string) $threads['error'] : 'Threads konnten nicht geladen werden.';
			}
		}

		$result['canCreateThread'] = class_exists('TransferForumPermissionsService')
			? TransferForumPermissionsService::canCreateThread($result['selectedBoardId'])
			: true;
		$result['canReply'] = class_exists('TransferForumPermissionsService')
			? TransferForumPermissionsService::canReply($result['selectedBoardId'])
			: true;

		return $result;
	}

	private function filterVisibleBoards(array $boards) {
		$visible = array();
		foreach ($boards as $board) {
			if (!is_array($board)) {
				continue;
			}
			$boardId = (int) (isset($board['boardID']) ? $board['boardID'] : 0);
			if ($this->isBoardVisible($boardId)) {
				$visible[] = $this->prepareBoardForTemplate($board);
			}
		}
		return $visible;
	}

	private function prepareBoardForTemplate(array $board) {
		$title = (string) ($board['title'] ?? '');
		$type = self::detectUiType($title);
		$icons = array(
			'transfer' => 'icon-exchange', 'free' => 'icon-gift', 'loan' => 'icon-retweet',
			'search' => 'icon-search', 'offer' => 'icon-bullhorn', 'auction' => 'icon-legal',
			'callup' => 'icon-group', 'squad' => 'icon-list-alt'
		);
		$board['uiType'] = $type;
		$board['uiIcon'] = (string) ($icons[$type] ?? 'icon-comments');
		return $board;
	}

	private function prepareThreadsForTemplate(array $threads, $boardTitle) {
		foreach ($threads as $index => $thread) {
			if (!is_array($thread)) continue;
			$type = self::detectUiType((string) ($thread['topic'] ?? '') . ' ' . (string) $boardTitle);
			if ($type === 'squad') $type = 'offer';
			$labels = array('transfer' => 'Transfer', 'free' => 'Ablösefrei', 'loan' => 'Leihe', 'search' => 'Suche', 'offer' => 'Biete', 'auction' => 'Auktion', 'callup' => 'Einberufung', 'squad' => 'Kader');
			$thread['uiType'] = $type;
			$thread['uiTypeLabel'] = (string) ($labels[$type] ?? 'Thread');
			$thread['activityTime'] = max((int) ($thread['lastPostTime'] ?? 0), (int) ($thread['time'] ?? 0));
			$thread['displayAuthor'] = (string) ($thread['username'] ?? ($thread['authorName'] ?? '-'));
			$threads[$index] = $thread;
		}
		return $threads;
	}

	private static function detectUiType($text) {
		$text = function_exists('mb_strtolower') ? mb_strtolower((string) $text, 'UTF-8') : strtolower((string) $text);
		if (strpos($text, 'auktion') !== false) return 'auction';
		if (strpos($text, 'ablösefrei') !== false || strpos($text, 'abloesefrei') !== false || strpos($text, 'arbeitsamt') !== false) return 'free';
		if (strpos($text, 'leihe') !== false || strpos($text, 'leihen') !== false) return 'loan';
		if (strpos($text, 'suche') !== false) return 'search';
		if (strpos($text, 'biete') !== false) return 'offer';
		if (strpos($text, 'einberuf') !== false) return 'callup';
		if (strpos($text, 'kader') !== false) return 'squad';
		return 'transfer';
	}

	private function isBoardVisible($boardId) {
		return class_exists('TransferForumPermissionsService')
			? TransferForumPermissionsService::isVisible($boardId)
			: true;
	}

	private function ensurePermissionsService() {
		if (!class_exists('TransferForumPermissionsService')) {
			$path = dirname(__FILE__) . '/../services/TransferForumPermissionsService.class.php';
			if (file_exists($path)) {
				require_once $path;
			}
		}
	}

	private function getIdentity() {
		$identity = array();
		$user = $this->_websoccer->getUser();
		if ($user) {
			if (isset($user->username)) {
				$identity['username'] = (string) $user->username;
			}
			if (isset($user->id)) {
				$identity['userId'] = (int) $user->id;
			}
			try {
				$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
				if ($clubId > 0) {
					$identity['clubId'] = $clubId;
				}
			} catch (Exception $e) {
				// Club context is optional for forum display.
			}
		}
		return $identity;
	}

	private function preparePostsForTemplate(array $posts) {
		foreach ($posts as $index => $post) {
			if (!is_array($post)) {
				continue;
			}
			$messageHtml = isset($post['messageHtml']) ? (string) $post['messageHtml'] : '';
			$messageText = isset($post['messageText']) ? (string) $post['messageText'] : '';
			$post['messageRenderedHtml'] = self::formatForumMessage($messageHtml, $messageText);
			$post['messageRenderedHtml'] = $this->addSquadPictures($post['messageRenderedHtml']);
			$posts[$index] = $post;
		}
		return $posts;
	}

	/** Add local portraits to the display only; never modify the stored forum message. */
	private function addSquadPictures($html) {
		if (strpos(strip_tags($html), 'Kader | ') === false || !class_exists('DOMDocument')) return $html;
		$doc = new DOMDocument('1.0', 'UTF-8');
		$previousErrors = libxml_use_internal_errors(true);
		$loaded = $doc->loadHTML('<?xml encoding="UTF-8"><div id="tf-squad-render">' . $html . '</div>');
		libxml_clear_errors();
		libxml_use_internal_errors($previousErrors);
		if (!$loaded) return $html;
		$xpath = new DOMXPath($doc);
		$links = array();
		foreach ($xpath->query('//table[thead/tr/th[1][normalize-space(.)="Spieler"] and thead/tr/th[3][normalize-space(.)="Status"]]//td[1]//a[@href]') as $link) {
			$url = parse_url($link->getAttribute('href'));
			if (!$url) continue;
			$query = array();
			parse_str($url['query'] ?? '', $query);
			if (($query['page'] ?? '') !== 'player' || !isset($query['id']) || !is_scalar($query['id'])) continue;
			$id = (int) $query['id'];
			if ($id > 0) $links[$id][] = $link;
		}
		if (!$links) return $html;
		// IDs are integers from existing profile links; one query for the entire post.
		try {
			$result = $this->_db->querySelect(array('id', 'picture'), 'spieler', 'id IN (' . implode(',', array_keys($links)) . ')');
			while ($player = $result->fetch_array()) {
				$picture = trim((string) ($player['picture'] ?? ''));
				if ($picture === '' || basename($picture) !== $picture || !is_file(__DIR__ . '/../../uploads/player/' . $picture)) continue;
				$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/.');
				foreach ($links[(int) $player['id']] as $link) {
					$cell = $link;
					while ($cell && strtolower($cell->nodeName) !== 'td') $cell = $cell->parentNode;
					if (!$cell || $cell->getElementsByTagName('img')->length) continue;
					$img = $doc->createElement('img');
					$img->setAttribute('src', $base . '/uploads/player/' . rawurlencode($picture));
					$img->setAttribute('class', 'tf-squad-photo');
					$img->setAttribute('alt', '');
					$img->setAttribute('loading', 'lazy');
					$img->setAttribute('width', '44');
					$img->setAttribute('height', '54');
					$cell->insertBefore($img, $cell->firstChild);
				}
			}
			$result->free();
		} catch (Exception $e) {
			return $html;
		}
		$wrapper = $doc->getElementById('tf-squad-render');
		if (!$wrapper) return $html;
		$output = '';
		foreach ($wrapper->childNodes as $node) $output .= $doc->saveHTML($node);
		return $output;
	}

	private static function formatForumMessage($messageHtml, $messageText = '') {
		$textForBbCode = self::htmlToForumText($messageHtml !== '' ? $messageHtml : $messageText);
		if (stripos($textForBbCode, '[quote') !== false && stripos($textForBbCode, '[/quote]') !== false) {
			return self::renderForumTextWithQuotes($textForBbCode);
		}

		if (trim((string) $messageHtml) !== '') {
			return $messageHtml;
		}

		return self::renderForumTextSegment((string) $messageText);
	}

	private static function htmlToForumText($html) {
		$text = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", (string) $html);
		$text = preg_replace('/<\/p\s*>/i', "\n", $text);
		$text = preg_replace('/<p(?:\s[^>]*)?>/i', '', $text);
		$text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
		return str_replace(array("\r\n", "\r"), "\n", $text);
	}

	private static function renderForumTextWithQuotes($text) {
		$html = '';
		$remaining = (string) $text;

		while (preg_match('/\[quote(?:=(?:"([^"]*)"|([^\]]+)))?\]/i', $remaining, $match, PREG_OFFSET_CAPTURE)) {
			$openStart = (int) $match[0][1];
			$openLength = strlen($match[0][0]);
			$openEnd = $openStart + $openLength;
			$closeStart = stripos($remaining, '[/quote]', $openEnd);

			if ($closeStart === false) {
				break;
			}

			$html .= self::renderForumTextSegment(substr($remaining, 0, $openStart));

			$author = '';
			if (isset($match[1][0]) && $match[1][0] !== '') {
				$author = $match[1][0];
			} elseif (isset($match[2][0]) && $match[2][0] !== '') {
				$author = trim($match[2][0], " \t\n\r\0\x0B\"'");
			}

			$quoteText = substr($remaining, $openEnd, $closeStart - $openEnd);
			$html .= self::renderQuoteBlock($author, $quoteText);
			$remaining = substr($remaining, $closeStart + 8);
		}

		$html .= self::renderForumTextSegment($remaining);
		return $html;
	}

	private static function renderQuoteBlock($author, $quoteText) {
		$author = trim((string) $author);
		$quoteText = trim((string) $quoteText);
		$html = '<blockquote class="transferforum-quote">';
		if ($author !== '') {
			$html .= '<div class="transferforum-quote-author">' . htmlspecialchars($author, ENT_QUOTES, 'UTF-8') . '</div>';
		}
		$html .= '<div class="transferforum-quote-body">' . self::renderForumTextWithQuotes($quoteText) . '</div>';
		$html .= '</blockquote>';
		return $html;
	}

	private static function renderForumTextSegment($text) {
		$text = (string) $text;
		if ($text === '') {
			return '';
		}
		return '<span class="transferforum-post-text">' . nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) . '</span>';
	}
}

?>
