<?php
/**
 * Verknüpft Mannschaftstraining (Match-Boost) mit Zufriedenheit und Selbstvertrauen (kleine, deckelte Effekte).
 */
class TeamTrainingMentalEffectsService {

	public static function isEnabled() {
		return (int) getConfig('team_training_mental_effects_enabled', 1) === 1;
	}

	/**
	 * Nach erfolgreicher Slot-Zuweisung (einzelne Einheit geändert).
	 *
	 * @param string $newType gewählter Typ (auch pause)
	 * @param string $previousType vorheriger Typ am Slot (leer wenn frei)
	 */
	public static function applyAfterSlotChange(DbConnection $db, $teamId, $newType, $previousType, $isPause) {
		if (!self::isEnabled() || (int) $teamId < 1 || $isPause) {
			return;
		}
		$newType = strtolower(trim((string) $newType));
		$previousType = strtolower(trim((string) $previousType));
		if ($newType === '' || $newType === 'pause') {
			return;
		}
		if ($newType === $previousType) {
			return;
		}

		$satDelta = 0;
		$confSamples = 0;
		$confLabel = '';
		switch ($newType) {
			case 'tactics':
				$satDelta = (int) getConfig('team_training_mental_sat_tactics', 1);
				$confSamples = (int) getConfig('team_training_mental_conf_sample_tactics', 3);
				$confLabel = 'training_unit_tactics';
				break;
			case 'regeneration':
				$satDelta = (int) getConfig('team_training_mental_sat_regeneration', 1);
				$confSamples = (int) getConfig('team_training_mental_conf_sample_regen', 2);
				$confLabel = 'training_unit_regeneration';
				break;
			case 'standards':
				$satDelta = (int) getConfig('team_training_mental_sat_standards', 1);
				$confSamples = (int) getConfig('team_training_mental_conf_sample_standards', 2);
				$confLabel = 'training_unit_standards';
				break;
			default:
				if (strpos($newType, 'prep_') !== 0) {
					return;
				}
				$satDelta = (int) getConfig('team_training_mental_sat_prep', 1);
				$confSamples = (int) getConfig('team_training_mental_conf_sample_prep', 2);
				$confLabel = 'training_unit_match_prep';
				break;
		}

		if ($satDelta !== 0) {
			self::bumpSquadSatisfaction($db, (int) $teamId, $satDelta);
		}
		if ($confSamples > 0 && class_exists('PlayerConfidenceService') && PlayerConfidenceService::isEnabled()) {
			self::bumpRandomPlayersConfidence($db, (int) $teamId, $confSamples, $confLabel);
		}
	}

	private static function bumpSquadSatisfaction(DbConnection $db, $teamId, $delta) {
		$d = max(-3, min(3, (int) $delta));
		if ($d === 0) {
			return;
		}
		$sql = 'UPDATE spieler SET w_zufriedenheit = LEAST(99, GREATEST(1, w_zufriedenheit + (' . $d . '))) WHERE verein_id = ' . (int) $teamId . " AND status = '1'";
		@$db->connection->query($sql);
	}

	private static function bumpRandomPlayersConfidence(DbConnection $db, $teamId, $count, $labelKey) {
		$res = $db->querySelect('id', 'spieler', "verein_id = %d AND status = '1'", (int) $teamId, 120);
		$ids = array();
		while ($row = $res->fetch_array()) {
			$ids[] = (int) ($row['id'] ?? 0);
		}
		$res->free();
		if (!count($ids)) {
			return;
		}
		shuffle($ids);
		$n = min(max(1, (int) $count), count($ids));
		$str = max(1, min(3, (int) getConfig('team_training_mental_conf_strength', 1)));
		$games = max(1, min(5, (int) getConfig('team_training_mental_conf_games', 2)));
		for ($i = 0; $i < $n; $i++) {
			if ($ids[$i] < 1) {
				continue;
			}
			PlayerConfidenceService::addEffect($db, $ids[$i], $labelKey, $str, $games, FALSE);
		}
	}
}
