<?php

require_once __DIR__.'/../services/RmdCommunityAwards.class.php';

class CommunityAwardVoteController implements IActionController {
    public function __construct(private I18n $i18n, private WebSoccer $website, private DbConnection $db) {}

    public function executeAction($parameters) {
        $token = $_SESSION['rmd_awards_csrf'] ?? '';
        $submitted = $_POST['csrf'] ?? null;
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $token === '' || !is_string($submitted) || !hash_equals($token, $submitted)) {
            throw new DomainException('Bitte öffne die Abstimmung erneut und bestätige deine Stimme im Formular.');
        }
        try {
            $choices = RmdCommunityAwards::rankedChoices($_POST);
            RmdCommunityAwards::vote($this->db,(int)$parameters['award_id'],$choices[0],
                (int)$this->website->getUser()->id,array_slice($choices,1));
        } catch (DomainException $e) {
            throw $e;
        } catch (Throwable $e) {
            error_log('Community award vote: '.$e->getMessage());
            throw new RuntimeException('Die Stimme konnte gerade nicht gespeichert werden.');
        }
        $this->website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'Stimme gespeichert', 'Deine Stimme wurde gespeichert.'));
        return 'awards-center';
    }
}
