<?php

class ApplicationValidationException extends ApplicationException {
	public function __construct($message, $publicMessage = '', array $context = array(), $code = 0, ?Throwable $previous = null) {
		parent::__construct($message, ErrorCategory::VALIDATION, false, $publicMessage, $context, $code, $previous);
	}
}

?>
