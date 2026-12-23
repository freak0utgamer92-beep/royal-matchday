<?php

class InfrastructureException extends ApplicationException {
	public function __construct($message, $retryable = true, $publicMessage = '', array $context = array(), $code = 0, ?Throwable $previous = null) {
		parent::__construct($message, ErrorCategory::INFRASTRUCTURE, (bool) $retryable, $publicMessage, $context, $code, $previous);
	}
}

?>
