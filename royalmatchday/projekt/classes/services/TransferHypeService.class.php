<?php
/** One-time, deterministic economic and emotional aftermath of a completed transfer. */
class TransferHypeService {
	const TABLE = 'transfer_hype_result';

	public static function createForCompletedTransfer(WebSoccer $websoccer, DbConnection $db, array $offer, array $player, array $seller, array $buyer) {
		$offerId = (int) ($offer['id'] ?? 0);
		if ($offerId < 1) { return null; }
		$transferId = (int) ($offer['__transfer_id'] ?? 0);
		if (!$transferId) { return null; }
		$db->connection->begin_transaction();
		try {
			$lock = $db->querySelect('*','transfer','id = %d FOR UPDATE',$transferId);
			$transfer = $lock->fetch_assoc();
			$lock->free();
			if (!$transfer || !empty($transfer['reversed_at'])) {
				$db->connection->rollback();
				return null;
			}
			$existing = self::get($db, $offerId);
			if ($existing) {
				$db->connection->commit();
				return $existing;
			}
			$clubId = (int) $offer['sender_club_id'];
			$clubLock = $db->querySelect('id','verein','id = %d FOR UPDATE',$clubId);
			$clubLock->free();
			$payload = self::buildPayload($offer, $player, $seller, $buyer, self::internalNewsrooms($db));
			self::applySquadNumberEffect($db, $payload, $clubId, (int) $offer['player_id']);
			self::applyEffects($websoccer, $db, $payload, (int) $offer['sender_user_id'], $clubId);
			$db->queryInsert([
				'offer_id'=>$offerId, 'player_id'=>(int) $offer['player_id'], 'buyer_club_id'=>$clubId,
				'buyer_user_id'=>(int) $offer['sender_user_id'], 'hype_score'=>(int) $payload['hype_score'],
				'payload_json'=>json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
				'created_at'=>getNowAsTimestamp(),
			], self::TABLE);
			if (!$db->connection->commit()) { throw new RuntimeException('Transferauswirkungen konnten nicht gespeichert werden.'); }
			return $payload;
		} catch (Throwable $error) {
			$db->connection->rollback();
			throw $error;
		}
	}

	/** Prestige numbers are a small merchandising signal, never a second transfer payout. */
	private static function applySquadNumberEffect(DbConnection $db, array &$payload, $clubId, $playerId) {
		$payload['shirt_number'] = 0;
		$payload['shirt_number_effect'] = '';
		if ($clubId < 1 || $playerId < 1 || !class_exists('SquadNumberService')) { return; }
		try {
			$numberData = SquadNumberService::getPlayerNumberPayload($db, $clubId, $playerId);
			$number = (int)($numberData['number']??0);
			$payload['shirt_number'] = $number;
			if (!in_array($number, array(7, 9, 10), true)) { return; }
			$factor = $number === 10 ? 1.12 : 1.08;
			$previousPreorders = max(1, (int)$payload['jersey_preorders']);
			$averageShirtRevenue = max(55, min(85, (int)round((int)$payload['fanshop_revenue'] / $previousPreorders)));
			$payload['jersey_preorders'] = max(1, (int)round($previousPreorders * $factor));
			$payload['fanshop_revenue'] = (int)$payload['jersey_preorders'] * $averageShirtRevenue;
			$payload['hype_score'] = min(100, (int)$payload['hype_score'] + ($number === 10 ? 2 : 1));
			if ($number === 10 && (int)$payload['hype_score'] >= 65) {
				$payload['fan_popularity_delta'] = min(5, (int)$payload['fan_popularity_delta'] + 1);
			}
			$payload['shirt_number_effect'] = 'Prestige-Rückennummer #' . $number;
		} catch (Throwable $ignored) {}
	}

