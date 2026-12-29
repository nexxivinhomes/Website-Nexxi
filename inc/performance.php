<?php
/**
 * NEXXI Kids — Tối ưu tốc độ tải trang & quyền riêng tư kỹ thuật (frontend).
 *
 * 1. Font: Self-host hoàn toàn Quicksand, Nunito Sans và Material Symbols Outlined subset tại assets/fonts/
 *    (0 kết nối ngoài tới fonts.googleapis.com / fonts.gstatic.com).
 * 2. Tắt triệt để Jetpack Stats, WooCommerce Analytics (stats.wp.com) & Gravatar (gravatar.com).
 * 3. Bỏ CSS/JS không dùng trên các màn hình Stitch (Gutenberg block CSS, WooCommerce CSS, gallery
 *    PhotoSwipe/FlexSlider/Zoom vì Stitch tự dựng gallery riêng) + bỏ script emoji.
 * 4. Ảnh: tạo đủ cỡ ảnh cho ảnh tải từ Pancake, tự tạo bù cỡ ảnh cho ảnh cũ chạy ngầm, srcset cho banner, ưu tiên WebP.
 * 5. Thời gian cache trang (LiteSpeed) cho khách: 1 giờ, tự rút ngắn đúng lúc Flash Sale kết thúc.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
 * 1. FONT
 * ========================================================================== */

/** Icon Material Symbols dùng trong theme (HTML shell + PHP + JS chèn động — đã subset cục bộ tại assets/fonts/material-symbols-outlined.woff2). */
function nexxi_perf_icon_base() {
	return array(
		'account_balance_wallet', 'account_circle', 'add', 'add_circle', 'add_location_alt', 'add_shopping_cart', 'alarm', 'alarm_on', 'apartment',
		'arrow_back', 'arrow_back_ios_new', 'arrow_downward', 'arrow_forward', 'arrow_right_alt', 'auto_awesome', 'autorenew', 'badge', 'bolt', 'bookmark_added',
		'boy', 'cake', 'call', 'card_giftcard', 'category', 'celebration', 'chat', 'check', 'check_circle', 'checkroom', 'chevron_left', 'chevron_right',
		'child_care', 'close', 'confirmation_number', 'cottage', 'credit_card', 'dashboard', 'delete', 'delete_outline', 'directions_run',
		'download_for_offline', 'eco', 'edit_location_alt', 'edit_note', 'error', 'expand_less', 'expand_more', 'face_6', 'fact_check', 'favorite',
		'favorite_border', 'featured_seasonal_and_gifts', 'file_download', 'format_image_left', 'forum', 'gavel', 'girl', 'handshake', 'heart_broken',
		'help', 'help_outline', 'high_res', 'holiday_village', 'home', 'home_pin', 'how_to_reg', 'info', 'inventory', 'inventory_2', 'iron',
		'keyboard_double_arrow_down', 'keyboard_double_arrow_up', 'local_fire_department', 'local_mall', 'local_offer', 'local_shipping',
		'location_on', 'lock', 'lock_clock', 'lock_reset', 'login', 'logout', 'loyalty', 'mail', 'mail_lock', 'manage_accounts', 'mark_email_read', 'mark_email_unread',
		'menu', 'menu_book', 'military_tech', 'notifications_active', 'open_in_new', 'palette', 'payments', 'percent', 'person', 'person_add', 'person_pin',
		'phone_iphone', 'photo_camera', 'pin_drop', 'policy', 'privacy_tip', 'published_with_changes', 'qr_code_2', 'receipt_long', 'redeem', 'remove',
		'scale', 'schedule', 'search', 'sell', 'send', 'settings', 'shield', 'shield_person', 'shopping_bag', 'shopping_basket', 'shopping_cart',
		'smart_toy', 'sort', 'star', 'star_half', 'stars', 'storefront', 'straighten', 'styler', 'support_agent', 'swap_horizontal_circle', 'sync',
		'thumb_up', 'timer', 'toys', 'tune', 'verified', 'verified_user', 'visibility', 'visibility_off', 'volunteer_activism', 'warning', 'wash', 'wb_sunny', 'zoom_in',
	);
}

/** Danh sách icon đầy đủ = cố định + các icon tự học được khi render (VD: icon nhập trong Studio). */
function nexxi_perf_icon_list( $html = '' ) {
	$base    = nexxi_perf_icon_base();
	$learned = get_option( 'nexxi_perf_icons_learned', array() );
	$learned = is_array( $learned ) ? $learned : array();
	if ( '' !== $html && preg_match_all( '~material-symbols-(?:outlined|rounded)[^>]*>\s*([a-z0-9_]{2,40})\s*<~', $html, $m ) ) {
		$new = array_diff( array_unique( $m[1] ), $base, $learned );
		if ( $new && count( $learned ) < 300 ) {
			$learned = array_values( array_unique( array_merge( $learned, $new ) ) );
			sort( $learned );
			update_option( 'nexxi_perf_icons_learned', $learned, true );
		}
	}
	$all = array_values( array_unique( array_merge( $base, $learned ) ) );
	sort( $all );
	return $all;
}

/**
 * URL stylesheet font self-hosted cục bộ (Quicksand + Nunito Sans + Material Symbols Outlined).
 */
function nexxi_perf_selfhosted_fonts_url() {
	$rel  = '/assets/fonts/nexxi-fonts.css';
	$file = get_template_directory() . $rel;
	$ver  = is_readable( $file ) ? (string) filemtime( $file ) : ( defined( 'NEXXI_KIDS_VERSION' ) ? NEXXI_KIDS_VERSION : '1.0' );
	return get_template_directory_uri() . $rel . '?ver=' . rawurlencode( $ver );
}

function nexxi_perf_optimize_fonts( $html ) {
	$is_customizer = function_exists( 'is_customize_preview' ) && is_customize_preview();

	// Trên frontend mặc định: loại bỏ hoàn toàn mọi <link> trỏ tới fonts.googleapis.com và fonts.gstatic.com.
	if ( ! $is_customizer ) {
		$html = preg_replace( '~<link\b[^>]*fonts\.g(?:oogleapis|static)\.com[^>]*>\s*~i', '', $html );
	} else {
		// Trong Customizer preview: giữ link preview font tùy chỉnh (nếu có) nhưng vẫn gỡ các link font mặc định cũ.
		$html = preg_replace( '~<link\b(?![^>]*id=["\']nexxi-studio-google-fonts["\'])[^>]*fonts\.g(?:oogleapis|static)\.com[^>]*>\s*~i', '', $html );
	}

	$fonts_url = nexxi_perf_selfhosted_fonts_url();
	$inject    = '<link data-no-optimize="1" id="nexxi-selfhosted-fonts" rel="stylesheet" href="' . esc_url( $fonts_url ) . '">';

	if ( false !== stripos( $html, 'id="nexxi-selfhosted-fonts"' ) ) {
		return $html;
	}

	$pos = stripos( $html, '<meta charset' );
	if ( false !== $pos ) {
		$end = strpos( $html, '>', $pos );
		if ( false !== $end ) {
			return substr( $html, 0, $end + 1 ) . $inject . substr( $html, $end + 1 );
		}
	}
	$head = stripos( $html, '</head>' );
	return false === $head ? $html : substr( $html, 0, $head ) . $inject . substr( $html, $head );
}

// Tắt hoàn toàn Google Fonts trong Elementor (frontend) để đồng bộ tự lưu trữ font nội bộ.
add_filter( 'elementor/frontend/print_google_fonts', '__return_false', 999 );

