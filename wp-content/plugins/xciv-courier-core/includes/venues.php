<?php
/**
 * Venue catalog CRUD — overrides theme seed arrays via filter.
 *
 * @package XCIV_Courier_Core
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const XCIV_CORE_VENUES_OPTION = 'xciv_core_venues_catalog';

/**
 * Seed venues from theme helpers when available.
 *
 * @return array<int, array<string, mixed>>
 */
function xciv_core_venues_seed(): array {
	if ( function_exists( 'xciv_booking_busy_venues_seed' )
		&& function_exists( 'xciv_booking_shopping_venues_seed' )
		&& function_exists( 'xciv_booking_sneaker_venues_seed' )
	) {
		return array_merge(
			xciv_booking_busy_venues_seed(),
			xciv_booking_shopping_venues_seed(),
			xciv_booking_sneaker_venues_seed()
		);
	}
	return array();
}

/**
 * Stored venue catalog (null = use seed only).
 *
 * @return array<int, array<string, mixed>>|null
 */
function xciv_core_venues_stored(): ?array {
	$stored = get_option( XCIV_CORE_VENUES_OPTION, null );
	if ( ! is_array( $stored ) ) {
		return null;
	}
	return $stored;
}

/**
 * Effective venue list (stored override or seed).
 *
 * @return array<int, array<string, mixed>>
 */
function xciv_core_venues_all(): array {
	$stored = xciv_core_venues_stored();
	if ( is_array( $stored ) ) {
		return array_values( array_filter( $stored, 'is_array' ) );
	}
	return xciv_core_venues_seed();
}

/**
 * Persist venue list.
 *
 * @param array<int, array<string, mixed>> $venues Venues.
 */
function xciv_core_venues_save( array $venues ): void {
	$clean = array();
	foreach ( $venues as $venue ) {
		if ( ! is_array( $venue ) ) {
			continue;
		}
		$id = sanitize_key( (string) ( $venue['id'] ?? '' ) );
		if ( $id === '' ) {
			continue;
		}
		$clean[] = array(
			'id'           => $id,
			'name'         => sanitize_text_field( (string) ( $venue['name'] ?? '' ) ),
			'area'         => sanitize_text_field( (string) ( $venue['area'] ?? '' ) ),
			'address'      => sanitize_text_field( (string) ( $venue['address'] ?? '' ) ),
			'lat'          => (float) ( $venue['lat'] ?? 0 ),
			'lng'          => (float) ( $venue['lng'] ?? 0 ),
			'service'      => sanitize_key( (string) ( $venue['service'] ?? 'custom' ) ),
			'wait'         => sanitize_text_field( (string) ( $venue['wait'] ?? '' ) ),
			'note'         => sanitize_textarea_field( (string) ( $venue['note'] ?? '' ) ),
			'heat'         => sanitize_key( (string) ( $venue['heat'] ?? 'med' ) ),
			'kind'         => sanitize_key( (string) ( $venue['kind'] ?? '' ) ),
			'accent'       => sanitize_text_field( (string) ( $venue['accent'] ?? '' ) ),
			'miles'        => (float) ( $venue['miles'] ?? 0 ),
			'travel_mins'  => (int) ( $venue['travel_mins'] ?? 0 ),
			'delivery_fee' => (float) ( $venue['delivery_fee'] ?? 0 ),
			'near'         => ! empty( $venue['near'] ),
			'enabled'      => ! isset( $venue['enabled'] ) || ! empty( $venue['enabled'] ),
		);
	}
	update_option( XCIV_CORE_VENUES_OPTION, $clean, false );
}

/**
 * Filter theme venue catalog.
 *
 * @param array<int, array<string, mixed>> $venues Venues.
 * @return array<int, array<string, mixed>>
 */
function xciv_core_filter_all_venues( array $venues ): array {
	$stored = xciv_core_venues_stored();
	if ( ! is_array( $stored ) ) {
		return $venues;
	}
	$out = array();
	foreach ( $stored as $venue ) {
		if ( ! is_array( $venue ) ) {
			continue;
		}
		if ( isset( $venue['enabled'] ) && empty( $venue['enabled'] ) ) {
			continue;
		}
		$out[] = $venue;
	}
	return $out;
}

/**
 * Boot venues filter after theme loads.
 */
function xciv_core_venues_boot(): void {
	add_filter( 'xciv_booking_all_venues', 'xciv_core_filter_all_venues', 10 );
}
add_action( 'init', 'xciv_core_venues_boot', 20 );

