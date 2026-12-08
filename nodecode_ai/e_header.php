<?php
/*
 * Nodecode AI - Admin-only header hook for News & Custom Pages editor integration
 * Copyright (c) 2026 Foresight Labs (MIT License)
 */

if (!defined('e107_INIT')) {
	exit;
}

if (!deftrue('e_ADMIN_AREA') || !getperms('P')) {
	return;
}

$ncPage = defined('e_PAGE') ? strtolower((string) e_PAGE) : '';
if ($ncPage !== 'newspost.php' && $ncPage !== 'cpage.php') {
	return;
}

$ncPref = e107::pref('nodecode_ai');
if (!is_array($ncPref) || empty($ncPref['enable_editor_helper'])) {
	return;
}

require_once(__DIR__ . '/includes/NodecodeClient.php');
$ncSettings = NodecodeClient::normalizeSettings($ncPref);
$ncHasKey = !empty($ncPref['api_key']) && trim((string) $ncPref['api_key']) !== '';

e107::css('nodecode_ai', 'css/nodecode_ai.css');
e107::js('nodecode_ai', 'js/nodecode_ai.js', 'jquery');
e107::js('settings', array(
	'nodecode_ai' => array(
		'endpoint' => e_PLUGIN_ABS . 'nodecode_ai/admin_ajax.php',
		'token' => e107::getSession()->getFormToken(),
		'model' => $ncSettings['model'],
		'configured' => $ncHasKey,
		'screen' => ($ncPage === 'newspost.php') ? 'news' : 'cpage',
	),
));
