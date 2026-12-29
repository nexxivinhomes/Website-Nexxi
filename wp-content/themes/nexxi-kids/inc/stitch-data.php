<?php
/** Store settings, URLs and product view-models shared by every Stitch screen. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'nexxi_kids_is_junk_size_label' ) ) {
	/** Return true if a raw size value is empty or punctuation junk (e.g. ".", "-", "_"). */
	function nexxi_kids_is_junk_size_label( $size_raw ) {
		$s = trim( (string) $size_raw );
		if ( '' === $s ) {
			return true;
		}
		$low = strtolower( $s );
		if ( in_array( $low, array( '.', '..', '-', '--', '_', '/', 'none', 'null', 'n/a', 'na' ), true ) ) {
			return true;
		}
		return (bool) preg_match( '/^[\.\-_\/,\s]+$/u', $s );
	}
}

if ( ! function_exists( 'nexxi_kids_is_junk_variation' ) ) {
	/**
	 * Detect POS leftover junk variations ("ALE", "QLE", "AO LE", "QUAN LE", "VAY LE", size ".")
	 * so they do not pollute PDP selectors, card prices, or JSON-LD ProductGroup.hasVariant.
	 * Pass $has_non_junk = false when a product genuinely ONLY has standalone "lẻ" items.
	 */
	function nexxi_kids_is_junk_variation( $color_raw = '', $size_raw = '', $sku = '', $has_non_junk = true ) {
		$size_trim = trim( (string) $size_raw );
		if ( '' !== $size_trim && nexxi_kids_is_junk_size_label( $size_trim ) ) {
			return true;
		}
		if ( ! $has_non_junk ) {
			return false;
		}
		$junk_codes = array( 'ALE', 'QLE', 'VLE', 'AO LE', 'QUAN LE', 'VAY LE', 'A LE', 'Q LE', 'CHAN VAY LE', 'LE AO', 'LE QUAN' );
		foreach ( array( (string) $color_raw, $size_trim ) as $raw_val ) {
			$clean = strtoupper( trim( (string) preg_replace( '/[\s\-_]+/', ' ', remove_accents( $raw_val ) ) ) );
			if ( '' === $clean ) {
				continue;
			}
			if ( in_array( $clean, $junk_codes, true ) ) {
				return true;
			}
			if ( preg_match( '/^(?:ALE|QLE|VLE)\b/i', $clean ) ) {
				return true;
			}
		}
		$sku_up = strtoupper( trim( (string) $sku ) );
		if ( '' !== $sku_up && preg_match( '/-(?:ALE|QLE|VLE)(?:-|$)/', $sku_up ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'nexxi_kids_format_quick_size_label' ) ) {
	/**
	 * Format compact quick-size button text for product cards.
	 * Fixes non-numeric sizes (S/M/L/XL) previously coerced to "0Y" and drops junk sizes (".").
	 */
	function nexxi_kids_format_quick_size_label( $raw_name, $slug = '' ) {
		$raw = trim( (string) $raw_name );
		if ( nexxi_kids_is_junk_size_label( $raw ) ) {
			return '';
		}
		$raw_ascii = strtoupper( trim( (string) preg_replace( '/\s+/', ' ', remove_accents( $raw ) ) ) );
		if ( in_array( $raw_ascii, array( 'ALE', 'QLE', 'VLE', 'AO LE', 'QUAN LE', 'VAY LE' ), true ) ) {
			return '';
		}
		if ( preg_match( '~(\d+)~', $raw, $m ) && (int) $m[1] > 0 ) {
			return (int) $m[1] . 'Y';
		}
		if ( '' !== $slug && preg_match( '~(\d+)~', (string) $slug, $m ) && (int) $m[1] > 0 ) {
			return (int) $m[1] . 'Y';
		}
		$clean = trim( (string) preg_replace( '/^size\s*[:\-]?\s*/iu', '', $raw ) );
		if ( '' === $clean || nexxi_kids_is_junk_size_label( $clean ) ) {
			return '';
		}
		if ( preg_match( '/^(?:free\s*size|freesize|fs)$/i', remove_accents( $clean ) ) ) {
			return 'FS';
		}
		if ( preg_match( '/^(?:XXS|XS|S|M|L|XL|XXL|2XL|3XL)$/i', $clean ) ) {
			return strtoupper( $clean );
		}
		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $clean, 'UTF-8' ) <= 4 : strlen( $clean ) <= 4 ) {
			return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $clean, 'UTF-8' ) : strtoupper( $clean );
		}
		return '';
	}
}

if ( ! function_exists( 'nexxi_kids_normalize_color_vi' ) ) {
	/** Normalize raw POS color names (e.g. "do", "hong", "Xden", "HONG LOVE") to accented Vietnamese Title Case. */
	function nexxi_kids_normalize_color_vi( $raw ) {
		$orig = trim( (string) preg_replace( '/\s+/u', ' ', (string) $raw ) );
		if ( '' === $orig ) {
			return '';
		}
		$key = strtolower( trim( (string) preg_replace( '/[\-_]+/', ' ', remove_accents( $orig ) ) ) );
		$key = trim( (string) preg_replace( '/\s+/', ' ', $key ) );

		$exact = array(
			'do'             => 'Đỏ',
			'do do'          => 'Đỏ Đô',
			'dodo'           => 'Đỏ Đô',
			'do tuoi'        => 'Đỏ Tươi',
			'do dam'         => 'Đỏ Đậm',
			'hong'           => 'Hồng',
			'hong phan'      => 'Hồng Phấn',
			'hong cina'      => 'Hồng Phấn',
			'hong dao'       => 'Hồng Đào',
			'hong sen'       => 'Hồng Sen',
			'hong dam'       => 'Hồng Đậm',
			'hong nhat'      => 'Hồng Nhạt',
			'hong dat'       => 'Hồng Đất',
			'hong pastel'    => 'Hồng Pastel',
			'hong love'      => 'Hồng Love',
			'hong dau'       => 'Hồng Dâu',
			'hong do'        => 'Hồng Đỏ',
			'hong kem'       => 'Hồng Kem',
			'trang'          => 'Trắng',
			'trang kem'      => 'Trắng Kem',
			'trang sua'      => 'Trắng Sữa',
			'trang nga'      => 'Trắng Ngà',
			'trang den'      => 'Trắng Đen',
			'vang'           => 'Vàng',
			'vang kem'       => 'Vàng Kem',
			'vang bo'        => 'Vàng Bơ',
			'vang nhat'      => 'Vàng Nhạt',
			'vang dam'       => 'Vàng Đậm',
			'vang mo'        => 'Vàng Mơ',
			'vang chanh'     => 'Vàng Chanh',
			'den'            => 'Đen',
			'xden'           => 'Xanh Đen',
			'xanh den'       => 'Xanh Đen',
			'xduong'         => 'Xanh Dương',
			'xanh duong'     => 'Xanh Dương',
			'xanh'           => 'Xanh',
			'xanh la'        => 'Xanh Lá',
			'xanh bo'        => 'Xanh Bơ',
			'xanh reu'       => 'Xanh Rêu',
			'reu'            => 'Xanh Rêu',
			'xanh ngoc'      => 'Xanh Ngọc',
			'ngoc'           => 'Xanh Ngọc',
			'xanh mint'      => 'Xanh Mint',
			'mint'           => 'Xanh Mint',
			'xanh than'      => 'Xanh Than',
			'than'           => 'Xanh Than',
			'xanh navy'      => 'Xanh Navy',
			'navy'           => 'Xanh Navy',
			'xanh nhat'      => 'Xanh Nhạt',
			'xanh dam'       => 'Xanh Đậm',
			'xanh coban'     => 'Xanh Coban',
			'coban'          => 'Xanh Coban',
			'xanh pastel'    => 'Xanh Pastel',
			'xanh bien'      => 'Xanh Biển',
			'xanh troi'      => 'Xanh Trời',
			'xanh jean'      => 'Xanh Jean',
			'xanh da troi'   => 'Xanh Da Trời',
			'tim'            => 'Tím',
			'tim than'       => 'Tím Than',
			'tim mon'        => 'Tím Môn',
			'tim nhat'       => 'Tím Nhạt',
			'tim pastel'     => 'Tím Pastel',
			'kem'            => 'Kem',
			'be'             => 'Be',
			'be kem'         => 'Be Kem',
			'be nau'         => 'Be Nâu',
			'nau'            => 'Nâu',
			'nau tay'        => 'Nâu Tây',
			'nau dat'        => 'Nâu Đất',
			'nau nhat'       => 'Nâu Nhạt',
			'nau dam'        => 'Nâu Đậm',
			'cam'            => 'Cam',
			'cam dat'        => 'Cam Đất',
			'cam dao'        => 'Cam Đào',
			'cam sua'        => 'Cam Sữa',
			'xam'            => 'Xám',
			'xam tieu'       => 'Xám Tiêu',
			'xam dam'        => 'Xám Đậm',
			'xam nhat'       => 'Xám Nhạt',
			'ghi'            => 'Ghi',
			'ghi xam'        => 'Ghi Xám',
			'ke'             => 'Kẻ',
			'ke soc'         => 'Kẻ Sọc',
			'ke caro'        => 'Kẻ Caro',
			'caro'           => 'Kẻ Caro',
			'ke do'          => 'Kẻ Đỏ',
			'ke xanh'        => 'Kẻ Xanh',
			'ke hong'        => 'Kẻ Hồng',
			'ke den'         => 'Kẻ Đen',
			'hoa'            => 'Hoa',
			'hoa nhi'        => 'Hoa Nhí',
			'cham bi'        => 'Chấm Bi',
		);
		if ( isset( $exact[ $key ] ) ) {
			return $exact[ $key ];
		}

		// Replace third-party IP word if ever present inside a compound color name.
		if ( false !== stripos( $key, 'cina' ) ) {
			$orig = trim( (string) preg_replace( '/\bcina\b/iu', 'Phấn', $orig ) );
		}

		// If original already has Vietnamese diacritics, normalize ALL-CAPS -> Title Case and return.
		$has_accents = ( remove_accents( $orig ) !== $orig );
		if ( $has_accents ) {
			if ( function_exists( 'mb_strtoupper' ) && function_exists( 'mb_convert_case' ) && $orig === mb_strtoupper( $orig, 'UTF-8' ) ) {
				return mb_convert_case( mb_strtolower( $orig, 'UTF-8' ), MB_CASE_TITLE, 'UTF-8' );
			}
			return $orig;
		}

		// Token-by-token Vietnamese accent mapping for unaccented POS labels (e.g. "HONG LOVE", "XDEN KE").
		$word_map = array(
			'do'     => 'Đỏ',
			'hong'   => 'Hồng',
			'trang'  => 'Trắng',
			'vang'   => 'Vàng',
			'den'    => 'Đen',
			'xden'   => 'Xanh Đen',
			'xduong' => 'Xanh Dương',
			'xanh'   => 'Xanh',
			'tim'    => 'Tím',
			'nau'    => 'Nâu',
			'xam'    => 'Xám',
			'reu'    => 'Rêu',
			'ngoc'   => 'Ngọc',
			'nhi'    => 'Nhí',
			'soc'    => 'Sọc',
			'ke'     => 'Kẻ',
			'dam'    => 'Đậm',
			'nhat'   => 'Nhạt',
			'tuoi'   => 'Tươi',
			'dat'    => 'Đất',
			'bo'     => 'Bơ',
			'phan'   => 'Phấn',
			'dao'    => 'Đào',
			'sua'    => 'Sữa',
			'bien'   => 'Biển',
			'troi'   => 'Trời',
			'tieu'   => 'Tiêu',
			'mon'    => 'Môn',
			'tay'    => 'Tây',
			'la'     => 'Lá',
			'dau'    => 'Dâu',
			'cham'   => 'Chấm',
			'quan'   => 'Quần',
			'ao'     => 'Áo',
			'vay'    => 'Váy',
			'cina'   => 'Phấn',
		);
		$parts = preg_split( '/\s+/', $key, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) || empty( $parts ) ) {
			return $orig;
		}
		$out = array();
		foreach ( $parts as $w ) {
			if ( isset( $word_map[ $w ] ) ) {
				$out[] = $word_map[ $w ];
			} else {
				$out[] = ucfirst( $w );
			}
		}
		return implode( ' ', $out );
	}
}

