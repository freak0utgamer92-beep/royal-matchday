<?php
/******************************************************
 *
 *  This file is part of OpenWebSoccer-Sim.
 *
 *  OpenWebSoccer-Sim is free software: you can redistribute it
 *  and/or modify it under the terms of the
 *  GNU Lesser General Public License
 *  as published by the Free Software Foundation, either version 3 of
 *  the License, or any later version.
 *
 *  OpenWebSoccer-Sim is distributed in the hope that it will be
 *  useful, but WITHOUT ANY WARRANTY; without even the implied
 *  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *  See the GNU Lesser General Public License for more details.
 *
 *  You should have received a copy of the GNU Lesser General Public
 *  License along with OpenWebSoccer-Sim.
 *  If not, see <http://www.gnu.org/licenses/>.
 *
 ******************************************************/


class UploadStadiumPictureController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		SaveStadiumCenterController::requirePost();
        $clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if (!$clubId) {
			throw new Exception("requires team");
		}

		$stadium = StadiumsDataService::getStadiumByTeamId($this->_websoccer, $this->_db, $clubId);
		$stadiumId = (int) ($stadium ? ($stadium['stadium_id'] ?? 0) : 0);
		if ($stadiumId < 1) {
			throw new Exception("requires stadium");
		}

		$maxKb = (int) getConfig("upload_stadium_picture_max_size", 2048);
		$maxBytes = max(1, $maxKb) * 1024;

		if (!isset($_FILES["picture"])) {
			throw new Exception(getMessage("stadium_picture_err_notprovided"));
		}

		$file = $_FILES['picture'];
        if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            throw new RuntimeException(getMessage('stadium_picture_err_failed'));
        }
        if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
            throw new RuntimeException(getMessage('stadium_picture_err_illegalfilesize'));
        }
        $size = @getimagesize($file['tmp_name']);
        $extension = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'][$size['mime'] ?? ''] ?? null;
        if (!$extension || $size[0] * $size[1] > 25000000) {
            throw new RuntimeException(getMessage('stadium_picture_err_illegalfiletype'));
        }

        $dir = UPLOAD_FOLDER . "stadium";
		if (!is_dir($dir)) {
			@mkdir($dir, 0775, true);
		}

		$name = "manager-" . $stadiumId . "-" . bin2hex(random_bytes(12)) . "." . $extension;
		$uploaded = @move_uploaded_file($_FILES["picture"]["tmp_name"], $dir . "/" . $name);
		if (!$uploaded) {
			throw new Exception(getMessage("stadium_picture_err_failed"));
		}

		$connection = $this->_db->connection;
        try {
            $connection->begin_transaction();
            $connection->query("INSERT IGNORE INTO stadium_center_layout(stadium_id) VALUES ($stadiumId)");
            $result = $this->_db->querySelect('image,revision','stadium_center_layout','stadium_id=%d FOR UPDATE',[$stadiumId]);
            $old = $result->fetch_assoc();
            $result->free();
            $this->_db->queryUpdate(['image'=>$name,'revision'=>(int)$old['revision']+1],'stadium_center_layout','stadium_id=%d',[$stadiumId]);
            $connection->commit();
        } catch (Throwable $error) {
            $connection->rollback();
            @unlink($dir . '/' . $name);
            throw $error;
        }
        if (preg_match('/^manager-[0-9]+-[a-f0-9]{24}\.(jpg|png|gif|webp)$/D',(string)$old['image'])) {
            @unlink($dir . '/' . $old['image']);
        }

        $this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("stadium_picture_success"), ""));
		return "stadium";
	}
}

?>

