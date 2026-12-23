<?php

class SideEffectException extends ApplicationException {
	public function __construct($message, $retryable = true, $publicMessage = '', array $context = array(), $code = 0, ?Throwable $previous = null) {
		parent::__construct($message, ErrorCategory::SIDE_EFFECT, (bool) $retryable, $publicMessage, $context, $code, $previous);
	}
}

?>
