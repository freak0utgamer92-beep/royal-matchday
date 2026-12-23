<?php

class MessagePreviewBlockModel implements IModel {
    private $db;
    private $websoccer;

    public function __construct($db, $i18n, $websoccer) {
        $this->db = $db;
        $this->websoccer = $websoccer;
    }

    public function renderView() {
        return (int) $this->websoccer->getUser()->id > 0;
    }

    public function getTemplateParameters() {
        $filter = $_GET['mailfilter'] ?? 'unread';
        if (!in_array($filter,['unread','all','action'],true)) $filter = 'unread';
        $letters = MessagesDataService::getInboxMessagesWithFilter($this->websoccer,$this->db,0,4,$filter);
        foreach ($letters as &$letter) MessagesDataService::enrichInboxMessageForUi($letter);
        return ['mail_preview'=>$letters,'mail_preview_filter'=>$filter,'mail_preview_token'=>MessagesDataService::mailboxToken(),
            'mail_preview_unread'=>MessagesDataService::countUnseenInboxMessages($this->websoccer,$this->db)];
    }
}
