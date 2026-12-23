<?php

class LogFileUtil {

	public static function append($path, $content, $maxBytes = 5242880) {
		$directory = dirname($path);
		if (!is_dir($directory)) {
			@mkdir($directory, 0755, true);
		}
		$lock = @fopen($path . '.lock', 'c+');
		if ($lock !== false) {
			@flock($lock, LOCK_EX);
		}
		try {
			clearstatcache(TRUE, $path);
			$size = is_file($path) ? @filesize($path) : 0;
			if ($size !== false && $size >= max(1024, (int) $maxBytes)) {
				$archive = $path . '.1';
				@unlink($archive);
				@rename($path, $archive);
			}
			return @file_put_contents($path, (string) $content, FILE_APPEND | LOCK_EX) !== false;
		} finally {
			if ($lock !== false) {
				@flock($lock, LOCK_UN);
				@fclose($lock);
			}
		}
	}
}

?>
