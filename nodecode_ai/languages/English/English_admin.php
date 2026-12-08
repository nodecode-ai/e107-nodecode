<?php
/*
 * Nodecode AI - e107 v2.x Plugin (Admin Language Strings)
 * Copyright (c) 2026 Foresight Labs (MIT License)
 */

define('LAN_NODECODE_AI_MENU_TITLE', 'Nodecode AI');
define('LAN_NODECODE_AI_TAB_WORKBENCH', 'AI Workbench');
define('LAN_NODECODE_AI_TAB_SETTINGS', 'Settings');

define('LAN_NODECODE_AI_API_KEY', 'Nodecode API Key');
define('LAN_NODECODE_AI_API_KEY_HELP', 'Stored write-only in e107 plugin preferences and never echoed back into HTML. Leave blank to keep your existing key. Create a key at https://nodecode.ai/account/keys');
define('LAN_NODECODE_AI_API_KEY_SET', 'Configured');
define('LAN_NODECODE_AI_API_KEY_UNSET', 'Not configured');
define('LAN_NODECODE_AI_API_KEY_CLEAR', 'Clear saved API key');
define('LAN_NODECODE_AI_MODEL', 'Model');
define('LAN_NODECODE_AI_MODEL_HELP', 'Default is nodecode-cyber-v1 (1M context, OpenAI-compatible API at api.nodecode.ai/v1).');
define('LAN_NODECODE_AI_TEMPERATURE', 'Temperature');
define('LAN_NODECODE_AI_TEMPERATURE_HELP', 'Sampling temperature between 0.0 and 1.5 (default 0.3).');
define('LAN_NODECODE_AI_MAX_TOKENS', 'Max Output Tokens');
define('LAN_NODECODE_AI_MAX_TOKENS_HELP', 'Maximum completion tokens between 64 and 8192 (default 1200).');
define('LAN_NODECODE_AI_SYSTEM_PROMPT', 'Custom System Prompt (Optional)');
define('LAN_NODECODE_AI_SYSTEM_PROMPT_HELP', 'Optional editorial voice or formatting rules prepended to every request.');
define('LAN_NODECODE_AI_ENABLE_EDITOR', 'Enable News & Custom Pages Editor Assistant');
define('LAN_NODECODE_AI_ENABLE_EDITOR_HELP', 'Adds an admin-only Nodecode AI button on e107 News and Custom Pages edit screens.');

define('LAN_NODECODE_AI_SAVE', 'Save Settings');
define('LAN_NODECODE_AI_SAVED', 'Nodecode AI settings saved.');
define('LAN_NODECODE_AI_TEST_BTN', 'Test Connection');
define('LAN_NODECODE_AI_TESTING', 'Testing connection to api.nodecode.ai...');

define('LAN_NODECODE_AI_ACTION_LABEL', 'Action');
define('LAN_NODECODE_AI_ACTION_DRAFT', 'Draft article');
define('LAN_NODECODE_AI_ACTION_IMPROVE', 'Proofread & tighten');
define('LAN_NODECODE_AI_ACTION_EXPAND', 'Expand draft');
define('LAN_NODECODE_AI_ACTION_SUMMARIZE', 'Summarize');
define('LAN_NODECODE_AI_ACTION_SEO', 'Generate SEO meta description & keywords');
define('LAN_NODECODE_AI_ACTION_CUSTOM', 'Custom prompt');

define('LAN_NODECODE_AI_TITLE_LABEL', 'Article / Page Title (Optional)');
define('LAN_NODECODE_AI_INPUT_LABEL', 'Source Text or Outline');
define('LAN_NODECODE_AI_PROMPT_LABEL', 'Custom Instruction');
define('LAN_NODECODE_AI_RUN_BTN', 'Generate with Nodecode AI');
define('LAN_NODECODE_AI_OUTPUT_LABEL', 'Generated Output');
define('LAN_NODECODE_AI_COPY_BTN', 'Copy Output');
define('LAN_NODECODE_AI_INSERT_BTN', 'Insert into Editor');
define('LAN_NODECODE_AI_REPLACE_BTN', 'Replace Editor Content');
define('LAN_NODECODE_AI_APPLY_SEO_BTN', 'Apply SEO Fields');
define('LAN_NODECODE_AI_NO_KEY_WARN', 'No API key is configured yet. Open the Settings tab to add your Nodecode API key.');
