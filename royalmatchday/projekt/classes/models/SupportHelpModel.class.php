<?php

class SupportHelpModel implements IModel {
    public function __construct(private $db, private $i18n, private $ws) {}

    public function renderView() { return true; }

    public function getTemplateParameters() {
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: private, no-store');
        $viewer = (int)$this->ws->getUser()->id;
        $view = (string)($this->ws->getRequestParameter('view') ?? '');
        if ($viewer > 0 && $view === '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $unread = SupportHelpService::db($this->db,'SELECT 1 FROM support_ticket T
                LEFT JOIN rmd_support_read R ON R.ticket_id=T.id
                WHERE T.user_id=? AND COALESCE(R.archived,0)=0 AND EXISTS (
                    SELECT 1 FROM support_ticket_message M WHERE M.ticket_id=T.id AND M.is_staff=1
                        AND M.is_internal=0 AND M.id>COALESCE(R.staff_message,0)
                ) LIMIT 1',[$viewer]);
            if ($unread) {
                header('Location: '.$this->ws->getInternalUrl('support-tickets'),true,302);
                exit;
            }
        }
        $view = in_array($view,['contact','sent','verify','access','renew','renewed','guest','knowledge','status','ideas','assistant'],true)
            ? $view : 'overview';
        $data = ['hc_view'=>$view,'hc_csrf'=>SupportHelpService::csrf(),'hc_user'=>$viewer,
            'hc_attachment_limit'=>SupportHelpService::attachmentLimit(),
            'hc_categories'=>$view==='contact'?SupportHelpService::contactCategories($this->db):[], 'hc_topics'=>SupportHelpService::TOPICS,
            'showGlobalSidebar'=>false,'showDefaultPageHeading'=>false];
        if ($view === 'contact') $data['hc_form'] = SupportHelpService::formNonce('contact');
        if ($view === 'verify' || $view === 'access') {
            $token = (string)($_GET['token'] ?? '');
            $data['hc_token'] = preg_match('/^[a-f0-9]{64}$/D',$token) ? $token : '';
        }
        if ($view === 'guest') {
            $id = SupportHelpService::guestTicket();
            $ticket = $id > 0 ? SupportTicketDataService::getTicketRow($this->db,$id) : null;
            $contact = $ticket && (int)$ticket['user_id'] === 0 ? SupportHelpService::contact($this->db,$id) : null;
            if ($contact) {
                $ticket['title'] = $contact['subject'];
                $data['hc_ticket'] = $ticket;
                $data['hc_received'] = (int)($_SESSION['rmd_support_received'] ?? 0) === $id;
                unset($_SESSION['rmd_support_received']);
                $data['hc_messages'] = SupportTicketDataService::getMessagesForTicket($this->db,$id,false);
                $data['hc_files'] = SupportHelpService::attachments($this->db,$id);
            }
        }
        if ($view === 'knowledge' || $view === 'assistant') {
            $search = mb_substr((string)($_GET['q'] ?? ''),0,100);
            $topic = (string)($_GET['topic'] ?? '');
            $topic = in_array($topic,SupportHelpService::TOPICS,true) ? $topic : '';
            $rows = $view === 'knowledge' || $search !== '' || $topic !== ''
                ? ($view==='assistant' ? SupportHelpService::suggestArticles($this->db,$search,$topic) : SupportHelpService::articles($this->db,$search))
                : [];
            if ($topic !== '') $rows = array_filter($rows,static fn($article)=>$article['topic']===$topic);
            if ($view === 'assistant') $data['hc_incidents'] = SupportHelpService::incidents($this->db);
            $data['hc_search'] = $search;
            $data['hc_topic'] = $topic;
            $data['hc_articles'] = $rows;
        }
        if (in_array($view,['overview','status','contact'],true)) {
            $data['hc_incidents'] = SupportHelpService::incidents($this->db);
            if ($viewer) {
                $subscribed = array_column(SupportHelpService::db($this->db,"SELECT subject_id FROM rmd_support_interest WHERE kind='incident' AND user_id=?",[$viewer]),'subject_id');
                foreach ($data['hc_incidents'] as &$incident) $incident['subscribed'] = in_array($incident['id'],$subscribed);
                unset($incident);
            }
            $data['hc_components'] = SupportHelpService::COMPONENTS;
            $data['hc_statuses'] = SupportHelpService::INCIDENT_STATUS;
        }
        if ($view === 'overview' && $viewer) {
            $data['hc_recent'] = array_slice(SupportTicketDataService::listTicketsForUser($this->db,$viewer),0,3);
        }
        if ($view === 'ideas') {
            $data['hc_ideas'] = SupportHelpService::db($this->db,"SELECT I.id,I.title,I.body,I.status,I.created_at,
                COUNT(V.user_id) AS votes, MAX(V.user_id=?) AS voted FROM rmd_support_idea I
                LEFT JOIN rmd_support_interest V ON V.kind='idea' AND V.subject_id=I.id
                WHERE I.approved=1 GROUP BY I.id ORDER BY votes DESC,I.id DESC LIMIT 50",[$viewer]);
            if ($viewer) {
                $data['hc_own_ideas'] = SupportHelpService::db($this->db,'SELECT id,title,status,approved,ticket_id,created_at
                    FROM rmd_support_idea WHERE user_id=? ORDER BY id DESC LIMIT 50',[$viewer]);
            }
            $data['hc_idea_statuses'] = SupportHelpService::IDEA_STATUS;
        }
        return $data;
    }
}

