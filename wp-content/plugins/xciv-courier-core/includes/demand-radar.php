<?php
/**
 * Venue Demand Radar — booking-volume heat map for the service corridor.
 *
 * Shortcode: [xciv_demand_radar]
 * REST: GET /xciv/v1/demand-radar?window=7d|30d|all
 *
 * @package XCIV_Courier_Core
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const XCIV_DEMAND_RADAR_TRANSIENT      = 'xciv_demand_radar_v1_';
const XCIV_DEMAND_RADAR_TTL            = 300;
const XCIV_DEMAND_RADAR_LIVE_TRANSIENT = 'xciv_demand_radar_live_v1';
const XCIV_DEMAND_RADAR_LIVE_TTL       = 15;
const XCIV_DEMAND_RADAR_POLL_MS        = 20000;

/**
 * Booking stages that mean someone is actively heading to / at a venue right now.
 *
 * @return array<int, string>
 */
function xciv_core_demand_radar_live_statuses(): array {
	return array( 'assigned', 'en_route', 'in_line', 'ready' );
}

/**
 * Allowed aggregation windows.
 *
 * @return array<string, int|null> Window slug => days (null = all time).
 */
function xciv_core_demand_radar_windows(): array {
	return array(
		'7d'  => 7,
		'30d' => 30,
		'all' => null,
	);
}

/**
 * Normalize window slug.
 */
function xciv_core_demand_radar_normalize_window( string $window ): string {
	$windows = xciv_core_demand_radar_windows();
	$window  = sanitize_key( $window );
	return isset( $windows[ $window ] ) ? $window : '30d';
}

/**
 * Heat bucket from relative intensity (0–1).
 */
function xciv_core_demand_radar_bucket( float $intensity ): string {
	if ( $intensity >= 0.66 ) {
		return 'hot';
	}
	if ( $intensity >= 0.33 ) {
		return 'warm';
	}
	if ( $intensity > 0 ) {
		return 'quiet';
	}
	return 'idle';
}

/**
 * Human label for a heat bucket.
 */
function xciv_core_demand_radar_bucket_label( string $bucket ): string {
	switch ( $bucket ) {
		case 'hot':
			return __( 'Hot', 'xciv-courier-core' );
		case 'warm':
			return __( 'Warm', 'xciv-courier-core' );
		case 'quiet':
			return __( 'Quiet', 'xciv-courier-core' );
		default:
			return __( 'No bookings yet', 'xciv-courier-core' );
	}
}

/**
 * Pull venue id from a WC order line item.
 *
 * @param WC_Order_Item $item Line item.
 */
function xciv_core_demand_radar_venue_from_item( $item ): string {
	if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
		return '';
	}

	$candidates = array(
		(string) $item->get_meta( 'xciv_venue', true ),
		(string) $item->get_meta( '_xciv_venue', true ),
		(string) $item->get_meta( 'Venue id', true ),
		(string) $item->get_meta( 'venue_id', true ),
	);

	foreach ( $candidates as $raw ) {
		$id = sanitize_key( $raw );
		if ( $id !== '' ) {
			return $id;
		}
	}

	return '';
}

/**
 * Aggregate booking counts per venue for a window.
 *
 * @return array<string, int> venue_id => count
 */
