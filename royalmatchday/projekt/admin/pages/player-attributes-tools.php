<?php

$mainTitle = getMessage('player-attributes-tools_navlabel');

if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . getMessage('error_access_denied') . '</p>';
	exit;
}

if (class_exists('PlayerGlobalAttributeService')) {
	PlayerGlobalAttributeService::ensureSchema($db);
	PlayerGlobalAttributeService::ensureYouthplayerSchema($db);
}

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p class="text-muted">' . getMessage('player_attributes_tools_intro') . '</p>';

if (!function_exists('pat_render_count_rows')) {
	function pat_msg($id, $fallback) {
		$msg = getMessage($id);
		if (!is_string($msg) || strpos($msg, '???') === 0) {
			return (string) $fallback;
		}
		return $msg;
	}
}

if (!function_exists('pat_render_count_rows')) {
	function pat_render_count_rows($db, $table, $column, $where = '1=1', $limit = 20) {
		$limit = max(1, min(100, (int) $limit));
		$sql = 'SELECT COALESCE(NULLIF(TRIM(`' . $column . '`), \'\'), \'(leer)\') AS label, COUNT(*) AS hits'
			. ' FROM `' . $table . '` WHERE ' . $where
			. ' GROUP BY label ORDER BY hits DESC, label ASC LIMIT ' . $limit;
		$res = @$db->connection->query($sql);
		$rows = array();
		if ($res) {
			while ($row = $res->fetch_array()) {
				$rows[] = array(
					'label' => (string) ($row['label'] ?? ''),
					'hits' => (int) ($row['hits'] ?? 0),
				);
			}
			$res->free();
		}
		return $rows;
	}
}

if (!function_exists('pat_render_distribution_table')) {
	function pat_render_distribution_table($title, array $rows) {
		echo '<h3>' . escapeOutput($title) . '</h3>';
		echo '<table class="table table-striped table-bordered">';
		echo '<thead><tr><th>' . escapeOutput(getMessage('player_attributes_tools_report_col_key')) . '</th><th>'
			. escapeOutput(getMessage('player_attributes_tools_report_col_count')) . '</th></tr></thead><tbody>';
		if (!count($rows)) {
			echo '<tr><td colspan="2" class="muted">' . escapeOutput(getMessage('player_attributes_tools_report_empty')) . '</td></tr>';
		} else {
			foreach ($rows as $row) {
				echo '<tr><td>' . escapeOutput((string) ($row['label'] ?? '')) . '</td><td>' . (int) ($row['hits'] ?? 0) . '</td></tr>';
			}
		}
		echo '</tbody></table>';
	}
}

if (!function_exists('pat_compute_spread_health')) {
	function pat_compute_spread_health($db, $table, $where = '1=1', $limit = 25000) {
		$limit = max(100, min(50000, (int) $limit));
		$cols = array();
		if (class_exists('PlayerGlobalAttributeService')) {
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $k) {
				if ($k === 'kopfballspiel') {
					continue;
				}
				$cols[] = '`' . PlayerGlobalAttributeService::getDbColumnForKey($k) . '`';
			}
		}
		if (!count($cols)) {
			return array('total' => 0, 'avg_spread' => 0.0, 'narrow' => 0, 'healthy' => 0, 'wide' => 0, 'positions' => array());
		}
		$sql = 'SELECT `position_main`,' . implode(',', $cols) . ' FROM `' . $table . '` WHERE ' . $where . ' LIMIT ' . $limit;
		$res = @$db->connection->query($sql);
		$total = 0;
		$sumSpread = 0.0;
		$narrow = 0;
		$healthy = 0;
		$wide = 0;
		$byPos = array();
		if ($res) {
			while ($row = $res->fetch_array()) {
				$minV = 999;
				$maxV = -999;
				foreach ($cols as $cWrapped) {
					$c = trim($cWrapped, '`');
					$v = isset($row[$c]) ? (int) $row[$c] : 50;
					if ($v < $minV) $minV = $v;
					if ($v > $maxV) $maxV = $v;
				}
				$spread = max(0, $maxV - $minV);
				$total++;
				$sumSpread += $spread;
				if ($spread <= 8) $narrow++;
				else if ($spread <= 18) $healthy++;
				else $wide++;
				$pos = trim((string) ($row['position_main'] ?? ''));
				if ($pos === '') $pos = '(leer)';
				if (!isset($byPos[$pos])) $byPos[$pos] = array('count' => 0, 'sum' => 0.0);
				$byPos[$pos]['count']++;
				$byPos[$pos]['sum'] += $spread;
			}
			$res->free();
		}
		$posRows = array();
		foreach ($byPos as $pos => $d) {
			$cnt = (int) $d['count'];
			$avg = $cnt > 0 ? round(((float) $d['sum']) / $cnt, 2) : 0.0;
			$posRows[] = array('label' => $pos, 'hits' => $cnt, 'avg_spread' => $avg);
		}
		usort($posRows, function($a, $b) {
			if ($a['avg_spread'] == $b['avg_spread']) return $b['hits'] <=> $a['hits'];
			return ($b['avg_spread'] <=> $a['avg_spread']);
		});
		return array(
			'total' => $total,
			'avg_spread' => $total > 0 ? round($sumSpread / $total, 2) : 0.0,
			'narrow' => $narrow,
			'healthy' => $healthy,
			'wide' => $wide,
			'positions' => $posRows
		);
	}
}

