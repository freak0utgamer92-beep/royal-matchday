<?php
class CancelAllIndividualTrainingController implements IActionController {
    public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {}

    public function executeAction($parameters) {
        throw new Exception('Öffne für Änderungen die Trainingszentrale.');
    }
}
