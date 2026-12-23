<?php

final class ManageFanclubLogoController implements IActionController {
    public function __construct(I18n $i18n,private WebSoccer $env,private DbConnection $db) {}

    public function executeAction($parameters) {
        ClubCultureService::requirePost();
        $user=$this->env->getUser();
        $club=(int)$user->getClubId($this->env,$this->db);
        $operation=$parameters['logo_operation']??'';
        if (!in_array($operation,['upload','remove'],true)) throw new BusinessRuleException('Ungültige Logo-Aktion.');
        $id=(int)$parameters['fanclub_id'];
        FanclubLogoService::save($this->db,$club,(int)$user->id,$id,$operation==='upload'?($_FILES['fanclub_logo']??[]):null);
        $message=$operation==='upload'?'Das Fanclublogo wurde gespeichert.':'Das Fanclublogo wurde entfernt.';
        $this->env->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,$message,''));
        $_REQUEST['tab']=$_GET['tab']='fanclubs';
        $_REQUEST['fanclub']=$_GET['fanclub']=$id;
        return 'club-relations';
    }
}
