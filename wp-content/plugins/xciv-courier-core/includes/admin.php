<?php
/**
 * XCIV Courier Core admin dashboard.
 *
 * @package XCIV_Courier_Core
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register admin menu.
 */
function xciv_core_admin_menu(): void {
	add_menu_page(
		__( 'XCIV Courier', 'xciv-courier-core' ),
		__( 'XCIV Courier', 'xciv-courier-core' ),
		'manage_options',
		'xciv-courier',
		'xciv_core_render_dashboard',
		'dashicons-location-alt',
		56
	);

	add_submenu_page(
		'xciv-courier',
		__( 'Dashboard', 'xciv-courier-core' ),
		__( 'Dashboard', 'xciv-courier-core' ),
		'manage_options',
		'xciv-courier',
		'xciv_core_render_dashboard'
	);

	add_submenu_page(
		'xciv-courier',
		__( 'Lead Rider', 'xciv-courier-core' ),
		__( 'Lead Rider', 'xciv-courier-core' ),
		'manage_options',
		'xciv-courier-rider',
		'xciv_core_render_rider_page'
	);

	add_submenu_page(
		'xciv-courier',
		__( 'Map', 'xciv-courier-core' ),
		__( 'Map', 'xciv-courier-core' ),
		'manage_options',
		'xciv-courier-map',
		'xciv_core_render_map_page'
	);

	add_submenu_page(
		'xciv-courier',
		__( 'Delivery fare', 'xciv-courier-core' ),
		__( 'Delivery fare', 'xciv-courier-core' ),
		'manage_options',
		'xciv-courier-fare',
		'xciv_core_render_fare_page'
	);

	add_submenu_page(
		'xciv-courier',
		__( 'Dispatch', 'xciv-courier-core' ),
		__( 'Dispatch', 'xciv-courier-core' ),
		'manage_options',
		'xciv-courier-dispatch',
		'xciv_core_render_dispatch_page'
	);

	add_submenu_page(
		'xciv-courier',
		__( 'Venues', 'xciv-courier-core' ),
		__( 'Venues', 'xciv-courier-core' ),
		'manage_options',
		'xciv-courier-venues',
		'xciv_core_render_venues_page'
	);
}
add_action( 'admin_menu', 'xciv_core_admin_menu' );

/**
 * Admin assets on plugin screens.
 *
 * @param string $hook Hook suffix.
 */
