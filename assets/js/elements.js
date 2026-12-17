/* SL Cart Funnel - page elements (evergreen countdown) */
( function () {
	'use strict';
	function pad( n ) { return ( n < 10 ? '0' : '' ) + n; }
	function store( k, v ) {
		try {
			if ( v === undefined ) { return window.localStorage.getItem( k ); }
			window.localStorage.setItem( k, v );
		} catch ( e ) {}
		return null;
	}
	document.querySelectorAll( '.slf-countdown' ).forEach( function ( el ) {
		var key = el.getAttribute( 'data-key' );
		var end = parseInt( store( key ) || '0', 10 );
		if ( ! end || end < Date.now() - 864e5 ) {
			end = Date.now() + parseInt( el.getAttribute( 'data-minutes' ), 10 ) * 60000;
			store( key, String( end ) );
		}
		var h = el.querySelector( '[data-u="h"]' ), m = el.querySelector( '[data-u="m"]' ), s = el.querySelector( '[data-u="s"]' );
		function tick() {
			var left = Math.max( 0, end - Date.now() );
			var t = Math.floor( left / 1000 );
			h.textContent = pad( Math.floor( t / 3600 ) );
			m.textContent = pad( Math.floor( ( t % 3600 ) / 60 ) );
			s.textContent = pad( t % 60 );
			if ( left <= 0 ) {
				el.classList.add( 'is-expired' );
				el.querySelector( '.slf-countdown-label' ).textContent = el.getAttribute( 'data-expired' );
				return;
			}
			setTimeout( tick, 1000 );
		}
		tick();
	} );
} )();
