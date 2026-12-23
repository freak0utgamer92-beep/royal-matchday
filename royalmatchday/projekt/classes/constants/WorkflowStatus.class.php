<?php

/**
 * Shared status labels for jobs, imports, competitions and admin workflows.
 *
 * This is intentionally small and conservative. Existing domain-specific
 * states can keep their tables, but new code should not invent free strings
 * for the basic lifecycle again.
 */
final class WorkflowStatus {
	const DRAFT = 'draft';
	const PLANNED = 'planned';
	const PENDING = 'pending';
	const PROCESSING = 'processing';
	const RUNNING = 'running';
	const ACTIVE = 'active';
	const IDLE = 'idle';
	const SUCCESS = 'success';
	const COMPLETED = 'completed';
	const FAILED = 'failed';
	const CANCELLED = 'cancelled';
	const ARCHIVED = 'archived';

	public static function lifecycle() {
		return array(
			self::DRAFT,
			self::PLANNED,
			self::PENDING,
			self::PROCESSING,
			self::RUNNING,
			self::ACTIVE,
			self::IDLE,
			self::SUCCESS,
			self::COMPLETED,
			self::FAILED,
			self::CANCELLED,
			self::ARCHIVED,
		);
	}

	public static function isFinal($status) {
		return in_array((string) $status, array(self::SUCCESS, self::COMPLETED, self::FAILED, self::CANCELLED, self::ARCHIVED), true);
	}

	public static function isOpen($status) {
		return !self::isFinal($status);
	}
}

?>
