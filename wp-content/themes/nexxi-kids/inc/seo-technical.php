<?php
/**
 * NEXXI Kids — Technical SEO, Indexability, XML Sitemap & On-Page Critical Engine (P0).
 *
 * Giải quyết triệt để ở cả tầng Database Migration 1 lần lẫn tầng Runtime Filters tức thì:
 * - P0 #1: Xóa vòng lặp Canonical <-> 301 Redirect, làm sạch Yoast Indexables & Breadcrumb mã POS cũ.
 * - P0 #3 & #4: Trả 410 Gone cho /hello-world/ & /sample-page/, chặn /author/* (301 về Trang chủ),
 *   ép noindex,follow và rút các trang tiện ích / danh mục rác khỏi XML Sitemap, xóa trùng Trang chủ
 *   ở post-sitemap.xml, tối ưu robots.txt.
 * - P0 #5: Công thức chuẩn Google SERP cho <title> (35–60 ký tự), <meta name="description"> (120–158 ký tự)
 *   và og:image dự phòng trên 100% nhóm trang, bảo toàn tuyên bố tuân thủ 18+ cho Meta Ads.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NEXXI_SEO_HOME_TITLE', 'Thời Trang Trẻ Em NEXXI Kids – Đầm Bé Gái & Đồ Bộ Bé Trai' );
define( 'NEXXI_SEO_HOME_DESC', 'Thời trang trẻ em thiết kế NEXXI Kids (12–45kg): đầm bé gái, đồ bộ bé trai mềm mát. Bán lẻ & sỉ toàn quốc cho phụ huynh, đại lý 18+, đổi hàng 15 ngày.' );

/* ==========================================================================
 * 1. TEXT, POLICY & CONTEXT HELPERS
 * ========================================================================== */

/**
 * Bóc sạch tiền tố mã lô POS cũ (VD: "2610.11", "2609.8", "2503.8") và chuẩn hóa khoảng trắng.
 *
 * @param string $title Tiêu đề gốc.
 * @return string
 */
function nexxi_seo_clean_product_title( $title ) {
	$clean = wp_strip_all_tags( (string) $title );
	$clean = html_entity_decode( $clean, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$clean = preg_replace( '/^\s*\d{3,4}\.\d+\s*/u', '', $clean );
	$clean = preg_replace( '/\s+/u', ' ', trim( (string) $clean ) );
	return (string) $clean;
}

/**
 * Đồng bộ mọi cụm "đổi size 7 ngày" / "đổi trả trong vòng 7 ngày" trong meta description
 * về đúng chính sách thật "đổi hàng 15 ngày" của Website NEXXI.
 *
 * @param string $text Chuỗi mô tả.
 * @return string
 */
function nexxi_seo_normalize_return_policy_text( $text ) {
	$text = (string) $text;
	if ( '' === $text ) {
		return '';
	}
	$text = preg_replace(
		'/đổi\s*(?:size|trả|hàng)(?:\s*,\s*đổi\s*mẫu)?(?:\s+trong\s+vòng)?\s*0?7\s*ngày/iu',
		'đổi hàng 15 ngày',
		$text
	);
	return trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
}

/**
 * Cắt chuỗi theo ranh giới từ tiếng Việt an toàn, không làm đứt chữ giữa chừng.
 *
 * @param string $text    Chuỗi đầu vào.
 * @param int    $max_len Độ dài tối đa (số ký tự UTF-8).
 * @param string $Ellipsis Hậu tố nếu bị cắt (mặc định rỗng cho <title>).
 * @return string
 */
function nexxi_seo_trim_chars( $text, $max_len, $ellipsis = '' ) {
	$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
	$max  = max( 10, (int) $max_len - mb_strlen( $ellipsis, 'UTF-8' ) );
	if ( mb_strlen( $text, 'UTF-8' ) <= (int) $max_len ) {
		return $text;
	}
	$cut = mb_substr( $text, 0, $max, 'UTF-8' );

	// Ưu tiên ngắt tại ranh giới câu / mệnh đề rõ nghĩa nếu nằm trong vùng >= 65% độ dài tối đa.
	$min_clause = (int) floor( $max * 0.65 );
	if ( $max >= 45 && preg_match_all( '/(?:[.!?;]\s+|\s+[–—|]\s+|,\s+)/u', $cut, $cm, PREG_OFFSET_CAPTURE ) ) {
		$best_clause = '';
		foreach ( $cm[0] as $match ) {
			$byte_pos = (int) $match[1];
			$prefix   = trim( substr( $cut, 0, $byte_pos ) );
			$plen     = mb_strlen( $prefix, 'UTF-8' );
			if ( $plen >= $min_clause && $plen <= $max ) {
				$best_clause = $prefix;
			}
		}
		if ( '' !== $best_clause ) {
			$cut = rtrim( $best_clause, " \t\n\r\0\x0B,;:-–—|+•/(" );
			return $cut . $ellipsis;
		}
	}

	$last_sp = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
	if ( false !== $last_sp && $last_sp >= (int) floor( $max * 0.55 ) ) {
		$cut = mb_substr( $cut, 0, $last_sp, 'UTF-8' );
	}
	$cut = rtrim( $cut, " \t\n\r\0\x0B,;:-–—|+•/(" );

	// Gỡ từ nối / nửa đầu từ ghép tiếng Việt bị treo lơ lửng ở cuối chuỗi (VD: "đường may tỉ", "Vải Dù Và", "Kèm Phụ").
	$dangling = array(
		'và', 'với', 'cùng', 'cho', 'của', 'từ', 'đến', 'tại', 'trong', 'ngoài',
		'trên', 'dưới', 'khi', 'để', 'mà', 'như', 'hoặc', 'hay', 'vì', 'do', 'nên',
		'bởi', 'về', 'theo', 'bằng', 'các', 'những', 'một', 'mỗi', 'rất', 'siêu',
		'cực', 'tỉ', 'phụ', 'làm', 'kèm', 'phối', 'in', 'có', 'là', 'được', 'không',
		'chưa', 'đang', 'sẽ', 'đã', 'giúp', 'mang', 'bền', 'khỏe', 'họa', 'mát', 'da',
	);
	$min_keep = (int) floor( $max * 0.55 );
	for ( $guard = 0; $guard < 3; $guard++ ) {
		$sp_pos = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
		if ( false === $sp_pos || $sp_pos < $min_keep ) {
			break;
		}
		$tail_word = mb_strtolower( trim( mb_substr( $cut, $sp_pos + 1, null, 'UTF-8' ), " \t\n\r\0\x0B.,;:-–—|+•/()" ), 'UTF-8' );
		if ( in_array( $tail_word, $dangling, true ) ) {
			$cut = rtrim( mb_substr( $cut, 0, $sp_pos, 'UTF-8' ), " \t\n\r\0\x0B,;:-–—|+•/(" );
		} else {
			break;
		}
	}

	return $cut . $ellipsis;
}

/**
 * Chuẩn hóa tên danh mục/thẻ sản phẩm (chuyển IN HOA TOÀN BỘ như "ĐẦM", "SET PHỐI" sang Title Case đẹp mắt).
 *
 * @param string $name Tên term gốc.
 * @return string
 */
function nexxi_seo_format_term_name( $name ) {
	$clean = nexxi_seo_clean_product_title( $name );
	$clean = trim( (string) preg_replace( '/^Lưu\s+trữ\s+/iu', '', $clean ) );
	if ( '' === $clean ) {
		return '';
	}
	$letters = preg_replace( '/[^\p{L}]/u', '', $clean );
	if ( '' !== $letters && mb_strtoupper( $letters, 'UTF-8' ) === $letters ) {
		$clean = mb_convert_case( mb_strtolower( $clean, 'UTF-8' ), MB_CASE_TITLE, 'UTF-8' );
	}
	return $clean;
}

/**
 * Ảnh OpenGraph thương hiệu mặc định có sẵn trong theme (< 150 KB).
 *
 * @return string
 */
function nexxi_seo_default_og_image() {
	return get_template_directory_uri() . '/assets/stitch/images/lookbook-dam-vay.webp';
}

/**
 * Danh sách ID các trang tiện ích / trang rác cần noindex và loại khỏi XML Sitemap.
 *
 * @param bool $refresh Bỏ qua bộ nhớ đệm tĩnh trong request.
 * @return int[]
 */
function nexxi_seo_utility_page_ids( $refresh = false ) {
	static $cached = null;
	if ( null !== $cached && ! $refresh ) {
		return $cached;
	}

	$ids = array();
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $wc_page ) {
			$pid = (int) wc_get_page_id( $wc_page );
			if ( $pid > 0 ) {
				$ids[] = $pid;
			}
		}
	}

	foreach ( array( 'gio-hang', 'thanh-toan', 'tai-khoan', 'yeu-thich', 'sample-page' ) as $slug ) {
		$page = get_page_by_path( $slug, OBJECT, 'page' );
		if ( $page instanceof WP_Post ) {
			$ids[] = (int) $page->ID;
		}
	}

	$hello = get_page_by_path( 'hello-world', OBJECT, 'post' );
	if ( $hello instanceof WP_Post ) {
		$ids[] = (int) $hello->ID;
	}

	$cached = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	return $cached;
}

/**
 * Danh sách slug Product Tag trùng ý định tìm kiếm với 29 danh mục sản phẩm sống
 * (chống keyword cannibalization: đặt noindex,follow và rút khỏi product_tag-sitemap.xml).
 *
 * @return string[]
 */
function nexxi_seo_cannibalizing_product_tag_slugs() {
	return array(
		'vay-dam-be-gai',
		'dam-vay-be-gai',
		'thoi-trang-be-gai',
		'thoi-trang-be-trai',
		'thoi-trang-tre-em',
		'bo-quan-ao-be-gai',
		'bo-quan-ao-be-trai',
		'do-bo-be-gai',
		'do-bo-be-trai',
		'ao-be-gai',
		'ao-be-trai',
		'ao-thun-be-gai',
		'ao-thun-be-trai',
		'ao-thun-tre-em',
		'ao-polo-be-trai',
		'ao-khoac-be-gai',
		'ao-khoac-be-trai',
		'ao-so-mi-be-gai',
		'ao-so-mi-be-trai',
		'chan-vay-be-gai',
		'quan-dai-be-gai',
		'quan-dai-be-trai',
		'quan-dai-tre-em',
		'quan-jean-be-gai',
		'quan-jean-be-trai',
		'quan-jean-tre-em',
		'quan-short-be-gai',
		'quan-short-be-trai',
		'bo-pijama-be-gai',
		'phu-kien-qua-tang',
		'nexxi-kids',
		'ao-tre-em',
		'vai-dui',
		'vai-kaki',
		'cotton',
		'cotton-thoang-mat',
		'do-du-tiec-cho-be',
	);
}

/**
 * Danh sách term_id mặc định (uncategorized, chua-phan-loai, default_product_cat)
 * và các Product Tag trùng ý định danh mục cần loại khỏi Sitemap & đặt noindex.
 *
 * @param bool $refresh Bỏ qua bộ nhớ đệm tĩnh trong request.
 * @return int[]
 */
function nexxi_seo_excluded_term_ids( $refresh = false ) {
	static $cached = null;
	if ( null !== $cached && ! $refresh ) {
		return $cached;
	}

	$tids = array();

	$uncat = get_term_by( 'slug', 'uncategorized', 'category' );
	if ( $uncat instanceof WP_Term ) {
		$tids[] = (int) $uncat->term_id;
	}
	$def_cat_id = (int) get_option( 'default_category' );
	if ( $def_cat_id > 0 ) {
		$def_cat = get_term( $def_cat_id, 'category' );
		if ( $def_cat instanceof WP_Term && in_array( $def_cat->slug, array( 'uncategorized', 'chua-phan-loai' ), true ) ) {
			$tids[] = $def_cat_id;
		}
	}

	if ( taxonomy_exists( 'product_cat' ) ) {
		$def_pcat = (int) get_option( 'default_product_cat' );
		if ( $def_pcat > 0 ) {
			$tids[] = $def_pcat;
		}
		foreach ( array( 'chua-phan-loai', 'uncategorized' ) as $slug ) {
			$term = get_term_by( 'slug', $slug, 'product_cat' );
			if ( $term instanceof WP_Term ) {
				$tids[] = (int) $term->term_id;
			}
		}
	}

	if ( taxonomy_exists( 'product_tag' ) ) {
		foreach ( nexxi_seo_cannibalizing_product_tag_slugs() as $tag_slug ) {
			$t = get_term_by( 'slug', $tag_slug, 'product_tag' );
			if ( $t instanceof WP_Term ) {
				$tids[] = (int) $t->term_id;
			}
		}
	}

	$cached = array_values( array_unique( array_filter( array_map( 'intval', $tids ) ) ) );
	return $cached;
}

/**
 * Kiểm tra ngữ cảnh request hiện tại có phải trang tiện ích, tác giả, tìm kiếm hoặc taxonomy rỗng/rác cần noindex,follow.
 *
 * @return bool
 */
function nexxi_seo_is_noindex_context() {
	if ( is_search() || is_author() || is_404() ) {
		return true;
	}
	if ( ( function_exists( 'is_cart' ) && is_cart() )
		|| ( function_exists( 'is_checkout' ) && is_checkout() )
		|| ( function_exists( 'is_account_page' ) && is_account_page() )
	) {
		return true;
	}
	if ( is_page( array( 'gio-hang', 'thanh-toan', 'tai-khoan', 'yeu-thich', 'sample-page' ) ) ) {
		return true;
	}
	if ( is_singular( 'post' ) ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post && 'hello-world' === $post->post_name ) {
			return true;
		}
	}
	if ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			if ( in_array( (int) $term->term_id, nexxi_seo_excluded_term_ids(), true ) ) {
				return true;
			}
			if ( in_array( $term->slug, array( 'uncategorized', 'chua-phan-loai' ), true ) ) {
				return true;
			}
			if ( 'product_tag' === $term->taxonomy && in_array( $term->slug, nexxi_seo_cannibalizing_product_tag_slugs(), true ) ) {
				return true;
			}
			if ( (int) $term->count <= 0 ) {
				global $wp_query;
				if ( ! $wp_query || (int) $wp_query->found_posts <= 0 ) {
					return true;
				}
			}
		}
	}
	return false;
}

/* ==========================================================================
 * 2. DATABASE MIGRATION (ONE-TIME P0) & YOAST INDEXABLE RESET
 * ========================================================================== */

/**
 * Bảng ánh xạ dự phòng cho các slug mã lô POS cũ từng xuất hiện trong /llms.txt sang URL & tiêu đề sạch hiện hành.
 *
 * @return array<string,array{url:string,title:string}>
 */
function nexxi_seo_llms_legacy_pos_map() {
	return array(
		'2503-8bo-gan-xop-new-york'                  => array(
			'url'   => home_url( '/san-pham/bo-thun-form-rong-be-trai-nexxi-set-bo-vai-gan-xop-ca-sau-phoi-vien-soc-outfit-the-thao-size-dai-25-50kg/' ),
			'title' => 'Bộ Thun Form Rộng Bé Trai NEXXI – Set Bộ Vải Gân Xốp Cá Sấu Phối Viền Sọc (25–50kg)',
		),
		'2503-2quan-jean-lung-ngo-ong-xep-ly'        => array(
			'url'   => home_url( '/san-pham/quan-jean-lung-ong-xep-ly-thoi-trang-cho-be-nexxi/' ),
			'title' => 'Quần Jean Lửng Ống Xếp Ly Thời Trang Cho Bé NEXXI',
		),
		'2501-2quan-kaki-lung-tui-hop-in-jf'         => array(
			'url'   => home_url( '/san-pham/quan-short-kaki-be-trai-nexxi-phoi-tui-hop-vai-kaki-cotton-mem-co-dan-cho-be-mac-di-hoc-di-choi/' ),
			'title' => 'Quần Short Kaki Bé Trai NEXXI Phối Túi Hộp Vải Kaki Cotton Mềm Co Giãn',
		),
	);
}

/**
 * Xây dựng nội dung /llms.txt chuẩn mực UTF-8 (100% URL sống 200 OK từ DB publish,
 * sạch pháp lý VN & đồng bộ đủ 6 ưu đãi chính thức, chấm dứt bản lỗi cũ Yoast v28.7).
 *
 * @return string
 */
