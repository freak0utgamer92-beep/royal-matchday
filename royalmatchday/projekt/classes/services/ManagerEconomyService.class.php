<?php

class ManagerEconomyService {
	const ACCOUNT = 'manager_private_account';
	const LEDGER = 'manager_private_transaction';
	const PREDICTION = 'community_prediction';
	const LISTING = 'manager_stock_listing';
	const STOCK_HISTORY = 'manager_stock_price_history';
	const HOLDING = 'manager_stock_holding';
	const TRADE = 'manager_stock_transaction';

	public static function getSchemaSql() {
		return <<<'SQL'
CREATE TABLE IF NOT EXISTS `manager_private_account` (
  `user_id` int(10) NOT NULL,
  `cash_balance` decimal(14,2) NOT NULL DEFAULT 10000.00,
  `lifetime_earned` decimal(14,2) NOT NULL DEFAULT 10000.00,
  `lifetime_spent` decimal(14,2) NOT NULL DEFAULT 0.00,
  `season_earned` decimal(14,2) NOT NULL DEFAULT 0.00,
  `season_spent` decimal(14,2) NOT NULL DEFAULT 0.00,
  `last_login_reward_day` char(8) NOT NULL DEFAULT '',
  `created_at` int(11) NOT NULL DEFAULT 0,
  `updated_at` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `manager_private_transaction` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) NOT NULL,
  `amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `balance_after` decimal(14,2) NOT NULL DEFAULT 0.00,
  `type` varchar(32) NOT NULL DEFAULT '',
  `reference_key` varchar(120) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT '',
  `created_at` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_private_transaction` (`user_id`,`type`,`reference_key`),
  KEY `idx_private_user_time` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `community_prediction` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) NOT NULL,
  `match_id` int(10) NOT NULL,
  `home_goals` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `away_goals` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `points` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `reward` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` varchar(16) NOT NULL DEFAULT 'open',
  `created_at` int(11) NOT NULL DEFAULT 0,
  `updated_at` int(11) NOT NULL DEFAULT 0,
  `settled_at` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_prediction_user_match` (`user_id`,`match_id`),
  KEY `idx_prediction_match_status` (`match_id`,`status`),
  KEY `idx_prediction_ranking` (`points`,`reward`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `manager_stock_listing` (
  `team_id` int(10) NOT NULL,
  `symbol` varchar(12) NOT NULL DEFAULT '',
  `is_listed` tinyint(1) NOT NULL DEFAULT 0,
  `initial_price` decimal(12,2) NOT NULL DEFAULT 50.00,
  `current_price` decimal(12,2) NOT NULL DEFAULT 50.00,
  `previous_price` decimal(12,2) NOT NULL DEFAULT 50.00,
  `season_open_price` decimal(12,2) NOT NULL DEFAULT 50.00,
  `listed_at` int(11) NOT NULL DEFAULT 0,
  `updated_at` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`team_id`),
  UNIQUE KEY `uq_manager_stock_symbol` (`symbol`),
  KEY `idx_manager_stock_listed` (`is_listed`,`current_price`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `manager_stock_price_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `team_id` int(10) NOT NULL,
  `price_old` decimal(12,2) NOT NULL DEFAULT 0.00,
  `price_new` decimal(12,2) NOT NULL DEFAULT 0.00,
  `change_pct` decimal(8,3) NOT NULL DEFAULT 0.000,
  `reason_type` varchar(32) NOT NULL DEFAULT '',
  `reference_key` varchar(120) NOT NULL DEFAULT '',
  `reason_text` varchar(255) NOT NULL DEFAULT '',
  `created_at` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_manager_stock_event` (`team_id`,`reason_type`,`reference_key`),
  KEY `idx_manager_stock_history` (`team_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `manager_stock_holding` (
  `user_id` int(10) NOT NULL,
  `team_id` int(10) NOT NULL,
  `shares` int(10) unsigned NOT NULL DEFAULT 0,
  `avg_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `invested_total` decimal(14,2) NOT NULL DEFAULT 0.00,
  `realized_profit` decimal(14,2) NOT NULL DEFAULT 0.00,
  `updated_at` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`,`team_id`),
  KEY `idx_manager_holding_team` (`team_id`,`shares`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `manager_stock_transaction` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) NOT NULL,
  `team_id` int(10) NOT NULL,
  `trade_type` varchar(8) NOT NULL DEFAULT 'buy',
  `shares` int(10) unsigned NOT NULL DEFAULT 0,
  `unit_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `gross_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `fee_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `net_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `realized_profit` decimal(14,2) NOT NULL DEFAULT 0.00,
  `created_at` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_manager_trade_user` (`user_id`,`created_at`),
  KEY `idx_manager_trade_team` (`team_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;
	}

	public static function isEnabled() {
		return (int) getConfig('community_economy_enabled', 1) === 1;
	}

	public static function isSchemaReady(DbConnection $db) {
		$r = @$db->connection->query("SHOW TABLES LIKE '" . self::ACCOUNT . "'");
		$ready = $r && $r->num_rows > 0;
		if ($r) $r->free();
		return $ready;
	}

	public static function assertSchema(DbConnection $db) {
		foreach (array(self::ACCOUNT, self::LEDGER, self::PREDICTION, self::LISTING, self::STOCK_HISTORY, self::HOLDING, self::TRADE) as $table) {
			$r = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string($table) . "'");
			$exists = $r && $r->num_rows > 0;
			if ($r) $r->free();
			if (!$exists) throw new RuntimeException('Community 2.0 ist noch nicht installiert. Bitte Datenbankmigration 202608280002 ausführen.');
		}
	}

	public static function getAccount(DbConnection $db, $userId) {
		self::assertSchema($db);
		$userId = (int) $userId;
		$r = $db->querySelect('*', self::ACCOUNT, 'user_id = %d', $userId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		if (!$row && $userId > 0) {
			$now = (int) getNowAsTimestamp();
			$start = max(0, (float) getConfig('community_private_start_balance', 10000));
			$db->queryInsert(array(
				'user_id' => (string) $userId, 'cash_balance' => self::money($start),
				'lifetime_earned' => self::money($start), 'lifetime_spent' => '0.00',
				'season_earned' => '0.00', 'season_spent' => '0.00',
				'last_login_reward_day' => '', 'created_at' => (string) $now, 'updated_at' => (string) $now
			), self::ACCOUNT);
			return self::getAccount($db, $userId);
		}
		return $row ?: array();
	}

	public static function award(DbConnection $db, $userId, $amount, $type, $referenceKey, $description) {
		$userId = (int) $userId; $amount = (float) $amount;
		if ($userId < 1 || abs($amount) < 0.005) return false;
		self::getAccount($db, $userId);
		$exists = $db->querySelect('id', self::LEDGER, "user_id = %d AND type = '%s' AND reference_key = '%s'", array($userId, $type, $referenceKey), 1);
		$found = $exists ? $exists->fetch_array() : null; if ($exists) $exists->free();
		if ($found) return false;
		$db->connection->begin_transaction();
		try {
			$lock = $db->connection->query('SELECT cash_balance FROM `' . self::ACCOUNT . '` WHERE user_id=' . $userId . ' FOR UPDATE');
			$row = $lock ? $lock->fetch_assoc() : null; if ($lock) $lock->free();
			$old = (float) ($row['cash_balance'] ?? 0); $new = $old + $amount;
			if ($new < -0.001) throw new Exception('Das Privatvermögen reicht für diese Aktion nicht aus.');
			$earned = $amount > 0 ? $amount : 0; $spent = $amount < 0 ? abs($amount) : 0;
			$sql = "UPDATE `" . self::ACCOUNT . "` SET cash_balance=" . self::money($new)
				. ",lifetime_earned=lifetime_earned+" . self::money($earned) . ",lifetime_spent=lifetime_spent+" . self::money($spent)
				. ",season_earned=season_earned+" . self::money($earned) . ",season_spent=season_spent+" . self::money($spent)
				. ",updated_at=" . (int) getNowAsTimestamp() . " WHERE user_id=" . $userId;
			if (!$db->connection->query($sql)) throw new Exception($db->connection->error);
			$db->queryInsert(array('user_id'=>(string)$userId,'amount'=>self::money($amount),'balance_after'=>self::money($new),'type'=>$type,'reference_key'=>$referenceKey,'description'=>$description,'created_at'=>(string)getNowAsTimestamp()), self::LEDGER);
			$db->connection->commit(); return true;
		} catch (Throwable $e) { $db->connection->rollback(); throw $e; }
	}

	public static function rewardDailyLogin(DbConnection $db, $userId) {
		if (!self::isEnabled() || (int)$userId < 1 || !self::isSchemaReady($db)) return false;
		$day = date('Ymd', (int)getNowAsTimestamp());
		$amount = max(0, (float)getConfig('community_reward_login', 100));
		$ok = self::award($db, $userId, $amount, 'daily_login', $day, 'Täglicher Login');
		if ($ok) $db->queryUpdate(array('last_login_reward_day'=>$day), self::ACCOUNT, 'user_id = %d', (int)$userId);
		return $ok;
	}

	public static function savePrediction(DbConnection $db, $userId, $matchId, $homeGoals, $awayGoals) {
		self::getAccount($db, $userId);
		$r = $db->querySelect('id,datum,berechnet', 'spiel', 'id = %d', (int)$matchId, 1);
		$match = $r ? $r->fetch_array() : null; if ($r) $r->free();
		if (!$match || (int)$match['berechnet'] === 1 || (int)$match['datum'] <= (int)getNowAsTimestamp()) throw new Exception('Für dieses Spiel kann kein Tipp mehr abgegeben werden.');
		$existing = $db->querySelect('id', self::PREDICTION, 'user_id = %d AND match_id = %d', array((int)$userId,(int)$matchId), 1);
		$row = $existing ? $existing->fetch_array() : null; if ($existing) $existing->free();
		$data = array('home_goals'=>(string)(int)$homeGoals,'away_goals'=>(string)(int)$awayGoals,'updated_at'=>(string)getNowAsTimestamp());
		if ($row) $db->queryUpdate($data, self::PREDICTION, 'id = %d', (int)$row['id']);
		else { $data['user_id']=(string)(int)$userId; $data['match_id']=(string)(int)$matchId; $data['created_at']=(string)getNowAsTimestamp(); $db->queryInsert($data, self::PREDICTION); }
	}

	public static function getWeeklyMatches(DbConnection $db, $userId) {
		$now=(int)getNowAsTimestamp(); $until=$now+(8*86400); $out=array(); $seen=array();
		$sql="SELECT M.id,M.datum,M.liga_id,L.name AS competition,H.name AS home_name,H.bild AS home_logo,G.name AS away_name,G.bild AS away_logo,P.home_goals AS tip_home,P.away_goals AS tip_away "
			."FROM spiel M INNER JOIN liga L ON L.id=M.liga_id INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein LEFT JOIN " . self::PREDICTION . " P ON P.match_id=M.id AND P.user_id=".(int)$userId
			." WHERE M.spieltyp='Ligaspiel' AND M.berechnet='0' AND M.datum>".$now." AND M.datum<=".$until." AND COALESCE(H.is_reserve,0)=0 AND COALESCE(G.is_reserve,0)=0 ORDER BY M.datum ASC";
		$r=@$db->connection->query($sql); if (!$r) return array();
		while($row=$r->fetch_assoc()){ $lid=(int)$row['liga_id']; if(isset($seen[$lid]))continue; $seen[$lid]=1; $out[]=$row; }
		$r->free(); return $out;
	}

	public static function processCompletedMatch(DbConnection $db, $matchId, $homeId, $awayId, $homeGoals, $awayGoals, $isFriendly=false) {
		if (!self::isSchemaReady($db)) return;
		self::assertSchema($db); $matchId=(int)$matchId;
		if (!$isFriendly) {
			self::settlePredictions($db,$matchId,(int)$homeGoals,(int)$awayGoals);
			self::rewardManagedClubResult($db,$matchId,(int)$homeId,(int)$awayId,(int)$homeGoals,(int)$awayGoals);
			self::moveStockForResult($db,$matchId,(int)$homeId,(int)$awayId,(int)$homeGoals,(int)$awayGoals);
		}
	}

	private static function settlePredictions(DbConnection $db,$matchId,$hg,$ag) {
		$r=$db->querySelect('*',self::PREDICTION,"match_id = %d AND status = 'open'",$matchId);
		while($p=$r->fetch_array()){
			$exact=((int)$p['home_goals']===$hg&&(int)$p['away_goals']===$ag); $tendency=self::tendency((int)$p['home_goals'],(int)$p['away_goals'])===self::tendency($hg,$ag);
			$points=$exact?3:($tendency?1:0); $reward=$exact?(float)getConfig('community_reward_tip_exact',500):($tendency?(float)getConfig('community_reward_tip_tendency',200):0);
			$db->queryUpdate(array('points'=>(string)$points,'reward'=>self::money($reward),'status'=>'settled','settled_at'=>(string)getNowAsTimestamp()),self::PREDICTION,'id = %d',(int)$p['id']);
			if($reward>0) self::award($db,(int)$p['user_id'],$reward,$exact?'tip_exact':'tip_tendency','match_'.$matchId,$exact?'Tippspiel: exaktes Ergebnis':'Tippspiel: richtige Tendenz');
		} $r->free();
	}

	private static function rewardManagedClubResult(DbConnection $db,$matchId,$homeId,$awayId,$hg,$ag) {
		foreach(array(array($homeId,$hg,$ag),array($awayId,$ag,$hg)) as $side){
			$r=$db->querySelect('user_id,name','verein','id = %d AND status = 1',(int)$side[0],1); $club=$r?$r->fetch_array():null; if($r)$r->free();
			$uid=(int)($club['user_id']??0); if($uid<1)continue;
			$amount=$side[1]>$side[2]?(float)getConfig('community_reward_match_win',250):($side[1]===$side[2]?(float)getConfig('community_reward_match_draw',100):0);
			if($amount>0) self::award($db,$uid,$amount,$side[1]>$side[2]?'match_win':'match_draw','match_'.$matchId,'Privatprämie: '.($side[1]>$side[2]?'Pflichtspielsieg':'Unentschieden'));
		}
	}

	private static function moveStockForResult(DbConnection $db,$matchId,$homeId,$awayId,$hg,$ag) {
		$strength=array(); foreach(array($homeId,$awayId) as $id){$r=$db->querySelect('strength','verein','id = %d',$id,1);$x=$r?$r->fetch_array():null;if($r)$r->free();$strength[$id]=(float)($x['strength']??65);}
		foreach(array(array($homeId,$awayId,$hg,$ag),array($awayId,$homeId,$ag,$hg)) as $s){
			if($s[2]>$s[3])$pct=1.0+max(-0.5,min(4.2,($strength[$s[1]]-$strength[$s[0]])/8)); elseif($s[2]<$s[3])$pct=-1.0+max(-4.2,min(0.5,($strength[$s[1]]-$strength[$s[0]])/10)); else $pct=($strength[$s[1]]>$strength[$s[0]])?0.35:-0.35;
			self::changeStockPrice($db,$s[0],$pct,'match','match_'.$matchId,$s[2].':'.$s[3].' im Pflichtspiel');
		}
	}

	private static function changeStockPrice(DbConnection $db,$teamId,$pct,$type,$ref,$text){
		$r=$db->querySelect('*',self::LISTING,'team_id = %d AND is_listed = 1',$teamId,1);$l=$r?$r->fetch_array():null;if($r)$r->free();if(!$l)return;
		$old=(float)$l['current_price'];$new=max(5,min(500,$old*(1+((float)$pct/100))));
		try{$db->queryInsert(array('team_id'=>(string)$teamId,'price_old'=>self::money($old),'price_new'=>self::money($new),'change_pct'=>number_format($pct,3,'.',''),'reason_type'=>$type,'reference_key'=>$ref,'reason_text'=>$text,'created_at'=>(string)getNowAsTimestamp()),self::STOCK_HISTORY);}catch(Throwable $e){return;}
		$db->queryUpdate(array('previous_price'=>self::money($old),'current_price'=>self::money($new),'updated_at'=>(string)getNowAsTimestamp()),self::LISTING,'team_id = %d',$teamId);
	}

	public static function getListings(DbConnection $db,$userId){
		self::syncListingsFromClubStatus($db);
		self::autoSellControlledClubs($db,$userId);
		$sql="SELECT S.*,V.name AS team_name,V.bild AS team_logo,L.name AS league_name,H.shares,H.avg_price,H.invested_total,((S.current_price-S.previous_price)/GREATEST(.01,S.previous_price)*100) AS change_today,((S.current_price-S.season_open_price)/GREATEST(.01,S.season_open_price)*100) AS change_season FROM ".self::LISTING." S INNER JOIN verein V ON V.id=S.team_id LEFT JOIN liga L ON L.id=V.liga_id LEFT JOIN ".self::HOLDING." H ON H.team_id=S.team_id AND H.user_id=".(int)$userId." WHERE S.is_listed=1 AND V.status=1 ORDER BY change_today DESC,V.name ASC";
		$r=@$db->connection->query($sql);$out=array();if($r){while($row=$r->fetch_assoc())$out[]=$row;$r->free();}return $out;
	}

	private static function syncListingsFromClubStatus(DbConnection $db) {
		$check=@$db->connection->query("SHOW TABLES LIKE 'stockmarket_club'");$exists=$check&&$check->num_rows>0;if($check)$check->free();if(!$exists)return;
		$r=@$db->connection->query("SELECT S.team_id,V.finanz_budget,V.name FROM stockmarket_club S INNER JOIN verein V ON V.id=S.team_id WHERE S.is_listed=1 AND V.status=1");if(!$r)return;
		while($row=$r->fetch_assoc()){
			$teamId=(int)$row['team_id'];$name=preg_replace('/[^A-Z0-9]/','',strtoupper((string)$row['name']));$symbol=substr($name,0,4).$teamId;
			$budget=max(1,(float)$row['finanz_budget']+10000000);$price=max(20,min(250,20+(log10($budget)*8)));
			try{$db->queryInsert(array('team_id'=>(string)$teamId,'symbol'=>$symbol,'is_listed'=>'1','initial_price'=>self::money($price),'current_price'=>self::money($price),'previous_price'=>self::money($price),'season_open_price'=>self::money($price),'listed_at'=>(string)getNowAsTimestamp(),'updated_at'=>(string)getNowAsTimestamp()),self::LISTING);}catch(Throwable $e){}
		}$r->free();
	}

	public static function trade(DbConnection $db,$userId,$teamId,$type,$shares){
		self::executeTrade($db,(int)$userId,(int)$teamId,strtolower(trim($type)),(int)$shares,false);
	}

	private static function executeTrade(DbConnection $db,$userId,$teamId,$type,$shares,$automatic){
		if(!in_array($type,array('buy','sell'),true)||$shares<1)throw new Exception('Ungültiger Börsenauftrag.');
		if(!$automatic&&self::isControlledClub($db,$userId,$teamId))throw new Exception('Aktien eines selbst geführten Vereins können nicht gehandelt werden.');
		self::getAccount($db,$userId);
		$where=$automatic?'team_id = %d':'team_id = %d AND is_listed = 1';
		$r=$db->querySelect('*',self::LISTING,$where,$teamId,1);$l=$r?$r->fetch_array():null;if($r)$r->free();if(!$l)throw new Exception('Dieser Verein ist nicht an der Manager-Börse gelistet.');
		$price=(float)$l['current_price'];$gross=$price*$shares;$fee=$gross*max(0,(float)getConfig('community_stock_fee_percent',1.5))/100;$now=(int)getNowAsTimestamp();$reference=($automatic?'auto_':'trade_').$teamId.'_'.uniqid('',true);
		$db->connection->begin_transaction();
		try{
			$hr=$db->connection->query('SELECT * FROM `'.self::HOLDING.'` WHERE user_id='.$userId.' AND team_id='.$teamId.' FOR UPDATE');$h=$hr?$hr->fetch_assoc():null;if($hr)$hr->free();$owned=(int)($h['shares']??0);
			if($type==='sell'&&$owned<$shares)throw new Exception('Im Depot befinden sich nicht genügend Anteile.');
			$ar=$db->connection->query('SELECT cash_balance FROM `'.self::ACCOUNT.'` WHERE user_id='.$userId.' FOR UPDATE');$a=$ar?$ar->fetch_assoc():null;if($ar)$ar->free();$oldBalance=(float)($a['cash_balance']??0);
			$amount=$type==='buy'?-($gross+$fee):($gross-$fee);$newBalance=$oldBalance+$amount;if($newBalance<-.001)throw new Exception('Das Privatvermögen reicht für diesen Kauf nicht aus.');
			$earned=$amount>0?$amount:0;$spent=$amount<0?abs($amount):0;
			$sql='UPDATE `'.self::ACCOUNT.'` SET cash_balance='.self::money($newBalance).',lifetime_earned=lifetime_earned+'.self::money($earned).',lifetime_spent=lifetime_spent+'.self::money($spent).',season_earned=season_earned+'.self::money($earned).',season_spent=season_spent+'.self::money($spent).',updated_at='.$now.' WHERE user_id='.$userId;
			if(!$db->connection->query($sql))throw new Exception($db->connection->error);
			if($type==='buy'){$newShares=$owned+$shares;$newCost=(float)($h['invested_total']??0)+$gross+$fee;$avg=$newCost/max(1,$newShares);$profit=0;$realized=(float)($h['realized_profit']??0);$description='Kauf von '.$shares.' virtuellen Vereinsanteilen';}
			else{$avg=(float)($h['avg_price']??0);$profit=($gross-$fee)-($avg*$shares);$newShares=$owned-$shares;$newCost=max(0,(float)($h['invested_total']??0)-($avg*$shares));$realized=(float)($h['realized_profit']??0)+$profit;if($newShares===0)$avg=0;$description=$automatic?'Automatischer Verkauf bei Vereinsübernahme':'Verkauf von '.$shares.' virtuellen Vereinsanteilen';}
			$data=array('shares'=>(string)$newShares,'avg_price'=>self::money($avg),'invested_total'=>self::money($newCost),'realized_profit'=>self::money($realized),'updated_at'=>(string)$now);
			if($h)$db->queryUpdate($data,self::HOLDING,'user_id = %d AND team_id = %d',array($userId,$teamId));else{$data['user_id']=(string)$userId;$data['team_id']=(string)$teamId;$db->queryInsert($data,self::HOLDING);}
			$db->queryInsert(array('user_id'=>(string)$userId,'amount'=>self::money($amount),'balance_after'=>self::money($newBalance),'type'=>$automatic?'stock_auto_sell':($type==='buy'?'stock_buy':'stock_sell'),'reference_key'=>$reference,'description'=>$description,'created_at'=>(string)$now),self::LEDGER);
			$db->queryInsert(array('user_id'=>(string)$userId,'team_id'=>(string)$teamId,'trade_type'=>$type,'shares'=>(string)$shares,'unit_price'=>self::money($price),'gross_amount'=>self::money($gross),'fee_amount'=>self::money($fee),'net_amount'=>self::money($amount),'realized_profit'=>self::money($profit),'created_at'=>(string)$now),self::TRADE);
			$db->connection->commit();
		}catch(Throwable $e){$db->connection->rollback();throw $e;}
	}

	public static function autoSellControlledClubs(DbConnection $db,$userId){
		$r=$db->querySelect('H.team_id,H.shares',''.self::HOLDING.' H INNER JOIN verein V ON V.id=H.team_id','H.user_id = %d AND H.shares > 0 AND V.user_id = %d',array((int)$userId,(int)$userId));
		$rows=array();while($x=$r->fetch_array())$rows[]=$x;$r->free();foreach($rows as $x)self::tradeAutoSell($db,(int)$userId,(int)$x['team_id'],(int)$x['shares']);
	}

	private static function tradeAutoSell(DbConnection $db,$userId,$teamId,$shares){
		self::executeTrade($db,$userId,$teamId,'sell',$shares,true);
	}

	private static function isControlledClub(DbConnection $db,$userId,$teamId){$r=$db->querySelect('id','verein','id = %d AND user_id = %d AND status = 1',array($teamId,$userId),1);$row=$r?$r->fetch_array():null;if($r)$r->free();return(bool)$row;}

	public static function getPredictionRows(DbConnection $db,$userId,$scope='mine'){
		$where="P.user_id=".(int)$userId;
		if($scope==='results')$where.=" AND P.status='settled'";else $where.=" AND P.status='open'";
		$sql="SELECT P.*,M.datum,M.home_tore,M.gast_tore,M.spieltyp,COALESCE(L.name,M.pokalname,'Pflichtspiel') competition,H.name home_name,H.bild home_logo,G.name away_name,G.bild away_logo FROM ".self::PREDICTION." P INNER JOIN spiel M ON M.id=P.match_id INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein LEFT JOIN liga L ON L.id=M.liga_id WHERE ".$where." ORDER BY M.datum ".($scope==='results'?'DESC':'ASC')." LIMIT 100";
		$r=@$db->connection->query($sql);$out=array();if($r){while($x=$r->fetch_assoc())$out[]=$x;$r->free();}return $out;
	}

	public static function getTipRankings(DbConnection $db){
		$sql="SELECT U.id,U.nick,COALESCE(SUM(P.points),0) points,SUM(P.points=3) exact,SUM(P.points=1) tendency,COUNT(*) tips,COALESCE(SUM(P.reward),0) reward FROM ".self::PREDICTION." P INNER JOIN user U ON U.id=P.user_id WHERE P.status='settled' GROUP BY U.id,U.nick ORDER BY points DESC,exact DESC,reward DESC LIMIT 50";
		$r=@$db->connection->query($sql);$out=array();$rank=1;if($r){while($x=$r->fetch_assoc()){$x['rank']=$rank++;$out[]=$x;}$r->free();}return $out;
	}

	public static function getPortfolio(DbConnection $db,$userId){
		$sql="SELECT H.*,S.symbol,S.current_price,S.previous_price,S.is_listed,V.name team_name,V.bild team_logo,L.name league_name,(H.shares*S.current_price) market_value,((S.current_price-H.avg_price)*H.shares) unrealized_profit FROM ".self::HOLDING." H INNER JOIN ".self::LISTING." S ON S.team_id=H.team_id INNER JOIN verein V ON V.id=H.team_id LEFT JOIN liga L ON L.id=V.liga_id WHERE H.user_id=".(int)$userId." AND H.shares>0 ORDER BY market_value DESC";
		$r=@$db->connection->query($sql);$rows=array();$value=0;$invested=0;$shares=0;if($r){while($x=$r->fetch_assoc()){$rows[]=$x;$value+=(float)$x['market_value'];$invested+=(float)$x['invested_total'];$shares+=(int)$x['shares'];}$r->free();}return array('rows'=>$rows,'value'=>$value,'invested'=>$invested,'profit'=>$value-$invested,'shares'=>$shares);
	}

	public static function getIncomeSummary(DbConnection $db,$userId){
		$r=$db->querySelect('type,COUNT(*) entries,COALESCE(SUM(amount),0) total',self::LEDGER,'user_id = %d AND amount > 0 GROUP BY type ORDER BY total DESC',(int)$userId);$out=array();while($x=$r->fetch_array())$out[]=$x;$r->free();return $out;
	}

	public static function getInvestmentRankings(DbConnection $db){
		$sql="SELECT U.id,U.nick,COALESCE(SUM(H.shares),0) shares,COALESCE(SUM(H.shares*S.current_price),0) depot,COALESCE(SUM(H.invested_total),0) invested,COALESCE(SUM(H.realized_profit+(S.current_price-H.avg_price)*H.shares),0) profit FROM user U INNER JOIN ".self::HOLDING." H ON H.user_id=U.id INNER JOIN ".self::LISTING." S ON S.team_id=H.team_id GROUP BY U.id,U.nick HAVING invested>0 ORDER BY (profit/invested) DESC LIMIT 50";
		$r=@$db->connection->query($sql);$returns=array();if($r){while($x=$r->fetch_assoc()){$x['return_pct']=(float)$x['invested']>0?(float)$x['profit']/(float)$x['invested']*100:0;$returns[]=$x;}$r->free();}
		$shares=$returns;usort($shares,function($a,$b){return (int)$b['shares']-(int)$a['shares'];});return array('returns'=>$returns,'shares'=>$shares);
	}

	public static function getBonuses(DbConnection $db,$userId){
		$defs=array('youth_scouting'=>array('Jugendscouting-Gutschein',5000,'Ein Suchauftrag ohne Scoutingkosten.'),'youth_camp'=>array('Jugendcamp-Gutschein',25000,'Ein Jugendcamp ohne Startkosten.'),'training_camp'=>array('Trainingslager-Gutschein',15000,'Ein Trainingslager ohne Vereinskosten.'),'campus'=>array('Campus-Baugutschein',40000,'25 % Zuschuss zu einem Infrastrukturprojekt.'),'fanshop'=>array('Fanshop-Sonderaktion',10000,'Eine Sonderkollektion ohne Startkosten.'));
		$season=date('Y',(int)getNowAsTimestamp());$r=$db->querySelect('reference_key',self::LEDGER,"user_id = %d AND type = 'bonus_redemption' AND reference_key LIKE '%s'",array((int)$userId,$season.'_%'));$used=array();while($x=$r->fetch_array())$used[(string)$x['reference_key']]=true;$r->free();$out=array();foreach($defs as $key=>$d)$out[]=array('key'=>$key,'label'=>$d[0],'cost'=>$d[1],'description'=>$d[2],'redeemed'=>isset($used[$season.'_'.$key]));return $out;
	}

	public static function redeemBonus(DbConnection $db,$userId,$bonus){
		$costs=array('youth_scouting'=>5000,'youth_camp'=>25000,'training_camp'=>15000,'campus'=>40000,'fanshop'=>10000);if(!isset($costs[$bonus]))throw new Exception('Unbekannter Manager-Bonus.');$ref=date('Y',(int)getNowAsTimestamp()).'_'.$bonus;if(!self::award($db,(int)$userId,-$costs[$bonus],'bonus_redemption',$ref,'Manager-Bonus: '.$bonus))throw new Exception('Dieser Bonus wurde in der laufenden Saison bereits eingelöst.');return true;
	}

	public static function getDashboard(DbConnection $db,$userId){
		$account=self::getAccount($db,$userId);self::rewardDailyLogin($db,$userId);$account=self::getAccount($db,$userId);$listings=self::getListings($db,$userId);$portfolio=self::getPortfolio($db,$userId);
		$r=$db->querySelect('COALESCE(SUM(points),0) AS points,COUNT(*) AS tips,SUM(points=3) AS exact,SUM(points=1) AS tendency',self::PREDICTION,"user_id = %d AND status = 'settled'",(int)$userId,1);$tips=$r?$r->fetch_array():array();if($r)$r->free();
		$r=$db->querySelect('T.*,V.name AS team_name,V.bild AS team_logo',self::TRADE.' T INNER JOIN verein V ON V.id=T.team_id','T.user_id = %d ORDER BY T.created_at DESC',(int)$userId,20);$trades=array();while($x=$r->fetch_array())$trades[]=$x;$r->free();
		$r=$db->querySelect('*',self::LEDGER,'user_id = %d ORDER BY created_at DESC',(int)$userId,30);$ledger=array();while($x=$r->fetch_array())$ledger[]=$x;$r->free();
		$investmentRankings=self::getInvestmentRankings($db);
		$market=array('listed'=>count($listings),'winners'=>0,'losers'=>0,'unchanged'=>0,'average_change'=>0.0,'best'=>null,'worst'=>null);
		$changeSum=0.0;
		foreach($listings as $listing){
			$change=(float)($listing['change_today']??0);$changeSum+=$change;
			if($change>.0001)$market['winners']++;elseif($change<-.0001)$market['losers']++;else$market['unchanged']++;
			if($market['best']===null||$change>(float)$market['best']['change_today'])$market['best']=$listing;
			if($market['worst']===null||$change<(float)$market['worst']['change_today'])$market['worst']=$listing;
		}
		if($market['listed']>0)$market['average_change']=$changeSum/$market['listed'];
		$openingCash=(float)($account['cash_balance']??0)-(float)($account['season_earned']??0)+(float)($account['season_spent']??0);
		return array('account'=>$account,'opening_cash'=>$openingCash,'listings'=>$listings,'market_summary'=>$market,'portfolio'=>$portfolio['rows'],'portfolio_value'=>$portfolio['value'],'invested'=>$portfolio['invested'],'portfolio_profit'=>$portfolio['profit'],'portfolio_shares'=>$portfolio['shares'],'tips'=>$tips,'weekly_matches'=>self::getWeeklyMatches($db,$userId),'my_tips'=>self::getPredictionRows($db,$userId,'mine'),'tip_results'=>self::getPredictionRows($db,$userId,'results'),'tip_rankings'=>self::getTipRankings($db),'trades'=>$trades,'ledger'=>$ledger,'income_summary'=>self::getIncomeSummary($db,$userId),'bonuses'=>self::getBonuses($db,$userId),'rankings'=>self::getRankings($db,$userId),'investment_rankings'=>$investmentRankings);
	}

	public static function getRankings(DbConnection $db,$userId){
		$sql="SELECT U.id,U.nick,A.cash_balance,COALESCE(SUM(H.shares*S.current_price),0) AS depot,(A.cash_balance+COALESCE(SUM(H.shares*S.current_price),0)) AS wealth FROM ".self::ACCOUNT." A INNER JOIN user U ON U.id=A.user_id LEFT JOIN ".self::HOLDING." H ON H.user_id=A.user_id LEFT JOIN ".self::LISTING." S ON S.team_id=H.team_id GROUP BY U.id,U.nick,A.cash_balance ORDER BY wealth DESC LIMIT 50";
		$r=@$db->connection->query($sql);$out=array();$rank=1;if($r){while($x=$r->fetch_assoc()){$x['rank']=$rank++;$out[]=$x;}$r->free();}return $out;
	}

	private static function tendency($h,$a){return $h===$a?0:($h>$a?1:-1);}
	public static function awardCareerEvent(DbConnection $db,$userId,$eventType,$referenceKey,$description=''){
		$map=array('championship'=>'community_reward_championship','cup_title'=>'community_reward_cup_title','international_title'=>'community_reward_international_title','manager_month'=>'community_reward_manager_month','manager_year'=>'community_reward_manager_year');
		if(!isset($map[$eventType])||!self::isSchemaReady($db))return false;
		$defaults=array('championship'=>500,'cup_title'=>500,'international_title'=>750,'manager_month'=>250,'manager_year'=>1000);
		return self::award($db,(int)$userId,max(0,(float)getConfig($map[$eventType],$defaults[$eventType])),$eventType,(string)$referenceKey,$description!==''?$description:'Karriereprämie');
	}
	private static function money($value){return number_format((float)$value,2,'.','');}
}

?>