if (!function_exists('pat_render_position_spread_table')) {
	function pat_render_position_spread_table($title, array $rows) {
		echo '<h3>' . escapeOutput($title) . '</h3>';
		echo '<table class="table table-striped table-bordered">';
		echo '<thead><tr><th>' . escapeOutput(getMessage('player_attributes_tools_report_col_key')) . '</th><th>'
			. escapeOutput(getMessage('player_attributes_tools_report_col_count')) . '</th><th>'
			. escapeOutput(getMessage('player_attributes_tools_report_col_avg_spread')) . '</th></tr></thead><tbody>';
		if (!count($rows)) {
			echo '<tr><td colspan="3" class="muted">' . escapeOutput(getMessage('player_attributes_tools_report_empty')) . '</td></tr>';
		} else {
			foreach ($rows as $row) {
				echo '<tr><td>' . escapeOutput((string) ($row['label'] ?? '')) . '</td><td>' . (int) ($row['hits'] ?? 0)
					. '</td><td>' . escapeOutput((string) ($row['avg_spread'] ?? '0')) . '</td></tr>';
			}
		}
		echo '</tbody></table>';
	}
}

if (!function_exists('pat_auto_heal_config')) {
	function pat_auto_heal_config() {
		$current = array(
			'player_archetype_enabled' => (int) getConfig('player_archetype_enabled'),
			'player_archetype_strength_pct' => (int) getConfig('player_archetype_strength_pct'),
			'player_style_modifier_strength_pct' => (int) getConfig('player_style_modifier_strength_pct'),
			'player_global_variance_min' => (int) getConfig('player_global_variance_min'),
			'player_global_variance_max' => (int) getConfig('player_global_variance_max'),
			'player_global_profile_spread' => (int) getConfig('player_global_profile_spread'),
			'player_global_role_bias_scale' => (int) getConfig('player_global_role_bias_scale'),
		);
		$target = array(
			'player_archetype_enabled' => '1',
			'player_archetype_strength_pct' => '130',
			'player_style_modifier_strength_pct' => '125',
			'player_global_variance_min' => '-10',
			'player_global_variance_max' => '10',
			'player_global_profile_spread' => '34',
			'player_global_role_bias_scale' => '130',
			'player_global_split_category_pct' => '45',
			'player_global_split_attribute_pct' => '55',
			'player_global_pos_weight_main' => '75',
			'player_global_pos_weight_second' => '18',
			'player_global_pos_weight_third' => '7',
		);
		$healthy = (
			$current['player_archetype_enabled'] === 1
			&& $current['player_archetype_strength_pct'] >= 115 && $current['player_archetype_strength_pct'] <= 160
			&& $current['player_style_modifier_strength_pct'] >= 110 && $current['player_style_modifier_strength_pct'] <= 155
			&& $current['player_global_variance_min'] <= -8 && $current['player_global_variance_min'] >= -14
			&& $current['player_global_variance_max'] >= 8 && $current['player_global_variance_max'] <= 14
			&& $current['player_global_profile_spread'] >= 28 && $current['player_global_profile_spread'] <= 42
			&& $current['player_global_role_bias_scale'] >= 115 && $current['player_global_role_bias_scale'] <= 170
		);
		if ($healthy) {
			return array('changed' => false, 'values' => array());
		}
		return array('changed' => true, 'values' => $target);
	}
}

if (!function_exists('pat_health_status')) {
	function pat_health_status(array $spread) {
		$total = (int) ($spread['total'] ?? 0);
		if ($total < 1) {
			return array('level' => 'yellow', 'label' => getMessage('player_attributes_tools_health_yellow'), 'reason' => getMessage('player_attributes_tools_health_no_data'));
		}
		$narrow = (int) ($spread['narrow'] ?? 0);
		$healthy = (int) ($spread['healthy'] ?? 0);
		$wide = (int) ($spread['wide'] ?? 0);
		$narrowPct = ($narrow * 100.0) / $total;
		$healthyPct = ($healthy * 100.0) / $total;
		$widePct = ($wide * 100.0) / $total;

		// Green: mostly healthy band, low extreme tails.
		if ($healthyPct >= 55.0 && $narrowPct <= 30.0 && $widePct <= 25.0) {
			return array('level' => 'green', 'label' => getMessage('player_attributes_tools_health_green'), 'reason' => getMessage('player_attributes_tools_health_reason_green'));
		}
		// Red: too flat or too chaotic.
		if ($narrowPct >= 45.0 || $widePct >= 35.0 || $healthyPct < 35.0) {
			return array('level' => 'red', 'label' => getMessage('player_attributes_tools_health_red'), 'reason' => getMessage('player_attributes_tools_health_reason_red'));
		}
		return array('level' => 'yellow', 'label' => getMessage('player_attributes_tools_health_yellow'), 'reason' => getMessage('player_attributes_tools_health_reason_yellow'));
	}
}

