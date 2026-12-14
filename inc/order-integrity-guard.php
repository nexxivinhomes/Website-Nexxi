<?php
/**
 * NEXXI Order Integrity Guard & Self-Healing Engine (WooCommerce HPOS 11.x + PHP 8.4).
 *
 * 4-layer defensive architecture preventing incomplete/corrupted WooCommerce order line items
 * from persisting in the database or leaking to POS Pancake / fulfillment webhooks:
 *  - Layer 1: Pre-order hard validation gate (classic checkout + Store API / Checkout Blocks),
 *             Write-Ahead Snapshot (`_nexxi_cart_items_snapshot`) before `$order->save()`,
 *             and In-Flight Save Lifecycle Tracking so verification never races `$order->save_items()`.
 *  - Layer 2: Direct `$wpdb` physical invariant verifier + 4-tier deterministic Self-Healing Engine
 *             (with built-in duplicate-line guard and automatic deduplication).
 *  - Layer 3: WooCommerce Webhook delivery & async HTTP execution gate (`woocommerce_webhook_should_deliver`,
 *             `woocommerce_deliver_webhook_async`, `woocommerce_webhook_http_args`, `pre_http_request`,
 *             and `woocommerce_webhook_payload`) with fail-closed quarantine + one-time Zalo alert.
 *  - Layer 4: One-time historical repair migrations (`#15161`/`#15235` and `v1.1.18` duplicated orders
 *             `>= #16069`) + protected REST diagnostic endpoint.
 *
 * @package nexxi-kids
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'NEXXI_ORDER_INTEGRITY_TOLERANCE' ) ) {
	define( 'NEXXI_ORDER_INTEGRITY_TOLERANCE', 10.0 );
}

if ( ! defined( 'NEXXI_ORDER_DEFAULT_TAX_DATA' ) ) {
	define( 'NEXXI_ORDER_DEFAULT_TAX_DATA', 'a:2:{s:5:"total";a:0:{}s:8:"subtotal";a:0:{}}' );
}

/* ==========================================================================
 * IN-FLIGHT SAVE LIFECYCLE TRACKING (PREVENTS RACING WC_Abstract_Order::save_items)
 * ========================================================================== */

/**
 * Determine whether an order is currently mid-save (between `woocommerce_before_order_object_save`
 * and `woocommerce_after_order_object_save`, before `$order->save_items()` finishes persisting
 * `line_item` and `fee` rows).
 *
 * @param int $order_id Order ID.
 * @return bool
 */
function nexxi_kids_is_order_currently_saving( $order_id ) {
	$order_id = (int) $order_id;

	if ( $order_id > 0 && ! empty( $GLOBALS['nexxi_orders_saving_by_id'][ $order_id ] ) ) {
		return true;
	}

	if ( ! empty( $GLOBALS['nexxi_orders_saving_in_flight'] ) && is_array( $GLOBALS['nexxi_orders_saving_in_flight'] ) ) {
		foreach ( $GLOBALS['nexxi_orders_saving_in_flight'] as $saving_obj ) {
			if ( is_object( $saving_obj ) && method_exists( $saving_obj, 'get_id' ) ) {
				$sid = (int) $saving_obj->get_id();
				if ( 0 === $sid || ( $order_id > 0 && $sid === $order_id ) ) {
					return true;
				}
			}
		}
	}

	if ( function_exists( 'doing_action' )
		&& ( doing_action( 'woocommerce_new_order' )
			|| doing_action( 'woocommerce_update_order' )
			|| doing_action( 'woocommerce_before_order_object_save' ) ) ) {
		return true;
	}

	return false;
}

/**
 * Mark an order as in-flight right before WooCommerce starts saving it.
 *
 * @param object $order      WC_Order instance.
 * @param mixed  $data_store WooCommerce order data store.
 * @return void
 */
function nexxi_kids_guard_before_order_save( $order, $data_store = null ) {
	if ( ! is_object( $order ) ) {
		return;
	}

	if ( ! isset( $GLOBALS['nexxi_orders_saving_in_flight'] ) || ! is_array( $GLOBALS['nexxi_orders_saving_in_flight'] ) ) {
		$GLOBALS['nexxi_orders_saving_in_flight'] = array();
	}
	$GLOBALS['nexxi_orders_saving_in_flight'][ spl_object_id( $order ) ] = $order;

	if ( method_exists( $order, 'get_id' ) ) {
		$oid = (int) $order->get_id();
		if ( $oid > 0 ) {
			if ( ! isset( $GLOBALS['nexxi_orders_saving_by_id'] ) || ! is_array( $GLOBALS['nexxi_orders_saving_by_id'] ) ) {
				$GLOBALS['nexxi_orders_saving_by_id'] = array();
			}
			$GLOBALS['nexxi_orders_saving_by_id'][ $oid ] = $order;
		}
	}
}

/**
 * Bind RAM snapshot & in-flight map when `woocommerce_new_order` or `woocommerce_update_order` fires.
 *
 * NEVER runs `nexxi_kids_verify_and_heal_order_db()` here because WooCommerce HPOS invokes
 * `woocommerce_new_order` inside `OrdersTableDataStore::create()` BEFORE `$order->save_items()`.
 *
 * @param int         $order_id Order ID.
 * @param object|null $order    Optional WC_Order instance.
 * @return void
 */
function nexxi_kids_guard_bind_saving_order_id( $order_id, $order = null ) {
	$order_id = (int) $order_id;
	if ( $order_id <= 0 ) {
		return;
	}

	if ( ! isset( $GLOBALS['nexxi_orders_saving_by_id'] ) || ! is_array( $GLOBALS['nexxi_orders_saving_by_id'] ) ) {
		$GLOBALS['nexxi_orders_saving_by_id'] = array();
	}

	if ( is_object( $order ) ) {
		$GLOBALS['nexxi_orders_saving_by_id'][ $order_id ] = $order;
		$obj_id                                            = spl_object_id( $order );
		if ( ! empty( $GLOBALS['nexxi_runtime_order_snapshots'][ $obj_id ] ) ) {
			if ( ! isset( $GLOBALS['nexxi_runtime_order_snapshots_by_id'] ) || ! is_array( $GLOBALS['nexxi_runtime_order_snapshots_by_id'] ) ) {
				$GLOBALS['nexxi_runtime_order_snapshots_by_id'] = array();
			}
			$GLOBALS['nexxi_runtime_order_snapshots_by_id'][ $order_id ] = $GLOBALS['nexxi_runtime_order_snapshots'][ $obj_id ];
		}
		return;
	}

	// If `$order` was not passed by hook, bind any matching in-flight order object.
	if ( ! empty( $GLOBALS['nexxi_orders_saving_in_flight'] ) && is_array( $GLOBALS['nexxi_orders_saving_in_flight'] ) ) {
		foreach ( $GLOBALS['nexxi_orders_saving_in_flight'] as $obj_id => $saving_obj ) {
			if ( is_object( $saving_obj ) && method_exists( $saving_obj, 'get_id' ) && (int) $saving_obj->get_id() === $order_id ) {
				$GLOBALS['nexxi_orders_saving_by_id'][ $order_id ] = $saving_obj;
				if ( ! empty( $GLOBALS['nexxi_runtime_order_snapshots'][ $obj_id ] ) ) {
					if ( ! isset( $GLOBALS['nexxi_runtime_order_snapshots_by_id'] ) || ! is_array( $GLOBALS['nexxi_runtime_order_snapshots_by_id'] ) ) {
						$GLOBALS['nexxi_runtime_order_snapshots_by_id'] = array();
					}
					$GLOBALS['nexxi_runtime_order_snapshots_by_id'][ $order_id ] = $GLOBALS['nexxi_runtime_order_snapshots'][ $obj_id ];
				}
				return;
			}
		}
		$GLOBALS['nexxi_orders_saving_by_id'][ $order_id ] = true;
	}
}

/**
 * Clear in-flight save markers after `WC_Abstract_Order::save()` completes (`save_items()` finished)
 * and run physical DB verification + self-healing.
 *
 * @param object $order      WC_Order instance.
 * @param mixed  $data_store WooCommerce order data store.
 * @return void
 */
function nexxi_kids_guard_after_order_save( $order, $data_store = null ) {
	if ( ! is_object( $order ) ) {
		return;
	}

	$obj_id = spl_object_id( $order );
	$oid    = method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0;

	if ( isset( $GLOBALS['nexxi_orders_saving_in_flight'][ $obj_id ] ) ) {
		unset( $GLOBALS['nexxi_orders_saving_in_flight'][ $obj_id ] );
	}
	if ( $oid > 0 && isset( $GLOBALS['nexxi_orders_saving_by_id'][ $oid ] ) ) {
		unset( $GLOBALS['nexxi_orders_saving_by_id'][ $oid ] );
	}

	if ( $oid > 0 ) {
		nexxi_kids_verify_and_heal_order_db( $oid, $order, 'woocommerce_after_order_object_save' );
	}
}

/* ==========================================================================
 * SHARED HELPERS: PRICING, ATTRIBUTE NORMALIZATION, DIRECT DB & CACHE FLUSH
 * ========================================================================== */

/**
 * Resolve effective unit selling price for a product/variation object.
 *
 * Prioritizes `nexxi_kids_get_cart_item_effective_prices()` (Product Discount + Flash Sale),
 * then falls back to `WC_Product::get_price()` and `_price` post meta.
 *
 * @param object|null $product   WC_Product (or compatible mock) instance.
 * @param int         $parent_id Optional parent product ID for variations.
 * @return float
 */
function nexxi_kids_guard_resolve_product_unit_price( $product, $parent_id = 0 ) {
	if ( ! is_object( $product ) ) {
		return 0.0;
	}

	$unit = 0.0;
	if ( function_exists( 'nexxi_kids_get_cart_item_effective_prices' ) ) {
		$arg = $parent_id > 0
			? array(
				'data'       => $product,
				'product_id' => (int) $parent_id,
			)
			: $product;
		$eff = nexxi_kids_get_cart_item_effective_prices( $arg );
		if ( is_array( $eff ) && isset( $eff['effective_price'] ) ) {
			$unit = (float) $eff['effective_price'];
		}
	}

	if ( $unit <= 0.0 && method_exists( $product, 'get_price' ) ) {
		$unit = (float) $product->get_price();
	}

	if ( $unit <= 0.0 && function_exists( 'get_post_meta' ) && method_exists( $product, 'get_id' ) ) {
		$pid = (int) $product->get_id();
		if ( $pid > 0 ) {
			$unit = (float) get_post_meta( $pid, '_price', true );
		}
	}

	return max( 0.0, $unit );
}

/**
 * Normalize an attribute key or value string for Vietnamese-safe deterministic matching.
 *
 * Strips Vietnamese diacritics, lowercases, and collapses non-alphanumeric separators to spaces.
 *
 * @param string $str Raw attribute string or slug.
 * @return string
 */
function nexxi_kids_normalize_attr_token( $str ) {
	$s = trim( (string) $str );
	if ( '' === $s ) {
		return '';
	}

	$s = rawurldecode( $s );

	static $vi_map = array(
		'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a',
		'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a',
		'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
		'À' => 'a', 'Á' => 'a', 'Ạ' => 'a', 'Ả' => 'a', 'Ã' => 'a',
		'Â' => 'a', 'Ầ' => 'a', 'Ấ' => 'a', 'Ậ' => 'a', 'Ẩ' => 'a', 'Ẫ' => 'a',
		'Ă' => 'a', 'Ằ' => 'a', 'Ắ' => 'a', 'Ặ' => 'a', 'Ẳ' => 'a', 'Ẵ' => 'a',
		'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e',
		'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
		'È' => 'e', 'É' => 'e', 'Ẹ' => 'e', 'Ẻ' => 'e', 'Ẽ' => 'e',
		'Ê' => 'e', 'Ề' => 'e', 'Ế' => 'e', 'Ệ' => 'e', 'Ể' => 'e', 'Ễ' => 'e',
		'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
		'Ì' => 'i', 'Í' => 'i', 'Ị' => 'i', 'Ỉ' => 'i', 'Ĩ' => 'i',
		'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o',
		'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o',
		'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
		'Ò' => 'o', 'Ó' => 'o', 'Ọ' => 'o', 'Ỏ' => 'o', 'Õ' => 'o',
		'Ô' => 'o', 'Ồ' => 'o', 'Ố' => 'o', 'Ộ' => 'o', 'Ổ' => 'o', 'Ỗ' => 'o',
		'Ơ' => 'o', 'Ờ' => 'o', 'Ớ' => 'o', 'Ợ' => 'o', 'Ở' => 'o', 'Ỡ' => 'o',
		'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u',
		'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
		'Ù' => 'u', 'Ú' => 'u', 'Ụ' => 'u', 'Ủ' => 'u', 'Ũ' => 'u',
		'Ư' => 'u', 'Ừ' => 'u', 'Ứ' => 'u', 'Ự' => 'u', 'Ử' => 'u', 'Ữ' => 'u',
		'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
		'Ỳ' => 'y', 'Ý' => 'y', 'Ỵ' => 'y', 'Ỷ' => 'y', 'Ỹ' => 'y',
		'đ' => 'd', 'Đ' => 'd',
	);

	$s = strtr( $s, $vi_map );
	if ( function_exists( 'remove_accents' ) ) {
		$s = remove_accents( $s );
	}
	$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	$s = (string) preg_replace( '/[^a-z0-9]+/', ' ', $s );
	return trim( $s );
}

/**
 * Normalize an attribute key name by removing WooCommerce prefixes (`attribute_`, `pa_`).
 *
 * @param string $key Raw attribute key.
 * @return string
 */
function nexxi_kids_guard_normalize_attr_key( $key ) {
	$k = strtolower( trim( (string) $key ) );
	$k = (string) preg_replace( '/^attribute_/', '', $k );
	$k = (string) preg_replace( '/^pa_/', '', $k );
	return nexxi_kids_normalize_attr_token( $k );
}

/**
 * Resolve a single exact variation ID from a variable parent product and order item meta attributes.
 *
 * Returns the variation ID only when exactly one child variation matches all provided attributes.
 *
 * @param int   $product_id Parent variable product ID.
 * @param array $item_meta  Associative array of item meta (`meta_key => meta_value`).
 * @return int Matching variation ID, or 0 if ambiguous / unresolved.
 */
function nexxi_kids_resolve_variation_by_item_meta( $product_id, $item_meta ) {
	$product_id = (int) $product_id;
	if ( $product_id <= 0 || ! is_array( $item_meta ) || ! function_exists( 'wc_get_product' ) ) {
		return 0;
	}

	$parent = wc_get_product( $product_id );
	if ( ! is_object( $parent ) || ! method_exists( $parent, 'is_type' ) || ! $parent->is_type( 'variable' ) ) {
		return 0;
	}

	$targets = array();
	foreach ( $item_meta as $raw_key => $raw_val ) {
		$raw_key = (string) $raw_key;
		if ( '' === $raw_key || 0 === strpos( $raw_key, '_' ) || ! is_scalar( $raw_val ) ) {
			continue;
		}
		$val_str = trim( (string) $raw_val );
		if ( '' === $val_str ) {
			continue;
		}
		$norm_key = nexxi_kids_guard_normalize_attr_key( $raw_key );
		if ( '' === $norm_key ) {
			continue;
		}

		$candidates = array();
		$t_norm     = nexxi_kids_normalize_attr_token( $val_str );
		if ( '' !== $t_norm ) {
			$candidates[ $t_norm ]                         = true;
			$candidates[ str_replace( ' ', '', $t_norm ) ] = true;
		}

		$tax_name = 0 === strpos( $raw_key, 'attribute_' ) ? substr( $raw_key, 10 ) : $raw_key;
		if ( 0 === strpos( $tax_name, 'pa_' ) && function_exists( 'get_term_by' ) ) {
			$term = get_term_by( 'slug', $val_str, $tax_name );
			if ( ! $term || is_wp_error( $term ) ) {
				$term = get_term_by( 'name', $val_str, $tax_name );
			}
			if ( is_object( $term ) ) {
				foreach ( array( 'slug', 'name' ) as $prop ) {
					if ( ! empty( $term->$prop ) ) {
						$tn = nexxi_kids_normalize_attr_token( (string) $term->$prop );
						if ( '' !== $tn ) {
							$candidates[ $tn ]                         = true;
							$candidates[ str_replace( ' ', '', $tn ) ] = true;
						}
					}
				}
			}
		}

		if ( ! empty( $candidates ) ) {
			$targets[ $norm_key ] = array_keys( $candidates );
		}
	}

	if ( empty( $targets ) ) {
		return 0;
	}

	$children = method_exists( $parent, 'get_children' ) ? (array) $parent->get_children() : array();
	if ( empty( $children ) ) {
		return 0;
	}

	$matched_ids = array();
	foreach ( $children as $child_id ) {
		$child_id = (int) $child_id;
		if ( $child_id <= 0 ) {
			continue;
		}
		$variation = wc_get_product( $child_id );
		if ( ! is_object( $variation ) || ! method_exists( $variation, 'get_variation_attributes' ) ) {
			continue;
		}
		$v_attrs = (array) $variation->get_variation_attributes();
		if ( empty( $v_attrs ) ) {
			continue;
		}

		$v_norm_map = array();
		foreach ( $v_attrs as $vk => $vv ) {
			$nk   = nexxi_kids_guard_normalize_attr_key( (string) $vk );
			$vstr = is_scalar( $vv ) ? trim( (string) $vv ) : '';
			if ( '' === $nk ) {
				continue;
			}
			$tokens = array();
			if ( '' !== $vstr ) {
				$vn = nexxi_kids_normalize_attr_token( $vstr );
				if ( '' !== $vn ) {
					$tokens[ $vn ]                         = true;
					$tokens[ str_replace( ' ', '', $vn ) ] = true;
				}
				$tax = 0 === strpos( (string) $vk, 'attribute_' ) ? substr( (string) $vk, 10 ) : (string) $vk;
				if ( 0 === strpos( $tax, 'pa_' ) && function_exists( 'get_term_by' ) ) {
					$term = get_term_by( 'slug', $vstr, $tax );
					if ( is_object( $term ) ) {
						foreach ( array( 'slug', 'name' ) as $prop ) {
							if ( ! empty( $term->$prop ) ) {
								$tn = nexxi_kids_normalize_attr_token( (string) $term->$prop );
								if ( '' !== $tn ) {
									$tokens[ $tn ]                         = true;
									$tokens[ str_replace( ' ', '', $tn ) ] = true;
								}
							}
						}
					}
				}
			}
			$v_norm_map[ $nk ] = array_keys( $tokens );
		}

		$all_match     = true;
		$matched_count = 0;

		foreach ( $v_norm_map as $vk => $v_tokens ) {
			if ( ! empty( $v_tokens ) ) {
				if ( ! isset( $targets[ $vk ] ) ) {
					$all_match = false;
					break;
				}
				if ( empty( array_intersect( $v_tokens, $targets[ $vk ] ) ) ) {
					$all_match = false;
					break;
				}
				++$matched_count;
			} elseif ( isset( $targets[ $vk ] ) ) {
				++$matched_count;
			}
		}

		if ( $all_match && $matched_count > 0 ) {
			$matched_ids[] = $child_id;
		}
	}

	return ( 1 === count( $matched_ids ) ) ? (int) $matched_ids[0] : 0;
}

