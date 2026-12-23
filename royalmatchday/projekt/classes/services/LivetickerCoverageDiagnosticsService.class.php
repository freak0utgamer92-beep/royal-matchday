<?php
/******************************************************
 * Liveticker-Abdeckung: welche Aktionen/Texte existieren vs. wirklich ausgelöst wurden.
 ******************************************************/

class LivetickerCoverageDiagnosticsService {

	/**
	 * @param DbConnection $db
	 * @param int $matchLimit Anzahl letzter berechneter Spiele
	 * @param int $matchIdOptional 0 = alle aus Limit, sonst nur dieses Spiel
	 * @return array<string,mixed>
	 */
	public static function buildReport(DbConnection $db, $matchLimit = 200, $matchIdOptional = 0) {
		$matchLimit = max(10, min(2000, (int) $matchLimit));
		$matchIdOptional = (int) $matchIdOptional;

		$textsByAction = self::loadTextsByAction($db);
		$triggered = self::loadTriggeredStats($db, $matchLimit, $matchIdOptional);

		$codeActions = array();
		if (class_exists('MatchTickerVariantService')) {
			$codeActions = MatchTickerVariantService::getAllActionCodesForAdmin();
		}
		if (!class_exists('TacticalObservationService', false)) {
			$file = __DIR__ . '/TacticalObservationService.class.php';
			if (is_file($file)) require_once $file;
		}
		if (class_exists('TacticalObservationService', false)) {
			$codeActions = array_merge($codeActions, TacticalObservationService::allCategories());
		}
		$observerOnly = array(
			'Auswechslung', 'Taktikaenderung',
			'Torwart bei Standard vorne', 'Torwarttor bei Standard vorne', 'Gegentor bei Torwartstandard vorne',
			'Tor_mit_vorlage_Indirekter_FK', 'Spätes Entscheidungstor', 'Schlusspfiff nach Entscheidungstor',
		);
		$codeActions = array_values(array_unique(array_merge($codeActions, $observerOnly)));
		$codeSet = array();
		foreach ($codeActions as $a) {
			$codeSet[(string) $a] = true;
		}

		$mislabeledDb = array();
		$allActions = array();
		foreach (array_keys($textsByAction) as $dbKey) {
			$dbKey = (string) $dbKey;
			if (self::isMislabeledImportAktionKey($dbKey)) {
				$mislabeledDb[] = array(
					'aktion' => $dbKey,
					'text_count' => count(isset($textsByAction[$dbKey]) ? $textsByAction[$dbKey] : array()),
				);
				continue;
			}
			$allActions[] = $dbKey;
		}
		foreach ($codeActions as $a) {
			if (!in_array($a, $allActions, true)) {
				$allActions[] = $a;
			}
		}
		sort($allActions, SORT_STRING);

		$actionRows = array();
		$neverTriggeredActions = array();
		$rareNotSeenActions = array();
		$legacyNotSeenActions = array();
		$situationalNotSeenActions = array();
		$triggerGapActions = array();
		$noDbTextsActions = array();
		$totalTexts = 0;
		$totalTextsTriggered = 0;
		$totalTextsNever = 0;

		foreach ($allActions as $aktion) {
			$aktion = (string) $aktion;
			$texts = isset($textsByAction[$aktion]) ? $textsByAction[$aktion] : array();
			$textCount = count($texts);
			$totalTexts += $textCount;

			$triggeredTextIds = isset($triggered['text_ids']) && is_array($triggered['text_ids'])
				? $triggered['text_ids'] : array();
			$usedInPeriod = 0;
			$unusedTexts = array();
			foreach ($texts as $row) {
				$tid = (int) ($row['id'] ?? 0);
				if ($tid < 1) {
					continue;
				}
				if (isset($triggeredTextIds[$tid])) {
					$usedInPeriod++;
				} else {
					$unusedTexts[] = $row;
				}
			}
			$totalTextsTriggered += $usedInPeriod;
			$totalTextsNever += count($unusedTexts);

			$occurrences = isset($triggered['by_action'][$aktion]) ? (int) $triggered['by_action'][$aktion] : 0;
			$hasDb = ($textCount > 0);
			$hasCode = isset($codeSet[$aktion]) || self::looksLikeLivetickerActionKey($aktion);

			$status = 'ok';
			if (!$hasDb && $hasCode) {
				$status = 'no_db';
				$noDbTextsActions[] = $aktion;
			} elseif ($hasDb && !$hasCode) {
				$status = 'unknown_db';
			} elseif ($hasDb && $occurrences < 1) {
				if (self::isLegacyCompatibilityAction($aktion)) {
					$status = 'legacy_not_seen';
				} else {
					$expectation = self::actionExpectation($aktion);
					if (self::isIntentionallyRareAction($aktion)) {
						$status = 'rare_not_seen';
					} elseif ($expectation === 'regelmäßig') {
						$status = 'trigger_gap';
					} else {
						$status = 'situational_not_seen';
					}
				}
				$neverTriggeredActions[] = $aktion;
				if ($status === 'rare_not_seen') {
					$rareNotSeenActions[] = $aktion;
				} elseif ($status === 'legacy_not_seen') {
					$legacyNotSeenActions[] = $aktion;
				} elseif ($status === 'situational_not_seen') {
					$situationalNotSeenActions[] = $aktion;
				} else {
					$triggerGapActions[] = $aktion;
				}
			} elseif ($hasDb && $usedInPeriod < $textCount) {
				$status = 'partial';
			}

			$actionRows[] = array(
				'aktion' => $aktion,
				'text_count' => $textCount,
				'texts_used' => $usedInPeriod,
				'texts_unused' => count($unusedTexts),
				'occurrences' => $occurrences,
				'in_code' => $hasCode,
				'status' => $status,
				'expectation' => self::actionExpectation($aktion),
				'unused_texts' => $unusedTexts,
			);
		}

		usort($actionRows, function ($a, $b) {
			return strnatcasecmp((string) $a['aktion'], (string) $b['aktion']);
		});

		return array(
			'match_limit' => $matchLimit,
			'match_id' => $matchIdOptional,
			'matches_in_sample' => isset($triggered['match_count']) ? (int) $triggered['match_count'] : 0,
			'total_actions' => count($allActions),
			'total_texts' => $totalTexts,
			'total_texts_triggered' => $totalTextsTriggered,
			'total_texts_never' => $totalTextsNever,
			'actions_never_triggered' => $neverTriggeredActions,
			'actions_rare_not_seen' => $rareNotSeenActions,
			'actions_legacy_not_seen' => $legacyNotSeenActions,
			'actions_situational_not_seen' => $situationalNotSeenActions,
			'actions_trigger_gap' => $triggerGapActions,
			'actions_no_db_texts' => $noDbTextsActions,
			'action_rows' => $actionRows,
			'mislabeled_db_actions' => $mislabeledDb,
			'top_triggered_actions' => isset($triggered['top_actions']) ? $triggered['top_actions'] : array(),
		);
	}

