<?php
require_once __DIR__.'/../services/RmdEditorial.class.php';

class TeamCenterSubmitEditorialController implements IActionController {
    public function __construct(I18n $i18n,private WebSoccer $website,private DbConnection $db) {}

    public function executeAction($parameters) {
        $token = $_SESSION['rmd_teamcenter_csrf'] ?? '';
        $provided = $_POST['csrf'] ?? null;
        $title = $_POST['title'] ?? null;
        $body = $_POST['article'] ?? null;
        if ($_SERVER['REQUEST_METHOD']!=='POST' || $token==='' || !is_string($provided) || !hash_equals($token,$provided)
            || !is_string($title) || !is_string($body)) throw new DomainException('Bitte den Redaktionsauftrag im TeamCenter erneut öffnen.');
        RmdEditorial::submit($this->db,(int)$parameters['review_id'],(int)$this->website->getUser()->id,$title,$body);
        $this->website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Beitrag eingereicht','Die Ligadirektion kann den Beitrag prüfen.'));
        return 'team-center';
    }
}