function xciv_core_admin_assets( string $hook ): void {
	if ( strpos( $hook, 'xciv-courier' ) === false ) {
		return;
	}

	wp_enqueue_style(
		'xciv-core-admin',
		XCIV_CORE_URI . 'assets/css/admin.css',
		array(),
		XCIV_CORE_VERSION
	);

	if ( strpos( $hook, 'xciv-courier-dispatch' ) !== false || $hook === 'toplevel_page_xciv-courier' ) {
		wp_enqueue_script(
			'xciv-core-dispatch',
			XCIV_CORE_URI . 'assets/js/dispatch.js',
			array(),
			XCIV_CORE_VERSION,
			true
		);
		wp_localize_script(
			'xciv-core-dispatch',
			'xcivDispatch',
			array(
				'restUrl' => esc_url_raw( rest_url( 'xciv/v1/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'stages'  => function_exists( 'xciv_booking_status_stages' ) ? xciv_booking_status_stages() : array(),
				'i18n'    => array(
					'assign'  => __( 'Assign me', 'xciv-courier-core' ),
					'ping'    => __( 'Ping GPS', 'xciv-courier-core' ),
					'saved'   => __( 'Updated', 'xciv-courier-core' ),
					'error'   => __( 'Request failed', 'xciv-courier-core' ),
					'thread'  => __( 'Send', 'xciv-courier-core' ),
					'empty'   => __( 'No open bookings.', 'xciv-courier-core' ),
				),
			)
		);
	}

	if ( strpos( $hook, 'xciv-courier-dispatch' ) !== false && function_exists( 'xciv_core_enqueue_demand_radar_assets' ) ) {
		xciv_core_enqueue_demand_radar_assets( true );
	}
}
add_action( 'admin_enqueue_scripts', 'xciv_core_admin_assets' );

/**
 * Lightweight ops stats for the dashboard.
 *
 * @return array{open_bookings:int,processing:int,completed_week:int,sms_ready:bool,map_provider:string}
 */
function xciv_core_dashboard_stats(): array {
	$open = 0;
	$proc = 0;
	$done = 0;

	if ( function_exists( 'wc_get_orders' ) ) {
		$open = (int) count(
			wc_get_orders(
				array(
					'status' => array( 'wc-on-hold', 'wc-pending' ),
					'limit'  => 50,
					'return' => 'ids',
				)
			)
		);
		$proc = (int) count(
			wc_get_orders(
				array(
					'status' => array( 'wc-processing' ),
					'limit'  => 50,
					'return' => 'ids',
				)
			)
		);
		$done = (int) count(
			wc_get_orders(
				array(
					'status'       => array( 'wc-completed' ),
					'limit'        => 100,
					'return'       => 'ids',
					'date_created' => '>' . gmdate( 'Y-m-d', strtotime( '-7 days' ) ),
				)
			)
		);
	}

	$settings = xciv_core_settings();
	$token    = (string) ( $settings['map']['mapbox_token'] ?? '' );
	$provider = (string) ( $settings['map']['provider'] ?? 'custom' );
	if ( $provider === 'mapbox' && $token === '' ) {
		$provider = 'custom';
	}

	return array(
		'open_bookings'  => $open,
		'processing'     => $proc,
		'completed_week' => $done,
		'sms_ready'      => function_exists( 'xciv_sms_is_configured' ) ? xciv_sms_is_configured() : false,
		'map_provider'   => $provider,
	);
}

/**
 * Shell chrome for admin pages.
 *
 * @param string               $title Page title.
 * @param string               $active Active nav key.
 * @param callable             $body  Content callback.
 */
function xciv_core_admin_shell( string $title, string $active, callable $body ): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$nav = array(
		'dashboard' => array(
			'label' => __( 'Dashboard', 'xciv-courier-core' ),
			'url'   => admin_url( 'admin.php?page=xciv-courier' ),
		),
		'dispatch'  => array(
			'label' => __( 'Dispatch', 'xciv-courier-core' ),
			'url'   => admin_url( 'admin.php?page=xciv-courier-dispatch' ),
		),
		'venues'    => array(
			'label' => __( 'Venues', 'xciv-courier-core' ),
			'url'   => admin_url( 'admin.php?page=xciv-courier-venues' ),
		),
		'rider'     => array(
			'label' => __( 'Lead Rider', 'xciv-courier-core' ),
			'url'   => admin_url( 'admin.php?page=xciv-courier-rider' ),
		),
		'map'       => array(
			'label' => __( 'Map', 'xciv-courier-core' ),
			'url'   => admin_url( 'admin.php?page=xciv-courier-map' ),
		),
		'fare'      => array(
			'label' => __( 'Delivery fare', 'xciv-courier-core' ),
			'url'   => admin_url( 'admin.php?page=xciv-courier-fare' ),
		),
	);
	?>
	<div class="wrap xciv-admin">
		<header class="xciv-admin__hero">
			<div>
				<p class="xciv-admin__eyebrow"><?php esc_html_e( 'XCIV Courier Core', 'xciv-courier-core' ); ?></p>
				<h1><?php echo esc_html( $title ); ?></h1>
			</div>
			<nav class="xciv-admin__nav" aria-label="<?php esc_attr_e( 'XCIV Courier', 'xciv-courier-core' ); ?>">
				<?php foreach ( $nav as $key => $item ) : ?>
					<a
						class="xciv-admin__nav-link<?php echo $key === $active ? ' is-active' : ''; ?>"
						href="<?php echo esc_url( $item['url'] ); ?>"
					><?php echo esc_html( $item['label'] ); ?></a>
				<?php endforeach; ?>
			</nav>
		</header>
		<?php $body(); ?>
	</div>
	<?php
}

/**
 * Dashboard page.
 */
function xciv_core_render_dashboard(): void {
	xciv_core_admin_shell(
		__( 'Ops dashboard', 'xciv-courier-core' ),
		'dashboard',
		static function (): void {
			$stats    = xciv_core_dashboard_stats();
			$settings = xciv_core_settings();
			$modes    = $settings['lead_rider']['modes'] ?? array();
			?>
			<section class="xciv-admin__stats">
				<article class="xciv-admin__stat">
					<span class="xciv-admin__stat-label"><?php esc_html_e( 'Open', 'xciv-courier-core' ); ?></span>
					<strong class="xciv-admin__stat-value"><?php echo esc_html( (string) $stats['open_bookings'] ); ?></strong>
					<span class="xciv-admin__stat-meta"><?php esc_html_e( 'Pending / on-hold sits', 'xciv-courier-core' ); ?></span>
				</article>
				<article class="xciv-admin__stat">
					<span class="xciv-admin__stat-label"><?php esc_html_e( 'Live', 'xciv-courier-core' ); ?></span>
					<strong class="xciv-admin__stat-value"><?php echo esc_html( (string) $stats['processing'] ); ?></strong>
					<span class="xciv-admin__stat-meta"><?php esc_html_e( 'Processing bookings', 'xciv-courier-core' ); ?></span>
				</article>
				<article class="xciv-admin__stat">
					<span class="xciv-admin__stat-label"><?php esc_html_e( 'Week', 'xciv-courier-core' ); ?></span>
					<strong class="xciv-admin__stat-value"><?php echo esc_html( (string) $stats['completed_week'] ); ?></strong>
					<span class="xciv-admin__stat-meta"><?php esc_html_e( 'Completed last 7 days', 'xciv-courier-core' ); ?></span>
				</article>
				<article class="xciv-admin__stat">
					<span class="xciv-admin__stat-label"><?php esc_html_e( 'Map', 'xciv-courier-core' ); ?></span>
					<strong class="xciv-admin__stat-value"><?php echo esc_html( strtoupper( (string) $stats['map_provider'] ) ); ?></strong>
					<span class="xciv-admin__stat-meta">
						<?php
						echo $stats['sms_ready']
							? esc_html__( 'SMS ready', 'xciv-courier-core' )
							: esc_html__( 'SMS needs setup', 'xciv-courier-core' );
						?>
					</span>
				</article>
			</section>

			<section class="xciv-admin__card xciv-admin__dispatch" data-xciv-dispatch>
				<div class="xciv-admin__dispatch-head">
					<h2><?php esc_html_e( 'Live dispatch queue', 'xciv-courier-core' ); ?></h2>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=xciv-courier-dispatch' ) ); ?>">
							<?php esc_html_e( 'Open full board', 'xciv-courier-core' ); ?>
						</a>
					</p>
				</div>
				<div data-xciv-dispatch-list class="xciv-dispatch-list">
					<p class="xciv-dispatch-empty"><?php esc_html_e( 'Loading…', 'xciv-courier-core' ); ?></p>
				</div>
			</section>

			<section class="xciv-admin__grid">
				<article class="xciv-admin__card">
					<h2><?php esc_html_e( 'Lead rider modes', 'xciv-courier-core' ); ?></h2>
					<p><?php esc_html_e( 'Header chips: Uber (rider travel) and e-tricycle (goods delivery). Self-drive car is off.', 'xciv-courier-core' ); ?></p>
					<ul class="xciv-admin__pills">
						<li class="<?php echo ! empty( $modes['rideshare'] ) ? 'is-on' : 'is-off'; ?>"><?php esc_html_e( 'Uber', 'xciv-courier-core' ); ?></li>
						<li class="<?php echo ! empty( $modes['tricycle'] ) ? 'is-on' : 'is-off'; ?>"><?php esc_html_e( 'E-Tricycle', 'xciv-courier-core' ); ?></li>
					</ul>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=xciv-courier-rider' ) ); ?>">
							<?php esc_html_e( 'Configure rider limits', 'xciv-courier-core' ); ?>
						</a>
					</p>
				</article>

				<article class="xciv-admin__card">
					<h2><?php esc_html_e( 'Lead rider map', 'xciv-courier-core' ); ?></h2>
					<p><?php esc_html_e( 'Mapbox when a token is set; otherwise a custom Leaflet / OSM map. Shortcode:', 'xciv-courier-core' ); ?> <code>[xciv_lead_rider_map]</code></p>
					<p>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=xciv-courier-map' ) ); ?>">
							<?php esc_html_e( 'Map settings', 'xciv-courier-core' ); ?>
						</a>
						<?php if ( function_exists( 'wc_get_page_permalink' ) ) : ?>
							<a class="button" href="<?php echo esc_url( (string) wc_get_page_permalink( 'myaccount' ) ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Open My Account', 'xciv-courier-core' ); ?>
							</a>
						<?php endif; ?>
					</p>
				</article>

				<article class="xciv-admin__card">
					<h2><?php esc_html_e( 'Service hubs', 'xciv-courier-core' ); ?></h2>
					<ul class="xciv-admin__hubs">
						<?php foreach ( (array) $settings['hubs'] as $hub ) : ?>
							<li>
								<strong><?php echo esc_html( (string) ( $hub['label'] ?? '' ) ); ?></strong>
								<span><?php echo esc_html( (string) ( $hub['zip'] ?? '' ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</article>

				<article class="xciv-admin__card">
					<h2><?php esc_html_e( 'Front header', 'xciv-courier-core' ); ?></h2>
					<p><?php esc_html_e( 'Lead Delivery shows rider chips. Pickup & Location shows hub chips + Near me. Defaults live under Map → Fulfillment.', 'xciv-courier-core' ); ?></p>
					<?php
					$ff = is_array( $settings['fulfillment'] ?? null ) ? $settings['fulfillment'] : array();
					?>
					<ul class="xciv-admin__pills">
						<li class="is-on"><?php echo esc_html( (string) ( $ff['default_mode'] ?? 'delivery' ) ); ?></li>
						<li class="is-on"><?php echo esc_html( (string) ( $ff['default_hub'] ?? 'ucity' ) ); ?></li>
					</ul>
				</article>

				<article class="xciv-admin__card">
					<h2><?php esc_html_e( 'Delivery fare', 'xciv-courier-core' ); ?></h2>
					<p><?php esc_html_e( 'Live hub → venue quotes (Distance Matrix when keyed), free-radius geofence, optional zone surcharges.', 'xciv-courier-core' ); ?></p>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=xciv-courier-fare' ) ); ?>">
							<?php esc_html_e( 'Configure fare', 'xciv-courier-core' ); ?>
						</a>
					</p>
				</article>
			</section>
			<?php
		}
	);
}

/**
 * Lead rider settings page.
 */
function xciv_core_render_rider_page(): void {
	xciv_core_admin_shell(
		__( 'Lead rider', 'xciv-courier-core' ),
		'rider',
		static function (): void {
			$settings = xciv_core_settings();
			$lr       = $settings['lead_rider'];
			?>
			<form method="post" action="options.php" class="xciv-admin__form">
				<?php settings_fields( 'xciv_core' ); ?>
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][provider]" value="<?php echo esc_attr( (string) $settings['map']['provider'] ); ?>">
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][mapbox_token]" value="<?php echo esc_attr( (string) $settings['map']['mapbox_token'] ); ?>">
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][mapbox_style]" value="<?php echo esc_attr( (string) $settings['map']['mapbox_style'] ); ?>">
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][center_lat]" value="<?php echo esc_attr( (string) $settings['map']['center_lat'] ); ?>">
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][center_lng]" value="<?php echo esc_attr( (string) $settings['map']['center_lng'] ); ?>">
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][zoom]" value="<?php echo esc_attr( (string) $settings['map']['zoom'] ); ?>">
				<?php if ( ! empty( $settings['map']['show_hubs'] ) ) : ?>
					<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][show_hubs]" value="1">
				<?php endif; ?>
				<?php if ( ! empty( $settings['map']['show_venues'] ) ) : ?>
					<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][show_venues]" value="1">
				<?php endif; ?>
				<?php if ( ! empty( $settings['map']['show_radius'] ) ) : ?>
					<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][show_radius]" value="1">
				<?php endif; ?>
				<?php
				$ff = is_array( $settings['fulfillment'] ?? null ) ? $settings['fulfillment'] : array();
				?>
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[fulfillment][default_mode]" value="<?php echo esc_attr( (string) ( $ff['default_mode'] ?? 'delivery' ) ); ?>">
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[fulfillment][default_hub]" value="<?php echo esc_attr( (string) ( $ff['default_hub'] ?? 'ucity' ) ); ?>">
				<?php foreach ( (array) $settings['hubs'] as $i => $hub ) : ?>
					<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[hubs][<?php echo (int) $i; ?>][id]" value="<?php echo esc_attr( (string) $hub['id'] ); ?>">
					<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[hubs][<?php echo (int) $i; ?>][label]" value="<?php echo esc_attr( (string) $hub['label'] ); ?>">
					<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[hubs][<?php echo (int) $i; ?>][zip]" value="<?php echo esc_attr( (string) $hub['zip'] ); ?>">
					<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[hubs][<?php echo (int) $i; ?>][lat]" value="<?php echo esc_attr( (string) $hub['lat'] ); ?>">
					<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[hubs][<?php echo (int) $i; ?>][lng]" value="<?php echo esc_attr( (string) $hub['lng'] ); ?>">
					<?php if ( ! isset( $hub['pickup_enabled'] ) || ! empty( $hub['pickup_enabled'] ) ) : ?>
						<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[hubs][<?php echo (int) $i; ?>][pickup_enabled]" value="1">
					<?php endif; ?>
				<?php endforeach; ?>
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][base_address]" value="<?php echo esc_attr( (string) ( $lr['base_address'] ?? '' ) ); ?>">
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][base_lat]" value="<?php echo esc_attr( (string) ( $lr['base_lat'] ?? '' ) ); ?>">
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][base_lng]" value="<?php echo esc_attr( (string) ( $lr['base_lng'] ?? '' ) ); ?>">
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][base_public_label]" value="<?php echo esc_attr( (string) ( $lr['base_public_label'] ?? 'University City' ) ); ?>">
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][base_public_zip]" value="<?php echo esc_attr( (string) ( $lr['base_public_zip'] ?? '28262' ) ); ?>">

				<section class="xciv-admin__card">
					<h2><?php esc_html_e( 'Enabled modes', 'xciv-courier-core' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Self-drive car is disabled. Uber = rider travel to the sit; E-Tricycle = goods / order delivery.', 'xciv-courier-core' ); ?></p>
					<label class="xciv-admin__check"><input type="checkbox" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][modes][rideshare]" value="1" <?php checked( ! empty( $lr['modes']['rideshare'] ) ); ?>> <?php esc_html_e( 'Uber / rideshare (passenger travel to the sit)', 'xciv-courier-core' ); ?></label>
					<label class="xciv-admin__check"><input type="checkbox" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][modes][tricycle]" value="1" <?php checked( ! empty( $lr['modes']['tricycle'] ) ); ?>> <?php esc_html_e( 'E-Tricycle (goods delivery)', 'xciv-courier-core' ); ?></label>
					<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][modes][car]" value="0">
					<p>
						<label for="xciv-default-mode"><?php esc_html_e( 'Default mode', 'xciv-courier-core' ); ?></label><br>
						<select id="xciv-default-mode" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][default_mode]">
							<option value="rideshare" <?php selected( (string) $lr['default_mode'], 'rideshare' ); ?>><?php esc_html_e( 'Uber / rideshare', 'xciv-courier-core' ); ?></option>
							<option value="tricycle" <?php selected( (string) $lr['default_mode'], 'tricycle' ); ?>><?php esc_html_e( 'E-Tricycle', 'xciv-courier-core' ); ?></option>
						</select>
					</p>
				</section>

				<section class="xciv-admin__card">
					<h2><?php esc_html_e( 'Private base (undisclosed)', 'xciv-courier-core' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Street address stays in admin only. Public maps and listings show the ZIP / area label — never the street.', 'xciv-courier-core' ); ?></p>
					<p><label><?php esc_html_e( 'Private street address', 'xciv-courier-core' ); ?><br>
						<input type="text" class="large-text" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][base_address]" value="<?php echo esc_attr( (string) ( $lr['base_address'] ?? '' ) ); ?>" autocomplete="off">
					</label></p>
					<p>
						<label><?php esc_html_e( 'Base lat', 'xciv-courier-core' ); ?><br>
							<input type="number" step="0.0000001" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][base_lat]" value="<?php echo esc_attr( (string) ( $lr['base_lat'] ?? '' ) ); ?>">
						</label>
						&nbsp;
						<label><?php esc_html_e( 'Base lng', 'xciv-courier-core' ); ?><br>
							<input type="number" step="0.0000001" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][base_lng]" value="<?php echo esc_attr( (string) ( $lr['base_lng'] ?? '' ) ); ?>">
						</label>
					</p>
					<p>
						<label><?php esc_html_e( 'Public map label', 'xciv-courier-core' ); ?><br>
							<input type="text" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][base_public_label]" value="<?php echo esc_attr( (string) ( $lr['base_public_label'] ?? 'University City' ) ); ?>">
						</label>
						&nbsp;
						<label><?php esc_html_e( 'Public ZIP', 'xciv-courier-core' ); ?><br>
							<input type="text" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][base_public_zip]" value="<?php echo esc_attr( (string) ( $lr['base_public_zip'] ?? '28262' ) ); ?>">
						</label>
					</p>
				</section>

				<section class="xciv-admin__grid">
					<article class="xciv-admin__card">
						<h2><?php esc_html_e( 'E-Tricycle limits', 'xciv-courier-core' ); ?></h2>
						<p><label><?php esc_html_e( 'Max cargo (kg)', 'xciv-courier-core' ); ?><br>
							<input type="number" step="0.1" min="1" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][tricycle_max_kg]" value="<?php echo esc_attr( (string) $lr['tricycle_max_kg'] ); ?>">
						</label></p>
						<p><label><?php esc_html_e( 'Max volume (liters)', 'xciv-courier-core' ); ?><br>
							<input type="number" step="1" min="1" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][tricycle_max_liters]" value="<?php echo esc_attr( (string) $lr['tricycle_max_liters'] ); ?>">
						</label></p>
						<p><label><?php esc_html_e( 'Max range (miles)', 'xciv-courier-core' ); ?><br>
							<input type="number" step="0.1" min="1" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][tricycle_max_miles]" value="<?php echo esc_attr( (string) $lr['tricycle_max_miles'] ); ?>">
						</label></p>
						<label class="xciv-admin__check"><input type="checkbox" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][tricycle_helmet]" value="1" <?php checked( ! empty( $lr['tricycle_helmet'] ) ); ?>> <?php esc_html_e( 'Helmet required', 'xciv-courier-core' ); ?></label>
						<label class="xciv-admin__check"><input type="checkbox" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][tricycle_rain_pause]" value="1" <?php checked( ! empty( $lr['tricycle_rain_pause'] ) ); ?>> <?php esc_html_e( 'Pause outdoor sits in heavy rain', 'xciv-courier-core' ); ?></label>
						<p><label><?php esc_html_e( 'Rider note', 'xciv-courier-core' ); ?><br>
							<textarea rows="3" class="large-text" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][notes_tricycle]"><?php echo esc_textarea( (string) $lr['notes_tricycle'] ); ?></textarea>
						</label></p>
					</article>

					<article class="xciv-admin__card">
						<h2><?php esc_html_e( 'Rideshare / Uber limits', 'xciv-courier-core' ); ?></h2>
						<p><?php esc_html_e( 'For lead riders who take Uber/Lyft instead of driving.', 'xciv-courier-core' ); ?></p>
						<p><label><?php esc_html_e( 'Max parcel L × W × H (cm)', 'xciv-courier-core' ); ?><br>
							<input type="number" step="1" min="1" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][rideshare_max_l]" value="<?php echo esc_attr( (string) $lr['rideshare_max_l'] ); ?>" style="width:5rem">
							×
							<input type="number" step="1" min="1" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][rideshare_max_w]" value="<?php echo esc_attr( (string) $lr['rideshare_max_w'] ); ?>" style="width:5rem">
							×
							<input type="number" step="1" min="1" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][rideshare_max_h]" value="<?php echo esc_attr( (string) $lr['rideshare_max_h'] ); ?>" style="width:5rem">
						</label></p>
						<p><label><?php esc_html_e( 'Surge buffer (minutes)', 'xciv-courier-core' ); ?><br>
							<input type="number" min="0" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][rideshare_surge_min]" value="<?php echo esc_attr( (string) $lr['rideshare_surge_min'] ); ?>">
						</label></p>
						<label class="xciv-admin__check"><input type="checkbox" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][rideshare_cabin_only]" value="1" <?php checked( ! empty( $lr['rideshare_cabin_only'] ) ); ?>> <?php esc_html_e( 'Cabin-only cargo (no trunk assumption)', 'xciv-courier-core' ); ?></label>
						<label class="xciv-admin__check"><input type="checkbox" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][rideshare_no_drive]" value="1" <?php checked( ! empty( $lr['rideshare_no_drive'] ) ); ?>> <?php esc_html_e( 'Confirm rider is passenger (not driving)', 'xciv-courier-core' ); ?></label>
						<p><label><?php esc_html_e( 'Rider note', 'xciv-courier-core' ); ?><br>
							<textarea rows="3" class="large-text" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][notes_rideshare]"><?php echo esc_textarea( (string) $lr['notes_rideshare'] ); ?></textarea>
						</label></p>
					</article>

					<article class="xciv-admin__card">
						<h2><?php esc_html_e( 'Car delivery', 'xciv-courier-core' ); ?></h2>
						<p><label><?php esc_html_e( 'Max service range (miles)', 'xciv-courier-core' ); ?><br>
							<input type="number" step="0.1" min="1" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][car_max_miles]" value="<?php echo esc_attr( (string) $lr['car_max_miles'] ); ?>">
						</label></p>
					</article>
				</section>

				<?php submit_button( __( 'Save lead rider settings', 'xciv-courier-core' ) ); ?>
			</form>
			<?php
		}
	);
}

