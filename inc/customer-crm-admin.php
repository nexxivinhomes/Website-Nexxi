<?php
/**
 * NEXXI Customer & Order Management Suite (WP Admin CRM).
 *
 * Provides a top-level "Quản lý khách hàng" menu placed directly above "Khuyến mãi shop", with 2 submenus:
 *  1. 👤 Quản lý khách hàng (nexxi-customer-manager):
 *     - Full CRUD (Add, Edit, Delete single/bulk customer accounts)
 *     - Aggregated view: Total Orders, Total Spent, NEXXI Club Join Date, etc.
 *  2. 📦 Quản lý đơn hàng (nexxi-order-manager):
 *     - Order list management with search, status tabs & date filters
 *     - Single-row quick status switching
 *     - Bulk order actions (change status in bulk, export CSV, delete)
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
 * 1. CORE DATA HELPERS: CUSTOMER ORDER STATS
 * ========================================================================== */

/**
 * Calculate total spent & order count for a customer.
 *
 * @param int $user_id WordPress User ID.
 * @return array{order_count:int,completed_count:int,total_spent:float,last_order_date:string,last_order_ts:int}
 */
/**
 * Tính số đơn & tổng chi tiêu cho NHIỀU khách hàng chỉ bằng 1 truy vấn SQL gộp nhóm
 * (trước đây mỗi khách hàng gọi wc_get_orders() riêng và nạp toàn bộ đơn hàng → rất chậm).
 * Hỗ trợ cả bảng đơn hàng HPOS (wc_orders) lẫn kiểu lưu cũ (wp_posts).
 *
 * @param int[] $user_ids Danh sách User ID.
 */
function nexxi_kids_prime_customer_order_stats( array $user_ids ) {
	global $wpdb;
	if ( ! isset( $GLOBALS['nexxi_crm_order_stats'] ) || ! is_array( $GLOBALS['nexxi_crm_order_stats'] ) ) {
		$GLOBALS['nexxi_crm_order_stats'] = array();
	}
	$cache = &$GLOBALS['nexxi_crm_order_stats'];
	$ids   = array();
	foreach ( $user_ids as $uid ) {
		$uid = (int) $uid;
		if ( $uid > 0 && ! isset( $cache[ $uid ] ) ) {
			$ids[ $uid ] = $uid;
		}
	}
	if ( ! $ids ) {
		return;
	}
	foreach ( $ids as $uid ) {
		$cache[ $uid ] = array( 'order_count' => 0, 'completed_count' => 0, 'total_spent' => 0.0, 'last_order_date' => '', 'last_order_ts' => 0 );
	}

	$statuses = "'wc-pending','wc-processing','wc-on-hold','wc-completed'";
	$hpos     = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

	foreach ( array_chunk( array_values( $ids ), 400 ) as $chunk ) {
		if ( $hpos ) {
			$in    = implode( ',', array_map( 'intval', $chunk ) );
			$table = $wpdb->prefix . 'wc_orders';
			$sql   = "SELECT customer_id AS uid, COUNT(*) AS cnt, SUM(total_amount) AS spent, SUM(status = 'wc-completed') AS done, MAX(date_created_gmt) AS last_gmt
				FROM {$table}
				WHERE type = 'shop_order' AND status IN ({$statuses}) AND customer_id IN ({$in})
				GROUP BY customer_id";
		} else {
			$in  = "'" . implode( "','", array_map( 'intval', $chunk ) ) . "'";
			$sql = "SELECT cu.meta_value AS uid, COUNT(*) AS cnt, SUM(CAST(tot.meta_value AS DECIMAL(20,4))) AS spent, SUM(p.post_status = 'wc-completed') AS done, MAX(p.post_date_gmt) AS last_gmt
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} cu ON cu.post_id = p.ID AND cu.meta_key = '_customer_user'
				LEFT JOIN {$wpdb->postmeta} tot ON tot.post_id = p.ID AND tot.meta_key = '_order_total'
				WHERE p.post_type = 'shop_order' AND p.post_status IN ({$statuses}) AND cu.meta_value IN ({$in})
				GROUP BY cu.meta_value";
		}
		$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
		foreach ( (array) $rows as $r ) {
			$uid = (int) $r->uid;
			if ( ! isset( $cache[ $uid ] ) ) {
				continue;
			}
			$last_gmt = (string) $r->last_gmt;
			$has_last = '' !== $last_gmt && '0000-00-00 00:00:00' !== $last_gmt;
			$cache[ $uid ] = array(
				'order_count'     => (int) $r->cnt,
				'completed_count' => (int) $r->done,
				'total_spent'     => (float) $r->spent,
				'last_order_date' => $has_last ? get_date_from_gmt( $last_gmt, 'Y-m-d H:i:s' ) : '',
				'last_order_ts'   => $has_last ? (int) strtotime( $last_gmt . ' UTC' ) : 0,
			);
		}
	}
}

/**
 * Calculate total spent & order count for a customer.
 *
 * @param int $user_id WordPress User ID.
 * @return array{order_count:int,completed_count:int,total_spent:float,last_order_date:string,last_order_ts:int}
 */
function nexxi_kids_get_customer_order_stats( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return array(
			'order_count'     => 0,
			'completed_count' => 0,
			'total_spent'     => 0.0,
			'last_order_date' => '',
			'last_order_ts'   => 0,
		);
	}
	if ( ! isset( $GLOBALS['nexxi_crm_order_stats'][ $user_id ] ) ) {
		nexxi_kids_prime_customer_order_stats( array( $user_id ) );
	}
	$stats = $GLOBALS['nexxi_crm_order_stats'][ $user_id ];

	// Allow manual adjustment / historical spend override if admin set one
	$manual_base_spent = (float) get_user_meta( $user_id, 'nexxi_manual_spent_adjust', true );
	if ( $manual_base_spent > 0 && $stats['total_spent'] < $manual_base_spent ) {
		$stats['total_spent'] = $manual_base_spent;
	}
	return $stats;
}

/* ==========================================================================
 * 2. ADMIN MENU REGISTRATION (PLACED DIRECTLY ABOVE "KHUYẾN MÃI SHOP")
 * ========================================================================== */

function nexxi_kids_customer_crm_admin_menu() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	add_menu_page(
		'Quản lý khách hàng — NEXXI Club',
		'Quản lý khách hàng',
		'manage_woocommerce',
		'nexxi-customer-manager',
		'nexxi_kids_customer_manager_admin_page',
		'dashicons-groups',
		55.85
	);

	add_submenu_page(
		'nexxi-customer-manager',
		'Quản lý khách hàng — NEXXI Club',
		'👤 Quản lý khách hàng',
		'manage_woocommerce',
		'nexxi-customer-manager',
		'nexxi_kids_customer_manager_admin_page'
	);

	add_submenu_page(
		'nexxi-customer-manager',
		'Quản lý đơn hàng — NEXXI',
		'📦 Quản lý đơn hàng',
		'manage_woocommerce',
		'nexxi-order-manager',
		'nexxi_kids_order_manager_admin_page'
	);
}
add_action( 'admin_menu', 'nexxi_kids_customer_crm_admin_menu', 19 );

/**
 * Guarantee "Quản lý khách hàng" (nexxi-customer-manager) always sits immediately above "Khuyến mãi shop" (nexxi-bulk-discount).
 */
add_filter( 'custom_menu_order', '__return_true', 999 );
add_filter(
	'menu_order',
	static function ( $menu_order ) {
		if ( ! is_array( $menu_order ) ) {
			return $menu_order;
		}
		$crm_slug   = 'nexxi-customer-manager';
		$promo_slug = 'nexxi-bulk-discount';
		if ( ! in_array( $crm_slug, $menu_order, true ) || ! in_array( $promo_slug, $menu_order, true ) ) {
			return $menu_order;
		}
		$filtered = array_values(
			array_filter(
				$menu_order,
				static function ( $item ) use ( $crm_slug ) {
					return $item !== $crm_slug;
				}
			)
		);
		$final = array();
		foreach ( $filtered as $item ) {
			if ( $item === $promo_slug ) {
				$final[] = $crm_slug;
			}
			$final[] = $item;
		}
		return $final;
	},
	999
);