/**
 * Upsert a single order item meta key directly into `{$wpdb->prefix}woocommerce_order_itemmeta`.
 *
 * Deduplicates duplicate rows for the same `(order_item_id, meta_key)`, retries up to 3 times
 * with 35ms backoff, and confirms physical persistence via a follow-up SELECT readback.
 *
 * @param int    $order_item_id Order item ID.
 * @param string $meta_key      Meta key.
 * @param mixed  $meta_value    Scalar meta value.
 * @return bool True if verified persisted in DB.
 */
function nexxi_kids_upsert_order_itemmeta_direct( $order_item_id, $meta_key, $meta_value ) {
	global $wpdb;

	$order_item_id = (int) $order_item_id;
	$meta_key      = (string) $meta_key;
	$meta_value    = is_scalar( $meta_value ) ? (string) $meta_value : '';

	if ( $order_item_id <= 0 || '' === $meta_key || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return false;
	}

	$table = $wpdb->prefix . 'woocommerce_order_itemmeta';

	for ( $attempt = 1; $attempt <= 3; $attempt++ ) {
		if ( $attempt > 1 ) {
			usleep( 35000 );
		}

		$existing_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT meta_id FROM {$table} WHERE order_item_id = %d AND meta_key = %s ORDER BY meta_id ASC",
				$order_item_id,
				$meta_key
			)
		);

		if ( is_array( $existing_ids ) && ! empty( $existing_ids ) ) {
			$primary_id = (int) $existing_ids[0];
			if ( count( $existing_ids ) > 1 ) {
				$wpdb->query(
					$wpdb->prepare(
						"DELETE FROM {$table} WHERE order_item_id = %d AND meta_key = %s AND meta_id != %d",
						$order_item_id,
						$meta_key,
						$primary_id
					)
				);
			}
			$wpdb->update(
				$table,
				array( 'meta_value' => $meta_value ),
				array( 'meta_id' => $primary_id ),
				array( '%s' ),
				array( '%d' )
			);
		} else {
			$wpdb->insert(
				$table,
				array(
					'order_item_id' => $order_item_id,
					'meta_key'      => $meta_key,
					'meta_value'    => $meta_value,
				),
				array( '%d', '%s', '%s' )
			);
		}

		$readback = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT meta_value FROM {$table} WHERE order_item_id = %d AND meta_key = %s ORDER BY meta_id ASC LIMIT 1",
				$order_item_id,
				$meta_key
			)
		);

		if ( null !== $readback && (string) $readback === $meta_value ) {
			return true;
		}
	}

	return false;
}

/**
 * Read an order-level meta value directly from HPOS `{$wpdb->prefix}wc_orders_meta`
 * with fallback to `{$wpdb->postmeta}`.
 *
 * @param int    $order_id Order ID.
 * @param string $meta_key Meta key.
 * @return string|null Meta value or null if absent.
 */
function nexxi_kids_read_order_meta_direct( $order_id, $meta_key ) {
	global $wpdb;

	$order_id = (int) $order_id;
	$meta_key = (string) $meta_key;
	if ( $order_id <= 0 || '' === $meta_key || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return null;
	}

	$hpos_meta = $wpdb->prefix . 'wc_orders_meta';
	$pmeta_tbl = ! empty( $wpdb->postmeta ) ? $wpdb->postmeta : ( $wpdb->prefix . 'postmeta' );

	$prev_suppress = method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : false;
	$val           = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT meta_value FROM {$hpos_meta} WHERE order_id = %d AND meta_key = %s ORDER BY id DESC LIMIT 1",
			$order_id,
			$meta_key
		)
	);
	if ( null === $val ) {
		$val = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT meta_value FROM {$pmeta_tbl} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
				$order_id,
				$meta_key
			)
		);
	}
	if ( method_exists( $wpdb, 'suppress_errors' ) ) {
		$wpdb->suppress_errors( $prev_suppress );
	}

	return null === $val ? null : (string) $val;
}

/**
 * Upsert an order-level meta key directly without invoking `$order->save()` (no webhook re-fire).
 *
 * @param int    $order_id   Order ID.
 * @param string $meta_key   Meta key.
 * @param string $meta_value Meta value.
 * @return bool
 */
function nexxi_kids_upsert_order_meta_direct( $order_id, $meta_key, $meta_value ) {
	global $wpdb;

	$order_id   = (int) $order_id;
	$meta_key   = (string) $meta_key;
	$meta_value = (string) $meta_value;
	if ( $order_id <= 0 || '' === $meta_key || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return false;
	}

	$orders_tbl = $wpdb->prefix . 'wc_orders';
	$hpos_meta  = $wpdb->prefix . 'wc_orders_meta';

	$prev_suppress = method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : false;
	$has_hpos      = (int) $wpdb->get_var(
		$wpdb->prepare( "SELECT id FROM {$orders_tbl} WHERE id = %d LIMIT 1", $order_id )
	);

	if ( $has_hpos > 0 ) {
		$existing_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$hpos_meta} WHERE order_id = %d AND meta_key = %s ORDER BY id ASC LIMIT 1",
				$order_id,
				$meta_key
			)
		);
		if ( $existing_id > 0 ) {
			$res = $wpdb->update(
				$hpos_meta,
				array( 'meta_value' => $meta_value ),
				array( 'id' => $existing_id ),
				array( '%s' ),
				array( '%d' )
			);
		} else {
			$res = $wpdb->insert(
				$hpos_meta,
				array(
					'order_id'   => $order_id,
					'meta_key'   => $meta_key,
					'meta_value' => $meta_value,
				),
				array( '%d', '%s', '%s' )
			);
		}
		if ( method_exists( $wpdb, 'suppress_errors' ) ) {
			$wpdb->suppress_errors( $prev_suppress );
		}
		return false !== $res;
	}

	if ( method_exists( $wpdb, 'suppress_errors' ) ) {
		$wpdb->suppress_errors( $prev_suppress );
	}

	if ( function_exists( 'update_post_meta' ) ) {
		update_post_meta( $order_id, $meta_key, $meta_value );
		return true;
	}

	return false;
}

/**
 * Delete an order-level meta key directly from HPOS `wc_orders_meta` and legacy `postmeta`.
 *
 * @param int    $order_id Order ID.
 * @param string $meta_key Meta key.
 * @return void
 */
function nexxi_kids_delete_order_meta_direct( $order_id, $meta_key ) {
	global $wpdb;

	$order_id = (int) $order_id;
	$meta_key = (string) $meta_key;
	if ( $order_id <= 0 || '' === $meta_key || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return;
	}

	$hpos_meta     = $wpdb->prefix . 'wc_orders_meta';
	$pmeta_tbl     = ! empty( $wpdb->postmeta ) ? $wpdb->postmeta : ( $wpdb->prefix . 'postmeta' );
	$prev_suppress = method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : false;

	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$hpos_meta} WHERE order_id = %d AND meta_key = %s",
			$order_id,
			$meta_key
		)
	);
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$pmeta_tbl} WHERE post_id = %d AND meta_key = %s",
			$order_id,
			$meta_key
		)
	);

	if ( method_exists( $wpdb, 'suppress_errors' ) ) {
		$wpdb->suppress_errors( $prev_suppress );
	}
}

/**
 * Flush WooCommerce & WordPress object caches for an order and its items.
 *
 * @param int   $order_id Order ID.
 * @param int[] $item_ids Optional list of order item IDs.
 * @return void
 */
function nexxi_kids_guard_flush_order_caches( $order_id, array $item_ids = array() ) {
	$order_id = (int) $order_id;
	if ( function_exists( 'wp_cache_delete' ) ) {
		foreach ( $item_ids as $iid ) {
			$iid = (int) $iid;
			if ( $iid > 0 ) {
				wp_cache_delete( 'item-' . $iid, 'order-items' );
				wp_cache_delete( $iid, 'order_item_meta' );
			}
		}
		if ( $order_id > 0 ) {
			wp_cache_delete( 'order-items-' . $order_id, 'orders' );
			wp_cache_delete( 'order-' . $order_id, 'orders' );
		}
	}
	if ( $order_id > 0 && function_exists( 'clean_post_cache' ) ) {
		clean_post_cache( $order_id );
	}
}

/**
 * Log a message to WooCommerce logger when available.
 *
 * @param string $level   Log level (info, warning, error).
 * @param string $message Log text.
 * @return void
 */
function nexxi_kids_guard_log( $level, $message ) {
	if ( function_exists( 'wc_get_logger' ) ) {
		$logger = wc_get_logger();
		if ( is_object( $logger ) && method_exists( $logger, 'log' ) ) {
			$logger->log( $level, (string) $message, array( 'source' => 'nexxi-order-integrity' ) );
		}
	}
}

/**
 * Detect exact 2x duplication of line items where the first half and second half both match
 * the snapshot sequence AND the first half alone balances the order total equation.
 *
 * @param array $physical   Physical DB state from `nexxi_kids_read_order_physical_db()`.
 * @param array $snap_items Expected items array (from `_nexxi_cart_items_snapshot` or source list).
 * @return array{matched:bool,keep_items:array,duplicate_items:array}
 */
function nexxi_kids_guard_detect_duplicated_line_items( array $physical, array $snap_items ) {
	$empty = array(
		'matched'         => false,
		'keep_items'      => array(),
		'duplicate_items' => array(),
	);

	$n     = count( $snap_items );
	$lines = is_array( $physical['line_items'] ?? null ) ? array_values( $physical['line_items'] ) : array();
	if ( $n < 1 || count( $lines ) !== ( 2 * $n ) ) {
		return $empty;
	}

	$first_half       = array_slice( $lines, 0, $n );
	$second_half      = array_slice( $lines, $n, $n );
	$first_half_total = 0.0;

	for ( $i = 0; $i < $n; $i++ ) {
		$s_item = $snap_items[ $i ];
		$s_pid  = (int) ( $s_item['product_id'] ?? 0 );
		$s_vid  = (int) ( $s_item['variation_id'] ?? 0 );
		$s_qty  = (int) ( $s_item['qty'] ?? 0 );
		$s_tot  = round( (float) ( $s_item['total'] ?? 0 ), 0 );

		$m1   = is_array( $first_half[ $i ]['meta'] ?? null ) ? $first_half[ $i ]['meta'] : array();
		$m2   = is_array( $second_half[ $i ]['meta'] ?? null ) ? $second_half[ $i ]['meta'] : array();
		$pid1 = (int) ( $m1['_product_id'] ?? 0 );
		$vid1 = (int) ( $m1['_variation_id'] ?? 0 );
		$qty1 = (int) ( $m1['_qty'] ?? 0 );
		$tot1 = round( (float) ( $m1['_line_total'] ?? 0 ), 0 );

		$pid2 = (int) ( $m2['_product_id'] ?? 0 );
		$vid2 = (int) ( $m2['_variation_id'] ?? 0 );
		$qty2 = (int) ( $m2['_qty'] ?? 0 );
		$tot2 = round( (float) ( $m2['_line_total'] ?? 0 ), 0 );

		if ( $pid1 !== $s_pid || $vid1 !== $s_vid || $qty1 !== $s_qty || abs( $tot1 - $s_tot ) > 1.0 ) {
			return $empty;
		}
		if ( $pid2 !== $s_pid || $vid2 !== $s_vid || $qty2 !== $s_qty || abs( $tot2 - $s_tot ) > 1.0 ) {
			return $empty;
		}

		$first_half_total += $tot1;
	}

	$header         = is_array( $physical['header'] ?? null ) ? $physical['header'] : array();
	$order_total    = (float) ( $header['total_amount'] ?? 0 );
	$total_tax      = (float) ( $header['tax_amount'] ?? 0 );
	$shipping_total = (float) ( $header['shipping_total_amount'] ?? 0 );
	$sum_fee        = 0.0;
	foreach ( (array) ( $physical['fee_items'] ?? array() ) as $fi ) {
		$sum_fee += (float) ( $fi['meta']['_line_total'] ?? 0 );
	}

	$computed_first_half = $first_half_total + $sum_fee + $shipping_total + $total_tax;
	if ( abs( $computed_first_half - $order_total ) > NEXXI_ORDER_INTEGRITY_TOLERANCE ) {
		return $empty;
	}

	return array(
		'matched'         => true,
		'keep_items'      => $first_half,
		'duplicate_items' => $second_half,
	);
}

/**
 * Remove duplicate line items from DB and restore any `_reduced_stock` previously deducted on them.
 *
 * @param array $duplicate_items List of physical DB line item entries to remove.
 * @return array{removed_item_ids:int[],stock_restored:array,errors:string[]}
 */
function nexxi_kids_guard_remove_duplicated_line_items( array $duplicate_items ) {
	global $wpdb;

	$result = array(
		'removed_item_ids' => array(),
		'stock_restored'   => array(),
		'errors'           => array(),
	);

	if ( empty( $duplicate_items ) || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return $result;
	}

	$items_tbl = $wpdb->prefix . 'woocommerce_order_items';
	$imeta_tbl = $wpdb->prefix . 'woocommerce_order_itemmeta';

	foreach ( $duplicate_items as $dup_li ) {
		$dup_iid = (int) ( $dup_li['order_item_id'] ?? 0 );
		if ( $dup_iid <= 0 ) {
			continue;
		}
		$meta    = is_array( $dup_li['meta'] ?? null ) ? $dup_li['meta'] : array();
		$reduced = (int) ( $meta['_reduced_stock'] ?? 0 );

		if ( $reduced > 0 && function_exists( 'wc_update_product_stock' ) ) {
			$vid       = (int) ( $meta['_variation_id'] ?? 0 );
			$pid       = (int) ( $meta['_product_id'] ?? 0 );
			$stock_pid = $vid > 0 ? $vid : $pid;
			if ( $stock_pid > 0 ) {
				try {
					wc_update_product_stock( $stock_pid, $reduced, 'increase' );
					$result['stock_restored'][] = array(
						'order_item_id' => $dup_iid,
						'product_id'    => $stock_pid,
						'qty'           => $reduced,
					);
				} catch ( Throwable $e ) {
					$result['errors'][] = "stock_restore_{$dup_iid}:" . $e->getMessage();
				}
			}
		}

		if ( function_exists( 'wc_delete_order_item' ) ) {
			try {
				wc_delete_order_item( $dup_iid );
			} catch ( Throwable $e ) {
				$result['errors'][] = "wc_delete_order_item_{$dup_iid}:" . $e->getMessage();
			}
		}

		// Ensure physical cleanup in both tables regardless of wc_delete_order_item availability.
		if ( method_exists( $wpdb, 'delete' ) ) {
			$wpdb->delete( $imeta_tbl, array( 'order_item_id' => $dup_iid ), array( '%d' ) );
			$wpdb->delete( $items_tbl, array( 'order_item_id' => $dup_iid ), array( '%d' ) );
		} else {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$imeta_tbl} WHERE order_item_id = %d", $dup_iid ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$items_tbl} WHERE order_item_id = %d", $dup_iid ) );
		}

		$result['removed_item_ids'][] = $dup_iid;
	}

	return $result;
}

