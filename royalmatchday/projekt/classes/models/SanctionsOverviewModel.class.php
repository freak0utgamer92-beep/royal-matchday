<?php
class SanctionsOverviewModel {
    public function getSanctions() {
        $db = DbConnection::getInstance();
        $sanctions = array_merge($this->getSportCourtSanctions($db), $this->getInfraSanctions($db), $this->getFfpSanctions($db));
        usort($sanctions, function ($a, $b) {
            return ((int) ($b['created_at'] ?? 0)) - ((int) ($a['created_at'] ?? 0));
        });
        return $sanctions;
    }

    public function revokeSanctions(array $selected, $websoccer = null) {
        if ($websoccer === null && class_exists('WebSoccer')) {
            $websoccer = WebSoccer::getInstance();
        }
        $db = DbConnection::getInstance();
        $removed = 0;
        $errors = array();

        foreach ($selected as $value) {
            if (!is_string($value)) {
                continue;
            }
            $parts = explode('|', $value, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $source = $parts[0];
            $recordId = max(0, (int) $parts[1]);
            if ($recordId < 1) {
                continue;
            }
            try {
                $db->connection->begin_transaction();
                if ($source === 'sportcourt') {
                    $this->revokeSportCourtDecision($db, $websoccer, $recordId);
                } elseif ($source === 'infra') {
                    $this->revokeInfraSanction($db, $websoccer, $recordId);
                } elseif ($source === 'ffp') {
                    $this->revokeFfpAudit($db, $websoccer, $recordId);
                } else {
                    $db->connection->rollback();
                    continue;
                }
                $db->connection->commit();
                $removed++;
            } catch (Throwable $e) {
                @$db->connection->rollback();
                $errors[] = $source . ' #' . $recordId . ': ' . $e->getMessage();
            }
        }

        return array('removed' => $removed, 'errors' => $errors);
    }

    protected function revokeSportCourtDecision(DbConnection $db, $websoccer, $decisionId) {
        $res = $db->querySelect('*', 'sport_court_decision', 'id = %d', (int) $decisionId, 1);
        $decision = $res->fetch_array();
        $res->free();
        if (!$decision) {
            throw new Exception('Sportgericht-Entscheidung nicht gefunden');
        }

        $caseId = max(0, (int) ($decision['case_id'] ?? 0));
        if ($caseId < 1) {
            throw new Exception('Ungültiger Sportgericht-Fall');
        }

        $caseRes = $db->querySelect('*', 'sport_court_case', 'id = %d', $caseId, 1);
        $case = $caseRes->fetch_array();
        $caseRes->free();
        $teamId = max(0, (int) ($case['accused_team_id'] ?? 0));
        $leagueId = max(0, (int) ($case['league_id'] ?? 0));

        $fine = max(0, (int) ($decision['sanction_fine_eur'] ?? 0));
        $points = max(0, (int) ($decision['sanction_points'] ?? 0));
        $transferBlockDays = max(0, (int) ($decision['sanction_transfer_block_days'] ?? 0));
        $managerBanDays = max(0, (int) ($decision['sanction_manager_ban_days'] ?? 0));
        $competitionExclusion = !empty($decision['sanction_competition_exclusion']);

        if ($teamId > 0 && $fine > 0) {
            $this->refundFine($db, $websoccer, $teamId, $fine, 'sportcourt', $decisionId, 0, 'sportcourt_fine_refund_subject');
        }
        if ($teamId > 0 && $points > 0) {
            $currentPoints = 0;
            $rp = $db->querySelect('sa_punkte', 'verein', 'id = %d', $teamId, 1);
            $rowP = $rp->fetch_array();
            $rp->free();
            if ($rowP) {
                $currentPoints = (int) ($rowP['sa_punkte'] ?? 0);
            }
            $db->queryUpdate(array('sa_punkte' => (string) ($currentPoints + $points)), 'verein', 'id = %d', $teamId);
        }
        if ($transferBlockDays > 0) {
            if ($this->tableExists($db, 'sport_court_transfer_block')) {
                $db->queryUpdate(array('active' => '0'), 'sport_court_transfer_block', 'team_id = %d AND case_id = %d AND active = 1', array($teamId, $caseId));
            }
        }
        if ($managerBanDays > 0) {
            if ($this->tableExists($db, 'sport_court_manager_ban')) {
                $db->queryUpdate(array('active' => '0'), 'sport_court_manager_ban', 'case_id = %d AND active = 1', $caseId);
            }
        }
        if ($competitionExclusion && $this->tableExists($db, 'federation_international_block') && $teamId > 0 && $leagueId > 0) {
            $db->connection->query('DELETE FROM `federation_international_block` WHERE team_id = ' . (int) $teamId . ' AND source_season_id = 0 AND source_league_id = ' . (int) $leagueId . ' AND consumed = 0');
        }

        $db->queryDelete('sport_court_decision', 'id = %d', $decisionId);
        $moreDecisions = $db->querySelect('COUNT(*) AS c', 'sport_court_decision', 'case_id = %d', $caseId, 1);
        $moreRow = $moreDecisions->fetch_array();
        $moreDecisions->free();
        if (!($moreRow && (int) ($moreRow['c'] ?? 0) > 0)) {
            $db->queryUpdate(array('status' => 'eingegangen'), 'sport_court_case', 'id = %d', $caseId);
        }
    }

    protected function revokeInfraSanction(DbConnection $db, $websoccer, $recordId) {
        $res = $db->querySelect('*', 'stadium_infra_sanction_log', 'id = %d', $recordId, 1);
        $row = $res->fetch_array();
        $res->free();
        if (!$row) {
            throw new Exception('Infrastruktur-Sanktionsprotokoll nicht gefunden');
        }

        $teamId = max(0, (int) ($row['team_id'] ?? 0));
        $leagueId = max(0, (int) ($row['league_id'] ?? 0));
        $seasonId = max(0, (int) ($row['season_id'] ?? 0));
        $fine = max(0, (int) ($row['fine_amount'] ?? 0));
        $points = max(0, (int) ($row['points_deduction'] ?? 0));
        $intlExcluded = !empty($row['international_exclusion']);

        if ($teamId > 0 && $fine > 0) {
            $this->refundFine($db, $websoccer, $teamId, $fine, 'infra', $recordId, $seasonId, 'infra_sanction_fine_refund_subject');
        }
        if ($teamId > 0 && $points > 0) {
            $currentPoints = 0;
            $rp = $db->querySelect('sa_punkte', 'verein', 'id = %d', $teamId, 1);
            $rowP = $rp->fetch_array();
            $rp->free();
            if ($rowP) {
                $currentPoints = (int) ($rowP['sa_punkte'] ?? 0);
            }
            $db->queryUpdate(array('sa_punkte' => (string) ($currentPoints + $points)), 'verein', 'id = %d', $teamId);
        }
        if ($intlExcluded && $this->tableExists($db, 'federation_international_block') && $teamId > 0 && $seasonId > 0 && $leagueId > 0) {
            $db->connection->query('DELETE FROM `federation_international_block` WHERE team_id = ' . (int) $teamId . ' AND source_season_id = ' . (int) $seasonId . ' AND source_league_id = ' . (int) $leagueId . ' AND consumed = 0');
        }

        $db->queryDelete('stadium_infra_sanction_log', 'id = %d', $recordId);
    }

    protected function revokeFfpAudit(DbConnection $db, $websoccer, $recordId) {
        $res = $db->querySelect('*', 'federation_ffp_audit', 'id = %d', $recordId, 1);
        $audit = $res->fetch_array();
        $res->free();
        if (!$audit) {
            throw new Exception('FFP-Audit nicht gefunden');
        }

        $teamId = max(0, (int) ($audit['team_id'] ?? 0));
        $leagueId = max(0, (int) ($audit['league_id'] ?? 0));
        $seasonId = max(0, (int) ($audit['season_id'] ?? 0));
        $federationId = max(0, (int) ($audit['federation_id'] ?? 0));
        $sanctions = array_filter(array_map('trim', explode(',', (string) ($audit['sanctions'] ?? ''))));

        $rules = array();
        if (class_exists('FederationDataService')) {
            try {
                $rules = FederationDataService::getFederationRulesByFederationId($db, $federationId);
            } catch (Exception $e) {
                $rules = array();
            }
        }
        $fine = max(0, (int) ($rules['ffp_fine_amount_eur'] ?? 1500000));
        $points = max(0, (int) ($rules['ffp_points_deduction'] ?? 3));

        if ($teamId > 0 && in_array('fine', $sanctions, true) && $fine > 0) {
            $this->refundFine($db, $websoccer, $teamId, $fine, 'ffp', $recordId, $seasonId, 'ffp_fine_refund_subject');
        }
        if ($teamId > 0 && in_array('points', $sanctions, true) && $points > 0) {
            $currentPoints = 0;
            $rp = $db->querySelect('sa_punkte', 'verein', 'id = %d', $teamId, 1);
            $rowP = $rp->fetch_array();
            $rp->free();
            if ($rowP) {
                $currentPoints = (int) ($rowP['sa_punkte'] ?? 0);
            }
            $db->queryUpdate(array('sa_punkte' => (string) ($currentPoints + $points)), 'verein', 'id = %d', $teamId);
        }
        if (in_array('transfer_block', $sanctions, true) && $this->tableExists($db, 'federation_ffp_transfer_block') && $teamId > 0) {
            $db->queryUpdate(array('active' => '0'), 'federation_ffp_transfer_block', 'team_id = %d AND active = 1', $teamId);
        }
        if (in_array('competition_exclusion', $sanctions, true) && $this->tableExists($db, 'federation_international_block') && $teamId > 0 && $seasonId > 0 && $leagueId > 0) {
            $db->connection->query('DELETE FROM `federation_international_block` WHERE team_id = ' . (int) $teamId . ' AND source_season_id = ' . (int) $seasonId . ' AND source_league_id = ' . (int) $leagueId . ' AND consumed = 0');
        }

        $db->queryDelete('federation_ffp_audit', 'id = %d', $recordId);
    }

    protected function getSportCourtSanctions(DbConnection $db) {
        if (!$this->tableExists($db, 'sport_court_decision') || !$this->tableExists($db, 'sport_court_case')) {
            return array();
        }

        $sql = "SELECT D.id AS record_id, C.id AS case_id, C.accused_team_id AS team_id,
            IFNULL(T.name, '') AS team_name, C.league_id, L.name AS league_name,
            C.federation_id, F.name AS federation_name,
            D.decision_text AS notes, D.sanction_fine_eur AS fine_amount,
            D.sanction_points AS points_deduction, D.sanction_warning AS warning,
            D.sanction_transfer_block_days AS transfer_block_days,
            D.sanction_manager_ban_days AS manager_ban_days,
            D.sanction_competition_exclusion AS competition_exclusion,
            D.sanction_player_remove_id AS player_remove_id,
            D.sanction_transfer_annul_offer_id AS transfer_annul_offer_id,
            D.created_at, 'sportcourt' AS source
            FROM `sport_court_decision` AS D
            INNER JOIN `sport_court_case` AS C ON C.id = D.case_id
            LEFT JOIN `verein` AS T ON T.id = C.accused_team_id
            LEFT JOIN `liga` AS L ON L.id = C.league_id
            LEFT JOIN `federation` AS F ON F.id = C.federation_id
            ORDER BY D.created_at DESC";

        $rows = array();
        $res = $db->connection->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
            $res->free();
        }
        return $rows;
    }

