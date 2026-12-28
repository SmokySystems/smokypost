/**
 * Sends the texts of SmokyPost's own forms, editor box and "Share now" requests packed as hex, so that server firewalls
 * (ModSecurity and others) do not mistake code or words in them for an attack. Unpacked by the class SafePost.
 */
( function () {
	'use strict';

	// Many firewalls refuse requests above 128 KB. Hex doubles the size, so larger data is sent as it is.
	var MAX = 120000;

	function pack( formData, names ) {
		var enc = new window.TextEncoder(), dec = new window.TextDecoder(), list = [], hex;

		names.forEach( function ( name ) {
			var v = formData.getAll( name );
			if ( 1 === v.length && 'string' === typeof v[ 0 ] && v[ 0 ] && ! /\[\]$/.test( name ) ) {
				// Broken characters (half an emoji) would make the list unreadable for PHP.
				list.push( [ name, dec.decode( enc.encode( v[ 0 ].replace( /\r\n|\r|\n/g, '\r\n' ) ) ) ] );
			}
		} );
		if ( ! list.length ) {
			return;
		}
		hex = Array.from( enc.encode( JSON.stringify( list ) ), function ( b ) {
			return ( b < 16 ? '0' : '' ) + b.toString( 16 );
		} ).join( '' );
		if ( hex.length > MAX ) {
			return;
		}
		list.forEach( function ( pair ) {
			formData.delete( pair[ 0 ] );
		} );
		formData.append( 'smokypost_packed', hex );
	}

	// For requests sent by script ("Share now"): every text except what WordPress needs to find the handler.
	window.smokypostPack = function ( formData ) {
		var names = [];
		if ( window.TextEncoder && formData.forEach ) {
			formData.forEach( function ( value, name ) {
				if ( -1 === [ 'action', 'nonce', 'post_id' ].indexOf( name ) ) {
					names.push( name );
				}
			} );
			pack( formData, names );
		}
		return formData;
	};

	document.addEventListener( 'formdata', function ( e ) {
		var action = e.target.querySelector( 'input[name="action"]' ),
			own = action && 0 === action.value.indexOf( 'smokypost_' ),
			names = [];

		if ( ! window.TextEncoder ) {
			return; // Old browser: the fields are sent as they are.
		}
		e.target.querySelectorAll( 'textarea[name], input[type="text"][name], input[type="search"][name], input[type="url"][name], input:not([type])[name]' ).forEach( function ( f ) {
			// In the post editor only the fields of the SmokyPost box.
			if ( own || 0 === f.name.indexOf( 'smokypost_' ) ) {
				names.push( f.name );
			}
		} );
		pack( e.formData, names );
	} );
}() );
