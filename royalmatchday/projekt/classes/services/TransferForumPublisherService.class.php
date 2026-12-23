<?php

class TransferForumPublisherService {

	private static function resolveType(array $ctx) {
		$isLoan = !empty($ctx['isLoan']);
		$sellerClubId = (int) ($ctx['sellerClubId'] ?? 0);
		if ($isLoan) return 'loan';
		if ($sellerClubId < 1) return 'free';
		return 'transfer';
	}

	private static function resolveBoardId($type) {
		if ($type === 'loan') {
			$loanBoard = (int) getConfig('woltlab_forum_board_id_transfer_loan', 0);
			if ($loanBoard > 0) return $loanBoard;
			return 21;
		}
		if ($type === 'free') {
			$freeBoard = (int) getConfig('woltlab_forum_board_id_transfer_free', 0);
			if ($freeBoard > 0) return $freeBoard;
		}
		$transferBoard = (int) getConfig('woltlab_forum_board_id_transfer', 0);
		if ($transferBoard > 0) return $transferBoard;
		return 20;
	}

	private static function teamName(WebSoccer $websoccer, DbConnection $db, $teamId, $fallback = '') {
		$tid = (int) $teamId;
		if ($tid < 1) return (string) $fallback;
		if (class_exists('TeamsDataService')) {
			$t = TeamsDataService::getTeamById($websoccer, $db, $tid);
			if (is_array($t) && !empty($t['team_name'])) {
				return (string) $t['team_name'];
			}
		}
		return (string) $fallback;
	}

	private static function buildTitle($type, $sellerName, $buyerName) {
		if ($type === 'loan') {
			return '[Leihe] ' . $sellerName . ' <-> ' . $buyerName;
		}
		if ($type === 'free') {
			return '[Ablösefrei] Arbeitsamt <-> ' . $buyerName;
		}
		return '[Transfer] ' . $sellerName . ' <-> ' . $buyerName;
	}

	private static function buildGroupedTitle($type, $sellerName, $buyerName, array $ctx) {
		if ($type === 'transfer' && !empty($ctx['exchangePlayerNames']) && is_array($ctx['exchangePlayerNames'])) {
			return '[Spielertausch] ' . $sellerName . ' <-> ' . $buyerName;
		}
		return self::buildTitle($type, $sellerName, $buyerName);
	}

