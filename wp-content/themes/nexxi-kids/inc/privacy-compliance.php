<?php
/**
 * NEXXI Kids Fashion — Privacy Compliance Engine (DSAR Export/Erase + 90-Day Tracking Meta Retention).
 *
 * Implements technical obligations under Vietnam Personal Data Protection Law No. 91/2025/QH15,
 * Decree 356/2025/ND-CP, E-Commerce Law No. 122/2025/QH15, and Accounting Law:
 *  1. WordPress Personal Data Exporters (wp_privacy_personal_data_exporters):
 *     - `nexxi-customer-profile`: Extended NEXXI Club customer usermeta & consent log.
 *     - `nexxi-order-tracking-meta`: Custom tracking/attribution/points order meta (HPOS + legacy compatible).
 *  2. WordPress Personal Data Erasers (wp_privacy_personal_data_erasers):
 *     - `nexxi-customer-profile`: Removes custom customer usermeta while retaining consent proof (Art. 9(3) Law 91/2025).
 *     - `nexxi-order-tracking-meta`: Purges tracking/attribution order meta while preserving statutory invoice records (Art. 14(2) Law 91/2025).
 *  3. Automated 90-Day Retention Cleanup WP-Cron (`nexxi_daily_tracking_meta_cleanup`):
 *     - Daily batch cleanup (max 200 orders/run) removing tracking meta older than 90 days across both HPOS and legacy postmeta
 *       without affecting ad attribution windows (Meta/Google <= 28 days).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exact tracking meta keys stored on orders that are subject to DSAR erasure and 90-day retention cleanup.
 *
 * @return string[]
 */
function nexxi_privacy_tracking_order_meta_keys() {
	return array(
		'_nexxi_client_ip',
		'_nexxi_client_ua',
		'_nexxi_fbp',
		'_nexxi_fbc',
		'_nexxi_fbc_paid',
		'_nexxi_utm',
		'_nexxi_capi_purchase_log',
		'_nexxi_event_source_url',
		'_nexxi_capi_purchase_fbtrace',
	);
}

/**
 * Format scalar/array/object meta values into a human-readable string for WordPress Personal Data Export.
 *
 * @param mixed $value Raw meta value.
 * @return string
 */
function nexxi_privacy_format_export_value( $value ) {
	if ( is_bool( $value ) ) {
		return $value ? 'Có' : 'Không';
	}
	if ( is_array( $value ) || is_object( $value ) ) {
		$encoded = wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		return is_string( $encoded ) ? $encoded : '';
	}
	return trim( (string) $value );
}

/* ==========================================================================
 * 1. WORDPRESS PERSONAL DATA EXPORTERS (DSAR — RIGHT OF ACCESS / PORTABILITY)
 * ========================================================================== */

/**
 * Register NEXXI custom exporters with WordPress Core Privacy Tools.
 *
 * @param array<string,array<string,mixed>> $exporters Registered exporters.
 * @return array<string,array<string,mixed>>
 */
function nexxi_privacy_register_exporters( $exporters ) {
	$exporters['nexxi-customer-profile'] = array(
		'exporter_friendly_name' => 'NEXXI Club — Hồ sơ khách hàng mở rộng',
		'callback'               => 'nexxi_privacy_export_customer_profile',
	);
	$exporters['nexxi-order-tracking-meta'] = array(
		'exporter_friendly_name' => 'NEXXI — Dữ liệu kỹ thuật & phân bổ đơn hàng',
		'callback'               => 'nexxi_privacy_export_order_tracking_meta',
	);
	$exporters['nexxi-server-consent-logs'] = array(
		'exporter_friendly_name' => 'NEXXI — Nhật ký bằng chứng đồng ý trên máy chủ',
		'callback'               => 'nexxi_privacy_export_server_consent_logs',
	);
	$exporters['nexxi-review-consent-logs'] = array(
		'exporter_friendly_name' => 'NEXXI — Nhật ký đồng ý đánh giá sản phẩm',
		'callback'               => 'nexxi_privacy_export_review_consent_logs',
	);
	return $exporters;
}
add_filter( 'wp_privacy_personal_data_exporters', 'nexxi_privacy_register_exporters', 20 );

