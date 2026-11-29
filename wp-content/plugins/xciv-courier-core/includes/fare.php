<?php
/**
 * Live delivery fare engine — Distance Matrix / haversine, tiers, geofences, fixed locations.
 *
 * @package XCIV_Courier_Core
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default fare + geofence settings.
 *
 * @return array<string, mixed>
 */
function xciv_fare_default_settings(): array {
	return array(
		'google_maps_key'   => '',
		'prefer_live'       => true,
		'base'              => 5.0,
		'per_mile'          => 1.5,
		'per_minute'        => 0.0,
		'min_fee'           => 8.0,
		'free_radius_miles' => 10.0,
		'max_radius_miles'  => 18.0,
		'use_tiers'         => false,
		'tiers'             => array(
			array(
				'from'     => 0,
				'to'       => 10,
				'per_mile' => 1.5,
			),
			array(
				'from'     => 10,
				'to'       => 15,
				'per_mile' => 1.3,
			),
			array(
				'from'     => 15,
				'to'       => 0,
				'per_mile' => 1.0,
			),
		),
		'cache_ttl'         => DAY_IN_SECONDS,
		'geofences'         => array(
			array(
				'id'      => 'free_hub_radius',
				'label'   => 'Free within hub radius',
				'enabled' => true,
				'mode'    => 'free_radius',
			),
		),
	);
}

/**
 * Fare settings merged from Core option + wp-config key.
 *
 * @return array<string, mixed>
 */
function xciv_fare_settings(): array {
	$defaults = xciv_fare_default_settings();
	$stored   = array();

	if ( function_exists( 'xciv_core_settings' ) ) {
		$all = xciv_core_settings();
		if ( isset( $all['fare'] ) && is_array( $all['fare'] ) ) {
			$stored = $all['fare'];
		}
	}

	$fare = wp_parse_args( $stored, $defaults );

	if ( defined( 'XCIV_GOOGLE_MAPS_KEY' ) && XCIV_GOOGLE_MAPS_KEY ) {
		$fare['google_maps_key'] = (string) XCIV_GOOGLE_MAPS_KEY;
	}

	if ( ! is_array( $fare['tiers'] ?? null ) ) {
		$fare['tiers'] = $defaults['tiers'];
	}
	if ( ! is_array( $fare['geofences'] ?? null ) ) {
		$fare['geofences'] = $defaults['geofences'];
	}

	$fare['base']              = max( 0, (float) $fare['base'] );
	$fare['per_mile']          = max( 0, (float) $fare['per_mile'] );
	$fare['per_minute']        = max( 0, (float) $fare['per_minute'] );
	$fare['min_fee']           = max( 0, (float) $fare['min_fee'] );
	$fare['free_radius_miles'] = max( 0, (float) $fare['free_radius_miles'] );
	$fare['max_radius_miles']  = max( 1, (float) $fare['max_radius_miles'] );
	$fare['use_tiers']         = ! empty( $fare['use_tiers'] );
	$fare['prefer_live']       = ! empty( $fare['prefer_live'] );
	$fare['cache_ttl']         = max( 60, (int) $fare['cache_ttl'] );
	$fare['google_maps_key']   = sanitize_text_field( (string) $fare['google_maps_key'] );

	return $fare;
}

/**
 * Sanitize fare settings from admin POST.
 *
 * @param mixed $input Raw fare input.
 * @return array<string, mixed>
 */
