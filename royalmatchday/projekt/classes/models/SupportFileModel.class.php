<?php

class SupportFileModel implements IModel {
    public function __construct(private $db, private $i18n, private $ws) {}

    public function renderView() {
        $id = (int)($_GET['ticket'] ?? 0);
        $owner = (int)$this->ws->getUser()->id;
        $ticket = $id > 0 ? SupportTicketDataService::getTicketRow($this->db,$id) : null;
        if ($ticket && (($owner > 0 && (int)$ticket['user_id'] === $owner)
                || ((int)$ticket['user_id'] === 0 && SupportHelpService::guestTicket() === $id))) {
            if (isset($_GET['legacy_message'])) SupportHelpService::downloadLegacy($this->db,$ticket,(int)$_GET['legacy_message']);
            SupportHelpService::download($this->db,$id,(int)($_GET['file'] ?? 0));
        }
        http_response_code(404);
        exit;
    }

    public function getTemplateParameters() { return []; }
}

