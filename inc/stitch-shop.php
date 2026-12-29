<?php
/**
 * Shop + Flash Sale screens. Filtering uses WooCommerce's native query vars
 * (filter_{attribute}, min_price/max_price, orderby, product_cat), so the main
 * query, pagination and the rendered grid always agree.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Grouped product collections matching NEXXI's actual WooCommerce categories. */
function nexxi_kids_cat_groups() {
	return array(
		'dam-vay'       => array(
			'label' => 'BST Đầm & Chân Váy Hàn Quốc',
			'short' => '👗 Đầm & Chân Váy',
			'intro' => 'Các mẫu đầm kiểu, set váy lụa dập, chân váy xếp ly và quần váy xinh xắn dành cho bé (12–45kg).',
			'slugs' => array( 'dam', 'dam-kieu', 'dam-ngan-tay', 'dam-sat-nach', 'dam-thun', 'set-vay', 'chan-vay', 'vay-ngan', 'quan-vay', 'vay-dam', 'chan-vay-trang-phuc-be-gai' ),
		),
		'set-bo'        => array(
			'label' => 'BST Set Phối & Bộ Đồ Năng Động',
			'short' => '✨ Set Phối & Bộ Đồ',
			'intro' => 'Các mẫu set phối Hàn Quốc, bộ thun ngắn tay, dài tay, sát nách và bộ lửng mềm mịn thoải mái vận động.',
			'slugs' => array( 'set-phoi', 'bo-thun', 'bo-sat-nach', 'bo-ngan-tay', 'bo-lung', 'bo-dai-tay', 'bo-quan-ao', 'bo-quan-ao-trang-phuc-be-trai', 'bo-do-gia-dinh', 'bo', 'do-ngu', 'do-ngu-trang-phuc-be-trai' ),
		),
		'ao-thoi-trang' => array(
			'label' => 'BST Áo Thun, Sơ Mi & Áo Khoác',
			'short' => '👕 Áo Thun & Áo Kiểu',
			'intro' => 'Các mẫu áo thun co giãn 4 chiều, áo kiểu, áo sơ mi, áo dài và áo khoác thời trang cho bé từ 12–45kg.',
			'slugs' => array( 'ao-thun', 'ao-thun-ngan-tay', 'ao-thun-co-be', 'ao-thun-dai-tay', 'ao-thun-sat-nach', 'ao-so-mi', 'ao-kieu', 'ao-kieu-sat-nach-ngan-tay', 'ao-khoac', 'ao-dai', 'ao-phong', 'ao-phong-trang-phuc-be-trai', 'ao-polo', 'ao-so-mi-trang-phuc-be-gai', 'ao-so-mi-trang-phuc-be-trai', 'ao-khoac-nhe', 'ao-khoac-trang-phuc-be-trai', 'ao' ),
		),
		'quan-xinh'     => array(
			'label' => 'BST Quần Dài, Quần Lửng & Quần Short',
			'short' => '👖 Quần Dài & Quần Lửng',
			'intro' => 'Các mẫu quần dài ống rộng, quần legging, quần lửng kaki túi hộp và quần sọt khỏe khoắn năng động.',
			'slugs' => array( 'quan-dai', 'quan-lung', 'quan-sot', 'quan-vay', 'quan-bo', 'quan-bo-trang-phuc-be-trai', 'quan-bo-trang-phuc-be-gai', 'quan-dui', 'quan-dui-trang-phuc-be-gai', 'quan', 'quan-trang-phuc-be-gai' ),
		),
	);
}

/** Query vars the storefront keeps when building filter links. */
function nexxi_kids_shop_keys() {
	$keys = array( 'orderby', 'on_sale', 'min_price', 'max_price', 's', 'post_type', 'product_cat', 'cat_group' );
	foreach ( array_keys( class_exists( 'Nexxi_Kids_Catalog' ) ? Nexxi_Kids_Catalog::attributes() : array() ) as $slug ) { $keys[] = 'filter_' . $slug; $keys[] = 'query_type_' . $slug; }
	return $keys;
}

/** Current filter state from the request (sanitised). */
function nexxi_kids_shop_state() {
	static $state = null;
	if ( null !== $state ) { return $state; }
	$state = array();
	foreach ( nexxi_kids_shop_keys() as $key ) {
		if ( isset( $_GET[ $key ] ) && '' !== $_GET[ $key ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$state[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
	}
	return $state;
}

/** Current queried product taxonomy term (category, tag, or attribute archive), if any. */
function nexxi_kids_current_shop_term() {
	if ( ( function_exists( 'is_product_category' ) && is_product_category() )
		|| ( function_exists( 'is_product_tag' ) && is_product_tag() )
		|| ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() )
		|| is_tax()
	) {
		$obj = get_queried_object();
		if ( $obj instanceof WP_Term ) {
			return $obj;
		}
	}
	foreach ( array( 'product_cat', 'product_tag' ) as $tax ) {
		$q_slug = (string) get_query_var( $tax );
		if ( '' !== $q_slug && false === strpos( $q_slug, ',' ) ) {
			$t = get_term_by( 'slug', $q_slug, $tax );
			if ( $t instanceof WP_Term ) {
				return $t;
			}
		}
	}
	return null;
}

/** Clean display name for a product category/tag heading (normalizing ALL-CAPS POS names). */
function nexxi_kids_shop_term_display_name( WP_Term $term ) {
	if ( function_exists( 'nexxi_seo_format_term_name' ) ) {
		$formatted = nexxi_seo_format_term_name( $term->name );
		if ( '' !== $formatted ) {
			return $formatted;
		}
	}
	return trim( (string) $term->name );
}

/** Tailored Vietnamese intro paragraph for category/tag archives when term description is empty. */
function nexxi_kids_shop_term_intro( WP_Term $term ) {
	$raw_desc = trim( wp_strip_all_tags( (string) $term->description ) );
	if ( '' !== $raw_desc ) {
		return function_exists( 'nexxi_seo_normalize_return_policy_text' ) ? nexxi_seo_normalize_return_policy_text( $raw_desc ) : $raw_desc;
	}
	$name     = nexxi_kids_shop_term_display_name( $term );
	$low_name = mb_strtolower( $name, 'UTF-8' );
	$has_kids = ( false !== strpos( $low_name, 'bé' ) || false !== strpos( $low_name, 'trẻ em' ) );
	$subject  = $has_kids ? $low_name : ( $low_name . ' cho bé' );
	return 'Tuyển chọn các mẫu ' . $subject . ' thiết kế cảm hứng Hàn Quốc chính hãng NEXXI Kids (12–45kg): chất vải mềm mát, phom dáng chuẩn xinh, miễn phí ship toàn quốc và hỗ trợ đổi hàng 15 ngày.';
}

/** Friendly icon prefix for a parent product category. */
function nexxi_kids_shop_parent_icon( WP_Term $term ) {
	$low = mb_strtolower( nexxi_kids_shop_term_display_name( $term ), 'UTF-8' );
	if ( false !== strpos( $low, 'bé gái' ) ) {
		return '👧';
	}
	if ( false !== strpos( $low, 'bé trai' ) ) {
		return '👦';
	}
	if ( false !== strpos( $low, 'em bé' ) || false !== strpos( $low, 'sơ sinh' ) ) {
		return '👶';
	}
	if ( false !== strpos( $low, 'quà' ) || false !== strpos( $low, 'tặng' ) ) {
		return '🎁';
	}
	return '👕';
}

/** Concise tag label for a parent category when disambiguating duplicate child names. */
function nexxi_kids_shop_parent_short_tag( WP_Term $term ) {
	$name = nexxi_kids_shop_term_display_name( $term );
	$low  = mb_strtolower( $name, 'UTF-8' );
	if ( false !== strpos( $low, 'bé gái' ) ) {
		return 'Bé gái';
	}
	if ( false !== strpos( $low, 'bé trai' ) ) {
		return 'Bé trai';
	}
	if ( false !== strpos( $low, 'em bé' ) || false !== strpos( $low, 'sơ sinh' ) ) {
		return 'Em bé';
	}
	return $name;
}

/** Build the live non-empty WooCommerce parent/child category tree ordered by product count DESC. */
function nexxi_kids_shop_category_tree() {
	static $tree = null;
	if ( null !== $tree ) {
		return $tree;
	}
	$exclude_id = (int) get_option( 'default_product_cat' );
	$terms      = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'exclude'    => $exclude_id > 0 ? array( $exclude_id ) : array(),
		)
	);
	$parents            = array();
	$children_by_parent = array();
	$parent_map         = array();
	$child_name_counts  = array();

	if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
		foreach ( $terms as $t ) {
			if ( ! $t instanceof WP_Term ) {
				continue;
			}
			if ( 0 === (int) $t->parent ) {
				$parents[]                        = $t;
				$parent_map[ (int) $t->term_id ]  = $t;
			} else {
				$pid                              = (int) $t->parent;
				$children_by_parent[ $pid ][]     = $t;
				$ckey                             = mb_strtolower( nexxi_kids_shop_term_display_name( $t ), 'UTF-8' );
				$child_name_counts[ $ckey ]       = (int) ( $child_name_counts[ $ckey ] ?? 0 ) + 1;
			}
		}
	}

	$sort_terms = static function ( WP_Term $a, WP_Term $b ) {
		if ( (int) $a->count !== (int) $b->count ) {
			return (int) $b->count <=> (int) $a->count;
		}
		return strcmp( (string) $a->name, (string) $b->name );
	};

	usort( $parents, $sort_terms );
	foreach ( $children_by_parent as &$child_list ) {
		usort( $child_list, $sort_terms );
	}
	unset( $child_list );

	$tree = array(
		'parents'           => $parents,
		'children'          => $children_by_parent,
		'parent_map'        => $parent_map,
		'child_name_counts' => $child_name_counts,
	);
	return $tree;
}

