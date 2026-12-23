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
 * Provides match preview information.
 */
class MatchPreviewModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_match;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;

		$matchId = (int) $this->_websoccer->getRequestParameter('id');
        if ($matchId<1 || !LeagueVisibilityService::canUserSeeFixture($this->_db,$matchId,$this->_websoccer)) {
            $this->_match=[];
            return;
        }
		$this->_match = MatchesDataService::getMatchById($this->_websoccer, $this->_db, $matchId, TRUE, TRUE);
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::renderView()
	 */
	public function renderView() {
		if (!isset($this->_match['match_id']) || !(int) $this->_match['match_id']) {
			return FALSE;
		}
		return ($this->_match['match_simulated'] != '1' && !$this->_match['match_minutes'] && empty($this->_match['match_started']));
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {
		$match = $this->_match;

		$matchday = MatchdayPreviewService::build($this->_websoccer,$this->_db,$match);
		$histHome = MatchPreviewDataService::getMatchesForTeam($this->_websoccer,$this->_db,$match,
			$match['match_home_id'],MatchPreviewDataService::FORM_MATCHES,TRUE);
		$histGuest = MatchPreviewDataService::getMatchesForTeam($this->_websoccer,$this->_db,$match,
			$match['match_guest_id'],MatchPreviewDataService::FORM_MATCHES,TRUE);

		$tableMeta = MatchPreviewDataService::getLeagueTableMeta($this->_websoccer, $this->_db, $match);
		$ranks = array('homeRank' => $tableMeta['homeRank'], 'guestRank' => $tableMeta['guestRank']);
		$h2hMatches = MatchPreviewDataService::getHeadToHeadMatches($this->_websoccer, $this->_db, $match,
			$match['match_home_id'], $match['match_guest_id']);
		$h2hSummary = MatchPreviewDataService::summarizeH2h($h2hMatches, $match['match_home_id'],
			$match['match_home_name'], $match['match_guest_name']);
		$previewCompetition = class_exists('CompetitionContextService') ? CompetitionContextService::contextFromMatchRecord($match) : array(
			'competition_type' => 'league',
			'phase' => 'none',
		);

		$storyParagraphs = MatchPreviewDataService::buildStoryParagraphs($this->_i18n, $this->_db, $match,
			$ranks, $histHome, $histGuest, $h2hSummary, $tableMeta['teamCount']);
		if (!is_array($storyParagraphs)) {
			$storyParagraphs = array();
		}
		$introParagraph = MatchPreviewDataService::buildOpeningIntroParagraph($this->_i18n, $this->_db, $match, $previewCompetition);
		if (strlen((string) $introParagraph)) {
			array_unshift($storyParagraphs, $introParagraph);
		}
		$ligaId = MatchPreviewDataService::resolveLeagueIdForMatch($this->_db, $match);
		if (!$ligaId && isset($match['match_league_id'])) {
			$ligaId = (int) $match['match_league_id'];
		}
		$md = (int) ($match['match_matchday'] ?? 0);
		$hasLeagueMatchday = ($match['match_spieltyp_raw'] ?? '') === 'Ligaspiel' && $md > 0;
		$kickoffForWeather = $hasLeagueMatchday ? 0 : (int) ($match['match_date'] ?? 0);
		$weatherForecast = ($ligaId > 0) ? MatchWeatherService::getPreviewForecast($this->_db, $ligaId, $md, $kickoffForWeather) : NULL;
		$weatherTemperature = $weatherForecast
			? (int) round(($weatherForecast['temp_min'] + $weatherForecast['temp_max']) / 2)
			: null;

		$previewReferee = NULL;
		$previewRefereeStats = NULL;
		if (!empty($match['match_referee_id']) && !empty($match['match_referee_name'])) {
			$refRow = null;
			if (class_exists('RefereeDataService')) {
				$refRow = RefereeDataService::getRowById($this->_db, (int) $match['match_referee_id']);
			}
			$previewReferee = array(
				'id' => (int) $match['match_referee_id'],
				'name' => $match['match_referee_name'],
				'nation' => isset($match['match_referee_nation']) ? $match['match_referee_nation'] : '',
				'level' => isset($match['match_referee_level']) ? $match['match_referee_level'] : '',
				'picture' => MatchdayPreviewService::asset($this->_websoccer,'referee',$refRow['picture'] ?? ''),
				'attr_strenge' => isset($refRow['attr_strenge']) ? (int)$refRow['attr_strenge'] : null,
				'attr_kulanz' => (int) ($refRow['attr_kulanz'] ?? 50),
				'attr_fairness' => (int) ($refRow['attr_fairness'] ?? 50),
				'tend_few_fouls' => !empty($refRow['tend_few_fouls']),
				'tend_advantage' => !empty($refRow['tend_advantage']),
				'tend_quick_yellow' => !empty($refRow['tend_quick_yellow']),
			);
			if (class_exists('RefereePreviewStatsService')) {
				$refStatsContext = array('mode' => 'all');
				$rawType = isset($match['match_spieltyp_raw']) ? (string) $match['match_spieltyp_raw'] : '';
				if ($rawType === 'Ligaspiel') {
					$refStatsContext['mode'] = 'league';
					$refStatsContext['league_id'] = isset($match['match_liga_id']) ? (int) $match['match_liga_id'] : 0;
				} elseif ($rawType === 'Freundschaft') {
					$refStatsContext['mode'] = 'friendly';
				} elseif ($rawType === 'Pokalspiel') {
					$cupName = trim((string) ($match['match_cup_name'] ?? ''));
					$clName = trim((string) getConfig('intcomp_cl_name', 'Champions League'));
					$elName = trim((string) getConfig('intcomp_el_name', 'Europa League'));
					$scName = trim((string) getConfig('intcomp_supercup_name', 'Super Cup'));
					$cupNorm = function_exists('mb_strtolower') ? mb_strtolower($cupName, 'UTF-8') : strtolower($cupName);
					$clNorm = function_exists('mb_strtolower') ? mb_strtolower($clName, 'UTF-8') : strtolower($clName);
					$elNorm = function_exists('mb_strtolower') ? mb_strtolower($elName, 'UTF-8') : strtolower($elName);
					$scNorm = function_exists('mb_strtolower') ? mb_strtolower($scName, 'UTF-8') : strtolower($scName);
					if ($cupNorm !== '' && $cupNorm === $clNorm) $refStatsContext = array('mode' => 'cl');
					elseif ($cupNorm !== '' && $cupNorm === $elNorm) $refStatsContext = array('mode' => 'el');
					elseif ($cupNorm !== '' && $cupNorm === $scNorm) $refStatsContext = array('mode' => 'supercup');
					elseif (strpos($cupNorm, 'weltmeister') !== false || strpos($cupNorm, 'world cup') !== false || strpos($cupNorm, ' wm') !== false) $refStatsContext = array('mode' => 'wm');
					elseif (strpos($cupNorm, 'europameister') !== false || strpos($cupNorm, 'euro') !== false) $refStatsContext = array('mode' => 'em');
					else $refStatsContext = array('mode' => 'cup', 'cup_name' => $cupName);
				}
				$st = RefereePreviewStatsService::getCareerStats(
					$this->_db,
					$previewReferee['id'],
					null,
					null,
					$refStatsContext
				);
				if ($st && $st['matches'] > 0) {
					$matches = max(1, (int) ($st['matches'] ?? 0));
					$st['home_win_pct'] = (int) round(((int) ($st['home_wins'] ?? 0) / $matches) * 100);
					$st['away_win_pct'] = (int) round(((int) ($st['away_wins'] ?? 0) / $matches) * 100);
					$st['draw_pct'] = (int) round(((int) ($st['draws'] ?? 0) / $matches) * 100);
					$st['strictness_level'] = max(0, min(100, (int) ($previewReferee['attr_strenge'] ?? 50)));
					$cardRate = ((int) ($st['yellows'] ?? 0) + ((int) ($st['reds'] ?? 0) * 2)) / $matches;
					$st['cards_level'] = max(0, min(100, (int) round($cardRate * 12)));
					$previewRefereeStats = $st;
				}
			}
		}

		return [
			'match'=>$match,'matchday'=>$matchday,'previewStoryParagraphs'=>$storyParagraphs,
			'previewTableHomeRank'=>$ranks['homeRank'],'previewTableGuestRank'=>$ranks['guestRank'],
			'previewWeather'=>$weatherForecast,'previewWeatherTemperature'=>$weatherTemperature,
			'previewReferee'=>$previewReferee,'previewRefereeStats'=>$previewRefereeStats,
		];
	}

}
