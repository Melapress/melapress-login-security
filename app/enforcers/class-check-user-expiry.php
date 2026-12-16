<?php
/**
 * Melapress Login Security Expire Class.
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

use MLS\Reset_Passwords;
use \MLS\Helpers\OptionsHelper;

if ( ! class_exists( '\MLS\Check_User_Expiry' ) ) {

	/**
	 * Declare Check_User_Expiry class.
	 *
	 * @since 2.0.0
	 */
	class Check_User_Expiry {
		/**
		 * Melapress Login Security Options.
		 *
		 * @var object $options Option.
		 *
		 * @since 2.0.0
		 */
		private $options;

		/**
		 * Desired priority.
		 *
		 * @var integer
		 *
		 * @since 2.0.0
		 */
		private $filter_priority = 10;

		/**
		 * ID of the user Ultimate Member is about to sign back in after a password change.
		 *
		 * @var int
		 *
		 * @since 2.4.4
		 */
		private static $um_signon_user_id = 0;

		/**
		 * Init hooks.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function hook() {
			$mls = melapress_login_security();

			$this->options = $mls->options;
			// Admin init.
			add_action( 'admin_init', array( $this, 'check_on_load' ) );
			add_action( 'wp_loaded', array( $this, 'check_on_load_front_end' ) );
			// Session expired AJAX.
			add_action( 'wp_ajax_ppm_ajax_session_expired', array( $this, 'ppm_ajax_session_expired' ) );

			$override_needed       = apply_filters( 'mls_override_has_expired_priority', false );
			$this->filter_priority = ( $override_needed && is_int( $override_needed ) ) ? $override_needed : $this->filter_priority;

			add_action( 'admin_notices', array( $this, 'password_about_to_expire_notice' ) );
			add_action( 'wp_ajax_dismiss_password_expiry_soon_notice', array( $this, 'dismiss_password_expiry_soon_notice' ) );
			add_shortcode( 'mls_user_password_expiry_notice', array( $this, 'password_about_to_expire_notice_shortcode' ) );
		}

		/**
		 * Create expire shortcode
		 *
		 * @return string - Notice markup.
		 *
		 * @since 2.0.0
		 */
		public function password_about_to_expire_notice_shortcode() {
			ob_start();
			$this->password_about_to_expire_notice();
			return ob_get_clean();
		}

		/**
		 * Check wp authenticate user
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function ppm_authenticate_user() {
			add_filter( 'wp_authenticate_user', array( $this, 'has_expired' ), $this->filter_priority, 2 );
			\add_action( 'um_before_signon_after_account_changes', array( __CLASS__, 'allow_um_account_signon' ) );
		}

		/**
		 * Allows Ultimate Member to sign the current user back in after a password change.
		 *
		 * Ultimate Member fires this hook on its Account page, right before it calls
		 * wp_signon() with the new password. Only the user who is logged in at that
		 * moment is allowed through the expiry check.
		 *
		 * @param array $args - The submitted account form data.
		 *
		 * @return void
		 *
		 * @since 2.4.4
		 */
		public static function allow_um_account_signon( $args = array() ) {
			self::$um_signon_user_id = \get_current_user_id();
		}

		/**
		 * Session expired dialog box ajax.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function ppm_ajax_session_expired() {
			check_ajax_referer( 'mls_session_expired' );
			$user_id = get_current_user_id();
			$this->expire( $user_id );
			exit;
		}

		/**
		 * Check user password expire OR not.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function check_on_load() {
			$user_id = get_current_user_id();

			if ( ! $user_id ) {
				return;
			}

			// Get terminate setting.
			$terminate_session_password = OptionsHelper::string_to_bool( $this->options->mls_setting->terminate_session_password );

			// Check force terminate setting is enabled.
			if ( ! $terminate_session_password ) {
				// Check user's password expire or not.
				if ( $this->should_password_expire( $user_id ) ) {
					$this->expire( $user_id );
				}
			}
		}

		/**
		 * Check user password expire OR not.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public function check_on_load_front_end() {
			$user_id = get_current_user_id();

			if ( ! $user_id ) {
				return;
			}

			// Check user's password expire or not.
			if ( $this->should_password_expire( $user_id ) ) {
				$this->expire( $user_id );
			}
		}


		/**
		 * Check user password expired on wp_authenticate_user hook.
		 *
		 * @param object $user User Object.
		 * @param string $password Enter password.
		 *
		 * @return \WP_Error
		 *
		 * @since 2.0.0
		 * @since 2.5.0 - An administrator's password reset isn't released when the expiry policy is off or the user is exempted.
		 */
		public function has_expired( $user, $password ) {
			// get the saved history by user.
			$user_password     = array();
			$is_reset_by_admin = false;

			if ( is_a( $user, '\WP_User' ) ) {
				// An administrator's "Reset passwords immediately" isn't part of any policy, so it stays until a new password is set.
				$admin_reset_hash  = (string) get_user_meta( $user->ID, MLS_ADMIN_RESET_META_KEY, true );
				$is_reset_by_admin = '' !== $admin_reset_hash;

				// A new password set outside the plugin's hooks, for example with wp_set_password(), ends the reset.
				if ( $is_reset_by_admin && self::is_new_password_since_admin_reset( $user, (string) $password, $admin_reset_hash ) ) {
					Password_History::clear_reset_state( (int) $user->ID, (string) $password );

					// A newer reset written meanwhile keeps its marker, and that marker alone still refuses the login.
					$is_reset_by_admin = '' !== (string) get_user_meta( $user->ID, MLS_ADMIN_RESET_META_KEY, true );
				}

				// This user is exempt, so lets stop here, unless an administrator reset the password.
				if ( \MLS_Core::is_user_exempted( $user->ID ) && ! $is_reset_by_admin ) {
					// An exemption added after the account was flagged leaves the same
					// stale state behind as switching the policy off does.
					self::release_expiry_state( $user->ID );
					return $user;
				}

				$role_options      = OptionsHelper::get_preferred_role_options( $user->roles );
				$expiry            = $role_options->password_expiry;
				$is_feature_active = isset( $role_options->activate_password_expiration_policies ) && OptionsHelper::string_to_bool( $role_options->activate_password_expiration_policies ) ? true : false;

				if ( ! $is_feature_active && ! $is_reset_by_admin ) {
					/*
					 * Nothing may be refused on behalf of a policy that is switched
					 * off, including an account expire() flagged while it was still
					 * on.
					 *
					 * This branch used to re-read MLS_PASSWORD_EXPIRED_META_KEY and
					 * refuse anyway. Turning password expiry off therefore released
					 * nobody: every account already flagged stayed locked out by a
					 * policy that no longer existed, each attempt promising a reset
					 * email that only helps if the site can send mail. The
					 * expired-passwords report still lists them, but as expired
					 * rather than as stranded, and offers no way to let them back in.
					 *
					 * The refusal was premium-only, but the clean-up is not: the free
					 * build never refused here, and it should not carry a flag that
					 * would bite the moment the policy came back on either.
					 *
					 * Cleared as the account presents itself rather than swept when
					 * the policy is saved, because the scope can narrow with no save
					 * at all: a role change, a new exemption, another role's policy
					 * taking precedence. The same treatment the "about to expire"
					 * notice already gives its own flag.
					 */
					self::release_expiry_state( $user->ID );

					return $user;
				}

				$password_history = get_user_meta( $user->ID, MLS_PW_HISTORY_META_KEY, true );
			} else {
				$password_history = false;
			}

			/*
			 * Ultimate Member signs the user back in with their new password right
			 * after changing it on the Account page. Allow only that sign-in, for the
			 * user who made the change. A form field alone is not enough, because
			 * anyone can add it to a login request.
			 */
			if ( is_a( $user, '\WP_User' ) && ! empty( self::$um_signon_user_id ) && self::$um_signon_user_id === (int) $user->ID ) {
				return $user;
			}

			// If check user password history exists OR not.
			if ( $password_history ) {
				// Reset by user.
				foreach ( $password_history as $history ) {
					if ( in_array( 'user', $history, true ) ) {
						$user_password[] = $history;
					}
				}
				// Reset by admin.
				if ( empty( $user_password ) ) {
					foreach ( $password_history as $history ) {
						if ( in_array( 'admin', $history, true ) ) {
							$user_password[] = $history;
						}
					}
				}
			}

			// Get user last password.
			$user_password = end( $user_password );
			if ( empty( $user_password ) && is_a( $user, '\WP_User' ) ) {
				$user_password             = array();
				$user_password['password'] = $user->data->user_pass;
			}

			/*
			 * Matched against the recorded password *or* the one actually on the
			 * account.
			 *
			 * The history entry is checked first because it is the older of the
			 * two records and may hold a hash the account itself no longer has.
			 *
			 * This used to claim that expire() replaces `user_pass` with a random
			 * value. It does not: expire() calls reset_by_id(), which records the
			 * current password in the history and sets the expiry flag, and with
			 * `terminate_session_password` off it takes the delayed_reset()
			 * branch and leaves the stored hash untouched. Measured on this
			 * build, the hash is byte-identical before and after and the original
			 * password still validates — which is also what release_expiry_state()
			 * below has always said, that expiry is carried by a flag and not by
			 * changing the password.
			 *
			 * Checking *only* the history was the mistake. History is written by
			 * this plugin's own hooks, so any password change that does not go
			 * through them — `wp_set_password()`, `wp user update --user_pass`,
			 * another plugin, a direct database edit — leaves the recorded hash
			 * stale, and the account's real, current password was then refused
			 * with "the password you entered is incorrect". A security plugin
			 * locking someone out of their own account with a misleading message,
			 * and a password reset only helps if the reset path happens to update
			 * the history too.
			 *
			 * Accepting the current password as well cannot weaken anything:
			 * core's wp_authenticate_username_password() checks it against
			 * `user_pass` immediately after this filter returns.
			 */
			$has_user = is_a( $user, '\WP_User' );

			$password_matches = ! $password || ! $has_user
				|| wp_check_password( $password, $user_password['password'], $user->ID )
				|| wp_check_password( $password, $user->data->user_pass, $user->ID );

			/*
			 * A lock reports itself whatever was typed into the password field.
			 *
			 * The expired flag used to be read after the check below, so a wrong
			 * password produced "the password you entered is incorrect" and the
			 * expiry was never mentioned: the one account state the person needed
			 * to know about was the one the login page would not tell them, and a
			 * typo left them working on the wrong problem. Every other lock in the
			 * plugin says what it is regardless — failed logins, inactivity and an
			 * administrator's lock are all reported ahead of any password check,
			 * and LockMessageWordingTest holds them to it.
			 *
			 * Saying the same thing either way is also what keeps this from being
			 * an oracle: the wording cannot be used to tell a right password from a
			 * wrong one on a locked account.
			 */
			/*
			 * Expiry is worked out here, not read off a flag written later.
			 *
			 * MLS_PASSWORD_EXPIRED_META_KEY is written by expire(), which runs
			 * from admin_init and wp_loaded — both of which need a session that
			 * already exists. So the first login after a password aged out was
			 * always allowed: core issued the cookies, the account was flagged on
			 * the first page load, and only the *second* login was refused. The
			 * session from the first one kept working for its full lifetime, two
			 * days by default and fourteen with "remember me". Enforcement came
			 * down to the browser following a redirect.
			 *
			 * should_password_expire() is the same predicate the on-load paths
			 * use, so asking it here refuses the login on the first attempt and
			 * leaves no session to withhold.
			 */
			// The administrator reset refuses on its own, so a release racing with a reset can't let the old password back in.
			$expired_now = $has_user
				&& (
					$is_reset_by_admin
					|| ( ! \MLS_Core::is_user_exempted( $user->ID ) && self::should_password_expire( $user->ID ) )
				);


			// @free:start
			// Same reasoning as the premium branch above: the flag alone lets the
			// first login after expiry through, because nothing writes it until a
			// session exists.
			if ( $has_user && ( $expired_now || get_user_meta( $user->ID, MLS_PASSWORD_EXPIRED_META_KEY, true ) ) ) {
				return new \WP_Error(
					'password-expired',
					sprintf(
						/* translators: %s: user name */
						__( '<strong>ERROR</strong>: The password you entered for the username %s has expired.', 'melapress-login-security' ),
						'<strong>' . $user->user_login . '</strong>'
					) .
					' <a href="' . wp_lostpassword_url() . '">' .
					__( 'Get a new password.', 'melapress-login-security' ) .
					'</a>'
				);
			}
			// @free:end

			if ( ! $password_matches ) {
				return new \WP_Error(
					'incorrect_password',
					sprintf(
						/* translators: %s: user name */
						__( '<strong>ERROR</strong>: The password you entered for the username %s is incorrect.', 'melapress-login-security' ),
						'<strong>' . $user->user_login . '</strong>'
					) .
					' <a href="' . wp_lostpassword_url() . '">' .
					__( 'Lost your password?', 'melapress-login-security' ) .
					'</a>'
				);
			}

			$mls = melapress_login_security();
			if ( is_a( $user, '\WP_User' ) ) {

				if ( OptionsHelper::string_to_bool( $mls->options->notify_password_reset_on_login ) && get_user_meta( $user->ID, MLS_PREFIX . '_pw_expires_soon_notice_dismissed', true ) ) {
					delete_user_meta( $user->ID, MLS_PREFIX . '_pw_expires_soon_notice_dismissed' );
				}
			}

			// Always return user object.
			return $user;
		}

		/**
		 * Resets particular user password & sets password expire flag, which forces user to reset password.
		 *
		 * @param int $user_id User ID.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		private function expire( $user_id ) {

			if ( \MLS_Core::is_user_exempted( $user_id ) ) {
				return;
			}

			if ( ! $this->should_password_expire( $user_id ) ) {
				return;
			}

			// this will reset the password in the system.
			// and the password that the user is trying to enter becomes invalid.
			$user_data        = get_userdata( $user_id );
			$current_password = $user_data->user_pass;

			/**
			 * Fire of action for others to observe.
			 */
			do_action( 'mls_user_password_has_expired', $user_id );

			// Reset user by User ID.
			Reset_Passwords::reset_by_id( $user_id, $current_password, 'system' );
			// save the last expiry time in an easy to access meta as this is
			// used/modified by the inactive users feature.
			$last_expiry = OptionsHelper::set_user_last_expiry_time( current_time( 'timestamp' ), $user_id ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		}

		/**
		 * Checks whether the password typed is a new one, set after an administrator's reset.
		 *
		 * The reset stores the password hash it was made against. A password changed outside the plugin's
		 * hooks, for example with wp_set_password() before WordPress 6.2, leaves the reset in place, so the
		 * login ends it once the account's current password is typed and it isn't the old one set again.
		 *
		 * @param \WP_User $user             - Account signing in.
		 * @param string   $password         - Password typed.
		 * @param string   $admin_reset_hash - Password hash stored by the reset.
		 *
		 * @return bool $is_new - True when the typed password is a new, current password.
		 *
		 * @since 2.5.0
		 */
		public static function is_new_password_since_admin_reset( \WP_User $user, string $password, string $admin_reset_hash ): bool {
			// A marker without the hash at reset time can't tell, so the reset stays.
			if ( '' === $password || strlen( $admin_reset_hash ) < 2 ) {
				return false;
			}

			// The same hash means the password wasn't changed.
			if ( $user->user_pass === $admin_reset_hash ) {
				return false;
			}

			// Only the account's current password ends the reset, and only when it isn't the old one set again.
			if ( ! \wp_check_password( $password, $user->user_pass, $user->ID ) ) {
				return false;
			}

			return ! \wp_check_password( $password, $admin_reset_hash, $user->ID );
		}

		/**
		 * Drop expiry state an account is carrying from a policy that no longer
		 * applies to it.
		 *
		 * Password expiry is enforced by a flag on the account, not by changing the
		 * password: reset_by_id() records the current password in the history and
		 * sets MLS_PASSWORD_EXPIRED_META_KEY, and it is that flag the login refuses.
		 * So removing it is all that releasing an account takes — the password the
		 * user already has keeps working.
		 *
		 * @param int $user_id User ID.
		 *
		 * @return void
		 *
		 * @since 2.4.0
		 */
		public static function release_expiry_state( $user_id ) {
			delete_user_meta( $user_id, MLS_PASSWORD_EXPIRED_META_KEY );
			delete_user_meta( $user_id, MLS_PREFIX . '_pw_expires_soon' );
			delete_user_meta( $user_id, MLS_PREFIX . '_pw_expires_soon_notice_dismissed' );
		}

		/**
		 * Should Password Expire.
		 *
		 * @param type $user_id User ID.
		 *
		 * @return boolean
		 *
		 * @since 2.0.0
		 */
		public static function should_password_expire( $user_id ) {
			$user              = get_user_by( 'id', $user_id );
			$role_options      = OptionsHelper::get_preferred_role_options( $user->roles );
			$expiry            = $role_options->password_expiry;
			$is_feature_active = isset( $role_options->activate_password_expiration_policies ) && OptionsHelper::string_to_bool( $role_options->activate_password_expiration_policies ) ? true : false;

			// no need to expire if expiry is set to 0 (by default, or by choice).
			if ( $expiry['value'] < 1 || ! $is_feature_active ) {
				return false;
			}

			if ( \MLS_Core::is_user_exempted( $user_id ) ) {
				return false;
			}

			// get the password history.
			$password_history = get_user_meta( $user_id, MLS_PW_HISTORY_META_KEY, true );
			// no password history means that the password was never reset by the system or admin or user.
			if ( empty( $password_history ) ) {
				$last_reset = (int) get_site_option( MLS_PREFIX . '_activation' );
			} else {
				// check the last entry.
				$last_password_event = end( $password_history );
				$last_reset          = (int) $last_password_event['timestamp'];
			}

			// get the expiry into a string.
			$expiry_string          = implode( ' ', $expiry );
			$notify_password_expiry = ( \property_exists( $role_options, 'notify_password_expiry' ) ) ? $role_options->notify_password_expiry : 'no';

			if ( OptionsHelper::string_to_bool( $notify_password_expiry ) ) {
				$expiry_timestamp              = get_user_meta( $user_id, MLS_PREFIX . '_pw_expires_soon', true );
				$allowed_time_in_seconds       = OptionsHelper::get_users_password_history_expiry_time_in_seconds( $user_id );
				$time_since_last_reset_seconds = current_time( 'timestamp' ) - $last_reset; // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
				$notify_period_in_seconds      = OptionsHelper::get_users_password_expiry_notice_time_in_seconds( $user_id );
				$expiry_days_in_secs           = strtotime( $expiry_string, 0 );
				$grace                         = $expiry_days_in_secs - $notify_period_in_seconds;

				if ( $time_since_last_reset_seconds >= $grace ) {
					update_user_meta( $user_id, MLS_PREFIX . '_pw_expires_soon', $last_reset + $expiry_days_in_secs );
				} else {
					delete_user_meta( $user_id, MLS_PREFIX . '_pw_expires_soon' );
				}
			}

			// if the password hasn't expired.
			if ( current_time( 'timestamp' ) < strtotime( $expiry_string, $last_reset ) ) { // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
				return false;
			}

			return true;
		}

		/**
		 * Show notice.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function password_about_to_expire_notice() {
			$user_id                = get_current_user_id();
			$expiry_timestamp       = get_user_meta( $user_id, MLS_PREFIX . '_pw_expires_soon', true );
			$notice_dismissed       = get_user_meta( $user_id, MLS_PREFIX . '_pw_expires_soon_notice_dismissed', true );
			$user                   = get_user_by( 'id', $user_id );
			$role_options           = OptionsHelper::get_preferred_role_options( $user->roles );
			$notify_password_expiry = ( \property_exists( $role_options, 'notify_password_expiry' ) && 'yes' === $role_options->notify_password_expiry ) ? true : false;

			if ( \MLS_Core::is_user_exempted( $user_id ) ) {
				if ( ! empty( $expiry_timestamp ) ) {
					// User was marked as expiring but feature has since been disabled.
					delete_user_meta( $user_id, MLS_PREFIX . '_pw_expires_soon' );
					delete_user_meta( $user_id, MLS_PREFIX . '_pw_expires_soon_notice_dismissed' );
				}
				return;
			}

			$is_feature_active = isset( $role_options->activate_password_expiration_policies ) && OptionsHelper::string_to_bool( $role_options->activate_password_expiration_policies ) ? true : false;

			if ( $is_feature_active && $notify_password_expiry && ! empty( $expiry_timestamp ) && empty( $notice_dismissed ) ) {
				$user_link = get_edit_profile_url( $user_id );
				?>
				<div id="mls_pw_expire_notice" class="notice notice-success is-dismissible">
					<p>
					<?php
					/* translators: %1s: day %2s: time */
					echo wp_sprintf( esc_html__( 'Your password is going to expire on %1$s at %2$s.', 'melapress-login-security' ), esc_attr( gmdate( get_option( 'date_format' ), (int) $expiry_timestamp ) ), esc_attr( gmdate( get_option( 'time_format' ), (int) $expiry_timestamp ) ) );
					?>
					</p>
					<p>
						<a href="<?php echo esc_url( $user_link ); ?>" class="button button-primary"><?php esc_html_e( 'Reset password now', 'melapress-login-security' ); ?></a> <a href="#dismiss_pw_notice" class="button button-secondary" data-dismiss-nonce="<?php echo esc_attr( wp_create_nonce( 'mls_dismiss_pw_notice_nonce' ) ); ?>" data-user-id="<?php echo esc_attr( $user_id ); ?>"><?php esc_html_e( 'Dismiss notice', 'melapress-login-security' ); ?></a>
					</p>
				</div>
				<script type="text/javascript">
				//<![CDATA[
				jQuery(document).ready(function( $ ) {
					jQuery( 'a[href="#dismiss_pw_notice"], #mls_pw_expire_notice .notice-dismiss' ).on( 'click', function( event ) {
						var nonce  = jQuery( '#mls_pw_expire_notice [data-dismiss-nonce]' ).attr( 'data-dismiss-nonce' );
						var userID = jQuery( '#mls_pw_expire_notice [data-user-id]' ).attr( 'data-user-id' );
						
						jQuery.ajax({
							type: 'POST',
							url: '<?php echo esc_url( network_admin_url( 'admin-ajax.php' ) ); ?>',
							async: true,
							data: {
								action: 'dismiss_password_expiry_soon_notice',
								nonce : nonce,
								user_id: userID,
							},
							success: function ( result ) {		
								jQuery( '#mls_pw_expire_notice' ).slideUp( 300 );
							}
						});
					});
				});
				//]]>
				</script>
				<?php
			}
			// } elseif ( ! empty( $expiry_timestamp ) ) {
			// 	// User was marked as expiring but feature has since been disabled.
			// 	delete_user_meta( $user_id, MLS_PREFIX . '_pw_expires_soon' );
			// 	delete_user_meta( $user_id, MLS_PREFIX . '_pw_expires_soon_notice_dismissed' );
			// }
		}

		/**
		 * Handle dismissing notice.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function dismiss_password_expiry_soon_notice() {
			// Grab POSTed data.
			$nonce   = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : false;
			$user_id = get_current_user_id();

			// Check nonce.
			if ( ! $user_id || empty( $nonce ) || ! $nonce || ! wp_verify_nonce( $nonce, 'mls_dismiss_pw_notice_nonce' ) ) {
				wp_send_json_error( esc_html__( 'Nonce Verification Failed.', 'melapress-login-security' ) );
			}

			update_user_meta( $user_id, MLS_PREFIX . '_pw_expires_soon_notice_dismissed', true );

			wp_send_json_success( esc_html__( 'complete.', 'melapress-login-security' ) );
		}
	}

}
