/* SL Cart Funnel - checkout interactions */
( function ( $ ) {
	'use strict';
	if ( typeof slcfCheckout === 'undefined' ) {
		return;
	}
	var S = slcfCheckout;
	var preShown = ! S.preOffer;
	var url = function ( ep ) {
		return S.ajax.toString().replace( '%%endpoint%%', ep );
	};
	var refresh = function () {
		$( document.body ).trigger( 'update_checkout' );
	};
	var busy = function ( $el, on ) {
		$el.toggleClass( 'slf-busy', !! on );
	};

	// Order bumps.
	$( document.body ).on( 'change', '.slf-bump-check', function () {
		var $cb = $( this );
		var $box = $cb.closest( '.slf-bump' );
		busy( $box, true );
		$box.toggleClass( 'is-checked', $cb.is( ':checked' ) );
		$.post( url( 'slcf_toggle_bump' ), {
			nonce: S.nonce,
			step: S.stepId,
			bump: $cb.data( 'bump' ),
			checked: $cb.is( ':checked' ) ? 1 : 0,
		} ).always( function () {
			busy( $box, false );
			refresh();
		} );
	} );

	// Product options.
	function updateOption( data ) {
		var $wrap = $( '.slf-product-options-wrap' );
		busy( $wrap, true );
		data.nonce = S.nonce;
		data.step = S.stepId;
		$.post( url( 'slcf_update_option' ), data )
			.done( function ( res ) {
				if ( res && res.success && res.data && res.data.html ) {
					$wrap.html( res.data.html );
				}
			} )
			.always( function () {
				busy( $wrap, false );
				refresh();
			} );
	}
	$( document.body ).on( 'change', '.slf-product-options input[type=radio]', function () {
		updateOption( { idx: $( this ).val(), op: 'select', qty: $( this ).closest( '.slf-option' ).find( '.slf-option-qty' ).val() || 1 } );
	} );
	$( document.body ).on( 'change', '.slf-product-options input[type=checkbox]', function () {
		updateOption( { idx: $( this ).val(), op: $( this ).is( ':checked' ) ? 'add' : 'remove', qty: $( this ).closest( '.slf-option' ).find( '.slf-option-qty' ).val() || 1 } );
	} );
	$( document.body ).on( 'change', '.slf-option-qty', function () {
		var $opt = $( this ).closest( '.slf-option' );
		if ( $opt.find( 'input[type=radio], input[type=checkbox]' ).is( ':checked' ) ) {
			updateOption( { idx: $( this ).data( 'idx' ), op: 'qty', qty: $( this ).val() } );
		}
	} );
	$( document.body ).on( 'click', '.slf-option-qty', function ( e ) {
		e.stopPropagation();
	} );

	// Pre-checkout offer popup.
	var $modal = $( '#slf-pre-offer' );
	function closeModal() {
		$modal.attr( 'hidden', true );
		$( 'body' ).removeClass( 'slf-modal-open' );
	}
	function submitCheckout() {
		$( 'form.checkout' ).trigger( 'submit' );
	}
	$( 'form.checkout' ).on( 'checkout_place_order', function () {
		if ( preShown || ! $modal.length ) {
			return true;
		}
		preShown = true;
		$modal.removeAttr( 'hidden' );
		$( 'body' ).addClass( 'slf-modal-open' );
		$modal.find( '.slf-pre-accept' ).trigger( 'focus' );
		return false;
	} );
	$modal.on( 'click', '.slf-pre-reject', function () {
		closeModal();
		submitCheckout();
	} );
	$modal.on( 'click', '.slf-pre-accept', function () {
		var $btn = $( this ).prop( 'disabled', true );
		$.post( url( 'slcf_pre_offer' ), { nonce: S.nonce, step: S.stepId } ).always( function () {
			closeModal();
			$btn.prop( 'disabled', false );
			$( document.body ).one( 'updated_checkout', submitCheckout );
			refresh();
		} );
	} );
	$( document ).on( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! $modal.is( '[hidden]' ) ) {
			closeModal();
		}
	} );

	// Multi-step layout.
	$( function () {
		if ( 'multistep' !== S.layout ) {
			return;
		}
		var $form = $( 'form.checkout' );
		var $details = $form.find( '#customer_details' );
		if ( ! $details.length ) {
			return;
		}
		var $review = $form.find( '#order_review_heading, #order_review, .slf-bump' ).not( $details.find( '*' ) );
		var $nav = $( '<ol class="slf-steps-nav"><li class="is-active">' + S.i18n.info + '</li><li>' + S.i18n.payment + '</li></ol>' );
		$form.before( $nav );
		var $next = $( '<p class="slf-step-actions"><button type="button" class="slf-button slf-go-payment">' + S.i18n.next + '</button></p>' );
		var $back = $( '<p class="slf-step-actions"><a href="#" class="slf-link slf-go-back">' + S.i18n.back + '</a></p>' );
		$details.after( $next );
		$form.find( '#order_review' ).after( $back );
		$review.hide();
		$back.hide();

		function go( step ) {
			var payment = 2 === step;
			$details.toggle( ! payment );
			$next.toggle( ! payment );
			$review.toggle( payment );
			$back.toggle( payment );
			$nav.find( 'li' ).removeClass( 'is-active' ).eq( payment ? 1 : 0 ).addClass( 'is-active' );
			$( 'html, body' ).animate( { scrollTop: $nav.offset().top - 40 }, 200 );
		}
		$next.on( 'click', 'button', function () {
			var ok = true;
			$details.find( '.validate-required:visible' ).each( function () {
				var $row = $( this );
				var $in = $row.find( 'input, select, textarea' ).first();
				var empty = $in.is( ':checkbox' ) ? ! $in.is( ':checked' ) : ! $.trim( $in.val() || '' );
				$row.toggleClass( 'woocommerce-invalid woocommerce-invalid-required-field', empty );
				if ( empty ) {
					ok = false;
				}
			} );
			if ( ! ok ) {
				window.alert( S.i18n.required );
				return;
			}
			go( 2 );
		} );
		$back.on( 'click', 'a', function ( e ) {
			e.preventDefault();
			go( 1 );
		} );
		// If WooCommerce shows errors, return to step 1 when they concern the details.
		$( document.body ).on( 'checkout_error', function () {
			if ( $details.find( '.woocommerce-invalid' ).length ) {
				go( 1 );
			}
		} );
	} );
} )( jQuery );