function xciv_core_demand_radar_counts( string $window = '30d' ): array {
	$window = xciv_core_demand_radar_normalize_window( $window );
	$cache  = get_transient( XCIV_DEMAND_RADAR_TRANSIENT . $window );
	if ( is_array( $cache ) ) {
		return $cache;
	}

	$counts = array();
	if ( ! function_exists( 'wc_get_orders' ) ) {
		set_transient( XCIV_DEMAND_RADAR_TRANSIENT . $window, $counts, XCIV_DEMAND_RADAR_TTL );
		return $counts;
	}

	$windows = xciv_core_demand_radar_windows();
	$days    = $windows[ $window ];

	$args = array(
		'type'   => 'shop_order',
		'status' => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ),
		'limit'  => 500,
		'return' => 'ids',
		'orderby'=> 'date',
		'order'  => 'DESC',
	);

	if ( $days !== null ) {
		$args['date_created'] = '>=' . gmdate( 'Y-m-d H:i:s', time() - ( (int) $days * DAY_IN_SECONDS ) );
	}

	$order_ids = wc_get_orders( $args );
	if ( ! is_array( $order_ids ) ) {
		$order_ids = array();
	}

	foreach ( $order_ids as $order_id ) {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof WC_Order ) {
			continue;
		}

		$seen_on_order = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$venue_id = xciv_core_demand_radar_venue_from_item( $item );
			if ( $venue_id === '' || isset( $seen_on_order[ $venue_id ] ) ) {
				continue;
			}
			// One count per venue per order (addons share the booking).
			$seen_on_order[ $venue_id ] = true;
			$counts[ $venue_id ]        = (int) ( $counts[ $venue_id ] ?? 0 ) + 1;
		}
	}

	arsort( $counts, SORT_NUMERIC );
	set_transient( XCIV_DEMAND_RADAR_TRANSIENT . $window, $counts, XCIV_DEMAND_RADAR_TTL );

	return $counts;
}

/**
 * Bust demand radar caches (e.g. after a new booking).
 */
function xciv_core_demand_radar_flush_cache(): void {
	foreach ( array_keys( xciv_core_demand_radar_windows() ) as $window ) {
		delete_transient( XCIV_DEMAND_RADAR_TRANSIENT . $window );
	}
	xciv_core_demand_radar_flush_live_cache();
}
add_action( 'woocommerce_payment_complete', 'xciv_core_demand_radar_flush_cache' );
add_action( 'woocommerce_order_status_processing', 'xciv_core_demand_radar_flush_cache' );
add_action( 'woocommerce_order_status_completed', 'xciv_core_demand_radar_flush_cache' );
add_action( 'woocommerce_order_status_on-hold', 'xciv_core_demand_radar_flush_cache' );

/**
 * Bust live-presence cache when a sit status changes.
 */
function xciv_core_demand_radar_flush_live_cache(): void {
	delete_transient( XCIV_DEMAND_RADAR_LIVE_TRANSIENT );
}
add_action( 'xciv_booking_status_changed', 'xciv_core_demand_radar_flush_live_cache' );

/**
 * Live venue presence: open sits currently assigned / en route / in line / ready.
 *
 * @return array<string, array{count:int,stages:array<string,int>}> venue_id => live stats
 */
function xciv_core_demand_radar_live_presence(): array {
	$cached = get_transient( XCIV_DEMAND_RADAR_LIVE_TRANSIENT );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$out = array();
	if ( ! function_exists( 'wc_get_orders' ) ) {
		set_transient( XCIV_DEMAND_RADAR_LIVE_TRANSIENT, $out, XCIV_DEMAND_RADAR_LIVE_TTL );
		return $out;
	}

	$live_statuses = xciv_core_demand_radar_live_statuses();
	$status_meta   = defined( 'XCIV_BOOKING_STATUS_META' ) ? XCIV_BOOKING_STATUS_META : '_xciv_booking_status';

	$order_ids = wc_get_orders(
		array(
			'type'       => 'shop_order',
			'status'     => array( 'wc-processing', 'wc-on-hold', 'wc-completed', 'wc-pending' ),
			'limit'      => 150,
			'return'     => 'ids',
			'orderby'    => 'date',
			'order'      => 'DESC',
			'meta_query' => array(
				array(
					'key'     => $status_meta,
					'value'   => $live_statuses,
					'compare' => 'IN',
				),
			),
		)
	);

	if ( ! is_array( $order_ids ) ) {
		$order_ids = array();
	}

	foreach ( $order_ids as $order_id ) {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof WC_Order ) {
			continue;
		}
		if ( function_exists( 'xciv_order_is_booking' ) && ! xciv_order_is_booking( $order ) ) {
			continue;
		}

		$stage = '';
		if ( function_exists( 'xciv_booking_get_status' ) ) {
			$stage = sanitize_key( xciv_booking_get_status( $order ) );
		} else {
			$stage = sanitize_key( (string) $order->get_meta( $status_meta, true ) );
		}
		if ( ! in_array( $stage, $live_statuses, true ) ) {
			continue;
		}

		$venue_id = '';
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$venue_id = xciv_core_demand_radar_venue_from_item( $item );
			if ( $venue_id !== '' ) {
				break;
			}
		}
		if ( $venue_id === '' ) {
			continue;
		}

		if ( ! isset( $out[ $venue_id ] ) ) {
			$out[ $venue_id ] = array(
				'count'  => 0,
				'stages' => array(),
			);
		}
		$out[ $venue_id ]['count']++;
		$out[ $venue_id ]['stages'][ $stage ] = (int) ( $out[ $venue_id ]['stages'][ $stage ] ?? 0 ) + 1;
	}

	set_transient( XCIV_DEMAND_RADAR_LIVE_TRANSIENT, $out, XCIV_DEMAND_RADAR_LIVE_TTL );
	return $out;
}

