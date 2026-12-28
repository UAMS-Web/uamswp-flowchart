// Phase 0 of the org chart block (docs/ORG-CHART-SPEC.md, section 6): the
// size and width of the chart its entries would draw, measured in a real
// browser before anything is built on it.
//
// Loads the committed Mermaid build and the Flowchart block's render settings
// and label encoder into Chrome, generates the candidate definition the spec
// describes (left to right, one box per entry with its title, name and second
// line on separate lines), and for every fixture in tests/Fixtures/org-chart
// draws its first N entries for each N in SIZES. For each drawing it prints the
// SVG's bytes, its drawn width and height, and the scale its text would show
// at on the Wide (1,020 px) and Content (630 px) widths.
//
// It fails when a drawing at or under the proposed entry limit is over the
// 204,800-byte cap ChartImage.php enforces, holds a foreignObject or a script,
// or leaves out an entry's title. The candidate generator lives here only
// until the build moves it to blocks/org-chart/mermaid-source.js.
//
// Usage: node tests/chart/org-measure.mjs        (npm run measure:org)
// Exit 0: all passed. 1: a check failed. 2: the check could not run.

import { readFileSync, readdirSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const ROOT = join( dirname( fileURLToPath( import.meta.url ) ), '..', '..' );
const require = createRequire( join( ROOT, 'package.json' ) );

let chromium;
try {
	( { chromium } = require( 'playwright-core' ) );
} catch {
	console.error( 'playwright-core is missing: run npm ci' );
	process.exit( 2 );
}

const { MERMAID_CONFIG, encodeLabel } = require( './blocks/flowchart/mermaid-source.js' );

const MAX_BYTES = 204_800;
const LIMIT = 30;
const SIZES = [ 2, 4, 8, 12, 20, 30, 36, 40 ];
const WIDTHS = { wide: 1020, content: 630 };
const FIXTURES = join( ROOT, 'tests', 'Fixtures', 'org-chart' );

function findChrome() {
	if ( process.env.CHROME_PATH ) {
		return process.env.CHROME_PATH;
	}
	for ( const name of [ 'google-chrome', 'chromium', 'chromium-browser' ] ) {
		try {
			return execFileSync( 'which', [ name ], { encoding: 'utf8' } ).trim();
		} catch {}
	}
	return null;
}

// The candidate definition: an entry's box holds its title, its name (or
// "Vacant") and its second line, each encoded as a Flowchart label is, joined
// by a line break Mermaid draws as a separate text row.
function toOrgMermaid( entries ) {
	const ids = new Map( entries.map( ( entry, index ) => [ entry.id, 'n' + ( index + 1 ) ] ) );
	const lines = [ 'flowchart LR' ];
	for ( const entry of entries ) {
		const parts = [ entry.title, entry.name || 'Vacant', entry.note ].filter( Boolean ).map( encodeLabel );
		lines.push( `  ${ ids.get( entry.id ) }["${ parts.join( '<br>' ) }"]` );
	}
	for ( const entry of entries ) {
		if ( ids.has( entry.reportsTo ) ) {
			lines.push( `  ${ ids.get( entry.reportsTo ) } --> ${ ids.get( entry.id ) }` );
		}
	}
	lines.push(
		'  classDef default fill:#FAF8F9,stroke:#9D2235,stroke-width:2px,color:#212121',
		'  linkStyle default stroke:#5D5B5C,stroke-width:2px'
	);
	return lines.join( '\n' );
}

const names = readdirSync( FIXTURES )
	.filter( ( file ) => file.endsWith( '.json' ) )
	.map( ( file ) => file.replace( /\.json$/, '' ) )
	.sort();
const executablePath = findChrome();

console.log( `fixtures=${ names.length } (${ names.join( ', ' ) }), sizes ${ SIZES.join( ', ' ) }, limit ${ LIMIT }, chrome=${ executablePath ?? 'none' }` );
if ( names.length === 0 || ! executablePath ) {
	console.error( names.length === 0 ? 'No fixtures to draw.' : 'No Chrome found: set CHROME_PATH.' );
	process.exit( 2 );
}

let failures = 0;
const browser = await chromium.launch( { executablePath, args: [ '--no-sandbox' ] } );

try {
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
	await page.setContent( '<!doctype html><html lang="en"><head><title>org chart</title></head><body></body></html>' );
	await page.addScriptTag( { path: join( ROOT, 'assets', 'vendor', 'mermaid', 'mermaid.min.js' ) } );
	console.log( 'fixture   entries     bytes  width  height  wide  content' );

	for ( const name of names ) {
		const entries = JSON.parse( readFileSync( join( FIXTURES, name + '.json' ), 'utf8' ) ).entries;
		const sizes = [ ...new Set( SIZES.filter( ( n ) => n < entries.length ).concat( entries.length <= 40 ? [ entries.length ] : [] ) ) ];
		for ( const n of sizes ) {
			const slice = entries.slice( 0, n );
			const result = await page.evaluate(
				async ( { config, definition, id } ) => {
					window.mermaid.initialize( config );
					try {
						const { svg } = await window.mermaid.render( id, definition );
						const doc = new DOMParser().parseFromString( svg, 'image/svg+xml' );
						const box = doc.documentElement.getAttribute( 'viewBox' ).trim().split( /\s+/ ).map( Number );
						return {
							bytes: new TextEncoder().encode( svg ).length,
							width: Math.round( box[ 2 ] ),
							height: Math.round( box[ 3 ] ),
							unsafe: doc.querySelectorAll( 'foreignObject, script' ).length,
							texts: [ ...doc.querySelectorAll( 'g.node' ) ].map( ( g ) => g.textContent.replace( /[\s⁠]+/g, '' ) ),
						};
					} catch ( error ) {
						return { error: String( error?.message ?? error ) };
					}
				},
				{ config: MERMAID_CONFIG, definition: toOrgMermaid( slice ), id: `org-${ name }-${ n }` }
			);

			const label = `${ name.padEnd( 9 ) } ${ String( n ).padStart( 7 ) }`;
			if ( result.error ) {
				failures++;
				console.log( `FAIL ${ label } Mermaid did not draw it: ${ result.error }` );
				continue;
			}
			const scale = ( width ) => Math.min( 1, width / result.width ).toFixed( 2 );
			const problems = [];
			if ( n <= LIMIT && result.bytes > MAX_BYTES ) problems.push( `over the ${ MAX_BYTES }-byte cap at or under the limit` );
			if ( result.unsafe ) problems.push( `${ result.unsafe } foreignObject or script` );
			slice.forEach( ( entry, index ) => {
				const title = String( entry.title ).replace( /\s+/g, '' );
				if ( ! ( result.texts[ index ] ?? '' ).includes( title ) ) problems.push( `entry ${ entry.id } does not show its title` );
			} );
			const line = `${ label } ${ String( result.bytes ).padStart( 9 ) } ${ String( result.width ).padStart( 6 ) } ${ String( result.height ).padStart( 7 ) }  ${ scale( WIDTHS.wide ) }  ${ scale( WIDTHS.content ) }${ result.bytes > MAX_BYTES ? '  over the cap' : '' }`;
			if ( problems.length ) {
				failures++;
				console.log( `FAIL ${ line }: ${ problems.join( '; ' ) }` );
			} else {
				console.log( `ok   ${ line }` );
			}
		}
	}
} finally {
	await browser.close();
}

console.log( failures === 0 ? 'All org chart measurements passed.' : `${ failures } measurement(s) failed.` );
process.exit( failures === 0 ? 0 : 1 );
