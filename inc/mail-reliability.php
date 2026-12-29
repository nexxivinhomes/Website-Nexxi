<?php
/**
 * NEXXI Kids Fashion — Email Reliability, PII-Safe Failure Logging & Localized DSAR Confirmation Emails.
 *
 * Features:
 *  1. PII-safe email masking (`nexxi_mail_mask_email`) and error text redaction (`nexxi_mail_redact_pii`).
 *  2. Captures `wp_mail_failed` errors into `nexxi_mail_error_log` (autoload=false, capped at 50 entries, zero plaintext PII)
 *     and exposes `$GLOBALS['nexxi_last_mail_error']` for synchronous failure detection in DSAR handlers.
 *  3. Displays a dismissible WP Admin notice (`manage_options` only) when mail failures occurred in the past 72 hours.
 *  4. Sets default sender name `'NEXXI Kids Fashion'` only when WordPress defaults to `'WordPress'` (priority 5 so SMTP
 *     plugins such as FluentSMTP can override cleanly).
 *  5. Localizes WordPress Core Personal Data Export / Erasure confirmation emails into branded Vietnamese while preserving
 *     all guaranteed WordPress Core placeholders (`###CONFIRM_URL###`, `###SITENAME###`, `###SITEURL###`).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'NEXXI_MAIL_ERROR_LOG_OPT' ) ) {
	define( 'NEXXI_MAIL_ERROR_LOG_OPT', 'nexxi_mail_error_log' );
}
if ( ! defined( 'NEXXI_MAIL_ERROR_LOG_MAX' ) ) {
	define( 'NEXXI_MAIL_ERROR_LOG_MAX', 50 );
}

/**
 * Mask an email address for safe logging & Zalo alerts (e.g. `nexxivinhomes@gmail.com` -> `nex***@gmail.com`).
 * Handles short local parts (<= 3 chars) safely without exposing the full address.
 *
 * @param string $email Raw email address.
 * @return string Masked email address or empty string if invalid.
 */
function nexxi_mail_mask_email( $email ) {
	$email = trim( (string) $email );
	if ( '' === $email || false === strpos( $email, '@' ) ) {
		return '';
	}
	list( $local, $domain ) = explode( '@', $email, 2 );
	$local  = trim( $local );
	$domain = trim( $domain );
	if ( '' === $local || '' === $domain ) {
		return '';
	}
	$len = strlen( $local );
	if ( $len > 3 ) {
		return substr( $local, 0, 3 ) . '***@' . $domain;
	}
	if ( $len >= 2 ) {
		return substr( $local, 0, 1 ) . '***@' . $domain;
	}
	return '***@' . $domain;
}

/**
 * Redact emails, phone numbers, credentials, and URL tokens from mail error messages/subjects before storing or alerting.
 *
 * @param string $text    Raw text string.
 * @param int    $max_len Maximum UTF-8 character length.
 * @return string Redacted plain text.
 */
function nexxi_mail_redact_pii( $text, $max_len = 220 ) {
	$str = wp_strip_all_tags( (string) $text );
	$str = (string) preg_replace( '/[\r\n\t]+/', ' ', $str );
	$str = (string) preg_replace( '/\s{2,}/', ' ', trim( $str ) );
	if ( '' === $str ) {
		return '';
	}

	// 1. Mask email addresses.
	$str = (string) preg_replace_callback(
		'/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
		static function ( $m ) {
			$masked = nexxi_mail_mask_email( $m[0] );
			return '' !== $masked ? $masked : '[email-da-an]';
		},
		$str
	);

	// 2a. Redact HTTP Authorization headers (Basic / Bearer / Digest / OAuth / Token + credential).
	$str = (string) preg_replace(
		'/\b((?:proxy-)?authorization)\s*[:=]\s*(?:basic|bearer|digest|oauth|token)\s+(?:"[^"]*"|\'[^\']*\'|[^\s;,\'"]+)/i',
		'$1: [da-an]',
		$str
	);

	// 2b. Redact SMTP AUTH PLAIN / LOGIN / XOAUTH2 / CRAM-MD5 base64 payloads.
	$str = (string) preg_replace(
		'/\b(AUTH\s+(?:PLAIN|LOGIN|XOAUTH2|CRAM-MD5))\s+[^\s;,\'"]+/i',
		'$1 [da-an]',
		$str
	);

	// 2c. Redact sensitive query/header tokens & secrets (quoted and unquoted).
	$str = (string) preg_replace(
		'/\b(password|passwd|pass|pwd|secret|token|api[_-]?key|confirm_key|authorization|response)\s*[:=]\s*(?:"[^"]*"|\'[^\']*\'|[^\s&;,\'"]+)/i',
		'$1=[da-an]',
		$str
	);

	// 3. Redact phone numbers (VN formats & generic 9-15 digit sequences).
	$str = (string) preg_replace(
		'/(?<!\d)(?:\+?84|0)[\s.\-]?\d{2,3}[\s.\-]?\d{3}[\s.\-]?\d{3,4}(?!\d)/',
		'[sdt-da-an]',
		$str
	);
	$str = (string) preg_replace(
		'/(?<!\d)\d{9,15}(?!\d)/',
		'[so-da-an]',
		$str
	);

	$max_len = max( 16, (int) $max_len );
	if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
		if ( mb_strlen( $str, 'UTF-8' ) > $max_len ) {
			$str = rtrim( mb_substr( $str, 0, $max_len - 1, 'UTF-8' ) ) . '…';
		}
	} elseif ( strlen( $str ) > $max_len ) {
		$str = rtrim( substr( $str, 0, $max_len - 3 ) ) . '...';
	}

	return $str;
}

