/* Answerloom FAQ Chat – admin screens. Data comes from wp_localize_script (SITEFAQ_ADMIN). */
(function () {
	'use strict';

	var cfg = window.SITEFAQ_ADMIN || {};

	/* Delete links: ask before deleting a conversation. */
	document.querySelectorAll('[data-sitefaq-confirm]').forEach(function (a) {
		a.addEventListener('click', function (e) {
			if (!window.confirm(a.getAttribute('data-sitefaq-confirm'))) { e.preventDefault(); }
		});
	});

	/* Checkbox lists: "Select all / Select none", filter box and counter. */
	document.querySelectorAll('.sitefaq-checklist-wrap').forEach(function (wrap) {
		var boxes = function () { return Array.prototype.filter.call(wrap.querySelectorAll('.sitefaq-checklist label'), function (l) { return l.style.display !== 'none'; }).map(function (l) { return l.querySelector('input'); }); };
		var count = wrap.querySelector('.sitefaq-count');
		var update = function () {
			var all = wrap.querySelectorAll('.sitefaq-checklist input');
			var on = wrap.querySelectorAll('.sitefaq-checklist input:checked');
			count.textContent = on.length + ' / ' + all.length;
		};
		wrap.querySelector('.sitefaq-all').addEventListener('click', function () { boxes().forEach(function (b) { b.checked = true; }); update(); });
		wrap.querySelector('.sitefaq-none').addEventListener('click', function () { boxes().forEach(function (b) { b.checked = false; }); update(); });
		wrap.addEventListener('change', update);
		var filter = wrap.querySelector('.sitefaq-filter');
		if (filter) {
			filter.addEventListener('input', function () {
				var q = filter.value.toLowerCase();
				wrap.querySelectorAll('.sitefaq-checklist label').forEach(function (l) { l.style.display = l.textContent.toLowerCase().indexOf(q) === -1 ? 'none' : ''; });
			});
			filter.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
		}
		update();
	});

	/* Content tab: put back the starter synonyms list. */
	var synReset = document.getElementById('sitefaq_syn_reset');
	if (synReset) {
		synReset.addEventListener('click', function () {
			if (window.confirm(cfg.synConfirm || '')) {
				document.getElementById('sitefaq_synonyms').value = cfg.synDefault || '';
			}
		});
	}

	/* Appearance tab: live preview. */
	var prev = document.getElementById('sitefaq-preview');
	if (!prev) {
		return;
	}
	function hex(h) { h = (h || '').replace('#', ''); return [0, 2, 4].map(function (i) { return parseInt(h.substr(i, 2), 16) || 0; }); }
	function mix(a, b, t) { var x = hex(a), y = hex(b); return '#' + x.map(function (v, i) { return ('0' + Math.round(v + (y[i] - v) * t).toString(16)).slice(-2); }).join(''); }
	var themeEl = document.querySelector('input[name="theme"]:checked');
	var current = themeEl && themeEl.getAttribute('data-colors') ? JSON.parse(themeEl.getAttribute('data-colors')) : {};
	function val(k) { var el = document.querySelector('input[data-var="' + k + '"]'); return el ? el.value : (current[k] || ''); }
	function paint() {
		var map = { color: '--sitefaq-color', color_on: '--sitefaq-on', color_window: '--sitefaq-bg', color_chat: '--sitefaq-chat-bg', color_bot_bg: '--sitefaq-bot-bg', color_bot_text: '--sitefaq-bot-text', color_visitor_bg: '--sitefaq-vis-bg', color_visitor_text: '--sitefaq-vis-text', color_line: '--sitefaq-line' };
		Object.keys(map).forEach(function (k) { prev.style.setProperty(map[k], val(k)); });
		prev.style.setProperty('--sitefaq-text', val('color_bot_text'));
		prev.style.setProperty('--sitefaq-muted', mix(val('color_bot_text'), val('color_window'), 0.42));
		prev.style.setProperty('--sitefaq-soft', mix(val('color_bot_text'), val('color_window'), 0.92));
		prev.style.setProperty('--sitefaq-input-line', mix(val('color_bot_text'), val('color_window'), 0.75));
		prev.style.setProperty('--sitefaq-tint', mix(val('color'), val('color_window'), 0.88));
	}
	document.querySelectorAll('input[name="theme"]').forEach(function (r) {
		r.addEventListener('change', function () {
			if (!r.checked || !r.getAttribute('data-colors')) { return; }
			var c = JSON.parse(r.getAttribute('data-colors'));
			current = c;
			Object.keys(c).forEach(function (k) { var el = document.querySelector('input[data-var="' + k + '"]'); if (el) { el.value = c[k]; } });
			paint();
		});
	});

	/* Chat icon: rebuild the preview button from the controls. */
	var icons = cfg.icons || {};
	var imgUrl = '';
	var box = prev.querySelector('.sitefaq-preview-launcher');
	function radio(name) { var r = document.querySelector('input[name="' + name + '"]:checked'); return r ? r.value : ''; }
	function esc(t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; }
	function drawIcon() {
		var key = radio('icon'), label = (document.getElementById('sitefaq_icon_label_en').value || '').trim();
		var useImg = key === 'image' && imgUrl;
		var inner = useImg ? '<img src="' + esc(imgUrl) + '" alt="">' : '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="' + esc((icons[key] || icons.chat)[1]) + '"/></svg>';
		box.innerHTML = '<span class="sitefaq-launcher' + (label ? ' sitefaq-has-label' : '') + (useImg ? ' sitefaq-has-img' : '') + '"><span class="sitefaq-icon">' + inner + '</span>' + (label ? '<span class="sitefaq-launcher-label">' + esc(label) + '</span>' : '') + '</span>';
		['s', 'm', 'l'].forEach(function (z) { prev.classList.remove('sitefaq-size-' + z); });
		prev.classList.add('sitefaq-size-' + document.getElementById('sitefaq_icon_size').value);
		prev.classList.remove('sitefaq-fit-cover', 'sitefaq-fit-contain');
		prev.classList.add('sitefaq-fit-' + (radio('icon_fit') || 'cover'));
		['none', 'pulse', 'bounce'].forEach(function (f) { prev.classList.remove('sitefaq-fx-' + f); });
		prev.classList.add('sitefaq-fx-' + (radio('icon_effect') || 'none'));
	}
	document.querySelectorAll('input[name="icon"], input[name="icon_fit"], input[name="icon_effect"], #sitefaq_icon_size, #sitefaq_icon_label_en').forEach(function (el) {
		el.addEventListener('input', drawIcon);
		el.addEventListener('change', drawIcon);
	});
	document.getElementById('sitefaq_fx_try').addEventListener('click', function () {
		prev.classList.remove('sitefaq-attn');
		void prev.offsetWidth; // restart the animation
		prev.classList.add('sitefaq-attn');
	});


	/* Font and text size. */
	document.querySelectorAll('input[name="font"]').forEach(function (r) {
		r.addEventListener('change', function () { prev.style.setProperty('--sitefaq-font', r.getAttribute('data-css')); });
	});
	document.querySelectorAll('input[name="text_size"]').forEach(function (r) {
		r.addEventListener('change', function () { prev.style.setProperty('--sitefaq-fs', r.getAttribute('data-px') + 'px'); });
	});

})();