function nexxi_seo_build_authoritative_llms_txt() {
	$home_url = function_exists( 'home_url' ) ? rtrim( (string) home_url( '/' ), '/' ) : 'https://nexxi.vn';
	$shop_url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : ( $home_url . '/cua-hang/' );
	if ( '' === $shop_url ) {
		$shop_url = $home_url . '/cua-hang/';
	}

	$lines   = array();
	$lines[] = '# NEXXI Kids Fashion';
	$lines[] = '';
	$lines[] = '> Thương hiệu thời trang trẻ em thiết kế nội địa Việt Nam mang cảm hứng Hàn Quốc tại ' . $home_url . ' (dải size tiêu chuẩn 1–16 từ 8–55kg, chủ lực 12–45kg và có dòng size đại tùy mẫu): đầm bé gái, chân váy, set phối, áo polo và đồ bộ bé trai chất vải mềm thoáng. Ưu đãi chính thức trên website: Giảm giá lên đến 40%, Freeship toàn quốc cho toàn bộ đơn đặt mua mới & đơn đổi/trả do lỗi nhà sản xuất, hỗ trợ xem hàng đồng kiểm cùng shipper, Đổi hàng trong vòng 15 ngày (hỗ trợ ship 1 chiều khi đổi size/màu/mẫu ngang hoặc hơn giá), Mua 2 sản phẩm giảm thêm 5%, Mua 3 sản phẩm giảm thêm 7%, Mua 4 sản phẩm giảm thêm 10%.';
	$lines[] = '';
	$lines[] = '- **Đơn vị chủ quản:** HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN';
	$lines[] = '- **Mã số thuế (MST) / Mã số HKD:** 079177011195';
	$lines[] = '- **Giấy chứng nhận ĐKHKD:** Đăng ký lần đầu 27/04/2016; thay đổi lần thứ 2: 17/11/2026 (Nơi cấp: Phòng Kinh tế, Hạ tầng và Đô thị Tân Sơn Nhì - TP. Hồ Chí Minh)';
	$lines[] = '- **Địa chỉ trụ sở:** 40 Phan Chu Trinh, Phường Tân Sơn Nhì, Thành phố Hồ Chí Minh';
	$lines[] = '- **Hotline/Zalo:** 0942 958 091 | **Email:** nexxivinhomes@gmail.com';
	$lines[] = '';

	// 1. Trang Chính & Chính Sách (8 trang sống).
	$lines[] = '## Trang Chính & Chính Sách';
	$lines[] = '- [Trang chủ NEXXI Kids Fashion](' . $home_url . '/): Bộ sưu tập thời trang trẻ em thiết kế và bảng quy đổi size theo cân nặng – chiều cao.';
	$lines[] = '- [Cửa Hàng NEXXI Kids](' . trailingslashit( $shop_url ) . '): Toàn bộ danh mục quần áo bé gái và bé trai thiết kế đang mở bán.';

	$static_pages = array(
		'gioi-thieu'         => array( 'Giới Thiệu NEXXI Kids', 'Thông tin thương hiệu, tiêu chuẩn thiết kế và chương trình thành viên NEXXI Club.' ),
		'doi-tra'            => array( 'Chính Sách Đổi Trả 15 Ngày', 'Xem hàng đồng kiểm cùng shipper trước khi nhận; sau khi nhận hỗ trợ đổi size/màu/SP ngang hoặc hơn giá trong 15 ngày (NEXXI lên đơn đổi, hỗ trợ ship 1 chiều; miễn phí 2 chiều và hoàn tiền khi lỗi NSX/giao nhầm/thiếu hoặc hết hàng đổi).' ),
		'van-chuyen'         => array( 'Chính Sách Vận Chuyển', 'Miễn phí vận chuyển (Freeship) toàn quốc cho toàn bộ đơn đặt mua mới trên website và đơn đổi/trả do lỗi nhà sản xuất; hỗ trợ xem hàng đồng kiểm cùng shipper.' ),
		'lien-he'            => array( 'Liên Hệ Với NEXXI', 'Hotline/Zalo tư vấn size 0942 958 091 (8h00–17h00 hằng ngày).' ),
		'chinh-sach-bao-mat' => array( 'Chính Sách Bảo Mật Thông Tin & Quyền Riêng Tư', 'Cam kết bảo vệ dữ liệu cá nhân theo Luật số 91/2025/QH15 và Nghị định 356/2025/NĐ-CP.' ),
		'dieu-khoan-su-dung' => array( 'Điều Khoản Sử Dụng', 'Quy định giao dịch trực tuyến minh bạch trên nexxi.vn.' ),
	);
	foreach ( $static_pages as $slug => $meta ) {
		$page_obj = function_exists( 'get_page_by_path' ) ? get_page_by_path( $slug, OBJECT, 'page' ) : null;
		if ( $page_obj instanceof WP_Post && 'publish' === $page_obj->post_status ) {
			$url     = (string) get_permalink( $page_obj->ID );
			$lines[] = '- [' . $meta[0] . '](' . $url . '): ' . $meta[1];
		} elseif ( ! function_exists( 'get_page_by_path' ) ) {
			$lines[] = '- [' . $meta[0] . '](' . $home_url . '/' . $slug . '/): ' . $meta[1];
		}
	}

	// 2. Danh Mục Sản Phẩm Sống (từ DB product_cat count > 0, loại trừ danh mục rỗng/ẩn).
	$lines[]  = '';
	$lines[]  = '## Danh Mục Sản Phẩm Sống';
	$cat_desc = array(
		'trang-phuc-be-gai'             => array( 'Trang Phục Bé Gái', 'Tổng hợp váy đầm, chân váy, áo kiểu và đồ bộ bé gái.' ),
		'vay-dam'                       => array( 'Váy Đầm Bé Gái', 'Đầm thiết kế mặc đi học, dạo phố và dự tiệc.' ),
		'bo-quan-ao'                    => array( 'Bộ Quần Áo Bé Gái', 'Set đồ và bộ quần áo phối sẵn tiện lợi cho bé gái.' ),
		'chan-vay-trang-phuc-be-gai'    => array( 'Chân Váy Bé Gái', 'Chân váy xếp ly, chân váy caro và set chân váy cho bé gái.' ),
		'quan-trang-phuc-be-gai'        => array( 'Quần Bé Gái', 'Quần dài ống suông, quần jean và quần mặc đi học cho bé gái.' ),
		'trang-phuc-be-trai'            => array( 'Trang Phục Bé Trai', 'Tổng hợp áo polo, áo phông, quần short và đồ bộ bé trai.' ),
		'bo-quan-ao-trang-phuc-be-trai' => array( 'Bộ Quần Áo Bé Trai', 'Đồ bộ thun cotton thoáng mát, có các mẫu size đại cho bé trai.' ),
		'ao-polo'                       => array( 'Áo Polo Bé Trai', 'Áo thun cổ bẻ lịch sự mặc đi học và đi chơi.' ),
		'quan-dui'                      => array( 'Quần Đùi Bé Trai', 'Quần short kaki, quần lửng co giãn thoải mái cho bé vận động.' ),
	);
	$blocked_cat_slugs = array( 'chua-phan-loai', 'uncategorized', 'hang-tang', 'hop-qua' );
	$cat_lines         = array();

	if ( function_exists( 'taxonomy_exists' ) && taxonomy_exists( 'product_cat' ) && function_exists( 'get_terms' ) ) {
		$excluded_tids = function_exists( 'nexxi_seo_excluded_term_ids' ) ? nexxi_seo_excluded_term_ids() : array();
		$live_terms    = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'exclude'    => $excluded_tids,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);
		if ( is_array( $live_terms ) && ! is_wp_error( $live_terms ) ) {
			$by_slug = array();
			foreach ( $live_terms as $term ) {
				if ( ! ( $term instanceof WP_Term ) || (int) $term->count <= 0 ) {
					continue;
				}
				if ( in_array( $term->slug, $blocked_cat_slugs, true ) ) {
					continue;
				}
				$by_slug[ $term->slug ] = $term;
			}
			// Xuất trước 9 danh mục trọng tâm theo thứ tự ưu tiên, sau đó các danh mục sống còn lại (tối đa 20 mục).
			$ordered_slugs = array_values( array_unique( array_merge( array_keys( $cat_desc ), array_keys( $by_slug ) ) ) );
			foreach ( $ordered_slugs as $c_slug ) {
				if ( ! isset( $by_slug[ $c_slug ] ) || count( $cat_lines ) >= 20 ) {
					continue;
				}
				$term = $by_slug[ $c_slug ];
				$link = get_term_link( $term );
				if ( is_wp_error( $link ) || ! is_string( $link ) || '' === $link ) {
					continue;
				}
				if ( isset( $cat_desc[ $c_slug ] ) ) {
					$cat_lines[] = '- [' . $cat_desc[ $c_slug ][0] . '](' . $link . '): ' . $cat_desc[ $c_slug ][1];
				} else {
					$label = nexxi_seo_format_term_name( $term->name );
					if ( '' !== $label ) {
						$cat_lines[] = '- [' . $label . '](' . $link . '): Danh mục ' . mb_strtolower( $label, 'UTF-8' ) . ' thiết kế NEXXI Kids.';
					}
				}
			}
		}
	}
	if ( empty( $cat_lines ) ) {
		$fallback_paths = array(
			'trang-phuc-be-gai'             => '/danh-muc-san-pham/trang-phuc-be-gai/',
			'vay-dam'                       => '/danh-muc-san-pham/trang-phuc-be-gai/vay-dam/',
			'bo-quan-ao'                    => '/danh-muc-san-pham/trang-phuc-be-gai/bo-quan-ao/',
			'chan-vay-trang-phuc-be-gai'    => '/danh-muc-san-pham/trang-phuc-be-gai/chan-vay-trang-phuc-be-gai/',
			'quan-trang-phuc-be-gai'        => '/danh-muc-san-pham/trang-phuc-be-gai/quan-trang-phuc-be-gai/',
			'trang-phuc-be-trai'            => '/danh-muc-san-pham/trang-phuc-be-trai/',
			'bo-quan-ao-trang-phuc-be-trai' => '/danh-muc-san-pham/trang-phuc-be-trai/bo-quan-ao-trang-phuc-be-trai/',
			'ao-polo'                       => '/danh-muc-san-pham/trang-phuc-be-trai/ao-polo/',
			'quan-dui'                      => '/danh-muc-san-pham/trang-phuc-be-trai/quan-dui/',
		);
		foreach ( $cat_desc as $c_slug => $meta ) {
			$cat_lines[] = '- [' . $meta[0] . '](' . $home_url . $fallback_paths[ $c_slug ] . '): ' . $meta[1];
		}
	}
	$lines = array_merge( $lines, $cat_lines );

	// 3. Cẩm Nang Chọn Đồ Cho Bé (Chuyên mục + Bài Pillar + 8 bài Blog gần đây đang publish).
	$lines[] = '';
	$lines[] = '## Cẩm Nang Chọn Đồ Cho Bé';

	$guide_cat_url = $home_url . '/category/cam-nang-chon-do-cho-be/';
	if ( function_exists( 'get_category_by_slug' ) ) {
		$gcat = get_category_by_slug( 'cam-nang-chon-do-cho-be' );
		if ( $gcat instanceof WP_Term ) {
			$glink = get_category_link( (int) $gcat->term_id );
			if ( is_string( $glink ) && '' !== $glink ) {
				$guide_cat_url = $glink;
			}
		}
	}
	$lines[] = '- [Chuyên mục Cẩm Nang Chọn Đồ Cho Bé](' . $guide_cat_url . '): Tuyển tập bài viết hướng dẫn chọn size, chất vải và phối đồ từ Ban Biên Tập Thiết Kế NEXXI Kids.';

	$pillar_id   = 0;
	$blog_lines  = array();
	$pillar_slug = 'cach-chon-quan-ao-tre-em-mem-mat-chuan-size-12-50kg';
	if ( function_exists( 'get_page_by_path' ) ) {
		$pillar = get_page_by_path( $pillar_slug, OBJECT, 'post' );
		if ( $pillar instanceof WP_Post && 'publish' === $pillar->post_status ) {
			$pillar_id    = (int) $pillar->ID;
			$blog_lines[] = '- [Cách Chọn Quần Áo Trẻ Em Mềm Mát, Chuẩn Size 12–50kg](' . (string) get_permalink( $pillar_id ) . '): Cẩm nang trụ cột tra bảng kích cỡ theo cân nặng – chiều cao và chọn vải thoáng khí.';
		}
	}
	if ( function_exists( 'get_posts' ) ) {
		$recent_posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 8,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'post__not_in'   => $pillar_id > 0 ? array( $pillar_id ) : array(),
			)
		);
		if ( is_array( $recent_posts ) ) {
			foreach ( $recent_posts as $bp ) {
				if ( ! ( $bp instanceof WP_Post ) || 'hello-world' === $bp->post_name ) {
					continue;
				}
				$b_title = nexxi_seo_clean_product_title( $bp->post_title );
				$b_url   = (string) get_permalink( $bp->ID );
				if ( '' !== $b_title && '' !== $b_url ) {
					$blog_lines[] = '- [' . $b_title . '](' . $b_url . ')';
				}
			}
		}
	}
	if ( empty( $blog_lines ) ) {
		$blog_lines[] = '- [Cách Chọn Quần Áo Trẻ Em Mềm Mát, Chuẩn Size 12–50kg](' . $home_url . '/' . $pillar_slug . '/): Cẩm nang trụ cột tra bảng kích cỡ theo cân nặng – chiều cao và chọn vải thoáng khí.';
		$blog_lines[] = '- [Bí Quyết Chọn Quần Áo Thấm Mồ Hôi Lưng Thoáng Mát Cho Bé](' . $home_url . '/bi-quyet-chon-quan-ao-tham-mo-hoi-lung-thoang-mat-cho-be/): Kinh nghiệm chọn vải cotton, đũi, tole thoáng nhẹ mùa nắng.';
		$blog_lines[] = '- [Bảng Size Quần Áo Bé Cao Gầy Đủ Chiều Dài Không Rộng Eo](' . $home_url . '/bang-size-quan-ao-be-cao-gay-du-chieu-dai-khong-rong-eo/): Mẹo chọn phom dáng vừa vặn cho bé vóc dáng cao mảnh.';
	}
	$lines = array_merge( $lines, $blog_lines );

	// 4. Optional.
	$lines[] = '';
	$lines[] = '## Optional';
	$lines[] = '- [XML Sitemap Index](' . $home_url . '/sitemap_index.xml): Bản đồ đầy đủ các trang, sản phẩm, danh mục sống và bài viết trên nexxi.vn.';
	$lines[] = '- [WooCommerce Store API (Public Read-Only)](' . $home_url . '/wp-json/wc/store/v1/products): Dữ liệu JSON danh mục sản phẩm công khai (chỉ đọc).';

	return implode( "\n", $lines ) . "\n";
}

/**
 * Ghi bản /llms.txt chuẩn sạch trực tiếp ra ABSPATH . 'llms.txt' và tắt cờ enable_llms_txt của Yoast
 * để ngăn Yoast cron v28.7 ghi đè ngược bản cũ chứa link 404/301.
 *
 * @return bool True nếu ghi tệp thành công.
 */
