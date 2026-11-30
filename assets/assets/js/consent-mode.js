(function () {
	var config = window.RAMGonConsentMode || {};
	if (!config.enabled) return;
	window.dataLayer = window.dataLayer || [];
	function gtag(){ window.dataLayer.push(arguments); }
	window.gtag = window.gtag || gtag;
	var savedConsent = null;
	var match = document.cookie.match(/(^| )rgcookies_consent=([^;]+)/);
	if (match) { try { savedConsent = JSON.parse(decodeURIComponent(match[2])); } catch (e) {} }
	var prefs = savedConsent && savedConsent.preferences ? 'granted' : 'denied';
	var analytics = savedConsent && savedConsent.analytics ? 'granted' : 'denied';
	var marketing = savedConsent && savedConsent.marketing ? 'granted' : 'denied';
	gtag('consent', 'default', { ad_storage: marketing, ad_user_data: marketing, ad_personalization: marketing, analytics_storage: analytics, personalization_storage: prefs, functionality_storage: 'granted', security_storage: 'granted', wait_for_update: 500 });
	gtag('set', 'url_passthrough', !!config.urlPassthrough);
	gtag('set', 'ads_data_redaction', !!config.adsRedaction);
})();
