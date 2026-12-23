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
 * Helps finding module configurations.
 * 
 * @author Ingo Hofmann
 */
class ModuleConfigHelper {

	/**
	 * Fallback helper when config cache is stale/unwritable:
	 * searches all module.xml for an action definition and returns a minimal action config json.
	 *
	 * @param string $actionId
	 * @return string|null JSON string (same shape as cached $action[actionId]) or null if not found
	 */
	public static function findActionConfigJsonByActionId($actionId) {
		$actionId = trim((string) $actionId);
		if (!strlen($actionId)) {
			return null;
		}
		$modules = @scandir(FOLDER_MODULES);
		if (!$modules || !is_array($modules)) {
			return null;
		}
		foreach ($modules as $module) {
			if (!is_dir(FOLDER_MODULES . '/' . $module)) {
				continue;
			}
			$path = FOLDER_MODULES . '/' . $module . '/' . MODULE_CONFIG_FILENAME;
			if (!file_exists($path)) {
				continue;
			}
			$xml = @simplexml_load_file($path);
			if (!$xml) {
				continue;
			}
			$nodes = $xml->xpath('//action[@id = "' . $actionId . '"]');
			if (!$nodes || !isset($nodes[0])) {
				continue;
			}
			$node = $nodes[0];
			$cfg = array(
				'module' => (string) $module,
				'controller' => (string) $node->attributes()->controller,
				'role' => (string) $node->attributes()->role,
				'log' => ((string) $node->attributes()->log) === 'true' ? 1 : 0,
			);
			return json_encode($cfg);
		}
		return null;
	}
	
	/**
	 * Scans all module.xml files and checks if entities are defined as dependent on the specified table.
	 * That enables cascading removal of records.
	 * 
	 * @param string $dbtable database table without prefix.
	 * @return array of entities which are dependent on the specified table.
	 */
	public static function findDependentEntities($dbtable) {
		$modules = scandir(FOLDER_MODULES);
		$entities = array();
		
		foreach ($modules as $module) {
			if (is_dir(FOLDER_MODULES .'/'. $module)) {
				$files = scandir(FOLDER_MODULES .'/'. $module);
	
				foreach ($files as $file) {
					$pathToFile = FOLDER_MODULES .'/'. $module .'/' . $file;
					if ($file == MODULE_CONFIG_FILENAME) {
						self::_findDependentEntity($entities, $pathToFile, $dbtable);
					}
				}
			}
				
		}
		
		return $entities;
	}
	
	/**
	 * Finds a module.xml file by its module name and provides the content as SimpleXMLElement instance.
	 * 
	 * @param string $moduleName modle name
	 * @throws Exception if module file could not be found
	 * @return SimpleXMLElement instance of module.xml content.
	 */
	public static function findModuleConfigAsXmlObject($moduleName) {
		$pathToFile = FOLDER_MODULES .'/'. $moduleName .'/'. MODULE_CONFIG_FILENAME;
		if (!file_exists($pathToFile)) {
			throw new Exception('Config file for module \''. $moduleName . '\' not found.');
		}
		return simplexml_load_file($pathToFile);
	}
	
	/**
	 * 
	 * @param string $tableName DB table name which containspotentially a query alias.
	 * @return string table name without query alias.
	 */
	public static function removeAliasFromDbTableName($tableName) {
		$spaceTablePos = strrpos($tableName, ' ');
		return ($spaceTablePos) ? substr($tableName, 0, strpos($tableName, ' ')) : $tableName;
	}
	
	private static function _findDependentEntity(&$entities, $pathToFile, $dbtable) {
		$xml = simplexml_load_file($pathToFile);
		$foundFields = $xml->xpath('//field[@jointable = \''. $dbtable . '\']');
		if ($foundFields) {
			foreach ($foundFields as $field) {
				$entity = $field->xpath('../..');
				$entities[] = array('dbtable' => self::removeAliasFromDbTableName((string) $entity[0]->attributes()->dbtable), 
									'columnid' => (string) $field->attributes()->id, 
									'cascade' => (string) $field->attributes()->cascade);
			}
			
		}
	}

}
?>