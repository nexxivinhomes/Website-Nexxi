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
	define( 'NEXXI_CONSENT_POLICY_VERSION', '2.3' );
}

if ( ! defined( 'NEXXI_CONSENT_COOKIE_NAME' ) ) {
	define( 'NEXXI_CONSENT_COOKIE_NAME', 'nexxi_consent' );
}

if ( ! defined( 'NEXXI_CONSENT_LOGS_DB_VERSION' ) ) {
	define( 'NEXXI_CONSENT_LOGS_DB_VERSION', '1.0' );
}

/* ==========================================================================
 * 1. SERVER-SIDE CONSENT STATE, AUDIT DB TABLE & ORDER CONSENT META CONTRACT
 * ========================================================================== */

/**
 * Compute salted SHA-256 hash for IP / User-Agent consent proof storage (zero plaintext PII).
 *
 * @param string $value Raw value.
 * @return string 64-char hex digest.
 */
function nexxi_consent_salted_hash( $value ) {
	return hash( 'sha256', wp_salt( 'auth' ) . '|' . (string) $value );
}

/**
 * Return the full database table name for server-side consent audit logs.
 *
 * @return string
 */
function nexxi_consent_logs_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'nexxi_consent_logs';
}

/**
 * Ensure `{$wpdb->prefix}nexxi_consent_logs` exists (runs dbDelta once per schema version).
 *
 * @return bool
 */
function nexxi_consent_ensure_logs_table() {
	static $checked = false;
	if ( $checked ) {
		return true;
	}
	if ( NEXXI_CONSENT_LOGS_DB_VERSION === (string) get_option( 'nexxi_consent_logs_db_version', '' ) ) {
		$checked = true;
		return true;
	}

	global $wpdb;
	$table           = nexxi_consent_logs_table_name();
	$charset_collate = $wpdb->get_charset_collate();

	if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	if ( ! function_exists( 'dbDelta' ) ) {
		return false;
	}

	$sql = "CREATE TABLE {$table} (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		consent_id VARCHAR(64) NOT NULL DEFAULT '',
		user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
		action VARCHAR(24) NOT NULL DEFAULT 'grant',
		source VARCHAR(48) NOT NULL DEFAULT '',
		purpose VARCHAR(64) NOT NULL DEFAULT '',
		analytics TINYINT(1) DEFAULT NULL,
		marketing TINYINT(1) DEFAULT NULL,
		accepted TINYINT(1) NOT NULL DEFAULT 1,
		policy_version VARCHAR(16) NOT NULL DEFAULT '',
		ip_hash CHAR(64) NOT NULL DEFAULT '',
		ua_hash CHAR(64) NOT NULL DEFAULT '',
		meta_json TEXT NULL,
		created_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY idx_consent_id (consent_id),
		KEY idx_user_id (user_id),
		KEY idx_source_created (source, created_at)
	) {$charset_collate};";

	dbDelta( $sql );
	update_option( 'nexxi_consent_logs_db_version', NEXXI_CONSENT_LOGS_DB_VERSION, true );
	$checked = true;
	return true;
}
add_action(
	'init',
	static function () {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		nexxi_consent_ensure_logs_table();
	},
	25
);

/**
 * Generate a valid UUID v4 consent identifier on the server.
 *
 * @return string
 */
function nexxi_consent_generate_uuid() {
	if ( function_exists( 'wp_generate_uuid4' ) ) {
		return wp_generate_uuid4();
	}
	try {
		$bytes    = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
	} catch ( Exception $e ) {
		return substr( md5( uniqid( 'nx_', true ) ), 0, 32 );
	}
}

/**
 * Record an auditable consent log entry into `{$wpdb->prefix}nexxi_consent_logs` for guests & logged-in users.
 *
 * @param array<string,mixed> $args Structured consent log arguments.
 * @return int|false Inserted row ID or false on failure.
 */
function nexxi_consent_record_server_log( array $args ) {
	if ( ! nexxi_consent_ensure_logs_table() ) {
		return false;
	}

	global $wpdb;
	$table = nexxi_consent_logs_table_name();

	$consent_id = isset( $args['consent_id'] ) ? trim( (string) $args['consent_id'] ) : '';
	if ( '' === $consent_id ) {
		$cookie_state = nexxi_consent_get_state();
		if ( ! empty( $cookie_state['consent_id'] ) ) {
			$consent_id = (string) $cookie_state['consent_id'];
		}
	}
	if ( ! preg_match( '/^[a-z0-9_-]{8,64}$/i', $consent_id ) ) {
		$consent_id = nexxi_consent_generate_uuid();
	}

	$user_id = isset( $args['user_id'] ) ? absint( $args['user_id'] ) : get_current_user_id();

	$allowed_actions = array( 'grant', 'update', 'revoke', 'reject', 'form_submit' );
	$action          = isset( $args['action'] ) ? sanitize_key( (string) $args['action'] ) : 'grant';
	if ( ! in_array( $action, $allowed_actions, true ) ) {
		$action = 'grant';
	}

	$source  = isset( $args['source'] ) ? substr( sanitize_key( (string) $args['source'] ), 0, 48 ) : 'cmp_banner';
	$purpose = isset( $args['purpose'] ) ? substr( sanitize_key( (string) $args['purpose'] ), 0, 64 ) : '';

	$policy_version = isset( $args['policy_version'] ) && '' !== trim( (string) $args['policy_version'] )
		? substr( preg_replace( '/[^0-9A-Za-z._-]/', '', (string) $args['policy_version'] ), 0, 16 )
		: NEXXI_CONSENT_POLICY_VERSION;

	$accepted = isset( $args['accepted'] ) ? ( $args['accepted'] ? 1 : 0 ) : 1;

	$raw_ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] )
		? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
		: '';
	$ip_hash = nexxi_consent_salted_hash( nexxi_consent_get_client_ip() );
	$ua_hash = nexxi_consent_salted_hash( $raw_ua );

	// Allow strictly non-PII contextual metadata only.
	$meta_json = null;
	if ( isset( $args['meta'] ) && is_array( $args['meta'] ) && ! empty( $args['meta'] ) ) {
		$safe_meta = array();
		if ( ! empty( $args['meta']['order_id'] ) ) {
			$safe_meta['order_id'] = absint( $args['meta']['order_id'] );
		}
		if ( ! empty( $args['meta']['comment_id'] ) ) {
			$safe_meta['comment_id'] = absint( $args['meta']['comment_id'] );
		}
		if ( ! empty( $args['meta']['product_id'] ) ) {
			$safe_meta['product_id'] = absint( $args['meta']['product_id'] );
		}
		if ( ! empty( $args['meta']['page_path'] ) && is_string( $args['meta']['page_path'] ) ) {
			$parsed_path = wp_parse_url( $args['meta']['page_path'], PHP_URL_PATH );
			$clean_path  = is_string( $parsed_path ) ? substr( sanitize_text_field( $parsed_path ), 0, 180 ) : '';
			if ( '' !== $clean_path ) {
				$safe_meta['page_path'] = $clean_path;
			}
		}
		if ( isset( $args['meta']['gpc'] ) ) {
			$safe_meta['gpc'] = (bool) $args['meta']['gpc'];
		}
		if ( ! empty( $args['meta']['channel'] ) && is_string( $args['meta']['channel'] ) ) {
			$safe_meta['channel'] = substr( sanitize_key( $args['meta']['channel'] ), 0, 32 );
		}
		if ( ! empty( $safe_meta ) ) {
			$encoded = wp_json_encode( $safe_meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( is_string( $encoded ) ) {
				$meta_json = $encoded;
			}
		}
	}

	$data = array(
		'consent_id'     => $consent_id,
		'user_id'        => $user_id,
		'action'         => $action,
		'source'         => $source,
		'purpose'        => $purpose,
		'accepted'       => $accepted,
		'policy_version' => $policy_version,
		'ip_hash'        => $ip_hash,
		'ua_hash'        => $ua_hash,
		'created_at'     => gmdate( 'Y-m-d H:i:s' ),
	);
	$formats = array( '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' );

	if ( array_key_exists( 'analytics', $args ) && null !== $args['analytics'] ) {
		$data['analytics'] = $args['analytics'] ? 1 : 0;
		$formats[]         = '%d';
	}
	if ( array_key_exists( 'marketing', $args ) && null !== $args['marketing'] ) {
		$data['marketing'] = $args['marketing'] ? 1 : 0;
		$formats[]         = '%d';
	}
	if ( null !== $meta_json ) {
		$data['meta_json'] = $meta_json;
		$formats[]         = '%s';
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
	$inserted = $wpdb->insert( $table, $data, $formats );
	if ( false === $inserted ) {
		return false;
	}
	return (int) $wpdb->insert_id;
}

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
 * Parse a compact `nexxi_consent` cookie string (`v=2.3|a=0|m=0|ts=1798085000|cid=...`).
 * Fully backward-compatible with v2.2 cookies without `cid`.
 *
 * @param string $raw Raw cookie value.
 * @return array{decided:bool,analytics:bool,marketing:bool,version:string,ts:int,consent_id:string}|null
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
			$cid = isset( $kv['cid'] ) ? substr( preg_replace( '/[^0-9A-Za-z_-]/', '', $kv['cid'] ), 0, 64 ) : '';
			if ( '' !== $cid && ! preg_match( '/^[a-z0-9_-]{8,64}$/i', $cid ) ) {
				$cid = '';
			}
			return array(
				'decided'    => true,
				'analytics'  => ( '1' === $kv['a'] ),
				'marketing'  => ( '1' === $kv['m'] ),
				'version'    => '' !== $ver ? $ver : NEXXI_CONSENT_POLICY_VERSION,
				'ts'         => $ts,
				'consent_id' => $cid,
			);
		}
	}
	return null;
}

