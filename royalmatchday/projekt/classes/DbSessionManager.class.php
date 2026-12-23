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
 * Provides data base backed user sessions.
 *
 * @author Ingo Hofmann
 */
class DbSessionManager implements SessionHandlerInterface {

	private $_db;
	private $_websoccer;

	/**
	 * Creates new session manager.
	 *
	 * @param DbConnection $db Database connection
	 * @param WebSoccer $websoccer Application context.
	 */
	function __construct(DbConnection $db, WebSoccer $websoccer) {
		$this->_db = $db;
		$this->_websoccer = $websoccer;
	}

	private function _ensureDbConnection() {
		try {
			if (!isset($this->_db->connection) || !$this->_db->connection) {
				$this->_db->connect(getConfig('db_host'), getConfig('db_user'), getConfig('db_passwort'), getConfig('db_name'));
				return;
			}
			// mysqli::ping() is deprecated on newer PHP versions.
			// Use a tiny probe query to validate connection health.
			$ok = @($this->_db->connection->query('SELECT 1') !== false);
			if (!$ok) {
				$this->_db->connect(getConfig('db_host'), getConfig('db_user'), getConfig('db_passwort'), getConfig('db_name'));
			}
		} catch (\Throwable $e) {
			// last resort: try reconnect once
			try {
				$this->_db->connect(getConfig('db_host'), getConfig('db_user'), getConfig('db_passwort'), getConfig('db_name'));
			} catch (\Throwable $e2) {
				// ignore
			}
		}
	}

	/**
	 * Unrelevant for DB based session management.
	 * Just override file based management.
	 *
	 * @param string $save_path
	 * @param string $session_name
	 * @return boolean TRUE
	 */
	public function open($save_path, $session_name): bool {
		return true;
	}

	/**
	 * Irrelevant for DB based session management.
	 *
	 * @return boolean TRUE
	 */
	public function close(): bool {
		return true;
	}

	/**
	 * Destroy user session.
	 *
	 * @param string $sessionId session ID.
	 * @return boolean TRUE
	 */
	public function destroy($sessionId): bool {
		$this->_ensureDbConnection();
		$fromTable = 'session';
		$whereCondition = 'session_id = \'%s\'';

		$this->_db->queryDelete($fromTable, $whereCondition, $sessionId);
		return true;
	}

	/**
	 * Get data from session.
	 *
	 * @param string $sessionId session id
	 * @return string data
	 */
	public function read($sessionId): string|false {
		$this->_ensureDbConnection();
		$columns = 'expires, session_data';
		$fromTable = 'session';
		$whereCondition = 'session_id = \'%s\'';

		$data = ''; // PHP 7 expects a string as return value, NULL is not valid

		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $sessionId);
		if ($result->num_rows > 0) {

			$row = $result->fetch_array();

			// check whether expired
			if ($row['expires'] < getNowAsTimestamp()) {
				$this->destroy($sessionId);
			} else {
				$data = $row['session_data'];
				if ($data == null) {
					$data = '';
				}
			}

		}

		$result->free();
		return $data;
	}

	/**
	 * Check if session id exists.
	 *
	 * @param string $sessionId session id
	 * @return string data
	 */
	public function validate_sid($key) {
		$this->_ensureDbConnection();
		$columns = 'expires';
		$fromTable = 'session';
		$whereCondition = 'session_id = \'%s\'';

		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $key);
		if ($result->num_rows > 0) {

			$row = $result->fetch_array();
			// check whether expired
			if ($row['expires'] < getNowAsTimestamp()) {
				$this->destroy($key);
			} else {
				$result->free();
				return true;
			}

		}

		$result->free();
		return false;
	}

	/**
	 * Write data to session.
	 *
	 * @param string $sessionId session ID
	 * @param string $data data
	 */
	public function write($sessionId, $data): bool {
		try {
			$this->_ensureDbConnection();
			$lifetime = (int)getConfig('session_lifetime');
			$expiry = getNowAsTimestamp() + $lifetime;

			$fromTable = 'session';
			$dataStr = (string) $data;

			// either insert or update
			if ($this->validate_sid($sessionId)) {
				$whereCondition = 'session_id = \'%s\'';
				// PHP 8.x often writes empty data at request shutdown. Preserve the
				// existing payload in that case and only extend its lifetime.
				$columns = array('expires' => (string) $expiry);
				if (strlen($dataStr) > 0) {
					$columns['session_data'] = $dataStr;
				}
				$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $sessionId);
			} else {
				$columns = array(
					'session_data' => $dataStr,
					'expires' => (string) $expiry,
					'session_id' => $sessionId,
				);
				$this->_db->queryInsert($columns, $fromTable, array('session_data'));
			}
			return true;
		} catch (Throwable $e) {
			// Session handlers run during shutdown. Let PHP report a failed write
			// without replacing an otherwise valid page with an uncaught fatal.
			@error_log('[session-write] ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * Garbage collection.
	 *
	 * @return boolean TRUE
	 */
	public function gc($maxlifetime): int|false {
		$this->_deleteExpiredSessions();
		// PHP 8.1+ expects int|false. Keep compatibility without strict signature typing.
		return 1;
	}

	private function _deleteExpiredSessions() {
		$fromTable = 'session';
		$whereCondition = 'expires < %d';

		$this->_db->queryDelete($fromTable, $whereCondition,getNowAsTimestamp());
	}
}
?>
