<?php
/**
 * Order-linked rider GPS pings + customer/ops REST.
 *
 * @package XCIV_Courier_Core
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const XCIV_META_RIDER_LAT     = '_xciv_rider_lat';
const XCIV_META_RIDER_LNG     = '_xciv_rider_lng';
const XCIV_META_RIDER_PINGED  = '_xciv_rider_pinged_at';
const XCIV_META_ORDER_THREAD  = '_xciv_order_thread';
const XCIV_META_ASSIGNED_RID  = '_xciv_assigned_rider';

/**
 * Register tracking / dispatch REST routes.
 */
function xciv_core_tracking_register_routes(): void {
	register_rest_route(
		'xciv/v1',
		'/orders/(?P<id>\d+)/ping',
		array(
			'methods'             => 'POST',
			'callback'            => 'xciv_core_rest_rider_ping',
			'permission_callback' => 'xciv_core_rest_can_ops',
			'args'                => array(
				'id'  => array( 'required' => true ),
				'lat' => array( 'required' => true ),
				'lng' => array( 'required' => true ),
			),
		)
	);

	register_rest_route(
		'xciv/v1',
		'/orders/(?P<id>\d+)/track',
		array(
			'methods'             => 'GET',
			'callback'            => 'xciv_core_rest_order_track',
			'permission_callback' => 'xciv_core_rest_can_view_order',
		)
	);

	register_rest_route(
		'xciv/v1',
		'/orders/(?P<id>\d+)/status',
		array(
			'methods'             => 'POST',
			'callback'            => 'xciv_core_rest_set_status',
			'permission_callback' => 'xciv_core_rest_can_ops',
		)
	);

	register_rest_route(
		'xciv/v1',
		'/orders/(?P<id>\d+)/assign',
		array(
			'methods'             => 'POST',
			'callback'            => 'xciv_core_rest_assign_rider',
			'permission_callback' => 'xciv_core_rest_can_ops',
		)
	);

	register_rest_route(
		'xciv/v1',
		'/orders/(?P<id>\d+)/thread',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => 'xciv_core_rest_get_thread',
				'permission_callback' => 'xciv_core_rest_can_view_order',
			),
			array(
				'methods'             => 'POST',
				'callback'            => 'xciv_core_rest_post_thread',
				'permission_callback' => 'xciv_core_rest_can_view_order',
			),
		)
	);

	register_rest_route(
		'xciv/v1',
		'/dispatch',
		array(
			'methods'             => 'GET',
			'callback'            => 'xciv_core_rest_dispatch_queue',
			'permission_callback' => 'xciv_core_rest_can_ops',
		)
	);
}
add_action( 'rest_api_init', 'xciv_core_tracking_register_routes' );

/**
 * Ops permission (manage_woocommerce or manage_options).
 */
function xciv_core_rest_can_ops(): bool {
	return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
}

/**
 * Customer who owns the order, or ops.
 *
 * @param WP_REST_Request $request Request.
 */
