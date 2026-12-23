<?php
class HomeSocialFeedModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return true;
	}

	public function getTemplateParameters() {
		$socialHomePosts = array();
		$clubNewsHomeItems = array();
		$socialHomeUserId = 0;
		if (class_exists('SocialFeedDataService')) {
			SocialFeedDataService::ensureSchema($this->_db);
			if ($this->_websoccer->getUser()->id !== null) {
				$socialHomeUserId = (int) $this->_websoccer->getUser()->id;
			}
			$socialHomePosts = SocialFeedDataService::getPosts($this->_websoccer, $this->_db, 50, 0, null, null);
			if ($socialHomeUserId > 0 && class_exists('MediaPreferenceService')) {
				$homeClubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
				$homePrefs = MediaPreferenceService::getPreferences($this->_db, $socialHomeUserId);
				$socialHomePosts = MediaPreferenceService::filterItems($this->_db, $socialHomePosts, $homePrefs, $socialHomeUserId, $homeClubId);
			}
			$socialHomePosts = $this->selectHomeFeedPosts($socialHomePosts, 5);
			$now = $this->_websoccer->getNowAsTimestamp();
			foreach ($socialHomePosts as &$sp) {
				$sp['time_rel'] = SocialFeedDataService::formatRelativeTime($this->_i18n, $now, (int) $sp['created_at']);
			}
			unset($sp);
			$socialHomePosts = SocialFeedDataService::utf8Safe($socialHomePosts);
		}
		if (class_exists('ClubNewsDataService')) {
			ClubNewsDataService::ensureSchema($this->_db);
			$clubNewsHomeItems = ClubNewsDataService::getLatestForHome($this->_websoccer, $this->_db, 5);
			$now = $this->_websoccer->getNowAsTimestamp();
			foreach ($clubNewsHomeItems as &$clubNews) {
				$clubNews = MediaStreamService::clubPreview($this->_websoccer, $this->_db, $clubNews);
				$clubNews['time_rel'] = class_exists('SocialFeedDataService')
					? SocialFeedDataService::formatRelativeTime($this->_i18n, $now, (int) ($clubNews['created_at'] ?? 0))
					: date('d.m.Y H:i', (int) ($clubNews['created_at'] ?? 0));
			}
			unset($clubNews);
		}
		return array(
			'socialHomePosts' => $socialHomePosts,
			'clubNewsHomeItems' => $clubNewsHomeItems,
			'socialHomeUserId' => $socialHomeUserId,
		);
	}

	/**
	 * The home card should be a mixed overview, not a wall of transfer rumors.
	 * Keep at most two journalist rumors and only one rumor per player.
	 */
	private function selectHomeFeedPosts(array $posts, $limit) {
		$selected = array();
		$rumorCount = 0;
		$rumoredPlayers = array();
		foreach ($posts as $post) {
			$isRumor = (($post['author_type'] ?? '') === 'journalist') && trim((string) ($post['rumor_type'] ?? '')) !== '';
			$playerId = (int) ($post['player_id'] ?? 0);
			if ($isRumor && ($rumorCount >= 2 || ($playerId > 0 && isset($rumoredPlayers[$playerId])))) {
				continue;
			}
			$selected[] = $post;
			if ($isRumor) {
				$rumorCount++;
				if ($playerId > 0) {
					$rumoredPlayers[$playerId] = true;
				}
			}
			if (count($selected) >= (int) $limit) {
				break;
			}
		}
		return $selected;
	}
}
