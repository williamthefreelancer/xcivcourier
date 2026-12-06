<?php
/**
 * Privacy Policy + Terms content, page sync, and footer legal links.
 *
 * These drafts describe how XCIV Courier works in plain language. They are a
 * starting point for the site owner — not legal advice.
 *
 * @package XCIV_Courier
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) && ! defined( 'XCIV_LEGAL_CONTENT_ONLY' ) ) {
	exit;
}

if ( ! function_exists( 'esc_html' ) ) {
	/**
	 * @param string $text Text.
	 */
	function esc_html( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * @param string $text Text.
	 * @param string $domain Text domain.
	 */
	function __( $text, $domain = 'default' ): string { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.domainFound
		unset( $domain );
		return (string) $text;
	}
}

/** Option flag so legal page bodies sync once per theme version. */
const XCIV_LEGAL_SYNC_OPTION = 'xciv_legal_pages_synced';

/**
 * Operating entities named on legal pages and footer.
 *
 * @return array{platform:string,events:string,brand:string,email:string,service_area:string}
 */
function xciv_legal_entities(): array {
	return array(
		'platform'     => 'SUPR XCIV PLATFORM HOLDINGS LLC',
		'events'       => 'THE SUPER NINETY FOUR EVENTS COMPANY LLC',
		'brand'        => 'XCIV Courier',
		'email'        => 'support@xcivcourier.com',
		'service_area' => 'Charlotte and Harrisburg, North Carolina, and nearby metro areas',
	);
}

/**
 * Wrap plain paragraphs / headings as Gutenberg blocks.
 *
 * @param array<int, array{type:string,text:string}> $blocks Structured blocks.
 */
function xciv_legal_to_blocks( array $blocks ): string {
	$out = array();
	foreach ( $blocks as $block ) {
		$type = $block['type'] ?? 'p';
		$text = (string) ( $block['text'] ?? '' );
		if ( $text === '' ) {
			continue;
		}
		if ( $type === 'h2' ) {
			$out[] = '<!-- wp:heading {"level":2} -->' . "\n"
				. '<h2 class="wp-block-heading">' . esc_html( $text ) . '</h2>' . "\n"
				. '<!-- /wp:heading -->';
			continue;
		}
		if ( $type === 'h3' ) {
			$out[] = '<!-- wp:heading {"level":3} -->' . "\n"
				. '<h3 class="wp-block-heading">' . esc_html( $text ) . '</h3>' . "\n"
				. '<!-- /wp:heading -->';
			continue;
		}
		if ( $type === 'list' ) {
			$items = is_array( $block['items'] ?? null ) ? $block['items'] : array();
			$lis   = array();
			foreach ( $items as $item ) {
				$lis[] = '<li>' . esc_html( (string) $item ) . '</li>';
			}
			if ( ! $lis ) {
				continue;
			}
			$out[] = '<!-- wp:list -->' . "\n"
				. '<ul class="wp-block-list">' . implode( '', $lis ) . '</ul>' . "\n"
				. '<!-- /wp:list -->';
			continue;
		}
		$out[] = '<!-- wp:paragraph -->' . "\n"
			. '<p>' . esc_html( $text ) . '</p>' . "\n"
			. '<!-- /wp:paragraph -->';
	}
	return implode( "\n\n", $out );
}

/**
 * Privacy Policy body (block markup).
 */
