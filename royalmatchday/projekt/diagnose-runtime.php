<?php
// No configuration, session, database, external service or scheduler needed.
require_once __DIR__.'/classes/RequestRuntimeDiagnostics.class.php';
RequestRuntimeDiagnostics::start(__DIR__);
RequestRuntimeDiagnostics::stage('standalone_probe');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
echo json_encode(['php_reached'=>true,'request_id'=>RequestRuntimeDiagnostics::id(),'note'=>'Nur PHP-Erreichbarkeit; kein Datenbank- oder Forumtest.'],JSON_UNESCAPED_UNICODE);