/**
 * Read current visitor consent state from `nexxi_consent` cookie.
 * Defaults to strict opt-in (decided=false, analytics=false, marketing=false) when absent.
 *
 * @return array{decided:bool,analytics:bool,marketing:bool,version:string,ts:int,consent_id:string}
 */
function nexxi_consent_get_state() {
	$default = array(
		'decided'    => false,
		'analytics'  => false,
		'marketing'  => false,
		'version'    => '',
		'ts'         => 0,
		'consent_id' => '',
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
 * Detect whether the current checkout request supplied explicit Terms & Privacy consent proof.
 * Never fabricates `accepted => true` for Admin/REST/internal orders or Store API calls lacking explicit consent.
 *
 * @return array{accepted:bool,channel:string}
 */
function nexxi_checkout_detect_explicit_terms_consent() {
	// 1. Classic WooCommerce Checkout POST.
	if ( ! empty( $_POST['terms'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return array(
			'accepted' => true,
			'channel'  => 'classic_checkout',
		);
	}
	if ( isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$parsed = array();
		parse_str( wp_unslash( $_POST['post_data'] ), $parsed ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! empty( $parsed['terms'] ) ) {
			return array(
				'accepted' => true,
				'channel'  => 'classic_checkout',
			);
		}
	}

	// 2. WooCommerce Store API (Blocks Checkout) explicit consent flag check.
	if ( doing_action( 'woocommerce_store_api_checkout_update_order_meta' ) ) {
		$raw_body = @file_get_contents( 'php://input' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		$payload  = is_string( $raw_body ) && '' !== trim( $raw_body ) ? json_decode( $raw_body, true ) : null;
		if ( is_array( $payload ) ) {
			$ext_accepted = ! empty( $payload['extensions']['nexxi-consent']['terms_accepted'] );
			$add_fields   = isset( $payload['additional_fields'] ) && is_array( $payload['additional_fields'] ) ? $payload['additional_fields'] : array();
			$field_ok     = ! empty( $add_fields['nexxi/terms_accepted'] ) || ! empty( $add_fields['terms'] );
			$direct_ok    = ! empty( $payload['terms'] ) || ! empty( $payload['terms_accepted'] );
			if ( $ext_accepted || $field_ok || $direct_ok ) {
				return array(
					'accepted' => true,
					'channel'  => 'store_api',
				);
			}
		}
	}

	return array(
		'accepted' => false,
		'channel'  => '',
	);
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
	if ( $has_marketing ) {
		$order->update_meta_data( '_nexxi_consent_marketing_at', gmdate( 'c' ) );
	}

	// Only persist `_nexxi_checkout_consent_log` with `accepted => true` when explicit terms proof is verified.
	$terms_proof = nexxi_checkout_detect_explicit_terms_consent();
	if ( $terms_proof['accepted'] && ! $order->meta_exists( '_nexxi_checkout_consent_log' ) ) {
		$client_ip = nexxi_consent_get_client_ip();
		$order->update_meta_data(
			'_nexxi_checkout_consent_log',
			array(
				'version'         => NEXXI_CONSENT_POLICY_VERSION,
				'purpose'         => 'order_processing_terms',
				'accepted'        => true,
				'channel'         => $terms_proof['channel'],
				'accepted_at'     => current_time( 'mysql' ),
				'accepted_at_utc' => gmdate( 'c' ),
				'ip_hash'         => nexxi_consent_salted_hash( $client_ip ),
			)
		);
	}
}
add_action( 'woocommerce_checkout_create_order', 'nexxi_record_order_consent_meta', 3, 1 );
add_action( 'woocommerce_store_api_checkout_update_order_meta', 'nexxi_record_order_consent_meta', 3, 1 );

/**
 * Persist server-side DB consent log rows (`checkout_terms` and `checkout_marketing`)
 * once the WooCommerce order has a persisted Order ID.
 *
 * @param WC_Order|int $order Order object or ID.
 * @return void
 */
function nexxi_record_order_consent_server_logs( $order ) {
	if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
		$order = wc_get_order( (int) $order );
	}
	if ( ! $order instanceof WC_Order ) {
		return;
	}
	$order_id = (int) $order->get_id();
	if ( $order_id <= 0 || '1' === (string) $order->get_meta( '_nexxi_consent_db_logged', true ) ) {
		return;
	}

	$uid           = (int) $order->get_customer_id();
	$has_marketing = '1' === (string) $order->get_meta( '_nexxi_consent_marketing', true );
	$has_analytics = '1' === (string) $order->get_meta( '_nexxi_consent_analytics', true );
	$terms_log     = $order->get_meta( '_nexxi_checkout_consent_log', true );
	$logged_any    = false;

	if ( is_array( $terms_log ) && ! empty( $terms_log['accepted'] ) ) {
		nexxi_consent_record_server_log(
			array(
				'user_id'   => $uid,
				'action'    => 'form_submit',
				'source'    => 'checkout_terms',
				'purpose'   => 'order_processing_terms',
				'analytics' => $has_analytics,
				'marketing' => $has_marketing,
				'accepted'  => 1,
				'meta'      => array(
					'order_id' => $order_id,
					'channel'  => isset( $terms_log['channel'] ) ? (string) $terms_log['channel'] : 'classic_checkout',
				),
			)
		);
		$logged_any = true;
	}

	if ( $has_marketing || nexxi_checkout_has_posted_marketing_optin() ) {
		nexxi_consent_record_server_log(
			array(
				'user_id'   => $uid,
				'action'    => 'grant',
				'source'    => 'checkout_marketing',
				'purpose'   => 'marketing_measurement',
				'analytics' => $has_analytics,
				'marketing' => 1,
				'accepted'  => 1,
				'meta'      => array(
					'order_id' => $order_id,
				),
			)
		);
		$logged_any = true;
	}

	if ( $logged_any ) {
		$order->update_meta_data( '_nexxi_consent_db_logged', '1' );
		$order->save_meta_data();
	}
}
add_action( 'woocommerce_checkout_order_created', 'nexxi_record_order_consent_server_logs', 10, 1 );
add_action( 'woocommerce_store_api_checkout_order_processed', 'nexxi_record_order_consent_server_logs', 10, 1 );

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
 * 3. GUEST + LOGGED-IN SERVER CONSENT AUDIT ENDPOINT (REST + LEGACY AJAX)
 *    100% LiteSpeed Full-Page Cache Safe — NO cached nonce required for Guests.
 * ========================================================================== */

/**
 * Append a cookie preference event to logged-in user's backward-compatible usermeta history.
 *
 * @param int    $uid       WordPress user ID.
 * @param bool   $analytics Analytics flag.
 * @param bool   $marketing Marketing flag.
 * @param string $source    UI source.
 * @param string $action    Consent action.
 * @param string $cid       Consent UUID.
 * @return void
 */
function nexxi_consent_append_user_cookie_history( $uid, $analytics, $marketing, $source, $action = 'update', $cid = '' ) {
	$uid = absint( $uid );
	if ( $uid <= 0 ) {
		return;
	}
	$history = get_user_meta( $uid, 'nexxi_cookie_consent_log', true );
	$history = is_array( $history ) ? $history : array();

	array_unshift(
		$history,
		array(
			'version'    => NEXXI_CONSENT_POLICY_VERSION,
			'consent_id' => $cid,
			'action'     => $action,
			'analytics'  => (bool) $analytics,
			'marketing'  => (bool) $marketing,
			'source'     => $source,
			'updated_at' => current_time( 'mysql' ),
			'ip_hash'    => nexxi_consent_salted_hash( nexxi_consent_get_client_ip() ),
		)
	);

	update_user_meta( $uid, 'nexxi_cookie_consent_log', array_slice( $history, 0, 20 ) );
}

/**
 * Verify Same-Origin (`Origin` or `Referer` matches current site host) for public Guest consent-log REST endpoint.
 *
 * @param WP_REST_Request $request REST request.
 * @return bool
 */
function nexxi_consent_verify_same_origin( WP_REST_Request $request ) {
	$home_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	$home_host = preg_replace( '/^www\./i', '', $home_host );
	if ( '' === $home_host ) {
		return false;
	}

	$origin = trim( (string) $request->get_header( 'origin' ) );
	if ( '' === $origin && ! empty( $_SERVER['HTTP_ORIGIN'] ) ) {
		$origin = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) );
	}
	if ( '' !== $origin ) {
		$origin_host = strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) );
		$origin_host = preg_replace( '/^www\./i', '', $origin_host );
		return '' !== $origin_host && hash_equals( $home_host, $origin_host );
	}

	$referer = trim( (string) $request->get_header( 'referer' ) );
	if ( '' === $referer && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
		$referer = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) );
	}
	if ( '' !== $referer ) {
		$ref_host = strtolower( (string) wp_parse_url( $referer, PHP_URL_HOST ) );
		$ref_host = preg_replace( '/^www\./i', '', $ref_host );
		return '' !== $ref_host && hash_equals( $home_host, $ref_host );
	}

	return false;
}

