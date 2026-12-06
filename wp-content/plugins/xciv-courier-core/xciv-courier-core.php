<?php
/**
 * Plugin Name: XCIV Courier Core
 * Description: Ops dashboard, lead-rider modes, hubs, live delivery fare (Distance Matrix / geofences), and lead-rider map for XCIV Courier.
 * Version: 1.3.1
 * Author: XCIV
 * Text Domain: xciv-courier-core
 * Requires at least: 6.4
 * Requires PHP: 8.0
 *
 * @package XCIV_Courier_Core
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'XCIV_CORE_VERSION', '1.3.1' );
define( 'XCIV_CORE_FILE', __FILE__ );
define( 'XCIV_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'XCIV_CORE_URI', plugin_dir_url( __FILE__ ) );
define( 'XCIV_CORE_OPTION', 'xciv_core_settings' );

require_once XCIV_CORE_DIR . 'includes/settings.php';
require_once XCIV_CORE_DIR . 'includes/fare.php';
require_once XCIV_CORE_DIR . 'includes/map.php';
require_once XCIV_CORE_DIR . 'includes/demand-radar.php';
require_once XCIV_CORE_DIR . 'includes/tracking.php';
require_once XCIV_CORE_DIR . 'includes/venues.php';
require_once XCIV_CORE_DIR . 'includes/payments.php';
require_once XCIV_CORE_DIR . 'includes/admin.php';

/**
 * Boot hooks.
 */
function xciv_core_boot(): void {
	xciv_core_register_settings();
	xciv_core_migrate_rider_modes();
}
add_action( 'init', 'xciv_core_boot' );

/**
 * One-time: disable car / self-drive; default Uber rideshare + e-tricycle.
 */
function xciv_core_migrate_rider_modes(): void {
	if ( get_option( 'xciv_core_rider_modes_v2' ) === '1' ) {
		return;
	}
	$settings = get_option( XCIV_CORE_OPTION, array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}
	if ( ! isset( $settings['lead_rider'] ) || ! is_array( $settings['lead_rider'] ) ) {
		$settings['lead_rider'] = array();
	}
	$lr = $settings['lead_rider'];
	$modes = isset( $lr['modes'] ) && is_array( $lr['modes'] ) ? $lr['modes'] : array();
	$modes['car']       = false;
	$modes['rideshare'] = true;
	$modes['tricycle']  = true;
	$lr['modes']        = $modes;
	$default            = sanitize_key( (string) ( $lr['default_mode'] ?? 'rideshare' ) );
	if ( $default === 'car' || empty( $modes[ $default ] ) ) {
		$default = 'rideshare';
	}
	$lr['default_mode']     = $default;
	$lr['notes_rideshare']  = (string) ( $lr['notes_rideshare'] ?? '' );
	$lr['notes_tricycle']   = (string) ( $lr['notes_tricycle'] ?? '' );
	if ( $lr['notes_rideshare'] === '' || str_contains( strtolower( $lr['notes_rideshare'] ), 'no personal vehicle' ) ) {
		$lr['notes_rideshare'] = 'Rider travels by Uber as a passenger — no personal car. Cabin-safe parcels only.';
	}
	if ( $lr['notes_tricycle'] === '' || str_contains( strtolower( $lr['notes_tricycle'] ), 'cargo fits rear' ) ) {
		$lr['notes_tricycle'] = 'Goods delivery by e-tricycle — cargo in rear basket / trunk box; prefer flat routes under max range.';
	}
	$settings['lead_rider'] = $lr;
	update_option( XCIV_CORE_OPTION, $settings, false );
	update_option( 'xciv_core_rider_modes_v2', '1', false );
}

/**
 * Activation defaults.
 */
function xciv_core_activate(): void {
	if ( get_option( XCIV_CORE_OPTION ) === false ) {
		add_option( XCIV_CORE_OPTION, xciv_core_default_settings() );
	}
}
register_activation_hook( __FILE__, 'xciv_core_activate' );
