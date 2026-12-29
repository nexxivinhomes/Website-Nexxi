<?php
/**
 * Plugin Name: NEXXI Kids Commerce
 * Description: Size recommendations, Pancake POS SKU & Variation Image Manager, Yoast SEO REST Bridge, Unlimited WC REST Variations Sync Bridge, Edge .htaccess Rules & Fast Well-Known 404 Guard, and NEXXI Kids service details for WooCommerce.
 * Version: 1.6.8
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: nexxi-kids-commerce
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Layer B — Ultra-early PHP Fast 404 for non-existent /.well-known/* probes
 * (e.g. /.well-known/ucp, /.well-known/oauth-authorization-server, /.well-known/mcp/*)
 * before WooCommerce, Yoast SEO, Elementor, or Theme boot.
 * Preserves /.well-known/acme-challenge/ (AutoSSL) and any real static file on disk.
 */
if ( ! function_exists( 'nexxi_commerce_fast_well_known_404' ) ) {
	function nexxi_commerce_fast_well_known_404() {
		if ( PHP_SAPI === 'cli' || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$raw_uri  = (string) $_SERVER['REQUEST_URI']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$req_path = (string) parse_url( $raw_uri, PHP_URL_PATH );
		if ( '' === $req_path ) {
			return;
		}
		$decoded_path = rawurldecode( $req_path );
		if ( ! preg_match( '#^/\.well-known(?:/(.*))?$#i', $decoded_path, $m ) ) {
			return;
		}
		$sub = isset( $m[1] ) ? ltrim( (string) $m[1], '/' ) : '';
		if ( preg_match( '#^acme-challenge(?:/|$)#i', $sub ) ) {
			return;
		}
		if ( '' !== $sub && false === strpos( $sub, '..' ) && false === strpos( $sub, "\0" ) ) {
			$disk_path = rtrim( ABSPATH, '/\\' ) . DIRECTORY_SEPARATOR . '.well-known' . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $sub );
			if ( is_file( $disk_path ) ) {
				return;
			}
		}
		if ( ! headers_sent() ) {
			http_response_code( 404 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Cache-Control: public, max-age=86400' );
			header( 'X-LiteSpeed-Cache-Control: public,max-age=86400' );
		}
		echo '404 Not Found';
		exit;
	}
}
add_action( 'plugins_loaded', 'nexxi_commerce_fast_well_known_404', 0 );

/**
 * Layer A — One-time .htaccess migration (nexxi_htaccess_edge_rules_v3):
 *  - Preserve HTTP_AUTHORIZATION header for WordPress/WooCommerce REST API Basic Auth
 *  - 1-hop canonical redirect http(s)://www.nexxi.vn & http://nexxi.vn -> https://nexxi.vn (excludes /.well-known/acme-challenge/)
 *  - Direct static pass-through for physical /llms.txt & /robots.txt (with 1h LiteSpeed Edge cache)
 *  - Static webserver-level Fast 404 on missing /.well-known/* probes (< 30ms, zero PHP, preserves acme-challenge/)
 *  - LiteSpeed ForceType + Header Content-Type UTF-8 enforcement on /llms.txt
 *  - 5 HTTP Security Headers (HSTS, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, CSP frame-ancestors/upgrade-insecure-requests) & hide X-Powered-By
 */
if ( ! function_exists( 'nexxi_ensure_htaccess_edge_rules' ) ) {
	function nexxi_ensure_htaccess_edge_rules() {
		if ( '1' === (string) get_option( 'nexxi_htaccess_edge_rules_v3', '0' ) ) {
			return;
		}
		if ( ! defined( 'ABSPATH' ) ) {
			return;
		}
		$htaccess = ABSPATH . '.htaccess';
		if ( ! is_file( $htaccess ) || ! is_readable( $htaccess ) || ! is_writable( $htaccess ) ) {
			return;
		}
		$content = (string) @file_get_contents( $htaccess ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( '' === trim( $content ) ) {
			return;
		}

		// Clean up legacy v1/v2 blocks before inserting clean v3 rules.
		$cleaned = preg_replace( '/# BEGIN NEXXI-FAST-WELL-KNOWN\b.*?# END NEXXI-FAST-WELL-KNOWN\s*/s', '', $content );
		if ( is_string( $cleaned ) ) {
			$content = $cleaned;
		}
		$cleaned = preg_replace( '/# BEGIN NEXXI-EDGE-RULES\b.*?# END NEXXI-EDGE-RULES\s*/s', '', $content );
		if ( is_string( $cleaned ) ) {
			$content = $cleaned;
		}

		$block = implode(
			"\n",
			array(
				'# BEGIN NEXXI-EDGE-RULES',
				'<IfModule mod_setenvif.c>',
				'SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1',
				'</IfModule>',
				'',
				'<IfModule mod_rewrite.c>',
				'RewriteEngine On',
				'',
				'# 1-hop canonical HTTPS non-www (exclude ACME AutoSSL HTTP-01 challenge)',
				'RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/ [NC]',
				'RewriteCond %{HTTPS} !=on [OR]',
				'RewriteCond %{HTTP_HOST} ^www\.nexxi\.vn$ [NC]',
				'RewriteRule ^(.*)$ https://nexxi.vn/$1 [R=301,L,NE]',
				'',
				'# Direct pass-through for physical llms.txt & robots.txt',
				'RewriteCond %{REQUEST_FILENAME} -f',
				'RewriteRule ^(?:llms\.txt|robots\.txt)$ - [L]',
				'',
				'# Fast 404 for unknown /.well-known/* probes (preserve acme-challenge & real files)',
				'RewriteCond %{REQUEST_URI} ^/\.well-known/ [NC]',
				'RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/ [NC]',
				'RewriteCond %{REQUEST_FILENAME} !-f',
				'RewriteCond %{REQUEST_FILENAME} !-d',
				'RewriteRule ^ - [R=404,L]',
				'</IfModule>',
				'',
				'<Files "llms.txt">',
				'ForceType "text/plain; charset=utf-8"',
				'<IfModule mod_headers.c>',
				'Header set Content-Type "text/plain; charset=utf-8"',
				'</IfModule>',
				'</Files>',
				'',
				'<FilesMatch "^(llms|robots)\.txt$">',
				'<IfModule mod_headers.c>',
				'Header set Cache-Control "public, max-age=3600"',
				'Header set X-LiteSpeed-Cache-Control "public,max-age=3600"',
				'</IfModule>',
				'</FilesMatch>',
				'',
				'<IfModule mod_headers.c>',
				'Header always unset X-Powered-By',
				'Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains" env=HTTPS',
				'Header always set X-Frame-Options "SAMEORIGIN"',
				'Header always set X-Content-Type-Options "nosniff"',
				'Header always set Referrer-Policy "strict-origin-when-cross-origin"',
				'Header always set Content-Security-Policy "frame-ancestors \'self\'; upgrade-insecure-requests;"',
				'</IfModule>',
				'# END NEXXI-EDGE-RULES',
			)
		);
		$wp_marker = '# BEGIN WordPress';
		$pos       = strpos( $content, $wp_marker );
		if ( false !== $pos ) {
			$updated = rtrim( substr( $content, 0, $pos ) );
			$updated = ( '' !== $updated ? $updated . "\n\n" : '' ) . $block . "\n\n" . substr( $content, $pos );
		} else {
			$updated = $block . "\n\n" . ltrim( $content );
		}
		$written = @file_put_contents( $htaccess, $updated, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false !== $written ) {
			update_option( 'nexxi_htaccess_edge_rules_v3', '1', false );
			update_option( 'nexxi_htaccess_edge_rules_v2', '1', false );
			update_option( 'nexxi_htaccess_well_known_v1', '1', false );
		}
	}
}
if ( ! function_exists( 'nexxi_ensure_htaccess_well_known_rules' ) ) {
	function nexxi_ensure_htaccess_well_known_rules() {
		nexxi_ensure_htaccess_edge_rules();
	}
}
add_action( 'init', 'nexxi_ensure_htaccess_edge_rules', 2 );

/**
 * Guarantee UTF-8 Content-Type header if /llms.txt is ever served through WordPress PHP.
 */
add_action(
	'send_headers',
	static function () {
		if ( headers_sent() || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$req_path = (string) parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( preg_match( '#^/llms\.txt$#i', $req_path ) ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
		}
	},
	1
);

final class Nexxi_Kids_Commerce {
	const VERSION = '1.6.8';

	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_shortcode( 'nexxi_size_guide', array( $this, 'size_guide' ) );
		add_action( 'woocommerce_single_product_summary', array( $this, 'product_service_note' ), 35 );
		add_action( 'woocommerce_before_cart', array( $this, 'cart_shipping_progress' ) );
		add_action( 'woocommerce_before_checkout_form', array( $this, 'checkout_service_note' ) );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'cart_size' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'display_cart_size' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'order_size' ), 10, 4 );
		add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'buy_now_redirect' ) );
		add_filter( 'gettext', array( $this, 'shipping_label' ), 10, 3 );
	}

	public function cart_size( $cart_item_data, $product_id ) {
		if ( isset( $_REQUEST['nexxi_size'] ) ) {
			$size = absint( wp_unslash( $_REQUEST['nexxi_size'] ) );
			if ( $size >= 1 && $size <= 16 ) { $cart_item_data['nexxi_size'] = $size; }
		}
		if ( isset( $_REQUEST['nexxi_color'] ) ) {
			$color = sanitize_text_field( wp_unslash( $_REQUEST['nexxi_color'] ) );
			if ( '' !== $color ) { $cart_item_data['nexxi_color'] = mb_substr( $color, 0, 50 ); }
		}
		return $cart_item_data;
	}

	public function display_cart_size( $item_data, $cart_item ) {
		if ( ! empty( $cart_item['nexxi_size'] ) ) {
			$item_data[] = array( 'key' => __( 'Size', 'nexxi-kids-commerce' ), 'value' => (string) absint( $cart_item['nexxi_size'] ) );
		}
		if ( ! empty( $cart_item['nexxi_color'] ) ) { $item_data[] = array( 'key' => __( 'Màu', 'nexxi-kids-commerce' ), 'value' => $cart_item['nexxi_color'] ); }
		return $item_data;
	}

	public function order_size( $item, $cart_item_key, $values, $order ) {
		if ( ! empty( $values['nexxi_size'] ) ) { $item->add_meta_data( __( 'Size', 'nexxi-kids-commerce' ), absint( $values['nexxi_size'] ), true ); }
		if ( ! empty( $values['nexxi_color'] ) ) { $item->add_meta_data( __( 'Màu', 'nexxi-kids-commerce' ), $values['nexxi_color'], true ); }
	}

	public function buy_now_redirect( $url ) {
		if ( isset( $_REQUEST['nexxi_buy_now'] ) && '1' === sanitize_text_field( wp_unslash( $_REQUEST['nexxi_buy_now'] ) ) ) {
			return wc_get_checkout_url();
		}
		return $url;
	}

	public function shipping_label( $translated, $text, $domain ) {
		return 'Shipment' === $text || 'Shipment' === $translated ? 'Giao hàng' : $translated;
	}

	public function assets() {
		wp_enqueue_style( 'nexxi-kids-commerce', plugin_dir_url( __FILE__ ) . 'assets/css/commerce.css', array(), self::VERSION );
		wp_enqueue_script( 'nexxi-kids-commerce', plugin_dir_url( __FILE__ ) . 'assets/js/size-guide.js', array(), self::VERSION, true );
		wp_localize_script( 'nexxi-kids-commerce', 'NexxiSizeGuide', array( 'labels' => array(
			'enter' => __( 'Bảng size áp dụng cho chiều cao 75–170 cm và cân nặng 8–55 kg.', 'nexxi-kids-commerce' ),
			'result' => __( 'Size gợi ý cho bé:', 'nexxi-kids-commerce' ),
			'hint' => __( 'Bảng size mang tính tham khảo. Nếu bé ở giữa hai size, mẹ có thể chọn size lớn hơn để bé thoải mái vận động.', 'nexxi-kids-commerce' ),
		) ) );
	}

	public function size_guide( $atts = array() ) {
		$atts = shortcode_atts( array( 'compact' => 'no' ), $atts, 'nexxi_size_guide' );
		$compact = 'yes' === $atts['compact'] ? ' nexxi-size-guide--compact' : '';
		$sizes = array(
			array( 1, 8, 10, 75 ), array( 2, 10, 12, 87 ), array( 3, 12, 14, 96 ), array( 4, 14, 16, 104 ),
			array( 5, 16, 18, 110 ), array( 6, 18, 20, 116 ), array( 7, 20, 22, 122 ), array( 8, 22, 24, 128 ),
			array( 9, 24, 27, 134 ), array( 10, 27, 30, 140 ), array( 11, 30, 33, 146 ), array( 12, 33, 36, 152 ),
			array( 13, 36, 40, 156 ), array( 14, 40, 45, 160 ), array( 15, 45, 50, 165 ), array( 16, 50, 55, 170 ),
		);
		ob_start(); ?>
		<div class="nexxi-size-guide<?php echo esc_attr( $compact ); ?>" data-nexxi-size-guide>
			<div class="nexxi-size-guide__fields">
				<label><?php esc_html_e( 'Chiều cao (cm)', 'nexxi-kids-commerce' ); ?><input type="number" min="75" max="170" step="1" inputmode="numeric" data-height placeholder="Ví dụ: 96"></label>
				<label><?php esc_html_e( 'Cân nặng (kg)', 'nexxi-kids-commerce' ); ?><input type="number" min="8" max="55" step="0.1" inputmode="decimal" data-weight placeholder="Ví dụ: 13"></label>
				<button class="nexxi-size-guide__submit" type="button" data-size-submit><?php esc_html_e( 'Gợi ý size', 'nexxi-kids-commerce' ); ?></button>
			</div>
			<div class="nexxi-size-guide__result" data-size-result aria-live="polite" hidden></div>
			<p class="nexxi-size-guide__hint"><?php esc_html_e( 'Bảng size mang tính chất tham khảo. Nếu bé nằm giữa hai size, mẹ cân nhắc chọn size lớn hơn.', 'nexxi-kids-commerce' ); ?></p>
			<div class="nexxi-size-guide__table-wrap"><table class="nexxi-size-guide__table"><thead><tr><th><?php esc_html_e( 'Size', 'nexxi-kids-commerce' ); ?></th><th><?php esc_html_e( 'Cân nặng (kg)', 'nexxi-kids-commerce' ); ?></th><th><?php esc_html_e( 'Chiều cao (cm)', 'nexxi-kids-commerce' ); ?></th></tr></thead><tbody>
			<?php foreach ( $sizes as $row ) : ?><tr><td><?php echo esc_html( (string) $row[0] ); ?></td><td><?php echo esc_html( $row[1] . '–' . $row[2] ); ?></td><td><?php echo esc_html( (string) $row[3] ); ?></td></tr><?php endforeach; ?>
			</tbody></table></div>
		</div>
		<?php return ob_get_clean();
	}

	public function product_service_note() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) { return; }
		echo '<div class="nexxi-product-perks"><span>✓ ' . esc_html__( 'Chất liệu mềm mại, thoải mái vận động', 'nexxi-kids-commerce' ) . '</span><span>↻ ' . esc_html__( 'Hỗ trợ 15 ngày đổi hàng (ship 1 chiều)', 'nexxi-kids-commerce' ) . '</span><span>⌂ ' . esc_html__( 'Freeship đơn mua mới & lỗi NSX', 'nexxi-kids-commerce' ) . '</span></div>';
		if ( shortcode_exists( 'nexxi_size_guide' ) ) { echo '<details class="nexxi-size-details"><summary>' . esc_html__( 'Chưa biết chọn size? Xem gợi ý size', 'nexxi-kids-commerce' ) . '</summary>' . $this->size_guide( array( 'compact' => 'yes' ) ) . '</details>'; }
	}

	public function cart_shipping_progress() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) { return; }
		$threshold = (float) apply_filters( 'nexxi_kids_free_shipping_threshold', 0 );
		$total = (float) WC()->cart->get_displayed_subtotal();
		$remaining = max( 0, $threshold - $total );
		$progress = min( 100, $threshold > 0 ? ( $total / $threshold ) * 100 : 100 );
		$message = $remaining > 0 ? sprintf( __( 'Mua thêm %s để nhận ưu đãi Freeship toàn quốc cho đơn hàng đặt mua mới.', 'nexxi-kids-commerce' ), wp_strip_all_tags( wc_price( $remaining ) ) ) : __( 'Freeship toàn quốc cho đơn hàng đặt mua mới! Hỗ trợ xem hàng đồng kiểm cùng shipper.', 'nexxi-kids-commerce' );
		echo '<div class="nexxi-shipping-progress"><p>' . esc_html( $message ) . '</p><div class="nexxi-shipping-progress__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( (string) round( $progress ) ) . '"><span style="width:' . esc_attr( (string) $progress ) . '%"></span></div></div>';
	}

	public function checkout_service_note() {
		echo '<div class="nexxi-checkout-note">' . esc_html__( 'NEXXI sẽ liên hệ xác nhận đơn hàng và hỗ trợ mẹ chọn size nếu cần.', 'nexxi-kids-commerce' ) . '</div>';
	}
}