	private static function isIntentionallyRareAction($aktion) {
		$a = self::lower((string) $aktion);
		$needles = array(
			'torlinientechnik', 'fallrueck', 'seitfall', 'eigene_haelfte',
			'torwarttor', 'taetlichkeit_extrem', 'tätlichkeit_extrem', 'schlusspfiff nach entscheidungstor',
			'schwere_taetlichkeit', 'schwere_tätlichkeit', 'nach_vorteil',
			'abseits_var', 'karte_rot_var', 'nolook', 'no_look', 'cruyff_rabona', 'tunnel_tw', 'undercover',
		);
		foreach ($needles as $needle) {
			if (strpos($a, $needle) !== false) {
				return true;
			}
		}
		return false;
	}

	private static function isLegacyCompatibilityAction($aktion) {
		return in_array((string) $aktion, array(
			'Ecke_kein_Tor',
			'Tor nach Vorlage Freistoß',
			'Tor_Elfmeter_VAR_Hand',
			'Tor_Elfmeter_nach_Vorteil',
			'Tor_nach_VAR_Elfmeter',
			'Torschuss_daneben_Elfmeter_Anlauf',
			'Torschuss_daneben_nach_Fehler_TW_Abwehr',
			'Torschuss_daneben_nach_TW_Abwehr_Fehler',
			'Torwart_Auslaufen',
		), true);
	}

