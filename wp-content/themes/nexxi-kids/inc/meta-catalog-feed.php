<?php
/**
 * NEXXI Kids — Meta Catalog XML Feed (RSS 2.0 / Google Base Namespace) cho WooCommerce.
 *
 * Kiến trúc Dual-Layer hiệu năng cao, đồng bộ khớp mã sản phẩm với Meta Pixel & CAPI:
 * 1. Tệp bộ nhớ đệm tĩnh ghi nguyên tử (atomic temp file -> rename):
 *    wp-content/uploads/nexxi-feeds/meta-catalog.xml
 * 2. Route động ưu tiên cao tại template_redirect priority 0 (hoạt động ngay sau deploy,
 *    không cần flush permalinks):
 *    - Chính (khuyên dùng cho Meta Commerce Manager): https://nexxi.vn/nexxi-meta-catalog.xml
 *    - Bí danh query: https://nexxi.vn/?nexxi_meta_catalog_feed=1
 *    - Tĩnh dự phòng (Zero-PHP): https://nexxi.vn/wp-content/uploads/nexxi-feeds/meta-catalog.xml
 * 3. Tự động làm mới bằng WP-Cron định kỳ mỗi giờ + Debounced Cron (trễ 120s, chống trùng)
 *    khi sản phẩm, tồn kho, Flash Sale hoặc Giảm Giá SP thay đổi + tự build khi nâng phiên bản theme.
 * 4. Chuẩn hóa dữ liệu nghiêm ngặt:
 *    - <g:id> gọi chính xác nexxi_meta_pixel_content_id( $product ) khớp 1-1 với content_ids Pixel/CAPI.
 *    - Làm sạch mã lô POS, lọc từ vi phạm Luật Quảng cáo & SHTT Việt Nam, lọc ảnh lỗi/watermark WINWIN.
 *    - Tính giá gốc/giá giảm thực tế theo Giảm Giá SP + Flash Sale, tính tồn kho thực trên biến thể hợp lệ.
 *    - Gắn đủ 5 nhãn custom_label_0..4 phục vụ phân nhóm Product Set cho chiến dịch Nexxi-03.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'NEXXI_META_CATALOG_DIR_NAME' ) ) {
	define( 'NEXXI_META_CATALOG_DIR_NAME', 'nexxi-feeds' );
}
if ( ! defined( 'NEXXI_META_CATALOG_FILE_NAME' ) ) {
	define( 'NEXXI_META_CATALOG_FILE_NAME', 'meta-catalog.xml' );
}
if ( ! defined( 'NEXXI_META_CATALOG_ROUTE_PATH' ) ) {
	define( 'NEXXI_META_CATALOG_ROUTE_PATH', '/nexxi-meta-catalog.xml' );
}
if ( ! defined( 'NEXXI_META_CATALOG_CACHE_TTL' ) ) {
	define( 'NEXXI_META_CATALOG_CACHE_TTL', 3600 );
}
if ( ! defined( 'NEXXI_META_CATALOG_LOCK_KEY' ) ) {
	define( 'NEXXI_META_CATALOG_LOCK_KEY', 'nexxi_meta_catalog_build_lock' );
}
if ( ! defined( 'NEXXI_META_CATALOG_STATS_OPT' ) ) {
	define( 'NEXXI_META_CATALOG_STATS_OPT', 'nexxi_meta_catalog_feed_stats' );
}
if ( ! defined( 'NEXXI_META_CATALOG_BOOT_VER_OPT' ) ) {
	define( 'NEXXI_META_CATALOG_BOOT_VER_OPT', 'nexxi_meta_catalog_boot_ver' );
}
if ( ! defined( 'NEXXI_META_CATALOG_HOURLY_HOOK' ) ) {
	define( 'NEXXI_META_CATALOG_HOURLY_HOOK', 'nexxi_meta_catalog_hourly_cron' );
}
if ( ! defined( 'NEXXI_META_CATALOG_REBUILD_HOOK' ) ) {
	define( 'NEXXI_META_CATALOG_REBUILD_HOOK', 'nexxi_meta_catalog_rebuild_cron' );
}

/* ==========================================================================
 * 1. ĐƯỜNG DẪN TỆP CACHE TĨNH & ĐƯỜNG DẪN ROUTE FEED
 * ========================================================================== */

/**
 * Lấy toàn bộ đường dẫn vật lý và URL công khai của Meta Catalog Feed.
 *
 * @return array{dir:string,file:string,index:string,route_url:string,query_url:string,static_url:string}
 */
