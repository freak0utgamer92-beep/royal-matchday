<?php

class UpdateMailboxController implements IActionController {
    private $websoccer;
    private $db;

    public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
        $this->websoccer = $websoccer;
        $this->db = $db;
    }

    public function executeAction($parameters) {
        MessagesDataService::requireMailboxPost();

        $operation = (string) $parameters['operation'];
        if ($operation === 'draft') {
            if (!MailboxOperations::ready($this->db)) throw new RuntimeException('Die Entwurfsmigration fehlt.');
            $uid = (int)$this->websoccer->getUser()->id;
            $draft = MailboxOperations::storeDraft($this->db,$uid,$_POST);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode($draft,JSON_THROW_ON_ERROR);
            exit;
        }
        if (in_array($operation,['block','unblock','report','confirm'],true)) {
            if (!MailboxOperations::ready($this->db)) throw new RuntimeException('Die Postfachmigration fehlt.');
            $id = (int)($parameters['ids'] ?? 0);
            if ($operation === 'confirm') MailboxCampaignService::confirm($this->websoccer,$this->db,$id);
            else MailboxOperations::moderate($this->websoccer,$this->db,$operation,$id,
                trim(is_string($_POST['reason'] ?? null) ? $_POST['reason'] : ''));
            return null;
        }
        if ($operation === 'preferences') {
            $enabled = $_POST['optional_mail'] ?? [];
            $uid = (int)$this->websoccer->getUser()->id;
            $this->db->connection->begin_transaction();
            try {
                if (MailboxOperations::ready($this->db) && is_string($_POST['cadence'] ?? null)) {
                    MailboxTemplates::setRoutine($this->db,$uid,$_POST['cadence']);
                }
                MessagesDataService::setPreferences($this->db,$uid,is_array($enabled)?$enabled:[]);
                $this->db->connection->commit();
            } catch (Throwable $error) {
                $this->db->connection->rollback();
                throw $error;
            }
            return null;
        }
        if ($operation === 'read-all') {
            MessagesDataService::markAllInboxRead($this->websoccer, $this->db);
            return null;
        }
        $ids = explode(',', (string) ($parameters['ids'] ?? ''));
        MessagesDataService::updateMailbox($this->websoccer, $this->db, $ids, $operation);
        return null;
    }
}