/**
 * Blend historical demand with live presence into display intensity / label.
 *
 * @param float $hist_intensity 0–1 from booking volume.
 * @param int   $live_count     Active sits at venue.
 * @return array{intensity:float,bucket:string,label:string,live:bool}
 */
function xciv_core_demand_radar_blend( float $hist_intensity, int $live_count ): array {
	$live = $live_count > 0;
	// Live presence dominates: someone is there / heading there right now.
	$live_intensity = $live ? min( 1.0, 0.62 + ( $live_count - 1 ) * 0.2 ) : 0.0;
	$intensity      = round( max( $hist_intensity, $live_intensity ), 4 );

	if ( $live ) {
		return array(
			'intensity' => $intensity,
			'bucket'    => 'live',
			'label'     => __( 'Live now', 'xciv-courier-core' ),
			'live'      => true,
		);
	}

	$bucket = xciv_core_demand_radar_bucket( $intensity );
	return array(
		'intensity' => $intensity,
		'bucket'    => $bucket,
		'label'     => xciv_core_demand_radar_bucket_label( $bucket ),
		'live'      => false,
	);
}

/**
 * Full radar payload for map + ranked list.
 *
 * @param string $window  Window slug.
 * @param bool   $private Include raw booking counts (owner/admin).
 * @return array<string, mixed>
 */
