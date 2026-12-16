/**
 * Licensing banners: the close button dismisses a banner through AJAX.
 *
 * Shared licensing code: the settings come from the localized `melapressLicenseBanner` object.
 *
 * @since 2.5.0
 */
( function() {
	'use strict';

	const config = window.melapressLicenseBanner || {};

	/**
	 * Dismiss the banner whose close button was clicked.
	 *
	 * @param {MouseEvent} event - Click event.
	 */
	const dismissBanner = async ( event ) => {
		const button = event.target.closest( `.${ config.prefix }-license-banner__dismiss` );

		if ( ! button ) {
			return;
		}

		const banner = button.closest( `.${ config.prefix }-license-banner` );

		banner.remove();

		try {
			await fetch( config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				},
				body: new URLSearchParams( {
					action: config.action,
					nonce: config.nonce,
					banner: banner.dataset.banner || '',
				} ),
			} );
		} catch ( e ) {
			// The banner shows again on the next page load.
		}
	};

	document.addEventListener( 'click', dismissBanner );
}() );
