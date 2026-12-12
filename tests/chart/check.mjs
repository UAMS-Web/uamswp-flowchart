// The chart pipeline in a real browser (docs/SPEC.md, section 7, cases 1 and 3,
// and the Phase 1 checks on clipping and on an SVG shown as an image).
//
// Loads the committed Mermaid build (assets/vendor/mermaid) and the editor's
// own mermaid-source.js into Chrome, then for every fixture whose steps the
// editor would draw:
//
//   1. Mermaid parses the generated definition (case 1), for the fixtures and
//      for every printable ASCII character in a title;
//   2. the SVG has no foreignObject, no script and no on* attribute, and every
//      step title and choice label appears in its text elements, character for
//      character apart from line breaks (case 3);
//   3. the SVG is at most 200 KB, the cap ChartImage.php enforces;
//   4. drawn on the page, no label's text reaches outside its shape (the
//      clipping check), and the data-URI image loads at its stated size.
//
// It also plants an SVG with a script, a CSS import and external images, shows
// it as a data-URI <img> on a page served from a local server, and requires
// the server to receive no request from it. The control opens the same SVG as
// a document, which must reach the server, so a zero is a finding and not a
// server that was never asked.
//
// playwright-core is a development dependency (`npm ci`) and brings no browser:
// Chrome comes from CHROME_PATH, or the first of google-chrome, chromium on PATH.
//
// Usage: node tests/chart/check.mjs        (npm run test:chart)
// Exit 0: all passed. 1: a check failed. 2: the check could not run.
//
// cspell:ignore parsererror

import { readFileSync, readdirSync } from 'node:fs';
import { createServer } from 'node:http';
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

const { toMermaid, MERMAID_CONFIG } = require( './blocks/flowchart/mermaid-source.js' );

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

// The fixtures the save checks reject are never drawn by the editor.
const NOT_DRAWN = new Set( [ 'invalid', 'only-loop' ] );
const MAX_BYTES = 204_800;
const FIXTURES = join( ROOT, 'tests', 'Fixtures' );
const names = readdirSync( FIXTURES )
	.filter( ( file ) => file.endsWith( '.json' ) && file !== 'expected.json' )
	.map( ( file ) => file.replace( /\.json$/, '' ) )
	.filter( ( name ) => ! NOT_DRAWN.has( name ) )
	.sort();

// Every printable ASCII character, alone, inside a word and doubled, in step
// titles of 19 steps or fewer (the 20-step limit), so no character can change
// the definition's syntax or show as something other than itself.
const ascii = [];
for ( let code = 32; code < 127; code++ ) {
	const ch = String.fromCharCode( code );
	ascii.push( { id: 'c' + code, title: `a${ ch }b ${ ch } ${ ch }${ ch }x`, type: 'next', next: '' } );
}
const cases = names.map( ( name ) => ( { name, block: JSON.parse( readFileSync( join( FIXTURES, name + '.json' ), 'utf8' ) ) } ) );
for ( let start = 0; start < ascii.length; start += 19 ) {
	cases.push( { name: `ascii-${ start / 19 + 1 }`, block: { steps: ascii.slice( start, start + 19 ) } } );
}

const executablePath = findChrome();
const mermaidPath = join( ROOT, 'assets', 'vendor', 'mermaid', 'mermaid.min.js' );

console.log( `charts=${ cases.length }: fixtures ${ names.join( ', ' ) }; ${ cases.length - names.length } of printable ASCII. chrome=${ executablePath ?? 'none' }` );

if ( names.length === 0 || ! executablePath ) {
	console.error( names.length === 0 ? 'No fixtures to draw.' : 'No Chrome found: set CHROME_PATH.' );
	process.exit( 2 );
}

