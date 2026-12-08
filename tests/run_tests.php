<?php
/*
 * Nodecode AI for e107 v2.x - Automated Test Suite (Unit + Security + Live TCP Loopback Wire)
 * Copyright (c) 2026 Foresight Labs (MIT License)
 */

error_reporting(E_ALL);
require_once(__DIR__ . '/../nodecode_ai/includes/NodecodeClient.php');

$passed = 0;
$failed = 0;

function nc_assert($cond, $label)
{
	global $passed, $failed;
	if ($cond) {
		$passed++;
	} else {
		$failed++;
		fwrite(STDERR, "FAIL: {$label}\n");
	}
}

function nc_assert_eq($actual, $expected, $label)
{
	global $passed, $failed;
	if ($actual === $expected) {
		$passed++;
	} else {
		$failed++;
		fwrite(STDERR, "FAIL: {$label}\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n");
	}
}

// 1. plugin.xml validity & required fields
$xmlPath = __DIR__ . '/../nodecode_ai/plugin.xml';
nc_assert(file_exists($xmlPath), 'plugin.xml exists');
$xml = simplexml_load_file($xmlPath);
nc_assert($xml !== false, 'plugin.xml parses as valid XML');
nc_assert_eq((string) $xml['name'], 'Nodecode AI', 'plugin.xml name');
nc_assert_eq((string) $xml['version'], '1.0.0', 'plugin.xml version');
nc_assert_eq((string) $xml['compatibility'], '2.0', 'plugin.xml compatibility');
nc_assert_eq((string) $xml->author['name'], 'Foresight Labs', 'plugin.xml author name');
nc_assert_eq((string) $xml->author['url'], 'https://nodecode.ai/', 'plugin.xml author url');
nc_assert_eq((string) $xml->category, 'content', 'plugin.xml category');
nc_assert_eq((string) $xml->license, 'MIT', 'plugin.xml license');
nc_assert(strpos((string) $xml->summary, 'https://nodecode.ai/') !== false, 'plugin.xml summary contains homepage URL');

foreach (array('icon_16.png' => 16, 'icon_32.png' => 32, 'icon_128.png' => 128) as $icon => $sz) {
	$p = __DIR__ . '/../nodecode_ai/images/' . $icon;
	nc_assert(file_exists($p), "icon {$icon} exists");
	$info = getimagesize($p);
	nc_assert($info !== false && $info[0] === $sz && $info[1] === $sz && $info[2] === IMAGETYPE_PNG, "icon {$icon} is {$sz}x{$sz} PNG");
}

require_once(__DIR__ . '/../nodecode_ai/languages/English/English_global.php');
require_once(__DIR__ . '/../nodecode_ai/languages/English/English_admin.php');
nc_assert_eq(LAN_PLUGIN_NODECODE_AI_NAME, 'Nodecode AI', 'English_global LAN constant');
nc_assert_eq(LAN_NODECODE_AI_TAB_WORKBENCH, 'AI Workbench', 'English_admin LAN constant');

// 2. Base URL pinning & SSRF protection
nc_assert_eq(NodecodeClient::validateBaseUrl('https://api.nodecode.ai/v1/'), 'https://api.nodecode.ai/v1', 'accepts canonical HTTPS URL');
nc_assert_eq(NodecodeClient::validateBaseUrl('http://127.0.0.1:9999/v1'), 'http://127.0.0.1:9999/v1', 'accepts loopback for tests');
foreach (array('http://api.nodecode.ai/v1', 'https://evil.example/v1', 'file:///etc/passwd', 'ftp://api.nodecode.ai/v1') as $badUrl) {
	$threw = false;
	try {
		NodecodeClient::validateBaseUrl($badUrl);
	} catch (InvalidArgumentException $e) {
		$threw = true;
	}
	nc_assert($threw, "rejects unsafe base URL: {$badUrl}");
}

