<?php
/**
 * Action Scheduler / WP-Cron helpers for membership jobs.
 *
 * Prefer WooCommerce Action Scheduler when present; fall back to wp_cron.
 *
 * @package XCIV_Courier
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedule a one-off action.
 *
 * @param string               $hook      Hook name.
 * @param int                  $timestamp Unix timestamp.
 * @param array<int|string,mixed> $args   Hook args.
 * @param string               $group     Action Scheduler group.
 */
function xciv_schedule_once( string $hook, int $timestamp, array $args = array(), string $group = 'xciv' ): bool {
	$hook = sanitize_key( $hook );
	if ( $hook === '' ) {
		return false;
	}
	if ( $timestamp <= time() ) {
		$timestamp = time() + 60;
	}

	if ( function_exists( 'as_has_scheduled_action' ) && function_exists( 'as_schedule_single_action' ) ) {
		if ( ! as_has_scheduled_action( $hook, $args, $group ) ) {
			as_schedule_single_action( $timestamp, $hook, $args, $group );
		}
		return true;
	}

	if ( ! wp_next_scheduled( $hook, $args ) ) {
		wp_schedule_single_event( $timestamp, $hook, $args );
	}

	return true;
}

/**
 * Schedule a recurring action.
 *
 * @param string               $hook             Hook name.
 * @param int                  $interval_seconds Interval.
 * @param array<int|string,mixed> $args          Hook args.
 * @param string               $group            AS group.
 * @param int                  $first_run        First run timestamp.
 */
function xciv_schedule_recurring( string $hook, int $interval_seconds, array $args = array(), string $group = 'xciv', int $first_run = 0 ): bool {
	$hook = sanitize_key( $hook );
	if ( $hook === '' ) {
		return false;
	}

	$interval_seconds = max( MINUTE_IN_SECONDS, $interval_seconds );
	$first_run        = $first_run > 0 ? $first_run : ( time() + HOUR_IN_SECONDS );

	if ( function_exists( 'as_has_scheduled_action' ) && function_exists( 'as_schedule_recurring_action' ) ) {
		if ( ! as_has_scheduled_action( $hook, $args, $group ) ) {
			as_schedule_recurring_action( $first_run, $interval_seconds, $hook, $args, $group );
		}
	}

	$wp_recurrence = $interval_seconds >= DAY_IN_SECONDS ? 'daily' : 'hourly';
	if ( ! wp_next_scheduled( $hook, $args ) ) {
		wp_schedule_event( $first_run, $wp_recurrence, $hook, $args );
	}

	return true;
}

/**
 * Clear scheduled actions for a hook + args.
 *
 * @param string               $hook  Hook.
 * @param array<int|string,mixed> $args Args.
 * @param string               $group AS group.
 */
function xciv_unschedule_all( string $hook, array $args = array(), string $group = 'xciv' ): void {
	$hook = sanitize_key( $hook );
	if ( $hook === '' ) {
		return;
	}
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( $hook, $args, $group );
	}
	wp_clear_scheduled_hook( $hook, $args );
}

/** Option key for concurrent booking capacity per hub (default 2). */
const XCIV_SLOT_CAPACITY_OPTION = 'xciv_booking_slot_capacity';

/** Soft hold TTL while customer completes checkout (seconds). */
const XCIV_SLOT_HOLD_TTL = 900;

/** Option storing active soft holds: hold_id => payload. */
const XCIV_SLOT_HOLDS_OPTION = 'xciv_booking_slot_holds';

/**
 * Max concurrent active bookings overlapping a window (per hub).
 */
function xciv_booking_slot_capacity( string $hub_id = '' ): int {
	$cap = (int) get_option( XCIV_SLOT_CAPACITY_OPTION, 2 );
	$cap = max( 1, $cap );

	/**
	 * Filter slot capacity.
	 *
	 * @param int    $cap    Capacity.
	 * @param string $hub_id Hub id.
	 */
	return (int) apply_filters( 'xciv_booking_slot_capacity', $cap, $hub_id );
}

