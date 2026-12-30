<?php
/**
 * NEXXI Zalo Bot Warehouse Order Notification System.
 *
 * Automatically sends detailed order picking slips (customer info, address, SKU,
 * color/size classification, quantity, total amount, and optional product photos)
 * via Zalo Bot API (bot-api.zapps.me / bot-api.zaloplatforms.com) and/or custom
 * Webhook whenever a new WooCommerce order is placed.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Retrieve Zalo Warehouse Notification settings.
 *
 * @param bool $force_refresh Force reload from wp_options.
 * @return array{
 *   enabled: string,
 *   provider: string,
 *   pancake_token: string,
 *   pancake_page_id: string,
 *   pancake_conversation_ids: string,
 *   pancake_fallback_bot: string,
 *   bot_token: string,
 *   chat_ids: string,
 *   send_photos: string,
 *   webhook_url: string,
 *   webhook_auto_add: string,
 *   scan_interval: string,
 *   active_hours_enabled: string,
 *   active_start_time: string,
 *   active_end_time: string,
 *   secret_token: string,
 *   bot_info: array,
 *   dsar_enabled: string,
 *   dsar_pancake_conversation_ids: string,
 *   dsar_chat_ids: string
 * }
 */
function nexxi_kids_zalo_notify_settings( $force_refresh = false ) {
	static $cached = null;
	if ( null !== $cached && ! $force_refresh ) {
		return $cached;
	}
	$secret = trim( (string) get_option( 'nexxi_zalo_bot_secret_token', '' ) );
	if ( '' === $secret ) {
		$secret = wp_generate_password( 24, false, false );
		update_option( 'nexxi_zalo_bot_secret_token', $secret, false );
	}
	$bot_info      = get_option( 'nexxi_zalo_bot_info', array() );
	$start         = trim( (string) get_option( 'nexxi_zalo_active_start_time', '08:00' ) );
	$end           = trim( (string) get_option( 'nexxi_zalo_active_end_time', '17:30' ) );
	$bot_token     = trim( (string) get_option( 'nexxi_zalo_bot_token', '' ) );
	$pancake_token = trim( (string) get_option( 'nexxi_zalo_pancake_token', '' ) );
	$pancake_pid   = trim( (string) get_option( 'nexxi_zalo_pancake_page_id', '' ) );
	if ( '' !== $pancake_token && function_exists( 'nexxi_kids_pancake_extract_page_id_from_token' ) ) {
		$jwt_pid = nexxi_kids_pancake_extract_page_id_from_token( $pancake_token );
		if ( '' !== $jwt_pid && ( '' === $pancake_pid || ( $pancake_pid !== $jwt_pid && ! preg_match( '/^(pzl_|[0-9]+)/', $pancake_pid ) ) ) ) {
			$pancake_pid = $jwt_pid;
		}
	}

	$raw_provider = get_option( 'nexxi_zalo_provider', false );
	if ( false === $raw_provider || '' === (string) $raw_provider ) {
		if ( '' !== $pancake_token ) {
			$provider = 'pancake_zalo';
		} elseif ( '' !== $bot_token ) {
			$provider = 'zalo_bot';
		} else {
			$provider = 'pancake_zalo';
		}
	} else {
		$provider = in_array( (string) $raw_provider, array( 'pancake_zalo', 'zalo_bot' ), true )
			? (string) $raw_provider
			: 'pancake_zalo';
	}

	$cached = array(
		'enabled'                  => (string) get_option( 'nexxi_zalo_notify_enabled', '1' ),
		'provider'                 => $provider,
		'pancake_token'            => $pancake_token,
		'pancake_page_id'          => $pancake_pid,
		'pancake_conversation_ids' => trim( (string) get_option( 'nexxi_zalo_pancake_conversation_ids', '' ) ),
		'pancake_fallback_bot'     => (string) get_option( 'nexxi_zalo_pancake_fallback_bot', '1' ),
		'bot_token'                => $bot_token,
		'chat_ids'                 => trim( (string) get_option( 'nexxi_zalo_chat_ids', '' ) ),
		'send_photos'              => (string) get_option( 'nexxi_zalo_send_photos', '0' ),
		'webhook_url'              => trim( (string) get_option( 'nexxi_zalo_webhook_url', '' ) ),
		'webhook_auto_add'         => (string) get_option( 'nexxi_zalo_webhook_auto_add', '0' ),
		'scan_interval'            => (string) get_option( 'nexxi_zalo_scan_interval', '0' ),
		'active_hours_enabled'     => (string) get_option( 'nexxi_zalo_active_hours_enabled', '0' ),
		'active_start_time'        => '' !== $start ? $start : '08:00',
		'active_end_time'          => '' !== $end ? $end : '17:30',
		'secret_token'                  => $secret,
		'bot_info'                      => is_array( $bot_info ) ? $bot_info : array(),
		'dsar_enabled'                  => (string) get_option( 'nexxi_zalo_dsar_enabled', '1' ),
		'dsar_pancake_conversation_ids' => trim( (string) get_option( 'nexxi_zalo_dsar_pancake_conversation_ids', '' ) ),
		'dsar_chat_ids'                 => trim( (string) get_option( 'nexxi_zalo_dsar_chat_ids', '' ) ),
	);
	return $cached;
}

/**
 * Convert "HH:MM" time string to minutes from 00:00 (0..1439).
 *
 * @param string $hhmm Time string in HH:MM format.
 * @param int    $default Fallback minutes.
 * @return int
 */
function nexxi_kids_zalo_time_to_minutes( $hhmm, $default = 480 ) {
	if ( preg_match( '/^(\d{1,2}):(\d{2})/', trim( (string) $hhmm ), $m ) ) {
		$h = max( 0, min( 23, (int) $m[1] ) );
		$i = max( 0, min( 59, (int) $m[2] ) );
		return $h * 60 + $i;
	}
	return $default;
}

/**
 * Check if the current local time (WordPress timezone) is within the configured active notification hours.
 *
 * @param array|null $cfg Optional settings array.
 * @return bool
 */
function nexxi_kids_zalo_is_within_active_hours( $cfg = null ) {
	if ( ! is_array( $cfg ) ) {
		$cfg = nexxi_kids_zalo_notify_settings();
	}
	if ( '1' !== (string) $cfg['active_hours_enabled'] ) {
		return true;
	}
	$now_str   = wp_date( 'H:i' );
	$now_min   = nexxi_kids_zalo_time_to_minutes( $now_str, 0 );
	$start_min = nexxi_kids_zalo_time_to_minutes( $cfg['active_start_time'], 480 );
	$end_min   = nexxi_kids_zalo_time_to_minutes( $cfg['active_end_time'], 1050 );

	if ( $start_min <= $end_min ) {
		return ( $now_min >= $start_min && $now_min <= $end_min );
	}
	// Overnight window (e.g. 20:00 -> 06:00).
	return ( $now_min >= $start_min || $now_min <= $end_min );
}

/**
 * Calculate the next clock-aligned scan timestamp (Unix timestamp).
 *
 * Examples when active hours = 08:00 -> 17:00 and scan_interval = 30 mins:
 * - At 09:12 -> returns 09:30 today
 * - At 09:30 -> returns 10:00 today
 * - At 17:00 (or 21:00) -> returns 08:00 tomorrow (for single overnight summary at 08:00)
 * - At 06:30 -> returns 08:00 today
 *
 * @param array|null $cfg    Settings array.
 * @param int|null   $now_ts Reference Unix timestamp (defaults to current time).
 * @return int Next scan Unix timestamp.
 */
function nexxi_kids_get_next_aligned_scan_timestamp( $cfg = null, $now_ts = null ) {
	if ( ! is_array( $cfg ) ) {
		$cfg = nexxi_kids_zalo_notify_settings();
	}
	if ( null === $now_ts ) {
		$now_ts = time();
	}

	$tz           = wp_timezone();
	$now_dt       = ( new DateTimeImmutable( '@' . $now_ts ) )->setTimezone( $tz );
	$interval_min = max( 1, (int) $cfg['scan_interval'] > 0 ? (int) $cfg['scan_interval'] : 15 );
	$step_sec     = $interval_min * MINUTE_IN_SECONDS;

	if ( '1' === (string) $cfg['active_hours_enabled'] ) {
		$start_min = nexxi_kids_zalo_time_to_minutes( $cfg['active_start_time'], 480 );
		$end_min   = nexxi_kids_zalo_time_to_minutes( $cfg['active_end_time'], 1020 );

		$start_h = (int) floor( $start_min / 60 );
		$start_i = (int) ( $start_min % 60 );
		$end_h   = (int) floor( $end_min / 60 );
		$end_i   = (int) ( $end_min % 60 );

		$today_start = $now_dt->setTime( $start_h, $start_i, 0 )->getTimestamp();
		$today_end   = $now_dt->setTime( $end_h, $end_i, 0 )->getTimestamp();

		if ( $today_end >= $today_start ) {
			// Before today's active start time (e.g. 06:30 < 08:00) -> next scan is at 08:00 today.
			if ( $now_ts < $today_start ) {
				return $today_start;
			}
			// Within today's active hours -> next aligned slot from today_start.
			if ( $now_ts < $today_end ) {
				$elapsed = $now_ts - $today_start;
				$slots   = (int) floor( $elapsed / $step_sec ) + 1;
				$next_ts = $today_start + ( $slots * $step_sec );
				if ( $next_ts <= $today_end ) {
					return $next_ts;
				}
			}
			// At or after today's active end time (e.g. >= 17:00) -> next scan is 08:00 tomorrow!
			return $now_dt->modify( '+1 day' )->setTime( $start_h, $start_i, 0 )->getTimestamp();
		}
	}

	// 24/24 mode: align to clock from 00:00 today.
	$midnight_ts = $now_dt->setTime( 0, 0, 0 )->getTimestamp();
	$elapsed     = max( 0, $now_ts - $midnight_ts );
	$slots       = (int) floor( $elapsed / $step_sec ) + 1;
	return $midnight_ts + ( $slots * $step_sec );
}

/**
 * Parse the saved Chat IDs string into a deduplicated array of IDs.
 *
 * @param string|null $raw Raw comma/newline-separated chat IDs.
 * @return string[]
 */
function nexxi_kids_zalo_parse_chat_ids( $raw = null ) {
	if ( null === $raw ) {
		$cfg = nexxi_kids_zalo_notify_settings();
		$raw = $cfg['chat_ids'];
	}
	$parts = preg_split( '/[\s,;]+/', (string) $raw );
	$out   = array();
	foreach ( (array) $parts as $p ) {
		$p = trim( (string) $p );
		if ( '' !== $p && ! in_array( $p, $out, true ) ) {
			$out[] = $p;
		}
	}
	return $out;
}

/**
 * Add a discovered Chat ID to the saved list and Subscriber log.
 *
 * @param string $chat_id      Zalo Chat ID.
 * @param string $display_name Sender or group display name.
 * @return bool True if newly added.
 */
function nexxi_kids_zalo_add_chat_id( $chat_id, $display_name = '' ) {
	$chat_id = trim( (string) $chat_id );
	if ( '' === $chat_id ) {
		return false;
	}

	// Save subscriber directory for friendly display in WP Admin.
	$subs = get_option( 'nexxi_zalo_known_chats', array() );
	$subs = is_array( $subs ) ? $subs : array();
	$subs[ $chat_id ] = array(
		'chat_id'    => $chat_id,
		'name'       => '' !== $display_name ? $display_name : ( isset( $subs[ $chat_id ]['name'] ) ? $subs[ $chat_id ]['name'] : 'Zalo #' . $chat_id ),
		'updated_at' => current_time( 'mysql' ),
	);
	update_option( 'nexxi_zalo_known_chats', $subs, false );

	$current = nexxi_kids_zalo_parse_chat_ids();
	if ( ! in_array( $chat_id, $current, true ) ) {
		$current[] = $chat_id;
		update_option( 'nexxi_zalo_chat_ids', implode( "\n", $current ) );
		return true;
	}
	return false;
}

/**
 * Split a long Zalo text message into safe chunks strictly under Zalo Bot API's 2,000-character limit.
 * Splits preferentially on double-newline (`\n\n`), then single-newline (`\n`), then whitespace.
 *
 * @param string $text      Full message text.
 * @param int    $max_chars Maximum characters per chunk (default 1850, Zalo hard limit is 2000).
 * @return string[]
 */
function nexxi_kids_zalo_split_message_chunks( $text, $max_chars = 1850 ) {
	$text      = trim( (string) $text );
	$max_chars = max( 300, min( 1950, (int) $max_chars ) );
	if ( '' === $text ) {
		return array();
	}
	$len_fn = function_exists( 'mb_strlen' )
		? static function ( $s ) { return (int) mb_strlen( (string) $s, 'UTF-8' ); }
		: static function ( $s ) { return (int) strlen( (string) $s ); };
	$sub_fn = function_exists( 'mb_substr' )
		? static function ( $s, $start, $len = null ) {
			return null === $len
				? (string) mb_substr( (string) $s, (int) $start, null, 'UTF-8' )
				: (string) mb_substr( (string) $s, (int) $start, (int) $len, 'UTF-8' );
		}
		: static function ( $s, $start, $len = null ) {
			return null === $len
				? (string) substr( (string) $s, (int) $start )
				: (string) substr( (string) $s, (int) $start, (int) $len );
		};

	if ( $len_fn( $text ) <= $max_chars ) {
		return array( $text );
	}

	$chunks    = array();
	$remaining = $text;

	while ( '' !== $remaining ) {
		if ( $len_fn( $remaining ) <= $max_chars ) {
			$chunks[] = $remaining;
			break;
		}

		$slice    = $sub_fn( $remaining, 0, $max_chars );
		$cut_pos  = -1;
		$dbl_pos  = strrpos( $slice, "\n\n" );
		if ( false !== $dbl_pos && $dbl_pos >= 200 ) {
			$cut_char = $len_fn( substr( $slice, 0, $dbl_pos ) );
			if ( $cut_char > 0 ) {
				$cut_pos = $cut_char;
			}
		}
		if ( $cut_pos <= 0 ) {
			$nl_pos = strrpos( $slice, "\n" );
			if ( false !== $nl_pos && $nl_pos >= 120 ) {
				$cut_char = $len_fn( substr( $slice, 0, $nl_pos ) );
				if ( $cut_char > 0 ) {
					$cut_pos = $cut_char;
				}
			}
		}
		if ( $cut_pos <= 0 ) {
			$sp_pos = strrpos( $slice, ' ' );
			if ( false !== $sp_pos && $sp_pos >= 120 ) {
				$cut_char = $len_fn( substr( $slice, 0, $sp_pos ) );
				if ( $cut_char > 0 ) {
					$cut_pos = $cut_char;
				}
			}
		}
		if ( $cut_pos <= 0 ) {
			$cut_pos = $max_chars;
		}

		$part = trim( $sub_fn( $remaining, 0, $cut_pos ) );
		if ( '' !== $part ) {
			$chunks[] = $part;
		}
		$remaining = ltrim( $sub_fn( $remaining, $cut_pos ) );
	}

	return ! empty( $chunks ) ? $chunks : array( $sub_fn( $text, 0, $max_chars ) );
}

/**
 * Call a Zalo Bot API method (`getMe`, `sendMessage`, `sendPhoto`, `getUpdates`, `setWebhook`, `deleteWebhook`).
 * Automatically tries `bot-api.zapps.me` and falls back to `bot-api.zaloplatforms.com`.
 * Automatically splits `sendMessage` payloads exceeding 1,850 characters so Zalo's 2,000-char limit is never exceeded.
 *
 * @param string $method    API method name.
 * @param array  $payload   JSON body parameters.
 * @param string $bot_token Optional override token.
 * @param int    $timeout   HTTP timeout in seconds.
 * @return array|WP_Error Decoded JSON response or WP_Error.
 */
function nexxi_kids_zalo_bot_request( $method, array $payload = array(), $bot_token = '', $timeout = 12 ) {
	if ( '' === $bot_token ) {
		$cfg       = nexxi_kids_zalo_notify_settings();
		$bot_token = $cfg['bot_token'];
	}
	$bot_token = trim( (string) $bot_token );
	// Strip leading "bot" if user pasted "bot123456:abc" instead of "123456:abc".
	if ( 0 === stripos( $bot_token, 'bot' ) && false !== strpos( $bot_token, ':' ) ) {
		$bot_token = substr( $bot_token, 3 );
	}
	if ( '' === $bot_token ) {
		return new WP_Error( 'missing_token', 'Chưa nhập Zalo Bot Token.' );
	}

	$clean_method = ltrim( (string) $method, '/' );
	if ( 'sendmessage' === strtolower( $clean_method ) && ! empty( $payload['text'] ) ) {
		$chunks = nexxi_kids_zalo_split_message_chunks( (string) $payload['text'], 1850 );
		if ( count( $chunks ) > 1 ) {
			$last_ok_res = array( 'ok' => true );
			foreach ( $chunks as $idx => $chunk_text ) {
				if ( $idx > 0 ) {
					usleep( 200000 );
				}
				$chunk_payload         = $payload;
				$chunk_payload['text'] = $chunk_text;
				$chunk_res             = nexxi_kids_zalo_bot_request( $clean_method, $chunk_payload, $bot_token, $timeout );
				if ( is_wp_error( $chunk_res ) ) {
					return $chunk_res;
				}
				if ( isset( $chunk_res['ok'] ) && false === $chunk_res['ok'] ) {
					return $chunk_res;
				}
				$last_ok_res = $chunk_res;
			}
			return $last_ok_res;
		}
	}

	$hosts = array(
		'https://bot-api.zapps.me',
		'https://bot-api.zaloplatforms.com',
	);

	$last_err = null;
	foreach ( $hosts as $host ) {
		$url = $host . '/bot' . $bot_token . '/' . $clean_method;
		$res = wp_remote_post(
			$url,
			array(
				'timeout' => max( 5, (int) $timeout ),
				'headers' => array(
					'Content-Type' => 'application/json; charset=utf-8',
				),
				'body'    => ! empty( $payload ) ? wp_json_encode( $payload ) : '{}',
			)
		);

		if ( is_wp_error( $res ) ) {
			$last_err = $res;
			continue;
		}

		$raw  = wp_remote_retrieve_body( $res );
		$data = json_decode( $raw, true );
		if ( is_array( $data ) ) {
			return $data;
		}
		$last_err = new WP_Error( 'invalid_json', 'Phản hồi không hợp lệ từ Zalo Bot API (' . wp_remote_retrieve_response_code( $res ) . ').' );
	}

	return $last_err ? $last_err : new WP_Error( 'request_failed', 'Không thể kết nối tới Zalo Bot API.' );
}

/**
 * Extract Pancake Page ID (e.g. `pzl_...`) from a JWT `page_access_token`.
 *
 * @param string $token Pancake Public API access token (JWT).
 * @return string Page ID or empty string if unable to decode.
 */
function nexxi_kids_pancake_extract_page_id_from_token( $token ) {
	$token = trim( (string) $token );
	if ( '' === $token || substr_count( $token, '.' ) < 2 ) {
		return '';
	}
	$parts = explode( '.', $token );
	if ( empty( $parts[1] ) ) {
		return '';
	}
	$b64 = strtr( $parts[1], '-_', '+/' );
	$pad = strlen( $b64 ) % 4;
	if ( $pad > 0 ) {
		$b64 .= str_repeat( '=', 4 - $pad );
	}
	$json = base64_decode( $b64, true );
	if ( false === $json ) {
		return '';
	}
	$data = json_decode( $json, true );
	if ( is_array( $data ) && ! empty( $data['id'] ) ) {
		return sanitize_text_field( (string) $data['id'] );
	}
	return '';
}

/**
 * Parse saved Pancake Conversation IDs into a deduplicated array of entries (preserving spaces in group names).
 *
 * @param string|null $raw Raw newline/comma/semicolon-separated conversation IDs or group names.
 * @return string[]
 */
function nexxi_kids_pancake_parse_conversation_ids( $raw = null ) {
	if ( null === $raw ) {
		$cfg = nexxi_kids_zalo_notify_settings();
		$raw = $cfg['pancake_conversation_ids'];
	}
	$parts = preg_split( '/[\r\n,;]+/', (string) $raw );
	$out   = array();
	foreach ( (array) $parts as $p ) {
		$p = trim( (string) $p );
		if ( '' !== $p && ! in_array( $p, $out, true ) ) {
			$out[] = $p;
		}
	}
	return $out;
}

/**
 * Resolve Pancake token & page_id from explicit arguments or saved settings.
 * Automatically prefers JWT `id` claim if `page_id` is empty or contains non-ID browser autofill text (e.g. username).
 *
 * @param string $token   Optional override token.
 * @param string $page_id Optional override page_id.
 * @return array{token:string,page_id:string}|WP_Error
 */
function nexxi_kids_pancake_resolve_credentials( $token = '', $page_id = '' ) {
	$cfg   = nexxi_kids_zalo_notify_settings();
	$token = '' !== trim( (string) $token ) ? trim( (string) $token ) : $cfg['pancake_token'];
	if ( '' === $token ) {
		return new WP_Error( 'missing_pancake_token', 'Chưa nhập Pancake Public API Access Token.' );
	}
	$jwt_pid = nexxi_kids_pancake_extract_page_id_from_token( $token );
	$page_id = '' !== trim( (string) $page_id ) ? trim( (string) $page_id ) : $cfg['pancake_page_id'];
	if ( '' !== $jwt_pid && ( '' === $page_id || ( $page_id !== $jwt_pid && ! preg_match( '/^(pzl_|[0-9]+)/', $page_id ) ) ) ) {
		$page_id = $jwt_pid;
	}
	if ( '' === $page_id ) {
		return new WP_Error( 'missing_pancake_page_id', 'Không xác định được Pancake Page ID (pzl_...).' );
	}
	return array(
		'token'   => $token,
		'page_id' => $page_id,
	);
}

/**
 * Resolve a user-entered Conversation ID or group/contact display name to a real Pancake conversation ID.
 *
 * @param string $entry   Conversation ID or display name (e.g. "Đơn Hàng Website Nexxi").
 * @param string $token   Pancake token.
 * @param string $page_id Pancake page ID.
 * @return string|WP_Error Resolved conversation ID or WP_Error if name lookup fails.
 */
function nexxi_kids_pancake_resolve_conversation_target( $entry, $token = '', $page_id = '' ) {
	$entry = trim( (string) $entry );
	if ( '' === $entry ) {
		return new WP_Error( 'empty_conv_target', 'Thiếu Conversation ID hoặc tên nhóm.' );
	}
	if ( preg_match( '/^[a-z0-9_]+$/i', $entry ) ) {
		return $entry;
	}

	$match_in_list = static function ( array $list, $needle ) {
		$lower_fn = function_exists( 'mb_strtolower' ) ? 'mb_strtolower' : 'strtolower';
		$target   = call_user_func( $lower_fn, trim( (string) $needle ) );
		foreach ( $list as $c ) {
			if ( ! is_array( $c ) || empty( $c['id'] ) || empty( $c['name'] ) ) {
				continue;
			}
			$cname = call_user_func( $lower_fn, trim( (string) $c['name'] ) );
			if ( $cname === $target ) {
				return (string) $c['id'];
			}
		}
		return '';
	};

	$cached = get_option( 'nexxi_zalo_pancake_known_convs', array() );
	if ( is_array( $cached ) && ! empty( $cached ) ) {
		$found = $match_in_list( $cached, $entry );
		if ( '' !== $found ) {
			return $found;
		}
	}

	$fresh = nexxi_kids_pancake_fetch_conversations( $token, $page_id, 15 );
	if ( is_wp_error( $fresh ) ) {
		return $fresh;
	}
	$found = $match_in_list( $fresh, $entry );
	if ( '' !== $found ) {
		return $found;
	}

	return new WP_Error(
		'pancake_conv_not_found',
		sprintf( 'Không tìm thấy nhóm/hội thoại "%s" trên Pancake. Hãy bấm "🔍 Tải danh sách Nhóm / Hội thoại" rồi bấm chọn đúng ID.', $entry )
	);
}

/**
 * Fetch the latest Zalo conversations/groups from Pancake Public API v2.
 *
 * @param string $token   Optional override token.
 * @param string $page_id Optional override page_id.
 * @param int    $timeout HTTP timeout in seconds.
 * @return array<int,array{id:string,name:string,is_group:bool,snippet:string,updated_at:string}>|WP_Error
 */