function xciv_privacy_policy_content(): string {
	$e    = xciv_legal_entities();
	$date = gmdate( 'F j, Y' );

	return xciv_legal_to_blocks(
		array(
			array(
				'type' => 'p',
				'text' => sprintf(
					'Last updated: %s. This Privacy Policy explains how %s (“we,” “us,” or “our”), operating the %s service in association with %s, collects, uses, and shares information when you visit xcivcourier.com, book a wait, shop add-ons, create an account, or otherwise use our platform.',
					$date,
					$e['platform'],
					$e['brand'],
					$e['events']
				),
			),
			array(
				'type' => 'p',
				'text' => 'This page describes our practices in plain language. It is not legal advice. Requirements can vary based on where you and we are located; contact us if you need clarification for your situation.',
			),

			array( 'type' => 'h2', 'text' => 'Who we are' ),
			array(
				'type' => 'p',
				'text' => sprintf(
					'%s is a discreet logistics brand for professional line sitting, queue holds, secure pickup coordination, and related personal-shopping runs in %s. The platform is operated by %s. %s supports event-adjacent and operator logistics under the same service brand where applicable.',
					$e['brand'],
					$e['service_area'],
					$e['platform'],
					$e['events']
				),
			),
			array(
				'type' => 'p',
				'text' => sprintf(
					'Privacy questions: email %s. Please put “Privacy” in the subject line so we can route your request quickly.',
					$e['email']
				),
			),

			array( 'type' => 'h2', 'text' => 'Who this service is for' ),
			array(
				'type' => 'p',
				'text' => 'We serve adults booking time-sensitive consumer waits — drops, limited releases, store opens, sneaker and grocery runs, and similar queues — who need a professional holder on the ground while they stay offline until claim or checkout. We do not market to children, and we do not knowingly collect information from anyone under 18.',
			),

			array( 'type' => 'h2', 'text' => 'Information we collect' ),
			array( 'type' => 'h3', 'text' => 'Booking and checkout details' ),
			array(
				'type' => 'p',
				'text' => 'When you book line sitting or related services, we collect what you submit so we can fulfill the job:',
			),
			array(
				'type' => 'list',
				'items' => array(
					'Contact name, email address, and phone number',
					'Service type, venue or location, city/area, parking or access notes, and stand instructions',
					'Start and end windows, billable hours, and who will claim (including claimant name and phone when someone else shows for checkout)',
					'Shopping lists, store names, or item priorities for personal-shop / purchase-assist add-ons',
					'Order totals, selected add-ons (such as live SMS updates), and fulfillment preferences (lead delivery vs pickup hubs)',
				),
			),

			array( 'type' => 'h3', 'text' => 'Accounts and memberships' ),
			array(
				'type' => 'p',
				'text' => 'If you create a My Account profile or purchase an XCIV Courier membership (Courier One or Purple), we store account credentials, membership plan status, renewal reminders, and related order history needed to deliver member perks such as priority booking or included SMS updates.',
			),

			array( 'type' => 'h3', 'text' => 'Payments' ),
			array(
				'type' => 'p',
				'text' => 'Card and payment data are processed by WooCommerce Payments and/or Stripe. We do not store full card numbers on our servers. Payment providers receive billing details required to authorize charges, refunds, and membership subscriptions, and they process that data under their own privacy policies.',
			),

			array( 'type' => 'h3', 'text' => 'SMS and status updates' ),
			array(
				'type' => 'p',
				'text' => 'If you enable live SMS updates (or a membership includes them), we send booking status messages to the phone number you provide. SMS delivery is handled through our SMS Alert integration. Message frequency depends on booking stages; message and data rates may apply from your carrier.',
			),

			array( 'type' => 'h3', 'text' => 'Attribution and technical data' ),
			array(
				'type' => 'p',
				'text' => 'We may record how you found us — for example Locanto classified UTMs or a Locanto referrer — in a first-party cookie (xciv_acq) and WooCommerce session so we can attribute bookings for about 30 days. Standard server and WordPress logs may include IP address, browser type, pages viewed, and timestamps. If you leave a comment on a page where comments are open, WordPress may collect your name, email, comment text, and IP address for spam protection, and may show a Gravatar image based on your email.',
			),

			array( 'type' => 'h3', 'text' => 'Operations and maps' ),
			array(
				'type' => 'p',
				'text' => 'To quote travel time, delivery fees, and live rider ETA for listings, our ops tools may use venue coordinates, hub locations, and distance/routing data. Rider location shown to you during an active booking is used only to fulfill and track that job.',
			),

			array( 'type' => 'h2', 'text' => 'How we use information' ),
			array(
				'type' => 'list',
				'items' => array(
					'Schedule, dispatch, and complete line sits, pickups, and shopping runs',
					'Process payments, memberships, refunds, and invoices',
					'Send confirmations, live status SMS, and account or renewal notices',
					'Prevent fraud, abuse, and bookings that violate venue rules',
					'Improve routing, coverage, and service quality in our Charlotte-metro footprint',
					'Comply with law and respond to lawful requests',
				),
			),

			array( 'type' => 'h2', 'text' => 'Who we share information with' ),
			array(
				'type' => 'p',
				'text' => 'We share information only as needed to run the service:',
			),
			array(
				'type' => 'list',
				'items' => array(
					'Hosting and infrastructure providers for xcivcourier.com',
					'WooCommerce, WooPayments, and Stripe for checkout and subscriptions',
					'SMS Alert for text notifications you request or that memberships include',
					'Lead riders / operators assigned to your booking (they see the details required to wait, meet, or shop for you)',
					'Affiliated entities listed above when they help fulfill event-adjacent or platform operations',
					'Professional advisers or authorities when required by law or to protect rights and safety',
				),
			),
			array(
				'type' => 'p',
				'text' => 'We do not sell your personal information. We do not rent booking contact lists for unrelated advertising.',
			),

			array( 'type' => 'h2', 'text' => 'Cookies and similar technologies' ),
			array(
				'type' => 'p',
				'text' => 'Essential cookies keep you logged in, maintain cart and checkout sessions, and remember fulfillment preferences. The xciv_acq cookie stores marketing attribution from classifieds such as Locanto. Comment forms may offer a cookie so your name and email are remembered for later comments. We do not currently run a separate advertising pixel network on the site; if that changes, we will update this policy.',
			),

			array( 'type' => 'h2', 'text' => 'How long we keep information' ),
			array(
				'type' => 'p',
				'text' => 'Booking and order records are kept as long as needed for fulfillment, accounting, dispute handling, and legal obligations — typically at least as long as WooCommerce retains order history for your account. Attribution cookies expire after about 30 days. Account data remains while your account is active; you may ask us to close an account and delete or anonymize data that is not required to keep.',
			),

			array( 'type' => 'h2', 'text' => 'Your choices' ),
			array(
				'type' => 'list',
				'items' => array(
					'Update account details from My Account when logged in',
					'Decline live SMS add-ons if you do not want status texts (memberships that include SMS may still send operational texts tied to that perk)',
					'Request a copy of the personal information we hold about you',
					'Ask us to correct inaccurate details or delete information we are not required to retain',
					'Opt out of non-essential marketing emails (transactional booking messages still send)',
				),
			),
			array(
				'type' => 'p',
				'text' => sprintf(
					'To exercise these choices, email %s. We may need to verify that the request comes from the account or booking contact on file.',
					$e['email']
				),
			),

			array( 'type' => 'h2', 'text' => 'Security' ),
			array(
				'type' => 'p',
				'text' => 'We use HTTPS, access controls, and payment providers that handle card data under industry standards. No method of transmission or storage is perfectly secure; please use a strong unique password for your account and share claimant details only with people you trust.',
			),

			array( 'type' => 'h2', 'text' => 'Third-party links' ),
			array(
				'type' => 'p',
				'text' => 'Our site may link to Locanto listings, venue pages, maps, or payment provider screens. Their privacy practices are their own. Review those policies before submitting information on third-party sites.',
			),

			array( 'type' => 'h2', 'text' => 'Changes' ),
			array(
				'type' => 'p',
				'text' => 'We may update this Privacy Policy as the platform evolves. The “Last updated” date at the top will change when we do. Continued use of the service after an update means you acknowledge the revised policy.',
			),

			array( 'type' => 'h2', 'text' => 'Contact' ),
			array(
				'type' => 'p',
				'text' => sprintf(
					'%s / %s — %s — %s',
					$e['platform'],
					$e['events'],
					$e['brand'],
					$e['email']
				),
			),
		)
	);
}