if ( ! function_exists( 'nexxi_kids_live_cat_url' ) ) {
	/** Resolve the first live (non-empty) product_cat URL from preferred slugs, falling back cleanly to /cua-hang/. */
	function nexxi_kids_live_cat_url( array $preferred_slugs, $fallback_url = '' ) {
		static $memo = array();
		$mkey        = implode( '|', $preferred_slugs );
		if ( isset( $memo[ $mkey ] ) ) {
			return $memo[ $mkey ];
		}
		$first_existing = '';
		foreach ( $preferred_slugs as $slug ) {
			$slug = sanitize_title( (string) $slug );
			if ( '' === $slug ) {
				continue;
			}
			$term = get_term_by( 'slug', $slug, 'product_cat' );
			if ( $term instanceof WP_Term && ! is_wp_error( $term ) ) {
				$link = get_term_link( $term );
				if ( is_string( $link ) && '' !== $link ) {
					if ( (int) $term->count > 0 ) {
						$memo[ $mkey ] = $link;
						return $link;
					}
					// Also treat a parent category with non-empty children as live.
					$child_terms = get_terms( array(
						'taxonomy'   => 'product_cat',
						'child_of'   => (int) $term->term_id,
						'hide_empty' => true,
						'fields'     => 'ids',
						'number'     => 1,
					) );
					if ( is_array( $child_terms ) && ! empty( $child_terms ) ) {
						$memo[ $mkey ] = $link;
						return $link;
					}
					if ( '' === $first_existing ) {
						$first_existing = $link;
					}
				}
			}
		}
		$fallback = '' !== $fallback_url ? $fallback_url : ( '' !== $first_existing ? $first_existing : nexxi_kids_shop_url() );
		$memo[ $mkey ] = $fallback;
		return $fallback;
	}
}

if ( ! function_exists( 'nexxi_kids_blog_guide_url' ) ) {
	/** Clean URL for Cẩm Nang Chọn Đồ Cho Bé blog archive. */
	function nexxi_kids_blog_guide_url() {
		$term = get_category_by_slug( 'cam-nang-chon-do-cho-be' );
		if ( $term instanceof WP_Term ) {
			$link = get_category_link( (int) $term->term_id );
			if ( is_string( $link ) && '' !== $link ) {
				return $link;
			}
		}
		return home_url( '/category/cam-nang-chon-do-cho-be/' );
	}
}

/** Store contact settings (Customizer → NEXXI – Thông tin cửa hàng). */
function nexxi_kids_setting( $key ) {
	$defaults = array(
		'nexxi_kids_legal_name' => 'HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN',
		'nexxi_kids_tax_id'     => '079177011195',
		'nexxi_kids_hotline'    => '0942 958 091',
		'nexxi_kids_email'      => 'nexxivinhomes@gmail.com',
		'nexxi_kids_address'    => '40 Phan Chu Trinh, Phường Tân Sơn Nhì, Thành phố Hồ Chí Minh',
		'nexxi_kids_hours'      => '8h - 17h',
		'nexxi_kids_chat_url'   => 'https://zalo.me/0942958091',
		'nexxi_kids_map_embed'  => '',
	);
	$legacy = array(
		'nexxi_kids_hotline'  => array( '1900 8888', '1900 6886', '19008888', '19006886' ),
		'nexxi_kids_hours'    => array( '8:00 – 21:00 hằng ngày', '8:00 - 21:00 hằng ngày', '8h-22h' ),
	);
	$value = trim( (string) get_theme_mod( $key, '' ) );
	if ( isset( $legacy[ $key ] ) && in_array( $value, $legacy[ $key ], true ) ) {
		$value = '';
	}
	return '' !== $value ? $value : ( isset( $defaults[ $key ] ) ? $defaults[ $key ] : '' );
}

function nexxi_kids_customize_store( $customizer ) {
	$customizer->add_section( 'nexxi_kids_store', array( 'title' => __( 'NEXXI – Thông tin cửa hàng', 'nexxi-kids' ), 'priority' => 30 ) );
	$fields = array(
		'nexxi_kids_legal_name' => array( __( 'Tên đơn vị / Hộ kinh doanh', 'nexxi-kids' ), 'text', 'sanitize_text_field' ),
		'nexxi_kids_tax_id'     => array( __( 'Mã số thuế', 'nexxi-kids' ), 'text', 'sanitize_text_field' ),
		'nexxi_kids_hotline'    => array( __( 'Hotline', 'nexxi-kids' ), 'text', 'sanitize_text_field' ),
		'nexxi_kids_email'      => array( __( 'Email liên hệ', 'nexxi-kids' ), 'email', 'sanitize_email' ),
		'nexxi_kids_address'    => array( __( 'Địa chỉ cửa hàng', 'nexxi-kids' ), 'textarea', 'sanitize_textarea_field' ),
		'nexxi_kids_hours'      => array( __( 'Giờ mở cửa', 'nexxi-kids' ), 'text', 'sanitize_text_field' ),
		'nexxi_kids_chat_url'   => array( __( 'Link chat tư vấn (Zalo / Messenger)', 'nexxi-kids' ), 'url', 'esc_url_raw' ),
		'nexxi_kids_map_embed'  => array( __( 'Link nhúng Google Maps (src của iframe)', 'nexxi-kids' ), 'url', 'esc_url_raw' ),
	);
	foreach ( $fields as $key => $field ) {
		$customizer->add_setting( $key, array( 'default' => '', 'sanitize_callback' => $field[2] ) );
		$customizer->add_control( $key, array( 'label' => $field[0], 'section' => 'nexxi_kids_store', 'type' => $field[1] ) );
	}
}
add_action( 'customize_register', 'nexxi_kids_customize_store', 20 );

/** Permalink of a page by slug with a pretty-URL fallback. */
function nexxi_kids_page_url( $slug ) {
	$page = get_page_by_path( $slug );
	return $page ? get_permalink( $page ) : home_url( '/' . $slug . '/' );
}

function nexxi_kids_shop_url() {
	return function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/cua-hang/' );
}

function nexxi_kids_flash_url() {
	return add_query_arg( 'on_sale', '1', nexxi_kids_shop_url() );
}

function nexxi_kids_category_url( $slug ) {
	$term = get_term_by( 'slug', $slug, 'product_cat' );
	$link = $term ? get_term_link( $term ) : '';
	return $link && ! is_wp_error( $link ) ? $link : nexxi_kids_shop_url();
}

function nexxi_kids_tel( $phone ) {
	return 'tel:' . preg_replace( '~[^0-9+]~', '', (string) $phone );
}

/**
 * Inspect the configured Flash Sale timer state.
 *
 * @return array{enabled:bool,raw:string,ts:int,is_live:bool,is_expired:bool}
 */
function nexxi_kids_flash_timer_state() {
	if ( isset( $GLOBALS['nexxi_cached_timer_state'] ) && is_array( $GLOBALS['nexxi_cached_timer_state'] ) ) {
		return $GLOBALS['nexxi_cached_timer_state'];
	}
	$enabled = '0' !== (string) get_option( 'nexxi_flash_sale_enabled', '1' );
	$raw     = trim( (string) get_option( 'nexxi_flash_sale_end', '' ) );
	if ( '' === $raw ) {
		$raw = trim( (string) get_theme_mod( 'nexxi_kids_flash_sale_end', '' ) );
	}
	$ts = 0;
	if ( '' !== $raw ) {
		try {
			$dt = new DateTimeImmutable( $raw, wp_timezone() );
			$ts = $dt->getTimestamp();
		} catch ( Exception $e ) {
			$ts = (int) strtotime( $raw );
		}
	}
	$now        = time();
	$is_live    = $enabled && $ts > $now;
	$is_expired = ( '' !== $raw && $ts > 0 && $ts <= $now );
	$GLOBALS['nexxi_cached_timer_state'] = array(
		'enabled'    => $enabled,
		'raw'        => $raw,
		'ts'         => $ts,
		'is_live'    => $is_live,
		'is_expired' => $is_expired,
	);
	return $GLOBALS['nexxi_cached_timer_state'];
}

/**
 * Whether the Flash Sale countdown timer is currently active and in the future.
 */
function nexxi_kids_is_flash_sale_live() {
	$state = nexxi_kids_flash_timer_state();
	return (bool) $state['is_live'];
}

/**
 * Flash Sale end as a UNIX timestamp.
 * Returns a future timestamp ONLY when Flash Sale is enabled, a future end time
 * has been configured, and there is at least one product in the Flash Sale program.
 * Otherwise returns 0 so the countdown clock stays at 00:00:00.
 */
function nexxi_kids_flash_end() {
	$state = nexxi_kids_flash_timer_state();
	if ( ! $state['is_live'] ) {
		return 0;
	}
	$sale_ids = nexxi_kids_flash_sale_parent_ids( true );
	if ( empty( $sale_ids ) ) {
		return 0;
	}
	return (int) $state['ts'];
}

function nexxi_kids_money( $amount ) {
	return number_format( (float) $amount, 0, ',', '.' ) . '₫';
}

/** Compact sold counter: 1200 → "1.2k". */
function nexxi_kids_compact_number( $number ) {
	$number = (int) $number;
	return $number >= 1000 ? rtrim( rtrim( number_format( $number / 1000, 1, '.', '' ), '0' ), '.' ) . 'k' : (string) $number;
}

/** Primary or child category name for labels. */
function nexxi_kids_product_category( WC_Product $product ) {
	$pid   = $product->get_id();
	$terms = get_the_terms( $pid, 'product_cat' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return null;
	}
	$primary_id = (int) get_post_meta( $pid, '_yoast_wpseo_primary_product_cat', true );
	if ( $primary_id > 0 ) {
		foreach ( $terms as $t ) {
			if ( (int) $t->term_id === $primary_id ) {
				return $t;
			}
		}
	}
	foreach ( $terms as $t ) {
		if ( (int) $t->parent > 0 ) {
			return $t;
		}
	}
	return $terms[0];
}

/** Comma separated attribute names (non-variation attributes such as material). */
function nexxi_kids_product_attr_names( WC_Product $product, $slug ) {
	if ( ! class_exists( 'Nexxi_Kids_Catalog' ) ) { return array(); }
	return wp_list_pluck( Nexxi_Kids_Catalog::product_terms( $product, $slug ), 'name' );
}