if (!function_exists('pat_health_label_class')) {
	function pat_health_label_class($level) {
		$l = (string) $level;
		if ($l === 'green') return 'success';
		if ($l === 'red') return 'important';
		return 'warning';
	}
}

if (!function_exists('pat_run_rebuild_batch')) {
	function pat_run_rebuild_batch($db, $force, $afterProId, $afterYouthId, $proChunk, $youthChunk, $maxSeconds = 7.0) {
		$out = array(
			'pro_processed' => 0,
			'pro_updated' => 0,
			'pro_errors' => 0,
			'youth_processed' => 0,
			'youth_updated' => 0,
			'youth_errors' => 0,
			'next_pro_after' => (int) $afterProId,
			'next_youth_after' => (int) $afterYouthId,
			'has_more_pro' => false,
			'has_more_youth' => false
		);
		$startedAt = microtime(true);
		$maxSeconds = max(2.0, min(20.0, (float) $maxSeconds));

		$proChunk = max(50, min(2000, (int) $proChunk));
		$youthChunk = max(50, min(5000, (int) $youthChunk));
		$afterProId = max(0, (int) $afterProId);
		$afterYouthId = max(0, (int) $afterYouthId);

		$lastProId = $afterProId;
		$proRows = 0;
		$res = $db->querySelect('*', 'spieler', "status = '1' AND id > " . $afterProId . " ORDER BY id ASC", array(), $proChunk);
		while ($row = $res->fetch_array()) {
			if ((microtime(true) - $startedAt) >= $maxSeconds) {
				// Keep request short to avoid host timeout/white page.
				$out['has_more_pro'] = true;
				break;
			}
			$proRows++;
			$out['pro_processed']++;
			$lastProId = (int) ($row['id'] ?? $lastProId);
			if (class_exists('PlayerGlobalAttributeService')) {
				try {
					$changes = PlayerGlobalAttributeService::rebuildForPlayerRow($db, $row, $force);
					if (count($changes)) {
						$out['pro_updated']++;
					}
				} catch (Throwable $te) {
					$out['pro_errors']++;
				}
			}
		}
		$res->free();
		$out['next_pro_after'] = $lastProId;
		$out['has_more_pro'] = ($out['has_more_pro'] || ($proRows >= $proChunk));

		if (class_exists('YouthPlayersDataService')) {
			try {
				$remaining = $maxSeconds - (microtime(true) - $startedAt);
				if ($remaining > 1.2) {
					$batch = YouthPlayersDataService::backfillYouthDerivedSkillsBatch($db, $youthChunk, $afterYouthId);
					$out['youth_processed'] = (int) ($batch['scanned'] ?? 0);
					$out['youth_updated'] = (int) ($batch['updated'] ?? 0);
					$out['next_youth_after'] = (int) ($batch['next_after_id'] ?? $afterYouthId);
					$out['has_more_youth'] = empty($batch['no_more_ids']);
				} else {
					$out['has_more_youth'] = true;
				}
			} catch (Throwable $te) {
				$out['youth_errors']++;
			}
		}
		return $out;
	}
}

if (!function_exists('pat_total_players_count')) {
	function pat_total_players_count($db) {
		$total = 0;
		$res = @$db->connection->query("SELECT COUNT(*) AS c FROM `spieler` WHERE status = '1'");
		if ($res) {
			$row = $res->fetch_array();
			$total = (int) ($row['c'] ?? 0);
			$res->free();
		}
		return $total;
	}
}

if (!function_exists('pat_run_rebuild_until_budget')) {
	function pat_run_rebuild_until_budget($db, $force, $afterProId, $afterYouthId, $proChunk, $youthChunk, $maxLoops) {
		$maxLoops = max(1, min(4, (int) $maxLoops));
		$agg = array(
			'pro_processed' => 0,
			'pro_updated' => 0,
			'pro_errors' => 0,
			'youth_processed' => 0,
			'youth_updated' => 0,
			'youth_errors' => 0,
			'next_pro_after' => (int) $afterProId,
			'next_youth_after' => (int) $afterYouthId,
			'has_more_pro' => false,
			'has_more_youth' => false
		);
		for ($i = 0; $i < $maxLoops; $i++) {
			$batch = pat_run_rebuild_batch(
				$db,
				$force,
				(int) $agg['next_pro_after'],
				(int) $agg['next_youth_after'],
				$proChunk,
				$youthChunk,
				7.0
			);
			$agg['pro_processed'] += (int) ($batch['pro_processed'] ?? 0);
			$agg['pro_updated'] += (int) ($batch['pro_updated'] ?? 0);
			$agg['pro_errors'] += (int) ($batch['pro_errors'] ?? 0);
			$agg['youth_processed'] += (int) ($batch['youth_processed'] ?? 0);
			$agg['youth_updated'] += (int) ($batch['youth_updated'] ?? 0);
			$agg['youth_errors'] += (int) ($batch['youth_errors'] ?? 0);
			$agg['next_pro_after'] = (int) ($batch['next_pro_after'] ?? $agg['next_pro_after']);
			$agg['next_youth_after'] = (int) ($batch['next_youth_after'] ?? $agg['next_youth_after']);
			$agg['has_more_pro'] = !empty($batch['has_more_pro']);
			$agg['has_more_youth'] = !empty($batch['has_more_youth']);
			if (empty($agg['has_more_pro']) && empty($agg['has_more_youth'])) {
				break;
			}
		}
		return $agg;
	}
}

