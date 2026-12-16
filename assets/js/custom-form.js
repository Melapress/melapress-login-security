/* global ajaxurl, pws_l10n, user_profile_l10n */
( function( $ ) {
	var $pass1,
	inputEvent;

	/*
	 * Use feature detection to determine whether password inputs should use
	 * the `keyup` or `input` event. Input is preferred but lacks support
	 * in legacy browsers.
	 */
	if ( 'oninput' in document.createElement( 'input' ) ) {
		inputEvent = 'input';
	} else {
		inputEvent = 'keyup';
	}

	// Password rule keys that have a hint in the password policy hints.
	const mlsAllowedErrorKeys = [ 'mix_case', 'upper_case', 'lower_case', 'numeric', 'special_chars', 'exclude_special_chars', 'length', 'username', 'history', 'strength' ];

	/**
	 * Appends an error message as plain text followed by a line break.
	 * The text is read from the page, so it is never parsed as HTML.
	 *
	 * @param {jQuery} $container - Element that shows the errors.
	 * @param {string} text       - Error message.
	 */
	const mlsAppendErrorText = ( $container, text ) => {
		$container.append( document.createTextNode( text ) ).append( jQuery( '<br>' ) );
	};

	/**
	 * The plugin's own password hints, parsed once into an inert document, so nothing in them runs or loads.
	 * Hint text is read from here, never from the page, which a post author can write to.
	 */
	const mlsPolicyDocument = new DOMParser().parseFromString(
		( window.PPM_Custom_Form && 'string' === typeof PPM_Custom_Form.policy ) ? PPM_Custom_Form.policy : '',
		'text/html'
	);

	/**
	 * Returns the hint text of a password rule from the plugin's own hints.
	 *
	 * @param {string} errorKey - Password rule key, from mlsAllowedErrorKeys.
	 *
	 * @return {string} Hint text, or an empty string when the rule has no hint.
	 */
	const mlsHintText = ( errorKey ) => {
		const hint = mlsPolicyDocument.querySelector( '.pass-strength-result .' + errorKey );

		return hint ? hint.textContent.trim() : '';
	};

	// Memebrpress reg.
	if ( jQuery( '.mls_pw_errors' ).length ) {
		setTimeout( () => {
			const $errors     = jQuery( '.mls_pw_errors' );
			const errorString = $errors.attr( 'data-error-keys' ) || '';

			$errors.html( '' );

			errorString.split( ',' ).forEach( ( value ) => {
				const errorKey = value.trim();

				if ( ! mlsAllowedErrorKeys.includes( errorKey ) ) {
					return;
				}

				mlsAppendErrorText( $errors, mlsHintText( errorKey ) );
			} );
		}, 50 );
	}

	if ( jQuery( '.mp-hide-pw' ).length ) {
		jQuery( '.mp-hide-pw' ).css({'height': 'auto'});
	}

	if ( jQuery( '#bbp-user-body .pw-weak' ).length ) {
		jQuery( '#bbp-user-body .pw-weak' ).remove();
	}

	// PMP.
	if ( jQuery( '.pmpro-login .pmpro_error' ).length ) {
		setTimeout(() => {
			if ( window.location.href.indexOf( 'error=password_reset_empty&') > -1) {
				var isIt = window.location.href.split("error=password_reset_empty&");
				var isItReally = isIt[1].split('&')[0];
				const $errors = jQuery( '.pmpro-login .pmpro_error' );

				$errors.html( '' );

				isItReally.split( ',' ).forEach( ( value ) => {
					const errorKey = value.trim();

					if ( ! mlsAllowedErrorKeys.includes( errorKey ) ) {
						return;
					}

					mlsAppendErrorText( $errors, mlsHintText( errorKey ) );
				} );
			}
		}, 50);
	}	

	if ( jQuery( '.profilepress-myaccount-change-password' ).length ) {
		setTimeout(() => {
			if ( window.location.href.indexOf( 'error=mls_error&') > -1 ) {
				var isIt = window.location.href.split("error=mls_error&");
				var isItReally = isIt[1].split('&')[0];
				jQuery( '.profilepress-myaccount-change-password' ).prepend( '<div class="profilepress-myaccount-alert pp-alert-danger" role="alert"></div>' );

				const $errors = jQuery( '.profilepress-myaccount-alert' );

				isItReally.split( ',' ).forEach( ( value ) => {
					const errorKey = value.trim();

					if ( ! mlsAllowedErrorKeys.includes( errorKey ) ) {
						return;
					}

					mlsAppendErrorText( $errors, mlsHintText( errorKey ) );
				} );
			}
		}, 50);
	}

	/**
	 * Apply the policy to the shortcode / filter form and to the custom forms array.
	 * Selectors are only looked up with mls_find(), so they are never parsed as HTML.
	 */
	const setupBaseCustomForm = () => {
		const $element = mls_find( PPM_Custom_Form.element );

		// Only act when the form is on this page.
		if ( $element.length ) {
			wp.passwordStrength.loadZxcvbn();

			jQuery( PPM_Custom_Form.policy ).insertAfter( $element );
			$element.val( '' ).on( inputEvent + ' pwupdate', function ( e ) {
				check_pass_strength( PPM_Custom_Form );
			} );
			mls_recheck_when_zxcvbn_loads( $element );
			jQuery( '.pass-strength-result' ).show();

			// Hide any elements by the classes/IDs supplied.
			if ( PPM_Custom_Form.elements_to_hide.length > 0 ) {
				mls_find( PPM_Custom_Form.elements_to_hide ).css( 'display', 'none' );
			}
		}

		const basePpmForm = PPM_Custom_Form;

		if ( PPM_Custom_Form.custom_forms_arr.length > 0 ) {
			jQuery.each( PPM_Custom_Form.custom_forms_arr, function ( e, customForm ) {
				setup_custom_forms_arr( customForm, basePpmForm );
			} );
		}
	};

	jQuery( window ).on( 'load', setupBaseCustomForm );

	jQuery( document ).ajaxStop( setupBaseCustomForm );
} )( jQuery );

