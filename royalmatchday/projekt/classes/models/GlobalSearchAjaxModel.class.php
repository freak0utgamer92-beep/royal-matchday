<?php

if (!class_exists('GlobalSearchService')) {
	$svc = dirname(__FILE__) . '/../services/GlobalSearchService.class.php';
	if (is_file($svc)) {
		require_once $svc;
	}
}

class GlobalSearchAjaxModel implements IModel {

	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return true;
	}

	public function getTemplateParameters() {
		$query = trim((string) $this->_websoccer->getRequestParameter('query'));
		$items = array();
		try {
			if (class_exists('GlobalSearchService')) {
				$items = GlobalSearchService::search($this->_websoccer, $this->_db, $query, GlobalSearchService::MAX_RESULTS);
			}
		} catch (Exception $e) {
			$items = array();
		}

		$payload = array('items' => $items);
		$json = json_encode($payload, JSON_UNESCAPED_UNICODE);
		if ($json === false) {
			$json = '{"items":[]}';
		}

		return array('json' => $json);
	}
}
