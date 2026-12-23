<?php
$playstyleAuctionForm = !empty($playerPlaystylesAuctionInclude);
$allowYouthAdminPlaystyles = isset($entity) && $entity === 'youthplayer';
if ((!isset($entity) || ($entity !== 'player' && !$allowYouthAdminPlaystyles)) && !$playstyleAuctionForm) {
	return;
}
if (!class_exists('PlayerPlaystyleCatalog')) {
	return;
}
if (!class_exists('PlayerPlayingStyleService') || !PlayerPlayingStyleService::isEnabled()) {
	return;
}

$pg = 'Mittelfeld';
$pm = '';
if (isset($row) && is_array($row)) {
	$pg = isset($row['position']) ? $row['position'] : 'Mittelfeld';
	$pm = isset($row['position_main']) ? trim((string) $row['position_main']) : '';
}
if (!$playstyleAuctionForm && isset($show) && $show === 'add') {
	if (isset($_REQUEST['position']) && strlen(trim((string) $_REQUEST['position']))) {
		$pg = (string) $_REQUEST['position'];
	}
	if (isset($_REQUEST['position_main'])) {
		$pm = trim((string) $_REQUEST['position_main']);
	}
}
if (array_key_exists('position', $_POST)) {
	$pg = (string) $_POST['position'];
}
if (array_key_exists('position_main', $_POST)) {
	$pm = trim((string) $_POST['position_main']);
}

$psVals = array('', '', '');
for ($i = 1; $i <= 3; $i++) {
	$k = 'ps_' . $i;
	if (array_key_exists($k, $_POST)) {
		$psVals[$i - 1] = trim((string) $_POST[$k]);
	} elseif (isset($row) && is_array($row) && isset($row[$k])) {
		$psVals[$i - 1] = trim((string) $row[$k]);
	}
}

$jsonMap = array();
foreach (array('T', 'IV', 'LV', 'RV', 'DM', 'ZM', 'OM', 'LM', 'RM', 'LS', 'RS', 'MS') as $m) {
	$jsonMap[$m] = array();
	foreach (PlayerPlaystyleCatalog::getDataForPosition($m) as $sid => $data) {
		$jsonMap[$m][] = array('id' => $sid, 'label' => $data[0]);
	}
}
$jsonFlags = JSON_UNESCAPED_UNICODE;
if (defined('JSON_HEX_TAG')) {
	$jsonFlags |= JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS;
}
if (defined('JSON_HEX_QUOT')) {
	$jsonFlags |= JSON_HEX_QUOT;
}
$jsonMapJs = json_encode($jsonMap, $jsonFlags);

$effMain = $pm;
if (!strlen(trim($effMain)) && class_exists('PlayerAttributeDefinitionService')) {
	$effMain = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($pg);
}
$opts = PlayerPlaystyleCatalog::getDataForPosition($effMain);

$defObj = array(
	'Torwart' => 'T',
	'Abwehr' => 'IV',
	'Mittelfeld' => 'ZM',
	'Sturm' => 'MS',
);
if (class_exists('PlayerAttributeDefinitionService')) {
	$dec = json_decode(PlayerAttributeDefinitionService::getDefaultMainPositionJsonForAdmin(), true);
	if (is_array($dec) && count($dec)) {
		$defObj = $dec;
	}
}
$defJs = json_encode($defObj, $jsonFlags);

$emptyLabel = json_encode(getMessage('player_playstyles_empty'), $jsonFlags);
?>
<fieldset class="mb-3" id="admin-player-playstyles-block" data-admin-field="playstyles">
	<legend><?php echo getMessage('player_playstyles_fieldset'); ?></legend>
	<p class="text-muted small"><?php echo getMessage('player_playstyles_hint'); ?></p>
	<?php for ($si = 1; $si <= 3; $si++) { ?>
	<div class="mb-2">
		<label class="form-label" for="ps_<?php echo $si; ?>"><?php echo getMessage('player_playstyles_slot', array($si)); ?></label>
		<select class="form-select js-playstyle-slot" name="ps_<?php echo $si; ?>" id="ps_<?php echo $si; ?>">
			<option value=""><?php echo escapeOutput(getMessage('player_playstyles_empty')); ?></option>
			<?php foreach ($opts as $oid => $odata) {
				$sel = ($psVals[$si - 1] === $oid) ? ' selected' : '';
				?>
			<option value="<?php echo escapeOutput($oid); ?>"<?php echo $sel; ?>><?php echo escapeOutput($odata[0]); ?></option>
			<?php } ?>
		</select>
	</div>
	<?php } ?>
	<button type="button" class="btn btn-secondary btn-sm" id="btn-playstyles-random"><?php echo getMessage('player_playstyles_random'); ?></button>
