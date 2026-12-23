<?php

/** Kaderbezogene Rückennummern für Profis, Reserve und Jugend. */
class SquadNumberService {
	const SCOPE_PRO = 'pro';
	const SCOPE_RESERVE = 'reserve';
	const SCOPE_YOUTH = 'youth';

	public static function isInstalled(DbConnection $db) {
		$result = @$db->connection->query("SHOW TABLES LIKE 'squad_number_assignment'");
		$ok = $result && $result->num_rows > 0;
		if ($result) $result->free();
		return $ok;
	}

	public static function getManagementPayload(WebSoccer $websoccer, DbConnection $db, $clubId, $scope, $selectedPlayerId = 0) {
		$context = self::resolveContext($db, $clubId, $scope);
		$players = self::loadPlayers($websoccer, $db, $context);
		$installed = self::isInstalled($db);
		if ($installed) self::ensureAssignments($db, $context, $players);
		$assignments = $installed ? self::loadAssignments($db, $context) : array();
		$rows = array(); $occupied = array(); $assignedEntries = array();
		foreach ($players as $player) {
			$id = (int) ($player['id'] ?? 0);
			$number = isset($assignments[$id]) ? (int) $assignments[$id]['shirt_number'] : 0;
			if ($number) $occupied[$number] = self::playerName($player);
			$rows[] = array(
				'id' => $id,
				'name' => self::playerName($player),
				'picture' => (string) ($player['picture'] ?? $player['bild'] ?? ''),
				'position' => strtoupper((string) ($player['position_main'] ?? $player['position'] ?? '-')),
				'age' => self::playerAge($player),
				'number' => $number,
				'role' => self::roleLabel((string) ($player['squad_usage_role'] ?? '')),
				'profile_page' => $context['player_scope'] === 'youthplayer' ? 'youthplayer' : 'player',
				'upload_scope' => $context['player_scope'] === 'youthplayer' ? 'youthplayer' : 'player'
			);
		}
		ksort($occupied, SORT_NUMERIC);
		usort($rows, function ($a, $b) { $an = $a['number'] ?: 999; $bn = $b['number'] ?: 999; return $an === $bn ? strcasecmp($a['name'], $b['name']) : $an <=> $bn; });
		foreach ($rows as $row) {
			if ((int)$row['number'] > 0) $assignedEntries[] = array('number'=>(int)$row['number'],'name'=>$row['name'],'player_id'=>(int)$row['id']);
		}
		if (!$selectedPlayerId && count($rows)) $selectedPlayerId = (int) $rows[0]['id'];
		$options = array(); for ($number = 1; $number <= 99; $number++) $options[] = array('number'=>$number,'occupied'=>isset($occupied[$number]) ? $occupied[$number] : '');
		$popular = array(); foreach (array(1,7,8,9,10,11,12,14,17,18,20,21,23,27,30,33,77,99) as $number) if (!isset($occupied[$number])) $popular[] = $number;
		return array(
			'installed'=>$installed, 'scope'=>$context['scope'], 'team_id'=>$context['team_id'],
			'players'=>$rows, 'assigned'=>$assignedEntries, 'options'=>$options,
			'popular_free'=>array_slice($popular, 0, 10),
			'history'=>$installed ? self::loadHistory($db, $context, $selectedPlayerId) : array(),
			'selected_player_id'=>$selectedPlayerId,
			'reserve_available'=>(int) $context['reserve_available']
		);
	}

	/** Register an imported number without silently replacing a manager choice. */
	public static function registerImportedNumber(DbConnection $db, $clubId, $scope, $playerId, $number, $sourceUrl = '') {
		$number=(int)$number; if (!self::isInstalled($db) || $number < 1 || $number > 99) return 'ignored';
		$context=self::resolveContext($db,(int)$clubId,(string)$scope);
		$assignments=self::loadAssignments($db,$context);
		if (!isset($assignments[(int)$playerId])) {
			$used=self::usedNumbers($db,$context);
			self::storeAssignment($db,$context,(int)$playerId,isset($used[$number]) ? self::firstFree($used) : $number,'import');
			return 'assigned';
		}
		$old=(int)$assignments[(int)$playerId]['shirt_number'];
		if ($old === $number) return 'unchanged';
		$result=$db->querySelect('id','squad_number_import_change','team_id = %d AND squad_scope = "%s" AND player_scope = "%s" AND player_id = %d AND new_number = %d AND status = "pending"',array($context['team_id'],$context['scope'],$context['player_scope'],(int)$playerId,$number),1);
		$pending=$result->fetch_array(); $result->free();
		if (!$pending) $db->queryInsert(array('club_id'=>$context['club_id'],'team_id'=>$context['team_id'],'squad_scope'=>$context['scope'],'player_scope'=>$context['player_scope'],'player_id'=>(int)$playerId,'old_number'=>$old,'new_number'=>$number,'status'=>'pending','source_url'=>(string)$sourceUrl,'created_at'=>time(),'resolved_at'=>0),'squad_number_import_change');
		return 'pending';
	}

