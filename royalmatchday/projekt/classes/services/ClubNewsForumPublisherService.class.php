<?php
/**
 * Mirrors WebSoccer club news to one official WoltLab thread per club.
 * The first published item opens "Vereinsnews {club}"; later items are replies
 * in that same thread. Board 59 is mapped to FTG|Vorstand by the forum bridge.
 */
class ClubNewsForumPublisherService {
	const BOARD_ID = 59;
	const THREAD_TABLE = 'club_news_forum_thread';
	const POST_TABLE = 'club_news_forum_post';

	public static function publish(DbConnection $db, WebSoccer $websoccer, $newsId) {
		if (!class_exists('WoltLabForumBridgeService') || !WoltLabForumBridgeService::isConfigured()) return false;
		if (!self::ready($db)) return false;
		$context = self::context($db, $websoccer, (int) $newsId);
		if (!$context || (int) $context['published'] !== 1) return false;
		if (self::alreadyPublished($db, (int) $context['id'])) return true;

		$clubId = (int) $context['club_id'];
		$threadId = self::threadId($db, $clubId);
		if ($threadId > 0) {
			$result = WoltLabForumBridgeService::replyToThread($threadId, self::card($context, false));
		} else {
			$result = WoltLabForumBridgeService::publishSquadThread(array(
				'boardId' => self::BOARD_ID,
				'title' => 'Vereinsnews ' . self::shorten((string) $context['club_name'], 115),
				'message' => self::card($context, false),
			));
			$threadId = (int) ($result['threadId'] ?? 0);
		}
		if (empty($result['ok']) || $threadId < 1) return false;
		self::rememberThread($db, $clubId, $threadId);
		self::rememberNews($db, (int) $context['id'], $clubId, $threadId);
		return true;
	}

	/** Creates a marked test topic without changing a WebSoccer news item or sync state. */
	public static function publishTest(DbConnection $db, WebSoccer $websoccer) {
		if (!class_exists('WoltLabForumBridgeService') || !WoltLabForumBridgeService::isConfigured()) return false;
		$q = @$db->connection->query('SELECT id FROM `club_news` WHERE published=1 ORDER BY created_at DESC,id DESC LIMIT 1');
		$row = $q ? $q->fetch_assoc() : null;
		if ($q) $q->free();
		if (!$row) throw new Exception('Es gibt noch keine veröffentlichte Vereinsnews für den Test.');
		$context = self::context($db, $websoccer, (int) $row['id']);
		if (!$context) return false;
		$result = WoltLabForumBridgeService::publishSquadThread(array(
			'boardId' => self::BOARD_ID,
			'title' => '[TEST] Vereinsnews ' . self::shorten((string) $context['club_name'], 108),
			'message' => self::card($context, true),
		));
		return !empty($result['ok']);
	}

	private static function ready(DbConnection $db) {
		return self::tableExists($db, self::THREAD_TABLE) && self::tableExists($db, self::POST_TABLE);
	}
	private static function tableExists(DbConnection $db, $table) {
		$safe = $db->connection->real_escape_string((string) $table);
		$q = @$db->connection->query("SHOW TABLES LIKE '" . $safe . "'");
		$ok = $q && $q->num_rows > 0; if ($q) $q->free(); return $ok;
	}
	private static function alreadyPublished(DbConnection $db, $newsId) {
		$q = @$db->connection->query('SELECT news_id FROM `' . self::POST_TABLE . '` WHERE news_id=' . (int) $newsId . ' LIMIT 1');
		$ok = $q && $q->num_rows > 0; if ($q) $q->free(); return $ok;
	}
	private static function threadId(DbConnection $db, $clubId) {
		$q = @$db->connection->query('SELECT thread_id FROM `' . self::THREAD_TABLE . '` WHERE club_id=' . (int) $clubId . ' LIMIT 1');
		$row = $q ? $q->fetch_assoc() : null; if ($q) $q->free(); return (int) ($row['thread_id'] ?? 0);
	}
	private static function rememberThread(DbConnection $db, $clubId, $threadId) {
		@$db->connection->query('REPLACE INTO `' . self::THREAD_TABLE . '` (club_id,thread_id,updated_at) VALUES (' . (int) $clubId . ',' . (int) $threadId . ',' . time() . ')');
	}
	private static function rememberNews(DbConnection $db, $newsId, $clubId, $threadId) {
		@$db->connection->query('INSERT IGNORE INTO `' . self::POST_TABLE . '` (news_id,club_id,thread_id,published_at) VALUES (' . (int) $newsId . ',' . (int) $clubId . ',' . (int) $threadId . ',' . time() . ')');
	}

