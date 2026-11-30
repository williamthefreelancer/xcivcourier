<?php
/**
 * Consume signed SSO handoff tokens from the SNF Club Circuit portal.
 *
 * Shared secret: prefer SNFCC_XCIV_SSO_SECRET in wp-config, else AUTH_KEY.
 *
 * @package XCIV_Courier
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const XCIV_COURIER_SSO_AUDIENCE     = 'xcivcourier';
const XCIV_COURIER_SSO_REWRITE_VER  = '1.0.0';
const XCIV_COURIER_SSO_NONCE_OPTION = 'xciv_courier_sso_used_nonces';
const XCIV_COURIER_SSO_SOURCE_META  = '_xciv_sso_source';
const XCIV_COURIER_SSO_SUB_META     = '_xciv_sso_external_sub';

/**
 * Register /sso/consume/ rewrite.
 */
function xciv_courier_sso_register_rewrite(): void {
	add_rewrite_rule( '^sso/consume/?$', 'index.php?xciv_courier_sso_consume=1', 'top' );
}
add_action( 'init', 'xciv_courier_sso_register_rewrite' );

/**
 * Flush rewrites once after SSO endpoint registration.
 */
function xciv_courier_sso_maybe_flush_rewrites(): void {
	if ( get_option( 'xciv_courier_sso_rewrite_flushed' ) === XCIV_COURIER_SSO_REWRITE_VER ) {
		return;
	}
	flush_rewrite_rules( false );
	update_option( 'xciv_courier_sso_rewrite_flushed', XCIV_COURIER_SSO_REWRITE_VER, false );
}
add_action( 'init', 'xciv_courier_sso_maybe_flush_rewrites', 99 );

/**
 * @param array<int, string> $vars Query vars.
 * @return array<int, string>
 */
function xciv_courier_sso_query_vars( array $vars ): array {
	$vars[] = 'xciv_courier_sso_consume';
	return $vars;
}
add_filter( 'query_vars', 'xciv_courier_sso_query_vars' );

/**
 * Handle SSO consume requests.
 */
function xciv_courier_sso_maybe_consume(): void {
	$flag = get_query_var( 'xciv_courier_sso_consume' );
	$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
	$is_path = is_string( $path ) && (bool) preg_match( '#/sso/consume/?$#', $path );

	if ( ! $flag && ! $is_path ) {
		return;
	}

	$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$token = rawurldecode( $token );

	$result = xciv_courier_sso_consume_token( $token );
	if ( is_wp_error( $result ) ) {
		$login = function_exists( 'xciv_auth_urls' ) ? xciv_auth_urls()['login'] : wp_login_url();
		wp_safe_redirect(
			add_query_arg(
				array(
					'xciv_sso' => 'error',
					'reason'   => $result->get_error_code(),
				),
				$login
			)
		);
		exit;
	}

	$dest = function_exists( 'xciv_auth_urls' ) ? xciv_auth_urls()['account'] : home_url( '/' );
	wp_safe_redirect( $dest );
	exit;
}
add_action( 'template_redirect', 'xciv_courier_sso_maybe_consume', 1 );

/**
 * @return true|WP_Error
 */
function xciv_courier_sso_consume_token( string $token ) {
	$payload = xciv_courier_sso_verify_token( $token );
	if ( is_wp_error( $payload ) ) {
		return $payload;
	}

	$email = sanitize_email( (string) ( $payload['email'] ?? '' ) );
	$name  = sanitize_text_field( (string) ( $payload['name'] ?? '' ) );
	$sub   = sanitize_text_field( (string) ( $payload['sub'] ?? '' ) );
	$iss   = sanitize_key( (string) ( $payload['iss'] ?? '' ) );

	if ( ! is_email( $email ) ) {
		return new WP_Error( 'xciv_sso_email', __( 'SSO token is missing a valid email.', 'xciv-courier' ) );
	}

	$user = get_user_by( 'email', $email );
	if ( ! $user ) {
		$user = xciv_courier_sso_create_user( $email, $name );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
	}

	update_user_meta( $user->ID, XCIV_COURIER_SSO_SOURCE_META, $iss ?: 'snf-club-circuit' );
	if ( $sub !== '' ) {
		update_user_meta( $user->ID, XCIV_COURIER_SSO_SUB_META, $sub );
	}

	if ( ! in_array( 'customer', (array) $user->roles, true )
		&& ! user_can( $user, 'manage_options' )
		&& ! in_array( 'administrator', (array) $user->roles, true )
	) {
		$user->set_role( 'customer' );
	}

	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID, true );
	do_action( 'wp_login', $user->user_login, $user );

	return true;
}

/**
 * @return array<string, mixed>|WP_Error
 */