/**
 * Map settings page.
 */
function xciv_core_render_map_page(): void {
	xciv_core_admin_shell(
		__( 'Lead rider map', 'xciv-courier-core' ),
		'map',
		static function (): void {
			$settings = xciv_core_settings();
			$map      = $settings['map'];
			$lr       = $settings['lead_rider'];
			?>
			<form method="post" action="options.php" class="xciv-admin__form">
				<?php settings_fields( 'xciv_core' ); ?>

				<?php // Preserve lead_rider when saving map-only form. ?>
				<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][default_mode]" value="<?php echo esc_attr( (string) $lr['default_mode'] ); ?>">
				<?php foreach ( array( 'car', 'tricycle', 'rideshare' ) as $mode ) : ?>
					<?php if ( ! empty( $lr['modes'][ $mode ] ) ) : ?>
						<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][modes][<?php echo esc_attr( $mode ); ?>]" value="1">
					<?php endif; ?>
				<?php endforeach; ?>
				<?php
				$preserve = array(
					'tricycle_max_kg',
					'tricycle_max_liters',
					'tricycle_max_miles',
					'rideshare_max_l',
					'rideshare_max_w',
					'rideshare_max_h',
					'rideshare_surge_min',
					'car_max_miles',
					'notes_tricycle',
					'notes_rideshare',
					'base_address',
					'base_lat',
					'base_lng',
					'base_public_label',
					'base_public_zip',
				);
				foreach ( $preserve as $key ) :
					?>
					<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) ( $lr[ $key ] ?? '' ) ); ?>">
				<?php endforeach; ?>
				<?php foreach ( array( 'tricycle_helmet', 'tricycle_rain_pause', 'rideshare_cabin_only', 'rideshare_no_drive' ) as $flag ) : ?>
					<?php if ( ! empty( $lr[ $flag ] ) ) : ?>
						<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[lead_rider][<?php echo esc_attr( $flag ); ?>]" value="1">
					<?php endif; ?>
				<?php endforeach; ?>

				<section class="xciv-admin__card">
					<h2><?php esc_html_e( 'Provider', 'xciv-courier-core' ); ?></h2>
					<p><?php esc_html_e( 'Choose Mapbox for styled GL maps, or Custom for Leaflet. A Mapbox token is optional for Custom, but when set it powers Leaflet tiles and geocoding (otherwise Carto/OSM + Nominatim).', 'xciv-courier-core' ); ?></p>
					<label class="xciv-admin__check"><input type="radio" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][provider]" value="mapbox" <?php checked( (string) $map['provider'], 'mapbox' ); ?>> <?php esc_html_e( 'Mapbox', 'xciv-courier-core' ); ?></label>
					<label class="xciv-admin__check"><input type="radio" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][provider]" value="custom" <?php checked( (string) $map['provider'], 'custom' ); ?>> <?php esc_html_e( 'Custom (Leaflet / OSM)', 'xciv-courier-core' ); ?></label>
					<p><label><?php esc_html_e( 'Mapbox access token', 'xciv-courier-core' ); ?><br>
						<input type="text" class="large-text" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][mapbox_token]" value="<?php echo esc_attr( (string) $map['mapbox_token'] ); ?>" placeholder="pk.…" autocomplete="off">
					</label></p>
					<p class="description"><?php esc_html_e( 'Or define XCIV_MAPBOX_TOKEN in wp-config.php. Used by Mapbox GL and by Custom/Leaflet for tiles + geocoding. If Mapbox is selected without a token, the custom map is used automatically.', 'xciv-courier-core' ); ?></p>
					<p><label><?php esc_html_e( 'Mapbox style URL', 'xciv-courier-core' ); ?><br>
						<input type="text" class="large-text" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][mapbox_style]" value="<?php echo esc_attr( (string) $map['mapbox_style'] ); ?>">
					</label></p>
				</section>

				<section class="xciv-admin__card">
					<h2><?php esc_html_e( 'View', 'xciv-courier-core' ); ?></h2>
					<p><label><?php esc_html_e( 'Center lat', 'xciv-courier-core' ); ?>
						<input type="number" step="0.0001" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][center_lat]" value="<?php echo esc_attr( (string) $map['center_lat'] ); ?>">
					</label>
					<label><?php esc_html_e( 'lng', 'xciv-courier-core' ); ?>
						<input type="number" step="0.0001" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][center_lng]" value="<?php echo esc_attr( (string) $map['center_lng'] ); ?>">
					</label>
					<label><?php esc_html_e( 'Zoom', 'xciv-courier-core' ); ?>
						<input type="number" step="0.1" min="3" max="18" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][zoom]" value="<?php echo esc_attr( (string) $map['zoom'] ); ?>">
					</label></p>
					<label class="xciv-admin__check"><input type="checkbox" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][show_hubs]" value="1" <?php checked( ! empty( $map['show_hubs'] ) ); ?>> <?php esc_html_e( 'Show hubs', 'xciv-courier-core' ); ?></label>
					<label class="xciv-admin__check"><input type="checkbox" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][show_venues]" value="1" <?php checked( ! empty( $map['show_venues'] ) ); ?>> <?php esc_html_e( 'Show venue pins', 'xciv-courier-core' ); ?></label>
					<label class="xciv-admin__check"><input type="checkbox" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[map][show_radius]" value="1" <?php checked( ! empty( $map['show_radius'] ) ); ?>> <?php esc_html_e( 'Show rider / free radius rings', 'xciv-courier-core' ); ?></label>
				</section>

				<?php
				$ff = is_array( $settings['fulfillment'] ?? null ) ? $settings['fulfillment'] : array( 'default_mode' => 'delivery', 'default_hub' => 'ucity' );
				?>
				<section class="xciv-admin__card">
					<h2><?php esc_html_e( 'Fulfillment (header)', 'xciv-courier-core' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Controls the Lead Delivery / Pickup & Location tab defaults and which hubs appear as pickup chips.', 'xciv-courier-core' ); ?></p>
					<p>
						<label for="xciv-fulfillment-mode"><?php esc_html_e( 'Default header mode', 'xciv-courier-core' ); ?></label><br>
						<select id="xciv-fulfillment-mode" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[fulfillment][default_mode]">
							<option value="delivery" <?php selected( (string) ( $ff['default_mode'] ?? '' ), 'delivery' ); ?>><?php esc_html_e( 'Lead Delivery', 'xciv-courier-core' ); ?></option>
							<option value="pickup" <?php selected( (string) ( $ff['default_mode'] ?? '' ), 'pickup' ); ?>><?php esc_html_e( 'Pickup & Location', 'xciv-courier-core' ); ?></option>
						</select>
					</p>
					<p>
						<label for="xciv-default-hub"><?php esc_html_e( 'Default pickup hub', 'xciv-courier-core' ); ?></label><br>
						<select id="xciv-default-hub" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[fulfillment][default_hub]">
							<?php foreach ( (array) $settings['hubs'] as $hub ) : ?>
								<option value="<?php echo esc_attr( (string) $hub['id'] ); ?>" <?php selected( (string) ( $ff['default_hub'] ?? '' ), (string) $hub['id'] ); ?>>
									<?php echo esc_html( (string) ( $hub['label'] ?? $hub['id'] ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>
				</section>

				<section class="xciv-admin__card">
					<h2><?php esc_html_e( 'Hubs', 'xciv-courier-core' ); ?></h2>
					<?php foreach ( (array) $settings['hubs'] as $i => $hub ) : ?>
						<div class="xciv-admin__hub-row">
							<input type="hidden" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[hubs][<?php echo (int) $i; ?>][id]" value="<?php echo esc_attr( (string) $hub['id'] ); ?>">
							<label><?php esc_html_e( 'Label', 'xciv-courier-core' ); ?>
								<input type="text" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[hubs][<?php echo (int) $i; ?>][label]" value="<?php echo esc_attr( (string) $hub['label'] ); ?>">
							</label>
							<label><?php esc_html_e( 'ZIP', 'xciv-courier-core' ); ?>
								<input type="text" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[hubs][<?php echo (int) $i; ?>][zip]" value="<?php echo esc_attr( (string) $hub['zip'] ); ?>">
							</label>
							<label><?php esc_html_e( 'Lat', 'xciv-courier-core' ); ?>
								<input type="number" step="0.0001" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[hubs][<?php echo (int) $i; ?>][lat]" value="<?php echo esc_attr( (string) $hub['lat'] ); ?>">
							</label>
							<label><?php esc_html_e( 'Lng', 'xciv-courier-core' ); ?>
								<input type="number" step="0.0001" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[hubs][<?php echo (int) $i; ?>][lng]" value="<?php echo esc_attr( (string) $hub['lng'] ); ?>">
							</label>
							<label class="xciv-admin__check">
								<input type="checkbox" name="<?php echo esc_attr( XCIV_CORE_OPTION ); ?>[hubs][<?php echo (int) $i; ?>][pickup_enabled]" value="1" <?php checked( ! isset( $hub['pickup_enabled'] ) || ! empty( $hub['pickup_enabled'] ) ); ?>>
								<?php esc_html_e( 'Pickup enabled', 'xciv-courier-core' ); ?>
							</label>
						</div>
					<?php endforeach; ?>
				</section>

				<section class="xciv-admin__card">
					<h2><?php esc_html_e( 'Embed', 'xciv-courier-core' ); ?></h2>
					<p><?php esc_html_e( 'Add this shortcode to any page, booking template, or account panel:', 'xciv-courier-core' ); ?></p>
					<code>[xciv_lead_rider_map]</code>
					<p class="description"><?php esc_html_e( 'Optional: [xciv_lead_rider_map height="520px"]', 'xciv-courier-core' ); ?></p>
				</section>

				<?php submit_button( __( 'Save map settings', 'xciv-courier-core' ) ); ?>
			</form>
			<?php
		}
	);
}

