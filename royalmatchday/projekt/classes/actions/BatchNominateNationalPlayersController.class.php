<?php

/**
 * Automatically fills a senior or U19 national squad by one coach criterion.
 */
class BatchNominateNationalPlayersController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!getConfig('nationalteams_enabled')) return null;
		$pageId = (string) $this->_websoccer->getRequestParameter('page');
		$isU19 = ($pageId === 'nominate-national-players-u19' || $pageId === 'nationalteam-u19');
		$teamId = NationalteamsDataService::getNationalTeamManagedByCurrentUser(
			$this->_websoccer,
			$this->_db,
			$isU19 ? 'u19' : 'first'
		);
		if (!$teamId) throw new Exception(getMessage('nationalteams_user_requires_team'));

		if (class_exists('NationalteamNominationRulesService')) {
			$lock = NationalteamNominationRulesService::getTournamentLockInfoForTeam($this->_db, $teamId);
			if (!empty($lock['locked'])) {
				throw new Exception(getMessage('nationalteams_nomination_locked_tournament', (string) $lock['competition_name']));
			}
		}

		$mode = isset($parameters['mode']) ? (string) $parameters['mode'] : '';
		$added = NationalteamsDataService::batchNominatePlayers($this->_websoccer, $this->_db, $teamId, $mode, $isU19);
		if ($added > 0) {
			CoreDomainEventPublisherService::publishRequired(
				$this->_websoccer,
				$this->_db,
				DomainEventTypes::NATIONALTEAM_SQUAD_CHANGED_V1,
				'nationalteam',
				(int) $teamId,
				'nationalteam-squad:' . (int) $teamId . ':batch:' . sha1($mode . ':' . getNowAsTimestamp()),
				array(
					'team_id' => (int) $teamId,
					'manager_id' => (int) $this->_websoccer->getUser()->id,
					'team_type' => $isU19 ? 'u19' : 'first',
					'change_type' => 'batch_nomination',
					'criterion' => $mode,
					'players_added' => (int) $added
				)
			);
		}
		$this->_websoccer->addFrontMessage(new FrontMessage(
			$added > 0 ? MESSAGE_TYPE_SUCCESS : MESSAGE_TYPE_INFO,
			getMessage($added > 0 ? 'nationalteams_batch_success' : 'nationalteams_batch_nothing', $added),
			''
		));
		return $isU19 ? 'nominate-national-players-u19' : 'nominate-national-players';
	}
}

?>
