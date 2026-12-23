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

$mainTitle = getMessage('season_complete_title');

if (isset($_REQUEST['id'])) $id = (int) $_REQUEST['id'];

if (!class_exists('BackgroundLeagueSimulationService', false)) {
	$backgroundLeagueSimulationServiceFile = dirname(dirname(__DIR__)) . '/classes/services/BackgroundLeagueSimulationService.class.php';
	if (is_file($backgroundLeagueSimulationServiceFile)) {
		require_once $backgroundLeagueSimulationServiceFile;
	}
}

echo '<h1>' . $mainTitle .'</h1>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin[$page['permissionrole']]) {
	throw new Exception(getMessage('error_access_denied'));
}

if ($show==='complete' && (isset($_REQUEST['id']) || isset($_REQUEST['resume_skip_current']))
    && !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
 http_response_code(403);
 echo createErrorMessage('Aktion nicht bestätigt','Öffne das Saisonformular erneut und bestätige die Aktion.',true);
 return;
}

if (!function_exists('seasonCompleteParseIdList')) {
	function seasonCompleteParseIdList($raw) {
		$ids = array();
		foreach (explode(',', (string) $raw) as $item) {
			$id = (int) trim((string) $item);
			if ($id > 0) {
				$ids[] = $id;
			}
		}
		return array_values(array_unique($ids));
	}
}

if (!function_exists('renderSeasonCompleteBatchContinueForm')) {
	function renderSeasonCompleteBatchContinueForm($site, $remaining, $total, $done, $autoSubmit = true, $failedIds = array()) {
		global $acCsrf;
		$remaining = array_values(array_filter(array_map('intval', $remaining), function($v) {
			return $v > 0;
		}));
		$failedIds = array_values(array_filter(array_map('intval', $failedIds), function($v) {
			return $v > 0;
		}));
		$failedIds = array_values(array_unique($failedIds));
		$failedCount = count($failedIds);
		$processed = max(0, min((int) $total, (int) $done + $failedCount));
		$percent = ((int) $total > 0) ? (int) floor(($processed * 100) / (int) $total) : 100;
		$percent = max(0, min(100, $percent));

		echo '<div class="well" style="margin-top: 12px;">';
		echo '<h4>Saison-Batch Fortschritt</h4>';
		echo '<div class="progress progress-striped active" style="margin-bottom: 8px;">';
		echo '<div class="bar" style="width:' . $percent . '%;">' . $percent . '%</div>';
		echo '</div>';
		echo '<p><strong>Abgeschlossen:</strong> ' . (int) $done . ' / <strong>Fehler übersprungen:</strong> ' . $failedCount . ' / <strong>Noch offen im Batch:</strong> ' . count($remaining) . ' / <strong>Gesamt:</strong> ' . (int) $total . '</p>';
		if ($failedCount) {
			echo '<p class="text-warning">Übersprungene Saison-IDs: ' . escapeOutput(implode(', ', $failedIds)) . '</p>';
		}
		echo '</div>';

		if (!count($remaining)) {
			if (isset($_SESSION['season_complete_batch'])) {
				unset($_SESSION['season_complete_batch']);
			}
			if ($failedCount) {
				echo createErrorMessage('Saison-Batch beendet', 'Alle verarbeitbaren Saisons wurden abgeschlossen. ' . $failedCount . ' Saison(en) wurden wegen Fehlern übersprungen und müssen separat geprüft werden.', true);
			} else {
				echo createSuccessMessage('Alle offenen Saisons wurden abgeschlossen.', '');
			}
			echo '<p>&raquo; <a href=\'?site='. escapeOutput($site) .'\'>'. getMessage('back_label') . '</a></p>';
			return;
		}

		$nextId = (int) $remaining[0];
		$preserveKeys = array(
			'playerdisableage',
			'target_missed_firemanager',
			'target_missed_popularityreduction',
			'target_missed_penalty',
			'target_accomplished_reward',
			'reserve_promote_rank_from',
			'reserve_promote_rank_to',
			'reserve_promote_target_league',
			'reserve_relegate_rank_from',
			'reserve_relegate_rank_to',
			'reserve_relegate_target_league',
			'reserve_rank1_reward',
			'reserve_rank2_reward',
			'reserve_rank3_reward',
			'youthplayers_age_delete'
		);
		$preservedValues = array();
		if (isset($_SESSION['season_complete_batch']) && isset($_SESSION['season_complete_batch']['values']) && is_array($_SESSION['season_complete_batch']['values'])) {
			$preservedValues = $_SESSION['season_complete_batch']['values'];
		}
		foreach ($preserveKeys as $k) {
			if (isset($_POST[$k])) {
				$preservedValues[$k] = (string) $_POST[$k];
			} elseif (!isset($preservedValues[$k])) {
				$preservedValues[$k] = '';
			}
		}
		$_SESSION['season_complete_batch'] = array(
			'site' => (string) $site,
			'remaining' => $remaining,
			'total' => (int) $total,
			'done' => (int) $done,
			'failed' => $failedIds,
			'auto' => $autoSubmit ? 1 : 0,
			'values' => $preservedValues
		);

		echo '<form id="batchSeasonCompleteForm" method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '?site=' . escapeOutput($site) . '&show=complete">';
		echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
		echo acActionField($acCsrf);
		echo '<input type="hidden" name="show" value="complete" />';
		echo '<input type="hidden" name="id" value="' . $nextId . '" />';
		echo '<input type="hidden" name="_batch_ids" value="' . escapeOutput(implode(',', $remaining)) . '" />';
		echo '<input type="hidden" name="_batch_total" value="' . (int) $total . '" />';
		echo '<input type="hidden" name="_batch_done" value="' . (int) $done . '" />';
		echo '<input type="hidden" name="_batch_failed_ids" value="' . escapeOutput(implode(',', $failedIds)) . '" />';
		echo '<input type="hidden" name="_season_batch_autocontinue" value="' . ($autoSubmit ? '1' : '0') . '" />';
		foreach ($preserveKeys as $k) {
			$v = isset($preservedValues[$k]) ? (string) $preservedValues[$k] : '';
			echo '<input type="hidden" name="' . escapeOutput($k) . '" value="' . escapeOutput($v) . '" />';
		}
		echo '<p><button type="submit" class="btn btn-primary">Weiter (nächste Saison)</button> <span class="help-inline">Nächste Saison-ID: ' . $nextId . '</span></p>';
		echo '</form>';
		if ($autoSubmit) {
			echo '<p class="text-warning">Der automatische Server-Reload wurde deaktiviert, weil einzelne Saisons die Seite weiß ziehen können. Bitte den Button benutzen oder den Batch über "Alle offenen Saisons" neu im Browser-Runner starten.</p>';
		}
	}
}


