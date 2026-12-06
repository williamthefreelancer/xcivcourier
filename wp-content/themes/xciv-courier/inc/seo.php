<?php
/**
 * Audience-specific SEO: titles, descriptions, social tags, LocalBusiness schema.
 *
 * Targets Charlotte / Harrisburg adults booking professional line sitting for
 * drops, releases, store opens, and related courier waits — not generic “courier”
 * delivery or rideshare queries.
 *
 * @package XCIV_Courier
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default tagline when Settings → General is empty.
 */
function xciv_seo_default_tagline(): string {
	return __( 'Professional line sitting for drops, releases & store opens — Charlotte & Harrisburg, NC', 'xciv-courier' );
}

/**
 * Ensure the public tagline is specific (empty taglines waste SERP real estate).
 *
 * @param mixed $value Existing option.
 * @return mixed
 */
function xciv_seo_filter_blogdescription( $value ) {
	if ( is_string( $value ) && trim( $value ) !== '' ) {
		return $value;
	}
	return xciv_seo_default_tagline();
}
add_filter( 'option_blogdescription', 'xciv_seo_filter_blogdescription' );
add_filter( 'pre_option_blogdescription', static function ( $pre ) {
	if ( $pre !== false && is_string( $pre ) && trim( $pre ) !== '' ) {
		return $pre;
	}
	// Let option_blogdescription handle empty stored values.
	return $pre;
} );

/**
 * One-time write of tagline into options so admin UI and feeds stay in sync.
 */
function xciv_seo_seed_tagline(): void {
	if ( get_option( 'xciv_seo_tagline_seeded' ) === '1' ) {
		return;
	}
	$current = get_option( 'blogdescription', '' );
	if ( ! is_string( $current ) || trim( $current ) === '' ) {
		update_option( 'blogdescription', xciv_seo_default_tagline() );
	}
	update_option( 'xciv_seo_tagline_seeded', '1', false );
}
add_action( 'init', 'xciv_seo_seed_tagline', 20 );

/**
 * Page-specific meta description for key templates.
 */
function xciv_seo_meta_description(): string {
	if ( is_front_page() ) {
		return __( 'William A. Johnson holds the line for drops, limited releases, and store opens in Charlotte & Harrisburg, NC. Book professional line sitting Sunday–Wednesday — you claim when it counts.', 'xciv-courier' );
	}

	if ( is_page( 'privacy-policy' ) ) {
		return __( 'Privacy Policy for XCIV Courier — how SUPR XCIV PLATFORM HOLDINGS LLC and THE SUPER NINETY FOUR EVENTS COMPANY LLC handle booking, SMS, and payment data.', 'xciv-courier' );
	}

	if ( is_page( 'terms' ) ) {
		return __( 'Terms for XCIV Courier line sitting, secure pickup, personal shopping, and memberships in Charlotte & Harrisburg, NC.', 'xciv-courier' );
	}

	if ( is_page( 'refund_returns' ) ) {
		return __( 'Refund and cancellation practice for XCIV Courier wait-time bookings and memberships.', 'xciv-courier' );
	}

	if ( is_page( 'shop' ) || ( function_exists( 'is_shop' ) && is_shop() ) ) {
		return __( 'Book Charlotte-metro line sitting, queue opens, secure pickup, and personal shopping with live SMS add-ons from XCIV Courier.', 'xciv-courier' );
	}

	if ( function_exists( 'xciv_listings_is_template' ) && xciv_listings_is_template() ) {
		return __( 'Live XCIV Courier venue listings with rider ETA for line sits, grocery runs, and sneaker drops around Charlotte, NC.', 'xciv-courier' );
	}

	$post = get_queried_object();
	if ( $post instanceof WP_Post ) {
		$excerpt = get_the_excerpt( $post );
		if ( is_string( $excerpt ) && trim( wp_strip_all_tags( $excerpt ) ) !== '' ) {
			return wp_strip_all_tags( $excerpt );
		}
	}

	$tagline = get_bloginfo( 'description', 'display' );
	return is_string( $tagline ) ? $tagline : xciv_seo_default_tagline();
}

/**
 * Tighten document titles for branded local intent.
 *
 * @param array<string, string> $parts Title parts.
 * @return array<string, string>
 */
function xciv_seo_document_title_parts( array $parts ): array {
	if ( is_front_page() ) {
		$parts['title']   = __( 'Professional Line Sitting in Charlotte, NC', 'xciv-courier' );
		$parts['site']    = 'XCIV Courier';
		$parts['tagline'] = '';
	} elseif ( is_page( 'terms' ) ) {
		$parts['title'] = __( 'Terms & Conditions', 'xciv-courier' );
	} elseif ( is_page( 'privacy-policy' ) ) {
		$parts['title'] = __( 'Privacy Policy', 'xciv-courier' );
	} elseif ( is_page( 'shop' ) || ( function_exists( 'is_shop' ) && is_shop() ) ) {
		$parts['title'] = __( 'Book Line Sitting & Courier Services', 'xciv-courier' );
	}
	return $parts;
}
add_filter( 'document_title_parts', 'xciv_seo_document_title_parts' );

/**
 * Print meta description, robots polish, Open Graph, and Twitter cards.
 */
