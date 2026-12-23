<?php
/**
 * Erklärbare Kader- und Bedarfsanalyse für KI-Vereine.
 *
 * Hauptpositionen zählen voll, Nebenpositionen nur anteilig. Dadurch ist ein
 * positionsfremder Notnagel keine vollwertige Doppelbesetzung.
 */
class AiTransferSquadAnalysisService {

	const POS_GROUPS = array(
		'T' => array('T'),
		'IV' => array('IV', 'SW'),
		'AV' => array('LV', 'RV'),
		'DM' => array('DM'),
		'ZM' => array('ZM'),
		'OM' => array('OM'),
		'FL' => array('LM', 'RM', 'LS', 'RS'),
		'STU' => array('MS'),
		// Rückwärtskompatibilität zu bestehenden Transferketten.
		'ABW' => array('IV', 'SW', 'LV', 'RV'),
		'MID' => array('DM', 'ZM', 'OM', 'LM', 'RM'),
	);

	const BASE_TARGETS = array(
		'T' => 2.0,
		'IV' => 4.0,
		'AV' => 4.0,
		'DM' => 2.0,
		'ZM' => 3.0,
		'OM' => 2.0,
		'FL' => 4.0,
		'STU' => 3.0,
	);

	public static function analyzeClub(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		$groups = array();
		foreach (self::BASE_TARGETS as $group => $target) {
			$groups[$group] = array(
				'coverage' => 0.0, 'available_coverage' => 0.0, 'primary' => 0,
				'strengths' => array(), 'ages' => array(), 'injured' => 0,
				'long_injured' => 0, 'suspended' => 0, 'low_freshness' => 0,
				'poor_form' => 0, 'expiring' => 0,
			);
		}

		$columns = self::_columns($db, 'spieler');
		$wanted = array('id', 'position_main', 'position_second', 'position_third', 'w_staerke', 'age',
			'verletzt', 'verletzt_spiele', 'gesperrt', 'gesperrt_cups', 'w_frische',
			'note_schnitt', 'vertrag_spiele', 'marktwert');
		$select = array();
		foreach ($wanted as $column) {
			if (isset($columns[$column])) $select[] = '`' . $column . '`';
		}
		$q = @$db->connection->query(
			"SELECT " . implode(',', $select) . " FROM `spieler`"
			. " WHERE status='1' AND verein_id=" . $clubId
		);

		$total = 0;
		$allAges = array();
		$players = array();
		while ($q && ($row = $q->fetch_array())) {
			$total++;
			$players[] = $row;
			if ((int) ($row['age'] ?? 0) > 0) $allAges[] = (int) $row['age'];
			$injured = (int) ($row['verletzt'] ?? 0) > 0;
			$injuryGames = max(0, (int) ($row['verletzt_spiele'] ?? ($injured ? 1 : 0)));
			$suspended = (int) ($row['gesperrt'] ?? 0) > 0 || (int) ($row['gesperrt_cups'] ?? 0) > 0;
			$positions = array(
				array((string) ($row['position_main'] ?? ''), 1.0),
				array((string) ($row['position_second'] ?? ''), 0.55),
				array((string) ($row['position_third'] ?? ''), 0.35),
			);
			$credited = array();
			foreach ($positions as $entry) {
				$group = self::_detailedGroup($entry[0]);
				if ($group === '' || isset($credited[$group])) continue;
				$credited[$group] = true;
				$weight = (float) $entry[1];
				$groups[$group]['coverage'] += $weight;
				$availability = $injuryGames >= 6 ? 0.0 : ($injured || $suspended ? 0.35 : 1.0);
				$groups[$group]['available_coverage'] += $weight * $availability;
				if ($weight >= 1.0) {
					$groups[$group]['primary']++;
					$groups[$group]['strengths'][] = (int) ($row['w_staerke'] ?? 0);
					$groups[$group]['ages'][] = (int) ($row['age'] ?? 0);
					if ($injured) $groups[$group]['injured']++;
					if ($injuryGames >= 6) $groups[$group]['long_injured']++;
					if ($suspended) $groups[$group]['suspended']++;
					if ((int) ($row['w_frische'] ?? 100) > 0 && (int) ($row['w_frische'] ?? 100) < 65) {
						$groups[$group]['low_freshness']++;
					}
					// Im OWS-Notensystem ist ein hoher Wert eine schwache Note.
					if ((float) ($row['note_schnitt'] ?? 0) >= 4.2) $groups[$group]['poor_form']++;
					if ((int) ($row['vertrag_spiele'] ?? 99) <= 1) $groups[$group]['expiring']++;
				}
			}
		}
		if ($q) $q->free();

		$competitionLoad = self::_competitionLoad($db, $clubId);
		$needs = array();
		foreach ($groups as $group => $data) {
			$target = self::BASE_TARGETS[$group];
			if ($competitionLoad >= 2 && in_array($group, array('AV', 'ZM', 'FL', 'STU'), true)) $target += 0.5;
			if ($competitionLoad >= 3 && in_array($group, array('IV', 'AV', 'ZM', 'FL', 'STU'), true)) $target += 0.5;
			$gap = round($target - (float) $data['available_coverage'], 2);
			$avgStrength = count($data['strengths'])
				? round(array_sum($data['strengths']) / count($data['strengths']), 1) : 0.0;
			$avgAge = count($data['ages']) ? round(array_sum($data['ages']) / count($data['ages']), 1) : 0.0;

			if (($group === 'T' && $data['available_coverage'] < 1.0) || $gap >= 2.0) {
				self::_addNeed($needs, $group, 'quantity', 100, 'emergency_depth',
					'Notfall: Position ist nicht einsatzfähig besetzt.', $data, $target, $avgStrength, $avgAge,
					$data['long_injured'] > 0 ? 'loan' : 'buy');
			} elseif ($gap >= 1.0) {
				self::_addNeed($needs, $group, 'quantity', 75, 'depth_shortage',
					'Dringender Bedarf: Kaderbreite liegt unter der Sollbesetzung.', $data, $target, $avgStrength, $avgAge,
					$data['long_injured'] > 0 ? 'loan' : 'buy_or_loan');
			} elseif ($gap >= 0.35 || ($competitionLoad >= 3 && $data['low_freshness'] > 0)) {
				self::_addNeed($needs, $group, 'rotation', 50, 'rotation_load',
					'Rotationsbedarf durch Kaderbreite, Frische und Mehrfachbelastung.', $data, $target, $avgStrength, $avgAge,
					'loan_or_buy');
			}

			if ($data['long_injured'] > 0) {
				$score = $data['available_coverage'] < $target - 1.0 ? 100 : 75;
				self::_addNeed($needs, $group, 'injury', $score, 'long_injury',
					'Langzeitverletzung erfordert eine zeitlich passende Ersatzlösung.', $data, $target, $avgStrength, $avgAge,
					'loan');
			}
			if ($data['poor_form'] >= 2 || ($avgStrength > 0 && $avgStrength < 55)) {
				self::_addNeed($needs, $group, 'performance', 50, 'weak_unit',
					'Die Positionsgruppe fällt sportlich gegenüber dem benötigten Niveau ab.', $data, $target, $avgStrength, $avgAge,
					'buy');
			}
			if ($data['expiring'] > 0 && $data['coverage'] <= $target + 0.5) {
				self::_addNeed($needs, $group, 'succession', 50, 'contract_risk',
					'Nachfolgeplanung wegen auslaufendem Vertrag und geringer Kaderreserve.', $data, $target, $avgStrength, $avgAge,
					'buy_or_loan');
			} elseif ($avgAge >= 29.5 && $data['primary'] > 0) {
				self::_addNeed($needs, $group, 'succession', 25, 'age_succession',
					'Langfristige altersbedingte Nachfolgeplanung.', $data, $target, $avgStrength, $avgAge,
					'buy');
			}
		}

		if ($total < AiTransferConfigService::minSquadSize()) {
			$thin = self::_thinnestGroup($groups);
			self::_addNeed($needs, $thin, 'quantity', 75, 'squad_too_small',
				'Gesamtkader ist für Rotation und Ausfälle zu klein.', $groups[$thin],
				self::BASE_TARGETS[$thin], 0, 0, 'buy_or_loan');
		}

		usort($needs, function($a, $b) {
			return (int) $b['priority_score'] - (int) $a['priority_score'];
		});
		return array(
			'needs' => $needs,
			'squad_count' => $total,
			'avg_age' => count($allAges) ? round(array_sum($allAges) / count($allAges), 2) : 0,
			'competition_load' => $competitionLoad,
			'position_analysis' => $groups,
		);
	}