/**
 * Terms and Conditions body (block markup).
 */
function xciv_terms_content(): string {
	$e    = xciv_legal_entities();
	$date = gmdate( 'F j, Y' );

	return xciv_legal_to_blocks(
		array(
			array(
				'type' => 'p',
				'text' => sprintf(
					'Last updated: %s. These Terms and Conditions (“Terms”) govern your use of %s at xcivcourier.com and any booking, membership, or purchase you make with us. By using the site or completing a booking, you agree to these Terms.',
					$date,
					$e['brand']
				),
			),
			array(
				'type' => 'p',
				'text' => 'These Terms are a plain-language operating agreement for our logistics service. They are not legal advice. If you need counsel for your situation, consult a qualified adviser.',
			),

			array( 'type' => 'h2', 'text' => 'The parties' ),
			array(
				'type' => 'p',
				'text' => sprintf(
					'%s is operated by %s in association with %s (together, “XCIV,” “we,” or “us”). You (“you” or “Customer”) are the adult booking or purchasing services for yourself or for a designated claimant.',
					$e['brand'],
					$e['platform'],
					$e['events']
				),
			),

			array( 'type' => 'h2', 'text' => 'What we provide' ),
			array(
				'type' => 'p',
				'text' => sprintf(
					'We provide professional wait and courier-style logistics in %s, including:',
					$e['service_area']
				),
			),
			array(
				'type' => 'list',
				'items' => array(
					'Line sitting / hold-your-spot for drops, releases, and store opens',
					'Queue-the-open coverage so you can arrive nearer the front when doors open',
					'Secure pickup holds until you or your claimant claim',
					'Personal shopping and purchase-assist only when you supply an approved payment method and clear instructions',
					'Optional live SMS status updates and membership perks (priority queue, dedicated rider preference, and similar)',
				),
			),
			array(
				'type' => 'p',
				'text' => 'Service windows are typically Sunday through Wednesday unless we confirm otherwise for a specific booking. Pricing for standard line sitting starts at a two-hour minimum with overtime billed hourly as shown at checkout; add-ons and delivery fees may apply.',
			),

			array( 'type' => 'h2', 'text' => 'What we do not promise' ),
			array(
				'type' => 'list',
				'items' => array(
					'No line cutting — we wait in order and follow venue rules',
					'No stock or inventory guarantee — sold out is sold out; we hold place, not product',
					'No blind buys — we do not purchase without your approved payment method and instructions',
					'No banned waits — if waiting is not allowed at a venue, we will decline or cancel that job',
					'No guarantee that a drop, release, or open will occur as advertised by a brand or retailer',
				),
			),

			array( 'type' => 'h2', 'text' => 'Your responsibilities' ),
			array(
				'type' => 'list',
				'items' => array(
					'Provide accurate venue, timing, contact, and claimant details',
					'Be reachable during the booking window, or designate a claimant who will be',
					'Arrive (or send your claimant) for checkout / claim when notified',
					'Supply payment method and purchase limits before any purchase-assist',
					'Not ask us to break venue rules, cut lines, trespass, or commit fraud',
					'Be at least 18 years old and able to enter a binding agreement',
				),
			),

			array( 'type' => 'h2', 'text' => 'Bookings, payment, and cancellations' ),
			array(
				'type' => 'p',
				'text' => 'A booking is a request for scheduled wait time or related logistics. Payment is collected through our checkout (WooCommerce Payments / Stripe). Overtime beyond the included window is billable at the rates shown when you book. Memberships renew on the cadence you select until cancelled according to the membership terms shown at purchase.',
			),
			array(
				'type' => 'p',
				'text' => 'If you need to cancel or reschedule, contact us as soon as possible at the email below. Refunds for unused wait time depend on whether a rider was already dispatched, how much notice you gave, and whether the venue or drop made fulfillment impossible through no fault of ours. See our Refund and Returns Policy for the current practice; if that page conflicts with a written confirmation we send for your order, the written confirmation controls for that order.',
			),

			array( 'type' => 'h2', 'text' => 'Claimants and personal shopping' ),
			array(
				'type' => 'p',
				'text' => 'You may designate another adult to claim a hold. You remain responsible for payment and for that person’s conduct at the venue. For personal shopping or purchase assist, you authorize us to use only the payment method and spending limits you approve; we are not responsible for retailer declines, payment-processor holds, or out-of-stock outcomes.',
			),

			array( 'type' => 'h2', 'text' => 'Acceptable use' ),
			array(
				'type' => 'p',
				'text' => 'You may not misuse the site or service: no scraping that harms performance, no creating accounts to abuse memberships, no submitting others’ personal data without permission, and no using bookings for illegal activity. We may refuse, suspend, or cancel service when we reasonably believe these Terms or venue rules would be violated.',
			),

			array( 'type' => 'h2', 'text' => 'Accounts' ),
			array(
				'type' => 'p',
				'text' => 'You are responsible for safeguarding login credentials and for activity under your account. Notify us promptly if you suspect unauthorized access.',
			),

			array( 'type' => 'h2', 'text' => 'Intellectual property' ),
			array(
				'type' => 'p',
				'text' => sprintf(
					'Site content, branding, and the %s name are owned by %s or its licensors. You may not copy or reuse our materials for competing services without written permission. Feedback you send may be used to improve the platform without obligation to you.',
					$e['brand'],
					$e['platform']
				),
			),

			array( 'type' => 'h2', 'text' => 'Disclaimers' ),
			array(
				'type' => 'p',
				'text' => 'The service is provided on an as-available basis for real-world queues and retail conditions we do not control. To the fullest extent permitted by law, we disclaim warranties of uninterrupted service, fitness for a particular retail outcome, or that any specific product will be obtainable.',
			),

			array( 'type' => 'h2', 'text' => 'Limitation of liability' ),
			array(
				'type' => 'p',
				'text' => 'To the fullest extent permitted by law, our total liability arising out of a booking or these Terms is limited to the amounts you paid us for that booking (or, for membership disputes, the fees paid for the then-current membership term). We are not liable for indirect, incidental, special, consequential, or lost-opportunity damages, including missed drops or sold-out inventory, except where the law does not allow that limit. Some jurisdictions do not allow certain limitations; in those cases our liability is limited to the minimum the law requires.',
			),

			array( 'type' => 'h2', 'text' => 'Indemnity' ),
			array(
				'type' => 'p',
				'text' => 'You agree to defend and hold XCIV harmless from claims arising out of your misuse of the service, inaccurate booking instructions, or a claimant’s conduct at a venue, except to the extent caused by our willful misconduct.',
			),

			array( 'type' => 'h2', 'text' => 'Governing law' ),
			array(
				'type' => 'p',
				'text' => 'These Terms are governed by the laws of the State of North Carolina, without regard to conflict-of-law rules, except where mandatory consumer protections in your place of residence apply. Courts located in North Carolina are the preferred venue for disputes that cannot be resolved informally, subject to those mandatory protections.',
			),

			array( 'type' => 'h2', 'text' => 'Changes' ),
			array(
				'type' => 'p',
				'text' => 'We may update these Terms as services change. Material updates will revise the “Last updated” date. Continued use after an update constitutes acceptance of the revised Terms for new bookings.',
			),

			array( 'type' => 'h2', 'text' => 'Contact' ),
			array(
				'type' => 'p',
				'text' => sprintf(
					'Questions about these Terms: %s. %s · %s.',
					$e['email'],
					$e['platform'],
					$e['events']
				),
			),
		)
	);
}

