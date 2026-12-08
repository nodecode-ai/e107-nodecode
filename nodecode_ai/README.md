# Nodecode AI for e107 CMS v2.x

Admin-only AI writing workbench and News/Custom Pages editor assistant for [e107 Bootstrap CMS v2.x](https://e107.org/), powered by [Nodecode Cyber v1](https://nodecode.ai/cyber) (`https://api.nodecode.ai/v1`).

## Features

- **In-editor assistant (News & Custom Pages):** Adds an admin-only **Nodecode AI Assistant** button above the content editor on `newspost.php` and `cpage.php` (works with TinyMCE and plain textareas).
- **Standalone AI Workbench:** Draft articles, proofread and tighten copy, expand outlines, summarize long posts, run custom prompts, or generate SEO meta descriptions and keywords inside `Admin -> Nodecode AI`.
- **One-click SEO metadata:** Generates structured SEO meta descriptions (capped at 160 chars) and deduplicated keywords, and applies them directly to e107 News (`news_meta_description`, `news_meta_keywords`) and Custom Pages (`page_metadscr`, `page_metakeys`).
- **Live connection check:** Verifies API connectivity against `GET https://api.nodecode.ai/v1/models` from the Settings screen.
- **Zero external PHP dependencies:** Pure PHP 7.4 - 8.4 using cURL with a stream fallback.

## Security & Privacy

- **Admin-only access:** `admin_config.php`, `admin_ajax.php`, and `e_header.php` require `getperms('P')` and `e_ADMIN_AREA`. Non-admin and unauthenticated calls receive `HTTP 403`.
- **Native CSRF protection:** Settings saves and AJAX requests validate e107's `e-token` via `e107::getSession()->checkFormToken()`.
- **Write-only API key UX:** Your saved API key is never echoed back into HTML inputs or exposed to browser JavaScript.
- **Pinned outbound transport:** Outbound HTTP calls are strictly pinned to `https://api.nodecode.ai/v1` with TLS peer/host verification, HTTP redirect refusal (`CURLOPT_FOLLOWLOCATION => false`), a 2 MiB response cap, automatic `sk-nc-...` secret redaction, and zero prompt logging.
- **Zero Data Retention API:** Operated by Foresight Labs (based in the EU) with architectural zero data retention. See [nodecode.ai/zero-data-retention](https://nodecode.ai/zero-data-retention) and [nodecode.ai/docs/cyber](https://nodecode.ai/docs/cyber).

## Installation

1. Download `nodecode_ai.zip` from the latest [GitHub Release](https://github.com/nodecode-ai/e107-nodecode/releases) or install via the e107 Plugin Manager.
2. Extract so the folder lives at `e107_plugins/nodecode_ai/` (containing `plugin.xml`), or upload `nodecode_ai.zip` under **Admin -> Manage -> Plugin Manager -> Upload**.
3. Click **Install** next to **Nodecode AI** in the Plugin Manager.
4. Open **Nodecode AI -> Settings**, paste an API key from [nodecode.ai/account/keys](https://nodecode.ai/account/keys), click **Save Settings**, and click **Test Connection**.

## Requirements

- e107 CMS v2.0+ (tested on e107 v2.3.13)
- PHP 7.4 - 8.4 with `curl` (or HTTPS stream wrappers), `json`, and `simplexml`
- A [Nodecode](https://nodecode.ai/) API key

## Development & Testing

```bash
find nodecode_ai tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/run_tests.php
./scripts/build.sh
```

## License

MIT - Copyright (c) 2026 [Foresight Labs](https://nodecode.ai/).