	private static function lower($value) {
		$value = (string) $value;
		return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
	}

	public static function actionExpectation($aktion) {
		if (self::isLegacyCompatibilityAction($aktion)) {
			return 'Kompatibilität';
		}
		if (self::isIntentionallyRareAction($aktion)) {
			return 'selten';
		}
		$a = self::lower((string) $aktion);
		$common = array('pass_', 'zweikampf', 'foul_', 'spielaufbau_', 'ballbesitz_', 'spielphase_ruhig');
		foreach ($common as $prefix) {
			if (strpos($a, $prefix) === 0) {
				return 'regelmäßig';
			}
		}
		return 'situationsabhängig';
	}

	/**
	 * @param string $aktion
	 * @return bool
	 */
	private static function isMislabeledImportAktionKey($aktion) {
		if (class_exists('LivetickerImportService')) {
			return LivetickerImportService::isMislabeledImportAktionKey($aktion);
		}
		$a = trim((string) $aktion);
		return ($a !== '' && preg_match('/^php[a-z0-9]{6,}$/i', $a));
	}

	/**
	 * Heuristik: DB-Schlüssel, der wie ein echter Liveticker-Typ aussieht (auch mit Leerzeichen).
	 *
	 * @param string $aktion
	 * @return bool
	 */
	private static function looksLikeLivetickerActionKey($aktion) {
		$a = trim((string) $aktion);
		if ($a === '' || $a === '(leer)') {
			return false;
		}
		if (self::isMislabeledImportAktionKey($a)) {
			return false;
		}
		$prefixes = array(
			'Tor', 'Elfmeter', 'Karte', 'Freistoss', 'Torschuss', 'Pass_', 'Zweikampf',
			'Verletzung', 'Ecke', 'Duell_', 'Wetter', 'Auswechslung', 'Taktikaenderung',
			'Seitenwechsel', 'Gegentor', 'Schlusspfiff', 'Spätes', 'Torwart',
		);
		foreach ($prefixes as $p) {
			if (stripos($a, $p) === 0) {
				return true;
			}
		}
		return (bool) preg_match('/^[A-Za-zÄÖÜäöüß][A-Za-z0-9ÄÖÜäöüß_ ]{2,120}$/u', $a);
	}

	/**
	 * @param DbConnection $db
	 * @return array<string, array<int, array<string,mixed>>>
	 */
	private static function loadTextsByAction(DbConnection $db) {
		$out = array();
		$result = $db->querySelect('id, aktion, LEFT(nachricht, 160) AS nachricht_short', 'spiel_text', '`active`=1 ORDER BY aktion ASC, id ASC');
		while ($result && ($row = $result->fetch_array())) {
			$key = trim((string) ($row['aktion'] ?? ''));
			if ($key === '') {
				$key = '(leer)';
			}
			if (!isset($out[$key])) {
				$out[$key] = array();
			}
			$out[$key][] = array(
				'id' => (int) ($row['id'] ?? 0),
				'nachricht' => (string) ($row['nachricht_short'] ?? ''),
			);
		}
		if ($result) {
			$result->free();
		}
		return $out;
	}

