<?php
class AiTransferClubProfileService {

	const PHILOSOPHIES = array(
		'balanced' => 'Ausgewogen',
		'talent' => 'Talentförderer',
		'stars' => 'Starverein',
		'budget' => 'Budget / Ausbildung',
	);

	const RISK_LEVELS = array(
		'cautious' => 'Vorsichtig',
		'balanced' => 'Ausgeglichen',
		'aggressive' => 'Aggressiv',
	);

	const PERSONALITIES = array(
		'default' => 'Standard',
		'frugal' => 'Der Sparsame',
		'talent_scout' => 'Talentscout',
		'star_hunter' => 'Starjäger',
		'panic_buyer' => 'Panikkäufer',
		'club_romantic' => 'Vereinsromantiker',
	);

	public static function ensureProfile(DbConnection $db, $clubId) {
		AiTransferSchemaService::ensureSchema($db);
		$clubId = (int) $clubId;
		$r = $db->querySelect('*', 'ai_club_profiles', 'club_id = %d', $clubId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if ($row) {
			return $row;
		}
		$inferred = class_exists('AiTransferProfileInferenceService')
			? AiTransferProfileInferenceService::inferProfile($db, $clubId)
			: array(
				'philosophy' => self::_defaultPhilosophyForClub($db, $clubId),
				'risk_level' => 'balanced',
				'personality' => self::_defaultPersonalityForPhilosophy(self::_defaultPhilosophyForClub($db, $clubId)),
			);
		$philosophy = (string) ($inferred['philosophy'] ?? 'balanced');
		$riskLevel = (string) ($inferred['risk_level'] ?? 'balanced');
		$personality = (string) ($inferred['personality'] ?? 'default');
		$now = getNowAsTimestamp();
		$db->queryInsert(array(
			'club_id' => (string) $clubId,
			'philosophy' => $philosophy,
			'risk_level' => $riskLevel,
			'personality' => $personality,
			'ai_transfer_control' => '1',
			'last_analysis_ts' => '0',
			'last_action_ts' => '0',
			'updated_at' => (string) $now,
		), 'ai_club_profiles');
		return array(
			'club_id' => $clubId,
			'philosophy' => $philosophy,
			'risk_level' => $riskLevel,
			'personality' => $personality,
			'ai_transfer_control' => 1,
		);
	}

	public static function saveProfile(DbConnection $db, $clubId, $philosophy, $riskLevel, $personality, $aiControl = 1) {
		AiTransferSchemaService::ensureSchema($db);
		$clubId = (int) $clubId;
		self::ensureProfile($db, $clubId);
		$philosophy = self::normalizePhilosophy($philosophy);
		$riskLevel = self::normalizeRiskLevel($riskLevel);
		$personality = self::normalizePersonality($personality);
		$db->queryUpdate(array(
			'philosophy' => $philosophy,
			'risk_level' => $riskLevel,
			'personality' => $personality,
			'ai_transfer_control' => ((int) $aiControl === 1) ? '1' : '0',
			'updated_at' => (string) getNowAsTimestamp(),
		), 'ai_club_profiles', 'club_id = %d', $clubId);
	}

	public static function normalizePhilosophy($value) {
		$value = strtolower(trim((string) $value));
		return isset(self::PHILOSOPHIES[$value]) ? $value : 'balanced';
	}

	public static function normalizeRiskLevel($value) {
		$value = strtolower(trim((string) $value));
		return isset(self::RISK_LEVELS[$value]) ? $value : 'balanced';
	}

	public static function normalizePersonality($value) {
		$value = strtolower(trim((string) $value));
		return isset(self::PERSONALITIES[$value]) ? $value : 'default';
	}

	/**
	 * @return array{processed:int}
	 */
	public static function bulkInitMissingProfiles(DbConnection $db, $limit = 500) {
		$limit = max(1, min(2000, (int) $limit));
		$processed = 0;
		$q = @$db->connection->query(
			"SELECT V.id FROM verein AS V"
			. " LEFT JOIN ai_club_profiles AS P ON P.club_id = V.id"
			. " WHERE V.status = '1' AND V.nationalteam != '1' AND COALESCE(NULLIF(V.user_id_actual,0),V.user_id,0)=0"
			. " AND P.club_id IS NULL ORDER BY V.id ASC LIMIT " . $limit
		);
		if ($q) {
			while ($row = $q->fetch_array()) {
				$cid = (int) ($row['id'] ?? 0);
				if ($cid > 0) {
					self::ensureProfile($db, $cid);
					$processed++;
				}
			}
			$q->free();
		}
		return array('processed' => $processed);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function searchAiClubsForAdmin(DbConnection $db, $search = '', $limit = 40) {
		$limit = max(1, min(2000, (int) $limit));
		$search = trim((string) $search);
		$sql = "SELECT V.id, V.name, V.strength, V.finanz_budget, V.is_reserve, L.name AS liga_name,"
			. " P.philosophy, P.risk_level, P.personality, P.ai_transfer_control"
			. " FROM verein AS V"
			. " LEFT JOIN ai_club_profiles AS P ON P.club_id = V.id"
			. " LEFT JOIN liga AS L ON L.id = V.liga_id"
			. " WHERE V.status = '1' AND V.nationalteam != '1' AND COALESCE(NULLIF(V.user_id_actual,0),V.user_id,0)=0";
		if ($search !== '') {
			if (preg_match('/^\d+$/', $search)) {
				$sql .= ' AND V.id = ' . (int) $search;
			} else {
				$esc = @$db->connection->real_escape_string($search);
				$sql .= " AND V.name LIKE '%" . $esc . "%'";
			}
		}
		$sql .= ' ORDER BY V.name ASC LIMIT ' . $limit;
		$out = array();
		$q = @$db->connection->query($sql);
		if ($q) {
			while ($row = $q->fetch_array()) {
				$out[] = $row;
			}
			$q->free();
		}
		return $out;
	}

	/**
	 * Bid % modifier from personality/risk.
	 */
	public static function adjustBidPct(array $profile, $basePct) {
		$pct = (int) $basePct;
		$risk = (string) ($profile['risk_level'] ?? 'balanced');
		$pers = (string) ($profile['personality'] ?? 'default');
		if ($risk === 'cautious') {
			$pct -= 5;
		} elseif ($risk === 'aggressive') {
			$pct += 8;
		}
		if ($pers === 'panic_buyer') {
			$pct += 4;
		} elseif ($pers === 'frugal') {
			$pct -= 10;
		} elseif ($pers === 'star_hunter') {
			$pct += 7;
		} elseif ($pers === 'club_romantic') {
			$pct -= 3;
		}
		return max(50, min(200, $pct));
	}

	private static function _defaultPhilosophyForClub(DbConnection $db, $clubId) {
		$r = $db->querySelect('finanz_budget,liga_id', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		$budget = (int) ($row['finanz_budget'] ?? 0);
		if ($budget > 50000000) {
			return 'stars';
		}
		if ($budget < 3000000) {
			return 'budget';
		}
		return 'balanced';
	}

	private static function _defaultPersonalityForPhilosophy($philosophy) {
		if ($philosophy === 'budget') {
			return 'frugal';
		}
		if ($philosophy === 'stars') {
			return 'star_hunter';
		}
		if ($philosophy === 'talent') {
			return 'talent_scout';
		}
		return 'default';
	}

	/**
	 * @return array<int,int>
	 */
	public static function countAiClubIds(DbConnection $db) {
		$sql = "SELECT COUNT(*) AS c FROM verein AS V"
			. " LEFT JOIN ai_club_profiles AS P ON P.club_id = V.id"
			. " WHERE V.status = '1' AND V.nationalteam != '1' AND (V.is_reserve IS NULL OR V.is_reserve != 1)"
			. " AND COALESCE(NULLIF(V.user_id_actual,0),V.user_id,0)=0"
			. " AND (P.ai_transfer_control IS NULL OR P.ai_transfer_control = 1)";
		$q = @$db->connection->query($sql);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}

	public static function listAiClubIds(DbConnection $db, $limit = 10, $offsetClubId = 0, $offsetIndex = null) {
		$limit = max(1, min(50, (int) $limit));
		$offsetClubId = max(0, (int) $offsetClubId);
		$ids = array();
		$sql = "SELECT V.id FROM verein AS V"
			. " LEFT JOIN ai_club_profiles AS P ON P.club_id = V.id"
			. " WHERE V.status = '1' AND V.nationalteam != '1' AND (V.is_reserve IS NULL OR V.is_reserve != 1)"
			. " AND COALESCE(NULLIF(V.user_id_actual,0),V.user_id,0)=0"
			. " AND (P.ai_transfer_control IS NULL OR P.ai_transfer_control = 1)";
		if ($offsetIndex !== null) {
			$offsetIndex = max(0, (int) $offsetIndex);
			$sql .= " ORDER BY V.id ASC LIMIT " . $limit . " OFFSET " . $offsetIndex;
		} else {
			$sql .= " AND V.id > " . $offsetClubId
				. " ORDER BY V.id ASC LIMIT " . $limit;
		}
		$q = @$db->connection->query($sql);
		if ($q) {
			while ($row = $q->fetch_array()) {
				$ids[] = (int) ($row['id'] ?? 0);
			}
			$q->free();
		}
		return $ids;
	}
}
