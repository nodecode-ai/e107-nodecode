(function () {
	'use strict';

	function getConfig() {
		if (window.e107 && window.e107.settings && window.e107.settings.nodecode_ai) {
			return window.e107.settings.nodecode_ai;
		}
		return null;
	}

	function apiCall(cfg, payload) {
		var params = new URLSearchParams();
		params.set('e-token', cfg.token);
		Object.keys(payload || {}).forEach(function (k) {
			if (payload[k] !== undefined && payload[k] !== null) {
				params.set(k, String(payload[k]));
			}
		});
		return fetch(cfg.endpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-Requested-With': 'XMLHttpRequest'
			},
			body: params.toString()
		}).then(function (resp) {
			return resp.json().catch(function () {
				return { ok: false, error: 'Invalid JSON response (HTTP ' + resp.status + ').' };
			}).then(function (data) {
				if (!resp.ok && data.ok !== false) {
					data.ok = false;
					data.error = data.error || ('HTTP ' + resp.status);
				}
				return data;
			});
		});
	}

	function renderErrorBox(box, errText, refillUrl) {
		box.textContent = '';
		var span = document.createElement('span');
		span.textContent = errText || 'Request failed.';
		box.appendChild(span);
		if (refillUrl && /^https:\/\//.test(refillUrl)) {
			box.appendChild(document.createTextNode(' '));
			var link = document.createElement('a');
			link.href = refillUrl;
			link.target = '_blank';
			link.rel = 'noopener noreferrer';
			link.textContent = 'Top up credits';
			box.appendChild(link);
		}
		box.classList.remove('nc-ai-hidden');
	}

	function initTestConnection(cfg) {
		var btn = document.getElementById('nc-test-conn');
		var out = document.getElementById('nc-test-result');
		if (!btn || !out) {
			return;
		}
		btn.addEventListener('click', function () {
			btn.disabled = true;
			out.className = 'nc-ai-status';
			out.textContent = 'Testing connection to api.nodecode.ai...';
			apiCall(cfg, { action: 'test_connection' }).then(function (res) {
				btn.disabled = false;
				if (res.ok) {
					var models = Array.isArray(res.models) ? res.models.join(', ') : '';
					out.className = 'nc-ai-status nc-ai-status-ok';
					out.textContent = 'Connected (' + (res.models ? res.models.length : 0) + ' models: ' + models + ')';
				} else {
					out.className = 'nc-ai-status nc-ai-status-err';
					out.textContent = res.error || 'Connection failed.';
				}
			}).catch(function () {
				btn.disabled = false;
				out.className = 'nc-ai-status nc-ai-status-err';
				out.textContent = 'Network error while testing connection.';
			});
		});
	}

	function initWorkbench(cfg) {
		var root = document.getElementById('nc-ai-workbench');
		if (!root) {
			return;
		}
		var actionEl = document.getElementById('nc-wb-action');
		var titleEl = document.getElementById('nc-wb-title');
		var promptWrap = document.getElementById('nc-wb-prompt-wrap');
		var promptEl = document.getElementById('nc-wb-prompt');
		var inputEl = document.getElementById('nc-wb-input');
		var runBtn = document.getElementById('nc-wb-run');
		var copyBtn = document.getElementById('nc-wb-copy');
		var statusEl = document.getElementById('nc-wb-status');
		var errBox = document.getElementById('nc-wb-error');
		var outWrap = document.getElementById('nc-wb-output-wrap');
		var outEl = document.getElementById('nc-wb-output');
		var seoBox = document.getElementById('nc-wb-seo-preview');

		actionEl.addEventListener('change', function () {
			if (actionEl.value === 'custom') {
				promptWrap.classList.remove('nc-ai-hidden');
			} else {
				promptWrap.classList.add('nc-ai-hidden');
			}
		});

		runBtn.addEventListener('click', function () {
			errBox.classList.add('nc-ai-hidden');
			seoBox.classList.add('nc-ai-hidden');
			runBtn.disabled = true;
			statusEl.className = 'nc-ai-status';
			statusEl.textContent = 'Generating...';

			apiCall(cfg, {
				action: actionEl.value,
				title: titleEl.value,
				input: inputEl.value,
				custom_prompt: promptEl.value
			}).then(function (res) {
				runBtn.disabled = false;
				if (!res.ok) {
					statusEl.textContent = '';
					renderErrorBox(errBox, res.error, res.refill_url);
					return;
				}
				statusEl.className = 'nc-ai-status nc-ai-status-ok';
				statusEl.textContent = 'Done (' + (res.model || cfg.model) + ')';
				outEl.value = res.content || '';
				outWrap.classList.remove('nc-ai-hidden');
				copyBtn.classList.remove('nc-ai-hidden');

				if (res.seo && (res.seo.description || res.seo.keywords)) {
					seoBox.textContent = '';
					var p1 = document.createElement('div');
					var b1 = document.createElement('strong');
					b1.textContent = 'Meta Description: ';
					p1.appendChild(b1);
					p1.appendChild(document.createTextNode(res.seo.description || ''));
					var p2 = document.createElement('div');
					var b2 = document.createElement('strong');
					b2.textContent = 'Meta Keywords: ';
					p2.appendChild(b2);
					p2.appendChild(document.createTextNode(res.seo.keywords || ''));
					seoBox.appendChild(p1);
					seoBox.appendChild(p2);
					seoBox.classList.remove('nc-ai-hidden');
				}
			}).catch(function () {
				runBtn.disabled = false;
				statusEl.textContent = '';
				renderErrorBox(errBox, 'Network error while calling Nodecode AI.', '');
			});
		});

		copyBtn.addEventListener('click', function () {
			if (!outEl.value) {
				return;
			}
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(outEl.value).then(function () {
					statusEl.textContent = 'Copied to clipboard.';
				});
			} else {
				outEl.select();
				document.execCommand('copy');
				statusEl.textContent = 'Copied to clipboard.';
			}
		});
	}

	function findField(selectors) {
		for (var i = 0; i < selectors.length; i++) {
			var el = document.querySelector(selectors[i]);
			if (el) {
				return el;
			}
		}
		return null;
	}

	function getEditorContext(screen) {
		if (screen === 'news') {
			return {
				title: findField(['[name="news_title"]', '#news-title']),
				body: findField(['textarea[name="news_body"]', '#news-body']),
				metaDesc: findField(['[name="news_meta_description"]', '#news-meta-description']),
				metaKeys: findField(['[name="news_meta_keywords"]', '#news-meta-keywords'])
			};
		}
		return {
			title: findField(['[name="page_title"]', '#page-title']),
			body: findField(['textarea[name="page_text"]', '#page-text']),
			metaDesc: findField(['[name="page_metadscr"]', '#page-metadscr']),
			metaKeys: findField(['[name="page_metakeys"]', '#page-metakeys'])
		};
	}

	function readEditorBody(textarea) {
		if (!textarea) {
			return '';
		}
		if (window.tinymce && textarea.id && window.tinymce.get(textarea.id)) {
			return window.tinymce.get(textarea.id).getContent({ format: 'text' }) || '';
		}
		return textarea.value || '';
	}

	function writeEditorBody(textarea, text, replace) {
		if (!textarea) {
			return;
		}
		if (window.tinymce && textarea.id && window.tinymce.get(textarea.id)) {
			var ed = window.tinymce.get(textarea.id);
			if (replace) {
				ed.setContent(text);
			} else {
				ed.insertContent(text);
			}
			ed.save();
			return;
		}
		if (replace) {
			textarea.value = text;
		} else {
			textarea.value = (textarea.value ? textarea.value + '\n\n' : '') + text;
		}
		textarea.dispatchEvent(new Event('input', { bubbles: true }));
		textarea.dispatchEvent(new Event('change', { bubbles: true }));
	}

	function initEditorHelper(cfg) {
		if (cfg.screen !== 'news' && cfg.screen !== 'cpage') {
			return;
		}
		var ctx = getEditorContext(cfg.screen);
		if (!ctx.body) {
			return;
		}

		var bar = document.createElement('div');
		bar.className = 'nc-ai-editor-bar';
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'nc-ai-trigger-btn';
		btn.textContent = 'Nodecode AI Assistant';
		bar.appendChild(btn);

		ctx.body.parentNode.insertBefore(bar, ctx.body);

		btn.addEventListener('click', function () {
			openEditorModal(cfg, ctx);
		});
	}

	function openEditorModal(cfg, ctx) {
		var existing = document.getElementById('nc-ai-modal-backdrop');
		if (existing) {
			existing.remove();
		}

		var backdrop = document.createElement('div');
		backdrop.id = 'nc-ai-modal-backdrop';
		backdrop.className = 'nc-ai-modal-backdrop';

		var modal = document.createElement('div');
		modal.className = 'nc-ai-modal';

		var head = document.createElement('div');
		head.className = 'nc-ai-modal-head';
		var h4 = document.createElement('h4');
		h4.textContent = 'Nodecode AI (' + cfg.model + ')';
		var closeBtn = document.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'nc-ai-modal-close';
		closeBtn.textContent = '×';
		closeBtn.setAttribute('aria-label', 'Close');
		head.appendChild(h4);
		head.appendChild(closeBtn);
		modal.appendChild(head);

		var actionSel = document.createElement('select');
		actionSel.className = 'form-control';
		var actions = [
			['draft', 'Draft article'],
			['improve', 'Proofread & tighten'],
			['expand', 'Expand draft'],
			['summarize', 'Summarize'],
			['seo', 'Generate SEO meta description & keywords'],
			['custom', 'Custom prompt']
		];
		actions.forEach(function (pair) {
			var opt = document.createElement('option');
			opt.value = pair[0];
			opt.textContent = pair[1];
			actionSel.appendChild(opt);
		});

		var promptInput = document.createElement('input');
		promptInput.type = 'text';
		promptInput.className = 'form-control nc-ai-hidden';
		promptInput.placeholder = 'Enter custom instruction...';
		promptInput.style.marginTop = '10px';

		actionSel.addEventListener('change', function () {
			if (actionSel.value === 'custom') {
				promptInput.classList.remove('nc-ai-hidden');
			} else {
				promptInput.classList.add('nc-ai-hidden');
			}
		});

		var sourceArea = document.createElement('textarea');
		sourceArea.className = 'form-control';
		sourceArea.rows = 5;
		sourceArea.style.marginTop = '10px';
		sourceArea.placeholder = 'Source text or outline (pre-filled from editor)...';
		sourceArea.value = readEditorBody(ctx.body);

		var actionsBar = document.createElement('div');
		actionsBar.className = 'nc-ai-actions';
		var runBtn = document.createElement('button');
		runBtn.type = 'button';
		runBtn.className = 'btn btn-primary';
		runBtn.textContent = 'Generate';
		var statusSpan = document.createElement('span');
		statusSpan.className = 'nc-ai-status';
		actionsBar.appendChild(runBtn);
		actionsBar.appendChild(statusSpan);

		var errBox = document.createElement('div');
		errBox.className = 'alert alert-danger nc-ai-hidden';

		var outArea = document.createElement('textarea');
		outArea.className = 'form-control nc-ai-hidden';
		outArea.rows = 7;
		outArea.readOnly = true;

		var applyBar = document.createElement('div');
		applyBar.className = 'nc-ai-actions nc-ai-hidden';
		var insertBtn = document.createElement('button');
		insertBtn.type = 'button';
		insertBtn.className = 'btn btn-success';
		insertBtn.textContent = 'Insert into Editor';
		var replaceBtn = document.createElement('button');
		replaceBtn.type = 'button';
		replaceBtn.className = 'btn btn-default';
		replaceBtn.textContent = 'Replace Editor Content';
		var seoBtn = document.createElement('button');
		seoBtn.type = 'button';
		seoBtn.className = 'btn btn-info nc-ai-hidden';
		seoBtn.textContent = 'Apply SEO Fields';
		applyBar.appendChild(insertBtn);
		applyBar.appendChild(replaceBtn);
		applyBar.appendChild(seoBtn);

		modal.appendChild(actionSel);
		modal.appendChild(promptInput);
		modal.appendChild(sourceArea);
		modal.appendChild(actionsBar);
		modal.appendChild(errBox);
		modal.appendChild(outArea);
		modal.appendChild(applyBar);
		backdrop.appendChild(modal);
		document.body.appendChild(backdrop);

		var lastSeo = null;

		function closeModal() {
			backdrop.remove();
		}
		closeBtn.addEventListener('click', closeModal);
		backdrop.addEventListener('click', function (ev) {
			if (ev.target === backdrop) {
				closeModal();
			}
		});

		runBtn.addEventListener('click', function () {
			errBox.classList.add('nc-ai-hidden');
			runBtn.disabled = true;
			statusSpan.className = 'nc-ai-status';
			statusSpan.textContent = 'Generating...';
			apiCall(cfg, {
				action: actionSel.value,
				title: ctx.title ? ctx.title.value : '',
				input: sourceArea.value,
				custom_prompt: promptInput.value
			}).then(function (res) {
				runBtn.disabled = false;
				if (!res.ok) {
					statusSpan.textContent = '';
					renderErrorBox(errBox, res.error, res.refill_url);
					return;
				}
				statusSpan.className = 'nc-ai-status nc-ai-status-ok';
				statusSpan.textContent = 'Done';
				outArea.value = res.content || '';
				outArea.classList.remove('nc-ai-hidden');
				applyBar.classList.remove('nc-ai-hidden');
				lastSeo = res.seo || null;
				if (lastSeo && (ctx.metaDesc || ctx.metaKeys)) {
					seoBtn.classList.remove('nc-ai-hidden');
				} else {
					seoBtn.classList.add('nc-ai-hidden');
				}
			}).catch(function () {
				runBtn.disabled = false;
				statusSpan.textContent = '';
				renderErrorBox(errBox, 'Network error while calling Nodecode AI.', '');
			});
		});

		insertBtn.addEventListener('click', function () {
			writeEditorBody(ctx.body, outArea.value, false);
			closeModal();
		});

		replaceBtn.addEventListener('click', function () {
			writeEditorBody(ctx.body, outArea.value, true);
			closeModal();
		});

		seoBtn.addEventListener('click', function () {
			if (lastSeo) {
				if (ctx.metaDesc && lastSeo.description) {
					ctx.metaDesc.value = lastSeo.description;
					ctx.metaDesc.dispatchEvent(new Event('change', { bubbles: true }));
				}
				if (ctx.metaKeys && lastSeo.keywords) {
					ctx.metaKeys.value = lastSeo.keywords;
					ctx.metaKeys.dispatchEvent(new Event('change', { bubbles: true }));
				}
			}
			closeModal();
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		var cfg = getConfig();
		if (!cfg) {
			return;
		}
		initTestConnection(cfg);
		initWorkbench(cfg);
		initEditorHelper(cfg);
	});
})();
