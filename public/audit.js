/* SPDX-License-Identifier: GPL-2.0-or-later */
/* AI Shopper Image Audit, progressive local scan + soft "explain" CTA. */
(function () {
	'use strict';

	var app = document.getElementById('pia-app');
	if (!app || typeof PRODUCT_IMAGES === 'undefined') return;

	var CFG = PRODUCT_IMAGES;
	var connectUrl = app.getAttribute('data-connect') || '';
	var isManaged = app.getAttribute('data-managed') === '1';

	var grid = document.getElementById('pia-grid');
	var progressEl = document.getElementById('pia-progress');
	var scoreEl = document.getElementById('pia-score');
	var verdictEl = document.getElementById('pia-verdict');
	var statsEl = document.getElementById('pia-stats');
	var ringFg = document.getElementById('pia-ring-fg');
	var filtersEl = document.getElementById('pia-filters');
	var emptyEl = document.getElementById('pia-empty');

	var ISSUE = {
		chatgpt:   { label: 'ChatGPT can’t render', cls: 'is-high' },
		size:      { label: 'Below 500×500', cls: 'is-high' },
		alt:       { label: 'No alt text', cls: 'is-med' },
		pinterest: { label: 'Off-ratio', cls: 'is-low' }
	};

	var rows = [];
	var agg = { products: 0, scoreSum: 0, chatgpt: 0, size: 0, alt: 0, pinterest: 0 };

	function ajax(action, data) {
		var body = new URLSearchParams();
		body.set('action', action);
		body.set('_wpnonce', CFG.nonce);
		Object.keys(data || {}).forEach(function (k) {
			var v = data[k];
			if (v && typeof v === 'object') {
				Object.keys(v).forEach(function (kk) { body.set(k + '[' + kk + ']', v[kk]); });
			} else {
				body.set(k, v);
			}
		});
		return fetch(CFG.ajax_url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		}).then(function (r) { return r.json(); });
	}

	function gradeColor(score) {
		if (score >= 90) return '#059669';
		if (score >= 75) return '#2563eb';
		if (score >= 55) return '#d97706';
		return '#dc2626';
	}
	function gradeWord(score) {
		if (score >= 90) return 'Excellent';
		if (score >= 75) return 'Good';
		if (score >= 55) return 'Shaky';
		return 'At risk';
	}

	// Small SVG score ring for a card.
	function cardRing(score) {
		var r = 15, c = 2 * Math.PI * r;
		var off = c * (1 - Math.max(0, Math.min(100, score)) / 100);
		var col = gradeColor(score);
		var ns = 'http://www.w3.org/2000/svg';
		var svg = document.createElementNS(ns, 'svg');
		svg.setAttribute('viewBox', '0 0 40 40');
		svg.setAttribute('class', 'pia-card-ring');
		var bg = document.createElementNS(ns, 'circle');
		bg.setAttribute('cx', '20'); bg.setAttribute('cy', '20'); bg.setAttribute('r', r);
		bg.setAttribute('fill', 'none'); bg.setAttribute('stroke', '#e5e7eb'); bg.setAttribute('stroke-width', '4');
		var fg = document.createElementNS(ns, 'circle');
		fg.setAttribute('cx', '20'); fg.setAttribute('cy', '20'); fg.setAttribute('r', r);
		fg.setAttribute('fill', 'none'); fg.setAttribute('stroke', col); fg.setAttribute('stroke-width', '4');
		fg.setAttribute('stroke-linecap', 'round');
		fg.setAttribute('stroke-dasharray', c.toFixed(1));
		fg.setAttribute('stroke-dashoffset', off.toFixed(1));
		fg.setAttribute('transform', 'rotate(-90 20 20)');
		svg.appendChild(bg); svg.appendChild(fg);
		var num = document.createElement('span');
		num.className = 'pia-card-ring-num';
		num.textContent = score;
		num.style.color = col;
		var wrap = document.createElement('div');
		wrap.className = 'pia-card-ringwrap';
		wrap.appendChild(svg); wrap.appendChild(num);
		return wrap;
	}

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) e.className = cls;
		if (text != null) e.textContent = text;
		return e;
	}

	function renderCard(row) {
		var card = el('div', 'pia-card');
		card.setAttribute('data-pass', (row.issues && row.issues.length) ? '0' : '1');

		var media = el('div', 'pia-card-media');
		var img = document.createElement('img');
		img.src = row.thumb; img.alt = ''; img.loading = 'lazy'; img.decoding = 'async';
		media.appendChild(img);
		media.appendChild(cardRing(row.score));
		card.appendChild(media);

		var body = el('div', 'pia-card-body');
		var h = el('h4', 'pia-card-title');
		var a = el('a', null, row.title || ('#' + row.id));
		a.href = row.edit || '#'; a.target = '_blank'; a.rel = 'noopener';
		h.appendChild(a);
		body.appendChild(h);

		var chips = el('div', 'pia-card-chips');
		if (!row.issues || !row.issues.length) {
			chips.appendChild(el('span', 'pia-chip is-pass', '✓ Passes'));
		} else {
			row.issues.forEach(function (k) {
				var meta = ISSUE[k];
				if (meta) chips.appendChild(el('span', 'pia-chip ' + meta.cls, meta.label));
			});
		}
		body.appendChild(chips);

		var actions = el('div', 'pia-card-actions');
		if (row.issues && row.issues.length) {
			var why = el('button', 'pia-why', 'Why?');
			why.type = 'button';
			why.addEventListener('click', function () { explainOne(row, why, card); });
			actions.appendChild(why);

			// Severity of the worst issue drives the Fix-it colour.
			var sev = (row.issues.indexOf('chatgpt') >= 0 || row.issues.indexOf('size') >= 0)
				? 'high'
				: (row.issues.indexOf('alt') >= 0 ? 'med' : 'low');
			var fix = el('a', 'pia-fix pia-fix--' + sev, isManaged ? 'Fix it' : 'Fix it →');
			fix.href = connectUrl;
			actions.appendChild(fix);
		}
		body.appendChild(actions);
		card.appendChild(body);
		grid.appendChild(card);
	}

	function accumulate(list) {
		list.forEach(function (row) {
			rows.push(row);
			agg.products++;
			agg.scoreSum += row.score;
			(row.issues || []).forEach(function (k) { if (agg[k] != null) agg[k]++; });
			renderCard(row);
		});
	}

	function finalizeHero() {
		var avg = agg.products ? Math.round(agg.scoreSum / agg.products) : 0;
		animateScore(avg);
		var fix = failCount();
		if (!agg.products) {
			verdictEl.textContent = 'No products yet';
		} else if (fix > 0) {
			verdictEl.textContent = fix + ' of ' + agg.products + ' product' + (agg.products === 1 ? '' : 's') + ' need a quick fix';
		} else {
			verdictEl.textContent = gradeWord(avg) + ', all ' + agg.products + ' product' + (agg.products === 1 ? '' : 's') + ' pass';
		}

		statsEl.innerHTML = '';
		[
			['chatgpt', 'block ChatGPT'],
			['size', 'too small for Google'],
			['alt', 'missing alt text'],
			['pinterest', 'off-ratio']
		].forEach(function (pair) {
			var n = agg[pair[0]];
			if (!n) return;
			var s = el('span', 'pia-stat');
			s.appendChild(el('strong', null, String(n)));
			s.appendChild(document.createTextNode(' ' + pair[1]));
			statsEl.appendChild(s);
		});
		if (!statsEl.children.length && agg.products) {
			statsEl.appendChild(el('span', 'pia-stat is-clear', '✓ All clear across every channel'));
		}

		// High score can mask a broad problem: warn when a large SHARE of the
		// catalog has a fixable gap, even if each gap is small.
		var alertEl = document.getElementById('pia-alert');
		if (alertEl) {
			var ratio = agg.products ? fix / agg.products : 0;
			if (fix > 0 && ratio >= 0.5) {
				var p = Math.round(ratio * 100);
				alertEl.textContent = p + '% of your products (' + fix + ' of ' + agg.products +
					') have a fixable gap. The score stays high because each gap is minor on its own, ' +
					'but at this scale, clearing them is where the AI-visibility gains add up.';
				alertEl.hidden = false;
			} else {
				alertEl.hidden = true;
			}
		}

		if (agg.products > 0 && filtersEl) filtersEl.hidden = false;
	}

	function failCount() {
		return rows.filter(function (r) { return (r.issues || []).length > 0; }).length;
	}

	function animateScore(target) {
		var r = 52, c = 2 * Math.PI * r;
		ringFg.style.stroke = gradeColor(target);
		ringFg.style.strokeDasharray = c.toFixed(1);
		var start = null, dur = 700;
		function step(ts) {
			if (start == null) start = ts;
			var p = Math.min(1, (ts - start) / dur);
			var cur = Math.round(target * p);
			scoreEl.textContent = cur;
			ringFg.style.strokeDashoffset = (c * (1 - (target * p) / 100)).toFixed(1);
			if (p < 1) requestAnimationFrame(step);
		}
		requestAnimationFrame(step);
	}

	// Progressive scan loop.
	function scan(offset) {
		return ajax('product_images_audit_scan', { offset: offset, limit: 12 }).then(function (res) {
			if (!res || !res.success) { progressEl.textContent = ''; return; }
			var d = res.data;
			if (d.total === 0) {
				progressEl.textContent = '';
				if (emptyEl) emptyEl.hidden = false;
				verdictEl.textContent = 'No products yet';
				scoreEl.textContent = '—';
				return;
			}
			accumulate(d.rows || []);
			progressEl.textContent = 'Auditing ' + agg.products + '/' + d.total + '…';
			if (!d.done) return scan(offset + 12);
			progressEl.textContent = '';
			finalizeHero();
		}).catch(function () { progressEl.textContent = ''; });
	}

	// Store-level soft CTA, sends the aggregate, renders the explanation.
	var explainBtn = document.getElementById('pia-explain');
	var explainOut = document.getElementById('pia-explain-out');
	if (explainBtn) {
		explainBtn.addEventListener('click', function () {
			if (!agg.products) return;
			explainBtn.disabled = true;
			explainBtn.textContent = 'Reading your store…';
			ajax('product_images_audit_explain', {
				products: agg.products,
				score: agg.products ? Math.round(agg.scoreSum / agg.products) : 0,
				issues: { chatgpt: agg.chatgpt, size: agg.size, alt: agg.alt, pinterest: agg.pinterest }
			}).then(function (res) {
				explainBtn.style.display = 'none';
				renderExplain(explainOut, res && res.data, true);
			}).catch(function () {
				explainBtn.disabled = false;
				explainBtn.textContent = 'See how AI shoppers read your store →';
			});
		});
	}

	// Per-card "Why?", explains just that product.
	function explainOne(row, btn, card) {
		if (card.querySelector('.pia-why-out')) {
			card.querySelector('.pia-why-out').remove();
			return;
		}
		btn.disabled = true; btn.textContent = '…';
		var issues = { chatgpt: 0, size: 0, alt: 0, pinterest: 0 };
		(row.issues || []).forEach(function (k) { if (issues[k] != null) issues[k] = 1; });
		ajax('product_images_audit_explain', { scope: 'product', products: 1, score: row.score, issues: issues }).then(function (res) {
			btn.disabled = false; btn.textContent = 'Why?';
			var d = res && res.data;
			var out = el('div', 'pia-why-out');
			out.appendChild(el('span', 'pia-why-label', 'Why this matters'));
			out.appendChild(el('p', 'pia-why-body', d && d.body ? d.body : 'Could not load an explanation right now.'));
			card.querySelector('.pia-card-body').appendChild(out);
		}).catch(function () { btn.disabled = false; btn.textContent = 'Why?'; });
	}

	function renderExplain(container, data, withFix) {
		if (!container) return;
		container.hidden = false;
		container.innerHTML = '';
		if (!data) { container.appendChild(el('p', null, 'Could not load an explanation right now.')); return; }
		if (data.headline) container.appendChild(el('p', 'pia-explain-h', data.headline));
		if (data.body) container.appendChild(el('p', 'pia-explain-b', data.body));
		if (data.action) {
			var act = el('div', 'pia-explain-action');
			act.appendChild(el('span', null, data.action));
			if (withFix) {
				var fix = el('a', 'pia-fix-brand', 'Fix it (100 free AI edits/mo)');
				fix.href = connectUrl;
				act.appendChild(fix);
			}
			container.appendChild(act);
		}
	}

	// Filters.
	if (filtersEl) {
		filtersEl.addEventListener('click', function (e) {
			var b = e.target.closest('.pia-chip-btn');
			if (!b) return;
			filtersEl.querySelectorAll('.pia-chip-btn').forEach(function (x) { x.classList.remove('is-active'); });
			b.classList.add('is-active');
			var f = b.getAttribute('data-filter');
			grid.querySelectorAll('.pia-card').forEach(function (card) {
				var pass = card.getAttribute('data-pass') === '1';
				card.style.display = (f === 'all' || (f === 'pass' && pass) || (f === 'fail' && !pass)) ? '' : 'none';
			});
		});
	}

	scan(0);
})();
