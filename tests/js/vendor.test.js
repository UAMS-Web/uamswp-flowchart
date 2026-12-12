/**
 * The committed Mermaid build is the one assets/vendor/mermaid/VERSION.json
 * records: same size, same SHA-256, MIT license beside it. A Mermaid upgrade
 * changes the file and the record together, after the chart check
 * (tests/chart/check.mjs) passes against the new file.
 */
'use strict';

const assert = require( 'node:assert/strict' );
const { createHash } = require( 'node:crypto' );
const { readFileSync } = require( 'node:fs' );
const { join } = require( 'node:path' );
const { test } = require( 'node:test' );

const DIR = join( __dirname, '..', '..', 'assets', 'vendor', 'mermaid' );
const record = JSON.parse( readFileSync( join( DIR, 'VERSION.json' ), 'utf8' ) );

test( 'the committed Mermaid build matches its recorded size and SHA-256', () => {
	const bytes = readFileSync( join( DIR, record.file ) );

	assert.equal( bytes.length, record.bytes );
	assert.equal( createHash( 'sha256' ).update( bytes ).digest( 'hex' ), record.sha256 );
} );

test( 'the record names a version and the license ships beside the build', () => {
	assert.match( record.version, /^\d+\.\d+\.\d+$/ );
	assert.equal( record.license, 'MIT' );
	assert.match( readFileSync( join( DIR, 'LICENSE' ), 'utf8' ), /MIT License/ );
} );

test( 'the hash check can fail: one changed byte gives a different SHA-256', () => {
	const bytes = Buffer.from( readFileSync( join( DIR, record.file ) ) );
	bytes[ 0 ] ^= 1;

	assert.notEqual( createHash( 'sha256' ).update( bytes ).digest( 'hex' ), record.sha256 );
} );
