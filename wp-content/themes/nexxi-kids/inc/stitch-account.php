<?php
/**
 * Account screen (logged-in): the Stitch "Hồ Sơ & Thiết Lập Tài Khoản" layout
 * driven by real WooCommerce data. Every endpoint (orders, view-order, addresses,
 * account details, downloads, payment methods, plugin endpoints) still renders
 * through WooCommerce's own hooks so forms, nonces and redirects keep working.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function nexxi_kids_stitch_account( $html ) {
	if ( ! function_exists( 'WC' ) || ! is_user_logged_in() ) { return $html; }
	$user = wp_get_current_user();
	$endpoint = WC()->query->get_current_endpoint();

	$html = nexxi_dom_set_outer( $html, '<div class="flex flex-col md:flex-row md:items-end justify-between gap-space-md mb-space-lg">', nexxi_kids_account_heading( $user, $endpoint ) );
	$html = nexxi_dom_set_inner( $html, '<aside class="lg:col-span-4', nexxi_kids_account_sidebar( $user ) );
	$html = nexxi_dom_set_inner( $html, '<main class="lg:col-span-8', nexxi_kids_account_content( $user, $endpoint ) );
	return $html;
}

function nexxi_kids_account_name( WP_User $user ) {
	$name = trim( $user->first_name . ' ' . $user->last_name );
	return $name ? $name : $user->display_name;
}

/** Section card header in the Stitch "Mục 01" style. */
function nexxi_kids_account_section_head( $kicker, $title, $action = '' ) {
	return '<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm mb-space-md pb-space-sm bg-surface-container-low/50 -mx-space-lg -mt-space-lg px-space-lg pt-space-lg rounded-t-xl"><div><span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">' . esc_html( $kicker ) . '</span><h3 class="font-title-md text-title-md text-primary font-bold">' . esc_html( $title ) . '</h3></div>' . $action . '</div>';
}

function nexxi_kids_account_heading( WP_User $user, $endpoint ) {
	$title = $endpoint ? WC()->query->get_endpoint_title( $endpoint ) : '';
	$h1 = $endpoint ? ( $title ? $title : 'Tài khoản của mẹ' ) : 'Xin chào, ' . nexxi_kids_account_name( $user ) . '!';
	$sub = $endpoint ? 'Quản lý đơn hàng, sổ địa chỉ và thông tin tài khoản NEXXI Club của mẹ.' : 'Theo dõi đơn hàng, sổ địa chỉ và thiết lập tài khoản của mẹ tại một nơi.';
	$crumb = $endpoint ? '<a class="hover:text-secondary transition-colors" href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">Tài Khoản NEXXI Club</a><span>/</span><span class="text-primary font-bold">' . esc_html( wp_strip_all_tags( $h1 ) ) . '</span>' : '<span class="text-primary font-bold">Tài Khoản NEXXI Club</span>';
	$since = $user->user_registered ? mysql2date( 'm/Y', $user->user_registered ) : '';
	ob_start(); ?>
<div class="flex flex-col md:flex-row md:items-end justify-between gap-space-md mb-space-lg">
<div>
<div class="flex items-center gap-space-xs text-on-surface-variant font-label-sm text-label-sm mb-space-xs"><?php echo $crumb; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
<h1 class="font-headline-lg text-headline-lg text-primary tracking-tight"><?php echo esc_html( wp_strip_all_tags( $h1 ) ); ?></h1>
<p class="font-body-md text-body-md text-on-surface-variant mt-1"><?php echo esc_html( $sub ); ?></p>
</div>
<div class="flex items-center gap-space-sm bg-surface-container-lowest px-space-md py-space-xs rounded-full shadow-sm self-start md:self-auto">
<div class="w-8 h-8 rounded-full bg-secondary-fixed flex items-center justify-center text-secondary"><span class="material-symbols-outlined text-[18px]">verified</span></div>
<div class="flex flex-col"><span class="font-label-sm text-label-sm text-outline uppercase tracking-wider">Thành Viên NEXXI Club</span><span class="font-label-md text-label-md text-primary font-bold"><?php echo $since ? esc_html( 'Đồng hành từ ' . $since ) : 'Chào mừng mẹ'; ?></span></div>
</div>
</div>
	<?php
	return ob_get_clean();
}

function nexxi_kids_account_order_count( $user_id ) {
	return function_exists( 'wc_get_customer_order_count' ) ? (int) wc_get_customer_order_count( $user_id ) : 0;
}

function nexxi_kids_account_wishlist_count( $user_id ) {
	return class_exists( 'Nexxi_Kids_Catalog' ) ? count( Nexxi_Kids_Catalog::wishlist_ids( $user_id ) ) : 0;
}

/* ------------------------------------------------------------------ NEXXI Member Points (Điểm thành viên NEXXI) */

/**
 * Calculate NEXXI member points for an order or amount (default: 10.000₫ = 1 điểm, min 1 điểm).
 *
 * @param WC_Order|float|int $order_or_total Order object or total amount in VND.
 * @return int Points earned.
 */
function nexxi_kids_calculate_order_points( $order_or_total ) {
	$total = ( $order_or_total instanceof WC_Order ) ? (float) $order_or_total->get_total() : (float) $order_or_total;
	if ( $total <= 0 ) {
		return 0;
	}
	$unit = (int) apply_filters( 'nexxi_kids_points_per_unit', 10000 );
	if ( $unit <= 0 ) {
		$unit = 10000;
	}
	return max( 1, (int) floor( $total / $unit ) );
}

/**
 * Award NEXXI member points for an order to the given user ID (idempotent per order).
 *
 * @param WC_Order $order   WooCommerce order.
 * @param int      $user_id Target WordPress user ID.
 * @return int Points awarded for this order.
 */
function nexxi_kids_award_order_points( WC_Order $order, $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : (int) $order->get_customer_id();
	if ( $user_id <= 0 ) {
		return 0;
	}
	if ( 'yes' === (string) $order->get_meta( '_nexxi_points_awarded' ) ) {
		return (int) $order->get_meta( '_nexxi_points_earned' );
	}
	$points = nexxi_kids_calculate_order_points( $order );
	if ( $points <= 0 ) {
		return 0;
	}

	$current = (int) get_user_meta( $user_id, 'nexxi_member_points', true );
	$new_bal = max( 0, $current + $points );
	update_user_meta( $user_id, 'nexxi_member_points', $new_bal );

	$history = get_user_meta( $user_id, 'nexxi_points_history', true );
	$history = is_array( $history ) ? $history : array();
	array_unshift(
		$history,
		array(
			'order_id'     => $order->get_id(),
			'order_number' => $order->get_order_number(),
			'points'       => $points,
			'total'        => (float) $order->get_total(),
			'date'         => current_time( 'mysql' ),
		)
	);
	update_user_meta( $user_id, 'nexxi_points_history', array_slice( $history, 0, 50 ) );

	$order->update_meta_data( '_nexxi_points_earned', $points );
	$order->update_meta_data( '_nexxi_points_awarded', 'yes' );
	$order->update_meta_data( '_nexxi_points_user_id', $user_id );
	$order->save_meta_data();

	$u = get_userdata( $user_id );
	$email_label = $u ? $u->user_email : ( '#' . $user_id );
	$order->add_order_note( sprintf( 'NEXXI Club: Đã cộng +%d điểm thành viên vào tài khoản %s (Tổng điểm: %d).', $points, $email_label, $new_bal ) );

	return $points;
}

/**
 * Get current NEXXI member points for a user (backfills from existing orders if not synced yet).
 *
 * @param int $user_id WordPress user ID.
 * @return int Current points balance.
 */
function nexxi_kids_get_user_points( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return 0;
	}
	if ( '1' !== (string) get_user_meta( $user_id, 'nexxi_points_backfilled', true ) && function_exists( 'wc_get_orders' ) ) {
		update_user_meta( $user_id, 'nexxi_points_backfilled', '1' );
		$orders = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'status'      => array( 'wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed' ),
				'limit'       => 50,
				'orderby'     => 'date',
				'order'       => 'ASC',
			)
		);
		foreach ( $orders as $ord ) {
			if ( $ord instanceof WC_Order && 'yes' !== (string) $ord->get_meta( '_nexxi_points_awarded' ) ) {
				nexxi_kids_award_order_points( $ord, $user_id );
			}
		}
	}
	return max( 0, (int) get_user_meta( $user_id, 'nexxi_member_points', true ) );
}

function nexxi_kids_account_sidebar( WP_User $user ) {
	$orders = nexxi_kids_account_order_count( $user->ID );
	$wishlist = nexxi_kids_account_wishlist_count( $user->ID );
	$points = nexxi_kids_get_user_points( $user->ID );
	$wishlist_url = nexxi_kids_page_url( 'yeu-thich' );
	$icons = array( 'dashboard' => 'dashboard', 'orders' => 'shopping_bag', 'downloads' => 'download', 'edit-address' => 'home_pin', 'payment-methods' => 'credit_card', 'edit-account' => 'manage_accounts' );
	$link_idle = 'flex items-center justify-between px-space-md py-space-sm rounded-lg text-on-surface-variant hover:bg-surface-container-low hover:text-primary transition-colors';
	$link_active = 'flex items-center justify-between px-space-md py-space-sm rounded-lg bg-secondary-fixed text-on-secondary-fixed font-bold shadow-sm';
	$items = '';
	foreach ( wc_get_account_menu_items() as $key => $label ) {
		if ( 'customer-logout' === $key ) { continue; }
		$active = wc_is_current_account_menu_item( $key );
		$icon = isset( $icons[ $key ] ) ? $icons[ $key ] : 'chevron_right';
		$badge = 'orders' === $key && $orders ? '<span class="bg-secondary-fixed text-on-secondary-fixed font-label-sm text-label-sm px-2 py-0.5 rounded-full font-bold">' . (int) $orders . ' đơn</span>' : ( $active ? '<span class="w-2 h-2 rounded-full bg-secondary"></span>' : '<span class="material-symbols-outlined text-[18px] text-outline">chevron_right</span>' );
		$items .= '<a class="' . esc_attr( $active ? $link_active : $link_idle ) . '" href="' . esc_url( wc_get_account_endpoint_url( $key ) ) . '"' . ( $active ? ' aria-current="page"' : '' ) . '><div class="flex items-center gap-space-sm"><span class="material-symbols-outlined text-[20px] ' . ( $active ? 'text-secondary' : 'text-outline' ) . '">' . esc_html( $icon ) . '</span><span class="font-label-md text-label-md">' . esc_html( $label ) . '</span></div>' . $badge . '</a>';
		if ( 'orders' === $key && $wishlist_url ) {
			$items .= '<a class="' . esc_attr( $link_idle ) . '" href="' . esc_url( $wishlist_url ) . '"><div class="flex items-center gap-space-sm"><span class="material-symbols-outlined text-[20px] text-outline">favorite</span><span class="font-label-md text-label-md">Mẫu đồ bé yêu thích</span></div>' . ( $wishlist ? '<span class="bg-secondary-fixed text-on-secondary-fixed font-label-sm text-label-sm px-2 py-0.5 rounded-full font-bold">' . (int) $wishlist . '</span>' : '<span class="material-symbols-outlined text-[18px] text-outline">chevron_right</span>' ) . '</a>';
		}
	}
	ob_start(); ?>
<div class="bg-surface-container-lowest rounded-xl p-space-md shadow-sm flex flex-col items-center text-center relative overflow-hidden">
<div class="absolute -top-12 -right-12 w-28 h-28 bg-secondary-fixed/50 rounded-full blur-xl pointer-events-none"></div>
<div class="relative mb-space-sm"><div class="w-24 h-24 rounded-full bg-surface-container-high p-1 shadow-inner"><div class="w-full h-full rounded-full bg-primary text-on-primary font-headline-md text-headline-md font-bold flex items-center justify-center shadow-sm select-none" aria-label="<?php echo esc_attr( nexxi_kids_account_name( $user ) ); ?>"><?php echo esc_html( function_exists( 'nexxi_perf_avatar_initials' ) ? nexxi_perf_avatar_initials( nexxi_kids_account_name( $user ) ) : 'NX' ); ?></div></div></div>
<h2 class="font-headline-sm text-headline-sm text-primary mb-1"><?php echo esc_html( nexxi_kids_account_name( $user ) ); ?></h2>
<p class="font-body-sm text-body-sm text-on-surface-variant mb-1 break-all"><?php echo esc_html( $user->user_email ); ?></p>
<?php if ( function_exists( 'nexxi_kids_is_email_verified' ) && nexxi_kids_is_email_verified( $user ) ) : ?>
<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full font-label-sm text-label-sm font-bold mb-space-sm" style="background:#dcfce7;color:#166534;"><span class="material-symbols-outlined text-[14px]">verified</span><span>Email đã xác thực</span></span>
<?php else : ?>
<div class="mb-space-sm"></div>
<?php endif; ?>
<div class="w-full grid grid-cols-2 gap-space-xs pt-space-sm mt-space-xs bg-surface-container-low rounded-lg p-space-sm">
<div class="flex flex-col items-center"><span class="font-label-sm text-label-sm text-outline">Đơn hàng</span><span class="font-label-md text-label-md text-primary font-bold"><?php echo (int) $orders; ?> đơn</span></div>
<div class="flex flex-col items-center border-l border-outline-variant/25"><span class="font-label-sm text-label-sm text-outline">Yêu thích</span><span class="font-label-md text-label-md text-primary font-bold" data-nexxi-wishlist-count><?php echo (int) $wishlist; ?></span></div>
</div>
</div>
<nav class="bg-surface-container-lowest rounded-xl p-space-sm shadow-sm flex flex-col gap-1" aria-label="Tài khoản">
<?php echo $items; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<div class="pt-space-xs mt-space-xs"><a class="w-full flex items-center gap-space-sm px-space-md py-space-sm rounded-lg text-error hover:bg-error-container/40 transition-colors text-left font-label-md text-label-md" href="<?php echo esc_url( wc_logout_url() ); ?>"><span class="material-symbols-outlined text-[20px]">logout</span><span>Đăng xuất tài khoản</span></a></div>
</nav>
<?php
	$hotline = nexxi_kids_setting( 'nexxi_kids_hotline' );
	$hours   = nexxi_kids_setting( 'nexxi_kids_hours' );
	$chat    = nexxi_kids_setting( 'nexxi_kids_chat_url' );
?>
<!-- Quick Assistance Box -->
<div class="bg-surface-container-low rounded-xl p-space-md flex flex-col gap-space-xs">
<div class="flex items-center justify-between gap-space-xs">
	<div class="flex items-center gap-space-xs text-primary font-bold font-title-md text-title-md">
		<span class="material-symbols-outlined text-secondary">support_agent</span>
		<span>Chuyên viên tư vấn size</span>
	</div>
	<?php if ( $hours ) : ?>
		<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-secondary-fixed text-on-secondary-fixed font-label-sm text-[11px] font-bold">
			<span class="material-symbols-outlined text-[13px]">schedule</span>
			<?php echo esc_html( $hours ); ?>
		</span>
	<?php endif; ?>
</div>
<p class="font-body-sm text-body-sm text-on-surface-variant">Mẹ băn khoăn về bảng size cho bé hoặc cần hỗ trợ đơn hàng? Đội ngũ NEXXI sẵn sàng tư vấn trong khung giờ <?php echo esc_html( $hours ? $hours : '8h - 17h' ); ?>.</p>
<div class="flex flex-col gap-2 pt-1">
	<?php if ( $hotline ) : ?>
		<a class="inline-flex items-center justify-between px-space-md py-2 rounded-lg bg-surface-container-lowest hover:bg-secondary-fixed/50 text-primary font-label-md text-label-md font-bold transition-colors shadow-sm" href="<?php echo esc_url( nexxi_kids_tel( $hotline ) ); ?>">
			<span class="inline-flex items-center gap-1.5"><span class="material-symbols-outlined text-secondary text-[18px]">call</span><span>Hotline: <?php echo esc_html( $hotline ); ?></span></span>
			<span class="material-symbols-outlined text-[16px] text-secondary">arrow_forward</span>
		</a>
	<?php endif; ?>
	<?php if ( $chat ) : ?>
		<a class="inline-flex items-center justify-between px-space-md py-2 rounded-lg bg-secondary-container hover:bg-secondary text-on-secondary font-label-md text-label-md font-bold transition-colors shadow-sm" href="<?php echo esc_url( $chat ); ?>" target="_blank" rel="noopener">
			<span class="inline-flex items-center gap-1.5"><span class="material-symbols-outlined text-[18px]">forum</span><span>Nhắn tin Zalo tư vấn</span></span>
			<span class="material-symbols-outlined text-[16px]">open_in_new</span>
		</a>
	<?php endif; ?>
</div>
</div>
	<?php
	return ob_get_clean();
}