add_action(
	'init',
	static function () {
		if ( '1' === (string) get_option( 'nexxi_elementor_gfonts_disabled_v1', '0' ) ) {
			return;
		}
		if ( defined( 'ELEMENTOR_VERSION' ) || class_exists( '\Elementor\Plugin' ) || false !== get_option( 'elementor_version', false ) ) {
			update_option( 'elementor_google_font', '0', false );
			update_option( 'nexxi_elementor_gfonts_disabled_v1', '1', true );
		}
	},
	30
);

/* ==========================================================================
 * 1B. TẮT TRIỆT ĐỂ JETPACK STATS, WOOCOMMERCE ANALYTICS (stats.wp.com) & GRAVATAR
 * ========================================================================== */

/** Chặn nạp module Jetpack Stats và WooCommerce Analytics từ gốc. */
function nexxi_perf_filter_jetpack_active_modules( $modules ) {
	if ( ! is_array( $modules ) ) {
		return $modules;
	}
	return array_values( array_diff( $modules, array( 'stats', 'woocommerce-analytics' ) ) );
}
add_filter( 'jetpack_active_modules', 'nexxi_perf_filter_jetpack_active_modules', 999 );
add_filter( 'option_jetpack_active_modules', 'nexxi_perf_filter_jetpack_active_modules', 999 );

add_filter(
	'jetpack_is_module_active',
	static function ( $active, $module ) {
		if ( in_array( (string) $module, array( 'stats', 'woocommerce-analytics' ), true ) ) {
			return false;
		}
		return $active;
	},
	999,
	2
);
add_filter( 'woocommerce_analytics_enabled', '__return_false', 999 );
add_filter( 'jetpack_woocommerce_analytics_enabled', '__return_false', 999 );

/** Gỡ bỏ script Jetpack Stats / WC Analytics & action gắn footer của Jetpack Stats. */
function nexxi_perf_dequeue_automattic_trackers() {
	$handles = array(
		'jetpack-stats',
		'woocommerce-analytics',
		'woocommerce-analytics-client',
		'woocommerce-analytics-client-js',
		'wc-analytics',
		'devicepx',
	);
	foreach ( $handles as $handle ) {
		wp_dequeue_script( $handle );
		wp_deregister_script( $handle );
	}
}
add_action( 'wp_enqueue_scripts', 'nexxi_perf_dequeue_automattic_trackers', 999 );
add_action( 'wp_print_scripts', 'nexxi_perf_dequeue_automattic_trackers', 999 );
add_action( 'wp_print_footer_scripts', 'nexxi_perf_dequeue_automattic_trackers', 1 );

add_action(
	'wp',
	static function () {
		remove_action( 'wp_footer', 'stats_footer', 101 );
		remove_action( 'wp_footer', 'stats_add_shutdown_action' );
		remove_action( 'wp_head', 'stats_add_shutdown_action' );
		remove_action( 'shutdown', 'stats_footer' );
	},
	999
);

// Loại bỏ resource hints (dns-prefetch/preconnect) tới stats.wp.com, gravatar.com và Google Fonts.
add_filter(
	'wp_resource_hints',
	static function ( $urls ) {
		if ( ! is_array( $urls ) ) {
			return $urls;
		}
		$blocked_hosts = array( 'stats.wp.com', 'fonts.googleapis.com', 'fonts.gstatic.com', 'gravatar.com', 'secure.gravatar.com' );
		return array_values(
			array_filter(
				$urls,
				static function ( $item ) use ( $blocked_hosts ) {
					$href = is_array( $item ) ? (string) ( $item['href'] ?? '' ) : (string) $item;
					foreach ( $blocked_hosts as $host ) {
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

/**
 * Phòng thủ tầng HTML: gỡ sạch mọi thẻ tracking Automattic / Jetpack Stats / WooCommerce Analytics
 * nếu plugin bản live vẫn cố in ra output (TUYỆT ĐỐI giữ nguyên fbevents.js, fbq, order-attribution, sourcebuster).
 */
function nexxi_perf_strip_automattic_trackers( $html ) {
	if ( ! is_string( $html ) || '' === $html ) {
		return $html;
	}
	// 1. External scripts pointing to stats.wp.com or woocommerce-analytics-client.
	$html = preg_replace( '~<script\b[^>]*\bsrc=["\'][^"\']*(?:stats\.wp\.com|woocommerce-analytics(?:-client)?|devicepx)[^"\']*["\'][^>]*>\s*</script\s*>\s*~is', '', $html );
	// 2. Script tags explicitly keyed by Jetpack Stats / WooCommerce Analytics IDs.
	$html = preg_replace( '~<script\b[^>]*\bid=["\'](?:jetpack-stats|woocommerce-analytics|wc-analytics)[^"\']*["\'][^>]*>.*?</script\s*>\s*~is', '', $html );
	// 3. Inline scripts pushing to Jetpack Stats (_stq) or WooCommerce Analytics (wcAnalytics / window._wca).
	$html = preg_replace_callback(
		'~<script\b[^>]*>(.*?)</script\s*>~is',
		static function ( $m ) {
			$body = $m[1];
			if (
				false !== strpos( $body, '_stq.push' ) ||
				false !== strpos( $body, 'window._stq' ) ||
				false !== strpos( $body, 'wcAnalytics' ) ||
				false !== strpos( $body, 'window._wca' ) ||
				false !== strpos( $body, 'stats.wp.com/e-' )
			) {
				return '';
			}
			return $m[0];
		},
		$html
	);
	// 4. Tracking pixel <img> / <noscript> pointing to stats.wp.com and stray <link> hints to stats.wp.com / gravatar.com.
	$html = preg_replace( '~<noscript>\s*<img\b[^>]*stats\.wp\.com[^>]*>\s*</noscript>\s*~is', '', $html );
	$html = preg_replace( '~<img\b[^>]*stats\.wp\.com[^>]*>\s*~is', '', $html );
	$html = preg_replace( '~<link\b[^>]*(?:stats\.wp\.com|gravatar\.com)[^>]*>\s*~is', '', $html );
	return $html;
}

/**
 * Tạo chuỗi 1–2 chữ cái đầu (UTF-8 tiếng Việt) cho ảnh đại diện SVG nội bộ thay thế hoàn toàn Gravatar.
 */
function nexxi_perf_avatar_initials( $name ) {
	$clean = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $name ) ) );
	if ( '' === $clean ) {
		return 'NX';
	}
	$parts = explode( ' ', $clean );
	if ( count( $parts ) >= 2 ) {
		$first = function_exists( 'mb_substr' ) ? mb_substr( $parts[0], 0, 1, 'UTF-8' ) : substr( $parts[0], 0, 1 );
		$last  = function_exists( 'mb_substr' ) ? mb_substr( $parts[ count( $parts ) - 1 ], 0, 1, 'UTF-8' ) : substr( $parts[ count( $parts ) - 1 ], 0, 1 );
		$init  = $first . $last;
	} else {
		$init = function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, 2, 'UTF-8' ) : substr( $clean, 0, 2 );
	}
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $init, 'UTF-8' ) : strtoupper( $init );
}

/** Tạo SVG data-URI nội bộ hiển thị chữ cái đầu tên người dùng (0 kết nối ra gravatar.com). */
function nexxi_perf_initials_avatar_data_uri( $name ) {
	$initials = nexxi_perf_avatar_initials( $name );
	$svg      = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96" role="img" aria-label="' . esc_attr( $initials ) . '">'
		. '<rect width="96" height="96" rx="48" fill="#031444"/>'
		. '<text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="#ffffff" font-family="Quicksand,Nunito Sans,sans-serif" font-size="36" font-weight="700">' . esc_html( $initials ) . '</text>'
		. '</svg>';
	return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode( $svg );
}

// Tắt Gravatar 100% trên toàn hệ thống.
add_filter( 'pre_option_show_avatars', '__return_zero', 999 );
add_filter(
	'pre_get_avatar_data',
	static function ( $args, $id_or_email ) {
		$label = 'NX';
		if ( $id_or_email instanceof WP_User ) {
			$label = trim( $id_or_email->first_name . ' ' . $id_or_email->last_name );
			if ( '' === $label ) {
				$label = $id_or_email->display_name;
			}
		} elseif ( is_numeric( $id_or_email ) ) {
			$u = get_userdata( (int) $id_or_email );
			if ( $u instanceof WP_User ) {
				$label = trim( $u->first_name . ' ' . $u->last_name );
				if ( '' === $label ) {
					$label = $u->display_name;
				}
			}
		} elseif ( $id_or_email instanceof WP_Comment ) {
			$label = (string) $id_or_email->comment_author;
		} elseif ( is_string( $id_or_email ) && '' !== trim( $id_or_email ) ) {
			$label = strstr( $id_or_email, '@', true ) ?: $id_or_email;
		}
		$args['url']          = nexxi_perf_initials_avatar_data_uri( $label );
		$args['found_avatar'] = true;
		return $args;
	},
	999,
	2
);

/* ==========================================================================
 * 2. BỎ CSS / JS KHÔNG DÙNG TRÊN MÀN HÌNH STITCH
 * ========================================================================== */

/** Các màn hình Stitch dựng toàn bộ giao diện riêng, không dùng markup WooCommerce / Gutenberg. */
function nexxi_perf_is_lean_screen() {
	$screen = isset( $GLOBALS['nexxi_stitch_screen'] ) ? (string) $GLOBALS['nexxi_stitch_screen'] : '';
	return in_array( $screen, array( 'index', 'shop', 'product', 'flash-sale' ), true );
}

function nexxi_perf_dequeue_redundant_styles() {
	if ( is_admin() || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) {
		return;
	}
	if ( empty( $GLOBALS['nexxi_stitch_screen'] ) ) {
		return;
	}
	// Stitch renders its own Header cart icon & never embeds Jetpack podcast/paypal/forms on storefront templates.
	$always_unused = array(
		'photoswipe',
		'photoswipe-default-skin',
		'woocommerce_prettyPhoto_css',
		'jetpack-block-podcast-episode',
		'jetpack-forms-layout',
		'jetpack-block-paypal-payment-buttons',
		'wpmenucart-icons',
		'wpmenucart',
	);
	foreach ( $always_unused as $h ) {
		wp_dequeue_style( $h );
		wp_deregister_style( $h );
	}
	if ( ! nexxi_perf_is_lean_screen() ) {
		return;
	}
	$lean_unused = array(
		'wp-block-library',
		'wp-block-library-theme',
		'classic-theme-styles',
		'global-styles',
		'wc-blocks-style',
		'wc-blocks-vendors-style',
		'woocommerce-layout',
		'woocommerce-smallscreen',
		'woocommerce-general',
		'woocommerce-inline',
		'mediaelement',
		'wp-mediaelement',
	);
	foreach ( $lean_unused as $h ) {
		wp_dequeue_style( $h );
		wp_deregister_style( $h );
	}
}

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( empty( $GLOBALS['nexxi_stitch_screen'] ) ) {
			return;
		}
		// Gallery mặc định của WooCommerce (Stitch có gallery riêng) — không cần trên mọi màn hình Stitch.
		foreach ( array( 'zoom', 'wc-zoom', 'flexslider', 'wc-flexslider', 'photoswipe', 'wc-photoswipe', 'photoswipe-ui-default', 'wc-photoswipe-ui-default', 'wc-single-product' ) as $h ) {
			wp_dequeue_script( $h );
		}
		nexxi_perf_dequeue_redundant_styles();
		if ( nexxi_perf_is_lean_screen() ) {
			wp_dequeue_script( 'wc-add-to-cart-variation' );
		}
	},
	999
);
add_action( 'wp_print_styles', 'nexxi_perf_dequeue_redundant_styles', 999 );

