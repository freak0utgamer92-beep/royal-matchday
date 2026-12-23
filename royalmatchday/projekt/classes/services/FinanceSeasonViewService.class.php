<?php

/**
 * Read model for the finance workspace. The account ledger remains the source
 * of actual cash movements. Explicit season references take precedence.
 */
final class FinanceSeasonViewService {
	private const MONTHS = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
	private const PAGE_SIZE = 35;

	public function __construct(private DbConnection $db, private WebSoccer $env, private I18n $i18n) {}

	public function seasons(int $team, int $league): array {
		$cycle = SeasonCycleService::tableAvailable($this->db);
		$columns = 'S.id,S.name,S.beendet,S.liga_id, MIN(M.datum) AS first_match, MAX(M.datum) AS last_match';
		$from = 'saison S LEFT JOIN spiel M ON M.saison_id=S.id AND M.spieltyp=\'Ligaspiel\'';
		if ($cycle) {
			$columns .= ', S.season_cycle_id, C.start_date, C.planned_end_date, C.completed_at';
			$from .= ' LEFT JOIN season_cycle C ON C.id=S.season_cycle_id';
		}
		$where = "S.liga_id > 0 AND (S.liga_id = %d OR EXISTS (
			SELECT 1 FROM spiel H WHERE H.saison_id=S.id AND H.spieltyp='Ligaspiel'
			AND (H.home_verein=%d OR H.gast_verein=%d))) GROUP BY S.id";
		if ($cycle) $where .= ',C.id';
		$result = $this->db->querySelect($columns, $from, $where . ' ORDER BY S.id DESC', [$league, $team, $team]);
		$items = [];
		foreach ($result as $r) {
			$id = (int) $r['id'];
			$cycleId = (int) ($r['season_cycle_id'] ?? 0);
			$key = $cycleId ? 'cycle' . $cycleId : 'season' . $id;
			$closed = (int) $r['beendet'] === 1;
			$start = (int) (($r['start_date'] ?? 0) ?: $r['first_match']);
			$end = (int) (($closed ? ($r['completed_at'] ?? 0) : 0) ?: (($r['planned_end_date'] ?? 0) ?: $r['last_match']));
			$displayEnd = $end ? strtotime('tomorrow', $end) : 0;
			if (!$closed && $start && $end) $end = max($end, (int) $this->env->getNowAsTimestamp());
			if (!isset($items[$key]) || ((int) $r['liga_id'] === $league && !$closed)) {
				$items[$key] = ['id'=>$id, 'cycle'=>$cycleId, 'name'=>$r['name'] ?: ('Saison ' . $id),
					'start'=>$start ? strtotime('today', $start) : 0, 'end'=>$end ? strtotime('tomorrow', $end) : 0,
					'scheduledEnd'=>$displayEnd, 'closed'=>$closed, 'current'=>!$closed && (int) $r['liga_id'] === $league];
			}
		}
		$result->free();
		$items = array_values($items);
		usort($items, static fn($a, $b) => [$b['start'], $b['id']] <=> [$a['start'], $a['id']]);
		$nextStart = 0;
		foreach ($items as &$item) {
			if ($nextStart > $item['start'] && $item['end'] > $nextStart) $item['end'] = $nextStart;
			if ($item['start']) $nextStart = $item['start'];
		}
		unset($item);
		return $items;
	}

	public function scope(array $season, array $clubs): string {
		$where = 'verein_id IN (' . implode(',', array_map('intval', $clubs)) . ') AND datum <= ' . (int) $this->env->getNowAsTimestamp();
		if (!$season) return $where;
		$id = (int) $season['id'];
		$explicit = 'finance_season_id = ' . $id;
		if ($season['cycle']) {
			$explicit = 'finance_season_id IN (SELECT id FROM saison WHERE season_cycle_id=' . (int) $season['cycle'] . ')';
		}
		$legacy = '';
		if ($season['start'] > 0 && $season['end'] > $season['start']) {
			$legacy = ' OR (COALESCE(finance_season_id,0)=0 AND datum >= ' . (int) $season['start'] . ' AND datum < ' . (int) $season['end'] . ')';
		}
		return $where . ' AND (' . $explicit . $legacy . ')';
	}

	public static function actionToken(): string {
		if (empty($_SESSION['blueprint_finance_token'])) $_SESSION['blueprint_finance_token'] = bin2hex(random_bytes(32));
		return $_SESSION['blueprint_finance_token'];
	}

	public static function requireFinancePost(): void {
		$session = $_SESSION['blueprint_finance_token'] ?? '';
		$submitted = $_POST['finance_token'] ?? '';
		if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($submitted) || $session === '' || !hash_equals($session, $submitted)) {
			throw new RuntimeException('Die Finanzaktion muss im Formular bestätigt werden. Bitte lade die Finanzzentrale neu.');
		}
	}

	public function filters(): array {
		$params = [];
		foreach (['range','q','category','subject','direction','from','to','min','max','sort','month','p','booking'] as $key) {
			$value = $this->env->getRequestParameter($key);
			$params[$key] = is_scalar($value) ? mb_substr(trim((string) $value), 0, 120) : '';
		}
		return $params;
	}

	private function dateInput(string $value): int {
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return 0;
		$ts = strtotime($value);
		return $ts && date('Y-m-d', $ts) === $value ? $ts : 0;
	}

	private function translated(string $key, string $fallback): string {
		// Most subject/sender values are language keys; older rows can contain display text.
		if (!preg_match('/^[a-z][a-z0-9_]*_[a-z0-9_]+$/D', $key)) return $key ?: $fallback;
		$text = (string) $this->i18n->getMessage($key);
		return $text !== '' && $text !== $key && !str_contains($text, $key) ? $text : $fallback;
	}

	private function matches(array $row, array $filters, int $from, int $to): bool {
		if (!empty($filters['booking']) && $row['id'] !== (int)$filters['booking']) return false;
		if ($row['date'] < $from || ($to && $row['date'] >= $to)) return false;
		if ($filters['category'] !== '' && $filters['category'] !== $row['category']) return false;
		if ($filters['subject'] !== '' && $filters['subject'] !== $row['subjectCode']) return false;
		if ($filters['direction'] === 'income' && $row['amount'] <= 0) return false;
		if ($filters['direction'] === 'expense' && $row['amount'] >= 0) return false;
		if (is_numeric($filters['min']) && abs($row['amount']) < (float) $filters['min']) return false;
		if (is_numeric($filters['max']) && abs($row['amount']) > (float) $filters['max']) return false;
		if ($filters['month'] !== '' && $filters['month'] !== date('Y-m', $row['date'])) return false;
		return $filters['q'] === '' || mb_stripos($row['title'] . ' ' . $row['sender'] . ' ' . $row['label'], $filters['q']) !== false;
	}

	private function add(array &$totals, int $amount): void {
		if ($amount > 0) $totals['income'] += $amount;
		else $totals['expense'] -= $amount;
		$totals['net'] += $amount;
	}

	public function entries(string $scope, array $filters, callable $label, int $anchor, bool $journal, $csv = null): array {
		$empty = ['income'=>0, 'expense'=>0, 'net'=>0];
		$totals = $filtered = $empty;
		$frequency = ['recurring'=>$empty, 'oneoff'=>$empty, 'unknown'=>$empty];
		$categories = $months = $subjects = $days = $recent = $calendar = [];
		$categoryLists = ['income'=>[], 'expense'=>[]];
		$count = 0;
		$page = max(1, min(100000, (int) $filters['p']));
		$from = $this->dateInput($filters['from']);
		$to = $this->dateInput($filters['to']);
		if ($to) $to = strtotime('tomorrow', $to);
		$daysBack = ['today'=>0,'7'=>6,'30'=>29];
		if (isset($daysBack[$filters['range']])) {
			$start = strtotime('today', $anchor);
			$from = max($from, strtotime('-' . $daysBack[$filters['range']] . ' days', $start));
			$end = strtotime('tomorrow', $anchor);
			$to = $to ? min($end, $to) : $end;
		}
		$asc = $journal && $filters['sort'] === 'oldest';
		$order = $asc ? 'ASC' : 'DESC';
		$calendarMonth = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $filters['month']) ? $filters['month'] : date('Y-m', $anchor);
		$calendarStart = $this->dateInput($calendarMonth . '-01') ?: strtotime('first day of this month midnight', $anchor);
		$calendarEnd = strtotime('+1 month', $calendarStart);
		$lookup = [];
		$result = $this->db->querySelect(
			'id,verein_id,datum,betrag,verwendung,absender,finance_category,finance_reference_type,finance_reference_id,reference_player_id,reference_youthplayer_id',
			'konto', $scope . " ORDER BY datum $order, id $order"
		);
		foreach ($result as $raw) {
			$amount = (int) $raw['betrag'];
			$date = (int) $raw['datum'];
			$subject = (string) $raw['verwendung'];
			$sender = (string) $raw['absender'];
			$code = (string) $raw['finance_category'];
			if ($code === '' || $code === 'uncategorized') $code = FinanceCategoriesDataService::mapSubjectToCategory($subject, $amount);
			$dir = $amount < 0 ? 'expense' : 'income';
			$labelText = $label($code, $dir);
			$title = $lookup[$dir . '|' . $code . '|' . $subject] ??= $this->translated($subject, $labelText);
			$row = ['id'=>(int) $raw['id'], 'team'=>(int) $raw['verein_id'], 'date'=>$date, 'amount'=>$amount,
				'category'=>$code, 'label'=>$labelText, 'title'=>$title, 'subjectCode'=>$subject,
				'sender'=>$lookup['sender|' . $sender] ??= $this->translated($sender, ''),
				'referenceType'=>$raw['finance_reference_type'], 'referenceId'=>(int) $raw['finance_reference_id'],
				'playerId'=>(int) $raw['reference_player_id'], 'youthId'=>(int) $raw['reference_youthplayer_id']];
			if (!$csv) {
				$this->add($totals, $amount);
				$group = match ($code) {
					'ticket_sales','sponsor_base','sponsor_premium','wages','stadium_environment_income','stadium_environment_costs','youth_camp_maintenance','language_courses','transfer_installments'=>'recurring',
					'bank_disbursement','bank_repayment','transfer_income','transfer_expense','transfer_handmoney','youth_transfer_income',
					'youth_transfer_expense','staff_dismissal','youth_camp_setup','sanction_fine','sanction_refund','sponsor_championship_bonus'=>'oneoff',
					default=>'unknown'
				};
				$this->add($frequency[$group], $amount);
				$month = date('Y-m', $date);
				$months[$month] ??= $empty + ['label'=>self::monthLabel($date), 'key'=>$month];
				$this->add($months[$month], $amount);
				$categories[$code] = $labelText;
				$subjects[$subject] = $title;
				$categoryLists[$dir][$code] ??= ['code'=>$code, 'label'=>$labelText, 'amount'=>0, 'subjects'=>[]];
				$categoryLists[$dir][$code]['amount'] += abs($amount);
				$categoryLists[$dir][$code]['subjects'][$title] = ($categoryLists[$dir][$code]['subjects'][$title] ?? 0) + abs($amount);
				if (!$asc && count($recent) < 8) $recent[] = $row;
				if ($date >= $calendarStart && $date < $calendarEnd) {
					$key = date('j', $date);
					$calendar[$key] ??= $empty + ['count'=>0];
					$this->add($calendar[$key], $amount);
					$calendar[$key]['count']++;
				}
			}
			if (!$journal || !$this->matches($row, $filters, $from, $to)) continue;
			if ($csv) {
				fputcsv($csv, [date('d.m.Y H:i', $date), $row['id'], self::csvText($title), self::csvText($labelText), self::csvText($row['sender']), $amount], ';', '"', '');
				continue;
			}
			$this->add($filtered, $amount);
			$day = date('Y-m-d', $date);
			$days[$day] ??= $empty + ['date'=>$date, 'rows'=>[]];
			$this->add($days[$day], $amount);
			if ($count >= ($page - 1) * self::PAGE_SIZE && $count < $page * self::PAGE_SIZE) $days[$day]['rows'][] = $row;
			$count++;
		}
		$result->free();
		foreach ($categoryLists as &$list) {
			uasort($list, static fn($a,$b) => $b['amount'] <=> $a['amount']);
		}
		unset($list);
		ksort($months);
		asort($categories);
		asort($subjects);
		return ['frequency'=>$frequency, 'totals'=>$totals, 'filtered'=>$filtered, 'categories'=>$categories, 'subjects'=>$subjects, 'categoryLists'=>$categoryLists,
			'months'=>$months, 'recent'=>$recent, 'calendar'=>$calendar, 'calendarStart'=>$calendarStart,
			'days'=>array_filter($days, static fn($d) => (bool) $d['rows']), 'page'=>$page, 'pages'=>(int) ceil($count / self::PAGE_SIZE), 'count'=>$count];
	}

	public static function monthLabel(int $ts): string {
		return self::MONTHS[(int) date('n', $ts)-1] . ' ' . date('y', $ts);
	}

	private static function csvText(string $value): string {
		return preg_match('/^[\s\p{Cf}]*[=+\-@]|^[\t\r\n]/u', $value) ? "'" . $value : $value;
	}
}