	/**
	 * @param DbConnection $db
	 * @param int $matchLimit
	 * @param int $matchIdOptional
	 * @return array<string,mixed>
	 */
	private static function loadTriggeredStats(DbConnection $db, $matchLimit, $matchIdOptional) {
		$out = array(
			'match_count' => 0,
			'text_ids' => array(),
			'by_action' => array(),
			'top_actions' => array(),
		);
		if (!self::tableExists($db, 'matchreport') || !self::tableExists($db, 'spiel_text')) {
			return $out;
		}

		$matchSub = '';
		if ($matchIdOptional > 0) {
			$matchSub = 'SELECT id FROM spiel WHERE id = ' . (int) $matchIdOptional . ' AND berechnet = \'1\' LIMIT 1';
		} else {
			$matchSub = 'SELECT id FROM spiel WHERE berechnet = \'1\' ORDER BY datum DESC LIMIT ' . (int) $matchLimit;
		}

		$cntSql = 'SELECT COUNT(*) AS c FROM (' . $matchSub . ') M';
		$cntRes = @$db->connection->query($cntSql);
		if ($cntRes && ($cntRow = $cntRes->fetch_assoc())) {
			$out['match_count'] = (int) ($cntRow['c'] ?? 0);
			$cntRes->free();
		}

		$sqlIds = 'SELECT MR.message_id AS mid, COUNT(*) AS c '
			. 'FROM matchreport MR '
			. 'INNER JOIN (' . $matchSub . ') L ON L.id = MR.match_id '
			. 'GROUP BY MR.message_id';
		$resIds = @$db->connection->query($sqlIds);
		if ($resIds) {
			while ($r = $resIds->fetch_assoc()) {
				$mid = (int) ($r['mid'] ?? 0);
				if ($mid > 0) {
					$out['text_ids'][$mid] = (int) ($r['c'] ?? 0);
				}
			}
			$resIds->free();
		}

		$sqlAct = 'SELECT ST.aktion AS aktion, COUNT(*) AS c '
			. 'FROM matchreport MR '
			. 'INNER JOIN (' . $matchSub . ') L ON L.id = MR.match_id '
			. 'INNER JOIN spiel_text ST ON ST.id = MR.message_id '
			. 'GROUP BY ST.aktion ORDER BY c DESC';
		$resAct = @$db->connection->query($sqlAct);
		if ($resAct) {
			$i = 0;
			while ($r = $resAct->fetch_assoc()) {
				$a = trim((string) ($r['aktion'] ?? ''));
				if ($a === '') {
					$a = '(leer)';
				}
				$c = (int) ($r['c'] ?? 0);
				$out['by_action'][$a] = $c;
				if ($i < 30) {
					$out['top_actions'][] = array('aktion' => $a, 'c' => $c);
				}
				$i++;
			}
			$resAct->free();
		}

		return $out;
	}