function xciv_fare_sanitize_settings( $input ): array {
	$defaults = xciv_fare_default_settings();
	$input    = is_array( $input ) ? $input : array();
	$out      = $defaults;

	$out['google_maps_key']   = sanitize_text_field( (string) ( $input['google_maps_key'] ?? '' ) );
	$out['prefer_live']       = ! empty( $input['prefer_live'] );
	$out['base']              = max( 0, (float) ( $input['base'] ?? $defaults['base'] ) );
	$out['per_mile']          = max( 0, (float) ( $input['per_mile'] ?? $defaults['per_mile'] ) );
	$out['per_minute']        = max( 0, (float) ( $input['per_minute'] ?? $defaults['per_minute'] ) );
	$out['min_fee']           = max( 0, (float) ( $input['min_fee'] ?? $defaults['min_fee'] ) );
	$out['free_radius_miles'] = max( 0, (float) ( $input['free_radius_miles'] ?? $defaults['free_radius_miles'] ) );
	$out['max_radius_miles']  = max( 1, (float) ( $input['max_radius_miles'] ?? $defaults['max_radius_miles'] ) );
	$out['use_tiers']         = ! empty( $input['use_tiers'] );
	$out['cache_ttl']         = max( 60, (int) ( $input['cache_ttl'] ?? $defaults['cache_ttl'] ) );

	$tiers_in = isset( $input['tiers'] ) && is_array( $input['tiers'] ) ? $input['tiers'] : $defaults['tiers'];
	$tiers    = array();
	foreach ( $tiers_in as $tier ) {
		if ( ! is_array( $tier ) ) {
			continue;
		}
		$tiers[] = array(
			'from'     => max( 0, (float) ( $tier['from'] ?? 0 ) ),
			'to'       => max( 0, (float) ( $tier['to'] ?? 0 ) ),
			'per_mile' => max( 0, (float) ( $tier['per_mile'] ?? 0 ) ),
		);
	}
	$out['tiers'] = $tiers !== array() ? $tiers : $defaults['tiers'];

	$geo_in = isset( $input['geofences'] ) && is_array( $input['geofences'] ) ? $input['geofences'] : $defaults['geofences'];
	$geos   = array();
	foreach ( $geo_in as $rule ) {
		if ( ! is_array( $rule ) ) {
			continue;
		}
		$mode = sanitize_key( (string) ( $rule['mode'] ?? 'surcharge' ) );
		if ( ! in_array( $mode, array( 'free_radius', 'fixed', 'surcharge', 'multiplier' ), true ) ) {
			$mode = 'surcharge';
		}
		$label = sanitize_text_field( (string) ( $rule['label'] ?? '' ) );
		// Skip blank "add zone" drafts that were not enabled.
		if ( $mode !== 'free_radius' && $label === '' && empty( $rule['enabled'] ) ) {
			continue;
		}
		$id = sanitize_key( (string) ( $rule['id'] ?? '' ) );
		if ( $id === '' ) {
			$id = 'zone_' . substr( md5( $label . (string) ( $rule['center_lat'] ?? '' ) . (string) ( $rule['center_lng'] ?? '' ) ), 0, 8 );
		}
		$direction = sanitize_key( (string) ( $rule['direction'] ?? 'anywhere_to_zone' ) );
		if ( ! in_array( $direction, array( 'origin_to_dest', 'both', 'anywhere_to_zone', 'zone_to_anywhere' ), true ) ) {
			$direction = 'anywhere_to_zone';
		}
		$shape = sanitize_key( (string) ( $rule['shape'] ?? 'circle' ) );
		if ( ! in_array( $shape, array( 'circle', 'polygon' ), true ) ) {
			$shape = 'circle';
		}

		$entry = array(
			'id'        => $id,
			'label'     => $label !== '' ? $label : $id,
			'enabled'   => ! empty( $rule['enabled'] ) || $mode === 'free_radius',
			'mode'      => $mode,
			'amount'    => (float) ( $rule['amount'] ?? 0 ),
			'direction' => $direction,
			'shape'     => $shape,
		);

		if ( $mode !== 'free_radius' ) {
			$entry['center_lat']   = (float) ( $rule['center_lat'] ?? 0 );
			$entry['center_lng']   = (float) ( $rule['center_lng'] ?? 0 );
			$entry['radius_miles'] = max( 0.1, (float) ( $rule['radius_miles'] ?? 3 ) );
			$poly_in               = isset( $rule['polygon'] ) && is_array( $rule['polygon'] ) ? $rule['polygon'] : array();
			$poly                  = array();
			foreach ( $poly_in as $pt ) {
				if ( ! is_array( $pt ) || ! isset( $pt['lat'], $pt['lng'] ) ) {
					continue;
				}
				$poly[] = array(
					'lat' => (float) $pt['lat'],
					'lng' => (float) $pt['lng'],
				);
			}
			$entry['polygon'] = $poly;
		}

		$geos[] = $entry;
	}

	// Always keep the free-radius rule present.
	$has_free = false;
	foreach ( $geos as $g ) {
		if ( ( $g['mode'] ?? '' ) === 'free_radius' ) {
			$has_free = true;
			break;
		}
	}
	if ( ! $has_free ) {
		array_unshift(
			$geos,
			array(
				'id'      => 'free_hub_radius',
				'label'   => 'Free within hub radius',
				'enabled' => true,
				'mode'    => 'free_radius',
			)
		);
	}
	$out['geofences'] = $geos;

	return $out;
}