/**
 * Parse booking start/end meta into timestamps (site timezone).
 *
 * @return array{0:int,1:int}|null
 */
function xciv_booking_parse_window( string $start, string $end ): ?array {
	$start = trim( $start );
	$end   = trim( $end );
	if ( $start === '' || $end === '' ) {
		return null;
	}
	$tz       = wp_timezone();
	$start_dt = date_create_immutable( $start, $tz );
	$end_dt   = date_create_immutable( $end, $tz );
	if ( ! $start_dt || ! $end_dt ) {
		$start_ts = strtotime( $start );
		$end_ts   = strtotime( $end );
		if ( ! $start_ts || ! $end_ts || $end_ts <= $start_ts ) {
			return null;
		}
		return array( $start_ts, $end_ts );
	}
	if ( $end_dt <= $start_dt ) {
		return null;
	}
	return array( $start_dt->getTimestamp(), $end_dt->getTimestamp() );
}

/**
 * Whether two hub identifiers refer to the same hub.
 */
function xciv_booking_hub_matches( string $needle_hub_id, string $stored_hub_id, string $stored_hub_label = '' ): bool {
	$needle = sanitize_key( $needle_hub_id );
	if ( $needle === '' ) {
		return true;
	}
	$stored_id = sanitize_key( $stored_hub_id );
	if ( $stored_id !== '' && $stored_id === $needle ) {
		return true;
	}
	$label = trim( $stored_hub_label );
	if ( $label === '' ) {
		return $stored_id === '';
	}
	if ( stripos( $label, $needle ) !== false ) {
		return true;
	}
	return sanitize_title( $label ) === $needle;
}

/**
 * @return array<string, array<string, mixed>>
 */
function xciv_booking_slot_holds_all(): array {
	$holds = get_option( XCIV_SLOT_HOLDS_OPTION, array() );
	if ( ! is_array( $holds ) ) {
		$holds = array();
	}
	$now     = time();
	$changed = false;
	foreach ( $holds as $id => $hold ) {
		if ( ! is_array( $hold ) || (int) ( $hold['expires'] ?? 0 ) < $now ) {
			unset( $holds[ $id ] );
			$changed = true;
		}
	}
	if ( $changed ) {
		update_option( XCIV_SLOT_HOLDS_OPTION, $holds, false );
	}
	return $holds;
}

/**
 * Count soft holds overlapping a window (excluding one hold id).
 */
function xciv_booking_count_holds( int $start_ts, int $end_ts, string $hub_id = '', string $exclude_hold_id = '' ): int {
	$count = 0;
	foreach ( xciv_booking_slot_holds_all() as $id => $hold ) {
		if ( $exclude_hold_id !== '' && (string) $id === $exclude_hold_id ) {
			continue;
		}
		$h_start = (int) ( $hold['start'] ?? 0 );
		$h_end   = (int) ( $hold['end'] ?? 0 );
		if ( $h_start <= 0 || $h_end <= $h_start ) {
			continue;
		}
		$hold_hub = sanitize_key( (string) ( $hold['hub_id'] ?? '' ) );
		if ( $hub_id !== '' && $hold_hub !== '' && $hold_hub !== sanitize_key( $hub_id ) ) {
			continue;
		}
		if ( $start_ts < $h_end && $end_ts > $h_start ) {
			++$count;
		}
	}
	return $count;
}

/**
 * Create or refresh a soft hold for checkout.
 *
 * @return string Hold id.
 */
