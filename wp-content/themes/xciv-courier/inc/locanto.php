<?php
/**
 * Locanto classified attribution (no Locanto conversion pixel exists).
 *
 * Footer deep-link to the Charlotte line-sitting ad + inbound UTM/referrer capture.
 *
 * @package XCIV_Courier
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Live Locanto ad for Professional Line Sitting (Charlotte). */
const XCIV_LOCANTO_AD_ID  = '9863214891';
const XCIV_LOCANTO_AD_URL = 'https://www.locanto.com/charlotte/ID_9863214891/Professional-Line-Sitting-Made-Right-Here-In-Charlotte.html';

const XCIV_ACQ_COOKIE     = 'xciv_acq';
const XCIV_ACQ_TTL_DAYS   = 30;

/**
 * Public Locanto ad URL with outbound UTMs.
 */
function xciv_locanto_ad_url(): string {
	return add_query_arg(
		array(
			'utm_source'   => 'xciv_site',
			'utm_medium'   => 'footer',
			'utm_campaign' => 'locanto_charlotte',
		),
		XCIV_LOCANTO_AD_URL
	);
}

/**
 * Suggested inbound booking URL for the Locanto ad body / Premium website field.
 */
function xciv_locanto_inbound_booking_url(): string {
	$base = home_url( '/' );
	if ( function_exists( 'wc_get_page_permalink' ) ) {
		// Prefer front page; booking opens via modal sitewide.
		$front_id = (int) get_option( 'page_on_front' );
		if ( get_option( 'show_on_front' ) === 'page' && $front_id > 0 ) {
			$permalink = get_permalink( $front_id );
			if ( is_string( $permalink ) && $permalink !== '' ) {
				$base = $permalink;
			}
		}
	}

	return add_query_arg(
		array(
			'utm_source'   => 'locanto',
			'utm_medium'   => 'classified',
			'utm_campaign' => 'charlotte_line_sitting',
			'utm_content'  => XCIV_LOCANTO_AD_ID,
		),
		$base
	);
}

/**
 * @return array{source:string,ad_id:string,campaign:string,medium:string}|null
 */