/**
 * Normalize strict boolean payload fields (`true`/`false`/`0`/`1`/`'0'`/`'1'`).
 *
 * @param mixed $val Raw value.
 * @return bool|null
 */
function nexxi_consent_parse_strict_bool( $val ) {
	if ( is_bool( $val ) ) {
		return $val;
	}
	if ( is_int( $val ) && ( 0 === $val || 1 === $val ) ) {
		return ( 1 === $val );
	}
	if ( is_string( $val ) ) {
		$clean = strtolower( trim( $val ) );
		if ( in_array( $clean, array( '1', 'true' ), true ) ) {
			return true;
		}
		if ( in_array( $clean, array( '0', 'false' ), true ) ) {
			return false;
		}
	}
	return null;
}

/**
 * REST callback for `POST /wp-json/nexxi/v1/consent-log` (Guest + Logged-in User server-side consent proof).
 *
 * @param WP_REST_Request $request REST request.
 * @return WP_REST_Response
 */
function nexxi_consent_rest_log_callback( WP_REST_Request $request ) {
	$no_cache_headers = array(
		'Cache-Control'             => 'no-store, no-cache, must-revalidate, max-age=0',
		'X-LiteSpeed-Cache-Control' => 'no-cache',
	);

	if ( ! nexxi_consent_verify_same_origin( $request ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'forbidden_origin' ), 403, $no_cache_headers );
	}

	// Rate-limit: max 30 requests per 10 minutes per salted IP hash.
	$ip_hash  = nexxi_consent_salted_hash( nexxi_consent_get_client_ip() );
	$rl_key   = 'nexxi_cl_rl_' . substr( $ip_hash, 0, 24 );
	$rl_count = (int) get_transient( $rl_key );
	if ( $rl_count >= 30 ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'rate_limited' ), 429, $no_cache_headers );
	}
	set_transient( $rl_key, $rl_count + 1, 10 * MINUTE_IN_SECONDS );

	$body = $request->get_json_params();
	if ( ! is_array( $body ) || empty( $body ) ) {
		$raw  = (string) $request->get_body();
		$body = '' !== trim( $raw ) ? json_decode( $raw, true ) : array();
	}
	if ( ! is_array( $body ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'invalid_json' ), 400, $no_cache_headers );
	}

	$consent_id = isset( $body['consent_id'] ) ? trim( (string) $body['consent_id'] ) : '';
	if ( ! preg_match( '/^[a-z0-9_-]{8,64}$/i', $consent_id ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'invalid_consent_id' ), 400, $no_cache_headers );
	}

	$allowed_actions = array( 'grant', 'update', 'revoke', 'reject' );
	$action          = isset( $body['action'] ) ? sanitize_key( (string) $body['action'] ) : '';
	if ( ! in_array( $action, $allowed_actions, true ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'invalid_action' ), 400, $no_cache_headers );
	}

	$allowed_sources = array( 'cmp_choice', 'cmp_choice_modal', 'cmp_banner', 'cmp_modal', 'checkout_optin' );
	$source          = isset( $body['source'] ) ? sanitize_key( (string) $body['source'] ) : '';
	if ( ! in_array( $source, $allowed_sources, true ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'invalid_source' ), 400, $no_cache_headers );
	}

	$analytics = array_key_exists( 'analytics', $body ) ? nexxi_consent_parse_strict_bool( $body['analytics'] ) : null;
	$marketing = array_key_exists( 'marketing', $body ) ? nexxi_consent_parse_strict_bool( $body['marketing'] ) : null;
	if ( null === $analytics || null === $marketing ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'invalid_flags' ), 400, $no_cache_headers );
	}

	$meta = array();
	if ( ! empty( $body['page_path'] ) && is_string( $body['page_path'] ) ) {
		$meta['page_path'] = $body['page_path'];
	}
	if ( array_key_exists( 'gpc', $body ) ) {
		$meta['gpc'] = (bool) $body['gpc'];
	}

	$uid       = is_user_logged_in() ? get_current_user_id() : 0;
	$insert_id = nexxi_consent_record_server_log(
		array(
			'consent_id' => $consent_id,
			'user_id'    => $uid,
			'action'     => $action,
			'source'     => $source,
			'purpose'    => 'cookie_preferences',
			'analytics'  => $analytics ? 1 : 0,
			'marketing'  => $marketing ? 1 : 0,
			'accepted'   => ( $analytics || $marketing ) ? 1 : 0,
			'meta'       => $meta,
		)
	);

	if ( $uid > 0 ) {
		nexxi_consent_append_user_cookie_history( $uid, $analytics, $marketing, $source, $action, $consent_id );
	}

	if ( false === $insert_id ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'storage_failed' ), 500, $no_cache_headers );
	}

	return new WP_REST_Response(
		array(
			'ok'             => true,
			'id'             => (int) $insert_id,
			'policy_version' => NEXXI_CONSENT_POLICY_VERSION,
		),
		200,
		$no_cache_headers
	);
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'nexxi/v1',
			'/consent-log',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'nexxi_consent_rest_log_callback',
			)
		);
	}
);