// Preload LCP main product image on Single Product Pages (PDP).
add_action(
	'wp_head',
	static function () {
		if ( is_admin() || ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$pid     = (int) get_queried_object_id();
		$img_id  = $pid > 0 ? (int) get_post_thumbnail_id( $pid ) : 0;
		$img_url = $img_id > 0 ? (string) wp_get_attachment_image_url( $img_id, 'woocommerce_single' ) : '';
		if ( '' === $img_url ) {
			return;
		}
		$srcset = (string) wp_get_attachment_image_srcset( $img_id, 'woocommerce_single' );
		echo '<link data-no-optimize="1" rel="preload" as="image" href="' . esc_url( $img_url ) . '"'
			. ( '' !== $srcset ? ' imagesrcset="' . esc_attr( $srcset ) . '" imagesizes="(max-width: 1024px) 100vw, 48vw"' : '' )
			. ' fetchpriority="high">' . "\n";
	},
	2
);

// Script emoji của WordPress (~20 KB JS + CSS inline) — trình duyệt hiện đại tự hiển thị emoji.
add_action(
	'init',
	static function () {
		if ( is_admin() ) {
			return;
		}
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'rsd_link' );
		add_filter( 'emoji_svg_url', '__return_false' );
	}
);

/* ==========================================================================
 * 3. ẢNH
 * ========================================================================== */

/** Cỡ ảnh storefront thật sự dùng (thẻ SP, trang chi tiết, gallery). */
function nexxi_perf_store_image_sizes() {
	return array( 'thumbnail', 'medium', 'woocommerce_thumbnail', 'woocommerce_gallery_thumbnail', 'woocommerce_single' );
}

/** Lọc danh sách cỡ ảnh cần tạo về đúng các cỡ storefront. */
function nexxi_perf_filter_store_sizes( $sizes ) {
	$keep = array_flip( nexxi_perf_store_image_sizes() );
	return array_intersect_key( (array) $sizes, $keep );
}

/** Thiếu cỡ ảnh storefront nào (bỏ qua cỡ lớn hơn ảnh gốc). */
function nexxi_perf_missing_sizes( $attachment_id ) {
	$meta = wp_get_attachment_metadata( $attachment_id );
	if ( ! is_array( $meta ) || empty( $meta['width'] ) ) {
		return array();
	}
	$have    = isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array();
	$missing = array();
	foreach ( array( 'woocommerce_thumbnail', 'woocommerce_single' ) as $size ) {
		if ( isset( $have[ $size ] ) ) {
			continue;
		}
		$dim = function_exists( 'wc_get_image_size' ) ? wc_get_image_size( $size ) : array( 'width' => 'woocommerce_single' === $size ? 760 : 480 );
		if ( (int) $meta['width'] > (int) $dim['width'] + 20 ) {
			$missing[] = $size;
		}
	}
	return $missing;
}