/**
 * Capture `wp_mail_failed` into a bounded, PII-redacted option (`nexxi_mail_error_log`, max 50 entries, autoload=false)
 * and expose `$GLOBALS['nexxi_last_mail_error']` for synchronous request checks.
 *
 * @param WP_Error $wp_error WordPress mail error object.
 * @return void
 */
function nexxi_mail_handle_failed( $wp_error ) {
	if ( ! $wp_error instanceof WP_Error ) {
		return;
	}

	$data = $wp_error->get_error_data();
	$data = is_array( $data ) ? $data : array();

	$raw_to = isset( $data['to'] ) ? $data['to'] : array();
	if ( is_string( $raw_to ) ) {
		$raw_to = array_map( 'trim', explode( ',', $raw_to ) );
	}
	$to_masked = array();
	if ( is_array( $raw_to ) ) {
		foreach ( $raw_to as $rcpt ) {
			$rcpt_str = trim( (string) $rcpt );
			if ( '' === $rcpt_str ) {
				continue;
			}
			// Extract angle-bracket email if formatted as "Name <user@example.com>".
			if ( preg_match( '/<([^>]+)>/', $rcpt_str, $m ) ) {
				$rcpt_str = trim( $m[1] );
			}
			$masked = nexxi_mail_mask_email( $rcpt_str );
			if ( '' !== $masked ) {
				$to_masked[] = $masked;
			}
		}
	}

	$raw_subject = isset( $data['subject'] ) ? (string) $data['subject'] : '';
	$entry       = array(
		'ts'        => time(),
		'time'      => function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i:s (P)' ) : gmdate( 'Y-m-d H:i:s' ) . ' UTC',
		'code'      => sanitize_key( (string) $wp_error->get_error_code() ),
		'message'   => nexxi_mail_redact_pii( $wp_error->get_error_message(), 220 ),
		'subject'   => nexxi_mail_redact_pii( $raw_subject, 120 ),
		'to_masked' => array_values( array_unique( $to_masked ) ),
	);

	$GLOBALS['nexxi_last_mail_error'] = $entry;

	$log = get_option( NEXXI_MAIL_ERROR_LOG_OPT, array() );
	if ( ! is_array( $log ) ) {
		$log = array();
	}
	array_unshift( $log, $entry );
	if ( count( $log ) > NEXXI_MAIL_ERROR_LOG_MAX ) {
		$log = array_slice( $log, 0, NEXXI_MAIL_ERROR_LOG_MAX );
	}
	update_option( NEXXI_MAIL_ERROR_LOG_OPT, $log, false );
}
add_action( 'wp_mail_failed', 'nexxi_mail_handle_failed', 10, 1 );

/**
 * Display a dismissible WP Admin notice (`manage_options` only) when `wp_mail_failed` occurred in the past 72 hours.
 *
 * @return void
 */
