<?php

/**
 * Connects user-facing guide topics with the production files that implement
 * them. It never generates prose. Instead it makes missing or newer feature
 * sources visible so documentation changes cannot silently be forgotten.
 */
class GameGuideFeatureRegistryService {
	const DEPLOYMENT_TIMESTAMP_TOLERANCE = 300;

	private static function root() {
		return dirname(__DIR__, 2);
	}

	public static function definitions() {
		$definitions = array(
			array('topic' => 'lineup', 'label' => 'Aufstellung', 'pages' => array('formation'), 'sources' => array('classes/models/FormationModel.class.php', 'templates/default/views/formation.twig')),
			array('topic' => 'training', 'label' => 'Mannschaftstraining', 'pages' => array('training'), 'sources' => array('classes/models/TrainingModel.class.php', 'templates/default/views/training.twig')),
			array('topic' => 'training-camp', 'label' => 'Trainingslager', 'pages' => array('trainingcamp'), 'sources' => array('classes/models/TrainingCampsModel.class.php', 'templates/default/views/trainingcamp-overview-v2.twig')),
			array('topic' => 'academy', 'label' => 'Jugendakademie', 'pages' => array('youth-team'), 'sources' => array('classes/models/MyYouthTeamModel.class.php', 'templates/default/views/youth_team_v2.twig')),
			array('topic' => 'scouting-orders', 'label' => 'Scoutingzentrum', 'pages' => array('scouting-center'), 'sources' => array('classes/models/ScoutingCenterModel.class.php', 'templates/default/views/scouting-center.twig')),
			array('topic' => 'transfermarket', 'label' => 'Transfermarkt', 'pages' => array('transfermarket'), 'sources' => array('classes/models/TransfermarketOverviewModel.class.php', 'templates/default/views/transfermarket-overview.twig')),
			array('topic' => 'transferroom', 'label' => 'TransferRoom', 'pages' => array('transferroom'), 'sources' => array('classes/models/TransferroomModel.class.php', 'templates/default/views/transferroom.twig')),
			array('topic' => 'squad-offer', 'label' => 'Kader anbieten', 'pages' => array('squad-offer'), 'sources' => array('classes/models/SquadOfferModel.class.php', 'templates/default/views/squad-offer.twig')),
			array('topic' => 'finances', 'label' => 'Finanzen', 'pages' => array('finances'), 'sources' => array('classes/models/FinancesModel.class.php', 'templates/default/views/finances.twig')),
			array('topic' => 'fanshop', 'label' => 'Fanshop', 'pages' => array('fanshop'), 'sources' => array('classes/models/FanshopModel.class.php', 'templates/default/views/fanshop.twig')),
			array('topic' => 'newsmagazine', 'label' => 'Newsmagazine', 'pages' => array('newsmagazine'), 'sources' => array('classes/models/NewsmagazineModel.class.php', 'classes/services/NewsmagazineService.class.php', 'templates/default/views/newsmagazine.twig')),
			array('topic' => 'competition-auto-news', 'label' => 'Automatische Wettbewerbsberichte', 'pages' => array(), 'sources' => array('classes/services/CompetitionAutoNewsService.class.php', 'admin/pages/competition-auto-news-admin.php')),
			array('topic' => 'competitions', 'label' => 'Internationale Wettbewerbe', 'pages' => array('champions-league', 'europa-league', 'conference-league'), 'sources' => array('classes/models/ChampionsLeagueModel.class.php', 'classes/models/EuropaLeagueModel.class.php', 'classes/models/ConferenceLeagueModel.class.php')),
			array('topic' => 'super-cup', 'label' => 'Super Cup', 'pages' => array('super-cup'), 'sources' => array('classes/models/SuperCupModel.class.php', 'templates/default/views/super-cup.twig')),
			array('topic' => 'referees', 'label' => 'Schiedsrichter', 'pages' => array('referees-directory'), 'sources' => array('classes/models/RefereesDirectoryModel.class.php', 'templates/default/views/referees-directory.twig')),
			array('topic' => 'activity-check', 'label' => 'Aktivitaetscheck', 'pages' => array('federation-activity-check'), 'sources' => array('classes/models/FederationActivityCheckModel.class.php', 'classes/services/FormationInactivityService.class.php', 'templates/default/views/federation-activity-check.twig')),
			array('topic' => 'absence', 'label' => 'Abwesenheit', 'pages' => array('absence'), 'sources' => array('classes/models/AbsenceModel.class.php', 'templates/default/views/absence.twig')),
			array('topic' => 'job-scheduler', 'label' => 'Jobs und Scheduler', 'pages' => array(), 'sources' => array('classes/services/JobSchedulerService.class.php', 'admin/pages/job-scheduler.php', 'admin/pages/jobs.php')),
			array('topic' => 'error-handling', 'label' => 'Fehlerbehandlung', 'pages' => array(), 'sources' => array('classes/services/ErrorHandlingService.class.php', 'admin/pages/system-diagnostics.php')),
		);
		$index = array();
		foreach ($definitions as $definitionIndex => $definition) {
			$index[$definition['topic']] = $definitionIndex;
		}
		foreach (self::pageTopicMap() as $pageId => $topicId) {
			$viewSource = 'templates/default/views/' . $pageId . '.twig';
			if (isset($index[$topicId])) {
				$i = $index[$topicId];
				$definitions[$i]['pages'][] = $pageId;
				$definitions[$i]['sources'][] = $viewSource;
				$definitions[$i]['pages'] = array_values(array_unique($definitions[$i]['pages']));
				$definitions[$i]['sources'] = array_values(array_unique($definitions[$i]['sources']));
				continue;
			}
			$index[$topicId] = count($definitions);
			$definitions[] = array(
				'topic' => $topicId,
				'label' => ucwords(str_replace('-', ' ', $topicId)),
				'pages' => array($pageId),
				'sources' => array($viewSource),
			);
		}
		return $definitions;
	}