function xciv_booking_slot_hold_create( int $start_ts, int $end_ts, string $hub_id = '', string $hold_id = '' ): string {
	$holds = xciv_booking_slot_holds_all();
	if ( $hold_id === '' || ! isset( $holds[ $hold_id ] ) ) {
		$hold_id = wp_generate_uuid4();
	}
	$holds[ $hold_id ] = array(
		'start'   => $start_ts,
		'end'     => $end_ts,
		'hub_id'  => sanitize_key( $hub_id ),
		'expires' => time() + XCIV_SLOT_HOLD_TTL,
	);
	update_option( XCIV_SLOT_HOLDS_OPTION, $holds, false );

	if ( function_exists( 'WC' ) && WC()->session ) {
		WC()->session->set( 'xciv_slot_hold_id', $hold_id );
	}

	return $hold_id;
}

/**
 * Release a soft hold.
 */
function xciv_booking_slot_hold_release( string $hold_id ): void {
	$hold_id = sanitize_text_field( $hold_id );
	if ( $hold_id === '' ) {
		return;
	}
	$holds = xciv_booking_slot_holds_all();
	if ( isset( $holds[ $hold_id ] ) ) {
		unset( $holds[ $hold_id ] );
		update_option( XCIV_SLOT_HOLDS_OPTION, $holds, false );
	}
	if ( function_exists( 'WC' ) && WC()->session && (string) WC()->session->get( 'xciv_slot_hold_id' ) === $hold_id ) {
		WC()->session->set( 'xciv_slot_hold_id', '' );
	}
}

/**
 * Count overlapping active booking orders for a hub/window.
 */
function xciv_booking_count_overlapping( int $start_ts, int $end_ts, string $hub_id = '', int $exclude_order_id = 0 ): int {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return 0;
	}

	$orders = wc_get_orders(
		array(
			'status'  => array( 'wc-processing', 'wc-on-hold', 'wc-pending' ),
			'limit'   => 500,
			'return'  => 'objects',
			'orderby' => 'date',
			'order'   => 'DESC',
		)
	);

	$count = 0;
	foreach ( $orders as $order ) {
		if ( ! $order instanceof WC_Order ) {
			continue;
		}
		if ( $exclude_order_id > 0 && (int) $order->get_id() === $exclude_order_id ) {
			continue;
		}
		if ( function_exists( 'xciv_order_is_booking' ) && ! xciv_order_is_booking( $order ) ) {
			continue;
		}
		if ( function_exists( 'xciv_booking_get_status' ) ) {
			$status = xciv_booking_get_status( $order );
			if ( in_array( $status, array( 'completed', 'cancelled' ), true ) ) {
				continue;
			}
		}

		$meta_start = '';
		$meta_end   = '';
		$meta_hub   = '';
		$meta_hub_id = (string) $order->get_meta( '_xciv_hub_id', true );
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			if ( $item->get_meta( 'Start', true ) !== '' ) {
				$meta_start = (string) $item->get_meta( 'Start', true );
			}
			if ( $item->get_meta( 'End', true ) !== '' ) {
				$meta_end = (string) $item->get_meta( 'End', true );
			}
			if ( $item->get_meta( 'Service hub', true ) !== '' ) {
				$meta_hub = (string) $item->get_meta( 'Service hub', true );
			}
			if ( $item->get_meta( '_xciv_hub_id', true ) !== '' ) {
				$meta_hub_id = (string) $item->get_meta( '_xciv_hub_id', true );
			}
		}

		if ( $hub_id !== '' && ! xciv_booking_hub_matches( $hub_id, $meta_hub_id, $meta_hub ) ) {
			continue;
		}

		$window = xciv_booking_parse_window( $meta_start, $meta_end );
		if ( ! $window ) {
			continue;
		}
		// Overlap if start < other_end && end > other_start.
		if ( $start_ts < $window[1] && $end_ts > $window[0] ) {
			++$count;
		}
	}

	return $count;
}

/**
 * Occupancy = paid/pending orders + active soft holds.
 */
