<?php
/** Product screen: Stitch product layout rendered from the live WooCommerce product. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function nexxi_kids_current_product() {
	return function_exists( 'wc_get_product' ) ? wc_get_product( get_queried_object_id() ) : null;
}

/** Product + variation data for stitch-interactions.js. */
function nexxi_kids_product_config( WC_Product $product ) {
	nexxi_kids_normalize_variable_sale( $product );
	$prog     = nexxi_kids_get_program_sale( $product, 'combined' );
	$sizes    = array();
	foreach ( Nexxi_Kids_Catalog::product_terms( $product, 'size' ) as $term ) {
		$n = Nexxi_Kids_Catalog::size_number( $term->slug );
		$sizes[] = array( 'slug' => $term->slug, 'name' => $term->name, 'number' => $n, 'weight' => Nexxi_Kids_Catalog::size_weight( $n ) );
	}
	$colors = array();
	foreach ( Nexxi_Kids_Catalog::product_terms( $product, 'mau-sac' ) as $term ) {
		$colors[] = array( 'slug' => $term->slug, 'name' => $term->name, 'hex' => Nexxi_Kids_Catalog::color_hex( $term ) );
	}
	$image = wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_single' );
	$raw_vars = Nexxi_Kids_Catalog::variation_payload( $product );

	// Filter out POS junk leftover variations ("ALE", "QLE", size ".") only when real non-junk variations exist.
	$has_non_junk = false;
	foreach ( $raw_vars as $rv ) {
		$rv_sku   = ! empty( $rv['id'] ) ? (string) get_post_meta( (int) $rv['id'], '_sku', true ) : '';
		$rv_color = (string) ( $rv['color'] ?? '' );
		$rv_size  = (string) ( $rv['size'] ?? '' );
		if ( ! function_exists( 'nexxi_kids_is_junk_variation' ) || ! nexxi_kids_is_junk_variation( $rv_color, $rv_size, $rv_sku, true ) ) {
			$has_non_junk = true;
			break;
		}
	}

	$vars             = array();
	$color_img_lookup = array();
	foreach ( $raw_vars as $v ) {
		$v_sku   = ! empty( $v['id'] ) ? (string) get_post_meta( (int) $v['id'], '_sku', true ) : '';
		$v_color = (string) ( $v['color'] ?? '' );
		$v_size  = (string) ( $v['size'] ?? '' );
		if ( function_exists( 'nexxi_kids_is_junk_variation' ) && nexxi_kids_is_junk_variation( $v_color, $v_size, $v_sku, $has_non_junk ) ) {
			continue;
		}
		$vr           = isset( $v['regular'] ) && (float) $v['regular'] > 0 ? (float) $v['regular'] : (float) $prog['regular'];
		$v['regular'] = $vr;
		$v['price']   = ! empty( $prog['on_sale'] ) ? nexxi_kids_calc_combined_variation_price( $vr, $prog ) : $vr;
		$vid_thumb    = (int) get_post_meta( $v['id'], '_thumbnail_id', true );
		if ( $vid_thumb > 0 ) {
			$full_url = wp_get_attachment_image_url( $vid_thumb, 'woocommerce_single' );
			if ( $full_url ) {
				$v['image'] = $full_url;
			}
		}
		if ( ! empty( $v['color'] ) && ! empty( $v['image'] ) && ! isset( $color_img_lookup[ $v['color'] ] ) ) {
			$color_img_lookup[ $v['color'] ] = $v['image'];
		}
		$vars[] = $v;
	}

	$class_map = get_post_meta( $product->get_id(), '_nexxi_class_image_map', true );
	if ( is_array( $class_map ) ) {
		foreach ( $class_map as $ckey => $cinfo ) {
			$c_url = '';
			if ( ! empty( $cinfo['att_id'] ) ) {
				$c_url = wp_get_attachment_image_url( (int) $cinfo['att_id'], 'woocommerce_single' );
			}
			if ( ! $c_url && ! empty( $cinfo['url'] ) ) {
				$c_url = $cinfo['url'];
			}
			if ( $c_url ) {
				$color_img_lookup[ $ckey ] = $c_url;
			}
		}
	}

	$attributes     = Nexxi_Kids_Catalog::variation_attributes( $product );
	$has_color_attr = false;
	foreach ( $attributes as &$attr ) {
		// Remove junk size/color options ("ALE", "QLE", ".") when valid options exist.
		$clean_opts = array();
		foreach ( $attr['options'] as $opt ) {
			$opt_name = (string) ( $opt['name'] ?? '' );
			if ( 'size' === $attr['role'] && function_exists( 'nexxi_kids_is_junk_size_label' ) && nexxi_kids_is_junk_size_label( $opt_name ) ) {
				continue;
			}
			if ( 'color' === $attr['role'] && $has_non_junk && function_exists( 'nexxi_kids_is_junk_variation' ) && nexxi_kids_is_junk_variation( $opt_name, '', '', true ) ) {
				continue;
			}
			$clean_opts[] = $opt;
		}
		if ( ! empty( $clean_opts ) ) {
			$attr['options'] = $clean_opts;
		}
		if ( 'color' === $attr['role'] ) {
			$has_color_attr = true;
			foreach ( $attr['options'] as &$opt ) {
				$raw_name            = (string) $opt['name'];
				$opt['raw_name']     = $raw_name;
				$opt['display_name'] = function_exists( 'nexxi_kids_normalize_color_vi' ) ? nexxi_kids_normalize_color_vi( $raw_name ) : $raw_name;
				$norm_k = class_exists( 'Nexxi_Pancake_Sync_Manager' ) ? Nexxi_Pancake_Sync_Manager::normalize_class_key( $raw_name ) : sanitize_title( remove_accents( $raw_name ) );
				if ( isset( $color_img_lookup[ $opt['value'] ] ) ) {
					$opt['image'] = $color_img_lookup[ $opt['value'] ];
				} elseif ( isset( $color_img_lookup[ $norm_k ] ) ) {
					$opt['image'] = $color_img_lookup[ $norm_k ];
				}
			}
			unset( $opt );
		}
	}
	unset( $attr );

	if ( ! $has_color_attr && is_array( $class_map ) && count( $class_map ) >= 1 ) {
		$pancake_color_opts = array();
		foreach ( $class_map as $ckey => $cinfo ) {
			$c_url = isset( $color_img_lookup[ $ckey ] ) ? $color_img_lookup[ $ckey ] : ( $cinfo['url'] ?? '' );
			$lbl   = ! empty( $cinfo['label'] ) ? $cinfo['label'] : strtoupper( $ckey );
			if ( $has_non_junk && function_exists( 'nexxi_kids_is_junk_variation' ) && nexxi_kids_is_junk_variation( $lbl, '', '', true ) ) {
				continue;
			}
			$disp  = function_exists( 'nexxi_kids_normalize_color_vi' ) ? nexxi_kids_normalize_color_vi( $lbl ) : $lbl;
			$pancake_color_opts[] = array(
				'value'        => $ckey,
				'name'         => $lbl,
				'raw_name'     => $lbl,
				'display_name' => $disp,
				'term_id'      => 0,
				'hex'          => class_exists( 'Nexxi_Kids_Catalog' ) ? Nexxi_Kids_Catalog::color_guess( $lbl ) : '#e4e2de',
				'image'        => $c_url,
			);
		}
		if ( ! empty( $pancake_color_opts ) ) {
			array_unshift(
				$attributes,
				array(
					'key'      => 'nexxi_color',
					'label'    => 'Màu sắc',
					'role'     => 'color',
					'taxonomy' => false,
					'options'  => $pancake_color_opts,
				)
			);
		}
	}

	// Recompute clean min/max prices from filtered variations so junk rows cannot drag floor price down.
	$clean_min_sale = (float) $prog['sale'];
	$clean_max_sale = ! empty( $prog['max_sale'] ) ? (float) $prog['max_sale'] : $clean_min_sale;
	$clean_min_reg  = (float) $prog['regular'];
	$clean_max_reg  = ! empty( $prog['max_regular'] ) ? (float) $prog['max_regular'] : $clean_min_reg;
	if ( ! empty( $vars ) ) {
		$v_prices = array_values( array_filter( array_map( static function ( $row ) { return (float) ( $row['price'] ?? 0 ); }, $vars ) ) );
		$v_regs   = array_values( array_filter( array_map( static function ( $row ) { return (float) ( $row['regular'] ?? 0 ); }, $vars ) ) );
		if ( ! empty( $v_prices ) ) {
			$clean_min_sale = min( $v_prices );
			$clean_max_sale = max( $v_prices );
		}
		if ( ! empty( $v_regs ) ) {
			$clean_min_reg = min( $v_regs );
			$clean_max_reg = max( $v_regs );
		}
	}

	return array(
		'id'          => $product->get_id(),
		'type'        => $product->get_type(),
		'name'        => $product->get_name(),
		'url'         => $product->get_permalink(),
		'image'       => $image ? $image : wc_placeholder_img_src( 'full' ),
		'sizes'       => $product->is_type( 'variable' ) ? $sizes : array(),
		'colors'      => $product->is_type( 'variable' ) ? $colors : array(),
		'variations'  => $vars,
		'price'       => $clean_min_sale,
		'maxPrice'    => $clean_max_sale,
		'regular'     => $clean_min_reg,
		'maxRegular'  => $clean_max_reg,
		'inStock'     => $product->is_in_stock(),
		'max'         => $product->get_max_purchase_quantity(),
		'attributes'  => $attributes,
	);
}