require_once __DIR__ . '/includes/class-catalog.php';
require_once __DIR__ . '/includes/class-yoast-rest-bridge.php';
Nexxi_Yoast_REST_Bridge::init();
require_once __DIR__ . '/includes/class-wc-rest-variations-bridge.php';
Nexxi_WC_REST_Variations_Bridge::init();

if ( ! function_exists( 'nexxi_pancake_extract_sync_file_version' ) ) {
	/**
	 * Extract `const VERSION = '...'` from the header of a Pancake sync manager file without loading it.
	 */
	function nexxi_pancake_extract_sync_file_version( $file ) {
		if ( ! $file || ! is_readable( $file ) ) {
			return '0.0.0';
		}
		$head = (string) @file_get_contents( $file, false, null, 0, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( preg_match( "/const\s+VERSION\s*=\s*['\"]([^'\"]+)['\"]/", $head, $m ) ) {
			return trim( $m[1] );
		}
		return '0.0.0';
	}
}

$nexxi_commerce_pancake_boot = static function () {
	if ( defined( 'NEXXI_PANCAKE_SYNC_BOOTED_VER' ) ) {
		return;
	}
	$plugin_file = __DIR__ . '/includes/class-pancake-sync.php';
	$theme_file  = function_exists( 'get_template_directory' ) ? ( get_template_directory() . '/inc/pancake-sync-admin.php' ) : '';
	$plugin_ver  = nexxi_pancake_extract_sync_file_version( $plugin_file );
	$theme_ver   = $theme_file ? nexxi_pancake_extract_sync_file_version( $theme_file ) : '0.0.0';

	if ( version_compare( $plugin_ver, $theme_ver, '>=' ) ) {
		if ( $theme_file && version_compare( $plugin_ver, $theme_ver, '>' ) && file_exists( $theme_file ) && is_writable( $theme_file ) ) {
			@copy( $plugin_file, $theme_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( function_exists( 'opcache_invalidate' ) ) {
				@opcache_invalidate( $theme_file, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		if ( is_readable( $plugin_file ) ) {
			require_once $plugin_file;
		}
	} elseif ( $theme_file && is_readable( $theme_file ) ) {
		if ( file_exists( $plugin_file ) && is_writable( $plugin_file ) ) {
			@copy( $theme_file, $plugin_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( function_exists( 'opcache_invalidate' ) ) {
				@opcache_invalidate( $plugin_file, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		require_once $theme_file;
	}
};

if ( function_exists( 'get_template_directory' ) ) {
	$nexxi_commerce_pancake_boot();
} else {
	add_action( 'plugins_loaded', $nexxi_commerce_pancake_boot, 1 );
}

add_action(
	'plugins_loaded',
	static function () use ( $nexxi_commerce_pancake_boot ) {
		$nexxi_commerce_pancake_boot();
		foreach ( array( 'Nexxi_Pancake_Sync_Manager_V7', 'Nexxi_Pancake_Sync_Manager_V6', 'Nexxi_Pancake_Sync_Manager' ) as $cls ) {
			if ( class_exists( $cls, false ) && method_exists( $cls, 'init' ) ) {
				$cls::init();
				break;
			}
		}
	},
	5
);

add_action( 'plugins_loaded', function() {
	if ( class_exists( 'WooCommerce' ) ) {
		new Nexxi_Kids_Commerce();
		new Nexxi_Kids_Catalog();
	}
} );