/**
 * Refund policy body tailored to wait logistics (not physical shipping).
 */
function xciv_refund_policy_content(): string {
	$e    = xciv_legal_entities();
	$date = gmdate( 'F j, Y' );

	return xciv_legal_to_blocks(
		array(
			array(
				'type' => 'p',
				'text' => sprintf(
					'Last updated: %s. %s bookings are for professional wait time and related logistics — not shipped merchandise. This policy explains how cancellations and refunds work.',
					$date,
					$e['brand']
				),
			),
			array( 'type' => 'h2', 'text' => 'Before dispatch' ),
			array(
				'type' => 'p',
				'text' => 'If you cancel before a rider is assigned or en route, we generally refund the unused booking fee minus any non-recoverable processing costs. Email us as soon as plans change.',
			),
			array( 'type' => 'h2', 'text' => 'After dispatch' ),
			array(
				'type' => 'p',
				'text' => 'Once a rider is traveling or holding for you, time already spent is billable. We may offer a partial credit for unused remaining hours at our discretion when weather, venue closure, or a cancelled drop makes continuation pointless.',
			),
			array( 'type' => 'h2', 'text' => 'Sold out / no stock' ),
			array(
				'type' => 'p',
				'text' => 'Holding a place does not guarantee inventory. If an item sells out while we held correctly under your instructions, wait time remains due; we do not refund solely because stock ran out.',
			),
			array( 'type' => 'h2', 'text' => 'Memberships' ),
			array(
				'type' => 'p',
				'text' => 'Membership fees cover priority and perks for the purchased term. Cancel before renewal to avoid the next charge; mid-term membership fees are generally non-refundable except where required by law.',
			),
			array( 'type' => 'h2', 'text' => 'How to request a refund' ),
			array(
				'type' => 'p',
				'text' => sprintf(
					'Email %s with your order number and reason. Approved refunds return to the original payment method through WooPayments / Stripe on their normal timeline.',
					$e['email']
				),
			),
		)
	);
}