	private static function context(DbConnection $db, WebSoccer $websoccer, $newsId) {
		$newsId = (int) $newsId; if ($newsId < 1) return null;
		$sql = 'SELECT N.*,V.id AS club_id,V.name AS club_name,V.bild AS club_logo,L.name AS league_name,U.nick AS author_nick '
			. 'FROM `club_news` N INNER JOIN `verein` V ON V.id=N.verein_id '
			. 'LEFT JOIN `liga` L ON L.id=V.liga_id LEFT JOIN `user` U ON U.id=N.author_user_id WHERE N.id=' . $newsId . ' LIMIT 1';
		$q = @$db->connection->query($sql); $row = $q ? $q->fetch_assoc() : null; if ($q) $q->free();
		if (!$row) return null;
		$row['blocks'] = ClubNewsDataService::decodeBlocksFromRows($websoccer, $db, ClubNewsDataService::getBlocksForNews($db, $newsId), (int) $row['club_id']);
		$row['detail_url'] = $websoccer->getInternalUrl('club-news-details', 'id=' . $newsId, TRUE);
		return $row;
	}

	private static function card(array $c, $isTest) {
		$logo = self::clubLogo((string) ($c['club_logo'] ?? ''));
		$club = self::e($c['club_name'] ?? 'Verein');
		$league = self::e($c['league_name'] ?? '');
		$titleText = (string) ($c['title'] ?? 'Vereinsnews');
		$title = self::e($titleText);
		$category = self::e(self::categoryLabel((string) ($c['category'] ?? '')));
		$author = self::e($c['author_nick'] ?? '');
		$body = self::blocks($c['blocks'] ?? array(), $titleText);
		$detailUrl = self::e($c['detail_url'] ?? '');
		return '<div style="max-width:820px;margin:10px auto;font-family:Segoe UI,Roboto,Arial,sans-serif;background:#fff;border:2px solid #d3af3f;border-radius:8px;overflow:hidden;color:#17243a">'
			. '<div style="background:#d4af37;padding:15px 22px;font-size:20px;font-weight:800;letter-spacing:.7px">📰 ' . ($isTest ? 'TEST – ' : '') . 'VEREINSNEWS</div>'
			. '<div style="padding:20px 24px">'
			. '<div style="display:flex;align-items:center;gap:16px">' . $logo . '<div style="min-width:0;flex:1"><div style="font-size:21px;font-weight:800">' . $club . '</div>' . ($league !== '' ? '<div style="margin-top:4px;color:#526579">' . $league . '</div>' : '') . '<div style="margin-top:7px;font-size:13px;color:#526579">' . $category . ($author !== '' ? ' · von ' . $author : '') . '</div></div></div>'
			. '<div style="border-top:2px solid #547fb2;margin:17px 0 15px"></div>'
			. '<div style="font-size:24px;line-height:1.25;font-weight:800;margin-bottom:15px">' . $title . '</div>'
			. $body
			. '<div style="margin-top:20px;padding-top:14px;border-top:1px solid #d8e0ea"><a href="' . $detailUrl . '" style="font-weight:700;color:#245e9f;text-decoration:none">Vereinsnews im WebSoccer ansehen →</a></div>'
			. ($isTest ? '<div style="margin-top:11px;font-size:12px;color:#526579">TEST mit einer vorhandenen WebSoccer-Vereinsnews – es wurde keine News verändert.</div>' : '')
			. '</div></div>';
	}

