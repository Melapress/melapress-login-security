<?php
/**
 * Handle PW history.
 *
 * @package MelapressLoginSecurity
 * @since 2.0.0
 */

declare(strict_types=1);

namespace MLS;

use MLS\Reset_Passwords;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\MLS\Password_History' ) ) {

	/**
	 * Manipulate Users' Password History
	 *
	 * @since 2.0.0
	 */
	class Password_History {

		/**
		 * Last expiry meta key.
		 *
		 * @since 2.0.0
		 */
		const LAST_EXPIRY_TIME_KEY = 'last_expiry_time';

		/**
		 * Hook into WP
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function hook() {
			add_action( 'user_register', array( __CLASS__, 'user_register' ) );
			add_action( 'invite_user', array( __CLASS__, 'ppm_invite_user' ), 10, 3 );
			add_action( 'profile_update', array( __CLASS__, 'user_register' ), 10, 2 );
			// Custom additional hook for users with bespoke processes for creating users.
			add_action( 'mls_apply_forced_reset_usermeta', array( __CLASS__, 'apply_forced_reset_usermeta' ) );
		}

		/**
		 * After password reset hook
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function after_password_reset() {
			// update password history when user resets password manually.
			add_action( 'password_reset', array( __CLASS__, 'reset_by_user' ), 10, 2 );
			add_action( 'after_password_reset', array( __CLASS__, 'reset_by_user' ), 10, 2 );

			// Ultimate Member's Account page changes the password with wp_set_password(), which fires neither hook above.
			add_action( 'um_before_signon_after_account_changes', array( __CLASS__, 'um_account_password_changed' ), 5, 1 );
		}

		/**
		 * Handles a password change made on the Ultimate Member Account page.
		 *
		 * Ultimate Member fires this hook right after it saves the new password and
		 * before it signs the user back in. Treat it like the user resetting their
		 * own password, so the new password is recorded and the expired state is cleared.
		 *
		 * @param array $args - The submitted account form data.
		 *
		 * @return void
		 *
		 * @since 2.4.4
		 */
		public static function um_account_password_changed( $args ) {
			$user_id  = isset( $args['user_id'] ) ? (int) $args['user_id'] : 0;
			$new_pass = isset( $args['user_password'] ) ? trim( (string) $args['user_password'] ) : '';

			if ( empty( $user_id ) || '' === $new_pass ) {
				return;
			}

			// Ultimate Member only changes the password of the logged-in user here.
			if ( \get_current_user_id() !== $user_id ) {
				return;
			}

			$user = \get_userdata( $user_id );

			if ( ! $user ) {
				return;
			}

			self::reset_by_user( $user, $new_pass );
		}

		/**
		 * How many former passwords this account is meant to be held to.
		 *
		 * Reads the policy that applies to the account, matching
		 * Password_Check::is_old_password(), and falls back to the site-wide value
		 * when there is no user to resolve a policy from.
		 *
		 * @param int $user_id User ID.
		 *
		 * @return int
		 *
		 * @since 2.4.0
		 */
		private static function history_depth_for_user( $user_id ) {
			$user = get_user_by( 'id', $user_id );

			if ( $user instanceof \WP_User ) {
				$role_options = \MLS\Helpers\OptionsHelper::get_preferred_role_options( $user->roles );

				if ( \property_exists( $role_options, 'password_history' ) ) {
					return (int) $role_options->password_history;
				}
			}

			return (int) melapress_login_security()->options->password_history;
		}

		/**
		 * Push new password to user's password history
		 *
		 * @param  integer $user_id User ID.
		 * @param  array   $password_event An array of the password and it's timestamp.
		 * @param  string  $plain_password The new password in plain text, where the
		 *                                 caller has it. Used only to recognise a
		 *                                 password already recorded under a
		 *                                 different salt.
		 *
		 * @return boolean True on success, false if failed
		 *
		 * @since 2.0.0
		 */
		public static function push( $user_id, $password_event, $plain_password = '' ) {
			// Not for temp users.
			if ( isset( $_REQUEST['action'] ) && 'mls_create_login_link' === $_REQUEST['action'] ) {
				return true;
			}

			// get the saved history.
			$password_history = get_user_meta( $user_id, MLS_PW_HISTORY_META_KEY, true );

			if ( empty( $password_history ) ) {
				$password_history = array();
			}

			// Creating dummy event array to find if the password was already set.
			$dummy_event = array( $password_event );
			if ( count( array_uintersect( $dummy_event, $password_history, '\MLS\Password_History::compare_passwords' ) ) ) {
				// So the password already exists in history, no need to add it again.
				return true;
			}

			/*
			 * Skip a password that is already the newest entry.
			 *
			 * reset_by_user() is hooked to both `password_reset` and
			 * `after_password_reset`, so a single reset_password() call records the
			 * same password twice, and the comparison above cannot see it:
			 * wp_hash_password() salts every call, so two hashes of one password
			 * never match as strings.
			 *
			 * This used to be handled by dropping any event landing within ten
			 * seconds of an existing one, which also dropped genuinely different
			 * passwords. Two resets in quick succession left the second password
			 * unrecorded — so it was absent from the history, reusable for good, and
			 * the account's own current password was not in its history at all.
			 * Only the caller with the plaintext in hand can tell the two cases
			 * apart, so it passes it in.
			 */
			if ( '' !== $plain_password && $password_history ) {
				$newest = $password_history[ array_key_last( $password_history ) ];

				if ( ! empty( $newest['password'] ) && wp_check_password( $plain_password, $newest['password'], $user_id ) ) {
					return true;
				}
			}

			// push new event to the end of it.
			array_push( $password_history, $password_event );

			/*
			 * Trim to the depth that will be read back.
			 *
			 * The depth comes from the policy that applies to this account, because
			 * that is the one is_old_password() consults. Trimming by the site-wide
			 * value instead meant a role with a deeper history than the site was
			 * quietly held to the site's depth: authors told to remember four
			 * passwords had all but the site's one thrown away before anything could
			 * compare against them.
			 *
			 * Both ends of the slice have to be $length. A negative offset counts
			 * back from the end, so an offset of -depth could only ever yield depth
			 * entries however long the slice asked for: one of them is the password
			 * the account is using now, leaving depth - 1 former passwords to
			 * compare against, and none at all at a depth of 1. is_old_password()
			 * reads back depth + 1 for exactly this reason. What gets stored is the
			 * current password plus the required history, which is what the comment
			 * this replaced always claimed.
			 */
			$length               = self::history_depth_for_user( $user_id ) + 1;
			$new_password_history = array_slice( $password_history, - $length, $length );

			// save it.
			return update_user_meta( $user_id, MLS_PW_HISTORY_META_KEY, $new_password_history );
		}


		/**
		 * Pushes password reset by user into history
		 *
		 * Reset password by user also happens after password expiration. User clicks "get new password" link.
		 * So the same action happens as he reset password after he forgot his password.
		 *
		 * @param object $user The user object.
		 * @param string $new_pass The new password in plain text.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function reset_by_user( $user, $new_pass ) {


			// create a password event.
			$password_event = array(
				'password'  => wp_hash_password( $new_pass ),
				'timestamp' => current_time( 'timestamp' ), // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
				'by'        => 'user',
			);

			// push current password to password history of the user.
			self::push( $user->ID, $password_event, $new_pass );

			update_user_meta( $user->ID, MLS_PREFIX . '_user_has_manually_reset', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested

			// Remove password expired flag.
			delete_user_meta( $user->ID, MLS_PASSWORD_EXPIRED_META_KEY, '1' );
			self::end_admin_reset( (int) $user->ID, (string) $new_pass );
			delete_user_meta( $user->ID, MLS_EXPIRED_EMAIL_SENT_META_KEY );
			delete_user_meta( $user->ID, MLS_DELAYED_RESET_META_KEY, '1' );
			delete_user_meta( $user->ID, MLS_NEW_USER_META_KEY );
			delete_user_meta( $user->ID, MLS_USER_RESET_PW_ON_LOGIN_META_KEY );
			// clear the key that remembers the last expiry time.
			\MLS\Helpers\OptionsHelper::set_user_last_expiry_time( 0, $user->ID );

			// Notice.
			delete_user_meta( $user->ID, MLS_PREFIX . '_pw_expires_soon' );
			delete_user_meta( $user->ID, MLS_PREFIX . '_pw_expires_soon_notice_dismissed' );


			// Destroy user session.
			\MLS_Core::ppm_user_session_destroy( $user->ID );
		}

		/**
		 * Removes the expired and reset flags once the user has a new password.
		 *
		 * @param int    $user_id      - User ID.
		 * @param string $new_password - Plaintext new password, when known. Without it the administrator reset stays and the login decides.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function clear_reset_state( int $user_id, string $new_password = '' ) {
			delete_user_meta( $user_id, MLS_PASSWORD_EXPIRED_META_KEY, '1' );
			delete_user_meta( $user_id, MLS_DELAYED_RESET_META_KEY, '1' );
			// Delete the last expiry time as the password is being updated.
			delete_user_meta( $user_id, MLS_PREFIX . '_' . self::LAST_EXPIRY_TIME_KEY );

			self::end_admin_reset( $user_id, $new_password );
		}

		/**
		 * Ends an administrator's reset when the new password is a different one.
		 *
		 * The same password saved again gets a new hash, so only the plaintext tells it apart from a new password.
		 *
		 * @param int    $user_id      - User ID.
		 * @param string $new_password - Plaintext new password, or an empty string when it isn't known.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function end_admin_reset( int $user_id, string $new_password ) {
			if ( '' === $new_password ) {
				return;
			}

			$admin_reset_hash = (string) get_user_meta( $user_id, MLS_ADMIN_RESET_META_KEY, true );

			if ( '' === $admin_reset_hash ) {
				return;
			}

			// The old password set again doesn't end the reset.
			if ( strlen( $admin_reset_hash ) > 1 && \wp_check_password( $new_password, $admin_reset_hash, $user_id ) ) {
				return;
			}

			// Only the marker that was checked goes, so a newer reset written meanwhile stays.
			delete_user_meta( $user_id, MLS_ADMIN_RESET_META_KEY, $admin_reset_hash );
		}

		/**
		 * Pushes password updated on profile to history
		 *
		 * @param int           $user_id       - User ID.
		 * @param \WP_User|null $old_user_data - The user before the profile update, null on registration.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 * @since 2.5.0 - The reset flags are cleared only when the password hash changes.
		 */
		public static function user_register( $user_id, $old_user_data = null ) {

			$userdata = get_userdata( $user_id );
			$password = $userdata->user_pass;

			$push_event = ( isset( $_REQUEST['action'] ) && 'lostpassword' === $_REQUEST['action'] ) ? false : true; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			$password_event = array(
				'password'  => $password,
				'timestamp' => current_time( 'timestamp' ), // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
				'by'        => 'user',
			);
			if ( $push_event ) {
				self::push( $user_id, $password_event );
			}

			// Apply last active time.
			update_user_meta( $user_id, MLS_PREFIX . '_last_activity', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested

			/**
			 * Only a real password change ends a reset. The profile form posts an empty pass1 on every save,
			 * while wp_update_user() and the REST users endpoint change the password without it. The plaintext
			 * isn't known here, so an administrator's reset stays until the first login with the new password.
			 */
			$is_password_changed = $old_user_data instanceof \WP_User && $old_user_data->user_pass !== $userdata->user_pass;

			if ( doing_action( 'profile_update' ) && $is_password_changed ) {
				self::clear_reset_state( (int) $userdata->ID );
			}

			// If check current running action `profile_update`.
			if ( doing_action( 'user_register' ) ) {
				remove_filter( 'allow_password_reset', array( Reset_Passwords::class, 'ppm_is_user_allowed_to_reset' ), 10 );
				if ( ! isset( $_POST['send_user_notification'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
					// Handle users directly registered using Restrict Content.
					if ( isset( $_POST['action'] ) && 'rc_process_registration_form' === $_POST['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
						$key = get_password_reset_key( $userdata );
						if ( ! is_wp_error( $key ) ) {
							\MLS\Reset_Key_Store::store( $user_id, MLS_NEW_USER_META_KEY, $key );
						}
					} elseif ( self::get_first_login_policy( $userdata->ID ) ) {
							// Double check we are not doing profile_update to avoid
							// https://github.com/WPWhiteSecurity/password-policy-manager/issues/239.
						if ( ! doing_action( 'profile_update' ) ) {
							self::apply_forced_reset_usermeta( $user_id );
						}
					}
				} else {
					// if ( self::get_first_login_policy( $user_id ) ) {
					// 	self::apply_forced_reset_usermeta( $user_id );
					// }
					add_action( 'retrieve_password_key', array( __CLASS__, 'ppm_retrieve_password_key' ), 10, 2 );
				}
			}
		}

		/**
		 * Compare two password event arrays to check if its the same password
		 *
		 * @param array $a Password event array.
		 * @param array $b Password event array.
		 *
		 * @return integer Returns 0 if its the same password in both arrays, returns 1 if they are different.
		 *
		 * @since 2.0.0
		 */
		private static function compare_passwords( $a, $b ) {
			if ( $a['password'] === $b['password'] ) {
				return 0;
			} else {
				return 1;
			}
		}

		/**
		 * WordPress add new user generate password reset link.
		 *
		 * @param  string $user_login User login.
		 * @param  string $key        Password reset key.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function ppm_retrieve_password_key( $user_login, $key ) {
			$user = get_user_by( 'login', $user_login );
			if ( self::get_first_login_policy( $user->ID ) ) {
				\MLS\Reset_Key_Store::store( $user->ID, MLS_NEW_USER_META_KEY, $key );
			}
		}

		/**
		 * Get first login policy by user ID.
		 *
		 * @param  integer $user_id User's ID.
		 * @param  array   $roles User's role (or roles).
		 *
		 * @return bool
		 *
		 * @since 2.0.0
		 */
		public static function get_first_login_policy( $user_id = 0, $roles = array() ) {
			$mls             = melapress_login_security();
			$default_options = isset( $mls->options->inherit['master_switch'] ) && \MLS\Helpers\OptionsHelper::string_to_bool( $mls->options->inherit['master_switch'] ) ? $mls->options->inherit : array();
			if ( ! is_multisite() || ! doing_action( 'invite_user' ) ) {
				// Get user by ID.
				$get_userdata = get_user_by( 'ID', $user_id );

				if ( ! is_a( $get_userdata, '\WP_User' ) ) {
					return;
				}

				$roles        = $get_userdata->roles;
			}

			$roles = (array) \MLS\Helpers\OptionsHelper::prioritise_roles( $roles );
			$roles = reset( $roles );

			// If we reach this point with no default options, stop here.
			if ( empty( $default_options ) ) {
				return false;
			}

			// Get option by role name.
			$options = \MLS\Helpers\OptionsHelper::get_plugin_option( MLS_PREFIX . '_' . $roles . '_options', $default_options );

			if ( ! empty( $options ) && ( ! \MLS\Helpers\OptionsHelper::string_to_bool( $options['enforce_password'] ) && \MLS\Helpers\OptionsHelper::string_to_bool( $options['change_initial_password'] ) ) ) {
				return true;
			}
			// If we have no role options, lets use the master policy.
			if ( empty( $options ) && ( ! \MLS\Helpers\OptionsHelper::string_to_bool( $default_options['enforce_password'] ) && \MLS\Helpers\OptionsHelper::string_to_bool( $default_options['change_initial_password'] ) ) ) {
				return true;
			}
			// Always return false.
			return false;
		}

		/**
		 * Multisite add user to blog.
		 *
		 * @param int    $user_id New user ID.
		 * @param string $role User role.
		 * @param string $newuser_key User key.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function ppm_invite_user( $user_id, $role, $newuser_key ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
			$userdata       = get_userdata( $user_id );
			$password       = $userdata->user_pass;
			$password_event = array(
				'password'  => $password,
				'timestamp' => current_time( 'timestamp' ), // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
				'by'        => 'user',
			);
			self::push( $user_id, $password_event );
			// If check current running action `profile_update`.
			if ( self::get_first_login_policy( '', $role ) ) {
				$key = get_password_reset_key( $userdata );
				if ( ! is_wp_error( $key ) ) {
					\MLS\Reset_Key_Store::store( $user_id, MLS_NEW_USER_META_KEY, $key );
				}
			}
		}

		/**
		 * Applies a reset key to a given users ID.
		 *
		 * @param  int $user_id user ID.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function apply_forced_reset_usermeta( $user_id ) {
			$userdata = get_userdata( $user_id );
			$key      = get_password_reset_key( $userdata );
			if ( isset( $key ) && ! is_wp_error( $key ) ) {
				\MLS\Reset_Key_Store::store( $user_id, MLS_NEW_USER_META_KEY, $key );
			}
		}
	}
}
