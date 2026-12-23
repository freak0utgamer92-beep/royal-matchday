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
 * Escapes for HTML output. Uses <code>htmlspecialchars</code> (UTF-8).
 *
 * @param string $message message string to escape.
 * @return string escaped input string, ready for secure HTML output.
 */
function escapeOutput($message) {
	return htmlspecialchars($message, ENT_COMPAT, 'UTF-8');
}

/**
 * Creates code for displaying an alert with severity Warning.
 *
 * @param string $title message title.
 * @param string $message message details.
 * @return string HTML code displaying an alert.
 */
function createWarningMessage($title, $message) {
  return createMessage('warning', $title, $message);
}

/**
 * Creates code for displaying an alert with severity Info.
 *
 * @param string $title message title.
 * @param string $message message details.
 * @return string HTML code displaying an alert.
 */
function createInfoMessage($title, $message, $new = false) {
  return createMessage('info', $title, $message, $new);
}

/**
 * Creates code for displaying an alert with severity Error.
 *
 * @param string $title message title.
 * @param string $message message details.
 * @return string HTML code displaying an alert.
 */
function createErrorMessage($title, $message, $new = false) {
  return createMessage('error', $title, $message, $new);
}

/**
 * Creates code for displaying an alert with severity Success.
 *
 * @param string $title message title.
 * @param string $message message details.
 * @return string HTML code displaying an alert.
 */
function createSuccessMessage($title, $message, $new = false) {
  return createMessage('success', $title, $message, $new);
}

/**
 * Creates code for displaying an alert with specified severity.
 *
 * @param string $severity info|warning|error|success
 * @param string $title message title.
 * @param string $message message details.
 * @return string HTML code displaying an alert.
 */
function createMessage($severity, $title, $message, $new = false) {
  if($new) {
    $severity = $severity === "error" ? "danger" : $severity;
    $html = '<div class="alert alert-'.$severity.' pb-0">';
    $html .= '<ul>';
    if(!empty($title)) {
      $html .= '<li>'.$title.'</li>';
    }
    if(!empty($message)) {
      $html .= '<li>'.$message.'</li>';
    }
    $html .= '</ul>';
    $html .= '</div>';
    return $html;
  }
  $html = '<div class=\'alert alert-'. $severity . '\'>';
  $html .= '<button type=\'button\' class=\'close\' data-dismiss=\'alert\'>&times;</button>';
  $html .= '<h4>'. $title .'</h4>';
  $html .= $message;
  $html .= '</div>';
  return $html;
}

/**
 * Writes a log statement into the entity log file.
 *
 * @param WebSoccer $websoccer application context.
 * @param string $type edit|delete
 * @param string $username name of admin who executed an action.
 * @param string $entity name of affacted entity.
 * @param string $entityValue string value which identifies the entity item.
 */
function logAdminAction(WebSoccer $websoccer, $type, $username, $entity, $entityValue) {
	$userIp = getenv('REMOTE_ADDR');
	$message = getFormattedDatetime(getNowAsTimestamp()) . ';' . $username . ';' . $userIp . ';' . $type . ';' . $entity . ';' . $entityValue;
	$file = BASE_FOLDER . '/generated/entitylog.php';

	$fw = new FileWriter($file, FALSE);
	$fw->writeLine($message);
	$fw->close();
}

/**
 * Fehlende Schlüssel für Wetter-Admin / Navigation, falls der generierte Admin-Message-Cache veraltet ist.
 *
 * @param string $lang Sprachcode (z. B. de, en)
 */
