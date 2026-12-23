<?php
class MediaCenterAutomationJob extends AbstractJob {
	public function execute(){if(!(bool)getConfig('media_center_enabled',1))return;MediaCenterDataService::processAutomation($this->_websoccer,$this->_db);}
}
?>
