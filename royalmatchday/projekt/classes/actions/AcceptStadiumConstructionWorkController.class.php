<?php

class AcceptStadiumConstructionWorkController implements IActionController {
    public function __construct(private I18n $i18n, private WebSoccer $websoccer, private DbConnection $db) {}

    public function executeAction($parameters) {
        SaveStadiumCenterController::requirePost();
        $club = (int)$this->websoccer->getUser()->getClubId($this->websoccer,$this->db);
        if (!$club) throw new RuntimeException(getMessage('feature_requires_team'));
        $result = AcceptStadiumConstructionWorkJob::checkStadiumConstructions($this->websoccer,$this->db,$club);
        if (!$result) throw new RuntimeException(getMessage('stadium_acceptconstruction_err_nonedue'));
        $key = $result === 'notcompleted' ? 'notcompleted' : 'completed';
        $this->websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
            getMessage('stadium_acceptconstruction_'.$key.'_title'),getMessage('stadium_acceptconstruction_'.$key.'_details')));
        return 'stadium';
    }
}