/* ==========================================================================
 * LAYER 1: PRE-ORDER HARD VALIDATION GATE & WRITE-AHEAD SNAPSHOT
 * ========================================================================== */

/**
 * Validate cart contents before WooCommerce classic checkout creates an order.
 *
 * @param array    $data   Posted checkout data.
 * @param WP_Error $errors Checkout validation errors object.
 * @return void
 */
function nexxi_kids_guard_after_checkout_validation( $data, $errors ) {
	if ( ! is_object( $errors ) || ! method_exists( $errors, 'add' ) ) {
		return;
	}

	if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart || WC()->cart->is_empty() ) {
		$errors->add( 'nexxi_empty_cart', 'Giỏ hàng của bạn đang trống. Vui lòng chọn sản phẩm trước khi đặt hàng.' );
		return;
	}

	$cart_contents = WC()->cart->get_cart();
	if ( ! is_array( $cart_contents ) || empty( $cart_contents ) ) {
		$errors->add( 'nexxi_empty_cart', 'Giỏ hàng của bạn đang trống. Vui lòng chọn sản phẩm trước khi đặt hàng.' );
		return;
	}

	$total_qty             = 0;
	$has_invalid_qty       = false;
	$has_missing_variation = false;
	$has_invalid_variation = false;

	foreach ( $cart_contents as $cart_item ) {
		$qty = (int) ( $cart_item['quantity'] ?? 0 );
		if ( $qty <= 0 ) {
			$has_invalid_qty = true;
		} else {
			$total_qty += $qty;
		}

		$product_id   = (int) ( $cart_item['product_id'] ?? 0 );
		$variation_id = (int) ( $cart_item['variation_id'] ?? 0 );

		$parent = ( $product_id > 0 && function_exists( 'wc_get_product' ) ) ? wc_get_product( $product_id ) : null;
		if ( is_object( $parent ) && method_exists( $parent, 'is_type' ) && $parent->is_type( 'variable' ) && $variation_id <= 0 ) {
			$has_missing_variation = true;
		}

		if ( $variation_id > 0 && function_exists( 'wc_get_product' ) ) {
			$var_obj = wc_get_product( $variation_id );
			if ( ! is_object( $var_obj ) || ( method_exists( $var_obj, 'exists' ) && ! $var_obj->exists() ) ) {
				$has_invalid_variation = true;
			}
		}
	}

	if ( $has_invalid_qty ) {
		$errors->add( 'nexxi_invalid_qty', 'Số lượng sản phẩm trong giỏ hàng không hợp lệ. Vui lòng kiểm tra lại giỏ hàng.' );
	}
	if ( $has_missing_variation ) {
		$errors->add( 'nexxi_missing_variation', 'Vui lòng chọn đầy đủ Màu sắc và Kích cỡ (Size) cho sản phẩm trước khi đặt hàng.' );
	}
	if ( $has_invalid_variation ) {
		$errors->add( 'nexxi_invalid_variation', 'Phân loại sản phẩm vừa thay đổi. Vui lòng tải lại giỏ hàng và chọn lại Màu/Size.' );
	}
	if ( $total_qty <= 0 ) {
		$errors->add( 'nexxi_empty_cart', 'Giỏ hàng của bạn đang trống. Vui lòng chọn sản phẩm trước khi đặt hàng.' );
	}

	$cart_total = (float) WC()->cart->get_total( 'edit' );
	if ( $cart_total < 0.0 ) {
		$errors->add( 'nexxi_invalid_total', 'Tổng giá trị đơn hàng không hợp lệ. Vui lòng tải lại giỏ hàng và thử lại.' );
	}
}

/**
 * Hard-validate order line items immediately before `$order->save()` (Classic & Store API).
 *
 * @param object $order       WC_Order object.
 * @param mixed  $context_arg Checkout posted data or WP_REST_Request.
 * @return void
 * @throws Exception When order items are missing, incomplete, or have invalid totals.
 */
function nexxi_kids_guard_validate_order_before_save( $order, $context_arg = null ) {
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
		return;
	}

	$error_msg = 'Dữ liệu sản phẩm trong đơn hàng chưa đồng bộ hoàn tất. Vui lòng tải lại trang và đặt lại.';
	$items     = $order->get_items( 'line_item' );
	if ( ! is_array( $items ) || empty( $items ) ) {
		throw new Exception( $error_msg );
	}

	$total_qty = 0;
	foreach ( $items as $item ) {
		if ( ! is_object( $item ) ) {
			throw new Exception( $error_msg );
		}
		$qty = method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 0;
		if ( $qty <= 0 ) {
			throw new Exception( $error_msg );
		}
		$total_qty += $qty;

		$pid = method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0;
		$vid = method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;
		if ( $pid <= 0 ) {
			throw new Exception( $error_msg );
		}

		if ( function_exists( 'wc_get_product' ) ) {
			$parent = wc_get_product( $pid );
			if ( is_object( $parent ) && method_exists( $parent, 'is_type' ) && $parent->is_type( 'variable' ) && $vid <= 0 ) {
				throw new Exception( $error_msg );
			}
			if ( $vid > 0 ) {
				$var_obj = wc_get_product( $vid );
				if ( ! is_object( $var_obj ) || ( method_exists( $var_obj, 'exists' ) && ! $var_obj->exists() ) ) {
					throw new Exception( $error_msg );
				}
			}
		}
	}

	if ( $total_qty <= 0 ) {
		throw new Exception( $error_msg );
	}

	$order_total = method_exists( $order, 'get_total' ) ? (float) $order->get_total() : 0.0;
	if ( $order_total < 0.0 ) {
		throw new Exception( $error_msg );
	}
}

/**
 * Capture a write-ahead snapshot (`_nexxi_cart_items_snapshot`) onto the order before `$order->save()`.
 *
 * Runs at priority 25 (immediately after `combo-promo.php` priority 20).
 * Repairs zeroed line subtotals/totals in memory when effective product price is available,
 * stores JSON snapshot in order meta, and caches it in RAM for immediate post-save healing.
 *
 * @param object $order WC_Order object.
 * @return void
 */
function nexxi_kids_guard_capture_order_snapshot( $order ) {
	if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
		return;
	}

	$items = $order->get_items( 'line_item' );
	if ( ! is_array( $items ) || empty( $items ) ) {
		return;
	}

	$discount_total = method_exists( $order, 'get_discount_total' ) ? (float) $order->get_discount_total() : 0.0;
	$shipping_total = method_exists( $order, 'get_shipping_total' ) ? (float) $order->get_shipping_total() : 0.0;
	$snap_items     = array();
	$total_qty      = 0;

	foreach ( $items as $item ) {
		if ( ! is_object( $item ) ) {
			continue;
		}
		$pid     = method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0;
		$vid     = method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;
		$qty     = max( 1, method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 1 );
		$sub     = method_exists( $item, 'get_subtotal' ) ? (float) $item->get_subtotal() : 0.0;
		$tot     = method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0;
		$sub_tax = method_exists( $item, 'get_subtotal_tax' ) ? (float) $item->get_subtotal_tax() : 0.0;
		$tot_tax = method_exists( $item, 'get_total_tax' ) ? (float) $item->get_total_tax() : 0.0;
		$tax_cls = method_exists( $item, 'get_tax_class' ) ? (string) $item->get_tax_class() : '';
		$taxes   = method_exists( $item, 'get_taxes' ) ? $item->get_taxes() : array( 'total' => array(), 'subtotal' => array() );

		$prod = null;
		if ( function_exists( 'wc_get_product' ) ) {
			$prod = $vid > 0 ? wc_get_product( $vid ) : ( $pid > 0 ? wc_get_product( $pid ) : null );
		}

		if ( $sub <= 0.0 && is_object( $prod ) ) {
			$unit = nexxi_kids_guard_resolve_product_unit_price( $prod, $pid );
			if ( $unit > 0.0 ) {
				$sub = round( $unit * $qty, 0 );
				if ( method_exists( $item, 'set_subtotal' ) ) {
					$item->set_subtotal( $sub );
				}
				if ( $discount_total <= 0.0 && $tot <= 0.0 ) {
					$tot = $sub;
					if ( method_exists( $item, 'set_total' ) ) {
						$item->set_total( $tot );
					}
				}
			}
		} elseif ( $sub > 0.0 && $tot <= 0.0 && $discount_total <= 0.0 ) {
			$tot = $sub;
			if ( method_exists( $item, 'set_total' ) ) {
				$item->set_total( $tot );
			}
		}

		$attrs = array();
		if ( method_exists( $item, 'get_meta_data' ) ) {
			foreach ( (array) $item->get_meta_data() as $meta ) {
				$m_key = '';
				$m_val = '';
				if ( is_object( $meta ) ) {
					if ( method_exists( $meta, 'get_data' ) ) {
						$md    = $meta->get_data();
						$m_key = (string) ( $md['key'] ?? '' );
						$m_val = $md['value'] ?? '';
					} else {
						$m_key = (string) ( $meta->key ?? '' );
						$m_val = $meta->value ?? '';
					}
				} elseif ( is_array( $meta ) ) {
					$m_key = (string) ( $meta['key'] ?? '' );
					$m_val = $meta['value'] ?? '';
				}
				if ( '' !== $m_key && 0 !== strpos( $m_key, '_' ) && is_scalar( $m_val ) && '' !== trim( (string) $m_val ) ) {
					$attrs[ $m_key ] = (string) $m_val;
				}
			}
		}

		if ( is_object( $prod ) && method_exists( $prod, 'is_type' ) && $prod->is_type( 'variation' ) && method_exists( $prod, 'get_variation_attributes' ) ) {
			foreach ( (array) $prod->get_variation_attributes() as $ak => $av ) {
				$clean_key = (string) preg_replace( '/^attribute_/', '', (string) $ak );
				if ( '' !== $clean_key && is_scalar( $av ) && '' !== trim( (string) $av ) && ! isset( $attrs[ $clean_key ] ) ) {
					$attrs[ $clean_key ] = (string) $av;
				}
			}
		}

		$name = method_exists( $item, 'get_name' ) ? (string) $item->get_name() : '';
		if ( '' === $name && is_object( $prod ) && method_exists( $prod, 'get_name' ) ) {
			$name = (string) $prod->get_name();
		}
		$sku = ( is_object( $prod ) && method_exists( $prod, 'get_sku' ) ) ? (string) $prod->get_sku() : '';

		$total_qty   += $qty;
		$snap_items[] = array(
			'name'         => $name,
			'product_id'   => $pid,
			'variation_id' => $vid,
			'sku'          => $sku,
			'qty'          => $qty,
			'tax_class'    => $tax_cls,
			'subtotal'     => round( $sub, 0 ),
			'subtotal_tax' => round( $sub_tax, 0 ),
			'total'        => round( $tot, 0 ),
			'total_tax'    => round( $tot_tax, 0 ),
			'taxes'        => is_array( $taxes ) ? $taxes : array( 'total' => array(), 'subtotal' => array() ),
			'attributes'   => $attrs,
		);
	}

	$fee_sum = 0.0;
	foreach ( (array) $order->get_items( 'fee' ) as $fee_item ) {
		if ( is_object( $fee_item ) && method_exists( $fee_item, 'get_total' ) ) {
			$fee_sum += (float) $fee_item->get_total();
		}
	}

	$snapshot = array(
		'v'              => 1,
		'captured_at'    => time(),
		'order_total'    => round( method_exists( $order, 'get_total' ) ? (float) $order->get_total() : 0.0, 0 ),
		'discount_total' => round( $discount_total, 0 ),
		'shipping_total' => round( $shipping_total, 0 ),
		'fee_total'      => round( $fee_sum, 0 ),
		'total_qty'      => $total_qty,
		'items'          => $snap_items,
	);

	$json = function_exists( 'wp_json_encode' )
		? wp_json_encode( $snapshot, JSON_UNESCAPED_UNICODE )
		: json_encode( $snapshot, JSON_UNESCAPED_UNICODE );

	if ( is_string( $json ) && '' !== $json && method_exists( $order, 'update_meta_data' ) ) {
		$order->update_meta_data( '_nexxi_cart_items_snapshot', $json );
	}

	if ( ! isset( $GLOBALS['nexxi_runtime_order_snapshots'] ) || ! is_array( $GLOBALS['nexxi_runtime_order_snapshots'] ) ) {
		$GLOBALS['nexxi_runtime_order_snapshots'] = array();
	}
	$GLOBALS['nexxi_runtime_order_snapshots'][ spl_object_id( $order ) ] = $snapshot;

	if ( method_exists( $order, 'get_id' ) ) {
		$oid = (int) $order->get_id();
		if ( $oid > 0 ) {
			if ( ! isset( $GLOBALS['nexxi_runtime_order_snapshots_by_id'] ) || ! is_array( $GLOBALS['nexxi_runtime_order_snapshots_by_id'] ) ) {
				$GLOBALS['nexxi_runtime_order_snapshots_by_id'] = array();
			}
			$GLOBALS['nexxi_runtime_order_snapshots_by_id'][ $oid ] = $snapshot;
		}
	}
}

/* ==========================================================================
 * LAYER 2: DIRECT $wpdb PHYSICAL INSPECTOR & SELF-HEALING ENGINE
 * ========================================================================== */

/**
 * Read an order's physical state directly from WooCommerce HPOS tables (fallback to posts/postmeta)
 * along with all rows from `woocommerce_order_items` and `woocommerce_order_itemmeta`.
 *
 * Important HPOS note: `{$wpdb->prefix}wc_orders.tax_amount` is ALREADY total tax
 * (`cart_tax + shipping_tax`); do not add `shipping_tax_amount` a second time.
 *
 * @param int $order_id Order ID.
 * @return array|null Structured physical DB snapshot or null if order does not exist.
 */
