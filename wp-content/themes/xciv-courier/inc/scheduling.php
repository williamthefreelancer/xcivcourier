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
	$tz    = wp_timezone();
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
 * Count overlapping active booking orders for a hub/window.
 */
function xciv_booking_count_overlapping( int $start_ts, int $end_ts, string $hub_id = '', int $exclude_order_id = 0 ): int {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return 0;
	}

	$orders = wc_get_orders(
		array(
			'status' => array( 'wc-processing', 'wc-on-hold', 'wc-pending', 'wc-completed' ),
			'limit'  => 100,
			'return' => 'objects',
			'orderby'=> 'date',
			'order'  => 'DESC',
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
		}

		if ( $hub_id !== '' && $meta_hub !== '' ) {
			// Hub meta is a label; match loosely by id token.
			if ( stripos( $meta_hub, $hub_id ) === false && sanitize_title( $meta_hub ) !== $hub_id ) {
				// Still count global capacity when hub can't be matched cleanly.
			}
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
 * Whether a new booking window is available (capacity not exceeded).
 *
 * @return true|\WP_Error
 */
function xciv_booking_slot_available( string $start, string $end, string $hub_id = '', int $exclude_order_id = 0 ) {
	$window = xciv_booking_parse_window( $start, $end );
	if ( ! $window ) {
		return true; // Let price calc handle invalid windows.
	}

	$cap   = xciv_booking_slot_capacity( $hub_id );
	$count = xciv_booking_count_overlapping( $window[0], $window[1], $hub_id, $exclude_order_id );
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
