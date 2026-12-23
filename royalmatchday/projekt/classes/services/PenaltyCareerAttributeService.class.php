<?php

/**
 * Karriere-Elfmeter-Zähler (z. B. Transfermarkt: verwandelt/verschossen bzw. gehalten/nicht gehalten)
 * werden zu effektiven Simulationswerten für ga_elfmeter und ga_elfmeter_halten gemischt (Beta-Shrinkage + Blend mit DB-Wert).
 */
class PenaltyCareerAttributeService {

	/** @var float Beta-Prior „künstliche Treffer“ (zieht kleine Stichproben zur Mitte) */
	private static $PRIOR_SUCCESSES = 2.0;
	/** @var float Beta-Prior „künstliche Fehlschüsse“ */
	private static $PRIOR_FAILURES = 2.0;
	/** @var float je größer, desto langsamer gewinnt die Karriere gegen den gespeicherten ga-Wert */
	private static $BLEND_PRIOR_STRENGTH = 14.0;

	/**
	 * Spalten auf `spieler` anlegen (idempotent).
	 *
	 * @param DbConnection $db
	 */
	public static function ensureSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('IndividualTrainingService')) {
			IndividualTrainingService::ensureSchema($db);
		}
		self::addColumnIfMissing($db, 'spieler', 'penalty_career_scored', 'smallint(5) UNSIGNED NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, 'spieler', 'penalty_career_missed', 'smallint(5) UNSIGNED NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, 'spieler', 'penalty_gk_saved', 'smallint(5) UNSIGNED NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, 'spieler', 'penalty_gk_conceded', 'smallint(5) UNSIGNED NOT NULL DEFAULT 0');
	}

	/**
	 * @param int $successes
	 * @param int $failures
	 * @param int $storedGa 1–100
	 * @return int 1–99
	 */
	public static function blendedRatingFromCounts($successes, $failures, $storedGa) {
		$s = max(0, (int) $successes);
		$f = max(0, (int) $failures);
		$n = $s + $f;
		if (!class_exists('PlayerGlobalAttributeService')) {
			return max(1, min(99, (int) $storedGa));
		}
		$stored = PlayerGlobalAttributeService::normalizeValue($storedGa, 50);
		if ($n < 1) {
			return max(1, min(99, $stored));
		}
		$dataRating = self::ratingFromPosteriorMean($s, $f);
		$w = $n / ($n + (float) self::$BLEND_PRIOR_STRENGTH);
		$out = (int) round($w * $dataRating + (1.0 - $w) * $stored);
		return max(1, min(99, $out));
	}

	/**
	 * Nachladen aus DB-Zeile: überschreibt nur die in-memory globalAttributes für die Simulation.
	 *
	 * @param array<string,int> $globalAttrs
	 * @param array $playerinfo Zeile mit ga_* und ggf. penalty_* / standard_penalty
	 */
	public static function applyCareerStatsToGlobalAttributes(array &$globalAttrs, array $playerinfo) {
		if (!class_exists('PlayerGlobalAttributeService')) {
			return;
		}
		$colElf = PlayerGlobalAttributeService::getDbColumnForKey('elfmeter');
		$colGk = PlayerGlobalAttributeService::getDbColumnForKey('elfmeter_halten');

		$storedElf = isset($globalAttrs[$colElf]) ? (int) $globalAttrs[$colElf] : 50;
		$storedGk = isset($globalAttrs[$colGk]) ? (int) $globalAttrs[$colGk] : 50;

		$sc = isset($playerinfo['penalty_career_scored']) ? (int) $playerinfo['penalty_career_scored'] : 0;
		$ms = isset($playerinfo['penalty_career_missed']) ? (int) $playerinfo['penalty_career_missed'] : 0;
		$gks = isset($playerinfo['penalty_gk_saved']) ? (int) $playerinfo['penalty_gk_saved'] : 0;
		$gkc = isset($playerinfo['penalty_gk_conceded']) ? (int) $playerinfo['penalty_gk_conceded'] : 0;

		if ($sc + $ms > 0) {
			$globalAttrs[$colElf] = self::blendedRatingFromCounts($sc, $ms, $storedElf);
		}
		if ($gks + $gkc > 0) {
			$globalAttrs[$colGk] = self::blendedRatingFromCounts($gks, $gkc, $storedGk);
		}
	}

	/**
	 * @param int $successes
	 * @param int $failures
	 * @return int 1–99
	 */
	private static function ratingFromPosteriorMean($successes, $failures) {
		$s = max(0, (int) $successes);
		$f = max(0, (int) $failures);
		$n = $s + $f;
		if ($n < 1) {
			return 50;
		}
		$mean = ($s + self::$PRIOR_SUCCESSES) / ($n + self::$PRIOR_SUCCESSES + self::$PRIOR_FAILURES);
		$r = 1 + (int) round(98 * $mean);
		return max(1, min(99, $r));
	}

	private static function addColumnIfMissing(DbConnection $db, $table, $column, $definition) {
		$table = (string) $table;
		$column = (string) $column;
		if (!strlen($table) || !strlen($column)) {
			return;
		}
		if (self::hasColumn($db, $table, $column)) {
			return;
		}
		$sql = 'ALTER TABLE `' . $db->connection->real_escape_string($table) . '` ADD COLUMN `' .
			$db->connection->real_escape_string($column) . '` ' . $definition;
		@$db->connection->query($sql);
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		$table = (string) $table;
		$column = (string) $column;
		if (!strlen($table) || !strlen($column)) {
			return false;
		}
		try {
			$sql = 'SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS ' .
				'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'' . $db->connection->real_escape_string($table) . '\' ' .
				'AND COLUMN_NAME = \'' . $db->connection->real_escape_string($column) . '\'';
			$res = @$db->connection->query($sql);
			if (!$res) {
				return false;
			}
			$row = $res->fetch_array();
			$res->free();
			return ((int) ($row['cnt'] ?? 0)) > 0;
		} catch (\Throwable $e) {
			return false;
		}
	}
}