/**
 * Hidden inputs that preserve lead rider / map / hubs / fulfillment when saving fare-only form.
 *
 * @param array<string, mixed> $settings Full settings.
 */
function xciv_core_fare_page_preserve_fields( array $settings ): void {
	$lr  = is_array( $settings['lead_rider'] ?? null ) ? $settings['lead_rider'] : array();
	$map = is_array( $settings['map'] ?? null ) ? $settings['map'] : array();
	$ff  = is_array( $settings['fulfillment'] ?? null ) ? $settings['fulfillment'] : array();

	echo '<input type="hidden" name="' . esc_attr( XCIV_CORE_OPTION ) . '[lead_rider][default_mode]" value="' . esc_attr( (string) ( $lr['default_mode'] ?? 'rideshare' ) ) . '">';
	foreach ( array( 'car', 'tricycle', 'rideshare' ) as $mode ) {
		if ( ! empty( $lr['modes'][ $mode ] ) ) {
			echo '<input type="hidden" name="' . esc_attr( XCIV_CORE_OPTION ) . '[lead_rider][modes][' . esc_attr( $mode ) . ']" value="1">';
		}
	}
	$preserve = array(
		'tricycle_max_kg',
		'tricycle_max_liters',
		'tricycle_max_miles',
		'rideshare_max_l',
		'rideshare_max_w',
		'rideshare_max_h',
		'rideshare_surge_min',
		'car_max_miles',
		'notes_tricycle',
		'notes_rideshare',
		'base_address',
		'base_lat',
		'base_lng',
		'base_public_label',
		'base_public_zip',
	);
	foreach ( $preserve as $key ) {
		echo '<input type="hidden" name="' . esc_attr( XCIV_CORE_OPTION ) . '[lead_rider][' . esc_attr( $key ) . ']" value="' . esc_attr( (string) ( $lr[ $key ] ?? '' ) ) . '">';
	}
	foreach ( array( 'tricycle_helmet', 'tricycle_rain_pause', 'rideshare_cabin_only', 'rideshare_no_drive' ) as $flag ) {
		if ( ! empty( $lr[ $flag ] ) ) {
			echo '<input type="hidden" name="' . esc_attr( XCIV_CORE_OPTION ) . '[lead_rider][' . esc_attr( $flag ) . ']" value="1">';
		}
	}

	foreach ( array( 'provider', 'mapbox_token', 'mapbox_style', 'center_lat', 'center_lng', 'zoom' ) as $key ) {
		echo '<input type="hidden" name="' . esc_attr( XCIV_CORE_OPTION ) . '[map][' . esc_attr( $key ) . ']" value="' . esc_attr( (string) ( $map[ $key ] ?? '' ) ) . '">';
	}
	foreach ( array( 'show_hubs', 'show_venues', 'show_radius' ) as $flag ) {
		if ( ! empty( $map[ $flag ] ) ) {
			echo '<input type="hidden" name="' . esc_attr( XCIV_CORE_OPTION ) . '[map][' . esc_attr( $flag ) . ']" value="1">';
		}
	}

	echo '<input type="hidden" name="' . esc_attr( XCIV_CORE_OPTION ) . '[fulfillment][default_mode]" value="' . esc_attr( (string) ( $ff['default_mode'] ?? 'delivery' ) ) . '">';
	echo '<input type="hidden" name="' . esc_attr( XCIV_CORE_OPTION ) . '[fulfillment][default_hub]" value="' . esc_attr( (string) ( $ff['default_hub'] ?? 'ucity' ) ) . '">';

	foreach ( (array) ( $settings['hubs'] ?? array() ) as $i => $hub ) {
		if ( ! is_array( $hub ) ) {
			continue;
		}
		foreach ( array( 'id', 'label', 'zip', 'lat', 'lng' ) as $key ) {
			echo '<input type="hidden" name="' . esc_attr( XCIV_CORE_OPTION ) . '[hubs][' . (int) $i . '][' . esc_attr( $key ) . ']" value="' . esc_attr( (string) ( $hub[ $key ] ?? '' ) ) . '">';
		}
		if ( ! isset( $hub['pickup_enabled'] ) || ! empty( $hub['pickup_enabled'] ) ) {
			echo '<input type="hidden" name="' . esc_attr( XCIV_CORE_OPTION ) . '[hubs][' . (int) $i . '][pickup_enabled]" value="1">';
		}
	}
}

