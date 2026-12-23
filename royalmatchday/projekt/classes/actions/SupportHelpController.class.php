<?php

class SupportHelpController implements IActionController {
    public function __construct(private I18n $i18n, private WebSoccer $ws, private DbConnection $db) {}

    public function executeAction($parameters) {
        SupportHelpService::checkCsrf();
        $viewer = (int)$this->ws->getUser()->id;
        $ticket = (int)($_POST['ticket'] ?? 0);
        $operation = (string)($_POST['operation'] ?? '');
        $view = 'overview';
        switch ($operation) {
            case 'submit':
                SupportHelpService::consumeFormNonce('contact');
                SupportHelpService::submit($this->db,$this->ws);
                $view = 'sent';
                break;
            case 'verify':
            case 'access':
                $ticket = SupportHelpService::redeem($this->db,(string)($_POST['token'] ?? ''),$operation==='verify');
                if ($operation === 'verify') {
                    $_SESSION['rmd_support_received'] = $ticket;
                    try {
                        SupportHelpService::notifyGuest($this->db,$this->ws,$ticket,'Deine Anfrage ist eingegangen');
                    } catch (ApplicationValidationException $e) {
                        $this->ws->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING,$e->getMessage(),''));
                    }
                }
                $view = 'guest';
                break;
            case 'renew':
                SupportHelpService::requestLink($this->db,$this->ws,$ticket);
                $view = 'renewed';
                break;
            case 'guest_reply':
                SupportHelpService::guestReply($this->db,SupportHelpService::guestTicket());
                $view = 'guest';
                break;
            case 'archive':
            case 'restore':
            case 'reopen':
                $row = $viewer ? SupportTicketDataService::getTicketRow($this->db,$ticket) : null;
                if (!$row || (int)$row['user_id'] !== $viewer || !in_array($row['status'],['geschlossen','abgelehnt'],true)) {
                    throw new ApplicationValidationException('Diese Anfrage kann nicht geändert werden.');
                }
                if ($operation === 'reopen') {
                    SupportTicketDataService::setTicketStatus($this->db,$ticket,SupportTicketDataService::STATUS_OFFEN);
                    SupportHelpService::audit($this->db,$ticket,0,'reopened','Vom Manager wiedereröffnet');
                }
                SupportHelpService::db($this->db,'INSERT INTO rmd_support_read (ticket_id,archived) VALUES (?,?)
                    ON DUPLICATE KEY UPDATE archived=VALUES(archived)',[$ticket,$operation==='archive'?1:0]);
                $this->redirect('support-ticket-detail','id='.$ticket);
                break;
            case 'idea':
                if (!$viewer) throw new ApplicationValidationException('Bitte melde dich an.');
                $title = SupportHelpService::text('subject',3,180);
                $body = SupportHelpService::text('body',10,8000);
                $id = SupportTicketDataService::createTicket($this->ws,$this->db,[
                    'user_id'=>$viewer,'title'=>$title,'description'=>$body,'support_area'=>'improvement',
                ]);
                if (($_POST['public_idea'] ?? '') === '1') {
                    SupportHelpService::db($this->db,'INSERT INTO rmd_support_idea (user_id,ticket_id,title,body,wants_public,created_at)
                        VALUES (?,?,?,?,1,?)',[$viewer,$id,$title,$body,time()]);
                }
                $this->redirect('support-ticket-detail','id='.$id);
                break;
            case 'vote':
            case 'subscribe':
                if (!$viewer) throw new ApplicationValidationException('Bitte melde dich an.');
                $id = (int)($_POST['subject_id'] ?? 0);
                $idea = $operation === 'vote';
                $source = $idea ? 'rmd_support_idea WHERE approved=1' : "rmd_support_incident WHERE published=1 AND status IN ('degraded','outage','monitoring')";
                if (!SupportHelpService::db($this->db,'SELECT id FROM '.$source.' AND id=?',[$id])) {
                    throw new ApplicationValidationException('Dieser Eintrag ist nicht verfügbar.');
                }
                $kind = $idea ? 'idea' : 'incident';
                if (($_POST['remove'] ?? '') === '1') {
                    SupportHelpService::db($this->db,'DELETE FROM rmd_support_interest WHERE kind=? AND subject_id=? AND user_id=?',[$kind,$id,$viewer]);
                } else {
                    SupportHelpService::db($this->db,'INSERT IGNORE INTO rmd_support_interest (kind,subject_id,user_id) VALUES (?,?,?)',[$kind,$id,$viewer]);
                }
                $view = $idea ? 'ideas' : 'status';
                break;
            default:
                throw new ApplicationValidationException('Ungültige Formularaktion.');
        }
        $this->redirect('help-center','view='.$view);
    }

    private function redirect(string $page, string $query): void {
        header('Referrer-Policy: no-referrer');
        header('Location: '.$this->ws->getInternalUrl($page,$query),true,303);
        exit;
    }
}

