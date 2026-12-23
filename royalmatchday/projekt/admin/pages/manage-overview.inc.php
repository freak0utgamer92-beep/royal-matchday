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

define("PARAM_SORTCOLUMN", "sortcolumn");
define("PARAM_SORTDIRECTION", "sortdir");
define("PARAM_PAGE", "page");
define("PARAM_RESETSORT", "resetsort");


// sort column
$sortColumn = FALSE;
$sortAscending = TRUE;

if ($entity === 'matchtext') {
	$sortColumn = 'entity_matchtext_aktion';
}

// reset previous sorting
if (isset($_REQUEST[PARAM_RESETSORT]) && $_REQUEST[PARAM_RESETSORT] == 1) {
	unset($_SESSION[$entity . PARAM_SORTCOLUMN]);
	unset($_SESSION[$entity . PARAM_SORTDIRECTION]);
} else {

	// get sort column and direction from request or session
	if (isset($_REQUEST[PARAM_SORTCOLUMN])) {
		$sortColumn = $_REQUEST[PARAM_SORTCOLUMN];
		$_SESSION[$entity . PARAM_SORTCOLUMN] = $sortColumn;
	} elseif (isset($_SESSION[$entity . PARAM_SORTCOLUMN])) {
		$sortColumn = $_SESSION[$entity . PARAM_SORTCOLUMN];
	}

	if (isset($_REQUEST[PARAM_SORTDIRECTION])) {
		$sortAscending = $_REQUEST[PARAM_SORTDIRECTION];
		$_SESSION[$entity . PARAM_SORTDIRECTION] = $sortAscending;
	} elseif (isset($_SESSION[$entity . PARAM_SORTDIRECTION])) {
		$sortAscending = $_SESSION[$entity . PARAM_SORTDIRECTION];
	}
}

// get column configurations
$entitycolumns = $overviewConfig[0]->xpath("column");

$addEnabled = ($overviewConfig[0]->attributes()->add == "false") ? FALSE : TRUE;
$deleteEnabled = empty($admin["r_demo"]) && $overviewConfig[0]->attributes()->delete == "true";
$editEnabled = ($overviewConfig[0]->attributes()->edit == "true") ? TRUE : FALSE;
$mobileRecords=in_array($entity,array('club','player','users','trainer','league','cup','match',
 'sponsor','transfers','transfer_offer','player_auction','referee'),true);
$summaryFields=$entity==='club'?array('entity_club_liga_id','entity_club_user_id'):array();


// build meta data
$fields = ($mainTableAlias !== "" ? $mainTableAlias : $dbTable . ".") . "id AS id";
$outputColumns = array();
$filterFields = array();
$activeFilterCount=0;
$sortFields=array();
$recordMedia=AdminCenterWorkspace::recordMedia($entity);
if ($recordMedia && preg_match('/^[a-z_]+$/i',$dbTable)) {
 $imageField=$recordMedia[0];
 if (AdminCenterWorkspace::query($db,"SHOW COLUMNS FROM `$dbTable` WHERE Field='$imageField'")) $fields .= ', '.$mainTableAlias.$imageField.' AS ac_record_image';
}
if ($entity==='club') $fields .= ', ClubTab.is_reserve AS ac_club_reserve';
foreach ($entitycolumns as $column) {
	$attrs = $column->attributes();
	$fieldId = (string) $attrs["id"];
    if ($entity === 'youthplayer' && in_array($fieldId, ['entity_youthplayer_age', 'entity_youthplayer_strength'], true)) continue;

	$attrs["field"] = str_replace("{tablePrefix}", $conf[""], $attrs["field"]);

	$fields .= ", " . $attrs["field"]." AS ". $fieldId;

	$columnInfo = array();
	if (!$attrs["hidden"]) {
		$columnInfo["type"] = $attrs["type"];
		if (isset($attrs["converter"])) {
			$columnInfo["converter"] = (string)$attrs["converter"];
		}
		$columnInfo["sort"] = ($attrs["sort"] == "true") ? TRUE : FALSE;
  if ($columnInfo["sort"]) $sortFields[$fieldId]=true;
		$outputColumns[$fieldId] = $columnInfo;
	}

	if ($attrs["filter"]) {
		$filterFieldInfo["type"] = (string)$attrs["type"];
		$filterFieldInfo["field"] = (string)$attrs["field"];
		$filterFieldInfo["selection"] = (string)$attrs["selection"];

		// reset session values
		if (isset($_REQUEST["filterreset"]) && $_REQUEST["filterreset"] == "1") {
			unset($_SESSION[$entity . $fieldId]);
		}

		// set value: from request
		if (isset($_REQUEST[$fieldId])) {
			$filterFieldInfo["value"] = trim($_REQUEST[$fieldId]);
			$_SESSION[$entity . $fieldId] = $filterFieldInfo["value"];

		// set value: from session
		} elseif (isset($_SESSION[$entity . $fieldId])) {
			$filterFieldInfo["value"] = $_SESSION[$entity . $fieldId];
		} else {
			$filterFieldInfo["value"] = NULL;
		}

		$filterFields[$fieldId] = $filterFieldInfo;

		if ((string)$filterFieldInfo["value"] !== "") {
			$activeFilterCount++;
		}
	}

}