function nexxi_kids_read_order_physical_db( $order_id ) {
	global $wpdb;

	$order_id = (int) $order_id;
	if ( $order_id <= 0 || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return null;
	}

	$orders_tbl = $wpdb->prefix . 'wc_orders';
	$op_tbl     = $wpdb->prefix . 'wc_order_operational_data';
	$items_tbl  = $wpdb->prefix . 'woocommerce_order_items';
	$imeta_tbl  = $wpdb->prefix . 'woocommerce_order_itemmeta';
	$posts_tbl  = ! empty( $wpdb->posts ) ? $wpdb->posts : ( $wpdb->prefix . 'posts' );
	$pmeta_tbl  = ! empty( $wpdb->postmeta ) ? $wpdb->postmeta : ( $wpdb->prefix . 'postmeta' );

	$source        = '';
	$header        = null;
	$prev_suppress = method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : false;

	$hpos_row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT id, status, type, total_amount, tax_amount FROM {$orders_tbl} WHERE id = %d LIMIT 1",
			$order_id
		),
		ARRAY_A
	);

	if ( is_array( $hpos_row ) && ! empty( $hpos_row['id'] ) ) {
		$op_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT discount_total_amount, shipping_total_amount, shipping_tax_amount FROM {$op_tbl} WHERE order_id = %d LIMIT 1",
				$order_id
			),
			ARRAY_A
		);
		$source = 'hpos';
		$header = array(
			'id'                    => (int) $hpos_row['id'],
			'status'                => (string) ( $hpos_row['status'] ?? '' ),
			'type'                  => (string) ( $hpos_row['type'] ?? 'shop_order' ),
			'total_amount'          => (float) ( $hpos_row['total_amount'] ?? 0 ),
			'tax_amount'            => (float) ( $hpos_row['tax_amount'] ?? 0 ),
			'discount_total_amount' => (float) ( is_array( $op_row ) ? ( $op_row['discount_total_amount'] ?? 0 ) : 0 ),
			'shipping_total_amount' => (float) ( is_array( $op_row ) ? ( $op_row['shipping_total_amount'] ?? 0 ) : 0 ),
			'shipping_tax_amount'   => (float) ( is_array( $op_row ) ? ( $op_row['shipping_tax_amount'] ?? 0 ) : 0 ),
		);
	} else {
		$post_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT ID, post_status, post_type FROM {$posts_tbl} WHERE ID = %d LIMIT 1",
				$order_id
			),
			ARRAY_A
		);
		if ( is_array( $post_row ) && ! empty( $post_row['ID'] ) ) {
			$meta_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT meta_key, meta_value FROM {$pmeta_tbl} WHERE post_id = %d AND meta_key IN ('_order_total','_order_tax','_order_shipping_tax','_cart_discount','_order_shipping')",
					$order_id
				),
				ARRAY_A
			);
			$pm = array();
			foreach ( (array) $meta_rows as $mr ) {
				if ( isset( $mr['meta_key'] ) ) {
					$pm[ (string) $mr['meta_key'] ] = $mr['meta_value'] ?? '';
				}
			}
			$source = 'posts';
			$header = array(
				'id'                    => (int) $post_row['ID'],
				'status'                => (string) ( $post_row['post_status'] ?? '' ),
				'type'                  => (string) ( $post_row['post_type'] ?? 'shop_order' ),
				'total_amount'          => (float) ( $pm['_order_total'] ?? 0 ),
				'tax_amount'            => (float) ( $pm['_order_tax'] ?? 0 ) + (float) ( $pm['_order_shipping_tax'] ?? 0 ),
				'discount_total_amount' => (float) ( $pm['_cart_discount'] ?? 0 ),
				'shipping_total_amount' => (float) ( $pm['_order_shipping'] ?? 0 ),
				'shipping_tax_amount'   => (float) ( $pm['_order_shipping_tax'] ?? 0 ),
			);
		}
	}

	if ( method_exists( $wpdb, 'suppress_errors' ) ) {
		$wpdb->suppress_errors( $prev_suppress );
	}

	if ( null === $header ) {
		return null;
	}

	$raw_items = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT order_item_id, order_item_name, order_item_type FROM {$items_tbl} WHERE order_id = %d ORDER BY order_item_id ASC",
			$order_id
		),
		ARRAY_A
	);
	$raw_items = is_array( $raw_items ) ? $raw_items : array();

	$item_ids = array();
	foreach ( $raw_items as $ri ) {
		$iid = (int) ( $ri['order_item_id'] ?? 0 );
		if ( $iid > 0 ) {
			$item_ids[] = $iid;
		}
	}

	$meta_by_item = array();
	if ( ! empty( $item_ids ) ) {
		$ids_sql  = implode( ',', array_map( 'intval', $item_ids ) );
		$raw_meta = $wpdb->get_results(
			"SELECT order_item_id, meta_key, meta_value FROM {$imeta_tbl} WHERE order_item_id IN ({$ids_sql}) ORDER BY meta_id ASC",
			ARRAY_A
		);
		foreach ( (array) $raw_meta as $rm ) {
			$iid  = (int) ( $rm['order_item_id'] ?? 0 );
			$mkey = (string) ( $rm['meta_key'] ?? '' );
			if ( $iid > 0 && '' !== $mkey ) {
				$meta_by_item[ $iid ][ $mkey ] = (string) ( $rm['meta_value'] ?? '' );
			}
		}
	}

	$items_all      = array();
	$line_items     = array();
	$fee_items      = array();
	$shipping_items = array();
	$coupon_items   = array();

	foreach ( $raw_items as $ri ) {
		$iid   = (int) ( $ri['order_item_id'] ?? 0 );
		$itype = (string) ( $ri['order_item_type'] ?? '' );
		$entry = array(
			'order_item_id'   => $iid,
			'order_item_name' => (string) ( $ri['order_item_name'] ?? '' ),
			'order_item_type' => $itype,
			'meta'            => $meta_by_item[ $iid ] ?? array(),
		);
		$items_all[] = $entry;
		if ( 'line_item' === $itype ) {
			$line_items[] = $entry;
		} elseif ( 'fee' === $itype ) {
			$fee_items[] = $entry;
		} elseif ( 'shipping' === $itype ) {
			$shipping_items[] = $entry;
		} elseif ( 'coupon' === $itype ) {
			$coupon_items[] = $entry;
		}
	}

	return array(
		'order_id'       => $order_id,
		'source'         => $source,
		'header'         => $header,
		'items'          => $items_all,
		'line_items'     => $line_items,
		'fee_items'      => $fee_items,
		'shipping_items' => $shipping_items,
		'coupon_items'   => $coupon_items,
	);
}

/**
 * Verify all 4 physical database invariants for a WooCommerce order.
 *
 * Invariants checked:
 *  (A) At least 1 `line_item` row exists.
 *  (B) Each `line_item` has `_product_id > 0`, `_qty > 0`, `_line_subtotal` & `_line_total` present,
 *      `_variation_id > 0` when parent product is `variable`, and `abs(_line_total - _line_subtotal) <= 10`
 *      whenever `discount_total <= 0` and `_line_subtotal > 0`.
 *  (C) Sum of `_qty` across all `line_item` rows > 0.
 *  (D) Balance equation holds within 10 VND tolerance:
 *      `abs( (sum_line_total + sum_fee_total + shipping_total + total_tax) - order_total ) <= 10`.
 *
 * @param int $order_id Order ID.
 * @return array{ok:bool,skipped:bool,reasons:string[],summary:array,physical:array|null}
 */
function nexxi_kids_check_order_db_invariants( $order_id ) {
	$order_id = (int) $order_id;
	$physical = nexxi_kids_read_order_physical_db( $order_id );

	if ( ! is_array( $physical ) || empty( $physical['header'] ) ) {
		return array(
			'ok'       => true,
			'skipped'  => true,
			'reasons'  => array( 'order_not_found' ),
			'summary'  => array( 'order_id' => $order_id ),
			'physical' => null,
		);
	}

	$header      = $physical['header'];
	$type        = strtolower( (string) ( $header['type'] ?? '' ) );
	$raw_status  = strtolower( (string) ( $header['status'] ?? '' ) );
	$norm_status = 0 === strpos( $raw_status, 'wc-' ) ? substr( $raw_status, 3 ) : $raw_status;

	if ( 'shop_order_refund' === $type || in_array( $norm_status, array( 'trash', 'auto-draft', 'checkout-draft' ), true ) ) {
		return array(
			'ok'       => true,
			'skipped'  => true,
			'reasons'  => array( 'skipped:' . $type . ':' . $norm_status ),
			'summary'  => array(
				'order_id' => $order_id,
				'status'   => $raw_status,
				'type'     => $type,
			),
			'physical' => $physical,
		);
	}

	$reasons        = array();
	$line_items     = $physical['line_items'];
	$fee_items      = $physical['fee_items'];
	$order_total    = (float) $header['total_amount'];
	$total_tax      = (float) $header['tax_amount'];
	$discount_total = (float) $header['discount_total_amount'];
	$shipping_total = (float) $header['shipping_total_amount'];

	$sum_fee_total = 0.0;
	foreach ( $fee_items as $fi ) {
		$sum_fee_total += (float) ( $fi['meta']['_line_total'] ?? 0 );
	}

	// (A) At least 1 line_item.
	if ( empty( $line_items ) ) {
		$reasons[] = 'no_line_items';
	}

	$sum_qty           = 0;
	$sum_line_subtotal = 0.0;
	$sum_line_total    = 0.0;

	// (B) Per-line invariants.
	foreach ( $line_items as $li ) {
		$iid     = (int) $li['order_item_id'];
		$meta    = is_array( $li['meta'] ) ? $li['meta'] : array();
		$pid     = (int) ( $meta['_product_id'] ?? 0 );
		$vid     = (int) ( $meta['_variation_id'] ?? 0 );
		$qty     = (int) ( $meta['_qty'] ?? 0 );
		$has_sub = array_key_exists( '_line_subtotal', $meta ) && '' !== trim( (string) $meta['_line_subtotal'] );
		$has_tot = array_key_exists( '_line_total', $meta ) && '' !== trim( (string) $meta['_line_total'] );
		$sub     = $has_sub ? (float) $meta['_line_subtotal'] : 0.0;
		$tot     = $has_tot ? (float) $meta['_line_total'] : 0.0;

		if ( $pid <= 0 ) {
			$reasons[] = "item_{$iid}_missing_product_id";
		}
		if ( $qty <= 0 ) {
			$reasons[] = "item_{$iid}_invalid_qty";
		}
		if ( ! $has_sub ) {
			$reasons[] = "item_{$iid}_missing_line_subtotal";
		}
		if ( ! $has_tot ) {
			$reasons[] = "item_{$iid}_missing_line_total";
		}

		if ( $pid > 0 && function_exists( 'wc_get_product' ) ) {
			$parent_prod = wc_get_product( $pid );
			if ( is_object( $parent_prod ) && method_exists( $parent_prod, 'is_type' ) && $parent_prod->is_type( 'variable' ) && $vid <= 0 ) {
				$reasons[] = "item_{$iid}_missing_variation_id";
			}
		}

		if ( $discount_total <= 0.0 && $sub > 0.0 && abs( $tot - $sub ) > NEXXI_ORDER_INTEGRITY_TOLERANCE ) {
			$reasons[] = "item_{$iid}_line_total_mismatch_without_discount";
		}

		$sum_qty           += max( 0, $qty );
		$sum_line_subtotal += $sub;
		$sum_line_total    += $tot;
	}

	// (C) Total quantity > 0.
	if ( $sum_qty <= 0 ) {
		$reasons[] = 'total_qty_zero';
	}

	// (D) Balance equation (valid for regular orders, negative-fee combo orders, and coupon orders).
	$computed_total = $sum_line_total + $sum_fee_total + $shipping_total + $total_tax;
	$total_diff     = abs( $computed_total - $order_total );
	if ( $total_diff > NEXXI_ORDER_INTEGRITY_TOLERANCE ) {
		$reasons[] = sprintf(
			'order_total_equation_mismatch(computed=%.0f,expected=%.0f,diff=%.0f)',
			$computed_total,
			$order_total,
			$total_diff
		);
	}

	return array(
		'ok'       => empty( $reasons ),
		'skipped'  => false,
		'reasons'  => $reasons,
		'summary'  => array(
			'order_id'          => $order_id,
			'source'            => $physical['source'],
			'status'            => $raw_status,
			'type'              => $type,
			'line_item_count'   => count( $line_items ),
			'sum_qty'           => $sum_qty,
			'sum_line_subtotal' => round( $sum_line_subtotal, 0 ),
			'sum_line_total'    => round( $sum_line_total, 0 ),
			'sum_fee_total'     => round( $sum_fee_total, 0 ),
			'shipping_total'    => round( $shipping_total, 0 ),
			'total_tax'         => round( $total_tax, 0 ),
			'discount_total'    => round( $discount_total, 0 ),
			'order_total'       => round( $order_total, 0 ),
			'computed_total'    => round( $computed_total, 0 ),
			'total_diff'        => round( $total_diff, 0 ),
		),
		'physical' => $physical,
	);
}

/**
 * Serialize WooCommerce line tax data safely.
 *
 * @param mixed  $taxes    Taxes array or serialized string.
 * @param string $existing Existing DB `_line_tax_data` string if present.
 * @return string
 */
function nexxi_kids_guard_serialize_tax_data( $taxes, $existing = '' ) {
	if ( is_string( $existing ) && '' !== trim( $existing ) ) {
		return $existing;
	}
	if ( is_string( $taxes ) && '' !== trim( $taxes ) ) {
		return $taxes;
	}
	if ( is_array( $taxes ) && isset( $taxes['total'], $taxes['subtotal'] ) ) {
		return function_exists( 'maybe_serialize' ) ? (string) maybe_serialize( $taxes ) : serialize( $taxes );
	}
	return NEXXI_ORDER_DEFAULT_TAX_DATA;
}

/**
 * Write all 9 canonical WooCommerce line item meta keys directly to `woocommerce_order_itemmeta`.
 *
 * @param int   $order_item_id Order item ID.
 * @param array $fields        Associative array with product_id, variation_id, qty, tax_class,
 *                             subtotal, subtotal_tax, total, total_tax, tax_data.
 * @param array $existing_meta Existing DB meta for the item.
 * @return bool True if every canonical meta key verified persisted.
 */
function nexxi_kids_guard_write_canonical_line_item_meta( $order_item_id, array $fields, array $existing_meta = array() ) {
	$tax_data = nexxi_kids_guard_serialize_tax_data(
		$fields['taxes'] ?? ( $fields['tax_data'] ?? null ),
		(string) ( $existing_meta['_line_tax_data'] ?? '' )
	);

	$canonical = array(
		'_product_id'        => (string) max( 0, (int) ( $fields['product_id'] ?? 0 ) ),
		'_variation_id'      => (string) max( 0, (int) ( $fields['variation_id'] ?? 0 ) ),
		'_qty'               => (string) max( 1, (int) ( $fields['qty'] ?? 1 ) ),
		'_tax_class'         => (string) ( $fields['tax_class'] ?? ( $existing_meta['_tax_class'] ?? '' ) ),
		'_line_subtotal'     => (string) round( (float) ( $fields['subtotal'] ?? 0 ), 0 ),
		'_line_subtotal_tax' => (string) round( (float) ( $fields['subtotal_tax'] ?? ( $existing_meta['_line_subtotal_tax'] ?? 0 ) ), 0 ),
		'_line_total'        => (string) round( (float) ( $fields['total'] ?? 0 ), 0 ),
		'_line_tax'          => (string) round( (float) ( $fields['total_tax'] ?? ( $existing_meta['_line_tax'] ?? 0 ) ), 0 ),
		'_line_tax_data'     => $tax_data,
	);

	$all_ok = true;
	foreach ( $canonical as $mk => $mv ) {
		if ( ! nexxi_kids_upsert_order_itemmeta_direct( $order_item_id, $mk, $mv ) ) {
			$all_ok = false;
		}
	}

	if ( ! empty( $fields['attributes'] ) && is_array( $fields['attributes'] ) ) {
		foreach ( $fields['attributes'] as $ak => $av ) {
			$ak = (string) $ak;
			if ( '' !== $ak && 0 !== strpos( $ak, '_' ) && is_scalar( $av ) && '' !== trim( (string) $av ) ) {
				if ( ! array_key_exists( $ak, $existing_meta ) || '' === trim( (string) $existing_meta[ $ak ] ) ) {
					nexxi_kids_upsert_order_itemmeta_direct( $order_item_id, $ak, (string) $av );
				}
			}
		}
	}

	return $all_ok;
}

/**
 * Reconstruct or heal DB line items from a trusted structured items array (RAM snapshot, HPOS snapshot, or live order items).
 *
 * Includes two hard safety guards:
 *  1. Never inserts or modifies items while `$order_id` is still in-flight inside `$order->save()`.
 *  2. Automatically detects and removes exact 2x duplicated trailing halves (restoring `_reduced_stock`).
 *
 * @param int   $order_id     Order ID.
 * @param array $source_items Normalized item rows (`name`, `product_id`, `variation_id`, `qty`, `subtotal`, `total`, ...).
 * @param array $physical     Physical DB state from `nexxi_kids_read_order_physical_db()`.
 * @return int[] Touched order_item_ids.
 */
