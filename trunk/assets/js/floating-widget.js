/* HiFi-WP Chat SSO — floating corner widget launcher (v3.0.1)
 *
 * Renders a fixed-position bubble on every public page. On click, calls the
 * same `hifibots_sc2_get_token` AJAX endpoint as the shortcode launcher but with
 * mode=floating, then mounts the returned URL in a fixed-position iframe
 * panel. Uses postMessage to receive close/unread events from the iframe
 * and to push page-context to the chat session.
 *
 * No build step — vanilla ES5/ES2015 only. Same UMD-style IIFE pattern as
 * chat-launcher.js so it can be inlined without a bundler.
 */
( function () {
	'use strict';

	if ( ! window.hifibotsSC2 || ! window.hifibotsSC2Floating ) {
		// Plugin not configured or footer injection missing — nothing to do.
		return;
	}

	var CFG       = window.hifibotsSC2Floating;
	var ROOT_ID   = 'hifi-floating-root';
	var STORE_KEY = 'hifi_floating_state_v1';
	var SIZE_KEY  = 'hifi_floating_panel_size_v1';

	// State persisted in localStorage so the panel stays open across navigations.
	var state = readState();

	var rootEl, bubbleEl, greetingEl, panelEl, iframeEl, unreadDotEl;
	var greetingTimer = null;
	var isLoading     = false;

	// ── Persistence helpers ──────────────────────────────────────────────────

	function readState() {
		try {
			var raw = localStorage.getItem( STORE_KEY );
			if ( ! raw ) {
				return { open: false, greetingDismissed: false, unread: 0 };
			}
			var parsed = JSON.parse( raw );
			return {
				open:              !! parsed.open,
				greetingDismissed: !! parsed.greetingDismissed,
				unread:            parsed.unread || 0,
			};
		} catch ( _e ) {
			return { open: false, greetingDismissed: false, unread: 0 };
		}
	}

	function readPanelSize() {
		try {
			var raw = localStorage.getItem( SIZE_KEY );
			if ( ! raw ) {
				return { width: 380, height: 620 };
			}
			var parsed = JSON.parse( raw );
			return {
				width:  Math.max( 320, Math.min( 720, parseInt( parsed.width, 10 ) || 380 ) ),
				height: Math.max( 400, parseInt( parsed.height, 10 ) || 620 ),
			};
		} catch ( _e ) {
			return { width: 380, height: 620 };
		}
	}

	function writePanelSize( width, height ) {
		try {
			localStorage.setItem( SIZE_KEY, JSON.stringify( { width: width, height: height } ) );
		} catch ( _e ) { /* ignore */ }
	}

	function applyPanelSize( panel, width, height ) {
		if ( ! panel ) {
			return;
		}
		var maxH = Math.max( 400, window.innerHeight - 80 );
		var w = Math.max( 320, Math.min( 720, width || 380 ) );
		var h = Math.max( 400, Math.min( maxH, height || 620 ) );
		panel.style.width  = w + 'px';
		panel.style.height = h + 'px';
		writePanelSize( w, h );
	}

	function writeState() {
		try {
			localStorage.setItem( STORE_KEY, JSON.stringify( state ) );
		} catch ( _e ) { /* quota / private mode — ignore */ }
	}

	// ── DOM construction ─────────────────────────────────────────────────────

	function ensureRoot() {
		rootEl = document.getElementById( ROOT_ID );
		if ( ! rootEl ) {
			rootEl = document.createElement( 'div' );
			rootEl.id = ROOT_ID;
			document.body.appendChild( rootEl );
		}
		rootEl.setAttribute( 'data-position', CFG.position || 'bottom-right' );
		rootEl.style.setProperty( '--hifi-accent', CFG.accent || '#0073aa' );
	}

	function buildBubble() {
		bubbleEl = document.createElement( 'button' );
		bubbleEl.type = 'button';
		bubbleEl.className = 'hifi-floating-bubble';
		bubbleEl.setAttribute( 'aria-label', CFG.title || 'Open chat' );
		bubbleEl.innerHTML =
			'<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
			'<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path>' +
			'</svg>' +
			'<span class="hifi-floating-dot" hidden></span>';
		bubbleEl.addEventListener( 'click', onBubbleClick );
		rootEl.appendChild( bubbleEl );
		unreadDotEl = bubbleEl.querySelector( '.hifi-floating-dot' );
	}

	function buildGreeting() {
		if ( ! CFG.greeting || state.greetingDismissed || state.open ) {
			return;
		}
		var delayMs = ( CFG.greetingDelaySec || 0 ) * 1000;
		if ( delayMs <= 0 ) {
			return;
		}
		greetingTimer = window.setTimeout( function () {
			if ( state.open ) return;
			greetingEl = document.createElement( 'div' );
			greetingEl.className = 'hifi-floating-greeting';
			greetingEl.setAttribute( 'role', 'button' );
			greetingEl.tabIndex = 0;
			greetingEl.innerHTML =
				'<span class="hifi-floating-greeting-text"></span>' +
				'<button type="button" class="hifi-floating-greeting-close" aria-label="Dismiss">×</button>';
			greetingEl.querySelector( '.hifi-floating-greeting-text' ).textContent = CFG.greeting;
			greetingEl.addEventListener( 'click', function ( e ) {
				if ( e.target && e.target.classList && e.target.classList.contains( 'hifi-floating-greeting-close' ) ) {
					dismissGreeting();
					return;
				}
				dismissGreeting();
				openPanel();
			} );
			rootEl.appendChild( greetingEl );
			// Trigger CSS transition.
			window.requestAnimationFrame( function () {
				greetingEl.classList.add( 'is-visible' );
			} );
		}, delayMs );
	}

	function dismissGreeting() {
		state.greetingDismissed = true;
		writeState();
		if ( greetingEl && greetingEl.parentNode ) {
			greetingEl.parentNode.removeChild( greetingEl );
			greetingEl = null;
		}
	}

	// ── Panel open / close ───────────────────────────────────────────────────

	function onBubbleClick() {
		dismissGreeting();
		if ( state.open ) {
			closePanel();
		} else {
			openPanel();
		}
	}

	function openPanel() {
		if ( isLoading ) {
			return;
		}
		if ( panelEl ) {
			showPanel();
			return;
		}
		isLoading = true;
		bubbleEl.classList.add( 'is-loading' );

		fetchLaunchUrl()
			.then( function ( url ) {
				isLoading = false;
				bubbleEl.classList.remove( 'is-loading' );
				mountPanel( url );
			} )
			.catch( function ( err ) {
				isLoading = false;
				bubbleEl.classList.remove( 'is-loading' );
				var msg = ( err && err.message ) || ( window.hifibotsSC2.errorText || 'Could not launch chat. Please try again.' );
				renderErrorPanel( msg );
			} );
	}

	function showPanel() {
		state.open = true;
		state.unread = 0;
		writeState();
		if ( panelEl ) panelEl.classList.add( 'is-open' );
		if ( unreadDotEl ) unreadDotEl.hidden = true;
		bubbleEl.classList.add( 'is-active' );
	}

	function closePanel() {
		state.open = false;
		writeState();
		if ( panelEl ) panelEl.classList.remove( 'is-open' );
		bubbleEl.classList.remove( 'is-active' );
	}

	function mountPanel( iframeSrc ) {
		var savedSize = readPanelSize();
		panelEl = document.createElement( 'div' );
		panelEl.className = 'hifi-floating-panel';
		panelEl.innerHTML = '<div class="hifi-floating-panel-body"></div>';

		iframeEl = document.createElement( 'iframe' );
		iframeEl.src = iframeSrc;
		iframeEl.title = CFG.title || 'Chat';
		iframeEl.setAttribute( 'allow', 'microphone; clipboard-write' );
		iframeEl.setAttribute( 'frameborder', '0' );
		iframeEl.className = 'hifi-floating-iframe';
		panelEl.querySelector( '.hifi-floating-panel-body' ).appendChild( iframeEl );

		rootEl.appendChild( panelEl );
		applyPanelSize( panelEl, savedSize.width, savedSize.height );
		// Allow CSS transition to engage.
		window.requestAnimationFrame( function () {
			showPanel();
		} );
	}

	function renderErrorPanel( message ) {
		panelEl = document.createElement( 'div' );
		panelEl.className = 'hifi-floating-panel hifi-floating-panel-error';
		panelEl.innerHTML =
			'<div class="hifi-floating-panel-header">' +
				'<span class="hifi-floating-panel-title">' + escapeText( CFG.title || 'Chat' ) + '</span>' +
				'<button type="button" class="hifi-floating-panel-close" aria-label="Close">×</button>' +
			'</div>' +
			'<div class="hifi-floating-panel-body">' +
				'<div class="hifi-floating-error">' +
					'<p></p>' +
					'<button type="button" class="hifi-floating-retry">Retry</button>' +
				'</div>' +
			'</div>';
		panelEl.querySelector( '.hifi-floating-error p' ).textContent = message;
		panelEl.querySelector( '.hifi-floating-panel-close' ).addEventListener( 'click', function () {
			closePanel();
			destroyPanel();
		} );
		panelEl.querySelector( '.hifi-floating-retry' ).addEventListener( 'click', function () {
			destroyPanel();
			openPanel();
		} );
		rootEl.appendChild( panelEl );
		window.requestAnimationFrame( showPanel );
	}

	function destroyPanel() {
		if ( panelEl && panelEl.parentNode ) {
			panelEl.parentNode.removeChild( panelEl );
		}
		panelEl  = null;
		iframeEl = null;
	}

	// ── Backend handshake ────────────────────────────────────────────────────

	function fetchLaunchUrl() {
		var body = 'action=hifibots_sc2_get_token&mode=floating';
		// Nonce proves the caller loaded a real page here. Without it the server
		// still answers, but on a much tighter per-IP budget.
		var nonce = ( window.hifibotsSC2Floating && window.hifibotsSC2Floating.nonce ) ||
			( window.hifibotsSC2 && window.hifibotsSC2.nonce );
		if ( nonce ) {
			body += '&nonce=' + encodeURIComponent( nonce );
		}
		return fetch( window.hifibotsSC2.ajaxUrl, {
			method:  'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body:    body,
			credentials: 'same-origin',
		} ).then( function ( r ) {
			if ( ! r.ok ) {
				throw new Error( 'HTTP ' + r.status );
			}
			return r.json();
		} ).then( function ( data ) {
			if ( ! data || ! data.success ) {
				var msg = ( data && data.data && data.data.message ) ? data.data.message : ( window.hifibotsSC2.errorText );
				throw new Error( msg || 'Could not launch chat.' );
			}
			var url = data.data && data.data.url ? String( data.data.url ) : '';
			if ( ! /^https?:\/\//.test( url ) ) {
				throw new Error( window.hifibotsSC2.errorText || 'Invalid response from server.' );
			}
			return url;
		} );
	}

	// ── postMessage protocol ─────────────────────────────────────────────────

	function onIframeMessage( event ) {
		if ( ! event || ! event.data || typeof event.data !== 'object' ) {
			return;
		}
		// Only accept messages from our own iframe element to be safe.
		if ( iframeEl && event.source !== iframeEl.contentWindow ) {
			return;
		}
		switch ( event.data.type ) {
			case 'hifi-floating-ready':
				event.source.postMessage( {
					type:    'hifi-floating-page-context',
					context: CFG.sendPageContext ? ( CFG.pageContext || null ) : null,
					accent:  CFG.accent || '#0073aa',
					title:   CFG.title || 'Chat',
				}, '*' );
				break;
			case 'hifi-floating-resize':
				if ( panelEl ) {
					if ( event.data.maximized ) {
						applyPanelSize(
							panelEl,
							Math.min( 720, window.innerWidth - 32 ),
							Math.max( 400, window.innerHeight - 80 )
						);
					} else {
						applyPanelSize(
							panelEl,
							parseInt( event.data.width, 10 ) || 380,
							parseInt( event.data.height, 10 ) || 620
						);
					}
				}
				break;
			case 'hifi-floating-close':
				closePanel();
				break;
			case 'hifi-floating-unread':
				if ( ! state.open ) {
					state.unread = Math.max( 0, parseInt( event.data.count, 10 ) || 0 );
					writeState();
					if ( unreadDotEl ) unreadDotEl.hidden = state.unread === 0;
				}
				break;
		}
	}

	// ── Util ─────────────────────────────────────────────────────────────────

	function escapeText( str ) {
		var d = document.createElement( 'div' );
		d.textContent = String( str || '' );
		return d.innerHTML;
	}

	// ── Boot ────────────────────────────────────────────────────────────────

	function init() {
		ensureRoot();
		buildBubble();
		buildGreeting();
		window.addEventListener( 'message', onIframeMessage, false );

		// If the user had it open on a prior page, reopen automatically.
		if ( state.open ) {
			openPanel();
		} else if ( state.unread > 0 && unreadDotEl ) {
			unreadDotEl.hidden = false;
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