/**
 * Great-circle distance in miles.
 */
function xciv_fare_haversine_miles( float $lat1, float $lng1, float $lat2, float $lng2 ): float {
	$earth = 3958.7613;
	$d_lat = deg2rad( $lat2 - $lat1 );
	$d_lng = deg2rad( $lng2 - $lng1 );
	$a     = sin( $d_lat / 2 ) ** 2
		+ cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $d_lng / 2 ) ** 2;
	return $earth * ( 2 * atan2( sqrt( $a ), sqrt( 1 - $a ) ) );
}

/**
 * Point-in-circle using miles radius.
 */
function xciv_fare_point_in_circle( float $lat, float $lng, float $center_lat, float $center_lng, float $radius_miles ): bool {
	return xciv_fare_haversine_miles( $lat, $lng, $center_lat, $center_lng ) <= $radius_miles;
}

/**
 * Ray-casting point-in-polygon.
 *
 * @param float                            $lat Latitude.
 * @param float                            $lng Longitude.
 * @param array<int, array{lat:float,lng:float}> $polygon Vertices.
 */
function xciv_fare_point_in_polygon( float $lat, float $lng, array $polygon ): bool {
	$n = count( $polygon );
	if ( $n < 3 ) {
		return false;
	}
	$inside = false;
	for ( $i = 0, $j = $n - 1; $i < $n; $j = $i++ ) {
		$yi = (float) $polygon[ $i ]['lat'];
		$xi = (float) $polygon[ $i ]['lng'];
		$yj = (float) $polygon[ $j ]['lat'];
		$xj = (float) $polygon[ $j ]['lng'];
		$intersect = ( ( $yi > $lat ) !== ( $yj > $lat ) )
			&& ( $lng < ( $xj - $xi ) * ( $lat - $yi ) / ( ( $yj - $yi ) ?: 1e-12 ) + $xi );
		if ( $intersect ) {
			$inside = ! $inside;
		}
	}
	return $inside;
}

/**
 * Whether a lat/lng sits inside a geofence rule shape.
 *
 * @param array<string, mixed> $rule Geofence rule.
 */
function xciv_fare_point_in_rule( float $lat, float $lng, array $rule ): bool {
	$shape = (string) ( $rule['shape'] ?? 'circle' );
	if ( $shape === 'polygon' && ! empty( $rule['polygon'] ) && is_array( $rule['polygon'] ) ) {
		return xciv_fare_point_in_polygon( $lat, $lng, $rule['polygon'] );
	}
	return xciv_fare_point_in_circle(
		$lat,
		$lng,
		(float) ( $rule['center_lat'] ?? 0 ),
		(float) ( $rule['center_lng'] ?? 0 ),
		(float) ( $rule['radius_miles'] ?? 0 )
	);
}

/**
 * Fixed pickup locations = public hubs.
 *
 * @return array<int, array{id:string,label:string,zip:string,lat:float,lng:float,role:string}>
 */