require_once __DIR__.'/../includes/admin-entity-smart-filters.php';
$smartFilters=AdminEntitySmartFilters::build($db,$entity,$_GET,$_SESSION);
$activeFilterCount+=count($smartFilters['values']??[]);
foreach ($smartFilters['columns']??[] as $name=>[$heading,$expression]) {
    $smartColumnId='smart_col_'.$name;
    $fields.=', '.$expression.' AS '.$smartColumnId;
    $outputColumns[$smartColumnId]=['type'=>'text','sort'=>$expression!=='NULL','heading'=>$heading];
    if ($expression!=='NULL') $sortFields[$smartColumnId]=true;
}
if ($entity==='youthplayer') $fields.=', ClubTab.id AS smart_youth_club';
$clubFilters=array();
if ($entity==='club') {
 $clubOptions=array(
  'club_team'=>array('Mannschaft',array('senior'=>'Profis','reserve'=>'Reserve','national'=>'Nationalmannschaft')),
  'club_manager'=>array('Managerstatus',array('assigned'=>'Mit Manager','vacant'=>'Ohne Manager')),
  'club_active'=>array('Aktivierungsstatus',array('active'=>'Aktiv','inactive'=>'Gesperrt')),
 );
 foreach ($clubOptions as $name=>[$label,$choices]) {
  if (($_GET['filterreset']??'')==='1') unset($_SESSION[$name]);
  if (isset($_GET[$name])) $_SESSION[$name]=is_string($_GET[$name])?$_GET[$name]:'';
  $value=$_SESSION[$name]??'';
  $clubFilters[$name]=array($label,$choices,isset($choices[$value])?$value:'');
  if ($clubFilters[$name][2]!=='') $activeFilterCount++;
 }
}

// delete
if ($deleteEnabled && $action == "delete") {
	include(__DIR__ . "/manage-delete.inc.php");
}

// custom action
if (strlen($action) && !in_array($action, array("save", "delete"))
		&& file_exists(__DIR__ . "/../actions/" . $action . ".inc.php")) {
	include(__DIR__ . "/../actions/" . $action . ".inc.php");
}

// build query
if (!isset($tablePrefix)) {
	$tablePrefix = '';
}
$fromTable = $mainTable;

$joins = $overviewConfig[0]->xpath("join");
foreach ($joins as $join) {
	$fromTable .= " " . $join->attributes()->type . " JOIN " . $tablePrefix . $join->attributes()->jointable . " ON " . $join->attributes()->joincondition;
}

// WHERE condition
$wherePart = "1=1";
$parameters = array();

if ($entity === 'matchtext') {
	$wherePart .= " AND `active`=1";
}

