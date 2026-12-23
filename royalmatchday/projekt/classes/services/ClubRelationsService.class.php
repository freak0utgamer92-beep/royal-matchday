<?php
/**
 * Partner clubs, derbies and fanclub base service (Phase 1).
 */
class ClubRelationsService {
	const T_REL = 'club_relation';
	const T_FAN = 'fanclub';

	const TYPE_PARTNER = 'partner';
	const TYPE_DERBY = 'derby';

	const STATUS_PENDING = 'pending';
	const STATUS_ACCEPTED = 'accepted';
	const STATUS_REJECTED = 'rejected';
	const STATUS_DISSOLVE_PENDING = 'dissolve_pending';

	const MAX_RELATIONS_PER_TYPE = 5;

	private static $_columnExistsCache = array();

	public static function ensureSchema(DbConnection $db) {

		if (ClubCultureService::ready($db)) return true;
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_REL . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`pair_key` varchar(32) NOT NULL,
				`club_a_id` int(10) NOT NULL,
				`club_b_id` int(10) NOT NULL,
				`relation_type` varchar(16) NOT NULL,
				`status` varchar(16) NOT NULL DEFAULT 'pending',
				`initiator_club_id` int(10) NOT NULL,
				`created_ts` int(11) NOT NULL,
				`updated_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_pair_type` (`pair_key`,`relation_type`),
				KEY `idx_rel_status_type` (`status`,`relation_type`),
				KEY `idx_rel_a` (`club_a_id`),
				KEY `idx_rel_b` (`club_b_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_FAN . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`club_id` int(10) NOT NULL,
				`creator_user_id` int(10) NOT NULL,
				`name` varchar(80) NOT NULL,
				`description` varchar(1000) NOT NULL,
				`logo` varchar(255) NOT NULL DEFAULT '',
				`members_count` smallint(5) unsigned NOT NULL DEFAULT 0,
				`created_ts` int(11) NOT NULL,
				`updated_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_fan_club` (`club_id`),
				KEY `idx_fan_creator` (`creator_user_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);

		self::ensureRelationColumns($db);
		self::ensureFanclubColumns($db);
		self::seedFanclubProfiles($db);
	}

	private static function columnExists(DbConnection $db, $table, $column) {
		$safeTable = str_replace('`', '', (string) $table);
		$safeColumn = $db->connection->real_escape_string((string) $column);
		$key = $safeTable . '.' . $safeColumn;
		if (array_key_exists($key, self::$_columnExistsCache)) {
			return (bool) self::$_columnExistsCache[$key];
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $safeTable . "` LIKE '" . $safeColumn . "'");
		$exists = false;
		if ($res) {
			$exists = ($res->num_rows > 0);
			$res->free();
		}
		self::$_columnExistsCache[$key] = $exists;
		return $exists;
	}

	private static function filterExistingColumns(DbConnection $db, $table, array $data) {
		$filtered = array();
		foreach ($data as $column => $value) {
			if (self::columnExists($db, $table, $column)) {
				$filtered[$column] = $value;
			}
		}
		return $filtered;
	}

	private static function ensureRelationColumns(DbConnection $db) {
		$columns = array(
			'relationship_score' => "ALTER TABLE `" . self::T_REL . "` ADD COLUMN `relationship_score` smallint(4) NOT NULL DEFAULT 0 AFTER `status`",
			'partnership_level' => "ALTER TABLE `" . self::T_REL . "` ADD COLUMN `partnership_level` varchar(32) NOT NULL DEFAULT 'contact' AFTER `relationship_score`",
			'derby_intensity' => "ALTER TABLE `" . self::T_REL . "` ADD COLUMN `derby_intensity` varchar(32) NOT NULL DEFAULT 'regional' AFTER `partnership_level`",
			'transfers_count' => "ALTER TABLE `" . self::T_REL . "` ADD COLUMN `transfers_count` int(10) NOT NULL DEFAULT 0 AFTER `derby_intensity`",
			'loans_count' => "ALTER TABLE `" . self::T_REL . "` ADD COLUMN `loans_count` int(10) NOT NULL DEFAULT 0 AFTER `transfers_count`",
			'friendlies_count' => "ALTER TABLE `" . self::T_REL . "` ADD COLUMN `friendlies_count` int(10) NOT NULL DEFAULT 0 AFTER `loans_count`",
			'partnership_since_season' => "ALTER TABLE `" . self::T_REL . "` ADD COLUMN `partnership_since_season` varchar(32) NOT NULL DEFAULT '' AFTER `friendlies_count`",
			'last_event_text' => "ALTER TABLE `" . self::T_REL . "` ADD COLUMN `last_event_text` varchar(255) NOT NULL DEFAULT '' AFTER `partnership_since_season`",
			'last_event_ts' => "ALTER TABLE `" . self::T_REL . "` ADD COLUMN `last_event_ts` int(11) NOT NULL DEFAULT 0 AFTER `last_event_text`",
		);
		foreach ($columns as $name => $sql) {
			$res = @$db->connection->query("SHOW COLUMNS FROM `" . self::T_REL . "` LIKE '" . $db->connection->real_escape_string($name) . "'");
			$exists = false;
			if ($res) {
				$exists = ($res->num_rows > 0);
				$res->free();
			}
			if (!$exists) {
				@$db->connection->query($sql);
			}
		}
	}

	private static function ensureFanclubColumns(DbConnection $db) {
		$columns = array(
			'founded_year' => "ALTER TABLE `" . self::T_FAN . "` ADD COLUMN `founded_year` smallint(4) NOT NULL DEFAULT 0 AFTER `name`",
			'location' => "ALTER TABLE `" . self::T_FAN . "` ADD COLUMN `location` varchar(120) NOT NULL DEFAULT '' AFTER `founded_year`",
			'loyalty' => "ALTER TABLE `" . self::T_FAN . "` ADD COLUMN `loyalty` tinyint(3) NOT NULL DEFAULT 75 AFTER `members_count`",
			'influence' => "ALTER TABLE `" . self::T_FAN . "` ADD COLUMN `influence` tinyint(3) NOT NULL DEFAULT 35 AFTER `loyalty`",
			'mood' => "ALTER TABLE `" . self::T_FAN . "` ADD COLUMN `mood` tinyint(3) NOT NULL DEFAULT 70 AFTER `influence`",
			'away_activity' => "ALTER TABLE `" . self::T_FAN . "` ADD COLUMN `away_activity` tinyint(3) NOT NULL DEFAULT 55 AFTER `mood`",
		);
		foreach ($columns as $name => $sql) {
			$res = @$db->connection->query("SHOW COLUMNS FROM `" . self::T_FAN . "` LIKE '" . $db->connection->real_escape_string($name) . "'");
			$exists = false;
			if ($res) {
				$exists = ($res->num_rows > 0);
				$res->free();
			}
			if (!$exists) {
				@$db->connection->query($sql);
			}
		}
	}