/** Tạo bù cỡ ảnh còn thiếu cho 1 ảnh. */
function nexxi_perf_regenerate_sizes( $attachment_id ) {
	if ( ! function_exists( 'wp_update_image_subsizes' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
	if ( ! function_exists( 'wp_update_image_subsizes' ) || ! nexxi_perf_missing_sizes( $attachment_id ) ) {
		return false;
	}
	add_filter( 'intermediate_image_sizes_advanced', 'nexxi_perf_filter_store_sizes', 9999 );
	$res = wp_update_image_subsizes( $attachment_id );
	remove_filter( 'intermediate_image_sizes_advanced', 'nexxi_perf_filter_store_sizes', 9999 );
	return ! is_wp_error( $res );
}

// Chạy ngầm: mỗi 5 phút tạo bù cỡ ảnh cho tối đa ~12 ảnh SP (ảnh Pancake cũ chỉ có thumbnail 150px).
add_filter(
	'cron_schedules',
	static function ( $s ) {
		$s['nexxi_every_5m'] = array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Mỗi 5 phút (NEXXI tạo cỡ ảnh)' );
		return $s;
	}
);
add_action(
	'init',
	static function () {
		if ( 'done' === get_option( 'nexxi_perf_regen_state' ) ) {
			if ( wp_next_scheduled( 'nexxi_perf_regen_images' ) ) {
				wp_clear_scheduled_hook( 'nexxi_perf_regen_images' );
			}
			return;
		}
		if ( ! wp_next_scheduled( 'nexxi_perf_regen_images' ) ) {
			wp_schedule_event( time() + 60, 'nexxi_every_5m', 'nexxi_perf_regen_images' );
		}
	},
	30
);
add_action(
	'nexxi_perf_regen_images',
	static function () {
		global $wpdb;
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$cursor = (int) get_option( 'nexxi_perf_regen_cursor', 0 );
		// Ảnh được dùng làm ảnh đại diện SP / biến thể (ưu tiên phần ảnh hiển thị nhiều nhất).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT CAST(pm.meta_value AS UNSIGNED) AS aid FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type IN ('product','product_variation')
				 WHERE pm.meta_key = '_thumbnail_id' AND CAST(pm.meta_value AS UNSIGNED) > %d
				 ORDER BY aid ASC LIMIT 40",
				$cursor
			)
		);
		if ( empty( $ids ) ) {
			update_option( 'nexxi_perf_regen_state', 'done', false );
			return;
		}
		$start         = microtime( true );
		$done          = 0;
		$processed_ids = array();
		foreach ( $ids as $aid ) {
			$aid = (int) $aid;
			if ( $aid > 0 && nexxi_perf_regenerate_sizes( $aid ) ) {
				$done++;
				$processed_ids[] = $aid;
			}
			update_option( 'nexxi_perf_regen_cursor', $aid, false );
			if ( $done >= 12 || microtime( true ) - $start > 40 ) {
				break;
			}
		}
		// Selective cache purge ONLY for affected products/attachments (never purge_all from a 5-min cron!).
		if ( ! empty( $processed_ids ) ) {
			$in_sql       = implode( ',', array_map( 'absint', $processed_ids ) );
			$affected_ids = $wpdb->get_col(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
				 WHERE pm.meta_key = '_thumbnail_id' AND CAST(pm.meta_value AS UNSIGNED) IN ({$in_sql})"
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$purge_targets = array();
			foreach ( (array) $affected_ids as $pid ) {
				$pid = (int) $pid;
				if ( $pid <= 0 ) {
					continue;
				}
				$parent_id = (int) wp_get_post_parent_id( $pid );
				$purge_targets[ $parent_id > 0 ? $parent_id : $pid ] = true;
			}
			foreach ( $processed_ids as $aid ) {
				$parent_id = (int) wp_get_post_parent_id( $aid );
				if ( $parent_id > 0 ) {
					$purge_targets[ $parent_id ] = true;
				}
			}
			foreach ( array_keys( $purge_targets ) as $target_pid ) {
				do_action( 'litespeed_purge_post', (int) $target_pid ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			}
		}
	}
);

/** srcset + sizes cho ảnh banner theo URL (cache ID ảnh để không truy vấn lại). */
function nexxi_perf_srcset_attr_for_url( $url, $sizes = '100vw' ) {
	$url = trim( (string) $url );
	if ( '' === $url || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) {
		return '';
	}
	$key = 'nexxi_aid_' . md5( $url );
	$aid = get_transient( $key );
	if ( false === $aid ) {
		$aid = (int) attachment_url_to_postid( $url );
		set_transient( $key, $aid, WEEK_IN_SECONDS );
	}
	$aid = (int) $aid;
	if ( $aid <= 0 ) {
		return '';
	}
	$srcset = wp_get_attachment_image_srcset( $aid, 'full' );
	return $srcset ? ' srcset="' . esc_attr( $srcset ) . '" sizes="' . esc_attr( $sizes ) . '"' : '';
}

/** Dùng bản .webp (nếu có) cho ảnh mặc định của theme trong assets/stitch/images. */
function nexxi_perf_prefer_webp( $html ) {
	static $dir = null;
	if ( null === $dir ) {
		$dir = get_template_directory() . '/assets/stitch/images/';
	}
	return preg_replace_callback(
		'~(/assets/stitch/images/)([A-Za-z0-9_-]+)\.(?:jpe?g|png)\b~',
		static function ( $m ) use ( $dir ) {
			return is_readable( $dir . $m[2] . '.webp' ) ? $m[1] . $m[2] . '.webp' : $m[0];
		},
		$html
	);
}

/**
 * Bảng ánh xạ 11 ảnh PNG Trang chủ (Hero 6 slide, 3 thẻ độ tuổi, 2 banner dưới)
 * sang 17 ảnh WebP đã resize & kiểm chứng HTTP 200 (ID=14502..14518).
 * Khớp theo basename chuẩn hóa (không phụ thuộc -scaled, -WxH hay http/https),
 * nên nếu chủ shop tải ảnh mới khác 11 file cũ lên Customizer thì tự giữ nguyên ảnh mới.
 *
 * @return array<string, array{desktop: string, mobile: string, width: int, height: int, mobile_width: int, mobile_height: int, alt: string}>
 */
function nexxi_perf_home_webp_map() {
	static $map = null;
	if ( null !== $map ) {
		return $map;
	}
	$base    = home_url( '/wp-content/uploads/2026/12/' );
	$entries = array(
		'bia-noel-website-1'     => array(
			'desktop'       => $base . 'nexxi-hero-bst-noel-desktop.webp',
			'mobile'        => $base . 'nexxi-hero-bst-noel-mobile.webp',
			'width'         => 1440,
			'height'        => 533,
			'mobile_width'  => 780,
			'mobile_height' => 289,
			'alt'           => 'Bộ sưu tập thời trang Noel cho bé gái phong cách Hàn Quốc NEXXI Kids',
			'aliases'       => array( 'nexxi-hero-bst-noel-desktop' ),
		),
		'be-good_top-1'          => array(
			'desktop'       => $base . 'nexxi-hero-set-be-good-be-gai-desktop.webp',
			'mobile'        => $base . 'nexxi-hero-set-be-good-be-gai-mobile.webp',
			'width'         => 1440,
			'height'        => 540,
			'mobile_width'  => 780,
			'mobile_height' => 292,
			'alt'           => 'Set váy polo Be Good bé gái 3 màu hồng, vàng, xanh than NEXXI Kids',
			'aliases'       => array( 'nexxi-hero-set-be-good-be-gai-desktop' ),
		),
		'lech-vai_top-2'         => array(
			'desktop'       => $base . 'nexxi-hero-set-lech-vai-be-gai-desktop.webp',
			'mobile'        => $base . 'nexxi-hero-set-lech-vai-be-gai-mobile.webp',
			'width'         => 1440,
			'height'        => 540,
			'mobile_width'  => 780,
			'mobile_height' => 292,
			'alt'           => 'Set áo thun lệch vai phối chân váy caro bé gái phong cách Hàn NEXXI Kids',
			'aliases'       => array( 'nexxi-hero-set-lech-vai-be-gai-desktop' ),
		),
		'cun-waggle-top-3'       => array(
			'desktop'       => $base . 'nexxi-hero-polo-cun-waggle-be-trai-desktop.webp',
			'mobile'        => $base . 'nexxi-hero-polo-cun-waggle-be-trai-mobile.webp',
			'width'         => 1440,
			'height'        => 540,
			'mobile_width'  => 780,
			'mobile_height' => 292,
			'alt'           => 'Áo thun polo bé trai họa tiết Cún Waggle vải cotton cá sấu NEXXI Kids',
			'aliases'       => array( 'nexxi-hero-polo-cun-waggle-be-trai-desktop' ),
		),
		'quan-jean-bgai-top4-1'  => array(
			'desktop'       => $base . 'nexxi-hero-quan-jean-be-gai-desktop.webp',
			'mobile'        => $base . 'nexxi-hero-quan-jean-be-gai-mobile.webp',
			'width'         => 1440,
			'height'        => 540,
			'mobile_width'  => 780,
			'mobile_height' => 292,
			'alt'           => 'Quần jean ống suông đính nơ bé gái 2 màu xanh nhạt và xanh đậm NEXXI Kids',
			'aliases'       => array( 'nexxi-hero-quan-jean-be-gai-desktop' ),
		),
		'spaky-top-5-2'          => array(
			'desktop'       => $base . 'nexxi-hero-set-me-be-sparky-desktop.webp',
			'mobile'        => $base . 'nexxi-hero-set-me-be-sparky-mobile.webp',
			'width'         => 1440,
			'height'        => 540,
			'mobile_width'  => 780,
			'mobile_height' => 292,
			'alt'           => 'Set đồ thu đông dài tay Sparky cho mẹ và bé gái phong cách Hàn NEXXI Kids',
			'aliases'       => array( 'nexxi-hero-set-me-be-sparky-desktop' ),
		),
		'bgai-lech-vai-1'        => array(
			'desktop'       => $base . 'nexxi-card-do-tuoi-be-gai-4-6-tuoi-320.webp',
			'mobile'        => '',
			'width'         => 320,
			'height'        => 320,
			'mobile_width'  => 0,
			'mobile_height' => 0,
			'alt'           => 'Thời trang bé gái 4-6 tuổi (16-22kg) áo lệch vai chân váy caro NEXXI Kids',
			'aliases'       => array( 'nexxi-card-do-tuoi-be-gai-4-6-tuoi-320' ),
		),
		'btrai-uagglw'           => array(
			'desktop'       => $base . 'nexxi-card-do-tuoi-be-trai-6-9-tuoi-320.webp',
			'mobile'        => '',
			'width'         => 320,
			'height'        => 320,
			'mobile_width'  => 0,
			'mobile_height' => 0,
			'alt'           => 'Thời trang bé trai 6-9 tuổi (22-33kg) áo polo Cún Waggle đỏ NEXXI Kids',
			'aliases'       => array( 'nexxi-card-do-tuoi-be-trai-6-9-tuoi-320' ),
		),
		'me-va-con-1'            => array(
			'desktop'       => $base . 'nexxi-card-do-tuoi-be-lon-9-12-tuoi-320.webp',
			'mobile'        => '',
			'width'         => 320,
			'height'        => 320,
			'mobile_width'  => 0,
			'mobile_height' => 0,
			'alt'           => 'Thời trang bé lớn 9-12 tuổi (33-45kg) đồ đôi mẹ và bé NEXXI Kids',
			'aliases'       => array( 'nexxi-card-do-tuoi-be-lon-9-12-tuoi-320' ),
		),
		'bia-duoi-bgai'          => array(
			'desktop'       => $base . 'nexxi-banner-be-gai.webp',
			'mobile'        => '',
			'width'         => 960,
			'height'        => 562,
			'mobile_width'  => 0,
			'mobile_height' => 0,
			'alt'           => 'Bộ sưu tập đầm xinh và chân váy thiết kế phong cách Hàn cho bé gái NEXXI Kids',
			'aliases'       => array( 'nexxi-banner-be-gai' ),
		),
		'bia-duoi-btrai'         => array(
			'desktop'       => $base . 'nexxi-banner-be-trai.webp',
			'mobile'        => '',
			'width'         => 960,
			'height'        => 562,
			'mobile_width'  => 0,
			'mobile_height' => 0,
			'alt'           => 'Bộ sưu tập set phối và đồ bộ thun thể thao năng động cho bé trai NEXXI Kids',
			'aliases'       => array( 'nexxi-banner-be-trai' ),
		),
	);

	$map = array();
	foreach ( $entries as $key => $info ) {
		$aliases = isset( $info['aliases'] ) ? (array) $info['aliases'] : array();
		unset( $info['aliases'] );
		$map[ $key ] = $info;
		foreach ( $aliases as $alias ) {
			$map[ $alias ] = $info;
		}
	}
	return $map;
}

/**
 * Tự động chuyển đổi & cache cặp ảnh WebP (Desktop <= 1440px, Mobile <= 780px)
 * cho các ảnh Hero local mới tải lên Customizer (.png/.jpg/.jpeg trong wp-content/uploads/)
 * không nằm trong bảng 11 ảnh tĩnh, chấm dứt hồi quy PNG & phục hồi <picture> + preload WebP.
 *
 * @param string $url URL ảnh gốc.
 * @return array{desktop: string, mobile: string, width: int, height: int, mobile_width: int, mobile_height: int, alt: string}|null
 */
function nexxi_perf_dynamic_hero_webp_resolve( $url ) {
	static $memo   = array();
	static $failed = array();

	$url = trim( (string) $url );
	if ( '' === $url ) {
		return null;
	}
	if ( array_key_exists( $url, $memo ) ) {
		return $memo[ $url ];
	}
	if ( isset( $failed[ $url ] ) ) {
		return null;
	}

	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	$ext  = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
	if ( ! in_array( $ext, array( 'png', 'jpg', 'jpeg' ), true ) ) {
		return null;
	}
	if ( false === stripos( $path, '/wp-content/uploads/' ) || false !== strpos( $path, '..' ) || false !== strpos( $path, "\0" ) ) {
		return null;
	}

	$uploads = function_exists( 'wp_get_upload_dir' ) ? wp_get_upload_dir() : array();
	if ( empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) || ! empty( $uploads['error'] ) ) {
		return null;
	}
	$baseurl_path = rtrim( (string) wp_parse_url( (string) $uploads['baseurl'], PHP_URL_PATH ), '/' );
	$norm_path    = rawurldecode( $path );
	if ( '' === $baseurl_path || 0 !== stripos( $norm_path, $baseurl_path . '/' ) ) {
		return null;
	}
	$rel_path = ltrim( substr( $norm_path, strlen( $baseurl_path ) ), '/' );
	if ( '' === $rel_path || false !== strpos( $rel_path, '..' ) ) {
		return null;
	}

	$src_file = rtrim( str_replace( '\\', '/', (string) $uploads['basedir'] ), '/' ) . '/' . $rel_path;
	if ( ! is_file( $src_file ) || ! is_readable( $src_file ) ) {
		$failed[ $url ] = true;
		return null;
	}

	$raw_base  = strtolower( pathinfo( $src_file, PATHINFO_FILENAME ) );
	$norm_base = (string) preg_replace( '~(?:-scaled|-\d+x\d+)+$~i', '', $raw_base );
	$norm_base = sanitize_file_name( $norm_base );
	if ( '' === $norm_base ) {
		$failed[ $url ] = true;
		return null;
	}

	$src_mtime    = (int) @filemtime( $src_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$dir_disk     = dirname( $src_file );
	$rel_dir      = trim( str_replace( '\\', '/', dirname( $rel_path ) ), './' );
	$base_dir_url = rtrim( (string) $uploads['baseurl'], '/' ) . ( '' !== $rel_dir ? '/' . $rel_dir : '' ) . '/';

	$desk_name = $norm_base . '-nexxi-desktop.webp';
	$mob_name  = $norm_base . '-nexxi-mobile.webp';
	$desk_file = $dir_disk . '/' . $desk_name;
	$mob_file  = $dir_disk . '/' . $mob_name;
	$desk_url  = $base_dir_url . $desk_name;
	$mob_url   = $base_dir_url . $mob_name;

	$cache_key = $rel_dir . '/' . $norm_base;
	$cache     = get_option( 'nexxi_perf_hero_auto_webp_v1', array() );
	if ( ! is_array( $cache ) ) {
		$cache = array();
	}

	$special_alts = array(
		'bia-web-noel-2027' => 'Bộ sưu tập thời trang Giáng Sinh Noel cho bé thiết kế mới NEXXI Kids',
	);
	$default_alt  = isset( $special_alts[ $norm_base ] ) ? $special_alts[ $norm_base ] : '';

	if ( isset( $cache[ $cache_key ] ) && is_array( $cache[ $cache_key ] )
		&& (int) ( $cache[ $cache_key ]['src_mtime'] ?? 0 ) === $src_mtime
		&& is_file( $desk_file ) && @filesize( $desk_file ) > 0 // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		&& is_file( $mob_file ) && @filesize( $mob_file ) > 0 // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	) {
		$entry = array(
			'desktop'       => (string) ( $cache[ $cache_key ]['desktop'] ?? $desk_url ),
			'mobile'        => (string) ( $cache[ $cache_key ]['mobile'] ?? $mob_url ),
			'width'         => (int) ( $cache[ $cache_key ]['width'] ?? 1440 ),
			'height'        => (int) ( $cache[ $cache_key ]['height'] ?? 540 ),
			'mobile_width'  => (int) ( $cache[ $cache_key ]['mobile_width'] ?? 780 ),
			'mobile_height' => (int) ( $cache[ $cache_key ]['mobile_height'] ?? 292 ),
			'alt'           => '' !== $default_alt ? $default_alt : (string) ( $cache[ $cache_key ]['alt'] ?? '' ),
		);
		$memo[ $url ] = $entry;
		return $entry;
	}

	$need_desk = ( ! is_file( $desk_file ) || (int) @filemtime( $desk_file ) < $src_mtime || (int) @filesize( $desk_file ) <= 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$need_mob  = ( ! is_file( $mob_file ) || (int) @filemtime( $mob_file ) < $src_mtime || (int) @filesize( $mob_file ) <= 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

	if ( ( $need_desk || $need_mob ) && is_writable( $dir_disk ) && function_exists( 'wp_get_image_editor' ) ) {
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}
		$targets = array(
			array( $need_desk, $desk_file, 1440, 82 ),
			array( $need_mob, $mob_file, 780, 80 ),
		);
		foreach ( $targets as $cfg ) {
			list( $should_gen, $dest_path, $max_w, $quality ) = $cfg;
			if ( ! $should_gen ) {
				continue;
			}
			$editor = wp_get_image_editor( $src_file );
			if ( is_wp_error( $editor ) ) {
				$failed[ $url ] = true;
				return null;
			}
			$dim = $editor->get_size();
			if ( is_array( $dim ) && ! empty( $dim['width'] ) && (int) $dim['width'] > $max_w ) {
				$editor->resize( $max_w, null, false );
			}
			$editor->set_quality( $quality );
			$saved = $editor->save( $dest_path, 'image/webp' );
			if ( is_wp_error( $saved ) ) {
				$failed[ $url ] = true;
				return null;
			}
		}
	}

	if ( ! is_file( $desk_file ) || ! is_file( $mob_file ) || (int) @filesize( $desk_file ) <= 0 || (int) @filesize( $mob_file ) <= 0 ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$failed[ $url ] = true;
		return null;
	}

	$desk_info = @getimagesize( $desk_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$mob_info  = @getimagesize( $mob_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$dw        = is_array( $desk_info ) && ! empty( $desk_info[0] ) ? (int) $desk_info[0] : 1440;
	$dh        = is_array( $desk_info ) && ! empty( $desk_info[1] ) ? (int) $desk_info[1] : 540;
	$mw        = is_array( $mob_info ) && ! empty( $mob_info[0] ) ? (int) $mob_info[0] : 780;
	$mh        = is_array( $mob_info ) && ! empty( $mob_info[1] ) ? (int) $mob_info[1] : 292;

	$entry = array(
		'desktop'       => $desk_url,
		'mobile'        => $mob_url,
		'width'         => $dw,
		'height'        => $dh,
		'mobile_width'  => $mw,
		'mobile_height' => $mh,
		'alt'           => $default_alt,
	);
	$cache[ $cache_key ] = $entry + array( 'src_mtime' => $src_mtime );
	update_option( 'nexxi_perf_hero_auto_webp_v1', $cache, false );
	$memo[ $url ] = $entry;
	return $entry;
}

/**
 * Tra cứu ánh xạ WebP cho URL ảnh Trang chủ theo basename (bỏ qua -scaled / -WxH / protocol).
 * Nếu là ảnh Hero local mới (.png/.jpg/.jpeg) chưa có trong bảng tĩnh, tự động sinh & cache cặp WebP Desktop/Mobile.
 *
 * @param string $url URL ảnh gốc từ Customizer / Studio.
 * @return array{desktop: string, mobile: string, width: int, height: int, mobile_width: int, mobile_height: int, alt: string}|null
 */
function nexxi_perf_home_webp_lookup( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return null;
	}
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	if ( '' === $path ) {
		return null;
	}
	$filename = strtolower( rawurldecode( pathinfo( $path, PATHINFO_FILENAME ) ) );
	if ( '' === $filename ) {
		return null;
	}
	$norm = (string) preg_replace( '~(?:-scaled|-\d+x\d+)+$~i', '', $filename );
	$map  = nexxi_perf_home_webp_map();
	if ( isset( $map[ $norm ] ) ) {
		return $map[ $norm ];
	}
	if ( isset( $map[ $filename ] ) ) {
		return $map[ $filename ];
	}
	return nexxi_perf_dynamic_hero_webp_resolve( $url );
}

/**
 * Preload ảnh LCP Slide #1 đang active ngay trong <head> trên Trang chủ (mobile + desktop WebP).
 */
function nexxi_perf_preload_home_lcp() {
	if ( ! is_front_page() || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) {
		return;
	}
	if ( ! function_exists( 'nexxi_studio_hero_slide_order' ) || ! function_exists( 'nexxi_studio_hero_slide_url' ) ) {
		return;
	}
	$first_url = '';
	foreach ( nexxi_studio_hero_slide_order() as $slot ) {
		$cand = nexxi_studio_hero_slide_url( $slot );
		if ( '' !== $cand ) {
			$first_url = $cand;
			break;
		}
	}
	if ( '' === $first_url ) {
		return;
	}
	$mapped = nexxi_perf_home_webp_lookup( $first_url );
	if ( is_array( $mapped ) && ! empty( $mapped['mobile'] ) && ! empty( $mapped['desktop'] ) ) {
		echo '<link rel="preload" as="image" href="' . esc_url( $mapped['mobile'] ) . '" type="image/webp" media="(max-width: 767px)" fetchpriority="high" data-no-optimize="1">' . "\n";
		echo '<link rel="preload" as="image" href="' . esc_url( $mapped['desktop'] ) . '" type="image/webp" media="(min-width: 768px)" fetchpriority="high" data-no-optimize="1">' . "\n";
		return;
	}
	$preload_url   = ( is_array( $mapped ) && ! empty( $mapped['desktop'] ) ) ? $mapped['desktop'] : $first_url;
	$srcset_attrs  = '';
	if ( function_exists( 'attachment_url_to_postid' ) && function_exists( 'wp_get_attachment_image_srcset' ) ) {
		$att_id = (int) attachment_url_to_postid( $preload_url );
		if ( $att_id > 0 ) {
			$srcset = (string) wp_get_attachment_image_srcset( $att_id, 'full' );
			if ( '' !== $srcset ) {
				$srcset_attrs = ' imagesrcset="' . esc_attr( $srcset ) . '" imagesizes="100vw"';
			}
		}
	}
	echo '<link rel="preload" as="image" href="' . esc_url( $preload_url ) . '"' . $srcset_attrs . ' fetchpriority="high" data-no-optimize="1">' . "\n";
}
add_action( 'wp_head', 'nexxi_perf_preload_home_lcp', 1 );

/* ==========================================================================
 * 4. CACHE TRANG & TƯƠNG THÍCH ĐO LƯỜNG (LITESPEED / ATTRIBUTION)
 * ========================================================================== */

/** Số giây cache trang cho khách: 1 giờ, nhưng hết hạn đúng lúc Flash Sale kết thúc. */
function nexxi_perf_page_cache_ttl() {
	$ttl = HOUR_IN_SECONDS;
	if ( function_exists( 'nexxi_kids_flash_timer_state' ) ) {
		$st = nexxi_kids_flash_timer_state();
		if ( ! empty( $st['is_live'] ) && ! empty( $st['ts'] ) ) {
			$ttl = min( $ttl, max( 30, (int) $st['ts'] - time() ) );
		}
	}
	return (int) $ttl;
}

/**
 * Bảo vệ tuyệt đối các script định danh nguồn đơn hàng (WooCommerce Order Attribution,
 * Sourcebuster) và Meta Pixel để không ảnh hưởng đo lường quảng cáo.
 */
add_filter(
	'script_loader_tag',
	static function ( $tag, $handle, $src ) {
		if ( ! is_string( $tag ) || '' === $tag ) {
			return $tag;
		}
		$handle_str        = (string) $handle;
		$src_str           = (string) $src;
		$protected_handles = array( 'wc-order-attribution', 'sourcebuster-js', 'sourcebuster' );
		$is_tracking       = in_array( $handle_str, $protected_handles, true )
			|| false !== stripos( $src_str, 'order-attribution' )
			|| false !== stripos( $src_str, 'sourcebuster' )
			|| false !== stripos( $src_str, 'fbevents.js' );
		if ( $is_tracking ) {
			return preg_replace( '~<script\b(?![^>]*data-no-optimize)~i', '<script data-no-optimize="1" data-no-defer="1"', $tag );
		}
		return $tag;
	},
	999,
	3
);

/** Loại trừ script đo lường quảng cáo, CMP & phân bổ đơn hàng khỏi Minify / Combine / Defer / Delay của LiteSpeed Cache. */
function nexxi_perf_append_tracking_js_excludes( $list ) {
	$list    = is_array( $list ) ? $list : array();
	$needles = array(
		'order-attribution',
		'wc-order-attribution',
		'sourcebuster',
		'fbevents.js',
		'fbq(',
		'_nexxi_utm',
		'nexxiConsent',
		'nexxi-cmp',
		'google_gtagjs',
		'googletagmanager.com',
		'data-nexxi-consent',
	);
	foreach ( $needles as $needle ) {
		if ( ! in_array( $needle, $list, true ) ) {
			$list[] = $needle;
		}
	}
	return $list;
}
add_filter( 'litespeed_optm_js_defer_exc', 'nexxi_perf_append_tracking_js_excludes', 999 );
add_filter( 'litespeed_optm_js_exc', 'nexxi_perf_append_tracking_js_excludes', 999 );
add_filter( 'litespeed_optm_js_delay_exc', 'nexxi_perf_append_tracking_js_excludes', 999 );

add_filter(
	'litespeed_optm_js_delay_inc',
	static function ( $list ) {
		if ( ! is_array( $list ) || empty( $list ) ) {
			return array();
		}
		$blocked = array(
			'order-attribution',
			'sourcebuster',
			'fbevents.js',
			'fbq(',
			'nexxiConsent',
			'nexxi-cmp',
			'google_gtagjs',
			'googletagmanager.com',
			'data-nexxi-consent',
		);
		return array_values(
			array_filter(
				$list,
				static function ( $item ) use ( $blocked ) {
					$s = (string) $item;
					foreach ( $blocked as $b ) {
						if ( false !== stripos( $s, $b ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
	},
	9999
);

/**
 * Xóa cache JS/CSS & Page của LiteSpeed tự động 1 lần duy nhất mỗi khi nâng phiên bản theme
 * (dùng version option guard, không bao giờ chạy lặp định kỳ).
 */
add_action(
	'init',
	static function () {
		if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$target_ver = ( defined( 'NEXXI_KIDS_VERSION' ) ? NEXXI_KIDS_VERSION : '1.1.15' ) . '_js_css_v1';
		if ( get_option( 'nexxi_perf_lscache_cssjs_purge_ver' ) === $target_ver ) {
			return;
		}
		update_option( 'nexxi_perf_lscache_cssjs_purge_ver', $target_ver, false );
		do_action( 'litespeed_purge_all_cssjs' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		if ( class_exists( '\LiteSpeed\Purge' ) && method_exists( '\LiteSpeed\Purge', 'purge_all' ) ) {
			\LiteSpeed\Purge::purge_all( 'NEXXI version ' . $target_ver );
		}
	},
	12
);

// Khóa tắt LiteSpeed Guest Mode / Guest Optimization ở runtime để không nạp guest.vary.php gây reload đúp PageView & đứt UTM.
add_filter( 'litespeed_conf_guest', '__return_zero', 999 );
add_filter( 'litespeed_conf_guest_optm', '__return_zero', 999 );
do_action( 'litespeed_conf_force', 'guest', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
do_action( 'litespeed_conf_force', 'guest_optm', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
add_action(
	'litespeed_init',
	static function () {
		do_action( 'litespeed_conf_force', 'guest', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action( 'litespeed_conf_force', 'guest_optm', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	},
	1
);
add_action(
	'init',
	static function () {
		do_action( 'litespeed_conf_force', 'guest', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action( 'litespeed_conf_force', 'guest_optm', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	},
	1
);

/**
 * Đồng bộ 1 lần duy nhất theo phiên bản bản vá đo lường (nexxi_tracking_patch_ver):
 * 1. Tắt cấu hình LiteSpeed Guest Mode / Guest Optimization lưu trong DB (loại bỏ triệt để guest.vary.php).
 * 2. Ngắt kích hoạt an toàn plugin thừa snapchat-for-woocommerce (tránh in IP khách vào HTML cache).
 * 3. Purge toàn bộ LiteSpeed Cache để HTML mới sạch 100% có hiệu lực tức thì.
 */
add_action(
	'init',
	static function () {
		$patch_ver = '20261107_v1';
		if ( get_option( 'nexxi_tracking_patch_ver' ) === $patch_ver ) {
			return;
		}
		update_option( 'nexxi_tracking_patch_ver', $patch_ver, true );

		if ( false !== get_option( 'litespeed.conf.guest', false ) ) {
			update_option( 'litespeed.conf.guest', 0 );
		}
		if ( false !== get_option( 'litespeed.conf.guest_optm', false ) ) {
			update_option( 'litespeed.conf.guest_optm', 0 );
		}
		if ( has_action( 'litespeed_update_confs' ) ) {
			try {
				do_action( 'litespeed_update_confs', array( 'guest' => 0, 'guest_optm' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Bỏ qua nếu phiên bản LiteSpeed không hỗ trợ hook cập nhật nhanh.
			}
		}

		if ( ! function_exists( 'is_plugin_active' ) || ! function_exists( 'deactivate_plugins' ) ) {
			$plugin_inc = ABSPATH . 'wp-admin/includes/plugin.php';
			if ( is_readable( $plugin_inc ) ) {
				require_once $plugin_inc;
			}
		}
		$snap_plugin = 'snapchat-for-woocommerce/snapchat-for-woocommerce.php';
		if ( function_exists( 'is_plugin_active' ) && function_exists( 'deactivate_plugins' ) && is_plugin_active( $snap_plugin ) ) {
			deactivate_plugins( $snap_plugin, true );
		}

		if ( class_exists( 'LiteSpeed_Cache_API' ) && method_exists( 'LiteSpeed_Cache_API', 'purge_all' ) ) {
			LiteSpeed_Cache_API::purge_all();
		}
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	},
	5
);

/* ==========================================================================
 * 5. TRANG QUẢN TRỊ
 * ========================================================================== */

// Heartbeat: gửi yêu cầu nền mỗi 60 giây thay vì 15 giây (giảm tải server khi mở nhiều tab admin).
add_filter(
	'heartbeat_settings',
	static function ( $settings ) {
		$settings['interval'] = 60;
		return $settings;
	}
);

// Tắt gợi ý tiện ích trả phí của WooCommerce Marketplace (gọi API ngoài & chèn thêm HTML vào trang SP / đơn hàng).
add_filter( 'woocommerce_allow_marketplace_suggestions', '__return_false' );

/**
 * Chuẩn hóa Accessibility & SEO hình ảnh trên HTML cuối cùng (bỏ qua khối <script> và <style>):
 * 1. Gắn aria-hidden="true" cho toàn bộ icon trang trí Material Symbols để tránh rác ligature với bot/screen reader.
 * 2. Chuyển alt="logo.jpg" thành alt="NEXXI Kids Fashion" sau khi studio.php đã xử lý xong.
 * 3. Bổ sung thuộc tính alt tiếng Việt chuẩn cho mọi thẻ <img> tĩnh còn thiếu alt thật (tránh nhầm với data-alt=).
 */
function nexxi_perf_polish_accessibility_and_seo( $html ) {
	$parts = preg_split( '~(<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $parts ) ) {
		return $html;
	}

	$nxi_alts = array(
		'shop-hero__i1'       => 'Bộ sưu tập trang phục trẻ em thiết kế Hàn Quốc NEXXI Kids',
		'shop-hero__i2'       => 'Bé gái diện đầm thiết kế mềm mát NEXXI Kids Fashion',
		'home-categories__i2' => 'Thời trang bé gái ngọt ngào 4-6 tuổi (16-22kg) NEXXI Kids',
		'home-categories__i3' => 'Set phối năng động cá tính cho bé 6-9 tuổi (22-33kg) NEXXI Kids',
		'home-categories__i4' => 'Thời trang bé lớn phong cách 9-12 tuổi (33-45kg) NEXXI Kids',
		'home-lookbook__i1'   => 'Bộ sưu tập đầm xinh và chân váy chuẩn Hàn cho bé gái NEXXI Kids',
		'home-lookbook__i2'   => 'Bộ sưu tập set phối và đồ bộ thun co giãn năng động cho bé NEXXI Kids',
	);

	foreach ( $parts as $idx => $chunk ) {
		if ( 1 === ( $idx % 2 ) || '' === $chunk ) {
			continue; // Giữ nguyên tuyệt đối nội dung bên trong <script> và <style>.
		}

		// 1. Thay thế alt="logo.jpg" -> alt="NEXXI Kids Fashion".
		$chunk = preg_replace( '~(?<![a-zA-Z0-9_-])alt=(["\'])logo\.jpg\1~i', 'alt="NEXXI Kids Fashion"', $chunk );

		// 2. Gắn aria-hidden="true" lên mọi thẻ <span class="...material-symbols-outlined..."> chưa có aria-hidden.
		$chunk = preg_replace_callback(
			'~<span\b[^>]*>~i',
			static function ( $m ) {
				$tag = $m[0];
				if ( ! preg_match( '~(?<![a-zA-Z0-9_-])class=(["\'])[^"\']*material-symbols-(?:outlined|rounded)[^"\']*\1~i', $tag ) ) {
					return $tag;
				}
				if ( preg_match( '~(?<![a-zA-Z0-9_-])aria-hidden\s*=~i', $tag ) ) {
					return $tag;
				}
				return preg_replace( '~\s*(/?)>$~', ' aria-hidden="true"$1>', $tag, 1 );
			},
			$chunk
		);

		// 3. Bổ sung alt tiếng Việt cho mọi thẻ <img> thiếu thuộc tính alt thật (data-alt không phải alt).
		$chunk = preg_replace_callback(
			'~<img\b[^>]*>~i',
			static function ( $m ) use ( $nxi_alts ) {
				$tag = $m[0];
				if ( preg_match( '~(?<![a-zA-Z0-9_-])alt\s*=~i', $tag ) ) {
					return $tag;
				}
				$fallback_alt = 'Thời trang trẻ em thiết kế Hàn Quốc NEXXI Kids';
				if ( preg_match( '~(?<![a-zA-Z0-9_-])data-nxi=(["\'])([^"\']+)\1~i', $tag, $nm ) && isset( $nxi_alts[ $nm[2] ] ) ) {
					$fallback_alt = $nxi_alts[ $nm[2] ];
				}
				return preg_replace( '~\s*(/?)>$~', ' alt="' . esc_attr( $fallback_alt ) . '"$1>', $tag, 1 );
			},
			$chunk
		);

		$parts[ $idx ] = $chunk;
	}

	return implode( '', $parts );
}

/** Hậu xử lý toàn bộ HTML của màn hình Stitch trước khi gửi về trình duyệt. */
function nexxi_perf_finalize_html( $html ) {
	if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '</head>' ) ) {
		return $html;
	}
	$html = nexxi_perf_optimize_fonts( $html );
	$html = nexxi_perf_strip_automattic_trackers( $html );
	$html = nexxi_perf_prefer_webp( $html );
	$html = nexxi_perf_polish_accessibility_and_seo( $html );
	return $html;
}

/* ==========================================================================
 * 6. TỐI ƯU WOOCOMMERCE REST API (PANCAKE POS / ĐỐI TÁC ĐỒNG BỘ)
 * ========================================================================== */

/**
 * Nhận diện request thuộc WooCommerce REST API (/wp-json/wc/v1..v3/ hoặc ?rest_route=/wc/v1..v3/).
 * Không tác động lên /wp-json/wp/v2/*, /wp-json/nexxi/v1/yoast-seo hay giao diện HTML.
 */
function nexxi_perf_is_wc_rest_request() {
	$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
	if ( '' !== $req_uri && preg_match( '#/wp-json/wc/v[1-3]/#i', $req_uri ) ) {
		return true;
	}
	if ( isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$route = (string) wp_unslash( $_GET['rest_route'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( preg_match( '#^/?wc/v[1-3]/#i', $route ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Gỡ đăng ký 2 trường nặng yoast_head & yoast_head_json khỏi $wp_rest_additional_fields
 * cho các đối tượng WooCommerce trước khi controller chạy (tiết kiệm ~1.35 MB & ~2-3s mỗi 100 SP).
 */
function nexxi_perf_strip_yoast_wc_rest_fields() {
	global $wp_rest_additional_fields;
	if ( ! is_array( $wp_rest_additional_fields ) ) {
		return;
	}
	foreach ( array( 'product', 'product_variation', 'product_cat', 'product_tag', 'shop_order', 'shop_coupon' ) as $obj_type ) {
		if ( isset( $wp_rest_additional_fields[ $obj_type ] ) && is_array( $wp_rest_additional_fields[ $obj_type ] ) ) {
			unset(
				$wp_rest_additional_fields[ $obj_type ]['yoast_head'],
				$wp_rest_additional_fields[ $obj_type ]['yoast_head_json']
			);
		}
	}
}

add_action(
	'rest_api_init',
	static function () {
		if ( nexxi_perf_is_wc_rest_request() ) {
			nexxi_perf_strip_yoast_wc_rest_fields();
		}
	},
	9999
);

add_filter(
	'rest_pre_dispatch',
	static function ( $result, $server, $request ) {
		if ( $request instanceof WP_REST_Request && preg_match( '#^/wc/v[1-3]/#i', (string) $request->get_route() ) ) {
			nexxi_perf_strip_yoast_wc_rest_fields();
		}
		return $result;
	},
	1,
	3
);
