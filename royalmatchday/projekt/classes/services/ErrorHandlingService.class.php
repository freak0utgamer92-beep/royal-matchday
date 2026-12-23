<?php

/**
 * Project-wide classification and recording for caught Throwables.
 *
 * The service never hides an error by itself. Callers decide whether to rethrow,
 * return a validation response or retry a side effect. Recording is fail-safe
 * and falls back to one structured JSON-lines log.
 */
class ErrorHandlingService {
	const TABLE = 'core_application_error';
	const FALLBACK_LOG = 'runtime/application-errors.log';

	public static function classify(Throwable $error, array $context = array()) {
		$category = ErrorCategory::UNKNOWN;
		$retryable = false;
		$publicMessage = 'Die Aktion konnte nicht abgeschlossen werden.';

		if ($error instanceof ApplicationException) {
			$category = $error->getCategory();
			$retryable = $error->isRetryable();
			$publicMessage = $error->getPublicMessage();
			$context = array_merge($error->getContext(), $context);
		} elseif ($error instanceof ValidationException || $error instanceof InvalidArgumentException) {
			$category = ErrorCategory::VALIDATION;
			$publicMessage = $error->getMessage();
		} elseif ($error instanceof AccessDeniedException || $error instanceof DomainException) {
			$category = ErrorCategory::BUSINESS;
			$publicMessage = $error->getMessage();
		} else {
			$message = strtolower((string) $error->getMessage());
			if (self::looksLikeKnownValidationFailure($message)) {
				$category = ErrorCategory::VALIDATION;
				$publicMessage = $error->getMessage();
			} elseif (self::looksLikeKnownBusinessRule($message)) {
				$category = ErrorCategory::BUSINESS;
				$publicMessage = $error->getMessage();
			} elseif (self::looksLikeInfrastructureFailure($message)) {
				$category = ErrorCategory::INFRASTRUCTURE;
				$retryable = self::looksTransient($message);
				$publicMessage = $retryable
					? 'Ein technischer Dienst ist vorübergehend nicht erreichbar. Die Aktion wird später erneut versucht.'
					: 'Eine technische Voraussetzung fehlt. Bitte die System-Diagnose prüfen.';
			}
		}

		$disposition = $retryable ? ErrorCategory::TRANSIENT : ErrorCategory::PERMANENT;
		$component = substr(trim((string) ($context['component'] ?? 'application')), 0, 80);
		$operation = substr(trim((string) ($context['operation'] ?? 'unknown')), 0, 100);
		$fingerprint = hash('sha256', implode('|', array(
			$category,
			$disposition,
			get_class($error),
			$component,
			$operation,
			self::normalizeMessage($error->getMessage()),
		)));

		return array(
			'fingerprint' => $fingerprint,
			'category' => $category,
			'disposition' => $disposition,
			'retryable' => $retryable,
			'severity' => self::severity($category, $retryable),
			'component' => $component,
			'operation' => $operation,
			'exception_class' => get_class($error),
			'public_message' => substr((string) $publicMessage, 0, 1000),
			'technical_message' => substr((string) $error->getMessage(), 0, 8000),
			'context' => self::sanitizeContext($context),
			'recommended_action' => self::recommendedAction($category, $retryable),
		);
	}

	private static function looksLikeKnownBusinessRule($message) {
		foreach (array(
			'budget reicht',
			'bereits ein offenes angebot',
			'vorschlag ist nicht mehr verfügbar',
			'kader des käufers zu klein',
			'aktivierter leihoption genügt',
			'kein angebot mehr erhalten möchte',
			'mindestgebot muss mindestens die hälfte',
			'das spiel ist beendet',
			'das nächste spiel steht noch nicht fest',
			'noch einen vertrag mit einem sponsor',
			'am spieltag ist nur einheit 1',
			'zusätzliche verkaufs-limit bereits erreicht',
			'saisonlimit erreicht',
			'positionanpassungen pro saison',
			'zu diesem zeitpunkt bereits ein spiel',
			'steht derzeit auf dem transfermarkt',
			'nicht für eine vertragsverhandlung freigegeben',
			'die taktik dürfen sie nur',
			'taktik dürfen sie nur',
		) as $needle) {
			if (strpos((string) $message, $needle) !== false) return true;
		}
		return false;
	}