function xciv_acq_from_request(): ?array {
	$source   = sanitize_key( wp_unslash( (string) ( $_GET['utm_source'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$medium   = sanitize_key( wp_unslash( (string) ( $_GET['utm_medium'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$campaign = sanitize_title( wp_unslash( (string) ( $_GET['utm_campaign'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$content  = sanitize_text_field( wp_unslash( (string) ( $_GET['utm_content'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( $source === 'locanto' ) {
		return array(
			'source'   => 'locanto',
			'ad_id'    => $content !== '' ? $content : XCIV_LOCANTO_AD_ID,
			'campaign' => $campaign !== '' ? $campaign : 'charlotte_line_sitting',
			'medium'   => $medium !== '' ? $medium : 'classified',
		);
	}

	$ref = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) : '';
	if ( $ref === '' ) {
		return null;
	}
	$host = wp_parse_url( $ref, PHP_URL_HOST );
	if ( ! is_string( $host ) || $host === '' ) {
		return null;
	}
	$host = strtolower( $host );
	if ( str_contains( $host, 'locanto.' ) ) {
		return array(
			'source'   => 'locanto',
			'ad_id'    => XCIV_LOCANTO_AD_ID,
			'campaign' => 'charlotte_line_sitting',
			'medium'   => 'referrer',
		);
	}

	return null;
}

/**
 * @return array{source:string,ad_id:string,campaign:string,medium:string}|null
 */
function xciv_acq_decode( string $raw ): ?array {
	$raw = trim( $raw );
	if ( $raw === '' ) {
		return null;
	}
	$decoded = json_decode( $raw, true );
	if ( ! is_array( $decoded ) ) {
		return null;
	}
	$source = sanitize_key( (string) ( $decoded['source'] ?? '' ) );
	if ( $source === '' ) {
		return null;
	}
	return array(
		'source'   => $source,
		'ad_id'    => sanitize_text_field( (string) ( $decoded['ad_id'] ?? XCIV_LOCANTO_AD_ID ) ),
		'campaign' => sanitize_title( (string) ( $decoded['campaign'] ?? '' ) ),
		'medium'   => sanitize_key( (string) ( $decoded['medium'] ?? '' ) ),
	);
}

/**
 * Persist acquisition attribution (cookie + Woo session when available).
 *
 * @param array{source:string,ad_id:string,campaign:string,medium:string} $acq
 */
function xciv_acq_store( array $acq ): void {
	$payload = wp_json_encode( $acq );
	if ( ! is_string( $payload ) || $payload === '' ) {
		return;
	}

	$expire = time() + ( XCIV_ACQ_TTL_DAYS * DAY_IN_SECONDS );
	if ( ! headers_sent() ) {
		setcookie(
			XCIV_ACQ_COOKIE,
			$payload,
			array(
				'expires'  => $expire,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
	$_COOKIE[ XCIV_ACQ_COOKIE ] = $payload;

	if ( function_exists( 'WC' ) && WC()->session ) {
		WC()->session->set( 'xciv_acq', $acq );
	}
}

/**
 * @return array{source:string,ad_id:string,campaign:string,medium:string}|null
 */
function xciv_acq_get(): ?array {
	if ( function_exists( 'WC' ) && WC()->session ) {
		$sess = WC()->session->get( 'xciv_acq' );
		if ( is_array( $sess ) && ! empty( $sess['source'] ) ) {
			return array(
				'source'   => sanitize_key( (string) $sess['source'] ),
				'ad_id'    => sanitize_text_field( (string) ( $sess['ad_id'] ?? XCIV_LOCANTO_AD_ID ) ),
				'campaign' => sanitize_title( (string) ( $sess['campaign'] ?? '' ) ),
				'medium'   => sanitize_key( (string) ( $sess['medium'] ?? '' ) ),
			);
		}
	}

	$cookie = isset( $_COOKIE[ XCIV_ACQ_COOKIE ] ) ? (string) wp_unslash( $_COOKIE[ XCIV_ACQ_COOKIE ] ) : '';
	return xciv_acq_decode( $cookie );
}

/**
 * Capture Locanto UTMs / referrer early on the front end.
 */
function xciv_acq_capture_request(): void {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}
	$from_req = xciv_acq_from_request();
	if ( $from_req ) {
		xciv_acq_store( $from_req );
	}
}
add_action( 'init', 'xciv_acq_capture_request', 5 );

/**
 * Whether the Locanto footer shortcode already rendered this request.
 */
function xciv_locanto_link_rendered( ?bool $set = null ): bool {
	static $rendered = false;
	if ( $set !== null ) {
		$rendered = $set;
	}
	return $rendered;
}

/**
 * Shortcode: compact Locanto listing link for footer / chrome.
 */
function xciv_locanto_footer_shortcode(): string {
	xciv_locanto_link_rendered( true );
	$url   = esc_url( xciv_locanto_ad_url() );
	$label = esc_html__( 'Listed on Locanto', 'xciv-courier' );
	$title = esc_attr__( 'Professional Line Sitting — Charlotte on Locanto', 'xciv-courier' );

	$html = sprintf(
		'<p class="xciv-locanto-link has-muted-color has-text-color has-small-font-size"><a href="%s" target="_blank" rel="noopener noreferrer" title="%s">%s</a></p>',
		$url,
		$title,
		$label
	);

	return function_exists( 'xciv_compact_chrome_html' ) ? xciv_compact_chrome_html( $html ) : $html;
}
add_shortcode( 'xciv_locanto_link', 'xciv_locanto_footer_shortcode' );

/**
 * Append Locanto link when the footer shortcode was not present in the template.
 */
function xciv_locanto_footer_fallback(): void {
	if ( is_admin() || xciv_locanto_link_rendered() ) {
		return;
	}
	echo xciv_locanto_footer_shortcode(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in shortcode.
}
add_action( 'wp_footer', 'xciv_locanto_footer_fallback', 20 );

/**
 * Attach acquisition meta to booking orders at checkout.
 *
 * @param mixed $order Order.
 */
function xciv_acq_checkout_order_meta( $order ): void {
	if ( ! $order instanceof WC_Order ) {
		return;
	}
	$acq = xciv_acq_get();
	if ( ! $acq ) {
		return;
	}
	$order->update_meta_data( '_xciv_acq_source', $acq['source'] );
	$order->update_meta_data( '_xciv_acq_ad_id', $acq['ad_id'] );
	if ( $acq['campaign'] !== '' ) {
		$order->update_meta_data( '_xciv_acq_campaign', $acq['campaign'] );
	}
	if ( $acq['medium'] !== '' ) {
		$order->update_meta_data( '_xciv_acq_medium', $acq['medium'] );
	}
}
add_action( 'woocommerce_checkout_create_order', 'xciv_acq_checkout_order_meta', 25 );

/**
 * Show acquisition source on admin order screen.
 *
 * @param mixed $order Order.
 */
function xciv_acq_admin_order_display( $order ): void {
	if ( ! $order instanceof WC_Order ) {
		return;
	}
	$source = (string) $order->get_meta( '_xciv_acq_source', true );
	if ( $source === '' ) {
		return;
	}
	$ad_id    = (string) $order->get_meta( '_xciv_acq_ad_id', true );
	$campaign = (string) $order->get_meta( '_xciv_acq_campaign', true );
	echo '<p><strong>' . esc_html__( 'Acquisition', 'xciv-courier' ) . ':</strong> ';
	echo esc_html( $source );
	if ( $ad_id !== '' ) {
		echo ' · ' . esc_html( sprintf( /* translators: %s: ad id */ __( 'Ad %s', 'xciv-courier' ), $ad_id ) );
	}
	if ( $campaign !== '' ) {
		echo ' · ' . esc_html( $campaign );
	}
	echo '</p>';
}
add_action( 'woocommerce_admin_order_data_after_billing_address', 'xciv_acq_admin_order_display', 15 );