/**
 * Delivery fare settings page.
 */
function xciv_core_render_fare_page(): void {
	xciv_core_admin_shell(
		__( 'Delivery fare', 'xciv-courier-core' ),
		'fare',
		static function (): void {
			$settings = xciv_core_settings();
			$fare     = function_exists( 'xciv_fare_settings' ) ? xciv_fare_settings() : array();
			$pickups  = function_exists( 'xciv_fare_fixed_pickups' ) ? xciv_fare_fixed_pickups() : array();
			$dropoffs = function_exists( 'xciv_fare_fixed_dropoffs' ) ? xciv_fare_fixed_dropoffs() : array();
			$geos     = is_array( $fare['geofences'] ?? null ) ? $fare['geofences'] : array();
			$tiers    = is_array( $fare['tiers'] ?? null ) ? $fare['tiers'] : array();
			$opt      = XCIV_CORE_OPTION;
			?>
			<form method="post" action="options.php" class="xciv-admin__form">
				<?php
				settings_fields( 'xciv_core' );
				xciv_core_fare_page_preserve_fields( $settings );
				?>

				<section class="xciv-admin__card">
					<h2><?php esc_html_e( 'Live distance', 'xciv-courier-core' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Uses Google Distance Matrix when a key is set; otherwise haversine from hub → venue. Enable Distance Matrix API on the key.', 'xciv-courier-core' ); ?></p>
					<label class="xciv-admin__check">
						<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[fare][prefer_live]" value="1" <?php checked( ! empty( $fare['prefer_live'] ) ); ?>>
						<?php esc_html_e( 'Prefer live Google road miles / duration', 'xciv-courier-core' ); ?>
					</label>
					<label class="xciv-admin__field">
						<?php esc_html_e( 'Google Maps API key (server)', 'xciv-courier-core' ); ?>
						<input type="text" class="large-text" name="<?php echo esc_attr( $opt ); ?>[fare][google_maps_key]" value="<?php echo esc_attr( (string) ( $fare['google_maps_key'] ?? '' ) ); ?>" autocomplete="off" placeholder="AIza…">
					</label>
					<p class="description"><?php esc_html_e( 'Or define XCIV_GOOGLE_MAPS_KEY in wp-config.php (wins over this field).', 'xciv-courier-core' ); ?></p>
				</section>

				<section class="xciv-admin__card">
					<h2><?php esc_html_e( 'Pricing', 'xciv-courier-core' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Free within hub radius; beyond that: base + per-mile (or tiers) + per-minute, floored at min fee.', 'xciv-courier-core' ); ?></p>
					<div class="xciv-admin__fields">
						<label class="xciv-admin__field">
							<?php esc_html_e( 'Base fare ($)', 'xciv-courier-core' ); ?>
							<input type="number" step="0.01" min="0" name="<?php echo esc_attr( $opt ); ?>[fare][base]" value="<?php echo esc_attr( (string) ( $fare['base'] ?? 5 ) ); ?>">
						</label>
						<label class="xciv-admin__field">
							<?php esc_html_e( 'Per mile ($)', 'xciv-courier-core' ); ?>
							<input type="number" step="0.01" min="0" name="<?php echo esc_attr( $opt ); ?>[fare][per_mile]" value="<?php echo esc_attr( (string) ( $fare['per_mile'] ?? 1.5 ) ); ?>">
						</label>
						<label class="xciv-admin__field">
							<?php esc_html_e( 'Per minute ($)', 'xciv-courier-core' ); ?>
							<input type="number" step="0.01" min="0" name="<?php echo esc_attr( $opt ); ?>[fare][per_minute]" value="<?php echo esc_attr( (string) ( $fare['per_minute'] ?? 0 ) ); ?>">
						</label>
						<label class="xciv-admin__field">
							<?php esc_html_e( 'Min paid fee ($)', 'xciv-courier-core' ); ?>
							<input type="number" step="0.01" min="0" name="<?php echo esc_attr( $opt ); ?>[fare][min_fee]" value="<?php echo esc_attr( (string) ( $fare['min_fee'] ?? 8 ) ); ?>">
						</label>
					</div>
					<div class="xciv-admin__fields xciv-admin__fields--2">
						<label class="xciv-admin__field">
							<?php esc_html_e( 'Free radius (mi)', 'xciv-courier-core' ); ?>
							<input type="number" step="0.1" min="0" name="<?php echo esc_attr( $opt ); ?>[fare][free_radius_miles]" value="<?php echo esc_attr( (string) ( $fare['free_radius_miles'] ?? 10 ) ); ?>">
						</label>
						<label class="xciv-admin__field">
							<?php esc_html_e( 'Max service radius (mi)', 'xciv-courier-core' ); ?>
							<input type="number" step="0.1" min="1" name="<?php echo esc_attr( $opt ); ?>[fare][max_radius_miles]" value="<?php echo esc_attr( (string) ( $fare['max_radius_miles'] ?? 18 ) ); ?>">
						</label>
					</div>
					<label class="xciv-admin__check">
						<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[fare][use_tiers]" value="1" <?php checked( ! empty( $fare['use_tiers'] ) ); ?>>
						<?php esc_html_e( 'Use tiered per-mile rates (billable miles beyond free radius)', 'xciv-courier-core' ); ?>
					</label>
					<div class="xciv-admin__tiers">
						<?php foreach ( $tiers as $i => $tier ) : ?>
							<div class="xciv-admin__tier-row">
								<label class="xciv-admin__field">
									<?php esc_html_e( 'From mi', 'xciv-courier-core' ); ?>
									<input type="number" step="0.1" min="0" name="<?php echo esc_attr( $opt ); ?>[fare][tiers][<?php echo (int) $i; ?>][from]" value="<?php echo esc_attr( (string) ( $tier['from'] ?? 0 ) ); ?>">
								</label>
								<label class="xciv-admin__field">
									<?php esc_html_e( 'To mi (0 = ∞)', 'xciv-courier-core' ); ?>
									<input type="number" step="0.1" min="0" name="<?php echo esc_attr( $opt ); ?>[fare][tiers][<?php echo (int) $i; ?>][to]" value="<?php echo esc_attr( (string) ( $tier['to'] ?? 0 ) ); ?>">
								</label>
								<label class="xciv-admin__field">
									<?php esc_html_e( '$ / mi', 'xciv-courier-core' ); ?>
									<input type="number" step="0.01" min="0" name="<?php echo esc_attr( $opt ); ?>[fare][tiers][<?php echo (int) $i; ?>][per_mile]" value="<?php echo esc_attr( (string) ( $tier['per_mile'] ?? 0 ) ); ?>">
								</label>
							</div>
						<?php endforeach; ?>
					</div>
				</section>

				<section class="xciv-admin__card">
					<h2><?php esc_html_e( 'Geofence rules', 'xciv-courier-core' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Free-radius rule uses the free miles above. Extra circle zones can set a fixed fare, surcharge, or multiplier (e.g. anywhere → airport).', 'xciv-courier-core' ); ?></p>
					<div class="xciv-admin__geofences">
					<?php foreach ( $geos as $i => $rule ) : ?>
						<?php
						$mode = (string) ( $rule['mode'] ?? 'surcharge' );
						?>
						<div class="xciv-admin__geofence-row">
							<input type="hidden" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $i; ?>][id]" value="<?php echo esc_attr( (string) ( $rule['id'] ?? '' ) ); ?>">
							<label class="xciv-admin__field">
								<?php esc_html_e( 'Label', 'xciv-courier-core' ); ?>
								<input type="text" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $i; ?>][label]" value="<?php echo esc_attr( (string) ( $rule['label'] ?? '' ) ); ?>">
							</label>
							<label class="xciv-admin__field">
								<?php esc_html_e( 'Mode', 'xciv-courier-core' ); ?>
								<select name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $i; ?>][mode]">
									<option value="free_radius" <?php selected( $mode, 'free_radius' ); ?>><?php esc_html_e( 'Free hub radius', 'xciv-courier-core' ); ?></option>
									<option value="fixed" <?php selected( $mode, 'fixed' ); ?>><?php esc_html_e( 'Fixed fare', 'xciv-courier-core' ); ?></option>
									<option value="surcharge" <?php selected( $mode, 'surcharge' ); ?>><?php esc_html_e( 'Surcharge (+$)', 'xciv-courier-core' ); ?></option>
									<option value="multiplier" <?php selected( $mode, 'multiplier' ); ?>><?php esc_html_e( 'Multiplier (×)', 'xciv-courier-core' ); ?></option>
								</select>
							</label>
							<?php if ( $mode !== 'free_radius' ) : ?>
								<label class="xciv-admin__field">
									<?php esc_html_e( 'Amount', 'xciv-courier-core' ); ?>
									<input type="number" step="0.01" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $i; ?>][amount]" value="<?php echo esc_attr( (string) ( $rule['amount'] ?? 0 ) ); ?>">
								</label>
								<label class="xciv-admin__field">
									<?php esc_html_e( 'Direction', 'xciv-courier-core' ); ?>
									<select name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $i; ?>][direction]">
										<option value="anywhere_to_zone" <?php selected( (string) ( $rule['direction'] ?? '' ), 'anywhere_to_zone' ); ?>><?php esc_html_e( 'Anywhere → zone', 'xciv-courier-core' ); ?></option>
										<option value="zone_to_anywhere" <?php selected( (string) ( $rule['direction'] ?? '' ), 'zone_to_anywhere' ); ?>><?php esc_html_e( 'Zone → anywhere', 'xciv-courier-core' ); ?></option>
										<option value="both" <?php selected( (string) ( $rule['direction'] ?? '' ), 'both' ); ?>><?php esc_html_e( 'Either end in zone', 'xciv-courier-core' ); ?></option>
									</select>
								</label>
								<input type="hidden" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $i; ?>][shape]" value="circle">
								<label class="xciv-admin__field">
									<?php esc_html_e( 'Center lat', 'xciv-courier-core' ); ?>
									<input type="number" step="0.0001" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $i; ?>][center_lat]" value="<?php echo esc_attr( (string) ( $rule['center_lat'] ?? '' ) ); ?>">
								</label>
								<label class="xciv-admin__field">
									<?php esc_html_e( 'Center lng', 'xciv-courier-core' ); ?>
									<input type="number" step="0.0001" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $i; ?>][center_lng]" value="<?php echo esc_attr( (string) ( $rule['center_lng'] ?? '' ) ); ?>">
								</label>
								<label class="xciv-admin__field">
									<?php esc_html_e( 'Radius mi', 'xciv-courier-core' ); ?>
									<input type="number" step="0.1" min="0.1" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $i; ?>][radius_miles]" value="<?php echo esc_attr( (string) ( $rule['radius_miles'] ?? 3 ) ); ?>">
								</label>
							<?php endif; ?>
							<label class="xciv-admin__check">
								<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $i; ?>][enabled]" value="1" <?php checked( ! empty( $rule['enabled'] ) || $mode === 'free_radius' ); ?>>
								<?php esc_html_e( 'Enabled', 'xciv-courier-core' ); ?>
							</label>
						</div>
					<?php endforeach; ?>

					<?php
					// Empty slot to add one new circle zone.
					$n = count( $geos );
					?>
					<div class="xciv-admin__geofence-row xciv-admin__geofence-row--add">
						<strong><?php esc_html_e( 'Add zone', 'xciv-courier-core' ); ?></strong>
						<input type="hidden" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $n; ?>][id]" value="">
						<label class="xciv-admin__field">
							<?php esc_html_e( 'Label', 'xciv-courier-core' ); ?>
							<input type="text" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $n; ?>][label]" value="" placeholder="CLT Airport">
						</label>
						<label class="xciv-admin__field">
							<?php esc_html_e( 'Mode', 'xciv-courier-core' ); ?>
							<select name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $n; ?>][mode]">
								<option value="surcharge"><?php esc_html_e( 'Surcharge (+$)', 'xciv-courier-core' ); ?></option>
								<option value="fixed"><?php esc_html_e( 'Fixed fare', 'xciv-courier-core' ); ?></option>
								<option value="multiplier"><?php esc_html_e( 'Multiplier (×)', 'xciv-courier-core' ); ?></option>
							</select>
						</label>
						<label class="xciv-admin__field">
							<?php esc_html_e( 'Amount', 'xciv-courier-core' ); ?>
							<input type="number" step="0.01" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $n; ?>][amount]" value="">
						</label>
						<input type="hidden" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $n; ?>][direction]" value="anywhere_to_zone">
						<input type="hidden" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $n; ?>][shape]" value="circle">
						<label class="xciv-admin__field">
							<?php esc_html_e( 'Center lat', 'xciv-courier-core' ); ?>
							<input type="number" step="0.0001" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $n; ?>][center_lat]" value="35.214">
						</label>
						<label class="xciv-admin__field">
							<?php esc_html_e( 'Center lng', 'xciv-courier-core' ); ?>
							<input type="number" step="0.0001" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $n; ?>][center_lng]" value="-80.9431">
						</label>
						<label class="xciv-admin__field">
							<?php esc_html_e( 'Radius mi', 'xciv-courier-core' ); ?>
							<input type="number" step="0.1" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $n; ?>][radius_miles]" value="3">
						</label>
						<label class="xciv-admin__check">
							<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[fare][geofences][<?php echo (int) $n; ?>][enabled]" value="1">
							<?php esc_html_e( 'Save this zone', 'xciv-courier-core' ); ?>
						</label>
					</div>
					</div>
				</section>

				<section class="xciv-admin__grid">
					<article class="xciv-admin__card">
						<h2><?php esc_html_e( 'Fixed pickups (hubs)', 'xciv-courier-core' ); ?></h2>
						<ul class="xciv-admin__hubs">
							<?php foreach ( $pickups as $hub ) : ?>
								<li>
									<strong><?php echo esc_html( (string) $hub['label'] ); ?></strong>
									<span><?php echo esc_html( (string) ( $hub['zip'] ?? '' ) ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
						<p class="description"><?php esc_html_e( 'Managed under Map → Hubs.', 'xciv-courier-core' ); ?></p>
					</article>
					<article class="xciv-admin__card">
						<h2><?php esc_html_e( 'Fixed drop-offs (venues)', 'xciv-courier-core' ); ?></h2>
						<p><strong><?php echo esc_html( (string) count( $dropoffs ) ); ?></strong> <?php esc_html_e( 'curated venues with coordinates are quoteable.', 'xciv-courier-core' ); ?></p>
						<p class="description"><?php esc_html_e( 'Venue catalog lives in the theme; fees are no longer hardcoded — quoted from hub → venue.', 'xciv-courier-core' ); ?></p>
					</article>
				</section>

				<?php submit_button( __( 'Save delivery fare', 'xciv-courier-core' ) ); ?>
			</form>
			<?php
		}
	);
}