	private static function seedFanclubProfiles(DbConnection $db) {
		foreach (array('founded_year', 'location', 'loyalty', 'influence', 'mood', 'away_activity') as $column) {
			if (!self::columnExists($db, self::T_FAN, $column)) {
				return;
			}
		}
		$now = getNowAsTimestamp();
		@$db->connection->query(
			"UPDATE `" . self::T_FAN . "` AS F"
			. " LEFT JOIN verein AS V ON V.id = F.club_id"
			. " LEFT JOIN liga AS L ON L.id = V.liga_id"
			. " SET F.founded_year = IF(F.founded_year > 0, F.founded_year, IF(F.created_ts > 0, GREATEST(1970, YEAR(FROM_UNIXTIME(F.created_ts))), YEAR(CURDATE()))),"
			. " F.location = IF(F.location <> '', F.location, CONCAT(COALESCE(V.name,'Fanregion'), IF(COALESCE(L.land,'') <> '', CONCAT(', ', L.land), ''))),"
			. " F.members_count = IF(F.members_count > 0, F.members_count, 120 + (V.strength * 9)),"
			. " F.loyalty = IF(F.loyalty > 0, F.loyalty, LEAST(99, 68 + FLOOR(V.strength / 4))),"
			. " F.influence = IF(F.influence > 0, F.influence, LEAST(95, 25 + FLOOR(F.members_count / 120))),"
			. " F.mood = IF(F.mood > 0, F.mood, 70),"
			. " F.away_activity = IF(F.away_activity > 0, F.away_activity, LEAST(95, 45 + FLOOR(V.strength / 3))),"
			. " F.updated_ts = IF(F.updated_ts > 0, F.updated_ts, " . (int) $now . ")"
			. " WHERE F.club_id > 0"
		);
	}

	public static function normalizeType($type) {
		$type = strtolower(trim((string) $type));
		return ($type === self::TYPE_DERBY) ? self::TYPE_DERBY : self::TYPE_PARTNER;
	}

	public static function proposeRelation(WebSoccer $websoccer, DbConnection $db, $initiatorClubId, $targetClubId, $type, string $cooperation='sport') {
		self::ensureSchema($db);
		$initiatorClubId = (int) $initiatorClubId;
		$targetClubId = (int) $targetClubId;
		$type = self::normalizeType($type);
		$culture=ClubCultureService::ready($db);
		if (!isset(ClubCultureService::COOPERATION[$cooperation])) throw new RuntimeException('Wähle eine gültige Kooperationsform.');
		if ($initiatorClubId < 1 || $targetClubId < 1 || $initiatorClubId === $targetClubId) {
			throw new Exception(getMessage('clubrelations_err_invalid_club'));
		}
		if (!self::clubHasManager($db, $targetClubId)) {
			throw new Exception(getMessage('clubrelations_err_target_no_manager'));
		}
		if ($culture) {
			$clubs=FanCenterService::query($db,"SELECT id,COALESCE(NULLIF(user_id,0),user_id_actual) manager FROM verein
				WHERE id IN (?,?) AND status=1 AND nationalteam='0' AND is_reserve=0 AND team_type='first' ORDER BY id FOR UPDATE",
				[$initiatorClubId,$targetClubId]);
			if (count($clubs)!==2 || !(int)$clubs[0]['manager'] || !(int)$clubs[1]['manager'] || $clubs[0]['manager']===$clubs[1]['manager']) {
				throw new RuntimeException('Eine Anfrage setzt zwei verschiedene menschliche Manager voraus.');
			}
		}
		if (self::countAcceptedForClubType($db, $initiatorClubId, $type) >= self::MAX_RELATIONS_PER_TYPE) {
			throw new Exception(getMessage('clubrelations_err_max_reached'));
		}

		list($a, $b, $pairKey) = self::pairData($initiatorClubId, $targetClubId);
		$r = $db->querySelect('*', self::T_REL, "pair_key = '%s' AND relation_type = '%s'", array($pairKey, $type), 1);
		$existing = $r->fetch_array();
		$r->free();
		$now = getNowAsTimestamp();

		if ($existing) {
			$status = (string) ($existing['status'] ?? '');
			if ($status === self::STATUS_ACCEPTED) {
				throw new Exception(getMessage('clubrelations_err_exists'));
			}
			if ($status === self::STATUS_PENDING || $status === self::STATUS_DISSOLVE_PENDING) {
				throw new Exception(getMessage('clubrelations_err_pending_exists'));
			}
			$db->queryUpdate(
				array_merge(
					array(
						'status' => self::STATUS_PENDING,
						'initiator_club_id' => $initiatorClubId,
						'updated_ts' => $now
					),
					self::filterExistingColumns($db, self::T_REL, self::defaultRelationMeta($type, $initiatorClubId, $targetClubId, false)),
					$culture?['cooperation_kind'=>$cooperation,'accepted_ts'=>null,'culture_strength'=>null]:[]
				),
				self::T_REL,
				'id = %d',
				(int) $existing['id']
			);
			return;
		}

		$db->queryInsert(
			array(
				'pair_key' => $pairKey,
				'club_a_id' => $a,
				'club_b_id' => $b,
				'relation_type' => $type,
				'status' => self::STATUS_PENDING,
				'initiator_club_id' => $initiatorClubId,
				'created_ts' => $now,
				'updated_ts' => $now,
			) + self::filterExistingColumns($db, self::T_REL, self::defaultRelationMeta($type, $initiatorClubId, $targetClubId, false))
				+ ($culture?['cooperation_kind'=>$cooperation]:[]),
			self::T_REL
		);
	}

