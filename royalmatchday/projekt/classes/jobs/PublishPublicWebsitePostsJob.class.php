<?php
class PublishPublicWebsitePostsJob extends AbstractJob {
    public function execute() {
        $site = new PublicWebsiteService($this->_db,$this->_websoccer);
        if (!$site->tableExists('public_site_revisions')) return;
        $site->execute("UPDATE public_site_posts SET status='published' WHERE status='scheduled' AND publish_at>0 AND publish_at<=?", [time()]);
        MailboxNewsDeliveryService::deliver($this->_db,$site);
        $site->execute("DELETE FROM public_site_subscribers WHERE confirmed_at=0 AND created_at<?", [time()-7*86400]);
        if ($site->tableExists('public_site_autosaves')) $site->execute("DELETE FROM public_site_autosaves WHERE saved_at<?",[time()-30*86400]);
    }
}

