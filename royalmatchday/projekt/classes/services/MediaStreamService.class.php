<?php
/**
 * Gemeinsame Ausgabeschicht für bereits vorhandene Medienkanäle.
 * Sie verhindert, dass dasselbe verlinkte Ereignis im gemischten Stream
 * gleichzeitig als Artikel, Vereinsmeldung und Kurzpost erscheint.
 */
class MediaStreamService {
	public static function entry(string $kind, array $row): array {
		return ['kind'=>$kind, 'sort_ts'=>(int)($row['published_at'] ?? $row['created_at']), 'data'=>$row];
	}

	public static function managerHeadlines(WebSoccer $ws, DbConnection $db, int $limit): array {
		$rows = MediaCenterDataService::getArticles($db, $limit);
		foreach ($rows as &$row) {
			$row['target'] = $ws->getInternalUrl('media-center','article='.(int)$row['id']);
		}
		unset($row);
		foreach (ClubNewsDataService::getLatestForHome($ws, $db, $limit) as $row) {
			$row = self::clubPreview($ws,$db,$row);
			$row['published_at'] = $row['created_at'];
			$row['source_kind'] = 'club_article';
			$row['target'] = $ws->getInternalUrl('club-news-details','id='.(int)$row['id']);
			$rows[] = $row;
		}
		return $rows;
	}

	public static function clubPreview(WebSoccer $ws, DbConnection $db, array $row): array {
		$id = (int)$row['id'];
		$row['hero_image'] = $row['hero_image'] ?? ClubNewsDataService::getHeroImageUrlForNews($ws, $db, $id);
		$row['subtitle'] = '';
		$body = [];
		foreach (ClubNewsDataService::getBlocksForNews($db, $id) as $block) {
			if ($block['block_type'] !== ClubNewsDataService::BLK_TEXT) continue;
			$data = json_decode((string)$block['content_json'], true) ?: [];
			$text = html_entity_decode(strip_tags((string)($data['body'] ?? $data['html'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
			if (trim($text) !== '') $body[] = trim($text);
		}
		if ($body) {
			$text = preg_replace('/\s+/u', ' ', implode(' ', $body));
			$row['subtitle'] = mb_strlen($text) > 200 ? mb_substr($text, 0, 197).'…' : $text;
			$row['read_minutes'] = max(1, (int)ceil(count(preg_split('/\s+/u', $text)) / 220));
		}
		return $row;
	}

	public static function compareNewest(array $a, array $b): int {
		return ($b['sort_ts'] <=> $a['sort_ts'])
			?: strcmp($a['kind'], $b['kind'])
			?: ((int)$b['data']['id'] <=> (int)$a['data']['id']);
	}

	public static function deduplicate(array $stream) {
		$out = array();
		$seen = array();
		foreach ($stream as $entry) {
			$key = self::eventKey($entry);
			if ($key !== '' && isset($seen[$key])) continue;
			if ($key !== '') $seen[$key] = true;
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * Interne Artikelverweise aus bereits gespeicherten Social-Links lesen.
	 * Relative Verweise bleiben bei einem Umzug der Installation gültig.
	 */
	public static function articleReference(WebSoccer $websoccer, string $url): ?array {
		$parts = parse_url($url);
		if (!$parts || empty($parts['query'])) return null;
		$host = strtolower((string)($parts['host'] ?? ''));
		$siteHost = strtolower((string)parse_url((string)$websoccer->getConfig('homepage'), PHP_URL_HOST));
		$requestHost = strtolower((string)parse_url('http://'.($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
		if ($host !== '' && $host !== $siteHost && $host !== $requestHost) return null;
		$path = rtrim((string)($parts['path'] ?? ''), '/');
		$context = rtrim((string)$websoccer->getConfig('context_root'), '/');
		if ($path !== '' && $path !== $context && $path !== $context.'/index.php') return null;
		parse_str($parts['query'], $query);
		$page = $query['page'] ?? '';
		if (!in_array($page, ['club-news-details','media-center'], true)) return null;
		$key = $page === 'club-news-details' ? 'id' : 'article';
		$id = filter_var($query[$key] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
		return $id ? ['page'=>$page, 'id'=>$id, 'key'=>$key] : null;
	}

	public static function publicClubArticle(DbConnection $db, int $id): ?array {
		$article = ClubNewsDataService::getNewsById($db, $id);
		if (!$article || LeagueVisibilityService::isHiddenClub($db, (int)$article['verein_id'])) {
			return null;
		}
		return $article;
	}

	private static function eventKey(array $entry) {
		$data = isset($entry['data']) && is_array($entry['data']) ? $entry['data'] : array();
		$kind = $entry['kind'] ?? '';
		if ((int)($data['id'] ?? 0) > 0) return $kind.':'.(int)$data['id'];
		$story = trim((string) ($data['story_key'] ?? ''));
		if ($story !== '') return 'story:' . strtolower($story) . ':' . (int) ($data['story_phase'] ?? 1);

		$link = trim((string) ($data['link_url'] ?? ''));
		if ($link !== '') return 'link:' . strtolower(preg_replace('/([?&])utm_[^&]+/i', '', $link));

		$rumor = trim((string) ($data['rumor_type'] ?? ''));
		$playerId = (int) ($data['player_id'] ?? 0);
		$targetId = (int) ($data['target_verein_id'] ?? 0);
		if ($rumor !== '' && $playerId > 0) return 'rumor:' . $rumor . ':' . $playerId . ':' . $targetId;

		// Für nicht verknüpfte Beiträge nur sehr nahe, praktisch identische Texte
		// zusammenführen. Verschiedene Berichte zum selben Thema bleiben erhalten.
		$text = trim((string) ($data['title'] ?? $data['text'] ?? ''));
		if ($text === '') return '';
		$text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
		$text = preg_replace('/[^\pL\pN]+/u', ' ', $text);
		$bucket = (int) floor(((int) ($entry['sort_ts'] ?? 0)) / 21600);
		return 'text:' . sha1(trim($text)) . ':' . $bucket;
	}
}
?>
