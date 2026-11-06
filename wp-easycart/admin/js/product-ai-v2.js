/**
 * Write with AI in the product editor ( 6.0.7 ): the description, short description, specifications and the search engine listing
 * written by the site's AI ( WordPress's AI Client, AJAX ecv2_product_ai ). The text goes into the field like typing would, so the
 * section shows as unsaved and nothing is kept until the merchant saves; Undo puts back what the field held.
 *
 * @package wp-easycart
 * @since 6.0.7
 */
/* global jQuery, tinymce, ajaxurl */
( function( $ ) {
	'use strict';
	var C = window.wpecProductAi;
	if ( ! C || ! C.ready ) {
		return;
	}
	var T = C.text || {};
	var before = {}; /* field => the text it held before the AI wrote, while Undo can put it back */
	var writing = {}; /* field => true while this script sets its value */

	function info( field ) {
		return ( C.fields && C.fields[ field ] ) || null;
	}
	function editor( field ) {
		if ( typeof tinymce === 'undefined' || ! tinymce.get ) {
			return null;
		}
		var ed = tinymce.get( field );
		return ( ed && ed.initialized && $( '#wp-' + field + '-wrap' ).hasClass( 'tmce-active' ) ) ? ed : null;
	}
	function value( field ) {
		var ed = editor( field );
		if ( ed ) {
			return ed.getContent();
		}
		var el = document.getElementById( field );
		return el ? el.value : '';
	}
	function put( field, text ) {
		var ed = editor( field ), el = document.getElementById( field );
		writing[ field ] = true;
		if ( ed ) {
			ed.setContent( text );
			ed.save();
			ed.fire( 'change' );
		} else if ( el ) {
			el.value = text;
			$( el ).trigger( 'input' ).trigger( 'change' );
		}
		writing[ field ] = false;
	}
	function note( field ) {
		var id = 'ecdv2_ai_note_' + field, el = document.getElementById( id );
		if ( el ) {
			return $( el );
		}
		var $note = $( '<p class="ecdv2-ai-note" role="status" aria-live="polite"></p>' ).attr( 'id', id );
		var $wrap = $( '#wp-' + field + '-wrap' );
		var $count = $( '[data-ecdv2-count-for="' + field + '"]' );
		if ( $wrap.length ) {
			$wrap.after( $note );
		} else if ( $count.length ) {
			$count.after( $note );
		} else {
			$( '#' + field ).after( $note );
		}
		return $note;
	}
	function say( field, text, kind, withUndo ) {
		var $note = note( field ).removeClass( 'is-error is-done' ).empty();
		if ( kind ) {
			$note.addClass( 'is-' + kind );
		}
		$note.append( $( '<span></span>' ).text( text ) );
		if ( withUndo ) {
			$note.append( ' ' ).append( $( '<button type="button" class="ecdv2-ai-undo"></button>' ).attr( 'data-ecdv2-ai-undo', field ).text( T.undo || 'Undo' ) );
		}
	}
	function button( field ) {
		return $( '[data-ecdv2-ai="' + field + '"]' );
	}
	function label( field, busy ) {
		var $btn = button( field );
		$btn.prop( 'disabled', !! busy ).attr( 'aria-busy', busy ? 'true' : null ).toggleClass( 'is-busy', !! busy );
		$btn.find( '.ecdv2-ai-btn-t' ).text( busy ? ( T.busy || 'Writing…' ) : ( before.hasOwnProperty( field ) ? ( T.again || 'Write again' ) : $btn.data( 'ecdv2AiLabel' ) ) );
	}
	/* Once the merchant changes the text the AI wrote, Undo would throw that away: it goes. */
	function watch( field ) {
		var ed = typeof tinymce !== 'undefined' && tinymce.get ? tinymce.get( field ) : null;
		var drop = function() {
			if ( ! writing[ field ] && before.hasOwnProperty( field ) ) {
				delete before[ field ];
				$( '#ecdv2_ai_note_' + field + ' .ecdv2-ai-undo' ).remove();
			}
		};
		if ( ed && ! ed.wpecAiWatched ) {
			ed.wpecAiWatched = true;
			ed.on( 'input keyup paste cut', drop );
		}
		$( document ).off( 'input.wpecai' + field ).on( 'input.wpecai' + field, '#' + field, drop );
	}
	function page( field ) {
		var out = {
			title: $( '#title' ).val() || '',
			description: value( 'description' ),
			short_description: $( '#short_description' ).val() || '',
			specifications: value( 'specifications' ),
			seo_description: $( '#seo_description' ).val() || '',
			field: value( field )
		};
		return out;
	}
	function write( field ) {
		var meta = info( field );
		if ( ! meta ) {
			return;
		}
		if ( $( '#title' ).length && '' === $.trim( $( '#title' ).val() || '' ) ) {
			say( field, T.no_name || '', 'error' );
			return;
		}
		var held = value( field );
		label( field, true );
		say( field, T.busy || 'Writing…' );
		$.post( ajaxurl, {
			action: C.action,
			nonce: C.nonce,
			field: field,
			product_id: C.product,
			page: JSON.stringify( page( field ) )
		} ).done( function( r ) {
			if ( ! r || ! r.success || ! r.data ) {
				label( field, false );
				say( field, ( r && r.data && r.data.message ) || T.failed || '', 'error' );
				return;
			}
			if ( ! before.hasOwnProperty( field ) ) {
				before[ field ] = held;
			}
			put( field, meta.rich && r.data.html ? r.data.html : r.data.text );
			watch( field );
			label( field, false );
			say( field, T.done || '', 'done', true );
		} ).fail( function() {
			label( field, false );
			say( field, T.failed || '', 'error' );
		} );
	}

	$( function() {
		$( '[data-ecdv2-ai]' ).each( function() {
			$( this ).data( 'ecdv2AiLabel', $( this ).find( '.ecdv2-ai-btn-t' ).text() );
		} );
	} );
	$( document ).on( 'click', '[data-ecdv2-ai]', function( e ) {
		e.preventDefault();
		write( $( this ).attr( 'data-ecdv2-ai' ) );
	} );
	$( document ).on( 'click', '[data-ecdv2-ai-undo]', function() {
		var field = $( this ).attr( 'data-ecdv2-ai-undo' );
		if ( ! before.hasOwnProperty( field ) ) {
			return;
		}
		put( field, before[ field ] );
		delete before[ field ];
		label( field, false );
		say( field, T.undone || '' );
		button( field ).trigger( 'focus' );
	} );
}( jQuery ) );