function nexxi_seo_write_authoritative_llms_txt() {
	if ( function_exists( 'get_option' ) && function_exists( 'update_option' ) ) {
		$wpseo = get_option( 'wpseo' );
		if ( is_array( $wpseo ) && ! empty( $wpseo['enable_llms_txt'] ) ) {
			$wpseo['enable_llms_txt'] = false;
			update_option( 'wpseo', $wpseo );
		}
	}
	if ( ! defined( 'ABSPATH' ) ) {
		return false;
	}
	$content   = nexxi_seo_build_authoritative_llms_txt();
	$llms_file = ABSPATH . 'llms.txt';
	$dir       = dirname( $llms_file );
	if ( ( is_file( $llms_file ) && ! is_writable( $llms_file ) ) || ( ! is_file( $llms_file ) && ! is_writable( $dir ) ) ) {
		return false;
	}
	$written = @file_put_contents( $llms_file, $content, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	return false !== $written;
}

/**
 * Tương thích ngược cho mọi hàm gọi cũ: ghi lại bản /llms.txt chuẩn sạch từ dữ liệu publish thực tế.
 *
 * @param bool $schedule_yoast_rebuild Giữ tham số tương thích (không lên lịch cron Yoast ghi đè nữa).
 */
function nexxi_seo_sanitize_physical_llms_txt( $schedule_yoast_rebuild = false ) {
	unset( $schedule_yoast_rebuild );
	nexxi_seo_write_authoritative_llms_txt();
}

// Hậu xử lý tự động (priority 9999) nếu bất kỳ hook Yoast SEO nào cố tái tạo llms.txt & tự động làm mới khi nâng phiên bản theme.
add_action( 'wpseo_llms_txt_population', 'nexxi_seo_write_authoritative_llms_txt', 9999 );
add_action( 'wpseo_populate_llms_txt', 'nexxi_seo_write_authoritative_llms_txt', 9999 );
add_action(
	'init',
	static function () {
		if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$target_ver = defined( 'NEXXI_KIDS_VERSION' ) ? NEXXI_KIDS_VERSION : '1.1.17';
		if ( get_option( 'nexxi_seo_llms_refreshed_ver' ) !== $target_ver ) {
			update_option( 'nexxi_seo_llms_refreshed_ver', $target_ver, true );
			nexxi_seo_write_authoritative_llms_txt();
		}
	},
	25
);

// Fallback trực tiếp qua template_redirect nếu tệp vật lý ABSPATH . 'llms.txt' không ghi được hoặc request đi vào PHP.
add_action(
	'template_redirect',
	static function () {
		if ( is_admin() || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$req_path = rawurldecode( (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! preg_match( '#^/llms\.txt$#i', $req_path ) ) {
			return;
		}
		$content = nexxi_seo_build_authoritative_llms_txt();
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Cache-Control: public, max-age=3600' );
			header( 'X-LiteSpeed-Cache-Control: public,max-age=3600' );
		}
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	},
	0
);

/**
 * Xóa sạch bảng bộ nhớ đệm wp_yoast_indexable, wp_yoast_indexable_hierarchy & Sitemap cache
 * để Yoast SEO tự động xây lại URL canonical, breadcrumb và dữ liệu /llms.txt mới nhất.
 */
function nexxi_seo_reset_yoast_indexables() {
	global $wpdb;

	$idx_table  = $wpdb->prefix . 'yoast_indexable';
	$hier_table = $wpdb->prefix . 'yoast_indexable_hierarchy';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $idx_table ) ) === $idx_table ) {
		$wpdb->query( "TRUNCATE TABLE `{$idx_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hier_table ) ) === $hier_table ) {
		$wpdb->query( "TRUNCATE TABLE `{$hier_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	// Xóa toàn bộ bộ đếm indexable và transient cache XML Sitemap của Yoast.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE 'wpseo_total_unindexed_%'
		    OR option_name LIKE '_transient_wpseo_total_unindexed_%'
		    OR option_name LIKE '_transient_timeout_wpseo_total_unindexed_%'
		    OR option_name LIKE '_transient_wpseo_sitemap_%'
		    OR option_name LIKE '_transient_timeout_wpseo_sitemap_%'"
	);

	delete_option( 'wpseo_indexables_indexation_completed' );
	delete_transient( 'wpseo_sitemap_cache_validator_global' );

	if ( class_exists( 'WPSEO_Sitemaps_Cache' ) && method_exists( 'WPSEO_Sitemaps_Cache', 'clear' ) ) {
		WPSEO_Sitemaps_Cache::clear();
	}

	// Làm sạch tức thì file vật lý llms.txt và đặt lịch cron Yoast tái tạo /llms.txt.
	nexxi_seo_sanitize_physical_llms_txt();
}

// Tự động dọn sạch bảng yoast_indexable mỗi khi Nexxi_SKU_SEO_Sync chạy đồng bộ hàng loạt.
add_action( 'add_option_nexxi_sku_seo_last_report', 'nexxi_seo_reset_yoast_indexables', 20, 0 );
add_action( 'update_option_nexxi_sku_seo_last_report', 'nexxi_seo_reset_yoast_indexables', 20, 0 );

/**
 * Làm mới dòng yoast_indexable của từng sản phẩm lẻ khi đồng bộ từ Pancake POS.
 *
 * @param int    $meta_id   ID bản ghi postmeta.
 * @param int    $object_id ID sản phẩm.
 * @param string $meta_key  Tên khóa meta.
 */
function nexxi_seo_invalidate_single_product_indexable( $meta_id, $object_id, $meta_key ) {
	if ( '_nexxi_sku_seo_ver' !== $meta_key || ! empty( $GLOBALS['nexxi_bulk_syncing'] ) ) {
		return;
	}
	$post_id = (int) $object_id;
	if ( $post_id <= 0 ) {
		return;
	}
	global $wpdb;
	$idx_table = $wpdb->prefix . 'yoast_indexable';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $idx_table ) ) === $idx_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			$idx_table,
			array(
				'object_id'   => $post_id,
				'object_type' => 'post',
			),
			array( '%d', '%s' )
		);
	}
}
add_action( 'added_post_meta', 'nexxi_seo_invalidate_single_product_indexable', 20, 3 );
add_action( 'updated_post_meta', 'nexxi_seo_invalidate_single_product_indexable', 20, 3 );

/**
 * Migration 1 lần khắc phục toàn bộ các lỗi P0 #1, P0 #3, P0 #4, P0 #5 ở tầng cơ sở dữ liệu.
 */
function nexxi_seo_run_p0_migration() {
	global $wpdb;

	// 1. Xóa vĩnh viễn bài viết mẫu /hello-world/ và trang mẫu /sample-page/ (mọi trạng thái).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$trash_ids = $wpdb->get_col(
		"SELECT ID FROM {$wpdb->posts}
		 WHERE ( post_type = 'post' AND post_name IN ('hello-world', 'hello-world__trashed') )
		    OR ( post_type = 'page' AND post_name IN ('sample-page', 'sample-page__trashed') )"
	);
	foreach ( (array) $trash_ids as $tid ) {
		$tid = (int) $tid;
		if ( $tid > 0 ) {
			wp_delete_post( $tid, true );
		}
	}

	// 2. Đặt noindex trong postmeta cho tất cả các trang tiện ích: Giỏ hàng, Thanh toán, Tài khoản, Yêu thích.
	$util_ids = array();
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $wc_key ) {
			$pid = (int) wc_get_page_id( $wc_key );
			if ( $pid > 0 ) {
				$util_ids[] = $pid;
			}
		}
	}
	foreach ( array( 'gio-hang', 'thanh-toan', 'tai-khoan', 'yeu-thich' ) as $slug ) {
		$p = get_page_by_path( $slug, OBJECT, 'page' );
		if ( $p instanceof WP_Post ) {
			$util_ids[] = (int) $p->ID;
		}
	}
	foreach ( array_unique( array_filter( $util_ids ) ) as $uid ) {
		update_post_meta( $uid, '_yoast_wpseo_meta-robots-noindex', '1' );
		update_post_meta( $uid, '_yoast_wpseo_meta-robots-nofollow', '0' );
		update_post_meta( $uid, '_nexxi_seo_robots', 'noindex,follow' );
	}

	// 3. Cập nhật wpseo_titles: tắt Author Archives (xóa author-sitemap.xml & chống lộ user admin) + gỡ chữ "Lưu trữ ".
	$wpseo_titles = get_option( 'wpseo_titles' );
	if ( is_array( $wpseo_titles ) ) {
		$wpseo_titles['disable-author']       = true;
		$wpseo_titles['noindex-author-wpseo'] = true;

		foreach ( array( 'title-tax-product_cat', 'title-tax-product_tag', 'title-cat', 'title-tag', 'title-ptarchive-product' ) as $tkey ) {
			if ( ! empty( $wpseo_titles[ $tkey ] ) && is_string( $wpseo_titles[ $tkey ] ) ) {
				$wpseo_titles[ $tkey ] = trim( (string) preg_replace( '/^Lưu\s+trữ\s+/iu', '', $wpseo_titles[ $tkey ] ) );
			}
		}
		update_option( 'wpseo_titles', $wpseo_titles );
	}

	// 4. Đặt wpseo_noindex = 'noindex' cho uncategorized & chua-phan-loai; gỡ liên kết thừa chua-phan-loai.
	$tax_meta = get_option( 'wpseo_taxonomy_meta', array() );
	if ( ! is_array( $tax_meta ) ) {
		$tax_meta = array();
	}

	$cat_noindex_ids = array();
	$uncat_term      = get_term_by( 'slug', 'uncategorized', 'category' );
	if ( $uncat_term instanceof WP_Term ) {
		$cat_noindex_ids[] = (int) $uncat_term->term_id;
	}
	$def_cat_id = (int) get_option( 'default_category' );
	if ( $def_cat_id > 0 ) {
		$def_cat_obj = get_term( $def_cat_id, 'category' );
		if ( $def_cat_obj instanceof WP_Term && in_array( $def_cat_obj->slug, array( 'uncategorized', 'chua-phan-loai' ), true ) ) {
			$cat_noindex_ids[] = $def_cat_id;
		}
	}
	foreach ( array_unique( $cat_noindex_ids ) as $cid ) {
		if ( ! isset( $tax_meta['category'][ $cid ] ) || ! is_array( $tax_meta['category'][ $cid ] ) ) {
			$tax_meta['category'][ $cid ] = array();
		}
		$tax_meta['category'][ $cid ]['wpseo_noindex']   = 'noindex';
		$tax_meta['category'][ $cid ]['wpseo_canonical'] = '';
	}

	$pcat_default_ids = array();
	if ( taxonomy_exists( 'product_cat' ) ) {
		$def_pcat_id = (int) get_option( 'default_product_cat' );
		if ( $def_pcat_id > 0 ) {
			$pcat_default_ids[] = $def_pcat_id;
		}
		foreach ( array( 'chua-phan-loai', 'uncategorized' ) as $pslug ) {
			$pterm = get_term_by( 'slug', $pslug, 'product_cat' );
			if ( $pterm instanceof WP_Term ) {
				$pcat_default_ids[] = (int) $pterm->term_id;
			}
		}
		$pcat_default_ids = array_values( array_unique( array_filter( $pcat_default_ids ) ) );

		foreach ( $pcat_default_ids as $pcid ) {
			if ( ! isset( $tax_meta['product_cat'][ $pcid ] ) || ! is_array( $tax_meta['product_cat'][ $pcid ] ) ) {
				$tax_meta['product_cat'][ $pcid ] = array();
			}
			$tax_meta['product_cat'][ $pcid ]['wpseo_noindex']   = 'noindex';
			$tax_meta['product_cat'][ $pcid ]['wpseo_canonical'] = '';
		}

		// Gỡ chua-phan-loai khỏi mọi sản phẩm publish đã thuộc ít nhất 1 danh mục thật khác.
		if ( ! empty( $pcat_default_ids ) ) {
			$in_placeholders = implode( ',', array_fill( 0, count( $pcat_default_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$prod_ids_in_def = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT p.ID
					 FROM {$wpdb->posts} p
					 INNER JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
					 INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
					 WHERE p.post_type = 'product'
					   AND p.post_status = 'publish'
					   AND tt.taxonomy = 'product_cat'
					   AND tt.term_id IN ({$in_placeholders})",
					$pcat_default_ids
				)
			);
			$detached_any = false;
			foreach ( (array) $prod_ids_in_def as $prod_id ) {
				$prod_id  = (int) $prod_id;
				$all_cats = wp_get_object_terms( $prod_id, 'product_cat', array( 'fields' => 'ids' ) );
				if ( is_wp_error( $all_cats ) || empty( $all_cats ) ) {
					continue;
				}
				$real_cats = array_diff( array_map( 'intval', $all_cats ), $pcat_default_ids );
				if ( count( $real_cats ) >= 1 ) {
					wp_remove_object_terms( $prod_id, $pcat_default_ids, 'product_cat' );
					$detached_any = true;
				}
			}
			if ( $detached_any ) {
				wp_update_term_count_now( $pcat_default_ids, 'product_cat' );
			}
		}
	}
	update_option( 'wpseo_taxonomy_meta', $tax_meta );

	// 5. Xóa canonical cũ sai trong postmeta (nếu có) & chuẩn hóa "7 ngày" -> "15 ngày" trong meta description đã lưu.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		"DELETE FROM {$wpdb->postmeta}
		 WHERE meta_key IN ('_yoast_wpseo_canonical', '_nexxi_seo_canonical', 'rank_math_canonical_url')
		   AND ( meta_value LIKE '%?product_cat=%' OR meta_value REGEXP '/[0-9]{3,4}-[0-9]+' )"
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$desc_rows = $wpdb->get_results(
		"SELECT meta_id, meta_value FROM {$wpdb->postmeta}
		 WHERE meta_key IN ('_nexxi_seo_desc', '_yoast_wpseo_metadesc', 'rank_math_description', '_nexxi_og_desc', '_yoast_wpseo_opengraph-description')
		   AND meta_value LIKE '%7 ngày%'"
	);
	foreach ( (array) $desc_rows as $drow ) {
		$fixed = nexxi_seo_normalize_return_policy_text( $drow->meta_value );
		if ( $fixed !== $drow->meta_value ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$wpdb->postmeta,
				array( 'meta_value' => $fixed ),
				array( 'meta_id' => (int) $drow->meta_id ),
				array( '%s' ),
				array( '%d' )
			);
		}
	}

	// Xóa giá trị mặc định cũ của home-categories__t3 trong Studio nếu chưa chỉnh sửa riêng để H1 mới hiển thị chuẩn.
	$studio_saved = get_theme_mod( 'nexxi_studio', array() );
	if ( is_array( $studio_saved ) && isset( $studio_saved['home-categories__t3'] ) && 'Chọn Đồ Chuẩn Xinh Theo Độ Tuổi' === trim( (string) $studio_saved['home-categories__t3'] ) ) {
		unset( $studio_saved['home-categories__t3'] );
		set_theme_mod( 'nexxi_studio', $studio_saved );
	}

	// Reset bộ nhớ đệm danh sách ID trong request, xóa sạch bảng Yoast Indexables và làm sạch tức thì llms.txt.
	nexxi_seo_utility_page_ids( true );
	nexxi_seo_excluded_term_ids( true );
	nexxi_seo_reset_yoast_indexables();
	nexxi_seo_sanitize_physical_llms_txt();
}

/* ==========================================================================
 * 3. RUNTIME HTTP STATUS, FEED CLEANUP & LEGACY HARAVAN/SAPO ROUTER
 * ========================================================================== */

// Tắt đoán mò 404 sai đích của WordPress (ngăn /chan-vay hoặc slug cũ nhảy bừa sang 1 sản phẩm ngẫu nhiên).
add_filter( 'do_redirect_guess_404_permalink', '__return_false', 99 );

// Gỡ bỏ toàn bộ thẻ <link rel="alternate" type="application/rss+xml"> dư thừa khỏi <head> (~382 feed endpoints).
add_action(
	'after_setup_theme',
	static function () {
		remove_theme_support( 'automatic-feed-links' );
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
	},
	99
);
add_filter( 'feed_links_show_posts_feed', '__return_false', 99 );
add_filter( 'feed_links_show_comments_feed', '__return_false', 99 );
add_filter( 'post_comments_feed_link', '__return_empty_string', 99 );

/**
 * Xuất phản hồi chuẩn HTTP 410 Gone kèm X-Robots-Tag: noindex, nofollow để Google rút nhanh khỏi chỉ mục.
 */
function nexxi_seo_send_410_gone() {
	global $wp_query;
	if ( $wp_query instanceof WP_Query ) {
		$wp_query->set_404();
	}
	status_header( 410 );
	nocache_headers();
	if ( ! headers_sent() ) {
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, nofollow', true );
	}
	$home_href = esc_url( home_url( '/' ) );
	$shop_href = esc_url( function_exists( 'nexxi_kids_shop_url' ) ? nexxi_kids_shop_url() : home_url( '/cua-hang/' ) );
	echo '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
		. '<meta name="robots" content="noindex, nofollow">'
		. '<title>410 Gone – Nội dung không còn tồn tại | NEXXI Kids</title>'
		. '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#fbf9f5;color:#031444;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;text-align:center}.box{max-width:460px;background:#fff;padding:32px;border-radius:24px;box-shadow:0 12px 32px rgba(3,20,68,.06)}h1{font-size:22px;margin:0 0 10px}p{font-size:15px;color:#45464f;line-height:1.6;margin:0 0 20px}.btns{display:flex;gap:12px;justify-content:center;flex-wrap:wrap}a{text-decoration:none;padding:10px 20px;border-radius:999px;font-weight:700;font-size:14px}.p{background:#ae3115;color:#fff}.s{background:#f5f3ef;color:#031444}</style>'
		. '</head><body><main class="box"><h1>Trang này đã ngừng phục vụ vĩnh viễn (410)</h1>'
		. '<p>Đường dẫn hoặc dòng sản phẩm cũ không còn tồn tại trên hệ thống NEXXI Kids Fashion. Mời ba mẹ khám phá các mẫu thiết kế mới cho bé yêu.</p>'
		. '<div class="btns"><a class="p" href="' . $home_href . '">Về Trang Chủ</a><a class="s" href="' . $shop_href . '">Xem Cửa Hàng</a></div>'
		. '</main></body></html>';
	exit;
}

/**
 * Bảng ánh xạ tường minh 1-đối-1 cho 9 mẫu sản phẩm di sản Haravan/Sapo hiện vẫn đang mở bán
 * trên WooCommerce nhưng khác biến thể chính tả/cấu trúc slug (hotrend/hottrend, sn/sat-nach, ta-cheo/ta-xeo...).
 *
 * @return array<string, array{sku: string, slug: string}>
 */