/**
 * Resolve a published page ID by slug.
 */
function xciv_legal_page_id( string $slug ): int {
	$page = get_page_by_path( $slug );
	if ( $page instanceof WP_Post ) {
		return (int) $page->ID;
	}
	$found = get_posts(
		array(
			'name'           => $slug,
			'post_type'      => 'page',
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	return $found ? (int) $found[0] : 0;
}

/**
 * Permalink for a legal page slug (falls back to home).
 */
function xciv_legal_page_url( string $slug ): string {
	$id = xciv_legal_page_id( $slug );
	if ( $id > 0 ) {
		$url = get_permalink( $id );
		if ( is_string( $url ) && $url !== '' ) {
			return $url;
		}
	}
	return home_url( '/' . $slug . '/' );
}

/**
 * Definitions for pages we keep in sync.
 *
 * @return array<string, array{title:string,content:callable,excerpt:string}>
 */
function xciv_legal_page_definitions(): array {
	return array(
		'privacy-policy' => array(
			'title'   => __( 'Privacy Policy', 'xciv-courier' ),
			'content' => 'xciv_privacy_policy_content',
			'excerpt' => __( 'How XCIV Courier collects and uses booking, account, SMS, and payment data for Charlotte-metro line sitting.', 'xciv-courier' ),
		),
		'terms'          => array(
			'title'   => __( 'Terms and Conditions', 'xciv-courier' ),
			'content' => 'xciv_terms_content',
			'excerpt' => __( 'Booking terms for XCIV Courier line sitting, pickups, and memberships in Charlotte & Harrisburg, NC.', 'xciv-courier' ),
		),
		'refund_returns' => array(
			'title'   => __( 'Refund and Returns Policy', 'xciv-courier' ),
			'content' => 'xciv_refund_policy_content',
			'excerpt' => __( 'Cancellation and refund practice for XCIV Courier wait-time bookings and memberships.', 'xciv-courier' ),
		),
	);
}

/**
 * Create or refresh legal page bodies when empty or when theme version changes.
 */
function xciv_legal_sync_pages( bool $force = false ): void {
	$marker = XCIV_COURIER_VERSION . ':legal-v2';
	if ( ! $force && get_option( XCIV_LEGAL_SYNC_OPTION ) === $marker ) {
		return;
	}

	foreach ( xciv_legal_page_definitions() as $slug => $def ) {
		$content_cb = $def['content'];
		if ( ! is_callable( $content_cb ) ) {
			continue;
		}
		$body = (string) call_user_func( $content_cb );
		$id   = xciv_legal_page_id( $slug );

		if ( $id > 0 ) {
			$existing = get_post( $id );
			$raw      = $existing instanceof WP_Post ? trim( (string) $existing->post_content ) : '';
			if ( $force || $raw === '' || ! str_contains( $raw, 'SUPR XCIV PLATFORM HOLDINGS LLC' ) ) {
				wp_update_post(
					array(
						'ID'           => $id,
						'post_content' => $body,
						'post_excerpt' => $def['excerpt'],
						'post_status'  => 'publish',
					)
				);
			}
		} else {
			$id = (int) wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $def['title'],
					'post_name'    => $slug,
					'post_content' => $body,
					'post_excerpt' => $def['excerpt'],
				),
				true
			);
			if ( is_wp_error( $id ) || $id <= 0 ) {
				continue;
			}
		}

		if ( $slug === 'privacy-policy' && $id > 0 ) {
			update_option( 'wp_page_for_privacy_policy', $id );
		}
	}

	update_option( XCIV_LEGAL_SYNC_OPTION, $marker, false );
}
if ( ! defined( 'XCIV_LEGAL_CONTENT_ONLY' ) ) {
	add_action(
		'init',
		static function (): void {
			if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
				xciv_legal_sync_pages();
			}
		},
		30
	);

	/**
	 * Also sync once on front when pages are still empty (local / first deploy).
	 */
	function xciv_legal_sync_pages_frontend(): void {
		$privacy = xciv_legal_page_id( 'privacy-policy' );
		if ( $privacy <= 0 ) {
			xciv_legal_sync_pages( true );
			return;
		}
		$post = get_post( $privacy );
		if ( $post instanceof WP_Post && trim( (string) $post->post_content ) === '' ) {
			xciv_legal_sync_pages( true );
		}
	}
	add_action( 'wp', 'xciv_legal_sync_pages_frontend', 5 );

	/**
	 * Footer legal links shortcode.
	 */
	function xciv_legal_footer_links_shortcode(): string {
		$links = array(
			array(
				'url'   => xciv_legal_page_url( 'privacy-policy' ),
				'label' => __( 'Privacy', 'xciv-courier' ),
			),
			array(
				'url'   => xciv_legal_page_url( 'terms' ),
				'label' => __( 'Terms', 'xciv-courier' ),
			),
			array(
				'url'   => xciv_legal_page_url( 'refund_returns' ),
				'label' => __( 'Refunds', 'xciv-courier' ),
			),
		);

		$parts = array();
		foreach ( $links as $link ) {
			$parts[] = sprintf(
				'<a class="xciv-footer-legal__link" href="%s">%s</a>',
				esc_url( $link['url'] ),
				esc_html( $link['label'] )
			);
		}

		$html = '<nav class="xciv-footer-legal" aria-label="' . esc_attr__( 'Legal', 'xciv-courier' ) . '">'
			. implode( '<span class="xciv-footer-legal__sep" aria-hidden="true"> · </span>', $parts )
			. '</nav>';

		return function_exists( 'xciv_compact_chrome_html' ) ? xciv_compact_chrome_html( $html ) : $html;
	}
	add_shortcode( 'xciv_legal_links', 'xciv_legal_footer_links_shortcode' );
}
