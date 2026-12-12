/**
 * Flowchart block: steps to a Mermaid definition.
 *
 * Pure: no DOM, no WordPress. The editor loads it as a plain script, which
 * puts the functions on `window.uamswpFlowchart`; Node loads it with
 * require() for the tests in tests/js. The definition is generated, never
 * typed, so no step title can change the diagram's syntax (docs/SPEC.md,
 * section 4).
 *
 * How a label is written, and why (docs/STATUS.md, "Mermaid labels"):
 * Mermaid 12.4.1 with `htmlLabels: false` draws labels as SVG text and does
 * not decode its numeric entity codes there (`#35;` shows as `&#35;`); of the
 * entities, it decodes only `&amp;`, `&lt;` and `&gt;`. So a label is written
 * as typed, inside double quotes, and only what Mermaid would read as
 * something other than text is changed:
 *
 * - a straight double quote, which would end the string, becomes a curly
 *   one, opening and closing in turn;
 * - `#` or `&` that starts something Mermaid would decode as an entity
 *   (`#35;`, `#quot;`, `&amp;`) gets a word joiner (U+2060) after it, so it
 *   shows as typed;
 * - `%%`, which starts a Mermaid comment or directive, gets a word joiner
 *   between the two signs;
 * - `<` and `>` become the single angle quotation marks U+2039 and U+203A:
 *   Mermaid drops a bare `>` and reads a bare `<` as the start of a tag, and
 *   `&lt;` and `&gt;`, which it does decode, show as typed when it breaks a
 *   word too long for the box in the middle of one. The chart is decorative;
 *   the text version on the page keeps the real characters;
 * - a label that starts with a backtick gets a word joiner before it, so it
 *   is not read as a Mermaid Markdown string;
 * - line breaks, tabs and other control characters become spaces, and runs
 *   of spaces become one.
 *
 * A word joiner is a default-ignorable character: it takes no space, draws
 * nothing and is not a place to break a line.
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

	var WORD_JOINER = '\u2060';

	/** Node fill, border, text and connector colors (docs/SPEC.md, section 5). */
	var COLORS = {
		fill: '#FAF8F9',
		border: '#9D2235',
		text: '#212121',
		line: '#5D5B5C',
		edgeLabelBackground: '#FFFFFF',
	};

	var FONT_FAMILY = 'Arial, Helvetica, sans-serif';

	/**
	 * The configuration Mermaid renders with: strict security, labels as SVG
	 * text (no HTML in a foreignObject), the base theme in the brand colors,
	 * Arial, and explicit width and height on the SVG so it has a size when
	 * shown as an image.
	 */
	var MERMAID_CONFIG = {
		startOnLoad: false,
		securityLevel: 'strict',
		htmlLabels: false,
		theme: 'base',
		fontFamily: FONT_FAMILY,
		themeVariables: {
			fontFamily: FONT_FAMILY,
			primaryColor: COLORS.fill,
			primaryBorderColor: COLORS.border,
			primaryTextColor: COLORS.text,
			lineColor: COLORS.line,
			edgeLabelBackground: COLORS.edgeLabelBackground,
			background: '#FFFFFF',
		},
		flowchart: {
			useMaxWidth: false,
		},
	};

	/**
	 * A value as a string: strings as they are, anything else empty.
	 *
	 * @param {*} value
	 * @return {string}
	 */
	function str( value ) {
		return typeof value === 'string' ? value : '';
	}

	/**
	 * A step list as an array of plain objects; anything else is dropped.
	 *
	 * @param {*} steps
	 * @return {Array<Object>}
	 */
	function stepList( steps ) {
		if ( ! Array.isArray( steps ) ) {
			return [];
		}

		return steps.map( function ( step ) {
			return step && typeof step === 'object' && ! Array.isArray( step ) ? step : {};
		} );
	}

	/**
	 * A step's choices as an array of plain objects.
	 *
	 * @param {Object} step
	 * @return {Array<Object>}
	 */
	function choiceList( step ) {
		if ( ! Array.isArray( step.choices ) ) {
			return [];
		}

		return step.choices.map( function ( choice ) {
			return choice && typeof choice === 'object' && ! Array.isArray( choice ) ? choice : {};
		} );
	}

	/**
	 * Text as a Mermaid label body, to go inside double quotes.
	 *
	 * @param {*} text
	 * @return {string}
	 */
	function encodeLabel( text ) {
		var out = str( text )
			// Control characters, line breaks and tabs become spaces.
			.replace( /[\u0000-\u001F\u007F-\u009F]/g, ' ' )
			// A word joiner already in the text is dropped, so the only ones
			// in a label are the ones added here.
			.replace( /\u2060/g, '' )
			.replace( /\s+/g, ' ' )
			.trim();

		// Straight double quotes become curly ones, opening and closing in turn.
		var open = true;

		out = out.replace( /"/g, function () {
			var quote = open ? '\u201C' : '\u201D';

			open = ! open;

			return quote;
		} );

		// `#` or `&` that starts an entity-like sequence shows as typed.
		out = out.replace( /([#&])(?=#?[A-Za-z0-9]+;)/g, '$1' + WORD_JOINER );

		// `%%` would start a Mermaid comment or directive.
		out = out.replace( /%(?=%)/g, '%' + WORD_JOINER );

		// Angle brackets as single angle quotation marks, which every font the
		// chart names has.
		out = out.replace( /</g, '\u2039' ).replace( />/g, '\u203A' );

		// A leading backtick would start a Markdown string.
		if ( out.charAt( 0 ) === '`' ) {
			out = WORD_JOINER + out;
		}

		// An empty label does not parse in every shape.
		return out === '' ? WORD_JOINER : out;
	}

	/**
	 * The Mermaid definition for a list of steps.
	 *
	 * Node ids are `s1`, `s2` and so on by position. A decision is a
	 * diamond; a step that ends the flowchart is a stadium; any other step is
	 * a rounded box. A next step points to the step below when its target is
	 * empty, to the named step, or nowhere when it ends. A choice points to its
	 * target. A target naming no step draws no line: the save checks stop
	 * such a flowchart before it is drawn.
	 *
	 * @param {*} steps The block's `steps` attribute.
	 * @return {string}
	 */
	function toMermaid( steps ) {
		var list = stepList( steps );
		var index = {};
		var lines = [ 'flowchart TD' ];
		var edges = [];

		list.forEach( function ( step, i ) {
			var id = str( step.id );

			if ( id !== '' && ! Object.prototype.hasOwnProperty.call( index, id ) ) {
				index[ id ] = i;
			}
		} );

		function nodeId( i ) {
			return 's' + ( i + 1 );
		}

		function targetOf( value ) {
			var id = str( value );

			return Object.prototype.hasOwnProperty.call( index, id ) ? index[ id ] : -1;
		}

		list.forEach( function ( step, i ) {
			var label = '"' + encodeLabel( step.title ) + '"';

			if ( str( step.type ) === 'decision' ) {
				lines.push( '  ' + nodeId( i ) + '{' + label + '}' );

				choiceList( step ).forEach( function ( choice ) {
					var target = targetOf( choice.target );

					if ( target !== -1 ) {
						edges.push(
							'  ' + nodeId( i ) + ' -- "' + encodeLabel( choice.label ) + '" --> ' + nodeId( target )
						);
					}
				} );

				return;
			}

			var next = str( step.next );
			var target = -1;
			var ends = false;

			if ( next === 'end' || ( next === '' && i === list.length - 1 ) ) {
				ends = true;
			} else if ( next === '' ) {
				target = i + 1;
			} else {
				target = targetOf( next );
			}

			lines.push( '  ' + nodeId( i ) + ( ends ? '([' + label + '])' : '(' + label + ')' ) );

			if ( target !== -1 ) {
				edges.push( '  ' + nodeId( i ) + ' --> ' + nodeId( target ) );
			}
		} );

		lines = lines.concat( edges );
		lines.push(
			'  classDef default fill:' + COLORS.fill + ',stroke:' + COLORS.border + ',stroke-width:2px,color:' + COLORS.text
		);

		if ( edges.length > 0 ) {
			lines.push( '  linkStyle default stroke:' + COLORS.line + ',stroke-width:2px' );
		}

		return lines.join( '\n' ) + '\n';
	}

	return {
		MERMAID_CONFIG: MERMAID_CONFIG,
		encodeLabel: encodeLabel,
		toMermaid: toMermaid,
	};
} );