function xciv_seo_wp_head(): void {
	if ( is_admin() ) {
		return;
	}

	$desc = xciv_seo_meta_description();
	if ( $desc !== '' ) {
		echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
	}

	$title = wp_get_document_title();
	$url   = is_singular() ? (string) get_permalink() : home_url( '/' );
	if ( is_front_page() ) {
		$url = home_url( '/' );
	}

	$image = '';
	if ( is_singular() && has_post_thumbnail() ) {
		$src = wp_get_attachment_image_url( (int) get_post_thumbnail_id(), 'full' );
		if ( is_string( $src ) ) {
			$image = $src;
		}
	}
	if ( $image === '' ) {
		// Known lifestyle hero used on production marketing.
		$image = home_url( '/wp-content/uploads/2026/11/lifestyle-service-image-1.png' );
	}

	$type = is_front_page() ? 'website' : 'article';

	echo '<meta property="og:locale" content="en_US" />' . "\n";
	echo '<meta property="og:type" content="' . esc_attr( $type ) . '" />' . "\n";
	echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
	echo '<meta property="og:description" content="' . esc_attr( $desc ) . '" />' . "\n";
	echo '<meta property="og:url" content="' . esc_url( $url ) . '" />' . "\n";
	echo '<meta property="og:site_name" content="XCIV Courier" />' . "\n";
	if ( $image !== '' ) {
		echo '<meta property="og:image" content="' . esc_url( $image ) . '" />' . "\n";
	}

	echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
	echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />' . "\n";
	echo '<meta name="twitter:description" content="' . esc_attr( $desc ) . '" />' . "\n";
	if ( $image !== '' ) {
		echo '<meta name="twitter:image" content="' . esc_url( $image ) . '" />' . "\n";
	}
}
add_action( 'wp_head', 'xciv_seo_wp_head', 2 );

/**
 * LocalBusiness + Organization JSON-LD for the home page (and sitewide Organization).
 */
function xciv_seo_schema_jsonld(): void {
	if ( is_admin() ) {
		return;
	}

	$entities = function_exists( 'xciv_legal_entities' ) ? xciv_legal_entities() : array(
		'platform' => 'SUPR XCIV PLATFORM HOLDINGS LLC',
		'events'   => 'THE SUPER NINETY FOUR EVENTS COMPANY LLC',
		'email'    => 'support@xcivcourier.com',
	);

	$org = array(
		'@context' => 'https://schema.org',
		'@type'    => 'Organization',
		'@id'      => home_url( '/#organization' ),
		'name'     => 'XCIV Courier',
		'url'      => home_url( '/' ),
		'email'    => $entities['email'] ?? 'support@xcivcourier.com',
		'parentOrganization' => array(
			array(
				'@type' => 'Organization',
				'name'  => $entities['platform'] ?? 'SUPR XCIV PLATFORM HOLDINGS LLC',
			),
			array(
				'@type' => 'Organization',
				'name'  => $entities['events'] ?? 'THE SUPER NINETY FOUR EVENTS COMPANY LLC',
			),
		),
		'areaServed' => array(
			array(
				'@type' => 'City',
				'name'  => 'Charlotte',
				'containedInPlace' => array(
					'@type' => 'State',
					'name'  => 'North Carolina',
				),
			),
			array(
				'@type' => 'City',
				'name'  => 'Harrisburg',
				'containedInPlace' => array(
					'@type' => 'State',
					'name'  => 'North Carolina',
				),
			),
		),
	);

	$graph = array( $org );

	if ( is_front_page() ) {
		$graph[] = array(
			'@type'       => 'LocalBusiness',
			'@id'         => home_url( '/#localbusiness' ),
			'name'        => 'XCIV Courier',
			'image'       => home_url( '/wp-content/uploads/2026/11/lifestyle-service-image-1.png' ),
			'url'         => home_url( '/' ),
			'email'       => $entities['email'] ?? 'support@xcivcourier.com',
			'description' => xciv_seo_meta_description(),
			'priceRange'  => '$$',
			'currenciesAccepted' => 'USD',
			'paymentAccepted'    => 'Credit Card',
			'areaServed'  => $org['areaServed'],
			'parentOrganization' => array( '@id' => home_url( '/#organization' ) ),
			'knowsAbout'  => array(
				'Professional line sitting',
				'Limited release queues',
				'Store opening waits',
				'Sneaker drop logistics',
				'Personal shopping courier',
			),
			'hasOfferCatalog' => array(
				'@type' => 'OfferCatalog',
				'name'  => 'Line sitting services',
				'itemListElement' => array(
					array(
						'@type' => 'Offer',
						'itemOffered' => array(
							'@type' => 'Service',
							'name'  => 'Professional Line Sitting',
							'description' => 'Two-hour minimum wait for drops, releases, and store opens.',
						),
						'priceSpecification' => array(
							'@type'    => 'PriceSpecification',
							'price'    => '50.00',
							'priceCurrency' => 'USD',
							'description' => '2-hour minimum; overtime billed separately',
						),
					),
				),
			),
		);
	}

	if ( is_page( 'privacy-policy' ) || is_page( 'terms' ) || is_page( 'refund_returns' ) ) {
		$graph[] = array(
			'@type' => 'WebPage',
			'@id'   => (string) get_permalink() . '#webpage',
			'url'   => (string) get_permalink(),
			'name'  => wp_get_document_title(),
			'isPartOf' => array(
				'@type' => 'WebSite',
				'name'  => 'XCIV Courier',
				'url'   => home_url( '/' ),
			),
			'about' => array( '@id' => home_url( '/#organization' ) ),
		);
	}

	$payload = array(
		'@context' => 'https://schema.org',
		'@graph'   => $graph,
	);

	echo '<script type="application/ld+json">' . wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}
add_action( 'wp_head', 'xciv_seo_schema_jsonld', 5 );