	public static function respondRelation(DbConnection $db, $relationId, $responderClubId, $decision) {
		self::ensureSchema($db);
		$relationId = (int) $relationId;
		$responderClubId = (int) $responderClubId;
		$decision = strtolower(trim((string) $decision));
		$culture=ClubCultureService::ready($db);
		if ($relationId < 1 || $responderClubId < 1) {
			throw new Exception(getMessage('clubrelations_err_invalid_request'));
		}
		$r = $db->querySelect('*', self::T_REL, 'id = %d', $relationId, 1);
		$row = $r->fetch_array();
		$r->free();
		$currentStatus = (string) ($row['status'] ?? '');
		if (!$row || !in_array($currentStatus, array(self::STATUS_PENDING, self::STATUS_DISSOLVE_PENDING), true)) {
			throw new Exception(getMessage('clubrelations_err_invalid_request'));
		}
		$initClub = (int) ($row['initiator_club_id'] ?? 0);
		$clubA = (int) ($row['club_a_id'] ?? 0);
		$clubB = (int) ($row['club_b_id'] ?? 0);
		if ($culture) {
			$clubs=FanCenterService::query($db,'SELECT id,COALESCE(NULLIF(user_id,0),user_id_actual) manager FROM verein WHERE id IN (?,?) ORDER BY id FOR UPDATE',[$clubA,$clubB]);
			$locked=FanCenterService::query($db,'SELECT status,initiator_club_id FROM club_relation WHERE id=? FOR UPDATE',[$relationId])[0]??[];
			if (($locked['status']??null)!==$currentStatus || (int)($locked['initiator_club_id']??0)!==$initClub) throw new RuntimeException('Diese Anfrage wurde bereits bearbeitet.');
			if ($decision==='accept' && $currentStatus===self::STATUS_PENDING &&
				(count($clubs)!==2 || !(int)$clubs[0]['manager'] || !(int)$clubs[1]['manager'] || $clubs[0]['manager']===$clubs[1]['manager'])) {
				throw new RuntimeException('Beide Vereine brauchen weiterhin verschiedene menschliche Manager.');
			}
		}
		$targetClub = ($initClub === $clubA) ? $clubB : $clubA;
		if ($responderClubId !== $targetClub) {
			throw new Exception(getMessage('clubrelations_err_not_allowed'));
		}

		$type = self::normalizeType((string) ($row['relation_type'] ?? self::TYPE_PARTNER));
		if ($currentStatus === self::STATUS_DISSOLVE_PENDING) {
			if ($decision === 'accept') {
				if ($culture) {
					$db->queryUpdate(['status'=>'ended','updated_ts'=>getNowAsTimestamp()],self::T_REL,'id=%d',$relationId);
					foreach ([$clubA,$clubB] as $side) ClubCultureService::record($db,$side,'end:'.$relationId.':'.$row['updated_ts'],'partner',$relationId,getNowAsTimestamp(),'Vereinbarung einvernehmlich beendet.');
				} else $db->queryDelete(self::T_REL, 'id = %d', $relationId);
			} else {
				$db->queryUpdate(
					array('status' => self::STATUS_ACCEPTED, 'updated_ts' => getNowAsTimestamp()),
					self::T_REL,
					'id = %d',
					$relationId
				);
			}
			return;
		}

		if ($decision === 'accept') {
			if (self::countAcceptedForClubType($db, $responderClubId, $type) >= self::MAX_RELATIONS_PER_TYPE) {
				throw new Exception(getMessage('clubrelations_err_max_reached'));
			}
			if (self::countAcceptedForClubType($db, $initClub, $type) >= self::MAX_RELATIONS_PER_TYPE) {
				throw new Exception(getMessage('clubrelations_err_other_max_reached'));
			}
			$status = self::STATUS_ACCEPTED;
		} else {
			$status = self::STATUS_REJECTED;
		}
		$db->queryUpdate(
			array_merge(
				array('status' => $status, 'updated_ts' => getNowAsTimestamp()),
				($status === self::STATUS_ACCEPTED ? self::filterExistingColumns($db, self::T_REL, self::defaultRelationMeta($type, $clubA, $clubB, true)) : array()),
				($culture && $status===self::STATUS_ACCEPTED)?['accepted_ts'=>getNowAsTimestamp(),'culture_strength'=>$type===self::TYPE_PARTNER?40:58]:[]
			),
			self::T_REL,
			'id = %d',
			$relationId
		);
		if ($culture) {
			$summary=$status===self::STATUS_ACCEPTED?'Vereinsanfrage angenommen.':'Vereinsanfrage abgelehnt.';
			foreach ([$clubA,$clubB] as $side) ClubCultureService::record($db,$side,'response:'.$relationId.':'.$row['updated_ts'],
				$type===self::TYPE_PARTNER?'partner':'rivalry',$relationId,getNowAsTimestamp(),$summary,
				$status===self::STATUS_ACCEPTED?($type===self::TYPE_PARTNER?40:58):null);
			$recipient=(int)(FanCenterService::query($db,'SELECT COALESCE(NULLIF(user_id,0),user_id_actual) recipient FROM verein WHERE id=?',[$initClub])[0]['recipient']??0);
			MessagesDataService::createManagerInboxMessage($db,$recipient,$initClub,'Vereinsbeziehungen',$summary,
				self::getClubName($db,$targetClub).' hat deine Anfrage bearbeitet.',
				['category'=>'board','actions'=>[['label'=>'Vereinsbeziehungen öffnen','page'=>'club-relations','query'=>$status===self::STATUS_ACCEPTED
					? 'tab='.($type===self::TYPE_PARTNER?'partners':'derbies').'&relation='.$relationId : 'tab=history']]]);
		}
	}

	public static function requestDissolution(DbConnection $db, $relationId, $requesterClubId) {
		self::ensureSchema($db);
		$relationId = (int) $relationId;
		$requesterClubId = (int) $requesterClubId;
		if ($relationId < 1 || $requesterClubId < 1) {
			throw new Exception(getMessage('clubrelations_err_invalid_request'));
		}
		$r = $db->querySelect('*', self::T_REL, 'id = %d', $relationId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row || (string) ($row['status'] ?? '') !== self::STATUS_ACCEPTED) {
			throw new Exception(getMessage('clubrelations_err_invalid_request'));
		}
		if (isset($row['rivalry_origin']) && $row['rivalry_origin']!=='agreed') {
			throw new RuntimeException('Diese Rivalität entsteht aus der Vereinshistorie.');
		}
		$clubA = (int) ($row['club_a_id'] ?? 0);
		$clubB = (int) ($row['club_b_id'] ?? 0);
		if ($requesterClubId !== $clubA && $requesterClubId !== $clubB) {
			throw new Exception(getMessage('clubrelations_err_not_allowed'));
		}
		$db->queryUpdate(
			array(
				'status' => self::STATUS_DISSOLVE_PENDING,
				'initiator_club_id' => $requesterClubId,
				'updated_ts' => getNowAsTimestamp()
			),
			self::T_REL,
			"id = %d AND status='accepted'",
			$relationId
		);
	}