if (isset($_POST['apply_balanced_preset']) && $_POST['apply_balanced_preset'] === '1') {
	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$new = array(
			'player_archetype_enabled' => '1',
			'player_archetype_strength_pct' => '130',
			'player_style_modifier_strength_pct' => '125',
			'player_global_variance_min' => '-10',
			'player_global_variance_max' => '10',
			'player_global_profile_spread' => '34',
			'player_global_role_bias_scale' => '130',
			'player_global_split_category_pct' => '45',
			'player_global_split_attribute_pct' => '55',
			'player_global_pos_weight_main' => '75',
			'player_global_pos_weight_second' => '18',
			'player_global_pos_weight_third' => '7',
		);
		try {
			global $conf;
			ConfigFileWriter::getInstance($conf)->saveSettings($new);
			foreach ($new as $k => $v) {
				$conf[$k] = $v;
			}
			echo createSuccessMessage(
				getMessage('alert_save_success'),
				getMessage('player_attributes_tools_preset_applied'),
				true
			);
		} catch (Throwable $e) {
			echo createErrorMessage(getMessage('subpage_error_alertbox_title'), $e->getMessage(), true);
		}
	}
}

if (isset($_POST['apply_health_autofix']) && $_POST['apply_health_autofix'] === '1') {
	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$heal = pat_auto_heal_config();
		if (!$heal['changed']) {
			echo createSuccessMessage(getMessage('alert_save_success'), getMessage('player_attributes_tools_autofix_already_healthy'), true);
		} else {
			try {
				global $conf;
				ConfigFileWriter::getInstance($conf)->saveSettings($heal['values']);
				foreach ($heal['values'] as $k => $v) {
					$conf[$k] = $v;
				}
				echo createSuccessMessage(getMessage('alert_save_success'), getMessage('player_attributes_tools_autofix_applied'), true);
			} catch (Throwable $e) {
				echo createErrorMessage(getMessage('subpage_error_alertbox_title'), $e->getMessage(), true);
			}
		}
	}
}

if (isset($_POST['apply_health_autofix_rebuild']) && $_POST['apply_health_autofix_rebuild'] === '1') {
	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$heal = pat_auto_heal_config();
		try {
			if ($heal['changed']) {
				global $conf;
				ConfigFileWriter::getInstance($conf)->saveSettings($heal['values']);
				foreach ($heal['values'] as $k => $v) {
					$conf[$k] = $v;
				}
			}
			$proChunk = isset($_POST['rebuild_chunk']) ? (int) $_POST['rebuild_chunk'] : 400;
			$youthChunk = isset($_POST['rebuild_youth_chunk']) ? (int) $_POST['rebuild_youth_chunk'] : 1000;
			$afterProId = isset($_POST['rebuild_after_pro_id']) ? (int) $_POST['rebuild_after_pro_id'] : 0;
			$afterYouthId = isset($_POST['rebuild_after_youth_id']) ? (int) $_POST['rebuild_after_youth_id'] : 0;
			$autoContinue = (isset($_POST['rebuild_auto_continue']) && $_POST['rebuild_auto_continue'] === '1');
			$maxLoops = 1;
			$batch = pat_run_rebuild_until_budget($db, true, $afterProId, $afterYouthId, $proChunk, $youthChunk, $maxLoops);
			$processed = (int) $batch['pro_processed'];
			$updated = (int) $batch['pro_updated'];
			echo createSuccessMessage(
				getMessage('alert_save_success'),
				getMessage('player_attributes_tools_autofix_rebuild_done', array((string) $processed, (string) $updated))
				. ' | Jugend: ' . (int) $batch['youth_processed'] . ' geprüft, ' . (int) $batch['youth_updated'] . ' aktualisiert.',
				true
			);
			if (!empty($batch['has_more_pro']) || !empty($batch['has_more_youth'])) {
				$totalPros = pat_total_players_count($db);
				$donePros = (int) $batch['next_pro_after'];
				$pct = ($totalPros > 0) ? (int) floor(min(100, ($donePros * 100.0) / $totalPros)) : 0;
				echo '<form method="post" class="form-inline" style="margin-top:10px">';
				echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
				echo '<input type="hidden" name="apply_health_autofix_rebuild" value="1" />';
				echo '<input type="hidden" name="rebuild_after_pro_id" value="' . (int) $batch['next_pro_after'] . '" />';
				echo '<input type="hidden" name="rebuild_after_youth_id" value="' . (int) $batch['next_youth_after'] . '" />';
				echo '<input type="hidden" name="rebuild_chunk" value="' . (int) $proChunk . '" />';
				echo '<input type="hidden" name="rebuild_youth_chunk" value="' . (int) $youthChunk . '" />';
				echo '<input type="hidden" name="rebuild_auto_continue" value="' . ($autoContinue ? '1' : '0') . '" />';
				echo '<button type="submit" class="btn btn-warning">Weiter (nächster Batch)</button> ';
				echo '<span class="help-inline">Fortschritt: ' . $donePros . '/' . $totalPros . ' Profis (' . $pct . '%) | Pro-ID ab ' . (int) $batch['next_pro_after'] . ', Jugend-ID ab ' . (int) $batch['next_youth_after'] . '</span>';
				echo '</form>';
				if ($autoContinue) {
					echo '<script>(function(){var f=document.forms[document.forms.length-1]; if(f){ setTimeout(function(){ f.submit(); }, 400); }})();</script>';
				}
			}
			} catch (Throwable $e) {
			echo createErrorMessage(getMessage('subpage_error_alertbox_title'), $e->getMessage(), true);
		}
	}
}