	/** Builds the presentation without touching the database. */
	public static function buildPayload(array $offer, array $player, array $seller, array $buyer, array $internalNewsrooms = array()) {
		$offerId = (int) ($offer['id'] ?? 0);
		$strength = max(1, (int) ($player['player_strength'] ?? $player['w_staerke'] ?? 1));
		$marketValue = max(0, (int) ($player['player_marketvalue'] ?? $player['marktwert'] ?? 0));
		$age = max(15, (int) ($player['player_age'] ?? 25));
		$fee = max(0, (int) ($offer['offer_amount'] ?? 0));
		$seed = abs((int) crc32($offerId . ':' . (int) ($offer['player_id'] ?? 0) . ':' . (int) ($offer['sender_club_id'] ?? 0)));
		$marketPoints = $marketValue > 0 ? min(24, (int) round(log10(max(10, $marketValue)) * 4)) : 1;
		$agePoints = max(1, 10 - (int) floor(abs(26 - $age) / 2));
		$hype = max(8, min(100, (int) round($strength * .62 + $marketPoints + $agePoints + ($seed % 11) - 8)));
		$priceRatio = $marketValue > 0 ? $fee / $marketValue : 1.0;
		$popDelta = (int) round(($hype - 48) / 18);
		if ($priceRatio > 1.65) { $popDelta -= 3; }
		elseif ($priceRatio > 1.3) { $popDelta -= 1; }
		elseif ($priceRatio < .85) { $popDelta += 1; }
		$popDelta = max(-4, min(5, $popDelta));
		$newFans = max(40, (int) round(($hype * $hype) * (0.34 + (($seed % 29) / 100))));
		if ($popDelta < 0) { $newFans = (int) round($newFans * .45); }
		$jerseys = max(15, (int) round($newFans * (.075 + (($seed % 8) / 100)) + $hype * 4));
		$fanshopRevenue = $jerseys * (55 + ($seed % 31));
		$clubValueEffect = (int) round(($marketValue * (.04 + $hype / 1000)) + $newFans * 260);
		$sponsorBonus = $hype >= 78 ? (int) (floor(($hype * 3600 + ($seed % 140000)) / 10000) * 10000) : 0;
		$country = trim((string) ($player['player_nationality'] ?? $player['nation'] ?? 'International'));
		if ($country === '') { $country = 'International'; }
		$region = self::regionForCountry($country);
		$countryFans = (int) round($newFans * .58);
		$regionFans = max(0, $newFans - $countryFans);
		$name = trim((string) ($player['player_pseudonym'] ?? ''));
		if ($name === '') { $name = trim((string) ($player['player_firstname'] ?? '') . ' ' . (string) ($player['player_lastname'] ?? '')); }
		return array(
			'offer_id'=>$offerId, 'hype_score'=>$hype, 'player_id'=>(int)($offer['player_id']??0), 'player_name'=>$name,
			'buyer_user_id'=>(int)($offer['sender_user_id']??0),
			'player_picture'=>(string)($player['player_picture']??''), 'player_strength'=>$strength, 'player_age'=>$age,
			'old_club'=>array('id'=>(int)($offer['receiver_club_id']??0),'name'=>(string)($seller['team_name']??$seller['name']??''),'logo'=>(string)($seller['team_picture']??$seller['team_logo']??$seller['bild']??'')),
			'new_club'=>array('id'=>(int)($offer['sender_club_id']??0),'name'=>(string)($buyer['team_name']??$buyer['name']??''),'logo'=>(string)($buyer['team_picture']??$buyer['team_logo']??$buyer['bild']??'')),
			'transfer_id'=>(int)($offer['__transfer_id']??0),
			'fee'=>$fee, 'contract_seasons'=>max(1,(int)($offer['contract_matches']??1)), 'salary'=>max(0,(int)($offer['contract_salary']??0)),
			'transfer_terms'=>self::transferTerms($offer),
			'fan_popularity_delta'=>$popDelta, 'new_fans'=>$newFans, 'jersey_preorders'=>$jerseys,
			'fanshop_revenue'=>$fanshopRevenue, 'club_value_effect'=>$clubValueEffect, 'sponsor_bonus'=>$sponsorBonus,
			'country'=>$country, 'region'=>$region, 'country_fans'=>$countryFans, 'region_fans'=>$regionFans,
			'fan_reactions'=>self::fanReactions($name, $fee, $hype, $popDelta, $seed),
			'media_reactions'=>self::mediaReactions($name, (string)($buyer['team_name']??$buyer['name']??''), $fee, $hype, $seed, $internalNewsrooms),
			'created_at'=>getNowAsTimestamp()
		);
	}

	public static function get(DbConnection $db, $offerId) {
		$r = $db->querySelect('*', self::TABLE, 'offer_id = %d', (int)$offerId, 1);
		$row = $r ? $r->fetch_array() : null; if ($r) { $r->free(); }
		if (!$row) { return null; }
		$data = json_decode((string)$row['payload_json'], true);
		return is_array($data) ? $data : null;
	}

	public static function buyerUserId(DbConnection $db, $offerId) {
		$r=$db->querySelect('buyer_user_id',self::TABLE,'offer_id = %d',(int)$offerId,1); $row=$r?$r->fetch_array():null; if($r){$r->free();}
		return $row ? (int)$row['buyer_user_id'] : 0;
	}