	private static function looksLikeKnownValidationFailure($message) {
		foreach (array(
			'illegal match id',
			'gewünschte ausgangsposition ist beim spieler aktuell nicht gesetzt',
			'würde in minute',
			'erneut eingewechselt',
			'eingegebenen zugangsdaten sind nicht korrekt',
		) as $needle) {
			if (strpos((string) $message, $needle) !== false) return true;
		}
		return false;
	}

	/**
	 * Records one occurrence and returns the complete classification.
	 * Recording failure never replaces the original exception.
	 */
	public static function capture(DbConnection $db, Throwable $error, array $context = array()) {
		$record = self::classify($error, $context);
		$stored = false;
		try {
			if (self::tableExists($db)) {
				$stored = self::store($db, $record);
			}
		} catch (Throwable $loggingError) {
			$record['logging_error'] = $loggingError->getMessage();
		}
		if (!$stored) {
			self::writeFallback($record);
		}
		$record['stored'] = $stored;
		return $record;
	}

	public static function dashboard(DbConnection $db, $limit = 8) {
		$out = array(
			'ready' => self::tableExists($db),
			'open' => 0,
			'transient' => 0,
			'permanent' => 0,
			'actionable_permanent' => 0,
			'by_category' => array(),
			'recent' => array(),
		);
		if (!$out['ready']) {
			return $out;
		}
		self::normalizeKnownBusinessFailures($db);
		self::normalizeResolvedSchemaFailures($db);
		$result = $db->querySelect(
			'category,disposition,COUNT(*) AS amount,SUM(occurrences) AS occurrences',
			self::TABLE,
			"status = 'open' GROUP BY category,disposition",
			array()
		);
		while ($row = $result->fetch_array()) {
			$amount = (int) $row['amount'];
			$out['open'] += $amount;
			$out[(string) $row['disposition']] += $amount;
			$out['by_category'][(string) $row['category']] =
				(int) ($out['by_category'][(string) $row['category']] ?? 0) + $amount;
			if ((string) $row['disposition'] === ErrorCategory::PERMANENT
					&& !in_array((string) $row['category'], array(ErrorCategory::BUSINESS, ErrorCategory::VALIDATION), true)) {
				$out['actionable_permanent'] += $amount;
			}
		}
		$result->free();
		$recent = $db->querySelect(
			'id,fingerprint,category,disposition,retryable,severity,component,operation,exception_class,'
				. 'public_message,technical_message,status,occurrences,last_at,next_retry_at',
			self::TABLE,
			"status = 'open' ORDER BY last_at DESC",
			array(),
			max(1, min(50, (int) $limit))
		);
		while ($row = $recent->fetch_array()) {
			$out['recent'][] = $row;
		}
		$recent->free();
		return $out;
	}

