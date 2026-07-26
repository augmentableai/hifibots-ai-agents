/**
 * HiFi-WP outbound-click beacon.
 *
 * Lightweight, dependency-free click analytics for the monetization links we
 * CANNOT cloak through the central /go redirect:
 *   - raw merchant links (Amazon & any cloaking_policy=forbidden network),
 *     tagged server-side with data-hf="aff" data-hf-net/-sub/-asin
 *   - internal CTAs, tagged with data-hf="cta" data-hf-cta. These may be a
 *     plain link <a data-hf="cta"> OR a shortcode wrapper
 *     <div data-hf="cta"> … [shortcode] … </div> (e.g. the chatbot launcher),
 *     so we match ANY [data-hf] element, not just anchors.
 *
 * Cloaked links (/go) are already counted server-side, so they are NOT tagged
 * with data-hf and never beaconed here — no double counting.
 *
 * Design constraints:
 *   - NEVER intercept navigation. We do not preventDefault; the <a href> still
 *     points straight at the merchant, so this stays within affiliate-network
 *     TOS (we observe a click, we do not insert a redirect).
 *   - Fire-and-forget via navigator.sendBeacon (a text/plain payload is CORS
 *     safelisted, so no preflight and the request survives page unload).
 *   - Best-effort only: ad blockers / privacy modes may drop the beacon. These
 *     clicks are directional analytics, unlike the exact cloaked-click counts.
 */
( function () {
	'use strict';

	var cfg = window.hifibotsTrack || {};
	var endpoint = cfg.endpoint;
	if ( ! endpoint || ! cfg.siteId ) {
		return; // plugin not connected — nothing to attribute a click to.
	}

	function send( payload ) {
		try {
			var body = JSON.stringify( payload );
			if ( navigator && typeof navigator.sendBeacon === 'function' ) {
				var blob = new Blob( [ body ], { type: 'text/plain;charset=UTF-8' } );
				if ( navigator.sendBeacon( endpoint, blob ) ) {
					return;
				}
			}
			if ( window.fetch ) {
				// keepalive lets the request outlive the navigation; no-cors
				// because we never read the (204) response.
				window.fetch( endpoint, {
					method: 'POST',
					body: body,
					keepalive: true,
					mode: 'no-cors',
					headers: { 'Content-Type': 'text/plain;charset=UTF-8' }
				} ).catch( function () {} );
			}
		} catch ( e ) { /* never let analytics break a click */ }
	}

	function attr( el, name ) {
		var v = el.getAttribute( name );
		return v ? v : '';
	}

	function handle( ev ) {
		// Ignore right-click (context menu) — only left/middle clicks navigate.
		if ( typeof ev.button === 'number' && ev.button > 1 ) {
			return;
		}
		var target = ev.target;
		if ( ! target || typeof target.closest !== 'function' ) {
			return;
		}
		// Match any tagged element: a raw/CTA anchor, or a shortcode CTA wrapper
		// (a <div data-hf="cta"> whose inner button is what was actually clicked).
		var el = target.closest( '[data-hf]' );
		if ( ! el ) {
			return;
		}

		var kind = attr( el, 'data-hf' );
		// Only anchors have a navigable destination; a shortcode wrapper does not.
		var dest = ( el.tagName === 'A' && el.href ) ? String( el.href ).slice( 0, 1024 ) : '';
		var payload = {
			s: cfg.siteId,
			url: ( window.location && window.location.href ) ? String( window.location.href ).slice( 0, 512 ) : '',
			dest: dest
		};

		if ( kind === 'cta' ) {
			payload.t = 'cta';
			payload.cta = attr( el, 'data-hf-cta' );
		} else {
			payload.t = 'aff_raw';
			payload.net = attr( el, 'data-hf-net' );
			payload.sub = attr( el, 'data-hf-sub' );
			var asin = attr( el, 'data-hf-asin' );
			if ( asin ) {
				payload.asin = asin;
			}
		}

		send( payload );
	}

	// Capture phase so we still observe the click even if a theme/script calls
	// stopPropagation on the anchor during bubbling.
	document.addEventListener( 'click', handle, true );
	document.addEventListener( 'auxclick', handle, true ); // middle-click → open in new tab
} )();