if ($show == 'complete' && !isset($_REQUEST['id']) && isset($_SESSION['season_complete_batch']) && is_array($_SESSION['season_complete_batch'])) {
	$batchState = $_SESSION['season_complete_batch'];
	$remaining = isset($batchState['remaining']) && is_array($batchState['remaining']) ? $batchState['remaining'] : array();
	$total = isset($batchState['total']) ? (int) $batchState['total'] : count($remaining);
	$done = isset($batchState['done']) ? (int) $batchState['done'] : 0;
	$failedIds = isset($batchState['failed']) && is_array($batchState['failed']) ? $batchState['failed'] : array();
	if (isset($_REQUEST['resume_skip_current']) && count($remaining)) {
		$failedIds[] = (int) $remaining[0];
		$failedIds = array_values(array_unique(array_filter($failedIds, function($v) { return (int) $v > 0; })));
		array_shift($remaining);
		$_SESSION['season_complete_batch']['remaining'] = $remaining;
		$_SESSION['season_complete_batch']['failed'] = $failedIds;
	}
	echo createErrorMessage('Saison-Batch wurde wieder aufgenommen', 'Die Seite wurde ohne aktuelle Saison-ID geladen. Der zuletzt gespeicherte Fortschritt wird fortgesetzt.', true);
	if (count($remaining)) {
		echo '<form method="post" action="?site=' . escapeOutput($site) . '&amp;show=complete">'.acActionField($acCsrf)
		    .'<button type="submit" name="resume_skip_current" value="1" class="btn btn-warning">Nächste Saison-ID '.(int)$remaining[0].' überspringen</button></form>';
	}
	renderSeasonCompleteBatchContinueForm($site, $remaining, max($total, $done + count($remaining) + count($failedIds)), $done, false, $failedIds);
	return;
}

if ($show == 'ajax-season-status') {
	$statusId = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
	$status = 'missing';
	if ($statusId > 0) {
		$statusRes = $db->querySelect('beendet', 'saison', 'id = %d', $statusId, 1);
		$statusRow = $statusRes ? $statusRes->fetch_array() : null;
		if ($statusRes) {
			$statusRes->free();
		}
		if ($statusRow) {
			$status = ((int) $statusRow['beendet'] === 1) ? 'closed' : 'open';
		}
	}
	echo '<!--SEASON_STATUS:' . escapeOutput($status) . '-->';
	return;
}

