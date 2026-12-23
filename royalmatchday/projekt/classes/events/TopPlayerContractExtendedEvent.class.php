<?php

/**
 * Event triggered when a top player (strength >= 80) extends his contract.
 * Intended as a trigger for future in-game magazine/news features.
 */
class TopPlayerContractExtendedEvent extends AbstractEvent {
	/**
	 * @var int
	 */
	public $playerId;

	/**
	 * @var int
	 */
	public $teamId;

	/**
	 * @var int
	 */
	public $strength;

	/**
	 * @var int
	 */
	public $seasons;

	/**
	 * @var int
	 */
	public $salaryPerSeason;

	public function __construct(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $playerId, $teamId, $strength, $seasons, $salaryPerSeason) {
		parent::__construct($websoccer, $db, $i18n);
		$this->playerId = (int) $playerId;
		$this->teamId = (int) $teamId;
		$this->strength = (int) $strength;
		$this->seasons = (int) $seasons;
		$this->salaryPerSeason = (int) $salaryPerSeason;
	}
}

?>
