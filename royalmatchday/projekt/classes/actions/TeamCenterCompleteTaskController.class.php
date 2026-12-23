<?php

require_once __DIR__.'/../services/RmdTeamCenter.class.php';

class TeamCenterCompleteTaskController implements IActionController {
    public function __construct(private I18n $i18n, private WebSoccer $website, private DbConnection $db) {}

    public function executeAction($parameters) {
        $token = $_SESSION['rmd_teamcenter_csrf'] ?? '';
        $candidate = $_POST['csrf'] ?? null;
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $token === '' || !is_string($candidate) || !hash_equals($token,$candidate)
            || !RmdTeamCenter::ready($this->db)
            || !RmdTeamCenter::completeTask($this->db,(int)$this->website->getUser()->id,(int)$parameters['task_id'])) {
            throw new DomainException('Diese Aufgabe kann von deinem Konto nicht abgeschlossen werden.');
        }
        $this->website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'TeamCenter','Aufgabe abgeschlossen.'));
        return 'team-center';
    }
}
