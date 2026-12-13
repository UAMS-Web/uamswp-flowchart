/**
 * Flowchart block: the checks that lock saving, as the editor runs them.
 *
 * Pure: no DOM, no WordPress. The editor loads it as a plain script, which
 * puts the functions on `window.uamswpFlowchart`; Node loads it with
 * require() for the tests in tests/js.
 *
 * It mirrors two PHP classes, so the editor and the page agree on what a
 * flowchart is and what is wrong with it:
 *
 * - `normalize()` is `includes/Sanitizer.php`: text made plain and cut to
 *   length, entries that are not objects dropped, at most 20 steps and 4
 *   choices. It returns how many warnings the sanitizer would give, because
 *   any warning hides the chart on the page.
 * - `check()` is `includes/Checker.php`: the five checks in docs/SPEC.md,
 *   section 3, plus a next step whose target names no step. Each problem is
 *   reported once, in the Checker's order, with the same code, step, title
 *   and choice.
 *
 * tests/Fixtures/checks/expected.json holds the expected problems for every fixture
 * and for edge cases; tests/js/checks.test.js and tests/Unit/ChecksParityTest.php
 * hold both implementations to it.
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

	/** The sanitizer's limits (includes/Sanitizer.php). */
	var LIMITS = {
		steps: 20,
		choices: 4,
		title: 80,
		details: 300,
		label: 40,
	};

	var END = 'end';

	/*
	 * PHP's `/[\s\p{Cc}]+/u`: with the u modifier, \s is Unicode white space,
	 * which is the separators (\p{Z}) and the control characters it already
	 * names. JavaScript's own \s also takes U+FEFF, which PHP keeps, so the
	 * class is spelled out.
	 */
	var SPACE_RUNS = /[\p{Z}\p{Cc}]+/gu;

	/**
	 * Plain text, as Sanitizer::text(): runs of white space and control
	 * characters made one space, then trimmed. Anything but a string is empty.
	 *
	 * @param {*} value
	 * @return {string}
	 */
	function text( value ) {
		if ( typeof value !== 'string' ) {
			return '';
		}

		return value.replace( SPACE_RUNS, ' ' ).replace( /^ | $/g, '' );
	}

	/**
	 * Text cut to a number of characters, counted as code points, as mb_substr().
	 *
	 * @param {string} value
	 * @param {number} max
	 * @return {{text: string, cut: boolean}}
	 */
	function cut( value, max ) {
		var points = Array.from( value );

		return points.length > max ? { text: points.slice( 0, max ).join( '' ), cut: true } : { text: value, cut: false };
	}

	/**
	 * Whether a value decodes, in PHP, to an array that is not a list: an
	 * object with at least one key. PHP reads an empty JSON object as an
	 * empty array, which is a list, so `{}` is not an entry.
	 *
	 * @param {*} value
	 * @return {boolean}
	 */
	function isEntry( value ) {
		return value !== null && typeof value === 'object' && ! Array.isArray( value ) && Object.keys( value ).length > 0;
	}

	/**
	 * The values of a list attribute, or none when it is not one.
	 *
	 * @param {*} value
	 * @return {Array}
	 */
	function items( value ) {
		if ( Array.isArray( value ) ) {
			return value;
		}

		// PHP decodes a JSON object as an array too; its values are the entries.
		if ( value !== null && typeof value === 'object' ) {
			return Object.keys( value ).map( function ( key ) {
				return value[ key ];
			} );
		}

		return [];
	}

	function choices( value, warnings ) {
		var list = [];

		items( value ).forEach( function ( item ) {
			if ( ! isEntry( item ) ) {
				warnings.count++;

				return;
			}

			var label = cut( text( item.label ), LIMITS.label );

			if ( label.cut ) {
				warnings.count++;
			}

			list.push( { label: label.text, target: text( item.target ) } );
		} );

		warnings.count += Math.max( 0, list.length - LIMITS.choices );

		return list.slice( 0, LIMITS.choices );
	}

	function step( item, warnings ) {
		var title = cut( text( item.title ), LIMITS.title );
		var details = cut( text( item.details ), LIMITS.details );
		var decision = item.type === 'decision';

		if ( title.cut ) {
			warnings.count++;
		}

		if ( details.cut ) {
			warnings.count++;
		}

		return {
			id: text( item.id ),
			title: title.text,
			details: details.text,
			type: decision ? 'decision' : 'next',
			next: decision ? '' : text( item.next ),
			choices: decision ? choices( item.choices, warnings ) : [],
		};
	}

	/**
	 * The block's title and steps as the page reads them.
	 *
	 * @param {Object} attributes The block's attributes.
	 * @return {{title: string, steps: Array<Object>, warnings: number}}
	 */
	function normalize( attributes ) {
		var attrs = attributes || {};
		var warnings = { count: 0 };
		var steps = [];

		items( attrs.steps ).forEach( function ( item ) {
			if ( ! isEntry( item ) ) {
				warnings.count++;

				return;
			}

			steps.push( step( item, warnings ) );
		} );

		warnings.count += Math.max( 0, steps.length - LIMITS.steps );

		return {
			title: text( attrs.title ),
			steps: steps.slice( 0, LIMITS.steps ),
			warnings: warnings.count,
		};
	}

	/**
	 * Each step id's index. When two steps share an id, the first one is the
	 * one a target names.
	 *
	 * @param {Array<Object>} steps Normalized steps.
	 * @return {Object<string, number>}
	 */
	function positions( steps ) {
		var map = Object.create( null );

		steps.forEach( function ( item, index ) {
			if ( item.id !== '' && ! ( item.id in map ) ) {
				map[ item.id ] = index;
			}
		} );

		return map;
	}

	/**
	 * Where a next step leads: an index, END, or null when its target names no step.
	 *
	 * @param {Array<Object>} steps
	 * @param {number} index
	 * @param {Object<string, number>} map
	 * @return {number|string|null}
	 */
	function nextOf( steps, index, map ) {
		var next = steps[ index ].next;

		if ( next === END || ( next === '' && index === steps.length - 1 ) ) {
			return END;
		}

		if ( next === '' ) {
			return index + 1;
		}

		return next in map ? map[ next ] : null;
	}

	function problem( code, stepNumber, title, choice ) {
		return { code: code, step: stepNumber || 0, title: title || '', choice: choice || 0 };
	}

	function stepProblems( item, number, map ) {
		var list = [];

		if ( item.title === '' ) {
			list.push( problem( 'step_no_title', number ) );
		}

		if ( item.type !== 'decision' ) {
			if ( item.next !== '' && item.next !== END && ! ( item.next in map ) ) {
				list.push( problem( 'next_no_target', number, item.title ) );
			}

			return list;
		}

		if ( item.choices.length < 2 ) {
			list.push( problem( 'too_few_choices', number, item.title ) );
		}

		item.choices.forEach( function ( choice, index ) {
			if ( choice.label === '' ) {
				list.push( problem( 'choice_no_label', number, item.title, index + 1 ) );
			}

			if ( ! ( choice.target in map ) ) {
				list.push( problem( 'choice_no_target', number, item.title, index + 1 ) );
			}
		} );

		return list;
	}

	/**
	 * Follow every arrow from the first step.
	 *
	 * @param {Array<Object>} steps
	 * @param {Object<string, number>} map
	 * @return {{reached: Object<number, boolean>, ends: boolean}}
	 */
	function walk( steps, map ) {
		var reached = { 0: true };
		var queue = [ 0 ];
		var ends = false;

		while ( queue.length > 0 ) {
			var index = queue.shift();
			var item = steps[ index ];
			var targets =
				item.type === 'decision'
					? item.choices.map( function ( choice ) {
							return choice.target in map ? map[ choice.target ] : null;
					  } )
					: [ nextOf( steps, index, map ) ];

			targets.forEach( function ( target ) {
				if ( target === END ) {
					ends = true;
				} else if ( typeof target === 'number' && ! reached[ target ] ) {
					reached[ target ] = true;
					queue.push( target );
				}
			} );
		}

		return { reached: reached, ends: ends };
	}

	/**
	 * Every problem in a normalized flowchart: in step order, then the
	 * unreachable steps, then the missing end.
	 *
	 * @param {{title: string, steps: Array<Object>}} flowchart From normalize().
	 * @return {Array<{code: string, step: number, title: string, choice: number}>}
	 */
	function check( flowchart ) {
		var list = [];

		if ( flowchart.title === '' ) {
			list.push( problem( 'no_title' ) );
		}

		if ( flowchart.steps.length === 0 ) {
			list.push( problem( 'no_steps' ) );

			return list;
		}

		var map = positions( flowchart.steps );

		flowchart.steps.forEach( function ( item, index ) {
			list.push.apply( list, stepProblems( item, index + 1, map ) );
		} );

		var result = walk( flowchart.steps, map );

		flowchart.steps.forEach( function ( item, index ) {
			if ( ! result.reached[ index ] ) {
				list.push( problem( 'unreachable', index + 1, item.title ) );
			}
		} );

		if ( ! result.ends ) {
			list.push( problem( 'no_end' ) );
		}

		return list;
	}

	return {
		LIMITS: LIMITS,
		check: check,
		nextOf: nextOf,
		normalize: normalize,
		positions: positions,
		plainText: text,
	};
} );
