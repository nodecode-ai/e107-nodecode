<?php
/*
 * Nodecode AI - Zero-dependency PHP client for the Nodecode API (https://api.nodecode.ai/v1)
 * Copyright (c) 2026 Foresight Labs (MIT License)
 *
 * Security & privacy invariants:
 * - Outbound URLs strictly pinned to https://api.nodecode.ai/v1 (loopback allowed only in automated tests).
 * - HTTP redirects refused so Authorization headers never leak cross-origin.
 * - TLS peer and host verification enforced on HTTPS.
 * - Response body capped at 2 MiB.
 * - API keys (sk-nc-... / Bearer ...) redacted from all error strings.
 * - Zero prompt or response logging.
 */

if (!class_exists('NodecodeClient')) {

class NodecodeClient
{
	const DEFAULT_BASE_URL = 'https://api.nodecode.ai/v1';
	const DEFAULT_MODEL = 'nodecode-cyber-v1';
	const VERSION = '1.0.0';
	const MAX_RESPONSE_BYTES = 2097152; // 2 MiB
	const MAX_INPUT_CHARS = 32000;
	const MAX_PROMPT_CHARS = 4000;
	const MAX_SYSTEM_CHARS = 4000;
	const CONNECT_TIMEOUT = 10;
	const REQUEST_TIMEOUT = 90;

	/** @var string */
	private $baseUrl;

	/** @var callable|null */
	private $transport;

	/** @var array */
	private static $allowedActions = array(
		'draft',
		'improve',
		'expand',
		'summarize',
		'seo',
		'custom',
	);

	/**
	 * @param string        $baseUrl   Must be https://api.nodecode.ai/v1 (or http://127.0.0.1 / http://localhost in tests).
	 * @param callable|null $transport Optional callable($method, $url, $headers, $body) => array('status'=>int,'headers'=>array,'body'=>string,'error'=>string)
	 */
	public function __construct($baseUrl = self::DEFAULT_BASE_URL, $transport = null)
	{
		$this->baseUrl = self::validateBaseUrl($baseUrl);
		$this->transport = is_callable($transport) ? $transport : null;
	}

	/**
	 * Strictly pin outbound API base URL to api.nodecode.ai over HTTPS (or loopback for automated tests).
	 *
	 * @param string $url
	 * @return string
	 */
	public static function validateBaseUrl($url)
	{
		$url = rtrim(trim((string) $url), '/');
		if ($url === '') {
			return self::DEFAULT_BASE_URL;
		}
		$parts = parse_url($url);
		if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
			throw new InvalidArgumentException('Invalid Nodecode API base URL.');
		}
		$scheme = strtolower($parts['scheme']);
		$host = strtolower($parts['host']);

		if ($host === 'api.nodecode.ai') {
			if ($scheme !== 'https') {
				throw new InvalidArgumentException('Nodecode API requires HTTPS.');
			}
			return $url;
		}

		if (($host === '127.0.0.1' || $host === 'localhost' || $host === '::1') && ($scheme === 'http' || $scheme === 'https')) {
			return $url;
		}

		throw new InvalidArgumentException('Outbound requests are restricted to https://api.nodecode.ai/v1.');
	}

	/**
	 * Redact sk-nc-... and Bearer tokens from error text.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function redactSecrets($text)
	{
		$text = (string) $text;
		$text = preg_replace('/(Bearer\s+)[A-Za-z0-9_\-\.]+/i', '$1[REDACTED]', $text);
		$text = preg_replace('/sk-nc-[A-Za-z0-9_\-]+/', 'sk-nc-[REDACTED]', $text);
		return $text;
	}

	/**
	 * Mask a stored API key for safe display (never exposes full key).
	 *
	 * @param string $apiKey
	 * @return string
	 */
	public static function maskApiKey($apiKey)
	{
		$apiKey = trim((string) $apiKey);
		if ($apiKey === '') {
			return '';
		}
		$len = strlen($apiKey);
		if ($len <= 8) {
			return str_repeat('*', $len);
		}
		return substr($apiKey, 0, 6) . '...' . substr($apiKey, -4);
	}

	/**
	 * Sanitize and clamp plugin settings.
	 *
	 * @param array $raw
	 * @return array
	 */
	public static function normalizeSettings(array $raw)
	{
		$model = isset($raw['model']) ? trim((string) $raw['model']) : self::DEFAULT_MODEL;
		if ($model === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\-\/]{0,95}$/', $model)) {
			$model = self::DEFAULT_MODEL;
		}

		$temperature = isset($raw['temperature']) ? (float) $raw['temperature'] : 0.3;
		if ($temperature < 0.0) {
			$temperature = 0.0;
		} elseif ($temperature > 1.5) {
			$temperature = 1.5;
		}
		$temperature = round($temperature, 2);

		$maxTokens = isset($raw['max_tokens']) ? (int) $raw['max_tokens'] : 1200;
		if ($maxTokens < 64) {
			$maxTokens = 64;
		} elseif ($maxTokens > 8192) {
			$maxTokens = 8192;
		}

		$systemPrompt = isset($raw['system_prompt']) ? trim((string) $raw['system_prompt']) : '';
		if (strlen($systemPrompt) > self::MAX_SYSTEM_CHARS) {
			$systemPrompt = substr($systemPrompt, 0, self::MAX_SYSTEM_CHARS);
		}

		$enableEditor = !empty($raw['enable_editor_helper']) ? 1 : 0;

		return array(
			'model' => $model,
			'temperature' => $temperature,
			'max_tokens' => $maxTokens,
			'system_prompt' => $systemPrompt,
			'enable_editor_helper' => $enableEditor,
		);
	}

	/**
	 * Validate an action string against the strict allow-list.
	 *
	 * @param string $action
	 * @return bool
	 */
	public static function isAllowedAction($action)
	{
		return in_array((string) $action, self::$allowedActions, true);
	}

	/**
	 * Build OpenAI-compatible chat messages for a CMS editorial action.
	 *
	 * @param string $action
	 * @param string $input
	 * @param string $customPrompt
	 * @param string $title
	 * @param string $systemPrompt
	 * @return array
	 */
	public static function buildActionMessages($action, $input, $customPrompt = '', $title = '', $systemPrompt = '')
	{
		if (!self::isAllowedAction($action)) {
			throw new InvalidArgumentException('Unsupported Nodecode AI action.');
		}

		$input = trim((string) $input);
		$customPrompt = trim((string) $customPrompt);
		$title = trim((string) $title);
		$systemPrompt = trim((string) $systemPrompt);

		if (strlen($input) > self::MAX_INPUT_CHARS) {
			throw new InvalidArgumentException('Input exceeds maximum length of ' . self::MAX_INPUT_CHARS . ' characters.');
		}
		if (strlen($customPrompt) > self::MAX_PROMPT_CHARS) {
			throw new InvalidArgumentException('Custom prompt exceeds maximum length of ' . self::MAX_PROMPT_CHARS . ' characters.');
		}

		if ($action === 'custom') {
			if ($customPrompt === '' && $input === '') {
				throw new InvalidArgumentException('Please enter a prompt or source text.');
			}
		} elseif ($input === '' && $title === '') {
			throw new InvalidArgumentException('Please provide a title or source text.');
		}

		$baseSystem = 'You are an editorial writing assistant inside e107 CMS. Return clean, ready-to-publish HTML or plain prose without conversational preamble or filler.';
		if ($action === 'seo') {
			$baseSystem = 'You are an SEO metadata assistant for e107 CMS. Return ONLY a strict JSON object with two string keys: "description" (concise meta description, max 155 characters, no quotes wrapping the whole value) and "keywords" (5 to 8 concise comma-separated keywords). Do not include markdown fences or extra text.';
		}

		if ($systemPrompt !== '') {
			$baseSystem .= "\n\nAdditional site guidelines:\n" . $systemPrompt;
		}

		$contextParts = array();
		if ($title !== '') {
			$contextParts[] = "Title: " . $title;
		}
		if ($input !== '') {
			$contextParts[] = "Content:\n" . $input;
		}
		$contextBlock = implode("\n\n", $contextParts);

		switch ($action) {
			case 'draft':
				$userContent = "Write a clear, well-structured article draft based on the following title/outline:\n\n" . $contextBlock;
				break;
			case 'improve':
				$userContent = "Proofread and tighten the following text for clarity, grammar, and flow while preserving meaning and structure:\n\n" . $contextBlock;
				break;
			case 'expand':
				$userContent = "Expand the following draft with concrete supporting details while keeping the tone natural and direct:\n\n" . $contextBlock;
				break;
			case 'summarize':
				$userContent = "Write a concise summary (2 to 4 sentences) of the following content:\n\n" . $contextBlock;
				break;
			case 'seo':
				$userContent = "Generate an SEO meta description and comma-separated keywords as JSON for this e107 page:\n\n" . $contextBlock;
				break;
			case 'custom':
			default:
				$userContent = $customPrompt;
				if ($contextBlock !== '') {
					$userContent .= "\n\nReference context:\n" . $contextBlock;
				}
				break;
		}

		return array(
			array('role' => 'system', 'content' => $baseSystem),
			array('role' => 'user', 'content' => $userContent),
		);
	}

	/**
	 * Parse SEO JSON response (tolerates code fences or plain key/value fallback).
	 *
	 * @param string $text
	 * @return array array('description' => string, 'keywords' => string)
	 */
	public static function parseSeoResponse($text)
	{
		$raw = trim((string) $text);
		$candidate = $raw;

		if (preg_match('/```(?:json)?\s*(\{[\s\S]*?\})\s*```/i', $raw, $m)) {
			$candidate = $m[1];
		} elseif (preg_match('/(\{[\s\S]*\})/', $raw, $m)) {
			$candidate = $m[1];
		}

		$decoded = json_decode($candidate, true);
		$description = '';
		$keywords = '';

		if (is_array($decoded)) {
			if (isset($decoded['description']) && is_string($decoded['description'])) {
				$description = trim($decoded['description']);
			} elseif (isset($decoded['meta_description']) && is_string($decoded['meta_description'])) {
				$description = trim($decoded['meta_description']);
			}

			if (isset($decoded['keywords'])) {
				if (is_array($decoded['keywords'])) {
					$keywords = implode(', ', array_filter(array_map('trim', $decoded['keywords'])));
				} elseif (is_string($decoded['keywords'])) {
					$keywords = trim($decoded['keywords']);
				}
			} elseif (isset($decoded['tags'])) {
				if (is_array($decoded['tags'])) {
					$keywords = implode(', ', array_filter(array_map('trim', $decoded['tags'])));
				} elseif (is_string($decoded['tags'])) {
					$keywords = trim($decoded['tags']);
				}
			}
		} else {
			if (preg_match('/description\s*:\s*(.+)/i', $raw, $md)) {
				$description = trim($md[1], " \t\n\r\0\x0B\"'");
			}
			if (preg_match('/(?:keywords|tags)\s*:\s*(.+)/i', $raw, $mk)) {
				$keywords = trim($mk[1], " \t\n\r\0\x0B\"'");
			}
			if ($description === '' && $raw !== '') {
				$description = preg_replace('/\s+/', ' ', $raw);
			}
		}

		$description = preg_replace('/\s+/', ' ', trim($description));
		if (strlen($description) > 160) {
			$description = rtrim(substr($description, 0, 157)) . '...';
		}

		$kwList = array();
		foreach (explode(',', $keywords) as $kw) {
			$kw = trim($kw, " \t\n\r\0\x0B\"'#");
			if ($kw !== '' && !in_array(strtolower($kw), array_map('strtolower', $kwList), true)) {
				$kwList[] = $kw;
			}
			if (count($kwList) >= 10) {
				break;
			}
		}

		return array(
			'description' => $description,
			'keywords' => implode(', ', $kwList),
		);
	}

	/**
	 * Fetch available models from GET /v1/models (works publicly or with Bearer key).
	 *
	 * @param string $apiKey
	 * @return array
	 */
	public function listModels($apiKey = '')
	{
		$headers = array(
			'Accept: application/json',
			'User-Agent: e107-nodecode/' . self::VERSION,
		);
		$apiKey = trim((string) $apiKey);
		if ($apiKey !== '') {
			$headers[] = 'Authorization: Bearer ' . $apiKey;
		}

		$res = $this->request('GET', $this->baseUrl . '/models', $headers, null);
		if (!$res['ok']) {
			return $res;
		}

		$decoded = json_decode($res['body'], true);
		if (!is_array($decoded) || !isset($decoded['data']) || !is_array($decoded['data'])) {
			return array(
				'ok' => false,
				'status' => 502,
				'error' => 'Unexpected response format from Nodecode /v1/models.',
			);
		}

		$models = array();
		foreach ($decoded['data'] as $item) {
			if (is_array($item) && !empty($item['id']) && is_string($item['id'])) {
				$models[] = $item['id'];
			}
		}

		return array(
			'ok' => true,
			'status' => $res['status'],
			'models' => $models,
		);
	}

	/**
	 * Run an OpenAI-compatible chat completion against POST /v1/chat/completions.
	 *
	 * @param string $apiKey
	 * @param string $model
	 * @param array  $messages
	 * @param float  $temperature
	 * @param int    $maxTokens
	 * @return array
	 */
	public function chatCompletion($apiKey, $model, array $messages, $temperature = 0.3, $maxTokens = 1200)
	{
		$apiKey = trim((string) $apiKey);
		if ($apiKey === '') {
			return array(
				'ok' => false,
				'status' => 401,
				'error' => 'Nodecode API key is not configured. Add it in Nodecode AI Settings.',
			);
		}

		$norm = self::normalizeSettings(array(
			'model' => $model,
			'temperature' => $temperature,
			'max_tokens' => $maxTokens,
		));

		$payload = json_encode(array(
			'model' => $norm['model'],
			'messages' => $messages,
			'temperature' => $norm['temperature'],
			'max_tokens' => $norm['max_tokens'],
			'stream' => false,
		));
		if ($payload === false) {
			return array(
				'ok' => false,
				'status' => 400,
				'error' => 'Failed to encode request payload as JSON.',
			);
		}

		$headers = array(
			'Authorization: Bearer ' . $apiKey,
			'Content-Type: application/json',
			'Accept: application/json',
			'User-Agent: e107-nodecode/' . self::VERSION,
		);

		$res = $this->request('POST', $this->baseUrl . '/chat/completions', $headers, $payload);
		if (!$res['ok']) {
			return $res;
		}

		$decoded = json_decode($res['body'], true);
		if (!is_array($decoded) || empty($decoded['choices'][0]['message'])) {
			return array(
				'ok' => false,
				'status' => 502,
				'error' => 'Unexpected response format from Nodecode API.',
			);
		}

		$content = isset($decoded['choices'][0]['message']['content'])
			? (string) $decoded['choices'][0]['message']['content']
			: '';

		return array(
			'ok' => true,
			'status' => $res['status'],
			'content' => trim($content),
			'model' => isset($decoded['model']) ? (string) $decoded['model'] : $norm['model'],
			'usage' => isset($decoded['usage']) && is_array($decoded['usage']) ? $decoded['usage'] : array(),
		);
	}

	private function request($method, $url, array $headers, $body)
	{
		if ($this->transport !== null) {
			$raw = call_user_func($this->transport, $method, $url, $headers, $body);
		} elseif (function_exists('curl_init')) {
			$raw = $this->curlRequest($method, $url, $headers, $body);
		} else {
			$raw = $this->streamRequest($method, $url, $headers, $body);
		}

		$status = isset($raw['status']) ? (int) $raw['status'] : 0;
		$respBody = isset($raw['body']) ? (string) $raw['body'] : '';
		$respHeaders = isset($raw['headers']) && is_array($raw['headers']) ? $raw['headers'] : array();
		$err = isset($raw['error']) ? (string) $raw['error'] : '';

		if ($err !== '') {
			return array(
				'ok' => false,
				'status' => $status > 0 ? $status : 502,
				'error' => self::redactSecrets($err),
			);
		}

		if ($status >= 300 && $status < 400) {
			return array(
				'ok' => false,
				'status' => 502,
				'error' => 'Refused unexpected HTTP ' . $status . ' redirect from API endpoint.',
			);
		}

		if ($status >= 200 && $status < 300) {
			return array(
				'ok' => true,
				'status' => $status,
				'body' => $respBody,
				'headers' => $respHeaders,
			);
		}

		return $this->parseErrorResponse($status, $respBody, $respHeaders);
	}

	private function parseErrorResponse($status, $body, array $headers)
	{
		$decoded = json_decode($body, true);
		$msg = '';
		$refillUrl = '';

		if (is_array($decoded)) {
			if (isset($decoded['error']['message']) && is_string($decoded['error']['message'])) {
				$msg = $decoded['error']['message'];
			} elseif (isset($decoded['message']) && is_string($decoded['message'])) {
				$msg = $decoded['message'];
			} elseif (isset($decoded['error']) && is_string($decoded['error'])) {
				$msg = $decoded['error'];
			}

			if (isset($decoded['refill_url']) && is_string($decoded['refill_url'])) {
				$refillUrl = $decoded['refill_url'];
			} elseif (isset($decoded['error']['refill_url']) && is_string($decoded['error']['refill_url'])) {
				$refillUrl = $decoded['error']['refill_url'];
			}
		}

		if ($msg === '') {
			if ($status === 401) {
				$msg = 'Invalid or revoked Nodecode API key (HTTP 401).';
			} elseif ($status === 402) {
				$msg = 'Insufficient Nodecode balance (HTTP 402).';
			} elseif ($status === 429) {
				$msg = 'Nodecode rate limit reached (HTTP 429). Please retry shortly.';
			} else {
				$msg = 'Nodecode API returned HTTP ' . $status . '.';
			}
		}

		$out = array(
			'ok' => false,
			'status' => $status > 0 ? $status : 502,
			'error' => self::redactSecrets($msg),
		);

		if ($refillUrl !== '' && preg_match('#^https://[A-Za-z0-9.\-]+(/.*)?$#', $refillUrl)) {
			$out['refill_url'] = $refillUrl;
		}

		foreach ($headers as $hk => $hv) {
			if (strtolower((string) $hk) === 'retry-after' && is_numeric(trim((string) $hv))) {
				$out['retry_after'] = (int) trim((string) $hv);
			}
		}

		return $out;
	}

	private function curlRequest($method, $url, array $headers, $body)
	{
		$ch = curl_init($url);
		if ($ch === false) {
			return array('status' => 502, 'headers' => array(), 'body' => '', 'error' => 'Failed to initialize cURL.');
		}

		$respBody = '';
		$respHeaders = array();
		$overflow = false;
		$maxBytes = self::MAX_RESPONSE_BYTES;

		curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
		curl_setopt($ch, CURLOPT_MAXREDIRS, 0);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT);
		curl_setopt($ch, CURLOPT_TIMEOUT, self::REQUEST_TIMEOUT);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);

		if (defined('CURLPROTO_HTTPS')) {
			$isLoopback = (bool) preg_match('#^http://(127\.0\.0\.1|localhost|\[::1\])(?::\d+)?/#i', $url);
			$protos = $isLoopback ? (CURLPROTO_HTTPS | CURLPROTO_HTTP) : CURLPROTO_HTTPS;
			curl_setopt($ch, CURLOPT_PROTOCOLS, $protos);
			curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, 0);
		}

		if ($body !== null) {
			curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
		}

		curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($curl, $headerLine) use (&$respHeaders) {
			$len = strlen($headerLine);
			$parts = explode(':', $headerLine, 2);
			if (count($parts) === 2) {
				$respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
			}
			return $len;
		});

		curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($curl, $chunk) use (&$respBody, &$overflow, $maxBytes) {
			$len = strlen($chunk);
			if (strlen($respBody) + $len > $maxBytes) {
				$overflow = true;
				return 0;
			}
			$respBody .= $chunk;
			return $len;
		});

		$ok = curl_exec($ch);
		$errno = curl_errno($ch);
		$errstr = curl_error($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($overflow) {
			return array(
				'status' => 502,
				'headers' => $respHeaders,
				'body' => '',
				'error' => 'Nodecode API response exceeded 2 MiB size limit.',
			);
		}

		if ($ok === false || $errno !== 0) {
			return array(
				'status' => 502,
				'headers' => $respHeaders,
				'body' => '',
				'error' => 'Network error contacting Nodecode API: ' . $errstr,
			);
		}

		return array(
			'status' => $status,
			'headers' => $respHeaders,
			'body' => $respBody,
			'error' => '',
		);
	}

	private function streamRequest($method, $url, array $headers, $body)
	{
		$opts = array(
			'http' => array(
				'method' => $method,
				'header' => implode("\r\n", $headers) . "\r\n",
				'ignore_errors' => true,
				'follow_location' => 0,
				'max_redirects' => 0,
				'timeout' => self::REQUEST_TIMEOUT,
			),
			'ssl' => array(
				'verify_peer' => true,
				'verify_peer_name' => true,
			),
		);
		if ($body !== null) {
			$opts['http']['content'] = $body;
		}
		$ctx = stream_context_create($opts);
		$fp = @fopen($url, 'rb', false, $ctx);
		if ($fp === false) {
			return array('status' => 502, 'headers' => array(), 'body' => '', 'error' => 'Failed to connect to Nodecode API.');
		}

		$respBody = stream_get_contents($fp, self::MAX_RESPONSE_BYTES + 1);
		$meta = stream_get_meta_data($fp);
		fclose($fp);

		if ($respBody === false) {
			return array('status' => 502, 'headers' => array(), 'body' => '', 'error' => 'Failed to read Nodecode API response.');
		}
		if (strlen($respBody) > self::MAX_RESPONSE_BYTES) {
			return array('status' => 502, 'headers' => array(), 'body' => '', 'error' => 'Nodecode API response exceeded 2 MiB size limit.');
		}

		$status = 0;
		$respHeaders = array();
		$wrapperData = isset($meta['wrapper_data']) && is_array($meta['wrapper_data']) ? $meta['wrapper_data'] : array();
		foreach ($wrapperData as $line) {
			if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $line, $m)) {
				$status = (int) $m[1];
			} elseif (strpos($line, ':') !== false) {
				$parts = explode(':', $line, 2);
				$respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
			}
		}

		return array(
			'status' => $status,
			'headers' => $respHeaders,
			'body' => $respBody,
			'error' => '',
		);
	}
}

}
