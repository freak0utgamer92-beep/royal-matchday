<?php
require_once __DIR__.'/MatchEventContextCodec.class.php';

/**
 * Persistent event ledger for the productive standard ticker.
 *
 * Every computed action is stored, including actions that are intentionally
 * not rendered as ticker prose. The schema is installed by migration only.
 */
final class StandardMatchEventLedgerService {
	const TABLE = 'standard_match_event';

	private static $connections = array();
	private static $availability = array();
    /** Native recovery uses the atomic full runtime checkpoint. Repeating the
     * accumulated editorial/incident recovery snapshots in EVERY event adds
     * quadratic storage without adding physical facts. Per-action receipts,
     * contacts, positions, transitions and incident facts remain untouched. */
    public static function storageProjection(array $event) {
        if(($event['flags']['physical_model']??'')==='discrete_pitch_v1') {
            unset($event['editorial_checkpoint'],$event['decision_checkpoint']);
            $event['recovery_source']='atomic_native_runtime_checkpoint';
        }
        return $event;
    }

	public static function attach(DbConnection $db, SimulationMatch $match) {
        if (defined('YOUTH_MATCH_TYPE') && $match->type===YOUTH_MATCH_TYPE) return false;
		$matchId = (int) $match->id;
		if ($matchId < 1) {
			return false;
		}
		self::$connections[$matchId] = $db;
		if (!self::isAvailable($db)) {
			return false;
		}
		try {
			$result = $db->querySelect(
				'COALESCE(MAX(event_id),0) AS max_event, COALESCE(MAX(attack_id),0) AS max_attack, COALESCE(MAX(scene_id),0) AS max_scene',
				self::TABLE,
				'match_id = %d',
				array($matchId),
				1
			);
			$row = $result ? $result->fetch_array() : null;
			if ($result) {
				$result->free();
			}
			if ($row) {
				$match->standardEventSequence = max((int) $match->standardEventSequence, (int) $row['max_event']);
				$match->standardAttackSequence = max((int) $match->standardAttackSequence, (int) $row['max_attack']);
				$match->standardSceneSequence = max((int) $match->standardSceneSequence, (int) $row['max_scene']);
			}
			if ((int)$match->minute > 0 && empty($match->standardEventHistory) && (int)($row['max_event']??0)>0) {
				$events=self::loadEvents($db,$matchId);
				MatchEditorialContext::restore($match,$events);
				MatchIncidentService::restore($match,$events);
				PossessionPhaseService::restore($match,$events);
				PhysicalActionAudit::restore($match,$events);
				$match->standardEventHistory=array_slice($events,-400);
				foreach($events as $saved)if(!empty($saved['flags']['prematch_decision']))$match->v21PrematchDecision=$saved['flags']['prematch_decision'];
				$physical=array_values(array_filter($events,function($e){return empty($e['flags']['ticker_v2_observation']);}));
				$ordinals=array_column($physical,'physical_ordinal');
				$match->physicalEventSequence=$ordinals ? max($ordinals) : count($physical);
				$match->physicalEventHistory=array_slice($physical,-3000);
				foreach ($events as $saved) if (!empty($saved['flags']['match_random_checkpoint']))
					MatchRandomCheckpoint::restore($match,$saved['flags']['match_random_checkpoint']);
				foreach ($events as $saved) if (isset($saved['flags']['stoppage_checkpoint']))
					$match->stoppageInterruptions=$saved['flags']['stoppage_checkpoint'];
				$last=end($physical);
				if($last && empty($last['attack_end_reason']) && !in_array($last['event_type'],array('shot','goal','match_boundary'),true)) {
					$match->standardCurrentAttackId=(int)$last['attack_id'];
					$match->standardCurrentAttackTeamId=(int)$last['team_id'];
					$match->standardAttackEvents=array_values(array_filter($physical,function($e)use($last){return (int)$e['attack_id']===(int)$last['attack_id'];}));
				}
				foreach($events as $e)if(isset($e['ticker_v2_phase_state']))$match->tickerV2PhaseState=$e['ticker_v2_phase_state'];
			}
			return true;
		} catch (Throwable $e) {
			self::logFailure('attach', $matchId, $e);
            if($db->connection instanceof mysqli && getConfig('sim_strategy','')==='DiscreteSpatialMatchStrategy')throw $e;
			return false;
		}
	}