function nexxi_seo_explicit_legacy_product_map() {
	return array(
		'bo-ao-thun-form-rong-quan-legging-dui-in-hinh-no-va-kuromi-hotrend-cho-be-gai' => array(
			'sku'  => '2QLOAI201',
			'slug' => 'bo-ao-thun-form-rong-quan-legging-dui-in-hinh-no-va-kuromi-hottrend-cho-be-gai',
		),
		'ao-thun-sat-nach-be-trai-in-nhieu-hinh'                                        => array(
			'sku'  => '2TTNSNH01',
			'slug' => 'ao-thun-trang-sat-nach-nhieu-hinh-nexxi',
		),
		'chan-vay-thun-xep-ly-be-gai-kuromi'                                            => array(
			'sku'  => '2VTXIK301',
			'slug' => 'chan-vay-thun-xep-ly-in-kuromi-3-nexxi',
		),
		'2404-8ao-thun-gan-sn-croptop-los-angeles'                                      => array(
			'sku'  => '2TGSCLA01',
			'slug' => 'ao-thun-gan-sat-nach-croptop-los-angeles-nexxi',
		),
		'ao-thun-gan-sn-croptop-los-angeles'                                            => array(
			'sku'  => '2TGSCLA01',
			'slug' => 'ao-thun-gan-sat-nach-croptop-los-angeles-nexxi',
		),
		'ao-thun-co-be-hoa-tiet-khung-long-be-trai'                                     => array(
			'sku'  => '2TCBKLN01',
			'slug' => 'ao-polo-be-trai-nexxi-ao-thun-co-be-hoa-tiet-khung-long-explorer-new-sieu-hot',
		),
		'ao-thun-polo-be-trai-in-hoa-tiet-khung-long'                                   => array(
			'sku'  => '2TCBKLN01',
			'slug' => 'ao-polo-be-trai-nexxi-ao-thun-co-be-hoa-tiet-khung-long-explorer-new-sieu-hot',
		),
		'chan-vay-jean-cotton-xep-ly-be-gai'                                            => array(
			'sku'  => '2VJCXLFDT01',
			'slug' => 'chan-vay-jean-xep-ly-form-dai-be-gai-jean-cotton-mem-min-lung-thun-co-gian-co-chip-nexxi',
		),
		'quan-legging-dui-nexxi-cho-be-in-hinh-kuromi-sieu-co-dan-thoang-mat'           => array(
			'sku'  => '2LDIK01',
			'slug' => 'quan-legging-dui-nexxi-cho-be-in-hinh-kuromi-sieu-co-dan-thoang-mat-nexxi',
		),
		'ao-thun-polo-be-trai-in-hoa-tiet-bien-nexxi'                                   => array(
			'sku'  => '2TCBHTBH01',
			'slug' => 'ao-polo-be-trai-nexxi-thun-ca-sau-co-gian-4-chieu-tham-hut-mo-hoi-in-hoa-tiet-bien-cho-be-12-50kg',
		),
		'ao-thun-polo-be-trai-in-hoa-tiet-bien'                                         => array(
			'sku'  => '2TCBHTBH01',
			'slug' => 'ao-polo-be-trai-nexxi-thun-ca-sau-co-gian-4-chieu-tham-hut-mo-hoi-in-hoa-tiet-bien-cho-be-12-50kg',
		),
		'quan-vay-kaki-tui-hop-ta-cheo-be-gai-1'                                        => array(
			'sku'  => '2VKTKPT01',
			'slug' => 'quan-vay-kaki-be-gai-nexxi-kaki-lung-thun-ta-xeo-phoi-tui-hop-hot-trend',
		),
		'quan-vay-kaki-tui-hop-ta-cheo-be-gai'                                          => array(
			'sku'  => '2VKTKPT01',
			'slug' => 'quan-vay-kaki-be-gai-nexxi-kaki-lung-thun-ta-xeo-phoi-tui-hop-hot-trend',
		),
	);
}

/**
 * Tìm URL sản phẩm đang publish tương ứng với slug di sản (khớp bảng 1-đối-1 theo slug/SKU,
 * khớp tự động post_name sau khi bóc hậu tố -1/-2 hoặc tiền tố mã POS, và khớp _wp_old_slug).
 *
 * @param string $raw_slug Slug sản phẩm cũ.
 * @return string URL chuẩn hoặc chuỗi rỗng nếu sản phẩm đã ngừng kinh doanh.
 */