function xciv_fare_fixed_pickups(): array {
	$out = array();
	$hubs = function_exists( 'xciv_core_public_hubs' ) ? xciv_core_public_hubs() : array();
	foreach ( $hubs as $hub ) {
		if ( ! is_array( $hub ) || empty( $hub['id'] ) ) {
			continue;
		}
		if ( isset( $hub['pickup_enabled'] ) && empty( $hub['pickup_enabled'] ) ) {
			continue;
		}
		$out[] = array(
			'id'    => (string) $hub['id'],
			'label' => (string) ( $hub['label'] ?? $hub['id'] ),
			'zip'   => (string) ( $hub['zip'] ?? '' ),
			'lat'   => (float) ( $hub['lat'] ?? 0 ),
			'lng'   => (float) ( $hub['lng'] ?? 0 ),
			'role'  => 'pickup',
		);
	}
	return $out;
}

/**
 * Fixed drop-off locations = curated venues with coordinates.
 *
 * @return array<int, array{id:string,label:string,address:string,lat:float,lng:float,role:string,area:string}>
 */
function xciv_fare_fixed_dropoffs(): array {
	$out = array();
	if ( ! function_exists( 'xciv_booking_all_venues' ) ) {
		return $out;
	}
	foreach ( xciv_booking_all_venues() as $venue ) {
		if ( ! is_array( $venue ) || empty( $venue['id'] ) ) {
			continue;
		}
		$lat = isset( $venue['lat'] ) ? (float) $venue['lat'] : 0.0;
		$lng = isset( $venue['lng'] ) ? (float) $venue['lng'] : 0.0;
		if ( $lat === 0.0 && $lng === 0.0 ) {
			continue;
		}
		$out[] = array(
			'id'      => (string) $venue['id'],
			'label'   => (string) ( $venue['name'] ?? $venue['id'] ),
			'address' => (string) ( $venue['address'] ?? '' ),
			'area'    => (string) ( $venue['area'] ?? '' ),
			'lat'     => $lat,
			'lng'     => $lng,
			'role'    => 'dropoff',
		);
	}
	return $out;
}

/**
 * Resolve a hub id to lat/lng.
 *
 * @return array{lat:float,lng:float,id:string,label:string}|null
 */
function xciv_fare_resolve_hub( string $hub_id ): ?array {
	$hub_id = sanitize_key( $hub_id );
	foreach ( xciv_fare_fixed_pickups() as $hub ) {
		if ( $hub['id'] === $hub_id ) {
			return array(
				'id'    => $hub['id'],
				'label' => $hub['label'],
				'lat'   => $hub['lat'],
				'lng'   => $hub['lng'],
			);
		}
	}
	$pickups = xciv_fare_fixed_pickups();
	if ( $pickups ) {
		$hub = $pickups[0];
		return array(
			'id'    => $hub['id'],
			'label' => $hub['label'],
			'lat'   => $hub['lat'],
			'lng'   => $hub['lng'],
		);
	}
	return null;
}

/**
 * Resolve a venue id to lat/lng (+ static miles fallback).
 * Enrich quotes by lat/lng only, so venue_by_id is safe here.
 *
 * @return array{id:string,label:string,lat:float,lng:float,miles?:float,travel_mins?:int}|null
 */
function xciv_fare_resolve_venue( string $venue_id ): ?array {
	$venue_id = sanitize_key( $venue_id );
	if ( $venue_id === '' || ! function_exists( 'xciv_booking_venue_by_id' ) ) {
		return null;
	}
	$venue = xciv_booking_venue_by_id( $venue_id );
	if ( ! $venue ) {
		return null;
	}
	return array(
		'id'          => (string) ( $venue['id'] ?? $venue_id ),
		'label'       => (string) ( $venue['name'] ?? $venue_id ),
		'lat'         => (float) ( $venue['lat'] ?? 0 ),
		'lng'         => (float) ( $venue['lng'] ?? 0 ),
		'miles'       => (float) ( $venue['miles'] ?? 0 ),
		'travel_mins' => (int) ( $venue['travel_mins'] ?? 0 ),
	);
}

/**
 * Distance Matrix (or Directions) live road miles + duration.
 *
 * @return array{miles:float,mins:int,source:string}|null
 */
