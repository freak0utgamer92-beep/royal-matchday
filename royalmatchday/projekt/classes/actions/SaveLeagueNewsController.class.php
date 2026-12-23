<?php
class SaveLeagueNewsController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
        LeagueNewsDataService::requireEditToken();
		$ligaId = isset($parameters['liga_id']) ? (int) $parameters['liga_id'] : 0;
		$newsId = isset($parameters['news_id']) ? (int) $parameters['news_id'] : 0;
		$title = isset($parameters['title']) ? (string) $parameters['title'] : '';
		$category = isset($parameters['category']) ? (string) $parameters['category'] : '';
		$phase = array_key_exists('matchday_phase', $parameters) && $parameters['matchday_phase'] !== NULL
			? (string) $parameters['matchday_phase'] : '';
		$rawBlocks = isset($_POST['blocks_json']) ? (string) $_POST['blocks_json'] : '';
		if (!strlen(trim($rawBlocks)) && $this->_websoccer->getRequestParameter('blocks_json')) {
			$rawBlocks = (string) $this->_websoccer->getRequestParameter('blocks_json');
		}

		$blocks = LeagueNewsDataService::decodeBlocksJsonPayload($rawBlocks);
		if ($blocks === NULL) {
			throw new Exception($this->_i18n->getMessage('league_news_error_invalid_blocks'));
		}

        if (($_POST['ln_save_mode']??'')==='preview') {
            if (!MatchdayReport::isMatchday($category) || !LeagueNewsDataService::userCanManageLeague($this->_db,$this->_websoccer,$ligaId)) {
                throw new DomainException('Die Berichtsvorschau ist für diese Auswahl nicht freigegeben.');
            }
            $fixtureIds=[];
            foreach ($blocks as $block) if (!empty($block['content']['spiel_id'])) $fixtureIds[]=(int)$block['content']['spiel_id'];
            $fixtures=array_column(MatchdayReport::fixtures($this->_db,$fixtureIds[0]??0),null,'id');
            if (!$fixtures || array_diff($fixtureIds,array_keys($fixtures))) throw new DomainException('Bitte Begegnungen desselben Spieltags wählen.');
            $fixture=reset($fixtures);
            foreach ($fixtures as $candidate) if (in_array((int)$candidate['id'],$fixtureIds,true) && (int)$candidate['liga_id']!==$ligaId) throw new DomainException('Die Begegnungen gehören nicht zu dieser Liga.');
            $article=['liga_id'=>$ligaId,'title'=>$title,'category'=>$category,'draft'=>true,'cup_pokalname'=>$fixture['pokalname']??''];
            $report=MatchdayReport::render($this->_websoccer,$this->_db,$article,$blocks);
            $this->_websoccer->addContextParameter('ln_editor_preview',['ln_article'=>$article,'ln_report_html'=>$report,'suppress_global_sidebar'=>true]);
            $_REQUEST['page'] = 'league-news-details';
            return 'league-news-details';
        }

		$heroFile = (isset($_FILES['ln_hero_image']) && is_array($_FILES['ln_hero_image'])) ? $_FILES['ln_hero_image'] : NULL;
		$existingHero = isset($_POST['existing_hero_image']) ? (string) $_POST['existing_hero_image'] : '';
		$removeHero = !empty($_POST['remove_hero_image']);
		$publish=($_POST['ln_save_mode']??'publish')!=='draft' || ($newsId>0 && !empty(LeagueNewsDataService::getNewsByIdIncludingUnpublished($this->_db,$newsId)['published']));
        $save=fn()=>TrainingCenterService::atomic($this->_db,fn()=>LeagueNewsDataService::saveNewsWithBlocks($this->_db,$this->_websoccer,$ligaId,$newsId,$title,$category,$phase,$blocks,$heroFile,$existingHero,$removeHero,$publish));
        if (RmdMatchdayTask::ready($this->_db) && $newsId>0 && !MatchdayReport::isMatchday($category) && RmdSpotlightService::query($this->_db,'SELECT id FROM competition_auto_news_log WHERE draft_news_id=? OR news_ref=?',[$newsId,'league:'.$newsId])) throw new DomainException('Der zugeordnete Spieltagsbericht kann nicht in eine andere Beitragsart verschoben werden.');
        if (RmdMatchdayTask::ready($this->_db) && MatchdayReport::isMatchday($category)) {
            $newId=RmdMatchdayTask::locked($this->_db,function()use($save,$blocks,$newsId,$ligaId,$category,$publish){
                $ids=[];foreach($blocks as $block) if (!empty($block['content']['spiel_id'])) $ids[]=(int)$block['content']['spiel_id'];
                $fixtures=MatchdayReport::fixtures($this->_db,$ids[0]??0);
                $kind=$category===LeagueNewsDataService::CAT_SPIELTAG_BERICHT?'review':'preview';
                $linked=RmdSpotlightService::query($this->_db,'SELECT * FROM competition_auto_news_log WHERE (draft_news_id=? AND draft_news_id>0) OR news_ref=?',[$newsId,'league:'.$newsId])[0]??null;
                if ($linked && (($linked['news_ref']==='' && !$this->_websoccer->getUser()->isAdmin() && (int)$linked['editor_user_id']!==(int)$this->_websoccer->getUser()->id) || $linked['kind']!==$kind || ($linked['scope']==='league'&&(int)$linked['scope_id']!==$ligaId) || ((int)$linked['fixture_id']>0&&!in_array((int)$linked['fixture_id'],array_map('intval',array_column($fixtures,'id')),true)))) throw new DomainException('Berichtsauftrag und Auswahl stimmen nicht überein.');
                if ($linked && $linked['news_ref']!=='' && (int)substr($linked['news_ref'],7)!==$newsId) throw new DomainException('Der Spieltag wurde bereits veröffentlicht. Bitte den veröffentlichten Bericht bearbeiten.');
                $existing=RmdMatchdayTask::existing($this->_db,$fixtures,$kind);
                if ($existing && $existing!==$newsId) throw new DomainException('Für diesen Spieltag existiert bereits ein veröffentlichter Bericht.');
                if ($publish && (!$fixtures || array_diff(array_map('intval',array_column($fixtures,'id')),$ids))) throw new DomainException('Bitte alle Begegnungen dieses Spieltags in den Bericht aufnehmen.');
                if ($publish && $kind==='review' && !RmdMatchdayTask::completion($this->_db,$fixtures,time())) throw new DomainException('Der Spieltag ist noch nicht vollständig abgeschlossen.');
                $id=$save();
                if ($publish) {
                    $thread=0;try {$thread=RmdForumStructure::publishReport($this->_db,$this->_websoccer,$id);}catch(Throwable $e){error_log('RMD Forenveröffentlichung: '.$e->getMessage());}
                    RmdMatchdayTask::recordManual($this->_websoccer,$this->_db,$linked,$fixtures,$ligaId,$kind,$id,$thread);
                }
                return $id;
            });
        } else {
            $newId=$save();
            LeagueNewsDataService::publishToForumIfConfigured($this->_db,$this->_websoccer,(int)$newId);
        }

		$_SESSION['league_news_flash'] = array(
			'type' => 'success',
			'title' => $this->_i18n->getMessage('league_news_saved'),
			'message' => '',
		);

		// Primär über Kontext — vermeidet $_REQUEST/trim()-Probleme nach POST (Host/PHP 8).
		$this->_websoccer->addContextParameter('ln_news_detail_id', (int) $newId);
		$_REQUEST['id'] = (string) $newId;
		$_GET['id'] = (string) $newId;
		$_POST['id'] = (string) $newId;
		$_REQUEST['page'] = 'league-news-details';
		return 'league-news-details';
	}
}
