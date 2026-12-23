<?php
class SocialFeedModel implements IModel {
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
		SocialFeedDataService::ensureSchema($this->_db);
		SocialFeedDataService::pullFlash($this->_websoccer);

		$buildFeedQs = function ($includeFollowingTab, $clubFilterId, $searchQuery) {
			$parts = array();
			if ($includeFollowingTab) {
				$parts[] = 'tab=following';
			}
			if ($clubFilterId !== NULL && (int) $clubFilterId > 0) {
				$parts[] = 'club_id=' . (int) $clubFilterId;
			}
			$sq = trim((string) $searchQuery);
			if (strlen($sq)) {
				$parts[] = 'q=' . rawurlencode($sq);
			}
			return implode('&', $parts);
		};

		$ctx = $this->_websoccer->getContextParameters();
		$postId = 0;
		if (isset($ctx['sf_post_id'])) {
			$postId = (int) $ctx['sf_post_id'];
		}
		if ($postId < 1) {
			$p = $this->_websoccer->getRequestParameter('post');
			if ($p !== NULL && is_numeric($p)) {
				$postId = (int) $p;
			}
		}

		$tab = $this->_websoccer->getRequestParameter('tab');
		$tabFollowing = ($tab === 'following');

		$clubFilterId = NULL;
		$clubQ = $this->_websoccer->getRequestParameter('club_id');
		if ($clubQ !== NULL && is_numeric($clubQ)) {
			$clubFilterId = (int) $clubQ;
		}

		$searchQuery = mb_substr(trim((string)$this->_websoccer->getRequestParameter('q')), 0, 100);

		$userObj = $this->_websoccer->getUser();
		$userId = ($userObj->id !== NULL) ? (int) $userObj->id : 0;
		$clubId = ($userId > 0) ? (int) $userObj->getClubId($this->_websoccer, $this->_db) : 0;
		$canPostAsClub = $userId > 0 && $clubId > 0 && SocialFeedDataService::userManagesClub($this->_db, $userId, $clubId);
		$mediaPreferences = class_exists('MediaPreferenceService')
			? MediaPreferenceService::getPreferences($this->_db, $userId)
			: array('scope_mode' => 'all');