/**
 * Ensure all variations of a variable product share the sale price when the shop
 * owner has set a sale price on one/some variations (e.g. via WooCommerce's
 * paginated variation editor). Runs with a per-request static guard.
 */
function nexxi_kids_normalize_variable_sale( WC_Product $product ) {
	static $checked = array();
	$pid = $product->get_id();
	if ( isset( $checked[ $pid ] ) || ! $product->is_type( 'variable' ) ) {
		return;
	}
	$checked[ $pid ] = true;

	$children = $product->get_children();
	if ( empty( $children ) ) {
		return;
	}

	// When product has an active NEXXI Giảm Giá SP / Flash Sale rule, always compute exact per-tier sale price
	// via nexxi_kids_resync_product_sale_prices() instead of copying from peer variations at the same regular price.
	if (
		function_exists( 'nexxi_kids_resync_product_sale_prices' )
		&& (
			'1' === (string) get_post_meta( $pid, '_nexxi_has_prod_sale', true )
			|| '1' === (string) get_post_meta( $pid, '_nexxi_is_flash_sale', true )
		)
	) {
		$comb         = function_exists( 'nexxi_kids_get_program_sale' ) ? nexxi_kids_get_program_sale( $product, 'combined' ) : array();
		$needs_resync = false;
		foreach ( $children as $child_id ) {
			$reg = (float) get_post_meta( $child_id, '_regular_price', true );
			if ( $reg <= 0 ) {
				continue;
			}
			$cur_vs   = (string) get_post_meta( $child_id, '_sale_price', true );
			$cur_vp   = (string) get_post_meta( $child_id, '_price', true );
			$var_sale = ( ! empty( $comb['on_sale'] ) && function_exists( 'nexxi_kids_calc_combined_variation_price' ) )
				? nexxi_kids_calc_combined_variation_price( $reg, $comb )
				: 0.0;
			$exp_vs   = ( $var_sale > 0 && $var_sale < $reg ) ? (string) round( $var_sale ) : '';
			$exp_vp   = ( '' !== $exp_vs ) ? $exp_vs : (string) round( $reg );
			if ( $cur_vs !== $exp_vs || $cur_vp !== $exp_vp ) {
				$needs_resync = true;
				break;
			}
		}
		if ( $needs_resync ) {
			nexxi_kids_resync_product_sale_prices( $pid );
			delete_transient( 'wc_products_onsale' );
		}
		return;
	}

	$sale_by_reg = array();
	$missing     = array();
	foreach ( $children as $child_id ) {
		$reg  = (float) get_post_meta( $child_id, '_regular_price', true );
		$sale = get_post_meta( $child_id, '_sale_price', true );
		if ( $reg <= 0 ) {
			continue;
		}
		$reg_key = (string) $reg;
		if ( '' !== $sale && (float) $sale > 0 && (float) $sale < $reg ) {
			$s = (float) $sale;
			if ( ! isset( $sale_by_reg[ $reg_key ] ) || $s < $sale_by_reg[ $reg_key ] ) {
				$sale_by_reg[ $reg_key ] = $s;
			}
		} else {
			$missing[ $child_id ] = $reg_key;
		}
	}

	if ( empty( $sale_by_reg ) || empty( $missing ) ) {
		return;
	}

	$updated = false;
	foreach ( $missing as $child_id => $reg_key ) {
		if ( ! isset( $sale_by_reg[ $reg_key ] ) ) {
			continue;
		}
		$target_sale = (string) $sale_by_reg[ $reg_key ];
		update_post_meta( $child_id, '_sale_price', $target_sale );
		update_post_meta( $child_id, '_price', $target_sale );
		if ( function_exists( 'wc_get_product' ) ) {
			$var_obj = wc_get_product( $child_id );
			if ( $var_obj ) {
				$var_obj->set_sale_price( $target_sale );
				$var_obj->set_price( $target_sale );
				$var_obj->save();
			}
		}
		$updated = true;
	}

	if ( $updated ) {
		if ( class_exists( 'WC_Product_Variable' ) ) {
			WC_Product_Variable::sync( $pid );
		}
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $pid );
		}
		delete_transient( 'wc_products_onsale' );
	}
}

/** Reset per-request runtime caches for product prices and sale parent IDs after an admin update. */
function nexxi_kids_reset_sale_runtime_cache( $product_id = 0 ) {
	$pid = (int) $product_id;
	if ( $pid > 0 && isset( $GLOBALS['nexxi_price_cache'][ $pid ] ) ) {
		unset( $GLOBALS['nexxi_price_cache'][ $pid ] );
	} else {
		$GLOBALS['nexxi_price_cache'] = array();
	}
	$GLOBALS['nexxi_cached_timer_state'] = null;
	$GLOBALS['nexxi_cached_fs_ids']      = null;
	$GLOBALS['nexxi_cached_reg_ids']     = null;
	$GLOBALS['nexxi_cached_all_ids']     = null;
}

/** Lowest / highest display prices (regular prices for strike-through), with fast per-request cache. */
function nexxi_kids_price_range( WC_Product $product ) {
	if ( ! isset( $GLOBALS['nexxi_price_cache'] ) || ! is_array( $GLOBALS['nexxi_price_cache'] ) ) {
		$GLOBALS['nexxi_price_cache'] = array();
	}
	$pid = $product->get_id();
	if ( isset( $GLOBALS['nexxi_price_cache'][ $pid ] ) ) {
		return $GLOBALS['nexxi_price_cache'][ $pid ];
	}

	if ( $product->is_type( 'variable' ) ) {
		$prices = $product->get_variation_prices( true );
		if ( ! empty( $prices['price'] ) && is_array( $prices['price'] ) ) {
			// Detect POS leftover junk variations (ALE/QLE/VLE/VAY LE/size ".") so card prices match real PDP set prices.
			$junk_vids    = array();
			$has_non_junk = false;
			foreach ( $prices['price'] as $vid => $raw_p ) {
				$vid_int = (int) $vid;
				$p_chk   = (float) $raw_p;
				$r_chk   = isset( $prices['regular_price'][ $vid ] ) ? (float) $prices['regular_price'][ $vid ] : 0.0;
				if ( $p_chk <= 0 && $r_chk > 0 ) {
					$p_chk = $r_chk;
				}
				if ( $p_chk <= 0 ) {
					continue;
				}
				$v_meta  = get_post_meta( $vid_int );
				$v_color = '';
				$v_size  = '';
				$v_sku   = isset( $v_meta['_sku'][0] ) ? (string) $v_meta['_sku'][0] : '';
				if ( is_array( $v_meta ) ) {
					foreach ( $v_meta as $mk => $mv ) {
						if ( 0 !== strpos( (string) $mk, 'attribute_' ) || ! isset( $mv[0] ) ) {
							continue;
						}
						$mk_low = strtolower( remove_accents( urldecode( (string) $mk ) ) );
						$val    = (string) $mv[0];
						if ( '' === $v_size && ( false !== strpos( $mk_low, 'size' ) || false !== strpos( $mk_low, 'kich-co' ) || 'attribute_co' === $mk_low ) ) {
							$v_size = $val;
						} elseif ( '' === $v_color && ( false !== strpos( $mk_low, 'mau' ) || false !== strpos( $mk_low, 'color' ) || false !== strpos( $mk_low, 'phan-loai' ) || false !== strpos( $mk_low, 'loai' ) ) ) {
							$v_color = $val;
						}
					}
				}
				if ( nexxi_kids_is_junk_variation( $v_color, $v_size, $v_sku, true ) ) {
					$junk_vids[ $vid_int ] = true;
				} else {
					$has_non_junk = true;
				}
			}

			$min         = null;
			$max         = null;
			$regular     = 0.0;
			$min_regular = null;
			$max_regular = null;
			foreach ( $prices['price'] as $vid => $raw_p ) {
				if ( $has_non_junk && isset( $junk_vids[ (int) $vid ] ) ) {
					continue;
				}
				$p = (float) $raw_p;
				$r = isset( $prices['regular_price'][ $vid ] ) ? (float) $prices['regular_price'][ $vid ] : 0.0;
				if ( $p <= 0 && $r > 0 ) {
					$p = $r;
				}
				if ( $p <= 0 ) {
					continue;
				}
				if ( $r <= 0 || $r < $p ) {
					$r = $p;
				}
				if ( null === $min_regular || $r < $min_regular ) {
					$min_regular = $r;
				}
				if ( null === $max_regular || $r > $max_regular ) {
					$max_regular = $r;
				}
				if ( null === $min || $p < $min ) {
					$min     = $p;
					$regular = $r;
				} elseif ( $p === $min && ( $regular <= 0 || $r < $regular ) ) {
					$regular = $r;
				}
				if ( null === $max || $p > $max ) {
					$max = $p;
				}
			}
			if ( null !== $min && $min > 0 ) {
				$reg_out                              = $regular > 0 ? (float) $regular : (float) $min;
				$GLOBALS['nexxi_price_cache'][ $pid ] = array(
					'min'         => (float) $min,
					'max'         => (float) $max,
					'regular'     => $reg_out,
					'min_regular' => null !== $min_regular ? (float) $min_regular : $reg_out,
					'max_regular' => null !== $max_regular ? (float) $max_regular : $reg_out,
				);
				return $GLOBALS['nexxi_price_cache'][ $pid ];
			}
		}
		$fast_var   = nexxi_kids_fast_card_variations( $product );
		$variations = isset( $fast_var['variations'] ) && is_array( $fast_var['variations'] ) ? $fast_var['variations'] : array();
		if ( $variations ) {
			$min         = null;
			$max         = null;
			$regular     = 0.0;
			$min_regular = null;
			$max_regular = null;
			foreach ( $variations as $row ) {
				$p = isset( $row['price'] ) ? (float) $row['price'] : 0.0;
				$r = isset( $row['regular'] ) ? (float) $row['regular'] : 0.0;
				if ( $p <= 0 ) {
					continue;
				}
				if ( $r <= 0 || $r < $p ) {
					$r = $p;
				}
				if ( null === $min_regular || $r < $min_regular ) {
					$min_regular = $r;
				}
				if ( null === $max_regular || $r > $max_regular ) {
					$max_regular = $r;
				}
				if ( null === $min || $p < $min ) {
					$min     = $p;
					$regular = $r;
				} elseif ( $p === $min && ( $regular <= 0 || $r < $regular ) ) {
					$regular = $r;
				}
				if ( null === $max || $p > $max ) {
					$max = $p;
				}
			}
			if ( null !== $min ) {
				$reg_out                              = $regular > 0 ? (float) $regular : (float) $min;
				$GLOBALS['nexxi_price_cache'][ $pid ] = array(
					'min'         => (float) $min,
					'max'         => (float) $max,
					'regular'     => $reg_out,
					'min_regular' => null !== $min_regular ? (float) $min_regular : $reg_out,
					'max_regular' => null !== $max_regular ? (float) $max_regular : $reg_out,
				);
				return $GLOBALS['nexxi_price_cache'][ $pid ];
			}
		}
		// Final fallback: parent _regular_price / _price or Pancake catalog min_price if variations had no price meta yet
		$parent_reg = (float) get_post_meta( $pid, '_regular_price', true );
		$parent_p   = (float) get_post_meta( $pid, '_price', true );
		if ( $parent_p <= 0 && $parent_reg > 0 ) {
			$parent_p = $parent_reg;
		}
		if ( $parent_p > 0 ) {
			$reg_out                              = $parent_reg > 0 ? $parent_reg : $parent_p;
			$GLOBALS['nexxi_price_cache'][ $pid ] = array(
				'min'         => $parent_p,
				'max'         => $parent_p,
				'regular'     => $reg_out,
				'min_regular' => $reg_out,
				'max_regular' => $reg_out,
			);
			return $GLOBALS['nexxi_price_cache'][ $pid ];
		}
		$GLOBALS['nexxi_price_cache'][ $pid ] = array( 'min' => 0.0, 'max' => 0.0, 'regular' => 0.0, 'min_regular' => 0.0, 'max_regular' => 0.0 );
		return $GLOBALS['nexxi_price_cache'][ $pid ];
	}
	$price   = (float) wc_get_price_to_display( $product );
	$regular = (float) wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) );
	if ( $price <= 0 ) {
		$price = (float) get_post_meta( $pid, '_price', true );
	}
	if ( $regular <= 0 ) {
		$regular = (float) get_post_meta( $pid, '_regular_price', true );
	}
	$reg_out                              = ( $regular > 0 && $regular >= $price ) ? $regular : $price;
	$GLOBALS['nexxi_price_cache'][ $pid ] = array( 'min' => $price, 'max' => $price, 'regular' => $reg_out, 'min_regular' => $reg_out, 'max_regular' => $reg_out );
	return $GLOBALS['nexxi_price_cache'][ $pid ];
}

