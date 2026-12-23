<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Data service for user messages.
 */
class MessagesDataService {

	/** @var bool|null null = unchecked */
	private static $_briefeVereinColumn = null;
	private static $folderColumns = null;
	private const OPTIONAL_MAIL = ['finance','fanshop','fmtv','match','training','fans','deadlines'];

	public static function foldersReady(DbConnection $db): bool {
		if (self::$folderColumns === null) {
			$r = $db->executeQuery("SHOW COLUMNS FROM briefe WHERE Field IN ('mail_folder','mail_starred','mail_pinned','mail_trashed_at','mail_thread')");
			self::$folderColumns = $r && $r->num_rows === 5;
			if ($r) $r->free();
		}
		return self::$folderColumns;
	}

	public static function preferences(DbConnection $db, int $userId): array {
		if (!self::foldersReady($db) || !DatabaseMigrationService::isMigrationApplied($db,'202611280001')) return [];
		$config = array_fill_keys(self::OPTIONAL_MAIL,true);
		foreach ($db->queryRows("SELECT category,enabled FROM mail_user_preference WHERE user_id=$userId") as $row) {
			if (array_key_exists($row['category'],$config)) $config[$row['category']] = (bool)$row['enabled'];
		}
		return $config;
	}

	public static function setPreferences(DbConnection $db, int $userId, array $enabled): void {
		if ($userId < 1 || !self::preferences($db,$userId)) throw new InvalidArgumentException('Die Nachrichteneinstellungen sind nicht verfügbar.');
		$values = [];
		foreach (self::OPTIONAL_MAIL as $category) {
			$choice = (int)in_array($category,$enabled,true);
			$values[] = "($userId,'$category',$choice)";
		}
		$db->executeQuery('INSERT INTO mail_user_preference (user_id,category,enabled) VALUES '.implode(',',$values)
			.' AS new_values ON DUPLICATE KEY UPDATE enabled=new_values.enabled');
	}

	public static function mailboxToken(): string {
		return $_SESSION['mailbox_csrf'] ??= bin2hex(random_bytes(32));
	}