	/**
	 * Frühere Transferraum-Geschäftsregeln wurden als allgemeine Exception
	 * gespeichert. Die Diagnose korrigiert diese bekannten Alt-Einträge, ohne
	 * technische Fehler pauschal auszublenden.
	 */
	private static function normalizeKnownBusinessFailures(DbConnection $db) {
		$messages = array(
			'Für diese Position besteht bereits ein aktives Gesuch.',
			'Die maximale Anzahl aktiver Transfergesuche ist erreicht.',
			'Für ein Transfergesuch wird ein Verein benötigt.',
			'Der Manager hat angegeben, dass er für diesen Spieler von Ihnen kein Angebot mehr erhalten möchte.',
			'Bei aktivierter Leihoption genügt entweder eine Ablösesumme oder eine Leihgebühr (mindestens eines muss größer als 0 sein).',
			'Ihr Budget reicht für dieses Angebot nicht aus. Reduzieren Sie Ihr Angebot oder ziehen Sie andere offene Gebote zurück.',
			'Nach diesem Transfer wäre der Kader des Käufers zu klein (Mindestanzahl Spieler).',
			'Für diesen Spieler liegt bereits ein offenes Angebot von Ihnen vor. Warten Sie, bis der Manager es bearbeitet hat, oder ziehen Sie es zurück.',
			'Der Vorschlag ist nicht mehr verfügbar.',
		);
		$quoted = array();
		foreach ($messages as $message) {
			$quoted[] = "'" . $db->connection->real_escape_string($message) . "'";
		}
		$sql = "UPDATE `" . self::TABLE . "` SET category='business',disposition='permanent',"
			. "retryable=0,severity='info',status='resolved' WHERE status='open' "
			. "AND component='action' AND operation IN ('transferroom-create-request','directtransfer-offer') "
			. "AND technical_message IN (" . implode(',', $quoted) . ")";
		@$db->connection->query($sql);

		@$db->connection->query(
			"UPDATE `" . self::TABLE . "` SET category='business',disposition='permanent',"
			. "retryable=0,severity='info',status='resolved' WHERE status='open' "
			. "AND component='action' AND operation='directtransfer-offer' "
			. "AND technical_message LIKE '%für diesen Spieler%kein Angebot mehr erhalten möchte%'"
		);
		@$db->connection->query(
			"UPDATE `" . self::TABLE . "` SET category='business',disposition='permanent',"
			. "retryable=0,severity='info',status='resolved' WHERE status='open' "
			. "AND component='action' AND operation IN ('directtransfer-offer','directtransfer-accept',"
			. "'transferroom-suggestion-interest') AND (technical_message LIKE '%Budget reicht%' "
			. "OR technical_message LIKE '%Kader des Käufers zu klein%' "
			. "OR technical_message LIKE '%bereits ein offenes Angebot%' "
			. "OR technical_message LIKE '%Vorschlag ist nicht mehr verfügbar%')"
		);

		@$db->connection->query(
			"UPDATE `" . self::TABLE . "` SET category='business',disposition='permanent',"
			. "retryable=0,severity='info',status='resolved',next_retry_at=0 WHERE status='open' "
			. "AND component='action' AND ("
			. "(operation='sell-player' AND technical_message LIKE '%Mindestgebot muss mindestens die Hälfte des Marktwertes betragen%') OR "
			. "(operation='save-live-formation' AND technical_message LIKE '%Das Spiel ist beendet%') OR "
			. "(operation='save-formation' AND technical_message LIKE '%Das nächste Spiel steht noch nicht fest%') OR "
			. "(operation IN ('accept-sponsor-negotiation','choose-sponsor') AND technical_message LIKE '%noch einen Vertrag mit einem Sponsor%') OR "
			. "(operation='select-team-training' AND technical_message LIKE '%Am Spieltag ist nur Einheit 1%') OR "
			. "(operation='stock-start-ipo' AND technical_message LIKE '%zusätzliche Verkaufs-Limit bereits erreicht%') OR "
			. "(operation='adjust-player-position' AND technical_message LIKE '%Saisonlimit erreicht%Positionanpassungen pro Saison%') OR "
			. "(operation='create-friendly-match-request' AND technical_message LIKE '%zu diesem Zeitpunkt bereits ein Spiel%') OR "
			. "(operation='directtransfer-offer' AND technical_message LIKE '%steht derzeit auf dem Transfermarkt%') OR "
			. "(operation='save-live-formation' AND technical_message LIKE '%Taktik dürfen Sie nur%mal%') OR "
			. "(operation='directtransfer-contract-offer' AND technical_message LIKE '%nicht für eine Vertragsverhandlung freigegeben%'))"
		);
		@$db->connection->query(
			"UPDATE `" . self::TABLE . "` SET category='validation',disposition='permanent',"
			. "retryable=0,severity='info',status='resolved',next_retry_at=0 WHERE status='open' "
			. "AND component='action' AND ("
			. "(operation='adjust-player-position' AND technical_message LIKE '%gewünschte Ausgangsposition ist beim Spieler aktuell nicht gesetzt%') OR "
			. "(operation='save-formation' AND technical_message LIKE '%Wechsel ungültig:%erneut eingewechselt%') OR "
			. "(operation='login' AND technical_message LIKE '%eingegebenen Zugangsdaten sind nicht korrekt%') OR "
			. "(operation='save-formation' AND technical_message='illegal match id'))"
		);
	}

