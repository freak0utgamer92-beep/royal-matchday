<?php

final class DecideClubShopProposalController implements IActionController {
    public function __construct(I18n $i18n,private WebSoccer $env,private DbConnection $db) {}

    public function executeAction($parameters) {
        MerchandisingService::validate($this->db);
        $user=$this->env->getUser();
        $club=(int)$user->getClubId($this->env,$this->db);
        $decision=$_POST['decision']??null;
        if (!$club || !in_array($decision,['approve','decline'],true)) throw new BusinessRuleException('Ungültige Entscheidung.');
        ClubShopApprovals::decide($this->env,$this->db,$club,(int)$user->id,(int)($_POST['proposal_id']??0),$decision==='approve');
        $this->env->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,$decision==='approve'?'Produktion beauftragt.':'Vorschlag abgelehnt.',''));
        return null;
    }
}