function nexxi_mail_admin_error_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$log = get_option( NEXXI_MAIL_ERROR_LOG_OPT, array() );
	if ( ! is_array( $log ) || empty( $log ) ) {
		return;
	}
	$dismissed_ts = (int) get_option( 'nexxi_mail_error_dismissed_ts', 0 );
	$cutoff_ts    = time() - ( 72 * HOUR_IN_SECONDS );
	$recent       = array();
	foreach ( $log as $row ) {
		$row_ts = isset( $row['ts'] ) ? (int) $row['ts'] : 0;
		if ( $row_ts >= $cutoff_ts && $row_ts > $dismissed_ts ) {
			$recent[] = $row;
		}
	}
	if ( empty( $recent ) ) {
		return;
	}

	$latest     = $recent[0];
	$count      = count( $recent );
	$to_str     = ! empty( $latest['to_masked'] ) && is_array( $latest['to_masked'] ) ? implode( ', ', $latest['to_masked'] ) : '—';
	$fluent_url = admin_url( 'options-general.php?page=fluent-mail#/email-logs' );
	?>
	<div class="notice notice-error" style="padding:12px 16px;">
		<p style="margin:0 0 6px;">
			<strong>⚠️ NEXXI Cảnh báo gửi Email:</strong>
			Phát hiện <strong><?php echo (int) $count; ?></strong> lỗi gửi thư trong 72 giờ qua.
			Sự cố mới lúc <code><?php echo esc_html( (string) ( $latest['time'] ?? '' ) ); ?></code>
			(mã: <code><?php echo esc_html( (string) ( $latest['code'] ?? 'wp_mail_failed' ) ); ?></code>,
			người nhận: <code><?php echo esc_html( $to_str ); ?></code>):
			<?php echo esc_html( (string) ( $latest['message'] ?? 'Không rõ chi tiết.' ) ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0;">
			<?php wp_nonce_field( 'nexxi_dismiss_mail_error_notice', 'nexxi_mail_notice_nonce' ); ?>
			<input type="hidden" name="action" value="nexxi_dismiss_mail_error_notice">
			<button type="submit" class="button button-secondary button-small">Đã hiểu / Xóa cảnh báo</button>
			<a class="button button-link button-small" href="<?php echo esc_url( $fluent_url ); ?>">Mở FluentSMTP → Email Logs</a>
			<span style="font-size:12px;color:#555;">Gợi ý: Kiểm tra kết nối SMTP (FluentSMTP) để đảm bảo email DSAR và đơn hàng gửi tới khách hàng thông suốt.</span>
		</form>
	</div>
	<?php
}
add_action( 'admin_notices', 'nexxi_mail_admin_error_notice' );

/**
 * Handle dismissing the WP Admin mail error notice safely with capability + nonce verification.
 *
 * @return void
 */
function nexxi_mail_handle_dismiss_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Bạn không có quyền thực hiện thao tác này.', 'nexxi-kids' ), 403 );
	}
	if ( ! isset( $_POST['nexxi_mail_notice_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nexxi_mail_notice_nonce'] ) ), 'nexxi_dismiss_mail_error_notice' ) ) {
		wp_die( esc_html__( 'Phiên làm việc đã hết hạn. Vui lòng thử lại.', 'nexxi-kids' ), 403 );
	}
	update_option( 'nexxi_mail_error_dismissed_ts', time(), false );
	$redirect = wp_get_referer();
	if ( ! $redirect ) {
		$redirect = admin_url();
	}
	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'admin_post_nexxi_dismiss_mail_error_notice', 'nexxi_mail_handle_dismiss_notice' );

/**
 * Replace default WordPress sender name (`WordPress`) with `NEXXI Kids Fashion` at low priority (5)
 * so SMTP plugins (e.g. FluentSMTP Force Sender Name) can override cleanly whenever configured.
 *
 * @param string $from_name Current sender name.
 * @return string
 */
function nexxi_mail_default_from_name( $from_name ) {
	if ( 'WordPress' === trim( (string) $from_name ) ) {
		return 'NEXXI Kids Fashion';
	}
	return $from_name;
}
add_filter( 'wp_mail_from_name', 'nexxi_mail_default_from_name', 5 );

/**
 * Extract the WordPress user request action name (`export_personal_data` or `remove_personal_data`) from email_data.
 *
 * @param array $email_data Email data passed by WordPress Core privacy filters.
 * @return string
 */
function nexxi_mail_extract_dsar_action( $email_data ) {
	if ( is_array( $email_data ) && isset( $email_data['request'] ) && is_object( $email_data['request'] ) && isset( $email_data['request']->action_name ) ) {
		return (string) $email_data['request']->action_name;
	}
	return '';
}

/**
 * Localize WordPress Core DSAR confirmation email subject into branded Vietnamese.
 *
 * @param string $subject    Original email subject.
 * @param string $blogname   Site title.
 * @param array  $email_data WordPress Core email context.
 * @return string
 */
function nexxi_mail_dsar_email_subject( $subject, $blogname, $email_data ) {
	$action_name = nexxi_mail_extract_dsar_action( $email_data );
	if ( 'export_personal_data' === $action_name ) {
		return '[NEXXI Kids Fashion] Xác nhận yêu cầu tải bản sao dữ liệu cá nhân';
	}
	if ( 'remove_personal_data' === $action_name ) {
		return '[NEXXI Kids Fashion] Xác nhận yêu cầu xóa dữ liệu cá nhân';
	}
	return $subject;
}
add_filter( 'user_request_action_email_subject', 'nexxi_mail_dsar_email_subject', 10, 3 );

/**
 * Localize WordPress Core DSAR confirmation email body into clear Vietnamese while preserving
 * WordPress Core placeholders (`###CONFIRM_URL###`, `###SITENAME###`, `###SITEURL###`) and injecting
 * resolved recipient/admin email directly so no unreplaced placeholder ever leaks into sent emails.
 *
 * @param string $email_text Original email template with placeholders.
 * @param array  $email_data WordPress Core email context.
 * @return string
 */