function xciv_core_rest_can_view_order( WP_REST_Request $request ): bool {
	if ( xciv_core_rest_can_ops() ) {
		return true;
	}
	if ( ! is_user_logged_in() || ! function_exists( 'wc_get_order' ) ) {
		return false;
	}
	$order = wc_get_order( (int) $request['id'] );
	if ( ! $order instanceof WC_Order ) {
		return false;
	}
	return (int) $order->get_user_id() === get_current_user_id();
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|\WP_Error
 */
function xciv_core_rest_rider_ping( WP_REST_Request $request ) {
	if ( ! function_exists( 'wc_get_order' ) ) {
		return new WP_Error( 'xciv_no_woo', __( 'WooCommerce required.', 'xciv-courier-core' ), array( 'status' => 503 ) );
	}
	$order = wc_get_order( (int) $request['id'] );
	if ( ! $order instanceof WC_Order ) {
		return new WP_Error( 'xciv_no_order', __( 'Order not found.', 'xciv-courier-core' ), array( 'status' => 404 ) );
	}

	$lat = (float) $request->get_param( 'lat' );
	$lng = (float) $request->get_param( 'lng' );
	if ( abs( $lat ) > 90 || abs( $lng ) > 180 ) {
		return new WP_Error( 'xciv_bad_coords', __( 'Invalid coordinates.', 'xciv-courier-core' ), array( 'status' => 400 ) );
	}

	$now = current_time( 'mysql' );
	$order->update_meta_data( XCIV_META_RIDER_LAT, $lat );
	$order->update_meta_data( XCIV_META_RIDER_LNG, $lng );
	$order->update_meta_data( XCIV_META_RIDER_PINGED, $now );
	$order->save();

	return rest_ensure_response(
		array(
			'ok'       => true,
			'order_id' => $order->get_id(),
			'lat'      => $lat,
			'lng'      => $lng,
			'pinged'   => $now,
		)
	);
}

/**
 * Track payload for an order.
 *
 * @param WC_Order $order Order.
 * @return array<string, mixed>
 */
function xciv_core_order_track_payload( WC_Order $order ): array {
	$lat    = $order->get_meta( XCIV_META_RIDER_LAT, true );
	$lng    = $order->get_meta( XCIV_META_RIDER_LNG, true );
	$pinged = (string) $order->get_meta( XCIV_META_RIDER_PINGED, true );
	$status = function_exists( 'xciv_booking_get_status' ) ? xciv_booking_get_status( $order ) : '';

	$has_ping = $lat !== '' && $lng !== '' && is_numeric( $lat ) && is_numeric( $lng );

	return array(
		'order_id'   => $order->get_id(),
		'status'     => $status,
		'has_ping'   => $has_ping,
		'lat'        => $has_ping ? (float) $lat : null,
		'lng'        => $has_ping ? (float) $lng : null,
		'pinged_at'  => $pinged,
		'rider_id'   => (int) $order->get_meta( XCIV_META_ASSIGNED_RID, true ),
		'priority'   => (int) $order->get_meta( '_xciv_priority_rank', true ),
		'dedicated'  => (bool) $order->get_meta( '_xciv_dedicated_rider', true ),
	);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|\WP_Error
 */
function xciv_core_rest_order_track( WP_REST_Request $request ) {
	if ( ! function_exists( 'wc_get_order' ) ) {
		return new WP_Error( 'xciv_no_woo', __( 'WooCommerce required.', 'xciv-courier-core' ), array( 'status' => 503 ) );
	}
	$order = wc_get_order( (int) $request['id'] );
	if ( ! $order instanceof WC_Order ) {
		return new WP_Error( 'xciv_no_order', __( 'Order not found.', 'xciv-courier-core' ), array( 'status' => 404 ) );
	}
	return rest_ensure_response( xciv_core_order_track_payload( $order ) );
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|\WP_Error
 */
function xciv_core_rest_set_status( WP_REST_Request $request ) {
	if ( ! function_exists( 'wc_get_order' ) || ! function_exists( 'xciv_booking_set_status' ) ) {
		return new WP_Error( 'xciv_no_booking', __( 'Booking helpers unavailable.', 'xciv-courier-core' ), array( 'status' => 503 ) );
	}
	$order = wc_get_order( (int) $request['id'] );
	if ( ! $order instanceof WC_Order ) {
		return new WP_Error( 'xciv_no_order', __( 'Order not found.', 'xciv-courier-core' ), array( 'status' => 404 ) );
	}
	$status = sanitize_key( (string) $request->get_param( 'status' ) );
	$stages = function_exists( 'xciv_booking_status_stages' ) ? xciv_booking_status_stages() : array();
	if ( $status === '' || ! isset( $stages[ $status ] ) ) {
		return new WP_Error( 'xciv_bad_status', __( 'Unknown booking status.', 'xciv-courier-core' ), array( 'status' => 400 ) );
	}
	xciv_booking_set_status( $order, $status );
	return rest_ensure_response( xciv_core_order_track_payload( $order ) );
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|\WP_Error
 */
function xciv_core_rest_assign_rider( WP_REST_Request $request ) {
	if ( ! function_exists( 'wc_get_order' ) ) {
		return new WP_Error( 'xciv_no_woo', __( 'WooCommerce required.', 'xciv-courier-core' ), array( 'status' => 503 ) );
	}
	$order = wc_get_order( (int) $request['id'] );
	if ( ! $order instanceof WC_Order ) {
		return new WP_Error( 'xciv_no_order', __( 'Order not found.', 'xciv-courier-core' ), array( 'status' => 404 ) );
	}
	$rider_id = (int) $request->get_param( 'rider_id' );
	if ( $rider_id <= 0 ) {
		$rider_id = get_current_user_id();
	}
	$order->update_meta_data( XCIV_META_ASSIGNED_RID, $rider_id );
	$order->save();

	if ( function_exists( 'xciv_booking_get_status' ) && function_exists( 'xciv_booking_set_status' ) ) {
		$current = xciv_booking_get_status( $order );
		if ( in_array( $current, array( 'confirmed', '' ), true ) ) {
			xciv_booking_set_status( $order, 'assigned' );
		}
	}

	return rest_ensure_response( xciv_core_order_track_payload( $order ) );
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|\WP_Error
 */
function xciv_core_rest_get_thread( WP_REST_Request $request ) {
	if ( ! function_exists( 'wc_get_order' ) ) {
		return new WP_Error( 'xciv_no_woo', __( 'WooCommerce required.', 'xciv-courier-core' ), array( 'status' => 503 ) );
	}
	$order = wc_get_order( (int) $request['id'] );
	if ( ! $order instanceof WC_Order ) {
		return new WP_Error( 'xciv_no_order', __( 'Order not found.', 'xciv-courier-core' ), array( 'status' => 404 ) );
	}
	$thread = $order->get_meta( XCIV_META_ORDER_THREAD, true );
	if ( ! is_array( $thread ) ) {
		$thread = array();
	}
	return rest_ensure_response( array( 'messages' => array_values( $thread ) ) );
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|\WP_Error
 */
function xciv_core_rest_post_thread( WP_REST_Request $request ) {
	if ( ! function_exists( 'wc_get_order' ) ) {
		return new WP_Error( 'xciv_no_woo', __( 'WooCommerce required.', 'xciv-courier-core' ), array( 'status' => 503 ) );
	}
	$order = wc_get_order( (int) $request['id'] );
	if ( ! $order instanceof WC_Order ) {
		return new WP_Error( 'xciv_no_order', __( 'Order not found.', 'xciv-courier-core' ), array( 'status' => 404 ) );
	}
	$body = sanitize_textarea_field( (string) $request->get_param( 'message' ) );
	if ( $body === '' ) {
		return new WP_Error( 'xciv_empty', __( 'Message is empty.', 'xciv-courier-core' ), array( 'status' => 400 ) );
	}

	$thread = $order->get_meta( XCIV_META_ORDER_THREAD, true );
	if ( ! is_array( $thread ) ) {
		$thread = array();
	}
	$user = wp_get_current_user();
	$thread[] = array(
		'at'      => current_time( 'mysql' ),
		'user_id' => get_current_user_id(),
		'name'    => $user && $user->display_name ? $user->display_name : 'User',
		'role'    => xciv_core_rest_can_ops() ? 'ops' : 'customer',
		'message' => $body,
	);
	if ( count( $thread ) > 100 ) {
		$thread = array_slice( $thread, -100 );
	}
	$order->update_meta_data( XCIV_META_ORDER_THREAD, $thread );
	$order->save();

	return rest_ensure_response( array( 'messages' => array_values( $thread ) ) );
}

/**
 * Priority-sorted dispatch queue.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function xciv_core_rest_dispatch_queue( WP_REST_Request $request ) {
	unset( $request );
	return rest_ensure_response( array( 'orders' => xciv_core_dispatch_orders() ) );
}

/**
 * Active booking orders sorted by membership priority then created date.
 *
 * @return array<int, array<string, mixed>>
 */
function xciv_core_dispatch_orders(): array {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return array();
	}

	$orders = wc_get_orders(
		array(
			'status'  => array( 'wc-processing', 'wc-on-hold', 'wc-pending' ),
			'limit'   => 80,
			'orderby' => 'date',
			'order'   => 'ASC',
			'return'  => 'objects',
		)
	);

	$rows = array();
	foreach ( $orders as $order ) {
		if ( ! $order instanceof WC_Order ) {
			continue;
		}
		if ( function_exists( 'xciv_order_is_booking' ) && ! xciv_order_is_booking( $order ) ) {
			continue;
		}
		$status = function_exists( 'xciv_booking_get_status' ) ? xciv_booking_get_status( $order ) : $order->get_status();
		if ( in_array( $status, array( 'completed', 'cancelled' ), true ) ) {
			continue;
		}

		$user_id = (int) $order->get_user_id();
		$rank    = (int) $order->get_meta( '_xciv_priority_rank', true );
		if ( $rank <= 0 && function_exists( 'xciv_membership_priority_rank' ) ) {
			$rank = xciv_membership_priority_rank( $user_id );
		}
		if ( $rank <= 0 ) {
			$rank = 100;
		}

		$location = '';
		$service  = '';
		$start    = '';
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			if ( $item->get_meta( 'Location', true ) !== '' ) {
				$location = (string) $item->get_meta( 'Location', true );
			}
			if ( $item->get_meta( 'Service', true ) !== '' ) {
				$service = (string) $item->get_meta( 'Service', true );
			}
			if ( $item->get_meta( 'Start', true ) !== '' ) {
				$start = (string) $item->get_meta( 'Start', true );
			}
		}

		$family = function_exists( 'xciv_membership_family' ) ? xciv_membership_family( $user_id ) : '';

		$rows[] = array(
			'id'         => $order->get_id(),
			'status'     => $status,
			'priority'   => $rank,
			'family'     => $family,
			'dedicated'  => (bool) $order->get_meta( '_xciv_dedicated_rider', true ),
			'customer'   => $order->get_formatted_billing_full_name(),
			'phone'      => $order->get_billing_phone(),
			'service'    => $service,
			'location'   => $location,
			'start'      => $start,
			'created'    => $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0,
			'rider_id'   => (int) $order->get_meta( XCIV_META_ASSIGNED_RID, true ),
			'track'      => xciv_core_order_track_payload( $order ),
			'edit_url'   => admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' ),
		);
	}

	usort(
		$rows,
		static function ( array $a, array $b ): int {
			if ( $a['priority'] !== $b['priority'] ) {
				return $a['priority'] <=> $b['priority'];
			}
			return $a['created'] <=> $b['created'];
		}
	);

	return $rows;
}