	public static function persist(SimulationMatch $match, array $event) {
        if (defined('YOUTH_MATCH_TYPE') && $match->type===YOUTH_MATCH_TYPE) return false;
		$matchId = (int) $match->id;
		if ($matchId < 1 || !isset(self::$connections[$matchId])) {
			return false;
		}
		$db = self::$connections[$matchId];
		if (!self::isAvailable($db)) {
			return false;
		}
		$roles = isset($event['roles']) && is_array($event['roles']) ? $event['roles'] : array();
		$flags = isset($event['flags']) && is_array($event['flags']) ? $event['flags'] : array();
		$columns = array(
			'match_id' => $matchId,
			'event_id' => (int) ($event['event_id'] ?? 0),
			'previous_event_id' => (int) ($event['previous_event_id'] ?? 0),
			'next_event_id' => (int) ($event['next_event_id'] ?? 0),
			'parent_event_id' => (int) ($event['parent_event_id'] ?? 0),
			'attack_id' => (int) ($event['attack_id'] ?? 0),
			'scene_id' => (int) ($event['scene_id'] ?? 0),
			'sequence_no' => (int) ($event['event_id'] ?? 0),
			'minute' => (int) ($event['minute'] ?? 0),
			'team_id' => (int) ($event['team_id'] ?? 0),
			'event_type' => substr((string) ($event['event_type'] ?? ''), 0, 64),
			'event_group' => substr((string) ($event['event_group'] ?? ''), 0, 32),
			'outcome' => substr((string) ($event['outcome'] ?? ''), 0, 32),
			'zone' => substr((string) ($event['zone'] ?? ''), 0, 8),
			'phase' => substr((string) ($event['phase'] ?? ''), 0, 64),
			'attack_type' => substr((string) ($event['attack_type'] ?? ''), 0, 32),
			'importance' => max(0, min(100, (int) ($event['importance'] ?? 0))),
			'actor_player_id' => self::roleId($roles, 'actor'),
			'target_player_id' => self::firstRoleId($roles, array('receiver', 'creator', 'assist')),
			'opponent_player_id' => self::firstRoleId($roles, array('opponent', 'interceptor', 'defender', 'loser')),
			'goalkeeper_player_id' => self::firstRoleId($roles, array('goalkeeper', 'goalie')),
			'chance_quality' => max(0, min(100, (int) ($flags['chance_quality'] ?? 0))),
			'attack_start_reason' => substr((string) ($event['attack_start_reason'] ?? ''), 0, 40),
			'attack_end_reason' => substr((string) ($event['attack_end_reason'] ?? ''), 0, 40),
			'is_visible' => 0,
			'report_id' => 0,
			'ticker_category' => '',
            'context_json' => MatchEventContextCodec::encode(self::storageProjection($event)),
			'created_at' => time(),
		);
		try {
            try {
                $db->queryInsert($columns,self::TABLE);
            } catch (Throwable $e) {
                // Re-running a simulation chunk must not duplicate the same event.
                if (stripos($e->getMessage(),'duplicate')===false) throw $e;
            }
			$previousId = (int) $columns['previous_event_id'];
			if ($previousId > 0) {
				$db->queryUpdate(
					array('next_event_id' => (int) $columns['event_id']),
					self::TABLE,
					'match_id = %d AND event_id = %d AND next_event_id = 0',
					array($matchId, $previousId)
				);
			}
			return true;
		} catch (Throwable $e) {
			self::logFailure('persist', $matchId, $e);
			if($match->spatialState!==null)throw $e;
			return false;
		}
	}

	public static function markVisible(DbConnection $db, $matchId, $eventId, $reportId, $tickerCategory) {
		$matchId = (int) $matchId;
		$eventId = (int) $eventId;
		if ($matchId < 1 || $eventId < 1 || !self::isAvailable($db)) {
			return;
		}
		try {
			$db->queryUpdate(
				array(
					'is_visible' => 1,
					'report_id' => max(0, (int) $reportId),
					'ticker_category' => substr((string) $tickerCategory, 0, 96),
				),
				self::TABLE,
				'match_id = %d AND event_id = %d',
				array($matchId, $eventId)
			);
		} catch (Throwable $e) {
			self::logFailure('mark-visible', $matchId, $e);
            if(getConfig('sim_strategy','')==='DiscreteSpatialMatchStrategy')throw $e;
		}
	}