/** Largest discount percentage across the product (0 when not on sale). */
function nexxi_kids_discount_percent( WC_Product $product ) {
	$range = nexxi_kids_price_range( $product );
	$best  = 0;
	if ( $range['regular'] > 0 && $range['min'] > 0 && $range['min'] < $range['regular'] ) {
		$best = (int) round( ( 1 - $range['min'] / $range['regular'] ) * 100 );
	}
	if ( class_exists( 'Nexxi_Kids_Catalog' ) ) {
		$best = max( $best, (int) Nexxi_Kids_Catalog::discount_percent( $product ) );
		if ( $product->is_type( 'variable' ) ) {
			$fast_var = nexxi_kids_fast_card_variations( $product );
			$v_rows   = isset( $fast_var['variations'] ) && is_array( $fast_var['variations'] ) ? $fast_var['variations'] : array();
			foreach ( $v_rows as $row ) {
				$r_reg = isset( $row['regular'] ) ? (float) $row['regular'] : 0.0;
				$r_pri = isset( $row['price'] ) ? (float) $row['price'] : 0.0;
				if ( $r_reg > 0 && $r_pri > 0 && $r_pri < $r_reg ) {
					$best = max( $best, (int) round( ( 1 - $r_pri / $r_reg ) * 100 ) );
				}
			}
		}
	}
	return $best;
}

/**
 * Compute discounted price for a single regular price tier ($item_reg) under 'percent', 'amount_off', or 'fixed' mode.
 * Returns 0.0 when no valid discount applies (e.g. fixed price >= $item_reg).
 */
/**
 * Legal maximum cumulative promotional discount percentage (Article 7 Decree 81/2018/ND-CP & Decree 128/2024/ND-CP).
 * Defaults strictly to 50%; can only be explicitly raised via filter during state-designated concentrated promotion periods.
 *
 * @return int
 */
function nexxi_kids_max_promo_discount_pct() {
	$cap = (int) apply_filters( 'nexxi_kids_max_promo_discount_pct', 50 );
	return max( 1, min( 100, $cap ) );
}

/**
 * Clamp a selling price so the cumulative discount against $regular_price never exceeds nexxi_kids_max_promo_discount_pct().
 *
 * @param float $regular_price Base regular price.
 * @param float $sale_price    Candidate discounted price.
 * @return float
 */
function nexxi_kids_clamp_sale_price_to_promo_cap( $regular_price, $sale_price ) {
	$regular_price = (float) $regular_price;
	$sale_price    = (float) $sale_price;
	if ( $regular_price <= 0 || $sale_price <= 0 ) {
		return $sale_price;
	}
	$max_pct   = nexxi_kids_max_promo_discount_pct();
	$min_floor = max( 1000.0, (float) ceil( $regular_price * ( 100.0 - (float) $max_pct ) / 100.0 ) );
	return max( $min_floor, $sale_price );
}

function nexxi_kids_calc_discounted_price_for_regular( $item_reg, $mode, $val ) {
	$item_reg = (float) $item_reg;
	$val      = (float) $val;
	if ( $item_reg <= 0 || $val <= 0 ) {
		return 0.0;
	}
	$max_pct = (float) nexxi_kids_max_promo_discount_pct();
	$sale    = 0.0;
	if ( 'percent' === $mode ) {
		$pct  = min( $max_pct, max( 1.0, $val ) );
		$sale = round( $item_reg * ( 100.0 - $pct ) / 100.0, -3 );
		if ( $sale <= 0 || $sale >= $item_reg ) {
			$sale = max( 1000.0, round( $item_reg * ( 100.0 - $pct ) / 100.0 ) );
		}
	} elseif ( 'amount_off' === $mode ) {
		$sale = max( 1000.0, round( $item_reg - $val ) );
	} elseif ( 'fixed' === $mode ) {
		$sale = round( $val );
	}
	if ( $sale > 0 ) {
		$sale = nexxi_kids_clamp_sale_price_to_promo_cap( $item_reg, $sale );
	}
	return ( $sale > 0 && $sale < $item_reg ) ? (float) $sale : 0.0;
}

/**
 * Infer discount mode ('percent', 'amount_off', or 'fixed') for both new and legacy products.
 */
function nexxi_kids_infer_program_mode( $explicit_mode, $saved_price, $saved_pct, $saved_amt, $min_reg ) {
	$mode        = trim( (string) $explicit_mode );
	$saved_price = (float) $saved_price;
	$saved_pct   = (int) $saved_pct;
	$saved_amt   = (float) $saved_amt;
	$min_reg     = (float) $min_reg;

	if ( 'percent' === $mode && $saved_pct > 0 ) {
		return 'percent';
	}
	if ( 'amount_off' === $mode && ( $saved_amt > 0 || $saved_price > 0 ) ) {
		return 'amount_off';
	}
	if ( 'fixed' === $mode && $saved_price > 0 ) {
		return 'fixed';
	}

	// Legacy products without explicit _mode meta:
	if ( $saved_price <= 0 && $saved_pct > 0 ) {
		return 'percent';
	}
	if ( $saved_pct > 0 && $saved_pct <= 95 && $min_reg > 0 ) {
		$calc_at_min = nexxi_kids_calc_discounted_price_for_regular( $min_reg, 'percent', $saved_pct );
		$implied_pct = ( $saved_price > 0 && $saved_price < $min_reg ) ? (int) round( ( 1.0 - $saved_price / $min_reg ) * 100.0 ) : 0;
		if ( $calc_at_min > 0 && abs( $saved_price - $calc_at_min ) < 1.0 ) {
			return 'percent';
		}
		if ( abs( $implied_pct - $saved_pct ) > 2 ) {
			return 'percent';
		}
	}
	return 'fixed';
}

/**
 * Calculate the exact post-discount selling price for an individual variation's regular price ($item_reg)
 * using the active combined program state (Giảm Giá SP + Flash Sale).
 */
function nexxi_kids_calc_combined_variation_price( $item_reg, array $prog ) {
	$item_reg = (float) $item_reg;
	if ( $item_reg <= 0 ) {
		return 0.0;
	}
	if ( empty( $prog['on_sale'] ) ) {
		return (float) round( $item_reg );
	}

	$disc_prod = 0.0;
	if ( ! empty( $prog['prod_on_sale'] ) ) {
		$p_mode = ! empty( $prog['prod_mode'] ) ? (string) $prog['prod_mode'] : 'percent';
		$p_val  = isset( $prog['prod_val'] ) && (float) $prog['prod_val'] > 0
			? (float) $prog['prod_val']
			: ( 'percent' === $p_mode ? (float) ( $prog['prod_pct'] ?? 0 ) : (float) ( $prog['prod_sale'] ?? 0 ) );
		$p_sale = nexxi_kids_calc_discounted_price_for_regular( $item_reg, $p_mode, $p_val );
		if ( $p_sale > 0 && $p_sale < $item_reg ) {
			$disc_prod = $item_reg - $p_sale;
		}
	}

	$disc_fs = 0.0;
	if ( ! empty( $prog['flash_on_sale'] ) ) {
		$f_mode = ! empty( $prog['flash_mode'] ) ? (string) $prog['flash_mode'] : 'percent';
		$f_val  = isset( $prog['flash_val'] ) && (float) $prog['flash_val'] > 0
			? (float) $prog['flash_val']
			: ( 'percent' === $f_mode ? (float) ( $prog['flash_pct'] ?? 0 ) : (float) ( $prog['flash_sale'] ?? 0 ) );
		$f_sale = nexxi_kids_calc_discounted_price_for_regular( $item_reg, $f_mode, $f_val );
		if ( $f_sale > 0 && $f_sale < $item_reg ) {
			$disc_fs = $item_reg - $f_sale;
		}
	}

	if ( $disc_prod + $disc_fs <= 0 ) {
		return (float) round( $item_reg );
	}
	$final = nexxi_kids_clamp_sale_price_to_promo_cap( $item_reg, max( 1000.0, round( $item_reg - $disc_prod - $disc_fs ) ) );
	return $final < $item_reg ? (float) $final : (float) round( $item_reg );
}

/**
 * Get the active discount state of a product for a specific program or combined frontend display:
 *  - 'regular_admin' : Chỉ lấy chương trình Giảm Giá Bán Sản Phẩm (🏷️ Giảm Giá SP) cho bảng Admin
 *  - 'flash_admin'   : Chỉ lấy chương trình Flash Sale (⚡ Flash Sale) cho bảng Admin
 *  - 'combined'      : Cộng dồn cả 2 chương trình (nếu sản phẩm được bật ở cả 2 bên) cho hiển thị ngoài Web
 */