function nexxi_seo_resolve_live_product_by_legacy_slug( $raw_slug ) {
	global $wpdb;

	$slug = sanitize_title( rawurldecode( trim( (string) $raw_slug, '/' ) ) );
	if ( '' === $slug ) {
		return '';
	}

	$no_num     = (string) preg_replace( '/-\d+$/', '', $slug );
	$no_pos     = (string) preg_replace( '/^\d{3,4}-\d*-?/', '', $no_num );
	$no_nexxi   = (string) preg_replace( '/-nexxi$/', '', $no_pos );
	$with_nexxi = '' !== $no_nexxi ? $no_nexxi . '-nexxi' : '';

	$explicit_map = nexxi_seo_explicit_legacy_product_map();
	foreach ( array_unique( array_filter( array( $slug, $no_num, $no_pos, $no_nexxi ) ) ) as $lookup_key ) {
		if ( ! isset( $explicit_map[ $lookup_key ] ) ) {
			continue;
		}
		$target = $explicit_map[ $lookup_key ];
		if ( ! empty( $target['slug'] ) ) {
			$post_obj = get_page_by_path( $target['slug'], OBJECT, 'product' );
			if ( $post_obj instanceof WP_Post && 'publish' === $post_obj->post_status ) {
				$plink = get_permalink( $post_obj->ID );
				if ( is_string( $plink ) && '' !== $plink ) {
					return $plink;
				}
			}
		}
		if ( ! empty( $target['sku'] ) && function_exists( 'wc_get_product_id_by_sku' ) ) {
			$sku_pid = (int) wc_get_product_id_by_sku( $target['sku'] );
			if ( $sku_pid > 0 && 'publish' === get_post_status( $sku_pid ) ) {
				$plink = get_permalink( $sku_pid );
				if ( is_string( $plink ) && '' !== $plink ) {
					return $plink;
				}
			}
		}
	}

	$candidates = array_values( array_unique( array_filter( array( $slug, $no_num, $no_pos, $with_nexxi, $no_nexxi ) ) ) );
	foreach ( $candidates as $cand ) {
		$post_obj = get_page_by_path( $cand, OBJECT, 'product' );
		if ( $post_obj instanceof WP_Post && 'publish' === $post_obj->post_status ) {
			$plink = get_permalink( $post_obj->ID );
			if ( is_string( $plink ) && '' !== $plink ) {
				return $plink;
			}
		}
	}

	if ( ! empty( $candidates ) && ( $wpdb instanceof wpdb ) ) {
		$placeholders = implode( ',', array_fill( 0, count( $candidates ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$found_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID
				   FROM {$wpdb->postmeta} pm
				   INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				  WHERE pm.meta_key = '_wp_old_slug'
				    AND pm.meta_value IN ({$placeholders})
				    AND p.post_type = 'product'
				    AND p.post_status = 'publish'
				  ORDER BY p.ID DESC
				  LIMIT 1",
				$candidates
			)
		);
		if ( $found_id > 0 ) {
			$plink = get_permalink( $found_id );
			if ( is_string( $plink ) && '' !== $plink ) {
				return $plink;
			}
		}
	}

	return '';
}

/**
 * Chọn URL danh mục sản phẩm hợp lệ đầu tiên đang tồn tại trên WooCommerce theo thứ tự ưu tiên từ cụ thể -> cha -> cửa hàng.
 *
 * @param string[] $candidate_slugs Danh sách slug product_cat ưu tiên.
 * @return string URL đích trả HTTP 200 trực tiếp (0 chuỗi chuyển hướng).
 */
function nexxi_seo_first_valid_product_cat_url( array $candidate_slugs ) {
	$excluded = nexxi_seo_excluded_term_ids();
	foreach ( $candidate_slugs as $c_slug ) {
		$term = get_term_by( 'slug', $c_slug, 'product_cat' );
		if ( $term instanceof WP_Term && ! in_array( (int) $term->term_id, $excluded, true ) && (int) $term->count > 0 ) {
			$link = get_term_link( $term );
			if ( ! is_wp_error( $link ) && is_string( $link ) && '' !== $link ) {
				return $link;
			}
		}
	}
	foreach ( $candidate_slugs as $c_slug ) {
		$term = get_term_by( 'slug', $c_slug, 'product_cat' );
		if ( $term instanceof WP_Term && ! in_array( (int) $term->term_id, $excluded, true ) ) {
			$link = get_term_link( $term );
			if ( ! is_wp_error( $link ) && is_string( $link ) && '' !== $link ) {
				return $link;
			}
		}
	}
	return function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/cua-hang/' );
}

/**
 * Ánh xạ slug danh mục cũ rỗng (0 SP) sang URL danh mục sống 200 OK tương ứng (1 hop, không chuỗi redirect).
 * Toàn bộ đích đều đối chiếu thực tế từ 29 danh mục sống trên product_cat-sitemap.xml.
 *
 * @param string $legacy_slug Slug danh mục cũ.
 * @return string URL đích sống hoặc '' nếu không nằm trong bảng ánh xạ.
 */
function nexxi_seo_map_empty_legacy_cat_url( $legacy_slug ) {
	$slug = sanitize_title( (string) $legacy_slug );
	if ( '' === $slug ) {
		return '';
	}
	$map = array(
		'dam'                      => array( 'vay-dam', 'trang-phuc-be-gai' ),
		'dam-kieu'                 => array( 'vay-dam', 'trang-phuc-be-gai' ),
		'dam-thun'                 => array( 'vay-dam', 'trang-phuc-be-gai' ),
		'dam-sat-nach'             => array( 'vay-dam', 'trang-phuc-be-gai' ),
		'dam-ngan-tay'             => array( 'vay-dam', 'trang-phuc-be-gai' ),
		'set-vay'                  => array( 'vay-dam', 'trang-phuc-be-gai' ),
		'ao-dai'                   => array( 'vay-dam', 'trang-phuc-be-gai' ),
		'bo-kieu'                  => array( 'bo-quan-ao', 'bo', 'trang-phuc-be-gai' ),
		'bo-lung'                  => array( 'bo-quan-ao', 'bo', 'trang-phuc-be-gai' ),
		'bo-thun'                  => array( 'bo-quan-ao', 'bo', 'trang-phuc-be-gai' ),
		'bo-dai-tay'               => array( 'bo-quan-ao', 'bo', 'trang-phuc-be-gai' ),
		'bo-sat-nach'              => array( 'bo-quan-ao', 'bo', 'trang-phuc-be-gai' ),
		'bo-ngan-tay'              => array( 'bo-quan-ao', 'bo', 'trang-phuc-be-gai' ),
		'bo'                       => array( 'bo-quan-ao', 'trang-phuc-be-gai' ),
		'set-phoi'                 => array( 'bo-quan-ao', 'bo', 'trang-phuc-be-gai' ),
		'quan-dai'                 => array( 'quan-trang-phuc-be-gai', 'quan', 'trang-phuc-be-gai' ),
		'quan-lung'                => array( 'quan-dui-trang-phuc-be-gai', 'quan-dui', 'trang-phuc-be-gai' ),
		'quan-sot'                 => array( 'quan-dui-trang-phuc-be-gai', 'quan-dui', 'trang-phuc-be-gai' ),
		'quan-vay'                 => array( 'chan-vay-trang-phuc-be-gai', 'vay-dam', 'trang-phuc-be-gai' ),
		'chan-vay'                 => array( 'chan-vay-trang-phuc-be-gai', 'vay-dam', 'trang-phuc-be-gai' ),
		'vay-ngan'                 => array( 'chan-vay-trang-phuc-be-gai', 'vay-dam', 'trang-phuc-be-gai' ),
		'ao-khoac'                 => array( 'ao-khoac-nhe', 'ao-khoac-trang-phuc-be-trai', 'trang-phuc-be-gai' ),
		'ao-so-mi'                 => array( 'ao-so-mi-trang-phuc-be-trai', 'ao-so-mi-trang-phuc-be-gai', 'trang-phuc-be-trai' ),
		'ao-thun-co-be'            => array( 'ao-polo', 'trang-phuc-be-trai' ),
		'ao-thun'                  => array( 'ao-phong', 'ao-phong-trang-phuc-be-trai', 'trang-phuc-be-gai' ),
		'ao-thun-ngan-tay'         => array( 'ao-phong', 'ao-phong-trang-phuc-be-trai', 'trang-phuc-be-gai' ),
		'ao-thun-dai-tay'          => array( 'ao-phong', 'ao-phong-trang-phuc-be-trai', 'trang-phuc-be-gai' ),
		'ao-thun-sat-nach'         => array( 'ao-phong', 'ao-phong-trang-phuc-be-trai', 'trang-phuc-be-gai' ),
		'ao-kieu'                  => array( 'ao-phong', 'trang-phuc-be-gai' ),
		'ao-kieu-sat-nach-ngan-tay' => array( 'ao-phong', 'trang-phuc-be-gai' ),
		'chua-phan-loai'           => array( 'cua-hang' ),
		'hang-tang'                => array( 'goi-qua' ),
		'hop-qua'                  => array( 'goi-qua' ),
		'quan-bo-trang-phuc-be-gai' => array( 'quan-bo', 'quan-trang-phuc-be-gai', 'trang-phuc-be-gai' ),
	);
	if ( ! isset( $map[ $slug ] ) ) {
		return '';
	}
	if ( function_exists( 'nexxi_kids_live_cat_url' ) ) {
		return nexxi_kids_live_cat_url( $map[ $slug ] );
	}
	return nexxi_seo_first_valid_product_cat_url( $map[ $slug ] );
}

/**
 * Phân tích từ khóa loại trang phục trong slug sản phẩm di sản đã ngừng bán để ánh xạ về đúng danh mục con sống (1 hop).
 *
 * @param string $raw_slug Slug sản phẩm cũ.
 * @return string URL danh mục đích hợp lệ.
 */
function nexxi_seo_resolve_legacy_garment_category_url( $raw_slug ) {
	$clean = sanitize_title( rawurldecode( trim( (string) $raw_slug, '/' ) ) );
	$clean = (string) preg_replace( '/^\d{3,4}-\d*-?/', '', $clean );
	$clean = (string) preg_replace(
		array( '/^b-o-/', '/^cvay-/', '/^qsot-/', '/^qlung-/', '/^qdai-/', '/^somi-/' ),
		array( 'bo-', 'chan-vay-', 'quan-sot-', 'quan-lung-', 'quan-dai-', 'so-mi-' ),
		$clean
	);
	$pick = static function ( array $slugs ) {
		return function_exists( 'nexxi_kids_live_cat_url' ) ? nexxi_kids_live_cat_url( $slugs ) : nexxi_seo_first_valid_product_cat_url( $slugs );
	};

	if ( preg_match( '/(?:^|-)(?:quan-chip|do-lot|quan-lot)(?:-|$)/', $clean ) ) {
		return $pick( array( 'do-lot', 'quan-dui-trang-phuc-be-gai', 'trang-phuc-be-gai' ) );
	}
	if ( preg_match( '/(?:^|-)ao-dai(?:-|$)/', $clean ) ) {
		return $pick( array( 'vay-dam', 'trang-phuc-be-gai' ) );
	}
	if ( preg_match( '/(?:^|-)ao-khoac(?:-|$)/', $clean ) ) {
		return $pick( array( 'ao-khoac-nhe', 'ao-khoac-trang-phuc-be-trai', 'trang-phuc-be-gai' ) );
	}
	if ( preg_match( '/(?:^|-)quan-vay(?:-|$)/', $clean ) ) {
		return $pick( array( 'chan-vay-trang-phuc-be-gai', 'vay-dam', 'trang-phuc-be-gai' ) );
	}
	if ( 0 === strpos( $clean, 'set-' ) ) {
		if ( preg_match( '/^set-vay(?:-|$)/', $clean ) || preg_match( '/(?:^|-)(?:vay|chan-vay|dam)(?:-|$)/', $clean ) ) {
			return $pick( array( 'vay-dam', 'bo-quan-ao', 'trang-phuc-be-gai' ) );
		}
		return $pick( array( 'bo-quan-ao', 'bo', 'trang-phuc-be-gai' ) );
	}
	if ( preg_match( '/^chan-vay(?:-|$)/', $clean ) || preg_match( '/^vay(?:-|$)/', $clean ) ) {
		return $pick( array( 'chan-vay-trang-phuc-be-gai', 'vay-dam', 'trang-phuc-be-gai' ) );
	}
	if ( preg_match( '/^dam(?:-|$)/', $clean ) ) {
		return $pick( array( 'vay-dam', 'trang-phuc-be-gai' ) );
	}
	if ( preg_match( '/^bo(?:-|$)/', $clean ) ) {
		if ( preg_match( '/(?:^|-)be-trai(?:-|$)/', $clean ) ) {
			return $pick( array( 'bo-quan-ao-trang-phuc-be-trai', 'trang-phuc-be-trai' ) );
		}
		return $pick( array( 'bo-quan-ao', 'bo', 'bo-thun', 'trang-phuc-be-gai' ) );
	}
	if ( preg_match( '/^(?:ao-so-mi|so-mi)(?:-|$)/', $clean ) ) {
		return $pick( array( 'ao-so-mi-trang-phuc-be-trai', 'ao-so-mi-trang-phuc-be-gai', 'trang-phuc-be-trai' ) );
	}
	if ( preg_match( '/^ao(?:-|$)/', $clean ) ) {
		if ( preg_match( '/(?:^|-)(?:co-be|polo)(?:-|$)/', $clean ) ) {
			return $pick( array( 'ao-polo', 'trang-phuc-be-trai' ) );
		}
		return $pick( array( 'ao-phong', 'ao-phong-trang-phuc-be-trai', 'trang-phuc-be-gai' ) );
	}
	if ( preg_match( '/^quan(?:-|$)/', $clean ) ) {
		if ( preg_match( '/(?:^|-)(?:short|sot|quan-dui|legging-dui|lung|ngo)(?:-|$)/', $clean ) ) {
			return $pick( array( 'quan-dui-trang-phuc-be-gai', 'quan-dui', 'trang-phuc-be-gai' ) );
		}
		if ( preg_match( '/(?:^|-)(?:jean|bo)(?:-|$)/', $clean ) ) {
			return $pick( array( 'quan-bo', 'quan-bo-trang-phuc-be-trai', 'quan-trang-phuc-be-gai' ) );
		}
		return $pick( array( 'quan-trang-phuc-be-gai', 'quan', 'trang-phuc-be-gai' ) );
	}

	return function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/cua-hang/' );
}

add_action(
	'template_redirect',
	static function () {
		if ( is_admin() ) {
			return;
		}

		$req_uri   = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$req_path  = rawurldecode( (string) wp_parse_url( $req_uri, PHP_URL_PATH ) );
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '' !== $home_path && '/' !== $home_path ) {
			$base = rtrim( $home_path, '/' );
			if ( 0 === strpos( $req_path, $base ) ) {
				$req_path = substr( $req_path, strlen( $base ) );
			}
		}
		$trimmed_raw = trim( $req_path, '/' );
		$norm_path   = '/' . strtolower( $trimmed_raw );

		// 1. Trả 410 Gone cho trang mẫu mặc định WordPress (/hello-world, /sample-page) và URL gõ nhầm /Cho.
		if ( in_array( $norm_path, array( '/hello-world', '/sample-page' ), true ) ) {
			nexxi_seo_send_410_gone();
		}
		if ( is_404() && '/cho' === $norm_path ) {
			nexxi_seo_send_410_gone();
		}

		// 2. Chuyển hướng 301 toàn bộ đường dẫn /author/* (kể cả user không tồn tại đang bị 404) & ?author= về Trang chủ.
		if ( is_author() || '/author' === $norm_path || 0 === strpos( $norm_path, '/author/' ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}

		// 2b. Chuyển hướng 301 chuẩn 1 hop cho đường dẫn cũ của bài blog y khoa & SP #192 đã chuẩn hóa slug sạch pháp lý.
		if ( '/bi-quyet-lua-quan-ao-tham-mo-hoi-lung-ngua-rom-say' === $norm_path ) {
			wp_safe_redirect( home_url( '/bi-quyet-chon-quan-ao-tham-mo-hoi-lung-thoang-mat-cho-be/' ), 301 );
			exit;
		}
		if ( '/san-pham/ao-so-mi-be-trai-nexxi-so-mi-ngan-tay-kate-cotton-han-100-in-logo-costume-form-rong-thoi-trang' === $norm_path ) {
			wp_safe_redirect( home_url( '/san-pham/ao-so-mi-be-trai-nexxi-ngan-tay-kate-han-in-logo-costume-form-rong/' ), 301 );
			exit;
		}

		// 2c. Chấm dứt phân trang ảo trên Trang chủ (/page/2/, /page/3/...) -> 301 về Trang chủ.
		if ( ( is_front_page() && is_paged() ) || preg_match( '#^/page/\d+$#i', $norm_path ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}

		// 2d. Chuyển hướng 301 chuẩn 1 hop cho 2 Product Tag ăn thịt trực tiếp từ khóa Váy Đầm Bé Gái.
		if ( in_array( $norm_path, array( '/the-san-pham/vay-dam-be-gai', '/the-san-pham/dam-vay-be-gai' ), true ) ) {
			$vay_dest = function_exists( 'nexxi_kids_live_cat_url' )
				? nexxi_kids_live_cat_url( array( 'vay-dam', 'trang-phuc-be-gai' ) )
				: home_url( '/danh-muc-san-pham/trang-phuc-be-gai/vay-dam/' );
			wp_safe_redirect( $vay_dest, 301 );
			exit;
		}

		// 2e. Chuyển hướng 301 chuẩn 1 hop cho danh mục sản phẩm cũ rỗng (0 SP & không có con có SP) về danh mục sống tương ứng.
		if ( is_tax( 'product_cat' ) ) {
			$q_term = get_queried_object();
			if ( $q_term instanceof WP_Term && 0 === (int) $q_term->count ) {
				$non_empty_children = get_terms( array(
					'taxonomy'   => 'product_cat',
					'child_of'   => (int) $q_term->term_id,
					'hide_empty' => true,
					'fields'     => 'ids',
					'number'     => 1,
				) );
				if ( ! is_array( $non_empty_children ) || empty( $non_empty_children ) ) {
					$dest_live = nexxi_seo_map_empty_legacy_cat_url( $q_term->slug );
					$cur_link  = get_term_link( $q_term );
					if ( '' !== $dest_live && ( ! is_string( $cur_link ) || trailingslashit( $dest_live ) !== trailingslashit( $cur_link ) ) ) {
						wp_safe_redirect( $dest_live, 301 );
						exit;
					}
				}
			}
		}

		// 3. Dọn sạch RSS /feed/ dư thừa: chuyển hướng 301 comment feed & product/shop/product_cat/product_tag feed về trang HTML gốc; gắn noindex cho /feed/ bài viết chính.
		if ( is_feed() ) {
			if ( is_comment_feed() ) {
				$target = is_singular() && get_queried_object_id() > 0 ? get_permalink( get_queried_object_id() ) : home_url( '/' );
				wp_safe_redirect( $target ? $target : home_url( '/' ), 301 );
				exit;
			}
			if ( is_singular( 'product' ) && get_queried_object_id() > 0 ) {
				$target = get_permalink( get_queried_object_id() );
				wp_safe_redirect( $target ? $target : home_url( '/cua-hang/' ), 301 );
				exit;
			}
			if ( is_post_type_archive( 'product' ) || ( function_exists( 'is_shop' ) && is_shop() ) ) {
				$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/cua-hang/' );
				wp_safe_redirect( $shop_url, 301 );
				exit;
			}
			if ( is_tax( 'product_cat' ) || is_tax( 'product_tag' ) || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) ) {
				$term  = get_queried_object();
				$tlink = ( $term instanceof WP_Term ) ? get_term_link( $term ) : '';
				$dest  = ( ! is_wp_error( $tlink ) && is_string( $tlink ) && '' !== $tlink ) ? $tlink : home_url( '/cua-hang/' );
				wp_safe_redirect( $dest, 301 );
				exit;
			}
			if ( ! headers_sent() ) {
				header( 'X-Robots-Tag: noindex, follow', true );
			}
			return;
		}

		// Bắt thêm trường hợp /san-pham/<slug>/feed bị 404 (hoặc slug POS cũ kèm /feed).
		if ( is_404() && preg_match( '#^/san-pham/([^/]+)/feed(?:/(?:rss|rss2|atom|rdf))?$#i', $norm_path, $feed_m ) ) {
			$prod_url = nexxi_seo_resolve_live_product_by_legacy_slug( $feed_m[1] );
			wp_safe_redirect( '' !== $prod_url ? $prod_url : home_url( '/cua-hang/' ), 301 );
			exit;
		}

		// 4. Bóc sạch tham số chết ?flash_sale=1 trên trang chi tiết sản phẩm (khi không kèm tham số giỏ hàng/quảng cáo/preview).
		if ( isset( $_GET['flash_sale'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$keep_query = false;
			$preserve   = array(
				'add-to-cart',
				'remove_item',
				'undo_item',
				'added-to-cart',
				'quantity',
				'variation_id',
				'fbclid',
				'gclid',
				'ttclid',
				'gad_source',
				'gbraid',
				'wbraid',
				'msclkid',
				'preview',
				'preview_id',
				'customize_changeset_uuid',
			);
			foreach ( array_keys( $_GET ) as $qkey ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$qk = strtolower( (string) $qkey );
				if ( 0 === strpos( $qk, 'utm_' ) || in_array( $qk, $preserve, true ) ) {
					$keep_query = true;
					break;
				}
			}
			if ( ! $keep_query ) {
				if ( is_singular( 'product' ) && get_queried_object_id() > 0 ) {
					$clean_permalink = get_permalink( get_queried_object_id() );
					if ( is_string( $clean_permalink ) && '' !== $clean_permalink ) {
						wp_safe_redirect( $clean_permalink, 301 );
						exit;
					}
				} elseif ( is_404() && preg_match( '#^/san-pham/([^/]+)$#i', $norm_path, $sp_m ) ) {
					$resolved_sp = nexxi_seo_resolve_live_product_by_legacy_slug( $sp_m[1] );
					if ( '' !== $resolved_sp ) {
						wp_safe_redirect( $resolved_sp, 301 );
						exit;
					}
				}
			}
		}

		// 5. Bộ Router Chuyển Hướng Di Sản Haravan/Sapo -> WooCommerce:
		// 5a. Nhóm /collections/<slug>, /pages/<slug> và các trang chính sách / danh mục gốc ở root.
		$static_301_routes = array(
			'/collections/chan-vay'                    => '/danh-muc-san-pham/trang-phuc-be-gai/chan-vay-trang-phuc-be-gai/',
			'/collections/dam-vay'                     => '/danh-muc-san-pham/trang-phuc-be-gai/vay-dam/',
			'/collections/set-bo'                      => '/danh-muc-san-pham/trang-phuc-be-gai/bo-quan-ao/',
			'/collections/quan-chip'                   => '/danh-muc-san-pham/trang-phuc-be-gai/do-lot/',
			'/collections/all'                         => '/cua-hang/',
			'/collections/san-pham-moi'                => '/cua-hang/',
			'/collections/be-gai'                      => '/danh-muc-san-pham/trang-phuc-be-gai/',
			'/collections/be-trai'                     => '/danh-muc-san-pham/trang-phuc-be-trai/',
			'/collections/new-arrival-be-gai'          => '/danh-muc-san-pham/trang-phuc-be-gai/',
			'/collections/new-arrival-be-trai'         => '/danh-muc-san-pham/trang-phuc-be-trai/',
			'/collections/frontpage'                   => '/',
			'/pages/chinh-sach-doi-tra-va-hoan-tien'   => '/doi-tra/',
			'/chinh-sach-doi-tra-va-hoan-tien'         => '/doi-tra/',
			'/pages/chinh-sach-van-chuyen-va-giao-nhan' => '/van-chuyen/',
			'/chinh-sach-van-chuyen-va-giao-nhan'      => '/van-chuyen/',
			'/pages/chinh-sach-bao-mat-thong-tin'      => '/chinh-sach-bao-mat/',
			'/chinh-sach-bao-mat-thong-tin'            => '/chinh-sach-bao-mat/',
			'/pages/chinh-sach-kiem-hang'              => '/dieu-khoan-su-dung/',
			'/chinh-sach-kiem-hang'                    => '/dieu-khoan-su-dung/',
			'/pages/chinh-sach-thanh-toan'             => '/dieu-khoan-su-dung/',
			'/chinh-sach-thanh-toan'                   => '/dieu-khoan-su-dung/',
			'/pages/he-thong-cua-hang'                 => '/lien-he/',
			'/he-thong-cua-hang'                       => '/lien-he/',
			'/pages/chinh-sach-xu-ly-khieu-nai'        => '/lien-he/',
			'/chinh-sach-xu-ly-khieu-nai'              => '/lien-he/',
			'/pages/huong-dan-chon-size'               => '/#bang-size',
			'/huong-dan-chon-size'                     => '/#bang-size',
			'/chan-vay'                                => '/danh-muc-san-pham/trang-phuc-be-gai/chan-vay-trang-phuc-be-gai/',
			'/be-gai'                                  => '/danh-muc-san-pham/trang-phuc-be-gai/',
			'/be-trai'                                 => '/danh-muc-san-pham/trang-phuc-be-trai/',
		);
		if ( isset( $static_301_routes[ $norm_path ] ) && ( 0 === strpos( $norm_path, '/collections/' ) || 0 === strpos( $norm_path, '/pages/' ) || is_404() ) ) {
			wp_safe_redirect( home_url( $static_301_routes[ $norm_path ] ), 301 );
			exit;
		}

		// Dự phòng cho các đường dẫn /collections/<slug> khác nếu phát sinh từ backlink cũ.
		if ( is_404() && preg_match( '#^/collections/([^/]+)$#i', $norm_path, $col_m ) ) {
			$col_slug = sanitize_title( $col_m[1] );
			if ( preg_match( '/(?:^|-)(?:quan-chip|do-lot|quan-lot)(?:-|$)/', $col_slug ) ) {
				$col_dest = nexxi_seo_first_valid_product_cat_url( array( 'quan-sot', 'quan-lung', 'quan-dai' ) );
			} else {
				$col_dest = nexxi_seo_first_valid_product_cat_url( array( $col_slug ) );
			}
			wp_safe_redirect( $col_dest, 301 );
			exit;
		}

		// 5b. Nhóm 232 URL sản phẩm di sản (/products/<slug> và /<slug> 1 cấp đang 404 khớp mẫu trang phục cũ).
		$legacy_product_slug = '';
		if ( preg_match( '#^/products/([^/]+)$#i', $norm_path, $prod_m ) ) {
			$legacy_product_slug = $prod_m[1];
		} elseif ( is_404() && false === strpos( $trimmed_raw, '/' ) && preg_match( '/^(?:\d{3,4}-|b-o-|ao-|dam-|vay-|chan-vay-|set-|bo-|quan-|so-mi-|loc-)/i', $trimmed_raw ) ) {
			$legacy_product_slug = $trimmed_raw;
		}

		if ( '' !== $legacy_product_slug ) {
			// Bước A: Ưu tiên map 301 1-đối-1 về sản phẩm hiện đang mở bán.
			$live_product_url = nexxi_seo_resolve_live_product_by_legacy_slug( $legacy_product_slug );
			if ( '' !== $live_product_url ) {
				wp_safe_redirect( $live_product_url, 301 );
				exit;
			}

			// Bước B: Map ngữ nghĩa từ khóa trang phục (bao gồm quan-chip -> quan-sot) về đúng danh mục con đang tồn tại (0 chuỗi redirect, 0 404).
			$cat_dest_url = nexxi_seo_resolve_legacy_garment_category_url( $legacy_product_slug );
			wp_safe_redirect( $cat_dest_url, 301 );
			exit;
		}
	},
	1
);

/* ==========================================================================
 * 4. RUNTIME CANONICAL, OPENGRAPH URL & BREADCRUMBS (P0 #1)
 * ========================================================================== */

/**
 * Tính URL Canonical chuẩn xác từ dữ liệu thực tế hiện hành (loại bỏ hoàn toàn cache slug cũ).
 *
 * @param string $canonical Giá trị canonical đầu vào.
 * @return string
 */
function nexxi_seo_resolve_canonical_url( $canonical = '' ) {
	if ( is_front_page() ) {
		return home_url( '/' );
	}

	if ( is_singular( 'product' ) ) {
		$post_id = (int) get_queried_object_id();
		if ( $post_id > 0 ) {
			$permalink = get_permalink( $post_id );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				return $permalink;
			}
		}
	}

	if ( is_tax( 'product_cat' ) || is_tax( 'product_tag' ) || is_category() || is_tag() || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$link = get_term_link( $term );
			if ( ! is_wp_error( $link ) && is_string( $link ) && '' !== $link ) {
				// Đảm bảo không bao giờ rơi về dạng query thô /?product_cat=... khi site dùng pretty permalinks.
				if ( false !== strpos( $link, '?' ) && '' !== (string) get_option( 'permalink_structure' ) ) {
					$wc_permalinks = (array) get_option( 'woocommerce_permalinks', array() );
					if ( 'product_cat' === $term->taxonomy ) {
						$base = ! empty( $wc_permalinks['category_base'] ) ? trim( (string) $wc_permalinks['category_base'], '/' ) : 'danh-muc-san-pham';
						$link = home_url( '/' . $base . '/' . $term->slug . '/' );
					} elseif ( 'product_tag' === $term->taxonomy ) {
						$base = ! empty( $wc_permalinks['tag_base'] ) ? trim( (string) $wc_permalinks['tag_base'], '/' ) : 'the-san-pham';
						$link = home_url( '/' . $base . '/' . $term->slug . '/' );
					}
				}
				$paged = max( 1, (int) get_query_var( 'paged' ) );
				if ( $paged > 1 && '' !== (string) get_option( 'permalink_structure' ) ) {
					$link = user_trailingslashit( trailingslashit( $link ) . 'page/' . $paged, 'paged' );
				}
				return $link;
			}
		}
	}

	if ( function_exists( 'is_shop' ) && is_shop() && ! is_search() ) {
		$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/cua-hang/' );
		$paged    = max( 1, (int) get_query_var( 'paged' ) );
		if ( $paged > 1 && '' !== (string) get_option( 'permalink_structure' ) ) {
			return user_trailingslashit( trailingslashit( $shop_url ) . 'page/' . $paged, 'paged' );
		}
		return $shop_url;
	}

	if ( is_singular() ) {
		$post_id = (int) get_queried_object_id();
		if ( $post_id > 0 ) {
			$permalink = get_permalink( $post_id );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				return $permalink;
			}
		}
	}

	return (string) $canonical;
}
add_filter( 'wpseo_canonical', 'nexxi_seo_resolve_canonical_url', 99 );
add_filter( 'wpseo_opengraph_url', 'nexxi_seo_resolve_canonical_url', 99 );
add_filter(
	'get_canonical_url',
	static function ( $canonical_url, $post ) {
		if ( $post instanceof WP_Post && 'product' === $post->post_type ) {
			return get_permalink( $post );
		}
		return $canonical_url;
	},
	99,
	2
);

