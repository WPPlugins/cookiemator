document.addEventListener('DOMContentLoaded', function() {
	const OPTION_NAME = RAMGONCookieConsentAdmin.optionName;
	const tabs        = document.querySelectorAll('#rgcookies-tabs .nav-tab');
	const contents    = document.querySelectorAll('.rgcookies-tab-content');
	const form        = document.getElementById('rgcookies-settings-form');
	const STORAGE_KEY = 'rgcookies_active_admin_tab';

	function activateTab(hash) {
		if (!hash || !hash.startsWith('#tab-')) return;
		const target = document.querySelector(hash);
		if (!target) return;
		tabs.forEach(t => t.classList.toggle('nav-tab-active', t.getAttribute('href') === hash));
		contents.forEach(c => c.style.display = ('#' + c.id === hash) ? 'block' : 'none');
		try {
			sessionStorage.setItem(STORAGE_KEY, hash);
		} catch(e) {}
		if (form) {
			const refInput = form.querySelector('input[name="_wp_http_referer"]');
			if (refInput) {
				refInput.value = refInput.value.split('#')[0];
			}
		}
	}

	let initialHash = window.location.hash;
	if (initialHash && initialHash.startsWith('#tab-')) {
		history.replaceState(null, null, window.location.pathname + window.location.search);
		window.scrollTo(0, 0);
	} else {
		try {
			initialHash = sessionStorage.getItem(STORAGE_KEY) || '#tab-design';
		} catch(e) {
			initialHash = '#tab-design';
		}
	}
	if (initialHash) {
		activateTab(initialHash);
	}

	tabs.forEach(tab => {
		tab.addEventListener('click', function(e) {
			e.preventDefault();
			const hash = this.getAttribute('href');
			activateTab(hash);
		});
	});

	document.querySelectorAll('.rgcookies-copy-btn').forEach(btn => {
		btn.addEventListener('click', function() {
			const targetId = this.getAttribute('data-copy-target');
			const el = document.getElementById(targetId);
			if (!el) return;
			navigator.clipboard.writeText(el.textContent).then(() => {
				const original = this.textContent;
				this.textContent = '✅ ¡Copiado!';
				setTimeout(() => { this.textContent = original; }, 1800);
			});
		});
	});

	const uploadBtn = document.getElementById('rgcookies_upload_logo_btn');
	const logoInput = document.getElementById('rgcookies_custom_logo_url');
	if (uploadBtn && typeof wp !== 'undefined' && wp.media) {
		uploadBtn.addEventListener('click', function(e) {
			e.preventDefault();
			const frame = wp.media({ title: 'Seleccionar Logo del Banner', multiple: false });
			frame.on('select', function() {
				const attachment = frame.state().get('selection').first().toJSON();
				logoInput.value = attachment.url;
			});
			frame.open();
		});
	}

	const cookiesTbody = document.getElementById('rgcookies-cookies-tbody');
	const addCookieBtn = document.getElementById('rgcookies-add-cookie-btn');

	function escapeAttr(str) {
		return String(str || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
	}

	function createCookieRowHtml(index, item) {
		const cat = item.category || 'necessary';
		const origin = item.origin || 'manual';
		const badgeBg = origin === 'manual' ? '#dbeafe' : '#f1f5f9';
		const badgeColor = origin === 'manual' ? '#1e40af' : '#475569';
		const badgeText = origin === 'manual' ? 'Manual' : 'Auto';

		return `<tr class="rgcookies-cookie-row">
			<td>
				<input type="text" name="${OPTION_NAME}[scanned_cookies][${index}][name]" value="${escapeAttr(item.name)}" placeholder="Ej: _ga" required>
				<input type="hidden" name="${OPTION_NAME}[scanned_cookies][${index}][origin]" value="${escapeAttr(origin)}">
			</td>
			<td>
				<select name="${OPTION_NAME}[scanned_cookies][${index}][category]">
					<option value="necessary" ${cat === 'necessary' ? 'selected' : ''}>Necesarias</option>
					<option value="preferences" ${cat === 'preferences' ? 'selected' : ''}>Preferencias</option>
					<option value="analytics" ${cat === 'analytics' ? 'selected' : ''}>Estadísticas</option>
					<option value="marketing" ${cat === 'marketing' ? 'selected' : ''}>Marketing</option>
				</select>
			</td>
			<td><input type="text" name="${OPTION_NAME}[scanned_cookies][${index}][provider]" value="${escapeAttr(item.provider)}" placeholder="Ej: Google / Propia"></td>
			<td><input type="text" name="${OPTION_NAME}[scanned_cookies][${index}][desc]" value="${escapeAttr(item.desc)}" placeholder="Explica para qué sirve esta cookie..."></td>
			<td><input type="text" name="${OPTION_NAME}[scanned_cookies][${index}][duration]" value="${escapeAttr(item.duration || '1 año')}" placeholder="Ej: 1 año / Sesión"></td>
			<td><input type="text" name="${OPTION_NAME}[scanned_cookies][${index}][type]" value="${escapeAttr(item.type || 'HTTP Cookie')}" placeholder="HTTP Cookie"></td>
			<td style="text-align:center;">
				<span class="rgcookies-origin-badge" style="display:inline-block;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:600;background:${badgeBg};color:${badgeColor};">${badgeText}</span>
			</td>
			<td style="text-align:center;">
				<button type="button" class="button rgcookies-remove-cookie-row" title="Eliminar esta cookie" style="color:#dc2626;border-color:#fca5a5;background:#fef2f2;">✕</button>
			</td>
		</tr>`;
	}

	function reindexCookieRows() {
		if (!cookiesTbody) return;
		const rows = cookiesTbody.querySelectorAll('tr.rgcookies-cookie-row');
		rows.forEach((row, idx) => {
			row.querySelectorAll('input, select').forEach(field => {
				const nameAttr = field.getAttribute('name');
				if (nameAttr) {
					field.setAttribute('name', nameAttr.replace(/\[scanned_cookies\]\[\d+\]/, `[scanned_cookies][${idx}]`));
				}
			});
		});
	}

	if (addCookieBtn && cookiesTbody) {
		addCookieBtn.addEventListener('click', function() {
			const newIndex = cookiesTbody.querySelectorAll('tr.rgcookies-cookie-row').length;
			const defaultHost = window.location.hostname;
			cookiesTbody.insertAdjacentHTML('beforeend', createCookieRowHtml(newIndex, {
				name: '',
				category: 'necessary',
				provider: defaultHost,
				desc: '',
				duration: '1 año',
				type: 'HTTP Cookie',
				origin: 'manual'
			}));
			const lastRowInput = cookiesTbody.querySelector('tr.rgcookies-cookie-row:last-child input');
			if (lastRowInput) lastRowInput.focus();
		});

		cookiesTbody.addEventListener('click', function(e) {
			const removeBtn = e.target.closest('.rgcookies-remove-cookie-row');
			if (removeBtn) {
				const row = removeBtn.closest('tr.rgcookies-cookie-row');
				if (row) {
					row.remove();
					reindexCookieRows();
				}
			}
		});

		cookiesTbody.addEventListener('input', function(e) {
			const row = e.target.closest('tr.rgcookies-cookie-row');
			if (!row) return;
			const originInput = row.querySelector('input[name$="[origin]"]');
			const badge = row.querySelector('.rgcookies-origin-badge');
			if (originInput && originInput.value !== 'manual') {
				originInput.value = 'manual';
				if (badge) {
					badge.textContent = 'Manual';
					badge.style.background = '#dbeafe';
					badge.style.color = '#1e40af';
				}
			}
		});
	}

	const scanBtn = document.getElementById('rgcookies-scan-btn');
	const scanStatus = document.getElementById('rgcookies-scan-status');
	const scanResults = document.getElementById('rgcookies-scan-results');
	const lastScanLabel = document.getElementById('rgcookies-last-scan-label');

	function collectCurrentTableCookies() {
		const list = [];
		if (!cookiesTbody) return list;
		cookiesTbody.querySelectorAll('tr.rgcookies-cookie-row').forEach(row => {
			const inputs = row.querySelectorAll('input, select');
			const item = {};
			inputs.forEach(el => {
				const m = el.name.match(/\[([a-z_]+)\]$/);
				if (m) item[m[1]] = el.value.trim();
			});
			if (item.name) {
				if (!item.origin) item.origin = 'manual';
				list.push(item);
			}
		});
		return list;
	}

	if (scanBtn) {
		scanBtn.addEventListener('click', async function() {
			if (!scanStatus) return;
			scanBtn.disabled = true;
			scanStatus.style.color = '#334155';
			scanStatus.textContent = '🔎 Obteniendo mapa completo de páginas, entradas y productos...';

			const ajaxEndpoint = (typeof RAMGONCookieConsentAdmin !== 'undefined' && RAMGONCookieConsentAdmin.ajaxUrl)
				? RAMGONCookieConsentAdmin.ajaxUrl
				: (typeof window.ajaxurl !== 'undefined' ? window.ajaxurl : '/wp-admin/admin-ajax.php');

			function parseCookieString(cookieStr, targetMap) {
				if (!cookieStr) return;
				cookieStr.split(';').forEach(pair => {
					const parts = pair.trim().split('=');
					const name = parts[0] ? parts[0].trim() : '';
					if (name) targetMap[name] = '1';
				});
			}

			// Sonda real en navegador mediante iframe oculto: ejecuta GTM, scripts retrasados y lee Storage + Network
			function probeUrlWithIframe(url, collectedCookies, collectedSigs, collectedStorage) {
				return new Promise((resolve) => {
					const sep = url.indexOf('?') > -1 ? '&' : '?';
					const probeUrl = url + sep + 'rgcookies_probe=1&_nonce=' + encodeURIComponent(RAMGONCookieConsentAdmin.scanNonce);

					const iframe = document.createElement('iframe');
					iframe.style.cssText = 'position:fixed;width:1px;height:1px;left:-9999px;top:-9999px;opacity:0;pointer-events:none;border:0;';
					iframe.setAttribute('aria-hidden', 'true');
					iframe.setAttribute('tabindex', '-1');

					let settled = false;
					const cleanupAndFinish = () => {
						if (settled) return;
						settled = true;
						try {
							const win = iframe.contentWindow;
							const doc = iframe.contentDocument || (win && win.document);

							if (doc) {
								parseCookieString(doc.cookie, collectedCookies);
								const htmlLower = (doc.documentElement ? doc.documentElement.innerHTML : '').toLowerCase();
								const sigPatterns = [
									'googletagmanager.com', 'google-analytics.com', 'gtag(', 'googleadservices.com',
									'googlesyndication.com', 'connect.facebook.net', 'fbevents', 'fbq(',
									'clarity.ms', 'static.hotjar.com', 'analytics.tiktok.com', 'snap.licdn.com',
									'youtube.com/embed', 'youtube-nocookie.com', 'youtu.be', 'player.vimeo.com',
									'google.com/maps', 'maps.google', 'recaptcha', 'stripe.com',
									'js.hs-scripts.com', 'hubspot.com', 'sibautomation.com', 'brevo.com',
									'tracker.metricool.com', 'calendly.com', 'tawk.to', 'crisp.chat', 'intercom.io'
								];
								sigPatterns.forEach(pat => {
									if (htmlLower.indexOf(pat) !== -1) {
										collectedSigs.add(pat);
									}
								});
							}

							if (win && win.performance && typeof win.performance.getEntriesByType === 'function') {
								const resources = win.performance.getEntriesByType('resource');
								resources.forEach(res => {
									if (res && res.name) {
										collectedSigs.add(res.name.toLowerCase());
									}
								});
							}

							if (win && win.localStorage) {
								for (let k = 0; k < win.localStorage.length; k++) {
									const lsKey = win.localStorage.key(k);
									if (lsKey) {
										collectedStorage.push({ name: lsKey, type: 'Local Storage' });
									}
								}
							}

							if (win && win.sessionStorage) {
								for (let k = 0; k < win.sessionStorage.length; k++) {
									const ssKey = win.sessionStorage.key(k);
									if (ssKey) {
										collectedStorage.push({ name: ssKey, type: 'Session Storage' });
									}
								}
							}
						} catch (err) {}

						parseCookieString(document.cookie, collectedCookies);
						if (iframe.parentNode) {
							iframe.parentNode.removeChild(iframe);
						}
						resolve();
					};

					const hardTimeout = setTimeout(cleanupAndFinish, 6500);

					iframe.onload = function() {
						try {
							const win = iframe.contentWindow;
							if (win) {
								['mousemove', 'scroll', 'touchstart', 'keydown'].forEach(evtName => {
									win.dispatchEvent(new Event(evtName, { bubbles: true }));
								});
							}
						} catch (e) {}
						setTimeout(() => {
							clearTimeout(hardTimeout);
							cleanupAndFinish();
						}, 2600);
					};

					iframe.onerror = function() {
						clearTimeout(hardTimeout);
						cleanupAndFinish();
					};

					iframe.src = probeUrl;
					document.body.appendChild(iframe);
				});
			}

			async function probeUrlFetch(url, collectedCookies, collectedSigs) {
				const sep = url.indexOf('?') > -1 ? '&' : '?';
				const targetUrl = url + sep + 'rgcookies_scan=1';
				try {
					const resp = await fetch(targetUrl, { credentials: 'same-origin', cache: 'no-store' });
					if (resp.ok) {
						const htmlText = (await resp.text()).toLowerCase();
						const sigPatterns = [
							'googletagmanager.com', 'google-analytics.com', 'gtag(', 'googleadservices.com',
							'googlesyndication.com', 'connect.facebook.net', 'fbevents', 'fbq(',
							'clarity.ms', 'static.hotjar.com', 'analytics.tiktok.com', 'snap.licdn.com',
							'youtube.com/embed', 'youtube-nocookie.com', 'youtu.be', 'player.vimeo.com',
							'google.com/maps', 'maps.google', 'recaptcha', 'stripe.com',
							'js.hs-scripts.com', 'hubspot.com', 'sibautomation.com', 'brevo.com',
							'tracker.metricool.com', 'calendly.com', 'tawk.to', 'crisp.chat', 'intercom.io'
						];
						sigPatterns.forEach(pat => {
							if (htmlText.indexOf(pat) !== -1) {
								collectedSigs.add(pat);
							}
						});
					}
				} catch (e) {}
				parseCookieString(document.cookie, collectedCookies);
			}

			const manualCookies = collectCurrentTableCookies();
			const collectedCookies = {};
			parseCookieString(document.cookie, collectedCookies);
			const collectedSigs = new Set();
			const collectedStorage = [];

			try {
				const urlFormData = new FormData();
				urlFormData.append('action', 'rgcookies_get_scan_urls');
				urlFormData.append('nonce', RAMGONCookieConsentAdmin.scanNonce);

				let urls = [window.location.origin + '/'];
				try {
					const urlResp = await fetch(ajaxEndpoint, {
						method: 'POST',
						body: urlFormData,
						credentials: 'same-origin'
					});
					if (urlResp.ok) {
						const urlJson = await urlResp.json();
						if (urlJson && urlJson.success && Array.isArray(urlJson.data.urls) && urlJson.data.urls.length > 0) {
							urls = urlJson.data.urls;
						}
					}
				} catch (e) {}

				const liveProbeCount = Math.min(4, urls.length);
				for (let p = 0; p < liveProbeCount; p++) {
					scanStatus.style.color = '#0284c7';
					scanStatus.textContent = `🧪 Ejecutando sonda real en navegador (JS/GTM/Storage) en página ${p + 1} de ${liveProbeCount}...`;
					await probeUrlWithIframe(urls[p], collectedCookies, collectedSigs, collectedStorage);
				}

				const totalUrls = urls.length;
				const batchSize = 5;
				let lastResponseData = null;

				for (let i = 0; i < totalUrls; i += batchSize) {
					const batch = urls.slice(i, i + batchSize);
					const currentEnd = Math.min(i + batchSize, totalUrls);
					scanStatus.style.color = '#0284c7';
					scanStatus.textContent = `🔍 Escaneo profundo en curso: analizando páginas ${i + 1} a ${currentEnd} de ${totalUrls}...`;

					await Promise.all(batch.map(u => probeUrlFetch(u, collectedCookies, collectedSigs)));

					const batchFormData = new FormData();
					batchFormData.append('action', 'rgcookies_run_scanner');
					batchFormData.append('nonce', RAMGONCookieConsentAdmin.scanNonce);
					batchFormData.append('scan_urls', JSON.stringify(batch));
					batchFormData.append('browser_cookies', JSON.stringify(collectedCookies));
					batchFormData.append('client_html_sigs', JSON.stringify(Array.from(collectedSigs)));
					batchFormData.append('client_storage', JSON.stringify(collectedStorage));
					batchFormData.append('existing_cookies', JSON.stringify(manualCookies));
					batchFormData.append('merge_previous', i > 0 ? '1' : '0');

					const batchResp = await fetch(ajaxEndpoint, {
						method: 'POST',
						body: batchFormData,
						credentials: 'same-origin'
					});

					if (batchResp.ok) {
						const batchJson = await batchResp.json();
						if (batchJson && batchJson.success && batchJson.data) {
							lastResponseData = batchJson.data;
						}
					}
				}

				if (lastResponseData) {
					scanStatus.style.color = '#16a34a';
					scanStatus.textContent = `✅ ¡Escaneo profundo completado! (${totalUrls} páginas analizadas y ${lastResponseData.cookies ? lastResponseData.cookies.length : 0} cookies/almacenamientos detectados).`;
					if (scanResults && lastResponseData.html) {
						scanResults.innerHTML = lastResponseData.html;
					}
					if (cookiesTbody && Array.isArray(lastResponseData.cookies)) {
						cookiesTbody.innerHTML = lastResponseData.cookies.map((c, idx) => createCookieRowHtml(idx, c)).join('');
					}
					if (lastScanLabel && lastResponseData.last_scan_time) {
						lastScanLabel.textContent = lastResponseData.last_scan_time;
					}
				} else {
					throw new Error('Respuesta vacía del servidor');
				}
			} catch (error) {
				scanStatus.style.color = '#dc2626';
				scanStatus.textContent = 'No se pudo completar el escaneo: ' + (error && error.message ? error.message : 'Error de red o permisos.');
			} finally {
				scanBtn.disabled = false;
			}
		});
	}
});