foreach($filterFields as $filterFieldId => $filterFieldInfo) {
	if (strlen(trim((string)$filterFieldInfo["value"]))) {
		$searchValue = strtoupper(trim((string)$filterFieldInfo["value"]));
		$wherePart .= " AND UCASE(". $filterFieldInfo["field"] . ") LIKE '%%%s%%'";
		$parameters[] = $searchValue;
	}
}

if ($entity==='club') {
 $clubConditions=array(
  'club_team'=>array('senior'=>"COALESCE(ClubTab.nationalteam,0)=0 AND COALESCE(ClubTab.is_reserve,0)=0",'reserve'=>'ClubTab.is_reserve=1','national'=>'ClubTab.nationalteam=1'),
  'club_manager'=>array('assigned'=>'UserTab.id IS NOT NULL','vacant'=>'UserTab.id IS NULL'),
  'club_active'=>array('active'=>'ClubTab.status=1','inactive'=>'COALESCE(ClubTab.status,0)<>1'),
 );
 foreach ($clubFilters as $name=>[$label,$choices,$value]) {
  if ($value!=='') $wherePart.=' AND ('.$clubConditions[$name][$value].')';
 }
}

foreach ($smartFilters['where']??[] as $condition) $wherePart.=' AND ('.$condition.')';
$parameters=[...$parameters,...($smartFilters['args']??[])];

// count records
$columns = "COUNT(*) AS hits";
$result = $smartFilters ? AdminEntitySmartFilters::select($db,$columns,$fromTable,$wherePart,$parameters)
    : $db->querySelect($columns,$fromTable,$wherePart,$parameters);
$rows = $result->fetch_array();
$result->free();

?>
<div class="ac-list-heading">
 <div><h1><?=acEsc($acPage['title']??getMessage('entity_'.$entity))?></h1><p><?=number_format((int)$rows['hits'],0,',','.')?> <?=$activeFilterCount?'gefilterte Datensätze':'Datensätze'?></p></div>
 <?php if($addEnabled): ?>
 <a class="btn btn-primary" href="?site=<?=acEsc($site)?>&amp;entity=<?=acEsc($entity)?>&amp;show=add"><i class="fa-solid fa-plus" aria-hidden="true"></i> Neu</a>
 <?php endif; ?>
</div>
<?php
if ($filterFields || $smartFilters) include __DIR__.'/manage-searchform.inc.php';