function xciv_core_demand_radar_payload( string $window = '30d', bool $private = false ): array {
	$window  = xciv_core_demand_radar_normalize_window( $window );
	$counts  = xciv_core_demand_radar_counts( $window );
	$live    = xciv_core_demand_radar_live_presence();
	$max     = 0;
	foreach ( $counts as $c ) {
		$max = max( $max, (int) $c );
	}

	$map_cfg   = function_exists( 'xciv_core_map_config' ) ? xciv_core_map_config() : array();
	$venues    = function_exists( 'xciv_core_map_venues' ) ? xciv_core_map_venues() : array();
	$rows      = array();
	$live_total = 0;

	foreach ( $venues as $venue ) {
		$id = (string) ( $venue['id'] ?? '' );
		if ( $id === '' ) {
			continue;
		}
		$count         = (int) ( $counts[ $id ] ?? 0 );
		$live_count    = (int) ( $live[ $id ]['count'] ?? 0 );
		$live_total   += $live_count;
		$hist_intensity = $max > 0 ? ( $count / $max ) : 0.0;
		$blend          = xciv_core_demand_radar_blend( $hist_intensity, $live_count );

		$row = array(
			'id'        => $id,
			'name'      => (string) ( $venue['name'] ?? '' ),
			'address'   => (string) ( $venue['address'] ?? '' ),
			'area'      => (string) ( $venue['area'] ?? '' ),
			'miles'     => (float) ( $venue['miles'] ?? 0 ),
			'heat'      => (string) ( $venue['heat'] ?? '' ),
			'lat'       => isset( $venue['lat'] ) ? (float) $venue['lat'] : null,
			'lng'       => isset( $venue['lng'] ) ? (float) $venue['lng'] : null,
			'intensity' => $blend['intensity'],
			'bucket'    => $blend['bucket'],
			'label'     => $blend['label'],
			'live'      => $blend['live'],
		);
		if ( $private ) {
			$row['count']     = $count;
			$row['liveCount'] = $live_count;
			$row['liveStages'] = $live[ $id ]['stages'] ?? array();
		} elseif ( $live_count > 0 ) {
			// Public: show that it's live, not how many sits.
			$row['live'] = true;
		}
		$rows[] = $row;
	}

	usort(
		$rows,
		static function ( array $a, array $b ): int {
			$la = ! empty( $a['live'] ) ? 1 : 0;
			$lb = ! empty( $b['live'] ) ? 1 : 0;
			if ( $la !== $lb ) {
				return $lb <=> $la;
			}
			$ia = (float) ( $a['intensity'] ?? 0 );
			$ib = (float) ( $b['intensity'] ?? 0 );
			if ( $ia === $ib ) {
				return strcasecmp( (string) $a['name'], (string) $b['name'] );
			}
			return $ia < $ib ? 1 : -1;
		}
	);

	$top  = array();
	$live_top = array();
	foreach ( $rows as $row ) {
		if ( ! empty( $row['live'] ) ) {
			$entry = array(
				'id'     => $row['id'],
				'name'   => $row['name'],
				'area'   => $row['area'],
				'bucket' => 'live',
				'label'  => $row['label'],
				'live'   => true,
			);
			if ( $private ) {
				$entry['liveCount'] = (int) ( $row['liveCount'] ?? 0 );
				$entry['count']     = (int) ( $row['count'] ?? 0 );
			}
			$live_top[] = $entry;
		}
	}
	foreach ( array_slice( $rows, 0, 5 ) as $row ) {
		$entry = array(
			'id'     => $row['id'],
			'name'   => $row['name'],
			'area'   => $row['area'],
			'bucket' => $row['bucket'],
			'label'  => $row['label'],
			'live'   => ! empty( $row['live'] ),
		);
		if ( $private ) {
			$entry['count']     = (int) ( $row['count'] ?? 0 );
			$entry['liveCount'] = (int) ( $row['liveCount'] ?? 0 );
		}
		if ( (float) $row['intensity'] > 0 || ! empty( $row['live'] ) ) {
			$top[] = $entry;
		}
	}

	return array(
		'window'           => $window,
		'private'          => $private,
		'generatedAt'      => gmdate( 'c' ),
		'pollMs'           => XCIV_DEMAND_RADAR_POLL_MS,
		'liveVenues'       => count( $live_top ),
		'liveSits'         => $private ? $live_total : null,
		'maxCount'         => $private ? $max : null,
		'totalBookings'    => $private ? array_sum( $counts ) : null,
		'provider'         => (string) ( $map_cfg['provider'] ?? 'custom' ),
		'token'            => (string) ( $map_cfg['token'] ?? '' ),
		'style'            => (string) ( $map_cfg['style'] ?? '' ),
		'center'           => $map_cfg['center'] ?? array( -80.6997960, 35.3186178 ),
		'zoom'             => (float) ( $map_cfg['zoom'] ?? 11 ),
		'freeRadiusMiles'  => (float) ( ( $map_cfg['radii']['free'] ?? 10 ) ),
		'leafletImagePath' => (string) ( $map_cfg['leafletImagePath'] ?? '' ),
		'restUrl'          => esc_url_raw( rest_url( 'xciv/v1/demand-radar' ) ),
		'venues'           => $rows,
		'top'              => $top,
		'liveTop'          => $live_top,
		'i18n'             => array(
			'title'   => __( 'Corridor demand radar', 'xciv-courier-core' ),
			'deck'    => __( 'Live busyness from XCIV sits happening now — plus recent booking demand across Charlotte · Harrisburg · Concord', 'xciv-courier-core' ),
			'hot'     => __( 'Hot', 'xciv-courier-core' ),
			'warm'    => __( 'Warm', 'xciv-courier-core' ),
			'quiet'   => __( 'Quiet', 'xciv-courier-core' ),
			'idle'    => __( 'No bookings yet', 'xciv-courier-core' ),
			'live'    => __( 'Live now', 'xciv-courier-core' ),
			'loading' => __( 'Loading radar…', 'xciv-courier-core' ),
			'free'    => __( 'Service radius', 'xciv-courier-core' ),
			'bookings'=> __( 'bookings', 'xciv-courier-core' ),
			'sits'    => __( 'active sits', 'xciv-courier-core' ),
			'hottest' => __( 'Hottest venues', 'xciv-courier-core' ),
			'empty'   => __( 'No venue bookings in this window yet.', 'xciv-courier-core' ),
			'nolive'  => __( 'No active sits right now.', 'xciv-courier-core' ),
			'updated' => __( 'Live · updates every 20s', 'xciv-courier-core' ),
			'w7'      => __( '7 days', 'xciv-courier-core' ),
			'w30'     => __( '30 days', 'xciv-courier-core' ),
			'wall'    => __( 'All time', 'xciv-courier-core' ),
		),
	);
}

