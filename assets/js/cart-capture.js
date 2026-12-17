/* SL Cart Funnel - abandoned cart capture */
( function ( $ ) {
	'use strict';
	if ( typeof slcfCart === 'undefined' ) {
		return;
	}
	var timer = null;
	var optedOut = false;
	var url = function ( ep ) {
		return slcfCart.ajax.toString().replace( '%%endpoint%%', ep );
	};
	var val = function ( sel ) {
		var $el = $( sel ).first();
		return $el.length ? $.trim( $el.val() || '' ) : '';
	};
	var emailOk = function ( e ) {
		return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( e );
	};

	function collect() {
		var fields = {};
		$( 'form.checkout, form.wc-block-checkout__form' ).find( 'input, select, textarea' ).each( function () {
			var name = this.name || this.id || '';
			name = name.replace( /-/g, '_' );
			if ( /^(billing|shipping)_[a-z0-9_]+$/.test( name ) && this.type !== 'password' && this.type !== 'checkbox' ) {
				fields[ name ] = $( this ).val();
			}
		} );
		return {
			email: val( '#billing_email' ) || val( '#email' ),
			phone: val( '#billing_phone' ) || val( '#billing-phone' ) || val( '#shipping-phone' ),
			first_name: val( '#billing_first_name' ) || val( '#billing-first_name' ) || val( '#shipping-first_name' ),
			last_name: val( '#billing_last_name' ) || val( '#billing-last_name' ) || val( '#shipping-last_name' ),
			fields: fields,
		};
	}

	function save() {
		if ( optedOut ) {
			return;
		}
		var data = collect();
		var digits = ( data.phone || '' ).replace( /\D/g, '' );
		if ( ! emailOk( data.email ) && digits.length < 7 ) {
			return;
		}
		data.nonce = slcfCart.nonce;
		data.url = window.location.href;
		$.post( url( 'slcf_capture_cart' ), data );
	}

	function schedule() {
		clearTimeout( timer );
		timer = setTimeout( save, 1200 );
	}

	$( document.body ).on( 'change blur', '#billing_email, #email, #billing_phone, #billing-phone, #shipping-phone, #billing_first_name, #billing_last_name, #billing-first_name, #billing-last_name', schedule );
	$( document.body ).on( 'updated_checkout', schedule );

	// GDPR notice under the email field.
	$( function () {
		if ( ! slcfCart.gdpr ) {
			return;
		}
		var $target = $( '#billing_email_field' );
		if ( ! $target.length ) {
			return;
		}
		var $note = $( '<p class="slf-gdpr-note"></p>' ).text( slcfCart.gdprText + ' ' );
		var $link = $( '<a href="#" class="slf-gdpr-optout"></a>' ).text( slcfCart.noThanks );
		$note.append( $link );
		$target.append( $note );
		$link.on( 'click', function ( e ) {
			e.preventDefault();
			optedOut = true;
			$.post( url( 'slcf_cart_optout' ), { nonce: slcfCart.nonce } );
			$note.remove();
		} );
	} );
} )( jQuery );