	private static function blocks(array $blocks, $articleTitle) {
		$html = array(); $skipArticleHeading = true;
		foreach ($blocks as $block) {
			$type = (string) ($block['type'] ?? ''); $c = isset($block['content']) && is_array($block['content']) ? $block['content'] : array();
			if ($type === 'text') {
				$text = trim((string) ($c['body'] ?? $c['text'] ?? '')); if ($text !== '') $html[] = '<div style="margin:0 0 14px;line-height:1.65">' . nl2br(self::e($text)) . '</div>';
			} elseif ($type === 'heading') {
				$text = trim((string) ($c['text'] ?? $c['title'] ?? ''));
				if ($skipArticleHeading && self::sameText($text, $articleTitle)) { $skipArticleHeading = false; continue; }
				if ($text !== '') $html[] = '<div style="margin:18px 0 9px;font-size:18px;font-weight:800">' . self::e($text) . '</div>';
			} elseif ($type === 'quote') {
				$text = trim((string) ($c['body'] ?? $c['text'] ?? '')); $name = trim((string) ($c['person_name'] ?? $c['attribution'] ?? ''));
				if ($text !== '') $html[] = '<div style="margin:16px 0;padding:13px 16px;border-left:4px solid #d3af3f;background:#f5f7fa;font-style:italic;line-height:1.55">„' . nl2br(self::e($text)) . '“' . ($name !== '' ? '<div style="margin-top:7px;font-style:normal;font-weight:700">— ' . self::e($name) . '</div>' : '') . '</div>';
			} elseif ($type === 'list') {
				$items = isset($c['items']) && is_array($c['items']) ? $c['items'] : array(); $lis = array();
				foreach ($items as $item) { $item = trim((string) $item); if ($item !== '') $lis[] = '<li>' . self::e($item) . '</li>'; }
				if (count($lis)) $html[] = '<ul style="margin:0 0 15px;padding-left:22px;line-height:1.65">' . implode('', $lis) . '</ul>';
			} elseif ($type === 'player_card') {
				$players = isset($c['players']) && is_array($c['players']) ? $c['players'] : array(); $names = array();
				foreach ($players as $player) { if (!is_array($player) || trim((string) ($player['name'] ?? '')) === '') continue; $label = trim((string) ($player['label'] ?? '')); $names[] = self::e((string) $player['name']) . ($label !== '' ? ' <span style="color:#526579">(' . self::e($label) . ')</span>' : ''); }
				if (count($names)) $html[] = '<div style="margin:15px 0;padding:12px 14px;border:1px solid #d8e0ea;border-radius:5px;background:#f8fafc">👕 ' . implode('<br>👕 ', $names) . '</div>';
			} elseif ($type === 'divider') {
				$html[] = '<hr style="border:0;border-top:1px solid #d8e0ea;margin:18px 0">';
			} elseif ($type === 'match') {
				$home = trim((string) ($c['home_name'] ?? $c['home_team_name'] ?? '')); $away = trim((string) ($c['guest_name'] ?? $c['away_name'] ?? $c['guest_team_name'] ?? ''));
				if ($home !== '' || $away !== '') $html[] = '<div style="margin:15px 0;padding:12px 14px;border:1px solid #d8e0ea;border-radius:5px;background:#f8fafc;font-weight:700">⚽ ' . self::e($home ?: '—') . ' – ' . self::e($away ?: '—') . '</div>';
			} elseif (in_array($type, array('hero_image', 'image'), true)) {
				$image = self::newsImage((string) ($c['file'] ?? ''), (string) ($c['caption'] ?? '')); if ($image !== '') $html[] = $image;
			} elseif ($type === 'gallery') {
				$images = isset($c['images']) && is_array($c['images']) ? $c['images'] : array(); foreach ($images as $image) { if (is_array($image)) { $rendered = self::newsImage((string) ($image['file'] ?? ''), (string) ($image['caption'] ?? '')); if ($rendered !== '') $html[] = $rendered; } }
			}
		}
		return count($html) ? implode('', $html) : '<div style="line-height:1.6">Die vollständige Vereinsnews ist im WebSoccer verfügbar.</div>';
	}
	private static function newsImage($file, $caption) { $url = WoltLabForumBridgeService::getForumMediaUrl('club_news', $file); if ($url === '') return ''; return '<div style="margin:16px 0"><img src="' . self::e($url) . '" alt="' . self::e($caption) . '" style="display:block;max-width:100%;height:auto;border-radius:5px">' . (trim($caption) !== '' ? '<div style="margin-top:6px;font-size:13px;color:#526579">' . self::e($caption) . '</div>' : '') . '</div>'; }
	private static function clubLogo($file) { $url = WoltLabForumBridgeService::getForumMediaUrl('club', $file); return $url === '' ? '<span style="display:inline-block;width:72px;height:72px;line-height:72px;text-align:center;border:1px solid #d3af3f;border-radius:50%;font-size:28px">⚽</span>' : '<img src="' . self::e($url) . '" alt="" width="72" height="72" style="width:72px;height:72px;object-fit:contain">'; }
	private static function categoryLabel($category) { $labels = array('transfer' => 'Transfernews', 'spiel_vorschau' => 'Spielvorschau', 'spielbericht' => 'Spielbericht', 'statement' => 'Statement', 'pressemitteilung' => 'Pressemitteilung', 'sonder' => 'Vereinsnews'); return $labels[$category] ?? 'Vereinsnews'; }
	private static function sameText($a, $b) { $a = trim((string) $a); $b = trim((string) $b); if (function_exists('mb_strtolower')) return mb_strtolower($a, 'UTF-8') === mb_strtolower($b, 'UTF-8'); return strtolower($a) === strtolower($b); }
	private static function shorten($value, $limit) { return strlen($value) <= $limit ? $value : substr($value, 0, $limit - 1) . '…'; }
	private static function e($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
}