function xciv_courier_sso_verify_token( string $token ) {
	$token = trim( $token );
	if ( $token === '' || ! str_contains( $token, '.' ) ) {
		return new WP_Error( 'xciv_sso_missing', __( 'SSO token is missing.', 'xciv-courier' ) );
	}

	[ $body_b64, $sig ] = array_pad( explode( '.', $token, 2 ), 2, '' );
	if ( $body_b64 === '' || $sig === '' ) {
		return new WP_Error( 'xciv_sso_format', __( 'SSO token is malformed.', 'xciv-courier' ) );
	}

	$body = xciv_courier_sso_b64url_decode( $body_b64 );
	if ( $body === null || $body === '' ) {
		return new WP_Error( 'xciv_sso_payload', __( 'SSO token payload could not be decoded.', 'xciv-courier' ) );
	}

	$expected = hash_hmac( 'sha256', $body, xciv_courier_sso_secret() );
	if ( ! hash_equals( $expected, $sig ) ) {
		return new WP_Error( 'xciv_sso_sig', __( 'SSO token signature is invalid.', 'xciv-courier' ) );
	}

	$payload = json_decode( $body, true );
	if ( ! is_array( $payload ) ) {
		return new WP_Error( 'xciv_sso_json', __( 'SSO token payload is invalid.', 'xciv-courier' ) );
	}

	$aud = (string) ( $payload['aud'] ?? '' );
	if ( $aud !== XCIV_COURIER_SSO_AUDIENCE ) {
		return new WP_Error( 'xciv_sso_aud', __( 'SSO token is for a different site.', 'xciv-courier' ) );
	}

	$exp = (int) ( $payload['exp'] ?? 0 );
	if ( $exp < time() ) {
		return new WP_Error( 'xciv_sso_expired', __( 'SSO token has expired.', 'xciv-courier' ) );
	}

	$nonce = sanitize_text_field( (string) ( $payload['nonce'] ?? '' ) );
	if ( $nonce === '' ) {
		return new WP_Error( 'xciv_sso_nonce', __( 'SSO token nonce is missing.', 'xciv-courier' ) );
	}
	if ( xciv_courier_sso_nonce_was_used( $nonce ) ) {
		return new WP_Error( 'xciv_sso_replay', __( 'SSO token was already used.', 'xciv-courier' ) );
	}
	xciv_courier_sso_mark_nonce_used( $nonce, $exp );

	return $payload;
}

/**
 * @return WP_User|WP_Error
 */
function xciv_courier_sso_create_user( string $email, string $name ) {
	$login = sanitize_user( current( explode( '@', $email ) ), true );
	if ( $login === '' ) {
		$login = 'xciv';
	}
	$base = $login;
	$n    = 1;
	while ( username_exists( $login ) ) {
		$login = $base . $n;
		++$n;
	}

	$user_id = wp_create_user( $login, wp_generate_password( 24, true, true ), $email );
	if ( is_wp_error( $user_id ) ) {
		return $user_id;
	}

	$display = $name !== '' ? $name : $login;
	wp_update_user(
		array(
			'ID'           => $user_id,
			'display_name' => $display,
			'nickname'     => $display,
		)
	);

	$user = get_user_by( 'id', $user_id );
	return $user instanceof WP_User ? $user : new WP_Error( 'xciv_sso_user', __( 'Unable to create SSO user.', 'xciv-courier' ) );
}

function xciv_courier_sso_secret(): string {
	if ( defined( 'SNFCC_XCIV_SSO_SECRET' ) && SNFCC_XCIV_SSO_SECRET ) {
		return (string) SNFCC_XCIV_SSO_SECRET;
	}
	$env = getenv( 'SNFCC_XCIV_SSO_SECRET' );
	if ( is_string( $env ) && $env !== '' ) {
		return $env;
	}
	if ( defined( 'AUTH_KEY' ) && AUTH_KEY ) {
		return (string) AUTH_KEY;
	}
	return wp_salt( 'auth' );
}

function xciv_courier_sso_b64url_decode( string $data ): ?string {
	$remainder = strlen( $data ) % 4;
	if ( $remainder > 0 ) {
		$data .= str_repeat( '=', 4 - $remainder );
	}
	$decoded = base64_decode( strtr( $data, '-_', '+/' ), true );
	return false === $decoded ? null : $decoded;
}

function xciv_courier_sso_nonce_was_used( string $nonce ): bool {
	$used = get_option( XCIV_COURIER_SSO_NONCE_OPTION, array() );
	if ( ! is_array( $used ) ) {
		return false;
	}
	$exp = isset( $used[ $nonce ] ) ? (int) $used[ $nonce ] : 0;
	return $exp >= time();
}

function xciv_courier_sso_mark_nonce_used( string $nonce, int $exp ): void {
	$used = get_option( XCIV_COURIER_SSO_NONCE_OPTION, array() );
	if ( ! is_array( $used ) ) {
		$used = array();
	}
	$now = time();
	foreach ( $used as $key => $until ) {
		if ( (int) $until < $now ) {
			unset( $used[ $key ] );
		}
	}
	$used[ $nonce ] = max( $exp, $now + 5 * MINUTE_IN_SECONDS );
	update_option( XCIV_COURIER_SSO_NONCE_OPTION, $used, false );
}
