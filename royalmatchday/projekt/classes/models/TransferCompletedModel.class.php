<?php
require_once __DIR__ . '/TransferNegotiationModel.class.php';

class TransferCompletedModel extends TransferNegotiationModel {
	public function getTemplateParameters(bool $forcePresentation = true) {
		return parent::getTemplateParameters($forcePresentation);
	}
}
