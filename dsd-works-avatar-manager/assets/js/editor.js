/**
 * Avatar editor on profile screens. Nothing is sent to the site until Save is pressed.
 */
( function () {
	'use strict';

	const root = document.getElementById( 'dsdw-avatar' );
	if ( ! root ) {
		return;
	}

	const { __, sprintf } = wp.i18n;
	const config = JSON.parse( root.dataset.config );
	const $ = ( selector ) => root.querySelector( selector );
	const $$ = ( selector ) => Array.from( root.querySelectorAll( selector ) );
	const checked = ( name ) => $( 'input[name="' + name + '"]:checked' );

	const large = $( '.dsdw-preview-large' );
	const small = $( '.dsdw-preview-small' );
	const saveButton = $( '.dsdw-save' );
	const resetButton = $( '.dsdw-reset' );
	const status = $( '.dsdw-status' );
	const problem = $( '.dsdw-problem' );
	const crop = $( '.dsdw-crop' );
	const area = $( '.dsdw-crop-area' );
	const fileInput = $( '#dsdw-photo' );
	const zoom = $( '#dsdw-zoom' );
	const panX = $( '#dsdw-pan-x' );
	const panY = $( '#dsdw-pan-y' );
	const initials = $( '#dsdw-initials' );
	const background = $( '#dsdw-background' );
	const color = $( '#dsdw-color' );

	const saved = { large: large.src, small: small.src };
	let photo = null; // { image, file } once a file was chosen.
	let dirty = false;
	let busy = false;
	let skip = false; // True when the profile form may go ahead without another try.

	function say( message, isError ) {
		status.textContent = message;
		status.classList.toggle( 'is-error', !! isError );
	}

	function show( src, smallSrc ) {
		large.src = src;
		small.src = smallSrc || src;
	}

	/* Unsaved changes ------------------------------------------------------ */

	function setDirty( value ) {
		dirty = value;
		skip = false;
		saveButton.disabled = ! value || busy;
		if ( value ) {
			say( __( 'Not saved yet.', 'dsd-works-avatar-manager' ) );
		}
	}

	function setBusy( value ) {
		busy = value;
		saveButton.disabled = value || ! dirty;
		resetButton.disabled = value || ! config.type;
		root.setAttribute( 'aria-busy', value ? 'true' : 'false' );
	}

	/* Photo ---------------------------------------------------------------- */

	function cropBox() {
		const { naturalWidth: w, naturalHeight: h } = photo.image;
		const side = Math.min( w, h ) / ( zoom.value / 100 );
		return {
			side,
			x: ( w - side ) * ( panX.value / 100 ),
			y: ( h - side ) * ( panY.value / 100 ),
		};
	}

	function drawPhoto() {
		const box = cropBox();
		const context = area.getContext( '2d' );
		context.clearRect( 0, 0, area.width, area.height );
		context.drawImage( photo.image, box.x, box.y, box.side, box.side, 0, 0, area.width, area.height );
		show( area.toDataURL() );

		if ( Math.floor( box.side ) < config.minSide ) {
			setDirty( false );
			say( __( 'The selected area is too small. Zoom out or use a larger photo.', 'dsd-works-avatar-manager' ), true );
		} else {
			setDirty( true );
		}
	}

	function clearPhoto() {
		if ( photo ) {
			URL.revokeObjectURL( photo.image.src );
		}
		photo = null;
		fileInput.value = '';
		crop.hidden = true;
		show( saved.large, saved.small );
		setDirty( false );
		say( '' );
	}

	function choosePhoto() {
		const file = fileInput.files[ 0 ];
		if ( ! file ) {
			return;
		}
		const image = new Image();
		image.onload = () => {
			if ( photo ) {
				URL.revokeObjectURL( photo.image.src );
			}
			photo = { image, file };
			zoom.value = 100;
			panX.value = 50;
			panY.value = 50;
			crop.hidden = false;
			drawPhoto();
		};
		image.onerror = () => {
			clearPhoto();
			say( __( 'This photo could not be read. Use a JPEG, PNG or WebP photo.', 'dsd-works-avatar-manager' ), true );
		};
		if ( config.mimes.includes( file.type ) ) {
			image.src = URL.createObjectURL( file );
		} else {
			image.onerror();
		}
	}

	/** Sends the original file, or a smaller copy when it is over the site's limits. */
	async function photoData() {
		const { image, file } = photo;
		const box = cropBox();
		const data = new FormData();
		const longest = Math.max( image.naturalWidth, image.naturalHeight );

		if ( file.size <= config.maxBytes && longest <= config.maxPx ) {
			data.append( 'photo', file );
			data.append( 'crop_x', box.x / image.naturalWidth );
			data.append( 'crop_y', box.y / image.naturalHeight );
			data.append( 'crop_size', box.side / Math.min( image.naturalWidth, image.naturalHeight ) );
			return data;
		}

		const canvas = document.createElement( 'canvas' );
		canvas.width = canvas.height = Math.min( 1024, Math.floor( box.side ) );
		const context = canvas.getContext( '2d' );
		context.fillStyle = '#fff';
		context.fillRect( 0, 0, canvas.width, canvas.height );
		context.imageSmoothingQuality = 'high';
		context.drawImage( image, box.x, box.y, box.side, box.side, 0, 0, canvas.width, canvas.height );
		const blob = await new Promise( ( resolve ) => canvas.toBlob( resolve, 'image/jpeg', 0.92 ) );
		data.append( 'photo', blob, 'photo.jpg' );
		return data;
	}

	fileInput.addEventListener( 'change', choosePhoto );
	$( '.dsdw-remove-photo' ).addEventListener( 'click', () => {
		clearPhoto();
		fileInput.focus();
	} );
	[ zoom, panX, panY ].forEach( ( input ) => input.addEventListener( 'input', () => photo && drawPhoto() ) );

	area.addEventListener( 'pointerdown', ( start ) => {
		if ( ! photo ) {
			return;
		}
		area.setPointerCapture( start.pointerId );
		const from = { x: +panX.value, y: +panY.value };
		const { side } = cropBox();
		const scale = side / area.clientWidth;
		const room = { x: photo.image.naturalWidth - side, y: photo.image.naturalHeight - side };
		const move = ( event ) => {
			if ( room.x > 0 ) {
				panX.value = from.x - ( ( event.clientX - start.clientX ) * scale * 100 ) / room.x;
			}
			if ( room.y > 0 ) {
				panY.value = from.y - ( ( event.clientY - start.clientY ) * scale * 100 ) / room.y;
			}
			drawPhoto();
		};
		const stop = () => {
			area.removeEventListener( 'pointermove', move );
			area.removeEventListener( 'pointerup', stop );
			area.removeEventListener( 'pointercancel', stop );
		};
		area.addEventListener( 'pointermove', move );
		area.addEventListener( 'pointerup', stop );
		area.addEventListener( 'pointercancel', stop );
	} );

	/* Monogram ------------------------------------------------------------- */

	function luminance( hex ) {
		return [ 0.2126, 0.7152, 0.0722 ].reduce( ( sum, weight, i ) => {
			const c = parseInt( hex.substr( 1 + 2 * i, 2 ), 16 ) / 255;
			return sum + weight * ( c <= 0.04045 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 ) );
		}, 0 );
	}

	function contrast( a, b ) {
		const [ low, high ] = [ luminance( a ), luminance( b ) ].sort( ( x, y ) => x - y );
		return ( high + 0.05 ) / ( low + 0.05 );
	}

	function characters( text ) {
		return window.Intl && Intl.Segmenter ? Array.from( new Intl.Segmenter().segment( text ) ) : Array.from( text );
	}

	function monogramProblem( text ) {
		const count = characters( text ).length;
		if ( count < 1 || count > 3 ) {
			return __( 'Enter one to three characters.', 'dsd-works-avatar-manager' );
		}
		const drawable = Array.from( text ).every( ( char ) => {
			const code = char.codePointAt( 0 );
			return config.coverage.some( ( range ) => code >= range[ 0 ] && code <= range[ 1 ] );
		} );
		if ( ! drawable ) {
			return __( 'Use Latin, Greek or Cyrillic letters, numbers or common symbols, without spaces.', 'dsd-works-avatar-manager' );
		}
		if ( contrast( background.value, color.value ) < config.contrast ) {
			return __( 'The letters are too hard to read on this background. Choose colors that differ more.', 'dsd-works-avatar-manager' );
		}
		return '';
	}

	/** Follows the same layout rule as Monogram::render() in PHP. */
	async function drawMonogram() {
		const text = initials.value.trim().normalize();
		const message = monogramProblem( text );
		problem.textContent = message;
		if ( message ) {
			setDirty( false );
			say( '' );
			return;
		}

		const style = checked( 'dsdw-style' ).value;
		const family = '"DSDW Monogram ' + style[ 0 ].toUpperCase() + style.slice( 1 ) + '"';
		await document.fonts.load( '700 100px ' + family, text );

		const side = 512;
		const canvas = document.createElement( 'canvas' );
		canvas.width = canvas.height = side;
		const context = canvas.getContext( '2d' );
		context.fillStyle = background.value;
		context.fillRect( 0, 0, side, side );
		context.fillStyle = color.value;
		context.font = '700 200px ' + family;
		const cap = context.measureText( 'H' ).actualBoundingBoxAscent;
		const ink = context.measureText( text );
		const width = ink.actualBoundingBoxLeft + ink.actualBoundingBoxRight;
		const scale = Math.min( ( 0.36 * side ) / cap, ( 0.68 * side ) / width );
		context.font = '700 ' + 200 * scale + 'px ' + family;
		context.fillText( text, ( side - width * scale ) / 2 + ink.actualBoundingBoxLeft * scale, ( side + cap * scale ) / 2 );

		if ( current() === 'monogram' ) {
			show( canvas.toDataURL() );
			setDirty( true );
		}
	}

	[ initials, background, color ].forEach( ( input ) => input.addEventListener( 'input', drawMonogram ) );
	$$( 'input[name="dsdw-style"]' ).forEach( ( input ) => input.addEventListener( 'change', drawMonogram ) );
	$$( '.dsdw-swatch' ).forEach( ( button ) =>
		button.addEventListener( 'click', () => {
			background.value = button.dataset.background;
			color.value = button.dataset.color;
			drawMonogram();
		} )
	);

	/* Portrait ------------------------------------------------------------- */

	function showPortrait() {
		const input = checked( 'dsdw-portrait' );
		if ( ! input ) {
			show( saved.large, saved.small );
			setDirty( false );
			say( '' );
			return;
		}
		show( input.dataset.large );
		setDirty( config.type !== 'portrait' || config.portrait !== input.value );
		if ( ! dirty ) {
			say( '' );
		}
	}

	$$( 'input[name="dsdw-portrait"]' ).forEach( ( input ) => input.addEventListener( 'change', showPortrait ) );

	$( '#dsdw-search' ).addEventListener( 'input', ( event ) => {
		const words = event.target.value.toLowerCase().split( /[\s,]+/ ).filter( Boolean );
		let count = 0;
		$$( '.dsdw-portrait' ).forEach( ( label ) => {
			const match = words.every( ( word ) => label.title.toLowerCase().includes( word ) );
			label.hidden = ! match;
			count += match ? 1 : 0;
		} );
		$( '.dsdw-none' ).hidden = count > 0;
		/* translators: %d: number of portraits. */
		wp.a11y.speak( sprintf( __( 'Portraits shown: %d', 'dsd-works-avatar-manager' ), count ) );
	} );

	/* Choosing, saving and resetting --------------------------------------- */

	function current() {
		const input = checked( 'dsdw-choice' );
		return input ? input.value : '';
	}

	function openPanel( type ) {
		$$( '.dsdw-panel' ).forEach( ( panel ) => {
			panel.hidden = panel.dataset.panel !== type;
		} );
		if ( type === 'monogram' ) {
			drawMonogram();
		} else if ( type === 'portrait' ) {
			showPortrait();
		} else if ( photo ) {
			drawPhoto();
		} else {
			show( saved.large, saved.small );
			setDirty( false );
			say( '' );
		}
	}

	$$( 'input[name="dsdw-choice"]' ).forEach( ( input ) => input.addEventListener( 'change', () => openPanel( input.value ) ) );

	function finish( state, message ) {
		saved.large = state.url;
		saved.small = state.small;
		config.type = state.type === 'default' ? '' : state.type;
		show( saved.large, saved.small );
		$( '.dsdw-current strong' ).textContent = state.label;

		// Refresh the copies WordPress already printed on this screen.
		const others = Array.from( document.querySelectorAll( '.user-profile-picture img.avatar' ) );
		if ( config.self ) {
			others.push( ...document.querySelectorAll( '#wp-admin-bar-my-account img.avatar' ) );
		}
		others.forEach( ( image ) => {
			image.removeAttribute( 'srcset' );
			image.src = state.small;
		} );

		dirty = false;
		setBusy( false );
		say( message );
	}

	function fail( error ) {
		setBusy( false );
		say( ( error && error.message ) || __( 'The avatar could not be saved. Please try again.', 'dsd-works-avatar-manager' ), true );
	}

	async function save() {
		const type = current();
		setBusy( true );
		say( __( 'Saving…', 'dsd-works-avatar-manager' ) );
		try {
			const data = type === 'photo' ? await photoData() : new FormData();
			data.append( 'type', type );
			if ( type === 'monogram' ) {
				data.append( 'initials', initials.value );
				data.append( 'background', background.value );
				data.append( 'color', color.value );
				data.append( 'style', checked( 'dsdw-style' ).value );
			}
			if ( type === 'portrait' ) {
				data.append( 'portrait', checked( 'dsdw-portrait' ).value );
			}
			const state = await wp.apiFetch( { path: config.path, method: 'POST', body: data } );
			config.portrait = type === 'portrait' ? checked( 'dsdw-portrait' ).value : '';
			finish( state, __( 'Avatar saved.', 'dsd-works-avatar-manager' ) );
			return true;
		} catch ( error ) {
			fail( error );
			return false;
		}
	}

	async function reset() {
		setBusy( true );
		try {
			const state = await wp.apiFetch( { path: config.path, method: 'DELETE' } );
			config.portrait = '';
			$$( 'input[name="dsdw-choice"], input[name="dsdw-portrait"]' ).forEach( ( input ) => {
				input.checked = false;
			} );
			$$( '.dsdw-panel' ).forEach( ( panel ) => {
				panel.hidden = true;
			} );
			clearPhoto();
			finish( state, __( 'The site default is back.', 'dsd-works-avatar-manager' ) );
		} catch ( error ) {
			fail( error );
		}
	}

	saveButton.addEventListener( 'click', save );
	resetButton.addEventListener( 'click', reset );

	// Enter in one of these fields saves the avatar instead of submitting the whole profile.
	root.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Enter' && event.target.matches( 'input:not([type="file"]):not([type="color"])' ) ) {
			event.preventDefault();
			if ( dirty && ! busy ) {
				save();
			}
		}
	} );

	// The profile's own button also saves an avatar that is still waiting.
	// After a failed try, pressing it again saves the profile without the avatar.
	const form = root.closest( 'form' );
	if ( form ) {
		form.addEventListener( 'submit', async ( event ) => {
			if ( skip || ! dirty ) {
				return;
			}
			event.preventDefault();
			if ( busy ) {
				return;
			}
			const submitter = event.submitter;
			const done = await save();
			skip = true;
			if ( done ) {
				form.requestSubmit( submitter );
			} else {
				root.scrollIntoView();
			}
		} );
	}

	window.addEventListener( 'beforeunload', ( event ) => {
		if ( dirty && ! skip ) {
			event.preventDefault();
		}
	} );

	const start = $( 'input[name="dsdw-choice"][value="' + ( config.type || 'none' ) + '"]' );
	if ( start ) {
		start.checked = true;
		$$( '.dsdw-panel' ).forEach( ( panel ) => {
			panel.hidden = panel.dataset.panel !== config.type;
		} );
	}
} )();