/** "MÀU SẮC" / "mau sac" → "Màu sắc" for selector headings. */
function nexxi_kids_attr_label( $label ) {
	$label = trim( (string) $label );
	if ( $label === mb_strtoupper( $label ) || $label === mb_strtolower( $label ) ) {
		$label = mb_strtolower( $label );
		$label = mb_strtoupper( mb_substr( $label, 0, 1 ) ) . mb_substr( $label, 1 );
	}
	return $label;
}

function nexxi_kids_stitch_product( $html ) {
	$product = nexxi_kids_current_product();
	if ( ! $product ) { return $html; }
	$gallery_inner = nexxi_dom_get_inner( $html, 'nx:pdp-gallery' );
	$panel_inner = nexxi_dom_get_inner( $html, 'nx:pdp-panel' );

	$html = nexxi_dom_set_inner( $html, 'nx:pdp-meta', nexxi_kids_pdp_meta( $product ) );
	$html = nexxi_dom_set_inner( $html, 'nx:pdp-gallery', nexxi_kids_pdp_gallery( $product, nexxi_kids_tail_from( $gallery_inner, '<!-- Micro Feature Cards' ) ) );
	$html = nexxi_dom_set_inner( $html, 'nx:pdp-panel', nexxi_kids_pdp_panel( $product, nexxi_kids_tail_from( $panel_inner, '<!-- Boutique Service Commitments' ) ) );
	$html = nexxi_dom_set_inner( $html, 'nx:pdp-tabs', nexxi_kids_pdp_tabs( $product ) );
	$related = nexxi_kids_pdp_related( $product );
	$html = $related ? nexxi_dom_set_inner( $html, 'nx:pdp-related', $related ) : nexxi_dom_set_outer( $html, 'nx:pdp-related', '' );
	return nexxi_dom_remove( $html, 'nx:pdp-script' );
}

/** Keep a static Stitch block (from a comment marker to the end of the container). */
function nexxi_kids_tail_from( $inner, $marker ) {
	$pos = strpos( $inner, $marker );
	return false === $pos ? '' : substr( $inner, $pos );
}

function nexxi_kids_stars( $rating, $size = 18 ) {
	$out = '';
	for ( $i = 1; $i <= 5; $i++ ) {
		$fill = $rating >= $i - 0.25 ? 1 : 0;
		$out .= '<span class="material-symbols-outlined text-[' . (int) $size . 'px]" style="font-variation-settings: \'FILL\' ' . $fill . ';">' . ( $fill || $rating < $i - 0.75 ? 'star' : 'star_half' ) . '</span>';
	}
	return $out;
}

function nexxi_kids_pdp_meta( WC_Product $product ) {
	$cat = nexxi_kids_product_category( $product );
	$fmt = static function ( $name ) {
		return function_exists( 'nexxi_seo_format_term_name' ) ? nexxi_seo_format_term_name( (string) $name ) : (string) $name;
	};
	$crumbs = '<a class="min-h-[24px] inline-flex items-center gap-1 hover:text-secondary transition-colors" href="' . esc_url( home_url( '/' ) ) . '"><span class="material-symbols-outlined text-[16px]">home</span> Trang Chủ</a><span class="opacity-50">/</span><a class="min-h-[24px] inline-flex items-center hover:text-secondary transition-colors" href="' . esc_url( nexxi_kids_shop_url() ) . '">Cửa Hàng</a><span class="opacity-50">/</span>';
	if ( $cat ) {
		if ( $cat->parent ) {
			$parent = get_term( $cat->parent, 'product_cat' );
			if ( $parent && ! is_wp_error( $parent ) ) { $crumbs .= '<a class="min-h-[24px] inline-flex items-center hover:text-secondary transition-colors" href="' . esc_url( get_term_link( $parent ) ) . '">' . esc_html( $fmt( $parent->name ) ) . '</a><span class="opacity-50">/</span>'; }
		}
		$crumbs .= '<a class="min-h-[24px] inline-flex items-center hover:text-secondary transition-colors" href="' . esc_url( get_term_link( $cat ) ) . '">' . esc_html( $fmt( $cat->name ) ) . '</a><span class="opacity-50">/</span>';
	}
	$pdp_clean_name = function_exists( 'nexxi_seo_clean_product_title' ) ? nexxi_seo_clean_product_title( $product->get_name() ) : $product->get_name();
	$crumbs .= '<span class="text-primary font-bold line-clamp-1">' . esc_html( $pdp_clean_name ) . '</span>';
	$meta = array();
	if ( $product->get_total_sales() >= 10 ) { $meta[] = '<span class="flex items-center gap-1 text-secondary font-bold"><span class="material-symbols-outlined text-[16px]">local_fire_department</span> Mẫu bán chạy</span>'; }
	if ( $product->get_sku() ) { $meta[] = '<span>Mã SKU: ' . esc_html( $product->get_sku() ) . '</span>'; }
	return '<div class="flex flex-wrap items-center justify-between gap-space-sm text-outline font-label-md text-label-md"><nav aria-label="Breadcrumb" class="flex items-center flex-wrap gap-space-xs text-on-surface-variant">' . $crumbs . '</nav><div class="hidden sm:flex items-center gap-space-md text-body-sm font-body-sm text-outline">' . implode( '<span>•</span>', $meta ) . '</div></div>';
}

function nexxi_kids_pdp_gallery( WC_Product $product, $features ) {
	$extra_ids = array();
	if ( $product->is_type( 'variable' ) ) {
		foreach ( $product->get_children() as $child_id ) {
			$v_tid = (int) get_post_meta( $child_id, '_thumbnail_id', true );
			if ( $v_tid > 0 ) {
				$extra_ids[] = $v_tid;
			}
		}
	}
	$class_map = get_post_meta( $product->get_id(), '_nexxi_class_image_map', true );
	if ( is_array( $class_map ) ) {
		foreach ( $class_map as $cinfo ) {
			if ( ! empty( $cinfo['att_id'] ) ) {
				$extra_ids[] = (int) $cinfo['att_id'];
			}
		}
	}
	$ids = array_values( array_unique( array_filter( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids(), $extra_ids ) ) ) );
	// Ảnh chính hiển thị ~600px: dùng cỡ woocommerce_single (760px); nút phóng to vẫn mở ảnh gốc.
	$main        = $ids ? wp_get_attachment_image_url( $ids[0], 'woocommerce_single' ) : wc_placeholder_img_src( 'woocommerce_single' );
	$main_full   = $ids ? wp_get_attachment_image_url( $ids[0], 'full' ) : $main;
	$main_srcset = $ids ? (string) wp_get_attachment_image_srcset( $ids[0], 'woocommerce_single' ) : '';
	$clean_prod_name = function_exists( 'nexxi_seo_clean_product_title' ) ? nexxi_seo_clean_product_title( $product->get_name() ) : $product->get_name();
	$materials = nexxi_kids_product_attr_names( $product, 'chat-lieu' );
	$prog = nexxi_kids_get_program_sale( $product, 'combined' );
	$discount = $prog['pct'];
	ob_start(); ?>
