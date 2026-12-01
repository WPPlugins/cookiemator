<?php
/**
 * Plugin Name: Cookiemator
 * Description: Gestión avanzada de cookies RGPD/AEPD en 2 capas con bloqueo preventivo, Consent Mode v2, escáner híbrido (automático/manual), tareas programadas WP-Cron y auditoría de consentimientos.
 * Version: 1.2.2
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: RaMGoN
 * Author URI: https://ramgon.es
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cookiemator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'RGCOOKIES_Consent_Manager' ) ) :

class RGCOOKIES_Consent_Manager {

	private $option_name   = 'rgcookies_settings';
	private $table_version = '1.0.1';

	public function __construct() {
		register_activation_hook( __FILE__, [ $this, 'activate_plugin' ] );
		register_deactivation_hook( __FILE__, [ $this, 'deactivate_plugin' ] );
		add_action( 'admin_init', [ $this, 'check_db_table' ] );

		// Intervalos personalizados para WP-Cron
		add_filter( 'cron_schedules', [ $this, 'add_custom_cron_intervals' ] );

		// Tarea programada (Cron) para escaneo automático periódico
		add_action( 'rgcookies_periodic_scan_cron_hook', [ $this, 'run_automated_background_scan' ] );

		// Administración
		add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ $this, 'add_plugin_action_links' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'admin_init', [ $this, 'handle_log_actions' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
		add_action( 'wp_ajax_rgcookies_run_scanner', [ $this, 'ajax_run_scanner' ] );
		add_action( 'wp_ajax_rgcookies_get_scan_urls', [ $this, 'ajax_get_scan_urls' ] );

		// AJAX Auditoría RGPD
		add_action( 'wp_ajax_rgcookies_log_consent', [ $this, 'ajax_log_consent' ] );
		add_action( 'wp_ajax_nopriv_rgcookies_log_consent', [ $this, 'ajax_log_consent' ] );

		// Bloqueo Preventivo en Servidor: Purga de cookies en PHP + Interceptor de scripts
		add_action( 'init', [ $this, 'server_side_cookie_guard' ], 1 );
		add_filter( 'script_loader_tag', [ $this, 'intercept_enqueued_scripts' ], 999, 3 );
		add_action( 'template_redirect', [ $this, 'start_html_blocker_buffer' ], 1 );

		// Frontend: Fuentes opcionales y Modo de Consentimiento (Prioridad 1 en <head>)
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_fonts' ] );
		

		// Frontend: Banner (1ª Capa) y Modal de Privacidad (2ª Capa)
		add_action( 'wp_footer', [ $this, 'render_cookie_banner' ], 5 );

		// Shortcodes para la página de Política de Cookies
		add_shortcode( 'rgcookies_settings', [ $this, 'shortcode_settings_link' ] );
		add_shortcode( 'rgcookies_link', [ $this, 'shortcode_settings_link' ] );
		add_shortcode( 'rgcookies_declaration', [ $this, 'shortcode_cookie_declaration' ] );
		add_shortcode( 'gdpr_cookie_settings', [ $this, 'shortcode_settings_link' ] );
		add_shortcode( 'gdpr_cookie_link', [ $this, 'shortcode_settings_link' ] );
		add_shortcode( 'gdpr_cookie_declaration', [ $this, 'shortcode_cookie_declaration' ] );

		// Bloqueador de Iframes en servidor
		add_filter( 'the_content', [ $this, 'filter_iframes_in_content' ], 99 );
		add_filter( 'embed_oembed_html', [ $this, 'filter_oembed_iframes' ], 99, 4 );
		add_filter( 'widget_text_content', [ $this, 'filter_iframes_in_content' ], 99 );
	}

	public function add_custom_cron_intervals( $schedules ) {
		if ( ! isset( $schedules['monthly'] ) ) {
			$schedules['monthly'] = [
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => 'Una vez al mes'
			];
		}
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = [
				'interval' => 7 * DAY_IN_SECONDS,
				'display'  => 'Una vez por semana'
			];
		}
		return $schedules;
	}

	public function enqueue_admin_assets( $hook ) {
		if ( false === strpos( (string) $hook, 'cookiemator' ) ) {
			return;
		}
		if ( function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_style( 'rgcookies-admin', plugin_dir_url( __FILE__ ) . 'assets/css/admin.css', [], '1.2.2' );
		wp_enqueue_script( 'rgcookies-admin', plugin_dir_url( __FILE__ ) . 'assets/js/admin.js', [], '1.2.2', true );
		wp_localize_script( 'rgcookies-admin', 'RAMGONCookieConsentAdmin', [
			'optionName' => $this->option_name,
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'scanNonce'  => wp_create_nonce( 'rgcookies_scan_nonce' ),
		] );
	}

	public function enqueue_frontend_fonts() {
		$settings = $this->get_settings();
		$custom_fonts = [ 'Inter', 'Roboto', 'Poppins', 'Montserrat' ];
		if ( in_array( $settings['font_family'], $custom_fonts, true ) ) {
			$font_slug = rawurlencode( $settings['font_family'] ) . ':wght@400;500;600;700';
			$font_url = add_query_arg( [ 'family' => $font_slug, 'display' => 'swap' ], 'https://fonts.googleapis.com/css2' );
			wp_enqueue_style( 'rgcookies-google-font', esc_url_raw( $font_url ), [], '1.0.2' );
		}
		wp_enqueue_style( 'rgcookies-frontend', plugin_dir_url( __FILE__ ) . 'assets/css/frontend.css', [], '1.2.2' );
		$font = in_array( $settings['font_family'], $custom_fonts, true ) ? $settings['font_family'] . ', system-ui, -apple-system, sans-serif' : 'inherit';
		$modal_width = 'compact' === $settings['banner_size'] ? '560px' : ( 'wide' === $settings['banner_size'] ? '900px' : '740px' );
		$logo_height = min( 100, max( 20, absint( $settings['logo_height'] ) ) );
		$banner_radius      = min( 60, max( 0, absint( $settings['banner_border_radius'] ) ) );
		$banner_btn_radius  = min( 60, max( 0, absint( $settings['banner_btn_border_radius'] ) ) );
		$modal_radius       = min( 60, max( 0, absint( $settings['modal_border_radius'] ) ) );
		$modal_btn_radius   = min( 60, max( 0, absint( $settings['modal_btn_border_radius'] ) ) );
		$border_width       = min( 10, max( 0, absint( $settings['border_width'] ) ) );
		$css_vars = ':root{--rcc-font-family:' . $font . ';--rcc-modal-width:' . $modal_width . ';--rcc-logo-height:' . $logo_height . 'px;--rcc-banner-radius:' . $banner_radius . 'px;--rcc-banner-btn-radius:' . $banner_btn_radius . 'px;--rcc-modal-radius:' . $modal_radius . 'px;--rcc-modal-btn-radius:' . $modal_btn_radius . 'px;--rcc-border-width:' . $border_width . 'px;';
		$css_map = [ 'banner_bg_color'=>'banner-bg', 'banner_text_color'=>'banner-text', 'border_color'=>'border-color', 'secondary_border_color'=>'secondary-border', 'tab_bg_color'=>'tab-bg', 'tab_text_color'=>'tab-text', 'tab_hover_bg_color'=>'tab-hover-bg', 'tab_hover_text_color'=>'tab-hover-text', 'tab_active_bg_color'=>'tab-active-bg', 'tab_active_text_color'=>'tab-active-text', 'tab_active_border_color'=>'tab-active-border', 'primary_color'=>'primary', 'primary_hover_color'=>'primary-hover', 'primary_text_color'=>'primary-text', 'secondary_bg_color'=>'secondary-bg', 'secondary_hover_color'=>'secondary-hover', 'secondary_text_color'=>'secondary-text', 'toggle_active_color'=>'toggle-active' ];
		foreach ( $css_map as $setting_key => $var_name ) {
			$color = sanitize_hex_color( $settings[ $setting_key ] );
			$css_vars .= '--rcc-' . $var_name . ':' . ( $color ? $color : '#111827' ) . ';';
		}
		$css_vars .= '}';
		wp_add_inline_style( 'rgcookies-frontend', $css_vars );
		wp_enqueue_script( 'rgcookies-consent-mode', plugin_dir_url( __FILE__ ) . 'assets/js/consent-mode.js', [], '1.2.2', false );
		wp_enqueue_script( 'rgcookies-frontend', plugin_dir_url( __FILE__ ) . 'assets/js/frontend.js', [], '1.2.2', true );
		wp_localize_script( 'rgcookies-consent-mode', 'RAMGonConsentMode', [
			'enabled' => ! empty( $settings['enable_gcm_v2'] ) && '1' === $settings['enable_gcm_v2'],
			'urlPassthrough' => ! empty( $settings['gcm_url_passthrough'] ) && '1' === $settings['gcm_url_passthrough'],
			'adsRedaction' => ! empty( $settings['gcm_ads_redaction'] ) && '1' === $settings['gcm_ads_redaction'],
		] );
		$frontend_config = [
			'cookieName' => 'rgcookies_consent',
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'rgcookies_public_nonce' ),
			'bannerLayout' => sanitize_key( $settings['banner_layout'] ),
			'blockerRules' => $this->get_script_blocker_rules(),
			'tracking' => [ 'ga4'=>sanitize_text_field($settings['ga4_id']), 'gtm'=>sanitize_text_field($settings['gtm_id']), 'gads'=>sanitize_text_field($settings['gads_id']), 'fb'=>sanitize_text_field($settings['fb_pixel_id']), 'tiktok'=>sanitize_text_field($settings['tiktok_pixel_id']), 'linkedin'=>sanitize_text_field($settings['linkedin_partner_id']), 'clarity'=>sanitize_text_field($settings['clarity_id']), 'hotjar'=>absint($settings['hotjar_id']) ],
			'customScripts' => [ 'preferences'=>$settings['preferences_scripts'], 'analytics'=>$settings['analytics_scripts'], 'marketing'=>$settings['marketing_scripts'] ],
		];
		$config_json = wp_json_encode( $frontend_config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		wp_add_inline_script( 'rgcookies-frontend', 'window.RAMGONCookieConsent = window.RAMGonCookieConsent = ' . $config_json . ';', 'before' );
	}

	private function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'rgcookies_consent_logs';
	}

	public function activate_plugin() {
		$this->migrate_legacy_options();
		$this->create_audit_table();
		$settings = $this->get_settings();
		if ( empty( $settings['scanned_cookies'] ) ) {
			$settings['scanned_cookies'] = $this->get_default_cookie_catalog();
		}
		update_option( $this->option_name, $settings );

		$this->reschedule_cron( isset( $settings['scan_frequency'] ) ? $settings['scan_frequency'] : 'weekly' );
	}

	public function deactivate_plugin() {
		$timestamp = wp_next_scheduled( 'rgcookies_periodic_scan_cron_hook' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'rgcookies_periodic_scan_cron_hook' );
		}
	}

	private function migrate_legacy_options() {
		$current = get_option( $this->option_name, false );
		$legacy  = get_option( 'wpgdpr_pro_settings', false );
		if ( false === $current && is_array( $legacy ) ) {
			if ( empty( $legacy['btn_accept_text'] ) || in_array( $legacy['btn_accept_text'], [ 'Aceptar', 'Permitir todas' ], true ) ) {
				$legacy['btn_accept_text'] = 'Aceptar todas';
			}
			if ( empty( $legacy['btn_reject_text'] ) || in_array( $legacy['btn_reject_text'], [ 'Rechazar', 'Denegar' ], true ) ) {
				$legacy['btn_reject_text'] = 'Rechazar todas';
			}
			update_option( $this->option_name, $legacy );
		}
	}

	public function reschedule_cron( $frequency ) {
		$timestamp = wp_next_scheduled( 'rgcookies_periodic_scan_cron_hook' );
		while ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'rgcookies_periodic_scan_cron_hook' );
			$timestamp = wp_next_scheduled( 'rgcookies_periodic_scan_cron_hook' );
		}

		if ( 'never' === $frequency ) {
			return;
		}

		$allowed       = [ 'daily', 'weekly', 'monthly' ];
		$cron_interval = in_array( $frequency, $allowed, true ) ? $frequency : 'weekly';

		if ( ! wp_next_scheduled( 'rgcookies_periodic_scan_cron_hook' ) ) {
			wp_schedule_event( time() + 60, $cron_interval, 'rgcookies_periodic_scan_cron_hook' );
		}
	}

	public function check_db_table() {
		$this->migrate_legacy_options();
		if ( get_option( 'rgcookies_db_version' ) !== $this->table_version ) {
			$this->create_audit_table();
		}
		$settings = $this->get_settings();
		$freq     = isset( $settings['scan_frequency'] ) ? $settings['scan_frequency'] : 'weekly';
		if ( 'never' === $freq ) {
			$ts = wp_next_scheduled( 'rgcookies_periodic_scan_cron_hook' );
			while ( $ts ) {
				wp_unschedule_event( $ts, 'rgcookies_periodic_scan_cron_hook' );
				$ts = wp_next_scheduled( 'rgcookies_periodic_scan_cron_hook' );
			}
		} elseif ( ! wp_next_scheduled( 'rgcookies_periodic_scan_cron_hook' ) ) {
			$this->reschedule_cron( $freq );
		}
	}

	private function create_audit_table() {
		global $wpdb;
		$table_name      = $this->get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table_name (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			consent_id varchar(64) NOT NULL,
			ip_anon varchar(64) NOT NULL,
			consent_status varchar(32) NOT NULL,
			categories text NOT NULL,
			gcm_state text NOT NULL,
			user_agent varchar(255) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY consent_id (consent_id),
			KEY created_at (created_at)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		update_option( 'rgcookies_db_version', $this->table_version );
	}

	private function get_server_consent() {
		if ( empty( $_COOKIE['rgcookies_consent'] ) ) {
			return null;
		}
		$raw  = sanitize_text_field( wp_unslash( $_COOKIE['rgcookies_consent'] ) );
		$data = json_decode( urldecode( $raw ), true );
		if ( ! is_array( $data ) ) {
			$data = json_decode( $raw, true );
		}
		return is_array( $data ) ? $data : null;
	}

	private function is_scanner_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['rgcookies_scan'] ) ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['rgcookies_probe'] ) && current_user_can( 'manage_options' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$nonce = isset( $_GET['_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_nonce'] ) ) : '';
			if ( wp_verify_nonce( $nonce, 'rgcookies_scan_nonce' ) ) {
				return true;
			}
		}
		return false;
	}

	private function get_script_blocker_rules() {
		$rules = [
			'preferences' => [],
			'analytics'   => [
				'google-analytics.com',
				'googletagmanager.com/gtag',
				'googletagmanager.com/gtm',
				'clarity.ms/tag',
				'static.hotjar.com',
				'matomo',
				'plausible.io',
				'tracker.metricool.com'
			],
			'marketing'   => [
				'connect.facebook.net',
				'fbevents',
				'analytics.tiktok.com',
				'snap.licdn.com',
				'googleadservices.com',
				'googlesyndication.com',
				'doubleclick.net',
				'ads-twitter.com',
				'js.hs-scripts.com',
				'sibautomation.com'
			]
		];

		$settings  = $this->get_settings();
		$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		if ( ! empty( $settings['scanned_cookies'] ) && is_array( $settings['scanned_cookies'] ) ) {
			foreach ( $settings['scanned_cookies'] as $item ) {
				$cat = $this->normalize_category_slug( isset( $item['category'] ) ? $item['category'] : 'necessary' );
				if ( 'necessary' === $cat || ! isset( $rules[ $cat ] ) ) {
					continue;
				}
				$provider = isset( $item['provider'] ) ? strtolower( trim( (string) $item['provider'] ) ) : '';
				if ( '' !== $provider && false === strpos( $provider, $site_host ) ) {
					if ( preg_match( '/([a-z0-9-]+\.[a-z]{2,})/i', $provider, $m ) ) {
						$rules[ $cat ][] = strtolower( $m[1] );
					}
				}
			}
		}

		foreach ( $rules as $cat_key => $patterns ) {
			$rules[ $cat_key ] = array_values( array_unique( array_filter( $patterns ) ) );
		}

		return $rules;
	}

	/**
	 * 1. GUARDIÁN DE COOKIES EN SERVIDOR: Elimina cookies no necesarias si el usuario no ha aceptado
	 */
	public function server_side_cookie_guard() {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $this->is_scanner_request() ) {
			return;
		}

		$settings = $this->get_settings();
		if ( empty( $settings['strict_auto_block'] ) || '1' !== $settings['strict_auto_block'] ) {
			return;
		}

		$consent         = $this->get_server_consent();
		$allow_prefs     = ! empty( $consent['preferences'] );
		$allow_analytics = ! empty( $consent['analytics'] );
		$allow_marketing = ! empty( $consent['marketing'] );

		if ( empty( $_COOKIE ) || ! is_array( $_COOKIE ) ) {
			return;
		}

		$essential_prefixes = [
			'rgcookies_consent',
			'wpgdpr_consent',
			'wordpress_logged_in_',
			'wordpress_sec_',
			'wordpress_test_cookie',
			'wp-postpass_',
			'woocommerce_cart_hash',
			'woocommerce_items_in_cart',
			'wp_woocommerce_session_',
			'woocommerce_recently_viewed',
			'store_notice',
			'PHPSESSID',
			'pll_language',
			'wp-wpml_current_language',
			'__cf_bm',
			'__cflb',
			'cf_clearance',
			'wfwaf-authcookie-',
			'wf_loginalerted_',
			'wpcf7_'
		];

		$analytics_prefixes = [ '_ga', '_gid', '_gat', '_hj', '_clck', '_clsk', '_pk_id', '_pk_ses' ];
		$marketing_prefixes = [ '_gcl_', '_fbp', '_fbc', '_ttp', 'ttcsid', 'bcookie', 'li_gc', 'lidc', 'IDE', 'test_cookie', 'fr' ];
		$prefs_prefixes     = [ 'wp-settings-' ];

		if ( ! empty( $settings['scanned_cookies'] ) && is_array( $settings['scanned_cookies'] ) ) {
			foreach ( $settings['scanned_cookies'] as $c_item ) {
				if ( empty( $c_item['name'] ) ) {
					continue;
				}
				$cat_slug = $this->normalize_category_slug( isset( $c_item['category'] ) ? $c_item['category'] : 'marketing' );
				$names    = array_map( 'trim', explode( '/', str_replace( '*', '', $c_item['name'] ) ) );
				foreach ( $names as $clean_n ) {
					if ( empty( $clean_n ) ) {
						continue;
					}
					if ( 'necessary' === $cat_slug ) {
						$essential_prefixes[] = $clean_n;
					} elseif ( 'preferences' === $cat_slug ) {
						$prefs_prefixes[] = $clean_n;
					} elseif ( 'analytics' === $cat_slug ) {
						$analytics_prefixes[] = $clean_n;
					} elseif ( 'marketing' === $cat_slug ) {
						$marketing_prefixes[] = $clean_n;
					}
				}
			}
		}

		$host = wp_parse_url( home_url(), PHP_URL_HOST );

		foreach ( array_keys( $_COOKIE ) as $raw_name ) {
			$name = sanitize_text_field( $raw_name );
			foreach ( $essential_prefixes as $ep ) {
				if ( 0 === strpos( $name, $ep ) ) {
					continue 2;
				}
			}

			$should_delete = false;

			if ( null === $consent ) {
				$should_delete = true;
			} else {
				foreach ( $analytics_prefixes as $ap ) {
					if ( 0 === strpos( $name, $ap ) && ! $allow_analytics ) {
						$should_delete = true;
						break;
					}
				}
				foreach ( $marketing_prefixes as $mp ) {
					if ( 0 === strpos( $name, $mp ) && ! $allow_marketing ) {
						$should_delete = true;
						break;
					}
				}
				foreach ( $prefs_prefixes as $pp ) {
					if ( 0 === strpos( $name, $pp ) && ! $allow_prefs ) {
						$should_delete = true;
						break;
					}
				}
			}

			if ( $should_delete && ! headers_sent() ) {
				setcookie( $name, '', time() - 3600, '/' );
				if ( $host ) {
					setcookie( $name, '', time() - 3600, '/', $host );
					setcookie( $name, '', time() - 3600, '/', '.' . $host );
				}
				unset( $_COOKIE[ $raw_name ] );
			}
		}
	}

	/**
	 * 2. INTERCEPTOR DE SCRIPTS ENCOLADOS EN WORDPRESS
	 */
	public function intercept_enqueued_scripts( $tag, $handle, $src ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_admin() || $this->is_scanner_request() ) {
			return $tag;
		}
		$settings = $this->get_settings();
		if ( empty( $settings['strict_auto_block'] ) || '1' !== $settings['strict_auto_block'] ) {
			return $tag;
		}

		if ( false !== strpos( $tag, 'data-rgcookies-category' ) ) {
			return $tag;
		}

		$rules = $this->get_script_blocker_rules();
		foreach ( $rules as $category => $patterns ) {
			foreach ( $patterns as $pattern ) {
				if ( false !== stripos( $src, $pattern ) || false !== stripos( $tag, $pattern ) ) {
					if ( preg_match( '/\btype=(["\'])([^"\']+)\1/i', $tag ) ) {
						$tag = preg_replace( '/\btype=(["\'])([^"\']+)\1/i', 'type="text/plain" data-rgcookies-category="' . esc_attr( $category ) . '"', $tag );
					} else {
						$tag = str_replace( '<script', '<script type="text/plain" data-rgcookies-category="' . esc_attr( $category ) . '"', $tag );
					}
					return $tag;
				}
			}
		}

		return $tag;
	}

	/**
	 * 3. BUFFER HTML PARA INTERCEPTAR SCRIPTS DIRECTOS EN PLANTILLA
	 */
	public function start_html_blocker_buffer() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_admin() || wp_doing_ajax() || is_feed() || $this->is_scanner_request() ) {
			return;
		}
		$settings = $this->get_settings();
		if ( empty( $settings['strict_auto_block'] ) || '1' !== $settings['strict_auto_block'] ) {
			return;
		}
		ob_start( [ $this, 'process_html_blocker_buffer' ] );
	}

	public function process_html_blocker_buffer( $html ) {
		if ( empty( $html ) || false === strpos( $html, '<html' ) ) {
			return $html;
		}

		$rules = $this->get_script_blocker_rules();

		return preg_replace_callback( '/<script\b([^>]*)>(.*?)<\/script>/is', function( $matches ) use ( $rules ) {
			$attrs   = $matches[1];
			$content = $matches[2];
			$full    = $matches[0];

			if ( false !== strpos( $attrs, 'data-cfasync="false"' ) || false !== strpos( $attrs, 'data-rgcookies-category' ) || false !== strpos( $content, 'rgcookies_consent' ) ) {
				return $full;
			}

			foreach ( $rules as $category => $patterns ) {
				foreach ( $patterns as $pattern ) {
					if ( false !== stripos( $attrs, $pattern ) || false !== stripos( $content, $pattern ) ) {
						if ( preg_match( '/\btype=(["\'])([^"\']+)\1/i', $attrs ) ) {
							$new_attrs = preg_replace( '/\btype=(["\'])([^"\']+)\1/i', 'type="text/plain" data-rgcookies-category="' . $category . '"', $attrs );
						} else {
							$new_attrs = ' type="text/plain" data-rgcookies-category="' . $category . '"' . $attrs;
						}
						return '<script' . $new_attrs . '>' . $content . '</script>';
					}
				}
			}

			return $full;
		}, $html );
	}

	public function get_categories_meta() {
		return [
			'necessary'   => [
				'label'    => 'Necesarias',
				'required' => true,
				'desc'     => 'Las cookies necesarias ayudan a hacer una página web utilizable activando funciones básicas como la navegación en la página y el acceso a áreas seguras de la página web. La página web no puede funcionar adecuadamente sin estas cookies.'
			],
			'preferences' => [
				'label'    => 'Preferencias',
				'required' => false,
				'desc'     => 'Las cookies de preferencias permiten a la página web recordar información que cambia la forma en que la página se comporta o el aspecto que tiene, como su idioma preferido o la región en la que usted se encuentra.'
			],
			'analytics'   => [
				'label'    => 'Estadísticas',
				'required' => false,
				'desc'     => 'Las cookies estadísticas ayudan a los propietarios de páginas web a comprender cómo interactúan los visitantes con las páginas web reuniendo y proporcionando información de forma anónima.'
			],
			'marketing'   => [
				'label'    => 'Marketing',
				'required' => false,
				'desc'     => 'Las cookies de marketing se utilizan para rastrear a los visitantes en las páginas web y mostrar contenido multimedia externo (vídeos, mapas). La intención es mostrar anuncios relevantes y atractivos para el usuario individual.'
			]
		];
	}

	public function get_default_cookie_catalog() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return [
			[
				'name'     => 'rgcookies_consent',
				'category' => 'necessary',
				'provider' => $host,
				'desc'     => 'Almacena el estado de consentimiento de cookies del usuario para el dominio actual y su ID de auditoría RGPD.',
				'duration' => '180 días',
				'type'     => 'HTTP Cookie',
				'origin'   => 'auto'
			],
			[
				'name'     => 'wordpress_test_cookie',
				'category' => 'necessary',
				'provider' => $host,
				'desc'     => 'Cookie técnica utilizada por WordPress para comprobar si el navegador tiene las cookies activadas.',
				'duration' => 'Sesión',
				'type'     => 'HTTP Cookie',
				'origin'   => 'auto'
			],
			[
				'name'     => 'wordpress_logged_in_*',
				'category' => 'necessary',
				'provider' => $host,
				'desc'     => 'Cookie técnica de WordPress que mantiene la sesión iniciada de los usuarios registrados.',
				'duration' => 'Sesión',
				'type'     => 'HTTP Cookie',
				'origin'   => 'auto'
			],
			[
				'name'     => 'wordpress_sec_*',
				'category' => 'necessary',
				'provider' => $host,
				'desc'     => 'Cookie de seguridad de WordPress utilizada para autenticar sesiones en el área de administración.',
				'duration' => 'Sesión',
				'type'     => 'HTTP Cookie',
				'origin'   => 'auto'
			],
			[
				'name'     => 'wp-settings-*',
				'category' => 'preferences',
				'provider' => $host,
				'desc'     => 'Permite recordar las preferencias de visualización e interfaz del usuario en WordPress.',
				'duration' => '1 año',
				'type'     => 'HTTP Cookie',
				'origin'   => 'auto'
			]
		];
	}

	public function get_settings() {
		$site_logo_url  = '';
		$custom_logo_id = get_theme_mod( 'custom_logo' );
		if ( $custom_logo_id ) {
			$img = wp_get_attachment_image_src( $custom_logo_id, 'full' );
			if ( ! empty( $img[0] ) ) {
				$site_logo_url = $img[0];
			}
		}

		$defaults = [
			'banner_title'             => 'Esta web utiliza cookies',
			'banner_text'              => 'Utilizamos cookies propias y de terceros para garantizar el funcionamiento de la web, analizar nuestro tráfico con fines estadísticos y mostrarte publicidad o contenido multimedia personalizado a partir de un perfil elaborado según tus hábitos de navegación. Puedes aceptar todas las cookies, rechazarlas o configurar tus preferencias pulsando en «Ajustes». Para más información, consulta nuestra Política de Cookies.',
			'about_cookies_text'       => "Las cookies son pequeños archivos de texto que las páginas web pueden utilizar para hacer más eficiente la experiencia del usuario.\n\nLa ley afirma que podemos almacenar cookies en su dispositivo si son estrictamente necesarias para el funcionamiento de esta página. Para todos los demás tipos de cookies necesitamos su permiso.\n\nEsta página utiliza tipos diferentes de cookies. Algunas cookies son colocadas por servicios de terceros que aparecen en nuestras páginas. En cualquier momento puede cambiar o retirar su consentimiento desde la Declaración de cookies en nuestro sitio web.",
			'btn_accept_text'          => 'Aceptar todas',
			'btn_reject_text'          => 'Rechazar todas',
			'btn_settings_text'        => 'Ajustes',
			'btn_selection_text'       => 'Guardar selección',

			'use_site_logo'            => '1',
			'custom_logo_url'          => $site_logo_url,
			'logo_height'              => '36',
			'banner_layout'            => 'bottom_bar',
			'banner_size'              => 'medium',
			'font_family'              => 'inherit',
			'banner_bg_color'          => '#ffffff',
			'banner_text_color'        => '#1e293b',
			'banner_border_radius'     => '14',
			'banner_btn_border_radius' => '8',
			'modal_border_radius'      => '14',
			'modal_btn_border_radius'  => '8',
			'border_width'             => '1',
			'border_color'             => '#cbd5e1',
			'secondary_border_color'   => '#cbd5e1',

			'tab_bg_color'             => '#f8fafc',
			'tab_text_color'           => '#475569',
			'tab_hover_bg_color'       => '#f1f5f9',
			'tab_hover_text_color'     => '#0f172a',
			'tab_active_bg_color'      => '#ffffff',
			'tab_active_text_color'    => '#0f172a',
			'tab_active_border_color'  => '#10b981',

			'primary_color'            => '#111827',
			'primary_hover_color'      => '#374151',
			'primary_text_color'       => '#ffffff',
			'secondary_bg_color'       => '#f3f4f6',
			'secondary_hover_color'    => '#e5e7eb',
			'secondary_text_color'     => '#111827',
			'toggle_active_color'      => '#10b981',

			'cookie_policy_page_id'    => '0',
			'cookie_policy_custom_url' => '',
			'cookie_policy_link_text'  => 'Política de Cookies',

			'ga4_id'                   => '',
			'gtm_id'                   => '',
			'gads_id'                  => '',
			'fb_pixel_id'              => '',
			'tiktok_pixel_id'          => '',
			'linkedin_partner_id'      => '',
			'clarity_id'               => '',
			'hotjar_id'                => '',
			'preferences_scripts'      => '',
			'analytics_scripts'        => '',
			'marketing_scripts'        => '',

			'strict_auto_block'        => '1',
			'enable_gcm_v2'            => '1',
			'gcm_url_passthrough'      => '1',
			'gcm_ads_redaction'        => '1',
			'enable_audit_log'         => '1',
			'block_iframes'            => '1',
			'iframe_placeholder'       => 'Este contenido multimedia externo (Vídeo / Mapa) está bloqueado porque no has aceptado las cookies de Marketing.',
			'scan_frequency'           => 'weekly',
			'last_scan_time'           => 'Nunca',
			'scanned_cookies'          => $this->get_default_cookie_catalog()
		];

		$saved = get_option( $this->option_name, [] );
		if ( ! is_array( $saved ) ) {
			$saved = [];
		}

		if ( empty( $saved['tab_active_border_color'] ) && ! empty( $saved['toggle_active_color'] ) ) {
			$defaults['tab_active_border_color'] = $saved['toggle_active_color'];
		}

		// Si el texto guardado en base de datos es la versión antigua que terminaba cortada en "consulta nuestra", lo completamos automáticamente
		if ( ! empty( $saved['banner_text'] ) && preg_match( '/consulta nuestra\s*\.?\s*$/iu', trim( $saved['banner_text'] ) ) ) {
			$link_label = ! empty( $saved['cookie_policy_link_text'] ) ? trim( $saved['cookie_policy_link_text'] ) : 'Política de Cookies';
			$saved['banner_text'] = preg_replace( '/consulta nuestra\s*\.?\s*$/iu', 'consulta nuestra ' . $link_label . '.', trim( $saved['banner_text'] ) );
		}

		return wp_parse_args( $saved, $defaults );
	}

	public function sanitize_settings( $input ) {
		if ( ! is_array( $input ) ) {
			return $this->get_settings();
		}

		$old_settings = $this->get_settings();
		$script_fields = [ 'preferences_scripts', 'analytics_scripts', 'marketing_scripts' ];
		foreach ( $script_fields as $script_field ) {
			if ( current_user_can( 'unfiltered_html' ) && isset( $input[ $script_field ] ) ) {
				$input[ $script_field ] = wp_unslash( $input[ $script_field ] );
			} else {
				$input[ $script_field ] = isset( $old_settings[ $script_field ] ) ? $old_settings[ $script_field ] : '';
			}
		}

		$text_fields = [
			'banner_title',
			'btn_accept_text',
			'btn_reject_text',
			'btn_settings_text',
			'btn_selection_text',
			'cookie_policy_link_text',
			'ga4_id',
			'gtm_id',
			'gads_id',
			'fb_pixel_id',
			'tiktok_pixel_id',
			'linkedin_partner_id',
			'clarity_id',
			'hotjar_id',
			'banner_layout',
			'banner_size',
			'font_family'
		];
		foreach ( $text_fields as $tf ) {
			if ( isset( $input[ $tf ] ) ) {
				$input[ $tf ] = sanitize_text_field( wp_unslash( $input[ $tf ] ) );
			}
		}

		$textarea_fields = [ 'banner_text', 'about_cookies_text', 'iframe_placeholder' ];
		foreach ( $textarea_fields as $taf ) {
			if ( isset( $input[ $taf ] ) ) {
				$input[ $taf ] = sanitize_textarea_field( wp_unslash( $input[ $taf ] ) );
			}
		}

		$color_fields = [
			'banner_bg_color',
			'banner_text_color',
			'border_color',
			'secondary_border_color',
			'tab_bg_color',
			'tab_text_color',
			'tab_hover_bg_color',
			'tab_hover_text_color',
			'tab_active_bg_color',
			'tab_active_text_color',
			'tab_active_border_color',
			'primary_color',
			'primary_hover_color',
			'primary_text_color',
			'secondary_bg_color',
			'secondary_hover_color',
			'secondary_text_color',
			'toggle_active_color'
		];
		foreach ( $color_fields as $cf ) {
			if ( isset( $input[ $cf ] ) ) {
				$sanitized_color = sanitize_hex_color( wp_unslash( $input[ $cf ] ) );
				$input[ $cf ]    = $sanitized_color ? $sanitized_color : '#111827';
			}
		}

		if ( isset( $input['custom_logo_url'] ) ) {
			$input['custom_logo_url'] = esc_url_raw( wp_unslash( $input['custom_logo_url'] ) );
		}
		if ( isset( $input['cookie_policy_custom_url'] ) ) {
			$input['cookie_policy_custom_url'] = esc_url_raw( wp_unslash( $input['cookie_policy_custom_url'] ) );
		}
		if ( isset( $input['logo_height'] ) ) {
			$input['logo_height'] = absint( $input['logo_height'] );
		}
		foreach ( [ 'banner_border_radius', 'banner_btn_border_radius', 'modal_border_radius', 'modal_btn_border_radius', 'border_width' ] as $int_key ) {
			if ( isset( $input[ $int_key ] ) ) {
				$input[ $int_key ] = absint( $input[ $int_key ] );
			}
		}
		if ( isset( $input['cookie_policy_page_id'] ) ) {
			$input['cookie_policy_page_id'] = absint( $input['cookie_policy_page_id'] );
		}

		if ( isset( $input['scanned_cookies'] ) && is_array( $input['scanned_cookies'] ) ) {
			$clean_cookies = [];
			foreach ( $input['scanned_cookies'] as $cookie ) {
				if ( ! is_array( $cookie ) ) {
					continue;
				}
				$name = isset( $cookie['name'] ) ? sanitize_text_field( wp_unslash( $cookie['name'] ) ) : '';
				if ( '' === $name ) {
					continue;
				}
				$origin = isset( $cookie['origin'] ) ? sanitize_text_field( wp_unslash( $cookie['origin'] ) ) : 'manual';

				$clean_cookies[] = [
					'name'     => $name,
					'category' => $this->normalize_category_slug( isset( $cookie['category'] ) ? $cookie['category'] : 'necessary' ),
					'provider' => isset( $cookie['provider'] ) ? sanitize_text_field( wp_unslash( $cookie['provider'] ) ) : '-',
					'desc'     => isset( $cookie['desc'] ) ? sanitize_text_field( wp_unslash( $cookie['desc'] ) ) : '-',
					'duration' => isset( $cookie['duration'] ) ? sanitize_text_field( wp_unslash( $cookie['duration'] ) ) : 'Sesión',
					'type'     => isset( $cookie['type'] ) ? sanitize_text_field( wp_unslash( $cookie['type'] ) ) : 'HTTP Cookie',
					'origin'   => $origin
				];
			}
			$input['scanned_cookies'] = array_values( $clean_cookies );
		} else {
			$input['scanned_cookies'] = [];
		}

		$old_settings = $this->get_settings();
		$allowed_freqs = [ 'daily', 'weekly', 'monthly', 'never' ];
		$raw_freq      = isset( $input['scan_frequency'] ) ? sanitize_text_field( wp_unslash( $input['scan_frequency'] ) ) : 'weekly';
		$new_freq      = in_array( $raw_freq, $allowed_freqs, true ) ? $raw_freq : 'weekly';
		if ( $old_settings['scan_frequency'] !== $new_freq ) {
			$this->reschedule_cron( $new_freq );
		} elseif ( 'never' === $new_freq && wp_next_scheduled( 'rgcookies_periodic_scan_cron_hook' ) ) {
			$this->reschedule_cron( 'never' );
		}
		$input['scan_frequency'] = $new_freq;
		$input['last_scan_time'] = isset( $old_settings['last_scan_time'] ) ? $old_settings['last_scan_time'] : 'Nunca';

		$checkboxes = [
			'use_site_logo',
			'strict_auto_block',
			'enable_gcm_v2',
			'gcm_url_passthrough',
			'gcm_ads_redaction',
			'enable_audit_log',
			'block_iframes'
		];
		foreach ( $checkboxes as $chk ) {
			$input[ $chk ] = ! empty( $input[ $chk ] ) ? '1' : '0';
		}

		return $input;
	}

	public function get_cookie_policy_url( $settings = null ) {
		if ( ! $settings ) {
			$settings = $this->get_settings();
		}
		if ( ! empty( $settings['cookie_policy_page_id'] ) && intval( $settings['cookie_policy_page_id'] ) > 0 ) {
			$permalink = get_permalink( intval( $settings['cookie_policy_page_id'] ) );
			if ( $permalink ) {
				return $permalink;
			}
		}
		if ( ! empty( $settings['cookie_policy_custom_url'] ) ) {
			return $settings['cookie_policy_custom_url'];
		}
		foreach ( [ 'politica-de-cookies', 'politica-cookies', 'cookies', 'cookie-policy' ] as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page && 'publish' === $page->post_status ) {
				$permalink = get_permalink( $page->ID );
				if ( $permalink ) {
					return $permalink;
				}
			}
		}
		if ( function_exists( 'get_privacy_policy_url' ) ) {
			$priv_url = get_privacy_policy_url();
			if ( ! empty( $priv_url ) ) {
				return $priv_url;
			}
		}
		return '';
	}

	public function format_banner_text_html( $settings, $policy_url ) {
		$raw_text  = isset( $settings['banner_text'] ) ? trim( (string) $settings['banner_text'] ) : '';
		$link_text = ! empty( $settings['cookie_policy_link_text'] ) ? trim( (string) $settings['cookie_policy_link_text'] ) : 'Política de Cookies';

		// Si por cualquier motivo termina en "consulta nuestra", lo completamos siempre
		if ( preg_match( '/consulta nuestra\s*\.?\s*$/iu', $raw_text ) ) {
			$raw_text = preg_replace( '/consulta nuestra\s*\.?\s*$/iu', 'consulta nuestra ' . $link_text . '.', $raw_text );
		}

		$escaped_text = nl2br( esc_html( $raw_text ) );
		$escaped_link_label = esc_html( $link_text );

		if ( ! empty( $policy_url ) ) {
			$anchor = '<a href="' . esc_url( $policy_url ) . '" target="_blank" rel="noopener">' . $escaped_link_label . '</a>';
			if ( false !== stripos( $escaped_text, $escaped_link_label ) ) {
				return preg_replace( '/' . preg_quote( $escaped_link_label, '/' ) . '/iu', $anchor, $escaped_text, 1 );
			}
			return rtrim( $escaped_text, " 	

 
." ) . ' ' . $anchor . '.';
		}

		if ( false === stripos( $escaped_text, $escaped_link_label ) ) {
			return rtrim( $escaped_text, " 	

 
." ) . ' ' . $escaped_link_label . '.';
		}

		return $escaped_text;
	}

	public function get_banner_logo_url( $settings = null ) {
		if ( ! $settings ) {
			$settings = $this->get_settings();
		}
		if ( ! empty( $settings['custom_logo_url'] ) ) {
			return $settings['custom_logo_url'];
		}
		if ( ! empty( $settings['use_site_logo'] ) && '1' === $settings['use_site_logo'] ) {
			$custom_logo_id = get_theme_mod( 'custom_logo' );
			if ( $custom_logo_id ) {
				$img = wp_get_attachment_image_src( $custom_logo_id, 'full' );
				if ( ! empty( $img[0] ) ) {
					return $img[0];
				}
			}
		}
		return '';
	}

	private function normalize_category_slug( $raw ) {
		$raw = strtolower( trim( (string) $raw ) );
		if ( in_array( $raw, [ 'necessary', 'necesarias', 'necesaria' ], true ) ) {
			return 'necessary';
		}
		if ( in_array( $raw, [ 'preferences', 'preferencias', 'funcional', 'funcional / otra' ], true ) ) {
			return 'preferences';
		}
		if ( in_array( $raw, [ 'analytics', 'analítica', 'analitica', 'estadísticas', 'estadisticas' ], true ) ) {
			return 'analytics';
		}
		return 'marketing';
	}

	private function get_anonymized_ip() {
		$ip = '';
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		} elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$ip_list = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$ip      = trim( $ip_list[0] );
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		if ( function_exists( 'wp_privacy_anonymize_ip' ) ) {
			return wp_privacy_anonymize_ip( $ip );
		}

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return preg_replace( '/\.\d+$/', '.0', $ip );
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return preg_replace( '/:[^:]+:[^:]+:[^:]+:[^:]+$/', ':0000:0000:0000:0000', $ip );
		}
		return '0.0.0.0';
	}

	public function ajax_log_consent() {
		check_ajax_referer( 'rgcookies_public_nonce', 'nonce' );

		$settings = $this->get_settings();
		if ( empty( $settings['enable_audit_log'] ) || '1' !== $settings['enable_audit_log'] ) {
			wp_send_json_success( [ 'logged' => false ] );
		}

		$this->check_db_table();

		$consent_id  = isset( $_POST['consent_id'] ) ? sanitize_text_field( wp_unslash( $_POST['consent_id'] ) ) : wp_generate_uuid4();
		$preferences = ! empty( $_POST['preferences'] ) && 'true' === $_POST['preferences'];
		$analytics   = ! empty( $_POST['analytics'] ) && 'true' === $_POST['analytics'];
		$marketing   = ! empty( $_POST['marketing'] ) && 'true' === $_POST['marketing'];

		if ( $preferences && $analytics && $marketing ) {
			$status = 'Aceptado Total';
		} elseif ( ! $preferences && ! $analytics && ! $marketing ) {
			$status = 'Rechazado (Solo Necesarias)';
		} else {
			$status = 'Selección Personalizada';
		}

		$categories = wp_json_encode( [
			'necessary'   => true,
			'preferences' => $preferences,
			'analytics'   => $analytics,
			'marketing'   => $marketing
		] );

		$gcm_state = wp_json_encode( [
			'ad_storage'              => $marketing ? 'granted' : 'denied',
			'ad_user_data'            => $marketing ? 'granted' : 'denied',
			'ad_personalization'      => $marketing ? 'granted' : 'denied',
			'analytics_storage'       => $analytics ? 'granted' : 'denied',
			'personalization_storage' => $preferences ? 'granted' : 'denied'
		] );

		$ip_anon    = $this->get_anonymized_ip();
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 250 ) : 'Unknown';

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$this->get_table_name(),
			[
				'consent_id'     => $consent_id,
				'ip_anon'        => $ip_anon,
				'consent_status' => $status,
				'categories'     => $categories,
				'gcm_state'      => $gcm_state,
				'user_agent'     => $user_agent,
				'created_at'     => current_time( 'mysql' )
			],
			[ '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);

		wp_send_json_success( [
			'logged'     => (bool) $inserted,
			'consent_id' => $consent_id
		] );
	}

	public function handle_log_actions() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_GET['rgcookies_action'] ) && 'export_csv' === $_GET['rgcookies_action'] ) {
			check_admin_referer( 'rgcookies_audit_action' );
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$logs = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}rgcookies_consent_logs ORDER BY created_at DESC", ARRAY_A );

			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename=rgpd-consent-audit-' . gmdate( 'Y-m-d' ) . '.csv' );
			$output = fopen( 'php://output', 'w' );
			fputcsv( $output, [ 'ID', 'UUID Consentimiento', 'IP Anonimizada', 'Estado', 'Categorias JSON', 'Consent Mode v2', 'User Agent', 'Fecha y Hora' ] );

			if ( $logs ) {
				foreach ( $logs as $row ) {
					fputcsv( $output, $row );
				}
			}
			fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			exit;
		}

		if ( isset( $_GET['rgcookies_action'] ) && 'clear_logs' === $_GET['rgcookies_action'] ) {
			check_admin_referer( 'rgcookies_audit_action' );
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}rgcookies_consent_logs" );
			wp_safe_redirect( admin_url( 'admin.php?page=cookiemator#tab-audit' ) );
			exit;
		}
	}

	public function add_admin_menu() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="38 42 180 172"><path fill="#a7aaad" fill-rule="evenodd" d="M 157.98 54.55 A 35 35 0 0 0 180.00 114.94 A 26 26 0 0 0 186.64 132.35 A 37.5 37.5 0 0 0 154.23 199.22 A 80 80 0 1 1 157.98 54.55 Z M 117.0 84.0 a 12.0 12.0 0 1 0 24.0 0 a 12.0 12.0 0 1 0 -24.0 0 Z M 76.0 101.0 a 15.0 15.0 0 1 0 30.0 0 a 15.0 15.0 0 1 0 -30.0 0 Z M 102.5 129.0 a 15.5 15.5 0 1 0 31.0 0 a 15.5 15.5 0 1 0 -31.0 0 Z M 70.0 143.0 a 14.0 14.0 0 1 0 28.0 0 a 14.0 14.0 0 1 0 -28.0 0 Z M 99.5 166.0 a 12.5 12.5 0 1 0 25.0 0 a 12.5 12.5 0 1 0 -25.0 0 Z M 144.5 168.0 a 30.5 30.5 0 1 0 61.0 0 a 30.5 30.5 0 1 0 -61.0 0 Z M 164.47 165.53 L 171.00 172.06 L 186.53 156.53 A 4.20 4.20 0 1 1 192.47 162.47 L 173.97 180.97 A 4.20 4.20 0 0 1 168.03 180.97 L 158.53 171.47 A 4.20 4.20 0 1 1 164.47 165.53 Z"/></svg>';
		$plugin_icon_svg = 'data:image/svg+xml;base64,' . base64_encode( $svg );

		add_menu_page(
			'Cookiemator',
			'Cookiemator',
			'manage_options',
			'cookiemator',
			[ $this, 'render_admin_page' ],
			$plugin_icon_svg,
			81
		);
	}

	public function add_plugin_action_links( $links ) {
		$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=cookiemator' ) ) . '">Ajustes</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	public function register_settings() {
		register_setting( 'rgcookies_group', $this->option_name, [
			'sanitize_callback' => [ $this, 'sanitize_settings' ]
		] );
	}

	public function render_admin_page() {
		$settings = $this->get_settings();
		$pages    = get_pages();
		?>

		<div class="wrap rgcookies-admin-wrap">
			<h1 style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="38 42 180 172" width="32" height="32" fill="none" style="flex-shrink:0;">
					<defs>
						<mask id="rgcookies-header-bite-mask">
							<rect x="0" y="0" width="256" height="256" fill="white"/>
							<circle cx="182" cy="80" r="35" fill="black"/>
							<circle cx="206" cy="115" r="26" fill="black"/>
							<circle cx="175" cy="168" r="37.5" fill="black"/>
						</mask>
						<clipPath id="rgcookies-header-inner-clip">
							<circle cx="122" cy="126" r="73.5"/>
						</clipPath>
					</defs>
					<g mask="url(#rgcookies-header-bite-mask)">
						<circle cx="122" cy="126" r="80" fill="#d97706"/>
						<circle cx="122" cy="126" r="73.5" fill="#f5b82e"/>
						<g clip-path="url(#rgcookies-header-inner-clip)">
							<circle cx="128" cy="132" r="73.5" fill="#fbd051"/>
							<circle cx="125" cy="129" r="69" fill="#f5b82e"/>
							<path d="M 164 56 A 70 70 0 0 1 112 199 A 73.5 73.5 0 0 0 195.5 126 A 73.5 73.5 0 0 0 164 56 Z" fill="#e59a15"/>
						</g>
						<circle cx="129" cy="84" r="12" fill="#5a270f"/>
						<circle cx="126" cy="81" r="4" fill="#753617"/>
						<circle cx="91" cy="101" r="15" fill="#5a270f"/>
						<circle cx="87" cy="97" r="5" fill="#753617"/>
						<circle cx="118" cy="129" r="15.5" fill="#5a270f"/>
						<circle cx="114" cy="125" r="5" fill="#753617"/>
						<circle cx="84" cy="143" r="14" fill="#5a270f"/>
						<circle cx="80" cy="139" r="4.6" fill="#753617"/>
						<circle cx="112" cy="166" r="12.5" fill="#5a270f"/>
						<circle cx="109" cy="163" r="4.2" fill="#753617"/>
						<circle cx="152" cy="146" r="13" fill="#5a270f"/>
						<circle cx="148.5" cy="142.5" r="4.3" fill="#753617"/>
					</g>
					<circle cx="175" cy="168" r="30.5" fill="#0ebd81"/>
					<path d="M 151 154 A 27 27 0 0 1 199 154 A 28 26 0 0 0 151 154 Z" fill="#34d399" opacity="0.35"/>
					<path d="M 161.5 168.5 L 171 178 L 189.5 159.5" fill="none" stroke="#ffffff" stroke-width="7.5" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				<span>Cookiemator <small style="font-size:13px;color:#64748b;font-weight:normal;">v1.2.2 por <strong>RaMGoN</strong></small></span>
			</h1>
			<p style="margin-top:0;color:#475569;">Gestión avanzada de privacidad en 2 capas (<strong>Guía AEPD / RGPD</strong>) con <strong>Escáner Automático Periódico</strong> y bloqueo preventivo.</p>

			<?php if ( isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible" style="margin: 12px 0;">
					<p><strong>✅ Todos los cambios se han guardado correctamente.</strong></p>
				</div>
			<?php endif; ?>

			<h2 class="nav-tab-wrapper" id="rgcookies-tabs" style="margin-top:16px;">
				<a href="#tab-design" class="nav-tab nav-tab-active">🎨 Diseño, Logo y Fuentes</a>
				<a href="#tab-texts" class="nav-tab">📝 Textos y Política</a>
				<a href="#tab-links" class="nav-tab">🔗 Enlaces y Shortcodes</a>
				<a href="#tab-tracking" class="nav-tab">🛑 Bloqueo Preventivo & Seguimiento</a>
				<a href="#tab-scanner" class="nav-tab">🍪 Catálogo y Escáner (Manual / Auto)</a>
				<a href="#tab-audit" class="nav-tab">🛡️ Auditoría RGPD (BD)</a>
			</h2>

			<form method="post" action="options.php" id="rgcookies-settings-form">
				<?php settings_fields( 'rgcookies_group' ); ?>

				<!-- TAB 1: DISEÑO, LOGO, COLORES Y TIPOGRAFÍA -->
				<div id="tab-design" class="rgcookies-tab-content">
					<h3>Logotipo, Disposición del Banner Inicial (1ª Capa) y Panel de Ajustes (2ª Capa)</h3>
					<table class="form-table">
						<tr>
							<th>Logo en el Banner y Panel</th>
							<td>
								<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px;flex-wrap:wrap;">
									<input type="text" id="rgcookies_custom_logo_url" name="<?php echo esc_attr( $this->option_name ); ?>[custom_logo_url]" value="<?php echo esc_attr( $settings['custom_logo_url'] ); ?>" class="regular-text" placeholder="URL del logotipo de la web">
									<button type="button" class="button" id="rgcookies_upload_logo_btn">Seleccionar / Subir Logo</button>
								</div>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[use_site_logo]" value="1" <?php checked( '1', $settings['use_site_logo'] ); ?>>
									Usar automáticamente el logo del sitio de WordPress si el campo superior está vacío.
								</label>
								<p class="description">Altura máxima del logo: <input type="number" name="<?php echo esc_attr( $this->option_name ); ?>[logo_height]" value="<?php echo esc_attr( $settings['logo_height'] ); ?>" style="width:70px;" min="16" max="120"> px</p>
							</td>
						</tr>
						<tr>
							<th>Posición del Banner Inicial (1ª Capa)</th>
							<td>
								<select name="<?php echo esc_attr( $this->option_name ); ?>[banner_layout]">
									<option value="bottom_bar" <?php selected( $settings['banner_layout'], 'bottom_bar' ); ?>>Barra Inferior a Ancho Completo (Recomendado)</option>
									<option value="floating_left" <?php selected( $settings['banner_layout'], 'floating_left' ); ?>>Tarjeta Flotante Abajo a la Izquierda</option>
									<option value="floating_right" <?php selected( $settings['banner_layout'], 'floating_right' ); ?>>Tarjeta Flotante Abajo a la Derecha</option>
									<option value="center_card" <?php selected( $settings['banner_layout'], 'center_card' ); ?>>Tarjeta Centrada con Fondo Oscurecido</option>
								</select>
								<p class="description">Este es el aviso inicial que salta al entrar en la web con los botones <strong>1º Aceptar todas</strong>, <strong>2º Rechazar todas</strong> (mismo tamaño y color) y <strong>3º Ajustes</strong>.</p>
							</td>
						</tr>
						<tr>
							<th>Tamaño del Panel de Ajustes (2ª Capa)</th>
							<td>
								<select name="<?php echo esc_attr( $this->option_name ); ?>[banner_size]">
									<option value="compact" <?php selected( $settings['banner_size'], 'compact' ); ?>>Compacto (560px de ancho)</option>
									<option value="medium" <?php selected( $settings['banner_size'], 'medium' ); ?>>Estándar Multi-pestaña (740px de ancho)</option>
									<option value="wide" <?php selected( $settings['banner_size'], 'wide' ); ?>>Amplio (900px de ancho)</option>
								</select>
								<p class="description">Es la ventana emergente detallada (con botón <code>✕</code> arriba a la derecha) que se abre al pulsar en "Ajustes".</p>
							</td>
						</tr>
						<tr>
							<th>Fuente y Tipografía</th>
							<td>
								<select name="<?php echo esc_attr( $this->option_name ); ?>[font_family]">
									<option value="inherit" <?php selected( $settings['font_family'], 'inherit' ); ?>>Heredar automáticamente la fuente de la web (Por defecto)</option>
									<option value="Inter" <?php selected( $settings['font_family'], 'Inter' ); ?>>Inter</option>
									<option value="Poppins" <?php selected( $settings['font_family'], 'Poppins' ); ?>>Poppins</option>
									<option value="Roboto" <?php selected( $settings['font_family'], 'Roboto' ); ?>>Roboto</option>
									<option value="Montserrat" <?php selected( $settings['font_family'], 'Montserrat' ); ?>>Montserrat</option>
									<option value="system-ui" <?php selected( $settings['font_family'], 'system-ui' ); ?>>System UI Nativa</option>
								</select>
							</td>
						</tr>
					</table>

					<hr>
					<h3>Colores del Banner, Pestañas Superiores y Botones</h3>
					<table class="form-table">
						<tr>
							<th>Fondo y Texto General del Banner / Panel</th>
							<td>
								<div class="rgcookies-color-grid">
									<label class="rgcookies-color-item">Fondo General: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[banner_bg_color]" value="<?php echo esc_attr( $settings['banner_bg_color'] ); ?>"></label>
									<label class="rgcookies-color-item">Texto General: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[banner_text_color]" value="<?php echo esc_attr( $settings['banner_text_color'] ); ?>"></label>
								</div>
							</td>
						</tr>
						<tr>
							<th>Botones Principales Iguales<br><small style="font-weight:normal;color:#64748b;">("Aceptar todas" y "Rechazar todas" - Mismo color y tamaño)</small></th>
							<td>
								<div class="rgcookies-color-grid">
									<label class="rgcookies-color-item">Fondo Normal: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[primary_color]" value="<?php echo esc_attr( $settings['primary_color'] ); ?>"></label>
									<label class="rgcookies-color-item">Fondo Hover / Activo: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[primary_hover_color]" value="<?php echo esc_attr( $settings['primary_hover_color'] ); ?>"></label>
									<label class="rgcookies-color-item">Texto: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[primary_text_color]" value="<?php echo esc_attr( $settings['primary_text_color'] ); ?>"></label>
								</div>
							</td>
						</tr>
						<tr>
							<th>Botón de Configuración (3er lugar)<br><small style="font-weight:normal;color:#64748b;">("Ajustes" en el banner y "Guardar selección" en el panel)</small></th>
							<td>
								<div class="rgcookies-color-grid">
									<label class="rgcookies-color-item">Fondo Normal: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[secondary_bg_color]" value="<?php echo esc_attr( $settings['secondary_bg_color'] ); ?>"></label>
									<label class="rgcookies-color-item">Fondo Hover / Activo: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[secondary_hover_color]" value="<?php echo esc_attr( $settings['secondary_hover_color'] ); ?>"></label>
									<label class="rgcookies-color-item">Texto: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[secondary_text_color]" value="<?php echo esc_attr( $settings['secondary_text_color'] ); ?>"></label>
								</div>
							</td>
						</tr>
						<tr>
							<th>Pestañas Superiores del Panel<br><small style="font-weight:normal;color:#64748b;">("Consentimiento", "Detalles", "Acerca de las cookies")</small></th>
							<td>
								<div style="margin-bottom:10px;">
									<strong style="display:inline-block;width:150px;font-size:13px;">Estado Normal:</strong>
									<div class="rgcookies-color-grid" style="display:inline-flex;">
										<label class="rgcookies-color-item">Fondo: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[tab_bg_color]" value="<?php echo esc_attr( $settings['tab_bg_color'] ); ?>"></label>
										<label class="rgcookies-color-item">Texto: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[tab_text_color]" value="<?php echo esc_attr( $settings['tab_text_color'] ); ?>"></label>
									</div>
								</div>
								<div style="margin-bottom:10px;">
									<strong style="display:inline-block;width:150px;font-size:13px;">Al pasar ratón (Hover):</strong>
									<div class="rgcookies-color-grid" style="display:inline-flex;">
										<label class="rgcookies-color-item">Fondo Hover: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[tab_hover_bg_color]" value="<?php echo esc_attr( $settings['tab_hover_bg_color'] ); ?>"></label>
										<label class="rgcookies-color-item">Texto Hover: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[tab_hover_text_color]" value="<?php echo esc_attr( $settings['tab_hover_text_color'] ); ?>"></label>
									</div>
								</div>
								<div>
									<strong style="display:inline-block;width:150px;font-size:13px;">Pestaña Activa:</strong>
									<div class="rgcookies-color-grid" style="display:inline-flex;">
										<label class="rgcookies-color-item">Fondo Activo: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[tab_active_bg_color]" value="<?php echo esc_attr( $settings['tab_active_bg_color'] ); ?>"></label>
										<label class="rgcookies-color-item">Texto Activo: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[tab_active_text_color]" value="<?php echo esc_attr( $settings['tab_active_text_color'] ); ?>"></label>
										<label class="rgcookies-color-item">Línea Inferior: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[tab_active_border_color]" value="<?php echo esc_attr( $settings['tab_active_border_color'] ); ?>"></label>
									</div>
								</div>
							</td>
						</tr>
						<tr>
							<th>Color de Interruptores (Switches) Activados</th>
							<td>
								<div class="rgcookies-color-grid">
									<label class="rgcookies-color-item">Switch Activo: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[toggle_active_color]" value="<?php echo esc_attr( $settings['toggle_active_color'] ); ?>"></label>
								</div>
							</td>
						</tr>
					</table>

					<hr>
					<h3>Radios de Esquinas (Border Radius) y Bordes (1ª y 2ª Capa)</h3>
					<table class="form-table">
						<tr>
							<th>Radios de la 1ª Capa (Banner Inicial)</th>
							<td>
								<div class="rgcookies-color-grid">
									<label class="rgcookies-color-item">Radio del Contenedor del Banner: <input type="number" name="<?php echo esc_attr( $this->option_name ); ?>[banner_border_radius]" value="<?php echo esc_attr( $settings['banner_border_radius'] ); ?>" style="width:70px;" min="0" max="60"> px</label>
									<label class="rgcookies-color-item">Radio de Botones (1ª Capa): <input type="number" name="<?php echo esc_attr( $this->option_name ); ?>[banner_btn_border_radius]" value="<?php echo esc_attr( $settings['banner_btn_border_radius'] ); ?>" style="width:70px;" min="0" max="60"> px</label>
								</div>
								<p class="description">Por defecto: <strong>14 px</strong> para el contenedor del banner (en tarjetas flotantes/centradas; la barra inferior ocupa el ancho completo) y <strong>8 px</strong> para los botones de primera capa.</p>
							</td>
						</tr>
						<tr>
							<th>Radios de la 2ª Capa (Panel de Ajustes)</th>
							<td>
								<div class="rgcookies-color-grid">
									<label class="rgcookies-color-item">Radio de la Ventana Modal: <input type="number" name="<?php echo esc_attr( $this->option_name ); ?>[modal_border_radius]" value="<?php echo esc_attr( $settings['modal_border_radius'] ); ?>" style="width:70px;" min="0" max="60"> px</label>
									<label class="rgcookies-color-item">Radio de Botones (2ª Capa): <input type="number" name="<?php echo esc_attr( $this->option_name ); ?>[modal_btn_border_radius]" value="<?php echo esc_attr( $settings['modal_btn_border_radius'] ); ?>" style="width:70px;" min="0" max="60"> px</label>
								</div>
								<p class="description">Por defecto: <strong>14 px</strong> para la ventana emergente de segunda capa y <strong>8 px</strong> para sus botones.</p>
							</td>
						</tr>
						<tr>
							<th>Grosor y Color de los Bordes</th>
							<td>
								<div class="rgcookies-color-grid">
									<label class="rgcookies-color-item">Grosor del Borde: <input type="number" name="<?php echo esc_attr( $this->option_name ); ?>[border_width]" value="<?php echo esc_attr( $settings['border_width'] ); ?>" style="width:70px;" min="0" max="10"> px</label>
									<label class="rgcookies-color-item">Color Borde Banner / Modal: <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[border_color]" value="<?php echo esc_attr( $settings['border_color'] ); ?>"></label>
									<label class="rgcookies-color-item">Color Borde Botón Secundario ("Ajustes"): <input type="color" name="<?php echo esc_attr( $this->option_name ); ?>[secondary_border_color]" value="<?php echo esc_attr( $settings['secondary_border_color'] ); ?>"></label>
								</div>
								<p class="description">Configura el grosor (por defecto <strong>1 px</strong>) y el color de los bordes del banner, del panel modal y del botón de configuración.</p>
							</td>
						</tr>
					</table>
				</div>

				<!-- TAB 2: TEXTOS Y PÁGINA DE POLÍTICA DE COOKIES -->
				<div id="tab-texts" class="rgcookies-tab-content" style="display:none;">
					<h3>Textos del Banner y del Panel de Configuración</h3>
					<table class="form-table">
						<tr>
							<th>Título Principal</th>
							<td><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[banner_title]" value="<?php echo esc_attr( $settings['banner_title'] ); ?>" class="large-text"></td>
						</tr>
						<tr>
							<th>Texto del Banner Inicial y Pestaña "Consentimiento"</th>
							<td><textarea name="<?php echo esc_attr( $this->option_name ); ?>[banner_text]" rows="3" class="large-text"><?php echo esc_textarea( $settings['banner_text'] ); ?></textarea></td>
						</tr>
						<tr>
							<th>Texto Pestaña "Acerca de las cookies"</th>
							<td><textarea name="<?php echo esc_attr( $this->option_name ); ?>[about_cookies_text]" rows="4" class="large-text"><?php echo esc_textarea( $settings['about_cookies_text'] ); ?></textarea></td>
						</tr>
						<tr>
							<th>Textos de los Botones<br><small style="font-weight:normal;color:#64748b;">(Puedes personalizar libremente el texto de cada botón)</small></th>
							<td>
								<div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:14px;">
									<label><strong>1º Botón Aceptar:</strong><br><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[btn_accept_text]" value="<?php echo esc_attr( $settings['btn_accept_text'] ); ?>" class="regular-text" style="width:100%;"></label>
									<label><strong>2º Botón Rechazar:</strong><br><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[btn_reject_text]" value="<?php echo esc_attr( $settings['btn_reject_text'] ); ?>" class="regular-text" style="width:100%;"></label>
									<label><strong>3º Botón Ajustes (abre el panel):</strong><br><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[btn_settings_text]" value="<?php echo esc_attr( $settings['btn_settings_text'] ); ?>" class="regular-text" style="width:100%;"></label>
									<label><strong>Botón Guardar Selección (en panel):</strong><br><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[btn_selection_text]" value="<?php echo esc_attr( $settings['btn_selection_text'] ); ?>" class="regular-text" style="width:100%;"></label>
								</div>
							</td>
						</tr>
					</table>

					<hr>
					<h3>Enlace a la Página de Política de Cookies</h3>
					<table class="form-table">
						<tr>
							<th>Seleccionar Página de Política de Cookies</th>
							<td>
								<select name="<?php echo esc_attr( $this->option_name ); ?>[cookie_policy_page_id]">
									<option value="0">-- Seleccionar una página de WordPress --</option>
									<?php foreach ( $pages as $p ) : ?>
										<option value="<?php echo esc_attr( $p->ID ); ?>" <?php selected( $settings['cookie_policy_page_id'], $p->ID ); ?>>
											<?php echo esc_html( $p->post_title ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<?php
								$current_policy_url = $this->get_cookie_policy_url( $settings );
								if ( $current_policy_url ) :
								?>
									<a href="<?php echo esc_url( $current_policy_url ); ?>" target="_blank" class="button button-small" style="margin-left:8px;">Ver página actual ↗</a>
								<?php endif; ?>
								<p class="description" style="margin-top:8px;">O introduce una URL personalizada: <input type="url" name="<?php echo esc_attr( $this->option_name ); ?>[cookie_policy_custom_url]" value="<?php echo esc_attr( $settings['cookie_policy_custom_url'] ); ?>" class="regular-text" placeholder="/politica-de-cookies/"></p>
							</td>
						</tr>
						<tr>
							<th>Texto del Enlace a la Política</th>
							<td><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[cookie_policy_link_text]" value="<?php echo esc_attr( $settings['cookie_policy_link_text'] ); ?>" class="regular-text"></td>
						</tr>
					</table>
				</div>

				<!-- TAB 3: GUÍA INTERNA DE ENLACES Y SHORTCODES -->
				<div id="tab-links" class="rgcookies-tab-content" style="display:none;">
					<h3>🔗 Cómo enlazar el Panel de Cookies y mostrar la Tabla en tu Web</h3>
					<p>Puedes permitir al usuario reabrir el panel de configuración desde tu página de <strong>Política de Cookies</strong> o el pie de página con estas opciones:</p>

					<div style="display:grid;grid-template-columns:1fr;gap:16px;margin-top:18px;">
						<div style="background:#f8fafc;border:1px solid #cbd5e1;padding:18px;border-radius:8px;">
							<h4 style="margin-top:0;color:#0f172a;">1. Shortcode para Enlace de Reapertura del Panel</h4>
							<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
								<code id="sc-link-code" style="padding:8px 12px;background:#fff;border:1px solid #cbd5e1;border-radius:4px;font-size:13px;">[rgcookies_link text="Haga clic aquí para cambiar o retirar su consentimiento de cookies"]</code>
								<button type="button" class="button rgcookies-copy-btn" data-copy-target="sc-link-code">📋 Copiar Shortcode</button>
							</div>
						</div>

						<div style="background:#f8fafc;border:1px solid #cbd5e1;padding:18px;border-radius:8px;">
							<h4 style="margin-top:0;color:#0f172a;">2. Enlace directo para Menús de WordPress o Botones (URL Ancla)</h4>
							<div style="display:flex;gap:10px;align-items:center;margin-bottom:10px;flex-wrap:wrap;">
								<code id="sc-url-code" style="padding:8px 12px;background:#fff;border:1px solid #cbd5e1;border-radius:4px;font-size:13px;">#cambiar-cookies</code>
								<button type="button" class="button rgcookies-copy-btn" data-copy-target="sc-url-code">📋 Copiar URL</button>
							</div>
							<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
								<code id="sc-html-code" style="padding:8px 12px;background:#fff;border:1px solid #cbd5e1;border-radius:4px;font-size:13px;">&lt;a href="#cambiar-cookies" class="rgcookies-open-preferences"&gt;Configurar Cookies&lt;/a&gt;</code>
								<button type="button" class="button rgcookies-copy-btn" data-copy-target="sc-html-code">📋 Copiar HTML</button>
							</div>
						</div>

						<div style="background:#f8fafc;border:1px solid #cbd5e1;padding:18px;border-radius:8px;">
							<h4 style="margin-top:0;color:#0f172a;">3. Shortcode de Declaración Completa de Cookies</h4>
							<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
								<code id="sc-decl-code" style="padding:8px 12px;background:#fff;border:1px solid #cbd5e1;border-radius:4px;font-size:13px;">[rgcookies_declaration]</code>
								<button type="button" class="button rgcookies-copy-btn" data-copy-target="sc-decl-code">📋 Copiar Shortcode</button>
							</div>
						</div>
					</div>
				</div>

				<!-- TAB 4: BLOQUEO PREVENTIVO, CÓDIGOS DE SEGUIMIENTO, CONSENT MODE V2 E IFRAMES -->
				<div id="tab-tracking" class="rgcookies-tab-content" style="display:none;">
					<h3>🛑 Bloqueo Preventivo Total de Cookies y Scripts No Necesarios</h3>
					<table class="form-table">
						<tr>
							<th>Bloqueo Preventivo Automático</th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[strict_auto_block]" value="1" <?php checked( '1', $settings['strict_auto_block'] ); ?>>
									<strong>Bloquear automáticamente scripts y cookies no esenciales hasta que el usuario acepte.</strong>
								</label>
							</td>
						</tr>
					</table>

					<hr>
					<h3>Integración Directa de Plataformas de Seguimiento</h3>
					<table class="form-table">
						<tr>
							<th>ID de Analítica Web (GA4)</th>
							<td><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[ga4_id]" value="<?php echo esc_attr( $settings['ga4_id'] ); ?>" placeholder="G-XXXXXXXXXX" class="regular-text"></td>
						</tr>
						<tr>
							<th>ID de Gestor de Etiquetas (GTM)</th>
							<td><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[gtm_id]" value="<?php echo esc_attr( $settings['gtm_id'] ); ?>" placeholder="GTM-XXXXXXX" class="regular-text"></td>
						</tr>
						<tr>
							<th>ID de Conversiones Publicitarias (AW)</th>
							<td><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[gads_id]" value="<?php echo esc_attr( $settings['gads_id'] ); ?>" placeholder="AW-XXXXXXXXX" class="regular-text"></td>
						</tr>
						<tr>
							<th>ID de Píxel Social</th>
							<td><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[fb_pixel_id]" value="<?php echo esc_attr( $settings['fb_pixel_id'] ); ?>" placeholder="123456789012345" class="regular-text"></td>
						</tr>
						<tr>
							<th>ID de Píxel de Vídeo Social</th>
							<td><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[tiktok_pixel_id]" value="<?php echo esc_attr( $settings['tiktok_pixel_id'] ); ?>" placeholder="CXXXXXXXXXXXXXXX" class="regular-text"></td>
						</tr>
						<tr>
							<th>Partner ID Red Profesional</th>
							<td><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[linkedin_partner_id]" value="<?php echo esc_attr( $settings['linkedin_partner_id'] ); ?>" placeholder="1234567" class="regular-text"></td>
						</tr>
						<tr>
							<th>Project ID Mapa de Calor</th>
							<td><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[clarity_id]" value="<?php echo esc_attr( $settings['clarity_id'] ); ?>" placeholder="abcdefghij" class="regular-text"></td>
						</tr>
						<tr>
							<th>Site ID Analítica de Comportamiento</th>
							<td><input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[hotjar_id]" value="<?php echo esc_attr( $settings['hotjar_id'] ); ?>" placeholder="1234567" class="regular-text"></td>
						</tr>
					</table>

					<hr>
					<h3>Consent Mode v2 y Bloqueo de Iframes</h3>
					<table class="form-table">
						<tr>
							<th>Consent Mode v2</th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[enable_gcm_v2]" value="1" <?php checked( '1', $settings['enable_gcm_v2'] ); ?>> Activar señales de Consent Mode v2 nativo en <code>&lt;head&gt;</code></label><br>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[gcm_url_passthrough]" value="1" <?php checked( '1', $settings['gcm_url_passthrough'] ); ?>> Activar <code>url_passthrough</code></label><br>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[gcm_ads_redaction]" value="1" <?php checked( '1', $settings['gcm_ads_redaction'] ); ?>> Activar <code>ads_data_redaction</code></label>
							</td>
						</tr>
						<tr>
							<th>Bloqueo Automático de Iframes</th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[block_iframes]" value="1" <?php checked( '1', $settings['block_iframes'] ); ?>> Bloquear vídeos externos y mapas interactivos hasta aceptar Marketing.</label>
								<br><br>
								<textarea name="<?php echo esc_attr( $this->option_name ); ?>[iframe_placeholder]" rows="2" class="large-text"><?php echo esc_textarea( $settings['iframe_placeholder'] ); ?></textarea>
							</td>
						</tr>
						<tr>
							<th>Scripts Adicionales de Preferencias</th>
							<td><textarea name="<?php echo esc_attr( $this->option_name ); ?>[preferences_scripts]" rows="3" class="large-text rgcookies-code-textarea" placeholder=""><?php echo esc_textarea( $settings['preferences_scripts'] ); ?></textarea></td>
						</tr>
						<tr>
							<th>Scripts Adicionales de Estadísticas</th>
							<td><textarea name="<?php echo esc_attr( $this->option_name ); ?>[analytics_scripts]" rows="3" class="large-text" style="font-family:monospace;" placeholder=""><?php echo esc_textarea( $settings['analytics_scripts'] ); ?></textarea></td>
						</tr>
						<tr>
							<th>Scripts Adicionales de Marketing</th>
							<td><textarea name="<?php echo esc_attr( $this->option_name ); ?>[marketing_scripts]" rows="3" class="large-text" style="font-family:monospace;" placeholder=""><?php echo esc_textarea( $settings['marketing_scripts'] ); ?></textarea></td>
						</tr>
					</table>
				</div>

				<!-- TAB 5: ESCÁNER AUTOMÁTICO + FRECUENCIA CRON + EDITOR MANUAL -->
				<div id="tab-scanner" class="rgcookies-tab-content" style="display:none;">
					<h3>🍪 Catálogo y Escáner (Frecuencia Automática + Edición Manual)</h3>
					<p>Configura la frecuencia con la que WordPress revisará automáticamente la web en segundo plano, o pulsa el botón para forzar un escaneo manual en este instante.</p>

					<table class="form-table" style="background:#f8fafc;border:1px solid #e2e8f0;padding:10px 16px;border-radius:6px;margin-bottom:20px;">
						<tr>
							<th style="width:240px;padding-left:14px;">Frecuencia del Escáner Automático</th>
							<td>
								<select name="<?php echo esc_attr( $this->option_name ); ?>[scan_frequency]" style="min-width:220px;">
									<option value="daily" <?php selected( $settings['scan_frequency'], 'daily' ); ?>>Cada día (Diario)</option>
									<option value="weekly" <?php selected( $settings['scan_frequency'], 'weekly' ); ?>>Una vez por semana (Semanal - Por defecto)</option>
									<option value="monthly" <?php selected( $settings['scan_frequency'], 'monthly' ); ?>>Una vez al mes (Mensual)</option>
									<option value="never" <?php selected( $settings['scan_frequency'], 'never' ); ?>>Nunca</option>
								</select>
								<p class="description" style="margin-top:6px;">⏱️ <strong>Última vez que se escaneó la web:</strong> <span id="rgcookies-last-scan-label" style="color:#0f172a;font-weight:600;"><?php echo esc_html( $settings['last_scan_time'] ); ?></span></p>
							</td>
						</tr>
					</table>

					<div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:16px 0;">
						<button type="button" class="button button-secondary" id="rgcookies-scan-btn">🔍 Escanear Web Ahora</button>
						<button type="button" class="button button-primary" id="rgcookies-add-cookie-btn" style="background:#10b981;border-color:#059669;">➕ Añadir Cookie Manualmente</button>
						<span id="rgcookies-scan-status" style="margin-left:8px;font-weight:600;"></span>
					</div>

					<div class="rgcookies-admin-table-wrap">
						<table class="widefat striped rgcookies-cookies-editor-table" id="rgcookies-cookies-editor">
							<thead>
								<tr>
									<th style="width:15%;">Nombre Cookie</th>
									<th style="width:13%;">Categoría</th>
									<th style="width:15%;">Proveedor</th>
									<th style="width:26%;">Propósito / Descripción</th>
									<th style="width:10%;">Duración</th>
									<th style="width:9%;">Tipo</th>
									<th style="width:8%;text-align:center;">Origen</th>
									<th style="width:4%;text-align:center;">Acción</th>
								</tr>
							</thead>
							<tbody id="rgcookies-cookies-tbody">
								<?php
								$catalog_cookies = ! empty( $settings['scanned_cookies'] ) && is_array( $settings['scanned_cookies'] )
									? $settings['scanned_cookies']
									: $this->get_default_cookie_catalog();

								foreach ( $catalog_cookies as $idx => $cookie ) :
									$c_name     = isset( $cookie['name'] ) ? $cookie['name'] : '';
									$c_cat      = $this->normalize_category_slug( isset( $cookie['category'] ) ? $cookie['category'] : 'necessary' );
									$c_provider = isset( $cookie['provider'] ) ? $cookie['provider'] : '';
									$c_desc     = isset( $cookie['desc'] ) ? $cookie['desc'] : '';
									$c_duration = isset( $cookie['duration'] ) ? $cookie['duration'] : '1 año';
									$c_type     = isset( $cookie['type'] ) ? $cookie['type'] : 'HTTP Cookie';
									$c_origin   = isset( $cookie['origin'] ) ? $cookie['origin'] : 'auto';
								?>
									<tr class="rgcookies-cookie-row">
										<td>
											<input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[scanned_cookies][<?php echo intval( $idx ); ?>][name]" value="<?php echo esc_attr( $c_name ); ?>" placeholder="Ej: _ga" required>
											<input type="hidden" name="<?php echo esc_attr( $this->option_name ); ?>[scanned_cookies][<?php echo intval( $idx ); ?>][origin]" value="<?php echo esc_attr( $c_origin ); ?>">
										</td>
										<td>
											<select name="<?php echo esc_attr( $this->option_name ); ?>[scanned_cookies][<?php echo intval( $idx ); ?>][category]">
												<option value="necessary" <?php selected( $c_cat, 'necessary' ); ?>>Necesarias</option>
												<option value="preferences" <?php selected( $c_cat, 'preferences' ); ?>>Preferencias</option>
												<option value="analytics" <?php selected( $c_cat, 'analytics' ); ?>>Estadísticas</option>
												<option value="marketing" <?php selected( $c_cat, 'marketing' ); ?>>Marketing</option>
											</select>
										</td>
										<td>
											<input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[scanned_cookies][<?php echo intval( $idx ); ?>][provider]" value="<?php echo esc_attr( $c_provider ); ?>" placeholder="Ej: Google / Propia">
										</td>
										<td>
											<input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[scanned_cookies][<?php echo intval( $idx ); ?>][desc]" value="<?php echo esc_attr( $c_desc ); ?>" placeholder="Explica para qué sirve esta cookie...">
										</td>
										<td>
											<input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[scanned_cookies][<?php echo intval( $idx ); ?>][duration]" value="<?php echo esc_attr( $c_duration ); ?>" placeholder="Ej: 1 año / Sesión">
										</td>
										<td>
											<input type="text" name="<?php echo esc_attr( $this->option_name ); ?>[scanned_cookies][<?php echo intval( $idx ); ?>][type]" value="<?php echo esc_attr( $c_type ); ?>" placeholder="HTTP Cookie">
										</td>
										<td style="text-align:center;">
											<span class="rgcookies-origin-badge" style="display:inline-block;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:600;background:<?php echo ( 'manual' === $c_origin ) ? '#dbeafe;color:#1e40af;' : '#f1f5f9;color:#475569;'; ?>">
												<?php echo ( 'manual' === $c_origin ) ? 'Manual' : 'Auto'; ?>
											</span>
										</td>
										<td style="text-align:center;">
											<button type="button" class="button rgcookies-remove-cookie-row" title="Eliminar esta cookie" style="color:#dc2626;border-color:#fca5a5;background:#fef2f2;">✕</button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<p class="description" style="margin-top:8px;">💡 Recuerda pulsar en <strong>"Guardar todos los cambios"</strong> abajo si añades, editas o eliminas filas manualmente.</p>

					<hr style="margin:28px 0 20px 0;">
					<h4>👁️ Vista Previa Agrupada</h4>
					<div id="rgcookies-scan-results" style="margin-top:14px;">
						<?php echo wp_kses( $this->render_grouped_cookie_declaration_html( $settings['scanned_cookies'], true ), $this->get_allowed_declaration_kses() ); ?>
					</div>
				</div>

				<!-- TAB 6: AUDITORÍA RGPD -->
				<div id="tab-audit" class="rgcookies-tab-content" style="display:none;">
					<h3>Registro de Consentimientos para Auditorías RGPD</h3>
					<table class="form-table">
						<tr>
							<th>Guardar Registro en Base de Datos</th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[enable_audit_log]" value="1" <?php checked( '1', $settings['enable_audit_log'] ); ?>>
									Registrar cada consentimiento con IP anonimizada y UUID en <code><?php echo esc_html( $this->get_table_name() ); ?></code>.
								</label>
							</td>
						</tr>
					</table>

					<?php
					$export_url = wp_nonce_url( admin_url( 'admin.php?page=cookiemator&rgcookies_action=export_csv' ), 'rgcookies_audit_action' );
					$clear_url  = wp_nonce_url( admin_url( 'admin.php?page=cookiemator&rgcookies_action=clear_logs' ), 'rgcookies_audit_action' );
					?>
					<div style="margin: 15px 0; display:flex; gap:10px; flex-wrap:wrap;">
						<a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary">📥 Descargar CSV de Auditoría</a>
						<a href="<?php echo esc_url( $clear_url ); ?>" class="button" onclick="return confirm('¿Seguro que deseas vaciar todo el historial de consentimientos?');" style="color:#b91c1c;border-color:#b91c1c;">🗑️ Vaciar Historial</a>
					</div>

					<?php $this->render_audit_log_table(); ?>
				</div>

				<?php submit_button( 'Guardar todos los cambios' ); ?>
			</form>
		</div>

		
		<?php
	}

	private function render_audit_log_table() {
		global $wpdb;
		$expected_table = $this->get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $expected_table ) ) !== $expected_table ) {
			echo '<p><em>La tabla de auditoría aún no está inicializada.</em></p>';
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rgcookies_consent_logs" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$logs  = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}rgcookies_consent_logs ORDER BY created_at DESC LIMIT 100", ARRAY_A );

		echo '<p><strong>Total de registros almacenados:</strong> ' . esc_html( $total ) . ' (mostrando los últimos 100)</p>';

		if ( empty( $logs ) ) {
			echo '<p><em>Aún no se han registrado consentimientos de usuarios.</em></p>';
			return;
		}

		echo '<div class="rgcookies-admin-table-wrap">';
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th style="width:13%;">Fecha y Hora</th>';
		echo '<th style="width:20%;">UUID Consentimiento</th>';
		echo '<th style="width:11%;">IP Anonimizada</th>';
		echo '<th style="width:14%;">Estado</th>';
		echo '<th style="width:20%;">Categorías</th>';
		echo '<th style="width:22%;">Consent Mode v2</th>';
		echo '</tr></thead><tbody>';

		foreach ( $logs as $row ) {
			echo '<tr>';
			echo '<td>' . esc_html( $row['created_at'] ) . '</td>';
			echo '<td><code>' . esc_html( $row['consent_id'] ) . '</code></td>';
			echo '<td><code>' . esc_html( $row['ip_anon'] ) . '</code></td>';
			echo '<td><strong>' . esc_html( $row['consent_status'] ) . '</strong></td>';
			echo '<td><code style="font-size:11px;">' . esc_html( $row['categories'] ) . '</code></td>';
			echo '<td><code style="font-size:11px;">' . esc_html( $row['gcm_state'] ) . '</code></td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		echo '</div>';
	}

	public function get_all_scannable_urls( $limit = 150 ) {
		$urls = [ home_url( '/' ) ];

		$public_post_types = get_post_types( [ 'public' => true ], 'names' );
		unset( $public_post_types['attachment'] );
		if ( empty( $public_post_types ) ) {
			$public_post_types = [ 'page', 'post' ];
		}

		$pages = get_posts( [
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'fields'         => 'ids',
		] );
		foreach ( $pages as $pid ) {
			$p_url = get_permalink( $pid );
			if ( $p_url ) {
				$urls[] = $p_url;
			}
		}

		$other_types = array_diff( array_values( $public_post_types ), [ 'page' ] );
		if ( ! empty( $other_types ) ) {
			$other_posts = get_posts( [
				'post_type'      => array_values( $other_types ),
				'post_status'    => 'publish',
				'posts_per_page' => 60,
				'fields'         => 'ids',
			] );
			foreach ( $other_posts as $pid ) {
				$p_url = get_permalink( $pid );
				if ( $p_url ) {
					$urls[] = $p_url;
				}
			}
		}

		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( [ 'shop', 'cart', 'checkout', 'myaccount' ] as $wc_page ) {
				$wc_id = wc_get_page_id( $wc_page );
				if ( $wc_id > 0 ) {
					$wc_url = get_permalink( $wc_id );
					if ( $wc_url ) {
						$urls[] = $wc_url;
					}
				}
			}
		}

		$urls = array_values( array_unique( array_filter( $urls ) ) );
		if ( $limit > 0 && count( $urls ) > $limit ) {
			$urls = array_slice( $urls, 0, $limit );
		}
		return $urls;
	}

	public function ajax_get_scan_urls() {
		check_ajax_referer( 'rgcookies_scan_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Permisos insuficientes.' ] );
		}

		$urls = $this->get_all_scannable_urls( 150 );
		wp_send_json_success( [
			'urls'  => $urls,
			'total' => count( $urls ),
		] );
	}

	public function ajax_run_scanner() {
		check_ajax_referer( 'rgcookies_scan_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Permisos insuficientes.' ] );
		}

		$existing_raw = isset( $_POST['existing_cookies'] ) ? sanitize_textarea_field( wp_unslash( $_POST['existing_cookies'] ) ) : '';
		$browser_cookies = [];
		$browser_cookies_raw = isset( $_POST['browser_cookies'] ) ? sanitize_textarea_field( wp_unslash( $_POST['browser_cookies'] ) ) : '';
		if ( '' !== $browser_cookies_raw ) {
			$decoded = json_decode( $browser_cookies_raw, true );
			if ( is_array( $decoded ) ) {
				foreach ( $decoded as $k => $v ) {
					$c_name = is_int( $k ) ? sanitize_text_field( (string) $v ) : sanitize_text_field( (string) $k );
					if ( '' !== $c_name ) {
						$browser_cookies[ $c_name ] = true;
					}
				}
			}
		}

		$client_html_sigs = [];
		if ( isset( $_POST['client_html_sigs'] ) ) {
			$raw_sigs = sanitize_textarea_field( wp_unslash( $_POST['client_html_sigs'] ) );
			$decoded_sigs = json_decode( $raw_sigs, true );
			if ( is_array( $decoded_sigs ) ) {
				$client_html_sigs = array_map( 'sanitize_text_field', $decoded_sigs );
			}
		}

		$batch_urls = [];
		if ( isset( $_POST['scan_urls'] ) ) {
			$raw_urls = sanitize_textarea_field( wp_unslash( $_POST['scan_urls'] ) );
			$decoded_urls = json_decode( $raw_urls, true );
			if ( is_array( $decoded_urls ) ) {
				foreach ( $decoded_urls as $u ) {
					$clean_u = esc_url_raw( $u );
					if ( $clean_u ) {
						$batch_urls[] = $clean_u;
					}
				}
			}
		}

		$client_storage = [];
		if ( isset( $_POST['client_storage'] ) ) {
			$raw_storage = sanitize_textarea_field( wp_unslash( $_POST['client_storage'] ) );
			$decoded_storage = json_decode( $raw_storage, true );
			if ( is_array( $decoded_storage ) ) {
				foreach ( $decoded_storage as $st_item ) {
					if ( is_array( $st_item ) && ! empty( $st_item['name'] ) ) {
						$client_storage[] = [
							'name' => sanitize_text_field( (string) $st_item['name'] ),
							'type' => isset( $st_item['type'] ) ? sanitize_text_field( (string) $st_item['type'] ) : 'Local Storage',
						];
					}
				}
			}
		}

		$merge_previous = ! empty( $_POST['merge_previous'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['merge_previous'] ) );

		$result = $this->perform_deep_scan( $existing_raw, $browser_cookies, $batch_urls, $merge_previous, $client_html_sigs, $client_storage );
		wp_send_json_success( [
			'html'           => $result['html'],
			'cookies'        => $result['cookies'],
			'last_scan_time' => $result['last_scan_time'],
			'scanned_count'  => $result['scanned_count'],
		] );
	}

	public function run_automated_background_scan() {
		$settings = $this->get_settings();
		if ( isset( $settings['scan_frequency'] ) && 'never' === $settings['scan_frequency'] ) {
			$this->reschedule_cron( 'never' );
			return;
		}
		$urls = $this->get_all_scannable_urls( 20 );
		$this->perform_deep_scan( '', [], $urls, false, [] );
	}

	private function perform_deep_scan( $existing_json = '', $browser_cookies = [], $target_urls = [], $merge_previous = false, $client_html_sigs = [], $client_storage = [] ) {
		$settings = $this->get_settings();
		$host     = wp_parse_url( home_url(), PHP_URL_HOST );

		$preserved_cookies = [];
		$existing_cookies  = ! empty( $existing_json ) ? json_decode( $existing_json, true ) : ( isset( $settings['scanned_cookies'] ) ? $settings['scanned_cookies'] : [] );

		if ( is_array( $existing_cookies ) ) {
			foreach ( $existing_cookies as $c_item ) {
				if ( ! empty( $c_item['name'] ) ) {
					$origin = isset( $c_item['origin'] ) ? $c_item['origin'] : 'auto';
					if ( 'manual' === $origin || $merge_previous ) {
						$name = sanitize_text_field( $c_item['name'] );
						$preserved_cookies[ $name ] = [
							'name'     => $name,
							'category' => $this->normalize_category_slug( isset( $c_item['category'] ) ? $c_item['category'] : 'necessary' ),
							'provider' => sanitize_text_field( isset( $c_item['provider'] ) ? $c_item['provider'] : $host ),
							'desc'     => sanitize_text_field( isset( $c_item['desc'] ) ? $c_item['desc'] : '' ),
							'duration' => sanitize_text_field( isset( $c_item['duration'] ) ? $c_item['duration'] : '1 año' ),
							'type'     => sanitize_text_field( isset( $c_item['type'] ) ? $c_item['type'] : 'HTTP Cookie' ),
							'origin'   => ( 'manual' === $origin ) ? 'manual' : 'auto',
						];
					}
				}
			}
		}

		// Garantizar que todas las cookies manuales previamente guardadas en ajustes se mantengan siempre intactas
		if ( ! empty( $settings['scanned_cookies'] ) && is_array( $settings['scanned_cookies'] ) ) {
			foreach ( $settings['scanned_cookies'] as $saved_c ) {
				if ( ! empty( $saved_c['name'] ) && isset( $saved_c['origin'] ) && 'manual' === $saved_c['origin'] ) {
					$m_name = sanitize_text_field( $saved_c['name'] );
					if ( ! isset( $preserved_cookies[ $m_name ] ) ) {
						$preserved_cookies[ $m_name ] = [
							'name'     => $m_name,
							'category' => $this->normalize_category_slug( isset( $saved_c['category'] ) ? $saved_c['category'] : 'necessary' ),
							'provider' => sanitize_text_field( isset( $saved_c['provider'] ) ? $saved_c['provider'] : $host ),
							'desc'     => sanitize_text_field( isset( $saved_c['desc'] ) ? $saved_c['desc'] : '' ),
							'duration' => sanitize_text_field( isset( $saved_c['duration'] ) ? $saved_c['duration'] : '1 año' ),
							'type'     => sanitize_text_field( isset( $saved_c['type'] ) ? $saved_c['type'] : 'HTTP Cookie' ),
							'origin'   => 'manual',
						];
					}
				}
			}
		}

		$detected = $preserved_cookies;

		if ( ! isset( $detected['rgcookies_consent'] ) ) {
			$detected['rgcookies_consent'] = [
				'name'     => 'rgcookies_consent',
				'category' => 'necessary',
				'provider' => $host,
				'desc'     => 'Almacena el estado de consentimiento de cookies del usuario para el dominio actual y su ID de auditoría RGPD.',
				'duration' => '180 días',
				'type'     => 'HTTP Cookie',
				'origin'   => 'auto',
			];
		}

		if ( ! empty( $target_urls ) && is_array( $target_urls ) ) {
			$urls_to_scan = $target_urls;
		} else {
			$urls_to_scan = $this->get_all_scannable_urls( 25 );
		}

		$combined_html    = implode( "\n", $client_html_sigs );
		$response_cookies = [];
		$has_cloudflare   = ! empty( $_SERVER['HTTP_CF_RAY'] ) || ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] );

		foreach ( $urls_to_scan as $scan_url ) {
			$fetch_url = add_query_arg( 'rgcookies_scan', '1', $scan_url );
			$res = wp_remote_get( esc_url_raw( $fetch_url ), [
				'timeout'             => 10,
				'redirection'         => 3,
				'limit_response_size' => 1048576,
				'sslverify'           => false,
				'headers'             => [
					'User-Agent'    => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36 Cookiemator-Scanner/1.2.2',
					'Accept'        => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
					'Cache-Control' => 'no-cache',
				],
			] );

			if ( ! is_wp_error( $res ) && 200 <= (int) wp_remote_retrieve_response_code( $res ) && 400 > (int) wp_remote_retrieve_response_code( $res ) ) {
				$combined_html .= "\n" . wp_remote_retrieve_body( $res );

				$server_header = (string) wp_remote_retrieve_header( $res, 'server' );
				$cf_ray_header = (string) wp_remote_retrieve_header( $res, 'cf-ray' );
				if ( false !== stripos( $server_header, 'cloudflare' ) || '' !== $cf_ray_header ) {
					$has_cloudflare = true;
				}

				$cookies_header = wp_remote_retrieve_cookies( $res );
				if ( is_array( $cookies_header ) ) {
					foreach ( $cookies_header as $rc ) {
						if ( ! empty( $rc->name ) ) {
							$response_cookies[] = $rc->name;
						}
					}
				}
			} else {
				$post_id = url_to_postid( $scan_url );
				if ( $post_id > 0 ) {
					$post_obj = get_post( $post_id );
					if ( $post_obj ) {
						$combined_html .= "\n" . $post_obj->post_content;
					}
					$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
					if ( is_string( $elementor_data ) && '' !== $elementor_data ) {
						$combined_html .= "\n" . $elementor_data;
					}
				}
			}
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$db_contents = $wpdb->get_col( "SELECT post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page', 'post', 'product', 'elementor_library') LIMIT 80" );
		if ( is_array( $db_contents ) ) {
			$combined_html .= "\n" . implode( "\n", $db_contents );
		}

		$combined_html .= "\n" . $settings['preferences_scripts'] . "\n" . $settings['analytics_scripts'] . "\n" . $settings['marketing_scripts'];

		// --- DETECCIÓN POR PLUGINS ACTIVOS Y SERVICIOS EN EL HTML ---

		// WooCommerce (Carrito, sesión, historial de productos y avisos)
		if ( class_exists( 'WooCommerce' ) ) {
			$detected['woocommerce_items_in_cart']   = [ 'name' => 'woocommerce_items_in_cart', 'category' => 'necessary', 'provider' => $host . ' (WooCommerce)', 'desc' => 'Ayuda a WooCommerce a determinar cuándo cambia el contenido del carrito.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			$detected['woocommerce_cart_hash']       = [ 'name' => 'woocommerce_cart_hash', 'category' => 'necessary', 'provider' => $host . ' (WooCommerce)', 'desc' => 'Ayuda a WooCommerce a detectar cambios en los datos del carrito.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			$detected['wp_woocommerce_session_*']    = [ 'name' => 'wp_woocommerce_session_*', 'category' => 'necessary', 'provider' => $host . ' (WooCommerce)', 'desc' => 'Contiene un código único para cada cliente para vincular su carrito en la base de datos.', 'duration' => '2 días', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			$detected['woocommerce_recently_viewed'] = [ 'name' => 'woocommerce_recently_viewed', 'category' => 'preferences', 'provider' => $host . ' (WooCommerce)', 'desc' => 'Registra los productos vistos recientemente para mostrarlos en los widgets de la tienda.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			$detected['store_notice*']               = [ 'name' => 'store_notice*', 'category' => 'preferences', 'provider' => $host . ' (WooCommerce)', 'desc' => 'Permite recordar si el usuario ha cerrado el aviso informativo superior de la tienda.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
		}

		// Cloudflare (CDN, Firewall y gestión de bots)
		if ( $has_cloudflare || false !== stripos( $combined_html, 'challenges.cloudflare.com' ) || false !== stripos( $combined_html, 'cdn-cgi/' ) ) {
			if ( ! isset( $detected['__cf_bm'] ) ) {
				$detected['__cf_bm'] = [ 'name' => '__cf_bm', 'category' => 'necessary', 'provider' => 'Cloudflare', 'desc' => 'Cookie de seguridad utilizada para distinguir entre tráfico humano y bots automatizados.', 'duration' => '30 minutos', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
			if ( false !== stripos( $combined_html, 'challenges.cloudflare.com' ) && ! isset( $detected['cf_clearance'] ) ) {
				$detected['cf_clearance'] = [ 'name' => 'cf_clearance', 'category' => 'necessary', 'provider' => 'Cloudflare Turnstile', 'desc' => 'Almacena la prueba de superación del desafío de seguridad anti-bots de Cloudflare.', 'duration' => '1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		// Wordfence Security
		if ( defined( 'WORDFENCE_VERSION' ) || class_exists( 'wordfence' ) ) {
			if ( ! isset( $detected['wfwaf-authcookie-*'] ) ) {
				$detected['wfwaf-authcookie-*'] = [ 'name' => 'wfwaf-authcookie-*', 'category' => 'necessary', 'provider' => $host . ' (Wordfence)', 'desc' => 'Cookie de seguridad utilizada por el firewall de Wordfence para verificar los permisos del usuario antes de cargar WordPress.', 'duration' => '1 día', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		// Contact Form 7
		if ( defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7' ) || false !== stripos( $combined_html, 'wpcf7-form' ) ) {
			if ( ! isset( $detected['wpcf7_*'] ) ) {
				$detected['wpcf7_*'] = [ 'name' => 'wpcf7_*', 'category' => 'necessary', 'provider' => $host . ' (Contact Form 7)', 'desc' => 'Cookie técnica empleada para el envío seguro, validación y protección antispam en los formularios de contacto.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		// MailerLite (Plugin oficial o formularios/scripts embebidos)
		if ( defined( 'MAILERLITE_VERSION' ) || class_exists( 'MailerLite_Forms' ) || false !== stripos( $combined_html, 'mailerlite.com' ) || false !== stripos( $combined_html, 'ml_account' ) || false !== stripos( $combined_html, 'ml-form-embedContainer' ) ) {
			if ( ! isset( $detected['mailerlite:webform:shown:*'] ) ) {
				$detected['mailerlite:webform:shown:*'] = [ 'name' => 'mailerlite:webform:shown:*', 'category' => 'preferences', 'provider' => 'MailerLite', 'desc' => 'Controla la frecuencia con la que se muestran los formularios emergentes de suscripción para no repetirlos al usuario.', 'duration' => 'Persistente', 'type' => 'Local Storage', 'origin' => 'auto' ];
			}
			if ( ! isset( $detected['ml_guid'] ) ) {
				$detected['ml_guid'] = [ 'name' => 'ml_guid', 'category' => 'marketing', 'provider' => 'MailerLite', 'desc' => 'Identificador único utilizado por MailerLite para medir conversiones y suscripciones en formularios y boletines.', 'duration' => '1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		// Elementor / Elementor Pro (Almacenamiento local de sesiones, popups y estado de widgets)
		if ( defined( 'ELEMENTOR_VERSION' ) || false !== stripos( $combined_html, 'elementor-element' ) ) {
			if ( ! isset( $detected['elementor'] ) ) {
				$detected['elementor'] = [ 'name' => 'elementor', 'category' => 'necessary', 'provider' => $host . ' (Elementor)', 'desc' => 'Almacena el estado de visualización de ventanas emergentes (popups) y sesiones de interacción en el diseño de la página.', 'duration' => 'Persistente', 'type' => 'Local Storage', 'origin' => 'auto' ];
			}
		}

		// Multi-idioma y Caché
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$detected['wp-wpml_current_language'] = [ 'name' => 'wp-wpml_current_language', 'category' => 'preferences', 'provider' => $host . ' (WPML)', 'desc' => 'Almacena el idioma actual seleccionado por el visitante.', 'duration' => '1 día', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
		}
		if ( defined( 'POLYLANG_VERSION' ) ) {
			$detected['pll_language'] = [ 'name' => 'pll_language', 'category' => 'preferences', 'provider' => $host . ' (Polylang)', 'desc' => 'Recuerda el idioma seleccionado por el usuario al navegar.', 'duration' => '1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
		}
		if ( defined( 'LSCWP_V' ) ) {
			$detected['_lscache_vary'] = [ 'name' => '_lscache_vary', 'category' => 'necessary', 'provider' => $host . ' (LiteSpeed Cache)', 'desc' => 'Cookie técnica para servir la versión en caché correcta de la página.', 'duration' => '2 días', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
		}

		// Analítica y Marketing externos
		if ( ! empty( $settings['ga4_id'] ) || ! empty( $settings['gtm_id'] ) || false !== stripos( $combined_html, 'googletagmanager.com' ) || false !== stripos( $combined_html, 'google-analytics.com' ) || false !== stripos( $combined_html, 'gtag(' ) ) {
			if ( ! isset( $detected['_ga'] ) ) {
				$detected['_ga'] = [ 'name' => '_ga', 'category' => 'analytics', 'provider' => 'Google Analytics', 'desc' => 'Registra una identificación única para generar datos estadísticos sobre el uso del sitio web.', 'duration' => '2 años', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
			if ( ! isset( $detected['_ga_*'] ) ) {
				$detected['_ga_*'] = [ 'name' => '_ga_*', 'category' => 'analytics', 'provider' => 'Google Analytics 4', 'desc' => 'Utilizada para conservar el estado de la sesión e interacciones analíticas.', 'duration' => '1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
			if ( ! isset( $detected['_gid'] ) ) {
				$detected['_gid'] = [ 'name' => '_gid', 'category' => 'analytics', 'provider' => 'Google Analytics', 'desc' => 'Registra una identificación única para generar datos estadísticos diarios sobre la navegación.', 'duration' => '24 horas', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		if ( ! empty( $settings['gads_id'] ) || false !== stripos( $combined_html, 'googleadservices.com' ) || false !== stripos( $combined_html, 'googlesyndication.com' ) || false !== stripos( $combined_html, 'AW-' ) ) {
			if ( ! isset( $detected['_gcl_au'] ) ) {
				$detected['_gcl_au'] = [ 'name' => '_gcl_au', 'category' => 'marketing', 'provider' => 'Google Ads', 'desc' => 'Mide la eficiencia publicitaria y las conversiones a través de la web.', 'duration' => '3 meses', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		if ( ! empty( $settings['fb_pixel_id'] ) || false !== stripos( $combined_html, 'connect.facebook.net' ) || false !== stripos( $combined_html, 'fbevents' ) || false !== stripos( $combined_html, 'fbq(' ) ) {
			if ( ! isset( $detected['_fbp'] ) ) {
				$detected['_fbp'] = [ 'name' => '_fbp', 'category' => 'marketing', 'provider' => 'Meta Platforms (Facebook Pixel)', 'desc' => 'Utilizada para proporcionar productos publicitarios y seguimiento de conversiones en redes sociales.', 'duration' => '3 meses', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		if ( ! empty( $settings['clarity_id'] ) || false !== stripos( $combined_html, 'clarity.ms' ) ) {
			if ( ! isset( $detected['_clck / _clsk'] ) ) {
				$detected['_clck / _clsk'] = [ 'name' => '_clck / _clsk', 'category' => 'analytics', 'provider' => 'Microsoft Clarity', 'desc' => 'Conserva el ID de sesión de usuario para mapas de calor.', 'duration' => '1 año / 1 día', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		if ( ! empty( $settings['hotjar_id'] ) || false !== stripos( $combined_html, 'static.hotjar.com' ) ) {
			if ( ! isset( $detected['_hjSessionUser_*'] ) ) {
				$detected['_hjSessionUser_*'] = [ 'name' => '_hjSessionUser_*', 'category' => 'analytics', 'provider' => 'Hotjar', 'desc' => 'Cookie estadística que se establece cuando un usuario accede a una página con mapa de calor.', 'duration' => '1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		if ( ! empty( $settings['tiktok_pixel_id'] ) || false !== stripos( $combined_html, 'analytics.tiktok.com' ) ) {
			if ( ! isset( $detected['_ttp'] ) ) {
				$detected['_ttp'] = [ 'name' => '_ttp', 'category' => 'marketing', 'provider' => 'TikTok', 'desc' => 'Mide y mejora el rendimiento de las campañas publicitarias en TikTok.', 'duration' => '13 meses', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		if ( ! empty( $settings['linkedin_partner_id'] ) || false !== stripos( $combined_html, 'snap.licdn.com' ) ) {
			if ( ! isset( $detected['bcookie / li_gc'] ) ) {
				$detected['bcookie / li_gc'] = [ 'name' => 'bcookie / li_gc', 'category' => 'marketing', 'provider' => 'LinkedIn', 'desc' => 'Seguimiento de contenido integrado y analítica publicitaria en LinkedIn.', 'duration' => '1 año / 6 meses', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		if ( false !== stripos( $combined_html, 'youtube.com/embed' ) || false !== stripos( $combined_html, 'youtube-nocookie.com' ) || false !== stripos( $combined_html, 'youtu.be' ) ) {
			if ( ! isset( $detected['YSC / VISITOR_INFO1_LIVE'] ) ) {
				$detected['YSC / VISITOR_INFO1_LIVE'] = [ 'name' => 'YSC / VISITOR_INFO1_LIVE', 'category' => 'marketing', 'provider' => 'YouTube (Google)', 'desc' => 'Estadísticas de vídeos incrustados de YouTube y cálculo de ancho de banda.', 'duration' => 'Sesión / 180 días', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		if ( false !== stripos( $combined_html, 'player.vimeo.com' ) ) {
			if ( ! isset( $detected['vuid'] ) ) {
				$detected['vuid'] = [ 'name' => 'vuid', 'category' => 'marketing', 'provider' => 'Vimeo', 'desc' => 'Recopila datos sobre las visitas del usuario al reproductor de vídeo incrustado de Vimeo.', 'duration' => '2 años', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		if ( false !== stripos( $combined_html, 'google.com/maps' ) || false !== stripos( $combined_html, 'maps.google' ) ) {
			if ( ! isset( $detected['NID'] ) ) {
				$detected['NID'] = [ 'name' => 'NID', 'category' => 'marketing', 'provider' => 'Google Maps', 'desc' => 'Recuerda preferencias de usuario al visualizar mapas interactivos de Google.', 'duration' => '6 meses', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		if ( false !== stripos( $combined_html, 'google.com/recaptcha' ) || false !== stripos( $combined_html, 'gstatic.com/recaptcha' ) ) {
			if ( ! isset( $detected['_GRECAPTCHA'] ) ) {
				$detected['_GRECAPTCHA'] = [ 'name' => '_GRECAPTCHA', 'category' => 'necessary', 'provider' => 'Google reCAPTCHA', 'desc' => 'Protege los formularios contra el spam y bots automatizados.', 'duration' => '6 meses', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		if ( false !== stripos( $combined_html, 'stripe.com' ) ) {
			if ( ! isset( $detected['__stripe_mid / __stripe_sid'] ) ) {
				$detected['__stripe_mid / __stripe_sid'] = [ 'name' => '__stripe_mid / __stripe_sid', 'category' => 'necessary', 'provider' => 'Stripe', 'desc' => 'Prevención del fraude y procesamiento seguro de pagos en Stripe.', 'duration' => '1 año / 30 min', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		// --- INSPECCIÓN DE COOKIES EN VIVO (NAVEGADOR + CABECERAS HTTP + $_COOKIE) ---
		$all_live_cookies = array_unique( array_merge( array_keys( $browser_cookies ), array_keys( $_COOKIE ), $response_cookies ) );

		foreach ( $all_live_cookies as $c_name ) {
			$c_name = sanitize_text_field( (string) $c_name );
			if ( empty( $c_name ) || is_numeric( $c_name ) || isset( $detected[ $c_name ] ) || 'wpgdpr_consent' === $c_name ) {
				continue;
			}

			// WordPress Core
			if ( 'wordpress_test_cookie' === $c_name ) {
				$detected[ $c_name ] = [ 'name' => 'wordpress_test_cookie', 'category' => 'necessary', 'provider' => $host, 'desc' => 'Cookie técnica utilizada por WordPress para comprobar si el navegador tiene las cookies activadas.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				continue;
			}
			if ( 0 === strpos( $c_name, 'wordpress_logged_in_' ) ) {
				$key = 'wordpress_logged_in_*';
				if ( ! isset( $detected[ $key ] ) ) {
					$detected[ $key ] = [ 'name' => $key, 'category' => 'necessary', 'provider' => $host, 'desc' => 'Cookie técnica de WordPress que indica cuándo has iniciado sesión.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				}
				continue;
			}
			if ( 0 === strpos( $c_name, 'wordpress_sec_' ) ) {
				$key = 'wordpress_sec_*';
				if ( ! isset( $detected[ $key ] ) ) {
					$detected[ $key ] = [ 'name' => $key, 'category' => 'necessary', 'provider' => $host, 'desc' => 'Cookie de seguridad de WordPress para autenticar sesiones.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				}
				continue;
			}
			if ( 0 === strpos( $c_name, 'wp-settings-' ) ) {
				$key = 'wp-settings-*';
				if ( ! isset( $detected[ $key ] ) ) {
					$detected[ $key ] = [ 'name' => $key, 'category' => 'preferences', 'provider' => $host, 'desc' => 'Permite recordar las preferencias de visualización del usuario en WordPress.', 'duration' => '1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				}
				continue;
			}

			// WooCommerce dinámicas
			if ( 0 === strpos( $c_name, 'wp_woocommerce_session_' ) ) {
				$key = 'wp_woocommerce_session_*';
				if ( ! isset( $detected[ $key ] ) ) {
					$detected[ $key ] = [ 'name' => $key, 'category' => 'necessary', 'provider' => $host . ' (WooCommerce)', 'desc' => 'Gestiona los datos del carrito de compra en WooCommerce.', 'duration' => '2 días', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				}
				continue;
			}
			if ( 0 === strpos( $c_name, 'store_notice' ) ) {
				$key = 'store_notice*';
				if ( ! isset( $detected[ $key ] ) ) {
					$detected[ $key ] = [ 'name' => $key, 'category' => 'preferences', 'provider' => $host . ' (WooCommerce)', 'desc' => 'Recuerda si el usuario ha cerrado el aviso informativo superior de la tienda.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				}
				continue;
			}
			if ( 'woocommerce_recently_viewed' === $c_name ) {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'preferences', 'provider' => $host . ' (WooCommerce)', 'desc' => 'Registra los productos vistos recientemente por el visitante.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				continue;
			}
			if ( 0 === strpos( $c_name, 'woocommerce_' ) || 0 === strpos( $c_name, 'wc_' ) ) {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'necessary', 'provider' => $host . ' (WooCommerce)', 'desc' => 'Ayuda a WooCommerce a gestionar el carrito y las preferencias de compra.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				continue;
			}

			// Cloudflare dinámicas
			if ( '__cf_bm' === $c_name || '__cflb' === $c_name || 'cf_clearance' === $c_name || 0 === strpos( $c_name, '__cf' ) ) {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'necessary', 'provider' => 'Cloudflare', 'desc' => 'Cookie técnica de seguridad y equilibrio de carga utilizada para proteger el sitio frente a bots maliciosos.', 'duration' => '30 minutos / 1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				continue;
			}

			// Wordfence dinámicas
			if ( 0 === strpos( $c_name, 'wfwaf-authcookie-' ) ) {
				$key = 'wfwaf-authcookie-*';
				if ( ! isset( $detected[ $key ] ) ) {
					$detected[ $key ] = [ 'name' => $key, 'category' => 'necessary', 'provider' => $host . ' (Wordfence)', 'desc' => 'Cookie de seguridad utilizada por el firewall de Wordfence para validar la autenticación.', 'duration' => '1 día', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				}
				continue;
			}
			if ( 0 === strpos( $c_name, 'wf_loginalerted_' ) || 0 === strpos( $c_name, 'wfCBLBypass' ) ) {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'necessary', 'provider' => $host . ' (Wordfence)', 'desc' => 'Cookie de seguridad de Wordfence para alertas de inicio de sesión y control de acceso.', 'duration' => '1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				continue;
			}

			// Contact Form 7 dinámicas
			if ( 0 === strpos( $c_name, 'wpcf7_' ) ) {
				$key = 'wpcf7_*';
				if ( ! isset( $detected[ $key ] ) ) {
					$detected[ $key ] = [ 'name' => $key, 'category' => 'necessary', 'provider' => $host . ' (Contact Form 7)', 'desc' => 'Cookie técnica utilizada para el envío y validación de formularios de contacto.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				}
				continue;
			}

			// MailerLite dinámicas
			if ( 0 === strpos( $c_name, 'ml_' ) || 0 === strpos( $c_name, 'mailerlite' ) ) {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'marketing', 'provider' => 'MailerLite', 'desc' => 'Cookie utilizada por MailerLite para gestionar suscripciones, formularios y seguimiento de conversiones.', 'duration' => '1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				continue;
			}

			// Elementor dinámicas
			if ( 'elementor' === $c_name || 0 === strpos( $c_name, 'elementor_' ) ) {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'necessary', 'provider' => $host . ' (Elementor)', 'desc' => 'Almacena el estado de interacción de ventanas emergentes y elementos visuales del sitio.', 'duration' => 'Sesión / Persistente', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				continue;
			}

			// GA4 dinámicas
			if ( 0 === strpos( $c_name, '_ga_' ) ) {
				$key = '_ga_*';
				if ( ! isset( $detected[ $key ] ) ) {
					$detected[ $key ] = [ 'name' => $key, 'category' => 'analytics', 'provider' => 'Google Analytics 4', 'desc' => 'Utilizada para conservar el estado de la sesión e interacciones.', 'duration' => '1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
				}
				continue;
			}

			// Resto de prefijos conocidos
			if ( 0 === strpos( $c_name, 'pll_' ) || 0 === strpos( $c_name, 'wp-wpml_' ) || 0 === strpos( $c_name, 'icl_' ) ) {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'preferences', 'provider' => $host, 'desc' => 'Almacena la preferencia de idioma seleccionada.', 'duration' => '1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			} elseif ( 0 === strpos( $c_name, '_lscache_' ) || 0 === strpos( $c_name, 'litespeed_' ) ) {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'necessary', 'provider' => $host . ' (LiteSpeed Cache)', 'desc' => 'Cookie técnica utilizada por el servidor de caché para optimizar la entrega de la web.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			} elseif ( 0 === strpos( $c_name, 'joinchat_' ) || 0 === strpos( $c_name, 'qlwapp' ) ) {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'preferences', 'provider' => $host . ' (Widget WhatsApp)', 'desc' => 'Recuerda las interacciones con el botón de WhatsApp.', 'duration' => '1 día', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			} elseif ( 0 === strpos( $c_name, 'wssplashchk' ) ) {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'preferences', 'provider' => $host, 'desc' => 'Controla la visualización de pantallas de bienvenida o avisos iniciales en el sitio web.', 'duration' => 'Sesión', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			} elseif ( 0 === strpos( $c_name, '_ga' ) || 0 === strpos( $c_name, '_gid' ) || 0 === strpos( $c_name, '_gat' ) || 0 === strpos( $c_name, '_hj' ) || 0 === strpos( $c_name, '_cl' ) || 0 === strpos( $c_name, '_pk_' ) ) {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'analytics', 'provider' => 'Servicio de Analítica Web', 'desc' => 'Cookie estadística detectada automáticamente.', 'duration' => '1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			} elseif ( 0 === strpos( $c_name, '_fb' ) || 0 === strpos( $c_name, '_gcl' ) || 0 === strpos( $c_name, '_tt' ) || false !== strpos( $c_name, 'ads' ) ) {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'marketing', 'provider' => 'Servicio de Publicidad Digital', 'desc' => 'Cookie publicitaria detectada automáticamente.', 'duration' => '3 meses', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			} else {
				$detected[ $c_name ] = [ 'name' => $c_name, 'category' => 'preferences', 'provider' => $host, 'desc' => 'Cookie detectada automáticamente en el sitio web.', 'duration' => 'Sesión / Variable', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		// --- DETECCIÓN DE SERVICIOS SAAS / WIDGETS ADICIONALES EN RED O DOM ---
		if ( false !== stripos( $combined_html, 'hs-scripts.com' ) || false !== stripos( $combined_html, 'hubspot.com' ) ) {
			if ( ! isset( $detected['__hstc / hubspotutk'] ) ) {
				$detected['__hstc / hubspotutk'] = [ 'name' => '__hstc / hubspotutk', 'category' => 'marketing', 'provider' => 'HubSpot (hubspot.com)', 'desc' => 'Cookies principales de seguimiento de visitantes, sesiones y formularios de HubSpot.', 'duration' => '6 meses', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}
		if ( false !== stripos( $combined_html, 'sibautomation.com' ) || false !== stripos( $combined_html, 'brevo.com' ) ) {
			if ( ! isset( $detected['sib_cuid'] ) ) {
				$detected['sib_cuid'] = [ 'name' => 'sib_cuid', 'category' => 'marketing', 'provider' => 'Brevo (brevo.com)', 'desc' => 'Cookie de automatización y seguimiento de interacción en formularios y campañas de Brevo.', 'duration' => '6 meses', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}
		if ( false !== stripos( $combined_html, 'tracker.metricool.com' ) || false !== stripos( $combined_html, 'metricool' ) ) {
			if ( ! isset( $detected['metricool_tracker'] ) ) {
				$detected['metricool_tracker'] = [ 'name' => 'metricool_tracker', 'category' => 'analytics', 'provider' => 'Metricool (metricool.com)', 'desc' => 'Registra métricas estadísticas de tráfico y navegación en el sitio web.', 'duration' => 'Sesión / 1 año', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}
		if ( false !== stripos( $combined_html, 'calendly.com' ) ) {
			if ( ! isset( $detected['_calendly_session'] ) ) {
				$detected['_calendly_session'] = [ 'name' => '_calendly_session', 'category' => 'preferences', 'provider' => 'Calendly (calendly.com)', 'desc' => 'Mantiene la sesión y disponibilidad al interactuar con el calendario de reservas incrustado.', 'duration' => '21 días', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}
		if ( false !== stripos( $combined_html, 'tawk.to' ) ) {
			if ( ! isset( $detected['twk_idm_key'] ) ) {
				$detected['twk_idm_key'] = [ 'name' => 'twk_idm_key', 'category' => 'preferences', 'provider' => 'Tawk.to (tawk.to)', 'desc' => 'Permite recordar la conversación del visitante en el chat de atención al cliente.', 'duration' => '6 meses', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}
		if ( false !== stripos( $combined_html, 'crisp.chat' ) ) {
			if ( ! isset( $detected['crisp-client/*'] ) ) {
				$detected['crisp-client/*'] = [ 'name' => 'crisp-client/*', 'category' => 'preferences', 'provider' => 'Crisp Chat (crisp.chat)', 'desc' => 'Almacena el identificador de sesión del chat de soporte en vivo.', 'duration' => '6 meses', 'type' => 'HTTP Cookie', 'origin' => 'auto' ];
			}
		}

		// --- INSPECCIÓN DE ALMACENAMIENTO LOCAL (LOCAL STORAGE / SESSION STORAGE) ---
		if ( is_array( $client_storage ) ) {
			foreach ( $client_storage as $st ) {
				$st_name = isset( $st['name'] ) ? sanitize_text_field( $st['name'] ) : '';
				$st_type = isset( $st['type'] ) ? sanitize_text_field( $st['type'] ) : 'Local Storage';
				if ( '' === $st_name || isset( $detected[ $st_name ] ) ) {
					continue;
				}
				if ( 0 === strpos( $st_name, 'rgcookies_' ) ) {
					continue;
				}
				if ( 'elementor' === $st_name || 0 === strpos( $st_name, 'elementor' ) ) {
					$detected[ $st_name ] = [ 'name' => $st_name, 'category' => 'necessary', 'provider' => $host . ' (Elementor)', 'desc' => 'Almacena el estado de interacción de ventanas emergentes y sesiones de diseño en el navegador.', 'duration' => 'Persistente', 'type' => $st_type, 'origin' => 'auto' ];
				} elseif ( 0 === strpos( $st_name, 'wc_' ) || false !== stripos( $st_name, 'woocommerce' ) ) {
					$detected[ $st_name ] = [ 'name' => $st_name, 'category' => 'necessary', 'provider' => $host . ' (WooCommerce)', 'desc' => 'Almacenamiento técnico de fragmentos del carrito y estado de sesión de la tienda.', 'duration' => 'Sesión', 'type' => $st_type, 'origin' => 'auto' ];
				} elseif ( false !== stripos( $st_name, 'mailerlite' ) ) {
					$detected[ $st_name ] = [ 'name' => $st_name, 'category' => 'preferences', 'provider' => 'MailerLite', 'desc' => 'Controla la visualización de formularios emergentes de suscripción.', 'duration' => 'Persistente', 'type' => $st_type, 'origin' => 'auto' ];
				} else {
					$detected[ $st_name ] = [ 'name' => $st_name, 'category' => 'preferences', 'provider' => $host, 'desc' => 'Entrada de almacenamiento web detectada automáticamente en el navegador del visitante.', 'duration' => ( 'Session Storage' === $st_type ) ? 'Sesión' : 'Persistente', 'type' => $st_type, 'origin' => 'auto' ];
				}
			}
		}

		$settings['scanned_cookies'] = array_values( $detected );
		$settings['last_scan_time']  = current_time( 'd/m/Y H:i:s' );
		update_option( $this->option_name, $settings );

		$html = $this->render_grouped_cookie_declaration_html( $settings['scanned_cookies'], true );
		return [
			'html'           => $html,
			'cookies'        => $settings['scanned_cookies'],
			'last_scan_time' => $settings['last_scan_time'],
			'scanned_count'  => count( $urls_to_scan ),
		];
	}

	public function get_allowed_declaration_kses() {
		return [
			'div'     => [
				'class'            => true,
				'style'            => true,
				'onclick'          => true,
				'data-cat-section' => true,
			],
			'details' => [
				'class'            => true,
				'open'             => true,
				'data-cat-section' => true,
			],
			'summary' => [
				'class' => true,
			],
			'span'    => [
				'class' => true,
				'style' => true,
			],
			'strong'  => [],
			'em'      => [],
			'label'   => [
				'class' => true,
			],
			'input'   => [
				'type'     => true,
				'class'    => true,
				'data-cat' => true,
				'checked'  => true,
				'disabled' => true,
			],
			'p'       => [
				'class' => true,
				'style' => true,
			],
			'table'   => [
				'class' => true,
			],
			'thead'   => [],
			'tbody'   => [],
			'tr'      => [],
			'th'      => [
				'style' => true,
			],
			'td'      => [
				'style' => true,
			],
			'code'    => [
				'style' => true,
			],
			'a'       => [
				'href'   => true,
				'class'  => true,
				'target' => true,
				'rel'    => true,
				'style'  => true,
			],
		];
	}

	public function render_grouped_cookie_declaration_html( $cookies, $open_first = false ) {
		$cats_meta = $this->get_categories_meta();
		$grouped   = [
			'necessary'   => [],
			'preferences' => [],
			'analytics'   => [],
			'marketing'   => []
		];

		if ( empty( $cookies ) || ! is_array( $cookies ) ) {
			$cookies = $this->get_default_cookie_catalog();
		}

		foreach ( $cookies as $c ) {
			$slug = $this->normalize_category_slug( isset( $c['category'] ) ? $c['category'] : 'marketing' );
			$grouped[ $slug ][] = [
				'name'     => isset( $c['name'] ) ? $c['name'] : '-',
				'provider' => isset( $c['provider'] ) ? $c['provider'] : '-',
				'desc'     => isset( $c['desc'] ) ? $c['desc'] : '-',
				'duration' => isset( $c['duration'] ) ? $c['duration'] : '1 año',
				'type'     => isset( $c['type'] ) ? $c['type'] : 'HTTP Cookie',
			];
		}

		ob_start();
		?>
		<div class="rgcookies-declaration-wrapper">
			<?php
			$first = true;
			foreach ( $cats_meta as $slug => $meta ) :
				$list  = $grouped[ $slug ];
				$count = count( $list );
				$open  = ( $open_first && $first ) ? 'open' : '';
				$first = false;
				?>
				<details class="rgcookies-acc-item" <?php echo esc_attr( $open ); ?> data-cat-section="<?php echo esc_attr( $slug ); ?>">
					<summary class="rgcookies-acc-summary">
						<div class="rgcookies-acc-title-wrap">
							<span class="rgcookies-acc-chevron">▸</span>
							<strong><?php echo esc_html( $meta['label'] ); ?></strong>
							<span class="rgcookies-acc-badge"><?php echo intval( $count ); ?></span>
						</div>
						<?php if ( ! is_admin() ) : ?>
							<div class="rgcookies-acc-switch-wrap" onclick="event.stopPropagation();">
								<?php if ( $meta['required'] ) : ?>
									<span class="rgcookies-always-active">Siempre activas</span>
								<?php else : ?>
									<label class="rgcookies-switch">
										<input type="checkbox" class="rgcookies-sync-chk" data-cat="<?php echo esc_attr( $slug ); ?>">
										<span class="rgcookies-slider"></span>
									</label>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					</summary>
					<div class="rgcookies-acc-body">
						<p class="rgcookies-acc-desc"><?php echo esc_html( $meta['desc'] ); ?></p>
						<?php if ( $count > 0 ) : ?>
							<div class="rgcookies-table-scroll">
								<table class="rgcookies-cookie-table">
									<thead>
										<tr>
											<th>Nombre</th>
											<th>Proveedor</th>
											<th>Propósito</th>
											<th>Caducidad</th>
											<th>Tipo</th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $list as $cookie ) : ?>
											<tr>
												<td><code><?php echo esc_html( $cookie['name'] ); ?></code></td>
												<td><?php echo esc_html( $cookie['provider'] ); ?></td>
												<td><?php echo esc_html( $cookie['desc'] ); ?></td>
												<td><?php echo esc_html( $cookie['duration'] ); ?></td>
												<td><?php echo esc_html( $cookie['type'] ); ?></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php else : ?>
							<p style="font-size:12px;color:#64748b;margin:0;"><em>No utilizamos cookies de este tipo actualmente.</em></p>
						<?php endif; ?>
					</div>
				</details>
			<?php endforeach; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	public function shortcode_settings_link( $atts ) {
		$atts = shortcode_atts( [
			'text' => 'Cambiar o retirar su consentimiento de cookies'
		], $atts );

		return '<a href="#cambiar-cookies" class="rgcookies-open-preferences" style="text-decoration:underline;font-weight:600;cursor:pointer;">' . esc_html( $atts['text'] ) . '</a>';
	}

	public function shortcode_cookie_declaration() {
		$settings = $this->get_settings();
		$out  = '<div class="rgcookies-policy-declaration" style="margin:24px 0;">';
		$out .= '<p style="margin-bottom:14px;">En cualquier momento puede <a href="#cambiar-cookies" class="rgcookies-open-preferences" style="font-weight:600;text-decoration:underline;">cambiar o retirar su consentimiento desde aquí</a>.</p>';
		$out .= $this->render_grouped_cookie_declaration_html( $settings['scanned_cookies'], true );
		$out .= '</div>';
		return $out;
	}

	public function filter_oembed_iframes( $html, $url, $attr, $post_ID ) {
		return $this->filter_iframes_in_content( $html );
	}

	public function filter_iframes_in_content( $content ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_admin() || $this->is_scanner_request() ) {
			return $content;
		}
		$settings = $this->get_settings();
		if ( empty( $settings['block_iframes'] ) || '1' !== $settings['block_iframes'] ) {
			return $content;
		}

		$pattern = '/<iframe\b[^>]*src=["\']([^"\']+)["\'][^>]*><\/iframe>/is';
		return preg_replace_callback( $pattern, function( $matches ) use ( $settings ) {
			$full_iframe = $matches[0];

			if ( false !== strpos( $full_iframe, 'data-rgcookies-src' ) ) {
				return $full_iframe;
			}

			$modified_iframe = preg_replace(
				'/\bsrc=(["\'])([^"\']+)\1/i',
				'src="about:blank" data-rgcookies-src=$1$2$1 data-rgcookies-category="marketing"',
				$full_iframe
			);

			$placeholder_text = esc_html( $settings['iframe_placeholder'] );
			$color            = esc_attr( $settings['primary_color'] );
			$hover_color      = esc_attr( $settings['primary_hover_color'] );
			$text_color       = esc_attr( $settings['primary_text_color'] );

			$wrapper  = '<div class="rgcookies-iframe-wrapper" style="position:relative;min-height:260px;background:#1e293b;color:#f8fafc;border-radius:10px;overflow:hidden;margin:1.5em 0;display:flex;align-items:center;justify-content:center;text-align:center;">';
			$wrapper .= '<div class="rgcookies-iframe-Overlay" style="padding:24px;max-width:480px;z-index:2;">';
			$wrapper .= '<div style="font-size:32px;margin-bottom:10px;">🔒</div>';
			$wrapper .= '<p style="margin:0 0 16px 0;font-size:14px;line-height:1.5;color:#cbd5e1;">' . $placeholder_text . '</p>';
			$wrapper .= '<button type="button" class="rgcookies-unblock-iframe-btn" style="background:' . $color . ' !important;color:' . $text_color . ' !important;border:none !important;padding:10px 18px !important;border-radius:6px !important;cursor:pointer !important;font-weight:600 !important;font-size:14px !important;" onmouseover="this.style.setProperty(\'background\',\'' . $hover_color . '\',\'important\')" onmouseout="this.style.setProperty(\'background\',\'' . $color . '\',\'important\')">Aceptar cookies y cargar contenido</button>';
			$wrapper .= '</div>';
			$wrapper .= '<div class="rgcookies-iframe-target" style="display:none;width:100%;height:100%;">' . $modified_iframe . '</div>';
			$wrapper .= '</div>';

			return $wrapper;
		}, $content );
	}

	/**
	 * 6. RENDERIZADO EN 2 CAPAS:
	 *    - CAPA 1: BANNER INICIAL (#rgcookies-initial-banner) con orden: 1º Aceptar todas, 2º Rechazar todas, 3º Ajustes
	 *    - CAPA 2: PANEL MODAL DETALLADO (#rgcookies-backdrop) con cierre (X) arriba a la derecha
	 */
	public function render_cookie_banner() {
		if ( $this->is_scanner_request() ) {
			return;
		}
		$settings   = $this->get_settings();
		$logo_url   = $this->get_banner_logo_url( $settings );
		$policy_url = $this->get_cookie_policy_url( $settings );

		$modal_max_width = '740px';
		if ( 'compact' === $settings['banner_size'] ) {
			$modal_max_width = '560px';
		} elseif ( 'wide' === $settings['banner_size'] ) {
			$modal_max_width = '900px';
		}

		$font_rule = 'inherit';
		if ( 'inherit' !== $settings['font_family'] ) {
			$font_rule = "'" . esc_attr( $settings['font_family'] ) . "', system-ui, -apple-system, sans-serif";
		}

		$banner_layout = ! empty( $settings['banner_layout'] ) ? $settings['banner_layout'] : 'bottom_bar';

		$ajax_url = esc_url( admin_url( 'admin-ajax.php' ) );
		$nonce    = esc_js( wp_create_nonce( 'rgcookies_public_nonce' ) );

		$tracking_config = wp_json_encode( [
			'ga4'      => trim( (string) $settings['ga4_id'] ),
			'gtm'      => trim( (string) $settings['gtm_id'] ),
			'clarity'  => trim( (string) $settings['clarity_id'] ),
			'hotjar'   => intval( $settings['hotjar_id'] ),
			'gads'     => trim( (string) $settings['gads_id'] ),
			'fb'       => trim( (string) $settings['fb_pixel_id'] ),
			'tiktok'   => trim( (string) $settings['tiktok_pixel_id'] ),
			'linkedin' => trim( (string) $settings['linkedin_partner_id'] ),
		] );
		?>

		<!-- CAPA 1: BANNER INICIAL DE COOKIES (Orden: 1º Aceptar todas, 2º Rechazar todas, 3º Ajustes) -->
		<div id="rgcookies-initial-banner" class="rgcookies-layout-<?php echo esc_attr( $banner_layout ); ?>" role="region" aria-label="<?php echo esc_attr( $settings['banner_title'] ); ?>">
			<div class="rgcookies-banner-box">
				<div class="rgcookies-banner-inner">
					<div class="rgcookies-banner-content">
						<div class="rgcookies-banner-top-row">
							<?php if ( ! empty( $logo_url ) ) : ?>
								<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
							<?php endif; ?>
							<div class="rgcookies-banner-title"><?php echo esc_html( $settings['banner_title'] ); ?></div>
						</div>
						<p class="rgcookies-banner-text">
							<?php echo wp_kses_post( $this->format_banner_text_html( $settings, $policy_url ) ); ?>
						</p>
					</div>
					<div class="rgcookies-banner-actions">
						<button type="button" id="rgcookies-banner-accept" class="rgcookies-btn rgcookies-btn-equal"><?php echo esc_html( $settings['btn_accept_text'] ); ?></button>
						<button type="button" id="rgcookies-banner-reject" class="rgcookies-btn rgcookies-btn-equal"><?php echo esc_html( $settings['btn_reject_text'] ); ?></button>
						<button type="button" id="rgcookies-banner-settings" class="rgcookies-btn rgcookies-btn-secondary rgcookies-btn-settings-open"><?php echo esc_html( $settings['btn_settings_text'] ); ?></button>
					</div>
				</div>
			</div>
		</div>

		<!-- CAPA 2: PANEL / MODAL DE CONFIGURACIÓN DE COOKIES (Se abre al pulsar en Ajustes) -->
		<div id="rgcookies-backdrop" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( $settings['banner_title'] ); ?>">
			<div id="rgcookies-dialog">
				<div class="rgcookies-header">
					<div class="rgcookies-header-logo">
						<?php if ( ! empty( $logo_url ) ) : ?>
							<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
						<?php else : ?>
							<strong><?php echo esc_html( get_bloginfo( 'name' ) ); ?></strong>
						<?php endif; ?>
					</div>
					<div class="rgcookies-header-right">
						<?php if ( ! empty( $policy_url ) ) : ?>
							<div class="rgcookies-header-policy">
								<a href="<?php echo esc_url( $policy_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $settings['cookie_policy_link_text'] ); ?> ↗</a>
							</div>
						<?php endif; ?>
						<button type="button" id="rgcookies-close-modal" class="rgcookies-close-x" aria-label="Cerrar panel de configuración" title="Cerrar">✕</button>
					</div>
				</div>

				<div class="rgcookies-nav-tabs">
					<button type="button" class="rgcookies-nav-btn active" data-pane="rgcookies-pane-consent">Consentimiento</button>
					<button type="button" class="rgcookies-nav-btn" data-pane="rgcookies-pane-details">Detalles</button>
					<button type="button" class="rgcookies-nav-btn" data-pane="rgcookies-pane-about">Acerca de las cookies</button>
				</div>

				<div class="rgcookies-body">
					<div id="rgcookies-pane-consent" class="rgcookies-pane active">
						<div class="rgcookies-banner-title" style="font-weight:700;font-size:1.05rem;margin:0 0 8px 0;"><?php echo esc_html( $settings['banner_title'] ); ?></div>
						<p style="margin:0;"><?php echo wp_kses_post( $this->format_banner_text_html( $settings, $policy_url ) ); ?></p>

						<div class="rgcookies-quick-toggles">
							<div class="rgcookies-toggle-card">
								<span>Necesarias</span>
								<label class="rgcookies-switch">
									<input type="checkbox" checked disabled>
									<span class="rgcookies-slider"></span>
								</label>
							</div>
							<div class="rgcookies-toggle-card">
								<span>Preferencias</span>
								<label class="rgcookies-switch">
									<input type="checkbox" class="rgcookies-sync-chk" data-cat="preferences">
									<span class="rgcookies-slider"></span>
								</label>
							</div>
							<div class="rgcookies-toggle-card">
								<span>Estadísticas</span>
								<label class="rgcookies-switch">
									<input type="checkbox" class="rgcookies-sync-chk" data-cat="analytics">
									<span class="rgcookies-slider"></span>
								</label>
							</div>
							<div class="rgcookies-toggle-card">
								<span>Marketing</span>
								<label class="rgcookies-switch">
									<input type="checkbox" class="rgcookies-sync-chk" data-cat="marketing">
									<span class="rgcookies-slider"></span>
								</label>
							</div>
						</div>
					</div>

					<div id="rgcookies-pane-details" class="rgcookies-pane">
						<?php echo wp_kses( $this->render_grouped_cookie_declaration_html( $settings['scanned_cookies'], true ), $this->get_allowed_declaration_kses() ); ?>
					</div>

					<div id="rgcookies-pane-about" class="rgcookies-pane">
						<p style="margin-top:0;"><?php echo nl2br( esc_html( $settings['about_cookies_text'] ) ); ?></p>
						<div id="rgcookies-consent-id-box" style="margin-top:14px;padding:10px;border-radius:6px;background:rgba(241,245,249,0.7);font-size:12px;display:none;">
							<strong>ID de Auditoría de tu Consentimiento:</strong> <code id="rgcookies-consent-uuid">-</code>
						</div>
					</div>
				</div>

				<div class="rgcookies-footer">
					<button type="button" id="rgcookies-btn-accept" class="rgcookies-btn rgcookies-btn-equal"><?php echo esc_html( $settings['btn_accept_text'] ); ?></button>
					<button type="button" id="rgcookies-btn-reject" class="rgcookies-btn rgcookies-btn-equal"><?php echo esc_html( $settings['btn_reject_text'] ); ?></button>
					<button type="button" id="rgcookies-btn-selection" class="rgcookies-btn rgcookies-btn-secondary"><?php echo esc_html( $settings['btn_selection_text'] ); ?></button>
				</div>
			</div>
		</div>

		
		<?php
	}
}

new RGCOOKIES_Consent_Manager();

endif;