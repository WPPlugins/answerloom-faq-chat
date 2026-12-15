/* Answerloom FAQ Chat – chat widget. No dependencies. */
(function () {
	'use strict';

	var cfg = window.SITEFAQ_CHAT;
	var root = document.getElementById('sitefaq-widget');
	if (!cfg || !root) {
		return;
	}
	// wp_localize_script sends numbers as strings ("0" would count as true).
	cfg.inside = Number(cfg.inside) === 1;
	cfg.qAbove = Number(cfg.qAbove) === 1;
	cfg.gInside = Number(cfg.gInside) === 1;
	cfg.gAbove = Number(cfg.gAbove) === 1;
	cfg.teaser = Number(cfg.teaser);
	cfg.maxLen = Number(cfg.maxLen);
	var panel = root.querySelector('.sitefaq-panel');
	var launcher = root.querySelector('.sitefaq-launcher');
	var list = root.querySelector('.sitefaq-msgs');
	var form = root.querySelector('.sitefaq-form');
	var input = root.querySelector('#sitefaq-input');
	var sendBtn = root.querySelector('.sitefaq-send');
	var started = false;
	var busy = false;

	function store(key, value) {
		try {
			if (value === null) {
				window.localStorage.removeItem(key);
			} else {
				window.localStorage.setItem(key, value);
			}
		} catch (e) { /* storage blocked: the chat still works for this page */ }
	}
	function read(key) {
		try {
			return window.localStorage.getItem(key) || '';
		} catch (e) {
			return '';
		}
	}
	var token = read('sitefaq_token');

	function post(path, data) {
		var headers = { 'Content-Type': 'application/json' };
		if (cfg.nonce) {
			headers['X-WP-Nonce'] = cfg.nonce;
		}
		return fetch(cfg.rest + path, {
			method: 'POST',
			headers: headers,
			credentials: 'same-origin',
			body: JSON.stringify(data)
		}).then(function (r) {
			if (!r.ok) {
				throw new Error('HTTP ' + r.status);
			}
			return r.json();
		});
	}

	function scroll() {
		list.scrollTop = list.scrollHeight;
	}

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) {
			n.className = cls;
		}
		if (text) {
			n.textContent = text;
		}
		return n;
	}

	function addVisitor(text) {
		var m = el('div', 'sitefaq-msg sitefaq-visitor');
		m.appendChild(el('div', 'sitefaq-bubble', text));
		list.appendChild(m);
		scroll();
	}

	function addBot(msg) {
		var m = el('div', 'sitefaq-msg sitefaq-bot');
		var b = el('div', 'sitefaq-bubble');
		b.innerHTML = msg.html; // HTML is built and escaped on the server.
		m.appendChild(b);
		if (msg.feedback) {
			m.appendChild(feedbackBox(msg.id));
		}
		list.appendChild(m);
		scroll();
		return m;
	}

	function addText(text) {
		var m = el('div', 'sitefaq-msg sitefaq-bot');
		m.appendChild(el('div', 'sitefaq-bubble', text));
		list.appendChild(m);
		scroll();
	}

	function feedbackBox(id) {
		var box = el('div', 'sitefaq-feedback');
		box.appendChild(el('span', '', cfg.i18n.helpful));
		[[1, cfg.i18n.yes], [0, cfg.i18n.no]].forEach(function (opt) {
			var btn = el('button', 'sitefaq-fb', opt[1]);
			btn.type = 'button';
			btn.addEventListener('click', function () {
				box.textContent = cfg.i18n.thanks;
				post('feedback', { token: token, id: id, helpful: opt[0] }).then(function (res) {
					(res.messages || []).forEach(addBot);
				}).catch(function () {});
			});
			box.appendChild(btn);
		});
		return box;
	}


	/** Starter questions + "I have a different question" as stacked buttons. */
	function starterButtons(cls) {
		var box = el('div', cls);
		(cfg.suggest || []).forEach(function (q) {
			var c = el('button', 'sitefaq-starter', q);
			c.type = 'button';
			c.setAttribute('data-ask', q);
			box.appendChild(c);
		});
		if (cfg.diff) {
			var d = el('button', 'sitefaq-starter sitefaq-diff', cfg.diff);
			d.type = 'button';
			d.setAttribute('data-diff', '1');
			box.appendChild(d);
		}
		return box.childNodes.length ? box : null;
	}

	function suggestions() {
		var box = starterButtons('sitefaq-msg sitefaq-suggest');
		if (box) {
			list.appendChild(box);
		}
	}

	function differentQuestion() {
		var used = list.querySelector('.sitefaq-suggest');
		if (used) {
			used.remove();
		}
		addText(cfg.i18n.typeIt);
		input.focus();
	}

	/* Welcome pop-up above the closed chat button. */
	var teaser = null;
	function teaserClosed() {
		try {
			return window.sessionStorage.getItem('sitefaq_teaser_closed') === '1';
		} catch (e) {
			return false;
		}
	}
	function hideTeaser(remember) {
		if (teaser) {
			teaser.remove();
			teaser = null;
		}
		if (remember) {
			try {
				window.sessionStorage.setItem('sitefaq_teaser_closed', '1');
			} catch (e) { /* ignore */ }
		}
	}
	function showTeaser() {
		if (!launcher || !panel.hidden || teaser || token || teaserClosed()) {
			return;
		}
		var btns = cfg.qAbove ? starterButtons('sitefaq-teaser-qs') : null;
		if (!cfg.gAbove && !btns) {
			return;
		}
		teaser = el('div', 'sitefaq-teaser');
		teaser.setAttribute('role', 'complementary');
		teaser.setAttribute('aria-label', cfg.welcome);
		var x = el('button', 'sitefaq-teaser-close', '×');
		x.type = 'button';
		x.setAttribute('aria-label', cfg.i18n.closeTip);
		x.addEventListener('click', function (e) {
			e.stopPropagation();
			hideTeaser(true);
		});
		if (cfg.gAbove) {
			var card = el('div', 'sitefaq-teaser-msg');
			var txt = el('button', 'sitefaq-teaser-text', cfg.welcome);
			txt.type = 'button';
			txt.addEventListener('click', function () {
				hideTeaser(true);
				open();
			});
			card.appendChild(x);
			card.appendChild(txt);
			teaser.appendChild(card);
		} else {
			// Questions only: the close button sits alone above them.
			x.classList.add('sitefaq-teaser-close-alone');
			teaser.appendChild(x);
		}
		if (btns) {
			teaser.appendChild(btns);
			btns.addEventListener('click', function (e) {
				var b = e.target.closest('button');
				if (!b) {
					return;
				}
				hideTeaser(true);
				open();
				if (b.getAttribute('data-diff')) {
					differentQuestion();
				} else {
					ask(b.getAttribute('data-ask'));
				}
			});
		}
		root.insertBefore(teaser, launcher);
	}

	function welcome() {
		if (cfg.gInside || !launcher) {
			addText(cfg.welcome);
		}
		// Question buttons inside the conversation only when chosen (always in the in-page chat, which has no icon).
		if (cfg.inside || !launcher) {
			suggestions();
		}
	}

	function start() {
		if (started) {
			return;
		}
		started = true;
		if (!token) {
			welcome();
			return;
		}
		post('history', { token: token }).then(function (res) {
			if (!res.messages || !res.messages.length) {
				token = '';
				store('sitefaq_token', null);
				welcome();
				return;
			}
			res.messages.forEach(function (m) {
				if (m.role === 'visitor') {
					addVisitor(m.text);
				} else {
					addBot(m);
				}
			});
		}).catch(welcome);
	}

	function ask(text) {
		text = (text || '').trim();
		if (!text || busy) {
			return;
		}
		if (cfg.maxLen && text.length > cfg.maxLen) {
			addText(cfg.i18n.tooLong);
			return;
		}
		busy = true;
		sendBtn.disabled = true;
		addVisitor(text);
		var typing = el('div', 'sitefaq-msg sitefaq-bot sitefaq-typing');
		typing.appendChild(el('div', 'sitefaq-bubble', cfg.i18n.typing));
		list.appendChild(typing);
		scroll();
		post('ask', { token: token, message: text, page: location.origin + location.pathname }).then(function (res) {
			typing.remove();
			if (res.token) {
				token = res.token;
				store('sitefaq_token', token);
			}
			(res.messages || []).forEach(addBot);
		}).catch(function () {
			typing.remove();
			addText(cfg.i18n.error);
		}).then(function () {
			busy = false;
			sendBtn.disabled = false;
		});
	}

	function open() {
		hideTeaser(false);
		root.classList.remove('sitefaq-attn');
		panel.hidden = false;
		if (launcher) {
			launcher.setAttribute('aria-expanded', 'true');
			root.classList.add('sitefaq-open');
		}
		start();
		input.focus();
	}

	function close() {
		panel.hidden = true;
		launcher.setAttribute('aria-expanded', 'false');
		root.classList.remove('sitefaq-open');
		launcher.focus();
		// Nothing asked yet: show the greeting and questions above the icon again.
		if (cfg.teaser >= 0) {
			showTeaser();
		}
	}

	if (launcher) {
		launcher.addEventListener('click', function () {
			if (panel.hidden) {
				open();
			} else {
				close();
			}
		});
		root.querySelector('.sitefaq-close').addEventListener('click', close);
		root.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				if (!panel.hidden) {
					close();
				} else if (teaser) {
					hideTeaser(true);
				}
			}
		});
		window.setTimeout(function () {
			if (cfg.teaser >= 0) {
				showTeaser();
			}
			// Attention effect (pulse/bounce) once, while the chat is closed and nothing was asked yet.
			if (panel.hidden && !token) {
				root.classList.add('sitefaq-attn');
			}
		}, (cfg.teaser >= 0 ? cfg.teaser : 3) * 1000);
	} else {
		start();
	}

	root.querySelector('.sitefaq-new').addEventListener('click', function () {
		token = '';
		store('sitefaq_token', null);
		list.innerHTML = '';
		addText(cfg.i18n.newChat);
		welcome();
	});

	list.addEventListener('click', function (e) {
		if (e.target.closest('[data-diff]')) {
			e.preventDefault();
			differentQuestion();
			return;
		}
		var chip = e.target.closest('[data-ask]');
		if (chip) {
			e.preventDefault();
			ask(chip.getAttribute('data-ask'));
		}
	});

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var text = input.value;
		input.value = '';
		input.style.height = '';
		ask(text);
	});

	input.addEventListener('keydown', function (e) {
		if (e.key === 'Enter') {
			if (!e.shiftKey) {
				e.preventDefault();
				form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true }));
			}
		}
	});

	input.addEventListener('input', function () {
		input.style.height = 'auto';
		input.style.height = Math.min(input.scrollHeight, 120) + 'px';
	});
})();