function xciv_fare_live_distance( float $o_lat, float $o_lng, float $d_lat, float $d_lng ): ?array {
	$fare = xciv_fare_settings();
	$key  = (string) $fare['google_maps_key'];
	if ( $key === '' || empty( $fare['prefer_live'] ) ) {
		return null;
	}

	$cache_key = 'xciv_dm_' . md5( sprintf( '%.5f,%.5f|%.5f,%.5f', $o_lat, $o_lng, $d_lat, $d_lng ) );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) && isset( $cached['miles'], $cached['mins'] ) ) {
		$cached['source'] = 'google_cache';
		return $cached;
	}

	$url = add_query_arg(
		array(
			'origins'      => $o_lat . ',' . $o_lng,
			'destinations' => $d_lat . ',' . $d_lng,
			'units'        => 'imperial',
			'mode'         => 'driving',
			'key'          => $key,
		),
		'https://maps.googleapis.com/maps/api/distancematrix/json'
	);

	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 8,
			'headers' => array( 'Accept' => 'application/json' ),
		)
	);

	if ( is_wp_error( $response ) ) {
		return null;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( $code !== 200 || ! is_array( $body ) || ( $body['status'] ?? '' ) !== 'OK' ) {
		return null;
	}

	$element = $body['rows'][0]['elements'][0] ?? null;
	if ( ! is_array( $element ) || ( $element['status'] ?? '' ) !== 'OK' ) {
		return null;
	}

	$meters = (float) ( $element['distance']['value'] ?? 0 );
	$secs   = (float) ( $element['duration']['value'] ?? 0 );
	if ( $meters <= 0 ) {
		return null;
	}

	$result = array(
		'miles'  => round( $meters / 1609.344, 2 ),
		'mins'   => max( 1, (int) ceil( $secs / 60 ) ),
		'source' => 'google',
	);

	set_transient( $cache_key, array( 'miles' => $result['miles'], 'mins' => $result['mins'] ), (int) $fare['cache_ttl'] );

	return $result;
}

/**
 * Apply tiered per-mile pricing to billable miles (beyond free radius already stripped).
 *
 * @param float                            $miles Billable miles.
 * @param array<int, array<string,float>>  $tiers Tier rows.
 * @param float                            $fallback_per_mile Default rate after last tier.
 */
function xciv_fare_tiered_mile_cost( float $miles, array $tiers, float $fallback_per_mile ): float {
	if ( $miles <= 0 ) {
		return 0.0;
	}
	$remaining = $miles;
	$cost      = 0.0;
	$cursor    = 0.0;

	usort(
		$tiers,
		static function ( $a, $b ): int {
			return ( (float) ( $a['from'] ?? 0 ) ) <=> ( (float) ( $b['from'] ?? 0 ) );
		}
	);

	foreach ( $tiers as $tier ) {
		$from = (float) ( $tier['from'] ?? 0 );
		$to   = (float) ( $tier['to'] ?? 0 );
		$rate = (float) ( $tier['per_mile'] ?? $fallback_per_mile );
		if ( $remaining <= 0 ) {
			break;
		}
		if ( $miles <= $from ) {
			continue;
		}
		$upper     = $to > 0 ? $to : PHP_FLOAT_MAX;
		$span_from = max( $cursor, $from );
		$span_to   = min( $miles, $upper );
		$seg       = max( 0, $span_to - $span_from );
		if ( $seg > 0 ) {
			$cost   += $seg * $rate;
			$cursor  = $span_to;
			$remaining = max( 0, $miles - $cursor );
		}
	}

	if ( $remaining > 0 ) {
		$cost += $remaining * $fallback_per_mile;
	}

	return $cost;
}

/**
 * Distance/time → base fare before geofence adjustments.
 *
 * @return array{fee:float,billable_miles:float,breakdown:array<string,float>}
 */
