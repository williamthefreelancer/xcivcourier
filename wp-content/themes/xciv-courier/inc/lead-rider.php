<?php
/**
 * Lead rider delivery modes — rideshare (Uber passenger) + e-tricycle goods delivery.
 *
 * Settings live in XCIV Courier Core when active; theme falls back to defaults.
 * Car / self-drive is disabled for this operator model.
 *
 * @package XCIV_Courier
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default lead-rider mode settings (mirrored by the Core plugin).
 *
 * @return array<string, mixed>
 */
function xciv_lead_rider_defaults(): array {
	return array(
		'modes'                => array(
			'car'       => false,
			'tricycle'  => true,
			'rideshare' => true,
		),
		'default_mode'         => 'rideshare',
		'tricycle_max_kg'      => 25,
		'tricycle_max_liters'  => 80,
		'tricycle_max_miles'   => 8,
		'tricycle_helmet'      => true,
		'tricycle_rain_pause'  => true,
		'rideshare_max_l'      => 45,
		'rideshare_max_w'      => 35,
		'rideshare_max_h'      => 25,
		'rideshare_surge_min'  => 12,
		'rideshare_cabin_only' => true,
		'rideshare_no_drive'   => true,
		'car_max_miles'        => 18,
		'notes_tricycle'       => __( 'Goods delivery by e-tricycle — cargo in rear basket / trunk box; prefer flat routes under max range.', 'xciv-courier' ),
		'notes_rideshare'      => __( 'Rider travels by Uber as a passenger — no personal car. Cabin-safe parcels only.', 'xciv-courier' ),
		// Private base — street address comes from Core admin / wp-config only.
		'base_address'         => '',
		'base_lat'             => 35.3186178,
		'base_lng'             => -80.6997960,
		'base_public_label'    => 'University City',
		'base_public_zip'      => '28262',
	);
}

/**
 * Merged lead-rider settings.
 *
 * @return array<string, mixed>
 */
function xciv_lead_rider_settings(): array {
	$defaults = xciv_lead_rider_defaults();

	if ( function_exists( 'xciv_core_settings' ) ) {
		$core = xciv_core_settings();
		if ( isset( $core['lead_rider'] ) && is_array( $core['lead_rider'] ) ) {
			return wp_parse_args( $core['lead_rider'], $defaults );
		}
	}

	$stored = get_option( 'xciv_lead_rider_settings', array() );
	if ( is_array( $stored ) && $stored !== array() ) {
		return wp_parse_args( $stored, $defaults );
	}

	return $defaults;
}

/**
 * Validate cargo / distance against a rider mode’s limits.
 *
 * @param string               $mode  car|tricycle|rideshare.
 * @param array<string, mixed> $cargo Keys: kg, liters, l, w, h, miles, rain.
 * @return true|\WP_Error
 */
