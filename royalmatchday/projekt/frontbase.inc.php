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

define('PARAM_ACTION', 'action');
define('PARAM_PAGE', 'page');
define('PARAM_BLOCK', 'block');
define('PARAM_PAGENUMBER', 'pageno');
define('MSG_KEY_ERROR_PAGENOTFOUND', 'error_page_not_found');

require(BASE_FOLDER . '/admin/config/global.inc.php');

// Load generated configuration through the self-healing runtime loader. A
// partially written PHP cache must never take the whole frontend down.
$configCache = ConfigCacheRuntimeLoader::load(CONFIGCACHE_FILE_FRONTEND, array('page', 'block', 'action'));
$page = $configCache['page'];
$block = $configCache['block'];
$action = $configCache['action'];
if (class_exists('RequestProfiler', true)) {
	RequestProfiler::bootstrap();
}
if (!isset($page['federations'],$page['federation-announcements'],$page['campus-public'],
	$action['manage-campus-center'],$block['projectstatistics'])) {
	// Continue with the last complete route map while a concurrent request rebuilds it.
	if (resetConfigCache(false)) {
		$configCache = ConfigCacheRuntimeLoader::load(CONFIGCACHE_FILE_FRONTEND, array('page', 'block', 'action'), array(), FALSE);
		$page = $configCache['page'];
		$block = $configCache['block'];
		$action = $configCache['action'];
	}
}

// log-in user
$authenticatorClasses = explode(',',getConfig('authentication_mechanism'));
foreach ($authenticatorClasses as $authenticatorClass) {
	$authenticatorClass = trim($authenticatorClass);
	if (!class_exists($authenticatorClass)) {
		throw new Exception('Class not found: ' . $authenticatorClass);
	}
	$authenticator = new $authenticatorClass($website);
	$authenticator->verifyAndUpdateCurrentUser($website->getUser());
}

// load i18n messages
$i18n = I18n::getInstance(getConfig('supported_languages'));
if ($website->getUser()->language != null) {
	try {
		$i18n->setCurrentLanguage($website->getUser()->language);
	} catch (Exception $e) {
		// ignore and use default language
	}
}
$messageCache = ConfigCacheRuntimeLoader::load(
	sprintf(CONFIGCACHE_MESSAGES, $i18n->getCurrentLanguage()),
	array('msg'),
	array('msg' => isset($msg) && is_array($msg) ? $msg : array())
);
$msg = $messageCache['msg'];
$messageCache = ConfigCacheRuntimeLoader::load(
	sprintf(CONFIGCACHE_ENTITYMESSAGES, $i18n->getCurrentLanguage()),
	array('msg'),
	array('msg' => $msg)
);
$msg = $messageCache['msg'];
FanshopDataService::ensureFanshopMessagesLoaded($i18n->getCurrentLanguage());
FederationDataService::bootstrap($db);

?>