/**
 * Làm sạch và làm giàu Breadcrumb của Yoast (và Schema BreadcrumbList đi kèm):
 * - Bóc sạch mã lô POS cũ, chuẩn hóa IN HOA ("BỘ THUN" -> "Bộ Thun").
 * - Bổ sung cấp danh mục sản phẩm sống (parent + child) cho PDP và chuyên mục category cho Blog.
 */
add_filter(
	'wpseo_breadcrumb_links',
	static function ( $links ) {
		if ( ! is_array( $links ) || empty( $links ) ) {
			return $links;
		}
		foreach ( $links as $idx => $item ) {
			if ( isset( $item['text'] ) && is_string( $item['text'] ) ) {
				$links[ $idx ]['text'] = nexxi_seo_format_term_name( $item['text'] );
			}
		}
		if ( is_singular( 'product' ) ) {
			$post_id = (int) get_queried_object_id();
			if ( $post_id > 0 ) {
				$product  = function_exists( 'wc_get_product' ) ? wc_get_product( $post_id ) : null;
				$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/cua-hang/' );
				$new_links = array(
					array(
						'url'  => home_url( '/' ),
						'text' => 'Trang chủ',
					),
					array(
						'url'  => $shop_url,
						'text' => 'Cửa hàng',
					),
				);
				$cat = ( $product instanceof WC_Product && function_exists( 'nexxi_kids_product_category' ) )
					? nexxi_kids_product_category( $product )
					: null;
				if ( $cat instanceof WP_Term ) {
					if ( (int) $cat->parent > 0 ) {
						$parent = get_term( (int) $cat->parent, 'product_cat' );
						if ( $parent instanceof WP_Term && ! is_wp_error( $parent ) ) {
							$plink = get_term_link( $parent );
							if ( is_string( $plink ) ) {
								$new_links[] = array(
									'url'  => $plink,
									'text' => nexxi_seo_format_term_name( $parent->name ),
								);
							}
						}
					}
					$clink = get_term_link( $cat );
					if ( is_string( $clink ) ) {
						$new_links[] = array(
							'url'  => $clink,
							'text' => nexxi_seo_format_term_name( $cat->name ),
						);
					}
				}
				$new_links[] = array(
					'url'  => get_permalink( $post_id ),
					'text' => nexxi_seo_clean_product_title( get_the_title( $post_id ) ),
				);
				return $new_links;
			}
		} elseif ( is_singular( 'post' ) ) {
			$post_id = (int) get_queried_object_id();
			if ( $post_id > 0 ) {
				$cat = function_exists( 'nexxi_kids_primary_post_category' ) ? nexxi_kids_primary_post_category( $post_id ) : null;
				if ( $cat instanceof WP_Term ) {
					$clink = get_category_link( (int) $cat->term_id );
					if ( is_string( $clink ) && '' !== $clink ) {
						return array(
							array(
								'url'  => home_url( '/' ),
								'text' => 'Trang chủ',
							),
							array(
								'url'  => $clink,
								'text' => nexxi_seo_format_term_name( $cat->name ),
							),
							array(
								'url'  => get_permalink( $post_id ),
								'text' => nexxi_seo_clean_product_title( get_the_title( $post_id ) ),
							),
						);
					}
				}
			}
		}
		return $links;
	},
	99
);

// Loại bỏ hoàn toàn <link rel="next" href="https://nexxi.vn/page/2/" /> trên Trang chủ.
add_filter(
	'wpseo_next_rel_link',
	static function ( $link ) {
		return is_front_page() ? false : $link;
	},
	99
);
add_filter(
	'wpseo_prev_rel_link',
	static function ( $link ) {
		return is_front_page() ? false : $link;
	},
	99
);

/* ==========================================================================
 * 5. ROBOTS META, XML SITEMAPS & ROBOTS.TXT (P0 #3 & P0 #4)
 * ========================================================================== */

add_filter(
	'wpseo_robots',
	static function ( $robots ) {
		if ( nexxi_seo_is_noindex_context() ) {
			return 'noindex, follow';
		}
		return $robots;
	},
	99
);

