/* SL Cart Funnel: interactive report chart. Tick a box to show a line, untick to hide it. */
( function () {
	var COLORS = [ '#1a8cff', '#0891b2', '#16a34a', '#9333ea', '#ea580c', '#0d9488', '#dc2626', '#ca8a04', '#db2777', '#4f46e5', '#65a30d', '#475569' ];
	var NS = 'http://www.w3.org/2000/svg';

	function el( tag, attrs, parent ) {
		var n = document.createElementNS( NS, tag );
		for ( var k in attrs ) {
			n.setAttribute( k, attrs[ k ] );
		}
		if ( parent ) {
			parent.appendChild( n );
		}
		return n;
	}
	function nice( max ) {
		if ( max <= 0 ) {
			return 1;
		}
		var p = Math.pow( 10, Math.floor( Math.log10( max ) ) );
		var f = max / p;
		return ( f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10 ) * p;
	}
	function fmt( v, type, cur ) {
		var n = Math.round( v * 100 ) / 100;
		var s = n.toLocaleString( undefined, { maximumFractionDigits: type === 'money' ? 2 : 0 } );
		return type === 'money' ? cur + s : s;
	}
	function short( v, type, cur ) {
		var a = Math.abs( v ), s;
		if ( a >= 1e7 ) {
			s = ( v / 1e7 ).toFixed( 1 ).replace( /\.0$/, '' ) + 'Cr';
		} else if ( a >= 1e5 ) {
			s = ( v / 1e5 ).toFixed( 1 ).replace( /\.0$/, '' ) + 'L';
		} else if ( a >= 1e3 ) {
			s = ( v / 1e3 ).toFixed( 1 ).replace( /\.0$/, '' ) + 'k';
		} else {
			s = String( Math.round( v * 10 ) / 10 );
		}
		return type === 'money' ? cur + s : s;
	}

	function init( root ) {
		var cfg = JSON.parse( root.getAttribute( 'data-slf-report' ) );
		var store = 'slcfReport:' + cfg.series.map( function ( s ) { return s.key; } ).join( ',' );
		try {
			var saved = JSON.parse( window.localStorage.getItem( store ) || 'null' );
			if ( saved ) {
				cfg.series.forEach( function ( s ) { s.on = saved.indexOf( s.key ) > -1; } );
			}
		} catch ( e ) {}

		var toggles = root.querySelector( '.slf-report-toggles' );
		var canvas = root.querySelector( '.slf-report-canvas' );
		cfg.series.forEach( function ( s, i ) {
			s.color = COLORS[ i % COLORS.length ];
			var lab = document.createElement( 'label' );
			lab.className = 'slf-report-toggle' + ( s.on ? ' is-on' : '' );
			lab.style.setProperty( '--c', s.color );
			var cb = document.createElement( 'input' );
			cb.type = 'checkbox';
			cb.checked = !! s.on;
			cb.addEventListener( 'change', function () {
				s.on = cb.checked;
				lab.classList.toggle( 'is-on', s.on );
				try {
					window.localStorage.setItem( store, JSON.stringify( cfg.series.filter( function ( x ) { return x.on; } ).map( function ( x ) { return x.key; } ) ) );
				} catch ( e ) {}
				draw();
			} );
			var name = document.createElement( 'span' );
			name.className = 'slf-report-name';
			name.textContent = s.label;
			var tot = document.createElement( 'strong' );
			tot.textContent = fmt( s.total, s.type, cfg.currency );
			lab.appendChild( cb );
			lab.appendChild( name );
			lab.appendChild( tot );
			toggles.appendChild( lab );
		} );

		var tip = document.createElement( 'div' );
		tip.className = 'slf-report-tip';
		tip.hidden = true;

		function draw() {
			canvas.innerHTML = '';
			var on = cfg.series.filter( function ( s ) { return s.on; } );
			if ( ! on.length ) {
				var p = document.createElement( 'p' );
				p.className = 'slf-muted slf-report-empty';
				p.textContent = cfg.empty;
				canvas.appendChild( p );
				return;
			}
			var W = Math.max( 320, canvas.clientWidth || 800 ), H = 300;
			var pad = { l: 46, r: 56, t: 14, b: 28 };
			var n = cfg.labels.length, iw = W - pad.l - pad.r, ih = H - pad.t - pad.b;
			var counts = on.filter( function ( s ) { return s.type !== 'money'; } );
			var money = on.filter( function ( s ) { return s.type === 'money'; } );
			var maxC = nice( Math.max.apply( null, [ 0 ].concat( counts.map( function ( s ) { return Math.max.apply( null, s.vals ); } ) ) ) );
			var maxM = nice( Math.max.apply( null, [ 0 ].concat( money.map( function ( s ) { return Math.max.apply( null, s.vals ); } ) ) ) );
			var x = function ( i ) { return pad.l + ( n < 2 ? iw / 2 : i * iw / ( n - 1 ) ); };
			var y = function ( v, m ) { return pad.t + ih - ( v / m ) * ih; };

			var svg = el( 'svg', { viewBox: '0 0 ' + W + ' ' + H, width: '100%', height: H, role: 'img' }, canvas );
			for ( var g = 0; g <= 4; g++ ) {
				var gy = pad.t + ih * g / 4;
				el( 'line', { x1: pad.l, x2: W - pad.r, y1: gy, y2: gy, stroke: '#e5e7eb' }, svg );
				if ( counts.length ) {
					el( 'text', { x: pad.l - 8, y: gy + 4, 'text-anchor': 'end', 'class': 'slf-report-axis' }, svg ).textContent = short( maxC * ( 4 - g ) / 4, 'count' );
				}
				if ( money.length ) {
					el( 'text', { x: W - pad.r + 8, y: gy + 4, 'class': 'slf-report-axis' }, svg ).textContent = short( maxM * ( 4 - g ) / 4, 'money', cfg.currency );
				}
			}
			var step = Math.max( 1, Math.ceil( n / Math.floor( iw / 70 ) ) );
			cfg.labels.forEach( function ( l, i ) {
				if ( ( i % step === 0 && ( i === n - 1 || n - 1 - i >= step * 0.7 ) ) || i === n - 1 ) {
					el( 'text', { x: x( i ), y: H - 8, 'text-anchor': 'middle', 'class': 'slf-report-axis' }, svg ).textContent = l;
				}
			} );
			on.forEach( function ( s ) {
				var m = s.type === 'money' ? maxM : maxC;
				var d = s.vals.map( function ( v, i ) { return ( i ? 'L' : 'M' ) + x( i ).toFixed( 1 ) + ' ' + y( v, m ).toFixed( 1 ); } ).join( ' ' );
				if ( s.type === 'money' ) {
					el( 'path', { d: d + ' L' + x( n - 1 ) + ' ' + ( pad.t + ih ) + ' L' + x( 0 ) + ' ' + ( pad.t + ih ) + ' Z', fill: s.color, opacity: 0.08 }, svg );
				}
				el( 'path', { d: d, fill: 'none', stroke: s.color, 'stroke-width': 2.2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }, svg );
			} );
			var guide = el( 'line', { y1: pad.t, y2: pad.t + ih, stroke: '#94a3b8', 'stroke-dasharray': '3 3', visibility: 'hidden' }, svg );
			var dots = on.map( function ( s ) { return el( 'circle', { r: 4, fill: '#fff', stroke: s.color, 'stroke-width': 2, visibility: 'hidden' }, svg ); } );
			var hit = el( 'rect', { x: pad.l, y: pad.t, width: iw, height: ih, fill: 'transparent' }, svg );
			canvas.appendChild( tip );

			function move( ev ) {
				var r = svg.getBoundingClientRect();
				var px = ( ev.clientX - r.left ) * ( W / r.width );
				var i = n < 2 ? 0 : Math.round( ( px - pad.l ) / iw * ( n - 1 ) );
				i = Math.max( 0, Math.min( n - 1, i ) );
				guide.setAttribute( 'x1', x( i ) );
				guide.setAttribute( 'x2', x( i ) );
				guide.setAttribute( 'visibility', 'visible' );
				var html = '<b>' + cfg.labels[ i ] + '</b>';
				on.forEach( function ( s, k ) {
					var m = s.type === 'money' ? maxM : maxC;
					dots[ k ].setAttribute( 'cx', x( i ) );
					dots[ k ].setAttribute( 'cy', y( s.vals[ i ], m ) );
					dots[ k ].setAttribute( 'visibility', 'visible' );
					html += '<div><i style="background:' + s.color + '"></i>' + s.label.replace( /</g, '&lt;' ) + ': <strong>' + fmt( s.vals[ i ], s.type, cfg.currency ) + '</strong></div>';
				} );
				tip.innerHTML = html;
				tip.hidden = false;
				var left = ( x( i ) / W ) * r.width;
				tip.style.left = Math.min( r.width - tip.offsetWidth - 4, Math.max( 4, left + 12 ) ) + 'px';
				tip.style.top = '20px';
			}
			function leave() {
				tip.hidden = true;
				guide.setAttribute( 'visibility', 'hidden' );
				dots.forEach( function ( d ) { d.setAttribute( 'visibility', 'hidden' ); } );
			}
			hit.addEventListener( 'mousemove', move );
			hit.addEventListener( 'touchstart', function ( e ) { move( e.touches[ 0 ] ); }, { passive: true } );
			hit.addEventListener( 'mouseleave', leave );
		}
		draw();
		var t;
		window.addEventListener( 'resize', function () {
			clearTimeout( t );
			t = setTimeout( draw, 150 );
		} );
	}

	function boot() {
		document.querySelectorAll( '[data-slf-report]' ).forEach( init );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