	public static function assignNumber(DbConnection $db, $clubId, $scope, $playerId, $number, $source = 'manual') {
		$number = (int) $number; $playerId = (int) $playerId;
		if ($number < 1 || $number > 99) throw new Exception('Bitte eine Rückennummer zwischen 1 und 99 wählen.');
		if (!self::isInstalled($db)) throw new Exception('Die Rückennummern-Migration 202608020002 wurde noch nicht ausgeführt.');
		$context = self::resolveContext($db, $clubId, $scope);
		$table = $context['player_scope'] === 'youthplayer' ? 'youthplayer' : 'spieler';
		$teamColumn = $context['player_scope'] === 'youthplayer' ? 'team_id' : 'verein_id';
		$result = $db->querySelect('id', $table, 'id = %d AND ' . $teamColumn . ' = %d', array($playerId, $context['team_id']), 1);
		$valid = $result->fetch_array(); $result->free();
		if (!$valid) throw new Exception('Der Spieler gehört nicht zum gewählten Kader.');
		$result = $db->querySelect('player_id', 'squad_number_assignment', 'team_id = %d AND squad_scope = "%s" AND shirt_number = %d', array($context['team_id'], $context['scope'], $number), 1);
		$conflict = $result->fetch_array(); $result->free();
		if ($conflict && (int) $conflict['player_id'] !== $playerId) throw new Exception('Diese Rückennummer ist im gewählten Kader bereits vergeben.');
		self::storeAssignment($db, $context, $playerId, $number, $source);
		return $number;
	}

	public static function transferProfessionalPlayer(DbConnection $db, $playerId, $oldTeamId, $newTeamId) {
		if (!self::isInstalled($db) || (int) $playerId < 1 || (int) $newTeamId < 1) return 0;
		$old = null;
		$result = $db->querySelect('*', 'squad_number_assignment', 'team_id = %d AND squad_scope = "pro" AND player_id = %d', array((int) $oldTeamId, (int) $playerId), 1);
		$old = $result->fetch_array(); $result->free();
		$preferred = $old ? (int) $old['shirt_number'] : 0;
		$context = array('club_id'=>(int)$newTeamId,'team_id'=>(int)$newTeamId,'scope'=>'pro','player_scope'=>'player','reserve_available'=>0);
		$used = self::usedNumbers($db, $context);
		$number = ($preferred > 0 && !isset($used[$preferred])) ? $preferred : self::firstFree($used);
		if ($old) {
			$db->queryUpdate(array('valid_until'=>time()), 'squad_number_history', 'team_id = %d AND squad_scope = "pro" AND player_id = %d AND valid_until = 0', array((int)$oldTeamId, (int)$playerId));
			$db->queryDelete('squad_number_assignment', 'team_id = %d AND squad_scope = "pro" AND player_id = %d', array((int)$oldTeamId, (int)$playerId));
		}
		self::storeAssignment($db, $context, (int)$playerId, $number, $preferred === $number ? 'transfer' : 'transfer_conflict');
		return $number;
	}

	public static function getPlayerNumberPayload(DbConnection $db, $teamId, $playerId) {
		if (!self::isInstalled($db)) return array('number'=>0,'history'=>array());
		$context = array('club_id'=>(int)$teamId,'team_id'=>(int)$teamId,'scope'=>'pro','player_scope'=>'player','reserve_available'=>0);
		$result = $db->querySelect('shirt_number', 'squad_number_assignment', 'team_id = %d AND squad_scope = "pro" AND player_id = %d', array((int)$teamId, (int)$playerId), 1);
		$row = $result->fetch_array(); $result->free();
		return array('number'=>$row ? (int)$row['shirt_number'] : 0,'history'=>self::loadHistory($db,$context,(int)$playerId));
	}