</fieldset>
<script>
(function(){
	var MAP = <?php echo $jsonMapJs; ?>;
	var DEF = <?php echo $defJs; ?>;
	var EMPTY_LAB = <?php echo $emptyLabel; ?>;
	function playstylesForm() {
		var blk = document.getElementById('admin-player-playstyles-block');
		return (blk && blk.closest) ? blk.closest('form') : null;
	}
	var GROUP_ALLOWED = {
		'Torwart': ['T'],
		'Abwehr': ['LV', 'IV', 'RV'],
		'Mittelfeld': ['LM', 'RM', 'DM', 'OM', 'ZM'],
		'Sturm': ['LS', 'RS', 'MS']
	};
	function effMain() {
		var form = playstylesForm();
		var pmEl = form ? form.querySelector('select[name="position_main"]') : null;
		var pgEl = form ? form.querySelector('select[name="position"]') : null;
		if (!pmEl) {
			pmEl = document.querySelector('select[name="position_main"]');
		}
		if (!pgEl) {
			pgEl = document.querySelector('select[name="position"]');
		}
		var m = (pmEl && pmEl.value) ? String(pmEl.value).replace(/^\s+|\s+$/g, '') : '';
		var g = (pgEl && pgEl.value) ? String(pgEl.value).replace(/^\s+|\s+$/g, '') : '';
		if (m && g && GROUP_ALLOWED[g] && GROUP_ALLOWED[g].indexOf(m) < 0) {
			m = '';
		}
		if (!m && g && DEF && typeof DEF === 'object' && DEF[g]) {
			m = DEF[g];
		}
		if (!m) {
			m = 'ZM';
		}
		if (MAP[m]) {
			return m;
		}
		return 'ZM';
	}
	function optionByValue(sel, val) {
		for (var i = 0; i < sel.options.length; i++) {
			if (sel.options[i].value === val) {
				return true;
			}
		}
		return false;
	}
	function refillSlots() {
		var m = effMain();
		var list = MAP[m] || MAP['ZM'] || [];
		var slots = document.querySelectorAll('.js-playstyle-slot');
		for (var s = 0; s < slots.length; s++) {
			var sel = slots[s];
			var cur = sel.value;
			sel.innerHTML = '';
			var o0 = document.createElement('option');
			o0.value = '';
			o0.textContent = EMPTY_LAB;
			sel.appendChild(o0);
			for (var j = 0; j < list.length; j++) {
				var it = list[j];
				var o = document.createElement('option');
				o.value = it.id;
				o.textContent = it.label;
				sel.appendChild(o);
			}
			if (cur && optionByValue(sel, cur)) {
				sel.value = cur;
			} else {
				sel.value = '';
			}
		}
	}
	function randomFill() {
		refillSlots();
		var m = effMain();
		var list = MAP[m] || MAP['ZM'] || [];
		if (!list.length) {
			return;
		}
		var pool = list.slice();
		for (var i = pool.length - 1; i > 0; i--) {
			var j = Math.floor(Math.random() * (i + 1));
			var t = pool[i];
			pool[i] = pool[j];
			pool[j] = t;
		}
		var maxN = Math.min(3, pool.length);
		var n = 1 + Math.floor(Math.random() * maxN);
		var picks = pool.slice(0, n);
		var slots = document.querySelectorAll('.js-playstyle-slot');
		for (var s = 0; s < slots.length; s++) {
			slots[s].value = picks[s] ? picks[s].id : '';
		}
	}
	document.addEventListener('DOMContentLoaded', function() {
		var form = playstylesForm();
		if (form) {
			form.addEventListener('change', function(ev) {
				var t = ev.target;
				if (!t || !t.name) {
					return;
				}
				if (t.name === 'position' || t.name === 'position_main') {
					refillSlots();
				}
			});
		}
		window._owsAdminRefillPlaystyles = refillSlots;
		refillSlots();
		setTimeout(refillSlots, 50);
		var btn = document.getElementById('btn-playstyles-random');
		if (btn) {
			btn.addEventListener('click', randomFill);
		}
	});
})();
</script>