/* ==========================================================================
 * 3. SHARED ADMIN NAVIGATION HEADER & STYLES
 * ========================================================================== */

function nexxi_kids_render_crm_top_nav( $active_slug ) {
	$tabs = array(
		'nexxi-customer-manager' => array(
			'label' => '👤 1. Quản lý khách hàng',
			'desc'  => 'Tài khoản khách hàng, Tổng đơn đã đặt, Tổng tiền chi tiêu & Ngày tham gia NEXXI Club',
		),
		'nexxi-order-manager'    => array(
			'label' => '📦 2. Quản lý đơn hàng',
			'desc'  => 'Danh sách đơn hàng, Quản lý trạng thái đơn & Thao tác hàng loạt đơn',
		),
	);
	?>
	<style>
		.nexxi-crm-wrap { max-width: 1460px; margin: 18px 20px 40px 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; }
		.nexxi-crm-nav { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 20px; }
		.nexxi-crm-nav-item { display: flex; flex-direction: column; gap: 3px; padding: 14px 18px; border-radius: 14px; background: #fff; border: 2px solid #e2e8f0; text-decoration: none; color: #0f172a; transition: all .15s ease; box-shadow: 0 2px 6px rgba(15,23,42,.03); }
		.nexxi-crm-nav-item:hover { border-color: #fd6a49; color: #0f172a; transform: translateY(-1px); }
		.nexxi-crm-nav-item.is-active { background: linear-gradient(135deg, #031444 0%, #1e293b 100%); color: #fff; border-color: #031444; box-shadow: 0 8px 20px rgba(3,20,68,.16); }
		.nexxi-crm-nav-item strong { font-size: 15px; font-weight: 800; }
		.nexxi-crm-nav-item span { font-size: 12px; opacity: 0.8; }
		.nexxi-crm-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 20px 22px; margin-bottom: 20px; box-shadow: 0 4px 14px rgba(15,23,42,.04); }
		.nexxi-crm-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; margin-bottom: 20px; }
		.nexxi-crm-kpi { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 16px 18px; display: flex; flex-direction: column; gap: 4px; box-shadow: 0 2px 8px rgba(15,23,42,.03); }
		.nexxi-crm-kpi small { font-size: 12px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: .03em; }
		.nexxi-crm-kpi strong { font-size: 22px; font-weight: 800; color: #031444; }
		.nexxi-crm-kpi span { font-size: 12px; color: #475569; }
		.nexxi-crm-table { width: 100%; border-collapse: collapse; font-size: 13px; }
		.nexxi-crm-table th { background: #f8fafc; color: #031444; font-weight: 800; text-align: left; padding: 11px 12px; border-bottom: 2px solid #e2e8f0; white-space: nowrap; }
		.nexxi-crm-table td { padding: 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
		.nexxi-crm-table tr:hover td { background: #fcfcfd; }
		.nexxi-crm-btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 15px; border-radius: 999px; font-size: 13px; font-weight: 700; border: none; cursor: pointer; text-decoration: none; transition: all .15s; line-height: 1.3; }
		.nexxi-crm-btn--primary { background: #fd6a49; color: #fff !important; }
		.nexxi-crm-btn--primary:hover { background: #e05332; }
		.nexxi-crm-btn--navy { background: #031444; color: #fff !important; }
		.nexxi-crm-btn--navy:hover { background: #1e293b; }
		.nexxi-crm-btn--ghost { background: #f1f5f9; color: #0f172a !important; border: 1px solid #cbd5e1; }
		.nexxi-crm-btn--ghost:hover { background: #e2e8f0; }
		.nexxi-crm-btn--danger { background: #fee2e2; color: #b91c1c !important; border: 1px solid #fecaca; }
		.nexxi-crm-btn--danger:hover { background: #fecaca; }
		.nexxi-crm-input, .nexxi-crm-select { padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 13px; color: #0f172a; background: #fff; min-height: 36px; box-sizing: border-box; }
		.nexxi-crm-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 999px; font-size: 11.5px; font-weight: 800; white-space: nowrap; }
		.nexxi-form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 14px; }
		.nexxi-form-field { display: flex; flex-direction: column; gap: 5px; }
		.nexxi-form-field label { font-size: 12.5px; font-weight: 700; color: #1e293b; }
	</style>
	<div class="nexxi-crm-nav">
		<?php foreach ( $tabs as $slug => $info ) :
			$url = admin_url( 'admin.php?page=' . $slug );
			$act = ( $slug === $active_slug );
			?>
			<a href="<?php echo esc_url( $url ); ?>" class="nexxi-crm-nav-item <?php echo $act ? 'is-active' : ''; ?>">
				<strong><?php echo esc_html( $info['label'] ); ?></strong>
				<span><?php echo esc_html( $info['desc'] ); ?></span>
			</a>
		<?php endforeach; ?>
	</div>
	<?php
}

/* ==========================================================================
 * 4. SUBMENU 1: QUẢN LÝ KHÁCH HÀNG (ADD / EDIT / DELETE / AGGREGATED CRM)
 * ========================================================================== */

function nexxi_kids_handle_customer_manager_post() {
	if ( empty( $_POST['nexxi_crm_customer_action'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	check_admin_referer( 'nexxi_crm_customer_nonce', 'nexxi_crm_nonce' );
	require_once ABSPATH . 'wp-admin/includes/user.php';

	$action = sanitize_key( wp_unslash( $_POST['nexxi_crm_customer_action'] ) );

	// 1. Add or Update Customer Account
	if ( 'save_customer' === $action ) {
		$edit_uid      = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$full_name     = isset( $_POST['full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['full_name'] ) ) : '';
		$email         = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$phone         = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$password      = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$address_1     = isset( $_POST['address_1'] ) ? sanitize_text_field( wp_unslash( $_POST['address_1'] ) ) : '';
		$ward          = isset( $_POST['ward'] ) ? sanitize_text_field( wp_unslash( $_POST['ward'] ) ) : '';
		$city          = isset( $_POST['city'] ) ? sanitize_text_field( wp_unslash( $_POST['city'] ) ) : '';
		$joined_date   = isset( $_POST['club_joined_date'] ) ? sanitize_text_field( wp_unslash( $_POST['club_joined_date'] ) ) : '';
		$spent_adjust  = isset( $_POST['manual_spent_adjust'] ) ? max( 0.0, (float) str_replace( array( '.', ',' ), '', sanitize_text_field( wp_unslash( $_POST['manual_spent_adjust'] ) ) ) ) : 0.0;
		$cust_note     = isset( $_POST['customer_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['customer_note'] ) ) : '';

		if ( '' === $email || ! is_email( $email ) ) {
			add_settings_error( 'nexxi_crm', 'invalid_email', 'Vui lòng nhập địa chỉ Email hợp lệ cho tài khoản khách hàng.', 'error' );
			return;
		}

		if ( $edit_uid > 0 ) {
			// Update existing user
			$u_args = array(
				'ID'           => $edit_uid,
				'user_email'   => $email,
				'first_name'   => $full_name,
				'display_name' => $full_name ? $full_name : $email,
			);
			if ( '' !== trim( $password ) ) {
				$u_args['user_pass'] = trim( $password );
			}
			$res = wp_update_user( $u_args );
			if ( is_wp_error( $res ) ) {
				add_settings_error( 'nexxi_crm', 'update_err', $res->get_error_message(), 'error' );
				return;
			}
			if ( '' !== trim( $password ) ) {
				delete_user_meta( $edit_uid, 'nexxi_auto_created_phone_pass' );
			}
			$target_uid = $edit_uid;
		} else {
			// Create new customer account
			if ( email_exists( $email ) ) {
				add_settings_error( 'nexxi_crm', 'email_exists', 'Email này đã tồn tại trên hệ thống. Vui lòng tìm và sửa tài khoản hiện có.', 'error' );
				return;
			}
			$login = $email;
			if ( username_exists( $login ) ) {
				$login = $email . '_' . strtolower( wp_generate_password( 4, false, false ) );
			}
			$pass_to_use = '' !== trim( $password ) ? trim( $password ) : wp_generate_password( 16, true, false );
			$new_id      = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_email'   => $email,
					'user_pass'    => $pass_to_use,
					'first_name'   => $full_name ? $full_name : $email,
					'display_name' => $full_name ? $full_name : $email,
					'role'         => 'customer',
				)
			);
			if ( is_wp_error( $new_id ) ) {
				add_settings_error( 'nexxi_crm', 'create_err', $new_id->get_error_message(), 'error' );
				return;
			}
			$target_uid = (int) $new_id;
		}

		// Save customer profile & NEXXI Club metadata
		$norm_phone = function_exists( 'nexxi_kids_normalize_phone' ) ? nexxi_kids_normalize_phone( $phone ) : preg_replace( '/\D+/', '', $phone );
		update_user_meta( $target_uid, 'first_name', $full_name );
		update_user_meta( $target_uid, 'billing_first_name', $full_name );
		update_user_meta( $target_uid, 'shipping_first_name', $full_name );
		update_user_meta( $target_uid, 'billing_email', $email );
		update_user_meta( $target_uid, 'billing_phone', $phone );
		update_user_meta( $target_uid, 'shipping_phone', $phone );
		update_user_meta( $target_uid, 'nexxi_phone_normalized', $norm_phone );
		update_user_meta( $target_uid, 'billing_address_1', $address_1 );
		update_user_meta( $target_uid, 'shipping_address_1', $address_1 );
		update_user_meta( $target_uid, 'billing_ward', $ward );
		update_user_meta( $target_uid, 'shipping_ward', $ward );
		update_user_meta( $target_uid, 'billing_city', $city );
		update_user_meta( $target_uid, 'shipping_city', $city );

		if ( '' !== $joined_date ) {
			update_user_meta( $target_uid, 'nexxi_club_joined_date', $joined_date );
		}
		update_user_meta( $target_uid, 'nexxi_manual_spent_adjust', $spent_adjust );
		update_user_meta( $target_uid, 'nexxi_customer_note', $cust_note );

		// Sync default address book entry if address provided
		if ( '' !== $address_1 && function_exists( 'nexxi_kids_get_address_book' ) && function_exists( 'nexxi_kids_save_address_book' ) ) {
			$book = nexxi_kids_get_address_book( $target_uid );
			if ( empty( $book ) ) {
				$book[] = array(
					'id'         => 'addr_' . strtolower( wp_generate_password( 8, false, false ) ),
					'label'      => 'Nhà riêng',
					'recipient'  => $full_name ? $full_name : $email,
					'phone'      => $phone,
					'country'    => 'VN',
					'city'       => $city,
					'ward'       => $ward,
					'address_1'  => $address_1,
					'address_2'  => '',
					'is_default' => true,
				);
				nexxi_kids_save_address_book( $target_uid, $book );
			}
		}

		add_settings_error(
			'nexxi_crm',
			'saved_customer',
			$edit_uid > 0 ? 'Đã cập nhật thông tin tài khoản khách hàng #' . $target_uid . ' thành công!' : 'Đã tạo tài khoản khách hàng mới #' . $target_uid . ' thành công!',
			'updated'
		);
	} elseif ( 'delete_customer' === $action ) {
		$del_uid = isset( $_POST['delete_user_id'] ) ? absint( $_POST['delete_user_id'] ) : 0;
		if ( $del_uid > 0 && $del_uid !== get_current_user_id() && ! user_can( $del_uid, 'manage_options' ) ) {
			wp_delete_user( $del_uid );
			add_settings_error( 'nexxi_crm', 'deleted_customer', 'Đã xóa tài khoản khách hàng #' . $del_uid . '.', 'updated' );
		} else {
			add_settings_error( 'nexxi_crm', 'delete_blocked', 'Không thể xóa tài khoản Quản trị viên (Admin).', 'error' );
		}
	} elseif ( 'bulk_customers' === $action ) {
		$uids      = isset( $_POST['customer_ids'] ) && is_array( $_POST['customer_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['customer_ids'] ) ) : array();
		$bulk_type = isset( $_POST['bulk_customer_op'] ) ? sanitize_key( wp_unslash( $_POST['bulk_customer_op'] ) ) : '';
		$count     = 0;
		foreach ( $uids as $u_id ) {
			if ( $u_id <= 0 ) {
				continue;
			}
			if ( 'delete' === $bulk_type ) {
				if ( $u_id !== get_current_user_id() && ! user_can( $u_id, 'manage_options' ) ) {
					wp_delete_user( $u_id );
					$count++;
				}
			}
		}
		add_settings_error( 'nexxi_crm', 'bulk_done', 'Đã thực hiện thao tác hàng loạt cho ' . $count . ' tài khoản khách hàng!', 'updated' );
	}
}
add_action( 'admin_init', 'nexxi_kids_handle_customer_manager_post' );

function nexxi_kids_customer_manager_admin_page() {
	$search        = isset( $_GET['s_cust'] ) ? sanitize_text_field( wp_unslash( $_GET['s_cust'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$sort_by       = isset( $_GET['sort_by'] ) ? sanitize_key( wp_unslash( $_GET['sort_by'] ) ) : 'joined_desc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$edit_uid      = isset( $_GET['edit_customer'] ) ? absint( $_GET['edit_customer'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$is_new_form   = isset( $_GET['new_customer'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	$all_users = get_users(
		array(
			'orderby' => 'registered',
			'order'   => 'DESC',
			'number'  => 500,
		)
	);

	$rows              = array();
	$kpi_total_members = 0;
	$kpi_total_orders  = 0;
	$kpi_total_spent   = 0.0;

	// 1 truy vấn SQL cho số đơn & chi tiêu của toàn bộ khách hàng trong danh sách.
	nexxi_kids_prime_customer_order_stats( wp_list_pluck( $all_users, 'ID' ) );

	foreach ( $all_users as $u ) {
		$uid       = (int) $u->ID;
		$stats     = nexxi_kids_get_customer_order_stats( $uid );
		$phone     = (string) get_user_meta( $uid, 'billing_phone', true );
		$addr1     = (string) get_user_meta( $uid, 'billing_address_1', true );
		$ward      = (string) get_user_meta( $uid, 'billing_ward', true );
		$city      = (string) get_user_meta( $uid, 'billing_city', true );
		$full_name = trim( $u->first_name . ' ' . $u->last_name );
		if ( '' === $full_name ) {
			$full_name = (string) get_user_meta( $uid, 'billing_first_name', true );
		}
		if ( '' === $full_name ) {
			$full_name = $u->display_name;
		}
		$joined_custom = (string) get_user_meta( $uid, 'nexxi_club_joined_date', true );
		$joined_raw    = $joined_custom ? $joined_custom : $u->user_registered;
		$joined_ts     = $joined_raw ? strtotime( $joined_raw ) : time();
		$cust_note     = (string) get_user_meta( $uid, 'nexxi_customer_note', true );

		$kpi_total_members++;
		$kpi_total_orders += (int) $stats['order_count'];
		$kpi_total_spent  += (float) $stats['total_spent'];

		// Apply filters
		if ( '' !== $search ) {
			$hay = strtolower( $full_name . ' ' . $u->user_email . ' ' . $phone . ' ' . $city );
			if ( false === strpos( $hay, strtolower( $search ) ) ) {
				continue;
			}
		}

		$rows[] = array(
			'user'        => $u,
			'uid'         => $uid,
			'full_name'   => $full_name,
			'email'       => $u->user_email,
			'phone'       => $phone,
			'addr_full'   => implode( ', ', array_filter( array( $addr1, $ward, $city ) ) ),
			'order_count' => (int) $stats['order_count'],
			'total_spent' => (float) $stats['total_spent'],
			'joined_ts'   => $joined_ts,
			'joined_str'  => wp_date( 'd/m/Y', $joined_ts ),
			'note'        => $cust_note,
		);
	}

	// Sort rows
	usort(
		$rows,
		static function ( $a, $b ) use ( $sort_by ) {
			if ( 'spent_desc' === $sort_by ) {
				return $b['total_spent'] <=> $a['total_spent'];
			}
			if ( 'orders_desc' === $sort_by ) {
				return $b['order_count'] <=> $a['order_count'];
			}
			return $b['joined_ts'] <=> $a['joined_ts'];
		}
	);

	$editing_user = $edit_uid > 0 ? get_userdata( $edit_uid ) : null;
	$show_modal   = ( $is_new_form || $editing_user instanceof WP_User );
	?>
	<div class="wrap nexxi-crm-wrap">
		<?php nexxi_kids_render_crm_top_nav( 'nexxi-customer-manager' ); ?>
		<?php settings_errors( 'nexxi_crm' ); ?>

		<!-- KPI Summary Bar -->
		<div class="nexxi-crm-kpis">
			<div class="nexxi-crm-kpi">
				<small>👥 Tổng tài khoản khách hàng</small>
				<strong><?php echo esc_html( number_format_i18n( $kpi_total_members ) ); ?> khách hàng</strong>
				<span>Tự động đồng bộ từ đơn hàng &amp; đăng ký</span>
			</div>
			<div class="nexxi-crm-kpi">
				<small>📦 Tổng đơn hàng đã đặt</small>
				<strong style="color:#fd6a49;"><?php echo esc_html( number_format_i18n( $kpi_total_orders ) ); ?> đơn</strong>
				<span><a href="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-order-manager' ) ); ?>">Quản lý danh sách đơn hàng &rarr;</a></span>
			</div>
			<div class="nexxi-crm-kpi">
				<small>💰 Tổng chi tiêu tích lũy</small>
				<strong style="color:#0b6b2f;"><?php echo esc_html( nexxi_kids_money( $kpi_total_spent ) ); ?></strong>
				<span>Tổng giá trị đơn hàng đã mua</span>
			</div>
		</div>

		<?php
		// Add / Edit Customer Form Card
		if ( $show_modal ) :
			$e_uid    = $editing_user ? (int) $editing_user->ID : 0;
			$e_name   = $editing_user ? trim( $editing_user->first_name . ' ' . $editing_user->last_name ) : '';
			if ( $editing_user && '' === $e_name ) {
				$e_name = (string) get_user_meta( $e_uid, 'billing_first_name', true );
			}
			$e_email  = $editing_user ? $editing_user->user_email : '';
			$e_phone  = $e_uid ? (string) get_user_meta( $e_uid, 'billing_phone', true ) : '';
			$e_addr1  = $e_uid ? (string) get_user_meta( $e_uid, 'billing_address_1', true ) : '';
			$e_ward   = $e_uid ? (string) get_user_meta( $e_uid, 'billing_ward', true ) : '';
			$e_city   = $e_uid ? (string) get_user_meta( $e_uid, 'billing_city', true ) : '';
			$e_joined = $e_uid ? (string) get_user_meta( $e_uid, 'nexxi_club_joined_date', true ) : '';
			if ( '' === $e_joined && $editing_user && $editing_user->user_registered ) {
				$e_joined = gmdate( 'Y-m-d', strtotime( $editing_user->user_registered ) );
			} elseif ( '' === $e_joined ) {
				$e_joined = wp_date( 'Y-m-d' );
			}
			$e_spent  = $e_uid ? (float) get_user_meta( $e_uid, 'nexxi_manual_spent_adjust', true ) : 0.0;
			$e_note   = $e_uid ? (string) get_user_meta( $e_uid, 'nexxi_customer_note', true ) : '';
			?>
			<div class="nexxi-crm-card" style="border:2px solid #fd6a49;background:#fffaf8;">
				<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;padding-bottom:10px;border-bottom:1px dashed #ffdad2;">
					<h2 style="margin:0;font-size:17px;color:#031444;">
						<?php echo $e_uid > 0 ? '✏️ Chỉnh sửa hồ sơ khách hàng #' . (int) $e_uid . ' — ' . esc_html( $e_name ) : '➕ Thêm tài khoản khách hàng mới vào NEXXI Club'; ?>
					</h2>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-customer-manager' ) ); ?>" class="nexxi-crm-btn nexxi-crm-btn--ghost">✕ Đóng form</a>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-customer-manager' ) ); ?>">
					<?php wp_nonce_field( 'nexxi_crm_customer_nonce', 'nexxi_crm_nonce' ); ?>
					<input type="hidden" name="nexxi_crm_customer_action" value="save_customer">
					<input type="hidden" name="customer_id" value="<?php echo (int) $e_uid; ?>">

					<div class="nexxi-form-grid">
						<div class="nexxi-form-field">
							<label>Họ và tên khách hàng (Mẹ/Ba) *</label>
							<input type="text" name="full_name" required class="nexxi-crm-input" value="<?php echo esc_attr( $e_name ); ?>" placeholder="VD: Nguyễn Thị Minh Anh">
						</div>
						<div class="nexxi-form-field">
							<label>Địa chỉ Email (Tên đăng nhập) *</label>
							<input type="email" name="email" required class="nexxi-crm-input" value="<?php echo esc_attr( $e_email ); ?>" placeholder="VD: minhanh@gmail.com">
						</div>
						<div class="nexxi-form-field">
							<label>Số điện thoại *</label>
							<input type="text" name="phone" class="nexxi-crm-input" value="<?php echo esc_attr( $e_phone ); ?>" placeholder="VD: 0942958091">
						</div>
						<div class="nexxi-form-field">
							<label><?php echo $e_uid > 0 ? 'Đặt mật khẩu mới (Để trống nếu giữ nguyên)' : 'Mật khẩu (Để trống = tự tạo mật khẩu ngẫu nhiên bảo mật)'; ?></label>
							<input type="text" name="password" class="nexxi-crm-input" value="" placeholder="<?php echo $e_uid > 0 ? 'Nhập nếu muốn đổi mật khẩu...' : 'Để trống để hệ thống tạo mật khẩu mạnh ngẫu nhiên'; ?>">
						</div>

						<div class="nexxi-form-field">
							<label>📅 Ngày tham gia NEXXI Club</label>
							<input type="date" name="club_joined_date" class="nexxi-crm-input" value="<?php echo esc_attr( $e_joined ); ?>">
						</div>
						<div class="nexxi-form-field">
							<label>💰 Tổng chi tiêu ghi nhận thêm (VNĐ - nếu mua tại cửa hàng)</label>
							<input type="number" name="manual_spent_adjust" min="0" step="any" class="nexxi-crm-input" value="<?php echo esc_attr( (int) $e_spent ); ?>" placeholder="0">
						</div>

						<div class="nexxi-form-field">
							<label>🏠 Địa chỉ nhận hàng (Số nhà, Đường)</label>
							<input type="text" name="address_1" class="nexxi-crm-input" value="<?php echo esc_attr( $e_addr1 ); ?>" placeholder="Số nhà, tên đường...">
						</div>
						<div class="nexxi-form-field">
							<label>📍 Phường / Xã</label>
							<input type="text" name="ward" class="nexxi-crm-input" value="<?php echo esc_attr( $e_ward ); ?>" placeholder="Phường / Xã">
						</div>
						<div class="nexxi-form-field">
							<label>🌆 Tỉnh / Thành phố</label>
							<input type="text" name="city" class="nexxi-crm-input" value="<?php echo esc_attr( $e_city ); ?>" placeholder="Tỉnh / Thành phố">
						</div>
						<div class="nexxi-form-field" style="grid-column: span 2;">
							<label>📝 Ghi chú chăm sóc khách hàng (Giao hàng, size sản phẩm ưu tiên...)</label>
							<input type="text" name="customer_note" class="nexxi-crm-input" value="<?php echo esc_attr( $e_note ); ?>" placeholder="Ghi chú giao hàng hoặc size sản phẩm ưu tiên (VD: Size 6, giao giờ hành chính)...">
						</div>
					</div>

					<div style="margin-top:16px;display:flex;gap:10px;align-items:center;">
						<button type="submit" class="nexxi-crm-btn nexxi-crm-btn--primary">💾 <?php echo $e_uid > 0 ? 'Lưu cập nhật khách hàng' : 'Tạo tài khoản khách hàng'; ?></button>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-customer-manager' ) ); ?>" class="nexxi-crm-btn nexxi-crm-btn--ghost">Hủy</a>
					</div>
				</form>
			</div>
		<?php endif; ?>

		<!-- Filter & Search Bar -->
		<div class="nexxi-crm-card">
			<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:14px;">
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;flex:1;">
					<input type="hidden" name="page" value="nexxi-customer-manager">
					<input type="search" name="s_cust" value="<?php echo esc_attr( $search ); ?>" class="nexxi-crm-input" style="min-width:260px;" placeholder="🔍 Tìm tên khách, SĐT, email, tỉnh/thành phố...">
					<select name="sort_by" class="nexxi-crm-select">
						<option value="joined_desc" <?php selected( $sort_by, 'joined_desc' ); ?>>Sắp xếp: Mới tham gia</option>
						<option value="spent_desc" <?php selected( $sort_by, 'spent_desc' ); ?>>Sắp xếp: Chi tiêu cao nhất</option>
						<option value="orders_desc" <?php selected( $sort_by, 'orders_desc' ); ?>>Sắp xếp: Nhiều đơn nhất</option>
					</select>
					<button type="submit" class="nexxi-crm-btn nexxi-crm-btn--navy">Lọc danh sách</button>
					<?php if ( '' !== $search ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-customer-manager' ) ); ?>" class="nexxi-crm-btn nexxi-crm-btn--ghost">Xóa lọc</a>
					<?php endif; ?>
				</form>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-customer-manager&new_customer=1' ) ); ?>" class="nexxi-crm-btn nexxi-crm-btn--primary">➕ Thêm tài khoản khách hàng</a>
			</div>

			<!-- Bulk Customer Form + Table -->
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-customer-manager' ) ); ?>">
				<?php wp_nonce_field( 'nexxi_crm_customer_nonce', 'nexxi_crm_nonce' ); ?>
				<input type="hidden" name="nexxi_crm_customer_action" value="bulk_customers">

				<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:10px 12px;background:#f8fafc;border-radius:10px;margin-bottom:12px;border:1px solid #e2e8f0;">
					<strong style="font-size:12.5px;color:#031444;">⚡ Thao tác hàng loạt:</strong>
					<select name="bulk_customer_op" class="nexxi-crm-select">
						<option value="">-- Chọn thao tác --</option>
						<option value="delete">🗑️ Xóa các tài khoản đã chọn</option>
					</select>
					<button type="submit" class="nexxi-crm-btn nexxi-crm-btn--ghost" onclick="return confirm('Xác nhận thực hiện thao tác hàng loạt cho các khách hàng đã tích chọn?');">Áp dụng</button>
					<span style="margin-left:auto;font-size:12.5px;color:#64748b;">Hiển thị <strong><?php echo count( $rows ); ?></strong> khách hàng</span>
				</div>

				<div style="overflow-x:auto;">
					<table class="nexxi-crm-table">
						<thead>
							<tr>
								<th style="width:32px;"><input type="checkbox" onclick="document.querySelectorAll('.nx-cust-cb').forEach(c=>c.checked=this.checked)"></th>
								<th>Khách hàng &amp; Liên hệ</th>
								<th>Tổng đơn đã đặt</th>
								<th>Tổng tiền chi tiêu</th>
								<th>Tham gia NEXXI Club</th>
								<th style="text-align:right;">Thao tác</th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $rows ) ) : ?>
								<tr><td colspan="6" style="text-align:center;padding:30px;color:#64748b;">Chưa có khách hàng nào khớp điều kiện lọc.</td></tr>
							<?php else : ?>
								<?php foreach ( $rows as $r ) : ?>
									<tr>
										<td><input type="checkbox" class="nx-cust-cb" name="customer_ids[]" value="<?php echo (int) $r['uid']; ?>"></td>
										<td>
											<div style="font-weight:800;color:#031444;font-size:13.5px;">
												<?php echo esc_html( $r['full_name'] ); ?>
												<span style="color:#94a3b8;font-weight:500;font-size:11.5px;">#<?php echo (int) $r['uid']; ?></span>
											</div>
											<div style="color:#475569;font-size:12px;">
												📧 <?php echo esc_html( $r['email'] ); ?>
												<?php if ( '' !== $r['phone'] ) : ?>
													· 📞 <strong style="color:#fd6a49;"><?php echo esc_html( $r['phone'] ); ?></strong>
												<?php endif; ?>
											</div>
											<?php if ( '' !== $r['addr_full'] ) : ?>
												<div style="color:#64748b;font-size:11.5px;margin-top:2px;">📍 <?php echo esc_html( $r['addr_full'] ); ?></div>
											<?php endif; ?>
											<?php if ( '' !== $r['note'] ) : ?>
												<div style="color:#0369a1;background:#e0f2fe;display:inline-block;padding:1px 7px;border-radius:6px;font-size:11px;margin-top:3px;">📝 <?php echo esc_html( $r['note'] ); ?></div>
											<?php endif; ?>
										</td>
										<td>
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-order-manager&cust_id=' . $r['uid'] ) ); ?>" style="font-weight:800;color:#031444;text-decoration:underline;">
												<?php echo (int) $r['order_count']; ?> đơn hàng
											</a>
										</td>
										<td>
											<strong style="color:#0b6b2f;font-size:13.5px;"><?php echo esc_html( nexxi_kids_money( $r['total_spent'] ) ); ?></strong>
										</td>
										<td>
											<div style="font-weight:700;color:#1e293b;"><?php echo esc_html( $r['joined_str'] ); ?></div>
											<div style="font-size:11px;color:#64748b;">
												<?php
												$days = max( 1, (int) floor( ( time() - $r['joined_ts'] ) / DAY_IN_SECONDS ) );
												echo esc_html( $days . ' ngày đồng hành' );
												?>
											</div>
										</td>
										<td style="text-align:right;white-space:nowrap;">
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-customer-manager&edit_customer=' . $r['uid'] ) ); ?>" class="nexxi-crm-btn nexxi-crm-btn--ghost" style="padding:5px 11px;font-size:12px;">✏️ Sửa</a>
											<?php if ( $r['uid'] !== get_current_user_id() && ! user_can( $r['uid'], 'manage_options' ) ) : ?>
												<button type="button" onclick="if(confirm('Bạn có chắc chắn muốn xóa tài khoản khách hàng <?php echo esc_js( $r['full_name'] ); ?>?')){var f=document.getElementById('nx-single-del-form');f.delete_user_id.value='<?php echo (int) $r['uid']; ?>';f.submit();}" class="nexxi-crm-btn nexxi-crm-btn--danger" style="padding:5px 10px;font-size:12px;">🗑️ Xóa</button>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</form>

			<form id="nx-single-del-form" method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-customer-manager' ) ); ?>" style="display:none;">
				<?php wp_nonce_field( 'nexxi_crm_customer_nonce', 'nexxi_crm_nonce' ); ?>
				<input type="hidden" name="nexxi_crm_customer_action" value="delete_customer">
				<input type="hidden" name="delete_user_id" value="0">
			</form>
		</div>
	</div>
	<?php
}

/* ==========================================================================
 * 5. SUBMENU 2: QUẢN LÝ ĐƠN HÀNG (LIST, STATUS SWITCH, BULK ACTIONS, CSV)
 * ========================================================================== */

/**
 * Neutralize CSV Formula Injection (DDE / Excel formula execution) by prefixing dangerous leading chars with `'`.
 *
 * @param mixed $value Raw CSV cell value.
 * @return string
 */
function nexxi_kids_crm_csv_escape( $value ) {
	$str = (string) $value;
	if ( '' === $str ) {
		return '';
	}
	$first = $str[0];
	$trimmed_first = ltrim( $str, ' ' );
	$check = '' !== $trimmed_first ? $trimmed_first[0] : $first;
	if ( in_array( $first, array( '=', '+', '-', '@', "\t", "\r" ), true ) || in_array( $check, array( '=', '+', '-', '@' ), true ) ) {
		return "'" . $str;
	}
	return $str;
}

/**
 * Append a CRM CSV export audit log entry (autoload=false, max 100 latest entries).
 *
 * @param int                 $row_count Number of exported order rows.
 * @param array<string,mixed> $filters   Non-PII filter metadata.
 * @return void
 */
function nexxi_kids_crm_record_export_audit( $row_count, array $filters = array() ) {
	$user    = wp_get_current_user();
	$ip      = function_exists( 'nexxi_consent_get_client_ip' )
		? nexxi_consent_get_client_ip()
		: ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
	$ip_hash = function_exists( 'nexxi_consent_salted_hash' )
		? nexxi_consent_salted_hash( $ip )
		: hash( 'sha256', wp_salt( 'auth' ) . '|' . $ip );

	$logs = get_option( 'nexxi_crm_export_audit_log', array() );
	$logs = is_array( $logs ) ? $logs : array();

	array_unshift(
		$logs,
		array(
			'user_id'     => $user instanceof WP_User ? (int) $user->ID : 0,
			'user_login'  => $user instanceof WP_User ? (string) $user->user_login : '',
			'exported_at' => gmdate( 'Y-m-d H:i:s' ),
			'ip_hash'     => $ip_hash,
			'row_count'   => (int) $row_count,
			'filters'     => $filters,
		)
	);

	update_option( 'nexxi_crm_export_audit_log', array_slice( $logs, 0, 100 ), false );
}

function nexxi_kids_handle_order_manager_post() {
	if ( empty( $_POST['nexxi_crm_order_action'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	check_admin_referer( 'nexxi_crm_order_nonce', 'nexxi_order_nonce' );

	$action = sanitize_key( wp_unslash( $_POST['nexxi_crm_order_action'] ) );

	// Single order quick status change
	if ( 'single_status' === $action ) {
		$oid    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$status = isset( $_POST['new_status'] ) ? sanitize_key( wp_unslash( $_POST['new_status'] ) ) : '';
		$order  = $oid ? wc_get_order( $oid ) : null;
		if ( $order instanceof WC_Order && '' !== $status ) {
			$clean_st = 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
			$order->update_status( $clean_st, 'Cập nhật nhanh trạng thái từ Quản lý đơn hàng NEXXI.' );
			add_settings_error( 'nexxi_orders', 'single_st_ok', 'Đã chuyển trạng thái đơn hàng #' . $order->get_order_number() . ' sang "' . wc_get_order_status_name( $clean_st ) . '"!', 'updated' );
		}
	} elseif ( 'bulk_orders' === $action ) {
		$oids = isset( $_POST['order_ids'] ) && is_array( $_POST['order_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['order_ids'] ) ) : array();
		$op   = isset( $_POST['bulk_order_op'] ) ? sanitize_key( wp_unslash( $_POST['bulk_order_op'] ) ) : '';

		if ( empty( $oids ) || '' === $op ) {
			add_settings_error( 'nexxi_orders', 'bulk_empty', 'Vui lòng tích chọn ít nhất 1 đơn hàng và chọn thao tác cần thực hiện.', 'error' );
			return;
		}

		if ( 'export_csv' === $op ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				add_settings_error(
					'nexxi_orders',
					'export_forbidden',
					'Chỉ Quản trị viên (Chủ hộ kinh doanh) có quyền manage_options mới được phép xuất tệp CSV danh sách đơn hàng.',
					'error'
				);
				return;
			}

			$export_rows = array();
			foreach ( $oids as $oid ) {
				$ord = wc_get_order( $oid );
				if ( ! $ord instanceof WC_Order ) {
					continue;
				}
				$items_str = array();
				foreach ( $ord->get_items() as $item ) {
					$items_str[] = $item->get_name() . ' x' . $item->get_quantity();
				}
				$addr = implode( ', ', array_filter( array( $ord->get_billing_address_1(), $ord->get_meta( '_billing_ward' ), $ord->get_billing_city() ) ) );
				$export_rows[] = array_map(
					'nexxi_kids_crm_csv_escape',
					array(
						'#' . $ord->get_order_number(),
						$ord->get_date_created() ? $ord->get_date_created()->date_i18n( 'd/m/Y H:i' ) : '',
						trim( $ord->get_billing_first_name() . ' ' . $ord->get_billing_last_name() ),
						$ord->get_billing_phone(),
						$ord->get_billing_email(),
						$addr,
						implode( ' | ', $items_str ),
						(string) (float) $ord->get_total(),
						wc_get_order_status_name( $ord->get_status() ),
						$ord->get_payment_method_title(),
					)
				);
			}

			$audit_filters = array(
				'status'         => isset( $_POST['audit_f_status'] ) ? sanitize_key( wp_unslash( $_POST['audit_f_status'] ) ) : '',
				'date_from'      => isset( $_POST['audit_date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['audit_date_from'] ) ) : '',
				'date_to'        => isset( $_POST['audit_date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['audit_date_to'] ) ) : '',
				'has_search'     => ! empty( $_POST['audit_has_search'] ),
				'selected_count' => count( $oids ),
			);
			nexxi_kids_crm_record_export_audit( count( $export_rows ), $audit_filters );

			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="nexxi-orders-' . wp_date( 'Ymd-His' ) . '.csv"' );
			echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel
			$out = fopen( 'php://output', 'w' );
			fputcsv( $out, array( 'Mã đơn', 'Ngày đặt', 'Khách hàng', 'Số điện thoại', 'Email', 'Địa chỉ giao hàng', 'Sản phẩm', 'Tổng tiền (VNĐ)', 'Trạng thái', 'Thanh toán' ) );
			foreach ( $export_rows as $row ) {
				fputcsv( $out, $row );
			}
			fclose( $out );
			exit;
		}

		$count = 0;
		foreach ( $oids as $oid ) {
			$ord = wc_get_order( $oid );
			if ( ! $ord instanceof WC_Order ) {
				continue;
			}
			if ( 0 === strpos( $op, 'status_' ) ) {
				$new_st = substr( $op, 7 );
				$new_st = 0 === strpos( $new_st, 'wc-' ) ? substr( $new_st, 3 ) : $new_st;
				$ord->update_status( $new_st, 'Thao tác hàng loạt từ Quản lý đơn hàng NEXXI.' );
				$count++;
			} elseif ( 'trash' === $op ) {
				$ord->delete( false );
				$count++;
			}
		}
		add_settings_error( 'nexxi_orders', 'bulk_ok', 'Đã thực hiện thao tác hàng loạt cho ' . $count . ' đơn hàng!', 'updated' );
	}
}
add_action( 'admin_init', 'nexxi_kids_handle_order_manager_post' );

function nexxi_kids_order_manager_admin_page() {
	$statuses   = wc_get_order_statuses();
	$f_status   = isset( $_GET['f_status'] ) ? sanitize_key( wp_unslash( $_GET['f_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$s_order    = isset( $_GET['s_order'] ) ? sanitize_text_field( wp_unslash( $_GET['s_order'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$cust_id    = isset( $_GET['cust_id'] ) ? absint( $_GET['cust_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$date_from  = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$date_to    = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	// Status counts
	$status_counts = array( 'all' => 0 );
	foreach ( array_keys( $statuses ) as $st_key ) {
		$short = 0 === strpos( $st_key, 'wc-' ) ? substr( $st_key, 3 ) : $st_key;
		$cnt   = function_exists( 'wc_orders_count' ) ? (int) wc_orders_count( $short ) : 0;
		$status_counts[ $st_key ] = $cnt;
		$status_counts['all']    += $cnt;
	}

	$q_args = array(
		'limit'   => 150,
		'orderby' => 'date',
		'order'   => 'DESC',
		'type'    => 'shop_order',
	);
	if ( '' !== $f_status && isset( $statuses[ $f_status ] ) ) {
		$q_args['status'] = array( $f_status );
	} else {
		$q_args['status'] = array_keys( $statuses );
	}
	if ( $cust_id > 0 ) {
		$q_args['customer_id'] = $cust_id;
	}
	if ( '' !== $date_from || '' !== $date_to ) {
		$from_str = '' !== $date_from ? $date_from : '2020-01-01';
		$to_str   = '' !== $date_to ? $date_to : wp_date( 'Y-m-d' );
		$q_args['date_created'] = $from_str . '...' . $to_str . ' 23:59:59';
	}

	if ( '' !== $s_order && function_exists( 'wc_order_search' ) ) {
		// Tìm kiếm bằng chỉ mục tìm kiếm của WooCommerce trên TOÀN BỘ đơn hàng (trước đây chỉ lọc trong 150 đơn mới nhất).
		$needle    = ltrim( trim( $s_order ), '#' );
		$found_ids = array_map( 'intval', (array) wc_order_search( $needle ) );
		if ( ctype_digit( $needle ) ) {
			$found_ids[] = (int) $needle;
		}
		$found_ids = array_values( array_unique( array_filter( $found_ids ) ) );
		rsort( $found_ids );
		$orders    = array();
		$from_ts   = '' !== $date_from ? strtotime( $date_from . ' 00:00:00' ) : 0;
		$to_ts     = '' !== $date_to ? strtotime( $date_to . ' 23:59:59' ) : 0;
		foreach ( $found_ids as $oid ) {
			$ord = wc_get_order( $oid );
			if ( ! $ord instanceof WC_Order || 'shop_order' !== $ord->get_type() ) {
				continue;
			}
			if ( ! in_array( 'wc-' . $ord->get_status(), (array) $q_args['status'], true ) ) {
				continue;
			}
			if ( $cust_id > 0 && (int) $ord->get_customer_id() !== $cust_id ) {
				continue;
			}
			$created = $ord->get_date_created();
			$c_ts    = $created ? $created->getOffsetTimestamp() : 0;
			if ( ( $from_ts && $c_ts < $from_ts ) || ( $to_ts && $c_ts > $to_ts ) ) {
				continue;
			}
			$orders[] = $ord;
			if ( count( $orders ) >= 150 ) {
				break;
			}
		}
	} else {
		$orders = function_exists( 'wc_get_orders' ) ? wc_get_orders( $q_args ) : array();
	}

	$badge_colors = array(
		'wc-completed'  => array( '#dcfce7', '#166534' ),
		'wc-processing' => array( '#dbeafe', '#1e40af' ),
		'wc-on-hold'    => array( '#fef3c7', '#92400e' ),
		'wc-pending'    => array( '#ffedd5', '#9a3412' ),
		'wc-cancelled'  => array( '#f1f5f9', '#475569' ),
		'wc-refunded'   => array( '#f3e8ff', '#6b21a8' ),
		'wc-failed'     => array( '#fee2e2', '#991b1b' ),
	);
	?>
	<div class="wrap nexxi-crm-wrap">
		<?php nexxi_kids_render_crm_top_nav( 'nexxi-order-manager' ); ?>
		<?php settings_errors( 'nexxi_orders' ); ?>

		<!-- Status Filter Pills -->
		<div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px;">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-order-manager' ) ); ?>" class="nexxi-crm-btn <?php echo '' === $f_status ? 'nexxi-crm-btn--navy' : 'nexxi-crm-btn--ghost'; ?>">
				Tất cả đơn (<?php echo (int) $status_counts['all']; ?>)
			</a>
			<?php foreach ( $statuses as $st_key => $st_label ) :
				$cnt = isset( $status_counts[ $st_key ] ) ? (int) $status_counts[ $st_key ] : 0;
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-order-manager&f_status=' . $st_key ) ); ?>" class="nexxi-crm-btn <?php echo $f_status === $st_key ? 'nexxi-crm-btn--primary' : 'nexxi-crm-btn--ghost'; ?>">
					<?php echo esc_html( $st_label ); ?> (<?php echo (int) $cnt; ?>)
				</a>
			<?php endforeach; ?>
		</div>

		<div class="nexxi-crm-card">
			<!-- Search & Filter Form -->
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:14px;">
				<input type="hidden" name="page" value="nexxi-order-manager">
				<?php if ( '' !== $f_status ) : ?>
					<input type="hidden" name="f_status" value="<?php echo esc_attr( $f_status ); ?>">
				<?php endif; ?>
				<input type="search" name="s_order" value="<?php echo esc_attr( $s_order ); ?>" class="nexxi-crm-input" style="min-width:250px;" placeholder="🔍 Tìm mã đơn #ID, tên khách, SĐT, email...">
				<label style="font-size:12px;font-weight:700;color:#475569;">Từ ngày:</label>
				<input type="date" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" class="nexxi-crm-input">
				<label style="font-size:12px;font-weight:700;color:#475569;">Đến ngày:</label>
				<input type="date" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" class="nexxi-crm-input">
				<button type="submit" class="nexxi-crm-btn nexxi-crm-btn--navy">Lọc đơn hàng</button>
				<?php if ( '' !== $s_order || '' !== $f_status || $cust_id > 0 || '' !== $date_from || '' !== $date_to ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-order-manager' ) ); ?>" class="nexxi-crm-btn nexxi-crm-btn--ghost">Xóa lọc</a>
				<?php endif; ?>
			</form>

			<!-- Bulk Actions Form + Orders Table -->
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-order-manager' ) ); ?>">
				<?php wp_nonce_field( 'nexxi_crm_order_nonce', 'nexxi_order_nonce' ); ?>
				<input type="hidden" name="nexxi_crm_order_action" value="bulk_orders">
				<input type="hidden" name="audit_f_status" value="<?php echo esc_attr( $f_status ); ?>">
				<input type="hidden" name="audit_date_from" value="<?php echo esc_attr( $date_from ); ?>">
				<input type="hidden" name="audit_date_to" value="<?php echo esc_attr( $date_to ); ?>">
				<input type="hidden" name="audit_has_search" value="<?php echo '' !== $s_order ? '1' : '0'; ?>">

				<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:10px 12px;background:#f8fafc;border-radius:10px;margin-bottom:12px;border:1px solid #e2e8f0;">
					<strong style="font-size:12.5px;color:#031444;">⚡ Thao tác hàng loạt đơn hàng:</strong>
					<select name="bulk_order_op" class="nexxi-crm-select">
						<option value="">-- Chọn thao tác hàng loạt --</option>
						<?php foreach ( $statuses as $st_key => $st_label ) : ?>
							<option value="<?php echo esc_attr( 'status_' . $st_key ); ?>">Đổi trạng thái &rarr; <?php echo esc_html( $st_label ); ?></option>
						<?php endforeach; ?>
						<?php if ( current_user_can( 'manage_options' ) ) : ?>
							<option value="export_csv">📥 Xuất danh sách đơn đã chọn ra file Excel (CSV — chỉ Quản trị viên)</option>
						<?php endif; ?>
						<option value="trash">🗑️ Chuyển các đơn đã chọn vào thùng rác</option>
					</select>
					<button type="submit" class="nexxi-crm-btn nexxi-crm-btn--primary">Áp dụng hàng loạt</button>
					<span style="margin-left:auto;font-size:12.5px;color:#64748b;">Hiển thị <strong><?php echo count( $orders ); ?></strong> đơn hàng</span>
				</div>

				<div style="overflow-x:auto;">
					<table class="nexxi-crm-table">
						<thead>
							<tr>
								<th style="width:32px;"><input type="checkbox" onclick="document.querySelectorAll('.nx-ord-cb').forEach(c=>c.checked=this.checked)"></th>
								<th>Mã đơn &amp; Thời gian</th>
								<th>Khách hàng &amp; Địa chỉ nhận</th>
								<th>Sản phẩm đặt mua</th>
								<th>Tổng thanh toán</th>
								<th>Quản lý trạng thái đơn</th>
								<th style="text-align:right;">Chi tiết</th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $orders ) ) : ?>
								<tr><td colspan="7" style="text-align:center;padding:30px;color:#64748b;">Chưa có đơn hàng nào khớp bộ lọc.</td></tr>
							<?php else : ?>
								<?php foreach ( $orders as $ord ) :
									$oid     = $ord->get_id();
									$st_full = 'wc-' . $ord->get_status();
									$c_pair  = isset( $badge_colors[ $st_full ] ) ? $badge_colors[ $st_full ] : array( '#f1f5f9', '#334155' );
									$c_name  = trim( $ord->get_billing_first_name() . ' ' . $ord->get_billing_last_name() );
									$phone   = $ord->get_billing_phone();
									$addr    = implode( ', ', array_filter( array( $ord->get_billing_address_1(), $ord->get_billing_city() ) ) );
									$combo_sum = (string) $ord->get_meta( '_nexxi_combo_summary' );
									$edit_url  = $ord->get_edit_order_url();
									?>
									<tr>
										<td><input type="checkbox" class="nx-ord-cb" name="order_ids[]" value="<?php echo (int) $oid; ?>"></td>
										<td>
											<a href="<?php echo esc_url( $edit_url ); ?>" style="font-weight:800;font-size:14px;color:#031444;text-decoration:none;">
												#<?php echo esc_html( $ord->get_order_number() ); ?>
											</a>
											<div style="font-size:11.5px;color:#64748b;margin-top:2px;">
												🕒 <?php echo esc_html( $ord->get_date_created() ? $ord->get_date_created()->date_i18n( 'd/m/Y H:i' ) : '' ); ?>
											</div>
											<span class="nexxi-crm-badge" style="background:<?php echo esc_attr( $c_pair[0] ); ?>;color:<?php echo esc_attr( $c_pair[1] ); ?>;margin-top:4px;">
												<?php echo esc_html( wc_get_order_status_name( $ord->get_status() ) ); ?>
											</span>
										</td>
										<td>
											<div style="font-weight:700;color:#031444;">
												<?php echo esc_html( $c_name ? $c_name : 'Khách lẻ' ); ?>
												<?php if ( $phone ) : ?>
													· <strong style="color:#fd6a49;"><?php echo esc_html( $phone ); ?></strong>
												<?php endif; ?>
											</div>
											<?php if ( $addr ) : ?>
												<div style="font-size:11.5px;color:#64748b;max-width:260px;"><?php echo esc_html( $addr ); ?></div>
											<?php endif; ?>
										</td>
										<td>
											<div style="display:flex;flex-direction:column;gap:3px;max-width:300px;">
												<?php foreach ( $ord->get_items() as $item ) : ?>
													<div style="font-size:12px;color:#1e293b;">
														• <?php echo esc_html( $item->get_name() ); ?> <strong>× <?php echo (int) $item->get_quantity(); ?></strong>
													</div>
												<?php endforeach; ?>
												<?php if ( '' !== $combo_sum ) : ?>
													<span style="display:inline-block;background:#fff0ed;color:#ae3115;border:1px solid #ffdad2;font-size:10.5px;font-weight:700;padding:1px 6px;border-radius:4px;align-self:flex-start;">
														🎁 <?php echo esc_html( $combo_sum ); ?>
													</span>
												<?php endif; ?>
											</div>
										</td>
										<td>
											<strong style="font-size:14px;color:#0b6b2f;"><?php echo wp_kses_post( $ord->get_formatted_order_total() ); ?></strong>
											<div style="font-size:11px;color:#64748b;"><?php echo esc_html( $ord->get_payment_method_title() ); ?></div>
										</td>
										<td>
											<div style="display:flex;gap:5px;align-items:center;">
												<select id="nx-st-sel-<?php echo (int) $oid; ?>" class="nexxi-crm-select" style="padding:5px 8px;font-size:12px;">
													<?php foreach ( $statuses as $st_k => $st_lbl ) : ?>
														<option value="<?php echo esc_attr( $st_k ); ?>" <?php selected( $st_full, $st_k ); ?>>
															<?php echo esc_html( $st_lbl ); ?>
														</option>
													<?php endforeach; ?>
												</select>
												<button type="button" onclick="nexxiQuickSwitchOrderStatus(<?php echo (int) $oid; ?>)" class="nexxi-crm-btn nexxi-crm-btn--ghost" style="padding:5px 10px;font-size:12px;">Lưu</button>
											</div>
										</td>
										<td style="text-align:right;white-space:nowrap;">
											<a href="<?php echo esc_url( $edit_url ); ?>" class="nexxi-crm-btn nexxi-crm-btn--navy" style="padding:5px 11px;font-size:12px;">Xem / Sửa đơn</a>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</form>

			<form id="nx-single-order-st-form" method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=nexxi-order-manager' ) ); ?>" style="display:none;">
				<?php wp_nonce_field( 'nexxi_crm_order_nonce', 'nexxi_order_nonce' ); ?>
				<input type="hidden" name="nexxi_crm_order_action" value="single_status">
				<input type="hidden" name="order_id" value="0">
				<input type="hidden" name="new_status" value="">
			</form>
			<script>
			function nexxiQuickSwitchOrderStatus(orderId) {
				var sel = document.getElementById('nx-st-sel-' + orderId);
				var form = document.getElementById('nx-single-order-st-form');
				if (!sel || !form) return;
				form.order_id.value = orderId;
				form.new_status.value = sel.value;
				form.submit();
			}
			</script>
		</div>

		<?php if ( current_user_can( 'manage_options' ) ) :
			$export_logs = get_option( 'nexxi_crm_export_audit_log', array() );
			$export_logs = is_array( $export_logs ) ? array_slice( $export_logs, 0, 10 ) : array();
			?>
			<div class="nexxi-crm-card">
				<h3 style="margin:0 0 8px;font-size:15px;color:#031444;">🔒 Nhật ký xuất CSV đơn hàng (10 lần gần nhất — Chỉ Quản trị viên)</h3>
				<p style="margin:0 0 12px;font-size:12.5px;color:#64748b;">Ghi nhận lịch sử tải dữ liệu đơn hàng theo yêu cầu quản trị an toàn dữ liệu cá nhân (lưu tối đa 100 bản ghi gần nhất, địa chỉ IP được băm muối SHA-256).</p>
				<div style="overflow-x:auto;">
					<table class="nexxi-crm-table">
						<thead>
							<tr>
								<th>Thời điểm (UTC)</th>
								<th>Tài khoản thực hiện</th>
								<th>Số đơn xuất</th>
								<th>Bộ lọc áp dụng</th>
								<th>Mã băm IP (rút gọn)</th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $export_logs ) ) : ?>
								<tr><td colspan="5" style="text-align:center;color:#64748b;padding:16px;">Chưa có lịch sử xuất CSV đơn hàng nào được ghi nhận.</td></tr>
							<?php else : ?>
								<?php foreach ( $export_logs as $log_row ) :
									$f_meta = isset( $log_row['filters'] ) && is_array( $log_row['filters'] ) ? $log_row['filters'] : array();
									$f_parts = array();
									if ( ! empty( $f_meta['status'] ) ) { $f_parts[] = 'Trạng thái: ' . $f_meta['status']; }
									if ( ! empty( $f_meta['date_from'] ) || ! empty( $f_meta['date_to'] ) ) { $f_parts[] = 'Ngày: ' . ( $f_meta['date_from'] ?: '...' ) . ' → ' . ( $f_meta['date_to'] ?: '...' ); }
									if ( ! empty( $f_meta['has_search'] ) ) { $f_parts[] = 'Có từ khóa tìm kiếm'; }
									$f_desc = ! empty( $f_parts ) ? implode( ' | ', $f_parts ) : 'Mặc định';
									?>
									<tr>
										<td><code><?php echo esc_html( (string) ( $log_row['exported_at'] ?? '' ) ); ?></code></td>
										<td><strong><?php echo esc_html( (string) ( $log_row['user_login'] ?? '' ) ); ?></strong> (#<?php echo (int) ( $log_row['user_id'] ?? 0 ); ?>)</td>
										<td><strong><?php echo (int) ( $log_row['row_count'] ?? 0 ); ?></strong> đơn</td>
										<td><?php echo esc_html( $f_desc ); ?></td>
										<td><code><?php echo esc_html( substr( (string) ( $log_row['ip_hash'] ?? '' ), 0, 12 ) ); ?>…</code></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif; ?>
	</div>
	<?php
}