function nexxi_kids_pancake_fetch_conversations( $token = '', $page_id = '', $timeout = 15 ) {
	$creds = nexxi_kids_pancake_resolve_credentials( $token, $page_id );
	if ( is_wp_error( $creds ) ) {
		return $creds;
	}

	$url = add_query_arg(
		array( 'page_access_token' => $creds['token'] ),
		'https://pages.fm/api/public_api/v2/pages/' . rawurlencode( $creds['page_id'] ) . '/conversations'
	);

	$res = wp_remote_get(
		$url,
		array(
			'timeout' => max( 5, (int) $timeout ),
			'headers' => array( 'Accept' => 'application/json' ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}

	$code = (int) wp_remote_retrieve_response_code( $res );
	$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( $code >= 400 || ! is_array( $data ) ) {
		return new WP_Error( 'pancake_http_error', 'Pancake API trả về HTTP ' . $code );
	}
	if ( isset( $data['success'] ) && false === $data['success'] ) {
		$err_msg = ! empty( $data['message'] ) ? (string) $data['message'] : 'Pancake API từ chối yêu cầu.';
		return new WP_Error( 'pancake_api_error', $err_msg );
	}

	$raw_list = isset( $data['conversations'] ) && is_array( $data['conversations'] ) ? $data['conversations'] : array();
	$out      = array();
	foreach ( $raw_list as $conv ) {
		if ( ! is_array( $conv ) || empty( $conv['id'] ) ) {
			continue;
		}
		$from     = isset( $conv['from'] ) && is_array( $conv['from'] ) ? $conv['from'] : array();
		$is_group = ! empty( $from['is_group'] ) || 0 === strpos( (string) $conv['id'], 'pzl_g_' );
		$name     = ! empty( $from['name'] ) ? (string) $from['name'] : '';
		if ( '' === $name && ! empty( $conv['customers'] ) && is_array( $conv['customers'] ) ) {
			foreach ( $conv['customers'] as $cust ) {
				if ( is_array( $cust ) && ! empty( $cust['name'] ) ) {
					$name = (string) $cust['name'];
					break;
				}
			}
		}
		$out[] = array(
			'id'         => (string) $conv['id'],
			'name'       => '' !== $name ? $name : (string) $conv['id'],
			'is_group'   => $is_group,
			'snippet'    => isset( $conv['snippet'] ) ? (string) $conv['snippet'] : '',
			'updated_at' => isset( $conv['updated_at'] ) ? (string) $conv['updated_at'] : '',
		);
	}

	update_option( 'nexxi_zalo_pancake_known_convs', array_slice( $out, 0, 40 ), false );
	return $out;
}

/**
 * Upload an image URL to Pancake Page Contents API (`upload_contents`) and return its `content_id`.
 *
 * @param string $image_url Public image URL.
 * @param string $token     Optional override token.
 * @param string $page_id   Optional override page_id.
 * @param int    $timeout   HTTP timeout in seconds.
 * @return string|WP_Error Content ID string or WP_Error.
 */
function nexxi_kids_pancake_upload_photo_url( $image_url, $token = '', $page_id = '', $timeout = 15 ) {
	$creds = nexxi_kids_pancake_resolve_credentials( $token, $page_id );
	if ( is_wp_error( $creds ) ) {
		return $creds;
	}

	$img_res = wp_remote_get( $image_url, array( 'timeout' => 10 ) );
	if ( is_wp_error( $img_res ) ) {
		return $img_res;
	}
	if ( (int) wp_remote_retrieve_response_code( $img_res ) >= 400 ) {
		return new WP_Error( 'pancake_img_fetch_failed', 'Không tải được ảnh sản phẩm để gửi Pancake.' );
	}
	$bytes = wp_remote_retrieve_body( $img_res );
	if ( '' === $bytes ) {
		return new WP_Error( 'pancake_img_empty', 'File ảnh trống.' );
	}

	$mime     = (string) wp_remote_retrieve_header( $img_res, 'content-type' );
	$mime     = $mime ? trim( explode( ';', $mime )[0] ) : 'image/jpeg';
	$filename = basename( (string) wp_parse_url( $image_url, PHP_URL_PATH ) );
	if ( '' === $filename || false === strpos( $filename, '.' ) ) {
		$filename = 'product.jpg';
	}

	$boundary = '----NexxiPancakeBoundary' . wp_generate_password( 16, false, false );
	$body     = "--{$boundary}\r\n"
		. 'Content-Disposition: form-data; name="file"; filename="' . str_replace( '"', '', $filename ) . "\"\r\n"
		. "Content-Type: {$mime}\r\n\r\n"
		. $bytes . "\r\n"
		. "--{$boundary}--\r\n";

	$url = add_query_arg(
		array( 'page_access_token' => $creds['token'] ),
		'https://pages.fm/api/public_api/v1/pages/' . rawurlencode( $creds['page_id'] ) . '/upload_contents'
	);

	$up_res = wp_remote_post(
		$url,
		array(
			'timeout' => max( 8, (int) $timeout ),
			'headers' => array(
				'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
			),
			'body'    => $body,
		)
	);
	if ( is_wp_error( $up_res ) ) {
		return $up_res;
	}

	$code = (int) wp_remote_retrieve_response_code( $up_res );
	$data = json_decode( (string) wp_remote_retrieve_body( $up_res ), true );
	if ( $code >= 400 || ! is_array( $data ) || empty( $data['id'] ) || ( isset( $data['success'] ) && false === $data['success'] ) ) {
		$msg = is_array( $data ) && ! empty( $data['message'] ) ? (string) $data['message'] : 'Upload ảnh lên Pancake thất bại (HTTP ' . $code . ').';
		return new WP_Error( 'pancake_upload_failed', $msg );
	}

	return (string) $data['id'];
}

/**
 * Send a text message to a Pancake Zalo conversation using `POST /pages/{page_id}/conversations/{conversation_id}/messages`.
 * Automatically splits text exceeding 1,850 chars to stay well within Zalo limits.
 *
 * @param string $conversation_id Pancake conversation ID (`pzl_g_...` or `pzl_u_...`).
 * @param string $text            Message text.
 * @param string $token           Optional override token.
 * @param string $page_id         Optional override page_id.
 * @param int    $timeout         HTTP timeout in seconds.
 * @return array|WP_Error Decoded response array or WP_Error.
 */
function nexxi_kids_pancake_send_text( $conversation_id, $text, $token = '', $page_id = '', $timeout = 15 ) {
	$conversation_id = trim( (string) $conversation_id );
	if ( '' === $conversation_id ) {
		return new WP_Error( 'missing_conversation_id', 'Thiếu Pancake Conversation ID.' );
	}
	$creds = nexxi_kids_pancake_resolve_credentials( $token, $page_id );
	if ( is_wp_error( $creds ) ) {
		return $creds;
	}

	$chunks = nexxi_kids_zalo_split_message_chunks( (string) $text, 1850 );
	if ( empty( $chunks ) ) {
		return new WP_Error( 'empty_message', 'Nội dung tin nhắn trống.' );
	}

	$url = add_query_arg(
		array( 'page_access_token' => $creds['token'] ),
		'https://pages.fm/api/public_api/v1/pages/' . rawurlencode( $creds['page_id'] )
			. '/conversations/' . rawurlencode( $conversation_id ) . '/messages'
	);

	$last_res = array( 'success' => true );
	foreach ( $chunks as $idx => $chunk_text ) {
		if ( $idx > 0 ) {
			usleep( 200000 );
		}
		$res = wp_remote_post(
			$url,
			array(
				'timeout' => max( 6, (int) $timeout ),
				'headers' => array(
					'Content-Type' => 'application/json; charset=utf-8',
				),
				'body'    => wp_json_encode(
					array(
						'action'  => 'reply_inbox',
						'message' => $chunk_text,
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 || ! is_array( $data ) ) {
			return new WP_Error( 'pancake_http_error', 'Pancake trả về HTTP ' . $code );
		}
		// Always check `success` even on HTTP 200 per Pancake OpenAPI spec.
		if ( isset( $data['success'] ) && false === $data['success'] ) {
			$err = ! empty( $data['message'] ) ? (string) $data['message'] : ( ! empty( $data['message_code'] ) ? (string) $data['message_code'] : 'Gửi tin nhắn Pancake thất bại.' );
			return new WP_Error( 'pancake_send_failed', $err );
		}
		$last_res = $data;
	}

	return $last_res;
}

/**
 * Upload and send up to 5 product photos to a Pancake Zalo conversation using `content_ids` (never mixed with `message`).
 *
 * @param string $conversation_id Pancake conversation ID.
 * @param array  $photos          List of `['photo' => url, 'caption' => str]`.
 * @param string $token           Optional override token.
 * @param string $page_id         Optional override page_id.
 * @param int    $timeout         HTTP timeout in seconds.
 * @return array|WP_Error Decoded response or WP_Error.
 */
function nexxi_kids_pancake_send_photos( $conversation_id, array $photos, $token = '', $page_id = '', $timeout = 15 ) {
	if ( empty( $photos ) ) {
		return array( 'success' => true );
	}
	$creds = nexxi_kids_pancake_resolve_credentials( $token, $page_id );
	if ( is_wp_error( $creds ) ) {
		return $creds;
	}

	$content_ids = array();
	foreach ( array_slice( $photos, 0, 5 ) as $photo_item ) {
		if ( empty( $photo_item['photo'] ) ) {
			continue;
		}
		$cid = nexxi_kids_pancake_upload_photo_url( (string) $photo_item['photo'], $creds['token'], $creds['page_id'], $timeout );
		if ( ! is_wp_error( $cid ) && '' !== $cid ) {
			$content_ids[] = $cid;
		}
	}
	if ( empty( $content_ids ) ) {
		return new WP_Error( 'pancake_no_uploaded_photos', 'Không upload được ảnh sản phẩm lên Pancake.' );
	}

	$url = add_query_arg(
		array( 'page_access_token' => $creds['token'] ),
		'https://pages.fm/api/public_api/v1/pages/' . rawurlencode( $creds['page_id'] )
			. '/conversations/' . rawurlencode( trim( (string) $conversation_id ) ) . '/messages'
	);

	$res = wp_remote_post(
		$url,
		array(
			'timeout' => max( 8, (int) $timeout ),
			'headers' => array(
				'Content-Type' => 'application/json; charset=utf-8',
			),
			'body'    => wp_json_encode(
				array(
					'action'      => 'reply_inbox',
					'content_ids' => $content_ids,
				)
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( $code >= 400 || ! is_array( $data ) || ( isset( $data['success'] ) && false === $data['success'] ) ) {
		return new WP_Error( 'pancake_photo_send_failed', 'Gửi ảnh qua Pancake thất bại (HTTP ' . $code . ').' );
	}
	return $data;
}

/**
 * Unified message delivery helper: routes to Pancake Personal Zalo (with optional Zalo Bot fallback)
 * or directly to Zalo Bot API based on the configured `provider`.
 *
 * @param string     $text         Message text.
 * @param array      $photos       Optional product photos (`['photo' => url, 'caption' => str]`).
 * @param array|null $cfg          Optional settings array.
 * @param bool       $allow_photos Whether to attach photos when `send_photos` is enabled.
 * @return array{sent:int,provider_used:string,fallback_used:bool,errors:string[]}
 */
function nexxi_kids_zalo_deliver_message( $text, array $photos = array(), $cfg = null, $allow_photos = true ) {
	if ( ! is_array( $cfg ) ) {
		$cfg = nexxi_kids_zalo_notify_settings();
	}

	$sent          = 0;
	$errors        = array();
	$provider_used = $cfg['provider'];
	$fallback_used = false;
	$send_photos   = $allow_photos && '1' === $cfg['send_photos'] && ! empty( $photos );

	if ( 'pancake_zalo' === $cfg['provider'] ) {
		$conv_ids = nexxi_kids_pancake_parse_conversation_ids( $cfg['pancake_conversation_ids'] );
		if ( '' === $cfg['pancake_token'] ) {
			$errors[] = 'Pancake: Chưa nhập Public API Access Token.';
		} elseif ( empty( $conv_ids ) ) {
			$errors[] = 'Pancake: Chưa chọn hoặc nhập Conversation ID nhóm/nick Zalo nhận đơn.';
		} else {
			foreach ( $conv_ids as $conv_entry ) {
				$conv_id = nexxi_kids_pancake_resolve_conversation_target( $conv_entry, $cfg['pancake_token'], $cfg['pancake_page_id'] );
				if ( is_wp_error( $conv_id ) ) {
					$errors[] = 'Pancake (' . $conv_entry . '): ' . $conv_id->get_error_message();
					continue;
				}
				$res = nexxi_kids_pancake_send_text( $conv_id, $text, $cfg['pancake_token'], $cfg['pancake_page_id'] );
				if ( is_wp_error( $res ) ) {
					$errors[] = 'Pancake (' . $conv_id . '): ' . $res->get_error_message();
					continue;
				}
				++$sent;
				if ( $send_photos ) {
					nexxi_kids_pancake_send_photos( $conv_id, $photos, $cfg['pancake_token'], $cfg['pancake_page_id'] );
				}
			}
		}

		// Automatic fallback to legacy Zalo Bot if Pancake Personal Zalo failed (e.g., QR session expired).
		if ( 0 === $sent && '1' === $cfg['pancake_fallback_bot'] ) {
			$bot_chat_ids = nexxi_kids_zalo_parse_chat_ids( $cfg['chat_ids'] );
			if ( '' !== $cfg['bot_token'] && ! empty( $bot_chat_ids ) ) {
				$fallback_text = "⚠️ [DỰ PHÒNG: Zalo cá nhân Pancake đang lỗi — vui lòng kiểm tra phiên QR trên Pancake!]\n\n" . $text;
				foreach ( $bot_chat_ids as $chat_id ) {
					$b_res = nexxi_kids_zalo_bot_request(
						'sendMessage',
						array(
							'chat_id' => $chat_id,
							'text'    => $fallback_text,
						),
						$cfg['bot_token']
					);
					if ( is_wp_error( $b_res ) ) {
						$errors[] = 'Fallback Bot (' . $chat_id . '): ' . $b_res->get_error_message();
						continue;
					}
					if ( isset( $b_res['ok'] ) && false === $b_res['ok'] ) {
						$errors[] = 'Fallback Bot (' . $chat_id . '): ' . ( $b_res['description'] ?? 'Lỗi gửi tin nhắn.' );
						continue;
					}
					++$sent;
					$fallback_used = true;
					$provider_used = 'zalo_bot_fallback';
				}
			}
		}

		return array(
			'sent'          => $sent,
			'provider_used' => $provider_used,
			'fallback_used' => $fallback_used,
			'errors'        => $errors,
		);
	}

	// Legacy Zalo Bot Platform mode.
	$chat_ids = nexxi_kids_zalo_parse_chat_ids( $cfg['chat_ids'] );
	if ( '' !== $cfg['bot_token'] && ! empty( $chat_ids ) ) {
		foreach ( $chat_ids as $chat_id ) {
			$res = nexxi_kids_zalo_bot_request(
				'sendMessage',
				array(
					'chat_id' => $chat_id,
					'text'    => $text,
				),
				$cfg['bot_token']
			);
			if ( is_wp_error( $res ) ) {
				$errors[] = 'Chat ID ' . $chat_id . ': ' . $res->get_error_message();
				continue;
			}
			if ( isset( $res['ok'] ) && false === $res['ok'] ) {
				$desc     = isset( $res['description'] ) ? (string) $res['description'] : 'Lỗi gửi tin nhắn.';
				$errors[] = 'Chat ID ' . $chat_id . ': ' . $desc;
				continue;
			}
			++$sent;

			if ( $send_photos ) {
				foreach ( array_slice( $photos, 0, 5 ) as $photo_item ) {
					nexxi_kids_zalo_bot_request(
						'sendPhoto',
						array(
							'chat_id' => $chat_id,
							'photo'   => $photo_item['photo'],
							'caption' => $photo_item['caption'],
						),
						$cfg['bot_token'],
						8
					);
				}
			}
		}
	}

	return array(
		'sent'          => $sent,
		'provider_used' => $provider_used,
		'fallback_used' => false,
		'errors'        => $errors,
	);
}

/**
 * Extract chat_id and sender/chat display name from a single Zalo Bot update object.
 * Supports both Zalo Bot Platform (`result.chat.id`, `result.sender.display_name`)
 * and Telegram-style (`message.chat.id`, `message.from.display_name`) structures.
 *
 * @param array $update Update item from `getUpdates` or Webhook.
 * @return array{chat_id:string,name:string,text:string,chat_type:string}|null
 */
function nexxi_kids_zalo_extract_chat_from_update( array $update ) {
	$root = ( isset( $update['result'] ) && is_array( $update['result'] ) && ( isset( $update['result']['chat'] ) || isset( $update['result']['message'] ) || isset( $update['result']['sender'] ) ) )
		? $update['result']
		: $update;

	$msg    = isset( $root['message'] ) && is_array( $root['message'] ) ? $root['message'] : $root;
	$chat   = isset( $root['chat'] ) && is_array( $root['chat'] ) ? $root['chat'] : ( isset( $msg['chat'] ) && is_array( $msg['chat'] ) ? $msg['chat'] : array() );
	$sender = isset( $root['sender'] ) && is_array( $root['sender'] ) ? $root['sender'] : ( isset( $root['from'] ) && is_array( $root['from'] ) ? $root['from'] : ( isset( $msg['from'] ) && is_array( $msg['from'] ) ? $msg['from'] : ( isset( $msg['sender'] ) && is_array( $msg['sender'] ) ? $msg['sender'] : array() ) ) );

	$chat_id = '';
	if ( ! empty( $chat['id'] ) ) {
		$chat_id = (string) $chat['id'];
	} elseif ( ! empty( $sender['id'] ) ) {
		$chat_id = (string) $sender['id'];
	}
	if ( '' === $chat_id ) {
		return null;
	}

	$chat_type = ! empty( $chat['chat_type'] ) ? strtoupper( (string) $chat['chat_type'] ) : ( ! empty( $chat['type'] ) ? strtoupper( (string) $chat['type'] ) : '' );

	$sender_name = '';
	if ( ! empty( $sender['display_name'] ) ) {
		$sender_name = (string) $sender['display_name'];
	} elseif ( ! empty( $sender['name'] ) ) {
		$sender_name = (string) $sender['name'];
	} elseif ( ! empty( $sender['first_name'] ) ) {
		$sender_name = trim( (string) $sender['first_name'] . ' ' . (string) ( $sender['last_name'] ?? '' ) );
	}

	$chat_title = ! empty( $chat['title'] ) ? (string) $chat['title'] : ( ! empty( $chat['name'] ) ? (string) $chat['name'] : '' );
	if ( 'GROUP' === $chat_type ) {
		$name = '' !== $chat_title ? 'Nhóm: ' . $chat_title : ( '' !== $sender_name ? 'Nhóm Zalo (qua ' . $sender_name . ')' : 'Nhóm Zalo Kho' );
	} else {
		$name = '' !== $sender_name ? $sender_name : $chat_title;
	}

	$text = isset( $msg['text'] ) ? trim( (string) $msg['text'] ) : '';

	return array(
		'chat_id'   => $chat_id,
		'name'      => $name,
		'text'      => $text,
		'chat_type' => $chat_type,
	);
}

/**
 * Verify Zalo Bot Webhook / Scan REST secret via `X-Bot-Api-Secret-Token` header or `secret` query param.
 *
 * @param WP_REST_Request $request REST request.
 * @param array           $cfg     Zalo notify settings.
 * @return bool
 */
function nexxi_kids_zalo_verify_rest_secret( WP_REST_Request $request, array $cfg ) {
	$expected = isset( $cfg['secret_token'] ) ? trim( (string) $cfg['secret_token'] ) : '';
	if ( '' === $expected ) {
		return false;
	}
	$provided = trim( (string) $request->get_header( 'x_bot_api_secret_token' ) );
	if ( '' === $provided && ! empty( $_SERVER['HTTP_X_BOT_API_SECRET_TOKEN'] ) ) {
		$provided = trim( (string) wp_unslash( $_SERVER['HTTP_X_BOT_API_SECRET_TOKEN'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}
	if ( '' === $provided ) {
		$provided = trim( (string) $request->get_param( 'secret' ) );
	}
	return '' !== $provided && hash_equals( $expected, $provided );
}

/**
 * Mask customer phone number for warehouse Zalo messages (keep first 3 + **** + last 3 digits).
 * Example: `0942958091` -> `094****091`.
 *
 * @param string $phone Raw phone string.
 * @return string
 */
function nexxi_kids_zalo_mask_phone( $phone ) {
	$raw    = trim( (string) $phone );
	if ( '' === $raw ) {
		return '';
	}
	$digits = preg_replace( '/\D+/', '', $raw );
	$len    = strlen( (string) $digits );
	if ( $len >= 7 ) {
		return substr( $digits, 0, 3 ) . '****' . substr( $digits, -3 );
	}
	if ( $len >= 4 ) {
		return substr( $digits, 0, 2 ) . str_repeat( '*', max( 2, $len - 4 ) ) . substr( $digits, -2 );
	}
	return '****';
}

/**
 * Mask street address (`billing_address_1` / `shipping_address_1`) for warehouse Zalo messages.
 * Displays only Ward + City/Province with a note pointing warehouse staff to Pancake POS for full details.
 *
 * @param WC_Order $order WooCommerce order.
 * @return string
 */
function nexxi_kids_zalo_mask_address( WC_Order $order ) {
	$ward = trim( (string) $order->get_meta( '_billing_ward' ) );
	if ( '' === $ward ) {
		$ward = trim( (string) $order->get_meta( '_shipping_ward' ) );
	}
	$city = trim( (string) $order->get_billing_city() );
	if ( '' === $city ) {
		$city = trim( (string) $order->get_shipping_city() );
	}
	$area_parts = array_values( array_filter( array( $ward, $city ) ) );
	if ( ! empty( $area_parts ) ) {
		return '*** (' . implode( ', ', $area_parts ) . ' — xem chi tiết trên Pancake POS)';
	}
	return '*** (xem địa chỉ chi tiết trên Pancake POS)';
}

/**
 * Mask customer email address for warehouse Zalo messages (reduce PII exposure in chat groups).
 *
 * @param string $email Raw email address.
 * @return string
 */
function nexxi_kids_zalo_mask_email( $email ) {
	$email = trim( (string) $email );
	if ( '' === $email || false === strpos( $email, '@' ) ) {
		return '';
	}
	list( $local, $domain ) = explode( '@', $email, 2 );
	$prefix = strlen( $local ) > 2 ? substr( $local, 0, 2 ) : substr( $local, 0, 1 );
	return $prefix . '***@' . $domain;
}

/**
 * Register REST API Webhook endpoint (`/wp-json/nexxi/v1/zalo-bot-webhook`)
 * and Scanner trigger endpoint (`/wp-json/nexxi/v1/zalo-bot-scan`)
 * so when anyone messages the Zalo Bot (e.g. `/id`, `/start`, `kho`), the website
 * automatically captures their `chat_id` and replies on Zalo, and external cron/monitors
 * can trigger due scans even when frontend pages are served from LiteSpeed Cache.
 */
add_action(
	'rest_api_init',
	static function () {
		$scan_callback = static function ( WP_REST_Request $request ) {
			$cfg              = nexxi_kids_zalo_notify_settings();
			$has_valid_secret = nexxi_kids_zalo_verify_rest_secret( $request, $cfg );
			if ( ! $has_valid_secret && ! current_user_can( 'manage_woocommerce' ) ) {
				return new WP_REST_Response( array( 'ok' => false, 'error' => 'forbidden' ), 403 );
			}
			$force            = ( '1' === (string) $request->get_param( 'force' ) ) && ( $has_valid_secret || current_user_can( 'manage_options' ) );

			if ( ! $force ) {
				$next_ts = (int) get_option( 'nexxi_zalo_next_scan_ts', 0 );
				if ( $next_ts > 0 && time() < $next_ts ) {
					$last_ts   = (int) get_option( 'nexxi_zalo_last_scan_ts', 0 );
					$last_err  = (string) get_option( 'nexxi_zalo_last_scan_error', '' );
					$rem_count = count( nexxi_kids_get_pending_zalo_orders( 100 ) );

					return new WP_REST_Response(
						array(
							'ok'              => true,
							'skipped_not_due' => true,
							'locked'          => false,
							'processed'       => 0,
							'sent_orders'     => 0,
							'pending_count'   => $rem_count,
							'skipped_hours'   => false,
							'window_str'      => '',
							'last_scan_ts'    => $last_ts,
							'last_scan'       => (string) get_option( 'nexxi_zalo_last_scan_time', '' ),
							'next_scan_ts'    => $next_ts,
							'next_scan'       => wp_date( 'H:i - d/m/Y', $next_ts ),
							'errors_count'    => 0,
							'last_error'      => $last_err,
						),
						200
					);
				}
			}

			$res       = nexxi_kids_run_zalo_order_scan( $force );
			$last_ts   = (int) get_option( 'nexxi_zalo_last_scan_ts', 0 );
			$next_ts   = (int) get_option( 'nexxi_zalo_next_scan_ts', 0 );
			$last_err  = (string) get_option( 'nexxi_zalo_last_scan_error', '' );
			$rem_count = count( nexxi_kids_get_pending_zalo_orders( 100 ) );

			return new WP_REST_Response(
				array(
					'ok'              => empty( $res['errors'] ),
					'skipped_not_due' => false,
					'locked'          => ! empty( $res['locked'] ),
					'processed'       => (int) ( $res['processed'] ?? 0 ),
					'sent_orders'     => (int) ( $res['sent_orders'] ?? 0 ),
					'pending_count'   => $rem_count,
					'skipped_hours'   => ! empty( $res['skipped_hours'] ),
					'window_str'      => (string) ( $res['window_str'] ?? '' ),
					'last_scan_ts'    => $last_ts,
					'last_scan'       => (string) get_option( 'nexxi_zalo_last_scan_time', '' ),
					'next_scan_ts'    => $next_ts,
					'next_scan'       => $next_ts > 0 ? wp_date( 'H:i - d/m/Y', $next_ts ) : '',
					'errors_count'    => is_array( $res['errors'] ?? null ) ? count( $res['errors'] ) : 0,
					'last_error'      => $last_err,
				),
				200
			);
		};

		register_rest_route(
			'nexxi/v1',
			'/zalo-bot-scan',
			array(
				'methods'             => array( 'POST', 'GET' ),
				'permission_callback' => '__return_true',
				'callback'            => $scan_callback,
			)
		);

		register_rest_route(
			'nexxi/v1',
			'/zalo-bot-webhook',
			array(
				'methods'             => array( 'POST', 'GET' ),
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $request ) use ( $scan_callback ) {
					$cfg = nexxi_kids_zalo_notify_settings();
					if ( ! nexxi_kids_zalo_verify_rest_secret( $request, $cfg ) ) {
						return new WP_REST_Response( array( 'ok' => false, 'error' => 'forbidden' ), 403 );
					}

					if ( 'trigger_scan' === sanitize_key( (string) $request->get_param( 'action' ) ) ) {
						return call_user_func( $scan_callback, $request );
					}

					$body = $request->get_json_params();
					if ( ! is_array( $body ) || empty( $body ) ) {
						$raw  = $request->get_body();
						$body = json_decode( (string) $raw, true );
					}
					if ( ! is_array( $body ) ) {
						return new WP_REST_Response( array( 'ok' => true ), 200 );
					}

					if ( '1' !== $cfg['webhook_auto_add'] ) {
						return new WP_REST_Response( array( 'ok' => true, 'ignored' => 'webhook_auto_add_disabled' ), 200 );
					}

					$extracted = nexxi_kids_zalo_extract_chat_from_update( $body );
					if ( $extracted && '' !== $extracted['chat_id'] ) {
						$chat_id  = $extracted['chat_id'];
						$name     = $extracted['name'];
						$is_added = nexxi_kids_zalo_add_chat_id( $chat_id, $name );

						$reply = "✅ NEXXI Kids Kho: Đã ghi nhận kết nối thông báo đơn hàng mới!\n"
							. "• Tên: " . ( '' !== $name ? $name : 'Thành viên Kho' ) . "\n"
							. "• Chat ID: " . $chat_id . "\n"
							. ( $is_added ? "🎉 Đã tự động thêm vào danh sách nhận thông báo đơn hàng mới trên Website!" : "✔️ Chat ID này đã nằm trong danh sách nhận thông báo đơn hàng của Kho." );

						nexxi_kids_zalo_bot_request(
							'sendMessage',
							array(
								'chat_id' => $chat_id,
								'text'    => $reply,
							)
						);
					}

					return new WP_REST_Response( array( 'ok' => true ), 200 );
				},
			)
		);
	}
);

/**
 * Format a WooCommerce Order into a clear, warehouse-friendly Zalo message + list of product photos.
 *
 * @param WC_Order $order WooCommerce Order.
 * @return array{text:string,photos:array<int,array{photo:string,caption:string}>,payload:array}
 */
function nexxi_kids_format_zalo_order_message( WC_Order $order ) {
	$order_number = $order->get_order_number();
	$created      = $order->get_date_created();
	$time_str     = $created ? $created->setTimezone( wp_timezone() )->format( 'H:i - d/m/Y' ) : wp_date( 'H:i - d/m/Y' );

	$recipient = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
	if ( '' === $recipient ) {
		$recipient = trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );
	}
	$phone          = trim( (string) $order->get_billing_phone() );
	$masked_phone   = nexxi_kids_zalo_mask_phone( $phone );
	$email          = trim( (string) $order->get_billing_email() );
	$masked_email   = nexxi_kids_zalo_mask_email( $email );
	$masked_address = nexxi_kids_zalo_mask_address( $order );

	$payment_title = $order->get_payment_method_title();
	$customer_note = trim( (string) $order->get_customer_note() );
	$total_str     = number_format( (float) $order->get_total(), 0, ',', '.' ) . 'đ';
	$shipping_str  = (float) $order->get_shipping_total() > 0 ? number_format( (float) $order->get_shipping_total(), 0, ',', '.' ) . 'đ' : 'Miễn phí';
	$discount_str  = (float) $order->get_discount_total() > 0 ? '-' . number_format( (float) $order->get_discount_total(), 0, ',', '.' ) . 'đ' : '';

	$items_lines = array();
	$photos      = array();
	$items_data  = array();
	$total_qty   = 0;
	$idx         = 1;

	foreach ( $order->get_items() as $item_id => $item ) {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			continue;
		}
		$product   = $item->get_product();
		$qty       = (int) $item->get_quantity();
		$total_qty += $qty;
		$sku       = $product ? trim( (string) $product->get_sku() ) : '';
		$name      = $item->get_name();
		$line_tot  = number_format( (float) $item->get_total(), 0, ',', '.' ) . 'đ';

		// Gather variation attributes (Color, Size, etc.).
		$meta_parts = array();
		$meta_data  = $item->get_formatted_meta_data( '_', true );
		foreach ( $meta_data as $meta ) {
			$k = wp_strip_all_tags( (string) $meta->display_key );
			$v = trim( wp_strip_all_tags( (string) $meta->display_value ) );
			if ( '' !== $k && '' !== $v ) {
				$meta_parts[] = $k . ': ' . $v;
			}
		}
		if ( empty( $meta_parts ) && $product && $product->is_type( 'variation' ) ) {
			foreach ( $product->get_variation_attributes() as $attr_k => $attr_v ) {
				if ( '' === (string) $attr_v ) {
					continue;
				}
				$tax   = str_replace( 'attribute_', '', $attr_k );
				$label = wc_attribute_label( $tax, $product );
				if ( taxonomy_exists( $tax ) ) {
					$term = get_term_by( 'slug', $attr_v, $tax );
					if ( $term && ! is_wp_error( $term ) ) {
						$attr_v = $term->name;
					}
				}
				$meta_parts[] = $label . ': ' . $attr_v;
			}
		}

		$variant_str = ! empty( $meta_parts ) ? implode( ' | ', $meta_parts ) : 'Mặc định';
		$sku_tag     = '' !== $sku ? '[SKU: ' . $sku . '] ' : '';

		$items_lines[] = $idx . '. ' . $sku_tag . $name . "\n"
			. '   • Phân loại: ' . $variant_str . "\n"
			. '   • Số lượng: x' . $qty . '  —  ' . $line_tot;

		// Product image URL for warehouse visual check.
		$img_url = '';
		if ( $product ) {
			$img_id = (int) $product->get_image_id();
			if ( $img_id <= 0 && $product->get_parent_id() > 0 ) {
				$parent = wc_get_product( $product->get_parent_id() );
				if ( $parent ) {
					$img_id = (int) $parent->get_image_id();
				}
			}
			if ( $img_id > 0 ) {
				$img_url = (string) wp_get_attachment_image_url( $img_id, 'woocommerce_single' );
			}
		}
		if ( '' !== $img_url && 0 === strpos( $img_url, 'http' ) ) {
			$photos[] = array(
				'photo'   => $img_url,
				'caption' => '#' . $order_number . ' • Ảnh SP ' . $idx . ' (SL: x' . $qty . ')',
			);
		}

		$items_data[] = array(
			'index'     => $idx,
			'sku'       => $sku,
			'name'      => $name,
			'variant'   => $variant_str,
			'quantity'  => $qty,
			'subtotal'  => (float) $item->get_total(),
			'image_url' => $img_url,
		);
		++$idx;
	}

	$edit_url = admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' );

	$lines   = array();
	$lines[] = '📦 ĐƠN HÀNG MỚI #' . $order_number . ' — KHO XỬ LÝ ĐÓNG HÀNG';
	$lines[] = '⏰ Thời gian: ' . $time_str;
	$lines[] = '────────────────────';
	$lines[] = '👤 Người nhận: ' . ( '' !== $recipient ? $recipient : 'Khách lẻ' );
	$lines[] = '📞 Điện thoại: ' . ( '' !== $masked_phone ? $masked_phone : 'Chưa có' );
	if ( '' !== $masked_email ) {
		$lines[] = '✉️ Email: ' . $masked_email;
	}
	$lines[] = '📍 Địa chỉ giao: ' . $masked_address;
	$lines[] = '💳 Thanh toán: ' . ( '' !== $payment_title ? $payment_title : 'COD' );
	if ( '' !== $customer_note ) {
		$lines[] = '📝 Ghi chú của khách: ' . $customer_note;
	}
	$lines[] = '────────────────────';
	$lines[] = '🛍️ Tổng SL cần nhặt: ' . $total_qty . ' sản phẩm';
	if ( '' !== $discount_str ) {
		$lines[] = '🏷️ Giảm giá: ' . $discount_str;
	}
	$lines[] = '🚚 Phí ship: ' . $shipping_str;
	$lines[] = '💰 TỔNG ĐƠN: ' . $total_str;

	$text = implode( "\n", $lines );

	return array(
		'text'    => $text,
		'photos'  => $photos,
		'payload' => array(
			'event'        => 'new_order',
			'order_id'     => $order->get_id(),
			'order_number' => $order_number,
			'created_at'   => $time_str,
			'customer'     => array(
				'name'    => $recipient,
				'phone'   => $masked_phone,
				'email'   => $masked_email,
				'address' => $masked_address,
				'note'    => $customer_note,
			),
			'payment'      => $payment_title,
			'total'        => (float) $order->get_total(),
			'total_text'   => $total_str,
			'items_count'  => $total_qty,
			'items'        => $items_data,
			'message_text' => $text,
			'admin_url'    => $edit_url,
		),
	);
}

/**
 * Attempt to self-heal an order's DB items (when the core heal helper exists)
 * before reading items, and count its total WC_Order_Item_Product quantity.
 *
 * @param WC_Order $order WooCommerce Order.
 * @return array{order:WC_Order,qty:int,healed:bool}
 */
function nexxi_kids_zalo_heal_and_count_order_qty( WC_Order $order ) {
	$healed = false;
	if ( function_exists( 'nexxi_kids_verify_and_heal_order_db' ) ) {
		$order_id = (int) $order->get_id();
		$heal_res = nexxi_kids_verify_and_heal_order_db( $order_id, $order, 'zalo_notify' );
		if ( true === $heal_res || ( is_array( $heal_res ) && ! empty( $heal_res['healed'] ) ) ) {
			$healed = true;
			if ( function_exists( 'wc_get_order' ) && $order_id > 0 ) {
				$reloaded = wc_get_order( $order_id );
				if ( $reloaded instanceof WC_Order ) {
					$order = $reloaded;
				}
			}
		}
	}

	$ord_qty = 0;
	foreach ( $order->get_items() as $item ) {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			continue;
		}
		$ord_qty += (int) $item->get_quantity();
	}

	return array(
		'order'  => $order,
		'qty'    => $ord_qty,
		'healed' => $healed,
	);
}

/**
 * Send a one-time Zalo anomaly alert when an order has 0 product line items
 * so the warehouse halts packing and Admin checks WooCommerce & POS Pancake.
 *
 * @param WC_Order $order WooCommerce Order with 0 product quantity.
 * @param array    $cfg   Zalo notification settings.
 * @return array{alerted:bool,sent:int,errors:string[]}
 */
function nexxi_kids_zalo_send_zero_qty_anomaly_alert( WC_Order $order, array $cfg ) {
	if ( 'yes' === (string) $order->get_meta( '_nexxi_zalo_zero_qty_alerted' ) ) {
		return array(
			'alerted' => false,
			'sent'    => 0,
			'errors'  => array(),
		);
	}

	$order_number = $order->get_order_number();
	$total_str    = number_format( (float) $order->get_total(), 0, ',', '.' ) . 'đ';
	$alert_text   = "⚠️ CẢNH BÁO ĐƠN LỖI ĐỒNG BỘ #{$order_number} — KHO TẠM DỪNG ĐÓNG HÀNG ĐƠN NÀY\n"
		. "• Hệ thống phát hiện đơn #{$order_number} có tổng số lượng sản phẩm = 0 nhưng tổng tiền = {$total_str}.\n"
		. '• Admin vui lòng kiểm tra đơn trên WooCommerce & POS Pancake trước khi xuất kho!';

	$delivery = nexxi_kids_zalo_deliver_message( $alert_text, array(), $cfg, false );
	$sent     = (int) ( $delivery['sent'] ?? 0 );
	$errors   = isset( $delivery['errors'] ) && is_array( $delivery['errors'] ) ? $delivery['errors'] : array();

	$order->update_meta_data( '_nexxi_zalo_zero_qty_alerted', 'yes' );
	$order->save_meta_data();
	$order->add_order_note(
		sprintf(
			'NEXXI Kho Zalo: Đã chặn gửi phiếu nhặt hàng (0 sản phẩm) và phát cảnh báo lỗi đồng bộ (%d kênh).',
			$sent
		)
	);

	return array(
		'alerted' => true,
		'sent'    => $sent,
		'errors'  => $errors,
	);
}

/**
 * Redact tokens, bot secrets, authorization headers, and PII from Zalo delivery error strings before returning JSON/logs.
 *
 * @param array $errors Raw error strings.
 * @return string[]
 */
function nexxi_zalo_redact_error_messages( array $errors ) {
	$clean = array();
	foreach ( $errors as $err ) {
		$s = (string) $err;
		$s = (string) preg_replace( '/(["\']?(?:page_access_token|access_token|refresh_token|client_secret|secret|token|api[_-]?key)["\']?\s*[:=]\s*)(?:"[^"]*"|\'[^\']*\'|[^&\s\'",;}\]]+)/i', '$1[da-an]', $s );
		$s = (string) preg_replace( '#(?<!/)/bot[^/\s\'"]+#i', '/bot[da-an]', $s );
		$s = (string) preg_replace( '/\b((?:proxy-)?authorization)\s*[:=]\s*(?:basic|bearer|digest|oauth|token)\s+[^\s;,\'"]+/i', '$1: [da-an]', $s );
		if ( function_exists( 'nexxi_mail_redact_pii' ) ) {
			$s = nexxi_mail_redact_pii( $s, 220 );
		}
		$s = trim( $s );
		if ( '' !== $s ) {
			$clean[] = $s;
		}
	}
	return $clean;
}

/**
 * Format a PII-masked Zalo alert message for the dedicated DSAR Zalo group.
 *  - `$stage === 'confirmed'` (default): Customer clicked the email verification link and status transitioned to `request-confirmed`.
 *  - `$stage === 'mail_failed'` (or `! $mail_ok`): Emergency SMTP alert when sending the DSAR confirmation email failed.
 *
 * @param int    $request_id WordPress `user_request` post ID.
 * @param string $dsar_type  `'export'` or `'erase'`.
 * @param string $user_email Raw user email (always masked before output).
 * @param bool   $mail_ok    Whether `wp_send_user_request()` succeeded without `wp_mail_failed`.
 * @param string $mail_error Optional sanitized mail error summary.
 * @param string $stage      Notification stage (`'confirmed'` or `'mail_failed'`).
 * @return string
 */
function nexxi_zalo_format_dsar_message( $request_id, $dsar_type, $user_email, $mail_ok = true, $mail_error = '', $stage = 'confirmed' ) {
	$request_id     = absint( $request_id );
	$is_erase       = ( 'erase' === (string) $dsar_type );
	$is_mail_failed = ( 'mail_failed' === (string) $stage || ! $mail_ok );
	$type_label     = $is_erase ? 'Xóa dữ liệu cá nhân' : 'Tải bản sao dữ liệu cá nhân';
	$wp_tool_path   = $is_erase ? 'WP Admin → Công cụ → Xóa dữ liệu cá nhân' : 'WP Admin → Công cụ → Xuất dữ liệu cá nhân';
	$time_str       = function_exists( 'wp_date' ) ? wp_date( 'H:i - d/m/Y (P)' ) : gmdate( 'H:i - d/m/Y' ) . ' UTC';
	$masked_mail    = function_exists( 'nexxi_mail_mask_email' )
		? nexxi_mail_mask_email( $user_email )
		: nexxi_kids_zalo_mask_email( $user_email );
	if ( '' === $masked_mail ) {
		$masked_mail = '[email-da-an]';
	}

	if ( $is_mail_failed ) {
		$redacted_parts = nexxi_zalo_redact_error_messages( array( (string) $mail_error ) );
		$pre_clean      = isset( $redacted_parts[0] ) ? (string) $redacted_parts[0] : '';
		$clean_err      = function_exists( 'nexxi_mail_redact_pii' )
			? nexxi_mail_redact_pii( $pre_clean, 110 )
			: 'Lỗi hệ thống gửi thư';
		$lines = array(
			'⚠️ LỖI GỬI EMAIL XÁC NHẬN DSAR — CẦN KIỂM TRA SMTP',
			'⏰ Thời gian: ' . $time_str,
			'────────────────────',
			'• Loại yêu cầu: ' . $type_label,
			'• Mã yêu cầu: #' . $request_id,
			'• Tài khoản (đã che): ' . $masked_mail,
			'• Trạng thái: Chờ duyệt — LỖI gửi email xác nhận' . ( '' !== $clean_err ? ' (' . $clean_err . ')' : '' ),
			'────────────────────',
			'⚖️ Hạn pháp định (Điều 5 NĐ 356/2025/NĐ-CP):',
			'• Phản hồi sơ bộ: trong 02 ngày làm việc',
			'• Xử lý tối đa: 10 ngày (tải bản sao) / 20 ngày (xóa dữ liệu)',
			'👉 Kiểm tra ngay: WP Admin → FluentSMTP → Nhật ký Email (Thất bại) & ' . $wp_tool_path,
		);
		return implode( "\n", $lines );
	}

	$sla_line = $is_erase
		? '• Xử lý tối đa: 20 ngày (xóa dữ liệu cá nhân)'
		: '• Xử lý tối đa: 10 ngày (tải bản sao dữ liệu cá nhân)';

	$lines = array(
		'✅ KHÁCH ĐÃ XÁC NHẬN YÊU CẦU DỮ LIỆU CÁ NHÂN (DSAR) — CẦN XỬ LÝ',
		'⏰ Thời gian xác nhận: ' . $time_str,
		'────────────────────',
		'• Loại yêu cầu: ' . $type_label,
		'• Mã yêu cầu: #' . $request_id,
		'• Tài khoản (đã che): ' . $masked_mail,
		'• Trạng thái: ✅ Đã xác nhận qua email chính chủ (sẵn sàng xử lý ngay)',
		'────────────────────',
		'⚖️ Hạn pháp định (Điều 5 NĐ 356/2025/NĐ-CP):',
		'• Phản hồi sơ bộ: trong 02 ngày làm việc',
		$sla_line,
		'👉 Xử lý ngay tại: ' . $wp_tool_path,
	);

	return implode( "\n", $lines );
}

/**
 * Build a strictly isolated delivery configuration for DSAR notifications.
 * HARD ISOLATION LOCK: NEVER falls back to warehouse `pancake_conversation_ids`,
 * warehouse `chat_ids`, or warehouse `webhook_url`.
 *
 * @param array|null $cfg Optional base settings array.
 * @return array{ready:bool,reason:string,cfg:array}
 */
function nexxi_zalo_build_dsar_delivery_config( $cfg = null ) {
	if ( ! is_array( $cfg ) ) {
		$cfg = nexxi_kids_zalo_notify_settings();
	}

	$dsar_convs_raw                       = trim( (string) ( $cfg['dsar_pancake_conversation_ids'] ?? '' ) );
	$dsar_chats_raw                       = trim( (string) ( $cfg['dsar_chat_ids'] ?? '' ) );
	$dsar_cfg                             = $cfg;
	$dsar_cfg['pancake_conversation_ids'] = $dsar_convs_raw;
	$dsar_cfg['chat_ids']                 = $dsar_chats_raw;
	$dsar_cfg['webhook_url']              = '';
	$dsar_cfg['send_photos']              = '0';

	if ( '1' !== (string) ( $cfg['dsar_enabled'] ?? '1' ) ) {
		$dsar_cfg['pancake_fallback_bot'] = '0';
		return array(
			'ready'  => false,
			'reason' => 'Cảnh báo DSAR qua Zalo đang tắt.',
			'cfg'    => $dsar_cfg,
		);
	}

	$dsar_convs = nexxi_kids_pancake_parse_conversation_ids( $dsar_convs_raw );
	$dsar_chats = nexxi_kids_zalo_parse_chat_ids( $dsar_chats_raw );

	// Disable fallback to Bot completely if no dedicated DSAR Bot Chat ID is configured.
	if ( empty( $dsar_chats ) ) {
		$dsar_cfg['pancake_fallback_bot'] = '0';
	}

	$has_dsar_pancake = ( 'pancake_zalo' === ( $dsar_cfg['provider'] ?? 'pancake_zalo' ) && '' !== (string) ( $dsar_cfg['pancake_token'] ?? '' ) && ! empty( $dsar_convs ) );
	$has_dsar_bot     = ( '' !== (string) ( $dsar_cfg['bot_token'] ?? '' ) && ! empty( $dsar_chats ) );

	$can_deliver = ( 'pancake_zalo' === ( $dsar_cfg['provider'] ?? 'pancake_zalo' ) )
		? ( $has_dsar_pancake || ( '1' === (string) ( $dsar_cfg['pancake_fallback_bot'] ?? '0' ) && $has_dsar_bot ) )
		: $has_dsar_bot;

	if ( ! $can_deliver ) {
		return array(
			'ready'  => false,
			'reason' => 'Chưa cấu hình nhóm/nick Zalo riêng cho DSAR (đã khóa cứng, không gửi sang Nhóm Kho).',
			'cfg'    => $dsar_cfg,
		);
	}

	return array(
		'ready'  => true,
		'reason' => '',
		'cfg'    => $dsar_cfg,
	);
}

/**
 * Fail-safe Admin Zalo notification for DSAR lifecycle events (`confirmed` or emergency `mail_failed`).
 * Strictly sends ONLY to the dedicated DSAR group/chat configured in `dsar_pancake_conversation_ids`
 * or `dsar_chat_ids` — NEVER falls back to the warehouse order group or warehouse webhook.
 *
 * @param int    $request_id WordPress `user_request` post ID.
 * @param string $dsar_type  `'export'` or `'erase'`.
 * @param string $user_email Raw user email (masked before sending).
 * @param bool   $mail_ok    Whether the confirmation email succeeded.
 * @param string $mail_error Optional short mail error string.
 * @param string $stage      Notification stage (`'confirmed'` or `'mail_failed'`).
 * @return array{sent:int,skipped:bool,errors:string[]}
 */
function nexxi_zalo_notify_dsar_request( $request_id, $dsar_type, $user_email, $mail_ok = true, $mail_error = '', $stage = 'confirmed' ) {
	try {
		$cfg       = nexxi_kids_zalo_notify_settings();
		$dsar_plan = nexxi_zalo_build_dsar_delivery_config( $cfg );
		if ( empty( $dsar_plan['ready'] ) ) {
			return array(
				'sent'    => 0,
				'skipped' => true,
				'errors'  => array( (string) ( $dsar_plan['reason'] ?? 'DSAR Zalo chưa sẵn sàng.' ) ),
			);
		}

		$text = nexxi_zalo_format_dsar_message( $request_id, $dsar_type, $user_email, $mail_ok, $mail_error, $stage );

		$short_timeout = static function ( $parsed_args ) {
			if ( is_array( $parsed_args ) ) {
				$current                = isset( $parsed_args['timeout'] ) ? (float) $parsed_args['timeout'] : 6.0;
				$parsed_args['timeout'] = min( $current > 0 ? $current : 6.0, 6.0 );
			}
			return $parsed_args;
		};
		add_filter( 'http_request_args', $short_timeout, 999, 1 );
		try {
			$delivery = nexxi_kids_zalo_deliver_message( $text, array(), $dsar_plan['cfg'], false );
		} finally {
			remove_filter( 'http_request_args', $short_timeout, 999 );
		}

		return array(
			'sent'    => (int) ( $delivery['sent'] ?? 0 ),
			'skipped' => false,
			'errors'  => isset( $delivery['errors'] ) && is_array( $delivery['errors'] )
				? nexxi_zalo_redact_error_messages( $delivery['errors'] )
				: array(),
		);
	} catch ( Throwable $e ) {
		return array(
			'sent'    => 0,
			'skipped' => false,
			'errors'  => array( 'Zalo DSAR exception.' ),
		);
	}
}

/**
 * Trigger dedicated DSAR Zalo notification ONLY after the customer clicks the email confirmation link
 * and WordPress Core updates the `user_request` status to `request-confirmed`.
 * Runs at priority 20 (after `_wp_privacy_account_request_confirmed` at priority 10) with idempotency lock.
 *
 * @param int $request_id WordPress `user_request` post ID.
 * @return void
 */
function nexxi_zalo_handle_dsar_action_confirmed( $request_id ) {
	try {
		$request_id = absint( $request_id );
		if ( $request_id <= 0 ) {
			return;
		}

		if ( 'yes' === (string) get_post_meta( $request_id, '_nexxi_zalo_dsar_confirmed_notified', true ) ) {
			return;
		}

		$status      = '';
		$action_name = '';
		$user_email  = '';

		if ( function_exists( 'wp_get_user_request' ) ) {
			$req = wp_get_user_request( $request_id );
			if ( is_object( $req ) ) {
				$status      = isset( $req->status ) ? (string) $req->status : '';
				$action_name = isset( $req->action_name ) ? (string) $req->action_name : '';
				$user_email  = isset( $req->email ) ? (string) $req->email : '';
			}
		}

		if ( '' === $status || '' === $action_name ) {
			$post = function_exists( 'get_post' ) ? get_post( $request_id ) : null;
			if ( is_object( $post ) && 'user_request' === (string) ( $post->post_type ?? '' ) ) {
				if ( '' === $status ) {
					$status = (string) ( $post->post_status ?? '' );
				}
				if ( '' === $action_name ) {
					$action_name = (string) ( $post->post_name ?? '' );
				}
				if ( '' === $user_email ) {
					$user_email = (string) ( $post->post_title ?? '' );
				}
			}
		}

		if ( 'request-confirmed' !== $status ) {
			return;
		}
		if ( ! in_array( $action_name, array( 'export_personal_data', 'remove_personal_data' ), true ) ) {
			return;
		}

		$dsar_type = ( 'remove_personal_data' === $action_name ) ? 'erase' : 'export';
		$res       = nexxi_zalo_notify_dsar_request( $request_id, $dsar_type, $user_email, true, '', 'confirmed' );

		if ( (int) ( $res['sent'] ?? 0 ) > 0 ) {
			update_post_meta( $request_id, '_nexxi_zalo_dsar_confirmed_notified', 'yes' );
			$ts = function_exists( 'wp_date' ) ? wp_date( 'c' ) : gmdate( 'c' );
			update_post_meta( $request_id, '_nexxi_zalo_dsar_confirmed_notified_at', $ts );
		}
	} catch ( Throwable $e ) {
		return;
	}
}
add_action( 'user_request_action_confirmed', 'nexxi_zalo_handle_dsar_action_confirmed', 20, 1 );

/**
 * Send order notification to all configured Zalo Bot Chat IDs and/or custom Webhook.
 *
 * @param int|WC_Order $order_or_id Order ID or WC_Order object.
 * @param bool         $force       Whether to send even if already notified for this order.
 * @return array{sent:int,errors:string[]}
 */
function nexxi_kids_send_zalo_order_notification( $order_or_id, $force = false ) {
	$order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order( (int) $order_or_id );
	if ( ! $order instanceof WC_Order ) {
		return array(
			'sent'   => 0,
			'errors' => array( 'Không tìm thấy đơn hàng.' ),
		);
	}

	$cfg = nexxi_kids_zalo_notify_settings();
	if ( ! $force && '1' !== $cfg['enabled'] ) {
		return array(
			'sent'   => 0,
			'errors' => array( 'Tính năng thông báo Zalo Kho đang tắt.' ),
		);
	}

	if ( ! $force && 'yes' === (string) $order->get_meta( '_nexxi_zalo_warehouse_notified' ) ) {
		return array(
			'sent'   => 1,
			'errors' => array(),
		);
	}

	// Self-heal order items before reading and strictly block any 0-product picking slip.
	$checked = nexxi_kids_zalo_heal_and_count_order_qty( $order );
	$order   = $checked['order'];
	$ord_qty = (int) $checked['qty'];
	if ( $ord_qty <= 0 ) {
		nexxi_kids_zalo_send_zero_qty_anomaly_alert( $order, $cfg );
		return array(
			'sent'   => 0,
			'errors' => array( 'Đơn có 0 sản phẩm — đã chặn gửi kho và phát cảnh báo' ),
		);
	}

	$formatted = nexxi_kids_format_zalo_order_message( $order );
	$delivery  = nexxi_kids_zalo_deliver_message( $formatted['text'], $formatted['photos'], $cfg, true );
	$sent      = (int) $delivery['sent'];
	$errors    = (array) $delivery['errors'];

	// 2. Send via Custom Webhook URL (if configured for n8n / Make / Zalo Group Forwarder).
	if ( '' !== $cfg['webhook_url'] && 0 === strpos( $cfg['webhook_url'], 'http' ) ) {
		$wh_res = wp_remote_post(
			$cfg['webhook_url'],
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type' => 'application/json; charset=utf-8',
				),
				'body'    => wp_json_encode( $formatted['payload'] ),
			)
		);
		if ( ! is_wp_error( $wh_res ) && wp_remote_retrieve_response_code( $wh_res ) < 400 ) {
			++$sent;
		} elseif ( is_wp_error( $wh_res ) ) {
			$errors[] = 'Webhook: ' . $wh_res->get_error_message();
		}
	}

	if ( $sent > 0 ) {
		$order->update_meta_data( '_nexxi_zalo_warehouse_notified', 'yes' );
		$order->update_meta_data( '_nexxi_zalo_warehouse_pending', 'no' );
		$order->update_meta_data( '_nexxi_zalo_warehouse_notified_at', current_time( 'mysql' ) );
		$order->save_meta_data();
		$order->add_order_note( sprintf( 'NEXXI Kho Zalo: Đã gửi thông báo đóng hàng tới %d kênh Zalo/Webhook.', $sent ) );
	}

	return array(
		'sent'   => $sent,
		'errors' => $errors,
	);
}

/**
 * Retrieve orders created since the last scan checkpoint (`$since_ts` -> `$until_ts`)
 * that have not yet been notified to the Zalo Warehouse group.
 *
 * Strictly only returns fulfillable orders (`wc-processing`, `wc-on-hold`, `wc-completed`)
 * generated within `[$since_ts, $until_ts]` with a default 15-second grace window.
 *
 * @param int      $limit    Max orders to fetch.
 * @param int|null $since_ts Start Unix timestamp (defaults to `nexxi_zalo_last_scan_ts`).
 * @param int|null $until_ts End Unix timestamp (defaults to `time() - 15`).
 * @return WC_Order[]
 */
function nexxi_kids_get_pending_zalo_orders( $limit = 100, $since_ts = null, $until_ts = null ) {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return array();
	}
	if ( null === $since_ts ) {
		$since_ts = (int) get_option( 'nexxi_zalo_last_scan_ts', 0 );
	}
	if ( $since_ts <= 0 ) {
		$since_ts = time() - 15;
		update_option( 'nexxi_zalo_last_scan_ts', $since_ts, false );
		return array();
	}
	if ( null === $until_ts ) {
		$until_ts = time() - 15;
	}
	if ( $until_ts < $since_ts ) {
		return array();
	}

	$orders = wc_get_orders(
		array(
			'status'       => array( 'wc-processing', 'wc-on-hold', 'wc-completed' ),
			'limit'        => max( 1, (int) $limit ),
			'orderby'      => 'date',
			'order'        => 'ASC',
			'date_created' => $since_ts . '...' . $until_ts,
		)
	);

	$out = array();
	foreach ( (array) $orders as $ord ) {
		if ( ! $ord instanceof WC_Order ) {
			continue;
		}
		if ( 'yes' === (string) $ord->get_meta( '_nexxi_zalo_warehouse_notified' ) ) {
			continue;
		}
		$created_dt = $ord->get_date_created();
		$created_ts = $created_dt ? $created_dt->getTimestamp() : 0;
		if ( $created_ts > 0 && ( $created_ts < $since_ts || $created_ts > $until_ts ) ) {
			continue;
		}
		$out[] = $ord;
	}
	return $out;
}

/**
 * Build one or more consolidated Zalo notification messages for a batch of orders,
 * automatically splitting into numbered parts (`Phần 1/N`, `Phần 2/N`...) so every
 * message stays strictly <= 1,750 characters (well below Zalo Bot API's 2,000-character limit)
 * and 100% of orders in the batch are shown in full without truncation.
 *
 * @param WC_Order[] $orders        Orders in this scan batch.
 * @param int        $from_ts       Window start Unix timestamp (data filter boundary).
 * @param int        $to_ts         Window end Unix timestamp (data filter boundary / grace cutoff).
 * @param bool       $is_overnight  True when summarizing off-hours/overnight orders at active start time.
 * @param int        $max_chars     Max characters per Zalo message part (default 1750).
 * @param int|null   $display_to_ts Optional clean display end timestamp (e.g. scan `$now_ts`) for header text.
 * @return array<int,array{orders:WC_Order[],text:string,payload:array,part_num:int,total_parts:int}>
 */
function nexxi_kids_build_zalo_batch_order_chunks( array $orders, $from_ts, $to_ts, $is_overnight = false, $max_chars = 1750, $display_to_ts = null ) {
	$valid_orders = array();
	foreach ( $orders as $ord ) {
		if ( $ord instanceof WC_Order ) {
			$valid_orders[] = $ord;
		}
	}
	if ( empty( $valid_orders ) ) {
		return array();
	}

	$max_chars       = max( 800, min( 1850, (int) $max_chars ) );
	$effective_to_ts = ( null !== $display_to_ts && (int) $display_to_ts >= (int) $to_ts ) ? (int) $display_to_ts : (int) $to_ts;
	$rounded_from_ts = (int) $from_ts;
	if ( (int) wp_date( 's', $rounded_from_ts ) >= 40 && ( (int) wp_date( 'i', $rounded_from_ts + 20 ) % 5 === 0 ) ) {
		$rounded_from_ts += ( 60 - (int) wp_date( 's', $rounded_from_ts ) );
	}
	$display_from_ts = ( ! $is_overnight && ( $effective_to_ts - $rounded_from_ts ) >= 120 && ( (int) wp_date( 'i', $rounded_from_ts ) % 5 === 0 ) )
		? ( $rounded_from_ts + 60 )
		: $rounded_from_ts;

	$same_day = ( wp_date( 'Y-m-d', $display_from_ts ) === wp_date( 'Y-m-d', $effective_to_ts ) );
	if ( $same_day && ! $is_overnight ) {
		$window_str = wp_date( 'H:i', $display_from_ts ) . ' ➔ ' . wp_date( 'H:i', $effective_to_ts ) . ' (' . wp_date( 'd/m/Y', $effective_to_ts ) . ')';
	} else {
		$window_str = wp_date( 'H:i d/m', $rounded_from_ts ) . ' ➔ ' . wp_date( 'H:i d/m/Y', $effective_to_ts );
	}

	$len_fn = function_exists( 'mb_strlen' )
		? static function ( $s ) { return (int) mb_strlen( (string) $s, 'UTF-8' ); }
		: static function ( $s ) { return (int) strlen( (string) $s ); };

	$total_items   = 0;
	$total_revenue = 0.0;
	$prepared      = array();
	$idx           = 1;

	foreach ( $valid_orders as $order ) {
		$ord_qty    = 0;
		$item_brief = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$q          = (int) $item->get_quantity();
			$ord_qty   += $q;
			$prod       = $item->get_product();
			$sku        = $prod ? trim( (string) $prod->get_sku() ) : '';
			$sku_prefix = '' !== $sku ? '[' . $sku . '] ' : '';

			$meta_parts = array();
			foreach ( $item->get_formatted_meta_data( '_', true ) as $meta ) {
				$v = trim( wp_strip_all_tags( (string) $meta->display_value ) );
				if ( '' !== $v ) {
					$meta_parts[] = $v;
				}
			}
			$var_txt      = ! empty( $meta_parts ) ? ' (' . implode( '/', $meta_parts ) . ')' : '';
			$item_brief[] = $sku_prefix . $item->get_name() . $var_txt . ' x' . $q;
		}

		// Defense-in-depth: never include an order with 0 products in warehouse picking messages.
		if ( $ord_qty <= 0 ) {
			continue;
		}

		$order_number   = $order->get_order_number();
		$created        = $order->get_date_created();
		$order_time     = $created ? $created->setTimezone( wp_timezone() )->format( $same_day ? 'H:i' : 'H:i d/m' ) : wp_date( 'H:i' );
		$order_total    = (float) $order->get_total();
		$total_items   += $ord_qty;
		$total_revenue += $order_total;

		$recipient = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		if ( '' === $recipient ) {
			$recipient = trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );
		}
		$phone        = trim( (string) $order->get_billing_phone() );
		$masked_phone = nexxi_kids_zalo_mask_phone( $phone );
		$masked_addr  = nexxi_kids_zalo_mask_address( $order );

		$line_block = $idx . '. Đơn #' . $order_number . ' (' . $order_time . ') — ' . ( '' !== $recipient ? $recipient : 'Khách lẻ' ) . ( '' !== $masked_phone ? ' - ' . $masked_phone : '' );
		if ( '' !== $masked_addr ) {
			$line_block .= "\n   • Đ/c: " . $masked_addr;
		}
		$line_block .= "\n   • Tổng: " . number_format( $order_total, 0, ',', '.' ) . 'đ (' . ( $order->get_payment_method_title() ?: 'COD' ) . ')';

		$prepared[] = array(
			'order'      => $order,
			'line_block' => $line_block,
			'order_data' => array(
				'order_id'     => $order->get_id(),
				'order_number' => $order_number,
				'time'         => $order_time,
				'customer'     => $recipient,
				'phone'        => $masked_phone,
				'address'      => $masked_addr,
				'items_count'  => $ord_qty,
				'items_text'   => implode( '; ', $item_brief ),
				'total'        => $order_total,
			),
		);
		++$idx;
	}

	$order_count = count( $prepared );
	if ( $order_count <= 0 || $total_items <= 0 ) {
		return array();
	}

	// Reserve ~360 characters for header + footer envelope so body + envelope <= $max_chars.
	$body_budget = max( 450, $max_chars - 360 );
	$raw_groups  = array();
	$cur_group   = array();
	$cur_len     = 0;

	foreach ( $prepared as $entry ) {
		$b_len = $len_fn( $entry['line_block'] );
		$add   = empty( $cur_group ) ? $b_len : ( $b_len + 2 );
		if ( ! empty( $cur_group ) && ( $cur_len + $add ) > $body_budget ) {
			$raw_groups[] = $cur_group;
			$cur_group    = array( $entry );
			$cur_len      = $b_len;
		} else {
			$cur_group[] = $entry;
			$cur_len    += $add;
		}
	}
	if ( ! empty( $cur_group ) ) {
		$raw_groups[] = $cur_group;
	}

	$total_parts = count( $raw_groups );
	$out_chunks  = array();

	foreach ( $raw_groups as $g_idx => $group ) {
		$part_num    = $g_idx + 1;
		$part_suffix = $total_parts > 1 ? sprintf( ' (Phần %d/%d)', $part_num, $total_parts ) : '';
		$part_orders = array();
		$part_blocks = array();
		$part_data   = array();

		foreach ( $group as $entry ) {
			$part_orders[] = $entry['order'];
			$part_blocks[] = $entry['line_block'];
			$part_data[]   = $entry['order_data'];
		}

		$lines = array();
		if ( $is_overnight ) {
			$lines[] = '🌅 TỔNG HỢP ĐƠN HÀNG NGOÀI GIỜ HOẠT ĐỘNG' . $part_suffix;
			$lines[] = '⏰ Khung giờ: ' . $window_str;
			$lines[] = '📦 Phát sinh ngoài giờ: ' . $order_count . ' ĐƠN HÀNG MỚI' . ( $total_parts > 1 ? sprintf( ' (Phần %d/%d: %d đơn)', $part_num, $total_parts, count( $part_orders ) ) : '' );
		} else {
			$lines[] = '🔔 BÁO CÁO ĐƠN HÀNG MỚI ĐỢT QUÉT' . $part_suffix;
			$lines[] = '⏰ Khung giờ quét: ' . $window_str;
			$lines[] = '📦 Phát sinh mới: ' . $order_count . ' ĐƠN HÀNG' . ( $total_parts > 1 ? sprintf( ' (Phần %d/%d: %d đơn)', $part_num, $total_parts, count( $part_orders ) ) : '' );
		}
		$lines[] = '🛍️ Tổng SL cần nhặt: ' . $total_items . ' sản phẩm  |  💰 Tổng: ' . number_format( $total_revenue, 0, ',', '.' ) . 'đ';
		$lines[] = '────────────────────';
		$lines[] = implode( "\n\n", $part_blocks );
		$lines[] = '────────────────────';
		$lines[] = '👉 Kho vui lòng kiểm tra và xử lý đóng hàng cho ' . ( $total_parts > 1 ? sprintf( '%d/%d đơn trên!', count( $part_orders ), $order_count ) : ( $order_count . ' đơn trên!' ) );

		$text = implode( "\n", $lines );

		$out_chunks[] = array(
			'orders'      => $part_orders,
			'text'        => $text,
			'part_num'    => $part_num,
			'total_parts' => $total_parts,
			'payload'     => array(
				'event'          => $is_overnight ? 'overnight_orders_summary' : 'batch_orders_scan',
				'part_num'       => $part_num,
				'total_parts'    => $total_parts,
				'window_from'    => wp_date( 'Y-m-d H:i:s', $from_ts ),
				'window_to'      => wp_date( 'Y-m-d H:i:s', $to_ts ),
				'window_display' => $window_str,
				'orders_count'   => count( $part_orders ),
				'batch_orders'   => $order_count,
				'items_count'    => $total_items,
				'total_revenue'  => $total_revenue,
				'orders'         => $part_data,
				'message_text'   => $text,
			),
		);
	}

	return $out_chunks;
}

/**
 * Format a batch of newly generated orders within a scan window (`$from_ts` -> `$to_ts`)
 * into a consolidated Zalo group notification message.
 *
 * @param WC_Order[] $orders        Orders in this scan batch.
 * @param int        $from_ts       Window start Unix timestamp.
 * @param int        $to_ts         Window end Unix timestamp.
 * @param bool       $is_overnight  True when summarizing off-hours/overnight orders at active start time (e.g. 08:00 AM).
 * @param int|null   $display_to_ts Optional clean display end timestamp for header text.
 * @return array{text:string,payload:array,chunks:array}
 */
function nexxi_kids_format_zalo_batch_orders_message( array $orders, $from_ts, $to_ts, $is_overnight = false, $display_to_ts = null ) {
	$chunks = nexxi_kids_build_zalo_batch_order_chunks( $orders, $from_ts, $to_ts, $is_overnight, 1750, $display_to_ts );
	if ( empty( $chunks ) ) {
		return array(
			'text'    => '',
			'payload' => array(),
			'chunks'  => array(),
		);
	}
	return array(
		'text'    => $chunks[0]['text'],
		'payload' => $chunks[0]['payload'],
		'chunks'  => $chunks,
	);
}

/**
 * Send consolidated Zalo notifications for a batch of orders scanned in `[$from_ts, $to_ts]`.
 * Automatically self-heals each order before counting items, filters out 0-qty anomalous orders
 * (sending a one-time anomaly alert without marking them warehouse-notified), splits large batches
 * into sequential parts (each <= 1,750 chars), and marks each part's valid orders as notified.
 *
 * @param WC_Order[] $orders        Orders in the batch.
 * @param int        $from_ts       Start timestamp (data filter boundary).
 * @param int        $to_ts         End timestamp (data filter boundary / grace cutoff).
 * @param bool       $is_overnight  True if overnight summary scan.
 * @param int|null   $display_to_ts Optional clean display end timestamp (e.g. scan `$now_ts`) for header text.
 * @return array{sent_channels:int,notified_orders:int,skipped_zero_qty:int,last_order_ts:int,errors:string[]}
 */
function nexxi_kids_send_zalo_batch_orders_notification( array $orders, $from_ts, $to_ts, $is_overnight = false, $display_to_ts = null ) {
	$cfg                    = nexxi_kids_zalo_notify_settings();
	$valid_orders           = array();
	$skipped_zero_qty       = 0;
	$zero_qty_order_numbers = array();
	$errors                 = array();

	foreach ( $orders as $ord ) {
		if ( ! $ord instanceof WC_Order ) {
			continue;
		}
		$checked = nexxi_kids_zalo_heal_and_count_order_qty( $ord );
		$ord     = $checked['order'];
		$ord_qty = (int) $checked['qty'];
		if ( $ord_qty <= 0 ) {
			nexxi_kids_zalo_send_zero_qty_anomaly_alert( $ord, $cfg );
			++$skipped_zero_qty;
			$zero_qty_order_numbers[] = '#' . $ord->get_order_number();
			continue;
		}
		$valid_orders[] = $ord;
	}

	if ( $skipped_zero_qty > 0 ) {
		$errors[] = sprintf(
			'Đã chặn %d đơn có 0 sản phẩm (%s) — không gửi phiếu nhặt hàng và đã phát cảnh báo lỗi đồng bộ.',
			$skipped_zero_qty,
			implode( ', ', $zero_qty_order_numbers )
		);
	}

	if ( empty( $valid_orders ) ) {
		return array(
			'sent_channels'    => 0,
			'notified_orders'  => 0,
			'skipped_zero_qty' => $skipped_zero_qty,
			'last_order_ts'    => 0,
			'errors'           => $errors,
		);
	}

	$chunks = nexxi_kids_build_zalo_batch_order_chunks( $valid_orders, $from_ts, $to_ts, $is_overnight, 1750, $display_to_ts );
	if ( empty( $chunks ) ) {
		return array(
			'sent_channels'    => 0,
			'notified_orders'  => 0,
			'skipped_zero_qty' => $skipped_zero_qty,
			'last_order_ts'    => 0,
			'errors'           => $errors,
		);
	}

	$total_sent_ch   = 0;
	$notified_orders = 0;
	$last_order_ts   = 0;
	$total_batch_cnt = count( $valid_orders );

	foreach ( $chunks as $c_idx => $chunk ) {
		if ( $c_idx > 0 ) {
			usleep( 250000 );
		}

		$part_label = $chunk['total_parts'] > 1 ? sprintf( ' [Phần %d/%d]', $chunk['part_num'], $chunk['total_parts'] ) : '';
		$delivery   = nexxi_kids_zalo_deliver_message( $chunk['text'], array(), $cfg, false );
		$chunk_sent = (int) $delivery['sent'];
		foreach ( (array) $delivery['errors'] as $d_err ) {
			$errors[] = $d_err . $part_label;
		}

		if ( '' !== $cfg['webhook_url'] && 0 === strpos( $cfg['webhook_url'], 'http' ) ) {
			$wh_res = wp_remote_post(
				$cfg['webhook_url'],
				array(
					'timeout' => 10,
					'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
					'body'    => wp_json_encode( $chunk['payload'] ),
				)
			);
			if ( ! is_wp_error( $wh_res ) && wp_remote_retrieve_response_code( $wh_res ) < 400 ) {
				++$chunk_sent;
			} elseif ( is_wp_error( $wh_res ) ) {
				$errors[] = 'Webhook' . $part_label . ': ' . $wh_res->get_error_message();
			}
		}

		if ( $chunk_sent > 0 ) {
			$total_sent_ch = max( $total_sent_ch, $chunk_sent );
			$now_mysql     = current_time( 'mysql' );
			foreach ( $chunk['orders'] as $ord ) {
				if ( ! $ord instanceof WC_Order ) {
					continue;
				}
				$ord->update_meta_data( '_nexxi_zalo_warehouse_notified', 'yes' );
				$ord->update_meta_data( '_nexxi_zalo_warehouse_pending', 'no' );
				$ord->update_meta_data( '_nexxi_zalo_warehouse_notified_at', $now_mysql );
				$ord->save_meta_data();
				$ord->add_order_note(
					sprintf(
						'NEXXI Kho Zalo: Đã gửi thông báo tổng hợp đợt quét (%d đơn%s) tới %d kênh Zalo/Webhook.',
						$total_batch_cnt,
						$part_label,
						$chunk_sent
					)
				);
				$ord_dt = $ord->get_date_created();
				if ( $ord_dt && $ord_dt->getTimestamp() > $last_order_ts ) {
					$last_order_ts = (int) $ord_dt->getTimestamp();
				}
				++$notified_orders;
			}
		} else {
			// Stop sending subsequent parts in this cycle if the current part failed across all channels.
			break;
		}
	}

	return array(
		'sent_channels'    => $total_sent_ch,
		'notified_orders'  => $notified_orders,
		'skipped_zero_qty' => $skipped_zero_qty,
		'last_order_ts'    => $last_order_ts,
		'errors'           => $errors,
	);
}

/**
 * Acquire an atomic database-level lock for Zalo order scanning.
 *
 * Layer 1: MySQL/MariaDB session lock `GET_LOCK('nexxi_zalo_order_scan', 0)`.
 * Layer 2: Stale row cleanup (>90s) + atomic `INSERT IGNORE` on `wp_options` unique key.
 * Layer 3: Fast-read transient (`nexxi_zalo_scan_running_lock`, 90s) for `wp_loaded`.
 *
 * @return bool True if lock acquired, false if another scan holds the lock.
 */
function nexxi_kids_zalo_acquire_scan_lock() {
	global $wpdb;

	if ( isset( $wpdb ) && is_object( $wpdb ) ) {
		// Layer 1: Atomic MySQL/MariaDB session lock (non-blocking).
		$got = $wpdb->get_var( "SELECT GET_LOCK('nexxi_zalo_order_scan', 0)" );
		if ( null !== $got && 1 !== (int) $got ) {
			return false;
		}

		// Layer 2: Remove stale atomic option lock (>90s) then insert atomically via UNIQUE option_name.
		$stale_cutoff = time() - 90;
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
				'nexxi_zalo_scan_atomic_lock',
				$stale_cutoff
			)
		);

		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				'nexxi_zalo_scan_atomic_lock',
				(string) time()
			)
		);
		if ( false !== $inserted && (int) $inserted <= 0 ) {
			$wpdb->get_var( "SELECT RELEASE_LOCK('nexxi_zalo_order_scan')" );
			return false;
		}
	}

	// Layer 3: Fast-read signal for lightweight `wp_loaded` checks.
	set_transient( 'nexxi_zalo_scan_running_lock', (string) time(), 90 );

	return true;
}