function xciv_fare_price_distance( float $miles, int $mins, array $fare ): array {
	$free = (float) $fare['free_radius_miles'];
	$billable = max( 0, $miles - $free );

	if ( $miles <= $free ) {
		return array(
			'fee'            => 0.0,
			'billable_miles' => 0.0,
			'breakdown'      => array(
				'base'     => 0.0,
				'miles'    => 0.0,
				'minutes'  => 0.0,
			),
		);
	}

	$mile_cost = ! empty( $fare['use_tiers'] )
		? xciv_fare_tiered_mile_cost( $billable, (array) $fare['tiers'], (float) $fare['per_mile'] )
		: $billable * (float) $fare['per_mile'];

	$minute_cost = $mins * (float) $fare['per_minute'];
	$raw         = (float) $fare['base'] + $mile_cost + $minute_cost;
	$fee         = max( (float) $fare['min_fee'], round( $raw ) );

	return array(
		'fee'            => $fee,
		'billable_miles' => round( $billable, 2 ),
		'breakdown'      => array(
			'base'    => (float) $fare['base'],
			'miles'   => round( $mile_cost, 2 ),
			'minutes' => round( $minute_cost, 2 ),
		),
	);
}

/**
 * Apply geofence rules to a provisional fee.
 *
 * @param array{lat:float,lng:float} $origin Origin coords.
 * @param array{lat:float,lng:float} $dest   Destination coords.
 * @return array{fee:float,free:bool,applied:array<int,string>,out_of_range:bool}
 */
function xciv_fare_apply_geofences( float $fee, float $miles, array $origin, array $dest, array $fare ): array {
	$applied      = array();
	$free         = false;
	$out_of_range = $miles > (float) $fare['max_radius_miles'];
	$result_fee   = $fee;

	foreach ( (array) $fare['geofences'] as $rule ) {
		if ( ! is_array( $rule ) || empty( $rule['enabled'] ) ) {
			continue;
		}
		$mode = (string) ( $rule['mode'] ?? '' );

		if ( $mode === 'free_radius' ) {
			if ( $miles <= (float) $fare['free_radius_miles'] ) {
				$free       = true;
				$result_fee = 0.0;
				$applied[]  = (string) ( $rule['label'] ?? 'Free hub radius' );
			}
			continue;
		}

		$origin_in = xciv_fare_point_in_rule( $origin['lat'], $origin['lng'], $rule );
		$dest_in   = xciv_fare_point_in_rule( $dest['lat'], $dest['lng'], $rule );
		$direction = (string) ( $rule['direction'] ?? 'anywhere_to_zone' );
		$matches   = false;

		switch ( $direction ) {
			case 'anywhere_to_zone':
				$matches = $dest_in;
				break;
			case 'zone_to_anywhere':
				$matches = $origin_in;
				break;
			case 'both':
				$matches = $origin_in || $dest_in;
				break;
			case 'origin_to_dest':
			default:
				// For single-zone rules, treat as dest-in when origin is "anywhere" style.
				$matches = $dest_in;
				break;
		}

		if ( ! $matches ) {
			continue;
		}

		$amount   = (float) ( $rule['amount'] ?? 0 );
		$label    = (string) ( $rule['label'] ?? $rule['id'] ?? 'Zone' );
		$applied[] = $label;

		if ( $mode === 'fixed' ) {
			$result_fee = max( 0, round( $amount ) );
			$free       = $result_fee <= 0;
		} elseif ( $mode === 'surcharge' ) {
			$result_fee = max( 0, round( $result_fee + $amount ) );
			$free       = false;
		} elseif ( $mode === 'multiplier' ) {
			$mult       = max( 0, $amount );
			$result_fee = max( 0, round( $result_fee * $mult ) );
			$free       = $result_fee <= 0;
		}
	}

	if ( $out_of_range ) {
		return array(
			'fee'          => -1.0,
			'free'         => false,
			'applied'      => $applied,
			'out_of_range' => true,
		);
	}

	return array(
		'fee'          => $free ? 0.0 : (float) $result_fee,
		'free'         => $free,
		'applied'      => $applied,
		'out_of_range' => false,
	);
}

/**
 * Quote a delivery fare between hub (or coords) and venue (or coords).
 *
 * @param array{
 *   hub_id?:string,
 *   venue_id?:string,
 *   origin_lat?:float,
 *   origin_lng?:float,
 *   dest_lat?:float,
 *   dest_lng?:float,
 *   static_miles?:float,
 *   static_mins?:int,
 *   allow_live?:bool
 * } $args Quote args.
 * @return array<string, mixed>
 */
