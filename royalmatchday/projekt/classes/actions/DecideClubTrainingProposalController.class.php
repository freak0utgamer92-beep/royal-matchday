<?php

final class DecideClubTrainingProposalController implements IActionController {
    public function __construct(I18n $i18n,private WebSoccer $env,private DbConnection $db) {}

    public function executeAction($parameters) {
        $token=$_POST['approval_token']??null;
        $decision=$_POST['decision']??null;
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !is_string($token) || !hash_equals(FanCenterService::token(),$token)
            || !in_array($decision,['approve','decline'],true)) throw new BusinessRuleException('Bitte lade die Trainingsvorschläge neu.');
        $user=$this->env->getUser();
        $club=(int)$user->getClubId($this->env,$this->db);
        ClubTrainingApprovals::decide($this->env,$this->db,$club,(int)$user->id,(int)($_POST['proposal_id']??0),$decision==='approve');
        $this->env->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,$decision==='approve'?'Trainingsplanung genehmigt.':'Vorschlag abgelehnt.',''));
        return null;
    }
}