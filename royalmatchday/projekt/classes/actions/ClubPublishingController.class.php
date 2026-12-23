<?php
final class ClubPublishingController implements IActionController {
    public function __construct(I18n $i18n, WebSoccer $ws, DbConnection $db) {}

    public function executeAction($parameters) {
        throw new DomainException('Bitte die Vereinsnews verwenden.');
    }
}