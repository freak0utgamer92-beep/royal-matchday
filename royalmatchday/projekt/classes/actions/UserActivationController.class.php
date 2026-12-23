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

class UserActivationController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$key = $parameters["key"];
		$userid = $parameters["userid"];

        $portal = new PublicWebsiteService($this->_db,$this->_websoccer);
        if ($portal->tableExists('public_site_activation')) {
            $pending = $portal->rows('SELECT digest,expires_at FROM public_site_activation WHERE user_id='.(int) $userid)[0] ?? null;
            if ($pending) {
                if (!preg_match('/^[0-9a-f]{64}$/D',(string)$key) || !hash_equals($pending['digest'],hash('sha256',$key))
                    || (int)$pending['expires_at']<time()) {
                    throw new RuntimeException('Dieser Aktivierungslink ist ungültig oder abgelaufen.');
                }
                $user = $portal->rows('SELECT id,nick,email FROM user WHERE status=2 AND id='.(int)$userid)[0] ?? null;
                if (!$user) throw new RuntimeException('Der Aktivierungslink wurde bereits verwendet.');
                $conn = $this->_db->connection;
                $conn->begin_transaction();
                try {
                    $activated = $portal->execute("UPDATE user SET status='1',schluessel=NULL WHERE id=? AND status='2'",[(int)$userid]);
                    if ($activated!==1) throw new RuntimeException('Der Aktivierungslink wurde bereits verwendet.');
                    $portal->execute("DELETE FROM public_site_activation WHERE user_id=?",[(int)$userid]);
                    $conn->commit();
                } catch (Throwable $e) {
                    $conn->rollback();
                    throw $e;
                }
                PluginMediator::dispatchEvent(new UserRegisteredEvent($this->_websoccer,$this->_db,$this->_i18n,
                    (int)$user['id'],$user['nick'],$user['email']));
                $this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Konto bestätigt',
                    'Du kannst dich jetzt anmelden.'));
                return 'login';
            }
        }
		$fromTable = "user";

		// get user
		$columns = "id";
		$wherePart = "schluessel = '%s' AND id = %d AND status = 2";
		$parameters = array($key, $userid);
		$result = $this->_db->querySelect($columns, $fromTable, $wherePart, $parameters);
		$userdata = $result->fetch_array();
		$result->free();

		if (!isset($userdata["id"])) {
			sleep(5);
			throw new Exception(getMessage("activate-user_user-not-found"));
		}

		// update user
		$columns = array("status" => 1);
		$whereCondition = "id = %d";
		$parameter = $userdata["id"];
		$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $parameter);

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("activate-user_message_title"),
				getMessage("activate-user_message_content")));

		return null;
	}

}

?>