<?php
class MediaCenterModel implements IModel {
	private $_db; private $_i18n; private $_websoccer;
	public function __construct($db,$i18n,$websoccer){$this->_db=$db;$this->_i18n=$i18n;$this->_websoccer=$websoccer;}
	public function renderView(){return (bool)getConfig('media_center_enabled',1);}
	public function getTemplateParameters(){
		MediaCenterDataService::ensureSchema($this->_db);
		$params = array();
		$trends = array();
		$user=$this->_websoccer->getUser();
		$userId=($user->id!==null)?(int)$user->id:0;
		$clubId=$userId>0?(int)$user->getClubId($this->_websoccer,$this->_db):0;
		$preferences=class_exists('MediaPreferenceService')?MediaPreferenceService::getPreferences($this->_db,$userId):array('scope_mode'=>'all');
		$filterOptions=class_exists('MediaPreferenceService')?MediaPreferenceService::getFilterOptions($this->_db,$preferences):array('countries'=>array(),'leagues'=>array(),'categories'=>array());
		$section=(string)($this->_websoccer->getRequestParameter('section')?:'overview');
		$allowed=array('overview','social','clubnews','leaguenews','newsrooms','journalists','articles','ticker','rumors','transfers','analyses','interviews','columns','statistics','history','transfer-center','magazine','reports','top','background');
		if(!in_array($section,$allowed,true))$section='overview';
		$type='';$category='';
		if($section==='rumors')$type='rumor';elseif($section==='transfers')$type='transfer';elseif($section==='analyses')$type='analysis';elseif($section==='interviews')$type='interview';elseif($section==='columns')$type='column';
		$requestedCategory=(string)($this->_websoccer->getRequestParameter('category')?:'');
		$allowedCategories=array('transfer','youth','matches','tactics','analysis','finance','trainer','interview');
		if(in_array($requestedCategory,$allowedCategories,true))$category=$requestedCategory;
		if ($section === 'reports') $category = 'matches';
		if ($section === 'transfer-center') $category = 'transfer';
		$articleId=(int)($this->_websoccer->getRequestParameter('article')?:0);
		if ($articleId > 0) $section = 'overview';
		if ($articleId < 1 && in_array($section, array('social', 'clubnews'), true)) {
			$params = (new SocialFeedModel($this->_db, $this->_i18n, $this->_websoccer))->getTemplateParameters();
			if ($section === 'social') {
				foreach ($params['sf_posts'] ?? array() as $post) {
					preg_match_all('/(?<![\pL\pN_])#[\pL\pN_]{1,60}/u', $post['text'], $tags);
					foreach (array_unique(array_map('mb_strtolower', $tags[0])) as $tag) {
						$trends[$tag] = ($trends[$tag] ?? 0) + 1;
					}
				}
				arsort($trends);
			}
			if ($userId > 0 && $section === 'social') {
				$params['sf_bookmarks_available'] = SocialFeedDataService::bookmarksAvailable($this->_db);
				$params['sf_saved_ids'] = SocialFeedDataService::savedPostIds($this->_db, $userId, array_column($params['sf_posts'] ?? array(), 'id'));
				$params['sf_bookmark_token'] = $_SESSION['rmd_media_bookmark_csrf'] ??= bin2hex(random_bytes(24));
			}
		}
		$competitions = $this->competitions();
		$competitionId = max(0, (int)$this->_websoccer->getRequestParameter('competition'));
		$competition = $competitions[$competitionId] ?? null;
		$cups = $this->cups();
		$cup = $cups[(int)$this->_websoccer->getRequestParameter('cup')] ?? null;
		$query = mb_substr(trim((string)$this->_websoccer->getRequestParameter('q')), 0, 100);
		$newsroomId=(int)($this->_websoccer->getRequestParameter('newsroom')?:0);
		$journalistId=(int)($this->_websoccer->getRequestParameter('journalist')?:0);
		$interviewId=(int)($this->_websoccer->getRequestParameter('interview_id')?:0);
		$interviewMode=(string)($this->_websoccer->getRequestParameter('interview_mode')?:'');
		$now=method_exists($this->_websoccer,'getNowAsTimestamp')?$this->_websoccer->getNowAsTimestamp():time();
		$selectedArticle=$articleId>0?MediaCenterDataService::getArticle($this->_db,$articleId):null;
		if($selectedArticle&&$userId>0&&MediaNewsroomService::ready($this->_db)) MediaNewsroomService::recordReader($this->_db,(int)$selectedArticle['journalist_id'],$userId,(int)getNowAsTimestamp());
		if ($articleId > 0 && !$selectedArticle) throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		$relatedArticles=$selectedArticle?MediaCenterDataService::getRelatedArticles($this->_db,$selectedArticle,5):array();
		if ($selectedArticle) {
			$selectedArticle = MediaCenterDataService::enrichArticleVisuals($this->_websoccer,$this->_db,$selectedArticle);
			$event = json_decode((string)($selectedArticle['event_data_json'] ?? ''), true) ?: [];
			if ($selectedArticle['category'] === 'matches' && !empty($event['match_id'])) {
				$selectedArticle['match_card'] = ClubNewsDataService::buildMatchBlockView($this->_websoccer,$this->_db,(int)$event['match_id']);
			}
		}
		foreach($relatedArticles as &$relatedArticle)$relatedArticle=MediaCenterDataService::enrichArticleVisuals($this->_websoccer,$this->_db,$relatedArticle);unset($relatedArticle);
		$country = mb_substr(trim((string)$this->_websoccer->getRequestParameter('country')), 0, 100);
		$period = (int)$this->_websoccer->getRequestParameter('period');
		$period = in_array($period, [7, 30], true) ? $period : 0;
		$since = $period ? $now - $period * 86400 : 0;
		$sort = $this->_websoccer->getRequestParameter('sort') === 'oldest' ? 'oldest' : 'newest';
		$competitionKind = (string)$this->_websoccer->getRequestParameter('competition_kind');
		$competitionKind = $section === 'leaguenews' && in_array($competitionKind, ['league', 'cup'], true) ? $competitionKind : '';
		$clubFilter = $section === 'clubnews' ? max(0, (int)$this->_websoccer->getRequestParameter('club_id')) : 0;
		$articles = $selectedArticle || in_array($section, ['clubnews','leaguenews','social','ticker','statistics'], true) ? []
			: MediaCenterDataService::getArticles($this->_db, 0, $type, $category, $newsroomId, $journalistId, ['since'=>$since]);
		$articles = array_values(array_filter($articles, static function ($article) use ($section, $competition, $cup, $country, $query, $competitions, $since) {
			if ((int)$article['published_at'] < $since) return false;
			if ($section === 'magazine' && !in_array($article['article_type'], ['analysis','column','interview'], true)
				&& !in_array($article['category'], ['youth','tactics','finance','background'], true)) return false;
			if ($section === 'background' && !in_array($article['category'], ['youth','tactics','finance','background'], true)) return false;
			$data = json_decode((string)($article['event_data_json'] ?? ''), true) ?: [];
			$league = $competitions[(int)($data['league_id'] ?? $data['liga_id'] ?? $data['target_league_id'] ?? 0)] ?? null;
			if ($competition && (int)($league['id'] ?? 0) !== (int)$competition['id']) return false;
			if ($cup && ($data['competition'] ?? $data['cup'] ?? '') !== $cup['name']) return false;
			if ($country !== '' && ($league['land'] ?? $data['country'] ?? '') !== $country) return false;
			return $query === '' || mb_stripos(implode(' ', [$article['title'], $article['subtitle'], $article['body'], $article['journalist_name'],
				$article['newsroom_name'], $data['player'] ?? '', $data['target_club'] ?? '', $data['source_club'] ?? '']), $query) !== false;
		}));
		if ($articleId < 1 && $newsroomId < 1 && $journalistId < 1 && !in_array($section, ['overview','articles','transfer-center'], true)) {
			$articles = MediaPreferenceService::filterItems($this->_db, $articles, $preferences, $userId, $clubId);
		}
		if ($sort === 'oldest') {
			$articles = array_reverse($articles);
		} elseif ($section === 'top') {
			$articles = MediaCenterDataService::rankHeadlines($articles);
		}
		$pageSize = 24;
		$page = max(1, (int)$this->_websoccer->getRequestParameter('p'));
		$pages = 0;
		if (in_array($section, ['top','history','rumors','transfers','magazine','analyses','columns','reports','background'], true)) {
			$pages = (int)ceil(count($articles) / $pageSize);
			$page = min($page, max(1, $pages));
			$articles = array_slice($articles, ($page - 1) * $pageSize, $pageSize);
		} elseif (!in_array($section, ['overview','articles','transfer-center'], true)) {
			$articles = array_slice($articles, 0, 40);
		}
		foreach (in_array($section, ['overview','articles','transfer-center'], true) ? [] : array_keys($articles) as $articleIndex) {
			$article = &$articles[$articleIndex];
			$article = MediaCenterDataService::enrichArticleVisuals($this->_websoccer, $this->_db, $article);
			$article['time_rel'] = SocialFeedDataService::formatRelativeTime($this->_i18n, $now, (int)$article['published_at']);
		}
		unset($article);
		$clubNews = [];
		$clubFilterOptions = [];
		if (!$selectedArticle && in_array($section, ['clubnews','overview','articles'], true)) {
			$clubNews = ClubNewsDataService::getLatestForHome($this->_websoccer, $this->_db, 0, false);
			if (!$selectedArticle && $section === 'clubnews') $clubNews = MediaPreferenceService::filterItems($this->_db, $clubNews, $preferences, $userId, $clubId);
			foreach ($clubNews as $item) $clubFilterOptions[$item['verein_id']] = $item;
			uasort($clubFilterOptions, static function ($a, $b) { return strnatcasecmp($a['verein_name'], $b['verein_name']); });
			$clubNews = array_values(array_filter($clubNews, static function ($item) use ($query, $since, $clubFilter, $competition, $cup, $country, $category) {
				if ($cup || ($competition && (int)$item['liga_id'] !== (int)$competition['id']) || ($country !== '' && $item['league_country'] !== $country)) return false;
				if ($category === 'transfer' && !in_array($item['category'], ['transfer','transfernews','transfer_news'], true)) return false;
				if ($category !== '' && $category !== 'transfer' && $item['category'] !== $category) return false;
				return (!$clubFilter || (int)$item['verein_id'] === $clubFilter) && $item['created_at'] >= $since
					&& ($query === '' || mb_stripos($item['title'].' '.$item['verein_name'], $query) !== false);
			}));
		}
		$leagueNews = [];
		if (!$selectedArticle && in_array($section, ['leaguenews','overview','articles'], true)) {
			$leagueNews = LeagueNewsDataService::getLatestForHomeWithLogos($this->_db, 0);
			if ($section === 'leaguenews') $leagueNews = MediaPreferenceService::filterItems($this->_db, $leagueNews, $preferences, $userId, $clubId);
			$leagueNews = array_values(array_filter($leagueNews, static function ($item) use ($query, $since, $country, $competition, $cup, $competitionKind) {
				if ($competition && (int)$item['liga_id'] !== (int)$competition['id']) return false;
				if ($cup && $item['cup_pokalname'] !== $cup['name']) return false;
				if ($country !== '' && $item['league_country'] !== $country) return false;
				if ($competitionKind === 'league' && $item['cup_pokalname']) return false;
				if ($competitionKind === 'cup' && !$item['cup_pokalname']) return false;
				return $item['created_at'] >= $since && ($query === '' || mb_stripos($item['title'].' '.$item['league_name'].' '.$item['cup_pokalname'], $query) !== false);
			}));
		}

		$stream=array();
		$mixed = !$selectedArticle && in_array($section, ['overview','articles','transfer-center'], true);
		$feedType = (string)$this->_websoccer->getRequestParameter('feed');
		$scope = (string)$this->_websoccer->getRequestParameter('scope');
		$lead = null;
		if ($mixed) {
			foreach ($articles as $row) $stream[] = MediaStreamService::entry('article', $row);
			foreach ($clubNews as $row) $stream[] = MediaStreamService::entry('club_article', $row);
			if ($category === '') foreach ($leagueNews as $row) $stream[] = MediaStreamService::entry('league_article', $row);

			$followed = $scope === 'following' && $userId > 0 ? SocialFeedDataService::getFollowedVereinIds($this->_db, $userId) : [];
			$ownLeagueId = $clubId > 0 && $scope === 'league'
				? (int)($this->_db->queryRows('SELECT liga_id FROM verein WHERE id='.$clubId)[0]['liga_id'] ?? 0) : 0;
			$clubLeagues = $ownLeagueId ? array_map('intval', array_column($this->_db->queryRows('SELECT id FROM verein WHERE liga_id='.$ownLeagueId), 'id')) : [];
			$matchesScope = static function (array $entry) use ($scope, $followed, $clubId, $ownLeagueId, $clubLeagues): bool {
				if (!in_array($scope, ['club','league','following'], true)) return true;
				$row = $entry['data'];
				$event = json_decode((string)($row['event_data_json'] ?? ''), true) ?: [];
				$clubs = array_map('intval', [$row['verein_id'] ?? 0, $row['subject_club_id'] ?? 0, $row['target_verein_id'] ?? 0, $event['target_club_id'] ?? 0, $event['home_club_id'] ?? 0, $event['guest_club_id'] ?? 0]);
				if ($scope === 'club') return $clubId > 0 && in_array($clubId, $clubs, true);
				if ($scope === 'following') return (bool)array_intersect($clubs, $followed);
				return $ownLeagueId > 0 && ((int)($row['liga_id'] ?? $event['league_id'] ?? 0) === $ownLeagueId || array_intersect($clubs, $clubLeagues));
			};
			$wantedKind = ['news'=>'article','clubs'=>'club_article','official'=>'league_article','social'=>'social_post'][$feedType] ?? '';
			if ($section !== 'transfer-center' && !$cup && in_array($feedType, ['', 'social', 'clubs', 'transfers'], true)) {
				$selectedClubIds = null;
				if ($competition || $country !== '') {
					$allowedLeagueIds = [];
					foreach ($competitions as $item) {
						if ($competition && (int)$item['id'] !== (int)$competition['id']) continue;
						if ($country !== '' && $item['land'] !== $country) continue;
						$allowedLeagueIds[] = (int)$item['id'];
					}
					$selectedClubIds = $allowedLeagueIds ? array_map('intval',array_column($this->_db->queryRows('SELECT id FROM verein WHERE liga_id IN ('.implode(',', $allowedLeagueIds).')'), 'id')) : [];
				}
				$seenPosts = 0;
				$neededPosts = min(500, $page) * $pageSize + 1;
				$onlyClubPosts = $section === 'articles' || $feedType === 'clubs';
				for ($offset = 0; $seenPosts < $neededPosts; $offset += 50) {
					$posts = SocialFeedDataService::getPosts($this->_websoccer, $this->_db, 50, $offset, $selectedClubIds, null, false, $query, [], [], $onlyClubPosts);
					foreach ($posts as $row) {
						if ((int)$row['created_at'] < $since) continue;
						if (($feedType === 'transfers' || $category === 'transfer') && empty($row['rumor_type'])) continue;
						if ($category !== '' && $category !== 'transfer') continue;
						if ($onlyClubPosts && !empty($row['source_club_news_id'])) continue;
						$entry = MediaStreamService::entry($onlyClubPosts ? 'club_post' : 'social_post', $row);
						if (!$matchesScope($entry)) continue;
						$stream[] = $entry;
						$seenPosts++;
					}
					if (count($posts) < 50) break;
				}
			}
			$stream = array_values(array_filter($stream, static function ($entry) use ($matchesScope, $wantedKind, $feedType) {
				if (!$matchesScope($entry)) return false;
				$row = $entry['data'];
				if ($wantedKind !== '' && $entry['kind'] !== $wantedKind) return $feedType === 'clubs' && $entry['kind'] === 'club_post';
				if ($feedType === 'transfers') return ($entry['kind'] === 'article' && ($row['category'] ?? '') === 'transfer')
					|| ($entry['kind'] === 'social_post' && ($row['author_type'] ?? '') === 'journalist' && !empty($row['rumor_type']));
				if ($feedType === 'matches') return ($row['category'] ?? '') === 'matches';
				return true;
			}));
			if ($scope === 'personal') {
				$allMixedEntries = $stream;
				$stream = MediaPreferenceService::filterItems($this->_db, array_column($stream, 'data'), $preferences, $userId, $clubId);
				// IDs are source-specific, so match the whole source row when retaining entries.
				$allowedRows = array_fill_keys(array_map('serialize', $stream), true);
				$stream = array_values(array_filter($allMixedEntries ?? [], static fn($entry) => isset($allowedRows[serialize($entry['data'])])));
			}
		}
		if($section==='social'){

			foreach(($params['sf_posts']??array()) as $post){
				$include=$category==='';
				if($category==='transfer')$include=(string)($post['rumor_type']??'')!=='';
				if($include)$stream[]=array('kind'=>'social_post','sort_ts'=>(int)$post['created_at'],'data'=>$post);
			}
		}elseif($section==='clubnews'){
			foreach($clubNews as $cn)$stream[]=array('kind'=>'club_article','sort_ts'=>(int)$cn['created_at'],'data'=>$cn);
			foreach (($params['sf_posts'] ?? []) as $post) {
				if (($post['author_type'] ?? 'club') !== 'club' || ($post['feed_category'] ?? '') !== 'club_news'
					|| ($post['source_club_news_id'] ?? 0) || ($clubFilter && (int)$post['verein_id'] !== $clubFilter)
					|| $post['created_at'] < $since) continue;
				$stream[] = ['kind'=>'club_post', 'sort_ts'=>(int)$post['created_at'], 'data'=>$post];
			}
		}elseif($section==='leaguenews'){
			foreach($leagueNews as $ln)$stream[]=array('kind'=>'league_article','sort_ts'=>(int)$ln['created_at'],'data'=>$ln);
		}
		usort($stream, [MediaStreamService::class, 'compareNewest']);
		if(class_exists('MediaStreamService'))$stream=MediaStreamService::deduplicate($stream);
		if ($mixed || in_array($section, ['clubnews','leaguenews'], true)) {
			if ($sort === 'oldest') $stream = array_reverse($stream);
			if ($mixed && $section === 'overview' && $page === 1 && !$feedType && !$scope && !$query && !$competition && !$cup && !$country && $sort !== 'oldest') {
				foreach (array_slice($stream, 0, $pageSize, true) as $index => $candidate) {
					if (!in_array($candidate['kind'], ['article','club_article'], true)) continue;
					if ($candidate['kind'] === 'club_article' && !ClubNewsDataService::getHeroImageUrlForNews($this->_websoccer,$this->_db,(int)$candidate['data']['id'])) continue;
					$lead = $candidate;
					unset($stream[$index]);
					break;
				}
			}
			$pages = (int)ceil((count($stream) + ($lead ? 1 : 0)) / $pageSize);
			$page = min($page, max(1, $pages));
			$stream = array_slice($stream, ($page - 1) * $pageSize, $lead ? $pageSize - 1 : $pageSize);
			if ($lead) $stream[] = $lead;
			foreach ($stream as &$entry) {
				if ($entry['kind'] === 'league_article') {
					$entry['data']['hero_image'] = LeagueNewsDataService::getHeroImageUrl($this->_websoccer,$this->_db,(int)$entry['data']['id']);
				} elseif ($entry['kind'] === 'club_article') {
					$entry['data'] = MediaStreamService::clubPreview($this->_websoccer, $this->_db, $entry['data']);
				} elseif ($entry['kind'] === 'article') {
					$entry['data'] = MediaCenterDataService::enrichArticleVisuals($this->_websoccer, $this->_db, $entry['data']);
				}
				$entry['data']['time_rel'] = SocialFeedDataService::formatRelativeTime($this->_i18n, $now, $entry['sort_ts']);
			}
			unset($entry);
			if ($lead) $lead = array_pop($stream);
		} elseif ($section === 'overview') {
			foreach ($clubNews as &$item) {
				$item['hero_image'] = ClubNewsDataService::getHeroImageUrlForNews($this->_websoccer, $this->_db, (int)$item['id']);
			}
			unset($item);
		}
		$pageQuery = http_build_query(array_filter([
			'section'=>$section, 'q'=>$query, 'competition'=>$competition['id'] ?? 0, 'cup'=>$cup['id'] ?? 0, 'country'=>$country,
			'category'=>$requestedCategory, 'period'=>$period, 'sort'=>$sort, 'club_id'=>$clubFilter, 'competition_kind'=>$competitionKind, 'feed'=>$feedType, 'scope'=>$scope
		]), '', '&', PHP_QUERY_RFC3986);

		$legacySection = ($selectedArticle && $selectedArticle['article_type'] === 'interview')
			|| !in_array($section, array('overview','articles','top','history','clubnews','leaguenews','transfer-center','rumors','transfers','ticker','magazine','analyses','columns','reports','social','background'), true);
		$ticker = !$selectedArticle && in_array($section, ['overview','transfer-center','ticker'], true) ? MediaCenterDataService::getTicker($this->_db,60) : [];
		$topics = $section === 'overview' && !$articles && !$selectedArticle ? MediaCenterDataService::getTopTopics($this->_db,20) : [];
		if(class_exists('MediaPreferenceService')){
			$ticker=MediaPreferenceService::filterItems($this->_db,$ticker,$preferences,$userId,$clubId);
			$topics=MediaPreferenceService::filterItems($this->_db,$topics,$preferences,$userId,$clubId);
		}
		$ticker=array_slice($ticker,0,30);$topics=array_slice($topics,0,5);

		$interviewCanCreate=false;$interviewLeagues=array();$interviewCandidates=array();$interviewDashboard=array();$interviewIncoming=array();$interviewRequest=null;
		if($section==='interviews'&&$userId>0&&class_exists('MediaInterviewService')){
			MediaInterviewService::ensureSchema($this->_db);MediaInterviewService::expireAndRemind($this->_websoccer,$this->_db);
			$interviewCanCreate=MediaInterviewService::canCreate($this->_db,$userId);
			if($interviewCanCreate){$interviewLeagues=MediaInterviewService::getLeaderLeagues($this->_db,$userId);$interviewCandidates=MediaInterviewService::getCandidates($this->_db,$userId);$interviewDashboard=MediaInterviewService::getDashboard($this->_db,$userId);}
			$interviewIncoming=MediaInterviewService::getIncoming($this->_db,$userId);
			if($interviewId>0){$candidateRequest=MediaInterviewService::getRequest($this->_db,$interviewId);if($candidateRequest&&((int)$candidateRequest['requester_user_id']===$userId||(int)$candidateRequest['recipient_user_id']===$userId)){$interviewRequest=$candidateRequest;if($interviewMode==='respond'&&(int)$candidateRequest['recipient_user_id']===$userId){MediaInterviewService::markOpened($this->_db,$userId,$interviewId);$interviewRequest=MediaInterviewService::getRequest($this->_db,$interviewId);}}}
		}
		$directory=null;$directoryFilter=[];$qualityHistory=[];$careerHistory=[];
		if (in_array($section,['newsrooms','journalists'],true) && MediaNewsroomService::ready($this->_db)) {
			foreach(['country','type','search','sort','page'] as $field) $directoryFilter[$field]=(string)($this->_websoccer->getRequestParameter('directory_'.$field)??'');
			$directory=MediaNewsroomService::directory($this->_db,$section==='journalists'||$newsroomId>0,$directoryFilter,$newsroomId);
			if($journalistId>0) {
				$qualityHistory=$this->_db->queryRows('SELECT assessment,old_score,new_score,reviewed_at FROM media_journalist_quality WHERE journalist_id='.$journalistId.' ORDER BY reviewed_at DESC LIMIT 20');
				$careerHistory=$this->_db->queryRows('SELECT C.changed_at,O.name old_room,N.name new_room FROM media_journalist_career C JOIN media_newsroom O ON O.id=C.old_newsroom JOIN media_newsroom N ON N.id=C.new_newsroom WHERE C.journalist_id='.$journalistId.' ORDER BY C.changed_at DESC LIMIT 20');
			}
		}
		$authorStream = [];
		if ($directory && ($journalistId > 0 || $newsroomId > 0)) {
			$posts = SocialFeedDataService::getPosts($this->_websoccer, $this->_db, 5, 0, null, null, false, '', [
				'journalist'=>$journalistId, 'newsroom'=>$newsroomId
			]);
			foreach ($posts as $post) {
				$post['time_rel'] = SocialFeedDataService::formatRelativeTime($this->_i18n, $now, (int)$post['created_at']);
				$authorStream[] = ['kind'=>'social_post', 'data'=>$post, 'sort_ts'=>(int)$post['created_at']];
			}
		}
		$completedTransfers = [];
		if (!$selectedArticle && in_array($section, ['transfer-center','transfers'], true)) {
			$completedTransfers = TransfermarketFeedService::getFeedTransfers($this->_websoccer,$this->_db,[
				'keyword'=>$query, 'country'=>$country, 'league_id'=>(int)($competition['id'] ?? 0),
				'season_start'=>$since, 'season_end'=>$now
			],0,12);
		}
		$params=array_merge($params,array(
			'media_completed_transfers'=>$completedTransfers,'media_author_stream'=>$authorStream,'media_directory'=>$directory,'media_directory_filter'=>$directoryFilter,'media_quality_history'=>$qualityHistory,'media_career_history'=>$careerHistory,
			'media_section'=>$section,'media_page'=>$page,'media_pages'=>$pages,'media_page_query'=>$pageQuery,
			'media_period'=>$period,'media_sort'=>$sort,'media_competition_kind'=>$competitionKind,'media_club_filter'=>$clubFilter,'media_club_filter_options'=>$clubFilterOptions,'media_category'=>$category,'media_stream'=>$stream,'media_trends'=>array_slice($trends,0,7,true),
			'media_competitions'=>$competitions,'media_competition'=>$competition,'media_query'=>$query,'media_country'=>$country,
			'media_country_flag'=>ClubCenterService::countryFlag($country),'media_cups'=>$cups,'media_cup'=>$cup,
			'media_story'=>MediaCenterDataService::getPublishedStory($this->_db, (string)($selectedArticle['story_key'] ?? ($section==='transfer-center' ? ($articles[0]['story_key'] ?? '') : ''))),
			'media_articles'=>$articles,'media_mixed'=>$mixed,'media_lead'=>$lead,'media_feed_type'=>$feedType,'media_scope'=>$scope,'media_own_club'=>$clubId,
			'media_article'=>$selectedArticle,'media_related_articles'=>$relatedArticles,
			'media_newsrooms'=>$legacySection ? MediaCenterDataService::getNewsrooms($this->_db) : array(),
			'media_newsroom'=>$newsroomId>0?MediaCenterDataService::getNewsroom($this->_db,$newsroomId):null,
			'media_journalists'=>$legacySection ? MediaCenterDataService::getJournalists($this->_db,100,$newsroomId) : array(),
			'media_journalist'=>$journalistId>0?MediaCenterDataService::getJournalist($this->_db,$journalistId):null,
			'media_ticker'=>$ticker,
			'media_topics'=>$topics,'media_club_news'=>$clubNews,
			'media_preferences'=>$preferences,'media_filter_options'=>$filterOptions,'media_user_id'=>$userId,'media_league_news'=>$leagueNews,
			'media_interview_id'=>$interviewId,'media_interview_mode'=>$interviewMode,'media_interview_can_create'=>$interviewCanCreate,'media_interview_leagues'=>$interviewLeagues,'media_interview_candidates'=>$interviewCandidates,'media_interview_dashboard'=>$interviewDashboard,'media_interview_incoming'=>$interviewIncoming,'media_interview_request'=>$interviewRequest
		));
		return $params;
	}

