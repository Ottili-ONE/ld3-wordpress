/*
 * Admin JS for the LD3 Connector — mini dashboard.
 *
 * - "Re-check" (ld3Check): GET /wp-json/ld3/v1/check, updates the status label, runs every 25 s.
 * - "Connect to LD3" (ld3Connect): full-page redirect to the LD3 OIDC door.
 * - "Disconnect" (ld3Disconnect): POST /wp-json/ld3/v1/disconnect, then reload.
 */
( function () {
	'use strict';

	function apiGet( path, opts = {} ) {
		return fetch( '/wp-json/' + path, { headers: { Accept: 'application/json' }, ...opts } ).then( ( r ) => r.ok ? r.json() : { error: r.status } );
	}

	function setStatus( msg ) {
		const box = document.querySelector( '.ld3-status-label' );
		if ( box ) box.textContent = msg;
	}

	window.ld3Check = async function () {
		const btn = document.querySelector( '.ld3-check-btn' );
		if ( btn ) btn.disabled = true;
		setStatus( 'Checking…' );
		try {
			const res = await apiGet( 'ld3/v1/check' );
			if ( res.origin ) {
				setStatus( res.connected ? 'Connected — ' + res.origin : 'Not connected — ' + res.origin );
			} else {
				setStatus( 'Could not reach LD3' );
			}
		} catch { setStatus( 'Could not reach LD3' ); }
		finally { if ( btn ) btn.disabled = false; }
	};

	window.ld3Connect = function () {
		const btn = document.querySelector( '.ld3-connect-btn' );
		const url = btn && btn.dataset.origin ? btn.dataset.origin + '/v2/auth/oidc/login' : null;
		if ( url ) window.location.href = url;
	};

	window.ld3Disconnect = async function () {
		const res = await apiGet( 'ld3/v1/disconnect', { method: 'POST' } );
		if ( res.disconnected ) window.location.reload();
	};

	document.addEventListener( 'DOMContentLoaded', () => {
		if ( document.querySelector( '.ld3-check-btn' ) ) setInterval( window.ld3Check, 25000 );
		const check = document.querySelector( '.ld3-check-btn' );
		if ( check ) check.addEventListener( 'click', window.ld3Check );
		const connect = document.querySelector( '.ld3-connect-btn' );
		if ( connect ) connect.addEventListener( 'click', window.ld3Connect );
		const disconnect = document.querySelector( '.ld3-disconnect-btn' );
		if ( disconnect ) disconnect.addEventListener( 'click', window.ld3Disconnect );
	} );
}() );