function nexxi_meta_catalog_get_paths() {
	$uploads    = wp_upload_dir();
	$basedir    = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : ( WP_CONTENT_DIR . '/uploads' );
	$baseurl    = isset( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : content_url( '/uploads' );
	$dir        = trailingslashit( $basedir ) . NEXXI_META_CATALOG_DIR_NAME;
	$file       = $dir . '/' . NEXXI_META_CATALOG_FILE_NAME;
	$index      = $dir . '/index.php';
	$home_https = ( 0 === stripos( (string) home_url( '/' ), 'https://' ) ) || is_ssl();
	$scheme     = $home_https ? 'https' : null;
	$static_url = trailingslashit( set_url_scheme( $baseurl, $scheme ) ) . NEXXI_META_CATALOG_DIR_NAME . '/' . NEXXI_META_CATALOG_FILE_NAME;
	$route_url  = set_url_scheme( home_url( NEXXI_META_CATALOG_ROUTE_PATH ), $scheme );
	$query_url  = add_query_arg( 'nexxi_meta_catalog_feed', '1', set_url_scheme( home_url( '/' ), $scheme ) );

	return array(
		'dir'        => $dir,
		'file'       => $file,
		'index'      => $index,
		'route_url'  => $route_url,
		'query_url'  => $query_url,
		'static_url' => $static_url,
	);
}

/**
 * Bảo đảm thư mục wp-content/uploads/nexxi-feeds tồn tại và có tệp index.php rỗng
 * (chống directory listing nhưng không chặn truy cập trực tiếp file .xml).
 *
 * @param array $paths Mảng đường dẫn từ nexxi_meta_catalog_get_paths().
 * @return bool
 */
function nexxi_meta_catalog_ensure_dir( array $paths ) {
	if ( ! is_dir( $paths['dir'] ) ) {
		if ( ! wp_mkdir_p( $paths['dir'] ) ) {
			return false;
		}
	}
	if ( ! is_file( $paths['index'] ) && is_writable( $paths['dir'] ) ) {
		@file_put_contents( $paths['index'], "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
	return is_dir( $paths['dir'] ) && is_writable( $paths['dir'] );
}

/* ==========================================================================
 * 2. BỘ LỌC VĂN BẢN, XML 1.0 & TUÂN THỦ PHÁP LUẬT QUẢNG CÁO VIỆT NAM
 * ========================================================================== */

/**
 * Làm sạch chuỗi ký tự điều khiển không hợp lệ theo XML 1.0 và escape chuẩn ENT_XML1.
 *
 * @param mixed $value Giá trị văn bản đầu vào.
 * @return string
 */
function nexxi_meta_catalog_xml_escape( $value ) {
	$str = (string) $value;
	if ( '' === $str ) {
		return '';
	}
	if ( function_exists( 'wp_check_invalid_utf8' ) ) {
		$str = wp_check_invalid_utf8( $str, true );
	}
	// Loại bỏ hoàn toàn ký tự điều khiển bị cấm trong XML 1.0 và ký tự non-character.
	$clean_ctrl = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $str );
	if ( is_string( $clean_ctrl ) ) {
		$str = $clean_ctrl;
	}
	$clean_nonchar = preg_replace( '/[\x{FFFE}\x{FFFF}]/u', '', $str );
	if ( is_string( $clean_nonchar ) ) {
		$str = $clean_nonchar;
	}
	return htmlspecialchars( $str, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
}

/**
 * Tạo một thẻ XML gọn sạch.
 *
 * @param string $tag   Tên thẻ (VD: 'g:title').
 * @param mixed  $value Nội dung thẻ.
 * @return string
 */
function nexxi_meta_catalog_xml_tag( $tag, $value ) {
	return '<' . $tag . '>' . nexxi_meta_catalog_xml_escape( $value ) . '</' . $tag . '>';
}

/**
 * Cắt chuỗi an toàn theo ranh giới từ UTF-8.
 *
 * @param string $text    Văn bản đầu vào.
 * @param int    $max_len Số ký tự tối đa.
 * @return string
 */
function nexxi_meta_catalog_trim_utf8( $text, $max_len ) {
	$clean = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
	$max   = max( 10, (int) $max_len );
	if ( '' === $clean ) {
		return '';
	}
	$len = function_exists( 'mb_strlen' ) ? mb_strlen( $clean, 'UTF-8' ) : strlen( $clean );
	if ( $len <= $max ) {
		return $clean;
	}
	if ( function_exists( 'nexxi_seo_trim_chars' ) ) {
		$trimmed = nexxi_seo_trim_chars( $clean, $max, '' );
		if ( '' !== $trimmed ) {
			return $trimmed;
		}
	}
	$cut = function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, $max, 'UTF-8' ) : substr( $clean, 0, $max );
	$sp  = function_exists( 'mb_strrpos' ) ? mb_strrpos( $cut, ' ', 0, 'UTF-8' ) : strrpos( $cut, ' ' );
	if ( false !== $sp && $sp >= (int) floor( $max * 0.55 ) ) {
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $cut, 0, $sp, 'UTF-8' ) : substr( $cut, 0, $sp );
	}
	return rtrim( $cut, " \t\n\r\0\x0B,;:-–—|+•/(" );
}

/**
 * Chuyển chuỗi viết IN HOA TOÀN BỘ sang Title Case tiếng Việt gọn đẹp, bảo toàn viết tắt hợp lệ.
 *
 * @param string $text Chuỗi đầu vào.
 * @return string
 */
function nexxi_meta_catalog_normalize_title_case( $text ) {
	$clean = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
	if ( '' === $clean ) {
		return '';
	}
	if ( ! function_exists( 'mb_strtoupper' ) || ! function_exists( 'mb_strtolower' ) || ! function_exists( 'mb_convert_case' ) ) {
		return $clean;
	}
	$letters = (string) preg_replace( '/[^\p{L}]/u', '', $clean );
	$l_count = mb_strlen( $letters, 'UTF-8' );
	if ( $l_count < 4 ) {
		return $clean;
	}
	$upper_only = (string) preg_replace( '/[^\p{Lu}]/u', '', $letters );
	$u_count    = mb_strlen( $upper_only, 'UTF-8' );
	if ( $u_count === $l_count || ( $u_count >= 6 && ( $u_count / $l_count ) >= 0.80 ) ) {
		$titled = mb_convert_case( mb_strtolower( $clean, 'UTF-8' ), MB_CASE_TITLE, 'UTF-8' );
		$titled = (string) preg_replace_callback(
			'/(?<![\p{L}\p{N}])(Nexxi|Xs|Xl|Xxl|2xl|3xl|3d|Uv)(?![\p{L}\p{N}])/u',
			static function ( $m ) {
				return strtoupper( $m[1] );
			},
			$titled
		);
		return trim( $titled );
	}
	return $clean;
}

/**
 * Lọc sạch ngôn từ vi phạm Luật Quảng cáo, Luật SHTT & Quy chuẩn Pháp lý Việt Nam
 * (khẳng định "100%", so sánh tuyệt đối, công dụng y khoa, thương hiệu SHTT bên thứ 3,
 * chính sách đổi 7 ngày cũ -> đổi hàng trong vòng 15 ngày).
 *
 * @param string $text     Văn bản gốc.
 * @param bool   $is_title True nếu đang xử lý tiêu đề / màu sắc / nhãn ngắn.
 * @return string
 */
function nexxi_meta_catalog_sanitize_legal_text( $text, $is_title = false ) {
	$clean = trim( (string) $text );
	if ( '' === $clean ) {
		return '';
	}
	if ( function_exists( 'wp_check_invalid_utf8' ) ) {
		$clean = wp_check_invalid_utf8( $clean, true );
	}

	$apply_rules = static function ( $subject, array $rules ) {
		foreach ( $rules as $pattern => $replacement ) {
			$res = preg_replace( $pattern, $replacement, $subject );
			if ( is_string( $res ) ) {
				$subject = $res;
			}
		}
		return $subject;
	};

	// 1. Nhãn hiệu / Nhân vật SHTT bên thứ ba (Luật SHTT, K2/4/7 Đ8 Luật QC).
	$ip_replacements = array(
		'/(?<![\p{L}\p{N}])hồng\s+cina(?![\p{L}\p{N}])/iu'  => 'Hồng Phấn',
		'/(?<![\p{L}\p{N}])hong\s+cina(?![\p{L}\p{N}])/iu'  => 'Hồng Phấn',
		'/(?<![\p{L}\p{N}])cina(?![\p{L}\p{N}])/iu'         => 'Phấn',
		'/(?<![\p{L}\p{N}])(?:hello\s*kitty|kuromi|barbie|kitty|sanrio|cinnamoroll|gucci|dior|disney|marvel|labubu|chanel|louis\s*vuitton|mattel)(?![\p{L}\p{N}])/iu' => '',
	);
	$clean = $apply_rules( $clean, $ip_replacements );

	// 2. Công dụng y khoa / trị liệu (K9 Đ8 Luật QC).
	$medical_replacements = array(
		'/(?<![\p{L}\p{N}])(?:ngừa|phòng\s*ngừa|chống|chữa|trị|điều\s*trị)\s*rôm\s*sảy(?![\p{L}\p{N}])/iu' => $is_title ? 'thoáng mát' : 'thấm hút mồ hôi tốt, giúp bé thoáng mát dễ chịu',
		'/(?<![\p{L}\p{N}])rôm\s*sảy(?![\p{L}\p{N}])/iu'                                                   => $is_title ? 'thoáng mát' : 'bí bách mồ hôi',
		'/(?<![\p{L}\p{N}])viêm\s*da(?:\s*cơ\s*địa)?(?![\p{L}\p{N}])/iu'                                   => 'da nhạy cảm',
		'/(?<![\p{L}\p{N}])chàm\s*sữa(?![\p{L}\p{N}])/iu'                                                  => 'da nhạy cảm',
		'/(?<![\p{L}\p{N}])(?:chữa|trị|điều\s*trị)\s*chàm(?![\p{L}\p{N}])/iu'                              => 'êm dịu cho làn da bé',
		'/(?<![\p{L}\p{N}])kháng\s*khuẩn\s*y\s*tế(?![\p{L}\p{N}])/iu'                                      => 'thân thiện làn da',
		'/(?<![\p{L}\p{N}])diệt\s*(?:vi\s*)?khuẩn(?:\s*gây\s*bệnh|\s*y\s*tế)?(?![\p{L}\p{N}])/iu'          => 'giữ bề mặt vải sạch thoáng',
		'/(?<![\p{L}\p{N}])(?:trị|chữa|ngừa)\s*dị\s*ứng(?![\p{L}\p{N}])/iu'                                => 'êm ái cho làn da nhạy cảm',
		'/(?<![\p{L}\p{N}])chống\s*tia\s*uv\s*100\s*%/iu'                                                  => 'che nắng nhẹ khi bé ra ngoài',
	);
	$clean = $apply_rules( $clean, $medical_replacements );

	// 3. Khẳng định tuyệt đối "100%" & sai kỹ thuật dệt may (K9 & K11 Đ8 Luật QC).
	$abs_replacements = array(
		'/(?:cam\s*kết\s*)?hoàn\s*tiền\s*100\s*%/iu'                                       => 'hỗ trợ đổi hàng trong vòng 15 ngày',
		'/hỗ\s*trợ\s*100\s*%\s*chi\s*phí/iu'                                               => 'hỗ trợ chi phí',
		'/hỗ\s*trợ\s*100\s*%/iu'                                                           => 'hỗ trợ tận tâm',
		'/kate\s*cotton\s*hàn\s*100\s*%/iu'                                                => 'Kate Hàn cotton',
		'/cotton\s*100\s*%\s*(?:4c|co\s*giãn\s*4\s*chiều)/iu'                              => 'thun cotton co giãn 4 chiều',
		'/100\s*%\s*cotton(?:\s*(?:4c|co\s*giãn\s*4\s*chiều))?/iu'                         => 'cotton mềm thoáng',
		'/cotton\s*100\s*%/iu'                                                             => 'cotton mềm thoáng',
		'/100\s*%\s*(?:tự\s*nhiên|organic|sợi\s*tre)/iu'                                   => 'mềm mại thoáng khí',
		'/(cam\s*kết|đảm\s*bảo|an\s*toàn|giống\s*hình|thấm\s*hút|chính\s*hãng|hài\s*lòng|kháng\s*khuẩn|chuẩn\s*form)\s*100\s*%/iu' => '$1',
		'/không\s*(nhăn|phai\s*màu|xù\s*lông)\s*100\s*%/iu'                                => 'hạn chế $1',
		'/(?<!\d)100\s*%/u'                                                                => '',
		'/(?<![\p{L}\p{N}])(?:an\s*toàn\s*)?tuyệt\s*đối(?![\p{L}\p{N}])/iu'                => '',
		'/(?<![\p{L}\p{N}])(?:vĩnh\s*viễn|mãi\s*mãi)(?![\p{L}\p{N}])/iu'                   => 'bền lâu',
	);
	$clean = $apply_rules( $clean, $abs_replacements );

	// 4. Từ ngữ so sánh tuyệt đối (K11 Đ8 Luật QC, Đ34 NĐ 38/2021/NĐ-CP).
	$superlative_replacements = array(
		'/(?<![\p{L}\p{N}])ưu\s*đãi\s*tốt\s*nhất(?![\p{L}\p{N}])/iu'          => 'ưu đãi nổi bật',
		'/(?<![\p{L}\p{N}])bán\s*chạy\s*nhất(?![\p{L}\p{N}])/iu'              => 'được nhiều mẹ chọn',
		'/(?<![\p{L}\p{N}])yêu\s*thích\s*nhất(?![\p{L}\p{N}])/iu'             => 'được nhiều mẹ yêu thích',
		'/(?<![\p{L}\p{N}])tin\s*chọn\s*nhất(?![\p{L}\p{N}])/iu'              => 'được nhiều mẹ tin chọn',
		'/(?<![\p{L}\p{N}])thoải\s*mái\s*nhất(?![\p{L}\p{N}])/iu'             => 'thoải mái',
		'/(?<![\p{L}\p{N}])vừa\s*vặn\s*nhất(?![\p{L}\p{N}])/iu'               => 'vừa vặn',
		'/(?<![\p{L}\p{N}])điểm\s*cộng\s*lớn\s*nhất(?![\p{L}\p{N}])/iu'       => 'điểm cộng nổi bật',
		'/(?<![\p{L}\p{N}])tốt\s*nhất(?![\p{L}\p{N}])/iu'                     => 'chất lượng',
		'/(?<![\p{L}\p{N}])đẹp\s*nhất(?![\p{L}\p{N}])/iu'                     => 'nổi bật',
		'/(?<![\p{L}\p{N}])rẻ\s*nhất(?![\p{L}\p{N}])/iu'                      => 'giá ưu đãi',
		'/(?<![\p{L}\p{N}])lớn\s*nhất(?![\p{L}\p{N}])/iu'                     => 'nổi bật',
		'/(?<![\p{L}\p{N}])mới\s*nhất(?![\p{L}\p{N}])/iu'                     => 'mới ra mắt',
		'/(?<![\p{L}\p{N}])an\s*toàn\s*nhất(?![\p{L}\p{N}])/iu'               => 'êm dịu',
		'/(?<![\p{L}\p{N}])mềm\s*nhất(?![\p{L}\p{N}])/iu'                     => 'mềm mại',
		'/(?<![\p{L}\p{N}])mát\s*nhất(?![\p{L}\p{N}])/iu'                     => 'thoáng mát',
		'/(?<![\p{L}\p{N}])bền\s*nhất(?![\p{L}\p{N}])/iu'                     => 'bền đẹp',
		'/(?<![\p{L}\p{N}])cao\s*cấp\s*nhất(?![\p{L}\p{N}])/iu'               => 'chỉn chu',
		'/(?<![\p{L}\p{N}])uy\s*tín\s*nhất(?![\p{L}\p{N}])/iu'                => 'đáng tin cậy',
		'/(?<![\p{L}\p{N}])chất\s*lượng\s*nhất(?![\p{L}\p{N}])/iu'            => 'chỉn chu',
		'/(?<![\p{L}\p{N}])(?:hot|đỉnh|xịn)\s*nhất(?![\p{L}\p{N}])/iu'        => 'nổi bật',
		'/(?<![\p{L}\p{N}])nhất\s*(?:thị\s*trường|việt\s*nam|hiện\s*nay|phân\s*khúc|ngành\s*hàng)(?![\p{L}\p{N}])/iu' => 'nổi bật',
		'/(?<![\p{L}\p{N}])(?:duy\s*nhất|độc\s*nhất(?:\s*vô\s*nhị)?|độc\s*quyền)(?![\p{L}\p{N}])/iu'                 => 'đặc biệt',
		'/(?<![\p{L}\p{N}])(?:số\s*một|số\s*1|top\s*1|hàng\s*đầu|vô\s*địch|không\s*đối\s*thủ)(?![\p{L}\p{N}])/iu'    => 'nổi bật',
	);
	$clean = $apply_rules( $clean, $superlative_replacements );

	// 5. Đồng bộ chính sách đổi hàng cũ (7 ngày -> 15 ngày).
	$clean = $apply_rules(
		$clean,
		array(
			'/đổi\s*(?:size|trả|hàng)(?:\s*,\s*đổi\s*mẫu)?(?:\s+trong\s+vòng)?\s*0?7\s*ngày/iu' => 'đổi hàng trong vòng 15 ngày',
		)
	);

	// 6. Dọn khoảng trắng và dấu câu thừa sau khi thay thế.
	$clean = $apply_rules(
		$clean,
		array(
			'/\s+([,.;:!?])/u' => '$1',
			'/\s+/u'           => ' ',
		)
	);
	$clean = trim( $clean, " \t\n\r\0\x0B-|/," );

	return $clean;
}

/* ==========================================================================
 * 3. TRÍCH XUẤT & CHUẨN HÓA DỮ LIỆU SẢN PHẨM (GIÁ, TỒN KHO, ẢNH, DANH MỤC)
 * ========================================================================== */

/**
 * Chuẩn hóa tiêu đề sản phẩm sạch cho <g:title> (<= 150 ký tự).
 *
 * @param WC_Product $product Đối tượng sản phẩm WooCommerce.
 * @return string
 */
function nexxi_meta_catalog_build_title( WC_Product $product ) {
	$raw   = (string) $product->get_name();
	$clean = function_exists( 'nexxi_kids_schema_clean_pos_prefix' )
		? nexxi_kids_schema_clean_pos_prefix( $raw )
		: trim( html_entity_decode( wp_strip_all_tags( $raw ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

	// Bóc thêm mã lô POS dạng "2112." / "2208." (không có số sau dấu chấm) lẫn dạng "2408.8" có hoặc không khoảng trắng.
	$stripped = preg_replace( '/^\s*\d{3,4}\.(?:\d+)?(?:\s*[-–:]\s*|\s*)/u', '', $clean );
	if ( is_string( $stripped ) && '' !== trim( $stripped ) ) {
		$clean = trim( $stripped );
	}
	if ( '' !== $clean && function_exists( 'mb_substr' ) && function_exists( 'mb_strtoupper' ) && function_exists( 'mb_strtolower' ) ) {
		$first = mb_substr( $clean, 0, 1, 'UTF-8' );
		if ( $first === mb_strtolower( $first, 'UTF-8' ) && $first !== mb_strtoupper( $first, 'UTF-8' ) ) {
			$clean = mb_strtoupper( $first, 'UTF-8' ) . mb_substr( $clean, 1, null, 'UTF-8' );
		}
	}

	$clean = nexxi_meta_catalog_normalize_title_case( $clean );
	$clean = nexxi_meta_catalog_sanitize_legal_text( $clean, true );
	$clean = nexxi_meta_catalog_trim_utf8( $clean, 150 );
	return $clean;
}

/**
 * Xây dựng mô tả văn bản thuần Plain Text sạch cho <g:description> (<= 1500 ký tự).
 *
 * @param WC_Product $product     Đối tượng sản phẩm WooCommerce.
 * @param string     $clean_title Tiêu đề đã làm sạch.
 * @return string
 */
function nexxi_meta_catalog_build_description( WC_Product $product, $clean_title ) {
	$sanitize_raw = static function ( $html ) {
		if ( function_exists( 'nexxi_kids_schema_sanitize_description_text' ) ) {
			return nexxi_kids_schema_sanitize_description_text( (string) $html );
		}
		$t = (string) $html;
		if ( function_exists( 'strip_shortcodes' ) ) {
			$t = strip_shortcodes( $t );
		}
		$t = (string) preg_replace( '~</?(?:p|div|br|li|ul|ol|h[1-6]|tr|td|th|blockquote|section|article)\b[^>]*>~iu', ' ', $t );
		$t = html_entity_decode( wp_strip_all_tags( $t ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$t = (string) preg_replace( '/(?<!\p{L})(?<!\p{N})#[\p{L}\p{N}_-]+/u', ' ', $t );
		return trim( (string) preg_replace( '/\s+/u', ' ', $t ) );
	};

	$short_txt = $sanitize_raw( $product->get_short_description() );
	$full_txt  = $sanitize_raw( $product->get_description() );
	$combined  = '';

	if ( '' !== $short_txt && '' !== $full_txt ) {
		$short_len = function_exists( 'mb_strlen' ) ? mb_strlen( $short_txt, 'UTF-8' ) : strlen( $short_txt );
		if ( $short_len >= 160 ) {
			$combined = $short_txt;
		} else {
			$short_prefix = function_exists( 'mb_substr' ) ? mb_substr( $short_txt, 0, 60, 'UTF-8' ) : substr( $short_txt, 0, 60 );
			if ( '' !== $short_prefix && false !== stripos( $full_txt, $short_prefix ) ) {
				$combined = $full_txt;
			} else {
				$combined = rtrim( $short_txt, ". \t\n\r" ) . '. ' . $full_txt;
			}
		}
	} elseif ( '' !== $short_txt ) {
		$combined = $short_txt;
	} elseif ( '' !== $full_txt ) {
		$combined = $full_txt;
	} elseif ( function_exists( 'nexxi_kids_schema_build_description' ) ) {
		$combined = nexxi_kids_schema_build_description( $product, $clean_title );
	}

	$combined = nexxi_meta_catalog_sanitize_legal_text( $combined, false );
	$policy   = 'Freeship toàn quốc cho đơn đặt mua mới và đơn lỗi nhà sản xuất, hỗ trợ xem hàng đồng kiểm và đổi hàng trong vòng 15 ngày.';

	if ( '' === $combined ) {
		$label    = '' !== $clean_title ? $clean_title : 'Trang phục trẻ em thiết kế';
		$combined = $label . ' thương hiệu NEXXI Kids Fashion, chất liệu mềm thoáng êm dịu cho làn da bé. ' . $policy;
	} else {
		$combined = nexxi_meta_catalog_trim_utf8( $combined, 1410 );
		if ( false === stripos( $combined, '15 ngày' ) ) {
			$combined = rtrim( $combined, ". \t\n\r" ) . '. ' . $policy;
		}
	}

	return nexxi_meta_catalog_trim_utf8( $combined, 1500 );
}

/**
 * Kiểm tra một URL ảnh có hợp lệ cho Meta Commerce Manager hay không
 * (loại bỏ placeholder, SVG, data URI, video/PDF và ảnh dính watermark WINWIN).
 *
 * @param mixed $url Đường dẫn ảnh ứng viên.
 * @return bool
 */
function nexxi_meta_catalog_is_valid_image_url( $url ) {
	if ( ! is_string( $url ) ) {
		return false;
	}
	$clean = trim( $url );
	if ( '' === $clean || ! preg_match( '~^https?://~i', $clean ) ) {
		return false;
	}
	if ( function_exists( 'nexxi_kids_schema_is_placeholder_image_url' ) && nexxi_kids_schema_is_placeholder_image_url( $clean ) ) {
		return false;
	}
	$low = strtolower( $clean );
	if ( 0 === strpos( $low, 'data:' ) ) {
		return false;
	}
	// Chặn ảnh watermark xưởng ngoài WINWIN và các định dạng không phải ảnh tĩnh.
	if ( false !== strpos( $low, 'winwin' ) || false !== strpos( $low, 'woocommerce-placeholder' ) ) {
		return false;
	}
	$path = (string) wp_parse_url( $low, PHP_URL_PATH );
	if ( '' !== $path && preg_match( '~\.(?:svg|ico|pdf|mp4|mov|webm|avi)$~i', $path ) ) {
		return false;
	}
	return true;
}

/**
 * Thu thập tối đa 10 URL ảnh sản phẩm hợp lệ (1 ảnh chính + tối đa 9 ảnh phụ).
 *
 * @param WC_Product $product Đối tượng sản phẩm.
 * @return array<int,string>
 */
function nexxi_meta_catalog_collect_images( WC_Product $product ) {
	$raw_urls = array();
	if ( function_exists( 'nexxi_kids_schema_collect_product_images' ) ) {
		$raw_urls = (array) nexxi_kids_schema_collect_product_images( $product );
	} else {
		$att_ids = array();
		$main_id = (int) $product->get_image_id();
		if ( $main_id > 0 ) {
			$att_ids[] = $main_id;
		}
		foreach ( (array) $product->get_gallery_image_ids() as $gid ) {
			if ( (int) $gid > 0 ) {
				$att_ids[] = (int) $gid;
			}
		}
		foreach ( array_unique( $att_ids ) as $aid ) {
			$u = wp_get_attachment_image_url( $aid, 'full' );
			if ( ! $u ) {
				$u = wp_get_attachment_url( $aid );
			}
			if ( is_string( $u ) && '' !== $u ) {
				$raw_urls[] = $u;
			}
		}
	}

	$home_host  = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	$home_https = ( 0 === stripos( (string) home_url( '/' ), 'https://' ) ) || is_ssl();
	$valid      = array();
	$seen       = array();

	foreach ( $raw_urls as $raw ) {
		if ( ! is_string( $raw ) ) {
			continue;
		}
		$u = trim( $raw );
		if ( '' === $u ) {
			continue;
		}
		if ( 0 === strpos( $u, '//' ) ) {
			$u = 'https:' . $u;
		} elseif ( 0 === strpos( $u, '/' ) ) {
			$u = home_url( $u );
		}
		if ( $home_https && '' !== $home_host ) {
			$u_host = strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) );
			if ( $u_host === $home_host && 0 === stripos( $u, 'http://' ) ) {
				$u = 'https://' . substr( $u, 7 );
			}
		}
		$u = esc_url_raw( $u );
		if ( ! nexxi_meta_catalog_is_valid_image_url( $u ) ) {
			continue;
		}
		$key = strtolower( $u );
		if ( isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ] = true;
		$valid[]      = $u;
		if ( count( $valid ) >= 10 ) {
			break;
		}
	}

	return $valid;
}

/**
 * Tính giá gốc, giá giảm thực tế, % giảm và nhãn chương trình khuyến mãi (custom_label_1).
 * Đồng bộ nhất quán với nexxi_kids_price_range(), nexxi_kids_get_program_sale() và nexxi_meta_pixel_effective_price().
 *
 * @param WC_Product $product Đối tượng sản phẩm.
 * @return array{regular:int,sale:int,pct:int,promo_label:string,discount_label:string}
 */
function nexxi_meta_catalog_resolve_pricing( WC_Product $product ) {
	$range = function_exists( 'nexxi_kids_price_range' ) ? nexxi_kids_price_range( $product ) : array();
	$prog  = function_exists( 'nexxi_kids_get_program_sale' ) ? nexxi_kids_get_program_sale( $product, 'combined' ) : array();

	$regular = 0.0;
	if ( is_array( $prog ) && ! empty( $prog['regular'] ) && (float) $prog['regular'] > 0 ) {
		$regular = (float) $prog['regular'];
	}
	if ( $regular <= 0 && is_array( $range ) ) {
		if ( ! empty( $range['regular'] ) && (float) $range['regular'] > 0 ) {
			$regular = (float) $range['regular'];
		} elseif ( ! empty( $range['min_regular'] ) && (float) $range['min_regular'] > 0 ) {
			$regular = (float) $range['min_regular'];
		}
	}
	if ( $regular <= 0 ) {
		$regular = (float) $product->get_regular_price();
	}

	// Dự phòng cho sản phẩm biến thể hết hàng khi WooCommerce không nạp vào get_variation_prices().
	$fallback_sale = 0.0;
	if ( $regular <= 0 && $product->is_type( 'variable' ) ) {
		$children = array_values( array_filter( array_map( 'absint', (array) $product->get_children() ) ) );
		if ( ! empty( $children ) ) {
			foreach ( $children as $vid ) {
				$vr = (float) get_post_meta( $vid, '_regular_price', true );
				$vp = (float) get_post_meta( $vid, '_price', true );
				if ( $vr <= 0 && $vp > 0 ) {
					$vr = $vp;
				}
				if ( $vr > 0 && ( $regular <= 0 || $vr < $regular ) ) {
					$regular = $vr;
				}
				if ( $vp > 0 && $vr > 0 && $vp < $vr && ( $fallback_sale <= 0 || $vp < $fallback_sale ) ) {
					$fallback_sale = $vp;
				}
			}
		}
	}

	$sale        = 0.0;
	$promo_label = 'Nguyên Giá';

	if ( is_array( $prog ) && ! empty( $prog['on_sale'] ) && ! empty( $prog['sale'] ) && (float) $prog['sale'] > 0 && $regular > 0 && (float) $prog['sale'] < $regular ) {
		$sale        = (float) $prog['sale'];
		$promo_label = ! empty( $prog['flash_on_sale'] ) ? 'Flash Sale' : 'Giảm Giá SP';
	} elseif ( is_array( $range ) && ! empty( $range['min'] ) && (float) $range['min'] > 0 && $regular > 0 && (float) $range['min'] < $regular ) {
		$sale        = (float) $range['min'];
		$promo_label = 'Giảm Giá SP';
	} elseif ( $fallback_sale > 0 && $regular > 0 && $fallback_sale < $regular ) {
		$sale        = $fallback_sale;
		$promo_label = 'Giảm Giá SP';
	} elseif ( $regular <= 0 ) {
		$eff = function_exists( 'nexxi_meta_pixel_effective_price' ) ? (float) nexxi_meta_pixel_effective_price( $product ) : (float) $product->get_price();
		if ( $eff > 0 ) {
			$regular = $eff;
		}
	}

	$regular_int = (int) round( $regular );
	$sale_int    = ( $sale > 0 ) ? (int) round( $sale ) : 0;
	if ( $sale_int <= 0 || $sale_int >= $regular_int ) {
		$sale_int    = 0;
		$promo_label = 'Nguyên Giá';
	}

	$pct = ( $sale_int > 0 && $regular_int > 0 && $sale_int < $regular_int )
		? (int) round( ( 1.0 - ( $sale_int / $regular_int ) ) * 100.0 )
		: 0;

	if ( $pct >= 40 ) {
		$discount_label = 'Giam_Tu_40';
	} elseif ( $pct >= 30 ) {
		$discount_label = 'Giam_30_39';
	} elseif ( $pct >= 1 ) {
		$discount_label = 'Giam_Duoi_30';
	} else {
		$discount_label = 'Khong_Giam';
	}

	return array(
		'regular'        => max( 0, $regular_int ),
		'sale'           => max( 0, $sale_int ),
		'pct'            => max( 0, $pct ),
		'promo_label'    => $promo_label,
		'discount_label' => $discount_label,
	);
}

/**
 * Phân tích biến thể publish hợp lệ (lọc bỏ biến thể rác ALE/QLE/VLE/size ".")
 * để tính tổng tồn kho thực, trạng thái in stock / out of stock, bậc tồn kho (custom_label_2)
 * và danh sách tối đa 3 màu sắc đã chuẩn hóa tiếng Việt.
 *
 * @param WC_Product $product Đối tượng sản phẩm.
 * @return array{in_stock:bool,availability:string,inventory:int,total_stock:int,stock_label:string,colors:array<int,string>}
 */
function nexxi_meta_catalog_resolve_stock_and_colors( WC_Product $product ) {
	$pid        = (int) $product->get_id();
	$colors     = array();
	$color_seen = array();

	$add_color = static function ( $raw_color ) use ( &$colors, &$color_seen ) {
		if ( count( $colors ) >= 3 ) {
			return;
		}
		$raw = trim( (string) $raw_color );
		if ( '' === $raw ) {
			return;
		}
		if ( function_exists( 'nexxi_kids_is_junk_size_label' ) && nexxi_kids_is_junk_size_label( $raw ) ) {
			return;
		}
		$norm = function_exists( 'nexxi_kids_normalize_color_vi' ) ? nexxi_kids_normalize_color_vi( $raw ) : $raw;
		$norm = nexxi_meta_catalog_sanitize_legal_text( $norm, true );
		if ( '' === $norm ) {
			return;
		}
		$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $norm, 'UTF-8' ) : strtolower( $norm );
		if ( isset( $color_seen[ $key ] ) ) {
			return;
		}
		$color_seen[ $key ] = true;
		$colors[]           = $norm;
	};

	// Đọc màu từ thuộc tính taxonomy trên sản phẩm cha trước (ưu tiên tên hiển thị chuẩn).
	foreach ( array( 'pa_mau-sac', 'pa_mau', 'pa_color', 'pa_colour' ) as $ctax ) {
		if ( count( $colors ) >= 3 ) {
			break;
		}
		if ( taxonomy_exists( $ctax ) ) {
			$cterms = get_the_terms( $pid, $ctax );
			if ( is_array( $cterms ) && ! is_wp_error( $cterms ) ) {
				foreach ( $cterms as $ct ) {
					if ( is_object( $ct ) && ! empty( $ct->name ) ) {
						if ( function_exists( 'nexxi_kids_is_junk_variation' ) && nexxi_kids_is_junk_variation( (string) $ct->name, '', '', true ) ) {
							continue;
						}
						$add_color( (string) $ct->name );
					}
				}
			}
		}
	}

	if ( $product->is_type( 'variable' ) ) {
		$children = array_values( array_filter( array_map( 'absint', (array) $product->get_children() ) ) );
		if ( empty( $children ) ) {
			$children = array_values(
				array_filter(
					array_map(
						'absint',
						(array) get_posts(
							array(
								'post_type'      => 'product_variation',
								'post_parent'    => $pid,
								'post_status'    => 'publish',
								'fields'         => 'ids',
								'posts_per_page' => 200,
								'no_found_rows'  => true,
							)
						)
					)
				)
			);
		}

		if ( ! empty( $children ) ) {
			$var_rows     = array();
			$has_non_junk = false;

			foreach ( $children as $vid ) {
				$v_status_post = get_post_status( $vid );
				if ( false !== $v_status_post && 'publish' !== $v_status_post ) {
					continue;
				}
				$v_meta  = get_post_meta( $vid );
				$v_sku   = isset( $v_meta['_sku'][0] ) ? (string) $v_meta['_sku'][0] : '';
				$v_color = '';
				$v_size  = '';

				if ( is_array( $v_meta ) ) {
					foreach ( $v_meta as $mk => $mv ) {
						if ( 0 !== strpos( (string) $mk, 'attribute_' ) || ! isset( $mv[0] ) ) {
							continue;
						}
						$mk_low = strtolower( remove_accents( urldecode( (string) $mk ) ) );
						$val    = trim( (string) $mv[0] );
						if ( '' === $val ) {
							continue;
						}
						if ( '' === $v_size && ( false !== strpos( $mk_low, 'size' ) || false !== strpos( $mk_low, 'kich-co' ) || 'attribute_co' === $mk_low ) ) {
							$v_size = $val;
						} elseif ( '' === $v_color && ( false !== strpos( $mk_low, 'mau' ) || false !== strpos( $mk_low, 'color' ) || false !== strpos( $mk_low, 'phan-loai' ) || false !== strpos( $mk_low, 'loai' ) ) ) {
							$v_color = $val;
						}
					}
				}

				$is_junk = function_exists( 'nexxi_kids_is_junk_variation' )
					? nexxi_kids_is_junk_variation( $v_color, $v_size, $v_sku, true )
					: false;
				if ( ! $is_junk ) {
					$has_non_junk = true;
				}

				$var_rows[] = array(
					'id'           => $vid,
					'sku'          => $v_sku,
					'color'        => $v_color,
					'size'         => $v_size,
					'manage_stock' => isset( $v_meta['_manage_stock'][0] ) && 'yes' === (string) $v_meta['_manage_stock'][0],
					'stock_qty'    => isset( $v_meta['_stock'][0] ) && is_numeric( $v_meta['_stock'][0] ) ? max( 0, (int) $v_meta['_stock'][0] ) : 0,
					'stock_status' => isset( $v_meta['_stock_status'][0] ) ? (string) $v_meta['_stock_status'][0] : '',
					'backorders'   => isset( $v_meta['_backorders'][0] ) ? (string) $v_meta['_backorders'][0] : '',
				);
			}

			$total_stock           = 0;
			$any_managed           = false;
			$any_in_stock          = false;
			$any_unmanaged_instock = false;
			$valid_var_count       = 0;

			foreach ( $var_rows as $vr ) {
				if ( function_exists( 'nexxi_kids_is_junk_variation' ) && nexxi_kids_is_junk_variation( $vr['color'], $vr['size'], $vr['sku'], $has_non_junk ) ) {
					continue;
				}
				$valid_var_count++;
				if ( '' !== $vr['color'] && count( $colors ) < 3 ) {
					$add_color( $vr['color'] );
				}
				$bo_ok = in_array( $vr['backorders'], array( 'yes', 'notify' ), true );
				if ( $vr['manage_stock'] ) {
					$any_managed  = true;
					$total_stock += $vr['stock_qty'];
					if ( $vr['stock_qty'] > 0 || $bo_ok ) {
						$any_in_stock = true;
					}
				} elseif ( 'outofstock' !== $vr['stock_status'] ) {
					$any_in_stock          = true;
					$any_unmanaged_instock = true;
				}
			}

			if ( $valid_var_count > 0 ) {
				if ( ! $any_managed && $product->managing_stock() ) {
					$parent_qty   = max( 0, (int) $product->get_stock_quantity() );
					$total_stock  = $parent_qty;
					$any_in_stock = ( $parent_qty > 0 || $product->backorders_allowed() );
				} elseif ( ! $any_managed && $any_unmanaged_instock ) {
					$total_stock = max( 1, (int) $product->get_stock_quantity() );
				}
				$in_stock  = (bool) $any_in_stock;
				$inventory = $in_stock ? max( 1, $total_stock ) : 0;
				$eff_stock = $in_stock ? $total_stock : 0;
			} else {
				$in_stock  = (bool) $product->is_in_stock();
				$eff_stock = ( $in_stock && $product->managing_stock() ) ? max( 0, (int) $product->get_stock_quantity() ) : ( $in_stock ? 1 : 0 );
				$inventory = $in_stock ? max( 1, $eff_stock ) : 0;
			}
		} else {
			$in_stock  = (bool) $product->is_in_stock();
			$eff_stock = ( $in_stock && $product->managing_stock() ) ? max( 0, (int) $product->get_stock_quantity() ) : ( $in_stock ? 1 : 0 );
			$inventory = $in_stock ? max( 1, $eff_stock ) : 0;
		}
	} else {
		if ( $product->managing_stock() ) {
			$qty       = max( 0, (int) $product->get_stock_quantity() );
			$in_stock  = ( $qty > 0 || $product->backorders_allowed() );
			$eff_stock = $in_stock ? $qty : 0;
			$inventory = $in_stock ? max( 1, $qty ) : 0;
		} else {
			$in_stock  = (bool) $product->is_in_stock();
			$eff_stock = $in_stock ? max( 1, (int) $product->get_stock_quantity() ) : 0;
			$inventory = $in_stock ? max( 1, $eff_stock ) : 0;
		}
	}

	// Bổ sung màu từ custom attributes chưa phải taxonomy trên sản phẩm cha nếu vẫn chưa đủ màu.
	if ( empty( $colors ) && method_exists( $product, 'get_attributes' ) ) {
		foreach ( (array) $product->get_attributes() as $attr ) {
			if ( ! is_object( $attr ) || ! method_exists( $attr, 'get_name' ) ) {
				continue;
			}
			$aname = strtolower( remove_accents( (string) $attr->get_name() ) );
			if ( false === strpos( $aname, 'mau' ) && false === strpos( $aname, 'color' ) && false === strpos( $aname, 'colour' ) ) {
				continue;
			}
			if ( method_exists( $attr, 'get_options' ) && ! $attr->is_taxonomy() ) {
				foreach ( (array) $attr->get_options() as $opt ) {
					if ( function_exists( 'nexxi_kids_is_junk_variation' ) && nexxi_kids_is_junk_variation( (string) $opt, '', '', true ) ) {
						continue;
					}
					$add_color( (string) $opt );
				}
			}
		}
	}

	if ( ! $in_stock || $inventory <= 0 ) {
		$stock_label = 'Het_Hang';
	} elseif ( $eff_stock >= 50 ) {
		$stock_label = 'Ton_Cao_Tren_50';
	} elseif ( $eff_stock >= 21 ) {
		$stock_label = 'Ton_Vua_21_50';
	} else {
		$stock_label = 'Ton_Thap_Duoi_20';
	}

	return array(
		'in_stock'     => $in_stock,
		'availability' => $in_stock ? 'in stock' : 'out of stock',
		'inventory'    => $inventory,
		'total_stock'  => $eff_stock,
		'stock_label'  => $stock_label,
		'colors'       => $colors,
	);
}

/**
 * Chuẩn hóa chuỗi ASCII slug không dấu để đối chiếu danh mục / giới tính / độ tuổi chính xác.
 *
 * @param string $text Chuỗi đầu vào.
 * @return string
 */
function nexxi_meta_catalog_ascii_slug( $text ) {
	if ( function_exists( 'nexxi_kids_schema_ascii_slug' ) ) {
		return nexxi_kids_schema_ascii_slug( (string) $text );
	}
	$raw = trim( wp_strip_all_tags( (string) $text ) );
	if ( function_exists( 'remove_accents' ) ) {
		$raw = remove_accents( $raw );
	}
	$raw = strtolower( str_replace( array( 'đ', 'Đ' ), 'd', $raw ) );
	return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', $raw ), '-' );
}

/**
 * Ánh xạ tự động Google Product Category ID chuẩn cho ngành thời trang trẻ em
 * từ tín hiệu danh mục ưu tiên trước, sau đó dự phòng qua tiêu đề sản phẩm.
 *
 * @param string $cat_signal   Chuỗi danh mục.
 * @param string $title_signal Chuỗi tiêu đề sạch.
 * @return string
 */
function nexxi_meta_catalog_map_google_category( $cat_signal, $title_signal ) {
	$rules = array(
		array( '5344', '~-(?:bo-quan-ao|do-bo|set-phoi|set-do|pijama|pyjama|bo-kieu|bo-thun|bo-dui|bo-ni|bo-mac-nha|bo-the-thao|set-bo|set-ao|set-vay|bo-vest|bo-yem|bo-ao|set)-~' ),
		array( '1581', '~-(?:chan-vay)-~' ),
		array( '2271', '~-(?:vay-dam|dam-vay|dam|vay)-~' ),
		array( '5598', '~-(?:ao-khoac|khoac|jacket|cardigan|hoodie|blazer|gile)-~' ),
		array( '207', '~-(?:quan-short|quan-dui|quan-lung|quan-ngo|short)-~' ),
		array( '204', '~-(?:quan-dai|quan-jean|quan-jeans|quan-kaki|quan-legging|legging|quan-ong|quan-tay|quan-jogger|quan-thun|quan-ni|quan)-~' ),
		array( '212', '~-(?:ao-thun|ao-so-mi|so-mi|ao-polo|polo|ao-kieu|ao-phong|ao-len|ao-ni|ao-dai|ao-croptop|ao)-~' ),
	);

	foreach ( array( $cat_signal, $title_signal ) as $source ) {
		$slug = nexxi_meta_catalog_ascii_slug( $source );
		if ( '' === $slug ) {
			continue;
		}
		$haystack = '-' . $slug . '-';
		foreach ( $rules as $rule ) {
			if ( preg_match( $rule[1], $haystack ) ) {
				return $rule[0];
			}
		}
	}

	return '1604';
}

/**
 * Xác định đường dẫn danh mục (<g:product_type>), nhãn danh mục chính (<g:custom_label_0>),
 * mã danh mục Google (<g:google_product_category>), giới tính (<g:gender> / <g:custom_label_4>),
 * nhóm tuổi (<g:age_group>) và chất liệu (<g:material>).
 *
 * @param WC_Product $product     Đối tượng sản phẩm.
 * @param string     $clean_title Tiêu đề đã làm sạch.
 * @return array{google_category:string,product_type:string,primary_cat_label:string,gender:string,gender_label:string,age_group:string,material:string}
 */
function nexxi_meta_catalog_resolve_taxonomy_meta( WC_Product $product, $clean_title ) {
	$pid          = (int) $product->get_id();
	$ignored      = array( 'chua-phan-loai', 'uncategorized' );
	$raw_terms    = get_the_terms( $pid, 'product_cat' );
	$valid_terms  = array();
	$cat_signals  = array();
	$primary_term = null;

	if ( is_array( $raw_terms ) && ! is_wp_error( $raw_terms ) ) {
		foreach ( $raw_terms as $term ) {
			if ( ! ( $term instanceof WP_Term ) || empty( $term->slug ) || in_array( $term->slug, $ignored, true ) ) {
				continue;
			}
			$valid_terms[] = $term;
			$cat_signals[] = $term->slug . ' ' . $term->name;
		}
	}

	if ( ! empty( $valid_terms ) ) {
		$yoast_primary_id = (int) get_post_meta( $pid, '_yoast_wpseo_primary_product_cat', true );
		if ( $yoast_primary_id > 0 ) {
			foreach ( $valid_terms as $vt ) {
				if ( (int) $vt->term_id === $yoast_primary_id ) {
					$primary_term = $vt;
					break;
				}
			}
		}
		if ( ! $primary_term ) {
			foreach ( $valid_terms as $vt ) {
				if ( (int) $vt->parent > 0 ) {
					$primary_term = $vt;
					break;
				}
			}
		}
		if ( ! $primary_term ) {
			$primary_term = $valid_terms[0];
		}
	}

	$format_term = static function ( $name ) {
		$lbl = function_exists( 'nexxi_kids_schema_format_label' )
			? nexxi_kids_schema_format_label( (string) $name )
			: nexxi_meta_catalog_normalize_title_case( (string) $name );
		return nexxi_meta_catalog_sanitize_legal_text( $lbl, true );
	};

	$path_parts        = array();
	$primary_cat_label = 'Thời Trang Trẻ Em';

	if ( $primary_term instanceof WP_Term ) {
		$ancestor_ids = array_reverse( (array) get_ancestors( (int) $primary_term->term_id, 'product_cat', 'taxonomy' ) );
		$parent_names = array();
		foreach ( $ancestor_ids as $aid ) {
			$aterm = get_term( (int) $aid, 'product_cat' );
			if ( $aterm instanceof WP_Term && ! is_wp_error( $aterm ) && ! in_array( $aterm->slug, $ignored, true ) ) {
				$albl = $format_term( $aterm->name );
				if ( '' !== $albl ) {
					$path_parts[]   = $albl;
					$parent_names[] = $albl;
				}
			}
		}
		$leaf_lbl = $format_term( $primary_term->name );
		if ( '' !== $leaf_lbl ) {
			$path_parts[]      = $leaf_lbl;
			$primary_cat_label = $leaf_lbl;

			// Nếu danh mục con chưa gắn giới tính (VD: "Bộ Quần Áo", "Váy Đầm") nhưng danh mục cha có, ghép rõ cho Product Set.
			$leaf_ascii   = '-' . nexxi_meta_catalog_ascii_slug( $leaf_lbl ) . '-';
			$parent_ascii = '-' . nexxi_meta_catalog_ascii_slug( implode( ' ', $parent_names ) ) . '-';
			if ( false === strpos( $leaf_ascii, '-be-gai-' ) && false === strpos( $leaf_ascii, '-be-trai-' ) ) {
				if ( false !== strpos( $parent_ascii, '-be-gai-' ) ) {
					$primary_cat_label = $leaf_lbl . ' Bé Gái';
				} elseif ( false !== strpos( $parent_ascii, '-be-trai-' ) ) {
					$primary_cat_label = $leaf_lbl . ' Bé Trai';
				}
			}
		}
	}

	if ( empty( $path_parts ) ) {
		$product_type = 'Thời trang trẻ em';
	} else {
		$first_ascii = nexxi_meta_catalog_ascii_slug( $path_parts[0] );
		if ( false === strpos( $first_ascii, 'thoi-trang-tre-em' ) ) {
			array_unshift( $path_parts, 'Thời trang trẻ em' );
		}
		$product_type = implode( ' > ', array_values( array_unique( $path_parts ) ) );
	}

	// Giới tính & chất liệu từ bộ phân tích chuẩn hóa của theme.
	$gender   = 'unisex';
	$material = '';
	if ( function_exists( 'nexxi_kids_schema_resolve_merchandising_meta' ) ) {
		$merch      = nexxi_kids_schema_resolve_merchandising_meta( $product, $clean_title );
		$raw_gender = isset( $merch['audience']['suggestedGender'] ) ? (string) $merch['audience']['suggestedGender'] : '';
		if ( false !== stripos( $raw_gender, 'Female' ) ) {
			$gender = 'female';
		} elseif ( false !== stripos( $raw_gender, 'Male' ) ) {
			$gender = 'male';
		}
		if ( ! empty( $merch['material'] ) ) {
			$material = nexxi_meta_catalog_sanitize_legal_text( (string) $merch['material'], true );
		}
	} else {
		$sig = '-' . nexxi_meta_catalog_ascii_slug( $clean_title . ' ' . implode( ' ', $cat_signals ) ) . '-';
		$is_f = (bool) preg_match( '~-(be-gai|dam|vay|chan-vay|bup-be|cong-chua|co-yem)-~', $sig );
		$is_m = (bool) preg_match( '~-(be-trai|cong-tu|soai-ca|bo-vest)-~', $sig );
		if ( $is_f && ! $is_m ) {
			$gender = 'female';
		} elseif ( $is_m && ! $is_f ) {
			$gender = 'male';
		}
	}

	if ( 'female' === $gender ) {
		$gender_label = 'Be_Gai';
	} elseif ( 'male' === $gender ) {
		$gender_label = 'Be_Trai';
	} else {
		$gender_label = 'Unisex';
	}

	// Nhóm tuổi chuẩn Meta (kids | infant | toddler).
	$age_sig = '-' . nexxi_meta_catalog_ascii_slug( implode( ' ', $cat_signals ) . ' ' . $clean_title ) . '-';
	if ( preg_match( '~-(so-sinh|nhu-nhi|newborn|infant|0-12-thang|0-12m)-~', $age_sig ) ) {
		$age_group = 'infant';
	} elseif ( preg_match( '~-(tap-di|toddler|1-3-tuoi)-~', $age_sig ) ) {
		$age_group = 'toddler';
	} else {
		$age_group = 'kids';
	}

	$primary_cat_signal = $primary_term instanceof WP_Term
		? ( $primary_term->slug . ' ' . $primary_term->name . ' ' . implode( ' ', $cat_signals ) )
		: implode( ' ', $cat_signals );

	$google_category = nexxi_meta_catalog_map_google_category( $primary_cat_signal, $clean_title );

	return array(
		'google_category'   => $google_category,
		'product_type'      => nexxi_meta_catalog_trim_utf8( $product_type, 250 ),
		'primary_cat_label' => nexxi_meta_catalog_trim_utf8( $primary_cat_label, 100 ),
		'gender'            => $gender,
		'gender_label'      => $gender_label,
		'age_group'         => $age_group,
		'material'          => nexxi_meta_catalog_trim_utf8( $material, 200 ),
	);
}

/* ==========================================================================
 * 4. TRÌNH XÂY DỰNG FEED XML NGUYÊN TỬ (BATCH 100 SP + CACHE PRIMER)
 * ========================================================================== */

/**
 * Nạp trước cache bài viết, biến thể, meta, taxonomy và ảnh đại diện/gallery cho lô 100 sản phẩm
 * để loại bỏ truy vấn N+1 và giữ RAM ổn định.
 *
 * @param array<int,WC_Product> $products Lô sản phẩm WC_Product.
 */
function nexxi_meta_catalog_prime_batch_caches( array $products ) {
	if ( empty( $products ) ) {
		return;
	}
	if ( function_exists( 'nexxi_kids_prime_products_cache' ) ) {
		nexxi_kids_prime_products_cache( $products );
	}

	$child_ids = array();
	$att_ids   = array();
	foreach ( $products as $p ) {
		if ( ! ( $p instanceof WC_Product ) ) {
			continue;
		}
		foreach ( (array) $p->get_gallery_image_ids() as $gid ) {
			$gid = absint( $gid );
			if ( $gid > 0 ) {
				$att_ids[ $gid ] = $gid;
			}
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

	if ( ! empty( $child_ids ) && function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( array_values( $child_ids ), false, true );
	}
	if ( ! empty( $att_ids ) && function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( array_values( $att_ids ), false, true );
	}
}

/**
 * Dựng dữ liệu đầy đủ cho 1 thẻ <item> XML từ một WC_Product.
 *
 * @param WC_Product             $product  Sản phẩm WooCommerce.
 * @param array<string,int>      $seen_ids Bảng chống trùng <g:id> (truyền tham chiếu).
 * @return array{ok:bool,reason:string,xml:string,summary:array<string,mixed>}
 */
function nexxi_meta_catalog_build_item( WC_Product $product, array &$seen_ids ) {
	$pid = (int) $product->get_id();

	// 1. Bỏ qua sản phẩm đang đặt ẩn hoàn toàn khỏi danh mục (hidden).
	if ( method_exists( $product, 'get_catalog_visibility' ) && 'hidden' === (string) $product->get_catalog_visibility() ) {
		return array(
			'ok'      => false,
			'reason'  => 'Sản phẩm đang đặt ẩn khỏi cửa hàng (hidden)',
			'xml'     => '',
			'summary' => array(
				'id'    => $pid,
				'g_id'  => function_exists( 'nexxi_meta_pixel_content_id' ) ? (string) nexxi_meta_pixel_content_id( $product ) : (string) $pid,
				'title' => (string) $product->get_name(),
			),
		);
	}

	// 2. Mã định danh <g:id> khớp 1-1 tuyệt đối với content_ids trên Pixel & CAPI.
	$g_id = function_exists( 'nexxi_meta_pixel_content_id' )
		? trim( (string) nexxi_meta_pixel_content_id( $product ) )
		: trim( (string) $product->get_sku() );
	if ( '' === $g_id ) {
		$g_id = (string) $pid;
	}
	$g_id_key = strtolower( $g_id );
	if ( isset( $seen_ids[ $g_id_key ] ) ) {
		return array(
			'ok'      => false,
			'reason'  => 'Trùng mã <g:id> (' . $g_id . ') với sản phẩm #' . (int) $seen_ids[ $g_id_key ],
			'xml'     => '',
			'summary' => array(
				'id'    => $pid,
				'g_id'  => $g_id,
				'title' => (string) $product->get_name(),
			),
		);
	}

	// 3. Tiêu đề sạch.
	$title = nexxi_meta_catalog_build_title( $product );
	if ( '' === $title ) {
		return array(
			'ok'      => false,
			'reason'  => 'Tiêu đề sản phẩm rỗng sau khi chuẩn hóa',
			'xml'     => '',
			'summary' => array(
				'id'    => $pid,
				'g_id'  => $g_id,
				'title' => (string) $product->get_name(),
			),
		);
	}

	// 4. Giá gốc & giá giảm thực tế.
	$pricing = nexxi_meta_catalog_resolve_pricing( $product );
	if ( $pricing['regular'] <= 0 ) {
		return array(
			'ok'      => false,
			'reason'  => 'Thiếu giá bán hợp lệ (<= 0 VND)',
			'xml'     => '',
			'summary' => array(
				'id'    => $pid,
				'g_id'  => $g_id,
				'title' => $title,
			),
		);
	}

	// 5. Đường dẫn sản phẩm chuẩn HTTPS.
	$home_https = ( 0 === stripos( (string) home_url( '/' ), 'https://' ) ) || is_ssl();
	$link       = (string) get_permalink( $pid );
	if ( $home_https && 0 === stripos( $link, 'http://' ) ) {
		$link = 'https://' . substr( $link, 7 );
	}
	$link = esc_url_raw( $link );
	if ( '' === $link || ! preg_match( '~^https?://~i', $link ) ) {
		return array(
			'ok'      => false,
			'reason'  => 'Thiếu đường dẫn URL sản phẩm hợp lệ',
			'xml'     => '',
			'summary' => array(
				'id'    => $pid,
				'g_id'  => $g_id,
				'title' => $title,
			),
		);
	}

	// 6. Ảnh sản phẩm hợp lệ (lọc placeholder, SVG, data URI và watermark WINWIN).
	$images = nexxi_meta_catalog_collect_images( $product );
	if ( empty( $images ) ) {
		return array(
			'ok'      => false,
			'reason'  => 'Thiếu ảnh sản phẩm hợp lệ (hoặc chỉ có ảnh placeholder/WINWIN)',
			'xml'     => '',
			'summary' => array(
				'id'    => $pid,
				'g_id'  => $g_id,
				'title' => $title,
			),
		);
	}

	// Ghi nhận ID duy nhất sau khi vượt qua toàn bộ điều kiện bắt buộc.
	$seen_ids[ $g_id_key ] = $pid;

	// 7. Mô tả, tồn kho, màu sắc và thông tin danh mục/giới tính/chất liệu.
	$description = nexxi_meta_catalog_build_description( $product, $title );
	$stock_data  = nexxi_meta_catalog_resolve_stock_and_colors( $product );
	$tax_meta    = nexxi_meta_catalog_resolve_taxonomy_meta( $product, $title );

	$lines   = array();
	$lines[] = '<item>';
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:id', $g_id );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:title', $title );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:description', $description );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:availability', $stock_data['availability'] );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:inventory', (string) $stock_data['inventory'] );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:condition', 'new' );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:price', $pricing['regular'] . ' VND' );
	if ( $pricing['sale'] > 0 && $pricing['sale'] < $pricing['regular'] ) {
		$lines[] = nexxi_meta_catalog_xml_tag( 'g:sale_price', $pricing['sale'] . ' VND' );
	}
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:link', $link );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:image_link', $images[0] );

	$extra_imgs = array_slice( $images, 1, 9 );
	foreach ( $extra_imgs as $extra_img ) {
		$lines[] = nexxi_meta_catalog_xml_tag( 'g:additional_image_link', $extra_img );
	}

	$lines[] = nexxi_meta_catalog_xml_tag( 'g:brand', 'NEXXI Kids' );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:mpn', $g_id );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:google_product_category', $tax_meta['google_category'] );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:product_type', $tax_meta['product_type'] );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:gender', $tax_meta['gender'] );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:age_group', $tax_meta['age_group'] );

	if ( ! empty( $stock_data['colors'] ) ) {
		$color_str = nexxi_meta_catalog_trim_utf8( implode( '/', $stock_data['colors'] ), 100 );
		if ( '' !== $color_str ) {
			$lines[] = nexxi_meta_catalog_xml_tag( 'g:color', $color_str );
		}
	}
	if ( '' !== $tax_meta['material'] ) {
		$lines[] = nexxi_meta_catalog_xml_tag( 'g:material', $tax_meta['material'] );
	}

	$lines[] = '<g:shipping>'
		. nexxi_meta_catalog_xml_tag( 'g:country', 'VN' )
		. nexxi_meta_catalog_xml_tag( 'g:service', 'Giao hàng tiêu chuẩn' )
		. nexxi_meta_catalog_xml_tag( 'g:price', '0 VND' )
		. '</g:shipping>';

	$lines[] = nexxi_meta_catalog_xml_tag( 'g:custom_label_0', $tax_meta['primary_cat_label'] );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:custom_label_1', $pricing['promo_label'] );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:custom_label_2', $stock_data['stock_label'] );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:custom_label_3', $pricing['discount_label'] );
	$lines[] = nexxi_meta_catalog_xml_tag( 'g:custom_label_4', $tax_meta['gender_label'] );
	$lines[] = '</item>';

	return array(
		'ok'      => true,
		'reason'  => '',
		'xml'     => implode( "\n", $lines ) . "\n",
		'summary' => array(
			'id'             => $pid,
			'g_id'           => $g_id,
			'title'          => $title,
			'regular'        => $pricing['regular'],
			'sale'           => $pricing['sale'],
			'pct'            => $pricing['pct'],
			'in_stock'       => $stock_data['in_stock'],
			'availability'   => $stock_data['availability'],
			'inventory'      => $stock_data['inventory'],
			'total_stock'    => $stock_data['total_stock'],
			'promo_label'    => $pricing['promo_label'],
			'stock_label'    => $stock_data['stock_label'],
			'discount_label' => $pricing['discount_label'],
			'gender_label'   => $tax_meta['gender_label'],
			'link'           => $link,
		),
	);
}