<div class="nexxi-pdp-main-media relative w-full aspect-square bg-surface-container-low rounded-xl overflow-hidden shadow-[0_8px_24px_-4px_rgba(27,42,89,0.06)] group">
<img class="w-full h-full object-cover transition-all duration-700 group-hover:scale-105" id="mainProductImg" src="<?php echo esc_url( $main ); ?>"<?php echo '' !== $main_srcset ? ' srcset="' . esc_attr( $main_srcset ) . '" sizes="(max-width: 1024px) 100vw, 48vw"' : ''; ?> alt="<?php echo esc_attr( $clean_prod_name ); ?>" width="760" height="760" loading="eager" fetchpriority="high" decoding="async" data-no-lazy="1">
<div class="absolute top-space-md left-space-md flex flex-col gap-space-xs items-start pointer-events-none">
<?php if ( $materials ) : ?><span class="bg-surface-container-lowest/90 backdrop-blur-md text-primary font-label-sm text-label-sm px-space-md py-space-xs rounded-full shadow-sm flex items-center gap-1.5 transform -rotate-2"><span class="material-symbols-outlined text-secondary text-[16px]">eco</span><?php echo esc_html( implode( ' · ', $materials ) ); ?></span><?php endif; ?>
<span class="bg-secondary text-on-secondary font-label-sm text-label-sm font-bold px-2.5 py-1 rounded-full shadow-sm -rotate-3 inline-block<?php echo $discount ? '' : ' hidden'; ?>" data-nexxi-gallery-discount>-<?php echo (int) $discount; ?>%</span>
</div>
<div class="absolute top-space-md right-space-md flex flex-col gap-space-xs">
<button class="w-10 h-10 rounded-full bg-surface-container-lowest/90 backdrop-blur-md text-secondary hover:bg-secondary hover:text-on-secondary transition-all flex items-center justify-center shadow-md" <?php echo nexxi_kids_wishlist_attrs( $product->get_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><span class="material-symbols-outlined text-[20px]">favorite_border</span></button>
<a class="w-10 h-10 rounded-full bg-surface-container-lowest/90 backdrop-blur-md text-primary hover:bg-primary hover:text-on-primary transition-all flex items-center justify-center shadow-md" href="<?php echo esc_url( $main_full ); ?>" target="_blank" rel="noopener" data-nexxi-zoom aria-label="Phóng to ảnh"><span class="material-symbols-outlined text-[20px]">zoom_in</span></a>
</div>
<div class="absolute bottom-space-md left-space-md right-space-md flex items-center justify-between bg-surface-container-lowest/80 backdrop-blur-md px-space-md py-space-xs rounded-full text-on-surface-variant font-label-sm text-label-sm"><span class="flex items-center gap-1"><span class="material-symbols-outlined text-[16px] text-secondary">check_circle</span> Hình ảnh sản phẩm thực tế từ NEXXI</span><span class="text-outline"><?php echo count( $ids ) > 1 ? esc_html( count( $ids ) . ' ảnh' ) : 'Chạm để phóng to'; ?></span></div>
</div>
<?php if ( count( $ids ) > 1 ) : ?>
<div class="nexxi-thumb-carousel relative flex items-center" data-nexxi-thumb-carousel>
<button class="nexxi-thumb-arrow nexxi-thumb-arrow--prev" type="button" data-nexxi-thumb-nav="-1" aria-label="Xem các ảnh trước">
	<span class="material-symbols-outlined text-[20px]">chevron_left</span>
</button>
<div class="nexxi-thumb-track" data-nexxi-thumb-track>
<?php foreach ( $ids as $index => $id ) :
	$caption   = wp_get_attachment_caption( $id );
	$thumb_alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	if ( '' !== $thumb_alt && function_exists( 'nexxi_seo_clean_product_title' ) ) {
		$thumb_alt = nexxi_seo_clean_product_title( $thumb_alt );
	}
	if ( '' === $thumb_alt || preg_match( '/^[a-f0-9_-]{8,}(?:\.[a-z0-9]+)?$/i', $thumb_alt ) ) {
		$thumb_alt = $clean_prod_name . ' - Ảnh chi tiết ' . ( (int) $index + 1 );
	}
	?>
<button class="thumbnail-btn nexxi-thumb-item relative aspect-square rounded-2xl overflow-hidden bg-surface-container <?php echo 0 === $index ? 'ring-2 ring-secondary-container' : 'opacity-70 hover:opacity-100'; ?> transition-all shadow-sm" type="button" data-nexxi-thumb="<?php echo esc_url( wp_get_attachment_image_url( $id, 'woocommerce_single' ) ); ?>" data-nexxi-full="<?php echo esc_url( wp_get_attachment_image_url( $id, 'full' ) ); ?>" data-nexxi-thumb-index="<?php echo (int) $index; ?>" aria-label="Xem ảnh <?php echo (int) $index + 1; ?>">
<img class="w-full h-full object-cover" src="<?php echo esc_url( wp_get_attachment_image_url( $id, 'woocommerce_thumbnail' ) ); ?>" alt="<?php echo esc_attr( $thumb_alt ); ?>" width="480" height="480" loading="lazy" decoding="async">
<?php if ( $caption ) : ?><span class="absolute bottom-1 inset-x-1 text-center bg-surface-container-lowest/90 rounded text-[10px] font-label-sm text-primary py-0.5 line-clamp-1"><?php echo esc_html( $caption ); ?></span><?php endif; ?>
</button>
<?php endforeach; ?>
</div>
<button class="nexxi-thumb-arrow nexxi-thumb-arrow--next" type="button" data-nexxi-thumb-nav="1" aria-label="Xem các ảnh tiếp theo">
	<span class="material-symbols-outlined text-[20px]">chevron_right</span>
</button>
</div>
<?php endif; ?>
	<?php
	return ob_get_clean() . $features;
}