		$nationalTeamId = 0;
		if ($userId > 0 && class_exists('NationalteamsDataService')) {
			$nt = NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, 'first');
			$nationalTeamId = $nt ? (int) $nt : 0;
		}
		$canPostAsNationalTeam = $userId > 0 && $nationalTeamId > 0 && SocialFeedDataService::userManagesVerein($this->_db, $userId, $nationalTeamId);

		$actorOptions = array();
		if ($canPostAsClub) {
			$actorOptions[] = array('id' => $clubId, 'label' => $this->_i18n->getMessage('social_feed_actor_club'), 'name' => '');
		}
		if ($canPostAsNationalTeam) {
			$actorOptions[] = array('id' => $nationalTeamId, 'label' => $this->_i18n->getMessage('social_feed_actor_nationalteam'), 'name' => '');
		}
		// Namen auflösen (verein.name), damit Dropdown sprechend ist.
		foreach ($actorOptions as &$ao) {
			$r = $this->_db->querySelect('name', 'verein', 'id = %d', (int) $ao['id'], 1);
			$row = $r->fetch_array();
			$r->free();
			$ao['name'] = $row ? (string) ($row['name'] ?? '') : '';
		}
		unset($ao);

		$clubNewsForFeed = array();
		if ($canPostAsClub && class_exists('ClubNewsDataService')) {
			ClubNewsDataService::ensureSchema($this->_db);
			$clubNewsForFeed = ClubNewsDataService::getRecentForClubComposer($this->_db, $clubId, 15);
			$clubNewsForFeed = SocialFeedDataService::utf8Safe($clubNewsForFeed);
		}

		$vereinFilter = NULL;
		if ($tabFollowing && $userId > 0) {
			$vereinFilter = SocialFeedDataService::getFollowedVereinIds($this->_db, $userId);
		}

		$now = $this->_websoccer->getNowAsTimestamp();

		if ($postId > 0) {
			$post = SocialFeedDataService::getPostForView($this->_websoccer, $this->_db, $postId);
			if (!$post) {
				throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
			}
			$post['time_rel'] = SocialFeedDataService::formatRelativeTime($this->_i18n, $now, (int) $post['created_at']);
			$comments = SocialFeedDataService::getCommentsWithReplies($this->_websoccer, $this->_db, $postId);
			foreach ($comments as &$c) {
				$c['time_rel'] = SocialFeedDataService::formatRelativeTime($this->_i18n, $now, (int) $c['created_at']);
				if (!empty($c['reply'])) {
					$c['reply']['time_rel'] = SocialFeedDataService::formatRelativeTime($this->_i18n, $now, (int) $c['reply']['created_at']);
				}
			}
			unset($c);

			$isAdmin = $userObj->isAdmin();
			$postClubId = (int) $post['verein_id'];
			$clubOwnsPost = $canPostAsClub && $clubId === $postClubId;

			return array(
				'sf_view' => 'thread',
				'sf_post' => SocialFeedDataService::utf8Safe($post),
				'sf_comments' => SocialFeedDataService::utf8Safe($comments),
				'sf_can_post' => ($canPostAsClub || $canPostAsNationalTeam),
				'sf_club_id' => $clubId,
				'sf_nationalteam_id' => $nationalTeamId,
				'sf_actor_options' => SocialFeedDataService::utf8Safe($actorOptions),
				'sf_user_id' => $userId,
				'sf_is_admin' => $isAdmin,
				'sf_club_owns_post' => $clubOwnsPost,
				'sf_comment_banned' => $userId > 0 && SocialFeedDataService::userIsCommentBanned($this->_db, $userId),
				'sf_tab_following' => $tabFollowing,
				'sf_search_q' => SocialFeedDataService::utf8Safe($searchQuery),
				'sf_club_filter_id' => $clubFilterId,
				'sf_search_clubs' => SocialFeedDataService::utf8Safe(SocialFeedDataService::searchVereine($this->_db, $searchQuery, 25)),
				'sf_feed_qs_all' => $buildFeedQs(FALSE, $clubFilterId, $searchQuery),
				'sf_feed_qs_follow' => $buildFeedQs(TRUE, $clubFilterId, $searchQuery),
				'sf_club_news_articles' => $clubNewsForFeed,
			);
		}

		$offset = 0;
		$pno = $this->_websoccer->getRequestParameter('p');
		if ($pno !== NULL && is_numeric($pno) && (int) $pno > 1) {
			$offset = ((int) $pno - 1) * 20;
		}

		$savedOnly = $tab === 'saved' && $userId > 0;
		$textQuery = in_array($this->_websoccer->getRequestParameter('section'), ['social','clubnews'], true) ? $searchQuery : '';
		$feedPreferences = !$tabFollowing && !$savedOnly && $clubFilterId === null ? $mediaPreferences : [];
		$posts = SocialFeedDataService::getPosts($this->_websoccer, $this->_db, 21, $offset, $vereinFilter, $clubFilterId, $savedOnly, $textQuery, [], $feedPreferences);
		$hasMorePosts = count($posts) > 20;
		$posts = array_slice($posts, 0, 20);
		foreach ($posts as &$p) {
			$p['time_rel'] = SocialFeedDataService::formatRelativeTime($this->_i18n, $now, (int) $p['created_at']);
		}
		unset($p);

		return array(
			'sf_view' => 'list',
			'sf_posts' => SocialFeedDataService::utf8Safe($posts),
			'sf_has_more_posts' => $hasMorePosts,
			'sf_can_post' => ($canPostAsClub || $canPostAsNationalTeam),
			'sf_club_id' => $clubId,
			'sf_nationalteam_id' => $nationalTeamId,
			'sf_actor_options' => SocialFeedDataService::utf8Safe($actorOptions),
			'sf_user_id' => $userId,
			'sf_is_admin' => $userObj->isAdmin(),
			'sf_tab_following' => $tabFollowing,
			'sf_search_q' => SocialFeedDataService::utf8Safe($searchQuery),
			'sf_club_filter_id' => $clubFilterId,
			'sf_search_clubs' => SocialFeedDataService::utf8Safe(SocialFeedDataService::searchVereine($this->_db, $searchQuery, 25)),
			'sf_page' => max(1, (int) ($pno ?: 1)),
			'sf_tab_saved' => $savedOnly,
			'sf_feed_qs_all' => $buildFeedQs(FALSE, $clubFilterId, $searchQuery),
			'sf_feed_qs_follow' => $buildFeedQs(TRUE, $clubFilterId, $searchQuery),
			'sf_club_news_articles' => $clubNewsForFeed,
			'media_preferences' => $mediaPreferences,
		);
	}
}
