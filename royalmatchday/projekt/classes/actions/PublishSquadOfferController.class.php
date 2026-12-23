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
 *  You should have received a copy of the GNU Lesser General Public License
 *  along with OpenWebSoccer-Sim.
 *  If not, see <http://www.gnu.org/licenses/>.
 *
 ******************************************************/

class PublishSquadOfferController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	private static function offerTypeLabel($type) {
		$t = (int) $type;
		if ($t === SquadForumDataService::OFFER_SALE_ONLY) {
			return 'Nur Verkauf';
		}
		if ($t === SquadForumDataService::OFFER_LOAN_ONLY) {
			return 'Nur Leihe';
		}
		if ($t === SquadForumDataService::OFFER_UNSELLABLE) {
			return 'Unverkäuflich';
		}
		if ($t === SquadForumDataService::OFFER_SWAP_ONLY) {
			return 'Tausch möglich';
		}
		return 'Verkauf & Leihe';
	}

	private static function posGroupKey($position) {
		// Sorting buckets requested by user: TW LV IV RV DM/ZM LM LA OM RM RA ST
		$pos = strtoupper((string) $position);
		$map = array(
			'T' => 10,
			'TW' => 10,
			'LV' => 20,
			'IV' => 30,
			'RV' => 40,
			'DM' => 50,
			'ZM' => 55,
			'LM' => 60,
			'LA' => 65,
			'OM' => 70,
			'RM' => 80,
			'RA' => 85,
			'ST' => 90,
			'MS' => 90
		);
		return isset($map[$pos]) ? $map[$pos] : 999;
	}

	private static function squadSection(array $player) {
		$pos = strtoupper(trim((string) ($player['position_main'] ?? '')));
		if (in_array($pos, array('T', 'TW', 'GK'))) return 'Tor';
		if (in_array($pos, array('LV', 'IV', 'RV', 'LWB', 'RWB'))) return 'Abwehr';
		if (in_array($pos, array('DM', 'ZM', 'LM', 'RM', 'OM'))) return 'Mittelfeld';
		if (in_array($pos, array('LA', 'RA', 'ST', 'MS', 'HS', 'LF', 'RF'))) return 'Sturm';
		$base = strtolower((string) ($player['position'] ?? ''));
		if (in_array($base, array('t', 'tw', 'goaly', 'goalkeeper', 'torwart'))) return 'Tor';
		if (in_array($base, array('defense', 'defence', 'abwehr'))) return 'Abwehr';
		if (in_array($base, array('midfield', 'mittelfeld'))) return 'Mittelfeld';
		return 'Sturm';
	}

	private static function plainCell($content) {
		$text = strip_tags((string) $content);
		$text = str_replace(array("\r", "\n", "\t"), ' ', $text);
		return trim($text);
	}

	private static function htmlEscape($content) {
		return htmlspecialchars((string) $content, ENT_QUOTES, 'UTF-8');
	}

	private static function formatMarketValue($mv) {
		if (is_numeric($mv)) {
			return MarketValuePresentationService::format($mv, '');
		}
		$digits = preg_replace('/[^\d]/', '', (string) $mv);
		if ($digits !== '') {
			return MarketValuePresentationService::format($digits, '');
		}
		return self::plainCell($mv);
	}

	private static function detectWebsoccerBaseUrl() {
		// Build a stable absolute base URL without requiring a specific config key.
		$isHttps = (
			(!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
			|| (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
		);
		$scheme = $isHttps ? 'https' : 'http';
		$host = isset($_SERVER['HTTP_HOST']) ? trim((string) $_SERVER['HTTP_HOST']) : '';
		if ($host === '') {
			return '';
		}
		return $scheme . '://' . $host;
	}

	private static function buildForumThreadMessage(WebSoccer $websoccer, DbConnection $db, array $club, array $players, array $offerTypes, array $offerTerms, array $options) {
		$showMarketvalue = !empty($options['show_marketvalue']);
		$showAttributes = !empty($options['show_attributes']);
		$showStrength = !empty($options['show_strength']);
		$showAge = !empty($options['show_age']);
		$showContract = !empty($options['show_contract']);


		$clubName = isset($club['team_name']) ? (string) $club['team_name'] : '';
		$leagueName = isset($club['team_league_name']) ? (string) $club['team_league_name'] : '';

		$user = $websoccer->getUser();
		$manager = ($user && isset($user->username)) ? (string) $user->username : '';
		$offeredPlayers = array_values(array_filter($players, function ($player) use ($offerTypes) {
			$pid = (int) ($player['id'] ?? 0);
			$type = isset($offerTypes[$pid]) ? (int) $offerTypes[$pid] : SquadForumDataService::OFFER_ALL;
			return $type !== SquadForumDataService::OFFER_UNSELLABLE;
		}));
		$squadSize = count($offeredPlayers);

		// Semantic, image-free HTML remains readable when the forum strips styling.
		$html = '';
		$html .= '<p><strong>Kader | ' . self::htmlEscape($clubName) . '</strong></p>';
		$html .= '<p>';
		$meta = array();
		if ($leagueName !== '') {
			$meta[] = '<strong>LIGA:</strong> ' . self::htmlEscape($leagueName);
		}
		if ($manager !== '') {
			$meta[] = '<strong>MANAGER:</strong> ' . self::htmlEscape($manager);
		}
		$meta[] = '<strong>KADERGRÖSSE:</strong> ' . (int) $squadSize;
		$html .= implode(' &nbsp;&middot;&nbsp; ', $meta);
		$html .= '</p>';

		$sortedPlayers = $offeredPlayers;
		if (!empty($options['sort_positions'])) {
			usort($sortedPlayers, function ($a, $b) {
				$posa = isset($a['position_main']) && $a['position_main'] !== '' ? strtoupper((string) $a['position_main']) : strtoupper((string) ($a['position'] ?? ''));
				$posb = isset($b['position_main']) && $b['position_main'] !== '' ? strtoupper((string) $b['position_main']) : strtoupper((string) ($b['position'] ?? ''));
				$ka = PublishSquadOfferController::posGroupKey($posa);
				$kb = PublishSquadOfferController::posGroupKey($posb);
				if ($ka !== $kb) {
					return ($ka < $kb) ? -1 : 1;
				}
				$sa = isset($a['strength']) ? (float) $a['strength'] : 0;
				$sb = isset($b['strength']) ? (float) $b['strength'] : 0;
				if ($sa !== $sb) {
					return ($sa > $sb) ? -1 : 1;
				}
				$na = (string) ($a['lastname'] ?? '');
				$nb = (string) ($b['lastname'] ?? '');
				return strcmp($na, $nb);
			});
		}

		$tdh = 'padding:10px 12px;vertical-align:top;text-align:left;overflow-wrap:anywhere';
		$html .= '<table style="width:100%;border-collapse:collapse;margin:12px 0;table-layout:auto">';
		$html .= '<thead><tr><th style="' . $tdh . '">Spieler</th><th style="' . $tdh . '">Werte</th><th style="' . $tdh . '">Status</th></tr></thead><tbody>';
		$sections = array('Tor' => array(), 'Abwehr' => array(), 'Mittelfeld' => array(), 'Sturm' => array());
		foreach ($sortedPlayers as $player) $sections[self::squadSection($player)][] = $player;
		foreach ($sections as $section => $sectionPlayers) {
			if (!$sectionPlayers) continue;
			$html .= '<tr><th colspan="3" style="' . $tdh . '"><strong>' . $section . ' (' . count($sectionPlayers) . ')</strong></th></tr>';
		foreach ($sectionPlayers as $p) {
			$pid = (int) ($p['id'] ?? 0);
			$pos = !empty($p['position_main']) ? $p['position_main'] : ($p['position'] ?? '');
			$name = !empty($p['pseudonym']) ? $p['pseudonym'] : trim(($p['firstname'] ?? '') . ' ' . ($p['lastname'] ?? ''));
			$playerUrl = self::detectWebsoccerBaseUrl() . '/?page=player&id=' . $pid;
			$identity = array(self::htmlEscape(self::plainCell($pos)));
			$secondaryPositions = array();
			foreach (array('position_second', 'position_third') as $positionKey) {
				$secondary = strtoupper(self::plainCell($p[$positionKey] ?? ''));
				if ($secondary !== '' && $secondary !== strtoupper(self::plainCell($pos)) && !in_array($secondary, $secondaryPositions, true)) {
					$secondaryPositions[] = $secondary;
				}
			}
			if ($secondaryPositions) $identity[] = 'Nebenpos.: ' . self::htmlEscape(implode(', ', $secondaryPositions));
			if ($showAge) $identity[] = (int) ($p['age'] ?? 0) . ' Jahre';
			$values = array();
			if ($showStrength) $values[] = 'Stärke: <strong>' . PlayerRatingService::format((float) ($p['strength'] ?? 0)) . '</strong>';
			if ($showMarketvalue) $values[] = 'MW: ' . self::htmlEscape(self::formatMarketValue($p['marketvalue'] ?? ''));
			if ($showAttributes) {
				$values[] = 'OFF ' . (int) ($p['attr_off'] ?? 0) . ' · DEF ' . (int) ($p['attr_def'] ?? 0);
				$values[] = 'PAS ' . (int) ($p['attr_pas'] ?? 0) . ' · TEM ' . (int) ($p['attr_tem'] ?? 0);
			}
			$type = isset($offerTypes[$pid]) ? (int) $offerTypes[$pid] : SquadForumDataService::OFFER_ALL;
			$status = '<strong>' . self::htmlEscape(self::offerTypeLabel($type)) . '</strong>';
			$terms = isset($offerTerms[$pid]) && is_array($offerTerms[$pid]) ? $offerTerms[$pid] : array();
			$askingPrice = max(0, (int) ($terms['asking_price'] ?? 0));
			$loanSeasons = (int) ($terms['loan_seasons'] ?? 0);
			if (($type === SquadForumDataService::OFFER_ALL || $type === SquadForumDataService::OFFER_SALE_ONLY) && $askingPrice > 0) {
				$status .= '<br>Wunschsumme: ' . self::htmlEscape(MarketValuePresentationService::format($askingPrice));
			}
			if (($type === SquadForumDataService::OFFER_ALL || $type === SquadForumDataService::OFFER_LOAN_ONLY) && in_array($loanSeasons, array(1, 2), true)) {
				$status .= '<br>Leihdauer: ' . $loanSeasons . ($loanSeasons === 1 ? ' Saison' : ' Saisons');
			}
			if ($showContract) {
				$seasons = (int) ($p['contract_matches'] ?? 0);
				$status .= '<br>Vertrag: ' . $seasons . ($seasons === 1 ? ' Saison' : ' Saisons');
			}
			$html .= '<tr><td style="' . $tdh . '"><strong><a href="' . self::htmlEscape($playerUrl) . '">' . self::htmlEscape(self::plainCell($name)) . '</a></strong><br>' . implode(' · ', $identity) . '</td>';
			$html .= '<td style="' . $tdh . '">' . ($values ? implode('<br>', $values) : '–') . '</td>';
			$html .= '<td style="' . $tdh . '">' . $status . '</td></tr>';
		}
		}
		if (!$sortedPlayers) $html .= '<tr><td colspan="3">Aktuell werden keine Spieler angeboten.</td></tr>';
		$html .= '</tbody></table>';

		$html .= '<p><small>Thread zuletzt aktualisiert: ' . self::htmlEscape(date('d.m.Y H:i')) . '</small></p>';
		return $html;
	}

	public function executeAction($parameters) {
		try {
			SquadForumDataService::ensureSchema($this->_db);

			$user = $this->_websoccer->getUser();
			$clubId = $user->getClubId($this->_websoccer, $this->_db);

			$club = TeamsDataService::getTeamById($this->_websoccer, $this->_db, $clubId);
			$playersByPos = PlayersDataService::getPlayersOfTeamByPosition($this->_websoccer, $this->_db, $clubId);
			$players = array();
			foreach ($playersByPos as $pos => $list) {
				foreach ($list as $p) {
					$players[] = $p;
				}
			}

			// Persist offer types from POST (optional).
			$postOfferTypes = isset($_POST['offerType']) && is_array($_POST['offerType']) ? $_POST['offerType'] : array();
			$validPlayerIds = array();
			foreach ($players as $player) $validPlayerIds[(int) ($player['id'] ?? 0)] = true;
			$postOfferTypes = array_filter($postOfferTypes, function ($type, $pid) use ($validPlayerIds) {
				return isset($validPlayerIds[(int) $pid]);
			}, ARRAY_FILTER_USE_BOTH);
			SquadForumDataService::saveOfferTypes($this->_db, $clubId, $postOfferTypes);
			$postAskingPrices = isset($_POST['askingPrice']) && is_array($_POST['askingPrice']) ? $_POST['askingPrice'] : array();
			$postLoanSeasons = isset($_POST['loanSeasons']) && is_array($_POST['loanSeasons']) ? $_POST['loanSeasons'] : array();
			SquadForumDataService::saveOfferTerms($this->_db, $clubId, $postAskingPrices, $postLoanSeasons, $validPlayerIds);

			$offerTypes = SquadForumDataService::getOfferTypes($this->_db, $clubId);
			$offerTerms = SquadForumDataService::getOfferTerms($this->_db, $clubId);
			$threadInfo = SquadForumDataService::getTeamThreadInfo($this->_db, $clubId);

			$options = array(
				'overwrite' => !empty($parameters['overwrite']),
				'sort_positions' => !empty($parameters['sort_positions']),
				'show_marketvalue' => !empty($parameters['show_marketvalue']),
				'show_attributes' => !empty($parameters['show_attributes']),
				'show_strength' => !empty($parameters['show_strength']),
				'show_age' => !empty($parameters['show_age']),
				'show_contract' => !empty($parameters['show_contract']),
				'show_picture' => !empty($parameters['show_picture'])
			);

			if (empty($_POST['publish_forum'])) {
				$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'Kaderangebote wurden gespeichert.', ''));
				return 'squad-offer';
			}

			$boardId = (int) getConfig('woltlab_forum_board_id');
			if ($boardId <= 0 || $boardId === 11) $boardId = 12;
			$clubName = isset($club['team_name']) ? (string) $club['team_name'] : '';
			$title = $clubName . ' – Kaderangebote';

			$message = self::buildForumThreadMessage($this->_websoccer, $this->_db, $club, $players, $offerTypes, $offerTerms, $options);
			$payloadHash = hash('sha256', $title . "\n" . $message);

			$threadId = $threadInfo && isset($threadInfo['thread_id']) ? (int) $threadInfo['thread_id'] : null;
			$payload = array(
				'boardId' => $boardId,
				'threadId' => $threadId,
				'title' => $title,
				'message' => $message,
				'overwrite' => !empty($options['overwrite'])
			);

			$result = WoltLabForumBridgeService::publishSquadThread($payload);
			if (!empty($result['ok'])) {
				$newThreadId = isset($result['threadId']) ? (int) $result['threadId'] : $threadId;
				if ((int) $newThreadId <= 0) {
					throw new Exception('Forum-Endpoint meldet Erfolg, aber ohne gültige Thread-ID.');
				}
				SquadForumDataService::setTeamThreadInfo($this->_db, $clubId, $newThreadId, $payloadHash);

				$url = isset($result['url']) ? (string) $result['url'] : '';
				$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'Kader wurde im Forum veröffentlicht/aktualisiert.', $url));
			} else {
				$httpCode = isset($result['httpCode']) ? (int) $result['httpCode'] : 0;
				$err = isset($result['error']) ? (string) $result['error'] : 'Unbekannter Fehler beim Forum-Update.';
				if ($httpCode) {
					$err .= ' (HTTP ' . $httpCode . ')';
				}
				$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR, 'Forum-Update fehlgeschlagen: ' . $err, ''));
			}
		} catch (\Throwable $e) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR, 'Forum-Update fehlgeschlagen: ' . $e->getMessage(), ''));
		}

		// Always go back to the page so the user never sees a blank response.
		return "squad-offer";
	}
}

?>

