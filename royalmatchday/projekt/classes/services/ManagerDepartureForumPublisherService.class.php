<?php

/**
 * Publishes public manager departures to the dedicated board in the FTG forum.
 * Publishing is deliberately best-effort: a forum outage never prevents a
 * resignation or dismissal from being completed in WebSoccer.
 */
final class ManagerDepartureForumPublisherService {
	const BOARD_ID = 58;

	public static function publishResignation(DbConnection $db, $userId, $clubId, $reason = '') {
		return self::publish($db, $userId, $clubId, 'resignation', $reason);
	}

	public static function publishDismissal(DbConnection $db, $userId, $clubId, $reason = 'board_decision') {
		return self::publish($db, $userId, $clubId, 'dismissal', $reason);
	}

	/** Publishes a clearly marked preview without changing a manager assignment. */
	public static function publishTest(DbConnection $db, $dismissal) {
		if (!class_exists('WoltLabForumBridgeService') || !WoltLabForumBridgeService::isConfigured()) return false;
		$row = self::loadAnyManagedClub($db);
		if (!$row) return false;
		$kind = $dismissal ? 'Entlassung' : 'Rücktritt';
		try {
			$result = WoltLabForumBridgeService::publishSquadThread(array(
				'boardId' => self::BOARD_ID,
				'title' => '[TEST] [' . $kind . '] ' . $row['manager_name'] . ($dismissal ? ' von ' . $row['club_name'] . ' entlassen' : ' tritt von ' . $row['club_name'] . ' zurück'),
				'message' => self::buildCard($row, (bool) $dismissal, $dismissal ? 'inactivity' : 'new_challenge')
			));
			if (empty($result['ok'])) error_log('Manager departure forum post failed: ' . (string) ($result['error'] ?? 'unknown bridge error'));
			return !empty($result['ok']);
		} catch (Throwable $e) {
			error_log('Manager departure forum post failed: ' . $e->getMessage());
			return false;
		}
	}

	private static function publish(DbConnection $db, $userId, $clubId, $kind, $reason) {
		if (!class_exists('WoltLabForumBridgeService') || !WoltLabForumBridgeService::isConfigured()) return false;
		$userId = (int) $userId;
		$clubId = (int) $clubId;
		if ($userId < 1 || $clubId < 1) return false;
		$context = self::loadContext($db, $userId, $clubId);
		if (!$context) return false;
		$isDismissal = $kind === 'dismissal';
		$title = ($isDismissal ? '[Entlassung] ' : '[Rücktritt] ') . $context['manager_name']
			. ($isDismissal ? ' von ' . $context['club_name'] . ' entlassen' : ' tritt von ' . $context['club_name'] . ' zurück');
		try {
			$result = WoltLabForumBridgeService::publishSquadThread(array(
				'boardId' => self::BOARD_ID,
				'title' => $title,
				'message' => self::buildCard($context, $isDismissal, $reason),
			));
			if (empty($result['ok'])) error_log('Manager departure forum post failed: ' . (string) ($result['error'] ?? 'unknown bridge error'));
			return !empty($result['ok']);
		} catch (Throwable $e) {
			error_log('Manager departure forum post failed: ' . $e->getMessage());
			return false;
		}
	}

	private static function loadContext(DbConnection $db, $userId, $clubId) {
		$sql = 'SELECT V.id,V.liga_id,V.sa_spiele,V.name AS club_name,V.bild AS club_logo,V.nationalteam,L.name AS league_name,L.land AS country,'
			. 'S.name AS stadium_name,U.nick AS manager_name,U.lastonline '
			. 'FROM verein V LEFT JOIN liga L ON L.id=V.liga_id LEFT JOIN stadion S ON S.id=V.stadion_id '
			. 'LEFT JOIN user U ON U.id=' . (int) $userId . ' WHERE V.id=' . (int) $clubId . ' LIMIT 1';
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		if (!$row) return null;
		return self::hydrateContext($db, $row);
	}

