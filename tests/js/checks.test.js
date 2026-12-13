/**
 * The editor's save checks, under Node (docs/SPEC.md, section 7, case 12).
 *
 * blocks/flowchart/checks.js mirrors includes/Sanitizer.php and
 * includes/Checker.php. tests/Fixtures/checks/expected.json holds what the
 * PHP classes return for every fixture and for edge cases; this file holds
 * the JavaScript to it, and tests/Unit/ChecksParityTest.php holds the PHP.
 *
 * Run with `npm run test:js`.
 */
'use strict';

const assert = require( 'node:assert/strict' );
const { readFileSync, readdirSync } = require( 'node:fs' );
const { join } = require( 'node:path' );
const { test } = require( 'node:test' );

const { check, normalize, plainText, LIMITS } = require( '../../blocks/flowchart/checks.js' );

const FIXTURES = join( __dirname, '..', 'Fixtures' );
const expected = JSON.parse( readFileSync( join( FIXTURES, 'checks', 'expected.json' ), 'utf8' ) );
const names = readdirSync( FIXTURES )
	.filter( ( file ) => file.endsWith( '.json' ) && file !== 'expected.json' )
	.map( ( file ) => file.replace( /\.json$/, '' ) );

function fixture( name ) {
	return JSON.parse( readFileSync( join( FIXTURES, name + '.json' ), 'utf8' ) );
}

function run( attributes ) {
	const flowchart = normalize( attributes );

	return { warnings: flowchart.warnings, problems: check( flowchart ) };
}

test( 'every fixture has expected problems, and the reverse', () => {
	assert.ok( names.length >= 11, 'fixtures read: ' + names.length );
	assert.deepEqual( [ ...names ].sort(), Object.keys( expected.fixtures ).sort() );
} );

for ( const name of names ) {
	test( `fixture ${ name }: the same problems and warnings as PHP`, () => {
		assert.deepEqual( run( fixture( name ) ), expected.fixtures[ name ] );
	} );
}

test( 'the edge cases are there to be read', () => {
	assert.ok( Object.keys( expected.cases ).length >= 14 );
} );

for ( const [ name, item ] of Object.entries( expected.cases ) ) {
	test( `case ${ name }: the same problems and warnings as PHP`, () => {
		assert.deepEqual( run( item.attributes ), { warnings: item.warnings, problems: item.problems } );
	} );
}

test( 'the invalid fixture reports every problem the spec lists, each naming its step', () => {
	const codes = run( fixture( 'invalid' ) ).problems.map( ( p ) => p.code + ':' + p.step );

	assert.deepEqual( codes, [ 'choice_no_target:2', 'too_few_choices:3', 'step_no_title:4', 'unreachable:5' ] );
} );

test( 'fixing a problem removes it, and breaking a valid flowchart adds one', () => {
	const referral = fixture( 'referral' );
	assert.deepEqual( run( referral ).problems, [] );

	const broken = structuredClone( referral );
	broken.steps[ 1 ].choices[ 0 ].target = '';
	assert.deepEqual(
		run( broken ).problems.map( ( p ) => p.code ),
		[ 'choice_no_target', 'unreachable', 'no_end' ]
	);

	broken.steps[ 1 ].choices[ 0 ].target = referral.steps[ 1 ].choices[ 0 ].target;
	assert.deepEqual( run( broken ).problems, [] );
} );

test( 'plain text makes runs of Unicode space one space and keeps U+FEFF, as PHP does', () => {
	assert.equal( plainText( '  a\t b \u0085' ), 'a b' );
	assert.equal( plainText( '﻿' ), '﻿' );
	assert.equal( plainText( 7 ), '' );
} );

test( 'the limits are the sanitizer\'s', () => {
	assert.deepEqual( LIMITS, { steps: 20, choices: 4, title: 80, details: 300, label: 40 } );
} );
