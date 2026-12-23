<?php

class TicketsModel implements IModel {
	private DbConnection $db;
	private I18n $i18n;
	private WebSoccer $env;

	public function __construct($db, $i18n, $websoccer) {
		$this->db = $db;
		$this->i18n = $i18n;
		$this->env = $websoccer;
	}

	public function renderView() { return true; }

	public function getTemplateParameters() {
		$isPreview = $this->parameter('ticket_preview') === '1';
		if ($isPreview) {
			ob_start();
			try {
				$this->buildTicketing(true);
			} finally {
				ob_end_clean();
			}
		}
		return $this->buildTicketing(false);
	}

	private function buildTicketing(bool $isPreview): array {
		$club = (int) $this->env->getUser()->getClubId($this->env,$this->db);
		if ($club < 1) throw new RuntimeException($this->i18n->getMessage('feature_requires_team'));
		$result = $this->db->querySelect('V.id,V.name,V.bild,V.liga_id,S.id AS stadium_id,S.name AS stadium,S.picture',
			'verein V LEFT JOIN stadion S ON S.id=V.stadion_id','V.id=%d',[$club],1);
		$team = $result->fetch_assoc();
		$result->free();
		if (!$team) throw new RuntimeException('Verein nicht verfügbar.');
		if (class_exists('StadiumCenterLayout')) {
			$layout = StadiumCenterLayout::load($this->db,(int)$team['stadium_id']);
			if ($layout['image']) $team['picture'] = $layout['image'];
		}
		foreach (['bild','picture'] as $key) $team[$key] = rawurlencode(basename((string) $team[$key]));
		$service = new TicketingDashboardService($this->db,$this->env,$this->i18n);
		$periods = (new FinanceSeasonViewService($this->db,$this->env,$this->i18n))->seasons($club,(int) $team['liga_id']);
		$active = $period = [];
		$want = $this->parameter('season');
		foreach ($periods as $item) {
			if (!$active && $item['current']) $active = $item;
			if ($want === (string) $item['id']) $period = $item;
		}
		$period = $period ?: ($active ?: ($periods[0] ?? []));
		$current = $active && $active['id'] === ($period['id'] ?? 0);
		$ctx = $this->parameter('ticket_context');
		$ctx = isset(TicketingService::CONTEXTS[$ctx]) ? $ctx : 'league';
		$tabs = ['home'=>'Übersicht','prices'=>'Eintrittspreise','passes'=>'Dauerkarten','exchange'=>'Dauerkartenbörse',
			'attendance'=>'Zuschauer','income'=>'Spieltagseinnahmen','seasons'=>'Saisonanalyse','strategies'=>'Preisstrategien'];
		$passReady = SeasonTicketsService::ready($this->db);
		$passEnabled = SeasonTicketsService::enabled();
		$leagueInput = $service->input($club,'league');
		$passes = SeasonTicketsService::readModel($this->env,$this->db,$club,(int)($period['id'] ?? 0),$leagueInput);
		$passStatus = match (true) {
			!$passEnabled => 'disabled',
			!$passReady => 'migration',
			!$period => 'no_season',
			!$passes => 'unavailable',
			empty($passes['calendar']['home_games']) => 'no_fixtures',
			default => '',
		};
		$passDiscount = SeasonTicketsService::config('discount',15,0,45);
		$passDaily = $leagueInput['prices']['seats'];
		$tab = $this->parameter('tab');
		if (!isset($tabs[$tab])) $tab = 'home';
		$fixtures = $service->fixtures($club,$period);
		$stats = $service->season($club,$period,$fixtures);
		$now = $this->env->getNowAsTimestamp();
		$eligible = $current ? array_values(array_filter($stats['open'], static fn($row) => (int) $row['datum'] > $now)) : [];
		$next = $eligible[0] ?? null;
		$prefs = TicketingService::preferences($this->db,$club);
		$individualEnabled = (bool) getConfig('tickets_individual_enabled',1);
		$automaticEnabled = (bool) getConfig('tickets_auto_enabled',0);
		$editId = $individualEnabled ? (int) $this->parameter('fixture') : 0;
		$individual = null;
		$reference = null;
		foreach ($eligible as $match) {
			if ($match['context'] === $ctx && !$reference) $reference = $match;
			if ($editId && $match['id'] === $editId) $individual = $match;
		}
		if ($individual) {
			$ctx = $individual['context'];
			$reference = $individual;
		}
		$input = $service->input($club,$ctx,$reference);
        $passProjection=SeasonTicketsService::projection($passes);
        if ($reference && $passProjection && empty($input['season_pass']) && (int)$reference['saison_id']===(int)$passProjection['season_id']) {
            $input['season_pass']=SeasonTicketMatchService::context($this->db,$club,$reference,$input,$passProjection);
        }
		$base = $input['prices'];
		if ($individual) {
			$input['ignore_block_prices'] = true;
			$result = $this->db->querySelect('prices','ticketing_match_price','match_id=%d AND club_id=%d',[$individual['id'],$club],1);
			$custom = $result->fetch_assoc();
			$result->free();
			if ($custom) $base = TicketingService::storedPrices($custom['prices'],$base);
		}
		$editable = (bool) $current || !$period;
		$preview = SimulationAudienceCalculator::ticketEstimate($input,$base);
		if ($isPreview) {
			$this->sendPreview($input);
		}
		$forecast = $current ? $service->forecast($club,$eligible,$stats['totalCash'],$prefs,$passes) : null;
		$proposal = TicketingService::strategy($input,$base,'balanced',90);
		$capacity = array_sum($leagueInput['capacities']);
		$advice = null;
		if ($next && in_array($tab,['home','prices'],true)) {
			$nextQuote = $forecast['quotes'][$next['id']];
			$nextInput = $service->input($club,$next['context'],$next);
			if (!$nextInput['free'] && $nextQuote['capacity']) {
				$adviceBase = $individualEnabled ? $nextQuote['prices_used'] : $nextInput['prices'];
				$suggestion = TicketingService::strategy($nextInput,$adviceBase,'balanced',90);
				$advice = ['quote'=>$suggestion,'delta'=>$suggestion['revenue']-$nextQuote['revenue']];
				if ($this->parameter('recommend') === '1' && $reference
					&& $reference['id'] === $next['id']) $proposal = $suggestion;
			}
		}
		$expansion = null;
		if ($tab === 'seasons' && class_exists('StadiumExpansionDataService')) {
			$check = $this->db->connection->query("SHOW TABLES LIKE 'stadium_expansion_project'");
			if ($check->num_rows) $expansion = StadiumExpansionDataService::getActiveProject($this->db,$club);
			$check->free();
		}
		$strategies = [];
		if ($tab === 'strategies') {
			foreach (TicketingService::STRATEGIES as $key => $label) {
					$strategies[$key] = TicketingService::strategy($input,$base,$key,(int) $prefs['target'],(int) $prefs['change_limit'],(bool) $prefs['keep_guest']);
			}
		}
		$curve = [];
		if (($tab === 'prices' || $tab === 'strategies') && !$input['free'] && $input['capacities']['seats']) {
			[$min,$max] = TicketingService::bounds();
			$lo = max($min,(int) floor($base['seats']/2));
			$hi = min($max,max($lo,(int) ceil($base['seats']*2)));
			for ($point=0;$point<=8;$point++) {
				$price = (int) round($lo + ($hi-$lo)*$point/8);
				$test = $base;
				$test['seats'] = $price;
				$quote = SimulationAudienceCalculator::ticketEstimate($input,$test);
				$curve[$price] = ['label'=>(string) $price,'bars'=>$quote['sectors']['seats']['revenue'],
					'line'=>100*$quote['sectors']['seats']['sold']/$quote['sectors']['seats']['capacity']];
			}
		}
		$last = null;
		foreach (array_reverse($stats['done']) as $match) {
			if ($match['context'] === $ctx) {
				$last = $match;
				break;
			}
		}
		$comp = 'all';
		$opponent = max(0,(int) $this->parameter('opponent'));
		$minOccupancy = $this->parameter('occupancy');
		$category = $this->parameter('competition');
		if (isset(TicketingService::CONTEXTS[$category])) $comp = $category;
		$history = array_filter($stats['done'],static function ($row) use ($comp,$opponent,$minOccupancy) {
			return ($comp === 'all' || $row['context'] === $comp) && (!$opponent || (int) $row['opponent_id'] === $opponent)
				&& ($minOccupancy === '' || (isset($row['sale']['occupancy_pct']) && $row['sale']['occupancy_pct'] >= (int) $minOccupancy));
		});
		$opponents = array_column($stats['done'],'opponent','opponent_id');
		asort($opponents);
		$compare = [];
		$records = ['high'=>null,'attendance'=>null,'longest'=>null];
		$sameProgress = $this->parameter('equal') === '1';
		$previous = null;
		foreach ($periods as $item) {
			$isPrevious = $previous === null && $item['closed'] && $item['start'] < ($period['start'] ?? 0);
			if (!in_array($tab,['seasons','attendance'],true) && !$isPrevious) continue;
			if ($item['id'] === ($period['id'] ?? 0)) {
				$data = $stats;
			} else {
				$data = $service->season($club,$item,$service->fixtures($club,$item));
			}
			if ($data['observed']) {
				$records['high'] = max($records['high'] ?? 0,$data['high']);
				$records['attendance'] = max($records['attendance'] ?? 0,$data['attendance']);
			}
			if ($data['longest']) $records['longest'] = max($records['longest'] ?? 0,$data['longest']);
			if ($sameProgress && $item['id'] !== ($period['id'] ?? 0) && $tab === 'seasons')
				$data = $service->season($club,$item,$data['done'],count($stats['done']));
			$compare[] = ['period'=>$item,'played'=>count($data['done']),'attendance'=>$data['attendance'],
				'avg'=>$data['avg'],'occupancy'=>$data['occupancy'],'ledger'=>$data['totalCash'],'averagePrice'=>$data['averagePrice'],
				'avgIncome'=>$data['withBookings'] ? $data['linkedIncome']/$data['withBookings'] : null];
			if ($isPrevious) $previous = $compare[array_key_last($compare)];
		}
		$currency = (string) $this->env->getConfig('game_currency','€');
		if ($currency === 'EUR') $currency = '€';
		[$min,$max] = TicketingService::bounds();
		$_SESSION['ticketing_token'] ??= bin2hex(random_bytes(32));
		$token = $_SESSION['ticketing_token'];
		return ['ticketing'=>compact('team','period','periods','current','ctx','tab','tabs','stats','next','prefs','individualEnabled','automaticEnabled',
			'individual','reference','input','editable','preview','forecast','proposal','strategies','curve','last','base','eligible','comp','opponent',
			'advice','capacity','expansion',
			'minOccupancy','history','opponents','compare','records','sameProgress','previous','currency','min','max','token','passes','passStatus','passDiscount','passDaily')
			+ ['sectors'=>TicketingService::SECTORS,'contexts'=>TicketingService::CONTEXTS,'strategyNames'=>TicketingService::STRATEGIES]];
	}

	private function parameter(string $key): string {
		$value = $this->env->getRequestParameter($key);
		return is_scalar($value) ? (string) $value : '';
	}

	private function sendPreview(array $input): never {
		ob_end_clean();
		header('Content-Type: application/json; charset=UTF-8');
		header('Cache-Control: private, no-store');
		try {
			$prices = TicketingService::validPrices($_GET['price'] ?? []);
			echo json_encode(SimulationAudienceCalculator::ticketEstimate($input,$prices), JSON_THROW_ON_ERROR);
		} catch (InvalidArgumentException | TypeError $error) {
			http_response_code(422);
			echo json_encode(['error'=>'Bitte prüfe die Preisgrenzen für alle Platzkategorien.']);
		}
		exit;
	}
}