add_filter(
	'wp_robots',
	static function ( $robots ) {
		if ( is_array( $robots ) && nexxi_seo_is_noindex_context() ) {
			unset( $robots['index'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	},
	99
);

add_filter(
	'wpseo_exclude_from_sitemap_by_post_ids',
	static function ( $excluded_ids ) {
		$excluded_ids = is_array( $excluded_ids ) ? $excluded_ids : array();
		$extra        = nexxi_seo_utility_page_ids();
		// Loại ID trang Shop (/cua-hang/) khỏi page-sitemap.xml vì đã nằm trong product-sitemap.xml (tránh trùng 2 sitemap).
		if ( function_exists( 'wc_get_page_id' ) ) {
			$shop_id = (int) wc_get_page_id( 'shop' );
			if ( $shop_id > 0 ) {
				$extra[] = $shop_id;
			}
		}
		return array_values( array_unique( array_merge( array_map( 'intval', $excluded_ids ), $extra ) ) );
	},
	99
);

add_filter(
	'wpseo_exclude_from_sitemap_by_term_ids',
	static function ( $excluded_term_ids ) {
		$excluded_term_ids = is_array( $excluded_term_ids ) ? $excluded_term_ids : array();
		return array_values( array_unique( array_merge( array_map( 'intval', $excluded_term_ids ), nexxi_seo_excluded_term_ids() ) ) );
	},
	99
);

// Loại bỏ hoàn toàn tác giả khỏi XML Sitemap của Yoast & WordPress Core.
add_filter( 'wpseo_sitemap_exclude_author', '__return_empty_array', 99 );
add_filter(
	'wp_sitemaps_add_provider',
	static function ( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	},
	99,
	2
);

/**
 * Lấy mốc <lastmod> gần nhất toàn site (ISO 8601 UTC) từ wp_posts (publish: product|post|page)
 * để cấp <lastmod> chuẩn cho Trang chủ `/` trong page-sitemap.xml.
 *
 * @return string
 */
function nexxi_seo_get_site_latest_lastmod_iso() {
	static $cached = null;
	if ( null !== $cached ) {
		return $cached;
	}
	global $wpdb;
	$cached = '';
	if ( $wpdb instanceof wpdb ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$latest_gmt = (string) $wpdb->get_var(
			"SELECT MAX(post_modified_gmt) FROM {$wpdb->posts}
			 WHERE post_status = 'publish' AND post_type IN ('product','post','page')"
		);
		if ( '' !== $latest_gmt && '0000-00-00 00:00:00' !== $latest_gmt ) {
			$ts = strtotime( $latest_gmt . ' UTC' );
			if ( $ts ) {
				$cached = gmdate( 'c', $ts );
			}
		}
	}
	return $cached;
}

// Ngăn post-sitemap.xml chèn trùng URL Trang chủ & bổ sung <lastmod> cho Trang chủ `/` trong page-sitemap.xml.
add_filter(
	'wpseo_sitemap_post_type_first_links',
	static function ( $links, $post_type ) {
		if ( ! is_array( $links ) ) {
			return $links;
		}
		$home = trailingslashit( home_url( '/' ) );
		if ( 'post' === $post_type ) {
			return array_values(
				array_filter(
					$links,
					static function ( $link ) use ( $home ) {
						$loc = isset( $link['loc'] ) ? trailingslashit( (string) $link['loc'] ) : '';
						return '' !== $loc && $loc !== $home;
					}
				)
			);
		}
		if ( 'page' === $post_type ) {
			$latest_mod = nexxi_seo_get_site_latest_lastmod_iso();
			if ( '' !== $latest_mod ) {
				foreach ( $links as $idx => $link ) {
					$loc = isset( $link['loc'] ) ? trailingslashit( (string) $link['loc'] ) : '';
					if ( $loc === $home && empty( $link['mod'] ) ) {
						$links[ $idx ]['mod'] = $latest_mod;
					}
				}
			}
		}
		return $links;
	},
	99,
	2
);

// Bộ lọc chốt chặn cuối cùng trên mọi mục XML Sitemap của Yoast.
add_filter(
	'wpseo_sitemap_entry',
	static function ( $entry, $type = '', $object = null ) {
		if ( ! is_array( $entry ) || empty( $entry['loc'] ) ) {
			return false;
		}
		$loc  = (string) $entry['loc'];
		$home = trailingslashit( home_url( '/' ) );

		// Chặn lặp Trang chủ trong post-sitemap.xml (chỉ cho phép khi object là page) & bảo đảm `/` luôn có <lastmod>.
		if ( trailingslashit( $loc ) === $home ) {
			if ( is_object( $object ) && isset( $object->post_type ) && 'page' !== $object->post_type ) {
				return false;
			}
			if ( 'user' === $type || 'term' === $type ) {
				return false;
			}
			if ( empty( $entry['mod'] ) ) {
				$latest_iso = nexxi_seo_get_site_latest_lastmod_iso();
				if ( '' !== $latest_iso ) {
					$entry['mod'] = $latest_iso;
				}
			}
		}

		// Chặn Product Tag trùng ý định danh mục khỏi product_tag-sitemap.xml (chốt chặn tầng 2).
		if ( 'term' === $type && $object instanceof WP_Term && 'product_tag' === $object->taxonomy ) {
			if ( in_array( $object->slug, nexxi_seo_cannibalizing_product_tag_slugs(), true ) ) {
				return false;
			}
		}

		$path = (string) wp_parse_url( $loc, PHP_URL_PATH );
		$norm = '/' . trim( strtolower( $path ), '/' ) . '/';

		$blocked_exact = array(
			'/hello-world/',
			'/sample-page/',
			'/gio-hang/',
			'/thanh-toan/',
			'/tai-khoan/',
			'/yeu-thich/',
			'/category/uncategorized/',
			'/danh-muc-san-pham/chua-phan-loai/',
			'/danh-muc-san-pham/uncategorized/',
		);
		if ( in_array( $norm, $blocked_exact, true ) || 0 === strpos( $norm, '/author/' ) ) {
			return false;
		}
		if ( false !== strpos( $loc, '?product_cat=' ) ) {
			return false;
		}

		return $entry;
	},
	99,
	3
);

/**
 * Làm gọn robots.txt: gộp các khối User-agent: * bị lặp, thêm Disallow tìm kiếm nội bộ,
 * giữ nguyên quyền truy cập cho mọi bot tìm kiếm & AI Crawlers và khai báo chuẩn Sitemap.
 *
 * @param string $output Nội dung robots.txt hiện tại.
 * @param string $public Trạng thái blog_public.
 * @return string
 */
function nexxi_seo_filter_robots_txt( $output, $public ) {
	if ( '0' === (string) $public ) {
		return $output;
	}

	$star_allows    = array( '/wp-admin/admin-ajax.php' );
	$star_disallows = array(
		'/wp-admin/',
		'/wp-content/uploads/wc-logs/',
		'/wp-content/uploads/woocommerce_transient_files/',
		'/wp-content/uploads/woocommerce_uploads/',
		'/*?add-to-cart=',
		'/*?*add-to-cart=',
		'/*?orderby=',
		'/*?*orderby=',
		'/*?filter_',
		'/*?*filter_',
		'/*?query_type_',
		'/*?*query_type_',
		'/*?min_price=',
		'/*?*min_price=',
		'/*?max_price=',
		'/*?*max_price=',
		'/*?flash_sale=',
		'/*?*flash_sale=',
		'/*?cat_group=',
		'/*?*cat_group=',
		'/*?on_sale=',
		'/*?*on_sale=',
		'/*?s=',
		'/*?*s=',
		'/search/',
	);
	$other_agents   = array();
	$sitemaps       = array();
	$current_agent  = '';

	$lines = preg_split( '/\R/u', (string) $output );
	foreach ( (array) $lines as $raw_line ) {
		$line = trim( (string) $raw_line );
		if ( '' === $line || '#' === $line[0] ) {
			continue;
		}
		if ( preg_match( '/^User-agent:\s*(.+)$/i', $line, $m ) ) {
			$current_agent = trim( $m[1] );
			if ( '*' !== $current_agent && ! isset( $other_agents[ $current_agent ] ) ) {
				$other_agents[ $current_agent ] = array();
			}
			continue;
		}
		if ( preg_match( '/^Sitemap:\s*(.+)$/i', $line, $m ) ) {
			$sm = trim( $m[1] );
			if ( '' !== $sm ) {
				$sitemaps[] = $sm;
			}
			continue;
		}
		if ( preg_match( '/^(Allow|Disallow):\s*(.*)$/i', $line, $m ) ) {
			$directive = ucfirst( strtolower( $m[1] ) );
			$val       = trim( $m[2] );
			if ( '' === $current_agent || '*' === $current_agent ) {
				if ( '' === $val ) {
					continue; // Bỏ dòng "Disallow:" rỗng dư thừa của Yoast block.
				}
				if ( 'Allow' === $directive ) {
					$star_allows[] = $val;
				} else {
					$star_disallows[] = $val;
				}
			} else {
				$other_agents[ $current_agent ][] = $directive . ': ' . $val;
			}
		}
	}

	$star_allows    = array_values( array_unique( $star_allows ) );
	$star_disallows = array_values( array_unique( $star_disallows ) );

	if ( empty( $sitemaps ) ) {
		$sitemaps[] = home_url( '/sitemap_index.xml' );
	} else {
		$sitemaps = array_values( array_unique( $sitemaps ) );
	}

	$out   = array();
	$out[] = 'User-agent: *';
	foreach ( $star_allows as $a ) {
		$out[] = 'Allow: ' . $a;
	}
	foreach ( $star_disallows as $d ) {
		$out[] = 'Disallow: ' . $d;
	}

	foreach ( $other_agents as $ua => $rules ) {
		if ( empty( $rules ) ) {
			continue;
		}
		$out[] = '';
		$out[] = 'User-agent: ' . $ua;
		foreach ( array_unique( $rules ) as $r ) {
			$out[] = $r;
		}
	}

	$out[] = '';
	foreach ( $sitemaps as $sm ) {
		$out[] = 'Sitemap: ' . $sm;
	}

	return implode( "\n", $out ) . "\n";
}
add_filter( 'robots_txt', 'nexxi_seo_filter_robots_txt', 99, 2 );
add_filter( 'robots_txt', 'nexxi_seo_filter_robots_txt', 999999, 2 );

/* ==========================================================================
 * 6. ON-PAGE FORMULAS: <title> (35–60), <meta description> (120–158) & OG (P0 #5)
 * ========================================================================== */

/**
 * Xây dựng <title> rút gọn chuẩn Google SERP (42–60 ký tự) cho trang chi tiết sản phẩm,
 * tách biệt hoàn toàn với tiêu đề dài 110–130 ký tự kiểu sàn Shopee.
 *
 * @param int    $post_id      ID sản phẩm.
 * @param string $fallback_raw Tiêu đề dự phòng (nếu dùng trong bài test).
 * @return string
 */
function nexxi_seo_build_product_title( $post_id, $fallback_raw = '' ) {
	$suffix = ' | NEXXI Kids'; // 13 ký tự.

	if ( $post_id > 0 ) {
		$custom = nexxi_seo_clean_product_title( (string) get_post_meta( $post_id, '_nexxi_seo_title', true ) );
		if ( '' === $custom ) {
			$custom = nexxi_seo_clean_product_title( (string) get_post_meta( $post_id, '_yoast_wpseo_title', true ) );
		}
		if ( '' !== $custom && false === strpos( $custom, '%%' ) ) {
			$len = mb_strlen( $custom, 'UTF-8' );
			if ( $len >= 38 && $len <= 60 ) {
				return $custom;
			}
			// Nếu _nexxi_seo_title hơi dài (61–75 ký tự), bóc hậu tố thương hiệu rồi cắt gọn về <= 60 ký tự.
			if ( $len > 60 ) {
				$stripped = preg_replace( '/\s*[|\-–]\s*NEXXI(?:\s+Kids(?:\s+Fashion)?)?\s*$/iu', '', $custom );
				$stripped = trim( (string) $stripped );
				if ( '' !== $stripped ) {
					$fallback_raw = $stripped;
				}
			}
		}
	}

	$raw_name = '' !== $fallback_raw ? $fallback_raw : ( $post_id > 0 ? get_the_title( $post_id ) : '' );
	$core     = nexxi_seo_clean_product_title( $raw_name );
	if ( '' === $core ) {
		return 'Quần Áo Trẻ Em Thiết Kế Hàn Quốc | NEXXI Kids';
	}

	// Gỡ chữ NEXXI / NEXXI Kids lặp trong thân tên sản phẩm để nhường chỗ cho từ khóa mô tả.
	$core = preg_replace( '/\bNEXXI(?:\s+Kids(?:\s+Fashion)?)?\b/iu', '', $core );
	$core = preg_replace( '/\b(?:Hottrend|Hot\s*Trend|Siêu\s*Xinh|Cực\s*Xinh)\b/iu', '', (string) $core );
	$core = preg_replace( '/\s+/u', ' ', trim( (string) $core, " \t\n\r\0\x0B,;:-–—|+" ) );
	if ( '' === $core ) {
		return 'Quần Áo Trẻ Em Thiết Kế Hàn Quốc | NEXXI Kids';
	}

	$max_core = 60 - mb_strlen( $suffix, 'UTF-8' ); // 47 ký tự.

	// Nếu tên quá dài và có dấu phân tách mệnh đề phụ (" – ", " | ", ", "), ưu tiên vế chính nếu đủ độ dài >= 29 ký tự.
	if ( mb_strlen( $core, 'UTF-8' ) > $max_core ) {
		$parts = preg_split( '/\s*(?:[|–—]|(?<=\S)\s+-\s+|,)\s*/u', $core );
		if ( is_array( $parts ) && ! empty( $parts[0] ) ) {
			$lead = trim( $parts[0] );
			if ( mb_strlen( $lead, 'UTF-8' ) >= 29 && mb_strlen( $lead, 'UTF-8' ) <= $max_core ) {
				$core = $lead;
			} elseif ( mb_strlen( $lead, 'UTF-8' ) < 29 && isset( $parts[1] ) ) {
				$combined = trim( $lead . ' ' . trim( $parts[1] ) );
				$core     = nexxi_seo_trim_chars( $combined, $max_core );
			} else {
				$core = nexxi_seo_trim_chars( $core, $max_core );
			}
		} else {
			$core = nexxi_seo_trim_chars( $core, $max_core );
		}
	}

	// Nếu tên sản phẩm quá ngắn (< 29 ký tự => tổng < 42 ký tự), bổ sung thuộc tính ngành hàng thật.
	if ( mb_strlen( $core, 'UTF-8' ) < 29 ) {
		$low = mb_strtolower( $core, 'UTF-8' );
		if ( false === strpos( $low, 'bé' ) && false === strpos( $low, 'trẻ em' ) ) {
			$try = $core . ' Cho Bé Thiết Kế Đẹp';
		} else {
			$try = $core . ' Thiết Kế Chuẩn Hàn';
		}
		if ( mb_strlen( $try, 'UTF-8' ) <= $max_core ) {
			$core = $try;
		} elseif ( mb_strlen( $core . ' Thiết Kế Đẹp', 'UTF-8' ) <= $max_core ) {
			$core .= ' Thiết Kế Đẹp';
		}
	}

	$core = nexxi_seo_trim_chars( $core, $max_core );
	return $core . $suffix;
}

/**
 * Xây dựng <meta name="description"> (130–156 ký tự) cho trang chi tiết sản phẩm,
 * tự động chuẩn hóa "7 ngày" -> "đổi hàng 15 ngày".
 *
 * @param int $post_id ID sản phẩm.
 * @return string
 */
function nexxi_seo_build_product_desc( $post_id ) {
	if ( $post_id <= 0 ) {
		return '';
	}

	foreach ( array( '_nexxi_seo_desc', '_yoast_wpseo_metadesc' ) as $mkey ) {
		$raw = trim( (string) get_post_meta( $post_id, $mkey, true ) );
		if ( '' !== $raw && false === strpos( $raw, '%%' ) ) {
			$desc = nexxi_seo_clean_product_title( $raw );
			$desc = nexxi_seo_normalize_return_policy_text( $desc );
			$len  = mb_strlen( $desc, 'UTF-8' );
			if ( $len >= 120 && $len <= 155 ) {
				return $desc;
			}
			if ( $len > 155 ) {
				$tail_short = '. Chính hãng NEXXI Kids, đổi hàng 15 ngày.';
				$tail_long  = '. Chính hãng NEXXI Kids, miễn phí ship & đổi hàng 15 ngày.';
				$head       = rtrim( nexxi_seo_trim_chars( $desc, 155 - mb_strlen( $tail_short, 'UTF-8' ) ), '.! ' );
				$cand       = $head . $tail_short;
				if ( mb_strlen( $cand, 'UTF-8' ) < 120 && mb_strlen( $head . $tail_long, 'UTF-8' ) <= 155 ) {
					$cand = $head . $tail_long;
				}
				return nexxi_seo_trim_chars( $cand, 155 );
			}
			if ( $len >= 50 && $len < 120 ) {
				$base_d = rtrim( $desc, '.! ' );
				foreach ( array(
					'. Chính hãng NEXXI Kids, miễn phí ship toàn quốc & đổi hàng 15 ngày.',
					'. Chính hãng NEXXI Kids, miễn phí ship & đổi hàng 15 ngày.',
					'. Chính hãng NEXXI Kids, đổi hàng 15 ngày.',
				) as $suffix_d ) {
					$try_d = $base_d . $suffix_d;
					$tlen  = mb_strlen( $try_d, 'UTF-8' );
					if ( $tlen >= 120 && $tlen <= 155 ) {
						return $try_d;
					}
				}
			}
		}
	}

	$post  = get_post( $post_id );
	$title = nexxi_seo_clean_product_title( $post instanceof WP_Post ? $post->post_title : get_the_title( $post_id ) );
	$short = $post instanceof WP_Post ? nexxi_seo_clean_product_title( $post->post_excerpt ) : '';
	$short = nexxi_seo_normalize_return_policy_text( $short );

	$cta_tail = ' – vải mềm mát, miễn phí ship toàn quốc & đổi hàng 15 ngày tại NEXXI Kids.'; // 74 ký tự.
	if ( '' !== $short && mb_strlen( $short, 'UTF-8' ) >= 60 ) {
		$short_tail = ' Chính hãng NEXXI Kids, đổi hàng 15 ngày.'; // 41 ký tự.
		$lead       = nexxi_seo_trim_chars( $short, 154 - mb_strlen( $short_tail, 'UTF-8' ) );
		$candidate  = rtrim( $lead, '.! ' ) . '.' . $short_tail;
		if ( mb_strlen( $candidate, 'UTF-8' ) >= 120 && mb_strlen( $candidate, 'UTF-8' ) <= 155 ) {
			return $candidate;
		}
	}

	$max_lead = 155 - mb_strlen( $cta_tail, 'UTF-8' ); // 81 ký tự.
	$lead     = nexxi_seo_trim_chars( $title, $max_lead );
	if ( mb_strlen( $lead . $cta_tail, 'UTF-8' ) < 125 ) {
		$lead = $lead . ' thiết kế chuẩn Hàn cho bé (12–45kg)';
		$lead = nexxi_seo_trim_chars( $lead, $max_lead );
	}
	return nexxi_seo_trim_chars( $lead . $cta_tail, 155 );
}

/**
 * Xây dựng <title> gọn đẹp (38–60 ký tự, không có "Lưu trữ ") cho Danh mục & Thẻ sản phẩm.
 *
 * @param WP_Term $term Đối tượng danh mục/thẻ.
 * @return string
 */
function nexxi_seo_build_term_title( WP_Term $term ) {
	$name   = nexxi_seo_format_term_name( $term->name );
	$suffix = ' | NEXXI Kids'; // 13 ký tự.
	if ( '' === $name ) {
		return 'Danh Mục Quần Áo Trẻ Em Thiết Kế | NEXXI Kids';
	}

	$low      = mb_strtolower( $name, 'UTF-8' );
	$has_kids = ( false !== strpos( $low, 'bé' ) || false !== strpos( $low, 'trẻ em' ) );

	$candidates = $has_kids
		? array(
			$name . ' Thiết Kế Hàn Quốc' . $suffix,
			$name . ' Thiết Kế Đẹp' . $suffix,
			$name . ' Cao Cấp' . $suffix,
			$name . $suffix,
		)
		: array(
			$name . ' Cho Bé Thiết Kế Hàn Quốc' . $suffix,
			$name . ' Cho Bé Thiết Kế Đẹp' . $suffix,
			$name . ' Cho Bé' . $suffix,
			$name . $suffix,
		);

	foreach ( $candidates as $cand ) {
		$len = mb_strlen( $cand, 'UTF-8' );
		if ( $len >= 36 && $len <= 60 ) {
			return $cand;
		}
	}

	$trimmed = nexxi_seo_trim_chars( $name, 60 - mb_strlen( $suffix, 'UTF-8' ) );
	return $trimmed . $suffix;
}

/**
 * Xây dựng <meta name="description"> (130–155 ký tự) cho Danh mục & Thẻ sản phẩm.
 *
 * @param WP_Term $term Đối tượng danh mục/thẻ.
 * @return string
 */
function nexxi_seo_build_term_desc( WP_Term $term ) {
	// Ưu tiên meta description riêng của term trong Yoast nếu hợp lệ (120–158 ký tự).
	$tax_meta = get_option( 'wpseo_taxonomy_meta', array() );
	if ( is_array( $tax_meta ) && ! empty( $tax_meta[ $term->taxonomy ][ $term->term_id ]['wpseo_desc'] ) ) {
		$custom = nexxi_seo_clean_product_title( $tax_meta[ $term->taxonomy ][ $term->term_id ]['wpseo_desc'] );
		$custom = nexxi_seo_normalize_return_policy_text( $custom );
		$clen   = mb_strlen( $custom, 'UTF-8' );
		if ( $clen >= 120 && $clen <= 158 ) {
			return $custom;
		}
	}

	$name     = nexxi_seo_format_term_name( $term->name );
	$low_name = mb_strtolower( $name, 'UTF-8' );
	$has_kids = ( false !== strpos( $low_name, 'bé' ) || false !== strpos( $low_name, 'trẻ em' ) );
	$subject  = $has_kids ? $low_name : ( $low_name . ' cho bé' );

	$tpl_long  = sprintf(
		'Mua %s chính hãng NEXXI Kids thiết kế Hàn Quốc (12–45kg): chất vải mềm mát, lên phom xinh, miễn phí ship toàn quốc & đổi hàng 15 ngày.',
		$subject
	);
	if ( mb_strlen( $tpl_long, 'UTF-8' ) <= 156 ) {
		return $tpl_long;
	}

	$tpl_short = sprintf(
		'Khám phá %s NEXXI Kids (12–45kg): vải mềm mát, chuẩn phom Hàn, miễn phí ship toàn quốc & đổi hàng 15 ngày.',
		nexxi_seo_trim_chars( $subject, 45 )
	);
	return nexxi_seo_trim_chars( $tpl_short, 156 );
}

/**
 * Bản đồ <title> và <meta name="description"> riêng biệt cho các trang tĩnh của NEXXI Kids.
 *
 * @param string $slug Slug trang tĩnh.
 * @return array{title:string,desc:string}|null
 */
function nexxi_seo_static_page_meta( $slug ) {
	$map = array(
		'gioi-thieu'         => array(
			'title' => 'Giới Thiệu NEXXI Kids – Thời Trang Trẻ Em Thiết Kế Hàn Quốc',
			'desc'  => 'Giới thiệu NEXXI Kids Fashion (Hộ Kinh Doanh Ái Loan): thời trang trẻ em Hàn Quốc 12–45kg, giảm đến 40%, freeship đơn mua mới, đổi hàng 15 ngày.',
		),
		'lien-he'            => array(
			'title' => 'Liên Hệ Tư Vấn Size & Hỗ Trợ Khách Hàng | NEXXI Kids',
			'desc'  => 'Liên hệ NEXXI Kids qua Hotline/Zalo 0942 958 091 (8h–17h) để được tư vấn chọn size quần áo trẻ em 12–45kg, tra cứu đơn hàng và hợp tác đại lý sỉ lẻ.',
		),
		'doi-tra'            => array(
			'title' => 'Chính Sách Đổi Trả Trong 15 Ngày Minh Bạch | NEXXI Kids',
			'desc'  => 'Chính sách đổi trả 15 ngày NEXXI Kids: xem hàng đồng kiểm shipper; đổi size/màu/mẫu ngang hoặc hơn giá hỗ trợ ship 1 chiều; miễn phí 2 chiều khi lỗi NSX.',
		),
		'van-chuyen'         => array(
			'title' => 'Chính Sách Vận Chuyển & Giao Hàng Toàn Quốc | NEXXI Kids',
			'desc'  => 'Chính sách vận chuyển NEXXI Kids: freeship toàn quốc cho đơn đặt mua mới & đơn lỗi NSX, hỗ trợ xem hàng đồng kiểm cùng shipper trước khi nhận.',
		),
		'chinh-sach-bao-mat' => array(
			'title' => 'Chính Sách Bảo Mật Thông Tin & Quyền Riêng Tư | NEXXI Kids',
			'desc'  => 'Chính sách bảo mật thông tin và bảo vệ dữ liệu cá nhân tại NEXXI Kids theo Luật số 91/2025/QH15 và Nghị định 356/2025/NĐ-CP, minh bạch quyền chủ thể dữ liệu.',
		),
		'dieu-khoan-su-dung' => array(
			'title' => 'Điều Khoản Sử Dụng & Mua Hàng Trực Tuyến | NEXXI Kids',
			'desc'  => 'Điều khoản mua sắm bán lẻ và bán sỉ tại NEXXI Kids dành cho phụ huynh, người giám hộ và đối tác từ đủ 18 tuổi trở lên, minh bạch quyền lợi đổi trả.',
		),
	);
	return isset( $map[ $slug ] ) ? $map[ $slug ] : null;
}

/**
 * Xây dựng <title> trọn nghĩa cho bài viết Blog (ưu tiên Yoast SEO Title trước khi fallback cắt post_title).
 *
 * @param int    $post_id       ID bài viết.
 * @param string $fallback_raw  Tiêu đề H1 gốc (post_title).
 * @param string $current_title Tiêu đề truyền qua filter wpseo_title / pre_get_document_title.
 * @return string
 */
function nexxi_seo_build_post_title( $post_id, $fallback_raw = '', $current_title = '' ) {
	$suffix = ' | NEXXI Kids';

	// Ưu tiên 1: Đọc _yoast_wpseo_title đã biên tập trọn nghĩa.
	if ( $post_id > 0 && function_exists( 'get_post_meta' ) ) {
		$raw_yoast = (string) get_post_meta( $post_id, '_yoast_wpseo_title', true );
		if ( '' !== trim( $raw_yoast ) ) {
			$stripped_yoast = preg_replace( '/%%[^%]+%%/u', '', $raw_yoast );
			$yoast_clean    = nexxi_seo_clean_product_title( (string) $stripped_yoast );
			$yoast_clean    = nexxi_seo_normalize_return_policy_text( $yoast_clean );
			$yoast_clean    = trim( $yoast_clean, " \t\n\r\0\x0B|-–—" );
			$ylen           = mb_strlen( $yoast_clean, 'UTF-8' );
			if ( $ylen >= 15 && $ylen <= 65 ) {
				if ( false === stripos( $yoast_clean, 'nexxi' ) && $ylen <= 48 ) {
					return $yoast_clean . $suffix;
				}
				return $yoast_clean;
			}
		}
	}

	$raw_title = '' !== $fallback_raw ? $fallback_raw : ( ( $post_id > 0 && function_exists( 'get_the_title' ) ) ? get_the_title( $post_id ) : '' );
	$clean_raw = nexxi_seo_normalize_return_policy_text( nexxi_seo_clean_product_title( $raw_title ) );

	// Ưu tiên 2: Giữ $current_title hợp lệ (20–65 ký tự, sạch template %% & 'Lưu trữ', không phải chuỗi cắt ngang thô).
	if ( is_string( $current_title ) && '' !== trim( $current_title )
		&& false === strpos( $current_title, '%%' )
		&& false === stripos( $current_title, 'Lưu trữ' )
	) {
		$cur = nexxi_seo_normalize_return_policy_text( nexxi_seo_clean_product_title( $current_title ) );
		$cl  = mb_strlen( $cur, 'UTF-8' );
		$legacy_trunc = '' !== $clean_raw ? ( nexxi_seo_trim_chars( $clean_raw, 47 ) . $suffix ) : '';
		if ( $cl >= 20 && $cl <= 65 && $cur !== $legacy_trunc ) {
			return $cur;
		}
	}

	// Ưu tiên 3: Fallback từ post_title trọn nghĩa (ưu tiên giữ trọn vẹn hoặc ngắt theo dấu câu 30–50 ký tự).
	if ( '' !== $clean_raw ) {
		if ( mb_strlen( $clean_raw . $suffix, 'UTF-8' ) <= 62 ) {
			return $clean_raw . $suffix;
		}
		if ( mb_strlen( $clean_raw, 'UTF-8' ) <= 60 ) {
			return $clean_raw;
		}
		if ( preg_match_all( '/\s*(?:[–—:|]|,\s+)/u', $clean_raw, $pm, PREG_OFFSET_CAPTURE ) ) {
			$best_clause = '';
			foreach ( $pm[0] as $m ) {
				$prefix = trim( substr( $clean_raw, 0, (int) $m[1] ), " \t\n\r\0\x0B,;:-–—|" );
				$plen   = mb_strlen( $prefix, 'UTF-8' );
				if ( $plen >= 30 && $plen <= 50 ) {
					$best_clause = $prefix;
				}
			}
			if ( '' !== $best_clause ) {
				return mb_strlen( $best_clause, 'UTF-8' ) <= 47
					? ( $best_clause . $suffix )
					: ( $best_clause . ' | NEXXI' );
			}
		}
		return nexxi_seo_trim_chars( $clean_raw, 47 ) . $suffix;
	}

	return (string) $current_title;
}

/**
 * Xác định <title> chuẩn SEO (35–60 ký tự) cho trang hiện tại.
 *
 * @param string $current_title Tiêu đề hiện tại.
 * @return string
 */
function nexxi_seo_resolve_title( $current_title = '' ) {
	if ( is_front_page() ) {
		return NEXXI_SEO_HOME_TITLE;
	}

	if ( function_exists( 'is_shop' ) && is_shop() && ! is_search() ) {
		if ( ! empty( $_GET['on_sale'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return 'Flash Sale Quần Áo Trẻ Em Ưu Đãi Hot | NEXXI Kids';
		}
		$paged = max( 1, (int) get_query_var( 'paged' ) );
		if ( $paged > 1 ) {
			return 'Cửa Hàng Quần Áo Trẻ Em – Trang ' . $paged . ' | NEXXI Kids';
		}
		return 'Cửa Hàng Quần Áo Trẻ Em Thiết Kế Mới | NEXXI Kids';
	}

	if ( ( function_exists( 'is_product_category' ) && is_product_category() )
		|| ( function_exists( 'is_product_tag' ) && is_product_tag() )
		|| ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() )
	) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			return nexxi_seo_build_term_title( $term );
		}
	}

	if ( is_singular( 'product' ) ) {
		return nexxi_seo_build_product_title( (int) get_queried_object_id() );
	}

	if ( is_page() ) {
		$page = get_queried_object();
		if ( $page instanceof WP_Post ) {
			$static = nexxi_seo_static_page_meta( $page->post_name );
			if ( $static ) {
				return $static['title'];
			}
			$clean = nexxi_seo_clean_product_title( $page->post_title );
			if ( '' !== $clean ) {
				$cand = nexxi_seo_trim_chars( $clean, 47 ) . ' | NEXXI Kids';
				return $cand;
			}
		}
	}

	if ( is_singular( 'post' ) ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			$built = nexxi_seo_build_post_title( (int) $post->ID, (string) $post->post_title, (string) $current_title );
			if ( '' !== $built ) {
				return $built;
			}
		}
	}

	// Bóc chữ "Lưu trữ " nếu rơi vào bất kỳ archive phụ nào khác.
	if ( is_string( $current_title ) && '' !== $current_title ) {
		$cleaned = trim( (string) preg_replace( '/^Lưu\s+trữ\s+/iu', '', $current_title ) );
		return $cleaned;
	}

	return (string) $current_title;
}
add_filter( 'wpseo_title', 'nexxi_seo_resolve_title', 99 );
add_filter( 'pre_get_document_title', 'nexxi_seo_resolve_title', 99 );
add_filter( 'wpseo_opengraph_title', 'nexxi_seo_resolve_title', 99 );

/**
 * Xác định <meta name="description"> chuẩn SEO (120–158 ký tự) cho trang hiện tại.
 *
 * @param string $current_desc Mô tả hiện tại.
 * @return string
 */
function nexxi_seo_resolve_metadesc( $current_desc = '' ) {
	if ( is_front_page() ) {
		return NEXXI_SEO_HOME_DESC;
	}

	// Không cần ép mô tả quảng cáo trên các trang tiện ích noindex.
	if ( nexxi_seo_is_noindex_context() ) {
		return (string) $current_desc;
	}

	if ( function_exists( 'is_shop' ) && is_shop() && ! is_search() ) {
		if ( ! empty( $_GET['on_sale'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return 'Săn Flash Sale quần áo trẻ em thiết kế NEXXI Kids (12–45kg): đầm bé gái, đồ bộ bé trai giảm sâu chuẩn Hàn, miễn phí ship toàn quốc, đổi hàng 15 ngày.';
		}
		return 'Khám phá bộ sưu tập quần áo trẻ em NEXXI Kids thiết kế mới (12–45kg): đầm bé gái, set bộ bé trai chuẩn Hàn, vải mềm mát, freeship & đổi trả 15 ngày.';
	}

	if ( ( function_exists( 'is_product_category' ) && is_product_category() )
		|| ( function_exists( 'is_product_tag' ) && is_product_tag() )
		|| ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() )
	) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			return nexxi_seo_build_term_desc( $term );
		}
	}

	if ( is_singular( 'product' ) ) {
		return nexxi_seo_build_product_desc( (int) get_queried_object_id() );
	}

	if ( is_page() ) {
		$page = get_queried_object();
		if ( $page instanceof WP_Post ) {
			$custom = nexxi_seo_normalize_return_policy_text( trim( (string) $current_desc ) );
			if ( mb_strlen( $custom, 'UTF-8' ) >= 120 && mb_strlen( $custom, 'UTF-8' ) <= 158 ) {
				return $custom;
			}
			$static = nexxi_seo_static_page_meta( $page->post_name );
			if ( $static ) {
				return $static['desc'];
			}
			$excerpt = nexxi_seo_clean_product_title( $page->post_excerpt ?: wp_trim_words( $page->post_content, 36, '' ) );
			if ( mb_strlen( $excerpt, 'UTF-8' ) >= 60 ) {
				$tail = ' Xem chi tiết tại NEXXI Kids Fashion.';
				return rtrim( nexxi_seo_trim_chars( $excerpt, 155 - mb_strlen( $tail, 'UTF-8' ) ), '.! ' ) . '.' . $tail;
			}
			return NEXXI_SEO_HOME_DESC;
		}
	}

	if ( is_singular( 'post' ) ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			$custom = nexxi_seo_normalize_return_policy_text( trim( (string) $current_desc ) );
			if ( mb_strlen( $custom, 'UTF-8' ) >= 120 && mb_strlen( $custom, 'UTF-8' ) <= 158 ) {
				return $custom;
			}
			$excerpt = nexxi_seo_clean_product_title( $post->post_excerpt ?: wp_trim_words( $post->post_content, 36, '' ) );
			if ( '' !== $excerpt ) {
				$tail = ' Cẩm nang chọn đồ cho bé từ NEXXI Kids.';
				return rtrim( nexxi_seo_trim_chars( $excerpt, 155 - mb_strlen( $tail, 'UTF-8' ) ), '.! ' ) . '.' . $tail;
			}
		}
	}

	$norm = nexxi_seo_normalize_return_policy_text( trim( (string) $current_desc ) );
	return '' !== $norm ? $norm : NEXXI_SEO_HOME_DESC;
}
add_filter( 'wpseo_metadesc', 'nexxi_seo_resolve_metadesc', 99 );
add_filter( 'wpseo_opengraph_desc', 'nexxi_seo_resolve_metadesc', 99 );
add_filter(
	'wpseo_schema_website',
	static function ( $data ) {
		if ( is_array( $data ) ) {
			$data['description'] = NEXXI_SEO_HOME_DESC;
		}
		return $data;
	},
	99
);

