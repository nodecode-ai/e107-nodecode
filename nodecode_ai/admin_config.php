<?php
/*
 * Nodecode AI - e107 v2.x Admin Configuration & Workbench
 * Copyright (c) 2026 Foresight Labs (MIT License)
 */

require_once(__DIR__ . '/../../class2.php');

if (!getperms('P')) {
	e107::redirect('admin');
	exit;
}

require_once(__DIR__ . '/includes/NodecodeClient.php');

e107::lan('nodecode_ai', true, true);
e107::lan('nodecode_ai', 'global', true);
if (!defined('LAN_PLUGIN_NODECODE_AI_NAME')) {
	require_once(__DIR__ . '/languages/English/English_global.php');
}
if (!defined('LAN_NODECODE_AI_MENU_TITLE')) {
	require_once(__DIR__ . '/languages/English/English_admin.php');
}

class nodecode_ai_adminArea extends e_admin_dispatcher
{
	protected $modes = array(
		'main' => array(
			'controller' => 'nodecode_ai_ui',
			'path' => null,
			'ui' => 'nodecode_ai_form_ui',
			'uipath' => null,
		),
	);

	protected $adminMenu = array(
		'main/workbench' => array('caption' => LAN_NODECODE_AI_TAB_WORKBENCH, 'perm' => 'P'),
		'main/settings' => array('caption' => LAN_NODECODE_AI_TAB_SETTINGS, 'perm' => 'P'),
	);

	protected $menuTitle = LAN_NODECODE_AI_MENU_TITLE;
}

class nodecode_ai_ui extends e_admin_ui
{
	protected $pluginTitle = LAN_PLUGIN_NODECODE_AI_NAME;
	protected $pluginName = 'nodecode_ai';

	public function init()
	{
		$pref = e107::pref('nodecode_ai');
		if (!is_array($pref)) {
			$pref = array();
		}
		$settings = NodecodeClient::normalizeSettings($pref);
		$hasKey = !empty($pref['api_key']) && trim((string) $pref['api_key']) !== '';

		e107::css('nodecode_ai', 'css/nodecode_ai.css');
		e107::js('nodecode_ai', 'js/nodecode_ai.js', 'jquery');
		e107::js('settings', array(
			'nodecode_ai' => array(
				'endpoint' => e_PLUGIN_ABS . 'nodecode_ai/admin_ajax.php',
				'token' => e107::getSession()->getFormToken(),
				'model' => $settings['model'],
				'configured' => $hasKey,
				'screen' => 'admin_config',
			),
		));
	}

	public function workbenchPage()
	{
		$pref = e107::pref('nodecode_ai');
		if (!is_array($pref)) {
			$pref = array();
		}
		$settings = NodecodeClient::normalizeSettings($pref);
		$hasKey = !empty($pref['api_key']) && trim((string) $pref['api_key']) !== '';

		$esc = function ($v) {
			return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
		};

		$warnHtml = '';
		if (!$hasKey) {
			$settingsUrl = e_SELF . '?mode=main&action=settings';
			$warnHtml = '<div class="alert alert-warning nc-ai-alert">'
				. $esc(LAN_NODECODE_AI_NO_KEY_WARN)
				. ' <a href="' . $esc($settingsUrl) . '"><strong>' . $esc(LAN_NODECODE_AI_TAB_SETTINGS) . '</strong></a>'
				. '</div>';
		}

		$html = '<div class="nc-ai-workbench" id="nc-ai-workbench">'
			. $warnHtml
			. '<div class="nc-ai-header">'
			. '  <span class="nc-ai-badge">Model: <strong>' . $esc($settings['model']) . '</strong></span>'
			. '  <span class="nc-ai-badge">API: <code>https://api.nodecode.ai/v1</code></span>'
			. '</div>'
			. '<div class="form-group">'
			. '  <label for="nc-wb-action">' . $esc(LAN_NODECODE_AI_ACTION_LABEL) . '</label>'
			. '  <select id="nc-wb-action" class="form-control">'
			. '    <option value="draft">' . $esc(LAN_NODECODE_AI_ACTION_DRAFT) . '</option>'
			. '    <option value="improve">' . $esc(LAN_NODECODE_AI_ACTION_IMPROVE) . '</option>'
			. '    <option value="expand">' . $esc(LAN_NODECODE_AI_ACTION_EXPAND) . '</option>'
			. '    <option value="summarize">' . $esc(LAN_NODECODE_AI_ACTION_SUMMARIZE) . '</option>'
			. '    <option value="seo">' . $esc(LAN_NODECODE_AI_ACTION_SEO) . '</option>'
			. '    <option value="custom">' . $esc(LAN_NODECODE_AI_ACTION_CUSTOM) . '</option>'
			. '  </select>'
			. '</div>'
			. '<div class="form-group">'
			. '  <label for="nc-wb-title">' . $esc(LAN_NODECODE_AI_TITLE_LABEL) . '</label>'
			. '  <input type="text" id="nc-wb-title" class="form-control" placeholder="e.g. Zero Data Retention in Self-Hosted CMS Workflows" />'
			. '</div>'
			. '<div class="form-group nc-ai-hidden" id="nc-wb-prompt-wrap">'
			. '  <label for="nc-wb-prompt">' . $esc(LAN_NODECODE_AI_PROMPT_LABEL) . '</label>'
			. '  <input type="text" id="nc-wb-prompt" class="form-control" placeholder="Describe what you want Nodecode AI to write or edit" />'
			. '</div>'
			. '<div class="form-group">'
			. '  <label for="nc-wb-input">' . $esc(LAN_NODECODE_AI_INPUT_LABEL) . '</label>'
			. '  <textarea id="nc-wb-input" class="form-control" rows="7" placeholder="Paste article notes, an outline, or existing draft text..."></textarea>'
			. '</div>'
			. '<div class="nc-ai-actions">'
			. '  <button type="button" id="nc-wb-run" class="btn btn-primary">' . $esc(LAN_NODECODE_AI_RUN_BTN) . '</button>'
			. '  <button type="button" id="nc-wb-copy" class="btn btn-default nc-ai-hidden">' . $esc(LAN_NODECODE_AI_COPY_BTN) . '</button>'
			. '  <span id="nc-wb-status" class="nc-ai-status" aria-live="polite"></span>'
			. '</div>'
			. '<div id="nc-wb-error" class="alert alert-danger nc-ai-hidden" role="alert"></div>'
			. '<div class="form-group nc-ai-output-wrap nc-ai-hidden" id="nc-wb-output-wrap">'
			. '  <label for="nc-wb-output">' . $esc(LAN_NODECODE_AI_OUTPUT_LABEL) . '</label>'
			. '  <textarea id="nc-wb-output" class="form-control" rows="10" readonly></textarea>'
			. '  <div id="nc-wb-seo-preview" class="nc-ai-seo-box nc-ai-hidden"></div>'
			. '</div>'
			. '</div>';

		return $html;
	}

