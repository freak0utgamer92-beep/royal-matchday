<?php
define('BASE_FOLDER', __DIR__);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

function negotiationRoomOutput(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

try {
    require BASE_FOLDER . '/frontbase.inc.php';
    $userId = (int) $website->getUser()->id;
    $clubId = (int) $website->getUser()->getClubId($website, $db);
    $offerId = (int) ($_POST['offer_id'] ?? 0);
    $token = $_SESSION['rmd_negotiation_csrf'] ?? '';
    if (!getConfig('transferoffers_enabled') || !$userId || !$clubId || !$offerId
            || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $token === ''
            || !is_string($_POST['csrf'] ?? null) || !hash_equals($token, $_POST['csrf'])) {
        negotiationRoomOutput(array('error' => 'Bitte öffne den Verhandlungsraum neu.'), 403);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $action = $_POST['action'] ?? 'poll';
    if ($action === 'history') {
        $room = TransferNegotiationService::roomAccess($db, $offerId, $clubId, $userId);
        if (!$room && TransferNegotiationService::managesClub($db, $clubId, $userId)) {
            $room = TransferNegotiationService::archivedOffer($db, $offerId, $clubId)['offer'] ?? null;
        }
        if (!$room) {
            negotiationRoomOutput(['error'=>'Das Angebot ist nicht mehr verfügbar.'], 404);
        }
        $before = (int) ($_POST['before'] ?? 0);
        if ($before < 1) throw new InvalidArgumentException('Ungültiger Nachrichtenbereich.');
        $history = TransferNegotiationService::messages($db, $offerId, 41, $before, (int) $room['sender_club_id'] === $clubId);
        $more = count($history) > 40;
        if ($more) array_shift($history);
        $senders = [];
        foreach ($history as $message) {
            if ($message['sender_type'] === 'manager' && (int) $message['sender_user_id'] > 0) {
                $senders[(int) $message['sender_user_id']] = '';
            }
        }
        if ($senders) {
            $result = $db->querySelect('id,nick', 'user', 'id IN ('.implode(',',array_keys($senders)).')');
            foreach ($result as $user) $senders[(int)$user['id']] = $user['nick'];
            $result->free();
        }
        $messages = array_map(static function (array $message) use ($website,$senders) {
            $payload = json_decode((string) $message['payload_json'],true);
            return ['id'=>(int) $message['id'],'sender'=>$message['sender_type'],
                'name'=>$senders[(int) $message['sender_user_id']] ?? '', 'text'=>$message['rendered_text'],
                'date'=>$website->getFormattedDatetime($message['created_at']), 'key'=>$message['message_key'], 'revision'=>(int)($payload['revision'] ?? 0)];
        },$history);
        negotiationRoomOutput(['messages'=>$messages,'more'=>$more]);
    }
    $offer = TransferNegotiationService::roomAccess($db, $offerId, $clubId, $userId);
    if (!$offer) {
        negotiationRoomOutput(array('error' => 'Das Angebot ist nicht mehr verfügbar.'), 404);
    }
    $cursor = max(0, (int) ($_POST['after'] ?? 0));
    $now = getNowAsTimestamp();
    if ($action === 'send') {
        TransferNegotiationService::postRoomMessage($db, $offerId, $clubId, $userId, (string) ($_POST['nonce'] ?? ''),
            (string) ($_POST['message'] ?? ''), '', $website);
    } elseif ($action === 'save') {
        $note = trim((string) ($_POST['note'] ?? ''));
        $draft = (string) ($_POST['draft'] ?? '{}');
        $keys = '/^(amount|installment_seasons|resale_bonus_pct|performance_(metric|target|bonus_amount)|exchange_(in|out)_[1-5]|clear_exchange|comment|loan_(enabled|fee|seasons|min_play_pct|salary_share_pct|buy_option_price|buy_option_installment_seasons|buy_obligation|buy_obligation_price|buy_obligation_installment_seasons)|contract_(matches|salary|goal_bonus|appearance_bonus|assist_bonus|title_bonus|clean_sheet_bonus|release_clause))$/D';
        $fields = strlen($draft) <= 12000 ? json_decode($draft, true) : null;
        if (strlen($note) > 8000 || !is_array($fields) || count($fields) > 60) {
            throw new InvalidArgumentException('Die Notiz oder der Entwurf ist zu lang.');
        }
        foreach ($fields as $key => $value) {
            if (!preg_match($keys, (string) $key) || !is_string($value) || strlen($value) > 1024) {
                throw new InvalidArgumentException('Der Entwurf enthält ungültige Angebotsfelder.');
            }
        }
        $stmt = $db->connection->prepare('INSERT INTO transfer_negotiation_workspace
            (offer_id,club_id,user_id,private_note,draft_json) VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE private_note=VALUES(private_note),draft_json=VALUES(draft_json)');
        $stmt->bind_param('iiiss', $offerId, $clubId, $userId, $note, $draft);
        $stmt->execute();
        $stmt->close();
    } elseif ($action !== 'poll') {
        throw new InvalidArgumentException('Unbekannte Aktion.');
    }
    $maxResult = $db->querySelect('COALESCE(MAX(id),0) AS max_id', 'transfer_negotiation_message', 'offer_id=%d', $offerId, 1);
    $maxId = (int) $maxResult->fetch_assoc()['max_id'];
    $maxResult->free();
    $cursor = min($cursor, $maxId);
    $stmt = $db->connection->prepare('INSERT INTO transfer_negotiation_workspace
        (offer_id,club_id,user_id,seen_at,last_message_id) VALUES (?,?,?,?,?)
        ON DUPLICATE KEY UPDATE seen_at=VALUES(seen_at), last_message_id=GREATEST(last_message_id,VALUES(last_message_id))');
    $stmt->bind_param('iiiii', $offerId, $clubId, $userId, $now, $cursor);
    $stmt->execute();
    $stmt->close();

    $partner = (int) $offer['sender_club_id'] === $clubId ? (int) $offer['receiver_club_id'] : (int) $offer['sender_club_id'];
    $presence = $db->querySelect('W.seen_at', 'transfer_negotiation_workspace W JOIN verein V ON V.id=W.club_id AND V.user_id=W.user_id',
        'W.offer_id=%d AND W.club_id=%d AND W.seen_at>=%d', array($offerId, $partner, $now - 30), 1);
    $partnerPresent = (bool) $presence->fetch_assoc();
    $presence->free();
    $notes = $db->querySelect('private_note,draft_json', 'transfer_negotiation_workspace', 'offer_id=%d AND club_id=%d AND user_id=%d',
        array($offerId, $clubId, $userId), 1);
    $workspace = $notes->fetch_assoc();
    $notes->free();
    $result = $db->querySelect('M.id,M.message_key,M.sender_type,M.sender_club_id,M.sender_user_id,M.rendered_text,M.payload_json,M.created_at,U.nick',
        'transfer_negotiation_message M LEFT JOIN user U ON U.id=M.sender_user_id',
        'M.offer_id=%d AND M.id>%d' . ((int) $offer['sender_club_id'] === $clubId ? '' : " AND M.phase <> 'player_contract'") . ' ORDER BY M.id ASC', array($offerId, $cursor), 100);
    $messages = array();
    while ($row = $result->fetch_assoc()) {
        $payload = json_decode((string) $row['payload_json'], true);
        $sender = $row['sender_type'];
        if (in_array($row['message_key'], array('club_greeting','club_reviewing','club_reviewing_again'), true)) { $sender = 'system'; }
        $messages[] = array(
            'id' => (int) $row['id'], 'sender' => $sender, 'name' => $sender === 'manager' ? $row['nick'] : '',
            'club'=>(int) $row['sender_club_id'], 'key'=>$row['message_key'],
            'role'=>(int) $row['sender_user_id'] === $userId ? 'self' : 'remote',
            'text' => $row['rendered_text'], 'date' => $website->getFormattedDatetime($row['created_at']),
            'revision' => (int) ($payload['revision'] ?? 0),
        );
    }
    $result->free();
    negotiationRoomOutput(array(
        'messages'=>$messages, 'partner_present'=>$partnerPresent,
        'revision'=>TransferNegotiationService::revisionNumber($db, $offerId, TransferNegotiationService::PHASE_CLUB),
        'player_revision'=>TransferNegotiationService::revisionNumber($db, $offerId, TransferNegotiationService::PHASE_PLAYER),
        'phase'=>$offer['club_status'] === 'accepted' && $offer['player_status'] === 'accepted'
            ? TransferNegotiationService::PHASE_COMPLETE : $offer['current_phase'], 'status'=>$offer['club_status'], 'player_status'=>$offer['player_status'], 'admin_status'=>$offer['admin_status'],
        'closed'=>TransferNegotiationService::isExpired($offer) || (int) $offer['rejected_date'] > 0,
        'note'=>$workspace['private_note'] ?? '', 'draft'=>json_decode($workspace['draft_json'] ?? 'null', true),
    ));
} catch (InvalidArgumentException | BusinessRuleException $error) {
    negotiationRoomOutput(array('error'=>$error->getMessage()), 422);
} catch (Throwable $error) {
    error_log('Negotiation room: ' . $error->getMessage());
    negotiationRoomOutput(array('error'=>'Der Verhandlungsraum ist gerade nicht erreichbar.'), 503);
}
