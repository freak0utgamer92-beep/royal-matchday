<?php
require_once __DIR__.'/../services/RmdCourtAppeals.class.php';

class SportCourtAppealController implements IActionController {
    public function __construct(I18n $i18n,private WebSoccer $website,private DbConnection $db) {}

    public function executeAction($parameters) {
        $token = $_SESSION['rmd_court_appeal_csrf'] ?? '';
        $submitted = $_POST['csrf'] ?? null;
        $reason = $_POST['reason'] ?? null;
        if ($_SERVER['REQUEST_METHOD']!=='POST' || $token==='' || !is_string($submitted) || !hash_equals($token,$submitted)
            || !is_string($reason)) throw new DomainException('Bitte das Urteil im Sportgericht erneut öffnen.');
        RmdCourtAppeals::file($this->db,(int)$parameters['case_id'],(int)$parameters['decision_id'],(int)$this->website->getUser()->id,$reason);
        $this->website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Einspruch eingegangen','Der Einspruch wurde vertraulich gespeichert.'));
        return 'sport-court';
    }
}
