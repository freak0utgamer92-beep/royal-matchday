<?php
/**
 * Phase 3: Transfergerüchte aus KI-Aktivität (Social Feed).
 */
class AiTransferRumorService {

	/**
	 * @return int Anzahl veröffentlichter Gerüchte
	 */
	public static function processTick(WebSoccer $websoccer, DbConnection $db) {
		if (!AiTransferConfigService::isEnabled() || !AiTransferConfigService::rumorsEnabled()) {
			return 0;
		}
		if (!class_exists('SocialFeedDataService')) {
			return 0;
		}
		SocialFeedDataService::ensureSchema($db);
		$limit = AiTransferConfigService::rumorsPerRun();
		$since = getNowAsTimestamp() - 86400 * 2;
		$q = @$db->connection->query(
			'SELECT A.*, V.name AS buyer_name FROM `ai_transfer_activity` AS A'
			. ' LEFT JOIN verein AS V ON V.id = A.club_id'
			. " WHERE A.created_at >= " . (int) $since
			. " AND A.action IN ('direct_offer','direct_loan_offer','transfer_list_bid','transfer_list_loan','list_for_sale','chain_started','chain_sale_completed')"
			. ' AND A.player_id > 0 ORDER BY A.id DESC LIMIT ' . (int) ($limit * 3)
		);
		if (!$q) {
			return 0;
		}
		$n = 0;
		while ($row = $q->fetch_array()) {
			if ($n >= $limit) {
				break;
			}
			if (self::_publishFromActivity($websoccer, $db, $row)) {
				$n++;
			}
		}
		$q->free();
		return $n;
	}

	/**
	 * Einzelnes Gerücht nach KI-Aktion (optional direkt).
	 */
	public static function maybePublishForAction(WebSoccer $websoccer, DbConnection $db, $clubId, $playerId, $action, $amount = 0) {
		if (!AiTransferConfigService::rumorsEnabled() || (int) $playerId < 1) {
			return;
		}
		self::_publishFromActivity($websoccer, $db, array(
			'club_id' => (int) $clubId,
			'player_id' => (int) $playerId,
			'action' => (string) $action,
			'amount' => (int) $amount,
			'buyer_name' => '',
		));
	}

