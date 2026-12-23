<?php
require_once __DIR__.'/../services/RmdTeamReviews.class.php';

class TeamCenterVoteReviewController implements IActionController {
    public function __construct(I18n $i18n,private WebSoccer $website,private DbConnection $db) {}

    public function executeAction($parameters) {
        $token = $_SESSION['rmd_teamcenter_csrf'] ?? '';
        $submitted = $_POST['csrf'] ?? null;
        $reason = $_POST['reason'] ?? null;
        $choice = $_POST['choice'] ?? null;
        if ($_SERVER['REQUEST_METHOD']!=='POST' || $token==='' || !is_string($submitted) || !hash_equals($token,$submitted)
            || !is_string($reason) || !is_string($choice)) throw new DomainException('Bitte das Verfahren im TeamCenter erneut öffnen.');
        RmdTeamReviews::vote($this->db,(int)$parameters['review_id'],(int)$this->website->getUser()->id,$choice,$reason);
        $this->website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Stimme gespeichert','Deine begründete Stimme wurde erfasst.'));
        return 'team-center';
    }
}
