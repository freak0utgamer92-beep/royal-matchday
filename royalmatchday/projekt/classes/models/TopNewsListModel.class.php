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
define("NUMBER_OF_TOP_NEWS", 5);

/**
 * @author Ingo Hofmann
 */
class TopNewsListModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		$fromTable = "news N";

		// select
		$columns = "id, titel, datum";
		$whereCondition = "N.status = 1".FmtvService::drawNewsVisibilitySql($this->_db,'N')." ORDER BY N.datum DESC";
		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition, array(), NUMBER_OF_TOP_NEWS);

		$articles = array();
		while ($article = $result->fetch_array()) {
			$title = (string) $article['titel'];
			$articles[] = array(
				'id' => $article['id'],
				'title' => $title,
				'date' => getFormattedDate($article['datum']),
				'badge' => self::_inferNewsBadge($title),
			);
		}
		$result->free();

		return array('topnews' => $articles);
	}

	/**
	 * @param string $title
	 * @return string important|update|info
	 */
	private static function _inferNewsBadge($title) {
		$t = mb_strtolower((string) $title, 'UTF-8');
		if (preg_match('/wartung|wichtig|kritisch|dringend|achtung|sicherheit/', $t)) {
			return 'important';
		}
		if (preg_match('/update|neu|feature|regel|saison|patch|version/', $t)) {
			return 'update';
		}
		return 'info';
	}
}


?>