//********** Pick season **********
if (!$show) {

  ?>

  <p><?php echo getMessage('season_complete_introduction'); ?></p>

  <?php
  $columns = array();
  $columns['S.id'] = 'id';
  $columns['S.name'] = 'name';
  $columns['L.name'] = 'league_name';

  $fromTable = 'saison AS S INNER JOIN liga AS L ON L.id = S.liga_id';

  $whereCondition = 'S.beendet = \'0\' AND (L.is_reserve = 1 OR 0 = (SELECT COUNT(*) FROM spiel AS M WHERE M.berechnet = \'0\' AND M.saison_id = S.id)) ORDER BY L.name ASC, S.name ASC';
  $result = $db->querySelect($columns, $fromTable, $whereCondition);
  if (!$result->num_rows) {
	echo '<p><strong>' . getMessage('season_complete_noseasons') . '</strong></p>';
  } else {
?>

  <table class='table table-striped'>
  	<thead>
  		<tr>
  			<th><?php echo getMessage('entity_season_name'); ?></th>
  			<th><?php echo getMessage('entity_season_liga_id'); ?></th>
  		</tr>
  	</thead>
  	<tbody>
  	<?php

		while ($season = $result->fetch_array()) {
			echo '<tr>';
			echo '<td><a href=\'?site='. $site . '&show=select&id='. $season['id'] . '\'>'. $season['name'] . '</a></td>';
			echo '<td>'. $season['league_name'] . '</td>';
			echo '</tr>';
		}

	?>
  	</tbody>
  </table>

  <?php
  }

  echo '<p style="margin-top:12px;">';
  echo '<a class="btn btn-warning" href="?site=' . $site . '&show=selectall">' . getMessage('season_complete_submit') . ' (Alle offenen Saisons)</a>';
  echo '</p>';

  $result->free();
}

	//********** select all seasons (single config, batch execution) **********
