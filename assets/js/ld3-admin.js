/*
 * Admin JS for the LD3 Connector mini dashboard.
 * Uses localized ld3Connector { restBase, nonce, origin, connectUrl, i18n }.
 */
( function () {
	'use strict';
	const cfg = window.ld3Connector || {};
	const i18n = cfg.i18n || {};

	function api( path, opts = {} ) {
		const headers = Object.assign( { Accept: 'application/json' }, opts.headers || {} );
		if ( cfg.nonce ) headers['X-WP-Nonce'] = cfg.nonce;
		return fetch( ( cfg.restBase || '/wp-json/ld3/v1/' ) + path, Object.assign( {}, opts, { headers } ) )
			.then( ( r ) => r.ok ? r.json() : r.json().catch( () => ( { error: r.status } ) ) );
	}

	function setStatus( msg, cls ) {
		document.querySelectorAll( '.ld3-status-label' ).forEach( ( el ) => {
			el.textContent = msg;
			el.className = 'ld3-status-label' + ( cls ? ' ' + cls : '' );
		} );
	}

	async function check() {
		const btns = document.querySelectorAll( '.ld3-check-btn' );
		btns.forEach( ( b ) => ( b.disabled = true ) );
		setStatus( i18n.checking || 'Checking…' );
		try {
			const res = await api( 'check' );
			if ( res && res.origin ) {
				setStatus( res.connected ? ( i18n.connected || 'Connected' ) + ' — ' + res.origin : ( i18n.notConnected || 'Not connected' ) + ' — ' + res.origin, res.connected ? 'ld3-ok' : 'ld3-warn' );
			} else {
				setStatus( i18n.unreachable || 'Could not reach LD3', 'ld3-err' );
			}
		} catch ( e ) {
			setStatus( i18n.unreachable || 'Could not reach LD3', 'ld3-err' );
		} finally {
			btns.forEach( ( b ) => ( b.disabled = false ) );
		}
	}

	function connect( e ) {
		if ( e ) e.preventDefault();
		const url = cfg.connectUrl || ( ( e && e.currentTarget && e.currentTarget.dataset.origin ) ? e.currentTarget.dataset.origin + '/v2/auth/oidc/login' : null );
		if ( url ) window.location.href = url;
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '.ld3-check-btn' ).forEach( ( b ) => b.addEventListener( 'click', function ( e ) { e.preventDefault(); check(); } ) );
		document.querySelectorAll( '.ld3-connect-btn' ).forEach( ( b ) => b.addEventListener( 'click', connect ) );
		// Auto-poll on dashboard.
		if ( document.querySelector( '.ld3-check-btn' ) ) {
			check();
			setInterval( check, 30000 );
		}
	} );
}() );
