<?php

class SaveTicketsController implements IActionController {
	public function __construct(private I18n $i18n, private WebSoccer $env, private DbConnection $db) {}

	public function executeAction($parameters) {
		$token = $_POST['ticket_token'] ?? null;
		if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token) ||
			empty($_SESSION['ticketing_token']) || !hash_equals($_SESSION['ticketing_token'],$token)) {
			throw new RuntimeException('Bitte lade die Ticketing-Zentrale neu und bestätige die Änderung im Formular.');
		}
		$club = (int) $this->env->getUser()->getClubId($this->env,$this->db);
		if ($club < 1) throw new RuntimeException($this->i18n->getMessage('feature_requires_team'));
		$kind = $_POST['ticket_operation'] ?? 'standard';
		$ctx = $_POST['ticket_context'] ?? '';
		if (!is_string($ctx) || !isset(TicketingService::CONTEXTS[$ctx])) throw new InvalidArgumentException('Ungültiger Wettbewerb.');
		$id = filter_var($_POST['fixture'] ?? 0,FILTER_VALIDATE_INT);
		if ($kind === 'season_pass') {
            SeasonTicketsService::save($this->env,$this->db,$club,(int)$this->env->getUser()->id,$_POST);
        } elseif ($kind === 'preferences') {
			$this->savePreferences($club);
		} elseif ($kind === 'standard') {
			$this->saveStandard($club,$ctx,TicketingService::validPrices($_POST['price'] ?? []));
		} elseif ($kind === 'individual' || $kind === 'remove_individual') {
			if (!$id || !getConfig('tickets_individual_enabled',1)) throw new RuntimeException('Individuelle Spielpreise sind hier nicht verfügbar.');
			$prices = $kind === 'individual' ? TicketingService::validPrices($_POST['price'] ?? []) : null;
			$this->saveIndividual($club,$id,$prices);
		} else {
			throw new InvalidArgumentException('Unbekannte Ticketaktion.');
		}
		$this->env->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,getMessage('saved_message_title'),''));
		return 'tickets';
	}

	private function saveStandard(int $club, string $ctx, array $prices): void {
		$prefix = TicketPricingService::prefixByContext($ctx);
		$columns = [];
		foreach (TicketingService::SECTORS as $key => [$suffix]) $columns[$prefix . $suffix] = $prices[$key];
		$this->db->connection->begin_transaction();
		try {
			$r = $this->db->querySelect(implode(',',array_keys($columns)), 'verein','id=%d FOR UPDATE',[$club]);
			$old = $r->fetch_assoc();
			$r->free();
			if (!$old) throw new RuntimeException('Verein nicht verfügbar.');
			$before = array_sum($old);
			$ratio = $before > 0 ? 100*(array_sum($columns)-$before)/$before : 0;
			if ($ctx === 'league') {
				foreach (TicketingService::SECTORS as $key => [$suffix]) {
					if ($key !== 'guest') $columns['preis_' . $suffix] = $prices[$key];
				}
			}
			$this->db->queryUpdate($columns,'verein','id=%d',[$club]);
			$this->db->connection->commit();
		} catch (Throwable $error) {
			$this->db->connection->rollback();
			throw $error;
		}
		if (abs($ratio) >= 8 && class_exists('FanEcosystemService')) {
			try {
				if ($ratio > 0) FanEcosystemService::recordEvent($this->db,$club,'ticket_price_up',-0.18,-4);
				else FanEcosystemService::recordEvent($this->db,$club,'ticket_price_down',0.12,3);
			} catch (Throwable $error) {
				error_log('Ticketpreis und Fanreaktion: ' . $error->getMessage());
			}
		}
	}

	private function saveIndividual(int $club, int $id, ?array $prices): void {
		$c = $this->db->connection;
		$c->begin_transaction();
		try {
			$r = $this->db->querySelect('id', 'spiel',
				"id=%d AND home_verein=%d AND berechnet='0' AND COALESCE(minutes,0)=0 AND zuschauer IS NULL AND datum>%d FOR UPDATE",
				[$id,$club,$this->env->getNowAsTimestamp()]);
			$available = $r->fetch_assoc();
			$r->free();
			if (!$available || TicketingService::settled($this->db,$id)) throw new RuntimeException('Das Heimspiel ist nicht mehr für Preisänderungen verfügbar.');
			if ($prices === null) {
				$this->db->queryDelete('ticketing_match_price','match_id=%d AND club_id=%d',[$id,$club]);
			} else {
				$sql = $c->prepare('INSERT INTO ticketing_match_price(match_id,club_id,prices,updated_at) VALUES(?,?,?,?)
					ON DUPLICATE KEY UPDATE prices=VALUES(prices),updated_at=VALUES(updated_at)');
				$json = json_encode($prices,JSON_THROW_ON_ERROR);
				$now = $this->env->getNowAsTimestamp();
				$sql->bind_param('iisi',$id,$club,$json,$now);
				$sql->execute();
				$sql->close();
			}
			$c->commit();
		} catch (Throwable $error) {
			$c->rollback();
			throw $error;
		}
	}

	private function savePreferences(int $club): void {
		$mode = $_POST['mode'] ?? '';
		$target = filter_var($_POST['target'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
		$limit = filter_var($_POST['change_limit'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>50]]);
		if (!is_string($mode) || !isset(TicketingService::STRATEGIES[$mode]) || $target === false || $limit === false) {
			throw new InvalidArgumentException('Ungültige Grenzen für die Preisstrategie.');
		}
		$auto = (int) ((string) ($_POST['automatic'] ?? '') === '1' && getConfig('tickets_auto_enabled',0) && $mode !== 'manual');
		$guest = (int) (($_POST['keep_guest'] ?? '') === '1');
		$derby = (int) (($_POST['derby'] ?? '') === '1');
		$sql = $this->db->connection->prepare('INSERT INTO ticketing_preference(club_id,mode,automatic,target,change_limit,keep_guest,derby)
			VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE mode=VALUES(mode),automatic=VALUES(automatic),target=VALUES(target),
			change_limit=VALUES(change_limit),keep_guest=VALUES(keep_guest),derby=VALUES(derby)');
		$sql->bind_param('isiiiii',$club,$mode,$auto,$target,$limit,$guest,$derby);
		$sql->execute();
		$sql->close();
	}
}