/**
 * Export extended NEXXI Club usermeta for the requested email address.
 *
 * @param string $email_address Data subject email address.
 * @param int    $page          Pagination page (unused; single user record).
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function nexxi_privacy_export_customer_profile( $email_address, $page = 1 ) {
	$email_address = sanitize_email( (string) $email_address );
	if ( '' === $email_address || ! is_email( $email_address ) ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	$user = get_user_by( 'email', $email_address );
	if ( ! $user instanceof WP_User ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	$meta_labels = array(
		'billing_phone'           => 'Số điện thoại thanh toán',
		'shipping_phone'          => 'Số điện thoại nhận hàng',
		'nexxi_phone_normalized'  => 'Số điện thoại chuẩn hóa',
		'nexxi_address_book'      => 'Sổ địa chỉ nhận hàng NEXXI',
		'nexxi_member_points'     => 'Điểm thành viên NEXXI Club',
		'nexxi_points_history'    => 'Lịch sử tích điểm NEXXI Club',
		'nexxi_email_verified'    => 'Trạng thái xác thực email',
		'nexxi_email_verified_at'  => 'Thời điểm xác thực email',
		'nexxi_reg_consent_log'    => 'Nhật ký đồng ý đăng ký tài khoản',
		'nexxi_cookie_consent_log' => 'Nhật ký tùy chọn Cookie & quyền riêng tư',
		'_nexxi_wishlist'          => 'Danh sách sản phẩm yêu thích',
		'nexxi_customer_note'      => 'Ghi chú chăm sóc khách hàng',
	);

	$data_points = array();
	foreach ( $meta_labels as $meta_key => $label ) {
		$raw = get_user_meta( $user->ID, $meta_key, true );
		if ( '' === $raw || null === $raw || ( is_array( $raw ) && empty( $raw ) ) ) {
			continue;
		}
		$formatted = nexxi_privacy_format_export_value( $raw );
		if ( '' !== $formatted ) {
			$data_points[] = array(
				'name'  => $label,
				'value' => $formatted,
			);
		}
	}

	$export_items = array();
	if ( ! empty( $data_points ) ) {
		$export_items[] = array(
			'group_id'          => 'nexxi-customer-profile',
			'group_label'       => 'NEXXI Club — Hồ sơ thành viên mở rộng',
			'group_description' => 'Thông tin hồ sơ mở rộng, sổ địa chỉ, điểm thành viên và nhật ký đồng ý của tài khoản NEXXI Club.',
			'item_id'           => 'nexxi-user-' . (int) $user->ID,
			'data'              => $data_points,
		);
	}

	return array(
		'data' => $export_items,
		'done' => true,
	);
}

/**
 * Export custom NEXXI tracking & loyalty meta stored on orders matching the email address (HPOS + legacy compatible).
 *
 * @param string $email_address Data subject email address.
 * @param int    $page          1-indexed pagination page.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function nexxi_privacy_export_order_tracking_meta( $email_address, $page = 1 ) {
	$email_address = sanitize_email( (string) $email_address );
	$page          = max( 1, (int) $page );
	$per_page      = 50;

	if ( '' === $email_address || ! is_email( $email_address ) || ! function_exists( 'wc_get_orders' ) ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	$orders = wc_get_orders(
		array(
			'billing_email' => $email_address,
			'limit'         => $per_page,
			'page'          => $page,
			'orderby'       => 'ID',
			'order'         => 'ASC',
		)
	);

	$meta_labels = array(
		'_nexxi_client_ip'            => 'Địa chỉ IP lúc đặt hàng',
		'_nexxi_client_ua'            => 'Trình duyệt / Thiết bị (User-Agent)',
		'_nexxi_fbp'                  => 'Mã định danh phiên quảng cáo (_fbp)',
		'_nexxi_fbc'                  => 'Mã nhấp chuột quảng cáo (_fbc)',
		'_nexxi_utm'                  => 'Thông số nguồn chiến dịch (UTM)',
		'_nexxi_points_earned'        => 'Điểm NEXXI Club tích lũy từ đơn hàng',
		'_nexxi_checkout_consent_log' => 'Nhật ký đồng ý Điều khoản & Chính sách bảo mật khi đặt hàng',
		'_nexxi_consent_marketing'    => 'Trạng thái đồng ý Cookie Quảng cáo & Tiếp thị khi đặt hàng',
		'_nexxi_consent_marketing_at' => 'Thời điểm đồng ý Quảng cáo & Tiếp thị (UTC)',
		'_nexxi_consent_analytics'    => 'Trạng thái đồng ý Cookie Phân tích & Đo lường khi đặt hàng',
		'_nexxi_consent_source'       => 'Nguồn ghi nhận tùy chọn đồng ý trên đơn hàng',
	);

	$export_items = array();
	foreach ( (array) $orders as $order ) {
		if ( ! $order instanceof WC_Order ) {
			continue;
		}
		$data_points = array();
		foreach ( $meta_labels as $meta_key => $label ) {
			$raw = $order->get_meta( $meta_key, true );
			if ( '' === $raw || null === $raw || ( is_array( $raw ) && empty( $raw ) ) ) {
				continue;
			}
			$formatted = nexxi_privacy_format_export_value( $raw );
			if ( '' !== $formatted ) {
				$data_points[] = array(
					'name'  => $label,
					'value' => $formatted,
				);
			}
		}

		if ( ! empty( $data_points ) ) {
			array_unshift(
				$data_points,
				array(
					'name'  => 'Mã đơn hàng',
					'value' => '#' . $order->get_order_number(),
				)
			);
			$export_items[] = array(
				'group_id'          => 'nexxi-order-tracking-meta',
				'group_label'       => 'NEXXI — Dữ liệu kỹ thuật & phân bổ đơn hàng',
				'group_description' => 'Thông số kỹ thuật, phân bổ chiến dịch và điểm thành viên gắn với đơn hàng (tự động xóa sau 90 ngày).',
				'item_id'           => 'nexxi-order-' . (int) $order->get_id(),
				'data'              => $data_points,
			);
		}
	}

	return array(
		'data' => $export_items,
		'done' => count( (array) $orders ) < $per_page,
	);
}

/**
 * Export server-side consent audit log rows from `{$wpdb->prefix}nexxi_consent_logs` for the user's ID.
 *
 * @param string $email_address Data subject email address.
 * @param int    $page          1-indexed pagination page.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function nexxi_privacy_export_server_consent_logs( $email_address, $page = 1 ) {
	$email_address = sanitize_email( (string) $email_address );
	$page          = max( 1, (int) $page );
	$per_page      = 50;

	if ( '' === $email_address || ! is_email( $email_address ) ) {
		return array( 'data' => array(), 'done' => true );
	}
	$user = get_user_by( 'email', $email_address );
	if ( ! $user instanceof WP_User ) {
		return array( 'data' => array(), 'done' => true );
	}

	global $wpdb;
	$table = function_exists( 'nexxi_consent_logs_table_name' )
		? nexxi_consent_logs_table_name()
		: ( $wpdb->prefix . 'nexxi_consent_logs' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		return array( 'data' => array(), 'done' => true );
	}

	$offset = ( $page - 1 ) * $per_page;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, consent_id, action, source, purpose, analytics, marketing, accepted, policy_version, ip_hash, ua_hash, meta_json, created_at
			 FROM {$table}
			 WHERE user_id = %d
			 ORDER BY id ASC
			 LIMIT %d OFFSET %d",
			(int) $user->ID,
			$per_page,
			$offset
		),
		ARRAY_A
	);

	$export_items = array();
	foreach ( (array) $rows as $row ) {
		$data_points = array(
			array( 'name' => 'Mã bản ghi', 'value' => (string) $row['id'] ),
			array( 'name' => 'Mã phiên đồng ý (consent_id)', 'value' => (string) $row['consent_id'] ),
			array( 'name' => 'Hành động', 'value' => (string) $row['action'] ),
			array( 'name' => 'Nguồn biểu mẫu / CMP', 'value' => (string) $row['source'] ),
			array( 'name' => 'Mục đích xử lý', 'value' => (string) $row['purpose'] ),
			array( 'name' => 'Phân tích & Đo lường', 'value' => null === $row['analytics'] ? 'Không áp dụng' : ( '1' === (string) $row['analytics'] ? 'Có' : 'Không' ) ),
			array( 'name' => 'Quảng cáo & Tiếp thị', 'value' => null === $row['marketing'] ? 'Không áp dụng' : ( '1' === (string) $row['marketing'] ? 'Có' : 'Không' ) ),
			array( 'name' => 'Trạng thái chấp thuận', 'value' => '1' === (string) $row['accepted'] ? 'Có' : 'Không' ),
			array( 'name' => 'Phiên bản chính sách', 'value' => (string) $row['policy_version'] ),
			array( 'name' => 'Thời điểm ghi nhận (UTC)', 'value' => (string) $row['created_at'] ),
		);
		if ( ! empty( $row['meta_json'] ) ) {
			$data_points[] = array( 'name' => 'Ngữ cảnh phi-PII', 'value' => (string) $row['meta_json'] );
		}

		$export_items[] = array(
			'group_id'          => 'nexxi-server-consent-logs',
			'group_label'       => 'NEXXI — Nhật ký bằng chứng đồng ý trên máy chủ',
			'group_description' => 'Bản ghi bằng chứng đồng ý lưu trên máy chủ theo Điều 9 Khoản 3 Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15.',
			'item_id'           => 'nexxi-consent-log-' . (int) $row['id'],
			'data'              => $data_points,
		);
	}

	return array(
		'data' => $export_items,
		'done' => count( (array) $rows ) < $per_page,
	);
}

/**
 * Export `_nexxi_review_consent_log` metadata on product reviews matching the email address.
 *
 * @param string $email_address Data subject email address.
 * @param int    $page          1-indexed pagination page.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function nexxi_privacy_export_review_consent_logs( $email_address, $page = 1 ) {
	$email_address = sanitize_email( (string) $email_address );
	$page          = max( 1, (int) $page );
	$per_page      = 50;

	if ( '' === $email_address || ! is_email( $email_address ) ) {
		return array( 'data' => array(), 'done' => true );
	}

	$comments = get_comments(
		array(
			'author_email' => $email_address,
			'number'       => $per_page,
			'paged'        => $page,
			'status'       => 'all',
			'orderby'      => 'comment_ID',
			'order'        => 'ASC',
		)
	);

	$export_items = array();
	foreach ( (array) $comments as $comment ) {
		$log = get_comment_meta( (int) $comment->comment_ID, '_nexxi_review_consent_log', true );
		if ( empty( $log ) ) {
			continue;
		}
		$export_items[] = array(
			'group_id'          => 'nexxi-review-consent-logs',
			'group_label'       => 'NEXXI — Nhật ký đồng ý đánh giá sản phẩm',
			'group_description' => 'Bằng chứng xác nhận đồng ý 18+ và Chính sách bảo mật khi gửi đánh giá sản phẩm.',
			'item_id'           => 'nexxi-review-consent-' . (int) $comment->comment_ID,
			'data'              => array(
				array( 'name' => 'Mã đánh giá (Comment ID)', 'value' => (string) $comment->comment_ID ),
				array( 'name' => 'Mã sản phẩm (Product ID)', 'value' => (string) $comment->comment_post_ID ),
				array( 'name' => 'Nhật ký đồng ý đánh giá', 'value' => nexxi_privacy_format_export_value( $log ) ),
			),
		);
	}

	return array(
		'data' => $export_items,
		'done' => count( (array) $comments ) < $per_page,
	);
}

/* ==========================================================================
 * 2. WORDPRESS PERSONAL DATA ERASERS (DSAR — RIGHT TO ERASURE)
 * ========================================================================== */

