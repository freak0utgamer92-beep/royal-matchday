<?php

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}

DomainEventOutboxService::ensureSchema($db);
$flash = '';

if (isset($_POST['event_action']) && !$admin['r_demo']) {
	$eventAction = (string) $_POST['event_action'];
	if ($eventAction === 'retry_one') {
		$eventId = isset($_POST['event_id']) ? (int) $_POST['event_id'] : 0;
		if ($eventId > 0) {
			DomainEventOutboxService::retryEvent($website, $db, $eventId);
			$flash = createSuccessMessage(getMessage('domain_events_retry_done'), '');
		}
	} elseif ($eventAction === 'retry_all') {
		$processed = DomainEventOutboxService::retryAllFailed($website, $db, 200);
		$flash = createSuccessMessage(getMessage('domain_events_retry_all_done', $processed), '');
	}
}

$counts = DomainEventOutboxService::getStatusCounts($db);
$events = DomainEventOutboxService::getRecentEvents($db, 150);

echo '<h1>' . escapeOutput(getMessage('domain_events_title')) . '</h1>';
echo '<p>' . escapeOutput(getMessage('domain_events_intro')) . '</p>';
echo $flash;

echo '<div class="row-fluid">';
foreach (array('pending', 'processing', 'completed', 'failed') as $status) {
	echo '<div class="span3"><div class="well"><strong>' . escapeOutput(getMessage('domain_events_status_' . $status))
		. '</strong><br><span style="font-size:28px">' . (int) (isset($counts[$status]) ? $counts[$status] : 0) . '</span></div></div>';
}
echo '</div>';

$projectionStatus = array();
try {
	if (class_exists('CoreDomainEventProjectionService')) {
		$projectionStatus = CoreDomainEventProjectionService::statusByType($db);
	}
} catch (Throwable $e) {
	echo '<div class="alert alert-warning">Projektionsdiagnose noch nicht verfügbar: '
		. escapeOutput($e->getMessage()) . '</div>';
}
$expectedTypes = DomainEventTypes::all();
$eventStatus = array();
try {
	$result = $db->querySelect(
		'event_type, SUM(CASE WHEN status = \'completed\' THEN 1 ELSE 0 END) AS completed_amount, '
			. 'SUM(CASE WHEN status = \'failed\' THEN 1 ELSE 0 END) AS failed_amount, MAX(processed_at) AS last_processed_at',
		'core_domain_event',
		'1 = 1',
		'event_type'
	);
	while ($row = $result->fetch_array()) {
		$eventStatus[(string) $row['event_type']] = $row;
	}
	$result->free();
} catch (Throwable $e) {
	// The status cards above remain usable even if this optional detail fails.
}
echo '<h2>Abdeckung nach Ereignistyp</h2>';
echo '<p class="muted">„Bereit“ bedeutet: Ereignisvertrag und typisierter Handler sind registriert. '
	. 'Die Laufzahlen und Projektionen zeigen echte Verarbeitung seit Migration 202607280020.</p>';
echo '<table class="table table-bordered table-condensed"><thead><tr>'
	. '<th>Ereignistyp</th><th>Handler</th><th>Erfolgreich</th><th>Fehler</th>'
	. '<th>Verarbeitete Projektionen</th><th>Letzte Verarbeitung</th>'
	. '</tr></thead><tbody>';
foreach ($expectedTypes as $eventType) {
	$isTransfer = ((string) $eventType === DomainEventTypes::TRANSFER_COMPLETED_V1);
	$ready = $isTransfer || CoreDomainEventHandlerService::supports($eventType);
	$projection = isset($projectionStatus[$eventType]) ? $projectionStatus[$eventType] : array();
	$runtime = isset($eventStatus[$eventType]) ? $eventStatus[$eventType] : array();
	$lastProcessed = max(
		(int) ($projection['last_processed_at'] ?? 0),
		(int) ($runtime['last_processed_at'] ?? 0)
	);
	echo '<tr><td><code>' . escapeOutput($eventType) . '</code></td>'
		. '<td><span class="badge ' . ($ready ? 'badge-success' : 'badge-important') . '">'
		. ($ready ? 'bereit' : 'fehlt') . '</span></td>'
		. '<td>' . (int) ($runtime['completed_amount'] ?? 0) . '</td>'
		. '<td>' . (int) ($runtime['failed_amount'] ?? 0) . '</td>'
		. '<td>' . (int) ($projection['amount'] ?? 0) . '</td>'
		. '<td>' . ($lastProcessed > 0
			? escapeOutput(getFormattedDatetime($lastProcessed)) : '-') . '</td></tr>';
}
echo '</tbody></table>';

