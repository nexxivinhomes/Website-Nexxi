<?php
/**
 * NEXXI Kids Fashion — Consent Management Platform (CMP), Google Consent Mode v2
 * & WooCommerce Order Attribution / Checkout Consent Engine.
 *
 * Designed for 100% compatibility with LiteSpeed Full-Page Cache:
 * - Never branches cached public HTML by visitor cookie in PHP.
 * - Renders uniform markup with deferred/gated third-party scripts (`type="text/plain"`)
 *   and controls activation, Google Consent Mode v2 updates, Sourcebuster tracking,
 *   and non-essential cookie cleanup client-side via `window.nexxiConsent`.
 * - Provides server-side consent helpers and order consent meta recording for Meta CAPI
 *   and DSAR compliance under Vietnam Law No. 91/2025/QH15 & Decree 356/2025/ND-CP.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'NEXXI_CONSENT_POLICY_VERSION' ) ) {
	define( 'NEXXI_CONSENT_POLICY_VERSION', '2.2' );
}

if ( ! defined( 'NEXXI_CONSENT_COOKIE_NAME' ) ) {
	define( 'NEXXI_CONSENT_COOKIE_NAME', 'nexxi_consent' );
}

/* ==========================================================================
 * 1. SERVER-SIDE CONSENT STATE & ORDER CONSENT META CONTRACT
 * ========================================================================== */

/**
 * Retrieve best-effort client IP address for salted consent proof hashing.
 *
 * @return string
 */
function nexxi_consent_get_client_ip() {
	if ( class_exists( 'WC_Geolocation' ) && method_exists( 'WC_Geolocation', 'get_ip_address' ) ) {
		$ip = trim( (string) WC_Geolocation::get_ip_address() );
		if ( '' !== $ip ) {
			return $ip;
		}
	}
	if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
		return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}
	return '';
}

/**
 * Parse a compact `nexxi_consent` cookie string (`v=2.2|a=0|m=0|ts=1798085000`).
 *
 * @param string $raw Raw cookie value.
 * @return array{decided:bool,analytics:bool,marketing:bool,version:string,ts:int}|null
 */
function nexxi_consent_parse_cookie_string( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return null;
	}
	$candidates = array( $raw, rawurldecode( $raw ), urldecode( $raw ) );
	foreach ( $candidates as $str ) {
		if ( false === strpos( $str, 'a=' ) || false === strpos( $str, 'm=' ) ) {
			continue;
		}
		$parts = explode( '|', $str );
		$kv    = array();
		foreach ( $parts as $segment ) {
			$pair = explode( '=', $segment, 2 );
			if ( 2 === count( $pair ) ) {
				$kv[ trim( $pair[0] ) ] = trim( $pair[1] );
			}
		}
		if ( isset( $kv['a'], $kv['m'] ) && in_array( $kv['a'], array( '0', '1' ), true ) && in_array( $kv['m'], array( '0', '1' ), true ) ) {
			$ver = isset( $kv['v'] ) ? preg_replace( '/[^0-9A-Za-z._-]/', '', $kv['v'] ) : '';
			$ts  = isset( $kv['ts'] ) ? absint( $kv['ts'] ) : 0;
			return array(
				'decided'   => true,
				'analytics' => ( '1' === $kv['a'] ),
				'marketing' => ( '1' === $kv['m'] ),
				'version'   => '' !== $ver ? $ver : NEXXI_CONSENT_POLICY_VERSION,
				'ts'        => $ts,
			);
		}
	}
	return null;
}

/**
 * Read current visitor consent state from `nexxi_consent` cookie.
 * Defaults to strict opt-in (decided=false, analytics=false, marketing=false) when absent.
 *
 * @return array{decided:bool,analytics:bool,marketing:bool,version:string,ts:int}
 */
