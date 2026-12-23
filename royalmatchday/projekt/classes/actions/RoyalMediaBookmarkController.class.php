<?php

final class RoyalMediaBookmarkController implements IActionController {
    public function __construct(I18n $i18n, private WebSoccer $websoccer, private DbConnection $db) {}

    public function executeAction($parameters) {
        $token = $_POST['bookmark_token'] ?? null;
        $expected = $_SESSION['rmd_media_bookmark_csrf'] ?? null;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token)
            || !is_string($expected) || !hash_equals($expected, $token)) {
            throw new ApplicationValidationException('Das Formular ist abgelaufen. Bitte lade die Seite erneut.');
        }
        SocialFeedDataService::setBookmark($this->websoccer, $this->db, (int)$parameters['post_id'], ($_POST['saved'] ?? '') === '1');
        unset($_GET['post'], $_REQUEST['post']);
        $_GET['section'] = $_REQUEST['section'] = 'social';
        return 'media-center';
    }
}
