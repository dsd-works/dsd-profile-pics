// Replaces DSD Works Avatar Manager 1.0.0 with Profile Pics by DSD Works through the dashboard, as a site owner would.
// usage: node upgrade.js BASE_URL OLD_ZIP NEW_ZIP PHOTO [old-first]   (needs users admin, ed and sub, password "pass"; neither plugin installed)
const { chromium } = require( 'playwright' );
const fs = require( 'fs' );
const [ , , BASE, OLD, NEW, PHOTO, ORDER ] = process.argv;
let bad = 0;
const check = ( name, ok, info = '' ) => { if ( ! ok ) bad++; console.log( ( ok ? 'PASS ' : 'FAIL ' ) + name + ( ok ? '' : '   ' + JSON.stringify( info ) ) ); };
( async () => {
	const b = await chromium.launch( { channel: 'chrome' } );
	const p = await b.newPage();
	p.on( 'dialog', ( d ) => d.accept() );
	await p.goto( BASE + '/wp-login.php' );
	await p.fill( '#user_login', 'admin' ); await p.fill( '#user_pass', 'pass' ); await p.click( '#wp-submit' ); await p.waitForLoadState();
	const upload = async ( zip ) => {
		await p.goto( BASE + '/wp-admin/plugin-install.php?tab=upload' );
		await p.setInputFiles( '#pluginzip', zip ); await p.click( '#install-plugin-submit' );
		await p.waitForSelector( 'a[href*="action=activate"]' );
	};
	const activate = async () => { await p.click( 'a[href*="action=activate"]' ); await p.waitForLoadState(); };
	const deactivate = async ( slug ) => { await p.goto( BASE + '/wp-admin/plugins.php' ); await p.click( `#deactivate-${ slug }` ); await p.waitForSelector( `#activate-${ slug }` ); };
	const remove = async ( slug ) => { await p.goto( BASE + '/wp-admin/plugins.php' ); await p.click( `#delete-${ slug }` ); await p.waitForSelector( `tr.deleted[data-slug="${ slug }"], tr[data-slug="${ slug }"].deleted`, { state: 'attached' } ); };
	const avatars = async () => {
		await p.goto( BASE + '/wp-admin/users.php' );
		return p.evaluate( async () => {
			const out = {};
			for ( const r of document.querySelectorAll( '#the-list tr' ) ) {
				const src = r.querySelector( 'img.avatar' ).src, a = await fetch( src ), h = await crypto.subtle.digest( 'SHA-256', await a.arrayBuffer() );
				out[ r.id ] = [ src.replace( /^.*\/(?=[^/]+$)/, '' ), a.status, [ ...new Uint8Array( h ) ].slice( 0, 8 ).join() ];
			}
			return out;
		} );
	};
	const O = 'dsd-works-avatar-manager', N = 'dsd-profile-pics';
	await upload( OLD ); await activate();
	await p.goto( BASE + '/wp-admin/users.php' );
	const id = await p.evaluate( () => Object.fromEntries( [ ...document.querySelectorAll( '#the-list tr' ) ].map( ( r ) => [ r.querySelector( '.username strong' ).textContent.trim(), r.id.slice( 5 ) ] ) ) );
	const jpg = fs.readFileSync( PHOTO ).toString( 'base64' );
	const saved = await p.evaluate( async ( { id, jpg } ) => {
		const nonce = await ( await fetch( 'admin-ajax.php?action=rest-nonce' ) ).text(), out = [];
		const photo = new Blob( [ Uint8Array.from( atob( jpg ), ( c ) => c.charCodeAt( 0 ) ) ], { type: 'image/jpeg' } );
		for ( const [ user, data ] of [ [ 'admin', { type: 'photo', photo } ], [ 'sub', { type: 'portrait', portrait: 'portrait-03' } ] ] ) {
			const f = new FormData(); for ( const k in data ) f.append( k, ...( k === 'photo' ? [ data[ k ], 'me.jpg' ] : [ data[ k ] ] ) );
			out.push( ( await fetch( '/?rest_route=/dsdw-avatar/v1/users/' + id[ user ], { method: 'POST', body: f, headers: { 'X-WP-Nonce': nonce } } ) ).status );
		}
		return out;
	}, { id, jpg } );
	check( '1.0.0 saves a photo and a portrait', saved.every( ( s ) => s === 200 ), saved );
	await p.goto( BASE + `/wp-admin/options-general.php?page=${ O }` );
	await p.fill( 'input[name$="[max_mb]"]', '3' ); await p.click( '#submit' ); await p.waitForLoadState();
	await fetch( BASE + '/wp-cron.php?doing_wp_cron' ); await p.waitForTimeout( 2500 );
	const before = await avatars();
	check( 'everyone has a stored avatar before', Object.values( before ).every( ( a ) => a[ 1 ] === 200 ) && before[ 'user-' + id.admin ][ 0 ].startsWith( 'photo-' ), before );
	const same = async ( when ) => { const now = await avatars(); check( 'same avatars, byte for byte: ' + when, JSON.stringify( now ) === JSON.stringify( before ), { before, now } ); };

	if ( ORDER === 'old-first' ) {
		await deactivate( O ); await remove( O );
		await upload( NEW ); await activate();
	} else {
		await upload( NEW ); await activate();
		await p.goto( BASE + '/wp-admin/plugins.php' );
		check( 'both can be active, with a notice', /DSD Works Avatar Manager/.test( await p.locator( '.notice-warning' ).allTextContents().then( ( t ) => t.join() ) ) );
		await same( 'both active' );
		await deactivate( O ); await same( 'old one deactivated' );
		await remove( O );
	}
	await same( 'old one deleted' );
	await p.goto( BASE + `/wp-admin/options-general.php?page=${ N }` );
	check( 'settings kept', await p.inputValue( 'input[name$="[max_mb]"]' ) === '3' );
	check( 'new name on the settings screen', await p.textContent( '.wrap h1' ) === 'Profile Pics by DSD Works' );
	await p.goto( BASE + '/wp-admin/plugins.php' );
	check( 'only the new plugin is left', await p.locator( `tr[data-slug="${ O }"]` ).count() === 0 && await p.locator( `tr.active[data-plugin^="${ N }/"]` ).count() === 1 );
	check( 'no notice left', await p.locator( '.notice-warning' ).count() === 0 );
	await p.goto( BASE + '/wp-admin/profile.php' );
	check( 'the editor opens on the saved photo', await p.locator( '#dsdw-avatar' ).isVisible() );
	await b.close();
	console.log( bad ? `${ bad } failed` : 'all passed' ); process.exit( bad ? 1 : 0 );
} )();
