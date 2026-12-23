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

// Read the target from the submitted delete form, independently of list-rendering variables.
$submittedIds = isset($_POST['id']) ? [$_POST['id']] : ($_POST['del_id'] ?? []);
$del_id = [];
foreach (is_array($submittedIds) ? $submittedIds : [] as $submittedId) {
    if (!is_string($submittedId) && !is_int($submittedId)) continue;
    $deleteId = filter_var($submittedId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($deleteId !== false) $del_id[$deleteId] = $deleteId;
}

if ($admin["r_demo"]) {
	throw new Exception(getMessage("error_access_denied"));
}

if (count($del_id)) {
	$dependencies = ModuleConfigHelper::findDependentEntities($dbTableWithoutPrefix);

	foreach ($del_id as $deleteId) {

		// log action
		if ($loggingEnabled) {
			$result = $db->querySelect($loggingColumns, $dbTable, "id = %d", $deleteId);
			$item = $result->fetch_array(MYSQLI_ASSOC);
			$result->free();

			logAdminAction($website, LOG_TYPE_DELETE, $admin["name"], $entity, json_encode($item));
		}

		// delete item
		$db->queryDelete($dbTable, "id = %d", $deleteId);

		foreach ($dependencies as $dependency) {
			$fromTable = $dependency["dbtable"];
			$columnId = $dependency["columnid"];

			// Robust against schema drift/migrations: some installations use team_id instead of verein_id.
			$resolvedColumn = $columnId;
			$tableEsc = $db->connection->real_escape_string($fromTable);
			$colEsc = $db->connection->real_escape_string($columnId);
			$colExists = @$db->connection->query("SHOW COLUMNS FROM `" . $tableEsc . "` LIKE '" . $colEsc . "'");
			$hasColumn = ($colExists && $colExists->num_rows > 0);
			if ($colExists) {
				$colExists->free();
			}
			if (!$hasColumn && $columnId === 'verein_id') {
				$fallback = 'team_id';
				$fallbackEsc = $db->connection->real_escape_string($fallback);
				$fallbackExists = @$db->connection->query("SHOW COLUMNS FROM `" . $tableEsc . "` LIKE '" . $fallbackEsc . "'");
				$hasFallback = ($fallbackExists && $fallbackExists->num_rows > 0);
				if ($fallbackExists) {
					$fallbackExists->free();
				}
				if ($hasFallback) {
					$resolvedColumn = $fallback;
				}
			}
			if (!$hasColumn && $resolvedColumn === $columnId) {
				// Skip invalid dependency mapping instead of breaking full delete flow.
				continue;
			}

			$whereCondition = $resolvedColumn . " = %d";

			if (strtolower($dependency["cascade"]) == "delete") {
				$db->queryDelete($fromTable, $whereCondition, $deleteId);
			} else {
				$db->queryUpdate(array($resolvedColumn => 0), $fromTable, $whereCondition, $deleteId);
			}
		}

	}
	echo createSuccessMessage(getMessage("manage_success_delete"), "");
}

?>