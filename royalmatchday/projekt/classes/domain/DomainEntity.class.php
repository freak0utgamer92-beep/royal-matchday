<?php

/**
 * Small common base for football-domain objects.
 *
 * Domain objects carry validated business state only. They do not query the
 * database, render UI or send messages.
 */
abstract class DomainEntity {
	private $_id;
	private $_state;

	protected function __construct($id, array $state = array()) {
		$id = (int) $id;
		if ($id < 1) {
			throw new InvalidArgumentException(static::class . ' requires a positive ID.');
		}
		$this->_id = $id;
		$this->_state = $state;
	}

	final public function id() {
		return $this->_id;
	}

	final public function value($key, $default = null) {
		return array_key_exists($key, $this->_state) ? $this->_state[$key] : $default;
	}

	final public function toArray() {
		return array_merge(array('id' => $this->_id), $this->_state);
	}

	protected static function positiveId($value, $name) {
		$value = (int) $value;
		if ($value < 1) {
			throw new InvalidArgumentException((string) $name . ' requires a positive ID.');
		}
		return $value;
	}

	protected static function nonNegativeInt($value, $name) {
		$value = (int) $value;
		if ($value < 0) {
			throw new InvalidArgumentException((string) $name . ' must not be negative.');
		}
		return $value;
	}
}

?>
