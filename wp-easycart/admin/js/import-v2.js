/**
 * Products › Import ( 6.0.3 ): source cards, choices, a trial of ten products, progress, the report.
 *
 * Data: window.wpecImport ( wp_easycart_admin_import::script_data() ). AJAX: ecv2_import_detect, _start, _step, _control,
 * _results, _undo, _redirects, and ( 6.0.9 ) _connect, _disconnect, _next ( nonce in "nonce" ). A source that needs a key ( Ecwid )
 * answers detect with connect ( the form ); the report asks _next for its steps ( Ecwid: switch the store page over ). The page drives a running import a few seconds at a time; WP-Cron finishes
 * it when the page is closed.
 *
 * @since 6.0.3
 */
( function () {
	'use strict';

	var D = window.wpecImport || {};
	var T = D.text || {};
	/* 6.0.9: a source may bring its own "Before you switch over" list ( D.sources[].checklist ). */
	( D.sources || [] ).forEach( function ( source ) {
		if ( source.checklist && source.checklist.length ) {
			T.checkBy = T.checkBy || {};
			T.checkBy[ source.id ] = T.checkBy[ source.id ] || source.checklist;
		}
	} );
	var app = document.getElementById( 'ecimp2-app' );
	if ( ! app ) {
		return;
	}

	var state = {
		view: 'home',
		detect: {},
		detecting: {},
		source: null,
		choices: null,
		job: D.job || null,
		runs: D.runs || [],
		stepping: false,
		notice: '',
		error: '',
		results: { run: 0, filter: 'notes', rows: [], more: false, counts: null },
		busy: false,
		connect: { other: false, busy: false, error: '', field: '' },
		file: { busy: false, error: '', csv: false, drag: false },
		next: { run: 0, source: '', steps: null, busy: '', message: '', error: '' }
	};

	/* ------------------------------------------------------------------ helpers */

	function esc( value ) {
		return String( null === value || undefined === value ? '' : value ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}

	function fmt( n ) {
		n = parseInt( n, 10 ) || 0;
		try {
			return n.toLocaleString();
		} catch ( e ) {
			return String( n );
		}
	}

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', D.nonce || '' );
		Object.keys( data || {} ).forEach( function ( key ) {
			var value = data[ key ];
			if ( Array.isArray( value ) ) {
				value.forEach( function ( v ) {
					body.append( key + '[]', v );
				} );
			} else if ( 'undefined' !== typeof window.Blob && value instanceof window.Blob ) {
				body.append( key, value, value.name || 'file.csv' ); /* 6.0.9: an uploaded file */
			} else if ( value && 'object' === typeof value ) {
				Object.keys( value ).forEach( function ( k ) {
					body.append( key + '[' + k + ']', value[ k ] );
				} );
			} else {
				body.append( key, null === value || undefined === value ? '' : value );
			}
		} );
		return fetch( D.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( response ) {
			return response.text().then( function ( text ) {
				/* The last {"success": in the body: a notice printed before the JSON cannot hide the answer. */
				var at = text.lastIndexOf( '{"success":' );
				var parsed = null;
				try {
					parsed = JSON.parse( at >= 0 ? text.slice( at ) : text );
				} catch ( e ) {
					parsed = null;
				}
				if ( ! parsed ) {
					throw new Error( T.error || 'Error' );
				}
				if ( ! parsed.success ) {
					var failure = new Error( parsed.data && parsed.data.message ? parsed.data.message : ( T.error || 'Error' ) );
					failure.field = parsed.data && parsed.data.field ? String( parsed.data.field ) : '';
					failure.csv = !! ( parsed.data && parsed.data.csv );
					throw failure;
				}
				return parsed.data;
			} );
		} );
	}

	function sourceOf( id ) {
		var found = null;
		( D.sources || [] ).forEach( function ( s ) {
			if ( s.id === id ) {
				found = s;
			}
		} );
		return found;
	}

	function logo( id ) {
		if ( 'woocommerce' === id ) {
			return '<span class="ecimp2-logo is-woo" aria-hidden="true">Woo</span>';
		}
		if ( 'edd' === id || 'fluentcart' === id ) {
			/* 6.0.9: plugins on this site */
			return '<span class="ecimp2-logo is-' + id + '" aria-hidden="true">' + ( 'edd' === id ? 'EDD' : 'F' ) + '</span>';
		}
		if ( 'square' === id ) {
			return '<span class="ecimp2-logo is-square" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20"><rect x="3" y="3" width="18" height="18" rx="4" fill="none" stroke="currentColor" stroke-width="2.4"/><rect x="8.5" y="8.5" width="7" height="7" rx="1" fill="currentColor"/></svg></span>';
		}
		if ( 'sscart' === id ) {
			return '<span class="ecimp2-logo is-sscart" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2.5 3.5h3l2.4 11.2a1.5 1.5 0 0 0 1.5 1.2h8.4a1.5 1.5 0 0 0 1.5-1.2l1.4-7.2H6.4"/></svg></span>';
		}
		if ( 'stripe' === id ) {
			return '<span class="ecimp2-logo is-stripe" aria-hidden="true">S</span>';
		}
		if ( 'csv' === id ) {
			return '<span class="ecimp2-logo is-csv" aria-hidden="true">CSV</span>';
		}
		if ( 'ecwid' === id ) {
			return '<span class="ecimp2-logo is-ecwid" aria-hidden="true">E</span>';
		}
		if ( 'shopify' === id ) {
			return '<span class="ecimp2-logo is-shopify" aria-hidden="true">S</span>';
		}
		if ( 'bigcommerce' === id ) {
			return '<span class="ecimp2-logo is-bigcommerce" aria-hidden="true">B</span>';
		}
		if ( 'surecart' === id ) {
			return '<span class="ecimp2-logo is-surecart" aria-hidden="true">S</span>';
		}
		if ( 'spreadsheet' === id ) {
			return '<span class="ecimp2-logo is-sheet" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M4 9h16M4 15h16M10 3v18"/></svg></span>';
		}
		return '<span class="ecimp2-logo is-other" aria-hidden="true">…</span>';
	}

	function chip( status ) {
		var label = ( T.status && T.status[ status ] ) || status;
		return '<span class="ecimp2-chip is-' + esc( status ) + '">' + esc( label ) + '</span>';
	}

	function resultChip( status, label ) {
		return '<span class="ecimp2-chip is-' + esc( status ) + '">' + esc( label ) + '</span>';
	}

	function stepsBar( active, trial ) {
		var labels = T.steps || [];
		var html = '<ol class="ecimp2-steps" aria-label="' + esc( T.running || '' ) + '">';
		labels.forEach( function ( label, index ) {
			var cls = index < active ? 'is-done' : ( index === active ? 'is-on' : '' );
			if ( 1 === index && ! trial && active > 1 ) {
				cls = 'is-skip';
			}
			html += '<li class="' + cls + '"' + ( index === active ? ' aria-current="step"' : '' ) + '><span class="ecimp2-step-n">' + ( index < active && 'is-skip' !== cls ? '✓' : ( index + 1 ) ) + '</span>' + esc( label ) + '</li>';
		} );
		return html + '</ol>';
	}

	function countsOf( job, keys ) {
		var out = { imported: 0, updated: 0, skipped: 0, failed: 0, notes: 0 };
		var counts = ( job && job.counts ) || {};
		Object.keys( counts ).forEach( function ( entity ) {
			if ( keys && keys.indexOf( entity ) < 0 ) {
				return;
			}
			Object.keys( out ).forEach( function ( k ) {
				out[ k ] += parseInt( counts[ entity ][ k ], 10 ) || 0;
			} );
		} );
		return out;
	}

	function notice() {
		var html = '';
		if ( state.notice ) {
			html += '<div class="ecimp2-notice is-ok" role="status">' + esc( state.notice ) + '</div>';
		}
		if ( state.error ) {
			html += '<div class="ecimp2-notice is-bad" role="alert">' + esc( state.error ) + '</div>';
		}
		return html;
	}

	function isOpen( job ) {
		return job && ( 'running' === job.status || 'paused' === job.status );
	}

	/* ------------------------------------------------------------------ views */

	function render() {
		var html = notice();
		if ( 'setup' === state.view ) {
			html += viewSetup();
		} else if ( 'run' === state.view ) {
			html += viewRun();
		} else if ( 'trial' === state.view ) {
			html += viewTrial();
		} else if ( 'report' === state.view ) {
			html += viewReport();
		} else {
			html += viewHome();
		}
		app.innerHTML = html;
	}

	function viewHome() {
		var html = '<h2 class="ecimp2-h">' + esc( T.where ) + '</h2><div class="ecimp2-sources">';
		( D.sources || [] ).forEach( function ( source ) {
			var d = state.detect[ source.id ];
			var status = d ? esc( d.status ) : '<span class="ecimp2-muted">' + esc( T.looking ) + '</span>';
			var counts = '';
			var action = '';
			if ( d && d.counts ) {
				var keys = 'woocommerce' === source.id ? [ [ 'products', T.products ], [ 'variations', '' ], [ 'categories', T.categories ], [ 'reviews', T.reviews ] ] : ( 'ecwid' === source.id ? [ [ 'products', T.products ], [ 'categories', T.categories ], [ 'reviews', T.reviews ] ] : ( 'surecart' === source.id ? [ [ 'products', T.products ], [ 'categories', T.collections ] ] : ( 'spreadsheet' === source.id ? [ [ 'products', T.products ], [ 'variations', T.variations ] ] : [ [ 'items', T.products ], [ 'categories', T.categories ] ] ) ) );
				if ( 'shopify' === source.id || 'bigcommerce' === source.id ) {
					keys = [ [ 'products', T.products ], [ 'shopify' === source.id ? 'collections' : 'categories', 'shopify' === source.id ? T.collections : T.categories ], [ 'customers', T.customers ], [ 'orders', T.orders ] ];
				}
				keys.forEach( function ( k ) {
					if ( d.counts[ k[0] ] > 0 && k[1] ) {
						counts += '<span><b>' + fmt( d.counts[ k[0] ] ) + '</b> ' + esc( k[1].toLowerCase() ) + '</span>';
					}
				} );
			}
			if ( ! d ) {
				action = '<button type="button" class="ecv2-btn" disabled>' + esc( T.start ) + '</button>';
			} else if ( d.available ) {
				action = '<button type="button" class="ecv2-btn ecv2-btn-primary" data-act="setup" data-source="' + esc( source.id ) + '">' + esc( T.start ) + '</button>';
			} else if ( d.connect ) {
				action = '<button type="button" class="ecv2-btn ecv2-btn-primary" data-act="setup" data-source="' + esc( source.id ) + '">' + esc( T.connect ) + '</button>';
			} else if ( d.file ) {
				action = '<button type="button" class="ecv2-btn ecv2-btn-primary" data-act="setup" data-source="' + esc( source.id ) + '">' + esc( T.chooseFile ) + '</button>';
			} else if ( d.action && d.action.url ) {
				action = '<a class="ecv2-btn ecv2-btn-primary" href="' + esc( d.action.url ) + '">' + esc( d.action.label ) + '</a>';
			} else {
				action = '<button type="button" class="ecv2-btn" disabled>' + esc( T.nothing ) + '</button>';
			}
			html += '<div class="ecimp2-card' + ( d && d.available ? ' is-ready' : '' ) + '">' +
				'<div class="ecimp2-card-top">' + logo( source.id ) + '<div class="ecimp2-card-name"><b>' + esc( source.label ) + '</b><small>' + esc( source.desc ) + '</small></div></div>' +
				'<p class="ecimp2-card-status">' + status + '</p>' +
				( counts ? '<p class="ecimp2-counts">' + counts + '</p>' : '' ) +
				'<div class="ecimp2-card-foot">' + action + ( d ? '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" data-act="recheck" data-source="' + esc( source.id ) + '">' + esc( T.again ) + '</button>' : '' ) + '</div>' +
				'</div>';
		} );
		html += '<div class="ecimp2-card">' +
			'<div class="ecimp2-card-top">' + logo( 'csv' ) + '<div class="ecimp2-card-name"><b>' + esc( T.csvTitle ) + '</b><small>' + esc( T.csvDesc ) + '</small></div></div>' +
			'<div class="ecimp2-card-foot"><a class="ecv2-btn" href="' + esc( D.urls.csv ) + '">' + esc( T.csvButton ) + '</a></div></div>';
		html += '<div class="ecimp2-card is-muted">' +
			'<div class="ecimp2-card-top">' + logo( 'other' ) + '<div class="ecimp2-card-name"><b>' + esc( T.otherTitle ) + '</b><small>' + esc( T.otherDesc ) + '</small></div></div>' +
			'<div class="ecimp2-card-foot"><span class="ecimp2-chip is-coming">' + esc( T.comingNext ) + '</span></div></div>';
		html += '</div>';
		html += viewHistory();
		return html;
	}

	function viewHistory() {
		var runs = ( state.runs || [] ).filter( function ( run ) {
			return ! run.trial || 'undone' !== run.status;
		} );
		if ( ! runs.length ) {
			return '';
		}
		var html = '<h2 class="ecimp2-h">' + esc( T.history ) + '</h2><div class="ecimp2-panel"><ul class="ecimp2-runs">';
		runs.forEach( function ( run ) {
			var c = countsOf( run, [ 'product' ] );
			html += '<li><div class="ecimp2-run-main"><b>' + esc( run.label ) + '</b>' + ( run.trial ? ' <span class="ecimp2-chip is-trial">' + esc( T.trial ) + '</span>' : '' ) + ' ' + chip( run.status ) +
				'<small>' + esc( run.when ) + ' · ' + esc( T.imported ) + ' ' + fmt( c.imported ) + ' · ' + esc( T.updated ) + ' ' + fmt( c.updated ) + ' · ' + esc( T.skipped ) + ' ' + fmt( c.skipped ) + ( c.failed ? ' · ' + esc( T.failed ) + ' ' + fmt( c.failed ) : '' ) + '</small></div>' +
				'<div class="ecimp2-run-actions">' +
				( 'undone' !== run.status ? '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" data-act="open-report" data-run="' + run.id + '">' + esc( T.report ) + '</button>' : '' ) +
				( ( 'done' === run.status || 'cancelled' === run.status ) ? '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" data-act="undo" data-run="' + run.id + '">' + esc( T.remove ) + '</button>' : '' ) +
				'</div></li>';
		} );
		return html + '</ul></div>';
	}

	function viewSetup() {
		var d = state.detect[ state.source ];
		var source = sourceOf( state.source ) || { label: state.source };
		var html = stepsBar( 0, true );
		html += '<div class="ecimp2-panel ecimp2-head"><div class="ecimp2-card-top">' + logo( state.source ) + '<div class="ecimp2-card-name"><b>' + esc( source.label ) + '</b><small>' + esc( d ? d.status : '' ) + '</small></div></div>' +
			'<div class="ecimp2-actions">' + ( d && d.disconnect ? '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" data-act="disconnect" data-source="' + esc( state.source ) + '">' + esc( T.disconnect ) + '</button>' : '' ) +
			'<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" data-act="home">' + esc( T.back ) + '</button></div></div>';
		if ( ! d ) {
			return html + '<p class="ecimp2-loading">' + esc( T.looking ) + '</p>';
		}
		if ( d.connect ) {
			return html + viewConnect( d.connect );
		}
		if ( d.file ) {
			html += viewFile( d.file );
			if ( ! d.available ) {
				return html;
			}
		}
		if ( d.checks && d.checks.length ) {
			html += '<h2 class="ecimp2-h">' + esc( T.checks ) + '</h2><div class="ecimp2-panel"><ul class="ecimp2-checks">';
			d.checks.forEach( function ( check ) {
				var mark = { ok: '✓', warn: '!', bad: '×', info: 'i' }[ check.level ] || 'i';
				html += '<li class="is-' + esc( check.level ) + '"><span class="ecimp2-ic" aria-hidden="true">' + mark + '</span><span><b>' + esc( check.title ) + '</b>' + ( check.text ? '<small>' + esc( check.text ) + '</small>' : '' ) + '</span></li>';
			} );
			html += '</ul></div>';
		}
		var choices = state.choices || {};
		html += '<h2 class="ecimp2-h">' + esc( T.choose ) + '</h2><div class="ecimp2-entities">';
		( d.entities || [] ).forEach( function ( entity ) {
			var checked = choices.entities ? choices.entities.indexOf( entity.key ) >= 0 : !! entity['default'];
			var id = 'ecimp2-ent-' + entity.key;
			html += '<label class="ecimp2-entity' + ( entity.available ? '' : ' is-off' ) + '" for="' + id + '">' +
				'<input type="checkbox" id="' + id + '" data-entity="' + esc( entity.key ) + '"' + ( entity.available && checked ? ' checked' : '' ) + ( entity.available ? '' : ' disabled' ) + ' />' +
				'<span><b>' + esc( entity.label ) + ( entity.count ? ' <i>' + fmt( entity.count ) + '</i>' : '' ) + '</b><small>' + esc( entity.desc ) + '</small>' +
				( entity.note ? '<span class="ecimp2-chip is-coming">' + esc( entity.note ) + '</span>' : '' ) + '</span></label>';
		} );
		html += '</div>';
		if ( d.fields && d.fields.length ) {
			html += '<h2 class="ecimp2-h">' + esc( T.options ) + '</h2><div class="ecimp2-panel ecimp2-fields">';
			d.fields.forEach( function ( field ) {
				var value = choices.fields && undefined !== choices.fields[ field.key ] ? choices.fields[ field.key ] : field['default'];
				var id = 'ecimp2-f-' + field.key;
				html += '<div class="ecimp2-field">';
				if ( 'toggle' === field.type ) {
					html += '<label class="ecimp2-toggle" for="' + id + '"><input type="checkbox" id="' + id + '" data-field="' + esc( field.key ) + '"' + ( '1' === String( value ) ? ' checked' : '' ) + ' /><span><b>' + esc( field.label ) + '</b><small>' + esc( field.desc ) + '</small></span></label>';
				} else {
					html += '<label for="' + id + '"><b>' + esc( field.label ) + '</b>' + ( field.desc ? '<small>' + esc( field.desc ) + '</small>' : '' ) + '</label><select id="' + id + '" data-field="' + esc( field.key ) + '">';
					Object.keys( field.options || {} ).forEach( function ( key ) {
						html += '<option value="' + esc( key ) + '"' + ( String( value ) === key ? ' selected' : '' ) + '>' + esc( field.options[ key ] ) + '</option>';
					} );
					html += '</select>';
				}
				html += '</div>';
			} );
			html += '</div>';
		}
		html += '<div class="ecimp2-actions"><button type="button" class="ecv2-btn ecv2-btn-primary" data-act="try"' + ( state.busy ? ' disabled' : '' ) + '>' + esc( T['try'] ) + '</button>' +
			'<button type="button" class="ecv2-btn" data-act="all"' + ( state.busy ? ' disabled' : '' ) + '>' + esc( T.all ) + '</button></div>' +
			'<p class="ecimp2-hint">' + esc( T.tryHint ) + '</p>';
		return html;
	}

	/* 6.0.9: a source that reads an uploaded file ( the spreadsheet importer ): the file kept now, else a place to choose one. */
	function viewFile( form ) {
		var f = state.file;
		var html = '<div class="ecimp2-panel ecimp2-file" id="ecimp2-file">';
		var input = '<input type="file" class="ecimp2-file-input" id="ecimp2-file-input" data-file-input accept="' + esc( form.accept || '.csv' ) + '"' + ( f.busy ? ' disabled' : '' ) + ' />';
		if ( f.error ) {
			html += '<div class="ecimp2-notice is-bad" role="alert" id="ecimp2-file-error">' + esc( f.error ) +
				( f.csv ? ' <a href="' + esc( D.urls.csv ) + '">' + esc( T.csvButton ) + '</a>' : '' ) + '</div>';
		}
		if ( f.busy ) {
			html += '<div class="ecimp2-file-busy" role="status"><span class="ecimp2-spin" aria-hidden="true"></span>' + esc( 'reading' === f.busy ? form.reading : T.uploading ) + '</div>';
		}
		if ( form.file ) {
			html += '<div class="ecimp2-file-kept"><div class="ecimp2-card-top">' + logo( 'spreadsheet' ) + '<div class="ecimp2-card-name"><b>' + esc( form.file.name ) + '</b><small>' + esc( form.file.summary ) + ( form.file.size ? ' · ' + esc( form.file.size ) : '' ) + '</small></div></div>';
			if ( form.file.sample && form.file.sample.length ) {
				html += '<p class="ecimp2-muted ecimp2-file-sample">' + esc( T.fileFirst ) + ': ' + esc( form.file.sample.join( ', ' ) ) + '</p>';
			}
			html += '<div class="ecimp2-actions">' + input + '<label class="ecv2-btn ecv2-btn-sm" for="ecimp2-file-input">' + esc( form.change ) + '</label>' +
				'<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" data-act="forget-file"' + ( f.busy ? ' disabled' : '' ) + '>' + esc( form.remove ) + '</button></div></div>';
			return html + '</div>';
		}
		html += '<h2 class="ecimp2-h is-flat">' + esc( form.title ) + '</h2>' + ( form.intro ? '<p class="ecimp2-muted">' + esc( form.intro ) + '</p>' : '' );
		html += '<div class="ecimp2-drop' + ( f.drag ? ' is-drag' : '' ) + '" data-file-drop>' + input +
			'<label class="ecv2-btn ecv2-btn-primary" for="ecimp2-file-input">' + esc( form.button ) + '</label>' +
			'<span class="ecimp2-muted">' + esc( form.drop ) + ( form.limit ? ' · ' + esc( form.limit ) : '' ) + '</span></div>';
		if ( form.formats && form.formats.length ) {
			html += '<h3 class="ecimp2-h3">' + esc( form.how ) + '</h3><ul class="ecimp2-formats">';
			form.formats.forEach( function ( format ) {
				html += '<li><b>' + esc( format.label ) + '</b> ' + esc( format.how ) +
					( format.url ? ' <a href="' + esc( format.url ) + '" target="_blank" rel="noopener noreferrer">' + esc( T.help || 'Help' ) + '<span class="screen-reader-text"> ( ' + esc( format.label ) + ' )</span></a>' : '' ) + '</li>';
			} );
			html += '</ul>';
		}
		return html + '</div>';
	}

	/* 6.0.9: upload a source's file, then read the source again. */
	function upload( file ) {
		var d = state.detect[ state.source ] || {};
		var max = d.file && d.file.max ? parseInt( d.file.max, 10 ) : 0;
		state.file.error = '';
		state.file.csv = false;
		if ( max && file.size > max ) {
			state.file.error = T.fileTooBig;
			render();
			return;
		}
		state.file.busy = 'upload';
		render();
		var reading = window.setTimeout( function () {
			if ( 'upload' === state.file.busy ) {
				state.file.busy = 'reading';
				render();
			}
		}, 1500 );
		post( 'ecv2_import_upload', { source: state.source, file: file } ).then( function ( data ) {
			window.clearTimeout( reading );
			state.file = { busy: false, error: '', csv: false, drag: false };
			state.notice = data.message || '';
			state.choices = null;
			return detect( state.source, true );
		} ).then( function () {
			var next = app.querySelector( '[data-act="try"]' ) || app.querySelector( '#ecimp2-file-input' );
			if ( next ) {
				next.focus();
			}
		} ).catch( function ( e ) {
			window.clearTimeout( reading );
			state.file.busy = false;
			state.file.error = e.message;
			state.file.csv = !! e.csv;
			render();
			var again = app.querySelector( '#ecimp2-file-input' );
			if ( again ) {
				again.focus();
			}
		} );
	}

	/* 6.0.9: a source the page connects with a key ( Ecwid ): this site's own connection first, else the fields. */
	function viewConnect( form ) {
		var c = state.connect;
		var error = c.error || form.error || '';
		var html = '<div class="ecimp2-panel ecimp2-connect" id="ecimp2-connect">';
		html += '<h2 class="ecimp2-h is-flat">' + esc( form.title ) + '</h2>' + ( form.intro ? '<p class="ecimp2-muted">' + esc( form.intro ) + '</p>' : '' );
		if ( form.steps && form.steps.length ) {
			/* A step is its words, or { text, codes }: names to type in the other platform, with a Copy button. */
			html += '<ol class="ecimp2-connect-steps">';
			form.steps.forEach( function ( step ) {
				var words = 'string' === typeof step ? step : ( step.text || '' );
				html += '<li><span>' + esc( words ) + '</span>';
				if ( step.codes && step.codes.length ) {
					html += '<span class="ecimp2-codes">' + step.codes.map( function ( code ) {
						return '<code>' + esc( code ) + '</code>';
					} ).join( '' ) + '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" data-act="copy" data-copy="' + esc( step.codes.join( ', ' ) ) + '">' + esc( T.copy ) + '</button></span>';
				}
				html += '</li>';
			} );
			html += '</ol>';
		}
		if ( error ) {
			html += '<div class="ecimp2-notice is-bad" role="alert" id="ecimp2-connect-error">' + esc( error ) + '</div>';
		}
		var showFields = ! form.site || c.other;
		if ( form.site ) {
			html += '<div class="ecimp2-connect-site' + ( c.other ? ' is-quiet' : '' ) + '"><div class="ecimp2-card-top">' + logo( state.source ) + '<div class="ecimp2-card-name"><b>' + esc( form.site.title ) + '</b><small>' + esc( form.site.text ) + '</small></div></div>' +
				'<div class="ecimp2-actions"><button type="button" class="ecv2-btn ecv2-btn-primary" data-act="connect-site"' + ( c.busy ? ' disabled' : '' ) + '>' + esc( c.busy && ! c.other ? T.connecting : form.site.button ) + '</button>' +
				( c.other ? '' : '<button type="button" class="ecv2-btn ecv2-btn-ghost" data-act="connect-other" aria-expanded="false" aria-controls="ecimp2-connect-form">' + esc( form.site.other ) + '</button>' ) + '</div></div>';
		}
		if ( showFields ) {
			html += '<form class="ecimp2-connect-form" id="ecimp2-connect-form" data-connect-form novalidate>';
			( form.fields || [] ).forEach( function ( field ) {
				var id = 'ecimp2-c-' + field.key;
				var bad = c.field === field.key;
				var described = field.help ? ' aria-describedby="' + id + '-help' + ( bad ? ' ecimp2-connect-error' : '' ) + '"' : '';
				html += '<div class="ecimp2-field"><label for="' + id + '"><b>' + esc( field.label ) + '</b></label>';
				if ( 'secret' === field.type ) {
					html += '<div class="ecimp2-secret"><input type="password" id="' + id + '" data-connect="' + esc( field.key ) + '" autocomplete="off" spellcheck="false" placeholder="' + esc( field.placeholder || '' ) + '"' + described + ( bad ? ' aria-invalid="true"' : '' ) + ' />' +
						'<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" data-act="toggle-secret" data-for="' + id + '" aria-pressed="false">' + esc( T.show ) + '</button></div>';
				} else {
					var typed = c.typed && undefined !== c.typed[ field.key ] ? c.typed[ field.key ] : ( field.value || '' );
					html += '<input type="text" id="' + id + '" data-connect="' + esc( field.key ) + '" value="' + esc( typed ) + '" placeholder="' + esc( field.placeholder || '' ) + '"' + ( field.inputmode ? ' inputmode="' + esc( field.inputmode ) + '"' : '' ) + ' autocomplete="off"' + described + ( bad ? ' aria-invalid="true"' : '' ) + ' />';
				}
				html += field.help ? '<small id="' + id + '-help">' + esc( field.help ) + '</small>' : '';
				html += '</div>';
			} );
			html += '<div class="ecimp2-actions"><button type="submit" class="ecv2-btn ecv2-btn-primary"' + ( c.busy ? ' disabled' : '' ) + '>' + esc( c.busy && ( c.other || ! form.site ) ? T.connecting : form.button ) + '</button>' +
				( form.help && form.help.url ? '<a class="ecv2-btn ecv2-btn-ghost" href="' + esc( form.help.url ) + '" target="_blank" rel="noopener">' + esc( form.help.label ) + '</a>' : '' ) + '</div>';
			html += ( form.note ? '<p class="ecimp2-hint">' + esc( form.note ) + '</p>' : '' ) + '</form>';
		}
		return html + '</div>';
	}

	/* 6.0.9: the report's next steps ( Ecwid: switch the store page over ). */
	function viewNext() {
		var n = state.next;
		if ( ! n.steps || ! n.steps.length ) {
			return '';
		}
		var html = '<div class="ecimp2-panel ecimp2-next" id="ecimp2-next"><h3 class="ecimp2-h3">' + esc( T.nextTitle ) + '</h3>';
		if ( n.message ) {
			html += '<div class="ecimp2-notice is-ok" role="status">' + esc( n.message ) + '</div>';
		}
		if ( n.error ) {
			html += '<div class="ecimp2-notice is-bad" role="alert">' + esc( n.error ) + '</div>';
		}
		html += '<ol class="ecimp2-next-steps">';
		n.steps.forEach( function ( step ) {
			var mark = { ok: '✓', todo: '!', warn: '!', info: 'i' }[ step.state ] || 'i';
			html += '<li class="is-' + esc( step.state ) + '" data-step="' + esc( step.key ) + '"><span class="ecimp2-ic" aria-hidden="true">' + mark + '</span><span class="ecimp2-next-body"><b>' + esc( step.title ) + '</b>' + ( step.text ? '<small>' + esc( step.text ) + '</small>' : '' );
			if ( step.pages && step.pages.length ) {
				html += '<ul class="ecimp2-next-pages">';
				step.pages.forEach( function ( page ) {
					html += '<li>' + ( page.view ? '<a href="' + esc( page.view ) + '" target="_blank" rel="noopener">' + esc( page.title ) + '</a>' : esc( page.title ) ) + ( page.edit ? ' · <a href="' + esc( page.edit ) + '">' + esc( T.edit ) + '<span class="screen-reader-text"> ' + esc( page.title ) + '</span></a>' : '' ) + '</li>';
				} );
				html += '</ul>';
			}
			if ( step.actions && step.actions.length ) {
				html += '<span class="ecimp2-actions">';
				step.actions.forEach( function ( action ) {
					if ( action.url ) {
						/* 6.0.9: a page on the other platform opens in a new tab. */
						html += '<a class="ecv2-btn ecv2-btn-sm" href="' + esc( action.url ) + '"' + ( action.external ? ' target="_blank" rel="noopener"' : '' ) + '>' + esc( action.label ) + ( action.external ? '<span class="screen-reader-text"> ' + esc( T.newTab ) + '</span>' : '' ) + '</a>';
					} else {
						html += '<button type="button" class="ecv2-btn ecv2-btn-sm' + ( action.primary ? ' ecv2-btn-primary' : '' ) + '" data-act="next" data-do="' + esc( action['do'] ) + '" data-confirm="' + esc( action.confirm || '' ) + '"' + ( n.busy ? ' disabled' : '' ) + '>' + esc( n.busy === action['do'] ? T.working : action.label ) + '</button>';
					}
				} );
				html += '</span>';
			}
			html += '</span></li>';
		} );
		return html + '</ol></div>';
	}

	function viewRun() {
		var job = state.job;
		if ( ! job ) {
			return '';
		}
		var html = stepsBar( job.trial ? 1 : 2, job.trial );
		var c = countsOf( job );
		html += '<div class="ecimp2-panel"><div class="ecimp2-run-head"><div><h2 class="ecimp2-h is-flat">' + esc( job.trial ? T.trialRunning : T.running ) + ' · ' + esc( job.label ) + '</h2>' +
			'<p class="ecimp2-muted">' + ( 'paused' === job.status ? esc( T.paused ) : esc( T.closeOk ) ) + '</p></div><div class="ecimp2-run-controls">' +
			( 'running' === job.status ? '<button type="button" class="ecv2-btn ecv2-btn-sm" data-act="pause">' + esc( T.pause ) + '</button>' : '' ) +
			( 'paused' === job.status ? '<button type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" data-act="resume">' + esc( T.resume ) + '</button>' : '' ) +
			'<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" data-act="stop">' + esc( T.stop ) + '</button></div></div>';
		if ( job.error ) {
			html += '<div class="ecimp2-notice is-bad" role="alert">' + esc( job.error ) + '</div>';
		} else if ( job.wait > 0 ) {
			html += '<div class="ecimp2-notice is-warn" role="status">' + esc( ( T.waiting2 || '%s' ).replace( '%s', job.wait ) ) + '</div>';
		}
		html += '<div class="ecimp2-bars">';
		( job.phases || [] ).forEach( function ( phase ) {
			var total = Math.max( phase.total, phase.done );
			var pct = 'done' === phase.state ? 100 : ( total > 0 ? Math.min( 99, Math.round( 100 * phase.done / total ) ) : ( 'running' === phase.state ? 5 : 0 ) );
			html += '<div class="ecimp2-bar-row is-' + esc( phase.state ) + '"><b>' + esc( phase.label ) + '</b>' +
				'<div class="ecimp2-bar" role="progressbar" aria-label="' + esc( phase.label ) + '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + pct + '"><i style="width:' + pct + '%"></i></div>' +
				'<small>' + ( 'waiting' === phase.state ? esc( T.waiting ) : fmt( phase.done ) + ( total ? ' / ' + fmt( total ) : '' ) ) + '</small></div>';
		} );
		html += '</div><p class="ecimp2-tally">' + esc( T.imported ) + ' <b>' + fmt( c.imported ) + '</b> · ' + esc( T.updated ) + ' <b>' + fmt( c.updated ) + '</b> · ' + esc( T.skipped ) + ' <b>' + fmt( c.skipped ) + '</b>' +
			( c.failed ? ' · ' + esc( T.failed ) + ' <b>' + fmt( c.failed ) + '</b>' : '' ) + '</p>' +
			'<p class="ecimp2-hint">' + esc( T.quiet ) + '</p></div>';
		return html;
	}

	function resultsTable( rows ) {
		if ( ! rows.length ) {
			return '<p class="ecimp2-muted ecimp2-pad">' + esc( T.noNotes ) + '</p>';
		}
		var html = '<div class="ecimp2-scroll"><table class="ecimp2-table"><thead><tr><th>' + esc( T.item ) + '</th><th>' + esc( T.kind ) + '</th><th>' + esc( T.result ) + '</th><th>' + esc( T.note ) + '</th></tr></thead><tbody>';
		rows.forEach( function ( row ) {
			html += '<tr><td>' + ( row.link ? '<a href="' + esc( row.link ) + '" target="_blank" rel="noopener">' + esc( row.label || '—' ) + '</a>' : esc( row.label || '—' ) ) + '</td>' +
				'<td>' + esc( row.kind ) + '</td><td>' + resultChip( row.status, row.result ) + '</td><td>' + esc( row.note ) + '</td></tr>';
		} );
		return html + '</tbody></table></div>';
	}

	function viewTrial() {
		var job = state.job;
		var html = stepsBar( 1, true );
		var trialRows = state.results.rows.filter( function ( row ) {
			return 'product' === row.entity || 'customer' === row.entity || 'order' === row.entity; /* 6.0.9: a trial brings ten customers and orders too */
		} );
		html += '<div class="ecimp2-panel"><div class="ecimp2-pad"><h2 class="ecimp2-h is-flat">' + esc( T.trialDone ) + '</h2><p class="ecimp2-muted">' + esc( trialRows.length ? T.trialHint : T.trialNothing ) + '</p></div>' +
			( trialRows.length ? resultsTable( trialRows ) : '' ) + '</div>';
		html += '<div class="ecimp2-actions"><button type="button" class="ecv2-btn ecv2-btn-primary" data-act="all-after-trial"' + ( state.busy ? ' disabled' : '' ) + '>' + esc( T.looksGood ) + '</button>' +
			'<button type="button" class="ecv2-btn" data-act="undo-trial" data-run="' + ( job ? job.id : 0 ) + '"' + ( state.busy ? ' disabled' : '' ) + '>' + esc( T.removeTrial ) + '</button></div>';
		return html;
	}

	function viewReport() {
		var run = state.results.run;
		var job = state.reportJob || state.job;
		var products = countsOf( job, [ 'product' ] );
		var categories = countsOf( job, [ 'category', 'tag' ] );
		var reviews = countsOf( job, [ 'review' ] );
		var customers = countsOf( job, [ 'customer' ] ); /* 6.0.9: customers and past orders */
		var orders = countsOf( job, [ 'order' ] );
		var all = countsOf( job );
		var html = stepsBar( 3, job && ( job.trial || job.trial_run ) ); /* a full run after a trial took the trial step */
		html += '<div class="ecimp2-panel ecimp2-head"><div><h2 class="ecimp2-h is-flat">' + esc( T.reportTitle ) + '</h2><p class="ecimp2-muted">' + esc( ( T.reportFrom || '%s' ).replace( '%s', job ? job.label : '' ) ) + ( job && job.when ? ' · ' + esc( job.when ) : '' ) + '</p></div>' +
			'<a class="ecv2-btn ecv2-btn-sm" href="' + esc( D.urls.report + '&run=' + run + '&nonce=' + encodeURIComponent( D.nonce ) ) + '">' + esc( T.download ) + '</a></div>';
		html += '<div class="ecimp2-kpis">' +
			'<div class="ecimp2-kpi"><b>' + fmt( products.imported ) + '</b><span>' + esc( T.products ) + ' · ' + esc( T.imported ).toLowerCase() + '</span></div>' +
			'<div class="ecimp2-kpi"><b>' + fmt( products.updated ) + '</b><span>' + esc( T.products ) + ' · ' + esc( T.updated ).toLowerCase() + '</span></div>' +
			'<div class="ecimp2-kpi"><b>' + fmt( products.skipped ) + '</b><span>' + esc( T.products ) + ' · ' + esc( T.skipped ).toLowerCase() + '</span></div>' +
			'<div class="ecimp2-kpi"><b>' + fmt( categories.imported ) + '</b><span>' + esc( T.categories ) + '</span></div>' +
			( reviews.imported ? '<div class="ecimp2-kpi"><b>' + fmt( reviews.imported ) + '</b><span>' + esc( T.reviews ) + '</span></div>' : '' ) +
			( customers.imported + customers.updated ? '<div class="ecimp2-kpi"><b>' + fmt( customers.imported + customers.updated ) + '</b><span>' + esc( T.customers || 'Customers' ) + '</span></div>' : '' ) +
			( orders.imported ? '<div class="ecimp2-kpi"><b>' + fmt( orders.imported ) + '</b><span>' + esc( T.orders || 'Past orders' ) + '</span></div>' : '' ) +
			'<div class="ecimp2-kpi' + ( all.failed ? ' is-bad' : '' ) + '"><b>' + fmt( all.notes + all.failed ) + '</b><span>' + esc( T.notes ) + '</span></div></div>';
		html += '<div class="ecimp2-panel"><div class="ecimp2-filter" role="group">' +
			'<button type="button" class="ecimp2-pill" data-act="filter" data-filter="notes" aria-pressed="' + ( 'notes' === state.results.filter ) + '">' + esc( T.notesTitle ) + '</button>' +
			'<button type="button" class="ecimp2-pill" data-act="filter" data-filter="all" aria-pressed="' + ( 'all' === state.results.filter ) + '">' + esc( T.everything ) + '</button></div>' +
			resultsTable( state.results.rows ) +
			( state.results.more ? '<div class="ecimp2-pad"><button type="button" class="ecv2-btn ecv2-btn-sm" data-act="more">' + esc( T.more ) + '</button></div>' : '' ) + '</div>';
		var checklist = ( job && T.checkBy && T.checkBy[ job.source ] ) || ( job && 'square' === job.source ? T.checkSquare : ( job && 'ecwid' === job.source ? T.checkEcwid : ( job && 'surecart' === job.source ? T.checkSurecart : ( job && 'spreadsheet' === job.source ? T.checkSheet : T.checkWoo ) ) ) );
		html += '<div class="ecimp2-grid2"><div class="ecimp2-panel"><h3 class="ecimp2-h3">' + esc( T.checklist ) + '</h3><ul class="ecimp2-list">';
		( ( T.checkBy && job && T.checkBy[ job.source ] ) || checklist || [] ).forEach( function ( item ) {
			html += '<li>' + esc( item ) + '</li>';
		} );
		html += '</ul></div>';
		var redirectsWords = job ? ( ( T.redirectsBy && T.redirectsBy[ job.source ] ) || ( 'woocommerce' === job.source ? T.redirects : '' ) ) : '';
		if ( redirectsWords ) {
			html += '<div class="ecimp2-panel"><label class="ecimp2-toggle" for="ecimp2-redirects"><input type="checkbox" id="ecimp2-redirects" data-act="redirects"' + ( D.redirects ? ' checked' : '' ) + ' /><span><b>' + esc( redirectsWords ) + '</b><small>' + esc( T.redirectsHint ) + '</small></span></label>' +
				'<p><a class="ecv2-btn ecv2-btn-sm" href="' + esc( D.urls.redirects + '&nonce=' + encodeURIComponent( D.nonce ) ) + '">' + esc( T.redirectsCsv ) + '</a></p></div>';
		}
		html += '</div>' + viewNext() + '<div class="ecimp2-actions">' +
			'<button type="button" class="ecv2-btn ecv2-btn-primary" data-act="dismiss">' + esc( T.done ) + '</button>' +
			( job ? '<button type="button" class="ecv2-btn" data-act="again" data-source="' + esc( job.source ) + '">' + esc( T.importAgain ) + '</button>' : '' ) +
			( run ? '<button type="button" class="ecv2-btn ecv2-btn-ghost ecimp2-danger" data-act="undo" data-run="' + run + '"' + ( state.busy ? ' disabled' : '' ) + '>' + esc( state.busy ? T.undoing : T.undo ) + '</button>' : '' ) + '</div>';
		return html;
	}

	/* ------------------------------------------------------------------ actions */

	function detect( id, fresh ) {
		if ( state.detecting[ id ] && ! fresh ) {
			return state.detecting[ id ]; /* one reading of a source at a time */
		}
		state.detecting[ id ] = post( 'ecv2_import_detect', { source: id, fresh: fresh ? 1 : 0 } ).then( function ( data ) {
			delete state.detecting[ id ];
			state.detect[ id ] = data;
			render();
			return data;
		} ).catch( function ( e ) {
			delete state.detecting[ id ];
			state.detect[ id ] = { status: e.message, available: false, counts: null, entities: [], fields: [], checks: [] };
			render();
		} );
		return state.detecting[ id ];
	}

	/* Read every source the page has no answer for ( one a finished import let go ). */
	function detectMissing() {
		( D.sources || [] ).forEach( function ( source ) {
			if ( ! state.detect[ source.id ] ) {
				detect( source.id, false );
			}
		} );
	}

	function readChoices() {
		var choices = { entities: [], fields: {} };
		app.querySelectorAll( '[data-entity]' ).forEach( function ( box ) {
			if ( box.checked && ! box.disabled ) {
				choices.entities.push( box.getAttribute( 'data-entity' ) );
			}
		} );
		app.querySelectorAll( '[data-field]' ).forEach( function ( input ) {
			choices.fields[ input.getAttribute( 'data-field' ) ] = 'checkbox' === input.type ? ( input.checked ? '1' : '0' ) : input.value;
		} );
		return choices;
	}

	function start( trial, choices ) {
		state.busy = true;
		state.error = '';
		render();
		post( 'ecv2_import_start', { source: state.source, trial: trial ? 1 : 0, entities: choices.entities, fields: choices.fields } ).then( function ( data ) {
			state.busy = false;
			state.job = data.job;
			state.view = 'run';
			render();
			afterStep();
		} ).catch( function ( e ) {
			state.busy = false;
			state.error = e.message;
			render();
		} );
	}

	function stepLoop() {
		if ( state.stepping || ! state.job || 'running' !== state.job.status ) {
			return;
		}
		state.stepping = true;
		post( 'ecv2_import_step', {} ).then( function ( data ) {
			state.stepping = false;
			state.job = data.job;
			if ( data.runs ) {
				state.runs = data.runs;
			}
			afterStep( data.job && data.job.wait > 0 ? Math.min( 120, data.job.wait ) * 1000 : ( data.job && data.job.busy ? 2000 : 250 ) );
		} ).catch( function ( e ) {
			state.stepping = false;
			state.error = e.message;
			render();
			window.setTimeout( stepLoop, 5000 );
		} );
	}

	function afterStep( wait ) {
		var job = state.job;
		if ( ! job ) {
			state.view = 'home';
			render();
			return;
		}
		if ( 'running' === job.status ) {
			state.view = 'run';
			render();
			window.setTimeout( stepLoop, wait || 250 );
			return;
		}
		if ( 'paused' === job.status ) {
			state.view = 'run';
			render();
			return;
		}
		/* 6.0.9: a run changes what a source holds for this store ( imported before ), and a key kept for one import ( SureCart ) goes when it ends: read it again next time. */
		if ( ( ! job.trial || 'done' !== job.status ) && ! state.detecting[ job.source ] && state.detect[ job.source ] ) {
			delete state.detect[ job.source ];
			detect( job.source, false );
		}
		if ( 'done' === job.status ) {
			state.error = '';
			if ( job.trial ) {
				loadResults( job.id, 'all', false ).then( function () {
					state.view = 'trial';
					render();
				} );
			} else {
				delete state.detect[ job.source ]; /* 6.0.9: what the source has now ( a spreadsheet's file goes once it is in ) */
				openReport( job.id, job );
			}
			return;
		}
		state.view = 'home';
		render();
	}

	function loadResults( run, filter, append ) {
		var offset = append ? state.results.rows.length : 0;
		return post( 'ecv2_import_results', { run: run, filter: filter, offset: offset } ).then( function ( data ) {
			state.results.run = run;
			state.results.filter = filter;
			state.results.rows = append ? state.results.rows.concat( data.rows ) : data.rows;
			state.results.more = data.more;
			state.results.counts = data.counts;
			if ( data.run ) {
				state.reportJob = {
					id: data.run.id,
					label: data.run.label,
					source: data.run.source,
					trial: data.run.trial,
					trial_run: data.run.trial_run || 0,
					counts: data.run.counts,
					when: ''
				};
				( state.runs || [] ).forEach( function ( r ) {
					if ( r.id === data.run.id ) {
						state.reportJob.when = r.when;
					}
				} );
			}
		} ).catch( function ( e ) {
			state.error = e.message;
		} );
	}

	function openReport( run ) {
		state.view = 'report';
		state.reportJob = null;
		state.next = { run: run, source: '', steps: null, busy: '', message: '', error: '' };
		loadResults( run, 'notes', false ).then( function () {
			render();
			var job = state.reportJob || state.job;
			if ( job && job.source ) {
				loadNext( run, job.source, '' );
			}
		} );
	}

	/* 6.0.9: the report's next steps, after doing one when act is given. */
	function loadNext( run, source, act ) {
		state.next.run = run;
		state.next.source = source;
		state.next.error = '';
		state.next.busy = act || '';
		if ( act ) {
			state.next.message = '';
			render();
		}
		return post( 'ecv2_import_next', { source: source, run: run, 'do': act || '' } ).then( function ( data ) {
			state.next.busy = '';
			state.next.steps = data.steps || [];
			state.next.message = data.message || state.next.message;
			D.redirects = !! data.redirects;
			render();
			if ( act ) {
				var box = document.getElementById( 'ecimp2-next' );
				if ( box ) {
					box.setAttribute( 'tabindex', '-1' );
					box.focus();
				}
			}
		} ).catch( function ( e ) {
			state.next.busy = '';
			state.next.error = e.message;
			render();
		} );
	}

	/* 6.0.9: connect a source with a key ( or this site's own connection ). */
	function connect( values ) {
		state.connect.busy = true;
		state.connect.error = '';
		state.connect.field = '';
		/* 6.0.9: what was typed stays when the form is drawn again ( a refused key ); a secret never does. */
		state.connect.typed = {};
		Object.keys( values || {} ).forEach( function ( key ) {
			var input = app.querySelector( '[data-connect="' + key + '"]' );
			if ( input && ! input.closest( '.ecimp2-secret' ) ) {
				state.connect.typed[ key ] = values[ key ];
			}
		} );
		render();
		post( 'ecv2_import_connect', { source: state.source, values: values } ).then( function ( data ) {
			state.connect = { other: false, busy: false, error: '', field: '' };
			state.notice = data.message || '';
			delete state.detect[ state.source ];
			render();
			detect( state.source, true );
		} ).catch( function ( e ) {
			state.connect.busy = false;
			state.connect.error = e.message;
			state.connect.field = e.field || '';
			render();
			var input = app.querySelector( '[aria-invalid="true"]' ) || app.querySelector( '[data-connect]' ) || app.querySelector( '[data-act="connect-site"]' );
			if ( input ) {
				input.focus();
			}
		} );
	}

	function undo( run, then ) {
		state.busy = true;
		render();
		var loop = function () {
			post( 'ecv2_import_undo', { run: run } ).then( function ( data ) {
				state.runs = data.runs || state.runs;
				state.job = data.job;
				if ( ! data.done ) {
					loop();
					return;
				}
				state.busy = false;
				state.notice = T.undone;
				then();
			} ).catch( function ( e ) {
				state.busy = false;
				state.error = e.message;
				render();
			} );
		};
		loop();
	}

	function control( action ) {
		return post( 'ecv2_import_control', { 'do': action } ).then( function ( data ) {
			state.job = data.job;
			state.runs = data.runs || state.runs;
			return data;
		} ).catch( function ( e ) {
			state.error = e.message;
			render();
		} );
	}

	app.addEventListener( 'click', function ( event ) {
		var el = event.target.closest( '[data-act]' );
		if ( ! el || el.disabled || 'redirects' === el.getAttribute( 'data-act' ) ) {
			return;
		}
		var act = el.getAttribute( 'data-act' );
		state.notice = '';
		if ( 'setup' === act || 'again' === act ) {
			state.source = el.getAttribute( 'data-source' );
			state.choices = null;
			state.connect = { other: false, busy: false, error: '', field: '' };
			state.file = { busy: false, error: '', csv: false, drag: false };
			state.view = 'setup';
			state.error = '';
			if ( 'again' === act ) {
				control( 'dismiss' );
			}
			render();
			if ( ! state.detect[ state.source ] || 'again' === act ) {
				detect( state.source, 'again' === act );
			}
		} else if ( 'connect-site' === act ) {
			connect( { use_site: 1 } );
		} else if ( 'connect-other' === act ) {
			state.connect.other = true;
			state.connect.error = '';
			render();
			var first = app.querySelector( '[data-connect]' );
			if ( first ) {
				first.focus();
			}
		} else if ( 'copy' === act ) {
			var text = el.getAttribute( 'data-copy' ) || '';
			var done = function () {
				el.textContent = T.copied;
				window.setTimeout( function () {
					el.textContent = T.copy;
				}, 2000 );
			};
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( text ).then( done, function () {} );
			} else {
				var area = document.createElement( 'textarea' );
				area.value = text;
				document.body.appendChild( area );
				area.select();
				try {
					document.execCommand( 'copy' );
					done();
				} catch ( e ) {}
				document.body.removeChild( area );
			}
		} else if ( 'toggle-secret' === act ) {
			var secret = document.getElementById( el.getAttribute( 'data-for' ) );
			if ( secret ) {
				var shown = 'text' === secret.type;
				secret.type = shown ? 'password' : 'text';
				el.setAttribute( 'aria-pressed', shown ? 'false' : 'true' );
				el.textContent = shown ? T.show : T.hide;
			}
		} else if ( 'disconnect' === act ) {
			if ( window.confirm( T.disconnectAsk ) ) {
				var from = el.getAttribute( 'data-source' );
				post( 'ecv2_import_disconnect', { source: from } ).then( function ( data ) {
					state.notice = data.message || '';
					state.connect = { other: false, busy: false, error: '', field: '' };
					delete state.detect[ from ];
					render();
					detect( from, true );
				} ).catch( function ( e ) {
					state.error = e.message;
					render();
				} );
			}
		} else if ( 'forget-file' === act ) {
			if ( window.confirm( T.removeAsk ) ) {
				var owner = state.source;
				post( 'ecv2_import_forget_file', { source: owner } ).then( function ( data ) {
					state.notice = data.message || '';
					state.file = { busy: false, error: '', csv: false, drag: false };
					return detect( owner, true );
				} ).then( function () {
					var choose = app.querySelector( '#ecimp2-file-input' );
					if ( choose ) {
						choose.focus();
					}
				} ).catch( function ( e ) {
					state.error = e.message;
					render();
				} );
			}
		} else if ( 'next' === act ) {
			var ask = el.getAttribute( 'data-confirm' );
			if ( ! ask || window.confirm( ask ) ) {
				loadNext( state.next.run, state.next.source, el.getAttribute( 'data-do' ) );
			}
		} else if ( 'recheck' === act ) {
			delete state.detect[ el.getAttribute( 'data-source' ) ];
			render();
			detect( el.getAttribute( 'data-source' ), true );
		} else if ( 'home' === act ) {
			state.view = 'home';
			state.error = '';
			render();
			detectMissing();
		} else if ( 'try' === act || 'all' === act ) {
			state.choices = readChoices();
			start( 'try' === act, state.choices );
		} else if ( 'all-after-trial' === act ) {
			var settings = ( state.job && state.job.settings ) || {};
			state.source = state.job ? state.job.source : state.source;
			start( false, state.choices || { entities: settings.entities || [], fields: settings.fields || {} } );
		} else if ( 'undo-trial' === act ) {
			var trialJob = state.job;
			if ( trialJob ) {
				state.source = trialJob.source;
				state.choices = state.choices || { entities: ( trialJob.settings || {} ).entities || [], fields: ( trialJob.settings || {} ).fields || {} };
			}
			undo( parseInt( el.getAttribute( 'data-run' ), 10 ), function () {
				state.view = 'setup';
				render();
				if ( ! state.detect[ state.source ] ) {
					detect( state.source, false );
				}
			} );
		} else if ( 'pause' === act || 'resume' === act ) {
			control( act ).then( function () {
				afterStep();
			} );
		} else if ( 'stop' === act ) {
			if ( window.confirm( T.stopAsk ) ) {
				control( 'cancel' ).then( function () {
					if ( state.job ) {
						openReport( state.job.id );
					} else {
						state.view = 'home';
						render();
					}
				} );
			}
		} else if ( 'filter' === act ) {
			loadResults( state.results.run, el.getAttribute( 'data-filter' ), false ).then( render );
		} else if ( 'more' === act ) {
			loadResults( state.results.run, state.results.filter, true ).then( render );
		} else if ( 'open-report' === act ) {
			openReport( parseInt( el.getAttribute( 'data-run' ), 10 ) );
		} else if ( 'undo' === act ) {
			if ( window.confirm( T.undoAsk ) ) {
				undo( parseInt( el.getAttribute( 'data-run' ), 10 ), function () {
					state.view = 'home';
					render();
				} );
			}
		} else if ( 'dismiss' === act ) {
			control( 'dismiss' ).then( function () {
				state.view = 'home';
				render();
				detectMissing();
			} );
		}
	} );

	/* 6.0.9: a file dropped on the drop area, or chosen. */
	app.addEventListener( 'dragover', function ( event ) {
		if ( event.target.closest && event.target.closest( '[data-file-drop]' ) && ! state.file.busy ) {
			event.preventDefault();
			if ( ! state.file.drag ) {
				state.file.drag = true;
				event.target.closest( '[data-file-drop]' ).classList.add( 'is-drag' );
			}
		}
	} );
	app.addEventListener( 'dragleave', function ( event ) {
		var drop = event.target.closest ? event.target.closest( '[data-file-drop]' ) : null;
		if ( drop && ( ! event.relatedTarget || ! drop.contains( event.relatedTarget ) ) ) {
			state.file.drag = false;
			drop.classList.remove( 'is-drag' );
		}
	} );
	app.addEventListener( 'drop', function ( event ) {
		var drop = event.target.closest ? event.target.closest( '[data-file-drop]' ) : null;
		if ( ! drop ) {
			return;
		}
		event.preventDefault();
		state.file.drag = false;
		var files = event.dataTransfer && event.dataTransfer.files ? event.dataTransfer.files : null;
		if ( files && files.length && ! state.file.busy ) {
			upload( files[0] );
		}
	} );

	app.addEventListener( 'change', function ( event ) {
		var el = event.target;
		if ( el && el.hasAttribute && el.hasAttribute( 'data-file-input' ) ) {
			if ( el.files && el.files.length && ! state.file.busy ) {
				upload( el.files[0] );
			}
			return;
		}
		if ( el && 'redirects' === el.getAttribute( 'data-act' ) ) {
			post( 'ecv2_import_redirects', { on: el.checked ? 1 : 0 } ).then( function ( data ) {
				D.redirects = !! data.on;
			} ).catch( function ( e ) {
				el.checked = ! el.checked;
				state.error = e.message;
				render();
			} );
		}
	} );

	app.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.hasAttribute( 'data-connect-form' ) ) {
			return;
		}
		event.preventDefault();
		if ( state.connect.busy ) {
			return;
		}
		var values = {};
		form.querySelectorAll( '[data-connect]' ).forEach( function ( input ) {
			values[ input.getAttribute( 'data-connect' ) ] = input.value;
		} );
		connect( values );
	} );

	/* ------------------------------------------------------------------ start */

	if ( ! D.ready ) {
		app.innerHTML = '';
		return;
	}
	/* 6.0.8 ( #805 ): wp_localize_script() hands the flags over as the strings "1" / "0", and "0" reads as true: every visit said
	   Square did not finish connecting ( and, with the Square card open, that it connected ). */
	var connected = ( '1' === String( D.connected ) );
	var failed = ( '1' === String( D.failed ) );
	if ( connected && 'square' === D.open ) {
		state.notice = T.connectedOk;
	}
	if ( failed ) {
		state.error = T.connectFailed;
	}
	/* The result is said once: the address loses it, so a reload doesn't say it again. */
	if ( ( failed || connected ) && window.history && window.history.replaceState ) {
		try {
			var back = new URL( window.location.href );
			back.searchParams.delete( 'error' );
			back.searchParams.delete( 'connected' );
			window.history.replaceState( window.history.state, '', back.toString() );
		} catch ( e ) {}
	}
	if ( isOpen( state.job ) ) {
		afterStep();
	} else if ( state.job && 'done' === state.job.status ) {
		afterStep();
	} else if ( D.open && sourceOf( D.open ) ) {
		state.source = D.open;
		state.view = 'setup';
		render();
		detect( D.open, connected ); /* fresh only right after connecting ( "0" was read as true: every open asked the source again ) */
	} else {
		render();
	}
	( D.sources || [] ).forEach( function ( source ) {
		if ( ! state.detect[ source.id ] && source.id !== state.source ) {
			detect( source.id, false );
		}
	} );
}() );
