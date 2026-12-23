<?php

/**
 * Shared error taxonomy. Category describes what failed, disposition describes
 * whether repeating the same operation can reasonably succeed.
 */
class ErrorCategory {
	const BUSINESS = 'business';
	const VALIDATION = 'validation';
	const INFRASTRUCTURE = 'infrastructure';
	const SIDE_EFFECT = 'side_effect';
	const UNKNOWN = 'unknown';

	const TRANSIENT = 'transient';
	const PERMANENT = 'permanent';

	public static function categories() {
		return array(
			self::BUSINESS,
			self::VALIDATION,
			self::INFRASTRUCTURE,
			self::SIDE_EFFECT,
			self::UNKNOWN,
		);
	}

	public static function dispositions() {
		return array(self::TRANSIENT, self::PERMANENT);
	}

	public static function assertCategory($category) {
		$category = strtolower(trim((string) $category));
		if (!in_array($category, self::categories(), true)) {
			throw new InvalidArgumentException('Unknown error category: ' . $category);
		}
		return $category;
	}

	public static function assertDisposition($disposition) {
		$disposition = strtolower(trim((string) $disposition));
		if (!in_array($disposition, self::dispositions(), true)) {
			throw new InvalidArgumentException('Unknown error disposition: ' . $disposition);
		}
		return $disposition;
	}
}

?>
