<?php

final class FootballWorldCupEntryController implements IActionController {
    public function __construct(private I18n $i18n, private WebSoccer $website, private DbConnection $db) {}

    public function executeAction($parameters) {
        $token = $_SESSION['rmd_community_cup_csrf'] ?? '';
        $submitted = $_POST['csrf'] ?? null;
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST' || $token==='' || !is_string($submitted) || !hash_equals($token,$submitted)) {
            throw new DomainException('Öffne die Turnieranmeldung erneut und sende das Formular ab.');
        }
        $user = $this->website->getUser();
        $join = $parameters['entry']==='join';
        if (!$join && $parameters['entry']!=='leave') throw new DomainException('Diese Anmeldeaktion ist ungültig.');
        FootballWorldCommunityCups::changeEntry($this->db,(int)$parameters['cup_id'],(int)$user->id,
            (int)$user->getClubId($this->website,$this->db),$join);
        $this->website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
            $join?'Anmeldung bestätigt':'Anmeldung zurückgezogen',$join?'Dein Verein ist im Teilnehmerfeld.':'Dein Turnierplatz ist wieder frei.'));
        return FootballPortalRoutes::DATABASE;
    }
}

