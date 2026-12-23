<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Converts manual admin payment amount (EUR) and books it to club finances.
 */
class PremiumPaymentConverter implements IConverter {
	private $_i18n;
	private $_websoccer;

	public function __construct($i18n, $websoccer) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function toHtml($value) {
		return $this->toText($value);
	}

	public function toText($value) {
		return $value;
	}

	public function toDbValue($value) {
		self::ensureSchema(DbConnection::getInstance());
		$amountEur = $this->normalizeAmount($value);
		if ($amountEur == 0.0) {
			throw new Exception('Illegal amount: ' . $value);
		}
		$amountEurInt = (int) round($amountEur);
		if ($amountEurInt == 0) {
			throw new Exception('Illegal amount: ' . $value);
		}
		// clamp magnitude
		if ($amountEurInt > 2000000000) {
			$amountEurInt = 2000000000;
		} elseif ($amountEurInt < -2000000000) {
			$amountEurInt = -2000000000;
		}

		if (isset($_POST['verein_id']) && (int) $_POST['verein_id'] > 0) {
			$clubId = (int) $_POST['verein_id'];
			$db = DbConnection::getInstance();
			$reason = trim((string) ($_POST['note'] ?? ''));
			if ($reason === '') {
				$reason = 'Sonderzahlung';
			}
			$sender = 'match_salarypayment_sender';
			$bookedReason = ($amountEurInt < 0 ? 'Abbuchung: ' : 'Sonderzahlung: ') . $reason;

			$this->insertClubTransaction($db, $clubId, $sender, $bookedReason, (int) $amountEurInt);
			// Budget delta can be negative (admin can debit money)
			$this->increaseClubBudget($db, $clubId, (int) $amountEurInt);
		}

		return $amountEurInt;
	}

	private function normalizeAmount($value) {
		$v = trim((string) $value);
		$v = str_replace(' ', '', $v);
		$v = str_replace('.', '', $v);
		$v = str_replace(',', '.', $v);
		if (!preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/', $v)) {
			return 0.0;
		}
		return (float) $v;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
			return;
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM premiumpayment LIKE 'note'");
		$row = $res ? $res->fetch_array() : null;
		if ($res && method_exists($res, 'free')) {
			$res->free();
		}
		if (!$row) {
			@$db->connection->query("ALTER TABLE premiumpayment ADD COLUMN note VARCHAR(200) DEFAULT NULL");
		}
		$res2 = @$db->connection->query("SHOW COLUMNS FROM premiumpayment LIKE 'verein_id'");
		$row2 = $res2 ? $res2->fetch_array() : null;
		if ($res2 && method_exists($res2, 'free')) {
			$res2->free();
		}
		if (!$row2) {
			@$db->connection->query("ALTER TABLE premiumpayment ADD COLUMN verein_id INT(10) DEFAULT NULL");
		}
		@$db->connection->query("ALTER TABLE `premiumpayment` MODIFY COLUMN `amount` BIGINT(20) DEFAULT NULL");
	}

	private function insertClubTransaction(DbConnection $db, $clubId, $sender, $reason, $amount) {
		$db->queryInsert(
			array(
				'verein_id' => (string) (int) $clubId,
				'absender' => (string) $sender,
				'betrag' => (string) (int) $amount,
				'datum' => (string) getNowAsTimestamp(),
				'verwendung' => (string) $reason
			),
			'konto'
		);
	}

	private function increaseClubBudget(DbConnection $db, $clubId, $amount) {
		$result = $db->querySelect('finanz_budget', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result && method_exists($result, 'free')) {
			$result->free();
		}
		$current = (int) ($row['finanz_budget'] ?? 0);
		$db->queryUpdate(array('finanz_budget' => (string) ($current + (int) $amount)), 'verein', 'id = %d', (int) $clubId);
	}
}

?>
