<?php
require_once __DIR__.'/../services/RmdTeamCenter.class.php';

class TeamCenterNominateAwardController implements IActionController {
    public function __construct(I18n $i18n,private WebSoccer $website,private DbConnection $db) {}

    public function executeAction($parameters) {
        $token = $_SESSION['rmd_teamcenter_csrf'] ?? '';
        $submitted = $_POST['csrf'] ?? null;
        $reason = $_POST['reason'] ?? null;
        if ($_SERVER['REQUEST_METHOD']!=='POST' || $token==='' || !is_string($submitted) || !hash_equals($token,$submitted)
            ) throw new DomainException('Bitte den Award-Entwurf im TeamCenter erneut öffnen.');
        if (($_POST['award_operation'] ?? '') === 'approve') {
            RmdTeamCenter::approveAward($this->db,(int)$this->website->getUser()->id,(int)$parameters['award_id']);
            $this->website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Abstimmung freigegeben','Die Regeln und Nominierungen sind gespeichert.'));
            return 'team-center';
        }
        if (!is_string($reason)) throw new DomainException('Bitte eine Nominierungsbegründung eingeben.');
        RmdTeamCenter::nominateAward($this->db,(int)$this->website->getUser()->id,
            (int)$parameters['award_id'],(int)$parameters['subject_id'],(int)$parameters['club_id'],$reason);
        $this->website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Nominierung gespeichert','Die Projektleitung kann die Nominierung im Award-Entwurf prüfen.'));
        return 'team-center';
    }
}
