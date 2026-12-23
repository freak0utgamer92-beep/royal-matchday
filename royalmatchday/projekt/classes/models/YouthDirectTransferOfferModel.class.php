<?php

class YouthDirectTransferOfferModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		$id = (int) $this->_websoccer->getRequestParameter('id');
		return self::canSendOfferToYouthPlayer($this->_websoccer, $this->_db, $this->_i18n, $id);
	}

	/**
	 * Darf der eingeloggte User diesem Jugendspieler ein Kaufangebot senden?
	 */
	public static function canSendOfferToYouthPlayer(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $youthPlayerId, ?array $youthRow = null) {
		if (!getConfig('youth_enabled') || !getConfig('transferoffers_enabled')) {
			return false;
		}
		$youthPlayerId = (int) $youthPlayerId;
		if ($youthPlayerId < 1) {
			return false;
		}
		if ($youthRow === null) {
			try {
				$youthRow = YouthPlayersDataService::getYouthPlayerById($websoccer, $db, $i18n, $youthPlayerId);
			} catch (Exception $e) {
				return false;
			}
		}
		$minAge = YouthTransfersDataService::getYouthContractOfferMinAge($websoccer);
		if ((int) ($youthRow['age'] ?? 0) < $minAge) {
			return false;
		}
		$clubId = $websoccer->getUser()->getClubId($websoccer, $db);
		if ($clubId === null || (int) $clubId < 1 || (int) ($youthRow['team_id'] ?? 0) === (int) $clubId) {
			return false;
		}
		if (!YouthTransfersDataService::sellerClubCanReceiveTransferOffer($db, (int) ($youthRow['team_id'] ?? 0), $websoccer)) {
			return false;
		}
		if (isset($youthRow['lending_owner_id']) && (int) $youthRow['lending_owner_id'] > 0) {
			return false;
		}
		return true;
	}

	public function getTemplateParameters() {
		$id = (int) $this->_websoccer->getRequestParameter('id');
		$player = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n, $id);
		$mapped = YouthPlayersDataService::mapYouthToDirectOfferPlayerArray($player);
		$player['player_contract_salary'] = $mapped['player_contract_salary'];
		$player['player_contract_goalbonus'] = $mapped['player_contract_goalbonus'];
		$player['player_contract_appearance_bonus'] = $mapped['player_contract_appearance_bonus'];
		$player['player_contract_assist_bonus'] = $mapped['player_contract_assist_bonus'];
		$player['player_contract_title_bonus'] = $mapped['player_contract_title_bonus'];
		$player['player_contract_clean_sheet_bonus'] = $mapped['player_contract_clean_sheet_bonus'];
		$player['player_contract_release_clause'] = $mapped['player_contract_release_clause'];
		$player['player_contract_matches'] = $mapped['player_contract_matches'];
		$player['player_position'] = $mapped['player_position'];
		$player['player_marketvalue'] = $mapped['player_marketvalue'];
		$player['player_id'] = $mapped['player_id'];
		$player['team_name'] = '';
		if (!empty($player['team_id'])) {
			$ts = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $player['team_id']);
			if (is_array($ts) && isset($ts['team_name'])) {
				$player['team_name'] = YouthPlayersDataService::appendYouthTeamLabel($ts['team_name']);
			}
		}
		$demands = DirectTransferOfferModel::computeContractDemandsForPlayer($mapped);
		$players = array();
		if ($this->_websoccer->getRequestParameter('loadformdata')) {
			$players = PlayersDataService::getPlayersOfTeamByPosition($this->_websoccer, $this->_db,
				$this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db));
		}
		$sellerIsAi = class_exists('AiTransferClubGuard')
			&& AiTransferClubGuard::isComputerManagedClub($this->_db, (int) ($player['team_id'] ?? 0), $this->_websoccer);
		return array(
			'player' => $player,
			'contract_demands' => $demands,
			'players' => $players,
			'direct_transfer_offer_mode' => DirectTransferOfferModel::resolveDirectTransferOfferMode($this->_websoccer),
			'seller_is_ai_club' => $sellerIsAi,
		);
	}
}