	/** Finds the persisted presentation belonging to a completed transfer. */
	public static function findForCompletedTransfer(DbConnection $db, $transferId, $playerId, $buyerClubId, $transferDate = 0) {
		$playerId = (int) $playerId; $buyerClubId = (int) $buyerClubId; $transferId = (int) $transferId;
		if ($playerId < 1 || $buyerClubId < 1) { return null; }
		$order = $transferDate > 0 ? 'ABS(created_at - '.(int)$transferDate.') ASC, created_at DESC' : 'created_at DESC';
		$exact = $transferId > 0
			? " AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(payload_json),payload_json,'{}'),'$.transfer_id')) = '" . $transferId . "'" : '';
		$r = @$db->connection->query('SELECT payload_json FROM `'.self::TABLE.'` WHERE player_id='.$playerId.' AND buyer_club_id='.$buyerClubId.$exact.' ORDER BY '.$order.' LIMIT 1');
		if (!$r) { return null; }
		$best = null;
		while ($row = $r->fetch_assoc()) {
			$data = json_decode((string)($row['payload_json'] ?? ''), true);
			if (!is_array($data)) { continue; }
			if ($transferId < 1 || (int)($data['transfer_id'] ?? 0) === $transferId) { $best = $data; break; }
		}
		$r->free();
		return is_array($best) ? $best : null;
	}


	private static function transferTerms(array $offer) {
		$exchange = array();
		foreach ((array)($offer['__forum_exchange_lines'] ?? array()) as $line) { if (trim((string)$line) !== '') { $exchange[] = trim((string)$line); } }
		return array(
			'is_loan'=>(string)($offer['loan_enabled']??'0')==='1',
			'amount'=>(int)($offer['offer_amount']??0), 'installment_seasons'=>max(1,(int)($offer['installment_seasons']??1)),
			'resale_bonus_pct'=>(int)($offer['weiterverkauf_bonus_pct']??0),
			'performance_metric'=>(string)($offer['leistungsbonus_typ']??''), 'performance_target'=>(int)($offer['leistungsbonus_schwelle']??0), 'performance_bonus_amount'=>(int)($offer['leistungsbonus_betrag']??0),
			'exchange_players'=>$exchange, 'comment'=>(string)($offer['offer_comment']??$offer['comment']??''),
			'loan_seasons'=>(int)($offer['loan_seasons']??0), 'loan_fee'=>(int)($offer['loan_fee']??0), 'loan_salary_share_pct'=>(int)($offer['loan_salary_share_pct']??0), 'loan_min_play_pct'=>(int)($offer['loan_min_play_pct']??0),
			'loan_buy_option_price'=>(int)($offer['loan_buy_option_price']??0), 'loan_buy_option_installment_seasons'=>(int)($offer['loan_buy_option_installment_seasons']??1),
			'loan_buy_obligation'=>(string)($offer['loan_buy_obligation']??'0')==='1', 'loan_buy_obligation_price'=>(int)($offer['loan_buy_obligation_price']??0), 'loan_buy_obligation_installment_seasons'=>(int)($offer['loan_buy_obligation_installment_seasons']??1),
			'contract_seasons'=>max(1,(int)($offer['contract_matches']??1)), 'contract_salary'=>(int)($offer['contract_salary']??0),
			'contract_goal_bonus'=>(int)($offer['contract_goal_bonus']??0), 'contract_appearance_bonus'=>(int)($offer['contract_appearance_bonus']??0), 'contract_assist_bonus'=>(int)($offer['contract_assist_bonus']??0),
			'contract_title_bonus'=>(int)($offer['contract_title_bonus']??0), 'contract_clean_sheet_bonus'=>(int)($offer['contract_clean_sheet_bonus']??0), 'contract_release_clause'=>(int)($offer['contract_release_clause']??0)
		);
	}

	private static function internalNewsrooms(DbConnection $db) {
		$out = array();
		try {
			if (class_exists('MediaCenterDataService')) {
				foreach (MediaCenterDataService::getNewsrooms($db, 8) as $room) {
					$out[] = array('name'=>(string)($room['name']??''),'logo'=>(string)($room['logo']??''),'color'=>(string)($room['color']??'#efbc54'));
				}
			}
		} catch (Throwable $ignored) {}
		return $out;
	}