function nexxi_kids_account_content( WP_User $user, $endpoint ) {
	ob_start();
	echo '<div class="nexxi-account-notices">';
	wc_print_notices();
	echo '</div>';
	if ( ! $endpoint ) {
		echo nexxi_kids_account_dashboard( $user ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	} elseif ( 'edit-address' === $endpoint ) {
		echo nexxi_kids_account_addresses_view( $user ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	} else {
		$title = WC()->query->get_endpoint_title( $endpoint );
		echo '<section class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">' . nexxi_kids_account_section_head( 'NEXXI Club', wp_strip_all_tags( $title ? $title : 'Tài khoản' ) ) . '<div class="woocommerce nexxi-account">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		do_action( 'woocommerce_account_content' );
		echo '</div></section>';
	}
	return ob_get_clean();
}

/* ------------------------------------------------------------------ Vietnam 2025 Administrative Divisions (34 Tỉnh/Thành phố & Phường/Xã mới) */

/**
 * Load the 34 provinces/cities and their wards/communes after Vietnam's 2025 administrative reform.
 *
 * @return array<int,array{name:string,wards:string[]}>
 */
function nexxi_kids_vn_addresses_2025() {
	static $data = null;
	if ( null !== $data ) {
		return $data;
	}
	$file = get_template_directory() . '/assets/stitch/vn-addresses-2025.json';
	if ( is_readable( $file ) ) {
		$raw     = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$decoded = json_decode( (string) $raw, true );
		if ( is_array( $decoded ) && ! empty( $decoded ) ) {
			$data = $decoded;
			return $data;
		}
	}
	$data = array();
	return $data;
}

/**
 * Options array for the Province / City (Tỉnh / Thành phố) dropdown select.
 *
 * @param string $current_val Optional current value to preserve if legacy.
 * @return array<string,string>
 */
function nexxi_kids_vn_provinces_options( $current_val = '' ) {
	$opts = array( '' => '-- Chọn Tỉnh / Thành phố --' );
	foreach ( nexxi_kids_vn_addresses_2025() as $prov ) {
		if ( ! empty( $prov['name'] ) ) {
			$name          = (string) $prov['name'];
			$opts[ $name ] = $name;
		}
	}
	$current_val = trim( (string) $current_val );
	if ( '' !== $current_val && ! isset( $opts[ $current_val ] ) ) {
		$opts[ $current_val ] = $current_val;
	}
	return $opts;
}

/**
 * Options array for the Ward / Commune (Phường / Xã) dropdown select.
 * Strictly requires a Province/City (Tỉnh / Thành phố) to be selected first.
 *
 * @param string $city_val Current province/city value.
 * @param string $ward_val Current ward value.
 * @return array<string,string>
 */
function nexxi_kids_vn_wards_options( $city_val = '', $ward_val = '' ) {
	$city_val = trim( (string) $city_val );
	$ward_val = trim( (string) $ward_val );

	if ( '' === $city_val && ! empty( $_POST['billing_city'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$city_val = sanitize_text_field( wp_unslash( $_POST['billing_city'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}
	if ( '' === $ward_val && ! empty( $_POST['billing_ward'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ward_val = sanitize_text_field( wp_unslash( $_POST['billing_ward'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	if ( '' === $city_val ) {
		$opts = array( '' => '-- Vui lòng chọn Tỉnh / Thành phố trước --' );
		if ( '' !== $ward_val ) {
			$opts[ $ward_val ] = $ward_val;
		}
		return $opts;
	}

	$opts = array( '' => '-- Chọn Phường / Xã --' );
	foreach ( nexxi_kids_vn_addresses_2025() as $prov ) {
		if ( empty( $prov['name'] ) || empty( $prov['wards'] ) || ! is_array( $prov['wards'] ) ) {
			continue;
		}
		if ( 0 === strcasecmp( (string) $prov['name'], $city_val ) ) {
			foreach ( $prov['wards'] as $w ) {
				$w          = (string) $w;
				$opts[ $w ] = $w;
			}
			break;
		}
	}

	if ( '' !== $ward_val && ! isset( $opts[ $ward_val ] ) ) {
		$opts[ $ward_val ] = $ward_val;
	}
	if ( ! empty( $_POST['shipping_ward'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$sw          = sanitize_text_field( wp_unslash( $_POST['shipping_ward'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$opts[ $sw ] = $sw;
	}
	return $opts;
}

/* ------------------------------------------------------------------ Multi-Address Book (Unified "Địa chỉ") */

/** Icon name for an address label. */
function nexxi_kids_address_icon( $label ) {
	$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $label ) : strtolower( (string) $label );
	if ( false !== strpos( $lower, 'cơ quan' ) || false !== strpos( $lower, 'văn phòng' ) || false !== strpos( $lower, 'công ty' ) ) {
		return 'apartment';
	}
	if ( false !== strpos( $lower, 'ông bà' ) || false !== strpos( $lower, 'quê' ) ) {
		return 'holiday_village';
	}
	return 'home';
}

/** Retrieve saved address book for a user; migrates existing WC billing/shipping address if empty. */
function nexxi_kids_get_address_book( $user_id ) {
	$user_id = (int) $user_id;
	if ( ! $user_id ) {
		return array();
	}
	$book = get_user_meta( $user_id, 'nexxi_address_book', true );
	if ( is_array( $book ) && ! empty( $book ) ) {
		return array_values( $book );
	}
	// Migrate existing WooCommerce address if present.
	$migrated = array();
	$customer = new WC_Customer( $user_id );
	$ship_addr = trim( $customer->get_shipping_address_1() );
	$bill_addr = trim( $customer->get_billing_address_1() );
	$ship_ward = trim( (string) get_user_meta( $user_id, 'shipping_ward', true ) );
	$bill_ward = trim( (string) get_user_meta( $user_id, 'billing_ward', true ) );

	if ( '' !== $ship_addr ) {
		$name = trim( $customer->get_shipping_first_name() . ' ' . $customer->get_shipping_last_name() );
		$phone = method_exists( $customer, 'get_shipping_phone' ) ? $customer->get_shipping_phone() : '';
		$migrated[] = array(
			'id'         => 'addr_' . substr( md5( 'shipping_' . $user_id ), 0, 8 ),
			'label'      => 'Nhà riêng',
			'recipient'  => $name ? $name : trim( $customer->get_billing_first_name() . ' ' . $customer->get_billing_last_name() ),
			'phone'      => $phone ? $phone : $customer->get_billing_phone(),
			'country'    => $customer->get_shipping_country() ? $customer->get_shipping_country() : 'VN',
			'city'       => $customer->get_shipping_city(),
			'ward'       => $ship_ward ? $ship_ward : $bill_ward,
			'address_1'  => $ship_addr,
			'address_2'  => '',
			'is_default' => true,
		);
	}
	if ( '' !== $bill_addr && $bill_addr !== $ship_addr ) {
		$name = trim( $customer->get_billing_first_name() . ' ' . $customer->get_billing_last_name() );
		$migrated[] = array(
			'id'         => 'addr_' . substr( md5( 'billing_' . $user_id ), 0, 8 ),
			'label'      => empty( $migrated ) ? 'Nhà riêng' : 'Địa chỉ khác',
			'recipient'  => $name,
			'phone'      => $customer->get_billing_phone(),
			'country'    => $customer->get_billing_country() ? $customer->get_billing_country() : 'VN',
			'city'       => $customer->get_billing_city(),
			'ward'       => $bill_ward,
			'address_1'  => $bill_addr,
			'address_2'  => '',
			'is_default' => empty( $migrated ),
		);
	}
	if ( $migrated ) {
		update_user_meta( $user_id, 'nexxi_address_book', $migrated );
	}
	return $migrated;
}

/** Sync the selected/default address into WooCommerce's billing_* and shipping_* user meta. */
function nexxi_kids_sync_wc_address( $user_id, array $addr ) {
	$user_id = (int) $user_id;
	if ( ! $user_id ) {
		return;
	}
	$user = get_userdata( $user_id );
	$recipient = trim( isset( $addr['recipient'] ) ? (string) $addr['recipient'] : '' );
	$phone     = trim( isset( $addr['phone'] ) ? (string) $addr['phone'] : '' );
	$country   = ! empty( $addr['country'] ) ? (string) $addr['country'] : 'VN';
	$city      = trim( isset( $addr['city'] ) ? (string) $addr['city'] : '' );
	$ward      = trim( isset( $addr['ward'] ) ? (string) $addr['ward'] : '' );
	$address_1 = trim( isset( $addr['address_1'] ) ? (string) $addr['address_1'] : '' );
	$email     = $user ? $user->user_email : '';

	foreach ( array( 'billing', 'shipping' ) as $prefix ) {
		update_user_meta( $user_id, "{$prefix}_first_name", $recipient );
		update_user_meta( $user_id, "{$prefix}_last_name", '' );
		update_user_meta( $user_id, "{$prefix}_phone", $phone );
		update_user_meta( $user_id, "{$prefix}_country", $country );
		update_user_meta( $user_id, "{$prefix}_city", $city );
		update_user_meta( $user_id, "{$prefix}_ward", $ward );
		update_user_meta( $user_id, "{$prefix}_address_1", $address_1 );
		update_user_meta( $user_id, "{$prefix}_address_2", '' );
		update_user_meta( $user_id, "{$prefix}_postcode", '' );
	}
	if ( $email && ! get_user_meta( $user_id, 'billing_email', true ) ) {
		update_user_meta( $user_id, 'billing_email', $email );
	}
}

/** Save the address book and sync the default entry with WooCommerce. */
function nexxi_kids_save_address_book( $user_id, array $book ) {
	$book = array_values( $book );
	if ( $book ) {
		$has_default = false;
		foreach ( $book as $item ) {
			if ( ! empty( $item['is_default'] ) ) {
				$has_default = true;
				break;
			}
		}
		if ( ! $has_default ) {
			$book[0]['is_default'] = true;
		}
		foreach ( $book as $item ) {
			if ( ! empty( $item['is_default'] ) ) {
				nexxi_kids_sync_wc_address( $user_id, $item );
				break;
			}
		}
	}
	update_user_meta( (int) $user_id, 'nexxi_address_book', $book );
}

/** Handle POST actions for adding, editing, deleting, or selecting a saved shipping address. */
function nexxi_kids_handle_address_book_actions() {
	if ( ! is_user_logged_in() || empty( $_POST['nexxi_addr_action'] ) ) {
		return;
	}
	if ( ! isset( $_POST['nexxi_addr_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nexxi_addr_nonce'] ) ), 'nexxi_addr_book' ) ) {
		return;
	}
	$uid    = get_current_user_id();
	$action = sanitize_key( wp_unslash( $_POST['nexxi_addr_action'] ) );
	$book   = nexxi_kids_get_address_book( $uid );
	$redirect = ! empty( $_POST['nexxi_addr_redirect'] ) ? esc_url_raw( wp_unslash( $_POST['nexxi_addr_redirect'] ) ) : wc_get_account_endpoint_url( 'edit-address' );

	if ( 'save' === $action ) {
		$id        = ! empty( $_POST['addr_id'] ) ? sanitize_key( wp_unslash( $_POST['addr_id'] ) ) : '';
		$label     = ! empty( $_POST['addr_label'] ) ? sanitize_text_field( wp_unslash( $_POST['addr_label'] ) ) : 'Nhà riêng';
		$recipient = ! empty( $_POST['addr_recipient'] ) ? sanitize_text_field( wp_unslash( $_POST['addr_recipient'] ) ) : '';
		$phone     = ! empty( $_POST['addr_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['addr_phone'] ) ) : '';
		$country   = ! empty( $_POST['addr_country'] ) ? sanitize_text_field( wp_unslash( $_POST['addr_country'] ) ) : 'VN';
		$city      = ! empty( $_POST['addr_city'] ) ? sanitize_text_field( wp_unslash( $_POST['addr_city'] ) ) : '';
		$ward      = ! empty( $_POST['addr_ward'] ) ? sanitize_text_field( wp_unslash( $_POST['addr_ward'] ) ) : '';
		$address_1 = ! empty( $_POST['addr_address_1'] ) ? sanitize_text_field( wp_unslash( $_POST['addr_address_1'] ) ) : '';
		$make_def  = ! empty( $_POST['addr_is_default'] ) || empty( $book );

		if ( '' === $recipient || '' === $phone || '' === $city || '' === $ward || '' === $address_1 ) {
			wc_add_notice( 'Vui lòng điền đầy đủ Họ tên người nhận, Số điện thoại, Địa chỉ, Phường/Xã và Tỉnh/Thành phố.', 'error' );
			return;
		}

		if ( $make_def ) {
			foreach ( $book as &$b ) {
				$b['is_default'] = false;
			}
			unset( $b );
		}

		$entry = array(
			'id'         => $id ? $id : 'addr_' . strtolower( wp_generate_password( 8, false, false ) ),
			'label'      => $label ? $label : 'Nhà riêng',
			'recipient'  => $recipient,
			'phone'      => $phone,
			'country'    => $country ? $country : 'VN',
			'city'       => $city,
			'ward'       => $ward,
			'address_1'  => $address_1,
			'address_2'  => '',
			'is_default' => (bool) $make_def,
		);

		$updated = false;
		foreach ( $book as $idx => $item ) {
			if ( isset( $item['id'] ) && $item['id'] === $entry['id'] ) {
				$book[ $idx ] = $entry;
				$updated      = true;
				break;
			}
		}
		if ( ! $updated ) {
			$book[] = $entry;
		}
		nexxi_kids_save_address_book( $uid, $book );
		wc_add_notice( 'Đã lưu địa chỉ nhận hàng thành công!', 'success' );
		wp_safe_redirect( remove_query_arg( array( 'nexxi_addr_edit' ), $redirect ) );
		exit;
	}

	if ( 'set_default' === $action && ! empty( $_POST['addr_id'] ) ) {
		$target = sanitize_key( wp_unslash( $_POST['addr_id'] ) );
		foreach ( $book as &$b ) {
			$b['is_default'] = ( isset( $b['id'] ) && $b['id'] === $target );
		}
		unset( $b );
		nexxi_kids_save_address_book( $uid, $book );
		wc_add_notice( 'Đã chọn làm địa chỉ giao hàng mặc định!', 'success' );
		wp_safe_redirect( $redirect );
		exit;
	}

	if ( 'delete' === $action && ! empty( $_POST['addr_id'] ) ) {
		$target = sanitize_key( wp_unslash( $_POST['addr_id'] ) );
		$book   = array_values( array_filter( $book, static function ( $b ) use ( $target ) {
			return ! isset( $b['id'] ) || $b['id'] !== $target;
		} ) );
		nexxi_kids_save_address_book( $uid, $book );
		wc_add_notice( 'Đã xóa địa chỉ khỏi sổ địa chỉ.', 'success' );
		wp_safe_redirect( $redirect );
		exit;
	}
}
add_action( 'template_redirect', 'nexxi_kids_handle_address_book_actions', 5 );

/** Format a single address entry as a readable 1-2 line string. */
function nexxi_kids_format_address_entry( array $addr ) {
	$parts = array_filter( array(
		isset( $addr['address_1'] ) ? trim( $addr['address_1'] ) : '',
		isset( $addr['ward'] ) ? trim( $addr['ward'] ) : '',
		isset( $addr['city'] ) ? trim( $addr['city'] ) : '',
	) );
	return implode( ', ', $parts );
}

/** Render the grid of saved address cards (reused in /tai-khoan/edit-address/ and Dashboard Mục 03). */
function nexxi_kids_render_address_cards( array $book, $base_url ) {
	if ( empty( $book ) ) {
		$add_url = add_query_arg( 'nexxi_addr_edit', 'new', $base_url );
		ob_start(); ?>
<div class="bg-surface-container-low rounded-xl p-space-lg text-center flex flex-col items-center gap-space-sm">
<div class="w-12 h-12 rounded-full bg-secondary-fixed text-secondary flex items-center justify-center"><span class="material-symbols-outlined text-[26px]">add_location_alt</span></div>
<h4 class="font-title-md text-title-md text-primary font-bold">Mẹ chưa lưu địa chỉ nhận hàng nào</h4>
<p class="font-body-md text-body-md text-on-surface-variant max-w-md">Lưu sẵn một hoặc nhiều địa chỉ (Nhà riêng, Cơ quan, Nhà ông bà...) để chọn nhanh chỉ với 1 chạm khi đặt đồ cho bé.</p>
<a class="inline-flex items-center gap-1.5 bg-secondary text-on-secondary px-space-lg py-2.5 rounded-full font-label-md text-label-md font-bold hover:bg-secondary-container transition-all shadow-md mt-1" href="<?php echo esc_url( $add_url ); ?>">
<span class="material-symbols-outlined text-[18px]">add</span>
<span>Thêm địa chỉ đầu tiên</span>
</a>
</div>
		<?php
		return ob_get_clean();
	}

	ob_start(); ?>
<div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
<?php foreach ( $book as $addr ) :
	$id     = isset( $addr['id'] ) ? $addr['id'] : '';
	$is_def = ! empty( $addr['is_default'] );
	$label  = ! empty( $addr['label'] ) ? $addr['label'] : 'Nhà riêng';
	$icon   = nexxi_kids_address_icon( $label );
	$edit_u = add_query_arg( 'nexxi_addr_edit', $id, $base_url );
	?>
<div class="bg-surface-container-low p-space-md md:p-space-lg rounded-xl flex flex-col justify-between shadow-sm relative overflow-hidden border <?php echo $is_def ? 'border-secondary/40 ring-1 ring-secondary/20' : 'border-outline-variant/20 hover:border-secondary-fixed'; ?> transition-all">
<?php if ( $is_def ) : ?>
<div class="absolute top-0 right-0 bg-secondary text-on-secondary text-[10px] font-bold px-3 py-1 rounded-bl-xl font-label-sm tracking-wider uppercase flex items-center gap-1">
<span class="material-symbols-outlined text-[13px]">check_circle</span>
<span>Địa chỉ giao hàng đang chọn</span>
</div>
<?php endif; ?>
<div>
<div class="flex items-center gap-space-xs mb-2 <?php echo $is_def ? 'pr-40' : ''; ?>">
<span class="w-8 h-8 rounded-full <?php echo $is_def ? 'bg-secondary-fixed text-secondary' : 'bg-surface-container-high text-primary'; ?> flex items-center justify-center shrink-0">
<span class="material-symbols-outlined text-[18px]"><?php echo esc_html( $icon ); ?></span>
</span>
<span class="font-label-lg text-label-lg text-primary font-bold"><?php echo esc_html( $label ); ?></span>
</div>
<p class="font-label-md text-label-md text-on-surface font-bold mb-1 flex flex-wrap items-center gap-1.5">
<span><?php echo esc_html( $addr['recipient'] ); ?></span>
<?php if ( ! empty( $addr['phone'] ) ) : ?>
<span class="text-outline">•</span>
<span class="text-secondary"><?php echo esc_html( $addr['phone'] ); ?></span>
<?php endif; ?>
</p>
<p class="font-body-md text-body-md text-on-surface-variant mb-space-md leading-relaxed">
<?php echo esc_html( nexxi_kids_format_address_entry( $addr ) ); ?>
</p>
</div>
<div class="flex flex-wrap items-center justify-between gap-2 pt-space-sm bg-surface-container-lowest/70 -mx-space-md md:-mx-space-lg -mb-space-md md:-mb-space-lg px-space-md md:px-space-lg py-2.5 rounded-b-xl border-t border-outline-variant/15">
<?php if ( $is_def ) : ?>
<span class="text-[12px] font-body-sm text-secondary font-semibold flex items-center gap-1">
<span class="material-symbols-outlined text-[16px]">verified</span>
<span>Tự động áp dụng khi thanh toán</span>
</span>
<?php else : ?>
<form method="post" class="m-0 inline">
<?php wp_nonce_field( 'nexxi_addr_book', 'nexxi_addr_nonce' ); ?>
<input type="hidden" name="nexxi_addr_action" value="set_default">
<input type="hidden" name="addr_id" value="<?php echo esc_attr( $id ); ?>">
<input type="hidden" name="nexxi_addr_redirect" value="<?php echo esc_url( $base_url ); ?>">
<button type="submit" class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-secondary-fixed/70 text-on-secondary-fixed hover:bg-secondary hover:text-on-secondary transition-colors font-label-sm text-label-sm font-bold cursor-pointer border-0">
<span class="material-symbols-outlined text-[15px]">local_shipping</span>
<span>Chọn giao đến đây</span>
</button>
</form>
<?php endif; ?>
<div class="flex items-center gap-1">
<a class="px-3 py-1 rounded-full text-primary hover:bg-surface-container-high transition-colors font-label-sm text-label-sm font-bold no-underline" href="<?php echo esc_url( $edit_u ); ?>">Sửa</a>
<form method="post" class="m-0 inline" onsubmit="return confirm('Mẹ có chắc muốn xóa địa chỉ này khỏi sổ địa chỉ không?');">
<?php wp_nonce_field( 'nexxi_addr_book', 'nexxi_addr_nonce' ); ?>
<input type="hidden" name="nexxi_addr_action" value="delete">
<input type="hidden" name="addr_id" value="<?php echo esc_attr( $id ); ?>">
<input type="hidden" name="nexxi_addr_redirect" value="<?php echo esc_url( $base_url ); ?>">
<button type="submit" class="px-2.5 py-1 rounded-full text-error hover:bg-error-container/40 transition-colors font-label-sm text-label-sm font-bold bg-transparent border-0 cursor-pointer">Xóa</button>
</form>
</div>
</div>
</div>
<?php endforeach; ?>
</div>
	<?php
	return ob_get_clean();
}

/** Stitch-styled unified Address Book view for /tai-khoan/edit-address/. */
function nexxi_kids_account_addresses_view( WP_User $user ) {
	$uid      = $user->ID;
	$book     = nexxi_kids_get_address_book( $uid );
	$base_url = wc_get_account_endpoint_url( 'edit-address' );
	$edit_id  = isset( $_GET['nexxi_addr_edit'] ) ? sanitize_key( wp_unslash( $_GET['nexxi_addr_edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	$editing = null;
	if ( '' !== $edit_id && 'new' !== $edit_id ) {
		foreach ( $book as $item ) {
			if ( isset( $item['id'] ) && $item['id'] === $edit_id ) {
				$editing = $item;
				break;
			}
		}
	}

	$show_form = ( 'new' === $edit_id || null !== $editing );
	$add_btn   = $show_form
		? '<a class="inline-flex items-center gap-1.5 px-space-md py-1.5 rounded-full bg-surface-container-lowest text-primary hover:bg-secondary-fixed hover:text-on-secondary-fixed transition-colors font-label-sm text-label-sm font-bold shadow-sm self-start sm:self-auto no-underline" href="' . esc_url( $base_url ) . '"><span class="material-symbols-outlined text-[16px]">arrow_back</span><span>Quay lại sổ địa chỉ</span></a>'
		: '<a class="inline-flex items-center gap-space-xs bg-primary text-on-primary px-space-md py-space-xs rounded-full font-label-md text-label-md hover:bg-primary-container transition-all shadow-sm self-start sm:self-auto no-underline" href="' . esc_url( add_query_arg( 'nexxi_addr_edit', 'new', $base_url ) ) . '"><span class="material-symbols-outlined text-[18px]">add</span><span>+ Thêm Địa Chỉ Mới</span></a>';

	$val_label     = $editing ? $editing['label'] : 'Nhà riêng';
	$val_recipient = $editing ? $editing['recipient'] : nexxi_kids_account_name( $user );
	$val_phone     = $editing ? $editing['phone'] : get_user_meta( $uid, 'billing_phone', true );
	$val_city      = $editing && isset( $editing['city'] ) ? $editing['city'] : '';
	$val_ward      = $editing && isset( $editing['ward'] ) ? $editing['ward'] : '';
	$val_addr1     = $editing ? $editing['address_1'] : '';
	$val_def       = $editing ? ! empty( $editing['is_default'] ) : true;
	$input_cls     = 'w-full bg-surface-container-low border border-outline-variant/40 rounded-full px-4 py-3 font-body-md text-body-md text-on-surface outline-none focus:bg-surface-container-lowest focus:border-secondary-container transition-all';
	$privacy_url   = nexxi_kids_page_url( 'chinh-sach-bao-mat' );

	$provinces = nexxi_kids_vn_provinces_options( $val_city );
	$wards     = nexxi_kids_vn_wards_options( $val_city, $val_ward );

	ob_start(); ?>
<section class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
<?php echo nexxi_kids_account_section_head( 'NEXXI Club • Sổ địa chỉ', $show_form ? ( $editing ? 'Chỉnh Sửa Địa Chỉ Nhận Hàng' : 'Thêm Địa Chỉ Nhận Hàng Mới' ) : 'Sổ Địa Chỉ Nhận Hàng Của Mẹ', $add_btn ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

<?php if ( $show_form ) : ?>
<form method="post" action="<?php echo esc_url( $base_url ); ?>" class="space-y-space-md max-w-3xl">
<?php wp_nonce_field( 'nexxi_addr_book', 'nexxi_addr_nonce' ); ?>
<input type="hidden" name="nexxi_addr_action" value="save">
<input type="hidden" name="addr_id" value="<?php echo esc_attr( $editing ? $editing['id'] : '' ); ?>">
<input type="hidden" name="nexxi_addr_redirect" value="<?php echo esc_url( $base_url ); ?>">

<div>
<label class="block font-label-md text-label-md text-primary font-bold mb-1.5" for="nexxi-addr-label">Tên gợi nhớ địa chỉ</label>
<div class="flex flex-wrap items-center gap-2 mb-2">
<?php foreach ( array( 'Nhà riêng', 'Cơ quan', 'Nhà ông bà' ) as $preset ) : ?>
<button type="button" onclick="document.getElementById('nexxi-addr-label').value=this.getAttribute('data-val')" data-val="<?php echo esc_attr( $preset ); ?>" class="px-3.5 py-1.5 rounded-full bg-surface-container-low hover:bg-secondary-fixed text-primary font-label-sm text-label-sm font-bold transition-colors border border-outline-variant/30 cursor-pointer"><?php echo esc_html( $preset ); ?></button>
<?php endforeach; ?>
</div>
<input id="nexxi-addr-label" name="addr_label" type="text" value="<?php echo esc_attr( $val_label ); ?>" placeholder="Ví dụ: Nhà riêng, Cơ quan, Nhà ngoại..." class="<?php echo esc_attr( $input_cls ); ?>">
</div>

<div>
<label class="block font-label-md text-label-md text-primary font-bold mb-1.5" for="nexxi-addr-recipient">Họ và tên người nhận <span class="text-secondary">*</span></label>
<input id="nexxi-addr-recipient" name="addr_recipient" type="text" required autocomplete="name" value="<?php echo esc_attr( $val_recipient ); ?>" placeholder="Nhập đầy đủ họ và tên (VD: Nguyễn Thị Lan)" class="<?php echo esc_attr( $input_cls ); ?>">
</div>

<div>
<label class="block font-label-md text-label-md text-primary font-bold mb-1.5" for="nexxi-addr-phone">Số điện thoại <span class="text-secondary">*</span></label>
<input id="nexxi-addr-phone" name="addr_phone" type="tel" required autocomplete="tel" value="<?php echo esc_attr( $val_phone ); ?>" placeholder="Ví dụ: 0942 958 091" class="<?php echo esc_attr( $input_cls ); ?>">
</div>

<div>
<label class="block font-label-md text-label-md text-primary font-bold mb-1.5" for="nexxi-addr-line1">Địa chỉ <span class="text-secondary">*</span></label>
<input id="nexxi-addr-line1" name="addr_address_1" type="text" required autocomplete="street-address" value="<?php echo esc_attr( $val_addr1 ); ?>" placeholder="Số nhà, tên đường..." class="<?php echo esc_attr( $input_cls ); ?>">
</div>

<div>
<label class="block font-label-md text-label-md text-primary font-bold mb-1.5" for="nexxi-addr-city">Tỉnh / Thành phố <span class="text-secondary">*</span></label>
<select id="nexxi-addr-city" name="addr_city" required data-selected-city="<?php echo esc_attr( $val_city ); ?>" class="<?php echo esc_attr( $input_cls ); ?>">
<?php foreach ( $provinces as $p_val => $p_label ) : ?>
<option value="<?php echo esc_attr( $p_val ); ?>" <?php selected( $val_city, $p_val ); ?>><?php echo esc_html( $p_label ); ?></option>
<?php endforeach; ?>
</select>
</div>

<div>
<label class="block font-label-md text-label-md text-primary font-bold mb-1.5" for="nexxi-addr-ward">Phường / Xã <span class="text-secondary">*</span></label>
<select id="nexxi-addr-ward" name="addr_ward" required data-selected-ward="<?php echo esc_attr( $val_ward ); ?>" class="<?php echo esc_attr( $input_cls ); ?>">
<?php foreach ( $wards as $w_val => $w_label ) : ?>
<option value="<?php echo esc_attr( $w_val ); ?>" <?php selected( $val_ward, $w_val ); ?>><?php echo esc_html( $w_label ); ?></option>
<?php endforeach; ?>
</select>
</div>

<input type="hidden" id="nexxi-addr-country" name="addr_country" value="VN">

<label class="flex items-center gap-2.5 cursor-pointer pt-1">
<input type="checkbox" name="addr_is_default" value="1" <?php checked( $val_def ); ?> class="w-4 h-4 accent-secondary rounded">
<span class="font-label-md text-label-md text-primary">Đặt làm địa chỉ giao hàng mặc định khi thanh toán</span>
</label>

<div class="flex flex-wrap items-center gap-space-sm pt-space-xs">
<button type="submit" class="inline-flex items-center gap-2 bg-secondary hover:bg-secondary-container text-on-secondary px-space-xl py-3 rounded-full font-label-lg text-label-lg font-bold shadow-md transition-all border-0 cursor-pointer">
<span class="material-symbols-outlined text-[20px]">check</span>
<span>Lưu địa chỉ</span>
</button>
<a href="<?php echo esc_url( $base_url ); ?>" class="inline-flex items-center px-space-lg py-3 rounded-full bg-surface-container-high text-primary hover:bg-surface-container-highest font-label-md text-label-md font-bold no-underline transition-colors">Hủy</a>
</div>
<p class="font-body-sm text-body-sm text-outline leading-relaxed pt-1">Thông tin địa chỉ nhận hàng chỉ phục vụ giao nhận đơn hàng nội địa Việt Nam theo <a class="text-secondary font-semibold underline hover:text-primary" href="<?php echo esc_url( $privacy_url ); ?>">Chính sách bảo mật</a>.</p>
</form>
<?php else : ?>
<p class="font-body-md text-body-md text-on-surface-variant mb-space-md">Mẹ có thể lưu nhiều địa chỉ nhận hàng (Nhà riêng, Cơ quan, Nhà ông bà...) và chọn địa chỉ muốn giao đến bất cứ lúc nào.</p>
<?php echo nexxi_kids_render_address_cards( $book, $base_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php endif; ?>
</section>
	<?php
	return ob_get_clean();
}

function nexxi_kids_account_status_badge( $status ) {
	$colors = array( 'completed' => 'bg-primary-fixed text-primary', 'processing' => 'bg-secondary-fixed text-on-secondary-fixed', 'on-hold' => 'bg-tertiary-fixed text-on-tertiary-fixed', 'pending' => 'bg-tertiary-fixed text-on-tertiary-fixed', 'cancelled' => 'bg-surface-container-high text-on-surface-variant', 'refunded' => 'bg-surface-container-high text-on-surface-variant', 'failed' => 'bg-error-container text-on-error-container' );
	$class = isset( $colors[ $status ] ) ? $colors[ $status ] : 'bg-surface-container-high text-on-surface-variant';
	return '<span class="' . esc_attr( $class ) . ' font-label-sm text-label-sm px-2.5 py-0.5 rounded-full font-bold">' . esc_html( wc_get_order_status_name( $status ) ) . '</span>';
}

function nexxi_kids_account_dashboard( WP_User $user ) {
	$uid = $user->ID;
	$ord_stats = function_exists( 'nexxi_kids_get_customer_order_stats' ) ? nexxi_kids_get_customer_order_stats( $uid ) : null;
	$count = $ord_stats ? (int) $ord_stats['order_count'] : nexxi_kids_account_order_count( $uid );
	$spent = $ord_stats ? (float) $ord_stats['total_spent'] : ( function_exists( 'wc_get_customer_total_spent' ) ? (float) wc_get_customer_total_spent( $uid ) : 0 );
	$open = wc_get_orders( array( 'customer_id' => $uid, 'status' => array( 'wc-pending', 'wc-processing', 'wc-on-hold' ), 'return' => 'ids', 'limit' => -1 ) );
	$recent = wc_get_orders( array( 'customer_id' => $uid, 'limit' => 3, 'orderby' => 'date', 'order' => 'DESC' ) );
	$wishlist = nexxi_kids_account_wishlist_count( $uid );
	$orders_url = wc_get_account_endpoint_url( 'orders' );
	$address_url = wc_get_account_endpoint_url( 'edit-address' );
	$account_url = wc_get_account_endpoint_url( 'edit-account' );
	$wishlist_url = nexxi_kids_page_url( 'yeu-thich' );
	$stats = array(
		array( 'shopping_bag', 'Tổng đơn đã đặt', $count . ' đơn', $orders_url ),
		array( 'local_shipping', 'Đang xử lý', count( $open ) . ' đơn', $orders_url ),
		array( 'payments', 'Tổng tiền chi tiêu', wc_price( $spent ), $orders_url ),
		array( 'favorite', 'Mẫu yêu thích', $wishlist . ' sản phẩm', $wishlist_url ),
	);
	$book = nexxi_kids_get_address_book( $uid );
	ob_start(); ?>
<section class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
<?php echo nexxi_kids_account_section_head( 'Mục 01', 'Tổng Quan Tài Khoản NEXXI Club' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<div class="grid grid-cols-2 md:grid-cols-4 gap-space-sm">
<?php foreach ( $stats as $stat ) : ?>
<a class="bg-surface-container-low hover:bg-surface-container-high/60 rounded-lg p-space-md flex flex-col gap-1 transition-colors" href="<?php echo esc_url( $stat[3] ); ?>"><span class="w-9 h-9 rounded-full bg-secondary-fixed text-secondary flex items-center justify-center"><span class="material-symbols-outlined text-[20px]"><?php echo esc_html( $stat[0] ); ?></span></span><span class="font-label-sm text-label-sm text-outline mt-1"><?php echo esc_html( $stat[1] ); ?></span><span class="font-title-md text-title-md text-primary font-bold"><?php echo wp_kses_post( $stat[2] ); ?></span></a>
<?php endforeach; ?>
</div>
<?php
$email_verified = function_exists( 'nexxi_kids_is_email_verified' ) && nexxi_kids_is_email_verified( $user );
if ( ! $email_verified ) :
?>
<div class="mt-space-md p-space-md rounded-xl bg-surface-container-low border border-outline-variant/30 flex flex-col md:flex-row md:items-center justify-between gap-space-sm">
	<div class="flex items-start gap-space-sm">
		<span class="w-10 h-10 rounded-full bg-secondary-fixed text-secondary flex items-center justify-center shrink-0 mt-0.5">
			<span class="material-symbols-outlined text-[20px]">mark_email_unread</span>
		</span>
		<div class="space-y-1">
			<p class="font-label-lg text-label-lg text-primary font-bold m-0">Xác thực email để đồng bộ đơn hàng trước đó</p>
			<p class="font-body-sm text-body-sm text-on-surface-variant m-0">Nếu bạn từng đặt hàng nhanh tại NEXXI bằng email <strong><?php echo esc_html( $user->user_email ); ?></strong>, hãy xác thực hộp thư để tự động đồng bộ lịch sử đơn hàng và tích điểm NEXXI Club về tài khoản này.</p>
		</div>
	</div>
	<form method="post" action="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>" class="shrink-0">
		<?php wp_nonce_field( 'nexxi_email_verify_action', 'nexxi_email_verify_nonce' ); ?>
		<input type="hidden" name="nexxi_resend_email_verify" value="1">
		<button type="submit" class="inline-flex items-center justify-center gap-1.5 bg-secondary hover:bg-secondary-container text-on-secondary px-space-md py-2.5 rounded-full font-label-sm text-label-sm font-bold transition-all shadow-sm border-0 cursor-pointer">
			<span class="material-symbols-outlined text-[16px]">send</span>
			<span>Gửi lại email xác thực</span>
		</button>
	</form>
</div>
<?php else : ?>
<div class="mt-space-md p-space-sm rounded-xl bg-surface-container-low border border-outline-variant/25 flex flex-col sm:flex-row sm:items-center justify-between gap-space-xs">
	<p class="font-body-sm text-body-sm text-on-surface-variant m-0 flex items-center gap-1.5">
		<span class="material-symbols-outlined text-[18px]" style="color:#166534;">verified</span>
		<span>Email đã xác thực — đơn hàng đặt nhanh bằng email này sẽ tự động đồng bộ vào tài khoản của bạn.</span>
	</p>
	<form method="post" action="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>" class="shrink-0">
		<?php wp_nonce_field( 'nexxi_sync_orders_action', 'nexxi_sync_orders_nonce' ); ?>
		<input type="hidden" name="nexxi_sync_verified_orders" value="1">
		<button type="submit" class="inline-flex items-center justify-center gap-1.5 bg-surface-container-lowest hover:bg-secondary-fixed/50 text-primary border border-outline-variant/40 px-3.5 py-2 rounded-full font-label-sm text-label-sm font-bold transition-all cursor-pointer">
			<span class="material-symbols-outlined text-[16px] text-secondary">sync</span>
			<span>Kiểm tra &amp; đồng bộ đơn đặt trước bằng email này</span>
		</button>
	</form>
</div>
<?php endif; ?>
</section>
<section class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
<?php echo nexxi_kids_account_section_head( 'Mục 02', 'Đơn Hàng Gần Đây', $count ? '<a class="inline-flex items-center gap-1 font-label-md text-label-md text-secondary font-bold hover:underline self-start sm:self-auto" href="' . esc_url( $orders_url ) . '">Xem tất cả <span class="material-symbols-outlined text-[16px]">arrow_forward</span></a>' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php if ( $recent ) : ?>
<div class="flex flex-col gap-space-sm">
<?php foreach ( $recent as $order ) :
	$items = $order->get_items();
	$first = $items ? reset( $items ) : null;
	$thumb = $first && $first->get_product() ? $first->get_product()->get_image( 'woocommerce_thumbnail', array( 'class' => 'w-full h-full object-cover' ) ) : '';
	$more = count( $items ) > 1 ? ' và ' . ( count( $items ) - 1 ) . ' sản phẩm khác' : '';
	?>
<a class="flex items-center gap-space-md p-space-md bg-surface-container-low rounded-lg hover:bg-surface-container-high/60 transition-colors" href="<?php echo esc_url( $order->get_view_order_url() ); ?>">
<span class="w-14 h-16 rounded-DEFAULT bg-secondary-fixed/30 overflow-hidden shrink-0"><?php echo wp_kses_post( $thumb ); ?></span>
<span class="flex-1 min-w-0 flex flex-col gap-0.5"><span class="flex flex-wrap items-center gap-space-xs"><span class="font-label-lg text-label-lg text-primary">Đơn #<?php echo esc_html( $order->get_order_number() ); ?></span><?php echo nexxi_kids_account_status_badge( $order->get_status() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="font-body-sm text-body-sm text-on-surface-variant line-clamp-1"><?php echo esc_html( ( $first ? $first->get_name() : '' ) . $more ); ?></span><span class="font-body-sm text-body-sm text-outline"><?php echo esc_html( wc_format_datetime( $order->get_date_created(), 'd/m/Y H:i' ) ); ?></span></span>
<span class="text-right shrink-0"><span class="block font-title-md text-title-md text-secondary font-bold"><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></span><span class="font-label-sm text-label-sm text-primary">Xem chi tiết →</span></span>
</a>
<?php endforeach; ?>
</div>
<?php else : ?>
<div class="bg-surface-container-low rounded-lg p-space-lg text-center flex flex-col items-center gap-space-sm"><span class="material-symbols-outlined text-secondary text-[36px]">shopping_bag</span><p class="font-body-md text-body-md text-on-surface-variant">Mẹ chưa có đơn hàng nào. Cùng chọn những bộ đồ xinh cho bé nhé!</p><a class="bg-secondary text-on-secondary px-space-lg py-2.5 rounded-full font-label-md text-label-md hover:bg-secondary-container transition-all shadow-md" href="<?php echo esc_url( nexxi_kids_shop_url() ); ?>">Khám phá sản phẩm</a></div>
<?php endif; ?>
</section>
<section class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
<?php
$addr_actions = '<div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">'
	. '<a class="inline-flex items-center gap-1 bg-secondary text-on-secondary px-space-md py-space-xs rounded-full font-label-sm text-label-sm font-bold hover:bg-secondary-container transition-all shadow-sm no-underline" href="' . esc_url( add_query_arg( 'nexxi_addr_edit', 'new', $address_url ) ) . '"><span class="material-symbols-outlined text-[16px]">add</span><span>Thêm địa chỉ mới</span></a>'
	. '<a class="inline-flex items-center gap-1 bg-primary text-on-primary px-space-md py-space-xs rounded-full font-label-sm text-label-sm font-bold hover:bg-primary-container transition-all shadow-sm no-underline" href="' . esc_url( $address_url ) . '"><span class="material-symbols-outlined text-[16px]">edit_location_alt</span><span>Sổ địa chỉ</span></a>'
	. '</div>';
echo nexxi_kids_account_section_head( 'Mục 03', 'Sổ Địa Chỉ Nhận Hàng', $addr_actions ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
echo nexxi_kids_render_address_cards( $book, $address_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
?>
</section>
<section class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
<?php echo nexxi_kids_account_section_head( 'Mục 04', 'Thông Tin & Bảo Mật Tài Khoản' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
<a class="flex items-start gap-space-md p-space-md bg-surface-container-low rounded-lg hover:bg-surface-container-high/60 transition-colors" href="<?php echo esc_url( $account_url ); ?>"><span class="w-10 h-10 rounded-full bg-primary-fixed flex items-center justify-center text-primary shrink-0"><span class="material-symbols-outlined text-[20px]">manage_accounts</span></span><span><span class="block font-label-lg text-label-lg text-primary">Thông tin cá nhân</span><span class="block font-body-sm text-body-sm text-on-surface-variant">Cập nhật họ tên, tên hiển thị và email nhận hóa đơn.</span></span></a>
<a class="flex items-start gap-space-md p-space-md bg-surface-container-low rounded-lg hover:bg-surface-container-high/60 transition-colors" href="<?php echo esc_url( $account_url ); ?>#password_current"><span class="w-10 h-10 rounded-full bg-secondary-fixed flex items-center justify-center text-secondary shrink-0"><span class="material-symbols-outlined text-[20px]">lock</span></span><span><span class="block font-label-lg text-label-lg text-primary">Đổi mật khẩu</span><span class="block font-body-sm text-body-sm text-on-surface-variant">Đặt mật khẩu mới để bảo vệ tài khoản của mẹ.</span></span></a>
</div>
</section>
<?php
$dsar_status = isset( $_GET['nexxi_dsar'] ) ? sanitize_key( wp_unslash( $_GET['nexxi_dsar'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$flash_key   = 'nexxi_dsar_flash_' . (int) $user->ID;
$flash_val   = get_transient( $flash_key );
if ( false !== $flash_val ) {
	delete_transient( $flash_key );
	if ( '' === $dsar_status && is_string( $flash_val ) ) {
		$dsar_status = sanitize_key( $flash_val );
	}
}
$privacy_url = nexxi_kids_page_url( 'chinh-sach-bao-mat' );
$dsar_action = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/tai-khoan/' );
if ( ! $dsar_action ) {
	$dsar_action = home_url( '/tai-khoan/' );
}
$dsar_notice = '';
if ( 'export_sent' === $dsar_status ) {
	$dsar_notice = '<div class="mb-space-md p-3.5 rounded-xl font-body-sm text-body-sm" style="background:#dcfce7;border:1px solid #86efac;color:#166534;" role="status"><strong>Đã tiếp nhận yêu cầu tải bản sao dữ liệu cá nhân!</strong> Vui lòng kiểm tra hộp thư <strong>' . esc_html( $user->user_email ) . '</strong> (kể cả mục Spam/Quảng cáo) và nhấn liên kết xác nhận. Theo Điều 5 Nghị định 356/2025/NĐ-CP, NEXXI phản hồi sơ bộ trong <strong>02 ngày làm việc</strong> và xử lý cung cấp bản sao tối đa <strong>10 ngày</strong> (hoặc 15 ngày nếu liên quan bên thứ ba).</div>';
} elseif ( 'erase_sent' === $dsar_status ) {
	$dsar_notice = '<div class="mb-space-md p-3.5 rounded-xl font-body-sm text-body-sm" style="background:#dcfce7;border:1px solid #86efac;color:#166534;" role="status"><strong>Đã tiếp nhận yêu cầu xóa dữ liệu cá nhân!</strong> Vui lòng kiểm tra hộp thư <strong>' . esc_html( $user->user_email ) . '</strong> (kể cả mục Spam/Quảng cáo) và nhấn liên kết xác nhận theo quy trình bảo mật. Dữ liệu đơn hàng/chứng từ kế toán và bản ghi chứng cứ đồng ý ẩn danh được lưu giữ theo quy định pháp luật; theo Điều 5 Nghị định 356/2025/NĐ-CP, NEXXI phản hồi sơ bộ trong <strong>02 ngày làm việc</strong> và xử lý tối đa <strong>20 ngày</strong> (hoặc 30 ngày nếu liên quan bên thứ ba).</div>';
} elseif ( 'mail_failed' === $dsar_status ) {
	$dsar_notice = '<div class="mb-space-md p-3.5 rounded-xl font-body-sm text-body-sm" style="background:#fff7ed;border:1px solid #fdba74;color:#9a3412;" role="alert"><strong>Yêu cầu đã được ghi nhận vào hệ thống và báo về bộ phận hỗ trợ NEXXI</strong>, nhưng hệ thống gửi email xác nhận tới <strong>' . esc_html( $user->user_email ) . '</strong> đang gặp sự cố tạm thời. Quý khách vui lòng liên hệ Hotline/Zalo <strong>0942 958 091</strong> để được xác minh và xử lý đúng thời hạn theo Điều 5 Nghị định 356/2025/NĐ-CP (phản hồi sơ bộ trong 02 ngày làm việc; xử lý tối đa 10 ngày với tải bản sao / 20 ngày với xóa dữ liệu).</div>';
} elseif ( 'duplicate' === $dsar_status ) {
	$dsar_notice = '<div class="mb-space-md p-3.5 rounded-xl font-body-sm text-body-sm" style="background:#fef3c7;border:1px solid #fde68a;color:#92400e;" role="status">Hiện đã có một yêu cầu cùng loại đang chờ xác nhận cho email <strong>' . esc_html( $user->user_email ) . '</strong>. Mẹ vui lòng kiểm tra hộp thư hoặc chờ hoàn tất yêu cầu trước đó nhé.</div>';
} elseif ( 'rate_limited' === $dsar_status ) {
	$dsar_notice = '<div class="mb-space-md p-3.5 rounded-xl bg-error-container text-on-error-container font-body-sm text-body-sm" role="alert">Bạn đã gửi tối đa 3 yêu cầu dữ liệu cá nhân trong 24 giờ qua. Vui lòng thử lại sau hoặc liên hệ Hotline/Zalo 0942 958 091 để được hỗ trợ.</div>';
} elseif ( 'error' === $dsar_status ) {
	$dsar_notice = '<div class="mb-space-md p-3.5 rounded-xl bg-error-container text-on-error-container font-body-sm text-body-sm" role="alert">Không thể khởi tạo yêu cầu lúc này. Vui lòng thử lại sau hoặc liên hệ Hotline/Zalo 0942 958 091 để được hỗ trợ trực tiếp.</div>';
}
?>
<section id="quyen-rieng-tu" class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
<?php echo nexxi_kids_account_section_head( 'Mục 05', 'Quyền Riêng Tư & Dữ Liệu Cá Nhân (Luật 91/2025/QH15)' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php echo $dsar_notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<p class="font-body-sm text-body-sm text-on-surface-variant mb-space-md leading-relaxed">
Quý khách có thể chủ động điều chỉnh tùy chọn Cookie, tải bản sao dữ liệu cá nhân hoặc gửi yêu cầu xóa dữ liệu ngay tại đây. Mọi yêu cầu được xác nhận qua email chính chủ và phản hồi đúng thời hạn quy định tại <strong>Điều 5 Nghị định 356/2025/NĐ-CP</strong> (xem chi tiết tại <a class="text-secondary font-semibold underline hover:text-primary" href="<?php echo esc_url( $privacy_url ); ?>">Chính sách bảo mật</a>).
</p>
<div class="grid grid-cols-1 md:grid-cols-3 gap-space-sm">
	<div class="p-space-md bg-surface-container-low rounded-xl flex flex-col justify-between gap-space-sm border border-outline-variant/20">
		<div>
			<span class="w-9 h-9 rounded-full bg-secondary-fixed text-secondary flex items-center justify-center mb-2"><span class="material-symbols-outlined text-[20px]">tune</span></span>
			<h4 class="font-label-lg text-label-lg text-primary font-bold m-0">Cookie &amp; Rút lại đồng ý</h4>
			<p class="font-body-sm text-body-sm text-on-surface-variant mt-1 mb-0">Bật/tắt nhóm Cookie phân tích, quảng cáo hoặc rút lại sự đồng ý bất cứ lúc nào.</p>
		</div>
		<button type="button" data-nexxi-open-cmp="1" class="w-full inline-flex items-center justify-center gap-1.5 bg-primary hover:bg-primary-container text-on-primary px-space-md py-2.5 rounded-full font-label-sm text-label-sm font-bold transition-all border-0 cursor-pointer">
			<span class="material-symbols-outlined text-[16px]">shield</span>
			<span>Tùy chọn Cookie &amp; Rút lại đồng ý</span>
		</button>
	</div>

	<div class="p-space-md bg-surface-container-low rounded-xl flex flex-col justify-between gap-space-sm border border-outline-variant/20">
		<div>
			<span class="w-9 h-9 rounded-full bg-primary-fixed text-primary flex items-center justify-center mb-2"><span class="material-symbols-outlined text-[20px]">download</span></span>
			<h4 class="font-label-lg text-label-lg text-primary font-bold m-0">Tải bản sao dữ liệu</h4>
			<p class="font-body-sm text-body-sm text-on-surface-variant mt-1 mb-0">Nhận tệp tổng hợp hồ sơ tài khoản, lịch sử đơn hàng và nhật ký đồng ý của bạn.</p>
		</div>
		<form method="post" action="<?php echo esc_url( $dsar_action ); ?>" class="m-0">
			<?php wp_nonce_field( 'nexxi_dsar_request', 'nexxi_dsar_nonce' ); ?>
			<input type="hidden" name="nexxi_dsar_submit" value="1">
			<input type="hidden" name="dsar_type" value="export">
			<button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 bg-secondary hover:bg-secondary-container text-on-secondary px-space-md py-2.5 rounded-full font-label-sm text-label-sm font-bold transition-all border-0 cursor-pointer">
				<span class="material-symbols-outlined text-[16px]">file_download</span>
				<span>Yêu cầu tải bản sao dữ liệu cá nhân</span>
			</button>
		</form>
	</div>

	<div class="p-space-md bg-surface-container-low rounded-xl flex flex-col justify-between gap-space-sm border border-outline-variant/20">
		<div>
			<span class="w-9 h-9 rounded-full bg-error-container text-on-error-container flex items-center justify-center mb-2"><span class="material-symbols-outlined text-[20px]">delete_forever</span></span>
			<h4 class="font-label-lg text-label-lg text-primary font-bold m-0">Yêu cầu xóa dữ liệu</h4>
			<p class="font-body-sm text-body-sm text-on-surface-variant mt-1 mb-0">Xóa hồ sơ cá nhân &amp; dữ liệu đo lường; chứng từ hóa đơn được lưu theo luật thuế-kế toán.</p>
		</div>
		<form method="post" action="<?php echo esc_url( $dsar_action ); ?>" class="m-0" onsubmit="return confirm('Xác nhận gửi yêu cầu xóa dữ liệu cá nhân?\n\nLưu ý theo Luật 91/2025/QH15: Hồ sơ mở rộng, sổ địa chỉ và dữ liệu theo dõi sẽ bị xóa/ẩn danh sau khi bạn xác nhận qua email. Các chứng từ đơn hàng, hóa đơn kế toán và bản ghi chứng cứ đồng ý ẩn danh vẫn được bảo lưu theo nghĩa vụ thuế, kế toán và thương mại điện tử pháp định.');">
			<?php wp_nonce_field( 'nexxi_dsar_request', 'nexxi_dsar_nonce' ); ?>
			<input type="hidden" name="nexxi_dsar_submit" value="1">
			<input type="hidden" name="dsar_type" value="erase">
			<button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 bg-surface-container-lowest hover:bg-error-container/60 text-error border border-error/40 px-space-md py-2.5 rounded-full font-label-sm text-label-sm font-bold transition-all cursor-pointer">
				<span class="material-symbols-outlined text-[16px]">delete_outline</span>
				<span>Yêu cầu xóa dữ liệu cá nhân</span>
			</button>
		</form>
	</div>
</div>
</section>
	<?php
	return ob_get_clean();
}

/**
 * Send no-cache headers, persist dual-channel feedback (per-user transient flash + WooCommerce notice),
 * and redirect safely back to `/tai-khoan/#quyen-rieng-tu`.
 *
 * @param string $status      DSAR result code (`export_sent`, `erase_sent`, `mail_failed`, `duplicate`, `rate_limited`, `error`, or `''`).
 * @param string $account_url Target My Account URL.
 * @param int    $user_id     Current user ID (0 if logged out).
 * @param string $notice_msg  Optional short WooCommerce notice displayed at top of `/tai-khoan/`.
 * @param string $notice_type WooCommerce notice type (`success`, `notice`, `error`).
 * @return void
 */
function nexxi_kids_dsar_redirect_with_feedback( $status, $account_url, $user_id = 0, $notice_msg = '', $notice_type = 'notice' ) {
	if ( ! headers_sent() ) {
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		@header( 'X-LiteSpeed-Cache-Control: no-cache' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	$clean_status = sanitize_key( (string) $status );
	$user_id      = absint( $user_id );
	if ( $user_id > 0 && '' !== $clean_status ) {
		set_transient( 'nexxi_dsar_flash_' . $user_id, $clean_status, 120 );
	}

	if ( '' !== $notice_msg && function_exists( 'wc_add_notice' ) && function_exists( 'WC' ) && WC() && ! empty( WC()->session ) ) {
		if ( method_exists( WC()->session, 'has_session' ) && ! WC()->session->has_session() && method_exists( WC()->session, 'set_customer_session_cookie' ) ) {
			WC()->session->set_customer_session_cookie( true );
		}
		wc_add_notice( $notice_msg, $notice_type );
	}

	$target = '' !== $clean_status
		? ( add_query_arg( 'nexxi_dsar', $clean_status, $account_url ) . '#quyen-rieng-tu' )
		: $account_url;
	wp_safe_redirect( $target );
	exit;
}

/**
 * Core self-service DSAR processor for logged-in members on `/tai-khoan/`.
 * Creates & emails an official WordPress Core Privacy Data Export / Erasure request with rate-limiting (3/24h/user),
 * records server-side consent audit log, alerts dedicated DSAR Zalo group, and returns dual-channel UI feedback.
 */
function nexxi_kids_process_dsar_request() {
	$account_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/tai-khoan/' );
	if ( ! $account_url ) {
		$account_url = home_url( '/tai-khoan/' );
	}

	if ( ! is_user_logged_in() ) {
		nexxi_kids_dsar_redirect_with_feedback(
			'',
			$account_url,
			0,
			'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại và gửi lại yêu cầu.',
			'error'
		);
	}

	$user = wp_get_current_user();
	$uid  = ( $user instanceof WP_User ) ? (int) $user->ID : 0;

	if ( ! isset( $_POST['nexxi_dsar_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nexxi_dsar_nonce'] ) ), 'nexxi_dsar_request' ) ) {
		nexxi_kids_dsar_redirect_with_feedback(
			'error',
			$account_url,
			$uid,
			'Phiên làm việc đã hết hạn hoặc không hợp lệ. Vui lòng tải lại trang và gửi lại yêu cầu.',
			'error'
		);
	}

	$dsar_type = isset( $_POST['dsar_type'] ) ? sanitize_key( wp_unslash( $_POST['dsar_type'] ) ) : '';
	if ( ! in_array( $dsar_type, array( 'export', 'erase' ), true ) ) {
		nexxi_kids_dsar_redirect_with_feedback(
			'error',
			$account_url,
			$uid,
			'Loại yêu cầu dữ liệu cá nhân không hợp lệ. Vui lòng thử lại tại mục Quyền riêng tư.',
			'error'
		);
	}

	if ( ! $user instanceof WP_User || ! is_email( $user->user_email ) ) {
		nexxi_kids_dsar_redirect_with_feedback(
			'error',
			$account_url,
			$uid,
			'Tài khoản chưa có địa chỉ email hợp lệ để xác nhận yêu cầu. Vui lòng cập nhật email hoặc liên hệ Hotline/Zalo 0942 958 091.',
			'error'
		);
	}

	// Rate-limit: max 3 DSAR requests per 24 hours per user.
	$rl_key   = 'nexxi_dsar_rl_' . $uid;
	$rl_count = (int) get_transient( $rl_key );
	if ( $rl_count >= 3 ) {
		nexxi_kids_dsar_redirect_with_feedback(
			'rate_limited',
			$account_url,
			$uid,
			'Bạn đã gửi tối đa 3 yêu cầu dữ liệu cá nhân trong 24 giờ qua. Vui lòng thử lại sau hoặc liên hệ Hotline/Zalo 0942 958 091.',
			'error'
		);
	}

	$wp_action = ( 'erase' === $dsar_type ) ? 'remove_personal_data' : 'export_personal_data';
	if ( ! function_exists( 'wp_create_user_request' ) || ! function_exists( 'wp_send_user_request' ) ) {
		nexxi_kids_dsar_redirect_with_feedback(
			'error',
			$account_url,
			$uid,
			'Không thể khởi tạo yêu cầu lúc này. Vui lòng thử lại sau hoặc liên hệ Hotline/Zalo 0942 958 091.',
			'error'
		);
	}

	$request_id = wp_create_user_request( $user->user_email, $wp_action, array(), 'pending' );
	if ( is_wp_error( $request_id ) ) {
		$code = $request_id->get_error_code();
		if ( 'duplicate_request' === $code ) {
			nexxi_kids_dsar_redirect_with_feedback(
				'duplicate',
				$account_url,
				$uid,
				'Hiện đã có một yêu cầu cùng loại đang chờ xác nhận cho email của bạn. Vui lòng kiểm tra hộp thư (kể cả mục Spam/Quảng cáo).',
				'notice'
			);
		}
		nexxi_kids_dsar_redirect_with_feedback(
			'error',
			$account_url,
			$uid,
			'Không thể khởi tạo yêu cầu lúc này. Vui lòng thử lại sau hoặc liên hệ Hotline/Zalo 0942 958 091.',
			'error'
		);
	}

	$GLOBALS['nexxi_last_mail_error'] = null;
	$send_res                         = wp_send_user_request( $request_id );
	$mail_err_obj                     = ! empty( $GLOBALS['nexxi_last_mail_error'] ) && is_array( $GLOBALS['nexxi_last_mail_error'] )
		? $GLOBALS['nexxi_last_mail_error']
		: null;
	$mail_ok                          = ! is_wp_error( $send_res ) && empty( $mail_err_obj );
	$mail_err_txt                     = '';
	if ( ! empty( $mail_err_obj ) ) {
		$mail_err_txt = (string) ( $mail_err_obj['code'] ?? 'wp_mail_failed' ) . ': ' . (string) ( $mail_err_obj['message'] ?? '' );
	} elseif ( is_wp_error( $send_res ) ) {
		$mail_err_txt = $send_res->get_error_code() . ': ' . $send_res->get_error_message();
	}

	set_transient( $rl_key, $rl_count + 1, DAY_IN_SECONDS );

	if ( function_exists( 'nexxi_consent_record_server_log' ) ) {
		nexxi_consent_record_server_log(
			array(
				'user_id'  => $uid,
				'action'   => 'form_submit',
				'source'   => 'account_dsar_' . $dsar_type,
				'purpose'  => 'dsar_' . $dsar_type,
				'accepted' => 1,
				'meta'     => array(
					'page_path'  => '/tai-khoan/',
					'request_id' => (int) $request_id,
					'mail_ok'    => $mail_ok ? 1 : 0,
				),
			)
		);
	}

	if ( ! $mail_ok && function_exists( 'nexxi_zalo_notify_dsar_request' ) ) {
		nexxi_zalo_notify_dsar_request( (int) $request_id, $dsar_type, $user->user_email, false, $mail_err_txt, 'mail_failed' );
	}

	if ( ! $mail_ok ) {
		nexxi_kids_dsar_redirect_with_feedback(
			'mail_failed',
			$account_url,
			$uid,
			'Yêu cầu đã được ghi nhận và báo về bộ phận hỗ trợ NEXXI, nhưng hệ thống gửi email xác nhận đang gặp sự cố tạm thời. Vui lòng liên hệ Hotline/Zalo 0942 958 091.',
			'notice'
		);
	}

	$ok_code = ( 'erase' === $dsar_type ) ? 'erase_sent' : 'export_sent';
	$ok_msg  = ( 'erase' === $dsar_type )
		? 'Đã tiếp nhận yêu cầu xóa dữ liệu cá nhân! Vui lòng kiểm tra hộp thư email (kể cả mục Spam/Quảng cáo) và nhấn liên kết xác nhận.'
		: 'Đã tiếp nhận yêu cầu tải bản sao dữ liệu cá nhân! Vui lòng kiểm tra hộp thư email (kể cả mục Spam/Quảng cáo) và nhấn liên kết xác nhận.';
	nexxi_kids_dsar_redirect_with_feedback( $ok_code, $account_url, $uid, $ok_msg, 'success' );
}

/**
 * Frontend `template_redirect` handler for `/tai-khoan/` DSAR forms (bypasses `/wp-admin/admin-post.php`
 * so non-admin `customer` accounts are never intercepted by admin-access restrictions).
 */
function nexxi_kids_handle_dsar_frontend_post() {
	if ( is_admin() || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : '';
	if ( 'POST' !== $method || empty( $_POST['nexxi_dsar_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return;
	}
	nexxi_kids_process_dsar_request();
}
add_action( 'template_redirect', 'nexxi_kids_handle_dsar_frontend_post', 6 );

/**
 * Backward-compatible `admin_post_nexxi_dsar_request` fallback for older cached browser tabs.
 */
function nexxi_kids_handle_dsar_request() {
	nexxi_kids_process_dsar_request();
}
add_action( 'admin_post_nexxi_dsar_request', 'nexxi_kids_handle_dsar_request' );

/* ------------------------------------------------------------------ Checkout: Unified Address & Saved Address Picker */

// Unify Checkout address into a single Shipping/Delivery address (no separate Billing vs Shipping toggle).
add_filter( 'woocommerce_ship_to_different_address_checked', '__return_false' );

/** Render saved address selector cards on Checkout so customers can pick any saved address with 1 click. */
function nexxi_kids_checkout_saved_address_picker() {
	if ( ! is_user_logged_in() ) {
		return;
	}
	$uid  = get_current_user_id();
	$book = nexxi_kids_get_address_book( $uid );
	$manage_url = wc_get_account_endpoint_url( 'edit-address' );

	if ( empty( $book ) ) {
		echo '<div class="mb-space-md p-space-md rounded-xl bg-surface-container-low border border-outline-variant/25 flex flex-wrap items-center justify-between gap-2">'
			. '<span class="font-body-sm text-body-sm text-on-surface-variant flex items-center gap-1.5"><span class="material-symbols-outlined text-secondary text-[18px]">home_pin</span>Mẹ có thể lưu nhiều địa chỉ trong Sổ địa chỉ để lần sau chọn nhanh hơn.</span>'
			. '<a class="font-label-sm text-label-sm text-secondary font-bold hover:underline" href="' . esc_url( add_query_arg( 'nexxi_addr_edit', 'new', $manage_url ) ) . '">+ Quản lý sổ địa chỉ</a>'
			. '</div>';
		return;
	}

	ob_start(); ?>
<div class="nexxi-checkout-address-picker mb-space-md p-space-md rounded-2xl bg-surface-container-low border border-secondary-fixed">
<div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
<div class="flex items-center gap-1.5">
<span class="material-symbols-outlined text-secondary text-[20px]">bookmark_added</span>
<span class="font-label-lg text-label-lg text-primary font-bold">Chọn địa chỉ giao hàng đã lưu</span>
</div>
<a class="font-label-sm text-label-sm text-secondary font-bold hover:underline" href="<?php echo esc_url( $manage_url ); ?>">+ Thêm / Quản lý địa chỉ</a>
</div>
<div class="grid grid-cols-1 gap-2">
<?php foreach ( $book as $idx => $addr ) :
	$is_def = ! empty( $addr['is_default'] ) || 0 === $idx;
	$payload = wp_json_encode( array(
		'recipient' => isset( $addr['recipient'] ) ? $addr['recipient'] : '',
		'phone'     => isset( $addr['phone'] ) ? $addr['phone'] : '',
		'country'   => ! empty( $addr['country'] ) ? $addr['country'] : 'VN',
		'city'      => isset( $addr['city'] ) ? $addr['city'] : '',
		'ward'      => isset( $addr['ward'] ) ? $addr['ward'] : '',
		'address_1' => isset( $addr['address_1'] ) ? $addr['address_1'] : '',
	) );
	?>
<label class="nexxi-saved-addr-option flex items-start gap-2.5 p-3 rounded-xl bg-surface-container-lowest border <?php echo $is_def ? 'border-secondary ring-1 ring-secondary/30' : 'border-outline-variant/30'; ?> cursor-pointer hover:border-secondary transition-all">
<input type="radio" name="nexxi_saved_address_choice" <?php checked( $is_def ); ?> class="mt-1 accent-secondary" data-addr="<?php echo esc_attr( $payload ); ?>" onchange="window.nexxiApplySavedAddress && window.nexxiApplySavedAddress(this)">
<span class="flex-1 min-w-0">
<span class="flex flex-wrap items-center gap-1.5 font-label-md text-label-md text-primary font-bold">
<span class="px-2 py-0.5 rounded-full bg-secondary-fixed text-on-secondary-fixed text-[11px]"><?php echo esc_html( ! empty( $addr['label'] ) ? $addr['label'] : 'Nhà riêng' ); ?></span>
<span><?php echo esc_html( $addr['recipient'] ); ?></span>
<?php if ( ! empty( $addr['phone'] ) ) : ?><span class="text-outline">•</span><span class="text-secondary"><?php echo esc_html( $addr['phone'] ); ?></span><?php endif; ?>
</span>
<span class="block font-body-sm text-body-sm text-on-surface-variant mt-0.5"><?php echo esc_html( nexxi_kids_format_address_entry( $addr ) ); ?></span>
</span>
</label>
<?php endforeach; ?>
</div>
</div>
<script>
window.nexxiApplySavedAddress = function(radio) {
	if (!radio) return;
	try {
		var d = JSON.parse(radio.getAttribute('data-addr') || '{}');
		var setVal = function(id, val) {
			var el = document.getElementById(id);
			if (el) {
				el.value = val || '';
				el.dispatchEvent(new Event('change', { bubbles: true }));
			}
		};
		setVal('billing_full_name', d.recipient || '');
		setVal('billing_first_name', d.recipient || '');
		setVal('billing_last_name', '');
		setVal('billing_phone', d.phone || '');
		setVal('billing_address_1', d.address_1 || '');
		setVal('billing_country', d.country || 'VN');
		setVal('billing_city', d.city || '');
		if (window.nexxiSyncWardDropdown) {
			window.nexxiSyncWardDropdown('billing_city', 'billing_ward', d.ward || '');
		} else {
			setVal('billing_ward', d.ward || '');
		}
		setVal('shipping_first_name', d.recipient || '');
		setVal('shipping_last_name', '');
		setVal('shipping_phone', d.phone || '');
		setVal('shipping_address_1', d.address_1 || '');
		setVal('shipping_country', d.country || 'VN');
		setVal('shipping_city', d.city || '');
		if (window.nexxiSyncWardDropdown) {
			window.nexxiSyncWardDropdown('shipping_city', 'shipping_ward', d.ward || '');
		} else {
			setVal('shipping_ward', d.ward || '');
		}
		document.querySelectorAll('.nexxi-saved-addr-option').forEach(function(lbl) {
			lbl.classList.remove('border-secondary', 'ring-1', 'ring-secondary/30');
			lbl.classList.add('border-outline-variant/30');
		});
		var parent = radio.closest('.nexxi-saved-addr-option');
		if (parent) {
			parent.classList.remove('border-outline-variant/30');
			parent.classList.add('border-secondary', 'ring-1', 'ring-secondary/30');
		}
		if (window.jQuery) {
			window.jQuery(document.body).trigger('update_checkout');
		}
	} catch (e) {}
};
document.addEventListener('DOMContentLoaded', function() {
	var checked = document.querySelector('input[name="nexxi_saved_address_choice"]:checked');
	if (checked && window.nexxiApplySavedAddress) {
		window.nexxiApplySavedAddress(checked);
	}
});
</script>
	<?php
	echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
add_action( 'woocommerce_before_checkout_billing_form', 'nexxi_kids_checkout_saved_address_picker', 5 );

// Automatically save checkout address to the user's address book if they had none saved yet.
add_action( 'woocommerce_checkout_update_user_meta', static function ( $customer_id, $data ) {
	if ( ! $customer_id ) {
		return;
	}
	$ward = isset( $data['billing_ward'] ) ? sanitize_text_field( $data['billing_ward'] ) : ( isset( $_POST['billing_ward'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_ward'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( '' !== $ward ) {
		update_user_meta( $customer_id, 'billing_ward', $ward );
		update_user_meta( $customer_id, 'shipping_ward', $ward );
	}
	$book = get_user_meta( $customer_id, 'nexxi_address_book', true );
	if ( ! empty( $book ) && is_array( $book ) ) {
		return;
	}
	$recipient = trim( ( isset( $data['billing_first_name'] ) ? $data['billing_first_name'] : '' ) . ' ' . ( isset( $data['billing_last_name'] ) ? $data['billing_last_name'] : '' ) );
	$addr1     = isset( $data['billing_address_1'] ) ? trim( $data['billing_address_1'] ) : '';
	if ( '' !== $recipient && '' !== $addr1 ) {
		$entry = array(
			'id'         => 'addr_' . strtolower( wp_generate_password( 8, false, false ) ),
			'label'      => 'Nhà riêng',
			'recipient'  => $recipient,
			'phone'      => isset( $data['billing_phone'] ) ? $data['billing_phone'] : '',
			'country'    => ! empty( $data['billing_country'] ) ? $data['billing_country'] : 'VN',
			'city'       => isset( $data['billing_city'] ) ? $data['billing_city'] : '',
			'ward'       => $ward,
			'address_1'  => $addr1,
			'address_2'  => '',
			'is_default' => true,
		);
		nexxi_kids_save_address_book( $customer_id, array( $entry ) );
	}
}, 20, 2 );

/* ------------------------------------------------------------------ Billing & Shipping address field rules */

// Phone field is always required across WooCommerce forms.
add_filter( 'pre_option_woocommerce_checkout_phone_field', static function () {
	return 'required';
} );

// Hide 2nd address line option in WooCommerce so Address is always 1 single line.
add_filter( 'pre_option_woocommerce_checkout_address_2_field', static function () {
	return 'hidden';
} );

// Default country is always Vietnam (VN).
add_filter( 'woocommerce_countries_base_country', static function () { return 'VN'; } );
add_filter( 'default_checkout_billing_country', static function () { return 'VN'; } );
add_filter( 'default_checkout_shipping_country', static function () { return 'VN'; } );
add_filter( 'woocommerce_customer_get_billing_country', static function ( $value ) { return $value ? $value : 'VN'; } );
add_filter( 'woocommerce_customer_get_shipping_country', static function ( $value ) { return $value ? $value : 'VN'; } );
add_filter( 'woocommerce_my_account_edit_address_field_value', static function ( $value, $key ) {
	if ( in_array( $key, array( 'billing_country', 'shipping_country' ), true ) && empty( $value ) ) {
		return 'VN';
	}
	return $value;
}, 10, 2 );

/**
 * Shared field ordering & Vietnam 2025 dropdown definition:
 *  1. Địa chỉ email * (priority 10)
 *  2. Họ và tên người nhận * (priority 20)
 *  3. Số điện thoại * (priority 30 — dưới Họ và tên người nhận)
 *  4. Địa chỉ * (priority 40 — 1 dòng duy nhất)
 *  5. Tỉnh / Thành phố * (priority 50 — chọn Thành phố trước, dropdown select cho phép gõ tìm kiếm)
 *  6. Phường / Xã * (priority 60 — gắn với Thành phố đã chọn, dropdown select cho phép gõ tìm kiếm)
 *  7. Quốc gia / Khu vực * (priority 70 — dưới Thành phố & Phường/Xã)
 */
add_filter( 'woocommerce_default_address_fields', static function ( $fields ) {
	unset( $fields['postcode'], $fields['last_name'], $fields['company'], $fields['address_2'], $fields['state'] );

	if ( isset( $fields['first_name'] ) ) {
		$fields['first_name']['label']        = 'Họ và tên người nhận';
		$fields['first_name']['placeholder']  = 'Nhập đầy đủ họ và tên (VD: Nguyễn Thị Lan)';
		$fields['first_name']['autocomplete'] = 'name';
		$fields['first_name']['class']        = array( 'form-row-wide' );
		$fields['first_name']['priority']     = 20;
	}
	if ( isset( $fields['address_1'] ) ) {
		$fields['address_1']['label']       = 'Địa chỉ';
		$fields['address_1']['placeholder'] = 'Số nhà, tên đường...';
		$fields['address_1']['class']       = array( 'form-row-wide' );
		$fields['address_1']['priority']    = 40;
	}
	if ( isset( $fields['city'] ) ) {
		$fields['city']['label']    = 'Tỉnh / Thành phố';
		$fields['city']['required'] = true;
		$fields['city']['type']     = 'select';
		$fields['city']['class']    = array( 'form-row-wide', 'nexxi-city-field' );
		$fields['city']['options']  = nexxi_kids_vn_provinces_options();
		$fields['city']['priority'] = 50;
	}
	$fields['ward'] = array(
		'label'    => 'Phường / Xã',
		'required' => true,
		'type'     => 'select',
		'class'    => array( 'form-row-wide', 'nexxi-ward-field' ),
		'options'  => nexxi_kids_vn_wards_options(),
		'priority' => 60,
	);
	if ( isset( $fields['country'] ) ) {
		$fields['country']['type']     = 'hidden';
		$fields['country']['label']    = '';
		$fields['country']['default']  = 'VN';
		$fields['country']['required'] = false;
		$fields['country']['class']    = array( 'nexxi-country-hidden' );
		$fields['country']['priority'] = 70;
	}
	return $fields;
}, 20 );

// Keep priorities & hidden fields consistent in WooCommerce's frontend country locale JS (wc-address-i18n).
add_filter( 'woocommerce_get_country_locale', static function ( $locale ) {
	foreach ( array_keys( $locale ) as $country ) {
		$locale[ $country ]['postcode']  = array( 'required' => false, 'hidden' => true );
		$locale[ $country ]['state']     = array( 'required' => false, 'hidden' => true );
		$locale[ $country ]['address_2'] = array( 'required' => false, 'hidden' => true );
		$locale[ $country ]['first_name']['priority'] = 20;
		$locale[ $country ]['phone']['priority']      = 30;
		$locale[ $country ]['address_1']['priority']  = 40;
		$locale[ $country ]['city']['priority']       = 50;
		$locale[ $country ]['ward']['priority']       = 60;
		$locale[ $country ]['country']['priority']    = 70;
	}
	$locale['VN'] = array(
		'first_name' => array( 'label' => 'Họ và tên người nhận', 'autocomplete' => 'name', 'priority' => 20, 'required' => true ),
		'phone'      => array( 'label' => 'Số điện thoại', 'priority' => 30, 'required' => true ),
		'address_1'  => array( 'label' => 'Địa chỉ', 'placeholder' => 'Số nhà, tên đường...', 'priority' => 40, 'required' => true ),
		'address_2'  => array( 'required' => false, 'hidden' => true ),
		'city'       => array( 'label' => 'Tỉnh / Thành phố', 'priority' => 50, 'required' => true ),
		'ward'       => array( 'label' => 'Phường / Xã', 'priority' => 60, 'required' => true ),
		'country'    => array( 'label' => 'Quốc gia / Khu vực', 'priority' => 70, 'required' => true ),
		'postcode'   => array( 'required' => false, 'hidden' => true ),
		'state'      => array( 'required' => false, 'hidden' => true ),
	);
	return $locale;
}, 20 );

// Billing fields: enforce exact field types, options, and priorities.
add_filter( 'woocommerce_billing_fields', static function ( $fields ) {
	unset( $fields['billing_postcode'], $fields['billing_last_name'], $fields['billing_company'], $fields['billing_address_2'], $fields['billing_state'] );

	$uid       = get_current_user_id();
	$saved_city = $uid ? (string) get_user_meta( $uid, 'billing_city', true ) : '';
	$saved_ward = $uid ? (string) get_user_meta( $uid, 'billing_ward', true ) : '';

	if ( isset( $fields['billing_email'] ) ) {
		$fields['billing_email']['required']    = true;
		$fields['billing_email']['label']       = 'Địa chỉ email';
		$fields['billing_email']['placeholder'] = 'Nhập email để nhận xác nhận đơn hàng & hỗ trợ sau bán hàng';
		$fields['billing_email']['description'] = 'Dùng để gửi xác nhận đơn hàng, thông tin giao hàng và hỗ trợ đổi trả sau bán hàng (nếu phát sinh).';
		$fields['billing_email']['class']       = array( 'form-row-wide' );
		$fields['billing_email']['priority']    = 10;
	}
	if ( isset( $fields['billing_first_name'] ) ) {
		$fields['billing_first_name']['required']     = true;
		$fields['billing_first_name']['label']        = 'Họ và tên người nhận';
		$fields['billing_first_name']['placeholder']  = 'Nhập đầy đủ họ và tên (VD: Nguyễn Thị Lan)';
		$fields['billing_first_name']['autocomplete'] = 'name';
		$fields['billing_first_name']['class']        = array( 'form-row-wide' );
		$fields['billing_first_name']['priority']     = 20;
	}
	$fields['billing_phone'] = array(
		'label'        => 'Số điện thoại',
		'placeholder'  => 'Ví dụ: 0942 958 091',
		'required'     => true,
		'type'         => 'tel',
		'class'        => array( 'form-row-wide' ),
		'validate'     => array( 'phone' ),
		'autocomplete' => 'tel',
		'priority'     => 30,
	);
	if ( isset( $fields['billing_address_1'] ) ) {
		$fields['billing_address_1']['required']    = true;
		$fields['billing_address_1']['label']       = 'Địa chỉ';
		$fields['billing_address_1']['placeholder'] = 'Số nhà, tên đường...';
		$fields['billing_address_1']['class']       = array( 'form-row-wide' );
		$fields['billing_address_1']['priority']    = 40;
	}
	$fields['billing_city'] = array(
		'label'    => 'Tỉnh / Thành phố',
		'required' => true,
		'type'     => 'select',
		'class'    => array( 'form-row-wide', 'nexxi-city-field' ),
		'options'  => nexxi_kids_vn_provinces_options( $saved_city ),
		'default'  => $saved_city,
		'priority' => 50,
	);
	$fields['billing_ward'] = array(
		'label'    => 'Phường / Xã',
		'required' => true,
		'type'     => 'select',
		'class'    => array( 'form-row-wide', 'nexxi-ward-field' ),
		'options'  => nexxi_kids_vn_wards_options( $saved_city, $saved_ward ),
		'default'  => $saved_ward,
		'priority' => 60,
	);
	if ( isset( $fields['billing_country'] ) ) {
		$fields['billing_country']['type']     = 'hidden';
		$fields['billing_country']['label']    = '';
		$fields['billing_country']['default']  = 'VN';
		$fields['billing_country']['required'] = false;
		$fields['billing_country']['class']    = array( 'nexxi-country-hidden' );
		$fields['billing_country']['priority'] = 70;
	}
	return $fields;
}, 99 );

// Shipping fields: keep in sync with billing fields.
add_filter( 'woocommerce_shipping_fields', static function ( $fields ) {
	unset( $fields['shipping_postcode'], $fields['shipping_last_name'], $fields['shipping_company'], $fields['shipping_address_2'], $fields['shipping_state'] );

	$uid        = get_current_user_id();
	$saved_city = $uid ? (string) get_user_meta( $uid, 'shipping_city', true ) : '';
	$saved_ward = $uid ? (string) get_user_meta( $uid, 'shipping_ward', true ) : '';

	if ( isset( $fields['shipping_first_name'] ) ) {
		$fields['shipping_first_name']['label']        = 'Họ và tên người nhận';
		$fields['shipping_first_name']['placeholder']  = 'Nhập đầy đủ họ và tên (VD: Nguyễn Thị Lan)';
		$fields['shipping_first_name']['autocomplete'] = 'name';
		$fields['shipping_first_name']['class']        = array( 'form-row-wide' );
		$fields['shipping_first_name']['priority']     = 20;
	}
	$fields['shipping_phone'] = array(
		'label'        => 'Số điện thoại',
		'required'     => true,
		'type'         => 'tel',
		'class'        => array( 'form-row-wide' ),
		'validate'     => array( 'phone' ),
		'autocomplete' => 'tel',
		'priority'     => 30,
	);
	if ( isset( $fields['shipping_address_1'] ) ) {
		$fields['shipping_address_1']['label']       = 'Địa chỉ';
		$fields['shipping_address_1']['placeholder'] = 'Số nhà, tên đường...';
		$fields['shipping_address_1']['class']       = array( 'form-row-wide' );
		$fields['shipping_address_1']['priority']    = 40;
	}
	$fields['shipping_city'] = array(
		'label'    => 'Tỉnh / Thành phố',
		'required' => true,
		'type'     => 'select',
		'class'    => array( 'form-row-wide', 'nexxi-city-field' ),
		'options'  => nexxi_kids_vn_provinces_options( $saved_city ),
		'default'  => $saved_city,
		'priority' => 50,
	);
	$fields['shipping_ward'] = array(
		'label'    => 'Phường / Xã',
		'required' => true,
		'type'     => 'select',
		'class'    => array( 'form-row-wide', 'nexxi-ward-field' ),
		'options'  => nexxi_kids_vn_wards_options( $saved_city, $saved_ward ),
		'default'  => $saved_ward,
		'priority' => 60,
	);
	if ( isset( $fields['shipping_country'] ) ) {
		$fields['shipping_country']['type']     = 'hidden';
		$fields['shipping_country']['label']    = '';
		$fields['shipping_country']['default']  = 'VN';
		$fields['shipping_country']['required'] = false;
		$fields['shipping_country']['class']    = array( 'nexxi-country-hidden' );
		$fields['shipping_country']['priority'] = 70;
	}
	return $fields;
}, 99 );

// My Account → Edit Address (/tai-khoan/edit-address/{billing|shipping}): enforce same order & dropdowns.
add_filter( 'woocommerce_address_to_edit', static function ( $address, $load_address ) {
	$load_address = in_array( $load_address, array( 'billing', 'shipping' ), true ) ? $load_address : 'billing';
	unset(
		$address[ $load_address . '_postcode' ],
		$address[ $load_address . '_last_name' ],
		$address[ $load_address . '_company' ],
		$address[ $load_address . '_address_2' ],
		$address[ $load_address . '_state' ]
	);

	$uid        = get_current_user_id();
	$saved_city = $uid ? (string) get_user_meta( $uid, $load_address . '_city', true ) : '';
	$saved_ward = $uid ? (string) get_user_meta( $uid, $load_address . '_ward', true ) : '';

	if ( isset( $address[ $load_address . '_first_name' ] ) ) {
		$address[ $load_address . '_first_name' ]['autocomplete'] = 'name';
		$address[ $load_address . '_first_name' ]['priority']     = 20;
	}

	$phone_key = $load_address . '_phone';
	$address[ $phone_key ] = array(
		'label'        => 'Số điện thoại',
		'required'     => true,
		'type'         => 'tel',
		'class'        => array( 'form-row-wide' ),
		'validate'     => array( 'phone' ),
		'autocomplete' => 'tel',
		'priority'     => 30,
		'value'        => $uid ? get_user_meta( $uid, $phone_key, true ) : '',
	);

	if ( isset( $address[ $load_address . '_address_1' ] ) ) {
		$address[ $load_address . '_address_1' ]['label']       = 'Địa chỉ';
		$address[ $load_address . '_address_1' ]['placeholder'] = 'Số nhà, tên đường...';
		$address[ $load_address . '_address_1' ]['priority']    = 40;
	}

	$city_key = $load_address . '_city';
	$address[ $city_key ] = array(
		'label'    => 'Tỉnh / Thành phố',
		'required' => true,
		'type'     => 'select',
		'class'    => array( 'form-row-wide', 'nexxi-city-field' ),
		'options'  => nexxi_kids_vn_provinces_options( $saved_city ),
		'priority' => 50,
		'value'    => $saved_city,
	);

	$ward_key = $load_address . '_ward';
	$address[ $ward_key ] = array(
		'label'    => 'Phường / Xã',
		'required' => true,
		'type'     => 'select',
		'class'    => array( 'form-row-wide', 'nexxi-ward-field' ),
		'options'  => nexxi_kids_vn_wards_options( $saved_city, $saved_ward ),
		'priority' => 60,
		'value'    => $saved_ward,
	);

	$country_key = $load_address . '_country';
	if ( isset( $address[ $country_key ] ) ) {
		$address[ $country_key ]['type']     = 'hidden';
		$address[ $country_key ]['label']    = '';
		$address[ $country_key ]['default']  = 'VN';
		$address[ $country_key ]['value']    = 'VN';
		$address[ $country_key ]['required'] = false;
		$address[ $country_key ]['class']    = array( 'nexxi-country-hidden' );
		$address[ $country_key ]['priority'] = 70;
	}

	return $address;
}, 99, 2 );

/**
 * Checkout proxy field `billing_full_name`, fixed hidden `VN` country, explicit `billing_email` purpose note,
 * and privacy-safe `order_comments` guidance.
 */
add_filter( 'woocommerce_checkout_fields', static function ( $fields ) {
	if ( isset( $fields['billing'] ) && is_array( $fields['billing'] ) ) {
		unset( $fields['billing']['billing_first_name'], $fields['billing']['billing_last_name'] );
		$fields['billing']['billing_full_name'] = array(
			'label'        => 'Họ và tên người nhận',
			'placeholder'  => 'Nhập đầy đủ họ và tên (VD: Nguyễn Thị Lan)',
			'required'     => true,
			'type'         => 'text',
			'class'        => array( 'form-row-wide' ),
			'autocomplete' => 'name',
			'priority'     => 20,
		);
		if ( isset( $fields['billing']['billing_email'] ) ) {
			$fields['billing']['billing_email']['required']    = true;
			$fields['billing']['billing_email']['description'] = 'Dùng để gửi xác nhận đơn hàng, thông tin giao hàng và hỗ trợ đổi trả sau bán hàng (nếu phát sinh).';
		}
		if ( isset( $fields['billing']['billing_country'] ) ) {
			$fields['billing']['billing_country']['type']     = 'hidden';
			$fields['billing']['billing_country']['label']    = '';
			$fields['billing']['billing_country']['default']  = 'VN';
			$fields['billing']['billing_country']['required'] = false;
			$fields['billing']['billing_country']['class']    = array( 'nexxi-country-hidden' );
		}
	}
	if ( isset( $fields['shipping']['shipping_country'] ) ) {
		$fields['shipping']['shipping_country']['type']     = 'hidden';
		$fields['shipping']['shipping_country']['label']    = '';
		$fields['shipping']['shipping_country']['default']  = 'VN';
		$fields['shipping']['shipping_country']['required'] = false;
		$fields['shipping']['shipping_country']['class']    = array( 'nexxi-country-hidden' );
	}
	if ( isset( $fields['order']['order_comments'] ) ) {
		$fields['order']['order_comments']['placeholder'] = 'Chỉ ghi chú giao hàng (giờ nhận, gọi trước). Không nhập thông tin nhạy cảm hoặc họ tên, ngày sinh của bé.';
		$fields['order']['order_comments']['description'] = 'Chỉ ghi chú giao hàng (giờ nhận, gọi trước). Không nhập thông tin nhạy cảm hoặc họ tên, ngày sinh của bé.';
	}
	return $fields;
}, 99 );

add_filter( 'woocommerce_checkout_get_value', static function ( $value, $input ) {
	if ( 'billing_full_name' !== $input || '' !== trim( (string) $value ) ) {
		return $value;
	}
	$full = '';
	if ( function_exists( 'WC' ) && WC()->customer ) {
		$full = trim( WC()->customer->get_billing_first_name() . ' ' . WC()->customer->get_billing_last_name() );
	}
	if ( '' === $full && is_user_logged_in() ) {
		$u = wp_get_current_user();
		if ( $u instanceof WP_User && $u->exists() ) {
			$full = nexxi_kids_account_name( $u );
		}
	}
	return '' !== $full ? $full : $value;
}, 10, 2 );

add_filter( 'woocommerce_checkout_posted_data', static function ( $data ) {
	$raw_full = '';
	if ( isset( $data['billing_full_name'] ) && is_scalar( $data['billing_full_name'] ) ) {
		$raw_full = (string) $data['billing_full_name'];
	} elseif ( isset( $_POST['billing_full_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_full = sanitize_text_field( wp_unslash( $_POST['billing_full_name'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}
	$clean = preg_replace( '/\s+/u', ' ', $raw_full );
	$full  = trim( is_string( $clean ) ? $clean : $raw_full );

	if ( '' !== $full ) {
		$data['billing_first_name'] = $full;
		$data['billing_last_name']  = '';
		if ( empty( $data['ship_to_different_address'] ) ) {
			$data['shipping_first_name'] = $full;
			$data['shipping_last_name']  = '';
		}
	}
	// Domestic Vietnam store: always guarantee valid VN country code on checkout submission.
	$data['billing_country']  = 'VN';
	$data['shipping_country'] = 'VN';
	return $data;
}, 5 );

add_action( 'woocommerce_checkout_create_order', static function ( WC_Order $order, $data ) {
	$raw_full = '';
	if ( is_array( $data ) && isset( $data['billing_full_name'] ) && is_scalar( $data['billing_full_name'] ) ) {
		$raw_full = (string) $data['billing_full_name'];
	} elseif ( isset( $_POST['billing_full_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_full = sanitize_text_field( wp_unslash( $_POST['billing_full_name'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}
	$clean = preg_replace( '/\s+/u', ' ', $raw_full );
	$full  = trim( is_string( $clean ) ? $clean : $raw_full );

	if ( '' !== $full ) {
		$order->set_billing_first_name( $full );
		$order->set_billing_last_name( '' );
		if ( empty( $data['ship_to_different_address'] ) ) {
			$order->set_shipping_first_name( $full );
			$order->set_shipping_last_name( '' );
		}
	}
	if ( '' === trim( (string) $order->get_billing_country() ) ) {
		$order->set_billing_country( 'VN' );
	}
	if ( '' === trim( (string) $order->get_shipping_country() ) ) {
		$order->set_shipping_country( 'VN' );
	}
}, 5, 2 );

// Save Ward (Phường / Xã) into order meta and append to shipping/billing address_1 if not already present so Admin & POS see the full address.
add_action( 'woocommerce_checkout_create_order', static function ( WC_Order $order, $data ) {
	$ward = isset( $data['billing_ward'] ) ? sanitize_text_field( $data['billing_ward'] ) : ( isset( $_POST['billing_ward'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_ward'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( '' !== $ward ) {
		$order->update_meta_data( '_billing_ward', $ward );
		$order->update_meta_data( '_shipping_ward', $ward );
		$addr1 = trim( (string) $order->get_billing_address_1() );
		if ( '' !== $addr1 && false === mb_stripos( $addr1, $ward ) ) {
			$full_line = $addr1 . ', ' . $ward;
			$order->set_billing_address_1( $full_line );
			$order->set_shipping_address_1( $full_line );
		}
	}
}, 20, 2 );

/**
 * Output interactive Vietnam 2025 Searchable Select (Tỉnh/Thành phố -> Phường/Xã) & Checkout field order script.
 */
function nexxi_kids_vn_address_script() {
	if ( ! ( ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_account_page' ) && is_account_page() ) ) ) {
		return;
	}
	$vn_data = nexxi_kids_vn_addresses_2025();
	if ( empty( $vn_data ) ) {
		return;
	}
	?>
	<style id="nexxi-checkout-field-helpers" data-no-optimize="1">
	#billing_country_field, #shipping_country_field, .nexxi-country-hidden { display: none !important; }
	#billing_email_field .description, #order_comments_field .description {
		display: block !important;
		margin-top: 6px;
		font-size: 12px;
		line-height: 1.45;
		color: #5b5d67;
		font-style: normal;
	}
	</style>
	<script data-no-optimize="1" data-no-defer="1">
	(function() {
		window.NexxiVNAddresses2025 = <?php echo wp_json_encode( $vn_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); ?>;

		function foldVN(str) {
			if (!str) return '';
			return String(str)
				.toLowerCase()
				.normalize('NFD')
				.replace(/[\u0300-\u036f]/g, '')
				.replace(/đ/g, 'd')
				.replace(/\s+/g, ' ')
				.trim();
		}

		function findProvince(cityName) {
			if (!cityName || !Array.isArray(window.NexxiVNAddresses2025)) return null;
			var target = foldVN(cityName);
			for (var i = 0; i < window.NexxiVNAddresses2025.length; i++) {
				var p = window.NexxiVNAddresses2025[i];
				if (p && p.name && foldVN(p.name) === target) {
					return p;
				}
			}
			return null;
		}

		var openSSelect = null;

		function closeAllSSelect() {
			if (openSSelect) {
				openSSelect.classList.remove('is-open');
				openSSelect = null;
			}
		}

		document.addEventListener('click', function(e) {
			if (openSSelect && !openSSelect.contains(e.target)) {
				closeAllSSelect();
			}
		});

		function destroyWCSelect2(selectEl) {
			if (!selectEl || !window.jQuery) return;
			try {
				var $el = window.jQuery(selectEl);
				if ($el.hasClass('select2-hidden-accessible') && typeof $el.select2 === 'function') {
					$el.select2('destroy');
				}
				var nextS2 = selectEl.parentNode ? selectEl.parentNode.querySelector('.select2-container') : null;
				if (nextS2 && nextS2.parentNode) {
					nextS2.parentNode.removeChild(nextS2);
				}
			} catch (err) {}
		}

		function createOrUpdateSearchableSelect(selectEl, opts) {
			if (!selectEl) return null;
			opts = opts || {};
			destroyWCSelect2(selectEl);
			selectEl.classList.add('nexxi-sselect-native-hidden');

			var wrapper = selectEl._nexxiSSelect;
			if (!wrapper || !wrapper.parentNode) {
				wrapper = document.createElement('div');
				wrapper.className = 'nexxi-sselect';

				var trigger = document.createElement('button');
				trigger.type = 'button';
				trigger.className = 'nexxi-sselect__trigger';
				trigger.innerHTML = '<span class="nexxi-sselect__label"></span><span class="nexxi-sselect__arrow"><span class="material-symbols-outlined" style="font-size:20px;">expand_more</span></span>';

				var popover = document.createElement('div');
				popover.className = 'nexxi-sselect__popover';
				popover.innerHTML =
					'<div class="nexxi-sselect__search-wrap">' +
						'<span class="material-symbols-outlined nexxi-sselect__search-icon">search</span>' +
						'<input type="text" class="nexxi-sselect__search" autocomplete="off" placeholder="' + (opts.searchPlaceholder || 'Gõ tên để tìm kiếm...') + '">' +
					'</div>' +
					'<ul class="nexxi-sselect__list" role="listbox"></ul>';

				wrapper.appendChild(trigger);
				wrapper.appendChild(popover);
				selectEl.parentNode.insertBefore(wrapper, selectEl.nextSibling);
				selectEl._nexxiSSelect = wrapper;

				var searchInput = popover.querySelector('.nexxi-sselect__search');
				var listEl = popover.querySelector('.nexxi-sselect__list');

				trigger.addEventListener('click', function(e) {
					e.preventDefault();
					e.stopPropagation();

					if (wrapper.classList.contains('is-locked')) {
						if (typeof wrapper._onLockedClick === 'function') {
							wrapper._onLockedClick();
						}
						return;
					}

					if (wrapper.classList.contains('is-open')) {
						closeAllSSelect();
						return;
					}

					closeAllSSelect();
					wrapper.classList.add('is-open');
					openSSelect = wrapper;
					searchInput.value = '';
					wrapper._renderList('');
					setTimeout(function() {
						searchInput.focus();
					}, 20);
				});

				searchInput.addEventListener('click', function(e) {
					e.stopPropagation();
				});

				searchInput.addEventListener('input', function() {
					wrapper._renderList(searchInput.value);
				});

				searchInput.addEventListener('keydown', function(e) {
					if (e.key === 'Escape') {
						closeAllSSelect();
						trigger.focus();
					} else if (e.key === 'Enter') {
						e.preventDefault();
						var firstOpt = listEl.querySelector('.nexxi-sselect__option');
						if (firstOpt) {
							firstOpt.click();
						}
					}
				});
			}

			var triggerEl = wrapper.querySelector('.nexxi-sselect__trigger');
			var labelEl = wrapper.querySelector('.nexxi-sselect__label');
			var listEl = wrapper.querySelector('.nexxi-sselect__list');
			var searchInputEl = wrapper.querySelector('.nexxi-sselect__search');
			if (opts.searchPlaceholder && searchInputEl) {
				searchInputEl.placeholder = opts.searchPlaceholder;
			}
			wrapper._onLockedClick = opts.onLockedClick || null;

			wrapper._syncDisplay = function() {
				var isLocked = !!opts.locked;
				wrapper.classList.toggle('is-locked', isLocked);
				var selectedOpt = selectEl.options[selectEl.selectedIndex];
				var val = selectEl.value;
				var txt = selectedOpt ? selectedOpt.textContent : '';
				if (!val) {
					labelEl.textContent = txt || opts.placeholder || '-- Chọn --';
					triggerEl.classList.add('is-placeholder');
				} else {
					labelEl.textContent = txt;
					triggerEl.classList.remove('is-placeholder');
				}
			};

			wrapper._renderList = function(query) {
				while (listEl.firstChild) {
					listEl.removeChild(listEl.firstChild);
				}
				var q = foldVN(query || '');
				var count = 0;
				var currentVal = selectEl.value;

				for (var i = 0; i < selectEl.options.length; i++) {
					var o = selectEl.options[i];
					if (!o.value) continue;
					var text = o.textContent || o.value;
					if (q && foldVN(text).indexOf(q) === -1) {
						continue;
					}
					count++;
					var li = document.createElement('li');
					li.className = 'nexxi-sselect__option' + (o.value === currentVal ? ' is-selected' : '');
					li.setAttribute('data-value', o.value);
					li.textContent = text;
					li.addEventListener('click', function(ev) {
						ev.stopPropagation();
						var chosen = this.getAttribute('data-value') || '';
						selectEl.value = chosen;
						selectEl.setAttribute('data-selected-city', chosen);
						selectEl.setAttribute('data-selected-ward', chosen);
						wrapper._syncDisplay();
						closeAllSSelect();
						selectEl.dispatchEvent(new Event('change', { bubbles: true }));
						if (window.jQuery) {
							window.jQuery(selectEl).trigger('change');
						}
					});
					listEl.appendChild(li);
				}

				if (count === 0) {
					var emptyLi = document.createElement('li');
					emptyLi.className = 'nexxi-sselect__empty';
					emptyLi.textContent = 'Không tìm thấy kết quả phù hợp';
					listEl.appendChild(emptyLi);
				}
			};

			wrapper._syncDisplay();
			return wrapper;
		}

		window.nexxiSyncWardDropdown = function(citySelectId, wardSelectId, preferredWard) {
			var cityEl = document.getElementById(citySelectId);
			var wardEl = document.getElementById(wardSelectId);
			if (!cityEl || !wardEl) return;

			var currentCity = cityEl.value || cityEl.getAttribute('data-selected-city') || '';
			if (currentCity && !cityEl.value) {
				cityEl.value = currentCity;
			}
			var currentWard = (typeof preferredWard === 'string') ? preferredWard : (wardEl.value || wardEl.getAttribute('data-selected-ward') || '');
			var prov = findProvince(currentCity);

			while (wardEl.firstChild) {
				wardEl.removeChild(wardEl.firstChild);
			}

			var placeholder = document.createElement('option');
			placeholder.value = '';
			placeholder.textContent = prov ? '-- Chọn Phường / Xã --' : '-- Vui lòng chọn Tỉnh / Thành phố trước --';
			wardEl.appendChild(placeholder);

			if (prov && Array.isArray(prov.wards)) {
				for (var i = 0; i < prov.wards.length; i++) {
					var w = prov.wards[i];
					var opt = document.createElement('option');
					opt.value = w;
					opt.textContent = w;
					if (currentWard && foldVN(w) === foldVN(currentWard)) {
						opt.selected = true;
					}
					wardEl.appendChild(opt);
				}
			} else {
				wardEl.value = '';
			}

			createOrUpdateSearchableSelect(cityEl, {
				placeholder: '-- Chọn Tỉnh / Thành phố --',
				searchPlaceholder: 'Gõ tên Tỉnh / Thành phố để tìm nhanh...',
				locked: false
			});

			createOrUpdateSearchableSelect(wardEl, {
				placeholder: prov ? '-- Chọn Phường / Xã --' : '-- Vui lòng chọn Tỉnh / Thành phố trước --',
				searchPlaceholder: prov ? ('Gõ tên Phường / Xã thuộc ' + prov.name + '...') : 'Vui lòng chọn Tỉnh / Thành phố trước',
				locked: !prov,
				onLockedClick: function() {
					if (cityEl._nexxiSSelect) {
						var cityTrigger = cityEl._nexxiSSelect.querySelector('.nexxi-sselect__trigger');
						if (cityTrigger) {
							cityTrigger.classList.add('nexxi-field-highlight-pulse');
							setTimeout(function() {
								cityTrigger.classList.remove('nexxi-field-highlight-pulse');
							}, 600);
							cityTrigger.click();
						}
					} else {
						cityEl.focus();
					}
				}
			});
		};

		function bindCityWardPair(citySelectId, wardSelectId) {
			var cityEl = document.getElementById(citySelectId);
			var wardEl = document.getElementById(wardSelectId);
			if (!cityEl || !wardEl) return;

			if (!cityEl.getAttribute('data-nexxi-bound')) {
				cityEl.setAttribute('data-nexxi-bound', '1');
				cityEl.addEventListener('change', function() {
					cityEl.setAttribute('data-selected-city', cityEl.value);
					wardEl.setAttribute('data-selected-ward', '');
					window.nexxiSyncWardDropdown(citySelectId, wardSelectId, '');
				});
			}

			window.nexxiSyncWardDropdown(citySelectId, wardSelectId);
		}

		function enforceCheckoutFieldOrder() {
			var prefixes = ['billing', 'shipping'];
			for (var p = 0; p < prefixes.length; p++) {
				var pre = prefixes[p];
				var wrapper = document.querySelector('.woocommerce-' + pre + '-fields__field-wrapper');
				if (!wrapper) continue;

				var addr2 = document.getElementById(pre + '_address_2_field');
				if (addr2 && addr2.parentNode) {
					addr2.parentNode.removeChild(addr2);
				}

				var order = [
					pre + '_email_field',
					pre + '_full_name_field',
					pre + '_first_name_field',
					pre + '_phone_field',
					pre + '_address_1_field',
					pre + '_city_field',
					pre + '_ward_field',
					pre + '_country_field'
				];
				for (var i = 0; i < order.length; i++) {
					var fieldRow = document.getElementById(order[i]);
					if (fieldRow && fieldRow.parentNode === wrapper) {
						wrapper.appendChild(fieldRow);
					}
				}
			}
		}

		function bindFullNameHint() {
			var input = document.getElementById('billing_full_name') || document.getElementById('billing_first_name');
			if (!input || input.getAttribute('data-nexxi-name-hint-bound')) return;
			input.setAttribute('data-nexxi-name-hint-bound', '1');

			var host = (input.closest && input.closest('.woocommerce-input-wrapper')) || input.parentNode;
			if (!host) return;
			var hint = host.querySelector('.nexxi-fullname-hint');
			if (!hint) {
				hint = document.createElement('p');
				hint.className = 'nexxi-fullname-hint';
				hint.style.cssText = 'display:none;margin:6px 0 0;font-size:12.5px;line-height:1.45;color:#ae3115;font-weight:600;';
				hint.textContent = 'Mẹ nhớ nhập đầy đủ Họ và Tên (VD: Nguyễn Thị Lan) để shipper giao hàng chính xác nhé!';
				host.appendChild(hint);
			}

			var checkHint = function() {
				var val = (input.value || '').trim();
				var isSingleWord = val !== '' && !/\s+/.test(val);
				hint.style.display = isSingleWord ? 'block' : 'none';
			};

			input.addEventListener('blur', checkHint);
			input.addEventListener('change', checkHint);
			input.addEventListener('input', function() {
				var val = (input.value || '').trim();
				if (val === '' || /\s+/.test(val)) {
					hint.style.display = 'none';
				}
			});
		}

		function initAll() {
			enforceCheckoutFieldOrder();
			bindFullNameHint();
			bindCityWardPair('billing_city', 'billing_ward');
			bindCityWardPair('shipping_city', 'shipping_ward');
			bindCityWardPair('nexxi-addr-city', 'nexxi-addr-ward');
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', initAll);
		} else {
			initAll();
		}

		if (window.jQuery) {
			window.jQuery(document.body).on('country_to_state_changing updated_checkout wc_address_i18n_ready', function() {
				setTimeout(initAll, 0);
			});
		}
	})();
	</script>
	<?php
}
add_action( 'wp_footer', 'nexxi_kids_vn_address_script', 30 );

/* ------------------------------------------------------------------ Guest Checkout Auto-Account, Existing Account Linking & Member Points */

// 1. Always allow guest checkout & disable WC's built-in checkout registration check so existing emails never trigger a blocking error.
// Keep WooCommerce's native `woocommerce_order_received_verify_known_shoppers` enabled so freshly placed guest orders still view
// the Thank You page within the session/grace period while leaked or stale order-received URLs require email verification.
add_filter( 'pre_option_woocommerce_enable_guest_checkout', static function () {
	return 'yes';
} );
add_filter( 'woocommerce_checkout_registration_enabled', '__return_false', 999 );
add_filter( 'woocommerce_checkout_registration_required', '__return_false', 999 );

// 2. Ensure COD ("Thanh toán khi nhận hàng (COD)") is enabled when no payment gateway is active.
add_action( 'init', static function () {
	if ( '1' !== get_option( 'nexxi_cod_auto_enabled_v1' ) ) {
		$cod = get_option( 'woocommerce_cod_settings', array() );
		if ( ! is_array( $cod ) || empty( $cod['enabled'] ) || 'yes' !== $cod['enabled'] ) {
			$cod = is_array( $cod ) ? $cod : array();
			$cod['enabled']            = 'yes';
			$cod['title']              = 'Thanh toán khi nhận hàng (COD)';
			$cod['description']        = 'Ba mẹ được kiểm tra sản phẩm trước khi thanh toán tiền mặt cho shipper.';
			$cod['instructions']       = 'Thanh toán tiền mặt cho nhân viên giao hàng sau khi kiểm tra sản phẩm.';
			$cod['enable_for_methods'] = array();
			$cod['enable_for_virtual'] = 'yes';
			update_option( 'woocommerce_cod_settings', $cod, true );
		}
		update_option( 'nexxi_cod_auto_enabled_v1', '1', true );
	}
}, 20 );

add_filter( 'woocommerce_available_payment_gateways', static function ( $available_gateways ) {
	if ( ! empty( $available_gateways ) ) {
		return $available_gateways;
	}
	if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
		$all = WC()->payment_gateways()->payment_gateways();
		if ( isset( $all['cod'] ) ) {
			$all['cod']->enabled        = 'yes';
			$all['cod']->title          = $all['cod']->title ? $all['cod']->title : 'Thanh toán khi nhận hàng (COD)';
			$all['cod']->description    = $all['cod']->description ? $all['cod']->description : 'Ba mẹ được kiểm tra sản phẩm trước khi thanh toán tiền mặt cho shipper.';
			$available_gateways['cod'] = $all['cod'];
		}
	}
	return $available_gateways;
}, 999 );

/**
 * Normalize a Vietnamese/international phone number to digits (converts leading 84 -> 0).
 *
 * @param string $phone Raw phone string.
 * @return string Normalized digits string.
 */
function nexxi_kids_normalize_phone( $phone ) {
	$digits = preg_replace( '/\D+/', '', (string) $phone );
	if ( '' === $digits ) {
		return '';
	}
	if ( 0 === strpos( $digits, '84' ) && strlen( $digits ) >= 11 ) {
		$digits = '0' . substr( $digits, 2 );
	}
	return $digits;
}

/**
 * Find an existing WordPress user by email address OR phone number.
 *
 * @param string $email Customer email.
 * @param string $phone Customer phone.
 * @return WP_User|null Matched user or null if neither email nor phone exists in the system.
 */
function nexxi_kids_find_user_by_email_or_phone( $email, $phone ) {
	global $wpdb;
	$email = sanitize_email( (string) $email );
	if ( '' !== $email ) {
		$user = get_user_by( 'email', $email );
		if ( $user instanceof WP_User ) {
			return $user;
		}
		$user = get_user_by( 'login', $email );
		if ( $user instanceof WP_User ) {
			return $user;
		}
	}

	$raw_phone     = trim( (string) $phone );
	$compact_phone = preg_replace( '/\s+/', '', $raw_phone );
	$norm_phone    = nexxi_kids_normalize_phone( $raw_phone );

	if ( '' !== $norm_phone && strlen( $norm_phone ) >= 8 ) {
		foreach ( array_unique( array_filter( array( $raw_phone, $compact_phone, $norm_phone ) ) ) as $login_candidate ) {
			$user = get_user_by( 'login', $login_candidate );
			if ( $user instanceof WP_User ) {
				return $user;
			}
		}

		// Fast exact match in usermeta first.
		$uid = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT user_id FROM {$wpdb->usermeta}
				 WHERE meta_key IN ('nexxi_phone_normalized', 'billing_phone', 'shipping_phone', 'phone_number')
				   AND meta_value IN (%s, %s, %s)
				 ORDER BY user_id ASC
				 LIMIT 1",
				$norm_phone,
				$compact_phone,
				$raw_phone
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $uid > 0 ) {
			$u = get_userdata( $uid );
			if ( $u instanceof WP_User ) {
				return $u;
			}
		}

		// Fallback normalized scan in case stored phone had spaces, dots, or +84 prefix.
		$rows = $wpdb->get_results(
			"SELECT user_id, meta_value FROM {$wpdb->usermeta}
			 WHERE meta_key IN ('billing_phone', 'shipping_phone', 'phone_number')
			   AND meta_value != ''"
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $rows ) {
			foreach ( $rows as $row ) {
				if ( nexxi_kids_normalize_phone( $row->meta_value ) === $norm_phone ) {
					$u = get_userdata( (int) $row->user_id );
					if ( $u instanceof WP_User ) {
						update_user_meta( $u->ID, 'nexxi_phone_normalized', $norm_phone );
						return $u;
					}
				}
			}
		}
	}

	return null;
}

/**
 * Sync order delivery & contact information into the matched or newly created user profile & address book.
 *
 * @param int      $user_id WordPress user ID.
 * @param WC_Order $order   WooCommerce order.
 */
function nexxi_kids_sync_order_to_user_profile( $user_id, WC_Order $order ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return;
	}
	$recipient  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
	$raw_phone  = trim( (string) $order->get_billing_phone() );
	$norm_phone = nexxi_kids_normalize_phone( $raw_phone );
	$email      = sanitize_email( $order->get_billing_email() );
	$country    = $order->get_billing_country() ? $order->get_billing_country() : 'VN';
	$city       = trim( (string) $order->get_billing_city() );
	$ward       = trim( (string) $order->get_meta( '_billing_ward' ) );
	if ( '' === $ward && ! empty( $_POST['billing_ward'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ward = sanitize_text_field( wp_unslash( $_POST['billing_ward'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}
	$addr1      = trim( (string) $order->get_billing_address_1() );
	if ( '' !== $ward && '' !== $addr1 ) {
		$suffix = ', ' . $ward;
		if ( substr( strtolower( $addr1 ), -strlen( strtolower( $suffix ) ) ) === strtolower( $suffix ) ) {
			$addr1 = trim( substr( $addr1, 0, -strlen( $suffix ) ) );
		}
	}

	if ( '' !== $norm_phone ) {
		update_user_meta( $user_id, 'nexxi_phone_normalized', $norm_phone );
	}
	if ( '' !== $raw_phone && '' === (string) get_user_meta( $user_id, 'billing_phone', true ) ) {
		update_user_meta( $user_id, 'billing_phone', $raw_phone );
		update_user_meta( $user_id, 'shipping_phone', $raw_phone );
	}
	if ( '' !== $ward ) {
		update_user_meta( $user_id, 'billing_ward', $ward );
		update_user_meta( $user_id, 'shipping_ward', $ward );
	}
	if ( '' !== $email && '' === (string) get_user_meta( $user_id, 'billing_email', true ) ) {
		update_user_meta( $user_id, 'billing_email', $email );
	}

	$book = get_user_meta( $user_id, 'nexxi_address_book', true );
	$book = is_array( $book ) ? array_values( $book ) : array();

	if ( '' !== $recipient && '' !== $addr1 ) {
		$matched_idx = null;
		foreach ( $book as $idx => $b ) {
			if (
				isset( $b['address_1'], $b['city'] ) &&
				0 === strcasecmp( trim( (string) $b['address_1'] ), $addr1 ) &&
				0 === strcasecmp( trim( (string) $b['city'] ), $city )
			) {
				$matched_idx = $idx;
				break;
			}
		}
		if ( null === $matched_idx ) {
			$is_first = empty( $book );
			$entry    = array(
				'id'         => 'addr_' . strtolower( wp_generate_password( 8, false, false ) ),
				'label'      => $is_first ? 'Nhà riêng' : 'Địa chỉ nhận hàng',
				'recipient'  => $recipient,
				'phone'      => $raw_phone,
				'country'    => $country,
				'city'       => $city,
				'ward'       => $ward,
				'address_1'  => $addr1,
				'address_2'  => '',
				'is_default' => $is_first,
			);
			$book[] = $entry;
			nexxi_kids_save_address_book( $user_id, $book );
		} else {
			$old_recipient = isset( $book[ $matched_idx ]['recipient'] ) ? trim( (string) $book[ $matched_idx ]['recipient'] ) : '';
			$old_words     = '' !== $old_recipient ? ( preg_split( '/\s+/u', $old_recipient ) ?: array() ) : array();
			$new_words     = preg_split( '/\s+/u', $recipient ) ?: array();
			$book_changed  = false;

			if ( $old_recipient !== $recipient && ( '' === $old_recipient || count( $new_words ) >= count( $old_words ) ) ) {
				$book[ $matched_idx ]['recipient'] = $recipient;
				$book_changed                      = true;

				$u = get_userdata( $user_id );
				if ( $u instanceof WP_User ) {
					$cur_first = trim( (string) $u->first_name );
					if ( '' === $cur_first || $cur_first === $old_recipient ) {
						update_user_meta( $user_id, 'first_name', $recipient );
						update_user_meta( $user_id, 'billing_first_name', $recipient );
						update_user_meta( $user_id, 'shipping_first_name', $recipient );
						if ( '' === trim( (string) $u->display_name ) || $u->display_name === $old_recipient ) {
							wp_update_user( array( 'ID' => $user_id, 'display_name' => $recipient ) );
						}
					}
				}
			}
			if ( '' !== $ward && empty( $book[ $matched_idx ]['ward'] ) ) {
				$book[ $matched_idx ]['ward'] = $ward;
				$book_changed                 = true;
			}
			if ( $book_changed ) {
				nexxi_kids_save_address_book( $user_id, $book );
			}
		}
	}
}

// Validate required Checkout fields (Name, Phone, Email, Address, City) before order creation.
add_action( 'woocommerce_after_checkout_validation', static function ( $data, $errors ) {
	$email = isset( $data['billing_email'] ) ? sanitize_email( $data['billing_email'] ) : '';
	$phone = isset( $data['billing_phone'] ) ? nexxi_kids_normalize_phone( $data['billing_phone'] ) : '';
	if ( '' === $email || ! is_email( $email ) ) {
		$errors->add( 'billing_email_required', 'Vui lòng nhập địa chỉ Email hợp lệ để nhận thông tin đơn hàng.' );
	}
	if ( '' === $phone || strlen( $phone ) < 8 ) {
		$errors->add( 'billing_phone_required', 'Vui lòng nhập Số điện thoại nhận hàng hợp lệ.' );
	}
}, 10, 2 );

/**
 * Main Checkout handler:
 * - Logged-in user -> link order to current authenticated account and sync saved address profile.
 * - Guest checkout -> keep strictly as a Guest Order (never auto-create accounts with phone-as-password,
 *   never disclose existing member emails, and never mutate another user's profile without authentication).
 *
 * @param int           $order_id    Order ID.
 * @param array         $posted_data Posted checkout data.
 * @param WC_Order|null $order       Order object.
 */
function nexxi_kids_handle_checkout_account_and_points( $order_id, $posted_data = array(), $order = null ) {
	if ( ! $order instanceof WC_Order ) {
		$order = wc_get_order( $order_id );
	}
	if ( ! $order instanceof WC_Order ) {
		return;
	}
	if ( 'yes' === (string) $order->get_meta( '_nexxi_checkout_account_processed' ) ) {
		return;
	}

	// Case 1: Customer is already logged in when placing the order.
	if ( is_user_logged_in() ) {
		$uid = get_current_user_id();
		if ( (int) $order->get_customer_id() !== $uid ) {
			$order->set_customer_id( $uid );
		}
		nexxi_kids_sync_order_to_user_profile( $uid, $order );
		$order->update_meta_data( '_nexxi_checkout_account_status', 'logged_in' );
		$order->update_meta_data( '_nexxi_checkout_account_processed', 'yes' );
		$order->save();
		return;
	}

	// Case 2 & 3 (Guest checkout): keep strictly as Guest Order without disclosing account existence
	// or auto-creating accounts using weak phone-number passwords.
	$order->update_meta_data( '_nexxi_checkout_account_status', 'guest_order' );
	$order->update_meta_data( '_nexxi_checkout_account_processed', 'yes' );
	$order->save();

	if ( function_exists( 'wc_add_notice' ) ) {
		wc_add_notice(
			'Đơn hàng đã được đặt thành công. Nếu bạn đã có tài khoản NEXXI Club, vui lòng đăng nhập để theo dõi đơn hàng.',
			'success'
		);
	}
}
add_action( 'woocommerce_checkout_order_processed', 'nexxi_kids_handle_checkout_account_and_points', 10, 3 );
add_action( 'woocommerce_store_api_checkout_order_processed', 'nexxi_kids_handle_checkout_account_and_points', 10, 1 );

/**
 * Render polite NEXXI Club invitation banner on the Order Received (Thank You) page for guest checkouts
 * without disclosing existing member emails or auto-generated passwords.
 *
 * @param int $order_id Order ID.
 */
function nexxi_kids_render_thankyou_account_banner( $order_id ) {
	static $rendered = array();
	$order_id = (int) $order_id;
	if ( $order_id <= 0 || isset( $rendered[ $order_id ] ) ) {
		return;
	}
	$order = wc_get_order( $order_id );
	if ( ! $order instanceof WC_Order ) {
		return;
	}
	$rendered[ $order_id ] = true;

	$status = (string) $order->get_meta( '_nexxi_checkout_account_status' );
	if ( is_user_logged_in() || 'logged_in' === $status ) {
		return;
	}

	$account_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/tai-khoan/' );
	?>
	<div class="nexxi-thankyou-account-banner mb-space-lg p-space-lg rounded-2xl bg-gradient-to-r from-secondary-fixed/80 via-surface-container-lowest to-primary-fixed/50 border-2 border-secondary shadow-md">
		<div class="flex flex-col md:flex-row md:items-center justify-between gap-space-md">
			<div class="flex items-start gap-space-md">
				<span class="w-12 h-12 rounded-full bg-secondary text-on-secondary flex items-center justify-center shrink-0 shadow-sm mt-0.5">
					<span class="material-symbols-outlined text-[26px]">verified_user</span>
				</span>
				<div class="space-y-1.5">
					<div class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full bg-secondary text-on-secondary font-label-sm text-label-sm font-bold uppercase tracking-wider">
						<span>Thành Viên NEXXI Club</span>
					</div>
					<p class="font-title-md text-title-md text-primary font-bold leading-relaxed m-0">
						Đơn hàng #<?php echo esc_html( $order->get_order_number() ); ?> đã được đặt thành công!
					</p>
					<p class="font-body-sm text-body-sm text-on-surface-variant m-0">
						Nếu bạn đã có tài khoản NEXXI Club, vui lòng đăng nhập để theo dõi đơn hàng. Hoặc đăng ký tài khoản bằng đúng email đặt hàng và xác thực email để tự động đồng bộ lịch sử đơn hàng vào NEXXI Club.
					</p>
				</div>
			</div>
			<a href="<?php echo esc_url( $account_url ); ?>" class="inline-flex items-center justify-center gap-2 bg-primary hover:bg-primary-container text-on-primary px-space-lg py-3.5 rounded-full font-label-lg text-label-lg font-bold shadow-md transition-all shrink-0 no-underline">
				<span class="material-symbols-outlined text-[20px]">account_circle</span>
				<span>Đăng nhập / Tạo tài khoản</span>
			</a>
		</div>
	</div>
	<?php
}
add_action( 'woocommerce_before_thankyou', 'nexxi_kids_render_thankyou_account_banner', 5 );
add_action( 'woocommerce_thankyou', 'nexxi_kids_render_thankyou_account_banner', 5 );

/* ------------------------------------------------------------------ Login & Registration Enhancements (Email or Phone Login) */

/**
 * Helper: build user-facing error when a legacy auto-created phone-password account must reset password.
 *
 * @return WP_Error
 */
function nexxi_kids_legacy_password_reset_error() {
	return new WP_Error(
		'nexxi_password_reset_required',
		sprintf(
			'Vì lý do bảo mật dữ liệu cá nhân, tài khoản từng được tạo nhanh bằng số điện thoại cần thiết lập mật khẩu mới. Vui lòng nhấn <a href="%s" style="text-decoration:underline;font-weight:700;">Quên mật khẩu</a> để đặt mật khẩu an toàn qua email.',
			esc_url( wp_lostpassword_url() )
		)
	);
}

// Allow customers to log in using their Email OR Phone number with their real password,
// while strictly blocking legacy auto-created phone-password accounts until password reset.
add_filter( 'authenticate', static function ( $user, $username, $password ) {
	if ( $user instanceof WP_User ) {
		$legacy_flag = (string) get_user_meta( $user->ID, 'nexxi_auto_created_phone_pass', true );
		if ( in_array( $legacy_flag, array( '1', 'reset_required' ), true ) && ! user_can( $user->ID, 'manage_options' ) ) {
			if ( '1' === $legacy_flag ) {
				wp_set_password( wp_generate_password( 24, true, true ), $user->ID );
				update_user_meta( $user->ID, 'nexxi_auto_created_phone_pass', 'reset_required' );
			}
			return nexxi_kids_legacy_password_reset_error();
		}
		return $user;
	}

	$username = trim( (string) $username );
	$password = (string) $password;
	if ( '' === $username || '' === $password ) {
		return $user;
	}

	$candidate = nexxi_kids_find_user_by_email_or_phone(
		is_email( $username ) ? $username : '',
		! is_email( $username ) ? $username : ''
	);
	if ( ! $candidate instanceof WP_User ) {
		return $user;
	}

	$legacy_flag = (string) get_user_meta( $candidate->ID, 'nexxi_auto_created_phone_pass', true );
	if ( in_array( $legacy_flag, array( '1', 'reset_required' ), true ) && ! user_can( $candidate->ID, 'manage_options' ) ) {
		if ( '1' === $legacy_flag ) {
			wp_set_password( wp_generate_password( 24, true, true ), $candidate->ID );
			update_user_meta( $candidate->ID, 'nexxi_auto_created_phone_pass', 'reset_required' );
		}
		return nexxi_kids_legacy_password_reset_error();
	}

	if ( wp_check_password( $password, $candidate->user_pass, $candidate->ID ) ) {
		return $candidate;
	}

	return $user;
}, 30, 3 );

// Clear legacy password-reset flag, mark email verified (user proved mailbox ownership via reset link),
// and automatically sync past guest orders placed with that verified email.
function nexxi_kids_handle_verified_password_reset( $user ) {
	static $handled = array();
	if ( ! $user instanceof WP_User || ! $user->exists() ) {
		return;
	}
	$uid = (int) $user->ID;
	if ( isset( $handled[ $uid ] ) ) {
		return;
	}
	$handled[ $uid ] = true;

	delete_user_meta( $uid, 'nexxi_auto_created_phone_pass' );
	if ( nexxi_kids_mark_email_verified( $user ) ) {
		nexxi_kids_sync_verified_email_past_orders( $uid );
	}
}

add_action( 'after_password_reset', 'nexxi_kids_handle_verified_password_reset', 10, 1 );
add_action( 'woocommerce_customer_reset_password', 'nexxi_kids_handle_verified_password_reset', 10, 1 );

add_action( 'woocommerce_save_account_details', static function ( $user_id ) {
	$user_id = (int) $user_id;
	if ( ! empty( $_POST['password_1'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		delete_user_meta( $user_id, 'nexxi_auto_created_phone_pass' );
	}
	$user = get_userdata( $user_id );
	if ( $user instanceof WP_User && ! nexxi_kids_is_email_verified( $user ) ) {
		$verified_addr = nexxi_kids_normalize_email( (string) get_user_meta( $user_id, 'nexxi_email_verified_addr', true ) );
		if ( '' !== $verified_addr && ! hash_equals( $verified_addr, nexxi_kids_normalize_email( $user->user_email ) ) ) {
			nexxi_kids_clear_email_verification( $user_id );
			nexxi_kids_send_email_verification( $user_id );
		}
	}
}, 20, 1 );

/* ------------------------------------------------------------------ Verified-Email Past Guest Orders Sync (Zero Enumeration / Zero IDOR) */

/**
 * Normalize an email address for constant-time comparisons.
 *
 * @param string $email Raw email address.
 * @return string
 */
function nexxi_kids_normalize_email( $email ) {
	return strtolower( trim( sanitize_email( (string) $email ) ) );
}

/**
 * Determine whether a user's CURRENT email address has been cryptographically verified.
 *
 * @param WP_User|int $user WordPress user object or ID.
 * @return bool
 */
function nexxi_kids_is_email_verified( $user ) {
	if ( is_numeric( $user ) ) {
		$user = get_userdata( (int) $user );
	}
	if ( ! $user instanceof WP_User || ! $user->exists() ) {
		return false;
	}
	$current_email = nexxi_kids_normalize_email( $user->user_email );
	if ( '' === $current_email || ! is_email( $current_email ) ) {
		return false;
	}
	$flag          = (string) get_user_meta( $user->ID, 'nexxi_email_verified', true );
	$verified_addr = nexxi_kids_normalize_email( (string) get_user_meta( $user->ID, 'nexxi_email_verified_addr', true ) );
	return '1' === $flag && '' !== $verified_addr && hash_equals( $verified_addr, $current_email );
}

/**
 * Mark a user's current email address as verified and consume any pending verification token.
 *
 * @param WP_User $user WordPress user object.
 * @return bool
 */
function nexxi_kids_mark_email_verified( WP_User $user ) {
	$email = nexxi_kids_normalize_email( $user->user_email );
	if ( '' === $email || ! is_email( $email ) ) {
		return false;
	}
	update_user_meta( $user->ID, 'nexxi_email_verified', '1' );
	update_user_meta( $user->ID, 'nexxi_email_verified_addr', $email );
	update_user_meta( $user->ID, 'nexxi_email_verified_at', current_time( 'mysql' ) );
	delete_user_meta( $user->ID, '_nexxi_email_verify_token' );
	return true;
}

/**
 * Clear email verification flags and pending token (e.g. when user changes their email address).
 *
 * @param int $user_id WordPress user ID.
 */
function nexxi_kids_clear_email_verification( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return;
	}
	delete_user_meta( $user_id, 'nexxi_email_verified' );
	delete_user_meta( $user_id, 'nexxi_email_verified_addr' );
	delete_user_meta( $user_id, '_nexxi_email_verify_token' );
}

/**
 * Send a one-time cryptographic email verification link (24h expiry, SHA-256 stored hash, rate-limited 1/60s & 5/hour).
 *
 * @param int $user_id WordPress user ID.
 * @return array{sent:bool,code:string,message:string,wait?:int}
 */
function nexxi_kids_send_email_verification( $user_id ) {
	static $sent_this_request = array();

	$user_id = (int) $user_id;
	$user    = get_userdata( $user_id );
	$hotline = function_exists( 'nexxi_kids_setting' ) ? nexxi_kids_setting( 'nexxi_kids_hotline' ) : '0942 958 091';

	if ( ! $user instanceof WP_User || ! $user->exists() ) {
		return array(
			'sent'    => false,
			'code'    => 'invalid_user',
			'message' => 'Không tìm thấy tài khoản hợp lệ để gửi email xác thực.',
		);
	}

	$norm_email = nexxi_kids_normalize_email( $user->user_email );
	if ( '' === $norm_email || ! is_email( $norm_email ) ) {
		return array(
			'sent'    => false,
			'code'    => 'invalid_email',
			'message' => 'Địa chỉ email tài khoản chưa hợp lệ. Vui lòng cập nhật email trong mục Thông tin cá nhân.',
		);
	}

	if ( nexxi_kids_is_email_verified( $user ) ) {
		return array(
			'sent'    => false,
			'code'    => 'already_verified',
			'message' => 'Email tài khoản của bạn đã được xác thực.',
		);
	}

	if ( isset( $sent_this_request[ $user_id ] ) ) {
		return $sent_this_request[ $user_id ];
	}

	$now        = time();
	$rate_state = get_user_meta( $user_id, '_nexxi_email_verify_rate', true );
	$rate_state = is_array( $rate_state ) ? $rate_state : array();
	$last_sent  = isset( $rate_state['last_sent'] ) ? (int) $rate_state['last_sent'] : 0;
	$timestamps = isset( $rate_state['timestamps'] ) && is_array( $rate_state['timestamps'] ) ? $rate_state['timestamps'] : array();
	$timestamps = array_values(
		array_filter(
			array_map( 'intval', $timestamps ),
			static function ( $ts ) use ( $now ) {
				return $ts > ( $now - HOUR_IN_SECONDS ) && $ts <= $now;
			}
		)
	);

	if ( $last_sent > 0 && ( $now - $last_sent ) < 60 ) {
		$wait = max( 1, 60 - ( $now - $last_sent ) );
		return array(
			'sent'    => false,
			'code'    => 'rate_limit_minute',
			'wait'    => $wait,
			'message' => sprintf( 'Bạn vừa yêu cầu gửi email xác thực. Vui lòng chờ %d giây rồi thử lại nhé.', $wait ),
		);
	}

	if ( count( $timestamps ) >= 5 ) {
		return array(
			'sent'    => false,
			'code'    => 'rate_limit_hour',
			'message' => sprintf( 'Bạn đã yêu cầu gửi email xác thực quá 5 lần trong 1 giờ. Vui lòng kiểm tra hộp thư (kể cả Spam/Quảng cáo), chờ 1 giờ sau hoặc liên hệ Hotline/Zalo %s để được hỗ trợ.', $hotline ),
		);
	}

	try {
		$raw_token = bin2hex( random_bytes( 32 ) );
	} catch ( Exception $e ) {
		$raw_token = wp_generate_password( 48, false, false );
	}

	update_user_meta(
		$user_id,
		'_nexxi_email_verify_token',
		array(
			'hash'       => hash( 'sha256', $raw_token ),
			'email'      => $norm_email,
			'expires_at' => $now + DAY_IN_SECONDS,
			'created_at' => $now,
		)
	);

	$timestamps[] = $now;
	update_user_meta(
		$user_id,
		'_nexxi_email_verify_rate',
		array(
			'last_sent'  => $now,
			'timestamps' => $timestamps,
		)
	);

	$account_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/tai-khoan/' );
	$verify_url  = add_query_arg(
		array(
			'nexxi_verify_email' => '1',
			'uid'                => $user_id,
			'token'              => $raw_token,
		),
		$account_url
	);

	$display_name = nexxi_kids_account_name( $user );
	$legal_name   = function_exists( 'nexxi_kids_setting' ) ? nexxi_kids_setting( 'nexxi_kids_legal_name' ) : 'HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN';
	$tax_id       = function_exists( 'nexxi_kids_setting' ) ? nexxi_kids_setting( 'nexxi_kids_tax_id' ) : '079177011195';
	$address      = function_exists( 'nexxi_kids_setting' ) ? nexxi_kids_setting( 'nexxi_kids_address' ) : '40 Phan Chu Trinh, Phường Tân Sơn Nhì, Thành phố Hồ Chí Minh';
	$support_mail = function_exists( 'nexxi_kids_setting' ) ? nexxi_kids_setting( 'nexxi_kids_email' ) : 'nexxivinhomes@gmail.com';

	$subject = '[NEXXI Kids Fashion] Xác thực địa chỉ email tài khoản NEXXI Club';
	$body    = '<!DOCTYPE html><html lang="vi"><head><meta charset="UTF-8"></head><body style="margin:0;padding:24px;background:#fbf9f5;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;color:#1b1c1a;">'
		. '<div style="max-width:580px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #ece7df;">'
		. '<div style="background:#031444;padding:24px 28px;color:#ffffff;">'
		. '<div style="font-size:12px;letter-spacing:1.2px;text-transform:uppercase;color:#ffdad2;font-weight:700;">NEXXI Club · Xác Thực Bảo Mật</div>'
		. '<h1 style="margin:6px 0 0;font-size:20px;line-height:1.35;color:#ffffff;">Xác thực địa chỉ email của bạn</h1>'
		. '</div>'
		. '<div style="padding:28px;font-size:15px;line-height:1.65;color:#1b1c1a;">'
		. '<p style="margin:0 0 14px;">Xin chào <strong>' . esc_html( $display_name ) . '</strong>,</p>'
		. '<p style="margin:0 0 14px;">Cảm ơn bạn đã đăng ký tài khoản thành viên <strong>NEXXI Club</strong> tại <strong>NEXXI Kids Fashion</strong>. Vui lòng nhấn nút bên dưới để xác thực địa chỉ email <strong>' . esc_html( $user->user_email ) . '</strong> và tự động đồng bộ các đơn hàng bạn từng đặt bằng email này về tài khoản của mình:</p>'
		. '<div style="text-align:center;margin:24px 0;">'
		. '<a href="' . esc_url( $verify_url ) . '" style="display:inline-block;background:#fd6a49;color:#ffffff;text-decoration:none;font-weight:700;font-size:15px;padding:14px 28px;border-radius:999px;">Xác thực email ngay</a>'
		. '</div>'
		. '<p style="margin:0 0 12px;font-size:13px;color:#555b6e;">Liên kết xác thực có hiệu lực trong vòng <strong>24 giờ</strong> và chỉ sử dụng <strong>01 lần</strong>. Nếu nút bấm không hoạt động, vui lòng sao chép đường dẫn sau dán vào trình duyệt:</p>'
		. '<p style="margin:0 0 18px;font-size:12.5px;word-break:break-all;background:#f7f4ee;padding:10px 12px;border-radius:8px;color:#031444;">' . esc_html( $verify_url ) . '</p>'
		. '<p style="margin:0;font-size:13px;color:#555b6e;">Nếu bạn không thực hiện yêu cầu này, vui lòng bỏ qua email này — tài khoản và dữ liệu của bạn vẫn được bảo vệ an toàn.</p>'
		. '</div>'
		. '<div style="background:#f7f4ee;padding:18px 28px;font-size:12px;line-height:1.6;color:#555b6e;border-top:1px solid #ece7df;">'
		. '<strong style="color:#031444;">NEXXI Kids Fashion — ' . esc_html( $legal_name ) . '</strong><br>'
		. 'MST: ' . esc_html( $tax_id ) . ' · Địa chỉ: ' . esc_html( $address ) . '<br>'
		. 'Hotline/Zalo: ' . esc_html( $hotline ) . ' · Email: ' . esc_html( $support_mail )
		. '</div></div></body></html>';

	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	$sent    = wp_mail( $user->user_email, $subject, $body, $headers );

	if ( $sent ) {
		$result = array(
			'sent'    => true,
			'code'    => 'sent',
			'message' => 'Đã gửi email xác thực đến ' . $user->user_email . '. Vui lòng kiểm tra hộp thư (kể cả mục Spam/Quảng cáo) và nhấn liên kết xác thực trong vòng 24 giờ.',
		);
	} else {
		$result = array(
			'sent'    => false,
			'code'    => 'mail_failed',
			'message' => sprintf( 'Hệ thống tạm thời chưa thể gửi email xác thực (lỗi kết nối máy chủ thư). Vui lòng thử lại sau ít phút hoặc liên hệ Hotline/Zalo %s để được hỗ trợ ngay.', $hotline ),
		);
	}

	$sent_this_request[ $user_id ] = $result;
	return $result;
}

/**
 * Sync past guest orders (`customer_id = 0` matching exact billing_email) into a VERIFIED customer account.
 * Also awards member points idempotently for completed orders and refreshes cached CRM/WC stats.
 *
 * @param int $user_id WordPress user ID.
 * @return int Number of guest orders newly linked to the account.
 */
function nexxi_kids_sync_verified_email_past_orders( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return 0;
	}
	$user = get_userdata( $user_id );
	if ( ! $user instanceof WP_User || ! nexxi_kids_is_email_verified( $user ) ) {
		return 0;
	}
	if ( ! function_exists( 'wc_update_new_customer_past_orders' ) ) {
		return 0;
	}

	$linked_count = (int) wc_update_new_customer_past_orders( $user_id );

	if ( isset( $GLOBALS['nexxi_crm_order_stats'][ $user_id ] ) ) {
		unset( $GLOBALS['nexxi_crm_order_stats'][ $user_id ] );
	}
	if ( $linked_count > 0 ) {
		delete_user_meta( $user_id, '_order_count' );
		delete_user_meta( $user_id, '_money_spent' );
	}

	// Idempotently award member points for any completed orders belonging to this verified user not yet credited.
	if ( function_exists( 'wc_get_orders' ) ) {
		$completed_orders = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'status'      => array( 'wc-completed' ),
				'limit'       => 100,
				'orderby'     => 'date',
				'order'       => 'ASC',
			)
		);
		foreach ( (array) $completed_orders as $ord ) {
			if ( $ord instanceof WC_Order && 'yes' !== (string) $ord->get_meta( '_nexxi_points_awarded' ) ) {
				nexxi_kids_award_order_points( $ord, $user_id );
			}
		}

		// If newly linked guest orders exist and user's address book is still empty, hydrate from their latest linked order.
		if ( $linked_count > 0 ) {
			$existing_book = get_user_meta( $user_id, 'nexxi_address_book', true );
			if ( empty( $existing_book ) || ! is_array( $existing_book ) ) {
				$latest_orders = wc_get_orders(
					array(
						'customer_id' => $user_id,
						'limit'       => 1,
						'orderby'     => 'date',
						'order'       => 'DESC',
					)
				);
				if ( ! empty( $latest_orders ) && $latest_orders[0] instanceof WC_Order ) {
					nexxi_kids_sync_order_to_user_profile( $user_id, $latest_orders[0] );
				}
			}
		}
	}

	return $linked_count;
}

// Handle one-time cryptographic email verification link (?nexxi_verify_email=1&uid=...&token=...).
add_action( 'template_redirect', static function () {
	if ( is_admin() || empty( $_GET['nexxi_verify_email'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	nocache_headers();
	if ( ! headers_sent() ) {
		@header( 'X-LiteSpeed-Cache-Control: no-cache' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		@header( 'Referrer-Policy: no-referrer' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	$account_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/tai-khoan/' );
	$uid         = isset( $_GET['uid'] ) ? absint( wp_unslash( $_GET['uid'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$raw_token   = isset( $_GET['token'] ) ? trim( (string) wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	$is_valid = false;
	$user     = $uid > 0 ? get_userdata( $uid ) : null;
	if ( $user instanceof WP_User && $user->exists() && strlen( $raw_token ) >= 32 && strlen( $raw_token ) <= 128 ) {
		$stored = get_user_meta( $uid, '_nexxi_email_verify_token', true );
		if ( is_array( $stored ) && ! empty( $stored['hash'] ) && ! empty( $stored['email'] ) && ! empty( $stored['expires_at'] ) ) {
			if ( time() > (int) $stored['expires_at'] ) {
				delete_user_meta( $uid, '_nexxi_email_verify_token' );
			} else {
				$token_ok = hash_equals( (string) $stored['hash'], hash( 'sha256', $raw_token ) );
				$email_ok = hash_equals( nexxi_kids_normalize_email( (string) $stored['email'] ), nexxi_kids_normalize_email( $user->user_email ) );
				$is_valid = $token_ok && $email_ok;
			}
		}
	}

	if ( ! $is_valid ) {
		if ( is_user_logged_in() && function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( 'Liên kết xác thực email không hợp lệ hoặc đã hết hạn (24 giờ). Vui lòng nhấn "Gửi lại email xác thực" để nhận liên kết mới.', 'error' );
			wp_safe_redirect( $account_url );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'nexxi_email_verified', 'invalid', $account_url ) );
		exit;
	}

	nexxi_kids_mark_email_verified( $user );
	$synced_count = nexxi_kids_sync_verified_email_past_orders( $user->ID );

	// Zero Auto-Login & Zero Enumeration: only display sync count if the visitor is already logged into THIS exact account.
	if ( is_user_logged_in() && get_current_user_id() === (int) $user->ID ) {
		if ( function_exists( 'wc_add_notice' ) ) {
			if ( $synced_count > 0 ) {
				wc_add_notice(
					sprintf( 'Xác thực email thành công! Hệ thống đã tự động đồng bộ %d đơn hàng đặt trước đó về tài khoản NEXXI Club của bạn.', $synced_count ),
					'success'
				);
			} else {
				wc_add_notice(
					'Xác thực email thành công! Các đơn hàng đặt bằng email này sẽ luôn được tự động đồng bộ về tài khoản NEXXI Club của bạn.',
					'success'
				);
			}
		}
		wp_safe_redirect( $account_url );
		exit;
	}

	if ( is_user_logged_in() && function_exists( 'wc_add_notice' ) ) {
		wc_add_notice( 'Xác thực email hoàn tất! Vui lòng đăng nhập đúng tài khoản tương ứng để theo dõi lịch sử đơn hàng.', 'success' );
		wp_safe_redirect( $account_url );
		exit;
	}

	wp_safe_redirect( add_query_arg( 'nexxi_email_verified', '1', $account_url ) );
	exit;
}, 5 );

// Handle logged-in Dashboard POST actions: Resend verification email OR manually trigger verified-email order sync.
add_action( 'template_redirect', static function () {
	if ( is_admin() || ! is_user_logged_in() || 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : '' ) ) {
		return;
	}
	$account_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/tai-khoan/' );

	if ( ! empty( $_POST['nexxi_resend_email_verify'] ) ) {
		if ( ! isset( $_POST['nexxi_email_verify_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nexxi_email_verify_nonce'] ) ), 'nexxi_email_verify_action' ) ) {
			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang và thử lại.', 'error' );
			}
			wp_safe_redirect( $account_url );
			exit;
		}
		$res = nexxi_kids_send_email_verification( get_current_user_id() );
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( $res['message'], $res['sent'] ? 'success' : 'error' );
		}
		wp_safe_redirect( $account_url );
		exit;
	}

	if ( ! empty( $_POST['nexxi_sync_verified_orders'] ) ) {
		if ( ! isset( $_POST['nexxi_sync_orders_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nexxi_sync_orders_nonce'] ) ), 'nexxi_sync_orders_action' ) ) {
			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang và thử lại.', 'error' );
			}
			wp_safe_redirect( $account_url );
			exit;
		}
		$uid = get_current_user_id();
		if ( ! nexxi_kids_is_email_verified( $uid ) ) {
			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( 'Vui lòng xác thực địa chỉ email trước khi đồng bộ đơn hàng cũ.', 'error' );
			}
			wp_safe_redirect( $account_url );
			exit;
		}
		$synced = nexxi_kids_sync_verified_email_past_orders( $uid );
		if ( function_exists( 'wc_add_notice' ) ) {
			if ( $synced > 0 ) {
				wc_add_notice( sprintf( 'Đã đồng bộ thêm %d đơn hàng đặt bằng email đã xác thực về tài khoản của bạn!', $synced ), 'success' );
			} else {
				wc_add_notice( 'Không phát hiện thêm đơn hàng vãng lai mới nào cho email này. Lịch sử đơn hàng của bạn đã được cập nhật đầy đủ.', 'notice' );
			}
		}
		wp_safe_redirect( $account_url );
		exit;
	}
}, 6 );

// Auto-sync any new guest orders placed with a verified email whenever the verified member logs in.
add_action( 'wp_login', static function ( $user_login, $user ) {
	if ( $user instanceof WP_User && ! user_can( $user, 'manage_options' ) && nexxi_kids_is_email_verified( $user ) ) {
		nexxi_kids_sync_verified_email_past_orders( $user->ID );
	}
}, 20, 2 );

// Revoke email verification & send a new verification email if a user changes their email address.
add_action( 'profile_update', static function ( $user_id, $old_user_data ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 || ! $old_user_data instanceof WP_User ) {
		return;
	}
	$new_user = get_userdata( $user_id );
	if ( ! $new_user instanceof WP_User ) {
		return;
	}
	$old_email = nexxi_kids_normalize_email( $old_user_data->user_email );
	$new_email = nexxi_kids_normalize_email( $new_user->user_email );
	if ( '' === $new_email || hash_equals( $old_email, $new_email ) ) {
		return;
	}

	nexxi_kids_clear_email_verification( $user_id );
	$res = nexxi_kids_send_email_verification( $user_id );
	if ( ! is_admin() && function_exists( 'wc_add_notice' ) ) {
		wc_add_notice(
			$res['sent']
				? 'Bạn vừa thay đổi địa chỉ email. Vui lòng kiểm tra hộp thư email mới (kể cả Spam/Quảng cáo) và nhấn liên kết xác thực trong 24 giờ để tiếp tục đồng bộ đơn hàng.'
				: $res['message'],
			$res['sent'] ? 'notice' : 'error'
		);
	}
}, 20, 2 );

/* ------------------------------------------------------------------ One-time Idempotent P0 Privacy & Security DB Migration */

/**
 * Run once to:
 * 1. Rotate weak phone-number passwords on all legacy auto-created accounts (`nexxi_auto_created_phone_pass = '1'`)
 *    and require secure password reset via email (`reset_required`).
 * 2. Purge plaintext phone-password order meta (`_nexxi_created_account_phone`) from both postmeta and HPOS wc_orders_meta.
 * 3. Purge all children profile meta (`nexxi_baby_name`, `nexxi_baby_birthday`, `nexxi_baby_gender`) from wp_usermeta.
 */
function nexxi_kids_run_p0_privacy_migration_20261224() {
	if ( 'done' === get_option( 'nexxi_p0_privacy_migration_20261224' ) ) {
		return;
	}
	if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}
	if ( get_transient( 'nexxi_p0_privacy_migration_lock' ) ) {
		return;
	}
	set_transient( 'nexxi_p0_privacy_migration_lock', '1', 60 );

	global $wpdb;

	// 1. Rotate passwords for every legacy auto-created phone-password customer account.
	$legacy_uids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s",
			'nexxi_auto_created_phone_pass',
			'1'
		)
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	foreach ( (array) $legacy_uids as $raw_uid ) {
		$uid = (int) $raw_uid;
		if ( $uid <= 0 || user_can( $uid, 'manage_options' ) ) {
			continue;
		}
		wp_set_password( wp_generate_password( 24, true, true ), $uid );
		update_user_meta( $uid, 'nexxi_auto_created_phone_pass', 'reset_required' );
		if ( class_exists( 'WP_Session_Tokens' ) ) {
			$sessions = WP_Session_Tokens::get_instance( $uid );
			if ( $sessions ) {
				$sessions->destroy_all();
			}
		}
	}

	// 2. Delete plaintext `_nexxi_created_account_phone` meta from postmeta & HPOS wc_orders_meta (if present).
	$wpdb->delete(
		$wpdb->postmeta,
		array( 'meta_key' => '_nexxi_created_account_phone' ),
		array( '%s' )
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

	$hpos_meta_table = $wpdb->prefix . 'wc_orders_meta';
	$hpos_exists     = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hpos_meta_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	if ( $hpos_exists === $hpos_meta_table ) {
		$wpdb->delete(
			$hpos_meta_table,
			array( 'meta_key' => '_nexxi_created_account_phone' ),
			array( '%s' )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	// 3. Purge all legacy baby profile metadata from wp_usermeta (Option A).
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->usermeta} WHERE meta_key IN (%s, %s, %s)",
			'nexxi_baby_name',
			'nexxi_baby_birthday',
			'nexxi_baby_gender'
		)
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

	update_option( 'nexxi_p0_privacy_migration_20261224', 'done', true );
	delete_transient( 'nexxi_p0_privacy_migration_lock' );
}
add_action( 'init', 'nexxi_kids_run_p0_privacy_migration_20261224', 25 );

// Enforce explicit opt-in consent checkbox (#reg-terms) on /tai-khoan/ registration form (no pre-ticked consent).
add_filter( 'woocommerce_registration_errors', static function ( $errors ) {
	if ( isset( $_POST['register'] ) && empty( $_POST['nexxi_reg_terms'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$errors->add(
			'nexxi_reg_terms_required',
			'Vui lòng tích xác nhận từ đủ 18 tuổi và đồng ý với Điều khoản sử dụng & Chính sách bảo mật trước khi đăng ký tài khoản.'
		);
	}
	return $errors;
}, 20, 1 );

// Save name, phone number, explicit registration consent log, and trigger email verification on /tai-khoan/.
add_action( 'woocommerce_created_customer', static function ( $customer_id ) {
	$raw_reg_name = '';
	if ( ! empty( $_POST['nexxi_reg_fullname'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_reg_name = sanitize_text_field( wp_unslash( $_POST['nexxi_reg_fullname'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	} elseif ( ! empty( $_POST['billing_first_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_reg_name = sanitize_text_field( wp_unslash( $_POST['billing_first_name'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}
	if ( '' !== $raw_reg_name ) {
		$clean_reg = preg_replace( '/\s+/u', ' ', $raw_reg_name );
		$name      = trim( is_string( $clean_reg ) ? $clean_reg : $raw_reg_name );
		if ( '' !== $name ) {
			update_user_meta( $customer_id, 'first_name', $name );
			update_user_meta( $customer_id, 'billing_first_name', $name );
			update_user_meta( $customer_id, 'shipping_first_name', $name );
			wp_update_user( array( 'ID' => $customer_id, 'display_name' => $name ) );
		}
	}
	if ( ! empty( $_POST['billing_phone'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$phone = sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		update_user_meta( $customer_id, 'billing_phone', $phone );
		update_user_meta( $customer_id, 'shipping_phone', $phone );
		update_user_meta( $customer_id, 'nexxi_phone_normalized', nexxi_kids_normalize_phone( $phone ) );
	}

	// Record auditable consent log (Điều 9 K3 Luật 91/2025/QH15) with salted SHA-256 IP hash.
	if ( ! empty( $_POST['nexxi_reg_terms'] ) || isset( $_POST['register'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$client_ip = '';
		if ( class_exists( 'WC_Geolocation' ) && method_exists( 'WC_Geolocation', 'get_ip_address' ) ) {
			$client_ip = (string) WC_Geolocation::get_ip_address();
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$client_ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		$policy_ver = defined( 'NEXXI_CONSENT_POLICY_VERSION' ) ? NEXXI_CONSENT_POLICY_VERSION : '2.3';
		update_user_meta(
			$customer_id,
			'nexxi_reg_consent_log',
			array(
				'version'     => $policy_ver,
				'purpose'     => 'account_registration',
				'accepted'    => true,
				'accepted_at' => current_time( 'mysql' ),
				'ip_hash'     => hash( 'sha256', wp_salt( 'auth' ) . '|' . $client_ip ),
			)
		);
		if ( function_exists( 'nexxi_consent_record_server_log' ) ) {
			nexxi_consent_record_server_log(
				array(
					'user_id'        => (int) $customer_id,
					'action'         => 'form_submit',
					'source'         => 'registration',
					'purpose'        => 'account_registration',
					'accepted'       => 1,
					'policy_version' => $policy_ver,
					'meta'           => array(
						'page_path' => '/tai-khoan/',
					),
				)
			);
		}
	}

	// Never sync past guest orders before email ownership is verified!
	// Send a one-time cryptographic verification link (24h expiry) and show a generic notice without enumerating orders.
	nexxi_kids_clear_email_verification( $customer_id );
	$verify_res = nexxi_kids_send_email_verification( $customer_id );
	if ( function_exists( 'wc_add_notice' ) ) {
		if ( $verify_res['sent'] ) {
			wc_add_notice(
				'Đăng ký tài khoản NEXXI Club thành công! Vui lòng kiểm tra hộp thư email (kể cả mục Spam/Quảng cáo) và nhấn liên kết xác thực trong 24 giờ để đồng bộ các đơn hàng đặt trước đây.',
				'success'
			);
		} else {
			wc_add_notice( $verify_res['message'], 'notice' );
		}
	}
}, 20 );