function xciv_lead_rider_validate_cargo( string $mode, array $cargo = array() ) {
	$mode     = sanitize_key( $mode );
	$settings = xciv_lead_rider_settings();
	$enabled  = is_array( $settings['modes'] ?? null ) ? $settings['modes'] : array();

	if ( $mode === '' || empty( $enabled[ $mode ] ) ) {
		return new WP_Error(
			'xciv_rider_mode_disabled',
			__( 'That rider mode is not available right now.', 'xciv-courier' )
		);
	}

	$kg     = (float) ( $cargo['kg'] ?? 0 );
	$liters = (float) ( $cargo['liters'] ?? 0 );
	$l      = (float) ( $cargo['l'] ?? 0 );
	$w      = (float) ( $cargo['w'] ?? 0 );
	$h      = (float) ( $cargo['h'] ?? 0 );
	$miles  = (float) ( $cargo['miles'] ?? 0 );
	$rain   = ! empty( $cargo['rain'] );

	if ( $mode === 'tricycle' ) {
		if ( $rain && ! empty( $settings['tricycle_rain_pause'] ) ) {
			return new WP_Error(
				'xciv_rider_rain_pause',
				__( 'E-tricycle runs are paused in rain. Switch to car or rideshare.', 'xciv-courier' )
			);
		}
		$max_kg = (float) ( $settings['tricycle_max_kg'] ?? 25 );
		$max_l  = (float) ( $settings['tricycle_max_liters'] ?? 80 );
		$max_mi = (float) ( $settings['tricycle_max_miles'] ?? 8 );
		if ( $kg > 0 && $kg > $max_kg ) {
			return new WP_Error(
				'xciv_rider_over_kg',
				sprintf(
					/* translators: %s: max kg */
					__( 'Cargo exceeds e-tricycle limit of %s kg.', 'xciv-courier' ),
					number_format_i18n( $max_kg, 0 )
				)
			);
		}
		if ( $liters > 0 && $liters > $max_l ) {
			return new WP_Error(
				'xciv_rider_over_liters',
				sprintf(
					/* translators: %s: max liters */
					__( 'Cargo exceeds e-tricycle volume of %s L.', 'xciv-courier' ),
					number_format_i18n( $max_l, 0 )
				)
			);
		}
		if ( $miles > 0 && $miles > $max_mi ) {
			return new WP_Error(
				'xciv_rider_over_miles',
				sprintf(
					/* translators: %s: max miles */
					__( 'Trip is outside e-tricycle range (%s mi max).', 'xciv-courier' ),
					number_format_i18n( $max_mi, 0 )
				)
			);
		}
	}

	if ( $mode === 'rideshare' ) {
		$max_l = (float) ( $settings['rideshare_max_l'] ?? 45 );
		$max_w = (float) ( $settings['rideshare_max_w'] ?? 35 );
		$max_h = (float) ( $settings['rideshare_max_h'] ?? 25 );
		if ( ( $l > 0 && $l > $max_l ) || ( $w > 0 && $w > $max_w ) || ( $h > 0 && $h > $max_h ) ) {
			return new WP_Error(
				'xciv_rider_over_dims',
				sprintf(
					/* translators: 1: L 2: W 3: H inches */
					__( 'Parcel exceeds rideshare cabin limits (%1$s×%2$s×%3$s in).', 'xciv-courier' ),
					number_format_i18n( $max_l, 0 ),
					number_format_i18n( $max_w, 0 ),
					number_format_i18n( $max_h, 0 )
				)
			);
		}
	}

	if ( $mode === 'car' ) {
		$max_mi = (float) ( $settings['car_max_miles'] ?? 18 );
		if ( $miles > 0 && $miles > $max_mi ) {
			return new WP_Error(
				'xciv_rider_over_miles',
				sprintf(
					/* translators: %s: max miles */
					__( 'Trip is outside car lead-delivery range (%s mi max).', 'xciv-courier' ),
					number_format_i18n( $max_mi, 0 )
				)
			);
		}
	}

	return true;
}

/**
 * Enabled rider mode definitions for the header / booking UI.
 *
 * @return array<string, array{label:string,short:string,hint:string}>
 */
function xciv_lead_rider_modes(): array {
	$settings = xciv_lead_rider_settings();
	$enabled  = is_array( $settings['modes'] ?? null ) ? $settings['modes'] : array();

	$all = array(
		'rideshare' => array(
			'label' => __( 'Uber', 'xciv-courier' ),
			'short' => __( 'Uber', 'xciv-courier' ),
			'hint'  => (string) ( $settings['notes_rideshare'] ?? __( 'Rider travels by Uber as a passenger — no personal car.', 'xciv-courier' ) ),
		),
		'tricycle'  => array(
			'label' => __( 'E-Tricycle', 'xciv-courier' ),
			'short' => __( 'Trike', 'xciv-courier' ),
			'hint'  => (string) ( $settings['notes_tricycle'] ?? __( 'Goods delivery by e-tricycle.', 'xciv-courier' ) ),
		),
		// Car kept for legacy settings only; defaults disable it.
		'car'       => array(
			'label' => __( 'Car', 'xciv-courier' ),
			'short' => __( 'Car', 'xciv-courier' ),
			'hint'  => __( 'Self-drive is not offered — use Uber or e-tricycle.', 'xciv-courier' ),
		),
	);

	$out = array();
	foreach ( $all as $key => $meta ) {
		if ( $key === 'car' ) {
			continue; // Never expose car chip on the front end.
		}
		if ( ! empty( $enabled[ $key ] ) ) {
			$out[ $key ] = $meta;
		}
	}

	return $out !== array() ? $out : array( 'rideshare' => $all['rideshare'] );
}

/**
 * SVG icon for a rider mode.
 */