/**
 * Find elements by a CSS selector from the plugin config.
 * Never passes the value to jQuery( string ), which would parse a string starting with "<" as HTML.
 *
 * @param {string} selector CSS selector.
 * @return {jQuery} Matched elements, or an empty jQuery object for an empty or invalid selector.
 */
function mls_find( selector ) {
	if ( 'string' !== typeof selector || '' === selector.trim() ) {
		return jQuery();
	}

	try {
		return jQuery( document ).find( selector );
	} catch ( error ) {
		return jQuery();
	}
}

/**
 * Checks a password field again once zxcvbn has loaded, when it already has a value, so the hints and the
 * submit button don't keep the state from before the strength could be measured.
 *
 * @param {jQuery} $field - Password field bound to check_pass_strength().
 */
function mls_recheck_when_zxcvbn_loads( $field ) {
	if ( 'undefined' !== typeof window.zxcvbn ) {
		return;
	}

	document.addEventListener( 'mls-zxcvbn-loaded', () => {
		$field.filter( ( index, field ) => '' !== field.value ).trigger( 'pwupdate' );
	}, { once: true } );
}

function setup_custom_forms_arr( customForm, PPM_Custom_Form ) {

	if ( jQuery( 'div.pass-strength-result' ).length ) {
		// We are there - bounce.
		return;
	}

	// Only act when this form's password field is on the page, so pages without the form are left as they are.
	if ( ! mls_find( customForm.form_selector + ' ' + customForm.pw_field_selector ).length ) {
		return;
	}

	wp.passwordStrength.loadZxcvbn();

	var policy = PPM_Custom_Form.policy;
	var PPM_Custom_Form = customForm;
	PPM_Custom_Form.element = customForm.form_selector + ' ' + customForm.pw_field_selector;
	PPM_Custom_Form.button_class = customForm.form_selector  + ' ' + customForm.form_submit_selector;
	var elementsToHide = customForm.form_selector + ' ' + customForm.elements_to_hide;

	if ( 'oninput' in document.createElement( 'input' ) ) {
		inputEvent = 'input';
	} else {
		inputEvent = 'keyup';
	}

	if ( mls_find( PPM_Custom_Form.element ).hasClass( 'pmpro_form_input-password' ) ) {
		jQuery( policy ).insertAfter( mls_find( PPM_Custom_Form.element ).parent().parent() );
	} else {
		if( customForm.hasOwnProperty( 'after_element' ) ) {
			jQuery( policy ).insertAfter( mls_find( customForm.after_element ) );
		} else {
			if ( mls_find( PPM_Custom_Form.element ).length ) {
				jQuery( policy ).insertAfter( mls_find( PPM_Custom_Form.element ) );
			}
		}
		if( customForm.hasOwnProperty( 'elements_to_enable' ) ) {
			jQuery( document ).ready( function() {
				mls_find( customForm.elements_to_enable ).prop("disabled", false);
			});
		}

		if ( customForm.hasOwnProperty( 'keyup_events_to_remove' ) ) {
			jQuery('body').off('keyup', customForm.keyup_events_to_remove );
		}

		if ( customForm.hasOwnProperty( 'type_custom_form' ) ) {
			if ( 'learndash' === customForm.type_custom_form ) {
				jQuery( document.body )
				.on(
					'keyup change',
					mls_find( customForm.pw_field_selector ),
					function () { mls_find( customForm.elements_to_enable ).prop("disabled", false); }
				);
			}
			if ( 'buddypress-register' === customForm.type_custom_form ) {
				jQuery( document.body )
				.on(
					'keyup change',
					mls_find( customForm.pw_field_selector ),
					function () {
						mls_find( customForm.elements_to_enable ).prop("disabled", false);
						mls_find( customForm.elements_to_hide ).prop("disabled", true);
						mls_find( customForm.elements_to_hide ).css( 'display', 'none' );
					}
				);
			}
			if ( 'buddypress-update-form' === customForm.type_custom_form ) {
				jQuery( document.body )
				.on(
					'keyup change',
					mls_find( customForm.pw_field_selector ),
					function () {
						mls_find( customForm.elements_to_enable ).prop("disabled", false);
						mls_find( customForm.elements_to_hide ).prop("disabled", true);
						mls_find( elementsToHide ).css( 'display', 'none' );
					 }
				);
			}
			if ( 'wc-reset-form' === customForm.type_custom_form ) {
				jQuery( document.body )
				.on(
					'keyup change',
					mls_find( customForm.pw_field_selector ),
					function () { mls_find( customForm.elements_to_enable ).prop("disabled", false); }
				);
			}
		}
	}

	mls_find( PPM_Custom_Form.element ).val( '' ).on( inputEvent + ' pwupdate', function (e) {
		if ( customForm.hasOwnProperty( 'type_custom_form' ) ) {
			if ( 'learndash' === customForm.type_custom_form ) {
				e.stopPropagation();
				e.stopImmediatePropagation();
			}
		}
		check_pass_strength( PPM_Custom_Form, true );
	} );
	mls_recheck_when_zxcvbn_loads( mls_find( PPM_Custom_Form.element ) );

	jQuery( '.pass-strength-result' ).show();

	if ( elementsToHide !== '' ) {
		mls_find( elementsToHide ).css( 'display', 'none' );
		// Backup, as some forms may re-add hints etc via JS. Set as text so the value can't add HTML.
		const hideCss = elementsToHide + ' { display: none !important; visibility: hidden !important; }';
		jQuery( '<style type="text/css"></style>' ).text( hideCss ).appendTo( 'head' );
	}
}