    protected function getInfraSanctions(DbConnection $db) {
        if (!$this->tableExists($db, 'stadium_infra_sanction_log')) {
            return array();
        }

        $columns = 'S.id AS record_id, S.team_id, V.name AS team_name, S.league_id, L.name AS league_name, S.points_deduction, S.fine_amount, S.notes, S.created_at, \'infra\' AS source';
        $fromTable = 'stadium_infra_sanction_log S LEFT JOIN verein V ON V.id = S.team_id LEFT JOIN liga L ON L.id = S.league_id';
        $whereCondition = '1=1 ORDER BY S.created_at DESC';
        return $db->queryCachedSelect($columns, $fromTable, $whereCondition);
    }

    protected function getFfpSanctions(DbConnection $db) {
        if (!$this->tableExists($db, 'federation_ffp_audit')) {
            return array();
        }

        $columns = 'A.id AS record_id, A.team_id, V.name AS team_name, A.league_id, L.name AS league_name, A.federation_id, F.name AS federation_name, A.sanctions AS notes, A.status, A.ffp_balance, A.account_balance, A.created_at, \'ffp\' AS source';
        $fromTable = 'federation_ffp_audit A LEFT JOIN verein V ON V.id = A.team_id LEFT JOIN liga L ON L.id = A.league_id LEFT JOIN federation F ON F.id = A.federation_id';
        $whereCondition = '1=1 ORDER BY A.created_at DESC';
        return $db->queryCachedSelect($columns, $fromTable, $whereCondition);
    }