function xciv_fare_quote( array $args ): array {
	$fare = xciv_fare_settings();

	$origin = null;
	$hub_id = sanitize_key( (string) ( $args['hub_id'] ?? '' ) );
	if ( $hub_id !== '' ) {
		$origin = xciv_fare_resolve_hub( $hub_id );
	}
	if ( ! $origin && isset( $args['origin_lat'], $args['origin_lng'] ) ) {
		$origin = array(
			'id'    => '',
			'label' => '',
			'lat'   => (float) $args['origin_lat'],
			'lng'   => (float) $args['origin_lng'],
		);
	}

	$dest     = null;
	$venue_id = sanitize_key( (string) ( $args['venue_id'] ?? '' ) );
	if ( $venue_id !== '' ) {
		$dest = xciv_fare_resolve_venue( $venue_id );
	}
	if ( ! $dest && isset( $args['dest_lat'], $args['dest_lng'] ) ) {
		$dest = array(
			'id'    => '',
			'label' => '',
			'lat'   => (float) $args['dest_lat'],
			'lng'   => (float) $args['dest_lng'],
		);
	}

	if ( ! $origin || ! $dest ) {
		return array(
			'ok'      => false,
			'fee'     => 0.0,
			'miles'   => 0.0,
			'mins'    => 0,
			'free'    => true,
			'message' => __( 'Missing pickup hub or drop-off location.', 'xciv-courier-core' ),
		);
	}

	$miles  = 0.0;
	$mins   = 0;
	$source = 'haversine';

	$allow_live = ! isset( $args['allow_live'] ) || ! empty( $args['allow_live'] );
	$live       = $allow_live
		? xciv_fare_live_distance( $origin['lat'], $origin['lng'], $dest['lat'], $dest['lng'] )
		: null;
	if ( $live ) {
		$miles  = (float) $live['miles'];
		$mins   = (int) $live['mins'];
		$source = (string) $live['source'];
	} else {
		$miles = xciv_fare_haversine_miles( $origin['lat'], $origin['lng'], $dest['lat'], $dest['lng'] );
		// Rough urban average ~22 mph when no live duration.
		$mins  = max( 1, (int) ceil( ( $miles / 22 ) * 60 ) );
		if ( isset( $args['static_miles'] ) && (float) $args['static_miles'] > 0 && $miles <= 0 ) {
			$miles = (float) $args['static_miles'];
			$source = 'static';
		}
		if ( isset( $dest['miles'] ) && (float) $dest['miles'] > 0 && $source === 'haversine' ) {
			// Prefer catalog miles only when quoting without live API and hub is primary.
			// Keep haversine from selected hub — more accurate for multi-hub.
		}
		if ( isset( $args['static_mins'] ) && (int) $args['static_mins'] > 0 && ! $live ) {
			$mins = (int) $args['static_mins'];
		}
	}

	$priced = xciv_fare_price_distance( $miles, $mins, $fare );
	$geo    = xciv_fare_apply_geofences(
		(float) $priced['fee'],
		$miles,
		array( 'lat' => $origin['lat'], 'lng' => $origin['lng'] ),
		array( 'lat' => $dest['lat'], 'lng' => $dest['lng'] ),
		$fare
	);

	if ( ! empty( $geo['out_of_range'] ) ) {
		return array(
			'ok'           => false,
			'fee'          => -1.0,
			'miles'        => round( $miles, 2 ),
			'mins'         => $mins,
			'free'         => false,
			'out_of_range' => true,
			'source'       => $source,
			'hub_id'       => $origin['id'] ?? $hub_id,
			'venue_id'     => $dest['id'] ?? $venue_id,
			'message'      => __( 'Outside service range for this hub.', 'xciv-courier-core' ),
			'geofences'    => $geo['applied'],
		);
	}

	$fee  = (float) $geo['fee'];
	$free = ! empty( $geo['free'] ) || $fee <= 0;

	return array(
		'ok'             => true,
		'fee'            => $free ? 0.0 : $fee,
		'miles'          => round( $miles, 2 ),
		'mins'           => $mins,
		'free'           => $free,
		'out_of_range'   => false,
		'source'         => $source,
		'hub_id'         => (string) ( $origin['id'] ?? $hub_id ),
		'hub_label'      => (string) ( $origin['label'] ?? '' ),
		'venue_id'       => (string) ( $dest['id'] ?? $venue_id ),
		'venue_label'    => (string) ( $dest['label'] ?? '' ),
		'billable_miles' => (float) $priced['billable_miles'],
		'breakdown'      => $priced['breakdown'],
		'geofences'      => $geo['applied'],
		'message'        => '',
	);
}

