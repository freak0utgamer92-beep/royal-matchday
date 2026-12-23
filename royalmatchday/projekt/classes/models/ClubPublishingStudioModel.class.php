<?php
final class ClubPublishingStudioModel implements IModel {
    private WebSoccer $ws;

    public function __construct($db, $i18n, $websoccer)
    {
        $this->ws = $websoccer;
    }

    public function renderView(){
        $club=(int)$this->ws->getRequestParameter('team');
        $news=(int)$this->ws->getRequestParameter('newsid');
        $target=$news?'club-news-edit':'club-news-list';
        header('Location: '.$this->ws->getInternalUrl($target,'team='.$club.($news?'&newsid='.$news:'')),true,302);
        exit;
    }
    public function getTemplateParameters(){return [];}
}
