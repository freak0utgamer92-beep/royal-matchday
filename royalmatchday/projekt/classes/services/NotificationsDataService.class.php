<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Data service for user notifications.
 */
class NotificationsDataService {

	/**
	 * Creates a new unseen notification about any event which shall catch the user's attention.
	 *
	 * @param WebSoccer $websoccer application context.
	 * @param DbConnection $db DB connection.
	 * @param int $userId ID of notification receiver.
	 * @param string $messageKey key of message to display. Can contain place holders in form of {myplaceholder}.
	 * @param array $messageData values of placeholder as an assoc. array. Array keys are message place holders.
	 * @param string $type Optional. Type of notification as a string ID. Can be used for displaying icons or similar in the view layer.
	 * @param string $targetPageId Optional. ID of page to which a link shall be targetting.
	 * @param string $targetPageQueryString Optional. Query string to append to the target page link.
	 * @param int $teamId Optional. ID of team to which this notification is assigned.
	 */
	public static function createNotification(WebSoccer $websoccer, DbConnection $db, $userId, $messageKey,
			$messageData = null, $type = null, $targetPageId = null, $targetPageQueryString = null, $teamId = null) {
		// Technische KI-zu-KI-Transfers haben keinen menschlichen Empfänger.
		if (strtolower(trim((string) $type)) === 'transferoffer' && (int) $teamId > 0) {
			$teamResult = $db->querySelect('user_id', 'verein', 'id = %d', (int) $teamId, 1);
			$notificationTeam = $teamResult ? $teamResult->fetch_array() : null;
			if ($teamResult) $teamResult->free();
			if ($notificationTeam && (int) ($notificationTeam['user_id'] ?? 0) < 1) return;
		}

		// Transfer milestones and official interview events use both the bell and
		// the persistent manager mailbox. Other gameplay events stay in the mailbox.
		self::createMailboxCopy($websoccer, $db, $userId, $messageKey, $messageData, $type, $targetPageId, $targetPageQueryString, $teamId);
		if (!in_array(strtolower(trim((string) $type)), array('transferoffer','interview','forum','forum-mention','forum-reaction','chat-mention','chat-watch','chat-reply','chat-moderation'), true)) {
			return;
		}

		$columns = array(
				'user_id' => $userId,
				'eventdate' => getNowAsTimestamp(),
				'message_key' => $messageKey
				);

		if ($messageData != null) {
			$columns['message_data'] = json_encode($messageData);
		}

		if ($type != null) {
			$columns['eventtype'] = $type;
		}

		if ($targetPageId != null) {
			$columns['target_pageid'] = $targetPageId;
		}

		if ($targetPageQueryString != null) {
			$columns['target_querystr'] = $targetPageQueryString;
		}

		if ($teamId != null) {
			$columns['team_id'] = $teamId;
		}

		$duplicateWhere = "user_id = %d AND seen = '0' AND eventdate >= %d AND CONVERT(message_key USING utf8mb4) = CONVERT('%s' USING utf8mb4)"
			. " AND CONVERT(IFNULL(message_data, '') USING utf8mb4) = CONVERT('%s' USING utf8mb4)"
			. " AND CONVERT(IFNULL(eventtype, '') USING utf8mb4) = CONVERT('%s' USING utf8mb4)"
			. " AND CONVERT(IFNULL(target_pageid, '') USING utf8mb4) = CONVERT('%s' USING utf8mb4)"
			. " AND CONVERT(IFNULL(target_querystr, '') USING utf8mb4) = CONVERT('%s' USING utf8mb4)"
			. " AND IFNULL(team_id, 0) = %d";
		$duplicateResult = $db->querySelect(
			'id',
			'notification',
			$duplicateWhere,
			array(
				(int) $userId,
				getNowAsTimestamp() - 86400,
				(string) $messageKey,
				(string) ($columns['message_data'] ?? ''),
				(string) ($type ?? ''),
				(string) ($targetPageId ?? ''),
				(string) ($targetPageQueryString ?? ''),
				(int) ($teamId ?? 0),
			),
			1
		);
		$duplicateRow = $duplicateResult ? $duplicateResult->fetch_array() : null;
		if ($duplicateResult) {
			$duplicateResult->free();
		}
		if ($duplicateRow) {
			return;
		}

		$db->queryInsert($columns,'notification');
	}

	private static function createMailboxCopy(WebSoccer $websoccer, DbConnection $db, $userId, $messageKey, $messageData, $type, $targetPageId, $targetPageQueryString, $teamId) {
		if (!class_exists('MessagesDataService') || !getConfig('messages_enabled') || (int) $userId < 1) return;
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			$r = $db->querySelect('id', 'verein', "COALESCE(user_id_actual,user_id) = %d AND status = '1' AND nationalteam != '1' ORDER BY id ASC", (int) $userId, 1);
			$row = $r ? $r->fetch_array() : null;
			if ($r) $r->free();
			$teamId = (int) ($row['id'] ?? 0);
		}

