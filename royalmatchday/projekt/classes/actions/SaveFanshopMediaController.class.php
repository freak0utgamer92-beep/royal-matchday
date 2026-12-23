<?php

final class SaveFanshopMediaController implements IActionController {
    public function __construct(I18n $i18n, private WebSoccer $websoccer, private DbConnection $db) {}

    public function executeAction($parameters) {
        MerchandisingService::validate($this->db);
        $user = $this->websoccer->getUser();
        $club = (int)$user->getClubId($this->websoccer, $this->db);
        if ($club < 1) {
            throw new BusinessRuleException(getMessage('feature_requires_team'));
        }

        $operation = $_POST['image_operation'] ?? '';
        $product = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
        if ($product === false || !in_array($operation, ['save', 'remove'], true)) {
            throw new BusinessRuleException('Bitte wähle einen gültigen Fanshop-Artikel.');
        }
        $file = $_FILES['shop_image'] ?? [];
        FanshopMediaService::save($this->db, $club, (int)$user->id, $product, $operation === 'remove',
            is_array($file) ? $file : []);
        $this->websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
            $operation === 'remove' ? 'Standardbild wiederhergestellt.' : 'Bild gespeichert.', ''));
        return null;
    }
}