if (!$rows['hits']) {
	echo createInfoMessage(getMessage("manage_no_records_found"), "", true);
} else {

	// enable pagination
	$seite = max(1,(int)($_REQUEST[PARAM_PAGE]??1));
    if ($smartFilters && !isset($_REQUEST[PARAM_PAGE]) && $action==='save') {
        $seite=max(1,(int)($_SESSION['rmd_smart_page_'.$entity]??1));
    }
	$eps = 20;
	if ($rows['hits'] % $eps) $seiten = floor($rows['hits'] / $eps) + 1;
	else $seiten = $rows['hits'] / $eps;
	$seite=min($seite,(int)$seiten);
    if ($smartFilters) $_SESSION['rmd_smart_page_'.$entity]=$seite;
	$start = ($seite - 1) * $eps;

	$firstNo = $start + 1;
	$lastNo = min($start + $eps, $rows['hits']);
	if ($seiten>1) echo "<p>". sprintf(getMessage("manage_number_of_records"), $rows['hits'], $firstNo, $lastNo) ."</p>";

	// ordering
	if (isset($sortFields[(string)$sortColumn])) {
		$wherePart .= " ORDER BY ". $db->connection->real_escape_string($sortColumn);
		$wherePart .= ($sortAscending) ? " ASC" : " DESC";
	}

	// query
	$limit = $start .",". $eps;
	$result = $smartFilters ? AdminEntitySmartFilters::select($db,$fields,$fromTable,$wherePart,$parameters,$limit)
        : $db->querySelect($fields,$fromTable,$wherePart,$parameters,$limit);

	//output
	echo "<form name=\"frmMain\" action=\"". $_SERVER['PHP_SELF'] ."\" method=\"post\">";
	echo "<input type=\"hidden\" name=\"site\" value=\"". $site ."\">";
	echo "<input type=\"hidden\" name=\"entity\" value=\"". $entity ."\">";
	echo '<input type="hidden" name="action" value="delete"><input type="hidden" name="admincenter_csrf" value="'.acEsc($acCsrf).'">';
	echo '<div class="ac-table-scroll"><table role="table" class="table table-bordered table-striped table-hover'.($mobileRecords?' ac-record-table':'').'">';

	// headers
	echo "<thead><tr>";

	// checkbox
	if ($deleteEnabled) {
		echo "<th style=\"width: 20px;\">&nbsp;</th>";
	}

	// columns
	foreach($outputColumns as $fieldId => $columnInfo) {
		echo "<th scope=\"col\"";
		if ($fieldId == "entity_". $entity ."_status") {
			echo " style=\"width: 20px;\">&nbsp;";
		} else {
			$header = isset($columnInfo['heading'])?acEsc($columnInfo['heading']):getMessage($fieldId);
			if ($columnInfo["sort"]) {
				$sortDir = ($sortAscending) ? 0 : 1;
				$parameters = array("site" => $site, "entity"=>$entity,
						PARAM_SORTCOLUMN => $fieldId,
						PARAM_SORTDIRECTION => $sortDir,
						PARAM_RESETSORT => 0);
				$icon = "";
				if ($sortColumn == $fieldId) {
					$iconSuffix = ($sortAscending) ? "up" : "down";
					$icon = " <i class=\"fa-solid fa-circle-arrow-". $iconSuffix ."\"></i>";
				}

				$tooltipKey = ($sortAscending) ? "manage_sort_column_desc" : "manage_sort_column_asc";
				$tooltip = sprintf(getMessage($tooltipKey), getMessage($fieldId));

				$header = "<a data-ac-sort href=\"". UrlUtil::buildCurrentUrlWithParameters($parameters) . "\" title=\"". $tooltip ."\">". $header . $icon . "</a>";

				if ($sortColumn == $fieldId) {
					$header .= " <a href=\"". UrlUtil::buildCurrentUrlWithParameters(array(
							"site" => $site,
							"entity"=>$entity,
							PARAM_RESETSORT => 1)) . "\" title=\"". getMessage("manage_sort_column_reset") ."\"><i class=\"fa-solid fa-trash text-danger\"></i></a>";
				}
			}

			echo ">". $header;
		}


		echo "</th>";
	}

	// action columns
	if ($editEnabled) {
		echo "<th style=\"width: 20px;\">&nbsp;</th>";
	}
	if ($deleteEnabled) {
		echo "<th style=\"width: 20px;\">&nbsp;</th>";
	}

	echo "</tr></thead>";

	// rows
	echo "<tbody>";

	$dateFormat = getConfig("date_format");
	$datetimeFormat = getConfig("datetime_format");

	$editTooltip = getMessage("manage_edit");
	$deleteTooltip = getMessage("manage_delete");

    while ($row = $result->fetch_array()) {
        if ($entity==='youthplayer' && isset($row['smart_youth_club'])) {
            $league=$smartFilters['club_competitions'][(int)$row['smart_youth_club']]??0;
            $row['smart_col_league']=$smartFilters['league_names'][(int)$league]??'Keine interne Jugendliga';
            $birth = GamePlayerDevelopmentService::birthday((string)($row['smart_col_geburtstag'] ?? ''));
            $today = new DateTimeImmutable('@'.getNowAsTimestamp());
            $row['smart_col_geburtstag']=$birth ? $birth->format('d.m.Y') : 'Nicht verfügbar';
            $row['smart_col_age']=$birth && $birth <= $today ? $birth->diff($today)->y : 'Nicht verfügbar';
            foreach (['strength','potenzial'] as $rating) {
                $key='smart_col_'.$rating;
                $row[$key]=is_numeric($row[$key]??null)?number_format((float)$row[$key],1,',','.'):'Nicht verfügbar';
            }
            $row['smart_col_marktwert']=(int)($row['smart_col_marktwert']??0)>0
                ? number_format((int)$row['smart_col_marktwert'],0,',','.').' €' : 'Nicht verfügbar';
        }
		echo '<tr id="item'.(int)$row['id'].'">';
        $editUrl='?'.http_build_query(array('site'=>$site,'entity'=>$entity,'show'=>'edit','id'=>(int)$row['id'],'page'=>$seite));

		// checkbox
		if ($deleteEnabled) {
			echo '<td class="ac-record-selection"><label><input type="checkbox" name="del_id[]" value="'.(int)$row['id'].'" aria-label="Datensatz '.(int)$row['id'].' auswählen"></label></td>';
		}

		// columns
		$first = TRUE;
		foreach($outputColumns as $fieldId => $columnInfo) {
			$cellClass=$first?'ac-record-title-cell':(in_array($fieldId,$summaryFields,true)?'ac-record-summary-cell':'ac-record-detail-cell');
            if ($fieldId==='entity_club_user_id') $cellClass.=' ac-record-manager-cell';
            echo '<td class="'.$cellClass.'" data-label="'.acEsc(getMessage($fieldId)).'">';

			$columnValue = $row["". $fieldId];
			$type = $columnInfo["type"];


			if (isset($columnInfo["converter"])) {
				$converter = ConverterFactory::getConverter($website, $i18n, $columnInfo["converter"]);

				echo $converter->toHtml($row);
			} elseif ($fieldId == "entity_". $entity ."_status") {
				if ($columnValue == 1) echo "<i class=\"fa-solid fa-circle-check text-success\" title=\"". getMessage("manage_status_active") . "\"></i>";
				else echo "<i class=\"fa-solid fa-circle-xmark text-danger\" title=\"". getMessage("manage_status_blocked") . "\"></i>";
			} elseif ($type == "date") {
				$ts = (is_numeric($columnValue)) ? (int) $columnValue : 0;
				if ($ts > 0) {
					echo date($dateFormat, $ts);
				} else {
					echo "-";
				}
			} elseif ($type == "timestamp") {
				$ts = (is_numeric($columnValue)) ? (int) $columnValue : 0;
				if ($ts > 0) {
					echo date($datetimeFormat, $ts);
				} else {
					echo "-";
				}

			} elseif ($type == "email") {
				echo "<a href=\"mailto:". escapeOutput($columnValue ) ."\" title=\"". escapeOutput($columnValue) . "\"><i class=\"fa-solid fa-envelope\"></i></a>";
			} elseif ($type == "select" && hasMessage("option_" . $columnValue)) {
				echo getMessage("option_" . $columnValue);
			} elseif ($type == "boolean") {
				$iconName = ($columnValue) ? "fa-solid fa-thumbs-up text-primary" : "fa-solid fa-thumbs-down text-primary";
				$iconTooltip = ($columnValue) ? getMessage("option_yes") : getMessage("option_no");
				echo "<i class=\"". $iconName ."\" title=\"". $iconTooltip . "\"></i>";
			} elseif ($type == "number") {
				echo number_format((float)$columnValue, 0, ",", preg_match('/(?:^|_)(?:year|jahr|season|saison)$/', $fieldId) ? "" : ".") . ($fieldId==="entity_club_finanz_budget" ? "&nbsp;€" : "");
			} elseif ($type == "percent") {
				echo $columnValue . "%";
			} else {

				if (hasMessage("option_" . $columnValue)) {
					$columnValue = getMessage("option_" . $columnValue);
				}

				if ($first && $editEnabled) {
					echo "<a href=\"". $editUrl . "\">";
				}
    if ($recordMedia && $fieldId===$recordMedia[1]) {
     $image=AdminCenterWorkspace::recordMediaUrl($recordMedia,$row['ac_record_image']??'');
     echo '<span class="ac-club-name">';
     if ($image!=='') echo '<img alt="" loading="lazy" src="'.acEsc($image).'">';
     else echo '<span class="ac-club-fallback">'.acIcon($recordMedia[2]).'</span>';
     echo '<span>'.escapeOutput($columnValue);
     if (!empty($row['entity_club_nationalteam'])) echo '<small>Nationalmannschaft</small>';
     elseif (!empty($row['ac_club_reserve'])) echo '<small>Reserve</small>';
     echo '</span></span>';
    } else {
     echo escapeOutput($columnValue);
    }
				if ($first && $editEnabled) {
					echo "</a>";
				}
			}

            if ($first && $mobileRecords) {
                echo '<details class="ac-record-menu" data-ac-mobile-only><summary aria-label="Aktionen für Datensatz '.(int)$row['id'].'">⋮</summary>';
                echo '<div><strong>Datensatzdetails</strong>';
                if ($editEnabled) echo '<a class="btn" href="'.acEsc($editUrl).'">Bearbeiten</a>';
                if ($deleteEnabled) echo '<button type="submit" class="btn ac-record-delete ac-delete-entity" name="id" value="'.(int)$row['id'].'">Löschen</button>';
                echo '</div></details>';
            }

			echo "</td>";
			$first = FALSE;
		}

		// action columns
		if ($editEnabled) {
			$url = "?site=" . $site ."&entity=" . $entity . "&show=edit&id=" . $row["id"];
			echo "<td class=\"ac-record-desktop-action\"><a href=\"". $url ."\" title=\"". $editTooltip . "\"><i class=\"fa-solid fa-pen\"></i></a></td>";
		}
		if ($deleteEnabled) {
            echo '<td class="ac-record-desktop-action"><button type="submit" class="btn btn-sm ac-delete-entity" name="id" value="'.(int)$row['id'].'" title="'.acEsc($deleteTooltip).'" aria-label="'.acEsc($deleteTooltip).'"><i class="fa-solid fa-trash" aria-hidden="true"></i></button></td>';
		}

		echo "</tr>";
	}

	echo "</tbody>";
	$result->free();

	echo "</table></div>";

	?>

        <?php if($deleteEnabled && empty($admin['r_demo'])): ?>
		<div class="form-check">
			<input type="checkbox" id="selAll" name="selAll" value="1" onClick="selectAll()">	
			<label class="form-check-label" for="selAll"><?= getMessage("manage_select_all_label") ?></label>
		</div>
		<p><?= getMessage("manage_selected_items_label") ?> <input type="button" class="btn btn-danger deleteBtn" accesskey="l" title="Alt + l" value="<?= getMessage("button_delete") ?>"></p>

        <?php endif; ?>
	</form>

	<?php
    if ($rows['hits'] > $eps) {
        echo '<nav aria-label="Seitennavigation"><ul class="pagination flex-wrap">';
        $pageLink = static function (int $number, string $label, string $ariaLabel = '') use ($site, $entity, $seite): void {
            $url = UrlUtil::buildCurrentUrlWithParameters(['site'=>$site,'entity'=>$entity,PARAM_PAGE=>$number]);
            $active = $number === (int)$seite;
            echo '<li class="page-item'.($active?' active':'').'"><a class="page-link" href="'.escapeOutput($url).'"'
                .($active?' aria-current="page"':'').($ariaLabel!==''?' aria-label="'.escapeOutput($ariaLabel).'"':'')
                .'>'.escapeOutput($label).'</a></li>';
        };
        $gap = '<li class="page-item disabled"><span class="page-link" aria-hidden="true">…</span></li>';
        if ($seite > 1) $pageLink($seite - 1,'«','Vorherige Seite');
        $startIndex = max(1,$seite - 10);
        $endIndex = min($seiten,$seite + 10);
        if ($startIndex > 1) { $pageLink(1,'1'); if ($startIndex > 2) echo $gap; }
        for ($i=$startIndex; $i<=$endIndex; $i++) $pageLink($i,(string)$i);
        if ($endIndex < $seiten) { if ($endIndex + 1 < $seiten) echo $gap; $pageLink($seiten,(string)$seiten); }
        if ($seite < $seiten) $pageLink($seite + 1,'»','Nächste Seite');
        echo '</ul></nav>';
    }
}