if (isset($_POST['run_rebuild']) && $_POST['run_rebuild'] === '1') {
	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$force = (isset($_POST['force_rebuild']) && $_POST['force_rebuild'] === '1');
		$proChunk = isset($_POST['rebuild_chunk']) ? (int) $_POST['rebuild_chunk'] : 400;
		$youthChunk = isset($_POST['rebuild_youth_chunk']) ? (int) $_POST['rebuild_youth_chunk'] : 1000;
		$afterProId = isset($_POST['rebuild_after_pro_id']) ? (int) $_POST['rebuild_after_pro_id'] : 0;
		$afterYouthId = isset($_POST['rebuild_after_youth_id']) ? (int) $_POST['rebuild_after_youth_id'] : 0;
		$autoContinue = (isset($_POST['rebuild_auto_continue']) && $_POST['rebuild_auto_continue'] === '1');
		$maxLoops = 1;
		$batch = pat_run_rebuild_until_budget($db, $force, $afterProId, $afterYouthId, $proChunk, $youthChunk, $maxLoops);
		$processed = (int) $batch['pro_processed'];
		$updated = (int) $batch['pro_updated'];
		$youthProcessed = (int) $batch['youth_processed'];
		$youthUpdated = (int) $batch['youth_updated'];

		$msg = getMessage('player_attributes_tools_result', array((string) $processed, (string) $updated));
		$msg .= ' | Jugend: ' . (int) $youthProcessed . ' geprüft, ' . (int) $youthUpdated . ' aktualisiert.';
		$msg .= ' | Fehler: Profi ' . (int) ($batch['pro_errors'] ?? 0) . ', Jugend ' . (int) ($batch['youth_errors'] ?? 0) . '.';
		echo createSuccessMessage(
			getMessage('alert_save_success'),
			$msg,
			true
		);
		if (!empty($batch['has_more_pro']) || !empty($batch['has_more_youth'])) {
			$totalPros = pat_total_players_count($db);
			$donePros = (int) $batch['next_pro_after'];
			$pct = ($totalPros > 0) ? (int) floor(min(100, ($donePros * 100.0) / $totalPros)) : 0;
			echo '<form method="post" class="form-inline" style="margin-top:10px">';
			echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
			echo '<input type="hidden" name="run_rebuild" value="1" />';
			echo '<input type="hidden" name="force_rebuild" value="' . ($force ? '1' : '0') . '" />';
			echo '<input type="hidden" name="rebuild_after_pro_id" value="' . (int) $batch['next_pro_after'] . '" />';
			echo '<input type="hidden" name="rebuild_after_youth_id" value="' . (int) $batch['next_youth_after'] . '" />';
			echo '<input type="hidden" name="rebuild_chunk" value="' . (int) $proChunk . '" />';
			echo '<input type="hidden" name="rebuild_youth_chunk" value="' . (int) $youthChunk . '" />';
			echo '<input type="hidden" name="rebuild_auto_continue" value="' . ($autoContinue ? '1' : '0') . '" />';
			echo '<button type="submit" class="btn btn-warning">Weiter (nächster Batch)</button> ';
			echo '<span class="help-inline">Fortschritt: ' . $donePros . '/' . $totalPros . ' Profis (' . $pct . '%) | Pro-ID ab ' . (int) $batch['next_pro_after'] . ', Jugend-ID ab ' . (int) $batch['next_youth_after'] . '</span>';
			echo '</form>';
			if ($autoContinue) {
				echo '<script>(function(){var f=document.forms[document.forms.length-1]; if(f){ setTimeout(function(){ f.submit(); }, 400); }})();</script>';
			}
		}
	}
}