/**
 * Handle venue CRUD form posts.
 */
function xciv_core_venues_handle_admin_post(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $page !== 'xciv-courier-venues' && empty( $_POST['xciv_venues_nonce'] ) ) {
		return;
	}
	if ( empty( $_POST['xciv_venues_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['xciv_venues_nonce'] ) ), 'xciv_venues_save' ) ) {
		return;
	}

	$action = sanitize_key( (string) ( $_POST['xciv_venues_action'] ?? 'save' ) );

	if ( $action === 'reset' ) {
		delete_option( XCIV_CORE_VENUES_OPTION );
		add_settings_error( 'xciv_venues', 'reset', __( 'Venue catalog reset to theme defaults.', 'xciv-courier-core' ), 'updated' );
		return;
	}

	if ( $action === 'seed' ) {
		xciv_core_venues_save( xciv_core_venues_seed() );
		add_settings_error( 'xciv_venues', 'seed', __( 'Seeded editable catalog from theme venues.', 'xciv-courier-core' ), 'updated' );
		return;
	}

	$raw = isset( $_POST['venues'] ) && is_array( $_POST['venues'] ) ? wp_unslash( $_POST['venues'] ) : array();
	$rows = array();
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$rows[] = $row;
	}

	// New venue row.
	if ( ! empty( $_POST['new_venue']['id'] ) && is_array( $_POST['new_venue'] ) ) {
		$new = wp_unslash( $_POST['new_venue'] );
		if ( is_array( $new ) && sanitize_key( (string) ( $new['id'] ?? '' ) ) !== '' ) {
			$new['enabled'] = 1;
			$rows[]         = $new;
		}
	}

	xciv_core_venues_save( $rows );
	add_settings_error( 'xciv_venues', 'saved', __( 'Venues saved.', 'xciv-courier-core' ), 'updated' );
}
add_action( 'admin_init', 'xciv_core_venues_handle_admin_post' );

/**
 * Render venues admin page body.
 */