/**
 * Bootstrap config for shortcode localization.
 *
 * @param string $window  Window.
 * @param bool   $private Owner mode.
 * @return array<string, mixed>
 */
function xciv_core_demand_radar_config( string $window = '30d', bool $private = false ): array {
	$payload          = xciv_core_demand_radar_payload( $window, $private );
	$payload['nonce'] = wp_create_nonce( 'wp_rest' );
	return $payload;
}

/**
 * Register REST route.
 */
function xciv_core_demand_radar_register_routes(): void {
	register_rest_route(
		'xciv/v1',
		'/demand-radar',
		array(
			'methods'             => 'GET',
			'callback'            => 'xciv_core_rest_demand_radar',
			'permission_callback' => '__return_true',
			'args'                => array(
				'window' => array(
					'required' => false,
					'default'  => '30d',
					'type'     => 'string',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'xciv_core_demand_radar_register_routes' );

/**
 * REST: demand radar payload.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function xciv_core_rest_demand_radar( WP_REST_Request $request ): WP_REST_Response {
	$window  = xciv_core_demand_radar_normalize_window( (string) $request->get_param( 'window' ) );
	$private = function_exists( 'xciv_core_rest_can_ops' ) && xciv_core_rest_can_ops();
	return rest_ensure_response( xciv_core_demand_radar_payload( $window, $private ) );
}

/**
 * Enqueue map provider + demand radar assets.
 *
 * @param bool $force Allow enqueue in admin.
 */
function xciv_core_enqueue_demand_radar_assets( bool $force = false ): void {
	if ( is_admin() && ! $force ) {
		return;
	}

	$private  = $force || ( function_exists( 'xciv_core_rest_can_ops' ) && xciv_core_rest_can_ops() && is_admin() );
	$config   = xciv_core_demand_radar_config( '30d', $private );
	$provider = (string) ( $config['provider'] ?? 'custom' );
	$deps     = array();

	if ( $provider === 'mapbox' && (string) ( $config['token'] ?? '' ) !== '' ) {
		wp_enqueue_style(
			'mapbox-gl',
			'https://api.mapbox.com/mapbox-gl-js/v3.7.0/mapbox-gl.css',
			array(),
			'3.7.0'
		);
		wp_enqueue_script(
			'mapbox-gl',
			'https://api.mapbox.com/mapbox-gl-js/v3.7.0/mapbox-gl.js',
			array(),
			'3.7.0',
			true
		);
		$deps[] = 'mapbox-gl';
		wp_enqueue_style(
			'xciv-core-demand-radar',
			XCIV_CORE_URI . 'assets/css/demand-radar.css',
			array( 'mapbox-gl' ),
			XCIV_CORE_VERSION
		);
	} else {
		$config['provider'] = 'custom';
		wp_enqueue_style(
			'leaflet',
			XCIV_CORE_URI . 'assets/vendor/leaflet/leaflet.css',
			array(),
			'1.9.4'
		);
		wp_enqueue_script(
			'leaflet',
			XCIV_CORE_URI . 'assets/vendor/leaflet/leaflet.js',
			array(),
			'1.9.4',
			true
		);
		$deps[] = 'leaflet';
		wp_enqueue_style(
			'xciv-core-demand-radar',
			XCIV_CORE_URI . 'assets/css/demand-radar.css',
			array( 'leaflet' ),
			XCIV_CORE_VERSION
		);
	}

	wp_enqueue_script(
		'xciv-core-demand-radar',
		XCIV_CORE_URI . 'assets/js/demand-radar.js',
		$deps,
		XCIV_CORE_VERSION,
		true
	);
	wp_localize_script( 'xciv-core-demand-radar', 'xcivDemandRadar', $config );
}

/**
 * Render demand radar markup.
 *
 * @param array<string, string> $atts Shortcode / render atts.
 */
function xciv_core_render_demand_radar( array $atts = array() ): string {
	$atts = shortcode_atts(
		array(
			'height'  => '480px',
			'class'   => '',
			'window'  => '30d',
			'mode'    => 'public',
			'show_rank' => '0',
		),
		$atts,
		'xciv_demand_radar'
	);

	$private = $atts['mode'] === 'owner' || ( $atts['mode'] === 'auto' && function_exists( 'xciv_core_rest_can_ops' ) && xciv_core_rest_can_ops() );
	$show_rank = $atts['show_rank'] === '1' || $private;
	$window    = xciv_core_demand_radar_normalize_window( (string) $atts['window'] );
	$height    = preg_match( '/^\d+(px|rem|vh|%)$/', (string) $atts['height'] ) ? (string) $atts['height'] : '480px';
	$class     = trim( 'xciv-demand-radar ' . ( $private ? 'xciv-demand-radar--owner ' : '' ) . sanitize_html_class( (string) $atts['class'] ) );

	// Ensure assets; admin path uses force enqueue separately.
	if ( ! is_admin() ) {
		xciv_core_enqueue_demand_radar_assets( false );
	}

	$i18n = xciv_core_demand_radar_payload( $window, $private )['i18n'];

	ob_start();
	?>
	<section
		class="<?php echo esc_attr( $class ); ?>"
		data-xciv-demand-radar
		data-xciv-radar-window="<?php echo esc_attr( $window ); ?>"
		data-xciv-radar-private="<?php echo $private ? '1' : '0'; ?>"
	>
		<header class="xciv-demand-radar__bar">
			<div class="xciv-demand-radar__titles">
				<strong><?php echo esc_html( (string) $i18n['title'] ); ?></strong>
				<span><?php echo esc_html( (string) $i18n['deck'] ); ?></span>
			</div>
			<div class="xciv-demand-radar__bar-actions">
				<p class="xciv-demand-radar__live-pill" data-xciv-radar-live-pill>
					<span class="xciv-demand-radar__live-dot" aria-hidden="true"></span>
					<span data-xciv-radar-live-label><?php echo esc_html( (string) $i18n['updated'] ); ?></span>
				</p>
				<?php if ( $private ) : ?>
					<div class="xciv-demand-radar__windows" role="group" aria-label="<?php esc_attr_e( 'Time window', 'xciv-courier-core' ); ?>">
						<button type="button" class="xciv-demand-radar__win<?php echo $window === '7d' ? ' is-active' : ''; ?>" data-xciv-radar-window-btn="7d"><?php echo esc_html( (string) $i18n['w7'] ); ?></button>
						<button type="button" class="xciv-demand-radar__win<?php echo $window === '30d' ? ' is-active' : ''; ?>" data-xciv-radar-window-btn="30d"><?php echo esc_html( (string) $i18n['w30'] ); ?></button>
						<button type="button" class="xciv-demand-radar__win<?php echo $window === 'all' ? ' is-active' : ''; ?>" data-xciv-radar-window-btn="all"><?php echo esc_html( (string) $i18n['wall'] ); ?></button>
					</div>
				<?php endif; ?>
			</div>
		</header>

		<div class="xciv-demand-radar__layout<?php echo $show_rank ? ' xciv-demand-radar__layout--split' : ''; ?>">
			<div
				class="xciv-demand-radar__canvas"
				data-xciv-radar-canvas
				style="height:<?php echo esc_attr( $height ); ?>"
				role="region"
				aria-label="<?php esc_attr_e( 'Venue demand radar map', 'xciv-courier-core' ); ?>"
			>
				<p class="xciv-demand-radar__loading"><?php echo esc_html( (string) $i18n['loading'] ); ?></p>
			</div>

			<?php if ( $show_rank ) : ?>
				<aside class="xciv-demand-radar__rank" aria-label="<?php echo esc_attr( (string) $i18n['hottest'] ); ?>">
					<h3><?php echo esc_html( (string) $i18n['hottest'] ); ?></h3>
					<ol class="xciv-demand-radar__rank-list" data-xciv-radar-rank></ol>
					<p class="xciv-demand-radar__rank-empty" data-xciv-radar-empty hidden><?php echo esc_html( (string) $i18n['empty'] ); ?></p>
				</aside>
			<?php endif; ?>
		</div>

		<ul class="xciv-demand-radar__top" data-xciv-radar-top aria-label="<?php esc_attr_e( 'Top busy venues', 'xciv-courier-core' ); ?>"></ul>

		<ul class="xciv-demand-radar__legend" aria-label="<?php esc_attr_e( 'Radar legend', 'xciv-courier-core' ); ?>">
			<li><span class="xciv-demand-radar__swatch xciv-demand-radar__swatch--live"></span> <?php echo esc_html( (string) $i18n['live'] ); ?></li>
			<li><span class="xciv-demand-radar__swatch xciv-demand-radar__swatch--hot"></span> <?php echo esc_html( (string) $i18n['hot'] ); ?></li>
			<li><span class="xciv-demand-radar__swatch xciv-demand-radar__swatch--warm"></span> <?php echo esc_html( (string) $i18n['warm'] ); ?></li>
			<li><span class="xciv-demand-radar__swatch xciv-demand-radar__swatch--quiet"></span> <?php echo esc_html( (string) $i18n['quiet'] ); ?></li>
			<li><span class="xciv-demand-radar__swatch xciv-demand-radar__swatch--idle"></span> <?php echo esc_html( (string) $i18n['idle'] ); ?></li>
			<li><span class="xciv-demand-radar__swatch xciv-demand-radar__swatch--free"></span> <?php echo esc_html( (string) $i18n['free'] ); ?></li>
		</ul>
	</section>
	<?php
	return (string) ob_get_clean();
}

/**
 * Shortcode: [xciv_demand_radar]
 *
 * @param array<string, string>|string $atts Attributes.
 */
function xciv_core_demand_radar_shortcode( $atts = array() ): string {
	return xciv_core_render_demand_radar( is_array( $atts ) ? $atts : array() );
}
add_shortcode( 'xciv_demand_radar', 'xciv_core_demand_radar_shortcode' );

/**
 * Persist machine venue id on order line items for cleaner aggregation.
 *
 * @param mixed $item          Order item.
 * @param mixed $cart_item_key Cart key.
 * @param mixed $values        Cart values.
 */
function xciv_core_demand_radar_store_venue_meta( $item, $cart_item_key = '', $values = array() ): void {
	unset( $cart_item_key );
	$values = is_array( $values ) ? $values : array();
	if ( ! is_object( $item ) || ! method_exists( $item, 'add_meta_data' ) ) {
		return;
	}
	$venue = sanitize_key( (string) ( $values['xciv_venue'] ?? '' ) );
	if ( $venue === '' && ! empty( $values['xciv_booking']['Venue id'] ) ) {
		$venue = sanitize_key( (string) $values['xciv_booking']['Venue id'] );
	}
	if ( $venue !== '' ) {
		$item->add_meta_data( 'xciv_venue', $venue, true );
		$item->add_meta_data( '_xciv_venue', $venue, true );
	}
}
add_action( 'woocommerce_checkout_create_order_line_item', 'xciv_core_demand_radar_store_venue_meta', 20, 3 );