// Legacy authenticated AJAX handler retained for backward compatibility.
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
		if ( ! in_array( $source, array( 'cmp_choice', 'cmp_choice_modal', 'cmp_banner', 'cmp_modal', 'checkout_optin' ), true ) ) {
			$source = 'cmp_banner';
		}
		$cid    = isset( $_POST['consent_id'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['consent_id'] ) ) ) : '';
		$action = ( $analytics || $marketing ) ? 'update' : 'reject';

		nexxi_consent_append_user_cookie_history( $uid, $analytics, $marketing, $source, $action, $cid );
		nexxi_consent_record_server_log(
			array(
				'consent_id' => $cid,
				'user_id'    => $uid,
				'action'     => $action,
				'source'     => $source,
				'purpose'    => 'cookie_preferences',
				'analytics'  => $analytics ? 1 : 0,
				'marketing'  => $marketing ? 1 : 0,
				'accepted'   => ( $analytics || $marketing ) ? 1 : 0,
			)
		);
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
		$policy_ver       = NEXXI_CONSENT_POLICY_VERSION;
		$cookie_name      = NEXXI_CONSENT_COOKIE_NAME;
		$rest_consent_url = esc_url_raw( rest_url( 'nexxi/v1/consent-log' ) );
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
	var REST_CONSENT_URL = <?php echo wp_json_encode( $rest_consent_url ); ?>;
	var COOKIE_MAX_AGE = 180 * 24 * 60 * 60;

	var hasGPC = Boolean(
		(w.navigator && (w.navigator.globalPrivacyControl === true || w.navigator.doNotTrack === '1' || w.navigator.msDoNotTrack === '1')) ||
		w.doNotTrack === '1'
	);

	function generateUuidV4() {
		try {
			if (w.crypto && typeof w.crypto.randomUUID === 'function') {
				return w.crypto.randomUUID();
			}
			if (w.crypto && typeof w.crypto.getRandomValues === 'function') {
				var buf = new Uint8Array(16);
				w.crypto.getRandomValues(buf);
				buf[6] = (buf[6] & 15) | 64;
				buf[8] = (buf[8] & 63) | 128;
				var hex = [];
				for (var i = 0; i < 16; i++) {
					hex.push((buf[i] + 256).toString(16).slice(1));
				}
				return hex.slice(0, 4).join('') + '-' + hex.slice(4, 6).join('') + '-' + hex.slice(6, 8).join('') + '-' + hex.slice(8, 10).join('') + '-' + hex.slice(10, 16).join('');
			}
		} catch (e) {}
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
			var r = Math.random() * 16 | 0;
			var v = c === 'x' ? r : ((r & 3) | 8);
			return v.toString(16);
		});
	}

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
		var cid = (map.cid && /^[a-z0-9_-]{8,64}$/i.test(map.cid)) ? map.cid : '';
		return {
			decided: true,
			analytics: map.a === '1',
			marketing: map.m === '1',
			version: map.v || POLICY_VER,
			gpc: hasGPC,
			ts: parseInt(map.ts || '0', 10) || 0,
			cid: cid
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

	function writeConsentCookie(analytics, marketing, ts, cid) {
		var val = 'v=' + POLICY_VER + '|a=' + (analytics ? '1' : '0') + '|m=' + (marketing ? '1' : '0') + '|ts=' + ts;
		if (cid) {
			val += '|cid=' + cid;
		}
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

	function collectGoogleMeasurementIds() {
		var ids = ['GT-NNXM2DLF'];
		var addId = function(rawId) {
			if (!rawId) return;
			var clean = String(rawId).trim();
			if (/^(?:G|GT|AW|UA)-[A-Z0-9_-]+$/i.test(clean) && ids.indexOf(clean) === -1) {
				ids.push(clean);
			}
		};
		try {
			var scripts = d.querySelectorAll('script[data-nexxi-consent="analytics"][data-src], script[src*="googletagmanager.com/gtag/js"]');
			for (var i = 0; i < scripts.length; i++) {
				var u = scripts[i].getAttribute('data-src') || scripts[i].getAttribute('src') || '';
				var m = u.match(/[?&]id=([A-Z0-9_-]+)/i);
				if (m && m[1]) addId(m[1]);
			}
			if (Array.isArray(w.dataLayer)) {
				for (var j = 0; j < w.dataLayer.length; j++) {
					var entry = w.dataLayer[j];
					if (entry && entry[0] === 'config' && typeof entry[1] === 'string') {
						addId(entry[1]);
					}
				}
			}
			if (w.google_tag_data && w.google_tag_data.tidr && w.google_tag_data.tidr.destination) {
				for (var k in w.google_tag_data.tidr.destination) {
					if (Object.prototype.hasOwnProperty.call(w.google_tag_data.tidr.destination, k)) {
						addId(k);
					}
				}
			}
		} catch (e) {}
		return ids;
	}

	function syncGaDisableFlags(analyticsAllowed) {
		var disabled = !Boolean(analyticsAllowed);
		var ids = collectGoogleMeasurementIds();
		for (var i = 0; i < ids.length; i++) {
			w['ga-disable-' + ids[i]] = disabled;
		}
	}

	function updateGoogleConsent(analytics, marketing) {
		syncGaDisableFlags(analytics);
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
		ts: 0,
		cid: ''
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
			ts: Number(state.ts || 0),
			consent_id: String(state.cid || '')
		};
	}

	function persistServerConsentAudit(cid, action, analytics, marketing, source) {
		if (!REST_CONSENT_URL) return;
		try {
			var pagePath = (w.location && w.location.pathname) ? String(w.location.pathname).slice(0, 180) : '/';
			var payload = JSON.stringify({
				consent_id: cid,
				action: action,
				source: source || 'cmp_banner',
				analytics: Boolean(analytics),
				marketing: Boolean(marketing),
				page_path: pagePath,
				gpc: Boolean(hasGPC)
			});
			var headers = { 'Content-Type': 'application/json' };
			if (w.NexxiConsentAjax && w.NexxiConsentAjax.restNonce) {
				headers['X-WP-Nonce'] = w.NexxiConsentAjax.restNonce;
			}
			if (w.fetch) {
				w.fetch(REST_CONSENT_URL, {
					method: 'POST',
					credentials: 'same-origin',
					keepalive: true,
					headers: headers,
					body: payload
				}).catch(function() {});
				return;
			}
			if (w.navigator && typeof w.navigator.sendBeacon === 'function') {
				var blob = new Blob([payload], { type: 'application/json' });
				w.navigator.sendBeacon(REST_CONSENT_URL, blob);
			}
		} catch (e) {}
	}

	function applyStateRuntime(prevAnalytics, prevMarketing, isUserAction) {
		syncGaDisableFlags(state.analytics);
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

	// Enforce default-denied & GPC protection before any GA4 tag can run.
	if (!state.decided && hasGPC) {
		state.analytics = false;
		state.marketing = false;
	}
	syncGaDisableFlags(state.analytics);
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
			var wasDecided = Boolean(state.decided);
			var prevA = Boolean(state.analytics);
			var prevM = Boolean(state.marketing);
			var nextA = typeof opts.analytics === 'boolean' ? opts.analytics : prevA;
			var nextM = typeof opts.marketing === 'boolean' ? opts.marketing : prevM;
			var ts = Math.floor(Date.now() / 1000);
			var cid = (state.cid && /^[a-z0-9_-]{8,64}$/i.test(state.cid)) ? state.cid : generateUuidV4();
			var action = 'grant';
			if (!nextA && !nextM) {
				action = (prevA || prevM) ? 'revoke' : 'reject';
			} else if (wasDecided) {
				action = 'update';
			}
			state = {
				decided: true,
				analytics: nextA,
				marketing: nextM,
				version: POLICY_VER,
				gpc: hasGPC,
				ts: ts,
				cid: cid
			};
			writeConsentCookie(nextA, nextM, ts, cid);
			applyStateRuntime(prevA, prevM, true);
			persistServerConsentAudit(cid, action, nextA, nextM, opts.source || 'cmp_banner');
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
		},
		dismissChoice: function() {
			if (typeof api._dismissChoice === 'function') api._dismissChoice();
		}
	};

	w.nexxiConsent = api;

	function onDomReady() {
		syncGaDisableFlags(state.analytics);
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
 * 5. PA 2 CMP: CENTER CHOICE MODAL, POLICY BOTTOM BANNER, QUIET PILL & T2 MODAL
 *    (100% LITESPEED FULL-PAGE CACHE SAFE — HIDDEN BY DEFAULT FOR ZERO CLS)
 * ========================================================================== */

/**
 * Determine static CMP presentation mode for the current route without branching by visitor cookies.
 * - `policy`: Legal/policy pages -> compact bottom banner (`#nexxi-cmp-banner`), never center modal.
 * - `quiet` : Checkout, Order Received & Account pages -> compact corner pill (`#nexxi-cmp-pill`), never center modal.
 * - `choice`: Storefront & content pages -> 1-tap center choice dialog (`#nexxi-cmp-choice`) after LCP paint.
 *
 * @return string 'policy'|'quiet'|'choice'
 */
function nexxi_consent_get_page_mode() {
	$req_path = '';
	if ( ! empty( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) {
		$parsed_path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
		if ( is_string( $parsed_path ) ) {
			$req_path = '/' . trim( strtolower( $parsed_path ), '/' ) . '/';
		}
	}

	$policy_slugs = array( 'chinh-sach-bao-mat', 'dieu-khoan-su-dung', 'doi-tra', 'van-chuyen' );
	if ( function_exists( 'is_page' ) && is_page( $policy_slugs ) ) {
		return 'policy';
	}
	foreach ( $policy_slugs as $slug ) {
		if ( '' !== $req_path && 0 === strpos( $req_path, '/' . $slug . '/' ) ) {
			return 'policy';
		}
	}

	if (
		( function_exists( 'is_checkout' ) && is_checkout() )
		|| ( function_exists( 'is_order_received_page' ) && is_order_received_page() )
		|| ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) )
		|| ( function_exists( 'is_account_page' ) && is_account_page() )
	) {
		return 'quiet';
	}
	if (
		'' !== $req_path
		&& (
			0 === strpos( $req_path, '/thanh-toan/' )
			|| 0 === strpos( $req_path, '/tai-khoan/' )
			|| false !== strpos( $req_path, '/order-received/' )
		)
	) {
		return 'quiet';
	}

	return 'choice';
}