function xciv_booking_slot_occupancy( int $start_ts, int $end_ts, string $hub_id = '', int $exclude_order_id = 0, string $exclude_hold_id = '' ): int {
	return xciv_booking_count_overlapping( $start_ts, $end_ts, $hub_id, $exclude_order_id )
		+ xciv_booking_count_holds( $start_ts, $end_ts, $hub_id, $exclude_hold_id );
}

/**
 * Whether a new booking window is available (capacity not exceeded).
 *
 * @return true|\WP_Error
 */
function xciv_booking_slot_available( string $start, string $end, string $hub_id = '', int $exclude_order_id = 0, string $exclude_hold_id = '' ) {
	$window = xciv_booking_parse_window( $start, $end );
	if ( ! $window ) {
		return true; // Let price calc handle invalid windows.
	}

	$cap   = xciv_booking_slot_capacity( $hub_id );
	$count = xciv_booking_slot_occupancy( $window[0], $window[1], $hub_id, $exclude_order_id, $exclude_hold_id );
	if ( $count >= $cap ) {
		return new WP_Error(
			'xciv_slot_full',
			__( 'That time window is fully booked. Pick another slot.', 'xciv-courier' ),
			array(
				'capacity' => $cap,
				'count'    => $count,
			)
		);
	}

	return true;
}

/**
 * AJAX: check whether a start/end window has remaining capacity.
 */
function xciv_booking_ajax_slot_check(): void {
	check_ajax_referer( 'xciv_booking', 'nonce' );

	$start  = sanitize_text_field( wp_unslash( (string) ( $_POST['start'] ?? '' ) ) );
	$end    = sanitize_text_field( wp_unslash( (string) ( $_POST['end'] ?? '' ) ) );
	$hub_id = sanitize_key( wp_unslash( (string) ( $_POST['hub_id'] ?? '' ) ) );

	$window = xciv_booking_parse_window( $start, $end );
	if ( ! $window ) {
		wp_send_json_success(
			array(
				'available' => true,
				'pending'   => true,
				'message'   => '',
			)
		);
	}

	$exclude_hold = '';
	if ( function_exists( 'WC' ) && WC()->session ) {
		$exclude_hold = (string) WC()->session->get( 'xciv_slot_hold_id' );
	}

	$cap   = xciv_booking_slot_capacity( $hub_id );
	$count = xciv_booking_slot_occupancy( $window[0], $window[1], $hub_id, 0, $exclude_hold );
	$left  = max( 0, $cap - $count );

	if ( $left <= 0 ) {
		wp_send_json_success(
			array(
				'available' => false,
				'capacity'  => $cap,
				'count'     => $count,
				'remaining' => 0,
				'message'   => __( 'That time window is fully booked. Pick another slot.', 'xciv-courier' ),
			)
		);
	}

	wp_send_json_success(
		array(
			'available' => true,
			'capacity'  => $cap,
			'count'     => $count,
			'remaining' => $left,
			'message'   => sprintf(
				/* translators: %d: remaining slots */
				_n( '%d slot left in this window.', '%d slots left in this window.', $left, 'xciv-courier' ),
				$left
			),
		)
	);
}
add_action( 'wp_ajax_xciv_slot_check', 'xciv_booking_ajax_slot_check' );
add_action( 'wp_ajax_nopriv_xciv_slot_check', 'xciv_booking_ajax_slot_check' );

/**
 * Drop soft hold once the order is created / paid / cancelled.
 *
 * @param mixed $order_id Order id.
 */
function xciv_booking_slot_hold_on_order( $order_id ): void {
	if ( ! function_exists( 'WC' ) || ! WC()->session ) {
		return;
	}
	$hold_id = (string) WC()->session->get( 'xciv_slot_hold_id' );
	if ( $hold_id !== '' ) {
		xciv_booking_slot_hold_release( $hold_id );
	}
}
add_action( 'woocommerce_checkout_order_processed', 'xciv_booking_slot_hold_on_order', 30 );
add_action( 'woocommerce_thankyou', 'xciv_booking_slot_hold_on_order', 5 );