function nexxi_kids_guard_apply_items_to_db( $order_id, array $source_items, array $physical ) {
	global $wpdb;

	$order_id = (int) $order_id;
	if ( $order_id <= 0 || empty( $source_items ) || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return array();
	}

	// Hard lock: never write or insert line items while WooCommerce is still mid-save.
	if ( nexxi_kids_is_order_currently_saving( $order_id ) ) {
		return array();
	}

	// Auto-deduplicate if exact 2x duplication occurred (first half == second half == source_items).
	$dup_check = nexxi_kids_guard_detect_duplicated_line_items( $physical, $source_items );
	if ( ! empty( $dup_check['matched'] ) ) {
		$rm       = nexxi_kids_guard_remove_duplicated_line_items( $dup_check['duplicate_items'] );
		$all_iids = array_map(
			static function ( $li ) {
				return (int) ( $li['order_item_id'] ?? 0 );
			},
			$physical['line_items']
		);
		return array_values( array_unique( array_filter( array_merge( $all_iids, $rm['removed_item_ids'] ) ) ) );
	}

	$items_tbl      = $wpdb->prefix . 'woocommerce_order_items';
	$existing_lines = $physical['line_items'];
	$used_indices   = array();
	$touched_ids    = array();

	foreach ( $source_items as $idx => $s_item ) {
		$s_pid = (int) ( $s_item['product_id'] ?? 0 );
		$s_vid = (int) ( $s_item['variation_id'] ?? 0 );
		$s_qty = max( 1, (int) ( $s_item['qty'] ?? 1 ) );
		if ( $s_pid <= 0 ) {
			continue;
		}

		$matched_idx = null;
		$s_iid       = (int) ( $s_item['order_item_id'] ?? 0 );
		if ( $s_iid > 0 ) {
			foreach ( $existing_lines as $e_idx => $el ) {
				if ( ! isset( $used_indices[ $e_idx ] ) && (int) $el['order_item_id'] === $s_iid ) {
					$matched_idx = $e_idx;
					break;
				}
			}
		}
		if ( null === $matched_idx ) {
			foreach ( $existing_lines as $e_idx => $el ) {
				if ( isset( $used_indices[ $e_idx ] ) ) {
					continue;
				}
				$em = $el['meta'];
				if ( (int) ( $em['_product_id'] ?? 0 ) === $s_pid && (int) ( $em['_variation_id'] ?? 0 ) === $s_vid ) {
					$matched_idx = $e_idx;
					break;
				}
			}
		}
		if ( null === $matched_idx ) {
			foreach ( $existing_lines as $e_idx => $el ) {
				if ( isset( $used_indices[ $e_idx ] ) ) {
					continue;
				}
				$em = $el['meta'];
				if ( (int) ( $em['_product_id'] ?? 0 ) === $s_pid ) {
					$matched_idx = $e_idx;
					break;
				}
			}
		}
		if ( null === $matched_idx && isset( $existing_lines[ $idx ] ) && ! isset( $used_indices[ $idx ] ) ) {
			$matched_idx = $idx;
		}

		$target_iid    = 0;
		$existing_meta = array();
		if ( null !== $matched_idx ) {
			$used_indices[ $matched_idx ] = true;
			$target_iid                   = (int) $existing_lines[ $matched_idx ]['order_item_id'];
			$existing_meta                = is_array( $existing_lines[ $matched_idx ]['meta'] ) ? $existing_lines[ $matched_idx ]['meta'] : array();
		} else {
			$item_name = trim( (string) ( $s_item['name'] ?? '' ) );
			if ( '' === $item_name ) {
				$item_name = 'Sản phẩm #' . $s_pid;
			}
			$inserted = $wpdb->insert(
				$items_tbl,
				array(
					'order_item_name' => $item_name,
					'order_item_type' => 'line_item',
					'order_id'        => $order_id,
				),
				array( '%s', '%s', '%d' )
			);
			if ( false !== $inserted && (int) $wpdb->insert_id > 0 ) {
				$target_iid = (int) $wpdb->insert_id;
			}
		}

		if ( $target_iid <= 0 ) {
			continue;
		}

		if ( $s_vid <= 0 ) {
			$merged_meta = array_merge( $existing_meta, is_array( $s_item['attributes'] ?? null ) ? $s_item['attributes'] : array() );
			$resolved    = nexxi_kids_resolve_variation_by_item_meta( $s_pid, $merged_meta );
			if ( $resolved > 0 ) {
				$s_vid = $resolved;
			}
		}

		$s_item['product_id']   = $s_pid;
		$s_item['variation_id'] = $s_vid;
		$s_item['qty']          = $s_qty;

		nexxi_kids_guard_write_canonical_line_item_meta( $target_iid, $s_item, $existing_meta );
		$touched_ids[] = $target_iid;
	}

	return $touched_ids;
}

/**
 * Extract healthy in-memory line items from a live `WC_Order` object (Tier 3 recovery source).
 *
 * @param object|null $order_obj WC_Order object.
 * @return array
 */
function nexxi_kids_guard_extract_live_order_items( $order_obj ) {
	if ( ! is_object( $order_obj ) || ! method_exists( $order_obj, 'get_items' ) ) {
		return array();
	}

	$out = array();
	foreach ( (array) $order_obj->get_items( 'line_item' ) as $item ) {
		if ( ! is_object( $item ) ) {
			continue;
		}
		$pid = method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0;
		$vid = method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;
		$qty = method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 0;
		$sub = method_exists( $item, 'get_subtotal' ) ? (float) $item->get_subtotal() : 0.0;
		$tot = method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0;

		if ( $pid <= 0 || $qty <= 0 || ( $tot <= 0.0 && $sub <= 0.0 ) ) {
			continue;
		}

		$attrs = array();
		if ( method_exists( $item, 'get_meta_data' ) ) {
			foreach ( (array) $item->get_meta_data() as $meta ) {
				$mk = is_object( $meta ) ? (string) ( $meta->key ?? '' ) : (string) ( $meta['key'] ?? '' );
				$mv = is_object( $meta ) ? ( $meta->value ?? '' ) : ( $meta['value'] ?? '' );
				if ( '' !== $mk && 0 !== strpos( $mk, '_' ) && is_scalar( $mv ) && '' !== trim( (string) $mv ) ) {
					$attrs[ $mk ] = (string) $mv;
				}
			}
		}

		$out[] = array(
			'order_item_id' => method_exists( $item, 'get_id' ) ? (int) $item->get_id() : 0,
			'name'          => method_exists( $item, 'get_name' ) ? (string) $item->get_name() : '',
			'product_id'    => $pid,
			'variation_id'  => $vid,
			'qty'           => $qty,
			'tax_class'     => method_exists( $item, 'get_tax_class' ) ? (string) $item->get_tax_class() : '',
			'subtotal'      => round( $sub, 0 ),
			'subtotal_tax'  => round( method_exists( $item, 'get_subtotal_tax' ) ? (float) $item->get_subtotal_tax() : 0.0, 0 ),
			'total'         => round( $tot, 0 ),
			'total_tax'     => round( method_exists( $item, 'get_total_tax' ) ? (float) $item->get_total_tax() : 0.0, 0 ),
			'taxes'         => method_exists( $item, 'get_taxes' ) ? $item->get_taxes() : array( 'total' => array(), 'subtotal' => array() ),
			'attributes'    => $attrs,
		);
	}

	return $out;
}

/**
 * Tier 4 Deterministic Attribute + Math Resolver.
 *
 * Heals missing `_variation_id` via exact attribute matching, repairs `#15235`-pattern zeroed
 * `_line_total` when `discount_total <= 0`, and repairs `#15161`-pattern single corrupted line
 * when exact unit price divides the missing balance cleanly (`< 0.001` remainder).
 *
 * @param int   $order_id Order ID.
 * @param array $physical Physical DB state.
 * @return int[] Touched order_item_ids.
 */
function nexxi_kids_guard_deterministic_heal( $order_id, array $physical ) {
	$header         = $physical['header'];
	$line_items     = $physical['line_items'];
	$fee_items      = $physical['fee_items'];
	$order_total    = (float) $header['total_amount'];
	$total_tax      = (float) $header['tax_amount'];
	$discount_total = (float) $header['discount_total_amount'];
	$shipping_total = (float) $header['shipping_total_amount'];

	if ( empty( $line_items ) ) {
		return array();
	}

	$sum_fee_total = 0.0;
	foreach ( $fee_items as $fi ) {
		$sum_fee_total += (float) ( $fi['meta']['_line_total'] ?? 0 );
	}

	$touched_ids = array();

	// Step 4a: Resolve missing `_variation_id` on variable products from item attribute meta.
	foreach ( $line_items as $idx => $li ) {
		$iid  = (int) $li['order_item_id'];
		$meta = $li['meta'];
		$pid  = (int) ( $meta['_product_id'] ?? 0 );
		$vid  = (int) ( $meta['_variation_id'] ?? 0 );

		if ( $pid > 0 && $vid <= 0 && function_exists( 'wc_get_product' ) ) {
			$parent = wc_get_product( $pid );
			if ( is_object( $parent ) && method_exists( $parent, 'is_type' ) && $parent->is_type( 'variable' ) ) {
				$resolved_vid = nexxi_kids_resolve_variation_by_item_meta( $pid, $meta );
				if ( $resolved_vid > 0 ) {
					if ( nexxi_kids_upsert_order_itemmeta_direct( $iid, '_variation_id', (string) $resolved_vid ) ) {
						$line_items[ $idx ]['meta']['_variation_id'] = (string) $resolved_vid;
						$touched_ids[]                               = $iid;
					}
				}
			}
		}
	}

	// Step 4b (#15235 pattern): discount_total <= 0, _line_subtotal > 0, _line_total <= 0.
	if ( $discount_total <= 0.0 ) {
		$zero_total_indices = array();
		$sim_sum_line_total = 0.0;
		foreach ( $line_items as $idx => $li ) {
			$meta = $li['meta'];
			$sub  = (float) ( $meta['_line_subtotal'] ?? 0 );
			$tot  = (float) ( $meta['_line_total'] ?? 0 );
			if ( $sub > 0.0 && $tot <= 0.0 ) {
				$zero_total_indices[] = $idx;
				$sim_sum_line_total  += $sub;
			} else {
				$sim_sum_line_total += $tot;
			}
		}

		if ( ! empty( $zero_total_indices ) ) {
			$sim_order_total = $sim_sum_line_total + $sum_fee_total + $shipping_total + $total_tax;
			if ( abs( $sim_order_total - $order_total ) <= NEXXI_ORDER_INTEGRITY_TOLERANCE ) {
				foreach ( $zero_total_indices as $z_idx ) {
					$li   = $line_items[ $z_idx ];
					$iid  = (int) $li['order_item_id'];
					$meta = $li['meta'];
					$sub  = round( (float) ( $meta['_line_subtotal'] ?? 0 ), 0 );

					nexxi_kids_upsert_order_itemmeta_direct( $iid, '_line_total', (string) $sub );
					if ( ! array_key_exists( '_line_tax', $meta ) ) {
						nexxi_kids_upsert_order_itemmeta_direct( $iid, '_line_tax', '0' );
					}
					if ( ! array_key_exists( '_line_subtotal_tax', $meta ) ) {
						nexxi_kids_upsert_order_itemmeta_direct( $iid, '_line_subtotal_tax', '0' );
					}
					if ( ! array_key_exists( '_tax_class', $meta ) ) {
						nexxi_kids_upsert_order_itemmeta_direct( $iid, '_tax_class', '' );
					}
					if ( ! array_key_exists( '_line_tax_data', $meta ) || '' === trim( (string) $meta['_line_tax_data'] ) ) {
						nexxi_kids_upsert_order_itemmeta_direct( $iid, '_line_tax_data', NEXXI_ORDER_DEFAULT_TAX_DATA );
					}

					$line_items[ $z_idx ]['meta']['_line_total'] = (string) $sub;
					$touched_ids[]                               = $iid;
				}
			}
		}
	}

	// Step 4c (#15161 pattern): exactly 1 line has _qty <= 0 or _line_total <= 0; solve qty from unit price.
	$broken_indices          = array();
	$sum_other_healthy_lines = 0.0;
	foreach ( $line_items as $idx => $li ) {
		$meta    = $li['meta'];
		$qty     = (int) ( $meta['_qty'] ?? 0 );
		$has_sub = array_key_exists( '_line_subtotal', $meta ) && '' !== trim( (string) $meta['_line_subtotal'] );
		$has_tot = array_key_exists( '_line_total', $meta ) && '' !== trim( (string) $meta['_line_total'] );
		$tot     = $has_tot ? (float) $meta['_line_total'] : 0.0;

		if ( $qty <= 0 || $tot <= 0.0 || ! $has_sub || ! $has_tot ) {
			$broken_indices[] = $idx;
		} else {
			$sum_other_healthy_lines += $tot;
		}
	}

	if ( 1 === count( $broken_indices ) ) {
		$b_idx = $broken_indices[0];
		$li    = $line_items[ $b_idx ];
		$iid   = (int) $li['order_item_id'];
		$meta  = $li['meta'];
		$pid   = (int) ( $meta['_product_id'] ?? 0 );
		$vid   = (int) ( $meta['_variation_id'] ?? 0 );

		$prod = null;
		if ( function_exists( 'wc_get_product' ) ) {
			$prod = $vid > 0 ? wc_get_product( $vid ) : ( $pid > 0 ? wc_get_product( $pid ) : null );
		}

		$unit = is_object( $prod ) ? nexxi_kids_guard_resolve_product_unit_price( $prod, $pid ) : 0.0;
		if ( $unit > 0.0 ) {
			$missing_line = $order_total - ( $sum_other_healthy_lines + $sum_fee_total + $shipping_total + $total_tax );
			if ( $missing_line > 0.0 ) {
				$ratio      = $missing_line / $unit;
				$solved_qty = (int) round( $ratio );
				if ( $solved_qty >= 1 && abs( $ratio - $solved_qty ) < 0.001 ) {
					$solved_amount = round( $missing_line, 0 );
					nexxi_kids_guard_write_canonical_line_item_meta(
						$iid,
						array(
							'product_id'   => $pid,
							'variation_id' => $vid,
							'qty'          => $solved_qty,
							'tax_class'    => (string) ( $meta['_tax_class'] ?? '' ),
							'subtotal'     => $solved_amount,
							'subtotal_tax' => (float) ( $meta['_line_subtotal_tax'] ?? 0 ),
							'total'        => $solved_amount,
							'total_tax'    => (float) ( $meta['_line_tax'] ?? 0 ),
							'tax_data'     => (string) ( $meta['_line_tax_data'] ?? '' ),
						),
						$meta
					);
					$touched_ids[] = $iid;
				}
			}
		}
	}

	return array_values( array_unique( array_map( 'intval', $touched_ids ) ) );
}

/**
 * Synchronize an in-memory `WC_Order` object's line items from verified physical DB rows
 * without calling `$order->save()`.
 *
 * @param object|null $order_obj WC_Order instance.
 * @param array|null  $physical  Physical DB snapshot.
 * @return void
 */
function nexxi_kids_guard_sync_order_object_from_physical( $order_obj, $physical ) {
	if ( ! is_object( $order_obj ) || ! method_exists( $order_obj, 'get_items' ) || ! is_array( $physical ) || empty( $physical['line_items'] ) ) {
		return;
	}

	$db_by_id = array();
	foreach ( $physical['line_items'] as $li ) {
		$db_by_id[ (int) $li['order_item_id'] ] = $li;
	}

	foreach ( (array) $order_obj->get_items( 'line_item' ) as $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_id' ) ) {
			continue;
		}
		$iid = (int) $item->get_id();
		if ( ! isset( $db_by_id[ $iid ] ) ) {
			continue;
		}
		$meta = $db_by_id[ $iid ]['meta'];
		if ( method_exists( $item, 'set_product_id' ) && isset( $meta['_product_id'] ) ) {
			$item->set_product_id( (int) $meta['_product_id'] );
		}
		if ( method_exists( $item, 'set_variation_id' ) && isset( $meta['_variation_id'] ) ) {
			$item->set_variation_id( (int) $meta['_variation_id'] );
		}
		if ( method_exists( $item, 'set_quantity' ) && isset( $meta['_qty'] ) ) {
			$item->set_quantity( (int) $meta['_qty'] );
		}
		if ( method_exists( $item, 'set_subtotal' ) && isset( $meta['_line_subtotal'] ) ) {
			$item->set_subtotal( (float) $meta['_line_subtotal'] );
		}
		if ( method_exists( $item, 'set_total' ) && isset( $meta['_line_total'] ) ) {
			$item->set_total( (float) $meta['_line_total'] );
		}
		if ( method_exists( $item, 'set_subtotal_tax' ) && isset( $meta['_line_subtotal_tax'] ) ) {
			$item->set_subtotal_tax( (float) $meta['_line_subtotal_tax'] );
		}
		if ( method_exists( $item, 'set_total_tax' ) && isset( $meta['_line_tax'] ) ) {
			$item->set_total_tax( (float) $meta['_line_tax'] );
		}
	}
}

/**
 * Verify physical DB invariants for an order and automatically heal any corruption via 4-tier fallback.
 *
 * Recovery priority:
 *  1. Runtime RAM snapshot captured before `$order->save()`.
 *  2. HPOS meta `_nexxi_cart_items_snapshot` read directly from DB.
 *  3. Live in-memory `$order_obj->get_items('line_item')` if healthy.
 *  4. Deterministic Attribute + Math Resolver.
 *
 * @param int         $order_id  Order ID.
 * @param object|null $order_obj Optional live WC_Order object.
 * @param string      $context   Calling hook/context identifier for audit note & logging.
 * @return array{ok:bool,healed:bool,source?:string,check?:array,initial_check?:array,reentrant?:bool,deferred_in_flight?:bool}
 */
