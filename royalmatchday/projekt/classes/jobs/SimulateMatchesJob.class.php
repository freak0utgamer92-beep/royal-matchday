<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it 
  and/or modify it under the terms of the 
  GNU Lesser General Public License 
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. 
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public 
  License along with OpenWebSoccer-Sim.  
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Process open matches.
 * 
 * @author Ingo Hofmann
 */
class SimulateMatchesJob extends AbstractJob {

	/** Background leagues share the batch budget but must not consume all of it. */
	const BACKGROUND_BUDGET_SECONDS = 15;

	/**
	 * @see AbstractJob::execute()
	 */
	function execute() {
		$startedAt = microtime(true);
		$virtualAt=RmdTestSeasonRun::clock();
		$cycle=$virtualAt===null?0:(int)(RmdTestSeasonRun::current($this->_db)['cycle_id']??0);
		$before=$virtualAt===null?null:RmdTestSeasonRun::fixtureWork($this->_db,$cycle,$virtualAt);
		if ($before!==null && $before['due']===0) {
			return ['outcome'=>'no_work','found'=>0,'completed'=>0,'remaining'=>0];
		}
		try {
			ClubCenterSnapshot::recordDueStarts($this->_db, RmdTestSeasonCenter::seasonTimestamp($this->_db));
		} catch (Throwable $e) {
			$this->logStageError('club_center_start_snapshot', $e);
		}
		$batchDeadline = RmdTestSeasonRun::workDeadline()??($startedAt + MatchSimulationExecutor::MAX_BATCH_SECONDS);
		$backgroundError = null;
		$leagueMatchesBefore = null;
		if (!class_exists('InternationalCompetitionService', false)) {
			$file = dirname(__DIR__) . '/services/InternationalCompetitionService.class.php';
			if (is_file($file)) require_once $file;
		}
		if (class_exists('InternationalCompetitionService', false)) {
			$leagueMatchesBefore = InternationalCompetitionService::completedLeagueMatchCount($this->_db);
		}
		if (!class_exists('BackgroundLeagueSimulationService', false)) {
			$file = dirname(__DIR__) . '/services/BackgroundLeagueSimulationService.class.php';
			if (is_file($file)) {
				require_once $file;
			}
		}
		if (class_exists('BackgroundLeagueSimulationService', false) && !RmdTestSeasonCenter::fullMatchEngine($this->_db)) {
			try {
				BackgroundLeagueSimulationService::simulateDueMatches(
					$this->_websoccer,
					$this->_db,
					80,
					$startedAt + self::BACKGROUND_BUDGET_SECONDS
				);
			} catch (Throwable $e) {
				$backgroundError = $e;
				$this->logStageError('background', $e);
			}
		}

		// Background leagues must never prevent currently watched matches from advancing.
		try {
			MatchSimulationExecutor::simulateOpenMatches($this->_websoccer, $this->_db, $batchDeadline);
		} catch (Throwable $e) {
			$this->logStageError('open_matches', $e);
			throw $e;
		}

		if ($leagueMatchesBefore !== null && class_exists('InternationalCompetitionService', false)) {
			try {
				InternationalCompetitionService::processOneTimeLegacyRepairAfterLeagueProgress(
					$this->_websoccer,
					$this->_db,
					$leagueMatchesBefore
				);
			} catch (Throwable $e) {
				$this->logStageError('international_one_time_repair', $e);
			}
		}

        if (class_exists('StockMarketService')) {
            try {
                StockMarketService::retryFailedMatches($this->_websoccer,$this->_db,$batchDeadline);
            } catch (Throwable $e) {
                $this->logStageError('stockmarket_retry',$e);
            }
        }

		if ($backgroundError !== null) {
			throw new RuntimeException('Hintergrund-Simulation fehlgeschlagen: '
				. $backgroundError->getMessage(), 0, $backgroundError);
		}
		if ($before!==null) {
			$after=RmdTestSeasonRun::fixtureWork($this->_db,$cycle,$virtualAt);
			$completed=max(0,$before['due']-$after['due']);
			$advanced=$completed>0 || $after['minutes']>$before['minutes'];
			return ['outcome'=>$after['due']>0
				? (($advanced || microtime(true)>=$batchDeadline)?'partial':'no_progress') : 'processed',
				'found'=>$before['due'],'completed'=>$completed,'remaining'=>$after['due']];
		}
	}

	private function logStageError($stage, Throwable $e) {
		if (class_exists('ErrorFingerprintLogService')) {
			ErrorFingerprintLogService::capture('simulation-job-' . $stage, get_class($e) . ': ' . $e->getMessage(), array(
				'file' => basename($e->getFile()),
				'line' => (int) $e->getLine(),
			));
			return;
		}
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$dir = $base . '/generated';
		if (!is_dir($dir)) @mkdir($dir, 0775, true);
		$line = date('c') . ' [' . $stage . '] ' . get_class($e) . ': ' . $e->getMessage()
			. ' (' . $e->getFile() . ':' . $e->getLine() . ')' . PHP_EOL;
		@file_put_contents($dir . '/simulate_matches_job_errors.log', $line, FILE_APPEND | LOCK_EX);
	}
}

?>