elseif ($show == 'selectall') {
	if (isset($_SESSION['season_complete_batch'])) {
		unset($_SESSION['season_complete_batch']);
	}
	$columns = array();
	$columns['S.id'] = 'id';
	$columns['S.name'] = 'name';
	$columns['L.name'] = 'league_name';
	$fromTable = 'saison AS S INNER JOIN liga AS L ON L.id = S.liga_id';
	$whereCondition = 'S.beendet = \'0\' AND (L.is_reserve = 1 OR 0 = (SELECT COUNT(*) FROM spiel AS M WHERE M.berechnet = \'0\' AND M.saison_id = S.id)) ORDER BY L.name ASC, S.name ASC';
	$result = $db->querySelect($columns, $fromTable, $whereCondition);
	$batchIds = array();
	while ($s = $result->fetch_array()) {
		$batchIds[] = (int) ($s['id'] ?? 0);
	}
	$result->free();
	$batchIds = array_values(array_filter($batchIds, function($v) { return $v > 0; }));
	if (!count($batchIds)) {
		echo '<p><strong>' . getMessage('season_complete_noseasons') . '</strong></p>';
		return;
	}
	$firstId = (int) $batchIds[0];
	?>
	<form id='seasonCompleteBatchConfigForm' action='<?php echo $_SERVER['PHP_SELF']; ?>?site=<?php echo escapeOutput($site); ?>&show=complete' method='post' class='form-horizontal'>
	<?=acActionField($acCsrf)?>
	<input type='hidden' name='show' value='complete'>
	<input type='hidden' name='id' value='<?php echo $firstId; ?>'>
	<input type='hidden' name='site' value='<?php echo $site; ?>'>
	<input type='hidden' name='_batch_ids' value='<?php echo escapeOutput(implode(',', $batchIds)); ?>'>
	<input type='hidden' name='_batch_total' value='<?php echo count($batchIds); ?>'>
	<input type='hidden' name='_batch_done' value='0'>
	<input type='hidden' name='_batch_failed_ids' value=''>
	<fieldset>
	<legend>Alle offenen Saisons beenden (<?php echo count($batchIds); ?>)</legend>
	<?php
	$formFields = array();
	$formFields['playerdisableage'] = array('type' => 'number', 'value' => 35, 'required' => 'false');
	$formFields['target_missed_firemanager'] = array('type' => 'boolean', 'value' => 0, 'required' => 'false');
	$formFields['target_missed_popularityreduction'] = array('type' => 'percent', 'value' => 20, 'required' => 'false');
	$formFields['target_missed_penalty'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['target_accomplished_reward'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_promote_rank_from'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_promote_rank_to'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_promote_target_league'] = array('type' => 'foreign_key', 'labelcolumns' => 'land,name', 'jointable' => 'liga', 'entity' => 'league', 'value' => '', 'required' => 'false');
	$formFields['reserve_relegate_rank_from'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_relegate_rank_to'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_relegate_target_league'] = array('type' => 'foreign_key', 'labelcolumns' => 'land,name', 'jointable' => 'liga', 'entity' => 'league', 'value' => '', 'required' => 'false');
	$formFields['reserve_rank1_reward'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_rank2_reward'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_rank3_reward'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['youthplayers_age_delete'] = array('type' => 'number', 'value' => 20, 'required' => 'false');
	foreach ($formFields as $fieldId => $fieldInfo) {
		echo FormBuilder::createFormGroup($i18n, $fieldId, $fieldInfo, $fieldInfo['value'], 'season_complete_label_');
	}
	?>
	</fieldset>
	<div class='form-actions'>
		<label class='checkbox' style='margin-bottom: 10px;'>
			<input type='checkbox' name='_season_batch_autocontinue' value='1' checked='checked'>
			Automatisch mit Fortschritt weiterlaufen lassen
		</label>
		<label style='display:block; margin-bottom: 10px;'>
			Timeout pro Saison in Minuten
			<input id='seasonCompleteBatchTimeoutMinutes' type='number' min='0' value='0' style='width:80px; margin-left:8px;'>
			<span class='help-inline'>0 = kein automatisches Überspringen, nur manuell per Button</span>
		</label>
		<input id='seasonCompleteBatchStartButton' type='button' class='btn btn-primary' value='Alle offenen Saisons jetzt beenden'>
		<a class='btn' href='?site=<?php echo $site; ?>'><?php echo getMessage('button_cancel'); ?></a>
	</div>
	<noscript>
		<div class='alert alert-warning'>Der sichere Batch-Lauf braucht JavaScript, damit der Fortschritt sichtbar bleibt und einzelne hängende Saisons übersprungen werden können.</div>
	</noscript>
	<div id='seasonCompleteBrowserRunner' class='well' style='display:none; margin-top:16px;'>
		<h4>Saison-Batch läuft im Browser</h4>
		<div class='progress progress-striped active' style='margin-bottom:8px;'>
			<div id='seasonCompleteBrowserRunnerBar' class='bar' style='width:0;'>0%</div>
		</div>
		<p id='seasonCompleteBrowserRunnerStatus'>Bereit.</p>
		<p>
			<button id='seasonCompleteBrowserRunnerSkip' type='button' class='btn btn-warning' disabled='disabled'>Aktuelle Saison überspringen</button>
			<a class='btn' href='?site=<?php echo $site; ?>'>Zurück zur Übersicht</a>
		</p>
		<div id='seasonCompleteBrowserRunnerLog' style='max-height:240px; overflow:auto; border:1px solid #ddd; padding:8px; background:#fff;'></div>
	</div>
	<script>
	(function() {
		var form = document.getElementById('seasonCompleteBatchConfigForm');
		var startButton = document.getElementById('seasonCompleteBatchStartButton');
		var panel = document.getElementById('seasonCompleteBrowserRunner');
		var bar = document.getElementById('seasonCompleteBrowserRunnerBar');
		var status = document.getElementById('seasonCompleteBrowserRunnerStatus');
		var log = document.getElementById('seasonCompleteBrowserRunnerLog');
		var skipButton = document.getElementById('seasonCompleteBrowserRunnerSkip');
		var timeoutMinutesInput = document.getElementById('seasonCompleteBatchTimeoutMinutes');
		var currentController = null;
		var skipCurrent = false;
		var timeoutCurrent = false;

		function escapeHtml(text) {
			return String(text).replace(/[&<>"']/g, function(ch) {
				return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'})[ch];
			});
		}

		function addLog(message, cls) {
			var div = document.createElement('div');
			div.className = cls || '';
			div.innerHTML = message;
			log.appendChild(div);
			log.scrollTop = log.scrollHeight;
		}

		function updateProgress(done, failed, total, currentId) {
			var processed = Math.min(total, done + failed);
			var pct = total > 0 ? Math.floor((processed * 100) / total) : 100;
			bar.style.width = pct + '%';
			bar.innerHTML = pct + '%';
			status.innerHTML = 'Abgeschlossen: <strong>' + done + '</strong> / Fehler übersprungen: <strong>' + failed + '</strong> / Gesamt: <strong>' + total + '</strong>' + (currentId ? ' / Aktuell: Saison-ID <strong>' + currentId + '</strong>' : '');
		}

		function responseLooksFailed(text) {
			if (!text || !String(text).replace(/\s+/g, '').length) {
				return true;
			}
			return /Invalid request|Item does not exist|Fehler bei Saison-Verarbeitung|alert-danger|alert-error|Fatal error|Parse error|Uncaught/i.test(text);
		}

		function sleep(ms) {
			return new Promise(function(resolve) { window.setTimeout(resolve, ms); });
		}

		function checkSeasonClosed(id, attempts) {
			var maxAttempts = attempts || 1;
			var currentAttempt = 0;
			function poll() {
				currentAttempt++;
				return fetch('index.php?site=<?php echo escapeOutput($site); ?>&show=ajax-season-status&id=' + encodeURIComponent(id), {
					method: 'GET',
					credentials: 'same-origin'
				}).then(function(response) {
					return response.text();
				}).then(function(text) {
					if (/SEASON_STATUS:closed/i.test(text)) {
						return true;
					}
					if (currentAttempt < maxAttempts) {
						return sleep(5000).then(poll);
					}
					return false;
				}).catch(function() {
					if (currentAttempt < maxAttempts) {
						return sleep(5000).then(poll);
					}
					return false;
				});
			}
			return poll();
		}

		function runOne(id) {
			var data = new FormData(form);
			data.set('show', 'complete');
			data.set('id', id);
			data.delete('_batch_ids');
			data.delete('_batch_total');
			data.delete('_batch_done');
			data.delete('_batch_failed_ids');
			data.set('_season_ajax_step', '1');

			if (window.AbortController) {
				currentController = new AbortController();
			} else {
				currentController = null;
			}
			skipCurrent = false;
			timeoutCurrent = false;
			skipButton.disabled = false;
			var timeoutId = null;

			var options = { method: 'POST', body: data, credentials: 'same-origin' };
			if (currentController) {
				options.signal = currentController.signal;
				var timeoutMinutes = timeoutMinutesInput ? parseInt(timeoutMinutesInput.value, 10) : 0;
				if (timeoutMinutes > 0) {
					timeoutId = window.setTimeout(function() {
						timeoutCurrent = true;
						currentController.abort();
					}, timeoutMinutes * 60000);
				}
			}

			return fetch('index.php?site=<?php echo escapeOutput($site); ?>&show=complete', options)
				.then(function(response) {
					return response.text().then(function(text) {
						return { ok: response.ok, status: response.status, text: text };
					});
				})
				.catch(function(err) {
					var reason = String(err && err.message ? err.message : err);
					if (skipCurrent) {
						reason = 'Manuell uebersprungen.';
					} else if (timeoutCurrent) {
						reason = 'Timeout erreicht.';
					}
					return { ok: false, status: 0, text: reason };
				})
				.then(function(result) {
					if (timeoutId) {
						window.clearTimeout(timeoutId);
					}
					skipButton.disabled = true;
					currentController = null;
					return result;
				});
		}

		if (skipButton) {
			skipButton.addEventListener('click', function() {
				skipCurrent = true;
				if (currentController) {
					currentController.abort();
				}
			});
		}

		function startBatch(event) {
			if (event) {
				event.preventDefault();
			}
			if (!form) {
				return;
			}
				var auto = form.querySelector('input[name="_season_batch_autocontinue"]');
				if (!window.fetch || !auto || !auto.checked) {
					alert('Der sichere Batch-Lauf ist in diesem Browser nicht verfügbar. Bitte JavaScript/fetch aktivieren.');
					return;
				}

				var idsField = form.querySelector('input[name="_batch_ids"]');
				var ids = idsField ? idsField.value.split(',').map(function(v) { return parseInt(v, 10); }).filter(function(v) { return v > 0; }) : [];
				var total = ids.length;
				var done = 0;
				var failed = 0;
				var failedIds = [];

				if (!total) {
					return;
				}

				panel.style.display = 'block';
				startButton.disabled = true;
				updateProgress(done, failed, total, null);
				addLog('<strong>Batch gestartet:</strong> ' + total + ' offene Saisons.', 'text-info');

				var chain = Promise.resolve();
				ids.forEach(function(id) {
					chain = chain.then(function() {
						updateProgress(done, failed, total, id);
						addLog('Starte Saison-ID ' + id + '...', '');
						return runOne(id).then(function(result) {
							if (!result.ok || responseLooksFailed(result.text)) {
								addLog('<span class="text-warning">Saison-ID ' + id + ' meldete keinen sauberen Browser-Abschluss. Prüfe, ob sie serverseitig trotzdem beendet wurde...</span>', 'text-warning');
								return checkSeasonClosed(id, 6).then(function(isClosed) {
									if (isClosed) {
										done++;
										addLog('<span class="text-success">Saison-ID ' + id + ' wurde serverseitig abgeschlossen.</span>', 'text-success');
									} else {
										failed++;
										failedIds.push(id);
										addLog('<span class="text-error">Saison-ID ' + id + ' wurde uebersprungen.</span> <small>Status: ' + result.status + ' / ' + escapeHtml(result.text).slice(0, 180) + '</small>', 'text-error');
									}
									updateProgress(done, failed, total, null);
									return sleep(600);
								});
							} else {
								done++;
								addLog('<span class="text-success">Saison-ID ' + id + ' abgeschlossen.</span>', 'text-success');
								updateProgress(done, failed, total, null);
								return sleep(600);
							}
						});
					});
				});

				chain.then(function() {
					startButton.disabled = false;
					skipButton.disabled = true;
					updateProgress(done, failed, total, null);
					if (failedIds.length) {
						addLog('<strong class="text-warning">Batch fertig mit uebersprungenen Saisons:</strong> ' + escapeHtml(failedIds.join(', ')), 'text-warning');
					} else {
						addLog('<strong class="text-success">Batch fertig. Alle Saisons verarbeitet.</strong>', 'text-success');
					}
				});
		}

		if (form) {
			form.addEventListener('submit', startBatch);
		}
		if (startButton) {
			startButton.addEventListener('click', startBatch);
		}
	})();
	</script>
	</form>
	<?php
}

	//********** selected season **********
elseif ($show == 'select') {
	$columns = '*';
	$whereCondition = 'id = %d';
	$result = $db->querySelect($columns, 'saison', $whereCondition, $id, 1);
	$season = $result->fetch_array();
	if (!$season) {
		throw new Exception('Invalid URL - Item does not exist.');
	}
	$result->free();
	$leagueRes = $db->querySelect('is_reserve', 'liga', 'id = %d', (int) $season['liga_id'], 1);
	$leagueRow = $leagueRes->fetch_array();
	$leagueRes->free();
	$isReserveLeague = ($leagueRow && isset($leagueRow['is_reserve']) && (int) $leagueRow['is_reserve'] === 1);

	?>
	<form action='<?php echo $_SERVER['PHP_SELF']; ?>?site=<?php echo escapeOutput($site); ?>' method='post' class='form-horizontal'>
	<?=acActionField($acCsrf)?>
	<input type='hidden' name='show' value='complete'>
	<input type='hidden' name='id' value='<?php echo $id; ?>'>
	<input type='hidden' name='site' value='<?php echo $site; ?>'>

	<fieldset>
	<legend><?php echo escapeOutput($season['name']); ?></legend>

	<?php
	$formFields = array();

	$formFields['playerdisableage'] = array('type' => 'number', 'value' => 35, 'required' => 'false');
	$formFields['target_missed_firemanager'] = array('type' => 'boolean', 'value' => 0, 'required' => 'false');
	$formFields['target_missed_popularityreduction'] = array('type' => 'percent', 'value' => 20, 'required' => 'false');
	$formFields['target_missed_penalty'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['target_accomplished_reward'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_promote_rank_from'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_promote_rank_to'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_promote_target_league'] = array('type' => 'foreign_key', 'labelcolumns' => 'land,name', 'jointable' => 'liga', 'entity' => 'league', 'value' => '', 'required' => 'false');
	$formFields['reserve_relegate_rank_from'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_relegate_rank_to'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_relegate_target_league'] = array('type' => 'foreign_key', 'labelcolumns' => 'land,name', 'jointable' => 'liga', 'entity' => 'league', 'value' => '', 'required' => 'false');
	$formFields['reserve_rank1_reward'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_rank2_reward'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['reserve_rank3_reward'] = array('type' => 'number', 'value' => 0, 'required' => 'false');
	$formFields['youthplayers_age_delete'] = array('type' => 'number', 'value' => ($isReserveLeague ? 0 : 20), 'required' => 'false');
	foreach ($formFields as $fieldId => $fieldInfo) {
		echo FormBuilder::createFormGroup($i18n, $fieldId, $fieldInfo, $fieldInfo['value'], 'season_complete_label_');
	}
	?>
	</fieldset>
	<div class='form-actions'>
		<input type='submit' class='btn btn-primary' accesskey='s' title='Alt + s' value='<?php echo getMessage('season_complete_submit'); ?>'>
		<input type='reset' class='btn' value='<?php echo getMessage('button_reset'); ?>'>
	</div>
  </form>
	<?php

		//********** end season **********
	} elseif ($show == 'complete') {
		// Prevent white-screen on long-running batch processing (many leagues).
		$isAjaxStep = (isset($_POST['_season_ajax_step']) && (string) $_POST['_season_ajax_step'] === '1');
		if (function_exists('set_time_limit')) {
			@set_time_limit(0);
		}
		if (!$isAjaxStep && function_exists('ignore_user_abort')) {
			@ignore_user_abort(true);
		}
		@ini_set('memory_limit', '512M');
		@ini_set('display_errors', '1');
		if ($admin['r_demo']) $err[] = getMessage('validationerror_no_changes_as_demo');
		$batchIdsRaw = isset($_POST['_batch_ids']) ? trim((string) $_POST['_batch_ids']) : '';
	$batchIds = seasonCompleteParseIdList($batchIdsRaw);
	$batchFailedIds = seasonCompleteParseIdList(isset($_POST['_batch_failed_ids']) ? $_POST['_batch_failed_ids'] : '');
	$autoContinueBatch = (isset($_POST['_season_batch_autocontinue']) && (string) $_POST['_season_batch_autocontinue'] === '1');
	$batchTotal = isset($_POST['_batch_total']) ? (int) $_POST['_batch_total'] : count($batchIds);
	$batchDoneBefore = isset($_POST['_batch_done']) ? (int) $_POST['_batch_done'] : 0;
	if ($batchTotal < count($batchIds)) {
		$batchTotal = count($batchIds);
	}
	if ($batchDoneBefore < 0) {
		$batchDoneBefore = 0;
	}
	if (count($batchFailedIds)) {
		$batchIds = array_values(array_filter($batchIds, function($x) use ($batchFailedIds) {
			return !in_array((int) $x, $batchFailedIds, true);
		}));
	}
	$isBatchMode = (count($batchIds) > 1 || $batchTotal > 1);
	if ($isBatchMode && count($batchIds)) {
		$openBatchIds = array();
		foreach ($batchIds as $batchSeasonId) {
			$openSeasonRes = $db->querySelect('id', 'saison', 'id = %d AND beendet = \'0\'', (int) $batchSeasonId, 1);
			$openSeason = $openSeasonRes ? $openSeasonRes->fetch_array() : null;
			if ($openSeasonRes) $openSeasonRes->free();
			if ($openSeason) {
				$openBatchIds[] = (int) $batchSeasonId;
			}
		}
		$batchIds = array_values($openBatchIds);
		if (!count($batchIds)) {
			renderSeasonCompleteBatchContinueForm($site, array(), max($batchTotal, $batchDoneBefore + count($batchFailedIds)), $batchDoneBefore, false, $batchFailedIds);
			return;
		}
		if (!in_array((int) $id, $batchIds, true)) {
			$id = (int) $batchIds[0];
		}
	}
	if ($isBatchMode) {
		register_shutdown_function(function() use ($site, $batchIds, $id, $batchTotal, $batchDoneBefore, $batchFailedIds, $autoContinueBatch) {
			$error = error_get_last();
			if (!$error) return;
			$fatalTypes = array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR);
			if (defined('E_RECOVERABLE_ERROR')) $fatalTypes[] = E_RECOVERABLE_ERROR;
			if (!in_array((int) $error['type'], $fatalTypes, true)) return;

			$remaining = array_values(array_filter($batchIds, function($x) use ($id) {
				return (int) $x !== (int) $id;
			}));
			$done = $batchDoneBefore;
			$failedIds = array_values(array_unique(array_merge($batchFailedIds, array((int) $id))));
			$total = max((int) $batchTotal, $done + count($remaining) + count($failedIds));
			echo '<div class="alert alert-danger">';
			echo '<strong>Saison-Abschluss wurde bei Saison-ID ' . (int) $id . ' unterbrochen.</strong><br>';
			echo escapeOutput($error['message']);
			if (!empty($error['file'])) {
				echo '<br><small>' . escapeOutput($error['file']) . ':' . (int) $error['line'] . '</small>';
			}
			echo '</div>';
			echo '<p>Die fehlerhafte Saison wurde in diesem Batch übersprungen, damit die restlichen offenen Saisons weiter verarbeitet werden können.</p>';
			renderSeasonCompleteBatchContinueForm($site, $remaining, $total, $done, $autoContinueBatch, $failedIds);
			if (function_exists('ob_flush')) @ob_flush();
			if (function_exists('flush')) @flush();
		});
	}

		if (isset($err)) {

			include('validationerror.inc.php');

		} else {

			$seasonCompleted = false;
			$seasonCloseLock = null;
			require_once BASE_FOLDER.'/classes/services/RmdSeasonCloseChecks.class.php';
			require_once BASE_FOLDER.'/classes/services/RmdSeasonCheckpoints.class.php';

			try {

			$seasonCloseLock = RmdSeasonCloseChecks::lock($db);
			if (!RmdSeasonCheckpoints::ready($db)) throw new DomainException('Bitte zuerst die Royal-Matchday-Migration 202612020008 ausführen.');
			$columns = '*';
			$whereCondition = 'id = %d AND beendet = \'0\'';
			$result = $db->querySelect($columns, 'saison', $whereCondition, $id, 1);
			$season = $result->fetch_array();
		if (!$season) {
			if ($result) $result->free();
			if ($isBatchMode) {
				$remaining = array_values(array_filter($batchIds, function($x) use ($id) {
					return (int) $x !== (int) $id;
				}));
				echo createErrorMessage('Saison wurde übersprungen', 'Saison-ID ' . (int) $id . ' ist nicht mehr offen oder existiert nicht.', true);
				renderSeasonCompleteBatchContinueForm($site, $remaining, max($batchTotal, $batchDoneBefore + count($remaining) + count($batchFailedIds)), $batchDoneBefore, $autoContinueBatch, $batchFailedIds);
				return;
			}
			throw new Exception('Invalid request - Item does not exist.');
		}
		$result->free();
		$leagueRes = $db->querySelect('is_reserve', 'liga', 'id = %d', $season['liga_id'], 1);
		$leagueRow = $leagueRes->fetch_array();
		$leagueRes->free();
		$isReserveLeague = ($leagueRow && isset($leagueRow['is_reserve']) && (int) $leagueRow['is_reserve'] === 1);
		if (class_exists('LeagueDataService')) {
			LeagueDataService::ensureLeagueStructureColumns($db, 'liga');
		}
		$isBackgroundLeague = class_exists('BackgroundLeagueSimulationService', false)
				&& BackgroundLeagueSimulationService::isBackgroundLeague($db, (int) $season['liga_id']);
		if ($isBackgroundLeague) {
			BackgroundLeagueSimulationService::ensureMinimumSquadsForLeague($db, (int) $season['liga_id']);
			BackgroundLeagueSimulationService::simulateOpenMatchesForSeason($website, $db, (int) $season['id']);
		}
		if (!$isReserveLeague && !empty($season['season_cycle_id'])) {
			require_once BASE_FOLDER.'/classes/services/RmdLeagueAwardScheduler.class.php';
			RmdLeagueAwardScheduler::run($db,(int)$season['season_cycle_id']);
		}
		RmdSeasonCloseChecks::assertLeagueCanClose($db,$season);
		if ($isBatchMode) {
			$currentIndex = $batchDoneBefore + count($batchFailedIds) + 1;
			$currentIndex = max(1, min((int) $batchTotal, $currentIndex));
			$progressBefore = ((int) $batchTotal > 0) ? (int) floor((($currentIndex - 1) * 100) / (int) $batchTotal) : 0;
			echo '<div class="well" style="margin-top:12px;">';
			echo '<h4>Saisonabschluss läuft</h4>';
			echo '<div class="progress progress-striped active" style="margin-bottom:8px;">';
			echo '<div class="bar" style="width:' . $progressBefore . '%;">' . $progressBefore . '%</div>';
			echo '</div>';
			echo '<p><strong>Aktuell:</strong> ' . escapeOutput($season['name']) . ' (Saison-ID ' . (int) $season['id'] . ', Liga-ID ' . (int) $season['liga_id'] . ')</p>';
			echo '<p><strong>Fortschritt:</strong> ' . (int) $batchDoneBefore . ' abgeschlossen, ' . count($batchFailedIds) . ' übersprungen, Schritt ' . $currentIndex . ' von ' . (int) $batchTotal . '.</p>';
			echo '</div>';
			if (function_exists('ob_flush')) @ob_flush();
			if (function_exists('flush')) @flush();
		}
			require_once BASE_FOLDER.'/classes/services/RmdLeagueSeasonClose.class.php';
			RmdLeagueSeasonClose::apply($website,$db,$i18n,$season,$_POST,$isReserveLeague,$isBackgroundLeague);
			$seasonCompleted = true;

			} catch (Throwable $e) {
				// In batch mode, a failed season must not stop the entire batch.
				if ($isBatchMode) {
					echo createErrorMessage('Fehler bei Saison-Verarbeitung', $e->getMessage(), true);
					$batchFailedIds = array_values(array_unique(array_merge($batchFailedIds, array((int) $id))));
					$remaining = array_values(array_filter($batchIds, function($x) use ($id) {
						return (int) $x !== (int) $id;
					}));
					echo '<p>Diese Saison wurde nicht als abgeschlossen gezählt und aus dem aktuellen Batch übersprungen.</p>';
					renderSeasonCompleteBatchContinueForm($site, $remaining, max($batchTotal, $batchDoneBefore + count($remaining) + count($batchFailedIds)), $batchDoneBefore, $autoContinueBatch, $batchFailedIds);
					return;
				} else {
					throw $e;
				}
			} finally {
				if ($seasonCloseLock !== null) RmdSeasonCloseChecks::unlock($db,$seasonCloseLock);
			}

			if ($isBatchMode) {
				if (!$seasonCompleted) {
					$remaining = array_values(array_filter($batchIds, function($x) use ($id) {
						return (int) $x !== (int) $id;
					}));
					renderSeasonCompleteBatchContinueForm($site, $remaining, max($batchTotal, $batchDoneBefore + count($remaining) + count($batchFailedIds)), $batchDoneBefore, $autoContinueBatch, $batchFailedIds);
					return;
				}
				$remaining = array_values(array_filter($batchIds, function($x) use ($id) {
					return (int) $x !== (int) $id;
				}));
				$done = $batchDoneBefore + 1;
				$total = max($batchTotal, $done + count($remaining) + count($batchFailedIds));
				echo createSuccessMessage('Saison abgeschlossen (' . $done . '/' . $total . ')', '');
				if (count($remaining)) {
				renderSeasonCompleteBatchContinueForm($site, $remaining, $total, $done, $autoContinueBatch, $batchFailedIds);
			} else {
				renderSeasonCompleteBatchContinueForm($site, array(), $total, $done, false, $batchFailedIds);
			}
		} else {
			echo createSuccessMessage(getMessage('alert_save_success'), '');
			echo '<p>&raquo; <a href=\'?site='. $site .'\'>'. getMessage('back_label') . '</a></p>';
		}

	}
}

?>