	/** Add the saved professional squad number to each roster row (read-only). */
	public static function enrichProfessionalRoster(DbConnection $db, $teamId, array $players) {
		$teamId = (int) $teamId;
		if ($teamId < 1 || !$players || !self::isInstalled($db)) return $players;
		$context = array('club_id'=>$teamId,'team_id'=>$teamId,'scope'=>'pro','player_scope'=>'player','reserve_available'=>0);
		$assignments = self::loadAssignments($db, $context);
		foreach ($players as $key => $player) {
			$playerId = isset($player['id']) ? (int) $player['id'] : 0;
			$players[$key]['squad_number'] = ($playerId > 0 && isset($assignments[$playerId]))
				? (int) $assignments[$playerId]['shirt_number'] : 0;
		}
		return $players;
	}

	/** Offene Nummernänderungen aus einem erneuten Transfermarkt-Import. */
	public static function getPendingImportChanges(DbConnection $db) {
		if (!self::isInstalled($db)) return array();
		$changes = array();
		$result = $db->querySelect('*', 'squad_number_import_change', 'status = "pending" ORDER BY created_at ASC');
		while ($row = $result->fetch_array()) {
			$table = $row['player_scope'] === 'youthplayer' ? 'youthplayer' : 'spieler';
			$playerResult = $db->querySelect('*', $table, 'id = %d', array((int) $row['player_id']), 1);
			$player = $playerResult->fetch_array(); $playerResult->free();
			$teamResult = $db->querySelect('name', 'verein', 'id = %d', array((int) $row['team_id']), 1);
			$team = $teamResult->fetch_array(); $teamResult->free();
			$row['player_name'] = $player ? self::playerName($player) : ('Spieler #' . (int) $row['player_id']);
			$row['team_name'] = $team ? (string) $team['name'] : ('Verein #' . (int) $row['team_id']);
			$changes[] = $row;
		}
		$result->free();
		return $changes;
	}

	public static function resolveImportedChange(DbConnection $db, $changeId, $approve) {
		if (!self::isInstalled($db)) throw new Exception('Die Rückennummern-Migration 202608020002 wurde noch nicht ausgeführt.');
		$result = $db->querySelect('*', 'squad_number_import_change', 'id = %d AND status = "pending"', array((int) $changeId), 1);
		$change = $result->fetch_array(); $result->free();
		if (!$change) throw new Exception('Diese Importänderung ist nicht mehr offen.');
		if ($approve) {
			self::assignNumber($db, (int) $change['club_id'], (string) $change['squad_scope'], (int) $change['player_id'], (int) $change['new_number'], 'import-approved');
		}
		$db->queryUpdate(array('status'=>$approve ? 'accepted' : 'rejected','resolved_at'=>time()), 'squad_number_import_change', 'id = %d', array((int) $changeId));
		return $change;
	}

	private static function resolveContext(DbConnection $db, $clubId, $scope) {
		$scope = in_array($scope, array('pro','reserve','youth'), true) ? $scope : 'pro';
		$linked = ReserveTeamsDataService::getLinkedClubsByClubId($db, (int)$clubId);
		$owner = (int)$linked['professional_club_id']; $reserve = (int)$linked['reserve_club_id'];
		$teamId = $scope === 'reserve' ? $reserve : $owner;
		return array('club_id'=>$owner,'team_id'=>$teamId,'scope'=>$scope,'player_scope'=>$scope === 'youth' ? 'youthplayer' : 'player','reserve_available'=>$reserve > 0 ? 1 : 0);
	}

	private static function loadPlayers(WebSoccer $websoccer, DbConnection $db, array $context) {
		if ($context['team_id'] < 1) return array();
		$players = $context['player_scope'] === 'youthplayer' ? YouthPlayersDataService::getYouthPlayersOfTeam($websoccer,$db,$context['team_id']) : PlayersDataService::getPlayersOfTeamById($websoccer,$db,$context['team_id']);
		if ($context['player_scope'] === 'player' && class_exists('SquadUsageRoleService')) $players = SquadUsageRoleService::enrichPlayers($db,$context['team_id'],$players);
		return array_values($players);
	}

	private static function ensureAssignments(DbConnection $db, array $context, array $players) {
		$existing = self::loadAssignments($db, $context); $used = self::usedNumbers($db, $context);
		foreach ($players as $player) {
			$id = (int)($player['id'] ?? 0); if (!$id || isset($existing[$id])) continue;
			$candidate = 0; foreach (array('shirt_number','rueckennummer','jersey_number','number') as $field) if (isset($player[$field]) && (int)$player[$field] > 0) { $candidate=(int)$player[$field]; break; }
			if ($candidate < 1 || $candidate > 99 || isset($used[$candidate])) $candidate = self::firstFree($used);
			self::storeAssignment($db,$context,$id,$candidate,'auto'); $used[$candidate]=$id;
		}
	}