if (isset($_POST['run_init_only']) && $_POST['run_init_only'] === '1') {
	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$proChunk = isset($_POST['rebuild_chunk']) ? (int) $_POST['rebuild_chunk'] : 250;
		$youthChunk = isset($_POST['rebuild_youth_chunk']) ? (int) $_POST['rebuild_youth_chunk'] : 500;
		$afterProId = isset($_POST['rebuild_after_pro_id']) ? (int) $_POST['rebuild_after_pro_id'] : 0;
		$afterYouthId = isset($_POST['rebuild_after_youth_id']) ? (int) $_POST['rebuild_after_youth_id'] : 0;
		$autoContinue = (isset($_POST['rebuild_auto_continue']) && $_POST['rebuild_auto_continue'] === '1');
		$maxLoops = 1;
		// force=false => only missing/uninitialized/meta-incomplete players are touched.
		$batch = pat_run_rebuild_until_budget($db, false, $afterProId, $afterYouthId, $proChunk, $youthChunk, $maxLoops);
		$processed = (int) $batch['pro_processed'];
		$updated = (int) $batch['pro_updated'];
		$youthProcessed = (int) $batch['youth_processed'];
		$youthUpdated = (int) $batch['youth_updated'];

		$msg = 'Initialisierung abgeschlossen. Verarbeitet: ' . $processed . ', aktualisiert: ' . $updated;
		$msg .= ' | Jugend: ' . $youthProcessed . ' geprüft, ' . $youthUpdated . ' aktualisiert.';
		$msg .= ' | Fehler: Profi ' . (int) ($batch['pro_errors'] ?? 0) . ', Jugend ' . (int) ($batch['youth_errors'] ?? 0) . '.';
		echo createSuccessMessage(getMessage('alert_save_success'), $msg, true);

		if (!empty($batch['has_more_pro']) || !empty($batch['has_more_youth'])) {
			$totalPros = pat_total_players_count($db);
			$donePros = (int) $batch['next_pro_after'];
			$pct = ($totalPros > 0) ? (int) floor(min(100, ($donePros * 100.0) / $totalPros)) : 0;
			echo '<form method="post" class="form-inline" style="margin-top:10px">';
			echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
			echo '<input type="hidden" name="run_init_only" value="1" />';
			echo '<input type="hidden" name="rebuild_after_pro_id" value="' . (int) $batch['next_pro_after'] . '" />';
			echo '<input type="hidden" name="rebuild_after_youth_id" value="' . (int) $batch['next_youth_after'] . '" />';
			echo '<input type="hidden" name="rebuild_chunk" value="' . (int) $proChunk . '" />';
			echo '<input type="hidden" name="rebuild_youth_chunk" value="' . (int) $youthChunk . '" />';
			echo '<input type="hidden" name="rebuild_auto_continue" value="' . ($autoContinue ? '1' : '0') . '" />';
			echo '<button type="submit" class="btn btn-warning">Weiter (Init-Batch)</button> ';
			echo '<span class="help-inline">Fortschritt: ' . $donePros . '/' . $totalPros . ' Profis (' . $pct . '%) | Pro-ID ab ' . (int) $batch['next_pro_after'] . ', Jugend-ID ab ' . (int) $batch['next_youth_after'] . '</span>';
			echo '</form>';
			if ($autoContinue) {
				echo '<script>(function(){var f=document.forms[document.forms.length-1]; if(f){ setTimeout(function(){ f.submit(); }, 400); }})();</script>';
			}
		}
	}
}

if (isset($_POST['run_youth_mv_strength_recalc']) && $_POST['run_youth_mv_strength_recalc'] === '1') {
	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$yChunk = isset($_POST['youth_recalc_chunk']) ? (int) $_POST['youth_recalc_chunk'] : 250;
		$yChunk = max(50, min(2000, $yChunk));
		$afterYouthId = isset($_POST['youth_recalc_after_id']) ? (int) $_POST['youth_recalc_after_id'] : 0;
		$afterYouthId = max(0, $afterYouthId);
		$autoContinue = (isset($_POST['youth_recalc_auto_continue']) && $_POST['youth_recalc_auto_continue'] === '1');
		$mvCap = isset($_POST['youth_mv_cap']) ? (int) $_POST['youth_mv_cap'] : 350000;
		if (!in_array($mvCap, array(250000, 350000, 500000), true)) {
			$mvCap = 350000;
		}
		try {
			$batch = YouthPlayersDataService::backfillYouthPlayerEconomyAndStrengthBatch(
				$db,
				$yChunk,
				$afterYouthId,
				$mvCap
			);
			$msg = 'Jugendkalibrierung abgeschlossen. Geprueft: '
				. (int) ($batch['scanned'] ?? 0)
				. ', aktualisiert: ' . (int) ($batch['updated'] ?? 0)
				. ', Staerke neu: ' . (int) ($batch['updated_strength'] ?? 0)
				. ', Marktwert neu: ' . (int) ($batch['updated_mv'] ?? 0)
				. ' (MW-Cap ' . number_format($mvCap, 0, ',', '.') . ').';
			echo createSuccessMessage(getMessage('alert_save_success'), $msg, true);

			if (empty($batch['no_more_ids'])) {
				echo '<form method="post" class="form-inline" style="margin-top:10px">';
				echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
				echo '<input type="hidden" name="run_youth_mv_strength_recalc" value="1" />';
				echo '<input type="hidden" name="youth_recalc_after_id" value="' . (int) ($batch['next_after_id'] ?? 0) . '" />';
				echo '<input type="hidden" name="youth_recalc_chunk" value="' . (int) $yChunk . '" />';
				echo '<input type="hidden" name="youth_mv_cap" value="' . (int) $mvCap . '" />';
				echo '<input type="hidden" name="youth_recalc_auto_continue" value="' . ($autoContinue ? '1' : '0') . '" />';
				echo '<button type="submit" class="btn btn-warning">Weiter (Jugend-Naechster Batch)</button> ';
				echo '<span class="help-inline">Naechste Jugend-ID ab ' . (int) ($batch['next_after_id'] ?? 0) . '</span>';
				echo '</form>';
				if ($autoContinue) {
					echo '<script>(function(){var f=document.forms[document.forms.length-1]; if(f){ setTimeout(function(){ f.submit(); }, 350); }})();</script>';
				}
			}
		} catch (Throwable $e) {
			echo createErrorMessage(getMessage('subpage_error_alertbox_title'), $e->getMessage(), true);
		}
	}
}
?>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="apply_balanced_preset" value="1" />
	<div class="form-actions">
		<button type="submit" class="btn btn-success"><?php echo pat_msg('player_attributes_tools_preset_button', 'Empfohlenes Start-Preset anwenden'); ?></button>
		<span class="help-inline"><?php echo pat_msg('player_attributes_tools_preset_help', 'Setzt balancierte Archetypen-/Varianz-Werte fuer grosse Datenmengen.'); ?></span>
	</div>