function nexxi_kids_get_program_sale( WC_Product $product, $program = 'combined' ) {
	$pid     = $product->get_id();
	$range   = nexxi_kids_price_range( $product );
	$min_reg = ! empty( $range['min_regular'] ) ? (float) $range['min_regular'] : (float) $range['regular'];
	if ( $min_reg <= 0 ) {
		$min_reg = (float) $range['min'];
	}
	$max_reg = ! empty( $range['max_regular'] ) && (float) $range['max_regular'] >= $min_reg ? (float) $range['max_regular'] : $min_reg;
	$reg     = $min_reg;
	$max_pct = nexxi_kids_max_promo_discount_pct();

	// 1. Check Regular Product Discount (🏷️ Giảm Giá SP)
	$has_prod      = '1' === (string) get_post_meta( $pid, '_nexxi_has_prod_sale', true );
	$prod_price    = $has_prod ? (float) get_post_meta( $pid, '_nexxi_prod_sale_price', true ) : 0.0;
	$prod_pct      = $has_prod ? (int) get_post_meta( $pid, '_nexxi_prod_sale_pct', true ) : 0;
	$prod_mode_raw = $has_prod ? (string) get_post_meta( $pid, '_nexxi_prod_sale_mode', true ) : '';
	$prod_amt_raw  = $has_prod ? (float) get_post_meta( $pid, '_nexxi_prod_sale_amount', true ) : 0.0;
	$prod_mode     = '';
	$prod_val      = 0.0;
	$prod_max_sale = $max_reg;

	if ( $has_prod && $max_reg > 0 ) {
		$prod_mode = nexxi_kids_infer_program_mode( $prod_mode_raw, $prod_price, $prod_pct, $prod_amt_raw, $min_reg );
		if ( 'percent' === $prod_mode && $prod_pct > 0 && $prod_pct <= 95 ) {
			$prod_pct      = min( $max_pct, $prod_pct );
			$prod_val      = (float) $prod_pct;
			$prod_price    = nexxi_kids_calc_discounted_price_for_regular( $min_reg, 'percent', $prod_pct );
			$prod_max_sale = nexxi_kids_calc_discounted_price_for_regular( $max_reg, 'percent', $prod_pct );
		} elseif ( 'amount_off' === $prod_mode ) {
			$prod_val      = $prod_amt_raw > 0 ? $prod_amt_raw : max( 0.0, $min_reg - $prod_price );
			$prod_price    = nexxi_kids_calc_discounted_price_for_regular( $min_reg, 'amount_off', $prod_val );
			$prod_max_sale = nexxi_kids_calc_discounted_price_for_regular( $max_reg, 'amount_off', $prod_val );
			if ( $prod_price > 0 && $min_reg > 0 ) {
				$prod_pct = min( $max_pct, (int) round( ( 1.0 - $prod_price / $min_reg ) * 100.0 ) );
			}
		} else {
			$prod_mode = 'fixed';
			$prod_val  = $prod_price;
			if ( $prod_price > 0 && $prod_price < $max_reg ) {
				$prod_max_sale = nexxi_kids_clamp_sale_price_to_promo_cap( $max_reg, $prod_price );
				$eff_min_p     = ( $prod_price < $min_reg ) ? nexxi_kids_clamp_sale_price_to_promo_cap( $min_reg, $prod_price ) : $min_reg;
				$ref_r         = ( $prod_price < $min_reg ) ? $min_reg : $max_reg;
				$eff_ref_s     = ( $prod_price < $min_reg ) ? $eff_min_p : $prod_max_sale;
				$prod_pct      = min( $max_pct, (int) round( ( 1.0 - $eff_ref_s / $ref_r ) * 100.0 ) );
				$prod_price    = $eff_min_p;
			} else {
				$prod_price = 0.0;
			}
		}
	}
	if ( ! $has_prod || $prod_val <= 0 || $prod_price <= 0 || ( $prod_price >= $min_reg && $prod_max_sale >= $max_reg ) ) {
		$has_prod      = false;
		$prod_mode     = '';
		$prod_val      = 0.0;
		$prod_price    = 0.0;
		$prod_max_sale = $max_reg;
		$prod_pct      = 0;
	}

	// 2. Check Flash Sale Discount (⚡ Flash Sale) — ONLY active when explicitly enabled on the product (_nexxi_is_flash_sale === '1')
	$is_fs       = (string) get_post_meta( $pid, '_nexxi_is_flash_sale', true );
	$has_flash   = ( '1' === $is_fs );
	$fs_price    = $has_flash ? (float) get_post_meta( $pid, '_nexxi_fs_sale_price', true ) : 0.0;
	$fs_pct      = $has_flash ? (int) get_post_meta( $pid, '_nexxi_fs_sale_pct', true ) : 0;
	$fs_mode_raw = $has_flash ? (string) get_post_meta( $pid, '_nexxi_fs_sale_mode', true ) : '';
	$fs_amt_raw  = $has_flash ? (float) get_post_meta( $pid, '_nexxi_fs_sale_amount', true ) : 0.0;
	$fs_mode     = '';
	$fs_val      = 0.0;
	$fs_max_sale = $max_reg;

	if ( $has_flash && $max_reg > 0 ) {
		$fs_mode = nexxi_kids_infer_program_mode( $fs_mode_raw, $fs_price, $fs_pct, $fs_amt_raw, $min_reg );
		if ( 'percent' === $fs_mode && $fs_pct > 0 && $fs_pct <= 95 ) {
			$fs_pct      = min( $max_pct, $fs_pct );
			$fs_val      = (float) $fs_pct;
			$fs_price    = nexxi_kids_calc_discounted_price_for_regular( $min_reg, 'percent', $fs_pct );
			$fs_max_sale = nexxi_kids_calc_discounted_price_for_regular( $max_reg, 'percent', $fs_pct );
		} elseif ( 'amount_off' === $fs_mode ) {
			$fs_val      = $fs_amt_raw > 0 ? $fs_amt_raw : max( 0.0, $min_reg - $fs_price );
			$fs_price    = nexxi_kids_calc_discounted_price_for_regular( $min_reg, 'amount_off', $fs_val );
			$fs_max_sale = nexxi_kids_calc_discounted_price_for_regular( $max_reg, 'amount_off', $fs_val );
			if ( $fs_price > 0 && $min_reg > 0 ) {
				$fs_pct = min( $max_pct, (int) round( ( 1.0 - $fs_price / $min_reg ) * 100.0 ) );
			}
		} else {
			$fs_mode = 'fixed';
			$fs_val  = $fs_price;
			if ( $fs_price > 0 && $fs_price < $max_reg ) {
				$fs_max_sale = nexxi_kids_clamp_sale_price_to_promo_cap( $max_reg, $fs_price );
				$eff_min_f   = ( $fs_price < $min_reg ) ? nexxi_kids_clamp_sale_price_to_promo_cap( $min_reg, $fs_price ) : $min_reg;
				$ref_rf      = ( $fs_price < $min_reg ) ? $min_reg : $max_reg;
				$eff_ref_f   = ( $fs_price < $min_reg ) ? $eff_min_f : $fs_max_sale;
				$fs_pct      = min( $max_pct, (int) round( ( 1.0 - $eff_ref_f / $ref_rf ) * 100.0 ) );
				$fs_price    = $eff_min_f;
			} else {
				$fs_price = 0.0;
			}
		}
	}
	if ( ! $has_flash || $fs_val <= 0 || $fs_price <= 0 || ( $fs_price >= $min_reg && $fs_max_sale >= $max_reg ) ) {
		$has_flash   = false;
		$fs_mode     = '';
		$fs_val      = 0.0;
		$fs_price    = 0.0;
		$fs_max_sale = $max_reg;
		$fs_pct      = 0;
	}

	// Admin-specific isolated views
	if ( 'regular_admin' === $program ) {
		$fs_active_now = $has_flash && nexxi_kids_is_flash_sale_live();
		$comb_min      = ( $has_prod && $fs_active_now )
			? nexxi_kids_clamp_sale_price_to_promo_cap( $reg, max( 1000.0, $reg - max( 0.0, $reg - $prod_price ) - max( 0.0, $reg - $fs_price ) ) )
			: ( $has_prod ? $prod_price : $reg );
		$comb_max      = ( $has_prod && $fs_active_now )
			? nexxi_kids_clamp_sale_price_to_promo_cap( $max_reg, max( 1000.0, $max_reg - max( 0.0, $max_reg - $prod_max_sale ) - max( 0.0, $max_reg - $fs_max_sale ) ) )
			: ( $has_prod ? $prod_max_sale : $max_reg );
		return array(
			'on_sale'           => $has_prod,
			'mode'              => $has_prod ? $prod_mode : '',
			'val'               => $has_prod ? $prod_val : 0.0,
			'regular'           => $reg,
			'max_regular'       => $max_reg,
			'sale'              => $has_prod ? $prod_price : $reg,
			'max_sale'          => $has_prod ? $prod_max_sale : $max_reg,
			'pct'               => $has_prod ? min( $max_pct, $prod_pct ) : 0,
			'other_active'      => $fs_active_now,
			'other_pct'         => min( $max_pct, $fs_pct ),
			'other_sale'        => $fs_price,
			'other_max_sale'    => $fs_max_sale,
			'combined_sale'     => $comb_min,
			'combined_max_sale' => $comb_max,
			'combined_pct'      => ( $has_prod && $fs_active_now ) ? min( $max_pct, $prod_pct + $fs_pct ) : min( $max_pct, $prod_pct ),
		);
	}
	if ( 'flash_admin' === $program ) {
		$comb_min = ( $has_prod && $has_flash )
			? nexxi_kids_clamp_sale_price_to_promo_cap( $reg, max( 1000.0, $reg - max( 0.0, $reg - $prod_price ) - max( 0.0, $reg - $fs_price ) ) )
			: ( $has_flash ? $fs_price : $reg );
		$comb_max = ( $has_prod && $has_flash )
			? nexxi_kids_clamp_sale_price_to_promo_cap( $max_reg, max( 1000.0, $max_reg - max( 0.0, $max_reg - $prod_max_sale ) - max( 0.0, $max_reg - $fs_max_sale ) ) )
			: ( $has_flash ? $fs_max_sale : $max_reg );
		return array(
			'on_sale'           => $has_flash,
			'mode'              => $has_flash ? $fs_mode : '',
			'val'               => $has_flash ? $fs_val : 0.0,
			'regular'           => $reg,
			'max_regular'       => $max_reg,
			'sale'              => $has_flash ? $fs_price : $reg,
			'max_sale'          => $has_flash ? $fs_max_sale : $max_reg,
			'pct'               => $has_flash ? min( $max_pct, $fs_pct ) : 0,
			'other_active'      => $has_prod,
			'other_pct'         => min( $max_pct, $prod_pct ),
			'other_sale'        => $prod_price,
			'other_max_sale'    => $prod_max_sale,
			'combined_sale'     => $comb_min,
			'combined_max_sale' => $comb_max,
			'combined_pct'      => ( $has_prod && $has_flash ) ? min( $max_pct, $prod_pct + $fs_pct ) : min( $max_pct, $fs_pct ),
		);
	}

	// Frontend display ('combined'): Flash Sale discount only applies when the Flash Sale timer is actively running!
	if ( ! nexxi_kids_is_flash_sale_live() ) {
		$has_flash   = false;
		$fs_mode     = '';
		$fs_val      = 0.0;
		$fs_price    = 0.0;
		$fs_max_sale = $max_reg;
		$fs_pct      = 0;
	}

	// Cumulative / stacked when BOTH programs are active — strictly clamped to legal promo ceiling (<= 50% per Decree 81/2018 & 128/2024)!
	if ( $has_prod && $has_flash ) {
		$disc_prod     = max( 0.0, $reg - $prod_price );
		$disc_fs       = max( 0.0, $reg - $fs_price );
		$combined_sale = nexxi_kids_clamp_sale_price_to_promo_cap( $reg, max( 1000.0, $reg - $disc_prod - $disc_fs ) );
		$combined_max  = nexxi_kids_clamp_sale_price_to_promo_cap( $max_reg, max( 1000.0, $max_reg - max( 0.0, $max_reg - $prod_max_sale ) - max( 0.0, $max_reg - $fs_max_sale ) ) );
		$combined_pct  = min( $max_pct, $prod_pct + $fs_pct );
		if ( $reg > 0 && $combined_sale < $reg ) {
			$combined_pct = min( $max_pct, (int) round( ( 1.0 - $combined_sale / $reg ) * 100.0 ) );
		}
		return array(
			'on_sale'       => true,
			'regular'       => $reg,
			'max_regular'   => $max_reg,
			'sale'          => $combined_sale,
			'max_sale'      => $combined_max,
			'pct'           => $combined_pct,
			'stacked'       => true,
			'prod_on_sale'  => true,
			'prod_mode'     => $prod_mode,
			'prod_val'      => $prod_val,
			'prod_sale'     => $prod_price,
			'prod_max_sale' => $prod_max_sale,
			'prod_pct'      => $prod_pct,
			'flash_on_sale' => true,
			'flash_mode'    => $fs_mode,
			'flash_val'     => $fs_val,
			'flash_sale'    => $fs_price,
			'flash_max_sale'=> $fs_max_sale,
			'flash_pct'     => $fs_pct,
		);
	}
	if ( $has_flash ) {
		return array(
			'on_sale'       => true,
			'regular'       => $reg,
			'max_regular'   => $max_reg,
			'sale'          => $fs_price,
			'max_sale'      => $fs_max_sale,
			'pct'           => $fs_pct,
			'stacked'       => false,
			'prod_on_sale'  => false,
			'prod_mode'     => '',
			'prod_val'      => 0.0,
			'prod_sale'     => $reg,
			'prod_max_sale' => $max_reg,
			'prod_pct'      => 0,
			'flash_on_sale' => true,
			'flash_mode'    => $fs_mode,
			'flash_val'     => $fs_val,
			'flash_sale'    => $fs_price,
			'flash_max_sale'=> $fs_max_sale,
			'flash_pct'     => $fs_pct,
		);
	}
	if ( $has_prod ) {
		return array(
			'on_sale'       => true,
			'regular'       => $reg,
			'max_regular'   => $max_reg,
			'sale'          => $prod_price,
			'max_sale'      => $prod_max_sale,
			'pct'           => $prod_pct,
			'stacked'       => false,
			'prod_on_sale'  => true,
			'prod_mode'     => $prod_mode,
			'prod_val'      => $prod_val,
			'prod_sale'     => $prod_price,
			'prod_max_sale' => $prod_max_sale,
			'prod_pct'      => $prod_pct,
			'flash_on_sale' => false,
			'flash_mode'    => '',
			'flash_val'     => 0.0,
			'flash_sale'    => $reg,
			'flash_max_sale'=> $max_reg,
			'flash_pct'     => 0,
		);
	}
	return array(
		'on_sale'       => false,
		'regular'       => $reg,
		'max_regular'   => $max_reg,
		'sale'          => $reg,
		'max_sale'      => $max_reg,
		'pct'           => 0,
		'stacked'       => false,
		'prod_on_sale'  => false,
		'prod_mode'     => '',
		'prod_val'      => 0.0,
		'prod_sale'     => $reg,
		'prod_max_sale' => $max_reg,
		'prod_pct'      => 0,
		'flash_on_sale' => false,
		'flash_mode'    => '',
		'flash_val'     => 0.0,
		'flash_sale'    => $reg,
		'flash_max_sale'=> $max_reg,
		'flash_pct'     => 0,
	);
}