/**
 * Register NEXXI custom erasers with WordPress Core Privacy Tools.
 *
 * @param array<string,array<string,mixed>> $erasers Registered erasers.
 * @return array<string,array<string,mixed>>
 */
function nexxi_privacy_register_erasers( $erasers ) {
	$erasers['nexxi-customer-profile'] = array(
		'eraser_friendly_name' => 'NEXXI Club — Xóa hồ sơ khách hàng mở rộng',
		'callback'             => 'nexxi_privacy_erase_customer_profile',
	);
	$erasers['nexxi-order-tracking-meta'] = array(
		'eraser_friendly_name' => 'NEXXI — Xóa dữ liệu kỹ thuật & tracking trên đơn hàng',
		'callback'             => 'nexxi_privacy_erase_order_tracking_meta',
	);
	$erasers['nexxi-server-consent-logs'] = array(
		'eraser_friendly_name' => 'NEXXI — Ẩn danh hóa liên kết nhật ký đồng ý trên máy chủ',
		'callback'             => 'nexxi_privacy_erase_server_consent_logs',
	);
	$erasers['nexxi-review-consent-logs'] = array(
		'eraser_friendly_name' => 'NEXXI — Xử lý nhật ký đồng ý đánh giá sản phẩm',
		'callback'             => 'nexxi_privacy_erase_review_consent_logs',
	);
	return $erasers;
}
add_filter( 'wp_privacy_personal_data_erasers', 'nexxi_privacy_register_erasers', 20 );

