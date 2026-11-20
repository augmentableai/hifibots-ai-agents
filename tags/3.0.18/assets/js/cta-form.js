/**
 * HiFi-WP internal-CTA email-capture form handler.
 *
 * The HiFiBots backend server-renders "form" CTAs into published posts as
 *   <form data-hf-cta-form data-hf-cta="newsletter_signup" data-hf-campaign="…"
 *         data-hf-success="…"> <input type="email" name="email"> <button> … </form>
 *
 * This script intercepts those submits and posts them SAME-ORIGIN to the
 * plugin's REST route (/wp-json/hifi-wp/v1/cta-form), which proxies the lead to
 * HiFiBots authenticated with the site API key. Submitting same-origin avoids
 * any cross-origin/CORS handshake from the visitor's browser, and keeps the
 * secret key server-side (the page only ever carries the public Site ID).
 *
 * Design constraints:
 *   - Progressive: if this script never loads, the form simply does nothing
 *     destructive (it has no action/method, so a stray submit is a no-op).
 *   - Self-contained, dependency-free, and defensive — a malformed CTA can never
 *     throw into the page.
 */
( function () {
	'use strict';

	var cfg = window.hifibotsCtaForms || {};
	if ( ! cfg.endpoint ) {
		return; // plugin not connected — nothing to submit to.
	}

	function showMessage( form, text, isError ) {
		var msg = form.querySelector( '[data-hf-cta-msg]' );
		if ( ! msg ) {
			return;
		}
		msg.textContent = text;
		msg.style.display = 'block';
		msg.style.color = isError ? '#dc2626' : '#16a34a';
	}

	function setSubmitting( form, submitting ) {
		var btn = form.querySelector( 'button[type="submit"], input[type="submit"]' );
		if ( btn ) {
			btn.disabled = !! submitting;
			btn.style.opacity = submitting ? '0.6' : '';
		}
	}

	function handle( ev ) {
		var form = ev.target;
		if ( ! form || 'FORM' !== form.tagName || ! form.hasAttribute( 'data-hf-cta-form' ) ) {
			return;
		}
		ev.preventDefault();

		var emailEl = form.querySelector( 'input[name="email"]' );
		var email = emailEl ? String( emailEl.value || '' ).trim() : '';
		if ( ! email ) {
			showMessage( form, 'Please enter your email address.', true );
			return;
		}

		var payload = {
			email: email,
			cta_type: form.getAttribute( 'data-hf-cta' ) || '',
			campaign_id: form.getAttribute( 'data-hf-campaign' ) || '',
			post_url: ( window.location && window.location.href ) ? String( window.location.href ).slice( 0, 512 ) : ''
		};
		var successText = form.getAttribute( 'data-hf-success' ) || "Thanks — you're on the list!";

		setSubmitting( form, true );

		var headers = { 'Content-Type': 'application/json' };
		if ( cfg.nonce ) {
			headers['X-WP-Nonce'] = cfg.nonce; // best-effort; route is public for anonymous visitors.
		}

		if ( ! window.fetch ) {
			setSubmitting( form, false );
			showMessage( form, 'Your browser does not support this form.', true );
			return;
		}

		window.fetch( cfg.endpoint, {
			method: 'POST',
			headers: headers,
			body: JSON.stringify( payload )
		} ).then( function ( res ) {
			return res.json().then( function ( data ) {
				return { ok: res.ok, data: data };
			} ).catch( function () {
				return { ok: res.ok, data: {} };
			} );
		} ).then( function ( result ) {
			if ( result.ok && result.data && result.data.success ) {
				// Hide the inputs and confirm — a clean "thanks" state.
				var fields = form.querySelectorAll( 'input, button' );
				for ( var i = 0; i < fields.length; i++ ) {
					fields[ i ].style.display = 'none';
				}
				showMessage( form, successText, false );
			} else {
				setSubmitting( form, false );
				var err = ( result.data && result.data.message ) ? result.data.message : 'Something went wrong. Please try again.';
				showMessage( form, err, true );
			}
		} ).catch( function () {
			setSubmitting( form, false );
			showMessage( form, 'Network error. Please try again.', true );
		} );
	}

	// Capture phase so we still see the submit even if a theme script intervenes.
	document.addEventListener( 'submit', handle, true );
} )();