function xciv_lead_rider_icon( string $mode ): string {
	switch ( $mode ) {
		case 'tricycle':
			return '<svg class="xciv-rider-modes__icon" width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><circle cx="6.5" cy="16.5" r="2.4" stroke="currentColor" stroke-width="1.7"/><circle cx="17.5" cy="16.5" r="2.4" stroke="currentColor" stroke-width="1.7"/><path d="M9 16.5h6.2M8.2 16.5 10.5 8.5h5.2L18 13" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><path d="M10.5 8.5H7.8" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>';
		case 'rideshare':
			return '<svg class="xciv-rider-modes__icon" width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><circle cx="8.2" cy="7.2" r="2.1" stroke="currentColor" stroke-width="1.6"/><path d="M5.2 13.2c.7-2 2.2-3.1 4.2-3.1" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><path d="M12.2 14.8 13.8 10.6h5.6l1.7 4.2" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M11.6 14.8h10" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><circle cx="14.4" cy="16.7" r="1.2" fill="currentColor"/><circle cx="19.2" cy="16.7" r="1.2" fill="currentColor"/></svg>';
		case 'car':
		default:
			return '<svg class="xciv-rider-modes__icon" width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M4 14.5 6.2 9.2c.25-.6.85-1 1.5-1h8.6c.65 0 1.25.4 1.5 1L20 14.5" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M3.5 14.5h17" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><path d="M5.2 14.5v2.2M18.8 14.5v2.2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><circle cx="7.4" cy="16.9" r="1.35" fill="currentColor"/><circle cx="16.6" cy="16.9" r="1.35" fill="currentColor"/><path d="M9 11.2h6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>';
	}
}

/**
 * Render lead-rider mode chips (shown with Lead Delivery).
 */
function xciv_lead_rider_controls_render(): string {
	$modes    = xciv_lead_rider_modes();
	$settings = xciv_lead_rider_settings();
	$default  = (string) ( $settings['default_mode'] ?? 'rideshare' );
	if ( $default === 'car' || ! isset( $modes[ $default ] ) ) {
		$default = isset( $modes['rideshare'] ) ? 'rideshare' : (string) array_key_first( $modes );
	}

	ob_start();
	?>
	<div
		class="xciv-rider-modes"
		data-xciv-rider-modes
		role="group"
		aria-label="<?php echo esc_attr__( 'Lead rider vehicle', 'xciv-courier' ); ?>"
	>
		<span class="xciv-rider-modes__label"><?php esc_html_e( 'Rider', 'xciv-courier' ); ?></span>
		<div class="xciv-rider-modes__list">
			<?php foreach ( $modes as $key => $meta ) : ?>
				<button
					type="button"
					class="xciv-rider-modes__btn<?php echo $key === $default ? ' is-active' : ''; ?>"
					data-xciv-rider="<?php echo esc_attr( $key ); ?>"
					aria-pressed="<?php echo $key === $default ? 'true' : 'false'; ?>"
					title="<?php echo esc_attr( (string) $meta['hint'] ); ?>"
				>
					<?php echo xciv_lead_rider_icon( $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="xciv-rider-modes__text"><?php echo esc_html( (string) $meta['short'] ); ?></span>
				</button>
			<?php endforeach; ?>
		</div>
		<span class="screen-reader-text xciv-rider-modes__hint" data-xciv-rider-hint><?php echo esc_html( (string) ( $modes[ $default ]['hint'] ?? '' ) ); ?></span>
		<script type="application/json" data-xciv-rider-config><?php echo wp_json_encode(
			array(
				'default' => $default,
				'modes'   => $modes,
				'limits'  => array(
					'tricycle'  => array(
						'max_kg'     => (float) ( $settings['tricycle_max_kg'] ?? 25 ),
						'max_liters' => (float) ( $settings['tricycle_max_liters'] ?? 80 ),
						'max_miles'  => (float) ( $settings['tricycle_max_miles'] ?? 8 ),
						'helmet'     => ! empty( $settings['tricycle_helmet'] ),
						'rain_pause' => ! empty( $settings['tricycle_rain_pause'] ),
					),
					'rideshare' => array(
						'max_l'       => (float) ( $settings['rideshare_max_l'] ?? 45 ),
						'max_w'       => (float) ( $settings['rideshare_max_w'] ?? 35 ),
						'max_h'       => (float) ( $settings['rideshare_max_h'] ?? 25 ),
						'surge_min'   => (int) ( $settings['rideshare_surge_min'] ?? 12 ),
						'cabin_only'  => ! empty( $settings['rideshare_cabin_only'] ),
						'no_drive'    => ! empty( $settings['rideshare_no_drive'] ),
					),
					'car'       => array(
						'max_miles' => (float) ( $settings['car_max_miles'] ?? 18 ),
					),
				),
			)
		); ?></script>
	</div>
	<?php

	$html = (string) ob_get_clean();
	return function_exists( 'xciv_compact_chrome_html' ) ? xciv_compact_chrome_html( $html ) : $html;
}
add_shortcode( 'xciv_lead_rider_controls', 'xciv_lead_rider_controls_render' );