/**
 * Erase custom NEXXI customer usermeta while transparently retaining registration consent proof per Law 91/2025.
 *
 * @param string $email_address Data subject email address.
 * @param int    $page          Pagination page.
 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
 */
function nexxi_privacy_erase_customer_profile( $email_address, $page = 1 ) {
	$email_address  = sanitize_email( (string) $email_address );
	$items_removed  = false;
	$items_retained = false;
	$messages       = array();

	if ( '' === $email_address || ! is_email( $email_address ) ) {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	$user = get_user_by( 'email', $email_address );
	if ( ! $user instanceof WP_User ) {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	$erasable_keys = array(
		'nexxi_address_book',
		'nexxi_customer_note',
		'_nexxi_wishlist',
		'nexxi_phone_normalized',
		'nexxi_email_verified',
		'nexxi_email_verified_addr',
		'nexxi_email_verified_at',
		'_nexxi_email_verify_token',
		'_nexxi_email_verify_rate',
		'nexxi_baby_name',
		'nexxi_baby_birthday',
		'nexxi_baby_gender',
	);

	foreach ( $erasable_keys as $meta_key ) {
		if ( metadata_exists( 'user', $user->ID, $meta_key ) ) {
			if ( delete_user_meta( $user->ID, $meta_key ) ) {
				$items_removed = true;
			}
		}
	}

	if ( metadata_exists( 'user', $user->ID, 'nexxi_reg_consent_log' ) ) {
		$items_retained = true;
		$messages[]     = 'Nhật ký đồng ý đăng ký tài khoản (nexxi_reg_consent_log) được lưu giữ để chứng minh sự đồng ý hợp pháp của chủ thể dữ liệu theo Điều 9 Khoản 3 Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15.';
	}

	if ( metadata_exists( 'user', $user->ID, 'nexxi_cookie_consent_log' ) ) {
		$items_retained = true;
		$messages[]     = 'Nhật ký tùy chọn Cookie & quyền riêng tư (nexxi_cookie_consent_log) được lưu giữ để chứng minh sự đồng ý hợp pháp của chủ thể dữ liệu theo Điều 9 Khoản 3 Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15.';
	}

	return array(
		'items_removed'  => $items_removed,
		'items_retained' => $items_retained,
		'messages'       => $messages,
		'done'           => true,
	);
}

/**
 * Erase NEXXI tracking, attribution, and legacy credential meta on orders matching the email address (HPOS + legacy compatible).
 *
 * @param string $email_address Data subject email address.
 * @param int    $page          1-indexed pagination page.
 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
 */
function nexxi_privacy_erase_order_tracking_meta( $email_address, $page = 1 ) {
	$email_address  = sanitize_email( (string) $email_address );
	$page           = max( 1, (int) $page );
	$per_page       = 50;
	$items_removed  = false;
	$items_retained = false;
	$messages       = array();

	if ( '' === $email_address || ! is_email( $email_address ) || ! function_exists( 'wc_get_orders' ) ) {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	$orders = wc_get_orders(
		array(
			'billing_email' => $email_address,
			'limit'         => $per_page,
			'page'          => $page,
			'orderby'       => 'ID',
			'order'         => 'ASC',
		)
	);

	$exact_keys = array_merge(
		nexxi_privacy_tracking_order_meta_keys(),
		array( '_nexxi_created_account_phone' )
	);

	$has_orders            = false;
	$has_checkout_consent  = false;
	foreach ( (array) $orders as $order ) {
		if ( ! $order instanceof WC_Order ) {
			continue;
		}
		$has_orders = true;
		$changed    = false;

		if ( $order->meta_exists( '_nexxi_checkout_consent_log' ) ) {
			$has_checkout_consent = true;
		}

		foreach ( $exact_keys as $meta_key ) {
			if ( $order->meta_exists( $meta_key ) ) {
				$order->delete_meta_data( $meta_key );
				$changed = true;
			}
		}

		// Delete all WooCommerce Order Attribution meta keys (_wc_order_attribution_*).
		foreach ( $order->get_meta_data() as $meta_obj ) {
			$k = isset( $meta_obj->key ) ? (string) $meta_obj->key : '';
			if ( 0 === strpos( $k, '_wc_order_attribution_' ) ) {
				$order->delete_meta_data( $k );
				$changed = true;
			}
		}

		// Also clear WooCommerce default customer IP & User-Agent fields on DSAR erasure.
		$prop_changed = false;
		if ( method_exists( $order, 'get_customer_ip_address' ) && '' !== trim( (string) $order->get_customer_ip_address() ) ) {
			$order->set_customer_ip_address( '' );
			$prop_changed = true;
		}
		if ( method_exists( $order, 'get_customer_user_agent' ) && '' !== trim( (string) $order->get_customer_user_agent() ) ) {
			$order->set_customer_user_agent( '' );
			$prop_changed = true;
		}
		foreach ( array( '_customer_ip_address', '_customer_user_agent' ) as $wc_tech_key ) {
			if ( $order->meta_exists( $wc_tech_key ) ) {
				$order->delete_meta_data( $wc_tech_key );
				$changed = true;
			}
		}

		if ( $prop_changed ) {
			$order->save();
			$items_removed = true;
		} elseif ( $changed ) {
			$order->save_meta_data();
			$items_removed = true;
		}
	}

	if ( $has_orders ) {
		$items_retained = true;
		$messages[]     = 'Đã xóa dữ liệu kỹ thuật và phân bổ quảng cáo trên đơn hàng. Dữ liệu hóa đơn và giá trị giao dịch cơ bản được lưu giữ theo thời hạn bắt buộc của Luật Thương mại điện tử số 122/2025/QH15 và Luật Kế toán (ngoại lệ lưu giữ theo Điều 14 Khoản 2 Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15).';
	}

	if ( $has_checkout_consent ) {
		$items_retained = true;
		$messages[]     = 'Nhật ký đồng ý khi đặt hàng (_nexxi_checkout_consent_log) được lưu giữ để chứng minh sự đồng ý hợp pháp của chủ thể dữ liệu theo Điều 9 Khoản 3 Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15.';
	}

	return array(
		'items_removed'  => $items_removed,
		'items_retained' => $items_retained,
		'messages'       => $messages,
		'done'           => count( (array) $orders ) < $per_page,
	);
}

/**
 * Anonymize `user_id` linkage on `{$wpdb->prefix}nexxi_consent_logs` while preserving
 * non-identifying consent proof rows as required under Art. 9(3) & Art. 14(2) Law 91/2025/QH15.
 *
 * @param string $email_address Data subject email address.
 * @param int    $page          Pagination page.
 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
 */
function nexxi_privacy_erase_server_consent_logs( $email_address, $page = 1 ) {
	$email_address = sanitize_email( (string) $email_address );
	if ( '' === $email_address || ! is_email( $email_address ) ) {
		return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
	$user = get_user_by( 'email', $email_address );
	if ( ! $user instanceof WP_User ) {
		return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}

	global $wpdb;
	$table = function_exists( 'nexxi_consent_logs_table_name' )
		? nexxi_consent_logs_table_name()
		: ( $wpdb->prefix . 'nexxi_consent_logs' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$affected = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET user_id = 0 WHERE user_id = %d",
			(int) $user->ID
		)
	);

	if ( is_numeric( $affected ) && (int) $affected > 0 ) {
		return array(
			'items_removed'  => true,
			'items_retained' => true,
			'messages'       => array(
				'Đã gỡ liên kết mã tài khoản (user_id = 0) trên nhật ký bằng chứng đồng ý tại bảng nexxi_consent_logs. Bản ghi chứng cứ ẩn danh được bảo lưu để chứng minh sự đồng ý hợp pháp theo Điều 9 Khoản 3 và Điều 14 Khoản 2 Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15.',
			),
			'done'           => true,
		);
	}

	return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
}

/**
 * Retain anonymized review consent proof (`_nexxi_review_consent_log`) per Law 91/2025/QH15 Art. 9(3).
 *
 * @param string $email_address Data subject email address.
 * @param int    $page          Pagination page.
 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
 */
function nexxi_privacy_erase_review_consent_logs( $email_address, $page = 1 ) {
	$email_address = sanitize_email( (string) $email_address );
	$page          = max( 1, (int) $page );
	$per_page      = 50;

	if ( '' === $email_address || ! is_email( $email_address ) ) {
		return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}

	$comments = get_comments(
		array(
			'author_email' => $email_address,
			'number'       => $per_page,
			'paged'        => $page,
			'status'       => 'all',
			'orderby'      => 'comment_ID',
			'order'        => 'ASC',
		)
	);

	$retained = false;
	foreach ( (array) $comments as $comment ) {
		if ( metadata_exists( 'comment', (int) $comment->comment_ID, '_nexxi_review_consent_log' ) ) {
			$retained = true;
		}
	}

	$messages = array();
	if ( $retained ) {
		$messages[] = 'Nhật ký đồng ý đánh giá sản phẩm (_nexxi_review_consent_log, chỉ chứa mã băm IP có muối và thời điểm xác nhận) được bảo lưu theo Điều 9 Khoản 3 Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15 (thông tin tác giả đánh giá được ẩn danh theo trình xóa bình luận chuẩn WordPress).';
	}

	return array(
		'items_removed'  => false,
		'items_retained' => $retained,
		'messages'       => $messages,
		'done'           => count( (array) $comments ) < $per_page,
	);
}

/* ==========================================================================
 * 3. WP-CRON: AUTOMATED 90-DAY TRACKING META RETENTION CLEANUP
 * ========================================================================== */

add_action(
	'init',
	static function () {
		if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		if ( ! wp_next_scheduled( 'nexxi_daily_tracking_meta_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nexxi_daily_tracking_meta_cleanup' );
		}
	},
	35
);

/**
 * Daily retention worker: purge tracking & attribution meta on orders older than 90 days
 * (max 200 orders per run; supports both HPOS wc_orders/wc_orders_meta and legacy wp_posts/wp_postmeta).
 */
function nexxi_privacy_run_daily_tracking_meta_cleanup() {
	if ( get_transient( 'nexxi_privacy_tracking_cleanup_lock' ) ) {
		return;
	}
	set_transient( 'nexxi_privacy_tracking_cleanup_lock', '1', 5 * MINUTE_IN_SECONDS );

	global $wpdb;

	$cutoff_gmt   = gmdate( 'Y-m-d H:i:s', time() - ( 90 * DAY_IN_SECONDS ) );
	$batch_limit  = 200;
	$exact_keys   = nexxi_privacy_tracking_order_meta_keys();
	$placeholders = implode( ', ', array_fill( 0, count( $exact_keys ), '%s' ) );
	$attr_like    = $wpdb->esc_like( '_wc_order_attribution_' ) . '%';

	// 1. HPOS tables (wc_orders + wc_orders_meta), if present on this site.
	$hpos_orders = $wpdb->prefix . 'wc_orders';
	$hpos_meta   = $wpdb->prefix . 'wc_orders_meta';
	$has_hpos_o  = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hpos_orders ) ) === $hpos_orders ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$has_hpos_m  = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hpos_meta ) ) === $hpos_meta ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

	if ( $has_hpos_o && $has_hpos_m ) {
		$select_params = array_merge( array( $cutoff_gmt ), $exact_keys, array( $attr_like, $batch_limit ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$hpos_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT o.id
				 FROM {$hpos_orders} o
				 INNER JOIN {$hpos_meta} m ON m.order_id = o.id
				 WHERE o.date_created_gmt IS NOT NULL
				   AND o.date_created_gmt > '0000-00-00 00:00:00'
				   AND o.date_created_gmt < %s
				   AND (m.meta_key IN ({$placeholders}) OR m.meta_key LIKE %s OR m.meta_key IN ('_customer_ip_address', '_customer_user_agent'))
				 ORDER BY o.id ASC
				 LIMIT %d",
				$select_params
			)
		);
		$hpos_ids = array_values( array_filter( array_map( 'absint', (array) $hpos_ids ) ) );
		if ( ! empty( $hpos_ids ) ) {
			$id_sql        = implode( ',', $hpos_ids );
			$delete_params = array_merge( $exact_keys, array( $attr_like ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$hpos_meta}
					 WHERE order_id IN ({$id_sql})
					   AND (meta_key IN ({$placeholders}) OR meta_key LIKE %s OR meta_key IN ('_customer_ip_address', '_customer_user_agent'))",
					$delete_params
				)
			);
		}

		// 1b. HPOS native columns (`ip_address`, `user_agent`) on orders older than 90 days.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$hpos_ip_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id
				 FROM {$hpos_orders}
				 WHERE date_created_gmt IS NOT NULL
				   AND date_created_gmt > '0000-00-00 00:00:00'
				   AND date_created_gmt < %s
				   AND ((ip_address IS NOT NULL AND ip_address <> '') OR (user_agent IS NOT NULL AND user_agent <> ''))
				 ORDER BY id ASC
				 LIMIT %d",
				$cutoff_gmt,
				$batch_limit
			)
		);
		$hpos_ip_ids = array_values( array_filter( array_map( 'absint', (array) $hpos_ip_ids ) ) );
		if ( ! empty( $hpos_ip_ids ) && function_exists( 'wc_get_order' ) ) {
			foreach ( $hpos_ip_ids as $oid ) {
				$order = wc_get_order( $oid );
				if ( ! $order instanceof WC_Order ) {
					continue;
				}
				$needs_save = false;
				if ( '' !== trim( (string) $order->get_customer_ip_address() ) ) {
					$order->set_customer_ip_address( '' );
					$needs_save = true;
				}
				if ( '' !== trim( (string) $order->get_customer_user_agent() ) ) {
					$order->set_customer_user_agent( '' );
					$needs_save = true;
				}
				if ( $needs_save ) {
					$order->save();
				}
			}
		}
	}

	// 2. Legacy postmeta tables (wp_posts + wp_postmeta), including `_customer_ip_address` & `_customer_user_agent`.
	$legacy_select_params = array_merge( array( $cutoff_gmt ), $exact_keys, array( $attr_like, $batch_limit ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$legacy_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT p.ID
			 FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
			 WHERE p.post_type IN ('shop_order', 'shop_order_placehold')
			   AND p.post_date_gmt > '0000-00-00 00:00:00'
			   AND p.post_date_gmt < %s
			   AND (pm.meta_key IN ({$placeholders}) OR pm.meta_key LIKE %s OR pm.meta_key IN ('_customer_ip_address', '_customer_user_agent'))
			 ORDER BY p.ID ASC
			 LIMIT %d",
			$legacy_select_params
		)
	);
	$legacy_ids = array_values( array_filter( array_map( 'absint', (array) $legacy_ids ) ) );
	if ( ! empty( $legacy_ids ) ) {
		$id_sql        = implode( ',', $legacy_ids );
		$delete_params = array_merge( $exact_keys, array( $attr_like ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->postmeta}
				 WHERE post_id IN ({$id_sql})
				   AND (meta_key IN ({$placeholders}) OR meta_key LIKE %s OR meta_key IN ('_customer_ip_address', '_customer_user_agent'))",
				$delete_params
			)
		);
	}

	delete_transient( 'nexxi_privacy_tracking_cleanup_lock' );
}
add_action( 'nexxi_daily_tracking_meta_cleanup', 'nexxi_privacy_run_daily_tracking_meta_cleanup' );
