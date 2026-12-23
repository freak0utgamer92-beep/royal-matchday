<?php

final class RoyalFootballIndexModel implements IModel {
    private DbConnection $db;
    private WebSoccer $website;

    public function __construct($db, $i18n, $websoccer) {
        $this->db = $db;
        $this->website = $websoccer;
    }

    public function renderView() { return true; }

    public function getTemplateParameters() {
        return ['footballWorld'=>FootballWorldService::renderIndex($this->db,$this->website,$_GET),
            'suppress_global_sidebar'=>true];
    }
}
