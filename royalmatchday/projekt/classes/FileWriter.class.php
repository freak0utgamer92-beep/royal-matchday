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
 * Writes into files. Supports both truncating and appending.
 *
 * @author Ingo Hofmann
 */
class FileWriter {

	private $_filePointer;
	private $_targetFile;
	private $_workingFile;
	private $_atomic;
	private $_committed = FALSE;
	private string $_buffer = '';

	/**
	 * Opens a file for writing. If the file does not exist, it gets created.
	 *
	 * @param string $file file name
	 * @param boolean $truncateExistingFile if TRUE and the file already exists the file gets truncated (previous content getting deleted).
	 * @throws Exception if file could not be created.
	 */
	function __construct($file, $truncateExistingFile = TRUE, $atomic = FALSE) {
		$this->_targetFile = $file;
		$this->_atomic = (bool) $atomic;
		$this->_workingFile = $file;
		if ($this->_atomic) {
			$directory = dirname($file);
			$randomSuffix = function_exists('random_bytes')
				? bin2hex(random_bytes(8))
				: str_replace('.', '', uniqid('', TRUE));
			$this->_workingFile = $directory . DIRECTORY_SEPARATOR . '.' . basename($file)
				. '.tmp.' . getmypid() . '.' . $randomSuffix;
		}

		$this->_filePointer = @fopen($this->_workingFile, ($truncateExistingFile) ? 'w' : 'a');
		if ($this->_filePointer === FALSE) {
			throw new Exception('Could not create or open file '. $file .'! Verify that the file or its folder is writable.');
		}
	}

	/**
	 * Writes a new line into the opened file.
	 *
	 * @param string $line string to write, without line break.
	 * @throws Exception if line could not be written.
	 */
	public function writeLine($line) {
		$data = $line . PHP_EOL;
		if ($this->_atomic) {
			$this->_buffer.=$data;
			if (strlen($this->_buffer)>=65536) $this->_writeBuffer();
			return;
		}
		$this->_write($data);
	}

	private function _writeBuffer(): void {
		if ($this->_buffer==='') return;
		$this->_write($this->_buffer);
		$this->_buffer='';
	}

	private function _write(string $data): void {
		$length = strlen($data);
		$written = 0;
		while ($written < $length) {
			$result = @fwrite($this->_filePointer, substr($data, $written));
			if ($result === FALSE || $result === 0) {
				throw new Exception('Could not write file '. $this->_targetFile .'!');
			}
			$written += $result;
		}
	}

	public function getWorkingFile() {
		return $this->_workingFile;
	}

	public function flush() {
		$this->_writeBuffer();
		if (is_resource($this->_filePointer) && !@fflush($this->_filePointer)) {
			throw new Exception('Could not flush file '. $this->_targetFile .'!');
		}
	}

	public function commit() {
		if (!$this->_atomic || $this->_committed) {
			$this->close();
			return;
		}

		$this->flush();
		$this->_flushAndClose();
		if (!@rename($this->_workingFile, $this->_targetFile)) {
			// PHP on Windows cannot replace an existing destination with rename().
			if (DIRECTORY_SEPARATOR === '\\' && is_file($this->_targetFile)) {
				@unlink($this->_targetFile);
			}
			if (!@rename($this->_workingFile, $this->_targetFile)) {
				throw new Exception('Could not atomically replace file '. $this->_targetFile .'!');
			}
		}
		$this->_committed = TRUE;
		@chmod($this->_targetFile, 0664);
		if (function_exists('opcache_invalidate') && str_ends_with($this->_targetFile,'.php')) {
			@opcache_invalidate($this->_targetFile,true);
		}
	}

	public function abort() {
		$this->_buffer='';
		$this->_flushAndClose();
		if ($this->_atomic && !$this->_committed && is_file($this->_workingFile)) {
			@unlink($this->_workingFile);
		}
	}

	/**
	 * closes file writer.
	 */
	public function close() {
		if ($this->_atomic && !$this->_committed) {
			$this->abort();
			return;
		}
		$this->_flushAndClose();
	}

	private function _flushAndClose() {
		if (is_resource($this->_filePointer)) {
			@fflush($this->_filePointer);
			if (function_exists('fsync')) {
				@fsync($this->_filePointer);
			}
			@fclose($this->_filePointer);
		}
		$this->_filePointer = NULL;
	}

	function __destruct() {
		$this->close();
	}

}
?>