	/**
	 * @param DbConnection $db
	 * @param string $table
	 * @return bool
	 */
	private static function tableExists(DbConnection $db, $table) {
		$table = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $table));
		if ($table === '') {
			return false;
		}
		$res = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		if ($res && $res->num_rows > 0) {
			$res->free();
			return true;
		}
		return false;
	}

	/**
	 * @param array<string,mixed> $report
	 * @param string $filterPrefix optional filter on aktion prefix
	 * @param bool $showUnusedList
	 */
	public static function renderHtml(array $report, $filterPrefix = '', $showUnusedList = true) {
		$filterPrefix = trim((string) $filterPrefix);
		$rows = isset($report['action_rows']) && is_array($report['action_rows']) ? $report['action_rows'] : array();
		if ($filterPrefix !== '') {
			$filtered = array();
			foreach ($rows as $row) {
				$a = (string) ($row['aktion'] ?? '');
				if (stripos($a, $filterPrefix) === 0) {
					$filtered[] = $row;
				}
			}
			$rows = $filtered;
		}

		$matchScope = ((int) ($report['match_id'] ?? 0) > 0)
			? ('Spiel-ID ' . (int) $report['match_id'])
			: ('letzte ' . (int) ($report['match_limit'] ?? 0) . ' berechnete Spiele (' . (int) ($report['matches_in_sample'] ?? 0) . ' in Stichprobe)');

		echo '<div class="alert alert-info" style="margin-bottom:12px;">';
		echo '<strong>Stichprobe:</strong> ' . escapeOutput($matchScope) . '. ';
		echo '„Ausgelöst“ = mindestens einmal in <code>matchreport</code> in dieser Stichprobe. ';
		echo '<strong>Keine DB-Texte</strong> = Aktion im Simulations-Code, aber kein Eintrag in <code>spiel_text</code>. ';
		echo '<strong>Triggerlücke</strong> = eine regelmäßig erwartbare Aktion blieb in der Stichprobe komplett aus. ';
		echo '<strong>Situativ – nicht gesehen</strong> = vorhandene Spielsituation, aber in dieser Stichprobe nicht vorgekommen. ';
		echo '<strong>Selten – nicht gesehen</strong> = ein bewusst seltenes Ereignis blieb erwartbar aus. ';
		echo 'Nicht jede der 50 Textvarianten muss in wenigen Spielen vorkommen; unbenutzte Varianten sind allein kein Enginefehler. ';
		echo '<code>php…</code>-Zeilen = falscher Import (siehe Kasten unten).';
		echo '</div>';

		echo '<table class="table table-bordered" style="max-width:900px;margin-bottom:16px;"><tbody>';
		echo '<tr><td>Aktionstypen gesamt (DB + Code)</td><td><strong>' . (int) ($report['total_actions'] ?? 0) . '</strong></td></tr>';
		echo '<tr><td>Spielberichtstexte in DB (<code>spiel_text</code>)</td><td><strong>' . (int) ($report['total_texts'] ?? 0) . '</strong></td></tr>';
		echo '<tr><td>Davon mindestens 1× ausgelöst (Stichprobe)</td><td><strong>' . (int) ($report['total_texts_triggered'] ?? 0) . '</strong></td></tr>';
		echo '<tr><td>Nie ausgelöst (Stichprobe)</td><td><strong class="text-danger">' . (int) ($report['total_texts_never'] ?? 0) . '</strong></td></tr>';
		echo '<tr><td>Aktionen komplett nie ausgelöst</td><td><strong class="text-warning">' . count(isset($report['actions_never_triggered']) ? $report['actions_never_triggered'] : array()) . '</strong></td></tr>';
		echo '<tr><td>Davon echte Triggerlücken prüfen</td><td><strong class="text-danger">' . count(isset($report['actions_trigger_gap']) ? $report['actions_trigger_gap'] : array()) . '</strong></td></tr>';
		echo '<tr><td>Davon situativ, in Stichprobe nicht gesehen</td><td><strong>' . count(isset($report['actions_situational_not_seen']) ? $report['actions_situational_not_seen'] : array()) . '</strong></td></tr>';
		echo '<tr><td>Davon bewusst selten, noch nicht gesehen</td><td><strong>' . count(isset($report['actions_rare_not_seen']) ? $report['actions_rare_not_seen'] : array()) . '</strong></td></tr>';
		echo '<tr><td>Davon alte Sammel-/Kompatibilitätskategorien</td><td><strong>' . count(isset($report['actions_legacy_not_seen']) ? $report['actions_legacy_not_seen'] : array()) . '</strong></td></tr>';
		echo '<tr><td>Code-Aktion ohne DB-Text</td><td><strong class="text-danger">' . count(isset($report['actions_no_db_texts']) ? $report['actions_no_db_texts'] : array()) . '</strong></td></tr>';
		$mislabeled = isset($report['mislabeled_db_actions']) && is_array($report['mislabeled_db_actions']) ? $report['mislabeled_db_actions'] : array();
		echo '<tr><td>Falsch importiert (z. B. <code>php…</code>)</td><td><strong class="text-danger">' . count($mislabeled) . '</strong></td></tr>';
		echo '</tbody></table>';

		if (count($mislabeled)) {
			echo '<div class="alert alert-error" style="margin-bottom:14px;">';
			echo '<strong>Falsch zugeordnete Kategorien in <code>spiel_text</code></strong> — kein echter Liveticker-Schlüssel. ';
			echo 'Typisch: RTF/TXT-Import ohne <code>--aktion=Ecke</code>, Dateiname war ein PHP-Upload-Temp (<code>phpXXXX…</code>). ';
			echo 'Diese Texte erscheinen im Spiel nie; in Admin → Spielberichtsmeldungen <code>aktion</code> korrigieren oder löschen und mit richtigem Schlüssel neu importieren.';
			echo '<ul class="small" style="margin:8px 0 0;">';
			foreach ($mislabeled as $m) {
				echo '<li><code>' . escapeOutput((string) ($m['aktion'] ?? '')) . '</code> — ';
				echo (int) ($m['text_count'] ?? 0) . ' Text(e)</li>';
			}
			echo '</ul></div>';
		}

		echo '<h3>Aktionen – Abdeckung</h3>';
		echo '<table class="table table-striped table-bordered table-condensed">';
		echo '<thead><tr>';
		echo '<th>Aktion</th><th>Erwartung</th><th>Texte DB</th><th>Texte ausgelöst</th><th>Texte nie</th><th>Vorkommen</th><th>Im Code</th><th>Status</th>';
		echo '</tr></thead><tbody>';

		foreach ($rows as $row) {
			$status = (string) ($row['status'] ?? '');
			$cls = '';
			$label = 'OK';
			if ($status === 'no_db') {
				$cls = 'danger';
				$label = 'Keine DB-Texte';
			} elseif ($status === 'trigger_gap') {
				$cls = 'warning';
				$label = 'Triggerlücke prüfen';
			} elseif ($status === 'situational_not_seen') {
				$cls = 'muted';
				$label = 'Situativ – nicht gesehen';
			} elseif ($status === 'rare_not_seen') {
				$cls = 'muted';
				$label = 'Selten – nicht gesehen';
			} elseif ($status === 'legacy_not_seen') {
				$cls = 'muted';
				$label = 'Kompatibilität – spezifischer Nachfolger aktiv';
			} elseif ($status === 'partial') {
				$cls = 'info';
				$label = 'Teilweise';
			} elseif ($status === 'unknown_db') {
				$cls = 'muted';
				$label = 'Nur DB (unbekannt)';
			}
			echo '<tr class="' . ($cls ? 'text-' . $cls : '') . '">';
			echo '<td><code>' . escapeOutput((string) ($row['aktion'] ?? '')) . '</code></td>';
			echo '<td>' . escapeOutput((string) ($row['expectation'] ?? 'situationsabhängig')) . '</td>';
			echo '<td>' . (int) ($row['text_count'] ?? 0) . '</td>';
			echo '<td>' . (int) ($row['texts_used'] ?? 0) . '</td>';
			echo '<td>' . (int) ($row['texts_unused'] ?? 0) . '</td>';
			echo '<td>' . (int) ($row['occurrences'] ?? 0) . '</td>';
			echo '<td>' . (!empty($row['in_code']) ? 'ja' : '—') . '</td>';
			echo '<td>' . escapeOutput($label) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		if ($showUnusedList) {
			echo '<h3>Nicht ausgelöste Texte (nach Aktion)</h3>';
			echo '<p class="muted small">Nur Kategorien mit mindestens einem nie genutzten Text in der Stichprobe. Text-ID + Vorschau — zum Nachpflegen in Admin → Spielberichtsmeldungen.</p>';
			$shown = 0;
			foreach ($rows as $row) {
				$unused = isset($row['unused_texts']) && is_array($row['unused_texts']) ? $row['unused_texts'] : array();
				if (!count($unused)) {
					continue;
				}
				if ((int) ($row['text_count'] ?? 0) < 1) {
					continue;
				}
				$shown++;
				if ($shown > 80) {
					echo '<p class="text-muted">… weitere Kategorien ausgeblendet (Filter nutzen).</p>';
					break;
				}
				echo '<h4><code>' . escapeOutput((string) ($row['aktion'] ?? '')) . '</code> ';
				echo '<span class="muted">(' . count($unused) . ' nie ausgelöst)</span></h4>';
				echo '<ul class="small" style="max-height:200px;overflow:auto;margin-bottom:14px;">';
				foreach ($unused as $ut) {
					$tid = (int) ($ut['id'] ?? 0);
					$msg = trim((string) ($ut['nachricht'] ?? ''));
					echo '<li><strong>#' . $tid . '</strong>';
					if ($msg !== '') {
						echo ' — ' . escapeOutput($msg);
					}
					echo '</li>';
				}
				echo '</ul>';
			}
			if ($shown < 1) {
				echo '<p class="text-success">Alle Texte der gefilterten Aktionen wurden in der Stichprobe mindestens einmal genutzt.</p>';
			}
		}

		$noDb = isset($report['actions_no_db_texts']) && is_array($report['actions_no_db_texts']) ? $report['actions_no_db_texts'] : array();
		if (count($noDb)) {
			echo '<h3>Im Simulations-Code, aber ohne Eintrag in <code>spiel_text</code></h3>';
			echo '<p class="muted small">Diese Meldungen können nie erscheinen, bis mindestens ein Text angelegt ist (z. B. via Liveticker-Import oder Admin).</p>';
			echo '<ul class="small">';
			foreach ($noDb as $a) {
				echo '<li><code>' . escapeOutput((string) $a) . '</code></li>';
			}
			echo '</ul>';
		}
	}
}
