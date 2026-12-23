<?php

/**
 * Base exception for failures whose category and retry behaviour are known.
 */
class ApplicationException extends RuntimeException {
	private $_category;
	private $_retryable;
	private $_publicMessage;
	private $_context;

	public function __construct($message, $category, $retryable = false, $publicMessage = '', array $context = array(), $code = 0, ?Throwable $previous = null) {
		$this->_category = ErrorCategory::assertCategory($category);
		$this->_retryable = (bool) $retryable;
		$this->_publicMessage = trim((string) $publicMessage);
		$this->_context = $context;
		parent::__construct((string) $message, (int) $code, $previous);
	}

	public function getCategory() {
		return $this->_category;
	}

	public function isRetryable() {
		return $this->_retryable;
	}

	public function getDisposition() {
		return $this->_retryable ? ErrorCategory::TRANSIENT : ErrorCategory::PERMANENT;
	}

	public function getPublicMessage() {
		return $this->_publicMessage !== '' ? $this->_publicMessage : $this->getMessage();
	}

	public function getContext() {
		return $this->_context;
	}
}

?>