function nexxi_kids_verify_and_heal_order_db( $order_id, $order_obj = null, $context = '' ) {
	static $in_progress = array();

	$order_id = (int) $order_id;
	if ( $order_id <= 0 ) {
		return array(
			'ok'     => false,
			'healed' => false,
			'reason' => 'invalid_order_id',
		);
	}

	// Never touch DB while WC_Abstract_Order::save() is still executing save_items().
	if ( nexxi_kids_is_order_currently_saving( $order_id ) ) {
		return array(
			'ok'                 => true,
			'healed'             => false,
			'deferred_in_flight' => true,
		);
	}

	if ( ! empty( $in_progress[ $order_id ] ) ) {
		return array(
			'ok'        => true,
			'healed'    => false,
			'reentrant' => true,
		);
	}

	$in_progress[ $order_id ] = true;

	try {
		$initial_check = nexxi_kids_check_order_db_invariants( $order_id );
		if ( ! empty( $initial_check['ok'] ) ) {
			return array(
				'ok'     => true,
				'healed' => false,
				'check'  => $initial_check,
			);
		}

		$physical      = $initial_check['physical'];
		$touched_ids   = array();
		$healed_source = '';

		// Tier 1: RAM Snapshot.
		$snapshot = null;
		if ( is_object( $order_obj ) && ! empty( $GLOBALS['nexxi_runtime_order_snapshots'][ spl_object_id( $order_obj ) ] ) ) {
			$snapshot      = $GLOBALS['nexxi_runtime_order_snapshots'][ spl_object_id( $order_obj ) ];
			$healed_source = 'ram_snapshot';
		} elseif ( ! empty( $GLOBALS['nexxi_runtime_order_snapshots_by_id'][ $order_id ] ) ) {
			$snapshot      = $GLOBALS['nexxi_runtime_order_snapshots_by_id'][ $order_id ];
			$healed_source = 'ram_snapshot_by_id';
		}

		// Tier 2: HPOS / postmeta `_nexxi_cart_items_snapshot`.
		if ( null === $snapshot ) {
			$raw_snap = nexxi_kids_read_order_meta_direct( $order_id, '_nexxi_cart_items_snapshot' );
			if ( is_string( $raw_snap ) && '' !== trim( $raw_snap ) ) {
				$decoded = json_decode( $raw_snap, true );
				if ( is_array( $decoded ) && ! empty( $decoded['items'] ) ) {
					$snapshot      = $decoded;
					$healed_source = 'hpos_meta_snapshot';
				}
			}
		}

		if ( is_array( $snapshot ) && ! empty( $snapshot['items'] ) && is_array( $physical ) ) {
			$touched_ids = array_merge( $touched_ids, nexxi_kids_guard_apply_items_to_db( $order_id, $snapshot['items'], $physical ) );
			nexxi_kids_guard_flush_order_caches( $order_id, $touched_ids );
			$mid_check = nexxi_kids_check_order_db_invariants( $order_id );
		} else {
			$mid_check = $initial_check;
		}

		// Tier 3: Live in-memory `$order_obj->get_items('line_item')`.
		if ( empty( $mid_check['ok'] ) && is_object( $order_obj ) ) {
			$live_items = nexxi_kids_guard_extract_live_order_items( $order_obj );
			if ( ! empty( $live_items ) && is_array( $mid_check['physical'] ) ) {
				$touched_ids   = array_merge( $touched_ids, nexxi_kids_guard_apply_items_to_db( $order_id, $live_items, $mid_check['physical'] ) );
				$healed_source = '' !== $healed_source ? ( $healed_source . '+live_order_items' ) : 'live_order_items';
				nexxi_kids_guard_flush_order_caches( $order_id, $touched_ids );
				$mid_check = nexxi_kids_check_order_db_invariants( $order_id );
			}
		}

		// Tier 4: Deterministic Attribute + Math Resolver.
		if ( empty( $mid_check['ok'] ) && is_array( $mid_check['physical'] ) ) {
			$det_ids = nexxi_kids_guard_deterministic_heal( $order_id, $mid_check['physical'] );
			if ( ! empty( $det_ids ) ) {
				$touched_ids   = array_merge( $touched_ids, $det_ids );
				$healed_source = '' !== $healed_source ? ( $healed_source . '+deterministic_resolver' ) : 'deterministic_resolver';
			}
		}

		$final_physical = nexxi_kids_read_order_physical_db( $order_id );
		if ( is_array( $final_physical ) && ! empty( $final_physical['line_items'] ) ) {
			foreach ( $final_physical['line_items'] as $fli ) {
				$touched_ids[] = (int) $fli['order_item_id'];
			}
		}
		$touched_ids = array_values( array_unique( array_filter( array_map( 'intval', $touched_ids ) ) ) );
		nexxi_kids_guard_flush_order_caches( $order_id, $touched_ids );

		if ( is_object( $order_obj ) && is_array( $final_physical ) ) {
			nexxi_kids_guard_sync_order_object_from_physical( $order_obj, $final_physical );
		}

		$final_check = nexxi_kids_check_order_db_invariants( $order_id );
		if ( ! empty( $final_check['ok'] ) ) {
			$note = sprintf(
				'[NEXXI Order Integrity] Đã tự động phát hiện và khôi phục toàn vẹn dữ liệu dòng sản phẩm trên CSDL (ngữ cảnh: %s | nguồn: %s | lỗi ban đầu: %s).',
				'' !== $context ? $context : 'runtime',
				'' !== $healed_source ? $healed_source : 'direct_sync',
				implode( ', ', (array) ( $initial_check['reasons'] ?? array() ) )
			);
			nexxi_kids_guard_log( 'warning', "Order #{$order_id} healed: {$note}" );
			if ( function_exists( 'wc_create_order_note' ) ) {
				wc_create_order_note( $order_id, $note, false, true );
			}
			return array(
				'ok'            => true,
				'healed'        => true,
				'source'        => $healed_source,
				'initial_check' => $initial_check,
				'check'         => $final_check,
			);
		}

		nexxi_kids_guard_log(
			'error',
			sprintf(
				'Order #%d failed invariant verification after self-healing (context=%s, reasons=%s)',
				$order_id,
				$context,
				implode( ', ', (array) ( $final_check['reasons'] ?? array() ) )
			)
		);

		return array(
			'ok'            => false,
			'healed'        => false,
			'source'        => $healed_source,
			'initial_check' => $initial_check,
			'check'         => $final_check,
		);
	} finally {
		unset( $in_progress[ $order_id ] );
	}
}

/**
 * Hook handler for `woocommerce_checkout_order_created` (priority 1).
 *
 * @param object $order WC_Order instance.
 * @return void
 */
function nexxi_kids_guard_on_checkout_order_created( $order ) {
	if ( is_object( $order ) && method_exists( $order, 'get_id' ) ) {
		$order_id = (int) $order->get_id();
		if ( $order_id > 0 ) {
			nexxi_kids_verify_and_heal_order_db( $order_id, $order, 'woocommerce_checkout_order_created' );
		}
	}
}

/**
 * Hook handler for `woocommerce_store_api_checkout_order_processed` (priority 1).
 *
 * @param object $order WC_Order instance.
 * @return void
 */
function nexxi_kids_guard_on_store_api_order_processed( $order ) {
	if ( is_object( $order ) && method_exists( $order, 'get_id' ) ) {
		$order_id = (int) $order->get_id();
		if ( $order_id > 0 ) {
			nexxi_kids_verify_and_heal_order_db( $order_id, $order, 'woocommerce_store_api_checkout_order_processed' );
		}
	}
}

/**
 * Hook handler for `woocommerce_order_status_processing` (priority 1).
 *
 * @param int         $order_id Order ID.
 * @param object|null $order    Optional WC_Order instance.
 * @return void
 */
function nexxi_kids_guard_on_status_processing( $order_id, $order = null ) {
	nexxi_kids_verify_and_heal_order_db( (int) $order_id, $order, 'woocommerce_order_status_processing' );
}

/**
 * Hook handler for `woocommerce_order_status_on-hold` (priority 1).
 *
 * @param int         $order_id Order ID.
 * @param object|null $order    Optional WC_Order instance.
 * @return void
 */
function nexxi_kids_guard_on_status_on_hold( $order_id, $order = null ) {
	nexxi_kids_verify_and_heal_order_db( (int) $order_id, $order, 'woocommerce_order_status_on-hold' );
}

/* ==========================================================================
 * LAYER 3: WEBHOOK INVARIANT GATE, ASYNC HTTP ABORT & PAYLOAD SANITIZER
 * ========================================================================== */

/**
 * Send one-time urgent Zalo quarantine alert + order note for an unhealable order.
 *
 * @param int      $order_id Order ID.
 * @param string   $topic    Webhook topic (e.g. `order.created`).
 * @param string[] $reasons  Invariant failure reasons.
 * @return void
 */
function nexxi_kids_guard_emit_quarantine_alert_once( $order_id, $topic, array $reasons ) {
	$order_id = (int) $order_id;
	if ( $order_id <= 0 ) {
		return;
	}

	$alerted = nexxi_kids_read_order_meta_direct( $order_id, '_nexxi_pancake_quarantine_alerted' );
	if ( 'yes' === (string) $alerted ) {
		return;
	}

	nexxi_kids_upsert_order_meta_direct( $order_id, '_nexxi_pancake_quarantine_alerted', 'yes' );
	$reasons_text = implode( ', ', ! empty( $reasons ) ? $reasons : array( 'unknown_invariant_failure' ) );

	$alert_msg = "🚨 [CẢNH BÁO KHẨN - CHẶN ĐƠN LỖI SANG POS PANCAKE]\n"
		. "Đơn hàng: #{$order_id}\n"
		. "Sự kiện Webhook: {$topic}\n"
		. "Nguyên nhân: {$reasons_text}\n"
		. 'Trạng thái bảo vệ: Hệ thống đã tạm chặn đồng bộ đơn này sang POS Pancake để tránh sai sót đóng gói/giao vận. Vui lòng kiểm tra trực tiếp chi tiết dòng sản phẩm trong WooCommerce Admin và xử lý thủ công.';

	if ( function_exists( 'nexxi_kids_zalo_deliver_message' ) ) {
		nexxi_kids_zalo_deliver_message( $alert_msg, array(), null, false );
	}
	if ( function_exists( 'wc_create_order_note' ) ) {
		wc_create_order_note(
			$order_id,
			sprintf( '[NEXXI Webhook Gate] Đã tạm chặn đồng bộ sang POS Pancake (%s) do đơn chưa đạt kiểm định toàn vẹn: %s.', $topic, $reasons_text ),
			false,
			true
		);
	}
}

/**
 * Check whether an order has a silent webhook bypass flag set (RAM or DB meta).
 *
 * @param int $order_id Order ID.
 * @return bool
 */
function nexxi_kids_guard_is_webhook_silently_skipped( $order_id ) {
	$order_id = (int) $order_id;
	if ( $order_id <= 0 ) {
		return false;
	}
	if ( ! empty( $GLOBALS['nexxi_skip_pancake_webhook_orders'][ $order_id ] ) ) {
		return true;
	}
	$skip_meta = nexxi_kids_read_order_meta_direct( $order_id, '_nexxi_skip_pancake_webhook' );
	if ( null === $skip_meta && function_exists( 'wc_get_order' ) ) {
		$ord = wc_get_order( $order_id );
		if ( is_object( $ord ) && method_exists( $ord, 'get_meta' ) ) {
			$skip_meta = (string) $ord->get_meta( '_nexxi_skip_pancake_webhook', true );
		}
	}
	return 'yes' === (string) $skip_meta;
}

/**
 * Gate WooCommerce order webhooks at queue/process time (`woocommerce_webhook_should_deliver`).
 *
 * Critical HPOS rule: when `nexxi_kids_is_order_currently_saving($order_id)` is true
 * (i.e. inside `woocommerce_new_order` before `$order->save_items()` runs), return `true`
 * immediately WITHOUT touching DB so WooCommerce queues `woocommerce_deliver_webhook_async`
 * cleanly; verification will run right after `woocommerce_after_order_object_save` AND again
 * immediately before actual HTTP delivery in `woocommerce_deliver_webhook_async`.
 *
 * @param bool   $should_deliver Current delivery decision.
 * @param object $webhook        WC_Webhook instance.
 * @param mixed  $arg            Resource argument (typically order ID).
 * @return bool
 */
function nexxi_kids_guard_webhook_should_deliver( $should_deliver, $webhook, $arg ) {
	if ( ! $should_deliver ) {
		return false;
	}

	if ( ! is_object( $webhook ) || ! method_exists( $webhook, 'get_resource' ) || 'order' !== $webhook->get_resource() ) {
		return (bool) $should_deliver;
	}

	$order_id = 0;
	if ( is_numeric( $arg ) ) {
		$order_id = (int) $arg;
	} elseif ( is_object( $arg ) && method_exists( $arg, 'get_id' ) ) {
		$order_id = (int) $arg->get_id();
	} elseif ( is_array( $arg ) && isset( $arg['id'] ) ) {
		$order_id = (int) $arg['id'];
	}

	if ( $order_id <= 0 ) {
		return (bool) $should_deliver;
	}

	if ( nexxi_kids_guard_is_webhook_silently_skipped( $order_id ) ) {
		return false;
	}

	$topic = method_exists( $webhook, 'get_topic' ) ? (string) $webhook->get_topic() : '';
	if ( 'order.deleted' === $topic ) {
		return (bool) $should_deliver;
	}

	// Order is still mid-save (`save_items()` has not executed yet) -> allow queueing async delivery.
	if ( nexxi_kids_is_order_currently_saving( $order_id ) ) {
		return true;
	}

	$res = nexxi_kids_verify_and_heal_order_db( $order_id, null, 'webhook_gate:' . $topic );
	if ( ! empty( $res['ok'] ) ) {
		return true;
	}

	$reasons = (array) ( $res['check']['reasons'] ?? array( 'unknown_invariant_failure' ) );
	nexxi_kids_guard_emit_quarantine_alert_once( $order_id, $topic, $reasons );

	return false;
}

/**
 * Final invariant verification right before Action Scheduler executes an async webhook delivery.
 *
 * If the order still fails invariants (or has a silent skip flag), registers an HTTP abort flag
 * enforced by `woocommerce_webhook_http_args` + `pre_http_request`.
 *
 * @param int   $webhook_id Webhook ID.
 * @param mixed $arg        Resource ID (order ID).
 * @return void
 */
function nexxi_kids_guard_before_async_webhook_deliver( $webhook_id, $arg ) {
	$webhook_id = (int) $webhook_id;
	$order_id   = is_numeric( $arg )
		? (int) $arg
		: ( is_object( $arg ) && method_exists( $arg, 'get_id' ) ? (int) $arg->get_id() : 0 );

	if ( $webhook_id <= 0 || $order_id <= 0 ) {
		return;
	}

	$wh = function_exists( 'wc_get_webhook' ) ? wc_get_webhook( $webhook_id ) : null;
	if ( ! is_object( $wh ) || ! method_exists( $wh, 'get_resource' ) || 'order' !== $wh->get_resource() ) {
		return;
	}

	$topic = method_exists( $wh, 'get_topic' ) ? (string) $wh->get_topic() : '';
	if ( 'order.deleted' === $topic ) {
		return;
	}

	$delivery_url = method_exists( $wh, 'get_delivery_url' ) ? (string) $wh->get_delivery_url() : '';

	if ( nexxi_kids_guard_is_webhook_silently_skipped( $order_id ) ) {
		if ( ! isset( $GLOBALS['nexxi_abort_webhook_http'] ) || ! is_array( $GLOBALS['nexxi_abort_webhook_http'] ) ) {
			$GLOBALS['nexxi_abort_webhook_http'] = array();
		}
		$GLOBALS['nexxi_abort_webhook_http'][ $order_id ] = array(
			'webhook_id'   => $webhook_id,
			'topic'        => $topic,
			'delivery_url' => $delivery_url,
			'silent_skip'  => true,
			'reasons'      => array( 'silent_skip_flag' ),
		);
		return;
	}

	$res = nexxi_kids_verify_and_heal_order_db( $order_id, null, 'async_webhook_deliver:' . $topic );
	if ( ! empty( $res['ok'] ) ) {
		if ( isset( $GLOBALS['nexxi_abort_webhook_http'][ $order_id ] ) ) {
			unset( $GLOBALS['nexxi_abort_webhook_http'][ $order_id ] );
		}
		return;
	}

	$reasons = (array) ( $res['check']['reasons'] ?? array( 'unknown_invariant_failure' ) );
	if ( ! isset( $GLOBALS['nexxi_abort_webhook_http'] ) || ! is_array( $GLOBALS['nexxi_abort_webhook_http'] ) ) {
		$GLOBALS['nexxi_abort_webhook_http'] = array();
	}
	$GLOBALS['nexxi_abort_webhook_http'][ $order_id ] = array(
		'webhook_id'   => $webhook_id,
		'topic'        => $topic,
		'delivery_url' => $delivery_url,
		'silent_skip'  => false,
		'reasons'      => $reasons,
	);

	nexxi_kids_guard_emit_quarantine_alert_once( $order_id, $topic, $reasons );
}

/**
 * Record the active order ID right before WooCommerce dispatches a webhook HTTP POST request.
 *
 * @param array $http_args  HTTP request arguments.
 * @param mixed $arg        Webhook resource argument (order ID).
 * @param int   $webhook_id Webhook ID.
 * @return array
 */
function nexxi_kids_guard_webhook_http_args( $http_args, $arg, $webhook_id ) {
	$oid = is_numeric( $arg )
		? (int) $arg
		: ( is_object( $arg ) && method_exists( $arg, 'get_id' ) ? (int) $arg->get_id() : 0 );

	if ( $oid > 0 ) {
		$GLOBALS['nexxi_current_delivering_webhook_order_id'] = $oid;
		$GLOBALS['nexxi_current_delivering_webhook_id']       = (int) $webhook_id;
	}

	return $http_args;
}

