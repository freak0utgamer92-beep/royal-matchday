<?php

final class BuildingStatus {
	const PLANNED = 'planned';
	const QUEUED = 'queued';
	const RUNNING = 'running';
	const COMPLETED = 'completed';
	const CANCELLED = 'cancelled';
	const FAILED = 'failed';

	public static function all() {
		return array(self::PLANNED, self::QUEUED, self::RUNNING, self::COMPLETED, self::CANCELLED, self::FAILED);
	}

	public static function assertValid($status) {
		$status = (string) $status;
		if (!in_array($status, self::all(), true)) {
			throw new InvalidArgumentException('Ungültiger Baustatus: ' . $status);
		}
		return $status;
	}
}

?>