function check_pass_strength( form, is_known_single = false ) {
	// Empty vars we will fill later.
	var strength;
	var pass1;

	if ( typeof form.form_selector !== 'undefined' && form.form_selector.length ) {
		var selectPrefix = form.form_selector + ' ';
	} else {
		var selectPrefix = '';
	}

	mls_find( selectPrefix + '.pass-strength-result' ).removeClass( 'short bad good strong' );

	// Try to separate the list of items.
	var possibleInputsToCheck = form.element.split(',');

	if ( ! is_known_single ) {
		possibleInputsToCheck = jQuery.map(possibleInputsToCheck, function(){
			return possibleInputsToCheck.toString().replace(/ /g, '');
		});
	}
	// Not possible to split, so treat as if only 1 class/id is provided.
	if ( ! possibleInputsToCheck ) {
		// pass1 is a single class/id.
		pass1 = mls_find( form.element ).val();
	} else {
		// pass1 is an array of classes/ids to check.
		jQuery.each( possibleInputsToCheck, function( index, input ) {
			// If we have something, lets pass it to pass1.
			pass1 = mls_find( input ).val();
		});
	}

	// By this point, we should have a value (password) to check.
	if ( !pass1 ) {			
		mls_find( selectPrefix + '.pass-strength-result' ).html( form.policy );
		mls_find( selectPrefix + "input[type*='submit'], " + selectPrefix + "button" ).prop( "disabled", false ).removeClass( 'button-disabled' );
		return;
	}

	strength = wp.passwordStrength.policyCheck( pass1, wp.passwordStrength.userInputDisallowedList(), pass1 );

	// Rule keys that failed. The strength entry holds the zxcvbn score, not a key, so it is checked on its own.
	const failedRules = [];

	jQuery.each( wp.passwordStrength.policyFails, ( namespace, value ) => {
		if ( 'strength' === namespace ) {
			// policyCheck() maps scores 2 and 3 to 4, so 0 and 1 are the weak ones.
			if ( 0 === value || 1 === value ) {
				failedRules.push( 'strength' );
			}

			return;
		}

		failedRules.push( value );
	} );

	// All hints pass, then the failed ones are marked.
	mls_find( selectPrefix + '.pass-strength-result li' ).css( 'color', '#21760c' );

	failedRules.forEach( ( rule ) => {
		mls_find( selectPrefix + '.pass-strength-result li.' + rule ).css( 'color', '#F00' );
	} );

	if ( 0 === failedRules.length ) {
		mls_find( selectPrefix + "input[type*='submit'], " + selectPrefix + "button" ).not( '.mp-hide-pw' ).not( '.gform_show_password' ).prop( "disabled", false ).removeClass( 'button-disabled' );
		if ( 'learndash' === form.type_custom_form ) {
			mls_find( selectPrefix +  "#wp-submit-register").css({'pointer-events': 'auto', 'cursor': 'auto'});
			mls_find( selectPrefix +  "#wp-submit-register").prop( "disabled", false )
		}
		mls_find( selectPrefix + form.button_class ).prop( "disabled", false ).removeClass( 'button-disabled' );
	} else {
		mls_find( selectPrefix + "input[type*='submit'], " + selectPrefix + "button" ).not( '.mp-hide-pw' ).not( '.gform_show_password' ).prop( "disabled", true ).addClass( 'button-disabled' );
		if ( 'learndash' === form.type_custom_form ) {
			mls_find( selectPrefix +  "#wp-submit-register").css({'pointer-events': 'none', 'cursor': 'not-allowed'});
		}
		mls_find( selectPrefix + form.button_class ).prop( "disabled", true ).addClass( 'button-disabled' );
	}
}

function get_ppm_custom_form_base() {
	return PPM_Custom_Form;
}

// Memberpress reg fix.
jQuery( document ).on( 'click', '.button.mp-hide-pw', function ( event ) {
	jQuery( '#mepr_user_password1' ).attr( 'type', jQuery( '.pass-strength-result' ).attr( 'type' ) );
} );

// EDD reg fix.
if ( jQuery( '.edd-blocks__checkout-register' ).length ) {
	jQuery( document ).on( 'click', '.edd-blocks__checkout-register', function ( event ) {
		setTimeout(() => {
			if ( PPM_Custom_Form.custom_forms_arr.length > 0 ) {
				var basePpmForm = PPM_Custom_Form;
				jQuery.each( PPM_Custom_Form.custom_forms_arr, function (e, customForm ) {
					setup_custom_forms_arr( customForm, basePpmForm );
				});
			}
		}, 500);
	});
}