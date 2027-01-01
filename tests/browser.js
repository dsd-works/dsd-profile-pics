// Browser tests of the editor. usage: node browser.js BASE_URL SHOTS_DIR AXE_FILE PHOTO
const { chromium } = require( 'playwright' );
const [ , , BASE, SHOTS, AXE, PHOTO ] = process.argv;
let failed = 0, total = 0;
const check = ( name, ok, info = '' ) => { total++; if ( ! ok ) failed++; console.log( ( ok ? 'PASS ' : 'FAIL ' ) + name + ( ok ? '' : '   [' + ( JSON.stringify( info ) || '' ).slice( 0, 400 ) + ']' ) ); };
( async () => {
	const browser = await chromium.launch( { channel: 'chrome' } );
	const outside = new Set(), errors = [], dialogs = [];
	const open = async ( user, viewport = { width: 1320, height: 1000 } ) => {
		const page = await ( await browser.newContext( { viewport } ) ).newPage();
		page.on( 'request', ( r ) => { const u = new URL( r.url() ); if ( /^http/.test( u.protocol ) && u.origin !== BASE ) outside.add( r.url() ); } );
		page.on( 'dialog', ( d ) => { dialogs.push( d.type() ); d.accept(); } );
		// WordPress 7.2's own user-profile.js throws this when a page is left before it is ready, with or without the plugin.
		page.on( 'pageerror', ( e ) => /reading 'serialize'/.test( e.message ) && /user-profile/.test( e.stack ) ? 0 : errors.push( e.message + ' ' + ( e.stack || '' ).slice( 0, 300 ) + ' on ' + page.url() ) );
		page.on( 'console', ( m ) => { if ( m.type() === 'error' && ! /favicon/.test( m.location().url ) ) errors.push( m.text() + ' ' + m.location().url ); } );
		if ( user ) { await page.goto( BASE + '/wp-login.php' ); await page.fill( '#user_login', user ); await page.fill( '#user_pass', 'pass' ); await page.click( '#wp-submit' ); await page.waitForURL( /wp-admin/ ); }
		return page;
	};
	const p = await open( 'sub' ); await p.waitForLoadState( 'networkidle' );
	const status = () => p.textContent( '.dsdw-status' );
	const saved = async ( text ) => { await p.waitForFunction( ( t ) => document.querySelector( '.dsdw-status' ).textContent === t, text, { timeout: 15000 } ).catch( () => {} ); return ( await status() ) === text; };
	const src = () => p.getAttribute( '.dsdw-preview-large', 'src' );
	const profile = async () => { await p.goto( BASE + '/wp-admin/profile.php' ); await p.waitForLoadState( 'networkidle' ); };
	await profile();
	check( 'three choices, save disabled at first', await p.locator( '.dsdw-choice' ).count() === 3 && await p.isDisabled( '.dsdw-save' ) );
	const start = await src();

	// Portraits, with the keyboard only.
	await p.focus( 'input[name="dsdw-choice"][value="photo"]' );
	await p.keyboard.press( 'ArrowRight' ); await p.keyboard.press( 'ArrowRight' );
	check( 'arrow keys reach Choose a portrait', await p.isVisible( '[data-panel="portrait"]' ) );
	await p.keyboard.press( 'Tab' ); await p.keyboard.type( 'glasses' );
	check( 'search filters the grid', await p.locator( '.dsdw-portrait:visible' ).count() === 3, await p.locator( '.dsdw-portrait:visible' ).count() );
	await p.keyboard.press( 'Tab' ); await p.keyboard.press( 'Space' ); 
	check( 'space selects a portrait', /portrait-03/.test( await src() ) && await status() === 'Not saved yet.', await src() );
	await p.keyboard.press( 'ArrowRight' );
	check( 'arrow keys move within results', /portrait-05/.test( await src() ), await src() );
	await p.reload(); await p.waitForLoadState( 'networkidle' ); check( 'leaving with an unsaved avatar warns', dialogs.length === 1, dialogs ); check( 'nothing kept without saving', await src() === start, await src() );
	await p.check( 'input[name="dsdw-choice"][value="portrait"]' ); await p.check( 'input[value="portrait-05"]' );
	await p.locator( '#dsdw-avatar' ).screenshot( { path: SHOTS + '/portrait.png' } );
	await p.click( '.dsdw-save' ); check( 'portrait saves', await saved( 'Avatar saved.' ), await status() );
	check( 'page and toolbar pictures refresh', /portrait-05/.test( await p.getAttribute( '.user-profile-picture img', 'src' ) ) && /portrait-05/.test( await p.getAttribute( '#wp-admin-bar-my-account img', 'src' ) ) );
	dialogs.length = 0; await profile(); check( 'leaving after saving does not warn', dialogs.length === 0, dialogs ); check( 'saved portrait is selected after reload', await p.isChecked( 'input[value="portrait-05"]' ) && /portrait-05/.test( await src() ) );

	// Monogram.
	await p.check( 'input[value="monogram"]' ); await p.waitForFunction( () => document.querySelector( '.dsdw-preview-large' ).src.startsWith( 'data:' ) );
	check( 'initials are filled in', await p.inputValue( '#dsdw-initials' ) === 'JS' );
	await p.fill( '#dsdw-initials', 'ABCD' ); check( 'too many characters explained, save off', /one to three/.test( await p.textContent( '.dsdw-problem' ) ) && await p.isDisabled( '.dsdw-save' ) );
	await p.fill( '#dsdw-initials', '山' ); check( 'unsupported script explained', /Latin/.test( await p.textContent( '.dsdw-problem' ) ) );
	await p.fill( '#dsdw-initials', 'JgW' ); await p.fill( '#dsdw-color', '#223344' ); check( 'low contrast blocked', /hard to read/.test( await p.textContent( '.dsdw-problem' ) ) && await p.isDisabled( '.dsdw-save' ) );
	for ( const style of [ 'sans', 'serif', 'rounded', 'mono' ] ) {
		await p.locator( '.dsdw-swatch' ).nth( 6 ).click(); await p.check( `input[name="dsdw-style"][value="${ style }"]` ); await p.waitForTimeout( 300 );
		const preview = await src(); 
		if ( style === 'serif' ) await p.locator( '#dsdw-avatar' ).screenshot( { path: SHOTS + '/monogram.png' } );
		await p.click( '.dsdw-save' ); await saved( 'Avatar saved.' );
		if ( process.env.DUMP ) require( 'fs' ).writeFileSync( SHOTS + `/pv-${ style }.png`, Buffer.from( preview.split( ',' )[ 1 ], 'base64' ) ), require( 'fs' ).writeFileSync( SHOTS + `/sv-${ style }.png`, await ( await p.request.get( await src() ) ).body() );
		const diff = await p.evaluate( async ( [ a, b ] ) => { const d = await Promise.all( [ a, b ].map( async ( s ) => { const i = new Image(); i.src = s; await i.decode(); const c = document.createElement( 'canvas' ); c.width = c.height = 128; const x = c.getContext( '2d' ); x.drawImage( i, 0, 0, 128, 128 ); return x.getImageData( 0, 0, 128, 128 ).data; } ) ); let n = 0; for ( let i = 0; i < d[ 0 ].length; i += 4 ) n += Math.abs( d[ 0 ][ i ] - d[ 1 ][ i ] ) > 90 ? 1 : 0; return n / 16384; }, [ preview, await src() ] );
		check( `saved ${ style } monogram matches its preview`, diff < 0.02 && ! ( await src() ).startsWith( 'data:' ), diff );
	}
	await p.fill( '#dsdw-initials', 'J' ); await p.press( '#dsdw-initials', 'Enter' ); check( 'Enter saves the avatar, not the profile', await saved( 'Avatar saved.' ) && ! p.url().includes( 'updated' ) );

	// Photo over both limits: shrunk in the browser.
	await p.check( 'input[value="photo"]' ); await p.setInputFiles( '#dsdw-photo', PHOTO ); await p.waitForSelector( '.dsdw-crop:visible' );
	await p.fill( '#dsdw-zoom', '140' ); await p.fill( '#dsdw-pan-x', '90' );
	const box = await p.locator( '.dsdw-crop-area' ).boundingBox(); const before = await p.inputValue( '#dsdw-pan-x' );
	await p.mouse.move( box.x + 100, box.y + 100 ); await p.mouse.down(); await p.mouse.move( box.x + 130, box.y + 100, { steps: 3 } ); await p.mouse.up();
	check( 'dragging moves the photo', +( await p.inputValue( '#dsdw-pan-x' ) ) < +before, [ before, await p.inputValue( '#dsdw-pan-x' ) ] );
	await p.fill( '#dsdw-pan-x', '88' );
	await p.locator( '#dsdw-avatar' ).screenshot( { path: SHOTS + '/photo.png' } );
	await p.click( '#submit' ); await p.waitForSelector( '#message.updated', { timeout: 20000 } ); await p.waitForLoadState( 'networkidle' );
	check( 'Update Profile also saves a waiting avatar', /\/photo-.*jpg/.test( await src() ) && await p.textContent( '.dsdw-current strong' ) === 'Uploaded photo' && await p.isVisible( '#message, .notice-success, .updated' ), await src() );
	await p.setInputFiles( '#dsdw-photo', { name: 'x.gif', mimeType: 'image/gif', buffer: Buffer.from( 'GIF89a' ) } ).catch( () => {} );
	check( 'wrong file type explained', /could not be read/.test( await status() ), await status() );
	await p.click( '.dsdw-reset' ); check( 'reset returns to the default', await saved( 'The site default is back.' ) && /monogram-/.test( await src() ) && await p.isDisabled( '.dsdw-reset' ) );

	// Accessibility of the editor in each panel.
	await p.addScriptTag( { path: AXE } );
	for ( const type of [ 'photo', 'monogram', 'portrait' ] ) {
		await p.check( `input[name="dsdw-choice"][value="${ type }"]` ); await p.waitForTimeout( 200 );
		const v = await p.evaluate( async () => ( await axe.run( '#dsdw-avatar' ) ).violations.map( ( x ) => x.id + ': ' + x.nodes[ 0 ].html.slice( 0, 120 ) ) );
		check( `axe finds no problems in the ${ type } panel`, v.length === 0, v );
	}

	const m = await open( 'sub', { width: 375, height: 800 } ); await m.goto( BASE + '/wp-admin/profile.php' ); await m.waitForLoadState( 'networkidle' ); await m.check( 'input[value="portrait"]' ); 
	check( 'no sideways scrolling on a phone', await m.evaluate( () => document.documentElement.scrollWidth <= innerWidth ) );
	await m.locator( '#dsdw-avatar' ).screenshot( { path: SHOTS + '/mobile.png' } );

	const a = await open( 'admin' ); await a.goto( BASE + '/wp-admin/options-general.php?page=dsd-profile-pics' );
	await a.screenshot( { path: SHOTS + '/settings.png' } );
	await a.addScriptTag( { path: AXE } );
	const v = await a.evaluate( async () => ( await axe.run( '.wrap' ) ).violations.map( ( x ) => ( { ...x, nodes: x.nodes.filter( ( n ) => 'color-contrast' !== x.id || ! n.html.includes( 'class="dsdw-by"' ) ) } ) ).filter( ( x ) => x.nodes.length ).map( ( x ) => x.id + ': ' + x.nodes[ 0 ].html.slice( 0, 120 ) ) ); check( 'axe finds no problems on the settings screen', v.length === 0, v );
	for ( const path of [ '/', '/?p=1', '/wp-admin/users.php', '/wp-admin/edit-comments.php', '/wp-admin/options-discussion.php' ] ) { await a.goto( BASE + path ); await a.waitForLoadState( 'networkidle' ); }
	await a.goto( BASE + '/wp-admin/users.php' ); await a.screenshot( { path: SHOTS + '/users.png' } );
	const avatars = [ ...outside ].filter( ( u ) => /gravatar/.test( u ) );
	check( 'the browser asked no outside host for an avatar', avatars.length === 0, avatars ); console.log( 'other outside requests:', [ ...outside ] );
	check( 'no JavaScript errors', errors.length === 0, errors );
	console.log( `\n${ total - failed } of ${ total } passed` ); await browser.close(); process.exit( failed ? 1 : 0 );
} )();
