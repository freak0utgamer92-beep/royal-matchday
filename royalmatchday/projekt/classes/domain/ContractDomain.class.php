<?php

final class ContractDomain extends DomainEntity {
	public static function forPlayer($playerId, $clubId, $seasons, $salary, array $bonuses = array()) {
		$seasons = (int) $seasons;
		if ($seasons < 1) {
			throw new InvalidArgumentException('Contract requires at least one season.');
		}
		return new self(self::positiveId($playerId, 'Contract player'), array(
			'club_id' => self::positiveId($clubId, 'Contract club'),
			'seasons' => $seasons,
			'salary' => self::nonNegativeInt($salary, 'Contract salary'),
			'bonuses' => $bonuses
		));
	}

	public function totalFixedCost() {
		return (int) $this->value('salary', 0) * (int) $this->value('seasons', 0);
	}
}

?>