/**
 * Release the atomic database-level lock for Zalo order scanning in strict LIFO order.
 */
function nexxi_kids_zalo_release_scan_lock() {
	global $wpdb;

	delete_transient( 'nexxi_zalo_scan_running_lock' );

	if ( isset( $wpdb ) && is_object( $wpdb ) ) {
		$wpdb->delete(
			$wpdb->options,
			array( 'option_name' => 'nexxi_zalo_scan_atomic_lock' ),
			array( '%s' )
		);
		wp_cache_delete( 'nexxi_zalo_scan_atomic_lock', 'options' );
		$wpdb->get_var( "SELECT RELEASE_LOCK('nexxi_zalo_order_scan')" );
	} else {
		delete_option( 'nexxi_zalo_scan_atomic_lock' );
	}
}

/**
 * Scan and send a consolidated Zalo notification for all new orders generated since the previous scan checkpoint.
 *
 * - Example 1: Scan batch 09:01 -> 09:30 has 10 orders => sends consolidated message(s) reporting 10 orders.
 * - Example 2: Scan batch 09:31 -> 10:00 has 2 orders  => sends 1 consolidated message reporting 2 orders.
 * - Example 3: Outside active hours (e.g. after 16:20/17:30 until 08:00 next morning) => holds all off-hours orders
 *   and sends consolidated summary message(s) at 08:00 AM the next day.
 *
 * @param bool $force_manual True when triggered manually by Admin button or explicit authorized `?force=1`.
 * @return array{processed:int,sent_orders:int,skipped_zero_qty:int,skipped_hours:bool,locked:bool,window_str:string,errors:string[]}
 */
