/* SL Cart Funnel - admin */
( function ( $ ) {
	'use strict';

	// Confirm dangerous links.
	$( document ).on( 'click', '[data-confirm]', function ( e ) {
		if ( ! window.confirm( slcfAdmin.confirm ) ) {
			e.preventDefault();
		}
	} );

	// Show / hide toggles.
	$( document ).on( 'click', '[data-slf-toggle]', function () {
		var $t = $( $( this ).data( 'slf-toggle' ) );
		$t.prop( 'hidden', ! $t.prop( 'hidden' ) );
	} );

	// "More" menus.
	$( document ).on( 'click', '.slf-more-btn', function ( e ) {
		e.stopPropagation();
		var $m = $( this ).closest( '.slf-more' );
		$( '.slf-more' ).not( $m ).removeClass( 'is-open' );
		$m.toggleClass( 'is-open' );
	} );
	$( document ).on( 'click', function () {
		$( '.slf-more' ).removeClass( 'is-open' );
	} );

	// Copy helpers.
	function copy( text, $el ) {
		var done = function () {
			$el.addClass( 'is-copied' );
			setTimeout( function () {
				$el.removeClass( 'is-copied' );
			}, 1200 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text ).then( done );
		} else {
			var $tmp = $( '<textarea>' ).val( text ).appendTo( 'body' ).trigger( 'select' );
			document.execCommand( 'copy' );
			$tmp.remove();
			done();
		}
	}
	$( document ).on( 'click', '.slf-code', function () {
		copy( $( this ).text(), $( this ) );
	} );
	// Campaign audience: show the right options and the number of people.
	var $aud = $( '#slf-aud' );
	if ( $aud.length ) {
		var $f = $aud.closest( 'form' );
		var audTimer;
		var count = function () {
			var a = $aud.val();
			$f.find( '.slf-aud-opt' ).each( function () {
				$( this ).toggle( ( ' ' + $( this ).data( 'for' ) + ' ' ).indexOf( ' ' + a + ' ' ) > -1 );
			} );
			clearTimeout( audTimer );
			audTimer = setTimeout( function () {
				$( '#slf-aud-n' ).text( '...' );
				$.post( slcfAdmin.ajax, {
					action: 'slcf_mail_count',
					nonce: slcfAdmin.nonce,
					audience: a,
					product: $f.find( '[name="product"]' ).val(),
					days: $f.find( '[name="days"]' ).val(),
					optin: $f.find( '[name="optin"]' ).is( ':checked' ) ? 1 : 0
				} ).done( function ( r ) {
					$( '#slf-aud-n' ).text( r && r.success ? r.data.n : '?' );
				} );
			}, 300 );
		};
		$f.on( 'change input', '#slf-aud, [name="product"], [name="days"], [name="optin"]', count );
		count();
	}

	$( document ).on( 'click', '.slf-click-row', function ( e ) {
		if ( $( e.target ).closest( 'a, button, input, select' ).length ) {
			return;
		}
		window.location.href = $( this ).data( 'href' );
	} );

	$( document ).on( 'click', '.slf-row-toggle', function () {
		var $b = $( this );
		var $row = $( '#' + $b.attr( 'aria-controls' ) );
		var open = 'true' === $b.attr( 'aria-expanded' );
		$b.attr( 'aria-expanded', open ? 'false' : 'true' ).text( open ? $b.data( 'show' ) || 'Details' : $b.data( 'hide' ) || 'Hide' );
		$row.prop( 'hidden', open );
	} );

	$( document ).on( 'click', '.slf-copy', function () {
		copy( $( this ).data( 'copy' ), $( this ) );
	} );

	// Sortable steps.
	$( function () {
		var $list = $( '.slf-steps' );
		if ( $list.length && $.fn.sortable ) {
			$list.sortable( {
				handle: '.slf-handle',
				items: '> .slf-step',
				placeholder: 'slf-step-placeholder',
				update: function () {
					var order = $list.children( '.slf-step' ).map( function () {
						return $( this ).data( 'id' );
					} ).get();
					$list.children( '.slf-step' ).each( function ( i ) {
						$( this ).find( '.slf-step-num' ).text( i + 1 );
					} );
					$.post( slcfAdmin.ajax, {
						action: 'slcf_reorder_steps',
						nonce: slcfAdmin.nonce,
						funnel: $list.data( 'funnel' ),
						order: order,
					} );
				},
			} );
		}
	} );

	// Meta box tabs.
	$( document ).on( 'click', '.slf-meta-tabs a', function ( e ) {
		e.preventDefault();
		var $a = $( this );
		$a.addClass( 'is-active' ).siblings().removeClass( 'is-active' );
		$( '.slf-meta-panel' ).attr( 'hidden', true );
		$( $a.attr( 'href' ) ).removeAttr( 'hidden' );
	} );

	// Repeatable rows.
	$( document ).on( 'click', '.slf-add-row', function () {
		var target = $( this ).data( 'target' );
		var tpl = $( '.slf-tpl-' + target ).html();
		var idx = 'n' + Date.now();
		var $html = $( tpl.replace( /__i__/g, idx ) );
		var $box = $( '[data-repeat="' + target + '"]' );
		( $box.is( 'table' ) ? $box.find( 'tbody' ) : $box ).append( $html );
		$html.find( '.slf-lazy' ).removeClass( 'slf-lazy' );
		$( document.body ).trigger( 'wc-enhanced-select-init' );
		$html.find( '.slf-color' ).wpColorPicker();
	} );
	$( document ).on( 'click', '.slf-remove-row', function () {
		$( this ).closest( 'tr, .slf-bump-card' ).remove();
	} );

	// Next-step URL field.
	function syncNext( $sel ) {
		$sel.siblings( '.slf-next-url' ).toggle( 'url' === $sel.val() );
	}
	$( document ).on( 'change', '.slf-next-select select', function () {
		syncNext( $( this ) );
	} );

	$( function () {
		$( '.slf-next-select select' ).each( function () {
			syncNext( $( this ) );
		} );
		$( '.slf-color' ).not( 'template .slf-color' ).each( function () {
			if ( ! $( this ).closest( 'template' ).length ) {
				$( this ).wpColorPicker();
			}
		} );
		if ( window.location.hash === '#slf-step-settings' ) {
			var $box = $( '#slf-step-settings' );
			if ( $box.length ) {
				$( 'html, body' ).animate( { scrollTop: $box.offset().top - 60 }, 300 );
			}
		}
	} );
} )( jQuery );
