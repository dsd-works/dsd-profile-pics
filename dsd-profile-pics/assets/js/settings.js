/**
 * Portrait picker on the settings screen. Without this script the portraits stay visible and saving still works.
 */
( function () {
	'use strict';

	const root = document.querySelector( '.dsdw-settings' );
	if ( ! root ) {
		return;
	}

	const everyone = root.querySelector( '.dsdw-everyone' );

	function update() {
		const look = root.querySelector( 'input[name$="[default]"]:checked' ).value;
		const portrait = root.querySelector( 'input[name$="[default_portrait]"]:checked + img' ).src;

		everyone.hidden = 'portrait' !== look;
		root.querySelectorAll( '.is-everyone' ).forEach( ( image ) => {
			image.src = portrait;
		} );
	}

	root.addEventListener( 'change', update );
	update();
} )();