// 3. Secret redaction & masking
nc_assert_eq(
	NodecodeClient::redactSecrets('Auth failed for Bearer sk-nc-secret1234567890 token'),
	'Auth failed for Bearer [REDACTED] token',
	'redacts Bearer token'
);
nc_assert_eq(
	NodecodeClient::redactSecrets('Key sk-nc-abcdef123456_xyz rejected'),
	'Key sk-nc-[REDACTED] rejected',
	'redacts sk-nc key'
);
nc_assert_eq(NodecodeClient::maskApiKey('sk-nc-1234567890abcd'), 'sk-nc-...abcd', 'masks API key');
nc_assert_eq(NodecodeClient::maskApiKey(''), '', 'empty key masks to empty');

// 4. Settings normalization & clamping
$norm = NodecodeClient::normalizeSettings(array(
	'model' => 'bad model with spaces!!',
	'temperature' => 9.9,
	'max_tokens' => 999999,
	'system_prompt' => str_repeat('A', 5000),
	'enable_editor_helper' => '1',
));
nc_assert_eq($norm['model'], 'nodecode-cyber-v1', 'invalid model falls back to default');
nc_assert_eq($norm['temperature'], 1.5, 'temperature clamped to 1.5');
nc_assert_eq($norm['max_tokens'], 8192, 'max_tokens clamped to 8192');
nc_assert_eq(strlen($norm['system_prompt']), 4000, 'system_prompt capped at 4000 chars');
nc_assert_eq($norm['enable_editor_helper'], 1, 'enable_editor_helper normalized');

$normLow = NodecodeClient::normalizeSettings(array('temperature' => -2.0, 'max_tokens' => 10, 'enable_editor_helper' => 0));
nc_assert_eq($normLow['temperature'], 0.0, 'temperature clamped to 0.0');
nc_assert_eq($normLow['max_tokens'], 64, 'max_tokens clamped to 64');
nc_assert_eq($normLow['enable_editor_helper'], 0, 'enable_editor_helper 0');

// 5. Action allow-list & message builder
foreach (array('draft', 'improve', 'expand', 'summarize', 'seo', 'custom') as $act) {
	nc_assert(NodecodeClient::isAllowedAction($act), "allows action {$act}");
}
nc_assert(!NodecodeClient::isAllowedAction('exec_shell'), 'rejects unknown action');

$msgs = NodecodeClient::buildActionMessages('draft', 'Bullet points here', '', 'My Title', 'Use concise prose.');
nc_assert_eq(count($msgs), 2, 'buildActionMessages returns system + user');
nc_assert(strpos($msgs[0]['content'], 'Use concise prose.') !== false, 'system prompt appended');
nc_assert(strpos($msgs[1]['content'], 'My Title') !== false, 'title included');

$oversizeThrew = false;
try {
	NodecodeClient::buildActionMessages('draft', str_repeat('x', 33000));
} catch (InvalidArgumentException $e) {
	$oversizeThrew = true;
}
nc_assert($oversizeThrew, 'rejects oversized input');

// 6. SEO JSON & fallback parsing
$seo1 = NodecodeClient::parseSeoResponse('{"description": "Fast EU-based AI writing assistant.", "keywords": ["e107", "ai", "seo", "e107"]}');
nc_assert_eq($seo1['description'], 'Fast EU-based AI writing assistant.', 'parses JSON SEO description');
nc_assert_eq($seo1['keywords'], 'e107, ai, seo', 'deduplicates JSON SEO keywords');

$seo2 = NodecodeClient::parseSeoResponse("```json\n{\"description\":\"" . str_repeat('z', 200) . "\",\"keywords\":\"cms, php, nodecode\"}\n```");
nc_assert_eq(strlen($seo2['description']), 160, 'truncates long SEO description to 160 chars');
nc_assert_eq($seo2['keywords'], 'cms, php, nodecode', 'parses fenced JSON SEO keywords');

