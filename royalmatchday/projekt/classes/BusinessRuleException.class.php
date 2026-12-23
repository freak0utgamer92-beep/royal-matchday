<?php

class BusinessRuleException extends ApplicationException {
	public function __construct($message, $publicMessage = '', array $context = array(), $code = 0, ?Throwable $previous = null) {
		parent::__construct($message, ErrorCategory::BUSINESS, false, $publicMessage, $context, $code, $previous);
	}
}

?>