	private static function loadAnyManagedClub(DbConnection $db) {
		$sql = 'SELECT V.id,V.liga_id,V.sa_spiele,V.name AS club_name,V.bild AS club_logo,V.nationalteam,L.name AS league_name,L.land AS country,'
			. 'S.name AS stadium_name,U.nick AS manager_name,U.lastonline '
			. 'FROM verein V INNER JOIN user U ON U.id=COALESCE(NULLIF(V.user_id_actual,0),V.user_id) '
			. 'LEFT JOIN liga L ON L.id=V.liga_id LEFT JOIN stadion S ON S.id=V.stadion_id '
			. "WHERE V.status='1' AND COALESCE(NULLIF(V.user_id_actual,0),V.user_id)>0 ORDER BY V.id LIMIT 1";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		if (!$row) return null;
		return self::hydrateContext($db, $row);
	}

	private static function hydrateContext(DbConnection $db, array $row) {
		$row['manager_name'] = trim((string) ($row['manager_name'] ?? '')) ?: 'Manager';
		$row['table_rank'] = self::getTableRank($db, $row);
		return $row;
	}

	/** Mirrors the league table's ranking order without requiring a WebSoccer request context. */
	private static function getTableRank(DbConnection $db, array $row) {
		$clubId = (int) ($row['id'] ?? 0);
		if ($clubId < 1 || (int) ($row['nationalteam'] ?? 0) === 1 || (int) ($row['liga_id'] ?? 0) < 1 || (int) ($row['sa_spiele'] ?? 0) < 1) return 0;
		$subQuery = '(SELECT COUNT(*) FROM verein AS T2 WHERE T2.liga_id = T1.liga_id'
			. ' AND (T2.sa_punkte > T1.sa_punkte'
			. ' OR T2.sa_punkte = T1.sa_punkte AND (T2.sa_tore - T2.sa_gegentore) > (T1.sa_tore - T1.sa_gegentore)'
			. ' OR T2.sa_punkte = T1.sa_punkte AND (T2.sa_tore - T2.sa_gegentore) = (T1.sa_tore - T1.sa_gegentore) AND T2.sa_siege > T1.sa_siege'
			. ' OR T2.sa_punkte = T1.sa_punkte AND (T2.sa_tore - T2.sa_gegentore) = (T1.sa_tore - T1.sa_gegentore) AND T2.sa_siege = T1.sa_siege AND T2.sa_tore > T1.sa_tore))';
		$result = @$db->connection->query('SELECT ' . $subQuery . ' + 1 AS RNK FROM verein AS T1 WHERE T1.id = ' . $clubId . ' LIMIT 1');
		$rank = $result ? $result->fetch_assoc() : null;
		if ($result) $result->free();
		return $rank ? (int) ($rank['RNK'] ?? 0) : 0;
	}

	private static function mediaUrl($type, $file) {
		if (!class_exists('WoltLabForumBridgeService')) return '';
		return WoltLabForumBridgeService::getForumMediaUrl($type, (string) $file);
	}

	private static function e($value) {
		return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
	}

	private static function dateLabel($timestamp) {
		$timestamp = (int) $timestamp;
		return $timestamp > 0 ? date('d.m.Y', $timestamp) : 'nicht verfügbar';
	}

	private static function reasonLabel($dismissal, $reason) {
		if ($dismissal) {
			return $reason === 'inactivity'
				? 'Aufgrund anhaltender Inaktivität wurde der Manager vom Vorstand entlassen.'
				: 'Der Vorstand hat den Manager mit sofortiger Wirkung von seinen Aufgaben entbunden.';
		}
		$map = array(
			'new_challenge' => 'Der Manager hat seinen Rücktritt erklärt und möchte sich einer neuen Herausforderung widmen.',
			'sporting_reasons' => 'Der Manager hat seinen Rücktritt aus sportlichen Gründen erklärt.',
			'club_development' => 'Der Manager tritt im Hinblick auf die weitere Vereinsentwicklung zurück.',
			'motivation' => 'Der Manager hat seinen Rücktritt aus persönlichen Gründen erklärt.',
			'time_reasons' => 'Der Manager tritt aus zeitlichen Gründen zurück.',
			'other_challenge' => 'Der Manager hat seinen Rücktritt erklärt.',
		);
		return $map[(string) $reason] ?? 'Der Manager hat seinen Rücktritt erklärt.';
	}