	private static function _addNeed(array &$needs, $group, $type, $score, $reason, $label, array $data,
		$target, $avgStrength, $avgAge, $preferredType) {
		$key = $group . '|' . $type;
		$payload = array(
			'group' => $group,
			'need_type' => $type,
			'priority_score' => (int) $score,
			'priority' => $score >= 100 ? 1 : ($score >= 75 ? 2 : ($score >= 50 ? 3 : 4)),
			'reason' => $reason,
			'label' => $label,
			'preferred_transfer_type' => $preferredType,
			'context' => array(
				'target_depth' => (float) $target,
				'coverage' => round((float) $data['coverage'], 2),
				'available_coverage' => round((float) $data['available_coverage'], 2),
				'primary_players' => (int) $data['primary'],
				'average_strength' => (float) $avgStrength,
				'average_age' => (float) $avgAge,
				'injured' => (int) $data['injured'],
				'long_injured' => (int) $data['long_injured'],
				'suspended' => (int) $data['suspended'],
				'low_freshness' => (int) $data['low_freshness'],
				'poor_form' => (int) $data['poor_form'],
				'expiring_contracts' => (int) $data['expiring'],
			),
		);
		foreach ($needs as $index => $existing) {
			if (($existing['group'] . '|' . $existing['need_type']) !== $key) continue;
			if ((int) $existing['priority_score'] < (int) $score) $needs[$index] = $payload;
			return;
		}
		$needs[] = $payload;
	}

