/**
 * Advanced Reporting and Statistics for WooCommerce - admin screens.
 *
 * Swaps the report area when a choice changes (the server renders it), draws the charts with Chart.js, finds
 * products in the table and saves settings on change.
 *
 * @package WPFactory\WC_ARS
 */
( function () {
	'use strict';

	var cfg = window.wpfArs || {};
	var app = document.querySelector( '.wpf-ars' );
	if ( ! app ) {
		return;
	}
	var charts = [];
	var busy = null;

	function money( v, symbol ) {
		var m = cfg.money || { decimals: 2, dec: '.', thou: ',', pos: 'left' };
		var n = Math.abs( Number( v ) || 0 ).toFixed( m.decimals );
		var parts = n.split( '.' );
		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, m.thou );
		var s = parts.join( m.dec );
		var out;
		switch ( m.pos ) {
			case 'right': out = s + symbol; break;
			case 'left_space': out = symbol + '\u00a0' + s; break;
			case 'right_space': out = s + '\u00a0' + symbol; break;
			default: out = symbol + s;
		}
		return ( Number( v ) < 0 ? '-' : '' ) + out;
	}

	function drawCharts() {
		charts.forEach( function ( c ) {
			c.destroy();
		} );
		charts = [];
		if ( ! window.Chart ) {
			return;
		}
		app.querySelectorAll( 'canvas[data-chart]' ).forEach( function ( canvas ) {
			var d = JSON.parse( canvas.getAttribute( 'data-chart' ) );
			var card = canvas.closest( '.chart-card' );
			var measure = 'sales';
			var make = function () {
				var isMoney = measure !== 'orders';
				var sets = [ {
					label: d.name,
					data: d.series[ measure ],
					borderColor: '#6BBFFF',
					backgroundColor: 'rgba(107,191,255,.12)',
					borderWidth: 3,
					pointRadius: d.labels.length > 40 ? 0 : 3,
					pointHoverRadius: 5,
					pointBackgroundColor: '#0B4F86',
					tension: 0.25,
					fill: true
				} ];
				if ( d.compare ) {
					sets.push( {
						label: d.cname,
						data: d.compare[ measure ].slice( 0, Math.max( d.labels.length, d.compare[ measure ].length ) ),
						borderColor: '#CFC8B4',
						borderDash: [ 6, 6 ],
						borderWidth: 2,
						pointRadius: 0,
						tension: 0.25,
						fill: false
					} );
				}
				if ( d.trend && measure === 'sales' ) {
					sets.push( {
						label: ( cfg.i18n && cfg.i18n.trend ) || 'Trend',
						data: d.trend,
						borderColor: '#0B4F86',
						borderDash: [ 2, 4 ],
						borderWidth: 2,
						pointRadius: 0,
						fill: false
					} );
				}
				return new window.Chart( canvas, {
					type: 'line',
					data: { labels: d.labels, datasets: sets },
					options: {
						responsive: true,
						maintainAspectRatio: false,
						animation: false,
						interaction: { mode: 'index', intersect: false },
						plugins: {
							legend: { position: 'bottom', labels: { boxWidth: 18, boxHeight: 3, color: '#5E5A4C' } },
							tooltip: {
								callbacks: {
									label: function ( ctx ) {
										var v = ctx.parsed.y;
										return ctx.dataset.label + ': ' + ( isMoney ? money( v, d.symbol ) : v );
									}
								}
							}
						},
						scales: {
							x: { grid: { display: false }, ticks: { color: '#5E5A4C', maxRotation: 0, autoSkip: true, maxTicksLimit: 10 } },
							y: {
								beginAtZero: true,
								grid: { color: '#EFEBDF' },
								ticks: {
									color: '#5E5A4C',
									precision: isMoney ? undefined : 0,
									callback: function ( v ) {
										return isMoney ? money( v, d.symbol ) : v;
									}
								}
							}
						}
					}
				} );
			};
			var chart = make();
			charts.push( chart );
			if ( card ) {
				card.querySelectorAll( '[data-measure]' ).forEach( function ( b ) {
					b.addEventListener( 'click', function () {
						measure = b.getAttribute( 'data-measure' );
						card.querySelectorAll( '[data-measure]' ).forEach( function ( x ) {
							var on = x === b;
							x.classList.toggle( 'on', on );
							x.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
						} );
						var i = charts.indexOf( chart );
						chart.destroy();
						chart = make();
						charts[ i ] = chart;
					} );
				} );
			}
		} );
	}

	function formData( form ) {
		var fd = new FormData( form );
		fd.append( 'action', cfg.action );
		fd.append( 'nonce', cfg.nonce );
		fd.append( 'screen', app.getAttribute( 'data-screen' ) );
		return fd;
	}

	function load( form ) {
		var area = app.querySelector( '[data-report]' );
		if ( ! area ) {
			// Screens without a live report area (added by extensions) reload with the new choices.
			form.submit();
			return;
		}
		if ( busy ) {
			busy.abort();
		}
		busy = new AbortController();
		area.setAttribute( 'aria-busy', 'true' );
		area.classList.add( 'is-loading' );
		fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: formData( form ), signal: busy.signal } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( res ) {
				if ( ! res || ! res.success ) {
					throw new Error( 'report' );
				}
				area.innerHTML = res.data.html;
				var wrap = document.createElement( 'div' );
				wrap.innerHTML = res.data.filters;
				var fresh = wrap.firstElementChild;
				var old = app.querySelector( '[data-filters]' );
				if ( fresh && old ) {
					var focusName = document.activeElement && old.contains( document.activeElement ) ? document.activeElement.name : null;
					old.replaceWith( fresh );
					bindFilters( fresh );
					if ( focusName ) {
						var el = fresh.querySelector( '[name="' + focusName + '"]:checked' ) || fresh.querySelector( '[name="' + focusName + '"]' );
						if ( el ) {
							el.focus();
						}
					}
				}
				var exp = app.querySelector( '.head-actions [data-export]' );
				if ( exp && res.data.export ) {
					wrap.innerHTML = res.data.export;
					exp.replaceWith( wrap.firstElementChild );
				}
				var v = res.data.view;
				var url = new URL( window.location.href );
				Object.keys( v ).forEach( function ( k ) {
					if ( k === 'from' || k === 'to' ) {
						return;
					}
					if ( v[ k ] ) {
						url.searchParams.set( k, v[ k ] );
					} else {
						url.searchParams.delete( k );
					}
				} );
				if ( v.range === 'custom' ) {
					url.searchParams.set( 'from', v.from );
					url.searchParams.set( 'to', v.to );
				} else {
					url.searchParams.delete( 'from' );
					url.searchParams.delete( 'to' );
				}
				window.history.replaceState( null, '', url.toString() );
				bindReport();
			} )
			.catch( function ( e ) {
				if ( e && e.name === 'AbortError' ) {
					return;
				}
				area.innerHTML = '<div class="card empty"><p class="t">' + ( ( cfg.i18n && cfg.i18n.error ) || 'Error' ) + '</p></div>';
			} )
			.finally( function () {
				area.removeAttribute( 'aria-busy' );
				area.classList.remove( 'is-loading' );
			} );
	}

	function bindFilters( form ) {
		if ( ! form ) {
			return;
		}
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			load( form );
		} );
		var clear = form.querySelector( '[data-clear-filters]' );
		if ( clear ) {
			clear.addEventListener( 'click', function () {
				form.querySelectorAll( '[name^="f_"]' ).forEach( function ( el ) {
					el.value = '';
				} );
				load( form );
			} );
		}
		form.addEventListener( 'change', function ( e ) {
			var custom = form.querySelector( '[data-custom]' );
			if ( e.target.name === 'range' ) {
				var isCustom = e.target.value === 'custom';
				custom.hidden = ! isCustom;
				if ( isCustom ) {
					var f = custom.querySelector( '[name="from"]' );
					if ( f ) {
						f.focus();
					}
					return;
				}
				form.querySelectorAll( '[name="group"]' ).forEach( function ( r ) {
					r.checked = false;
				} );
			}
			if ( e.target.name === 'from' || e.target.name === 'to' ) {
				var from = form.querySelector( '[name="from"]' ).value;
				var to = form.querySelector( '[name="to"]' ).value;
				if ( ! from || ! to ) {
					return;
				}
				form.querySelectorAll( '[name="group"]' ).forEach( function ( r ) {
					r.checked = false;
				} );
			}
			load( form );
		} );
	}

	function bindReport() {
		drawCharts();
		app.querySelectorAll( '[data-tab]' ).forEach( function ( a ) {
			a.addEventListener( 'click', function ( e ) {
				var form = app.querySelector( '[data-filters]' );
				if ( ! form ) {
					return;
				}
				e.preventDefault();
				form.querySelector( '[name="tab"]' ).value = a.getAttribute( 'data-tab' );
				load( form );
			} );
		} );
		var find = app.querySelector( '[data-find]' );
		var table = app.querySelector( '[data-findable]' );
		if ( find && table ) {
			find.addEventListener( 'input', function () {
				var q = find.value.trim().toLowerCase();
				var groups = {};
				table.querySelectorAll( 'tbody tr' ).forEach( function ( tr ) {
					var g = tr.getAttribute( 'data-group' );
					if ( tr.textContent.toLowerCase().indexOf( q ) !== -1 ) {
						groups[ g ] = true;
					}
				} );
				table.querySelectorAll( 'tbody tr' ).forEach( function ( tr ) {
					tr.hidden = q !== '' && ! groups[ tr.getAttribute( 'data-group' ) ];
				} );
			} );
		}
	}

	function bindSettings() {
		var state = app.querySelector( '[data-save-state]' );
		app.querySelectorAll( '[data-setting]' ).forEach( function ( el ) {
			el.addEventListener( 'change', function () {
				var key = el.getAttribute( 'data-setting' );
				var value;
				if ( el.tagName === 'FIELDSET' ) {
					value = Array.prototype.map.call( el.querySelectorAll( 'input:checked' ), function ( i ) {
						return i.value;
					} ).join( ',' );
				} else if ( el.type === 'checkbox' ) {
					value = el.checked ? 'yes' : 'no';
				} else if ( el.querySelector && el.querySelector( 'input:checked' ) ) {
					value = el.querySelector( 'input:checked' ).value;
				} else {
					value = el.value;
				}
				var fd = new FormData();
				fd.append( 'action', cfg.save );
				fd.append( 'nonce', cfg.nonce );
				fd.append( 'key', key );
				fd.append( 'value', value );
				fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: fd } )
					.then( function ( r ) {
						return r.json();
					} )
					.then( function ( res ) {
						if ( ! res || ! res.success ) {
							throw new Error( ( res && res.data && res.data.message ) || '' );
						}
						if ( state ) {
							state.textContent = cfg.i18n.saved;
							state.className = 'save-state ok';
						}
					} )
					.catch( function ( e ) {
						if ( state ) {
							state.textContent = ( e && e.message ) || cfg.i18n.notSave;
							state.className = 'save-state bad';
						}
					} );
			} );
		} );
	}

	function bindAi() {
		var btn = app.querySelector( '[data-ai-summary]' );
		if ( ! btn ) {
			return;
		}
		btn.addEventListener( 'click', function () {
			var form = app.querySelector( '[data-filters]' );
			var slot = app.querySelector( '[data-ai-slot]' );
			if ( ! form || ! slot ) {
				return;
			}
			var fd = new FormData( form );
			fd.append( 'action', 'wpfactory_wc_ars_ai_summary' );
			fd.append( 'nonce', btn.getAttribute( 'data-nonce' ) );
			btn.disabled = true;
			btn.setAttribute( 'aria-busy', 'true' );
			slot.innerHTML = '<div class="card ai"><div class="card-body muted">' + ( ( cfg.i18n && cfg.i18n.writing ) || '...' ) + '</div></div>';
			fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: fd } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					if ( res && res.success ) {
						slot.innerHTML = res.data.html;
						return;
					}
					var msg = ( res && res.data && res.data.message ) || cfg.i18n.error;
					var box = document.createElement( 'div' );
					box.className = 'card ai';
					var body = document.createElement( 'div' );
					body.className = 'card-body';
					body.textContent = msg.replace( /(https?:\/\/\S+)$/, '' );
					var link = msg.match( /(https?:\/\/\S+)$/ );
					if ( link ) {
						var a = document.createElement( 'a' );
						a.href = link[ 1 ];
						a.textContent = link[ 1 ].indexOf( 'wpfactory-ai' ) !== -1 ? cfg.i18n.connect : link[ 1 ];
						body.appendChild( a );
					}
					box.appendChild( body );
					slot.innerHTML = '';
					slot.appendChild( box );
				} )
				.catch( function () {
					slot.innerHTML = '';
				} )
				.finally( function () {
					btn.disabled = false;
					btn.removeAttribute( 'aria-busy' );
				} );
		} );
	}

	bindFilters( app.querySelector( '[data-filters]' ) );
	bindAi();
	bindReport();
	bindSettings();
	document.dispatchEvent( new CustomEvent( 'wpfArsReady' ) );
}() );
