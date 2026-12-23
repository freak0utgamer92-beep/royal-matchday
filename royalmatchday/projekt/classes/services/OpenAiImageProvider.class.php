<?php

require_once __DIR__ . '/AiAssetProviderInterface.class.php';

class OpenAiImageProvider implements AiAssetProviderInterface {
	private $apiKey;
	private $model;

	public function __construct($apiKey, $model = 'gpt-image-2') {
		$this->apiKey = trim((string) $apiKey);
		$this->model = trim((string) $model) ?: 'gpt-image-2';
	}

	public function testConnection() {
		$this->request('GET', '/v1/models/' . rawurlencode($this->model));
		return true;
	}

	public function generate($prompt, array $options = array()) {
		$payload = array(
			'model' => $this->model,
			'prompt' => (string) $prompt,
			'n' => 1,
			'size' => isset($options['size']) ? $options['size'] : '1024x1024',
			'quality' => isset($options['quality']) ? $options['quality'] : 'medium',
			'output_format' => 'png',
			'background' => !empty($options['transparent']) ? 'transparent' : 'opaque'
		);
		$response = $this->request('POST', '/v1/images/generations', $payload);
		if (empty($response['data'][0]['b64_json'])) {
			throw new RuntimeException('OpenAI hat keine Bilddaten zurückgegeben.');
		}
		$binary = base64_decode($response['data'][0]['b64_json'], true);
		if ($binary === false || strlen($binary) < 100) {
			throw new RuntimeException('Die von OpenAI gelieferten Bilddaten sind ungültig.');
		}
		return $binary;
	}

	private function request($method, $path, ?array $payload = null) {
		if ($this->apiKey === '') {
			throw new RuntimeException('Kein OpenAI API-Key hinterlegt.');
		}
		if (!function_exists('curl_init')) {
			throw new RuntimeException('Die PHP-cURL-Erweiterung ist auf dem Server nicht aktiv.');
		}
		$curl = curl_init('https://api.openai.com' . $path);
		$headers = array('Authorization: Bearer ' . $this->apiKey, 'Accept: application/json');
		curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 15);
		curl_setopt($curl, CURLOPT_TIMEOUT, 180);
		curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
		if ($payload !== null) {
			$headers[] = 'Content-Type: application/json';
			curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
		}
		curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
		$body = curl_exec($curl);
		$status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
		$error = curl_error($curl);
		curl_close($curl);
		if ($body === false || $error !== '') {
			throw new RuntimeException('OpenAI-Verbindung fehlgeschlagen: ' . $error);
		}
		$data = json_decode($body, true);
		if ($status < 200 || $status >= 300) {
			$message = isset($data['error']['message']) ? $data['error']['message'] : ('HTTP ' . $status);
			throw new RuntimeException('OpenAI-Fehler: ' . $message);
		}
		if (!is_array($data)) {
			throw new RuntimeException('OpenAI hat keine gültige JSON-Antwort geliefert.');
		}
		return $data;
	}
}
