<?php
class LeagueNewsEditModel implements IModel {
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
		$user = $this->_websoccer->getUser();
		if ($user->id == NULL) {
			throw new Exception(getMessage('error_access_denied'));
		}

		$newsId = (int) $this->_websoccer->getRequestParameter('newsid');
		$ligaParam = $this->_websoccer->getRequestParameter('liga');
		if ($ligaParam === NULL) {
			$ligaParam = $this->_websoccer->getRequestParameter('liga_id');
		}
		$ligaId = (int) $ligaParam;

		$led = LeagueNewsDataService::getLedLeaguesForUser($this->_db, (int) $user->id);
		$admin = $user->isAdmin();
        if ($this->_websoccer->getRequestParameter('matchday_test')==='1') {
            if (!$admin) throw new AccessDeniedException(getMessage('error_access_denied'));
            header('Cache-Control: private, no-store');
            header('X-Robots-Tag: noindex, nofollow');
            $editorId=(int)$user->id;
            $editorToken=LeagueNewsDataService::editToken();
            $editorCanWrite=true;
            $showNewsActions=true;
            $editorWebsite=$this->_websoccer;
            $editorUrl=$editorWebsite->getInternalUrl('league-news-edit','matchday_test=1');
            ob_start();
            require BASE_FOLDER.'/content/matchday-test-editor.php';
            return ['ln_test_editor'=>ob_get_clean()];
        }
		if (!$admin && !count($led)) {
			throw new Exception(getMessage('error_access_denied'));
		}

		$leagueOptions = $admin ? $this->_allLeagues() : $led;

		$row = NULL;
		$blocksPayload = array();
		$heroImageFile = '';
		$heroImageUrl = '';
		if ($newsId > 0) {
			$row = LeagueNewsDataService::getNewsByIdIncludingUnpublished($this->_db, $newsId);
			if (!$row || !LeagueNewsDataService::userCanEditNews($this->_db, $this->_websoccer, $row)) {
				throw new Exception(getMessage('error_access_denied'));
			}
			$ligaId = (int) $row['liga_id'];
			$br = LeagueNewsDataService::getBlocksForNews($this->_db, $newsId);
			foreach ($br as $b) {
				$type = (string) $b['block_type'];
				$data = json_decode((string) $b['content_json'], TRUE);
				if (!is_array($data)) {
					$data = array();
				}
				if ($type === LeagueNewsDataService::BLK_HERO_IMAGE) {
					$heroImageFile = basename((string) ($data['file'] ?? ''));
					$heroImageUrl = LeagueNewsDataService::getHeroImageUrl($this->_websoccer, $this->_db, $newsId);
					continue;
				}
				$blocksPayload[] = array('type' => $type, 'content' => $data);
			}
		}

		if ($ligaId < 1 && count($leagueOptions)) {
			$ligaId = (int) $leagueOptions[0]['id'];
		}

		if ($ligaId > 0 && !LeagueNewsDataService::userCanManageLeague($this->_db, $this->_websoccer, $ligaId)) {
			throw new Exception(getMessage('error_access_denied'));
		}

