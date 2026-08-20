/* HiFi-WP Chat SSO — click-triggered launcher (v2.3.0) */
( function () {
	'use strict';

	function isValidUrl( str ) {
		return typeof str === 'string' && str.length > 10 &&
			( str.indexOf( 'https://' ) === 0 || str.indexOf( 'http://' ) === 0 );
	}

	// Inject the spinner styles once. The spinner uses currentColor so it matches
	// the button's text color (white on the redirect button, dark on the widget
	// placeholder) without any per-button configuration.
	function injectStyles() {
		if ( document.getElementById( 'hifibots-chat-launcher-styles' ) ) {
			return;
		}
		var style = document.createElement( 'style' );
		style.id = 'hifibots-chat-launcher-styles';
		style.textContent =
			'.hifibots-chat-btn.is-loading{opacity:.85;cursor:progress;pointer-events:none;}' +
			'.hifibots-chat-spinner{display:inline-block;width:1em;height:1em;margin-right:.5em;' +
			'vertical-align:-0.15em;border:2px solid currentColor;border-top-color:transparent;' +
			'border-radius:50%;animation:hifibots-chat-spin .6s linear infinite;}' +
			'@keyframes hifibots-chat-spin{to{transform:rotate(360deg);}}';
		document.head.appendChild( style );
	}

	// Toggle a button's loading state. Adds a leading spinner and blocks repeat
	// clicks while a launch is in flight, then restores the original markup on
	// failure. On a successful redirect we intentionally leave it spinning, since
	// the page is navigating away.
	function setLoading( btn, on ) {
		if ( on ) {
			if ( btn._hifibotsLoading ) {
				return;
			}
			btn._hifibotsLoading = true;
			btn.classList.add( 'is-loading' );
			btn.setAttribute( 'aria-busy', 'true' );
			if ( 'BUTTON' === btn.tagName ) {
				btn.disabled = true;
			}
			var spinner = document.createElement( 'span' );
			spinner.className = 'hifibots-chat-spinner';
			spinner.setAttribute( 'aria-hidden', 'true' );
			btn._hifibotsSpinner = spinner;
			btn.insertBefore( spinner, btn.firstChild );
		} else {
			btn._hifibotsLoading = false;
			btn.classList.remove( 'is-loading' );
			btn.removeAttribute( 'aria-busy' );
			if ( 'BUTTON' === btn.tagName ) {
				btn.disabled = false;
			}
			if ( btn._hifibotsSpinner && btn._hifibotsSpinner.parentNode ) {
				btn._hifibotsSpinner.parentNode.removeChild( btn._hifibotsSpinner );
			}
			btn._hifibotsSpinner = null;
		}
	}

	function attachLaunchers() {
		injectStyles();
		var buttons = document.querySelectorAll( '.hifibots-chat-btn' );
		buttons.forEach( function ( btn ) {
			if ( btn.dataset.hifibotsBound ) {
				return;
			}
			btn.dataset.hifibotsBound = '1';

			btn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();

				if ( btn._hifibotsLoading ) {
					return;
				}

				var mode = btn.dataset.mode || 'app';
				// Nonce proves the caller loaded a real page here. Without it the
				// server still answers, but on a much tighter per-IP budget.
				var body = 'action=hifibots_sc2_get_token&mode=' + encodeURIComponent( mode );
				if ( hifibotsSC2.nonce ) {
					body += '&nonce=' + encodeURIComponent( hifibotsSC2.nonce );
				}

				setLoading( btn, true );

				fetch( hifibotsSC2.ajaxUrl, {
					method:  'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body:    body,
				} )
					.then( function ( r ) {
						if ( ! r.ok ) {
							throw new Error( 'HTTP ' + r.status );
						}
						return r.json();
					} )
					.then( function ( data ) {
						if ( ! data || typeof data !== 'object' ) {
							setLoading( btn, false );
							alert( hifibotsSC2.errorText || 'Could not launch chat. Please try again.' );
							return;
						}

						if ( data.success ) {
							var url = data.data && data.data.url ? String( data.data.url ) : '';

							if ( ! isValidUrl( url ) ) {
								setLoading( btn, false );
								alert( hifibotsSC2.errorText || 'Could not launch chat. Invalid response from server.' );
								return;
							}

							if ( 'widget' === mode ) {
								var iframe    = document.createElement( 'iframe' );
								iframe.src    = url;
								iframe.width  = btn.dataset.width  || '100%';
								iframe.height = btn.dataset.height || '650px';
								iframe.setAttribute( 'frameborder', '0' );
								iframe.style.cssText = 'border:1px solid #ddd;border-radius:8px;display:block;';
								btn.replaceWith( iframe );
							} else {
								window.location.href = url;
							}
						} else {
							setLoading( btn, false );
							var msg = ( data.data && data.data.message ) ? data.data.message
							        : ( hifibotsSC2.errorText || 'Could not launch chat. Please try again.' );
							alert( msg );
						}
					} )
					.catch( function ( err ) {
						setLoading( btn, false );
						alert( hifibotsSC2.errorText || 'Could not launch chat. Please try again.' );
					} );
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', attachLaunchers );
	} else {
		attachLaunchers();
	}
} )();