		$text = self::renderNotificationText((string) $messageKey, is_array($messageData) ? $messageData : array());
		$needle = strtolower((string) $messageKey . ' ' . (string) $type);
		$category = 'system'; $sender = 'Vereinsbüro'; $subject = 'Neue Vereinsmitteilung'; $priority = 'info'; $group = '';
		if ($type === 'support_ticket') {
			$sender = 'RMD Support';
			$subject = $messageKey === 'support_help_incident_update' ? 'RMD Systemstatus aktualisiert' : 'Update zu deiner Supportanfrage';
			$priority = 'important';
		} elseif (strpos($needle, 'interview') !== false || strpos($needle, 'ftg-presse') !== false || strpos($needle, 'presseanfrage') !== false) {
			$category = 'interviews'; $sender = 'FTG Presse'; $subject = 'Presse & Interviews'; $priority = 'important';
		} elseif (strpos($needle, 'transfer') !== false) {
			$category = 'transfers'; $sender = 'Transferzentrale'; $subject = 'Transferstatus aktualisiert'; $priority = 'important';
			if (strpos($needle, 'offerreceived') !== false) $subject = 'Neues Transferangebot eingegangen';
			elseif (strpos($needle, 'countered') !== false) $subject = 'Gegenangebot erhalten';
			elseif (strpos($needle, 'rejected') !== false) $subject = 'Transferangebot abgelehnt';
			elseif (strpos($needle, 'executed') !== false) $subject = 'Transfer abgeschlossen – Spieler ist angekommen';
			elseif (strpos($needle, 'accepted') !== false) $subject = 'Transferangebot angenommen – Vertragsverhandlung möglich';
			elseif (strpos(mb_strtolower($text, 'UTF-8'), 'vertragsangebot angenommen') !== false) $subject = 'Spieler hat das Vertragsangebot angenommen';
		} elseif (strpos($needle, 'sponsor') !== false
				|| strpos($needle, 'stadium_notification_naming_offer') !== false
				|| strpos($needle, 'stadium_notification_ads_offer') !== false) {
			$category = 'sponsors'; $sender = 'Sponsoring-Abteilung'; $subject = 'Sponsoren – Zusammenfassung'; $priority = 'important'; $group = 'sponsors';
		} elseif (strpos($needle, 'halloffame') !== false || strpos($needle, 'award') !== false || strpos($needle, 'badge') !== false) {
			$category = 'awards'; $sender = 'Auszeichnungskomitee'; $subject = 'Auszeichnungen – Zusammenfassung'; $priority = 'important'; $group = 'awards';
		} elseif (str_contains($needle,'suspension') || $type === 'randomevent' && isset($messageData['matches'])) {
			$category = 'sportcourt'; $sender = 'Spielleitung'; $subject = 'Spielersperre'; $priority = 'important';
		} elseif (strpos($needle, 'injur') !== false || strpos($needle, 'medical') !== false || isset($messageData['duration']) && $type === 'randomevent') {
			$category = 'medical'; $sender = 'Medizinische Abteilung'; $subject = 'Medizinischer Bericht'; $priority = 'important';
			if (!empty($messageData['playername']) && (int)($messageData['duration'] ?? 0) > 0) {
				$subject = (string)$messageData['playername'].' fällt verletzungsbedingt aus';
			}
			if (str_contains($needle,'injury_return')) $subject='Spieler wieder verfügbar';
		} elseif (str_contains($needle,'training') || !empty($messageData['mail_change'])) {
			$category = 'training'; $sender = 'Trainingsleitung'; $subject = 'Trainingsbericht';
		} elseif (array_key_exists('mail_booking',is_array($messageData)?$messageData:[])) {
			$category = 'finance'; $sender = 'Geschäftsstelle'; $subject = BankAccountDataService::resolveStatementSubject((string)$messageKey); $priority = 'important';
		} elseif (str_contains($needle,'faneco')) {
			$category = 'fans'; $sender = 'Fanbetreuung'; $subject = 'Entwicklung der Fanbasis';
		} elseif (str_contains($needle,'scout')) {
			$category = 'scouts'; $sender = 'Scouting-Abteilung'; $subject = 'Scouting-Bericht';
		} elseif (strpos($needle, 'stadium') !== false || strpos($needle, 'campus') !== false || strpos($needle, 'construction') !== false) {
			$category = str_contains($needle,'campus') || str_contains($needle,'stadiumenvironment') ? 'campus' : 'stadium';
			$sender = 'Vereinsentwicklung'; $subject = $category === 'campus' ? 'Vereinsgelände' : 'Stadionausbau'; $priority = 'important';
		} elseif (strpos($needle, 'youth') !== false) {
			$category = 'youth'; $sender = 'Jugendleitung'; $subject = 'Nachricht aus der Jugendabteilung';
		} elseif (strpos($needle, 'player_strength_report') !== false) {
			$category = 'scouts'; $sender = 'Datenprüfung'; $subject = 'Stärkemeldung geprüft';
		} elseif (strpos($needle, 'scout') !== false) {
			$category = 'scouts'; $sender = 'Scouting-Abteilung'; $subject = 'Scouting-Bericht';
		} elseif (strpos($needle, 'friendly') !== false) {
			$category = 'competitions'; $sender = 'Spielorganisation'; $subject = 'Freundschaftsspiel';
		} elseif (strpos($needle, 'sportcourt') !== false) {
			$category = 'sportcourt'; $sender = 'Sportgericht'; $subject = 'Entscheidung des Sportgerichts'; $priority = 'important';
		} elseif (strpos($needle, 'federation_activity') !== false || strpos($needle, ' activity') !== false) {
			$category = 'competitions'; $sender = 'Vorstand'; $subject = 'Aufstellungsabgabe und Aktivitätsstatus'; $priority = 'important';
		} elseif (strpos($needle, 'random') !== false || strpos($needle, 'event') !== false) {
			$category = 'events'; $sender = 'Geschäftsstelle'; $subject = 'Vereinsereignis';
		}
		if ($text === '') $text = $subject;
		$actions = array();
		$targetLabel = match ($targetPageId) {
			'player'=>'Spielerprofil öffnen','training'=>'Trainingsübersicht','finances'=>'Saisonfinanzen',
			'stadiumenvironment'=>'Zum Vereinsgelände','stadium'=>'Zum Stadion','sponsor'=>'Sponsoring öffnen',
			'formation'=>'Aufstellung öffnen','injury-list'=>'Medizinische Übersicht','fanshop'=>'Fanshop verwalten',
			'scouting'=>'Scoutingübersicht','staff'=>'Mitarbeiter öffnen',
			default=>'Zum Fachbereich',
		};
		if (trim((string) $targetPageId) !== '') $actions[] = array('label'=>$targetLabel,'page'=>(string) $targetPageId,'query'=>(string) $targetPageQueryString,'primary'=>true);
		$structured = self::eventCard($db,$category,is_array($messageData)?$messageData:[],(string)$targetPageId,(string)$targetPageQueryString,$teamId);
		if (!empty($structured['finance_card']['id'])) {
			array_unshift($actions,['label'=>'Finanzbuchung anzeigen','page'=>'finances',
				'query'=>'tab=journal&season=all&range=all&booking='.(int)$structured['finance_card']['id'],'primary'=>true]);
			if (isset($actions[1])) $actions[1]['primary'] = false;
		}
		if (!empty($structured['building_card'])) {
			$subject = $structured['building_card']['name'].' fertiggestellt';
			if (($structured['building_card']['type'] ?? '') === 'fanshop') $actions[] = ['label'=>'Fanshop verwalten','page'=>'fanshop'];
			$actions[] = ['label'=>'Saisonfinanzen','page'=>'finances'];
		}
		if (!empty($structured['player_change'])) {
			$subject = (string)$messageData['playername'].' · '.$structured['player_change']['label'].' '.($structured['player_change']['after'] >= $structured['player_change']['before'] ? 'verbessert' : 'gesunken');
			$actions[] = ['label'=>'Trainingsübersicht','page'=>'training'];
		}
		$offerId = is_array($messageData) ? (int) ($messageData['offerid'] ?? 0) : 0;
		if ($category === 'transfers' && $offerId > 0) {
			$structured = self::buildTransferMailboxPayload($websoccer,$db,$offerId,(string) $messageKey,(int) $userId,$sender,$subject,$text);
			if (!empty($structured['actions'])) $actions = $structured['actions'];
			if (($structured['transfer_offer']['kind'] ?? '') === 'Leihe') $category = 'loans';
		}
		if ($category === 'sponsors' && !empty($messageData['mail_offers']) && is_array($messageData['mail_offers'])) {
			$structured['sponsor_offers'] = $messageData['mail_offers'];
		}
		if ($category === 'sponsors' && !empty($messageData['mail_stadium_offers'])) {
			$structured['stadium_offers'] = $messageData['mail_stadium_offers'];
			$subject = count($structured['stadium_offers']).' Stadion-Sponsorenangebote';
			$actions = [['label'=>'Stadionangebote vergleichen','page'=>'stadium','query'=>'stadium_tab=sponsoring','primary'=>true]];
			$group = '';
		}
		$payload = array_merge(array(
			'category'=>$category, 'priority'=>$priority,
			'action_required'=>((in_array($category,['transfers','loans'],true) && strpos($needle, 'executed') === false && strpos($needle, 'rejected') === false) || !empty($structured['sponsor_offers']) || !empty($structured['stadium_offers']) || ($category === 'interviews' && strpos($needle, 'veröffentlicht') === false && strpos($needle, 'abgelehnt') === false && strpos($needle, 'abgelaufen') === false)),
			'actions'=>$actions
		), $structured);
		MessagesDataService::createManagerInboxMessage($db, (int) $userId, $teamId, $sender, $subject, $text, $payload, $group);
	}

	private static function eventCard(DbConnection $db,string $category,array $data,string $page,string $query,int $team): array {
		$fields = match ($category) {
			'medical','sportcourt'=>['injury'=>'Diagnose','duration'=>'Ausfall in Pflichtspielen','matches'=>'Gesperrte Spiele','competition'=>'Wettbewerb','availability'=>'Verfügbarkeit'],
			'training'=>['camp'=>'Trainingslager','player'=>'Spieler'],
			'scouts'=>['country'=>'Beobachtungsland','scout'=>'Scout'],
			'fans'=>['club'=>'Verein','growth'=>'Veränderung in %','mood'=>'Fanstimmung'],
			'stadium','campus'=>['building'=>'Bauprojekt','competition'=>'Wettbewerb'],
			default=>[],
		};
		$facts = [];
		foreach ($fields as $key=>$label) {
			if (isset($data[$key]) && is_scalar($data[$key]) && (string)$data[$key] !== '') {
				$facts[] = ['label'=>$label,'value'=>(string)$data[$key]];
			}
		}
		$payload = ['facts'=>$facts];
		if (!empty($data['mail_booking'])) $payload['finance_card'] = $data['mail_booking'];
		if (!empty($data['mail_change'])) $payload['player_change'] = $data['mail_change'];
		if (!empty($data['mail_building'])) $payload['building_card'] = $data['mail_building'];
		if (in_array($category,['medical','sportcourt','training','scouts','youth','contracts'],true) && !empty($data['playername'])) {
			$entity = ['name'=>(string)$data['playername']];
			if ($page === 'player' && preg_match('/^id=([1-9][0-9]*)$/D',$query,$match)) {
				$player = (int)$match[1];
				$row = $db->queryRows("SELECT P.picture,P.position,V.name AS club,V.bild AS crest FROM spieler P
					JOIN verein V ON V.id=P.verein_id WHERE P.id=$player AND P.verein_id=$team")[0] ?? [];
				$entity['player_picture'] = basename((string)($row['picture'] ?? ''));
				$entity['club'] = $row['club'] ?? '';
				$entity['crest'] = basename((string)($row['crest'] ?? ''));
				$entity['position'] = $row['position'] ?? '';
				$limit = min(20,max(0,(int)($data['duration'] ?? 0)));
				if ($limit && $team > 0) {
					$now = (int)getNowAsTimestamp();
					$fixtures = $db->queryRows("SELECT M.datum,M.pokalrunde,M.spieltag,M.home_verein,H.name AS home_name,H.bild AS home_crest,
						G.name AS guest_name,G.bild AS guest_crest FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
						WHERE M.datum>=$now AND M.berechnet=0 AND (M.home_verein=$team OR M.gast_verein=$team)
						AND M.spieltyp IN ('Ligaspiel','Pokalspiel') ORDER BY M.datum,M.id LIMIT $limit");
					foreach ($fixtures as $fixture) {
						$atHome = (int)$fixture['home_verein'] === $team;
						$opponent = $atHome ? 'guest' : 'home';
						$payload['fixtures'][] = ['round'=>$fixture['pokalrunde'] ?: $fixture['spieltag'],
							'date'=>date('d.m.Y',(int)$fixture['datum']),'time'=>date('H:i',(int)$fixture['datum']),
							'venue'=>$atHome?'home':'away','opponent'=>$fixture[$opponent.'_name'],
							'crest'=>basename((string)$fixture[$opponent.'_crest'])];
					}
					$payload['fixtures_title'] = 'Voraussichtlich betroffene Pflichtspiele';
					$payload['impact'] = ['title'=>'Sportliche Auswirkungen','rows'=>[
						['label'=>'Aufstellung','text'=>'Der Spieler steht für die betroffenen Pflichtspiele voraussichtlich nicht zur Verfügung.'],
					]];
				}
			}
			$payload['entity_card'] = $entity;
			if ($category === 'medical') {
				if (!empty($data['duration']) && empty($data['availability'])) $payload['facts'][] = ['label'=>'Verfügbarkeit','value'=>'Voraussichtlich nicht einsatzbereit'];
				$payload['quick_links'] = [['label'=>'Aufstellung öffnen','page'=>'formation'],['label'=>'Medizinische Übersicht','page'=>'injury-list']];
			}
		}
		if (in_array($category,['training','fans'],true)) $payload['preference'] = $category;
		return $payload;
	}

	/**
	 * Renders a stable German mailbox text even when the current page did not
	 * load the language bundle containing the original notification key.
	 */
	public static function renderNotificationText($messageKey, array $messageData = array()) {
		$key = trim((string) $messageKey);
		if ($key === 'rmd_official_notification') {
			return htmlspecialchars((string)($messageData['text'] ?? ''), ENT_QUOTES, 'UTF-8');
		}
		// Baujobs laufen im Hintergrund ohne die Sprache des Empfängers. Die
		// abgeschlossene Meldung darf daher nicht von der Worker-Sprache abhängen.
		$text = $key === 'stadiumenvironment_build_notification_completed'
			? 'Der Ausbau im Vereinsgelände ist abgeschlossen: <strong>{building}</strong>.'
			: (hasMessage($key) ? (string) getMessage($key) : '');
		if ($text === '' || $text === $key) {
			$player = trim((string) ($messageData['playername'] ?? ''));
			$club = trim((string) ($messageData['receiverclub'] ?? ''));
			$partner = trim((string) ($messageData['partner'] ?? ''));
			switch ($key) {
				case 'transferoffer_notification_rejected':
					$text = ($club !== '' ? $club : 'Der angefragte Verein') . ' hat das Transferangebot'
						. ($player !== '' ? ' für ' . $player : '') . ' abgelehnt.';
					break;
				case 'transferoffer_notification_executed':
					$text = 'Der Transfer' . ($player !== '' ? ' von ' . $player : '') . ' wurde erfolgreich abgeschlossen.';
					break;
				case 'transferoffer_notification_accepted':
					$text = 'Das Transferangebot' . ($player !== '' ? ' für ' . $player : '') . ' wurde angenommen. Die Vertragsverhandlung kann beginnen.';
					break;
				case 'transferoffer_notification_offerreceived':
					$text = 'Für ' . ($player !== '' ? $player : 'einen Ihrer Spieler') . ' ist ein neues Transferangebot eingegangen.';
					break;
				case 'stadium_notification_naming_offer':
					$text = ($partner !== '' ? $partner : 'Ein Sponsor') . ' hat ein Angebot für die Stadion-Namensrechte abgegeben.';
					break;
				case 'stadium_center_final_awarded':
					$text = 'Dein Stadion hat den Zuschlag für {competition} erhalten.';
					break;
				case 'stadium_notification_ads_offer':
					$slot = (int) ($messageData['slot'] ?? 0);
					$text = ($partner !== '' ? $partner : 'Ein Sponsor') . ' hat ein Angebot für Stadionwerbung'
						. ($slot > 0 ? ' auf Werbefläche ' . $slot : '') . ' abgegeben.';
					break;
				case 'stadium_notification_sponsor_offers':
					$count = max(1, (int) ($messageData['count'] ?? 1));
					$text = $count === 1 ? 'Ein neues Stadion-Sponsorenangebot ist eingegangen.' : $count . ' neue Stadion-Sponsorenangebote sind eingegangen.';
					break;
				case 'sponsor_notification_new_offers':
					$count = max(1, (int) ($messageData['count'] ?? 1));
					$text = $count === 1 ? 'Ein neues Sponsorenangebot ist eingegangen.' : $count . ' neue Sponsorenangebote sind eingegangen.';
					break;
				case 'player_strength_report_resolved_notification':
					$player = trim((string) ($messageData['player'] ?? 'Der gemeldete Spieler'));
					$text = 'Deine Stärkemeldung für ' . ($player !== '' ? $player : 'den gemeldeten Spieler') . ' wurde geprüft und erledigt.';
					break;
				case 'federation_activity_notice':
					$text = 'Für das letzte Pflichtspiel wurde keine Aufstellung eingereicht. Aktuelle Serie: {streak} von {streak_limit}. Saison: {total} von {total_limit}.';
					break;
				case 'federation_activity_warning':
					$text = 'Deine Nichtabgaben werden beobachtet. Aktuelle Serie: {streak} von {streak_limit}. Saison: {total} von {total_limit}.';
					break;
				case 'federation_activity_final_warning':
					$text = 'Letzte Warnung: Eine weitere Nichtabgabe kann zur Entlassung führen. Aktuelle Serie: {streak} von {streak_limit}. Saison: {total} von {total_limit}.';
					break;
				case 'federation_activity_dismissed':
					$text = 'Der Vorstand beendet die Zusammenarbeit wegen wiederholter Nichtabgaben. Serie: {streak}; Saison: {total}.';
					break;
				default:
					// Never expose an internal translation identifier as the message body.
					$human = preg_replace('/(?:_notification)?_/i', ' ', $key);
					$text = ucfirst(trim((string) $human));
					if ($text !== '' && substr($text, -1) !== '.') $text .= '.';
			}
		}
		foreach ($messageData as $name => $value) {
			if (is_scalar($value)) $text = str_replace('{' . $name . '}', (string) $value, $text);
		}
		return trim(strip_tags(str_ireplace(array('<br/>','<br>'), "\n", (string) $text)));
	}

	/** Returns whether the recipient account is also registered as an administrator. */
	private static function isAdministratorUser(DbConnection $db, $userId) {
		return RmdIngameAdmin::hasRank($db, (int) $userId);
	}

	/** Builds the rich transfer card used by the manager mailbox mockups. */
	private static function buildTransferMailboxPayload(WebSoccer $websoccer, DbConnection $db, $offerId, $messageKey, $userId, &$sender, &$subject, &$text) {
		$r = $db->querySelect('*','transfer_offer','id=%d',(int) $offerId,1);
		$offer = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		if (!$offer) return array();
		$player = PlayersDataService::getPlayerById($websoccer,$db,(int) $offer['player_id']);
		$buyer = TeamsDataService::getTeamSummaryById($websoccer,$db,(int) $offer['sender_club_id']);
		$seller = TeamsDataService::getTeamSummaryById($websoccer,$db,(int) $offer['receiver_club_id']);
		$playerName = trim((string) ($player['player_pseudonym'] ?? ''));
		if ($playerName === '') $playerName = trim((string) ($player['player_firstname'] ?? '') . ' ' . (string) ($player['player_lastname'] ?? ''));
		if ($playerName === '') $playerName = 'Spieler #' . (int) $offer['player_id'];
		$isReceived = (strpos((string) $messageKey,'offerreceived') !== false);
		if ($isReceived && trim((string) ($buyer['team_name'] ?? '')) !== '') $sender = (string) $buyer['team_name'];
		$amount = max(0,(int) ($offer['offer_amount'] ?? 0));
		$bonus = max(0,(int) ($offer['leistungsbonus_betrag'] ?? 0));
		$isLoan = ((string) ($offer['loan_enabled'] ?? '0') === '1');
		$expires = (int) ($offer['expires_at'] ?? 0);
		$hours = $expires > getNowAsTimestamp() ? (int) ceil(($expires-getNowAsTimestamp())/3600) : 0;
		$installments = max(1,(int) ($offer['installment_seasons'] ?? 1));
		if ($isReceived) {
			$subject = ($isLoan ? 'Leihanfrage für ' : 'Transferangebot für ') . $playerName;
			$text = $sender . ' hat ein offizielles ' . ($isLoan ? 'Leihangebot' : 'Kaufangebot') . ' für ' . $playerName . ' abgegeben.';
		}
		$positionParts = array_filter(array((string) ($player['player_position_main'] ?? ''),(string) ($player['player_position_second'] ?? '')));
		$playerCard = array(
			'id'=>(int) $offer['player_id'],'name'=>$playerName,'picture'=>(string) ($player['player_picture'] ?? ''),
			'club_id'=>(int)$offer['receiver_club_id'],'club'=>(string) ($seller['team_name'] ?? ''),'club_picture'=>(string) ($seller['team_picture'] ?? ''),
			'age'=>(int) ($player['player_age'] ?? 0),'birthday'=>(string) ($player['player_birthday'] ?? ''),
			'nationality'=>(string) ($player['player_nationality'] ?? ''),'position'=>implode(' / ',array_unique($positionParts)),
			'strength'=>(int) ($player['player_strength'] ?? 0),'contract'=>(int) ($player['player_contract_matches'] ?? 0),
			'market_value'=>(int) ($player['player_marketvalue'] ?? 0)
		);
		$offerCard = array(
			'id'=>(int) $offerId,'kind'=>$isLoan?'Leihe':'Kauf','amount'=>$amount,'bonus'=>$bonus,'total'=>$amount+$bonus,
			'payment'=>$installments > 1 ? $installments . ' Saisonraten' : 'Sofortige Zahlung',
			'deadline_at'=>$expires,'deadline'=>$expires > 0 ? date('d.m.Y H:i',$expires) : 'Keine Frist','hours_left'=>$hours,
			'comment'=>trim((string) ($offer['offer_message'] ?? '')),'from_club'=>(string) ($buyer['team_name'] ?? ''),
			'from_club_id'=>(int)$offer['sender_club_id'],
			'from_club_crest'=>basename((string) ($buyer['team_picture'] ?? '')),
			'resale'=>(int) ($offer['weiterverkauf_bonus_pct'] ?? 0),
			'buy_obligation'=>(int) ($offer['loan_buy_obligation_price'] ?? 0),
			'loan_seasons'=>(int) ($offer['loan_seasons'] ?? 0),'salary_share'=>(int) ($offer['loan_salary_share_pct'] ?? 0),
			'buy_option'=>(int) ($offer['loan_buy_option_price'] ?? 0)
		);
		$query = 'offer_id=' . (int) $offerId;
		$actions = [
			['label'=>'Zum Transferangebot','page'=>'transfer-negotiation','query'=>$query,'variant'=>'primary'],
			['label'=>'Spielerprofil öffnen','page'=>'player','query'=>'id='.(int) $offer['player_id']],
			['label'=>'Anbietenden Verein ansehen','page'=>'team','query'=>'id='.(int) $offer['sender_club_id']],
		];
		return array(
			'transfer_offer'=>$offerCard,'player_card'=>$playerCard,'actions'=>$actions,
			'context'=>array('title'=>'Transfer','name'=>$playerName,'subtitle'=>$isLoan?'Leihanfrage':'Kaufangebot','meta'=>'Angebot #' . (int) $offerId,'icon'=>'↔')
		);
	}

	/**
	 * Counts and returns number of unseen notifications of specified user.
	 *
	 * @param WebSoccer $websoccer application context.
	 * @param DbConnection $db DB connection.
	 * @param int $userId ID of user.
	 * @param int $teamId ID of user's team.
	 * @return int number of unseen notifications.
	 */
	public static function countUnseenNotifications(WebSoccer $websoccer, DbConnection $db, $userId, $teamId) {

		$result = $db->querySelect('COUNT(*) AS hits','notification',
				'user_id = %d AND seen = \'0\' AND (team_id = %d OR team_id IS NULL)', array($userId, $teamId));
		$rows = $result->fetch_array();
		$result->free();

		if ($rows) {
			return $rows['hits'];
		}

		return 0;
	}

	/**
	 * Markiert alle für den aktuell ausgewählten Verein sichtbaren Hinweise als
	 * gelesen. Vereinsunabhängige Hinweise (team_id IS NULL) gehören ebenfalls
	 * dazu, damit der Glockenzähler anschließend zuverlässig auf null steht.
	 */
	public static function markAllAsSeen(WebSoccer $websoccer, DbConnection $db, $userId, $teamId) {
		$db->queryUpdate(
			array('seen' => '1'),
			'notification',
			"user_id = %d AND seen = '0' AND (team_id = %d OR team_id IS NULL)",
			array((int) $userId, (int) $teamId)
		);
	}

	/**
	 * Markiert genau eine Benachrichtigung als gelesen und gibt ihr Ziel zurück.
	 *
	 * @return array<string,string>|null
	 */
	public static function markOneAsSeenAndGetTarget(WebSoccer $websoccer, DbConnection $db, $userId, $teamId, $notificationId) {
		$result = $db->querySelect(
			'id,target_pageid,target_querystr',
			'notification',
			'id = %d AND user_id = %d AND (team_id = %d OR team_id IS NULL)',
			array((int) $notificationId, (int) $userId, (int) $teamId),
			1
		);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		if (!$row) {
			return null;
		}
		$db->queryUpdate(
			array('seen' => '1'),
			'notification',
			'id = %d',
			(int) $row['id']
		);
		$page = (string) ($row['target_pageid'] ?? '');
		$query = (string) ($row['target_querystr'] ?? '');
		if (strpos($page, '#') !== false) {
			$parts = explode('#', $page, 2);
			$page = (string) $parts[0];
			if ($query === '' && !empty($parts[1])) {
				$query = 'tab=' . rawurlencode((string) $parts[1]);
			}
		}
		return array(
			'page' => $page,
			'query' => $query,
		);
	}

	/**
	 * Retrieves the latest notifications for the specified user.
	 *
	 * @param WebSoccer $websoccer Application contex
	 * @param DbConnection $db DB connection
	 * @param I18n $i18n I18n context.
	 * @param int $userId ID of user
	 * @param int $teamId ID of user's currently selected team
	 * @param int $limit maximum number of notifications to return.
	 * @return array Array of assoc. arrays which represent a notification. A notification has keys id, eventdate, eventtype, seen, message, link
	 */
	public static function getLatestNotifications(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $userId, $teamId, $limit) {

		$result = $db->querySelect('*','notification',
				'user_id = %d AND (team_id = %d OR team_id IS NULL) ORDER BY eventdate DESC', array($userId, $teamId), $limit);

		$notifications = array();
		while ($row = $result->fetch_array()) {
			$notification = array(
					'id' => $row['id'],
					'eventdate' => $row['eventdate'],
					'eventtype' => $row['eventtype'],
					'seen' => $row['seen']
					);

			// prepare message
			if (hasMessage($row['message_key'])) {
				$message = getMessage($row['message_key']);
			} else {
				$message = $row['message_key'];
			}

			// replace place holders
			if (strlen($row['message_data'])) {
				$messageData = json_decode($row['message_data'], true);

				if ($messageData) {
					foreach ($messageData as $placeholderName => $placeholderValue) {
						$message = str_replace('{' . $placeholderName . '}',
								htmlspecialchars($placeholderValue, ENT_COMPAT, 'UTF-8'), $message);
					}
				}
			}

			if ($row['message_key'] === 'manager_mission_completed_notify') {
				$message = self::normalizeMissionCompletedNotificationMessage($message, $row['message_data']);
			}
			if ($row['message_key'] === 'rmd_official_notification') {
				$message = self::renderNotificationText($row['message_key'], json_decode($row['message_data'], true) ?: []);
			}

			$notification['message'] = $message;
			$eventType = strtolower((string) ($row['eventtype'] ?? ''));
			if (strpos($eventType, 'friendlymatch_') === 0) {
				$notification['message'] = str_ireplace(
					array('&lt;br/&gt;', '&lt;br&gt;', '<br/>', '<br>'),
					' | ',
					(string) $notification['message']
				);
			}

			// add target link
			$link = '';
			if ($row['target_pageid']) {
				if ($row['target_querystr']) {
					$link = getInternalUrl($row['target_pageid'], $row['target_querystr']);
				} else {
					$link = getInternalUrl($row['target_pageid']);
				}
				$link = getInternalActionUrl('mark-notification-read', 'id=' . (int) $row['id'], 'notifications-center');
			}

			$notification['link'] = $link;

			$notifications[] = $notification;
		}
		$result->free();
		return $notifications;
	}

	/**
	 * Repairs legacy mission notifications (raw title keys, missing reward placeholder).
	 */
	private static function normalizeMissionCompletedNotificationMessage($message, $messageDataJson) {
		$message = (string) $message;
		if (strpos($message, '{details}') === false
			&& strpos($message, '{title}') === false
			&& strpos($message, '{reward}') === false) {
			return $message;
		}

		$data = strlen((string) $messageDataJson) ? json_decode((string) $messageDataJson, true) : array();
		if (!is_array($data)) {
			$data = array();
		}

		if (!empty($data['details'])) {
			return htmlspecialchars((string) $data['details'], ENT_COMPAT, 'UTF-8');
		}

		$title = (string) ($data['title'] ?? '');
		$reward = (string) ($data['reward'] ?? '');
		$missionKey = (string) ($data['mission_key'] ?? '');
		if ($missionKey === '' && $title !== '' && strpos($title, 'manager_mission_') === 0) {
			$missionKey = self::missionKeyFromTitleKey($title);
		}
		if ($title !== '' && class_exists('ManagerMissionService') && strpos($title, 'manager_mission_') === 0) {
			$title = ManagerMissionService::resolveMissionTitleForNotifyPublic(array(
				'mission_key' => $missionKey,
				'title_key' => $title,
			));
		}
		if (($reward === '' || $reward === '{reward}') && $missionKey !== '' && class_exists('ManagerMissionService')) {
			$reward = ManagerMissionService::formatMissionRewardByMissionKey($missionKey);
		}
		if ($reward === '' || $reward === '{reward}') {
			$reward = '—';
		}

		if (strpos($message, '{title}') !== false || strpos($message, '{reward}') !== false) {
			$message = str_replace(
				array('{title}', '{reward}'),
				array(htmlspecialchars($title, ENT_COMPAT, 'UTF-8'), htmlspecialchars($reward, ENT_COMPAT, 'UTF-8')),
				$message
			);
		}

		return $message;
	}

	private static function missionKeyFromTitleKey($titleKey) {
		$titleKey = (string) $titleKey;
		if (preg_match('/^manager_mission_(.+)_title$/', $titleKey, $m)) {
			return (string) $m[1];
		}
		return '';
	}
}
?>
