<?php

final class RecognizeFanclubController implements IActionController {
    public function __construct(I18n $i18n, private WebSoccer $env, private DbConnection $db) {}

    public function executeAction($parameters) {
        ClubCultureService::requirePost();
        $club=(int)$this->env->getUser()->getClubId($this->env,$this->db);
        if (!$club) throw new RuntimeException(getMessage('error_action_required_team'));
        $id=(int)$parameters['fanclub_id'];
        ClubCultureService::recognize($this->db,$club,$id);
        $this->env->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Der Fanclub ist jetzt offiziell anerkannt.',''));
        $_REQUEST['tab']=$_GET['tab']='fanclubs';
        $_REQUEST['fanclub']=$_GET['fanclub']=$id;
        return 'club-relations';
    }
}
