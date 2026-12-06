<?php
/**
 * Ensure WooCommerce Payments is enabled for live card checkout.
 *
 * @package XCIV_Courier_Core
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One-time: turn on WooPayments in live mode (not test) and prefer it at checkout.
 */
function xciv_core_ensure_live_woopayments(): void {
	if ( get_option( 'xciv_core_woopayments_live_v1' ) === '1' ) {
		return;
	}

	// Only run when the gateway plugin is active.
	$active = (array) get_option( 'active_plugins', array() );
	if ( ! in_array( 'woocommerce-payments/woocommerce-payments.php', $active, true )
		&& ! defined( 'WCPAY_PLUGIN_FILE' )
	) {
		return;
	}

	$option_key = 'woocommerce_woocommerce_payments_settings';
	$settings   = get_option( $option_key, array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}

	$settings['enabled']   = 'yes';
	$settings['test_mode'] = 'no';

	if ( empty( $settings['upe_enabled_payment_method_ids'] ) || ! is_array( $settings['upe_enabled_payment_method_ids'] ) ) {
		$settings['upe_enabled_payment_method_ids'] = array( 'card' );
	} elseif ( ! in_array( 'card', $settings['upe_enabled_payment_method_ids'], true ) ) {
		$settings['upe_enabled_payment_method_ids'][] = 'card';
	}

	update_option( $option_key, $settings, false );

	// Exit WooPayments test onboarding so live charges are allowed.
	update_option( 'wcpay_onboarding_test_mode', 'no', false );

	// Prefer WooPayments ahead of offline COD so tickets take cards first.
	$order = get_option( 'woocommerce_gateway_order', array() );
	if ( ! is_array( $order ) ) {
		$order = array();
	}
	$order['woocommerce_payments'] = 0;
	if ( isset( $order['cod'] ) ) {
		$order['cod'] = max( 5, (int) $order['cod'] );
	}
	update_option( 'woocommerce_gateway_order', $order, false );

	// Flip XCIV Stripe memberships to live when live keys already exist.
	if ( defined( 'XCIV_STRIPE_OPTION' ) ) {
		$stripe = get_option( XCIV_STRIPE_OPTION, array() );
		if ( is_array( $stripe ) ) {
			$has_live = ( ! empty( $stripe['secret_key'] ) && ! empty( $stripe['publishable'] ) )
				|| ( defined( 'XCIV_STRIPE_SECRET_KEY' ) && XCIV_STRIPE_SECRET_KEY );
			if ( $has_live ) {
				$stripe['mode']    = 'live';
				$stripe['enabled'] = 'yes';
				update_option( XCIV_STRIPE_OPTION, $stripe, false );
			}
		}
	}

	update_option( 'xciv_core_woopayments_live_v1', '1', false );
}
add_action( 'init', 'xciv_core_ensure_live_woopayments', 30 );

/**
 * Soft-redirect the leftover QuickCab "Book a Ride" page to the booking modal.
 */
function xciv_core_redirect_legacy_book_a_ride(): void {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	if ( ! is_page( 'book-a-ride' ) ) {
		return;
	}
	wp_safe_redirect( home_url( '/?xciv_service=hold_spot#book' ), 301 );
	exit;
}
add_action( 'template_redirect', 'xciv_core_redirect_legacy_book_a_ride', 5 );