	public static function pageTopicMap() {
		$groups = array(
			'account-profile' => array('activate-user','cancellation','change_profile_picture','enter_username','forgot-password','login','profile','register-form','register-success'),
			'absence' => array('absence'),
			'first-steps' => array('home'),
			'navigation' => array('game-guide'),
			'rules' => array('imprint','termsandconditions'),
			'support-help' => array('offline','support-ticket-create','support-ticket-detail','support-tickets'),
			'manager-world' => array('badges','manager-overview','managerworld','user-details','users-highscore','who_is_online'),
			'free-clubs' => array('freeclubs'),
			'club-identity' => array('rename_club','team-details','upload_clublogo'),
			'club-relations' => array('club_relations'),
			'office' => array('office-overview'),
			'squad' => array('myteam-overview','team-profile-player-row','team-squad-hub'),
			'reserve-team' => array('reserve-home','reserve-overview'),
			'injuries-suspensions' => array('injury-list'),
			'player-search' => array('player-details','playerssearch'),
			'player-talks-language' => array(),
			'contracts' => array('extend-contract'),
			'roles' => array('team-hierarchy'),
			'lineup' => array('formation','formation_base'),
			'live-match' => array('match_live_changes'),
			'matches' => array('match-details','results-overview','today-matches','todaysmatches'),
			'calendar' => array('myschedule'),
			'friendly-matches' => array('friendly_matches'),
			'training' => array('training','training-trainerdetails'),
			'individual-training' => array('individual-training'),
			'training-camp' => array('camp-details','trainingcamp','trainingcamp-booked-v2','trainingcamp-overview-v2'),
			'academy' => array('youth_camp','youth_camp_legacy','youth_team','youth_team_v2'),
			'academy-players' => array('youth_buy','youth_fire','youth_player','youth-player-details','youth_marketplace'),
			'academy-matches' => array('youth_formation','youth_league_table','youth_leagues_overview','youth_match','youth_matches','youth_matchrequests','youth_matchrequests_create'),
			'youth-transition' => array('youth_makeprofessional'),
			'scouting-regions' => array('youth_scouting'),
			'scouting-center-system' => array('scouting-center','scouting-navigation'),
			'scouting-orders' => array('scouting-search-orders'),
			'scouting-reports' => array('scouting-pool','scouting-reports'),
			'scouting-watchlist' => array('scouting-regions','scouting-scouts','scouting-watchlist'),
			'transfermarket' => array('sell-player','transfer-bid','transfer-completed','transfer-completed-content','transfermarket-overview'),
			'transfer-offers' => array('transfer-negotiation','transferoffers','youth_directtransfer_offer','youth_sell','youth_transferoffers'),
			'transferroom' => array('transferforum','transferroom'),
			'squad-offer' => array('squad-offer'),
			'auctions' => array('player-auction-detail','player-auctions'),
			'loans' => array('borrow-player','lend-player'),
			'finances' => array('finances'),
			'sponsors' => array('sponsor','sponsor_offer_card'),
			'fanshop' => array('fanshop'),
			'fans' => array('fan_ecosystem'),
			'stock-market' => array('stockmarket'),
			'premium-account' => array('premium_confirm_action','premium_exchange','premium_exchange_confirm','premium_feature_requested','premiumaccount'),
			'stadium' => array('stadium','stadium-extend-confirm'),
			'campus' => array('stadiumenvironment'),
			'tickets' => array('tickets'),
			'staff' => array('staff-mitarbeiter'),
			'messages-notifications' => array('messages','notifications-center'),
			'community' => array('fanforum'),
			'media-center' => array('media-center','media-center-article-list','media-center-detail','media-center-stream','news-details','news-overview','rss','social-feed'),
			'club-news' => array('club-news-details','club-news-edit','club-news-list'),
			'competition-auto-news' => array('league-news-details','league-news-edit','league-news-list'),
			'newsmagazine' => array('newsmagazine'),
			'league-center' => array('league-details','leagues-overview'),
			'national-cup' => array('national-cup'),
			'international-competitions' => array('international-competition'),
			'super-cup' => array('super-cup'),
			'nationalteams' => array('nationalmatches','nationalteam','nationalteam_u19','nationalteam-tournaments','nominate_national_players','nominate_national_players_u19'),
			'referees' => array('referees-directory'),
			'activity-check' => array('federation-activity-check'),
			'federations' => array('federation-announcements','federation-funds','federations-overview'),
			'sport-court' => array('sanctions','sport-court','sport-court-judgments'),
			'rankings-records' => array('alltimetable','club-country-ranking','club-world-ranking','datacenter','fifa-world-ranking','halloffame','tablehistory'),
			'awards' => array('scorers','strikers','teamoftheday'),
		);
		$map = array();
		foreach ($groups as $topicId => $pages) {
			foreach ($pages as $pageId) {
				$map[$pageId] = $topicId;
			}
		}
		return $map;
	}

