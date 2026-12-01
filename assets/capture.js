/*
 * WashProWizard: runs on public pages only when the site owner turned it on (WashProWizard > Settings).
 *
 * 1. "Remember ad click details across pages": keeps the utm_ values, gclid, landing page and referrer for this
 *    browser tab only (sessionStorage, no cookie), so they are saved with the quote request even if the visitor
 *    looks at other pages first. Nothing is sent anywhere by this part.
 * 2. "Count clicks on phone number links" (off by default): one click on a tel: link adds one call click to the
 *    Dashboard count on this same website. When the owner also ticked "Send form and call events to my Google
 *    Analytics" (off by default), a call_click event is added to the Google tag already on the site.
 *
 * Visitors whose browser sends Do Not Track or Global Privacy Control are never counted or tracked.
 * Settings come from PWIZ_CAPTURE: { capture, calls, ga, events }.
 */
(function () {
	var CFG = window.PWIZ_CAPTURE;
	if (!CFG) {
		return;
	}

	// Values arrive as text ("1" or "0"), so compare exactly: the text "0" would otherwise count as on.
	function on(value) {
		return value === '1' || value === 1 || value === true;
	}

	function privacySignal() {
		return navigator.doNotTrack === '1' || window.doNotTrack === '1' || navigator.globalPrivacyControl === true;
	}

	var store;
	try {
		store = window.sessionStorage;
	} catch (e) {
		return;
	}

	// 1. Campaign details for this visit.
	if (on(CFG.capture)) {
		try {
			var query = new URLSearchParams(window.location.search);
			var tagged = false;
			['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid'].forEach(function (name) {
				var value = query.get(name);
				if (value) {
					store.setItem('pwiz_' + name, value.slice(0, 200));
					tagged = true;
				}
			});
			if (tagged || !store.getItem('pwiz_landing')) {
				store.setItem('pwiz_landing', window.location.href.split('#')[0].slice(0, 500));
				var referrer = document.referrer;
				if (referrer && referrer.indexOf(window.location.origin) !== 0) {
					store.setItem('pwiz_ref', referrer.slice(0, 500));
				} else if (tagged) {
					store.removeItem('pwiz_ref');
				}
			}
		} catch (e) {}
	}

	// 2. Phone number clicks.
	if (!on(CFG.calls)) {
		return;
	}

	function visitId() {
		var id = store.getItem('pwiz_sid');
		if (!id) {
			var bytes = new Uint8Array(9);
			window.crypto.getRandomValues(bytes);
			id = Array.prototype.map.call(bytes, function (b) {
				return ('0' + b.toString(16)).slice(-2);
			}).join('');
			store.setItem('pwiz_sid', id);
		}
		return id;
	}

	document.addEventListener('click', function (event) {
		var link = event.target && event.target.closest ? event.target.closest('a[href^="tel:"]') : null;
		if (!link || privacySignal()) {
			return;
		}
		try {
			// Count it on this website's Dashboard (no personal data: a random id for this visit and the step name).
			fetch(CFG.events, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({ sid: visitId(), step: 'call', ctype: '' }),
				keepalive: true
			}).catch(function () {});

			// Only when the owner opted in: add call_click to the Google tag already on the page (gtag, else Tag Manager).
			if (on(CFG.ga)) {
				var params = {
					page_path: window.location.pathname,
					link_text: (link.textContent || '').trim().slice(0, 40),
					source: store.getItem('pwiz_utm_source') || '',
					medium: store.getItem('pwiz_utm_medium') || '',
					campaign: store.getItem('pwiz_utm_campaign') || ''
				};
				if (typeof window.gtag === 'function') {
					window.gtag('event', 'call_click', params);
				} else if (window.dataLayer) {
					window.dataLayer.push(Object.assign({ event: 'call_click' }, params));
				}
			}
		} catch (e) {}
	}, true);
})();
