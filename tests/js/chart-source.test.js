/**
 * The chart's inputs, under Node: the Mermaid definition and the fingerprint
 * (docs/SPEC.md, section 7, cases 1 and 2).
 *
 * Run with `npm run test:js` (`node --test 'tests/js/*.test.js'`). The expected values in
 * tests/Fixtures/expected.json were written by hand for the simple,
 * decision, referral, loop and hostile fixtures, and by a separate
 * implementation of the same rules for the rest; the fingerprints by a
 * separate implementation of section 4's definition.
 */
'use strict';

const assert = require( 'node:assert/strict' );
const { readFileSync, readdirSync } = require( 'node:fs' );
const { join } = require( 'node:path' );
const { test } = require( 'node:test' );

const { toMermaid, encodeLabel } = require( '../../blocks/flowchart/mermaid-source.js' );
const { fingerprint, fingerprintInput } = require( '../../blocks/flowchart/fingerprint.js' );

const FIXTURES = join( __dirname, '..', 'Fixtures' );
const expected = JSON.parse( readFileSync( join( FIXTURES, 'expected.json' ), 'utf8' ) );
const names = readdirSync( FIXTURES )
	.filter( ( file ) => file.endsWith( '.json' ) && file !== 'expected.json' )
	.map( ( file ) => file.replace( /\.json$/, '' ) );

function fixture( name ) {
	return JSON.parse( readFileSync( join( FIXTURES, name + '.json' ), 'utf8' ) );
}

/** The quoted labels in a definition, in order. */
function labels( definition ) {
	return [ ...definition.matchAll( /"([^"]*)"/g ) ].map( ( match ) => match[ 1 ] );
}

test( 'every fixture has an expected definition and fingerprint, and the reverse', () => {
	assert.ok( names.length >= 11, 'fixtures read: ' + names.length );
	assert.deepEqual( [ ...names ].sort(), Object.keys( expected ).sort() );
} );

for ( const name of names ) {
	test( `case 1: ${ name } turns into its expected Mermaid definition`, () => {
		assert.equal( toMermaid( fixture( name ).steps ), expected[ name ].mermaid );
	} );

	test( `case 2: ${ name } has its expected fingerprint`, async () => {
		assert.equal( await fingerprint( fixture( name ).steps ), expected[ name ].fingerprint );
	} );
}

test( 'case 2: the fixtures do not share a fingerprint, so a constant cannot pass them', () => {
	const values = Object.values( expected ).map( ( entry ) => entry.fingerprint );

	assert.equal( new Set( values ).size, values.length );
} );