/**
 * Compute the exact effective selling price of a Cart item (or WC_Product / WC_Product_Variation)
 * AFTER applying Product Discount (🏷️ Giảm Giá SP) + Flash Sale (⚡ Flash Sale, if live).
 *
 * Guarantees that Cart, Checkout, and Combo Promotion ALWAYS calculate on top of the
 * post-sale price (giá sau giảm của sản phẩm + flash sale), even if a variation's raw _price
 * in wp_postmeta was not yet synced.
 *
 * @param array|WC_Product $cart_item_or_product Cart item array or WC_Product instance.
 * @return array{
 *   regular_price:float,
 *   effective_price:float,
 *   on_sale:bool,
 *   pct:int,
 *   has_prod_sale:bool,
 *   prod_pct:int,
 *   prod_sale:float,
 *   has_flash_sale:bool,
 *   flash_pct:int,
 *   flash_sale:float
 * }
 */
function nexxi_kids_get_cart_item_effective_prices( $cart_item_or_product ) {
	$product   = null;
	$parent_id = 0;
	if ( is_array( $cart_item_or_product ) ) {
		$product   = isset( $cart_item_or_product['data'] ) && $cart_item_or_product['data'] instanceof WC_Product ? $cart_item_or_product['data'] : null;
		$parent_id = ! empty( $cart_item_or_product['product_id'] ) ? (int) $cart_item_or_product['product_id'] : 0;
	} elseif ( $cart_item_or_product instanceof WC_Product ) {
		$product = $cart_item_or_product;
	}

	if ( ! $product ) {
		return array(
			'regular_price'   => 0.0,
			'effective_price' => 0.0,
			'on_sale'         => false,
			'pct'             => 0,
			'has_prod_sale'   => false,
			'prod_pct'        => 0,
			'prod_sale'       => 0.0,
			'has_flash_sale'  => false,
			'flash_pct'       => 0,
			'flash_sale'      => 0.0,
		);
	}

	if ( $parent_id <= 0 ) {
		$parent_id = $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : (int) $product->get_id();
	}
	$parent_product = ( $parent_id > 0 && $parent_id !== (int) $product->get_id() )
		? ( function_exists( 'wc_get_product' ) ? wc_get_product( $parent_id ) : null )
		: $product;
	if ( ! $parent_product ) {
		$parent_product = $product;
	}

	$prog = nexxi_kids_get_program_sale( $parent_product, 'combined' );

	$var_id   = (int) $product->get_id();
	$var_reg  = (float) get_post_meta( $var_id, '_regular_price', true );
	if ( $var_reg <= 0 ) {
		$var_reg = (float) $product->get_regular_price();
	}
	$var_sale = (float) get_post_meta( $var_id, '_sale_price', true );
	if ( $var_sale <= 0 ) {
		$var_sale = (float) $product->get_sale_price();
	}

	$is_variation = $product->is_type( 'variation' );
	if ( $is_variation && $var_reg > 0 ) {
		$reg_price = $var_reg;
		if ( ! empty( $prog['on_sale'] ) ) {
			$effective_price = nexxi_kids_calc_combined_variation_price( $var_reg, $prog );
		} else {
			$effective_price = $var_reg;
		}
		$on_sale = ! empty( $prog['on_sale'] ) && $effective_price > 0 && $effective_price < $reg_price;
		$pct     = $on_sale ? (int) round( ( 1.0 - $effective_price / $reg_price ) * 100.0 ) : 0;
	} else {
		$reg_price       = (float) $prog['regular'] > 0 ? (float) $prog['regular'] : $var_reg;
		$effective_price = (float) $prog['sale'];
		$on_sale         = ! empty( $prog['on_sale'] ) && $effective_price > 0 && $effective_price < $reg_price;
		$pct             = $on_sale ? (int) $prog['pct'] : 0;
	}

	// Fallback if product has direct variation sale_price in WooCommerce without program meta
	if ( ! $on_sale && $var_sale > 0 && $var_reg > 0 && $var_sale < $var_reg ) {
		$reg_price       = $var_reg;
		$effective_price = $var_sale;
		$on_sale         = true;
		$pct             = (int) round( ( 1 - $var_sale / $var_reg ) * 100 );
	}

	if ( $effective_price <= 0 ) {
		$raw_p = (float) $product->get_price();
		if ( $raw_p <= 0 ) {
			$raw_p = (float) get_post_meta( $var_id, '_price', true );
		}
		$effective_price = $raw_p > 0 ? $raw_p : $reg_price;
	}
	if ( $reg_price <= 0 || $reg_price < $effective_price ) {
		$reg_price = $effective_price;
	}

	$out_prod_sale  = isset( $prog['prod_sale'] ) ? (float) $prog['prod_sale'] : (float) $reg_price;
	$out_flash_sale = isset( $prog['flash_sale'] ) ? (float) $prog['flash_sale'] : (float) $reg_price;
	if ( $is_variation && $var_reg > 0 ) {
		if ( ! empty( $prog['prod_on_sale'] ) ) {
			$vp = nexxi_kids_calc_discounted_price_for_regular( $var_reg, (string) ( $prog['prod_mode'] ?? 'percent' ), (float) ( $prog['prod_val'] ?? 0 ) );
			$out_prod_sale = $vp > 0 ? $vp : $var_reg;
		} else {
			$out_prod_sale = $var_reg;
		}
		if ( ! empty( $prog['flash_on_sale'] ) ) {
			$vf = nexxi_kids_calc_discounted_price_for_regular( $var_reg, (string) ( $prog['flash_mode'] ?? 'percent' ), (float) ( $prog['flash_val'] ?? 0 ) );
			$out_flash_sale = $vf > 0 ? $vf : $var_reg;
		} else {
			$out_flash_sale = $var_reg;
		}
	}

	return array(
		'regular_price'   => max( 0.0, (float) $reg_price ),
		'effective_price' => max( 0.0, (float) $effective_price ),
		'on_sale'         => (bool) ( $effective_price > 0 && $effective_price < $reg_price ),
		'pct'             => (int) $pct,
		'has_prod_sale'   => ! empty( $prog['prod_on_sale'] ),
		'prod_pct'        => isset( $prog['prod_pct'] ) ? (int) $prog['prod_pct'] : 0,
		'prod_sale'       => (float) $out_prod_sale,
		'has_flash_sale'  => ! empty( $prog['flash_on_sale'] ),
		'flash_pct'       => isset( $prog['flash_pct'] ) ? (int) $prog['flash_pct'] : 0,
		'flash_sale'      => (float) $out_flash_sale,
	);
}

/**
 * Sync the active post-sale price (after Giảm Giá SP + Flash Sale) onto the WC_Product in the cart item.
 */
function nexxi_kids_sync_cart_item_program_price( $cart_item ) {
	if ( empty( $cart_item['data'] ) || ! ( $cart_item['data'] instanceof WC_Product ) ) {
		return $cart_item;
	}
	$eff = nexxi_kids_get_cart_item_effective_prices( $cart_item );
	if ( $eff['effective_price'] > 0 ) {
		$cart_item['data']->set_regular_price( (string) round( $eff['regular_price'] ) );
		if ( $eff['on_sale'] ) {
			$cart_item['data']->set_sale_price( (string) round( $eff['effective_price'] ) );
		} else {
			$cart_item['data']->set_sale_price( '' );
		}
		$cart_item['data']->set_price( (string) round( $eff['effective_price'] ) );
	}
	return $cart_item;
}
add_filter( 'woocommerce_add_cart_item', 'nexxi_kids_sync_cart_item_program_price', 20, 1 );
add_filter( 'woocommerce_get_cart_item_from_session', 'nexxi_kids_sync_cart_item_program_price', 20, 1 );

add_action(
	'woocommerce_before_calculate_totals',
	static function ( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		if ( ! $cart || ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
			return;
		}
		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			nexxi_kids_sync_cart_item_program_price( $cart_item );
		}
	},
	10,
	1
);