function nexxi_consent_get_state() {
	$default = array(
		'decided'   => false,
		'analytics' => false,
		'marketing' => false,
		'version'   => '',
		'ts'        => 0,
	);

	$raw_values = array();
	$name       = NEXXI_CONSENT_COOKIE_NAME;

	if ( ! empty( $_SERVER['HTTP_COOKIE'] ) && is_string( $_SERVER['HTTP_COOKIE'] ) ) {
		$header = wp_unslash( $_SERVER['HTTP_COOKIE'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( preg_match_all( '/(?:^|;\s*)' . preg_quote( $name, '/' ) . '=([^;]+)/', $header, $matches ) && ! empty( $matches[1] ) ) {
			foreach ( $matches[1] as $val ) {
				$raw_values[] = trim( (string) $val );
			}
		}
	}
	if ( ! empty( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) ) {
		$raw_values[] = trim( (string) wp_unslash( $_COOKIE[ $name ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}

	$best = null;
	foreach ( $raw_values as $raw ) {
		$parsed = nexxi_consent_parse_cookie_string( $raw );
		if ( null === $parsed ) {
			continue;
		}
		if ( null === $best || $parsed['ts'] >= $best['ts'] ) {
			$best = $parsed;
		}
	}

	return null !== $best ? $best : $default;
}

/**
 * Whether visitor granted analytics consent (`a=1`).
 *
 * @return bool
 */
function nexxi_has_analytics_consent() {
	$state = nexxi_consent_get_state();
	return ! empty( $state['analytics'] );
}

/**
 * Whether visitor granted marketing consent (`m=1`).
 *
 * @return bool
 */
function nexxi_has_marketing_consent() {
	$state = nexxi_consent_get_state();
	return ! empty( $state['marketing'] );
}

/**
 * Inspect whether an optional checkout marketing opt-in checkbox was submitted in POST or WC AJAX post_data.
 *
 * @return bool
 */
function nexxi_checkout_has_posted_marketing_optin() {
	if ( ! empty( $_POST['nexxi_checkout_marketing_consent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return true;
	}
	if ( isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$parsed = array();
		parse_str( wp_unslash( $_POST['post_data'] ), $parsed ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! empty( $parsed['nexxi_checkout_marketing_consent'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether marketing consent is active during checkout submission (via CMP cookie OR explicit checkout opt-in).
 *
 * @return bool
 */
function nexxi_checkout_submitted_marketing_consent() {
	return nexxi_has_marketing_consent() || nexxi_checkout_has_posted_marketing_optin();
}

/**
 * Whether analytics consent is active during checkout submission.
 *
 * @return bool
 */
function nexxi_checkout_submitted_analytics_consent() {
	return nexxi_has_analytics_consent();
}

/**
 * Check if a persisted WooCommerce order recorded explicit marketing consent.
 *
 * @param WC_Order $order Order object.
 * @return bool
 */
function nexxi_order_has_marketing_consent( WC_Order $order ) {
	return '1' === (string) $order->get_meta( '_nexxi_consent_marketing', true );
}

/**
 * Record structured consent flags and auditable checkout consent log onto a WooCommerce order.
 * Runs at priority 3 on `woocommerce_checkout_create_order` & `woocommerce_store_api_checkout_update_order_meta`
 * (strictly BEFORE Meta CAPI UTM rescue at priority 5 and tracking meta attachment at priority 20).
 *
 * @param WC_Order|int $order Order object or ID.
 * @return void
 */
function nexxi_record_order_consent_meta( $order ) {
	if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
		$order = wc_get_order( (int) $order );
	}
	if ( ! $order instanceof WC_Order ) {
		return;
	}

	$state          = nexxi_consent_get_state();
	$checkout_optin = nexxi_checkout_has_posted_marketing_optin();
	$has_marketing  = $state['marketing'] || $checkout_optin;
	$has_analytics  = $state['analytics'];

	if ( $checkout_optin && ! $state['marketing'] ) {
		$source = 'checkout_optin';
	} elseif ( $state['decided'] && ( $has_marketing || $has_analytics ) ) {
		$source = 'cmp_banner';
	} elseif ( $state['decided'] ) {
		$source = 'declined';
	} else {
		$source = 'not_decided';
	}

	$order->update_meta_data( '_nexxi_consent_marketing', $has_marketing ? '1' : '0' );
	$order->update_meta_data( '_nexxi_consent_analytics', $has_analytics ? '1' : '0' );
	$order->update_meta_data( '_nexxi_consent_source', $source );
	$order->update_meta_data( '_nexxi_consent_version', NEXXI_CONSENT_POLICY_VERSION );

	$is_checkout_flow = ! empty( $_POST['terms'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
		|| doing_action( 'woocommerce_checkout_create_order' )
		|| doing_action( 'woocommerce_store_api_checkout_update_order_meta' );

	if ( $is_checkout_flow && ! $order->meta_exists( '_nexxi_checkout_consent_log' ) ) {
		$client_ip = nexxi_consent_get_client_ip();
		$order->update_meta_data(
			'_nexxi_checkout_consent_log',
			array(
				'version'     => NEXXI_CONSENT_POLICY_VERSION,
				'purpose'     => 'order_processing_terms',
				'accepted'    => true,
				'accepted_at' => current_time( 'mysql' ),
				'ip_hash'     => hash( 'sha256', wp_salt( 'auth' ) . '|' . $client_ip ),
			)
		);
	}
}
add_action( 'woocommerce_checkout_create_order', 'nexxi_record_order_consent_meta', 3, 1 );
add_action( 'woocommerce_store_api_checkout_update_order_meta', 'nexxi_record_order_consent_meta', 3, 1 );

/* ==========================================================================
 * 2. CACHE-SAFE GATING: GOOGLE TAG (SITE KIT) & SOURCEBUSTER (WC ATTRIBUTION)
 * ========================================================================== */

// Do not load Google Tag on the personal account page (except Order Received if routed there).
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( is_admin() ) {
			return;
		}
		if ( function_exists( 'is_account_page' ) && is_account_page() && ( ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) ) {
			wp_dequeue_script( 'google_gtagjs' );
			wp_deregister_script( 'google_gtagjs' );
		}
	},
	999
);

// Prevent browser dns-prefetch/preconnect hints to Google Tag Manager before consent is granted.
add_filter(
	'wp_resource_hints',
	static function ( $urls ) {
		if ( ! is_array( $urls ) ) {
			return $urls;
		}
		$blocked = array( 'googletagmanager.com', 'google-analytics.com' );
		return array_values(
			array_filter(
				$urls,
				static function ( $item ) use ( $blocked ) {
					$href = is_array( $item ) ? (string) ( $item['href'] ?? '' ) : (string) $item;
					foreach ( $blocked as $host ) {
						if ( false !== stripos( $href, $host ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
	},
	999,
	1
);

// Convert Site Kit's `google_gtagjs` script into a dormant `type="text/plain"` placeholder until analytics consent is granted.
add_filter(
	'script_loader_tag',
	static function ( $tag, $handle, $src ) {
		if ( is_admin() || ! is_string( $tag ) || '' === $tag ) {
			return $tag;
		}
		$handle_str = (string) $handle;
		$src_str    = (string) $src;
		if ( 'google_gtagjs' === $handle_str || false !== stripos( $src_str, 'googletagmanager.com/gtag/js' ) ) {
			$clean_src = '' !== $src_str ? $src_str : '';
			if ( '' === $clean_src && preg_match( '~\bsrc=["\']([^"\']+)["\']~i', $tag, $m ) ) {
				$clean_src = $m[1];
			}
			if ( '' !== $clean_src ) {
				return '<script type="text/plain" data-nexxi-consent="analytics" data-src="' . esc_url( $clean_src ) . '" data-no-optimize="1" data-no-defer="1" id="google_gtagjs-js"></script>' . "\n";
			}
		}
		return $tag;
	},
	1000,
	3
);

// Default WooCommerce Order Attribution (Sourcebuster) to allowTracking=false until analytics/marketing consent is granted.
add_filter( 'wc_order_attribution_allow_tracking', '__return_false', 999 );
add_filter(
	'wc_order_attribution_params',
	static function ( $params ) {
		if ( is_array( $params ) ) {
			$params['allowTracking'] = false;
		}
		return $params;
	},
	999
);

/**
 * Guarantee `"allowTracking":false` inside WooCommerce's already-localized `wc-order-attribution` script data
 * even when WP Consent API plugin is not installed (100% LiteSpeed full-page cache safe).
 */
function nexxi_consent_force_wc_order_attribution_off() {
	if ( is_admin() || ! function_exists( 'wp_scripts' ) ) {
		return;
	}
	$wp_scripts = wp_scripts();
	if (
		$wp_scripts instanceof WP_Scripts
		&& isset( $wp_scripts->registered['wc-order-attribution'] )
		&& isset( $wp_scripts->registered['wc-order-attribution']->extra['data'] )
		&& is_string( $wp_scripts->registered['wc-order-attribution']->extra['data'] )
	) {
		$wp_scripts->registered['wc-order-attribution']->extra['data'] = str_replace(
			'"allowTracking":true',
			'"allowTracking":false',
			$wp_scripts->registered['wc-order-attribution']->extra['data']
		);
	}
}
add_action( 'wp_enqueue_scripts', 'nexxi_consent_force_wc_order_attribution_off', 9999 );
add_action( 'wp_print_scripts', 'nexxi_consent_force_wc_order_attribution_off', 1 );
add_action( 'wp_print_footer_scripts', 'nexxi_consent_force_wc_order_attribution_off', 1 );

/* ==========================================================================
 * 3. LOGGED-IN USER COOKIE CONSENT AUDIT LOG (AJAX — NEVER ON CACHED PUBLIC HTML)
 * ========================================================================== */

add_action(
	'wp_ajax_nexxi_save_cookie_consent',
	static function () {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 401 );
		}
		check_ajax_referer( 'nexxi_cookie_consent_nonce', 'nonce' );

		$uid       = get_current_user_id();
		$analytics = ! empty( $_POST['analytics'] ) && '1' === (string) wp_unslash( $_POST['analytics'] );
		$marketing = ! empty( $_POST['marketing'] ) && '1' === (string) wp_unslash( $_POST['marketing'] );
		$source    = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : 'cmp_banner';
		if ( ! in_array( $source, array( 'cmp_banner', 'cmp_modal', 'checkout_optin' ), true ) ) {
			$source = 'cmp_banner';
		}

		$history = get_user_meta( $uid, 'nexxi_cookie_consent_log', true );
		$history = is_array( $history ) ? $history : array();

		array_unshift(
			$history,
			array(
				'version'    => NEXXI_CONSENT_POLICY_VERSION,
				'analytics'  => $analytics,
				'marketing'  => $marketing,
				'source'     => $source,
				'updated_at' => current_time( 'mysql' ),
				'ip_hash'    => hash( 'sha256', wp_salt( 'auth' ) . '|' . nexxi_consent_get_client_ip() ),
			)
		);

		update_user_meta( $uid, 'nexxi_cookie_consent_log', array_slice( $history, 0, 20 ) );
		wp_send_json_success( array( 'saved' => true ) );
	}
);

/* ==========================================================================
 * 4. SYNCHRONOUS HEAD BOOTSTRAP (GOOGLE CONSENT MODE v2 + window.nexxiConsent)
 * ========================================================================== */

add_action(
	'wp_head',
	static function () {
		if ( is_admin() ) {
			return;
		}
		$policy_ver  = NEXXI_CONSENT_POLICY_VERSION;
		$cookie_name = NEXXI_CONSENT_COOKIE_NAME;
		?>
<script id="nexxi-cmp-bootstrap" data-no-optimize="1" data-no-defer="1">
(function(w, d) {
	'use strict';

	// 1. Google Consent Mode v2 default-denied bootstrap (synchronous, before any tag).
	w.dataLayer = w.dataLayer || [];
	w.gtag = w.gtag || function() { w.dataLayer.push(arguments); };
	w.gtag('consent', 'default', {
		ad_storage: 'denied',
		ad_user_data: 'denied',
		ad_personalization: 'denied',
		analytics_storage: 'denied',
		functionality_storage: 'granted',
		security_storage: 'granted',
		wait_for_update: 500
	});

	var POLICY_VER = <?php echo wp_json_encode( $policy_ver ); ?>;
	var COOKIE_NAME = <?php echo wp_json_encode( $cookie_name ); ?>;
	var COOKIE_MAX_AGE = 180 * 24 * 60 * 60;

	var hasGPC = Boolean(
		(w.navigator && (w.navigator.globalPrivacyControl === true || w.navigator.doNotTrack === '1' || w.navigator.msDoNotTrack === '1')) ||
		w.doNotTrack === '1'
	);

	function readCookie(name) {
		var raw = d.cookie || '';
		if (!raw) return '';
		var pairs = raw.split(';');
		var found = '';
		for (var i = 0; i < pairs.length; i++) {
			var p = pairs[i].trim();
			if (p.indexOf(name + '=') === 0) {
				found = p.substring(name.length + 1);
			}
		}
		return found;
	}

	function parseConsentCookie(raw) {
		if (!raw) return null;
		var str = raw;
		try { str = decodeURIComponent(raw); } catch (e) {}
		if (str.indexOf('a=') === -1 || str.indexOf('m=') === -1) return null;
		var segs = str.split('|');
		var map = {};
		for (var i = 0; i < segs.length; i++) {
			var idx = segs[i].indexOf('=');
			if (idx > 0) {
				map[segs[i].substring(0, idx).trim()] = segs[i].substring(idx + 1).trim();
			}
		}
		if ((map.a !== '0' && map.a !== '1') || (map.m !== '0' && map.m !== '1')) {
			return null;
		}
		return {
			decided: true,
			analytics: map.a === '1',
			marketing: map.m === '1',
			version: map.v || POLICY_VER,
			gpc: hasGPC,
			ts: parseInt(map.ts || '0', 10) || 0
		};
	}

	function getCookieDomain() {
		var host = (w.location && w.location.hostname) ? String(w.location.hostname).toLowerCase() : '';
		if (!host || host === 'localhost' || /^\d+\.\d+\.\d+\.\d+$/.test(host)) {
			return '';
		}
		if (host === 'nexxi.vn' || host.slice(-9) === '.nexxi.vn') {
			return '.nexxi.vn';
		}
		return '';
	}

	function writeConsentCookie(analytics, marketing, ts) {
		var val = 'v=' + POLICY_VER + '|a=' + (analytics ? '1' : '0') + '|m=' + (marketing ? '1' : '0') + '|ts=' + ts;
		var isHttps = w.location && w.location.protocol === 'https:';
		var base = COOKIE_NAME + '=' + val + '; path=/; max-age=' + COOKIE_MAX_AGE + '; SameSite=Lax' + (isHttps ? '; Secure' : '');
		var dom = getCookieDomain();
		if (dom) {
			d.cookie = base + '; domain=' + dom;
			if (!readCookie(COOKIE_NAME)) {
				d.cookie = base;
			}
		} else {
			d.cookie = base;
		}
	}

	function expireCookieEverywhere(name) {
		var host = (w.location && w.location.hostname) ? String(w.location.hostname).toLowerCase() : '';
		var domains = [''];
		var dom = getCookieDomain();
		if (dom) domains.push(dom);
		if (host && domains.indexOf(host) === -1) domains.push(host);
		if (host && host.indexOf('.') !== -1) {
			var dotHost = '.' + host;
			if (domains.indexOf(dotHost) === -1) domains.push(dotHost);
			var parts = host.split('.');
			if (parts.length >= 2) {
				var parentDom = '.' + parts.slice(-2).join('.');
				if (domains.indexOf(parentDom) === -1) domains.push(parentDom);
			}
		}
		var isHttps = w.location && w.location.protocol === 'https:';
		var suffix = '; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT; max-age=0; SameSite=Lax';
		for (var i = 0; i < domains.length; i++) {
			var domAttr = domains[i] ? '; domain=' + domains[i] : '';
			d.cookie = name + '=' + suffix + domAttr;
			if (isHttps) {
				d.cookie = name + '=' + suffix + domAttr + '; Secure';
			}
		}
	}

	function listCurrentCookieNames() {
		var names = [];
		var raw = d.cookie || '';
		if (!raw) return names;
		var parts = raw.split(';');
		for (var i = 0; i < parts.length; i++) {
			var idx = parts[i].indexOf('=');
			if (idx > 0) {
				var n = parts[i].substring(0, idx).trim();
				if (n && names.indexOf(n) === -1) names.push(n);
			}
		}
		return names;
	}

	function purgeNonEssentialCookies(analytics, marketing) {
		var current = listCurrentCookieNames();
		var i, n;
		if (!marketing) {
			var mktExact = ['_fbp', '_fbc', '_nexxi_fbc_paid', '_nexxi_utm'];
			for (i = 0; i < mktExact.length; i++) expireCookieEverywhere(mktExact[i]);
			for (i = 0; i < current.length; i++) {
				n = current[i];
				if (n.indexOf('_gcl_') === 0) expireCookieEverywhere(n);
			}
		}
		if (!analytics) {
			var anaExact = ['_ga', '_gid', '_gat'];
			for (i = 0; i < anaExact.length; i++) expireCookieEverywhere(anaExact[i]);
			for (i = 0; i < current.length; i++) {
				n = current[i];
				if (n.indexOf('_ga_') === 0 || n.indexOf('_gat_') === 0) expireCookieEverywhere(n);
			}
		}
		if (!analytics && !marketing) {
			for (i = 0; i < current.length; i++) {
				n = current[i];
				if (n.indexOf('sbjs_') === 0) expireCookieEverywhere(n);
			}
		}
	}

	function updateGoogleConsent(analytics, marketing) {
		w.gtag('consent', 'update', {
			ad_storage: marketing ? 'granted' : 'denied',
			ad_user_data: marketing ? 'granted' : 'denied',
			ad_personalization: marketing ? 'granted' : 'denied',
			analytics_storage: analytics ? 'granted' : 'denied',
			functionality_storage: 'granted',
			security_storage: 'granted'
		});
	}

	function activateDeferredScripts(category) {
		var nodes = d.querySelectorAll('script[type="text/plain"][data-nexxi-consent="' + category + '"][data-src]');
		for (var i = 0; i < nodes.length; i++) {
			var placeholder = nodes[i];
			if (placeholder.getAttribute('data-nexxi-loaded') === '1') continue;
			var src = placeholder.getAttribute('data-src');
			if (!src) continue;
			placeholder.setAttribute('data-nexxi-loaded', '1');
			var live = d.createElement('script');
			live.async = true;
			live.src = src;
			live.setAttribute('data-no-optimize', '1');
			live.setAttribute('data-no-defer', '1');
			if (placeholder.id) {
				live.id = placeholder.id + '-live';
			}
			var parent = placeholder.parentNode || d.head || d.documentElement;
			parent.insertBefore(live, placeholder.nextSibling);
		}
	}

	function syncSourcebuster(allow) {
		if (w.wc_order_attribution && typeof w.wc_order_attribution.setOrderTracking === 'function') {
			try {
				w.wc_order_attribution.setOrderTracking(Boolean(allow));
			} catch (e) {}
		} else if (w.wc_order_attribution && w.wc_order_attribution.params) {
			w.wc_order_attribution.params.allowTracking = Boolean(allow);
		}
		if (!allow) {
			var current = listCurrentCookieNames();
			for (var i = 0; i < current.length; i++) {
				if (current[i].indexOf('sbjs_') === 0) {
					expireCookieEverywhere(current[i]);
				}
			}
		}
	}

	var initial = parseConsentCookie(readCookie(COOKIE_NAME));
	var state = initial || {
		decided: false,
		analytics: false,
		marketing: false,
		version: POLICY_VER,
		gpc: hasGPC,
		ts: 0
	};

	var grantQueue = { analytics: [], marketing: [] };
	var revokeListeners = { analytics: [], marketing: [] };

	function flushGrant(cat) {
		var list = grantQueue[cat] || [];
		grantQueue[cat] = [];
		for (var i = 0; i < list.length; i++) {
			try { list[i](getSnapshot()); } catch (e) {}
		}
	}

	function fireRevoke(cat) {
		var list = revokeListeners[cat] || [];
		for (var i = 0; i < list.length; i++) {
			try { list[i](getSnapshot()); } catch (e) {}
		}
	}

	function getSnapshot() {
		return {
			decided: Boolean(state.decided),
			analytics: Boolean(state.analytics),
			marketing: Boolean(state.marketing),
			version: String(state.version || POLICY_VER),
			gpc: Boolean(hasGPC),
			ts: Number(state.ts || 0)
		};
	}

	function persistLoggedInAudit(analytics, marketing, source) {
		if (!w.NexxiConsentAjax || !w.NexxiConsentAjax.url || !w.NexxiConsentAjax.nonce) return;
		try {
			var body = 'action=nexxi_save_cookie_consent'
				+ '&nonce=' + encodeURIComponent(w.NexxiConsentAjax.nonce)
				+ '&analytics=' + (analytics ? '1' : '0')
				+ '&marketing=' + (marketing ? '1' : '0')
				+ '&source=' + encodeURIComponent(source || 'cmp_banner');
			if (w.fetch) {
				w.fetch(w.NexxiConsentAjax.url, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: body
				}).catch(function() {});
			}
		} catch (e) {}
	}

	function applyStateRuntime(prevAnalytics, prevMarketing, isUserAction) {
		updateGoogleConsent(state.analytics, state.marketing);
		if (state.analytics) {
			activateDeferredScripts('analytics');
			flushGrant('analytics');
		} else if (isUserAction || prevAnalytics) {
			fireRevoke('analytics');
		}
		if (state.marketing) {
			activateDeferredScripts('marketing');
			flushGrant('marketing');
		} else if (isUserAction || prevMarketing) {
			fireRevoke('marketing');
		}
		syncSourcebuster(state.analytics || state.marketing);
		if (!state.analytics || !state.marketing) {
			purgeNonEssentialCookies(state.analytics, state.marketing);
		}
	}

	if (state.decided && (state.analytics || state.marketing)) {
		updateGoogleConsent(state.analytics, state.marketing);
	}

	var api = {
		get: getSnapshot,
		has: function(cat) {
			if (cat === 'analytics') return Boolean(state.analytics);
			if (cat === 'marketing') return Boolean(state.marketing);
			if (cat === 'essential' || cat === 'necessary') return true;
			return false;
		},
		onGrant: function(cat, fn) {
			if (typeof fn !== 'function') return;
			if (cat !== 'analytics' && cat !== 'marketing') return;
			if (state[cat]) {
				try { fn(getSnapshot()); } catch (e) {}
			} else {
				grantQueue[cat].push(fn);
			}
		},
		onRevoke: function(cat, fn) {
			if (typeof fn !== 'function') return;
			if (cat !== 'analytics' && cat !== 'marketing') return;
			revokeListeners[cat].push(fn);
		},
		set: function(opts) {
			opts = opts || {};
			var prevA = Boolean(state.analytics);
			var prevM = Boolean(state.marketing);
			var nextA = typeof opts.analytics === 'boolean' ? opts.analytics : prevA;
			var nextM = typeof opts.marketing === 'boolean' ? opts.marketing : prevM;
			var ts = Math.floor(Date.now() / 1000);
			state = {
				decided: true,
				analytics: nextA,
				marketing: nextM,
				version: POLICY_VER,
				gpc: hasGPC,
				ts: ts
			};
			writeConsentCookie(nextA, nextM, ts);
			applyStateRuntime(prevA, prevM, true);
			persistLoggedInAudit(nextA, nextM, opts.source || 'cmp_banner');
			if (typeof api._syncUI === 'function') {
				api._syncUI();
			}
			try {
				w.dispatchEvent(new CustomEvent('nexxi:consent-updated', { detail: getSnapshot() }));
			} catch (e) {}
			return getSnapshot();
		},
		acceptAll: function(source) {
			return api.set({ analytics: true, marketing: true, source: source || 'cmp_banner' });
		},
		rejectAll: function(source) {
			return api.set({ analytics: false, marketing: false, source: source || 'cmp_banner' });
		},
		openModal: function() {
			if (typeof api._openModal === 'function') api._openModal();
		},
		closeModal: function() {
			if (typeof api._closeModal === 'function') api._closeModal();
		}
	};

	w.nexxiConsent = api;

	function onDomReady() {
		if (state.decided) {
			if (state.analytics) activateDeferredScripts('analytics');
			if (state.marketing) activateDeferredScripts('marketing');
			syncSourcebuster(state.analytics || state.marketing);
			if (!state.analytics || !state.marketing) {
				purgeNonEssentialCookies(state.analytics, state.marketing);
			}
		} else {
			syncSourcebuster(false);
		}
	}

	if (d.readyState === 'loading') {
		d.addEventListener('DOMContentLoaded', onDomReady);
	} else {
		onDomReady();
	}
	w.addEventListener('load', function() {
		syncSourcebuster(state.analytics || state.marketing);
	});
})(window, document);
</script>
		<?php
	},
	0
);

/* ==========================================================================
 * 5. CMP BOTTOM-SHEET BANNER & PREFERENCES MODAL (HIDDEN BY DEFAULT FOR ZERO CLS)
 * ========================================================================== */

add_action(
	'wp_footer',
	static function () {
		if ( is_admin() ) {
			return;
		}
		$privacy_cookie_url = function_exists( 'nexxi_kids_page_url' )
			? nexxi_kids_page_url( 'chinh-sach-bao-mat' ) . '#cookie'
			: home_url( '/chinh-sach-bao-mat/#cookie' );
		?>
<style id="nexxi-cmp-style" data-no-optimize="1">
#nexxi-cmp-banner{position:fixed;left:12px;right:12px;bottom:calc(12px + env(safe-area-inset-bottom,0px));z-index:99990;max-width:980px;margin:0 auto;background:#fffaf7;color:#1b1c1a;border:1px solid #f0d7ce;border-radius:20px;box-shadow:0 16px 40px rgba(3,20,68,.16);padding:16px 18px;font-family:"Nunito Sans",sans-serif;font-size:13.5px;line-height:1.5}
#nexxi-cmp-banner[hidden],#nexxi-cmp-modal[hidden]{display:none!important}
.nexxi-cmp-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px}
.nexxi-cmp-copy{flex:1 1 360px;min-width:0}
.nexxi-cmp-title{margin:0 0 4px;font-family:"Quicksand",sans-serif;font-size:15px;font-weight:700;color:#031444}
.nexxi-cmp-text{margin:0;color:#45464f;font-size:13px}
.nexxi-cmp-text a{color:#ae3115;font-weight:700;text-decoration:underline}
.nexxi-cmp-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px;flex-shrink:0}
.nexxi-cmp-btn{appearance:none;display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:9px 15px;border-radius:999px;font-family:"Quicksand",sans-serif;font-size:13px;font-weight:700;cursor:pointer;transition:background-color .15s ease,border-color .15s ease,color .15s ease;line-height:1.2;white-space:nowrap}
.nexxi-cmp-btn--primary{background:#ae3115;color:#fff;border:1.5px solid #ae3115}
.nexxi-cmp-btn--primary:hover{background:#8c240d;border-color:#8c240d}
.nexxi-cmp-btn--equal{background:#fff;color:#031444;border:1.5px solid #031444}
.nexxi-cmp-btn--equal:hover{background:#f5f3ef}
.nexxi-cmp-btn--neutral{background:#f5f3ef;color:#031444;border:1.5px solid #d7cfc7}
.nexxi-cmp-btn--neutral:hover{background:#ebe5df}
#nexxi-cmp-modal{position:fixed;inset:0;z-index:99995;background:rgba(3,20,68,.52);display:flex;align-items:center;justify-content:center;padding:16px;font-family:"Nunito Sans",sans-serif}
.nexxi-cmp-dialog{width:100%;max-width:560px;max-height:90vh;overflow-y:auto;background:#fffaf7;color:#1b1c1a;border-radius:24px;border:1px solid #f0d7ce;box-shadow:0 24px 60px rgba(3,20,68,.26);padding:22px}
.nexxi-cmp-dialog-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}
.nexxi-cmp-dialog-title{margin:0;font-family:"Quicksand",sans-serif;font-size:18px;font-weight:700;color:#031444}
.nexxi-cmp-close{appearance:none;width:34px;height:34px;border-radius:999px;border:1px solid #d7cfc7;background:#fff;color:#031444;font-size:20px;line-height:1;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
.nexxi-cmp-close:hover{background:#ffdad2;color:#ae3115;border-color:#ae3115}
.nexxi-cmp-gpc-note{margin:0 0 12px;padding:10px 12px;border-radius:12px;background:#eef2ff;border:1px solid #c7d2fe;color:#1e3a8a;font-size:12.5px}
.nexxi-cmp-group{padding:12px 14px;border-radius:14px;background:#fff;border:1px solid #ece4dc;margin-bottom:10px}
.nexxi-cmp-group-top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:4px}
.nexxi-cmp-group-name{font-family:"Quicksand",sans-serif;font-size:14px;font-weight:700;color:#031444}
.nexxi-cmp-group-desc{margin:0;font-size:12.5px;color:#45464f;line-height:1.5}
.nexxi-cmp-badge{display:inline-block;padding:3px 10px;border-radius:999px;background:#dcfce7;color:#166534;font-family:"Quicksand",sans-serif;font-size:11.5px;font-weight:700}
.nexxi-cmp-toggle{display:inline-flex;align-items:center;gap:6px;cursor:pointer;font-family:"Quicksand",sans-serif;font-size:12.5px;font-weight:700;color:#031444}
.nexxi-cmp-toggle input{width:18px;height:18px;accent-color:#ae3115;cursor:pointer}
.nexxi-cmp-dialog-foot{display:flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:8px;margin-top:16px;padding-top:12px;border-top:1px solid #ece4dc}
@media (max-width:640px){#nexxi-cmp-banner{left:8px;right:8px;bottom:calc(8px + env(safe-area-inset-bottom,0px));padding:14px}.nexxi-cmp-actions{width:100%}.nexxi-cmp-actions .nexxi-cmp-btn{flex:1 1 auto;padding:9px 10px;font-size:12.5px}.nexxi-cmp-dialog-foot .nexxi-cmp-btn{flex:1 1 auto}}
</style>

<div id="nexxi-cmp-banner" role="region" aria-label="Tùy chọn Cookie và quyền riêng tư" hidden style="display:none;">
	<div class="nexxi-cmp-row">
		<div class="nexxi-cmp-copy">
			<p class="nexxi-cmp-title">Quyền riêng tư &amp; Tùy chọn Cookie tại NEXXI</p>
			<p class="nexxi-cmp-text">
				NEXXI sử dụng Cookie thiết yếu để duy trì giỏ hàng và bảo mật phiên truy cập. Các công cụ phân tích lưu lượng và đo lường quảng cáo chỉ kích hoạt khi Quý khách đồng ý.
				<a href="<?php echo esc_url( $privacy_cookie_url ); ?>">Xem Chính sách Cookie</a>.
			</p>
		</div>
		<div class="nexxi-cmp-actions">
			<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--primary" data-nexxi-cmp-action="accept">Đồng ý tất cả</button>
			<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--equal" data-nexxi-cmp-action="reject">Từ chối không thiết yếu</button>
			<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--neutral" data-nexxi-cmp-action="customize">Tùy chỉnh</button>
		</div>
	</div>
</div>

<div id="nexxi-cmp-modal" role="dialog" aria-modal="true" aria-labelledby="nexxi-cmp-modal-title" hidden style="display:none;">
	<div class="nexxi-cmp-dialog">
		<div class="nexxi-cmp-dialog-head">
			<h2 id="nexxi-cmp-modal-title" class="nexxi-cmp-dialog-title">Tùy chỉnh quyền riêng tư &amp; Cookie</h2>
			<button type="button" class="nexxi-cmp-close" aria-label="Đóng bảng tùy chọn Cookie" data-nexxi-cmp-action="close">&times;</button>
		</div>
		<p class="nexxi-cmp-text" style="margin:0 0 12px;">
			Quý khách có thể lựa chọn đồng ý hoặc từ chối từng nhóm Cookie không thiết yếu theo Luật Bảo vệ dữ liệu cá nhân 91/2025/QH15 và thay đổi quyết định bất cứ lúc nào.
			<a href="<?php echo esc_url( $privacy_cookie_url ); ?>">Chi tiết Chính sách Cookie</a>.
		</p>
		<p id="nexxi-cmp-gpc-note" class="nexxi-cmp-gpc-note" hidden>
			Trình duyệt của Quý khách đang bật tín hiệu từ chối theo dõi (GPC / Do Not Track). Các nhóm Cookie không thiết yếu được giữ ở trạng thái tắt trừ khi Quý khách chủ động bật lại.
		</p>

		<div class="nexxi-cmp-group">
			<div class="nexxi-cmp-group-top">
				<span class="nexxi-cmp-group-name">1. Cookie thiết yếu</span>
				<span class="nexxi-cmp-badge">Luôn hoạt động</span>
			</div>
			<p class="nexxi-cmp-group-desc">Cần thiết cho giỏ hàng, thanh toán, đăng nhập tài khoản, bảo mật biểu mẫu và ghi nhớ lựa chọn Cookie của Quý khách.</p>
		</div>

		<div class="nexxi-cmp-group">
			<div class="nexxi-cmp-group-top">
				<span class="nexxi-cmp-group-name">2. Phân tích &amp; Đo lường</span>
				<label class="nexxi-cmp-toggle">
					<input type="checkbox" id="nexxi-cmp-opt-analytics">
					<span>Cho phép</span>
				</label>
			</div>
			<p class="nexxi-cmp-group-desc">Giúp NEXXI thống kê lượt truy cập, nguồn giới thiệu đơn hàng và cải thiện hiệu năng website (Google Tag, WooCommerce Order Attribution).</p>
		</div>

		<div class="nexxi-cmp-group">
			<div class="nexxi-cmp-group-top">
				<span class="nexxi-cmp-group-name">3. Quảng cáo &amp; Tiếp thị</span>
				<label class="nexxi-cmp-toggle">
					<input type="checkbox" id="nexxi-cmp-opt-marketing">
					<span>Cho phép</span>
				</label>
			</div>
			<p class="nexxi-cmp-group-desc">Phục vụ đo lường chuyển đổi mua sắm và tối ưu hiển thị ưu đãi phù hợp cho phụ huynh, khách hàng trưởng thành từ đủ 18 tuổi (Meta Pixel, Meta Conversions API).</p>
		</div>

		<div class="nexxi-cmp-dialog-foot">
			<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--neutral" data-nexxi-cmp-action="modal-reject">Từ chối không thiết yếu</button>
			<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--equal" data-nexxi-cmp-action="modal-save">Lưu tùy chọn</button>
			<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--primary" data-nexxi-cmp-action="modal-accept">Đồng ý tất cả</button>
		</div>
	</div>
</div>

<?php if ( is_user_logged_in() ) : ?>
<script id="nexxi-cmp-auth-ajax" data-no-optimize="1" data-no-defer="1">
window.NexxiConsentAjax = <?php echo wp_json_encode( array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'nexxi_cookie_consent_nonce' ) ) ); ?>;
</script>
<?php endif; ?>

<script id="nexxi-cmp-ui" data-no-optimize="1" data-no-defer="1">
(function(w, d) {
	'use strict';
	var cmp = w.nexxiConsent;
	if (!cmp) return;

	var banner = d.getElementById('nexxi-cmp-banner');
	var modal = d.getElementById('nexxi-cmp-modal');
	var chkAnalytics = d.getElementById('nexxi-cmp-opt-analytics');
	var chkMarketing = d.getElementById('nexxi-cmp-opt-marketing');
	var gpcNote = d.getElementById('nexxi-cmp-gpc-note');

	function showEl(el, displayVal) {
		if (!el) return;
		el.hidden = false;
		el.style.display = displayVal || 'block';
	}
	function hideEl(el) {
		if (!el) return;
		el.hidden = true;
		el.style.display = 'none';
	}

	function syncUI() {
		var st = cmp.get();
		if (chkAnalytics) chkAnalytics.checked = Boolean(st.analytics);
		if (chkMarketing) chkMarketing.checked = Boolean(st.marketing);
		if (gpcNote) gpcNote.hidden = !st.gpc;
		if (!st.decided && (!modal || modal.hidden)) {
			showEl(banner, 'block');
		} else {
			hideEl(banner);
		}
	}

	function openModal() {
		var st = cmp.get();
		if (chkAnalytics) chkAnalytics.checked = Boolean(st.analytics);
		if (chkMarketing) chkMarketing.checked = Boolean(st.marketing);
		if (gpcNote) gpcNote.hidden = !st.gpc;
		hideEl(banner);
		showEl(modal, 'flex');
	}

	function closeModal() {
		hideEl(modal);
		syncUI();
	}

	cmp._syncUI = syncUI;
	cmp._openModal = openModal;
	cmp._closeModal = closeModal;

	d.addEventListener('click', function(e) {
		var target = e.target;
		if (!target || !target.closest) return;

		var openTrigger = target.closest('[data-nexxi-open-cmp], a[href="#cookie-settings"], a[href$="#cookie-settings"]');
		if (openTrigger) {
			e.preventDefault();
			openModal();
			return;
		}

		var actionBtn = target.closest('[data-nexxi-cmp-action]');
		if (actionBtn) {
			var act = actionBtn.getAttribute('data-nexxi-cmp-action');
			if (act === 'accept') {
				cmp.acceptAll('cmp_banner');
				hideEl(modal);
			} else if (act === 'reject') {
				cmp.rejectAll('cmp_banner');
				hideEl(modal);
			} else if (act === 'customize') {
				openModal();
			} else if (act === 'close') {
				closeModal();
			} else if (act === 'modal-accept') {
				cmp.acceptAll('cmp_modal');
				hideEl(modal);
			} else if (act === 'modal-reject') {
				cmp.rejectAll('cmp_modal');
				hideEl(modal);
			} else if (act === 'modal-save') {
				cmp.set({
					analytics: Boolean(chkAnalytics && chkAnalytics.checked),
					marketing: Boolean(chkMarketing && chkMarketing.checked),
					source: 'cmp_modal'
				});
				hideEl(modal);
			}
			return;
		}

		if (modal && !modal.hidden && target === modal) {
			closeModal();
		}
	});

	d.addEventListener('keydown', function(e) {
		if ((e.key === 'Escape' || e.keyCode === 27) && modal && !modal.hidden) {
			closeModal();
		}
	});

	if (d.readyState === 'loading') {
		d.addEventListener('DOMContentLoaded', syncUI);
	} else {
		syncUI();
	}
})(window, document);
</script>
		<?php
	},
	25
);
