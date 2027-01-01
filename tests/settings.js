// Tests of the default avatar picker in Chrome. usage: node settings.js BASE_URL SHOTS_DIR AXE_FILE
const { chromium } = require( 'playwright' );
const [ , , BASE, SHOTS, AXE ] = process.argv;
let bad = 0;
const check = ( name, ok, info = '' ) => { if ( ! ok ) bad++; console.log( ( ok ? 'PASS ' : 'FAIL ' ) + name + ( ok ? '' : '   ' + JSON.stringify( info ) ) ); };
( async () => {
	const b = await chromium.launch( { channel: 'chrome' } );
	const c = await b.newContext( { viewport: { width: 1360, height: 1000 }, deviceScaleFactor: 2 } ), p = await c.newPage(), errors = [];
	p.on( 'pageerror', ( e ) => errors.push( e.message ) );
	const url = BASE + '/wp-admin/options-general.php?page=dsd-profile-pics';
	await p.goto( BASE + '/wp-login.php' ); await p.fill( '#user_login', 'admin' ); await p.fill( '#user_pass', 'pass' ); await p.click( '#wp-submit' ); await p.waitForLoadState();
	const pick = ( v ) => p.check( `input[name$="[default]"][value="${ v }"]` );
	const save = async () => { await p.click( '#submit' ); await p.waitForLoadState(); };
	const everyone = () => p.getAttribute( '.dsdw-pick-art .is-everyone', 'src' );
	const axe = async () => { await p.addScriptTag( { path: AXE } ); return p.evaluate( async () => ( await window.axe.run( '.wrap' ) ).violations.map( ( x ) => ( { ...x, nodes: x.nodes.filter( ( n ) => 'color-contrast' !== x.id || ! n.html.includes( 'class="dsdw-by"' ) ) } ) ).filter( ( x ) => x.nodes.length ).map( ( x ) => x.id + ': ' + x.nodes[ 0 ].html.slice( 0, 150 ) ) ); };
	await p.goto( url ); await pick( 'monogram' ); await save();
	check( 'portrait grid hidden until needed', ! await p.isVisible( '.dsdw-everyone' ) );
	await p.evaluate( () => document.fonts.ready ); await p.screenshot( { path: SHOTS + '/settings-new.png' } ); await p.setViewportSize( { width: 1360, height: 1700 } ); await p.screenshot( { path: SHOTS + '/settings-full.png' } ); await p.setViewportSize( { width: 1360, height: 1000 } );
	check( 'the name is whole, with "by DSD Works" at a quarter of its size', 'Profile Pics by DSD Works' === await p.textContent( '.wrap h1' ) && 0.25 === await p.locator( '.wrap h1' ).evaluate( ( e ) => parseFloat( getComputedStyle( e.firstElementChild ).fontSize ) / parseFloat( getComputedStyle( e ).fontSize ) ) );
	const credit = p.locator( '.dsdw-by' ), look = () => credit.evaluate( ( e ) => [ getComputedStyle( e ).opacity, getComputedStyle( e.querySelector( 'img' ) ).filter ].join() );
	check( 'credit links to DSD Works in a new window', 'https://dsdworks.com/' === await credit.getAttribute( 'href' ) && '_blank' === await credit.getAttribute( 'target' ) );
	{ const b = await credit.locator( 'img' ).boundingBox(); check( 'credit logo is 17 high, in proportion', 17 === b.height && Math.abs( b.width - 44.65 ) < 0.1, b ); }
	check( 'credit is gray and faint at rest', '0.4,grayscale(1)' === await look(), await look() );
	await credit.hover(); await p.waitForTimeout( 400 ); check( 'credit lights up when pointed at', '1,none' === await look(), await look() );
	await p.screenshot( { path: SHOTS + '/settings-credit-hover.png' } ); await p.mouse.move( 700, 900 ); await p.waitForTimeout( 400 );
	// Axe skips only the contrast of the credit, which is faint on purpose.
	let v = await axe(); check( 'axe: monogram chosen', ! v.length, v );
	{ const b = await p.locator( '.dsdw-pick-art' ).nth( 1 ).boundingBox(); await p.mouse.click( b.x + 40, b.y + 40 ); }
	check( 'clicking a picture picks its card', await p.isChecked( 'input[value="assigned"]' ) );
	await p.focus( 'input[value="assigned"]' ); await p.keyboard.press( 'ArrowDown' );
	check( 'arrow key moves to the next card and opens the portraits', await p.isVisible( '.dsdw-everyone' ) );
	await p.keyboard.press( 'Tab' ); await p.keyboard.press( 'ArrowRight' );
	const now = await p.inputValue( 'input[name$="[default_portrait]"]:checked' );
	check( 'keyboard changes the portrait and its card', now !== 'portrait-01' && ( await everyone() ).includes( now ), [ now, await everyone() ] );
	{ const b = await p.locator( '.dsdw-portrait' ).nth( 6 ).boundingBox(); await p.mouse.click( b.x + 20, b.y + 20 ); } await p.waitForTimeout( 900 );
	v = await axe(); check( 'axe: one portrait chosen', ! v.length, v );
	await p.screenshot( { path: SHOTS + '/settings-portrait.png' } );
	await save(); await p.goto( url );
	check( 'portrait choice is saved', await p.isChecked( 'input[value="portrait"]' ) && await p.isChecked( 'input[value="portrait-07"]' ) && ( await everyone() ).includes( 'portrait-07' ) );
	await p.goto( BASE + '/wp-admin/users.php' );
	check( 'users get it', /portrait-07/.test( await p.innerHTML( '#the-list' ) ) );
	await p.goto( url ); await pick( 'neutral' ); await save(); check( 'other options keep the portrait for later', await p.isChecked( 'input[value="neutral"]' ) && await p.isChecked( 'input[value="portrait-07"]' ) );
	await p.setViewportSize( { width: 375, height: 800 } ); await pick( 'portrait' );
	check( 'no sideways scrolling on a phone', await p.evaluate( () => document.documentElement.scrollWidth <= innerWidth ) );
	await p.waitForTimeout( 800 ); await p.screenshot( { path: SHOTS + '/settings-phone.png', fullPage: true } );
	await p.evaluate( () => { document.querySelector( 'input[value="portrait-01"]' ).checked = true; } ); await pick( 'monogram' ); await save();
	const n = await ( await b.newContext( { javaScriptEnabled: false, storageState: await c.storageState() } ) ).newPage(); await n.goto( url );
	check( 'works without JavaScript: portraits stay visible', await n.isVisible( '.dsdw-everyone' ) );
	check( 'no script errors', ! errors.length, errors );
	await b.close(); console.log( bad ? `${ bad } failed` : 'all passed' ); process.exit( bad ? 1 : 0 );
} )();
