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
 * The default skin which is based on Twitter Bootstrap.
 * Defines all basic CSS and JavaScript files needed for all components.
 *
 * @author Ingo Hofmann
 */
class DefaultBootstrapSkin implements ISkin {
	protected $_websoccer;
	
	private function _versioned($urlPath, $absoluteFilePath) {
		if (is_string($absoluteFilePath) && file_exists($absoluteFilePath)) {
			$ts = @filemtime($absoluteFilePath);
			if ($ts) {
				return $urlPath . '?v=' . $ts;
			}
		}
		return $urlPath;
	}

	/**
	 * @param WebSoccer $websoccer request context.
	 */
	public function __construct($websoccer) {
		$this->_websoccer = $websoccer;
	}

	/**
	 * @see ISkin::getTemplatesSubDirectory()
	 */
	public function getTemplatesSubDirectory() {
		return 'default';
	}

	/**
	 * @see ISkin::getCssSources()
	 */
	public function getCssSources() {
		$dir = getConfig('context_root') . '/css/';
		// Ship the compatibility layer locally. It prevents a remote stylesheet from
		// arriving after the Stadium shell and briefly repainting the old skin.
		$files[] = $dir . 'bootstrap.min.css';
		$files[] = $dir . 'fontawesome-3.2.1.css';
		$files[] = $dir . 'defaultskin.css';
		$files[] = $dir . 'websoccer.css';
		$files[] = $dir . 'bootstrap-responsive.min.css';
		$files[] = $this->_versioned($dir . 'shared-form-controls.css', BASE_FOLDER . '/css/shared-form-controls.css');

		return $files;
	}

	/**
	 * @see ISkin::getJavaScriptSources()
	 */
	public function getJavaScriptSources() {
		$dir = getConfig('context_root') . '/js/';
		$files[] = '//code.jquery.com/jquery-1.11.1.min.js';

		// IMPORTANT: Keep the non-minified stack in production as well.
		// The minified bundle may lag behind and makes hotfixes (AJAX/debug/cache) invisible.
		$files[] = $this->_versioned($dir . 'bootstrap.min.js', BASE_FOLDER . '/js/bootstrap.min.js');
		$files[] = $this->_versioned($dir . 'jquery.blockUI.js', BASE_FOLDER . '/js/jquery.blockUI.js');
		$files[] = $this->_versioned($dir . 'wsbase.js', BASE_FOLDER . '/js/wsbase.js');
		$files[] = $this->_versioned($dir . 'money-input-format.js', BASE_FOLDER . '/js/money-input-format.js');
		$files[] = $this->_versioned($dir . 'legacy-text-contrast.js', BASE_FOLDER . '/js/legacy-text-contrast.js');
		$files[] = $this->_versioned($dir . 'clublogo-darkdetect.js', BASE_FOLDER . '/js/clublogo-darkdetect.js');
		$files[] = $this->_versioned($dir . 'profile-links.js', BASE_FOLDER . '/js/profile-links.js');

		return $files;
	}

	/**
	 * @see ISkin::getTemplate()
	 */
	public function getTemplate($templateName) {
		// If caller already specifies a subpath (e.g. "views/foo"), do not rewrite it.
		if (strpos((string) $templateName, '/') !== false) {
			return $templateName . '.twig';
		}

		// Most page templates live in templates/<skin>/views/.
		// Fall back to templates/<skin>/ for legacy layouts.
		$subDir = (string) $this->getTemplatesSubDirectory();
		$viewsCandidate = $subDir . '/views/' . $templateName . '.twig';
		if (defined('TEMPLATES_FOLDER') && file_exists(TEMPLATES_FOLDER . '/' . $viewsCandidate)) {
			return 'views/' . $templateName . '.twig';
		}

		return $templateName . '.twig';
	}

	/**
	 * @see ISkin::getImage()
	 */
	public function getImage($fileName) {
		if (file_exists(BASE_FOLDER . '/img/' . $fileName)) {
			return getConfig('context_root') . '/img/' . $fileName;
		}

		return FALSE;
	}

	/**
	 * @return string skin name
	 */
	public function __toString() {
		return 'DefaultBootstrapSkin';
	}
}

?>
