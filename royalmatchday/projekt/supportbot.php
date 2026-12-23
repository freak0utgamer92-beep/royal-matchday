<?php
/******************************************************
  KI Support Bot – API-Endpoint für Chat-Anfragen.
  Liefert nur gespeicherte Inhalte, keine freien KI-Antworten.
******************************************************/

define('BASE_FOLDER', __DIR__);
require(BASE_FOLDER . '/frontbase.inc.php');

header('Content-type: application/json; charset=utf-8');

$query = isset($_REQUEST['q']) ? trim((string) $_REQUEST['q']) : '';
$action = isset($_REQUEST['action']) ? trim((string) $_REQUEST['action']) : 'ask';

$output = ['ok' => true, 'greeting' => '', 'answer' => '', 'title' => '', 'url' => '', 'url_label' => ''];

try {
	if (getConfig('offline') === 'offline') {
		$output['ok'] = false;
		$output['answer'] = 'Der Support-Bot ist im Offline-Modus nicht verfügbar.';
		echo json_encode($output);
		exit;
	}

	if ($action === 'init') {
		$output['greeting'] = SupportBotDataService::getGreeting($db);
		echo json_encode($output);
		exit;
	}

	if ($action === 'ask') {
		if (!strlen($query)) {
			$output['answer'] = SupportBotDataService::getFallback($db);
			echo json_encode($output);
			exit;
		}

		try {
			$article = SupportHelpService::suggestArticles($db,$query)[0] ?? null;
		} catch (Throwable $e) {
			$article = null;
		}
		if ($article) {
			$output['answer'] = mb_substr($article['body'],0,1800);
			$output['title'] = $article['title'];
			$output['url'] = WebSoccer::getInstance()->getInternalUrl('help-center','view=knowledge&q='.rawurlencode($article['title']));
			$output['url_label'] = 'Hilfeartikel öffnen';
			echo json_encode($output);
			exit;
		}
		$result = SupportBotDataService::findBestAnswer($db, $query);
		if ($result['found']) {
			$output['answer'] = $result['content'];
			$output['title'] = $result['title'];
			$output['url'] = $result['link_url'];
			$output['url_label'] = $result['link_label'];
		} else {
			$output['answer'] = SupportBotDataService::getFallback($db);
			$ws = WebSoccer::getInstance();
			$output['url'] = (int)$ws->getUser()->id > 0 ? $ws->getInternalUrl('support-ticket-create')
				: $ws->getInternalUrl('help-center','view=contact');
			$output['url_label'] = 'Anfrage erstellen';
		}
		echo json_encode($output);
		exit;
	}

	$output['ok'] = false;
	$output['answer'] = SupportBotDataService::getFallback($db);

} catch (Exception $e) {
	$output['ok'] = false;
	$output['answer'] = 'Zu diesem Thema habe ich aktuell keine Informationen. Bitte wende dich an den Support.';
}

echo json_encode($output);
