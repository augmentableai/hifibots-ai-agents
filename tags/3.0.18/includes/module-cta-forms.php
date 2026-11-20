<?php
/**
 * HiFi-WP — Internal-CTA email-capture forms.
 *
 * The HiFiBots backend server-renders "form" CTAs into published posts (an email
 * input + submit button). This module is the SAME-ORIGIN landing point for those
 * submissions:
 *
 *   visitor browser  ──(same-origin POST)──▶  /wp-json/hifi-wp/v1/cta-form
 *        (cta-form.js)                              (this module)
 *                                                       │  server-to-server,
 *                                                       │  authenticated with the
 *                                                       ▼  site API key
 *                                          POST {API_BASE}/api/cta-forms/submit
 *
 * Why proxy instead of posting the browser straight at HiFiBots:
 *   - Same-origin keeps the visitor's request free of any CORS preflight, so the
 *     success/error response is always readable.
 *   - The secret API key stays server-side; the public page only ever carries
 *     the Site ID. The backend endpoint is AUTHENTICATED (X-HifiBots-Key),
 *     unlike the fully public global contact form.
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Register the public REST route visitors submit the email-capture form to.
 *
 * Permission is open (anonymous blog readers have no WP login), so abuse
 * protection lives at the backend (API-key auth + email validation). The route
 * is namespaced under the plugin's existing hifi-wp/v1 space.
 */
function hifibots_v3_cta_form_register_route() {
	register_rest_route(
		'hifi-wp/v1',
		'/cta-form',
		array(
			'methods'             => 'POST',
			'callback'            => 'hifibots_v3_cta_form_submit',
			'permission_callback' => '__return_true',
			'args'                => array(
				'email'       => array(
					'required'          => true,
					'sanitize_callback' => 'sanitize_email',
				),
				'cta_type'    => array(
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				),
				'campaign_id' => array(
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				),
				'name'        => array(
					'required'          => false,
					'sanitize_callback' => 'sanitize_text_field',
				),
				'post_url'    => array(
					'required'          => false,
					'sanitize_callback' => 'esc_url_raw',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'hifibots_v3_cta_form_register_route' );

/**
 * Proxy one CTA form submission to the HiFiBots backend, authenticated with the
 * site API key. Returns a small JSON payload the front-end handler reads.
 */
function hifibots_v3_cta_form_submit( WP_REST_Request $request ) {
	// The front-end has always SENT an X-WP-Nonce (see assets/js/cta-form.js),
	// but nothing here ever verified it — issued-never-checked, which is the same
	// as no nonce at all. This route stays public (anonymous visitors submit CTA
	// forms), so the nonce is not sufficient on its own; it is paired with a
	// per-IP throttle, and both are enforced here.
	//
	// A stale/absent nonce is throttled harder rather than rejected outright:
	// page caching routinely serves an anonymous visitor a nonce from an earlier
	// tick, and rejecting those would silently break real lead capture.
	$nonce    = (string) $request->get_header( 'X-WP-Nonce' );
	$nonce_ok = $nonce && wp_verify_nonce( $nonce, 'wp_rest' );

	$ip = isset( $_SERVER['REMOTE_ADDR'] )
		? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
		: 'unknown';
	$key    = 'hifibots_cta_' . md5( $ip );
	$limit  = (int) apply_filters( 'hifibots_cta_rate_limit', $nonce_ok ? 15 : 3 );
	$window = (int) apply_filters( 'hifibots_cta_rate_window', 600 );

	$count = (int) get_transient( $key );
	if ( $count >= $limit ) {
		return new WP_Error(
			'hifibots_cta_rate_limited',
			__( 'Too many submissions. Please wait a moment and try again.', 'hifibots-ai-agents' ),
			array( 'status' => 429 )
		);
	}
	set_transient( $key, $count + 1, $window );

	$options = hifibots_v3_get_options();
	$api_key = isset( $options['api_key'] ) ? trim( (string) $options['api_key'] ) : '';
	$site_id = isset( $options['site_id'] ) ? trim( (string) $options['site_id'] ) : '';

	if ( '' === $api_key || '' === $site_id ) {
		return new WP_Error(
			'hifi_wp_not_connected',
			__( 'This form is not connected yet. Please try again later.', 'hifibots-ai-agents' ),
			array( 'status' => 503 )
		);
	}

	$email = sanitize_email( (string) $request->get_param( 'email' ) );
	if ( '' === $email || ! is_email( $email ) ) {
		return new WP_Error(
			'hifi_wp_invalid_email',
			__( 'Please enter a valid email address.', 'hifibots-ai-agents' ),
			array( 'status' => 400 )
		);
	}

	$body = array(
		'email'       => $email,
		'cta_type'    => sanitize_text_field( (string) $request->get_param( 'cta_type' ) ),
		'campaign_id' => sanitize_text_field( (string) $request->get_param( 'campaign_id' ) ),
		'name'        => sanitize_text_field( (string) $request->get_param( 'name' ) ),
		'post_url'    => esc_url_raw( (string) $request->get_param( 'post_url' ) ),
		'site_id'     => $site_id,
	);
	// Drop empty optionals so the backend stores clean nulls.
	foreach ( array( 'cta_type', 'campaign_id', 'name', 'post_url' ) as $optional ) {
		if ( '' === $body[ $optional ] ) {
			unset( $body[ $optional ] );
		}
	}

	$response = wp_remote_post(
		trailingslashit( HIFIBOTS_V3_API_BASE ) . 'api/cta-forms/submit',
		array(
			'headers'   => array(
				'Content-Type'        => 'application/json',
				'X-HifiBots-Key'      => $api_key,
				'X-HifiBots-Site-ID'  => $site_id,
			),
			'body'      => wp_json_encode( $body ),
			'timeout'   => 8,
			'blocking'  => true,
			'sslverify' => true,
		)
	);

	if ( is_wp_error( $response ) ) {
		return new WP_Error(
			'hifi_wp_upstream_error',
			__( 'Could not submit right now. Please try again.', 'hifibots-ai-agents' ),
			array( 'status' => 502 )
		);
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( $code >= 200 && $code < 300 ) {
		return rest_ensure_response( array( 'success' => true ) );
	}

	return new WP_Error(
		'hifi_wp_submit_failed',
		__( 'Could not submit right now. Please try again.', 'hifibots-ai-agents' ),
		array( 'status' => ( $code >= 400 && $code < 600 ) ? $code : 502 )
	);
}

/**
 * Enqueue the front-end submit handler on the public site and hand it the
 * same-origin REST endpoint + a REST nonce. Skipped in admin and until the site
 * is connected (Site ID set), mirroring the click-beacon enqueue.
 */
function hifibots_v3_cta_form_enqueue() {
	if ( is_admin() ) {
		return;
	}

	$options = hifibots_v3_get_options();
	$site_id = isset( $options['site_id'] ) ? trim( (string) $options['site_id'] ) : '';
	if ( '' === $site_id ) {
		return;
	}

	wp_enqueue_script(
		'hifibots-v3-cta-form',
		HIFIBOTS_V3_PLUGIN_URL . 'assets/js/cta-form.js',
		array(),
		HIFIBOTS_V3_VERSION,
		true // footer
	);

	wp_localize_script(
		'hifibots-v3-cta-form',
		'hifibotsCtaForms',
		array(
			'endpoint' => esc_url_raw( rest_url( 'hifi-wp/v1/cta-form' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
		)
	);
}

add_action( 'wp_enqueue_scripts', 'hifibots_v3_cta_form_enqueue' );