/**
 * Batch-prime postmeta, taxonomy terms, variation postmeta, and featured image attachments
 * for a list of WC_Product objects in 1 batch so rendering 25-50 product cards executes 0 N+1 SQL queries.
 */
function nexxi_kids_prime_products_cache( array $products ) {
	if ( empty( $products ) ) {
		return;
	}
	$pids         = array();
	$child_ids    = array();
	$thumb_ids    = array();
	foreach ( $products as $p ) {
		if ( ! $p instanceof WC_Product ) {
			continue;
		}
		$pid          = (int) $p->get_id();
		$pids[ $pid ] = $pid;
		$tid          = (int) $p->get_image_id();
		if ( $tid > 0 ) {
			$thumb_ids[ $tid ] = $tid;
		}
		if ( $p->is_type( 'variable' ) ) {
			foreach ( (array) $p->get_children() as $cid ) {
				$cid = absint( $cid );
				if ( $cid > 0 ) {
					$child_ids[ $cid ] = $cid;
				}
			}
		}
	}
	if ( ! empty( $pids ) ) {
		update_meta_cache( 'post', array_values( $pids ) );
		update_object_term_cache( array_values( $pids ), 'product' );
	}
	if ( ! empty( $child_ids ) ) {
		update_meta_cache( 'post', array_values( $child_ids ) );
	}
	if ( ! empty( $thumb_ids ) ) {
		if ( function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( array_values( $thumb_ids ), false, true );
		} else {
			update_meta_cache( 'post', array_values( $thumb_ids ) );
		}
	}
}

/**
 * Ultra-fast variation & stock summary for storefront product cards (0 variation image lookups, 0 N+1 queries).
 *
 * @return array{variations:array,stock_left:int|null,sizes:array}
 */
function nexxi_kids_fast_card_variations( WC_Product $product ) {
	static $cache = array();
	$pid          = $product->get_id();
	if ( isset( $cache[ $pid ] ) ) {
		return $cache[ $pid ];
	}

	if ( ! $product->is_type( 'variable' ) ) {
		$left  = $product->managing_stock() ? (int) $product->get_stock_quantity() : null;
		$sizes = array();
		$terms = get_the_terms( $pid, 'pa_size' );
		if ( is_array( $terms ) ) {
			usort( $terms, static function ( $a, $b ) {
				$na = preg_match( '~(\d+)~', (string) $a->slug, $ma ) ? (int) $ma[1] : 999;
				$nb = preg_match( '~(\d+)~', (string) $b->slug, $mb ) ? (int) $mb[1] : 999;
				return $na <=> $nb;
			} );
			foreach ( $terms as $t ) {
				$lbl = nexxi_kids_format_quick_size_label( (string) $t->name, (string) $t->slug );
				if ( '' === $lbl ) {
					continue;
				}
				$sizes[] = array( 'slug' => $t->slug, 'label' => $lbl, 'name' => $t->name );
			}
		}
		$cache[ $pid ] = array( 'variations' => array(), 'stock_left' => $left, 'sizes' => $sizes );
		return $cache[ $pid ];
	}

	$children = array_values( array_filter( array_map( 'absint', (array) $product->get_children() ) ) );
	if ( empty( $children ) ) {
		$cache[ $pid ] = array( 'variations' => array(), 'stock_left' => null, 'sizes' => array() );
		return $cache[ $pid ];
	}

	update_meta_cache( 'post', $children );

	// Identify size and color attribute keys & options without wc_get_product_terms SQL queries
	$defs  = array();
	$taken = array();
	$sizes = array();
	foreach ( $product->get_attributes() as $attribute ) {
		if ( ! $attribute instanceof WC_Product_Attribute || ! $attribute->get_variation() ) {
			continue;
		}
		$name     = $attribute->get_name();
		$label    = wc_attribute_label( $name, $product );
		$haystack = '-' . sanitize_title( remove_accents( $name . ' ' . $label ) ) . '-';
		$role     = '';
		if ( preg_match( '~(size|kich-co|kich-thuoc|-co-)~', $haystack ) ) {
			$role = 'size';
		} elseif ( preg_match( '~(mau|color|colour)~', $haystack ) ) {
			$role = 'color';
		}
		if ( $role && isset( $taken[ $role ] ) ) {
			$role = '';
		}
		if ( $role ) {
			$taken[ $role ] = true;
		}
		$is_tax = $attribute->is_taxonomy();
		$defs[] = array(
			'key'      => sanitize_title( $name ),
			'role'     => $role,
			'taxonomy' => $is_tax,
		);
		if ( 'size' === $role ) {
			if ( $is_tax ) {
				$terms = get_the_terms( $pid, $name );
				if ( is_array( $terms ) ) {
					foreach ( $terms as $t ) {
						$lbl = nexxi_kids_format_quick_size_label( (string) $t->name, (string) $t->slug );
						if ( '' === $lbl ) {
							continue;
						}
						$num     = preg_match( '~(\d+)~', (string) $t->slug, $m ) ? (int) $m[1] : 999;
						$sizes[] = array( 'slug' => $t->slug, 'label' => $lbl, 'name' => $t->name, '_n' => $num );
					}
				}
			} else {
				foreach ( $attribute->get_options() as $opt ) {
					$slug = sanitize_title( (string) $opt );
					$lbl  = nexxi_kids_format_quick_size_label( (string) $opt, $slug );
					if ( '' === $lbl ) {
						continue;
					}
					$num     = preg_match( '~(\d+)~', (string) $opt, $m ) ? (int) $m[1] : 999;
					$sizes[] = array( 'slug' => $slug, 'label' => $lbl, 'name' => (string) $opt, '_n' => $num );
				}
			}
			if ( ! empty( $sizes ) ) {
				usort( $sizes, static function ( $a, $b ) { return $a['_n'] <=> $b['_n']; } );
				foreach ( $sizes as &$s_item ) {
					unset( $s_item['_n'] );
				}
				unset( $s_item );
			}
		}
	}

	$raw_rows     = array();
	$has_non_junk = false;

	foreach ( $children as $child_id ) {
		$price   = (float) get_post_meta( $child_id, '_price', true );
		$regular = (float) get_post_meta( $child_id, '_regular_price', true );
		if ( $price <= 0 && $regular > 0 ) {
			$price = $regular;
		}
		if ( $price <= 0 ) {
			continue;
		}
		$roles     = array( 'size' => '', 'color' => '' );
		$raw_roles = array( 'size' => '', 'color' => '' );
		$any       = false;
		foreach ( $defs as $def ) {
			$meta_key = 'attribute_' . $def['key'];
			$raw      = (string) get_post_meta( $child_id, $meta_key, true );
			if ( '' === $raw && 0 !== strpos( $def['key'], 'pa_' ) ) {
				$raw = (string) get_post_meta( $child_id, 'attribute_pa_' . $def['key'], true );
			}
			$value = '' === $raw ? '' : ( $def['taxonomy'] ? $raw : sanitize_title( $raw ) );
			if ( '' === $value ) {
				$any = true;
			}
			if ( $def['role'] ) {
				$roles[ $def['role'] ]     = $value;
				$raw_roles[ $def['role'] ] = $raw;
			}
		}

		$v_sku = (string) get_post_meta( $child_id, '_sku', true );
		if ( ! nexxi_kids_is_junk_variation( $raw_roles['color'], $raw_roles['size'], $v_sku, true ) ) {
			$has_non_junk = true;
		}

		$manage_stock = 'yes' === (string) get_post_meta( $child_id, '_manage_stock', true );
		$stock_qty    = $manage_stock ? (int) get_post_meta( $child_id, '_stock', true ) : null;
		$stock_status = (string) get_post_meta( $child_id, '_stock_status', true );
		$in_stock     = $manage_stock ? ( $stock_qty > 0 || 'notify' === get_post_meta( $child_id, '_backorders', true ) || 'yes' === get_post_meta( $child_id, '_backorders', true ) ) : ( 'outofstock' !== $stock_status );

		$raw_rows[] = array(
			'id'         => $child_id,
			'size'       => $roles['size'],
			'color'      => $roles['color'],
			'raw_size'   => $raw_roles['size'],
			'raw_color'  => $raw_roles['color'],
			'sku'        => $v_sku,
			'price'      => $price,
			'regular'    => $regular > 0 ? $regular : $price,
			'inStock'    => $in_stock,
			'stock_qty'  => $stock_qty,
			'any'        => $any,
		);
	}

	$variations = array();
	$total_left = null;
	foreach ( $raw_rows as $r ) {
		if ( nexxi_kids_is_junk_variation( $r['raw_color'], $r['raw_size'], $r['sku'], $has_non_junk ) ) {
			continue;
		}
		if ( null !== $r['stock_qty'] ) {
			$total_left = (int) $total_left + max( 0, $r['stock_qty'] );
		}
		$variations[] = array(
			'id'      => $r['id'],
			'size'    => $r['size'],
			'color'   => $r['color'],
			'price'   => $r['price'],
			'regular' => $r['regular'],
			'inStock' => $r['inStock'],
			'any'     => $r['any'],
		);
	}

	$cache[ $pid ] = array(
		'variations' => $variations,
		'stock_left' => $total_left,
		'sizes'      => $sizes,
	);
	return $cache[ $pid ];
}

/**
 * View-model for product cards. All values are plain data; markup lives in
 * stitch-components.php so every card stays identical to the Stitch design.
 */
function nexxi_kids_card_data( WC_Product $product, $context = 'regular' ) {
	$category   = nexxi_kids_product_category( $product );
	$prog       = nexxi_kids_get_program_sale( $product, 'combined' );
	$on_sale    = $prog['on_sale'];
	$discount   = $prog['pct'];
	$sale_price = $prog['sale'];
	$reg_price  = $prog['regular'];
	$fast_var   = nexxi_kids_fast_card_variations( $product );
	$sizes      = $fast_var['sizes'];
	// Thẻ SP hiển thị ô vuông ~250-360px: dùng cỡ woocommerce_thumbnail (480px, cắt vuông) thay vì 'large'/ảnh gốc.
	$image      = wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' );
	$sold       = (int) $product->get_total_sales();
	$left       = $fast_var['stock_left'];
	$variations = $fast_var['variations'];
	if ( ! empty( $variations ) ) {
		foreach ( $variations as &$v_row ) {
			$vr = isset( $v_row['regular'] ) && (float) $v_row['regular'] > 0 ? (float) $v_row['regular'] : (float) $reg_price;
			$v_row['regular'] = $vr;
			$v_row['price']   = $on_sale ? nexxi_kids_calc_combined_variation_price( $vr, $prog ) : $vr;
		}
		unset( $v_row );
	}
	$url        = $product->get_permalink();
	$mat_terms  = get_the_terms( $product->get_id(), 'pa_chat-lieu' );
	$material   = ( is_array( $mat_terms ) && ! empty( $mat_terms[0]->name ) ) ? $mat_terms[0]->name : '';
	return array(
		'id'           => $product->get_id(),
		'type'         => $product->get_type(),
		'name'         => $product->get_name(),
		'url'          => $url,
		'imageId'      => (int) $product->get_image_id(),
		'image'        => $image ? $image : wc_placeholder_img_src( 'large' ),
		'category'     => $category ? $category->name : 'NEXXI Kids',
		'categorySlug' => $category ? $category->slug : '',
		'material'     => $material,
		'price'        => nexxi_kids_money( $sale_price ),
		'priceFrom'    => nexxi_kids_money( $sale_price ),
		'regular'      => $on_sale ? nexxi_kids_money( $reg_price ) : '',
		'saving'       => $on_sale ? nexxi_kids_money( $reg_price - $sale_price ) : '',
		'discount'     => $discount,
		'rating'       => (float) $product->get_average_rating(),
		'reviews'      => (int) $product->get_review_count(),
		'sold'         => $sold,
		'left'         => $left,
		'soldPercent'  => null !== $left && ( $sold + $left ) > 0 ? (int) round( $sold / ( $sold + $left ) * 100 ) : 0,
		'inStock'      => $product->is_in_stock(),
		'sizes'        => $sizes,
		'variations'   => $variations,
		'isNew'        => $product->get_date_created() ? ( time() - (int) $product->get_date_created()->getTimestamp() ) < 30 * DAY_IN_SECONDS : false,
	);
}