	public static function createFanclub(DbConnection $db, $clubId, $userId, $name, $description, $membersCount) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		$userId = (int) $userId;
		$name = trim((string) $name);
		$description = trim((string) $description);
		$membersCount = self::initialFanclubMembers($db, $clubId);
		if ($clubId < 1 || $userId < 1 || strlen($name) < 3) {
			throw new Exception(getMessage('clubrelations_fanclub_err_invalid'));
		}
		$exists = $db->querySelect('id,members_count', self::T_FAN, 'club_id = %d AND creator_user_id = %d', array($clubId, $userId), 1);
		$row = $exists->fetch_array();
		$exists->free();
		$now = getNowAsTimestamp();
		if ($row) {
			$db->queryUpdate(
				array(
					'name' => $name,
					'description' => $description,
					'members_count' => max((int) ($row['members_count'] ?? 0), $membersCount),
					'updated_ts' => $now
				),
				self::T_FAN,
				'id = %d',
				(int) $row['id']
			);
			return (int) $row['id'];
		}
		$insert = array(
			'club_id' => $clubId,
			'creator_user_id' => $userId,
			'name' => $name,
			'description' => $description,
			'members_count' => $membersCount,
			'created_ts' => $now,
			'updated_ts' => $now,
		) + self::filterExistingColumns($db, self::T_FAN, array(
			'founded_year' => (int) date('Y'),
			'location' => self::defaultFanclubLocation($db, $clubId),
			'loyalty' => (string) mt_rand(72, 92),
			'influence' => (string) min(95, 20 + (int) floor($membersCount / 90)),
			'mood' => (string) mt_rand(66, 86),
			'away_activity' => (string) mt_rand(42, 82),
		));
		$db->queryInsert(
			$insert,
			self::T_FAN
		);
		return (int) $db->getLastInsertedId();
	}

	public static function getOverviewForClub(WebSoccer $websoccer, DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		$out = array(
			'partners' => array(),
			'derbies' => array(),
			'relationships' => array(),
			'incoming' => array(),
			'outgoing' => array(),
			'fanclubs' => array(),
			'messages' => array(),
			'history' => array(),
			'summary' => array(),
		);
		if ($clubId < 1) {
			return $out;
		}

		$rows = self::getRelationsRaw($db, $clubId);
		foreach ($rows as $r) {
			$type = self::normalizeType((string) $r['relation_type']);
			$isIncoming = ((int) $r['initiator_club_id'] !== $clubId);
			$rel = self::decorateRelationRow($websoccer, $db, $clubId, $r);
			if (in_array($r['status'],[self::STATUS_ACCEPTED,self::STATUS_DISSOLVE_PENDING],true)) {
				$out['relationships'][] = $rel;
				if ($type === self::TYPE_DERBY) {
					$out['derbies'][] = $rel;
				} else {
					$out['partners'][] = $rel;
				}
			}
			if (in_array($r['status'],[self::STATUS_PENDING,self::STATUS_DISSOLVE_PENDING],true)) {
				$rel['request_kind'] = ((string) $r['status'] === self::STATUS_DISSOLVE_PENDING) ? 'dissolve' : 'create';
				if ($isIncoming) {
					$out['incoming'][] = $rel;
				} else {
					$out['outgoing'][] = $rel;
				}
			}
		}
		$out['fanclubs'] = self::getFanclubsForClub($db, $clubId);
		$out['messages'] = self::getRelationshipMessages($db, $clubId, 6);
		$out['history'] = self::buildHistoryRows($db, $clubId, $out);
		$out['summary'] = self::buildOverviewSummary($out);
		return $out;
	}

	private const CLUB_DIRECTORY = "FROM verein V INNER JOIN liga L ON L.id=V.liga_id
		WHERE V.id<>? AND V.status=1 AND V.nationalteam='0' AND V.team_type='first'
		AND COALESCE(V.is_reserve,0)=0 AND COALESCE(V.parent_club_id,0)=0 AND COALESCE(L.is_reserve,0)=0";

	public static function getClubSuggestions(DbConnection $db,int $clubId,int $limit=100,string $country='',int $leagueId=0,string $search=''): array {
		if ($clubId<1) return [];
		$limit=max(1,min(250,$limit));
		$target=self::managerIdExpression($db,'V');
		$own=self::managerIdExpression($db,'C');
		$where=self::CLUB_DIRECTORY.' AND '.LeagueVisibilityService::publicLeagueWhere('L');
		$params=[$clubId,$clubId];
		if ($country!=='') { $where.=' AND L.land=?'; $params[]=$country; }
		if ($leagueId>0) { $where.=' AND L.id=?'; $params[]=$leagueId; }
		if ($search!=='') { $where.=' AND LOCATE(?,V.name)>0'; $params[]=$search; }
		return FanCenterService::query($db,"SELECT V.id team_id,V.name team_name,L.name league_name,L.land country_name,
			($target>0 AND $target<>(SELECT $own FROM verein C WHERE C.id=?)) can_request,
			($target>0) has_manager $where ORDER BY can_request DESC,V.name,V.id LIMIT $limit",$params);
	}

	private static function managerIdExpression(DbConnection $db,string $alias): string {
		return self::columnExists($db,'verein','user_id_actual')?
			"COALESCE(NULLIF($alias.user_id,0),$alias.user_id_actual,0)":"COALESCE($alias.user_id,0)";
	}

	public static function getSuggestionFilterMeta(DbConnection $db,int $clubId): array {
		if ($clubId<1) return ['countries'=>[],'leagues'=>[]];
		$where=self::CLUB_DIRECTORY.' AND '.LeagueVisibilityService::publicLeagueWhere('L');
		$leagues=FanCenterService::query($db,"SELECT DISTINCT L.id league_id,L.name league_name,L.land country_name
			$where ORDER BY L.land,L.name,L.id",[$clubId]);
		$countries=array_values(array_unique(array_filter(array_column($leagues,'country_name'))));
		return compact('countries','leagues');
	}
	public static function getFanclubsForClub(DbConnection $db, $clubId, bool $includeDissolved=false) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return array();
		}
		$rows = array();
		$from = self::T_FAN . ' AS F LEFT JOIN `user` AS U ON U.id = F.creator_user_id';
		$select = array(
			'F.id' => 'id',
			'F.name' => 'name',
			'F.description' => 'description',
			'F.members_count' => 'members_count',
			'F.logo' => 'logo',
			'F.created_ts' => 'created_ts',
			'U.nick' => 'creator_nick',
		);
		foreach (array('founded_year', 'location', 'loyalty', 'influence', 'mood', 'away_activity') as $column) {
			if (self::columnExists($db, self::T_FAN, $column)) {
				$select['F.' . $column] = $column;
			}
		}
		$culture = ClubCultureService::ready($db);
		if ($culture) {
			foreach (['culture_country','culture_kind','culture_focus','culture_origin','culture_status','recognized_at'] as $column) $select['F.'.$column]=$column;
		}
		$active = $culture && !$includeDissolved ? " AND F.culture_status<>'dissolved'" : '';
		$res = $db->querySelect(
			$select,
			$from,
			"F.club_id = %d$active ORDER BY F.members_count DESC, F.created_ts DESC",
			$clubId,
			500
		);
		while ($row = $res->fetch_array()) {
			if (!isset($row['founded_year'])) {
				$row['founded_year'] = ((int) ($row['created_ts'] ?? 0) > 0) ? (int) date('Y', (int) $row['created_ts']) : (int) date('Y');
			}
			if (!isset($row['location']) || trim((string) $row['location']) === '') {
				$row['location'] = self::defaultFanclubLocation($db, $clubId);
			}
			if (!isset($row['loyalty'])) {
				$row['loyalty'] = 75;
			}
			if (!isset($row['influence'])) {
				$row['influence'] = min(95, 20 + (int) floor(((int) ($row['members_count'] ?? 0)) / 90));
			}
			if (!isset($row['mood'])) {
				$row['mood'] = 70;
			}
			if (!isset($row['away_activity'])) {
				$row['away_activity'] = 55;
			}
			$row['influence_label'] = self::getInfluenceLabel((int) ($row['influence'] ?? 0));
			$row['mood_label'] = self::getMoodLabel((int) ($row['mood'] ?? 0));
			$row['away_activity_label'] = self::getAwayActivityLabel((int) ($row['away_activity'] ?? 0));
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function getAllRelationsAdmin(DbConnection $db, $limit = 500) {
		self::ensureSchema($db);
		$limit = max(10, min(2000, (int) $limit));
		$from = self::T_REL . ' AS R'
			. ' INNER JOIN verein AS A ON A.id = R.club_a_id'
			. ' INNER JOIN verein AS B ON B.id = R.club_b_id'
			. ' LEFT JOIN verein AS I ON I.id = R.initiator_club_id';
		$res = $db->querySelect(
			'R.*, A.name AS club_a_name, B.name AS club_b_name, I.name AS initiator_name',
			$from,
			'1=1 ORDER BY R.updated_ts DESC, R.id DESC',
			array(),
			$limit
		);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function getAllFanclubsAdmin(DbConnection $db, $limit = 500) {
		self::ensureSchema($db);
		$limit = max(10, min(2000, (int) $limit));
		$from = self::T_FAN . ' AS F INNER JOIN verein AS C ON C.id = F.club_id LEFT JOIN `user` AS U ON U.id = F.creator_user_id';
		$res = $db->querySelect(
			'F.*, C.name AS club_name, U.nick AS creator_nick',
			$from,
			'1=1 ORDER BY F.members_count DESC, F.updated_ts DESC',
			array(),
			$limit
		);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function deleteRelation(DbConnection $db, $id) {
		$db->queryDelete(self::T_REL, 'id = %d', (int) $id);
	}

	public static function deleteFanclub(DbConnection $db, $id) {
		$db->queryDelete(self::T_FAN, 'id = %d', (int) $id);
	}

	public static function isAcceptedDerbyBetween(DbConnection $db, $clubAId, $clubBId) {
		$clubAId = (int) $clubAId;
		$clubBId = (int) $clubBId;
		if ($clubAId < 1 || $clubBId < 1 || $clubAId === $clubBId) {
			return false;
		}
		list($a, $b, $pairKey) = self::pairData($clubAId, $clubBId);
		$active=ClubCultureService::ready($db)?" AND (rivalry_origin<>'dynamic' OR culture_strength>=30)":'';
		$res = $db->querySelect(
			'id',
			self::T_REL,
			"pair_key = '%s' AND relation_type = '%s' AND status IN ('accepted','dissolve_pending')$active",
			array($pairKey, self::TYPE_DERBY),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return (bool) $row;
	}

	private static function getRelationsRaw(DbConnection $db, $clubId) {
		$rows = array();
		$res = $db->querySelect('*', self::T_REL, '(club_a_id = %d OR club_b_id = %d) ORDER BY updated_ts DESC', array($clubId, $clubId), 500);
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	private static function decorateRelationRow(WebSoccer $websoccer, DbConnection $db, $clubId, array $row) {
		$clubA = (int) ($row['club_a_id'] ?? 0);
		$clubB = (int) ($row['club_b_id'] ?? 0);
		$otherClubId = ($clubA === (int) $clubId) ? $clubB : $clubA;
		$otherName = self::getClubName($db, $otherClubId);
		$type = self::normalizeType((string) ($row['relation_type'] ?? self::TYPE_PARTNER));
		$item = $row;
		$item['other_club_id'] = $otherClubId;
		$item['other_club_name'] = $otherName;
		$item['other_club_logo'] = self::getClubLogo($db, $otherClubId);
		$item['relationship_score'] = max(-100, min(100, (int) ($row['relationship_score'] ?? 0)));
		$item['relationship_label'] = self::getRelationshipLabel((int) $item['relationship_score']);
		$item['relationship_class'] = self::getRelationshipClass((int) $item['relationship_score']);
		$item['partnership_level_label'] = self::getPartnershipLevelLabel((string) ($row['partnership_level'] ?? 'contact'));
		$item['derby_intensity_label'] = self::getDerbyIntensityLabel((string) ($row['derby_intensity'] ?? 'regional'));

		if ($type === self::TYPE_DERBY) {
			$h2h = self::getHeadToHead($db, $clubId, $otherClubId);
			$item['h2h_wins'] = $h2h['wins'];
			$item['h2h_draws'] = $h2h['draws'];
			$item['h2h_losses'] = $h2h['losses'];
			$item['status_label'] = self::getDerbyStatusLabel($db, $clubId, $otherClubId, $h2h);
			$item['last_match_label'] = self::getLastMatchLabel($db, $clubId, $otherClubId);
		} else {
			$item['status_label'] = self::getPartnerStatusLabel($db, $clubId, $otherClubId);
			$activity = self::getPartnerActivity($db, $clubId, $otherClubId);
			$item['transfers_count'] = max((int) ($item['transfers_count'] ?? 0), (int) $activity['transfers']);
			$item['loans_count'] = max((int) ($item['loans_count'] ?? 0), (int) $activity['loans']);
			$item['friendlies_count'] = max((int) ($item['friendlies_count'] ?? 0), (int) $activity['friendlies']);
		}
		return $item;
	}

	private static function getClubName(DbConnection $db, $clubId) {
		$r = $db->querySelect('name', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $r->fetch_array();
		$r->free();
		return (string) ($row['name'] ?? ('#' . (int) $clubId));
	}

	private static function getClubLogo(DbConnection $db, $clubId) {
		$r = $db->querySelect('bild', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $r->fetch_array();
		$r->free();
		return (string) ($row['bild'] ?? '');
	}

	private static function managedClubSqlCondition(DbConnection $db, $alias) {
		$alias = preg_replace('/[^A-Za-z0-9_]/', '', (string) $alias);
		$prefix = $alias !== '' ? $alias . '.' : '';
		if (self::columnExists($db, 'verein', 'user_id_actual')) {
			return "(COALESCE(" . $prefix . "user_id, 0) > 0 OR COALESCE(" . $prefix . "user_id_actual, 0) > 0)";
		}
		return "COALESCE(" . $prefix . "user_id, 0) > 0";
	}

	private static function clubHasManager(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return false;
		}
		$where = 'id = %d AND ' . self::managedClubSqlCondition($db, '');
		$r = $db->querySelect('id', 'verein', $where, $clubId, 1);
		$row = $r->fetch_array();
		$r->free();
		return (bool) $row;
	}

	private static function countAcceptedForClubType(DbConnection $db, $clubId, $type) {
		$r = $db->querySelect(
			'COUNT(*) AS hits',
			self::T_REL,
			"(club_a_id = %d OR club_b_id = %d) AND relation_type = '%s' AND status IN ('accepted','dissolve_pending')",
			array((int) $clubId, (int) $clubId, (string) $type),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['hits'] ?? 0);
	}

	private static function pairData($club1, $club2) {
		$a = min((int) $club1, (int) $club2);
		$b = max((int) $club1, (int) $club2);
		return array($a, $b, $a . ':' . $b);
	}

	private static function getHeadToHead(DbConnection $db, $clubId, $otherClubId) {
		$clubId = (int) $clubId;
		$otherClubId = (int) $otherClubId;
		$wins = 0;
		$draws = 0;
		$losses = 0;
		$visible=ClubCultureService::publishedCondition($db,'spiel');
		$res = $db->querySelect(
			'home_verein, gast_verein, home_tore, gast_tore',
			'spiel',
			"berechnet = '1' $visible AND ((home_verein = %d AND gast_verein = %d) OR (home_verein = %d AND gast_verein = %d))",
			array($clubId, $otherClubId, $otherClubId, $clubId),
			2000
		);
		while ($m = $res->fetch_array()) {
			$home = (int) ($m['home_verein'] ?? 0);
			$hg = (int) ($m['home_tore'] ?? 0);
			$gg = (int) ($m['gast_tore'] ?? 0);
			$myGoals = ($home === $clubId) ? $hg : $gg;
			$oppGoals = ($home === $clubId) ? $gg : $hg;
			if ($myGoals > $oppGoals) {
				$wins++;
			} elseif ($myGoals < $oppGoals) {
				$losses++;
			} else {
				$draws++;
			}
		}
		$res->free();
		return array('wins' => $wins, 'draws' => $draws, 'losses' => $losses, 'total' => ($wins + $draws + $losses));
	}

	private static function getClubSuccessScore(DbConnection $db, $clubId) {
		$r = $db->querySelect('COUNT(*) AS hits', 'saison', 'platz_1_id = %d', (int) $clubId, 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['hits'] ?? 0);
	}

	private static function getDerbyStatusLabel(DbConnection $db, $clubId, $otherClubId, array $h2h) {
		$total = (int) ($h2h['total'] ?? 0);
		$diff = abs((int) ($h2h['wins'] ?? 0) - (int) ($h2h['losses'] ?? 0));
		$successDiff = abs(self::getClubSuccessScore($db, $clubId) - self::getClubSuccessScore($db, $otherClubId));
		$score = 0;
		if ($total >= 6) $score += 1;
		if ($total >= 12) $score += 1;
		if ($diff >= 3) $score += 1;
		if ($successDiff >= 3) $score += 1;
		if ($score >= 3) {
			return getMessage('clubrelations_derby_status_strong');
		}
		if ($score >= 2) {
			return getMessage('clubrelations_derby_status_normal');
		}
		return getMessage('clubrelations_derby_status_light');
	}

	private static function getPartnerStatusLabel(DbConnection $db, $clubId, $otherClubId) {
		$transferCount = 0;
		$loanCount = 0;
		$r = $db->querySelect(
			'COUNT(*) AS hits',
			'transfer',
			'((seller_club_id = %d AND buyer_club_id = %d) OR (seller_club_id = %d AND buyer_club_id = %d)) AND datum >= %d',
			array((int) $clubId, (int) $otherClubId, (int) $otherClubId, (int) $clubId, getNowAsTimestamp() - (3600 * 24 * 365 * 2)),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		$transferCount = (int) ($row['hits'] ?? 0);

		$r = $db->querySelect(
			'COUNT(*) AS hits',
			'player_loan_contract',
			'((lender_team_id = %d AND borrower_team_id = %d) OR (lender_team_id = %d AND borrower_team_id = %d))',
			array((int) $clubId, (int) $otherClubId, (int) $otherClubId, (int) $clubId),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		$loanCount = (int) ($row['hits'] ?? 0);

		$points = ($transferCount * 8) + ($loanCount * 12);
		if ($points >= 60) {
			return getMessage('clubrelations_partner_status_good');
		}
		if ($points >= 25) {
			return getMessage('clubrelations_partner_status_neutral');
		}
		return getMessage('clubrelations_partner_status_tense');
	}

	private static function defaultRelationMeta($type, $clubAId, $clubBId, $accepted) {
		$type = self::normalizeType($type);
		$score = ($type === self::TYPE_DERBY) ? -62 : 28;
		if ($accepted) {
			$score = ($type === self::TYPE_DERBY) ? -72 : 42;
		}
		return array(
			'relationship_score' => (string) $score,
			'partnership_level' => ($type === self::TYPE_PARTNER ? ($accepted ? 'cooperation' : 'contact') : ''),
			'derby_intensity' => ($type === self::TYPE_DERBY ? 'regional' : ''),
			'partnership_since_season' => ($type === self::TYPE_PARTNER && $accepted) ? self::getCurrentSeasonLabel() : '',
			'last_event_text' => $accepted
				? (($type === self::TYPE_DERBY) ? 'Rivalität offiziell bestätigt.' : 'Partnerschaft offiziell bestätigt.')
				: (($type === self::TYPE_DERBY) ? 'Derby-Anfrage erstellt.' : 'Partnerschaftsanfrage erstellt.'),
			'last_event_ts' => (string) getNowAsTimestamp(),
		);
	}

	private static function getCurrentSeasonLabel() {
		$year = (int) date('Y');
		return 'Saison ' . $year . '/' . substr((string) ($year + 1), -2);
	}

	private static function initialFanclubMembers(DbConnection $db, $clubId) {
		$res = $db->querySelect('strength, st_spiele', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		$strength = (int) ($row['strength'] ?? 50);
		$matches = (int) ($row['st_spiele'] ?? 0);
		return max(80, min(8500, 120 + ($strength * 8) + ($matches * 12) + mt_rand(0, 160)));
	}

	private static function defaultFanclubLocation(DbConnection $db, $clubId) {
		$res = $db->querySelect('V.name AS club_name, L.land AS country_name', 'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id', 'V.id = %d', (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		$club = trim((string) ($row['club_name'] ?? ''));
		$country = trim((string) ($row['country_name'] ?? ''));
		if ($club !== '' && $country !== '') {
			return $club . ', ' . $country;
		}
		return $club !== '' ? $club : 'Fanregion';
	}

	private static function getRelationshipLabel($score) {
		$score = (int) $score;
		if ($score <= -90) return 'Erzfeind';
		if ($score <= -60) return 'Rivalität';
		if ($score < 25) return 'Neutral';
		if ($score < 60) return 'Gut';
		if ($score < 85) return 'Sehr gut';
		return 'Enge Partnerschaft';
	}

	private static function getRelationshipClass($score) {
		$score = (int) $score;
		if ($score <= -60) return 'bad';
		if ($score < 25) return 'neutral';
		if ($score < 60) return 'good';
		return 'great';
	}

	private static function getPartnershipLevelLabel($level) {
		switch ((string) $level) {
			case 'strategic': return 'Strategischer Partner';
			case 'partnership': return 'Partnerschaft';
			case 'cooperation': return 'Kooperation';
			default: return 'Kontakt';
		}
	}

	private static function getDerbyIntensityLabel($level) {
		switch ((string) $level) {
			case 'city': return 'Stadtderby';
			case 'historic': return 'Historische Rivalität';
			case 'archenemy': return 'Erzfeindschaft';
			case 'local': return 'Lokales Derby';
			default: return 'Regionalderby';
		}
	}

	private static function getInfluenceLabel($value) {
		$value = (int) $value;
		if ($value >= 70) return 'Hoch';
		if ($value >= 35) return 'Mittel';
		return 'Gering';
	}

	private static function getMoodLabel($value) {
		$value = (int) $value;
		if ($value >= 85) return 'Euphorisch';
		if ($value >= 68) return 'Positiv';
		if ($value >= 45) return 'Angespannt';
		return 'Kritisch';
	}

	private static function getAwayActivityLabel($value) {
		$value = (int) $value;
		if ($value >= 75) return 'Sehr hoch';
		if ($value >= 50) return 'Hoch';
		if ($value >= 25) return 'Mittel';
		return 'Gering';
	}

	private static function getPartnerActivity(DbConnection $db, $clubId, $otherClubId) {
		$out = array('transfers' => 0, 'loans' => 0, 'friendlies' => 0);
		$r = $db->querySelect(
			'COUNT(*) AS hits',
			'transfer',
			'((seller_club_id = %d AND buyer_club_id = %d) OR (seller_club_id = %d AND buyer_club_id = %d))',
			array((int) $clubId, (int) $otherClubId, (int) $otherClubId, (int) $clubId),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		$out['transfers'] = (int) ($row['hits'] ?? 0);

		$r = $db->querySelect(
			'COUNT(*) AS hits',
			'player_loan_contract',
			'((lender_team_id = %d AND borrower_team_id = %d) OR (lender_team_id = %d AND borrower_team_id = %d))',
			array((int) $clubId, (int) $otherClubId, (int) $otherClubId, (int) $clubId),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		$out['loans'] = (int) ($row['hits'] ?? 0);

		$res = @$db->connection->query(
			"SELECT COUNT(*) AS hits FROM spiel"
			. " WHERE ((home_verein = " . (int) $clubId . " AND gast_verein = " . (int) $otherClubId . ")"
			. " OR (home_verein = " . (int) $otherClubId . " AND gast_verein = " . (int) $clubId . "))"
			. " AND berechnet='1' AND (spieltyp = 'Freundschaft' OR spieltyp = 'friendly')"
		);
		if ($res) {
			$row = $res->fetch_array();
			$out['friendlies'] = (int) ($row['hits'] ?? 0);
			$res->free();
		}
		return $out;
	}

	private static function getLastMatchLabel(DbConnection $db, $clubId, $otherClubId) {
		$res = $db->querySelect(
			'home_verein, gast_verein, home_tore, gast_tore, datum',
			'spiel',
			"berechnet = '1' AND ((home_verein = %d AND gast_verein = %d) OR (home_verein = %d AND gast_verein = %d)) ORDER BY datum DESC",
			array((int) $clubId, (int) $otherClubId, (int) $otherClubId, (int) $clubId),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return '-';
		}
		$score = (int) ($row['home_tore'] ?? 0) . ':' . (int) ($row['gast_tore'] ?? 0);
		$date = (int) ($row['datum'] ?? 0);
		return ($date > 0 ? date('d.m.Y', $date) . ' ' : '') . '(' . $score . ')';
	}

	private static function getRelationshipMessages(DbConnection $db, $clubId, $limit) {
		if (!FanCenterDashboard::hasTable($db,'fanclub_reaction_log')) return [];
		$clubId = (int) $clubId;
		$limit = max(3, min(10, (int) $limit));
		$messages = array();
		$res = @$db->connection->query(
			"SELECT L.context_text, L.created_ts, F.name AS fanclub_name"
			. " FROM fanclub_reaction_log AS L"
			. " LEFT JOIN `" . self::T_FAN . "` AS F ON F.id = L.fanclub_id"
			. " WHERE L.club_id = " . $clubId
			. " ORDER BY L.created_ts DESC LIMIT " . $limit
		);
		if ($res) {
			while ($row = $res->fetch_array()) {
				$messages[] = array(
					'title' => (string) ($row['context_text'] ?? ''),
					'meta' => (string) ($row['fanclub_name'] ?? 'Fanclub'),
					'ts' => (int) ($row['created_ts'] ?? 0),
					'kind' => 'fanclub',
				);
			}
			$res->free();
		}

		$rows = self::getRelationsRaw($db, $clubId);
		foreach ($rows as $r) {
			if (count($messages) >= $limit) break;
			$text = trim((string) ($r['last_event_text'] ?? ''));
			if ($text === '') continue;
			$otherId = ((int) $r['club_a_id'] === $clubId) ? (int) $r['club_b_id'] : (int) $r['club_a_id'];
			$messages[] = array(
				'title' => self::getClubName($db, $otherId) . ': ' . $text,
				'meta' => self::normalizeType((string) ($r['relation_type'] ?? 'partner')) === self::TYPE_DERBY ? 'Derby' : 'Partnerschaft',
				'ts' => (int) ($r['last_event_ts'] ?? $r['updated_ts'] ?? 0),
				'kind' => (string) ($r['relation_type'] ?? 'partner'),
			);
		}
		usort($messages, function($a, $b) { return (int) ($b['ts'] ?? 0) - (int) ($a['ts'] ?? 0); });
		return array_slice($messages, 0, $limit);
	}

	private static function buildHistoryRows(DbConnection $db, $clubId, array $out) {
		$clubId = (int) $clubId;
		$clubName = self::getClubName($db, $clubId);
		$clubLogo = self::getClubLogo($db, $clubId);
		$rows = array();

		foreach ($out['partners'] as $r) {
			$rows[] = array(
				'ts' => (int) ($r['last_event_ts'] ?? $r['updated_ts'] ?? $r['created_ts'] ?? 0),
				'event' => 'Partnerschaft geschlossen',
				'subtitle' => ((string) ($r['partnership_level_label'] ?? 'Partnerschaft')) . ' mit ' . (string) ($r['other_club_name'] ?? ''),
				'primary_name' => $clubName,
				'primary_logo' => $clubLogo,
				'secondary_name' => (string) ($r['other_club_name'] ?? ''),
				'secondary_logo' => (string) ($r['other_club_logo'] ?? ''),
				'details' => 'Beziehung: ' . (int) ($r['relationship_score'] ?? 0) . '/100 · ' . (string) ($r['relationship_label'] ?? ''),
				'type' => 'Partnerschaft',
				'kind' => 'partnership',
			);
		}

		foreach ($out['derbies'] as $r) {
			$rows[] = array(
				'ts' => (int) ($r['last_event_ts'] ?? $r['updated_ts'] ?? $r['created_ts'] ?? 0),
				'event' => 'Derby eingetragen',
				'subtitle' => (string) ($r['derby_intensity_label'] ?? 'Derby') . ' gegen ' . (string) ($r['other_club_name'] ?? ''),
				'primary_name' => $clubName,
				'primary_logo' => $clubLogo,
				'secondary_name' => (string) ($r['other_club_name'] ?? ''),
				'secondary_logo' => (string) ($r['other_club_logo'] ?? ''),
				'details' => 'Intensität: ' . (string) ($r['derby_intensity_label'] ?? '-') . ' · Bilanz: ' . (int) ($r['h2h_wins'] ?? 0) . ' S | ' . (int) ($r['h2h_draws'] ?? 0) . ' U | ' . (int) ($r['h2h_losses'] ?? 0) . ' N',
				'type' => 'Derby',
				'kind' => 'derby',
			);
		}

		foreach ($out['fanclubs'] as $f) {
			$rows[] = array(
				'ts' => (int) ($f['created_ts'] ?? 0),
				'event' => 'Fanclub gegründet',
				'subtitle' => (string) ($f['name'] ?? 'Fanclub') . ' wurde offiziell anerkannt',
				'primary_name' => (string) ($f['name'] ?? 'Fanclub'),
				'primary_logo' => '',
				'secondary_name' => (string) ($f['location'] ?? ''),
				'secondary_logo' => '',
				'details' => 'Mitglieder: ' . number_format((int) ($f['members_count'] ?? 0), 0, ',', '.') . ' · Loyalität: ' . (int) ($f['loyalty'] ?? 0) . '%',
				'type' => 'Fanclub',
				'kind' => 'fanclub',
			);
		}

		foreach (array_merge($out['incoming'], $out['outgoing']) as $r) {
			$type = self::normalizeType((string) ($r['relation_type'] ?? self::TYPE_PARTNER));
			$rows[] = array(
				'ts' => (int) ($r['updated_ts'] ?? $r['created_ts'] ?? 0),
				'event' => $type === self::TYPE_DERBY ? 'Derby angefragt' : 'Partnerschaft angefragt',
				'subtitle' => (string) ($r['other_club_name'] ?? '') . ' wartet auf Entscheidung',
				'primary_name' => $clubName,
				'primary_logo' => $clubLogo,
				'secondary_name' => (string) ($r['other_club_name'] ?? ''),
				'secondary_logo' => (string) ($r['other_club_logo'] ?? ''),
				'details' => 'Status: offen · Typ: ' . ($type === self::TYPE_DERBY ? 'Derby' : 'Partnerschaft'),
				'type' => 'Anfrage',
				'kind' => 'request',
			);
		}

		foreach ($out['messages'] as $m) {
			$kind = (string) ($m['kind'] ?? 'partnership');
			if ($kind === self::TYPE_PARTNER) {
				$kind = 'partnership';
			}
			$rows[] = array(
				'ts' => (int) ($m['ts'] ?? 0),
				'event' => (string) ($m['title'] ?? 'Meldung'),
				'subtitle' => (string) ($m['meta'] ?? ''),
				'primary_name' => $clubName,
				'primary_logo' => $clubLogo,
				'secondary_name' => '',
				'secondary_logo' => '',
				'details' => (string) ($m['meta'] ?? ''),
				'type' => self::normalizeHistoryType($kind),
				'kind' => $kind,
			);
		}

		usort($rows, function($a, $b) { return (int) ($b['ts'] ?? 0) - (int) ($a['ts'] ?? 0); });
		return array_slice($rows, 0, 40);
	}

	private static function normalizeHistoryType($kind) {
		switch ((string) $kind) {
			case 'derby': return 'Derby';
			case 'fanclub': return 'Fanclub';
			case 'request': return 'Anfrage';
			case 'match': return 'Spiel';
			default: return 'Partnerschaft';
		}
	}

	private static function buildOverviewSummary(array $out) {
		$best = null;
		foreach ($out['relationships'] as $r) {
			if ($best === null || (int) $r['relationship_score'] > (int) $best['relationship_score']) {
				$best = $r;
			}
		}
		$longest = null;
		foreach ($out['partners'] as $r) {
			if ($longest === null || (int) ($r['created_ts'] ?? 0) < (int) ($longest['created_ts'] ?? 0)) {
				$longest = $r;
			}
		}
		$totalMembers = 0;
		foreach ($out['fanclubs'] as $f) {
			$totalMembers += (int) ($f['members_count'] ?? 0);
		}
		$partnerTransfers = 0;
		foreach ($out['partners'] as $r) {
			$partnerTransfers += (int) ($r['transfers_count'] ?? 0);
		}
		$historyBuckets = self::historyBuckets((array) ($out['history'] ?? array()));
		return array(
			'active_partnerships' => count($out['partners']),
			'derbies' => count($out['derbies']),
			'fanclubs' => count($out['fanclubs']),
			'fanclub_members' => $totalMembers,
			'open_requests' => count($out['incoming']) + count($out['outgoing']),
			'best_relationship' => $best,
			'longest_partner' => $longest,
			'relationship_avg' => self::averageRelationshipScore($out['relationships']),
			'relationship_buckets' => self::relationshipBuckets($out['relationships']),
			'derby_totals' => self::derbyTotals($out['derbies']),
			'fanclub_avg_loyalty' => self::averageFanclubValue($out['fanclubs'], 'loyalty'),
			'partner_transfer_sum' => $partnerTransfers,
			'history_buckets' => $historyBuckets,
		);
	}

	private static function averageRelationshipScore(array $rows) {
		if (!count($rows)) return 0;
		$sum = 0;
		foreach ($rows as $r) $sum += (int) ($r['relationship_score'] ?? 0);
		return (int) round($sum / count($rows));
	}

	private static function averageFanclubValue(array $rows, $key) {
		if (!count($rows)) return 0;
		$sum = 0;
		foreach ($rows as $r) $sum += (int) ($r[$key] ?? 0);
		return (int) round($sum / count($rows));
	}

	private static function relationshipBuckets(array $rows) {
		$out = array('great' => 0, 'good' => 0, 'neutral' => 0, 'bad' => 0, 'rival' => 0);
		foreach ($rows as $r) {
			$s = (int) ($r['relationship_score'] ?? 0);
			if ($s >= 60) $out['great']++;
			elseif ($s >= 20) $out['good']++;
			elseif ($s >= -19) $out['neutral']++;
			elseif ($s >= -59) $out['bad']++;
			else $out['rival']++;
		}
		return $out;
	}

	private static function derbyTotals(array $rows) {
		$out = array('games' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0);
		foreach ($rows as $r) {
			$out['wins'] += (int) ($r['h2h_wins'] ?? 0);
			$out['draws'] += (int) ($r['h2h_draws'] ?? 0);
			$out['losses'] += (int) ($r['h2h_losses'] ?? 0);
		}
		$out['games'] = $out['wins'] + $out['draws'] + $out['losses'];
		return $out;
	}

	private static function historyBuckets(array $rows) {
		$out = array('partnership' => 0, 'derby' => 0, 'fanclub' => 0, 'match' => 0, 'other' => 0, 'total' => 0);
		foreach ($rows as $r) {
			$kind = (string) ($r['kind'] ?? 'other');
			if ($kind === self::TYPE_PARTNER || $kind === 'partnership') {
				$out['partnership']++;
			} elseif ($kind === self::TYPE_DERBY) {
				$out['derby']++;
			} elseif ($kind === 'fanclub') {
				$out['fanclub']++;
			} elseif ($kind === 'match') {
				$out['match']++;
			} else {
				$out['other']++;
			}
			$out['total']++;
		}
		return $out;
	}
}

?>

