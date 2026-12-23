<?php

final class ManageFanCenterController implements IActionController {
    public function __construct(I18n $i18n,private WebSoccer $env,private DbConnection $db) {}

    public function executeAction($parameters) {
        $token=$_POST['fan_token']??null;
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !is_string($token)
            || !hash_equals(FanCenterService::token(),$token) || !FanCenterService::ready($this->db)) {
            throw new BusinessRuleException('Bitte lade die Fan-Zentrale neu und sende das Formular erneut.');
        }
        $user=$this->env->getUser();
        $club=(int)$user->getClubId($this->env,$this->db);
        if ($club<1) throw new BusinessRuleException('Für diese Änderung benötigst du einen eigenen Verein.');
        $operation=$_POST['operation']??'';
        if ($operation==='schedule') {
            $code=$_POST['code']??'';
            $country=$_POST['country']??'';
            if (!is_string($code) || !is_string($country)) throw new BusinessRuleException('Ungültige Fanaktion.');
            FanCenterActions::request($this->env,$this->db,$club,(int)$user->id,$code,(int)($_POST['player']??0),$country,'manual',0,'fan_actions',(int)($_POST['partner']??0),(int)($_POST['target_fanclub_id']??0));
            $message='Fanaktion geplant und Veranstaltungskosten gebucht.';
        } elseif ($operation==='approve' || $operation==='decline') {
            $id=(int)($_POST['proposal']??0);
            $row=FanCenterService::query($this->db,"SELECT * FROM fan_center_actions WHERE id=? AND club_id=? AND status='proposed'",[$id,$club])[0]??[];
            if (!$row) throw new BusinessRuleException('Dieser Vorschlag ist nicht mehr verfügbar.');
            if ($operation==='approve') {
                FanCenterActions::request($this->env,$this->db,$club,(int)$user->id,$row['code'],
                    (int)$row['player_id'],$row['country'],'approved',$id,'fan_actions',0,(int)($row['target_fanclub_id']??0));
                $message='Vorschlag freigegeben und Veranstaltungskosten gebucht.';
            } else {
                FanCenterService::atomic($this->db,function () use ($club,$user,$id) {
                    CampusCenterService::lockClub($this->db,$club,(int)$user->id);
                    FanCenterService::query($this->db,"UPDATE fan_center_actions SET status='declined' WHERE id=? AND club_id=? AND status='proposed'",[$id,$club]);
                });
                $message='Vorschlag abgelehnt.';
            }
        } else {
            throw new BusinessRuleException('Unbekannte Aktion.');
        }
        $this->env->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,$message,''));
        return null;
    }
}