function nexxi_kids_run_zalo_order_scan( $force_manual = false ) {
	$cfg = nexxi_kids_zalo_notify_settings();
	if ( ! $force_manual && '1' !== $cfg['enabled'] ) {
		return array(
			'processed'        => 0,
			'sent_orders'      => 0,
			'skipped_zero_qty' => 0,
			'skipped_hours'    => false,
			'locked'           => false,
			'window_str'       => '',
			'errors'           => array(),
		);
	}

	if ( ! $force_manual && ! nexxi_kids_zalo_is_within_active_hours( $cfg ) ) {
		return array(
			'processed'        => 0,
			'sent_orders'      => 0,
			'skipped_zero_qty' => 0,
			'skipped_hours'    => true,
			'locked'           => false,
			'window_str'       => '',
			'errors'           => array(),
		);
	}

	// Unconditional atomic database lock (enforced even when $force_manual === true).
	if ( ! nexxi_kids_zalo_acquire_scan_lock() ) {
		return array(
			'processed'        => 0,
			'sent_orders'      => 0,
			'skipped_zero_qty' => 0,
			'skipped_hours'    => false,
			'locked'           => true,
			'window_str'       => '',
			'errors'           => array(),
		);
	}

	try {
		$now_ts        = time();
		$grace_sec     = $force_manual ? 3 : 15;
		$scan_until_ts = $now_ts - $grace_sec;
		$from_ts       = (int) get_option( 'nexxi_zalo_last_scan_ts', 0 );
		if ( $from_ts <= 0 ) {
			$from_ts = $scan_until_ts;
			update_option( 'nexxi_zalo_last_scan_ts', $from_ts, false );
		}

		if ( $scan_until_ts < $from_ts ) {
			if ( ! $force_manual ) {
				$next_ts = nexxi_kids_get_next_aligned_scan_timestamp( $cfg, $now_ts );
				update_option( 'nexxi_zalo_next_scan_ts', $next_ts, false );
			}
			return array(
				'processed'        => 0,
				'sent_orders'      => 0,
				'skipped_zero_qty' => 0,
				'skipped_hours'    => false,
				'locked'           => false,
				'window_str'       => wp_date( 'H:i', $from_ts ) . ' ➔ ' . wp_date( 'H:i - d/m/Y', $now_ts ),
				'errors'           => array(),
			);
		}

		// Determine if this scan is the morning summary of overnight/off-hours orders (e.g. 08:00 AM).
		// Use a 60s buffer below $today_start so an 08:00 scan checkpoint saved with 15s grace (07:59:45)
		// does not falsely classify the next daytime scan (e.g. 08:05/08:15) as overnight.
		$is_overnight = false;
		if ( '1' === (string) $cfg['active_hours_enabled'] ) {
			$tz          = wp_timezone();
			$now_dt      = ( new DateTimeImmutable( '@' . $now_ts ) )->setTimezone( $tz );
			$start_min   = nexxi_kids_zalo_time_to_minutes( $cfg['active_start_time'], 480 );
			$today_start = $now_dt->setTime( (int) floor( $start_min / 60 ), (int) ( $start_min % 60 ), 0 )->getTimestamp();
			if ( $from_ts < ( $today_start - 60 ) && $now_ts >= $today_start ) {
				$is_overnight = true;
			}
		}

		$pending         = nexxi_kids_get_pending_zalo_orders( 200, $from_ts, $scan_until_ts );
		$pending_count   = count( $pending );
		$display_from_ts = $from_ts;
		if ( (int) wp_date( 's', $display_from_ts ) >= 40 && ( (int) wp_date( 'i', $display_from_ts + 20 ) % 5 === 0 ) ) {
			$display_from_ts += ( 60 - (int) wp_date( 's', $display_from_ts ) );
		}
		$window_str       = wp_date( 'H:i', $display_from_ts ) . ' ➔ ' . wp_date( 'H:i - d/m/Y', $now_ts );
		$sent_orders      = 0;
		$skipped_zero_qty = 0;
		$last_ord_ts      = 0;
		$errors           = array();

		if ( $pending_count > 0 ) {
			$batch_res        = nexxi_kids_send_zalo_batch_orders_notification( $pending, $from_ts, $scan_until_ts, $is_overnight, $now_ts );
			$sent_orders      = (int) ( $batch_res['notified_orders'] ?? 0 );
			$skipped_zero_qty = (int) ( $batch_res['skipped_zero_qty'] ?? 0 );
			$last_ord_ts      = (int) ( $batch_res['last_order_ts'] ?? 0 );
			$errors           = (array) ( $batch_res['errors'] ?? array() );
		}

		$handled_orders = $sent_orders + $skipped_zero_qty;

		// Advance checkpoint strictly to $scan_until_ts (never $now_ts) so orders created in the trailing
		// grace window [$scan_until_ts .. $now_ts] are guaranteed to be picked up in the next scan cycle.
		if ( 0 === $pending_count || $handled_orders >= $pending_count ) {
			update_option( 'nexxi_zalo_last_scan_ts', $scan_until_ts, false );
			update_option( 'nexxi_zalo_last_scan_time', wp_date( 'H:i:s - d/m/Y', $now_ts ), false );
			$next_ts = nexxi_kids_get_next_aligned_scan_timestamp( $cfg, $now_ts );
			update_option( 'nexxi_zalo_next_scan_ts', $next_ts, false );
			if ( ! empty( $errors ) ) {
				update_option(
					'nexxi_zalo_last_scan_error',
					wp_date( 'H:i:s d/m/Y', $now_ts ) . ' — ' . implode( '; ', $errors ),
					false
				);
			} else {
				update_option( 'nexxi_zalo_last_scan_error', '', false );
			}
		} else {
			if ( $sent_orders > 0 && $last_ord_ts > $from_ts ) {
				update_option( 'nexxi_zalo_last_scan_ts', min( $last_ord_ts, $scan_until_ts ), false );
				update_option( 'nexxi_zalo_last_scan_time', wp_date( 'H:i:s - d/m/Y', $now_ts ), false );
			}
			// Schedule a fast retry in 2 minutes so remaining orders are delivered promptly.
			update_option( 'nexxi_zalo_next_scan_ts', $now_ts + 120, false );
			if ( ! empty( $errors ) ) {
				update_option(
					'nexxi_zalo_last_scan_error',
					wp_date( 'H:i:s d/m/Y', $now_ts ) . ' — ' . implode( '; ', $errors ),
					false
				);
			}
		}

		return array(
			'processed'        => $pending_count,
			'sent_orders'      => $sent_orders,
			'skipped_zero_qty' => $skipped_zero_qty,
			'skipped_hours'    => false,
			'locked'           => false,
			'window_str'       => $window_str,
			'errors'           => $errors,
		);
	} finally {
		nexxi_kids_zalo_release_scan_lock();
	}
}