	private static function _competitionLoad(DbConnection $db, $clubId) {
		$from = getNowAsTimestamp() - 45 * 86400;
		$to = getNowAsTimestamp() + 90 * 86400;
		$q = @$db->connection->query(
			"SELECT COUNT(DISTINCT CONCAT(spieltyp,':',COALESCE(liga_id,0),':',COALESCE(pokalname,''))) AS competitions"
			. " FROM `spiel` WHERE (home_verein=" . (int) $clubId . " OR gast_verein=" . (int) $clubId . ")"
			. " AND datum BETWEEN " . (int) $from . " AND " . (int) $to
		);
		$row = $q ? $q->fetch_array() : null;
		if ($q) $q->free();
		return max(1, min(3, (int) ($row['competitions'] ?? 1)));
	}

	private static function _thinnestGroup(array $groups) {
		$best = 'STU';
		$ratio = PHP_FLOAT_MAX;
		foreach (self::BASE_TARGETS as $group => $target) {
			$current = (float) ($groups[$group]['available_coverage'] ?? 0);
			if ($current / max(1, $target) < $ratio) {
				$ratio = $current / max(1, $target);
				$best = $group;
			}
		}
		return $best;
	}

	private static function _columns(DbConnection $db, $table) {
		$out = array();
		$q = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "`");
		while ($q && ($row = $q->fetch_array())) $out[(string) $row['Field']] = true;
		if ($q) $q->free();
		return $out;
	}

	public static function positionGroupForMain($mainPosition) {
		return self::_detailedGroup((string) $mainPosition);
	}

	private static function _detailedGroup($position) {
		$position = strtoupper(trim((string) $position));
		if (($dot = strpos($position, '.')) !== false) $position = substr($position, 0, $dot);
		if ($position === 'T') return 'T';
		if (in_array($position, array('IV', 'SW'), true)) return 'IV';
		if (in_array($position, array('LV', 'RV'), true)) return 'AV';
		if ($position === 'DM') return 'DM';
		if ($position === 'ZM') return 'ZM';
		if ($position === 'OM') return 'OM';
		if (in_array($position, array('LM', 'RM', 'LS', 'RS'), true)) return 'FL';
		if ($position === 'MS') return 'STU';
		return '';
	}

	public static function mainPositionsForGroup($group) {
		$group = strtoupper((string) $group);
		return isset(self::POS_GROUPS[$group]) ? self::POS_GROUPS[$group] : array();
	}
}