	private function competitions(): array {
		$visibility = $this->_db->queryRows("SHOW COLUMNS FROM liga LIKE 'visibility_mode'");
		$condition = $visibility ? ' WHERE '.LeagueVisibilityService::searchLeagueWhere($this->_websoccer) : '';
		$rows = $this->_db->queryRows('SELECT id,name,land,logo FROM liga L' . $condition . ' ORDER BY land,name,id');
		$competitions = array();
		foreach ($rows as $row) {
			$row['mark'] = ClubCenterService::asset('uploads/league', $row['logo'])
				?: ClubCenterService::countryFlag($row['land']);
			$row['flag'] = ClubCenterService::countryFlag($row['land']);
			$competitions[(int)$row['id']] = $row;
		}
		return $competitions;
	}

	private function cups(): array {
		$visibility = LeagueVisibilityService::isAdminUser($this->_websoccer) ? '' : " AND COALESCE(archived,'0')='0'";
		$rows = $this->_db->queryRows("SELECT id,name,logo FROM cup WHERE name<>''$visibility ORDER BY name,id");
		$cups = array();
		foreach ($rows as $row) {
			$row['mark'] = ClubCenterService::asset('uploads/cup', $row['logo'])
				?: ClubCenterService::competitionLogo($this->_db, $row['name']);
			$cups[(int)$row['id']] = $row;
		}
		return $cups;
	}
}
?>
