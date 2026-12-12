/**
 * Flowchart block: the fingerprint of the steps a chart was drawn from.
 *
 * The same fingerprint as includes/Fingerprint.php, which the page uses to
 * show a stored chart only beside the steps it was drawn from (docs/SPEC.md,
 * section 4). Pure: no DOM, no WordPress. The editor loads it as a plain
 * script, which puts the functions on `window.uamswpFlowchart`; Node loads it
 * with require() for the tests in tests/js.
 *
 * The input is the version `1`, then for each step, in order, its id, title,
 * type and next target, then each choice's label and target, read from the
 * stored `steps` attribute as it is. Fields are joined with U+001F, a step's
 * choices are each led by U+001D, steps are joined with U+001E, and the
 * version is followed by U+001C. A value that is not a string counts as an
 * empty one. `details` and the intro are left out, because the chart does not
 * show them. The fingerprint is the SHA-256 of that input's UTF-8 bytes, as
 * lowercase hex.
 */
( function ( root, factory ) {
	'use strict';

	var api = factory();

	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	} else {
		root.uamswpFlowchart = Object.assign( root.uamswpFlowchart || {}, api );
	}
} )( typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	var VERSION = '1';
	var FS = '\u001C';
	var GS = '\u001D';
	var RS = '\u001E';
	var US = '\u001F';

	function str( value ) {
		return typeof value === 'string' ? value : '';
	}

	function isRecord( value ) {
		return value !== null && typeof value === 'object' && ! Array.isArray( value );
	}

	/**
	 * The text the fingerprint is the hash of.
	 *
	 * @param {*} steps The block's `steps` attribute.
	 * @return {string}
	 */
	function fingerprintInput( steps ) {
		var list = Array.isArray( steps ) ? steps : [];

		return (
			VERSION +
			FS +
			list
				.map( function ( value ) {
					var step = isRecord( value ) ? value : {};
					var choices = Array.isArray( step.choices ) ? step.choices : [];
					var record = [ str( step.id ), str( step.title ), str( step.type ), str( step.next ) ].join( US );

					choices.forEach( function ( item ) {
						var choice = isRecord( item ) ? item : {};

						record += GS + str( choice.label ) + US + str( choice.target );
					} );

					return record;
				} )
				.join( RS )
		);
	}

	/**
	 * The fingerprint: SHA-256 of the input, as lowercase hex.
	 *
	 * @param {*} steps The block's `steps` attribute.
	 * @return {Promise<string>}
	 */
	function fingerprint( steps ) {
		var bytes = new TextEncoder().encode( fingerprintInput( steps ) );

		return globalThis.crypto.subtle.digest( 'SHA-256', bytes ).then( function ( buffer ) {
			return Array.prototype.map
				.call( new Uint8Array( buffer ), function ( byte ) {
					return ( byte < 16 ? '0' : '' ) + byte.toString( 16 );
				} )
				.join( '' );
		} );
	}

	return {
		fingerprint: fingerprint,
		fingerprintInput: fingerprintInput,
	};
} );
