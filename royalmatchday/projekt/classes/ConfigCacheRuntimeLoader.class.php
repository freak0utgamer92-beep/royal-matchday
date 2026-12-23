<?php

/**
 * Loads generated PHP cache files and rebuilds them once when an interrupted
 * deployment or an older writer left an incomplete file behind.
 */
class ConfigCacheRuntimeLoader {

	public static function load($file, array $variableNames, array $seedVariables = array(), $rebuildOnFailure = TRUE) {
		try {
			return self::_includeFile($file, $variableNames, $seedVariables);
		} catch (Throwable $firstError) {
			if (!$rebuildOnFailure || !function_exists('resetConfigCache')) {
				throw $firstError;
			}

			resetConfigCache();
			clearstatcache(TRUE, $file);
			try {
				return self::_includeFile($file, $variableNames, $seedVariables);
			} catch (Throwable $secondError) {
				throw new RuntimeException(
					'Configuration cache could not be loaded after rebuilding: ' . $file,
					0,
					$secondError
				);
			}
		}
	}

	private static function _includeFile($file, array $variableNames, array $seedVariables) {
		if (!is_file($file) || !is_readable($file)) {
			throw new RuntimeException('Configuration cache is missing or unreadable: ' . $file);
		}

		foreach ($seedVariables as $name => $value) {
			if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $name)) {
				$$name = $value;
			}
		}

		include $file;

		$result = array();
		foreach ($variableNames as $name) {
			if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $name) || !isset($$name)) {
				throw new RuntimeException('Configuration cache variable is missing: $' . $name . ' in ' . $file);
			}
			$result[$name] = $$name;
		}
		return $result;
	}
}

?>