if (!$admin['r_demo']) {
	echo '<form method="post" style="margin-bottom:18px"><input type="hidden" name="event_action" value="retry_all">'
		. '<button class="btn btn-primary" type="submit">' . escapeOutput(getMessage('domain_events_retry_all')) . '</button></form>';
}

echo '<table class="table table-striped table-hover table-bordered"><thead><tr>'
	. '<th>ID</th><th>' . escapeOutput(getMessage('domain_events_column_event')) . '</th>'
	. '<th>' . escapeOutput(getMessage('domain_events_column_object')) . '</th>'
	. '<th>' . escapeOutput(getMessage('domain_events_column_context')) . '</th>'
	. '<th>' . escapeOutput(getMessage('domain_events_column_status')) . '</th>'
	. '<th>' . escapeOutput(getMessage('domain_events_column_attempts')) . '</th>'
	. '<th>' . escapeOutput(getMessage('domain_events_column_created')) . '</th>'
	. '<th>' . escapeOutput(getMessage('domain_events_column_error')) . '</th><th></th></tr></thead><tbody>';

if (!count($events)) {
	echo '<tr><td colspan="9">' . escapeOutput(getMessage('empty_list')) . '</td></tr>';
}
foreach ($events as $event) {
	$payload = json_decode((string) $event['payload_json'], true);
	if (!is_array($payload)) $payload = array();
	$context = array();
	if (!empty($payload['player_name'])) $context[] = (string) $payload['player_name'];
	if (!empty($payload['source'])) $context[] = (string) $payload['source'];
	if (isset($payload['seller_club_id']) || isset($payload['buyer_club_id'])) {
		$context[] = (int) (isset($payload['seller_club_id']) ? $payload['seller_club_id'] : 0)
			. ' → ' . (int) (isset($payload['buyer_club_id']) ? $payload['buyer_club_id'] : 0);
	}
	$status = (string) $event['status'];
	$badgeClass = $status === 'completed' ? 'badge-success' : ($status === 'failed' ? 'badge-important' : 'badge-warning');
	$handlers = DomainEventOutboxService::getHandlersForEvent($db, (int) $event['id']);
	$handlerText = array();
	foreach ($handlers as $handler) {
		$handlerText[] = (string) $handler['handler_key'] . ': ' . (string) $handler['status'];
	}
	echo '<tr><td>' . (int) $event['id'] . '</td>'
		. '<td><strong>' . escapeOutput((string) $event['event_type']) . '</strong><br><small>' . escapeOutput((string) $event['event_key']) . '</small></td>'
		. '<td>' . escapeOutput((string) $event['aggregate_type']) . ' #' . (int) $event['aggregate_id'] . '</td>'
		. '<td>' . escapeOutput(implode(' · ', $context)) . '</td>'
		. '<td><span class="badge ' . $badgeClass . '">' . escapeOutput(getMessage('domain_events_status_' . $status)) . '</span>'
		. (count($handlerText) ? '<br><small>' . escapeOutput(implode(' | ', $handlerText)) . '</small>' : '') . '</td>'
		. '<td>' . (int) $event['attempts'] . '</td>'
		. '<td>' . ((int) $event['created_at'] > 0 ? escapeOutput(getFormattedDatetime((int) $event['created_at'])) : '-') . '</td>'
		. '<td><small>' . escapeOutput((string) $event['last_error']) . '</small></td><td>';
	if (!$admin['r_demo'] && $status !== 'completed') {
		echo '<form method="post"><input type="hidden" name="event_action" value="retry_one">'
			. '<input type="hidden" name="event_id" value="' . (int) $event['id'] . '">'
			. '<button class="btn btn-small" type="submit">' . escapeOutput(getMessage('domain_events_retry')) . '</button></form>';
	}
	echo '</td></tr>';
}
echo '</tbody></table>';

?>
