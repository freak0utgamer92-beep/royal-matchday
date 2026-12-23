<?php
/**
 * Federation-driven finance order:
 * - annual taxes deducted at season start
 * - insolvency administration (contracts/transfers blocked, players auctioned)
 *
 * Note: this service is intentionally self-contained and schema-on-demand.
 */
class FederationFinanceOrderService {
	private const TABLE_INSOLVENCY_STATE = 'federation_insolvency_admin_state';

	public static function ensureSchema(DbConnection $db): void {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return; }
		if (!class_exists('FederationDataService')) {
			// Schema tables are federation-owned, but this service can still create its own tables.
		}

		// Add seller_team_id column to player_auction (needed when we remove players from the club early).
		self::ensurePlayerAuctionSellerTeamColumn($db);

		if (!self::hasTable($db, self::TABLE_INSOLVENCY_STATE)) {
			$db->connection->query(
				"CREATE TABLE `" . self::TABLE_INSOLVENCY_STATE . "` (
					`id` int(10) NOT NULL AUTO_INCREMENT,
					`federation_id` int(10) NOT NULL DEFAULT 0,
					`season_id` int(10) NOT NULL DEFAULT 0,
					`league_id` int(10) NOT NULL DEFAULT 0,
					`team_id` int(10) NOT NULL DEFAULT 0,
					`activated_at` int(11) NOT NULL DEFAULT 0,
					`released_at` int(11) NOT NULL DEFAULT 0,
					`ultimatum_until` int(11) NOT NULL DEFAULT 0,
					`ultimatum_notified_at` int(11) NOT NULL DEFAULT 0,
					`players_auctioned_at` int(11) NOT NULL DEFAULT 0,
					PRIMARY KEY (`id`),
					UNIQUE KEY `uniq_insolv_state` (`season_id`,`team_id`),
					KEY `idx_insolv_league` (`league_id`),
					KEY `idx_insolv_fed` (`federation_id`),
					KEY `idx_insolv_team` (`team_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8"
			);
		}

		// Backward-compatible schema upgrades.
		if (self::hasTable($db, self::TABLE_INSOLVENCY_STATE)) {
			if (!self::hasColumn($db, self::TABLE_INSOLVENCY_STATE, 'ultimatum_until')) {
				@$db->connection->query("ALTER TABLE `" . self::TABLE_INSOLVENCY_STATE . "` ADD COLUMN `ultimatum_until` int(11) NOT NULL DEFAULT 0");
			}
			if (!self::hasColumn($db, self::TABLE_INSOLVENCY_STATE, 'ultimatum_notified_at')) {
				@$db->connection->query("ALTER TABLE `" . self::TABLE_INSOLVENCY_STATE . "` ADD COLUMN `ultimatum_notified_at` int(11) NOT NULL DEFAULT 0");
			}
			if (!self::hasColumn($db, self::TABLE_INSOLVENCY_STATE, 'players_auctioned_at')) {
				@$db->connection->query("ALTER TABLE `" . self::TABLE_INSOLVENCY_STATE . "` ADD COLUMN `players_auctioned_at` int(11) NOT NULL DEFAULT 0");
			}
		}
	}

	private static function ensurePlayerAuctionSellerTeamColumn(DbConnection $db): void {
		if (!self::hasTable($db, 'player_auction')) {
			return;
		}
		if (!self::hasColumn($db, 'player_auction', 'seller_team_id')) {
			@$db->connection->query(
				"ALTER TABLE `player_auction` ADD COLUMN `seller_team_id` int(10) DEFAULT 0"
			);
		}
	}

	public static function applyForSeasonStart(WebSoccer $websoccer, DbConnection $db, int $seasonId, int $leagueId): void {
		self::ensureSchema($db);
		if (class_exists('FederationDataService')) {
			FederationDataService::bootstrap($db);
		}

		$league = $db->queryCachedSelect(
			array(
				'id' => 'id',
				'name' => 'name',
				'land' => 'land',
				'country_code' => 'country_code',
			),
			'liga',
			'id = %d',
			$leagueId,
			1
		);
		$leagueRow = isset($league[0]) ? $league[0] : null;
		if (!$leagueRow) {
			return;
		}

		$federationId = self::getResponsibleFederationId($db, $leagueId);
		if ($federationId < 1) {
			return;
		}

		$countryCode = strtoupper(trim((string) ($leagueRow['country_code'] ?? '')));
		if ($countryCode === 'AR' && self::isFirstSeasonForLeague($db, $leagueId, $seasonId)) {
			return;
		}

		$rules = FederationDataService::getFederationRulesByFederationId($db, $federationId);
		$taxAnnualLiga1 = (int) (string) ($rules['tax_annual_liga1_eur'] ?? '5000000');
		$taxAnnualLiga2 = (int) (string) ($rules['tax_annual_liga2_eur'] ?? '2500000');
		$taxAnnualLiga3 = (int) (string) ($rules['tax_annual_liga3_eur'] ?? '1000000');
		$insolvencyBudgetThreshold = (int) (string) ($rules['insolvency_budget_threshold_eur'] ?? '-20000000');
		$insolvencyReleaseBudget = (int) (string) ($rules['insolvency_release_budget_eur'] ?? '1000000');

		$taxTier = self::getLeagueTier($leagueRow);
		$taxAmount = 0;
		if ($taxTier === 1) $taxAmount = max(0, $taxAnnualLiga1);
		if ($taxTier === 2) $taxAmount = max(0, $taxAnnualLiga2);
		if ($taxTier === 3) $taxAmount = max(0, $taxAnnualLiga3);
		if ($taxAmount < 1) {
			return;
		}

		$teams = $db->querySelect('id,name,finanz_budget', 'verein', 'liga_id = %d AND status = 1', $leagueId);
		while ($team = $teams->fetch_array()) {
			$teamId = (int) $team['id'];
			if ($teamId < 1) {
				continue;
			}

            $taxReceipt=null;
            if (ClubProtectionService::ready($db)) {
                $taxReceipt=ClubProtectionService::settleTax($websoccer,$db,$teamId,$leagueId,$seasonId,$federationId,$taxAmount);
                if (!$taxReceipt || $taxReceipt['payer']==='system') continue;
            } else {
            // The federation keeps the same tax receipt, funded by the system while the club is protected.
            if (LeagueVisibilityService::clubUnderProtection($db,$teamId)) {
                FederationDataService::ensureSchema($db);
                FinanceSeasonSettlementService::once($db,'protected_club_tax',$seasonId,$teamId,
                    static function()use($websoccer,$db,$federationId,$leagueId,$teamId,$taxAmount):void {
                        FederationDataService::distributeIncomeWithSink($websoccer,$db,$federationId,$leagueId,$teamId,$taxAmount,
                            'income_tax','Vom System übernommene jährliche Verbandsabgabe',[],true);
                    });
                continue;
            }
            if (RmdSpotlightService::query($db,"SELECT 1 FROM finance_season_settlement
                WHERE kind='protected_club_tax' AND season_id=? AND reference_id=?",[$seasonId,$teamId])) continue;

			// Exactly once per club and season. A repeated schedule-generator
			// or scheduler run is therefore harmless.
			$created = BankAccountDataService::bookDebit(
				$websoccer,
				$db,
				$teamId,
				$taxAmount,
				'tax_annual_subject',
				getConfig('projectname'),
				array(
					'source_system' => 'federation_license',
					'reference_type' => 'league',
					'reference_id' => $leagueId,
					'season_id' => $seasonId,
					'idempotency_key' => 'license-fee:' . $seasonId . ':' . $teamId,
				)
			);
			if (!$created) {
				continue;
			}

            }
			// Inbox notification for the manager.
			self::sendInboxTaxMessageToTeamManager($db, $teamId, $leagueRow, (string) ($team['name'] ?? ''), $taxAmount);

			if (class_exists('FederationDataService')) {
				FederationDataService::emitAssociationMessage(
					$db,
					array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
					'tax_annual',
					'de',
					array(
						'ma1' => (string) $team['name'],
						'betrag' => (string) $taxAmount,
						'liga' => (string) $leagueRow['name']
					),
					'tax'
				);

				FederationDataService::addSocialEvent($db, $federationId, 'tax_annual',
					'Jaehrliche Verbandsabgabe',
					$team['name'] . ' zahlt ' . $taxAmount . ' EUR jaehrliche Abgabe.');
				$fundFlow = $taxReceipt['flow']??FederationDataService::distributeIncomeWithSink(
					$websoccer,
					$db,
					$federationId,
					$leagueId,
					$teamId,
					$taxAmount,
					'income_tax',
					'Steuereinnahme aus jaehrlicher Verbandsabgabe',
					array()
				);
				FederationDataService::emitAssociationMessage(
					$db,
					array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
					'fund_income',
					'de',
					array(
						'ma1' => (string) $team['name'],
						'betrag' => (string) ($fundFlow['income'] ?? 0),
						'liga' => (string) $leagueRow['name']
					),
					'tax'
				);
				FederationDataService::emitAssociationMessage(
					$db,
					array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
					'fund_redistribution',
					'de',
					array(
						'ma1' => (string) $team['name'],
						'betrag' => (string) ($fundFlow['payout'] ?? 0),
						'liga' => (string) $leagueRow['name']
					),
					'tax'
				);
				FederationDataService::emitAssociationMessage(
					$db,
					array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
					'fund_admin_sink',
					'de',
					array(
						'ma1' => (string) $team['name'],
						'betrag' => (string) ($fundFlow['sink'] ?? 0),
						'liga' => (string) $leagueRow['name']
					),
					'tax'
				);
				FederationDataService::addSocialEvent(
					$db,
					$federationId,
					'fund_flow_tax',
					'Verbandskasse: Steuerfluss',
					'Einnahme: ' . (int) ($fundFlow['income'] ?? 0) . ' EUR, Umverteilung: ' . (int) ($fundFlow['payout'] ?? 0) . ' EUR, Verwaltung/Sink: ' . (int) ($fundFlow['sink'] ?? 0) . ' EUR.'
				);
			}

			// Refresh current budget after tax.
			$teamBudgetAfterTax = 0;
			$budgetRes = $db->querySelect('finanz_budget', 'verein', 'id = %d', $teamId, 1);
			if ($budgetRes) {
				$budgetRow = $budgetRes->fetch_array();
				$teamBudgetAfterTax = (int) ($budgetRow['finanz_budget'] ?? 0);
				$budgetRes->free();
			}

			if ($teamBudgetAfterTax < $insolvencyBudgetThreshold) {
				// Create insolvency administration state record (once per season).
				self::activateInsolvencyAdministration($websoccer, $db, $federationId, $seasonId, $leagueId, $teamId, $leagueRow, $taxAmount);
			}
		}
		$teams->free();

		// Keep release records in sync (optional lazy release).
		self::releaseIfEnoughBudget($db, $federationId, $seasonId, $leagueId, $insolvencyReleaseBudget);
	}

	private static function isFirstSeasonForLeague(DbConnection $db, int $leagueId, int $seasonId): bool {
		$countRes = $db->querySelect(
			'COUNT(*) AS hits',
			'saison',
			'liga_id = %d AND id != %d',
			array($leagueId, $seasonId),
			1
		);
		$countRow = $countRes ? $countRes->fetch_array() : null;
		if ($countRes) {
			$countRes->free();
		}
		return ((int) ($countRow['hits'] ?? 0) === 0);
	}

	private static function activateInsolvencyAdministration(
		WebSoccer $websoccer,
		DbConnection $db,
		int $federationId,
		int $seasonId,
		int $leagueId,
		int $teamId,
		array $leagueRow,
		int $taxAmount
	): void {
		// Already active for this season?
		$existing = $db->querySelect('id,released_at', self::TABLE_INSOLVENCY_STATE,
			'season_id = %d AND team_id = %d AND released_at = \'0\'',
			array($seasonId, $teamId), 1);
		$row = $existing ? $existing->fetch_array() : null;
		if ($existing) $existing->free();
		if ($row) {
			return;
		}

		$now = (int)getNowAsTimestamp();
		$rules = FederationDataService::getFederationRulesByFederationId($db, $federationId);
		$ultimatumDays = (int) (string) ($rules['insolvency_ultimatum_days'] ?? '3');
		$ultimatumDays = max(1, min(30, $ultimatumDays));
		$ultimatumUntil = $now + ($ultimatumDays * 86400);
		$db->queryInsert(array(
			'federation_id' => (string) $federationId,
			'season_id' => (string) $seasonId,
			'league_id' => (string) $leagueId,
			'team_id' => (string) $teamId,
			'activated_at' => (string) $now,
			'released_at' => '0',
			'ultimatum_until' => (string) $ultimatumUntil,
			'ultimatum_notified_at' => (string) $now,
			'players_auctioned_at' => '0',
		), self::TABLE_INSOLVENCY_STATE);

		// Messaging: federation + inbox.
		$team = TeamsDataService::getTeamById($websoccer, $db, $teamId);
		if (!isset($team['team_name'])) {
			// Fallback: use verein
			$tmp = $db->querySelect('name', 'verein', 'id = %d', $teamId, 1);
			$trow = $tmp->fetch_array();
			$tmp->free();
			$team['team_name'] = $trow['name'] ?? '';
		}

		if (class_exists('FederationDataService')) {
			FederationDataService::emitAssociationMessage(
				$db,
				array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
				'insolvency_administration',
				'de',
				array('ma1' => (string) $team['team_name'], 'liga' => (string) $leagueRow['name']),
				'insolvency'
			);
			FederationDataService::emitAssociationMessage(
				$db,
				array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
				'insolvency_transfer_ban_imposed',
				'de',
				array('ma1' => (string) $team['team_name'], 'liga' => (string) $leagueRow['name']),
				'insolvency'
			);
			FederationDataService::emitAssociationMessage(
				$db,
				array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
				'insolvency_ultimatum_started',
				'de',
				array(
					'ma1' => (string) $team['team_name'],
					'ma2' => date('d.m.Y H:i', $ultimatumUntil),
					'liga' => (string) $leagueRow['name'],
				),
				'insolvency'
			);
			FederationDataService::addSocialEvent($db, $federationId, 'insolvency_administration',
				'Zwangsverwaltung',
				$team['team_name'] . ' wird unter Zwangsverwaltung gestellt.');
			FederationDataService::addSocialEvent($db, $federationId, 'insolvency_transfer_ban_imposed',
				'Transfersperre (Finanzordnung)',
				'Gegen ' . $team['team_name'] . ' wurde eine Transfersperre verhängt.');
			FederationDataService::addSocialEvent($db, $federationId, 'insolvency_ultimatum_started',
				'Ultimatum (Finanzordnung)',
				'Ultimatum für ' . $team['team_name'] . ' bis ' . date('d.m.Y H:i', $ultimatumUntil) . ' (Transfersperre/Kreditverbot).');
		}

		self::sendInboxUltimatumMessageToTeamManager($db, $teamId, $leagueRow, $team['team_name'], $ultimatumUntil, $ultimatumDays);
		self::sendInboxTransferBanImposedMessageToTeamManager($db, $teamId, $leagueRow, $team['team_name']);

		// IMPORTANT: No players are auctioned immediately. The federation must grant an ultimatum period first.
	}

	/**
	 * Processes active insolvency administrations:
	 * - releases clubs when budget >= release threshold
	 * - after ultimatum expires, auctions players if budget is still below 0
	 *
	 * This is executed from cron jobs (e.g. ExecuteTransfersJob) to ensure it runs automatically.
	 */
	public static function processInsolvencyUltimatums(WebSoccer $websoccer, DbConnection $db): void {
		if (!class_exists('FederationDataService')) {
			return;
		}
		self::ensureSchema($db);
		FederationDataService::bootstrap($db);

		$now = (int)getNowAsTimestamp();
		$fromTable = self::TABLE_INSOLVENCY_STATE . " AS X INNER JOIN saison AS S ON S.id = X.season_id";
		$res = $db->querySelect('X.*', $fromTable, "X.released_at = '0' AND S.beendet = '0' ORDER BY X.id ASC", array(), 500);
		while ($state = $res->fetch_array()) {
			$stateId = (int) ($state['id'] ?? 0);
			$federationId = (int) ($state['federation_id'] ?? 0);
			$leagueId = (int) ($state['league_id'] ?? 0);
			$teamId = (int) ($state['team_id'] ?? 0);
			if ($stateId < 1 || $federationId < 1 || $leagueId < 1 || $teamId < 1) {
				continue;
			}

			$rules = FederationDataService::getFederationRulesByFederationId($db, $federationId);
			$releaseBudget = (int) (string) ($rules['insolvency_release_budget_eur'] ?? '1000000');

			// Current budget
			$budgetRes = $db->querySelect('finanz_budget,name', 'verein', 'id = %d AND status = 1', $teamId, 1);
			$teamRow = $budgetRes ? $budgetRes->fetch_array() : null;
			if ($budgetRes) $budgetRes->free();
			if (!$teamRow) {
				continue;
			}
			$currentBudget = (int) ($teamRow['finanz_budget'] ?? 0);
			$teamName = (string) ($teamRow['name'] ?? '');

			// Release?
			if ($currentBudget >= $releaseBudget) {
				$db->queryUpdate(array('released_at' => (string) $now), self::TABLE_INSOLVENCY_STATE, 'id = %d', $stateId);
				$leagueRow = self::getLeagueRowById($db, $leagueId);
				if ($leagueRow) {
					FederationDataService::emitAssociationMessage($db,
						array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
						'insolvency_rescued', 'de',
						array('ma1' => $teamName, 'liga' => (string) $leagueRow['name']),
						'insolvency'
					);
					FederationDataService::emitAssociationMessage($db,
						array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
						'insolvency_transfer_ban_lifted', 'de',
						array('ma1' => $teamName, 'liga' => (string) $leagueRow['name']),
						'insolvency'
					);
				}
				FederationDataService::addSocialEvent($db, $federationId, 'insolvency_rescued',
					'Entwarnung (Finanzordnung)',
					$teamName . ' hat die Auflagen erfüllt. Transfersperre/Zwangsverwaltung aufgehoben.');
				FederationDataService::addSocialEvent($db, $federationId, 'insolvency_transfer_ban_lifted',
					'Transfersperre aufgehoben (Finanzordnung)',
					'Die Transfersperre für ' . $teamName . ' wurde aufgehoben.');
				self::sendInboxRescuedMessageToTeamManager($db, $teamId, $leagueRow ?: array('name' => ''), $teamName);
				self::sendInboxTransferBanLiftedMessageToTeamManager($db, $teamId, $leagueRow ?: array('name' => ''), $teamName);
				continue;
			}

			$ultimatumUntil = (int) ($state['ultimatum_until'] ?? 0);
			$playersAuctionedAt = (int) ($state['players_auctioned_at'] ?? 0);
			if ($ultimatumUntil > 0 && $now >= $ultimatumUntil && $playersAuctionedAt === 0) {
				// Ultimatum expired: if still below 0, federation auctions players.
				$leagueRow = self::getLeagueRowById($db, $leagueId);
				if ($leagueRow) {
					FederationDataService::emitAssociationMessage($db,
						array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
						'insolvency_ultimatum_expired', 'de',
						array('ma1' => $teamName, 'liga' => (string) $leagueRow['name']),
						'insolvency'
					);
				}

				if ($currentBudget < 0) {
					self::auctionPlayersToReachNonNegativeBudget($websoccer, $db, $federationId, $leagueId, $teamId, $currentBudget);
					if ($leagueRow) {
						FederationDataService::emitAssociationMessage($db,
							array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
							'insolvency_players_auctioned', 'de',
							array('ma1' => $teamName, 'liga' => (string) $leagueRow['name']),
							'insolvency'
						);
					}
					FederationDataService::addSocialEvent($db, $federationId, 'insolvency_players_auctioned',
						'Spieler freigegeben (Finanzordnung)',
						'Spieler von ' . $teamName . ' wurden freigegeben und werden per Auktion angeboten.');
				}

				$db->queryUpdate(array('players_auctioned_at' => (string) $now), self::TABLE_INSOLVENCY_STATE, 'id = %d', $stateId);
				self::sendInboxUltimatumExpiredMessageToTeamManager($db, $teamId, $leagueRow ?: array('name' => ''), $teamName);
			}
		}
		$res->free();
	}

	private static function getLeagueRowById(DbConnection $db, int $leagueId): ?array {
		$r = $db->querySelect('id,name,land,country_code', 'liga', 'id = %d', (int) $leagueId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		return $row ? $row : null;
	}

	private static function auctionPlayersToReachNonNegativeBudget(
		WebSoccer $websoccer,
		DbConnection $db,
		int $federationId,
		int $leagueId,
		int $teamId,
		int $currentBudget
	): void {
		$rules = FederationDataService::getFederationRulesByFederationId($db, $federationId);
		$maxPlayersToRemove = (int) (string) ($rules['insolvency_max_players_removed'] ?? '5');
		$auctionDurationHours = (int) (string) ($rules['insolvency_auction_duration_hours'] ?? '24');
		$auctionDurationHours = max(1, min(168, $auctionDurationHours));
		$auctionStartTs = getNowAsTimestamp();
		$auctionEndTs = $auctionStartTs + ($auctionDurationHours * 3600);

		// Select players to remove: highest market value first.
		$playerRes = $db->querySelect(
			'id,vorname,nachname,kunstname,marktwert,vertrag_spiele,vertrag_gehalt,vertrag_torpraemie,vertrag_einsatzpraemie,vertrag_vorlagenpraemie,vertrag_titelpraemie,vertrag_zu_null_praemie,vertrag_ausstiegsklausel',
			'spieler',
			'verein_id = %d AND status = \'1\' AND lending_fee = 0',
			$teamId,
			200
		);

		$players = array();
		while ($p = $playerRes->fetch_array()) {
			$p['market_value_int'] = (int) ($p['marktwert'] ?? 0);
			$players[] = $p;
		}
		$playerRes->free();

		usort($players, function ($a, $b) {
			return (int) ($b['market_value_int'] ?? 0) <=> (int) ($a['market_value_int'] ?? 0);
		});

		$expectedBudget = $currentBudget;
		$removedCount = 0;
		foreach ($players as $p) {
			if ($removedCount >= $maxPlayersToRemove) {
				break;
			}
			if ($expectedBudget >= 0) {
				break;
			}
			$playerId = (int) $p['id'];
			if ($playerId < 1) {
				continue;
			}

			$teamSize = TeamsDataService::getTeamSize($websoccer, $db, $teamId);
			if ($teamSize <= getConfig('transfermarket_min_teamsize')) {
				break;
			}

			$marktwert = (int) ($p['marktwert'] ?? 0);
			$expectedBudget += max(0, $marktwert);

			$minBid = max(PlayerAuctionDataService::getDefaultMinBid(), (int) floor($marktwert / 2));

			$db->queryInsert(array(
				'player_id' => (string) $playerId,
				'start_ts' => (string) $auctionStartTs,
				'end_ts' => (string) $auctionEndTs,
				'min_bid' => '0',
				'max_bid' => '0',
				'contract_matches' => (string) max(1, (int) ($p['vertrag_spiele'] ?? 1)),
				'contract_salary' => (string) max(0, (int) ($p['vertrag_gehalt'] ?? 0)),
				'contract_goalbonus' => (string) max(0, (int) ($p['vertrag_torpraemie'] ?? 0)),
				'contract_appearance_bonus' => (string) max(0, (int) ($p['vertrag_einsatzpraemie'] ?? 0)),
				'contract_assist_bonus' => (string) max(0, (int) ($p['vertrag_vorlagenpraemie'] ?? 0)),
				'contract_title_bonus' => (string) max(0, (int) ($p['vertrag_titelpraemie'] ?? 0)),
				'contract_clean_sheet_bonus' => (string) max(0, (int) ($p['vertrag_zu_null_praemie'] ?? 0)),
				'contract_release_clause' => (string) max(0, (int) ($p['vertrag_ausstiegsklausel'] ?? 0)),
				'status' => 'active',
				'seller_team_id' => (string) $teamId,
				'processed_ts' => '0',
			), 'player_auction');

			// Remove player from club immediately (stop paying salaries).
			$db->queryUpdate(
				array(
					'verein_id' => '',
					'vertrag_spiele' => '0',
					'transfermarkt' => '0',
					'transfer_start' => '0',
					'transfer_ende' => '0',
					'transfer_mindestgebot' => '0',
				),
				'spieler',
				'id = %d',
				$playerId
			);
			if (class_exists('PlayerAuctionDataService')) {
				PlayerAuctionDataService::removeFromTransferMarket($db, $playerId);
			}

			$removedCount++;
		}
	}

	private static function releaseIfEnoughBudget(DbConnection $db, int $federationId, int $seasonId, int $leagueId, int $releaseBudget): void {
		// Lazy release: mark released when budget is high enough.
		$result = $db->querySelect('team_id', self::TABLE_INSOLVENCY_STATE,
			'season_id = %d AND released_at = \'0\'',
			array($seasonId), 200);
		if (!$result) {
			return;
		}
		while ($row = $result->fetch_array()) {
			$teamId = (int) $row['team_id'];
			if ($teamId < 1) continue;
			$budgetRes = $db->querySelect('finanz_budget', 'verein', 'id = %d', $teamId, 1);
			$budget = (int) ($budgetRes ? $budgetRes->fetch_array()['finanz_budget'] : 0);
			if ($budgetRes) $budgetRes->free();
			if ($budget >= $releaseBudget) {
				$db->queryUpdate(array('released_at' => (string)getNowAsTimestamp()), self::TABLE_INSOLVENCY_STATE,
					'season_id = %d AND team_id = %d', array($seasonId, $teamId));
			}
		}
		$result->free();
	}

	/**
	 * Tries to release all currently active insolvency administrations if their budget is already high enough.
	 * This is mainly used after auctions settled (budget can change).
	 */
	public static function releaseInsolvencyAdministrationsIfPossible(DbConnection $db): void {
		if (!class_exists('FederationDataService')) {
			return;
		}
		self::ensureSchema($db);

		$fromTable = self::TABLE_INSOLVENCY_STATE . ' AS X INNER JOIN saison AS S ON S.id = X.season_id';
		$whereCondition = "X.released_at = '0' AND S.beendet = '0'";
		$states = $db->querySelect('X.id,X.federation_id,X.season_id,X.team_id', $fromTable, $whereCondition, array(), 200);

		$releaseBudgetCache = array(); // federation_id => releaseBudget
		$now = (int)getNowAsTimestamp();

		while ($st = $states->fetch_array()) {
			$federationId = (int) ($st['federation_id'] ?? 0);
			$teamId = (int) ($st['team_id'] ?? 0);
			$stateId = (int) ($st['id'] ?? 0);
			if ($federationId < 1 || $teamId < 1 || $stateId < 1) {
				continue;
			}

			if (!isset($releaseBudgetCache[$federationId])) {
				$rules = FederationDataService::getFederationRulesByFederationId($db, $federationId);
				$releaseBudgetCache[$federationId] = (int) (string) ($rules['insolvency_release_budget_eur'] ?? '1000000');
			}

			$budgetRes = $db->querySelect('finanz_budget', 'verein', 'id = %d AND status = 1', $teamId, 1);
			$budgetRow = $budgetRes ? $budgetRes->fetch_array() : null;
			if ($budgetRes) $budgetRes->free();
			$currentBudget = (int) ($budgetRow['finanz_budget'] ?? 0);

			if ($currentBudget >= $releaseBudgetCache[$federationId]) {
				$db->queryUpdate(array('released_at' => (string) $now), self::TABLE_INSOLVENCY_STATE, 'id = %d', $stateId);
			}
		}
		$states->free();
	}

	/**
	 * Checks whether the club currently has active insolvency administration.
	 * Also lazily releases the administration if budget is already above the federation's release threshold.
	 */
	public static function isInsolvencyAdminActive(DbConnection $db, int $teamId): bool {
		$teamId = (int) $teamId;
		if ($teamId < 1) return false;

		$season = $db->querySelect('id,liga_id', 'saison', 'beendet = \'0\' AND liga_id = (SELECT liga_id FROM verein WHERE id = %d AND status = 1)', $teamId, 1);
		$seasonRow = $season ? $season->fetch_array() : null;
		if ($season) $season->free();
		if (!$seasonRow) return false;

		$seasonId = (int) $seasonRow['id'];
		$leagueId = (int) $seasonRow['liga_id'];

		$stateRes = $db->querySelect('federation_id,released_at', self::TABLE_INSOLVENCY_STATE,
			'season_id = %d AND team_id = %d AND released_at = \'0\'',
			array($seasonId, $teamId), 1);
		$stateRow = $stateRes ? $stateRes->fetch_array() : null;
		if ($stateRes) $stateRes->free();
		if (!$stateRow) return false;

		$federationId = (int) ($stateRow['federation_id'] ?? 0);
		if ($federationId < 1) return false;

		$rules = FederationDataService::getFederationRulesByFederationId($db, $federationId);
		$releaseBudget = (int) (string) ($rules['insolvency_release_budget_eur'] ?? '1000000');

		$budgetRes = $db->querySelect('finanz_budget', 'verein', 'id = %d AND status = 1', $teamId, 1);
		$budgetRow = $budgetRes ? $budgetRes->fetch_array() : null;
		if ($budgetRes) $budgetRes->free();
		$currentBudget = (int) ($budgetRow['finanz_budget'] ?? 0);

		if ($currentBudget >= $releaseBudget) {
			$db->queryUpdate(array('released_at' => (string)getNowAsTimestamp()), self::TABLE_INSOLVENCY_STATE,
				'season_id = %d AND team_id = %d AND released_at = \'0\'', array($seasonId, $teamId));
			return false;
		}

		// Still active.
		return true;
	}

	private static function getResponsibleFederationId(DbConnection $db, int $leagueId): int {
		if (!class_exists('FederationDataService')) {
			return 0;
		}
		$assoc = FederationDataService::getResponsibleAssociation($db, array(
			'league_id' => (int) $leagueId,
			'scope' => 'national'
		));
		return isset($assoc['primary']['id']) ? (int) $assoc['primary']['id'] : 0;
	}

	private static function getLeagueTier(array $leagueRow): int {
		$name = strtolower(trim((string) ($leagueRow['name'] ?? '')));
		if ($name === '') return 1;

		// League names are localized, so use patterns (similar to infrastructure sanctions approach).
		// Tier 3 patterns
		$patterns3 = array('3.', ' third', 'tercera', 'serie c', 'ligue 3');
		foreach ($patterns3 as $p) {
			if (strpos($name, $p) !== false) return 3;
		}

		// Tier 2 patterns
		$patterns2 = array('2.', ' ii', 'second', 'segunda', 'serie b', 'ligue 2', 'championship');
		foreach ($patterns2 as $p) {
			if (strpos($name, $p) !== false) return 2;
		}

		return 1;
	}

	private static function sendInboxMessageToTeamManager(DbConnection $db, int $teamId, array $leagueRow, string $teamName): void {
		$result = $db->querySelect('COALESCE(user_id_actual,user_id) AS uid,name', 'verein', 'id = %d', (int) $teamId, 1);
		$team = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		if (!$team || (int) ($team['uid'] ?? 0) < 1) {
			return;
		}

		$lines = array();
		$lines[] = 'Offizielle Verbandsmitteilung zur Finanzordnung.';
		$lines[] = 'Verein: ' . (string) ($team['name'] ?? $teamName);
		$lines[] = 'Liga: ' . (string) ($leagueRow['name'] ?? '');
		$lines[] = 'Maessnahmen: Zwangsverwaltung (Vertragsverhandlungen und Transfers sind blockiert).';
		$lines[] = 'Spieler werden ueber Spieler-Auktionen angeboten.';

		$columns = array(
			'empfaenger_id' => (string) (int) $team['uid'],
			'absender_id' => '',
			'absender_name' => 'Verband',
			'datum' => (string) getNowAsTimestamp(),
			'betreff' => substr('Verbandsentscheidung Finanzordnung', 0, 50),
			'nachricht' => implode("\n", $lines),
			'gelesen' => '0',
			'typ' => 'eingang'
		);
		$db->queryInsert($columns, 'briefe');
	}

	private static function sendInboxTaxMessageToTeamManager(DbConnection $db, int $teamId, array $leagueRow, string $teamName, int $taxAmount): void {
		$result = $db->querySelect('COALESCE(user_id_actual,user_id) AS uid,name', 'verein', 'id = %d', (int) $teamId, 1);
		$team = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		if (!$team || (int) ($team['uid'] ?? 0) < 1) {
			return;
		}

		$lines = array();
		$lines[] = 'Offizielle Verbandsmitteilung zur Finanzordnung.';
		$lines[] = 'Verein: ' . (string) ($team['name'] ?? $teamName);
		$lines[] = 'Liga: ' . (string) ($leagueRow['name'] ?? '');
		$lines[] = 'Massnahme: Jaehrliche Verbandsabgabe (Steuer) - ' . (string) $taxAmount . ' EUR.';

		$columns = array(
			'empfaenger_id' => (string) (int) $team['uid'],
			'absender_id' => '',
			'absender_name' => 'Verband',
			'datum' => (string) getNowAsTimestamp(),
			'betreff' => substr('Verbandsentscheidung Finanzordnung - Steuer', 0, 50),
			'nachricht' => implode("\n", $lines),
			'gelesen' => '0',
			'typ' => 'eingang'
		);
		$db->queryInsert($columns, 'briefe');
	}

	private static function sendInboxUltimatumMessageToTeamManager(DbConnection $db, int $teamId, array $leagueRow, string $teamName, int $ultimatumUntil, int $ultimatumDays): void {
		$result = $db->querySelect('COALESCE(user_id_actual,user_id) AS uid,name', 'verein', 'id = %d', (int) $teamId, 1);
		$team = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		if (!$team || (int) ($team['uid'] ?? 0) < 1) {
			return;
		}

		$lines = array();
		$lines[] = 'Offizielle Verbandsmitteilung zur Finanzordnung.';
		$lines[] = 'Verein: ' . (string) ($team['name'] ?? $teamName);
		$lines[] = 'Liga: ' . (string) ($leagueRow['name'] ?? '');
		$lines[] = 'Zwangsverwaltung aktiv: Transfers und Vertragsverhandlungen sind gesperrt.';
		$lines[] = 'Ultimatum: Sie haben ' . (string) $ultimatumDays . ' Tage Zeit, das Budget eigenständig zu verbessern.';
		$lines[] = 'Frist bis: ' . date('d.m.Y H:i', $ultimatumUntil);
		$lines[] = 'WICHTIG: Während des Ultimatums dürfen keine Kredite aufgenommen werden.';
		$lines[] = 'Nach Ablauf kann der Verband Spieler freigeben und über Auktionen anbieten.';

		$columns = array(
			'empfaenger_id' => (string) (int) $team['uid'],
			'absender_id' => '',
			'absender_name' => 'Verband',
			'datum' => (string) getNowAsTimestamp(),
			'betreff' => substr('Finanzordnung: Ultimatum', 0, 50),
			'nachricht' => implode("\n", $lines),
			'gelesen' => '0',
			'typ' => 'eingang'
		);
		$db->queryInsert($columns, 'briefe');
	}

	private static function sendInboxUltimatumExpiredMessageToTeamManager(DbConnection $db, int $teamId, array $leagueRow, string $teamName): void {
		$result = $db->querySelect('COALESCE(user_id_actual,user_id) AS uid,name', 'verein', 'id = %d', (int) $teamId, 1);
		$team = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		if (!$team || (int) ($team['uid'] ?? 0) < 1) {
			return;
		}
		$lines = array();
		$lines[] = 'Offizielle Verbandsmitteilung zur Finanzordnung.';
		$lines[] = 'Verein: ' . (string) ($team['name'] ?? $teamName);
		$lines[] = 'Liga: ' . (string) ($leagueRow['name'] ?? '');
		$lines[] = 'Das Ultimatum ist abgelaufen. Der Verband kann nun Spieler freigeben (Auktionen).';

		$columns = array(
			'empfaenger_id' => (string) (int) $team['uid'],
			'absender_id' => '',
			'absender_name' => 'Verband',
			'datum' => (string) getNowAsTimestamp(),
			'betreff' => substr('Finanzordnung: Ultimatum abgelaufen', 0, 50),
			'nachricht' => implode("\n", $lines),
			'gelesen' => '0',
			'typ' => 'eingang'
		);
		$db->queryInsert($columns, 'briefe');
	}

	private static function sendInboxRescuedMessageToTeamManager(DbConnection $db, int $teamId, array $leagueRow, string $teamName): void {
		$result = $db->querySelect('COALESCE(user_id_actual,user_id) AS uid,name', 'verein', 'id = %d', (int) $teamId, 1);
		$team = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		if (!$team || (int) ($team['uid'] ?? 0) < 1) {
			return;
		}
		$lines = array();
		$lines[] = 'Offizielle Verbandsmitteilung zur Finanzordnung.';
		$lines[] = 'Verein: ' . (string) ($team['name'] ?? $teamName);
		$lines[] = 'Liga: ' . (string) ($leagueRow['name'] ?? '');
		$lines[] = 'Entwarnung: Zwangsverwaltung und Transfersperre wurden aufgehoben.';

		$columns = array(
			'empfaenger_id' => (string) (int) $team['uid'],
			'absender_id' => '',
			'absender_name' => 'Verband',
			'datum' => (string) getNowAsTimestamp(),
			'betreff' => substr('Finanzordnung: Entwarnung', 0, 50),
			'nachricht' => implode("\n", $lines),
			'gelesen' => '0',
			'typ' => 'eingang'
		);
		$db->queryInsert($columns, 'briefe');
	}

	private static function sendInboxTransferBanImposedMessageToTeamManager(DbConnection $db, int $teamId, array $leagueRow, string $teamName): void {
		$result = $db->querySelect('COALESCE(user_id_actual,user_id) AS uid,name', 'verein', 'id = %d', (int) $teamId, 1);
		$team = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		if (!$team || (int) ($team['uid'] ?? 0) < 1) {
			return;
		}

		$lines = array();
		$lines[] = 'Offizielle Verbandsmitteilung zur Finanzordnung.';
		$lines[] = 'Verein: ' . (string) ($team['name'] ?? $teamName);
		$lines[] = 'Liga: ' . (string) ($leagueRow['name'] ?? '');
		$lines[] = 'Status: Transfersperre wurde verhängt.';
		$lines[] = 'Bis auf weiteres sind alle Transferaktivitäten gesperrt.';

		$columns = array(
			'empfaenger_id' => (string) (int) $team['uid'],
			'absender_id' => '',
			'absender_name' => 'Verband',
			'datum' => (string) getNowAsTimestamp(),
			'betreff' => substr('Finanzordnung: Transfersperre verhängt', 0, 50),
			'nachricht' => implode("\n", $lines),
			'gelesen' => '0',
			'typ' => 'eingang'
		);
		$db->queryInsert($columns, 'briefe');
	}

	private static function sendInboxTransferBanLiftedMessageToTeamManager(DbConnection $db, int $teamId, array $leagueRow, string $teamName): void {
		$result = $db->querySelect('COALESCE(user_id_actual,user_id) AS uid,name', 'verein', 'id = %d', (int) $teamId, 1);
		$team = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		if (!$team || (int) ($team['uid'] ?? 0) < 1) {
			return;
		}

		$lines = array();
		$lines[] = 'Offizielle Verbandsmitteilung zur Finanzordnung.';
		$lines[] = 'Verein: ' . (string) ($team['name'] ?? $teamName);
		$lines[] = 'Liga: ' . (string) ($leagueRow['name'] ?? '');
		$lines[] = 'Status: Transfersperre wurde aufgehoben.';
		$lines[] = 'Transferaktivitäten sind wieder freigegeben.';

		$columns = array(
			'empfaenger_id' => (string) (int) $team['uid'],
			'absender_id' => '',
			'absender_name' => 'Verband',
			'datum' => (string) getNowAsTimestamp(),
			'betreff' => substr('Finanzordnung: Transfersperre aufgehoben', 0, 50),
			'nachricht' => implode("\n", $lines),
			'gelesen' => '0',
			'typ' => 'eingang'
		);
		$db->queryInsert($columns, 'briefe');
	}

	private static function hasTable(DbConnection $db, string $table): bool {
		$result = $db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string($table) . "'");
		$exists = ($result && $result->num_rows > 0);
		if ($result) $result->free();
		return $exists;
	}

	private static function hasColumn(DbConnection $db, string $table, string $column): bool {
		$result = $db->connection->query(
			"SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string($column) . "'"
		);
		$exists = ($result && $result->num_rows > 0);
		if ($result) $result->free();
		return $exists;
	}
}

?>
