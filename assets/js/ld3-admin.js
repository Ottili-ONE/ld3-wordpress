/*
 * Admin JS for the LD3 Connector mini dashboard.
 *
 * Binds the connection-status checker to the dashboard button. The "Check connection" button
 * becomes busy while the AJAX probe runs and is restored afterwards.
 */
( function () {
	'use strict';

	const $ = window.jQuery;
	if ( ! $ ) return;

	function markStatus( text, cssClass ) {
		const box = document.querySelector( '.ld3-status-details' );
		if ( ! box ) {
			if ( window.alert ) window.alert( text );
			return;
		}
		box.innerHTML = '';
		const p = document.createElement( 'p' );
		p.className = cssClass || '';
		p.textContent = text || '';
		box.appendChild( p );
	}

	function checkConnection( btn ) {
		btn.prop( 'disabled', true ).addClass( 'busy' );
		const nonce = btn.data( 'nonce' );
		$.post(
			ajaxurl,
			{ action: 'ld3_check', _ajax_nonce: nonce },
			function ( response ) {
				btn.prop( 'disabled', false ).removeClass( 'busy' );
				if ( response && response.success ) {
					markStatus( response.message || '', response.connected ? 'ld3-status-ok' : 'ld3-status-err' );
				} else {
					markStatus( ( response && response.message ) || 'Checked.', 'ld3-status-err' );
				}
			},
			'json'
		);
	}

	$( document ).ready( function () {
		const $check = $( '.ld3-check-btn' );
		if ( $check.length ) {
			$check.click( function () { checkConnection( $( this ) ); } );
		}
	} );
}() );