/** Base URL for the current listing (category/tag archive or shop page). */
function nexxi_kids_shop_base() {
	$term = nexxi_kids_current_shop_term();
	if ( $term instanceof WP_Term && empty( $_GET['product_cat'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$link = get_term_link( $term );
		if ( ! is_wp_error( $link ) ) { return $link; }
	}
	return nexxi_kids_shop_url();
}

/** Build a listing URL from the current state plus changes (null removes a key). */
function nexxi_kids_shop_link( array $changes = array(), $base = null ) {
	$args = array_merge( nexxi_kids_shop_state(), $changes );
	$args = array_filter( $args, static function ( $value ) { return null !== $value && '' !== $value; } );
	return add_query_arg( array_map( 'rawurlencode', $args ), null === $base ? nexxi_kids_shop_base() : $base );
}

/** Chosen term slugs for an attribute filter. */
function nexxi_kids_chosen( $slug ) {
	$state = nexxi_kids_shop_state();
	return isset( $state[ 'filter_' . $slug ] ) ? array_values( array_filter( array_map( 'sanitize_title', explode( ',', $state[ 'filter_' . $slug ] ) ) ) ) : array();
}

/** Link that toggles one term in an attribute filter. */
function nexxi_kids_toggle_link( $slug, $term_slug, $single = false ) {
	$chosen = nexxi_kids_chosen( $slug );
	if ( in_array( $term_slug, $chosen, true ) ) {
		$chosen = array_diff( $chosen, array( $term_slug ) );
	} else {
		$chosen = $single ? array( $term_slug ) : array_merge( $chosen, array( $term_slug ) );
	}
	return nexxi_kids_shop_link( array( 'filter_' . $slug => $chosen ? implode( ',', $chosen ) : null ) );
}

/** Terms of a global attribute that have products. */
function nexxi_kids_attribute_terms( $slug ) {
	$taxonomy = wc_attribute_taxonomy_name( $slug );
	if ( ! taxonomy_exists( $taxonomy ) ) { return array(); }
	$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true ) );
	if ( is_wp_error( $terms ) ) { return array(); }
	if ( 'size' === $slug ) { usort( $terms, static function ( $a, $b ) { return Nexxi_Kids_Catalog::size_number( $a->slug ) <=> Nexxi_Kids_Catalog::size_number( $b->slug ); } ); }
	return $terms;
}

/** Products per page: 25 (5 × 5 grid) on the shop, 200 (all deals for instant JS show-more/collapse) on Flash Sale. */
function nexxi_kids_loop_per_page() {
	return isset( $_GET['on_sale'] ) ? 200 : 25; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}
add_filter( 'loop_shop_per_page', 'nexxi_kids_loop_per_page', 999 );

