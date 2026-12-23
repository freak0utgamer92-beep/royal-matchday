<?php

/**
 * Public plugin event emitted after all built-in transfer projections.
 *
 * New modules can subscribe through module.xml without changing a transfer
 * controller or data service.
 */
class TransferCompletedEvent extends AbstractEvent {
	public $payload;

	public function __construct(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $payload) {
		parent::__construct($websoccer, $db, $i18n);
		$this->payload = $payload;
	}
}

?>