function xciv_core_render_venues_page_body(): void {
	settings_errors( 'xciv_venues' );
	$venues = xciv_core_venues_all();
	$stored = xciv_core_venues_stored();
	?>
	<p>
		<?php
		echo $stored === null
			? esc_html__( 'Showing theme seed venues (read-through). Click “Seed editable copy” to manage them here.', 'xciv-courier-core' )
			: esc_html__( 'Editing the stored venue catalog. Disabled rows stay hidden on the front end.', 'xciv-courier-core' );
		?>
	</p>
	<form method="post" class="xciv-admin__form">
		<?php wp_nonce_field( 'xciv_venues_save', 'xciv_venues_nonce' ); ?>
		<table class="widefat striped xciv-venues-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'On', 'xciv-courier-core' ); ?></th>
					<th><?php esc_html_e( 'ID', 'xciv-courier-core' ); ?></th>
					<th><?php esc_html_e( 'Name', 'xciv-courier-core' ); ?></th>
					<th><?php esc_html_e( 'Area', 'xciv-courier-core' ); ?></th>
					<th><?php esc_html_e( 'Service', 'xciv-courier-core' ); ?></th>
					<th><?php esc_html_e( 'Miles', 'xciv-courier-core' ); ?></th>
					<th><?php esc_html_e( 'Mins', 'xciv-courier-core' ); ?></th>
					<th><?php esc_html_e( 'Fee', 'xciv-courier-core' ); ?></th>
					<th><?php esc_html_e( 'Lat', 'xciv-courier-core' ); ?></th>
					<th><?php esc_html_e( 'Lng', 'xciv-courier-core' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $venues as $i => $venue ) : ?>
					<tr>
						<td>
							<input type="checkbox" name="venues[<?php echo esc_attr( (string) $i ); ?>][enabled]" value="1" <?php checked( ! isset( $venue['enabled'] ) || ! empty( $venue['enabled'] ) ); ?>>
							<input type="hidden" name="venues[<?php echo esc_attr( (string) $i ); ?>][id]" value="<?php echo esc_attr( (string) ( $venue['id'] ?? '' ) ); ?>">
							<input type="hidden" name="venues[<?php echo esc_attr( (string) $i ); ?>][address]" value="<?php echo esc_attr( (string) ( $venue['address'] ?? '' ) ); ?>">
							<input type="hidden" name="venues[<?php echo esc_attr( (string) $i ); ?>][wait]" value="<?php echo esc_attr( (string) ( $venue['wait'] ?? '' ) ); ?>">
							<input type="hidden" name="venues[<?php echo esc_attr( (string) $i ); ?>][note]" value="<?php echo esc_attr( (string) ( $venue['note'] ?? '' ) ); ?>">
							<input type="hidden" name="venues[<?php echo esc_attr( (string) $i ); ?>][heat]" value="<?php echo esc_attr( (string) ( $venue['heat'] ?? '' ) ); ?>">
							<input type="hidden" name="venues[<?php echo esc_attr( (string) $i ); ?>][kind]" value="<?php echo esc_attr( (string) ( $venue['kind'] ?? '' ) ); ?>">
							<input type="hidden" name="venues[<?php echo esc_attr( (string) $i ); ?>][accent]" value="<?php echo esc_attr( (string) ( $venue['accent'] ?? '' ) ); ?>">
						</td>
						<td><code><?php echo esc_html( (string) ( $venue['id'] ?? '' ) ); ?></code></td>
						<td><input type="text" class="regular-text" name="venues[<?php echo esc_attr( (string) $i ); ?>][name]" value="<?php echo esc_attr( (string) ( $venue['name'] ?? '' ) ); ?>"></td>
						<td><input type="text" name="venues[<?php echo esc_attr( (string) $i ); ?>][area]" value="<?php echo esc_attr( (string) ( $venue['area'] ?? '' ) ); ?>"></td>
						<td><input type="text" name="venues[<?php echo esc_attr( (string) $i ); ?>][service]" value="<?php echo esc_attr( (string) ( $venue['service'] ?? '' ) ); ?>"></td>
						<td><input type="number" step="0.1" name="venues[<?php echo esc_attr( (string) $i ); ?>][miles]" value="<?php echo esc_attr( (string) ( $venue['miles'] ?? 0 ) ); ?>" style="width:5rem"></td>
						<td><input type="number" name="venues[<?php echo esc_attr( (string) $i ); ?>][travel_mins]" value="<?php echo esc_attr( (string) ( $venue['travel_mins'] ?? 0 ) ); ?>" style="width:4rem"></td>
						<td><input type="number" step="0.01" name="venues[<?php echo esc_attr( (string) $i ); ?>][delivery_fee]" value="<?php echo esc_attr( (string) ( $venue['delivery_fee'] ?? 0 ) ); ?>" style="width:5rem"></td>
						<td><input type="text" name="venues[<?php echo esc_attr( (string) $i ); ?>][lat]" value="<?php echo esc_attr( (string) ( $venue['lat'] ?? '' ) ); ?>" style="width:6rem"></td>
						<td><input type="text" name="venues[<?php echo esc_attr( (string) $i ); ?>][lng]" value="<?php echo esc_attr( (string) ( $venue['lng'] ?? '' ) ); ?>" style="width:6rem"></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Add venue', 'xciv-courier-core' ); ?></h2>
		<p class="xciv-admin__row">
			<input type="text" name="new_venue[id]" placeholder="id-slug" >
			<input type="text" name="new_venue[name]" placeholder="<?php esc_attr_e( 'Name', 'xciv-courier-core' ); ?>">
			<input type="text" name="new_venue[area]" placeholder="<?php esc_attr_e( 'Area', 'xciv-courier-core' ); ?>">
			<input type="text" name="new_venue[service]" placeholder="personal_shop" value="custom">
			<input type="text" name="new_venue[address]" placeholder="<?php esc_attr_e( 'Address', 'xciv-courier-core' ); ?>">
			<input type="text" name="new_venue[lat]" placeholder="lat">
			<input type="text" name="new_venue[lng]" placeholder="lng">
		</p>

		<p class="xciv-venues-actions">
			<button type="submit" class="button button-primary" name="xciv_venues_action" value="save"><?php esc_html_e( 'Save venues', 'xciv-courier-core' ); ?></button>
			<button type="submit" class="button" name="xciv_venues_action" value="seed"><?php esc_html_e( 'Seed editable copy', 'xciv-courier-core' ); ?></button>
			<button type="submit" class="button" name="xciv_venues_action" value="reset" onclick="return confirm('Reset to theme defaults?');"><?php esc_html_e( 'Reset to defaults', 'xciv-courier-core' ); ?></button>
		</p>
	</form>
	<?php
}
