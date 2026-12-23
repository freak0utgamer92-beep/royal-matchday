<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License as published by the Free Software
  Foundation, either version 3 of the License, or any later version.

******************************************************/

/**
 * Reuses the home dashboard data for the global right sidebar.
 */
class HomeDashboardSidebarBlockModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		try {
			$model = new HomeDashboardModel($this->_db, $this->_i18n, $this->_websoccer);
			$params = $model->getSidebarParameters();
		} catch (Throwable $e) {
			// The sidebar is global. Optional dashboard/fan structures must never
			// turn an otherwise valid page into a 500 error while migrations are pending.
			$params = array();
		}

		return array(
			'home_dashboard_club' => isset($params['home_dashboard_club']) ? $params['home_dashboard_club'] : null,
			'home_dashboard_clubs' => isset($params['home_dashboard_clubs']) ? $params['home_dashboard_clubs'] : array(),
			'home_dashboard_status' => isset($params['home_dashboard_status']) ? $params['home_dashboard_status'] : null,
			'home_dashboard_tasks' => isset($params['home_dashboard_tasks']) ? $params['home_dashboard_tasks'] : array()
		);
	}
}

?>