	private static function applyEffects(WebSoccer $websoccer, DbConnection $db, array &$p, $userId, $clubId) {
		if ($userId > 0) {
			$r=$db->querySelect('fanbeliebtheit','user','id = %d FOR UPDATE',$userId); $u=$r?$r->fetch_array():null; if($r){$r->free();}
			$current=$u?(int)$u['fanbeliebtheit']:50;
			$next = max(1,min(100,$current+(int) $p['fan_popularity_delta']));
			$p['applied_user_popularity_delta'] = $u ? $next - $current : 0;
			$db->queryUpdate(['fanbeliebtheit'=>$next],'user','id = %d',$userId);
		}
		if ($clubId > 0) {
			$p['applied_club_fans'] = 0;
			$p['applied_profile_fans'] = 0;
			if (self::columnExists($db, 'verein', 'fans')) {
				$p['applied_club_fans'] = (int) $p['new_fans'];
				@$db->connection->query('UPDATE `verein` SET `fans`=GREATEST(0,COALESCE(`fans`,0)+'.(int)$p['new_fans'].') WHERE `id`='.(int)$clubId);
			}
			$exists=@$db->connection->query("SHOW TABLES LIKE 'club_fan_profile'");
			if($exists && $exists->num_rows>0){ $db->connection->query('UPDATE `club_fan_profile` SET `fans_total`=GREATEST(0,`fans_total`+'.(int)$p['new_fans'].'),`last_growth_pct`='.(float)$p['fan_popularity_delta'].',`updated_ts`='.getNowAsTimestamp().' WHERE `club_id`='.(int)$clubId); $p['applied_profile_fans'] = $db->connection->affected_rows ? (int) $p['new_fans'] : 0; }
			if($exists){$exists->free();}
			if ((int) $p['sponsor_bonus'] > 0) {
				$booked = BankAccountDataService::bookCredit($websoccer,$db,$clubId,(int) $p['sponsor_bonus'],
					'transfer_hype_sponsor_bonus_subject',(string) $p['player_name'],[
						'source_system'=>'transfer','reference_type'=>'transfer','reference_id'=>(int) $p['transfer_id'],
						'reference_player_id'=>(int) $p['player_id'],
						'idempotency_key'=>'transfer-hype:' . (int) $p['transfer_id'],
						'season_id'=>self::currentLeagueSeason($db,$clubId),
					],true);
				if (!$booked) { $p['sponsor_bonus'] = 0; }
			}
		}
	}

	/** Reverse only the amounts that this transfer actually applied, preserving intervening changes. */
	public static function reverseEffects(WebSoccer $websoccer, DbConnection $db, array $transfer) {
		$club = (int) $transfer['buyer_club_id'];
		$transferId = (int) $transfer['id'];
		$payload = self::findForCompletedTransfer($db,$transferId,(int) $transfer['spieler_id'],$club,(int) $transfer['datum']);
		if (!$payload || !array_key_exists('applied_club_fans',$payload)) { return; }
		if ((int) $payload['sponsor_bonus'] > 0) {
			if (!BankAccountDataService::bookDebit($websoccer,$db,$club,(int) $payload['sponsor_bonus'],'transfer_reversal_subject',
					'Transfer-Hype', ['source_system'=>'transfer','reference_type'=>'transfer','reference_id'=>$transferId,
					'idempotency_key'=>'transfer-hype-reversal:' . $transferId,'force'=>true],true)) {
				throw new RuntimeException('Der Transfer-Sponsorenbonus konnte nicht storniert werden.');
			}
		}
		$popularity = (int) ($payload['applied_user_popularity_delta'] ?? 0);
		$user = (int) ($payload['buyer_user_id'] ?? 0);
		if ($user && $popularity) {
			$db->connection->query("UPDATE user SET fanbeliebtheit=GREATEST(1,LEAST(100,fanbeliebtheit-($popularity))) WHERE id=$user");
		}
		$clubFans = (int) $payload['applied_club_fans'];
		if ($clubFans) {
			$db->connection->query("UPDATE verein SET fans=GREATEST(0,COALESCE(fans,0)-$clubFans) WHERE id=$club");
		}
		$profileFans = (int) ($payload['applied_profile_fans'] ?? 0);
		if ($profileFans) {
			$db->connection->query("UPDATE club_fan_profile SET fans_total=GREATEST(0,fans_total-$profileFans) WHERE club_id=$club");
		}
	}

	private static function currentLeagueSeason(DbConnection $db, int $clubId): int {
		try {
			$result = $db->querySelect('S.id','saison S JOIN verein V ON V.liga_id=S.liga_id',
				"V.id = %d AND S.beendet = '0' ORDER BY S.id DESC",$clubId,1);
			$season = (int) ($result->fetch_assoc()['id'] ?? 0);
			$result->free();
			return $season;
		} catch (Throwable $ignored) {
			return 0;
		}
	}

