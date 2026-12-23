<?php
/**
 * Standalone ingest endpoint for WoltLab forum activity (optional).
 * POST JSON: { "username": "Nick", "type": "forum_reply", "post_id": 123, "text_length": 120 }
 * Header: X-Api-Key: (manager_activity_api_key from admin settings)
 *
 * Alternative: action manager-activity-ingest via WebSoccer front controller.
 */
define('BASE_FOLDER', __DIR__);
$_GET['action'] = 'manager-activity-ingest';
$_REQUEST['action'] = 'manager-activity-ingest';
include BASE_FOLDER . '/index.php';