/**
 * Clear active webhook delivery context once WooCommerce finishes delivering a webhook.
 *
 * @return void
 */
function nexxi_kids_guard_clear_webhook_delivery_context() {
	unset(
		$GLOBALS['nexxi_current_delivering_webhook_order_id'],
		$GLOBALS['nexxi_current_delivering_webhook_id']
	);
}

/**
 * Hard-abort outgoing HTTP POST for quarantined/skipped orders right before network dispatch.
 *
 * @param false|array|WP_Error $preempt     Current preempt value.
 * @param array                $parsed_args Parsed HTTP arguments.
 * @param string               $url         Target request URL.
 * @return false|array|WP_Error
 */
function nexxi_kids_guard_abort_quarantined_webhook_http( $preempt, $parsed_args, $url ) {
	$oid = (int) ( $GLOBALS['nexxi_current_delivering_webhook_order_id'] ?? 0 );
	if ( $oid <= 0 || empty( $GLOBALS['nexxi_abort_webhook_http'][ $oid ] ) ) {
		return $preempt;
	}

	$info         = $GLOBALS['nexxi_abort_webhook_http'][ $oid ];
	$delivery_url = (string) ( $info['delivery_url'] ?? '' );
	$url_str      = (string) $url;
	$url_matches  = ( false !== stripos( $url_str, 'pos.pages.fm' ) )
		|| ( '' !== $delivery_url && ( $url_str === $delivery_url || 0 === strpos( $url_str, $delivery_url ) ) );

	if ( ! $url_matches ) {
		return $preempt;
	}

	unset(
		$GLOBALS['nexxi_current_delivering_webhook_order_id'],
		$GLOBALS['nexxi_current_delivering_webhook_id'],
		$GLOBALS['nexxi_abort_webhook_http'][ $oid ]
	);

	if ( class_exists( 'WP_Error' ) ) {
		return new WP_Error( 'nexxi_quarantined_order', 'Order quarantined by NEXXI Order Integrity Guard' );
	}

	return array(
		'error'   => 'nexxi_quarantined_order',
		'message' => 'Order quarantined by NEXXI Order Integrity Guard',
	);
}

/**
 * Sanitize outgoing WooCommerce order webhook payloads if stale object cache leaked outdated line_items
 * while the physical database state has already been verified clean.
 *
 * @param array  $payload     Webhook payload array.
 * @param string $resource    Webhook resource name.
 * @param int    $resource_id Resource ID (order ID).
 * @param int    $webhook_id  Webhook ID.
 * @return array
 */
function nexxi_kids_guard_webhook_payload( $payload, $resource, $resource_id, $webhook_id ) {
	if ( 'order' !== $resource || ! is_array( $payload ) || ! isset( $payload['line_items'] ) || ! is_array( $payload['line_items'] ) ) {
		return $payload;
	}

	$order_id = (int) $resource_id;
	if ( $order_id <= 0 ) {
		return $payload;
	}

	$p_qty                = 0;
	$p_line_total         = 0.0;
	$p_has_invalid_item   = false;
	$p_has_missing_var_id = false;

	foreach ( $payload['line_items'] as $li ) {
		$q   = (int) ( $li['quantity'] ?? 0 );
		$pid = (int) ( $li['product_id'] ?? 0 );
		$vid = (int) ( $li['variation_id'] ?? 0 );
		if ( $q <= 0 || $pid <= 0 ) {
			$p_has_invalid_item = true;
		}
		if ( $pid > 0 && $vid <= 0 && function_exists( 'wc_get_product' ) ) {
			$parent = wc_get_product( $pid );
			if ( is_object( $parent ) && method_exists( $parent, 'is_type' ) && $parent->is_type( 'variable' ) ) {
				$p_has_missing_var_id = true;
			}
		}
		$p_qty        += max( 0, $q );
		$p_line_total += (float) ( $li['total'] ?? 0 );
	}

	$p_fee_total = 0.0;
	if ( ! empty( $payload['fee_lines'] ) && is_array( $payload['fee_lines'] ) ) {
		foreach ( $payload['fee_lines'] as $fl ) {
			$p_fee_total += (float) ( $fl['total'] ?? 0 );
		}
	}

	$p_ship_total  = (float) ( $payload['shipping_total'] ?? 0 );
	$p_tax_total   = (float) ( $payload['total_tax'] ?? 0 );
	$p_order_total = (float) ( $payload['total'] ?? 0 );
	$p_computed    = $p_line_total + $p_fee_total + $p_ship_total + $p_tax_total;

	$payload_stale = empty( $payload['line_items'] )
		|| $p_qty <= 0
		|| $p_has_invalid_item
		|| $p_has_missing_var_id
		|| abs( $p_computed - $p_order_total ) > NEXXI_ORDER_INTEGRITY_TOLERANCE;

	if ( ! $payload_stale ) {
		return $payload;
	}

	$check = nexxi_kids_check_order_db_invariants( $order_id );
	if ( empty( $check['ok'] ) || ! empty( $check['skipped'] ) || empty( $check['physical']['line_items'] ) ) {
		return $payload;
	}

	$db_lines_by_id = array();
	foreach ( $check['physical']['line_items'] as $dbl ) {
		$db_lines_by_id[ (int) $dbl['order_item_id'] ] = $dbl;
	}

	$synced_items = array();
	foreach ( $payload['line_items'] as $pli ) {
		$iid = (int) ( $pli['id'] ?? 0 );
		if ( $iid <= 0 || ! isset( $db_lines_by_id[ $iid ] ) ) {
			continue;
		}
		$meta       = $db_lines_by_id[ $iid ]['meta'];
		$pid        = (int) ( $meta['_product_id'] ?? 0 );
		$vid        = (int) ( $meta['_variation_id'] ?? 0 );
		$qty        = max( 1, (int) ( $meta['_qty'] ?? 1 ) );
		$sub        = round( (float) ( $meta['_line_subtotal'] ?? 0 ), 0 );
		$tot        = round( (float) ( $meta['_line_total'] ?? 0 ), 0 );
		$sub_tax    = round( (float) ( $meta['_line_subtotal_tax'] ?? 0 ), 0 );
		$tot_tax    = round( (float) ( $meta['_line_tax'] ?? 0 ), 0 );
		$unit_price = $qty > 0 ? round( $tot / $qty, 0 ) : 0.0;

		$sku = (string) ( $pli['sku'] ?? '' );
		if ( function_exists( 'wc_get_product' ) ) {
			$prod = $vid > 0 ? wc_get_product( $vid ) : ( $pid > 0 ? wc_get_product( $pid ) : null );
			if ( is_object( $prod ) && method_exists( $prod, 'get_sku' ) ) {
				$prod_sku = (string) $prod->get_sku();
				if ( '' !== $prod_sku ) {
					$sku = $prod_sku;
				}
			}
		}

		$pli['product_id']   = $pid;
		$pli['variation_id'] = $vid;
		$pli['quantity']     = $qty;
		$pli['subtotal']     = (string) $sub;
		$pli['subtotal_tax'] = (string) $sub_tax;
		$pli['total']        = (string) $tot;
		$pli['total_tax']    = (string) $tot_tax;
		$pli['sku']          = $sku;
		$pli['price']        = $unit_price;
		$synced_items[]      = $pli;
	}

	if ( ! empty( $synced_items ) && count( $synced_items ) === count( $db_lines_by_id ) ) {
		$payload['line_items'] = $synced_items;
		return $payload;
	}

	// Rebuild line_items cleanly from verified DB rows when stale payload was empty or had extra/missing IDs.
	$rebuilt = array();
	foreach ( $db_lines_by_id as $iid => $dbl ) {
		$meta       = $dbl['meta'];
		$pid        = (int) ( $meta['_product_id'] ?? 0 );
		$vid        = (int) ( $meta['_variation_id'] ?? 0 );
		$qty        = max( 1, (int) ( $meta['_qty'] ?? 1 ) );
		$sub        = round( (float) ( $meta['_line_subtotal'] ?? 0 ), 0 );
		$tot        = round( (float) ( $meta['_line_total'] ?? 0 ), 0 );
		$sub_tax    = round( (float) ( $meta['_line_subtotal_tax'] ?? 0 ), 0 );
		$tot_tax    = round( (float) ( $meta['_line_tax'] ?? 0 ), 0 );
		$unit_price = $qty > 0 ? round( $tot / $qty, 0 ) : 0.0;
		$sku        = '';
		if ( function_exists( 'wc_get_product' ) ) {
			$prod = $vid > 0 ? wc_get_product( $vid ) : ( $pid > 0 ? wc_get_product( $pid ) : null );
			if ( is_object( $prod ) && method_exists( $prod, 'get_sku' ) ) {
				$sku = (string) $prod->get_sku();
			}
		}
		$rebuilt[] = array(
			'id'           => $iid,
			'name'         => (string) $dbl['order_item_name'],
			'product_id'   => $pid,
			'variation_id' => $vid,
			'quantity'     => $qty,
			'tax_class'    => (string) ( $meta['_tax_class'] ?? '' ),
			'subtotal'     => (string) $sub,
			'subtotal_tax' => (string) $sub_tax,
			'total'        => (string) $tot,
			'total_tax'    => (string) $tot_tax,
			'sku'          => $sku,
			'price'        => $unit_price,
		);
	}
	$payload['line_items'] = $rebuilt;

	return $payload;
}

/* ==========================================================================
 * LAYER 4: HISTORICAL MIGRATIONS (#15161/#15235 & v1.1.18 DUPS) + REST API
 * ========================================================================== */

/**
 * Sync WooCommerce Analytics lookup tables for a repaired order without failing on older versions.
 *
 * @param int $order_id Order ID.
 * @return array{products:bool,stats:bool,errors:string[]}
 */
function nexxi_kids_guard_sync_wc_analytics( $order_id ) {
	$order_id = (int) $order_id;
	$result   = array(
		'products' => false,
		'stats'    => false,
		'errors'   => array(),
	);

	try {
		if ( class_exists( '\Automattic\WooCommerce\Admin\API\Reports\Products\DataStore' )
			&& method_exists( '\Automattic\WooCommerce\Admin\API\Reports\Products\DataStore', 'sync_order_products' ) ) {
			\Automattic\WooCommerce\Admin\API\Reports\Products\DataStore::sync_order_products( $order_id );
			$result['products'] = true;
		}
	} catch ( Throwable $e ) {
		$result['errors'][] = 'products:' . $e->getMessage();
	}

	try {
		if ( class_exists( '\Automattic\WooCommerce\Admin\API\Reports\Orders\Stats\DataStore' )
			&& method_exists( '\Automattic\WooCommerce\Admin\API\Reports\Orders\Stats\DataStore', 'sync_order' ) ) {
			\Automattic\WooCommerce\Admin\API\Reports\Orders\Stats\DataStore::sync_order( $order_id );
			$result['stats'] = true;
		}
	} catch ( Throwable $e ) {
		$result['errors'][] = 'stats:' . $e->getMessage();
	}

	return $result;
}

/**
 * Locate the active WooCommerce webhook for `order.created` (prioritizing ID 1).
 *
 * @return object|null WC_Webhook instance or null.
 */
function nexxi_kids_guard_find_order_created_webhook() {
	if ( function_exists( 'wc_get_webhook' ) ) {
		$wh1 = wc_get_webhook( 1 );
		if ( is_object( $wh1 )
			&& method_exists( $wh1, 'get_status' ) && 'active' === $wh1->get_status()
			&& method_exists( $wh1, 'get_topic' ) && 'order.created' === $wh1->get_topic() ) {
			return $wh1;
		}
	}

	if ( class_exists( 'WC_Data_Store' ) && function_exists( 'wc_get_webhook' ) ) {
		try {
			$ds     = WC_Data_Store::load( 'webhook' );
			$wh_ids = method_exists( $ds, 'search_webhooks' ) ? (array) $ds->search_webhooks( array( 'status' => 'active' ) ) : array();
			foreach ( $wh_ids as $wid ) {
				$wh = wc_get_webhook( (int) $wid );
				if ( is_object( $wh ) && method_exists( $wh, 'get_topic' ) && 'order.created' === $wh->get_topic() ) {
					return $wh;
				}
			}
		} catch ( Throwable $e ) {
			nexxi_kids_guard_log( 'error', 'Failed searching active order.created webhook: ' . $e->getMessage() );
		}
	}

	return null;
}

/**
 * One-time silent historical DB repair for corrupted orders #15161 and #15235.
 *
 * Strictly writes directly to `woocommerce_order_itemmeta`, never calls `$order->save()`,
 * suppresses Pancake webhooks via `$GLOBALS['nexxi_skip_pancake_webhook_orders']`,
 * and never deducts stock on variation 2102.
 *
 * @return void
 */
function nexxi_kids_repair_historical_orders_15161_15235() {
	global $wpdb;

	if ( ! function_exists( 'get_option' ) || ! function_exists( 'add_option' ) || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return;
	}

	if ( 'done' === get_option( 'nexxi_order_repair_15161_15235_v1' ) ) {
		return;
	}

	$lock_key = 'nexxi_order_repair_15161_15235_lock';
	$lock_ts  = (int) get_option( $lock_key, 0 );
	if ( $lock_ts > 0 && ( time() - $lock_ts ) > 120 ) {
		delete_option( $lock_key );
	}
	if ( ! add_option( $lock_key, (string) time(), '', 'no' ) ) {
		return;
	}

	if ( ! isset( $GLOBALS['nexxi_skip_pancake_webhook_orders'] ) || ! is_array( $GLOBALS['nexxi_skip_pancake_webhook_orders'] ) ) {
		$GLOBALS['nexxi_skip_pancake_webhook_orders'] = array();
	}
	$GLOBALS['nexxi_skip_pancake_webhook_orders'][15161] = true;
	$GLOBALS['nexxi_skip_pancake_webhook_orders'][15235] = true;

	try {
		$items_tbl = $wpdb->prefix . 'woocommerce_order_items';
		$report    = array(
			'ran_at' => gmdate( 'c' ),
			'orders' => array(),
		);

		// --- Repair Order #15161 (order_item_id = 2824) ---
		$row_15161 = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT order_item_id, order_id, order_item_type FROM {$items_tbl} WHERE order_id = %d AND order_item_id = %d AND order_item_type = %s LIMIT 1",
				15161,
				2824,
				'line_item'
			),
			ARRAY_A
		);

		if ( is_array( $row_15161 ) && ! empty( $row_15161['order_item_id'] ) ) {
			$meta_15161 = array(
				'_product_id'        => '124',
				'_variation_id'      => '2102',
				'_qty'               => '2',
				'_tax_class'         => '',
				'_line_subtotal'     => '384000',
				'_line_subtotal_tax' => '0',
				'_line_total'        => '384000',
				'_line_tax'          => '0',
				'_line_tax_data'     => NEXXI_ORDER_DEFAULT_TAX_DATA,
			);
			$writes_15161 = array();
			foreach ( $meta_15161 as $mk => $mv ) {
				$writes_15161[ $mk ] = nexxi_kids_upsert_order_itemmeta_direct( 2824, $mk, $mv );
			}
			nexxi_kids_guard_flush_order_caches( 15161, array( 2824 ) );
			$analytics_15161 = nexxi_kids_guard_sync_wc_analytics( 15161 );

			if ( function_exists( 'wc_create_order_note' ) ) {
				wc_create_order_note(
					15161,
					'[NEXXI Migration v1] Đã khôi phục trực tiếp 9 khóa meta cho dòng sản phẩm #2824 (product=124, variation=2102, qty=2, subtotal/total=384.000đ). Không trừ thêm tồn kho variation 2102 và không gửi lại Webhook sang POS Pancake.',
					false,
					true
				);
			}

			$report['orders']['15161'] = array(
				'item_found' => true,
				'writes'     => $writes_15161,
				'analytics'  => $analytics_15161,
			);
		} else {
			$report['orders']['15161'] = array(
				'item_found' => false,
			);
		}

		// --- Repair Order #15235 (order_item_id = 2948) ---
		$row_15235 = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT order_item_id, order_id, order_item_type FROM {$items_tbl} WHERE order_id = %d AND order_item_id = %d AND order_item_type = %s LIMIT 1",
				15235,
				2948,
				'line_item'
			),
			ARRAY_A
		);

		if ( is_array( $row_15235 ) && ! empty( $row_15235['order_item_id'] ) ) {
			$meta_15235 = array(
				'_line_total'        => '237000',
				'_line_tax'          => '0',
				'_line_subtotal_tax' => '0',
			);
			$writes_15235 = array();
			foreach ( $meta_15235 as $mk => $mv ) {
				$writes_15235[ $mk ] = nexxi_kids_upsert_order_itemmeta_direct( 2948, $mk, $mv );
			}
			nexxi_kids_guard_flush_order_caches( 15235, array( 2948 ) );
			$analytics_15235 = nexxi_kids_guard_sync_wc_analytics( 15235 );

			if ( function_exists( 'wc_create_order_note' ) ) {
				wc_create_order_note(
					15235,
					'[NEXXI Migration v1] Đã khôi phục trực tiếp _line_total=237.000đ, _line_tax=0, _line_subtotal_tax=0 cho dòng sản phẩm #2948. Không gửi lại Webhook sang POS Pancake.',
					false,
					true
				);
			}

			$report['orders']['15235'] = array(
				'item_found' => true,
				'writes'     => $writes_15235,
				'analytics'  => $analytics_15235,
			);
		} else {
			$report['orders']['15235'] = array(
				'item_found' => false,
			);
		}

		$check_15161 = nexxi_kids_check_order_db_invariants( 15161 );
		$check_15235 = nexxi_kids_check_order_db_invariants( 15235 );

		$report['check_15161'] = array(
			'ok'      => ! empty( $check_15161['ok'] ),
			'skipped' => ! empty( $check_15161['skipped'] ),
			'reasons' => (array) ( $check_15161['reasons'] ?? array() ),
			'summary' => (array) ( $check_15161['summary'] ?? array() ),
		);
		$report['check_15235'] = array(
			'ok'      => ! empty( $check_15235['ok'] ),
			'skipped' => ! empty( $check_15235['skipped'] ),
			'reasons' => (array) ( $check_15235['reasons'] ?? array() ),
			'summary' => (array) ( $check_15235['summary'] ?? array() ),
		);

		update_option( 'nexxi_order_repair_15161_15235_report', $report, false );

		if ( ! empty( $check_15161['ok'] ) && ! empty( $check_15235['ok'] ) ) {
			update_option( 'nexxi_order_repair_15161_15235_v1', 'done', true );
		}
	} finally {
		delete_option( $lock_key );
	}
}