</form>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="apply_health_autofix" value="1" />
	<div class="form-actions">
		<button type="submit" class="btn btn-warning"><?php echo pat_msg('player_attributes_tools_autofix_button', 'Auto-Heal auf gesunden Stand'); ?></button>
		<span class="help-inline"><?php echo pat_msg('player_attributes_tools_autofix_help', 'Prueft Kern-Settings und setzt nur bei Bedarf gesunde Zielwerte.'); ?></span>
	</div>
</form>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="apply_health_autofix_rebuild" value="1" />
	<input type="hidden" name="rebuild_chunk" value="120" />
	<input type="hidden" name="rebuild_youth_chunk" value="240" />
	<input type="hidden" name="rebuild_auto_continue" value="1" />
	<div class="form-actions">
		<button type="submit" class="btn btn-danger"><?php echo pat_msg('player_attributes_tools_autofix_rebuild_button', 'Auto-Heal + Voll-Rebuild jetzt'); ?></button>
		<span class="help-inline"><?php echo pat_msg('player_attributes_tools_autofix_rebuild_help', 'Wendet bei Bedarf Auto-Heal an und baut danach Profi-Attribute neu auf.'); ?></span>
	</div>
</form>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="run_rebuild" value="1" />

	<div class="control-group">
		<label class="control-label" for="force_rebuild"><?php echo pat_msg('player_attributes_tools_force', 'Vollstaendiger Rebuild'); ?></label>
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" id="force_rebuild" name="force_rebuild" value="1" checked="checked" />
				<?php echo pat_msg('player_attributes_tools_force_help', 'Wenn aktiv, werden alle Spieler neu berechnet.'); ?>
			</label>
		</div>
	</div>
	<div class="control-group">
		<label class="control-label" for="rebuild_chunk">Batchgröße Profis</label>
		<div class="controls">
	<input type="number" id="rebuild_chunk" name="rebuild_chunk" min="50" max="2000" value="120" />
		</div>
	</div>
	<div class="control-group">
		<label class="control-label" for="rebuild_youth_chunk">Batchgröße Jugend</label>
		<div class="controls">
	<input type="number" id="rebuild_youth_chunk" name="rebuild_youth_chunk" min="50" max="5000" value="240" />
		</div>
	</div>
	<div class="control-group">
		<label class="control-label" for="rebuild_auto_continue">Auto-Weiterlauf</label>
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" id="rebuild_auto_continue" name="rebuild_auto_continue" value="1" checked="checked" />
				Nächste Batches automatisch starten bis alle Spieler durch sind.
			</label>
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary"><?php echo pat_msg('player_attributes_tools_button', 'Rebuild starten'); ?></button>
	</div>
</form>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="run_init_only" value="1" />
	<input type="hidden" name="rebuild_chunk" value="120" />
	<input type="hidden" name="rebuild_youth_chunk" value="240" />
	<input type="hidden" name="rebuild_auto_continue" value="1" />
	<div class="form-actions">
		<button type="submit" class="btn btn-info">Nur fehlende/fehlerhafte initialisieren</button>
		<span class="help-inline">Aendert bestehende gute Werte nicht; fuellt nur fehlende/uninitialisierte Datensaetze.</span>
	</div>
</form>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="run_youth_mv_strength_recalc" value="1" />
	<div class="control-group">
		<label class="control-label" for="youth_mv_cap">Jugend-MW-Obergrenze</label>
		<div class="controls">
			<select id="youth_mv_cap" name="youth_mv_cap">
				<option value="250000">0 - 250.000 (eng)</option>
				<option value="350000" selected="selected">0 - 350.000 (empfohlen)</option>
				<option value="500000">0 - 500.000 (breit)</option>
			</select>
		</div>
	</div>
	<div class="control-group">
		<label class="control-label" for="youth_recalc_chunk">Batchgroesse Jugend</label>
		<div class="controls">
			<input type="number" id="youth_recalc_chunk" name="youth_recalc_chunk" min="50" max="2000" value="250" />
		</div>
	</div>
	<div class="control-group">
		<label class="control-label" for="youth_recalc_auto_continue">Auto-Weiterlauf</label>
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" id="youth_recalc_auto_continue" name="youth_recalc_auto_continue" value="1" checked="checked" />
				Batches automatisch fortsetzen bis alle Jugendspieler kalibriert sind.
			</label>
		</div>
	</div>
	<div class="form-actions">
		<button type="submit" class="btn btn-inverse">Jugend-Marktwerte und Wertebereiche prüfen</button>
		<span class="help-inline">Prüft alte Marktwerte und korrigiert Werte außerhalb der gültigen Skala.</span>
	</div>