		$clubs = LeagueNewsDataService::getClubsForPicker($this->_websoccer, $this->_db);
		$seasons=RmdSpotlightService::query($this->_db,"SELECT DISTINCT S.id,S.name FROM saison S JOIN spiel M ON M.saison_id=S.id
            WHERE M.liga_id=? AND M.spieltyp IN ('Ligaspiel','Pokalspiel') ORDER BY S.id DESC",[$ligaId]);
        $season=(int)$this->_websoccer->getRequestParameter('season');
        if ($row) foreach ($blocksPayload as $block) if (!empty($block['content']['spiel_id'])) {
            $season=(int)(RmdSpotlightService::query($this->_db,'SELECT saison_id FROM spiel WHERE id=? AND liga_id=?',[(int)$block['content']['spiel_id'],$ligaId])[0]['saison_id']??0);
            break;
        }
        $season=isset(array_column($seasons,null,'id')[$season])?$season:(int)($seasons[0]['id']??0);
        $matches=LeagueNewsDataService::getMatchesForLeaguePicker($this->_db,$ligaId,600,$season);
        $roundOptions=[];
        foreach ($matches as &$match) {
            $match['datum']=$match['match_date'];
            $match['home_tore']=$match['home_goals'];
            $match['gast_tore']=$match['guest_goals'];
            $match['preview_copy']=MatchdayReport::narrative($match,false);
            $match['review_copy']=MatchdayReport::narrative($match,true);
            $match['round_key']=$match['spieltyp']==='Pokalspiel'
                ?'cup:'.hash('sha256',json_encode([$match['pokalname'],$match['pokalrunde'],$match['pokalgruppe'],$match['matchday']]))
                :(string)$match['matchday'];
            $match['round_label']=MatchdayReport::roundLabel($match);
            $roundOptions[$match['round_key']]=($match['pokalname']?($match['pokalname'].' · '):'').$match['round_label'];
        }
        unset($match);
        $selectedRound='';
        if ($row) foreach ($blocksPayload as $block) {
            foreach ($matches as $match) if ((int)($block['content']['spiel_id']??0)===(int)$match['match_id']) {
                $selectedRound=$match['round_key'];
                break 2;
            }
        }
        $initialReport='';
        if ($row && MatchdayReport::isMatchday($row['category'])) {
            $initialReport=MatchdayReport::render($this->_websoccer,$this->_db,$row,$blocksPayload);
        } elseif (!$row && $matches) {
            $first=$matches[0];
            $selectedRound=$first['round_key'];
            $fixtures=MatchdayReport::fixtures($this->_db,(int)$first['match_id']);
            if ($fixtures) {
                $competition=$first['pokalname']?:(array_column($leagueOptions,'name','id')[$ligaId]??'Wettbewerb');
                $draft=MatchdayReport::draft($fixtures,$competition,false);
                $article=['liga_id'=>$ligaId,'title'=>$draft['title'],'category'=>LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU,'draft'=>true,'cup_pokalname'=>$first['pokalname']??''];
                $initialReport=MatchdayReport::render($this->_websoccer,$this->_db,$article,$draft['blocks']);
            }
        }
		$leagueMeta = $this->_leagueMeta($ligaId, $leagueOptions);

		$uiLabels = array(
			'remove' => $this->_i18n->getMessage('league_news_editor_remove'),
			'text' => $this->_i18n->getMessage('league_news_block_text'),
			'team_row' => $this->_i18n->getMessage('league_news_block_team_row'),
			'match' => $this->_i18n->getMessage('league_news_block_match'),
			'list' => $this->_i18n->getMessage('league_news_block_list'),
			'div' => $this->_i18n->getMessage('league_news_block_divider'),
		);

		return array(
			'ln_edit_leagues' => $leagueOptions,
			'ln_edit_liga_id' => $ligaId,
			'ln_edit_league' => $leagueMeta,
			'ln_edit_header_background_url' => $this->_leagueBannerUrl($leagueMeta['name']),
			'ln_edit_default_cover_url' => rtrim((string) $this->_websoccer->getConfig('context_root'), '/') . '/img/assets/stadium/asset_stadium_default_large_night.webp',
            'ln_edit_matchdays'=>array_values(array_unique(array_filter(array_map('intval',array_column($matches,'matchday'))))),
            'ln_edit_rounds'=>$roundOptions,'ln_edit_selected_round'=>$selectedRound,
            'ln_initial_report'=>$initialReport,
			'ln_edit_news' => $row,
			'ln_edit_token'=>LeagueNewsDataService::editToken(),
            'ln_is_admin'=>$admin,
            'ln_edit_seasons'=>$seasons,'ln_edit_season'=>$season,
            'ln_edit_blocks_json' => LeagueNewsDataService::jsonEncodeForInlineScript($blocksPayload),
			'ln_edit_clubs_json' => LeagueNewsDataService::jsonEncodeForInlineScript($clubs),
			'ln_edit_matches_json' => LeagueNewsDataService::jsonEncodeForInlineScript($matches),
			'ln_editor_ui_json' => LeagueNewsDataService::jsonEncodeForInlineScript($uiLabels),
			'ln_categories' => LeagueNewsDataService::getCategoryKeys(),
			'ln_hero_image_file' => $heroImageFile,
			'ln_hero_image_url' => $heroImageUrl,
		);
	}

	private function _allLeagues() {
		$out = array();
		$r = $this->_db->querySelect('id, name, kurz, logo', 'liga', '1 ORDER BY name ASC');
		while ($row = $r->fetch_array()) {
			$out[] = array(
				'id' => (int) $row['id'],
				'name' => (string) $row['name'],
				'kurz' => (string) (isset($row['kurz']) ? $row['kurz'] : ''),
				'logo' => (string) (isset($row['logo']) ? $row['logo'] : ''),
			);
		}
		$r->free();
		return $out;
	}

	private function _leagueMeta($ligaId, $leagueOptions) {
		if ((int) $ligaId > 0) {
			$result = $this->_db->querySelect('id, name, kurz, logo', 'liga', 'id = %d', (int) $ligaId, 1);
			if ($row = $result->fetch_array()) {
				$result->free();
				return array(
					'id' => (int) $row['id'],
					'name' => (string) $row['name'],
					'kurz' => (string) (isset($row['kurz']) ? $row['kurz'] : ''),
					'logo' => (string) (isset($row['logo']) ? $row['logo'] : ''),
				);
			}
			$result->free();
		}

		foreach ($leagueOptions as $league) {
			if ((int) $league['id'] === (int) $ligaId) {
				return array(
					'id' => (int) $league['id'],
					'name' => (string) $league['name'],
					'kurz' => (string) (isset($league['kurz']) ? $league['kurz'] : ''),
					'logo' => (string) (isset($league['logo']) ? $league['logo'] : ''),
				);
			}
		}

		return array('id' => (int) $ligaId, 'name' => 'Liga', 'kurz' => '', 'logo' => '');
	}

	private function _leagueBannerUrl($leagueName) {
		$name = function_exists('mb_strtolower') ? mb_strtolower((string) $leagueName, 'UTF-8') : strtolower((string) $leagueName);
		$contextRoot = rtrim((string) $this->_websoccer->getConfig('context_root'), '/');
		$map = array(
			'2. bundesliga' => '/img/league-banners/2-bundesliga-banner.png',
			'2 bundesliga' => '/img/league-banners/2-bundesliga-banner.png',
			'bundesliga' => '/img/league-banners/bundesliga-banner.png',
			'premier league' => '/img/league-banners/premier-league-banner.png',
			'la liga' => '/img/league-banners/laliga-banner.png',
			'laliga' => '/img/league-banners/laliga-banner.png',
			'serie a' => '/img/league-banners/serie-a-banner.png',
			'ligue 1' => '/img/league-banners/ligue-1-banner.png',
			'süper lig' => '/img/league-banners/superlig-banner.png',
			'super lig' => '/img/league-banners/superlig-banner.png',
		);

		foreach ($map as $needle => $url) {
			if (strpos($name, $needle) !== FALSE) {
				return $contextRoot . $url;
			}
		}

		return $contextRoot . '/img/assets/stadium/asset_stadium_default_medium_night.webp';
	}
}