function nexxi_kids_pdp_panel( WC_Product $product, $services ) {
	$config = nexxi_kids_product_config( $product );
	$cat = nexxi_kids_product_category( $product );
	$left = Nexxi_Kids_Catalog::stock_left( $product );
	$prog = nexxi_kids_get_program_sale( $product, 'combined' );
	$fs_prog = nexxi_kids_get_program_sale( $product, 'flash_admin' );
	$discount = $prog['pct'];
	$on_sale = $prog['on_sale'];
	$reviews = (int) $product->get_review_count();
	$rating = (float) $product->get_average_rating();
	$sold = (int) $product->get_total_sales();
	if ( ! $product->is_in_stock() ) {
		$stock = 'Tạm hết hàng';
	} elseif ( null !== $left && $left <= 10 ) {
		$stock = 'Chỉ còn ' . $left . ' chiếc';
	} else {
		$stock = 'Còn hàng – giao ngay';
	}
	$disp_sale_min = ! empty( $config['price'] ) ? (float) $config['price'] : (float) $prog['sale'];
	$disp_sale_max = ! empty( $config['maxPrice'] ) ? (float) $config['maxPrice'] : ( ! empty( $prog['max_sale'] ) ? (float) $prog['max_sale'] : $disp_sale_min );
	$disp_reg_min  = ! empty( $config['regular'] ) ? (float) $config['regular'] : (float) $prog['regular'];
	$disp_reg_max  = ! empty( $config['maxRegular'] ) ? (float) $config['maxRegular'] : ( ! empty( $prog['max_regular'] ) ? (float) $prog['max_regular'] : $disp_reg_min );
	$price = ( round( $disp_sale_max ) > round( $disp_sale_min ) )
		? nexxi_kids_money( $disp_sale_min ) . ' – ' . nexxi_kids_money( $disp_sale_max )
		: nexxi_kids_money( $disp_sale_min );
	$reg_display = ( round( $disp_reg_max ) > round( $disp_reg_min ) )
		? nexxi_kids_money( $disp_reg_min ) . ' – ' . nexxi_kids_money( $disp_reg_max )
		: nexxi_kids_money( $disp_reg_min );
	$advisor_title = 'Nhập cân nặng &amp; chiều cao để mẹ an tâm vừa vặn';
	$zalo_url      = nexxi_kids_setting( 'nexxi_kids_chat_url' );
	$zalo_url      = $zalo_url ? $zalo_url : 'https://zalo.me/0942958091';
	ob_start(); ?>
<div class="space-y-space-xs">
<div class="flex items-center gap-space-xs flex-wrap">
<?php if ( $cat ) : ?><span class="bg-secondary-fixed text-on-secondary-fixed font-label-sm text-label-sm px-space-sm py-0.5 rounded-full uppercase tracking-wider"><?php echo esc_html( function_exists( 'nexxi_seo_format_term_name' ) ? nexxi_seo_format_term_name( $cat->name ) : $cat->name ); ?></span><?php endif; ?>
<span class="bg-tertiary-fixed text-on-tertiary-fixed font-label-sm text-label-sm px-space-sm py-0.5 rounded-full flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-secondary-container animate-pulse"></span><span data-nexxi-stock><?php echo esc_html( $stock ); ?></span></span>
</div>
<h1 class="font-headline-lg text-headline-lg text-primary tracking-tight leading-snug"><?php echo esc_html( function_exists( 'nexxi_seo_clean_product_title' ) ? nexxi_seo_clean_product_title( $product->get_name() ) : $product->get_name() ); ?></h1>
<div class="flex items-center flex-wrap gap-space-sm pt-space-xs">
<?php if ( $reviews ) : ?><div class="flex items-center text-amber-500"><?php echo nexxi_kids_stars( $rating ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="ml-1 text-primary font-bold font-label-md text-label-md"><?php echo esc_html( number_format( $rating, 1 ) ); ?></span></div><span class="text-outline-variant">•</span>
<a class="font-label-md text-label-md text-secondary hover:underline" href="#danh-gia-tab" data-nexxi-tab-link="reviews"><?php echo (int) $reviews; ?> Đánh giá từ các mẹ</a>
<?php else : ?><a class="font-label-md text-label-md text-secondary hover:underline" href="#danh-gia-tab" data-nexxi-tab-link="reviews">Chưa có đánh giá – mẹ là người đầu tiên nhé!</a><?php endif; ?>
<?php if ( $sold ) : ?><span class="text-outline-variant">•</span><span class="font-body-sm text-body-sm text-outline"><?php echo esc_html( nexxi_kids_compact_number( $sold ) ); ?> Đã rước về tủ bé</span><?php endif; ?>
</div>
<?php if ( $product->get_short_description() ) : ?><div class="font-body-md text-body-md text-on-surface-variant pt-space-xs"><?php echo wp_kses_post( wpautop( $product->get_short_description() ) ); ?></div><?php endif; ?>
</div>
<div class="bg-surface-container-low rounded-lg p-space-md flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm">
<div>
<div class="flex items-baseline gap-space-xs flex-wrap">
<span class="font-display-lg text-display-lg text-secondary font-bold leading-none" data-nexxi-price><?php echo esc_html( $price ); ?></span>
<span class="font-body-md text-body-md text-outline line-through<?php echo $on_sale ? '' : ' hidden'; ?>" data-nexxi-regular><?php echo esc_html( $reg_display ); ?></span>
<span class="bg-secondary-container text-on-secondary font-label-sm text-label-sm px-2 py-0.5 rounded-full font-bold ml-1<?php echo $discount ? '' : ' hidden'; ?>" data-nexxi-discount>-<?php echo (int) $discount; ?>%</span>
</div>
<p class="font-body-sm text-body-sm text-on-surface-variant mt-1">Cam kết đúng mô tả • Hỗ trợ 15 ngày đổi hàng</p>
</div>
<?php if ( $fs_prog['on_sale'] && nexxi_kids_flash_end() > time() ) : ?>
<div class="bg-surface-container-lowest px-space-md py-space-xs rounded-lg shadow-sm flex items-center gap-space-xs self-start sm:self-auto">
<span class="material-symbols-outlined text-secondary text-[20px] animate-bounce">alarm</span>
<div class="text-right"><p class="font-label-sm text-label-sm text-outline uppercase">Kết thúc sau</p>
<div class="flex items-center gap-1 font-label-md text-label-md text-primary font-mono font-bold"><span class="bg-surface-container px-1 py-0.5 rounded" id="pdp-hours">00</span>:<span class="bg-surface-container px-1 py-0.5 rounded" id="pdp-minutes">00</span>:<span class="bg-surface-container px-1 py-0.5 rounded" id="pdp-seconds">00</span></div></div>
</div>
<?php endif; ?>
</div>
<?php
$nexxi_numeric_size = false;
foreach ( $config['attributes'] as $attr ) :
	$is_size = 'size' === $attr['role'];
	$is_color = 'color' === $attr['role'];
	$label = nexxi_kids_attr_label( $attr['label'] );
	$numbers = array_map( static function ( $o ) { return Nexxi_Kids_Catalog::size_number( $o['name'] ); }, $attr['options'] );
	$numeric = $is_size && $numbers && ! in_array( 0, $numbers, true );
	if ( $numeric ) { $nexxi_numeric_size = true; }
	$placeholder = $is_size ? 'Chọn size cho bé' : ( $is_color ? 'Chọn màu' : 'Chọn ' . mb_strtolower( $label ) );
	?>
<div class="space-y-space-xs" data-nexxi-attr-group="<?php echo esc_attr( $attr['key'] ); ?>" data-label="<?php echo esc_attr( mb_strtolower( $label ) ); ?>">
<div class="flex justify-between items-center gap-space-sm font-label-md text-label-md"><span class="text-primary font-bold"><?php echo esc_html( $label ); ?>: <span class="text-secondary font-semibold" data-nexxi-attr-selected data-placeholder="<?php echo esc_attr( $placeholder ); ?>"><?php echo esc_html( $placeholder ); ?></span></span>
<?php if ( $numeric ) : ?><button class="min-h-[28px] min-w-[24px] px-1 text-secondary hover:underline inline-flex items-center gap-0.5 font-label-sm text-label-sm shrink-0" type="button" data-nexxi-size-table-open><span class="material-symbols-outlined text-[16px]">straighten</span> Bảng Size</button><?php else : ?><span class="text-outline font-body-sm text-body-sm shrink-0"><?php echo count( $attr['options'] ); ?> lựa chọn</span><?php endif; ?></div>
<div role="group" aria-label="<?php echo esc_attr( 'Chọn ' . mb_strtolower( $label ) ); ?>" class="<?php echo $is_size ? 'grid grid-cols-3 sm:grid-cols-4 gap-space-xs' : 'flex items-center gap-space-sm flex-wrap'; ?>"<?php echo $is_size ? ' data-nexxi-size-grid' : ''; ?>>
<?php foreach ( $attr['options'] as $option ) :
	$opt_img     = ! empty( $option['image'] ) ? ' data-image="' . esc_url( $option['image'] ) . '"' : '';
	$display_opt = $is_color && ! empty( $option['display_name'] ) ? (string) $option['display_name'] : (string) $option['name'];
	$raw_opt     = ! empty( $option['raw_name'] ) ? (string) $option['raw_name'] : (string) $option['name'];
	$common      = 'type="button" aria-pressed="false" data-nexxi-attr="' . esc_attr( $attr['key'] ) . '" data-value="' . esc_attr( $option['value'] ) . '" data-raw="' . esc_attr( $attr['taxonomy'] ? $option['value'] : $raw_opt ) . '" data-name="' . esc_attr( $display_opt ) . '"' . $opt_img;
	if ( $is_color ) : ?>
<button class="color-btn min-h-[34px] min-w-[24px] group relative inline-flex items-center gap-2 px-space-md py-1.5 rounded-full bg-surface-container-low hover:bg-surface-container transition-all" <?php echo $common; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><span class="w-4 h-4 rounded-full shadow-inner inline-block ring-1 ring-outline-variant" style="background:<?php echo esc_attr( $option['hex'] ); ?>" aria-hidden="true"></span><span class="font-label-md text-label-md text-on-surface-variant group-hover:text-primary"><?php echo esc_html( $display_opt ); ?></span></button>
	<?php elseif ( $is_size ) :
		$n         = Nexxi_Kids_Catalog::size_number( $option['name'] );
		$weight    = $numeric ? Nexxi_Kids_Catalog::size_weight( $n ) : '';
		$size_text = is_numeric( $option['name'] ) ? 'Size ' . $option['name'] : $option['name'];
		$size_aria = $weight ? ( $size_text . ' (' . $weight . ')' ) : $size_text; ?>
<button class="size-pill min-h-[40px] py-2.5 px-space-sm rounded-lg text-center bg-surface-container-low hover:bg-surface-container transition-all" <?php echo $common; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> aria-label="<?php echo esc_attr( $size_aria ); ?>" data-nexxi-pill="<?php echo esc_attr( $option['value'] ); ?>" data-number="<?php echo (int) $n; ?>"><span class="block font-title-md text-title-md text-primary"><?php echo esc_html( $size_text ); ?></span><?php if ( $weight ) : ?> <span class="block font-body-sm text-body-sm text-outline"><?php echo esc_html( $weight ); ?></span><?php endif; ?></button>
	<?php else : ?>
<button class="size-pill min-h-[34px] px-space-md py-2 rounded-full bg-surface-container-low hover:bg-surface-container transition-all font-label-md text-label-md text-primary" <?php echo $common; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( $display_opt ); ?></button>
	<?php endif;
endforeach; ?>
</div>
</div>
<?php endforeach; ?>
<?php if ( $config['attributes'] ) : ?><p class="hidden font-label-sm text-label-sm text-secondary" data-nexxi-size-hint>Mẹ chọn phân loại cho bé trước khi thêm vào giỏ nhé!</p><?php endif; ?>
<?php if ( $nexxi_numeric_size ) : ?>
<div class="bg-secondary-fixed/40 rounded-xl p-space-md space-y-space-sm" id="sizeAdvisorModal" data-nexxi-size-advisor>
<div class="flex items-center justify-between"><div class="flex items-center gap-space-xs"><div class="w-8 h-8 rounded-full bg-secondary-container text-on-secondary flex items-center justify-center shadow-xs"><span class="material-symbols-outlined text-[18px]">straighten</span></div><div><p class="font-label-lg text-label-lg text-primary">Bảng Quy Đổi Kích Cỡ Trang Phục</p><p class="font-body-sm text-body-sm text-outline"><?php echo $advisor_title; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> (tính trên trình duyệt, không lưu dữ liệu)</p></div></div><span class="material-symbols-outlined text-secondary text-[20px]">auto_awesome</span></div>
<div class="grid grid-cols-2 gap-space-sm pt-space-xs">
<label for="nexxi-pdp-advisor-weight" class="block"><span class="block font-label-sm text-label-sm text-on-surface-variant mb-1">Thông số cân nặng (kg)</span><span class="relative flex items-center"><input id="nexxi-pdp-advisor-weight" name="pdp_advisor_weight" class="w-full bg-surface-container-lowest px-space-md py-2 rounded-lg font-title-md text-title-md text-primary outline-none focus:ring-2 focus:ring-secondary-container" data-advisor-weight max="55" min="8" step="0.5" type="number" value="11" inputmode="decimal" autocomplete="off" data-lpignore="true"><span class="absolute right-3 font-label-sm text-label-sm text-outline" aria-hidden="true">kg</span></span></label>
<label for="nexxi-pdp-advisor-height" class="block"><span class="block font-label-sm text-label-sm text-on-surface-variant mb-1">Thông số chiều cao (cm)</span><span class="relative flex items-center"><input id="nexxi-pdp-advisor-height" name="pdp_advisor_height" class="w-full bg-surface-container-lowest px-space-md py-2 rounded-lg font-title-md text-title-md text-primary outline-none focus:ring-2 focus:ring-secondary-container" data-advisor-height max="170" min="75" step="1" type="number" value="86" inputmode="numeric" autocomplete="off" data-lpignore="true"><span class="absolute right-3 font-label-sm text-label-sm text-outline" aria-hidden="true">cm</span></span></label>
</div>
<div class="bg-surface-container-lowest rounded-lg p-space-sm flex items-center justify-between gap-space-sm shadow-xs"><div class="flex items-center gap-space-xs"><span class="material-symbols-outlined text-secondary text-[22px]">thumb_up</span><div><p class="font-label-md text-label-md text-primary" data-advisor-title>Khuyên dùng: <strong class="text-secondary font-bold">Size 2</strong></p><p class="font-body-sm text-body-sm text-on-surface-variant" data-advisor-desc>Mẹ có thể chọn size lớn hơn nếu bé nằm giữa hai size.</p></div></div>
<button class="min-h-[32px] px-space-md py-2 rounded-full bg-secondary text-on-secondary font-label-sm text-label-sm hover:bg-secondary-container transition-all shrink-0" type="button" data-advisor-apply>Chọn size này</button></div>
</div>
<details class="bg-surface-container-low rounded-xl p-space-md font-body-md text-body-md" data-nexxi-size-table><summary class="font-label-md text-label-md text-primary cursor-pointer">Bảng size tham khảo 1–16</summary><div class="overflow-x-auto mt-space-sm"><table class="w-full text-center"><thead><tr><th class="py-1">Size</th><th>Cân nặng (kg)</th><th>Chiều cao (cm)</th></tr></thead><tbody>
<?php foreach ( Nexxi_Kids_Catalog::size_chart() as $n => $row ) : ?><tr class="border-b border-surface-container-high"><td class="py-1"><?php echo (int) $n; ?></td><td><?php echo (int) $row[0] . '–' . (int) $row[1]; ?></td><td><?php echo (int) $row[2]; ?></td></tr><?php endforeach; ?>
</tbody></table></div></details>
<?php endif; ?>
<?php if ( ! $product->is_in_stock() ) : ?>
<div class="bg-secondary-fixed/60 border border-secondary/20 rounded-xl p-space-md space-y-space-sm" role="status">
<p class="font-label-lg text-label-lg text-primary font-bold flex items-center gap-1.5"><span class="material-symbols-outlined text-secondary text-[20px]">inventory_2</span> Mẫu tạm hết hàng</p>
<p class="font-body-md text-body-md text-on-surface-variant">Mẫu tạm hết hàng — Mẹ xem ngay các mẫu cùng kiểu còn hàng bên dưới hoặc nhắn Zalo tư vấn size.</p>
<div class="flex flex-wrap items-center gap-space-xs pt-1">
<a class="min-h-[40px] inline-flex items-center justify-center gap-1.5 px-space-md py-2 rounded-full bg-secondary text-on-secondary font-label-md text-label-md font-bold hover:bg-secondary-container transition-all shadow-sm" href="<?php echo esc_url( $zalo_url ); ?>" target="_blank" rel="noopener"><span class="material-symbols-outlined text-[18px]">forum</span> Nhắn Zalo Tư Vấn Size</a>
<a class="min-h-[40px] inline-flex items-center justify-center gap-1.5 px-space-md py-2 rounded-full bg-surface-container-lowest text-primary hover:bg-surface-container font-label-md text-label-md font-bold transition-all shadow-sm" href="#nexxi-pdp-related"><span class="material-symbols-outlined text-[18px]">arrow_downward</span> Xem mẫu cùng kiểu còn hàng</a>
</div>
</div>
<?php endif; ?>
<div class="space-y-space-sm pt-space-xs">
<div class="flex items-center gap-space-sm">
<div class="flex items-center bg-surface-container-low rounded-full p-1 shadow-inner">
<button class="w-9 h-9 rounded-full bg-surface-container-lowest hover:bg-surface-container text-primary font-bold flex items-center justify-center transition-all" type="button" data-nexxi-qty="-1" aria-label="Giảm số lượng"><span class="material-symbols-outlined text-[18px]">remove</span></button>
<span class="w-10 text-center font-headline-sm text-headline-sm text-primary font-bold" id="productQtyDisplay" role="status" aria-live="polite">1</span>
<button class="w-9 h-9 rounded-full bg-surface-container-lowest hover:bg-surface-container text-primary font-bold flex items-center justify-center transition-all" type="button" data-nexxi-qty="1" aria-label="Tăng số lượng"><span class="material-symbols-outlined text-[18px]">add</span></button>
</div>
<button class="flex-1 bg-secondary-fixed text-on-secondary-fixed hover:bg-secondary-fixed-dim py-3.5 px-space-md rounded-full font-label-lg text-label-lg transition-all flex items-center justify-center gap-space-xs shadow-sm active:scale-98 disabled:opacity-50 disabled:cursor-not-allowed" type="button" data-nexxi-pdp-add <?php disabled( ! $product->is_in_stock() ); ?>><span class="material-symbols-outlined text-[20px]">add_shopping_cart</span> Thêm Vào Giỏ Hàng</button>
</div>
<button class="w-full bg-secondary-container hover:bg-secondary text-on-secondary py-4 px-space-lg rounded-full font-headline-sm text-headline-sm transition-all shadow-[0_12px_28px_-6px_rgba(253,106,73,0.4)] flex items-center justify-center gap-space-xs active:scale-98 disabled:opacity-50 disabled:cursor-not-allowed" type="button" data-nexxi-pdp-buy <?php disabled( ! $product->is_in_stock() ); ?>><span class="material-symbols-outlined text-[24px]">bolt</span> Mua Ngay - Giao Nhanh</button>
</div>
	<?php
	return ob_get_clean() . $services;
}

function nexxi_kids_pdp_tabs( WC_Product $product ) {
	$tab_active = 'tab-pill px-space-lg py-2.5 rounded-full bg-primary text-on-primary font-label-md text-label-md transition-all shadow-sm';
	$tab_idle = 'tab-pill px-space-lg py-2.5 rounded-full text-on-surface-variant hover:text-primary font-label-md text-label-md transition-all';
	$reviews_open = 'yes' === get_option( 'woocommerce_enable_reviews', 'yes' );
	$count = (int) $product->get_review_count();
	$rating = (float) $product->get_average_rating();

	// Specs: every visible attribute + weight/dimensions.
	$specs = array();
	foreach ( $product->get_attributes() as $attribute ) {
		if ( ! $attribute->get_visible() && ! $attribute->get_variation() ) { continue; }
		$values = $attribute->is_taxonomy() ? wp_list_pluck( $attribute->get_terms(), 'name' ) : $attribute->get_options();
		if ( 'pa_size' === $attribute->get_name() && $values ) {
			$numbers = array_map( array( 'Nexxi_Kids_Catalog', 'size_number' ), $values );
			$values = array( 'Size ' . min( $numbers ) . ( count( $numbers ) > 1 ? ' – ' . max( $numbers ) : '' ) );
		}
		$specs[] = array( wc_attribute_label( $attribute->get_name(), $product ), implode( ', ', $values ) );
	}
	if ( $product->has_weight() ) { $specs[] = array( 'Khối lượng', wc_format_weight( $product->get_weight() ) ); }
	$gallery    = $product->get_gallery_image_ids();
	$side_id    = ! empty( $gallery[0] ) ? (int) $gallery[0] : 0;
	$side_src   = $side_id > 0 ? wp_get_attachment_image_src( $side_id, 'large' ) : false;
	$side_image = is_array( $side_src ) && ! empty( $side_src[0] ) ? (string) $side_src[0] : '';
	$side_w     = is_array( $side_src ) && ! empty( $side_src[1] ) ? (int) $side_src[1] : 760;
	$side_h     = is_array( $side_src ) && ! empty( $side_src[2] ) ? (int) $side_src[2] : 760;
	$description = $product->get_description();
	// Runtime guard: rewrite any legacy empty category links inside PDP description to this product's live category.
	if ( '' !== $description && false !== strpos( $description, '/danh-muc-san-pham/' ) ) {
		$prod_cat     = nexxi_kids_product_category( $product );
		$prod_cat_url = ( $prod_cat instanceof WP_Term ) ? get_term_link( $prod_cat ) : '';
		if ( ! is_string( $prod_cat_url ) || '' === $prod_cat_url ) {
			$prod_cat_url = nexxi_kids_shop_url();
		}
		$description = (string) preg_replace_callback(
			'~(href=["\'])(https?://[^"\']*/danh-muc-san-pham/([^/"\'?#]+)/?)(["\'])~i',
			static function ( $m ) use ( $prod_cat_url ) {
				$slug = sanitize_title( (string) $m[3] );
				if ( '' === $slug ) {
					return $m[0];
				}
				$term = get_term_by( 'slug', $slug, 'product_cat' );
				if ( $term instanceof WP_Term && ! is_wp_error( $term ) ) {
					if ( (int) $term->count > 0 ) {
						return $m[0];
					}
					$has_kids = get_terms( array( 'taxonomy' => 'product_cat', 'child_of' => (int) $term->term_id, 'hide_empty' => true, 'fields' => 'ids', 'number' => 1 ) );
					if ( is_array( $has_kids ) && ! empty( $has_kids ) ) {
						return $m[0];
					}
				}
				$mapped = function_exists( 'nexxi_seo_map_empty_legacy_cat_url' ) ? nexxi_seo_map_empty_legacy_cat_url( $slug ) : '';
				return $m[1] . esc_url( $mapped ? $mapped : $prod_cat_url ) . $m[4];
			},
			$description
		);
	}

	ob_start(); ?>
<div class="flex flex-wrap items-center gap-space-xs pb-space-md bg-surface-container-low/50 p-space-xs rounded-full max-w-fit mb-space-lg" role="tablist">
<button class="<?php echo esc_attr( $tab_active ); ?>" type="button" data-nexxi-tab="desc" role="tab" aria-selected="true">Mô Tả &amp; Phom Dáng</button>
<button class="<?php echo esc_attr( $tab_idle ); ?>" type="button" data-nexxi-tab="care" role="tab" aria-selected="false">Bảo Quản &amp; Giặt Là</button>
<?php if ( $reviews_open ) : ?><button class="<?php echo esc_attr( $tab_idle ); ?> flex items-center gap-1.5" id="danh-gia-tab" type="button" data-nexxi-tab="reviews" role="tab" aria-selected="false">Đánh Giá Từ Mẹ (<?php echo (int) $count; ?>)<?php if ( $count ) : ?><span class="bg-secondary-fixed text-on-secondary-fixed text-[11px] px-2 py-0.5 rounded-full font-bold"><?php echo esc_html( number_format( $rating, 1 ) ); ?> ★</span><?php endif; ?></button><?php endif; ?>
</div>
<div class="space-y-space-lg" id="tabContent-desc">
<div class="grid grid-cols-1 lg:grid-cols-12 gap-space-lg items-start">
<div class="<?php echo $side_image ? 'lg:col-span-7' : 'lg:col-span-12'; ?> space-y-space-md">
<div class="space-y-space-xs"><span class="font-label-sm text-label-sm text-secondary uppercase tracking-widest font-bold">Thiết Kế Tinh Tế Từ Xưởng NEXXI</span>
<h2 class="font-headline-md text-headline-md text-primary">Nâng niu từng nụ cười và bước nhảy chân sáo của con</h2>
<div class="font-body-lg text-body-lg text-on-surface-variant leading-relaxed space-y-space-sm nexxi-prose"><?php echo $description ? wp_kses_post( wpautop( do_shortcode( $description ) ) ) : '<p>Thông tin chi tiết về sản phẩm đang được NEXXI cập nhật.</p>'; ?></div></div>
<?php if ( $specs ) : ?><div class="grid grid-cols-1 sm:grid-cols-2 gap-space-sm pt-space-xs">
<?php foreach ( $specs as $spec ) : ?><div class="bg-surface-container-low p-space-md rounded-lg"><span class="font-label-sm text-label-sm text-outline"><?php echo esc_html( $spec[0] ); ?></span><p class="font-title-md text-title-md text-primary"><?php echo esc_html( $spec[1] ); ?></p></div><?php endforeach; ?>
</div><?php endif; ?>
<div class="bg-surface-container-low rounded-xl p-space-md md:p-space-lg border border-outline-variant/20 space-y-2.5">
<div class="flex items-center gap-2 text-primary">
<span class="material-symbols-outlined text-secondary text-[20px]">verified</span>
<h3 class="font-title-md text-title-md text-primary font-bold m-0">Thông Tin Xuất Xứ &amp; Lưu Ý An Toàn Cho Bé</h3>
</div>
<ul class="space-y-1.5 font-body-sm text-body-sm text-on-surface-variant m-0 pl-5 list-disc">
<li><strong class="text-primary">Thương hiệu &amp; Đơn vị chịu trách nhiệm:</strong> NEXXI Kids Fashion — Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan (40 Phan Chu Trinh, P. Tân Sơn Nhì, TP. Hồ Chí Minh).</li>
<li><strong class="text-primary">Xuất xứ hàng hóa:</strong> Thiết kế và sản xuất tại <strong>Việt Nam</strong> <em>(tuân thủ nhãn hàng hóa theo Nghị định 37/2026/NĐ-CP và Sửa đổi 01:2026 QCVN 01:2017/BCT)</em>.</li>
<li><strong class="text-primary">Lưu ý an toàn cho bé:</strong> Nên giặt nhẹ trước khi cho bé mặc lần đầu. Đối với các mẫu có chi tiết trang trí (nơ, nút, hạt đính, dây rút, khóa kéo) hoặc sản phẩm dành cho trẻ dưới 36 tháng tuổi, ba mẹ vui lòng kiểm tra độ chắc chắn của phụ kiện trước khi mặc và không để bé ngậm hoặc kéo rời chi tiết nhỏ.</li>
</ul>
</div>
</div>
<?php if ( $side_image ) : ?><div class="lg:col-span-5"><div class="relative rounded-xl overflow-hidden shadow-lg bg-surface-container"><img class="w-full h-80 object-cover" src="<?php echo esc_url( $side_image ); ?>" alt="<?php echo esc_attr( function_exists( 'nexxi_seo_clean_product_title' ) ? nexxi_seo_clean_product_title( $product->get_name() ) : $product->get_name() ); ?>" width="<?php echo (int) $side_w; ?>" height="<?php echo (int) $side_h; ?>" loading="lazy" decoding="async"><div class="p-space-md bg-surface-container-low"><p class="font-label-md text-label-md text-primary">Từng đường may được NEXXI hoàn thiện tỉ mỉ</p><p class="font-body-sm text-body-sm text-on-surface-variant">Chất liệu mềm mại, phom dáng gọn gàng để bé thoải mái vận động.</p></div></div></div><?php endif; ?>
</div>
</div>
<div class="hidden space-y-space-lg" id="tabContent-care">
<div class="max-w-3xl space-y-space-md">
<h2 class="font-headline-md text-headline-md text-primary">Bí quyết giữ đồ của bé luôn mềm mịn như mây</h2>
<?php $care = get_post_meta( $product->get_id(), '_nexxi_care', true ); ?>
<p class="font-body-md text-body-md text-on-surface-variant"><?php echo esc_html( $care ? $care : 'Để trang phục của bé luôn giữ được độ mềm mại, màu sắc tươi sáng và phom dáng chuẩn đẹp, ba mẹ lưu ý:' ); ?></p>
<div class="grid grid-cols-1 md:grid-cols-3 gap-space-md pt-space-xs">
<?php foreach ( array( array( 'wash', '1. Giặt nhẹ nhàng', 'Giặt tay với nước mát hoặc cho vào túi giặt, chọn chế độ đồ em bé.' ), array( 'wb_sunny', '2. Phơi bóng râm', 'Tránh nắng gắt trực tiếp để sợi vải giữ độ mềm và màu sắc tươi lâu.' ), array( 'iron', '3. Ủi hơi nước', 'Ủi ở nhiệt độ vừa khi vải còn hơi ẩm để giữ phom dáng đẹp.' ) ) as $tip ) : ?>
<div class="bg-surface-container-low p-space-md rounded-xl space-y-space-xs"><div class="w-10 h-10 rounded-full bg-secondary-fixed flex items-center justify-center text-secondary"><span class="material-symbols-outlined text-[20px]"><?php echo esc_html( $tip[0] ); ?></span></div><h3 class="font-title-md text-title-md text-primary"><?php echo esc_html( $tip[1] ); ?></h3><p class="font-body-sm text-body-sm text-on-surface-variant"><?php echo esc_html( $tip[2] ); ?></p></div>
<?php endforeach; ?>
</div>
</div>
</div>
<?php if ( $reviews_open ) : ?><div class="hidden space-y-space-xl" id="tabContent-reviews"><?php echo nexxi_kids_pdp_reviews( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div><?php endif; ?>
	<?php
	return ob_get_clean();
}

function nexxi_kids_pdp_reviews( WC_Product $product ) {
	$count = (int) $product->get_review_count();
	$rating = (float) $product->get_average_rating();
	$distribution = $product->get_rating_counts();
	$comments = get_comments( array( 'post_id' => $product->get_id(), 'status' => 'approve', 'type' => 'review', 'number' => 6 ) );
	ob_start(); ?>
<div class="bg-surface-container-low rounded-xl p-space-lg flex flex-col md:flex-row items-center justify-between gap-space-lg">
<div class="text-center md:text-left">
<div class="flex items-baseline justify-center md:justify-start gap-2"><span class="font-display-lg text-display-lg text-primary font-bold"><?php echo esc_html( $count ? number_format( $rating, 1 ) : '0.0' ); ?></span><span class="font-title-md text-title-md text-outline">/ 5.0</span></div>
<div class="flex items-center text-amber-500 my-1 justify-center md:justify-start"><?php echo nexxi_kids_stars( $rating, 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
<p class="font-body-sm text-body-sm text-on-surface-variant"><?php echo $count ? esc_html( 'Dựa trên ' . $count . ' phản hồi từ các mẹ đã mua hàng' ) : 'Sản phẩm chưa có đánh giá nào'; ?></p>
</div>
<div class="flex flex-wrap gap-space-xs justify-center md:justify-end">
<?php for ( $star = 5; $star >= 1; $star-- ) : ?><span class="bg-surface-container-lowest px-space-md py-space-xs rounded-full font-label-md text-label-md text-primary shadow-xs"><?php echo (int) $star; ?> ★ (<?php echo isset( $distribution[ $star ] ) ? (int) $distribution[ $star ] : 0; ?>)</span><?php endfor; ?>
</div>
</div>
<?php if ( $comments ) : ?>
<div class="grid grid-cols-1 md:grid-cols-3 gap-space-lg">
<?php foreach ( $comments as $comment ) :
	$stars = (int) get_comment_meta( $comment->comment_ID, 'rating', true );
	$words = preg_split( '~\s+~u', trim( $comment->comment_author ) );
	$initials = mb_strtoupper( mb_substr( $words[0], 0, 1 ) . ( count( $words ) > 1 ? mb_substr( end( $words ), 0, 1 ) : '' ) );
	$verified = wc_review_is_from_verified_owner( $comment->comment_ID ); ?>
<div class="bg-surface-container-lowest p-space-md rounded-xl space-y-space-sm shadow-sm flex flex-col justify-between"><div class="space-y-space-xs">
<div class="flex items-center justify-between gap-space-xs"><div class="flex items-center gap-space-xs"><div class="w-10 h-10 rounded-full bg-secondary-fixed flex items-center justify-center font-bold text-secondary shrink-0"><?php echo esc_html( $initials ); ?></div><div><p class="font-label-lg text-label-lg text-primary"><?php echo esc_html( $comment->comment_author ); ?></p><span class="font-body-sm text-body-sm text-outline"><?php echo esc_html( ( $verified ? 'Đã mua hàng • ' : '' ) . get_comment_date( 'd/m/Y', $comment ) ); ?></span></div></div>
<div class="flex text-amber-500 shrink-0"><?php echo nexxi_kids_stars( $stars, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div></div>
<p class="font-body-md text-body-md text-on-surface-variant leading-relaxed">“<?php echo esc_html( $comment->comment_content ); ?>”</p>
</div></div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php echo nexxi_kids_review_form( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php
	return ob_get_clean();
}

/** Stitch-styled review form posting to wp-comments-post.php (WooCommerce saves the rating). */
function nexxi_kids_review_form( WC_Product $product ) {
	if ( ! comments_open( $product->get_id() ) ) { return ''; }
	if ( 'yes' === get_option( 'woocommerce_review_rating_verification_required' ) && ! wc_customer_bought_product( '', get_current_user_id(), $product->get_id() ) ) {
		return '<p class="font-body-md text-body-md text-on-surface-variant">Chỉ khách hàng đã mua sản phẩm này mới có thể đánh giá.</p>';
	}
	$input       = 'w-full bg-surface-container-lowest px-space-md py-2.5 rounded-lg font-body-md text-body-md text-on-surface outline-none ring-1 ring-outline-variant focus:ring-2 focus:ring-secondary-container';
	$privacy_url = function_exists( 'nexxi_kids_page_url' ) ? nexxi_kids_page_url( 'chinh-sach-bao-mat' ) : home_url( '/chinh-sach-bao-mat/' );
	ob_start(); ?>
<form class="bg-surface-container-low rounded-xl p-space-lg space-y-space-md" action="<?php echo esc_url( site_url( '/wp-comments-post.php' ) ); ?>" method="post" data-nexxi-review-form>
<div><span class="font-label-sm text-label-sm text-secondary uppercase tracking-widest font-bold">Chia sẻ cảm nhận</span><h2 class="font-headline-sm text-headline-sm text-primary">Mẹ đánh giá sản phẩm này nhé</h2></div>
<fieldset class="flex items-center gap-1"><legend class="font-label-md text-label-md text-primary mb-1">Mức độ hài lòng *</legend>
<?php for ( $i = 1; $i <= 5; $i++ ) : ?><label class="cursor-pointer text-amber-500"><input class="sr-only" type="radio" name="rating" value="<?php echo (int) $i; ?>" required data-nexxi-star aria-label="<?php echo esc_attr( $i . ' sao' ); ?>"><span class="sr-only"><?php echo esc_html( $i . ' sao' ); ?></span><span class="material-symbols-outlined text-[28px]" style="font-variation-settings: 'FILL' 0;" data-star-icon="<?php echo (int) $i; ?>" aria-hidden="true">star</span></label><?php endfor; ?>
</fieldset>
<label class="block"><span class="block font-label-md text-label-md text-primary mb-1">Nhận xét của mẹ *</span><textarea class="<?php echo esc_attr( $input ); ?>" name="comment" rows="4" required maxlength="2000" placeholder="Chất vải, size, màu sắc... mẹ thấy thế nào?"></textarea><span class="block font-body-sm text-body-sm text-outline mt-1">Vui lòng không nhập thông tin nhạy cảm hoặc họ tên, ngày sinh của bé trong nội dung đánh giá.</span></label>
<?php if ( ! is_user_logged_in() ) : ?><div class="grid grid-cols-1 sm:grid-cols-2 gap-space-sm"><label class="block"><span class="block font-label-md text-label-md text-primary mb-1">Tên hiển thị *</span><input class="<?php echo esc_attr( $input ); ?>" type="text" name="author" required autocomplete="name"></label><label class="block"><span class="block font-label-md text-label-md text-primary mb-1">Email *</span><input class="<?php echo esc_attr( $input ); ?>" type="email" name="email" required autocomplete="email"></label></div><?php endif; ?>
<div class="p-3 rounded-lg bg-surface-container-lowest border border-outline-variant/30">
<label class="flex items-start gap-2.5 cursor-pointer font-body-sm text-body-sm text-on-surface-variant leading-relaxed" for="nexxi-review-consent">
<input id="nexxi-review-consent" type="checkbox" name="nexxi_review_consent" value="1" required class="mt-1 w-4 h-4 accent-secondary shrink-0">
<span>Tôi xác nhận từ đủ 18 tuổi trở lên và đồng ý cho NEXXI xử lý tên hiển thị, email và nội dung đánh giá để kiểm duyệt, hiển thị nhận xét sản phẩm theo <a class="text-secondary font-semibold underline hover:text-primary transition-colors" href="<?php echo esc_url( $privacy_url ); ?>" target="_blank" rel="noopener">Chính sách bảo mật</a>. <span class="text-secondary">*</span></span>
</label>
</div>
<input type="hidden" name="comment_post_ID" value="<?php echo (int) $product->get_id(); ?>"><input type="hidden" name="comment_parent" value="0">
<?php wp_comment_form_unfiltered_html_nonce(); ?>
<button class="bg-secondary-container hover:bg-secondary text-on-secondary px-space-lg py-3 rounded-full font-label-md text-label-md font-bold transition-all shadow-md flex items-center gap-1.5" type="submit"><span class="material-symbols-outlined text-[18px]">send</span> Gửi đánh giá</button>
<p class="font-body-sm text-body-sm text-outline">Đánh giá sẽ hiển thị sau khi NEXXI kiểm duyệt.</p>
</form>
	<?php
	return ob_get_clean();
}

/**
 * Enforce explicit 18+ & Privacy Policy opt-in checkbox on frontend product reviews.
 */
add_filter(
	'preprocess_comment',
	static function ( $commentdata ) {
		if (
			is_admin()
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ( defined( 'WP_CLI' ) && WP_CLI )
			|| ( defined( 'DOING_CRON' ) && DOING_CRON )
		) {
			return $commentdata;
		}
		$post_id = isset( $commentdata['comment_post_ID'] ) ? absint( $commentdata['comment_post_ID'] ) : 0;
		$ctype   = isset( $commentdata['comment_type'] ) ? (string) $commentdata['comment_type'] : '';
		if ( $post_id <= 0 || 'product' !== get_post_type( $post_id ) || in_array( $ctype, array( 'order_note', 'action_log', 'webhook_delivery' ), true ) ) {
			return $commentdata;
		}
		if ( empty( $_POST['nexxi_review_consent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			wp_die(
				'Vui lòng đánh dấu đồng ý Chính sách bảo mật và xác nhận từ đủ 18 tuổi trở lên trước khi gửi đánh giá sản phẩm.',
				'Thiếu xác nhận đồng ý',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		return $commentdata;
	},
	10,
	1
);

/**
 * Persist verifiable consent proof in comment_meta & server-side `wp_nexxi_consent_logs` for product reviews.
 */
add_action(
	'comment_post',
	static function ( $comment_id, $comment_approved, $commentdata ) {
		unset( $comment_approved );
		if ( empty( $_POST['nexxi_review_consent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		$post_id = isset( $commentdata['comment_post_ID'] ) ? absint( $commentdata['comment_post_ID'] ) : 0;
		if ( $post_id <= 0 ) {
			$comment_obj = get_comment( $comment_id );
			$post_id     = $comment_obj ? (int) $comment_obj->comment_post_ID : 0;
		}
		if ( $post_id <= 0 || 'product' !== get_post_type( $post_id ) ) {
			return;
		}

		$policy_ver = defined( 'NEXXI_CONSENT_POLICY_VERSION' ) ? NEXXI_CONSENT_POLICY_VERSION : '2.3';
		$client_ip  = function_exists( 'nexxi_consent_get_client_ip' )
			? nexxi_consent_get_client_ip()
			: ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		$ip_hash    = function_exists( 'nexxi_consent_salted_hash' )
			? nexxi_consent_salted_hash( $client_ip )
			: hash( 'sha256', wp_salt( 'auth' ) . '|' . $client_ip );

		update_comment_meta(
			(int) $comment_id,
			'_nexxi_review_consent_log',
			array(
				'version'         => $policy_ver,
				'purpose'         => 'product_review',
				'accepted'        => true,
				'accepted_at'     => current_time( 'mysql' ),
				'accepted_at_utc' => gmdate( 'c' ),
				'ip_hash'         => $ip_hash,
			)
		);

		if ( function_exists( 'nexxi_consent_record_server_log' ) ) {
			$uid = isset( $commentdata['user_id'] ) ? absint( $commentdata['user_id'] ) : get_current_user_id();
			nexxi_consent_record_server_log(
				array(
					'user_id'        => $uid,
					'action'         => 'form_submit',
					'source'         => 'product_review',
					'purpose'        => 'product_review',
					'accepted'       => 1,
					'policy_version' => $policy_ver,
					'meta'           => array(
						'comment_id' => (int) $comment_id,
						'product_id' => $post_id,
					),
				)
			);
		}
	},
	20,
	3
);

/** Detect top-level gender category slug ('trang-phuc-be-gai' or 'trang-phuc-be-trai') for a product. */
function nexxi_kids_product_gender_root_slug( $product_id ) {
	$pid   = (int) $product_id;
	$terms = get_the_terms( $pid, 'product_cat' );
	if ( is_array( $terms ) ) {
		foreach ( $terms as $t ) {
			if ( in_array( $t->slug, array( 'trang-phuc-be-gai', 'trang-phuc-be-trai' ), true ) ) {
				return $t->slug;
			}
			foreach ( (array) get_ancestors( (int) $t->term_id, 'product_cat' ) as $anc_id ) {
				$anc = get_term( (int) $anc_id, 'product_cat' );
				if ( $anc instanceof WP_Term && in_array( $anc->slug, array( 'trang-phuc-be-gai', 'trang-phuc-be-trai' ), true ) ) {
					return $anc->slug;
				}
			}
		}
	}
	// Lightweight title fallback when a newly published product has no gender category assigned yet.
	$title_low = mb_strtolower( (string) get_the_title( $pid ), 'UTF-8' );
	if ( '' !== $title_low ) {
		$has_boy  = ( false !== mb_strpos( $title_low, 'bé trai', 0, 'UTF-8' ) );
		$has_girl = ( false !== mb_strpos( $title_low, 'bé gái', 0, 'UTF-8' )
			|| false !== mb_strpos( $title_low, 'váy', 0, 'UTF-8' )
			|| false !== mb_strpos( $title_low, 'đầm', 0, 'UTF-8' ) );
		if ( $has_boy && ! $has_girl ) {
			return 'trang-phuc-be-trai';
		}
		if ( $has_girl ) {
			return 'trang-phuc-be-gai';
		}
	}
	return '';
}

function nexxi_kids_pdp_related( WC_Product $product ) {
	$pid           = (int) $product->get_id();
	$gender_slug   = nexxi_kids_product_gender_root_slug( $pid );
	$excluded_cats = array( 'hop-qua', 'goi-qua', 'hop-qua-goi-qua', 'hang-tang', 'phu-kien-qua-tang' );

	$is_valid_match = static function ( $item ) use ( $pid, $gender_slug, $excluded_cats ) {
		if ( ! $item instanceof WC_Product || (int) $item->get_id() === $pid ) {
			return false;
		}
		if ( ! $item->is_visible() || ! $item->is_in_stock() ) {
			return false;
		}
		$item_terms = get_the_terms( (int) $item->get_id(), 'product_cat' );
		if ( is_array( $item_terms ) ) {
			foreach ( $item_terms as $it ) {
				if ( in_array( $it->slug, $excluded_cats, true ) ) {
					return false;
				}
			}
		}
		if ( '' !== $gender_slug ) {
			$item_gender = nexxi_kids_product_gender_root_slug( (int) $item->get_id() );
			if ( $item_gender !== $gender_slug ) {
				return false;
			}
		}
		return true;
	};

	$chosen     = array();
	$candidates = array_unique( array_map( 'absint', array_merge( $product->get_upsell_ids(), $product->get_cross_sell_ids(), wc_get_related_products( $pid, 16 ) ) ) );
	foreach ( $candidates as $cid ) {
		if ( count( $chosen ) >= 4 ) {
			break;
		}
		$item = wc_get_product( $cid );
		if ( $is_valid_match( $item ) ) {
			$chosen[ (int) $item->get_id() ] = $item;
		}
	}

	// Fill remaining slots from same gender category, strictly in-stock & excluding gifts.
	if ( count( $chosen ) < 4 ) {
		$tax_query = array(
			array(
				'taxonomy' => 'product_cat',
				'field'    => 'slug',
				'terms'    => $excluded_cats,
				'operator' => 'NOT IN',
			),
		);
		if ( '' !== $gender_slug ) {
			$tax_query[] = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'slug',
				'terms'            => array( $gender_slug ),
				'include_children' => true,
			);
		}
		$q = new WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 12,
				'post__not_in'   => array_merge( array( $pid ), array_keys( $chosen ) ),
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array(
					array(
						'key'   => '_stock_status',
						'value' => 'instock',
					),
				),
				'tax_query'      => $tax_query,
			)
		);
		foreach ( (array) $q->posts as $fid ) {
			if ( count( $chosen ) >= 4 ) {
				break;
			}
			$item = wc_get_product( (int) $fid );
			if ( $is_valid_match( $item ) ) {
				$chosen[ (int) $item->get_id() ] = $item;
			}
		}
	}

	$cards = '';
	foreach ( $chosen as $item ) {
		$cards .= nexxi_kids_card_related( $item );
	}
	if ( ! $cards ) { return ''; }
	$cat  = nexxi_kids_product_category( $product );
	$more = $cat ? get_term_link( $cat ) : ( '' !== $gender_slug ? nexxi_kids_live_cat_url( array( $gender_slug ) ) : nexxi_kids_shop_url() );
	return '<div id="nexxi-pdp-related" class="scroll-mt-28 flex flex-col sm:flex-row sm:items-end justify-between gap-space-xs"><div><span class="font-label-sm text-label-sm text-secondary uppercase tracking-widest font-bold">Gợi Ý Từ Stylist NEXXI</span><h2 class="font-headline-lg text-headline-lg text-primary tracking-tight">Mẹ Thường Phối Cùng (Mix &amp; Match Xinh Yêu)</h2><p class="font-body-md text-body-md text-on-surface-variant">Những mẫu đồng điệu cùng phong cách, đang còn hàng để mẹ dễ phối set cho bé.</p></div><a class="bg-surface-container-lowest hover:bg-surface-container text-primary px-space-md py-space-xs rounded-full font-label-md text-label-md transition-all flex items-center gap-1 shadow-sm self-start sm:self-auto" href="' . esc_url( is_wp_error( $more ) ? nexxi_kids_shop_url() : $more ) . '">Xem Thêm Mẫu Cùng Loại <span class="material-symbols-outlined text-[18px]">arrow_forward</span></a></div><div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-space-md">' . $cards . '</div>';
}