</form>

<?php
$showReport = (isset($_GET['show_report']) && $_GET['show_report'] === '1');

if ($showReport) {
	$proArchetypes = pat_render_count_rows($db, 'spieler', 'archetype_id', "status = '1'", 25);
	$proStyles = pat_render_count_rows($db, 'spieler', 'style_modifier_id', "status = '1'", 25);
	$proPositions = pat_render_count_rows($db, 'spieler', 'position_main', "status = '1'", 25);
	$youthArchetypes = pat_render_count_rows($db, 'youthplayer', 'archetype_id', '1=1', 25);
	$youthStyles = pat_render_count_rows($db, 'youthplayer', 'style_modifier_id', '1=1', 25);
	$youthPositions = pat_render_count_rows($db, 'youthplayer', 'position_main', '1=1', 25);
	$proSpread = pat_compute_spread_health($db, 'spieler', "status = '1'", 8000);
	$youthSpread = pat_compute_spread_health($db, 'youthplayer', '1=1', 8000);
	$proStatus = pat_health_status($proSpread);
	$youthStatus = pat_health_status($youthSpread);
}
?>

<hr />
<h2><?php echo getMessage('player_attributes_tools_report_title'); ?></h2>
<?php
if (!$showReport) {
	echo '<p class="muted">Report nach Rebuild uebersprungen (Performance-Schutz). ';
	echo '<a class="btn btn-small" href="' . escapeOutput($_SERVER['PHP_SELF']) . '?site=' . rawurlencode($site) . '&show_report=1">Report jetzt laden</a></p>';
} else {
	pat_render_distribution_table(getMessage('player_attributes_tools_report_pro_archetypes'), $proArchetypes);
	pat_render_distribution_table(getMessage('player_attributes_tools_report_pro_styles'), $proStyles);
	pat_render_distribution_table(getMessage('player_attributes_tools_report_pro_positions'), $proPositions);
	pat_render_distribution_table(getMessage('player_attributes_tools_report_youth_archetypes'), $youthArchetypes);
	pat_render_distribution_table(getMessage('player_attributes_tools_report_youth_styles'), $youthStyles);
	pat_render_distribution_table(getMessage('player_attributes_tools_report_youth_positions'), $youthPositions);
	echo '<h3>' . escapeOutput(getMessage('player_attributes_tools_report_health_title')) . '</h3>';
	echo '<p><strong>' . escapeOutput(getMessage('player_attributes_tools_report_health_pro')) . ':</strong> '
		. '<span class="label label-' . escapeOutput((string) pat_health_label_class((string) $proStatus['level'])) . '">' . escapeOutput((string) $proStatus['label']) . '</span> '
		. '<span class="muted">' . escapeOutput((string) $proStatus['reason']) . '</span></p>';
	echo '<p><strong>' . escapeOutput(getMessage('player_attributes_tools_report_health_pro')) . ':</strong> '
		. escapeOutput((string) $proSpread['total']) . ' | avg spread: ' . escapeOutput((string) $proSpread['avg_spread'])
		. ' | narrow<=8: ' . escapeOutput((string) $proSpread['narrow'])
		. ' | healthy 9-18: ' . escapeOutput((string) $proSpread['healthy'])
		. ' | wide>18: ' . escapeOutput((string) $proSpread['wide']) . '</p>';
	echo '<p><strong>' . escapeOutput(getMessage('player_attributes_tools_report_health_youth')) . ':</strong> '
		. '<span class="label label-' . escapeOutput((string) pat_health_label_class((string) $youthStatus['level'])) . '">' . escapeOutput((string) $youthStatus['label']) . '</span> '
		. '<span class="muted">' . escapeOutput((string) $youthStatus['reason']) . '</span></p>';
	echo '<p><strong>' . escapeOutput(getMessage('player_attributes_tools_report_health_youth')) . ':</strong> '
		. escapeOutput((string) $youthSpread['total']) . ' | avg spread: ' . escapeOutput((string) $youthSpread['avg_spread'])
		. ' | narrow<=8: ' . escapeOutput((string) $youthSpread['narrow'])
		. ' | healthy 9-18: ' . escapeOutput((string) $youthSpread['healthy'])
		. ' | wide>18: ' . escapeOutput((string) $youthSpread['wide']) . '</p>';
	pat_render_position_spread_table(getMessage('player_attributes_tools_report_pro_pos_spread'), (array) $proSpread['positions']);
	pat_render_position_spread_table(getMessage('player_attributes_tools_report_youth_pos_spread'), (array) $youthSpread['positions']);
}
?>

