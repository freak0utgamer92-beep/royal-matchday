<?php
/**
 * Creates a partner/derby relation proposal.
 */
class ClubRelationProposeController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		ClubCultureService::requirePost();
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage('error_action_required_team'));
		}
		$targetClubId = (int) ($parameters['target_club_id'] ?? 0);
		$type = ClubRelationsService::normalizeType($parameters['relation_type'] ?? '');
		$cooperation=(string)($parameters['cooperation_kind']??'sport');
		FanCenterService::atomic($this->_db, fn()=>ClubRelationsService::proposeRelation($this->_websoccer, $this->_db, $clubId, $targetClubId, $type, $cooperation));

		// Push notification to receiving club manager (if managed).
		$targetRes = $this->_db->querySelect('COALESCE(NULLIF(user_id,0),user_id_actual) user_id, name', 'verein', 'id = %d', $targetClubId, 1);
		$targetClub = $targetRes->fetch_array();
		$targetRes->free();
		$targetUserId = (int) ($targetClub['user_id'] ?? 0);
		if ($targetUserId > 0 && $targetUserId !== (int) $user->id) {
			$senderTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
			$senderClubName = isset($senderTeam['team_name']) && strlen((string) $senderTeam['team_name'])
				? (string) $senderTeam['team_name']
				: ('#' . $clubId);
			$typeLabel = ($type === ClubRelationsService::TYPE_DERBY)
				? getMessage('clubrelations_type_derby')
				: getMessage('clubrelations_type_partner');
			NotificationsDataService::createNotification(
				$this->_websoccer,
				$this->_db,
				$targetUserId,
				'clubrelations_notification_request_received',
				array(
					'senderclub' => $senderClubName,
					'relationtype' => $typeLabel,
				),
				'clubrelations',
				'club-relations',
				null,
				$targetClubId
			);
			MessagesDataService::createManagerInboxMessage($this->_db,$targetUserId,$targetClubId,'Vereinsbeziehungen','Neue Vereinsanfrage',
				$senderClubName.' hat eine Anfrage für '.($type===ClubRelationsService::TYPE_DERBY
					?'eine Rivalität':ClubCultureService::COOPERATION[$cooperation]).' gestellt.',
				['category'=>'board','priority'=>'important','actions'=>[['label'=>'Anfragen öffnen','page'=>'club-relations','query'=>'tab=requests']]]);
		}

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('clubrelations_propose_success'), ''));
		$_REQUEST['tab'] = ($type === ClubRelationsService::TYPE_DERBY) ? 'derbies' : 'partners';
		$_GET['tab'] = $_REQUEST['tab'];
		return 'club-relations';
	}
}

?>
