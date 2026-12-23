<?php
final class ClubMediaModel implements IModel {
    private WebSoccer $ws;

    public function __construct($db, $i18n, $websoccer)
    {
        $this->ws = $websoccer;
    }

    public function renderView(){
        header('Location: '.$this->ws->getInternalUrl('club-news-list','team='.(int)$this->ws->getRequestParameter('team')),true,302);
        exit;
    }
    public function getTemplateParameters(){return [];}
}
