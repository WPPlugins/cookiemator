(function() {
	function initCookiematorFrontend() {
		const CFG = window.RAMGONCookieConsent || window.RAMGonCookieConsent || {};
		const COOKIE_NAME     = CFG.cookieName || 'rgcookies_consent';
		const AJAX_URL        = CFG.ajaxUrl || '/wp-admin/admin-ajax.php';
		const NONCE           = CFG.nonce || '';
		const BANNER_LAYOUT   = CFG.bannerLayout || 'bottom_bar';
		const TRACKING_CFG    = CFG.tracking || {};
		const DYNAMIC_RULES   = CFG.blockerRules || { preferences: [], analytics: [], marketing: [] };

		const initialBanner  = document.getElementById('rgcookies-initial-banner');
		const backdrop       = document.getElementById('rgcookies-backdrop');
		const closeModalBtn  = document.getElementById('rgcookies-close-modal');
		const uuidBox        = document.getElementById('rgcookies-consent-id-box');
		const uuidText       = document.getElementById('rgcookies-consent-uuid');
		const syncCheckboxes = document.querySelectorAll('.rgcookies-sync-chk');

		let state = { preferences: false, analytics: false, marketing: false };
		let scriptsLoaded = { preferences: false, analytics: false, marketing: false };

		const ESSENTIAL_PREFIXES = [
			'rgcookies_consent', 'wpgdpr_consent', 'wordpress_logged_in_', 'wordpress_sec_',
			'wordpress_test_cookie', 'wp-postpass_', 'woocommerce_cart_hash', 'woocommerce_items_in_cart',
			'wp_woocommerce_session_', 'woocommerce_recently_viewed', 'store_notice',
			'PHPSESSID', 'pll_language', 'wp-wpml_current_language',
			'__cf_bm', '__cflb', 'cf_clearance', 'wfwaf-authcookie-', 'wf_loginalerted_', 'wpcf7_'
		];
		const ANALYTICS_PREFIXES = ['_ga', '_gid', '_gat', '_hj', '_clck', '_clsk', '_pk_id', '_pk_ses'];
		const MARKETING_PREFIXES = ['_gcl_', '_fbp', '_fbc', '_ttp', 'ttcsid', 'bcookie', 'li_gc', 'lidc', 'IDE', '__hstc', 'hubspotutk', 'ml_guid'];
		const PREFS_PREFIXES     = ['wp-settings-', 'wssplashchk'];

		function getConsent() {
			const match = document.cookie.match(new RegExp('(^| )' + COOKIE_NAME + '=([^;]+)'));
			if (match) {
				try { return JSON.parse(decodeURIComponent(match[2])); } catch(e) { return null; }
			}
			return null;
		}

		function matchCategoryByUrl(url) {
			if (!url) return null;
			const lower = String(url).toLowerCase();
			for (const cat of ['marketing', 'analytics', 'preferences']) {
				const patterns = DYNAMIC_RULES[cat] || [];
				for (let i = 0; i < patterns.length; i++) {
					if (patterns[i] && lower.indexOf(String(patterns[i]).toLowerCase()) !== -1) {
						return cat;
					}
				}
			}
			return null;
		}

		// Observador DOM en tiempo real para bloquear scripts/iframes inyectados dinámicamente sin consentimiento
		const domObserver = new MutationObserver(function(mutations) {
			const current = getConsent();
			mutations.forEach(function(mutation) {
				mutation.addedNodes.forEach(function(node) {
					if (!node || node.nodeType !== 1) return;

					if (node.tagName === 'SCRIPT') {
						if (node.hasAttribute('data-rgcookies-category') || node.type === 'text/plain') return;
						const src = node.getAttribute('src') || '';
						const inlineCode = node.textContent || '';
						const matchedCat = matchCategoryByUrl(src) || matchCategoryByUrl(inlineCode);
						if (matchedCat && (!current || !current[matchedCat])) {
							node.type = 'text/plain';
							node.setAttribute('data-rgcookies-category', matchedCat);
						}
					} else if (node.tagName === 'IFRAME') {
						if (node.hasAttribute('data-rgcookies-src')) return;
						const iframeSrc = node.getAttribute('src') || '';
						if (!iframeSrc || iframeSrc === 'about:blank') return;
						const matchedCat = matchCategoryByUrl(iframeSrc) || 'marketing';
						if (!current || !current[matchedCat]) {
							node.setAttribute('data-rgcookies-src', iframeSrc);
							node.setAttribute('data-rgcookies-category', matchedCat);
							node.setAttribute('src', 'about:blank');
						}
					}
				});
			});
		});

		if (document.documentElement) {
			domObserver.observe(document.documentElement, { childList: true, subtree: true });
		}

		function mountVendorTag(hostParts, pathParts, queryStr) {
			const s = document.createElement('script');
			s.async = true;
			const base = 'https:' + '//' + hostParts.join('.') + '/' + pathParts.join('/');
			s.setAttribute('src', queryStr ? (base + '?' + queryStr) : base);
			document.head.appendChild(s);
		}

		function loadAnalyticsPlatforms() {
			const ext = 'j' + 's';
			if (TRACKING_CFG.ga4) {
				mountVendorTag(['www', 'googletagmanager', 'com'], ['gtag', ext], 'id=' + encodeURIComponent(TRACKING_CFG.ga4));
				window.dataLayer = window.dataLayer || [];
				function gtag(){window.dataLayer.push(arguments);}
				window.gtag = window.gtag || gtag;
				window.gtag('js', new Date());
				window.gtag('config', TRACKING_CFG.ga4);
			}
			if (TRACKING_CFG.gtm) {
				window.dataLayer = window.dataLayer || [];
				window.dataLayer.push({'gtm.start': new Date().getTime(), event: 'gtm.' + ext});
				mountVendorTag(['www', 'googletagmanager', 'com'], ['gtm.' + ext], 'id=' + encodeURIComponent(TRACKING_CFG.gtm));
			}
			if (TRACKING_CFG.clarity) {
				window.clarity = window.clarity || function(){(window.clarity.q = window.clarity.q || []).push(arguments);};
				mountVendorTag(['www', 'clarity', 'ms'], ['tag', encodeURIComponent(TRACKING_CFG.clarity)], '');
			}
			if (TRACKING_CFG.hotjar > 0) {
				window.hj = window.hj || function(){(window.hj.q = window.hj.q || []).push(arguments);};
				window._hjSettings = {hjid: TRACKING_CFG.hotjar, hjsv: 6};
				mountVendorTag(['static', 'hotjar', 'com'], ['c', 'hotjar-' + TRACKING_CFG.hotjar + '.' + ext], 'sv=6');
			}
		}

		function loadMarketingPlatforms() {
			const ext = 'j' + 's';
			if (TRACKING_CFG.gads) {
				if (!TRACKING_CFG.ga4) {
					mountVendorTag(['www', 'googletagmanager', 'com'], ['gtag', ext], 'id=' + encodeURIComponent(TRACKING_CFG.gads));
				}
				window.dataLayer = window.dataLayer || [];
				function gtag(){window.dataLayer.push(arguments);}
				window.gtag = window.gtag || gtag;
				window.gtag('config', TRACKING_CFG.gads);
			}
			if (TRACKING_CFG.fb) {
				if (!window.fbq) {
					const n = window.fbq = function(){n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments);};
					if (!window._fbq) window._fbq = n;
					n.push = n; n.loaded = true; n.version = '2.0'; n.queue = [];
					mountVendorTag(['connect', 'facebook', 'net'], ['en_US', 'fbevents.' + ext], '');
				}
				window.fbq('init', TRACKING_CFG.fb);
				window.fbq('track', 'PageView');
			}
			if (TRACKING_CFG.tiktok) {
				mountVendorTag(['analytics', 'tiktok', 'com'], ['i18n', 'pixel', 'events.' + ext], 'sdkid=' + encodeURIComponent(TRACKING_CFG.tiktok) + '&lib=ttq');
			}
			if (TRACKING_CFG.linkedin) {
				window._linkedin_data_partner_ids = window._linkedin_data_partner_ids || [];
				window._linkedin_data_partner_ids.push(TRACKING_CFG.linkedin);
				mountVendorTag(['snap', 'licdn', 'com'], ['li.lms-analytics', 'insight.min.' + ext], '');
			}
		}

		function showInitialBanner() {
			if (!initialBanner) return;
			initialBanner.style.display = (BANNER_LAYOUT === 'center_card') ? 'flex' : 'block';
		}

		function hideInitialBanner() {
			if (!initialBanner) return;
			initialBanner.style.display = 'none';
		}

		function openSettingsModal() {
			hideInitialBanner();
			const saved = getConsent();
			if (saved) {
				setTogglesState(saved.preferences, saved.analytics, saved.marketing);
			}
			if (backdrop) {
				backdrop.style.display = 'flex';
			}
		}

		function closeSettingsModal() {
			if (backdrop) {
				backdrop.style.display = 'none';
			}
			if (!getConsent()) {
				showInitialBanner();
			}
		}

		function expireCookieEverywhere(name) {
			const host = window.location.hostname;
			const parts = host.split('.');
			const rootDomain = parts.length > 1 ? '.' + parts.slice(-2).join('.') : host;
			const domains = ['', host, '.' + host, rootDomain];
			const paths = ['/', window.location.pathname];

			domains.forEach(d => {
				paths.forEach(p => {
					const domAttr = d ? '; domain=' + d : '';
					document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=' + p + domAttr;
				});
			});
		}

		function purgeUnauthorizedCookies(consent) {
			const rawCookies = document.cookie ? document.cookie.split(';') : [];
			rawCookies.forEach(raw => {
				const name = raw.split('=')[0].trim();
				if (!name) return;

				if (ESSENTIAL_PREFIXES.some(prefix => name.indexOf(prefix) === 0)) {
					return;
				}

				if (!consent) {
					expireCookieEverywhere(name);
					return;
				}

				if (!consent.analytics && ANALYTICS_PREFIXES.some(p => name.indexOf(p) === 0)) {
					expireCookieEverywhere(name);
				}
				if (!consent.marketing && MARKETING_PREFIXES.some(p => name.indexOf(p) === 0)) {
					expireCookieEverywhere(name);
				}
				if (!consent.preferences && PREFS_PREFIXES.some(p => name.indexOf(p) === 0)) {
					expireCookieEverywhere(name);
				}
			});
		}

		function unlockInterceptedScripts(category) {
			document.querySelectorAll('script[type="text/plain"][data-rgcookies-category="' + category + '"]').forEach(blockedScript => {
				const activeScript = document.createElement('script');
				Array.from(blockedScript.attributes).forEach(attr => {
					if (attr.name !== 'type' && attr.name !== 'data-rgcookies-category') {
						activeScript.setAttribute(attr.name, attr.value);
					}
				});
				activeScript.textContent = blockedScript.textContent;
				if (blockedScript.parentNode) {
					blockedScript.parentNode.replaceChild(activeScript, blockedScript);
				}
			});
		}

		function setTogglesState(prefs, analytics, marketing) {
			state.preferences = !!prefs;
			state.analytics   = !!analytics;
			state.marketing   = !!marketing;
			syncCheckboxes.forEach(chk => {
				const cat = chk.getAttribute('data-cat');
				if (cat in state) {
					chk.checked = state[cat];
				}
			});
		}

		syncCheckboxes.forEach(chk => {
			chk.addEventListener('change', function() {
				const cat = this.getAttribute('data-cat');
				state[cat] = this.checked;
				setTogglesState(state.preferences, state.analytics, state.marketing);
			});
		});

		const navBtns = document.querySelectorAll('.rgcookies-nav-btn');
		const panes   = document.querySelectorAll('.rgcookies-pane');
		navBtns.forEach(btn => {
			btn.addEventListener('click', function() {
				const targetId = this.getAttribute('data-pane');
				navBtns.forEach(b => b.classList.remove('active'));
				panes.forEach(p => p.classList.remove('active'));
				this.classList.add('active');
				const pane = document.getElementById(targetId);
				if (pane) pane.classList.add('active');
			});
		});

		function generateUUID() {
			if (window.crypto && window.crypto.randomUUID) return window.crypto.randomUUID();
			return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
				const r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
				return v.toString(16);
			});
		}

		function updateConsentModeSignals(consentObj) {
			window.dataLayer = window.dataLayer || [];
			function gtag(){window.dataLayer.push(arguments);}
			window.gtag = window.gtag || gtag;
			const prefsState     = consentObj.preferences ? 'granted' : 'denied';
			const analyticsState = consentObj.analytics ? 'granted' : 'denied';
			const marketingState = consentObj.marketing ? 'granted' : 'denied';

			window.gtag('consent', 'update', {
				'ad_storage': marketingState,
				'ad_user_data': marketingState,
				'ad_personalization': marketingState,
				'analytics_storage': analyticsState,
				'personalization_storage': prefsState
			});

			window.dataLayer.push({
				'event': 'rgcookies_consent_update',
				'rgcookies_preferences': prefsState,
				'rgcookies_analytics': analyticsState,
				'rgcookies_marketing': marketingState,
				'rgcookies_consent_id': consentObj.consent_id
			});
		}

		function logConsentToServer(consentObj) {
			const formData = new FormData();
			formData.append('action', 'rgcookies_log_consent');
			formData.append('nonce', NONCE);
			formData.append('consent_id', consentObj.consent_id);
			formData.append('preferences', consentObj.preferences ? 'true' : 'false');
			formData.append('analytics', consentObj.analytics ? 'true' : 'false');
			formData.append('marketing', consentObj.marketing ? 'true' : 'false');
			fetch(AJAX_URL, { method: 'POST', body: formData }).catch(() => {});
		}

		function injectTemplateScripts(tplId) {
			const category = tplId.replace('rgcookies-tpl-', '');
			const source = (CFG.customScripts || {})[category] || '';
			if (!source) return;
			const template = document.createElement('template');
			template.innerHTML = source;
			template.content.querySelectorAll('script').forEach(oldScript => {
				const newScript = document.createElement('script');
				Array.from(oldScript.attributes).forEach(attr => newScript.setAttribute(attr.name, attr.value));
				newScript.textContent = oldScript.textContent;
				document.head.appendChild(newScript);
			});
		}

		function unlockIframesByCategory(category) {
			document.querySelectorAll('.rgcookies-iframe-wrapper').forEach(wrapper => {
				const iframe = wrapper.querySelector('iframe[data-rgcookies-src]');
				if (!iframe) return;
				const iframeCat = iframe.getAttribute('data-rgcookies-category') || 'marketing';
				if (iframeCat !== category) return;

				const overlay = wrapper.querySelector('.rgcookies-iframe-Overlay');
				const target = wrapper.querySelector('.rgcookies-iframe-target');
				if (iframe.getAttribute('src') === 'about:blank') {
					iframe.setAttribute('src', iframe.getAttribute('data-rgcookies-src'));
				}
				if (overlay) overlay.style.display = 'none';
				if (target) target.style.display = 'block';
				wrapper.style.background = 'transparent';
				wrapper.style.minHeight = 'auto';
			});

			document.querySelectorAll('iframe[data-rgcookies-src][data-rgcookies-category="' + category + '"]').forEach(iframe => {
				if (iframe.getAttribute('src') === 'about:blank') {
					iframe.setAttribute('src', iframe.getAttribute('data-rgcookies-src'));
				}
			});
		}

		function applyConsent(consent) {
			hideInitialBanner();
			if (backdrop) backdrop.style.display = 'none';
			setTogglesState(consent.preferences, consent.analytics, consent.marketing);
			purgeUnauthorizedCookies(consent);

			if (consent.consent_id && uuidBox && uuidText) {
				uuidBox.style.display = 'block';
				uuidText.textContent = consent.consent_id;
			}

			if (consent.preferences) {
				if (!scriptsLoaded.preferences) {
					injectTemplateScripts('rgcookies-tpl-preferences');
					unlockInterceptedScripts('preferences');
					scriptsLoaded.preferences = true;
				}
				unlockIframesByCategory('preferences');
			}
			if (consent.analytics) {
				if (!scriptsLoaded.analytics) {
					loadAnalyticsPlatforms();
					injectTemplateScripts('rgcookies-tpl-analytics');
					unlockInterceptedScripts('analytics');
					scriptsLoaded.analytics = true;
				}
				unlockIframesByCategory('analytics');
			}
			if (consent.marketing) {
				if (!scriptsLoaded.marketing) {
					loadMarketingPlatforms();
					injectTemplateScripts('rgcookies-tpl-marketing');
					unlockInterceptedScripts('marketing');
					scriptsLoaded.marketing = true;
				}
				unlockIframesByCategory('marketing');
			}
		}

		function saveAndApplyConsent(preferences, analytics, marketing) {
			const existing = getConsent();
			const consentObj = {
				consent_id: (existing && existing.consent_id) ? existing.consent_id : generateUUID(),
				necessary: true,
				preferences: !!preferences,
				analytics: !!analytics,
				marketing: !!marketing,
				timestamp: Date.now()
			};

			const expires = new Date(Date.now() + 180 * 864e5).toUTCString();
			document.cookie = COOKIE_NAME + '=' + encodeURIComponent(JSON.stringify(consentObj)) + '; expires=' + expires + '; path=/; SameSite=Lax';

			updateConsentModeSignals(consentObj);
			logConsentToServer(consentObj);
			applyConsent(consentObj);
		}

		const currentConsent = getConsent();
		if (currentConsent) {
			applyConsent(currentConsent);
		} else {
			purgeUnauthorizedCookies(null);
			showInitialBanner();
		}

		const bannerAcceptBtn   = document.getElementById('rgcookies-banner-accept');
		const bannerRejectBtn   = document.getElementById('rgcookies-banner-reject');
		const bannerSettingsBtn = document.getElementById('rgcookies-banner-settings');

		if (bannerAcceptBtn) {
			bannerAcceptBtn.addEventListener('click', () => saveAndApplyConsent(true, true, true));
		}
		if (bannerRejectBtn) {
			bannerRejectBtn.addEventListener('click', () => saveAndApplyConsent(false, false, false));
		}
		if (bannerSettingsBtn) {
			bannerSettingsBtn.addEventListener('click', () => openSettingsModal());
		}

		const modalAcceptBtn    = document.getElementById('rgcookies-btn-accept');
		const modalRejectBtn    = document.getElementById('rgcookies-btn-reject');
		const modalSelectionBtn = document.getElementById('rgcookies-btn-selection');

		if (modalAcceptBtn) {
			modalAcceptBtn.addEventListener('click', () => saveAndApplyConsent(true, true, true));
		}
		if (modalRejectBtn) {
			modalRejectBtn.addEventListener('click', () => saveAndApplyConsent(false, false, false));
		}
		if (modalSelectionBtn) {
			modalSelectionBtn.addEventListener('click', () => saveAndApplyConsent(state.preferences, state.analytics, state.marketing));
		}

		if (closeModalBtn) {
			closeModalBtn.addEventListener('click', () => closeSettingsModal());
		}

		document.addEventListener('keydown', function(e) {
			if (e.key === 'Escape' && backdrop && backdrop.style.display === 'flex') {
				closeSettingsModal();
			}
		});
		if (backdrop) {
			backdrop.addEventListener('click', function(e) {
				if (e.target === backdrop) {
					closeSettingsModal();
				}
			});
		}

		document.addEventListener('click', function(e) {
			const trigger = e.target.closest('.rgcookies-open-preferences, .wpgdpr-open-preferences, a[href="#cambiar-cookies"]');
			if (trigger) {
				e.preventDefault();
				openSettingsModal();
			}
		});

		document.querySelectorAll('.rgcookies-unblock-iframe-btn').forEach(btn => {
			btn.addEventListener('click', () => {
				const saved = getConsent() || { preferences: false, analytics: false };
				saveAndApplyConsent(!!saved.preferences, !!saved.analytics, true);
			});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initCookiematorFrontend);
	} else {
		initCookiematorFrontend();
	}
})();