// What a label shows once drawn, with every space and line break removed:
// the encoder's display rules (curly quotes, single angle quotation marks for
// angle brackets, control characters and runs of white space read as one
// space), compared without the line breaks Mermaid adds.
function shown( text ) {
	let open = true;
	return String( text )
		.replace( /[\u0000-\u001F\u007F-\u009F]/g, ' ' )
		.replace( /"/g, () => ( ( open = ! open ), open ? '\u201D' : '\u201C' ) )
		.replace( /</g, '\u2039' )
		.replace( />/g, '\u203A' )
		.replace( /[\s\u2060]+/g, '' );
}

let failures = 0;
function fail( message ) {
	failures++;
	console.log( `FAIL ${ message }` );
}

const browser = await chromium.launch( { executablePath, args: [ '--no-sandbox' ] } );

try {
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
	await page.setContent( '<!doctype html><html lang="en"><head><title>chart</title></head><body><div id="stage"></div></body></html>' );
	await page.addScriptTag( { path: mermaidPath } );

	const fontNote = await page.evaluate( () => {
		const c = document.createElement( 'canvas' ).getContext( '2d' );
		const width = ( font ) => ( ( c.font = font ), c.measureText( 'Schedule your visit' ).width );
		return `arial=${ width( '16px Arial' ).toFixed( 1 ) } serif=${ width( '16px serif' ).toFixed( 1 ) }`;
	} );
	console.log( `fonts ${ fontNote } (equal widths would mean Arial fell back to the serif default)` );

	for ( const { name, block } of cases ) {
		const definition = toMermaid( block.steps );

		const result = await page.evaluate(
			async ( { config, definition, id } ) => {
				window.mermaid.initialize( config );
				const out = {};
				try {
					await window.mermaid.parse( definition );
					out.parsed = true;
				} catch ( e ) {
					out.parsed = false;
					out.error = String( e?.message ?? e );
					return out;
				}
				const { svg } = await window.mermaid.render( id, definition );
				out.svg = svg;
				out.bytes = new TextEncoder().encode( svg ).length;

				const doc = new DOMParser().parseFromString( svg, 'image/svg+xml' );
				out.parseError = doc.querySelector( 'parsererror' ) !== null;
				out.root = doc.documentElement.localName;
				out.foreignObject = doc.getElementsByTagName( 'foreignObject' ).length;
				out.script = doc.getElementsByTagName( 'script' ).length;
				out.onAttributes = [ ...doc.getElementsByTagName( '*' ) ]
					.flatMap( ( el ) => [ ...el.attributes ].map( ( a ) => a.name ) )
					.filter( ( attr ) => /^on/i.test( attr ) );
				const texts = ( selector ) =>
					[ ...doc.querySelectorAll( selector ) ].map( ( g ) =>
						[ ...g.querySelectorAll( 'text' ) ].map( ( t ) => t.textContent ).join( '' )
					);
				out.nodeTexts = texts( 'g.node' );
				out.edgeTexts = texts( 'g.edgeLabel' );

				// Drawn on the page: each label's text must sit inside its shape.
				const stage = document.getElementById( 'stage' );
				stage.innerHTML = svg;
				await document.fonts.ready;
				out.clipped = [];
				const inside = ( inner, outer, slack = 0.5 ) =>
					inner.left >= outer.left - slack &&
					inner.right <= outer.right + slack &&
					inner.top >= outer.top - slack &&
					inner.bottom <= outer.bottom + slack;
				const inPolygon = ( x, y, points ) => {
					let hit = false;
					for ( let i = 0, j = points.length - 1; i < points.length; j = i++ ) {
						const [ xi, yi ] = points[ i ];
						const [ xj, yj ] = points[ j ];
						if ( yi > y !== yj > y && x < ( ( xj - xi ) * ( y - yi ) ) / ( yj - yi ) + xi ) {
							hit = ! hit;
						}
					}
					return hit;
				};
				for ( const g of stage.querySelectorAll( 'g.node' ) ) {
					const text = g.querySelector( 'text' );
					const shape = g.querySelector( ':scope > polygon, :scope > rect, :scope > path, :scope > g > polygon, :scope > g > rect, :scope > g > path' );
					if ( ! text || ! shape ) {
						out.clipped.push( `${ g.id }: no text or no shape` );
						continue;
					}
					const t = text.getBoundingClientRect();
					if ( shape.localName === 'polygon' ) {
						const m = shape.getScreenCTM();
						const points = [ ...shape.points ].map( ( p ) => {
							const q = new DOMPoint( p.x, p.y ).matrixTransform( m );
							return [ q.x, q.y ];
						} );
						const corners = [ [ t.left, t.top ], [ t.right, t.top ], [ t.left, t.bottom ], [ t.right, t.bottom ] ];
						if ( ! corners.every( ( [ x, y ] ) => inPolygon( x, y, points ) ) ) {
							out.clipped.push( `${ g.id }: text outside its diamond` );
						}
					} else if ( ! inside( t, shape.getBoundingClientRect() ) ) {
						out.clipped.push( `${ g.id }: text outside its ${ shape.localName }` );
					}
				}
				for ( const g of stage.querySelectorAll( 'g.edgeLabel' ) ) {
					const text = g.querySelector( 'text' );
					const back = g.querySelector( 'rect' );
					if ( text && back && ! inside( text.getBoundingClientRect(), back.getBoundingClientRect(), 1 ) ) {
						out.clipped.push( `edge label "${ text.textContent }": text outside its background` );
					}
				}

				// The same SVG as the page will show it: a data-URI image.
				const img = new Image();
				// Byte by byte in slices: spreading a whole chart into one call
				// passes more arguments than a call accepts near the size cap.
				const bytes = new TextEncoder().encode( svg );
				let binary = '';
				for ( let i = 0; i < bytes.length; i += 8192 ) {
					binary += String.fromCharCode( ...bytes.subarray( i, i + 8192 ) );
				}
				img.src = 'data:image/svg+xml;base64,' + btoa( binary );
				try {
					await img.decode();
					out.image = [ img.naturalWidth, img.naturalHeight ];
				} catch {
					out.image = [ 0, 0 ];
				}
				const root = stage.querySelector( 'svg' );
				out.size = [ root.getAttribute( 'width' ), root.getAttribute( 'height' ), root.getAttribute( 'viewBox' ) ];
				stage.innerHTML = '';
				return out;
			},
			{ config: MERMAID_CONFIG, definition, id: 'fc-' + name }
		);

		const label = name.padEnd( 13 );
		if ( ! result.parsed ) {
			fail( `${ label } Mermaid did not parse the definition: ${ result.error }` );
			continue;
		}

		const problems = [];
		if ( result.parseError || result.root !== 'svg' ) problems.push( 'not an svg document' );
		if ( result.foreignObject ) problems.push( `${ result.foreignObject } foreignObject` );
		if ( result.script ) problems.push( `${ result.script } script` );
		if ( result.onAttributes.length ) problems.push( `attributes ${ result.onAttributes.join( ',' ) }` );
		if ( result.bytes > MAX_BYTES ) problems.push( `${ result.bytes } bytes, over the ${ MAX_BYTES } cap` );

		const nodeTexts = result.nodeTexts.map( shown );
		block.steps.forEach( ( step, index ) => {
			if ( nodeTexts[ index ] !== shown( step.title ) ) {
				problems.push( `step ${ index + 1 } shows ${ JSON.stringify( result.nodeTexts[ index ] ) }` );
			}
		} );
		const edgeTexts = result.edgeTexts.map( shown );
		for ( const step of block.steps ) {
			for ( const choice of step.type === 'decision' ? step.choices ?? [] : [] ) {
				const target = block.steps.some( ( s ) => s.id === choice.target );
				if ( target && ! edgeTexts.includes( shown( choice.label ) ) ) {
					problems.push( `choice ${ JSON.stringify( choice.label ) } is not drawn` );
				}
			}
		}
		problems.push( ...result.clipped );
		if ( ! ( result.image[ 0 ] > 0 && result.image[ 1 ] > 0 ) ) problems.push( 'the data-URI image did not load' );

		const facts = `${ result.bytes } bytes, image ${ result.image.join( 'x' ) }, ${ result.nodeTexts.length } nodes, ${ result.edgeTexts.length } edge labels`;
		if ( problems.length ) {
			fail( `${ label } ${ facts }: ${ problems.join( '; ' ) }` );
		} else {
			console.log( `PASS ${ label } ${ facts }` );
		}
	}

	// A planted SVG shown as an image must reach nothing.
	const hits = [];
	const server = createServer( ( request, response ) => {
		hits.push( request.url );
		if ( request.url === '/page.html' ) {
			response.writeHead( 200, { 'content-type': 'text/html' } );
			response.end( '<!doctype html><title>page</title><link rel="icon" href="data:,"><img id="planted" alt="" src="' + plantedUri() + '">' );
		} else if ( request.url === '/planted.svg' ) {
			response.writeHead( 200, { 'content-type': 'image/svg+xml' } );
			response.end( planted() );
		} else {
			response.writeHead( 404 );
			response.end();
		}
	} );
	await new Promise( ( resolve ) => server.listen( 0, '127.0.0.1', resolve ) );
	const origin = `http://127.0.0.1:${ server.address().port }`;
	function planted() {
		return (
			'<svg xmlns="http://www.w3.org/2000/svg" width="120" height="80">' +
			`<style>@import url("${ origin }/import.css");</style>` +
			`<script>fetch("${ origin }/script-fetch");new Image().src="${ origin }/script-image";</script>` +
			`<image href="${ origin }/image.png" width="10" height="10"/>` +
			`<rect width="120" height="80" fill="#9D2235" onload="fetch('${ origin }/onload')"/>` +
			'</svg>'
		);
	}
	function plantedUri() {
		return 'data:image/svg+xml;base64,' + Buffer.from( planted() ).toString( 'base64' );
	}

	const isolated = await browser.newPage();
	await isolated.goto( origin + '/page.html' );
	await isolated.waitForTimeout( 1500 );
	const shownSize = await isolated.evaluate( () => {
		const img = document.getElementById( 'planted' );
		return [ img.complete, img.naturalWidth, img.naturalHeight ];
	} );
	const fromImage = hits.filter( ( url ) => url !== '/page.html' );

	hits.length = 0;
	const control = await browser.newPage();
	await control.goto( origin + '/planted.svg' );
	await control.waitForTimeout( 1500 );
	const fromDocument = hits.filter( ( url ) => url !== '/planted.svg' && url !== '/favicon.ico' );
	server.close();

	const isolation = `image ${ shownSize[ 1 ] }x${ shownSize[ 2 ] }, requests from the image: ${ fromImage.length } [${ fromImage.join( ' ' ) }], from the same SVG as a document (control): ${ fromDocument.length } [${ fromDocument.join( ' ' ) }]`;
	if ( shownSize[ 1 ] !== 120 || fromImage.length !== 0 || fromDocument.length === 0 ) {
		fail( `isolation    ${ isolation }` );
	} else {
		console.log( `PASS isolation    ${ isolation }` );
	}
} finally {
	await browser.close();
}

console.log( failures === 0 ? 'All chart checks passed.' : `${ failures } check(s) failed.` );
process.exit( failures === 0 ? 0 : 1 );
