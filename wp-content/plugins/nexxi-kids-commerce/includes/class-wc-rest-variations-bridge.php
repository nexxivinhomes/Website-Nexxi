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
	const VERSION = '1.0.0';

	/**
	 * Tracks request object hashes whose variation query was expanded.
	 *
	 * @var array<string, array<string, int>>
	 */
	private static $expanded_requests = array();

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
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'normalize_pagination_headers' ), 20, 3 );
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
}
