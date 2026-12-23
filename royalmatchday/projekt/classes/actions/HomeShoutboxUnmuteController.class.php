<?php
/** Legacy entry point: mutations now use community-chat.php with session CSRF. */
class HomeShoutboxUnmuteController implements IActionController {
    public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {}
    public function executeAction($parameters) {
        throw new InvalidArgumentException('Bitte den Community Chat verwenden. Alte Chat-Aktionen wurden durch den CSRF-geschützten Chat ersetzt.');
    }
}