	public static function loadEvents(DbConnection $db, $matchId, $limit = 5000, $presentation = false) {
		$matchId = (int) $matchId;
		if ($matchId < 1 || !self::isAvailable($db)) {
			return array();
		}
		$limit = max(1, min(10000, (int) $limit));
		$events = array();
		try {
			$offset = 0;
			do {
			$batchLimit = $presentation ? min(64, $limit - $offset) : $limit;
			$result = $db->querySelect(
				'*',
				self::TABLE,
				'match_id = %d ORDER BY event_id '.($presentation?'ASC':'DESC'),
				array($matchId),
				$presentation ? $offset . ',' . $batchLimit : $limit
			);
			$fetched = 0;
			while ($row = $result->fetch_assoc()) {
				$fetched++;
				$context = $presentation
					? MatchTickerViewHelper::presentationContext($row['context_json'] ?? '')
                    : MatchEventContextCodec::decode((string) ($row['context_json'] ?? ''));
				if (!is_array($context)) {
					$context = array();
				}
				foreach (array(
					'event_id', 'previous_event_id', 'next_event_id', 'parent_event_id',
					'attack_id', 'scene_id', 'minute', 'team_id', 'importance',
					'chance_quality', 'is_visible', 'report_id'
				) as $field) {
					$context[$field] = (int) ($row[$field] ?? $context[$field] ?? 0);
				}
				foreach (array('event_type', 'event_group', 'outcome', 'zone', 'phase', 'attack_type', 'attack_start_reason', 'attack_end_reason', 'ticker_category') as $field) {
					$context[$field] = (string) ($row[$field] ?? $context[$field] ?? '');
				}
				$events[] = $context;
			}
			$result->free();
			$offset += $fetched;
			} while ($presentation && $fetched === $batchLimit && $offset < $limit);
		} catch (Throwable $e) {
			self::logFailure('load', $matchId, $e);
            if($db->connection instanceof mysqli && getConfig('sim_strategy','')==='DiscreteSpatialMatchStrategy')throw $e;
		}
        if(!$events && $db->connection instanceof mysqli) {
            foreach(NativeMatchArchiveService::rows($db,$matchId) as $row) {
                $context=$presentation?MatchTickerViewHelper::presentationContext($row['context_json']):MatchEventContextCodec::decode($row['context_json']);
                foreach(array('event_id','previous_event_id','next_event_id','parent_event_id','attack_id','scene_id','minute','team_id','importance','chance_quality','is_visible','report_id') as $field)
                    $context[$field]=(int)($row[$field]??$context[$field]??0);
                foreach(array('event_type','event_group','outcome','zone','phase','attack_type','attack_start_reason','attack_end_reason','ticker_category') as $field)
                    $context[$field]=(string)($row[$field]??$context[$field]??'');
                $events[]=$context;
            }
            return $presentation?array_slice($events,0,$limit):array_slice($events,-$limit);
        }
		return $presentation?$events:array_reverse($events);
	}

    /** Checks whether MySQL accepts the insert statement without inserting an event. */
    public static function checkInsertPermission(DbConnection $db): array {
        try {
            $db->executeQuery('INSERT INTO standard_match_event (match_id,event_id) SELECT 0,0 WHERE 1=0');
            return ['ok'=>true,'denied'=>false];
        } catch (Throwable $error) {
            return ['ok'=>false,'denied'=>stripos($error->getMessage(),'INSERT command denied')!==false
                || stripos($error->getMessage(),'INSERT command refused')!==false];
        }
    }

	public static function isAvailable(DbConnection $db) {
		$key = spl_object_hash($db);
		// Nur positive Treffer cachen. Während Installation/Migration kann diese
		// Prüfung vor dem CREATE TABLE laufen. Ein gecachtes FALSE würde dann im
		// selben PHP-Prozess sämtliche späteren Einwürfe/Torwartaktionen verwerfen.
		if (!empty(self::$availability[$key])) {
			return true;
		}
		$result = @$db->connection->query("SHOW TABLES LIKE '" . self::TABLE . "'");
		$available = $result && (int) $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		if ($available) {
			self::$availability[$key] = true;
		} else {
			unset(self::$availability[$key]);
		}
		return $available;
	}

	private static function roleId(array $roles, $key) {
		return max(0, (int) ($roles[$key]['id'] ?? 0));
	}

	private static function firstRoleId(array $roles, array $keys) {
		foreach ($keys as $key) {
			$id = self::roleId($roles, $key);
			if ($id > 0) {
				return $id;
			}
		}
		return 0;
	}

	private static function logFailure($operation, $matchId, Throwable $error) {
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$line = date('c') . ' [' . $operation . '] match=' . (int) $matchId . ' '
			. get_class($error) . ': ' . $error->getMessage() . PHP_EOL;
		@file_put_contents($base . '/generated/standard_match_event_errors.log', $line, FILE_APPEND | LOCK_EX);
	}
}

?>