/** Default catalog ordering on the shop is best-selling products first ('popularity') to match the UI selector. */
add_filter( 'woocommerce_default_catalog_orderby', static function ( $default ) {
	if ( ! empty( $_GET['on_sale'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $default;
	}
	return 'popularity';
}, 999 );

/** Legacy ?sort= links from the earlier build map to WooCommerce ?orderby=; also enforce 25 items per page on shop and apply ?cat_group= filter. */
function nexxi_kids_legacy_sort( $query ) {
	if ( empty( $_GET['on_sale'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$query->set( 'posts_per_page', 25 );
	} else {
		$query->set( 'posts_per_page', 200 );
		$query->set( 'paged', 1 );
	}
	if ( ! empty( $_GET['cat_group'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$groups = nexxi_kids_cat_groups();
		$cg     = sanitize_key( wp_unslash( $_GET['cat_group'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $groups[ $cg ] ) ) {
			$tax_query   = (array) $query->get( 'tax_query' );
			$tax_query[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'slug',
				'terms'    => $groups[ $cg ]['slugs'],
				'operator' => 'IN',
			);
			$query->set( 'tax_query', $tax_query );
		}
	}
	$orderby_param = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$sort_param    = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( '' !== $sort_param && '' === $orderby_param ) {
		$map = array( 'price_asc' => 'price', 'price_desc' => 'price-desc', 'popular' => 'popularity' );
		if ( isset( $map[ $sort_param ] ) ) {
			$orderby_param = $map[ $sort_param ];
			$ordering      = WC()->query->get_catalog_ordering_args( $orderby_param );
			$query->set( 'orderby', $ordering['orderby'] );
			$query->set( 'order', $ordering['order'] );
		}
	}

	$effective_orderby = '' !== $orderby_param ? $orderby_param : ( empty( $_GET['on_sale'] ) ? 'popularity' : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( 'popularity' === $effective_orderby && function_exists( 'nexxi_kids_get_popular_product_ids' ) ) {
		$raw_post_in       = (array) $query->get( 'post__in' );
		$existing_in       = array_values( array_filter( array_map( 'absint', $raw_post_in ) ) );
		$is_empty_sentinel = ( ! empty( $raw_post_in ) && empty( $existing_in ) );
		if ( ! $is_empty_sentinel ) {
			$popular_ids = nexxi_kids_get_popular_product_ids( 0, $existing_in );
			if ( ! empty( $popular_ids ) ) {
				if ( function_exists( 'WC' ) && WC()->query ) {
					remove_filter( 'posts_clauses', array( WC()->query, 'order_by_popularity_post_clauses' ) );
				}
				$query->set( 'post__in', $popular_ids );
				$query->set( 'orderby', 'post__in' );
				return;
			}
		}
	}

	if ( 'date' === $effective_orderby && empty( $_GET['on_sale'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$query->set( 'orderby', array( 'date' => 'DESC', 'ID' => 'DESC' ) );
		$query->set( 'order', 'DESC' );
	}
}
add_action( 'woocommerce_product_query', 'nexxi_kids_legacy_sort', 999 );

/** Price bounds of the catalogue, rounded to 50.000₫ steps. */
function nexxi_kids_price_bounds() {
	global $wpdb;
	$row = $wpdb->get_row( "SELECT MIN(min_price) AS lo, MAX(max_price) AS hi FROM {$wpdb->wc_product_meta_lookup} l INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id WHERE p.post_type = 'product' AND p.post_status = 'publish'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$lo = $row && $row->lo ? floor( (float) $row->lo / 50000 ) * 50000 : 0;
	$hi = $row && $row->hi ? ceil( (float) $row->hi / 50000 ) * 50000 : 500000;
	return array( (int) $lo, (int) max( $hi, $lo + 50000 ) );
}

function nexxi_kids_short_money( $amount ) {
	return $amount >= 1000 ? number_format( $amount / 1000, 0, ',', '.' ) . 'k' : (string) $amount;
}

/** Products of the main query (already filtered/paginated by WooCommerce). */
function nexxi_kids_loop_products() {
	global $wp_query;
	$products = array();
	foreach ( (array) $wp_query->posts as $post ) {
		$product = wc_get_product( $post );
		if ( $product && $product->is_visible() ) { $products[] = $product; }
	}
	if ( ! empty( $products ) && function_exists( 'nexxi_kids_prime_products_cache' ) ) {
		nexxi_kids_prime_products_cache( $products );
	}
	return $products;
}

function nexxi_kids_stitch_shop( $html ) {
	global $wp_query;
	$products  = nexxi_kids_loop_products();
	$total     = (int) $wp_query->found_posts;
	$state     = nexxi_kids_shop_state();
	$term      = nexxi_kids_current_shop_term();
	$groups    = nexxi_kids_cat_groups();
	$active_cg = ! empty( $state['cat_group'] ) && isset( $groups[ $state['cat_group'] ] ) ? $groups[ $state['cat_group'] ] : null;

	$label = 'Tất Cả Sản Phẩm Cho Bé';
	if ( $active_cg ) {
		$label = $active_cg['label'];
	}
	if ( $term instanceof WP_Term ) {
		$single_title = trim( wp_strip_all_tags( (string) single_term_title( '', false ) ) );
		$label        = nexxi_kids_shop_term_display_name( $term );
		if ( '' !== $single_title && function_exists( 'nexxi_seo_format_term_name' ) ) {
			$label = nexxi_seo_format_term_name( $single_title );
		}
	}
	if ( ! empty( $state['s'] ) ) {
		$label = 'Kết quả tìm kiếm cho “' . $state['s'] . '”';
	}

	$crumbs = '<a class="hover:text-secondary transition-colors flex items-center gap-1" href="' . esc_url( home_url( '/' ) ) . '"><span class="material-symbols-outlined text-[16px]">home</span> Trang Chủ</a>'
		. '<span class="text-outline-variant font-body-sm">/</span>'
		. '<a class="hover:text-secondary transition-colors" href="' . esc_url( nexxi_kids_shop_url() ) . '">Cửa Hàng &amp; Sản Phẩm</a>';
	if ( $term instanceof WP_Term && empty( $state['s'] ) ) {
		if ( 'product_cat' === $term->taxonomy && $term->parent > 0 ) {
			$parent_term = get_term( (int) $term->parent, 'product_cat' );
			if ( $parent_term instanceof WP_Term && ! is_wp_error( $parent_term ) ) {
				$parent_link = get_term_link( $parent_term );
				if ( ! is_wp_error( $parent_link ) ) {
					$crumbs .= '<span class="text-outline-variant font-body-sm">/</span><a class="hover:text-secondary transition-colors" href="' . esc_url( $parent_link ) . '">' . esc_html( nexxi_kids_shop_term_display_name( $parent_term ) ) . '</a>';
				}
			}
		} elseif ( 'product_tag' === $term->taxonomy ) {
			$crumbs .= '<span class="text-outline-variant font-body-sm">/</span><span class="text-on-surface-variant">Thẻ sản phẩm</span>';
		}
	}
	$crumbs .= '<span class="text-outline-variant font-body-sm">/</span><span class="text-primary font-bold bg-surface-container-high px-space-sm py-0.5 rounded-full">' . esc_html( $label ) . '</span>';
	$html    = nexxi_dom_set_inner( $html, 'nx:shop-breadcrumb', $crumbs );

	if ( $active_cg || $term instanceof WP_Term || ! empty( $state['s'] ) ) {
		$html = nexxi_dom_set_inner( $html, 'nx:shop-title', esc_html( $label ) );
		if ( $active_cg && ! empty( $active_cg['intro'] ) ) {
			$html = nexxi_dom_set_inner( $html, 'nx:shop-intro', esc_html( $active_cg['intro'] ) );
		} elseif ( $term instanceof WP_Term ) {
			$html = nexxi_dom_set_inner( $html, 'nx:shop-intro', esc_html( nexxi_kids_shop_term_intro( $term ) ) );
		}
	} else {
		$html = nexxi_dom_set_inner( $html, 'nx:shop-title', 'Cửa Hàng Quần Áo Trẻ Em Thiết Kế NEXXI Kids' );
	}

	$html = nexxi_dom_set_inner( $html, 'nx:shop-quickfilters', nexxi_kids_shop_quickfilters() );
	$html = nexxi_dom_set_inner( $html, 'nx:shop-sidebar', nexxi_kids_shop_sidebar() );
	$html = nexxi_dom_set_inner( $html, 'nx:shop-status', nexxi_kids_shop_status( count( $products ), $total ) );

	$cards = '';
	foreach ( array_values( $products ) as $idx => $product ) {
		$cards .= nexxi_kids_card_shop( $product, $idx < 2 );
	}
	$html = nexxi_dom_set_inner( $html, 'nx:shop-grid', $cards ? $cards : nexxi_kids_empty_state( 'Chưa có mẫu phù hợp', 'Mẹ thử bỏ bớt bộ lọc hoặc chọn danh mục khác nhé.', 'Xem tất cả sản phẩm', nexxi_kids_shop_url() ) );
	$html = nexxi_dom_set_outer( $html, 'nx:shop-pagination', nexxi_kids_pagination() );
	return nexxi_dom_remove( $html, 'nx:shop-script' );
}

/** Return ' rel="nofollow"' whenever a storefront URL carries query parameters (filters, sorting, on_sale). */
function nexxi_kids_rel_nofollow_if_query( $url ) {
	return false !== strpos( (string) $url, '?' ) ? ' rel="nofollow"' : '';
}

/** Sort options (Stitch labels) mapped to short WooCommerce orderby keys (avoids exposing ?orderby= URLs to crawlers). */
function nexxi_kids_sort_select( $class, array $labels ) {
	$state = nexxi_kids_shop_state();
	$current = isset( $state['orderby'] ) ? $state['orderby'] : ( ! empty( $state['on_sale'] ) ? ( isset( $labels['sale'] ) ? 'sale' : 'popularity' ) : 'popularity' );
	$out = '<select class="' . esc_attr( $class ) . '" data-nexxi-sort aria-label="Sắp xếp sản phẩm">';
	foreach ( $labels as $value => $label ) {
		$out .= '<option value="' . esc_attr( $value ) . '"' . selected( $value === $current, true, false ) . '>' . esc_html( $label ) . '</option>';
	}
	return $out . '</select>';
}

function nexxi_kids_shop_quickfilters() {
	$style_active = 'shrink-0 bg-secondary-fixed text-on-secondary-fixed font-label-sm text-label-sm px-space-md py-1 rounded-full';
	$style_idle   = 'shrink-0 bg-surface-container-lowest hover:bg-surface-container text-on-surface-variant font-label-sm text-label-sm px-space-md py-1 rounded-full transition-colors';

	$state            = nexxi_kids_shop_state();
	$active_cg        = isset( $state['cat_group'] ) ? $state['cat_group'] : '';
	$active_term      = nexxi_kids_current_shop_term();
	$current_term     = ( function_exists( 'is_product_category' ) && is_product_category() ) ? get_queried_object() : $active_term;
	$current_id       = ( $current_term instanceof WP_Term ) ? (int) $current_term->term_id : 0;
	$active_parent_id = ( $current_term instanceof WP_Term ) ? ( (int) $current_term->parent > 0 ? (int) $current_term->parent : (int) $current_term->term_id ) : 0;

	$tree    = nexxi_kids_shop_category_tree();
	$all_url = nexxi_kids_shop_link( array( 'cat_group' => null, 'product_cat' => null ), nexxi_kids_shop_url() );

	$out  = '<div class="nexxi-shop-ribbon">';
	$out .= '<div class="nexxi-shop-ribbon__row nexxi-shop-ribbon__row--parent">';
	$out .= '<div class="nexxi-shop-ribbon__main">';
	$out .= '<span class="nexxi-shop-ribbon__label">Danh mục 1:</span>';
	$out .= '<div class="nexxi-shop-ribbon__pills nexxi-mobile-scroll-row">';
	$out .= '<a class="nexxi-shop-pill' . ( '' === $active_cg && 0 === $current_id ? ' is-active' : '' ) . '" href="' . esc_url( $all_url ) . '"' . nexxi_kids_rel_nofollow_if_query( $all_url ) . '>Tất cả</a>';

	foreach ( $tree['parents'] as $cat ) {
		$tlink = get_term_link( $cat );
		if ( is_wp_error( $tlink ) ) {
			continue;
		}
		$cid           = (int) $cat->term_id;
		$active_parent = ( $active_parent_id === $cid );
		$is_exact_self = ( $current_id === $cid );
		$url           = $is_exact_self
			? nexxi_kids_shop_link( array( 'cat_group' => null, 'product_cat' => null ), nexxi_kids_shop_url() )
			: nexxi_kids_shop_link( array( 'cat_group' => null, 'product_cat' => null ), $tlink );
		$label         = nexxi_kids_shop_term_display_name( $cat );
		$icon          = nexxi_kids_shop_parent_icon( $cat );
		$out          .= '<a class="nexxi-shop-pill' . ( $active_parent ? ' is-active' : '' ) . '" href="' . esc_url( $url ) . '"' . nexxi_kids_rel_nofollow_if_query( $url ) . '>'
			. '<span>' . esc_html( $icon . ' ' . $label ) . '</span>'
			. '<span class="nexxi-shop-pill__count">' . (int) $cat->count . '</span>'
			. '</a>';
	}
	$out .= '</div></div>';

	$out .= '<div class="nexxi-shop-ribbon__sort"><span class="font-label-sm text-label-sm text-outline shrink-0">Sắp xếp:</span><div class="relative inline-block">';
	$out .= nexxi_kids_sort_select(
		'appearance-none bg-surface-container-lowest text-on-surface font-label-md text-label-md py-1.5 pl-space-md pr-space-xl rounded-full shadow-sm focus:outline-none cursor-pointer',
		array(
			'popularity' => '🔥 Được nhiều mẹ chọn',
			'date'       => '✨ Mẫu mới ra mắt',
			'sale'       => '🏷️ Ưu đãi giảm 40%',
			'price'      => 'Giá tăng dần',
			'price-desc' => 'Giá giảm dần',
		)
	);
	$out .= '<span class="material-symbols-outlined text-[18px] text-outline absolute right-space-sm top-1/2 -translate-y-1/2 pointer-events-none">expand_more</span></div></div>';
	$out .= '</div>';

	// Row 2: Child categories clearly separated from Parent categories.
	if ( $active_parent_id > 0 && ! empty( $tree['children'][ $active_parent_id ] ) ) {
		$parent_obj = $tree['parent_map'][ $active_parent_id ] ?? get_term( $active_parent_id, 'product_cat' );
		$out       .= '<div class="nexxi-shop-ribbon__row nexxi-shop-ribbon__row--child"><div class="nexxi-shop-ribbon__main">';
		$out       .= '<span class="nexxi-shop-ribbon__label">Danh mục 2:</span>';
		$out       .= '<div class="nexxi-shop-ribbon__pills nexxi-mobile-scroll-row">';
		if ( $parent_obj instanceof WP_Term ) {
			$p_link = get_term_link( $parent_obj );
			if ( ! is_wp_error( $p_link ) ) {
				$p_url = nexxi_kids_shop_link( array( 'cat_group' => null, 'product_cat' => null ), $p_link );
				$out  .= '<a class="nexxi-shop-subpill' . ( $current_id === $active_parent_id ? ' is-active' : '' ) . '" href="' . esc_url( $p_url ) . '"' . nexxi_kids_rel_nofollow_if_query( $p_url ) . '>Tất cả trong ' . esc_html( nexxi_kids_shop_term_display_name( $parent_obj ) ) . '</a>';
			}
		}
		foreach ( $tree['children'][ $active_parent_id ] as $sub ) {
			$s_link = get_term_link( $sub );
			if ( is_wp_error( $s_link ) ) {
				continue;
			}
			$sub_on  = ( $current_id === (int) $sub->term_id );
			$sub_url = nexxi_kids_shop_link( array( 'cat_group' => null, 'product_cat' => null ), $s_link );
			$out    .= '<a class="nexxi-shop-subpill' . ( $sub_on ? ' is-active' : '' ) . '" href="' . esc_url( $sub_url ) . '"' . nexxi_kids_rel_nofollow_if_query( $sub_url ) . '>'
				. '<span>' . esc_html( nexxi_kids_shop_term_display_name( $sub ) ) . '</span>'
				. '<span class="nexxi-shop-subpill__count">' . (int) $sub->count . '</span>'
				. '</a>';
		}
		$out .= '</div></div></div>';
	} elseif ( 0 === $active_parent_id && ! empty( $tree['children'] ) ) {
		$all_children = array();
		foreach ( $tree['children'] as $c_list ) {
			foreach ( $c_list as $sub ) {
				$all_children[] = $sub;
			}
		}
		usort(
			$all_children,
			static function ( WP_Term $a, WP_Term $b ) {
				if ( (int) $a->count !== (int) $b->count ) {
					return (int) $b->count <=> (int) $a->count;
				}
				return strcmp( (string) $a->name, (string) $b->name );
			}
		);
		$top_children = array_slice(
			array_values(
				array_filter(
					$all_children,
					static function ( WP_Term $t ) {
						return (int) $t->count >= 4;
					}
				)
			),
			0,
			12
		);
		if ( empty( $top_children ) ) {
			$top_children = array_slice( $all_children, 0, 10 );
		}
		if ( ! empty( $top_children ) ) {
			$out .= '<div class="nexxi-shop-ribbon__row nexxi-shop-ribbon__row--child"><div class="nexxi-shop-ribbon__main">';
			$out .= '<span class="nexxi-shop-ribbon__label">Danh mục 2:</span>';
			$out .= '<div class="nexxi-shop-ribbon__pills nexxi-mobile-scroll-row">';
			foreach ( $top_children as $sub ) {
				$s_link = get_term_link( $sub );
				if ( is_wp_error( $s_link ) ) {
					continue;
				}
				$sub_name  = nexxi_kids_shop_term_display_name( $sub );
				$ckey      = mb_strtolower( $sub_name, 'UTF-8' );
				$is_dup    = ( (int) ( $tree['child_name_counts'][ $ckey ] ?? 0 ) > 1 );
				$parent_ob = $tree['parent_map'][ (int) $sub->parent ] ?? null;
				$disp_lbl  = ( $is_dup && $parent_ob instanceof WP_Term )
					? ( $sub_name . ' · ' . nexxi_kids_shop_parent_short_tag( $parent_ob ) )
					: $sub_name;
				$sub_url   = nexxi_kids_shop_link( array( 'cat_group' => null, 'product_cat' => null ), $s_link );
				$out      .= '<a class="nexxi-shop-subpill' . ( $current_id === (int) $sub->term_id ? ' is-active' : '' ) . '" href="' . esc_url( $sub_url ) . '"' . nexxi_kids_rel_nofollow_if_query( $sub_url ) . '>'
					. '<span>' . esc_html( $disp_lbl ) . '</span>'
					. '<span class="nexxi-shop-subpill__count">' . (int) $sub->count . '</span>'
					. '</a>';
			}
			$out .= '</div></div></div>';
		}
	}

	// Optional Row 3: only shown if style attribute actually has terms.
	$style_terms = nexxi_kids_attribute_terms( 'kieu-dang' );
	if ( ! empty( $style_terms ) ) {
		$styles = nexxi_kids_chosen( 'kieu-dang' );
		$out   .= '<div class="nexxi-shop-ribbon__row nexxi-shop-ribbon__row--child"><div class="nexxi-shop-ribbon__main">';
		$out   .= '<span class="nexxi-shop-ribbon__label">Kiểu dáng:</span>';
		$out   .= '<div class="nexxi-shop-ribbon__pills nexxi-mobile-scroll-row">';
		foreach ( $style_terms as $t ) {
			$t_url = nexxi_kids_toggle_link( 'kieu-dang', $t->slug );
			$out  .= '<a class="' . esc_attr( in_array( $t->slug, $styles, true ) ? $style_active : $style_idle ) . '" href="' . esc_url( $t_url ) . '" rel="nofollow">' . esc_html( $t->name ) . '</a>';
		}
		$out .= '</div></div></div>';
	}

	return $out . '</div>';
}

/** Hierarchical parent/child category tree for the left filter sidebar (replaces Material filter). */
function nexxi_kids_filter_categories_tree() {
	$tree = nexxi_kids_shop_category_tree();
	if ( empty( $tree['parents'] ) ) {
		return '';
	}
	$state            = nexxi_kids_shop_state();
	$active_cg        = isset( $state['cat_group'] ) ? $state['cat_group'] : '';
	$current_term     = nexxi_kids_current_shop_term();
	$current_id       = ( $current_term instanceof WP_Term && 'product_cat' === $current_term->taxonomy ) ? (int) $current_term->term_id : 0;
	$active_parent_id = ( $current_term instanceof WP_Term && 'product_cat' === $current_term->taxonomy )
		? ( (int) $current_term->parent > 0 ? (int) $current_term->parent : (int) $current_term->term_id )
		: 0;

	$all_url = nexxi_kids_shop_link( array( 'cat_group' => null, 'product_cat' => null ), nexxi_kids_shop_url() );
	$out     = '<div class="nexxi-cat-tree space-y-space-sm pt-space-xs" data-nexxi-filter-group="product_cat">'
		. '<p class="font-headline-sm text-headline-sm text-primary flex items-center justify-between">Danh Mục Sản Phẩm<span class="material-symbols-outlined text-[18px] text-outline">category</span></p>'
		. '<div class="space-y-1.5 pt-1">'
		. '<a class="nexxi-cat-all-link' . ( 0 === $current_id && '' === $active_cg ? ' is-active' : '' ) . '" href="' . esc_url( $all_url ) . '"' . nexxi_kids_rel_nofollow_if_query( $all_url ) . '><span>✨ Tất cả sản phẩm</span></a>';

	foreach ( $tree['parents'] as $p_index => $parent ) {
		$p_link = get_term_link( $parent );
		if ( is_wp_error( $p_link ) ) {
			continue;
		}
		$pid              = (int) $parent->term_id;
		$children         = $tree['children'][ $pid ] ?? array();
		$is_parent_exact  = ( $current_id === $pid );
		$is_parent_branch = ( $active_parent_id === $pid );
		$is_open          = $is_parent_branch || ( 0 === $active_parent_id && $p_index < 2 && (int) $parent->count >= 5 );
		$p_url            = nexxi_kids_shop_link( array( 'cat_group' => null, 'product_cat' => null ), $p_link );
		$p_name           = nexxi_kids_shop_term_display_name( $parent );
		$p_icon           = nexxi_kids_shop_parent_icon( $parent );

		$out .= '<div class="nexxi-cat-group' . ( $is_open ? ' is-open' : '' ) . '">';
		$row_cls = 'nexxi-cat-parent-row' . ( $is_parent_exact ? ' is-active' : ( $is_parent_branch ? ' is-branch' : '' ) );
		$out .= '<div class="' . esc_attr( $row_cls ) . '">';
		$out .= '<a class="nexxi-cat-parent-link" href="' . esc_url( $p_url ) . '"' . nexxi_kids_rel_nofollow_if_query( $p_url ) . '>'
			. '<span class="nexxi-cat-parent-name">' . esc_html( $p_icon . ' ' . $p_name ) . '</span>'
			. '<span class="nexxi-cat-count">' . (int) $parent->count . '</span>'
			. '</a>';
		if ( ! empty( $children ) ) {
			$out .= '<button type="button" class="nexxi-cat-toggle" data-nexxi-cat-toggle aria-expanded="' . ( $is_open ? 'true' : 'false' ) . '" aria-label="Mở rộng ' . esc_attr( $p_name ) . '"><span class="material-symbols-outlined text-[18px]">expand_more</span></button>';
		}
		$out .= '</div>';

		if ( ! empty( $children ) ) {
			$more_key    = 'cat-' . $pid;
			$hidden_left = 0;
			$out        .= '<div class="nexxi-cat-children">';
			foreach ( $children as $c_idx => $sub ) {
				$s_link = get_term_link( $sub );
				if ( is_wp_error( $s_link ) ) {
					continue;
				}
				$sid    = (int) $sub->term_id;
				$sub_on = ( $current_id === $sid );
				$is_hid = ( $c_idx >= 6 && ! $sub_on );
				if ( $is_hid ) {
					$hidden_left++;
				}
				$s_url   = nexxi_kids_shop_link( array( 'cat_group' => null, 'product_cat' => null ), $s_link );
				$s_cls   = 'nexxi-cat-child-link' . ( $sub_on ? ' is-active' : '' ) . ( $is_hid ? ' hidden' : '' );
				$more_at = $is_hid ? ' data-nexxi-more="' . esc_attr( $more_key ) . '"' : '';
				$out    .= '<a class="' . esc_attr( $s_cls ) . '"' . $more_at . ' href="' . esc_url( $s_url ) . '"' . nexxi_kids_rel_nofollow_if_query( $s_url ) . '>'
					. '<span class="nexxi-cat-child-label"><span class="nexxi-cat-child-dot" aria-hidden="true"></span><span>' . esc_html( nexxi_kids_shop_term_display_name( $sub ) ) . '</span></span>'
					. '<span class="nexxi-cat-count">' . (int) $sub->count . '</span>'
					. '</a>';
			}
			if ( $hidden_left > 0 ) {
				$out .= '<button class="font-label-sm text-label-sm text-secondary hover:underline px-space-xs pt-1 text-left" type="button" data-nexxi-more-toggle="' . esc_attr( $more_key ) . '">Xem thêm ' . (int) $hidden_left . ' danh mục</button>';
			}
			$out .= '</div>';
		}
		$out .= '</div>';
	}

	return $out . '</div></div>';
}

/** Checkbox filter group (size / material). */
function nexxi_kids_filter_checks( $slug, $title, $icon ) {
	$terms = nexxi_kids_attribute_terms( $slug );
	if ( ! $terms ) { return ''; }
	$chosen = nexxi_kids_chosen( $slug );
	$out = '<div class="space-y-space-sm pt-space-xs" data-nexxi-filter-group="' . esc_attr( $slug ) . '"><p class="font-headline-sm text-headline-sm text-primary flex items-center justify-between">' . esc_html( $title ) . '<span class="material-symbols-outlined text-[18px] text-outline">' . esc_html( $icon ) . '</span></p><div class="space-y-space-xs pt-1">';
	foreach ( $terms as $index => $t ) {
		$on = in_array( $t->slug, $chosen, true );
		$extra = $index >= 6 && ! $on ? ' hidden" data-nexxi-more="' . esc_attr( $slug ) : '';
		$name = esc_html( $t->name );
		if ( 'size' === $slug ) {
			$weight = Nexxi_Kids_Catalog::size_weight( Nexxi_Kids_Catalog::size_number( $t->slug ) );
			$name .= ' <span class="font-body-sm text-body-sm ' . ( $on ? 'text-secondary/80' : 'text-outline' ) . ' font-normal">(' . esc_html( $weight ) . ')</span>';
		}
		$out .= '<label class="flex items-center justify-between p-space-xs rounded-lg ' . ( $on ? 'bg-secondary-fixed/40' : 'hover:bg-surface-container-low' ) . ' cursor-pointer transition-colors group' . $extra . '"><div class="flex items-center gap-space-sm"><input class="w-4 h-4 rounded text-secondary-container focus:ring-secondary cursor-pointer" type="checkbox" data-nexxi-filter="' . esc_attr( $slug ) . '" value="' . esc_attr( $t->slug ) . '"' . checked( $on, true, false ) . '><span class="font-body-md text-body-md ' . ( $on ? 'text-secondary font-bold' : 'text-on-surface font-semibold' ) . '">' . $name . '</span></div><span class="font-label-sm text-label-sm ' . ( $on ? 'font-bold text-secondary' : 'text-outline-variant group-hover:text-secondary' ) . '">' . (int) $t->count . '</span></label>';
	}
	if ( count( $terms ) > 6 ) { $out .= '<button class="font-label-sm text-label-sm text-secondary hover:underline px-space-xs" type="button" data-nexxi-more-toggle="' . esc_attr( $slug ) . '">Xem thêm ' . ( count( $terms ) - 6 ) . ' lựa chọn</button>'; }
	return $out . '</div></div>';
}

function nexxi_kids_shop_sidebar() {
	$state = nexxi_kids_shop_state();
	$reset = nexxi_kids_shop_link( array_fill_keys( array_diff( array_keys( $state ), array( 's', 'post_type', 'on_sale' ) ), null ), nexxi_kids_shop_url() );
	$out = '<div class="nexxi-shop-filter-card bg-surface-container-lowest rounded-lg p-space-lg shadow-[0_8px_24px_-4px_rgba(27,42,89,0.05)] space-y-space-lg"><div class="flex items-center justify-between pb-space-xs"><button type="button" class="nexxi-mobile-filter-btn flex items-center gap-space-xs text-primary font-title-md text-title-md text-left" data-nexxi-mobile-filter-toggle aria-expanded="false"><span class="material-symbols-outlined text-secondary">tune</span><span>Bộ Lọc Cho Mẹ</span><span class="nexxi-mobile-filter-chevron material-symbols-outlined text-[18px] text-outline lg:hidden">expand_more</span></button><a class="font-label-sm text-label-sm text-secondary hover:underline cursor-pointer" href="' . esc_url( $reset ) . '"' . nexxi_kids_rel_nofollow_if_query( $reset ) . '>Thiết lập lại</a></div><div class="nexxi-mobile-filter-body space-y-space-lg" data-nexxi-mobile-filter-body>';
	$out .= nexxi_kids_filter_categories_tree();
	$out .= nexxi_kids_filter_checks( 'size', 'Size & Cân Nặng Bé', 'straighten' );

	$colors = nexxi_kids_attribute_terms( 'mau-sac' );
	if ( $colors ) {
		$chosen = nexxi_kids_chosen( 'mau-sac' );
		$out .= '<div class="space-y-space-sm pt-space-xs"><p class="font-headline-sm text-headline-sm text-primary flex items-center justify-between">Màu Sắc Kẹo Ngọt<span class="material-symbols-outlined text-[18px] text-outline">palette</span></p><div class="grid grid-cols-2 gap-space-xs pt-1">';
		foreach ( $colors as $t ) {
			$on = in_array( $t->slug, $chosen, true );
			$out .= '<a class="flex items-center gap-2 p-1.5 rounded-full ' . ( $on ? 'bg-secondary-fixed text-on-secondary-fixed font-bold' : 'bg-surface-container-low hover:bg-surface-container' ) . ' text-left transition-all" href="' . esc_url( nexxi_kids_toggle_link( 'mau-sac', $t->slug ) ) . '" rel="nofollow" aria-pressed="' . ( $on ? 'true' : 'false' ) . '"><span class="w-4 h-4 rounded-full shadow-sm shrink-0" style="background:' . esc_attr( Nexxi_Kids_Catalog::color_hex( $t ) ) . '"></span><span class="font-body-sm text-body-sm ' . ( $on ? '' : 'text-on-surface' ) . ' truncate">' . esc_html( $t->name ) . '</span></a>';
		}
		$out .= '</div></div>';
	}

	list( $lo, $hi ) = nexxi_kids_price_bounds();
	$max = isset( $state['max_price'] ) ? min( $hi, max( $lo, (int) $state['max_price'] ) ) : $hi;
	$out .= '<div class="space-y-space-sm pt-space-xs"><div class="flex items-center justify-between"><p class="font-headline-sm text-headline-sm text-primary">Khoảng Giá</p><span class="font-label-sm text-label-sm text-secondary font-bold" data-nexxi-price-label>' . esc_html( nexxi_kids_short_money( $lo ) . ' - ' . nexxi_kids_short_money( $max ) ) . ' đ</span></div><div class="space-y-2"><input class="w-full h-2 bg-surface-container rounded-lg appearance-none cursor-pointer accent-secondary-container" data-nexxi-price data-min="' . (int) $lo . '" max="' . (int) $hi . '" min="' . (int) $lo . '" step="10000" type="range" value="' . (int) $max . '" aria-label="Giá tối đa"><div class="flex items-center justify-between font-label-sm text-label-sm text-outline"><span>' . esc_html( number_format( $lo, 0, ',', '.' ) ) . 'đ</span><span>' . esc_html( number_format( $hi, 0, ',', '.' ) ) . 'đ</span></div></div></div></div></div>';

	$hotline = nexxi_kids_setting( 'nexxi_kids_hotline' );
	$hours   = nexxi_kids_setting( 'nexxi_kids_hours' );
	$chat    = nexxi_kids_setting( 'nexxi_kids_chat_url' );
	$chat    = $chat ? $chat : nexxi_kids_page_url( 'lien-he' );
	$badge_text = $hours ? 'Hỗ trợ ' . $hours : 'Tư vấn chọn size';
	$hotline_html = $hotline ? '<a class="mt-1 inline-flex items-center justify-center gap-1 w-full font-label-sm text-label-sm text-primary hover:text-secondary font-bold transition-colors" href="' . esc_url( nexxi_kids_tel( $hotline ) ) . '"><span class="material-symbols-outlined text-[15px] text-secondary">call</span>Hotline: ' . esc_html( $hotline ) . '</a>' : '';
	$out .= '<div class="relative bg-gradient-to-br from-secondary-fixed to-surface-container-lowest rounded-lg p-space-lg shadow-[0_8px_20px_rgba(253,106,73,0.12)] overflow-hidden"><div class="relative z-10 space-y-space-xs"><span class="inline-block bg-secondary text-on-secondary font-label-sm text-label-sm px-space-xs py-0.5 rounded-full">' . esc_html( $badge_text ) . '</span><p class="font-title-md text-title-md text-primary font-bold">Cần Tư Vấn Size Nhanh?</p><p class="font-body-sm text-body-sm text-on-surface-variant leading-relaxed">Mẹ lăn tăn bé trộm vía bụ bẫm hoặc chiều cao chuẩn? Nhắn Zalo cho NEXXI để được tư vấn ngay!</p><a class="mt-space-sm w-full bg-secondary-container hover:bg-secondary text-on-secondary font-label-md text-label-md py-space-xs rounded-full flex items-center justify-center gap-space-xs shadow-md transition-all hover:scale-[1.02] active:scale-[0.98]" href="' . esc_url( $chat ) . '" target="_blank" rel="noopener"><span class="material-symbols-outlined text-[18px]">forum</span> Nhắn Tin Zalo Tư Vấn</a>' . $hotline_html . '</div><div class="absolute -bottom-6 -right-6 w-24 h-24 rounded-full bg-surface-container-lowest/60 blur-xl"></div></div>';
	return $out;
}

/** Count bar + active filter chips. */
function nexxi_kids_shop_status( $shown, $total ) {
	$chips = array();
	$term  = nexxi_kids_current_shop_term();
	if ( $term instanceof WP_Term ) { $chips[] = array( nexxi_kids_shop_term_display_name( $term ), nexxi_kids_shop_link( array(), nexxi_kids_shop_url() ) ); }
	$state = nexxi_kids_shop_state();
	$groups = nexxi_kids_cat_groups();
	if ( ! empty( $state['cat_group'] ) && isset( $groups[ $state['cat_group'] ] ) ) {
		$chips[] = array( $groups[ $state['cat_group'] ]['label'], nexxi_kids_shop_link( array( 'cat_group' => null ), nexxi_kids_shop_url() ) );
	}
	if ( ! empty( $state['s'] ) ) { $chips[] = array( '“' . $state['s'] . '”', nexxi_kids_shop_link( array( 's' => null, 'post_type' => null ) ) ); }
	foreach ( array_keys( Nexxi_Kids_Catalog::attributes() ) as $slug ) {
		foreach ( nexxi_kids_chosen( $slug ) as $value ) {
			$t = get_term_by( 'slug', $value, wc_attribute_taxonomy_name( $slug ) );
			if ( $t ) { $chips[] = array( 'size' === $slug ? $t->name . ' (' . Nexxi_Kids_Catalog::size_weight( Nexxi_Kids_Catalog::size_number( $t->slug ) ) . ')' : $t->name, nexxi_kids_toggle_link( $slug, $value ) ); }
		}
	}
	if ( isset( $state['max_price'] ) ) { $chips[] = array( 'Đến ' . nexxi_kids_money( (int) $state['max_price'] ), nexxi_kids_shop_link( array( 'max_price' => null, 'min_price' => null ) ) ); }

	$out = '<div class="flex items-center gap-space-xs font-body-md text-body-md text-on-surface-variant"><span>Hiển thị</span><strong class="text-primary font-bold">' . (int) $shown . '</strong><span>trên tổng số</span><strong class="text-secondary font-bold">' . (int) $total . '</strong><span>mẫu xinh xắn</span></div><div class="flex items-center gap-space-xs flex-wrap">';
	if ( ! $chips ) {
		return $out . '<span class="font-label-sm text-label-sm text-outline">Đang xem:</span><span class="inline-flex items-center bg-secondary-fixed text-on-secondary-fixed font-label-sm text-label-sm px-space-sm py-1 rounded-full">Tất cả sản phẩm</span></div>';
	}
	$out .= '<span class="font-label-sm text-label-sm text-outline">Đang chọn:</span>';
	foreach ( $chips as $chip ) {
		$out .= '<span class="inline-flex items-center gap-1 bg-secondary-fixed text-on-secondary-fixed font-label-sm text-label-sm px-space-sm py-1 rounded-full">' . esc_html( $chip[0] ) . ' <a class="hover:text-secondary flex items-center" href="' . esc_url( $chip[1] ) . '"' . nexxi_kids_rel_nofollow_if_query( $chip[1] ) . ' aria-label="Bỏ lọc ' . esc_attr( $chip[0] ) . '"><span class="material-symbols-outlined text-[14px]">close</span></a></span>';
	}
	return $out . '<a class="font-label-sm text-label-sm text-outline hover:text-secondary underline ml-1" href="' . esc_url( nexxi_kids_shop_url() ) . '">Xóa tất cả</a></div>';
}

/** Stitch pagination (page window with ellipsis + next button). */
function nexxi_kids_pagination() {
	global $wp_query;
	$pages = max( 1, (int) $wp_query->max_num_pages );
	$page = max( 1, (int) get_query_var( 'paged' ) );
	$active = 'w-10 h-10 rounded-full bg-secondary-container text-on-secondary font-label-md text-label-md flex items-center justify-center shadow-[0_4px_12px_rgba(253,106,73,0.35)] font-bold';
	$idle = 'w-10 h-10 rounded-full bg-surface-container-lowest text-on-surface hover:bg-surface-container font-label-md text-label-md flex items-center justify-center shadow-sm transition-colors';
	$out = '<nav data-nx="shop-pagination" aria-label="Pagination" class="pt-space-xl flex flex-col sm:flex-row items-center justify-between gap-space-md"><div class="font-body-sm text-body-sm text-outline">Hiển thị trang ' . $page . ' trong ' . $pages . ' trang danh mục</div>';
	if ( $pages <= 1 ) { return $out . '</nav>'; }
	$out .= '<div class="flex items-center gap-space-xs">';
	if ( $page > 1 ) {
		$prev_url = get_pagenum_link( $page - 1 );
		$out .= '<a class="px-space-md h-10 rounded-full bg-surface-container-lowest hover:bg-surface-container text-primary font-label-md text-label-md flex items-center gap-1 shadow-sm transition-colors" href="' . esc_url( $prev_url ) . '"' . nexxi_kids_rel_nofollow_if_query( $prev_url ) . '><span class="material-symbols-outlined text-[18px]">arrow_back</span><span>Trang Trước</span></a>';
	}
	$last = 0;
	for ( $i = 1; $i <= $pages; $i++ ) {
		if ( 1 !== $i && $pages !== $i && abs( $i - $page ) > 1 ) { continue; }
		if ( $last && $i - $last > 1 ) { $out .= '<span class="px-1 text-outline font-bold">...</span>'; }
		$p_url = get_pagenum_link( $i );
		$out .= $i === $page ? '<span class="' . esc_attr( $active ) . '" aria-current="page">' . $i . '</span>' : '<a class="' . esc_attr( $idle ) . '" href="' . esc_url( $p_url ) . '"' . nexxi_kids_rel_nofollow_if_query( $p_url ) . '>' . $i . '</a>';
		$last = $i;
	}
	if ( $page < $pages ) {
		$next_url = get_pagenum_link( $page + 1 );
		$out .= '<a class="px-space-md h-10 rounded-full bg-surface-container-lowest hover:bg-surface-container text-primary font-label-md text-label-md flex items-center gap-1 shadow-sm transition-colors" href="' . esc_url( $next_url ) . '"' . nexxi_kids_rel_nofollow_if_query( $next_url ) . '><span>Tiếp Theo</span><span class="material-symbols-outlined text-[18px]">arrow_forward</span></a>';
	}
	return $out . '</div></nav>';
}

/** Flash Sale screen: live sale products, category chips, campaign stats. */
function nexxi_kids_stitch_flash( $html ) {
	$html          = nexxi_dom_remove( $html, 'data-nxr="flash-steps"' );
	$html          = nexxi_dom_remove( $html, 'data-nxr="flash-notify"' );
	$products      = array_values( nexxi_kids_loop_products() );
	$initial_limit = 10; // 2 rows × 5 products per row
	$total_count   = count( $products );
	$cards         = '';
	foreach ( $products as $idx => $product ) {
		$item_cls = 'nexxi-flash-grid-item' . ( $idx >= $initial_limit ? ' is-hidden' : '' );
		$cards   .= '<div class="' . esc_attr( $item_cls ) . '" data-nexxi-flash-item="' . (int) $idx . '">' . nexxi_kids_card_flash_page( $product ) . '</div>';
	}
	$html = nexxi_dom_set_attr( $html, 'nx:flash-grid', 'class', 'nexxi-flash-page-grid grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-space-md relative' );
	$html = nexxi_dom_set_inner( $html, 'nx:flash-grid', $cards ? $cards : nexxi_kids_empty_state( 'Khung giờ này đã hết deal', 'Mẹ quay lại khung giờ sau hoặc xem các mẫu mới nhé.', 'Xem tất cả sản phẩm', nexxi_kids_shop_url() ) );

	// Category chips limited to categories that currently have Flash Sale products.
	$sale_products = nexxi_kids_flash_sale_parent_ids();
	$current = function_exists( 'is_product_category' ) && is_product_category() ? get_queried_object_id() : 0;
	$active = 'filter-btn active bg-primary text-on-primary px-space-md py-2 rounded-full transition-all shadow-sm flex items-center gap-1.5';
	$idle = 'filter-btn bg-surface-container hover:bg-surface-container-high text-on-surface-variant px-space-md py-2 rounded-full transition-all flex items-center gap-1';
	$chips = '<a class="' . esc_attr( $current ? $idle : $active ) . '" href="' . esc_url( nexxi_kids_flash_url() ) . '" rel="nofollow"><span>Tất Cả Deal Hot</span><span class="text-xs bg-secondary-container text-on-secondary px-1.5 py-0.5 rounded-full font-bold">' . count( $sale_products ) . '</span></a>';
	$cats = $sale_products ? wp_get_object_terms( $sale_products, 'product_cat' ) : array();
	$seen = array();
	foreach ( is_wp_error( $cats ) ? array() : $cats as $cat ) {
		if ( isset( $seen[ $cat->term_id ] ) ) { continue; }
		$seen[ $cat->term_id ] = true;
		$chips .= '<a class="' . esc_attr( $current === $cat->term_id ? $active : $idle ) . '" href="' . esc_url( add_query_arg( 'on_sale', '1', get_term_link( $cat ) ) ) . '" rel="nofollow"><span>' . esc_html( $cat->name ) . '</span></a>';
	}
	$html = nexxi_dom_set_inner( $html, 'nx:flash-filters', $chips );

	// Live campaign stats.
	$sold = 0; $left = 0;
	foreach ( $sale_products as $id ) {
		$product = wc_get_product( $id );
		if ( ! $product ) { continue; }
		$sold += (int) $product->get_total_sales();
		$left += (int) Nexxi_Kids_Catalog::stock_left( $product );
	}
	$percent = ( $sold + $left ) > 0 ? (int) round( $sold / ( $sold + $left ) * 100 ) : 0;
	$html = nexxi_dom_set_inner( $html, 'nx:flash-claimed', '<span class="material-symbols-outlined text-[16px] text-secondary">local_mall</span> Đã chốt thành công: ' . esc_html( number_format( $sold, 0, ',', '.' ) . ' / ' . number_format( $sold + $left, 0, ',', '.' ) ) . ' món' );
	$html = nexxi_dom_set_inner( $html, 'nx:flash-claimed-percent', $percent . '% Suất Ưu Đãi' );
	$html = nexxi_dom_set_attr( $html, 'nx:flash-claimed-bar', 'style', 'width: ' . $percent . '%' );
	$html = nexxi_dom_set_inner( $html, 'nx:flash-ticker', '<span class="inline-block w-2 h-2 rounded-full bg-secondary-container animate-ping"></span><span class="font-label-sm text-label-sm">' . count( $sale_products ) . ' mẫu ưu đãi đang mở bán</span>' );
	$flash_ts = nexxi_kids_flash_end();
	if ( $flash_ts > time() ) {
		$end = new DateTimeImmutable( '@' . $flash_ts );
		$html = nexxi_dom_set_inner( $html, 'nx:flash-slot', 'Kết thúc lúc ' . esc_html( $end->setTimezone( wp_timezone() )->format( 'H:i - d/m' ) ) );
	} else {
		$html = nexxi_dom_set_inner( $html, 'nx:flash-slot', 'Chưa mở khung giờ Flash Sale' );
	}

	// Interactive Show More / Collapse button with upward fade mask (no page reload).
	$remaining = max( 0, $total_count - $initial_limit );
	if ( $remaining > 0 ) {
		$more_html = '<div class="nexxi-flash-more-wrap has-more" data-nexxi-flash-more-wrap data-initial="' . (int) $initial_limit . '" data-step="10" data-total="' . (int) $total_count . '">'
			. '<div class="nexxi-flash-fade-mask" data-nexxi-flash-mask aria-hidden="true"></div>'
			. '<button type="button" class="nexxi-flash-toggle-btn is-more" data-nexxi-flash-toggle>'
			. '<span class="nexxi-flash-toggle-btn__sparkle" aria-hidden="true">✨</span>'
			. '<span class="nexxi-flash-toggle-btn__text" data-nexxi-flash-label>Xem Thêm ' . (int) $remaining . ' Deal Săn Giờ Vàng Đang Mở</span>'
			. '<span class="nexxi-flash-toggle-btn__badge"><span class="material-symbols-outlined" data-nexxi-flash-icon>keyboard_double_arrow_down</span></span>'
			. '</button>'
			. '</div>';
		$html = nexxi_dom_set_outer( $html, 'nx:flash-more', $more_html );
	} else {
		$html = nexxi_dom_remove( $html, 'nx:flash-more' );
	}

	// Sort select keeps the Stitch labels but uses WooCommerce ordering.
	$select = nexxi_dom_locate( $html, '<select' );
	if ( $select && $select['start'] > strpos( $html, 'data-nx="flash-filters"' ) ) {
		$replacement = nexxi_kids_sort_select( 'bg-surface-container-low text-primary font-bold px-space-md py-2 rounded-full outline-none focus:bg-surface-container cursor-pointer transition-colors border-none text-label-sm', array( 'popularity' => '🔥 Được nhiều mẹ chọn hôm nay', 'price' => '💰 Giá từ thấp đến cao', 'price-desc' => '💎 Giá từ cao đến thấp', 'date' => '✨ Deal mới lên kệ' ) );
		$html = substr( $html, 0, $select['start'] ) . $replacement . substr( $html, $select['end'] );
	}
	return $html;
}