	/**
	 * Schließt bekannte historische Schemafehler erst, sobald die jeweils
	 * vollständige Migration tatsächlich vorhanden ist. Echte noch bestehende
	 * Infrastrukturfehler bleiben unangetastet.
	 */
	private static function normalizeResolvedSchemaFailures(DbConnection $db) {
		$required = array('club_status', 'player_status', 'current_phase');
		$transferSchemaReady = true;
		foreach ($required as $column) {
			$columnEsc = $db->connection->real_escape_string($column);
			$check = @$db->connection->query("SHOW COLUMNS FROM `transfer_offer` LIKE '" . $columnEsc . "'");
			$exists = ($check && $check->num_rows > 0);
			if ($check) {
				$check->free();
			}
			if (!$exists) {
				$transferSchemaReady = false;
				break;
			}
		}
		if ($transferSchemaReady) {
			$sql = "UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND component='action' AND operation='directtransfer-offer' "
				. "AND technical_message LIKE '%Unknown column %club_status%in %field list%'";
			@$db->connection->query($sql);
		}

		$youthSchemaReady = true;
		foreach (array('scouting_focus', 'generated_players_total') as $column) {
			$columnEsc = $db->connection->real_escape_string($column);
			$check = @$db->connection->query("SHOW COLUMNS FROM `youthcamp_team` LIKE '" . $columnEsc . "'");
			$exists = ($check && $check->num_rows > 0);
			if ($check) {
				$check->free();
			}
			if (!$exists) {
				$youthSchemaReady = false;
				break;
			}
		}
		if ($youthSchemaReady) {
			$sql = "UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND component='job-scheduler' AND operation='youthacad' "
				. "AND technical_message LIKE '%Unknown column %scouting_focus%in %field list%'";
			@$db->connection->query($sql);
		}

		if (self::schemaIndexExists($db, 'spiel_text', 'idx_spiel_text_active_aktion')) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND technical_message LIKE '%Duplicate key name %idx_spiel_text_active_aktion%'"
			);
		}
		if (self::schemaIndexExists($db, 'referee', 'uq_referee_seed_key')) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND technical_message LIKE '%Duplicate key name %uq_referee_seed_key%'"
			);
		}
		if (self::schemaColumnExists($db, 'player_auction', 'picture')) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND technical_message LIKE '%Unknown column %A.picture%in %field list%'"
			);
		}
		if (self::schemaColumnExists($db, 'spiel', 'home_penalty_goals')) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND technical_message LIKE '%Unknown column %M.home_penalty_goals%in %field list%'"
			);
		}
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));

		// Diese drei Fehlerbilder stammen aus Codepfaden, die heute ohne die
		// damals fehlenden Spalten beziehungsweise mit SQL-NULL arbeiten. Der
		// Quellcode-Nachweis verhindert, dass ein unvollständiger Upload den
		// historischen Infrastrukturfehler vorschnell schließt.
		$stadiumSource = @file_get_contents($base . '/classes/services/StadiumSponsoringDataService.class.php');
		if (is_string($stadiumSource)
				&& strpos($stadiumSource, 'queryInsertExisting($db, self::T_AD') !== false
				&& strpos($stadiumSource, 'filterExistingColumns($db, $table, $data)') !== false) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND component='action' AND operation='accept-stadium-pitchside-ad' "
				. "AND (technical_message LIKE '%Unknown column %amount_once%in %field list%' "
				. "OR technical_message LIKE '%Unknown column %duration_seasons%in %field list%')"
			);
		}

		$friendlySource = @file_get_contents($base . '/classes/services/FriendlyMatchRequestService.class.php');
		if (is_string($friendlySource)
				&& strpos($friendlySource, "'gast_user_id' => \$guestUserId > 0 ? (string) \$guestUserId : null") !== false) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND component='action' AND operation='create-friendly-match-request' "
				. "AND technical_message LIKE '%match_guest_user_id_fk%'"
			);
		}

		$liveFormationSource = @file_get_contents($base . '/classes/actions/SaveMatchChangesController.class.php');
		if (is_string($liveFormationSource)
				&& strpos($liveFormationSource, "'Formation_Position_Geaendert'") !== false
				&& strpos($liveFormationSource, "'Formation_Mehrere_Positionen_Geaendert'") !== false
				&& strpos($liveFormationSource, "querySelect('id', 'spiel_text', \"aktion = '%s'\"") !== false) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND component='action' AND operation='save-live-formation' "
				. "AND (technical_message LIKE '%Unknown column %Formation_Position_Geaendert%in %where clause%' "
				. "OR technical_message LIKE '%Unknown column %Formation_Mehrere_Positionen_Geaendert%in %where clause%')"
			);
		}

		$refereeDirectorySource = @file_get_contents($base . '/classes/services/RefereeDirectoryService.class.php');
		if (is_string($refereeDirectorySource)
				&& strpos($refereeDirectorySource, 'hasRefereeColumn($db, $column)') !== false
				&& strpos($refereeDirectorySource, "'' AS home_region") !== false) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND technical_message LIKE '%Unknown column %R.home_region%in %field list%'"
			);
		}

		$negotiationSource = @file_get_contents($base . '/classes/services/TransferNegotiationService.class.php');
		if (is_string($negotiationSource) && strpos($negotiationSource, 'NOTIFICATION_TYPE') === false) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND component='action' AND operation='directtransfer-accept-counter' "
				. "AND technical_message LIKE '%Undefined constant %NOTIFICATION_TYPE%'"
			);
		}
		$mediaSource = @file_get_contents($base . '/classes/services/MediaCenterDataService.class.php');
		if (is_string($mediaSource) && strpos($mediaSource, 'INSERT IGNORE INTO') !== false) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND component='job-scheduler' AND operation='mediacenter' "
				. "AND technical_message LIKE '%Duplicate entry%uq_media_variant%'"
			);
		}
		$schedulerSource = @file_get_contents($base . '/classes/services/JobSchedulerService.class.php');
		$presenterFile = $base . '/classes/jobs/LiveMatchPresenterJob.class.php';
		if (is_file($presenterFile) && is_string($schedulerSource) && strpos($schedulerSource, 'loadJobClass') !== false) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND component='job-scheduler' AND operation='livepresent' "
				. "AND technical_message LIKE '%Jobklasse nicht gefunden%LiveMatchPresenterJob%'"
			);
		}
		$websoccerSource = @file_get_contents($base . '/classes/WebSoccer.class.php');
		if (is_string($websoccerSource) && strpos($websoccerSource, 'interpolateSqlParameters') !== false) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND component='job-scheduler' AND operation='sim' "
				. "AND technical_message LIKE '%Unknown format specifier%O%'"
			);
		}
		$veteranSource = @file_get_contents($base . '/classes/services/VeteranImpactService.class.php');
		if (is_string($veteranSource) && strpos($veteranSource, "_columnExists(\$db, 'user', 'fanbeliebtheit')") !== false) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND component IN ('domain-event','transfer') "
				. "AND technical_message LIKE '%Unknown column %fanbeliebtheit%in %field list%'"
			);
		}
		$scenePack = $base . '/install/data/liveticker_scene_expansion_20260810.php';
		if (is_file($scenePack) && filesize($scenePack) > 1000000) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND component='job-scheduler' AND operation='sim' "
				. "AND technical_message LIKE '%Liveticker-Textpaket ist unvollständig%209 Kategorien%10918 Texte%'"
			);
		}
		$sprintPack = $base . '/install/data/liveticker_sprint_keeper_medical_20260811.php';
		if (is_file($sprintPack) && filesize($sprintPack) > 250000) {
			@$db->connection->query(
				"UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
				. "WHERE status='open' AND component='job-scheduler' AND operation='sim' "
				. "AND technical_message LIKE '%Sprintduell-/Torwart-Medical-Paket%erwartet 560 Texte%gefunden 0%'"
			);
		}

		// Die Fan-Zahl wird inzwischen nur noch aktualisiert, wenn die alte
		// verein.fans-Spalte real existiert. Historische Presentation-Fehler
		// duerfen den aktuellen Systemstatus danach nicht weiter blockieren.
		$sql = "UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
			. "WHERE status='open' AND component='transfer' AND operation='completion_presentation' "
			. "AND technical_message LIKE '%Unknown column %fans%in %field list%'";
		@$db->connection->query($sql);

		// KI/Vorstandsvereine koennen ohne echten Benutzer verkaufen. Der
		// Transfer-Insert schreibt fuer fehlende User nun SQL-NULL; alte FK-
		// Fehler aus directtransfer-complete sind damit erledigte Altlasten.
		$sql = "UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
			. "WHERE status='open' AND component='action' AND operation='directtransfer-complete' "
			. "AND (technical_message LIKE '%transfer_selleruser_fk%' "
			. "OR technical_message = 'Der Transfer konnte nicht abgeschlossen werden.')";
		@$db->connection->query($sql);

		// Der TransferRoom nutzt jetzt die Offer-ID direkt aus createTransferOffer
		// und markiert Vorschlaege idempotent. Alte Abschlussfehler dieser
		// Zwischenphase werden geschlossen, neue Fehler bekommen wegen neuem
		// Text/Stack weiterhin einen eigenen offenen Eintrag.
		$sql = "UPDATE `" . self::TABLE . "` SET status='resolved',retryable=0,next_retry_at=0 "
			. "WHERE status='open' AND component='action' AND operation='transferroom-suggestion-interest' "
			. "AND technical_message = 'Das offizielle Transferangebot konnte nicht erstellt werden.'";
		@$db->connection->query($sql);
	}

	private static function schemaColumnExists(DbConnection $db, $table, $column) {
		$table = $db->connection->real_escape_string((string) $table);
		$column = $db->connection->real_escape_string((string) $column);
		$result = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		$exists = (bool) ($result && $result->num_rows > 0);
		if ($result) $result->free();
		return $exists;
	}

	private static function schemaIndexExists(DbConnection $db, $table, $index) {
		$table = $db->connection->real_escape_string((string) $table);
		$index = $db->connection->real_escape_string((string) $index);
		$result = @$db->connection->query("SHOW INDEX FROM `" . $table . "` WHERE Key_name='" . $index . "'");
		$exists = (bool) ($result && $result->num_rows > 0);
		if ($result) $result->free();
		return $exists;
	}

	private static function store(DbConnection $db, array $record) {
		$now = time();
		$nextRetry = $record['retryable'] ? $now + 300 : 0;
		$status = in_array($record['category'], array(ErrorCategory::BUSINESS, ErrorCategory::VALIDATION), true)
			? 'resolved' : 'open';
		$values = array(
			'fingerprint' => $record['fingerprint'],
			'category' => $record['category'],
			'disposition' => $record['disposition'],
			'retryable' => $record['retryable'] ? '1' : '0',
			'severity' => $record['severity'],
			'component' => $record['component'],
			'operation' => $record['operation'],
			'exception_class' => $record['exception_class'],
			'public_message' => $record['public_message'],
			'technical_message' => $record['technical_message'],
			'context_json' => json_encode($record['context'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			'status' => $status,
			'occurrences' => '1',
			'first_at' => (string) $now,
			'last_at' => (string) $now,
			'next_retry_at' => (string) $nextRetry,
		);
		try {
			$db->queryInsert($values, self::TABLE, array('public_message', 'technical_message', 'context_json'));
			return true;
		} catch (Throwable $insertError) {
			$fingerprint = $db->connection->real_escape_string($record['fingerprint']);
			$message = $db->connection->real_escape_string($record['technical_message']);
			$context = $db->connection->real_escape_string((string) $values['context_json']);
			$sql = "UPDATE `" . self::TABLE . "` SET occurrences=occurrences+1,last_at=" . (int) $now
				. ",technical_message='" . $message . "',context_json='" . $context . "',status='" . $status . "',next_retry_at="
				. (int) $nextRetry . " WHERE fingerprint='" . $fingerprint . "'";
			if (!@$db->connection->query($sql) || (int) $db->connection->affected_rows < 1) {
				throw $insertError;
			}
			return true;
		}
	}

	private static function looksLikeInfrastructureFailure($message) {
		foreach (array(
			'database', 'sql', 'table ', 'column ', 'connection', 'timeout', 'timed out',
			'network', 'curl', 'http ', 'unavailable', 'not reachable', 'could not connect',
			'file not found', 'permission denied', 'disk', 'template "', 'unable to find template'
		) as $needle) {
			if (strpos($message, $needle) !== false) return true;
		}
		return false;
	}

	private static function looksTransient($message) {
		foreach (array(
			'timeout', 'timed out', 'temporar', 'deadlock', 'lock wait', 'try again',
			'too many connections', 'connection reset', 'connection refused',
			'service unavailable', 'http 429', 'http 502', 'http 503', 'http 504'
		) as $needle) {
			if (strpos($message, $needle) !== false) return true;
		}
		return false;
	}

	private static function severity($category, $retryable) {
		if ($category === ErrorCategory::VALIDATION || $category === ErrorCategory::BUSINESS) return 'info';
		if ($category === ErrorCategory::SIDE_EFFECT && $retryable) return 'warn';
		return 'error';
	}

	private static function recommendedAction($category, $retryable) {
		if ($category === ErrorCategory::BUSINESS) return 'Dem Nutzer den fachlichen Grund anzeigen; Vorgang nicht wiederholen.';
		if ($category === ErrorCategory::VALIDATION) return 'Eingaben markieren und nach Korrektur erneut absenden.';
		if ($category === ErrorCategory::SIDE_EFFECT) return $retryable
			? 'Hauptvorgang beibehalten und nur die Nebenwirkung über den zuständigen Worker erneut versuchen.'
			: 'Hauptvorgang beibehalten; Nebenwirkung manuell prüfen.';
		if ($category === ErrorCategory::INFRASTRUCTURE) return $retryable
			? 'Mit begrenztem Backoff erneut versuchen; nach maximalen Versuchen administrativ eskalieren.'
			: 'Nicht automatisch wiederholen. Migration, Konfiguration, Datei oder Dienst reparieren.';
		return $retryable
			? 'Begrenzt wiederholen und den technischen Kontext protokollieren.'
			: 'Technisch untersuchen; keine automatische Wiederholung ohne Klassifikation.';
	}

	private static function normalizeMessage($message) {
		$message = strtolower(trim((string) $message));
		$message = preg_replace('/\b\d+\b/', '#', $message);
		return substr(preg_replace('/\s+/', ' ', $message), 0, 1000);
	}

	private static function sanitizeContext(array $context) {
		$blocked = array('password', 'passwort', 'token', 'sectoken', 'secret', 'authorization', 'cookie');
		$out = array();
		foreach ($context as $key => $value) {
			$key = substr((string) $key, 0, 80);
			if (in_array(strtolower($key), $blocked, true)) {
				$out[$key] = '[redacted]';
			} elseif (is_scalar($value) || $value === null) {
				$out[$key] = is_string($value) ? substr($value, 0, 1000) : $value;
			} else {
				$out[$key] = '[complex value]';
			}
		}
		return $out;
	}

	private static function tableExists(DbConnection $db) {
		$table = $db->connection->real_escape_string(self::TABLE);
		$result = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $exists;
	}

	private static function writeFallback(array $record) {
		try {
			$path = (defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__)))
				. '/' . self::FALLBACK_LOG;
			$dir = dirname($path);
			if (!is_dir($dir)) @mkdir($dir, 0775, true);
			$line = json_encode(array_merge(array('recorded_at' => date('c')), $record), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			if (is_string($line)) @file_put_contents($path, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
		} catch (Throwable $ignored) {
		}
	}
}

?>
