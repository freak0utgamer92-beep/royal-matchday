<?php
/******************************************************
 * Marktwert-Historie: Saisonhöchstwerte, Karriere-Min/Max, Chart (letzte 5 Saisons).
 ******************************************************/

class PlayerMarketValueHistoryService {

	const CHART_WINDOW = 5;
	const CHART_Y_MAX_MIO = 250;

	/**
	 * @param DbConnection $db
	 */
	public static function ensureSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !$db->connection) {
			return;
		}
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `player_market_value_season_peak` (
			`player_id` int(10) NOT NULL,
			`saison_id` int(10) NOT NULL,
			`peak_value` bigint(20) NOT NULL DEFAULT 0,
			`peak_spieltag` smallint(5) NOT NULL DEFAULT 0,
			`peak_team_id` int(10) NOT NULL DEFAULT 0,
			PRIMARY KEY (`player_id`,`saison_id`),
			KEY `idx_peak_saison` (`saison_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		self::_ensurePeakTeamColumn($db);

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `player_market_value_career_extremes` (
			`player_id` int(10) NOT NULL,
			`min_value` bigint(20) NOT NULL DEFAULT 0,
			`min_saison_id` int(10) NOT NULL DEFAULT 0,
			`min_spieltag` smallint(5) NOT NULL DEFAULT 0,
			`max_value` bigint(20) NOT NULL DEFAULT 0,
			`max_saison_id` int(10) NOT NULL DEFAULT 0,
			`max_spieltag` smallint(5) NOT NULL DEFAULT 0,
			PRIMARY KEY (`player_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
	}

	private static function _hasTable(DbConnection $db, $table) {
		if (!$db || !$db->connection || !strlen((string) $table)) {
			return false;
		}
		$table = mysqli_real_escape_string($db->connection, (string) $table);
		$res = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		if (!$res) {
			return false;
		}
		$ok = ($res->num_rows > 0);
		$res->free();
		return $ok;
	}

	/**
	 * Bestehende Installationen: Spalte für Vereinslogo am Saisonhöchststand.
	 */
	private static function _ensurePeakTeamColumn(DbConnection $db) {
		if (!$db || !$db->connection || !self::_hasTable($db, 'player_market_value_season_peak')) {
			return;
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `player_market_value_season_peak` LIKE 'peak_team_id'");
		if ($res && $res->num_rows > 0) {
			$res->free();
			return;
		}
		if ($res) {
			$res->free();
		}
		@$db->connection->query("ALTER TABLE `player_market_value_season_peak` ADD COLUMN `peak_team_id` int(10) NOT NULL DEFAULT 0 AFTER `peak_spieltag`");
	}

	/**
	 * Nach Profi-Marktwert-Änderung aufrufen (EUR ganzzahlig).
	 *
	 * @param DbConnection $db
	 * @param int $playerId
	 * @param int $newMv
	 * @param int $vereinId
	 */
	public static function recordSeniorChange(DbConnection $db, $playerId, $newMv, $vereinId = 0) {
		self::ensureSchema($db);
		if (!self::_hasTable($db, 'player_market_value_career_extremes')) {
			return;
		}
		$playerId = (int) $playerId;
		$newMv = (int) $newMv;
		if (class_exists('MarketValueStrengthSystemService')) {
			$newMv = MarketValueStrengthSystemService::normalizeMarketValue($newMv);
		}
		if ($playerId < 1 || $newMv < 0) {
			return;
		}
		$vereinId = (int) $vereinId;
		if ($vereinId < 1) {
			$r = $db->querySelect('verein_id', 'spieler', 'id = %d', $playerId, 1);
			$row = $r->fetch_array();
			$r->free();
			$vereinId = ($row && isset($row['verein_id'])) ? (int) $row['verein_id'] : 0;
		}

		$seasonId = 0;
		$spieltag = 0;
		if ($vereinId > 0 && class_exists('StaffsDataService')) {
			$seasonId = (int) StaffsDataService::getCurrentSeasonIdForTeam($db, $vereinId);
			if ($seasonId > 0) {
				$tr = $db->querySelect('sa_spiele', 'verein', 'id = %d', $vereinId, 1);
				$trow = $tr->fetch_array();
				$tr->free();
				$spieltag = ($trow && isset($trow['sa_spiele'])) ? (int) $trow['sa_spiele'] : 0;
			}
		}

		if ($seasonId > 0 && self::_hasTable($db, 'player_market_value_season_peak')) {
			$pr = $db->querySelect('peak_value', 'player_market_value_season_peak',
				'player_id = %d AND saison_id = %d', array($playerId, $seasonId), 1);
			$prow = $pr->fetch_array();
			$pr->free();
			if (!$prow || $newMv > (int) $prow['peak_value']) {
				$cols = array(
					'player_id' => (string) $playerId,
					'saison_id' => (string) $seasonId,
					'peak_value' => (string) $newMv,
					'peak_spieltag' => (string) $spieltag,
					'peak_team_id' => (string) max(0, $vereinId),
				);
				if ($prow) {
					$db->queryUpdate($cols, 'player_market_value_season_peak',
						'player_id = %d AND saison_id = %d', array($playerId, $seasonId));
				} else {
					$db->queryInsert($cols, 'player_market_value_season_peak');
				}
			}
		}

		$er = $db->querySelect('*', 'player_market_value_career_extremes', 'player_id = %d', $playerId, 1);
		$erow = $er->fetch_array();
		$er->free();

		if (!$erow) {
			$db->queryInsert(array(
				'player_id' => (string) $playerId,
				'min_value' => (string) $newMv,
				'min_saison_id' => (string) $seasonId,
				'min_spieltag' => (string) $spieltag,
				'max_value' => (string) $newMv,
				'max_saison_id' => (string) $seasonId,
				'max_spieltag' => (string) $spieltag,
			), 'player_market_value_career_extremes');
			return;
		}

		$upd = array();
		if ($newMv < (int) $erow['min_value']) {
			$upd['min_value'] = (string) $newMv;
			$upd['min_saison_id'] = (string) $seasonId;
			$upd['min_spieltag'] = (string) $spieltag;
		}
		if ($newMv > (int) $erow['max_value']) {
			$upd['max_value'] = (string) $newMv;
			$upd['max_saison_id'] = (string) $seasonId;
			$upd['max_spieltag'] = (string) $spieltag;
		}
		if (count($upd)) {
			$db->queryUpdate($upd, 'player_market_value_career_extremes', 'player_id = %d', $playerId);
		}
	}

	/**
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param int $playerId
	 * @param I18n|null $i18n
	 * @return array
	 */
	public static function getChartPayloadForPlayer(WebSoccer $websoccer, DbConnection $db, $playerId, $i18n = null) {
		self::ensureSchema($db);
		$playerId = (int) $playerId;
		$empty = array(
			'has_data' => false,
			'has_chart' => false,
			'chart_svg' => '',
			'min' => null,
			'max' => null,
		);
		if ($playerId < 1 || !self::_hasTable($db, 'player_market_value_career_extremes')) {
			return $empty;
		}

		$pr = $db->querySelect('marktwert, verein_id', 'spieler', 'id = %d', $playerId, 1);
		$playerRow = $pr->fetch_array();
		$pr->free();
		if (!$playerRow) {
			return $empty;
		}
		$currentMv = isset($playerRow['marktwert']) ? (int) $playerRow['marktwert'] : 0;
		$currentVereinId = isset($playerRow['verein_id']) ? (int) $playerRow['verein_id'] : 0;

		$er = $db->querySelect('*', 'player_market_value_career_extremes', 'player_id = %d', $playerId, 1);
		$ext = $er->fetch_array();
		$er->free();

		if (!$ext) {
			self::recordSeniorChange($db, $playerId, $currentMv, $currentVereinId);
			$er = $db->querySelect('*', 'player_market_value_career_extremes', 'player_id = %d', $playerId, 1);
			$ext = $er->fetch_array();
			$er->free();
		}

		if (!$ext) {
			return $empty;
		}

		$peaksOrdered = self::_getPeaksOrderedBySeason($db, $playerId);

		$currency = '';
		try {
			$currency = (string) $websoccer->getConfig('game_currency');
		} catch (Exception $e) {
			$currency = '€';
		}

		// Nur für die Textzeilen Min/Max (nicht für das Diagramm): Saison-Index aus allen Peak-Saisons
		// plus den Saisons aus der Extremwert-Tabelle, chronologisch nach saison_id.
		$ctxSeasonMap = self::_extremesContextSeasonNumberMap($db, $playerId, $ext);
		$minSid = (int) $ext['min_saison_id'];
		$maxSid = (int) $ext['max_saison_id'];
		$minIdx = ($minSid > 0 && isset($ctxSeasonMap[$minSid])) ? (int) $ctxSeasonMap[$minSid] : 0;
		$maxIdx = ($maxSid > 0 && isset($ctxSeasonMap[$maxSid])) ? (int) $ctxSeasonMap[$maxSid] : 0;
		$minCtxSpieltag = self::_contextDisplaySpieltag($db, $playerId, $minSid, (int) $ext['min_spieltag'], false);
		$maxCtxSpieltag = self::_contextDisplaySpieltag($db, $playerId, $maxSid, (int) $ext['max_spieltag'], true);

		$min = array(
			'value_eur' => (int) $ext['min_value'],
			'saison_id' => (int) $ext['min_saison_id'],
			'spieltag' => (int) $ext['min_spieltag'],
			'career_season_index' => $minIdx,
			'formatted' => self::_formatEur((int) $ext['min_value'], $currency),
			'context' => self::_formatSeasonContext($i18n, $minIdx, $minCtxSpieltag),
		);
		$max = array(
			'value_eur' => (int) $ext['max_value'],
			'saison_id' => (int) $ext['max_saison_id'],
			'spieltag' => (int) $ext['max_spieltag'],
			'career_season_index' => $maxIdx,
			'formatted' => self::_formatEur((int) $ext['max_value'], $currency),
			'context' => self::_formatSeasonContext($i18n, $maxIdx, $maxCtxSpieltag),
		);

		$n = count($peaksOrdered);
		$synthetic = false;
		if ($n < 1) {
			$synthetic = true;
			$mio = round($currentMv / 1000000.0, 4);
			$series = array(array(1, $mio));
			$ticks = array(array(1, self::_seasonTickLabel($i18n, 1)));
			$logos = array(array(
				'x' => 1,
				'y' => $mio,
				'src' => self::_teamLogoUrl($websoccer, $db, $currentVereinId),
			));
		} else {
			$window = self::CHART_WINDOW;
			$start = ($n > $window) ? ($n - $window) : 0;
			$slice = array_slice($peaksOrdered, $start, $window);

			$series = array();
			$ticks = array();
			$logos = array();
			$x = 1;
			foreach ($slice as $row) {
				$careerIndex = (int) $row['career_index'];
				$mio = round(((int) $row['peak_value']) / 1000000.0, 4);
				$series[] = array($x, $mio);
				$ticks[] = array($x, self::_seasonTickLabel($i18n, $careerIndex));
				$tid = (int) (isset($row['peak_team_id']) ? $row['peak_team_id'] : 0);
				if ($tid < 1) {
					$tid = $currentVereinId;
				}
				$logos[] = array(
					'x' => $x,
					'y' => $mio,
					'src' => self::_teamLogoUrl($websoccer, $db, $tid),
				);
				$x++;
			}
		}

		if (!is_array($series) || count($series) < 1) {
			$synthetic = true;
			$mio = round($currentMv / 1000000.0, 4);
			$series = array(array(1, $mio));
			$ticks = array(array(1, self::_seasonTickLabel($i18n, 1)));
			$logos = array(array(
				'x' => 1,
				'y' => $mio,
				'src' => self::_teamLogoUrl($websoccer, $db, $currentVereinId),
			));
		}

		$chartSvg = self::_buildInlineSvgChart($series, $ticks, $logos, (float) self::CHART_Y_MAX_MIO);
		$hasChart = (strlen((string) $chartSvg) > 0);

		return array(
			'has_data' => true,
			'has_chart' => $hasChart,
			'chart_svg' => $chartSvg,
			'min' => $min,
			'max' => $max,
			'synthetic_chart' => $synthetic,
		);
	}

	/**
	 * SVG im HTML ausliefern: kein Flot/JavaScript nötig (vermeidet 0×0-Tab-Probleme blockierter Skripte).
	 */
	private static function _buildInlineSvgChart(array $series, array $ticks, array $logos, $ymax) {
		$ymax = (float) $ymax;
		if ($ymax < 1) {
			$ymax = 250;
		}
		$n = count($series);
		if ($n < 1) {
			return '';
		}

		$w = 600;
		$h = 280;
		$padL = 52;
		$padR = 14;
		$padT = 14;
		$padB = 42;
		$plotW = $w - $padL - $padR;
		$plotH = $h - $padT - $padB;

		$pts = array();
		for ($i = 0; $i < $n; $i++) {
			$mio = (float) $series[$i][1];
			if ($mio < 0) {
				$mio = 0;
			}
			if ($mio > $ymax) {
				$mio = $ymax;
			}
			$px = $padL + ($n <= 1 ? $plotW / 2 : ($i / max(1, $n - 1)) * $plotW);
			$py = $padT + $plotH - ($mio / $ymax) * $plotH;
			$pts[] = array(round($px, 2), round($py, 2));
		}

		$polyPairs = array();
		foreach ($pts as $p) {
			$polyPairs[] = $p[0] . ',' . $p[1];
		}
		$polyStr = implode(' ', $polyPairs);

		$defs = array();
		$body = array();

		$body[] = '<text x="' . (int) ($padL - 8) . '" y="' . (int) ($padT + 4) . '" font-size="10" font-family="Arial,sans-serif" text-anchor="end" fill="#666">' . (int) $ymax . '</text>';

		for ($gv = 50; $gv <= (int) $ymax; $gv += 50) {
			$gy = $padT + $plotH - ($gv / $ymax) * $plotH;
			$body[] = '<line x1="' . (int) $padL . '" y1="' . round($gy, 2) . '" x2="' . (int) ($padL + $plotW) . '" y2="' . round($gy, 2) . '" stroke="#ededed" stroke-width="1"/>';
			$body[] = '<text x="' . (int) ($padL - 8) . '" y="' . round($gy + 4, 2) . '" font-size="10" font-family="Arial,sans-serif" text-anchor="end" fill="#666">' . (int) $gv . '</text>';
		}
		$body[] = '<text x="' . (int) ($padL - 8) . '" y="' . (int) ($padT + $plotH + 4) . '" font-size="10" font-family="Arial,sans-serif" text-anchor="end" fill="#666">0</text>';

		$body[] = '<line x1="' . (int) $padL . '" y1="' . (int) $padT . '" x2="' . (int) $padL . '" y2="' . (int) ($padT + $plotH) . '" stroke="#cccccc" stroke-width="1"/>';
		$body[] = '<line x1="' . (int) $padL . '" y1="' . (int) ($padT + $plotH) . '" x2="' . (int) ($padL + $plotW) . '" y2="' . (int) ($padT + $plotH) . '" stroke="#cccccc" stroke-width="1"/>';

		$body[] = '<polyline fill="none" stroke="#1a5aa0" stroke-width="2.5" points="' . $polyStr . '" stroke-linecap="round" stroke-linejoin="round"/>';

		for ($i = 0; $i < $n; $i++) {
			$px = $pts[$i][0];
			$py = $pts[$i][1];
			$src = (isset($logos[$i]) && is_array($logos[$i]) && !empty($logos[$i]['src'])) ? (string) $logos[$i]['src'] : '';
			if (strlen($src)) {
				$cid = 'mvChartC' . $i;
				$defs[] = '<clipPath id="' . $cid . '"><circle cx="' . $px . '" cy="' . $py . '" r="15"/></clipPath>';
				$srcEsc = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');
				$ix = $px - 15;
				$iy = $py - 15;
				$body[] = '<image x="' . round($ix, 2) . '" y="' . round($iy, 2) . '" width="30" height="30" preserveAspectRatio="xMidYMid slice" clip-path="url(#' . $cid . ')" xlink:href="' . $srcEsc . '"/>';
				$body[] = '<circle cx="' . $px . '" cy="' . $py . '" r="16" fill="none" stroke="#ffffff" stroke-width="2"/>';
			} else {
				$body[] = '<circle cx="' . $px . '" cy="' . $py . '" r="6" fill="#1a5aa0" stroke="#ffffff" stroke-width="2"/>';
			}
		}

		for ($i = 0; $i < $n; $i++) {
			$label = isset($ticks[$i][1]) ? (string) $ticks[$i][1] : ('S' . ($i + 1));
			$esc = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
			$px = $pts[$i][0];
			$body[] = '<text x="' . $px . '" y="' . (int) ($h - 10) . '" font-size="10" font-family="Arial,sans-serif" text-anchor="middle" fill="#333">' . $esc . '</text>';
		}

		$defStr = count($defs) ? '<defs>' . implode('', $defs) . '</defs>' : '';

		return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="' . (int) $w . '" height="' . (int) $h . '" viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" class="player-mv-chart-svg" style="max-width:100%;height:auto;display:block;background:#fff;border:1px solid #e5e5e5">'
			. $defStr . implode('', $body) . '</svg>';
	}

	private static function _teamLogoUrl(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1 || !self::_hasTable($db, 'verein')) {
			return '';
		}
		$res = $db->querySelect('bild', 'verein', 'id = %d', $teamId, 1);
		$row = $res->fetch_array();
		$res->free();
		$bild = ($row && isset($row['bild'])) ? trim((string) $row['bild']) : '';
		if (!strlen($bild)) {
			return '';
		}
		$root = '';
		try {
			$root = (string) $websoccer->getConfig('context_root');
		} catch (Exception $e) {
			$root = '';
		}
		return $root . '/uploads/club/' . $bild;
	}

	private static function _seasonTickLabel($i18n, $careerIndex) {
		$careerIndex = (int) $careerIndex;
		if ($i18n instanceof I18n && $i18n->hasMessage('player_details_marktwert_season_tick')) {
			return $i18n->getMessage('player_details_marktwert_season_tick', array($careerIndex));
		}
		return 'Saison ' . $careerIndex;
	}

	private static function _formatEur($amount, $currency) {
		return number_format((int) $amount, 0, ',', ' ') . ' ' . $currency;
	}

	private static function _formatSeasonContext($i18n, $careerIndex, $spieltag) {
		$careerIndex = (int) $careerIndex;
		$spieltag = (int) $spieltag;
		if ($careerIndex < 1) {
			return '';
		}
		if ($i18n instanceof I18n && $i18n->hasMessage('player_details_marktwert_context_season_matchday')) {
			if ($spieltag > 0) {
				return $i18n->getMessage('player_details_marktwert_context_season_matchday', array($careerIndex, $spieltag));
			}
			if ($i18n->hasMessage('player_details_marktwert_context_season_unknown_matchday')) {
				return $i18n->getMessage('player_details_marktwert_context_season_unknown_matchday', array($careerIndex));
			}
			if ($i18n->hasMessage('player_details_marktwert_context_season_only')) {
				return $i18n->getMessage('player_details_marktwert_context_season_only', array($careerIndex));
			}
		}
		$s = 'Saison ' . $careerIndex;
		if ($spieltag > 0) {
			$s .= ', Spieltag ' . $spieltag;
		} else {
			$s .= ' (Spieltag unbekannt)';
		}
		return $s;
	}

	/**
	 * Saisonnummer nur für Min/Max-Text: Vereinigung Peak-Saisons + Extremwert-Saisons, sortiert nach saison_id.
	 *
	 * @param DbConnection $db
	 * @param int $playerId
	 * @param array $ext Zeile player_market_value_career_extremes
	 * @return array<int,int> saison_id => laufende Nummer ab 1
	 */
	private static function _extremesContextSeasonNumberMap(DbConnection $db, $playerId, array $ext) {
		$ids = array();
		foreach (self::_getPeaksOrderedBySeason($db, $playerId) as $row) {
			$sid = (int) $row['saison_id'];
			if ($sid > 0) {
				$ids[$sid] = true;
			}
		}
		foreach (array('min_saison_id', 'max_saison_id') as $key) {
			if (!isset($ext[$key])) {
				continue;
			}
			$sid = (int) $ext[$key];
			if ($sid > 0) {
				$ids[$sid] = true;
			}
		}
		$sorted = array_keys($ids);
		sort($sorted, SORT_NUMERIC);
		$map = array();
		$n = 1;
		foreach ($sorted as $sid) {
			$map[(int) $sid] = $n++;
		}
		return $map;
	}

	/**
	 * Spieltag für die Anzeige unter Min/Max; beim Höchstwert Fallback auf peak_spieltag der Saison.
	 *
	 * @param DbConnection $db
	 * @param int $playerId
	 * @param int $saisonId
	 * @param int $storedSpieltag
	 * @param bool $forMaxExtreme
	 * @return int
	 */
	private static function _contextDisplaySpieltag(DbConnection $db, $playerId, $saisonId, $storedSpieltag, $forMaxExtreme) {
		$storedSpieltag = (int) $storedSpieltag;
		if ($storedSpieltag > 0) {
			return $storedSpieltag;
		}
		$saisonId = (int) $saisonId;
		$playerId = (int) $playerId;
		if (!$forMaxExtreme || $saisonId < 1 || !self::_hasTable($db, 'player_market_value_season_peak')) {
			return 0;
		}
		$res = $db->querySelect('peak_spieltag', 'player_market_value_season_peak', 'player_id = %d AND saison_id = %d', array($playerId, $saisonId), 1);
		$row = $res->fetch_array();
		$res->free();
		if ($row && (int) $row['peak_spieltag'] > 0) {
			return (int) $row['peak_spieltag'];
		}
		return 0;
	}

	private static function _getPeaksOrderedBySeason(DbConnection $db, $playerId) {
		$out = array();
		if (!self::_hasTable($db, 'player_market_value_season_peak')) {
			return $out;
		}
		$res = $db->querySelect('saison_id, peak_value, peak_spieltag, peak_team_id', 'player_market_value_season_peak',
			'player_id = %d ORDER BY saison_id ASC', $playerId);
		$idx = 0;
		while ($row = $res->fetch_array()) {
			$idx++;
			$row['career_index'] = $idx;
			$out[] = $row;
		}
		$res->free();
		return $out;
	}
}
