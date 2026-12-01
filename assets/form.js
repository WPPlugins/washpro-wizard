/* WashProWizard form script, version 0.5.15 */
(function () {
	var form = document.querySelector('.pwiz-form');
	if (!form || !window.PWIZ_CFG) { return; }
	var CFG = window.PWIZ_CFG;
	var TX = CFG.text || {};

	// Privacy signals: a visitor who sends Do Not Track or Global Privacy Control is never counted or tracked.
	function privacySignal() {
		return navigator.doNotTrack === '1' || window.doNotTrack === '1' || navigator.globalPrivacyControl === true;
	}

	// GA4 events, only when the site owner opted in (Settings > Google Analytics 4; off by default).
	// Uses gtag when present, otherwise the dataLayer (GTM). Never both, to avoid double counting.
	// CFG.ga arrives as text ("1" or "0"); compare exactly, because the text "0" would otherwise count as on.
	var gaOn = CFG.ga === '1' || CFG.ga === 1 || CFG.ga === true;
	function track(name, params) {
		if (!gaOn || privacySignal()) { return; }
		params = params || {};
		if (typeof window.gtag === 'function') {
			window.gtag('event', name, params);
		} else {
			window.dataLayer = window.dataLayer || [];
			window.dataLayer.push(Object.assign({ event: name }, params));
		}
	}

	// Remember campaign parameters for the whole visit.
	var KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid'];
	var qs = new URLSearchParams(window.location.search);
	KEYS.forEach(function (k) {
		var v = qs.get(k);
		if (v) { try { sessionStorage.setItem('pwiz_' + k, v); } catch (e) {} }
	});
	function stored(k) { try { return sessionStorage.getItem('pwiz_' + k) || ''; } catch (e) { return ''; } }
	function cookie(re) { var m = document.cookie.match(re); return m ? decodeURIComponent(m[m.length - 1]) : ''; }
	function gaClientId() {
		var p = cookie(/(?:^|; )_ga=([^;]*)/).split('.');
		return p.length >= 4 ? p[2] + '.' + p[3] : '';
	}

	// Anonymous funnel counter for the plugin Dashboard: a random per-visit id and the steps reached. No personal data.
	function randomId() {
		try {
			var a = new Uint8Array(8); window.crypto.getRandomValues(a);
			return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
		} catch (e) {
			return (Date.now().toString(16) + Math.random().toString(16).slice(2) + '0000000000000000').slice(0, 16);
		}
	}
	function getSid() {
		try {
			var v = sessionStorage.getItem('pwiz_sid');
			if (!v) { v = randomId(); sessionStorage.setItem('pwiz_sid', v); }
			return v;
		} catch (e) { return window.__pwizSid || (window.__pwizSid = randomId()); }
	}
	var sid = getSid();
	var pinged = {};
	function ping(step) {
		if (pinged[step] || !CFG.events || privacySignal()) { return; }
		pinged[step] = true;
		try {
			fetch(CFG.events, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({ sid: sid, step: step, ctype: ctypeNow() }),
				keepalive: true
			}).catch(function () {});
		} catch (e) {}
	}

	var mode = form.getAttribute('data-commercial-mode');
	var steps = {};
	Array.prototype.forEach.call(form.querySelectorAll('.pwiz-step'), function (s) { steps[s.getAttribute('data-step')] = s; });
	var resultStep = steps.result;
	var progress = form.querySelector('.pwiz-progress');
	var label = form.querySelector('.pwiz-progress-label');
	var fill = form.querySelector('.pwiz-bar-fill');
	var priced = form.querySelector('.pwiz-priced');
	var submitBtn = form.querySelector('.pwiz-submit');
	var cur = 'address';
	var started = false;
	var sent = false;      // the request went through (no abandon event after that)
	var abandoned = false; // quote_abandon is sent at most once per visit

	function val(name) { var el = form.elements[name]; return el ? el.value : ''; }
	function checked(sel) {
		return Array.prototype.map.call(form.querySelectorAll(sel), function (c) { return c.value; });
	}
	function money(n) { return '$' + Math.round(n).toLocaleString('en-US'); }
	// A page can fix the flow (data-flow is residential or commercial) so the type is known from the first step.
	var fixedFlow = form.getAttribute('data-flow') || '';
	function chosenType() {
		var h = form.querySelector('input[type="hidden"][name="customer_type"]');
		if (h) { return h.value; }
		var r = form.querySelector('input[name="customer_type"]:checked');
		return r ? r.value : '';
	}

	// Homes and businesses never share a form: the page's flow decides which questions are asked.
	function ctypeNow() {
		if (mode === 'off') { return 'residential'; }
		if (mode === 'commercial') { return 'commercial'; }
		return fixedFlow === 'commercial' ? 'commercial' : 'residential';
	}
	function isCommercial() { return ctypeNow() === 'commercial'; }
	function unusualShape() { return !!form.querySelector('input[name="unusual_shape"]:checked'); }

	function flow() {
		var f = ['address'];
		if (isCommercial()) {
			f.push('c_who', 'c_prop', 'c_scope', 'c_need');
		} else {
			// One screen per topic, shown only for the services chosen (0.5.4).
			var svc = checked('input[name="services[]"]:checked'), has = function (k) { return svc.indexOf(k) > -1; };
			f.push('details');
			if (has('house') || has('roof')) { f.push('home'); }
			if (has('driveway')) { f.push('drive'); }
			if (has('patio')) { f.push('patio'); }
			f.push('extra');
		}
		f.push('contact', 'result'); // The estimate (or the thank-you) is the last step, so the progress runs all the way to it.
		return f;
	}
	function applyType() {
		submitBtn.textContent = isCommercial() ? (TX.submit_biz || 'Send my request') : (TX.submit || 'Get my estimate');
		var contactTitle = steps.contact.querySelector('.pwiz-title');
		contactTitle.textContent = isCommercial() ? (TX.contact_title_biz || 'Where should we reach you?') : (TX.contact_title || 'Where should we send your quote?');
		var head = form.querySelector('.pwiz-formtitle');
		if (head) { head.textContent = isCommercial() ? (TX.form_title_biz || 'Get a Quote') : (TX.form_title || 'Get a Quote'); }
	}
	function updateProgress() {
		var f = flow(), i = f.indexOf(cur);
		label.textContent = 'Step ' + (i + 1) + ' of ' + f.length;
		fill.style.width = ((i + 1) / f.length * 100) + '%';
	}
	function show(name, moveFocus) {
		cur = name;
		Object.keys(steps).forEach(function (k) { steps[k].hidden = k !== name; });
		progress.hidden = false;
		updateProgress();
		if (moveFocus) {
			var h = steps[name].querySelector('.pwiz-title');
			// Keep "Get a Quote" and the step count in view: after a long step the page is scrolled down, so bring the top of the form back first.
			var top = form.getBoundingClientRect().top;
			if (top < 0 || top > window.innerHeight * 0.5) { form.scrollIntoView({ block: 'start' }); }
			if (h) { try { h.focus({ preventScroll: true }); } catch (e) { h.focus(); } }
		}
	}

	var MAX_PHOTO = 26214400; // 25 MB as chosen; larger photos are scaled down before upload, and the site accepts up to 10 MB.
	function picked(name) { var r = form.querySelector('input[name="' + name + '"]:checked'); return r ? r.value : ''; }
	var checks = {
		address: function () {
			return val('address').trim().length < 5 ? 'Enter the property address.' : '';
		},
		details: function () {
			var svc = checked('input[name="services[]"]:checked');
			if (!svc.length) { return 'Choose at least one service.'; }
			return '';
		},
		home: function () {
			if (!picked('stories')) { return 'Choose how many stories your home has.'; }
			if (!picked('home_size')) { return 'Choose about how big your home is, or Not sure.'; }
			if (!picked('siding')) { return 'Choose the siding, or Not sure.'; }
			return '';
		},
		drive: function () {
			return picked('driveway_size') ? '' : 'Choose how many cars fit on your driveway, or Not sure.';
		},
		patio: function () {
			return picked('patio_size') ? '' : 'Choose the size of your patio or deck.';
		},
		extra: function () {
			var ph = form.elements.home_photo;
			if (ph && ph.files && ph.files[0]) {
				if (ph.files[0].size > MAX_PHOTO) { return 'That photo is too large. Please choose a smaller one.'; }
				if (!/^image\/(jpeg|png|webp)$/.test(ph.files[0].type)) { return 'Please choose a JPG, PNG or WebP photo.'; }
			}
			return '';
		},
		c_who: function () {
			if (!val('company').trim()) { return 'Enter the company or property name.'; }
			if (!val('role')) { return 'Choose your role.'; }
			return '';
		},
		c_prop: function () {
			if (!val('property_type')) { return 'Choose the property type.'; }
			if (!val('property_count')) { return 'Choose how many properties.'; }
			return '';
		},
		c_scope: function () {
			if (!checked('input[name="c_services[]"]:checked').length) { return 'Choose at least one service.'; }
			if (!form.querySelector('input[name="frequency"]:checked')) { return 'Choose how often you need it.'; }
			return '';
		},
		c_need: function () { return ''; },
		contact: function () {
			if (!val('name').trim()) { return 'Enter your name.'; }
			if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val('email').trim())) { return 'Enter a valid email address.'; }
			var digits = val('phone').replace(/\D/g, '').length;
			if (val('contact_pref') === 'email') {
				if (digits > 0 && digits < 10) { return 'Enter a phone number with area code, or leave it blank.'; }
			} else if (digits < 10) { return 'Enter a phone number with area code.'; }
			if (!form.elements.consent.checked) { return 'Please agree to be contacted so we can send your quote.'; }
			return '';
		}
	};

	// When the customer picks Email as the way to reach them, the phone number becomes optional, and the label says so.
	(function () {
		var pref = form.querySelector('select[name="contact_pref"]'), opt = form.querySelector('.pwiz-opt');
		if (!pref || !opt) { return; }
		var sync = function () { opt.hidden = pref.value !== 'email'; };
		pref.addEventListener('change', sync);
		sync();
	}());

	function message(name, text) {
		var m = steps[name].querySelector('.pwiz-msg');
		if (m) { m.textContent = text; }
	}

	function next() {
		var problem = checks[cur]();
		message(cur, problem);
		if (problem) { return; }

		ping(cur);                                              // step completed (funnel counter)
		if (cur === 'address') { track('address_entered'); }
		if (cur === 'details') { track('services_selected', { services: checked('input[name="services[]"]:checked').join(',') }); }
		if (cur === 'c_scope') { track('services_selected', { services: 'commercial', frequency: (form.querySelector('input[name="frequency"]:checked') || {}).value || '' }); }

		var f = flow(), to = f[f.indexOf(cur) + 1];
		show(to, true);
		if (to === 'home') { lookupHome(); }
		track('quote_step', { step_number: f.indexOf(to) + 1, step_name: to, customer_type: ctypeNow(), direction: 'forward', total_steps: f.length });
		if (to === 'contact') { ping('contact'); }               // reached contact details
	}

	function syncCards(input) {
		if (input.type === 'radio') {
			Array.prototype.forEach.call(form.querySelectorAll('input[name="' + input.name + '"]'), function (r) {
				var c = r.closest('.pwiz-card'); if (c) { c.classList.toggle('is-checked', r.checked); }
			});
		} else if (input.closest('.pwiz-card')) {
			input.closest('.pwiz-card').classList.toggle('is-checked', input.checked);
		}
	}

	form.addEventListener('input', function () {
		if (!started) { started = true; track('quote_started'); ping('start'); }
	});
	form.addEventListener('change', function (e) {
		var t = e.target;
		if (t.name === 'services[]') { updateProgress(); }
		if (t.closest && t.closest('.pwiz-card')) { syncCards(t); }
	});
	Array.prototype.forEach.call(form.querySelectorAll('.pwiz-next'), function (b) { b.addEventListener('click', next); });
	Array.prototype.forEach.call(form.querySelectorAll('.pwiz-back'), function (b) {
		b.addEventListener('click', function () {
			message(cur, '');
			var f = flow(), to = f[Math.max(0, f.indexOf(cur) - 1)];
			if (to === cur) { return; }
			show(to, true);
			var p = { step_number: f.indexOf(to) + 1, step_name: to, customer_type: ctypeNow(), direction: 'back', total_steps: f.length };
			track('quote_step', p);
			track('quote_step_back', p);
		});
	});
	Array.prototype.forEach.call(form.querySelectorAll('input[type="radio"]:checked'), syncCards);

	function showResult(body) {
		cur = 'result';
		Object.keys(steps).forEach(function (k) { steps[k].hidden = k !== 'result'; });
		progress.hidden = false;
		updateProgress();
		var out = resultStep.querySelector('.pwiz-result');
		var title = resultStep.querySelector('.pwiz-title');
		out.textContent = '';
		var p = document.createElement('p');
		if (body.low) {
			title.textContent = body.typical ? (TX.result_title_typical || 'Your initial estimate') : (TX.result_title || 'Your initial estimate');
			if (body.review) {
				var tag = document.createElement('p');
				tag.className = 'pwiz-review-label';
				tag.textContent = TX.review_label || 'Estimate, confirmed after a quick call';
				out.appendChild(tag);
			} else if (body.typical) {
				var lead = document.createElement('p');
				lead.className = 'pwiz-lead';
				lead.textContent = TX.result_lead_typical || 'Prices for jobs like yours';
				out.appendChild(lead);
			}
			var big = document.createElement('p');
			big.className = 'pwiz-range';
			big.textContent = money(body.low) + ' to ' + money(body.high);
			out.appendChild(big);
			p.textContent = body.typical ? body.message : (body.note || body.message);
		} else {
			title.textContent = TX.result_title_biz || 'Thanks, we have your request';
			p.textContent = body.message;
		}
		out.appendChild(p);
		if (body.review && body.call && body.call.tel) {
			var a = document.createElement('a');
			a.className = 'pwiz-callbtn';
			a.href = 'tel:' + body.call.tel;
			a.textContent = body.call.label || 'Call us';
			out.appendChild(a);
		}
		title.focus();
	}

	function submit() {
		var problem = checks.contact();
		message('contact', problem);
		if (problem) { return; }

		var commercial = isCommercial();
		var data = {
			customer_type: chosenType(),
			consent: form.elements.consent.checked ? 1 : 0
		};
		['address', 'name', 'email', 'phone', 'contact_pref', 'pwiz_website', 'pwiz_ts'].forEach(function (n) { data[n] = val(n); });
		if (commercial) {
			data.services = checked('input[name="c_services[]"]:checked');
			var fr = form.querySelector('input[name="frequency"]:checked');
			data.frequency = fr ? fr.value : '';
			['company', 'role', 'property_type', 'property_count', 'timeline', 'pain'].forEach(function (n) { data[n] = val(n); });
			data.coi = form.querySelector('input[name="coi"]:checked') ? 1 : 0;
			data.docs = form.querySelector('input[name="docs"]:checked') ? 1 : 0;
		} else {
			data.services = checked('input[name="services[]"]:checked');
			data.addons = checked('input[name="addons[]"]:checked');
			data.unusual_shape = unusualShape() ? 1 : 0;
			// Only the answers for the services chosen are sent (a customer may go back and untick a service).
			var sv = data.services, hs = function (k) { return sv.indexOf(k) > -1; };
			['stories', 'home_size', 'siding'].forEach(function (n) { data[n] = (hs('house') || hs('roof')) ? picked(n) : ''; });
			data.driveway_size = hs('driveway') ? picked('driveway_size') : '';
			data.patio_size = hs('patio') ? picked('patio_size') : '';
			data.home_note = val('home_note');
			data.record_confirm = val('record_confirm');
		}
		KEYS.forEach(function (k) { data[k] = stored(k); });
		// The Analytics visitor ids are saved with the quote only when the owner opted in to Analytics and the visitor sends no privacy signal.
		if (gaOn && !privacySignal()) {
			data.ga_client_id = gaClientId();
			data.ga_session_cookie = cookie(/(?:^|; )_ga_[A-Z0-9]+=([^;]*)/);
		}
		data.landing_url = stored('landing') || window.location.href.split('#')[0]; // The page the visit started on, when the page script saw it.
		data.referrer = stored('ref') || (document.referrer && document.referrer.indexOf(window.location.origin) !== 0 ? document.referrer : '');

		submitBtn.disabled = true;
		uploadPhoto(commercial)
			.then(function (ph) {
				if (ph) { data.photo_id = ph.id; data.photo_key = ph.key; }
				return fetch(CFG.rest, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify(data)
				});
			})
			.then(function (r) { return r.json().then(function (j) { return { ok: r.ok, body: j }; }); })
			.then(function (res) {
				if (!res.ok) { throw new Error(res.body && res.body.message ? res.body.message : 'Please check the form and try again.'); }
				showResult(res.body);
				if (res.body.message) {
					var params = { customer_type: res.body.ctype || 'residential', priced: res.body.low ? 'yes' : 'no' };
					if (res.body.low) { params.value = (res.body.low + res.body.high) / 2; params.currency = 'USD'; }
					sent = true;
					track('lead_captured', params);
				}
			})
			.catch(function (err) { message('contact', err.message); })
			.then(function () { submitBtn.disabled = false; });
	}

	// The customer's photo goes up just before the request (one photo, checked again on the site). A failed upload stops the send,
	// with a message, so the customer can try again or remove the photo.
	// Phone photos are often 3 to 6 MB, more than many hosts accept. Large photos are scaled to 2000 px on the long side
	// (JPEG) in the browser first; if the browser cannot, the original is sent and the site checks it.
	function shrink(file) {
		var MAX = 2000;
		if (!file || file.size < 1500000 || typeof createImageBitmap !== 'function' || !document.createElement('canvas').toBlob) { return Promise.resolve(file); }
		return createImageBitmap(file).then(function (bmp) {
			var s = Math.min(1, MAX / Math.max(bmp.width, bmp.height));
			var c = document.createElement('canvas');
			c.width = Math.round(bmp.width * s); c.height = Math.round(bmp.height * s);
			c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
			return new Promise(function (res) {
				c.toBlob(function (b) { res(b && b.size < file.size ? new File([b], 'photo.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.85);
			});
		}).catch(function () { return file; });
	}

	function uploadPhoto(commercial) {
		var ph = form.elements.home_photo;
		if (commercial || !CFG.photo || !ph || !ph.files || !ph.files[0] || typeof FormData !== 'function') { return Promise.resolve(null); }
		return shrink(ph.files[0]).then(function (file) {
			var fd = new FormData();
			fd.append('photo', file, file.name || 'photo.jpg');
			return fetch(CFG.photo, { method: 'POST', body: fd });
		})
			.then(function (r) { return r.json().then(function (j) { return { ok: r.ok, body: j }; }); })
			.then(function (res) {
				if (!res.ok || !res.body || !res.body.id) { throw new Error(res.body && res.body.message ? res.body.message : 'The photo could not be added. Remove it and try again.'); }
				return { id: res.body.id, key: res.body.key };
			});
	}

	/* ---- Premium: property record. The site looks the address up (never the browser) and the homeowner confirms or edits. ---- */
	var looked = '';
	function setPick(name, value) {
		var r = form.querySelector('input[name="' + name + '"][value="' + value + '"]');
		if (r) { r.checked = true; syncCards(r); }
	}
	function lookupHome() {
		var box = form.querySelector('.pwiz-record');
		var addr = val('address').trim();
		if (!CFG.home || !box || !addr || looked === addr || typeof fetch !== 'function') { return; }
		looked = addr;
		box.hidden = true;
		box.textContent = '';
		fetch(CFG.home + (CFG.home.indexOf('?') < 0 ? '?' : '&') + 'address=' + encodeURIComponent(addr), { credentials: 'omit' })
			.then(function (r) { return r.ok ? r.json() : null; })
			.then(function (d) {
				if (!d || !d.found || !d.text || looked !== addr || cur !== 'home') { return; } // No match: the cards work as usual.
				if (d.stories && !picked('stories')) { setPick('stories', d.stories); }
				if (d.siding && !picked('siding')) { setPick('siding', d.siding); }
				if (d.home_size && !picked('home_size')) { setPick('home_size', d.home_size); }
				var q = document.createElement('p');
				q.className = 'pwiz-record-q';
				q.textContent = d.text;
				var yes = document.createElement('button');
				yes.type = 'button';
				yes.className = 'pwiz-record-yes';
				yes.textContent = 'Yes, that\'s right';
				var no = document.createElement('button');
				no.type = 'button';
				no.className = 'pwiz-record-no';
				no.textContent = 'No, let me change it';
				yes.addEventListener('click', function () {
					form.elements.record_confirm.value = 'yes';
					// 0.5.7: when the record answered everything on this screen, "Yes" moves straight on (no extra Next tap).
					if (cur === 'home' && !checks.home()) { box.textContent = 'Thanks. We have your home details.'; next(); return; }
					box.textContent = 'Thanks. Answer any questions left below.';
				});
				no.addEventListener('click', function () {
					form.elements.record_confirm.value = 'edited';
					box.hidden = true;
					var first = steps.home.querySelector('fieldset:not([hidden]) input');
					if (first) { first.focus(); }
				});
				var row = document.createElement('div');
				row.className = 'pwiz-record-btns';
				row.appendChild(yes);
				row.appendChild(no);
				box.appendChild(q);
				box.appendChild(row);
				box.hidden = false;
			})
			.catch(function () { /* Any failure: the cards work as usual. */ });
	}

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var f = flow();
		if (cur !== 'contact') { next(); } else { submit(); }
	});

	form.querySelector('.pwiz-again').addEventListener('click', function () {
		form.reset();
		Array.prototype.forEach.call(form.querySelectorAll('.pwiz-card'), function (c) { c.classList.remove('is-checked'); });
		var rec = form.querySelector('.pwiz-record');
		if (rec) { rec.hidden = true; rec.textContent = ''; }
		looked = '';
		Array.prototype.forEach.call(form.querySelectorAll('input[type="radio"]:checked'), syncCards);
		started = false; sent = false; abandoned = false; pinged = {}; sid = randomId();
		try { sessionStorage.setItem('pwiz_sid', sid); } catch (e) {}
		applyType();
		show('address', true);
	});

	// quote_abandon: the visitor started the form and left (closed the tab, went to another page or app) before sending.
	// Sent once, with the last step reached. Uses the beacon transport so the event survives the page closing.
	function abandon() {
		if (!started || sent || abandoned || cur === 'result') { return; }
		abandoned = true;
		var f = flow();
		track('quote_abandon', { last_step_name: cur, step_number: f.indexOf(cur) + 1, customer_type: ctypeNow(), total_steps: f.length, transport_type: 'beacon' });
	}
	window.addEventListener('pagehide', abandon);
	document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') { abandon(); } });

	// Count a visit once the form is actually in view.
	if ('IntersectionObserver' in window) {
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (en) { if (en.isIntersecting) { ping('view'); io.disconnect(); } });
		}, { threshold: 0.4 });
		io.observe(form);
	} else {
		ping('view');
	}

	applyType();
	/* ---- Address suggestions: a combobox under the address box. The browser asks this site, never the search service. ---- */
	function initSuggest() {
		var cfg = CFG.suggest;
		var input = form.elements.address;
		if (!cfg || !cfg.url || !input || typeof fetch !== 'function') { return; }
		var field = input.closest('.pwiz-field') || input.parentNode;
		var uid = 'pwiz-sg-' + Math.random().toString(36).slice(2, 8);
		field.classList.add('pwiz-sg-field');
		var pop = document.createElement('div'); // Holds the list and, under it, the credit. The credit must not be inside the listbox: a listbox may contain only options.
		pop.className = 'pwiz-sg-pop';
		pop.hidden = true;
		var creditEl = document.createElement('p');
		creditEl.className = 'pwiz-sg-credit';
		var list = document.createElement('ul');
		list.className = 'pwiz-sg-list';
		list.id = uid;
		list.setAttribute('role', 'listbox');
		list.setAttribute('aria-label', 'Address suggestions');
		list.hidden = true;
		var status = document.createElement('p');
		status.className = 'pwiz-sg-status';
		status.setAttribute('role', 'status');
		status.setAttribute('aria-live', 'polite');
		pop.appendChild(list);
		pop.appendChild(creditEl);
		field.appendChild(pop);
		field.appendChild(status);
		input.setAttribute('role', 'combobox');
		input.setAttribute('aria-autocomplete', 'list');
		input.setAttribute('aria-expanded', 'false');
		input.setAttribute('aria-controls', uid);
		var items = [];
		var active = -1;
		var timer = null;
		var ctrl = null;
		var seq = 0;
		var chosen = '';

		function opts() { return list.querySelectorAll('[role="option"]'); }
		function close() {
			pop.hidden = true;
			list.hidden = true;
			input.setAttribute('aria-expanded', 'false');
			input.removeAttribute('aria-activedescendant');
			active = -1;
		}
		function setActive(i) {
			var o = opts();
			Array.prototype.forEach.call(o, function (el, n) { el.setAttribute('aria-selected', n === i ? 'true' : 'false'); });
			active = i;
			if (i >= 0 && o[i]) {
				input.setAttribute('aria-activedescendant', o[i].id);
				if (o[i].scrollIntoView) { o[i].scrollIntoView({ block: 'nearest' }); }
			} else {
				input.removeAttribute('aria-activedescendant');
			}
		}
		function credit(parts) {
			var li = creditEl;
			li.textContent = '';
			(parts || []).forEach(function (p) {
				if (!p || !p[0]) { return; }
				if (p[1] && /^https:\/\//.test(p[1])) {
					var a = document.createElement('a');
					a.href = p[1];
					a.target = '_blank';
					a.rel = 'noopener noreferrer';
					a.textContent = p[0];
					li.appendChild(a);
				} else {
					li.appendChild(document.createTextNode(p[0]));
				}
			});
			return li;
		}
		function render(data) {
			items = (data && data.items ? data.items : []).filter(function (x) { return typeof x === 'string' && x; });
			list.textContent = '';
			if (!items.length) { close(); status.textContent = ''; return; }
			items.forEach(function (label, i) {
				var li = document.createElement('li');
				li.id = uid + '-' + i;
				li.setAttribute('role', 'option');
				li.setAttribute('aria-selected', 'false');
				li.setAttribute('data-i', String(i));
				li.textContent = label;
				list.appendChild(li);
			});
			credit(data.credit);
			pop.style.top = (input.offsetTop + input.offsetHeight + 4) + 'px';
			pop.hidden = false;
			list.hidden = false;
			active = -1;
			input.setAttribute('aria-expanded', 'true');
			status.textContent = items.length + (items.length === 1 ? ' address suggestion' : ' address suggestions') + '. Use the up and down arrow keys to choose one.';
		}
		function choose(i) {
			if (!items[i]) { return; }
			input.value = items[i];
			chosen = input.value;
			close();
			status.textContent = 'Address chosen.';
			message('address', '');
		}
		function ask(q) {
			var mine = ++seq;
			if (ctrl && ctrl.abort) { try { ctrl.abort(); } catch (e) {} }
			ctrl = typeof AbortController === 'function' ? new AbortController() : null;
			fetch(cfg.url + (cfg.url.indexOf('?') < 0 ? '?' : '&') + 'q=' + encodeURIComponent(q), { credentials: 'omit', signal: ctrl ? ctrl.signal : undefined })
				.then(function (r) { return r.ok ? r.json() : null; })
				.then(function (d) { if (mine === seq && d) { render(d); } })
				.catch(function () { /* No suggestions is fine: the person can just keep typing. */ });
		}
		input.addEventListener('input', function () {
			clearTimeout(timer);
			var v = input.value.trim();
			if (input.value === chosen || v.length < 3) { seq++; close(); status.textContent = ''; return; }
			chosen = '';
			timer = setTimeout(function () { ask(v); }, 250);
		});
		input.addEventListener('keydown', function (e) {
			var n = opts().length;
			if (e.key === 'ArrowDown') {
				if (!list.hidden && n) { e.preventDefault(); setActive(active + 1 >= n ? 0 : active + 1); }
			} else if (e.key === 'ArrowUp') {
				if (!list.hidden && n) { e.preventDefault(); setActive(active <= 0 ? n - 1 : active - 1); }
			} else if (e.key === 'Enter') {
				if (!list.hidden && active >= 0) { e.preventDefault(); choose(active); }
			} else if (e.key === 'Escape') {
				if (!list.hidden) { e.preventDefault(); close(); }
			}
		});
		input.addEventListener('blur', function () { setTimeout(close, 150); });
		list.addEventListener('mousedown', function (e) { e.preventDefault(); }); // Keep the focus in the box so tapping a suggestion does not close the list first.
		list.addEventListener('click', function (e) {
			var li = e.target.closest ? e.target.closest('[role="option"]') : null;
			if (li) { choose(parseInt(li.getAttribute('data-i'), 10)); }
		});
	}

	initSuggest();
	show('address', false);
})();
