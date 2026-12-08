<?php
/*
 * Nodecode AI - Admin-only AJAX endpoint
 * Copyright (c) 2026 Foresight Labs (MIT License)
 */

define('e_ADMIN_AREA', true);
define('e_MINIMAL', true);
require_once(__DIR__ . '/../../class2.php');
require_once(__DIR__ . '/includes/NodecodeClient.php');

function nodecode_ai_send_json($status, array $payload)
{
	while (ob_get_level() > 0) {
		ob_end_clean();
	}
	http_response_code((int) $status);
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store, no-cache, must-revalidate');
	header('X-Content-Type-Options: nosniff');
	echo json_encode($payload);
	exit;
}

if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper($_SERVER['REQUEST_METHOD']) !== 'POST') {
	nodecode_ai_send_json(405, array('ok' => false, 'error' => 'Method not allowed.'));
}

if (!defined('ADMIN') || !ADMIN || !getperms('P')) {
	nodecode_ai_send_json(403, array('ok' => false, 'error' => 'Admin permission required.'));
}

$rawBody = file_get_contents('php://input');
$data = array();
if (is_string($rawBody) && trim($rawBody) !== '') {
	$decoded = json_decode($rawBody, true);
	if (is_array($decoded)) {
		$data = $decoded;
	}
}
if (empty($data) && !empty($_POST)) {
	$data = $_POST;
}

$token = '';
if (!empty($data['e_token']) && is_string($data['e_token'])) {
	$token = $data['e_token'];
} elseif (!empty($data['e-token']) && is_string($data['e-token'])) {
	$token = $data['e-token'];
} elseif (!empty($_SERVER['HTTP_X_NODECODE_TOKEN'])) {
	$token = (string) $_SERVER['HTTP_X_NODECODE_TOKEN'];
}

$session = e107::getSession();
if ($token === '' || !$session->checkFormToken($token)) {
	nodecode_ai_send_json(403, array('ok' => false, 'error' => 'Invalid or expired CSRF token. Reload the page and retry.'));
}

$action = isset($data['action']) ? trim((string) $data['action']) : '';
$pref = e107::pref('nodecode_ai');
if (!is_array($pref)) {
	$pref = array();
}

$apiKey = isset($pref['api_key']) ? trim((string) $pref['api_key']) : '';
$settings = NodecodeClient::normalizeSettings($pref);
$client = new NodecodeClient();

if ($action === 'test_connection') {
	$res = $client->listModels($apiKey);
	if (!$res['ok']) {
		nodecode_ai_send_json($res['status'], array(
			'ok' => false,
			'error' => $res['error'],
		));
	}

	nodecode_ai_send_json(200, array(
		'ok' => true,
		'configured' => ($apiKey !== ''),
		'model' => $settings['model'],
		'models' => $res['models'],
	));
}

if (!NodecodeClient::isAllowedAction($action)) {
	nodecode_ai_send_json(400, array('ok' => false, 'error' => 'Unknown action requested.'));
}

$input = isset($data['input']) ? (string) $data['input'] : '';
$customPrompt = isset($data['custom_prompt']) ? (string) $data['custom_prompt'] : '';
$title = isset($data['title']) ? (string) $data['title'] : '';

try {
	$messages = NodecodeClient::buildActionMessages(
		$action,
		$input,
		$customPrompt,
		$title,
		$settings['system_prompt']
	);
} catch (InvalidArgumentException $ex) {
	nodecode_ai_send_json(400, array('ok' => false, 'error' => $ex->getMessage()));
}

$res = $client->chatCompletion(
	$apiKey,
	$settings['model'],
	$messages,
	$settings['temperature'],
	$settings['max_tokens']
);

if (!$res['ok']) {
	$errPayload = array(
		'ok' => false,
		'error' => $res['error'],
	);
	if (!empty($res['refill_url'])) {
		$errPayload['refill_url'] = $res['refill_url'];
	}
	if (!empty($res['retry_after'])) {
		$errPayload['retry_after'] = $res['retry_after'];
	}
	nodecode_ai_send_json($res['status'], $errPayload);
}

$payload = array(
	'ok' => true,
	'action' => $action,
	'model' => $res['model'],
	'content' => $res['content'],
	'usage' => $res['usage'],
);

if ($action === 'seo') {
	$payload['seo'] = NodecodeClient::parseSeoResponse($res['content']);
}

nodecode_ai_send_json(200, $payload);