/**
 * Xây dựng toàn bộ tệp XML Meta Catalog theo lô 100 sản phẩm, ghi nguyên tử xuống ổ đĩa
 * (chống race condition bằng transient lock 120s) và cập nhật thống kê không autoload.
 *
 * @param string $trigger Nguồn kích hoạt ('manual', 'hourly_cron', 'debounced_update', 'route_refresh').
 * @param bool   $force   True để bỏ qua lock đang chờ (dành cho thao tác bấm tay của quản trị viên).
 * @return array<string,mixed>
 */
function nexxi_meta_catalog_rebuild_feed( $trigger = 'manual', $force = false ) {
	if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_product' ) ) {
		return array(
			'ok'    => false,
			'error' => 'WooCommerce chưa sẵn sàng.',
		);
	}

	if ( ! $force && get_transient( NEXXI_META_CATALOG_LOCK_KEY ) ) {
		return array(
			'ok'     => false,
			'locked' => true,
			'error'  => 'Tiến trình tạo Feed khác đang chạy, vui lòng thử lại sau giây lát.',
		);
	}

	set_transient( NEXXI_META_CATALOG_LOCK_KEY, time(), 120 );

	$started_at = microtime( true );
	$paths      = nexxi_meta_catalog_get_paths();
	$tmp_file   = '';
	$fp         = null;

	try {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		$can_write = nexxi_meta_catalog_ensure_dir( $paths );
		$use_mem   = ! $can_write;

		if ( $can_write ) {
			$pid_token = function_exists( 'getmypid' ) ? (int) getmypid() : 0;
			$tmp_file  = $paths['file'] . '.tmp.' . $pid_token . '.' . wp_rand( 1000, 9999 );
			$fp        = @fopen( $tmp_file, 'wb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( ! $fp ) {
				$use_mem = true;
			}
		}
		if ( $use_mem ) {
			$fp = fopen( 'php://temp', 'w+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		}
		if ( ! $fp ) {
			return array(
				'ok'    => false,
				'error' => 'Không thể mở luồng ghi tệp XML.',
			);
		}

		$home_https = ( 0 === stripos( (string) home_url( '/' ), 'https://' ) ) || is_ssl();
		$site_link  = set_url_scheme( home_url( '/' ), $home_https ? 'https' : null );
		$header_xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
			. "<rss xmlns:g=\"http://base.google.com/ns/1.0\" version=\"2.0\">\n"
			. "<channel>\n"
			. nexxi_meta_catalog_xml_tag( 'title', 'NEXXI Kids Fashion — Danh mục Sản phẩm Meta' ) . "\n"
			. nexxi_meta_catalog_xml_tag( 'link', $site_link ) . "\n"
			. nexxi_meta_catalog_xml_tag( 'description', 'Nguồn dữ liệu sản phẩm thời trang trẻ em thiết kế NEXXI Kids đồng bộ với Meta Pixel và Conversions API.' ) . "\n";

		if ( false === fwrite( $fp, $header_xml ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			throw new RuntimeException( 'Không thể ghi phần đầu tệp XML.' );
		}

		$seen_ids       = array();
		$exported       = 0;
		$in_stock_cnt   = 0;
		$out_stock_cnt  = 0;
		$high_stock_50  = 0;
		$skipped_count  = 0;
		$skipped_items  = array();
		$sample_items   = array();
		$fallback_samp  = array();
		$scanned_count  = 0;
		$paged          = 1;
		$batch_size     = 100;
		$max_pages      = 200; // Bảo vệ chống vòng lặp vô hạn (tối đa 20.000 SKU).

		while ( $paged <= $max_pages ) {
			$query = new WP_Query(
				array(
					'post_type'              => 'product',
					'post_status'            => 'publish',
					'posts_per_page'         => $batch_size,
					'paged'                  => $paged,
					'orderby'                => 'ID',
					'order'                  => 'DESC',
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			$post_ids = is_array( $query->posts ) ? array_values( array_filter( array_map( 'absint', $query->posts ) ) ) : array();
			if ( empty( $post_ids ) ) {
				break;
			}

			if ( function_exists( '_prime_post_caches' ) ) {
				_prime_post_caches( $post_ids, false, false );
			}

			$batch_products = array();
			foreach ( $post_ids as $pid ) {
				$prod = wc_get_product( $pid );
				if ( $prod instanceof WC_Product ) {
					$batch_products[] = $prod;
				}
			}

			nexxi_meta_catalog_prime_batch_caches( $batch_products );

			$batch_buffer = '';
			foreach ( $batch_products as $prod ) {
				$scanned_count++;
				$built = nexxi_meta_catalog_build_item( $prod, $seen_ids );
				if ( $built['ok'] ) {
					$batch_buffer .= $built['xml'];
					$exported++;
					$sum = $built['summary'];
					if ( ! empty( $sum['in_stock'] ) ) {
						$in_stock_cnt++;
					} else {
						$out_stock_cnt++;
					}
					if ( 'Ton_Cao_Tren_50' === $sum['stock_label'] ) {
						$high_stock_50++;
					}
					if ( count( $sample_items ) < 5 && ! empty( $sum['in_stock'] ) ) {
						$sample_items[] = $sum;
					} elseif ( count( $fallback_samp ) < 5 ) {
						$fallback_samp[] = $sum;
					}
				} else {
					$skipped_count++;
					if ( count( $skipped_items ) < 15 ) {
						$skipped_items[] = array(
							'id'     => isset( $built['summary']['id'] ) ? (int) $built['summary']['id'] : 0,
							'g_id'   => isset( $built['summary']['g_id'] ) ? (string) $built['summary']['g_id'] : '',
							'title'  => nexxi_meta_catalog_trim_utf8( isset( $built['summary']['title'] ) ? (string) $built['summary']['title'] : '', 80 ),
							'reason' => (string) $built['reason'],
						);
					}
				}
			}

			if ( '' !== $batch_buffer && false === fwrite( $fp, $batch_buffer ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
				throw new RuntimeException( 'Không thể ghi lô dữ liệu XML.' );
			}

			unset( $batch_products, $batch_buffer, $query );
			// Giải phóng bộ nhớ đệm giá tạm theo từng lô để giữ RAM phẳng.
			$GLOBALS['nexxi_price_cache'] = array();

			if ( count( $post_ids ) < $batch_size ) {
				break;
			}
			$paged++;
		}

		$footer_xml = "</channel>\n</rss>\n";
		if ( false === fwrite( $fp, $footer_xml ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			throw new RuntimeException( 'Không thể ghi phần kết tệp XML.' );
		}

		fflush( $fp );

		$raw_mem_xml = '';
		$file_size   = 0;
		$write_error = '';

		if ( $use_mem ) {
			rewind( $fp );
			$raw_mem_xml = (string) stream_get_contents( $fp );
			$file_size   = strlen( $raw_mem_xml );
			fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$fp          = null;
			$write_error = 'Thư mục wp-content/uploads/nexxi-feeds chưa cấp quyền ghi; đang xuất XML động trực tiếp.';
		} else {
			fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$fp = null;

			$moved = @rename( $tmp_file, $paths['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename
			if ( ! $moved ) {
				if ( @copy( $tmp_file, $paths['file'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
					$moved = true;
				}
			}
			if ( ! $moved ) {
				throw new RuntimeException( 'Không thể thay thế nguyên tử tệp meta-catalog.xml.' );
			}
			$tmp_file = '';
			@chmod( $paths['file'], 0644 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			clearstatcache( true, $paths['file'] );
			$file_size = is_file( $paths['file'] ) ? (int) filesize( $paths['file'] ) : 0;
		}

		// Nếu có ít hơn 5 mẫu in stock thì bổ sung thêm từ fallback để bảng xem trước luôn có dữ liệu.
		while ( count( $sample_items ) < 5 && ! empty( $fallback_samp ) ) {
			$sample_items[] = array_shift( $fallback_samp );
		}

		$duration_ms = (int) round( ( microtime( true ) - $started_at ) * 1000 );
		$stats       = array(
			'ok'            => true,
			'built_at'      => time(),
			'duration_ms'   => $duration_ms,
			'trigger'       => sanitize_key( (string) $trigger ),
			'scanned'       => $scanned_count,
			'exported'      => $exported,
			'in_stock'      => $in_stock_cnt,
			'out_of_stock'  => $out_stock_cnt,
			'high_stock_50' => $high_stock_50,
			'skipped_count' => $skipped_count,
			'skipped_items' => $skipped_items,
			'sample_items'  => $sample_items,
			'file_size'     => $file_size,
			'file_written'  => ! $use_mem,
			'write_error'   => $write_error,
		);

		update_option( NEXXI_META_CATALOG_STATS_OPT, $stats, false );

		// Làm mới bộ nhớ đệm LiteSpeed riêng cho URL Feed qua hook chuẩn WordPress để Meta luôn lấy bản cập nhật mới.
		do_action( 'litespeed_purge_url', NEXXI_META_CATALOG_ROUTE_PATH ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action( 'litespeed_purge_url', $paths['route_url'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action( 'litespeed_purge_url', $paths['query_url'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		if ( $use_mem ) {
			$stats['inline_xml'] = $raw_mem_xml;
		}

		return $stats;
	} catch ( Throwable $e ) {
		if ( is_resource( $fp ) ) {
			@fclose( $fp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		if ( '' !== $tmp_file && is_file( $tmp_file ) ) {
			@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		return array(
			'ok'    => false,
			'error' => $e->getMessage(),
		);
	} finally {
		delete_transient( NEXXI_META_CATALOG_LOCK_KEY );
	}
}

/* ==========================================================================
 * 5. ROUTE PHỤC VỤ XML (template_redirect PRIORITY 0 — ZERO FLUSH PERMALINKS)
 * ========================================================================== */

/**
 * Kiểm tra request hiện tại có trỏ vào endpoint Meta Catalog Feed hay không.
 *
 * @return bool
 */
function nexxi_meta_catalog_is_feed_request() {
	if ( is_admin() ) {
		return false;
	}
	if ( isset( $_GET['nexxi_meta_catalog_feed'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['nexxi_meta_catalog_feed'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return true;
	}
	if ( empty( $_SERVER['REQUEST_URI'] ) ) {
		return false;
	}
	$req_path    = rtrim( rawurldecode( (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$target_path = rtrim( (string) wp_parse_url( home_url( NEXXI_META_CATALOG_ROUTE_PATH ), PHP_URL_PATH ), '/' );
	if ( '' !== $target_path && 0 === strcasecmp( $req_path, $target_path ) ) {
		return true;
	}
	return (bool) preg_match( '#^/nexxi-meta-catalog\.xml$#i', $req_path );
}

/**
 * Phục vụ tệp XML Meta Catalog trực tiếp tại /nexxi-meta-catalog.xml hoặc ?nexxi_meta_catalog_feed=1.
 */
function nexxi_meta_catalog_serve_feed_route() {
	if ( ! nexxi_meta_catalog_is_feed_request() ) {
		return;
	}

	global $wp_query;
	if ( isset( $wp_query ) && is_object( $wp_query ) ) {
		$wp_query->is_404 = false;
	}

	$paths       = nexxi_meta_catalog_get_paths();
	$file_path   = $paths['file'];
	$file_exists = is_file( $file_path ) && is_readable( $file_path ) && (int) filesize( $file_path ) > 0;
	$file_age    = $file_exists ? ( time() - (int) filemtime( $file_path ) ) : PHP_INT_MAX;
	$inline_xml  = '';

	if ( ! $file_exists || $file_age >= NEXXI_META_CATALOG_CACHE_TTL ) {
		if ( get_transient( NEXXI_META_CATALOG_LOCK_KEY ) ) {
			// Nếu tiến trình khác đang build và chưa có file cũ, chờ ngắn tối đa 1.5s.
			if ( ! $file_exists ) {
				for ( $wait = 0; $wait < 5; $wait++ ) {
					usleep( 300000 );
					clearstatcache( true, $file_path );
					if ( is_file( $file_path ) && is_readable( $file_path ) && (int) filesize( $file_path ) > 0 ) {
						$file_exists = true;
						break;
					}
				}
			}
		} else {
			$res = nexxi_meta_catalog_rebuild_feed( 'route_refresh', false );
			if ( ! empty( $res['ok'] ) ) {
				if ( ! empty( $res['inline_xml'] ) && is_string( $res['inline_xml'] ) ) {
					$inline_xml = $res['inline_xml'];
				} else {
					clearstatcache( true, $file_path );
					$file_exists = is_file( $file_path ) && is_readable( $file_path ) && (int) filesize( $file_path ) > 0;
				}
			}
		}
	}

	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}

	$is_head = ( 'HEAD' === strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET' ) );

	if ( '' !== $inline_xml ) {
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: application/xml; charset=utf-8' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'Cache-Control: public, max-age=1800' );
			header( 'X-LiteSpeed-Cache-Control: public,max-age=1800' );
			header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s' ) . ' GMT' );
			header( 'Content-Length: ' . (string) strlen( $inline_xml ) );
		}
		if ( ! $is_head ) {
			echo $inline_xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		exit;
	}

	if ( $file_exists ) {
		if ( ! headers_sent() ) {
			$mtime = (int) filemtime( $file_path );
			status_header( 200 );
			header( 'Content-Type: application/xml; charset=utf-8' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'Cache-Control: public, max-age=1800' );
			header( 'X-LiteSpeed-Cache-Control: public,max-age=1800' );
			header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $mtime > 0 ? $mtime : time() ) . ' GMT' );
			header( 'Content-Length: ' . (string) filesize( $file_path ) );
		}
		if ( ! $is_head ) {
			readfile( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		}
		exit;
	}

	if ( ! headers_sent() ) {
		status_header( 503 );
		header( 'Retry-After: 30' );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
	}
	if ( ! $is_head ) {
		echo 'Meta Catalog Feed is temporarily rebuilding. Please retry shortly.';
	}
	exit;
}
add_action( 'template_redirect', 'nexxi_meta_catalog_serve_feed_route', 0 );

/* ==========================================================================
 * 6. LẬP LỊCH WP-CRON ĐỊNH KỲ MỖI GIỜ & DEBOUNCED AUTO-REBUILD
 * ========================================================================== */

/** Chạy rebuild định kỳ mỗi giờ. */
function nexxi_meta_catalog_run_hourly_cron() {
	nexxi_meta_catalog_rebuild_feed( 'hourly_cron', false );
}
add_action( NEXXI_META_CATALOG_HOURLY_HOOK, 'nexxi_meta_catalog_run_hourly_cron' );

/** Chạy rebuild trễ (debounced) sau khi dữ liệu sản phẩm/giá/tồn kho thay đổi. */
function nexxi_meta_catalog_run_debounced_cron() {
	nexxi_meta_catalog_rebuild_feed( 'debounced_update', false );
}
add_action( NEXXI_META_CATALOG_REBUILD_HOOK, 'nexxi_meta_catalog_run_debounced_cron' );

/**
 * Lên lịch rebuild trễ 120 giây (chống trùng trong cùng request và trên WP-Cron).
 *
 * @param int $delay_seconds Số giây trễ mặc định (120s).
 */
function nexxi_meta_catalog_schedule_debounced_rebuild( $delay_seconds = 120 ) {
	static $scheduled_in_req = false;
	if ( $scheduled_in_req ) {
		return;
	}
	$scheduled_in_req = true;

	if ( ! wp_next_scheduled( NEXXI_META_CATALOG_REBUILD_HOOK ) ) {
		wp_schedule_single_event( time() + max( 15, (int) $delay_seconds ), NEXXI_META_CATALOG_REBUILD_HOOK );
	}
}

/**
 * Đảm bảo lịch WP-Cron mỗi giờ luôn đăng ký và tự lên lịch build 1 lần khi nâng phiên bản theme.
 */
function nexxi_meta_catalog_bootstrap_schedules() {
	if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	if ( ! wp_next_scheduled( NEXXI_META_CATALOG_HOURLY_HOOK ) ) {
		wp_schedule_event( time() + 300, 'hourly', NEXXI_META_CATALOG_HOURLY_HOOK );
	}
	$target_ver = defined( 'NEXXI_KIDS_VERSION' ) ? (string) NEXXI_KIDS_VERSION : '1.1.20';
	if ( get_option( NEXXI_META_CATALOG_BOOT_VER_OPT ) !== $target_ver ) {
		update_option( NEXXI_META_CATALOG_BOOT_VER_OPT, $target_ver, true );
		if ( ! wp_next_scheduled( NEXXI_META_CATALOG_REBUILD_HOOK ) ) {
			wp_schedule_single_event( time() + 15, NEXXI_META_CATALOG_REBUILD_HOOK );
		}
	}
}
add_action( 'init', 'nexxi_meta_catalog_bootstrap_schedules', 25 );

/** Tự động gắn lịch rebuild khi bài viết sản phẩm được lưu (bỏ qua autosave/revision). */
function nexxi_meta_catalog_on_save_product( $post_id ) {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	nexxi_meta_catalog_schedule_debounced_rebuild( 120 );
}
add_action( 'save_post_product', 'nexxi_meta_catalog_on_save_product', 99, 1 );

/** Tự động gắn lịch rebuild khi trạng thái publish/draft/trash của sản phẩm thay đổi. */
function nexxi_meta_catalog_on_product_status_transition( $new_status, $old_status, $post ) {
	if ( $new_status !== $old_status && $post instanceof WP_Post && 'product' === $post->post_type ) {
		nexxi_meta_catalog_schedule_debounced_rebuild( 120 );
	}
}
add_action( 'transition_post_status', 'nexxi_meta_catalog_on_product_status_transition', 99, 3 );

/** Callback gọn cho các hook WooCommerce cập nhật sản phẩm / tồn kho / biến thể / REST API. */
function nexxi_meta_catalog_on_wc_change() {
	nexxi_meta_catalog_schedule_debounced_rebuild( 120 );
}
add_action( 'woocommerce_new_product', 'nexxi_meta_catalog_on_wc_change', 99 );
add_action( 'woocommerce_update_product', 'nexxi_meta_catalog_on_wc_change', 99 );
add_action( 'woocommerce_product_set_stock', 'nexxi_meta_catalog_on_wc_change', 99 );
add_action( 'woocommerce_variation_set_stock', 'nexxi_meta_catalog_on_wc_change', 99 );
add_action( 'woocommerce_save_product_variation', 'nexxi_meta_catalog_on_wc_change', 99 );
add_action( 'woocommerce_update_product_variation', 'nexxi_meta_catalog_on_wc_change', 99 );
add_action( 'woocommerce_rest_insert_product_object', 'nexxi_meta_catalog_on_wc_change', 99 );
add_action( 'woocommerce_rest_insert_product_variation_object', 'nexxi_meta_catalog_on_wc_change', 99 );

// Hook thay đổi đồng hồ Flash Sale (flash-sale-admin.php).
add_action( 'add_option_nexxi_flash_sale_enabled', 'nexxi_meta_catalog_on_wc_change', 99 );
add_action( 'update_option_nexxi_flash_sale_enabled', 'nexxi_meta_catalog_on_wc_change', 99 );
add_action( 'add_option_nexxi_flash_sale_end', 'nexxi_meta_catalog_on_wc_change', 99 );
add_action( 'update_option_nexxi_flash_sale_end', 'nexxi_meta_catalog_on_wc_change', 99 );

/** Tự động gắn lịch rebuild khi cập nhật meta giảm giá Flash Sale / Giảm Giá SP. */
function nexxi_meta_catalog_on_sale_meta_change( $meta_id, $object_id, $meta_key ) {
	unset( $meta_id, $object_id );
	static $watched = array(
		'_nexxi_has_prod_sale'    => true,
		'_nexxi_prod_sale_price'  => true,
		'_nexxi_prod_sale_pct'    => true,
		'_nexxi_prod_sale_mode'   => true,
		'_nexxi_prod_sale_amount' => true,
		'_nexxi_is_flash_sale'    => true,
		'_nexxi_fs_sale_price'    => true,
		'_nexxi_fs_sale_pct'      => true,
		'_nexxi_fs_sale_mode'     => true,
		'_nexxi_fs_sale_amount'   => true,
	);
	if ( isset( $watched[ (string) $meta_key ] ) ) {
		nexxi_meta_catalog_schedule_debounced_rebuild( 120 );
	}
}
add_action( 'added_post_meta', 'nexxi_meta_catalog_on_sale_meta_change', 99, 3 );
add_action( 'updated_post_meta', 'nexxi_meta_catalog_on_sale_meta_change', 99, 3 );
add_action( 'deleted_post_meta', 'nexxi_meta_catalog_on_sale_meta_change', 99, 3 );

/** Bắt thêm tín hiệu xóa cache khuyến mãi tổng (wc_products_onsale) từ flash-sale-admin.php / bulk-discount-admin.php. */
function nexxi_meta_catalog_on_deleted_transient( $transient ) {
	if ( 'wc_products_onsale' === (string) $transient ) {
		nexxi_meta_catalog_schedule_debounced_rebuild( 120 );
	}
}
add_action( 'deleted_transient', 'nexxi_meta_catalog_on_deleted_transient', 99, 1 );

/* ==========================================================================
 * 7. GIAO DIỆN QUẢN TRỊ MỤC 3 TRONG TRANG META PIXEL & CAPI (WP ADMIN)
 * ========================================================================== */

/**
 * Xử lý nút bấm "Tạo lại Feed ngay" trong trang quản trị Meta Pixel & CAPI.
 */
function nexxi_meta_catalog_handle_admin_post() {
	if ( ! is_admin() || empty( $_POST['nexxi_meta_catalog_action'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'nexxi_meta_catalog_rebuild_action', 'nexxi_meta_catalog_nonce' );
	$action = sanitize_key( wp_unslash( $_POST['nexxi_meta_catalog_action'] ) );
	if ( 'rebuild_now' !== $action ) {
		return;
	}

	$res = nexxi_meta_catalog_rebuild_feed( 'manual', true );
	if ( ! empty( $res['ok'] ) ) {
		$GLOBALS['nexxi_meta_catalog_admin_notice'] = array(
			'type' => ! empty( $res['write_error'] ) ? 'warning' : 'success',
			'msg'  => sprintf(
				'Đã tạo lại Meta Catalog Feed thành công: %d SKU hợp lệ (%d còn hàng, %d hết hàng, %d bỏ qua) trong %d ms.%s',
				(int) ( $res['exported'] ?? 0 ),
				(int) ( $res['in_stock'] ?? 0 ),
				(int) ( $res['out_of_stock'] ?? 0 ),
				(int) ( $res['skipped_count'] ?? 0 ),
				(int) ( $res['duration_ms'] ?? 0 ),
				! empty( $res['write_error'] ) ? ' Lưu ý: ' . (string) $res['write_error'] : ''
			),
		);
	} else {
		$GLOBALS['nexxi_meta_catalog_admin_notice'] = array(
			'type' => 'error',
			'msg'  => 'Không thể tạo lại Meta Catalog Feed: ' . (string) ( $res['error'] ?? 'Không rõ lỗi' ),
		);
	}
}
add_action( 'admin_init', 'nexxi_meta_catalog_handle_admin_post', 20 );

/**
 * Hiển thị Mục 3: Meta Catalog Feed ngay bên dưới bảng đơn hàng trong trang Meta Pixel & CAPI.
 */
function nexxi_meta_catalog_render_admin_section() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$paths         = nexxi_meta_catalog_get_paths();
	$stats         = get_option( NEXXI_META_CATALOG_STATS_OPT, array() );
	$stats         = is_array( $stats ) ? $stats : array();
	$file_exists   = is_file( $paths['file'] ) && is_readable( $paths['file'] ) && (int) filesize( $paths['file'] ) > 0;
	$file_size     = $file_exists ? (int) filesize( $paths['file'] ) : (int) ( $stats['file_size'] ?? 0 );
	$built_ts      = ! empty( $stats['built_at'] ) ? (int) $stats['built_at'] : ( $file_exists ? (int) filemtime( $paths['file'] ) : 0 );
	$next_hourly   = wp_next_scheduled( NEXXI_META_CATALOG_HOURLY_HOOK );
	$next_debounce = wp_next_scheduled( NEXXI_META_CATALOG_REBUILD_HOOK );
	$pixel_id      = function_exists( 'nexxi_meta_pixel_get_id' ) ? nexxi_meta_pixel_get_id() : '3331438223710770';
	$notice        = isset( $GLOBALS['nexxi_meta_catalog_admin_notice'] ) && is_array( $GLOBALS['nexxi_meta_catalog_admin_notice'] )
		? $GLOBALS['nexxi_meta_catalog_admin_notice']
		: null;
	$skipped_items = isset( $stats['skipped_items'] ) && is_array( $stats['skipped_items'] ) ? array_slice( $stats['skipped_items'], 0, 15 ) : array();
	$sample_items  = isset( $stats['sample_items'] ) && is_array( $stats['sample_items'] ) ? array_slice( $stats['sample_items'], 0, 5 ) : array();
	$trigger_map   = array(
		'manual'           => 'Tạo thủ công từ Admin',
		'hourly_cron'      => 'Lịch WP-Cron hàng giờ',
		'debounced_update' => 'Tự động sau khi cập nhật SP/giá/tồn',
		'route_refresh'    => 'Tự động làm mới khi truy cập URL Feed',
	);
	$trigger_key   = isset( $stats['trigger'] ) ? (string) $stats['trigger'] : '';
	$trigger_label = isset( $trigger_map[ $trigger_key ] ) ? $trigger_map[ $trigger_key ] : ( '' !== $trigger_key ? $trigger_key : 'Chưa ghi nhận' );
	?>
	<div id="nexxi-meta-catalog-feed" style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:20px 24px;margin-top:20px;box-shadow:0 1px 2px rgba(0,0,0,.04);">
		<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:14px;">
			<div>
				<h2 style="margin:0 0 4px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
					<span>3. Meta Catalog Feed (Đồng bộ Sản phẩm lên Danh mục Meta Ads)</span>
					<?php if ( $file_exists ) : ?>
						<span style="background:#dcfce7;color:#166534;font-size:12px;padding:3px 10px;border-radius:999px;font-weight:700;">● Tệp XML sẵn sàng</span>
					<?php else : ?>
						<span style="background:#fef3c7;color:#92400e;font-size:12px;padding:3px 10px;border-radius:999px;font-weight:700;">⚠ Chưa tạo tệp XML</span>
					<?php endif; ?>
				</h2>
				<p style="margin:0;color:#64748b;">Xuất chuẩn RSS 2.0 XML cho Meta Commerce Manager với mã <code>&lt;g:id&gt;</code> khớp trực tiếp <code>content_ids</code> trên Pixel <code><?php echo esc_html( $pixel_id ); ?></code> &amp; CAPI.</p>
			</div>
			<form method="post" action="#nexxi-meta-catalog-feed" style="margin:0;">
				<?php wp_nonce_field( 'nexxi_meta_catalog_rebuild_action', 'nexxi_meta_catalog_nonce' ); ?>
				<input type="hidden" name="nexxi_meta_catalog_action" value="rebuild_now">
				<button type="submit" class="button button-primary" style="background:#fd6a49;border-color:#fd6a49;">🔄 Tạo lại Feed ngay</button>
			</form>
		</div>

		<?php if ( $notice ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> inline" style="margin:0 0 14px;">
				<p><?php echo esc_html( $notice['msg'] ); ?></p>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $stats['write_error'] ) ) : ?>
			<div class="notice notice-warning inline" style="margin:0 0 14px;">
				<p><?php echo esc_html( (string) $stats['write_error'] ); ?></p>
			</div>
		<?php endif; ?>

		<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px 16px;margin-bottom:16px;">
			<div style="margin-bottom:10px;">
				<label for="nexxi-feed-url-main" style="display:block;font-weight:700;margin-bottom:4px;">
					Link chính (khuyên dùng cho Meta Commerce Manager — tự làm mới &amp; chống cũ):
				</label>
				<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
					<input id="nexxi-feed-url-main" type="text" readonly class="large-text code" style="max-width:640px;background:#fff;" value="<?php echo esc_attr( $paths['route_url'] ); ?>">
					<button type="button" class="button nexxi-copy-feed-btn" data-target="nexxi-feed-url-main">📋 Sao chép</button>
					<a href="<?php echo esc_url( $paths['route_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="button">↗ Mở xem XML</a>
				</div>
			</div>
			<div>
				<label for="nexxi-feed-url-static" style="display:block;font-weight:600;margin-bottom:4px;color:#475569;">
					Link tĩnh dự phòng (Zero-PHP, phục vụ thẳng từ ổ đĩa):
				</label>
				<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
					<input id="nexxi-feed-url-static" type="text" readonly class="large-text code" style="max-width:640px;background:#fff;" value="<?php echo esc_attr( $paths['static_url'] ); ?>">
					<button type="button" class="button nexxi-copy-feed-btn" data-target="nexxi-feed-url-static">📋 Sao chép</button>
					<a href="<?php echo esc_url( $paths['static_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="button">↗ Mở xem XML</a>
				</div>
			</div>
		</div>

		<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-bottom:16px;">
			<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;">
				<div style="font-size:12px;color:#64748b;">Tổng SKU xuất ra</div>
				<div style="font-size:22px;font-weight:800;color:#0f172a;"><?php echo esc_html( number_format_i18n( (int) ( $stats['exported'] ?? 0 ) ) ); ?></div>
			</div>
			<div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:12px;">
				<div style="font-size:12px;color:#166534;">Còn hàng (in stock)</div>
				<div style="font-size:22px;font-weight:800;color:#166534;"><?php echo esc_html( number_format_i18n( (int) ( $stats['in_stock'] ?? 0 ) ) ); ?></div>
			</div>
			<div style="background:#fff7ed;border:1px solid #fed7aa;border-radius:8px;padding:12px;">
				<div style="font-size:12px;color:#9a3412;">Hết hàng (out of stock)</div>
				<div style="font-size:22px;font-weight:800;color:#9a3412;"><?php echo esc_html( number_format_i18n( (int) ( $stats['out_of_stock'] ?? 0 ) ) ); ?></div>
			</div>
			<div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:12px;">
				<div style="font-size:12px;color:#1d4ed8;">Tồn cao (Ton_Cao_Tren_50)</div>
				<div style="font-size:22px;font-weight:800;color:#1d4ed8;"><?php echo esc_html( number_format_i18n( (int) ( $stats['high_stock_50'] ?? 0 ) ) ); ?></div>
			</div>
			<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:12px;">
				<div style="font-size:12px;color:#b91c1c;">Bị bỏ qua (lọc lỗi)</div>
				<div style="font-size:22px;font-weight:800;color:#b91c1c;"><?php echo esc_html( number_format_i18n( (int) ( $stats['skipped_count'] ?? 0 ) ) ); ?></div>
			</div>
		</div>

		<p style="margin:0 0 16px;color:#475569;font-size:13px;line-height:1.6;">
			<strong>Dung lượng tệp:</strong> <?php echo esc_html( $file_size > 0 ? size_format( $file_size, 2 ) : '0 B' ); ?>
			&nbsp;|&nbsp;
			<strong>Lần tạo vừa qua:</strong> <?php echo esc_html( $built_ts > 0 ? wp_date( 'H:i:s d/m/Y', $built_ts ) : 'Chưa tạo' ); ?>
			<?php if ( ! empty( $stats['duration_ms'] ) ) : ?>
				(<?php echo esc_html( (string) (int) $stats['duration_ms'] ); ?> ms — <?php echo esc_html( $trigger_label ); ?>)
			<?php endif; ?>
			<br>
			<strong>Lịch WP-Cron hàng giờ kế tiếp:</strong> <?php echo esc_html( $next_hourly ? wp_date( 'H:i:s d/m/Y', (int) $next_hourly ) : 'Chưa lập lịch' ); ?>
			<?php if ( $next_debounce ) : ?>
				&nbsp;|&nbsp; <strong>Lịch cập nhật tự động đang chờ:</strong> <?php echo esc_html( wp_date( 'H:i:s d/m/Y', (int) $next_debounce ) ); ?>
			<?php endif; ?>
		</p>

		<h3 style="margin:16px 0 8px;">Xem trước 5 SKU mẫu trong Feed</h3>
		<table class="widefat striped" style="margin-bottom:16px;">
			<thead>
				<tr>
					<th>&lt;g:id&gt; (Khớp Pixel)</th>
					<th>Tên sản phẩm sạch (&lt;g:title&gt;)</th>
					<th>Giá gốc (&lt;g:price&gt;)</th>
					<th>Giá giảm (&lt;g:sale_price&gt;)</th>
					<th>Trạng thái tồn</th>
					<th>Nhãn tồn (custom_label_2)</th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $sample_items ) ) : ?>
					<tr><td colspan="6">Chưa có dữ liệu xem trước. Bấm nút <strong>Tạo lại Feed ngay</strong> ở góc trên bên phải để sinh tệp XML.</td></tr>
				<?php else : ?>
					<?php foreach ( $sample_items as $item ) : ?>
						<tr>
							<td><code><?php echo esc_html( (string) ( $item['g_id'] ?? '' ) ); ?></code></td>
							<td>
								<?php if ( ! empty( $item['link'] ) ) : ?>
									<a href="<?php echo esc_url( (string) $item['link'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) ( $item['title'] ?? '' ) ); ?></a>
								<?php else : ?>
									<?php echo esc_html( (string) ( $item['title'] ?? '' ) ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( number_format_i18n( (int) ( $item['regular'] ?? 0 ) ) . ' VND' ); ?></td>
							<td>
								<?php if ( ! empty( $item['sale'] ) && (int) $item['sale'] < (int) ( $item['regular'] ?? 0 ) ) : ?>
									<strong style="color:#dc2626;"><?php echo esc_html( number_format_i18n( (int) $item['sale'] ) . ' VND' ); ?></strong>
									<small style="color:#64748b;">(-<?php echo esc_html( (string) (int) ( $item['pct'] ?? 0 ) ); ?>%)</small>
								<?php else : ?>
									<span style="color:#64748b;">—</span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( ! empty( $item['in_stock'] ) ) : ?>
									<span style="color:#166534;font-weight:600;">in stock</span>
									<small style="color:#64748b;">(<?php echo esc_html( (string) (int) ( $item['inventory'] ?? 0 ) ); ?>)</small>
								<?php else : ?>
									<span style="color:#9a3412;font-weight:600;">out of stock</span>
								<?php endif; ?>
							</td>
							<td>
								<code><?php echo esc_html( (string) ( $item['stock_label'] ?? '' ) ); ?></code>
								<?php if ( ! empty( $item['promo_label'] ) ) : ?>
									<br><small style="color:#64748b;"><?php echo esc_html( (string) $item['promo_label'] ); ?></small>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>

		<?php if ( ! empty( $skipped_items ) ) : ?>
			<h3 style="margin:16px 0 8px;color:#b91c1c;">Danh sách sản phẩm bị bỏ qua (tối đa 15 mã)</h3>
			<table class="widefat striped" style="margin-bottom:16px;">
				<thead>
					<tr>
						<th>WP ID</th>
						<th>SKU / &lt;g:id&gt;</th>
						<th>Tên sản phẩm</th>
						<th>Lý do bỏ qua</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $skipped_items as $sk ) : ?>
						<tr>
							<td>#<?php echo esc_html( (string) (int) ( $sk['id'] ?? 0 ) ); ?></td>
							<td><code><?php echo esc_html( (string) ( $sk['g_id'] ?? '' ) ); ?></code></td>
							<td><?php echo esc_html( (string) ( $sk['title'] ?? '' ) ); ?></td>
							<td style="color:#b91c1c;"><?php echo esc_html( (string) ( $sk['reason'] ?? '' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:14px 16px;">
			<h3 style="margin:0 0 8px;color:#92400e;">Hướng dẫn 3 bước kết nối Meta Commerce Manager &amp; Pixel <?php echo esc_html( $pixel_id ); ?></h3>
			<ol style="margin:0;padding-left:20px;color:#78350f;line-height:1.7;">
				<li>Mở <strong>Meta Commerce Manager</strong> &rarr; chọn <strong>Danh mục (Catalog)</strong> &rarr; <strong>Nguồn dữ liệu (Data Sources)</strong> &rarr; <strong>Thêm mặt hàng</strong> &rarr; chọn <strong>Nguồn cấp dữ liệu (Data Feed)</strong> &rarr; <strong>Nguồn cấp dữ liệu theo lịch trình (Scheduled Feed)</strong>.</li>
				<li>Dán đường dẫn chính <code><?php echo esc_html( $paths['route_url'] ); ?></code>, chọn lịch đồng bộ tự động <strong>Hàng giờ (Hourly)</strong> và đơn vị tiền tệ mặc định <strong>VND</strong>, sau đó tải lên.</li>
				<li>Vào mục <strong>Sự kiện (Events)</strong> trong Danh mục &rarr; chọn <strong>Kết nối theo dõi (Connect to tracking)</strong> &rarr; bật đúng <strong>Pixel / Tập dữ liệu <code><?php echo esc_html( $pixel_id ); ?></code></strong> để đồng bộ khớp mã <code>&lt;g:id&gt;</code> với <code>content_ids</code> trên Website.</li>
			</ol>
		</div>
	</div>
	<script>
	(function(){
		var btns = document.querySelectorAll('.nexxi-copy-feed-btn');
		for (var i = 0; i < btns.length; i++) {
			btns[i].addEventListener('click', function(){
				var targetId = this.getAttribute('data-target');
				var input = targetId ? document.getElementById(targetId) : null;
				if (!input) { return; }
				var btn = this;
				var oldText = btn.textContent;
				var onDone = function(){
					btn.textContent = '✅ Đã sao chép';
					setTimeout(function(){ btn.textContent = oldText; }, 1800);
				};
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(input.value).then(onDone, function(){
						input.select();
						document.execCommand('copy');
						onDone();
					});
				} else {
					input.select();
					document.execCommand('copy');
					onDone();
				}
			});
		}
	})();
	</script>
	<?php
}
add_action( 'nexxi_meta_capi_admin_after_orders', 'nexxi_meta_catalog_render_admin_section', 10 );
