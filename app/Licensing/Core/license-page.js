/**
 * License page.
 *
 * Activates, deactivates, syncs and changes the license through the license page AJAX handlers, for Freemius
 * ("sk_") and EDD ("edd_") keys. On a multisite network, the requests are sent again while sites are left for
 * another batch, and again a few seconds later while another licensing task holds the network lock.
 *
 * Shared licensing code: the settings, texts and element ID prefix come from the localized `melapressLicense` object.
 *
 * @since 2.5.0
 */
( function() {
	'use strict';

	const config = window.melapressLicense || {};

	const LicensePage = {

		/** @type {HTMLElement|null} Notice message container. */
		messageEl: null,

		/** @type {string} Element ID and class prefix (e.g. 'mls'). */
		prefix: '',

		/** @type {string} The masked key shown before a license change started, restored on cancel. */
		originalKey: '',

		/** @type {boolean} Whether the change license flow is active. */
		isChanging: false,

		/**
		 * Initialize cached elements and bind events.
		 */
		init() {
			this.prefix    = config.prefix || 'mls';
			this.messageEl = this.getElement( 'message' );

			if ( ! this.messageEl ) {
				return;
			}

			this.bindEvents();
		},

		/**
		 * Returns a license page element by the part of its ID after the prefix.
		 *
		 * @param {string} name - ID part after "{prefix}-license-".
		 *
		 * @return {HTMLElement|null} The element, or null when the page doesn't have it.
		 */
		getElement( name ) {
			return document.getElementById( `${ this.prefix }-license-${ name }` );
		},

		/**
		 * Bind events to the license action buttons.
		 */
		bindEvents() {
			const handlers = {
				activate: () => this.activate(),
				deactivate: () => this.openDeactivateDialog(),
				sync: () => this.sync(),
				change: () => this.startChange(),
				'deactivate-confirm': () => this.confirmDeactivate(),
				'deactivate-cancel': () => this.closeDeactivateDialog(),
			};

			Object.keys( handlers ).forEach( ( name ) => {
				const button = this.getElement( name );

				if ( button ) {
					button.addEventListener( 'click', handlers[ name ] );
				}
			} );

			const dialog = this.getElement( 'deactivate-dialog' );

			if ( dialog ) {
				// The content sits in an inner wrapper, so only a click on the backdrop targets the dialog itself.
				dialog.addEventListener( 'click', ( event ) => {
					if ( event.target === dialog ) {
						this.closeDeactivateDialog();
					}
				} );
			}

			const keyInput = this.getElement( 'key' );

			if ( keyInput ) {
				keyInput.addEventListener( 'keydown', ( event ) => this.submitOnEnter( event ) );
			}
		},

		/**
		 * Show a notice message on the license page.
		 *
		 * @param {string} text - The message text.
		 * @param {string} type - Notice type: 'success', 'error' or 'warning'.
		 */
		showMessage( text, type ) {
			const types = [ 'success', 'error', 'warning' ];

			this.messageEl.className = `${ this.prefix }-license-notice`;
			this.messageEl.classList.add( `${ this.prefix }-license-notice--${ types.includes( type ) ? type : 'info' }` );
			this.messageEl.textContent = text;
		},

		/**
		 * Show a notice message with links on the license page.
		 *
		 * The server passes the HTML through wp_kses(), which allows only links, bold text and line breaks.
		 *
		 * @param {string} html - The message HTML.
		 * @param {string} type - Notice type: 'success', 'error' or 'warning'.
		 */
		showHtmlMessage( html, type ) {
			this.showMessage( '', type );
			this.messageEl.innerHTML = html;
		},

		/**
		 * Hide the notice message.
		 */
		clearMessage() {
			this.messageEl.className   = `${ this.prefix }-license-notice`;
			this.messageEl.textContent = '';
		},

		/**
		 * Returns the message of a response, or a fallback text.
		 *
		 * @param {Object} response - Parsed JSON response.
		 * @param {string} fallback - Text used when the response has no message.
		 *
		 * @return {string} Message.
		 */
		getResponseMessage( response, fallback ) {
			return response?.data?.message ? response.data.message : fallback;
		},

		/**
		 * Disable or enable the license action buttons, so no other request starts while one runs.
		 *
		 * @param {boolean} isDisabled - Whether the buttons are disabled.
		 */
		setButtonsDisabled( isDisabled ) {
			[ 'activate', 'deactivate', 'sync', 'change', 'activate-new', 'cancel-change' ].forEach( ( name ) => {
				const button = this.getElement( name );

				if ( button ) {
					button.disabled = isDisabled;
				}
			} );
		},

		/**
		 * Send a POST request to the WordPress AJAX endpoint.
		 *
		 * @param {string} action    - The AJAX action name.
		 * @param {Object} extraData - Additional key/value pairs to send.
		 *
		 * @return {Promise<Object>} Parsed JSON response.
		 */
		async postAjax( action, extraData = {} ) {
			const body = new URLSearchParams( {
				action,
				nonce: config.nonce,
				...extraData,
			} );

			const response = await fetch( config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				},
				body,
			} );

			return response.json();
		},

		/**
		 * Show the progress of a network batch.
		 *
		 * @param {Object} progress           - Progress returned by the server.
		 * @param {number} progress.completed - Number of sites the batch is done with.
		 * @param {number} progress.total     - Number of sites of the network.
		 */
		showProgress( { completed, total } ) {
			const progressEl = this.getElement( 'progress' );

			if ( ! progressEl || ! total ) {
				return;
			}

			progressEl.classList.add( `${ this.prefix }-license-progress--visible` );
			this.getElement( 'progress-bar' ).value = Math.round( ( completed / total ) * 100 );
			this.getElement( 'progress-text' ).textContent = config.i18n.processingSites
				.replace( '%1$d', completed )
				.replace( '%2$d', total );
		},

		/**
		 * Hide the progress of a network batch.
		 */
		hideProgress() {
			const progressEl = this.getElement( 'progress' );

			if ( progressEl ) {
				progressEl.classList.remove( `${ this.prefix }-license-progress--visible` );
			}
		},

		/**
		 * Send a license request, and send it again while network sites are left for another batch.
		 *
		 * @param {string} action    - The AJAX action name.
		 * @param {Object} extraData - Additional key/value pairs to send.
		 *
		 * @return {Promise<Object>} Parsed JSON response of the last request.
		 */
		async runBatchedRequest( action, extraData = {} ) {
			const hasPendingBatch = ( response ) => {
				const progress = response?.data?.progress;

				return Boolean( response?.success && progress && ! progress.is_complete );
			};

			let response = await this.postWhenFree( action, extraData );

			// A network is handled a few sites per request: send the request again until the batch is complete.
			while ( hasPendingBatch( response ) ) {
				this.showProgress( response.data.progress );

				// The batch ID lets the server refuse the request when another tab or window started a new batch meanwhile.
				response = await this.postWhenFree( action, {
					...extraData,
					continue: '1',
					batch: response.data.progress.batch_id || '',
				} );
			}

			this.hideProgress();

			return response;
		},

		/**
		 * Send a license request, and send it again a few seconds later while another licensing task holds the network lock.
		 *
		 * The server changes nothing when it answers 'license_busy', so the same request can be sent again.
		 *
		 * @param {string} action - The AJAX action name.
		 * @param {Object} data   - Key/value pairs to send.
		 *
		 * @return {Promise<Object>} Parsed JSON response, the busy error when the lock stayed taken for every retry.
		 */
		async postWhenFree( action, data ) {
			const maxRetries = 6;
			const retryDelay = 5000;

			let response = await this.postAjax( action, data );

			for ( let retry = 0; retry < maxRetries; retry++ ) {
				const isBusy = ! response?.success && 'license_busy' === response?.data?.code;

				if ( ! isBusy ) {
					break;
				}

				await new Promise( ( resolve ) => setTimeout( resolve, retryDelay ) );

				response = await this.postAjax( action, data );
			}

			return response;
		},

		/**
		 * Run a license request from a button, show its result, and go to the next page when it succeeded.
		 *
		 * @param {Object}      options                - Request options.
		 * @param {HTMLElement} options.button         - Button that started the request.
		 * @param {string}      options.action         - The AJAX action name.
		 * @param {string}      options.busyText       - Button text while the request runs.
		 * @param {string}      options.idleText       - Button text after a failed request.
		 * @param {string}      options.successText    - Message when the response has none.
		 * @param {string}      options.failureText    - Message when the response has none.
		 * @param {Object}      options.extraData      - Additional key/value pairs to send.
		 * @param {boolean}     options.reload         - Whether the page reloads after a success, instead of opening the plugin page.
		 */
		async runRequest( { button, action, busyText, idleText, successText, failureText, extraData = {}, reload = false } ) {
			// The buttons are disabled while a request runs: a second request, for example from the Enter key, is ignored.
			if ( button.disabled ) {
				return;
			}

			this.setButtonsDisabled( true );
			button.textContent = busyText;
			this.clearMessage();

			try {
				const response = await this.runBatchedRequest( action, extraData );

				if ( response?.success ) {
					if ( response.data?.html ) {
						this.showHtmlMessage( response.data.html, response.data.type || 'success' );
					} else {
						this.showMessage( this.getResponseMessage( response, successText ), response.data?.type || 'success' );
					}

					setTimeout( () => {
						if ( reload ) {
							window.location.reload();
						} else {
							window.location.href = config.redirectUrl;
						}
					}, 1000 );

					return;
				}

				if ( response?.data?.html ) {
					this.showHtmlMessage( response.data.html, 'error' );
				} else {
					this.showMessage( this.getResponseMessage( response, failureText ), 'error' );
				}
			} catch ( e ) {
				this.showMessage( config.i18n.networkError, 'error' );
			}

			this.setButtonsDisabled( false );
			button.textContent = idleText;
		},

		/**
		 * Returns the entered license key, or shows a message when none was entered.
		 *
		 * @return {string} The trimmed key, or an empty string.
		 */
		getEnteredKey() {
			const licenseKey = this.getElement( 'key' ).value.trim();

			if ( ! licenseKey ) {
				this.showMessage( config.i18n.enterLicenseKey, 'error' );
			}

			return licenseKey;
		},

		/**
		 * Activate the entered key. The server detects the key type (sk_ for Freemius, edd_ for EDD).
		 */
		activate() {
			const licenseKey = this.getEnteredKey();

			if ( ! licenseKey ) {
				return;
			}

			this.runRequest( {
				button: this.getElement( 'activate' ),
				action: config.actions.activate,
				busyText: config.i18n.activatingText,
				idleText: config.i18n.activateBtn,
				successText: config.i18n.activatedSuccess,
				failureText: config.i18n.activationFailed,
				extraData: { license_key: licenseKey },
			} );
		},

		/**
		 * Submit the key with the Enter key: activates it, or activates the new key during a license change.
		 *
		 * @param {KeyboardEvent} event - Key event of the license key field.
		 */
		submitOnEnter( event ) {
			if ( 'Enter' !== event.key ) {
				return;
			}

			event.preventDefault();

			const submitButton = this.getElement( this.isChanging ? 'activate-new' : 'activate' );

			// No key is read while a request runs, so the request status stays shown.
			if ( ! submitButton || submitButton.disabled ) {
				return;
			}

			if ( this.isChanging ) {
				this.changeLicense();
			} else {
				this.activate();
			}
		},

		/**
		 * Open the deactivation confirmation prompt.
		 */
		openDeactivateDialog() {
			this.getElement( 'deactivate-dialog' ).showModal();
		},

		/**
		 * Close the deactivation confirmation prompt without deactivating.
		 */
		closeDeactivateDialog() {
			this.getElement( 'deactivate-dialog' ).close();
		},

		/**
		 * Close the deactivation confirmation prompt and deactivate the license.
		 */
		confirmDeactivate() {
			this.closeDeactivateDialog();

			this.runRequest( {
				button: this.getElement( 'deactivate' ),
				action: config.actions.deactivate,
				busyText: config.i18n.deactivatingText,
				idleText: config.i18n.deactivateBtn,
				successText: config.i18n.deactivatedSuccess,
				failureText: config.i18n.deactivationFailed,
			} );
		},

		/**
		 * Sync the license with the store, then reload the page.
		 */
		sync() {
			this.runRequest( {
				button: this.getElement( 'sync' ),
				action: config.actions.sync,
				busyText: config.i18n.syncingText,
				idleText: config.i18n.syncBtn,
				successText: config.i18n.syncedSuccess,
				failureText: config.i18n.syncFailed,
				reload: true,
			} );
		},

		/**
		 * Start the license change flow: the key field becomes editable, with "Activate New" and "Cancel" buttons.
		 */
		startChange() {
			if ( this.isChanging ) {
				return;
			}

			this.isChanging = true;

			const input         = this.getElement( 'key' );
			const deactivateBtn = this.getElement( 'deactivate' );
			const syncBtn       = this.getElement( 'sync' );

			this.originalKey = input.value;

			[ 'deactivate', 'sync', 'change' ].forEach( ( name ) => {
				this.getElement( name ).style.display = 'none';
			} );

			input.removeAttribute( 'readonly' );
			input.type        = 'text';
			input.value       = '';
			input.placeholder = config.i18n.newKeyPlaceholder;
			input.focus();

			// "Activate New" takes the place of Deactivate in the key row.
			const activateNewBtn       = document.createElement( 'button' );
			activateNewBtn.type        = 'button';
			activateNewBtn.id          = `${ this.prefix }-license-activate-new`;
			activateNewBtn.className   = `${ this.prefix }-license-btn`;
			activateNewBtn.textContent = config.i18n.activateNewBtn;
			activateNewBtn.addEventListener( 'click', () => this.changeLicense() );
			deactivateBtn.parentNode.insertBefore( activateNewBtn, deactivateBtn );

			// "Cancel" takes the place of Sync and Change in the actions row.
			const cancelBtn       = document.createElement( 'button' );
			cancelBtn.type        = 'button';
			cancelBtn.id          = `${ this.prefix }-license-cancel-change`;
			cancelBtn.className   = `${ this.prefix }-license-btn-secondary ${ this.prefix }-license-btn-cancel`;
			cancelBtn.textContent = config.i18n.cancelBtn;
			cancelBtn.addEventListener( 'click', () => this.cancelChange() );
			syncBtn.parentNode.insertBefore( cancelBtn, syncBtn );
		},

		/**
		 * Cancel the license change flow and restore the key field and buttons.
		 */
		cancelChange() {
			const input = this.getElement( 'key' );

			input.value       = this.originalKey;
			input.type        = 'password';
			input.placeholder = '';
			input.setAttribute( 'readonly', '' );

			[ 'activate-new', 'cancel-change' ].forEach( ( name ) => {
				const button = this.getElement( name );

				if ( button ) {
					button.remove();
				}
			} );

			[ 'deactivate', 'sync', 'change' ].forEach( ( name ) => {
				this.getElement( name ).style.display = '';
			} );

			this.clearMessage();
			this.isChanging = false;
		},

		/**
		 * Replace the license key with the entered one, then reload the page.
		 *
		 * The old key's activations are freed on the server once the new key is active.
		 */
		changeLicense() {
			const licenseKey = this.getEnteredKey();

			if ( ! licenseKey ) {
				return;
			}

			this.runRequest( {
				button: this.getElement( 'activate-new' ),
				action: config.actions.change,
				busyText: config.i18n.changingText,
				idleText: config.i18n.activateNewBtn,
				successText: config.i18n.changedSuccess,
				failureText: config.i18n.changeFailed,
				extraData: { license_key: licenseKey },
				reload: true,
			} );
		},
	};

	// Initialize when the DOM is ready.
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', () => LicensePage.init() );
	} else {
		LicensePage.init();
	}
}() );