/**
 * One-time automatic remediation for orders >= #16069 whose line items were duplicated by v1.1.18
 * when `woocommerce_webhook_should_deliver` ran inside `woocommerce_new_order` prior to `save_items()`.
 *
 * Removes trailing duplicated items, restores any double-deducted `_reduced_stock`, clears quarantine
 * alert meta, flushes caches + Analytics, delivers clean order to POS Pancake (`order.created`),
 * writes internal Order Note, and dispatches a warehouse clarification message via Zalo.
 *
 * @return void
 */
function nexxi_kids_repair_v1118_duplicated_orders_v1() {
	global $wpdb;

	if ( ! function_exists( 'get_option' ) || ! function_exists( 'add_option' ) || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return;
	}

	if ( 'done' === get_option( 'nexxi_order_repair_v1118_dup_v1' ) ) {
		return;
	}

	$lock_key = 'nexxi_order_repair_v1118_dup_lock';
	$lock_ts  = (int) get_option( $lock_key, 0 );
	if ( $lock_ts > 0 && ( time() - $lock_ts ) > 120 ) {
		delete_option( $lock_key );
	}
	if ( ! add_option( $lock_key, (string) time(), '', 'no' ) ) {
		return;
	}

	try {
		$hpos_meta     = $wpdb->prefix . 'wc_orders_meta';
		$pmeta_tbl     = ! empty( $wpdb->postmeta ) ? $wpdb->postmeta : ( $wpdb->prefix . 'postmeta' );
		$prev_suppress = method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : false;

		$hpos_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT order_id FROM {$hpos_meta} WHERE order_id >= %d AND meta_key = %s ORDER BY order_id ASC",
				16069,
				'_nexxi_cart_items_snapshot'
			)
		);
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$pmeta_tbl} WHERE post_id >= %d AND meta_key = %s ORDER BY post_id ASC",
				16069,
				'_nexxi_cart_items_snapshot'
			)
		);

		if ( method_exists( $wpdb, 'suppress_errors' ) ) {
			$wpdb->suppress_errors( $prev_suppress );
		}

		$candidate_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', array_merge( is_array( $hpos_ids ) ? $hpos_ids : array(), is_array( $post_ids ) ? $post_ids : array() ) ),
					static function ( $v ) {
						return $v >= 16069;
					}
				)
			)
		);
		sort( $candidate_ids, SORT_NUMERIC );

		$report = array(
			'ran_at'        => gmdate( 'c' ),
			'scanned_count' => count( $candidate_ids ),
			'repaired'      => array(),
			'skipped'       => array(),
			'errors'        => array(),
		);

		$all_repaired_ok = true;
		$webhook         = nexxi_kids_guard_find_order_created_webhook();

		foreach ( $candidate_ids as $oid ) {
			$raw_snap = nexxi_kids_read_order_meta_direct( $oid, '_nexxi_cart_items_snapshot' );
			$decoded  = is_string( $raw_snap ) ? json_decode( $raw_snap, true ) : null;
			$snap_its = ( is_array( $decoded ) && ! empty( $decoded['items'] ) && is_array( $decoded['items'] ) ) ? $decoded['items'] : array();
			if ( empty( $snap_its ) ) {
				$report['skipped'][ (string) $oid ] = 'empty_snapshot';
				continue;
			}

			$phys = nexxi_kids_read_order_physical_db( $oid );
			if ( ! is_array( $phys ) || empty( $phys['line_items'] ) ) {
				$report['skipped'][ (string) $oid ] = 'no_physical_order';
				continue;
			}

			$dup = nexxi_kids_guard_detect_duplicated_line_items( $phys, $snap_its );
			if ( empty( $dup['matched'] ) ) {
				$report['skipped'][ (string) $oid ] = 'not_duplicated_pattern';
				continue;
			}

			if ( ! isset( $GLOBALS['nexxi_skip_pancake_webhook_orders'] ) || ! is_array( $GLOBALS['nexxi_skip_pancake_webhook_orders'] ) ) {
				$GLOBALS['nexxi_skip_pancake_webhook_orders'] = array();
			}
			$GLOBALS['nexxi_skip_pancake_webhook_orders'][ $oid ] = true;

			$all_iids = array_map(
				static function ( $li ) {
					return (int) ( $li['order_item_id'] ?? 0 );
				},
				$phys['line_items']
			);

			$rm_res = nexxi_kids_guard_remove_duplicated_line_items( $dup['duplicate_items'] );

			nexxi_kids_delete_order_meta_direct( $oid, '_nexxi_pancake_quarantine_alerted' );
			nexxi_kids_guard_flush_order_caches( $oid, $all_iids );
			$analytics = nexxi_kids_guard_sync_wc_analytics( $oid );

			unset( $GLOBALS['nexxi_skip_pancake_webhook_orders'][ $oid ] );

			$recheck       = nexxi_kids_check_order_db_invariants( $oid );
			$webhook_sent  = false;
			$webhook_error = '';
			$zalo_sent     = false;

			if ( ! empty( $recheck['ok'] ) ) {
				if ( is_object( $webhook ) && method_exists( $webhook, 'deliver' ) ) {
					try {
						$webhook->deliver( $oid );
						$webhook_sent = true;
					} catch ( Throwable $e ) {
						$webhook_error      = $e->getMessage();
						$report['errors'][] = "webhook_deliver_{$oid}:" . $webhook_error;
					}
				}

				$clean_qty   = (int) ( $recheck['summary']['sum_qty'] ?? 0 );
				$clean_total = (float) ( $recheck['summary']['order_total'] ?? 0 );
				$total_fmt   = number_format( $clean_total, 0, ',', '.' );

				if ( function_exists( 'wc_create_order_note' ) ) {
					wc_create_order_note(
						$oid,
						sprintf(
							'[NEXXI Hotfix v1.1.19] Đã dọn %d dòng sản phẩm bị nhân đôi (%s), hoàn lại tồn kho trừ đúp (%d lượt), và đẩy bù đơn sạch sang POS Pancake (%s).',
							count( $rm_res['removed_item_ids'] ),
							implode( ', ', $rm_res['removed_item_ids'] ),
							count( $rm_res['stock_restored'] ),
							$webhook_sent ? 'đã gửi order.created' : 'không tìm thấy webhook active'
						),
						false,
						true
					);
				}

				if ( function_exists( 'nexxi_kids_zalo_deliver_message' ) ) {
					$zalo_msg = sprintf(
						"✅ [ĐÍNH CHÍNH ĐƠN #%d — ĐÃ ĐỒNG BỘ SANG POS PANCAKE]\n• Đơn #%d thực tế khách đặt %d sản phẩm | Tổng đơn: %sđ (đã gỡ dòng bị hiển thị nhân đôi và đẩy đơn chuẩn về POS Pancake #WOO%d).\n• Kho lưu ý đóng đúng %d sản phẩm theo phiếu trên POS Pancake!",
						$oid,
						$oid,
						$clean_qty,
						$total_fmt,
						$oid,
						$clean_qty
					);
					nexxi_kids_zalo_deliver_message( $zalo_msg, array(), null, false );
					$zalo_sent = true;
				}
			} else {
				$all_repaired_ok    = false;
				$report['errors'][] = "recheck_failed_{$oid}:" . implode( ', ', (array) ( $recheck['reasons'] ?? array() ) );
			}

			$report['repaired'][ (string) $oid ] = array(
				'removed_item_ids' => $rm_res['removed_item_ids'],
				'stock_restored'   => $rm_res['stock_restored'],
				'rm_errors'        => $rm_res['errors'],
				'analytics'        => $analytics,
				'recheck_ok'       => ! empty( $recheck['ok'] ),
				'recheck_summary'  => (array) ( $recheck['summary'] ?? array() ),
				'webhook_sent'     => $webhook_sent,
				'webhook_error'    => $webhook_error,
				'zalo_sent'        => $zalo_sent,
			);
		}

		update_option( 'nexxi_order_repair_v1118_dup_report', $report, false );

		if ( $all_repaired_ok ) {
			update_option( 'nexxi_order_repair_v1118_dup_v1', 'done', true );
		}
	} finally {
		delete_option( $lock_key );
	}
}

/**
 * Permission callback for `GET /wp-json/nexxi/v1/order-integrity-status`.
 *
 * @return bool
 */
function nexxi_kids_rest_order_integrity_permission() {
	return function_exists( 'current_user_can' ) && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) );
}

/**
 * Build a compact diagnostic view from `nexxi_kids_check_order_db_invariants()`.
 *
 * @param array $check Full check result.
 * @return array
 */
function nexxi_kids_guard_compact_check_for_rest( array $check ) {
	$lines = array();
	if ( ! empty( $check['physical']['line_items'] ) && is_array( $check['physical']['line_items'] ) ) {
		foreach ( $check['physical']['line_items'] as $li ) {
			$meta    = is_array( $li['meta'] ) ? $li['meta'] : array();
			$lines[] = array(
				'order_item_id' => (int) ( $li['order_item_id'] ?? 0 ),
				'name'          => (string) ( $li['order_item_name'] ?? '' ),
				'product_id'    => (int) ( $meta['_product_id'] ?? 0 ),
				'variation_id'  => (int) ( $meta['_variation_id'] ?? 0 ),
				'qty'           => (int) ( $meta['_qty'] ?? 0 ),
				'line_subtotal' => (string) ( $meta['_line_subtotal'] ?? '' ),
				'line_total'    => (string) ( $meta['_line_total'] ?? '' ),
			);
		}
	}

	return array(
		'ok'         => ! empty( $check['ok'] ),
		'skipped'    => ! empty( $check['skipped'] ),
		'reasons'    => (array) ( $check['reasons'] ?? array() ),
		'summary'    => (array) ( $check['summary'] ?? array() ),
		'line_items' => $lines,
	);
}

/**
 * REST callback for `GET /wp-json/nexxi/v1/order-integrity-status`.
 *
 * @return WP_REST_Response|array
 */
function nexxi_kids_rest_order_integrity_status() {
	$payload = array(
		'theme_version'           => defined( 'NEXXI_KIDS_VERSION' ) ? (string) NEXXI_KIDS_VERSION : '',
		'guard_active'            => true,
		'repair_status'           => function_exists( 'get_option' ) ? (string) get_option( 'nexxi_order_repair_15161_15235_v1', 'pending' ) : 'unknown',
		'repair_report'           => function_exists( 'get_option' ) ? get_option( 'nexxi_order_repair_15161_15235_report', array() ) : array(),
		'v1118_dup_repair_status' => function_exists( 'get_option' ) ? (string) get_option( 'nexxi_order_repair_v1118_dup_v1', 'pending' ) : 'unknown',
		'v1118_dup_repair_report' => function_exists( 'get_option' ) ? get_option( 'nexxi_order_repair_v1118_dup_report', array() ) : array(),
		'check_15161'             => nexxi_kids_guard_compact_check_for_rest( nexxi_kids_check_order_db_invariants( 15161 ) ),
		'check_15235'             => nexxi_kids_guard_compact_check_for_rest( nexxi_kids_check_order_db_invariants( 15235 ) ),
	);

	return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
}

/**
 * Register the diagnostic REST route.
 *
 * @return void
 */
function nexxi_kids_register_order_integrity_rest_route() {
	if ( ! function_exists( 'register_rest_route' ) ) {
		return;
	}
	register_rest_route(
		'nexxi/v1',
		'/order-integrity-status',
		array(
			'methods'             => 'GET',
			'callback'            => 'nexxi_kids_rest_order_integrity_status',
			'permission_callback' => 'nexxi_kids_rest_order_integrity_permission',
		)
	);
}

/* ==========================================================================
 * HOOK REGISTRATIONS
 * ========================================================================== */

if ( function_exists( 'add_action' ) ) {
	// Layer 1: Pre-Order Hard Validation Gate & Write-Ahead Snapshot.
	add_action( 'woocommerce_after_checkout_validation', 'nexxi_kids_guard_after_checkout_validation', 20, 2 );
	add_action( 'woocommerce_checkout_create_order', 'nexxi_kids_guard_validate_order_before_save', 5, 2 );
	add_action( 'woocommerce_store_api_checkout_update_order_from_request', 'nexxi_kids_guard_validate_order_before_save', 5, 2 );
	add_action( 'woocommerce_checkout_create_order', 'nexxi_kids_guard_capture_order_snapshot', 25, 1 );
	add_action( 'woocommerce_store_api_checkout_update_order_from_request', 'nexxi_kids_guard_capture_order_snapshot', 25, 1 );

	// Layer 1.5 / 2: In-Flight Save Lifecycle Tracking + Post-Save Physical DB Verification.
	add_action( 'woocommerce_before_order_object_save', 'nexxi_kids_guard_before_order_save', 1, 2 );
	add_action( 'woocommerce_new_order', 'nexxi_kids_guard_bind_saving_order_id', 1, 2 );
	add_action( 'woocommerce_update_order', 'nexxi_kids_guard_bind_saving_order_id', 1, 2 );
	add_action( 'woocommerce_after_order_object_save', 'nexxi_kids_guard_after_order_save', 1, 2 );
	add_action( 'woocommerce_checkout_order_created', 'nexxi_kids_guard_on_checkout_order_created', 1, 1 );
	add_action( 'woocommerce_store_api_checkout_order_processed', 'nexxi_kids_guard_on_store_api_order_processed', 1, 1 );
	add_action( 'woocommerce_order_status_processing', 'nexxi_kids_guard_on_status_processing', 1, 2 );
	add_action( 'woocommerce_order_status_on-hold', 'nexxi_kids_guard_on_status_on_hold', 1, 2 );

	// Layer 3: Async Webhook Pre-Delivery Gate & Context Cleanup.
	add_action( 'woocommerce_deliver_webhook_async', 'nexxi_kids_guard_before_async_webhook_deliver', 1, 2 );
	add_action( 'woocommerce_webhook_delivery', 'nexxi_kids_guard_clear_webhook_delivery_context', 10, 5 );

	// Layer 4: One-time historical migrations & REST diagnostics.
	add_action( 'init', 'nexxi_kids_repair_historical_orders_15161_15235', 40 );
	add_action( 'init', 'nexxi_kids_repair_v1118_duplicated_orders_v1', 41 );
	add_action( 'rest_api_init', 'nexxi_kids_register_order_integrity_rest_route' );
}

if ( function_exists( 'add_filter' ) ) {
	// Layer 3: WooCommerce -> POS Pancake Webhook Invariant Gate, HTTP Abort & Payload Sanitizer.
	add_filter( 'woocommerce_webhook_should_deliver', 'nexxi_kids_guard_webhook_should_deliver', 10, 3 );
	add_filter( 'woocommerce_webhook_http_args', 'nexxi_kids_guard_webhook_http_args', 10, 3 );
	add_filter( 'pre_http_request', 'nexxi_kids_guard_abort_quarantined_webhook_http', 10, 3 );
	add_filter( 'woocommerce_webhook_payload', 'nexxi_kids_guard_webhook_payload', 20, 4 );
}
