<?php
/**
 * Unlimited WooCommerce REST API Product Variations Bridge.
 *
 * Ensures Pancake POS and other WooCommerce REST clients requesting page 1
 * with per_page >= 100 receive all variations of a variable product in a
 * single response (bypassing the default 100-item REST API cap) and keeps
 * pagination headers consistent (X-WP-TotalPages: 1, no rel="next" Link).
 *
 * Compatible with PHP 7.4 - 8.4+ and WooCommerce REST API v1 - v3.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Nexxi_WC_REST_Variations_Bridge {
	const VERSION = '1.1.0';

	/**
	 * Tracks request object hashes whose variation query was expanded.
	 *
	 * @var array<string, array<string, int>>
	 */
	private static $expanded_requests = array();

	/**
	 * Tracks parent product timestamps & merchandising state before stock-only REST writes
	 * so pure inventory syncs from external POS webhooks do not churn product-sitemap.xml <lastmod>.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static $lastmod_snapshots = array();

	/**
	 * Register WordPress / WooCommerce REST API hooks.
	 */
	public static function init() {
		if ( defined( 'NEXXI_DISABLE_UNLIMITED_WC_VARIATIONS' ) && NEXXI_DISABLE_UNLIMITED_WC_VARIATIONS ) {
			return;
		}

		add_filter( 'rest_product_variation_collection_params', array( __CLASS__, 'unlimit_collection_per_page' ), 20, 1 );
		add_filter( 'woocommerce_rest_product_variation_object_query', array( __CLASS__, 'expand_variation_query' ), 20, 2 );
		add_filter( 'woocommerce_rest_product_variation_query', array( __CLASS__, 'expand_variation_query' ), 20, 2 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'snapshot_parent_lastmod_before_rest_write' ), 20, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'normalize_pagination_headers' ), 20, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'restore_parent_lastmod_after_rest_write' ), 25, 3 );
	}

	/**
	 * Remove the hard `maximum: 100` schema constraint on `per_page` for product variations
	 * so REST clients requesting per_page > 100 do not trigger `rest_invalid_param`.
	 *
	 * @param array<string, mixed> $params Collection query parameters.
	 * @return array<string, mixed>
	 */
	public static function unlimit_collection_per_page( $params ) {
		if ( isset( $params['per_page'] ) && is_array( $params['per_page'] ) ) {
			unset( $params['per_page']['maximum'] );
		}
		return $params;
	}

	/**
	 * Expand `posts_per_page` to the product's full variation count when a GET request
	 * targets `/wc/v1..v3/products/{id}/variations` on page 1 with `per_page >= 100`
	 * and without explicit `offset` or `include` slicing.
	 *
	 * @param array<string, mixed> $args    WP_Query arguments prepared by WooCommerce.
	 * @param WP_REST_Request      $request Incoming REST request.
	 * @return array<string, mixed>
	 */
	public static function expand_variation_query( $args, $request ) {
		if ( ! ( $request instanceof WP_REST_Request ) ) {
			return $args;
		}
		if ( 'GET' !== strtoupper( (string) $request->get_method() ) ) {
			return $args;
		}

		$route = (string) $request->get_route();
		if ( 1 !== preg_match( '#^/wc/v[1-3]/products/(\d+)/variations/?$#i', $route, $matches ) ) {
			return $args;
		}

		if ( ! apply_filters( 'nexxi_wc_rest_unlimited_variations_enabled', true, $request ) ) {
			return $args;
		}

		$page = max( 1, (int) $request->get_param( 'page' ) );
		if ( $page > 1 ) {
			return $args;
		}

		$req_per_page = (int) $request->get_param( 'per_page' );
		if ( $req_per_page < 100 ) {
			return $args;
		}

		$offset  = $request->get_param( 'offset' );
		$include = $request->get_param( 'include' );
		if ( ! empty( $offset ) || ! empty( $include ) ) {
			return $args;
		}

		$product_id = (int) $matches[1];
		if ( $product_id <= 0 ) {
			return $args;
		}

		global $wpdb;
		$exact_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'product_variation'",
				$product_id
			)
		);

		$current_limit = isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : 100;
		if ( $exact_count > $current_limit ) {
			$args['posts_per_page'] = $exact_count;
			$args['paged']          = 1;

			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged
			}

			self::$expanded_requests[ spl_object_hash( $request ) ] = array(
				'product_id'     => $product_id,
				'expanded_limit' => $exact_count,
			);
		}

		return $args;
	}

	/**
	 * Ensure pagination headers reflect that all variations were returned on page 1
	 * (`X-WP-TotalPages: 1` and strip any `rel="next"` entry from the `Link` header).
	 *
	 * @param WP_HTTP_Response $response Response object.
	 * @param WP_REST_Server   $server   REST server instance.
	 * @param WP_REST_Request  $request  Incoming REST request.
	 * @return WP_HTTP_Response
	 */
	public static function normalize_pagination_headers( $response, $server, $request ) {
		if ( ! ( $response instanceof WP_REST_Response ) || ! ( $request instanceof WP_REST_Request ) ) {
			return $response;
		}

		$hash = spl_object_hash( $request );
		if ( ! isset( self::$expanded_requests[ $hash ] ) ) {
			return $response;
		}
		unset( self::$expanded_requests[ $hash ] );

		$data    = $response->get_data();
		$headers = $response->get_headers();
		if ( ! is_array( $data ) ) {
			return $response;
		}

		$returned_count = count( $data );
		$total          = isset( $headers['X-WP-Total'] ) ? (int) $headers['X-WP-Total'] : $returned_count;

		if ( $returned_count >= $total ) {
			$response->header( 'X-WP-Total', (string) max( $total, $returned_count ) );
			$response->header( 'X-WP-TotalPages', '1' );

			if ( isset( $headers['Link'] ) && is_string( $headers['Link'] ) && false !== stripos( $headers['Link'], 'rel="next"' ) ) {
				$parts     = explode( ',', $headers['Link'] );
				$remaining = array();
				foreach ( $parts as $part ) {
					$part = trim( $part );
					if ( '' !== $part && false === stripos( $part, 'rel="next"' ) ) {
						$remaining[] = $part;
					}
				}
				if ( empty( $remaining ) ) {
					$response->remove_header( 'Link' );
				} else {
					$response->header( 'Link', implode( ', ', $remaining ) );
				}
			}
		}

		return $response;
	}

	/**
	 * Check whether an incoming REST write payload only carries inventory/stock fields.
	 *
	 * @param array<string, mixed> $payload            Decoded JSON / body params.
	 * @param bool                 $is_variation_route True when route targets /variations or /variations/batch.
	 * @return bool
	 */
	private static function is_stock_only_rest_payload( array $payload, $is_variation_route ) {
		if ( empty( $payload ) ) {
			return false;
		}

		$stock_keys = array( 'stock_quantity', 'manage_stock', 'stock_status', 'backorders', 'low_stock_amount' );
		$meta_keys  = array( 'id', 'context', 'sku', 'regular_price', 'sale_price', 'price' );

		if ( $is_variation_route ) {
			// Batch endpoint: allow only when there are no creates/deletes and updates carry stock updates without content/image/attribute mutations.
			if ( isset( $payload['create'] ) || isset( $payload['update'] ) || isset( $payload['delete'] ) ) {
				if ( ! empty( $payload['create'] ) || ! empty( $payload['delete'] ) ) {
					return false;
				}
				if ( empty( $payload['update'] ) || ! is_array( $payload['update'] ) ) {
					return false;
				}
				$allowed = array_merge( $stock_keys, $meta_keys );
				foreach ( $payload['update'] as $item ) {
					if ( ! is_array( $item ) ) {
						return false;
					}
					$has_stock = false;
					foreach ( array_keys( $item ) as $k ) {
						if ( in_array( (string) $k, $stock_keys, true ) ) {
							$has_stock = true;
						}
						if ( ! in_array( (string) $k, $allowed, true ) ) {
							return false;
						}
					}
					if ( ! $has_stock ) {
						return false;
					}
				}
				return true;
			}

			$allowed   = array_merge( $stock_keys, $meta_keys );
			$has_stock = false;
			foreach ( array_keys( $payload ) as $k ) {
				if ( in_array( (string) $k, $stock_keys, true ) ) {
					$has_stock = true;
				}
				if ( ! in_array( (string) $k, $allowed, true ) ) {
					return false;
				}
			}
			return $has_stock;
		}

		// Parent product route `/wc/v[1-3]/products/{id}`: strictly only stock fields (no content/price/image/taxonomy keys).
		$parent_allowed = array_merge( $stock_keys, array( 'id', 'context' ) );
		$has_stock      = false;
		foreach ( array_keys( $payload ) as $k ) {
			if ( in_array( (string) $k, $stock_keys, true ) ) {
				$has_stock = true;
			}
			if ( ! in_array( (string) $k, $parent_allowed, true ) ) {
				return false;
			}
		}
		return $has_stock;
	}

	/**
	 * Snapshot parent product `post_modified`, `post_modified_gmt`, `_stock_status`, `_price`, and `post_title`
	 * before WooCommerce processes a stock-only REST write (`PUT`/`POST`/`PATCH`) on `/products/{id}/variations*`
	 * or `/products/{id}`.
	 *
	 * @param mixed           $result  Pre-dispatch result (unchanged).
	 * @param WP_REST_Server  $server  REST server instance.
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return mixed
	 */
	public static function snapshot_parent_lastmod_before_rest_write( $result, $server, $request ) {
		if ( ! ( $request instanceof WP_REST_Request ) ) {
			return $result;
		}
		$method = strtoupper( (string) $request->get_method() );
		if ( ! in_array( $method, array( 'PUT', 'POST', 'PATCH' ), true ) ) {
			return $result;
		}

		$route              = (string) $request->get_route();
		$product_id         = 0;
		$is_variation_route = false;

		if ( 1 === preg_match( '#^/wc/v[1-3]/products/(\d+)/variations(?:/(?:\d+|batch))?/?$#i', $route, $m ) ) {
			$product_id         = (int) $m[1];
			$is_variation_route = true;
		} elseif ( 1 === preg_match( '#^/wc/v[1-3]/products/(\d+)/?$#i', $route, $m ) ) {
			$product_id         = (int) $m[1];
			$is_variation_route = false;
		} else {
			return $result;
		}

		if ( $product_id <= 0 ) {
			return $result;
		}

		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) || empty( $payload ) ) {
			$payload = $request->get_body_params();
		}
		if ( ! is_array( $payload ) || ! self::is_stock_only_rest_payload( $payload, $is_variation_route ) ) {
			return $result;
		}

		$parent = get_post( $product_id );
		if ( ! ( $parent instanceof WP_Post ) || 'product' !== $parent->post_type ) {
			return $result;
		}

		global $wpdb;
		$var_count = 0;
		if ( $wpdb instanceof wpdb ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$var_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'product_variation'",
					$product_id
				)
			);
		}

		self::$lastmod_snapshots[ spl_object_hash( $request ) ] = array(
			'product_id'        => $product_id,
			'post_modified'     => (string) $parent->post_modified,
			'post_modified_gmt' => (string) $parent->post_modified_gmt,
			'post_title'        => (string) $parent->post_title,
			'stock_status'      => (string) get_post_meta( $product_id, '_stock_status', true ),
			'price'             => (string) get_post_meta( $product_id, '_price', true ),
			'regular_price'     => (string) get_post_meta( $product_id, '_regular_price', true ),
			'sale_price'        => (string) get_post_meta( $product_id, '_sale_price', true ),
			'var_count'         => $var_count,
		);

		return $result;
	}

	/**
	 * Restore parent product `post_modified`, `post_modified_gmt`, and `wp_yoast_indexable.object_last_modified`
	 * after a stock-only REST write when `_stock_status`, `_price`, `post_title`, and variation count did not change.
	 *
	 * @param WP_HTTP_Response $response Response object.
	 * @param WP_REST_Server   $server   REST server instance.
	 * @param WP_REST_Request  $request  Incoming REST request.
	 * @return WP_HTTP_Response
	 */
	public static function restore_parent_lastmod_after_rest_write( $response, $server, $request ) {
		if ( ! ( $request instanceof WP_REST_Request ) ) {
			return $response;
		}

		$hash = spl_object_hash( $request );
		if ( ! isset( self::$lastmod_snapshots[ $hash ] ) ) {
			return $response;
		}
		$snap = self::$lastmod_snapshots[ $hash ];
		unset( self::$lastmod_snapshots[ $hash ] );

		$product_id = (int) $snap['product_id'];
		if ( $product_id <= 0 || '' === $snap['post_modified'] || '' === $snap['post_modified_gmt'] ) {
			return $response;
		}

		clean_post_cache( $product_id );
		$parent = get_post( $product_id );
		if ( ! ( $parent instanceof WP_Post ) || 'product' !== $parent->post_type ) {
			return $response;
		}

		global $wpdb;
		$cur_var_count = (int) $snap['var_count'];
		if ( $wpdb instanceof wpdb ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$cur_var_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'product_variation'",
					$product_id
				)
			);
		}

		$unchanged = (
			(string) $parent->post_title === (string) $snap['post_title']
			&& (string) get_post_meta( $product_id, '_stock_status', true ) === (string) $snap['stock_status']
			&& (string) get_post_meta( $product_id, '_price', true ) === (string) $snap['price']
			&& (string) get_post_meta( $product_id, '_regular_price', true ) === (string) $snap['regular_price']
			&& (string) get_post_meta( $product_id, '_sale_price', true ) === (string) $snap['sale_price']
			&& $cur_var_count === (int) $snap['var_count']
		);

		if ( $unchanged && ( $wpdb instanceof wpdb ) ) {
			if ( (string) $parent->post_modified !== (string) $snap['post_modified'] || (string) $parent->post_modified_gmt !== (string) $snap['post_modified_gmt'] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->update(
					$wpdb->posts,
					array(
						'post_modified'     => $snap['post_modified'],
						'post_modified_gmt' => $snap['post_modified_gmt'],
					),
					array( 'ID' => $product_id ),
					array( '%s', '%s' ),
					array( '%d' )
				);
			}

			$idx_table = $wpdb->prefix . 'yoast_indexable';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $idx_table ) ) === $idx_table ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->update(
					$idx_table,
					array( 'object_last_modified' => $snap['post_modified_gmt'] ),
					array(
						'object_id'   => $product_id,
						'object_type' => 'post',
					),
					array( '%s' ),
					array( '%d', '%s' )
				);
			}

			clean_post_cache( $product_id );
		}

		return $response;
	}
}