/**
 * Kiểm tra trang hiện tại có phải danh mục Bé Trai (trang-phuc-be-trai hoặc danh mục con của nó) hay không.
 *
 * @return bool
 */
function nexxi_seo_is_boys_category_context() {
	if ( ! function_exists( 'is_product_category' ) || ! is_product_category() ) {
		return false;
	}
	$term = get_queried_object();
	if ( ! $term instanceof WP_Term ) {
		return false;
	}
	if ( 'trang-phuc-be-trai' === $term->slug ) {
		return true;
	}
	foreach ( (array) get_ancestors( (int) $term->term_id, 'product_cat' ) as $anc_id ) {
		$anc = get_term( (int) $anc_id, 'product_cat' );
		if ( $anc instanceof WP_Term && 'trang-phuc-be-trai' === $anc->slug ) {
			return true;
		}
	}
	return false;
}

/**
 * Xác định URL ảnh OpenGraph / Twitter Card tối ưu cho trang hiện tại
 * (ảnh SP -> album/biến thể -> banner Bé Trai cho danh mục Bé Trai -> banner thương hiệu).
 *
 * @param string $current_img Ảnh OG hiện tại (nếu có).
 * @return string
 */
function nexxi_seo_resolve_og_image( $current_img = '' ) {
	$cur         = trim( (string) $current_img );
	$boys_banner = home_url( '/wp-content/uploads/2026/12/nexxi-banner-be-trai.webp' );

	// Danh mục Bé Trai & danh mục con: luôn ưu tiên ảnh riêng của danh mục hoặc banner Bé Trai thay vì lookbook váy đầm bé gái.
	if ( nexxi_seo_is_boys_category_context() ) {
		$q_term = get_queried_object();
		if ( $q_term instanceof WP_Term ) {
			$t_thumb_id = (int) get_term_meta( (int) $q_term->term_id, 'thumbnail_id', true );
			if ( $t_thumb_id > 0 ) {
				$t_url = wp_get_attachment_image_url( $t_thumb_id, 'full' );
				if ( $t_url ) {
					return $t_url;
				}
			}
		}
		if ( '' === $cur || false !== stripos( $cur, 'lookbook-dam-vay' ) ) {
			return $boys_banner;
		}
	}

	if ( '' !== $cur ) {
		return $cur;
	}

	if ( is_singular( 'product' ) ) {
		$pid     = (int) get_queried_object_id();
		$product = ( $pid > 0 && function_exists( 'wc_get_product' ) ) ? wc_get_product( $pid ) : null;
		if ( $product instanceof WC_Product ) {
			$img_id = (int) $product->get_image_id();
			if ( $img_id > 0 ) {
				$url = wp_get_attachment_image_url( $img_id, 'full' );
				if ( $url ) {
					return $url;
				}
			}
			foreach ( (array) $product->get_gallery_image_ids() as $gid ) {
				$url = wp_get_attachment_image_url( (int) $gid, 'full' );
				if ( $url ) {
					return $url;
				}
			}
			if ( $product->is_type( 'variable' ) ) {
				foreach ( (array) $product->get_children() as $vid ) {
					$v_thumb = (int) get_post_meta( (int) $vid, '_thumbnail_id', true );
					if ( $v_thumb > 0 ) {
						$url = wp_get_attachment_image_url( $v_thumb, 'full' );
						if ( $url ) {
							return $url;
						}
					}
				}
			}
		}
	}

	if ( is_singular() ) {
		$thumb_id = (int) get_post_thumbnail_id( get_queried_object_id() );
		if ( $thumb_id > 0 ) {
			$url = wp_get_attachment_image_url( $thumb_id, 'full' );
			if ( $url ) {
				return $url;
			}
		}
	}

	return nexxi_seo_default_og_image();
}
add_filter( 'wpseo_opengraph_image', 'nexxi_seo_resolve_og_image', 99 );
add_filter( 'wpseo_twitter_image', 'nexxi_seo_resolve_og_image', 99 );

// Đảm bảo Yoast SEO v14–v28 luôn nạp ảnh OG dự phòng đúng ngữ cảnh (bao gồm banner Bé Trai cho danh mục Bé Trai),
// nhưng tuyệt đối không chèn ảnh fallback đứng trước ảnh đại diện thật trên bài viết/sản phẩm & REST API.
add_action(
	'wpseo_add_opengraph_images',
	static function ( $image_container ) {
		if ( ! is_object( $image_container ) ) {
			return;
		}
		if ( method_exists( $image_container, 'has_images' ) && $image_container->has_images() ) {
			return;
		}
		if ( is_singular() && has_post_thumbnail( (int) get_queried_object_id() ) ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			global $post;
			if ( $post instanceof WP_Post && has_post_thumbnail( (int) $post->ID ) ) {
				return;
			}
			return;
		}
		$fallback = nexxi_seo_resolve_og_image( '' );
		if ( '' === $fallback ) {
			return;
		}
		if ( method_exists( $image_container, 'add_image_by_url' ) ) {
			$image_container->add_image_by_url( $fallback );
		} elseif ( method_exists( $image_container, 'add_image' ) ) {
			$image_container->add_image( array( 'url' => $fallback ) );
		}
	},
	99
);

// Bảo đảm mọi trang công khai đều có <meta name="twitter:image"> khi KHÔNG dùng Yoast (tránh sinh đúp 2 thẻ khi Yoast đã xuất qua wpseo_twitter_image).
add_action(
	'wp_head',
	static function () {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return;
		}
		if ( is_admin() || nexxi_seo_is_noindex_context() ) {
			return;
		}
		if ( is_singular() ) {
			$custom_tw = trim( (string) get_post_meta( (int) get_queried_object_id(), '_yoast_wpseo_twitter-image', true ) );
			if ( '' !== $custom_tw ) {
				return;
			}
		}
		$tw_img = nexxi_seo_resolve_og_image( '' );
		if ( '' !== $tw_img ) {
			echo '<meta name="twitter:image" content="' . esc_url( $tw_img ) . '" />' . "\n";
		}
	},
	25
);

/**
 * Fallback trực tiếp tại wp_head khi môi trường không bật plugin Yoast SEO.
 */
add_action(
	'wp_head',
	static function () {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return;
		}
		// Trên trang chi tiết SP không có Yoast, Nexxi_Web_Product_Manager::output_seo_head() đã xuất thẻ cơ bản.
		if ( is_singular( 'product' ) && class_exists( 'Nexxi_Web_Product_Manager' ) ) {
			return;
		}

		$canonical = nexxi_seo_resolve_canonical_url( '' );
		$title     = nexxi_seo_resolve_title( '' );
		$desc      = nexxi_seo_resolve_metadesc( '' );
		$og_img    = nexxi_seo_resolve_og_image( '' );

		if ( '' !== $desc && ! nexxi_seo_is_noindex_context() ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
		if ( '' !== $canonical && ! nexxi_seo_is_noindex_context() ) {
			remove_action( 'wp_head', 'rel_canonical' );
			echo '<link rel="canonical" href="' . esc_url( $canonical ) . '">' . "\n";
		}
		if ( ! nexxi_seo_is_noindex_context() ) {
			echo '<meta property="og:locale" content="vi_VN">' . "\n";
			echo '<meta property="og:type" content="website">' . "\n";
			echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
			if ( '' !== $desc ) {
				echo '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
			}
			if ( '' !== $canonical ) {
				echo '<meta property="og:url" content="' . esc_url( $canonical ) . '">' . "\n";
			}
			if ( '' !== $og_img ) {
				echo '<meta property="og:image" content="' . esc_url( $og_img ) . '">' . "\n";
			}
			echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
		}
	},
	3
);

/**
 * Dự phòng đồng bộ 1 lần cho .htaccess Edge Rules v3 (HTTP_AUTHORIZATION, 1-hop HTTPS/non-www,
 * pass-through & LiteSpeed Edge cache cho llms.txt/robots.txt, Fast 404 /.well-known/*,
 * ForceType UTF-8 llms.txt & 5 Security Headers) khi theme được cập nhật trước plugin nexxi-kids-commerce.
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
	add_action( 'init', 'nexxi_ensure_htaccess_edge_rules', 3 );
}
