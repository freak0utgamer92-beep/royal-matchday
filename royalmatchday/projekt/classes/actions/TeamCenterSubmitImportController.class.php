<?php
require_once __DIR__.'/../services/RmdImportReviews.class.php';

class TeamCenterSubmitImportController implements IActionController {
    public function __construct(I18n $i18n,private WebSoccer $website,private DbConnection $db) {}

    public function executeAction($parameters) {
        $token = $_SESSION['rmd_teamcenter_csrf'] ?? '';
        $submitted = $_POST['csrf'] ?? null;
        $report = $_POST['report'] ?? null;
        if ($_SERVER['REQUEST_METHOD']!=='POST' || $token==='' || !is_string($submitted) || !hash_equals($token,$submitted)
            || !is_string($report)) throw new DomainException('Bitte den Importauftrag im TeamCenter erneut öffnen.');
        RmdImportReviews::submit($this->db,(int)$parameters['task_id'],(int)$this->website->getUser()->id,$report);
        $this->website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Import eingereicht','Der Vereinsimport wartet auf die Freigabe.'));
        return 'team-center';
    }
}
