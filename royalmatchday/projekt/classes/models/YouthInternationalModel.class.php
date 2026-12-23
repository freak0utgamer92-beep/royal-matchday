<?php

require_once __DIR__.'/../services/YouthInternationalCompetition.class.php';

final class YouthInternationalModel implements IModel
{
    public function __construct(private DbConnection $db, private I18n $i18n, private WebSoccer $website) {}

    public function renderView() {
        return getConfig('youth_enabled') && YouthInternationalCompetition::installed($this->db);
    }

    public function getTemplateParameters() {
        $seasons=FmtvService::rows($this->db,"SELECT DISTINCT A.season_id id,S.name
            FROM youth_international_roster A JOIN saison S ON S.id=A.season_id ORDER BY A.season_id DESC");
        $season=(int)$this->website->getRequestParameter('season_id');
        if (!in_array($season,array_map('intval',array_column($seasons,'id')),true)) $season=(int)($seasons[0]['id']??0);
        return ['seasons'=>$seasons,'selected_season'=>$season,'youth_competition'=>$season
            ? YouthInternationalCompetition::overview($this->db,$season) : []];
    }
}