function nexxi_mail_dsar_email_content( $email_text, $email_data ) {
	$action_name = nexxi_mail_extract_dsar_action( $email_data );
	if ( 'export_personal_data' !== $action_name && 'remove_personal_data' !== $action_name ) {
		return $email_text;
	}

	$target_email = '';
	if ( is_array( $email_data ) && ! empty( $email_data['email'] ) && is_email( (string) $email_data['email'] ) ) {
		$target_email = sanitize_email( (string) $email_data['email'] );
	} elseif ( is_array( $email_data ) && isset( $email_data['request'] ) && is_object( $email_data['request'] ) && ! empty( $email_data['request']->email ) && is_email( (string) $email_data['request']->email ) ) {
		$target_email = sanitize_email( (string) $email_data['request']->email );
	}
	$email_phrase = '' !== $target_email
		? 'gắn với địa chỉ email ' . $target_email
		: 'gắn với tài khoản của Quý khách';

	$admin_email = sanitize_email( (string) get_option( 'admin_email', '' ) );
	if ( '' === $admin_email || ! is_email( $admin_email ) ) {
		$admin_email = function_exists( 'nexxi_kids_setting' ) ? sanitize_email( (string) nexxi_kids_setting( 'nexxi_kids_email' ) ) : '';
	}
	if ( '' === $admin_email || ! is_email( $admin_email ) ) {
		$admin_email = 'nexxivinhomes@gmail.com';
	}

	if ( 'export_personal_data' === $action_name ) {
		return "Xin chào Quý khách,\n\n"
			. "Hệ thống ###SITENAME### (NEXXI Kids Fashion — Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan) đã tiếp nhận yêu cầu TẢI BẢN SAO DỮ LIỆU CÁ NHÂN {$email_phrase}.\n\n"
			. "Để xác thực chính chủ và kích hoạt quy trình xử lý, Quý khách vui lòng nhấn vào liên kết xác nhận bên dưới:\n"
			. "###CONFIRM_URL###\n\n"
			. "Thời hạn xử lý theo Điều 5 Nghị định 356/2025/NĐ-CP:\n"
			. "- Phản hồi sơ bộ về trình tự, thủ tục: trong thời hạn tối đa 02 ngày làm việc.\n"
			. "- Cung cấp bản sao dữ liệu cá nhân: trong thời hạn tối đa 10 ngày (hoặc 15 ngày nếu có liên quan đến bên xử lý/bên thứ ba).\n\n"
			. "Nếu Quý khách không thực hiện yêu cầu này, vui lòng bỏ qua email — tài khoản và dữ liệu của Quý khách vẫn được bảo vệ an toàn.\n\n"
			. "Trân trọng,\n"
			. "NEXXI Kids Fashion — Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan\n"
			. "Website: ###SITEURL###\n"
			. "Hotline/Zalo hỗ trợ: 0942 958 091 | Email quản trị: {$admin_email}";
	}

	return "Xin chào Quý khách,\n\n"
		. "Hệ thống ###SITENAME### (NEXXI Kids Fashion — Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan) đã tiếp nhận yêu cầu XÓA DỮ LIỆU CÁ NHÂN {$email_phrase}.\n\n"
		. "Để xác thực chính chủ trước khi tiến hành xóa/ẩn danh hồ sơ, Quý khách vui lòng nhấn vào liên kết xác nhận bên dưới:\n"
		. "###CONFIRM_URL###\n\n"
		. "Lưu ý quan trọng & thời hạn xử lý theo Điều 5 Nghị định 356/2025/NĐ-CP:\n"
		. "- Phản hồi sơ bộ về trình tự, thủ tục: trong thời hạn tối đa 02 ngày làm việc.\n"
		. "- Thực hiện xóa/ẩn danh dữ liệu cá nhân: trong thời hạn tối đa 20 ngày (hoặc 30 ngày nếu có liên quan đến bên xử lý/bên thứ ba).\n"
		. "- Các chứng từ đơn hàng, hóa đơn kế toán, nghĩa vụ thuế và bản ghi chứng cứ đồng ý ẩn danh vẫn được lưu giữ theo quy định pháp luật Việt Nam.\n\n"
		. "Nếu Quý khách không thực hiện yêu cầu này, vui lòng bỏ qua email — tài khoản và dữ liệu của Quý khách sẽ không bị thay đổi.\n\n"
		. "Trân trọng,\n"
		. "NEXXI Kids Fashion — Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan\n"
		. "Website: ###SITEURL###\n"
		. "Hotline/Zalo hỗ trợ: 0942 958 091 | Email quản trị: {$admin_email}";
}
add_filter( 'user_request_action_email_content', 'nexxi_mail_dsar_email_content', 10, 2 );