	private static function storeAssignment(DbConnection $db, array $context, $playerId, $number, $source) {
		$now=time(); $scope=$db->connection->real_escape_string($context['scope']); $ps=$db->connection->real_escape_string($context['player_scope']); $src=$db->connection->real_escape_string($source);
		$result=$db->querySelect('shirt_number','squad_number_assignment','team_id = %d AND squad_scope = "%s" AND player_scope = "%s" AND player_id = %d',array($context['team_id'],$context['scope'],$context['player_scope'],$playerId),1);
		$old=$result->fetch_array(); $result->free();
		if ($old && (int)$old['shirt_number']===(int)$number) return;
		if ($old) {
			$db->queryUpdate(array('valid_until'=>$now),'squad_number_history','team_id = %d AND squad_scope = "%s" AND player_scope = "%s" AND player_id = %d AND valid_until = 0',array($context['team_id'],$context['scope'],$context['player_scope'],$playerId));
			$db->queryUpdate(array('shirt_number'=>$number,'source'=>$source,'updated_at'=>$now),'squad_number_assignment','team_id = %d AND squad_scope = "%s" AND player_scope = "%s" AND player_id = %d',array($context['team_id'],$context['scope'],$context['player_scope'],$playerId));
		} else $db->queryInsert(array('club_id'=>$context['club_id'],'team_id'=>$context['team_id'],'squad_scope'=>$context['scope'],'player_scope'=>$context['player_scope'],'player_id'=>$playerId,'shirt_number'=>$number,'source'=>$source,'assigned_at'=>$now,'updated_at'=>$now),'squad_number_assignment');
		$db->queryInsert(array('club_id'=>$context['club_id'],'team_id'=>$context['team_id'],'squad_scope'=>$context['scope'],'player_scope'=>$context['player_scope'],'player_id'=>$playerId,'shirt_number'=>$number,'season_label'=>date('Y').'/'.substr((string)(date('Y')+1),-2),'valid_from'=>$now,'valid_until'=>0,'source'=>$source),'squad_number_history');
	}

	private static function loadAssignments(DbConnection $db, array $context) { $out=array(); $result=$db->querySelect('*','squad_number_assignment','team_id = %d AND squad_scope = "%s"',array($context['team_id'],$context['scope'])); while($row=$result->fetch_array()) $out[(int)$row['player_id']]=$row; $result->free(); return $out; }
	private static function usedNumbers(DbConnection $db, array $context) { $out=array(); $result=$db->querySelect('shirt_number,player_id','squad_number_assignment','team_id = %d AND squad_scope = "%s"',array($context['team_id'],$context['scope'])); while($row=$result->fetch_array()) $out[(int)$row['shirt_number']]=(int)$row['player_id']; $result->free(); return $out; }
	private static function loadHistory(DbConnection $db, array $context, $playerId) { if (!$playerId) return array(); $rows=array(); $result=$db->querySelect('H.*, V.name AS team_name','squad_number_history H LEFT JOIN verein V ON V.id = H.team_id','H.player_scope = "%s" AND H.player_id = %d ORDER BY H.valid_from DESC',array($context['player_scope'],$playerId),12); while($row=$result->fetch_array()) $rows[]=$row; $result->free(); return $rows; }
	private static function firstFree(array $used) { for($i=1;$i<=99;$i++) if(!isset($used[$i])) return $i; throw new Exception('In diesem Kader sind bereits alle Rückennummern von 1 bis 99 vergeben.'); }
	private static function playerName(array $p) { $pseudo=trim((string)($p['pseudonym']??'')); if($pseudo!=='') return $pseudo; return trim((string)($p['firstname']??$p['vorname']??'').' '.(string)($p['lastname']??$p['nachname']??'')); }
	private static function playerAge(array $p) {
		if (isset($p['age']) && is_numeric($p['age'])) return (int) $p['age'];
		$raw = $p['birthday'] ?? $p['geburtstag'] ?? 0;
		if (is_numeric($raw)) $birthday = (int) $raw;
		else $birthday = strtotime((string) $raw);
		return $birthday > 0 ? max(0, (int) floor((time() - $birthday) / 31557600)) : 0;
	}
	private static function roleLabel($role) { $map=array('starter'=>'Stammspieler','rotation'=>'Rotationsspieler','squad'=>'Ergänzungsspieler','none'=>'Keine Rolle','provisional'=>'Noch nicht bewertet'); return $map[$role]??($role?:'Noch nicht bewertet'); }
}

?>
