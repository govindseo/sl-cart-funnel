/* global jQuery, slcfAdmin, wp, tinymce */
/**
 * Visual email editor: blocks are edited on a live canvas.
 * Click a block to select it, drag blocks from the panel onto the email,
 * drag the grip to move. Settings live in the side panel.
 */
( function ( $ ) {
	'use strict';

	var $form = $( '#slf-email-form' );
	if ( ! $form.length ) {
		return;
	}
	var types = JSON.parse( $( '#slf-eb-types' ).text() || '{}' );
	var $input = $( '#slf-eb-blocks' );
	var blocks = [];
	try {
		blocks = JSON.parse( $input.val() || '[]' );
	} catch ( e ) {
		blocks = [];
	}
	var sel = -1;
	var history = [];
	var frame = document.getElementById( 'slf-ve-canvas' );
	var $frameWrap = $( '#slf-ve-frame' );
	var $tools = $( '#slf-ve-tools' );
	var $line = $( '#slf-ve-line' );
	var $drop = $( '#slf-ve-drop' );
	var $fields = $( '#slf-ve-fields' );
	var $layers = $( '#slf-ve-layers' );
	var noneHtml = $fields.html();

	var labels = {
		text: 'Text',
		src: 'Image',
		width: 'Width (%)',
		align: 'Align',
		size: 'Font size (px)',
		color: 'Text colour',
		bg: 'Background colour',
		url: 'Link',
		full: 'Full width',
		image: 'Show image',
		qty: 'Show quantity',
		price: 'Show price',
		total: 'Show total',
		height: 'Height (px)',
		alt: 'Alt text (for screen readers)',
		mode: 'Which products',
		ids: 'Products',
		count: 'How many',
		columns: 'Columns',
		button: 'Button text',
		code: 'HTML code',
		show: 'Show on',
		icons: 'Icon colour',
		name: 'Business name',
		address: 'Address',
		email: 'Support email',
		instagram: 'Instagram link',
		facebook: 'Facebook link',
		youtube: 'YouTube link',
		x: 'X (Twitter) link',
		linkedin: 'LinkedIn link',
		whatsapp: 'WhatsApp link or number',
		tiktok: 'TikTok link',
		unsub: 'Unsubscribe link',
		copy: 'Copyright line'
	};
	var checks = [ 'full', 'image', 'qty', 'price', 'total', 'unsub', 'copy' ];
	var socials = [ 'instagram', 'facebook', 'youtube', 'x', 'linkedin', 'whatsapp', 'tiktok' ];

	function esc( s ) {
		return String( s === undefined || s === null ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}
	function clone( o ) {
		return JSON.parse( JSON.stringify( o ) );
	}
	function label( b ) {
		return types[ b.type ] ? types[ b.type ].label : b.type;
	}
	function summary( b ) {
		var p = b.props || {};
		var t = p.text || p.name || '';
		if ( t ) {
			t = String( t ).replace( /<[^>]+>/g, '' );
			return t.length > 34 ? t.slice( 0, 34 ) + '...' : t;
		}
		if ( 'shop' === b.type ) {
			return { best: 'Best sellers', 'new': 'Newest', sale: 'On sale', manual: 'Picked products' }[ p.mode ] || '';
		}
		if ( 'html' === b.type ) {
			return p.code ? 'Custom HTML' : 'Empty';
		}
		if ( 'image' === b.type ) {
			return p.src ? p.src.split( '/' ).pop() : 'No image yet';
		}
		return '';
	}

	/* ---------- State ---------- */

	function snapshot() {
		history.push( JSON.stringify( blocks ) );
		if ( history.length > 50 ) {
			history.shift();
		}
		$( '#slf-ve-undo' ).prop( 'disabled', false );
	}
	function commit( keepFields ) {
		$input.val( JSON.stringify( blocks ) );
		layers();
		if ( ! keepFields ) {
			editPanel();
		}
		schedule();
	}
	function select( i, openTab ) {
		sel = i;
		editPanel();
		layers();
		mark();
		if ( openTab && i > -1 ) {
			tab( 'edit' );
		}
	}
	function add( type, at ) {
		snapshot();
		var b = { type: type, props: clone( types[ type ].props ) };
		if ( typeof at !== 'number' ) {
			// A footer band belongs at the bottom; everything else goes below the selection.
			at = 'band' !== type && sel > -1 ? sel + 1 : blocks.length;
		}
		blocks.splice( at, 0, b );
		sel = at;
		commit();
		tab( 'edit' );
	}
	function move( from, to ) {
		if ( from === to || from + 1 === to ) {
			return;
		}
		snapshot();
		var b = blocks.splice( from, 1 )[ 0 ];
		if ( to > from ) {
			to--;
		}
		blocks.splice( to, 0, b );
		sel = to;
		commit();
	}

	/* ---------- Side panel ---------- */

	function tab( name ) {
		$( '.slf-ve-tabs button' ).each( function () {
			$( this ).toggleClass( 'is-active', $( this ).data( 'tab' ) === name ).attr( 'aria-selected', $( this ).data( 'tab' ) === name ? 'true' : 'false' );
		} );
		$( '.slf-ve-pane' ).each( function () {
			$( this ).toggleClass( 'is-active', $( this ).data( 'pane-tab' ) === name );
		} );
	}
	$( '.slf-ve-tabs' ).on( 'click', 'button', function () {
		tab( $( this ).data( 'tab' ) );
	} );

	function layers() {
		$layers.empty();
		blocks.forEach( function ( b, i ) {
			var dev = b.props && b.props.show && 'all' !== b.props.show ? ' <em>' + ( 'desktop' === b.props.show ? 'Desktop' : 'Mobile' ) + '</em>' : '';
			$layers.append(
				'<li data-i="' + i + '" class="' + ( i === sel ? 'is-sel' : '' ) + '"><span class="slf-eb-ico slf-eb-ico-' + esc( b.type ) + '"></span>' +
				'<button type="button" class="slf-ve-layer"><strong>' + esc( label( b ) ) + dev + '</strong><span>' + esc( summary( b ) ) + '</span></button></li>'
			);
		} );
		if ( ! blocks.length ) {
			$layers.append( '<li class="slf-ve-empty">No blocks yet.</li>' );
		}
	}
	$layers.on( 'click', '.slf-ve-layer', function () {
		select( $( this ).closest( 'li' ).data( 'i' ), true );
		scrollToSel();
	} );
	if ( $.fn.sortable ) {
		$layers.sortable( {
			axis: 'y',
			items: 'li[data-i]',
			update: function () {
				snapshot();
				var next = [];
				var selBlock = blocks[ sel ];
				$layers.children( 'li[data-i]' ).each( function () {
					next.push( blocks[ $( this ).data( 'i' ) ] );
				} );
				blocks = next;
				sel = blocks.indexOf( selBlock );
				commit();
			}
		} );
	}

	function field( key, val, b ) {
		var id = 'slf-ve-f-' + key;
		var attr = 'data-k="' + key + '" id="' + id + '"';
		var lab = '<label for="' + id + '">' + esc( labels[ key ] || key ) + '</label>';
		var opts = function ( list ) {
			return Object.keys( list ).map( function ( k ) {
				return '<option value="' + k + '"' + ( String( k ) === String( val ) ? ' selected' : '' ) + '>' + list[ k ] + '</option>';
			} ).join( '' );
		};
		if ( 'align' === key ) {
			return '<div class="slf-ve-f">' + lab + '<select ' + attr + '>' + opts( { left: 'Left', center: 'Center', right: 'Right' } ) + '</select></div>';
		}
		if ( 'show' === key ) {
			return '<div class="slf-ve-f">' + lab + '<select ' + attr + '>' + opts( { all: 'Desktop and mobile', desktop: 'Desktop only', mobile: 'Mobile only' } ) + '</select></div>';
		}
		if ( 'icons' === key ) {
			return '<div class="slf-ve-f">' + lab + '<select ' + attr + '>' + opts( { w: 'White (dark band)', d: 'Dark (light band)' } ) + '</select></div>';
		}
		if ( 'mode' === key ) {
			return '<div class="slf-ve-f">' + lab + '<select ' + attr + '>' + opts( { best: 'Best sellers', 'new': 'Newest', sale: 'On sale', manual: 'Pick products' } ) + '</select></div>';
		}
		if ( 'columns' === key ) {
			return '<div class="slf-ve-f">' + lab + '<select ' + attr + '>' + opts( { 1: '1', 2: '2', 3: '3' } ) + '</select></div>';
		}
		if ( 'ids' === key ) {
			if ( 'manual' !== b.props.mode ) {
				return '';
			}
			return '<div class="slf-ve-f slf-ve-pick">' + lab +
				'<div class="slf-ve-chips" data-ids="' + esc( val ) + '"></div>' +
				'<input type="search" class="slf-ve-search" placeholder="Search products" aria-label="Search products" />' +
				'<div class="slf-ve-results"></div></div>';
		}
		if ( checks.indexOf( key ) > -1 ) {
			return '<div class="slf-ve-f slf-ve-check"><label><input type="checkbox" ' + attr + ( val ? ' checked' : '' ) + ' /> ' + esc( labels[ key ] ) + '</label></div>';
		}
		if ( 'code' === key ) {
			return '<div class="slf-ve-f">' + lab + '<textarea ' + attr + ' rows="12" class="slf-ve-code" spellcheck="false" placeholder="<div style=&quot;text-align:center&quot;>&#10;  <img src=&quot;https://.../animation.gif&quot; width=&quot;520&quot; alt=&quot;&quot; />&#10;</div>">' + esc( val ) + '</textarea>' +
				'<p class="description">Paste HTML from anywhere (an animated GIF, a banner, a table). It shows live on the left. Email apps ignore scripts and most CSS animations, so use GIFs for motion.</p></div>';
		}
		if ( 'text' === key || 'address' === key ) {
			return '<div class="slf-ve-f">' + lab + '<textarea ' + attr + ' rows="' + ( 'text' === key ? 5 : 3 ) + '">' + esc( val ) + '</textarea></div>';
		}
		if ( 'color' === key || 'bg' === key ) {
			var def = 'color' === key ? ( 'band' === b.type ? '#ffffff' : '#111827' ) : '#111827';
			return '<div class="slf-ve-f slf-ve-half">' + lab + '<span class="slf-ve-colorrow"><input type="color" ' + attr + ' value="' + esc( val || def ) + '" /><button type="button" class="button-link slf-ve-reset" data-k="' + key + '">Default</button></span></div>';
		}
		if ( 'src' === key ) {
			return '<div class="slf-ve-f">' + lab + '<span class="slf-ve-media"><input type="url" ' + attr + ' value="' + esc( val ) + '" placeholder="' + ( 'logo' === b.type ? 'Empty = your store logo' : 'https://' ) + '" /><button type="button" class="button slf-ve-pickimg">Choose</button></span></div>';
		}
		var num = typeof types[ b.type ].props[ key ] === 'number';
		var half = num ? ' slf-ve-half' : '';
		var ph = socials.indexOf( key ) > -1 ? ( 'whatsapp' === key ? '+91 98765 43210' : 'https://' ) : '';
		return '<div class="slf-ve-f' + half + '">' + lab + '<input type="' + ( num ? 'number' : 'text' ) + '" ' + attr + ' value="' + esc( val ) + '"' + ( ph ? ' placeholder="' + ph + '"' : '' ) + ' /></div>';
	}

	function editPanel() {
		if ( sel < 0 || ! blocks[ sel ] ) {
			$fields.html( noneHtml );
			return;
		}
		var b = blocks[ sel ];
		var t = types[ b.type ];
		var keys = Object.keys( t.props );
		var main = keys.filter( function ( k ) {
			return 'show' !== k && socials.indexOf( k ) < 0;
		} );
		var html = '<div class="slf-ve-head"><span class="slf-eb-ico slf-eb-ico-' + esc( b.type ) + '"></span><strong>' + esc( t.label ) + '</strong>' +
			'<button type="button" class="button-link slf-ve-close" aria-label="Close">Done</button></div>';
		html += main.map( function ( k ) {
			return field( k, b.props[ k ], b );
		} ).join( '' );
		if ( 'band' === b.type ) {
			html += '<h4>Social icons</h4><p class="description">Only filled links show an icon.</p>' + socials.map( function ( k ) {
				return field( k, b.props[ k ], b );
			} ).join( '' );
		}
		if ( ! main.length ) {
			html += '<p class="description">No settings for this block.</p>';
		}
		html += '<h4>Responsive</h4>' + field( 'show', b.props.show || 'all', b );
		html += '<div class="slf-ve-actions"><button type="button" class="button" data-act="copy">Duplicate</button> <button type="button" class="button slf-ve-delete" data-act="del">Remove block</button></div>';
		$fields.html( html );
		chips();
	}

	var focusSnap = false;
	$fields.on( 'focusin', '[data-k]', function () {
		if ( ! focusSnap ) {
			snapshot();
			focusSnap = true;
		}
	} ).on( 'focusout', '[data-k]', function () {
		focusSnap = false;
	} );
	$fields.on( 'input change', '[data-k]', function ( e ) {
		var $f = $( this );
		if ( $f.is( 'button' ) || sel < 0 ) {
			return;
		}
		var b = blocks[ sel ];
		var k = $f.data( 'k' );
		var v = $f.is( ':checkbox' ) ? ( $f.is( ':checked' ) ? 1 : 0 ) : $f.val();
		if ( typeof types[ b.type ].props[ k ] === 'number' && ! $f.is( ':checkbox' ) ) {
			v = parseInt( v, 10 ) || 0;
		}
		if ( $f.is( ':checkbox' ) || 'change' === e.type ) {
			snapshot();
		}
		b.props[ k ] = v;
		// The product picker only shows for "Pick products".
		commit( 'mode' !== k );
	} );
	$fields.on( 'click', '.slf-ve-reset', function () {
		snapshot();
		blocks[ sel ].props[ $( this ).data( 'k' ) ] = '';
		commit();
	} );
	$fields.on( 'click', '.slf-ve-close', function () {
		select( -1 );
		tab( 'add' );
	} );
	$fields.on( 'click', '.slf-ve-actions [data-act]', function () {
		act( $( this ).data( 'act' ) );
	} );
	$fields.on( 'click', '.slf-ve-pickimg', function () {
		var $in = $( this ).siblings( 'input' );
		if ( ! window.wp || ! wp.media ) {
			$in.trigger( 'focus' );
			return;
		}
		var media = wp.media( { title: 'Choose image', library: { type: 'image' }, multiple: false } );
		media.on( 'select', function () {
			var a = media.state().get( 'selection' ).first().toJSON();
			$in.val( a.sizes && a.sizes.large ? a.sizes.large.url : a.url ).trigger( 'change' );
		} );
		media.open();
	} );

	/* ---------- Product picker ---------- */

	var cache = {};
	function productAjax( data, done ) {
		$.post( slcfAdmin.ajax, $.extend( { action: 'slcf_email_products', nonce: slcfAdmin.nonce }, data ) ).done( function ( r ) {
			if ( r && r.success ) {
				r.data.forEach( function ( p ) {
					cache[ p.id ] = p;
				} );
				done( r.data );
			}
		} );
	}
	function ids() {
		return String( blocks[ sel ].props.ids || '' ).split( ',' ).filter( Boolean ).map( Number );
	}
	function chips() {
		var $c = $fields.find( '.slf-ve-chips' );
		if ( ! $c.length ) {
			return;
		}
		var list = ids();
		var missing = list.filter( function ( id ) {
			return ! cache[ id ];
		} );
		if ( missing.length ) {
			productAjax( { ids: missing.join( ',' ) }, chips );
		}
		$c.html( list.length ? list.map( function ( id ) {
			var p = cache[ id ] || { name: '#' + id, img: '' };
			return '<span class="slf-ve-chip" data-id="' + id + '">' + ( p.img ? '<img src="' + esc( p.img ) + '" alt="" />' : '' ) + esc( p.name ) + '<button type="button" aria-label="Remove">&times;</button></span>';
		} ).join( '' ) : '<span class="description">No products yet. Search below.</span>' );
		results( '' );
	}
	var searchTimer;
	function results( term ) {
		clearTimeout( searchTimer );
		searchTimer = setTimeout( function () {
			productAjax( { term: term }, function ( list ) {
				var have = ids();
				$fields.find( '.slf-ve-results' ).html( list.length ? list.map( function ( p ) {
					var on = have.indexOf( p.id ) > -1;
					return '<button type="button" class="slf-ve-res' + ( on ? ' is-on' : '' ) + '" data-id="' + p.id + '">' + ( p.img ? '<img src="' + esc( p.img ) + '" alt="" />' : '<span class="slf-ve-noimg"></span>' ) + '<span>' + esc( p.name ) + '<small>' + esc( p.price ) + '</small></span><b>' + ( on ? 'Added' : 'Add' ) + '</b></button>';
				} ).join( '' ) : '<p class="description">No products found.</p>' );
			} );
		}, term ? 250 : 0 );
	}
	$fields.on( 'input', '.slf-ve-search', function () {
		results( $( this ).val() );
	} );
	function setIds( list ) {
		snapshot();
		blocks[ sel ].props.ids = list.join( ',' );
		if ( list.length ) {
			blocks[ sel ].props.count = Math.max( list.length, 1 );
		}
		commit( true );
		chips();
	}
	$fields.on( 'click', '.slf-ve-res', function () {
		var id = $( this ).data( 'id' );
		var list = ids();
		var at = list.indexOf( id );
		if ( at > -1 ) {
			list.splice( at, 1 );
		} else {
			list.push( id );
		}
		setIds( list );
	} );
	$fields.on( 'click', '.slf-ve-chip button', function () {
		var id = $( this ).parent().data( 'id' );
		setIds( ids().filter( function ( x ) {
			return x !== id;
		} ) );
	} );

	/* ---------- Canvas ---------- */

	function doc() {
		return frame && frame.contentDocument;
	}
	function rows() {
		var d = doc();
		return d ? Array.prototype.slice.call( d.querySelectorAll( 'tr[data-slf-i]' ) ) : [];
	}
	function rowFor( i ) {
		var d = doc();
		return d ? d.querySelector( 'tr[data-slf-i="' + i + '"]' ) : null;
	}
	function frameOffset() {
		return { top: frame.offsetTop, left: frame.offsetLeft };
	}
	function mark() {
		rows().forEach( function ( r ) {
			r.classList.toggle( 'slf-sel', Number( r.getAttribute( 'data-slf-i' ) ) === sel );
		} );
		var r = rowFor( sel );
		if ( ! r || sel < 0 ) {
			$tools.prop( 'hidden', true );
			return;
		}
		var rect = r.getBoundingClientRect();
		var off = frameOffset();
		$tools.find( '.slf-ve-tname' ).text( label( blocks[ sel ] ) );
		$tools.prop( 'hidden', false ).css( {
			top: Math.max( 0, off.top + rect.top - 30 ),
			left: off.left + rect.left
		} );
	}
	function scrollToSel() {
		var r = rowFor( sel );
		if ( r ) {
			var top = $( frame ).offset().top + r.getBoundingClientRect().top - 120;
			window.scrollTo( { top: top, behavior: 'smooth' } );
		}
	}
	function fit() {
		var d = doc();
		if ( d && d.documentElement ) {
			frame.style.height = Math.max( 400, d.documentElement.scrollHeight ) + 'px';
		}
	}
	function bindCanvas() {
		var d = doc();
		if ( ! d ) {
			return;
		}
		fit();
		mark();
		d.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			var r = e.target.closest ? e.target.closest( 'tr[data-slf-i]' ) : null;
			if ( r ) {
				select( Number( r.getAttribute( 'data-slf-i' ) ), true );
			} else {
				select( -1 );
			}
		} );
		Array.prototype.forEach.call( d.images, function ( img ) {
			img.addEventListener( 'load', function () {
				fit();
				mark();
			} );
		} );
		// Empty email: big drop target.
		if ( ! blocks.length ) {
			var tbl = d.querySelector( '.slf-card' );
			if ( tbl ) {
				tbl.insertAdjacentHTML( 'beforeend', '<tr><td style="padding:60px 24px;text-align:center;color:#8c8f94;font-size:14px;border:2px dashed #c3c4c7;border-radius:8px;">Drag blocks here from the left panel</td></tr>' );
				fit();
			}
		}
	}
	frame.addEventListener( 'load', bindCanvas );

	var timer;
	var req = 0;
	function body() {
		if ( window.tinymce && tinymce.get( 'slcf_email_body' ) && ! tinymce.get( 'slcf_email_body' ).isHidden() ) {
			return tinymce.get( 'slcf_email_body' ).getContent();
		}
		return $( '#slcf_email_body' ).val();
	}
	function design() {
		return $form.find( 'input[name="design"]:checked' ).val() || 'woo';
	}
	function render() {
		var builder = 'builder' === design();
		var data = {
			action: 'slcf_email_preview',
			nonce: slcfAdmin.nonce,
			context: $form.data( 'context' ) || '',
			design: design(),
			editor: builder ? 1 : 0,
			blocks: $input.val(),
			body: body(),
			heading: $form.find( '[name="heading"]' ).val(),
			preheader: $form.find( '[name="preheader"]' ).val(),
			coupon: $form.find( '[name="coupon"]' ).is( ':checked' ) ? 1 : 0,
			coupon_type: $form.find( '[name="coupon_type"]' ).val(),
			coupon_value: $form.find( '[name="coupon_value"]' ).val(),
			coupon_days: $form.find( '[name="coupon_days"]' ).val()
		};
		$form.find( '[name^="style["]' ).each( function () {
			data[ this.name ] = $( this ).val();
		} );
		var n = ++req;
		$.post( slcfAdmin.ajax, data ).done( function ( r ) {
			if ( n !== req || ! r || ! r.success ) {
				return;
			}
			if ( builder ) {
				// Keep the height while the new version loads so the page does not jump.
				frame.style.minHeight = frame.style.height;
				frame.srcdoc = r.data.html;
				setTimeout( function () {
					frame.style.minHeight = '';
				}, 400 );
			} else if ( document.getElementById( 'slf-eb-preview' ) ) {
				document.getElementById( 'slf-eb-preview' ).srcdoc = r.data.html;
			}
		} );
	}
	function schedule() {
		clearTimeout( timer );
		timer = setTimeout( render, 300 );
	}

	/* Floating toolbar and actions. */
	function act( a ) {
		if ( sel < 0 ) {
			return;
		}
		if ( 'up' === a && sel > 0 ) {
			move( sel, sel - 1 );
		} else if ( 'down' === a && sel < blocks.length - 1 ) {
			move( sel, sel + 2 );
		} else if ( 'copy' === a ) {
			snapshot();
			blocks.splice( sel + 1, 0, clone( blocks[ sel ] ) );
			sel++;
			commit();
		} else if ( 'del' === a ) {
			snapshot();
			blocks.splice( sel, 1 );
			sel = -1;
			commit();
			tab( 'add' );
		}
	}
	$tools.on( 'click', 'button', function () {
		act( $( this ).data( 'act' ) );
	} );
	$( '#slf-ve-undo' ).on( 'click', function () {
		if ( ! history.length ) {
			return;
		}
		blocks = JSON.parse( history.pop() );
		sel = sel < blocks.length ? sel : -1;
		$( this ).prop( 'disabled', ! history.length );
		commit();
	} );
	$( document ).on( 'keydown', function ( e ) {
		var tag = ( e.target.tagName || '' ).toLowerCase();
		if ( ( e.ctrlKey || e.metaKey ) && 'z' === e.key.toLowerCase() && [ 'input', 'textarea', 'select' ].indexOf( tag ) < 0 && history.length ) {
			e.preventDefault();
			$( '#slf-ve-undo' ).trigger( 'click' );
		}
	} );

	/* ---------- Drag and drop onto the canvas ---------- */

	var drag = null;
	function dropIndex( clientY ) {
		var fr = frame.getBoundingClientRect();
		var y = clientY - fr.top;
		var list = rows();
		for ( var k = 0; k < list.length; k++ ) {
			var r = list[ k ].getBoundingClientRect();
			if ( y < r.top + r.height / 2 ) {
				return { at: Number( list[ k ].getAttribute( 'data-slf-i' ) ), y: r.top };
			}
		}
		if ( list.length ) {
			var last = list[ list.length - 1 ].getBoundingClientRect();
			return { at: blocks.length, y: last.bottom };
		}
		return { at: 0, y: 40 };
	}
	function startDrag( e, data ) {
		drag = data;
		var dt = e.originalEvent.dataTransfer;
		dt.effectAllowed = data.type ? 'copy' : 'move';
		dt.setData( 'text/plain', data.type || 'move' );
		// Overlay so the iframe does not swallow drag events.
		setTimeout( function () {
			$drop.prop( 'hidden', false );
		}, 0 );
	}
	function endDrag() {
		drag = null;
		$drop.prop( 'hidden', true );
		$line.prop( 'hidden', true );
	}
	$( '.slf-ve-palette' ).on( 'click', '.slf-eb-add', function () {
		add( $( this ).data( 'type' ) );
		setTimeout( scrollToSel, 500 );
	} ).on( 'dragstart', '.slf-eb-add', function ( e ) {
		startDrag( e, { type: $( this ).data( 'type' ) } );
	} ).on( 'dragend', '.slf-eb-add', endDrag );
	$tools.on( 'dragstart', '.slf-ve-grip', function ( e ) {
		startDrag( e, { from: sel } );
	} ).on( 'dragend', '.slf-ve-grip', endDrag );
	$drop.on( 'dragover', function ( e ) {
		if ( ! drag ) {
			return;
		}
		e.preventDefault();
		var d = dropIndex( e.originalEvent.clientY );
		var off = frameOffset();
		var fr = frame.getBoundingClientRect();
		var card = doc() && doc().querySelector( '.slf-card' );
		var cr = card ? card.getBoundingClientRect() : { left: 0, width: fr.width };
		$line.prop( 'hidden', false ).css( { top: off.top + d.y - 2, left: off.left + cr.left, width: cr.width } );
	} ).on( 'dragleave', function () {
		$line.prop( 'hidden', true );
	} ).on( 'drop', function ( e ) {
		if ( ! drag ) {
			return;
		}
		e.preventDefault();
		var d = dropIndex( e.originalEvent.clientY );
		var data = drag;
		endDrag();
		if ( data.type ) {
			add( data.type, d.at );
		} else {
			move( data.from, d.at );
		}
	} );

	/* ---------- Device and design ---------- */

	$form.on( 'change', 'input[name="_ve"]', function () {
		$frameWrap.toggleClass( 'is-mobile', 'mobile' === $( this ).val() );
		setTimeout( function () {
			fit();
			mark();
		}, 50 );
	} );
	$form.on( 'change', 'input[name="_pv"]', function () {
		$( '.slf-eb-frame' ).toggleClass( 'is-mobile', 'mobile' === $( this ).val() );
	} );
	$( window ).on( 'resize', function () {
		fit();
		mark();
	} );

	function mode() {
		var m = design();
		$( '.slf-design-pane' ).each( function () {
			$( this ).toggle( ( ' ' + $( this ).data( 'pane' ) + ' ' ).indexOf( ' ' + m + ' ' ) > -1 );
		} );
		schedule();
	}
	$form.on( 'change', 'input[name="design"]', mode );
	$form.on( 'input change', '[name="heading"], [name="preheader"], [name="coupon"], [name="coupon_type"], [name="coupon_value"], [name="coupon_days"], [name^="style["], #slcf_email_body', schedule );
	$form.find( '.slf-color' ).each( function () {
		if ( $.fn.wpColorPicker ) {
			$( this ).wpColorPicker( { change: schedule, clear: schedule } );
		}
	} );
	$( document ).on( 'tinymce-editor-init', function ( e, ed ) {
		if ( 'slcf_email_body' === ed.id ) {
			ed.on( 'keyup change', schedule );
		}
	} );

	layers();
	mode();
}( jQuery ) );