/**
 * Queue a newly placed order and either send immediately (if interval=0 and within active hours)
 * or leave for the next scheduled batch scan / 08:00 AM overnight summary.
 *
 * Strictly skips `pending` orders mid-checkout so meta/notes are never written before payment
 * transition completes, and deduplicates across checkout + status-transition hooks.
 *
 * @param int|WC_Order $order_or_id Order ID or WC_Order object.
 */
function nexxi_kids_handle_new_order_zalo_queue( $order_or_id ) {
	static $processed_in_request = array();

	$order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order( (int) $order_or_id );
	if ( ! $order instanceof WC_Order ) {
		return;
	}

	// Never call save_meta_data() or add_order_note() while the order is still `pending` mid-checkout.
	if ( $order->has_status( 'pending' ) || ! $order->has_status( array( 'processing', 'on-hold', 'completed' ) ) ) {
		return;
	}

	$order_id = (int) $order->get_id();
	if ( $order_id > 0 && isset( $processed_in_request[ $order_id ] ) ) {
		return;
	}

	// Prevent duplicate processing across checkout + order status transition hooks.
	if (
		'yes' === (string) $order->get_meta( '_nexxi_zalo_warehouse_notified' )
		|| 'yes' === (string) $order->get_meta( '_nexxi_zalo_warehouse_queued_note' )
	) {
		return;
	}

	// Ensure scan checkpoint is initialized so this new order is included in the current window.
	if ( (int) get_option( 'nexxi_zalo_last_scan_ts', 0 ) <= 0 ) {
		update_option( 'nexxi_zalo_last_scan_ts', time() - 20, false );
	}

	$cfg = nexxi_kids_zalo_notify_settings();
	if ( '1' !== $cfg['enabled'] ) {
		$order->update_meta_data( '_nexxi_zalo_warehouse_pending', 'yes' );
		$order->save_meta_data();
		return;
	}

	if ( $order_id > 0 ) {
		$processed_in_request[ $order_id ] = true;
	}

	$order->update_meta_data( '_nexxi_zalo_warehouse_pending', 'yes' );
	$order->update_meta_data( '_nexxi_zalo_warehouse_queued_note', 'yes' );
	$order->save_meta_data();

	$interval_min = (int) $cfg['scan_interval'];
	$in_hours     = nexxi_kids_zalo_is_within_active_hours( $cfg );

	// Send immediately ONLY if interval is set to Instant (0) AND current time is within active hours.
	if ( $interval_min <= 0 && $in_hours ) {
		$oid_async = $order->get_id();
		if ( function_exists( 'nexxi_meta_capi_queue_job' ) && $oid_async > 0 ) {
			nexxi_meta_capi_queue_job( static function () use ( $oid_async ) {
				$fresh_order = wc_get_order( $oid_async );
				if ( $fresh_order instanceof WC_Order ) {
					nexxi_kids_send_zalo_order_notification( $fresh_order, false );
				}
			} );
		} else {
			nexxi_kids_send_zalo_order_notification( $order, false );
		}
	} else {
		$reason = ! $in_hours
			? sprintf( 'đặt ngoài khung giờ hoạt động (%s – %s), sẽ tổng hợp báo lúc %s sáng kế tiếp', $cfg['active_start_time'], $cfg['active_end_time'], $cfg['active_start_time'] )
			: sprintf( 'chờ tổng hợp ở đợt quét định kỳ (%d phút/lần)', $interval_min );
		$order->add_order_note( 'NEXXI Kho Zalo: Đơn hàng đã ghi nhận (' . $reason . ').' );
	}
}

// Trigger automatically when a new order is placed on Checkout or transitions to a fulfillable status.
add_action( 'woocommerce_checkout_order_processed', 'nexxi_kids_handle_new_order_zalo_queue', 25, 1 );
add_action( 'woocommerce_store_api_checkout_order_processed', 'nexxi_kids_handle_new_order_zalo_queue', 25, 1 );
add_action( 'woocommerce_order_status_processing', 'nexxi_kids_handle_new_order_zalo_queue', 25, 1 );
add_action( 'woocommerce_order_status_on-hold', 'nexxi_kids_handle_new_order_zalo_queue', 25, 1 );
add_action( 'woocommerce_order_status_completed', 'nexxi_kids_handle_new_order_zalo_queue', 25, 1 );

/**
 * Register custom WP-Cron intervals & background scanner for Zalo order notifications.
 */
add_filter(
	'cron_schedules',
	static function ( $schedules ) {
		$mins = array( 5, 15, 30, 60, 120, 180 );
		foreach ( $mins as $m ) {
			$key = 'nexxi_zalo_every_' . $m . 'm';
			if ( ! isset( $schedules[ $key ] ) ) {
				$schedules[ $key ] = array(
					'interval' => $m * MINUTE_IN_SECONDS,
					'display'  => sprintf( 'Mỗi %d phút (NEXXI Zalo Kho)', $m ),
				);
			}
		}
		return $schedules;
	}
);

add_action(
	'nexxi_zalo_order_scan_cron_event',
	static function () {
		$next_ts = (int) get_option( 'nexxi_zalo_next_scan_ts', 0 );
		if ( $next_ts > 0 && time() < $next_ts ) {
			return;
		}
		nexxi_kids_run_zalo_order_scan( false );
	}
);

/**
 * Ensure WP-Cron schedule is aligned to exact clock boundaries (e.g. 08:00, 08:30, 09:00, 09:30...),
 * and run a lightweight timestamp check on `wp_loaded` so scans happen right on schedule without blocking page loads.
 *
 * @param bool $force_update True when settings were just saved in Admin.
 */