	private static function esc($text) {
		return htmlspecialchars((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	private static function money($amount) {
		return number_format(max(0, (int) $amount), 0, ',', ' ') . ' ' . (string) getConfig('game_currency');
	}

	private static function forumAssetBase() {
		if (class_exists('CompetitionAutoNewsService')) {
			return CompetitionAutoNewsService::resolveForumAssetBase();
		}
		$base = trim((string) getConfig('forum_public_game_base_url', ''));
		if ($base !== '') return rtrim($base, '/');
		$homepage = rtrim(trim((string) getConfig('homepage', '')), '/');
		$contextRoot = trim((string) getConfig('context_root', ''));
		return $homepage === '' ? '' : rtrim($homepage . ($contextRoot === '' ? '' : '/' . ltrim($contextRoot, '/')), '/');
	}

	private static function forumImageSrc($assetBase, $folder, $file) {
		$file = trim((string) $file);
		$folder = trim((string) $folder);
		if ($file === '' || $folder === '' || basename($file) !== $file || !preg_match('/^[A-Za-z0-9_.-]+$/', $file)) return '';
		if (class_exists('WoltLabForumBridgeService')) {
			$forumMediaUrl = WoltLabForumBridgeService::getForumMediaUrl($folder === 'player' ? 'player' : 'club', $file);
			if ($forumMediaUrl !== '') return $forumMediaUrl;
		}
		return $assetBase === '' ? '' : rtrim($assetBase, '/') . '/uploads/' . rawurlencode($folder) . '/' . rawurlencode($file);
	}

	private static function playerSnapshot(WebSoccer $websoccer, DbConnection $db, array $ctx) {
		$out = array(
			'name' => trim((string) ($ctx['playerName'] ?? 'Spieler')),
			'age' => 0,
			'position' => '',
			'strength' => 0,
			'marketvalue' => 0,
			'picture' => '',
		);
		$playerId = (int) ($ctx['playerId'] ?? 0);
		if ($playerId > 0 && class_exists('PlayersDataService')) {
			try {
				$row = PlayersDataService::getPlayerById($websoccer, $db, $playerId);
				if (is_array($row)) {
					$out['name'] = trim((string) ($ctx['playerName'] ?? '')) !== '' ? trim((string) $ctx['playerName']) : trim((string) ($row['player_name'] ?? $out['name']));
					$out['age'] = (int) ($row['player_age'] ?? 0);
					$out['position'] = trim((string) ($row['player_position_main'] ?? $row['player_position'] ?? ''));
					$out['strength'] = (int) ($row['player_strength'] ?? 0);
					$out['marketvalue'] = (int) ($row['player_marketvalue'] ?? $row['marktwert'] ?? 0);
					$out['picture'] = trim((string) ($row['player_picture'] ?? ''));
				}
			} catch (Throwable $ignored) {
				// A completed transfer must never fail merely because a visual snapshot is unavailable.
			}
		}
		return $out;
	}

	private static function teamSnapshot(WebSoccer $websoccer, DbConnection $db, $teamId, $fallback) {
		$out = array('name' => (string) $fallback, 'league' => '', 'logo' => '');
		if ((int) $teamId < 1 || !class_exists('TeamsDataService')) return $out;
		try {
			$row = TeamsDataService::getTeamById($websoccer, $db, (int) $teamId);
			if (is_array($row)) {
				$out['name'] = trim((string) ($row['team_name'] ?? $out['name']));
				$out['league'] = trim((string) ($row['team_league_name'] ?? ''));
				$out['logo'] = trim((string) ($row['team_logo'] ?? ''));
			}
		} catch (Throwable $ignored) {
			// Keep the supplied club name as a safe fallback.
		}
		return $out;
	}

	private static function buildForumTransferCard(array $ctx, $type, array $player, array $seller, array $buyer) {
		$assetBase = self::forumAssetBase();
		$playerImg = self::forumImageSrc($assetBase, 'player', (string) ($player['picture'] ?? ''));
		$sellerImg = self::forumImageSrc($assetBase, 'club', (string) ($seller['logo'] ?? ''));
		$buyerImg = self::forumImageSrc($assetBase, 'club', (string) ($buyer['logo'] ?? ''));
		$isExchange = !empty($ctx['exchangePlayerNames']) && is_array($ctx['exchangePlayerNames']);
		$label = $type === 'loan' ? 'BESTÄTIGTE LEIHE' : ($type === 'free' ? 'ABLÖSEFREIER WECHSEL' : ($isExchange ? 'BESTÄTIGTER SPIELERTAUSCH' : 'BESTÄTIGTER TRANSFER'));
		$amount = $type === 'loan' ? (int) ($ctx['loanFee'] ?? 0) : (int) ($ctx['amount'] ?? 0);
		$feeLabel = $type === 'loan' ? 'Leihgebühr' : ($type === 'free' ? 'Ablöse' : 'Ablöse');
		$playerMeta = array();
		if ((int) ($player['age'] ?? 0) > 0) $playerMeta[] = (int) $player['age'] . ' Jahre';
		if (trim((string) ($player['position'] ?? '')) !== '') $playerMeta[] = (string) $player['position'];
		$playerMetaHtml = count($playerMeta) ? self::esc(implode(' · ', $playerMeta)) : 'Spielerprofil';
		$picHtml = $playerImg !== ''
			? '<img src="' . self::esc($playerImg) . '" alt="" width="64" height="64" style="display:block;width:64px;height:64px;object-fit:cover;border-radius:10px;border:1px solid #49627e;background:#f3f8fc;" />'
			: '<div style="width:64px;height:64px;border-radius:10px;border:1px solid #49627e;background:#f3f8fc;text-align:center;line-height:64px;font-size:22px;font-weight:800;">' . self::esc(mb_substr((string) ($player['name'] ?? 'S'), 0, 1, 'UTF-8')) . '</div>';
		$clubHtml = function (array $club, $img, $alignment) {
			$logo = $img !== '' ? '<img src="' . self::esc($img) . '" alt="" width="38" height="38" style="width:38px;height:38px;object-fit:contain;vertical-align:middle;margin:' . ($alignment === 'right' ? '0 0 0 10px' : '0 10px 0 0') . ';" />' : '';
			$info = '<span style="display:inline-block;vertical-align:middle;text-align:' . $alignment . ';"><strong style="display:block;color:#17243a !important;font-size:16px;line-height:1.25;">' . self::esc((string) ($club['name'] ?? '')) . '</strong>'
				. '<span style="display:block;margin-top:3px;color:#405875 !important;font-size:12px;">' . self::esc((string) ($club['league'] ?? '')) . '</span></span>';
			return $alignment === 'right' ? $info . $logo : $logo . $info;
		};
		$terms = array();
		if ($type === 'loan') {
			$terms[] = array('Kaufoption', (int) ($ctx['loanBuyOptionPrice'] ?? 0) > 0 ? self::money((int) $ctx['loanBuyOptionPrice']) : 'Nein');
			$terms[] = array('Kaufpflicht', (string) ($ctx['loanBuyObligation'] ?? '0') === '1' ? 'Ja' : 'Nein');
			if ((string) ($ctx['loanBuyObligation'] ?? '0') === '1' && (int) ($ctx['loanBuyObligationPrice'] ?? 0) > 0) $terms[] = array('Kaufpflicht-Betrag', self::money((int) $ctx['loanBuyObligationPrice']));
			if ((int) ($ctx['loanSeasons'] ?? 0) > 0) $terms[] = array('Leihdauer', (int) $ctx['loanSeasons'] . ((int) $ctx['loanSeasons'] === 1 ? ' Saison' : ' Saisons'));
			if ((int) ($ctx['loanSalarySharePct'] ?? 0) > 0) $terms[] = array('Gehaltsübernahme', (int) $ctx['loanSalarySharePct'] . ' %');
			if ((int) ($ctx['loanMinPlayPct'] ?? 0) > 0) $terms[] = array('Mindest-Einsatzquote', (int) $ctx['loanMinPlayPct'] . ' %');
		}
		if ((int) ($ctx['contract_release_clause'] ?? 0) > 0) $terms[] = array('Ausstiegsklausel', self::money((int) $ctx['contract_release_clause']));
		if ((int) ($ctx['resale_bonus_pct'] ?? 0) > 0) $terms[] = array('Weiterverkaufsanteil', (int) $ctx['resale_bonus_pct'] . ' %');
		if (trim((string) ($ctx['performance_metric'] ?? '')) !== '' && (int) ($ctx['performance_target'] ?? 0) > 0 && (int) ($ctx['performance_bonus_amount'] ?? 0) > 0) {
			$terms[] = array('Leistungsbonus', trim((string) $ctx['performance_metric']) . ' ab ' . (int) $ctx['performance_target'] . ': ' . self::money((int) $ctx['performance_bonus_amount']));
		}
		if ((int) ($ctx['installment_seasons'] ?? 1) > 1 && (int) ($ctx['amount'] ?? 0) > 0) {
			$terms[] = array('Ratenzahlung', (int) $ctx['installment_seasons'] . ' Saisons');
		}
		if (!empty($ctx['exchangePlayerNames']) && is_array($ctx['exchangePlayerNames'])) {
			foreach ($ctx['exchangePlayerNames'] as $exchangeName) {
				if (trim((string) $exchangeName) !== '') $terms[] = array('Spielertausch', trim((string) $exchangeName));
			}
		}
		$termsHtml = '';
		if (count($terms)) {
			$termsHtml .= '<div style="margin-top:16px;border-top:1px solid #b8c7d8;padding-top:12px;">';
			foreach ($terms as $term) {
				$termsHtml .= '<div style="display:inline-block;min-width:150px;margin:4px 12px 4px 0;font-size:12px;color:#405875 !important;"><span style="color:#526579 !important;">' . self::esc($term[0]) . ':</span> <strong style="color:#17243a !important;">' . self::esc($term[1]) . '</strong></div>';
			}
			$termsHtml .= '</div>';
		}
		return '<div style="margin:12px auto;max-width:720px;overflow:hidden;border:1px solid #7292ae;border-left:4px solid #d4af37;border-radius:12px;background:#ffffff;font-family:Segoe UI,Roboto,Arial,sans-serif;box-shadow:0 6px 18px rgba(0,0,0,.12);">'
			. '<div style="padding:8px 14px;background:#d4af37;border-bottom:1px solid #af8b1d;font-size:12px;font-weight:800;letter-spacing:.05em;">' . self::esc($label) . '</div>'
			. '<div style="padding:16px 18px;">'
			. '<table role="presentation" style="width:100%;border-collapse:collapse;color:#17243a !important;"><tr><td style="width:76px;vertical-align:top;">' . $picHtml . '</td><td style="vertical-align:top;padding:2px 12px;">'
			. '<div style="font-size:18px;line-height:1.2;font-weight:800;color:#17243a !important;">' . self::esc((string) ($player['name'] ?? 'Spieler')) . '</div>'
			. '<div style="margin-top:5px;font-size:13px;color:#405875 !important;">' . $playerMetaHtml . '</div>'
			. '<div style="margin-top:13px;font-size:13px;color:#405875 !important;">Marktwert <strong style="color:#17243a !important;">' . self::esc(self::money((int) ($player['marketvalue'] ?? 0))) . '</strong></div>'
			. '</td><td style="width:64px;vertical-align:top;text-align:center;padding-top:6px;"><div style="border:1px solid #d4af37;border-radius:9px;padding:8px 4px;color:#8a6508 !important;font-size:12px;font-weight:800;">STÄRKE<br><span style="display:block;margin-top:3px;color:#17243a !important;font-size:18px;">' . (int) ($player['strength'] ?? 0) . '</span></div></td></tr></table>'
			. '<div style="margin-top:16px;padding:14px 0;border-top:1px solid #b8c7d8;border-bottom:1px solid #b8c7d8;"><table role="presentation" style="width:100%;border-collapse:collapse;color:#17243a !important;"><tr><td style="width:43%;vertical-align:middle;text-align:left;">' . $clubHtml($seller, $sellerImg, 'left') . '</td><td style="width:14%;vertical-align:middle;text-align:center;color:#8a6508 !important;font-size:20px;font-weight:800;">→</td><td style="width:43%;vertical-align:middle;text-align:right;">' . $clubHtml($buyer, $buyerImg, 'right') . '</td></tr></table></div>'
			. '<div style="margin-top:14px;text-align:center;color:#405875 !important;font-size:13px;">' . self::esc($feeLabel) . '<br><strong style="display:block;margin-top:3px;color:#8a6508 !important;font-size:20px;line-height:1.1;">' . self::esc(self::money($amount)) . '</strong></div>'
			. $termsHtml . '</div></div>';
	}

	/** Markierter Layout-Test ohne Bezug zu einem echten Spieler oder Transfer. */
	public static function buildForumTestCard($isLoan) {
		$type = $isLoan ? 'loan' : 'transfer';
		$ctx = array(
			'amount' => 12500000,
			'loanFee' => 800000,
			'loanBuyOptionPrice' => 15000000,
			'loanBuyObligation' => '0',
			'loanSeasons' => 1,
			'loanSalarySharePct' => 50,
			'contract_release_clause' => 25000000,
			'resale_bonus_pct' => 10,
		);
		$player = array('name' => 'Max Mustermann', 'age' => 23, 'position' => 'ZM', 'strength' => 68, 'marketvalue' => 10000000, 'picture' => '');
		$seller = array('name' => 'Testverein A', 'league' => '1. Bundesliga', 'logo' => '');
		$buyer = array('name' => 'Testverein B', 'league' => 'Premier League', 'logo' => '');
		return self::buildForumTransferCard($ctx, $type, $player, $seller, $buyer)
			. '<div style="margin-top:10px;color:#444;font-size:12px;">Automatisch erzeugter TEST-Beitrag – nach der Layout-Prüfung im Forum löschbar.</div>';
	}

	/** Layout-Test with a real, existing player and two real clubs. It never changes a transfer. */
	public static function buildForumLiveTestCard(WebSoccer $websoccer, DbConnection $db, $isLoan) {
		$from = 'spieler AS P INNER JOIN verein AS V ON V.id = P.verein_id LEFT JOIN liga AS L ON L.id = V.liga_id';
		$playerResult = $db->querySelect(
			'P.id, P.vorname, P.nachname, P.kunstname, P.age, P.position_main, P.w_staerke, P.marktwert, P.picture, V.id AS seller_id, V.name AS seller_name, V.bild AS seller_logo, L.name AS seller_league',
			$from,
			"P.status = '1' AND V.status = '1' AND V.nationalteam = '0' ORDER BY (P.picture <> '') DESC, (V.bild <> '') DESC, P.w_staerke DESC, P.id ASC",
			array(),
			1
		);
		$p = $playerResult->fetch_array(); $playerResult->free();
		if (!is_array($p) || (int) ($p['id'] ?? 0) < 1) return self::buildForumTestCard($isLoan);
		$buyerResult = $db->querySelect(
			'V.id, V.name, V.bild, L.name AS league_name',
			'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id',
			"V.status = '1' AND V.nationalteam = '0' AND V.id != %d ORDER BY (V.bild <> '') DESC, V.name ASC",
			(int) $p['seller_id'],
			1
		);
		$b = $buyerResult->fetch_array(); $buyerResult->free();
		if (!is_array($b) || (int) ($b['id'] ?? 0) < 1) return self::buildForumTestCard($isLoan);
		$name = trim((string) ($p['kunstname'] ?? ''));
		if ($name === '') $name = trim((string) ($p['vorname'] ?? '') . ' ' . (string) ($p['nachname'] ?? ''));
		$type = $isLoan ? 'loan' : 'transfer';
		$ctx = array(
			'amount' => max(100000, (int) round(max(1, (int) ($p['marktwert'] ?? 0)) * 1.1)),
			'loanFee' => max(25000, (int) round(max(1, (int) ($p['marktwert'] ?? 0)) * 0.08)),
			'loanBuyOptionPrice' => max(100000, (int) round(max(1, (int) ($p['marktwert'] ?? 0)) * 1.2)),
			'loanBuyObligation' => '0', 'loanSeasons' => 1, 'loanSalarySharePct' => 50,
			'contract_release_clause' => max(0, (int) round(max(1, (int) ($p['marktwert'] ?? 0)) * 1.8)),
			'resale_bonus_pct' => 10,
		);
		$player = array('name' => $name !== '' ? $name : 'Spieler #' . (int) $p['id'], 'age' => (int) ($p['age'] ?? 0), 'position' => (string) ($p['position_main'] ?? ''), 'strength' => (int) ($p['w_staerke'] ?? 0), 'marketvalue' => (int) ($p['marktwert'] ?? 0), 'picture' => (string) ($p['picture'] ?? ''));
		$seller = array('name' => (string) ($p['seller_name'] ?? ''), 'league' => (string) ($p['seller_league'] ?? ''), 'logo' => (string) ($p['seller_logo'] ?? ''));
		$buyer = array('name' => (string) ($b['name'] ?? ''), 'league' => (string) ($b['league_name'] ?? ''), 'logo' => (string) ($b['bild'] ?? ''));
		return self::buildForumTransferCard($ctx, $type, $player, $seller, $buyer)
			. '<div style="margin-top:10px;color:#444;font-size:12px;">TEST mit vorhandenen WebSoccer-Daten – es wurde kein Transfer ausgeführt oder verändert.</div>';
	}

	/**
	 * Vertrags-/Transferklauseln (Ablöse-Zusätze) als lesbare Zeilen.
	 *
	 * @param array<int,string> $parts
	 */
	private static function appendTransferContractClauseLines(array &$parts, array $ctx) {
		$currency = (string) getConfig('game_currency');
		$rc = (int) ($ctx['contract_release_clause'] ?? 0);
		if ($rc > 0) {
			$parts[] = 'Ausstiegsklausel (neuer Vertrag): ' . self::esc(number_format($rc, 0, ',', ' ') . ' ' . $currency);
		}
		$rb = (int) ($ctx['resale_bonus_pct'] ?? 0);
		if ($rb > 0) {
			$parts[] = 'Weiterverkaufsbeteiligung (VK): ' . self::esc((string) $rb) . ' %';
		}
		$pm = trim((string) ($ctx['performance_metric'] ?? ''));
		$pt = (int) ($ctx['performance_target'] ?? 0);
		$pa = (int) ($ctx['performance_bonus_amount'] ?? 0);
		if ($pm !== '' && $pt > 0 && $pa > 0) {
			$parts[] = 'Leistungsbonus: ' . self::esc($pm) . ' · Schwelle ' . (int) $pt . ' · '
				. self::esc(number_format($pa, 0, ',', ' ') . ' ' . $currency);
		}
		$inst = (int) ($ctx['installment_seasons'] ?? 1);
		$amt = (int) ($ctx['amount'] ?? 0);
		if ($inst > 1 && $amt > 0) {
			$per = (int) floor($amt / $inst);
			$res = (int) ($amt - $per * $inst);
			$line = 'Ratenzahlung: ' . (int) $inst . ' Saisons à ' . self::esc(number_format($per, 0, ',', ' ') . ' ' . $currency);
			if ($res > 0) {
				$line .= ' (+ Rest ' . self::esc(number_format($res, 0, ',', ' ') . ' ' . $currency) . ')';
			}
			$parts[] = $line;
		}
	}

	/**
	 * @param array<int,string> $parts
	 */
	private static function appendLoanContractExtraLines(array &$parts, array $ctx) {
		$ls = (int) ($ctx['loanSeasons'] ?? $ctx['loan_seasons'] ?? 0);
		if ($ls > 0) {
			$parts[] = 'Leihdauer: ' . $ls . ($ls === 1 ? ' Saison' : ' Saisons');
		}
		$pct = (int) ($ctx['loanSalarySharePct'] ?? $ctx['loan_salary_share_pct'] ?? 0);
		if ($pct > 0) {
			$parts[] = 'Gehaltsübernahme (Leihe): ' . self::esc((string) $pct) . ' %';
		}
		$minp = (int) ($ctx['loanMinPlayPct'] ?? $ctx['loan_min_play_pct'] ?? 0);
		if ($minp > 0) {
			$parts[] = 'Mindest-Einsatzquote: ' . self::esc((string) $minp) . ' %';
		}
	}

	/**
	 * Forum body as HTML: WoltLab/WoltLab-Bridge collapses plain newlines — use <br> for Zeilenumbrüche.
	 */
	private static function buildBody(WebSoccer $websoccer, DbConnection $db, array $ctx, $type, $sellerName, $buyerName) {
		$player = self::playerSnapshot($websoccer, $db, $ctx);
		$seller = $type === 'free'
			? array('name' => 'Arbeitsamt', 'league' => 'Ablösefrei', 'logo' => '')
			: self::teamSnapshot($websoccer, $db, (int) ($ctx['sellerClubId'] ?? 0), $sellerName);
		$buyer = self::teamSnapshot($websoccer, $db, (int) ($ctx['buyerClubId'] ?? 0), $buyerName);
		return self::buildForumTransferCard($ctx, $type, $player, $seller, $buyer);

		/* Legacy text layout retained below only as migration reference. */
		$currency = (string) getConfig('game_currency');
		$playerName = trim((string) ($ctx['playerName'] ?? ''));
		if ($playerName === '') {
			$pid = (int) ($ctx['playerId'] ?? 0);
			$playerName = $pid > 0 ? ('Spieler #' . $pid) : 'Spieler';
		}
		$amount = (int) ($ctx['amount'] ?? 0);
		$loanFee = (int) ($ctx['loanFee'] ?? 0);
		$buyOpt = (int) ($ctx['loanBuyOptionPrice'] ?? 0);
		$buyOb = ((string) ($ctx['loanBuyObligation'] ?? '0') === '1');
		$buyObPrice = (int) ($ctx['loanBuyObligationPrice'] ?? 0);
		$exchangeNames = isset($ctx['exchangePlayerNames']) && is_array($ctx['exchangePlayerNames']) ? $ctx['exchangePlayerNames'] : array();

		$parts = array();

		// Zeile 1: Spieler mit abschließendem Bindestrich (wie im Forum gewünscht)
		$parts[] = 'Spieler: ' . self::esc($playerName) . ' -';

		// Zeile 2: Wechsel in einer Zeile
		$parts[] = 'Wechselt von: ' . self::esc($sellerName) . ' zu: ' . self::esc($buyerName);

		if ($type === 'loan') {
			$feeStr = $loanFee > 0 ? number_format($loanFee, 0, ',', ' ') . ' ' . $currency : '0 ' . $currency;
			$optStr = $buyOpt > 0 ? number_format($buyOpt, 0, ',', ' ') . ' ' . $currency : 'nein';
			$parts[] = 'Typ: Leihe | Leihgebühr: ' . self::esc($feeStr);
			$parts[] = 'Kaufoption: ' . self::esc($optStr);
			$parts[] = 'Kaufpflicht: ' . ($buyOb ? 'ja' : 'nein');
			if ($buyOb) {
				$parts[] = 'Kaufpflicht-Betrag: ' . self::esc(number_format($buyObPrice, 0, ',', ' ') . ' ' . $currency);
			}
			self::appendLoanContractExtraLines($parts, $ctx);
			self::appendTransferContractClauseLines($parts, $ctx);
		} elseif ($type === 'free') {
			$parts[] = 'Typ: Ablösefrei | Ablöse: 0 ' . self::esc($currency);
			self::appendTransferContractClauseLines($parts, $ctx);
		} else {
			$ablStr = $amount > 0 ? number_format($amount, 0, ',', ' ') . ' ' . $currency : '0 ' . $currency;
			$parts[] = 'Typ: Transfer | Ablöse: ' . self::esc($ablStr);
			foreach ($exchangeNames as $exName) {
				$exName = trim((string) $exName);
				if ($exName !== '') {
					if (strpos($exName, 'Tausch aus') === 0) {
						$parts[] = self::esc($exName);
					} else {
						$parts[] = 'Spielertausch: ' . self::esc($exName);
					}
				}
			}
			self::appendTransferContractClauseLines($parts, $ctx);
		}

		// Optionale Zusatzzeilen (z. B. später Boni) — jeweils eigene Zeile
		$extraLines = isset($ctx['forumExtraLines']) && is_array($ctx['forumExtraLines']) ? $ctx['forumExtraLines'] : array();
		foreach ($extraLines as $extra) {
			$extra = trim((string) $extra);
			if ($extra !== '') {
				$parts[] = self::esc($extra);
			}
		}

		$body = implode('<br />' . "\n", $parts);
		$body .= '<br />' . "\n" . '<br />' . "\n";
		$body .= 'Zeitpunkt: ' . self::esc(date('d.m.Y H:i'));

		return $body;
	}

	public static function publish(WebSoccer $websoccer, DbConnection $db, array $ctx) {
		if (!class_exists('WoltLabForumBridgeService')) {
			$bridgePath = dirname(__FILE__) . '/WoltLabForumBridgeService.class.php';
			if (file_exists($bridgePath)) {
				require_once($bridgePath);
			}
		}
		if (!class_exists('WoltLabForumBridgeService')) return false;

		$type = self::resolveType($ctx);
		$boardId = self::resolveBoardId($type);
		if ($boardId < 1) return false;

		$sellerName = self::teamName($websoccer, $db, (int) ($ctx['sellerClubId'] ?? 0), (string) ($ctx['sellerTeamName'] ?? 'Arbeitsamt'));
		$buyerName = self::teamName($websoccer, $db, (int) ($ctx['buyerClubId'] ?? 0), (string) ($ctx['buyerTeamName'] ?? 'Unbekannt'));
		if ($type === 'free') {
			$sellerName = 'Arbeitsamt';
		}
		$title = self::buildGroupedTitle($type, $sellerName, $buyerName, $ctx);
		$message = self::buildBody($websoccer, $db, $ctx, $type, $sellerName, $buyerName);

		$res = WoltLabForumBridgeService::publishSquadThread(array(
			'boardId' => $boardId,
			'title' => $title,
			'message' => $message
		));
		return !empty($res['ok']);
	}
}

?>

