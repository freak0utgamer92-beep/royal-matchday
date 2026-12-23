<?php
$mainTitle = 'Internationale Teilnehmer & Qualifikation';
if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_spiele']) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!class_exists('InternationalQualificationOverviewService')) {
	require_once dirname(dirname(__DIR__)) . '/classes/services/InternationalQualificationOverviewService.class.php';
}
InternationalQualificationOverviewService::render($db, false);