function nexxi_kids_sync_zalo_scan_cron( $force_update = false ) {
	$existing_next = (int) get_option( 'nexxi_zalo_next_scan_ts', 0 );
	if ( ! $force_update && $existing_next > 0 ) {
		return;
	}

	$cfg          = nexxi_kids_zalo_notify_settings( (bool) $force_update );
	$interval_min = (int) $cfg['scan_interval'];
	$eff_min      = $interval_min > 0 ? $interval_min : 15;
	$allowed      = array( 5, 15, 30, 60, 120, 180 );
	if ( ! in_array( $eff_min, $allowed, true ) ) {
		$eff_min = 15;
	}
	$sched_key = 'nexxi_zalo_every_' . $eff_min . 'm';
	$hook      = 'nexxi_zalo_order_scan_cron_event';

	if ( (int) get_option( 'nexxi_zalo_last_scan_ts', 0 ) <= 0 ) {
		update_option( 'nexxi_zalo_last_scan_ts', time(), false );
		update_option( 'nexxi_zalo_last_scan_time', wp_date( 'H:i:s - d/m/Y' ), false );
	}

	$next_aligned = nexxi_kids_get_next_aligned_scan_timestamp( $cfg, time() );
	update_option( 'nexxi_zalo_next_scan_ts', $next_aligned, false );

	if ( '1' === $cfg['enabled'] ) {
		$current_sched = wp_get_schedule( $hook );
		if ( $current_sched !== $sched_key || $force_update ) {
			wp_clear_scheduled_hook( $hook );
			wp_schedule_event( $next_aligned, $sched_key, $hook );
		}
	} else {
		if ( wp_next_scheduled( $hook ) ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}
add_action( 'admin_init', 'nexxi_kids_sync_zalo_scan_cron', 20 );

add_action(
	'wp_loaded',
	static function () {
		if ( wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		if ( get_transient( 'nexxi_zalo_scan_running_lock' ) ) {
			return;
		}
		$cfg = nexxi_kids_zalo_notify_settings();
		if ( '1' !== $cfg['enabled'] || ! nexxi_kids_zalo_is_within_active_hours( $cfg ) ) {
			return;
		}
		$now_ts  = time();
		$next_ts = (int) get_option( 'nexxi_zalo_next_scan_ts', 0 );
		if ( $next_ts <= 0 ) {
			$next_ts = nexxi_kids_get_next_aligned_scan_timestamp( $cfg, $now_ts );
			update_option( 'nexxi_zalo_next_scan_ts', $next_ts, false );
			return;
		}
		if ( $now_ts >= $next_ts ) {
			// Set a short 90-second guard so concurrent page loads don't stampede while shutdown runs;
			// nexxi_kids_run_zalo_order_scan() will set the final aligned timestamp once completed.
			update_option( 'nexxi_zalo_next_scan_ts', $now_ts + 90, false );

			// Run the Zalo scan in shutdown AFTER flushing the HTTP response to the browser (zero page load delay)
			add_action(
				'shutdown',
				static function () {
					if ( function_exists( 'ignore_user_abort' ) ) {
						@ignore_user_abort( true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					}
					if ( function_exists( 'set_time_limit' ) ) {
						@set_time_limit( 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					}
					if ( function_exists( 'litespeed_finish_request' ) ) {
						@litespeed_finish_request(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					} elseif ( function_exists( 'fastcgi_finish_request' ) ) {
						@fastcgi_finish_request(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					}
					nexxi_kids_run_zalo_order_scan( false );
				},
				999
			);
		}
	},
	30
);

/**
 * Add WP Admin submenu under WooCommerce AND Settings for Zalo Warehouse Notifications.
 */
add_action(
	'admin_menu',
	static function () {
		if ( class_exists( 'WooCommerce' ) ) {
			add_submenu_page(
				'woocommerce',
				'Thông Báo Đơn Hàng Zalo Kho – NEXXI',
				'🔔 Thông báo Zalo Kho',
				'manage_options',
				'nexxi-zalo-warehouse',
				'nexxi_kids_render_zalo_warehouse_admin_page'
			);
		}
		add_options_page(
			'Thông Báo Đơn Hàng Zalo Kho – NEXXI',
			'Thông báo Zalo Kho',
			'manage_options',
			'nexxi-zalo-warehouse',
			'nexxi_kids_render_zalo_warehouse_admin_page'
		);
	},
	30
);

/**
 * AJAX Handler in WP Admin for:
 * - Scanning `getUpdates` to automatically fetch Chat IDs of users/groups who messaged the Bot
 * - Activating Webhook mode (`setWebhook`)
 * - Sending a realistic Test Order Notification to Zalo
 */
add_action(
	'wp_ajax_nexxi_zalo_admin_action',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Không có quyền thực hiện.' ) );
		}
		check_ajax_referer( 'nexxi_zalo_admin_nonce', 'nonce' );

		$sub_action       = isset( $_POST['sub_action'] ) ? sanitize_key( wp_unslash( $_POST['sub_action'] ) ) : '';
		$provider         = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		$pancake_token    = isset( $_POST['pancake_token'] ) ? sanitize_text_field( wp_unslash( $_POST['pancake_token'] ) ) : '';
		$pancake_page_id  = isset( $_POST['pancake_page_id'] ) ? sanitize_text_field( wp_unslash( $_POST['pancake_page_id'] ) ) : '';
		$pancake_conv_ids = isset( $_POST['pancake_conversation_ids'] ) ? sanitize_textarea_field( wp_unslash( $_POST['pancake_conversation_ids'] ) ) : null;
		$pancake_fallback = isset( $_POST['pancake_fallback_bot'] ) ? sanitize_text_field( wp_unslash( $_POST['pancake_fallback_bot'] ) ) : null;
		$bot_token        = isset( $_POST['bot_token'] ) ? sanitize_text_field( wp_unslash( $_POST['bot_token'] ) ) : '';
		$chat_ids         = isset( $_POST['chat_ids'] ) ? sanitize_textarea_field( wp_unslash( $_POST['chat_ids'] ) ) : '';
		$dsar_enabled     = isset( $_POST['dsar_enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['dsar_enabled'] ) ) : null;
		$dsar_conv_ids    = isset( $_POST['dsar_pancake_conversation_ids'] ) ? sanitize_textarea_field( wp_unslash( $_POST['dsar_pancake_conversation_ids'] ) ) : null;
		$dsar_chat_ids    = isset( $_POST['dsar_chat_ids'] ) ? sanitize_textarea_field( wp_unslash( $_POST['dsar_chat_ids'] ) ) : null;

		if ( in_array( $provider, array( 'pancake_zalo', 'zalo_bot' ), true ) ) {
			update_option( 'nexxi_zalo_provider', $provider );
		}
		if ( isset( $_POST['pancake_token'] ) && '' !== $pancake_token ) {
			update_option( 'nexxi_zalo_pancake_token', $pancake_token );
			$extracted_pid = nexxi_kids_pancake_extract_page_id_from_token( $pancake_token );
			if ( '' !== $extracted_pid && ( '' === $pancake_page_id || ( $pancake_page_id !== $extracted_pid && ! preg_match( '/^(pzl_|[0-9]+)/', $pancake_page_id ) ) ) ) {
				$pancake_page_id = $extracted_pid;
			}
		}
		if ( isset( $_POST['pancake_page_id'] ) && '' !== $pancake_page_id ) {
			update_option( 'nexxi_zalo_pancake_page_id', $pancake_page_id );
		}
		if ( null !== $pancake_conv_ids ) {
			update_option( 'nexxi_zalo_pancake_conversation_ids', $pancake_conv_ids );
		}
		if ( null !== $pancake_fallback ) {
			update_option( 'nexxi_zalo_pancake_fallback_bot', '1' === $pancake_fallback ? '1' : '0' );
		}
		if ( '' !== $bot_token ) {
			update_option( 'nexxi_zalo_bot_token', $bot_token );
		}
		if ( isset( $_POST['chat_ids'] ) ) {
			update_option( 'nexxi_zalo_chat_ids', $chat_ids );
		}
		if ( null !== $dsar_enabled ) {
			update_option( 'nexxi_zalo_dsar_enabled', '1' === $dsar_enabled ? '1' : '0' );
		}
		if ( null !== $dsar_conv_ids ) {
			update_option( 'nexxi_zalo_dsar_pancake_conversation_ids', $dsar_conv_ids );
		}
		if ( null !== $dsar_chat_ids ) {
			update_option( 'nexxi_zalo_dsar_chat_ids', $dsar_chat_ids );
		}

		$cfg = nexxi_kids_zalo_notify_settings( true );

		// 0a. List synced Zalo groups/conversations from Pancake Chat.
		if ( 'pancake_list_conversations' === $sub_action ) {
			$convs = nexxi_kids_pancake_fetch_conversations( $cfg['pancake_token'], $cfg['pancake_page_id'], 15 );
			if ( is_wp_error( $convs ) ) {
				wp_send_json_error( array( 'message' => $convs->get_error_message() ) );
			}
			$resolved_pid = '' !== $cfg['pancake_page_id']
				? $cfg['pancake_page_id']
				: nexxi_kids_pancake_extract_page_id_from_token( $cfg['pancake_token'] );
			if ( '' !== $resolved_pid ) {
				update_option( 'nexxi_zalo_pancake_page_id', $resolved_pid );
			}
			wp_send_json_success(
				array(
					'message'       => sprintf( '🎉 Đã tải %d nhóm/hội thoại Zalo từ Pancake! Bấm vào tên nhóm/hội thoại bên dưới để chọn nhận thông báo đơn hàng.', count( $convs ) ),
					'page_id'       => $resolved_pid,
					'conversations' => $convs,
				)
			);
		}

		// 0. Lightweight poll for newly added Chat IDs (when Webhook auto-add is active).
		if ( 'poll_saved_chats' === $sub_action ) {
			wp_send_json_success(
				array(
					'chat_ids'         => implode( "\n", nexxi_kids_zalo_parse_chat_ids() ),
					'known'            => get_option( 'nexxi_zalo_known_chats', array() ),
					'webhook_auto_add' => $cfg['webhook_auto_add'],
				)
			);
		}

		// 1. Scan latest messages via `getUpdates` to auto-discover Chat IDs.
		if ( 'scan_updates' === $sub_action ) {
			// Delete webhook first so getUpdates is allowed by Zalo Bot API.
			nexxi_kids_zalo_bot_request( 'deleteWebhook', array(), $cfg['bot_token'], 8 );
			update_option( 'nexxi_zalo_webhook_auto_add', '0' );

			$me_res = nexxi_kids_zalo_bot_request( 'getMe', array(), $cfg['bot_token'], 8 );
			if ( is_array( $me_res ) && ! empty( $me_res['result'] ) ) {
				update_option( 'nexxi_zalo_bot_info', $me_res['result'], false );
			}

			$up_res = nexxi_kids_zalo_bot_request(
				'getUpdates',
				array( 'timeout' => 12 ),
				$cfg['bot_token'],
				16
			);

			if ( is_wp_error( $up_res ) ) {
				wp_send_json_error( array( 'message' => $up_res->get_error_message() ) );
			}

			$found = array();
			$list  = array();
			if ( isset( $up_res['result'] ) && is_array( $up_res['result'] ) ) {
				$list = ( isset( $up_res['result']['chat'] ) || isset( $up_res['result']['message'] ) || isset( $up_res['result']['sender'] ) )
					? array( $up_res['result'] )
					: $up_res['result'];
			}

			foreach ( $list as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$ext = nexxi_kids_zalo_extract_chat_from_update( $item );
				if ( $ext && '' !== $ext['chat_id'] ) {
					nexxi_kids_zalo_add_chat_id( $ext['chat_id'], $ext['name'] );
					$found[ $ext['chat_id'] ] = $ext['name'] ? $ext['name'] . ' (' . $ext['chat_id'] . ')' : $ext['chat_id'];
					nexxi_kids_zalo_bot_request(
						'sendMessage',
						array(
							'chat_id' => $ext['chat_id'],
							'text'    => "✅ NEXXI Kids Kho: Đã kết nối nhận thông báo đơn hàng thành công!\n• Mã Chat ID: " . $ext['chat_id'],
						),
						$cfg['bot_token'],
						8
					);
				}
			}

			$all_ids = implode( "\n", nexxi_kids_zalo_parse_chat_ids() );
			if ( ! empty( $found ) ) {
				wp_send_json_success(
					array(
						'message'          => '🎉 Đã bắt được tin nhắn và tự động điền Chat ID vào khung: ' . implode( ', ', array_values( $found ) ) . '. Hãy bấm Lưu cài đặt nhé!',
						'chat_ids'         => $all_ids,
						'known'            => get_option( 'nexxi_zalo_known_chats', array() ),
						'webhook_auto_add' => '0',
					)
				);
			}

			wp_send_json_error(
				array(
					'message'          => 'Chưa bắt được tin nhắn trong 12 giây vừa qua. Lưu ý: Trong Group Zalo, bạn phải gõ @Tên_Bot kèm nội dung (ví dụ: "@Tên_Bot kho") thì Bot mới nhận được tin nhắn nhé! (Cách nhanh nhất: Bật nút Webhook tự động bên cạnh rồi vào Group Zalo gõ @Tên_Bot kho).',
					'webhook_auto_add' => '0',
				)
			);
		}

		// 2. Toggle Webhook auto-add mode (`enable_webhook` / `disable_webhook`).
		if ( 'enable_webhook' === $sub_action ) {
			$webhook_endpoint = rest_url( 'nexxi/v1/zalo-bot-webhook' );
			$res              = nexxi_kids_zalo_bot_request(
				'setWebhook',
				array(
					'url'          => $webhook_endpoint,
					'secret_token' => $cfg['secret_token'],
				),
				$cfg['bot_token'],
				10
			);
			if ( is_wp_error( $res ) ) {
				wp_send_json_error( array( 'message' => $res->get_error_message() ) );
			}
			if ( isset( $res['ok'] ) && false === $res['ok'] ) {
				wp_send_json_error( array( 'message' => $res['description'] ?? 'Không thể đăng ký Webhook với Zalo.' ) );
			}
			update_option( 'nexxi_zalo_webhook_auto_add', '1' );
			wp_send_json_success(
				array(
					'message'          => '🟢 Đã BẬT chế độ Webhook tự động thêm nhân viên kho! Bây giờ bất kỳ nhân viên kho nào mở Zalo nhắn tin cho Bot (ví dụ: "xin chào"), Bot sẽ tự động lưu Chat ID của người đó vào danh sách nhận đơn và phản hồi ngay trên Zalo.',
					'webhook_auto_add' => '1',
				)
			);
		}

		if ( 'disable_webhook' === $sub_action ) {
			$res = nexxi_kids_zalo_bot_request( 'deleteWebhook', array(), $cfg['bot_token'], 10 );
			update_option( 'nexxi_zalo_webhook_auto_add', '0' );
			if ( is_wp_error( $res ) ) {
				wp_send_json_success(
					array(
						'message'          => '⚪ Đã TẮT chế độ Webhook tự động thêm nhân viên kho trên Website.',
						'webhook_auto_add' => '0',
					)
				);
			}
			wp_send_json_success(
				array(
					'message'          => '⚪ Đã TẮT chế độ Webhook tự động thêm nhân viên kho! Người lạ nhắn tin cho Bot sẽ không bị thêm vào danh sách nhận đơn của Kho nữa.',
					'webhook_auto_add' => '0',
				)
			);
		}

		// 3. Send a Test Order Notification to the active Zalo channel.
		if ( 'send_test' === $sub_action ) {
			$has_pancake = 'pancake_zalo' === $cfg['provider'] && '' !== $cfg['pancake_token'] && ! empty( nexxi_kids_pancake_parse_conversation_ids( $cfg['pancake_conversation_ids'] ) );
			$has_bot     = ! empty( nexxi_kids_zalo_parse_chat_ids( $cfg['chat_ids'] ) ) && '' !== $cfg['bot_token'];
			if ( ! $has_pancake && ! $has_bot && '' === $cfg['webhook_url'] ) {
				$err_hint = 'pancake_zalo' === $cfg['provider']
					? 'Chưa có Pancake Token hoặc Conversation ID nhận đơn. Hãy dán Public API access token, bấm "🔍 Tải danh sách Nhóm / Hội thoại Zalo từ Pancake" và chọn nhóm nhận đơn nhé!'
					: 'Chưa có Chat ID người nhận nào. Hãy nhắn tin cho Bot trên Zalo rồi bấm "🔍 Quét & Lấy Chat ID tự động" trước nhé!';
				wp_send_json_error( array( 'message' => $err_hint ) );
			}

			$channel_badge = 'pancake_zalo' === $cfg['provider']
				? 'Zalo Cá nhân (Pancake Chat)'
				: 'Zalo Bot Platform';

			if ( (int) $cfg['scan_interval'] > 0 ) {
				$test_from = time() - ( (int) $cfg['scan_interval'] * 60 ) + 60;
				$test_text = "🔔 [TEST] BÁO CÁO ĐƠN HÀNG MỚI ĐỢT QUÉT\n"
					. '⏰ Khung giờ quét: ' . wp_date( 'H:i', $test_from ) . ' ➔ ' . wp_date( 'H:i (d/m/Y)' ) . "\n"
					. "📦 Phát sinh mới: 1 ĐƠN HÀNG\n"
					. "🛍️ Tổng SL cần nhặt: 2 sản phẩm  |  💰 Tổng: 350.000đ\n"
					. "────────────────────\n"
					. '1. Đơn #9999 (' . wp_date( 'H:i' ) . ") — Mẹ Thanh Thảo (Đơn Test) - 094****091\n"
					. "   • Đ/c: *** (Phường Tân Sơn Nhì, TP. Hồ Chí Minh — xem chi tiết trên Pancake POS)\n"
					. "   • Tổng: 350.000đ (Thanh toán khi nhận hàng (COD))\n"
					. "────────────────────\n"
					. "👉 Kho vui lòng kiểm tra và xử lý đóng hàng cho 1 đơn trên!\n"
					. '✅ Kênh gửi: ' . $channel_badge;
			} else {
				$test_text = "📦 [TEST] ĐƠN HÀNG MỚI #9999 — KHO XỬ LÝ ĐÓNG HÀNG\n"
					. '⏰ Thời gian: ' . wp_date( 'H:i - d/m/Y' ) . "\n"
					. "────────────────────\n"
					. "👤 Người nhận: Mẹ Thanh Thảo (Đơn Test)\n"
					. "📞 Điện thoại: 094****091\n"
					. "📍 Địa chỉ giao: *** (Phường Tân Sơn Nhì, TP. Hồ Chí Minh — xem chi tiết trên Pancake POS)\n"
					. "💳 Thanh toán: Thanh toán khi nhận hàng (COD)\n"
					. "────────────────────\n"
					. "🛍️ Tổng SL cần nhặt: 2 sản phẩm\n"
					. "🚚 Phí ship: Miễn phí\n"
					. "💰 TỔNG ĐƠN: 350.000đ\n"
					. '✅ Kết nối ' . $channel_badge . ' Kho NEXXI hoạt động thành công!';
			}

			$delivery = nexxi_kids_zalo_deliver_message( $test_text, array(), $cfg, false );
			if ( (int) $delivery['sent'] > 0 ) {
				$used_label = 'pancake_zalo' === $delivery['provider_used']
					? 'Zalo Cá nhân qua Pancake Chat'
					: ( 'zalo_bot_fallback' === $delivery['provider_used'] ? 'Zalo Bot Dự phòng (do Pancake lỗi)' : 'Zalo Bot Platform' );
				$msg = '🚀 Đã gửi tin nhắn đơn hàng Test tới ' . (int) $delivery['sent'] . ' hội thoại/nhóm qua ' . $used_label . ' thành công! Bạn hãy mở Zalo kiểm tra tin nhắn nhé.';
				if ( ! empty( $delivery['errors'] ) ) {
					$msg .= ' (Lưu ý: ' . implode( '; ', $delivery['errors'] ) . ')';
				}
				wp_send_json_success( array( 'message' => $msg ) );
			}
			wp_send_json_error(
				array(
					'message' => 'Không gửi được tin nhắn Test. Chi tiết lỗi: ' . implode( '; ', $delivery['errors'] ),
				)
			);
		}

		// 4. Manually scan & send all pending un-notified orders right now.
		if ( 'scan_pending_orders' === $sub_action ) {
			$scan_res  = nexxi_kids_run_zalo_order_scan( true );
			$rem_count = count( nexxi_kids_get_pending_zalo_orders( 200 ) );
			$last_time = (string) get_option( 'nexxi_zalo_last_scan_time', wp_date( 'H:i:s - d/m/Y' ) );
			$next_ts   = (int) get_option( 'nexxi_zalo_next_scan_ts', 0 );
			$next_time = $next_ts > 0 ? wp_date( 'H:i - d/m/Y', $next_ts ) : '';

			if ( ! empty( $scan_res['locked'] ) ) {
				wp_send_json_success(
					array(
						'message'       => '⏳ Một đợt quét Zalo khác đang chạy đồng thời (đã khóa nguyên tử chống gửi trùng). Vui lòng đợi vài giây rồi thử lại.',
						'pending_count' => $rem_count,
						'last_scan'     => $last_time,
						'next_scan'     => $next_time,
					)
				);
			}

			if ( $scan_res['processed'] <= 0 ) {
				wp_send_json_success(
					array(
						'message'       => '✔️ Đã quét kiểm tra (' . ( $scan_res['window_str'] ?? '' ) . '): Không có đơn hàng mới phát sinh từ mốc quét trước.',
						'pending_count' => $rem_count,
						'last_scan'     => $last_time,
						'next_scan'     => $next_time,
					)
				);
			}

			if ( $scan_res['sent_orders'] > 0 ) {
				$msg = sprintf( '🚀 Đã tổng hợp và gửi thành công báo cáo %d đơn hàng mới phát sinh (%s) vào Group Zalo Kho!', $scan_res['sent_orders'], $scan_res['window_str'] ?? '' );
				if ( ! empty( $scan_res['errors'] ) ) {
					$msg .= ' (Lưu ý: ' . implode( '; ', $scan_res['errors'] ) . ')';
				}
				wp_send_json_success(
					array(
						'message'       => $msg,
						'pending_count' => $rem_count,
						'last_scan'     => $last_time,
						'next_scan'     => $next_time,
					)
				);
			}

			wp_send_json_error(
				array(
					'message'       => 'Không thể gửi thông báo cho đơn đang chờ. Chi tiết: ' . implode( '; ', $scan_res['errors'] ),
					'pending_count' => $rem_count,
					'last_scan'     => $last_time,
					'next_scan'     => $next_time,
				)
			);
		}

		wp_send_json_error( array( 'message' => 'Thao tác không hợp lệ.' ) );
	}
);

/**
 * Dedicated AJAX handler (`wp_ajax_nexxi_zalo_test_dsar` — admin-only, NO nopriv)
 * to send a clearly labeled DSAR test alert ONLY to the dedicated DSAR Zalo group/chat.
 * NEVER sends to the warehouse order group or warehouse webhook.
 */
add_action(
	'wp_ajax_nexxi_zalo_test_dsar',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Không có quyền thực hiện.' ) );
		}
		check_ajax_referer( 'nexxi_zalo_admin_nonce', 'nonce' );

		$provider         = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		$pancake_token    = isset( $_POST['pancake_token'] ) ? sanitize_text_field( wp_unslash( $_POST['pancake_token'] ) ) : '';
		$pancake_page_id  = isset( $_POST['pancake_page_id'] ) ? sanitize_text_field( wp_unslash( $_POST['pancake_page_id'] ) ) : '';
		$pancake_fallback = isset( $_POST['pancake_fallback_bot'] ) ? sanitize_text_field( wp_unslash( $_POST['pancake_fallback_bot'] ) ) : null;
		$bot_token        = isset( $_POST['bot_token'] ) ? sanitize_text_field( wp_unslash( $_POST['bot_token'] ) ) : '';
		$dsar_enabled     = isset( $_POST['dsar_enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['dsar_enabled'] ) ) : null;
		$dsar_conv_ids    = isset( $_POST['dsar_pancake_conversation_ids'] ) ? sanitize_textarea_field( wp_unslash( $_POST['dsar_pancake_conversation_ids'] ) ) : null;
		$dsar_chat_ids    = isset( $_POST['dsar_chat_ids'] ) ? sanitize_textarea_field( wp_unslash( $_POST['dsar_chat_ids'] ) ) : null;

		if ( in_array( $provider, array( 'pancake_zalo', 'zalo_bot' ), true ) ) {
			update_option( 'nexxi_zalo_provider', $provider );
		}
		if ( '' !== $pancake_token ) {
			update_option( 'nexxi_zalo_pancake_token', $pancake_token );
			$extracted_pid = nexxi_kids_pancake_extract_page_id_from_token( $pancake_token );
			if ( '' !== $extracted_pid && ( '' === $pancake_page_id || ( $pancake_page_id !== $extracted_pid && ! preg_match( '/^(pzl_|[0-9]+)/', $pancake_page_id ) ) ) ) {
				$pancake_page_id = $extracted_pid;
			}
		}
		if ( '' !== $pancake_page_id ) {
			update_option( 'nexxi_zalo_pancake_page_id', $pancake_page_id );
		}
		if ( null !== $pancake_fallback ) {
			update_option( 'nexxi_zalo_pancake_fallback_bot', '1' === $pancake_fallback ? '1' : '0' );
		}
		if ( '' !== $bot_token ) {
			update_option( 'nexxi_zalo_bot_token', $bot_token );
		}
		if ( null !== $dsar_enabled ) {
			update_option( 'nexxi_zalo_dsar_enabled', '1' === $dsar_enabled ? '1' : '0' );
		}
		if ( null !== $dsar_conv_ids ) {
			update_option( 'nexxi_zalo_dsar_pancake_conversation_ids', $dsar_conv_ids );
		}
		if ( null !== $dsar_chat_ids ) {
			update_option( 'nexxi_zalo_dsar_chat_ids', $dsar_chat_ids );
		}

		$cfg = nexxi_kids_zalo_notify_settings( true );
		if ( '1' !== (string) $cfg['dsar_enabled'] ) {
			wp_send_json_error(
				array(
					'message' => 'Bạn đang tắt cảnh báo DSAR. Hãy tick chọn "Bật gửi cảnh báo DSAR qua Zalo riêng" rồi bấm gửi thử nhé!',
				)
			);
		}

		$dsar_plan = nexxi_zalo_build_dsar_delivery_config( $cfg );
		if ( empty( $dsar_plan['ready'] ) ) {
			wp_send_json_error(
				array(
					'message' => 'Chưa chọn Nhóm / Nick Zalo riêng cho DSAR (hoặc chưa cấu hình Token). Hãy bấm "🔍 Tải & chọn nhóm riêng cho DSAR" để chọn nhóm riêng — hệ thống đã khóa cứng, tuyệt đối không gửi sang Nhóm Kho!',
				)
			);
		}

		$base_msg  = nexxi_zalo_format_dsar_message( 0, 'export', 'demo@nexxi.vn', true, '', 'confirmed' );
		$test_text = str_replace(
			array(
				'✅ KHÁCH ĐÃ XÁC NHẬN YÊU CẦU DỮ LIỆU CÁ NHÂN (DSAR) — CẦN XỬ LÝ',
				'dem***@nexxi.vn',
			),
			array(
				'🧪 [TIN THỬ NGHIỆM] ✅ KHÁCH ĐÃ XÁC NHẬN YÊU CẦU DỮ LIỆU CÁ NHÂN (DSAR) — CẦN XỬ LÝ',
				'demo***@nexxi.vn',
			),
			$base_msg
		);

		$short_timeout = static function ( $parsed_args ) {
			if ( is_array( $parsed_args ) ) {
				$current                = isset( $parsed_args['timeout'] ) ? (float) $parsed_args['timeout'] : 6.0;
				$parsed_args['timeout'] = min( $current > 0 ? $current : 6.0, 6.0 );
			}
			return $parsed_args;
		};
		add_filter( 'http_request_args', $short_timeout, 999, 1 );
		try {
			$delivery = nexxi_kids_zalo_deliver_message( $test_text, array(), $dsar_plan['cfg'], false );
		} finally {
			remove_filter( 'http_request_args', $short_timeout, 999 );
		}

		$safe_errors = nexxi_zalo_redact_error_messages( (array) ( $delivery['errors'] ?? array() ) );
		if ( (int) ( $delivery['sent'] ?? 0 ) > 0 ) {
			$msg = '✅ Đã gửi [TIN THỬ NGHIỆM] DSAR tới ' . (int) $delivery['sent'] . ' nhóm/hội thoại DSAR riêng thành công (không gửi sang Nhóm Kho)! Hãy mở nhóm Zalo DSAR kiểm tra nhé.';
			if ( ! empty( $safe_errors ) ) {
				$msg .= ' (Lưu ý: ' . implode( '; ', $safe_errors ) . ')';
			}
			wp_send_json_success( array( 'message' => $msg ) );
		}

		wp_send_json_error(
			array(
				'message' => 'Không gửi được tin thử nghiệm DSAR. Chi tiết lỗi: ' . implode( '; ', $safe_errors ),
			)
		);
	}
);

/**
 * Render the WP Admin page for Zalo Warehouse Order Notifications.
 */
function nexxi_kids_render_zalo_warehouse_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$saved = false;
	if ( isset( $_POST['nexxi_zalo_notify_save'] ) && check_admin_referer( 'nexxi_zalo_notify_settings' ) ) {
		update_option( 'nexxi_zalo_notify_enabled', isset( $_POST['nexxi_zalo_notify_enabled'] ) ? '1' : '0' );

		$provider_val = sanitize_key( wp_unslash( $_POST['nexxi_zalo_provider'] ?? 'pancake_zalo' ) );
		if ( ! in_array( $provider_val, array( 'pancake_zalo', 'zalo_bot' ), true ) ) {
			$provider_val = 'pancake_zalo';
		}
		update_option( 'nexxi_zalo_provider', $provider_val );

		$p_token = sanitize_text_field( wp_unslash( $_POST['nexxi_zalo_pancake_token'] ?? '' ) );
		$p_pid   = sanitize_text_field( wp_unslash( $_POST['nexxi_zalo_pancake_page_id'] ?? '' ) );
		if ( '' !== $p_token ) {
			$jwt_pid = nexxi_kids_pancake_extract_page_id_from_token( $p_token );
			if ( '' !== $jwt_pid && ( '' === $p_pid || ( $p_pid !== $jwt_pid && ! preg_match( '/^(pzl_|[0-9]+)/', $p_pid ) ) ) ) {
				$p_pid = $jwt_pid;
			}
		}
		update_option( 'nexxi_zalo_pancake_token', $p_token );
		update_option( 'nexxi_zalo_pancake_page_id', $p_pid );
		update_option( 'nexxi_zalo_pancake_conversation_ids', sanitize_textarea_field( wp_unslash( $_POST['nexxi_zalo_pancake_conversation_ids'] ?? '' ) ) );
		update_option( 'nexxi_zalo_pancake_fallback_bot', isset( $_POST['nexxi_zalo_pancake_fallback_bot'] ) ? '1' : '0' );

		update_option( 'nexxi_zalo_bot_token', sanitize_text_field( wp_unslash( $_POST['nexxi_zalo_bot_token'] ?? '' ) ) );
		update_option( 'nexxi_zalo_chat_ids', sanitize_textarea_field( wp_unslash( $_POST['nexxi_zalo_chat_ids'] ?? '' ) ) );
		update_option( 'nexxi_zalo_dsar_enabled', isset( $_POST['nexxi_zalo_dsar_enabled'] ) ? '1' : '0' );
		update_option( 'nexxi_zalo_dsar_pancake_conversation_ids', sanitize_textarea_field( wp_unslash( $_POST['nexxi_zalo_dsar_pancake_conversation_ids'] ?? '' ) ) );
		update_option( 'nexxi_zalo_dsar_chat_ids', sanitize_textarea_field( wp_unslash( $_POST['nexxi_zalo_dsar_chat_ids'] ?? '' ) ) );
		update_option( 'nexxi_zalo_send_photos', isset( $_POST['nexxi_zalo_send_photos'] ) ? '1' : '0' );
		update_option( 'nexxi_zalo_webhook_url', esc_url_raw( wp_unslash( $_POST['nexxi_zalo_webhook_url'] ?? '' ) ) );

		$interval_val = sanitize_text_field( wp_unslash( $_POST['nexxi_zalo_scan_interval'] ?? '0' ) );
		if ( ! in_array( $interval_val, array( '0', '5', '15', '30', '60', '120', '180' ), true ) ) {
			$interval_val = '0';
		}
		update_option( 'nexxi_zalo_scan_interval', $interval_val );

		update_option( 'nexxi_zalo_active_hours_enabled', isset( $_POST['nexxi_zalo_active_hours_enabled'] ) ? '1' : '0' );
		$start_t = sanitize_text_field( wp_unslash( $_POST['nexxi_zalo_active_start_time'] ?? '08:00' ) );
		$end_t   = sanitize_text_field( wp_unslash( $_POST['nexxi_zalo_active_end_time'] ?? '17:30' ) );
		update_option( 'nexxi_zalo_active_start_time', preg_match( '/^\d{1,2}:\d{2}$/', $start_t ) ? $start_t : '08:00' );
		update_option( 'nexxi_zalo_active_end_time', preg_match( '/^\d{1,2}:\d{2}$/', $end_t ) ? $end_t : '17:30' );

		// Reset scan checkpoint to current time when saving so only orders generated from now onwards are scanned.
		update_option( 'nexxi_zalo_last_scan_ts', time(), false );
		update_option( 'nexxi_zalo_last_scan_time', wp_date( 'H:i:s - d/m/Y' ), false );
		update_option( 'nexxi_zalo_last_scan_error', '', false );

		nexxi_kids_sync_zalo_scan_cron( true );
		$saved = true;
	}

	$cfg             = nexxi_kids_zalo_notify_settings( $saved );
	$known_chats     = get_option( 'nexxi_zalo_known_chats', array() );
	$known_chats     = is_array( $known_chats ) ? $known_chats : array();
	$known_convs     = get_option( 'nexxi_zalo_pancake_known_convs', array() );
	$known_convs     = is_array( $known_convs ) ? $known_convs : array();
	$pending_cnt     = count( nexxi_kids_get_pending_zalo_orders( 200 ) );
	$last_scan_str   = (string) get_option( 'nexxi_zalo_last_scan_time', 'Chưa quét lần nào' );
	$last_scan_error = (string) get_option( 'nexxi_zalo_last_scan_error', '' );
	$next_scan_ts    = (int) get_option( 'nexxi_zalo_next_scan_ts', 0 );
	if ( $next_scan_ts <= 0 ) {
		$next_scan_ts = nexxi_kids_get_next_aligned_scan_timestamp( $cfg, time() );
	}
	$next_scan_str = wp_date( 'H:i - d/m/Y', $next_scan_ts );
	$in_hours_now  = nexxi_kids_zalo_is_within_active_hours( $cfg );
	$now_hm        = wp_date( 'H:i' );
	$nonce         = wp_create_nonce( 'nexxi_zalo_admin_nonce' );
	$is_pancake    = ( 'pancake_zalo' === $cfg['provider'] );
	?>
	<div class="wrap" style="max-width:960px;margin-top:20px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
		<div style="background:linear-gradient(135deg,#031444 0%,#0068FF 100%);color:#fff;padding:24px 28px;border-radius:16px;box-shadow:0 10px 28px rgba(3,20,68,0.15);margin-bottom:20px;">
			<div style="display:inline-block;background:rgba(255,255,255,0.18);padding:4px 12px;border-radius:999px;font-size:12px;font-weight:700;letter-spacing:0.04em;text-transform:uppercase;margin-bottom:8px;">
				NEXXI Kids × Zalo Cá Nhân (Pancake Chat) &amp; Zalo Bot
			</div>
			<h1 style="color:#fff;margin:0 0 6px;font-size:24px;font-weight:800;">🔔 Thông Báo Đơn Hàng Mới Qua Zalo Cho Kho</h1>
			<p style="margin:0;color:rgba(255,255,255,0.88);font-size:14px;line-height:1.5;">
				Tự động gửi phiếu báo đơn hàng mới (Mã đơn, Khách hàng, SĐT, Địa chỉ giao, Tổng đơn &amp; Thanh toán) vào nhóm Zalo Kho qua <strong>Zalo Cá nhân trên Pancake Chat</strong> (hỗ trợ tự động dự phòng qua Zalo Bot cũ).
			</p>
		</div>

		<?php if ( $saved ) : ?>
			<div class="notice notice-success is-dismissible"><p><strong>✅ Đã lưu cài đặt Thông báo Zalo Kho thành công!</strong></p></div>
		<?php endif; ?>

		<?php if ( '' !== $last_scan_error ) : ?>
			<div class="notice notice-warning is-dismissible"><p><strong>⚠️ Lần quét Zalo gần nhất ghi nhận cảnh báo:</strong> <?php echo esc_html( $last_scan_error ); ?> — Bạn có thể bấm nút <strong>"🔄 Quét &amp; Gửi Ngay Các Đơn Đang Chờ"</strong> bên dưới để đẩy ngay các đơn đang chờ.</p></div>
		<?php endif; ?>

		<!-- QUICK GUIDE FOR PANCAKE ZALO -->
		<div id="nexxi-guide-pancake" style="<?php echo $is_pancake ? '' : 'display:none;'; ?>background:#eef6ff;border:1.5px solid #99c2ff;border-radius:14px;padding:18px 22px;margin-bottom:20px;">
			<h3 style="margin:0 0 10px;color:#031444;font-size:15px;">📱 Hướng dẫn dùng Zalo Cá nhân qua Pancake Chat (ổn định ở tần suất 5 phút/lần):</h3>
			<ol style="margin:0;padding-left:20px;color:#1b1c1a;font-size:13.5px;line-height:1.75;">
				<li><strong>Bước 1:</strong> Trong Pancake Chat → Chọn trang Zalo cá nhân → <strong>Cài đặt → Công cụ → Public API access token</strong> → Bấm <strong>Tạo Token</strong> và dán vào ô bên dưới (<em>không cần bật Webhook trên Pancake để tránh tốn thêm 1 slot</em>).</li>
				<li><strong>Bước 2:</strong> Bấm nút <strong>"🔍 Tải danh sách Nhóm / Hội thoại Zalo từ Pancake"</strong> rồi bấm chọn 1-click vào nhóm Kho (VD: <code>Đơn Hàng Website Nexxi</code>).</li>
				<li><strong>Bước 3 (Khuyến nghị vận hành 5 phút/lần):</strong> Bỏ tick <em>"Gửi kèm ảnh sản phẩm"</em> để chỉ gửi 1 tin văn bản gọn nhẹ mỗi đợt, bật <strong>Dự phòng Zalo Bot cũ</strong>, và <strong>không đăng nhập <code>chat.zalo.me</code> song song</strong> để tránh rớt phiên QR Pancake.</li>
			</ol>
		</div>

		<!-- QUICK GUIDE FOR LEGACY ZALO BOT -->
		<div id="nexxi-guide-bot" style="<?php echo $is_pancake ? 'display:none;' : ''; ?>background:#fff8f6;border:1.5px solid #ffdad2;border-radius:14px;padding:18px 22px;margin-bottom:20px;">
			<h3 style="margin:0 0 10px;color:#ae3115;font-size:15px;">📋 Cách lấy Chat ID của Group Zalo (hoặc Cá nhân) tự động vào khung (Zalo Bot):</h3>
			<ol style="margin:0;padding-left:20px;color:#1b1c1a;font-size:13.5px;line-height:1.75;">
				<li><strong>Bước 1:</strong> Dán mã <strong>Bot Token</strong> vào ô Bot Token rồi bấm nút <strong>"⚪ Bật chế độ Webhook tự động thêm nhân viên kho"</strong> (để nút chuyển sang màu xanh lá <strong>🟢 ĐANG BẬT</strong>).</li>
				<li><strong>Bước 2:</strong> Mở <strong>Group Zalo của Kho</strong> → Bấm <strong>Thêm thành viên</strong> để thêm con Bot Zalo của bạn vào Group.</li>
				<li><strong>Bước 3 (Quan trọng):</strong> Trong Group Zalo, bạn gõ <strong><code>@Tên_Bot kho</code></strong> để Bot tự điền Chat ID vào khung bên dưới, sau đó Tắt Webhook và bấm <strong>💾 Lưu Cài Đặt</strong>.</li>
			</ol>
		</div>

		<div id="nexxi-zalo-ajax-notice" style="display:none;padding:14px 18px;border-radius:10px;margin-bottom:18px;font-weight:600;font-size:14px;"></div>

		<form method="post" style="background:#fff;padding:26px;border-radius:16px;box-shadow:0 4px 20px rgba(3,20,68,0.06);border:1px solid #e4e2de;">
			<?php wp_nonce_field( 'nexxi_zalo_notify_settings' ); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Trạng thái hoạt động</th>
					<td>
						<label style="font-weight:600;color:#031444;">
							<input type="checkbox" name="nexxi_zalo_notify_enabled" value="1" <?php checked( '1', $cfg['enabled'] ); ?> />
							Bật tự động gửi thông báo Zalo cho Kho khi có đơn hàng mới trên Web
						</label>
					</td>
				</tr>

				<tr>
					<th scope="row">Kênh gửi thông báo</th>
					<td>
						<div style="display:flex;flex-wrap:wrap;gap:12px;">
							<label style="display:inline-flex;align-items:center;gap:8px;padding:10px 16px;border-radius:10px;border:1.5px solid #0068FF;background:#eef6ff;font-weight:700;color:#031444;cursor:pointer;">
								<input type="radio" name="nexxi_zalo_provider" value="pancake_zalo" <?php checked( 'pancake_zalo', $cfg['provider'] ); ?> />
								📱 Zalo Cá Nhân qua Pancake Chat (Khuyên dùng)
							</label>
							<label style="display:inline-flex;align-items:center;gap:8px;padding:10px 16px;border-radius:10px;border:1.5px solid #c6c6d0;background:#f8f8f6;font-weight:600;color:#031444;cursor:pointer;">
								<input type="radio" name="nexxi_zalo_provider" value="zalo_bot" <?php checked( 'zalo_bot', $cfg['provider'] ); ?> />
								🤖 Zalo Bot Platform (Cũ)
							</label>
						</div>
					</td>
				</tr>

				<tr class="nexxi-pancake-row" style="<?php echo $is_pancake ? '' : 'display:none;'; ?>">
					<th scope="row"><label for="nexxi_zalo_pancake_token">1A. Pancake Public API Token <span style="color:#d63638;">*</span></label></th>
					<td>
						<textarea name="nexxi_zalo_pancake_token" id="nexxi_zalo_pancake_token" rows="2" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore="true" data-form-type="other" style="width:100%;max-width:560px;font-family:monospace;padding:8px 12px;word-break:break-all;" placeholder="Dán Public API access token của trang Zalo trên Pancake (eyJ...)"><?php echo esc_textarea( $cfg['pancake_token'] ); ?></textarea>
						<p class="description">Lấy tại Pancake → <strong>Cài đặt → Công cụ → Public API access token</strong> (Page Access Token không hết hạn, không cần bật Webhook).</p>
					</td>
				</tr>

				<tr class="nexxi-pancake-row" style="<?php echo $is_pancake ? '' : 'display:none;'; ?>">
					<th scope="row"><label for="nexxi_zalo_pancake_page_id">1B. Pancake Page ID</label></th>
					<td>
						<input name="nexxi_zalo_pancake_page_id" id="nexxi_zalo_pancake_page_id" type="text" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore="true" data-form-type="other" value="<?php echo esc_attr( $cfg['pancake_page_id'] ); ?>" class="regular-text" style="width:100%;max-width:360px;font-family:monospace;padding:8px 12px;" placeholder="Tự động nhận từ Token (VD: pzl_698738314479509166)" />
						<p class="description">Tự động giải mã từ Token ở mục 1A (nếu dán đúng JWT <code>eyJ...</code> sẽ tự điền mã <code>pzl_...</code>).</p>
					</td>
				</tr>

				<tr class="nexxi-pancake-row" style="<?php echo $is_pancake ? '' : 'display:none;'; ?>">
					<th scope="row"><label for="nexxi_zalo_pancake_conversation_ids">1C. Nhóm / Nick Zalo nhận đơn (Pancake) <span style="color:#d63638;">*</span></label></th>
					<td>
						<div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-bottom:10px;">
							<button type="button" id="btn-nexxi-pancake-convs" class="button button-secondary" style="background:#eef4ff;border-color:#0068FF;color:#0068FF;font-weight:700;padding:4px 14px;border-radius:8px;">
								🔍 Tải danh sách Nhóm / Hội thoại Zalo từ Pancake
							</button>
						</div>

						<div id="nexxi-pancake-convs-picker" style="margin-bottom:10px;padding:10px 14px;background:#f5f8ff;border:1px solid #d0e2ff;border-radius:10px;max-width:560px;<?php echo empty( $known_convs ) ? 'display:none;' : ''; ?>">
							<strong style="font-size:12px;color:#031444;display:block;margin-bottom:6px;">💬 Bấm chọn nhanh Nhóm / Hội thoại để thêm vào danh sách nhận đơn:</strong>
							<div id="nexxi-pancake-convs-list">
								<?php foreach ( $known_convs as $kc ) : ?>
									<button type="button" class="button button-small nexxi-pick-conv" data-conv-id="<?php echo esc_attr( $kc['id'] ?? '' ); ?>" style="margin:2px 4px 4px 0;border-radius:999px;background:#fff;">
										<?php echo ! empty( $kc['is_group'] ) ? '👥 ' : '👤 '; ?>
										<strong><?php echo esc_html( $kc['name'] ?? '' ); ?></strong>
										<span style="color:#666;font-size:11px;">(<?php echo esc_html( $kc['id'] ?? '' ); ?>)</span>
									</button>
								<?php endforeach; ?>
							</div>
						</div>

						<textarea name="nexxi_zalo_pancake_conversation_ids" id="nexxi_zalo_pancake_conversation_ids" rows="3" style="width:100%;max-width:560px;font-family:monospace;padding:10px;" placeholder="Mỗi dòng 1 Conversation ID (VD: pzl_g_698738314479509166_511955419661842438)"><?php echo esc_textarea( $cfg['pancake_conversation_ids'] ); ?></textarea>
						<p class="description">Mỗi dòng 1 <strong>Conversation ID</strong> (bấm nút <strong>"🔍 Tải danh sách Nhóm / Hội thoại"</strong> ở trên để chọn nhanh 1-click, VD: <code>pzl_g_698738314479509166_511955419661842438</code>). Khuyến nghị chỉ để 1 Nhóm Zalo Kho duy nhất.</p>

						<label style="display:inline-block;margin-top:8px;font-weight:600;color:#031444;">
							<input type="checkbox" name="nexxi_zalo_pancake_fallback_bot" id="nexxi_zalo_pancake_fallback_bot" value="1" <?php checked( '1', $cfg['pancake_fallback_bot'] ); ?> />
							🛡️ Tự động gửi dự phòng qua <strong>Zalo Bot cũ</strong> nếu Zalo cá nhân Pancake gặp lỗi / rớt phiên QR (khuyên bật)
						</label>
					</td>
				</tr>

				<tr class="nexxi-bot-row">
					<th scope="row">
						<label for="nexxi_zalo_bot_token">
							<?php echo $is_pancake ? '2A. Zalo Bot Token (Kênh dự phòng)' : '1. Zalo Bot Token'; ?>
							<?php if ( ! $is_pancake ) : ?><span style="color:#d63638;">*</span><?php endif; ?>
						</label>
					</th>
					<td>
						<input name="nexxi_zalo_bot_token" id="nexxi_zalo_bot_token" type="text" value="<?php echo esc_attr( $cfg['bot_token'] ); ?>" class="regular-text" style="width:100%;max-width:560px;font-family:monospace;padding:8px 12px;" placeholder="Dán Bot Token từ Zalo Bot Creator (VD: 123456789:abcDEF...)" />
						<p class="description">Mã Token được cấp khi bạn tạo Bot trên <code>bot.zapps.me</code> / Zalo Bot Manager.</p>
					</td>
				</tr>

				<tr class="nexxi-bot-row">
					<th scope="row">
						<label for="nexxi_zalo_chat_ids">
							<?php echo $is_pancake ? '2B. Danh sách Chat ID Bot (Dự phòng)' : '2. Danh sách Chat ID nhận thông báo Kho'; ?>
							<?php if ( ! $is_pancake ) : ?><span style="color:#d63638;">*</span><?php endif; ?>
						</label>
					</th>
					<td>
						<div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-bottom:10px;">
							<button type="button" id="btn-nexxi-zalo-scan" class="button button-secondary" style="background:#eef4ff;border-color:#0068FF;color:#0068FF;font-weight:700;padding:4px 14px;border-radius:8px;">
								🔍 Quét &amp; Lấy Chat ID tự động (từ tin nhắn mới gửi cho Bot)
							</button>
							<button type="button" id="btn-nexxi-zalo-webhook" data-webhook-active="<?php echo '1' === $cfg['webhook_auto_add'] ? '1' : '0'; ?>" class="button button-secondary" style="<?php echo '1' === $cfg['webhook_auto_add'] ? 'background:#e6f6ec;border-color:#1e8e3e;color:#0d5324;font-weight:700;padding:4px 14px;border-radius:8px;' : 'background:#f5f3ef;border-color:#031444;color:#031444;font-weight:600;padding:4px 14px;border-radius:8px;'; ?>">
								<?php if ( '1' === $cfg['webhook_auto_add'] ) : ?>
									🟢 Webhook tự động thêm nhân viên kho: ĐANG BẬT (Bấm để Tắt)
								<?php else : ?>
									⚪ Bật chế độ Webhook tự động thêm nhân viên kho (Đang Tắt)
								<?php endif; ?>
							</button>
						</div>

						<textarea name="nexxi_zalo_chat_ids" id="nexxi_zalo_chat_ids" rows="3" style="width:100%;max-width:560px;font-family:monospace;padding:10px;" placeholder="Mỗi dòng 1 mã Chat ID (bấm nút Quét ở trên để tự động lấy)..."><?php echo esc_textarea( $cfg['chat_ids'] ); ?></textarea>
						<p class="description">
							Có thể điền <strong>nhiều Chat ID</strong> (mỗi dòng 1 mã) để gửi đồng thời cho Quản lý + nhiều nhân viên kho. Khi bật <strong>Webhook tự động</strong>, bất kỳ nhân viên kho nào mở Zalo nhắn tin cho Bot cũng sẽ được tự động thêm vào danh sách này!
						</p>

						<?php if ( ! empty( $known_chats ) ) : ?>
							<div style="margin-top:10px;padding:10px 14px;background:#f5f3ef;border-radius:10px;max-width:560px;">
								<strong style="font-size:12px;color:#031444;display:block;margin-bottom:6px;">👥 Các tài khoản / nhóm Zalo đã kết nối với Bot:</strong>
								<?php foreach ( $known_chats as $kc ) : ?>
									<span style="display:inline-block;background:#fff;border:1px solid #c6c6d0;border-radius:999px;padding:3px 10px;font-size:12px;margin:2px 4px 2px 0;">
										<strong><?php echo esc_html( $kc['name'] ?? '' ); ?></strong>: <code><?php echo esc_html( $kc['chat_id'] ?? '' ); ?></code>
									</span>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="nexxi_zalo_scan_interval">3. Tần suất quét &amp; thông báo đơn hàng</label></th>
					<td>
						<div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;">
							<select name="nexxi_zalo_scan_interval" id="nexxi_zalo_scan_interval" style="min-width:300px;padding:6px 12px;border-radius:8px;font-weight:600;color:#031444;">
								<option value="0" <?php selected( '0', $cfg['scan_interval'] ); ?>>⚡ Thông báo tức thì ngay khi khách đặt đơn (0 phút)</option>
								<option value="5" <?php selected( '5', $cfg['scan_interval'] ); ?>>⏱️ Quét &amp; thông báo mỗi 5 phút</option>
								<option value="15" <?php selected( '15', $cfg['scan_interval'] ); ?>>⏱️ Quét &amp; thông báo mỗi 15 phút</option>
								<option value="30" <?php selected( '30', $cfg['scan_interval'] ); ?>>⏱️ Quét &amp; thông báo mỗi 30 phút</option>
								<option value="60" <?php selected( '60', $cfg['scan_interval'] ); ?>>⏱️ Quét &amp; thông báo mỗi 1 giờ (60 phút)</option>
								<option value="120" <?php selected( '120', $cfg['scan_interval'] ); ?>>⏱️ Quét &amp; thông báo mỗi 2 giờ (120 phút)</option>
								<option value="180" <?php selected( '180', $cfg['scan_interval'] ); ?>>⏱️ Quét &amp; thông báo mỗi 3 giờ (180 phút)</option>
							</select>

							<button type="button" id="btn-nexxi-zalo-scan-orders" class="button button-secondary" style="background:#fff4f0;border-color:#fd6a49;color:#ae3115;font-weight:700;padding:4px 14px;border-radius:8px;">
								🔄 Quét &amp; Gửi Ngay Các Đơn Đang Chờ (<span id="nexxi-zalo-pending-cnt"><?php echo (int) $pending_cnt; ?></span> đơn)
							</button>
						</div>
						<p class="description" style="margin-top:6px;line-height:1.6;">
							Chỉ thông báo những đơn hàng <strong>mới phát sinh kể từ thời điểm quét trước</strong> (VD: Đợt 1 từ <code>09:01 ➔ 09:30</code> có 10 đơn sẽ báo tổng hợp 10 đơn; Đợt 2 từ <code>09:31 ➔ 10:00</code> có 2 đơn sẽ báo tổng hợp 2 đơn).
							<br/>• Lần quét gần nhất: <strong id="nexxi-zalo-last-scan"><?php echo esc_html( $last_scan_str ); ?></strong>
							&nbsp;|&nbsp; • Đợt quét kế tiếp dự kiến: <strong id="nexxi-zalo-next-scan" style="color:#0068FF;"><?php echo esc_html( $next_scan_str ); ?></strong>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row">4. Thời gian hoạt động của thông báo</th>
					<td>
						<div style="margin-bottom:10px;">
							<label style="font-weight:600;color:#031444;">
								<input type="checkbox" name="nexxi_zalo_active_hours_enabled" id="nexxi_zalo_active_hours_enabled" value="1" <?php checked( '1', $cfg['active_hours_enabled'] ); ?> />
								Bật giới hạn khung giờ hoạt động thông báo trong ngày (Tránh báo đơn làm phiền Kho vào ban đêm)
							</label>
						</div>

						<div id="nexxi-zalo-hours-wrap" style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;padding:12px 16px;background:#f5f3ef;border-radius:10px;max-width:620px;<?php echo '1' === $cfg['active_hours_enabled'] ? '' : 'opacity:0.65;'; ?>">
							<span style="font-weight:700;color:#031444;">Hoạt động từ:</span>
							<input type="time" name="nexxi_zalo_active_start_time" id="nexxi_zalo_active_start_time" value="<?php echo esc_attr( $cfg['active_start_time'] ); ?>" style="padding:4px 10px;border-radius:8px;font-weight:700;color:#031444;" />
							<span style="font-weight:700;color:#031444;">đến:</span>
							<input type="time" name="nexxi_zalo_active_end_time" id="nexxi_zalo_active_end_time" value="<?php echo esc_attr( $cfg['active_end_time'] ); ?>" style="padding:4px 10px;border-radius:8px;font-weight:700;color:#031444;" />

							<span id="nexxi-zalo-hours-badge" data-now-hm="<?php echo esc_attr( $now_hm ); ?>" style="<?php
								if ( '1' === $cfg['active_hours_enabled'] ) {
									echo $in_hours_now
										? 'background:#e6f6ec;color:#0d5324;border:1px solid #34a853;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;'
										: 'background:#fff4e5;color:#8c4b00;border:1px solid #f59e0b;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;';
								} else {
									echo 'background:#eef4ff;color:#0068FF;border:1px solid #0068FF;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;';
								}
							?>">
								<?php if ( '1' === $cfg['active_hours_enabled'] ) : ?>
									<?php if ( $in_hours_now ) : ?>
										🟢 Đang trong giờ hoạt động (Hiện tại: <?php echo esc_html( $now_hm ); ?>)
									<?php else : ?>
										🌙 Ngoài giờ hoạt động • Sẽ tổng hợp báo 1 lần lúc <?php echo esc_html( $cfg['active_start_time'] ); ?> sáng kế tiếp
									<?php endif; ?>
								<?php else : ?>
									🌐 Đang hoạt động 24/24
								<?php endif; ?>
							</span>
						</div>
						<p class="description" style="margin-top:6px;">
							Các đơn hàng phát sinh <strong>ngoài khung giờ hoạt động</strong> sẽ được hệ thống <strong>tự động tổng hợp và thông báo 1 lần duy nhất vào lúc <?php echo esc_html( $cfg['active_start_time'] ); ?> sáng ngày kế tiếp</strong>!
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row">5. Gửi kèm ảnh sản phẩm</th>
					<td>
						<label style="font-weight:600;color:#031444;">
							<input type="checkbox" name="nexxi_zalo_send_photos" value="1" <?php checked( '1', $cfg['send_photos'] ); ?> />
							Gửi kèm hình ảnh từng phân loại sản phẩm trong đơn vào Zalo (chỉ áp dụng khi chọn thông báo tức thì 0 phút; nên tắt khi dùng Zalo Cá nhân 5 phút/lần)
						</label>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="nexxi_zalo_webhook_url">6. Webhook phụ trợ (Tùy chọn)</label></th>
					<td>
						<input name="nexxi_zalo_webhook_url" id="nexxi_zalo_webhook_url" type="url" value="<?php echo esc_attr( $cfg['webhook_url'] ); ?>" class="regular-text" style="width:100%;max-width:560px;" placeholder="https://... (nếu bạn dùng thêm n8n / Make / Google Sheet)" />
						<p class="description">Để trống nếu bạn chỉ gửi trực tiếp qua Zalo Cá nhân (Pancake) hoặc Zalo Bot ở trên.</p>
					</td>
				</tr>
			</table>

			<!-- DEDICATED ISOLATED DSAR ZALO GROUP SECTION -->
			<div style="margin-top:24px;padding:20px 22px;background:#f8fafc;border:1.5px solid #93c5fd;border-radius:14px;">
				<h2 style="margin:0 0 8px;font-size:17px;color:#031444;font-weight:800;">
					🛡️ Nhóm Zalo riêng nhận Yêu cầu Dữ liệu Cá nhân (DSAR — Luật 91/2025/QH15)
				</h2>
				<div style="padding:10px 14px;background:#fff7ed;border:1px solid #fdba74;border-radius:10px;color:#9a3412;font-size:13px;line-height:1.55;margin-bottom:14px;">
					<strong>🔒 Khóa tách biệt cứng:</strong> Tin đơn hàng chỉ gửi về <strong>Nhóm Zalo Kho</strong> ở trên; tin yêu cầu tải/xóa dữ liệu cá nhân (DSAR) chỉ gửi về nhóm nhập ở mục này — <strong>chỉ báo khi khách đã bấm link xác nhận trong email (trạng thái Đã xác nhận)</strong>, hoặc cảnh báo khẩn nếu gửi email xác nhận bị lỗi SMTP. Nếu để trống, hệ thống sẽ không gửi Zalo DSAR (không bao giờ bắn nhầm sang Nhóm Kho hay Webhook Kho).
				</div>

				<div id="nexxi-zalo-dsar-ajax-notice" style="display:none;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-weight:600;font-size:13.5px;"></div>

				<table class="form-table" role="presentation" style="margin-top:0;">
					<tr>
						<th scope="row">Trạng thái cảnh báo DSAR</th>
						<td>
							<label style="font-weight:600;color:#031444;">
								<input type="checkbox" name="nexxi_zalo_dsar_enabled" id="nexxi_zalo_dsar_enabled" value="1" <?php checked( '1', $cfg['dsar_enabled'] ); ?> />
								Bật gửi cảnh báo DSAR qua Zalo riêng (chỉ báo khi khách đã xác nhận qua email, hoặc cảnh báo khẩn nếu gửi email xác nhận bị lỗi)
							</label>
						</td>
					</tr>

					<tr class="nexxi-pancake-row" style="<?php echo $is_pancake ? '' : 'display:none;'; ?>">
						<th scope="row"><label for="nexxi_zalo_dsar_pancake_conversation_ids">Nhóm / Nick Zalo riêng nhận DSAR (Pancake)</label></th>
						<td>
							<div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-bottom:10px;">
								<button type="button" id="btn-nexxi-dsar-pancake-convs" class="button button-secondary" style="background:#eef4ff;border-color:#1d4ed8;color:#1d4ed8;font-weight:700;padding:4px 14px;border-radius:8px;">
									🔍 Tải &amp; chọn nhóm riêng cho DSAR
								</button>
							</div>

							<div id="nexxi-dsar-pancake-convs-picker" style="margin-bottom:10px;padding:10px 14px;background:#eef6ff;border:1px solid #bfdbfe;border-radius:10px;max-width:560px;<?php echo empty( $known_convs ) ? 'display:none;' : ''; ?>">
								<strong style="font-size:12px;color:#031444;display:block;margin-bottom:6px;">🛡️ Bấm chọn 1-click nhóm riêng cho DSAR (chỉ điền vào ô DSAR, không ghi đè Nhóm Kho):</strong>
								<div id="nexxi-dsar-pancake-convs-list">
									<?php foreach ( $known_convs as $kc ) : ?>
										<button type="button" class="button button-small nexxi-pick-dsar-conv" data-conv-id="<?php echo esc_attr( $kc['id'] ?? '' ); ?>" style="margin:2px 4px 4px 0;border-radius:999px;background:#fff;">
											<?php echo ! empty( $kc['is_group'] ) ? '👥 ' : '👤 '; ?>
											<strong><?php echo esc_html( $kc['name'] ?? '' ); ?></strong>
											<span style="color:#666;font-size:11px;">(<?php echo esc_html( $kc['id'] ?? '' ); ?>)</span>
										</button>
									<?php endforeach; ?>
								</div>
							</div>

							<textarea name="nexxi_zalo_dsar_pancake_conversation_ids" id="nexxi_zalo_dsar_pancake_conversation_ids" rows="2" style="width:100%;max-width:560px;font-family:monospace;padding:10px;" placeholder="Mỗi dòng 1 Conversation ID riêng cho nhóm Quản trị / Pháp lý DSAR (để trống = không gửi Zalo DSAR)"><?php echo esc_textarea( $cfg['dsar_pancake_conversation_ids'] ); ?></textarea>
							<p class="description">Chọn nhóm Zalo riêng của Chủ shop / Bộ phận Pháp lý (tách biệt hoàn toàn với Nhóm Kho ở mục 1C).</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="nexxi_zalo_dsar_chat_ids">Chat ID Bot riêng nhận DSAR (Tùy chọn / Dự phòng)</label></th>
						<td>
							<textarea name="nexxi_zalo_dsar_chat_ids" id="nexxi_zalo_dsar_chat_ids" rows="2" style="width:100%;max-width:560px;font-family:monospace;padding:10px;" placeholder="Mỗi dòng 1 Chat ID Zalo Bot riêng cho DSAR (để trống nếu không dùng Bot cho DSAR)"><?php echo esc_textarea( $cfg['dsar_chat_ids'] ); ?></textarea>
							<p class="description">Tùy chọn kênh Zalo Bot riêng cho DSAR (nếu để trống, kể cả khi Pancake lỗi cũng không bao giờ gửi nhầm sang Chat ID của Nhóm Kho).</p>
						</td>
					</tr>
				</table>

				<div style="margin-top:8px;">
					<button type="button" id="btn-nexxi-zalo-test-dsar" class="button button-secondary" style="background:#0f172a;border-color:#0f172a;color:#fff;border-radius:999px;padding:4px 20px;font-weight:700;">
						🧪 Gửi thử tin DSAR (chỉ gửi vào nhóm DSAR)
					</button>
				</div>
			</div>

			<div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;margin-top:20px;padding-top:18px;border-top:1px solid #efeeea;">
				<button type="submit" name="nexxi_zalo_notify_save" value="1" class="button button-primary button-large" style="background:#fd6a49;border-color:#fd6a49;border-radius:999px;padding:6px 26px;font-weight:700;">
					💾 Lưu Cài Đặt Thông Báo Kho
				</button>
				<button type="button" id="btn-nexxi-zalo-test" class="button button-large" style="background:#0068FF;border-color:#0068FF;color:#fff;border-radius:999px;padding:6px 22px;font-weight:700;">
					🚀 Gửi Tin Nhắn Đơn Hàng Test Vào Zalo Ngay
				</button>
			</div>
		</form>
	</div>

	<script>
	(function() {
		const nonce = <?php echo wp_json_encode( $nonce ); ?>;
		const noticeBox = document.getElementById('nexxi-zalo-ajax-notice');
		const providerRadios = document.querySelectorAll('input[name="nexxi_zalo_provider"]');
		const pancakeTokenInput = document.getElementById('nexxi_zalo_pancake_token');
		const pancakePageIdInput = document.getElementById('nexxi_zalo_pancake_page_id');
		const pancakeConvIdsInput = document.getElementById('nexxi_zalo_pancake_conversation_ids');
		const pancakeFallbackChk = document.getElementById('nexxi_zalo_pancake_fallback_bot');
		const tokenInput = document.getElementById('nexxi_zalo_bot_token');
		const chatIdsInput = document.getElementById('nexxi_zalo_chat_ids');
		const dsarEnabledChk = document.getElementById('nexxi_zalo_dsar_enabled');
		const dsarConvIdsInput = document.getElementById('nexxi_zalo_dsar_pancake_conversation_ids');
		const dsarChatIdsInput = document.getElementById('nexxi_zalo_dsar_chat_ids');
		const dsarNoticeBox = document.getElementById('nexxi-zalo-dsar-ajax-notice');

		function currentProvider() {
			for (let i = 0; i < providerRadios.length; i++) {
				if (providerRadios[i].checked) return providerRadios[i].value;
			}
			return 'pancake_zalo';
		}

		function syncProviderUI() {
			const isPancake = currentProvider() === 'pancake_zalo';
			document.querySelectorAll('.nexxi-pancake-row').forEach(function(el) {
				el.style.display = isPancake ? '' : 'none';
			});
			const gPancake = document.getElementById('nexxi-guide-pancake');
			const gBot = document.getElementById('nexxi-guide-bot');
			if (gPancake) gPancake.style.display = isPancake ? '' : 'none';
			if (gBot) gBot.style.display = isPancake ? 'none' : '';
		}
		providerRadios.forEach(function(r) {
			r.addEventListener('change', syncProviderUI);
		});
		syncProviderUI();

		function extractPageIdFromJwt(tok) {
			if (!tok || typeof tok !== 'string') return '';
			const parts = tok.trim().split('.');
			if (parts.length < 2 || !parts[1]) return '';
			try {
				let b64 = parts[1].replace(/-/g, '+').replace(/_/g, '/');
				while (b64.length % 4) b64 += '=';
				const obj = JSON.parse(atob(b64));
				return (obj && obj.id) ? String(obj.id).trim() : '';
			} catch (e) {
				return '';
			}
		}

		function syncPageIdFromToken() {
			if (!pancakeTokenInput || !pancakePageIdInput) return;
			const pid = extractPageIdFromJwt(pancakeTokenInput.value);
			if (!pid) return;
			const cur = pancakePageIdInput.value.trim();
			if (!cur || (cur !== pid && !/^(pzl_|[0-9]+)/.test(cur))) {
				pancakePageIdInput.value = pid;
			}
		}

		if (pancakeTokenInput) {
			pancakeTokenInput.addEventListener('input', syncPageIdFromToken);
			pancakeTokenInput.addEventListener('change', syncPageIdFromToken);
			syncPageIdFromToken();
		}

		function appendConvIdTo(inputEl, convId) {
			if (!inputEl || !convId) return;
			const lines = inputEl.value.split(/[\r\n,;]+/).map(function(s) { return s.trim(); }).filter(Boolean);
			if (lines.indexOf(convId) === -1) {
				lines.push(convId);
				inputEl.value = lines.join('\n');
			}
		}

		function bindConvPickButtons() {
			document.querySelectorAll('.nexxi-pick-conv').forEach(function(btn) {
				if (btn.getAttribute('data-bound') === '1') return;
				btn.setAttribute('data-bound', '1');
				btn.addEventListener('click', function() {
					appendConvIdTo(pancakeConvIdsInput, btn.getAttribute('data-conv-id') || '');
				});
			});
			document.querySelectorAll('.nexxi-pick-dsar-conv').forEach(function(btn) {
				if (btn.getAttribute('data-bound') === '1') return;
				btn.setAttribute('data-bound', '1');
				btn.addEventListener('click', function() {
					appendConvIdTo(dsarConvIdsInput, btn.getAttribute('data-conv-id') || '');
				});
			});
		}
		bindConvPickButtons();

		function renderConversationChipsInto(wrapId, listId, btnClass, convs) {
			const wrap = document.getElementById(wrapId);
			const listEl = document.getElementById(listId);
			if (!wrap || !listEl) return;
			while (listEl.firstChild) {
				listEl.removeChild(listEl.firstChild);
			}
			if (!Array.isArray(convs) || convs.length === 0) {
				wrap.style.display = 'none';
				return;
			}
			convs.forEach(function(c) {
				const b = document.createElement('button');
				b.type = 'button';
				b.className = 'button button-small ' + btnClass;
				b.setAttribute('data-conv-id', c.id || '');
				b.style.cssText = 'margin:2px 4px 4px 0;border-radius:999px;background:#fff;';
				const icon = document.createTextNode(c.is_group ? '👥 ' : '👤 ');
				const strong = document.createElement('strong');
				strong.textContent = c.name || '';
				const idSpan = document.createElement('span');
				idSpan.style.cssText = 'color:#666;font-size:11px;';
				idSpan.textContent = ' (' + (c.id || '') + ')';
				b.appendChild(icon);
				b.appendChild(strong);
				b.appendChild(idSpan);
				listEl.appendChild(b);
			});
			wrap.style.display = 'block';
			bindConvPickButtons();
		}

		function renderPancakeConversations(convs) {
			renderConversationChipsInto('nexxi-pancake-convs-picker', 'nexxi-pancake-convs-list', 'nexxi-pick-conv', convs);
			renderConversationChipsInto('nexxi-dsar-pancake-convs-picker', 'nexxi-dsar-pancake-convs-list', 'nexxi-pick-dsar-conv', convs);
		}

		function showBoxNotice(boxEl, msg, isSuccess) {
			if (!boxEl) return;
			boxEl.style.display = 'block';
			boxEl.style.background = isSuccess ? '#e6f6ec' : '#ffdad6';
			boxEl.style.border = isSuccess ? '1px solid #34a853' : '1px solid #ba1a1a';
			boxEl.style.color = isSuccess ? '#0d5324' : '#93000a';
			boxEl.textContent = msg;
		}

		function showNotice(msg, isSuccess) {
			showBoxNotice(noticeBox, msg, isSuccess);
		}

		const whBtn = document.getElementById('btn-nexxi-zalo-webhook');

		function syncWebhookBtnUI(isActive) {
			if (!whBtn) return;
			const on = String(isActive) === '1';
			whBtn.setAttribute('data-webhook-active', on ? '1' : '0');
			if (on) {
				whBtn.style.background = '#e6f6ec';
				whBtn.style.borderColor = '#1e8e3e';
				whBtn.style.color = '#0d5324';
				whBtn.style.fontWeight = '700';
				whBtn.innerHTML = '🟢 Webhook tự động thêm nhân viên kho: ĐANG BẬT (Bấm để Tắt)';
			} else {
				whBtn.style.background = '#f5f3ef';
				whBtn.style.borderColor = '#031444';
				whBtn.style.color = '#031444';
				whBtn.style.fontWeight = '600';
				whBtn.innerHTML = '⚪ Bật chế độ Webhook tự động thêm nhân viên kho (Đang Tắt)';
			}
		}

		function runAction(subAction, btn, loadingText, targetNoticeEl) {
			const origNodes = Array.from(btn.childNodes).map(function(n) { return n.cloneNode(true); });
			function restoreBtn() {
				btn.disabled = false;
				while (btn.firstChild) btn.removeChild(btn.firstChild);
				origNodes.forEach(function(n) { btn.appendChild(n.cloneNode(true)); });
			}
			btn.disabled = true;
			btn.textContent = loadingText;

			const fd = new FormData();
			fd.append('action', 'nexxi_zalo_admin_action');
			fd.append('nonce', nonce);
			fd.append('sub_action', subAction);
			fd.append('provider', currentProvider());
			fd.append('pancake_token', pancakeTokenInput ? pancakeTokenInput.value.trim() : '');
			fd.append('pancake_page_id', pancakePageIdInput ? pancakePageIdInput.value.trim() : '');
			fd.append('pancake_conversation_ids', pancakeConvIdsInput ? pancakeConvIdsInput.value.trim() : '');
			fd.append('pancake_fallback_bot', (pancakeFallbackChk && pancakeFallbackChk.checked) ? '1' : '0');
			fd.append('bot_token', tokenInput ? tokenInput.value.trim() : '');
			fd.append('chat_ids', chatIdsInput ? chatIdsInput.value.trim() : '');
			fd.append('dsar_enabled', (dsarEnabledChk && dsarEnabledChk.checked) ? '1' : '0');
			fd.append('dsar_pancake_conversation_ids', dsarConvIdsInput ? dsarConvIdsInput.value.trim() : '');
			fd.append('dsar_chat_ids', dsarChatIdsInput ? dsarChatIdsInput.value.trim() : '');

			const outNotice = targetNoticeEl || noticeBox;
			fetch(ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				body: fd
			})
			.then(function(r) { return r.json(); })
			.then(function(res) {
				restoreBtn();
				if (res && res.data && typeof res.data.webhook_auto_add !== 'undefined') {
					syncWebhookBtnUI(res.data.webhook_auto_add);
				}
				if (res && res.success && res.data) {
					if (res.data.page_id && pancakePageIdInput) {
						const curPid = pancakePageIdInput.value.trim();
						if (!curPid || (curPid !== res.data.page_id && !/^(pzl_|[0-9]+)/.test(curPid))) {
							pancakePageIdInput.value = res.data.page_id;
						}
					}
					if (Array.isArray(res.data.conversations)) {
						renderPancakeConversations(res.data.conversations);
					}
					if (res.data.chat_ids && chatIdsInput) {
						chatIdsInput.value = res.data.chat_ids;
					}
					if (typeof res.data.pending_count !== 'undefined') {
						const pEl = document.getElementById('nexxi-zalo-pending-cnt');
						if (pEl) pEl.textContent = res.data.pending_count;
					}
					if (res.data.last_scan) {
						const lEl = document.getElementById('nexxi-zalo-last-scan');
						if (lEl) lEl.textContent = res.data.last_scan;
					}
					if (res.data.next_scan) {
						const nEl = document.getElementById('nexxi-zalo-next-scan');
						if (nEl) nEl.textContent = res.data.next_scan;
					}
					showBoxNotice(outNotice, res.data.message || 'Thành công!', true);
				} else {
					showBoxNotice(outNotice, (res && res.data && res.data.message) ? res.data.message : 'Có lỗi xảy ra.', false);
				}
			})
			.catch(function() {
				restoreBtn();
				showBoxNotice(outNotice, 'Lỗi kết nối máy chủ. Vui lòng thử lại.', false);
			});
		}

		const pancakeConvsBtn = document.getElementById('btn-nexxi-pancake-convs');
		if (pancakeConvsBtn) {
			pancakeConvsBtn.addEventListener('click', function() {
				runAction('pancake_list_conversations', pancakeConvsBtn, '⏳ Đang tải nhóm & hội thoại Zalo từ Pancake...', noticeBox);
			});
		}

		const dsarPancakeConvsBtn = document.getElementById('btn-nexxi-dsar-pancake-convs');
		if (dsarPancakeConvsBtn) {
			dsarPancakeConvsBtn.addEventListener('click', function() {
				runAction('pancake_list_conversations', dsarPancakeConvsBtn, '⏳ Đang tải nhóm Zalo để chọn riêng cho DSAR...', dsarNoticeBox);
			});
		}

		const testDsarBtn = document.getElementById('btn-nexxi-zalo-test-dsar');
		if (testDsarBtn) {
			testDsarBtn.addEventListener('click', function() {
				const orig = testDsarBtn.textContent;
				testDsarBtn.disabled = true;
				testDsarBtn.textContent = '⏳ Đang gửi thử tin DSAR tới nhóm riêng...';

				const fd = new FormData();
				fd.append('action', 'nexxi_zalo_test_dsar');
				fd.append('nonce', nonce);
				fd.append('provider', currentProvider());
				fd.append('pancake_token', pancakeTokenInput ? pancakeTokenInput.value.trim() : '');
				fd.append('pancake_page_id', pancakePageIdInput ? pancakePageIdInput.value.trim() : '');
				fd.append('pancake_fallback_bot', (pancakeFallbackChk && pancakeFallbackChk.checked) ? '1' : '0');
				fd.append('bot_token', tokenInput ? tokenInput.value.trim() : '');
				fd.append('dsar_enabled', (dsarEnabledChk && dsarEnabledChk.checked) ? '1' : '0');
				fd.append('dsar_pancake_conversation_ids', dsarConvIdsInput ? dsarConvIdsInput.value.trim() : '');
				fd.append('dsar_chat_ids', dsarChatIdsInput ? dsarChatIdsInput.value.trim() : '');

				fetch(ajaxurl, {
					method: 'POST',
					credentials: 'same-origin',
					body: fd
				})
				.then(function(r) { return r.json(); })
				.then(function(res) {
					testDsarBtn.disabled = false;
					testDsarBtn.textContent = orig;
					if (res && res.success && res.data) {
						showBoxNotice(dsarNoticeBox, res.data.message || 'Đã gửi thử tin DSAR thành công!', true);
					} else {
						showBoxNotice(dsarNoticeBox, (res && res.data && res.data.message) ? res.data.message : 'Không thể gửi tin thử nghiệm DSAR.', false);
					}
				})
				.catch(function() {
					testDsarBtn.disabled = false;
					testDsarBtn.textContent = orig;
					showBoxNotice(dsarNoticeBox, 'Lỗi kết nối máy chủ khi gửi thử tin DSAR.', false);
				});
			});
		}

		const scanBtn = document.getElementById('btn-nexxi-zalo-scan');
		if (scanBtn) {
			scanBtn.addEventListener('click', function() {
				runAction('scan_updates', scanBtn, '⏳ Đang quét tin nhắn từ Bot Zalo...');
			});
		}

		if (whBtn) {
			whBtn.addEventListener('click', function() {
				const isCurrentlyOn = whBtn.getAttribute('data-webhook-active') === '1';
				if (isCurrentlyOn) {
					runAction('disable_webhook', whBtn, '⏳ Đang tắt chế độ Webhook...');
				} else {
					runAction('enable_webhook', whBtn, '⏳ Đang bật chế độ Webhook...');
				}
			});
		}

		const testBtn = document.getElementById('btn-nexxi-zalo-test');
		if (testBtn) {
			testBtn.addEventListener('click', function() {
				runAction('send_test', testBtn, '⏳ Đang gửi tin nhắn Test vào Zalo...');
			});
		}

		const scanOrdersBtn = document.getElementById('btn-nexxi-zalo-scan-orders');
		if (scanOrdersBtn) {
			scanOrdersBtn.addEventListener('click', function() {
				runAction('scan_pending_orders', scanOrdersBtn, '⏳ Đang quét & gửi các đơn chờ...');
			});
		}

		const hoursChk = document.getElementById('nexxi_zalo_active_hours_enabled');
		const hoursWrap = document.getElementById('nexxi-zalo-hours-wrap');
		const startInput = document.getElementById('nexxi_zalo_active_start_time');
		const endInput = document.getElementById('nexxi_zalo_active_end_time');
		const hoursBadge = document.getElementById('nexxi-zalo-hours-badge');

		function toMin(hhmm, fallback) {
			if (!hhmm || typeof hhmm !== 'string') return fallback;
			const parts = hhmm.split(':');
			if (parts.length < 2) return fallback;
			return (parseInt(parts[0], 10) || 0) * 60 + (parseInt(parts[1], 10) || 0);
		}

		function syncHoursBadgeUI() {
			if (!hoursChk || !hoursWrap || !hoursBadge) return;
			const enabled = hoursChk.checked;
			hoursWrap.style.opacity = enabled ? '1' : '0.65';
			if (!enabled) {
				hoursBadge.style.background = '#eef4ff';
				hoursBadge.style.color = '#0068FF';
				hoursBadge.style.border = '1px solid #0068FF';
				hoursBadge.textContent = '🌐 Đang hoạt động 24/24';
				return;
			}
			const nowHm = hoursBadge.getAttribute('data-now-hm') || '12:00';
			const nowMin = toMin(nowHm, 720);
			const startStr = (startInput && startInput.value) ? startInput.value : '08:00';
			const endStr = (endInput && endInput.value) ? endInput.value : '17:00';
			const startMin = toMin(startStr, 480);
			const endMin = toMin(endStr, 1020);
			const inHours = startMin <= endMin
				? (nowMin >= startMin && nowMin <= endMin)
				: (nowMin >= startMin || nowMin <= endMin);

			if (inHours) {
				hoursBadge.style.background = '#e6f6ec';
				hoursBadge.style.color = '#0d5324';
				hoursBadge.style.border = '1px solid #34a853';
				hoursBadge.textContent = '🟢 Đang trong giờ hoạt động (' + startStr + ' – ' + endStr + ' | Hiện tại: ' + nowHm + ')';
			} else {
				hoursBadge.style.background = '#fff4e5';
				hoursBadge.style.color = '#8c4b00';
				hoursBadge.style.border = '1px solid #f59e0b';
				hoursBadge.textContent = '🌙 Ngoài giờ hoạt động • Sẽ tổng hợp báo 1 lần lúc ' + startStr + ' sáng kế tiếp';
			}
		}

		if (hoursChk) hoursChk.addEventListener('change', syncHoursBadgeUI);
		if (startInput) startInput.addEventListener('change', syncHoursBadgeUI);
		if (endInput) endInput.addEventListener('change', syncHoursBadgeUI);
		syncHoursBadgeUI();

		// Auto-poll every 3.5s while Webhook mode is ON so newly @mentioned Group/Staff Chat IDs appear in the box automatically!
		setInterval(function() {
			if (!whBtn || whBtn.getAttribute('data-webhook-active') !== '1') return;
			const fd = new FormData();
			fd.append('action', 'nexxi_zalo_admin_action');
			fd.append('nonce', nonce);
			fd.append('sub_action', 'poll_saved_chats');
			fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
				.then(function(r) { return r.json(); })
				.then(function(res) {
					if (res && res.success && res.data && typeof res.data.chat_ids === 'string' && chatIdsInput) {
						const serverIds = res.data.chat_ids.trim();
						if (serverIds !== '' && serverIds !== chatIdsInput.value.trim()) {
							chatIdsInput.value = serverIds;
							showNotice('🎉 Đã tự động nhận diện và điền Chat ID mới từ Zalo vào khung! Bạn hãy bấm Lưu cài đặt nhé.', true);
						}
					}
				})
				.catch(function() {});
		}, 3500);
	})();
	</script>
	<?php
}