/**
 * Full dispatch board.
 */
function xciv_core_render_dispatch_page(): void {
	xciv_core_admin_shell(
		__( 'Dispatch board', 'xciv-courier-core' ),
		'dispatch',
		static function (): void {
			$stages = function_exists( 'xciv_booking_status_stages' ) ? xciv_booking_status_stages() : array();
			?>
			<section class="xciv-admin__card xciv-admin__radar-card">
				<?php
				if ( function_exists( 'xciv_core_render_demand_radar' ) ) {
					echo xciv_core_render_demand_radar( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped in renderer.
						array(
							'height'    => '420px',
							'mode'      => 'owner',
							'show_rank' => '1',
							'window'    => '30d',
						)
					);
				}
				?>
			</section>
			<section class="xciv-admin__card xciv-admin__dispatch xciv-admin__dispatch--full" data-xciv-dispatch data-xciv-dispatch-full="1">
				<div class="xciv-admin__dispatch-head">
					<div>
						<h2><?php esc_html_e( 'Priority queue', 'xciv-courier-core' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Purple, then One, then open bookings — assign, advance status, ping GPS, and message the customer.', 'xciv-courier-core' ); ?></p>
					</div>
					<button type="button" class="button" data-xciv-dispatch-refresh><?php esc_html_e( 'Refresh', 'xciv-courier-core' ); ?></button>
				</div>
				<div data-xciv-dispatch-list class="xciv-dispatch-list">
					<p class="xciv-dispatch-empty"><?php esc_html_e( 'Loading…', 'xciv-courier-core' ); ?></p>
				</div>
				<dialog class="xciv-dispatch-dialog" data-xciv-dispatch-thread hidden>
					<form method="dialog" class="xciv-dispatch-thread">
						<header>
							<strong data-xciv-thread-title></strong>
							<button type="submit" class="button-link"><?php esc_html_e( 'Close', 'xciv-courier-core' ); ?></button>
						</header>
						<div data-xciv-thread-messages class="xciv-dispatch-thread__msgs"></div>
						<div class="xciv-dispatch-thread__compose">
							<textarea data-xciv-thread-input rows="2" placeholder="<?php esc_attr_e( 'Message customer…', 'xciv-courier-core' ); ?>"></textarea>
							<button type="button" class="button button-primary" data-xciv-thread-send><?php esc_html_e( 'Send', 'xciv-courier-core' ); ?></button>
						</div>
					</form>
				</dialog>
				<script type="application/json" data-xciv-dispatch-stages><?php echo wp_json_encode( $stages ); ?></script>
			</section>
			<?php
		}
	);
}

/**
 * Venues CRUD page.
 */
function xciv_core_render_venues_page(): void {
	xciv_core_admin_shell(
		__( 'Venues', 'xciv-courier-core' ),
		'venues',
		static function (): void {
			if ( function_exists( 'xciv_core_render_venues_page_body' ) ) {
				xciv_core_render_venues_page_body();
			}
		}
	);
}
