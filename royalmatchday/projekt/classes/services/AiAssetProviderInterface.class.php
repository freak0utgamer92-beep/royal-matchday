<?php

interface AiAssetProviderInterface {
	public function testConnection();
	public function generate($prompt, array $options = array());
}
