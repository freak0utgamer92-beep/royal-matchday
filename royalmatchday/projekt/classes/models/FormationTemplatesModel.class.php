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
 * Provides saved formation templates.
 */
class FormationTemplatesModel implements IModel {
	const AUTOSAVE_SNAPSHOT_TEMPLATE = '__autosave_last_form';
	const AUTOSAVE_SNAPSHOT_TEMPLATE_LEGACY = '__autosave_last_formation';
	const AUTOSAVE_SNAPSHOT_TEMPLATE_PREFIX = '__autosave_last_form%';
	const AUTOSAVE_SNAPSHOT_TEMPLATE_YOUTH_PREFIX = '__autosave_last_form_y%';
	const YOUTH_TEMPLATE_PREFIX = 'y:';
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::renderView()
	 */
	public function renderView() {
		return TRUE;
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {
		$ntReq = trim((string) $this->_websoccer->getRequestParameter('nationalteam'));
		$pageId = (string) $this->_websoccer->getRequestParameter('page');
		$isU19NationalPage = ($pageId === 'nationalformation-u19');
		$isNational = (strlen($ntReq) > 0 || $isU19NationalPage);
		$nationalType = ($ntReq === 'u19' || $ntReq === '2' || $isU19NationalPage) ? 'u19' : 'first';
		$teamId = 0;
		if ($isNational && class_exists('NationalteamsDataService')) {
			$teamId = (int) NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, $nationalType);
		} else {
			$teamId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		}
		if ($teamId < 1) {
			return array('templates' => array(), 'autosaveTemplate' => array());
		}
		$isYouthPage = ((string) $this->_websoccer->getRequestParameter('page') === 'youth-formation');
		$templates = array();
		// A normal save always writes the latest lineup as an internal snapshot.
		// Expose that snapshot in the chooser as well: otherwise a manager who saved
		// a lineup without entering a separate template name sees an empty dialog.
		$autosaveTemplate = array();
		if (class_exists('FormationDataService')) {
			$snapshot = $isYouthPage
				? FormationDataService::getYouthAutosaveSnapshotFormationForTeamId($this->_websoccer, $this->_db, $teamId)
				: FormationDataService::getAutosaveSnapshotFormationForTeamId($this->_websoccer, $this->_db, $teamId);
			if (count($snapshot) && FormationDataService::hasAnyStarter($snapshot) && !empty($snapshot['id'])) {
				$autosaveTemplate = array('id' => (int) $snapshot['id']);
			}
		}
		if ($isYouthPage) {
			$globalTpl = class_exists('FormationDataService')
				? FormationDataService::sqlGlobalTemplateMatchCondition()
				: '(match_id IS NULL OR match_id = 0)';
			$result = $this->_db->querySelect(
				'id, datum AS date, templatename, formation_preset, setup, tactic_def, tactic_mid, tactic_att, press_def, press_mid, press_att, offensive, corner_attack, corner_defend',
				'aufstellung',
				"verein_id = %d AND " . $globalTpl . " AND templatename IS NOT NULL AND templatename LIKE '%s' AND templatename NOT LIKE '%s'"
					. " AND templatename NOT LIKE 'L1:%%' AND templatename NOT LIKE 'L2:%%' AND templatename NOT LIKE 'L3:%%' ORDER BY datum DESC",
				array($teamId, self::YOUTH_TEMPLATE_PREFIX . '%', self::AUTOSAVE_SNAPSHOT_TEMPLATE_YOUTH_PREFIX)
			);
		} else {
			$globalTpl = class_exists('FormationDataService')
				? FormationDataService::sqlGlobalTemplateMatchCondition()
				: '(match_id IS NULL OR match_id = 0)';
			$result = $this->_db->querySelect(
				'id, datum AS date, templatename, formation_preset, setup, tactic_def, tactic_mid, tactic_att, press_def, press_mid, press_att, offensive, corner_attack, corner_defend',
				'aufstellung',
				"verein_id = %d AND " . $globalTpl . " AND templatename IS NOT NULL AND templatename != '%s' AND templatename != '%s' AND templatename NOT LIKE '%s' AND templatename NOT LIKE '%s' AND templatename NOT LIKE '%s'"
					. " AND templatename NOT LIKE 'L1:%%' AND templatename NOT LIKE 'L2:%%' AND templatename NOT LIKE 'L3:%%' ORDER BY datum DESC",
				array($teamId, self::AUTOSAVE_SNAPSHOT_TEMPLATE, self::AUTOSAVE_SNAPSHOT_TEMPLATE_LEGACY, self::AUTOSAVE_SNAPSHOT_TEMPLATE_PREFIX, self::AUTOSAVE_SNAPSHOT_TEMPLATE_YOUTH_PREFIX, self::YOUTH_TEMPLATE_PREFIX . '%')
			);
		}
		while ($template = $result->fetch_array()) {
			if ($isYouthPage && strpos((string) $template['templatename'], self::YOUTH_TEMPLATE_PREFIX) === 0) {
				$template['templatename'] = substr((string) $template['templatename'], strlen(self::YOUTH_TEMPLATE_PREFIX));
			}
			$template['setup_label'] = $this->formatSetupLabel(
				(string) ($template['setup'] ?? ''),
				(string) ($template['formation_preset'] ?? '')
			);
			$template['tactics_label'] = $this->formatTacticsLabel($template);
			$template['pressing_label'] = $this->formatPressingLabel($template);
			$template['has_standards'] = (
				trim((string) ($template['corner_attack'] ?? '')) !== ''
				|| trim((string) ($template['corner_defend'] ?? '')) !== ''
			);
			$templates[] = $template;
		}
		$result->free();

		return array('templates' => $templates, 'autosaveTemplate' => $autosaveTemplate);
	}

	private function formatSetupLabel($setup, $preset) {
		$setup = trim((string) $setup);
		if ($setup === '' && class_exists('TacticalSystemService')) {
			$setup = TacticalSystemService::setupForPreset((string) $preset);
		}
		$parts = array_values(array_filter(explode('-', $setup), function ($value) {
			return (int) $value > 0;
		}));
		return count($parts) ? implode('-', $parts) : '–';
	}

	private function formatTacticsLabel(array $template) {
		$labels = array(
			'deep_line' => 'Tief stehen',
			'high_line' => 'Hohe Linie',
			'offside_trap' => 'Abseitsfalle',
			'man_marking' => 'Manndeckung',
			'short_passing' => 'Kurzpass',
			'direct_passing' => 'Direktes Spiel',
			'possession' => 'Ballbesitz',
			'counter' => 'Konter',
			'wings' => 'Flügelspiel',
			'through_middle' => 'Durch die Mitte',
			'long_balls' => 'Lange Bälle',
			'mixed' => 'Variabel',
		);
		$parts = array();
		foreach (array('tactic_def', 'tactic_mid', 'tactic_att') as $key) {
			$value = trim((string) ($template[$key] ?? ''));
			if ($value !== '') {
				$parts[] = $labels[$value] ?? ucfirst(str_replace('_', ' ', $value));
			}
		}
		return count($parts) ? implode(' · ', array_unique($parts)) : 'Vollständiger Matchplan';
	}

	private function formatPressingLabel(array $template) {
		$values = array(
			(int) ($template['press_def'] ?? 1),
			(int) ($template['press_mid'] ?? 1),
			(int) ($template['press_att'] ?? 1),
		);
		$average = array_sum($values) / 3;
		if ($average >= 1.67) {
			return 'Hoch';
		}
		if ($average <= 0.33) {
			return 'Tief';
		}
		return 'Ausgewogen';
	}

}

?>