$seo3 = NodecodeClient::parseSeoResponse("Description: Plain fallback summary.\nKeywords: news, writing");
nc_assert_eq($seo3['description'], 'Plain fallback summary.', 'parses plain fallback description');
nc_assert_eq($seo3['keywords'], 'news, writing', 'parses plain fallback keywords');

// 7. Mock transport tests
$emptyClient = new NodecodeClient('https://api.nodecode.ai/v1', function () {
	return array('status' => 200, 'headers' => array(), 'body' => '{}', 'error' => '');
});
$rEmpty = $emptyClient->chatCompletion('', 'nodecode-cyber-v1', $msgs);
nc_assert(!$rEmpty['ok'] && $rEmpty['status'] === 401, 'empty API key returns 401 without network call');

$r402Client = new NodecodeClient('https://api.nodecode.ai/v1', function () {
	return array(
		'status' => 402,
		'headers' => array(),
		'body' => json_encode(array('error' => array('message' => 'Low balance', 'refill_url' => 'https://nodecode.ai/account/billing'))),
		'error' => '',
	);
});
$r402 = $r402Client->chatCompletion('sk-nc-test1234', 'nodecode-cyber-v1', $msgs);
nc_assert(!$r402['ok'] && $r402['status'] === 402 && ($r402['refill_url'] ?? '') === 'https://nodecode.ai/account/billing', '402 propagates refill_url');

$r429Client = new NodecodeClient('https://api.nodecode.ai/v1', function () {
	return array(
		'status' => 429,
		'headers' => array('retry-after' => '17'),
		'body' => json_encode(array('error' => array('message' => 'Too many requests for sk-nc-secret999'))),
		'error' => '',
	);
});
$r429 = $r429Client->chatCompletion('sk-nc-secret999', 'nodecode-cyber-v1', $msgs);
nc_assert(!$r429['ok'] && $r429['status'] === 429 && ($r429['retry_after'] ?? 0) === 17, '429 propagates retry_after');
nc_assert(strpos($r429['error'], 'secret999') === false, '429 redacts API key from error');

$r302Client = new NodecodeClient('https://api.nodecode.ai/v1', function () {
	return array('status' => 302, 'headers' => array('location' => 'https://attacker.invalid'), 'body' => '', 'error' => '');
});
$r302 = $r302Client->chatCompletion('sk-nc-test1234', 'nodecode-cyber-v1', $msgs);
nc_assert(!$r302['ok'] && $r302['status'] === 502 && strpos($r302['error'], 'redirect') !== false, '302 redirect refused');

// 8. Real TCP loopback HTTP/1.1 wire test via PHP built-in server + real cURL transport
$serverScript = sys_get_temp_dir() . '/nc_e107_wire_' . getmypid() . '.php';
file_put_contents($serverScript, <<<'SRV'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
header('Content-Type: application/json');
if ($path === '/v1/models') {
	echo json_encode(array('object' => 'list', 'data' => array(
		array('id' => 'nodecode-cyber-v1'),
		array('id' => 'nodecode-decide-v1'),
	)));
	exit;
}
if ($path === '/v1/chat/completions') {
	if ($auth === 'Bearer sk-nc-redirect') {
		http_response_code(302);
		header('Location: http://127.0.0.1/should-not-follow');
		exit;
	}
	if ($auth === 'Bearer sk-nc-401') {
		http_response_code(401);
		echo json_encode(array('error' => array('message' => 'Bad key sk-nc-401')));
		exit;
	}
	if ($auth === 'Bearer sk-nc-402') {
		http_response_code(402);
		echo json_encode(array('error' => array('message' => 'Out of credits', 'refill_url' => 'https://nodecode.ai/account/billing')));
		exit;
	}
	$req = json_decode(file_get_contents('php://input'), true);
	echo json_encode(array(
		'id' => 'chatcmpl-test',
		'model' => $req['model'] ?? 'nodecode-cyber-v1',
		'choices' => array(array(
			'index' => 0,
			'message' => array('role' => 'assistant', 'content' => 'Wire OK: ' . ($req['messages'][1]['content'] ?? '')),
		)),
		'usage' => array('prompt_tokens' => 12, 'completion_tokens' => 5),
	));
	exit;
}
http_response_code(404);
echo json_encode(array('error' => 'not found'));
SRV
);