	private static function buildCard(array $ctx, $dismissal, $reason) {
		$clubLogo = self::mediaUrl('club', (string) ($ctx['club_logo'] ?? ''));
		$clubVisual = $clubLogo !== ''
			? '<img src="' . self::e($clubLogo) . '" alt="" style="max-width:76px;max-height:76px;vertical-align:middle;">'
			: '<span style="display:inline-block;width:76px;height:76px;line-height:76px;text-align:center;border:1px solid #cda93e;border-radius:50%;font-size:30px;">⚽</span>';
		$label = $dismissal ? 'MANAGER-ENTLASSUNG' : 'MANAGER-RÜCKTRITT';
		$status = $dismissal ? 'ENTLASSEN' : 'RÜCKTRITT';
		$statusIcon = $dismissal ? '🚪' : '📝';
		$country = trim((string) ($ctx['country'] ?? ''));
		$league = trim((string) ($ctx['league_name'] ?? '')) ?: '—';
		$tableRank = (int) ($ctx['table_rank'] ?? 0);
		$tableRankLabel = $tableRank > 0 ? $tableRank . '. Platz' : 'noch ohne Wertung';
		$lastOnline = self::dateLabel((int) ($ctx['lastonline'] ?? 0));
		$reasonText = self::reasonLabel($dismissal, $reason);
		return '<div style="max-width:820px;margin:8px auto;font-family:Segoe UI,Roboto,Arial,sans-serif;background:#fff;border:2px solid #d3af3f;border-radius:8px;overflow:hidden;color:#17243a;">'
			. '<div style="background:#d4af37;padding:16px 24px;font-size:21px;font-weight:800;letter-spacing:.8px;">' . self::e($label) . '</div>'
			. '<div style="padding:20px 26px;">'
			. '<div style="border:1px solid #9eb2ca;border-radius:8px;padding:16px;display:flex;align-items:center;gap:18px;">'
			. '<div style="width:82px;height:82px;line-height:82px;text-align:center;background:#e7edf4;border-radius:6px;font-size:43px;">👤</div>'
			. '<div style="flex:1;"><div style="font-size:20px;font-weight:800;">' . self::e($ctx['manager_name']) . '</div><div style="margin-top:9px;">Letzte Aktivität: <strong>' . self::e($lastOnline) . '</strong></div></div>'
			. '<div style="text-align:center;border-left:1px solid #b9c5d3;padding-left:22px;"><div style="font-size:30px;">' . $statusIcon . '</div><div style="font-size:11px;font-weight:700;letter-spacing:2px;margin-top:4px;">STATUS</div><div style="margin-top:6px;padding:9px 13px;background:#e5c45b;border-radius:4px;font-weight:800;">' . self::e($status) . '</div></div>'
			. '</div>'
			. '<div style="border-top:2px solid #547fb2;margin:18px 0 14px;"></div>'
			. '<div style="display:flex;align-items:center;gap:18px;">' . $clubVisual . '<div style="flex:1;"><div style="font-size:20px;font-weight:800;">' . self::e($ctx['club_name']) . '</div><div style="margin-top:5px;">' . self::e($league) . ($country !== '' ? ' · ' . self::e($country) : '') . '</div></div><div style="border-left:1px solid #b9c5d3;padding-left:22px;line-height:1.7;"><div><strong>Tabellenplatz:</strong> ' . self::e($tableRankLabel) . '</div></div></div>'
			. '<div style="border-top:2px solid #547fb2;margin:16px 0;"></div>'
			. '<div style="font-size:15px;font-weight:800;letter-spacing:.6px;">📄 ' . ($dismissal ? 'GRUND DER ENTLASSUNG' : 'GRUND DES RÜCKTRITTS') . '</div>'
			. '<div style="margin-top:10px;padding:15px;background:#edf3f8;border-radius:5px;line-height:1.55;">' . self::e($reasonText) . '</div>'
			. '</div></div>';
	}
}
?>
