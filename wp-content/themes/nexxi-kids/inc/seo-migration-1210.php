<?php
/**
 * NEXXI Kids — One-Time SEO, Media & Legal Compliance Migration (Sprint 10/12/2026 — v1.1.17).
 *
 * Thực thi tự động đúng 1 lần (khóa bằng option `nexxi_seo_hotfix_1210_v1`, có thể gọi lại an toàn):
 * 1. Khôi phục ảnh đại diện WebP cho sản phẩm ID=165 (att 14520) & ID=10115 (att 14536) kèm khóa `_nexxi_lock_featured_image`.
 * 2. Gán danh mục sản phẩm sống (`product_cat`) cho 4 sản phẩm mới đang trống danh mục (15285, 15287, 14755, 14753).
 * 3. HF-04 (Blog ID=13672): Đổi tệp ảnh đại diện sang tên sạch pháp lý & xóa vĩnh viễn tệp ảnh cũ chứa từ khóa y khoa.
 * 4. Làm sạch pháp lý/SHTT cho 4 SKU (192, 12315, 122, 12145), 3 sản phẩm sót cụm so sánh nhất (15287, 234, 77)
 *    và thay thẻ sản phẩm nhúng trên 3 bài Blog (14598, 13222, 13333) — bảo toàn nguyên trạng publish/title/slug/SKU
 *    của ID=122 và ID=234 (đang chạy chiến dịch chuyển đổi live).
 * 5. Tiền tạo WebP Hero Slide #1, tái sinh /llms.txt chuẩn sạch, làm mới Yoast Indexables, xóa transients & purge LiteSpeed.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dựng HTML thẻ sản phẩm sạch thay thế cho ID=167 (dùng trên bài Blog #14598 & #13333).
 *
 * @return string
 */
function nexxi_seo_migration_1210_build_blog_card_167() {
	$url   = 'https://nexxi.vn/san-pham/dam-vay-suong-be-gai-nexxi-tung-xoe-chat-thun-borip-mem-mat-mua-he-cho-be-di-hoc-di-choi-12-45kg/';
	$img   = 'https://nexxi.vn/wp-content/uploads/2026/11/nexxi-2aa1df15cd-3097edda89135e268d2429a952880cc738d6aef4-scaled.png';
	$title = 'Đầm Váy Suông Bé Gái NEXXI Tùng Xòe Chất Thun Borip Mềm Mát';
	$alt   = 'Đầm váy suông bé gái NEXXI tùng xòe chất thun borip mềm mát cho bé 12–45kg';

	return '<div style="background: #f5f3ef; border: 1px solid #e4e2de; border-radius: 16px; padding: 16px; display: flex; flex-direction: column; justify-content: space-between;">' . "\n"
		. '      <div>' . "\n"
		. '        <a href="' . $url . '" style="display: block; text-decoration: none;">' . "\n"
		. '          <img loading="lazy" class="wp-image-13009" src="' . $img . '" alt="' . $alt . '" width="1024" height="1024" decoding="async" style="width: 100%; height: auto; aspect-ratio: 1 / 1; object-fit: cover; border-radius: 12px; background: #ffffff; display: block;" />' . "\n"
		. '        </a>' . "\n"
		. '        <span style="display: inline-block; background: #ffdad2; color: #031444; font-size: 12px; font-weight: 700; padding: 3px 10px; border-radius: 999px; margin-top: 12px;">Size 3–14 (12–45kg) | Thun borip mềm mát</span>' . "\n"
		. '        <p style="margin: 10px 0 6px; font-size: 16px; line-height: 1.4; font-weight: 700;"><a href="' . $url . '" style="color: #031444; text-decoration: none;">' . $title . '</a></p>' . "\n"
		. '        <p style="margin: 0 0 12px; font-size: 14px; line-height: 1.55; color: #45464f;">Vải thun borip co giãn mềm thoáng, dáng suông tùng xòe nhẹ giúp bé gái thoải mái vận động khi ở nhà, đi học hay dạo phố.</p>' . "\n"
		. '      </div>' . "\n"
		. '      <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; padding-top: 10px; border-top: 1px solid #e4e2de;">' . "\n"
		. '        <span style="font-size: 16px; font-weight: 700; color: #ae3115;">141.000₫ <del style="font-size: 13px; font-weight: 400; color: #6b7280; margin-left: 4px;">235.000₫</del></span>' . "\n"
		. '        <a href="' . $url . '" style="display: inline-block; background: #ae3115; color: #ffffff; font-size: 13px; font-weight: 700; padding: 7px 14px; border-radius: 999px; text-decoration: none;">Xem chi tiết</a>' . "\n"
		. '      </div>' . "\n"
		. '    </div>';
}