	/**
	 * @param array<string,mixed> $activity
	 */
	private static function _publishFromActivity(WebSoccer $websoccer, DbConnection $db, array $activity) {
		$playerId = (int) ($activity['player_id'] ?? 0);
		$buyerClubId = (int) ($activity['club_id'] ?? 0);
		if ($playerId < 1 || $buyerClubId < 1) {
			return false;
		}
		if (class_exists('LeagueVisibilityService')
			&& (LeagueVisibilityService::isHiddenClub($db, $buyerClubId)
				|| LeagueVisibilityService::isHiddenPlayer($db, $playerId))) {
			return false;
		}
		$phase = (string) ($activity['action'] ?? 'interest');
		$cooldown = in_array($phase, array('list_for_sale', 'chain_started'), true)
			? 7 * 86400 : 4 * 86400;
		$chk = $db->querySelect('id', 'ai_transfer_activity',
			"action = 'rumor_posted' AND player_id = %d AND club_id = %d"
			. " AND detail LIKE '%phase=" . self::_escapeLikeToken($phase) . ";%' AND created_at > %d",
			array($playerId, $buyerClubId, getNowAsTimestamp() - $cooldown), 1);
		$dup = $chk ? $chk->fetch_array() : null;
		if ($chk) {
			$chk->free();
		}
		if ($dup) {
			return false;
		}
		// Multiple AI actions around the same player must not flood the feed with
		// separate rumor variants for different clubs or phases.
		$recentPlayer = $db->querySelect('id', 'ai_transfer_activity',
			"action = 'rumor_posted' AND player_id = %d AND created_at > %d",
			array($playerId, getNowAsTimestamp() - (2 * 86400)), 1);
		$recentPlayerRow = $recentPlayer ? $recentPlayer->fetch_array() : null;
		if ($recentPlayer) {
			$recentPlayer->free();
		}
		if ($recentPlayerRow) {
			return false;
		}
		$p = $db->querySelect('P.id, P.vorname, P.nachname, P.kunstname, P.verein_id, V.name AS verein_name',
			'spieler AS P INNER JOIN verein AS V ON V.id = P.verein_id LEFT JOIN liga AS L ON L.id = V.liga_id',
			"P.id = %d AND COALESCE(L.visibility_mode,'active') = 'active'", $playerId, 1);
		$player = $p ? $p->fetch_array() : null;
		if ($p) {
			$p->free();
		}
		if (!$player) {
			return false;
		}
		$buyer = $db->querySelect('name', 'verein', 'id = %d', $buyerClubId, 1);
		$buyerRow = $buyer ? $buyer->fetch_array() : null;
		if ($buyer) {
			$buyer->free();
		}
		$buyerName = (string) ($buyerRow['name'] ?? $activity['buyer_name'] ?? 'ein Verein');
		$sellerClubId = (int) ($player['verein_id'] ?? 0);
		$namedPct = AiTransferConfigService::rumorNamedPct();
		$useName = (mt_rand(1, 100) <= $namedPct);
		$playerName = trim((string) ($player['kunstname'] ?: ($player['vorname'] . ' ' . $player['nachname'])));
		$action = (string) ($activity['action'] ?? '');
		if (strpos($action, 'loan') !== false) {
			$templates = array(
				'🔄 Gerücht: {club} soll Interesse an einer Leihe haben' . ($useName ? ' — {spieler}' : '') . '.',
				'📋 {club} prüft offenbar eine Leihlösung' . ($useName ? ' für {spieler}' : ' auf der Position') . '.',
			);
		} elseif ($action === 'list_for_sale') {
			$templates = array(
				'💰 Ein Klub soll einen Spieler zum Verkauf anbieten' . ($useName ? ' ({spieler})' : '') . '.',
				'👀 Aufmerksamkeit auf dem Transfermarkt — {verein} könnte verkaufen.',
			);
			$buyerName = (string) ($player['verein_name'] ?? '');
			$buyerClubId = $sellerClubId;
		} elseif ($action === 'chain_replacement' || $action === 'chain_started') {
			$templates = array(
				'🔁 Nach dem Abgang von ' . ($useName ? '{spieler}' : 'einem Schlüsselspieler') . ' soll {club} aktiv einen Nachfolger suchen.',
				'📰 Transferkette: {club} braucht Verstärkung auf der Position von ' . ($useName ? '{spieler}' : 'einem Abgang') . '.',
				'⚡ Intern soll {club} schnell einen Ersatz für ' . ($useName ? '{spieler}' : 'die freie Position') . ' finden.',
			);
		} elseif ($action === 'chain_sale_completed') {
			$templates = array(
				'✅ Transfer fix: ' . ($useName ? '{spieler}' : 'Ein Spieler') . ' verlässt {verein} — {club} soll bereits Nachfolger suchen.',
				'📰 Nach dem Listen-Verkauf bei {verein}: Interesse an Ersatz für ' . ($useName ? '{spieler}' : 'die Position') . ' wächst.',
			);
		} else {
			$templates = array(
				'🔄 {club} soll Interesse an ' . ($useName ? '{spieler}' : 'einem Spieler') . ' haben.',
				'📰 Transfergerücht: {club} beobachtet ' . ($useName ? '{spieler}' : 'einen Kandidaten') . ' — {verein} als aktueller Klub.',
				'⚡ Mehrere Quellen: {club} prüft Optionen rund um ' . ($useName ? '{spieler}' : 'eine Verstärkung') . '.',
			);
		}
		$text = $templates[array_rand($templates)];
		$text = strtr($text, array(
			'{spieler}' => $playerName,
			'{club}' => $buyerName,
			'{verein}' => (string) ($player['verein_name'] ?? ''),
		));
		$journalist = self::_pickJournalist($db);
		if (!$journalist) {
			return false;
		}
		$rumorType = (strpos($action, 'loan') !== false) ? 'loan' : 'transfer';
		$postId = SocialFeedDataService::createRumorPost(
			$db,
			$sellerClubId > 0 ? $sellerClubId : $buyerClubId,
			(int) $journalist['id'],
			$rumorType,
			$useName ? $playerId : 0,
			$buyerClubId,
			$text,
			mt_rand(45, 75),
			getNowAsTimestamp(),
			'normal'
		);
		if ($postId > 0) {
			$articleId = 0;
			if (class_exists('MediaEventService') && in_array($action, array('direct_offer', 'direct_loan_offer', 'transfer_list_bid', 'transfer_list_loan'), true)) {
				$articleId = MediaEventService::publishTransferAction($db, array(
					'player_id' => $playerId,
					'target_club_id' => $buyerClubId,
					'action' => $action,
					'amount' => (int) ($activity['amount'] ?? 0),
					'is_loan' => strpos($action, 'loan') !== false,
					'offer_id' => (int) ($activity['source_id'] ?? $activity['id'] ?? 0),
					'occurred_at' => getNowAsTimestamp()
				));
			}
			if ($articleId > 0) {
				@$db->connection->query("UPDATE `social_feed_post` SET `link_url`='?page=media-center&article=" . (int) $articleId . "',`link_label`='Vollständigen Bericht lesen' WHERE id=" . (int) $postId);
			}
			$db->queryInsert(array(
				'club_id' => (string) $buyerClubId,
				'player_id' => (string) $playerId,
				'action' => 'rumor_posted',
				'detail' => 'phase=' . substr($phase, 0, 32) . ';post=' . $postId,
				'amount' => '0',
				'created_at' => (string) getNowAsTimestamp(),
			), 'ai_transfer_activity');
		}
		return $postId > 0;
	}

	private static function _escapeLikeToken($value) {
		return preg_replace('/[^a-z0-9_-]/i', '', (string) $value);
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function _pickJournalist(DbConnection $db) {
		if (!class_exists('SocialFeedDataService')) {
			return null;
		}
		$r = @$db->connection->query('SELECT id, credibility FROM `social_feed_journalist` WHERE enabled = 1 ORDER BY RAND() LIMIT 1');
		if (!$r) {
			return null;
		}
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : null;
	}
}