/**
 * Quote using nearest hub when no hub is selected (catalog enrichment).
 *
 * @return array<string, mixed>
 */
function xciv_fare_quote_nearest_hub( float $dest_lat, float $dest_lng, float $static_miles = 0, int $static_mins = 0, bool $allow_live = false ): array {
	$best = null;
	foreach ( xciv_fare_fixed_pickups() as $hub ) {
		$q = xciv_fare_quote(
			array(
				'hub_id'       => $hub['id'],
				'dest_lat'     => $dest_lat,
				'dest_lng'     => $dest_lng,
				'static_miles' => $static_miles,
				'static_mins'  => $static_mins,
				'allow_live'   => $allow_live,
			)
		);
		if ( empty( $q['ok'] ) && empty( $q['out_of_range'] ) ) {
			continue;
		}
		if ( $best === null || (float) $q['miles'] < (float) $best['miles'] ) {
			$best = $q;
		}
	}
	if ( $best === null ) {
		return array(
			'ok'      => false,
			'fee'     => -1.0,
			'miles'   => $static_miles,
			'mins'    => $static_mins,
			'free'    => false,
			'message' => __( 'No hubs configured.', 'xciv-courier-core' ),
		);
	}
	return $best;
}

/**
 * AJAX: live fare quote for booking form.
 */
function xciv_fare_ajax_quote(): void {
	check_ajax_referer( 'xciv_booking', 'nonce' );

	$hub_id   = sanitize_key( wp_unslash( (string) ( $_POST['hub_id'] ?? '' ) ) );
	$venue_id = sanitize_key( wp_unslash( (string) ( $_POST['venue_id'] ?? '' ) ) );

	if ( $venue_id === '' ) {
		wp_send_json_error( array( 'message' => __( 'Select a venue.', 'xciv-courier-core' ) ), 400 );
	}

	$quote = xciv_fare_quote(
		array(
			'hub_id'   => $hub_id,
			'venue_id' => $venue_id,
		)
	);

	if ( empty( $quote['ok'] ) ) {
		wp_send_json_error( $quote, ! empty( $quote['out_of_range'] ) ? 422 : 400 );
	}

	wp_send_json_success( $quote );
}
add_action( 'wp_ajax_xciv_fare_quote', 'xciv_fare_ajax_quote' );
add_action( 'wp_ajax_nopriv_xciv_fare_quote', 'xciv_fare_ajax_quote' );

/**
 * Public config slice for booking JS.
 *
 * @return array<string, mixed>
 */
function xciv_fare_js_config(): array {
	$fare = xciv_fare_settings();
	return array(
		'enabled'         => true,
		'preferLive'      => ! empty( $fare['prefer_live'] ),
		'hasGoogleKey'    => (string) $fare['google_maps_key'] !== '',
		'freeRadiusMiles' => (float) $fare['free_radius_miles'],
		'maxRadiusMiles'  => (float) $fare['max_radius_miles'],
		'pickups'         => xciv_fare_fixed_pickups(),
		'dropoffs'        => array_map(
			static function ( array $d ): array {
				return array(
					'id'    => $d['id'],
					'label' => $d['label'],
					'area'  => $d['area'],
				);
			},
			xciv_fare_fixed_dropoffs()
		),
	);
}