/**
 * Dựng HTML thẻ sản phẩm sạch thay thế cho ID=63 (dùng trên bài Blog #13222).
 *
 * @return string
 */
function nexxi_seo_migration_1210_build_blog_card_63() {
	$url   = 'https://nexxi.vn/san-pham/dam-bi-be-gai-in-no-nexxi-dam-tung-bi-co-bo-det-rut-eo-kate-han-lot-lua-sang-chanh-di-choi-di-tiec/';
	$img   = 'https://nexxi.vn/wp-content/uploads/2026/11/nexxi-41a5cd31fd-d5efb23d992985423f5df6fb81c710fa6cfbe957-scaled.png';
	$title = 'Đầm Bí Bé Gái In Nơ NEXXI – Đầm Tùng Bí Cổ Bo Dệt Rút Eo, Kate Hàn Lót Lụa';
	$alt   = 'Đầm bí bé gái in nơ NEXXI tùng bí cổ bo dệt rút eo vải kate Hàn lót lụa';

	return '<div style="background: #f5f3ef; border: 1px solid #e4e2de; border-radius: 16px; padding: 16px; display: flex; flex-direction: column; justify-content: space-between;">' . "\n"
		. '      <div>' . "\n"
		. '        <a href="' . $url . '" style="display: block; text-decoration: none;">' . "\n"
		. '          <img loading="lazy" class="wp-image-12999" src="' . $img . '" alt="' . $alt . '" width="1024" height="1024" decoding="async" style="width: 100%; height: auto; aspect-ratio: 1 / 1; object-fit: cover; border-radius: 12px; background: #ffffff; display: block;" />' . "\n"
		. '        </a>' . "\n"
		. '        <span style="display: inline-block; background: #ffdad2; color: #031444; font-size: 12px; font-weight: 700; padding: 3px 10px; border-radius: 999px; margin-top: 12px;">Size 3–14 (12–45kg) | Kate Hàn lót lụa</span>' . "\n"
		. '        <p style="margin: 10px 0 6px; font-size: 16px; line-height: 1.4; font-weight: 700;"><a href="' . $url . '" style="color: #031444; text-decoration: none;">' . $title . '</a></p>' . "\n"
		. '        <p style="margin: 0 0 12px; font-size: 14px; line-height: 1.55; color: #45464f;">Vải kate Hàn đứng phom kết hợp lớp lót lụa mềm dịu, dáng tùng bí rút eo đính nơ thanh lịch cho bé gái đi chơi, dự tiệc.</p>' . "\n"
		. '      </div>' . "\n"
		. '      <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; padding-top: 10px; border-top: 1px solid #e4e2de;">' . "\n"
		. '        <span style="font-size: 16px; font-weight: 700; color: #ae3115;">189.000₫ <del style="font-size: 13px; font-weight: 400; color: #6b7280; margin-left: 4px;">315.000₫</del></span>' . "\n"
		. '        <a href="' . $url . '" style="display: inline-block; background: #ae3115; color: #ffffff; font-size: 13px; font-weight: 700; padding: 7px 14px; border-radius: 999px; text-decoration: none;">Xem chi tiết</a>' . "\n"
		. '      </div>' . "\n"
		. '    </div>';
}

/**
 * Thay thế an toàn khối thẻ sản phẩm ID=12315 (slug cũ / wp-image-12355 / tên nhân vật) trong nội dung HTML bài Blog.
 *
 * @param string $html             Nội dung HTML gốc của bài viết.
 * @param string $replacement_card Thẻ sản phẩm HTML thay thế sạch SHTT.
 * @return string
 */