    public function getSanctionCounts() {
        $db = DbConnection::getInstance();
        $counts = array(
            'sportcourt' => 0,
            'infra' => 0,
            'ffp' => 0
        );
        if ($this->tableExists($db, 'sport_court_decision')) {
            $res = $db->querySelect('COUNT(*) AS c', 'sport_court_decision', '1=1', array(), 1);
            $row = $res->fetch_array();
            $res->free();
            $counts['sportcourt'] = (int) ($row['c'] ?? 0);
        }
        if ($this->tableExists($db, 'stadium_infra_sanction_log')) {
            $res = $db->querySelect('COUNT(*) AS c', 'stadium_infra_sanction_log', '1=1', array(), 1);
            $row = $res->fetch_array();
            $res->free();
            $counts['infra'] = (int) ($row['c'] ?? 0);
        }
        if ($this->tableExists($db, 'federation_ffp_audit')) {
            $res = $db->querySelect('COUNT(*) AS c', 'federation_ffp_audit', '1=1', array(), 1);
            $row = $res->fetch_array();
            $res->free();
            $counts['ffp'] = (int) ($row['c'] ?? 0);
        }
        return $counts;
    }

    protected function tableExists(DbConnection $db, $table) {
        $escaped = $db->connection->real_escape_string((string) $table);
        $res = $db->connection->query("SHOW TABLES LIKE '" . $escaped . "'");
        $exists = ($res && $res->num_rows > 0);
        if ($res) {
            $res->free();
        }
        return $exists;
    }

    /**
     * A sanction may only disappear after its financial reversal is secured.
     * The unique key also makes a repeated admin request harmless.
     */
    protected function refundFine(DbConnection $db, $websoccer, $teamId, $amount, $source, $recordId, $seasonId, $subject) {
        if ($websoccer === null || !class_exists('BankAccountDataService')) {
            throw new Exception('Finanzdienst für die Rückerstattung ist nicht verfügbar');
        }
        BankAccountDataService::bookCredit(
            $websoccer,
            $db,
            (int) $teamId,
            (int) $amount,
            (string) $subject,
            getConfig('projectname'),
            array(
                'source_system' => 'sanction_refund',
                'reference_type' => (string) $source,
                'reference_id' => (int) $recordId,
                'season_id' => (int) $seasonId,
                'idempotency_key' => 'sanction-refund:' . (string) $source . ':' . (int) $recordId,
                'force' => true,
            )
        );
    }
}
?>