function adminWeatherMessageFallbacks($lang) {
	global $msg;
	if (!is_array($msg)) {
		$msg = array();
	}
	$lang = strtolower(substr((string) $lang, 0, 2));
	$byLang = array(
		'de' => array(
			'category_settings_navlabel' => 'Einstellungen',
			'category_dashboard_navlabel' => 'Dashboard',
			'category_users_navlabel' => 'Benutzer & Accounts',
			'category_community_navlabel' => 'Community & Medien',
			'category_football_navlabel' => 'Fußballwelt',
			'category_youth_navlabel' => 'Jugend',
			'category_competitions_navlabel' => 'Wettbewerbe',
			'category_simulation_navlabel' => 'Spielsimulation',
			'category_finance_navlabel' => 'Wirtschaft',
			'category_stadium_navlabel' => 'Stadion & Campus',
			'category_federations_navlabel' => 'Verbände',
			'category_history_navlabel' => 'Hall of Fame & Geschichte',
			'category_import_navlabel' => 'Import-Center',
			'referee-season-ratings_navlabel' => 'Schiri Saison-Auswertung',
			'referee-career_navlabel' => 'Schiri Karriere & Overrides',
			'weather-config_navlabel' => 'Wetter & Jahreszeiten',
			'system-diagnostics_navlabel' => 'System-Diagnose',
			'db-permissions-diagnostics_navlabel' => 'DB-Rechte Diagnose',
			'import-governance_navlabel' => 'Importer & externe Daten',
			'admin-system-center_navlabel' => 'Admin-Systemzentrale',
			'admin-audit-log_navlabel' => 'Admin-Audit-Log',
			'club-manager-overview_navlabel' => 'Manager & Vereinsfreigabe',
			'ai-asset-generator_navlabel' => 'KI-Asset Generator',
			'sanctions_navlabel' => 'Sanktionen',
			'league_prize_money_navlabel' => 'Liga-Preisgeld',
			'player-auction-bid-audit_navlabel' => 'Auktionsgebote (Übersicht)',
			'tablemarker-bulk_navlabel' => 'Tabellenmarkierung: Bulk-Zielliga',
			'trainingcamp_navlabel' => 'Trainingslager',
			'trainingcamp-history-admin_navlabel' => 'Trainingslager-Historie',
			'youth-league-tablemarkers_navlabel' => 'Jugendliga – Tabellenmarkierungen',
			'weather_phase_summer' => 'Sommer',
			'weather_phase_autumn' => 'Herbst',
			'weather_phase_winter' => 'Winter',
			'weather_phase_spring' => 'Frühjahr',
			'board-management_navlabel' => 'Vorstand / Managerentlassung',
		),
		'en' => array(
			'category_settings_navlabel' => 'Settings',
			'category_dashboard_navlabel' => 'Dashboard',
			'category_users_navlabel' => 'Users & Accounts',
			'category_community_navlabel' => 'Community & Media',
			'category_football_navlabel' => 'Football World',
			'category_youth_navlabel' => 'Youth',
			'category_competitions_navlabel' => 'Competitions',
			'category_simulation_navlabel' => 'Match Simulation',
			'category_finance_navlabel' => 'Finance',
			'category_stadium_navlabel' => 'Stadium & Campus',
			'category_federations_navlabel' => 'Federations',
			'category_history_navlabel' => 'Hall of Fame & History',
			'category_import_navlabel' => 'Import Center',
			'referee-season-ratings_navlabel' => 'Referee season ratings',
			'referee-career_navlabel' => 'Referee career & overrides',
			'weather-config_navlabel' => 'Weather & seasons',
			'system-diagnostics_navlabel' => 'System diagnostics',
			'db-permissions-diagnostics_navlabel' => 'DB permissions diagnostics',
			'import-governance_navlabel' => 'Importers & external data',
			'admin-system-center_navlabel' => 'Admin system center',
			'admin-audit-log_navlabel' => 'Admin audit log',
			'club-manager-overview_navlabel' => 'Managers & club release',
			'ai-asset-generator_navlabel' => 'AI Asset Generator',
			'sanctions_navlabel' => 'Sanctions',
			'league_prize_money_navlabel' => 'League Prize Money',
			'player-auction-bid-audit_navlabel' => 'Auction bids (overview)',
			'tablemarker-bulk_navlabel' => 'Table markers: bulk target league',
			'trainingcamp_navlabel' => 'Training Camp',
			'trainingcamp-history-admin_navlabel' => 'Training Camp History',
			'youth-league-tablemarkers_navlabel' => 'Youth league – table markers',
			'weather_phase_summer' => 'Summer',
			'weather_phase_autumn' => 'Autumn',
			'weather_phase_winter' => 'Winter',
			'weather_phase_spring' => 'Spring',
			'board-management_navlabel' => 'Board / manager dismissal',
		),
	);
	$fb = isset($byLang[$lang]) ? $byLang[$lang] : $byLang['en'];
	foreach ($fb as $id => $text) {
		if (!isset($msg[$id])) {
			$msg[$id] = $text;
		}
	}
}

?>
