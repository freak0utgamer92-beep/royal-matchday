<?php

final class ManageClubShopSalesController implements IActionController {
    public function __construct(I18n $i18n,private WebSoccer $env,private DbConnection $db) {}

    public function executeAction($parameters) {
        MerchandisingService::validate($this->db);
        $user=$this->env->getUser();
        $club=(int)$user->getClubId($this->env,$this->db);
        ClubShopSales::manage($this->env,$this->db,$club,(int)$user->id,(string)($_POST['operation']??''),(int)($_POST['production_id']??0));
        $this->env->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Vertriebseinstellung gespeichert.',''));
        return null;
    }
}