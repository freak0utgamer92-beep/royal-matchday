<?php

final class RfiPersonalController implements IActionController {
    public function __construct(private I18n $i18n,private WebSoccer $website,private DbConnection $db) {}

    public function executeAction($parameters) {
        $token=$_SESSION['rfi_token']??'';
        $submitted=$_POST['csrf']??null;
        $user=(int)$this->website->getUser()->id;
        if (!$user || ($_SERVER['REQUEST_METHOD']??'')!=='POST' || $token==='' || !is_string($submitted) || !hash_equals($token,$submitted)) {
            throw new DomainException('Öffne Mein RFD erneut und sende das Formular ab.');
        }
        $arg=static fn($key)=>FootballWorldService::param($_POST,$key);
        $kind=$arg('kind');
        if ($arg('operation')==='remove') {
            RfiPersonal::remove($this->db,$user,$kind,$arg('entry_key'));
            return FootballPortalRoutes::DATABASE;
        }
        $id=(int)$arg('id');
        if (in_array($kind,['club','league'],true) && RfiPersonal::entity($this->db,$kind,$id)) {
            $data=['id'=>$id];
        } elseif ($kind==='notice' && $arg('notice')==='title') {
            $data=['notice'=>'title'];
        } elseif ($kind==='search') {
            $data=RfiPersonal::search($_POST);
        } elseif ($kind==='comparison') {
            $ids=RfiPlayerComparison::ids($arg('players'));
            $cycle=(int)$arg('cycle');
            if (count($ids)<2 || count(RfiPlayerComparison::players($this->db,$this->website,$ids))!==count($ids)) {
                throw new DomainException('Wähle mindestens zwei sichtbare Spieler.');
            }
            $data=['players'=>$ids,'cycle'=>max(0,$cycle)];
        } else {
            throw new DomainException('Dieser Eintrag ist nicht verfügbar.');
        }
        RfiPersonal::save($this->db,$user,$kind,$data);
        $this->website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'In Mein RFD gespeichert','Der Eintrag steht in deiner persönlichen Übersicht.'));
        return FootballPortalRoutes::DATABASE;
    }
}