function nexxi_seo_migration_1210_replace_embedded_12315_card( $html, $replacement_card ) {
	$content = (string) $html;
	if ( '' === $content ) {
		return $content;
	}
	$updated = preg_replace_callback(
		'~<div\s+style="background:\s*#f5f3ef;[^"]*">(?:(?!<div\s+style="background:\s*#f5f3ef;).)*?Xem\s+chi\s+tiết</a>\s*</div>\s*</div>~isu',
		static function ( $m ) use ( $replacement_card ) {
			$block = (string) $m[0];
			if ( false !== stripos( $block, 'dam-suong-thun-chinh-pham-phoi-2-tung-bi-in-babythree-hottrend-be-gai-nexxi' )
				|| false !== stripos( $block, 'wp-image-12355' )
				|| false !== stripos( $block, 'beb69f4d89e253c177582755bd2f02c15e8ec991' )
				|| false !== stripos( $block, 'babythree' )
			) {
				return $replacement_card;
			}
			return $block;
		},
		$content
	);
	if ( is_string( $updated ) ) {
		$content = $updated;
	}
	// Quét phòng vệ cuối nếu còn sót cụm từ nhân vật ngoài khối thẻ.
	$content = (string) preg_replace( '/\bin\s+babythree\b/iu', 'in họa tiết đáng yêu', $content );
	$content = (string) preg_replace( '/\bbabythree\b/iu', 'họa tiết đáng yêu', $content );
	return $content;
}

/**
 * Chuẩn hóa văn bản nội dung cho ID=192 (gỡ khẳng định 100% vô căn cứ).
 *
 * @param string $text Văn bản gốc.
 * @return string
 */
function nexxi_seo_migration_1210_clean_text_192( $text ) {
	$out = (string) $text;
	if ( '' === $out ) {
		return $out;
	}
	$out = (string) preg_replace( '/(?:vải\s+)?kate\s+cotton\s+hàn\s*100\s*%/iu', 'vải Kate Hàn cotton mềm mát', $out );
	$out = (string) preg_replace( '/(?:vải\s+)?cotton\s*100\s*%/iu', 'vải Kate Hàn cotton mềm mát', $out );
	$out = (string) preg_replace( '/\s*100\s*%/u', '', $out );
	return $out;
}

/**
 * Chuẩn hóa văn bản nội dung cho ID=122 (chỉ sửa thân bài, giữ nguyên publish/title/slug/SKU).
 *
 * @param string $text Nội dung HTML gốc.
 * @return string
 */
function nexxi_seo_migration_1210_clean_content_122( $text ) {
	$out = (string) $text;
	if ( '' === $out ) {
		return $out;
	}
	$out = (string) preg_replace(
		'/an\s+toàn\s+tuyệt\s+đối\s+cho\s+làn\s+da\s+nhạy\s+cảm/iu',
		'êm dịu, thân thiện với làn da nhạy cảm của bé',
		$out
	);
	$out = (string) preg_replace(
		'/bảo\s+vệ\s+màu\s+sắc\s+tốt\s+nhất/iu',
		'giữ màu sắc bền đẹp lâu phai',
		$out
	);
	$out = str_replace(
		'/danh-muc-san-pham/bo-ngan-tay/',
		'/danh-muc-san-pham/trang-phuc-be-gai/bo-quan-ao/',
		$out
	);
	return $out;
}

/**
 * Chuẩn hóa các cụm so sánh tuyệt đối còn sót trong nội dung sản phẩm ID=15287, ID=234, ID=77.
 *
 * @param string $text    Nội dung HTML gốc.
 * @param bool   $fix_cat Có thay link danh mục /chua-phan-loai/ hay không (chỉ áp dụng cho ID=15287).
 * @return string
 */