	public function settingsPage()
	{
		$cfg = e107::getPlugConfig('nodecode_ai');
		$mes = e107::getMessage();

		if (isset($_POST['nc_save_settings'])) {
			$submittedToken = isset($_POST['e-token']) ? (string) $_POST['e-token'] : '';
			if (!e107::getSession()->checkFormToken($submittedToken)) {
				$mes->addError('Invalid or expired form token. Settings were not saved.');
			} else {
				$norm = NodecodeClient::normalizeSettings(array(
					'model' => isset($_POST['nc_model']) ? $_POST['nc_model'] : NodecodeClient::DEFAULT_MODEL,
					'temperature' => isset($_POST['nc_temperature']) ? $_POST['nc_temperature'] : 0.3,
					'max_tokens' => isset($_POST['nc_max_tokens']) ? $_POST['nc_max_tokens'] : 1200,
					'system_prompt' => isset($_POST['nc_system_prompt']) ? $_POST['nc_system_prompt'] : '',
					'enable_editor_helper' => !empty($_POST['nc_enable_editor_helper']) ? 1 : 0,
				));

				$cfg->set('model', $norm['model']);
				$cfg->set('temperature', (string) $norm['temperature']);
				$cfg->set('max_tokens', (int) $norm['max_tokens']);
				$cfg->set('system_prompt', $norm['system_prompt']);
				$cfg->set('enable_editor_helper', (int) $norm['enable_editor_helper']);

				$newKey = isset($_POST['nc_api_key']) ? trim((string) $_POST['nc_api_key']) : '';
				if (!empty($_POST['nc_clear_api_key'])) {
					$cfg->set('api_key', '');
				} elseif ($newKey !== '') {
					$cfg->set('api_key', $newKey);
				}

				$cfg->save(false, true, false);
				$mes->addSuccess(LAN_NODECODE_AI_SAVED);
			}
		}

		$pref = $cfg->getPref();
		if (!is_array($pref)) {
			$pref = array();
		}
		$settings = NodecodeClient::normalizeSettings($pref);
		$savedKey = isset($pref['api_key']) ? trim((string) $pref['api_key']) : '';
		$maskedKey = NodecodeClient::maskApiKey($savedKey);
		$token = e107::getSession()->getFormToken();

		$esc = function ($v) {
			return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
		};

		$statusBadge = $savedKey !== ''
			? '<span class="label label-success">' . $esc(LAN_NODECODE_AI_API_KEY_SET) . ' (' . $esc($maskedKey) . ')</span>'
			: '<span class="label label-default">' . $esc(LAN_NODECODE_AI_API_KEY_UNSET) . '</span>';

		$checkedEditor = $settings['enable_editor_helper'] ? ' checked="checked"' : '';

		$html = '<form method="post" action="' . $esc(e_SELF . '?mode=main&action=settings') . '" class="nc-ai-settings-form" autocomplete="off">'
			. '<input type="hidden" name="e-token" value="' . $esc($token) . '" />'
			. '<table class="table adminform">'
			. '<colgroup><col class="col-label" /><col class="col-control" /></colgroup>'
			. '<tbody>'
			. '<tr>'
			. '  <td><label for="nc-api-key">' . $esc(LAN_NODECODE_AI_API_KEY) . '</label><br />' . $statusBadge . '</td>'
			. '  <td>'
			. '    <input type="password" id="nc-api-key" name="nc_api_key" class="form-control" value="" autocomplete="new-password" placeholder="sk-nc-..." />'
			. '    <p class="help-block">' . $esc(LAN_NODECODE_AI_API_KEY_HELP) . '</p>'
			. ($savedKey !== '' ? '    <label class="checkbox-inline"><input type="checkbox" name="nc_clear_api_key" value="1" /> ' . $esc(LAN_NODECODE_AI_API_KEY_CLEAR) . '</label>' : '')
			. '  </td>'
			. '</tr>'
			. '<tr>'
			. '  <td><label for="nc-model">' . $esc(LAN_NODECODE_AI_MODEL) . '</label></td>'
			. '  <td>'
			. '    <input type="text" id="nc-model" name="nc_model" class="form-control" value="' . $esc($settings['model']) . '" list="nc-model-presets" />'
			. '    <datalist id="nc-model-presets">'
			. '      <option value="nodecode-cyber-v1"></option>'
			. '      <option value="nodecode-decide-v1"></option>'
			. '    </datalist>'
			. '    <p class="help-block">' . $esc(LAN_NODECODE_AI_MODEL_HELP) . '</p>'
			. '  </td>'
			. '</tr>'
			. '<tr>'
			. '  <td><label for="nc-temperature">' . $esc(LAN_NODECODE_AI_TEMPERATURE) . '</label></td>'
			. '  <td>'
			. '    <input type="number" id="nc-temperature" name="nc_temperature" class="form-control" step="0.05" min="0" max="1.5" value="' . $esc($settings['temperature']) . '" />'
			. '    <p class="help-block">' . $esc(LAN_NODECODE_AI_TEMPERATURE_HELP) . '</p>'
			. '  </td>'
			. '</tr>'
			. '<tr>'
			. '  <td><label for="nc-max-tokens">' . $esc(LAN_NODECODE_AI_MAX_TOKENS) . '</label></td>'
			. '  <td>'
			. '    <input type="number" id="nc-max-tokens" name="nc_max_tokens" class="form-control" min="64" max="8192" value="' . $esc($settings['max_tokens']) . '" />'
			. '    <p class="help-block">' . $esc(LAN_NODECODE_AI_MAX_TOKENS_HELP) . '</p>'
			. '  </td>'
			. '</tr>'
			. '<tr>'
			. '  <td><label for="nc-system-prompt">' . $esc(LAN_NODECODE_AI_SYSTEM_PROMPT) . '</label></td>'
			. '  <td>'
			. '    <textarea id="nc-system-prompt" name="nc_system_prompt" class="form-control" rows="4">' . $esc($settings['system_prompt']) . '</textarea>'
			. '    <p class="help-block">' . $esc(LAN_NODECODE_AI_SYSTEM_PROMPT_HELP) . '</p>'
			. '  </td>'
			. '</tr>'
			. '<tr>'
			. '  <td><label for="nc-enable-editor">' . $esc(LAN_NODECODE_AI_ENABLE_EDITOR) . '</label></td>'
			. '  <td>'
			. '    <label class="checkbox-inline"><input type="checkbox" id="nc-enable-editor" name="nc_enable_editor_helper" value="1"' . $checkedEditor . ' /> ' . $esc(LAN_NODECODE_AI_ENABLE_EDITOR_HELP) . '</label>'
			. '  </td>'
			. '</tr>'
			. '</tbody>'
			. '</table>'
			. '<div class="buttons-bar center nc-ai-actions">'
			. '  <button type="submit" name="nc_save_settings" value="1" class="btn btn-primary">' . $esc(LAN_NODECODE_AI_SAVE) . '</button>'
			. '  <button type="button" id="nc-test-conn" class="btn btn-default">' . $esc(LAN_NODECODE_AI_TEST_BTN) . '</button>'
			. '  <span id="nc-test-result" class="nc-ai-status" aria-live="polite"></span>'
			. '</div>'
			. '</form>';

		return $html;
	}
}

class nodecode_ai_form_ui extends e_admin_form_ui
{
}

new nodecode_ai_adminArea();

require_once(e_ADMIN . 'auth.php');
e107::getAdminUI()->runPage();
require_once(e_ADMIN . 'footer.php');
exit;