	public static function pageCoverage(array $topics) {
		$map = self::pageTopicMap();
		$viewFolder = self::root() . '/templates/default/views';
		$views = array();
		foreach ((array) glob($viewFolder . '/*.twig') as $path) {
			$views[] = basename($path, '.twig');
		}
		sort($views);
		$unmapped = array_values(array_diff($views, array_keys($map)));
		$invalidTargets = array();
		foreach ($map as $pageId => $topicId) {
			if (!isset($topics[$topicId])) {
				$invalidTargets[$pageId] = $topicId;
			}
		}
		return array(
			'total' => count($views),
			'mapped' => count($views) - count($unmapped),
			'unmapped' => $unmapped,
			'invalid_targets' => $invalidTargets,
		);
	}

	private static function sourceState(array $definition) {
		$latest = 0;
		$missing = array();
		foreach ($definition['sources'] as $relativePath) {
			$path = self::root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
			if (!is_file($path)) {
				$missing[] = $relativePath;
				continue;
			}
			$modified = (int) @filemtime($path);
			if ($modified > $latest) {
				$latest = $modified;
			}
		}
		return array('latest' => $latest, 'missing' => $missing);
	}

	public static function decorateTopics(array $topics) {
		$guideFiles = array(
			self::root() . '/classes/services/GameGuideContentService.class.php',
			self::root() . '/classes/services/GameGuideProjectCatalogService.class.php',
		);
		$defaultDocumentationTime = 0;
		foreach ($guideFiles as $guideFile) {
			if (is_file($guideFile)) {
				$defaultDocumentationTime = max($defaultDocumentationTime, (int) @filemtime($guideFile));
			}
		}
		foreach ($topics as &$topic) {
			if (empty($topic['documentation_updated_at'])) {
				$topic['documentation_updated_at'] = $defaultDocumentationTime;
			}
			$topic['documentation_state'] = 'untracked';
			$topic['feature_sources'] = array();
		}
		unset($topic);

		foreach (self::definitions() as $definition) {
			$topicId = (string) $definition['topic'];
			if (!isset($topics[$topicId])) {
				continue;
			}
			$source = self::sourceState($definition);
			$documentationTime = (int) $topics[$topicId]['documentation_updated_at'];
			$topics[$topicId]['feature_sources'] = $definition['sources'];
			$topics[$topicId]['feature_pages'] = $definition['pages'];
			$topics[$topicId]['feature_updated_at'] = $source['latest'];
			$topics[$topicId]['documentation_state'] = $source['missing']
				? 'missing-source'
				: (($source['latest'] > ($documentationTime + self::DEPLOYMENT_TIMESTAMP_TOLERANCE)) ? 'review' : 'current');
		}
		return $topics;
	}

	public static function coverage(array $topics) {
		$items = array();
		$summary = array('total' => 0, 'current' => 0, 'review' => 0, 'missing_topic' => 0, 'missing_source' => 0);
		foreach (self::definitions() as $definition) {
			$summary['total']++;
			$topicId = (string) $definition['topic'];
			if (!isset($topics[$topicId])) {
				$state = 'missing-topic';
				$summary['missing_topic']++;
			} else {
				$state = isset($topics[$topicId]['documentation_state']) ? (string) $topics[$topicId]['documentation_state'] : 'review';
				if ($state === 'current') {
					$summary['current']++;
				} elseif ($state === 'missing-source') {
					$summary['missing_source']++;
				} else {
					$summary['review']++;
				}
			}
			$items[] = array(
				'topic' => $topicId,
				'label' => (string) $definition['label'],
				'state' => $state,
				'pages' => $definition['pages'],
			);
		}
		$pages = self::pageCoverage($topics);
		$summary['pages_total'] = $pages['total'];
		$summary['pages_mapped'] = $pages['mapped'];
		$summary['pages_unmapped'] = count($pages['unmapped']);
		$summary['pages_invalid'] = count($pages['invalid_targets']);
		return array('summary' => $summary, 'items' => $items, 'pages' => $pages);
	}
}