test( 'case 1: no hostile label carries anything Mermaid reads as syntax', () => {
	const found = labels( toMermaid( fixture( 'hostile' ).steps ) );

	// Four step titles and two choice labels.
	assert.equal( found.length, 6 );

	for ( const label of found ) {
		assert.doesNotMatch( label, /["<>]/, label );
		// Mermaid's arrow, read as a link between nodes.
		assert.ok( ! label.includes( '-->' ), label );
		assert.doesNotMatch( label, /%%/, label );
		assert.doesNotMatch( label, /[#&]#?[A-Za-z0-9]+;/, label );
		assert.doesNotMatch( label, /^`/, label );
	}
} );

test( 'case 1: the control for the hostile check finds what it looks for', () => {
	// The raw hostile title, unencoded, trips every assertion above.
	const raw = fixture( 'hostile' ).steps[ 0 ].title + ' --> %% #35; `';

	assert.match( raw, /["<>]/ );
	assert.ok( raw.includes( '-->' ) );
	assert.match( raw, /%%/ );
	assert.match( raw, /[#&]#?[A-Za-z0-9]+;/ );
} );

test( 'a label keeps letters, digits, spaces and punctuation Mermaid reads as text', () => {
	assert.equal( encodeLabel( 'Call 501-686-8000 (main line), then [press 1] {or 2}.' ), 'Call 501-686-8000 (main line), then [press 1] {or 2}.' );
	assert.equal( encodeLabel( 'Caf\u00E9 \u2013 AT&T' ), 'Caf\u00E9 \u2013 AT&T' );
} );

test( 'a label writes angle brackets as single angle quotation marks, never as entities', () => {
	// Mermaid splits a word too long for its box character by character, and
	// an `&lt;` split across two lines shows as typed (docs/STATUS.md).
	assert.equal( encodeLabel( 'Age <18 or >65' ), 'Age \u203918 or \u203A65' );
	assert.equal( encodeLabel( '<script>alert(1)</script>' ), '\u2039script\u203Aalert(1)\u2039/script\u203A' );
} );

test( 'a label turns line breaks, tabs and runs of spaces into one space, and trims', () => {
	assert.equal( encodeLabel( '  one\n\ttwo   three \u0000 ' ), 'one two three' );
} );

test( 'a label drops a word joiner already in the text', () => {
	assert.equal( encodeLabel( 'a\u2060b' ), 'ab' );
} );

test( 'an empty label is a word joiner, which parses in every shape', () => {
	assert.equal( encodeLabel( '' ), '\u2060' );
	assert.equal( encodeLabel( '   ' ), '\u2060' );
	assert.equal( encodeLabel( null ), '\u2060' );
} );

test( 'a next step with no target points to the step below, and the last one ends', () => {
	const definition = toMermaid( [
		{ id: 'a', title: 'A', type: 'next', next: '' },
		{ id: 'b', title: 'B', type: 'next', next: '' },
	] );

	assert.match( definition, /s1\("A"\)/ );
	assert.match( definition, /s2\(\["B"\]\)/ );
	assert.match( definition, /s1 --> s2/ );
} );

test( 'a target naming no step draws no line', () => {
	const definition = toMermaid( [
		{ id: 'a', title: 'A', type: 'next', next: 'gone' },
		{ id: 'b', title: 'B', type: 'decision', choices: [ { label: 'X', target: 'nowhere' }, { label: 'Y', target: 'a' } ] },
	] );

	assert.doesNotMatch( definition, /s1 -->/ );
	assert.doesNotMatch( definition, /"X"/ );
	assert.match( definition, /s2 -- "Y" --> s1/ );
} );

test( 'a definition with no lines has no link style, which would not parse', () => {
	const definition = toMermaid( [ { id: 'a', title: 'Only', type: 'next', next: 'end' } ] );

	assert.doesNotMatch( definition, /linkStyle/ );
	assert.match( definition, /classDef default/ );
} );

test( 'steps that are not a list, and items that are not objects, give an empty flowchart', () => {
	assert.equal( toMermaid( 'nope' ), toMermaid( [] ) );
	assert.match( toMermaid( [ 'x', null, [] ] ), /s3\(\["\u2060"\]\)/ );
} );

test( 'a duplicate step id points to the first step that has it', () => {
	const definition = toMermaid( [
		{ id: 'a', title: 'A', type: 'next', next: 'b' },
		{ id: 'b', title: 'B', type: 'next', next: 'end' },
		{ id: 'b', title: 'C', type: 'next', next: 'end' },
	] );

	assert.match( definition, /s1 --> s2/ );
} );

test( 'case 2: changing one choice target changes the fingerprint', async () => {
	const steps = fixture( 'decision' ).steps;
	const changed = structuredClone( steps );

	changed[ 0 ].choices[ 0 ].target = 'h7j8';

	assert.notEqual( await fingerprint( changed ), await fingerprint( steps ) );
} );

test( 'case 2: changing details or the intro does not change the fingerprint', async () => {
	const block = fixture( 'referral' );
	const changed = structuredClone( block );

	changed.steps[ 0 ].details = 'Something else entirely.';
	changed.intro = 'A new intro.';

	assert.equal( await fingerprint( changed.steps ), await fingerprint( block.steps ) );
} );

test( 'case 2: each field the chart shows changes the fingerprint', async () => {
	const base = fixture( 'referral' ).steps;
	const original = await fingerprint( base );
	const edits = [
		( steps ) => ( steps[ 0 ].id = 'zzzz' ),
		( steps ) => ( steps[ 0 ].title += '!' ),
		( steps ) => ( steps[ 0 ].type = 'decision' ),
		( steps ) => ( steps[ 2 ].next = 'end' ),
		( steps ) => ( steps[ 1 ].choices[ 1 ].label = 'Not yet' ),
		( steps ) => steps.reverse(),
	];

	for ( const edit of edits ) {
		const steps = structuredClone( base );

		edit( steps );
		assert.notEqual( await fingerprint( steps ), original, edit.toString() );
	}
} );

test( 'the fingerprint input reads values that are not strings as empty', () => {
	assert.equal(
		fingerprintInput( [ { id: 7, title: [ 'x' ], type: null, next: {}, choices: [ { label: 1, target: true }, 'x' ] } ] ),
		'1\u001C\u001F\u001F\u001F\u001D\u001F\u001D\u001F'
	);
	assert.equal( fingerprintInput( { 0: { id: 'a' } } ), '1\u001C' );
	assert.equal( fingerprintInput( [ [ 'a' ] ] ), '1\u001C\u001F\u001F\u001F' );
} );