function nexxi_seo_migration_1210_clean_superlatives_content( $text, $fix_cat = false ) {
	$out = (string) $text;
	if ( '' === $out ) {
		return $out;
	}
	$out = (string) preg_replace( '/size\s+vừa\s+vặn\s+nhất/iu', 'size vừa vặn, thoải mái', $out );
	$out = (string) preg_replace( '/chọn\s+kích\s+cỡ\s+phù\s+hợp\s+nhất/iu', 'chọn kích cỡ vừa vặn, phù hợp vóc dáng bé', $out );
	$out = (string) preg_replace( '/tìm\s+kích\s+thước\s+phù\s+hợp\s+nhất/iu', 'tìm kích thước vừa vặn, phù hợp cho bé', $out );
	if ( $fix_cat ) {
		$out = (string) preg_replace(
			'~<a\b[^>]*href=["\']https?://[^"\']*/danh-muc-san-pham/chua-phan-loai/?["\'][^>]*>.*?</a>~isu',
			'<a href="https://nexxi.vn/danh-muc-san-pham/trang-phuc-be-gai/vay-dam/">váy đầm bé gái NEXXI</a>',
			$out
		);
		$out = str_replace(
			'/danh-muc-san-pham/chua-phan-loai/',
			'/danh-muc-san-pham/trang-phuc-be-gai/vay-dam/',
			$out
		);
	}
	return $out;
}

/**
 * Chạy migration tự động 1 lần cho Sprint 10/12/2026 (`nexxi_seo_hotfix_1210_v1`).
 *
 * @param bool $force Cho phép chạy lại tường minh khi cần.
 */
