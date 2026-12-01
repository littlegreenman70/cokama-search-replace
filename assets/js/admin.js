/**
 * Cokama Search & Replace admin screen.
 *
 * Plain ES5 so it runs in every browser WordPress supports. The page is rendered
 * by PHP; this file only validates via AJAX, drives the chunked job and reloads.
 */
(function () {
	'use strict';

	var cfg = window.cokama_srAdmin;
	if (!cfg) {
		return;
	}
	var strings = cfg.strings || {};
	var running = false;
	var cancelRequested = false;

	function $(sel, root) {
		return (root || document).querySelector(sel);
	}
	function $all(sel, root) {
		return Array.prototype.slice.call((root || document).querySelectorAll(sel));
	}

	function post(action, data) {
		var body = data instanceof FormData ? data : new FormData();
		if (!(data instanceof FormData) && data) {
			Object.keys(data).forEach(function (k) {
				body.append(k, data[k]);
			});
		}
		body.append('action', action);
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body }).then(function (res) {
			return res.json().catch(function () {
				return { success: false, data: { messages: [strings.failed] } };
			});
		});
	}

	function showErrors(list) {
		var box = $('[data-cokama-sr-errors]');
		if (!box) {
			return;
		}
		box.innerHTML = '';
		if (!list || !list.length) {
			box.hidden = true;
			return;
		}
		var notice = document.createElement('div');
		notice.className = 'notice notice-error inline';
		list.forEach(function (msg) {
			var p = document.createElement('p');
			p.textContent = String(msg);
			notice.appendChild(p);
		});
		box.appendChild(notice);
		box.hidden = false;
		box.scrollIntoView({ block: 'center' });
	}

	function messagesFrom(json) {
		if (json && json.data && json.data.messages) {
			return json.data.messages;
		}
		return [strings.failed];
	}

	function sampleTicks() {
		return $all('.cokama-sr-samples input[type="checkbox"][data-cokama-sr-sample-tick]');
	}

	function updateSampleTicks() {
		var boxes = sampleTicks();
		var shown = boxes.length;
		var ticked = boxes.filter(function (box) {
			return box.checked;
		}).length;
		var apply = $('[data-cokama-sr-apply]');
		var cells = apply ? parseInt(apply.getAttribute('data-cokama-sr-cells') || '0', 10) : 0;
		if (isNaN(cells)) {
			cells = 0;
		}
		var hidden = Math.max(0, cells - shown);
		var remaining = hidden + ticked;
		var count = $('[data-cokama-sr-tick-count]');
		if (count && strings.ticked) {
			count.textContent = strings.ticked.replace('%1$s', String(ticked)).replace('%2$s', String(shown));
		}
		if (apply) {
			if (!running) {
				apply.disabled = remaining === 0;
			}
			var tpl = remaining === 1 ? strings.applyOne : strings.applyMany;
			if (tpl) {
				apply.textContent = tpl.replace('%s', String(remaining));
			}
		}
	}

	function setBusy(busy) {
		running = busy;
		$all('[data-cokama-sr-preview], [data-cokama-sr-apply], [data-cokama-sr-undo], [data-cokama-sr-discard], [data-cokama-sr-delete-run], [data-cokama-sr-resume], [data-cokama-sr-stop]').forEach(function (el) {
			el.disabled = busy;
		});
		var runner = $('[data-cokama-sr-runner]');
		if (runner && busy) {
			runner.hidden = false;
		}
		var cancel = $('[data-cokama-sr-cancel]');
		if (cancel) {
			cancel.hidden = !busy;
			cancel.disabled = false;
		}
		if (!busy) {
			updateSampleTicks();
		}
	}

	function progress(pct, msg) {
		if (window.iwtCoreUi && window.iwtCoreUi.setProgress) {
			window.iwtCoreUi.setProgress('cokama-sr-progress', pct, msg);
		}
	}

	function reload(anchor) {
		var url = window.location.href.split('#')[0].replace(/([?&])cokama_sr_t=\d+&?/, '$1').replace(/[?&]$/, '');
		url += (url.indexOf('?') === -1 ? '?' : '&') + 'cokama_sr_t=' + Date.now();
		window.location.href = url + (anchor ? '#' + anchor : '');
	}

	function jobPost(action) {
		return post(action, { nonce: cfg.jobsNonce, job_id: cfg.jobId });
	}

	function finish(state) {
		setBusy(false);
		var result = state.result || {};
		if (result.error || state.cancelled) {
			if (state.cancelled) {
				reload();
				return;
			}
			showErrors([state.message || strings.failed]);
			return;
		}
		reload(result.mode === 'preview' ? 'cokama-sr-preview' : '');
	}

	function step() {
		if (cancelRequested) {
			return jobPost('cokama_sr_job_cancel').then(function () {
				progress(0, strings.stopped);
				setBusy(false);
				reload();
			});
		}
		return jobPost('cokama_sr_job_step').then(function (json) {
			if (!json || !json.success) {
				setBusy(false);
				showErrors(messagesFrom(json));
				return null;
			}
			var state = json.data || {};
			progress(state.progress || 0, state.message || '');
			if (state.done) {
				finish(state);
				return null;
			}
			return step();
		});
	}

	function startWithToken(token) {
		var body = new FormData();
		body.append('nonce', cfg.jobsNonce);
		body.append('job_id', cfg.jobId);
		body.append('params[token]', token);
		return post('cokama_sr_job_start', body).then(function (json) {
			if (!json || !json.success) {
				setBusy(false);
				showErrors(messagesFrom(json));
				return null;
			}
			var state = json.data || {};
			progress(state.progress || 0, state.message || '');
			if (state.done) {
				finish(state);
				return null;
			}
			return step();
		});
	}

	function prepare(fields) {
		if (running) {
			return;
		}
		showErrors([]);
		cancelRequested = false;
		setBusy(true);
		progress(0, strings.preparing);
		var body = fields instanceof FormData ? fields : new FormData();
		if (!(fields instanceof FormData)) {
			Object.keys(fields).forEach(function (k) {
				body.append(k, fields[k]);
			});
		}
		body.append('nonce', cfg.nonce);
		post('cokama_sr_prepare', body)
			.then(function (json) {
				if (!json || !json.success) {
					setBusy(false);
					var runner = $('[data-cokama-sr-runner]');
					if (runner && !$('[data-cokama-sr-resume]')) {
						runner.hidden = true;
					}
					showErrors(messagesFrom(json));
					return null;
				}
				return startWithToken(json.data.token);
			})
			.catch(function () {
				setBusy(false);
				showErrors([strings.failed]);
			});
	}

	function updateShort(form) {
		var input = $('[name="search"]', form);
		var box = $('[data-cokama-sr-short]', form);
		var regex = $('[data-cokama-sr-regex]', form);
		if (!input || !box) {
			return;
		}
		var len = Array.from ? Array.from(input.value).length : input.value.length;
		box.hidden = !(len > 0 && len < 4 && !(regex && regex.checked));
	}

	function updateCount(form) {
		var out = $('[data-cokama-sr-pick-count]', form);
		if (!out) {
			return;
		}
		var n = $all('input[name="tables[]"]:checked', form).length;
		out.textContent = (strings.selected || '%d').replace('%d', String(n));
	}

	document.addEventListener('DOMContentLoaded', function () {
		$all('[data-cokama-sr-form]').forEach(function (form) {
			updateShort(form);
			updateCount(form);

			form.addEventListener('input', function () {
				updateShort(form);
			});
			form.addEventListener('change', function () {
				updateShort(form);
				updateCount(form);
			});

			$all('[data-cokama-sr-pick]', form).forEach(function (btn) {
				btn.addEventListener('click', function () {
					var which = btn.getAttribute('data-cokama-sr-pick');
					$all('input[name="tables[]"]', form).forEach(function (box) {
						box.checked = which === 'all' || (which === 'core' && box.getAttribute('data-core') === '1');
					});
					updateCount(form);
				});
			});

			form.addEventListener('submit', function (e) {
				e.preventDefault();
				var data = new FormData(form);
				var regex = $('[data-cokama-sr-regex]', form);
				if (regex && regex.checked) {
					data.set('mode', 'regex');
				}
				data.append('what', 'preview');
				prepare(data);
			});
		});

		$all('[data-cokama-sr-apply]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var body = new FormData();
				body.append('what', 'apply');
				body.append('preview_id', btn.getAttribute('data-cokama-sr-apply') || '');
				var i = 0;
				sampleTicks().forEach(function (box) {
					if (!box.checked) {
						body.append('exclude[' + i + '][table]', box.getAttribute('data-cokama-sr-exclude-table') || '');
						body.append('exclude[' + i + '][column]', box.getAttribute('data-cokama-sr-exclude-column') || '');
						body.append('exclude[' + i + '][key]', box.getAttribute('data-cokama-sr-exclude-key') || '');
						i += 1;
					}
				});
				prepare(body);
			});
		});

		$all('[data-cokama-sr-tick-all]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				sampleTicks().forEach(function (box) {
					box.checked = true;
				});
				updateSampleTicks();
			});
		});
		$all('[data-cokama-sr-untick-all]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				sampleTicks().forEach(function (box) {
					box.checked = false;
				});
				updateSampleTicks();
			});
		});
		document.addEventListener('change', function (e) {
			var target = e.target;
			if (target instanceof Element && target.matches('[data-cokama-sr-sample-tick]')) {
				updateSampleTicks();
			}
		});
		updateSampleTicks();

		document.addEventListener('click', function (e) {
			var target = e.target;
			if (!(target instanceof Element)) {
				return;
			}
			var undo = target.closest('[data-cokama-sr-undo]');
			if (undo) {
				prepare({ what: 'undo', run_id: undo.getAttribute('data-cokama-sr-undo') });
			}
		});

		$all('[data-cokama-sr-discard]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				btn.disabled = true;
				post('cokama_sr_discard', { nonce: cfg.nonce }).then(function () {
					reload();
				});
			});
		});

		$all('[data-cokama-sr-delete-run]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				// eslint-disable-next-line no-alert
				if (!window.confirm(strings.confirmDel)) {
					return;
				}
				btn.disabled = true;
				post('cokama_sr_delete_run', { nonce: cfg.nonce, run_id: btn.getAttribute('data-cokama-sr-delete-run') }).then(function (json) {
					if (!json || !json.success) {
						btn.disabled = false;
						showErrors(messagesFrom(json));
						return;
					}
					reload();
				});
			});
		});

		var resume = $('[data-cokama-sr-resume]');
		if (resume) {
			resume.addEventListener('click', function () {
				cancelRequested = false;
				setBusy(true);
				step();
			});
		}
		var stop = $('[data-cokama-sr-stop]');
		if (stop) {
			stop.addEventListener('click', function () {
				setBusy(true);
				jobPost('cokama_sr_job_cancel').then(function () {
					reload();
				});
			});
		}
		var cancel = $('[data-cokama-sr-cancel]');
		if (cancel) {
			cancel.addEventListener('click', function () {
				cancelRequested = true;
				cancel.disabled = true;
			});
		}

		window.addEventListener('beforeunload', function (e) {
			if (running) {
				e.preventDefault();
				e.returnValue = strings.leaveWarning;
				return strings.leaveWarning;
			}
			return undefined;
		});
	});
})();