$port = 18700 + (getmypid() % 900);
$cmd = sprintf('%s -S 127.0.0.1:%d %s >/dev/null 2>&1 & echo $!', escapeshellarg(PHP_BINARY), $port, escapeshellarg($serverScript));
$srvPid = (int) trim((string) shell_exec($cmd));
$ready = false;
for ($i = 0; $i < 30; $i++) {
	$fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
	if ($fp) {
		fclose($fp);
		$ready = true;
		break;
	}
	usleep(100000);
}
nc_assert($ready, 'loopback wire test server started');

if ($ready) {
	$wireClient = new NodecodeClient("http://127.0.0.1:{$port}/v1");

	$wm = $wireClient->listModels();
	nc_assert($wm['ok'] && count($wm['models']) === 2 && $wm['models'][0] === 'nodecode-cyber-v1', 'wire GET /v1/models');

	$wc = $wireClient->chatCompletion('sk-nc-validkey', 'nodecode-cyber-v1', $msgs);
	nc_assert($wc['ok'] && strpos($wc['content'], 'Wire OK:') === 0, 'wire POST /v1/chat/completions 200');

	$w401 = $wireClient->chatCompletion('sk-nc-401', 'nodecode-cyber-v1', $msgs);
	nc_assert(!$w401['ok'] && $w401['status'] === 401 && strpos($w401['error'], 'sk-nc-401') === false, 'wire 401 + secret redaction');

	$w402 = $wireClient->chatCompletion('sk-nc-402', 'nodecode-cyber-v1', $msgs);
	nc_assert(!$w402['ok'] && $w402['status'] === 402 && ($w402['refill_url'] ?? '') === 'https://nodecode.ai/account/billing', 'wire 402 + refill_url');

	$w302 = $wireClient->chatCompletion('sk-nc-redirect', 'nodecode-cyber-v1', $msgs);
	nc_assert(!$w302['ok'] && $w302['status'] === 502 && strpos($w302['error'], 'redirect') !== false, 'wire 302 redirect refused');
}

if ($srvPid > 0) {
	exec("kill {$srvPid} 2>/dev/null");
}
@unlink($serverScript);

// 9. Static security hygiene checks on plugin source
$adminConfigSrc = file_get_contents(__DIR__ . '/../nodecode_ai/admin_config.php');
$adminAjaxSrc = file_get_contents(__DIR__ . '/../nodecode_ai/admin_ajax.php');
$eHeaderSrc = file_get_contents(__DIR__ . '/../nodecode_ai/e_header.php');
$jsSrc = file_get_contents(__DIR__ . '/../nodecode_ai/js/nodecode_ai.js');

nc_assert(strpos($adminConfigSrc, "getperms('P')") !== false, 'admin_config enforces getperms(P)');
nc_assert(strpos($adminConfigSrc, 'value=""') !== false, 'admin_config never echoes stored API key into input value');
nc_assert(strpos($adminAjaxSrc, "getperms('P')") !== false, 'admin_ajax enforces getperms(P)');
nc_assert(strpos($adminAjaxSrc, 'checkFormToken') !== false, 'admin_ajax enforces e107 CSRF token');
nc_assert(strpos($eHeaderSrc, "deftrue('e_ADMIN_AREA')") !== false, 'e_header restricted to e_ADMIN_AREA');
nc_assert(strpos($jsSrc, 'innerHTML') === false, 'JS avoids innerHTML for zero DOM XSS');

echo "TESTS PASSED: {$passed}, FAILED: {$failed}\n";
exit($failed > 0 ? 1 : 0);
