<?php
/**
 * HiFi-WP — Monetization click analytics (front-end beacon enqueue).
 *
 * Enqueues click-tracker.js on the public front-end so clicks on monetization
 * links we cannot cloak (raw merchant links + internal CTAs, tagged server-side
 * with data-hf attributes) are mirrored into the HiFiBots Performance dashboard.
 *
 * The beacon carries only the PUBLIC Site ID — never the API key — so it is safe
 * to expose in public page source. Cloaked /go links are tracked server-side and
 * are intentionally NOT tagged, so they are never beaconed (no double counting).
 *
 * Opt-in and off by default (WordPress.org Guidelines 7 & 9). Loading the script
 * is a site-owner choice; it is not mandatory for the plugin to function.
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Enqueue the outbound-click beacon on the public front-end.
 *
 * Opt-in only: this is OFF by default and never loads unless the site owner
 * explicitly enables "Outbound click analytics" in the settings. Also skipped
 * in the admin and until the site is connected (Site ID set), since an
 * unattributable click has nowhere to roll up.
 */
function hifibots_v3_enqueue_click_tracker() {
	if ( is_admin() ) {
		return;
	}

	$options = hifibots_v3_get_options();

	// Explicit, off-by-default consent gate. No tracking without opt-in.
	if ( empty( $options['click_tracking_enabled'] ) || '1' !== (string) $options['click_tracking_enabled'] ) {
		return;
	}

	$site_id = isset( $options['site_id'] ) ? trim( (string) $options['site_id'] ) : '';
	if ( '' === $site_id ) {
		return;
	}

	wp_enqueue_script(
		'hifibots-v3-click-tracker',
		HIFIBOTS_V3_PLUGIN_URL . 'assets/js/click-tracker.js',
		array(),
		HIFIBOTS_V3_VERSION,
		true // footer
	);

	wp_localize_script(
		'hifibots-v3-click-tracker',
		'hifibotsTrack',
		array(
			'endpoint' => esc_url_raw( HIFIBOTS_V3_API_BASE . '/api/affiliate-links/track-event' ),
			'siteId'   => $site_id,
			'siteUrl'  => home_url( '/' ),
		)
	);
}

add_action( 'wp_enqueue_scripts', 'hifibots_v3_enqueue_click_tracker' );