function nexxi_seo_run_hotfix_1210_v1( $force = false ) {
	if ( ! $force ) {
		if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( '1' === (string) get_option( 'nexxi_seo_hotfix_1210_v1', '0' ) ) {
			return;
		}
	}

	// Đặt cờ sớm để tránh chạy song song khi có nhiều request đồng thời lúc vừa deploy.
	update_option( 'nexxi_seo_hotfix_1210_v1', '1', false );

	$purged_ids  = array();
	$product_ids = array();

	// 1. Khôi phục ảnh đại diện WebP cho ID=165 (att 14520) & ID=10115 (att 14536) + khóa chống POS ghi đè.
	$webp_restore = array(
		165   => 14520,
		10115 => 14536,
	);
	foreach ( $webp_restore as $pid => $att_id ) {
		$prod_post = get_post( $pid );
		if ( ! ( $prod_post instanceof WP_Post ) || 'product' !== $prod_post->post_type ) {
			continue;
		}
		if ( wp_attachment_is_image( $att_id ) ) {
			set_post_thumbnail( $pid, $att_id );
			update_post_meta( $pid, '_nexxi_lock_featured_image', '1' );
			$purged_ids[]  = $pid;
			$product_ids[] = $pid;
		}
	}

	// 2. Gán product_cat sống cho 4 sản phẩm mới đang rỗng danh mục (15285, 15287, 14755, 14753).
	if ( taxonomy_exists( 'product_cat' ) ) {
		$cat_assignments = array(
			15285 => array(
				'slugs'   => array( 'ao-polo', 'trang-phuc-be-trai' ),
				'primary' => 'ao-polo',
			),
			15287 => array(
				'slugs'   => array( 'vay-dam', 'trang-phuc-be-gai' ),
				'primary' => 'vay-dam',
			),
			14755 => array(
				'slugs'   => array( 'bo-quan-ao', 'vay-dam', 'trang-phuc-be-gai' ),
				'primary' => 'bo-quan-ao',
			),
			14753 => array(
				'slugs'   => array( 'bo-quan-ao', 'vay-dam', 'trang-phuc-be-gai' ),
				'primary' => 'bo-quan-ao',
			),
		);
		foreach ( $cat_assignments as $pid => $cfg ) {
			$prod_post = get_post( $pid );
			if ( ! ( $prod_post instanceof WP_Post ) || 'product' !== $prod_post->post_type ) {
				continue;
			}
			$cur_terms  = wp_get_object_terms( $pid, 'product_cat' );
			$has_live   = false;
			if ( is_array( $cur_terms ) && ! is_wp_error( $cur_terms ) ) {
				foreach ( $cur_terms as $ct ) {
					if ( $ct instanceof WP_Term && ! in_array( $ct->slug, array( 'chua-phan-loai', 'uncategorized' ), true ) ) {
						$has_live = true;
						break;
					}
				}
			}
			if ( $has_live ) {
				continue;
			}
			$target_tids  = array();
			$primary_tid  = 0;
			foreach ( $cfg['slugs'] as $c_slug ) {
				$t = get_term_by( 'slug', $c_slug, 'product_cat' );
				if ( $t instanceof WP_Term ) {
					$target_tids[] = (int) $t->term_id;
					if ( $c_slug === $cfg['primary'] ) {
						$primary_tid = (int) $t->term_id;
					}
				}
			}
			if ( ! empty( $target_tids ) ) {
				wp_set_object_terms( $pid, $target_tids, 'product_cat', false );
				if ( $primary_tid > 0 ) {
					update_post_meta( $pid, '_yoast_wpseo_primary_product_cat', $primary_tid );
				}
				$purged_ids[]  = $pid;
				$product_ids[] = $pid;
			}
		}
	}

	// 3. HF-04 (Blog ID=13672): Đổi tệp ảnh đại diện sang tên sạch & xóa vĩnh viễn tệp cũ chứa `ngua-rom-say`.
	$post_13672 = get_post( 13672 );
	if ( $post_13672 instanceof WP_Post && 'post' === $post_13672->post_type ) {
		$old_att_id = (int) get_post_thumbnail_id( 13672 );
		if ( $old_att_id <= 0 && get_post( 13671 ) instanceof WP_Post ) {
			$old_att_id = 13671;
		}
		if ( $old_att_id > 0 ) {
			$src_file = (string) get_attached_file( $old_att_id );
			$old_url  = (string) wp_get_attachment_url( $old_att_id );
			if ( false !== stripos( $src_file, 'ngua-rom-say' ) || false !== stripos( $old_url, 'ngua-rom-say' ) ) {
				if ( '' !== $src_file && is_file( $src_file ) && is_readable( $src_file ) ) {
					$clean_basename = 'bi-quyet-chon-quan-ao-tham-mo-hoi-lung-thoang-mat-cho-be.webp';
					$dest_file      = dirname( $src_file ) . DIRECTORY_SEPARATOR . $clean_basename;
					$copied         = is_file( $dest_file ) ? true : @copy( $src_file, $dest_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					if ( $copied && is_file( $dest_file ) ) {
						$clean_title = 'Bí quyết chọn quần áo thấm mồ hôi lưng thoáng mát cho bé NEXXI Kids';
						$clean_alt   = 'Bí quyết chọn quần áo thấm mồ hôi lưng thoáng mát cho bé mùa nắng NEXXI Kids';
						$new_att_id  = wp_insert_attachment(
							array(
								'post_mime_type' => 'image/webp',
								'post_title'     => $clean_title,
								'post_name'      => 'bi-quyet-chon-quan-ao-tham-mo-hoi-lung-thoang-mat-cho-be',
								'post_content'   => '',
								'post_status'    => 'inherit',
							),
							$dest_file,
							13672
						);
						if ( ! is_wp_error( $new_att_id ) && $new_att_id > 0 ) {
							require_once ABSPATH . 'wp-admin/includes/image.php';
							$att_meta = wp_generate_attachment_metadata( $new_att_id, $dest_file );
							if ( is_array( $att_meta ) && ! empty( $att_meta ) ) {
								wp_update_attachment_metadata( $new_att_id, $att_meta );
							}
							update_post_meta( $new_att_id, '_wp_attachment_image_alt', $clean_alt );
							set_post_thumbnail( 13672, $new_att_id );

							$new_url = (string) wp_get_attachment_url( $new_att_id );
							if ( '' !== $new_url ) {
								$content_13672 = (string) $post_13672->post_content;
								$new_content   = $content_13672;
								if ( '' !== $old_url ) {
									$new_content = str_replace( $old_url, $new_url, $new_content );
								}
								$new_content = str_replace(
									array(
										'bi-quyet-lua-quan-ao-tham-mo-hoi-lung-ngua-rom-say',
										'wp-image-' . $old_att_id,
									),
									array(
										'bi-quyet-chon-quan-ao-tham-mo-hoi-lung-thoang-mat-cho-be',
										'wp-image-' . $new_att_id,
									),
									$new_content
								);
								if ( $new_content !== $content_13672 ) {
									wp_update_post(
										array(
											'ID'           => 13672,
											'post_content' => $new_content,
										)
									);
								}
								foreach ( array( '_yoast_wpseo_opengraph-image', '_yoast_wpseo_twitter-image' ) as $ym_url_key ) {
									$cur_ym = (string) get_post_meta( 13672, $ym_url_key, true );
									if ( '' !== $cur_ym && false !== stripos( $cur_ym, 'ngua-rom-say' ) ) {
										update_post_meta( 13672, $ym_url_key, $new_url );
									}
								}
								foreach ( array( '_yoast_wpseo_opengraph-image-id', '_yoast_wpseo_twitter-image-id' ) as $ym_id_key ) {
									if ( (int) get_post_meta( 13672, $ym_id_key, true ) === $old_att_id ) {
										update_post_meta( 13672, $ym_id_key, (string) $new_att_id );
									}
								}
							}

							wp_delete_attachment( $old_att_id, true );
							$purged_ids[] = 13672;
						}
					}
				}
			}
		}
	}

	// 4A. Sản phẩm ID=192 (SKU=2MNTBTIC01): Chuẩn hóa tiêu đề, slug sạch + _wp_old_slug + nội dung/meta/alt ảnh.
	$post_192 = get_post( 192 );
	if ( $post_192 instanceof WP_Post && 'product' === $post_192->post_type ) {
		$old_slug_192  = (string) $post_192->post_name;
		$new_slug_192  = 'ao-so-mi-be-trai-nexxi-ngan-tay-kate-han-in-logo-costume-form-rong';
		$new_title_192 = 'Áo Sơ Mi Bé Trai NEXXI – Sơ Mi Ngắn Tay Kate Hàn Mềm Mát In Logo Costume, Form Rộng Thời Trang';
		$new_cont_192  = nexxi_seo_migration_1210_clean_text_192( (string) $post_192->post_content );
		$new_exc_192   = nexxi_seo_migration_1210_clean_text_192( (string) $post_192->post_excerpt );

		wp_update_post(
			array(
				'ID'           => 192,
				'post_title'   => $new_title_192,
				'post_name'    => $new_slug_192,
				'post_content' => $new_cont_192,
				'post_excerpt' => $new_exc_192,
			)
		);

		$legacy_192_slugs = array_unique(
			array_filter(
				array(
					$old_slug_192,
					'ao-so-mi-be-trai-nexxi-so-mi-ngan-tay-kate-cotton-han-100-in-logo-costume-form-rong-thoi-trang',
				)
			)
		);
		$existing_old_192 = (array) get_post_meta( 192, '_wp_old_slug', false );
		foreach ( $legacy_192_slugs as $oslug ) {
			if ( $oslug !== $new_slug_192 && ! in_array( $oslug, $existing_old_192, true ) ) {
				add_post_meta( 192, '_wp_old_slug', $oslug );
			}
		}

		foreach ( array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_nexxi_seo_title', '_nexxi_seo_desc', '_yoast_wpseo_opengraph-title', '_yoast_wpseo_opengraph-description' ) as $mk ) {
			$mv = (string) get_post_meta( 192, $mk, true );
			if ( '' !== $mv && false !== strpos( $mv, '%' ) ) {
				$cleaned_mv = nexxi_seo_migration_1210_clean_text_192( $mv );
				if ( $cleaned_mv !== $mv ) {
					update_post_meta( 192, $mk, $cleaned_mv );
				}
			}
		}

		$att_ids_192 = array_filter(
			array_unique(
				array_merge(
					array( (int) get_post_thumbnail_id( 192 ) ),
					array_map( 'absint', explode( ',', (string) get_post_meta( 192, '_product_image_gallery', true ) ) )
				)
			)
		);
		foreach ( $att_ids_192 as $aid ) {
			$att = get_post( $aid );
			if ( ! ( $att instanceof WP_Post ) ) {
				continue;
			}
			$atitle = nexxi_seo_migration_1210_clean_text_192( (string) $att->post_title );
			if ( $atitle !== (string) $att->post_title ) {
				wp_update_post( array( 'ID' => $aid, 'post_title' => $atitle ) );
			}
			$aalt = (string) get_post_meta( $aid, '_wp_attachment_image_alt', true );
			if ( '' !== $aalt ) {
				$clean_aalt = nexxi_seo_migration_1210_clean_text_192( $aalt );
				if ( $clean_aalt !== $aalt ) {
					update_post_meta( $aid, '_wp_attachment_image_alt', $clean_aalt );
				}
			}
		}
		$purged_ids[]  = 192;
		$product_ids[] = 192;
	}

	// 4B. Sản phẩm ID=12315 (SKU=2DT2TBIB01): Chuyển draft để rút hoàn toàn khỏi Sitemap/Shop/API/Mix & Match.
	$post_12315 = get_post( 12315 );
	if ( $post_12315 instanceof WP_Post && 'product' === $post_12315->post_type && 'draft' !== $post_12315->post_status ) {
		wp_update_post(
			array(
				'ID'          => 12315,
				'post_status' => 'draft',
			)
		);
		$purged_ids[]  = 12315;
		$product_ids[] = 12315;
	}

	// 4C. Thay sạch khối thẻ sản phẩm ID=12315 trong 3 bài Blog (#14598, #13333 -> ID=167; #13222 -> ID=63).
	$blog_card_swaps = array(
		14598 => nexxi_seo_migration_1210_build_blog_card_167(),
		13333 => nexxi_seo_migration_1210_build_blog_card_167(),
		13222 => nexxi_seo_migration_1210_build_blog_card_63(),
	);
	foreach ( $blog_card_swaps as $bpid => $card_html ) {
		$bpost = get_post( $bpid );
		if ( ! ( $bpost instanceof WP_Post ) || 'post' !== $bpost->post_type ) {
			continue;
		}
		$orig_bc = (string) $bpost->post_content;
		$new_bc  = nexxi_seo_migration_1210_replace_embedded_12315_card( $orig_bc, $card_html );
		if ( $new_bc !== $orig_bc ) {
			wp_update_post(
				array(
					'ID'           => $bpid,
					'post_content' => $new_bc,
				)
			);
			$purged_ids[] = $bpid;
		}
	}

	// 4D. Sản phẩm ID=122 (SKU=2TNTVSBB01): BẢO TOÀN 100% publish, post_title, post_name & SKU — chỉ sửa ảnh 13020/8201 & post_content.
	foreach ( array( 13020, 8201 ) as $att_122_id ) {
		$att_122 = get_post( $att_122_id );
		if ( ! ( $att_122 instanceof WP_Post ) ) {
			continue;
		}
		$t_new = (string) preg_replace( '/barbie/iu', 'Búp Bê', (string) $att_122->post_title );
		if ( $t_new !== (string) $att_122->post_title ) {
			wp_update_post(
				array(
					'ID'         => $att_122_id,
					'post_title' => $t_new,
				)
			);
		}
		$alt_old = (string) get_post_meta( $att_122_id, '_wp_attachment_image_alt', true );
		if ( '' !== $alt_old ) {
			$alt_new = (string) preg_replace( '/barbie/iu', 'Búp Bê', $alt_old );
			if ( $alt_new !== $alt_old ) {
				update_post_meta( $att_122_id, '_wp_attachment_image_alt', $alt_new );
			}
		}
	}
	$post_122 = get_post( 122 );
	if ( $post_122 instanceof WP_Post && 'product' === $post_122->post_type ) {
		$orig_122_c = (string) $post_122->post_content;
		$new_122_c  = nexxi_seo_migration_1210_clean_content_122( $orig_122_c );
		$orig_122_e = (string) $post_122->post_excerpt;
		$new_122_e  = nexxi_seo_migration_1210_clean_content_122( $orig_122_e );
		if ( $new_122_c !== $orig_122_c || $new_122_e !== $orig_122_e ) {
			wp_update_post(
				array(
					'ID'           => 122,
					'post_content' => $new_122_c,
					'post_excerpt' => $new_122_e,
				)
			);
		}
		$purged_ids[]  = 122;
		$product_ids[] = 122;
	}

	// 4E. Sản phẩm ID=12145 (SKU=2PBDHHK01): Làm sạch post_title & post_name của attachment 12179, 12180, 12181.
	$clean_12145_title = 'Đầm polo bé gái NEXXI vải cotton cá sấu mềm mát';
	foreach ( array( 12179, 12180, 12181 ) as $att_12145_id ) {
		$att_obj = get_post( $att_12145_id );
		if ( ! ( $att_obj instanceof WP_Post ) ) {
			continue;
		}
		wp_update_post(
			array(
				'ID'         => $att_12145_id,
				'post_title' => $clean_12145_title,
				'post_name'  => 'dam-polo-be-gai-nexxi-vai-cotton-ca-sau-mem-mat-' . $att_12145_id,
			)
		);
	}
	$purged_ids[]  = 12145;
	$product_ids[] = 12145;

	// 4F. Sản phẩm ID=15287, ID=234 (BẢO TOÀN publish/title/slug/SKU!), ID=77: Sửa cụm so sánh nhất trong nội dung & link danh mục 15287.
	foreach ( array( 15287, 234, 77 ) as $sup_pid ) {
		$spost = get_post( $sup_pid );
		if ( ! ( $spost instanceof WP_Post ) || 'product' !== $spost->post_type ) {
			continue;
		}
		$fix_cat = ( 15287 === $sup_pid );
		$orig_c  = (string) $spost->post_content;
		$new_c   = nexxi_seo_migration_1210_clean_superlatives_content( $orig_c, $fix_cat );
		$orig_e  = (string) $spost->post_excerpt;
		$new_e   = nexxi_seo_migration_1210_clean_superlatives_content( $orig_e, $fix_cat );
		if ( $new_c !== $orig_c || $new_e !== $orig_e ) {
			wp_update_post(
				array(
					'ID'           => $sup_pid,
					'post_content' => $new_c,
					'post_excerpt' => $new_e,
				)
			);
			$purged_ids[]  = $sup_pid;
			$product_ids[] = $sup_pid;
		}
	}

	// 5. Tiền tạo WebP cho Hero Slide #1 (gồm bia-web-noel-2027), ghi mới /llms.txt, reset Yoast indexables, xóa transients & purge LiteSpeed.
	if ( function_exists( 'nexxi_studio_hero_slide_order' ) && function_exists( 'nexxi_studio_hero_slide_url' ) && function_exists( 'nexxi_perf_home_webp_lookup' ) ) {
		foreach ( nexxi_studio_hero_slide_order() as $slot ) {
			$hero_url = nexxi_studio_hero_slide_url( $slot );
			if ( '' !== $hero_url ) {
				nexxi_perf_home_webp_lookup( $hero_url );
				break;
			}
		}
	}

	if ( function_exists( 'nexxi_seo_write_authoritative_llms_txt' ) ) {
		nexxi_seo_write_authoritative_llms_txt();
	}
	if ( function_exists( 'nexxi_seo_reset_yoast_indexables' ) ) {
		nexxi_seo_reset_yoast_indexables();
	}

	if ( function_exists( 'wc_delete_product_transients' ) ) {
		foreach ( array_unique( array_filter( array_map( 'intval', $product_ids ) ) ) as $clean_pid ) {
			wc_delete_product_transients( $clean_pid );
		}
		wc_delete_product_transients( 0 );
	}
	if ( function_exists( 'nexxi_kids_flush_sale_cache' ) ) {
		nexxi_kids_flush_sale_cache();
	}
	foreach ( array_unique( array_filter( array_map( 'intval', $purged_ids ) ) ) as $purge_id ) {
		do_action( 'litespeed_purge_post', $purge_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}
}
add_action( 'init', 'nexxi_seo_run_hotfix_1210_v1', 35 );
