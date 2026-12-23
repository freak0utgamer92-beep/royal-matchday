<?php

class TodayInFtgModel implements IModel {
    private $db;
    private $env;

    public function __construct($db, $i18n, $websoccer) {
        $this->db = $db;
        $this->env = $websoccer;
    }

    public function renderView() { return true; }

    public function getTemplateParameters() {
        return [
            'footballWorld'=>FootballWorldService::render($this->db,$this->env,$_GET,false),
            'suppress_global_sidebar'=>true,
        ];
    }
}