/** Card payload for scripts (adds to cart, wishlist) embedded on each card root. */
function nexxi_kids_card_attrs( array $card ) {
	$payload = array( 'id' => $card['id'], 'type' => $card['type'], 'url' => $card['url'], 'name' => $card['name'], 'variations' => $card['variations'] );
	return 'data-nexxi-card="' . esc_attr( wp_json_encode( $payload ) ) . '" data-category="' . esc_attr( $card['categorySlug'] ) . '"';
}

/**
 * Query published parent product IDs ordered by real popularity:
 * 1) In-stock products first (`stock_status = 'instock'`)
 * 2) Highest actual sales (`total_sales` from wc_product_meta_lookup & postmeta)
 * 3) Highest average rating, then newest post_date, then highest ID.
 *
 * @param int   $limit       Max IDs to return (0 = all matching published products).
 * @param int[] $include_ids Optional whitelist of product IDs.
 * @param int[] $exclude_ids Optional blacklist of product IDs.
 * @return int[] Ordered product IDs.
 */
function nexxi_kids_get_popular_product_ids( $limit = 0, array $include_ids = array(), array $exclude_ids = array() ) {
	global $wpdb;

	$include_ids = array_values( array_unique( array_filter( array_map( 'absint', $include_ids ) ) ) );
	$exclude_ids = array_values( array_unique( array_filter( array_map( 'absint', $exclude_ids ) ) ) );

	$where_clauses = array(
		"p.post_type = 'product'",
		"p.post_status = 'publish'",
	);

	if ( ! empty( $include_ids ) ) {
		$where_clauses[] = 'p.ID IN (' . implode( ',', $include_ids ) . ')';
	}
	if ( ! empty( $exclude_ids ) ) {
		$where_clauses[] = 'p.ID NOT IN (' . implode( ',', $exclude_ids ) . ')';
	}

	// Respect WooCommerce catalog visibility (exclude products marked 'exclude-from-catalog').
	$exclude_term = get_term_by( 'slug', 'exclude-from-catalog', 'product_visibility' );
	if ( $exclude_term instanceof WP_Term && ! is_wp_error( $exclude_term ) ) {
		$tt_id           = (int) $exclude_term->term_taxonomy_id;
		$where_clauses[] = $wpdb->prepare(
			"NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr WHERE tr.object_id = p.ID AND tr.term_taxonomy_id = %d)",
			$tt_id
		);
	}

	$where_sql = implode( ' AND ', $where_clauses );
	$limit_sql = (int) $limit > 0 ? $wpdb->prepare( ' LIMIT %d', (int) $limit ) : '';

	$sql = "SELECT p.ID
		FROM {$wpdb->posts} p
		LEFT JOIN {$wpdb->wc_product_meta_lookup} l ON p.ID = l.product_id
		LEFT JOIN {$wpdb->postmeta} pm_sales ON p.ID = pm_sales.post_id AND pm_sales.meta_key = 'total_sales'
		WHERE {$where_sql}
		ORDER BY
			(COALESCE(l.stock_status, 'instock') = 'instock') DESC,
			GREATEST(COALESCE(l.total_sales, 0), COALESCE(CAST(pm_sales.meta_value AS UNSIGNED), 0)) DESC,
			COALESCE(l.average_rating, 0) DESC,
			p.post_date DESC,
			p.ID DESC{$limit_sql}";

	$ids = $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
	return array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
}

/** Products for a home/flash rail. Supports `'orderby' => 'popularity'` sorted by real `total_sales` DESC. */
function nexxi_kids_query_products( $args ) {
	if ( ! function_exists( 'wc_get_products' ) ) { return array(); }
	$args = wp_parse_args( $args, array( 'status' => 'publish', 'limit' => 4, 'visibility' => 'catalog' ) );

	if ( isset( $args['orderby'] ) && 'popularity' === $args['orderby'] ) {
		$req_limit   = isset( $args['limit'] ) ? (int) $args['limit'] : 4;
		$include_ids = ! empty( $args['include'] ) ? (array) $args['include'] : array();
		$exclude_ids = ! empty( $args['exclude'] ) ? (array) $args['exclude'] : array();
		$fetch_limit = $req_limit > 0 ? max( $req_limit * 2, 24 ) : 0;
		$popular_ids = nexxi_kids_get_popular_product_ids( $fetch_limit, $include_ids, $exclude_ids );
		if ( empty( $popular_ids ) ) {
			return array();
		}
		$query_args            = $args;
		$query_args['include'] = $popular_ids;
		$query_args['orderby'] = 'include';
		$query_args['limit']   = $req_limit;
		unset( $query_args['order'], $query_args['exclude'] );

		$products = wc_get_products( $query_args );
		if ( is_array( $products ) && ! empty( $products ) ) {
			$rank_map = array_flip( $popular_ids );
			usort(
				$products,
				static function ( $a, $b ) use ( $rank_map ) {
					$ra = $a instanceof WC_Product && isset( $rank_map[ $a->get_id() ] ) ? $rank_map[ $a->get_id() ] : PHP_INT_MAX;
					$rb = $b instanceof WC_Product && isset( $rank_map[ $b->get_id() ] ) ? $rank_map[ $b->get_id() ] : PHP_INT_MAX;
					return $ra <=> $rb;
				}
			);
			if ( $req_limit > 0 && count( $products ) > $req_limit ) {
				$products = array_slice( $products, 0, $req_limit );
			}
			nexxi_kids_prime_products_cache( $products );
		}
		return is_array( $products ) ? $products : array();
	}

	$products = wc_get_products( $args );
	if ( is_array( $products ) && ! empty( $products ) ) {
		nexxi_kids_prime_products_cache( $products );
	}
	return $products;
}

function nexxi_kids_sale_products( $limit = 4 ) {
	$ids = nexxi_kids_flash_sale_parent_ids();
	if ( ! $ids ) { return array(); }
	return nexxi_kids_query_products( array( 'include' => $ids, 'limit' => $limit, 'orderby' => 'popularity' ) );
}

/**
 * Resolve parent product IDs that belong to the Flash Sale program.
 *
 * @param bool $include_inactive_timer When false (default, used on Frontend), returns empty array if Flash Sale timer is not running.
 */
function nexxi_kids_flash_sale_parent_ids( $include_inactive_timer = false ) {
	if ( ! $include_inactive_timer && ! nexxi_kids_is_flash_sale_live() ) {
		return array();
	}
	if ( isset( $GLOBALS['nexxi_cached_fs_ids'] ) && is_array( $GLOBALS['nexxi_cached_fs_ids'] ) ) {
		return $GLOBALS['nexxi_cached_fs_ids'];
	}
	global $wpdb;
	$fs_meta_ids = $wpdb->get_col(
		"SELECT p.ID FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_nexxi_is_flash_sale'
		 WHERE p.post_type = 'product' AND p.post_status = 'publish' AND pm.meta_value = '1'"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$GLOBALS['nexxi_cached_fs_ids'] = array_values( array_unique( array_filter( array_map( 'absint', (array) $fs_meta_ids ) ) ) );
	return $GLOBALS['nexxi_cached_fs_ids'];
}

/**
 * Resolve parent product IDs that belong to the Regular Product Discount program (🏷️ Giảm Giá SP).
 */
function nexxi_kids_regular_sale_parent_ids() {
	if ( isset( $GLOBALS['nexxi_cached_reg_ids'] ) && is_array( $GLOBALS['nexxi_cached_reg_ids'] ) ) {
		return $GLOBALS['nexxi_cached_reg_ids'];
	}
	global $wpdb;
	$meta_ids = $wpdb->get_col(
		"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_nexxi_has_prod_sale' AND pm.meta_value = '1'
		 LEFT JOIN {$wpdb->postmeta} pm_sp ON p.ID = pm_sp.post_id AND pm_sp.meta_key = '_nexxi_prod_sale_price'
		 LEFT JOIN {$wpdb->postmeta} pm_pct ON p.ID = pm_pct.post_id AND pm_pct.meta_key = '_nexxi_prod_sale_pct'
		 WHERE p.post_type = 'product'
		   AND p.post_status = 'publish'
		   AND ( CAST(COALESCE(pm_sp.meta_value, '0') AS DECIMAL(12,2)) > 0 OR CAST(COALESCE(pm_pct.meta_value, '0') AS UNSIGNED) > 0 )"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$GLOBALS['nexxi_cached_reg_ids'] = array_values( array_unique( array_filter( array_map( 'absint', (array) $meta_ids ) ) ) );
	return $GLOBALS['nexxi_cached_reg_ids'];
}

/**
 * Resolve all parent product IDs that currently have an active sale price on
 * either the product itself or any of its variations.
 */
function nexxi_kids_all_sale_parent_ids() {
	if ( isset( $GLOBALS['nexxi_cached_all_ids'] ) && is_array( $GLOBALS['nexxi_cached_all_ids'] ) ) {
		return $GLOBALS['nexxi_cached_all_ids'];
	}
	$fs_ids  = nexxi_kids_flash_sale_parent_ids( true );
	$reg_ids = nexxi_kids_regular_sale_parent_ids();
	$wc_ids  = function_exists( 'wc_get_product_ids_on_sale' ) ? wc_get_product_ids_on_sale() : array();
	$GLOBALS['nexxi_cached_all_ids'] = nexxi_kids_sale_parent_ids( array_merge( (array) $fs_ids, (array) $reg_ids, (array) $wc_ids ) );
	return $GLOBALS['nexxi_cached_all_ids'];
}

/** Map product/variation IDs to unique published parent product IDs. */
function nexxi_kids_sale_parent_ids( $ids ) {
	$out = array();
	foreach ( (array) $ids as $id ) {
		$id = absint( $id );
		if ( ! $id ) { continue; }
		$type = get_post_type( $id );
		if ( 'product' === $type ) {
			$out[ $id ] = $id;
		} elseif ( 'product_variation' === $type ) {
			$parent = (int) wp_get_post_parent_id( $id );
			if ( $parent && 'product' === get_post_type( $parent ) ) {
				$out[ $parent ] = $parent;
			}
		}
	}
	return array_values( $out );
}