	public static function requireMailboxPost(): void {
		if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
			|| !is_string($_POST['mailbox_csrf'] ?? null)
			|| !hash_equals(self::mailboxToken(),$_POST['mailbox_csrf'])) {
			throw new InvalidArgumentException('Die Postfachaktion ist abgelaufen. Bitte lade die Seite neu.');
		}
	}

	private static function ownedMail(WebSoccer $ws, DbConnection $db, array &$args): string {
		$uid = (int) $ws->getUser()->id;
		$args[] = $uid;
		$club = self::_inboxClubSqlAppend($ws, $db, $args);
		$args[] = $uid;
		return "((L.typ = 'eingang' AND L.empfaenger_id = %d" . $club . ") OR (L.typ = 'ausgang' AND L.absender_id = %d))";
	}

	public static function updateMailbox(WebSoccer $ws, DbConnection $db, array $ids, string $operation): int {
		if (!self::foldersReady($db)) throw new RuntimeException('Die Postfach-Migration fehlt.');
		$ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0))), 0, 200);
		if (!$ids || !(int) $ws->getUser()->id) return 0;
		$args = [];
		$where = 'id IN (' . implode(',', $ids) . ') AND ' . str_replace('L.', '', self::ownedMail($ws, $db, $args));
		$values = match ($operation) {
			'archive' => ['mail_folder'=>'archive'],
			'trash' => ['mail_folder'=>'trash', 'mail_trashed_at'=>getNowAsTimestamp()],
			'restore' => ['mail_folder'=>'active', 'mail_trashed_at'=>0],
			'star' => ['mail_starred'=>1],
			'unstar' => ['mail_starred'=>0],
			'pin' => ['mail_pinned'=>1],
			'unpin' => ['mail_pinned'=>0],
			'read' => ['gelesen'=>1],
			'unread' => ['gelesen'=>0],
			default => throw new InvalidArgumentException('Ungültige Postfachaktion.'),
		};
		if ($operation === 'trash') $where .= " AND mail_folder <> 'trash'";
		if ($operation === 'archive') $where .= " AND mail_folder = 'active'";
		if ($operation === 'restore') $where .= " AND mail_folder <> 'active'";
		if ($operation === 'unread' || $operation === 'read') $where .= " AND typ = 'eingang'";
		$db->queryUpdate($values, 'briefe', $where, $args);
		return (int) $db->connection->affected_rows;
	}

	private static function activeMailbox(DbConnection $db, string $alias = 'L.'): string {
		return self::foldersReady($db) ? ' AND ' . $alias . "mail_folder = 'active'" : '';
	}


	/**
	 * Ensures optional club scoping column exists (runtime migration for existing DBs).
	 */
	public static function ensureBriefeVereinIdColumn(DbConnection $db) {
		
		if (self::$_briefeVereinColumn !== null) {
			return;
		}
		self::$_briefeVereinColumn = false;
		try {
			$res = $db->executeQuery("SHOW COLUMNS FROM `briefe` LIKE 'verein_id'");
			$needsAlter = (!$res || $res->num_rows < 1);
			if ($res) {
				$res->free();
			}
			if ($needsAlter && (!class_exists('DatabaseMigrationService') || !DatabaseMigrationService::shouldBlockRuntimeDdl($db))) {
				@$db->connection->query('ALTER TABLE `briefe` ADD COLUMN `verein_id` INT(10) NULL DEFAULT NULL AFTER `typ`');
				@$db->connection->query('ALTER TABLE `briefe` ADD KEY `briefe_verein_id_idx` (`verein_id`)');
			}
			$chk = $db->executeQuery("SHOW COLUMNS FROM `briefe` LIKE 'verein_id'");
			if ($chk && $chk->num_rows > 0) {
				self::$_briefeVereinColumn = true;
			}
			if ($chk) {
				$chk->free();
			}
		} catch (Throwable $e) {
		}
	}

	public static function briefeVereinColumnActive(DbConnection $db) {
		self::ensureBriefeVereinIdColumn($db);
		return self::$_briefeVereinColumn === true;
	}

	/**
	 * Adds verein_id to a briefe INSERT when the column exists and a club id is given.
	 *
	 * @param array<string,string> $columns
	 * @param int $vereinId
	 */
	public static function mergeBriefeVereinId(DbConnection $db, array &$columns, $vereinId) {
		if (!self::briefeVereinColumnActive($db)) {
			return;
		}
		$vid = (int) $vereinId;
		if ($vid > 0) {
			$columns['verein_id'] = (string) $vid;
		}
	}

	/**
	 * Inbox filter: messages without club or matching the user's currently selected club.
	 *
	 * @param array<int,int|string> $params
	 */
	private static function _inboxClubSqlAppend(WebSoccer $websoccer, DbConnection $db, array &$params) {
		if (!self::briefeVereinColumnActive($db)) {
			return '';
		}
		$cid = (int) $websoccer->getUser()->getClubId($websoccer, $db);
		if ($cid < 1) {
			return ' AND L.verein_id IS NULL';
		}
		$params[] = $cid;
		return ' AND (L.verein_id IS NULL OR L.verein_id = %d) ';
	}

	/**
	 * Same as {@see _inboxClubSqlAppend()} for UPDATE/DELETE on `briefe` without table alias.
	 *
	 * @param array<int,int|string> $params
	 */
	private static function _briefeClubWhereNoAlias(WebSoccer $websoccer, DbConnection $db, array &$params) {
		return str_replace('L.', '', self::_inboxClubSqlAppend($websoccer, $db, $params));
	}

	public static function enrichMailboxDetail(WebSoccer $websoccer, DbConnection $db, array &$message): void {
		self::enrichInboxMessageForUi($message);
		MailboxHistoricalContent::enrich($websoccer,$db,$message);
		self::resolveOfferForMailbox($websoccer, $db, $message);
		$stadiumOffers = $message['inbox_structured']['stadium_offers'] ?? [];
		if ($stadiumOffers) {
			$club = (int)($message['verein_id'] ?? 0);
			$ids = implode(',',array_filter(array_map('intval',array_column($stadiumOffers,'id'))));
			$available = $decisions = [];
			if ($ids && $club && $db->queryRows("SHOW TABLES LIKE 'stadium_sponsor_offer'")) {
				$available = array_column($db->queryRows("SELECT id,expires_at FROM stadium_sponsor_offer WHERE team_id=$club AND id IN ($ids)"),'expires_at','id');
			}
			if ($ids && $club && DatabaseMigrationService::isMigrationApplied($db,'202611280003')) {
				$decisions = array_column($db->queryRows("SELECT offer_id,status FROM stadium_sponsor_offer_outcome WHERE team_id=$club AND offer_id IN ($ids)"),'status','offer_id');
			}
			$open = 0;
			$now = (int)getNowAsTimestamp();
			foreach ($stadiumOffers as &$card) {
				$offerId = (int)$card['id'];
				$card['current'] = $decisions[$offerId] ?? (isset($available[$offerId]) && (int)$available[$offerId] > $now
					? 'open' : ((int)($available[$offerId] ?? $card['deadline']) <= $now ? 'expired' : ''));
				$open += (int)($card['current'] === 'open');
			}
			unset($card);
			$message['inbox_structured']['stadium_offers'] = $stadiumOffers;
			$message['inbox_structured']['stadium_offers_open'] = $open;
			$message['inbox_action_required'] = $open > 0;
		}
		$sponsorOffers = $message['inbox_structured']['sponsor_offers'] ?? [];
		if ($sponsorOffers) {
			$clubId = (int) $websoccer->getUser()->getClubId($websoccer,$db);
			$open = false;
			foreach ($sponsorOffers as &$card) {
				$offer = $clubId ? SponsorsDataService::getOfferById($db,$clubId,(int)$card['id']) : null;
				$status = $offer['status'] ?? '';
				if (in_array($status,['open','negotiating'],true) && (int)$offer['expires_at'] <= getNowAsTimestamp()) $status = 'expired';
				$card['current'] = $status;
				$open = $open || in_array($status,['open','negotiating'],true);
			}
			unset($card);
			$message['inbox_structured']['sponsor_offers'] = $sponsorOffers;
			$message['inbox_action_required'] = $open;
		}
	}

	public static function resolveOfferForMailbox(WebSoccer $ws, DbConnection $db, array &$message): void {
		$data = &$message['inbox_structured'];
		$offerId = (int) ($data['transfer_offer']['id'] ?? 0);
		if ($offerId < 1) return;
		$uid = (int) $ws->getUser()->id;
		$clubId = (int) $ws->getUser()->getClubId($ws, $db);
		$offer = TransferNegotiationService::getOffer($db, $offerId);
		$valid = $offer && ((int) $offer['sender_user_id'] === $uid
			|| ($clubId > 0 && (int) $offer['receiver_club_id'] === $clubId));
		$status = 'Nicht mehr verfügbar';
		if ($valid) {
			$deadline = (int) ($offer['expires_at'] ?? 0);
			$state = (string) ($offer['club_status'] ?? '');
			$status = match (true) {
				$state === 'rejected' || (int) ($offer['rejected_date'] ?? 0) > 0 => 'Abgelehnt',
				$state === 'accepted' => 'Angenommen',
				$state === 'withdrawn' => 'Zurückgezogen',
				$state === 'expired' || ($deadline > 0 && $deadline <= getNowAsTimestamp()) => 'Abgelaufen',
				in_array($state, ['countered','reviewing'], true) => 'In Bearbeitung',
				default => 'Offen',
			};
		}
		$message['inbox_offer_status'] = $status;
		$message['inbox_action_required'] = $message['inbox_action_required'] && in_array($status, ['Offen','In Bearbeitung'], true);
		$data['actions'] = array_values(array_filter($data['actions'] ?? [], static fn($action) => ($action['page'] ?? '') !== 'transfer-negotiation'));
		if ($valid) array_unshift($data['actions'], ['label'=>'Zum Transferangebot','page'=>'transfer-negotiation','query'=>'offer_id='.$offerId,'variant'=>'primary']);
	}

	public static function getInboxMessages(WebSoccer $websoccer, DbConnection $db, $startIndex, $entries_per_page) {
		return self::getInboxMessagesWithFilter($websoccer, $db, $startIndex, $entries_per_page, 'all', true);
	}

	/**
	 * @param string $filterKey one of: all, unread, transfers, loans, board, sportcourt, scouts, fanshop, youth, interviews, finance, system, archive, misc
	 * @param bool $sortNewestFirst
	 * @return array<int, array<string,mixed>>
	 */
	public static function getInboxMessagesWithFilter(WebSoccer $websoccer, DbConnection $db, $startIndex, $entries_per_page, $filterKey, $sortNewestFirst = true, string $search = '', array $facets = []) {
		self::ensureBriefeVereinIdColumn($db);
		$built = self::_inboxWhereForFilter($websoccer, $db, $websoccer->getUser()->id, $filterKey, $sortNewestFirst, $search, $facets);
		return self::getMessagesByCondition($websoccer, $db, $startIndex, $entries_per_page, $built['where'], $built['params']);
	}

	/**
	 * @param string $filterKey see {@see getInboxMessagesWithFilter()}
	 */
	public static function countInboxMessagesWithFilter(WebSoccer $websoccer, DbConnection $db, $filterKey, string $search = '', array $facets = []) {
		self::ensureBriefeVereinIdColumn($db);
		$built = self::_inboxWhereForFilter($websoccer, $db, $websoccer->getUser()->id, $filterKey, true, $search, $facets);
		$columns = 'COUNT(*) AS hits';
		$fromTable = 'briefe AS L';
		$result = $db->querySelect($columns, $fromTable, $built['whereCount'], $built['params']);
		$letters = $result->fetch_array();
		$result->free();
		if (isset($letters['hits'])) {
			return (int) $letters['hits'];
		}
		return 0;
	}

	/**
	 * Aggregated counts for the inbox hub (one scan of all inbox rows).
	 *
	 * @return array<string,int>
	 */
	public static function getInboxHubStats(WebSoccer $websoccer, DbConnection $db) {
		self::ensureBriefeVereinIdColumn($db);
		$userId = (int) $websoccer->getUser()->id;
		$params = array($userId);
		$where = "L.empfaenger_id = %d AND L.typ = 'eingang'" . self::_inboxClubSqlAppend($websoccer, $db, $params) . self::activeMailbox($db);
		$columns = array(
			'L.gelesen' => 'gelesen',
			'L.absender_id' => 'sender_id',
			'L.datum' => 'datum',
			'L.absender_name' => 'absender_name',
			'L.betreff' => 'betreff',
			'L.nachricht' => 'nachricht',
		);
		$result = $db->querySelect($columns, 'briefe AS L', $where, $params);
		$stats = array(
			'total' => 0,
			'unread' => 0,
			'read' => 0,
			'important' => 0,
			'action' => 0,
			'federation' => 0,
			'competitions' => 0,
			'cup' => 0,
			'sportcourt' => 0,
			'board' => 0,
			'fanshop' => 0,
			'finance' => 0,
			'transfers' => 0,
			'loans' => 0,
			'scouts' => 0,
			'youth' => 0,
			'interviews' => 0,
			'league' => 0,
			'sponsors' => 0,
			'medical' => 0,
			'players' => 0,
			'awards' => 0,
			'events' => 0,
			'managers' => 0,
			'rmdnews' => 0,
			'match' => 0, 'training' => 0, 'fans' => 0, 'stadium' => 0, 'campus' => 0, 'staff' => 0, 'contracts' => 0,
			'system' => 0,
			'misc' => 0,
			'archive' => 0,
		);
		while ($row = $result->fetch_array()) {
			$stats['total']++;
			if (isset($row['gelesen']) && (string) $row['gelesen'] === '0') {
				$stats['unread']++;
			} else {
				$stats['read']++;
			}
			$meta = self::classifyInboxMessageRow($row);
			if ($meta['priority'] === 'critical' || $meta['priority'] === 'important') {
				$stats['important']++;
			}
			if (!empty($meta['action_required'])) {
				$stats['action']++;
			}
			if (!empty($row['datum']) && (int) $row['datum'] < (getNowAsTimestamp() - 7776000)) {
				$stats['archive']++;
			}
			$b = $meta['bucket'];
			if (isset($stats[$b])) {
				$stats[$b]++;
			} else {
				$stats['misc']++;
			}
		}
		$result->free();
		if (self::foldersReady($db)) {
			foreach (['starred','archive','trash'] as $folder) $stats[$folder] = self::countInboxMessagesWithFilter($websoccer,$db,$folder);
		}
		if (MailboxOperations::ready($db)) $stats['action'] = self::countInboxMessagesWithFilter($websoccer,$db,'action');
		$stats['fans_finance'] = (int) $stats['fanshop'] + (int) $stats['finance'];
		$stats['storage_percent'] = min(100, max(4, (int) round(((int) $stats['total'] / 200) * 100)));
		return $stats;
	}

	/**
	 * Adds UI fields for inbox cards (preview text, category, priority, icon).
	 *
	 * @param array<string,mixed> $message
	 */
	public static function enrichInboxMessageForUi(array &$message) {
		$message['subject'] = self::_replaceLegacyNotificationKey(isset($message['subject']) ? $message['subject'] : '');
		$meta = self::classifyInboxMessageRow($message);
		$message['inbox_bucket'] = $meta['bucket'];
		$message['inbox_priority'] = $meta['priority'];
		$message['inbox_icon'] = $meta['icon'];
		$message['inbox_content_visible'] = preg_replace('/<!--\s*CFM_(?:MESSAGE:[A-Za-z0-9+\/=]+|META[^>]*|GROUP:[^>]*|BACKFILL:[^>]*)\s*-->/u', '', isset($message['content']) ? (string) $message['content'] : '');
		$message['inbox_content_visible'] = self::_replaceLegacyNotificationKey($message['inbox_content_visible']);
		if (!empty($message['sender_id']) && !empty($message['mail_thread'])) {
			$message['personal_body_html'] = MailboxOperations::formatPersonal($message['inbox_content_visible']);
		}
		$message['inbox_preview'] = self::_inboxPreviewText($message['inbox_content_visible']);
		$message['inbox_label_key'] = $meta['label_key'];
		$message['inbox_important'] = ($meta['priority'] === 'critical' || $meta['priority'] === 'important');
		$message['inbox_action_required'] = !empty($meta['action_required']) && (!isset($message['open_reference']) || (bool)$message['open_reference']);
		$message['inbox_structured'] = isset($meta['structured']) ? $meta['structured'] : array();
		$message['inbox_sender_crest'] = basename(str_replace('\\', '/', (string) ($message['inbox_structured']['transfer_offer']['from_club_crest'] ?? $message['inbox_structured']['club_crest'] ?? $message['sender_crest'] ?? '')));
		$portrait = basename(str_replace('\\','/',(string)($message['inbox_structured']['entity_card']['player_picture'] ?? $message['inbox_structured']['player_card']['picture'] ?? '')));
		$sponsor = basename(str_replace('\\','/',(string)($message['inbox_structured']['sponsor_offers'][0]['logo'] ?? '')));
		$message['inbox_avatar_file'] = $portrait ?: ($message['inbox_sender_crest'] ?: $sponsor);
		$message['inbox_avatar_folder'] = $portrait ? 'player' : ($message['inbox_sender_crest'] ? 'club' : 'sponsor');
		$message['inbox_sender_initial'] = self::_senderInitial(isset($message['sender_name']) ? $message['sender_name'] : '');
	}

	/**
	 * Adds a backwards-compatible structured payload to a regular message body.
	 * Existing readers still see the plain text; the new inbox renders the JSON data as cards/tables.
	 */
	public static function buildStructuredMessageContent($plainText, array $payload) {
		$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$category = self::_normaliseInboxBucket(isset($payload['category']) ? $payload['category'] : 'misc');
		$priority = self::_normaliseInboxPriority(isset($payload['priority']) ? $payload['priority'] : 'info');
		$action = !empty($payload['action_required']) ? '1' : '0';
		return trim((string) $plainText) . "\n<!-- CFM_META CATEGORY:" . $category . " PRIORITY:" . $priority . " ACTION:" . $action . " -->\n<!-- CFM_MESSAGE:" . base64_encode($json === false ? '{}' : $json) . " -->";
	}

	/**
	 * Writes an automated event to the manager mailbox. A group key collects
	 * repeated events in one daily digest instead of flooding the inbox. When a
	 * new item arrives, an already opened digest becomes unread again.
	 */
	public static function createManagerInboxMessage(DbConnection $db, $userId, $teamId, $sender, $subject, $plainText, array $payload = array(), $groupKey = '') {
		$userId = (int) $userId;
		$teamId = (int) $teamId;
		if ($userId < 1 || !getConfig('messages_enabled')) return 0;

		$sender = trim((string) $sender) ?: 'Vereinsbüro';
		$subject = trim((string) $subject) ?: 'Neue Vereinsmitteilung';
		$plainText = trim((string) $plainText);
		$payload['category'] = self::_normaliseInboxBucket($payload['category'] ?? 'system') ?: 'system';
		$payload['priority'] = self::_normaliseInboxPriority($payload['priority'] ?? 'info');
		$optional = $payload['preference'] ?? ($groupKey !== '' ? $payload['category'] : '');
		if ($payload['priority'] === 'info' && empty($payload['action_required']) && in_array($optional,self::OPTIONAL_MAIL,true)
			&& !(self::preferences($db,$userId)[$optional] ?? true)) return 0;

		$period = date('Ymd',getNowAsTimestamp());
		if ($payload['priority'] === 'info' && empty($payload['action_required']) && isset(MailboxTemplates::OPTIONAL[$optional]) && MailboxOperations::ready($db)) {
			$template = MailboxTemplates::all($db)[$optional] ?? null;
			if ($template && !(int)$template['enabled']) return 0;
			if (!empty($template['subject_format'])) $subject = strtr($template['subject_format'],['{subject}'=>$subject]);
			if (!empty($template['body_format'])) $plainText = strtr($template['body_format'],['{text}'=>$plainText]);
			if ($groupKey !== '') {
				$cadence = MailboxTemplates::routine($db,$userId);
				if ($cadence === 'none') return 0;
				if ($cadence === 'individual') $groupKey = '';
				if ($cadence === 'weekly') $period = date('o-\WW',getNowAsTimestamp());
			}
		}

		$marker = '';
		if (trim((string) $groupKey) !== '') {
			$safeGroup = preg_replace('/[^a-z0-9_.-]+/i', '-', trim((string) $groupKey));
			$marker = 'CFM_GROUP:' . $safeGroup . ':' . $period;
			$escapedMarker = $db->connection->real_escape_string($marker);
			$where = "empfaenger_id = " . $userId . " AND typ = 'eingang' AND CONVERT(nachricht USING utf8mb4) LIKE '%" . $escapedMarker . "%'" . self::activeMailbox($db, '');
			if (self::briefeVereinColumnActive($db) && $teamId > 0) $where .= ' AND (verein_id IS NULL OR verein_id = ' . $teamId . ')';
			$existing = $db->connection->query('SELECT id,nachricht FROM briefe WHERE ' . $where . ' ORDER BY datum DESC,id DESC LIMIT 1');
			$row = $existing ? $existing->fetch_assoc() : null;
			if ($existing) $existing->free();
			if ($row) {
				$visible = preg_replace('/<!--\s*CFM_(?:MESSAGE:[A-Za-z0-9+\/=]+|META[^>]*|GROUP:[^>]*|BACKFILL:[^>]*)\s*-->/u', '', (string) ($row['nachricht'] ?? ''));
				$visible = trim((string) $visible);
				$item = '• ' . ltrim($plainText, "• \t\r\n");
				if (in_array($item,preg_split('/\R/u',$visible),true)) return (int)$row['id'];
				$visible .= "\n" . $item;
				$content = self::buildStructuredMessageContent($visible, $payload) . "\n<!-- " . $marker . " -->";
				$db->queryUpdate(array('nachricht' => $content, 'datum' => (string) getNowAsTimestamp(), 'gelesen' => '0'), 'briefe', 'id = %d', (int) $row['id']);
				return (int) $row['id'];
			}
			$plainText = "Zusammenfassung:\n• " . ltrim($plainText, "• \t\r\n");
		}

		$content = self::buildStructuredMessageContent($plainText, $payload);
		if ($marker !== '') $content .= "\n<!-- " . $marker . " -->";
		$escapedContent = $db->connection->real_escape_string($content);
		$duplicate = $db->connection->query("SELECT id FROM briefe WHERE empfaenger_id=" . $userId . " AND typ='eingang' AND datum >= " . (getNowAsTimestamp() - 300) . " AND CONVERT(nachricht USING utf8mb4)=CONVERT('" . $escapedContent . "' USING utf8mb4) ORDER BY id DESC LIMIT 1");
		$duplicateRow = $duplicate ? $duplicate->fetch_assoc() : null;
		if ($duplicate) $duplicate->free();
		if ($duplicateRow) return (int) $duplicateRow['id'];
		$columns = array('empfaenger_id'=>(string) $userId,'absender_id'=>null,'absender_name'=>mb_substr($sender,0,50,'UTF-8'),'datum'=>(string) getNowAsTimestamp(),'betreff'=>mb_substr($subject,0,50,'UTF-8'),'nachricht'=>$content,'gelesen'=>'0','typ'=>'eingang');
		self::mergeBriefeVereinId($db, $columns, $teamId);
		$db->queryInsert($columns, 'briefe');
		return (int) $db->getLastInsertedId();
	}

	/** Makes legacy rows with untranslated notification keys readable as well. */
	private static function _replaceLegacyNotificationKey($content) {
		$content = trim((string) $content);
		$fallbacks = array(
			'transferoffer_notification_room_message' => 'Neue Nachricht in der Transferverhandlung.',
			'transferoffer_notification_countered' => 'Zum Transferangebot liegt ein Gegenangebot vor.',
			'transferoffer_notification_rejected' => 'Der angefragte Verein hat das Transferangebot abgelehnt.',
			'transferoffer_notification_executed' => 'Der Transfer wurde erfolgreich abgeschlossen.',
			'transferoffer_notification_accepted' => 'Das Transferangebot wurde angenommen. Die Vertragsverhandlung kann beginnen.',
			'transferoffer_notification_offerreceived' => 'Ein neues Transferangebot ist eingegangen.',
			'stadium_notification_naming_offer' => 'Ein neues Angebot für die Stadion-Namensrechte ist eingegangen.',
			'stadium_notification_ads_offer' => 'Ein neues Angebot für Stadionwerbung ist eingegangen.',
			'stadium_notification_sponsor_offers' => 'Neue Stadion-Sponsorenangebote sind eingegangen.',
			'sponsor_notification_new_offers' => 'Neue Sponsorenangebote sind eingegangen.',
			'player_strength_report_resolved_notification' => 'Deine Stärkemeldung wurde geprüft und erledigt.',
			'match_sponsorpayment_subject' => 'Sponsorenprämie',
			'sponsor_base_season_subject' => 'Sponsoren-Grundzahlung',
		);
		if (isset($fallbacks[$content])) {
			return $fallbacks[$content];
		}
		return str_replace(array_keys($fallbacks), array_values($fallbacks), $content);
	}

	/**
	 * Creates one compact catch-up message for the active season. The embedded
	 * marker makes the import idempotent per user, club and season.
	 */
	public static function backfillCurrentSeasonMessages(WebSoccer $websoccer, DbConnection $db) {
		if (!getConfig('messages_enabled') || !$websoccer->getUser()) return 0;
		$userId = (int) $websoccer->getUser()->id;
		$teamId = (int) $websoccer->getUser()->getClubId($websoccer, $db);
		if ($userId < 1 || $teamId < 1) return 0;

		$season = null;
		try {
			$r = $db->querySelect(
				'S.id,S.name,S.liga_id,S.season_cycle_id,C.created_at',
				'verein V INNER JOIN saison S ON S.liga_id=V.liga_id LEFT JOIN season_cycle C ON C.id=S.season_cycle_id',
				"V.id=%d AND S.beendet <> '1' ORDER BY S.id DESC",
				$teamId,
				1
			);
			$season = $r ? $r->fetch_array() : null;
			if ($r) $r->free();
		} catch (Throwable $e) {
			$r = $db->querySelect('S.id,S.name,S.liga_id', 'verein V INNER JOIN saison S ON S.liga_id=V.liga_id', "V.id=%d AND S.beendet <> '1' ORDER BY S.id DESC", $teamId, 1);
			$season = $r ? $r->fetch_array() : null;
			if ($r) $r->free();
		}
		$seasonId = (int) ($season['id'] ?? 0);
		if ($seasonId < 1) return 0;

		$marker = 'CFM_BACKFILL:' . $userId . ':' . $teamId . ':' . $seasonId;
		$markerEsc = $db->connection->real_escape_string($marker);
		$clubWhere = self::briefeVereinColumnActive($db) ? ' AND (verein_id IS NULL OR verein_id=' . $teamId . ')' : '';
		$done = $db->connection->query("SELECT id FROM briefe WHERE empfaenger_id=" . $userId . " AND CONVERT(nachricht USING utf8mb4) LIKE '%" . $markerEsc . "%'" . $clubWhere . ' LIMIT 1');
		$doneRow = $done ? $done->fetch_assoc() : null;
		if ($done) $done->free();
		if ($doneRow) return 0;

		$now = getNowAsTimestamp();
		$startTs = (int) ($season['created_at'] ?? 0);
		if ($startTs < 1 || $startTs > $now) {
			$mr = $db->querySelect('MIN(datum) AS first_match', 'spiel', 'saison_id=%d', $seasonId, 1);
			$mrow = $mr ? $mr->fetch_array() : null;
			if ($mr) $mr->free();
			$firstMatch = (int) ($mrow['first_match'] ?? 0);
			$startTs = $firstMatch > 0 ? min($now, $firstMatch - 30 * 86400) : $now - 90 * 86400;
		}
		$startTs = max($now - 366 * 86400, $startTs);

		$timeline = array();
		$nr = $db->querySelect(
			'eventdate,message_key,message_data,eventtype',
			'notification',
			"user_id=%d AND eventdate >= %d AND eventdate <= %d AND (team_id=%d OR team_id IS NULL) ORDER BY eventdate ASC,id ASC",
			array($userId,$startTs,$now,$teamId),
			250
		);
		while ($nr && ($n = $nr->fetch_array())) {
			$key = (string) ($n['message_key'] ?? '');
			$text = hasMessage($key) ? getMessage($key) : $key;
			$data = json_decode((string) ($n['message_data'] ?? ''), true);
			if (is_array($data)) foreach ($data as $name=>$value) {
				$replacement = is_scalar($value) || $value === null ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE);
				$text = str_replace('{' . $name . '}', (string) $replacement, $text);
			}
			$text = trim(strip_tags(str_ireplace(array('<br>','<br/>'), ' ', $text)));
			if ($text === '') continue;
			$meta = self::classifyInboxMessageRow(array('absender_name'=>'','betreff'=>$key,'nachricht'=>$text));
			$timeline[] = array('ts'=>(int) $n['eventdate'],'date'=>date('d.m.Y H:i',(int) $n['eventdate']),'category'=>$meta['bucket'],'icon'=>$meta['icon'],'text'=>$text);
		}
		if ($nr) $nr->free();

		$financeCount = 0;
		$fr = $db->querySelect(
			'datum,betrag,verwendung,absender',
			'konto',
			"verein_id=%d AND datum >= %d AND datum <= %d AND LOWER(verwendung) REGEXP 'tv|prize|award|preisgeld|reward|sponsor|steuer|tax|rate|installment|fund' ORDER BY datum ASC,id ASC",
			array($teamId,$startTs,$now),
			150
		);
		while ($fr && ($f = $fr->fetch_array())) {
			$label = class_exists('BankAccountDataService')
				? BankAccountDataService::resolveStatementSubject((string) $f['verwendung'])
				: (hasMessage((string) $f['verwendung']) ? getMessage((string) $f['verwendung']) : (string) $f['verwendung']);
			$timeline[] = array('ts'=>(int) $f['datum'],'date'=>date('d.m.Y H:i',(int) $f['datum']),'category'=>'finance','icon'=>'💶','text'=>$label . ': ' . (((int) $f['betrag'] >= 0) ? '+' : '−') . number_format(abs((int) $f['betrag']),0,',','.') . ' €');
			$financeCount++;
		}
		if ($fr) $fr->free();

		usort($timeline, function($a,$b){ return ((int) $a['ts']) <=> ((int) $b['ts']); });
		$unique = array(); $cleanTimeline = array();
		foreach ($timeline as $item) {
			$hash = md5((string) $item['date'] . '|' . (string) $item['category'] . '|' . (string) $item['text']);
			if (isset($unique[$hash])) continue;
			$unique[$hash] = true; $cleanTimeline[] = $item;
		}
		$timeline = array_slice($cleanTimeline, -200);
		$fixtures = array();
		$leagueId = (int) ($season['liga_id'] ?? 0);
		if ($leagueId > 0) {
			$games = $db->querySelect(
				'M.spieltag,M.datum,M.home_verein,M.gast_verein,H.name AS home_name,G.name AS guest_name',
				'spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein',
				"M.saison_id=%d AND M.liga_id=%d AND M.spieltyp='Ligaspiel' AND (M.home_verein=%d OR M.gast_verein=%d) ORDER BY M.spieltag ASC,M.datum ASC",
				array($seasonId,$leagueId,$teamId,$teamId),
				5
			);
			while ($games && ($game = $games->fetch_array())) {
				$isHome = ((int) $game['home_verein'] === $teamId);
				$fixtures[] = array('round'=>(int) $game['spieltag'],'date'=>date('d.m.Y',(int) $game['datum']),'time'=>date('H:i',(int) $game['datum']),'venue'=>$isHome?'home':'away','opponent'=>(string) ($isHome?$game['guest_name']:$game['home_name']));
			}
			if ($games) $games->free();
		}
		$seasonName = trim((string) ($season['name'] ?? 'aktuelle Saison'));
		$content = 'Damit Sie nach der Umstellung auf das Manager-Postfach auf dem aktuellen Stand sind, wurden die bisher gespeicherten wichtigen Ereignisse dieser Saison einmalig zusammengeführt.';
		$content .= "\n<!-- " . $marker . " -->";
		return self::createManagerInboxMessage($db,$userId,$teamId,'Vereinsbüro','Saison-Update: Was bisher passiert ist',$content,array(
			'category'=>'system','priority'=>'important','action_required'=>false,
			'timeline_title'=>'Ereignisse seit Saisonbeginn','timeline'=>$timeline,
			'fixtures_title'=>'Ihr Ligaspielplan','fixtures'=>$fixtures,
			'facts'=>array(
				array('label'=>'Saison','value'=>$seasonName,'note'=>'Einmaliger Nachtrag'),
				array('label'=>'Ereignisse','value'=>(string) count($timeline),'note'=>$financeCount . ' wichtige Finanzbuchungen')
			),
			'context'=>array('title'=>'Saisonstatus','name'=>$seasonName,'subtitle'=>'Stand ' . date('d.m.Y H:i',$now),'icon'=>'↻'),
			'actions'=>array(array('label'=>'Vollständigen Spielplan öffnen','page'=>'alltimetable','primary'=>true))
		));
	}

	/**
	 * @param array<string,mixed> $row keys: absender_name, betreff, nachricht (optional)
	 * @return array{bucket:string,priority:string,icon:string,label_key:string}
	 */
	public static function classifyInboxMessageRow(array $row) {
		$sender = isset($row['sender_name']) ? $row['sender_name'] : (isset($row['absender_name']) ? $row['absender_name'] : '');
		$subject = isset($row['subject']) ? $row['subject'] : (isset($row['betreff']) ? $row['betreff'] : '');
		$body = isset($row['content']) ? $row['content'] : (isset($row['nachricht']) ? $row['nachricht'] : '');
		$structured = empty($row['sender_id']) ? self::_extractStructuredMessage($body) : [];
		$visibleBody = preg_replace('/<!--\s*CFM_(?:MESSAGE:[A-Za-z0-9+\/=]+|META[^>]*|GROUP:[^>]*|BACKFILL:[^>]*)\s*-->/u', '', (string) $body);
		$hay = mb_strtolower(trim($sender . ' ' . $subject . ' ' . mb_substr(strip_tags($visibleBody), 0, 700)), 'UTF-8');

		$bucket = 'misc';
		$priority = 'info';
		$icon = '📩';
		$labelKey = 'messages_hub_cat_misc';
		$actionRequired = false;
		$boardSender = mb_strtolower(trim((string) getConfig('board_sender_name')), 'UTF-8');
		if ($boardSender === '') $boardSender = 'vorstand';

		$explicit = isset($structured['category']) ? self::_normaliseInboxBucket($structured['category']) : '';
		if (empty($row['sender_id']) && preg_match('~Ausbau (?:im|auf deinem) Vereinsgelände ist abgeschlossen\s*:~iu',$visibleBody)) {
			$explicit = 'campus';
		}
		if ($explicit !== '') {
			$bucket = $explicit;
			$priority = self::_normaliseInboxPriority(isset($structured['priority']) ? $structured['priority'] : 'info');
			$actionRequired = !empty($structured['action_required']);
			$icon = self::_inboxBucketIcon($bucket);
			$labelKey = 'messages_hub_cat_' . $bucket;
		} elseif (!empty($row['sender_id']) && (int) $row['sender_id'] > 0) {
			$bucket = 'managers'; $priority = 'info'; $icon = '👥'; $labelKey = 'messages_hub_cat_managers';
		} elseif (self::_hayHas($hay, array('sportgericht', 'sports court', 'sport court', 'ermittlungs', 'verfahren', 'rote karte', 'gelbsperre'))) {
			$bucket = 'sportcourt';
			$priority = 'critical';
			$icon = '⚖️';
			$labelKey = 'messages_hub_cat_sportcourt';
		} elseif (self::_hayHas($hay, array($boardSender, 'vorstand', 'board:', 'board ', 'entlass', 'dismissal'))) {
			$bucket = 'board';
			$priority = 'important';
			$icon = '🧑‍💼';
			$labelKey = 'messages_hub_cat_board';
		} elseif (self::_hayHas($hay, array('fanbeauftragter', 'fan officer', 'fanshop', 'fanartikel', 'merch'))) {
			$bucket = 'fanshop';
			$priority = 'info';
			$icon = '👥';
			$labelKey = 'messages_hub_cat_fanshop';
		} elseif (self::_hayHas($hay, array('sponsor', 'sponsoring', 'ausrüster', 'ausruester', 'werbepartner'))) {
			$bucket = 'sponsors';
			$priority = 'important';
			$icon = '🤝';
			$labelKey = 'messages_hub_cat_sponsors';
		} elseif (self::_hayHas($hay, array('medizin', 'mannschaftsarzt', 'verletzung', 'ausfallzeit', 'wieder einsatzbereit', 'physio'))) {
			$bucket = 'medical'; $priority = 'important'; $icon = '🩺'; $labelKey = 'messages_hub_cat_medical';
		} elseif (self::_hayHas($hay, array('ballon d', 'auszeichnung', 'elf des', 'spieler des monats', 'torschützenkönig', 'golden boy'))) {
			$bucket = 'awards'; $priority = 'important'; $icon = '🏅'; $labelKey = 'messages_hub_cat_awards';
		} elseif (self::_hayHas($hay, array('dfb-pokal', 'fa cup', 'copa del rey', 'coppa italia', 'pokal', 'cup draw'))) {
			$bucket = 'cup'; $priority = 'important'; $icon = '🏆'; $labelKey = 'messages_hub_cat_cup';
		} elseif (self::_hayHas($hay, array('champions league', 'europa league', 'conference league', 'wettbewerb', 'auslosung', 'ligaphase'))) {
			$bucket = 'competitions'; $priority = 'important'; $icon = '🌍'; $labelKey = 'messages_hub_cat_competitions';
		} elseif (self::_hayHas($hay, array('fifa', 'uefa', 'verband', 'federation', 'regeländerung'))) {
			$bucket = 'federation'; $priority = 'important'; $icon = '🏛'; $labelKey = 'messages_hub_cat_federation';
		} elseif (self::_hayHas($hay, array('spielplan', 'spieltag', 'liga', 'league', 'termin verlegt', 'tv-geld'))) {
			$bucket = 'league';
			$priority = 'info';
			$icon = '🏆';
			$labelKey = 'messages_hub_cat_league';
		} elseif (self::_hayHas($hay, array('finanz', 'insolvenz', 'ffp', 'budget', 'verband', 'federation finance', 'lizenzierung'))) {
			$bucket = 'finance';
			$priority = 'important';
			$icon = '💶';
			$labelKey = 'messages_hub_cat_finance';
		} elseif (self::_hayHas($hay, array('leihe', 'leih', 'loan ', ' ausleihe', 'leihende'))) {
			$bucket = 'loans';
			$priority = 'important';
			$icon = '↩️';
			$labelKey = 'messages_hub_cat_loans';
		} elseif (self::_hayHas($hay, array('transfer', 'transfermarkt', 'gebot', 'angebot', 'ablös', 'ablöse', 'verkauf', 'verpflichtung'))) {
			$bucket = 'transfers';
			$priority = 'important';
			$icon = '💰';
			$labelKey = 'messages_hub_cat_transfers';
		} elseif (self::_hayHas($hay, array('scout', 'scouting', 'talent', 'mission'))) {
			$bucket = 'scouts';
			$priority = 'info';
			$icon = '🕵️';
			$labelKey = 'messages_hub_cat_scouts';
		} elseif (self::_hayHas($hay, array('jugend', 'youth', 'nachwuchs'))) {
			$bucket = 'youth';
			$priority = 'info';
			$icon = '🧒';
			$labelKey = 'messages_hub_cat_youth';
		} elseif (self::_hayHas($hay, array('spielerberater', 'einsatzzeit', 'vertragsgespräch', 'möchte wechseln', 'karriereende'))) {
			$bucket = 'players'; $priority = 'important'; $icon = '👤'; $labelKey = 'messages_hub_cat_players';
		} elseif (self::_hayHas($hay, array('ereignis', 'technischer defekt', 'unerwartete reparatur', 'zufallsereignis'))) {
			$bucket = 'events'; $priority = 'info'; $icon = '🎲'; $labelKey = 'messages_hub_cat_events';
		} elseif (self::_hayHas($hay, array('support', 'ticket', 'system', 'admin'))) {
			$bucket = 'system';
			$priority = 'info';
			$icon = '⚙️';
			$labelKey = 'messages_hub_cat_system';
		}

		if ($bucket === 'misc' && $priority === 'info') {
			$icon = '📨';
		}
		if ($bucket === 'misc' && self::_hayHas($hay, array('glückwunsch', 'congrat', 'titel', 'champion', 'gewonnen'))) {
			$priority = 'success';
			$icon = '🏆';
		}
		if (!$actionRequired && ($priority === 'critical' || self::_hayHas($hay, array('aktion erforderlich', 'entscheidung erforderlich', 'läuft ab', 'frist', 'ultimatum')))) {
			$actionRequired = true;
		}

		return array(
			'bucket' => $bucket,
			'priority' => $priority,
			'icon' => $icon,
			'label_key' => $labelKey,
			'action_required' => $actionRequired,
			'structured' => $structured,
		);
	}

	private static function _extractStructuredMessage($body) {
		if (!preg_match('/<!--\s*CFM_MESSAGE:([A-Za-z0-9+\/=]+)\s*-->/u', (string) $body, $match)) return array();
		$decoded = base64_decode($match[1], true);
		$data = $decoded !== false ? json_decode($decoded, true) : null;
		return is_array($data) ? $data : array();
	}

	private static function _normaliseInboxPriority($priority) {
		$p = strtolower(trim((string) $priority));
		return in_array($p, array('critical','important','info','success'), true) ? $p : 'info';
	}

	private static function _normaliseInboxBucket($bucket) {
		$b = strtolower(trim((string) $bucket));
		$aliases = array('verband'=>'federation','wettbewerbe'=>'competitions','pokal'=>'cup','medizin'=>'medical','spieler'=>'players','auszeichnungen'=>'awards','ereignisse'=>'events','manager'=>'managers','scouting'=>'scouts','system'=>'system');
		if (isset($aliases[$b])) $b = $aliases[$b];
		$allowed = array('federation','competitions','league','cup','sportcourt','transfers','loans','sponsors','finance','scouts','medical','board','players','awards','events','managers','fanshop','youth','interviews','system','rmdnews','misc','match','training','fans','stadium','campus','staff','contracts');
		return in_array($b, $allowed, true) ? $b : '';
	}

	private static function _inboxBucketIcon($bucket) {
		$icons = array('federation'=>'🏛','competitions'=>'🌍','league'=>'⚽','cup'=>'🏆','sportcourt'=>'⚖️','transfers'=>'🔄','sponsors'=>'🤝','finance'=>'💰','scouts'=>'🔎','medical'=>'🩺','board'=>'👔','players'=>'👤','awards'=>'🏅','events'=>'🎲','managers'=>'👥','fanshop'=>'🛍','youth'=>'🌱','interviews'=>'🎙️','system'=>'⚙️','rmdnews'=>'✦','misc'=>'📩');
		return isset($icons[$bucket]) ? $icons[$bucket] : '📩';
	}

	/**
	 * Marks every inbox letter as read for the current user.
	 */
	public static function markAllInboxRead(WebSoccer $websoccer, DbConnection $db) {
		self::ensureBriefeVereinIdColumn($db);
		$userId = (int) $websoccer->getUser()->id;
		if ($userId < 1) {
			return;
		}
		$params = array($userId);
		$where = "empfaenger_id = %d AND typ = 'eingang' AND gelesen = '0'" . self::_briefeClubWhereNoAlias($websoccer, $db, $params) . self::activeMailbox($db, '');
		$db->queryUpdate(array('gelesen' => '1'), 'briefe', $where, $params);
	}

	private static function _hayHas($haystack, array $needles) {
		foreach ($needles as $n) {
			$n = mb_strtolower(trim((string) $n), 'UTF-8');
			if ($n !== '' && mb_strpos($haystack, $n) !== false) {
				return true;
			}
		}
		return false;
	}

	private static function _inboxPreviewText($htmlOrText) {
		$htmlOrText = preg_replace('/<!--\s*CFM_(?:MESSAGE:[A-Za-z0-9+\/=]+|META[^>]*|GROUP:[^>]*|BACKFILL:[^>]*)\s*-->/u', '', (string) $htmlOrText);
		$t = trim(html_entity_decode(strip_tags((string) $htmlOrText), ENT_QUOTES, 'UTF-8'));
		$t = preg_replace('/\s+/u', ' ', $t);
		if (mb_strlen($t) > 160) {
			return mb_substr($t, 0, 157) . '…';
		}
		return $t;
	}

	private static function _senderInitial($sender) {
		$sender = trim((string) $sender);
		if ($sender === '') {
			return 'CF';
		}
		$parts = preg_split('/\s+/u', $sender);
		$initial = '';
		foreach ($parts as $part) {
			if ($part !== '') {
				$initial .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
			}
			if (mb_strlen($initial, 'UTF-8') >= 2) {
				break;
			}
		}
		return $initial !== '' ? $initial : 'CF';
	}

	/**
	 * @param int $userId
	 * @param string $filterKey
	 * @param bool $sortNewestFirst
	 * @return array{where:string,whereCount:string,params:array<int,int|string>}
	 */
	public static function seasonWindows(DbConnection $db): array {
		if (!$db->queryRows("SHOW TABLES LIKE 'season_cycle'")) return [];
		return $db->queryRows("SELECT id,name,start_date,COALESCE(NULLIF(completed_at,0),NULLIF(planned_end_date,0),2147483647) AS end_date
			FROM season_cycle WHERE start_date>0 ORDER BY start_date DESC,id DESC LIMIT 24");
	}

	private static function _inboxWhereForFilter(WebSoccer $websoccer, DbConnection $db, $userId, $filterKey, $sortNewestFirst, string $search = '', array $facets = []) {
		self::ensureBriefeVereinIdColumn($db);
		$userId = (int) $userId;
		$params = array($userId);
		$base = "L.empfaenger_id = %d AND L.typ = 'eingang'" . self::_inboxClubSqlAppend($websoccer, $db, $params);
		$suffix = '';
		$order = $sortNewestFirst ? 'DESC' : 'ASC';

			switch ($filterKey) {
			case 'all':
				$suffix = '';
				break;
			case 'unread':
				$suffix = " AND L.gelesen = '0' ";
				break;
			case 'read':
				$suffix = " AND L.gelesen = '1' ";
				break;
			case 'important':
				$suffix = self::_inboxSqlImportant();
				break;
			case 'action':
				$suffix = self::_inboxSqlActionRequired();
				if (MailboxOperations::ready($db)) $suffix .= ' AND L.absender_id IS NULL AND (' . MailboxActionStatus::predicate($db) . ')';
				break;
			case 'archive':
				$cutoff = getNowAsTimestamp() - 90 * 24 * 3600;
				$suffix = ' AND L.datum < %d ';
				$params[] = $cutoff;
				break;
			case 'sportcourt':
				$suffix = self::_inboxSqlCategorySportcourt();
				break;
			case 'board':
				$suffix = self::_inboxSqlCategoryBoard();
				break;
			case 'fanshop':
				$suffix = self::_inboxSqlCategoryFanshop();
				break;
			case 'finance':
				$suffix = self::_inboxSqlCategoryFinance();
				break;
			case 'transfers':
				$suffix = self::_inboxSqlCategoryTransfers();
				break;
			case 'loans':
				$suffix = self::_inboxSqlCategoryLoans();
				break;
			case 'scouts':
				$suffix = self::_inboxSqlCategoryScouts();
				break;
			case 'youth':
				$suffix = self::_inboxSqlCategoryYouth();
				break;
			case 'interviews':
				$suffix = self::_inboxSqlBucketOrWords('interviews', array('interview', 'presseanfrage', 'ftg-presse'));
				break;
			case 'league':
				$suffix = self::_inboxSqlCategoryLeague();
				break;
			case 'sponsors':
				$suffix = self::_inboxSqlCategorySponsors();
				break;
			case 'system':
				$suffix = self::_inboxSqlCategorySystem();
				break;
			case 'federation': $suffix = self::_inboxSqlBucketOrWords('federation', array('fifa','uefa','verband','federation','regeländerung')); break;
			case 'competitions': $suffix = self::_inboxSqlBucketOrWords('competitions', array('champions league','europa league','conference league','wettbewerb','auslosung','ligaphase')); break;
			case 'cup': $suffix = self::_inboxSqlBucketOrWords('cup', array('pokal','dfb-pokal','fa cup','copa del rey','coppa italia','cup draw')); break;
			case 'medical': $suffix = self::_inboxSqlBucketOrWords('medical', array('medizin','mannschaftsarzt','verletzung','ausfallzeit','physio')); break;
			case 'players': $suffix = self::_inboxSqlBucketOrWords('players', array('spielerberater','einsatzzeit','vertragsgespräch','möchte wechseln','karriereende')); break;
			case 'awards': $suffix = self::_inboxSqlBucketOrWords('awards', array('auszeichnung','ballon d','elf des','spieler des monats','torschützenkönig','golden boy')); break;
			case 'events': $suffix = self::_inboxSqlBucketOrWords('events', array('ereignis','technischer defekt','unerwartete reparatur','zufallsereignis')); break;
			case 'managers': $suffix = ' AND L.absender_id IS NOT NULL AND L.absender_id > 0 '; break;
			case 'campus':
				$suffix = self::_inboxSqlBucketOrWords('campus', ['Ausbau im Vereinsgelände ist abgeschlossen','Ausbau auf deinem Vereinsgelände ist abgeschlossen']);
				break;
			case 'match': case 'training': case 'fans': case 'stadium': case 'staff': case 'contracts':
			case 'rmdnews':
				$suffix = self::_inboxSqlCategoryMarker($filterKey);
				break;
			case 'misc':
				$suffix = self::_inboxSqlCategoryMisc();
				break;
			default:
				$suffix = '';
		}
		$categoryFilters = array('federation','competitions','league','cup','sportcourt','transfers','sponsors','finance','scouts','medical','board','players','awards','events','managers','fanshop','youth','interviews','system');
		if (in_array($filterKey, $categoryFilters, true)) {
			$inner = trim($suffix);
			if (stripos($inner, 'AND') === 0) $inner = trim(substr($inner, 3));
			$marker = "CONVERT(L.nachricht USING utf8mb4) LIKE '%CFM_META CATEGORY:" . preg_replace('/[^a-z]/', '', strtolower($filterKey)) . " %'";
			$suffix = $inner !== '' ? ' AND (' . $marker . ' OR (' . $inner . ')) ' : ' AND ' . $marker . ' ';
		}

		if (self::foldersReady($db)) {
			if (in_array($filterKey, ['archive','trash'], true)) {
				$params = [];
				$base = self::ownedMail($websoccer, $db, $params);
				$suffix = $filterKey === 'archive' ? " AND L.mail_folder = 'archive'" : " AND L.mail_folder = 'trash'";
			} else {
				$base .= self::activeMailbox($db);
				if ($filterKey === 'starred') $suffix = ' AND L.mail_starred = 1';
			}
		}
		$search = mb_substr(trim($search), 0, 100);
		if ($search !== '') {
			$suffix .= " AND LOCATE('%s', CONCAT_WS(' ',L.absender_name,L.betreff,SUBSTRING_INDEX(L.nachricht,'<!-- CFM_',1),"
				. "(SELECT U.nick FROM user U WHERE U.id=L.absender_id))) > 0";
			$params[] = $search;
		}
		$state = $facets['state'] ?? '';
		if ($state === 'unread' || $state === 'read') $suffix .= " AND L.gelesen='" . ($state==='read'?'1':'0') . "'";
		if ($state === 'important') $suffix .= self::_inboxSqlImportant();
		if ($state === 'action') {
			$suffix .= self::_inboxSqlActionRequired();
			if (MailboxOperations::ready($db)) $suffix .= ' AND L.absender_id IS NULL AND (' . MailboxActionStatus::predicate($db) . ')';
		}
		foreach (['after'=>'>=','before'=>'<='] as $key=>$operator) {
			$date = (string)($facets[$key] ?? '');
			if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$date,$parts) || !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])) continue;
			$suffix .= " AND L.datum $operator " . strtotime($date . ($key==='after'?' 00:00:00':' 23:59:59'));
		}
		if (!empty($facets['season'])) {
			$seasons = array_column(self::seasonWindows($db),null,'id');
			$season = $seasons[(int)$facets['season']] ?? null;
			if ($season) $suffix .= " AND L.datum BETWEEN " . (int)$season['start_date'] . " AND " . (int)$season['end_date'];
		}
		$whereCount = $base . $suffix;
		$pin = empty($facets['chronological']) && self::foldersReady($db) ? 'L.mail_pinned DESC, ' : '';
		$priority = trim(self::_inboxSqlImportant());
		$prefix = match ($facets['sort'] ?? '') {
			'important' => 'CASE WHEN (' . substr($priority,4) . ') THEN 0 ELSE 1 END, ',
			'deadline' => MailboxOperations::ready($db) ? MailboxActionStatus::deadline($db) . ', ' : '',
			default => '',
		};
		$whereList = $whereCount . ' ORDER BY ' . $pin . $prefix . 'L.datum ' . $order . ', L.id ' . $order;
		return array('where' => $whereList, 'whereCount' => $whereCount, 'params' => $params);
	}

	private static function _inboxHayExpr() {
		return "LOWER(CONVERT(CONCAT(IFNULL(L.absender_name,''),' ',IFNULL(L.betreff,''),' ',LEFT(IFNULL(L.nachricht,''),400)) USING utf8mb4))";
	}

	private static function _inboxSqlWords(array $words) {
		$h = self::_inboxHayExpr();
		$parts = array();
		foreach ($words as $word) $parts[] = $h . " LIKE '%" . addcslashes(mb_strtolower((string) $word, 'UTF-8'), "%_\\'") . "%'";
		return count($parts) ? ' AND (' . implode(' OR ', $parts) . ') ' : '';
	}

	private static function _inboxSqlCategoryMarker($bucket) {
		$b = preg_replace('/[^a-z]/', '', strtolower((string) $bucket));
		return " AND CONVERT(L.nachricht USING utf8mb4) LIKE '%CFM_META CATEGORY:" . $b . " %' ";
	}

	private static function _inboxSqlBucketOrWords($bucket, array $words) {
		$wordSql = trim(self::_inboxSqlWords($words));
		if (stripos($wordSql, 'AND') === 0) $wordSql = trim(substr($wordSql, 3));
		$b = preg_replace('/[^a-z]/', '', strtolower((string) $bucket));
		return " AND (CONVERT(L.nachricht USING utf8mb4) LIKE '%CFM_META CATEGORY:" . $b . " %' OR (" . $wordSql . ")) ";
	}

	private static function _inboxSqlActionRequired() {
		$words = trim(self::_inboxSqlWords(array('aktion erforderlich','entscheidung erforderlich','läuft ab','frist','ultimatum','sportgericht')));
		if (stripos($words, 'AND') === 0) $words = trim(substr($words, 3));
		return " AND (CONVERT(L.nachricht USING utf8mb4) LIKE '%CFM_META%ACTION:1%' OR (" . $words . ")) ";
	}

	private static function _inboxSqlCategorySportcourt() {
		$h = self::_inboxHayExpr();
		return " AND (" . $h . " LIKE '%sportgericht%' OR " . $h . " LIKE '%sports court%' OR " . $h . " LIKE '%sport court%' OR " . $h . " LIKE '%ermittlungs%' OR " . $h . " LIKE '%verfahren%' ) ";
	}

	private static function _inboxSqlCategoryBoard() {
		$senderRaw = (string) getConfig('board_sender_name');
		$senderEsc = addcslashes(mb_strtolower($senderRaw, 'UTF-8'), '%_\\');
		$h = self::_inboxHayExpr();
		return " AND (" . $h . " LIKE '%vorstand%' OR " . $h . " LIKE '%" . $senderEsc . "%' OR " . $h . " LIKE '%board:%' OR " . $h . " LIKE '%entlass%' ) ";
	}

	private static function _inboxSqlCategoryFanshop() {
		$h = self::_inboxHayExpr();
		return " AND (" . $h . " LIKE '%fanbeauftragter%' OR " . $h . " LIKE '%fan officer%' OR " . $h . " LIKE '%fanshop%' OR " . $h . " LIKE '%fanartikel%' OR " . $h . " LIKE '%merch%' ) ";
	}

	private static function _inboxSqlCategoryFinance() {
		$h = self::_inboxHayExpr();
		return " AND (" . $h . " LIKE '%finanz%' OR " . $h . " LIKE '%insolvenz%' OR " . $h . " LIKE '%ffp%' OR " . $h . " LIKE '%budget%' OR " . $h . " LIKE '%verband%' ) ";
	}

	private static function _inboxSqlCategoryLeague() {
		$h = self::_inboxHayExpr();
		return " AND (" . $h . " LIKE '%spielplan%' OR " . $h . " LIKE '%spieltag%' OR " . $h . " LIKE '%liga%' OR " . $h . " LIKE '%league%' OR " . $h . " LIKE '%wettbewerb%' OR " . $h . " LIKE '%termin verlegt%' ) ";
	}

	private static function _inboxSqlCategorySponsors() {
		$h = self::_inboxHayExpr();
		return " AND (" . $h . " LIKE '%sponsor%' OR " . $h . " LIKE '%sponsoring%' OR " . $h . " LIKE '%ausrüster%' OR " . $h . " LIKE '%ausruester%' OR " . $h . " LIKE '%werbepartner%' ) ";
	}

	private static function _inboxSqlImportant() {
		$critical = array(
			self::_inboxSqlCategorySportcourt(),
			self::_inboxSqlCategoryBoard(),
			self::_inboxSqlCategoryFinance(),
			self::_inboxSqlCategoryTransfers(),
			self::_inboxSqlCategoryLoans(),
			self::_inboxSqlCategorySponsors(),
		);
		$or = array();
		foreach ($critical as $part) {
			$inner = trim($part);
			if (stripos($inner, 'AND') === 0) {
				$inner = trim(substr($inner, 3));
			}
			if ($inner !== '') {
				$or[] = '(' . $inner . ')';
			}
		}
		$or[] = "CONVERT(L.nachricht USING utf8mb4) LIKE '%CFM_META%PRIORITY:important%'";
		$or[] = "CONVERT(L.nachricht USING utf8mb4) LIKE '%CFM_META%PRIORITY:critical%'";
		return count($or) ? ' AND (' . implode(' OR ', $or) . ') ' : '';
	}

	private static function _inboxSqlCategoryTransfers() {
		$h = self::_inboxHayExpr();
		return " AND (" . $h . " LIKE '%transfer%' OR " . $h . " LIKE '%transfermarkt%' OR " . $h . " LIKE '%gebot%' OR " . $h . " LIKE '%angebot%' OR " . $h . " LIKE '%ablös%' OR " . $h . " LIKE '%ablöse%' OR " . $h . " LIKE '%verkauf%' OR " . $h . " LIKE '%verpflichtung%' ) ";
	}

	private static function _inboxSqlCategoryLoans() {
		$h = self::_inboxHayExpr();
		return " AND (" . $h . " LIKE '%leihe%' OR " . $h . " LIKE '%leih%' OR " . $h . " LIKE '%loan%' OR " . $h . " LIKE '%ausleihe%' ) ";
	}

	private static function _inboxSqlCategoryScouts() {
		$h = self::_inboxHayExpr();
		return " AND (" . $h . " LIKE '%scout%' OR " . $h . " LIKE '%scouting%' OR " . $h . " LIKE '%mission%' ) ";
	}

	private static function _inboxSqlCategoryYouth() {
		$h = self::_inboxHayExpr();
		return " AND (" . $h . " LIKE '%jugend%' OR " . $h . " LIKE '%youth%' OR " . $h . " LIKE '%nachwuchs%' ) ";
	}

	private static function _inboxSqlCategorySystem() {
		$h = self::_inboxHayExpr();
		return " AND (" . $h . " LIKE '%support%' OR " . $h . " LIKE '%ticket%' OR " . $h . " LIKE '%system%' OR " . $h . " LIKE '%admin%' ) ";
	}

	private static function _inboxSqlCategoryMisc() {
		$parts = array(
			self::_inboxSqlCategorySportcourt(),
			self::_inboxSqlCategoryBoard(),
			self::_inboxSqlCategoryFanshop(),
			self::_inboxSqlCategoryFinance(),
			self::_inboxSqlCategoryTransfers(),
			self::_inboxSqlCategoryLoans(),
			self::_inboxSqlCategoryScouts(),
			self::_inboxSqlCategoryYouth(),
			self::_inboxSqlCategoryLeague(),
			self::_inboxSqlCategorySponsors(),
			self::_inboxSqlCategorySystem(),
		);
		$neg = '';
		foreach ($parts as $p) {
			$inner = trim($p);
			if (stripos($inner, 'AND') === 0) {
				$inner = trim(substr($inner, 3));
			}
			if ($inner !== '') {
				$neg .= ' AND NOT (' . $inner . ')';
			}
		}
		return $neg;
	}

	public static function getOutboxMessages(WebSoccer $websoccer, DbConnection $db, $startIndex, $entries_per_page) {

		$whereCondition = "L.absender_id = %d AND L.typ = 'ausgang'" . self::activeMailbox($db) . ' ORDER BY L.datum DESC, L.id DESC';
		$parameters = $websoccer->getUser()->id;

		return self::getMessagesByCondition($websoccer, $db, $startIndex, $entries_per_page, $whereCondition, $parameters);
	}

	public static function getMessageById(WebSoccer $websoccer, DbConnection $db, $id) {
		self::ensureBriefeVereinIdColumn($db);
		$parameters = [];
		$whereCondition = self::ownedMail($websoccer, $db, $parameters) . ' AND L.id = %d';
		$parameters[] = (int) $id;

		$messages = self::getMessagesByCondition($websoccer, $db, 0, 1, $whereCondition, $parameters);
		if (!count($messages)) {
			return null;
		}
		$m = $messages[0];
		if (isset($m['brief_typ']) && (string) $m['brief_typ'] === 'eingang' && self::briefeVereinColumnActive($db)) {
			$cid = (int) $websoccer->getUser()->getClubId($websoccer, $db);
			$vid = isset($m['verein_id']) ? (int) $m['verein_id'] : 0;
			if ($cid > 0 && $vid > 0 && $vid !== $cid) {
				return null;
			}
		}
		return $m;
	}

	/**
	 * Deletes only messages that belong to the signed-in user. The ownership
	 * condition is part of every write so a manipulated request can never remove
	 * another manager's mail. One-off season catch-up messages leave an invisible
	 * tombstone behind; otherwise opening the inbox would generate them again.
	 *
	 * @return int number of deleted messages
	 */
	public static function deleteMessagesForUser(WebSoccer $websoccer, DbConnection $db, array $ids) {
		return self::updateMailbox($websoccer, $db, $ids, 'trash');
	}

	public static function getConversation(WebSoccer $ws, DbConnection $db, array $message): array {
		$thread = (string) ($message['mail_thread'] ?? '');
		if (!preg_match('/^[a-f0-9]{32}$/D', $thread) || empty($message['sender_id'])) return [];
		$args = [];
		$where = self::ownedMail($ws,$db,$args) . " AND L.mail_thread='%s' AND L.mail_folder<>'trash' ORDER BY L.datum DESC,L.id DESC";
		$args[] = $thread;
		$rows = self::getMessagesByCondition($ws,$db,0,50,$where,$args);
		foreach ($rows as &$row) self::enrichInboxMessageForUi($row);
		unset($row);
		return array_reverse($rows);
	}

	public static function getLastMessageOfUserId(WebSoccer $websoccer, DbConnection $db, $userId) {
		$whereCondition = "L.absender_id = %d ORDER BY L.datum DESC";
		$userId = $websoccer->getUser()->id;

		$messages = self::getMessagesByCondition($websoccer, $db, 0, 1, $whereCondition, $userId);
		if (count($messages)) {
			return $messages[0];
		}

		return null;
	}

	private static function getMessagesByCondition(WebSoccer $websoccer, DbConnection $db, $startIndex, $entries_per_page, $whereCondition, $parameters) {

		self::ensureBriefeVereinIdColumn($db);

		$columns["L.id"] = "message_id";
		$columns["L.betreff"] = "subject";
		$columns["L.nachricht"] = "content";
		$columns["L.datum"] = "date";
		$columns["L.gelesen"] = "seen";
		$columns["L.typ"] = "brief_typ";
		if (MailboxOperations::ready($db)) $columns['(' . MailboxActionStatus::predicate($db) . ')'] = 'open_reference';
		if (self::foldersReady($db)) {
			foreach (['mail_folder','mail_starred','mail_pinned','mail_thread'] as $column) $columns['L.'.$column] = $column;
		}
		if (self::briefeVereinColumnActive($db)) {
			$columns["L.verein_id"] = "verein_id";
		}

		$columns["R.id"] = "recipient_id";
		$columns["R.nick"] = "recipient_name";

		$columns["S.id"] = "sender_id";
		$columns["S.nick"] = "sender_nick";
		$columns['(SELECT bild FROM verein V WHERE V.user_id = S.id AND V.nationalteam = 0 AND V.status = 1 ORDER BY V.id LIMIT 1)'] = 'sender_crest';
		// System messages may have absender_id = NULL but store a display name in briefe.absender_name.
		$columns["COALESCE(NULLIF(L.absender_name,''), S.nick)"] = "sender_name";

		$fromTable = "briefe AS L";
		$fromTable .= " INNER JOIN user AS R ON R.id = L.empfaenger_id";
		$fromTable .= " LEFT JOIN user AS S ON S.id = L.absender_id";

		$limit = $startIndex .",". $entries_per_page;
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);

		$messages = array();
		while ($message = $result->fetch_array()) {
			$message['content'] = self::resolveEmbeddedStatementSubjects((string) ($message['content'] ?? ''));
			$messages[] = $message;
		}
		$result->free();

		return $messages;
	}

	/** Repairs legacy inbox texts which already contain an untranslated finance key. */
	private static function resolveEmbeddedStatementSubjects($content) {
		if (!class_exists('BankAccountDataService')) {
			return (string) $content;
		}
		return preg_replace_callback('/\b([a-z][a-z0-9_]*_subject)\b/i', function ($match) {
			return BankAccountDataService::resolveStatementSubject((string) $match[1]);
		}, (string) $content);
	}

	public static function countInboxMessages(WebSoccer $websoccer, DbConnection $db) {
		self::ensureBriefeVereinIdColumn($db);
		$userId = (int) $websoccer->getUser()->id;

		$columns = "COUNT(*) AS hits";

		$fromTable = "briefe AS L";

		$params = array($userId);
		$whereCondition = "L.empfaenger_id = %d AND L.typ = 'eingang'" . self::_inboxClubSqlAppend($websoccer, $db, $params);

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $params);
		$letters = $result->fetch_array();
		$result->free();

		if (isset($letters["hits"])) {
			return $letters["hits"];
		}

		return 0;
	}

	public static function countUnseenInboxMessages(WebSoccer $websoccer, DbConnection $db) {
		self::ensureBriefeVereinIdColumn($db);
		$userId = (int) $websoccer->getUser()->id;

		$columns = "COUNT(*) AS hits";

		$fromTable = "briefe AS L";

		$params = array($userId);
		$whereCondition = "L.empfaenger_id = %d AND L.typ = 'eingang' AND L.gelesen = '0'" . self::_inboxClubSqlAppend($websoccer, $db, $params) . self::activeMailbox($db);

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $params);
		$letters = $result->fetch_array();
		$result->free();

		if (isset($letters["hits"])) {
			return $letters["hits"];
		}

		return 0;
	}

	public static function countOutboxMessages(WebSoccer $websoccer, DbConnection $db) {
		$userId = $websoccer->getUser()->id;

		$columns = "COUNT(*) AS hits";

		$fromTable = "briefe AS L";

		$whereCondition = "L.absender_id = %d AND typ = 'ausgang'" . self::activeMailbox($db);

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $userId);
		$letters = $result->fetch_array();
		$result->free();

		if (isset($letters["hits"])) {
			return $letters["hits"];
		}

		return 0;
	}


}
?>
