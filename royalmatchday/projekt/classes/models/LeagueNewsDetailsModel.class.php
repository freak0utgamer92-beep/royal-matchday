<?php
class LeagueNewsDetailsModel implements IModel {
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
		LeagueNewsDataService::ensureSchema($this->_db);
		LeagueNewsDataService::pullFlashMessage($this->_websoccer);
		$ctx = $this->_websoccer->getContextParameters();
        if (isset($ctx['ln_editor_preview'])) return $ctx['ln_editor_preview'];
        $testKey=$this->_websoccer->getRequestParameter('matchday_test');
        if (is_string($testKey) && $testKey!=='') {
            $user=$this->_websoccer->getUser();
            $test=$user->isAdmin()?(MatchdayReportDemo::sessionReports((int)$user->id)[$testKey]??null):null;
            if (!$test) throw new AccessDeniedException(getMessage('error_access_denied'));
            header('Cache-Control: private, no-store');
            header('X-Robots-Tag: noindex, nofollow');
            return ['ln_article'=>['title'=>$test['title']?:'Fiktiver Spieltagsbericht'],'ln_test_report'=>true,
                'ln_report_html'=>MatchdayReportDemo::renderSaved($this->_websoccer,$test),'suppress_global_sidebar'=>true];
        }
		$id = isset($ctx['ln_news_detail_id']) ? (int) $ctx['ln_news_detail_id'] : 0;
		if ($id < 1) {
			if (isset($_GET['id']) && is_scalar($_GET['id'])) {
				$id = (int) $_GET['id'];
			} elseif (isset($_REQUEST['id']) && is_scalar($_REQUEST['id'])) {
				$id = (int) $_REQUEST['id'];
			}
		}
		if ($id < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$row = LeagueNewsDataService::getNewsById($this->_db, $id);
        if (!$row) {
            $draft=LeagueNewsDataService::getNewsByIdIncludingUnpublished($this->_db,$id);
            if ($draft && LeagueNewsDataService::userCanEditNews($this->_db,$this->_websoccer,$draft)) $row=$draft+['draft'=>true];
        }
		if (!$row) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$league = LeagueDataService::getLeagueById($this->_websoccer, $this->_db, (int) $row['liga_id']);
		$rAuth = $this->_db->querySelect('nick', '`user`', 'id = %d', (int) $row['author_user_id'], 1);
		$au = $rAuth->fetch_array();
		$rAuth->free();

		$blockRows = LeagueNewsDataService::getBlocksForNews($this->_db, $id);
		$blocks = LeagueNewsDataService::decodeBlocksFromRows($this->_websoccer, $this->_db, $blockRows);
		if (class_exists('CompetitionAutoNewsService')) {
			$blocks = CompetitionAutoNewsService::augmentCupNewsBlocksWithMatchesFromLog($this->_websoccer, $this->_db, $id, $row, $blocks);
			$blocks = CompetitionAutoNewsService::appendCupFollowupDrawBlocksForView($this->_websoccer, $this->_db, $id, $row, $blocks);
		}

		$canEdit = LeagueNewsDataService::userCanEditNews($this->_db, $this->_websoccer, $row);

		foreach ($row as $k => $v) {
			if (is_string($v)) {
				$row[$k] = LeagueNewsDataService::utf8SafeForView($v);
			}
		}
		$blocks = LeagueNewsDataService::utf8SafeForView($blocks);
		$authorNick = $au ? LeagueNewsDataService::utf8SafeForView((string) $au['nick']) : '';

		$competitionLabel = trim((string) ($row['cup_pokalname'] ?? ''));
		if ($competitionLabel === '' && isset($league['league_name'])) {
			$competitionLabel = (string) $league['league_name'];
		}
		$competitionLabel = LeagueNewsDataService::utf8SafeForView($competitionLabel);
		$awardBundle = null;
		$phaseKey = (string) ($row['matchday_phase'] ?? '');
		if (class_exists('HallOfFameService') && strpos($phaseKey, 'hof|') === 0) {
			$parts = explode('|', $phaseKey);
			if (count($parts) >= 5) {
				$awardBundle = HallOfFameService::buildAwardNewsBundle($this->_websoccer, $this->_db,
					(int) $parts[2], (int) $parts[3], (string) $parts[1], (string) $parts[4]);
			}
		}
		if ($awardBundle === null && class_exists('HallOfFameService')) {
			$legacyBody = '';
			foreach ($blocks as $legacyBlock) {
				if ((string) ($legacyBlock['type'] ?? '') === LeagueNewsDataService::BLK_TEXT) {
					$legacyBody .= ' ' . (string) ($legacyBlock['content']['body'] ?? '');
				}
			}
			$awardBundle = HallOfFameService::buildLegacyAwardNewsBundle($this->_websoccer, $this->_db,
				(string) ($row['title'] ?? ''), $legacyBody, (int) $row['liga_id']);
		}

        if (!$awardBundle && MatchdayReport::isMatchday($row['category'])) {
            $report=MatchdayReport::render($this->_websoccer,$this->_db,$row,$blocks);
            if ($report!=='') return ['ln_article'=>$row,'ln_report_html'=>$report,'ln_can_edit'=>$canEdit,'suppress_global_sidebar'=>true];
        }

		$lnStandings = array();
		$lnStandingsCaption = '';
		$lnMatchdayContext = array('metrics' => array(), 'next_matchday' => 0, 'next_matches' => array());
		$lnMatchday = 0;
		$lnSeasonId = 0;
		$cat = (string) ($row['category'] ?? '');
		$cupName = trim((string) ($row['cup_pokalname'] ?? ''));
		if ($cupName === ''
			&& ($cat === LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU || $cat === LeagueNewsDataService::CAT_SPIELTAG_BERICHT)) {
			$mdCtx = LeagueNewsDataService::inferLeagueSeasonMatchdayFromMatchBlocks($this->_db, $blocks);
			if ($mdCtx !== null) {
				$lnSeasonId = (int) $mdCtx['season_id'];
				$lnMatchday = (int) $mdCtx['matchday'];
				$mode = ($cat === LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU) ? 'preview' : 'review';
				$lnStandings = LeagueNewsDataService::getLeagueNewsMatchdayStandings(
					$this->_websoccer,
					$this->_db,
					(int) $row['liga_id'],
					(int) $mdCtx['season_id'],
					(int) $mdCtx['matchday'],
					$mode
				);
				$md = (int) $mdCtx['matchday'];
				if (count($lnStandings) > 0 && $md > 0) {
					if ($cat === LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU) {
						$lnStandingsCaption = $this->_i18n->getMessage('league_news_standings_caption_preview', $md);
					} else {
						$lnStandingsCaption = $this->_i18n->getMessage('league_news_standings_caption_review', $md);
					}
				}
				$lnMatchdayContext = LeagueNewsDataService::getMatchdayArticleContext($this->_websoccer, $this->_db, (int) $row['liga_id'], $lnSeasonId, $lnMatchday, $mode === 'review');
			}
		}

		$rankByTeam = array();
		foreach ($lnStandings as $standingRow) $rankByTeam[(int) $standingRow['team_id']] = (int) $standingRow['rank'];
		foreach ($blocks as &$block) {
			if ((string) ($block['type'] ?? '') !== LeagueNewsDataService::BLK_MATCH || !isset($block['content']) || !is_array($block['content'])) continue;
			$hid = (int) ($block['content']['home_team_id'] ?? 0); $aid = (int) ($block['content']['away_team_id'] ?? 0);
			$block['content']['home_rank'] = isset($rankByTeam[$hid]) ? $rankByTeam[$hid] : 0;
			$block['content']['away_rank'] = isset($rankByTeam[$aid]) ? $rankByTeam[$aid] : 0;
		}
		unset($block);

		$leader = array();
		$lr = $this->_db->querySelect('L.league_leader_user_id,U.nick,V.id AS team_id,V.name AS team_name,V.bild AS team_logo', 'liga AS L LEFT JOIN user AS U ON U.id=L.league_leader_user_id LEFT JOIN verein AS V ON V.user_id=L.league_leader_user_id AND V.status=1', 'L.id = %d', (int) $row['liga_id'], 1);
		$lrow = $lr->fetch_array(); $lr->free();
		if ($lrow && (int) ($lrow['league_leader_user_id'] ?? 0) > 0) {
			$leader = array(
				'user_id' => (int) $lrow['league_leader_user_id'],
				'nick' => LeagueNewsDataService::utf8SafeForView((string) ($lrow['nick'] ?? '')),
				'team_id' => (int) ($lrow['team_id'] ?? 0),
				'team_name' => LeagueNewsDataService::utf8SafeForView((string) ($lrow['team_name'] ?? '')),
				'team_logo_url' => LeagueNewsDataService::getClubPictureUrl($this->_websoccer, (string) ($lrow['team_logo'] ?? '')),
			);
		}
		$heroImage = LeagueNewsDataService::getHeroImageUrl($this->_websoccer, $this->_db, $id);
		if ($heroImage === '') {
			$contextRoot = rtrim((string) $this->_websoccer->getConfig('context_root'), '/');
			if (trim((string) ($row['cup_pokalname'] ?? '')) !== '') {
				$heroImage = $contextRoot . '/img/nationalcup-themes/dfb-pokal-bg.jpg';
			} elseif ($cat === LeagueNewsDataService::CAT_SPIELTAG_BERICHT) {
				$heroImage = $contextRoot . '/img/match-pitch-reference.png';
			} else {
				$heroImage = $contextRoot . '/img/assets/stadium/asset_stadium_default_medium_night.webp';
			}
		}

		return array(
			'ln_article' => $row,
			'ln_article_datetime_formatted' => $this->_websoccer->getFormattedDatetime((int) $row['created_at'], $this->_i18n),
			'ln_league' => $league,
			'ln_competition_label' => $competitionLabel,
			'ln_author_nick' => $authorNick,
			'ln_blocks' => $blocks,
			'ln_can_edit' => $canEdit,
            'ln_edit_token'=>$canEdit?LeagueNewsDataService::editToken():'',
			'ln_standings' => $lnStandings,
			'ln_standings_caption' => $lnStandingsCaption,
			'ln_matchday_context' => $lnMatchdayContext,
			'ln_matchday' => $lnMatchday,
			'ln_season_id' => $lnSeasonId,
			'ln_leader' => $leader,
			'ln_is_review' => ($cat === LeagueNewsDataService::CAT_SPIELTAG_BERICHT),
			'ln_award_bundle' => $awardBundle,
			'ln_hero_image' => $heroImage,
			'suppress_global_sidebar' => $awardBundle !== null,
		);
	}
}