add_action(
	'wp_footer',
	static function () {
		if ( is_admin() ) {
			return;
		}
		$privacy_cookie_url = function_exists( 'nexxi_kids_page_url' )
			? nexxi_kids_page_url( 'chinh-sach-bao-mat' ) . '#cookie'
			: home_url( '/chinh-sach-bao-mat/#cookie' );
		$cmp_mode = nexxi_consent_get_page_mode();
		?>
<style id="nexxi-cmp-style" data-no-optimize="1">
#nexxi-cmp-choice[hidden],#nexxi-cmp-banner[hidden],#nexxi-cmp-pill[hidden],#nexxi-cmp-modal[hidden],#nexxi-cmp-gpc-note[hidden]{display:none!important}
.nexxi-cmp-btn{box-sizing:border-box;appearance:none;display:inline-flex;align-items:center;justify-content:center;text-align:center;min-height:44px;padding:11px 16px;border-radius:999px;font-family:"Quicksand",sans-serif;font-size:14px;font-weight:700;line-height:1.25;letter-spacing:0;margin:0;cursor:pointer;text-decoration:none;box-shadow:none;transition:background-color .15s ease,border-color .15s ease,color .15s ease}
.nexxi-cmp-btn:focus-visible{outline:2px solid #031444;outline-offset:2px}
.nexxi-cmp-btn--accept{background:#ae3115;color:#ffffff;border:1.5px solid #ae3115}
.nexxi-cmp-btn--accept:hover{background:#8c240d;border-color:#8c240d}
.nexxi-cmp-btn--reject{background:#031444;color:#ffffff;border:1.5px solid #031444}
.nexxi-cmp-btn--reject:hover{background:#020d2e;border-color:#020d2e}
.nexxi-cmp-btn--outline{background:#ffffff;color:#031444;border:1.5px solid #031444}
.nexxi-cmp-btn--outline:hover{background:#f5f3ef;border-color:#020d2e}
.nexxi-cmp-btn-link{box-sizing:border-box;appearance:none;display:inline-flex;align-items:center;justify-content:center;width:100%;min-height:36px;margin:8px 0 0;padding:6px 12px;border:1px solid transparent;border-radius:999px;background:transparent;font-family:"Quicksand",sans-serif;font-size:13px;font-weight:700;line-height:1.25;color:#031444;text-decoration:underline;text-underline-offset:3px;cursor:pointer;transition:background-color .15s ease}
.nexxi-cmp-btn-link:hover{background:rgba(3,20,68,.06)}
.nexxi-cmp-btn-link:focus-visible{outline:2px solid #031444;outline-offset:2px}
.nexxi-cmp-equal-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;align-items:stretch;width:100%}
.nexxi-cmp-equal-grid .nexxi-cmp-btn{width:100%}
#nexxi-cmp-choice{position:fixed;inset:0;z-index:99994;background:rgba(3,20,68,.54);display:flex;align-items:center;justify-content:center;padding:16px;padding-bottom:calc(16px + env(safe-area-inset-bottom,0px));font-family:"Nunito Sans",sans-serif;box-sizing:border-box}
.nexxi-cmp-choice-dialog{box-sizing:border-box;width:100%;max-width:520px;max-height:calc(100vh - 32px);max-height:calc(100dvh - 32px);overflow-y:auto;-webkit-overflow-scrolling:touch;background:#fffaf7;color:#1b1c1a;border-radius:24px;border:1px solid #f0d7ce;box-shadow:0 24px 60px rgba(3,20,68,.26);padding:24px}
.nexxi-cmp-choice-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:10px}
.nexxi-cmp-choice-title{margin:0;font-family:"Quicksand",sans-serif;font-size:19px;font-weight:700;line-height:1.3;color:#031444;outline:none}
.nexxi-cmp-choice-close,.nexxi-cmp-close{box-sizing:border-box;appearance:none;width:36px;height:36px;border-radius:999px;border:1px solid #d7cfc7;background:#ffffff;color:#031444;font-size:21px;line-height:1;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;padding:0;margin:0;transition:background-color .15s ease,border-color .15s ease,color .15s ease}
.nexxi-cmp-choice-close:hover,.nexxi-cmp-close:hover{background:#ffdad2;color:#ae3115;border-color:#ae3115}
.nexxi-cmp-choice-close:focus-visible,.nexxi-cmp-close:focus-visible{outline:2px solid #031444;outline-offset:2px}
.nexxi-cmp-choice-desc{margin:0 0 18px;color:#45464f;font-size:14px;line-height:1.6}
.nexxi-cmp-choice-desc a,.nexxi-cmp-text a{color:#ae3115;font-weight:700;text-decoration:underline}
.nexxi-cmp-choice-note{margin:10px 0 0;font-size:12px;line-height:1.5;color:#5b5d67;text-align:center}
#nexxi-cmp-banner{box-sizing:border-box;position:fixed;left:12px;right:12px;bottom:calc(12px + env(safe-area-inset-bottom,0px));z-index:99990;max-width:980px;margin:0 auto;background:#fffaf7;color:#1b1c1a;border:1px solid #f0d7ce;border-radius:20px;box-shadow:0 16px 40px rgba(3,20,68,.16);padding:16px 18px;font-family:"Nunito Sans",sans-serif;font-size:13.5px;line-height:1.5}
.nexxi-cmp-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px}
.nexxi-cmp-copy{flex:1 1 340px;min-width:0}
.nexxi-cmp-title{margin:0 0 4px;font-family:"Quicksand",sans-serif;font-size:15px;font-weight:700;color:#031444}
.nexxi-cmp-text{margin:0;color:#45464f;font-size:13px;line-height:1.55}
.nexxi-cmp-banner-actions{flex:1 1 420px;max-width:460px;min-width:280px}
.nexxi-cmp-banner-actions .nexxi-cmp-btn-link{margin-top:6px}
#nexxi-cmp-pill{box-sizing:border-box;position:fixed;left:16px;bottom:calc(16px + env(safe-area-inset-bottom,0px));z-index:99985;appearance:none;display:inline-flex;align-items:center;gap:7px;min-height:38px;padding:8px 14px;border-radius:999px;background:#fffaf7;color:#031444;border:1.5px solid #031444;box-shadow:0 8px 24px rgba(3,20,68,.16);font-family:"Quicksand",sans-serif;font-size:12.5px;font-weight:700;line-height:1.2;cursor:pointer;transition:background-color .15s ease,border-color .15s ease}
#nexxi-cmp-pill:hover{background:#f5f3ef}
#nexxi-cmp-pill:focus-visible{outline:2px solid #ae3115;outline-offset:2px}
#nexxi-cmp-modal{box-sizing:border-box;position:fixed;inset:0;z-index:99996;background:rgba(3,20,68,.54);display:flex;align-items:center;justify-content:center;padding:16px;padding-bottom:calc(16px + env(safe-area-inset-bottom,0px));font-family:"Nunito Sans",sans-serif}
.nexxi-cmp-dialog{box-sizing:border-box;width:100%;max-width:560px;max-height:calc(100vh - 32px);max-height:calc(100dvh - 32px);overflow-y:auto;-webkit-overflow-scrolling:touch;background:#fffaf7;color:#1b1c1a;border-radius:24px;border:1px solid #f0d7ce;box-shadow:0 24px 60px rgba(3,20,68,.26);padding:22px}
.nexxi-cmp-dialog-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}
.nexxi-cmp-dialog-title{margin:0;font-family:"Quicksand",sans-serif;font-size:18px;font-weight:700;color:#031444;outline:none}
.nexxi-cmp-gpc-note{margin:0 0 12px;padding:10px 12px;border-radius:12px;background:#eef2ff;border:1px solid #c7d2fe;color:#1e3a8a;font-size:12.5px;line-height:1.5}
.nexxi-cmp-group{padding:12px 14px;border-radius:14px;background:#ffffff;border:1px solid #ece4dc;margin-bottom:10px}
.nexxi-cmp-group-top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:4px}
.nexxi-cmp-group-name{font-family:"Quicksand",sans-serif;font-size:14px;font-weight:700;color:#031444}
.nexxi-cmp-group-desc{margin:0;font-size:12.5px;color:#45464f;line-height:1.5}
.nexxi-cmp-badge{display:inline-block;padding:3px 10px;border-radius:999px;background:#dcfce7;color:#166534;font-family:"Quicksand",sans-serif;font-size:11.5px;font-weight:700}
.nexxi-cmp-toggle{display:inline-flex;align-items:center;gap:6px;cursor:pointer;font-family:"Quicksand",sans-serif;font-size:12.5px;font-weight:700;color:#031444}
.nexxi-cmp-toggle input{width:18px;height:18px;accent-color:#ae3115;cursor:pointer}
.nexxi-cmp-dialog-foot{display:flex;flex-direction:column;gap:8px;margin-top:16px;padding-top:14px;border-top:1px solid #ece4dc}
.nexxi-cmp-dialog-foot .nexxi-cmp-btn--outline{width:100%}
@media (max-width:768px){#nexxi-cmp-pill{left:12px;bottom:calc(76px + env(safe-area-inset-bottom,0px))}}
@media (max-width:640px){.nexxi-cmp-choice-dialog,.nexxi-cmp-dialog{padding:20px;border-radius:20px}.nexxi-cmp-choice-title{font-size:17px}.nexxi-cmp-equal-grid{grid-template-columns:1fr}#nexxi-cmp-banner{left:8px;right:8px;bottom:calc(8px + env(safe-area-inset-bottom,0px));padding:14px}.nexxi-cmp-banner-actions{max-width:none;min-width:0;width:100%}}
</style>

<div id="nexxi-cmp-root" data-nexxi-cmp-mode="<?php echo esc_attr( $cmp_mode ); ?>">
	<div id="nexxi-cmp-choice" role="dialog" aria-modal="true" aria-labelledby="nexxi-cmp-choice-title" hidden style="display:none;">
		<div class="nexxi-cmp-choice-dialog">
			<div class="nexxi-cmp-choice-head">
				<h2 id="nexxi-cmp-choice-title" class="nexxi-cmp-choice-title" tabindex="-1">Tùy chọn Cookie &amp; Quyền riêng tư tại NEXXI</h2>
				<button type="button" class="nexxi-cmp-choice-close" aria-label="Đóng hộp thoại tùy chọn Cookie (giữ mặc định tắt nhóm không thiết yếu)" data-nexxi-cmp-action="choice-dismiss">&times;</button>
			</div>
			<p class="nexxi-cmp-choice-desc">
				NEXXI dùng Cookie thiết yếu để giữ giỏ hàng và bảo mật phiên truy cập. Cookie phân tích và đo lường quảng cáo mặc định đang tắt, chỉ bật khi Quý khách đồng ý để cải thiện trang web và gợi ý ưu đãi phù hợp.
				<a href="<?php echo esc_url( $privacy_cookie_url ); ?>">Xem Chính sách Cookie.</a>
			</p>
			<div class="nexxi-cmp-equal-grid">
				<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--accept" data-nexxi-cmp-action="choice-accept">Đồng ý tất cả</button>
				<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--reject" data-nexxi-cmp-action="choice-reject">Từ chối không thiết yếu</button>
			</div>
			<button type="button" class="nexxi-cmp-btn-link" data-nexxi-cmp-action="customize">Tùy chỉnh</button>
			<p class="nexxi-cmp-choice-note">Chọn &quot;Từ chối không thiết yếu&quot; vẫn mua sắm và hưởng ưu đãi bình thường; có thể đổi lựa chọn bất cứ lúc nào ở chân trang.</p>
		</div>
	</div>

	<div id="nexxi-cmp-banner" role="region" aria-label="Tùy chọn Cookie và quyền riêng tư" hidden style="display:none;">
		<div class="nexxi-cmp-row">
			<div class="nexxi-cmp-copy">
				<p class="nexxi-cmp-title">Tùy chọn Cookie &amp; Quyền riêng tư tại NEXXI</p>
				<p class="nexxi-cmp-text">
					NEXXI dùng Cookie thiết yếu để giữ giỏ hàng và bảo mật phiên truy cập. Cookie phân tích và đo lường quảng cáo mặc định đang tắt, chỉ bật khi Quý khách đồng ý để cải thiện trang web và gợi ý ưu đãi phù hợp.
					<a href="<?php echo esc_url( $privacy_cookie_url ); ?>">Xem Chính sách Cookie.</a>
				</p>
			</div>
			<div class="nexxi-cmp-banner-actions">
				<div class="nexxi-cmp-equal-grid">
					<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--accept" data-nexxi-cmp-action="accept">Đồng ý tất cả</button>
					<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--reject" data-nexxi-cmp-action="reject">Từ chối không thiết yếu</button>
				</div>
				<button type="button" class="nexxi-cmp-btn-link" data-nexxi-cmp-action="customize">Tùy chỉnh</button>
			</div>
		</div>
	</div>

	<button type="button" id="nexxi-cmp-pill" aria-label="Mở tùy chọn Cookie và quyền riêng tư" data-nexxi-cmp-action="customize" hidden style="display:none;">
		<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
		<span>Tùy chọn Cookie</span>
	</button>

	<div id="nexxi-cmp-modal" role="dialog" aria-modal="true" aria-labelledby="nexxi-cmp-modal-title" hidden style="display:none;">
		<div class="nexxi-cmp-dialog">
			<div class="nexxi-cmp-dialog-head">
				<h2 id="nexxi-cmp-modal-title" class="nexxi-cmp-dialog-title" tabindex="-1">Tùy chỉnh quyền riêng tư &amp; Cookie</h2>
				<button type="button" class="nexxi-cmp-close" aria-label="Đóng bảng tùy chọn Cookie" data-nexxi-cmp-action="close">&times;</button>
			</div>
			<p class="nexxi-cmp-text" style="margin:0 0 12px;">
				Quý khách có thể lựa chọn đồng ý hoặc từ chối từng nhóm Cookie không thiết yếu theo Luật Bảo vệ dữ liệu cá nhân 91/2025/QH15 và thay đổi quyết định bất cứ lúc nào.
				<a href="<?php echo esc_url( $privacy_cookie_url ); ?>">Xem Chính sách Cookie.</a>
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
				<div class="nexxi-cmp-equal-grid">
					<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--accept" data-nexxi-cmp-action="modal-accept">Đồng ý tất cả</button>
					<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--reject" data-nexxi-cmp-action="modal-reject">Từ chối không thiết yếu</button>
				</div>
				<button type="button" class="nexxi-cmp-btn nexxi-cmp-btn--outline" data-nexxi-cmp-action="modal-save">Lưu tùy chọn</button>
			</div>
		</div>
	</div>
</div>

<?php if ( is_user_logged_in() ) : ?>
<script id="nexxi-cmp-auth-ajax" data-no-optimize="1" data-no-defer="1">
window.NexxiConsentAjax = <?php echo wp_json_encode( array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'nexxi_cookie_consent_nonce' ), 'restNonce' => wp_create_nonce( 'wp_rest' ) ) ); ?>;
</script>
<?php endif; ?>

<script id="nexxi-cmp-ui" data-no-optimize="1" data-no-defer="1">
(function(w, d) {
	'use strict';
	var cmp = w.nexxiConsent;
	if (!cmp) return;

	var root = d.getElementById('nexxi-cmp-root');
	var choice = d.getElementById('nexxi-cmp-choice');
	var choiceTitle = d.getElementById('nexxi-cmp-choice-title');
	var banner = d.getElementById('nexxi-cmp-banner');
	var pill = d.getElementById('nexxi-cmp-pill');
	var modal = d.getElementById('nexxi-cmp-modal');
	var modalTitle = d.getElementById('nexxi-cmp-modal-title');
	var chkAnalytics = d.getElementById('nexxi-cmp-opt-analytics');
	var chkMarketing = d.getElementById('nexxi-cmp-opt-marketing');
	var gpcNote = d.getElementById('nexxi-cmp-gpc-note');

	var DISMISS_KEY = 'nexxi_cmp_dismissed';
	var dismissedFallback = false;
	var choiceTimer = null;
	var scrollLocked = false;
	var prevBodyOverflow = '';
	var lastFocusedEl = null;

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

	function lockBodyScroll() {
		if (scrollLocked || !d.body) return;
		prevBodyOverflow = d.body.style.overflow || '';
		d.body.style.overflow = 'hidden';
		scrollLocked = true;
	}
	function unlockBodyScroll() {
		if (!scrollLocked || !d.body) return;
		d.body.style.overflow = prevBodyOverflow;
		scrollLocked = false;
	}

	function focusHeading(el) {
		if (!el || typeof el.focus !== 'function') return;
		try {
			el.focus({ preventScroll: true });
		} catch (e) {
			try { el.focus(); } catch (e2) {}
		}
	}

	function restoreFocus(fallbackEl) {
		var target = (lastFocusedEl && typeof lastFocusedEl.focus === 'function' && d.contains(lastFocusedEl)) ? lastFocusedEl : fallbackEl;
		lastFocusedEl = null;
		if (target && typeof target.focus === 'function') {
			try { target.focus({ preventScroll: true }); } catch (e) {}
		}
	}

	function isBotOrCrawler() {
		var ua = (w.navigator && w.navigator.userAgent) ? String(w.navigator.userAgent) : '';
		if (/Googlebot|Google-InspectionTool|Bingbot|Applebot|DuckDuckBot|Yandex|Baiduspider|facebookexternalhit|Chrome-Lighthouse|PTST|HeadlessChrome/i.test(ua)) {
			return true;
		}
		if (w.navigator && w.navigator.webdriver === true) {
			return true;
		}
		return false;
	}

	function resolvePageMode() {
		var path = '/';
		try {
			path = '/' + String((w.location && w.location.pathname) || '').toLowerCase().replace(/^\/+|\/+$/g, '') + '/';
			if (path === '//') path = '/';
		} catch (e) {}
		if (/^\/(chinh-sach-bao-mat|dieu-khoan-su-dung|doi-tra|van-chuyen)\//.test(path)) {
			return 'policy';
		}
		if (/^\/(thanh-toan|tai-khoan)\//.test(path) || path.indexOf('/order-received/') !== -1) {
			return 'quiet';
		}
		var attr = root ? String(root.getAttribute('data-nexxi-cmp-mode') || '').trim() : '';
		if (attr === 'policy' || attr === 'quiet' || attr === 'choice') {
			return attr;
		}
		return 'choice';
	}

	function isChoiceDismissed() {
		try {
			return Boolean(w.sessionStorage && w.sessionStorage.getItem(DISMISS_KEY) === '1');
		} catch (e) {
			return dismissedFallback;
		}
	}
	function markChoiceDismissed() {
		dismissedFallback = true;
		try {
			if (w.sessionStorage) w.sessionStorage.setItem(DISMISS_KEY, '1');
		} catch (e) {}
	}
	function clearChoiceDismissed() {
		dismissedFallback = false;
		try {
			if (w.sessionStorage) w.sessionStorage.removeItem(DISMISS_KEY);
		} catch (e) {}
	}

	function cancelChoiceTimer() {
		if (choiceTimer !== null) {
			w.clearTimeout(choiceTimer);
			choiceTimer = null;
		}
	}

	function openChoice() {
		var st = cmp.get();
		if (st.decided || st.gpc || isBotOrCrawler() || isChoiceDismissed()) return;
		if (modal && !modal.hidden) return;
		if (resolvePageMode() !== 'choice') return;
		lastFocusedEl = d.activeElement || null;
		hideEl(banner);
		hideEl(pill);
		showEl(choice, 'flex');
		lockBodyScroll();
		focusHeading(choiceTitle);
	}

	function scheduleChoiceOpen() {
		if (choiceTimer !== null || (choice && !choice.hidden)) return;
		var raf = w.requestAnimationFrame || function(cb) { return w.setTimeout(cb, 16); };
		raf(function() {
			choiceTimer = w.setTimeout(function() {
				choiceTimer = null;
				openChoice();
			}, 250);
		});
	}

	function dismissChoice() {
		cancelChoiceTimer();
		markChoiceDismissed();
		hideEl(choice);
		unlockBodyScroll();
		var st = cmp.get();
		if (!st.decided && !isBotOrCrawler() && (!modal || modal.hidden)) {
			showEl(pill, 'inline-flex');
			restoreFocus(pill);
		} else {
			restoreFocus(null);
		}
	}

	function syncUI() {
		var st = cmp.get();
		if (chkAnalytics) chkAnalytics.checked = Boolean(st.analytics);
		if (chkMarketing) chkMarketing.checked = Boolean(st.marketing);
		if (gpcNote) gpcNote.hidden = !st.gpc;

		if (modal && !modal.hidden) {
			cancelChoiceTimer();
			hideEl(choice);
			hideEl(banner);
			hideEl(pill);
			return;
		}

		if (st.decided) {
			cancelChoiceTimer();
			clearChoiceDismissed();
			hideEl(choice);
			hideEl(banner);
			hideEl(pill);
			unlockBodyScroll();
			return;
		}

		if (isBotOrCrawler()) {
			cancelChoiceTimer();
			hideEl(choice);
			hideEl(banner);
			hideEl(pill);
			unlockBodyScroll();
			return;
		}

		if (st.gpc) {
			cancelChoiceTimer();
			hideEl(choice);
			hideEl(banner);
			unlockBodyScroll();
			showEl(pill, 'inline-flex');
			return;
		}

		var mode = resolvePageMode();
		if (mode === 'policy') {
			cancelChoiceTimer();
			hideEl(choice);
			hideEl(pill);
			unlockBodyScroll();
			showEl(banner, 'block');
			return;
		}

		if (mode === 'quiet') {
			cancelChoiceTimer();
			hideEl(choice);
			hideEl(banner);
			unlockBodyScroll();
			showEl(pill, 'inline-flex');
			return;
		}

		if (isChoiceDismissed()) {
			cancelChoiceTimer();
			hideEl(choice);
			hideEl(banner);
			unlockBodyScroll();
			showEl(pill, 'inline-flex');
			return;
		}

		hideEl(banner);
		hideEl(pill);
		scheduleChoiceOpen();
	}

	function openModal() {
		cancelChoiceTimer();
		var st = cmp.get();
		if (chkAnalytics) chkAnalytics.checked = Boolean(st.analytics);
		if (chkMarketing) chkMarketing.checked = Boolean(st.marketing);
		if (gpcNote) gpcNote.hidden = !st.gpc;
		if (!lastFocusedEl) {
			lastFocusedEl = d.activeElement || null;
		}
		hideEl(choice);
		hideEl(banner);
		hideEl(pill);
		showEl(modal, 'flex');
		lockBodyScroll();
		focusHeading(modalTitle);
	}

	function closeModal() {
		var st = cmp.get();
		if (!st.decided && !st.gpc && !isBotOrCrawler() && resolvePageMode() === 'choice') {
			markChoiceDismissed();
		}
		hideEl(modal);
		unlockBodyScroll();
		syncUI();
		restoreFocus(pill && !pill.hidden ? pill : null);
	}

	function trapTabKey(dialogContainer, e) {
		if (!dialogContainer) return;
		var focusables = dialogContainer.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])');
		if (!focusables || !focusables.length) return;
		var first = focusables[0];
		var last = focusables[focusables.length - 1];
		if (e.shiftKey) {
			if (d.activeElement === first || !dialogContainer.contains(d.activeElement)) {
				e.preventDefault();
				last.focus();
			}
		} else if (d.activeElement === last || !dialogContainer.contains(d.activeElement)) {
			e.preventDefault();
			first.focus();
		}
	}

	cmp._syncUI = syncUI;
	cmp._openModal = openModal;
	cmp._closeModal = closeModal;
	cmp._dismissChoice = dismissChoice;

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
			if (act === 'choice-accept') {
				cancelChoiceTimer();
				clearChoiceDismissed();
				hideEl(choice);
				hideEl(modal);
				unlockBodyScroll();
				cmp.acceptAll('cmp_choice_modal');
				restoreFocus(null);
			} else if (act === 'choice-reject') {
				cancelChoiceTimer();
				clearChoiceDismissed();
				hideEl(choice);
				hideEl(modal);
				unlockBodyScroll();
				cmp.rejectAll('cmp_choice_modal');
				restoreFocus(null);
			} else if (act === 'choice-dismiss') {
				dismissChoice();
			} else if (act === 'accept') {
				cancelChoiceTimer();
				clearChoiceDismissed();
				hideEl(modal);
				unlockBodyScroll();
				cmp.acceptAll('cmp_banner');
			} else if (act === 'reject') {
				cancelChoiceTimer();
				clearChoiceDismissed();
				hideEl(modal);
				unlockBodyScroll();
				cmp.rejectAll('cmp_banner');
			} else if (act === 'customize') {
				openModal();
			} else if (act === 'close') {
				closeModal();
			} else if (act === 'modal-accept') {
				cancelChoiceTimer();
				clearChoiceDismissed();
				hideEl(modal);
				hideEl(choice);
				unlockBodyScroll();
				cmp.acceptAll('cmp_modal');
				restoreFocus(null);
			} else if (act === 'modal-reject') {
				cancelChoiceTimer();
				clearChoiceDismissed();
				hideEl(modal);
				hideEl(choice);
				unlockBodyScroll();
				cmp.rejectAll('cmp_modal');
				restoreFocus(null);
			} else if (act === 'modal-save') {
				cancelChoiceTimer();
				clearChoiceDismissed();
				hideEl(modal);
				hideEl(choice);
				unlockBodyScroll();
				cmp.set({
					analytics: Boolean(chkAnalytics && chkAnalytics.checked),
					marketing: Boolean(chkMarketing && chkMarketing.checked),
					source: 'cmp_modal'
				});
				restoreFocus(null);
			}
			return;
		}

		if (modal && !modal.hidden && target === modal) {
			closeModal();
			return;
		}
		if (choice && !choice.hidden && target === choice) {
			dismissChoice();
		}
	});

	d.addEventListener('keydown', function(e) {
		var isEsc = (e.key === 'Escape' || e.keyCode === 27);
		var isTab = (e.key === 'Tab' || e.keyCode === 9);
		if (modal && !modal.hidden) {
			if (isEsc) {
				e.preventDefault();
				closeModal();
			} else if (isTab) {
				trapTabKey(modal, e);
			}
			return;
		}
		if (choice && !choice.hidden) {
			if (isEsc) {
				e.preventDefault();
				dismissChoice();
			} else if (isTab) {
				trapTabKey(choice, e);
			}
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