	private static function columnExists(DbConnection $db, $table, $column) {
		$q = @$db->connection->query("SHOW COLUMNS FROM `" . $db->connection->real_escape_string((string) $table)
			. "` LIKE '" . $db->connection->real_escape_string((string) $column) . "'");
		if (!$q) { return false; }
		$exists = $q->num_rows > 0;
		$q->free();
		return $exists;
	}

	private static function regionForCountry($country) {
		$c=function_exists('mb_strtolower') ? mb_strtolower($country,'UTF-8') : strtolower($country);
		foreach(array('kolumb','brasil','argentin','uruguay','chile','peru','ecuador','boliv','paraguay','venezuela') as $v){if(strpos($c,$v)!==false)return 'Südamerika';}
		foreach(array('japan','china','korea','indien','indonesia','thailand','vietnam') as $v){if(strpos($c,$v)!==false)return 'Asien';}
		foreach(array('usa','vereinigte staaten','kanada','mexiko') as $v){if(strpos($c,$v)!==false)return 'Nordamerika';}
		foreach(array('marok','senegal','ghana','nigeria','kamerun','ägypt','alger','südafrika','elfenbein') as $v){if(strpos($c,$v)!==false)return 'Afrika';}
		return 'Europa';
	}

	private static function fanReactions($name,$fee,$hype,$delta,$seed) {
		$positive=array('Endlich ein Transfer mit echter Strahlkraft!','Willkommen '.$name.' – auf eine erfolgreiche Zeit!','Das zeigt, wohin der Verein will. Großartig!','Das Trikot ist praktisch schon bestellt.','Ein Spieler mit Leidenschaft und Qualität. Perfekt!','Jetzt greifen wir oben an!','Starker Deal unserer Vereinsführung.','Ich freue mich schon auf den ersten Einsatz.','Genau diese Verstärkung hat uns gefehlt.','Der Name allein elektrisiert das Stadion.');
		$neutral=array('Hoffentlich war er die Ablöse wert.','Spannender Transfer – jetzt muss er es auf dem Platz zeigen.','Großer Name, aber die Erwartungen sind entsprechend hoch.','Ich bin vorsichtig optimistisch.','Die Eingewöhnung wird entscheidend sein.');
		$negative=array('Viel zu teuer! Das Geld muss er erst einmal rechtfertigen.','Für diese Ablöse hätte ich mehr erwartet.','Der Transfer überzeugt mich noch nicht.','Hoffentlich geht dieses Risiko gut.');
		$count=8+($seed%8); $out=array(); $names=array('Maximilian','Tom','Mario','Julia','Leon','Markus','David','Sophie','Jonas','Nina','Emre','Laura','Felix','Amira','Paul');
		for($i=0;$i<$count;$i++){ $roll=($seed+$i*17)%100; if($roll < max(18,58+$delta*7)){ $pool=$positive;$sent='positive'; } elseif($roll<88){$pool=$neutral;$sent='neutral';} else {$pool=$negative;$sent='negative';} $out[]=array('name'=>$names[$i%count($names)],'text'=>$pool[($seed+$i*7)%count($pool)],'sentiment'=>$sent); }
		return $out;
	}

	private static function mediaReactions($name,$club,$fee,$hype,$seed,array $internalNewsrooms=array()) {
		$out = [];
		$internalTexts=array('„Unsere Analyse: '.$name.' kann '.$club.' sportlich sofort weiterhelfen.“','„Der Deal ist perfekt – jetzt zählt die Integration in die Mannschaft.“','„'.$club.' verbindet sportliche Ambition mit wachsender internationaler Reichweite.“');
		$internalCount=min(2,count($internalNewsrooms));
		for($i=0;$i<$internalCount;$i++){
			$room=$internalNewsrooms[($seed+$i)%count($internalNewsrooms)];
			if(trim((string)$room['name'])==='')continue;
			$logo=trim((string)$room['logo']); $logoIsUrl=(bool)preg_match('~^https?://~i',$logo); $logoPath='';
			if($logo!==''&&!$logoIsUrl){ $logoPath=$logo[0]==='/'?$logo:((strpos($logo,'uploads/')===0?'/':'/uploads/media/').$logo); }
			$out[]=array('outlet'=>$room['name'],'logo'=>$logo,'logo_is_url'=>$logoIsUrl,'logo_path'=>$logoPath,'color'=>$room['color'],'internal'=>true,'text'=>$internalTexts[($seed+$i)%count($internalTexts)]);
		}
		return $out;
	}
}
