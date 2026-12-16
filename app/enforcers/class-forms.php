<?php
/**
 * Handle user inputs.
 *
 * @package MelapressLoginSecurity
 * @since 2.0.0
 */

declare(strict_types=1);

namespace MLS;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use MLS\Helpers\OptionsHelper;

if ( ! class_exists( '\MLS\Forms' ) ) {
	/**
	 * Modify Forms where Reset Password UI appears
	 *
	 * @since 2.0.0
	 */
	class Forms {

		/**
		 * Plugins options.
		 *
		 * @var array Plugin Options
		 *
		 * @since 2.0.0
		 */
		private $options;

		/**
		 * User Options
		 *
		 * @var object $role_options Role specific settings.
		 *
		 * @since 2.0.0
		 */
		private static $role_options;

		/**
		 * Custom form selectors already passed to the page in this request.
		 *
		 * The custom form can be enabled twice on one page: by the shortcode and by
		 * wp_enqueue_scripts (when a third-party form integration is active). Keeping
		 * the values here stops the later call from clearing the shortcode selectors.
		 *
		 * @var array $custom_form_config Selectors keyed by element, button_class and elements_to_hide.
		 *
		 * @since 2.4.4
		 */
		private static $custom_form_config = array();

		/**
		 * Instantiate
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function __construct() {
			$mls           = melapress_login_security();
			$this->options = $mls->options;
		}

		/**
		 * Hook into WP to modify forms
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function hook() {
			// Check if the filter is being hit.
			$scripts_required     = apply_filters_deprecated( 'ppm_enable_custom_form', array( array() ), '1.4.0', 'mls_enable_custom_form' );
			$scripts_required     = apply_filters( 'mls_enable_custom_form', $scripts_required );
			$arr_scripts_required = apply_filters_deprecated( 'ppm_enable_custom_forms_array', array( array() ), '1.4.0', 'mls_enable_custom_form' );
			$arr_scripts_required = apply_filters( 'mls_enable_custom_forms_array', $arr_scripts_required );

			// If so, fire up function.
			if ( ! empty( $scripts_required ) || ! empty( $arr_scripts_required ) ) {
				add_action( 'wp_enqueue_scripts', array( $this, 'enable_custom_form' ) );
			}

			// During a password reset, use the user being reset, the same as the request policy.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only policy lookup; the value is validated in the helper.
			$userid = OptionsHelper::get_policy_user_id( OptionsHelper::target_user_id_from_request( $_GET, \get_current_user_id() ) );

			if ( 0 === $userid ) {
				return;
			}

			$user = \get_user_by( 'ID', $userid );

			if ( ! is_a( $user, '\WP_User' ) ) {
				return;
			}

			$roles = $user->roles;

			$roles = (array) \MLS\Helpers\OptionsHelper::prioritise_roles( $roles );
			$roles = reset( $roles );

			$options = \MLS\Helpers\OptionsHelper::get_plugin_option( MLS_PREFIX . '_' . $roles . '_options', MLS_Options::get_default_options() );

			if ( null === $options || ! OptionsHelper::get_plugin_is_enabled() ) {
				return;
			}

			if ( \MLS\Helpers\OptionsHelper::string_to_bool( $options['master_switch'] ) ) {
				// Get current user setting.
				$options = \wp_parse_args( MLS_Options::get_default_options() );
			}

			self::$role_options = $options;

			$is_feature_active = isset( $options['activate_password_policies'] ) && \MLS\Helpers\OptionsHelper::string_to_bool( $options['activate_password_policies'] ) ? true : false;

			// user-new.php hooks must be registered based on the master policy, not the
			// current user's role, because the new user may have a different role.
			$master_options              = MLS_Options::get_default_options();
			$is_feature_active_for_new   = isset( $master_options['activate_password_policies'] ) && \MLS\Helpers\OptionsHelper::string_to_bool( $master_options['activate_password_policies'] );
			if ( $is_feature_active_for_new ) {
				add_action( 'load-user-new.php', array( $this, 'user_new' ) );
				add_action( 'admin_print_styles-user-new.php', array( $this, 'localise' ) );
				add_action( 'admin_print_styles-user-new.php', array( $this, 'add_admin_css' ) );
			}

			if ( ! $is_feature_active ) {

				$is_feature_active_security_prompt = isset( $options['enable_security_questions'] ) && \MLS\Helpers\OptionsHelper::string_to_bool( $options['enable_security_questions'] ) ? true : false;

				if ( $is_feature_active_security_prompt ) {
					$this->modify_user_scripts( $userid );
					$this->add_admin_css( $userid );
				}
				return;
			}

			// deregister default scripts and register custom
			// user-edit screen.
			$mls = melapress_login_security();
			if ( isset( $mls->options->mls_setting->enable_wp_profile_form ) && \MLS\Helpers\OptionsHelper::string_to_bool( $mls->options->mls_setting->enable_wp_profile_form ) ) {
				add_action( 'load-user-edit.php', array( $this, 'user_edit' ) );
				// profile screen.
				add_action( 'load-profile.php', array( $this, 'load_profile' ) );
			}

			// user-new hooks already registered above via master policy check.
			if ( ! $is_feature_active_for_new ) {
				add_action( 'load-user-new.php', array( $this, 'user_new' ) );
				add_action( 'admin_print_styles-user-new.php', array( $this, 'localise' ) );
				add_action( 'admin_print_styles-user-new.php', array( $this, 'add_admin_css' ) );
			}

			// localise js objects.
			add_action( 'admin_print_styles-user-edit.php', array( $this, 'localise' ) );
			add_action( 'admin_print_styles-profile.php', array( $this, 'localise' ) );
			add_action( 'validate_password_reset', array( $this, 'localise' ), 10, 2 );

			// Add styles for the various forms.
			add_action( 'admin_print_styles-user-edit.php', array( $this, 'add_admin_css' ) );
			add_action( 'admin_print_styles-profile.php', array( $this, 'add_admin_css' ) );
			add_action( 'validate_password_reset', array( $this, 'add_frontend_css' ) );

			if ( isset( $mls->options->mls_setting->enable_wp_reset_form ) && \MLS\Helpers\OptionsHelper::string_to_bool( $mls->options->mls_setting->enable_wp_reset_form ) ) {
				// reset password form.
				add_action( 'validate_password_reset', array( $this, 'reset_pass' ), 10, 2 );
				add_action( 'resetpass_form', array( $this, 'add_hint_to_reset_form' ) );
			}

			// Remove WC password strength meter.
			add_action( 'wp_print_scripts', array( $this, 'remove_wc_password_strength' ), 10 );
		}

		/**
		 * Enable policy for custom form
		 *
		 * @param array $shortcode_attributes - Possible attributes.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 * @since 2.5.0 - zxcvbn is loaded by the script once a form is found, not on every page.
		 */
		public function enable_custom_form( $shortcode_attributes = array() ) {
			$custom_form = array();

			// apply policy for custom forms.
			$custom_form = apply_filters(
				'mls_enable_custom_form',
				array(
					'element'          => '',
					'button_class'     => '',
					'elements_to_hide' => '',
				)
			);

			$is_shortcode = is_array( $shortcode_attributes ) && ! empty( $shortcode_attributes );

			// Override if shortcode present. Shortcode values come from post authors, so allow only CSS selectors.
			if ( $is_shortcode ) {
				$custom_form['element']          = self::sanitize_css_selector( $shortcode_attributes['element'] ?? '' );
				$custom_form['button_class']     = self::sanitize_css_selector( $shortcode_attributes['button_class'] ?? '' );
				$custom_form['elements_to_hide'] = self::sanitize_css_selector( $shortcode_attributes['elements_to_hide'] ?? '' );
			}

			/**
			 * Keep selectors from an earlier call in this request. Each call localizes
			 * PPM_Custom_Form again and the last one wins in JS, so a call without
			 * shortcode attributes (e.g. from wp_enqueue_scripts) must not clear the
			 * shortcode selectors. A shortcode always sets all three values itself, so
			 * it never inherits selectors from another form.
			 */
			foreach ( array( 'element', 'button_class', 'elements_to_hide' ) as $key ) {
				if ( ! $is_shortcode && empty( $custom_form[ $key ] ) && ! empty( self::$custom_form_config[ $key ] ) ) {
					$custom_form[ $key ] = self::$custom_form_config[ $key ];
				}
			}

			self::$custom_form_config = array(
				'element'          => $custom_form['element'] ?? '',
				'button_class'     => $custom_form['button_class'] ?? '',
				'elements_to_hide' => $custom_form['elements_to_hide'] ?? '',
			);

			$custom_form_arr = apply_filters( 'mls_enable_custom_forms_array', array() );

			if ( ! empty( $custom_form['element'] ) || ! empty( $custom_form_arr ) ) {

				$current_user = wp_get_current_user();

				if ( ! is_a( $current_user, '\WP_User' ) ) {
					return;
				}

				$roles = $current_user->roles;

				$roles = (array) \MLS\Helpers\OptionsHelper::prioritise_roles( $roles );
				$roles = reset( $roles );

				$options = \MLS\Helpers\OptionsHelper::get_plugin_option( MLS_PREFIX . '_' . $roles . '_options', MLS_Options::get_default_options() );

				if ( \MLS\Helpers\OptionsHelper::string_to_bool( $options['master_switch'] ) ) {
					// Get current user setting.
					$options = \wp_parse_args( MLS_Options::get_default_options() );
				}

				self::$role_options = $options;

				wp_deregister_script( 'password-strength-meter' );

				/**
				 * With an integration on, this runs on every front-end page. zxcvbn is not a dependency, so it isn't
				 * loaded on every page: the script adds core's zxcvbn file itself once a form is found.
				 */
				wp_register_script( 'password-strength-meter', MLS_PLUGIN_URL . 'assets/js/password-strength-meter.js', array( 'jquery' ), MLS_VERSION, 1 );

				wp_localize_script( 'password-strength-meter', 'mlsZxcvbnSettings', array( 'src' => self::get_zxcvbn_src() ) );
				wp_localize_script( 'password-strength-meter', 'pws_l10n', \MLS\MLS_Messages::$pws_l10n );
				wp_localize_script( 'password-strength-meter', 'ppmPolicyRules', \MLS\MLS_Regex::get_rules() );
				wp_localize_script( 'password-strength-meter', 'ppmUserDetails', array( 'current_user_login' => $current_user->user_login ) );

				wp_enqueue_script( 'ppm-user-profile', MLS_PLUGIN_URL . 'assets/js/custom-form.js', array( 'jquery', 'password-strength-meter', 'wp-util' ), MLS_VERSION, 1 );

				wp_localize_script( 'ppm-user-profile', 'user_profile_l10n', \MLS\MLS_Messages::$user_profile_l10n );
				wp_localize_script( 'ppm-user-profile', 'pwsL10n', \MLS\MLS_Messages::$user_profile_l10n );
				wp_localize_script( 'ppm-user-profile', 'myacPwsL10n', array( 'disable_enforcement' => false ) );
				wp_localize_script( 'user-profile', 'pwsL10n', \MLS\MLS_Messages::$user_profile_l10n );

				// Variables to check shortly.
				$element_to_apply_form_js_to      = $custom_form['element'];
				$button_class_to_apply_form_js_to = isset( $custom_form['button_class'] ) ? $custom_form['button_class'] : '';
				$elements_to_hide                 = isset( $custom_form['elements_to_hide'] ) ? $custom_form['elements_to_hide'] : '';

				wp_localize_script(
					'ppm-user-profile',
					'PPM_Custom_Form',
					array(
						'policy'           => $this->password_hint(),
						'element'          => $element_to_apply_form_js_to,
						'button_class'     => $button_class_to_apply_form_js_to,
						'elements_to_hide' => $elements_to_hide,
						'custom_forms_arr' => $custom_form_arr,
					)
				);

				wp_localize_script( 'ppm-user-profile', 'ppmErrors', \MLS\MLS_Messages::$error_strings );
				wp_localize_script( 'ppm-user-profile', 'ppmJSErrors', \MLS\MLS_Messages::$js_error_strings );
				wp_localize_script( 'ppm-user-profile', 'ppmPolicyRules', \MLS\MLS_Regex::get_rules() );

				add_filter( 'password_hint', array( $this, 'password_hint' ) );

				$this->add_frontend_css();
			}
		}

		/**
		 * Returns the URL of core's zxcvbn file, as core's zxcvbn-async loader uses it.
		 *
		 * Read from the settings core localizes on the zxcvbn-async script, so a site that changed them is
		 * followed. Falls back to the file in wp-includes, where core keeps it by default.
		 *
		 * @return string $src - URL of zxcvbn.min.js.
		 *
		 * @since 2.5.0
		 */
		private static function get_zxcvbn_src(): string {
			$data = \wp_scripts()->get_data( 'zxcvbn-async', 'data' );

			if ( is_string( $data ) && 1 === preg_match( '/_zxcvbnSettings\s*=\s*(\{.*?\})\s*;/s', $data, $matches ) ) {
				$settings = json_decode( $matches[1], true );

				if ( is_array( $settings ) && ! empty( $settings['src'] ) && is_string( $settings['src'] ) ) {
					return \esc_url_raw( $settings['src'] );
				}
			}

			return \includes_url( '/js/zxcvbn.min.js' );
		}

		/**
		 * Return the value only if it contains CSS selector characters, otherwise an empty string.
		 *
		 * @param mixed $value - Selector value to check.
		 *
		 * @return string $selector - Sanitized selector or empty string.
		 *
		 * @since 2.4.4
		 */
		public static function sanitize_css_selector( $value ): string {
			if ( ! is_string( $value ) ) {
				return '';
			}

			// A selector never contains HTML, so reject the whole value instead of stripping tags.
			if ( false !== strpos( $value, '<' ) ) {
				return '';
			}

			$selector = trim( \sanitize_text_field( $value ) );

			if ( '' === $selector ) {
				return '';
			}

			/**
			 * Security: allowlist of CSS selector characters (XSS).
			 * Shortcode values come from post authors (Contributor+) and are used by custom-form.js as jQuery selectors.
			 * Allowed: word chars (Unicode via the u flag), whitespace, # . - [ ] = " ' : , > * + ~ ( ) ^ $ | and \ for escapes.
			 * Never allow < (HTML), { } ; (CSS rules) or / here; a value that fails returns '' and the policy script is not loaded.
			 */
			if ( 1 !== preg_match( '/^[\w\s#.\-\[\]="\':,>*+~()^$|\\\\]+$/u', $selector ) ) {
				return '';
			}

			return $selector;
		}

		/**
		 * Check if on user edit screen.
		 *
		 * @global type $user_id
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function user_edit() {
			global $user_id;

			// we don't want to overwrite the global if WP doesn't want to set it yet.
			$userid = $user_id;

			$userid = isset( $_GET['user_id'] ) ? sanitize_text_field( wp_unslash( $_GET['user_id'] ) ) : $userid;

			$this->modify_user_scripts( $userid );
		}

		/**
		 * Check if on user profile screen.
		 *
		 * @global type $user_id
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function load_profile() {
			global $user_id;

			// we don't want to overwrite the global if WP doesn't want to set it yet.
			$userid = $user_id;

			$userid = empty( $userid ) ? get_current_user_id() : false;

			$this->modify_user_scripts( $userid );
		}

		/**
		 * Handles new user screen.
		 *
		 * @global type $user_id
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function user_new() {
			$this->modify_user_scripts( false );
		}

		/**
		 * Reset user password.
		 *
		 * @param type    $errors - Current errors.
		 * @param WP_User $user - Current User.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function reset_pass( $errors, $user ) {
			global $user_id;

			// we don't want to overwrite the global if WP doesn't want to set it yet.
			$userid = $user_id;

			if ( empty( $userid ) && ! empty( $user ) ) {
				$userid = $user->ID;
			}

			$this->modify_user_scripts( $userid );
		}

		/**
		 * Handles loading custom scripts/hints where needed.
		 *
		 * @param int $user_id - Current user ID.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		private function modify_user_scripts( $user_id ) {
			if ( \MLS_Core::is_user_exempted( $user_id ) ) {
				return;
			}

			if ( 0 === $user_id && 'load-user-new.php' !== \current_action() ) {
				return;
			}

			$user = \get_user_by( 'ID', $user_id );

			if ( ! is_a( $user, '\WP_User' ) ) {
				$action = \current_action();
				if ( 'admin_print_styles-user-new.php' === $action || 'load-user-new.php' === $action ) {
					$roles = array();
				} else {
					return;
				}
			} else {
				$roles = $user->roles;
			}

			$roles = (array) \MLS\Helpers\OptionsHelper::prioritise_roles( $roles );
			$roles = reset( $roles );

			$options = \MLS\Helpers\OptionsHelper::get_plugin_option( MLS_PREFIX . '_' . $roles . '_options', MLS_Options::get_default_options() );

			if ( \MLS\Helpers\OptionsHelper::string_to_bool( $options['master_switch'] ) ) {
				// Get current user setting.
				$options = \wp_parse_args( MLS_Options::get_default_options() );
			}

			$is_feature_active = ( isset( $options['activate_password_policies'] ) && \MLS\Helpers\OptionsHelper::string_to_bool( $options['activate_password_policies'] ) ) || ( isset( $options['enable_device_policies'] ) && \MLS\Helpers\OptionsHelper::string_to_bool( $options['enable_device_policies'] ) ) || ( isset( $options['enable_security_questions'] ) && \MLS\Helpers\OptionsHelper::string_to_bool( $options['enable_security_questions'] ) ) ? true : false;

			if ( ! $is_feature_active ) {
				return;
			}

			$suffix = '';
			$mls    = melapress_login_security();

			$current_user = wp_get_current_user();

			wp_deregister_script( 'user-profile' );
			wp_deregister_script( 'password-strength-meter' );

			wp_register_script( 'password-strength-meter', MLS_PLUGIN_URL . "assets/js/password-strength-meter$suffix.js", array( 'jquery', 'zxcvbn-async' ), MLS_VERSION, 1 );

			wp_localize_script( 'password-strength-meter', 'pws_l10n', \MLS\MLS_Messages::$pws_l10n );
		wp_localize_script( 'password-strength-meter', 'ppmPolicyRules', \MLS\MLS_Regex::get_rules() );
		wp_localize_script( 'password-strength-meter', 'ppmUserDetails', array( 'current_user_login' => $current_user->user_login ) );

			wp_register_script( 'user-profile', MLS_PLUGIN_URL . "assets/js/user-profile$suffix.js", array( 'jquery', 'password-strength-meter', 'wp-util' ), MLS_VERSION, 1 );

			wp_localize_script( 'user-profile', 'user_profile_l10n', \MLS\MLS_Messages::$user_profile_l10n );

			wp_localize_script( 'user-profile', 'ppmErrors', \MLS\MLS_Messages::$error_strings );
			wp_localize_script( 'user-profile', 'ppmJSErrors', \MLS\MLS_Messages::$js_error_strings );
			wp_localize_script(
				'user-profile',
				'ppmSettings',
				array(
					'stop_pw_generate' => isset( $mls->options->mls_setting->stop_pw_generate ) && \MLS\Helpers\OptionsHelper::string_to_bool( $mls->options->mls_setting->stop_pw_generate ) ? true : false,
				)
			);
		}

		/**
		 * Localize scripts.
		 *
		 * @param WP_Error $errors - Current errors.
		 * @param WP_User  $user - Current user.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function localise( $errors = false, $user = false ) {

			global $user_id;

			if ( empty( $user_id ) && ! empty( $user ) ) {
				$user_id = $user->ID;
			}

			if ( \MLS_Core::is_user_exempted( $user_id ) ) {
				return;
			}

			if ( 0 === $user_id && 'admin_print_styles-user-new.php' !== \current_action() ) {
				return;
			}

			if ( false === $user ) {
				$user = \get_user_by( 'ID', $user_id );
			}

			if ( ! is_a( $user, '\WP_User' ) ) {
				$action = \current_action();
				if ( 'admin_print_styles-user-new.php' === $action || 'load-user-new.php' === $action ) {
					$roles = array();
				} else {
					return;
				}
			} else {
				$roles = $user->roles;
			}

			$roles = (array) \MLS\Helpers\OptionsHelper::prioritise_roles( $roles );
			$roles = reset( $roles );

			$options = \MLS\Helpers\OptionsHelper::get_plugin_option( MLS_PREFIX . '_' . $roles . '_options', MLS_Options::get_default_options() );

			if ( \MLS\Helpers\OptionsHelper::string_to_bool( $options['master_switch'] ) ) {
				// Get current user setting.
				$options = \wp_parse_args( MLS_Options::get_default_options() );
			}

			$is_feature_active = isset( $options['activate_password_policies'] ) && \MLS\Helpers\OptionsHelper::string_to_bool( $options['activate_password_policies'] ) ? true : false;
			if ( ! $is_feature_active ) {
				return;
			}

			/*
			 * If we are on the page after password is reset then bail early.
			 * This prevents 'headers already sent' messages caused by output
			 * of scripts and styles into places where a cookie is being set.
			 */
			if ( ( isset( $_REQUEST['action'] ) && 'resetpass' === sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) ) || ( isset( $_REQUEST['wc_reset_password'] ) && sanitize_text_field( wp_unslash( $_REQUEST['wc_reset_password'] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return;
			}

			add_filter( 'password_hint', array( $this, 'password_hint' ) );

			wp_localize_script( 'user-profile', 'user_profile_l10n', \MLS\MLS_Messages::$user_profile_l10n );
			wp_localize_script( 'user-profile', 'ppmErrors', \MLS\MLS_Messages::$error_strings );
			wp_localize_script( 'user-profile', 'ppmJSErrors', \MLS\MLS_Messages::$js_error_strings );
		}

		/**
		 * Prints CSS into the page for the frontend/reset password form.
		 *
		 * @method add_frontend_css
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function add_frontend_css() {
			/*
			 * If we are on the page after password is reset then bail early.
			 * This prevents 'headers already sent' messages caused by output
			 * of scripts and styles into places where a cookie is being set.
			 */
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WP doesn't use a nonce for login/reset form.
			if ( ( isset( $_REQUEST['action'] ) && 'resetpass' === sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) ) || ( isset( $_REQUEST['wc_reset_password'] ) && sanitize_text_field( wp_unslash( $_REQUEST['wc_reset_password'] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return;
			}
			$deps = ( is_admin() ) ? array( 'login' ) : array();
			// phpcs:enable
			wp_enqueue_style( 'ppmwp-form-css', MLS_PLUGIN_URL . 'assets/css/styling.css', $deps, MLS_VERSION );
		}

		/**
		 * Prints CSS into the page for the backend new/edit user password form.
		 *
		 * @method add_admin_css
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function add_admin_css() {
			wp_enqueue_style( 'ppmwp-admin-css', MLS_PLUGIN_URL . 'admin/assets/css/backend-styling.css', array(), MLS_VERSION );
		}

		/**
		 * Filter password hint
		 *
		 * @return string - Hint markup
		 *
		 * @since 2.0.0
		 */
		public function password_hint() {
			ob_start();
			?>
			<div class="pass-strength-result">
			<strong><?php esc_html_e( 'Hints for a strong password', 'melapress-login-security' ); ?>:</strong>
				<ul>
					<?php
					$hint_errors = \MLS\MLS_Messages::$error_strings;
					unset( $hint_errors['history'] );

					$is_needed                   = isset( self::$role_options['rules']['exclude_special_chars'] ) && \MLS\Helpers\OptionsHelper::string_to_bool( self::$role_options['rules']['exclude_special_chars'] );
					$do_we_have_chars_to_exclude = isset( self::$role_options['excluded_special_chars'] ) && ! empty( self::$role_options['excluded_special_chars'] );

					/**
					 * Edge case when all special characters are excluded in the excluded characters
					 * can return false positive when new password is set
					 */
					if ( ! \MLS\Helpers\OptionsHelper::string_to_bool( self::$role_options['rules']['special_chars'] ) && isset( $hint_errors['special_chars'] ) ) {
						unset( $hint_errors['special_chars'] );
					}

					if ( ! $is_needed || ! $do_we_have_chars_to_exclude ) {
						// doesn't have any characters excluded.
						unset( $hint_errors['exclude_special_chars'] );
					}

					foreach ( array_filter( $hint_errors ) as $key => $error ) {
						?>
						<li class="<?php echo esc_attr( $key ); ?>"><?php echo wp_kses_post( $error ); ?></li>
						<?php
					}
					?>
				</ul>
			</div>
			<?php
				return ob_get_clean();
		}

		/**
		 * Add password hints to reset password form.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function add_hint_to_reset_form() {
			if ( isset( $_GET['action'] ) && 'resetpass' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended 
				echo wp_kses_post( $this->password_hint() );
				echo '<style>.indicator-hint { display: none; } #pass1-text { margin-bottom: 0; }</style><br>';
			}
		}

		/**
		 * Remove WCs built in PW meter to avoid conflicts -
		 * see https://github.com/WPWhiteSecurity/password-policy-manager/issues/298.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function remove_wc_password_strength() {
			wp_dequeue_script( 'wc-password-strength-meter' );
		}
	}

}
